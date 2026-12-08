=== Ofast Toolkit ===
Contributors: ofastshop
Donate link: https://buymeamalt.com/@olabode
Tags: smtp, contact form, dashboard, security, newsletter, redirects
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The all-in-one WordPress toolkit for professional email delivery, custom forms, dashboard optimization, and security.

== Description ==

Ofast Toolkit is a comprehensive suite of tools designed to take your WordPress site to the next level. It eliminates the need for multiple plugins by combining core administrative and communication features into one lightweight, professional package.

= Key Features =
* **SMTP Configuration:** Ensure reliable email delivery to hit the inbox every time.
* **Modern Form Builder:** Create stunning, responsive contact forms with a drag-and-drop interface.
* **Dashboard Customization:** Tailor the WordPress admin experience for your brand or your clients.
* **Security & Spam Protection:** Advanced Turnstile and Honeypot protection to keep your site safe.
* **Manage Redirects:** Handle 301 and 302 redirects with ease.
* **Newsletter System:** Build and manage your email list directly from your dashboard.

== Installation ==

1. Upload the `ofast-x` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Follow the Setup Wizard to configure your core modules.

== Frequently Asked Questions ==

= Is this plugin compatible with WooCommerce? =
Yes, Ofast Toolkit is designed to work seamlessly with WooCommerce and other major WordPress plugins.

= Does it support Amazon SES or Microsoft 365? =
Yes, the SMTP module supports all major providers including Amazon SES, Mailgun, SendGrid, and Microsoft 365.

== Screenshots ==

1. The Ofast Toolkit main dashboard with module toggles.
2. The SMTP configuration screen.
3. The modern Contact Form builder interface.

== Changelog ==

= 1.1.0 =
* New email queue engine: sends in the background every minute using WordPress cron (no more stalled batches). Schedule Time now waits until the chosen time.
* Added a List-Unsubscribe header on campaigns.
* Email templates simplified: removed the Modern template (gradient header, accent colour) and the social links. Templates are now Classic, Minimal and Custom.
* Pick a template for each email you send or schedule, so a week of campaigns can each look different. Save as many templates as you like.
* System emails (sign-ups, backups, notifications) now have their own light template setting.
* The Campaigns tab shows the date and time a scheduled campaign will start.
* Ofast Toolkit is now completely free and open source. All features are unlocked and no license key is needed.
* Removed the SMS module.
* Added a Buy me a malt support link.
* Removed the Code Snippets module for now. It will return in a later version.

= 1.0.2 =
* Major update: Integrated Campaign/CRM module with advanced throttling and queue management.
* Security enhancements and execution timeout guards for email batching.

= 1.0.1 =
* Added White Label module for complete agency dashboard branding.
* UI and layout refinements.

= 1.0.0 =
* Initial release of the unified Ofast Toolkit.
* Integrated SMTP, Forms, and Dashboard customization.
* Added security hardening and spam protection.
