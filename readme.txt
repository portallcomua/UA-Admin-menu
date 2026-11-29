=== UA Admin Menu ===
Contributors: uaserver
Tags: admin menu, dashboard, menu organizer
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Organize the WordPress admin sidebar with drag and drop. Create custom headings and move existing menu entries into them. Layout is saved per administrator.

== Features ==
* Reorder top-level admin menu entries.
* Move menu entries into collapsible custom headings.
* Reorder submenu entries.
* Ukrainian and English interface.
* GitHub release update checker.

== Installation ==
1. Upload the ua-admin-menu folder to /wp-content/plugins/.
2. Activate UA Admin Menu.
3. Open Settings > UA Admin Menu.
4. Drag items and press Save.

== Notes ==
The payment settings section connects to UA Pay Box using its REST endpoint POST /wp-json/upb/v1/license/status. Configure the Pay Box base URL and service slug here; configure Freemius Product ID, Plan ID, Checkout URL and Product Secret in UA Pay Box. The plugin checks the current administrator email and displays the license status. It does not add paid feature restrictions because no Pro-only feature set has been specified.
