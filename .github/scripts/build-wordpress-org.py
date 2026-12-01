#!/usr/bin/env python3
"""Create the WordPress.org Free build by removing monetization and PRO code."""
from pathlib import Path
import re

root = Path("build/wp/ua-admin-menu")
php = root / "ua-admin-menu.php"
source = php.read_text(encoding="utf-8")

def remove_block(pattern, label):
    global source
    updated, count = re.subn(pattern, "", source, count=1, flags=re.S | re.M)
    if count != 1:
        raise SystemExit("Could not safely remove " + label + " from WordPress.org build")
    source = updated

source = source.replace("""// Paid features are isolated from the WordPress.org Free build.
if (is_readable(UAAM_DIR . 'includes/uaam-pro.php')) {
    require_once UAAM_DIR . 'includes/uaam-pro.php';
}
""", "")

# Strip PRO-only role-layout editing from the Free source.
start_marker = "    $selected_role = '';\n"
end_marker = "    $tree = uaam_merge_layout_with_menu_tree($editor_layout, uaam_get_menu_tree());"
start = source.find(start_marker)
end = source.find(end_marker, start)
if start < 0 or end < 0:
    raise SystemExit("Could not safely remove PRO role editor from WordPress.org build")
source = source[:start] + "    $tree = uaam_merge_layout_with_menu_tree(uaam_user_layout(), uaam_get_menu_tree());" + source[end + len(end_marker):]

# Remove the role selector markup, using the outer PHP block boundaries.
start_marker = "      <?php if (function_exists('uaam_pro_is_active') && uaam_pro_is_active()) : ?>\n"
start = source.find(start_marker)
if start < 0:
    raise SystemExit("Could not locate PRO role selector markup in WordPress.org build")
end_marker = "\n      <?php endif; ?>\n"
end = source.find(end_marker, start)
if end < 0:
    raise SystemExit("Could not locate end of PRO role selector markup in WordPress.org build")
source = source[:start] + source[end + len(end_marker):]

# Replace role-dependent editor instructions with the Free-version wording.
start_marker = "      <p><?php echo esc_html($selected_role !== '' ? "
start = source.find(start_marker)
if start < 0:
    raise SystemExit("Could not locate PRO-specific editor instructions in WordPress.org build")
end_marker = "</p>\n"
end = source.find(end_marker, start)
if end < 0:
    raise SystemExit("Could not locate end of PRO-specific editor instructions in WordPress.org build")
free_instructions = "      <p><?php echo esc_html(uaam_text('Перетягуйте пункти мишкою. Перетягніть пункт у заголовок, щоб зробити його підпунктом. Зміни застосовуються лише до вашого облікового запису.', 'Drag items to reorder them. Drop an item into a heading to make it a submenu item. Changes apply only to your user account.')); ?></p>\n"
source = source[:start] + free_instructions + source[end + len(end_marker):]

source = source.replace("""        'nonce' => wp_create_nonce('uaam_save_layout'),
        'role' => (isset($_GET['uaam_edit_role']) ? sanitize_key(wp_unslash($_GET['uaam_edit_role'])) : ''),
        'strings' => array(""",
"""        'nonce' => wp_create_nonce('uaam_save_layout'),
        'strings' => array(""")
source = source.replace("""        'nonce' => wp_create_nonce('uaam_save_layout'),
        'role' => $active_role_layout,
        'dragMode' => $drag_mode ? 1 : 0,""",
"""        'nonce' => wp_create_nonce('uaam_save_layout'),
        'dragMode' => $drag_mode ? 1 : 0,""")
