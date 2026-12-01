<?php
/**
 * UA Admin Menu PRO module.
 * All paid functionality is isolated here so the WordPress.org build can omit this file.
 */
if (!defined('ABSPATH')) { exit; }

function uaam_pro_service_id() {
    $fn = '\\UAPM\\PayBox\\upb_service_id';
    return function_exists($fn) ? (int) call_user_func($fn, 'ua-admin-menu') : 0;
}

function uaam_pro_is_active() {
    $id = uaam_pro_service_id();
    $fn = '\\UAPM\\PayBox\\wcc_check_user_premium';
    return $id > 0 && function_exists($fn) && (bool) call_user_func($fn, get_current_user_id(), $id);
}

function uaam_pro_can_edit_layout() {
    if (!uaam_pro_is_active()) return true;
    $lock = get_option('uaam_pro_menu_lock', array());
    if (empty($lock['locked'])) return true;
    return (int) ($lock['owner'] ?? 0) === get_current_user_id();
}

function uaam_pro_roles() {
    if (!function_exists('wp_roles')) return array();
    return wp_roles()->roles;
}

function uaam_pro_render_tools() {
    if (!uaam_pro_is_active()) {
        echo '<div class="uaam-pro-upsell"><h2>' . esc_html(uaam_text('Розширені можливості PRO', 'Advanced PRO features')) . '</h2><p>' . esc_html(uaam_text('Після активації довічної ліцензії відкриються керування меню за ролями, власні посилання, шаблони, імпорт/експорт і блокування структури.', 'Activate the lifetime license to unlock role-based menu access, custom links, templates, import/export and menu locking.')) . '</p></div>';
        return;
    }
    $rules = get_option('uaam_pro_role_rules', array());
    $links = get_option('uaam_pro_custom_links', array());
    $templates = get_option('uaam_pro_templates', array());
    $lock = get_option('uaam_pro_menu_lock', array());
    $tree = function_exists('uaam_get_menu_tree') ? uaam_get_menu_tree() : array();
    $roles = uaam_pro_roles();
    echo '<div class="uaam-pro-tools"><h2>' . esc_html(uaam_text('Розширені налаштування PRO', 'PRO advanced settings')) . '</h2>';
    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('Доступ до пунктів меню за ролями', 'Menu access by role')) . '</h3>';
    echo '<p>' . esc_html(uaam_text('Якщо для пункту не вибрано ролі, він доступний усім ролям, яким його дозволяє WordPress.', 'If no roles are selected, the item remains available to all roles permitted by WordPress.')) . '</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_save_roles">';
    wp_nonce_field('uaam_pro_save_roles');
    echo '<div class="uaam-pro-role-table">';
    $walk = function($nodes, $depth = 0) use (&$walk, $rules, $roles) {
        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === 'group') { $walk($node['children'] ?? array(), $depth + 1); continue; }
            $id = (string) ($node['id'] ?? '');
            if ($id === '') continue;
            $selected = isset($rules[$id]) && is_array($rules[$id]) ? $rules[$id] : array();
            echo '<div class="uaam-pro-role-row"><strong>' . esc_html(str_repeat('— ', min(3, $depth)) . ($node['label'] ?? $id)) . '</strong><input type="hidden" name="rules[' . esc_attr($id) . '][present]" value="1"><div>';
            foreach ($roles as $role => $data) {
                echo '<label><input type="checkbox" name="rules[' . esc_attr($id) . '][roles][]" value="' . esc_attr($role) . '" ' . checked(in_array($role, $selected, true), true, false) . '> ' . esc_html(translate_user_role($data['name'])) . '</label> ';
            }
            echo '</div></div>';
        }
    };
    $walk($tree);
    echo '</div><p><button class="button button-primary">' . esc_html(uaam_text('Зберегти доступ за ролями', 'Save role access')) . '</button></p></form></section>';

    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('Власні пункти меню', 'Custom menu links')) . '</h3>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_add_link">';
    wp_nonce_field('uaam_pro_add_link');
    echo '<p><input required name="label" type="text" class="regular-text" placeholder="' . esc_attr(uaam_text('Назва пункту', 'Menu label')) . '"> <input required name="url" type="url" class="regular-text" placeholder="https://example.com"></p>';
    echo '<p><input name="icon" type="text" class="regular-text" value="dashicons-admin-links" placeholder="dashicons-admin-links"> <select name="capability">';
    foreach (array('read','edit_posts','upload_files','manage_options') as $cap) echo '<option value="' . esc_attr($cap) . '">' . esc_html($cap) . '</option>';
    echo '</select> <button class="button button-primary">' . esc_html(uaam_text('Додати пункт', 'Add menu item')) . '</button></p></form>';
    if ($links) {
        echo '<ul class="uaam-pro-links">';
        foreach ($links as $key => $link) {
            echo '<li><span class="dashicons ' . esc_attr($link['icon'] ?? 'dashicons-admin-links') . '"></span> ' . esc_html($link['label'] ?? '') . ' <code>' . esc_html($link['url'] ?? '') . '</code> <form class="uaam-inline-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_delete_link"><input type="hidden" name="key" value="' . esc_attr($key) . '">';
            wp_nonce_field('uaam_pro_delete_link');
            echo '<button class="button-link-delete">' . esc_html(uaam_text('Видалити', 'Delete')) . '</button></form></li>';
        }
        echo '</ul>';
    }
    echo '</section>';

    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('Шаблони меню', 'Menu templates')) . '</h3>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_save_template">';
    wp_nonce_field('uaam_pro_save_template');
    echo '<input required name="template_name" type="text" class="regular-text" placeholder="' . esc_attr(uaam_text('Назва шаблону', 'Template name')) . '"> <button class="button">' . esc_html(uaam_text('Зберегти поточне меню як шаблон', 'Save current layout as template')) . '</button></form>';
    if ($templates) {
        foreach ($templates as $key => $template) {
            echo '<div class="uaam-pro-template"><strong>' . esc_html($template['name'] ?? '') . '</strong><form class="uaam-inline-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_apply_template"><input type="hidden" name="key" value="' . esc_attr($key) . '">';
            wp_nonce_field('uaam_pro_apply_template');
            echo '<button class="button">' . esc_html(uaam_text('Застосувати', 'Apply')) . '</button></form></div>';
        }
    }
    echo '</section>';

    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('Експорт та імпорт', 'Export and import')) . '</h3>';
    echo '<p><a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=uaam_pro_export'), 'uaam_pro_export')) . '">' . esc_html(uaam_text('Завантажити резервну копію налаштувань', 'Download settings backup')) . '</a></p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_import">';
    wp_nonce_field('uaam_pro_import');
    echo '<textarea name="settings_json" rows="5" class="large-text code" placeholder="' . esc_attr(uaam_text('Вставте JSON-файл налаштувань', 'Paste settings JSON')) . '"></textarea><p><button class="button">' . esc_html(uaam_text('Імпортувати налаштування', 'Import settings')) . '</button></p></form></section>';

    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('Захист структури меню', 'Protect menu structure')) . '</h3>';
    echo '<p>' . esc_html(uaam_text('Блокування не дозволяє іншим адміністраторам змінювати збережену структуру. Власник блокування зможе редагувати її.', 'Locking prevents other administrators from changing the saved structure. The lock owner can still edit it.')) . '</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_toggle_lock">';
    wp_nonce_field('uaam_pro_toggle_lock');
    echo '<button class="button ' . (!empty($lock['locked']) ? 'button-secondary' : 'button-primary') . '">' . esc_html(!empty($lock['locked']) ? uaam_text('Розблокувати меню', 'Unlock menu') : uaam_text('Заблокувати меню для інших адміністраторів', 'Lock menu for other administrators')) . '</button></form>';
    echo '</section></div>';
}

