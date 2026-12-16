<?php
/**
 * GitHub Releases updater for UA Admin Menu.
 *
 * Supports the native WordPress Update URI API (WordPress 5.8+),
 * legacy update_plugins transient fallback, plugins_api modal,
 * automatic folder normalization on upgrade, and manual check from admin.
 */
if (!defined('ABSPATH')) {
    exit;
}

class UAAM_Updater {
    private static $cache = array();
    private const DEFAULT_REPOSITORY = 'portallcomua/UA-Admin-menu';
    private const CACHE_TTL = 900;
    private const CACHE_KEY = 'uaam_github_release_v1';
    private const OPTION_REPO = 'uaam_github_repo';

    public static function init() {
        add_filter('update_plugins_github.com', array(__CLASS__, 'github_update'), 10, 4);
        add_filter('pre_set_site_transient_update_plugins', array(__CLASS__, 'check_updates'));
        add_filter('site_transient_update_plugins', array(__CLASS__, 'check_updates'), 20);
        add_filter('plugins_api', array(__CLASS__, 'plugin_information'), 20, 3);
        add_filter('upgrader_source_selection', array(__CLASS__, 'fix_dir'), 10, 4);
        add_action('upgrader_process_complete', array(__CLASS__, 'clear_cache'), 10, 2);
        add_action('load-plugins.php', array(__CLASS__, 'refresh_plugins_screen_update'), 1);

        add_action('wp_ajax_uaam_check_updates', array(__CLASS__, 'ajax_check_updates'));
        add_action('wp_ajax_uaam_save_update_repo', array(__CLASS__, 'ajax_save_update_repo'));
    }

    public static function get_repository() {
        $saved = trim((string) get_option(self::OPTION_REPO, ''));
        $saved = self::normalize_repository($saved);
        if ($saved !== '') {
            return $saved;
        }
        return self::DEFAULT_REPOSITORY;
    }

    public static function normalize_repository($value) {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (strpos($value, 'github.com') !== false) {
            $path = trim((string) wp_parse_url($value, PHP_URL_PATH), '/');
            $value = preg_replace('#\.git$#i', '', $path);
        }
        $value = trim($value, '/');
        if (!preg_match('/^[a-zA-Z0-9_.-]+\/[a-zA-Z0-9_.-]+$/', $value)) {
            return '';
        }
        return $value;
    }

    private static function get_plugin_basename() {
        return defined('UAAM_FILE') ? plugin_basename(UAAM_FILE) : 'ua-admin-menu/ua-admin-menu.php';
    }

    private static function matches_our_plugin($plugin_file, $plugin_data = array()) {
        if ($plugin_file === self::get_plugin_basename()) {
            return true;
        }
        $update_uri = '';
        if (isset($plugin_data['UpdateURI'])) {
            $update_uri = trim((string) $plugin_data['UpdateURI']);
        } elseif (isset($plugin_data['Update URI'])) {
            $update_uri = trim((string) $plugin_data['Update URI']);
        }
        if ($update_uri === '') {
            return false;
        }
        $host = strtolower((string) wp_parse_url($update_uri, PHP_URL_HOST));
        $path = self::normalize_repository($update_uri);
        return $host === 'github.com' && $path !== '' && strcasecmp($path, self::get_repository()) === 0;
    }

