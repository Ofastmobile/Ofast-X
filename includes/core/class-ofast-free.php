<?php

/**
 * Ofast Toolkit is free and open source. Every feature is unlocked.
 *
 * The old "Pro" helper functions are kept, but they now always say "yes"
 * so the rest of the code keeps working. They can be removed later.
 */

if (!defined('ABSPATH')) {
    exit;
}

function ofast_toolkit_is_pro()
{
    return true;
}

function ofast_toolkit_can_use_feature($feature = '')
{
    return true;
}

function ofast_toolkit_pro_badge()
{
    // Nothing to show. No feature is locked.
}

function ofast_toolkit_pro_disabled()
{
    // Nothing to disable. No feature is locked.
}

function ofast_toolkit_get_upgrade_url()
{
    return OFAST_X_DONATE_URL;
}

/**
 * Clean up the old license check that earlier versions scheduled.
 */
function ofast_toolkit_clear_old_license_check()
{
    if (wp_next_scheduled('ofast_license_check_event')) {
        wp_clear_scheduled_hook('ofast_license_check_event');
    }
}
add_action('init', 'ofast_toolkit_clear_old_license_check');
