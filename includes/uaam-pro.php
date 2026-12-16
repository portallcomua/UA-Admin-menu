<?php
if (!defined('ABSPATH')) exit;

function uaam_pro_is_active() {
    $service_getter = '\\UAPM\\PayBox\\upb_service_id';
    $premium_check = '\\UAPM\\PayBox\\wcc_check_user_premium';
    if (!function_exists($service_getter) || !function_exists($premium_check)) return false;
    $service_id = (int) call_user_func($service_getter, 'ua-admin-menu');
    if (!$service_id) return false;
    if (call_user_func($premium_check, get_current_user_id(), $service_id)) return true;

    $admins = get_users(array('role' => 'administrator', 'fields' => array('ID'), 'number' => 20));
    foreach ($admins as $admin) {
        if (call_user_func($premium_check, (int) $admin->ID, $service_id)) return true;
    }
    return false;
}

function uaam_pro_roles() {
    if (!function_exists('get_editable_roles')) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
    }
    return get_editable_roles();
}

function uaam_pro_can_edit_layout() {
    if (!uaam_pro_is_active()) return true;
    $lock = get_option('uaam_pro_menu_lock', array());
    if (empty($lock['locked'])) return true;
    $owner_id = absint($lock['owner'] ?? 0);
    if ($owner_id === get_current_user_id()) return true;
    return !get_user_by('id', $owner_id);
}

function uaam_pro_require_unlocked_layout() {
    if (!uaam_pro_can_edit_layout()) {
        wp_die(esc_html(uaam_text('Структуру меню заблоковано іншим адміністратором.', 'The menu structure is locked by another administrator.')), '', array('response' => 403));
    }
}

function uaam_pro_post_guard($action) {
    if (!current_user_can('manage_options')) wp_die('Forbidden', '', array('response' => 403));
    check_admin_referer($action);
    if (!uaam_pro_is_active()) wp_die(esc_html(uaam_text('Потрібна активна ліцензія PRO.', 'An active PRO license is required.')), '', array('response' => 403));
}

function uaam_pro_redirect() {
    $url = admin_url('admin.php?page=' . UAAM_SLUG);
    $role = isset($_POST['role']) ? sanitize_key(wp_unslash($_POST['role'])) : '';
    if ($role !== '' && isset(uaam_pro_roles()[$role])) {
        $url = add_query_arg('uaam_edit_role', $role, $url);
    }
    wp_safe_redirect($url . '#uaam-pro-tools');
    exit;
}

function uaam_pro_render_tools() {
    if (!uaam_pro_is_active()) return;
    $roles = uaam_pro_roles();
    $role_layouts = get_option('uaam_pro_role_layouts', array());
    $lock = get_option('uaam_pro_menu_lock', array());
    echo '<div id="uaam-pro-tools" class="uaam-pro-tools">';
    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('PRO: Експорт / Імпорт та ролі', 'PRO: Export / Import and Roles')) . '</h3>';
    echo '<p><a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=uaam_pro_export'), 'uaam_pro_export')) . '">' . esc_html(uaam_text('Завантажити резервну копію JSON', 'Download JSON backup')) . '</a></p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_import">';
    wp_nonce_field('uaam_pro_import');
    echo '<textarea name="settings_json" rows="4" class="large-text code" placeholder="' . esc_attr(uaam_text('Вставте JSON налаштувань', 'Paste settings JSON')) . '"></textarea>';
    echo '<p><button class="button">' . esc_html(uaam_text('Імпортувати налаштування', 'Import settings')) . '</button></p></form>';
    if ($role_layouts) {
        echo '<p><strong>' . esc_html(uaam_text('Активні макети ролей:', 'Active role layouts:')) . '</strong> ';
        foreach ($role_layouts as $rslug => $rlayout) {
            if (isset($roles[$rslug])) echo esc_html(translate_user_role($roles[$rslug]['name'])) . ' ';
        }
        echo '</p>';
    }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_toggle_lock">';
    wp_nonce_field('uaam_pro_toggle_lock');
    echo '<button class="button">' . esc_html(!empty($lock['locked']) ? uaam_text('Розблокувати меню', 'Unlock menu') : uaam_text('Заблокувати меню для інших адміністраторів', 'Lock menu for other admins')) . '</button></form>';
    echo '</section></div>';
}

function uaam_pro_export() {
    uaam_pro_post_guard('uaam_pro_export');
    $data = array(
        'version' => UAAM_VERSION,
        'layout' => uaam_user_layout(),
        'variants' => uaam_user_variants(),
        'role_layouts' => get_option('uaam_pro_role_layouts', array()),
    );
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="ua-admin-menu-settings.json"');
    echo wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}
add_action('admin_post_uaam_pro_export', 'uaam_pro_export');

function uaam_pro_import() {
    uaam_pro_post_guard('uaam_pro_import');
    uaam_pro_require_unlocked_layout();
    $raw_input = isset($_POST['settings_json']) ? wp_unslash($_POST['settings_json']) : '';
    $data = is_string($raw_input) ? json_decode($raw_input, true) : null;
    if (!is_array($data) || !isset($data['layout']) || !is_array($data['layout'])) {
        wp_die(esc_html(uaam_text('Некоректний JSON налаштувань.', 'Invalid settings JSON.')), '', array('response' => 400));
    }
    update_user_meta(get_current_user_id(), 'uaam_menu_layout', uaam_sanitize_layout($data['layout'], 0));
    if (!empty($data['variants']) && is_array($data['variants'])) {
        update_user_meta(get_current_user_id(), 'uaam_menu_variants', $data['variants']);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_import', 'uaam_pro_import');

function uaam_pro_toggle_lock() {
    if (!current_user_can('manage_options')) wp_die('Forbidden', '', array('response' => 403));
    check_admin_referer('uaam_pro_toggle_lock');
    $lock = get_option('uaam_pro_menu_lock', array());
    if (!empty($lock['locked'])) {
        update_option('uaam_pro_menu_lock', array('locked' => 0, 'owner' => 0), false);
    } else {
        update_option('uaam_pro_menu_lock', array('locked' => 1, 'owner' => get_current_user_id(), 'time' => time()), false);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_toggle_lock', 'uaam_pro_toggle_lock');

add_action('admin_enqueue_scripts', function($hook) {
    if (($hook !== 'toplevel_page_' . UAAM_SLUG && $hook !== 'settings_page_' . UAAM_SLUG) || !uaam_pro_is_active()) return;
    $css = '.uaam-pro-tools{max-width:840px;margin:16px 0}.uaam-pro-section{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:14px}';
    wp_add_inline_style('uaam-admin-style', $css);
}, 20);