source = source.replace("""      $.post(UAAM.ajax,{action:'uaam_save_layout',nonce:UAAM.nonce,role:UAAM.role||'',layout:JSON.stringify(serialize($('#uaam-root')))},function(r){""",
"""      $.post(UAAM.ajax,{action:'uaam_save_layout',nonce:UAAM.nonce,layout:JSON.stringify(serialize($('#uaam-root')))},function(r){""")
source = source.replace("""    $clean = uaam_sanitize_layout($layout, 0);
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
    }""",
"""    $clean = uaam_sanitize_layout($layout, 0);
    update_user_meta(get_current_user_id(), 'uaam_menu_layout', $clean);""")
remove_block(
    r"^    // PRO can define a complete menu tree for each WordPress role\..*?^    }\n\n(?=    \$drag_mode)",
    "PRO role-specific menu layouts",
)
source = re.sub(r"(?m)^\s*<\?php if \(function_exists\('uaam_pro_render_tools'\)\) uaam_pro_render_tools\(\); \?>\s*\n", "", source)
source = re.sub(
    r"(?ms)^    if \(function_exists\('uaam_pro_can_edit_layout'\).*?^    \}\s*",
    "",
    source,
)
remove_block(
    r"^function uaam_register_paybox_service\(\) \{.*?^add_action\('plugins_loaded', 'uaam_register_paybox_service', 30\);\s*",
    "UA Pay Box integration",
)
source = source.replace("""/**
 * Create the matching UA Project Manager project so Privat payment requests
 * can be recorded and manually approved in the central manager.
 */
""", "")
remove_block(
    r"^function uaam_register_paybox_project\(\) \{.*?^add_action\('admin_init', 'uaam_register_paybox_project', 30\);\s*",
    "UA Project Manager project registration",
)
remove_block(
    r"^function uaam_render_pro_box\(\) \{.*?^\}\s*",
    "PRO purchase and license panel",
)
source = re.sub(r"(?m)^\s*<\?php uaam_render_pro_box\(\); \?>\s*\n", "", source)
source = re.sub(r"\.uaam-pro-card\{.*?\}\.uaam-pro-active\{.*?\}\.uaam-pro-buy\{.*?\}", "", source, flags=re.S)
remove_block(
    r"^function uaam_github_update\(\$transient\) \{.*?^add_filter\('pre_set_site_transient_update_plugins', 'uaam_github_update'\);\s*",
    "GitHub PRO updater",
)
remove_block(
    r"^function uaam_plugin_info\(\$result, \$action, \$args\) \{.*?^add_filter\('plugins_api', 'uaam_plugin_info', 10, 3\);\s*",
    "external plugin information endpoint",
)

forbidden = re.compile(
    r"freemius|pay\s*box|privat\s*konvert|monetiz|uaam_register_paybox_service|uaam_register_paybox_project|uapm_paybox_project_map|"
    r"uaam_github_update|uaam_plugin_info|checkout|product secret|plan id|\bPRO\b|"
    r"license service|license for|uaam_pro_|uaam_edit_role|uaam_pro_role_layouts|role_layouts",
    re.I,
)
hits = [f"{n}: {line.strip()}" for n, line in enumerate(source.splitlines(), 1) if forbidden.search(line)]
if hits:
    raise SystemExit("Monetization/PRO references remain in WordPress.org PHP: " + "; ".join(hits[:12]))
php.write_text(source, encoding="utf-8")
pro_module = root / "includes" / "uaam-pro.php"
if pro_module.exists():
    pro_module.unlink()
    try:
        pro_module.parent.rmdir()
    except OSError:
        pass

readme = root / "readme.txt"
if readme.exists():
    text = readme.read_text(encoding="utf-8")
    text = re.sub(r"(?mi)^\* .*?(?:license service|Freemius Product ID|UA Pay Box).*?\n", "", text)
    text = re.sub(r"(?ms)^== UA Project Manager / Pay Box integration ==.*$", "", text)
    hits = [line.strip() for line in text.splitlines() if forbidden.search(line)]
    if hits:
        raise SystemExit("Monetization/PRO references remain in WordPress.org readme: " + "; ".join(hits[:12]))
    readme.write_text(text, encoding="utf-8")
