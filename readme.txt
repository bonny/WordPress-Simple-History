# Simple History – Activity Log and Audit Trail for WordPress

Contributors: eskapism, wpsimplehistory
Donate link: https://simple-history.com/sponsor/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=sponsorship&utm_content=readme_donate_link
Tags: activity log, audit log, event log, user tracking, activity
Tested up to: 7.2
Stable tag: 5.39.1
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

See who changed what on your WordPress site: page edits, logins, plugin updates, settings and more, in a log that is easy to read.

## Description

Used on 300,000+ WordPress sites, rated 4.9 stars with [470+ five-star reviews](https://wordpress.org/support/plugin/simple-history/reviews/?filter=5), developed since 2010 and translated into 20+ languages.

Simple History is an activity log for WordPress. It records content edits, logins, plugin updates, security events and more, so site owners, teams, agencies and developers can see who did what and when. Install and activate it, and it starts logging. There is nothing to set up.

Every event is written to be read: plain language like _Updated page "About us"_, relative times such as "5 minutes ago", and before and after values instead of raw data.

### How Simple History helps in real situations

**Track what's happening on your site**
_"Has anyone done anything today? Ah, Sarah uploaded the new press release and created an article for it. Good, now I don't have to do that."_

**Identify issues and debug faster**
_"The site feels slow since yesterday. Has anyone done anything special? ... Ah, Steven activated 'naughty-plugin-x', that must be it."_

**Keep freelancers & agencies accountable**
_"I hired a developer to make my site faster. Did they actually do anything? A quick look at Simple History shows me what they worked on."_

**Spot suspicious activity early**
_"I see three failed logins from an unfamiliar IP address overnight. I click the IP to see all activity from that address. Just those attempts, nothing else. Good to know."_

### What Simple History logs

#### Security and monitoring

-   Failed user logins with IP tracking and filtering by type (wrong password vs. non-existent username)
-   Core file integrity checks against official checksums
-   Forced security auto-updates from WordPress.org
-   Site Health status changes
-   Admin page access denied events

#### Content and users

-   Posts, pages and custom post types: created, edited, deleted, and set as the homepage
-   Attachments, with image edit details (crop, rotate, flip, scale) and thumbnail previews
-   Taxonomies, with changes to name, slug, description and parent
-   Comments, menus (with item-level detail), and widgets
-   User profiles, logins, logouts, and role changes
-   Notes, the collaboration feature added in WordPress 6.9

#### System and updates

-   Plugins: installed, updated, activated, deactivated, deleted, and auto-updates turned on or off
-   Themes: installed, updated, activated, switched and deleted
-   WordPress core updates (manual and automatic)
-   Translation and language pack updates
-   Available update notifications
-   Settings and option screen changes

#### Privacy and compliance

-   Privacy data export and user data erasure requests
-   Privacy page changes
-   IP addresses are masked by default: the last part is removed before storing
-   Sets no cookies and loads no external fonts
-   WordPress AI plugin activity is logged without ever storing API keys or prompt content

### Built-in support for other plugins

Simple History includes built-in logging for:

-   **Two Factor**: Logins are logged when the two-factor code is accepted, with the method used, and wrong codes as failed logins
-   **Wordfence**: Whether a login used two-factor authentication and which method, and wrong codes as failed logins
-   **Kadence Security (formerly Solid Security)**: Wrong two-factor codes as failed logins
-   **WordPress AI plugin**: Feature toggles, AI provider and model changes, and connector approval requests, grants, and revocations
-   **Jetpack**: Module activations and deactivations
-   **Advanced Custom Fields (ACF)**: Field group and field changes
-   **User Switching**: User switch events
-   **WP Crontrol**: Cron event and schedule changes
-   **Enable Media Replace**: File replacement details
-   **Limit Login Attempts**: Login attempts, lockouts, and config changes
-   **Redirection**: Redirect and group changes, global settings
-   **Duplicate Post**: Post and page cloning
-   **Beaver Builder**: Layout, template, and settings saves

Plugins that log to Simple History themselves include my [CMS Tree Page View](https://wordpress.org/plugins/cms-tree-page-view/) (page moves and new pages) and [Simple SEO](https://wordpress.org/plugins/simple-seo/) (SEO title and description changes, with before and after).

Is your plugin missing? Plugin authors can add support using the [logging API](https://simple-history.com/docs/logging-api/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_logging_api).

### What users say

[470+ five-star reviews](https://wordpress.org/support/plugin/simple-history/reviews/?filter=5) on WordPress.org:

-   _"So far the best and most comprehensive logging plugin"_, [@herrschuessler](https://wordpress.org/support/topic/so-far-the-best-and-most-comprehensive-logging-plugin/)
-   _"The best history plugin I've found"_, [Rich Mehta](https://wordpress.org/support/topic/the-best-history-plugin-ive-found/)
-   _"Fantastic plugin I use on all sites"_, [Duncan Michael-MacGregor](https://wordpress.org/support/topic/fantastic-plugin-i-use-on-all-sites/)
-   _"It is a standard plugin for all of our sites"_, [Mr Tibbs](https://wordpress.org/support/topic/it-is-a-standard-plugin-for-all-of-our-sites/)

### Where you can see the log

Simple History starts logging as soon as you activate it. It also imports recent activity, so the log isn't empty on day one. You can see the log in:

-   **Dashboard widget**: Activity stats summary and recent events
-   **Admin bar quick view**: Dropdown with latest events on any admin page
-   **Command palette**: Type "Simple History" to jump to the log for the current post
-   **Dedicated admin page**: Full log with search, filters, and insights sidebar
-   **Email reports**: Weekly summary delivered to your inbox
-   **RSS feed**: Password-protected feed for your favorite reader
-   **WP-CLI**: Command-line access for automation and scripting
-   **REST API**: Programmatic access for custom integrations

### Weekly email reports

[Weekly email reports](https://simple-history.com/features/weekly-email-report/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_email_reports) send a summary of your site's activity every Monday morning: total activity, a day-by-day breakdown, logins, content updates and plugin changes, with links to the full log.

Useful for site owners, agencies with client sites, and teams who want regular updates without logging in. Turn it on in the settings, and [see what the email looks like](https://simple-history.com/features/weekly-email-report/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_email_reports#example-email) first.

### For developers

-   **WP-CLI**: [List, search and export events](https://simple-history.com/features/wp-cli-commands/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_wp_cli_commands) from the command line, for scripts and for managing many sites
-   **REST API**: Query the log and add your own events. See the [documentation](https://simple-history.com/docs/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_overview)
-   **Logging API**: [Log your own events](https://simple-history.com/docs/logging-api/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_logging_api) from themes and plugins with one line of code
-   **RSS feed**: Follow changes in any feed reader
-   **AI agents**: AI agents and scripts, such as Claude Code, can read the log through the REST API and the RSS feed
-   **Stealth Mode**: Hide Simple History from the admin with code, and [Premium](https://simple-history.com/add-ons/premium/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_stealth_mode) adds a settings screen for it. Useful on client sites

### Privacy

Simple History sends no log data to outside services, and Premium's log forwarding sends events only where you tell it to. The plugin itself contacts WordPress.org to check core files, ipinfo.io only when an administrator clicks an IP address, and GitHub only when an administrator opens the details of a plugin installed from GitHub. Paid add-ons check simple-history.com for updates. User pictures follow your WordPress avatar setting.

If you turn on experimental features and ask the log a question, the question, today's date and the log's filter options, such as message types and roles, are sent to the AI provider you connected in WordPress. They can show which plugins you use. The request also includes your site's address and WordPress version. No events and no list of users are sent. When an administrator opens the event log, WordPress may also ask the provider which AI models it has.

### Accessibility

I work to make Simple History's screens meet WCAG 2.2 AA. If something doesn't work with a keyboard or a screen reader, please tell me in the [support forum](https://wordpress.org/support/plugin/simple-history/).

### Add-ons

#### [Simple History Premium](https://simple-history.com/add-ons/premium/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_premium)

**Alerts**: get an email, Slack, Discord or Telegram message when something important happens. Start from preset rules for common cases, or build your own by event type, user, role and log level.

**Log forwarding**: send events to local log files, syslog servers (UDP/TCP/TLS), Datadog, Splunk, webhooks, or an external MySQL/MariaDB database, for central logging, compliance and backups.

**More control**: choose how long to keep the log (or keep it forever), export search results to CSV or JSON, see a post's activity in the block editor, add your own log entries for team decisions, manage Stealth Mode from a settings screen, choose which events are logged, and no ads.

#### [WooCommerce Logger](https://simple-history.com/add-ons/woocommerce/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=addons&utm_content=readme_addon_woocommerce)

Logs WooCommerce activity: orders, refunds, stock changes, product updates, price changes, settings changes and coupon use.

#### [Debug and Monitor](https://simple-history.com/add-ons/debug-and-monitor/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=addons&utm_content=readme_addon_debug_monitor)

Logs outgoing HTTP requests and emails, so you can debug API calls and see what WordPress does in the background. Made for developers and support teams.

### Sponsor this project

If you like this plugin, please consider [sponsoring the development of the free plugin](https://simple-history.com/sponsor/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=sponsorship&utm_content=readme_sponsor_footer). It has been free since 2010 and will stay free.

## Frequently Asked Questions

### Is the plugin free?

Yes. Simple History has been free since 2010 and will stay free. The free plugin logs everything listed above. Premium adds alerts, more log forwarding destinations, your own retention period and filtered exports, and buying it supports development. [View premium features](https://simple-history.com/add-ons/premium/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=addons&utm_content=readme_addons_overview).

### How do I view the log?

On the log page in the WordPress admin, in the Dashboard widget, in the admin bar, and from the command palette. The weekly email, the RSS feed, WP-CLI and the REST API show it too. See "Where you can see the log" above.

### Can I change where the History menu appears in WordPress admin?

Yes. In the plugin settings you can show Simple History at the top or bottom of the main menu, or inside the Dashboard or Tools menu.

### Do I need coding skills to use the plugin?

No. Install and activate the plugin, and it starts logging right away.

### Where is the log stored?

The log is stored in your WordPress database.

### Can I export the log?

Yes. On the Simple History Export & Tools page you can export the log as **CSV**, **JSON** or **HTML**. [Premium](https://simple-history.com/add-ons/premium/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_faq_export) also exports the results of a search or filter.

### Is it compatible with other plugins?

Yes. Simple History logs many popular plugins without any setup, and developers can add support for any plugin with the [Logging API](https://simple-history.com/docs/logging-api/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_faq_api).

### Does Simple History log the WordPress AI plugin?

Yes. When the official WordPress AI plugin is active, Simple History logs when AI features are turned on or off, when a feature's AI provider or model changes, and when plugins or themes request, are granted, or lose access to an AI provider on the Connector Approvals screen.

API keys and AI prompts or responses are never logged. They stay in the AI plugin's own settings.

### Does it work on multisite?

Yes. Each site in the network has its own log. In the toolbar's My Sites menu, every site where Simple History is active gets a "View History" link.

### Does it log WooCommerce?

Products are logged like other posts. For orders, refunds, stock, coupons and WooCommerce settings, use the [WooCommerce Logger](https://simple-history.com/add-ons/woocommerce/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=addons&utm_content=readme_faq_woocommerce) add-on.

### Will this plugin slow down my website?

No. Most logging happens in the WordPress admin, when a logged-in user does something.

By default nothing is logged on the front end, so visitors aren't affected.

### Who can view the log?

Access to the log depends on the user's role:

-   **Administrators** can view all logged events.
-   **Editors** can see events related to posts and pages.

### Can I exclude certain users from being logged?

Yes. You can exclude users by role or email with the [`simple_history/log/do_log`](https://simple-history.com/docs/hooks/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_hooks#simplehistorylogdolog) filter.

For details, see the [hooks documentation](https://simple-history.com/docs/hooks/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_hooks#simplehistorylogdolog).

### How long is the history kept?

By default, logs are stored for **30 days**. Sites that installed Simple History before version 5.25.0 keep **60 days**. Developers can change this with the `simple_history/db_purge_days_interval` filter.

Upgrade to [Simple History Premium](https://simple-history.com/add-ons/premium/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_premium) to change this from a settings screen.

### What happens when I delete the plugin?

Deleting Simple History from the Plugins screen removes its database tables, settings and scheduled tasks, so the whole log is gone. On multisite this happens on every site. Export the log first if you want to keep it.

### Can I track changes made by specific users?

Yes. You can filter the log by user, which makes it easy to follow one person's activity.

### Is this plugin GDPR compliant?

GDPR compliance depends on how you use the plugin and how you handle the data it collects. WordPress.org guidelines don't allow plugins to claim legal compliance, so review your site's data policies yourself.

What Simple History does by default:

-   ❌ Loads no Google Fonts
-   ❌ Sets no cookies
-   ❌ Keeps no data in the browser's local storage
-   ✅ Masks IP addresses: the last part is removed before storing (192.168.1.x; IPv6 addresses keep only the first half)
-   ✅ Looks up an IP address at ipinfo.io only when an administrator clicks it

The log can contain personal data (called personal information in some laws), such as usernames, email addresses and masked IP addresses. A masked IP address can still be linked to a person through the rest of the log entry. Which privacy laws apply, and what they require, depends on your site, so mention the activity log in your privacy policy. Simple History adds suggested text for this under Settings → Privacy → Policy Guide.

For more information, see the support page [GDPR and Privacy: How Your Data is Stored in Simple History](https://simple-history.com/support/gdpr-and-privacy/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_gdpr_support).

## Screenshots

1. The event log: who did what on your site, when, and from where, with a sidebar showing daily activity and your most active users.

2. Content changes show the before and after, so you can see which words were edited on a post or page.

3. User events show every change to a profile, such as first and last name, display name, website and role, with the old value next to the new one.

4. Every plugin install, activation and deactivation is logged with the author, version, source and a link to the plugin.

5. Click an IP address to see its hostname, organisation, city and country, then filter every event from that IP or subnet with one click. Useful when you look into failed logins.

6. Open an event to see everything Simple History stored for it: post IDs, user IDs, before and after values, and every other field.

7. History Insights shows a chart of daily activity, event counts for today, this week and this month, and your most active users, next to the log.

8. Stats and Summaries is a reporting dashboard with breakdowns of users, posts and pages, plugins, media and more, for any date range.

9. The Dashboard widget shows recent activity on the WordPress Dashboard, a page you already check every day.

10. Weekly email reports keep you informed without logging in. Choose who gets the email, preview it, or send a test from the settings page.

11. The weekly email: a summary of posts, users, logins, plugin changes and more, sent to your inbox.

## Changelog

✨ If you find Simple History useful ✨

-   [Sponsor the plugin to keep it free.](https://simple-history.com/sponsor/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=sponsorship&utm_content=readme_sponsor_footer)
-   [Add a 5-star review so other users know it's good.](https://wordpress.org/support/plugin/simple-history/reviews/?filter=5)
-   [Get the premium add-on for more features.](https://simple-history.com/add-ons/premium?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_doc_premium)

> Experimental entries are gated behind the "Experimental features" checkbox under Simple History → Settings. Tick it to try them, then share feedback so we know what to ship for everyone.

### Unreleased

**Added**

-   Experimental: administrators can ask the log in their own words, such as "Who logged in today?". Needs WordPress 7.0 and an AI provider, which gets the question and filter options, not events.
-   "Add filter" in the event log: filter by date, user, log level and more. Each filter is a pill that you can change or remove, with undo.
-   Quick filters: buttons beside "Add filter" that show, with one click, what others have done, changes to posts and pages, or plugin activity and WordPress updates.
-   The user filter suggests you and the most active users before you type.
-   Filters can hide events too: switch from "is" to "is not". There are also new filters for IP address, and for leaving out certain words or loggers.
-   Developers: `utc_offset` in the REST API's `events/aggregate` counts days and hours in another time zone than the site's.
-   Developers: `exclude_context_filters` in `Log_Query` and the REST API leaves out events that match any of the given context values.
-   Experimental: when a login attack stops, one event says how many failed logins were not recorded because of throttling. Not yet with Premium.

**Changed**

-   "Add filter" replaces the "Filters" button and its panel. Saved and shared links to a filtered log still work.
-   The log level filter shows the same colored tags as the log, with the most serious level first, and the text on the three most serious tags is easier to read.
-   The message type filter starts with posts, users and plugins. The rest is in alphabetical order.
-   The "Search events" button is gone. The log updates by itself when you type or change a filter.
-   The filter "Initiator" is now called "Done by", with the choices "Logged-in user" and "Anonymous visitor" instead of "WordPress user" and "Anonymous web user". The log uses the same words. Saved links still work, and the `Initiator` column in the CSV export and the `initiator` column in WP-CLI are unchanged.
-   The filter "AI-initiated events only" is now called "Only events by AI agents".
-   The event log shows events from all dates when you open it, and only logs with 100,000 events or more start with a date filter.
-   The date is now a filter under "Add filter" instead of a menu beside the search field.
-   Faster event log with all dates shown: 0.1 seconds with 100,000 events, down from 0.3.
-   Post events find their revision with the public `wp_after_insert_post` hook, instead of WordPress's internal `_wp_put_post_revision`.
-   Calmer event log sidebar: one request at a time, shorter texts, and icons only on cards about something that needs fixing.
-   Experimental features are marked with a small "Experimental" tag where they appear, or only its icon where space is tight, and the list under Settings → General shows them all.
-   Experimental: with Simple History as start page, the site name in the toolbar on your site also takes you to the event log. The option is now called "Use Simple History as my start page".
-   The boxes in the event log sidebar share one look, with at most one button each. "Review this plugin" and "Need help?" are now one box, and screen readers get proper headings.

**Fixed**

-   On a slow site, an older search could finish last and replace the events of the newer one.
-   Months in the date filter having the name of the month before when your computer was set to a time zone east of the site's.
-   Custom date ranges giving an empty log, or not changing, when the end date was before the start date.
-   The end of the event log suggesting Premium for older events also when a date filter was hiding them.
-   Some filters, such as user, showing no events when you changed them on a later page of the log.
-   Sticky events showing in the event log also when they did not match the event metadata or AI agent filter.
-   When a search fails, the events from before are no longer shown as if they were the answer, and you can try again without reloading the page.
-   The event log page jumping back to the top when you scrolled down and the log was shorter than the admin menu.
-   Buttons and links in the event log covering each other or being cut off on phones, and the sidebar making the page too wide on tablets.
-   The table view in Premium using up PHP's memory and staying empty on sites with very long pages, such as those made with a page builder.
-   Date filters in the event log using the site's time zone instead of yours, so custom ranges could show the wrong day.
-   User avatars on History Insights and in the sidebar not showing focus, name and event count for keyboard users, and some section titles being too faint to read.
-   Several lines in the event log's Context filter being mixed up into one when the page was reloaded or the link was shared.
-   Links that hide events by context (`exclude-context`) not hiding anything.
-   Theme updates that fail at download or unzip being logged as successful, or not logged at all.
-   Themes already up to date being logged as updated when included in a bulk update.
-   Automatic theme updates showing the old version number as the new one.
-   Failed automatic plugin updates showing "Disabling Maintenance mode" as the error message instead of the reason.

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

See [CHANGELOG.md](https://github.com/bonny/WordPress-Simple-History/blob/main/CHANGELOG.md) for the full changelog.
