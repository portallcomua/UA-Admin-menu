<?php
/**
 * Seed test users and PRO settings for the WordPress integration suite.
 */
$editor = get_user_by('login', 'editoruser');
if (!$editor) {
    $editor_id = wp_insert_user(array(
        'user_login' => 'editoruser',
        'user_pass' => 'uaam-test-password',
        'user_email' => 'editor@example.test',
        'display_name' => 'Editor User',
        'role' => 'editor',
    ));
    if (is_wp_error($editor_id)) throw new RuntimeException($editor_id->get_error_message());
    $editor = get_user_by('id', $editor_id);
}

$second_admin = get_user_by('login', 'secondadmin');
if (!$second_admin) {
    $second_admin_id = wp_insert_user(array(
        'user_login' => 'secondadmin',
        'user_pass' => 'uaam-test-password',
        'user_email' => 'secondadmin@example.test',
        'display_name' => 'Second Administrator',
        'role' => 'administrator',
    ));
    if (is_wp_error($second_admin_id)) throw new RuntimeException($second_admin_id->get_error_message());
    $second_admin = get_user_by('id', $second_admin_id);
}

update_user_meta((int) $editor->ID, 'uaam_menu_layout', array(
    array(
        'id' => 'group-editor-personal',
        'type' => 'group',
        'label' => 'Editor Personal Layout',
        'children' => array(
            array('id' => 'menu-dashboard', 'type' => 'item', 'label' => 'Dashboard', 'children' => array()),
        ),
    ),
));

$role_layout = array(
    array(
        'id' => 'group-editor-workspace',
        'type' => 'group',
        'label' => 'Editor Workspace',
        'children' => array(
            array('id' => 'menu-posts', 'type' => 'item', 'label' => 'Posts', 'children' => array()),
            array('id' => 'menu-media', 'type' => 'item', 'label' => 'Media', 'children' => array()),
            array('id' => 'menu-pages', 'type' => 'item', 'label' => 'Pages', 'children' => array()),
            array('id' => 'menu-comments', 'type' => 'item', 'label' => 'Comments', 'children' => array()),
        ),
    ),
);
update_option('uaam_pro_role_layouts', array('editor' => $role_layout), false);
update_option('uaam_pro_role_rules', array('menu-media' => array('roles' => array('administrator'))), false);
update_option('uaam_pro_user_hidden', array((int) $editor->ID => array('menu-comments')), false);
update_option('uaam_pro_custom_links', array(
    'test-docs' => array(
        'label' => 'Test Docs',
        'url' => 'https://example.com/docs',
        'icon' => 'dashicons-admin-links',
        'capability' => 'read',
        'new_tab' => 1,
    ),
), false);
update_option('uaam_pro_templates', array(
    'tpl_qa' => array(
        'name' => 'QA Template',
        'layout' => array(
            array(
                'id' => 'group-qa-template',
                'type' => 'group',
                'label' => 'QA Template',
                'children' => array(
                    array('id' => 'menu-posts', 'type' => 'item', 'label' => 'Posts', 'children' => array()),
                    array('id' => 'menu-pages', 'type' => 'item', 'label' => 'Pages', 'children' => array()),
                ),
            ),
        ),
    ),
), false);
update_option('uaam_pro_menu_lock', array('locked' => 0, 'owner' => 0), false);
update_user_meta((int) get_user_by('login', 'admin')->ID, 'uaam_menu_layout', array());
update_user_meta((int) get_user_by('login', 'admin')->ID, 'uaam_drag_mode', 0);

echo "PRO integration test data configured.\n";
