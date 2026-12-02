<?php
/**
 * Lightweight regression tests for the layout normalization and merge logic.
 * Run with: php tests/test-layout.php
 */
define('ABSPATH', __DIR__ . '/');
function plugin_dir_path($file) { return dirname($file) . '/'; }
function add_action() {}
function add_filter() {}
function determine_locale() { return 'uk'; }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function wp_check_invalid_utf8($value, $strip = false) { return (string) $value; }
function wp_strip_all_tags($value) { return strip_tags((string) $value); }
function sanitize_html_class($value) { return preg_replace('/[^A-Za-z0-9_-]/', '', (string) $value); }
function wp_generate_uuid4() { return 'test-uuid'; }
function get_user_meta() { return array(); }

require dirname(__DIR__) . '/ua-admin-menu.php';

function uaam_test_assert($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}

$saved = array(
    array(
        'id' => 'group-content',
        'type' => 'group',
        'label' => 'Content',
        'children' => array(
            array('id' => 'menu-posts', 'type' => 'item', 'label' => 'Old Posts', 'children' => array(
                array('id' => 'upload.php', 'type' => 'item', 'label' => 'Media', 'children' => array())
            ))
        )
    ),
    array('id' => 'menu-settings', 'type' => 'item', 'label' => 'Settings', 'children' => array())
);

$current = array(
    array('id' => 'menu-posts', 'type' => 'item', 'label' => 'Posts', 'children' => array(
        array('id' => 'upload.php', 'type' => 'item', 'label' => 'Media', 'children' => array()),
        array('id' => 'edit-comments.php', 'type' => 'item', 'label' => 'Comments', 'children' => array())
    )),
    array('id' => 'menu-settings', 'type' => 'item', 'label' => 'Settings', 'children' => array()),
    array('id' => 'menu-plugins', 'type' => 'item', 'label' => 'Plugins', 'children' => array())
);

$merged = uaam_merge_layout_with_menu_tree($saved, $current);
uaam_test_assert(count($merged) === 3, 'new top-level menu item is appended without duplicating saved items');
uaam_test_assert($merged[0]['type'] === 'group' && $merged[0]['label'] === 'Content', 'custom group and its label are preserved');
uaam_test_assert($merged[0]['children'][0]['label'] === 'Posts', 'renamed WordPress menu labels are refreshed');
uaam_test_assert(count($merged[0]['children'][0]['children']) === 2, 'new submenu entries are merged into an existing saved parent');
uaam_test_assert($merged[2]['id'] === 'menu-plugins', 'new plugin menu item becomes available at the root');
uaam_test_assert($merged[1]['id'] === 'menu-settings', 'saved root order is preserved');

$hidden = array(
    array('id' => 'menu-posts', 'type' => 'item', 'label' => 'Posts', 'hidden' => 1, 'children' => array())
);
$hidden_merged = uaam_merge_layout_with_menu_tree($hidden, $current);
uaam_test_assert(!empty($hidden_merged[0]['hidden']), 'hidden state survives menu-tree merge');
uaam_test_assert($hidden_merged[1]['id'] === 'menu-settings', 'hidden items do not cause unrelated items to disappear');

$encoded = uaam_sanitize_layout(array(
    array('id' => 'admin.php?page=plugin%2Fsettings&tab=main', 'type' => 'item', 'label' => 'Plugin Settings', 'children' => array())
), 0);
uaam_test_assert($encoded[0]['id'] === 'admin.php?page=plugin%2Fsettings&tab=main', 'percent-encoded menu slugs survive layout sanitization');

echo "UA Admin Menu layout tests: OK" . PHP_EOL;
