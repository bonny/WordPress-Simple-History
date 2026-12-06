---
name: create-logger
description: Guides creation of custom loggers for Simple History. Use when building a new logger class to log WordPress events.
allowed-tools: Read, Grep, Glob, Bash, Edit, Write
---

# Creating a Custom Logger

Step-by-step guide for building a logger that hooks into WordPress actions/filters and logs events to Simple History.

## Architecture Overview

```
WordPress hook fires
  -> Logger::loaded() registers callback
    -> Callback builds context array
      -> $this->info_message('message_key', $context)
        -> Stored in DB with logger slug + message key
          -> get_log_row_details_output() formats for display
```

## Step 1: Create the Logger Class

Create a PHP file in `loggers/` following the naming convention `class-{name}-logger.php`.

### Minimal Boilerplate

Hook something your feature owns and that fires after the change is done. Here `update_option_{$option}`, which WordPress fires only when the value actually changed.

```php
<?php

namespace Simple_History\Loggers;

/**
 * Logs [description of what this logger tracks].
 */
class My_Feature_Logger extends Logger {
    /** @var string Logger slug, max 30 characters, stored in DB. */
    public $slug = 'MyFeatureLogger';

    /**
     * Return logger info.
     *
     * @return array
     */
    public function get_info() {
        return array(
            'name'        => _x( 'My Feature Logger', 'MyFeatureLogger', 'simple-history' ),
            'description' => __( 'Logs changes to my feature', 'simple-history' ),
            'capability'  => 'manage_options',
            'messages'    => array(
                'my_feature_mode_changed' => __( 'Changed my feature mode', 'simple-history' ),
            ),
            'labels'      => array(
                'search' => array(
                    'label'     => _x( 'My Feature', 'My Feature logger: search', 'simple-history' ),
                    'label_all' => _x( 'All my feature changes', 'My Feature logger: search', 'simple-history' ),
                    'options'   => array(
                        _x( 'Mode changes', 'My Feature logger: search', 'simple-history' ) => array(
                            'my_feature_mode_changed',
                        ),
                    ),
                ),
            ),
        );
    }

    /**
     * Called when logger is loaded. Only add hooks here.
     */
    public function loaded() {
        add_action( 'update_option_my_feature_settings', array( $this, 'on_update_settings' ), 10, 2 );
    }

    /**
     * Log a change of the mode setting.
     *
     * @param mixed $old_value Previous option value.
     * @param mixed $new_value New option value.
     */
    public function on_update_settings( $old_value, $new_value ) {
        $old_mode = $old_value['mode'] ?? '';
        $new_mode = $new_value['mode'] ?? '';

        // The option has other keys this logger does not log.
        if ( $old_mode === $new_mode ) {
            return;
        }

        $this->notice_message(
            'my_feature_mode_changed',
            array(
                'my_feature_mode_prev' => $old_mode,
                'my_feature_mode_new'  => $new_mode,
            )
        );
    }
}
```

## Step 2: Key Properties and Methods

### The `$slug` Property

-   **Required.** Max 30 characters.
-   Stored in the database to associate log rows with this logger.
-   Use PascalCase by convention (e.g., `PluginLogger`, `SiteHealthLogger`).
-   Once in production, never change it -- existing log entries would become orphaned.

### The `get_info()` Method

Required keys:

| Key           | Type   | Description                                                  |
| ------------- | ------ | ------------------------------------------------------------ |
| `name`        | string | Human-readable logger name (translated)                      |
| `description` | string | What this logger tracks (translated)                         |
| `messages`    | array  | Message key => template string pairs                         |
| `capability`  | string | Required capability to view logs (default: `manage_options`) |
| `labels`      | array  | Search/filter labels for the GUI                             |

Optional keys:

| Key                       | Type   | Description                                                                                                                                                  |
| ------------------------- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `searchable_context_keys` | array  | Extra context keys the search should match, for keys that are no placeholder in any message (post logger: `post_parent_title`). Merged across loggers, so keep them prefixed. |
| `name_via`                | string | Fixed "via" text on this logger's events. An event can name the plugin that caused it in `_via_plugin` instead.                                              |
| `enabled_by_default`      | bool   | `false` to ship the logger turned off. Default `true`.                                                                                                       |

### The `loaded()` Method

Hook into WordPress actions and filters here, and do nothing else (see Performance).

### Message Templates

Use `{context_key}` placeholders, filled from the context when the event is shown. Templates must be literal `__()`/`_x()` strings, and keys and placeholders can never change once shipped. The **logger-messages** skill has the rules, including counts and plurals.

Message keys are RFC 5424 MSGIDs and must be globally unique across loggers: `feature_created`, not `created`.

## Step 3: Logging Events

Reference a key from the `messages` array. The untranslated string is stored; the GUI shows the translation.

