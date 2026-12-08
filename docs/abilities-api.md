# Abilities API and MCP

Simple History registers read-only abilities with the WordPress Abilities API so AI agents and MCP clients can read the event log. The code is in `inc/services/class-abilities-service.php`.

## What is registered

Six abilities, all read-only:

-   `simple-history/get-recent-events`
-   `simple-history/get-event`
-   `simple-history/search-events`
-   `simple-history/get-user-activity`
-   `simple-history/get-failed-logins`
-   `simple-history/get-stats-summary`

Each has a permission callback, so an agent sees only the events the user it connects as can see. The abilities are exposed over REST (`show_in_rest`) and marked public for the MCP Adapter.

## Off by default

The abilities are registered only when **Settings → General → Let AI agents read the event log** is ticked (option `simple_history_abilities_enabled`, off by default). The `simple_history/abilities/enabled` filter receives the setting's value and can force it either way. On WordPress older than 6.9 there is no Abilities API, and the checkbox is disabled.

Until 5.38.0 the abilities were behind experimental features. Sites that had experimental features on lose them on update until someone ticks the new setting.

## How this compares to core and other plugins

Checked in December 2026:

-   **WordPress core (6.9+)** registers its own abilities on every site, with no setting. They are protected by permission callbacks and reachable through PHP and `/wp-abilities/v1`.
-   **MCP is not in core**, 7.0 included. It needs the separate [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin, and even then an ability is visible to MCP clients only when it is marked public for MCP.
-   **WooCommerce** had its MCP integration behind an off-by-default feature flag (`mcp_integration`) until 11.2. From [11.3](https://developer.woocommerce.com/2026/10/21/woocommerce-11-3-mcp/) its product and order abilities are on by default, and MCP access still needs the MCP Adapter plugin.

So the common pattern is: register abilities by default, guarded by capability checks, and let installing the MCP Adapter be the site owner's opt-in to MCP. No major plugin we found exposes an MCP endpoint by default.

## Why Simple History is stricter

Simple History does not register anything until the setting is on. The event log is more sensitive than products or posts: it holds IP addresses, email addresses, login attempts and a record of what every user did. A site owner who installs the MCP Adapter for WooCommerce or their content should not also hand the audit log to an agent without choosing to.

If this is revisited, the Woo-style alternative would be to register the abilities by default for users with the right capability and only mark them public for MCP when the setting is on. Reconsider only if users ask for it.
