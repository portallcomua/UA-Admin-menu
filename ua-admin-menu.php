<?php
/**
 * Plugin Name: UA Admin Menu
 * Description: Просте перетягування пунктів адміністративного меню WordPress та створення власних груп.
 * Version: 1.0.1
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * Text Domain: ua-admin-menu
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;

define('UAAM_VERSION', '1.0.1');
define('UAAM_FILE', __FILE__);
define('UAAM_DIR', plugin_dir_path(__FILE__));
define('UAAM_SLUG', 'ua-admin-menu');

function uaam_text($uk, $en) {
    return (determine_locale() === 'uk' || strpos(determine_locale(), 'uk_') === 0) ? $uk : $en;
}

function uaam_user_layout() {
    $layout = get_user_meta(get_current_user_id(), 'uaam_menu_layout', true);
    return is_array($layout) ? $layout : array();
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
        $has_children = !empty($node['children']) && is_array($node['children']);
        echo '<li class="uaam-sort-item' . ($has_children ? ' uaam-collapsed' : '') . '" data-type="' . esc_attr($type) . '" data-id="' . esc_attr($id) . '">';
        echo '<div class="uaam-row">';
        if ($has_children) {
            echo '<button type="button" class="uaam-toggle" aria-expanded="false" aria-label="' . esc_attr(uaam_text('Розгорнути підпункти', 'Expand submenu')) . '"><span class="dashicons dashicons-arrow-right-alt2"></span></button>';
        }
        if ($type === 'group') {
            echo '<span class="dashicons dashicons-category"></span><strong>' . esc_html($label) . '</strong>';
            echo '<button type="button" class="button-link uaam-rename">' . esc_html(uaam_text('Перейменувати', 'Rename')) . '</button>';
        } else {
            echo '<span class="dashicons dashicons-menu"></span><span>' . esc_html($label) . '</span>';
        }
        echo '<span class="uaam-drag dashicons dashicons-move" aria-hidden="true"></span></div>';
        echo '<ul class="uaam-sort-list">';
        if (!empty($node['children']) && is_array($node['children'])) uaam_render_nodes($node['children']);
        echo '</ul></li>';
    }
}

function uaam_admin_menu() {
    add_options_page(
        uaam_text('UA Admin Menu', 'UA Admin Menu'),
        uaam_text('UA Admin Menu', 'UA Admin Menu'),
        'manage_options',
        UAAM_SLUG,
        'uaam_settings_page'
    );
}
add_action('admin_menu', 'uaam_admin_menu', 9999);


function uaam_settings_page() {
    if (!current_user_can('manage_options')) return;
    $tree = uaam_user_layout();
    if (!$tree) $tree = uaam_get_menu_tree();
    ?>
    <div class="wrap uaam-wrap">
      <h1>UA Admin Menu</h1>
      <p><?php echo esc_html(uaam_text('Перетягуйте пункти мишкою. Перетягніть пункт у заголовок, щоб зробити його підпунктом. Зміни застосовуються лише до вашого облікового запису.', 'Drag items to reorder them. Drop an item into a heading to make it a submenu item. Changes apply only to your user account.')); ?></p>
      <div class="uaam-toolbar">
        <button type="button" class="button" id="uaam-add-group"><?php echo esc_html(uaam_text('+ Створити заголовок', '+ Add heading')); ?></button>
        <button type="button" class="button button-primary" id="uaam-save"><?php echo esc_html(uaam_text('Зберегти', 'Save')); ?></button>
        <span id="uaam-status" role="status"></span>
      </div>
      <div class="uaam-editor">
        <ul id="uaam-root" class="uaam-sort-list"><?php uaam_render_nodes($tree); ?></ul>
      </div>
      <hr>
      <h2><?php echo esc_html(uaam_text('Оплата через UA Project Manager', 'Payments via UA Project Manager')); ?></h2>
      <p><?php echo esc_html(uaam_text('Налаштування Freemius та Pay Box знаходяться в UA Project Manager → Оплати: послуги. UA Admin Menu автоматично реєструє там свою послугу.', 'Configure Freemius and Pay Box in UA Project Manager → Payments: Services. UA Admin Menu automatically registers its service there.')); ?></p>
    </div>
    <?php
}


function uaam_register_paybox_service() {
    $register = '\\UAPM\\PayBox\\upb_register_service';
    if (function_exists($register)) {
        call_user_func($register, 'ua-admin-menu', 'UA Admin Menu', array(
            'service_type' => 'license',
            'description' => 'PRO license for UA Admin Menu WordPress plugin.',
            'enabled' => 0
        ));
        return;
    }
    if (function_exists('upb_register_service')) {
        upb_register_service('ua-admin-menu', 'UA Admin Menu', array(
            'service_type' => 'license',
            'description' => 'PRO license for UA Admin Menu WordPress plugin.',
            'enabled' => 0
        ));
    }
}
add_action('plugins_loaded', 'uaam_register_paybox_service', 30);

function uaam_save_layout() {
    check_ajax_referer('uaam_save_layout', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(array('message' => 'forbidden'), 403);
    $raw = isset($_POST['layout']) ? wp_unslash($_POST['layout']) : '';
    $layout = json_decode($raw, true);
    if (!is_array($layout)) wp_send_json_error(array('message' => 'invalid_layout'), 400);
    $clean = uaam_sanitize_layout($layout, 0);
    update_user_meta(get_current_user_id(), 'uaam_menu_layout', $clean);
    wp_send_json_success(array('message' => uaam_text('Збережено', 'Saved')));
}
add_action('wp_ajax_uaam_save_layout', 'uaam_save_layout');

function uaam_sanitize_layout($nodes, $depth) {
    if ($depth > 3 || !is_array($nodes)) return array();
    $out = array();
    foreach (array_slice($nodes, 0, 150) as $node) {
        if (!is_array($node)) continue;
        $type = (($node['type'] ?? '') === 'group') ? 'group' : 'item';
        $id = sanitize_text_field($node['id'] ?? '');
        $label = sanitize_text_field($node['label'] ?? '');
        if ($type === 'item' && $id === '') continue;
        if ($type === 'group' && $label === '') $label = uaam_text('Група', 'Group');
        $out[] = array(
            'id' => $type === 'group' ? 'group-' . wp_generate_uuid4() : $id,
            'label' => $label,
            'type' => $type,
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
        'strings' => array(
            'group' => uaam_text('Введіть назву заголовка:', 'Enter heading title:'),
            'saved' => uaam_text('Збережено', 'Saved'),
            'error' => uaam_text('Не вдалося зберегти', 'Could not save')
        )
    );
    wp_add_inline_script('uaam-admin', 'window.UAAM=' . wp_json_encode($data) . ';');
    $js = <<<'JS'
(function($){
  function initLists(){
    $('.uaam-sort-list').sortable({
      connectWith: '.uaam-sort-list',
      items: '> li',
      handle: '.uaam-row',
      cancel: '.uaam-toggle, .uaam-rename',
      placeholder: 'uaam-placeholder',
      tolerance: 'pointer',
      forcePlaceholderSize: true,
      receive: function(e, ui){ if(ui.item.data('type') === 'group') ui.sender.sortable('cancel'); }
    }).disableSelection();
  }
  function serialize($list){
    var result=[];
    $list.children('li.uaam-sort-item').each(function(){
      var $li=$(this), type=$li.attr('data-type') || 'item';
      result.push({
        id: $li.attr('data-id') || '',
        type: type,
        label: type==='group' ? $li.find('> .uaam-row strong').first().text() : ($li.attr('data-label') || $li.find('> .uaam-row span:not(.dashicons)').first().text()),
        children: serialize($li.children('.uaam-sort-list'))
      });
    });
    return result;
  }
  function makeGroup(label){
    var $li=$('<li class="uaam-sort-item uaam-collapsed" data-type="group" data-id="group-new"></li>');
    var $row=$('<div class="uaam-row"><button type="button" class="uaam-toggle" aria-expanded="false" aria-label="Expand submenu"><span class="dashicons dashicons-arrow-right-alt2"></span></button><span class="dashicons dashicons-category"></span><strong></strong><button type="button" class="button-link uaam-rename">Rename</button><span class="uaam-drag dashicons dashicons-move"></span></div>');
    $row.find('strong').text(label);
    $li.append($row).append('<ul class="uaam-sort-list"></ul>');
    return $li;
  }
  $(function(){
    initLists();
    $('#uaam-add-group').on('click',function(){
      var label=window.prompt(UAAM.strings.group); if(!label) return;
      $('#uaam-root').append(makeGroup(label)); initLists();
    });
    $(document).on('click','.uaam-toggle',function(e){
      e.preventDefault(); e.stopPropagation();
      var $button=$(this), $item=$button.closest('.uaam-sort-item'), collapsed=$item.hasClass('uaam-collapsed');
      $item.toggleClass('uaam-collapsed',!collapsed);
      $button.attr('aria-expanded',collapsed?'true':'false')
        .attr('aria-label',collapsed?'Collapse submenu':'Expand submenu')
        .find('.dashicons').toggleClass('dashicons-arrow-right-alt2',!collapsed).toggleClass('dashicons-arrow-down-alt2',collapsed);
    });
    $(document).on('click','.uaam-rename',function(){
      var $s=$(this).siblings('strong'), value=window.prompt(UAAM.strings.group,$s.text());
      if(value) $s.text(value);
    });
    $('#uaam-save').on('click',function(){
      var $button=$(this).prop('disabled',true);
      $.post(UAAM.ajax,{action:'uaam_save_layout',nonce:UAAM.nonce,layout:JSON.stringify(serialize($('#uaam-root')))},function(r){
        $('#uaam-status').text(r && r.success ? UAAM.strings.saved : UAAM.strings.error);
      }).fail(function(){ $('#uaam-status').text(UAAM.strings.error); }).always(function(){ $button.prop('disabled',false); });
    });
  });
})(jQuery);
JS;
    wp_add_inline_script('uaam-admin', $js);
    $css = '.uaam-wrap{max-width:900px}.uaam-toolbar{display:flex;align-items:center;gap:10px;margin:18px 0}.uaam-editor{max-width:760px}.uaam-sort-list{list-style:none;margin:0 0 0 22px;min-height:12px;padding:4px}.uaam-editor>#uaam-root{margin-left:0;background:#fff;border:1px solid #c3c4c7;padding:12px}.uaam-sort-item{margin:5px 0}.uaam-sort-item.uaam-collapsed>.uaam-sort-list{display:none}.uaam-toggle{border:0;background:transparent;padding:0 2px;cursor:pointer;color:#50575e;display:inline-flex;align-items:center}.uaam-toggle .dashicons{font-size:18px;width:18px;height:18px}.uaam-row{display:flex;align-items:center;gap:9px;min-height:38px;padding:5px 10px;background:#f6f7f7;border:1px solid #c3c4c7;border-radius:3px;cursor:move}.uaam-sort-item[data-type=group]>.uaam-row{background:#eaf3fb;border-color:#8cabc5}.uaam-row .uaam-rename{margin-left:auto}.uaam-drag{margin-left:auto;color:#646970}.uaam-sort-item[data-type=group] .uaam-drag{margin-left:0}.uaam-placeholder{height:42px;border:2px dashed #2271b1;background:#f0f6fc;margin:5px 0}.uaam-row .uaam-rename+.uaam-drag{margin-left:0}#uaam-status{font-weight:600}';
    wp_register_style('uaam-admin-style', false, array(), UAAM_VERSION);
    wp_enqueue_style('uaam-admin-style');
    wp_add_inline_style('uaam-admin-style', $css);
}
add_action('admin_enqueue_scripts', 'uaam_enqueue_admin');

function uaam_apply_user_layout() {
    if (!is_admin() || !is_user_logged_in()) return;
    $layout = uaam_user_layout();
    if (!$layout) return;
    $tree = uaam_get_menu_tree();
    $valid = array();
    $walk = function($nodes) use (&$walk, &$valid) {
        foreach ($nodes as $n) {
            if (($n['type'] ?? '') === 'item') $valid[$n['id']] = true;
            if (!empty($n['children'])) $walk($n['children']);
        }
    };
    $walk($tree);
    $clean = uaam_filter_layout($layout, $valid);
    if (!$clean) return;
    $data = array('layout' => $clean);
    wp_register_script('uaam-reorder', false, array(), UAAM_VERSION, true);
    wp_enqueue_script('uaam-reorder');
    wp_add_inline_script('uaam-reorder', 'window.UAAM_REORDER=' . wp_json_encode($data) . ';');
    $js = <<<'JS'
(function(){
  function findItem(id){
    var el=document.getElementById(id);
    if(el) return el;
    var all=document.querySelectorAll('#adminmenu a');
    for(var i=0;i<all.length;i++){ var href=all[i].getAttribute('href')||''; if(href===id || href.indexOf(id)>=0) return all[i].closest('li'); }
    return null;
  }
  function render(nodes, target){
    nodes.forEach(function(node){
      if(node.type==='group'){
        var li=document.createElement('li'); li.className='wp-has-submenu uaam-custom-group';
        var a=document.createElement('a'); a.href='#'; a.className='wp-has-submenu wp-not-current-submenu';
        var div=document.createElement('div'); div.className='wp-menu-image dashicons-before dashicons-category';
        var span=document.createElement('div'); span.className='wp-menu-name'; span.textContent=node.label;
        a.appendChild(div); a.appendChild(span); li.appendChild(a);
        var ul=document.createElement('ul'); ul.className='wp-submenu wp-submenu-wrap';
        var title=document.createElement('li'); title.className='wp-submenu-head'; title.textContent=node.label; ul.appendChild(title);
        li.appendChild(ul); target.appendChild(li);
        a.addEventListener('click',function(e){e.preventDefault();li.classList.toggle('wp-has-current-submenu');li.classList.toggle('wp-menu-open');});
        render(node.children||[],ul);
      } else {
        var item=findItem(node.id);
        if(item){ target.appendChild(item); var sub=item.querySelector(':scope > ul.wp-submenu'); if(sub && node.children) render(node.children,sub); }
      }
    });
  }
  function apply(){
    var menu=document.getElementById('adminmenu'); if(!menu) return;
    var original=Array.prototype.slice.call(menu.children);
    var layout=window.UAAM_REORDER.layout||[];
    var used={};
    function mark(nodes){nodes.forEach(function(n){if(n.type==='item')used[n.id]=true;mark(n.children||[]);});}
    mark(layout);
    var root=document.createElement('ul'); root.id='adminmenu';
    render(layout,root);
    original.forEach(function(li){if(!used[li.id] && !li.classList.contains('wp-menu-separator')) root.appendChild(li);});
    menu.parentNode.replaceChild(root,menu);
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',apply); else apply();
})();
JS;
    wp_add_inline_script('uaam-reorder', $js);
}
add_action('admin_enqueue_scripts', 'uaam_apply_user_layout', 100);

function uaam_filter_layout($nodes, $valid) {
    $out = array();
    foreach ($nodes as $n) {
        if (!is_array($n)) continue;
        $type = $n['type'] ?? 'item';
        if ($type === 'item' && empty($valid[$n['id']])) continue;
        $children = uaam_filter_layout($n['children'] ?? array(), $valid);
        if ($type === 'group' && !$children) continue;
        $out[] = array('id' => $n['id'], 'type' => $type, 'label' => $n['label'] ?? '', 'children' => $children);
    }
    return $out;
}

function uaam_github_update($transient) {
    if (empty($transient->checked) || !is_object($transient)) return $transient;
    $plugin = plugin_basename(UAAM_FILE);
    $response = get_transient('uaam_github_release');
    if (false === $response) {
        $request = wp_remote_get('https://api.github.com/repos/portallcomua/UA-Admin-menu/releases/latest', array(
            'timeout' => 8,
            'headers' => array('Accept' => 'application/vnd.github+json', 'User-Agent' => 'UA-Admin-Menu-WordPress-Updater')
        ));
        if (is_wp_error($request) || wp_remote_retrieve_response_code($request) !== 200) return $transient;
        $response = json_decode(wp_remote_retrieve_body($request), true);
        if (!is_array($response) || empty($response['tag_name'])) return $transient;
        set_transient('uaam_github_release', $response, 6 * HOUR_IN_SECONDS);
    }
    $version = ltrim(sanitize_text_field($response['tag_name']), 'vV');
    if (version_compare($version, UAAM_VERSION, '>')) {
        $package = !empty($response['zipball_url']) ? esc_url_raw($response['zipball_url']) : 'https://github.com/portallcomua/UA-Admin-menu/archive/refs/tags/v' . rawurlencode($version) . '.zip';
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
