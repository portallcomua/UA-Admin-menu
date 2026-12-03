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

function uaam_pro_payment_links() {
    $id = uaam_pro_service_id();
    if ($id < 1 || !class_exists('\\\\UAPM\\\\PayBox\\\\UPB_Services')) return array('', '');
    $service = call_user_func('\\\\UAPM\\\\PayBox\\\\UPB_Services::get', $id);
    if (!is_array($service)) return array('', '');
    $freemius = '';
    if (class_exists('\\\\UAPM\\\\PayBox\\\\UPB_Freemius')) {
        $freemius = (string) call_user_func('\\\\UAPM\\\\PayBox\\\\UPB_Freemius::checkout_url', $service);
    }
    if (!$freemius && !empty($service['checkout_url'])) $freemius = (string) $service['checkout_url'];
    $privat = '';
    if (!empty($service['privat_konvert_enabled']) && !empty($service['privat_konvert_url'])) {
        $privat = (string) $service['privat_konvert_url'];
    } elseif (!empty($service['privat_enabled']) && !empty($service['privat_url'])) {
        $privat = (string) $service['privat_url'];
    }
    return array(esc_url($freemius), esc_url($privat));
}

function uaam_pro_is_active() {
    $id = uaam_pro_service_id();
    $fn = '\\UAPM\\PayBox\\wcc_check_user_premium';
    if ($id < 1 || !function_exists($fn)) return false;

    // UA Pay Box is the single source of truth. Its domain-bound license
    // authorizes every administrator on the purchased production domain;
    // its local-copy rule requires the same purchaser account/email.
    return (bool) call_user_func($fn, get_current_user_id(), $id);
}

function uaam_pro_can_edit_layout() {
    $lock = get_option('uaam_pro_menu_lock', array());
    if (empty($lock['locked'])) return true;
    $owner_id = absint($lock['owner'] ?? 0);
    if ($owner_id < 1 || !get_user_by('id', $owner_id)) return true;
    // Once locked, only its owner may edit, regardless of other admins'
    // license state. The owner can always recover or release their own lock.
    return $owner_id === get_current_user_id();
}

function uaam_pro_require_unlocked_layout() {
    if (!uaam_pro_can_edit_layout()) {
        wp_die(esc_html(uaam_text('Структуру меню заблоковано іншим адміністратором.', 'The menu structure is locked by another administrator.')), '', array('response' => 403));
    }
}

function uaam_pro_roles() {
    if (!function_exists('wp_roles')) return array();
    return wp_roles()->roles;
}

