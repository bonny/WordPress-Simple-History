# Issue 433: Ask the log a question in plain language

Experimental feature. A box under the search row on the event log page, "Ask in your own words", turns a typed question into the log's own filters, using the AI provider connected in WordPress (Settings → Connectors, WordPress 7.0+).

## How it works

-   `inc/services/class-ask-log-service.php` registers `POST /simple-history/v1/ask-log` when experimental features are on.
-   An answer replaces all filters in use, also exclusions such as "Hide my own events". Undo brings them back, also after the filters have been changed by hand, until the next question or "Clear filters". When the question names no time, the log shows the dates it starts with: all, or the latest days on a very large log.
-   The request to the provider holds the question and a description of the filters: date presets, message types (numbered), initiators, roles and log levels. These can show which plugins are in use. No events and no list of users are sent, but the request includes the site's address and WordPress version.
-   The provider answers with JSON (`as_json_response()` with a schema). Every value is checked against the same lists before use. Names in the question are matched to users on the site afterwards.
-   `src/components/AskLogPanel.jsx` shows the box, applies the answer through the existing URL filter state (`applyAskLogFilters` in `EventsGui.jsx`) and offers Undo.
-   Example questions are counted against the log first, so only examples with events are shown (`get_example_questions()`, cached per user for 30 minutes). A click on one asks it at once.

## Who sees it

Administrators (`manage_options` and `list_users`) on sites where `wp_supports_ai()` is true and a connected provider can generate text. Not in the table view, which has no filter panel.

## Testing without a provider

Two filters make it testable without an AI account:

```php
add_filter( 'simple_history/ask_log/site_supports_questions', '__return_true' );
add_filter( 'simple_history/ask_log/pre_ai_response', fn() => '{"date_preset":"lastdays:7", …}' );
```

Tests: `tests/wpunit/AskLogServiceTest.php`.

## Not done yet

-   Aggregate mode ("who edits most", "how many logins"), which needs `group_by=user` on `/events/aggregate`.
-   Answering with log data (option 2 in the issue).
-   The table view.
-   Tried only with a stubbed provider answer so far, not a real model.
