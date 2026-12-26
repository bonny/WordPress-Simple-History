# Simple History – Track, Log, and Audit WordPress Changes

Contributors: eskapism, wpsimplehistory
Donate link: https://simple-history.com/sponsor/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=sponsorship&utm_content=readme_donate_link
Tags: history, audit log, event log, user tracking, activity
Tested up to: 7.2
Stable tag: 5.39.1
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Track changes and user activities on your WordPress site. See who created a page, uploaded an attachment, and more, for a complete audit trail.

## Description

Trusted by 300,000+ WordPress sites, rated 4.9 stars with [450+ five-star reviews](https://wordpress.org/support/plugin/simple-history/reviews/?filter=5), actively developed for 10+ years, and translated into 15+ languages.

Simple History is the complete audit log for WordPress. It tracks every meaningful change — content edits, user logins, plugin updates, security events, and more — so site owners, teams, agencies, and developers always know who did what and when. Just install and activate; no configuration required.

Every event is written to be read: plain language like _Updated page "About us"_, relative timestamps such as "5 minutes ago", and before/after comparisons instead of raw data dumps.

### 🔍 How Simple History Helps in Real Situations

**Track what's happening on your site**
_"Has anyone done anything today? Ah, Sarah uploaded the new press release and created an article for it. Great — now I don't have to do that."_

**Identify issues and debug faster**
_"The site feels slow since yesterday. Has anyone done anything special? ... Ah, Steven activated 'naughty-plugin-x', that must be it."_

**Keep freelancers & agencies accountable**
_"I hired a developer to optimize my site. But did they actually do anything? A quick glance at Simple History shows me exactly what they worked on."_

**Spot suspicious activity early**
_"I see three failed logins from an unfamiliar IP address overnight. Let me click the IP to check all activity from that address — just those attempts, nothing else. Good to know."_

### ✨ What Simple History Tracks

#### Security & Monitoring

-   Failed user logins with IP tracking and filtering by type (wrong password vs. non-existent username)
-   Core file integrity checks against official checksums
-   Forced security auto-updates from WordPress.org
-   Site Health status changes
-   Admin page access denied events

#### Content & Users

-   Posts, pages, and custom post types — create, edit, delete, and homepage assignment
-   Attachments with image edit details (crop, rotate, flip, scale) and thumbnail previews
-   Taxonomies with detailed diffs of name, slug, description, and parent
-   Comments, menus (with item-level detail), and widgets
-   User profiles, logins, logouts, and role changes
-   Notes — the collaboration feature in WordPress 6.9

#### System & Updates

-   Plugin lifecycle: install, update, activate, deactivate, delete, and auto-update toggle
-   Theme install, update, activate, switch, and delete
-   WordPress core updates (manual and automatic)
-   Translation and language pack updates
-   Available update notifications
-   Settings and option screen changes

#### Privacy & Compliance

-   Privacy data export and user data erasure requests
-   Privacy page changes
-   IP addresses are masked by default: the last part is removed before storing
-   Sets no cookies and loads no external fonts
-   WordPress AI plugin activity is logged without ever storing API keys or prompt content

### 🔌 Built-in Third-Party Plugin Support

Simple History includes built-in logging for:

-   **Two Factor** – Logins are logged when the two-factor code is accepted, with the method used, and wrong codes as failed logins
-   **Wordfence** – Whether a login used two-factor authentication and which method, and wrong codes as failed logins
-   **Kadence Security (formerly Solid Security)** – Wrong two-factor codes as failed logins
-   **WordPress AI plugin** – Feature toggles, AI provider and model changes, and connector approval requests, grants, and revocations
-   **Jetpack** – Module activations and deactivations
-   **Advanced Custom Fields (ACF)** – Field group and field changes
-   **User Switching** – User switch events
-   **WP Crontrol** – Cron event and schedule changes
-   **Enable Media Replace** – File replacement details
-   **Limit Login Attempts** – Login attempts, lockouts, and config changes
-   **Redirection** – Redirect and group changes, global settings
-   **Duplicate Post** – Post and page cloning
-   **Beaver Builder** – Layout, template, and settings saves

Plugins that log to Simple History themselves include my [CMS Tree Page View](https://wordpress.org/plugins/cms-tree-page-view/) (page moves and new pages) and [Simple SEO](https://wordpress.org/plugins/simple-seo/) (SEO title and description changes, with before and after).

Is your plugin missing? Plugin authors can add support using the [logging API](https://simple-history.com/docs/logging-api/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_logging_api).

### 💬 What Users Say

[450+ five-star reviews](https://wordpress.org/support/plugin/simple-history/reviews/?filter=5) on WordPress.org:

-   _"So far the best and most comprehensive logging plugin"_ – [@herrschuessler](https://wordpress.org/support/topic/so-far-the-best-and-most-comprehensive-logging-plugin/)
-   _"The best history plugin I've found"_ – [Rich Mehta](https://wordpress.org/support/topic/the-best-history-plugin-ive-found/)
-   _"Fantastic plugin I use on all sites"_ – [Duncan Michael-MacGregor](https://wordpress.org/support/topic/fantastic-plugin-i-use-on-all-sites/)
-   _"It is a standard plugin for all of our sites"_ – [Mr Tibbs](https://wordpress.org/support/topic/it-is-a-standard-plugin-for-all-of-our-sites/)

### 🚀 View Your Log Everywhere

Simple History starts tracking instantly after activation — no setup needed. It even imports recent activity so your log isn't empty on day one. Access your log from:

-   **Dashboard widget** – Activity stats summary and recent events
-   **Admin bar quick view** – Dropdown with latest events on any admin page
-   **Command palette** – Type "Simple History" to jump to the log for the current post
-   **Dedicated admin page** – Full log with search, filters, and insights sidebar
-   **Email reports** – Weekly summary delivered to your inbox
-   **RSS feed** – Password-protected feed for your favorite reader
-   **WP-CLI** – Command-line access for automation and scripting
-   **REST API** – Programmatic access for custom integrations

### 📧 Weekly Email Reports – Stay Informed Without Logging In

[Weekly email reports](https://simple-history.com/features/email-reports-weekly/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_email_reports) deliver a summary of your site's activity every Monday morning — total activity, daily breakdown, key metrics (logins, content updates, plugin changes), and direct links to the full log.

Perfect for site owners, agencies managing client sites, and teams who need regular updates without logging in. Enable it in settings and [see what the email looks like](https://simple-history.com/features/email-reports-weekly/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_email_reports#example) before turning it on.

### 🛠️ For Developers & Power Users

-   **WP-CLI** – [List, search, and export events](https://simple-history.com/features/wp-cli-commands/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_wp_cli_commands) from the command line — perfect for automation and managing multiple sites
-   **REST API** – Full programmatic access to query the log and add custom events. See the [documentation](https://simple-history.com/docs/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_overview)
-   **Logging API** – [Log your own events](https://simple-history.com/docs/logging-api/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_logging_api) from themes and plugins with a single line of code
-   **RSS feed** – Subscribe to changes using any feed reader
-   **AI & agent-friendly** – The REST API and RSS feed make Simple History accessible to AI agents and automated workflows like Claude Code
-   **Stealth Mode** – Run Simple History completely hidden from the admin interface via code; [Premium](https://simple-history.com/add-ons/premium?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_stealth_mode) adds a GUI. Ideal for agencies and client sites

### 🔆 Extend with Add-ons

#### [Simple History Premium](https://simple-history.com/add-ons/premium?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_premium)

**Alerts & Notifications** – Get notified instantly via Email, Slack, Discord, or Telegram when important events occur. Start quickly with preset rules for common scenarios or build custom rules filtered by event type, user, role, and log level.

**Log Forwarding** – Stream events to external destinations: local log files, syslog servers (UDP/TCP/TLS), Datadog, Splunk, webhooks, or external MySQL/MariaDB databases. Perfect for centralized logging, compliance, and backup.

**Enhanced Controls** – Custom retention periods (or keep logs forever), CSV/JSON export of filtered search results, post activity panel in the block editor, custom log entries for team decisions, stealth mode GUI, logger control to fine-tune which events are recorded, and an ad-free experience.

#### [WooCommerce Logger](https://simple-history.com/add-ons/woocommerce/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=addons&utm_content=readme_addon_woocommerce)

Track WooCommerce activity: orders, refunds, stock changes, product updates, pricing adjustments, settings modifications, and coupon usage.

#### [Debug and Monitor](https://simple-history.com/add-ons/debug-and-monitor/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=addons&utm_content=readme_addon_debug_monitor)

Monitor outgoing HTTP requests and emails, debug API calls, and see what's happening under the hood. Essential for developers and support teams.

### 💚 Sponsor this project

If you like this plugin please consider [sponsoring the development of the free plugin](https://simple-history.com/sponsor/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=sponsorship&utm_content=readme_sponsor_footer). The plugin has been free for over 10 years and will continue to be free.

## Frequently Asked Questions

### Is the plugin free?

Yes! Simple History has been free for over 10 years and will remain free. To support development and unlock extra features, you can purchase the premium add-on. [View premium features](https://simple-history.com/premium/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=addons&utm_content=readme_addons_overview).

### How do I view the log?

You can access the log in multiple ways:

-   The **dashboard** widget with activity stats summary
-   A **dedicated log page** in the WordPress admin area
-   The **admin bar** quick view dropdown on
-   The **WordPress command palette** – type "Simple History" to jump to the log for the current post

### Can I change where the History menu appears in WordPress admin?

Yes! You can customize the menu position in the plugin settings. Choose between showing Simple History at the top or bottom of the main menu, or inside the dashboard menu or tools menu.

### Do I need coding skills to use the plugin?

No! Just install and activate the plugin, and it will start collecting activity logs automatically.

### Where is the log stored?

The log is stored in your WordPress database.

### Can I export the log?

Yes, you can export logs in **CSV** or **JSON** format for further analysis.

### Is it compatible with other plugins?

Yes! Simple History supports many popular plugins out of the box. Additionally, developers can integrate it with any plugin using the [Logging API](https://simple-history.com/docs/logging-api/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_faq_api).

### Does Simple History log the WordPress AI plugin?

Yes. When the official WordPress AI plugin is active, Simple History logs when AI features are turned on or off, when a feature's AI provider or model changes, and when plugins or themes request, are granted, or lose access to an AI provider on the Connector Approvals screen.

API keys and AI prompt or response content are never logged — those stay in the AI plugin's own settings.

### Will this plugin slow down my website?

No, Simple History is lightweight and optimized for performance. Most logging occurs in the WordPress admin area when a WordPress user performs an action.

By default, nothing is logged on the front end, ensuring visitors experience no impact on performance.

### Who can view the log?

Access to the log depends on the user's role:

-   **Administrators** can view all logged events.
-   **Editors** can see events related to posts and pages.

### Can I exclude certain users from being logged?

Yes, you can exclude users based on **role** or **email** using the [`simple_history/log/do_log`](https://simple-history.com/docs/hooks/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_hooks#simplehistorylogdolog) filter.

For more details, check the [hooks documentation](https://simple-history.com/docs/hooks/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_hooks#simplehistorylogdolog).

### How long is the history kept?

By default, logs are stored for **30 days**. Sites that installed Simple History before version 5.25.0 keep **60 days**.

Upgrade to [Simple History Premium](https://simple-history.com/add-ons/premium?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_premium) to change this using a GUI.

### Can I track changes made by specific users?

Yes! You can **filter logs by username**, making it easy to track individual activity.

### Is this plugin GDPR compliant?

GDPR compliance depends on **how you use the plugin** and how you handle collected data. WordPress guidelines prohibit plugins from making legal compliance claims, so you should review your site's data policies to ensure compliance.

What Simple History does by default:

-   ❌ Loads no Google Fonts
-   ❌ Sets no cookies
-   ❌ Keeps no data in the browser's local storage
-   ✅ Masks IP addresses: the last part is removed before storing (192.168.1.x; IPv6 addresses keep only the first half)
-   ✅ Looks up an IP address at ipinfo.io only when an administrator clicks it

The log can contain personal data (called personal information in some laws), such as usernames, email addresses and masked IP addresses. A masked IP address can still be linked to a person through the rest of the log entry. Which privacy laws apply, and what they require, depends on your site, so mention the activity log in your privacy policy. Simple History adds suggested text for this under Settings → Privacy → Policy Guide.

For more information, see our support page [GDPR and Privacy: How Your Data is Stored in Simple History](https://simple-history.com/support/gdpr-and-privacy/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_gdpr_support).

## Screenshots

1. The main event log: a clear timeline of who did what on your site, when, and from where — alongside a sidebar with daily activity and your most active users.

2. Content changes show a full before/after diff, so you can see exactly which words were edited on a post or page — not just that something changed.

3. User events capture every change to a profile: first and last name, display name, website, role, and more — with the previous value preserved next to the new one.

4. Every plugin install, activation, and deactivation is logged with author, version, source, and a link to the plugin — so you always know what's running on your site.

5. Click any IP address to see where it came from — hostname, organisation, city, and country — then filter every event from that IP or subnet in one click. Ideal for investigating failed logins.

6. Open any event to see the full details Simple History stores behind it: post IDs, user IDs, before/after values, and every other field — the complete audit trail for each entry.

7. History Insights shows a chart of daily activity, event counts for today, this week, and this month, and your most active users — all next to the log.

8. Stats and Summaries is a full reporting dashboard: breakdowns of users, posts and pages, plugins, media, and more — for any date range you choose.

9. Dashboard widget: a compact view of recent activity right on your WordPress Dashboard, so you see what's happened on your site without leaving the page you already check every day.

10. Weekly email reports keep you informed without logging in. Pick who receives the digest, preview it, or send a test email — all from the settings page.

11. The weekly digest itself: a clean summary of posts, users, logins, plugin changes, and more — delivered straight to your inbox.

## Changelog

✨ If you find Simple History useful ✨

-   [Sponsor the plugin to keep it free.](https://simple-history.com/sponsor/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=sponsorship&utm_content=readme_sponsor_footer)
-   [Add a 5-star review so other users know it's good.](https://wordpress.org/support/plugin/simple-history/reviews/?filter=5)
-   [Get the premium add-on for more features.](https://simple-history.com/add-ons/premium?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_premium)

> Experimental entries are gated behind the "Experimental features" checkbox under Simple History → Settings. Tick it to try them, then share feedback so we know what to ship for everyone.

### Unreleased

**Added**

-   Experimental: ask the log a question in your own words, such as "Who deactivated a plugin last week?", and the filters are set for you. It uses the AI provider connected under Settings → Connectors (WordPress 7.0 and later), and is shown only to administrators. Only your question and the names of the log's filters are sent to the provider, never any events.

**Changed**

-   Experimental features are marked with a small "Experimental" tag where they appear, and the list under Settings → General shows them all.
-   The boxes in the event log sidebar share one look: the same title size, spacing and edges, at most one button each, and a plain "Dismiss" link at the bottom. Boxes that need your attention, like failed emails or a missing license key, have a yellow edge. The sidebar is marked up as a landmark with proper headings for screen readers. The "Review this plugin" and "Need help?" boxes are now one box.

**Fixed**

-   The date filters in the event log follow your own time zone, like the dates shown next to each event. "Today", "Yesterday", "Last 7 days", months and custom ranges now mean days on your computer's clock, not the site's. Before, a custom range showed the day before each chosen date if your computer was set to a time zone west of UTC, such as in the Americas.

### 5.39.1 (December 2026)

The event log loads much faster on sites with large activity logs, and many filters and searches are faster too. Also fixes stats on database servers that are not set to UTC.
[Speed numbers and details in the release post](https://simple-history.com/2026/simple-history-5-39-1-released/)

**Changed**

-   Faster event log on sites with large logs: the default view's database query now takes 0.3 seconds with 98,500 events, down from 1.9.
-   Faster filtering on message type or context, for example together with a date range, on sites where events hold a lot of text.
-   Searching in event metadata takes about half the time on sites where events hold a lot of text.
-   Faster History Insights page on sites where events hold a lot of text.

**Fixed**

-   Missing database tables, for example after a site was duplicated, not being recreated when you open the log.
-   Settings, such as how many days events are kept, being reset when a missing database table is recreated.
-   Stats and email reports counting the wrong events when the database server is not set to UTC.
-   Failed logins in the detailed stats showing one IP address for all attempts with the same username.
-   Similar events being grouped and counted wrongly when you filter a log with imported or backdated events.
-   Pinned events not being shown first on sites that use SQLite.
-   Successful logins missing from the detailed stats on sites that use SQLite.
-   Database error when filtering the log on hosts that limit the size of database queries.
-   Database error in the REST API when filtering on an empty or invalid list of users.
-   Stats and the event log not working on databases that run in `ANSI_QUOTES` mode.

### 5.39.0 (December 2026)

A small release. Log files in the Local file channel are safer: the settings page checks if they can be downloaded from the web, and file names get a random suffix. Also fixes a loop of Premium alert emails and logging of Settings → Permalinks.
[More in the release post](https://simple-history.com/2026/simple-history-5-39-0-released/)

**Changed**

-   Tested on WordPress 7.2.
-   Posts of type `oembed_cache`, WordPress's hidden cache for embeds, are no longer logged. Together with Premium email alerts they could cause a loop of alert emails.
-   Local file channel: log file names end with a random suffix, like `events-2026-12-18-0123456789abcdef.log`, so they can't be guessed. Use the `simple_history/file_channel/filename_suffix` filter to keep the old names.
-   Event details show what an empty setting means, such as "Plain" for the permalink structure or "category (default)" for a permalink base.
-   Experimental — Failed email events say which plugin or function sent the email, how it was sent and the error code. Email addresses, subjects and message text are still not stored.

**Added**

-   Changes to the "Random base" permalink setting in WordPress 7.2 are logged.
-   Experimental — A warning when 1,000 or more emails are sent within an hour, with what sent them. Change the limit with the `simple_history/mail_volume/threshold` filter.

**Fixed**

-   Local file channel: the settings page checks if your log files can be downloaded from the web, and warns you if they can.
-   Local file channel: missing `.htaccess` and `index.php` files are added back to the log folder.
-   Changes made on Settings → Permalinks are logged again.
-   Uploading a plugin or theme zip no longer logs the zip as a created and deleted attachment.
-   Plugin auto-updates that WordPress rolls back now show why.

### 5.38.0 (December 2026)

Changes to user roles and capabilities are now logged on every site, and Tools → Erase Personal Data now also covers the log. Also new: find every event for a page from its menu, and failed plugin updates are logged as failed.
[Screenshots and details in the release post](https://simple-history.com/2026/simple-history-5-38-0-released/)

**Added**

-   **Role and capability logging**: roles created, renamed and deleted, and capabilities added or removed, including which plugin made the change. This was an experimental feature before.
-   **Personal data erasure**: Tools → Erase Personal Data removes the person's name, email address, IP address and browser details from log entries for things they did, and their email address from other entries about them. The entries themselves are kept. Personal data exports include activity about the person by others, and people without an account, like commenters, are found by email. This was an experimental feature before.
-   **Find events for this page** in the actions menu of post and page events.
-   Experimental — Option on your profile screen to open Simple History instead of the Dashboard after you log in.

**Changed**

-   AI agents can read the event log through the WordPress Abilities API when you turn on the new "Let AI agents read the event log" setting under Settings → General (WordPress 6.9 and later). It no longer needs experimental features, so if you used it before, turn the setting on.
-   Site Health events for a resolved issue now show what the issue was.
-   Searching the log for a page's title also finds events for its child pages.

**Fixed**

-   Plugin updates that fail while downloading or unzipping are logged as failed, with the error message and a link to the changelog. They were logged as successful updates, or not at all.
-   Changes to the administration email address in Settings → General are now logged, including the confirmation and the cancel.
-   Role changes made through the REST API, for example from apps and integrations, are now logged with the right roles.
-   Erasing a person's data could keep running without finishing on sites with a persistent object cache.
-   Event messages with a count use the singular for one item, like "1 capability", "1 WordPress core file" and "Removed 1 event".

**Security**

-   Plugin update events no longer store license keys that premium plugins put in their download address.

### 5.37.1 (December 2026)

Logins with Kadence Security two-factor authentication are logged again, and failed plugin updates show why they failed. Also fixed: WP-CLI core updates logged as automatic, and missing images on Bedrock sites.

**Fixed**

-   Logins with Kadence Security two-factor authentication were not logged since 5.35.0.
-   Images in the user card and IP address popover didn't load on sites with a moved wp-content folder, such as Bedrock installs.
-   WordPress updates run from WP-CLI were logged as automatic updates.
-   Failed plugin updates now have a "Show error message" link with the reason the update failed.
-   Unsticking an event that wasn't sticky returned an error in the REST API.
-   "Clear filters" left some exclusion filters from shared links and saved views in place, so events stayed hidden.

**Changed**

-   Password reset requests and resets show the IP address, like logins do.
-   Post edits no longer list the SEO scores that Yoast SEO and Rank Math recalculate on every save.
-   For developers: the REST endpoint that sends a test email report accepts only POST requests.
-   For developers: filtered event links built by the plugin now keep search, log level, initiator and exclusion filters.

### 5.37.0 (November 2026)

You can now filter the log by user role, for example to see only what administrators and editors did.
[Read more in the release post](https://simple-history.com/2026/simple-history-5-37-0-released/)

**Added**

-   **Role filter** for the event log. It uses the role the user had when the event happened.
-   For developers: `user_roles` and `exclude_user_roles` in the REST API, `Log_Query` and WP-CLI. Extra roles are stored as `_user_role_2`, `_user_role_3` and so on.

**Fixed**

-   Login, logout, password reset and User Switching events didn't store the user's role.

### 5.36.0 (October 2026)

Post edits are easier to read outside the log: Copy as JSON, log files and forwarded events list each changed field with its old and new value. This release also contains security fixes.
[Screenshots and details in the release post](https://simple-history.com/2026/simple-history-5-36-0-released/)

**Added**

-   Experimental — A short "Updated to Simple History X.Y.Z" line at the top of the log after an update, with how many new features and fixes it brought and a link to the release post. Premium updates get their own line.
-   Experimental — Premium customers see a message on the log page when a subscription payment didn't go through or the subscription is about to end, and sites with an expired Premium license see what's new in Premium since their version.

**Changed**

-   Post title, permalink, excerpt and content changes are separate fields with old and new values in the REST API, Copy as JSON and Copy as Markdown. For long posts, only the changed lines of the content are listed.
-   Premium and other add-ons check for updates only when WordPress itself checks for updates, so admin pages no longer wait for simple-history.com.
-   For developers: the `simple_history/post_logger/label_for_key` filter also gets the status, publish date, comment status, author and template labels of post changes. Labels are escaped, so return plain text.
-   For developers: the `simple_history/post_logger/post_updated/diff_table_output` filter no longer gets the title, permalink, excerpt, content and other changed fields, only the rows that callbacks add. `Post_Logger::extra_diff_record()` is deprecated and no longer used.

**Fixed**

-   Similar events didn't load on sites that use SQLite instead of MySQL with version 2.x of the [SQLite Database Integration](https://wordpress.org/plugins/sqlite-database-integration/) plugin.
-   Log files written by [Log Forwarding](https://simple-history.com/features/log-forwarding/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_changelog_log_forwarding) → Local Files now include what changed in each event, like the roles added and removed on a profile edit, not only the event message.
-   The one-click [weekly email](https://simple-history.com/features/weekly-email-report/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_changelog_weekly_email) offer and its confirmation now name everyone who will get the email, like the site admin, not only you.
-   Page template changes: the first template picked for a page wasn't logged, block themes showed the template slug instead of its name, and an extra row labelled "page_template_name" showed next to the Template row.
-   "Check again" on Dashboard → Updates now checks for new versions of Premium and other add-ons right away, instead of up to an hour later.

**Security**

-   Similar events now follow the same access rules as the log, so editors no longer see events like failed logins there.
-   Forwarded IP addresses, usernames and user agents are now capped in length, so a single crafted request can't fill the log.
-   IP addresses in Limit Login Attempts events are now anonymized and hidden from users who can't view IP addresses.
-   Plugin and theme file edits are logged only when WordPress accepts the edit.
-   Stealth Mode now also hides events in the REST API and Abilities API, and history links, notices and the command palette, from users outside the allowlist.
-   Hardened database queries and output escaping in the plugin stats and the category and settings events.
-   Line breaks and control characters in event text are escaped in the log file, so they can't add fake lines or change what a terminal shows.

### 5.35.0 (October 2026)

This release is about logins and privacy. Logins with two-factor authentication are logged when the code is accepted, IP addresses in the log are only shown to administrators, and there is suggested text about the log for your privacy policy. The weekly email settings got simpler too.
[Read more about it in the release post](https://simple-history.com/2026/simple-history-5-35-0-released/)

**Added**

-   Suggested privacy policy text for the activity log, under Settings → Privacy → Policy Guide.
-   Support for the Two Factor plugin: logins are logged when the two-factor code is accepted, not when the password is entered, and show whether two-factor authentication was used.
-   Logins on sites using Wordfence show whether two-factor authentication was used, and how: authenticator app, recovery code, passkey or remembered device.
-   Experimental — Emails that WordPress fails to send are logged as errors, and a notice in the sidebar and email settings shows how many failed in the last 30 days.
-   Experimental — WP-CLI events store the command, the server user and, for commands run over SSH, the masked IP address they came from. Nothing is shown in the log yet.

**Changed**

-   Weekly email settings have a "Site admin" checkbox that sends the email to the site's admin address and follows it when it changes, and adding more recipients no longer stops the email to the admin.
-   IP addresses in the log are shown only to administrators. Editors and other roles that can read the log no longer see them in events, event details, exports or search. The secret RSS feed still shows them.
-   IP addresses are described as masked instead of anonymized, since a masked address can still be linked to a person through the rest of the log entry.
-   XML export events say what was exported (all content or a post type) and show the author, category, date and status filters used, also for past exports.
-   Experimental — Role logger: removing capabilities from a role is a notice instead of a warning, and granting a capability that controls the site (such as `manage_options` or `install_plugins`), or creating a role with one, is now a warning.

**Fixed**

-   The IP address of people who comment is now masked like every other IP address in the log, and only administrators can see it. Earlier comment events keep the full address but are hidden from other roles.
-   Core files check no longer reports official WordPress files in the site's language or in English as modified, such as a German `wp-config-sample.php` on a site installed in English.
-   Image changes in event details, such as a new featured image, line up with the text changes above them.
-   Event details are easier to read on phones: each label sits above its value, and image thumbnails fit inside their column.
-   Wrong two-factor codes from the Two Factor, Kadence Security (formerly Solid Security) and Wordfence plugins are logged as failed logins.

### 5.34.0 (September 2026)

Too many events in your log to get an overview? The new _compact view_ may come in handy then. And Premium users get an even more compact view with the new _table view_, for digging into your events. There is also a new button that hides the sidebar, to give you full focus on the log with less distraction. [Read more about this and more in the release post →](https://simple-history.com/2026/simple-history-5-34-0-released/).

**Added**

-   [Table view](https://simple-history.com/features/table-view/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_changelog_table_view) for research and debugging sessions: sort, filter, compare two events side by side, and export (Premium).
-   "Hide sidebar" button next to the view switcher, so the event log can use the full width of the page. Each view remembers its own choice: the table view starts without the sidebar, the detailed and compact views with it.
-   Events can now be sorted by date, id, level, logger or event type through the REST API (`orderby` and `order`) and on the command line (`wp simple-history event list --orderby=id --order=asc`).
-   Events can be counted instead of listed through the REST API (`/events/aggregate`), grouped by date, level, logger or initiator. The same filters apply, so it counts exactly what the list would have shown.
-   Thumbnail on "Edited attachment" events, so you can see which image the event is about.
-   Links on tips in the sidebar and dashboard widget, pointing to the documentation or feature page for what the tip describes.

**Changed**

-   The compact event log view is no longer experimental. The Detailed/Compact switch is now available to everyone from the event log page.
-   Custom field changes on posts name the fields that changed instead of only counting them.
-   Custom field and term changes on posts are included in event details from the REST API and WP-CLI.
-   New installs get a notice a few days before their oldest events are cleared out for the first time. It explains why, mentions that you can export your log, and stays until you close it.

**Fixed**

-   Sorting the event log oldest first now works. `order=asc` was accepted and then ignored on the default event listing, which returned newest first anyway.
-   The "new events" count above the log now respects your filters. With "Hide my own events" on, or event types hidden, it counted events the list would never show — so it could announce new activity and then show you nothing when you clicked it.
-   Changed post excerpts are labelled "Excerpt" instead of the raw field name.
-   Custom field changes made in the block editor's meta boxes, like the Custom Fields panel, are now logged.
-   Empty custom fields that some plugins create when a post is first saved are no longer listed as added.
-   Internal keys from Advanced Custom Fields no longer clutter the list of changed custom fields.
-   Tips that mention Premium are hidden on sites that have turned promotional messages off.
-   Image thumbnails on media events name the image for screen reader users.
-   Weekly email with no recipients set was never sent. It now goes to the site admin email until you add recipients, and the settings page tells you so.
-   Test email is sent to the weekly email's recipients instead of to you, and the button says who that is.
-   Experimental — Role and capability changes a plugin makes on its own, such as after an update, are credited to WordPress instead of whoever was logged in, and name the plugin that made them.

**Security**

-   Database errors from the event log no longer include the database's own error message in the API response. Reading the log needs a lower capability than most things in WordPress, and a MySQL error names tables and columns.

### 5.33.0 (September 2026)

The weekly email is redesigned. It opens with a summary of your week, and every number links to its events. Events by WordPress and visitors are no longer credited to the logged-in admin, and Redirection logging works again with Redirection 5.10. And some minor fixes here and there.
[Read more about it in the release post](https://simple-history.com/2026/simple-history-5-33-0-released/)

**Added**

-   Weekly email can now be turned on with one click from the welcome notice, the welcome log entry and the log sidebar (yup, we really like the weekly email, and we think you will too!).
-   Experimental: Compact view for the event log, which fits more events on the screen.

**Changed**

-   Weekly email design updated:
    -   wider layout, section icons, clickable numbers linking to matching events, shorter captions and a single "Nothing to report" line for empty sections.
    -   now includes a plain-text version, so it's less likely to end up in spam.
    -   opens with a short summary of the week: event count, change from last week, failed logins and most active user.
    -   ...and closes with a tip.
-   WordPress, WP-CLI, anonymous user and "other" cards link to their events for all users.
-   Repeated edits of the same Simple History setting are grouped into one row.
-   "Similar events" link is now an expand/collapse control that keeps keyboard focus.
-   Event details line up with the event text, and long labels wrap instead of pushing values off-screen.

**Fixed**

-   Redirection plugin events are logged again with Redirection 5.10.0 and later.
-   Events by WordPress or visitors (update checks, failed logins, scheduled tasks) are no longer attributed to the logged-in administrator.
-   Event log loads its first page faster (fixed debounce effect).
-   Loading placeholders and the date dropdown no longer shift while the log loads.
-   Admin bar quick view shows a message when events can't be loaded.

**Security**

-   Redirection events can no longer be added to the log by users without permission to manage redirects.

### 5.32.0 (September 2026)

Expandable diffs, a "View revision" link that opens the exact revision a change created, and a fix for failed application password logins flooding the log.
[Read more about it in the release post](https://simple-history.com/2026/simple-history-5-32-0-released/)

**Added**

-   Long diffs can be expanded in place with an "Expand diff" button.
-   Note events carry the same action links as the page or post the note belongs to.
-   Experimental — "Hide events of this type" in an event's actions menu removes that event type from the current list. Hidden types show as removable chips above the list and never change what gets logged.

**Changed**

-   Post and page events link to the revision the change created, labelled "View revision". On WordPress 7.1 and later it opens the editor's visual revision view.
-   Site icon changes show the old and new icon as images, side by side, instead of attachment IDs.
-   Action links below events are grey until the event is hovered or focused, and separated by a dot in the dashboard widget.
-   When a license key has reached its activation limit, the settings page explains why and how to free it up from the Lemon Squeezy "My orders" page.
-   Experimental — Event fields sent to AI tools through the WordPress Abilities API carry readable labels and descriptions, following the [output schema conventions added in WordPress 7.1](https://make.wordpress.org/core/2026/07/31/abilities-api-improvements-in-wordpress-7-1/).

**Fixed**

-   Relative times ("2 minutes ago") could be off by the site's UTC offset.
-   "Copy event message" and "Copy as Markdown" copied the site's time instead of the time shown in the log.
-   Content diffs use the same green and red as WordPress core's revision screen. Some events used a different set.
-   "Edited your profile" events no longer appear when nothing changed. The block editor saves editor preferences to your user record, and each save was logged as a profile edit.
-   Notes inside a block (WordPress 7.1) no longer show a literal `<br>` tag, and a note starting with an @mention no longer has it glued to the next word.
-   Reaction emoji no longer show as broken images when the site's emoji image host is unreachable.
-   Failed application password logins are throttled, grouped, filtered and counted like other failed logins. A brute-force attack against the REST API could previously flood the log.
-   Featured image changes on posts no longer show raw "thumb_id" and "thumb_title" rows, show "None" on the empty side, load small thumbnails, and are included in the structured event details.
-   Uploading a zip over an installed theme or plugin is logged as an update, downgrade or reinstall, instead of as a new install.

**Security**

-   Misc security hardening.

### 5.31.0 (August 2026)

🎨 Site Editor changes are now logged — templates, template parts, site-wide styles, patterns, navigation menus and fonts. This release also adds support for the official **WordPress AI plugin**, so you can see which plugins and themes have been granted access to which AI providers, plus a round of security hardening and the usual fixes.
[Read more about all changes in the release post](https://simple-history.com/2026/simple-history-5-31-0-released/)

**Added**

-   Site Editor changes are now logged: templates, template parts, site-wide styles, patterns, navigation menus and fonts, including changes made outside the block editor. Resetting a template to the theme default is logged as a reset, not a deletion.
-   Support for the official WordPress AI plugin: Simple History now logs when AI features are enabled or disabled, when a feature's AI provider or model is changed, and when plugins or themes request, are granted, or lose access to AI providers on the Connector Approvals screen. API keys and AI prompt content are never stored in the log.
-   `--format=json` and `--format=yaml` on `wp simple-history info`, so a deploy or CI script can check that Premium is active and licensed.
-   Experimental — Activity log is now available to AI tools and automation through the WordPress Abilities API (WordPress 6.9+). Read-only — nothing exposed can change or delete log entries.

**Changed**

-   Tested on WordPress 7.1.
-   Theme update events now name the version the theme went from and to, the way plugin update events already did.
-   Experimental — Role events no longer list every capability in the details panel when there are more than 10; the count stays in the event message and the full list in the event context.

**Fixed**

-   "Deleted user" events showed a blank id, email and login instead of the details of the removed user.
-   Personal data export requests were logged whatever their status, not only when newly requested.
-   `wp simple-history info` never showed the license line on sites with Premium active.
-   Event counts are now grouped for your locale — "187 304 events" rather than "187304 events" — in the log header, the stats bar, pagination and grouped-event counts.
-   Backfill notice showed a stray `&nbsp;` in its item counts on locales that separate thousands with a space.
-   "Today" and "Yesterday" date dividers, and the "Today" label on each event, switched over at UTC midnight instead of your own midnight, so recent events could show the wrong day.
-   Welcome notice shown after install no longer appears on the history page it links to, so its "Take a look" link always goes somewhere.
-   Log now shows the real reason it failed to load instead of "Unknown error" — on most sites every error detail was being discarded before it reached the screen.
-   Database errors while loading the log now name the problem, so you can act on it or pass it to your host.

**Security**

-   Comment content is escaped before it reaches the event details panel, so a comment can no longer put markup into the log.
-   RSS feed no longer breaks when logged content contains the `]]>` character sequence, which anyone able to leave a comment could trigger.
-   Colour values from the theme customizer are validated before being drawn as a swatch, so a theme with a permissive colour setting cannot inject CSS into the log.
-   CSV exports treat tab and carriage return as formula triggers, alongside the `=`, `+`, `-` and `@` already covered.
-   Additional escaping and input validation across the options, theme and media loggers.
-   Referring URL stored with every event now has secret-looking query string values masked, the way Detective Mode already masked the URLs it stores.
-   Masking now also covers session, bearer, credentials and private key field names.

### 5.30.0 (August 2026)

👍 Two experimental features graduate in this release: **event reactions** and the **header status bar**, which shows the status of your current settings at a glance — how long history is kept, whether email reports and alerts are on, and where logs are forwarded. This release also includes a round of security hardening and some miscellaneous fixes.
[Read more about all changes in the release post](https://simple-history.com/2026/simple-history-5-30-0-released/)

**Added**

-   "Plugin info" action link on plugin update-available events, so you can quickly check what an unfamiliar plugin is without leaving the log.
-   "Find events from the same IP address" in an event's actions menu, alongside the existing user and event-type filters.
-   Changes to more Simple History settings are now logged: Email Reports, the Experimental features toggle, and add-on license keys (key values are never stored in the log). (And yes – it was a bit funny that the plugin that logs changes to other plugins didn't log its own settings changes!)
-   WP-CLI: `--metadata_search` and `--ai_only` options on `wp simple-history list`, matching the metadata search and AI filter in the GUI.
-   WP-CLI: AI attribution columns (`ai_agent`, `ai_detected_via`, `ai_application`) on `wp simple-history list`, showing which AI tool made a change and how it was detected.
-   Header now shows "Stealth mode: on" while stealth mode is hiding Simple History from other users, including other administrators.

**Changed**

-   Reactions graduated from experimental and are now on by default — react to events with a 👍 (disable in Settings → General). Premium adds ❤️ 🎉 🚀 and more reaction types.
-   Header settings/info bar is graduated from experimental and now shows for all admins — a glance at how long history is kept, whether email reports and alerts are on, and where logs are forwarded, with each one linking straight to its setting.
-   Checkbox settings now show as On/Off (instead of 1/0) in the "Modified settings" log details.
-   Settings changes are now detected across all save mechanisms (Settings API, direct option updates, and REST) and recorded as a single event.
-   Large or structured settings are now logged as "changed" without storing their full value, keeping the log readable.
-   Developers: `simple_history/user_can_clear_log` now defaults to whether the user can manage settings, instead of always allowing it. The "Clear log" button is unaffected for administrators.
-   Exporting the log as HTML is faster on sites with large activity logs.

**Deprecated**

-   WP-CLI: `wp simple-history event search` — use `wp simple-history event list --search=<term>` instead. The old command still works but will be removed in a future version.

**Fixed**

-   WP-CLI: `wp simple-history event search` always returned zero results.
-   WP-CLI: `--fields` on `wp simple-history list` ignored column names written with a space after the comma.
-   PHP 8 fatal error when a setting was changed by a request without a referrer, such as from the REST API or WP-CLI. [#649](https://github.com/bonny/WordPress-Simple-History/pull/649)
-   Untranslatable strings in the statistics view and the weekly email report. [#672](https://github.com/bonny/WordPress-Simple-History/pull/672)
-   Invalid date or month filter values now return a clear error (HTTP 400 in the REST API, a friendly message in WP-CLI) instead of a server error.
-   RSS feed no longer breaks when its address contains a date filter it can't read — for example an older feed URL saved in a feed reader. It now returns an empty feed instead of an error.
-   Removed an unnecessary database query on every admin page load (a leftover from the one-time history backfill check).
-   Dashboard widget now shows an error message with details when the log can't be loaded (for example when the REST API is blocked), instead of loading placeholders forever.
-   Fatal error on WordPress 6.3 when saving a post that creates a revision.
-   Post update events now link to the revision they created. (The link had been missing since the feature was added in 5.16.0!)
-   PHP warning when logging a comment whose post has been deleted. Such events now read "a comment to (deleted)" instead of showing an empty title.
-   "Filter events: This IP" in the IP address popover did nothing when used from the dashboard widget — it now opens the event log filtered to that address.
-   Filtering by IP address now finds events by any address recorded for them, not just the one the web server saw. On sites behind a proxy or load balancer the visitor's real address is read from a forwarding header, and filtering by it previously returned nothing.
-   Experimental — Failed XML-RPC logins no longer create a duplicate "failed application password" entry alongside the regular failed-login entry.

**Security**

-   Looking up a person's username, email address and roles from the user card now follows WordPress's own rule and requires permission to list users. Who performed an event is still shown to everyone who can read that event.
-   REST API endpoints now require the same permission as opening the history page.
-   Detective Mode masks more field names — passwords, tokens, secrets and card numbers — and now also covers nested values, query strings and command line arguments.
-   Clearing the log, exporting it and regenerating the RSS feed address now also require permission to manage settings.
-   Event text escaping is now consistent across the media, categories, user and comments loggers, and in exported HTML files.

See [CHANGELOG.md](https://github.com/bonny/WordPress-Simple-History/blob/main/CHANGELOG.md) for the full changelog.
