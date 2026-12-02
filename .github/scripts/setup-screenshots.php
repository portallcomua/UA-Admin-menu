<?php
/**
 * Seed a predictable, realistic WordPress admin menu for listing screenshots.
 */
$user = get_user_by('login', 'admin');
if (!$user) {
    throw new RuntimeException('Screenshot administrator was not created.');
}

$layout = array(
    array(
        'id' => 'menu-dashboard',
        'type' => 'item',
        'label' => 'Dashboard',
        'children' => array(),
    ),
    array(
        'id' => 'toplevel_page_uaam-screenshot-plugin',
        'type' => 'item',
        'label' => 'Screenshot Plugin',
        'children' => array(),
    ),
    array(
        'id' => 'group-content',
        'type' => 'group',
        'label' => 'Content',
        'children' => array(
            array(
                'id' => 'menu-posts',
                'type' => 'item',
                'label' => 'Posts',
                'children' => array(
                    array('id' => 'edit.php', 'type' => 'item', 'label' => 'All Posts', 'children' => array()),
                    array('id' => 'post-new.php', 'type' => 'item', 'label' => 'Add New', 'children' => array()),
                ),
            ),
            array('id' => 'menu-media', 'type' => 'item', 'label' => 'Media', 'children' => array()),
            array('id' => 'menu-pages', 'type' => 'item', 'label' => 'Pages', 'children' => array()),
            array('id' => 'menu-comments', 'type' => 'item', 'label' => 'Comments', 'children' => array()),
        ),
    ),
    array(
        'id' => 'group-management',
        'type' => 'group',
        'label' => 'Management',
        'children' => array(
            array('id' => 'menu-appearance', 'type' => 'item', 'label' => 'Appearance', 'children' => array()),
            array('id' => 'menu-plugins', 'type' => 'item', 'label' => 'Plugins', 'children' => array()),
            array('id' => 'menu-users', 'type' => 'item', 'label' => 'Users', 'children' => array()),
            array('id' => 'menu-tools', 'type' => 'item', 'label' => 'Tools', 'children' => array()),
            array('id' => 'menu-settings', 'type' => 'item', 'label' => 'Settings', 'children' => array()),
        ),
    ),
);
update_user_meta((int) $user->ID, 'uaam_menu_layout', $layout);
update_user_meta((int) $user->ID, 'uaam_drag_mode', 0);
echo "Screenshot WordPress user configured.\n";
