# Refactor Log_Query and Events_Stats

Make the two classes smaller and easier to change, without changing hooks, public method names or the shape of the results.

## Tests first

-   `EventsStatsTest`: every public method of `Events_Stats`. Only the failed login methods and `get_total_events()` had direct tests before.
-   `LogQueryFiltersTest`: filters, argument formats, invalid arguments, paging metadata, pinned and surrounding events.
-   `DatabaseAutoRecoveryCest::test_auto_recovery_on_query_without_logging`: the older test logs in first, and logging the login recreates the tables before anything is queried.
-   The SQL for 1,332 argument combinations was compared before and after with a temporary script. Only the changes below differ.

## Changes

-   `Events_Stats`: the detail lists share one query method, `get_context_details()`.
-   `Log_Query`: include and exclude filters share validation and SQL. The two overview queries share caching, error handling and paging.

## Bugs fixed

-   Missing tables were not recreated when a query was the first thing to need them.
-   The IP address in failed login details was always empty (wrong context key). It is filled in now, with one row and count per username and address, and stays empty for users who may not see IP addresses.
-   Stats periods moved with the time zone of the database server, in `Events_Stats` and in the sidebar stats in `Helpers`. Premium's email report has the same fix on the add-ons branch `fix-email-report-timezone`. Release them close together, or the numbers and the lists in the email can cover different periods.
-   Successful login details were empty on SQLite (`#` comments in the SQL).
-   Pinned events were not put first on SQLite.
-   An empty `users` argument, or one without a valid id, gave a database error. Empty is now no filter, and no valid id matches nothing.

## Not done

-   `log_row_details_output-{slug}` is skipped for event details with several groups.
-   `Log_Row` class for the rows a query returns.
