<?php

/**
 * Ofast X Email Template Helper
 * Table-based, inline-styled email template for maximum email client compatibility
 * Supports Classic (solid header), Minimal (no header), and Custom templates
 */

if (!defined('ABSPATH')) {
    exit;
}

class Ofast_X_Email_Template
{
    /**
     * Saved templates: array of id => array('name' => ..., 'html' => ...).
     */
    public static function get_library()
    {
        $lib = get_option('ofast_email_template_library', array());
        return is_array($lib) ? $lib : array();
    }

    /**
     * Templates a person can pick for a campaign: key => label.
     */
    public static function get_choices($with_default = true)
    {
        $choices = array();
        if ($with_default) {
            $choices[''] = 'Default (set in Templates tab)';
        }
        $choices['classic'] = 'Classic';
        $choices['minimal'] = 'Minimal';
        if (get_option('ofast_email_custom_template', '') !== '') {
            $choices['custom'] = 'Custom (main)';
        }
        foreach (self::get_library() as $id => $tpl) {
            $choices['lib_' . $id] = isset($tpl['name']) ? (string) $tpl['name'] : $id;
        }
        return $choices;
    }

    /**
     * Keep only a template key that exists, otherwise ''.
     */
    public static function clean_choice($choice)
    {
        $choice = (string) $choice;
        return array_key_exists($choice, self::get_choices(true)) ? $choice : '';
    }