```php
$this->info_message( 'feature_created', $context );
$this->notice_message( 'feature_updated', $context );
$this->warning_message( 'feature_login_failed', $context );
```

Always use message keys in core loggers. `$this->info( 'Some text', $context )` also works, but the message is not translated, can't be picked in the search filter, and skips the `simple_history/simple_logger/log_message_key` filter that lets sites turn off single events.

### Log Levels

| Level     | Use for                                                                                       |
| --------- | --------------------------------------------------------------------------------------------- |
| `info`    | Normal user actions: creates, updates, deletes, logins                                        |
| `notice`  | Changes an admin should notice: settings, roles, user deletion, available updates             |
| `warning` | Failed and suspicious logins, failed updates, integrity problems like modified core files     |
| `error`   | Something broke, e.g. WordPress failed to send an email                                       |

Don't use `warning` just because something was deleted. `critical`, `alert`, `emergency` and `debug` exist (PSR-3) but no core logger uses them.

## Step 4: When to Log — The Final State, Once

One user action is one event, logged when the change is complete and has passed WordPress's checks.

-   **Use hooks that fire after the change is done and checked:** `wp_after_insert_post`, `rest_after_insert_{$post_type}`, `rest_after_insert_user`, `activated_plugin`, `update_option_{$option}`.
-   **Avoid first-step hooks:** `save_post` (fires several times per save, before terms and meta), `set_user_role` (REST clears roles first), `wp_login` before a second factor, `pre_*` filters.
-   **When WordPress changes something in several steps,** hold the event in a property and log it on the final hook, with a `shutdown` fallback in case that hook never fires. `User_Logger` does this for REST user saves (commit 431bed79).
-   **Skip what isn't a real change:** autosaves, revisions, auto-drafts, requests that fail a nonce or capability check (commit 59b19516), and saves where nothing changed (commit d0b0cd68).
-   **Floods:** log the first few of a repeated event and then one summary. `Mail_Failure_Logger` logs five per window and a summary from cron.

## Step 5: Context Data

The context array is saved to the `contexts` table, **one row per key**.

### Naming

Prefix all context keys with the entity name: `plugin_name`, `plugin_current_version`, not `name`, `version`.

### Tracking Changes (prev/new)

Store previous and new values with `_prev` and `_new` suffixes. The Event Details API reads both for a diff.

```php
$context = array(
    'setting_value_prev' => $old_value,
    'setting_value_new'  => $new_value,
);
```

### Values

-   **Store what WordPress stored**, plus names resolved at log time: store `term_id` and `term_name`, because the term may be gone when someone reads the event.
-   **Map machine values to words at display time** (`0`/`1` to On/Off, enum values to labels) in `get_log_row_details_output()`, so the stored data stays exact and the wording can be fixed later. See the **logger-messages** skill.
-   **No serialized blobs.** For array options, log only what changed (see the `simple_history/settings/changed_only_options` filter).

### Privacy and Size

-   Store only what a log reader needs. The current user, IP address and referer are added automatically.
-   Never store secrets: passwords, API keys, tokens. Use `Helpers::mask_secret()` if a reader needs to tell keys apart, and `Helpers::is_sensitive_field_name()` to spot secret fields.
-   Strip or mask query strings on URLs that may carry tokens, such as plugin package download URLs (`Helpers::mask_sensitive_query_string()`).
-   Cap values a visitor controls or that can grow (`Helpers::truncate_request_value()`).

### Special Context Keys (Underscore Prefix)

| Key            | Purpose                                                                                                    |
| -------------- | ---------------------------------------------------------------------------------------------------------- |
| `_initiator`   | Who initiated the event. Set automatically, override when needed (below).                                  |
| `_user_id`     | The user who did it. Added with `_user_login`, `_user_email` and `_user_role` from the current user.        |
| `_occasionsID` | Groups repeated events (below).                                                                            |
| `_via_plugin`  | Name of the plugin that caused the event, shown as "Using plugin …".                                       |

**Initiator.** The base logger sets `wp_user` when someone is logged in, and `wp_cli` or `wp` (WordPress) for WP-CLI, cron and Action Scheduler. Set `'_initiator' => Log_Initiators::WORDPRESS` yourself when WordPress or plugin code makes a change on its own during a user's request, such as an update check on an admin page load. If a plugin caused it, `Helpers::get_calling_plugin()` and `Helpers::get_calling_plugin_name()` find it from the call stack for `_via_plugin` (the Role & Capability logger does this).

**User.** The current user is added only for `wp_user` and `wp_cli` events, never for `wp`, `web_user` or `other` (commit b57863df). Set `_user_id`, `_user_login` and `_user_email` yourself when the event happens without a current user, like login, logout and password reset; the role is filled in for you.