function uaam_pro_render_tools() {
    if (!uaam_pro_is_active()) {
        echo '<div class="uaam-pro-upsell"><h2>' . esc_html(uaam_text('Розширені можливості PRO', 'Advanced PRO features')) . '</h2><p>' . esc_html(uaam_text('Після активації довічної ліцензії відкриються керування меню за ролями, власні посилання, шаблони, імпорт/експорт і блокування структури.', 'Activate the lifetime license to unlock role-based menu access, custom links, templates, import/export and menu locking.')) . '</p>';
        list($freemius_url, $privat_url) = uaam_pro_payment_links();
        if ($freemius_url) echo '<p><a class="button button-primary" href="' . esc_url($freemius_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html(uaam_text('Придбати PRO через Freemius', 'Buy PRO with Freemius')) . '</a></p>';
        if ($privat_url) echo '<p><a class="button" href="' . esc_url($privat_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html(uaam_text('Оплатити через Приват Конверт', 'Pay with Privat Konvert')) . '</a></p>';
        echo '</div>';
        return;
    }
    $rules = get_option('uaam_pro_role_rules', array());
    $links = get_option('uaam_pro_custom_links', array());
    $templates = get_option('uaam_pro_templates', array());
    $lock = get_option('uaam_pro_menu_lock', array());
    $tree = function_exists('uaam_get_menu_tree') ? uaam_get_menu_tree() : array();
    $roles = uaam_pro_roles();
    echo '<div class="uaam-pro-tools" id="uaam-pro-tools"><h2>' . esc_html(uaam_text('Розширені налаштування PRO', 'PRO advanced settings')) . '</h2>';

    // Store a complete menu arrangement for a selected role. This is distinct
    // from the role visibility rules below.
    $role_layouts = get_option('uaam_pro_role_layouts', array());
    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('Окрема структура меню для ролі', 'Separate menu layout for a role')) . '</h3>';
    echo '<p>' . esc_html(uaam_text('Можна призначити поточний особистий макет ролі або вибрати роль у редакторі меню вище й редагувати її структуру безпосередньо.', 'Assign your current personal layout to a role, or select a role in the menu editor above and edit that role layout directly.')) . '</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_save_role_layout">';
    wp_nonce_field('uaam_pro_save_role_layout');
    echo '<select name="role" required>';
    foreach ($roles as $role_slug => $role_data) {
        echo '<option value="' . esc_attr($role_slug) . '">' . esc_html(translate_user_role($role_data['name'])) . '</option>';
    }
    echo '</select> <button class="button button-primary">' . esc_html(uaam_text('Призначити поточне меню цій ролі', 'Assign current menu to this role')) . '</button></form>';
    if ($role_layouts) {
        echo '<ul>';
        foreach ($role_layouts as $role_slug => $role_layout) {
            $role_name = isset($roles[$role_slug]['name']) ? translate_user_role($roles[$role_slug]['name']) : $role_slug;
            echo '<li>' . esc_html($role_name) . ' — <form class="uaam-inline-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_delete_role_layout"><input type="hidden" name="role" value="' . esc_attr($role_slug) . '">';
            wp_nonce_field('uaam_pro_delete_role_layout');
            echo '<button class="button-link-delete">' . esc_html(uaam_text('Видалити структуру ролі', 'Remove role layout')) . '</button></form></li>';
        }
        echo '</ul>';
    }
    echo '</section>';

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

    $target_user_id = isset($_GET['uaam_user_id']) ? absint($_GET['uaam_user_id']) : get_current_user_id();
    $hidden_map = get_option('uaam_pro_user_hidden', array());
    $user_hidden = isset($hidden_map[$target_user_id]) ? (array) $hidden_map[$target_user_id] : array();
    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('Видимість меню для окремих користувачів', 'Menu visibility for individual users')) . '</h3>';
    echo '<form method="get" action="' . esc_url(admin_url('options-general.php')) . '"><input type="hidden" name="page" value="' . esc_attr(UAAM_SLUG) . '"><select name="uaam_user_id" onchange="this.form.submit()">';
    foreach (get_users(array('fields' => array('ID','display_name','user_email'))) as $u) {
        echo '<option value="' . (int) $u->ID . '" ' . selected($target_user_id, $u->ID, false) . '>' . esc_html($u->display_name . ' (' . $u->user_email . ')') . '</option>';
    }
    echo '</select></form><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_save_user_hidden"><input type="hidden" name="user_id" value="' . (int) $target_user_id . '">';
    wp_nonce_field('uaam_pro_save_user_hidden');
    $walk_hidden = function($nodes, $depth = 0) use (&$walk_hidden, $user_hidden) {
        foreach ($nodes as $node) {
            $id = (string) ($node['id'] ?? '');
            if (($node['type'] ?? '') === 'group') { $walk_hidden($node['children'] ?? array(), $depth + 1); continue; }
            if ($id === '') continue;
            echo '<label class="uaam-pro-user-item"><input type="checkbox" name="hidden_ids[]" value="' . esc_attr($id) . '" ' . checked(in_array($id, $user_hidden, true), true, false) . '> ' . esc_html(str_repeat('— ', min(3, $depth)) . ($node['label'] ?? $id)) . '</label>';
            $walk_hidden($node['children'] ?? array(), $depth + 1);
        }
    };
    $walk_hidden($tree);
    echo '<p><button class="button button-primary">' . esc_html(uaam_text('Зберегти видимість для користувача', 'Save user visibility')) . '</button></p></form></section>';

    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('Власні пункти меню', 'Custom menu links')) . '</h3>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_add_link">';
    wp_nonce_field('uaam_pro_add_link');
    echo '<p><input required name="label" type="text" class="regular-text" placeholder="' . esc_attr(uaam_text('Назва пункту', 'Menu label')) . '"> <input required name="url" type="url" class="regular-text" placeholder="https://example.com"></p>';
    echo '<p><input name="icon" type="text" class="regular-text" value="dashicons-admin-links" placeholder="dashicons-admin-links"> <label><input type="checkbox" name="new_tab" value="1"> ' . esc_html(uaam_text('Відкривати в новій вкладці', 'Open in new tab')) . '</label> <select name="capability">';
    foreach (array('read','edit_posts','upload_files','manage_options') as $cap) echo '<option value="' . esc_attr($cap) . '">' . esc_html($cap) . '</option>';
    echo '</select> <button class="button button-primary">' . esc_html(uaam_text('Додати пункт', 'Add menu item')) . '</button></p></form>';
    if ($links) {
        echo '<ul class="uaam-pro-links">';
        foreach ($links as $key => $link) {
            echo '<li><span class="dashicons ' . esc_attr($link['icon'] ?? 'dashicons-admin-links') . '"></span> <strong>' . esc_html($link['label'] ?? '') . '</strong><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_update_link"><input type="hidden" name="key" value="' . esc_attr($key) . '">';
            wp_nonce_field('uaam_pro_update_link');
            echo '<p><input name="label" required class="regular-text" value="' . esc_attr($link['label'] ?? '') . '"> <input name="url" type="url" required class="regular-text" value="' . esc_attr($link['url'] ?? '') . '"></p>';
            echo '<p><input name="icon" class="regular-text" value="' . esc_attr($link['icon'] ?? 'dashicons-admin-links') . '"> <select name="capability">';
            foreach (array('read','edit_posts','upload_files','manage_options') as $cap) echo '<option value="' . esc_attr($cap) . '" ' . selected(($link['capability'] ?? 'manage_options'), $cap, false) . '>' . esc_html($cap) . '</option>';
            echo '</select> <label><input type="checkbox" name="new_tab" value="1" ' . checked(!empty($link['new_tab']), true, false) . '> ' . esc_html(uaam_text('Нова вкладка', 'New tab')) . '</label> <button class="button">' . esc_html(uaam_text('Зберегти', 'Save')) . '</button></p></form>';
            echo '<form class="uaam-inline-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_delete_link"><input type="hidden" name="key" value="' . esc_attr($key) . '">';
            wp_nonce_field('uaam_pro_delete_link');
            echo '<button class="button-link-delete">' . esc_html(uaam_text('Видалити', 'Delete')) . '</button></form></li>';
        }
        echo '</ul>';
    }
    echo '</section>';

    echo '<section class="uaam-pro-section"><h3>' . esc_html(uaam_text('Шаблони меню', 'Menu templates')) . '</h3>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_save_template"><input type="hidden" name="role" value="' . esc_attr(isset($_GET['uaam_edit_role']) ? sanitize_key(wp_unslash($_GET['uaam_edit_role'])) : '') . '">';
    wp_nonce_field('uaam_pro_save_template');
    echo '<input required name="template_name" type="text" class="regular-text" placeholder="' . esc_attr(uaam_text('Назва шаблону', 'Template name')) . '"> <button class="button">' . esc_html(uaam_text('Зберегти поточне меню як шаблон', 'Save current layout as template')) . '</button></form>';
    if ($templates) {
        foreach ($templates as $key => $template) {
            echo '<div class="uaam-pro-template"><strong>' . esc_html($template['name'] ?? '') . '</strong><form class="uaam-inline-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_apply_template"><input type="hidden" name="key" value="' . esc_attr($key) . '">';
            wp_nonce_field('uaam_pro_apply_template');
            echo '<input type="hidden" name="role" value="' . esc_attr(isset($_GET['uaam_edit_role']) ? sanitize_key(wp_unslash($_GET['uaam_edit_role'])) : '') . '"><button class="button">' . esc_html(uaam_text('Застосувати', 'Apply')) . '</button></form><form class="uaam-inline-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_delete_template"><input type="hidden" name="key" value="' . esc_attr($key) . '">';
            wp_nonce_field('uaam_pro_delete_template');
            echo '<button class="button-link-delete">' . esc_html(uaam_text('Видалити', 'Delete')) . '</button></form></div>';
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
    $lock_owner_id = (int) ($lock['owner'] ?? 0);
    $lock_owner = $lock_owner_id ? get_userdata($lock_owner_id) : false;
    if (!empty($lock['locked']) && $lock_owner && $lock_owner_id !== get_current_user_id()) {
        echo '<p class="notice notice-warning inline">' . esc_html(sprintf(uaam_text('Меню заблоковано адміністратором: %s.', 'Menu locked by administrator: %s.'), $lock_owner->display_name)) . '</p>';
    } else {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="uaam_pro_toggle_lock">';
        wp_nonce_field('uaam_pro_toggle_lock');
        echo '<button class="button ' . (!empty($lock['locked']) ? 'button-secondary' : 'button-primary') . '">' . esc_html(!empty($lock['locked']) ? uaam_text('Розблокувати меню', 'Unlock menu') : uaam_text('Заблокувати меню для інших адміністраторів', 'Lock menu for other administrators')) . '</button></form>';
    }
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
        add_menu_page($label, $label, $cap, 'uaam-custom-' . sanitize_key($key), function() use ($url, $cap) {
            // Re-check the exact capability when the page callback is invoked;
            // do not treat the generic "read" capability as sufficient.
            if (!current_user_can($cap)) {
                wp_die(esc_html__('Access denied.', 'ua-admin-menu'), '', array('response' => 403));
            }
            wp_redirect($url);
            exit;
        }, sanitize_html_class($link['icon'] ?? 'dashicons-admin-links'), 80);
    }
}
add_action('admin_menu', 'uaam_pro_register_custom_links', 9998);

