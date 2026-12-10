=== Email Essentials ===
Contributors: acato
Donate link: https://acato.nl
Tags: email, smtp, dkim, smime, deliverability
More Tags: debugging, history, html, css, outgoing
Requires at least: 5.6
Tested up to: 7.1.5
Requires PHP: 7.4
Stable tag: 6.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A plugin to make WordPress outgoing emails better and less likely to be marked as spam.

== Description ==

Email Essentials vastly reduces the chances of your emails being marked as spam or being rejected. Originally a debugging tool, it has grown into a full-fledged email enhancement plugin.

Please note that this plugin is not a "we support any type of transport" Email plugin. For other protocols than SMTP, but rather to enhance the email sending capabilities of WordPress.
If you need to send emails with other protocols than SMTP, this plugin is not for you. You might want to look at plugins like Post SMTP (not affiliated).

And since version 6.0.0, after more than 10 years of development and internal use, this plugin is now a FOSS plugin, meaning it is free to use, modify and distribute under the GPLv2 license.

In return, we ask you to support the development of this plugin by contributing to the codebase, reporting bugs, and helping others in the community.

**Responsible disclosure:**
If you find a vulnerability, please email us at [responsibledisclosure@acato.nl](mailto:responsibledisclosure@acato.nl).

== Features ==

* Set a good From name and email address, automatically correcting it if needed. For example, a contact form is sent from the visitors email address, resulting in an invalid Sender address. This plugin will correct it to a valid email address. This plugin automatically corrects it.
* Correct envelope-from address; often forgotten, but important for deliverability.
* Reformat as HTML with plain text alternative; will detect the use of HTML ensures that emails are sent as HTML with a plain text alternative.
* Process shortcodes in your email content.
* UTF8 recoding, to ensure that special characters are correctly encoded in the email.
* Email Essentials allows for adding CSS, header, footer, and body template using filters, see below.
* Convert CSS to inline styles for better support in email clients
* SMTP configuration
* Send emails to multiple addressees as separate emails
* S/MIME signing, using a supplied certificate, to ensure the authenticity of the email.
* DKIM signing, and providing all information needed to set up DKIM signing for your domain.
* Allow redirecting emails sent to the administrator to other email addresses based on the email subject.
* Allow redirecting emails sent to the moderators (e.g., for comments).
* Keep a history of outgoing emails (debugging, cleared on deactivation)
* Email receipt tracking (for investigative purposes only, see GDPR note)
* Re-send button for failed emails
* Allow sending emails delayed, to prevent sending too many emails at once. (Beta feature)

== Important Note ==

This tool is for users who understand email delivery. If unsure, ask for help.

