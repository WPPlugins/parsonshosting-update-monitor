=== ParsonsHosting Update Monitor ===
Contributors: bethefly
Tags: updates, plugin updates, monitoring, notifications, site health
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find out when a plugin update goes wrong. Logs update problems, adds a Site Health check and emails you with your site's own mail. Free.

== Description ==

ParsonsHosting Update Monitor watches the plugins you choose. When one of their updates goes wrong, it records the problem in a log on your site, shows it in Site Health and emails you. When updates work, it stays quiet.

It notices when an update:

* could not be downloaded or installed
* was rolled back by WordPress
* left the plugin switched off
* caused a fatal error in that plugin
* stopped the site loading properly (two failed checks in a row)
* started but never finished

It does not roll anything back or change your plugins. It tells you what happened so you can act.

= Free features (no account, no subscription, no time limit) =

Everything below is part of the plugin, runs on your site, and contacts no outside server:

* Watching the plugins you choose for failed updates
* Email alerts sent with your site's own WordPress mail (works with SMTP plugins such as WP Mail SMTP or FluentSMTP)
* The Update problems log on your site (the newest 50 problems)
* A Site Health check for update problems in the last 7 days, plus an Info section
* A mail plugin check and a Send test email button
* A list of recent plugin deactivations, so a plugin switched off by hand is not blamed on an update
* A WP Toolkit Smart Update status note (detection only; nothing is switched)
* A Support tab with links to the ParsonsHosting help center and ticket page

These features stay available whether or not you ever use the optional services, and after any trial or subscription ends.

= Optional paid services (ParsonsHosting Alert Service) =

Two optional services run on ParsonsHosting servers for things a plugin cannot do from inside your site: checking it from outside, and sending a text to your phone. Both are off unless you turn on "Allow Update Monitor to contact ParsonsHosting servers" and connect a site key.

* **Outside site-down check** - $5.99 per month. ParsonsHosting servers check your site from outside and email you if it stops answering, including when PHP or the database is down and WordPress cannot send mail. Included at no extra cost with ParsonsHosting hosting.
* **Text message alerts** - $5.99 per month, the same price on any host, including ParsonsHosting hosting. A text to your phone when an update to a plugin you watch has a problem. Failed plugin update alerts only, no marketing texts. You add your mobile number on the Optional services screen (US and Canadian numbers only), tick an optional consent box, and finish by replying YES to a confirmation text. Message frequency varies. Message and data rates may apply. Reply HELP for help or STOP to opt out. See the SMS Terms: https://parsonshosting.com/sms-terms/

Subscription and trial terms:

* Each paid service starts with a 7-day free trial. A payment card is required to start the trial.
* After the trial, each service auto-renews at $5.99 per month until you cancel. Cancel any time in the ParsonsHosting client area; cancel before the trial ends and you are not charged.
* Paid subscriptions give ongoing access to the live service, month to month.
* When a trial or subscription ends, only that service stops. Every free feature keeps working.
* A ParsonsHosting account is needed to subscribe. The addresses that get site-down emails are managed in the ParsonsHosting client area. Phone numbers for text alerts are added in the plugin, and replying STOP to a text ends texts to that number.
* Subscribers, including trial users, get priority support.

The same free and paid split is shown in the plugin under Update Monitor > Optional services.

== External services ==

