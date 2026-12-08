<?php
/**
 * Ofast X - Module Promo (Buy me a malt popup + video guide)
 *
 * One shared place that adds two small things to EVERY Toolkit module page,
 * so no module needs its own copy of the code:
 *
 *   1. A "Buy me a malt" card that slides up from the bottom-right corner
 *      a moment after the page opens. It never blocks the page, and it
 *      slides back down when closed.
 *   2. A video guide card (same YouTube video as the emailer page).
 *
 * How often the popup shows (so it never becomes annoying):
 *   - It shows when a module page opens, but not again for 30 minutes.
 *   - If the person closes it with the X, it stays away for 24 hours.
 *   - If they click "Buy me a malt" or "I've already supported", it stays
 *     away for 30 days.
 *   - It also slides down by itself after 15 seconds.
 *
 * The timing is saved per user (user meta), so it follows the person to any
 * browser. All numbers can be changed with the filters used below.
 *
 * @package Ofast_X
 */

if (!defined('ABSPATH')) {
    exit;
}

class Ofast_X_Module_Promo
{
    /** User meta key: unix time before which the popup must stay hidden. */
    const META_KEY = 'ofast_promo_next_at';

    /** Pages that must never show the popup or the video card. */
    private $excluded_pages = array('ofast-dashboard', 'ofast-setup-wizard');

    /** Pages that already contain their own copy of the setup video. */
    private $pages_with_own_video = array('ofast-emailer', 'ofast-smtp');

    /**
     * Hook everything up. Admin only.
     */
    public function init()
    {
        if (!is_admin()) {
            return;
        }

        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('admin_footer', array($this, 'render'));
        add_action('wp_ajax_ofast_promo_snooze', array($this, 'ajax_snooze'));
    }

    /**
     * Is the current screen one of the Toolkit module pages?
     */
    private function is_module_page()
    {
        if (!current_user_can('manage_options')) {
            return false;
        }

        $page = $this->current_page();
        if ($page === '' || strpos($page, 'ofast-') !== 0) {
            return false;
        }

        return !in_array($page, $this->excluded_pages, true);
    }

    private function current_page()
    {
        return isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    }

    /**
     * Seconds the popup stays hidden after it is shown.
     */
    private function cooldown($type)
    {
        switch ($type) {
            case 'supported':
                $seconds = 30 * DAY_IN_SECONDS;
                break;
            case 'closed':
                $seconds = DAY_IN_SECONDS;
                break;
            default: // 'shown'
                $seconds = 30 * MINUTE_IN_SECONDS;
                break;
        }

        return (int) apply_filters('ofast_x_promo_cooldown', $seconds, $type);
    }

    /**
     * Should the popup be drawn on this page load?
     */
    private function popup_due()
    {
        if (!apply_filters('ofast_x_promo_enabled', true)) {
            return false;
        }

        $next_at = (int) get_user_meta(get_current_user_id(), self::META_KEY, true);
        return time() >= $next_at;
    }

    /**
     * Videos shown in the video card. Add more by using the filter.
     *
     * @return array List of arrays with 'id' (YouTube id) and 'title'.
     */
    private function get_videos()
    {
        $videos = apply_filters('ofast_x_module_videos', array(
            array(
                'id'    => '0dcd5bLtYs8',
                'title' => 'Ofast Toolkit setup video',
            ),
        ), $this->current_page());

        $clean = array();
        foreach ((array) $videos as $video) {
            $id = isset($video['id']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string) $video['id']) : '';
            if ($id === '') {
                continue;
            }
            $clean[] = array(
                'id'    => $id,
                'title' => isset($video['title']) ? (string) $video['title'] : 'Video guide',
            );
        }

