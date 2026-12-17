<?php
/**
 * Plugin Name: UA Admin Menu
 * Description: Organize the WordPress admin menu with drag-and-drop, inactive accordion/flyout headings, reversible hiding, undo/redo history, and saved menu variants.
 * Version: 1.3.0
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ua-admin-menu
 * Update URI: https://github.com/portallcomua/UA-Admin-menu
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;

define('UAAM_VERSION', '1.3.0');
define('UAAM_FILE', __FILE__);
define('UAAM_DIR', plugin_dir_path(__FILE__));
define('UAAM_SLUG', 'ua-admin-menu');

if (is_readable(UAAM_DIR . 'includes/class-uaam-updater.php')) {
    require_once UAAM_DIR . 'includes/class-uaam-updater.php';
    UAAM_Updater::init();
}

// Paid features are isolated from the WordPress.org Free build.
if (is_readable(UAAM_DIR . 'includes/uaam-pro.php')) {
    require_once UAAM_DIR . 'includes/uaam-pro.php';
}

function uaam_text($uk, $en) {
    return (determine_locale() === 'uk' || strpos((string) determine_locale(), 'uk_') === 0) ? $uk : $en;
}

function uaam_user_layout() {
    $layout = get_user_meta(get_current_user_id(), 'uaam_menu_layout', true);
    return is_array($layout) ? $layout : array();
}

function uaam_user_variants() {
    $variants = get_user_meta(get_current_user_id(), 'uaam_menu_variants', true);
    return is_array($variants) ? $variants : array();
}

function uaam_active_variant_id() {
    $active = get_user_meta(get_current_user_id(), 'uaam_active_variant', true);
    return is_string($active) ? $active : '';
}

function uaam_last_backup_layout() {
    $backup = get_user_meta(get_current_user_id(), 'uaam_last_backup_layout', true);
    return is_array($backup) ? $backup : array();
}

function uaam_store_backup_snapshot($layout) {
    if (is_array($layout) && !empty($layout)) {
        update_user_meta(get_current_user_id(), 'uaam_last_backup_layout', uaam_sanitize_layout($layout, 0));
    }
}

/**
 * Resolve the exact HTML <li id="..."> used by WordPress in #adminmenu.
 * Prefer $entry[5] (hookname) when provided by WordPress core / CPTs.
 */
function uaam_resolve_menu_id($slug, $hookname = '') {
    $slug = (string) $slug;
    $hookname = (string) $hookname;

    $core_map = array(
        'index.php' => 'menu-dashboard',
        'edit.php' => 'menu-posts',
        'upload.php' => 'menu-media',
        'edit.php?post_type=page' => 'menu-pages',
        'edit-comments.php' => 'menu-comments',
        'themes.php' => 'menu-appearance',
        'plugins.php' => 'menu-plugins',
        'users.php' => 'menu-users',
        'tools.php' => 'menu-tools',
        'options-general.php' => 'menu-settings',
    );
    if (isset($core_map[$slug])) {
        return $core_map[$slug];
    }
    if ($hookname !== '') {
        return sanitize_html_class($hookname);
    }
    if (strpos($slug, 'edit.php?post_type=') === 0) {
        $pt = substr($slug, strlen('edit.php?post_type='));
        $pt = preg_replace('/[^A-Za-z0-9_-]/', '', $pt);
        if ($pt !== '') {
            return 'menu-posts-' . $pt;
        }
    }
    return 'toplevel_page_' . sanitize_html_class($slug);
}

