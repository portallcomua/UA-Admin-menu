<?php
/**
 * Test-only UA Pay Box stubs. This file is copied to WordPress mu-plugins
 * only in CI; it is never included in either distribution package.
 */
namespace UAPM\PayBox {
    class UPB_Services {
        private static function defaults() {
            return array(
                'id' => 44,
                'name' => 'UA Admin Menu',
                'price' => '',
                'freemius_price_cache' => '',
                'whitelist_domains' => "uaserver.pp.ua\nkeep.example.com",
                'description' => 'Old service description',
                'payment_mode' => 'freemius',
                'privat_konvert_term' => 365,
                'privat_konvert_identity' => 'email',
                'privat_konvert_comment' => 'email',
                'privat_konvert_enabled' => 1,
                'days' => 365,
            );
        }
        public static function get($id) {
            if (44 !== (int) $id) return null;
            $service = get_option('uaam_test_paybox_service', false);
            if (!is_array($service)) {
                $service = self::defaults();
                update_option('uaam_test_paybox_service', $service, false);
            }
            return $service;
        }
        public static function save($id, $service) {
            if (44 !== (int) $id) return false;
            update_option('uaam_test_paybox_service', $service, false);
            return true;
        }
    }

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
    add_action('admin_menu', function () {
        add_menu_page(
            'QA Plugin Menu',
            'QA Plugin Menu',
            'read',
            'qa-plugin-menu',
            function () { echo '<div class="wrap"><h1>QA Plugin Menu</h1></div>'; },
            'dashicons-admin-generic',
            61
        );
    }, 20);

    $GLOBALS['uaam_test_http_log'] = array();
    add_filter('pre_http_request', function ($preempt, $args, $url) {
        if (false !== strpos($url, 'api.github.com')) {
            $GLOBALS['uaam_test_http_log'][] = 'api';
            return array('headers' => array(), 'body' => '', 'response' => array('code' => 429));
        }
        if ('https://github.com/portallcomua/UA-Admin-menu/releases/latest' === $url) {
            $GLOBALS['uaam_test_http_log'][] = 'latest';
            $version = defined('UAAM_VERSION') ? UAAM_VERSION : '1.2.4';
            $parts = array_map('intval', explode('.', $version));
            $parts[2] = (isset($parts[2]) ? $parts[2] : 0) + 1;
            $next_version = implode('.', $parts);
            return array(
                'headers' => array('location' => 'https://github.com/portallcomua/UA-Admin-menu/releases/tag/v' . $next_version),
                'body' => '',
                'response' => array('code' => 302),
            );
        }
        if (false !== strpos($url, '/releases/latest/download/ua-admin-menu-pro.zip')) {
            $GLOBALS['uaam_test_http_log'][] = 'asset';
            return array('headers' => array(), 'body' => '', 'response' => array('code' => 200));
        }
        return $preempt;
    }, 10, 3);

    add_action('wp_ajax_uaam_test_updater', function () {
        if (!current_user_can('manage_options') || !function_exists('uaam_github_update')) {
            wp_send_json_error(array('message' => 'forbidden'), 403);
        }
        delete_transient('uaam_github_release');
        $plugin = plugin_basename(UAAM_FILE);
        $transient = (object) array(
            'checked' => array($plugin => UAAM_VERSION),
            'response' => array(),
        );
        $result = uaam_github_update($transient);
        $update = $result->response[$plugin] ?? null;
        wp_send_json_success(array(
            'version' => $update ? $update->new_version : '',
            'package' => $update ? $update->package : '',
            'requests' => $GLOBALS['uaam_test_http_log'],
        ));
    });

    add_action('wp_ajax_uaam_test_state', function () {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'forbidden'), 403);
        }
        wp_send_json_success(array(
            'role_layouts' => get_option('uaam_pro_role_layouts', array()),
            'paybox_service' => \UAPM\PayBox\UPB_Services::get(44),
            'editor_personal_layout' => get_user_meta((int) get_user_by('login', 'editoruser')->ID, 'uaam_menu_layout', true),
            'role_rules' => get_option('uaam_pro_role_rules', array()),
            'user_hidden' => get_option('uaam_pro_user_hidden', array()),
            'custom_links' => get_option('uaam_pro_custom_links', array()),
            'templates' => get_option('uaam_pro_templates', array()),
            'lock' => get_option('uaam_pro_menu_lock', array()),
            'current_user_id' => get_current_user_id(),
        ));
    });
}
