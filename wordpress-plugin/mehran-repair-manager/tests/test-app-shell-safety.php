<?php
/**
 * Static safety checks for the application shell.
 *
 * These checks are not a substitute for WordPress staging tests. They guard
 * against accidentally changing the shell into a second data store or
 * exposing the manager workspace to technician accounts.
 */
$source = file_get_contents(__DIR__ . '/../includes/class-mrm-app-shell.php');
if ($source === false) {
    fwrite(STDERR, "Unable to read app shell source.\n");
    exit(1);
}

$checks = [
    'workspace registration requires manager-level access' =>
        strpos($source, "mrm_can_manage_all_jobs()") !== false,
    'frontend wrapper reuses existing Repair Manager shortcode' =>
        strpos($source, "mrm_repair_manager_shortcode()") !== false,
    'technician frontend access remains blocked pending scope fix' =>
        strpos($source, 'Technician access will be enabled after assignment-level access controls are verified.') !== false,
    'module navigation does not inherit blanket Repair Manager access' =>
        strpos($source, "return current_user_can('manage_options') || current_user_can(\$capability);") !== false,
    'frontend module links require their own capability' =>
        strpos($source, "&& !current_user_can('manage_repair_jobs')") === false,
    'workspace navigation CSS contains a real newline separator' =>
        strpos($source, "}\\n            .mrm-workspace-nav .mrm-account") === false,
    'WordPress admin chrome is hidden only by this workspace stylesheet' =>
        strpos($source, '#adminmenumain,#adminmenuback,#wpadminbar,#wpfooter { display:none!important; }') !== false,
    'workspace content expands into the hidden admin-menu area' =>
        strpos($source, '#wpcontent { margin-left:0!important; padding-left:20px; }') !== false,
    'database table names use the active WordPress prefix' =>
        strpos($source, '$wpdb->prefix') !== false,
    'no table creation or migration is performed by the shell' =>
        !preg_match('/\\b(?:CREATE\\s+TABLE|ALTER\\s+TABLE|DROP\\s+TABLE)\\b/i', $source),
    'no direct data mutation is performed by the shell' =>
        !preg_match('/\\$wpdb->(?:insert|update|delete|replace)\\s*\\(/i', $source),
];

$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    if (!$passed) {
        $failed = true;
    }
}
exit($failed ? 1 : 0);
