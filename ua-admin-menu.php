<?php
/**
 * Plugin Name: UA Admin Menu
 * Description: Organize the WordPress admin menu with drag-and-drop groups and nested submenus.
 * Version: 1.2.5
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ua-admin-menu
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;

define('UAAM_VERSION', '1.2.5');
define('UAAM_FILE', __FILE__);
define('UAAM_DIR', plugin_dir_path(__FILE__));
define('UAAM_SLUG', 'ua-admin-menu');

// Paid features are isolated from the WordPress.org Free build.
if (is_readable(UAAM_DIR . 'includes/uaam-pro.php')) {
    require_once UAAM_DIR . 'includes/uaam-pro.php';
}

function uaam_text($uk, $en) {
    return (determine_locale() === 'uk' || strpos(determine_locale(), 'uk_') === 0) ? $uk : $en;
}

function uaam_user_layout() {
    $layout = get_user_meta(get_current_user_id(), 'uaam_menu_layout', true);
    return is_array($layout) ? $layout : array();
}

/**
 * Merge the saved arrangement with the current WordPress menu tree.
 *
 * This keeps newly installed plugins and newly registered submenu pages
 * available in the editor without discarding the administrator's custom
 * groups, order, hidden flags, or manually nested entries.
 */
function uaam_merge_layout_with_menu_tree($layout, $menu_tree) {
    $source = array();
    $index_source = function($nodes) use (&$index_source, &$source) {
        foreach ((array) $nodes as $node) {
            if (!is_array($node)) continue;
            if (($node['type'] ?? 'item') === 'item' && !empty($node['id'])) {
                $source[(string) $node['id']] = $node;
            }
            if (!empty($node['children'])) $index_source($node['children']);
        }
    };
    $index_source($menu_tree);

    // Drop saved entries whose plugins or capabilities no longer exist.
    $valid_ids = array_fill_keys(array_keys($source), true);
    if (function_exists('uaam_filter_layout')) {
        $layout = uaam_filter_layout($layout, $valid_ids);
    }

    $represented = array();
    $mark = function($nodes) use (&$mark, &$represented) {
        foreach ((array) $nodes as $node) {
            if (!is_array($node)) continue;
            if (($node['type'] ?? 'item') === 'item' && !empty($node['id'])) {
                $represented[(string) $node['id']] = true;
            }
            if (!empty($node['children'])) $mark($node['children']);
        }
    };
    $mark($layout);

    $merge = function($nodes) use (&$merge, &$source, &$represented) {
        $out = array();
        foreach ((array) $nodes as $node) {
            if (!is_array($node)) continue;
            $type = (($node['type'] ?? 'item') === 'group') ? 'group' : 'item';
            $id = (string) ($node['id'] ?? '');
            $children = $merge($node['children'] ?? array());
            if ($type === 'item' && isset($source[$id])) {
                $node['label'] = (string) ($source[$id]['label'] ?? ($node['label'] ?? ''));
                foreach ((array) ($source[$id]['children'] ?? array()) as $source_child) {
                    $child_id = (string) ($source_child['id'] ?? '');
                    if ($child_id === '' || isset($represented[$child_id])) continue;
                    $represented[$child_id] = true;
                    $children = array_merge($children, $merge(array($source_child)));
                }
            }
            $node['type'] = $type;
            $node['children'] = $children;
            $out[] = $node;
        }
        return $out;
    };

    $result = $merge($layout);
    foreach ((array) $menu_tree as $node) {
        $id = (string) ($node['id'] ?? '');
        if ($id === '' || isset($represented[$id])) continue;
        $represented[$id] = true;
        $result = array_merge($result, $merge(array($node)));
    }
    return uaam_sanitize_layout($result, 0);
}

function uaam_get_menu_tree() {
    global $menu, $submenu;
    $tree = array();
    if (!is_array($menu)) return $tree;
    foreach ($menu as $entry) {
        if (empty($entry[2]) || strpos((string)$entry[2], 'separator') === 0) continue;
        $slug = (string)$entry[2];
        $id = 'toplevel_page_' . sanitize_html_class($slug);
        if ($slug === 'index.php') $id = 'menu-dashboard';
        elseif ($slug === 'edit.php') $id = 'menu-posts';
        elseif ($slug === 'upload.php') $id = 'menu-media';
        elseif ($slug === 'edit.php?post_type=page') $id = 'menu-pages';
        elseif ($slug === 'edit-comments.php') $id = 'menu-comments';
        elseif ($slug === 'themes.php') $id = 'menu-appearance';
        elseif ($slug === 'plugins.php') $id = 'menu-plugins';
        elseif ($slug === 'users.php') $id = 'menu-users';
        elseif ($slug === 'tools.php') $id = 'menu-tools';
        elseif ($slug === 'options-general.php') $id = 'menu-settings';
        $children = array();
        if (!empty($submenu[$slug]) && is_array($submenu[$slug])) {
            foreach ($submenu[$slug] as $sub) {
                if (empty($sub[2])) continue;
                $subslug = (string)$sub[2];
                $children[] = array(
                    'id' => $subslug,
                    'label' => wp_strip_all_tags($sub[0]),
                    'type' => 'item',
                    'children' => array()
                );
            }
        }
        $tree[] = array(
            'id' => $id,
            'label' => wp_strip_all_tags($entry[0]),
            'type' => 'item',
            'children' => $children
        );
    }
    return $tree;
}

function uaam_render_nodes($nodes) {
    if (!is_array($nodes)) return;
    foreach ($nodes as $node) {
        if (!is_array($node)) continue;
        $type = isset($node['type']) ? $node['type'] : 'item';
        $label = isset($node['label']) ? $node['label'] : '';
        $id = isset($node['id']) ? $node['id'] : '';
        $hidden = !empty($node['hidden']);
        $has_children = !empty($node['children']) && is_array($node['children']);
        $classes = 'uaam-sort-item' . (($has_children || $type === 'group') ? ' uaam-collapsed' : '') . ($hidden ? ' uaam-hidden-item' : '');
        echo '<li class="' . esc_attr($classes) . '" data-type="' . esc_attr($type) . '" data-id="' . esc_attr($id) . '" data-hidden="' . ($hidden ? '1' : '0') . '">';
        echo '<div class="uaam-row">';
        if ($has_children || $type === 'group') {
            echo '<button type="button" class="uaam-toggle" aria-expanded="false" aria-label="' . esc_attr(uaam_text('Розгорнути підпункти', 'Expand submenu')) . '"><span class="dashicons dashicons-arrow-right-alt2"></span></button>';
        }
        if ($type === 'group') {
            echo '<span class="dashicons dashicons-category"></span><strong class="uaam-item-label">' . esc_html($label) . '</strong>';
            echo '<button type="button" class="button-link uaam-rename">' . esc_html(uaam_text('Перейменувати', 'Rename')) . '</button>';
        } else {
            echo '<span class="dashicons dashicons-menu"></span><span class="uaam-item-label">' . esc_html($label) . '</span>';
            echo '<label class="uaam-hide-toggle"><input type="checkbox" class="uaam-hide-checkbox" ' . checked($hidden, true, false) . '> <span>' . esc_html(uaam_text('Не відображати', 'Do not display')) . '</span></label>';
        }
        echo '<button type="button" class="button-link uaam-delete" title="' . esc_attr(uaam_text('Приховати пункт меню', 'Hide menu item')) . '">' . esc_html(uaam_text('Видалити', 'Delete')) . '</button>';
        echo '<button type="button" class="button-link uaam-restore">' . esc_html(uaam_text('Відновити', 'Restore')) . '</button>';
        echo '<span class="uaam-drag dashicons dashicons-move" aria-hidden="true"></span></div>';
        echo '<ul class="uaam-sort-list">';
        if (!empty($node['children']) && is_array($node['children'])) uaam_render_nodes($node['children']);
        echo '</ul></li>';
    }
}

function uaam_admin_menu() {
    add_menu_page(
        uaam_text('UA Admin Menu', 'UA Admin Menu'),
        uaam_text('UA Admin Menu', 'UA Admin Menu'),
        'manage_options',
        UAAM_SLUG,
        'uaam_settings_page',
        'dashicons-menu',
        58
    );
}
add_action('admin_menu', 'uaam_admin_menu', 9999);