function uaam_pro_register_custom_links() {
    if (!uaam_pro_is_active()) return;
    $links = get_option('uaam_pro_custom_links', array());
    foreach ($links as $key => $link) {
        $label = sanitize_text_field($link['label'] ?? '');
        $url = esc_url_raw($link['url'] ?? '');
        $cap = sanitize_key($link['capability'] ?? 'manage_options');
        if (!$label || !$url || !wp_http_validate_url($url)) continue;
        add_menu_page($label, $label, $cap, 'uaam-custom-' . sanitize_key($key), function() use ($url) {
            if (!current_user_can('manage_options') && !current_user_can('read')) wp_die(esc_html__('Access denied.', 'ua-admin-menu'));
            wp_safe_redirect($url);
            exit;
        }, sanitize_html_class($link['icon'] ?? 'dashicons-admin-links'), 80);
    }
}
add_action('admin_menu', 'uaam_pro_register_custom_links', 9998);

function uaam_pro_apply_role_rules() {
    if (!uaam_pro_is_active()) return;
    $rules = get_option('uaam_pro_role_rules', array());
    if (!$rules || !is_array($rules)) return;
    $user = wp_get_current_user();
    $roles = (array) $user->roles;
    global $menu, $submenu;
    foreach ($rules as $slug => $rule) {
        $allowed = isset($rule['roles']) && is_array($rule['roles']) ? $rule['roles'] : array();
        if (!$allowed || array_intersect($roles, $allowed)) continue;
        remove_menu_page($slug);
        foreach ((array) $submenu as $parent => $items) {
            foreach ((array) $items as $item) {
                if (isset($item[2]) && (string) $item[2] === (string) $slug) remove_submenu_page($parent, $slug);
            }
        }
    }
}
add_action('admin_menu', 'uaam_pro_apply_role_rules', 99999);

