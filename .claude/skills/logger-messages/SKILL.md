---
name: logger-messages
description: Enforces active voice for logger messages and the Event Details API. Use when writing a new logger class or modifying message arrays in get_info().
allowed-tools: Read, Grep, Glob
user-invocable: false
---

# Logger Message Guidelines

Write clear, user-friendly messages for Simple History event logs.

## Core Principle: Active Voice

Write as if someone is telling you what they just did.

```
✅ DO                          ❌ DON'T
─────────────────────────────────────────────
Activated plugin              Plugin was activated
Created menu                  Menu has been created
Updated settings              Settings were updated
Published post                Post has been published
```

Don't name the acting user in the message. The event header already shows who did it.

## In Logger Classes

```php
public function get_info() {
    return [
        'messages' => [
            'plugin_activated' => __( 'Activated plugin', 'simple-history' ),
            /* translators: Keep the placeholder: {post_title} is the post title. */
            'post_updated'     => __( 'Updated post "{post_title}"', 'simple-history' ),
        ],
    ];
}
```

### Rules for message templates

-   **Literal `__()` or `_x()` only.** `Logger::load_messages()` finds the messages by listening to the `gettext` and `gettext_with_context` filters while `get_info()` runs. A message built with `_n()`, `_nx()`, `sprintf()` or concatenation is never registered, and `log_by_message_key()` returns without logging. No error, the event is just missing.
-   **Whole sentences.** Never build a message from fragments at runtime; word order differs between languages.
-   **Translator comment** above every template with a placeholder, saying what it holds and to keep it.
-   **Keys and placeholders are permanent.** Older events render with the current template, and `Helpers::interpolate()` leaves a placeholder with no matching context key as literal `{key}`. You may reword a template if its placeholders stay the same. To show new data, use event details or a new message key; never add or rename a placeholder in an existing template.

### Counts and plurals

Never put a raw count before a noun ("Removed 1 capabilities"). In order of preference:

1. Leave the count out of the sentence and show the items or count in event details, where `_n()` is fine.
2. Use a separate message key for the singular case.
3. Override `get_log_row_plain_text_output()` for that key: keep the plural form as the `_x()` template in `get_info()`, pick the form with `_nx()` using the same context, then `esc_html( Helpers::interpolate( ... ) )` and apply the `simple_history/row_plain_text_output` filter like the base method does. The Role & Capability logger does this in `get_message_for_cap_count()`.

Channels (log files, alerts) interpolate the stored template, not your override, so they get the plural form.

## Message Key Uniqueness

Keys must be globally unique across all loggers (used as RFC 5424 MSGID).

```php
// ✅ Good - descriptive prefix
'plugin_activated', 'theme_switched', 'user_logged_in'

// ❌ Bad - too generic
'activated', 'updated', 'deleted'
```

Verify uniqueness: `grep -r "'your_key'" loggers/`

## Common Verbs

-   **Create:** Created, Added, Generated
-   **Modify:** Updated, Changed, Edited
-   **Delete:** Deleted, Removed, Trashed
-   **Toggle:** Activated, Deactivated, Enabled, Disabled

## Avoid

-   ❌ "was [verb]" - passive
-   ❌ "has been [verb]" - passive
-   ❌ Technical jargon users won't understand

## No Links Inside Message Text

The message says what happened. Action links below it (see the **action-links** skill) say what you can do. A link around `{post_title}` in the template puts a call to action mid-sentence and competes with the action row.

**Rule:** inline links in message templates are allowed **only when they point somewhere the action row cannot reach**, such as an arbitrary external reference. If `get_action_links()` covers the destination (Edit, View, Revisions, the overview page), the message must be plain text.

```php
// ❌ Don't — Edit/View action links already point to the post.
'post_updated' => __( 'Updated post "<a href="...">{post_title}</a>"', 'simple-history' ),

// ✅ Do — plain title, action row handles navigation.
'post_updated' => __( 'Updated post "{post_title}"', 'simple-history' ),
```

Deleted items stay plain text too; the overview action link (`All pages`, `All plugins`) is the hand-off. Not an urgent migration: apply when touching a logger for other reasons.

## Context Key Naming

Prefix all context keys with the entity name to avoid collisions and keep keys self-documenting.

```php
// ✅ Good - prefixed with entity
'plugin_name', 'plugin_current_version', 'theme_new_version'
'site_health_status', 'site_health_label', 'site_health_badge_label'

// ❌ Bad - too generic
'test', 'label', 'status', 'name', 'version'
```

