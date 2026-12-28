<?php
/**
 * Check filesystem date evidence helper without printing secrets.
 *
 * Usage (module repo or CMSMS tree):
 *   php Test/mm_module_dates_filesystem.php
 */
$root = dirname(__DIR__);
$helper = $root.'/lib/class.modmgr_module_dates.php';
$cmsRoot = $root;
$cleanup = array();

if( !is_file($helper) ) {
    $helper = $root.'/modules/ModuleManager/lib/class.modmgr_module_dates.php';
}
if( !is_file($helper) ) {
    fwrite(STDERR, "missing dates helper\n");
    exit(1);
}

if( !is_dir($cmsRoot.'/modules/ModuleManager') && is_file($root.'/ModuleManager.module.php') ) {
    $cmsRoot = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'mm_dates_fs_'.getmypid();
    $modDir = $cmsRoot.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'ModuleManager';
    if( !is_dir($modDir) && !mkdir($modDir, 0775, true) && !is_dir($modDir) ) {
        fwrite(STDERR, "cannot create temp module tree\n");
        exit(1);
    }
    $src = $root.DIRECTORY_SEPARATOR.'ModuleManager.module.php';
    $dst = $modDir.DIRECTORY_SEPARATOR.'ModuleManager.module.php';
    if( !copy($src, $dst) ) {
        fwrite(STDERR, "cannot stage ModuleManager.module.php for test\n");
        exit(1);
    }
    $cleanup[] = $dst;
    $cleanup[] = $modDir;
    $cleanup[] = dirname($modDir);
    $cleanup[] = $cmsRoot;
}

if( !defined('CMS_ROOT_PATH') ) define('CMS_ROOT_PATH', $cmsRoot);

require_once $helper;

$fail = 0;
$evidence = modmgr_module_dates::filesystem_evidence('ModuleManager');
if( empty($evidence['oldest']) || empty($evidence['newest']) ) {
    fwrite(STDERR, "ModuleManager filesystem evidence missing\n");
    $fail++;
}
if( !empty($evidence['oldest']) && !empty($evidence['newest']) && $evidence['oldest'] > $evidence['newest'] ) {
    fwrite(STDERR, "oldest mtime is after newest mtime\n");
    $fail++;
}

$missing = modmgr_module_dates::filesystem_evidence('DefinitelyMissingModuleXYZ');
if( !empty($missing['oldest']) || !empty($missing['newest']) ) {
    fwrite(STDERR, "missing module should have no filesystem dates\n");
    $fail++;
}

$norm = modmgr_module_dates::normalize_db_datetime('0000-00-00 00:00:00');
if( $norm !== null ) {
    fwrite(STDERR, "zero datetime should normalize to null\n");
    $fail++;
}

foreach( $cleanup as $path ) {
    if( is_file($path) ) {
        @unlink($path);
    }
    elseif( is_dir($path) ) {
        @rmdir($path);
    }
}

if( $fail ) {
    fwrite(STDERR, "FAILED $fail\n");
    exit(1);
}
echo "OK\n";
exit(0);
