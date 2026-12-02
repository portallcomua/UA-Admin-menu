<?php
/**
 * Test-only top-level plugin menu for the WordPress.org screenshot workflow.
 */
add_action('admin_menu', function () {
    add_menu_page(
        'Screenshot Plugin',
        'Screenshot Plugin',
        'manage_options',
        'uaam-screenshot-plugin',
        function () {
            echo '<div class="wrap"><h1>Screenshot Plugin</h1></div>';
        },
        'dashicons-admin-generic',
        61
    );
}, 20);
