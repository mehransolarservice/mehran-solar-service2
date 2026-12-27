<?php
/**
 * Static safety checks for the application shell.
 *
 * These checks are not a substitute for WordPress staging tests. They guard
 * against accidental second-database writes and premature technician access.
 */
$source = file_get_contents(__DIR__ . '/../includes/class-mrm-app-shell.php');
if ($source === false) {
    fwrite(STDERR, "Unable to read app shell source.\n");
    exit(1);
}

$checks = [
    'workspace registration is manager-gated' =>
        strpos($source, "if (!function_exists('mrm_can_manage_all_jobs') || !mrm_can_manage_all_jobs())") !== false,
    'dashboard rendering independently checks manager permission' =>
        strpos($source, "wp_die(esc_html__('You do not have permission to view this workspace.'") !== false,
    'frontend wrapper reuses existing Repair Manager shortcode' =>
        strpos($source, 'mrm_repair_manager_shortcode()') !== false,
    'technician frontend access remains blocked pending verified assignment scope' =>
        strpos($source, 'Technician access will be enabled after assignment-level access controls are verified.') !== false,
    'frontend app navigation is shown only to manager-level accounts' =>
        strpos($source, "is_user_logged_in() && function_exists('mrm_can_manage_all_jobs') && mrm_can_manage_all_jobs()") !== false,
    'module navigation checks each module capability' =>
        strpos($source, '!self::can($item[2])') !== false
        && strpos($source, '!current_user_can($link[2]) && !current_user_can(\'manage_options\')') !== false,
    'Solar Calculator navigation uses the live plugin capability' =>
        strpos($source, "['mehran-solar-calculator', 'Solar Quotes', 'msc_manage_calculator']") !== false,
    'existing Solar Calculator quotation table is reused read-only' =>
        strpos($source, "\$wpdb->prefix . 'msc_quotes'") !== false
        && strpos($source, "self::can('msc_manage_calculator')") !== false
        && strpos($source, "self::count_rows(\$quotes_table)") !== false,
    'finance figures are gated by the dedicated payment permission' =>
        strpos($source, "function_exists('mrm_can_manage_payments') && mrm_can_manage_payments()") !== false,
    'database table names use the active WordPress prefix' =>
        strpos($source, '$wpdb->prefix') !== false,
    'no table creation or migration is performed by the presentation shell' =>
        !preg_match('/\b(?:CREATE\s+TABLE|ALTER\s+TABLE|DROP\s+TABLE)\b/i', $source),
    'no direct database writes are performed by the presentation shell' =>
        !preg_match('/\$wpdb->(?:insert|update|delete|replace)\s*\(/i', $source),
    'WordPress admin chrome is hidden only on explicit workspace screens' =>
        strpos($source, 'if (!self::is_workspace_screen())') !== false
        && strpos($source, '#adminmenumain,#adminmenuback,#wpadminbar,#wpfooter { display:none!important; }') !== false,
    'workspace content expands into the hidden admin-menu area' =>
        strpos($source, '#wpcontent { margin-left:0!important; padding-left:20px; }') !== false,
    'responsive tablet and mobile layout rules exist' =>
        strpos($source, '@media(max-width:1100px)') !== false
        && strpos($source, '@media(max-width:782px)') !== false,
];

$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$passed) {
        $failed = true;
    }
}
exit($failed ? 1 : 0);
