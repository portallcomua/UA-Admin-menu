<?php
/**
 * Test-only UA Pay Box stubs. This file is copied to WordPress mu-plugins
 * only in CI; it is never included in either distribution package.
 */
namespace UAPM\PayBox {
    function upb_service_id($slug) {
        return 'ua-admin-menu' === $slug ? 44 : 0;
    }
    function wcc_check_user_premium($user_id, $service_id) {
        return 44 === (int) $service_id;
    }
    function upb_buy_button($service_id, $label, $class = '') {
        return '<a class="' . esc_attr($class) . '" href="#">' . esc_html($label) . '</a>';
    }
    function upb_register_service($slug, $name, $args = array()) {
        return 'ua-admin-menu' === $slug ? 44 : 0;
    }
}