function uaam_settings_page() {
    if (!current_user_can('manage_options')) return;
    $selected_role = '';
    $editor_layout = uaam_user_layout();
    if (function_exists('uaam_pro_is_active') && uaam_pro_is_active()) {
        $requested_role = isset($_GET['uaam_edit_role']) ? sanitize_key(wp_unslash($_GET['uaam_edit_role'])) : '';
        $available_roles = function_exists('uaam_pro_roles') ? uaam_pro_roles() : array();
        $role_layouts = get_option('uaam_pro_role_layouts', array());
        if ($requested_role !== '' && isset($available_roles[$requested_role])) {
            $selected_role = $requested_role;
            $editor_layout = (isset($role_layouts[$requested_role]) && is_array($role_layouts[$requested_role]))
                ? $role_layouts[$requested_role]
                : array();
        }
    }
    $tree = uaam_merge_layout_with_menu_tree($editor_layout, uaam_get_menu_tree());
    ?>
    <div class="wrap uaam-wrap">
      <h1>UA Admin Menu</h1>
      <?php uaam_render_pro_box(); ?>
      <?php if (function_exists('uaam_pro_render_tools')) uaam_pro_render_tools(); ?>
      <?php if (function_exists('uaam_pro_is_active') && uaam_pro_is_active()) : ?>
        <form method="get" class="uaam-layout-scope">
          <input type="hidden" name="page" value="<?php echo esc_attr(UAAM_SLUG); ?>">
          <label for="uaam-edit-role"><strong><?php echo esc_html(uaam_text('Редагувати меню для:', 'Edit menu for:')); ?></strong></label>
          <select id="uaam-edit-role" name="uaam_edit_role" onchange="this.form.submit()">
            <option value=""><?php echo esc_html(uaam_text('Мій особистий макет', 'My personal layout')); ?></option>
            <?php foreach ($available_roles as $role_slug => $role_data) : ?>
              <option value="<?php echo esc_attr($role_slug); ?>" <?php selected($selected_role, $role_slug); ?>><?php echo esc_html(translate_user_role($role_data['name'])); ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($selected_role !== '') : ?>
            <p class="description"><?php echo esc_html(uaam_text('Зміни застосовуватимуться до всіх користувачів із цією роллю.', 'Changes will apply to all users with this role.')); ?></p>
          <?php endif; ?>
        </form>
      <?php endif; ?>
      <p><?php echo esc_html($selected_role !== '' ? uaam_text('Перетягуйте пункти мишкою. Зміни стосуватимуться вибраної ролі.', 'Drag items to arrange the selected role menu.') : uaam_text('Перетягуйте пункти мишкою. Перетягніть пункт у заголовок, щоб зробити його підпунктом. Зміни застосовуються лише до вашого облікового запису.', 'Drag items to reorder them. Drop an item into a heading to make it a submenu item. Changes apply only to your user account.')); ?></p>
      <div class="uaam-toolbar">
        <button type="button" class="button" id="uaam-add-group"><?php echo esc_html(uaam_text('+ Створити заголовок', '+ Add heading')); ?></button>
        <button type="button" class="button" id="uaam-undo" disabled><?php echo esc_html(uaam_text('← Назад', '← Undo')); ?></button>
        <button type="button" class="button" id="uaam-redo" disabled><?php echo esc_html(uaam_text('Вперед →', 'Redo →')); ?></button>
        <button type="button" class="button button-primary" id="uaam-save"><?php echo esc_html(uaam_text('Зберегти', 'Save')); ?></button>
        <span id="uaam-status" role="status"></span>
      </div>
      <div class="uaam-live-setting">
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
          <input type="hidden" name="action" value="uaam_toggle_drag_mode">
          <?php wp_nonce_field('uaam_toggle_drag_mode'); ?>
          <?php $drag_mode = (bool) get_user_meta(get_current_user_id(), 'uaam_drag_mode', true); ?>
          <button type="submit" class="button <?php echo $drag_mode ? 'button-secondary' : 'button-primary'; ?>">
            <?php echo esc_html($drag_mode ? uaam_text('Вимкнути перетягування в адмінменю', 'Turn off drag mode in admin menu') : uaam_text('Увімкнути перетягування прямо в адмінменю', 'Enable drag mode directly in admin menu')); ?>
          </button>
          <p class="description"><?php echo esc_html(uaam_text('Після увімкнення перетягуйте пункти безпосередньо в лівій панелі WordPress. На сторінках адмінки з’явиться панель з кнопками збереження та вимкнення режиму.', 'When enabled, drag items directly in the WordPress sidebar. A small bar with Save and Turn off controls will appear in the admin area.')); ?></p>
        </form>
      </div>
      <div class="uaam-editor">
        <ul id="uaam-root" class="uaam-sort-list"><?php uaam_render_nodes($tree); ?></ul>
      </div>
    </div>
    <?php
}


function uaam_render_pro_box() {
    $service_id = 0;
    $service_getter = '\\UAPM\\PayBox\\upb_service_id';
    $premium_check = '\\UAPM\\PayBox\\wcc_check_user_premium';
    $buy_button = '\\UAPM\\PayBox\\upb_buy_button';
    if (function_exists($service_getter)) {
        $service_id = (int) call_user_func($service_getter, 'ua-admin-menu');
    }
    if (!$service_id || !function_exists($buy_button)) {
        echo '<div class="notice notice-info inline"><p>' . esc_html(uaam_text('UA Project Manager / Pay Box не підключено. Підключіть менеджер для налаштування оплати та ліцензії.', 'UA Project Manager / Pay Box is not connected. Connect it to configure payments and licensing.')) . '</p></div>';
        return;
    }
    $is_active = function_exists('uaam_pro_is_active')
        ? uaam_pro_is_active()
        : (function_exists($premium_check) && call_user_func($premium_check, get_current_user_id(), $service_id));
    echo '<div class="uaam-pro-card">';
    echo '<strong>' . esc_html(uaam_text('UA Admin Menu PRO — довічна ліцензія $9.99', 'UA Admin Menu PRO — $9.99 lifetime license')) . '</strong>';
    echo '<span>' . esc_html(uaam_text('1 сайт + localhost. Без щорічних платежів.', '1 website + localhost. No annual payments.')) . '</span>';
    if ($is_active) {
        echo '<span class="uaam-pro-active">' . esc_html(uaam_text('Ліцензія активна', 'License active')) . '</span>';
    } else {
        echo call_user_func($buy_button, $service_id, uaam_text('Купити PRO — $9.99', 'Buy PRO — $9.99'), 'uaam-pro-buy');
    }
    echo '</div>';
    echo '<p class="description">' . esc_html(uaam_text('Під час першої активації увійдіть під обліковим записом покупця. Ліцензія прив’язується до цього домену; інші адміністратори цього сайту також отримають PRO. Локальна копія працює з тим самим email покупця.', 'For the first activation, sign in with the purchaser account. The license is bound to this domain; other administrators on this site also receive PRO. The local copy works with the same purchaser email.')) . '</p>';
}

function uaam_register_paybox_service() {
    $register = '\\UAPM\\PayBox\\upb_register_service';
    if (function_exists($register)) {
        $service_id = (int) call_user_func($register, 'ua-admin-menu', 'UA Admin Menu PRO', array(
            'service_type' => 'license',
            'description' => 'UA Admin Menu PRO — lifetime license for one website plus localhost.',
            'price' => '$9.99',
            'payment_mode' => 'both',
            'privat_konvert_term' => 9999,
            'privat_konvert_identity' => 'domain',
            'privat_konvert_enabled' => 1,
            'enabled' => 1
        ));
        if ($service_id && class_exists('\\UAPM\\PayBox\\UPB_Services')) {
            $service = \UAPM\PayBox\UPB_Services::get($service_id);
            if (is_array($service)) {
                $changed = false;
                if (($service['name'] ?? '') !== 'UA Admin Menu PRO') {
                    $service['name'] = 'UA Admin Menu PRO';
                    $changed = true;
                }
                if (empty($service['freemius_price_cache']) && ($service['price'] ?? '') !== '$9.99') {
                    $service['price'] = '$9.99';
                    $changed = true;
                }
                // Remove the legacy developer-domain whitelist inserted by earlier
                // plugin builds. It must not grant PRO to arbitrary localhost copies.
                $legacy_whitelist = preg_split('/[\\r\\n,;\\s]+/', (string) ($service['whitelist_domains'] ?? ''));
                $safe_whitelist = array_values(array_filter(array_map('trim', (array) $legacy_whitelist), function($domain) {
                    return strtolower($domain) !== 'uaserver.pp.ua' && $domain !== '';
                }));
                if (count($safe_whitelist) !== count(array_filter(array_map('trim', (array) $legacy_whitelist)))) {
                    $service['whitelist_domains'] = implode("\\n", $safe_whitelist);
                    $changed = true;
                }
                $description = 'UA Admin Menu PRO — lifetime license for one website plus localhost.';
                if (($service['description'] ?? '') !== $description) { $service['description'] = $description; $changed = true; }
                if (($service['payment_mode'] ?? '') !== 'both') { $service['payment_mode'] = 'both'; $changed = true; }
                if ((int) ($service['privat_konvert_term'] ?? 0) !== 9999) { $service['privat_konvert_term'] = 9999; $changed = true; }
                // License binding is always domain-based; the separate
                // privat_konvert_comment option controls email vs domain text.
                if (($service['privat_konvert_identity'] ?? 'email') !== 'domain') {
                    $service['privat_konvert_identity'] = 'domain';
                    $changed = true;
                }
                if ((int) ($service['days'] ?? 0) !== 9999) { $service['days'] = 9999; $changed = true; }
                if (class_exists('\\UAPM\\PayBox\\UPB_Settings') && \UAPM\PayBox\UPB_Settings::get('privat_default_url') && empty($service['privat_konvert_enabled'])) {
                    $service['privat_konvert_enabled'] = 1;
                    $changed = true;
                }
                if ($changed) \UAPM\PayBox\UPB_Services::save($service_id, $service);
            }
        }
        return;
    }
    if (function_exists('upb_register_service')) {
        upb_register_service('ua-admin-menu', 'UA Admin Menu PRO', array(
            'service_type' => 'license',
            'description' => 'PRO license for UA Admin Menu WordPress plugin.',
            'enabled' => 0
        ));
    }
}
add_action('plugins_loaded', 'uaam_register_paybox_service', 30);

/**
 * Create the matching UA Project Manager project so Privat payment requests
 * can be recorded and manually approved in the central manager.
 */
