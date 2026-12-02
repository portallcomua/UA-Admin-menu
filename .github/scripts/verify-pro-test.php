<?php
$editor = get_user_by('login', 'editoruser');
$layouts = get_option('uaam_pro_role_layouts', array());
if (!$editor || empty($layouts['editor'])) {
    throw new RuntimeException('Role layout was not saved.');
}
$found_template = false;
foreach ($layouts['editor'] as $node) {
    if (($node['label'] ?? '') === 'QA Template') $found_template = true;
}
if (!$found_template) throw new RuntimeException('Template was not applied to the selected role.');

$personal_layout = get_user_meta((int) $editor->ID, 'uaam_menu_layout', true);
$found_personal_layout = false;
foreach ((array) $personal_layout as $node) {
    if (($node['label'] ?? '') === 'Editor Personal Layout') $found_personal_layout = true;
}
if (!$found_personal_layout) throw new RuntimeException('Personal user layout was not restored from the cross-site backup.');

$hidden = get_option('uaam_pro_user_hidden', array());
if (empty($hidden[$editor->ID])
    || !in_array('menu-comments', $hidden[$editor->ID], true)
    || !in_array('menu-pages', $hidden[$editor->ID], true)) {
    throw new RuntimeException('User-specific hidden menu settings were not restored from export.');
}
$links = get_option('uaam_pro_custom_links', array());
if (empty($links['test-docs']['new_tab'])) throw new RuntimeException('Custom link new-tab setting was lost.');
$rules = get_option('uaam_pro_role_rules', array());
if (empty($rules['menu-media']['roles']) || !in_array('administrator', $rules['menu-media']['roles'], true)) {
    throw new RuntimeException('Role-based menu access rule was lost.');
}
$lock = get_option('uaam_pro_menu_lock', array());
if (!empty($lock['locked'])) throw new RuntimeException('Menu lock test left the site locked.');
echo "UA Admin Menu PRO integration tests: OK\n";
