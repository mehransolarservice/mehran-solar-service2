<?php
/**
 * Mehran Repair Manager — Application Workspace UI
 *
 * This module is loaded by the existing Mehran Repair Manager plugin.
 * It deliberately reuses the existing mrm_* tables and capability checks.
 *
 * @package MehranRepairManager
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('MRM_App_Shell', false)) {
    final class MRM_App_Shell {
        private const PAGE = 'mrm-app';
        private const SCREEN_PAGES = [
            'mehran-repair',
            'mrm-app',
            'mrm-add-job',
            'mrm-analytics',
            'mrm-inventory',
            'mrm-sms-settings',
            'mrm-settings',
            'mrm-system-health',
            'mrm-customer-requests',
            'mehran-solar-calculator',
        ];

        public static function boot(): void {
            add_action('admin_menu', [self::class, 'register_workspace'], 12);
            add_action('admin_notices', [self::class, 'render_workspace_nav'], 8);
            add_action('admin_enqueue_scripts', [self::class, 'enqueue_styles']);
            add_shortcode('mrm_application', [self::class, 'render_frontend_application']);
            add_action('wp_enqueue_scripts', [self::class, 'enqueue_frontend_styles']);
        }

        public static function register_workspace(): void {
            if (!function_exists('mrm_can_manage_all_jobs') || !mrm_can_manage_all_jobs()) {
                return;
            }

            add_submenu_page(
                'mehran-repair',
                __('Workspace Overview', 'mehran-repair-manager'),
                __('Overview', 'mehran-repair-manager'),
                'mrm_view_jobs',
                self::PAGE,
                [self::class, 'render_dashboard']
            );
        }

        private static function current_page(): string {
            return isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        }

        private static function is_workspace_screen(): bool {
            return in_array(self::current_page(), self::SCREEN_PAGES, true);
        }

        private static function can(string $capability): bool {
            // Do not treat Repair Manager access as blanket access to other
            // modules (for example Solar Calculator quotations).
            return current_user_can('manage_options') || current_user_can($capability);
        }

        private static function table_exists(string $table): bool {
            global $wpdb;
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
            return $found === $table;
        }

        private static function count_rows(string $table, string $where = '1=1'): int {
            global $wpdb;
            if (!self::table_exists($table)) {
                return 0;
            }
            // $where is an internal, fixed SQL fragment; never pass user input here.
            return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE {$where}");
        }

        private static function money(float $amount): string {
            return 'Rs ' . number_format_i18n($amount, 0);
        }

        public static function enqueue_styles(string $hook): void {
            if (!self::is_workspace_screen()) {
                return;
            }

            $css = '
            body.wp-admin { background:#f3f5f9; }
            /* App-like workspace: hide WordPress chrome only on the explicitly listed MRM screens. */
            #adminmenumain,#adminmenuback,#wpadminbar,#wpfooter { display:none!important; }
            #wpcontent { margin-left:0!important; padding-left:20px; }
            #wpbody { padding-top:0!important; }
            #wpbody-content { padding-bottom:24px; }
            body.folded #wpcontent { margin-left:0!important; }
            .mrm-workspace-nav{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:16px 0 20px;padding:12px 14px;background:#101d36;border-radius:14px;box-shadow:0 8px 24px rgba(15,23,42,.10)}
            .mrm-workspace-brand{display:flex;align-items:center;gap:10px;color:#fff;font-weight:800;letter-spacing:.2px;margin-right:auto}
            .mrm-workspace-brand img{width:34px;height:34px;object-fit:contain;background:#fff;border-radius:9px;padding:3px}
            .mrm-workspace-nav a{color:#e7edf7;text-decoration:none;padding:9px 12px;border-radius:9px;font-size:13px;font-weight:650;transition:background .15s ease,color .15s ease}
            .mrm-workspace-nav a:hover,.mrm-workspace-nav a.is-active{background:#d5a744;color:#101d36}
            .mrm-workspace-nav .mrm-account{margin-left:auto;border:1px solid rgba(255,255,255,.22);background:rgba(255,255,255,.07)}
            .mrm-app-page{max-width:1500px;margin:0 12px 30px 0}
            .mrm-app-hero{display:flex;justify-content:space-between;align-items:center;gap:18px;padding:26px 28px;background:linear-gradient(120deg,#101d36 0%,#1d3457 100%);color:#fff;border-radius:18px;margin:14px 0 22px;box-shadow:0 12px 28px rgba(16,29,54,.13)}
            .mrm-app-hero h1{color:#fff;font-size:25px;line-height:1.25;margin:0 0 7px;font-weight:800}
            .mrm-app-hero p{color:#d9e2f0;margin:0;font-size:14px}
            .mrm-app-hero .mrm-app-date{color:#f3d58d;font-size:13px;font-weight:700;white-space:nowrap}
            .mrm-app-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin:0 0 22px}
            .mrm-app-stat{background:#fff;border:1px solid #e6eaf0;border-radius:15px;padding:19px 20px;box-shadow:0 4px 16px rgba(15,23,42,.035);min-width:0}
            .mrm-app-stat .label{color:#64748b;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.55px}
            .mrm-app-stat .value{font-size:29px;font-weight:850;color:#14233d;margin-top:8px;line-height:1.15}
            .mrm-app-stat .hint{font-size:12px;color:#8793a5;margin-top:7px}
            .mrm-app-content{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(280px,1fr);gap:18px}
            .mrm-app-panel{background:#fff;border:1px solid #e6eaf0;border-radius:15px;padding:20px;box-shadow:0 4px 16px rgba(15,23,42,.035)}
            .mrm-app-panel h2{font-size:16px;color:#14233d;margin:0 0 15px;font-weight:800}
            .mrm-app-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
            .mrm-app-action{display:flex;align-items:center;gap:11px;padding:13px;border:1px solid #e7ebf1;border-radius:12px;text-decoration:none!important;color:#1c2b45!important;font-weight:700;background:#fbfcfe;transition:all .15s ease}
            .mrm-app-action:hover{border-color:#d5a744;background:#fffaf0;transform:translateY(-1px)}
            .mrm-app-action .ico{display:grid;place-items:center;width:36px;height:36px;border-radius:10px;background:#f5ecd8;color:#87651e;font-size:17px}
            .mrm-app-list{margin:0;padding:0;list-style:none}
            .mrm-app-list li{display:flex;justify-content:space-between;gap:12px;padding:12px 0;border-bottom:1px solid #edf0f4;color:#46556b;font-size:13px}
            .mrm-app-list li:last-child{border-bottom:0}
            .mrm-app-list strong{color:#14233d}
            .mrm-app-page .notice{border-radius:10px}
            .mrm-app-page .widefat{border:1px solid #e5eaf1;border-radius:12px;overflow:hidden}
            .mrm-app-page .widefat th{background:#f6f8fb;color:#42516a}
            .mrm-app-page input:not([type=checkbox]),.mrm-app-page select,.mrm-app-page textarea{border-radius:8px;border-color:#d9e0e9;min-height:38px}
            .mrm-app-page .button-primary{background:#142642;border-color:#142642;border-radius:8px;padding:4px 15px}
            .mrm-app-page .button-primary:hover{background:#d5a744;border-color:#d5a744;color:#14233d}
            @media(max-width:1100px){.mrm-app-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.mrm-app-content{grid-template-columns:1fr}}
            @media(max-width:782px){#wpcontent{padding-left:10px}.mrm-workspace-nav{margin:10px 0 14px;padding:10px}.mrm-workspace-brand{width:100%;margin:0 0 4px}.mrm-workspace-nav a{padding:8px 9px;font-size:12px}.mrm-app-page{margin-right:8px}.mrm-app-hero{padding:20px;align-items:flex-start;flex-direction:column}.mrm-app-hero h1{font-size:21px}.mrm-app-grid{gap:10px}.mrm-app-stat{padding:15px}.mrm-app-stat .value{font-size:24px}.mrm-app-actions{grid-template-columns:1fr}}
            @media(max-width:420px){.mrm-app-grid{grid-template-columns:1fr 1fr}.mrm-app-stat .value{font-size:21px}}
            ';
            wp_register_style('mrm-workspace-ui', false, [], '1.0.0');
            wp_enqueue_style('mrm-workspace-ui');
            wp_add_inline_style('mrm-workspace-ui', $css);
        }

        public static function render_workspace_nav(): void {
            if (!self::is_workspace_screen() || !function_exists('mrm_can_manage_all_jobs') || !mrm_can_manage_all_jobs()) {
                return;
            }

            $items = [
                ['mrm-app', 'Overview', 'mrm_view_jobs'],
                ['mehran-repair', 'Jobs', 'mrm_view_jobs'],
                ['mrm-add-job', 'New Job', 'mrm_edit_jobs'],
                ['mrm-inventory', 'Inventory', 'mrm_manage_inventory'],
                ['mrm-analytics', 'Reports', 'mrm_view_reports'],
                ['mrm-customer-requests', 'Customer Requests', 'mrm_edit_jobs'],
                ['mehran-solar-calculator', 'Solar Quotes', 'msc_manage_calculator'],
                ['mrm-settings', 'Settings', 'manage_repair_jobs'],
            ];

            $logo = function_exists('mrm_logo_url') ? mrm_logo_url() : '';
            echo '<nav class="mrm-workspace-nav" aria-label="Mehran Repair Manager workspace">';
            echo '<div class="mrm-workspace-brand">';
            if ($logo) {
                echo '<img src="' . esc_url($logo) . '" alt="" />';
            } else {
                echo '<span aria-hidden="true">☀</span>';
            }
            echo '<span>MEHRAN SOLAR SERVICE <small style="display:block;color:#c5d1e2;font-size:10px;font-weight:600">REPAIR MANAGER WORKSPACE</small></span></div>';

            foreach ($items as $item) {
                if (!self::can($item[2])) {
                    continue;
                }
                $url = admin_url('admin.php?page=' . rawurlencode($item[0]));
                $active = self::current_page() === $item[0] ? ' is-active' : '';
                echo '<a class="' . esc_attr(trim($active)) . '" href="' . esc_url($url) . '">' . esc_html($item[1]) . '</a>';
            }
            $user = wp_get_current_user();
            echo '<a class="mrm-account" href="' . esc_url(admin_url('profile.php')) . '">' . esc_html($user->display_name ?: 'Account') . '</a>';
            echo '<a class="mrm-account" href="' . esc_url(wp_logout_url(home_url('/'))) . '">Logout</a>';
            echo '</nav>';
        }

        public static function render_dashboard(): void {
            if (!function_exists('mrm_can_manage_all_jobs') || !mrm_can_manage_all_jobs()) {
                wp_die(esc_html__('You do not have permission to view this workspace.', 'mehran-repair-manager'));
            }

            global $wpdb;
            $jobs = $wpdb->prefix . 'mrm_jobs';
            $inventory = $wpdb->prefix . 'mrm_inventory';
            $requests = $wpdb->prefix . 'mrm_customer_requests';

            $total = self::count_rows($jobs);
            $active = self::count_rows($jobs, "status NOT IN ('Ready','Delivered','Delivered - Credit','Delivered - Free','Return')");
            $ready = self::count_rows($jobs, "status = 'Ready'");
            $today = 0;
            if (self::table_exists($jobs)) {
                $today = (int) $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(*) FROM {$jobs} WHERE received_date = %s",
                        function_exists('mrm_today') ? mrm_today() : current_time('Y-m-d')
                    )
                );
            }
            $pending_requests = self::count_rows($requests, "status = 'Pending'");
            $parts = self::count_rows($inventory);
            // Solar Calculator quotations remain in their original table; this is a
            // read-only summary and is visible only to users with its real capability.
            $quotes_table = $wpdb->prefix . 'msc_quotes';
            $can_quotes = self::can('msc_manage_calculator');
            $quotes_count = ($can_quotes && self::table_exists($quotes_table))
                ? self::count_rows($quotes_table)
                : 0;
            $can_finance = function_exists('mrm_can_manage_payments') && mrm_can_manage_payments();
            $unpaid = 0.0;
            $collected = 0.0;

            if ($can_finance && self::table_exists($jobs)) {
                $unpaid = (float) $wpdb->get_var("SELECT COALESCE(SUM(GREATEST(final_charges - amount_paid, 0)),0) FROM {$jobs} WHERE payment_status <> 'Paid'");
                $collected = (float) $wpdb->get_var("SELECT COALESCE(SUM(amount_paid),0) FROM {$jobs}");
            }

            $quick = [
                ['mehran-repair', '▤', 'View all jobs'],
                ['mrm-add-job', '＋', 'Create repair job'],
                ['mrm-inventory', '▦', 'Manage inventory'],
                ['mrm-analytics', '▥', 'Business reports'],
                ['mrm-customer-requests', '♙', 'Customer requests'],
                ['mehran-solar-calculator', '☀', 'Solar quotations'],
            ];

            echo '<div class="wrap mrm-app-page">';
            echo '<section class="mrm-app-hero"><div><h1>Business Workspace</h1><p>Repair jobs, customer requests and workshop operations — one connected system.</p></div><div class="mrm-app-date">' . esc_html(wp_date('l, j M Y')) . '</div></section>';

            echo '<section class="mrm-app-grid" aria-label="Business summary">';
            self::stat_card('Total repair jobs', number_format_i18n($total), 'All records in your existing Repair Manager');
            self::stat_card('Active jobs', number_format_i18n($active), 'Currently in progress');
            self::stat_card('Ready for delivery', number_format_i18n($ready), 'Awaiting customer collection');
            self::stat_card("Today's received jobs", number_format_i18n($today), 'Jobs received today');
            self::stat_card('Pending customer requests', number_format_i18n($pending_requests), 'Waiting for staff review');
            self::stat_card('Inventory items', number_format_i18n($parts), 'Parts and components');
            if ($can_quotes) {
                self::stat_card('Solar quotations', number_format_i18n($quotes_count), 'Saved in the existing Solar Calculator');
            }
            if ($can_finance) {
                self::stat_card('Outstanding balance', self::money($unpaid), 'Remaining customer balances');
                self::stat_card('Payments recorded', self::money($collected), 'Total amount received');
            }
            echo '</section>';

            echo '<section class="mrm-app-content"><div class="mrm-app-panel"><h2>Quick actions</h2><div class="mrm-app-actions">';
            foreach ($quick as $action) {
                if (!self::can(self::cap_for_page($action[0]))) {
                    continue;
                }
                echo '<a class="mrm-app-action" href="' . esc_url(admin_url('admin.php?page=' . rawurlencode($action[0]))) . '"><span class="ico">' . esc_html($action[1]) . '</span><span>' . esc_html($action[2]) . '</span></a>';
            }
            echo '</div></div>';

            echo '<div class="mrm-app-panel"><h2>Workshop overview</h2><ul class="mrm-app-list">';
            echo '<li><span>Active repair work</span><strong>' . esc_html(number_format_i18n($active)) . '</strong></li>';
            echo '<li><span>Ready for collection</span><strong>' . esc_html(number_format_i18n($ready)) . '</strong></li>';
            echo '<li><span>Customer requests to review</span><strong>' . esc_html(number_format_i18n($pending_requests)) . '</strong></li>';
            echo '<li><span>Inventory records</span><strong>' . esc_html(number_format_i18n($parts)) . '</strong></li>';
            echo '</ul><p style="margin:14px 0 0;color:#7b8798;font-size:12px">All figures are read from your existing WordPress Repair Manager database.</p></div></section>';
            echo '</div>';
        }

        public static function enqueue_frontend_styles(): void {
            if (!is_singular()) {
                return;
            }
            $post = get_post();
            if (!$post || !has_shortcode((string) $post->post_content, 'mrm_application')) {
                return;
            }

            $css = '
            .mrm-app-frontend{max-width:1500px;margin:20px auto 40px;padding:0 16px;color:#14233d;font-family:inherit}
            .mrm-app-frontend *{box-sizing:border-box}
            .mrm-app-frontend-head{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:18px 22px;background:linear-gradient(120deg,#101d36,#1d3457);border-radius:17px;color:#fff;box-shadow:0 12px 28px rgba(16,29,54,.13);margin-bottom:20px}
            .mrm-app-frontend-brand{display:flex;align-items:center;gap:12px;font-weight:850;letter-spacing:.2px}
            .mrm-app-frontend-brand .sun{display:grid;place-items:center;width:42px;height:42px;background:#d5a744;color:#14233d;border-radius:12px;font-size:23px}
            .mrm-app-frontend-brand small{display:block;color:#c5d1e2;font-size:10px;letter-spacing:1px;margin-top:3px}
            .mrm-app-frontend-links{display:flex;gap:8px;flex-wrap:wrap}
            .mrm-app-frontend-links a{color:#eaf0f8;text-decoration:none;font-size:12px;font-weight:700;padding:9px 11px;border-radius:9px;background:rgba(255,255,255,.08)}
            .mrm-app-frontend-links a:hover{background:#d5a744;color:#14233d}
            .mrm-app-frontend-body{background:#f4f6fa;border:1px solid #e7ebf1;border-radius:17px;padding:18px;min-height:420px}
            .mrm-app-frontend-body .mrm-fe-wrap{max-width:100%;margin:0 auto}
            .mrm-app-frontend-body .mrm-fe-wrap table{max-width:100%}
            .mrm-app-frontend-body .mrm-fe-wrap input,.mrm-app-frontend-body .mrm-fe-wrap select,.mrm-app-frontend-body .mrm-fe-wrap textarea{max-width:100%;border-radius:8px}
            .mrm-app-frontend-body .mrm-fe-wrap .button,.mrm-app-frontend-body .mrm-fe-wrap button{border-radius:8px}
            @media(max-width:760px){.mrm-app-frontend{padding:0 8px;margin:10px auto 24px}.mrm-app-frontend-head{align-items:flex-start;flex-direction:column;padding:16px}.mrm-app-frontend-links{width:100%}.mrm-app-frontend-links a{flex:1;text-align:center}.mrm-app-frontend-body{padding:10px;overflow-x:auto}}
            ';
            wp_register_style('mrm-frontend-app-shell', false, [], '1.0.0');
            wp_enqueue_style('mrm-frontend-app-shell');
            wp_add_inline_style('mrm-frontend-app-shell', $css);
        }

        public static function render_frontend_application(): string {
            if (!function_exists('mrm_repair_manager_shortcode')) {
                return '<div class="mrm-app-frontend">Repair Manager is not available. Please contact the administrator.</div>';
            }

            // Do not expose the legacy technician screen until assignment scoping is fixed and tested.
            if (is_user_logged_in() && (!function_exists('mrm_can_manage_all_jobs') || !mrm_can_manage_all_jobs())) {
                return '<div class="mrm-app-frontend"><div class="mrm-app-frontend-body">This application screen is currently available to authorized managers only. Technician access will be enabled after assignment-level access controls are verified.</div></div>';
            }

            $content = mrm_repair_manager_shortcode();
            $links = [
                ['mehran-repair', 'Jobs', 'mrm_view_jobs'],
                ['mrm-add-job', 'New Job', 'mrm_edit_jobs'],
                ['mrm-inventory', 'Inventory', 'mrm_manage_inventory'],
                ['mrm-analytics', 'Reports', 'mrm_view_reports'],
                ['mrm-customer-requests', 'Requests', 'mrm_edit_jobs'],
                ['mehran-solar-calculator', 'Solar Quotes', 'msc_manage_calculator'],
            ];

            $nav = '';
            if (is_user_logged_in() && function_exists('mrm_can_manage_all_jobs') && mrm_can_manage_all_jobs()) {
                foreach ($links as $link) {
                    if (!current_user_can($link[2]) && !current_user_can('manage_options')) {
                        continue;
                    }
                    $nav .= '<a href="' . esc_url(admin_url('admin.php?page=' . rawurlencode($link[0]))) . '">' . esc_html($link[1]) . '</a>';
                }
                $nav .= '<a href="' . esc_url(wp_logout_url(home_url('/'))) . '">Logout</a>';
            }

            return '<div class="mrm-app-frontend">'
                . '<header class="mrm-app-frontend-head"><div class="mrm-app-frontend-brand"><span class="sun" aria-hidden="true">☀</span><span>MEHRAN SOLAR SERVICE<small>REPAIR MANAGER APPLICATION</small></span></div>'
                . ($nav !== '' ? '<nav class="mrm-app-frontend-links" aria-label="Repair Manager navigation">' . $nav . '</nav>' : '')
                . '</header><main class="mrm-app-frontend-body">' . $content . '</main></div>';
        }

        private static function cap_for_page(string $page): string {
            $map = [
                'mrm-app' => 'mrm_view_jobs',
                'mehran-repair' => 'mrm_view_jobs',
                'mrm-add-job' => 'mrm_edit_jobs',
                'mrm-inventory' => 'mrm_manage_inventory',
                'mrm-analytics' => 'mrm_view_reports',
                'mrm-customer-requests' => 'mrm_edit_jobs',
                'mehran-solar-calculator' => 'msc_manage_calculator',
            ];
            return $map[$page] ?? 'mrm_view_jobs';
        }

        private static function stat_card(string $label, string $value, string $hint): void {
            echo '<article class="mrm-app-stat"><div class="label">' . esc_html($label) . '</div><div class="value">' . esc_html($value) . '</div><div class="hint">' . esc_html($hint) . '</div></article>';
        }
    }

    MRM_App_Shell::boot();
}