function uaam_register_paybox_project() {
    if (!current_user_can('manage_options') || !class_exists('UAPM_Projects')) return;
    $project = UAPM_Projects::get_by_slug('ua-admin-menu');
    if (!$project) {
        $project_id = UAPM_Projects::create(array(
            'name' => 'UA Admin Menu PRO',
            'slug' => 'ua-admin-menu',
            'project_key' => 'ua-admin-menu',
            'description' => 'WordPress admin menu organizer.',
            'version' => UAAM_VERSION,
            'author' => 'UAServer',
            'website_url' => 'https://uaserver.pp.ua/ua-admin-menu/',
            'documentation_url' => 'https://uaserver.pp.ua/ua-admin-menu/',
            'github_repository' => 'portallcomua/UA-Admin-menu',
            'github_branch' => 'main',
            'status' => 'active'
        ));
        if (is_wp_error($project_id)) return;
    } else {
        $project_id = (int) $project->id;
    }
    $map = get_option('uapm_paybox_project_map', array());
    if (empty($map[$project_id])) {
        $sync = '\\UAPM\\PayBox\\sync_project_to_paybox';
        if (function_exists($sync)) call_user_func($sync, (int) $project_id);
    }
}
add_action('admin_init', 'uaam_register_paybox_project', 30);

function uaam_toggle_drag_mode() {
    if (!current_user_can('manage_options')) wp_die('Forbidden', '', array('response' => 403));
    check_admin_referer('uaam_toggle_drag_mode');
    $enabled = (bool) get_user_meta(get_current_user_id(), 'uaam_drag_mode', true);
    update_user_meta(get_current_user_id(), 'uaam_drag_mode', $enabled ? 0 : 1);
    wp_safe_redirect(admin_url('options-general.php?page=' . UAAM_SLUG));
    exit;
}
add_action('admin_post_uaam_toggle_drag_mode', 'uaam_toggle_drag_mode');

function uaam_save_layout() {
    check_ajax_referer('uaam_save_layout', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'forbidden'), 403);
    if (!isset($_POST['layout'])) {
        wp_send_json_error(array('message' => 'invalid_layout'), 400);
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and recursively sanitized by uaam_sanitize_layout() before it is stored.
    $raw_input = wp_unslash($_POST['layout']);
    if (!is_string($raw_input)) {
        wp_send_json_error(array('message' => 'invalid_layout'), 400);
    }
    if (strlen($raw_input) > 131072) wp_send_json_error(array('message' => 'layout_too_large'), 413);
    $layout = json_decode($raw_input, true);
    if (!is_array($layout)) wp_send_json_error(array('message' => 'invalid_layout'), 400);
    if (function_exists('uaam_pro_can_edit_layout') && !uaam_pro_can_edit_layout()) {
        wp_send_json_error(array('message' => uaam_text('Структуру меню заблоковано іншим адміністратором.', 'The menu structure is locked by another administrator.')), 403);
    }
    $clean = uaam_sanitize_layout($layout, 0);
    $role = isset($_POST['role']) ? sanitize_key(wp_unslash($_POST['role'])) : '';
    if ($role !== '') {
        if (!function_exists('uaam_pro_is_active') || !uaam_pro_is_active() || !function_exists('uaam_pro_roles')) {
            wp_send_json_error(array('message' => 'pro_required'), 403);
        }
        $roles = uaam_pro_roles();
        if (!isset($roles[$role])) wp_send_json_error(array('message' => 'invalid_role'), 400);
        $role_layouts = get_option('uaam_pro_role_layouts', array());
        $role_layouts[$role] = $clean;
        update_option('uaam_pro_role_layouts', $role_layouts, false);
    } else {
        update_user_meta(get_current_user_id(), 'uaam_menu_layout', $clean);
    }
    wp_send_json_success(array('message' => uaam_text('Збережено', 'Saved')));
}
add_action('wp_ajax_uaam_save_layout', 'uaam_save_layout');
function uaam_set_drag_mode() {
    check_ajax_referer('uaam_save_layout', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'forbidden'), 403);
    update_user_meta(get_current_user_id(), 'uaam_drag_mode', !empty($_POST['enabled']) ? 1 : 0);
    wp_send_json_success();
}
add_action('wp_ajax_uaam_set_drag_mode', 'uaam_set_drag_mode');

function uaam_sanitize_menu_id($value) {
    if (!is_scalar($value)) return '';
    $value = wp_check_invalid_utf8((string) $value, true);
    $value = wp_strip_all_tags($value);
    $value = preg_replace('/[\\x00-\\x1F\\x7F]/u', '', $value);
    return substr(trim($value), 0, 191);
}

function uaam_sanitize_layout($nodes, $depth) {
    if ($depth > 3 || !is_array($nodes)) return array();
    $out = array();
    foreach (array_slice($nodes, 0, 150) as $node) {
        if (!is_array($node)) continue;
        $type = (($node['type'] ?? '') === 'group') ? 'group' : 'item';
        $id = uaam_sanitize_menu_id($node['id'] ?? '');
        $label_raw = isset($node['label']) && is_scalar($node['label']) ? (string) $node['label'] : '';
        $label = sanitize_text_field($label_raw);
        if ($type === 'item' && $id === '') continue;
        if ($type === 'group' && $label === '') $label = uaam_text('Група', 'Group');
        if ($type === 'group' && ($id === '' || $id === 'group-new' || strpos($id, 'group-') !== 0)) $id = 'group-' . wp_generate_uuid4();
        $out[] = array(
            'id' => $id,
            'label' => $label,
            'type' => $type,
            'hidden' => ($type === 'item' && !empty($node['hidden'])) ? 1 : 0,
            'children' => uaam_sanitize_layout($node['children'] ?? array(), $depth + 1)
        );
    }
    return $out;
}