/**
 * Merge the saved arrangement with the current WordPress menu tree.
 *
 * Keeps newly installed plugins and newly registered submenu pages available
 * without discarding custom inactive headings, order, disabled flags, or custom labels.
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
        if (empty($entry[2]) || strpos((string) $entry[2], 'separator') === 0) continue;
        $slug = (string) $entry[2];
        $hookname = isset($entry[5]) ? (string) $entry[5] : '';
        $id = uaam_resolve_menu_id($slug, $hookname);

        $children = array();
        if (!empty($submenu[$slug]) && is_array($submenu[$slug])) {
            foreach ($submenu[$slug] as $sub) {
                if (empty($sub[2])) continue;
                $subslug = (string) $sub[2];
                $children[] = array(
                    'id' => $subslug,
                    'label' => trim(wp_strip_all_tags((string) $sub[0])),
                    'custom_label' => '',
                    'icon' => '',
                    'type' => 'item',
                    'hidden' => 0,
                    'children' => array()
                );
            }
        }
        $tree[] = array(
            'id' => $id,
            'label' => trim(wp_strip_all_tags((string) $entry[0])),
            'custom_label' => '',
            'icon' => '',
            'type' => 'item',
            'hidden' => 0,
            'children' => $children
        );
    }
    return $tree;
}

function uaam_render_nodes($nodes) {
    if (!is_array($nodes)) return;
    foreach ($nodes as $node) {
        if (!is_array($node)) continue;
        $type = isset($node['type']) && $node['type'] === 'group' ? 'group' : 'item';
        $label = isset($node['label']) ? (string) $node['label'] : '';
        $custom_label = isset($node['custom_label']) ? (string) $node['custom_label'] : '';
        $display_label = $custom_label !== '' ? $custom_label : $label;
        $id = isset($node['id']) ? (string) $node['id'] : '';
        $icon = !empty($node['icon']) ? sanitize_html_class((string) $node['icon']) : ($type === 'group' ? 'dashicons-category' : 'dashicons-menu');
        $hidden = ($type === 'item' && !empty($node['hidden']));
        $has_children = !empty($node['children']) && is_array($node['children']);
        $classes = 'uaam-sort-item' . (($has_children || $type === 'group') ? ' uaam-collapsed' : '') . ($hidden ? ' uaam-hidden-item' : '');

        echo '<li class="' . esc_attr($classes) . '" data-type="' . esc_attr($type) . '" data-id="' . esc_attr($id) . '" data-orig-label="' . esc_attr($label) . '" data-custom-label="' . esc_attr($custom_label) . '" data-icon="' . esc_attr($icon) . '" data-hidden="' . ($hidden ? '1' : '0') . '">';
        echo '<div class="uaam-row">';
        if ($has_children || $type === 'group') {
            echo '<button type="button" class="uaam-toggle" aria-expanded="false" aria-label="' . esc_attr(uaam_text('Розгорнути підпункти', 'Expand submenu')) . '"><span class="dashicons dashicons-arrow-right-alt2"></span></button>';
        }
        echo '<span class="dashicons ' . esc_attr($icon) . ' uaam-node-icon"></span>';
        if ($type === 'group') {
            echo '<strong class="uaam-item-label">' . esc_html($display_label) . '</strong>';
            echo '<span class="uaam-badge-inactive">' . esc_html(uaam_text('Неактивний заголовок · акордеон + виїзд вправо', 'Inactive heading · accordion + flyout')) . '</span>';
            echo '<select class="uaam-parent-select" aria-label="' . esc_attr(uaam_text('Батьківський пункт', 'Parent item')) . '" title="' . esc_attr(uaam_text('Вибрати батьківський пункт меню', 'Choose parent menu item')) . '"></select>';
            echo '<button type="button" class="button-link uaam-unnest" title="' . esc_attr(uaam_text('Винести на рівень вище', 'Move out one level')) . '">↖ ' . esc_html(uaam_text('Вище', 'Out')) . '</button>';
            echo '<button type="button" class="button-link uaam-indent" title="' . esc_attr(uaam_text('Зробити підпунктом пункту вище', 'Nest under previous item')) . '">↳ ' . esc_html(uaam_text('Підпункт', 'Nest')) . '</button>';
            echo '<button type="button" class="button-link uaam-rename">' . esc_html(uaam_text('Перейменувати', 'Rename')) . '</button>';
            echo '<button type="button" class="button-link uaam-delete" title="' . esc_attr(uaam_text('Видалити заголовок (підпункти залишаться)', 'Delete heading (children remain)')) . '">' . esc_html(uaam_text('Видалити', 'Delete')) . '</button>';
        } else {
            echo '<span class="uaam-item-label">' . esc_html($display_label) . '</span>';
            echo '<select class="uaam-parent-select" aria-label="' . esc_attr(uaam_text('Батьківський пункт', 'Parent item')) . '" title="' . esc_attr(uaam_text('Вибрати батьківський пункт меню', 'Choose parent menu item')) . '"></select>';
            echo '<button type="button" class="button-link uaam-unnest" title="' . esc_attr(uaam_text('Винести на рівень вище', 'Move out one level')) . '">↖ ' . esc_html(uaam_text('Вище', 'Out')) . '</button>';
            echo '<button type="button" class="button-link uaam-indent" title="' . esc_attr(uaam_text('Зробити підпунктом пункту вище', 'Nest under previous item')) . '">↳ ' . esc_html(uaam_text('Підпункт', 'Nest')) . '</button>';
            echo '<button type="button" class="button-link uaam-reset-item" title="' . esc_attr(uaam_text('Повернути пункт на стандартне місце в меню WordPress', 'Return item to default WordPress menu position')) . '">' . esc_html(uaam_text('На місце', 'Reset position')) . '</button>';
            echo '<button type="button" class="button-link uaam-rename">' . esc_html(uaam_text('Перейменувати', 'Rename')) . '</button>';
            echo '<label class="uaam-hide-toggle"><input type="checkbox" class="uaam-hide-checkbox" ' . checked($hidden, true, false) . '> <span>' . esc_html($hidden ? uaam_text('Вимкнено', 'Disabled') : uaam_text('Вимкнути', 'Disable')) . '</span></label>';
            echo '<button type="button" class="button-link uaam-restore">' . esc_html(uaam_text('Увімкнути', 'Enable')) . '</button>';
        }
        echo '<span class="uaam-drag dashicons dashicons-move" aria-hidden="true"></span></div>';
        echo '<ul class="uaam-sort-list">';
        if ($has_children) uaam_render_nodes($node['children']);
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

function uaam_plugin_action_links($links) {
    $settings_url = admin_url('admin.php?page=' . UAAM_SLUG);
    $settings_link = '<a href="' . esc_url($settings_url) . '">' . esc_html(uaam_text('Налаштування', 'Settings')) . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(UAAM_FILE), 'uaam_plugin_action_links');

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
    $variants = uaam_user_variants();
    $active_variant = uaam_active_variant_id();
    $has_backup = !empty(uaam_last_backup_layout());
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
        </form>
      <?php endif; ?>

      <div class="uaam-variants-bar">
        <div class="uaam-variants-header">
          <strong><?php echo esc_html(uaam_text('Варіанти налаштувань меню', 'Saved menu variants')); ?></strong>
          <span class="description"><?php echo esc_html(uaam_text('Зберігайте різні конфігурації меню та перемикайтеся між ними в один клік.', 'Save different menu configurations and switch between them in one click.')); ?></span>
        </div>
        <div class="uaam-variants-controls">
          <select id="uaam-variant-select">
            <option value=""><?php echo esc_html(uaam_text('— Виберіть збережений варіант —', '— Choose saved variant —')); ?></option>
            <?php foreach ($variants as $vid => $v) : ?>
              <option value="<?php echo esc_attr($vid); ?>" <?php selected($active_variant, $vid); ?>>
                <?php echo esc_html($v['name'] ?? $vid); ?>
              </option>
            <?php endforeach; ?>
          </select>
          <button type="button" class="button" id="uaam-switch-variant"><?php echo esc_html(uaam_text('Перемкнути варіант', 'Switch variant')); ?></button>
          <button type="button" class="button" id="uaam-save-variant"><?php echo esc_html(uaam_text('+ Зберегти як варіант', '+ Save as variant')); ?></button>
          <button type="button" class="button" id="uaam-update-variant" <?php disabled($active_variant === '' || !isset($variants[$active_variant])); ?>><?php echo esc_html(uaam_text('Оновити поточний варіант', 'Update current variant')); ?></button>
          <button type="button" class="button-link-delete" id="uaam-delete-variant" <?php disabled($active_variant === '' || !isset($variants[$active_variant])); ?>><?php echo esc_html(uaam_text('Видалити варіант', 'Delete variant')); ?></button>
          <button type="button" class="button" id="uaam-rollback" <?php disabled(!$has_backup); ?>><?php echo esc_html(uaam_text('Відкотити до попереднього стану', 'Roll back to previous state')); ?></button>
        </div>
      </div>

      <p><?php echo esc_html(uaam_text('Перетягуйте пункти мишкою. Створюйте власні неактивні заголовки (наприклад, «ІГРИ») — при натисканні вони відкриваються акордеоном вниз, а при наведенні висуваються вправо.', 'Drag items to reorder or nest them. Create custom inactive headings (e.g. "GAMES") — clicking expands them as a downward accordion, while hovering flies out subitems to the right.')); ?></p>

      <div class="uaam-toolbar">
        <button type="button" class="button" id="uaam-add-group"><?php echo esc_html(uaam_text('+ Створити неактивний заголовок', '+ Add inactive heading')); ?></button>
        <button type="button" class="button" id="uaam-undo" disabled><?php echo esc_html(uaam_text('← Відкотити крок', '← Undo')); ?></button>
        <button type="button" class="button" id="uaam-redo" disabled><?php echo esc_html(uaam_text('Повторити →', 'Redo →')); ?></button>
        <button type="button" class="button" id="uaam-reset-default"><?php echo esc_html(uaam_text('Скинути до стандарту WP', 'Reset to WP default')); ?></button>
        <button type="button" class="button button-primary" id="uaam-save"><?php echo esc_html(uaam_text('Зберегти меню', 'Save menu')); ?></button>
        <span id="uaam-status" role="status"></span>
      </div>

      <div class="uaam-filter-row">
        <input type="search" id="uaam-search" class="regular-text" placeholder="<?php echo esc_attr(uaam_text('Пошук пункту меню…', 'Filter menu items…')); ?>">
        <button type="button" class="button uaam-filter-btn is-active" data-filter="all"><?php echo esc_html(uaam_text('Усі', 'All')); ?></button>
        <button type="button" class="button uaam-filter-btn" data-filter="active"><?php echo esc_html(uaam_text('Активні', 'Active')); ?></button>
        <button type="button" class="button uaam-filter-btn" data-filter="hidden"><?php echo esc_html(uaam_text('Вимкнені (без видалення)', 'Disabled (kept)')); ?></button>
      </div>

      <div class="uaam-live-setting">
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
          <input type="hidden" name="action" value="uaam_toggle_drag_mode">
          <?php wp_nonce_field('uaam_toggle_drag_mode'); ?>
          <?php $drag_mode = (bool) get_user_meta(get_current_user_id(), 'uaam_drag_mode', true); ?>
          <button type="submit" class="button <?php echo $drag_mode ? 'button-secondary' : 'button-primary'; ?>">
            <?php echo esc_html($drag_mode ? uaam_text('Вимкнути перетягування прямо в адмінменю', 'Turn off live drag mode in admin menu') : uaam_text('Увімкнути перетягування прямо в адмінменю', 'Enable live drag mode directly in admin menu')); ?>
          </button>
          <p class="description"><?php echo esc_html(uaam_text('Після увімкнення можна перетягувати пункти безпосередньо у лівій панелі WordPress, відкочувати кроки, вмикати приховані пункти та перемикати збережені варіанти.', 'When enabled, drag items directly inside the WordPress sidebar, undo steps, restore disabled items, and switch saved variants.')); ?></p>
        </form>
      </div>

      <div class="uaam-editor">
        <ul id="uaam-root" class="uaam-sort-list"><?php uaam_render_nodes($tree); ?></ul>
      </div>

      <?php if (class_exists('UAAM_Updater')) : ?>
        <div class="uaam-updater-bar">
          <div class="uaam-variants-header">
            <strong><?php echo esc_html(uaam_text('Оновлення плагіна через GitHub', 'GitHub plugin updates')); ?></strong>
            <span><?php echo esc_html(sprintf(uaam_text('Поточна версія: %s', 'Current version: %s'), UAAM_VERSION)); ?></span>
          </div>
          <div class="uaam-variants-controls">
            <label for="uaam-update-repo"><strong><?php echo esc_html(uaam_text('Репозиторій (owner/repo):', 'Repository (owner/repo):')); ?></strong></label>
            <input type="text" id="uaam-update-repo" class="regular-text" value="<?php echo esc_attr(UAAM_Updater::get_repository()); ?>" placeholder="portallcomua/UA-Admin-menu">
            <button type="button" class="button" id="uaam-save-repo"><?php echo esc_html(uaam_text('Зберегти репо', 'Save repo')); ?></button>
            <button type="button" class="button button-secondary" id="uaam-check-updates"><?php echo esc_html(uaam_text('Перевірити оновлення зараз', 'Check for updates now')); ?></button>
          </div>
          <div id="uaam-update-status" class="uaam-update-status"></div>
          <p class="description"><?php echo esc_html(uaam_text('Коли ви публікуєте новий Release (тег напр. v1.3.1) у вибраному GitHub-репозиторії, WordPress автоматично показує кнопку «Оновити зараз» на сторінці «Плагіни».', 'When you publish a new Release (e.g. tag v1.3.1) in the selected GitHub repository, WordPress automatically shows "Update Now" on the Plugins page.')); ?></p>
        </div>
      <?php endif; ?>
    </div>
    <?php
}

function uaam_render_pro_box() {
    $service_id = 0;
    $service_getter = '\\UAPM\\PayBox\\upb_service_id';
    $premium_check = '\\UAPM\\PayBox\\wcc_check_user_premium';
    $buy_button = '\\UAPM\\PayBox\\upb_buy_button';
    $frontend_class = '\\UAPM\\PayBox\\UPB_Frontend';
    if (function_exists($service_getter)) {
        $service_id = (int) call_user_func($service_getter, 'ua-admin-menu');
    }
    if (!$service_id) {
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
    } elseif (class_exists($frontend_class) && method_exists($frontend_class, 'need') && function_exists($buy_button)) {
        echo call_user_func($buy_button, $service_id, uaam_text('Купити PRO — $9.99', 'Buy PRO — $9.99'), 'uaam-pro-buy');
    } elseif (class_exists($frontend_class) && method_exists($frontend_class, 'require_assets')) {
        call_user_func(array($frontend_class, 'require_assets'));
        echo '<button type="button" class="upb-btn upb-btn--inline uaam-pro-buy" data-upb-buy="' . (int) $service_id . '">' . esc_html(uaam_text('Купити PRO — $9.99', 'Buy PRO — $9.99')) . '</button>';
    }
    echo '</div>';
}

function uaam_register_paybox_service() {
    $register = '\\UAPM\\PayBox\\upb_register_service';
    if (function_exists($register)) {
        call_user_func($register, 'ua-admin-menu', 'UA Admin Menu PRO', array(
            'service_type' => 'license',
            'description' => 'UA Admin Menu PRO — lifetime license for one website plus localhost.',
            'price' => '$9.99',
            'payment_mode' => 'both',
            'privat_konvert_term' => 9999,
            'privat_konvert_identity' => 'domain',
            'privat_konvert_enabled' => 1,
            'enabled' => 1
        ));
    }
}
add_action('plugins_loaded', 'uaam_register_paybox_service', 30);

function uaam_toggle_drag_mode() {
    if (!current_user_can('manage_options')) wp_die('Forbidden', '', array('response' => 403));
    check_admin_referer('uaam_toggle_drag_mode');
    $enabled = (bool) get_user_meta(get_current_user_id(), 'uaam_drag_mode', true);
    update_user_meta(get_current_user_id(), 'uaam_drag_mode', $enabled ? 0 : 1);
    wp_safe_redirect(admin_url('admin.php?page=' . UAAM_SLUG));
    exit;
}
add_action('admin_post_uaam_toggle_drag_mode', 'uaam_toggle_drag_mode');

function uaam_save_layout() {
    check_ajax_referer('uaam_save_layout', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'forbidden'), 403);
    if (!isset($_POST['layout'])) wp_send_json_error(array('message' => 'invalid_layout'), 400);

    $raw_input = wp_unslash($_POST['layout']);
    if (!is_string($raw_input)) wp_send_json_error(array('message' => 'invalid_layout'), 400);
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
        uaam_store_backup_snapshot(uaam_user_layout());
        update_user_meta(get_current_user_id(), 'uaam_menu_layout', $clean);
    }
    wp_send_json_success(array('message' => uaam_text('Меню збережено', 'Menu saved'), 'layout' => $clean));
}
add_action('wp_ajax_uaam_save_layout', 'uaam_save_layout');

function uaam_save_variant() {
    check_ajax_referer('uaam_save_layout', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'forbidden'), 403);
    $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    $variant_id = sanitize_key(wp_unslash($_POST['variant_id'] ?? ''));
    $raw_input = isset($_POST['layout']) ? wp_unslash($_POST['layout']) : '';
    $layout = is_string($raw_input) ? json_decode($raw_input, true) : null;
    if (!is_array($layout)) $layout = uaam_user_layout();
    $clean = uaam_sanitize_layout($layout, 0);

    $variants = uaam_user_variants();
    if ($variant_id === '' || !isset($variants[$variant_id])) {
        if ($name === '') wp_send_json_error(array('message' => 'empty_name'), 400);
        $variant_id = 'var_' . substr(md5($name . microtime(true)), 0, 10);
    } else {
        if ($name === '') $name = (string) ($variants[$variant_id]['name'] ?? $variant_id);
    }

    $variants[$variant_id] = array(
        'id' => $variant_id,
        'name' => $name,
        'updated_at' => current_time('mysql'),
        'layout' => $clean
    );
    update_user_meta(get_current_user_id(), 'uaam_menu_variants', $variants);
    update_user_meta(get_current_user_id(), 'uaam_active_variant', $variant_id);
    uaam_store_backup_snapshot(uaam_user_layout());
    update_user_meta(get_current_user_id(), 'uaam_menu_layout', $clean);

    wp_send_json_success(array('variant' => $variants[$variant_id], 'variants' => $variants));
}
add_action('wp_ajax_uaam_save_variant', 'uaam_save_variant');

function uaam_switch_variant() {
    check_ajax_referer('uaam_save_layout', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'forbidden'), 403);
    $variant_id = sanitize_key(wp_unslash($_POST['variant_id'] ?? ''));
    $variants = uaam_user_variants();
    if (!isset($variants[$variant_id]['layout'])) {
        wp_send_json_error(array('message' => 'not_found'), 404);
    }
    uaam_store_backup_snapshot(uaam_user_layout());
    $clean = uaam_sanitize_layout($variants[$variant_id]['layout'], 0);
    update_user_meta(get_current_user_id(), 'uaam_menu_layout', $clean);
    update_user_meta(get_current_user_id(), 'uaam_active_variant', $variant_id);
    wp_send_json_success(array('layout' => $clean, 'active_variant' => $variant_id));
}
add_action('wp_ajax_uaam_switch_variant', 'uaam_switch_variant');

function uaam_delete_variant() {
    check_ajax_referer('uaam_save_layout', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'forbidden'), 403);
    $variant_id = sanitize_key(wp_unslash($_POST['variant_id'] ?? ''));
    $variants = uaam_user_variants();
    unset($variants[$variant_id]);
    update_user_meta(get_current_user_id(), 'uaam_menu_variants', $variants);
    if (uaam_active_variant_id() === $variant_id) {
        update_user_meta(get_current_user_id(), 'uaam_active_variant', '');
    }
    wp_send_json_success(array('variants' => $variants));
}
add_action('wp_ajax_uaam_delete_variant', 'uaam_delete_variant');

function uaam_rollback_layout() {
    check_ajax_referer('uaam_save_layout', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'forbidden'), 403);
    $backup = uaam_last_backup_layout();
    if (!$backup) wp_send_json_error(array('message' => 'no_backup'), 404);
    $current = uaam_user_layout();
    update_user_meta(get_current_user_id(), 'uaam_menu_layout', $backup);
    if ($current) {
        update_user_meta(get_current_user_id(), 'uaam_last_backup_layout', $current);
    }
    wp_send_json_success(array('layout' => $backup));
}
add_action('wp_ajax_uaam_rollback_layout', 'uaam_rollback_layout');

function uaam_reset_layout() {
    check_ajax_referer('uaam_save_layout', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'forbidden'), 403);
    uaam_store_backup_snapshot(uaam_user_layout());
    delete_user_meta(get_current_user_id(), 'uaam_menu_layout');
    delete_user_meta(get_current_user_id(), 'uaam_active_variant');
    wp_send_json_success();
}
add_action('wp_ajax_uaam_reset_layout', 'uaam_reset_layout');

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
    $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value);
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
        $custom_raw = isset($node['custom_label']) && is_scalar($node['custom_label']) ? (string) $node['custom_label'] : '';
        $custom_label = sanitize_text_field($custom_raw);
        $icon = !empty($node['icon']) ? sanitize_html_class((string) $node['icon']) : '';
        if ($type === 'item' && $id === '') continue;
        if ($type === 'group' && $label === '') $label = uaam_text('Заголовок', 'Heading');
        if ($type === 'group' && ($id === '' || $id === 'group-new' || strpos($id, 'group-') !== 0)) {
            $id = 'group-' . wp_generate_uuid4();
        }
        $out[] = array(
            'id' => $id,
            'label' => $label,
            'custom_label' => $custom_label,
            'icon' => $icon,
            'type' => $type,
            'hidden' => ($type === 'item' && !empty($node['hidden'])) ? 1 : 0,
            'children' => uaam_sanitize_layout($node['children'] ?? array(), $depth + 1)
        );
    }
    return $out;
}

function uaam_enqueue_admin($hook) {
    // Top-level add_menu_page creates toplevel_page_{slug} hook!
    if ($hook !== 'toplevel_page_' . UAAM_SLUG && $hook !== 'settings_page_' . UAAM_SLUG) return;
    wp_enqueue_script('jquery-ui-sortable');
    wp_enqueue_style('dashicons');
    wp_register_script('uaam-admin', false, array('jquery', 'jquery-ui-sortable'), UAAM_VERSION, true);
    wp_enqueue_script('uaam-admin');
    $data = array(
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('uaam_save_layout'),
        'role' => (isset($_GET['uaam_edit_role']) ? sanitize_key(wp_unslash($_GET['uaam_edit_role'])) : ''),
        'defaultTree' => uaam_get_menu_tree(),
        'strings' => array(
            'group' => uaam_text('Введіть назву неактивного заголовка (напр. ІГРИ):', 'Enter inactive heading title (e.g. GAMES):'),
            'renamePrompt' => uaam_text('Нова назва пункту (залиште порожнім для стандартної):', 'New label (leave empty for default):'),
            'variantPrompt' => uaam_text('Назва варіанта налаштувань (напр. Ігровий сайт):', 'Variant name (e.g. Gaming setup):'),
            'confirmDeleteVariant' => uaam_text('Видалити вибраний варіант?', 'Delete selected variant?'),
            'confirmReset' => uaam_text('Скинути меню до стандартного вигляду WordPress?', 'Reset menu to WordPress defaults?'),
            'saved' => uaam_text('Меню збережено', 'Menu saved'),
            'saving' => uaam_text('Збереження…', 'Saving…'),
            'error' => uaam_text('Не вдалося зберегти', 'Could not save'),
            'save' => uaam_text('Зберегти меню', 'Save menu'),
            'delete' => uaam_text('Видалити', 'Delete'),
            'restore' => uaam_text('Увімкнути', 'Enable'),
            'disable' => uaam_text('Вимкнути', 'Disable'),
            'disabled' => uaam_text('Вимкнено', 'Disabled'),
            'rename' => uaam_text('Перейменувати', 'Rename'),
            'resetItem' => uaam_text('На місце', 'Reset position'),
            'nestItem' => uaam_text('Підпункт', 'Nest'),
            'unnestItem' => uaam_text('Вище', 'Out'),
            'parentLabel' => uaam_text('Батьківський пункт', 'Parent item'),
            'parentRoot' => uaam_text('↑ Корінь меню', '↑ Menu root'),
            'parentHeadingSuffix' => uaam_text(' (заголовок)', ' (heading)'),
            'expand' => uaam_text('Розгорнути підпункти', 'Expand submenu'),
            'collapse' => uaam_text('Згорнути підпункти', 'Collapse submenu'),
            'badge' => uaam_text('Неактивний заголовок · акордеон + виїзд вправо', 'Inactive heading · accordion + flyout')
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
      var origLabel=$li.attr('data-orig-label')||'';
      var customLabel=$li.attr('data-custom-label')||'';
      var shown=$li.children('.uaam-row').find('.uaam-item-label').first().text();
      if(type==='group'){origLabel=shown;customLabel='';}
      result.push({
        id:$li.attr('data-id')||'',
        type:type,
        hidden:$li.attr('data-hidden')==='1',
        label:origLabel||shown,
        custom_label:customLabel,
        icon:$li.attr('data-icon')||'',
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
    var group=node.type==='group', hidden=!group && !!node.hidden, children=node.children||[];
    var icon=node.icon||(group?'dashicons-category':'dashicons-menu');
    var displayLabel=(!group && node.custom_label)?node.custom_label:(node.label||'');
    var $li=$('<li class="uaam-sort-item"></li>').attr({
      'data-type':group?'group':'item',
      'data-id':node.id||'',
      'data-orig-label':node.label||'',
      'data-custom-label':node.custom_label||'',
      'data-icon':icon,
      'data-hidden':hidden?'1':'0'
    });
    if(group||children.length)$li.addClass('uaam-collapsed');
    if(hidden)$li.addClass('uaam-hidden-item');
    var $row=$('<div class="uaam-row"></div>');
    if(group||children.length){
      $row.append($('<button type="button" class="uaam-toggle" aria-expanded="false"></button>').attr('aria-label',UAAM.strings.expand).append('<span class="dashicons dashicons-arrow-right-alt2"></span>'));
    }
    $row.append('<span class="dashicons '+icon+' uaam-node-icon"></span>');
    var $label=group?$('<strong class="uaam-item-label"></strong>'):$('<span class="uaam-item-label"></span>');
    $label.text(displayLabel);
    $row.append($label);
    if(group){
      $row.append($('<span class="uaam-badge-inactive"></span>').text(UAAM.strings.badge));
      $row.append($('<select class="uaam-parent-select"></select>').attr('aria-label',UAAM.strings.parentLabel).attr('title',UAAM.strings.parentLabel));
      $row.append(makeButton('uaam-unnest','↖ '+UAAM.strings.unnestItem));
      $row.append(makeButton('uaam-indent','↳ '+UAAM.strings.nestItem));
      $row.append(makeButton('uaam-rename',UAAM.strings.rename));
      $row.append(makeButton('uaam-delete',UAAM.strings.delete));
    }else{
      $row.append($('<select class="uaam-parent-select"></select>').attr('aria-label',UAAM.strings.parentLabel).attr('title',UAAM.strings.parentLabel));
      $row.append(makeButton('uaam-unnest','↖ '+UAAM.strings.unnestItem));
      $row.append(makeButton('uaam-indent','↳ '+UAAM.strings.nestItem));
      $row.append(makeButton('uaam-reset-item',UAAM.strings.resetItem));
      $row.append(makeButton('uaam-rename',UAAM.strings.rename));
      var $hide=$('<label class="uaam-hide-toggle"><input type="checkbox" class="uaam-hide-checkbox"> <span></span></label>');
      $hide.find('input').prop('checked',hidden);
      $hide.find('span').text(hidden?UAAM.strings.disabled:UAAM.strings.disable);
      $row.append($hide);
      $row.append(makeButton('uaam-restore',UAAM.strings.restore));
    }
    $row.append('<span class="uaam-drag dashicons dashicons-move" aria-hidden="true"></span>');
    var $children=$('<ul class="uaam-sort-list"></ul>');
    children.forEach(function(child){$children.append(buildNode(child));});
    $li.append($row,$children);
    return $li;
  }
  function refreshParentSelects(){
    var opts=[];
    function walk($list,depth){
      $list.children('li.uaam-sort-item').each(function(){
        var $li=$(this), id=$li.attr('data-id')||'', type=$li.attr('data-type')||'item';
        var label=$li.children('.uaam-row').find('.uaam-item-label').first().text().trim();
        if(id)opts.push({id:id,label:label,type:type,depth:depth,el:this});
        walk($li.children('.uaam-sort-list'),depth+1);
      });
    }
    walk($('#uaam-root'),0);
    $('#uaam-root li.uaam-sort-item').each(function(){
      var li=this, $li=$(li), $sel=$li.children('.uaam-row').find('.uaam-parent-select');
      if(!$sel.length)return;
      var curParent=$li.parent().closest('li.uaam-sort-item').attr('data-id')||'';
      $sel.empty().append($('<option value=""></option>').text(UAAM.strings.parentRoot));
      opts.forEach(function(o){
        if(li===o.el || li.contains(o.el))return;
        var prefix='';
        for(var d=0;d<o.depth;d++)prefix+='\u00A0\u00A0';
        if(o.depth>0)prefix+='↳ ';
        var text=prefix+o.label+(o.type==='group'?UAAM.strings.parentHeadingSuffix:'');
        $sel.append($('<option></option>').val(o.id).text(text));
      });
      $sel.val(curParent);
    });
  }
  function rebuild(nodes){
    restoring=true;
    var $root=$('#uaam-root').empty();
    (nodes||[]).forEach(function(node){$root.append(buildNode(node));});
    initLists();
    refreshParentSelects();
    applyFilters();
    restoring=false;
    syncHistoryButtons();
  }
  function initLists(){
    $('.uaam-sort-list').each(function(){
      var $list=$(this);
      if($list.data('ui-sortable'))$list.sortable('destroy');
      $list.sortable({
        connectWith:'.uaam-sort-list',
        items:'> li.uaam-sort-item',
        handle:'.uaam-row',
        cancel:'.uaam-toggle,.uaam-parent-select,.uaam-indent,.uaam-unnest,.uaam-rename,.uaam-delete,.uaam-restore,.uaam-reset-item,.uaam-hide-toggle',
        placeholder:'uaam-placeholder',
        tolerance:'pointer',
        forcePlaceholderSize:true,
        dropOnEmpty:true,
        scroll:true,
        scrollSensitivity:55,
        scrollSpeed:18,
        revert:120,
        appendTo:'body',
        start:function(){
          $('body').addClass('uaam-dragging');
          $('.uaam-sort-list').each(function(){
            if($(this).data('ui-sortable'))$(this).sortable('refreshPositions');
          });
        },
        stop:function(e,ui){
          $('body').removeClass('uaam-dragging');
          if(ui&&ui.item)ui.item.css({position:'',top:'',left:'',zIndex:''});
          refreshParentSelects();
          remember();
        }
      }).disableSelection();
    });
  }
  function makeGroup(label){
    var id='group-'+(window.crypto&&crypto.randomUUID?crypto.randomUUID():Date.now()+'-'+Math.floor(Math.random()*100000));
    return buildNode({id:id,type:'group',label:label,custom_label:'',icon:'dashicons-category',children:[]});
  }
  function setHidden($li,hidden){
    $li.attr('data-hidden',hidden?'1':'0').toggleClass('uaam-hidden-item',hidden);
    $li.find('> .uaam-row .uaam-hide-checkbox').prop('checked',hidden);
    $li.find('> .uaam-row .uaam-hide-toggle span').text(hidden?UAAM.strings.disabled:UAAM.strings.disable);
  }
  function toggleItem($item){
    var $list=$item.children('.uaam-sort-list');
    if(!$list.children('.uaam-sort-item').length && $item.attr('data-type')!=='group')return;
    var collapsed=$item.hasClass('uaam-collapsed');
    $item.toggleClass('uaam-collapsed',!collapsed);
    $item.children('.uaam-row').find('.uaam-toggle').attr('aria-expanded',collapsed?'true':'false')
      .attr('aria-label',collapsed?UAAM.strings.collapse:UAAM.strings.expand)
      .find('.dashicons').toggleClass('dashicons-arrow-right-alt2',!collapsed).toggleClass('dashicons-arrow-down-alt2',collapsed);
  }
  function applyFilters(){
    var q=($('#uaam-search').val()||'').trim().toLowerCase();
    var mode=$('.uaam-filter-btn.is-active').attr('data-filter')||'all';
    $('#uaam-root li.uaam-sort-item').each(function(){
      var $li=$(this), isHidden=$li.attr('data-hidden')==='1';
      var text=$li.children('.uaam-row').find('.uaam-item-label').text().toLowerCase();
      var matchQ=!q||text.indexOf(q)!==-1;
      var matchM=(mode==='all')||(mode==='active'&&!isHidden)||(mode==='hidden'&&isHidden);
      $li.toggle(matchQ && matchM);
    });
  }
  $(function(){
    initLists();
    refreshParentSelects();
    history=[snapshot()];syncHistoryButtons();
    $('#uaam-add-group').on('click',function(){
      var label=window.prompt(UAAM.strings.group);if(!label||!label.trim())return;
      $('#uaam-root').prepend(makeGroup(label.trim()));initLists();refreshParentSelects();remember();
    });
    $(document).on('click','.uaam-toggle',function(e){e.preventDefault();e.stopPropagation();toggleItem($(this).closest('.uaam-sort-item'));});
    $(document).on('change','.uaam-parent-select',function(){
      var $li=$(this).closest('.uaam-sort-item'), targetId=$(this).val()||'';
      if(!targetId){
        $('#uaam-root').append($li);
      }else{
        var $target=$('#uaam-root li.uaam-sort-item').filter(function(){return $(this).attr('data-id')===targetId;}).first();
        if(!$target.length || $li[0]===$target[0] || $li[0].contains($target[0])){refreshParentSelects();return;}
        $target.removeClass('uaam-collapsed');
        $target.children('.uaam-sort-list').append($li);
      }
      initLists();refreshParentSelects();remember();
    });
    $(document).on('click','.uaam-indent',function(e){
      e.preventDefault();e.stopPropagation();
      var $li=$(this).closest('.uaam-sort-item'), $prev=$li.prev('.uaam-sort-item');
      if(!$prev.length)return;
      $prev.removeClass('uaam-collapsed');
      $prev.children('.uaam-sort-list').append($li);
      initLists();refreshParentSelects();remember();
    });
    $(document).on('click','.uaam-unnest',function(e){
      e.preventDefault();e.stopPropagation();
      var $li=$(this).closest('.uaam-sort-item'), $parent=$li.parent().closest('.uaam-sort-item');
      if(!$parent.length)return;
      $li.insertAfter($parent);
      initLists();refreshParentSelects();remember();
    });
    $(document).on('click','.uaam-row',function(e){
      if($(e.target).closest('.uaam-toggle,.uaam-parent-select,.uaam-indent,.uaam-unnest,.uaam-rename,.uaam-delete,.uaam-restore,.uaam-reset-item,.uaam-hide-toggle,.uaam-drag').length)return;
      toggleItem($(this).closest('.uaam-sort-item'));
    });
    $(document).on('click','.uaam-rename',function(){
      var $li=$(this).closest('.uaam-sort-item'),$label=$li.find('> .uaam-row .uaam-item-label').first();
      var isGroup=$li.attr('data-type')==='group';
      var val=window.prompt(isGroup?UAAM.strings.group:UAAM.strings.rename,$label.text());
      if(val===null)return;
      val=val.trim();
      if(isGroup){
        if(val){$label.text(val);$li.attr('data-orig-label',val);refreshParentSelects();remember();}
      }else{
        $li.attr('data-custom-label',val);
        $label.text(val||$li.attr('data-orig-label')||'');
        refreshParentSelects();
        remember();
      }
    });
    $(document).on('change','.uaam-hide-checkbox',function(){var $li=$(this).closest('.uaam-sort-item');setHidden($li,this.checked);remember();applyFilters();});
    $(document).on('click','.uaam-delete',function(){
      var $li=$(this).closest('.uaam-sort-item');
      if($li.attr('data-type')==='group'){
        $li.children('.uaam-sort-list').children('.uaam-sort-item').each(function(){$(this).insertBefore($li);});
        $li.remove();
        refreshParentSelects();
        remember();
      }
    });
    $(document).on('click','.uaam-restore',function(){
      var $li=$(this).closest('.uaam-sort-item');
      if($li.attr('data-type')!=='group'){setHidden($li,false);remember();applyFilters();}
    });
    function findDefaultLoc(list,targetId,parentId){
      var siblings=(list||[]).map(function(n){return n.id;});
      for(var i=0;i<(list||[]).length;i++){
        if(list[i].id===targetId)return {parentId:parentId,siblings:siblings,index:i};
        if(list[i].children&&list[i].children.length){
          var res=findDefaultLoc(list[i].children,targetId,list[i].id);
          if(res)return res;
        }
      }
      return null;
    }
    function resetSingleItemToDefault(nodes,targetId){
      var defLoc=findDefaultLoc(UAAM.defaultTree||[],targetId,null);
      if(!defLoc)return nodes;
      var removed=null;
      function strip(arr){
        var out=[];
        (arr||[]).forEach(function(item){
          if(item.id===targetId){removed=item;return;}
          item.children=strip(item.children||[]);
          out.push(item);
        });
        return out;
      }
      var clean=strip(JSON.parse(JSON.stringify(nodes)));
      if(!removed)return nodes;
      removed.hidden=false;
      removed.custom_label='';
      function placeIn(arr){
        var before=defLoc.siblings.slice(0,defLoc.index), after=defLoc.siblings.slice(defLoc.index+1);
        for(var b=before.length-1;b>=0;b--){
          for(var j=0;j<arr.length;j++){if(arr[j].id===before[b]){arr.splice(j+1,0,removed);return true;}}
        }
        for(var a=0;a<after.length;a++){
          for(var k=0;k<arr.length;k++){if(arr[k].id===after[a]){arr.splice(k,0,removed);return true;}}
        }
        arr.push(removed);return true;
      }
      if(!defLoc.parentId){placeIn(clean);return clean;}
      var placed=false;
      function walkParent(arr){
        (arr||[]).forEach(function(item){
          if(item.id===defLoc.parentId){placed=placeIn(item.children);return;}
          walkParent(item.children);
        });
      }
      walkParent(clean);
      if(!placed)placeIn(clean);
      return clean;
    }
    $(document).on('click','.uaam-reset-item',function(){
      var id=$(this).closest('.uaam-sort-item').attr('data-id');
      if(!id)return;
      var next=resetSingleItemToDefault(serialize($('#uaam-root')),id);
      rebuild(next);
      remember();
    });
    $('#uaam-search').on('input',applyFilters);
    $('.uaam-filter-btn').on('click',function(){
      $('.uaam-filter-btn').removeClass('is-active');
      $(this).addClass('is-active');
      applyFilters();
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
        if(r&&r.success){$('#uaam-status').text(UAAM.strings.saved);setTimeout(function(){window.location.reload();},700);}
        else $('#uaam-status').text(UAAM.strings.error);
      }).fail(function(){$('#uaam-status').text(UAAM.strings.error);}).always(function(){setTimeout(function(){$button.prop('disabled',false).text(UAAM.strings.save);},900);});
    });
    $('#uaam-save-variant').on('click',function(){
      var name=window.prompt(UAAM.strings.variantPrompt);if(!name||!name.trim())return;
      $.post(UAAM.ajax,{action:'uaam_save_variant',nonce:UAAM.nonce,name:name.trim(),layout:JSON.stringify(serialize($('#uaam-root')))},function(r){
        if(r&&r.success)window.location.reload();
      });
    });
    $('#uaam-update-variant').on('click',function(){
      var vid=$('#uaam-variant-select').val();if(!vid)return;
      $.post(UAAM.ajax,{action:'uaam_save_variant',nonce:UAAM.nonce,variant_id:vid,layout:JSON.stringify(serialize($('#uaam-root')))},function(r){
        if(r&&r.success){$('#uaam-status').text(UAAM.strings.saved);setTimeout(function(){window.location.reload();},500);}
      });
    });
    $('#uaam-switch-variant').on('click',function(){
      var vid=$('#uaam-variant-select').val();if(!vid)return;
      $.post(UAAM.ajax,{action:'uaam_switch_variant',nonce:UAAM.nonce,variant_id:vid},function(r){
        if(r&&r.success)window.location.reload();
      });
    });
    $('#uaam-delete-variant').on('click',function(){
      var vid=$('#uaam-variant-select').val();if(!vid||!window.confirm(UAAM.strings.confirmDeleteVariant))return;
      $.post(UAAM.ajax,{action:'uaam_delete_variant',nonce:UAAM.nonce,variant_id:vid},function(r){
        if(r&&r.success)window.location.reload();
      });
    });
    $('#uaam-rollback').on('click',function(){
      $.post(UAAM.ajax,{action:'uaam_rollback_layout',nonce:UAAM.nonce},function(r){
        if(r&&r.success)window.location.reload();
      });
    });
    $('#uaam-reset-default').on('click',function(){
      if(!window.confirm(UAAM.strings.confirmReset))return;
      $.post(UAAM.ajax,{action:'uaam_reset_layout',nonce:UAAM.nonce},function(r){
        if(r&&r.success)window.location.reload();
      });
    });
    $('#uaam-save-repo').on('click',function(){
      var $btn=$(this).prop('disabled',true);
      $.post(UAAM.ajax,{action:'uaam_save_update_repo',nonce:UAAM.nonce,repo:$('#uaam-update-repo').val()},function(r){
        if(r&&r.success){
          $('#uaam-update-repo').val(r.data.repo);
          $('#uaam-update-status').text('OK: '+r.data.repo);
        }else{
          $('#uaam-update-status').text((r&&r.data&&r.data.message)||UAAM.strings.error);
        }
      }).always(function(){$btn.prop('disabled',false);});
    });
    $('#uaam-check-updates').on('click',function(){
      var $btn=$(this).prop('disabled',true), $box=$('#uaam-update-status').text('...');
      $.post(UAAM.ajax,{action:'uaam_check_updates',nonce:UAAM.nonce},function(r){
        if(!r||!r.success){
          $box.text((r&&r.data&&r.data.message)||UAAM.strings.error);
          return;
        }
        $box.empty().append($('<span></span>').text(r.data.message+' '));
        if(r.data.has_update && r.data.upgrade_url){
          $box.append($('<a class="button button-primary" style="margin-left:6px"></a>').attr('href',r.data.upgrade_url).text('Оновити до '+r.data.latest_version));
        }
      }).fail(function(){$box.text(UAAM.strings.error);}).always(function(){$btn.prop('disabled',false);});
    });
  });
})(jQuery);
JS;
    wp_add_inline_script('uaam-admin', $js);

    $css = '.uaam-wrap{max-width:960px}.uaam-pro-card{display:flex;align-items:center;gap:14px;flex-wrap:wrap;background:#fff;border:1px solid #c3c4c7;padding:12px 14px;margin:14px 0;max-width:840px}.uaam-pro-active{font-weight:600;color:#16803c}.uaam-pro-buy{margin-left:auto}.uaam-layout-scope,.uaam-variants-bar,.uaam-updater-bar{max-width:840px;margin:14px 0;padding:12px 14px;background:#fff;border:1px solid #c3c4c7;border-radius:4px}.uaam-update-status{margin-top:8px;font-weight:600;color:#1d2327;display:flex;align-items:center;flex-wrap:wrap;gap:6px}.uaam-variants-header{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px}.uaam-variants-controls{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.uaam-variants-controls select{min-width:220px}.uaam-toolbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:16px 0 10px}.uaam-filter-row{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:12px}.uaam-filter-btn.is-active{background:#2271b1;color:#fff;border-color:#2271b1}.uaam-editor{max-width:840px}.uaam-sort-list{list-style:none;margin:0 0 0 22px;min-height:22px;padding:4px}.uaam-editor>#uaam-root{margin-left:0;background:#fff;border:1px solid #c3c4c7;padding:12px}.uaam-sort-item{margin:5px 0}.uaam-sort-item.uaam-collapsed>.uaam-sort-list{display:none}.uaam-sort-item[data-type=group]>.uaam-sort-list{display:block;min-height:26px;border:1px dashed #8cabc5;border-radius:3px;background:#fafcff}.uaam-sort-item[data-type=group].uaam-collapsed>.uaam-sort-list:not(:empty){display:none}.uaam-sort-item[data-type=group].uaam-collapsed>.uaam-sort-list:empty{display:block}body.uaam-dragging #uaam-root .uaam-sort-list{display:block!important;min-height:28px;border:1px dashed #8cabc5;border-radius:3px;background:#fafcff;margin-top:4px}.uaam-toggle{border:0;background:transparent;padding:0 2px;cursor:pointer;color:#50575e;display:inline-flex;align-items:center}.uaam-toggle .dashicons{font-size:18px;width:18px;height:18px}.uaam-row{display:flex;align-items:center;flex-wrap:wrap;gap:8px;min-height:38px;padding:5px 10px;background:#f6f7f7;border:1px solid #c3c4c7;border-radius:3px;cursor:move}.uaam-drag{cursor:move;color:#646970}.uaam-sort-item[data-type=group]>.uaam-row{background:#eaf3fb;border-color:#8cabc5}.uaam-badge-inactive{font-size:11px;color:#3c434a;margin-left:4px}.uaam-row .uaam-parent-select{margin-left:auto;max-width:170px;font-size:12px;min-height:28px}#uaam-root>.uaam-sort-item>.uaam-row>.uaam-unnest{display:none}#uaam-root .uaam-sort-item:first-child>.uaam-row>.uaam-indent{display:none}.uaam-hide-toggle{display:inline-flex;align-items:center;gap:4px;font-size:12px;color:#50575e;white-space:nowrap;cursor:pointer}.uaam-hide-toggle input{margin:0}.uaam-row .uaam-delete{color:#b32d2e}.uaam-row .uaam-restore{display:none;color:#2271b1;font-weight:600}.uaam-hidden-item>.uaam-row{opacity:.55;background:#f0f0f1}.uaam-hidden-item>.uaam-row .uaam-hide-toggle{display:none}.uaam-hidden-item>.uaam-row .uaam-restore{display:inline}.uaam-placeholder{height:40px;border:2px dashed #2271b1;background:#f0f6fc;margin:5px 0}#uaam-status{font-weight:600;color:#16803c}';
    wp_register_style('uaam-admin-style', false, array(), UAAM_VERSION);
    wp_enqueue_style('uaam-admin-style');
    wp_add_inline_style('uaam-admin-style', $css);
}
add_action('admin_enqueue_scripts', 'uaam_enqueue_admin');

function uaam_apply_user_layout() {
    if (!is_admin() || !is_user_logged_in()) return;
    $layout = uaam_user_layout();
    $active_role_layout = '';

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
    $clean = uaam_merge_layout_with_menu_tree($layout, $tree);
    $variants = uaam_user_variants();
    $variants_list = array();
    foreach ($variants as $vid => $v) {
        $variants_list[] = array('id' => $vid, 'name' => (string) ($v['name'] ?? $vid));
    }

    $data = array(
        'layout' => $clean,
        'variants' => $variants_list,
        'activeVariant' => uaam_active_variant_id(),
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('uaam_save_layout'),
        'role' => $active_role_layout,
        'dragMode' => $drag_mode ? 1 : 0,
        'strings' => array(
            'save' => uaam_text('Зберегти', 'Save'),
            'saving' => uaam_text('Збереження…', 'Saving…'),
            'saved' => uaam_text('Збережено', 'Saved'),
            'error' => uaam_text('Помилка', 'Error'),
            'off' => uaam_text('Вийти з режиму', 'Exit drag mode'),
            'group' => uaam_text('Назва неактивного заголовка (напр. ІГРИ):', 'Inactive heading title (e.g. GAMES):'),
            'rename' => uaam_text('Нова назва:', 'New title:'),
            'drag' => uaam_text('Перетягнути пункт', 'Drag menu item'),
            'createGroup' => uaam_text('+ Заголовок', '+ Heading'),
            'undo' => uaam_text('Назад', 'Undo'),
            'redo' => uaam_text('Вперед', 'Redo'),
            'delete' => uaam_text('Видалити заголовок', 'Delete heading'),
            'hide' => uaam_text('Вимкнути (приховати)', 'Disable (hide)'),
            'disabledList' => uaam_text('Вимкнені', 'Disabled'),
            'restore' => uaam_text('Увімкнути', 'Enable'),
            'nestItem' => uaam_text('Зробити підпунктом попереднього', 'Nest under previous item'),
            'unnestItem' => uaam_text('Винести на рівень вище', 'Move up one level'),
            'parentPrefix' => uaam_text('↳ Батько: ', '↳ Parent: '),
            'parentRoot' => uaam_text('↳ Батько: Корінь меню', '↳ Parent: Menu root'),
            'parentHeadingSuffix' => uaam_text(' (заголовок)', ' (heading)'),
            'switchVariant' => uaam_text('Варіанти меню', 'Menu variants')
        )
    );

    wp_register_script('uaam-reorder', false, array('jquery', 'jquery-ui-sortable'), UAAM_VERSION, true);
    wp_enqueue_script('uaam-reorder');
    wp_add_inline_script('uaam-reorder', 'window.UAAM_REORDER=' . wp_json_encode($data) . ';');

    // Accordion + right flyout styles for inactive custom headings (modeled after UA Project Manager).
    $sidebar_css = <<<'CSS'
#adminmenu li.uaam-custom-group > a.uaam-heading-link {
  display:flex !important;
  align-items:center !important;
  justify-content:space-between !important;
  gap:6px !important;
  cursor:pointer !important;
  background:#2c3338;
  color:#e6e8ea;
  font-weight:600;
  box-shadow:inset 3px 0 0 transparent;
  transition:background .14s ease,color .14s ease,box-shadow .14s ease;
}
#adminmenu li.uaam-custom-group > a.uaam-heading-link:hover,
#adminmenu li.uaam-custom-group > a.uaam-heading-link:focus {
  background:#384047;
  color:#fff;
}
#adminmenu li.uaam-custom-group.uaam-acc-open > a.uaam-heading-link {
  background:#323940;
  color:#fff;
  box-shadow:inset 3px 0 0 #2271b1;
}
#adminmenu li.uaam-custom-group.uaam-acc-has-current > a.uaam-heading-link {
  box-shadow:inset 3px 0 0 #72aee6;
  color:#fff;
}
#adminmenu li.uaam-custom-group .uaam-acc-meta {
  display:inline-flex;
  align-items:center;
  gap:5px;
  margin-left:auto;
  padding-right:6px;
  flex-shrink:0;
}
#adminmenu li.uaam-custom-group .uaam-acc-count {
  font-size:10px;
  font-weight:600;
  line-height:1;
  padding:2px 5px;
  border-radius:9px;
  background:rgba(255,255,255,.14);
  color:#c3c4c7;
}
#adminmenu li.uaam-custom-group.uaam-acc-open .uaam-acc-count {
  background:rgba(114,174,230,.24);
  color:#fff;
}
#adminmenu li.uaam-custom-group .uaam-acc-arrow {
  width:0;height:0;
  border-top:4px solid transparent;
  border-bottom:4px solid transparent;
  border-left:5px solid #a7aaad;
  transition:transform .15s ease,border-left-color .15s ease;
}
#adminmenu li.uaam-custom-group.uaam-acc-open .uaam-acc-arrow {
  transform:rotate(90deg);
  border-left-color:#fff;
}
/* Accordion downward expansion when clicked open */
body:not(.folded) #adminmenu li.uaam-custom-group.uaam-acc-open > ul.wp-submenu {
  display:block !important;
  position:static !important;
  top:auto !important;
  left:auto !important;
  width:auto !important;
  box-shadow:none !important;
  background:#23282d !important;
  padding:4px 0 6px !important;
  margin:0 !important;
}
body:not(.folded) #adminmenu li.uaam-custom-group.uaam-acc-open > ul.wp-submenu > li > a {
  padding-left:20px !important;
}
/* Hover flyout to the right when collapsed or folded */
#adminmenu li.uaam-custom-group:not(.uaam-acc-open) > ul.wp-submenu {
  display:none;
}
#adminmenu li.uaam-custom-group:not(.uaam-acc-open):hover > ul.wp-submenu,
#adminmenu li.uaam-custom-group:not(.uaam-acc-open):focus-within > ul.wp-submenu,
body.folded #adminmenu li.uaam-custom-group:hover > ul.wp-submenu {
  display:block !important;
  position:absolute !important;
  left:100% !important;
  top:0 !important;
  min-width:210px !important;
  background:#2c3338 !important;
  box-shadow:0 3px 10px rgba(0,0,0,.28) !important;
  z-index:9999 !important;
}
body.uaam-drag-mode #adminmenu li.uaam-custom-group > ul.wp-submenu {
  display:block !important;
  position:static !important;
}
CSS;
    wp_register_style('uaam-sidebar-style', false, array(), UAAM_VERSION);
    wp_enqueue_style('uaam-sidebar-style');
    wp_add_inline_style('uaam-sidebar-style', $sidebar_css);

    $js = <<<'JS'