    public static function refresh_plugins_screen_update() {
        if (!current_user_can('update_plugins')) {
            return;
        }
        if (!function_exists('wp_update_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }
        $transient = get_site_transient('update_plugins');
        $last_checked = is_object($transient) && !empty($transient->last_checked)
            ? (int) $transient->last_checked
            : 0;

        if ($last_checked && (time() - $last_checked) < 300) {
            return;
        }
        if (!is_object($transient)) {
            $transient = new stdClass();
        }
        $transient->last_checked = 0;
        set_site_transient('update_plugins', $transient);

        $repo = self::get_repository();
        self::$cache = array();
        delete_transient(self::CACHE_KEY . '_' . md5($repo));
        wp_update_plugins();
    }

    public static function get_remote_release($repository = '', $force = false) {
        $repository = self::normalize_repository($repository ?: self::get_repository());
        if ($repository === '') {
            return false;
        }
        if (!$force && array_key_exists($repository, self::$cache)) {
            return self::$cache[$repository];
        }
        $transient_key = self::CACHE_KEY . '_' . md5($repository);
        if (!$force) {
            $cached = get_transient($transient_key);
            if (is_array($cached) && !empty($cached['tag_name'])) {
                self::$cache[$repository] = $cached;
                return $cached;
            }
        }

        $parts = explode('/', $repository);
        $url = 'https://api.github.com/repos/' . rawurlencode($parts[0]) . '/' . rawurlencode($parts[1]) . '/releases/latest';
        $headers = array(
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => 'UA-Admin-Menu/' . (defined('UAAM_VERSION') ? UAAM_VERSION : '1.3.0'),
            'X-GitHub-Api-Version' => '2022-11-28',
        );

        $response = wp_remote_get($url, array(
            'timeout' => 18,
            'redirection' => 3,
            'headers' => $headers,
        ));

        $release = null;
        if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) === 200) {
            $release = json_decode(wp_remote_retrieve_body($response), true);
        }

        // Fallback to GitHub HTML release redirect when API rate limit is reached on shared hosting.
        if (!is_array($release) || empty($release['tag_name'])) {
            $page = wp_remote_get('https://github.com/' . $repository . '/releases/latest', array(
                'timeout' => 18,
                'redirection' => 5,
                'headers' => array(
                    'Accept' => 'text/html',
                    'User-Agent' => 'UA-Admin-Menu-Updater/1.3',
                ),
            ));
            if (!is_wp_error($page) && (int) wp_remote_retrieve_response_code($page) === 200) {
                $body = (string) wp_remote_retrieve_body($page);
                $repo_q = preg_quote($repository, '~');
                if (preg_match('~/' . $repo_q . '/releases/tag/([^"?#/<>]+)~i', $body, $m)) {
                    $tag = rawurldecode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
                    $ver = ltrim($tag, 'vV');
                    if (preg_match('/^\d+\.\d+(?:\.\d+)?$/', $ver)) {
                        $release = array(
                            'tag_name' => $tag,
                            'html_url' => 'https://github.com/' . $repository . '/releases/tag/' . rawurlencode($tag),
                            'zipball_url' => 'https://github.com/' . $repository . '/archive/refs/tags/' . rawurlencode($tag) . '.zip',
                            'assets' => array(
                                array(
                                    'name' => 'ua-admin-menu.zip',
                                    'browser_download_url' => 'https://github.com/' . $repository . '/releases/download/' . rawurlencode($tag) . '/ua-admin-menu.zip',
                                ),
                            ),
                        );
                    }
                }
            }
        }

        if (
            !is_array($release) ||
            empty($release['tag_name']) ||
            !empty($release['draft']) ||
            !empty($release['prerelease'])
        ) {
            self::$cache[$repository] = false;
            return false;
        }

        self::$cache[$repository] = $release;
        set_transient($transient_key, $release, self::CACHE_TTL);
        return $release;
    }

    public static function get_release_version($release) {
        if (empty($release['tag_name'])) {
            return '';
        }
        $version = ltrim(sanitize_text_field($release['tag_name']), 'vV');
        return preg_match('/^\d+(?:\.\d+){1,3}(?:[-+][a-zA-Z0-9.-]+)?$/', $version) ? $version : '';
    }

    private static function get_download_url($release) {
        $version = self::get_release_version($release);
        if (!empty($release['assets']) && is_array($release['assets'])) {
            $preferred = array(
                'ua-admin-menu.zip',
                'ua-admin-menu-' . $version . '.zip',
            );
            foreach ($preferred as $wanted_name) {
                foreach ($release['assets'] as $asset) {
                    if (
                        !empty($asset['name']) &&
                        $asset['name'] === $wanted_name &&
                        !empty($asset['browser_download_url'])
                    ) {
                        return esc_url_raw($asset['browser_download_url']);
                    }
                }
            }
            foreach ($release['assets'] as $asset) {
                if (
                    !empty($asset['name']) &&
                    substr((string) $asset['name'], -4) === '.zip' &&
                    !empty($asset['browser_download_url'])
                ) {
                    return esc_url_raw($asset['browser_download_url']);
                }
            }
        }
        if (!empty($release['zipball_url'])) {
            return esc_url_raw($release['zipball_url']);
        }
        return '';
    }

    private static function get_tested_wp_version() {
        $readme = dirname(__DIR__) . '/readme.txt';
        if (is_readable($readme)) {
            $content = file_get_contents($readme);
            if (is_string($content) && preg_match('/^Tested up to:\s*([0-9.]+)/mi', $content, $match)) {
                return sanitize_text_field($match[1]);
            }
        }
        return get_bloginfo('version');
    }