function uaam_enqueue_admin($hook) {
    if ($hook !== 'settings_page_' . UAAM_SLUG) return;
    wp_enqueue_script('jquery-ui-sortable');
    wp_enqueue_style('dashicons');
    wp_register_script('uaam-admin', false, array('jquery', 'jquery-ui-sortable'), UAAM_VERSION, true);
    wp_enqueue_script('uaam-admin');
    $data = array(
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('uaam_save_layout'),
        'role' => (isset($_GET['uaam_edit_role']) ? sanitize_key(wp_unslash($_GET['uaam_edit_role'])) : ''),
        'strings' => array(
            'group' => uaam_text('Введіть назву заголовка:', 'Enter heading title:'),
            'saved' => uaam_text('Меню збережено', 'Menu saved'),
            'saving' => uaam_text('Збереження…', 'Saving…'),
            'error' => uaam_text('Не вдалося зберегти', 'Could not save'),
            'save' => uaam_text('Зберегти', 'Save'),
            'delete' => uaam_text('Видалити', 'Delete'),
            'restore' => uaam_text('Відновити', 'Restore'),
            'rename' => uaam_text('Перейменувати', 'Rename'),
            'expand' => uaam_text('Розгорнути підпункти', 'Expand submenu'),
            'collapse' => uaam_text('Згорнути підпункти', 'Collapse submenu'),
            'hide' => uaam_text('Не відображати', 'Do not display')
        )
    );
    wp_add_inline_script('uaam-admin', 'window.UAAM=' . wp_json_encode($data) . ';');
    $js = <<<'JS'
(function($){
  var history=[], future=[], restoring=false;
  function makeButton(cls,label){return $('<button type="button" class="button-link '+cls+'"></button>').text(label);}
  function serialize($list){
    var result=[];
    $list.children('li.uaam-sort-item').each(function(){
      var $li=$(this), type=$li.attr('data-type')||'item';
      result.push({
        id:$li.attr('data-id')||'',
        type:type,
        hidden:$li.attr('data-hidden')==='1',
        label:$li.children('.uaam-row').find('> strong.uaam-item-label, > span.uaam-item-label').first().text(),
        children:serialize($li.children('.uaam-sort-list'))
      });
    });
    return result;
  }
  function snapshot(){return JSON.stringify(serialize($('#uaam-root')));}
  function syncHistoryButtons(){
    $('#uaam-undo').prop('disabled',history.length<2);
    $('#uaam-redo').prop('disabled',!future.length);
  }
  function remember(){
    if(restoring)return;
    var value=snapshot();
    if(history[history.length-1]!==value){history.push(value);future=[];}
    syncHistoryButtons();
  }
  function buildNode(node){
    var group=node.type==='group', hidden=!!node.hidden, children=node.children||[];
    var $li=$('<li class="uaam-sort-item"></li>').attr({'data-type':group?'group':'item','data-id':node.id||'','data-hidden':hidden?'1':'0'});
    if(group||children.length)$li.addClass('uaam-collapsed');
    if(hidden)$li.addClass('uaam-hidden-item');
    var $row=$('<div class="uaam-row"></div>');
    if(group||children.length)$row.append($('<button type="button" class="uaam-toggle" aria-expanded="false"></button>').attr('aria-label',UAAM.strings.expand).append('<span class="dashicons dashicons-arrow-right-alt2"></span>'));
    $row.append(group?'<span class="dashicons dashicons-category"></span>':'<span class="dashicons dashicons-menu"></span>');
    var $label=group?$('<strong class="uaam-item-label"></strong>'):$('<span class="uaam-item-label"></span>');
    $label.text(node.label||'');$row.append($label);
    if(!group){var $hide=$('<label class="uaam-hide-toggle"><input type="checkbox" class="uaam-hide-checkbox"> <span></span></label>');$hide.find('input').prop('checked',hidden);$hide.find('span').text(UAAM.strings.hide);$row.append($hide);}
    if(group)$row.append(makeButton('uaam-rename',UAAM.strings.rename));
    $row.append(makeButton('uaam-delete',UAAM.strings.delete));
    $row.append(makeButton('uaam-restore',UAAM.strings.restore));
    $row.append('<span class="uaam-drag dashicons dashicons-move" aria-hidden="true"></span>');
    var $children=$('<ul class="uaam-sort-list"></ul>');
    children.forEach(function(child){$children.append(buildNode(child));});
    $li.append($row,$children);
    return $li;
  }
  function rebuild(nodes){
    restoring=true;
    var $root=$('#uaam-root').empty();
    (nodes||[]).forEach(function(node){$root.append(buildNode(node));});
    initLists();
    restoring=false;
    syncHistoryButtons();
  }
  function initLists(){
    $('.uaam-sort-list').each(function(){
      var $list=$(this);
      if($list.data('ui-sortable'))$list.sortable('destroy');
      $list.sortable({
        connectWith:'.uaam-sort-list',
        items:'> li.uaam-sort-item:not(.uaam-hidden-item)',
        handle:'.uaam-row',
        cancel:'.uaam-toggle,.uaam-rename,.uaam-delete,.uaam-restore,.uaam-hide-toggle',
        placeholder:'uaam-placeholder',
        tolerance:'pointer',
        forcePlaceholderSize:true,
        dropOnEmpty:true,
        scroll:true,
        scrollSensitivity:55,
        scrollSpeed:18,
        revert:120,
        appendTo:'body',
        receive:function(e,ui){
          var isRoot = $list.attr('id') === 'uaam-root';
          if (ui.item.attr('data-type') === 'group' && !isRoot) {
            $(ui.sender).sortable('cancel');
            return;
          }
          if (ui.item.attr('data-type') === 'group' && $list.closest('li.uaam-sort-item').length) {
            $(ui.sender).sortable('cancel');
          }
        },
        stop:function(e,ui){
          if(ui&&ui.item)ui.item.css({position:'',top:'',left:'',zIndex:''});
          remember();
        }
      }).disableSelection();
    });
  }
  function makeGroup(label){
    var id='group-'+(window.crypto&&crypto.randomUUID?crypto.randomUUID():Date.now()+'-'+Math.floor(Math.random()*100000));
    return buildNode({id:id,type:'group',label:label,children:[]});
  }
  function setHidden($li,hidden){
    $li.attr('data-hidden',hidden?'1':'0').toggleClass('uaam-hidden-item',hidden);
  }
  function toggleItem($item){
    var $list=$item.children('.uaam-sort-list');
    if(!$list.children('.uaam-sort-item').length)return;
    var collapsed=$item.hasClass('uaam-collapsed');
    $item.toggleClass('uaam-collapsed',!collapsed);
    $item.children('.uaam-row').find('.uaam-toggle').attr('aria-expanded',collapsed?'true':'false')
      .attr('aria-label',collapsed?UAAM.strings.collapse:UAAM.strings.expand)
      .find('.dashicons').toggleClass('dashicons-arrow-right-alt2',!collapsed).toggleClass('dashicons-arrow-down-alt2',collapsed);
  }
  $(function(){
    initLists();
    history=[snapshot()];syncHistoryButtons();
    $('#uaam-add-group').on('click',function(){
      var label=window.prompt(UAAM.strings.group);if(!label||!label.trim())return;
      $('#uaam-root').append(makeGroup(label.trim()));initLists();remember();
    });
    $(document).on('click','.uaam-toggle',function(e){e.preventDefault();e.stopPropagation();toggleItem($(this).closest('.uaam-sort-item'));});
    $(document).on('click','.uaam-row',function(e){
      if($(e.target).closest('.uaam-toggle,.uaam-rename,.uaam-delete,.uaam-restore,.uaam-hide-toggle,.uaam-drag').length)return;
      toggleItem($(this).closest('.uaam-sort-item'));
    });
    $(document).on('click','.uaam-rename',function(){
      var $li=$(this).closest('.uaam-sort-item'),$label=$li.find('> .uaam-row .uaam-item-label').first();
      var value=window.prompt(UAAM.strings.group,$label.text());
      if(value&&value.trim()){$label.text(value.trim());remember();}
    });
    $(document).on('change','.uaam-hide-checkbox',function(){var $li=$(this).closest('.uaam-sort-item');setHidden($li,this.checked);remember();});
    $(document).on('click','.uaam-delete',function(){
      var $li=$(this).closest('.uaam-sort-item');
      if($li.attr('data-type')==='group'){
        var $parent=$li.parent();
        $li.children('.uaam-sort-list').children('.uaam-sort-item').each(function(){$(this).insertBefore($li);});
        $li.remove();
      }else{
        setHidden($li,true);
      }
      remember();
    });
    $(document).on('click','.uaam-restore',function(){
      var $li=$(this).closest('.uaam-sort-item');
      if($li.attr('data-type')!=='group'){setHidden($li,false);remember();}
    });
    $('#uaam-undo').on('click',function(){
      if(history.length<2)return;
      future.push(history.pop());
      rebuild(JSON.parse(history[history.length-1]));
    });
    $('#uaam-redo').on('click',function(){
      if(!future.length)return;
      var next=future.pop();history.push(next);rebuild(JSON.parse(next));
    });
    $('#uaam-save').on('click',function(){
      var $button=$(this).prop('disabled',true).text(UAAM.strings.saving);
      $.post(UAAM.ajax,{action:'uaam_save_layout',nonce:UAAM.nonce,role:UAAM.role||'',layout:JSON.stringify(serialize($('#uaam-root')))},function(r){
        if(r&&r.success){$('#uaam-status').text(UAAM.strings.saved);setTimeout(function(){window.location.reload();},900);}
        else $('#uaam-status').text(UAAM.strings.error);
      }).fail(function(){$('#uaam-status').text(UAAM.strings.error);}).always(function(){setTimeout(function(){$button.prop('disabled',false).text(UAAM.strings.save);},1000);});
    });
  });
})(jQuery);
JS;
    wp_add_inline_script('uaam-admin', $js);
    $css = '.uaam-pro-card{display:flex;align-items:center;gap:14px;flex-wrap:wrap;background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:12px 14px;margin:16px 0;max-width:760px}.uaam-pro-card>span{color:#50575e}.uaam-pro-active{font-weight:600;color:#16803c!important}.uaam-pro-buy{margin-left:auto}.uaam-layout-scope{max-width:760px;margin:16px 0;padding:12px;background:#fff;border:1px solid #c3c4c7}.uaam-layout-scope select{min-width:220px}.uaam-wrap{max-width:900px}.uaam-toolbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:18px 0}.uaam-editor{max-width:760px}.uaam-sort-list{list-style:none;margin:0 0 0 22px;min-height:22px;padding:4px}.uaam-editor>#uaam-root{margin-left:0;background:#fff;border:1px solid #c3c4c7;padding:12px}.uaam-sort-item{margin:5px 0}.uaam-sort-item.uaam-collapsed>.uaam-sort-list{display:none}.uaam-sort-item[data-type=group]>.uaam-sort-list{display:block;min-height:22px;border:1px dashed #c3c4c7;border-radius:3px}.uaam-sort-item[data-type=group].uaam-collapsed>.uaam-sort-list:not(:empty){display:none}.uaam-sort-item[data-type=group].uaam-collapsed>.uaam-sort-list:empty{display:block}.uaam-toggle{border:0;background:transparent;padding:0 2px;cursor:pointer;color:#50575e;display:inline-flex;align-items:center}.uaam-toggle .dashicons{font-size:18px;width:18px;height:18px}.uaam-row{display:flex;align-items:center;gap:9px;min-height:38px;padding:5px 10px;background:#f6f7f7;border:1px solid #c3c4c7;border-radius:3px;cursor:move}.uaam-drag{cursor:move;margin-left:auto;color:#646970}.uaam-sort-item[data-type=group]>.uaam-row{background:#eaf3fb;border-color:#8cabc5}.uaam-row .uaam-rename{margin-left:auto}.uaam-hide-toggle{display:inline-flex;align-items:center;gap:4px;font-size:12px;color:#50575e;white-space:nowrap;cursor:pointer}.uaam-hide-toggle input{margin:0}.uaam-row .uaam-delete,.uaam-row .uaam-restore{color:#b32d2e}.uaam-row .uaam-restore{display:none;color:#2271b1}.uaam-hidden-item>.uaam-row{opacity:.55;background:#f0f0f1}.uaam-hidden-item>.uaam-row .uaam-delete{display:none}.uaam-hidden-item>.uaam-row .uaam-restore{display:inline}.uaam-placeholder{height:42px;border:2px dashed #2271b1;background:#f0f6fc;margin:5px 0}#uaam-status{font-weight:600}';
    wp_register_style('uaam-admin-style', false, array(), UAAM_VERSION);
    wp_enqueue_style('uaam-admin-style');
    wp_add_inline_style('uaam-admin-style', $css);
}
add_action('admin_enqueue_scripts', 'uaam_enqueue_admin');