function uaam_pro_menu_id_for_slug($slug) {
    $id = 'toplevel_page_' . sanitize_html_class($slug);
    $map = array('index.php'=>'menu-dashboard','edit.php'=>'menu-posts','upload.php'=>'menu-media','edit.php?post_type=page'=>'menu-pages','edit-comments.php'=>'menu-comments','themes.php'=>'menu-appearance','plugins.php'=>'menu-plugins','users.php'=>'menu-users','tools.php'=>'menu-tools','options-general.php'=>'menu-settings');
    return isset($map[$slug]) ? $map[$slug] : $id;
}

function uaam_pro_remove_menu_ids($ids) {
    global $menu, $submenu;
    $ids = array_fill_keys(array_map('strval', (array) $ids), true);
    foreach ((array) $menu as $entry) {
        if (empty($entry[2])) continue;
        $slug = (string) $entry[2];
        if (isset($ids[uaam_pro_menu_id_for_slug($slug)])) remove_menu_page($slug);
    }
    foreach ((array) $submenu as $parent => $items) {
        foreach ((array) $items as $item) {
            if (!isset($item[2])) continue;
            $slug = (string) $item[2];
            if (isset($ids[$slug])) remove_submenu_page($parent, $slug);
        }
    }
}

function uaam_pro_apply_role_rules() {
    if (!uaam_pro_is_active()) return;
    $rules = get_option('uaam_pro_role_rules', array());
    $hidden_map = get_option('uaam_pro_user_hidden', array());
    $user = wp_get_current_user();
    $roles = (array) $user->roles;
    $hide = isset($hidden_map[$user->ID]) ? (array) $hidden_map[$user->ID] : array();
    foreach ((array) $rules as $id => $rule) {
        $allowed = isset($rule['roles']) && is_array($rule['roles']) ? $rule['roles'] : array();
        if ($allowed && !array_intersect($roles, $allowed)) $hide[] = $id;
    }
    if ($hide) uaam_pro_remove_menu_ids(array_unique($hide));
}
add_action('admin_menu', 'uaam_pro_apply_role_rules', 99999);