        return $clean;
    }

    /**
     * Load the small CSS and JS file on module pages only.
     */
    public function enqueue_assets($hook)
    {
        if (!$this->is_module_page()) {
            return;
        }

        wp_enqueue_style(
            'ofast-module-promo',
            OFAST_X_PLUGIN_URL . 'assets/css/ofast-module-promo.css',
            array(),
            OFAST_X_VERSION
        );

        wp_enqueue_script(
            'ofast-module-promo',
            OFAST_X_PLUGIN_URL . 'assets/js/ofast-module-promo.js',
            array('jquery'),
            OFAST_X_VERSION,
            true
        );

        wp_localize_script('ofast-module-promo', 'ofastPromo', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('ofast_promo'),
        ));
    }

    /**
     * Print the popup and the video card (hidden until the JS places them).
     */
    public function render()
    {
        if (!$this->is_module_page()) {
            return;
        }

        $show_popup = $this->popup_due();
        $show_video = !in_array($this->current_page(), $this->pages_with_own_video, true);
        $videos     = $show_video ? $this->get_videos() : array();

        if ($show_popup) {
            // Start the cooldown right away, so a page refresh or moving to
            // another module does not show the popup again straight away.
            update_user_meta(get_current_user_id(), self::META_KEY, time() + $this->cooldown('shown'));
            $this->render_popup();
        }

        if (!empty($videos)) {
            $this->render_video_card($videos);
        }
    }

    private function render_popup()
    {
        ?>
        <div id="ofast-malt-popup" class="ofast-malt-popup" role="complementary" aria-label="<?php esc_attr_e('Support Ofast Toolkit', 'ofast-x'); ?>">
            <button type="button" class="ofast-malt-close" aria-label="<?php esc_attr_e('Close', 'ofast-x'); ?>">&times;</button>
            <div class="ofast-malt-icon"><span class="dashicons dashicons-heart"></span></div>
            <div class="ofast-malt-body">
                <strong><?php esc_html_e('Enjoying Ofast Toolkit?', 'ofast-x'); ?></strong>
                <p><?php esc_html_e('It is free. If it saves you time, you can say thanks by buying me a malt.', 'ofast-x'); ?></p>
                <div class="ofast-malt-actions">
                    <a href="<?php echo esc_url(OFAST_X_DONATE_URL); ?>" target="_blank" rel="noopener noreferrer" class="ofast-malt-btn"><?php esc_html_e('Buy me a malt', 'ofast-x'); ?></a>
                    <button type="button" class="ofast-malt-done"><?php esc_html_e("I've already supported", 'ofast-x'); ?></button>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_video_card($videos)
    {
        ?>
        <div id="ofast-module-video-template" style="display:none;">
            <section class="ofast-module-videos" aria-label="<?php esc_attr_e('Video guide', 'ofast-x'); ?>">
                <div class="ofast-mv-head">
                    <span class="ofast-mv-title-wrap">
                        <span class="dashicons dashicons-video-alt3"></span>
                        <strong><?php esc_html_e('Watch and learn', 'ofast-x'); ?></strong>
                    </span>
                    <button type="button" class="ofast-mv-toggle" aria-expanded="true"><?php esc_html_e('Hide', 'ofast-x'); ?></button>
                </div>
                <div class="ofast-mv-grid">
                    <?php foreach ($videos as $video): ?>
                        <div class="ofast-mv-card">
                            <div class="ofast-mv-player" role="button" tabindex="0"
                                data-video-id="<?php echo esc_attr($video['id']); ?>"
                                aria-label="<?php echo esc_attr(sprintf(__('Play video: %s', 'ofast-x'), $video['title'])); ?>">
                                <img src="https://img.youtube.com/vi/<?php echo esc_attr($video['id']); ?>/maxresdefault.jpg"
                                    onerror="this.onerror=null;this.src='https://img.youtube.com/vi/<?php echo esc_attr($video['id']); ?>/hqdefault.jpg';"
                                    alt="<?php echo esc_attr($video['title']); ?>">
                                <span class="ofast-mv-shade"></span>
                                <span class="ofast-mv-play"><span class="ofast-mv-triangle"></span></span>
                            </div>
                            <div class="ofast-mv-caption"><?php echo esc_html($video['title']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
        <?php
    }

    /**
     * AJAX: remember that the popup was closed or the person already supported.
     */
    public function ajax_snooze()
    {
        check_ajax_referer('ofast_promo', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized', 403);
            return;
        }

        $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : '';
        if (!in_array($type, array('closed', 'supported'), true)) {
            wp_send_json_error('Bad request', 400);
            return;
        }

        update_user_meta(get_current_user_id(), self::META_KEY, time() + $this->cooldown($type));
        wp_send_json_success();
    }
}
