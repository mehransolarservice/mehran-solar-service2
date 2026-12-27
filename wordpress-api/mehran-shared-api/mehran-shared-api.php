<?php
/**
 * Plugin Name: Mehran Shared API
 * Description: Versioned HTTPS API foundation for Mehran Solar Service Android and Manager clients.
 * Version: 0.1.0
 * Requires PHP: 7.4
 * Author: Mehran Solar Service
 */

if (!defined('ABSPATH')) {
    exit;
}

final class MSS_Shared_API {
    const VERSION = '0.1.0';
    const REST_NS = 'mss/v1';
    const TOKEN_TTL = 604800; // 7 days

    public static function init() {
        add_action('rest_api_init', array(__CLASS__, 'routes'));
    }

    public static function token_table() {
        global $wpdb;
        return $wpdb->prefix . 'mss_api_tokens';
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::token_table();
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            token_hash char(64) NOT NULL,
            created_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            revoked_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash),
            KEY user_id (user_id),
            KEY expires_at (expires_at)
        ) $charset;";
        dbDelta($sql);
    }

    public static function routes() {
        register_rest_route(self::REST_NS, '/health', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array(__CLASS__, 'health'),
            'permission_callback' => '__return_true',
        ));

        register_rest_route(self::REST_NS, '/staff/login', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array(__CLASS__, 'staff_login'),
            'permission_callback' => '__return_true',
            'args' => array(
                'username' => array('required' => true, 'type' => 'string'),
                'password' => array('required' => true, 'type' => 'string'),
            ),
        ));

        register_rest_route(self::REST_NS, '/staff/me', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array(__CLASS__, 'staff_me'),
            'permission_callback' => array(__CLASS__, 'require_staff'),
        ));

        register_rest_route(self::REST_NS, '/staff/logout', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array(__CLASS__, 'staff_logout'),
            'permission_callback' => array(__CLASS__, 'require_staff'),
        ));
    }

    public static function health() {
        return new WP_REST_Response(array(
            'ok' => true,
            'api' => 'Mehr an Solar Service Shared API',
            'version' => self::VERSION,
        ), 200);
    }

    private static function allowed_staff($user) {
        if (!$user || is_wp_error($user)) {
            return false;
        }

        // Keep calculator-only accounts and customer accounts out of repair staff API.
        if (function_exists('mrm_is_solar_calculator_manager') && mrm_is_solar_calculator_manager($user)) {
            return false;
        }

        $roles = array_map('strval', (array) ($user->roles ?? array()));
        $staff_roles = array(
            'administrator',
            'repair_manager',
            'mrm_technician',
            'mrm_staff',
            'mrm_cashier',
            'mrm_inventory',
        );

        foreach ($staff_roles as $role) {
            if (in_array($role, $roles, true)) {
                return true;
            }
        }

        return user_can($user, 'manage_repair_jobs')
            || user_can($user, 'mrm_view_jobs')
            || user_can($user, 'mrm_edit_jobs');
    }

    private static function rate_limit_key($login) {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
        return 'mss_api_login_' . hash('sha256', strtolower($login) . '|' . $ip);
    }

    public static function staff_login($request) {
        $login = sanitize_text_field((string) $request->get_param('username'));
        $password = (string) $request->get_param('password');

        if ($login === '' || $password === '') {
            return new WP_Error('mss_missing_credentials', 'Username aur password zaroori hain.', array('status' => 400));
        }

        $rate_key = self::rate_limit_key($login);
        $attempts = (int) get_transient($rate_key);
        if ($attempts >= 8) {
            return new WP_Error('mss_rate_limited', 'Bohat zyada login attempts. Kuch dair baad dobara koshish karein.', array('status' => 429));
        }

        $user_login = $login;
        if (is_email($login)) {
            $by_email = get_user_by('email', $login);
            if ($by_email) {
                $user_login = $by_email->user_login;
            }
        }

        $user = wp_authenticate($user_login, $password);
        if (is_wp_error($user) || !self::allowed_staff($user)) {
            set_transient($rate_key, $attempts + 1, 10 * MINUTE_IN_SECONDS);
            return new WP_Error('mss_invalid_login', 'Login details durust nahi ya is account ko staff API access nahi hai.', array('status' => 401));
        }

        delete_transient($rate_key);

        global $wpdb;
        $raw_token = wp_generate_password(64, false, false);
        $token_hash = hash('sha256', $raw_token);
        $now = gmdate('Y-m-d H:i:s');
        $expires = gmdate('Y-m-d H:i:s', time() + self::TOKEN_TTL);

        $inserted = $wpdb->insert(
            self::token_table(),
            array(
                'user_id' => (int) $user->ID,
                'token_hash' => $token_hash,
                'created_at' => $now,
                'expires_at' => $expires,
            ),
            array('%d', '%s', '%s', '%s')
        );

        if (!$inserted) {
            return new WP_Error('mss_token_storage_failed', 'Secure session create nahi ho saka. Dobara koshish karein.', array('status' => 500));
        }

        return new WP_REST_Response(array(
            'access_token' => $raw_token,
            'token_type' => 'Bearer',
            'expires_at' => $expires . ' UTC',
            'user' => self::public_user($user),
        ), 200);
    }

    private static function public_user($user) {
        return array(
            'id' => (int) $user->ID,
            'username' => (string) $user->user_login,
            'display_name' => (string) $user->display_name,
            'roles' => array_values(array_map('sanitize_key', (array) ($user->roles ?? array()))),
        );
    }

    private static function bearer_token($request) {
        $header = trim((string) $request->get_header('authorization'));
        if (!preg_match('/^Bearer\s+([A-Za-z0-9]+)$/i', $header, $matches)) {
            return '';
        }
        return $matches[1];
    }

    public static function require_staff($request) {
        $raw_token = self::bearer_token($request);
        if ($raw_token === '') {
            return new WP_Error('mss_auth_required', 'Valid Bearer token zaroori hai.', array('status' => 401));
        }

        global $wpdb;
        $table = self::token_table();
        $hash = hash('sha256', $raw_token);
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, user_id, expires_at, revoked_at FROM $table WHERE token_hash = %s LIMIT 1",
            $hash
        ));

        if (!$row || !empty($row->revoked_at) || strtotime($row->expires_at . ' UTC') <= time()) {
            return new WP_Error('mss_invalid_token', 'Session expire ya revoke ho chuka hai. Dobara login karein.', array('status' => 401));
        }

        $user = get_user_by('id', (int) $row->user_id);
        if (!$user || !self::allowed_staff($user)) {
            return new WP_Error('mss_forbidden', 'Is account ko staff API access nahi hai.', array('status' => 403));
        }

        wp_set_current_user((int) $user->ID);
        $request->set_param('_mss_token_row_id', (int) $row->id);
        return true;
    }

    public static function staff_me($request) {
        $user = wp_get_current_user();
        return new WP_REST_Response(array('user' => self::public_user($user)), 200);
    }

    public static function staff_logout($request) {
        global $wpdb;
        $row_id = (int) $request->get_param('_mss_token_row_id');
        if ($row_id > 0) {
            $wpdb->update(
                self::token_table(),
                array('revoked_at' => gmdate('Y-m-d H:i:s')),
                array('id' => $row_id, 'revoked_at' => null),
                array('%s'),
                array('%d', '%s')
            );
        }
        return new WP_REST_Response(array('ok' => true, 'message' => 'Session logout ho gaya.'), 200);
    }
}

register_activation_hook(__FILE__, array('MSS_Shared_API', 'activate'));
MSS_Shared_API::init();
