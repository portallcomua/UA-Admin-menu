=== UA Admin Menu ===
Contributors: uaserver
Tags: admin menu, menu editor, drag and drop, accordion menu, presets
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later

Organize your WordPress admin menu with drag-and-drop (both on the plugin page and live in the sidebar), inactive accordion/flyout headings, reversible disabling, undo/redo history, and saved menu variants.

== Changelog ==

= 1.3.0 =
* Fixed admin_enqueue_scripts hook check (toplevel_page_ua-admin-menu instead of settings_page_ua-admin-menu) so editor JS/CSS always load.
* Fixed admin-post redirect URL (admin.php?page=ua-admin-menu instead of options-general.php).
* Fixed CPT and plugin submenu ID matching using $entry[5] hooknames and normalized ?page= slugs.
* Added inactive headings (e.g. "ІГРИ") with downward accordion click toggle (persisted in localStorage) and right-side hover flyout modeled after UA Project Manager.
* Added free Saved Menu Variants (presets) with 1-click switching and automatic pre-switch backup rollback.
* Improved Disable-without-deleting toggle, search/filter bar, and custom item renaming.
