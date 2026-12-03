=== UA Admin Menu ===
Contributors: uaserver
Tags: admin menu, menu editor, dashboard, drag and drop, menu organizer
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organize the WordPress admin sidebar with drag-and-drop groups, custom headings, and nested submenus.

== Description ==

UA Admin Menu helps WordPress administrators organize the left-hand dashboard menu without editing theme files or changing plugin code.

Create custom headings such as “Content” or “Management”, move existing WordPress and plugin menu entries into those headings, reorder submenu items, and build nested submenu structures. Your arrangement is saved to your WordPress user account.

The plugin also provides a live editing mode directly in the WordPress sidebar. You can rearrange entries, create and rename headings, hide entries, and use Undo and Redo before saving.

== Features ==

* Drag and drop top-level WordPress admin menu entries.
* Create custom, non-clickable menu headings.
* Move menu entries into custom headings.
* Create submenu levels by dropping entries into other menu entries.
* Reorder entries inside headings and submenus.
* Hide menu entries from your own dashboard and restore them later.
* Undo and Redo changes before saving.
* Save the complete arrangement with one Save button.
* Edit the menu directly in the WordPress sidebar using Live Drag Mode.
* Keep each administrator’s personal menu arrangement.
* Ukrainian and English interface.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New > Upload Plugin, or copy the ua-admin-menu folder to /wp-content/plugins/.
2. Activate UA Admin Menu through the Plugins screen.
3. Open Settings > UA Admin Menu.
4. Drag menu entries to arrange them and use “Create heading” to add a custom group.
5. Press Save to apply the arrangement to your WordPress admin sidebar.
6. To edit directly in the sidebar, enable Live Drag Mode on the plugin settings page.

== Frequently Asked Questions ==

= Does UA Admin Menu change the public website? =

No. It only changes the WordPress administration menu. It does not change your public website navigation or frontend content.

= Are menu changes shared with every administrator? =

No. The Free version saves the menu arrangement to the current administrator’s WordPress user account.

= Can I restore a hidden menu entry? =

Yes. Open Settings > UA Admin Menu and use the Restore control next to the hidden entry.

= Can I undo a drag-and-drop action? =

Yes. Use Undo and Redo before pressing Save. The editing history is kept while the editor page remains open.

= What happens when another plugin adds a new admin menu item? =

The editor merges the saved arrangement with the current WordPress menu so newly registered entries remain available to arrange.

= Does the plugin require an external account or service? =

No. The Free version works inside WordPress and does not require an external account.

== Screenshots ==

1. The visual menu editor with custom headings and grouped entries.
2. Expanded menu groups and nested submenu entries in the editor.
3. Creating a custom heading and arranging menu entries.
4. Live Drag Mode with editing controls in the WordPress sidebar.
5. A custom group expanded in the live WordPress sidebar.
6. The editor displayed on a narrow mobile viewport.

== Changelog ==

= 1.2.1 =
* Added an explicit “Do not display” switch for each menu item in the editor.
* The visibility switch updates the saved layout and supports restoring hidden items.

= 1.2.0 =
* Rebuilt live sidebar rendering to preserve nested menu structure and hidden submenu entries.
* Improved live sidebar rendering for nested menu entries and hidden submenu items.
* Improved menu layout merging when plugins add or remove admin menu entries.
* Added automated WordPress compatibility and package validation.
* Added updated WordPress.org screenshots, icon, and banner materials.

= 1.1.3 =
* Visual drag-and-drop menu editor with custom headings.
* Live sidebar drag mode.
* Nested submenu support.
* Undo and Redo controls.
* Hide and restore menu entries.
* Ukrainian and English interface.