## Escaping in Overrides

The base `get_log_row_plain_text_output()` runs `esc_html()` on the interpolated message. An override skips that, and its output is rendered as HTML. Escape every interpolated value with `esc_html_context_keys()` (or `esc_html()` on the whole message if it has no markup), and use `esc_url()` for `href` and `esc_attr()` for other attributes.

## Event Details Output

Use the Event Details API for `get_log_row_details_output()`. Never build raw HTML with `SimpleHistoryLogitem__keyValueTable`.

```php
use Simple_History\Event_Details\Event_Details_Group;
use Simple_History\Event_Details\Event_Details_Item;

public function get_log_row_details_output( $row ) {
    // A new group uses Event_Details_Group_Table_Formatter by default.
    $group = new Event_Details_Group();
    $group->add_items(
        array(
            // Read value directly from context key.
            new Event_Details_Item( 'status', __( 'Status', 'simple-history' ) ),
            // Read new/prev pair from context (looks for key_new and key_prev).
            new Event_Details_Item( array( 'setting_name' ), __( 'Setting', 'simple-history' ) ),
        )
    );
    return $group;
}
```

**Group formatters:**

-   `Event_Details_Group_Table_Formatter` — key-value table (default)
-   `Event_Details_Group_Diff_Table_Formatter` — before/after with diffs
-   `Event_Details_Group_Inline_Formatter` — compact inline text

**Values.** Store what WordPress stored, plus names resolved at log time (see the **create-logger** skill). Map machine values (`0`/`1`, enums, tokens) to words at display time, here, and pass them with `set_new_value()` / `set_prev_value()`:

```php
( new Event_Details_Item( null, __( 'Label', 'simple-history' ) ) )
    ->set_new_value( $value )
```

The Simple History logger's `format_boolean_setting_value()` (`On`/`Off`) is an example.

**Conditional rows:** don't set values for items you want hidden. The container removes empty items.

See `docs/architecture/event-details.md` for the full API reference.

### Item Formatters for Special Cases

When the structured API can't express your output:

-   `Event_Details_Item_RAW_Formatter` — full custom HTML/JSON for an item (no name column). `Event_Details_Group::create_raw()` wraps one in a group.
-   `Event_Details_Item_Table_Row_RAW_Formatter` — table row with escaped name and raw HTML value
-   `Event_Details_Item_Image_Diff_Table_Row_Formatter` — previous and new image side by side

```php
use Simple_History\Event_Details\Event_Details_Item_Table_Row_RAW_Formatter;

$raw_formatter = ( new Event_Details_Item_Table_Row_RAW_Formatter() )
    ->set_html_output( sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html( $url ) ) )
    ->set_json_output( [ 'url' => $url ] );

$item = ( new Event_Details_Item( null, __( 'URL', 'simple-history' ) ) )
    ->set_formatter( $raw_formatter );
```

Use RAW formatters sparingly, and escape everything you put in them.

### Links Below Events: Use Action Links, Not Details

Navigational links (Edit, View, Preview) belong in `get_action_links()`, **not** in `get_log_row_details_output()`. See the **action-links** skill. The only link that belongs in details is a value that _is_ a URL (a plugin's homepage shown as data); use `Event_Details_Item_Table_Row_RAW_Formatter` for that.

### Migrating from Old HTML to Event Details

| Old pattern                                                            | New approach                                                               |
| ---------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| `<table class='SimpleHistoryLogitem__keyValueTable'>` with `<tr>/<td>` | `Event_Details_Group` (table formatter is the default)                     |
| `<ins>` / `<del>` for changed values                                   | `Event_Details_Item` with `set_values()` (auto-generates ins/del)          |
| `<span class='SimpleHistoryLogitem__inlineDivided'>`                   | `Event_Details_Group` + `Event_Details_Group_Inline_Formatter`             |
| Inline `<a href>` links to edit/view                                   | Move to `get_action_links()`                                               |
| Images, color swatches, shortcode output                               | `Event_Details_Item_RAW_Formatter` or `..._Table_Row_RAW_Formatter`        |
| Before/after images                                                    | `Event_Details_Item_Image_Diff_Table_Row_Formatter`                        |
| Standalone `<p>` text blocks (not key-value)                           | `Event_Details_Group_Inline_Formatter` with a single item, or RAW formatter |

## Detailed Resources

-   [examples.md](examples.md) - Extensive examples across all WordPress contexts
