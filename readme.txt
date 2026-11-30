=== UA Admin Menu ===
Contributors: uaserver
Tags: admin menu, dashboard, menu organizer
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later

Organize the WordPress admin sidebar with drag and drop. Create custom headings and move existing menu entries into them. Layout is saved per administrator.

== Features ==
* Reorder top-level admin menu entries.
* Optional live drag mode: reorder items directly in the WordPress admin sidebar and save without opening the plugin editor.
* Move menu entries into collapsible custom headings.
* Reorder submenu entries; submenu lists are collapsed by default in the editor and expand on click.
* Automatically registers the `ua-admin-menu` license service in UA Project Manager / UA Pay Box when that integration is active.
* Freemius Product ID, Plan ID, checkout URL and secret are configured centrally in UA Project Manager, not in this plugin.
* Ukrainian and English interface.
* GitHub release update checker.

== Installation ==
1. Upload the ua-admin-menu folder to /wp-content/plugins/.
2. Activate UA Admin Menu.
3. Open Settings > UA Admin Menu.
4. Drag items and press Save. To edit directly in the WordPress sidebar, enable the live drag mode in this settings page.

== UA Project Manager / Pay Box integration ==
When UA Project Manager is active, this plugin registers the license service with slug `ua-admin-menu` through the public `upb_register_service()` API. The service appears in UA Project Manager → Оплати: послуги (Pay Box Services). Configure Freemius Product ID, Plan ID, Checkout URL, API token and Product Secret centrally there. No payment credentials or duplicate payment settings are stored in UA Admin Menu.

The service is initially created disabled so you can configure and enable it in UA Project Manager. If UA Project Manager is not active, the plugin continues to work as a menu organizer without payment integration.