    private static function build_update_response($plugin_file, $plugin_data, $release) {
        $version = self::get_release_version($release);
        $package = self::get_download_url($release);
        $repo = self::get_repository();
        if ($version === '' || $package === '') {
            return false;
        }
        return (object) array(
            'id' => 'https://github.com/' . $repo,
            'slug' => dirname($plugin_file),
            'plugin' => $plugin_file,
            'version' => $version,
            'new_version' => $version,
            'url' => !empty($release['html_url'])
                ? esc_url_raw($release['html_url'])
                : 'https://github.com/' . $repo . '/releases/latest',
            'package' => $package,
            'tested' => self::get_tested_wp_version(),
            'requires' => !empty($plugin_data['RequiresWP']) ? $plugin_data['RequiresWP'] : '5.8',
            'requires_php' => !empty($plugin_data['RequiresPHP']) ? $plugin_data['RequiresPHP'] : '7.4',
            'icons' => array(),
            'banners' => array(),
        );
    }

    public static function github_update($update, $plugin_data, $plugin_file, $locales = array()) {
        if (!self::matches_our_plugin($plugin_file, $plugin_data)) {
            return $update;
        }
        $release = self::get_remote_release();
        if (!$release) {
            return $update;
        }
        $remote_version = self::get_release_version($release);
        $local_version = !empty($plugin_data['Version'])
            ? sanitize_text_field($plugin_data['Version'])
            : (defined('UAAM_VERSION') ? UAAM_VERSION : '0.0.0');
        if ($remote_version === '' || !version_compare($remote_version, $local_version, '>')) {
            return $update;
        }
        return self::build_update_response($plugin_file, $plugin_data, $release) ?: $update;
    }

    public static function check_updates($transient) {
        if (!is_object($transient) || empty($transient->checked) || !is_array($transient->checked)) {
            return $transient;
        }
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $plugins = get_plugins();
        $plugin_file = self::get_plugin_basename();
        if (empty($plugins[$plugin_file])) {
            return $transient;
        }
        $plugin_data = $plugins[$plugin_file];
        $release = self::get_remote_release();
        if (!$release) {
            return $transient;
        }
        $remote_version = self::get_release_version($release);
        $local_version = !empty($plugin_data['Version']) ? $plugin_data['Version'] : UAAM_VERSION;
        if ($remote_version === '' || !version_compare($remote_version, $local_version, '>')) {
            return $transient;
        }
        $update = self::build_update_response($plugin_file, $plugin_data, $release);
        if ($update) {
            if (!isset($transient->response) || !is_array($transient->response)) {
                $transient->response = array();
            }
            $transient->response[$plugin_file] = $update;
        }
        return $transient;
    }

    public static function plugin_information($result, $action, $args) {
        if ($action !== 'plugin_information' || empty($args->slug)) {
            return $result;
        }
        $requested_slug = sanitize_key($args->slug);
        $plugin_file = self::get_plugin_basename();
        $valid_slugs = array('ua-admin-menu', sanitize_key(dirname($plugin_file)));
        if (!in_array($requested_slug, $valid_slugs, true)) {
            return $result;
        }
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $plugins = get_plugins();
        if (empty($plugins[$plugin_file])) {
            return $result;
        }
        $plugin_data = $plugins[$plugin_file];
        $repo = self::get_repository();
        $release = self::get_remote_release($repo);
        if (!$release) {
            return $result;
        }
        $version = self::get_release_version($release);
        $download_link = self::get_download_url($release);
        if ($version === '' || $download_link === '') {
            return $result;
        }
        return (object) array(
            'name' => !empty($plugin_data['Name']) ? $plugin_data['Name'] : 'UA Admin Menu',
            'slug' => dirname($plugin_file),
            'version' => $version,
            'author' => !empty($plugin_data['Author']) ? $plugin_data['Author'] : 'UAServer',
            'homepage' => !empty($release['html_url'])
                ? esc_url_raw($release['html_url'])
                : 'https://github.com/' . $repo,
            'download_link' => $download_link,
            'requires' => !empty($plugin_data['RequiresWP']) ? $plugin_data['RequiresWP'] : '5.8',
            'requires_php' => !empty($plugin_data['RequiresPHP']) ? $plugin_data['RequiresPHP'] : '7.4',
            'sections' => array(
                'description' => !empty($plugin_data['Description']) ? $plugin_data['Description'] : '',
                'changelog' => !empty($release['body']) ? wp_kses_post($release['body']) : '',
            ),
        );
    }

