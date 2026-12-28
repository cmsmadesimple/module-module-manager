<?php
/**
 * Resolve Module Manager icon URLs without printing secrets.
 *
 * Usage (module repo or CMSMS tree):
 *   php Test/mm_module_icons_resolve.php
 */
$root = dirname(__DIR__);
$helper = $root.'/lib/class.modmgr_module_icons.php';
$cmsRoot = $root;
$cleanup = array();

if( !is_file($helper) ) {
    $helper = $root.'/modules/ModuleManager/lib/class.modmgr_module_icons.php';
    $cmsRoot = $root;
}
if( !is_file($helper) ) {
    fwrite(STDERR, "missing icon helper\n");
    exit(1);
}

// Split module repos keep files at repo root. Icon lookup still uses
// CMS_ROOT_PATH/modules/ModuleManager, so build a throwaway CMSMS-like tree.
if( !is_dir($cmsRoot.'/modules/ModuleManager') && is_file($root.'/ModuleManager.module.php') ) {
    $cmsRoot = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'mm_icon_resolve_'.getmypid();
    $modDir = $cmsRoot.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'ModuleManager'.DIRECTORY_SEPARATOR.'images';
    if( !is_dir($modDir) && !mkdir($modDir, 0775, true) && !is_dir($modDir) ) {
        fwrite(STDERR, "cannot create temp module icon tree\n");
        exit(1);
    }
    $srcIcon = $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.png';
    $dstIcon = $modDir.DIRECTORY_SEPARATOR.'icon.png';
    if( !is_file($srcIcon) || !copy($srcIcon, $dstIcon) ) {
        fwrite(STDERR, "cannot stage ModuleManager icon for test\n");
        exit(1);
    }
    $cleanup[] = $dstIcon;
    $cleanup[] = $modDir;
    $cleanup[] = dirname($modDir);
    $cleanup[] = dirname(dirname($modDir));
    $cleanup[] = $cmsRoot;
}

if( !defined('CMS_ROOT_PATH') ) {
    define('CMS_ROOT_PATH', $cmsRoot);
}
if( !defined('CMS_ROOT_URL') ) {
    define('CMS_ROOT_URL', 'https://example.test');
}

require_once $helper;

$fail = 0;
$default = modmgr_module_icons::default_url();
if( strpos($default, '/modules/ModuleManager/images/icon.png') === false ) {
    fwrite(STDERR, "default icon URL unexpected\n");
    $fail++;
}

$local = modmgr_module_icons::local_file('ModuleManager');
if( !$local || !is_file($local) ) {
    fwrite(STDERR, "ModuleManager local icon missing\n");
    $fail++;
}

$url = modmgr_module_icons::url_for('ModuleManager', false);
if( strpos($url, '/modules/ModuleManager/images/icon.') === false ) {
    fwrite(STDERR, "ModuleManager URL did not prefer local icon\n");
    $fail++;
}

$missing = modmgr_module_icons::url_for('DefinitelyMissingModuleXYZ', false);
if( $missing !== $default ) {
    fwrite(STDERR, "missing module should use default icon\n");
    $fail++;
}

$unsafe = modmgr_module_icons::url_for('../etc', false);
if( $unsafe !== $default ) {
    fwrite(STDERR, "unsafe module name should use default icon\n");
    $fail++;
}

$repo = modmgr_module_icons::url_for_repo('ModuleManager', 'https://cdn.example.test/modules/ModuleManager/icon.png');
if( strpos($repo, '/modules/ModuleManager/images/icon.') === false ) {
    fwrite(STDERR, "repository icon should not override a local module icon\n");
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