function uaam_apply_user_layout() {
    if (!is_admin() || !is_user_logged_in()) return;
    $layout = uaam_user_layout();
    $active_role_layout = '';

    // PRO can define a complete menu tree for each WordPress role.
    // The first matching role in the user's role list wins; otherwise use
    // the administrator's personal layout.
    if (function_exists('uaam_pro_is_active') && uaam_pro_is_active()) {
        $role_layouts = get_option('uaam_pro_role_layouts', array());
        $current_user = wp_get_current_user();
        foreach ((array) $current_user->roles as $role_slug) {
            if (!empty($role_layouts[$role_slug]) && is_array($role_layouts[$role_slug])) {
                $layout = $role_layouts[$role_slug];
                $active_role_layout = $role_slug;
                break;
            }
        }
    }

    $drag_mode = (bool) get_user_meta(get_current_user_id(), 'uaam_drag_mode', true);
    if (!$layout && !$drag_mode) return;
    $tree = uaam_get_menu_tree();
    // Merge newly registered top-level and submenu entries before applying
    // the saved layout. This lets the renderer safely rebuild each submenu.
    $clean = uaam_merge_layout_with_menu_tree($layout, $tree);
    $data = array(
        'layout' => $clean,
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('uaam_save_layout'),
        'role' => $active_role_layout,
        'dragMode' => $drag_mode ? 1 : 0,
        'strings' => array(
            'save' => uaam_text('Зберегти меню', 'Save menu'),
            'saving' => uaam_text('Збереження…', 'Saving…'),
            'saved' => uaam_text('Меню збережено', 'Menu saved'),
            'error' => uaam_text('Помилка збереження', 'Could not save menu'),
            'off' => uaam_text('Вимкнути режим', 'Turn off mode'),
            'group' => uaam_text('Введіть назву заголовка:', 'Enter group name:'),
            'rename' => uaam_text('Перейменувати заголовок:', 'Rename heading:'),
            'drag' => uaam_text('Перетягнути пункт меню', 'Drag menu item'),
            'createGroup' => uaam_text('Створити групу', 'Create group'),
            'undo' => uaam_text('Назад', 'Undo'),
            'redo' => uaam_text('Вперед', 'Redo'),
            'delete' => uaam_text('Видалити групу', 'Delete group'),
            'hide' => uaam_text('Приховати пункт меню', 'Hide menu item')
        )
    );
    wp_register_script('uaam-reorder', false, array('jquery', 'jquery-ui-sortable'), UAAM_VERSION, true);
    wp_enqueue_script('uaam-reorder');
    wp_add_inline_script('uaam-reorder', 'window.UAAM_REORDER=' . wp_json_encode($data) . ';');
    $js = <<<'JS'
(function($){
  var cfg=window.UAAM_REORDER||{}, liveMenu=null, liveHistory=[], liveFuture=[], restoring=false, menuItemsBySlug={}, renderedItems=[];
  function findItem(id,target){
    var root=document.getElementById('adminmenu');
    if(!root)return null;
    var direct=document.getElementById(id);
    if(direct && root.contains(direct) && (!target||!direct.contains(target)) && renderedItems.indexOf(direct)===-1)return direct;
    var cached=menuItemsBySlug[id];
    if(cached && (!target||!cached.contains(target)) && renderedItems.indexOf(cached)===-1)return cached;
    var links=root.querySelectorAll('a');
    // Match submenu slugs exactly and never return an ancestor of the target list.
    for(var i=0;i<links.length;i++){
      var href=links[i].getAttribute('href')||'';
      var candidate=links[i].closest('li');
      if(href===id && candidate && (!target||!candidate.contains(target)) && renderedItems.indexOf(candidate)===-1)return candidate;
    }
    return null;
  }
  function render(nodes,target){
    (nodes||[]).forEach(function(node){
      if(node.type==='item' && node.hidden)return;
      if(node.type==='group'){
        var li=document.createElement('li');li.className='wp-has-submenu uaam-custom-group';li.setAttribute('data-uaam-group',node.id||'');
        var a=document.createElement('a');a.href='#';a.className='wp-has-submenu wp-not-current-submenu';
        var div=document.createElement('div');div.className='wp-menu-image dashicons-before dashicons-category';
        var span=document.createElement('div');span.className='wp-menu-name';span.textContent=node.label||'';
        a.appendChild(div);a.appendChild(span);li.appendChild(a);
        var ul=document.createElement('ul');ul.className='wp-submenu wp-submenu-wrap'+((!node.children||!node.children.length)?' uaam-drop-target':'');
        var title=document.createElement('li');title.className='wp-submenu-head';title.textContent=node.label||'';ul.appendChild(title);
        li.appendChild(ul);target.appendChild(li);render(node.children||[],ul);
      }else{
        var item=findItem(node.id,target);
        if(item && !item.contains(target) && renderedItems.indexOf(item)===-1){
          renderedItems.push(item);
          target.appendChild(item);
          var sub=item.querySelector(':scope > ul.wp-submenu');
          if(node.children&&node.children.length){
            if(!sub){
              sub=document.createElement('ul');sub.className='wp-submenu wp-submenu-wrap';
              var head=document.createElement('li');head.className='wp-submenu-head';
              var title=item.querySelector(':scope > a .wp-menu-name')||item.querySelector(':scope > a');
              head.textContent=title?title.textContent.trim():'';
              sub.appendChild(head);item.appendChild(sub);item.classList.add('wp-has-submenu');
              var anchor=item.querySelector(':scope > a');if(anchor)anchor.classList.add('wp-has-submenu');
            }
            // Rebuild the submenu from the saved tree instead of leaving
            // stale DOM entries behind (notably entries marked hidden).
            var submenuHead=sub.querySelector(':scope > li.wp-submenu-head');
            Array.prototype.slice.call(sub.children).forEach(function(child){
              if(child!==submenuHead)child.remove();
            });
            render(node.children,sub);
            if(!sub.querySelector(':scope > li:not(.wp-submenu-head)')){
              sub.remove();
              item.classList.remove('wp-has-submenu');
              var emptyAnchor=item.querySelector(':scope > a');
              if(emptyAnchor)emptyAnchor.classList.remove('wp-has-submenu');
            }
          }else if(sub){
            sub.remove();
            item.classList.remove('wp-has-submenu');
            var emptyAnchor=item.querySelector(':scope > a');
            if(emptyAnchor)emptyAnchor.classList.remove('wp-has-submenu');
          }
        }
      }
    });
  }
  function applyLayout(){
    if(!cfg.layout||!cfg.layout.length)return;
    var menu=document.getElementById('adminmenu');if(!menu)return;
    var original=Array.prototype.slice.call(menu.children),used={},hidden={};
    // Keep references to original menu entries before rebuilding nested lists.
    // A submenu can be detached before its children are rendered elsewhere.
    menuItemsBySlug={};renderedItems=[];
    Array.prototype.slice.call(menu.querySelectorAll('li[id]')).forEach(function(li){
      if(li.id)menuItemsBySlug[li.id]=li;
    });
    // Submenu slugs can equal their parent's top-level URL (for example,
    // Posts and its "All Posts" entry both use edit.php). Index submenu nodes
    // first so a child slug never resolves to its ancestor.
    Array.prototype.slice.call(menu.querySelectorAll('ul.wp-submenu a')).forEach(function(anchor){
      var href=anchor.getAttribute('href')||'';
      var item=anchor.closest('li');
      if(href&&item)menuItemsBySlug[href]=item;
    });
    Array.prototype.slice.call(menu.querySelectorAll(':scope > li > a')).forEach(function(anchor){
      var href=anchor.getAttribute('href')||'';
      var item=anchor.closest('li');
      if(href&&item&&!menuItemsBySlug[href])menuItemsBySlug[href]=item;
    });
    function markHidden(nodes){
      (nodes||[]).forEach(function(n){
        if(n.type==='item'&&n.hidden&&n.id)hidden[n.id]=true;
        markHidden(n.children||[]);
      });
    }
    markHidden(cfg.layout);
    var root=document.createElement('ul');root.id='adminmenu';
    render(cfg.layout,root);
    renderedItems.forEach(function(item){if(item&&item.id)used[item.id]=true;});
    original.forEach(function(li){
      if(!used[li.id]&&!hidden[li.id]&&!li.classList.contains('wp-menu-separator'))root.appendChild(li);
    });
    menu.parentNode.replaceChild(root,menu);
  }
  function listItems($list){
    return $list.children('li').filter(function(){
      return !this.classList.contains('wp-menu-separator')&&!this.classList.contains('wp-submenu-head');
    });
  }
  function addHandles(){
    $('#adminmenu a').each(function(){
      if(this.closest('.wp-submenu-head'))return;
      if(!this.querySelector('.uaam-live-handle')){
        this.style.position='relative';
        this.style.paddingRight='34px';
        var grip=document.createElement('span');grip.className='uaam-live-handle dashicons dashicons-move';
        grip.setAttribute('title',cfg.strings.drag||'Drag menu item');grip.setAttribute('aria-hidden','true');
        grip.addEventListener('click',function(event){event.preventDefault();event.stopPropagation();});
        this.appendChild(grip);
      }
    });
  }
  function addLiveActions(){
    $('#adminmenu li').each(function(){
      var li=this;
      if(li.classList.contains('wp-menu-separator')||li.classList.contains('wp-submenu-head'))return;
      if(li.querySelector(':scope > .uaam-live-actions'))return;
      var actions=document.createElement('div');actions.className='uaam-live-actions';
      if(li.classList.contains('uaam-custom-group')){
        var rename=document.createElement('button');rename.type='button';rename.className='uaam-live-rename';rename.textContent='✎';
        rename.setAttribute('title',cfg.strings.rename||'Rename group');actions.appendChild(rename);
        var remove=document.createElement('button');remove.type='button';remove.className='uaam-live-delete-group';remove.textContent='×';
        remove.setAttribute('title',cfg.strings.delete||'Delete group');actions.appendChild(remove);
      }else{
        var hide=document.createElement('button');hide.type='button';hide.className='uaam-live-hide';hide.textContent='×';
        hide.setAttribute('title',cfg.strings.hide||'Hide menu item');actions.appendChild(hide);
      }
      li.appendChild(actions);
    });
  }
  function serializeList(list){
    var result=[];
    listItems($(list)).each(function(){
      var li=this,group=li.classList.contains('uaam-custom-group'),sub=li.querySelector(':scope > ul.wp-submenu');
      var anchor=li.querySelector(':scope > a'),label='';
      if(group)label=(li.querySelector(':scope > a .wp-menu-name')||{}).textContent||'';
      else label=(li.querySelector(':scope > a .wp-menu-name')|| (anchor?anchor:null)||{}).textContent||'';
      var id=group?(li.getAttribute('data-uaam-group')||'group-new'):(li.id||(anchor?(anchor.getAttribute('href')||''):''));
      if(!id)return;
      result.push({id:id,type:group?'group':'item',label:label.trim(),hidden:li.getAttribute('data-uaam-hidden')==='1'||li.classList.contains('uaam-live-hidden'),children:sub?serializeList(sub):[]});
    });
    return result;
  }
  function collectHidden(nodes,out){
    (nodes||[]).forEach(function(node){
      if(node.type==='item'&&node.hidden)out.push(JSON.parse(JSON.stringify(node)));
      collectHidden(node.children||[],out);
    });
    return out;
  }
  function allIds(nodes,out){
    (nodes||[]).forEach(function(node){if(node.type==='item')out[node.id]=true;allIds(node.children||[],out);});
    return out;
  }
  function preserveHidden(nodes,previous){
    var current={};
    (nodes||[]).forEach(function(node){current[node.id]=node;});
    (previous||[]).forEach(function(oldNode){
      var active=current[oldNode.id];
      if(oldNode.type==='item'&&oldNode.hidden){
        if(!active){
          var copy=JSON.parse(JSON.stringify(oldNode));
          nodes.push(copy);
          current[copy.id]=copy;
        }
        return;
      }
      if(oldNode.children&&oldNode.children.length){
        if(active){
          active.children=preserveHidden(active.children||[],oldNode.children);
        }else{
          // If a parent was deliberately removed, retain its hidden children
          // at the nearest surviving level rather than silently losing them.
          var orphaned=preserveHidden([],oldNode.children);
          orphaned.forEach(function(child){
            if(!current[child.id]){nodes.push(child);current[child.id]=child;}
          });
        }
      }
    });
    return nodes;
  }
  function livePayload(){
    return preserveHidden(serializeList(liveMenu),cfg.layout||[]);
  }
  function snapshot(){return liveMenu?liveMenu.innerHTML:'';}
  function syncHistory(){
    $('#uaam-live-undo').prop('disabled',liveHistory.length<2);
    $('#uaam-live-redo').prop('disabled',!liveFuture.length);
  }
  function remember(){
    if(restoring||!liveMenu)return;
    var value=snapshot();
    if(liveHistory[liveHistory.length-1]!==value){liveHistory.push(value);liveFuture=[];}
    syncHistory();
  }
  function destroySortables(){
    $('#adminmenu, #adminmenu .wp-submenu').each(function(){
      if($(this).data('ui-sortable'))$(this).sortable('destroy');
    });
  }
  function initSortables(){
    $('#adminmenu, #adminmenu .wp-submenu').each(function(){
      var $list=$(this);
      if($list.data('ui-sortable'))$list.sortable('destroy');
      $list.sortable({
        connectWith:'#adminmenu, #adminmenu .wp-submenu',
        items:'> li:not(.wp-menu-separator):not(.wp-submenu-head)',
        handle:'.uaam-live-handle',cancel:'.wp-submenu-head,.uaam-live-actions',
        tolerance:'pointer',placeholder:'uaam-live-placeholder',forcePlaceholderSize:true,
        start:function(){$('body').addClass('uaam-dragging');},
        receive:function(e,ui){
          if(ui.item.hasClass('uaam-custom-group') && this!==liveMenu){
            $(ui.sender).sortable('cancel');
          }
        },
        stop:function(e,ui){
          if(ui&&ui.item)ui.item.css({position:'',top:'',left:'',zIndex:''});
          $('body').removeClass('uaam-dragging');
          finalizeDropLists();addHandles();addLiveActions();remember();
        }
      }).disableSelection();
    });
  }
  function ensureDropLists(){
    $('#adminmenu li').each(function(){
      var li=this;
      if(li.classList.contains('wp-menu-separator')||li.classList.contains('wp-submenu-head'))return;
      if(li.querySelector(':scope > ul.wp-submenu'))return;
      var anchor=li.querySelector(':scope > a');if(!anchor)return;
      var ul=document.createElement('ul');ul.className='wp-submenu wp-submenu-wrap uaam-drop-target';
      var head=document.createElement('li');head.className='wp-submenu-head';head.textContent=anchor.textContent.trim();
      ul.appendChild(head);li.appendChild(ul);
    });
  }
  function finalizeDropLists(){
    $('#adminmenu ul.uaam-drop-target').each(function(){
      if(listItems($(this)).length){
        this.classList.remove('uaam-drop-target');
        var parent=this.parentNode;if(parent&&parent.tagName==='LI')parent.classList.add('wp-has-submenu');
        var anchor=parent&&parent.querySelector(':scope > a');if(anchor)anchor.classList.add('wp-has-submenu');
      }
    });
    $('#adminmenu li.uaam-custom-group > ul.wp-submenu').each(function(){
      if(!listItems($(this)).length)this.classList.add('uaam-drop-target');
    });
  }
  function restoreSnapshot(html){
    restoring=true;destroySortables();liveMenu.innerHTML=html;
    addHandles();addLiveActions();initSortables();restoring=false;syncHistory();
  }
  function saveLayout($button){
    var payload=livePayload();
    $button.prop('disabled',true).text(cfg.strings.saving);
    $.post(cfg.ajax,{action:'uaam_save_layout',nonce:cfg.nonce,role:cfg.role||'',layout:JSON.stringify(payload)},function(r){
      if(r&&r.success){cfg.layout=payload;liveHistory=[snapshot()];liveFuture=[];syncHistory();$button.text(cfg.strings.saved);}
      else $button.text(cfg.strings.error);
    }).fail(function(){$button.text(cfg.strings.error);}).always(function(){setTimeout(function(){$button.prop('disabled',false).text(cfg.strings.save);},1600);});
  }
  function addGroup(){
    var label=window.prompt(cfg.strings.group||'Group name:');if(!label||!label.trim())return;
    var li=document.createElement('li');li.className='wp-has-submenu uaam-custom-group';
    li.setAttribute('data-uaam-group','group-'+Date.now()+'-'+Math.floor(Math.random()*100000));
    var a=document.createElement('a');a.href='#';a.className='wp-has-submenu wp-not-current-submenu';
    var icon=document.createElement('div');icon.className='wp-menu-image dashicons-before dashicons-category';
    var name=document.createElement('div');name.className='wp-menu-name';name.textContent=label.trim();
    a.appendChild(icon);a.appendChild(name);li.appendChild(a);
    var ul=document.createElement('ul');ul.className='wp-submenu wp-submenu-wrap uaam-drop-target';
    var head=document.createElement('li');head.className='wp-submenu-head';head.textContent=label.trim();ul.appendChild(head);
    li.appendChild(ul);liveMenu.appendChild(li);
    addHandles();addLiveActions();initSortables();remember();
  }
  function initLiveDrag(){
    liveMenu=document.getElementById('adminmenu');if(!liveMenu||!$.fn.sortable)return;
    ensureDropLists();addHandles();addLiveActions();initSortables();
    var oldBar=document.getElementById('uaam-live-bar');if(oldBar)oldBar.remove();
    var oldStyle=document.getElementById('uaam-live-style');if(oldStyle)oldStyle.remove();
    var bar=document.createElement('div');bar.id='uaam-live-bar';
    var msg=document.createElement('span');msg.textContent='UA Admin Menu';
    var add=document.createElement('button');add.type='button';add.className='button';add.textContent='+';add.title=cfg.strings.createGroup||'Create group';
    var undo=document.createElement('button');undo.type='button';undo.id='uaam-live-undo';undo.className='button';undo.textContent='↶';undo.title=cfg.strings.undo||'Undo';undo.disabled=true;
    var redo=document.createElement('button');redo.type='button';redo.id='uaam-live-redo';redo.className='button';redo.textContent='↷';redo.title=cfg.strings.redo||'Redo';redo.disabled=true;
    var save=document.createElement('button');save.type='button';save.className='button button-primary';save.textContent=cfg.strings.save;
    var off=document.createElement('button');off.type='button';off.className='button';off.textContent=cfg.strings.off;
    add.addEventListener('click',addGroup);
    undo.addEventListener('click',function(){if(liveHistory.length<2)return;liveFuture.push(liveHistory.pop());restoreSnapshot(liveHistory[liveHistory.length-1]);syncHistory();});
    redo.addEventListener('click',function(){if(!liveFuture.length)return;var next=liveFuture.pop();liveHistory.push(next);restoreSnapshot(next);syncHistory();});
    save.addEventListener('click',function(){saveLayout($(save));});
    off.addEventListener('click',function(){$.post(cfg.ajax,{action:'uaam_set_drag_mode',nonce:cfg.nonce,enabled:0},function(r){if(r&&r.success)window.location.reload();});});
    bar.appendChild(msg);bar.appendChild(add);bar.appendChild(undo);bar.appendChild(redo);bar.appendChild(save);bar.appendChild(off);document.body.appendChild(bar);
    $(document).off('click.uaamLive').on('click.uaamLive','.uaam-custom-group > a',function(e){
      e.preventDefault();var li=this.closest('li');li.classList.toggle('wp-menu-open');li.classList.toggle('wp-has-current-submenu');
    }).on('click.uaamLive','.uaam-live-rename',function(e){
      e.preventDefault();e.stopPropagation();var li=this.closest('li'),name=li.querySelector(':scope > a .wp-menu-name');
      var value=window.prompt(cfg.strings.rename||'Rename group:',name?name.textContent:'');if(value&&value.trim()){if(name)name.textContent=value.trim();var head=li.querySelector(':scope > ul .wp-submenu-head');if(head)head.textContent=value.trim();remember();}
    }).on('click.uaamLive','.uaam-live-delete-group',function(e){
      e.preventDefault();e.stopPropagation();var li=this.closest('li'),parent=li.parentNode,sub=li.querySelector(':scope > ul.wp-submenu');
      if(sub){listItems($(sub)).each(function(){parent.insertBefore(this,li);});}li.remove();remember();
    }).on('click.uaamLive','.uaam-live-hide',function(e){
      e.preventDefault();e.stopPropagation();var li=this.closest('li');li.setAttribute('data-uaam-hidden','1');li.classList.add('uaam-live-hidden');li.style.display='none';remember();
    });
    var style=document.createElement('style');style.id='uaam-live-style';
    style.textContent='body.uaam-dragging #adminmenu ul.uaam-drop-target{display:block!important;min-height:36px!important;border:1px dashed #72aee6!important;background:#f0f6fc!important}#adminmenu li.uaam-custom-group>ul.uaam-drop-target{display:block!important;position:relative!important;left:auto!important;top:auto!important;width:auto!important;min-height:84px!important;border:1px dashed #72aee6!important;background:#f0f6fc!important;margin-left:0!important}#adminmenu .uaam-live-handle{position:absolute;right:5px;top:50%;transform:translateY(-50%);z-index:100000;display:inline-flex;align-items:center;justify-content:center;cursor:move;opacity:.95;width:22px;height:22px}#adminmenu .wp-submenu .uaam-live-handle{margin-right:8px}#adminmenu .ui-sortable-helper{z-index:999999}#adminmenu .uaam-live-placeholder{height:32px!important;border:1px dashed #72aee6!important;background:#f0f6fc!important}#adminmenu li{position:relative}#adminmenu .uaam-live-actions{display:none;position:absolute;right:3px;top:3px;z-index:99999;gap:2px}#adminmenu li:hover>.uaam-live-actions{display:flex}#adminmenu .uaam-live-actions button{border:0;border-radius:3px;background:#1d2327;color:#fff;cursor:pointer;padding:1px 5px;font-size:13px;line-height:20px}#adminmenu .uaam-live-actions button:hover{background:#b32d2e}#adminmenu .uaam-live-hidden{display:none!important}#uaam-live-bar{position:fixed;z-index:999999;bottom:18px;right:22px;background:#1d2327;color:#fff;padding:10px 12px;border-radius:4px;display:flex;gap:7px;align-items:center;box-shadow:0 2px 12px #0004}#uaam-live-bar .button{margin:0}#uaam-live-bar button{min-width:32px}';
    document.head.appendChild(style);
    liveHistory=[snapshot()];liveFuture=[];syncHistory();
  }
  $(function(){applyLayout();if(cfg.dragMode)initLiveDrag();});
})(jQuery);
JS;
    wp_add_inline_script('uaam-reorder', $js);
}
add_action('admin_enqueue_scripts', 'uaam_apply_user_layout', 100);