    public static function fix_dir($source, $remote_source, $upgrader, $hook_extra) {
        $plugin_file = !empty($hook_extra['plugin']) ? (string) $hook_extra['plugin'] : '';
        $is_ours = $plugin_file !== '' && $plugin_file === self::get_plugin_basename();
        if (!$is_ours && !file_exists(trailingslashit($source) . 'ua-admin-menu.php')) {
            return $source;
        }
        $plugin_dir = $plugin_file !== '' ? dirname($plugin_file) : 'ua-admin-menu';
        if ($plugin_dir === '.' || $plugin_dir === DIRECTORY_SEPARATOR || $plugin_dir === '') {
            $plugin_dir = 'ua-admin-menu';
        }
        $plugin_dir = sanitize_file_name($plugin_dir);
        $target = trailingslashit($remote_source) . trailingslashit($plugin_dir);
        if (untrailingslashit($source) === untrailingslashit($target)) {
            return $source;
        }
        global $wp_filesystem;
        if ($wp_filesystem && $wp_filesystem->move($source, $target, true)) {
            return $target;
        }
        return $source;
    }

    public static function clear_cache($upgrader, $options) {
        if (
            !empty($options['action']) &&
            $options['action'] === 'update' &&
            (!isset($options['type']) || $options['type'] === 'plugin')
        ) {
            self::$cache = array();
            delete_transient(self::CACHE_KEY . '_' . md5(self::get_repository()));
            delete_site_transient('update_plugins');
        }
    }

    public static function ajax_save_update_repo() {
        check_ajax_referer('uaam_save_layout', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'forbidden'), 403);
        }
        $raw = isset($_POST['repo']) ? sanitize_text_field(wp_unslash($_POST['repo'])) : '';
        $normalized = self::normalize_repository($raw);
        if ($raw !== '' && $normalized === '') {
            wp_send_json_error(array('message' => uaam_text('Невірний формат. Приклад: portallcomua/UA-Admin-menu', 'Invalid format. Example: portallcomua/UA-Admin-menu')), 400);
        }
        if ($normalized === '') {
            delete_option(self::OPTION_REPO);
        } else {
            update_option(self::OPTION_REPO, $normalized);
        }
        self::$cache = array();
        delete_transient(self::CACHE_KEY . '_' . md5(self::get_repository()));
        delete_site_transient('update_plugins');
        wp_send_json_success(array('repo' => self::get_repository()));
    }

    public static function ajax_check_updates() {
        check_ajax_referer('uaam_save_layout', 'nonce');
        if (!current_user_can('update_plugins') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'forbidden'), 403);
        }
        $repo = self::get_repository();
        self::$cache = array();
        delete_transient(self::CACHE_KEY . '_' . md5($repo));
        delete_site_transient('update_plugins');

        $release = self::get_remote_release($repo, true);
        if (!$release) {
            wp_send_json_error(array(
                'message' => uaam_text(
                    'Не знайдено жодного опублікованого релізу в GitHub (' . $repo . '). Опублікуйте Release (тег напр. v1.3.1) на GitHub.',
                    'No published GitHub release found in ' . $repo . '. Publish a Release (e.g. v1.3.1) on GitHub.'
                ),
            ));
        }

        $remote_version = self::get_release_version($release);
        $local_version = defined('UAAM_VERSION') ? UAAM_VERSION : '1.3.0';
        $has_update = $remote_version !== '' && version_compare($remote_version, $local_version, '>');

        if (function_exists('wp_update_plugins')) {
            wp_update_plugins();
        }

        $plugin_file = self::get_plugin_basename();
        $upgrade_url = wp_nonce_url(
            self_admin_url('update.php?action=upgrade-plugin&plugin=' . urlencode($plugin_file)),
            'upgrade-plugin_' . $plugin_file
        );

        wp_send_json_success(array(
            'repo' => $repo,
            'current_version' => $local_version,
            'latest_version' => $remote_version,
            'has_update' => $has_update,
            'release_url' => !empty($release['html_url']) ? esc_url_raw($release['html_url']) : '',
            'upgrade_url' => $upgrade_url,
            'plugins_url' => admin_url('plugins.php'),
            'message' => $has_update
                ? sprintf(
                    uaam_text('Доступна нова версія %s (поточна %s).', 'New version %s is available (current %s).'),
                    $remote_version,
                    $local_version
                )
                : sprintf(
                    uaam_text('Встановлено актуальну версію (%s).', 'You are running the latest version (%s).'),
                    $local_version
                ),
        ));
    }
}