This plugin connects to one external service, the optional **ParsonsHosting Alert Service**, run by ParsonsHosting (https://parsonshosting.com/). It does not contact it, or any other ParsonsHosting server, unless you do both of these on the Update Monitor > Optional services screen:

1. tick "Allow Update Monitor to contact ParsonsHosting servers" (off by default) and save, and
2. paste a site key from the ParsonsHosting client area and click Connect.

Turning the permission off removes the saved site key from your site at once and stops all contact. Disconnecting does the same.

The service is used to check your site from outside, to send site-down emails, and to send text message alerts. Requests go to `https://license-api.parsonshosting.com/update-monitor/v1/` over HTTPS with certificate checks on:

* `connect` - when you click Connect. Sends your site key, site address (URL), and WordPress, PHP and Update Monitor versions.
* `status` - once a day while connected, and when you click Check status. Sends your site key and site address.
* `watch` - when an update to a watched plugin starts and the site-down service is active. Sends your site key, site address, the plugin's slug, old and new version, and the start time, so the service can check the site from outside a few minutes later.
* `disconnect` - when you click Disconnect. Sends your site key and site address.
* `event` - only when the text message alerts service is active and an update to a watched plugin has a problem. Sends your site key, site address, a report ID, the plugin's name, slug, old and new version, and the problem types (for example "caused a fatal error"). It does not send the error details.
* `sms_subscribe` - only when you tick the text alerts consent box and click Send confirmation text. Sends your site key, site address, the mobile number you typed and the fact that you consented. The number is not saved on your site.
* `sms_remove` - when you click Remove next to a number. Sends your site key, site address and the last two digits of that number.
* `test_alert` - when you click a free test button (Send test site-down email or Send test text). Sends your site key, site address and which kind of test you asked for. No phone number is sent; the test text goes to a number you already confirmed.

Update problems found on your site stay in the local log. They are not sent to the service unless the text message alerts service is on for your site, and then only as described for `event` above. The plugin never sends WordPress user accounts, passwords, email addresses, post content, server file paths or other plugins' settings. Once connected, the site-down service also requests your site's public home page from ParsonsHosting servers at regular intervals.

The service keeps check results, update-start notices, failed-update reports and email and text delivery records for 90 days and short incident summaries for 12 months. A site's records, including saved phone numbers, are deleted 30 days after its service ends. If you reply STOP, ParsonsHosting keeps a record that the number opted out so it is honored. Site-down emails are sent through SendGrid (https://sendgrid.com/), and text messages through Twilio (https://www.twilio.com/); each processes the recipient address or number and the message on ParsonsHosting's behalf. Mobile numbers and consent are not shared with third parties for marketing.

* Terms of Service: https://parsonshosting.com/terms-of-service.html
* Privacy Policy: https://parsonshosting.com/privacy-policy/
* SMS Terms: https://parsonshosting.com/sms-terms/

The Support tab and help links only open parsonshosting.com pages in your browser when you click them; the plugin itself does not request them. After an update to a watched plugin, the plugin requests your own site's home and login pages (a loopback request to your own server) to check that they still load.

== Installation ==

1. Install and activate the plugin from Plugins > Add New, or upload the folder to `/wp-content/plugins/`.
2. Open Update Monitor in the admin menu.
3. Tick the plugins to watch, check the email addresses, and click Save.
4. Click Send test email to check that emails reach you.

Activating the plugin watches nothing, changes no auto-update setting and contacts no server until you choose to.

== Frequently Asked Questions ==

= Is it free? =

Yes. Watching plugins, the Update problems log, Site Health and email alerts are free with no time limit. Only the optional outside site-down check and text message alerts are paid services.

= What happens after the 7-day trial? =

If you do not cancel, each service auto-renews at $5.99 per month. If you cancel, or the subscription ends, that service stops and everything free in the plugin keeps working.

= Do I need ParsonsHosting hosting? =

No. The plugin and the optional services work on any host. On ParsonsHosting hosting the outside site-down check is included at no extra cost. Text message alerts are $5.99 per month on any host, including ParsonsHosting hosting.

= What do the text messages say, and when are they sent? =

Only when an update to a plugin you watch has a problem, for example "ParsonsHosting: Plugin update failed on example.com: Contact Form 7. Details are in the Update problems log on your site. Reply STOP to opt out." You also get a confirmation text when you sign up and replies when you send HELP or STOP. No marketing texts. Text alerts do not report a site that is down; the outside site-down check does that by email.

= Can I try the alerts before a real problem happens? =

Yes. With a service on, the Optional services screen has a button to send a free sample: Send test site-down email and Send test text. Each service allows 3 free test messages per site. Every test is labeled TEST, says nothing is wrong, and the screen shows how many are left (for example "3 of 3 left"). The count is kept on ParsonsHosting servers, so it does not reset if you reinstall the plugin. A test text goes only to a number you have already confirmed by replying YES. Tests do not count toward your real text alert limits, and real alerts keep working after the free tests are used.

= How do I stop the texts? =

Reply STOP to any text, or click Remove next to the number on the Optional services screen. Reply HELP for help or START to join again.

= Does it roll back failed updates? =

No. It only tells you what happened. Restoring a backup or switching the plugin off usually gets a site back.

= Does it change my auto-update settings? =

Only if you tick "Also turn on WordPress auto-updates for plugins I add to the watch list". It is off by default, and the plugin never turns auto-updates off.

= What does it do with WP Toolkit? =

If WP Toolkit is connected to the site, the plugin shows a short status note. Smart Update is managed in WP Toolkit. Update Monitor also checks plugin versions that change without a normal WordPress update run.

= Why did I not get an email? =

Emails use your site's WordPress mail. If your server's mail is not set up, use a mail plugin such as WP Mail SMTP or FluentSMTP, then use Send test email. Problems are always recorded in the Update problems log and Site Health.

= How do I disconnect the optional services? =

Click Disconnect, or untick "Allow Update Monitor to contact ParsonsHosting servers", on the Optional services screen. Either one removes the site key from your site. Cancel billing in the ParsonsHosting client area, and reply STOP to a text (or click Remove first) if you no longer want texts.

= Where can I get help? =

Use the Support tab or https://parsonshosting.com/knowledgebase. Opening a ticket requires a ParsonsHosting account.

== Screenshots ==

1. Watch list with mail delivery check and the free and optional summary.
2. The Update problems log.
3. Optional services: free features, prices, trial terms, text alerts and the permission switch.
4. Support tab.

== Changelog ==

= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 1.0.0 =
First public release.