function uaam_filter_layout($nodes, $valid) {
    $out = array();
    if (!is_array($nodes)) return $out;
    foreach ($nodes as $n) {
        if (!is_array($n)) continue;
        $type = ($n['type'] ?? 'item') === 'group' ? 'group' : 'item';
        if ($type === 'item' && empty($valid[$n['id']])) continue;
        $children = uaam_filter_layout($n['children'] ?? array(), $valid);
        $out[] = array(
            'id' => $n['id'] ?? '',
            'type' => $type,
            'label' => $n['label'] ?? '',
            'hidden' => ($type === 'item' && !empty($n['hidden'])) ? 1 : 0,
            'children' => $children
        );
    }
    return $out;
}

function uaam_github_update($transient) {
    if (!is_object($transient) || empty($transient->checked)) return $transient;
    $plugin = plugin_basename(UAAM_FILE);
    $response = get_transient('uaam_github_release');
    if (false === $response) {
        // Resolve the latest release through GitHub's normal redirect instead
        // of the rate-limited REST API.
        $request = wp_remote_get('https://github.com/portallcomua/UA-Admin-menu/releases/latest', array(
            'timeout' => 8,
            'redirection' => 0,
            'headers' => array('User-Agent' => 'UA-Admin-Menu-WordPress-Updater', 'Accept' => 'text/html')
        ));
        if (is_wp_error($request)) return $transient;
        $release_status = (int) wp_remote_retrieve_response_code($request);
        if (!in_array($release_status, array(200, 301, 302, 307, 308), true)) return $transient;

        $version = '';
        $location = wp_remote_retrieve_header($request, 'location');
        if (is_string($location) && preg_match('~/releases/tag/v?(\\d+\\.\\d+\\.\\d+)~i', $location, $match)) {
            $version = $match[1];
        }
        if ('' === $version) {
            $body = wp_remote_retrieve_body($request);
            if (preg_match('~/releases/tag/v?(\\d+\\.\\d+\\.\\d+)~i', $body, $match)) {
                $version = $match[1];
            }
        }
        if ('' === $version) return $transient;

        // Do not advertise an update until the permanent PRO package URL exists.
        $asset_check = wp_remote_head('https://github.com/portallcomua/UA-Admin-menu/releases/latest/download/ua-admin-menu-pro.zip', array(
            'timeout' => 8,
            'redirection' => 5,
            'headers' => array('User-Agent' => 'UA-Admin-Menu-WordPress-Updater')
        ));
        if (is_wp_error($asset_check) || 200 !== (int) wp_remote_retrieve_response_code($asset_check)) return $transient;

        $response = array('tag_name' => 'v' . $version);
        set_transient('uaam_github_release', $response, 30 * MINUTE_IN_SECONDS);
    }
    $version = ltrim(sanitize_text_field($response['tag_name'] ?? ''), 'vV');
    if (version_compare($version, UAAM_VERSION, '>')) {
        $package = 'https://github.com/portallcomua/UA-Admin-menu/releases/latest/download/ua-admin-menu-pro.zip';
        $transient->response[$plugin] = (object) array(
            'slug' => 'ua-admin-menu',
            'plugin' => $plugin,
            'new_version' => $version,
            'url' => 'https://github.com/portallcomua/UA-Admin-menu',
            'package' => $package,
            'tested' => get_bloginfo('version'),
            'requires' => '5.8'
        );
    }
    return $transient;
}
add_filter('pre_set_site_transient_update_plugins', 'uaam_github_update');