**Grouping (`_occasionsID`).** Events in a row with the same occasions id are grouped in the log. By default the id is a hash of the logger, level, message and the whole context, so any value that differs (a timestamp, a diff) stops grouping. Set `_occasionsID` to say which events count as the same; the base logger adds the logger slug to it. From the post logger:

```php
// Group updates to the same post, whatever changed.
$context['_occasionsID'] = self::class . '/' . __FUNCTION__ . "/post_updated/{$post->ID}";
```

## Step 6: Event Details Output

Override `get_log_row_details_output()` to show details below the message. Use the Event Details API, never raw HTML. A new group uses the table formatter by default.

```php
use Simple_History\Event_Details\Event_Details_Group;
use Simple_History\Event_Details\Event_Details_Item;

public function get_log_row_details_output( $row ) {
    $group = new Event_Details_Group();

    // Reads 'my_feature_mode_new' and 'my_feature_mode_prev'.
    $group->add_item(
        new Event_Details_Item( array( 'my_feature_mode' ), __( 'Mode', 'simple-history' ) )
    );

    return $group;
}
```

See the **logger-messages** skill for formatters, manual values and migration patterns.

## Step 7: Action Links

Add navigational links below events with `get_action_links()`. See the **action-links** skill.

## Performance

-   **`get_info()` and `loaded()` run on every request for every logger** (`Loggers_Loader::load_loggers()`). `get_info()` returns a literal array, no queries. `loaded()` only adds hooks.
-   **Hot hooks** (`update_option`, `added_post_meta`, `gettext`): exit on the cheapest check first, such as the option name.
-   **Deferred logging:** buffer events in a property, register the `shutdown` handler once, return early when the buffer is empty, and clear entries after logging so nothing is logged twice.
-   **Heavy scans** go in cron, not in a request (`Core_Files_Logger`).
-   **Per-row methods** run for every row shown: `get_log_row_plain_text_output()`, `get_log_row_details_output()`, `get_action_links()`, `event_has_more_details()`. The REST controller can call the first two twice per row (text and HTML fields), and the details also run at log time when channels are on (`Channel_Event_Details`). Render from `$row->context`. No `get_post()`, `get_user_by()` or `get_option()` per row unless you need live state, and never remote calls. Resolve names at log time and store them.

## Step 8: Registration

### For Core Loggers (in this repository)

Add `Loggers\My_Feature_Logger::class` to `get_core_loggers()` in `inc/class-simple-history.php`.

### For External Plugins

Use the `simple_history/add_custom_logger` hook:

```php
add_action(
    'simple_history/add_custom_logger',
    function ( $simple_history ) {
        require_once __DIR__ . '/class-my-feature-logger.php';
        $simple_history->register_logger( My_Feature_Logger::class );
    }
);
```

## Step 9: Testing

Check by hand with `docker compose run --rm wpcli_mariadb simple-history list` after triggering the hook.

Add a wpunit test in `tests/wpunit/<Name>LoggerTest.php`. `tests/wpunit/ExportLoggerTest.php` is a short example: it gets the logger with `get_instantiated_logger_by_slug()`, triggers the hook, and reads the stored context. See the **testing** skill for how to run it.

## Checklist

-   [ ] `$slug` is unique, PascalCase, max 30 characters
-   [ ] Message keys are globally unique (prefixed with entity name)
-   [ ] Messages are literal `__()`/`_x()`, active voice, with translator comments for placeholders
-   [ ] Context keys are prefixed with entity name
-   [ ] Logs the final state once, on a hook after the change; nothing when nothing changed
-   [ ] No secrets or unneeded personal data in context
-   [ ] `get_info()`/`loaded()` and per-row methods do no queries
-   [ ] Capability is set appropriately (not everyone needs `manage_options`)
-   [ ] Event Details uses the API, not raw HTML
-   [ ] Action links check capabilities before returning URLs
-   [ ] Text domain is `simple-history` for core loggers
-   [ ] PHP 7.4+ compatible

## Reference Files

| File                                                  | Purpose                                     |
| ----------------------------------------------------- | ------------------------------------------- |
| `loggers/class-logger.php`                            | Base class with all available methods       |
| `loggers/class-site-health-logger.php`                | Clean, simple real-world example            |
| `loggers/class-plugin-logger.php`                     | Complex example with many events            |
| `loggers/class-user-logger.php`                       | Deferred logging until the final REST hook  |
| `loggers/class-mail-failure-logger.php`               | Throttling with a summary event             |
| `inc/class-log-initiators.php`                        | Initiator constants                         |
| `inc/class-log-levels.php`                            | Log level constants                         |
| `inc/class-simple-history.php` (`get_core_loggers()`) | Core logger registration                    |
| `docs/architecture/event-details.md`                  | Full Event Details API reference            |
| `tests/_data/mu-plugins/mu-plugin.php`                | External logger registration example        |
