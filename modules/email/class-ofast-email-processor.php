<?php

/**
 * Ofast Email Processor (cron-driven queue engine)
 *
 * How it works, in plain words:
 *
 *   - WordPress cron runs one "tick" every minute (hook: ofast_queue_tick).
 *   - Each tick finds campaigns that are DUE (next_run has arrived),
 *     sends as many emails as fit in a safe time budget, saves its place,
 *     and stops. The next tick carries on from where it stopped.
 *   - Nothing depends on the site calling itself over the web, so hosts or
 *     firewalls (like Cloudflare) cannot silently break the chain.
 *   - A scheduled campaign simply waits until its time. It is never started
 *     early, because a campaign is only picked up when next_run <= now.
 *
 * Strategies:
 *   - rapid: SMTP is active. Keep sending on every tick until done.
 *   - slow:  PHP mail on shared hosting. Send one batch, then wait the
 *            "minutes between batches" setting before the next one.
 *
 * All times are SITE time (current_time('mysql')), the same as the
 * campaigns table, so there is no timezone mix-up.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-ofast-email-campaign.php';
require_once __DIR__ . '/class-ofast-email-template.php';

class Ofast_Email_Processor {

    /** Recurring cron hook (every minute). */
    const TICK_HOOK = 'ofast_queue_tick';

    /** One-off cron hook used to start sending right after a campaign is created. */
    const KICK_HOOK = 'ofast_queue_kick';

    /** Option used as a lock so two ticks never run at the same time. */
    const LOCK_OPTION = 'ofast_queue_tick_lock';

    /** A lock older than this (seconds) is treated as dead. */
    const LOCK_SECONDS = 180;

    /** Save progress after this many emails, in case the server kills the run. */
    const CHECKPOINT_EVERY = 5;

    /** Default emails per batch for SMTP (rapid) mode. */
    const DEFAULT_RAPID_BATCH_SIZE = 50;

    /** Default emails per batch for PHP Mail (slow) mode. */
    const DEFAULT_SLOW_BATCH_SIZE = 30;

    /** Default wait between slow batches (minutes). */
    const DEFAULT_SLOW_DELAY_MINUTES = 60;

    // ─────────────────────────────────────────────
    //  TICK (the cron entry point)
    // ─────────────────────────────────────────────

    /**
     * Run one tick. Called by WordPress cron every minute.
     */
    public static function tick() {
        update_option( 'ofast_queue_last_tick', time(), false );

        if ( ! self::acquire_lock() ) {
            return; // Another tick is still working.
        }

        try {
            if ( function_exists( 'ignore_user_abort' ) ) {
                ignore_user_abort( true );
            }
            if ( function_exists( 'set_time_limit' ) ) {
                @set_time_limit( 90 ); // Ask for more time. Hosts may ignore this.
            }

            $deadline = microtime( true ) + self::get_time_budget();

            // Rescue campaigns left half-done by a run that was killed.
            Ofast_Email_Campaign::recover_stale();

            // Work through due campaigns until the time budget is used.
            $rounds = 0;
            while ( microtime( true ) < $deadline && $rounds < 50 ) {
                $rounds++;
                $campaign = self::claim_next();
                if ( ! $campaign ) {
                    break;
                }
                self::run_campaign( $campaign, $deadline );
            }
        } finally {
            self::release_lock();
        }
    }

    /**
     * Ask WordPress cron to start a tick right now (used after "Send").
     * If WP-Cron is switched off, the server cron job picks it up within a minute.
     */
    public static function kick() {
        if ( ! wp_next_scheduled( self::KICK_HOOK ) ) {
            wp_schedule_single_event( time() + 1, self::KICK_HOOK );
        }
        if ( function_exists( 'spawn_cron' ) ) {
            spawn_cron();
        }
    }

    /**
     * Make sure the every-minute tick is scheduled. Safe to call on every load.
     */
    public static function ensure_scheduled() {
        if ( ! wp_next_scheduled( self::TICK_HOOK ) ) {
            wp_schedule_event( time() + 30, 'ofast_every_minute', self::TICK_HOOK );
        }
    }

    /**
     * Health information for the Campaigns tab.
     *
     * @return array { last_tick:int, due:int, open:int }
     */
    public static function health(): array {
        return array(
            'last_tick' => (int) get_option( 'ofast_queue_last_tick', 0 ),
            'due'       => Ofast_Email_Campaign::count_due(),
        );
    }

    // ─────────────────────────────────────────────
    //  ONE CAMPAIGN
    // ─────────────────────────────────────────────

    /**
     * Send one batch for a claimed campaign and work out when it runs next.
     */
    private static function run_campaign( object $campaign, float $deadline ) {
        $is_slow    = ( $campaign->strategy === Ofast_Email_Campaign::STRATEGY_SLOW );
        $default    = $is_slow ? self::DEFAULT_SLOW_BATCH_SIZE : self::DEFAULT_RAPID_BATCH_SIZE;
        $batch_size = min( 500, max( 1, (int) get_option( 'ofast_email_batch_size', $default ) ) );

        $result = self::process_batch( $campaign, $batch_size, $deadline );

        // Default: due again straight away (the loop or next tick continues).
        $next_run = current_time( 'mysql' );

        // Slow mode: after a FULL batch, wait before the next one.
        // If the batch only stopped because time ran out, carry on at once.
        if ( $is_slow && ! $result['is_done'] && ! $result['hit_deadline'] ) {
            $delay_minutes = min( 1440, max( 1, (int) get_option( 'ofast_email_slow_delay_minutes', self::DEFAULT_SLOW_DELAY_MINUTES ) ) );
            $next_run      = wp_date( 'Y-m-d H:i:s', time() + ( $delay_minutes * MINUTE_IN_SECONDS ), wp_timezone() );
        }

        Ofast_Email_Campaign::update_progress(
            (int) $campaign->id,
            $result['sent'],
            $result['failed'],
            $result['new_position'],
            $next_run,
            $result['failed_emails']
        );
    }

    /**
     * Send the next slice of recipients for a campaign.
     *
     * @param object $campaign   Campaign row (already claimed).
     * @param int    $batch_size Max emails in this batch.
     * @param float  $deadline   microtime(true) value we must stop before.
     * @return array {
     *   sent, failed       Counts NOT yet saved by a checkpoint.
     *   failed_emails      Addresses that failed in this run.
     *   new_position       Where the recipient list pointer is now.
     *   is_done            True when every recipient was handled.
     *   hit_deadline       True when we stopped because time ran out.
     * }
     */
    private static function process_batch( object $campaign, int $batch_size, float $deadline ): array {
        $all_recipients = Ofast_Email_Campaign::decode_recipients( $campaign );
        $position       = (int) $campaign->position;
        $total          = count( $all_recipients );
        $batch          = array_slice( $all_recipients, $position, $batch_size );

        $sent          = 0; // not yet saved
        $failed        = 0; // not yet saved
        $failed_emails = array();
        $hit_deadline  = false;
        $processed     = 0;
        $since_save    = 0;

        require_once OFAST_X_PLUGIN_DIR . 'modules/email/class-ofast-email.php';
        $headers = Ofast_X_Email::get_safe_email_headers();

        // Bulk mail should always offer a way to opt out (Gmail looks for this).
        $unsub_to = sanitize_email( get_option( 'ofast_email_reply_to', get_option( 'admin_email' ) ) );
        if ( is_email( $unsub_to ) ) {
            $headers[] = 'List-Unsubscribe: <mailto:' . $unsub_to . '?subject=Unsubscribe>';
        }

        // Tell the SMTP module: skip per-email throttling and keep ONE
        // connection open for the whole batch (much faster than reconnecting).
        $GLOBALS['ofast_campaign_active'] = true;

        foreach ( $batch as $recipient ) {
            if ( microtime( true ) >= $deadline ) {
                $hit_deadline = true;
                break;
            }

            $email = '';
            $user  = null;

            // Recipient can be a WP user ID (int) or a raw email string.
            if ( is_numeric( $recipient ) ) {
                $user  = get_userdata( (int) $recipient );
                $email = $user ? $user->user_email : '';
            } else {
                $email = is_email( $recipient ) ? $recipient : '';
                $user               = new stdClass();
                $user->ID           = 0;
                $user->user_email   = $email;
                $user->user_login   = '';
                $user->display_name = '';
                $user->first_name   = '';
                $user->last_name    = '';
            }

            $processed++;
            $since_save++;

            if ( empty( $email ) ) {
                $failed++;
                self::maybe_checkpoint( $campaign, $position + $processed, $sent, $failed, $since_save );
                continue;
            }

            $body    = self::replace_placeholders( $campaign->body, $user );
            $html    = Ofast_X_Email_Template::get_template( $body, array( 'template' => isset( $campaign->template ) ? $campaign->template : '' ) );
            $subject = $campaign->subject;

            // Tag this send with the campaign ID so the SMTP logger can group it.
            $GLOBALS['ofast_current_campaign_id'] = (int) $campaign->id;

            if ( wp_mail( $email, $subject, $html, $headers ) ) {
                $sent++;
            } else {
                // Queue for smart retry instead of failing straight away.
                require_once __DIR__ . '/class-ofast-email-retry.php';
                $queued_for_retry = Ofast_Email_Retry::queue(
                    (int) $campaign->id, $email, $subject, $body,
                    'Initial send failed'
                );

                if ( ! $queued_for_retry ) {
                    $failed++;
                    $failed_emails[] = $email;
                    error_log( 'Ofast Email Processor: Failed to send campaign #' . $campaign->id . ' to ' . $email );
                }
            }

            $GLOBALS['ofast_current_campaign_id'] = null;

            self::maybe_checkpoint( $campaign, $position + $processed, $sent, $failed, $since_save );
        }

        // Done with this batch: stop skipping throttles and close the mail connection.
        $GLOBALS['ofast_campaign_active'] = false;
        self::close_mail_connection();

        $new_position = $position + $processed;

        return array(
            'sent'          => $sent,
            'failed'        => $failed,
            'failed_emails' => $failed_emails,
            'new_position'  => $new_position,
            'is_done'       => ( $new_position >= $total ),
            'hit_deadline'  => $hit_deadline,
        );
    }

    /**
     * Save progress every few emails. Counters passed by the caller are
     * "not yet saved" totals, so we reset them after saving.
     *
     * Uses references on purpose: the caller's counters go back to zero.
     */
    private static function maybe_checkpoint( object $campaign, int $position, int &$sent, int &$failed, int &$since_save ) {
        if ( $since_save < self::CHECKPOINT_EVERY ) {
            return;
        }
        Ofast_Email_Campaign::checkpoint( (int) $campaign->id, $sent, $failed, $position );
        $sent       = 0;
        $failed     = 0;
        $since_save = 0;
    }

    /**
     * Close the open SMTP connection (opened by keep-alive) at the end of a batch.
     */
    private static function close_mail_connection() {
        global $phpmailer;
        if ( is_object( $phpmailer ) && method_exists( $phpmailer, 'smtpClose' ) ) {
            $phpmailer->SMTPKeepAlive = false;
            $phpmailer->smtpClose();
        }
    }

    // ─────────────────────────────────────────────
    //  CLAIM / LOCK / TIME
    // ─────────────────────────────────────────────

    /**
     * Find the next DUE campaign and claim it so nobody else sends it.
     */
    private static function claim_next(): ?object {
        for ( $try = 0; $try < 3; $try++ ) {
            $campaign = Ofast_Email_Campaign::get_next_claimable( null );
            if ( ! $campaign ) {
                return null;
            }
            if ( Ofast_Email_Campaign::atomic_claim( (int) $campaign->id ) ) {
                return Ofast_Email_Campaign::get( (int) $campaign->id );
            }
            // Lost a race for this one. Try the next.
        }
        return null;
    }

    /**
     * Take the tick lock. Returns false if another tick is working.
     */
    private static function acquire_lock(): bool {
        $now = time();

        // add_option only succeeds if the option does not exist yet (atomic).
        if ( add_option( self::LOCK_OPTION, $now, '', 'no' ) ) {
            return true;
        }

        $held = (int) get_option( self::LOCK_OPTION, 0 );
        if ( $held && ( $now - $held ) < self::LOCK_SECONDS ) {
            return false;
        }

        // Old lock from a run that died. Take over.
        delete_option( self::LOCK_OPTION );
        return (bool) add_option( self::LOCK_OPTION, $now, '', 'no' );
    }

    private static function release_lock() {
        delete_option( self::LOCK_OPTION );
    }

    /**
     * How many seconds one tick may spend sending.
     *
     * Stays under the server's time limit with a safety margin and never
     * goes past 45 seconds, so a tick always ends before the next minute.
     * A command-line cron job has no limit, so it gets the full 45 seconds.
     */
    private static function get_time_budget(): int {
        $max    = (int) ini_get( 'max_execution_time' );
        $budget = ( $max > 0 ) ? max( 10, $max - 10 ) : 45;
        $budget = min( 45, $budget );

        return (int) max( 5, apply_filters( 'ofast_queue_time_budget', $budget ) );
    }

    // ─────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────

    /**
     * Replace personalization placeholders in the email body.
     *
     * @param string         $body Email body HTML.
     * @param object|WP_User $user User object (real or dummy stdClass).
     * @return string
     */
    private static function replace_placeholders( string $body, $user ): string {
        return str_replace(
            array( '{{user_id}}', '{{username}}', '{{user_display_name}}', '{{user_first_name}}', '{{user_last_name}}', '{{user_email}}' ),
            array(
                $user->ID ?? 0,
                $user->user_login ?? '',
                $user->display_name ?? '',
                $user->first_name ?? '',
                $user->last_name ?? '',
                $user->user_email ?? '',
            ),
            $body
        );
    }
}