function uaam_plugin_info($result, $action, $args) {
    if ($action !== 'plugin_information' || empty($args->slug) || $args->slug !== 'ua-admin-menu') return $result;
    return (object) array(
        'name' => 'UA Admin Menu',
        'slug' => 'ua-admin-menu',
        'version' => UAAM_VERSION,
        'author' => 'UAServer',
        'homepage' => 'https://github.com/portallcomua/UA-Admin-menu',
        'sections' => array('description' => 'Drag-and-drop WordPress admin menu organizer.')
    );
}
add_filter('plugins_api', 'uaam_plugin_info', 10, 3);


/* UA Tools shared admin footer and UA Project Manager advertising integration. */
if (!class_exists('UA_Tools_Admin_Promo', false)) {
    final class UA_Tools_Admin_Promo {
        private static $items = array();

        public static function boot($slug, $title) {
            $slug = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$slug));
            if (!$slug || isset(self::$items[$slug])) return;
            self::$items[$slug] = array('title' => trim(strip_tags((string)$title)));
            add_action('admin_menu', function() use ($slug, $title) {
                add_submenu_page(
                    UAAM_SLUG,
                    $title . ' — ' . (strpos((string)get_locale(), 'uk') === 0 ? 'Реклама' : 'Promotion'),
                    (strpos((string)get_locale(), 'uk') === 0 ? 'Реклама' : 'Promotion'),
                    'manage_options',
                    'ua-tools-promo-' . $slug,
                    function() use ($slug) { UA_Tools_Admin_Promo::settings_page($slug); }
                );
            }, 99);
            add_action('admin_enqueue_scripts', function($hook) use ($slug) {
                if (strpos((string)$hook, 'ua-tools-promo-' . $slug) === false) return;
                wp_enqueue_media();
                wp_add_inline_script('jquery', "jQuery(function($){var frame;$('#uatp-select-{$slug}').on('click',function(e){e.preventDefault();frame=wp.media({title:'Select banner',button:{text:'Use banner'},multiple:false,library:{type:'image'}});frame.on('select',function(){var a=frame.state().get('selection').first().toJSON();$('#uatp-image-id-{$slug}').val(a.id);$('#uatp-preview-{$slug}').attr('src',a.url).show();});frame.open();});$('#uatp-clear-{$slug}').on('click',function(e){e.preventDefault();$('#uatp-image-id-{$slug}').val('');$('#uatp-preview-{$slug}').hide();});});");
            });
            add_action('admin_footer', function() use ($slug) { UA_Tools_Admin_Promo::render_footer($slug); }, 99);
        }

        private static function option_key($slug) { return 'ua_tools_admin_promo_' . preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$slug)); }

        public static function settings_page($slug) {
            if (!current_user_can('manage_options')) wp_die('Access denied');
            $o = get_option(self::option_key($slug), array());
            $o = wp_parse_args(is_array($o) ? $o : array(), array(
                'enabled' => 0, 'html' => '', 'url' => '', 'image_id' => 0, 'project_id' => 0
            ));
            $uk = strpos((string)get_locale(), 'uk') === 0;
            $save_url = admin_url('options.php');
            echo '<div class="wrap"><h1>' . esc_html(self::$items[$slug]['title']) . ' — ' . esc_html($uk ? 'Налаштування реклами' : 'Advertising settings') . '</h1>';
            echo '<form method="post" action="' . esc_url($save_url) . '">';
            settings_fields('ua_tools_admin_promo_group_' . $slug);
            echo '<input type="hidden" name="' . esc_attr(self::option_key($slug)) . '[enabled]" value="0">';
            echo '<p><label><input type="checkbox" name="' . esc_attr(self::option_key($slug)) . '[enabled]" value="1" ' . checked(!empty($o['enabled']), true, false) . '> ' . esc_html($uk ? 'Показувати блок унизу адмінки' : 'Show the block at the bottom of the admin area') . '</label></p>';
            echo '<h2>' . esc_html($uk ? 'Рекламний блок' : 'Advertising block') . '</h2>';
            echo '<p>' . esc_html($uk ? 'Вкажіть HTML або виберіть банер із медіатеки. Посилання застосовується до банера.' : 'Enter HTML or select a banner from the media library. The URL is used for the banner.') . '</p>';
            echo '<p><label>' . esc_html($uk ? 'HTML-код реклами' : 'Advertisement HTML') . '</label><textarea class="large-text code" rows="6" name="' . esc_attr(self::option_key($slug)) . '[html]">' . esc_textarea($o['html']) . '</textarea></p>';
            echo '<p><label>' . esc_html($uk ? 'URL переходу' : 'Target URL') . '</label><input class="regular-text" type="url" name="' . esc_attr(self::option_key($slug)) . '[url]" value="' . esc_attr($o['url']) . '" placeholder="https://"></p>';
            $image = $o['image_id'] ? wp_get_attachment_image_url((int)$o['image_id'], 'large') : '';
            echo '<input type="hidden" id="uatp-image-id-' . esc_attr($slug) . '" name="' . esc_attr(self::option_key($slug)) . '[image_id]" value="' . absint($o['image_id']) . '">';
            echo '<p><button class="button" id="uatp-select-' . esc_attr($slug) . '">' . esc_html($uk ? 'Вибрати банер із медіатеки' : 'Choose banner from media library') . '</button> <button class="button" id="uatp-clear-' . esc_attr($slug) . '">' . esc_html($uk ? 'Очистити' : 'Clear') . '</button></p>';
            echo '<img id="uatp-preview-' . esc_attr($slug) . '" src="' . esc_url($image ?: '') . '" style="max-width:360px;height:auto;' . ($image ? '' : 'display:none;') . '">';
            echo '<h2>' . esc_html($uk ? 'Зв’язок з UA Project Manager' : 'UA Project Manager connection') . '</h2>';
            echo '<p>' . esc_html($uk ? 'ID проєкту з рекламним блоком у UA Project Manager. Якщо активний блок знайдено, він має пріоритет над локальним банером.' : 'Project ID with an advertising block in UA Project Manager. An active linked block takes priority over the local banner.') . '</p>';
            $projects = class_exists('UAPM_Projects') ? UAPM_Projects::get_all(array('limit' => 200, 'orderby' => 'name', 'order' => 'ASC')) : array();
            if (is_array($projects) && !empty($projects)) {
                echo '<select name="' . esc_attr(self::option_key($slug)) . '[project_id]"><option value="0">' . esc_html($uk ? '— Не вибрано —' : '— Not selected —') . '</option>';
                foreach ($projects as $project) {
                    $pid = absint($project->id ?? 0);
                    if (!$pid) continue;
                    echo '<option value="' . $pid . '" ' . selected(absint($o['project_id']), $pid, false) . '>' . esc_html($project->name ?? ('Project #' . $pid)) . '</option>';
                }
                echo '</select>';
            } else {
                echo '<input type="number" min="0" name="' . esc_attr(self::option_key($slug)) . '[project_id]" value="' . absint($o['project_id']) . '">';
            }
            submit_button($uk ? 'Зберегти' : 'Save');
            echo '</form></div>';
        }

        public static function register_settings() {
            foreach (self::$items as $slug => $item) {
                register_setting('ua_tools_admin_promo_group_' . $slug, self::option_key($slug), array(
                    'type' => 'array',
                    'sanitize_callback' => function($value) {
                        $value = is_array($value) ? $value : array();
                        return array(
                            'enabled' => !empty($value['enabled']) ? 1 : 0,
                            'html' => current_user_can('unfiltered_html') ? (string)($value['html'] ?? '') : wp_kses_post((string)($value['html'] ?? '')),
                            'url' => esc_url_raw($value['url'] ?? ''),
                            'image_id' => absint($value['image_id'] ?? 0),
                            'project_id' => absint($value['project_id'] ?? 0),
                        );
                    },
                    'default' => array()
                ));
            }
        }

        private static function project_ad($project_id) {
            global $wpdb;
            if (!$project_id) return null;
            $table = $wpdb->prefix . 'uapm_ad_blocks';
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists !== $table) return null;
            $today = current_time('Y-m-d');
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT banner_html,banner_image,target_url,project_ids FROM {$table} WHERE status='active' AND start_date<=%s AND end_date>=%s ORDER BY id DESC LIMIT 50",
                $today, $today
            ), ARRAY_A);
            foreach ((array)$rows as $row) {
                $ids = json_decode((string)$row['project_ids'], true);
                if (is_array($ids) && in_array((int)$project_id, array_map('intval', $ids), true)) return $row;
            }
            return null;
        }

        public static function render_footer($slug) {
            if (!current_user_can('manage_options') || !function_exists('get_current_screen')) return;
            $screen = get_current_screen();
            if (!$screen || false === strpos((string)$screen->id, 'ua-admin-menu')) return;
            $o = get_option(self::option_key($slug), array());
            if (empty($o['enabled'])) return;
            $ad = self::project_ad(absint($o['project_id'] ?? 0));
            $html = '';
            if ($ad) {
                if (!empty($ad['banner_html'])) {
                    $html = wp_kses_post($ad['banner_html']);
                    if (!empty($ad['target_url']) && stripos($html, '<a ') === false) $html = '<a href="' . esc_url($ad['target_url']) . '" target="_blank" rel="noopener noreferrer">' . $html . '</a>';
                } elseif (!empty($ad['banner_image'])) $html = '<a href="' . esc_url($ad['target_url']) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url($ad['banner_image']) . '" alt="" style="max-width:100%;height:auto"></a>';
            }
            if (!$html && !empty($o['html'])) {
                $html = current_user_can('unfiltered_html') ? $o['html'] : wp_kses_post($o['html']);
                if (!empty($o['url']) && stripos($html, '<a ') === false) $html = '<a href="' . esc_url($o['url']) . '" target="_blank" rel="noopener noreferrer">' . $html . '</a>';
            }
            if (!$html && !empty($o['image_id'])) {
                $src = wp_get_attachment_image_url((int)$o['image_id'], 'large');
                if ($src) { $img = '<img src="' . esc_url($src) . '" alt="" style="max-width:100%;height:auto">'; $html = !empty($o['url']) ? '<a href="' . esc_url($o['url']) . '" target="_blank" rel="noopener noreferrer">' . $img . '</a>' : $img; }
            }
            $uk = strpos((string)get_locale(), 'uk') === 0;
            echo '<div class="ua-tools-admin-promo" style="box-sizing:border-box;margin:24px 20px 12px 0;padding:14px 18px;background:#fff;border:1px solid #dcdcde;border-radius:8px;display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap">';
            echo '<a href="https://uaserver.pp.ua" target="_blank" rel="noopener noreferrer" style="font-weight:700;text-decoration:none">' . esc_html($uk ? 'Всі плагіни' : 'All plugins') . '</a>';
            if ($html) echo '<div style="flex:1;min-width:240px;text-align:center">' . $html . '</div>';
            echo '</div>';
        }
    }
    add_action('admin_init', array('UA_Tools_Admin_Promo', 'register_settings'), 20);
}

if (class_exists('UA_Tools_Admin_Promo')) { UA_Tools_Admin_Promo::boot('ua-admin-menu', 'UA Admin Menu'); }
