<?php
/**
 * Verify UA Admin Menu delegates every PRO decision to the central UA Pay Box.
 * Run with: php tests/test-pro-license.php
 */
namespace UAPM\PayBox {
    function upb_service_id($slug) {
        return 'ua-admin-menu' === $slug ? (int) ($GLOBALS['uaam_test_service_id'] ?? 0) : 0;
    }

    function wcc_check_user_premium($user_id, $service_id) {
        $GLOBALS['uaam_test_license_calls'][] = array((int) $user_id, (int) $service_id);
        return !empty($GLOBALS['uaam_test_premium']);
    }
}

namespace {
    define('ABSPATH', __DIR__ . '/');
    function plugin_dir_path($file) { return dirname($file) . '/'; }
    function add_action() {}
    function add_filter() {}
    function get_current_user_id() { return 17; }

    require dirname(__DIR__) . '/ua-admin-menu.php';

    function uaam_license_assert($condition, $message) {
        if (!$condition) {
            fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
            exit(1);
        }
    }

    $GLOBALS['uaam_test_service_id'] = 44;
    $GLOBALS['uaam_test_premium'] = false;
    $GLOBALS['uaam_test_license_calls'] = array();
    uaam_license_assert(false === uaam_pro_is_active(), 'inactive Pay Box license keeps PRO disabled');
    uaam_license_assert(array(array(17, 44)) === $GLOBALS['uaam_test_license_calls'], 'Pay Box checks the current administrator and registered service');

    $GLOBALS['uaam_test_premium'] = true;
    uaam_license_assert(true === uaam_pro_is_active(), 'active Pay Box license enables PRO');

    $GLOBALS['uaam_test_service_id'] = 0;
    $GLOBALS['uaam_test_license_calls'] = array();
    uaam_license_assert(false === uaam_pro_is_active(), 'missing Pay Box service cannot enable PRO');
    uaam_license_assert(array() === $GLOBALS['uaam_test_license_calls'], 'no license lookup occurs without a registered service');

    echo "UA Admin Menu Pay Box license bridge tests: OK" . PHP_EOL;
}
