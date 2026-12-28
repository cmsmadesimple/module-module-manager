<?php
/**
 * Schema planner and Installed page-view mutation checks.
 *
 * Usage:
 *   php Test/mm_module_dates_schema.php
 */
$root = dirname(__DIR__);
$helper = $root.'/lib/class.modmgr_module_dates.php';
$installed = $root.'/function.admin_installed.php';
$module = $root.'/ModuleManager.module.php';
if( !is_file($helper) ) {
    $helper = $root.'/modules/ModuleManager/lib/class.modmgr_module_dates.php';
    $installed = $root.'/modules/ModuleManager/function.admin_installed.php';
    $module = $root.'/modules/ModuleManager/ModuleManager.module.php';
}
if( !is_file($helper) || !is_file($installed) || !is_file($module) ) {
    fwrite(STDERR, "missing dates helper or Installed files\n");
    exit(1);
}

require_once $helper;

$fail = 0;
function mm_schema_fail($message)
{
    global $fail;
    fwrite(STDERR, $message."\n");
    $fail++;
}

function mm_schema_read($path)
{
    $src = @file_get_contents($path);
    if( $src === false ) {
        mm_schema_fail('cannot read '.$path);
        return '';
    }
    return $src;
}

$base = array('module_name', 'version', 'status', 'active');

$onlyInstall = modmgr_module_dates::missing_schema_columns(array_merge($base, array('install_date')));
if( in_array('install_date', $onlyInstall, true) ) {
    mm_schema_fail('partial schema with install_date must not plan adding install_date again');
}
if( !in_array('modified_date', $onlyInstall, true) ) {
    mm_schema_fail('partial schema with only install_date must add modified_date');
}

$onlyModified = modmgr_module_dates::missing_schema_columns(array_merge($base, array('modified_date')));
if( in_array('modified_date', $onlyModified, true) ) {
    mm_schema_fail('partial schema with modified_date must not plan adding modified_date again');
}
if( !in_array('install_date', $onlyModified, true) ) {
    mm_schema_fail('partial schema with only modified_date must add install_date');
}

$none = modmgr_module_dates::missing_schema_columns($base);
foreach( array('install_date', 'modified_date', 'install_date_src', 'modified_date_src') as $col ) {
    if( !in_array($col, $none, true) ) {
        mm_schema_fail('empty date schema should plan '.$col);
    }
}

$complete = modmgr_module_dates::missing_schema_columns(array_merge($base, array(
    'install_date', 'modified_date', 'install_date_src', 'modified_date_src'
)));
if( count($complete) ) {
    mm_schema_fail('complete schema should plan no new columns');
}

$partialSrc = modmgr_module_dates::missing_schema_columns(array_merge($base, array(
    'install_date', 'modified_date', 'install_date_src'
)));
if( $partialSrc !== array('modified_date_src') ) {
    mm_schema_fail('partial source schema should add only modified_date_src');
}

$installedSrc = mm_schema_read($installed);
if( strpos($installedSrc, 'ensure_schema') !== false ) {
    mm_schema_fail('Installed page view must not call ensure_schema');
}
if( strpos($installedSrc, 'backfill_missing_from_filesystem') !== false ) {
    mm_schema_fail('Installed page view must not persist filesystem backfill');
}
if( strpos($installedSrc, 'load_all_dates') === false ) {
    mm_schema_fail('Installed page view should still load stored dates');
}

$moduleSrc = mm_schema_read($module);
if( strpos($moduleSrc, 'ensure_schema') === false ) {
    mm_schema_fail('Install/Upgrade lifecycle should call ensure_schema');
}
if( strpos($moduleSrc, 'backfill_missing_from_filesystem') === false ) {
    mm_schema_fail('Install/Upgrade lifecycle should run controlled backfill');
}

$helperSrc = mm_schema_read($helper);
if( strpos($helperSrc, 'ExecuteSQLArray') === false ) {
    mm_schema_fail('schema helper should execute and check DDL results');
}
if( !preg_match('/foreach\(\s*array\(\s*\'install_date\',\s*\'modified_date\'\s*\)/', $helperSrc)
    && strpos($helperSrc, "array('install_date', 'modified_date')") === false ) {
    mm_schema_fail('schema helper should iterate date columns independently');
}

$resolved = modmgr_module_dates::resolve_display_dates('DefinitelyMissingModuleXYZ', array(
    'install_date' => '2026-12-08 10:00:00',
    'modified_date' => '2026-12-08 11:30:00',
    'install_date_src' => 'recorded',
    'modified_date_src' => 'recorded',
));
if( $resolved['install_date'] !== '2026-12-08 10:00:00' || $resolved['modified_date'] !== '2026-12-08 11:30:00' ) {
    mm_schema_fail('recorded non-null dates should be kept for display');
}

if( $fail ) {
    fwrite(STDERR, "FAILED $fail\n");
    exit(1);
}
echo "OK\n";
exit(0);
