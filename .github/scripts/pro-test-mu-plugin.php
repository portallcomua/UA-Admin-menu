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

namespace {
    add_action('wp_ajax_uaam_test_state', function () {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'forbidden'), 403);
        }
        wp_send_json_success(array(
            'role_layouts' => get_option('uaam_pro_role_layouts', array()),
            'role_rules' => get_option('uaam_pro_role_rules', array()),
            'user_hidden' => get_option('uaam_pro_user_hidden', array()),
            'custom_links' => get_option('uaam_pro_custom_links', array()),
            'templates' => get_option('uaam_pro_templates', array()),
            'lock' => get_option('uaam_pro_menu_lock', array()),
        ));
    });
}