function uaam_pro_post_guard($action) {
    if (!current_user_can('manage_options')) wp_die('Forbidden', '', array('response' => 403));
    check_admin_referer($action);
    if (!uaam_pro_is_active()) wp_die(esc_html(uaam_text('Потрібна активна ліцензія PRO.', 'An active PRO license is required.')), '', array('response' => 403));
}
function uaam_pro_redirect() {
    $url = admin_url('options-general.php?page=' . UAAM_SLUG);
    $role = isset($_POST['role']) ? sanitize_key(wp_unslash($_POST['role'])) : '';
    if ($role !== '' && isset(uaam_pro_roles()[$role])) {
        $url = add_query_arg('uaam_edit_role', $role, $url);
    }
    wp_safe_redirect($url . '#uaam-pro-tools');
    exit;
}
function uaam_pro_save_role_layout() {
    uaam_pro_post_guard('uaam_pro_save_role_layout');
    uaam_pro_require_unlocked_layout();
    $role = sanitize_key(wp_unslash($_POST['role'] ?? ''));
    $roles = uaam_pro_roles();
    if (!$role || !isset($roles[$role])) wp_die(esc_html(uaam_text('Невідома роль WordPress.', 'Unknown WordPress role.')), '', array('response' => 400));
    $layout = uaam_user_layout();
    if (!$layout) wp_die(esc_html(uaam_text('Спочатку збережіть структуру в основному редакторі.', 'Save a layout in the main editor first.')), '', array('response' => 400));
    $layouts = get_option('uaam_pro_role_layouts', array());
    $layouts[$role] = uaam_sanitize_layout($layout, 0);
    update_option('uaam_pro_role_layouts', $layouts, false);
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_save_role_layout', 'uaam_pro_save_role_layout');

function uaam_pro_delete_role_layout() {
    uaam_pro_post_guard('uaam_pro_delete_role_layout');
    uaam_pro_require_unlocked_layout();
    $role = sanitize_key(wp_unslash($_POST['role'] ?? ''));
    $layouts = get_option('uaam_pro_role_layouts', array());
    unset($layouts[$role]);
    update_option('uaam_pro_role_layouts', $layouts, false);
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_delete_role_layout', 'uaam_pro_delete_role_layout');

function uaam_pro_save_roles() {
    uaam_pro_post_guard('uaam_pro_save_roles');
    uaam_pro_require_unlocked_layout();
    $in = isset($_POST['rules']) ? wp_unslash($_POST['rules']) : array();
    $out = array();
    foreach ((array) $in as $id => $rule) {
        $id = uaam_sanitize_menu_id($id);
        $roles = array_values(array_intersect(array_map('sanitize_key', (array) ($rule['roles'] ?? array())), array_keys(uaam_pro_roles())));
        if ($id !== '') $out[$id] = array('roles' => $roles);
    }
    update_option('uaam_pro_role_rules', $out, false);
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_save_roles', 'uaam_pro_save_roles');

function uaam_pro_add_link() {
    uaam_pro_post_guard('uaam_pro_add_link');
    uaam_pro_require_unlocked_layout();
    $label = sanitize_text_field(wp_unslash($_POST['label'] ?? ''));
    $url = esc_url_raw(wp_unslash($_POST['url'] ?? ''));
    $icon = sanitize_html_class(wp_unslash($_POST['icon'] ?? 'dashicons-admin-links'));
    $cap = sanitize_key(wp_unslash($_POST['capability'] ?? 'manage_options'));
    if ($label && wp_http_validate_url($url) && in_array($cap, array('read','edit_posts','upload_files','manage_options'), true)) {
        $links = get_option('uaam_pro_custom_links', array());
        $key = 'link_' . wp_generate_password(8, false, false);
        $links[$key] = array('label' => $label, 'url' => $url, 'icon' => $icon, 'capability' => $cap, 'new_tab' => !empty($_POST['new_tab']) ? 1 : 0);
        update_option('uaam_pro_custom_links', $links, false);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_add_link', 'uaam_pro_add_link');

function uaam_pro_update_link() {
    uaam_pro_post_guard('uaam_pro_update_link');
    uaam_pro_require_unlocked_layout();
    $key = sanitize_key(wp_unslash($_POST['key'] ?? ''));
    $links = get_option('uaam_pro_custom_links', array());
    $label = sanitize_text_field(wp_unslash($_POST['label'] ?? ''));
    $url = esc_url_raw(wp_unslash($_POST['url'] ?? ''));
    $icon = sanitize_html_class(wp_unslash($_POST['icon'] ?? 'dashicons-admin-links'));
    $cap = sanitize_key(wp_unslash($_POST['capability'] ?? 'manage_options'));
    if (isset($links[$key]) && $label && wp_http_validate_url($url) && in_array($cap, array('read','edit_posts','upload_files','manage_options'), true)) {
        $links[$key] = array('label' => $label, 'url' => $url, 'icon' => $icon, 'capability' => $cap, 'new_tab' => !empty($_POST['new_tab']) ? 1 : 0);
        update_option('uaam_pro_custom_links', $links, false);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_update_link', 'uaam_pro_update_link');

function uaam_pro_delete_link() {
    uaam_pro_post_guard('uaam_pro_delete_link');
    uaam_pro_require_unlocked_layout();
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
        $layout = uaam_user_layout();
        $role = sanitize_key(wp_unslash($_POST['role'] ?? ''));
        $role_layouts = get_option('uaam_pro_role_layouts', array());
        $roles = uaam_pro_roles();
        if ($role !== '' && isset($roles[$role], $role_layouts[$role]) && is_array($role_layouts[$role])) $layout = $role_layouts[$role];
        $templates = get_option('uaam_pro_templates', array());
        $templates['tpl_' . wp_generate_password(8, false, false)] = array('name' => $name, 'layout' => uaam_sanitize_layout($layout, 0));
        update_option('uaam_pro_templates', $templates, false);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_save_template', 'uaam_pro_save_template');

function uaam_pro_apply_template() {
    uaam_pro_post_guard('uaam_pro_apply_template');
    $key = sanitize_key(wp_unslash($_POST['key'] ?? ''));
    $templates = get_option('uaam_pro_templates', array());
    uaam_pro_require_unlocked_layout();
    if (isset($templates[$key]['layout']) && is_array($templates[$key]['layout'])) {
        $layout = uaam_sanitize_layout($templates[$key]['layout'], 0);
        $role = sanitize_key(wp_unslash($_POST['role'] ?? ''));
        $roles = uaam_pro_roles();
        if ($role !== '' && isset($roles[$role])) {
            $role_layouts = get_option('uaam_pro_role_layouts', array());
            $role_layouts[$role] = $layout;
            update_option('uaam_pro_role_layouts', $role_layouts, false);
        } else {
            update_user_meta(get_current_user_id(), 'uaam_menu_layout', $layout);
        }
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_apply_template', 'uaam_pro_apply_template');

function uaam_pro_delete_template() {
    uaam_pro_post_guard('uaam_pro_delete_template');
    $key = sanitize_key(wp_unslash($_POST['key'] ?? ''));
    $templates = get_option('uaam_pro_templates', array());
    unset($templates[$key]);
    update_option('uaam_pro_templates', $templates, false);
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_delete_template', 'uaam_pro_delete_template');

function uaam_pro_export() {
    uaam_pro_post_guard('uaam_pro_export');
    $user_layouts_export = array();
    foreach (get_users(array('fields' => array('ID', 'user_login', 'user_email'), 'meta_key' => 'uaam_menu_layout', 'meta_compare' => 'EXISTS')) as $user) {
        $user_layout = get_user_meta((int) $user->ID, 'uaam_menu_layout', true);
        if (!is_array($user_layout) || !$user_layout) continue;
        $user_layouts_export['user-' . (int) $user->ID] = array(
            'user_login' => $user->user_login,
            'user_email' => $user->user_email,
            'layout' => uaam_sanitize_layout($user_layout, 0)
        );
    }

    $user_hidden_export = array();
    foreach ((array) get_option('uaam_pro_user_hidden', array()) as $user_id => $ids) {
        $user = get_userdata(absint($user_id));
        if (!$user) continue;
        $key = 'user-' . absint($user->ID);
        $user_hidden_export[$key] = array(
            'user_login' => $user->user_login,
            'user_email' => $user->user_email,
            'hidden_ids' => array_values(array_unique(array_map('uaam_sanitize_menu_id', (array) $ids)))
        );
    }
    $data = array('version' => UAAM_VERSION, 'layout' => uaam_user_layout(), 'user_layouts' => $user_layouts_export, 'role_layouts' => get_option('uaam_pro_role_layouts', array()), 'role_rules' => get_option('uaam_pro_role_rules', array()), 'custom_links' => get_option('uaam_pro_custom_links', array()), 'templates' => get_option('uaam_pro_templates', array()), 'user_hidden' => $user_hidden_export);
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
    if (!isset($_POST['settings_json'])) {
        wp_die(esc_html(uaam_text('Некоректний JSON.', 'Invalid JSON.')), '', array('response' => 400));
    }
    $raw_input = wp_unslash($_POST['settings_json']);
    if (!is_string($raw_input)) {
        wp_die(esc_html(uaam_text('Некоректний JSON.', 'Invalid JSON.')), '', array('response' => 400));
    }
    if (strlen($raw_input) > 1048576) wp_die(esc_html(uaam_text('Файл налаштувань завеликий.', 'Settings file is too large.')), '', array('response' => 413));
    $data = json_decode($raw_input, true);
    if (!is_array($data) || !isset($data['layout']) || !is_array($data['layout'])) wp_die(esc_html(uaam_text('Некоректний JSON налаштувань.', 'Invalid settings JSON.')), '', array('response' => 400));
    update_user_meta(get_current_user_id(), 'uaam_menu_layout', uaam_sanitize_layout($data['layout'], 0));

    // Restore every exported user's personal layout by login/email so backups
    // can move between WordPress sites whose numeric user IDs differ.
    foreach ((array) ($data['user_layouts'] ?? array()) as $user_key => $entry) {
        if (!is_array($entry) || !isset($entry['layout']) || !is_array($entry['layout'])) continue;
        $login = sanitize_user($entry['user_login'] ?? (string) $user_key, true);
        $email = sanitize_email($entry['user_email'] ?? '');
        $target_user = $login !== '' ? get_user_by('login', $login) : false;
        if (!$target_user && $email !== '') $target_user = get_user_by('email', $email);
        if ($target_user) update_user_meta((int) $target_user->ID, 'uaam_menu_layout', uaam_sanitize_layout($entry['layout'], 0));
    }

    // Imported settings are untrusted input: validate each PRO data set
    // instead of writing arbitrary JSON directly into WordPress options.
    $valid_roles = array_keys(uaam_pro_roles());

    $role_layouts = array();
    foreach ((array) ($data['role_layouts'] ?? array()) as $role => $role_layout) {
        $role = sanitize_key($role);
        if (in_array($role, $valid_roles, true) && is_array($role_layout)) {
            $role_layouts[$role] = uaam_sanitize_layout($role_layout, 0);
        }
    }
    update_option('uaam_pro_role_layouts', $role_layouts, false);

    $role_rules = array();
    foreach ((array) ($data['role_rules'] ?? array()) as $id => $rule) {
        $id = uaam_sanitize_menu_id($id);
        if ($id === '' || !is_array($rule)) continue;
        $allowed = array_values(array_intersect(array_map('sanitize_key', (array) ($rule['roles'] ?? array())), $valid_roles));
        if ($allowed) $role_rules[$id] = array('roles' => $allowed);
    }
    update_option('uaam_pro_role_rules', $role_rules, false);

    $custom_links = array();
    foreach ((array) ($data['custom_links'] ?? array()) as $key => $link) {
        if (!is_array($link)) continue;
        $label = sanitize_text_field($link['label'] ?? '');
        $url = esc_url_raw($link['url'] ?? '');
        $cap = sanitize_key($link['capability'] ?? 'manage_options');
        if (!$label || !$url || !wp_http_validate_url($url) || !in_array($cap, array('read','edit_posts','upload_files','manage_options'), true)) continue;
        $custom_links[sanitize_key($key)] = array(
            'label' => $label,
            'url' => $url,
            'icon' => sanitize_html_class($link['icon'] ?? 'dashicons-admin-links'),
            'capability' => $cap,
            'new_tab' => !empty($link['new_tab']) ? 1 : 0
        );
    }
    update_option('uaam_pro_custom_links', $custom_links, false);

    $templates = array();
    foreach ((array) ($data['templates'] ?? array()) as $key => $template) {
        if (!is_array($template) || empty($template['name']) || !isset($template['layout']) || !is_array($template['layout'])) continue;
        $templates[sanitize_key($key)] = array(
            'name' => sanitize_text_field($template['name']),
            'layout' => uaam_sanitize_layout($template['layout'], 0)
        );
    }
    update_option('uaam_pro_templates', $templates, false);

    $user_hidden = array();
    foreach ((array) ($data['user_hidden'] ?? array()) as $user_key => $entry) {
        // New backups identify users by login/email so they can be restored
        // on another WordPress installation with different numeric user IDs.
        if (is_array($entry)) {
            $login = sanitize_user($entry['user_login'] ?? (string) $user_key, true);
            $email = sanitize_email($entry['user_email'] ?? '');
            $user = $login !== '' ? get_user_by('login', $login) : false;
            if (!$user && $email !== '') $user = get_user_by('email', $email);
            $ids = $entry['hidden_ids'] ?? array();
        } else {
            // Backward compatibility with backups created before 1.2.
            $user = get_user_by('id', absint($user_key));
            $ids = $entry;
        }
        if (!$user) continue;
        $user_hidden[(int) $user->ID] = array_values(array_unique(array_map('uaam_sanitize_menu_id', (array) $ids)));
    }
    update_option('uaam_pro_user_hidden', $user_hidden, false);

    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_import', 'uaam_pro_import');


function uaam_pro_save_user_hidden() {
    uaam_pro_post_guard('uaam_pro_save_user_hidden');
    uaam_pro_require_unlocked_layout();
    $user_id = absint($_POST['user_id'] ?? 0);
    if (!$user_id || !get_user_by('id', $user_id)) wp_die('Invalid user', '', array('response' => 400));
    $hidden = array_values(array_unique(array_map('uaam_sanitize_menu_id', (array) wp_unslash($_POST['hidden_ids'] ?? array()))));
    $map = get_option('uaam_pro_user_hidden', array());
    $map[$user_id] = $hidden;
    update_option('uaam_pro_user_hidden', $map, false);
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_save_user_hidden', 'uaam_pro_save_user_hidden');

add_action('admin_footer', function() {
    if (!uaam_pro_is_active()) return;
    $links = get_option('uaam_pro_custom_links', array());
    $targets = array();
    foreach ($links as $key => $link) if (!empty($link['new_tab'])) $targets[] = 'uaam-custom-' . sanitize_key($key);
    if (!$targets) return;
    echo '<script>(function(){var ids=' . wp_json_encode($targets) . ';ids.forEach(function(id){var a=document.querySelector("#adminmenu a[href*=\\"" + id + "\\"]");if(a){a.target="_blank";a.rel="noopener noreferrer";}});})();</script>';
}, 100);

function uaam_pro_toggle_lock() {
    if (!current_user_can('manage_options')) wp_die('Forbidden', '', array('response' => 403));
    check_admin_referer('uaam_pro_toggle_lock');
    $lock = get_option('uaam_pro_menu_lock', array());
    if (!empty($lock['locked'])) {
        $owner_id = absint($lock['owner'] ?? 0);
        if ($owner_id !== get_current_user_id() && get_user_by('id', $owner_id)) {
            wp_die(esc_html(uaam_text('Меню заблоковано іншим адміністратором. Лише власник блокування може його зняти.', 'The menu is locked by another administrator. Only the lock owner can release it.')), '', array('response' => 403));
        }
        // The owner can always release their lock, even if the license expired.
        // A lock owned by a deleted account is recoverable by another admin.
        update_option('uaam_pro_menu_lock', array('locked' => 0, 'owner' => 0), false);
    } else {
        if (!uaam_pro_is_active()) {
            wp_die(esc_html(uaam_text('Для блокування потрібна активна ліцензія PRO.', 'An active PRO license is required to lock the menu.')), '', array('response' => 403));
        }
        update_option('uaam_pro_menu_lock', array('locked' => 1, 'owner' => get_current_user_id(), 'time' => time()), false);
    }
    uaam_pro_redirect();
}
add_action('admin_post_uaam_pro_toggle_lock', 'uaam_pro_toggle_lock');

add_action('admin_enqueue_scripts', function($hook) {
    if ($hook !== 'settings_page_' . UAAM_SLUG || !uaam_pro_is_active()) return;
    $css = '.uaam-pro-tools{max-width:980px;margin:22px 0}.uaam-pro-section{background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin:14px 0}.uaam-pro-section h3{margin-top:0}.uaam-pro-role-row{display:grid;grid-template-columns:minmax(180px,260px) 1fr;gap:12px;padding:8px 0;border-bottom:1px solid #eee}.uaam-pro-role-row label{display:inline-block;margin:0 12px 6px 0}.uaam-pro-user-item{display:block;padding:4px 0}.uaam-pro-template{display:flex;gap:12px;align-items:center;margin:8px 0}.uaam-inline-form{display:inline-block;margin-left:8px}.uaam-pro-links li{padding:6px 0}.uaam-pro-upsell{max-width:760px;background:#fff;border:1px solid #c3c4c7;padding:16px;margin:16px 0}';
    wp_add_inline_style('uaam-admin-style', $css);
}, 20);
