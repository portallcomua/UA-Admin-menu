<?php
/**
 * Regression tests for UA Admin Menu v1.3.0 layout merge, sanitization, and CPT ID resolution.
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
function current_time() { return '2026-12-16 12:00:00'; }

require dirname(__DIR__) . '/ua-admin-menu.php';

function uaam_test_assert($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}

uaam_test_assert(uaam_resolve_menu_id('edit.php?post_type=game') === 'menu-posts-game', 'CPT slug resolves to menu-posts-{type}');
uaam_test_assert(uaam_resolve_menu_id('edit.php?post_type=product', 'menu-posts-product') === 'menu-posts-product', 'hookname takes precedence');

$saved = array(
    array(
        'id' => 'group-games',
        'type' => 'group',
        'label' => 'ІГРИ',
        'children' => array(
            array('id' => 'menu-posts-game', 'type' => 'item', 'label' => 'Ігри', 'custom_label' => 'Ігра 1', 'children' => array()),
            array('id' => 'menu-comments', 'type' => 'item', 'label' => 'Коментарі', 'hidden' => 1, 'children' => array())
        )
    )
);

$current = array(
    array('id' => 'menu-posts-game', 'type' => 'item', 'label' => 'Games', 'children' => array()),
    array('id' => 'menu-comments', 'type' => 'item', 'label' => 'Comments', 'children' => array()),
    array('id' => 'menu-plugins', 'type' => 'item', 'label' => 'Plugins', 'children' => array())
);

$merged = uaam_merge_layout_with_menu_tree($saved, $current);
uaam_test_assert($merged[0]['type'] === 'group' && $merged[0]['label'] === 'ІГРИ', 'custom inactive heading preserved');
uaam_test_assert($merged[0]['children'][0]['custom_label'] === 'Ігра 1', 'custom_label preserved across merge');
uaam_test_assert(!empty($merged[0]['children'][1]['hidden']), 'disabled state preserved without deletion');
uaam_test_assert($merged[1]['id'] === 'menu-plugins', 'new top-level plugin item appended');

echo "UA Admin Menu v1.3.0 layout tests: OK" . PHP_EOL;