(function($){
  var cfg=window.UAAM_REORDER||{}, liveMenu=null, liveHistory=[], liveFuture=[], restoring=false, menuItemsBySlug={}, renderedItems=[];
  var openStorageKey='uaam_open_groups_v1';

  function readOpenGroups(){
    try{var raw=window.localStorage.getItem(openStorageKey);return raw?JSON.parse(raw):{};}catch(e){return {};}
  }
  function writeOpenGroups(map){
    try{window.localStorage.setItem(openStorageKey,JSON.stringify(map));}catch(e){}
  }

  function normalizeSlugFromHref(href){
    if(!href)return '';
    var idx=href.indexOf('?page=');
    if(idx!==-1){
      var rest=href.slice(idx+6).split('&')[0];
      try{return decodeURIComponent(rest);}catch(e){return rest;}
    }
    return href;
  }

  function findItem(id,target){
    var root=document.getElementById('adminmenu');
    if(!root||!id)return null;
    var direct=document.getElementById(id);
    if(direct && root.contains(direct) && (!target||!direct.contains(target)) && renderedItems.indexOf(direct)===-1)return direct;
    var cached=menuItemsBySlug[id];
    if(cached && (!target||!cached.contains(target)) && renderedItems.indexOf(cached)===-1)return cached;
    var links=root.querySelectorAll('a');
    for(var i=0;i<links.length;i++){
      var href=links[i].getAttribute('href')||'';
      var norm=normalizeSlugFromHref(href);
      var candidate=links[i].closest('li');
      if((href===id || norm===id) && candidate && (!target||!candidate.contains(target)) && renderedItems.indexOf(candidate)===-1)return candidate;
    }
    return null;
  }

  function applyLabel(item, label){
    if(!item || !label)return;
    var nameEl=item.querySelector(':scope > a .wp-menu-name');
    if(nameEl){nameEl.textContent=label;return;}
    var a=item.querySelector(':scope > a');
    if(a && !a.children.length){a.textContent=label;}
  }

  var originalNodesCache=null;
  function render(nodes,target){
    var openMap=readOpenGroups();
    (nodes||[]).forEach(function(node){
      if(node.type==='item' && node.hidden)return;
      if(node.type==='group'){
        var gid=node.id||('group-'+Math.random());
        var visibleChildren=(node.children||[]).filter(function(c){return c.type==='group'||!c.hidden;});
        var li=document.createElement('li');
        li.className='wp-has-submenu menu-top uaam-custom-group';
        li.setAttribute('data-uaam-group',gid);
        li.setAttribute('data-uaam-id',gid);
        li.setAttribute('data-uaam-icon',node.icon||'dashicons-category');

        var a=document.createElement('a');
        a.href='#';
        a.className='wp-has-submenu wp-not-current-submenu uaam-heading-link';
        a.setAttribute('role','button');
        a.setAttribute('aria-expanded','false');

        var div=document.createElement('div');
        div.className='wp-menu-image dashicons-before '+(node.icon||'dashicons-category');
        var nameDiv=document.createElement('div');
        nameDiv.className='wp-menu-name';
        nameDiv.textContent=node.label||'';

        var meta=document.createElement('span');
        meta.className='uaam-acc-meta';
        var cnt=document.createElement('span');
        cnt.className='uaam-acc-count';
        cnt.textContent=String(visibleChildren.length);
        var arr=document.createElement('span');
        arr.className='uaam-acc-arrow';
        arr.setAttribute('aria-hidden','true');
        meta.appendChild(cnt);
        meta.appendChild(arr);

        a.appendChild(div);
        a.appendChild(nameDiv);
        a.appendChild(meta);
        li.appendChild(a);

        var ul=document.createElement('ul');
        ul.className='wp-submenu wp-submenu-wrap'+(visibleChildren.length?'':' uaam-drop-target');
        var title=document.createElement('li');
        title.className='wp-submenu-head';
        title.textContent=node.label||'';
        ul.appendChild(title);
        li.appendChild(ul);
        target.appendChild(li);

        render(node.children||[],ul);

        var hasCurrent=!!ul.querySelector('li.current, a.current');
        if(hasCurrent){li.classList.add('uaam-acc-has-current');}
        if(hasCurrent || openMap[gid]){
          li.classList.add('uaam-acc-open');
          a.setAttribute('aria-expanded','true');
        }
      }else{
        var item=findItem(node.id,target);
        if(item && !item.contains(target) && renderedItems.indexOf(item)===-1){
          renderedItems.push(item);
          item.style.display='';
          item.classList.remove('uaam-live-hidden');
          item.removeAttribute('data-uaam-hidden');
          item.setAttribute('data-uaam-id',node.id||'');
          item.setAttribute('data-orig-label',node.label||'');
          if(node.custom_label){
            item.setAttribute('data-custom-label',node.custom_label);
            applyLabel(item,node.custom_label);
          }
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

  function applyLayout(layoutOverride){
    var layout=layoutOverride||cfg.layout;
    if(!layout||!layout.length)return;
    var menu=document.getElementById('adminmenu');if(!menu)return;
    var original=Array.prototype.slice.call(menu.children),used={},hidden={};
    menuItemsBySlug={};renderedItems=[];
    Array.prototype.slice.call(menu.querySelectorAll('li[id]')).forEach(function(li){
      if(li.id)menuItemsBySlug[li.id]=li;
    });
    Array.prototype.slice.call(menu.querySelectorAll('ul.wp-submenu a')).forEach(function(anchor){
      var href=anchor.getAttribute('href')||'';
      var item=anchor.closest('li');
      if(href&&item){
        menuItemsBySlug[href]=item;
        var norm=normalizeSlugFromHref(href);
        if(norm && !menuItemsBySlug[norm])menuItemsBySlug[norm]=item;
      }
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
    markHidden(layout);
    var root=document.createElement('ul');root.id='adminmenu';
    render(layout,root);
    renderedItems.forEach(function(item){if(item&&item.id)used[item.id]=true;});
    original.forEach(function(li){
      if(!used[li.id]&&!hidden[li.id]&&!li.classList.contains('wp-menu-separator')&&!li.classList.contains('uaam-custom-group'))root.appendChild(li);
    });
    menu.parentNode.replaceChild(root,menu);
    liveMenu=root;
  }

  function bindAccordion(){
    $(document).off('click.uaamAcc').on('click.uaamAcc','#adminmenu li.uaam-custom-group > a.uaam-heading-link',function(e){
      if(e.ctrlKey||e.metaKey||e.shiftKey||e.button===1)return;
      e.preventDefault();
      e.stopPropagation();
      var li=this.closest('li.uaam-custom-group');
      if(!li)return;
      var gid=li.getAttribute('data-uaam-group')||'';
      var open=!li.classList.contains('uaam-acc-open');
      li.classList.toggle('uaam-acc-open',open);
      this.setAttribute('aria-expanded',open?'true':'false');
      var map=readOpenGroups();
      if(open)map[gid]=1;else delete map[gid];
      writeOpenGroups(map);
    });
  }

  function listItems($list){
    return $list.children('li').filter(function(){
      return !this.classList.contains('wp-menu-separator')&&!this.classList.contains('wp-submenu-head');
    });
  }

  function serializeList(list){
    var result=[];
    listItems($(list)).each(function(){
      var li=this,group=li.classList.contains('uaam-custom-group'),sub=li.querySelector(':scope > ul.wp-submenu');
      var anchor=li.querySelector(':scope > a'),label='';
      if(group)label=(li.querySelector(':scope > a .wp-menu-name')||{}).textContent||'';
      else label=(li.querySelector(':scope > a .wp-menu-name')||(anchor?anchor:null)||{}).textContent||'';
      var id=li.getAttribute('data-uaam-id')||(group?(li.getAttribute('data-uaam-group')||'group-new'):(li.id||normalizeSlugFromHref(anchor?(anchor.getAttribute('href')||''):'')));
      if(!id)return;
      result.push({
        id:id,
        type:group?'group':'item',
        label:li.getAttribute('data-orig-label')||label.trim(),
        custom_label:li.getAttribute('data-custom-label')||'',
        icon:li.getAttribute('data-uaam-icon')||'',
        hidden:li.getAttribute('data-uaam-hidden')==='1'||li.classList.contains('uaam-live-hidden'),
        children:sub?serializeList(sub):[]
      });
    });
    return result;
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
          var orphaned=preserveHidden([],oldNode.children);
          orphaned.forEach(function(child){
            if(!current[child.id]){nodes.push(child);current[child.id]=child;}
          });
        }
      }
    });
    return nodes;
  }

  function livePayload(){return preserveHidden(serializeList(liveMenu),cfg.layout||[]);}
  function snapshot(){return JSON.stringify(livePayload());}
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
  function addHandles(){
    $('#adminmenu a').each(function(){
      if(this.closest('.wp-submenu-head'))return;
      if(!this.querySelector('.uaam-live-handle')){
        this.style.position='relative';
        this.style.paddingRight='34px';
        var grip=document.createElement('span');grip.className='uaam-live-handle dashicons dashicons-move';
        grip.setAttribute('title',cfg.strings.drag||'Drag');grip.setAttribute('aria-hidden','true');
        grip.addEventListener('click',function(event){event.preventDefault();event.stopPropagation();});
        this.appendChild(grip);
      }
    });
  }
  function addLiveActions(){
    $('#adminmenu li').each(function(){
      var li=this;
      if(li.classList.contains('wp-menu-separator')||li.classList.contains('wp-submenu-head'))return;
      if(!li.querySelector(':scope > .uaam-live-actions')){
        var actions=document.createElement('div');actions.className='uaam-live-actions';
        var unnest=document.createElement('button');unnest.type='button';unnest.className='uaam-live-unnest';unnest.textContent='↖';
        unnest.setAttribute('title',cfg.strings.unnestItem||'Out');actions.appendChild(unnest);
        var nest=document.createElement('button');nest.type='button';nest.className='uaam-live-indent';nest.textContent='↳';
        nest.setAttribute('title',cfg.strings.nestItem||'Nest');actions.appendChild(nest);
        if(li.classList.contains('uaam-custom-group')){
          var rename=document.createElement('button');rename.type='button';rename.className='uaam-live-rename';rename.textContent='✎';
          rename.setAttribute('title',cfg.strings.rename||'Rename');actions.appendChild(rename);
          var remove=document.createElement('button');remove.type='button';remove.className='uaam-live-delete-group';remove.textContent='×';
          remove.setAttribute('title',cfg.strings.delete||'Delete');actions.appendChild(remove);
        }else{
          var hide=document.createElement('button');hide.type='button';hide.className='uaam-live-hide';hide.textContent='×';
          hide.setAttribute('title',cfg.strings.hide||'Hide');actions.appendChild(hide);
        }
        li.appendChild(actions);
      }
      if(!li.querySelector(':scope > .uaam-live-parent-wrap')){
        var wrap=document.createElement('div');wrap.className='uaam-live-parent-wrap';
        var sel=document.createElement('select');sel.className='uaam-live-parent';
        wrap.appendChild(sel);
        var sub=li.querySelector(':scope > ul.wp-submenu');
        if(sub)li.insertBefore(wrap,sub);else li.appendChild(wrap);
      }
    });
  }
  function liveNodeId(li){
    if(!li)return '';
    var anchor=li.querySelector(':scope > a');
    return li.getAttribute('data-uaam-id')||(li.classList.contains('uaam-custom-group')?(li.getAttribute('data-uaam-group')||''):(li.id||normalizeSlugFromHref(anchor?(anchor.getAttribute('href')||''):'')));
  }
  function liveNodeLabel(li){
    var name=li.querySelector(':scope > a .wp-menu-name')||li.querySelector(':scope > a');
    return name?name.textContent.trim():'';
  }
  function refreshLiveParentSelects(){
    if(!liveMenu)return;
    var opts=[];
    function walk(list,depth){
      listItems($(list)).each(function(){
        var li=this;
        if(li.classList.contains('uaam-live-hidden')||li.getAttribute('data-uaam-hidden')==='1')return;
        var id=liveNodeId(li);
        if(id)opts.push({id:id,label:liveNodeLabel(li)||id,group:li.classList.contains('uaam-custom-group'),depth:depth,el:li});
        var sub=li.querySelector(':scope > ul.wp-submenu');
        if(sub)walk(sub,depth+1);
      });
    }
    walk(liveMenu,0);
    $('#adminmenu li').each(function(){
      var li=this, sel=li.querySelector(':scope > .uaam-live-parent-wrap > .uaam-live-parent');
      if(!sel)return;
      var parentUl=li.parentNode, parentLi=parentUl&&parentUl.id!=='adminmenu'?parentUl.closest('li'):null;
      var curParent=parentLi?liveNodeId(parentLi):'';
      sel.innerHTML='';
      var rootOpt=document.createElement('option');rootOpt.value='';rootOpt.textContent=cfg.strings.parentRoot||'Root';sel.appendChild(rootOpt);
      opts.forEach(function(o){
        if(li===o.el||li.contains(o.el))return;
        var opt=document.createElement('option');opt.value=o.id;
        var prefix='';
        for(var d=0;d<o.depth;d++)prefix+='\u00A0\u00A0';
        opt.textContent=prefix+(cfg.strings.parentPrefix||'↳ ')+o.label+(o.group?(cfg.strings.parentHeadingSuffix||' (group)'):'');
        sel.appendChild(opt);
      });
      sel.value=curParent;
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
      }
    });
    $('#adminmenu li.uaam-custom-group').each(function(){
      var cnt=listItems($(this).children('ul.wp-submenu')).length;
      var badge=this.querySelector(':scope > a .uaam-acc-count');
      if(badge)badge.textContent=String(cnt);
    });
  }
  function initSortables(){
    $('#adminmenu, #adminmenu .wp-submenu').each(function(){
      var $list=$(this);
      if($list.data('ui-sortable'))$list.sortable('destroy');
      $list.sortable({
        connectWith:'#adminmenu, #adminmenu .wp-submenu',
        items:'> li:not(.wp-menu-separator):not(.wp-submenu-head)',
        handle:'.uaam-live-handle',cancel:'.wp-submenu-head,.uaam-live-actions,.uaam-live-parent-wrap,.uaam-live-parent',
        tolerance:'pointer',placeholder:'uaam-live-placeholder',forcePlaceholderSize:true,dropOnEmpty:true,
        start:function(){
          $('body').addClass('uaam-dragging');
          $('#adminmenu, #adminmenu .wp-submenu').each(function(){
            if($(this).data('ui-sortable'))$(this).sortable('refreshPositions');
          });
        },
        stop:function(e,ui){
          if(ui&&ui.item)ui.item.css({position:'',top:'',left:'',zIndex:''});
          $('body').removeClass('uaam-dragging');
          finalizeDropLists();addHandles();addLiveActions();initSortables();refreshLiveParentSelects();remember();
        }
      }).disableSelection();
    });
  }
  function saveLayout($button){
    var payload=livePayload();
    $button.prop('disabled',true).text(cfg.strings.saving);
    $.post(cfg.ajax,{action:'uaam_save_layout',nonce:cfg.nonce,role:cfg.role||'',layout:JSON.stringify(payload)},function(r){
      if(r&&r.success){cfg.layout=payload;liveHistory=[snapshot()];liveFuture=[];syncHistory();$button.text(cfg.strings.saved);}
      else $button.text(cfg.strings.error);
    }).fail(function(){$button.text(cfg.strings.error);}).always(function(){setTimeout(function(){$button.prop('disabled',false).text(cfg.strings.save);},1200);});
  }
  function addGroup(){
    var label=window.prompt(cfg.strings.group||'Heading:');if(!label||!label.trim())return;
    var gid='group-'+Date.now()+'-'+Math.floor(Math.random()*100000);
    var li=document.createElement('li');li.className='wp-has-submenu menu-top uaam-custom-group uaam-acc-open';
    li.setAttribute('data-uaam-group',gid);li.setAttribute('data-uaam-id',gid);
    var a=document.createElement('a');a.href='#';a.className='wp-has-submenu wp-not-current-submenu uaam-heading-link';
    var icon=document.createElement('div');icon.className='wp-menu-image dashicons-before dashicons-category';
    var name=document.createElement('div');name.className='wp-menu-name';name.textContent=label.trim();
    var meta=document.createElement('span');meta.className='uaam-acc-meta';
    meta.innerHTML='<span class="uaam-acc-count">0</span><span class="uaam-acc-arrow"></span>';
    a.appendChild(icon);a.appendChild(name);a.appendChild(meta);li.appendChild(a);
    var ul=document.createElement('ul');ul.className='wp-submenu wp-submenu-wrap uaam-drop-target';
    var head=document.createElement('li');head.className='wp-submenu-head';head.textContent=label.trim();ul.appendChild(head);
    li.appendChild(ul);liveMenu.insertBefore(li,liveMenu.firstChild);
    addHandles();addLiveActions();initSortables();refreshLiveParentSelects();remember();
  }
  function restoreLiveJson(nodes){
    restoring=true;
    applyLayout(nodes);
    ensureDropLists();addHandles();addLiveActions();initSortables();refreshLiveParentSelects();
    restoring=false;
    syncHistory();
  }
  function initLiveDrag(){
    liveMenu=document.getElementById('adminmenu');if(!liveMenu||!$.fn.sortable)return;
    $('body').addClass('uaam-drag-mode');
    ensureDropLists();addHandles();addLiveActions();initSortables();refreshLiveParentSelects();
    var oldBar=document.getElementById('uaam-live-bar');if(oldBar)oldBar.remove();
    var bar=document.createElement('div');bar.id='uaam-live-bar';
    var msg=document.createElement('strong');msg.textContent='UA Admin Menu';
    var add=document.createElement('button');add.type='button';add.className='button';add.textContent=cfg.strings.createGroup;
    var undo=document.createElement('button');undo.type='button';undo.id='uaam-live-undo';undo.className='button';undo.textContent='↶';undo.title=cfg.strings.undo;undo.disabled=true;
    var redo=document.createElement('button');redo.type='button';redo.id='uaam-live-redo';redo.className='button';redo.textContent='↷';redo.title=cfg.strings.redo;redo.disabled=true;
    var save=document.createElement('button');save.type='button';save.className='button button-primary';save.textContent=cfg.strings.save;
    var off=document.createElement('button');off.type='button';off.className='button';off.textContent=cfg.strings.off;

    add.addEventListener('click',addGroup);
    undo.addEventListener('click',function(){if(liveHistory.length<2)return;liveFuture.push(liveHistory.pop());restoreLiveJson(JSON.parse(liveHistory[liveHistory.length-1]));});
    redo.addEventListener('click',function(){if(!liveFuture.length)return;var next=liveFuture.pop();liveHistory.push(next);restoreLiveJson(JSON.parse(next));});
    save.addEventListener('click',function(){saveLayout($(save));});
    off.addEventListener('click',function(){$.post(cfg.ajax,{action:'uaam_set_drag_mode',nonce:cfg.nonce,enabled:0},function(r){if(r&&r.success)window.location.reload();});});

    bar.appendChild(msg);bar.appendChild(add);bar.appendChild(undo);bar.appendChild(redo);
    if(cfg.variants&&cfg.variants.length){
      var sel=document.createElement('select');sel.id='uaam-live-variant';
      var opt0=document.createElement('option');opt0.value='';opt0.textContent=cfg.strings.switchVariant;sel.appendChild(opt0);
      cfg.variants.forEach(function(v){var o=document.createElement('option');o.value=v.id;o.textContent=v.name;if(v.id===cfg.activeVariant)o.selected=true;sel.appendChild(o);});
      sel.addEventListener('change',function(){if(!this.value)return;$.post(cfg.ajax,{action:'uaam_switch_variant',nonce:cfg.nonce,variant_id:this.value},function(r){if(r&&r.success)window.location.reload();});});
      bar.appendChild(sel);
    }
    bar.appendChild(save);bar.appendChild(off);document.body.appendChild(bar);

    $(document).off('change.uaamLiveParent').on('change.uaamLiveParent','.uaam-live-parent',function(e){
      e.stopPropagation();
      var li=this.closest('li'), targetId=this.value||'';
      if(!targetId){
        liveMenu.appendChild(li);
      }else{
        var targetLi=null;
        $('#adminmenu li').each(function(){if(liveNodeId(this)===targetId&&!targetLi)targetLi=this;});
        if(!targetLi||li===targetLi||li.contains(targetLi)){refreshLiveParentSelects();return;}
        ensureDropLists();
        if(targetLi.classList.contains('uaam-custom-group'))targetLi.classList.add('uaam-acc-open');
        var targetUl=targetLi.querySelector(':scope > ul.wp-submenu');
        if(targetUl)targetUl.appendChild(li);
      }
      finalizeDropLists();addHandles();addLiveActions();initSortables();refreshLiveParentSelects();remember();
    });

    $(document).off('click.uaamLive').on('click.uaamLive','.uaam-live-indent',function(e){
      e.preventDefault();e.stopPropagation();
      var li=this.closest('li'), prev=li.previousElementSibling;
      while(prev && (prev.classList.contains('wp-menu-separator')||prev.classList.contains('wp-submenu-head')))prev=prev.previousElementSibling;
      if(!prev)return;
      ensureDropLists();
      var targetUl=prev.querySelector(':scope > ul.wp-submenu');
      if(targetUl){targetUl.appendChild(li);finalizeDropLists();addHandles();addLiveActions();initSortables();refreshLiveParentSelects();remember();}
    }).on('click.uaamLive','.uaam-live-unnest',function(e){
      e.preventDefault();e.stopPropagation();
      var li=this.closest('li'), parentUl=li.parentNode, parentLi=parentUl?parentUl.closest('li'):null;
      if(!parentLi || !parentLi.parentNode)return;
      parentLi.parentNode.insertBefore(li,parentLi.nextSibling);
      finalizeDropLists();addHandles();addLiveActions();initSortables();refreshLiveParentSelects();remember();
    }).on('click.uaamLive','.uaam-live-rename',function(e){
      e.preventDefault();e.stopPropagation();var li=this.closest('li'),name=li.querySelector(':scope > a .wp-menu-name');
      var value=window.prompt(cfg.strings.rename,name?name.textContent:'');if(value&&value.trim()){if(name)name.textContent=value.trim();var head=li.querySelector(':scope > ul .wp-submenu-head');if(head)head.textContent=value.trim();refreshLiveParentSelects();remember();}
    }).on('click.uaamLive','.uaam-live-delete-group',function(e){
      e.preventDefault();e.stopPropagation();var li=this.closest('li'),parent=li.parentNode,sub=li.querySelector(':scope > ul.wp-submenu');
      if(sub){listItems($(sub)).each(function(){parent.insertBefore(this,li);});}li.remove();refreshLiveParentSelects();remember();
    }).on('click.uaamLive','.uaam-live-hide',function(e){
      e.preventDefault();e.stopPropagation();var li=this.closest('li');li.setAttribute('data-uaam-hidden','1');li.classList.add('uaam-live-hidden');li.style.display='none';refreshLiveParentSelects();remember();
    });

    var style=document.createElement('style');style.id='uaam-live-style';
    style.textContent='body.uaam-drag-mode #adminmenu li > ul.wp-submenu{position:relative!important;left:auto!important;top:auto!important;width:auto!important;margin-left:12px!important}body.uaam-dragging #adminmenu ul.wp-submenu{display:block!important;min-height:28px!important;border:1px dashed #72aee6!important;background:rgba(114,174,230,.12)!important}#adminmenu .uaam-live-handle{position:absolute;right:5px;top:16px;transform:translateY(-50%);z-index:100000;display:inline-flex;align-items:center;justify-content:center;cursor:move;opacity:.95;width:22px;height:22px}#adminmenu li{position:relative}#adminmenu .uaam-live-actions{display:none;position:absolute;right:28px;top:4px;z-index:99999;gap:3px}#adminmenu li:hover>.uaam-live-actions,#adminmenu li:focus-within>.uaam-live-actions{display:flex}#adminmenu .uaam-live-actions button{border:0;border-radius:3px;background:#1d2327;color:#fff;cursor:pointer;padding:1px 5px;font-size:12px;line-height:20px}#adminmenu .uaam-live-actions button:hover{background:#2271b1}#adminmenu .uaam-live-actions button.uaam-live-hide:hover,#adminmenu .uaam-live-actions button.uaam-live-delete-group:hover{background:#b32d2e}#adminmenu .uaam-live-parent-wrap{padding:2px 8px 6px}#adminmenu .uaam-live-parent{width:100%;max-width:100%;background:#161b1e;color:#dcdcde;border:1px solid rgba(255,255,255,.15);border-radius:3px;font-size:11px;padding:2px 4px;min-height:24px}#adminmenu .uaam-live-hidden{display:none!important}#uaam-live-bar{position:fixed;z-index:999999;bottom:18px;right:22px;background:#1d2327;color:#fff;padding:10px 14px;border-radius:6px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;max-width:94vw;box-shadow:0 4px 18px rgba(0,0,0,.35)}#uaam-live-bar .button{margin:0}';
    document.head.appendChild(style);
    liveHistory=[snapshot()];liveFuture=[];syncHistory();
  }

  $(function(){
    applyLayout();
    bindAccordion();
    if(cfg.dragMode)initLiveDrag();
  });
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
            'custom_label' => $n['custom_label'] ?? '',
            'icon' => $n['icon'] ?? '',
            'hidden' => ($type === 'item' && !empty($n['hidden'])) ? 1 : 0,
            'children' => $children
        );
    }
    return $out;
}
