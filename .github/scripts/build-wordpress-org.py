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
remove_block(
    r"^    // PRO can define a complete menu tree for each WordPress role\\..*?^    }\\n(?=    \\$drag_mode)",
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
    r"license service|license for",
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