function uaam_pro_post_guard($action) {
    if (!current_user_can('manage_options')) wp_die('Forbidden', 403);
    check_admin_referer($action);
    if (!uaam_pro_is_active()) wp_die(esc_html(uaam_text('Потрібна активна ліцензія PRO.', 'An active PRO license is required.')), 403);
}
function uaam_pro_redirect() {
    wp_safe_redirect(admin_url('options-general.php?page=' . UAAM_SLUG . '#uaam-pro-tools'));
    exit;
}
function uaam_pro_save_roles() {
    uaam_pro_post_guard('uaam_pro_save_roles');
    $in = isset($_POST['rules']) ? wp_unslash($_POST['rules']) : array();
    $out = array();
    foreach ((array) $in as $id => $rule) {
        $id = sanitize_text_field($id);
        $roles = array_values(array_intersect(array_map('sanitize_key', (array) ($rule['roles'] ?? array())), array_keys(uaam_pro_roles())));
        if ($id !== '') $out[$id] = array('roles' => $roles);
    }
    update_option('uaam_pro_role_rules', $out, false);
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_save_roles', 'uaam_pro_save_roles');

function uaam_pro_add_link() {
    uaam_pro_post_guard('uaam_pro_add_link');
    $label = sanitize_text_field(wp_unslash($_POST['label'] ?? ''));
    $url = esc_url_raw(wp_unslash($_POST['url'] ?? ''));
    $icon = sanitize_html_class(wp_unslash($_POST['icon'] ?? 'dashicons-admin-links'));
    $cap = sanitize_key(wp_unslash($_POST['capability'] ?? 'manage_options'));
    if ($label && wp_http_validate_url($url) && in_array($cap, array('read','edit_posts','upload_files','manage_options'), true)) {
        $links = get_option('uaam_pro_custom_links', array());
        $key = 'link_' . wp_generate_password(8, false, false);
        $links[$key] = array('label' => $label, 'url' => $url, 'icon' => $icon, 'capability' => $cap);
        update_option('uaam_pro_custom_links', $links, false);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_add_link', 'uaam_pro_add_link');

function uaam_pro_delete_link() {
    uaam_pro_post_guard('uaam_pro_delete_link');
    $key = sanitize_key(wp_unslash($_POST['key'] ?? ''));
    $links = get_option('uaam_pro_custom_links', array());
    unset($links[$key]);
    update_option('uaam_pro_custom_links', $links, false);
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_delete_link', 'uaam_pro_delete_link');

function uaam_pro_save_template() {
    uaam_pro_post_guard('uaam_pro_save_template');
    $name = sanitize_text_field(wp_unslash($_POST['template_name'] ?? ''));
    if ($name) {
        $templates = get_option('uaam_pro_templates', array());
        $templates['tpl_' . wp_generate_password(8, false, false)] = array('name' => $name, 'layout' => uaam_user_layout());
        update_option('uaam_pro_templates', $templates, false);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_save_template', 'uaam_pro_save_template');

function uaam_pro_apply_template() {
    uaam_pro_post_guard('uaam_pro_apply_template');
    $key = sanitize_key(wp_unslash($_POST['key'] ?? ''));
    $templates = get_option('uaam_pro_templates', array());
    if (isset($templates[$key]['layout']) && is_array($templates[$key]['layout'])) update_user_meta(get_current_user_id(), 'uaam_menu_layout', uaam_sanitize_layout($templates[$key]['layout'], 0));
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_apply_template', 'uaam_pro_apply_template');

function uaam_pro_export() {
    uaam_pro_post_guard('uaam_pro_export');
    $data = array('version' => UAAM_VERSION, 'layout' => uaam_user_layout(), 'role_rules' => get_option('uaam_pro_role_rules', array()), 'custom_links' => get_option('uaam_pro_custom_links', array()), 'templates' => get_option('uaam_pro_templates', array()));
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="ua-admin-menu-settings.json"');
    echo wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}
add_action('admin_post_uaam_pro_export', 'uaam_pro_export');

function uaam_pro_import() {
    uaam_pro_post_guard('uaam_pro_import');
    $raw = wp_unslash($_POST['settings_json'] ?? '');
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['layout']) || !is_array($data['layout'])) wp_die(esc_html(uaam_text('Некоректний JSON налаштувань.', 'Invalid settings JSON.')), 400);
    update_user_meta(get_current_user_id(), 'uaam_menu_layout', uaam_sanitize_layout($data['layout'], 0));
    foreach (array('role_rules' => 'uaam_pro_role_rules', 'custom_links' => 'uaam_pro_custom_links', 'templates' => 'uaam_pro_templates') as $key => $option) {
        if (isset($data[$key]) && is_array($data[$key])) update_option($option, $data[$key], false);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_import', 'uaam_pro_import');

function uaam_pro_toggle_lock() {
    uaam_pro_post_guard('uaam_pro_toggle_lock');
    $lock = get_option('uaam_pro_menu_lock', array());
    if (!empty($lock['locked']) && (int) ($lock['owner'] ?? 0) === get_current_user_id()) {
        update_option('uaam_pro_menu_lock', array('locked' => 0, 'owner' => 0), false);
    } else {
        update_option('uaam_pro_menu_lock', array('locked' => 1, 'owner' => get_current_user_id(), 'time' => time()), false);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_toggle_lock', 'uaam_pro_toggle_lock');

add_action('admin_enqueue_scripts', function($hook) {
    if ($hook !== 'settings_page_' . UAAM_SLUG || !uaam_pro_is_active()) return;
    $css = '.uaam-pro-tools{max-width:980px;margin:22px 0}.uaam-pro-section{background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin:14px 0}.uaam-pro-section h3{margin-top:0}.uaam-pro-role-row{display:grid;grid-template-columns:minmax(180px,260px) 1fr;gap:12px;padding:8px 0;border-bottom:1px solid #eee}.uaam-pro-role-row label{display:inline-block;margin:0 12px 6px 0}.uaam-pro-template{display:flex;gap:12px;align-items:center;margin:8px 0}.uaam-inline-form{display:inline-block;margin-left:8px}.uaam-pro-links li{padding:6px 0}.uaam-pro-upsell{max-width:760px;background:#fff;border:1px solid #c3c4c7;padding:16px;margin:16px 0}';
    wp_add_inline_style('uaam-admin-style', $css);
});