    /**
     * Get email template with table-based layout and inline styles
     * Respects template style setting (classic/minimal/custom)
     */
    public static function get_template($content, $options = array())
    {
        $prepared_content = self::prepare_content($content);

        // Which template? A caller can pick one (a campaign or system email),
        // otherwise the global style is used.
        $choice = isset($options['template']) ? (string) $options['template'] : '';
        $style  = get_option('ofast_email_template_style', 'classic');
        // Old settings: the removed Modern and Plain styles now use Classic.
        if (!in_array($style, array('classic', 'minimal', 'custom'), true)) {
            $style = 'classic';
        }

        // A saved library template picked by name
        if (strpos($choice, 'lib_') === 0) {
            $library = self::get_library();
            $lib_id  = substr($choice, 4);
            if (isset($library[$lib_id]) && !empty($library[$lib_id]['html'])) {
                return str_replace('{{content}}', wp_kses_post($prepared_content), $library[$lib_id]['html']);
            }
            $choice = ''; // template was deleted, use the default
        }
        if (in_array($choice, array('classic', 'minimal', 'custom'), true)) {
            $style = $choice;
        }

        // Custom template: use the user's raw HTML with the {{content}} placeholder
        if ($style === 'custom') {
            $custom_html = get_option('ofast_email_custom_template', '');
            if (!empty($custom_html)) {
                return str_replace('{{content}}', wp_kses_post($prepared_content), $custom_html);
            }
            // Fallback to classic if custom template is empty
            $style = 'classic';
        }

        // Get customizable options from settings
        $primary_color = get_option('ofast_email_primary_color', '#6366f1');
        $bg_color = get_option('ofast_email_bg_color', '#f8fafc');
        $text_color = get_option('ofast_email_text_color', '#1e293b');
        $logo_url = get_option('ofast_email_logo', '');
        $company_name = get_option('ofast_email_company_name', get_bloginfo('name'));
        $tagline = get_option('ofast_email_tagline', '');
        $show_header = get_option('ofast_email_show_header', true);
        $show_footer = get_option('ofast_email_show_footer', true);
        $logo_width = absint(get_option('ofast_email_logo_width', 140));
        $font_family = get_option('ofast_email_font_family', 'system');
        $font_size = absint(get_option('ofast_email_font_size', 15));

        // Build header background based on style
        switch ($style) {
            case 'classic':
                $header_bg = $primary_color; // Solid color
                break;
            case 'minimal':
                $header_bg = 'transparent'; // No visible header
                break;
            default:
                $header_bg = $primary_color;
                break;
        }

        // Solid colour header (no gradient)
        $header_bg_style = "background-color: {$header_bg};";

        // Override with passed options
        $options = wp_parse_args($options, array(
            'cta_button' => false,
            'cta_text' => '',
            'cta_link' => ''
        ));

        // Font stack
        $font_stack = 'Arial, Helvetica, sans-serif';
        if ($font_family === 'inter') $font_stack = '"Inter", Arial, sans-serif';
        if ($font_family === 'roboto') $font_stack = '"Roboto", Arial, sans-serif';
        if ($font_family === 'opensans') $font_stack = '"Open Sans", Arial, sans-serif';

        // Determine if header should show
        // Minimal: never show header. Others: show if setting is on and there's content.
        $render_header = ($style !== 'minimal') && $show_header && (!empty($logo_url) || !empty($company_name));

        ob_start();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?php echo esc_html($company_name); ?></title>
</head>
<body style="margin:0; padding:0; background-color:<?php echo esc_attr($bg_color); ?>; font-family:<?php echo esc_attr($font_stack); ?>;">

    <table width="100%" cellpadding="0" cellspacing="0" style="background-color:<?php echo esc_attr($bg_color); ?>; padding:30px 0;">
        <tr>
            <td align="center">

                <!-- MAIN CARD -->
                <table width="600" cellpadding="0" cellspacing="0" style="background-color:#ffffff; border-radius:8px; overflow:hidden; max-width:100%;">

                    <?php if ($render_header): ?>
                    <!-- HEADER -->
                    <tr>
                        <td style="<?php echo $header_bg_style; ?> padding:24px; text-align:center;">
                            <?php if (!empty($logo_url)): ?>
                            <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($company_name); ?>" 
                                style="max-width:<?php echo esc_attr($logo_width); ?>px; height:auto; display:block; margin:0 auto;">
                            <?php elseif (!empty($company_name)): ?>
                            <div style="color:#ffffff; font-size:24px; font-weight:600;"><?php echo esc_html($company_name); ?></div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endif; ?>

                    <!-- CONTENT -->
                    <tr>
                        <td style="padding:32px; color:<?php echo esc_attr($text_color); ?>;">
                            <div style="font-size:<?php echo esc_attr($font_size); ?>px; line-height:1.7; color:#374151;">
                                <?php echo wp_kses_post($prepared_content); ?>
                            </div>

                            <?php if ($options['cta_button'] && !empty($options['cta_link'])): ?>
                            <!-- CTA BUTTON -->
                            <table cellpadding="0" cellspacing="0" style="margin-top:24px;">
                                <tr>
                                    <td style="background-color:<?php echo esc_attr($primary_color); ?>; border-radius:6px;">
                                        <a href="<?php echo esc_url($options['cta_link']); ?>" target="_blank" style="display:inline-block;
                                            padding:12px 24px;
                                            color:#ffffff;
                                            font-size:14px;
                                            font-weight:600;
                                            text-decoration:none;">
                                            <?php echo esc_html($options['cta_text'] ?: 'Click Here'); ?>
                                        </a>
                                    </td>
                                </tr>
                            </table>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <?php if ($show_footer): ?>
                    <!-- DIVIDER -->
                    <tr>
                        <td style="padding:0 32px;">
                            <hr style="border:none; border-top:1px solid #e5e7eb;">
                        </td>
                    </tr>

                    <!-- FOOTER -->
                    <tr>
                        <td style="padding:24px 32px; text-align:center; font-size:13px; color:#6b7280;">

                            <?php if (!empty($company_name) || !empty($tagline)): ?>
                            <p style="margin:0 0 12px;">
                                <?php 
                                if (!empty($company_name) && !empty($tagline)) {
                                    echo esc_html($company_name) . ' — ' . esc_html($tagline);
                                } elseif (!empty($company_name)) {
                                    echo esc_html($company_name);
                                } elseif (!empty($tagline)) {
                                    echo esc_html($tagline);
                                }
                                ?>
                            </p>
                            <?php endif; ?>

                            <p style="margin:0; font-size:12px; color:#9ca3af;">
                                © <?php echo esc_html(date('Y')); ?> <?php echo esc_html($company_name ?: get_bloginfo('name')); ?>. All rights reserved.
                            </p>

                        </td>
                    </tr>
                    <?php endif; ?>

                </table>
                <!-- END CARD -->

            </td>
        </tr>
    </table>

</body>
</html>
<?php
        return ob_get_clean();
    }

    /**
     * Preserve paragraph breaks for plain-text content while leaving richer HTML intact.
     */
    private static function prepare_content($content)
    {
        $content = (string) $content;
        if ($content === '') {
            return '';
        }

        $content = str_replace(array("\r\n", "\r"), "\n", $content);

        if (
            stripos($content, '<!DOCTYPE') !== false ||
            stripos($content, '<html') !== false ||
            stripos($content, '<body') !== false
        ) {
            return $content;
        }

        $has_html = $content !== wp_strip_all_tags($content, false);
        $has_block_markup = preg_match('/<(p|div|table|ul|ol|li|blockquote|h[1-6]|pre|br)\b/i', $content);

        if (!$has_html) {
            return wpautop(esc_html($content), false);
        }

        if (!$has_block_markup) {
            return wpautop($content, false);
        }

        return $content;
    }

    /**
     * Helper to convert hex color to RGB array
     */
    public static function hex_to_rgb($hex)
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return array(
            'r' => hexdec(substr($hex, 0, 2)),
            'g' => hexdec(substr($hex, 2, 2)),
            'b' => hexdec(substr($hex, 4, 2))
        );
    }
}