*Under GDPR, storing and tracking emails is prohibited. The history feature is for investigative purposes only!*

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/email-essentials` directory, or install via the WordPress plugins screen.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Configure settings as needed.

== Frequently Asked Questions ==

= Is this a replacement for plugins that use other transport than SMTP? =
No, it enhances WordPress email sending but only supports SMTP. You CAN use both plugins, but you must be careful to configure them properly to not conflict with each other.

= Is it free? =
Email Essentials has always been free, but has never been open source. Since version 6.0.0, it is now a FOSS plugin, meaning it is free to use, modify and distribute under the GPLv2 license.

= How can I contribute? =
You can contribute by reporting bugs, helping others in the community, or contributing code. See our [GitHub repository](https://github.com/acato-plugins/email-essentials) for more information.
Please consider forking the repository and submitting pull requests for any improvements or bug fixes you make.

= How do I get support? =
If you need support, please visit our [support forum](https://wordpress.org/support/plugin/email-essentials/) or check the [GitHub issues page](https://github.com/acato-plugins/email-essentials/issues). (If you post the same issue on both, please cross-link your posts.) Acato customers can also contact us through regular channels.

= Can we support you financially? =
If you are a company, using this plugin in commercial projects, and you wish to support its development, please contact us at [sales@acato.nl](mailto:sales@acato.nl).

= Where do I report security bugs found in this plugin? =
Please report security bugs found in the source code of this plugin through the [Patchstack Vulnerability Disclosure Program](https://patchstack.com/database/vdp/c3d10616-a8d3-41e1-ab3c-19e53b63b1ab). The Patchstack team will assist you with verification, CVE assignment, and notify the developers of this plugin.

== Screenshots ==

1. Email Essentials settings page 1/4.
2. Email Essentials settings page 2/4.
3. Email Essentials settings page 3/4.
4. Email Essentials settings page 4/4.
5. Alternative administrators page 1/2.
6. Alternative administrators page 2/2.
7. Alternative moderators.
8. Email History overview.
9. Email History detail views.

== External services ==

Email Essentials uses one external service by default, two if you create and define your own IP services.

1. CloudFlare DNS over HTTPS (DoH). This is used to resolve domain names to IP addresses when (for example) checking SPF or DKIM records. In theory, it is possible to use PHPs own `dns_get_record` function, but in practice this often fails due to server DNS-resolve misconfiguration. Using CloudFlare's DoH service ensures reliable DNS resolution. We only send the hostname (the domain part) to CloudFlare, no other data. Explicitly, we do NOT send any other information.
2. The plugin can use an IP-address relay service to accurately determine the sender's IP address. This is required to accurately check that the sender's IP address is authorized to send email for the domain (SPF check). To use this, you will need to set up your own service, see documentation on filter `acato_email_essentials_ip_services`. Without this service, IP detection can be inaccurate because it will use the website itself as a relay. Use of a reverse proxy, load balancer etc. can lead to incorrect IP detection.

== WordPress Filters ==

* `acato_email_essentials_settings` — Filter plugin settings.
* `acato_email_essentials_defaults` — Filter default settings.
* `acato_email_essentials_subject` — Filter email subject.
* `acato_email_essentials_body` — Filter HTML body of the email.
* `acato_email_essentials_head` — Filter HEAD section of HTML email.
* `acato_email_essentials_css` — Filter CSS for the email.
* `acato_email_essentials_minify_css` — Filter CSS minification.
* `acato_email_essentials_mail_is_throttled` — Check if mail should be throttled.
* `acato_email_essentials_mail_throttle_time_window` — Set mail throttle time window.
* `acato_email_essentials_mail_throttle_max_count_per_time_window` — Set max emails per time window.
* `acato_email_essentials_mail_throttle_batch_size` — Set mail batch size.
* `acato_email_essentials_ip_services` — Define custom IP services for accurately determining the sender's IP address.
* `acato_email_essentials_ip_service` — Filter individual IP service URLs.
* `acato_email_essentials_spf_patches` — Patch SPF lookup to fix false negative detections.
* `acato_email_essentials_spf_veto` — Veto the SPF lookup for a sender domain, to prevent false positive detections.
* `acato_email_essentials_website_root_path` — Filter to supply the correct website root path in case of non-standard setups.
* `acato_email_essentials_development_tlds` — Filter development/local TLDs.

== WordPress Filters in detail ==

**Plugin Settings**

`acato_email_essentials_settings`

Parameters:
- (array) `$settings` The current settings of the plugin.

Expected return:
- (array) The new settings of the plugin.

---

`acato_email_essentials_defaults`

Parameters:
- (array) `$defaults` The current default settings of the plugin.

Expected return:
- (array) The new default settings of the plugin.

---

**Email Content**

`acato_email_essentials_subject`

Parameters:
- (string) `$the_subject` Subject for the email.
- (PHPMailer) `$mailer` The PHPMailer object (by reference).

Expected return:
- (string) The (altered) Subject.

---

`acato_email_essentials_body`

Parameters:
- (string) `$should_be_html` A text that should be html, but might not yet be, your job to make a nice HTML body.
- (PHPMailer) `$mailer` The PHPMailer object (by reference).

Expected return:
- (string) A text that should be html.

---

`acato_email_essentials_head`

Parameters:
- (string) `$the_head_section` HTML that is the HEAD section of the HTML email.
- (PHPMailer) `$mailer` The PHPMailer object (by reference).

Expected return:
- (string) The altered HEAD section of the HTML email.

---

`acato_email_essentials_css`

Parameters:
- (string) `$the_css` CSS for the email (empty by default).
- (PHPMailer) `$mailer` The PHPMailer object (by reference).

Expected return:
- (string) The (altered) CSS.

---

`acato_email_essentials_minify_css`

Parameters:
- (string) `$css` CSS to be minified.

Expected return:
- (string) The minified CSS.

---

**Mail Throttling**

`acato_email_essentials_mail_is_throttled`

Parameters:
- (bool) `$is_throttled` Whether the mail is currently throttled.
- (string) `$ip` The sender's IP address.
- (int) `$mails_recently_sent` Number of mails recently sent from this IP.

Expected return:
- (bool) Whether the mail should be throttled.

---

`acato_email_essentials_mail_throttle_time_window`

Parameters:
- (int) `$time_window` Time window in seconds for counting sent emails.

Expected return:
- (int) The (altered) time window in seconds.

---

`acato_email_essentials_mail_throttle_max_count_per_time_window`

Parameters:
- (int) `$count` Maximum number of emails allowed per time window.

Expected return:
- (int) The (altered) maximum count.

---

`acato_email_essentials_mail_throttle_batch_size`

Parameters:
- (int) `$size` Number of emails to send in a single batch.

Expected return:
- (int) The (altered) batch size.

---

**IP Detection**

`acato_email_essentials_ip_services`

Parameters:
- (array) `$services` The current list of IP services used to determine the sender's IP address.

Expected return:
- (array) The (altered) list of IP services.

The services must be keyed with `ipv4`, `ipv6` and `dual-stack`. The values must be URLs that return the IP address in plain text.
The dual-stack service should return an IPv6 address if available, otherwise an IPv4 address, never both.

You can set-up your own service like this;

- You will need a webserver that can run PHP, and you need a DNS service that allows you to manually add records.
- You will need three webspaces, for example; ipv4.myservice.com, ipv6.myservice.com and dual-stack.myservice.com.
    - You could use the same webspace for all three, but you will still need three subdomains on the service.
- For the ipv4 subdomain, ONLY register an A record, pointing to the webserver's IP address.
- For the ipv6 subdomain, ONLY register an AAAA record, pointing to the webserver's IPv6 address.
- For the dual-stack subdomain, register both an A and an AAAA record, pointing to the webserver's IP addresses.
- Create a file called `index.php` in each of the webspaces with the following content:

```php
<?php
header('Content-Type: text/plain');
print $_SERVER['REMOTE_ADDR'];
```

That's it. You can now use these services in the plugin settings like this;

```php
add_filter('acato_email_essentials_ip_services', 'my_custom_ip_services');
function my_custom_ip_services($services) {
    // Add your custom services here
    $services['ipv4'] = 'https://ipv4.myservice.com';
    $services['ipv6'] = 'https://ipv6.myservice.com';
    $services['dual-stack'] = 'https://dual-stack.myservice.com';
    return $services;
}
```

---

`acato_email_essentials_ip_service`

Parameters:
- (string) `$service` The URL of the IP service for the given type.
- (string) `$type` The type of IP service ('ipv4', 'ipv6', or 'dual-stack').

Expected return:
- (string) The (altered) IP service URL.

Filter to modify individual IP service URLs based on type.

---

`acato_email_essentials_spf_patches`

Parameters:
- (array) `$patches` The current SPF patches.

Expected return:
- (array) The (altered) SPF patches.

`$patches` format:
- (array) An associative array where keys are domain names and values are arrays of missing SPF mechanisms.
- Array keys are domain names (e.g., 'spf.example.com').
- Array values are arrays of missing SPF mechanisms (e.g., ['ip4:1.2.3.4', 'ip4:5.6.7.8']).

When to use:
- Use this filter to add missing SPF mechanisms for specific domains, for example when the detected IP for outgoing email is not listed in the officially documented SPF record for that domain.
- This is the case for at least one service in the wild as of writing, namely Flowmailer.
- The IP Address for smtp.flowmailer.net is not listed in the SPF record spf.flowmailer.net, causing Email Essentials to report failure, and therefore "You are not allowed to use this".
- This is a detection-correction only! If you implement this filter incorrectly, you might be sending emails that are not allowed by the domain owner, and your emails will be rejected or marked as spam.

---

`acato_email_essentials_spf_veto`

Parameters:
- (bool) `$veto` Whether to veto the SPF lookup, default false.
- (string) `$domain` The (lowercase) domain of the sender email address.
- (string) `$email` The sender email address.

Expected return:
- (bool) True to veto the SPF lookup.

When to use:
- Use this filter to prevent a sender domain from being accepted based on its SPF record, even though the SPF record allows this server.
- This is useful when an SPF record whitelists a (shared) hosting server, for example an agency domain used as the admin email address on all websites it hosts. Without a veto, every website on that server is "allowed" to send in name of the agency domain.
- A vetoed domain is treated as "not allowed", so the configured fallback (default sender, noreply@, etc.) is used instead.

---

`acato_email_essentials_website_root_path`

Parameters:
- (string) `$path` The current website root path.

Expected return:
- (string) The (possibly altered) website root path.

Filter to supply the correct website root path in case of non-standard setups.

---

`acato_email_essentials_development_tlds`

Parameters:
- (array) `$tlds` Array of top-level domains considered as development environments.

Expected return:
- (array) The (altered) array of development TLDs.

Filter to modify which TLDs are treated as development/local environments. Default values are 'local' and 'test'.

== Scripts/styles ==

In the `public/scripts` and `public/styles` folder you find the JS and CSS files used in the plugin admin area.
These files are processed with Webpack, just so it works in all recent browsers. Script is nearly identical to the source.

You can find the source files in the `src/scripts` and `src/styles` folders.

If you feel the need to modify these files, you can change them there, and run `npm install ; npm run build` to create the production files.

== Translation files ==

You can use `npm run i18n` to generate the POT file for translation, update the PO files in the `languages` folder, and compile to MO/php files.
This is a one-task-does-all; run it, change the translations, run it again. Done.
See package.json for more details or individual commands.

== Tools ==

In the `tools` folder you will find a script to generate DKIM keys, should you want to use DKIM signing.
rename to remove the .txt extension and run it in a shell.

Tools are provided as-is, without support. Use at your own risk. Read the scripts before using them.

You DO NOT HAVE TO USE these scripts, you can generate DKIM keys with any tool you like.

== Changelog ==

= 6.2.1 =
* Bugfix: "Undefined array key" warnings during SPF and DNS checks for domains that use a CNAME. DNS answers from Cloudflare DoH now only contain the requested record type, like PHP's own `dns_get_record()`.
* Bugfix: MX records from Cloudflare DoH now have `pri` and `target`, so `a:`, `aaaa:` and `mx:` mechanisms in SPF records are expanded correctly.
* Bugfix: the SPF `mx` mechanism now checks the IP addresses of the MX hosts instead of those of the domain itself.
* Bugfix: the SMTP host check in the sender validation now resolves the host name to a single IP address.

= 6.2.0 =
* Security: the open-tracker image URL now carries a token (`email-image-<id>-<token>.png`). Forged URLs get a 404, and only sent mails are marked as opened. Tracker URLs in mails sent before this release no longer register opens.
* Security: queued attachments are stored in the database instead of being kept as files. Temporary files are written per mail in a random folder, with neutral file names, and removed after 5 minutes. The cleanup never follows symbolic links and skips folders not owned by the PHP user.
* Security: plain-text mails are escaped when they are converted to HTML, and shortcodes only run in mails that are declared as HTML. The subject is escaped in the HTML `<title>`.
* New setting: plain-text handling. "Escape" always treats plain text as text; "Detect" (default) uses a mail without a Content-Type header as HTML when its body is an HTML document; "HTML" is the old behaviour. The new filter `acato_email_essentials_plain_text_is_html` does the same per mail.
* New settings: storage location of temporary queue attachment files (uploads, system temp or a custom path) and how long attachment data is kept in the database after sending (default 7 days).
* Queue: mails are claimed atomically, so a batch or a resend never sends a mail twice. Queued mail is sent as a logged-out user. "Resend" skips mails whose attachments were purged and says so.
* Queue: WP 6.9 embeds and other `wp_mail` fields are queued too. The queue table gets the columns `embeds`, `extra` and `sent`, and `subject` becomes `text`.
* Queue: when a mail cannot be queued, it is sent directly, except for a throttled sender: then it is stopped and logged. Unreadable attachments are left out and logged.
* The plain-text alternative body of HTML mails is the original plain text.
* Bugfix: PHP 8 fatal error in the legacy `WP_Email_Essentials\*` classes.
* [internal] `Queue::get_status()` returns an int.

= 6.1.1 =
* No functional changes, just code-hardening to prevent crashes on unexpected data.

= 6.1.0 =
* New filter: `acato_email_essentials_spf_veto` allows vetoing the SPF lookup for a sender domain. A vetoed domain is never allowed, regardless of its SPF record, so the configured fallback sender is used instead. Use this when an SPF record whitelists a (shared) hosting server, so not every website on that server may send in name of that domain.
* The admin interface shows when the SPF check of the default sender is vetoed.
* [internal] Acato: the SPF lookup for acato.nl is vetoed, unless the website itself is an acato.nl website.
* [internal] Bugfix: the `acato_email_essentials_website_root_path` filter was registered with a non-existing callback, causing a PHP Fatal error when applied.

= 6.0.11 =
* [internal] Bugfix: deprecation handler used an incompatible method signature for Plugin::validate_ip_listed_in_spf(), causing a PHP Fatal error since 6.0.10. Not released to WordPress.org.

= 6.0.10 =
* Bugfix: The SPF check could hang in an endless loop (until PHP timed out) for some SPF records. An IPv6 address containing "a:" (e.g. ip6:2a02:2770::21a:4aff:fe8a:db9c) was mistaken for an a:/mx: mechanism, and the resulting lookup of a hostname without dots made the Cloudflare DNS wildcard fallback retry "*" forever. Both are fixed.
* Bugfix: SPF include-chains are now protected against include loops and limited to 10 levels deep, as per RFC 7208.
* Bugfix: Resolving the SMTP host is now protected against CNAME loops (a > b > a) and limited to 10 CNAME hops.

= 6.0.9 =
* Emergency patch held, transformed into documented filter without default

= 6.0.8 =
* Emergency patch: for flowmailer SMTP users, the SPF check would report no-good, as the IP used for SMTP is not in their SPF record. This patch spoofs the SMTP IP into the SPF record so the SPF succeeds and emails are sent out again. This patch will removed once FlowMailer fixes their SPF record.

= 6.0.7 =
* Bugfix: Prevent potential XSS vulnerability. Thanks to PatchStack / JunHee CHO for reporting this.

= 6.0.6 =
* Improvement: Tracker can now serve an actual 1x1 transparent pixel instead of serving a 404.
* Feature: Tracker can be disabled while retaining the email-history feature. No more "Email Opened" status, but also, no tracker for privacy.

= 6.0.5 =
* Re-release of 6.0.4 because I forgot to update the Stable Tag.

= 6.0.4 =
* Bugfix: failed to save self-signed tls/ssl setting
* Feature: Allow strict nginx compatible image tracker (tracker is still only active in debug/history mode)
* Updated: Translations added for new features and some grammatical errors fixed
* Bugfix: translation hints were wrong

= 6.0.3 =
* Switched to PatchStack for responsible disclosure.

= 6.0.2 =
* Bugfix for internal use; automated build script failure.

= 6.0.1 =
* Bugfix for internal use; deprecation handler used incorrect method signature for CssVarEval::evaluate().

= 6.0.0 =
* GOING FOSS! This is the first release of Email Essentials as a FOSS plugin. After months of preparation, we're finally public! If you want more, come check us out on [Acato.nl](https://www.acato.nl).

= 5.5.4 =
* Latest bugfixes in user interface and deprecation handling.
* This is the last release before going FOSS.

= 5.5.3 =
* More review feedback from WordPress.org, code hardening, no functional changes.

= 5.5.2 =
* Additional output escaping, breaking functionality, but added source panel for restoring part of that so outgoing emails gan still be scrutinized.

= 5.5.1 =
* Review feedback from WordPress.org handled. This brings no functional changes except for;
* Updated the email viewer interface for more user-friendly viewing of emails and their debug information.

= 5.4.7 =
* i18n text domain changed to `email-essentials`.
* Bugfix: add missing PHPMailer Exception class.

= 5.4.6 =
* Small bugfixes on the resend interface.

= 5.4.5 =
* Translation fixes.

= 5.4.4 =
* Added a re-send button for emails in the history.

= 5.4.3 =
* New tag because tag 5.4.2 is broken.

= 5.4.2 =
* Default SMTP port is now 465 or 587 for SSL or TLS.

= 5.4.1 =
* Added more logging during sending/processing the email.

= 5.4.0 =
* Critical bugfix for alternative admins.

= 5.3.0 =
* More features for Multisite and email testing.

= 5.2.5 =
* PHP 8 compatibility improvements.

= 5.2.4 =
* Code improvements for PHP 8.0 compatibility.

= 5.2.3 =
* Added filter to disable GravityForms HTML envelope.

== Upgrade Notice ==

= 6.2.0 =
Security release. Open-tracker links in mails sent before this update stop registering opens. Markup in plain-text mails is now shown as text; see the new "plain-text handling" setting.

= 6.0.0 =
First public FOSS release. Please test before updating live sites.

== Arbitrary section ==

For advanced configuration and custom IP services, see the plugin documentation or source code.
