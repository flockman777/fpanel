<?php
/**
 * Plugin Name: FPanel Auto-Login
 * Description: One-time login links created by the FPanel WordPress Manager.
 *
 * The panel stores an option named fpanel_autologin_<hash> with the login name
 * and an expiry. Visiting /?fp_autologin=<token> consumes the option, sets the
 * normal WordPress auth cookie and redirects to wp-admin.
 */
add_action('init', function () {
    if (empty($_GET['fp_autologin'])) {
        return;
    }
    $token = preg_replace('/[^a-f0-9]/', '', (string)$_GET['fp_autologin']);
    if (strlen($token) !== 64) {
        return;
    }
    $key  = 'fpanel_autologin_' . substr(hash('sha256', $token), 0, 20);
    $data = get_option($key);
    if (!is_array($data) || empty($data['user']) || (int)($data['exp'] ?? 0) < time()) {
        return;
    }
    delete_option($key);
    $user = get_user_by('login', (string)$data['user']);
    if (!$user) {
        return;
    }
    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID, false, is_ssl());
    wp_safe_redirect(admin_url());
    exit;
}, 1);
