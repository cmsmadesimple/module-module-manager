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
$fail = 0;

if( !is_file($helper) ) {
    $helper = $root.'/modules/ModuleManager/lib/class.modmgr_module_icons.php';
    $cmsRoot = $root;
}
if( !is_file($helper) ) {
    fwrite(STDERR, "missing icon helper\n");
    exit(1);
}

function mm_icon_fail($message)
{
    global $fail;
    fwrite(STDERR, $message."\n");
    $fail++;
}

function mm_icon_stage_file($path, $contents, array &$cleanup)
{
    $dir = dirname($path);
    if( !is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir) ) {
        fwrite(STDERR, "cannot create ".$dir."\n");
        exit(1);
    }
    if( file_put_contents($path, $contents) === false ) {
        fwrite(STDERR, "cannot write ".$path."\n");
        exit(1);
    }
    $cleanup[] = $path;
    $cleanup[] = $dir;
}

// Split module repos keep files at repo root. Icon lookup still uses
// CMS_ROOT_PATH/modules/ModuleManager, so build a throwaway CMSMS-like tree.
if( !is_dir($cmsRoot.'/modules/ModuleManager') && is_file($root.'/ModuleManager.module.php') ) {
    $cmsRoot = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'mm_icon_resolve_'.getmypid();
    $srcIcon = $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.png';
    $iconBytes = is_file($srcIcon) ? file_get_contents($srcIcon) : '';
    if( $iconBytes === false || $iconBytes === '' ) {
        fwrite(STDERR, "cannot stage ModuleManager icon for test\n");
        exit(1);
    }
    mm_icon_stage_file($cmsRoot.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'ModuleManager'.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.png', $iconBytes, $cleanup);
    mm_icon_stage_file($cmsRoot.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'News'.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.png', $iconBytes, $cleanup);
    $cleanup[] = $cmsRoot.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'ModuleManager';
    $cleanup[] = $cmsRoot.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'News';
    $cleanup[] = $cmsRoot.DIRECTORY_SEPARATOR.'modules';
    $cleanup[] = $cmsRoot;
}

$stubbedSmartRoot = false;
if( !class_exists('cms_config', false) ) {
    class cms_config
    {
        private static $instance;

        public static function get_instance()
        {
            if( !self::$instance ) self::$instance = new self();
            return self::$instance;
        }

        public function smart_root_url()
        {
            return 'https://admin.example.test';
        }
    }
    $stubbedSmartRoot = true;
}

if( !defined('CMS_ROOT_PATH') ) {
    define('CMS_ROOT_PATH', $cmsRoot);
}
if( !defined('CMS_ROOT_URL') ) {
    define('CMS_ROOT_URL', $stubbedSmartRoot ? 'http://public.example.test' : 'https://example.test');
}

require_once $helper;

$expectedRoot = null;
if( class_exists('cms_config') ) {
    try {
        $config = cms_config::get_instance();
        if( is_object($config) && method_exists($config, 'smart_root_url') ) {
            $expectedRoot = rtrim((string)$config->smart_root_url(), '/');
        }
    }
    catch( \Throwable $e ) {
        $expectedRoot = null;
    }
}
if( $expectedRoot === null || $expectedRoot === '' ) {
    $expectedRoot = defined('CMS_ROOT_URL') ? rtrim((string)CMS_ROOT_URL, '/') : '';
}

$default = modmgr_module_icons::default_url();
if( strpos($default, '/modules/ModuleManager/images/icon.png') === false ) {
    mm_icon_fail('default icon URL unexpected');
}
if( $expectedRoot !== '' && strpos($default, $expectedRoot.'/') !== 0 ) {
    mm_icon_fail('default icon URL did not use the request-aware root');
}
if( $stubbedSmartRoot ) {
    if( strpos($default, 'https://admin.example.test/') !== 0 ) {
        mm_icon_fail('HTTPS admin root was not used for the bundled icon');
    }
    if( strpos($default, 'http://public.example.test/') === 0 ) {
        mm_icon_fail('HTTP public root leaked into the bundled icon URL');
    }
}

$local = modmgr_module_icons::local_file('ModuleManager');
if( !$local || !is_file($local) ) {
    mm_icon_fail('ModuleManager local icon missing');
}

$url = modmgr_module_icons::url_for('ModuleManager', false);
if( strpos($url, '/modules/ModuleManager/images/icon.') === false ) {
    mm_icon_fail('ModuleManager URL did not prefer local icon');
}
if( $expectedRoot !== '' && strpos($url, $expectedRoot.'/') !== 0 ) {
    mm_icon_fail('local icon URL did not use the request-aware root');
}
if( $stubbedSmartRoot && strpos($url, 'http://public.example.test/') === 0 ) {
    mm_icon_fail('HTTP public root leaked into the local icon URL');
}

$missing = modmgr_module_icons::url_for('DefinitelyMissingModuleXYZ', false);
if( $missing !== $default ) {
    mm_icon_fail('missing module should use default icon');
}

$unsafe = modmgr_module_icons::url_for('../etc', false);
if( $unsafe !== $default ) {
    mm_icon_fail('unsafe module name should use default icon');
}

$repo = modmgr_module_icons::url_for_repo('ModuleManager', 'https://cdn.example.test/modules/ModuleManager/icon.png');
if( strpos($repo, '/modules/ModuleManager/images/icon.') === false ) {
    mm_icon_fail('repository icon should not override a local module icon');
}

$installedMarkup = modmgr_module_icons::markup('DefinitelyMissingModuleXYZ');
if( strpos($installedMarkup, 'cdn.cmsmadesimple.org') !== false ) {
    mm_icon_fail('Installed markup must not request a remote icon');
}
if( strpos($installedMarkup, '/modules/ModuleManager/images/icon.png') === false ) {
    mm_icon_fail('Installed markup should use the bundled fallback');
}

$newsLocal = modmgr_module_icons::local_file('News');
if( !$newsLocal ) {
    $newsIcon = CMS_ROOT_PATH.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'News'.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.png';
    $srcIcon = is_file($root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.png')
        ? $root.DIRECTORY_SEPARATOR.'images'.DIRECTORY_SEPARATOR.'icon.png'
        : $local;
    if( $srcIcon && is_file($srcIcon) ) {
        mm_icon_stage_file($newsIcon, file_get_contents($srcIcon), $cleanup);
        $newsLocal = modmgr_module_icons::local_file('News');
    }
}
if( !$newsLocal ) {
    mm_icon_fail('News local icon missing for upgrades error-row test');
}
else {
    $repoIcon = 'https://cdn.example.test/modules/News/icon.png';
    $upgradeRow = array(
        'name' => 'News',
        'icon' => $repoIcon,
        'version' => '9.9.9',
    );
    $onerow = new stdClass();
    foreach( $upgradeRow as $key => $val ) {
        $onerow->$key = $val;
    }
    $onerow->rawname = $upgradeRow['name'];
    $onerow->error = 'module object failed to load';

    $resolved = modmgr_module_icons::url_for_repo($onerow->rawname, $onerow->icon);
    if( strpos($resolved, '/modules/News/images/icon.') === false ) {
        mm_icon_fail('upgrade error row did not prefer the local News icon');
    }
    if( strpos($resolved, $repoIcon) !== false ) {
        mm_icon_fail('upgrade error row kept the repository icon over a local icon');
    }

    $html = modmgr_module_icons::smarty_function(array(
        'name' => $onerow->rawname,
        'repo' => $onerow->icon,
    ), null);
    if( strpos($html, '/modules/News/images/icon.') === false ) {
        mm_icon_fail('upgrade error-row markup did not use the local News icon');
    }
    if( strpos($html, $repoIcon) !== false ) {
        mm_icon_fail('upgrade error-row markup used the repository icon');
    }
    if( strpos($html, '<img ') !== 0 ) {
        mm_icon_fail('upgrade error-row markup did not emit an image tag');
    }
}

$remoteOnly = modmgr_module_icons::url_for_repo('DefinitelyMissingModuleXYZ', 'https://cdn.example.test/modules/DefinitelyMissingModuleXYZ/icon.png');
if( $remoteOnly !== 'https://cdn.example.test/modules/DefinitelyMissingModuleXYZ/icon.png' ) {
    mm_icon_fail('missing local icon should keep a valid repository icon');
}

$jsRepo = modmgr_module_icons::url_for_repo('DefinitelyMissingModuleXYZ', 'javascript:alert(1)');
if( strpos($jsRepo, 'javascript:') !== false ) {
    mm_icon_fail('unsafe repository icon URL was accepted');
}

$svgModule = 'SvgOnlyModuleXYZ';
$svgPath = CMS_ROOT_PATH.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.$svgModule.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.'icon.svg';
$svgMarkup = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"></svg>';
mm_icon_stage_file($svgPath, $svgMarkup, $cleanup);
$cleanup[] = CMS_ROOT_PATH.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.$svgModule;
$svgLocal = modmgr_module_icons::local_file($svgModule);
if( !$svgLocal || str_replace('\\', '/', $svgLocal) !== str_replace('\\', '/', $svgPath) ) {
    mm_icon_fail('SVG-only module did not resolve assets/icon.svg');
}
$svgUrl = modmgr_module_icons::url_for($svgModule, false);
if( strpos($svgUrl, '/modules/'.$svgModule.'/assets/icon.svg') === false ) {
    mm_icon_fail('SVG-only module URL did not use assets/icon.svg');
}
if( $svgUrl === $default ) {
    mm_icon_fail('SVG-only module fell back to the bundled ModuleManager icon');
}
$svgInstalled = modmgr_module_icons::markup($svgModule);
if( strpos($svgInstalled, '/modules/'.$svgModule.'/assets/icon.svg') === false ) {
    mm_icon_fail('Installed markup did not use the SVG-only module icon');
}
if( strpos($svgInstalled, 'cdn.cmsmadesimple.org') !== false ) {
    mm_icon_fail('Installed SVG markup must not request a remote icon');
}

$modulelist = $root.'/action.modulelist.php';
if( !is_file($modulelist) ) {
    $modulelist = $root.'/modules/ModuleManager/action.modulelist.php';
}
if( !is_file($modulelist) ) {
    mm_icon_fail('action.modulelist.php missing for version-row icon test');
}
else {
    $modulelistSrc = file_get_contents($modulelist);
    if( $modulelistSrc === false || strpos($modulelistSrc, '$onerow->icon = $row[\'icon\'] ?? \'\';') === false ) {
        mm_icon_fail('version rows do not copy the repository icon onto the template object');
    }
}

$versionModule = 'RepoIconOnlyModXYZ';
$versionRepoIcon = 'https://repo.test/custom.png';
$versionRow = array(
    'name' => $versionModule,
    'icon' => $versionRepoIcon,
    'version' => '1.0.0',
);
$versionObj = new stdClass();
$versionObj->name = $versionRow['name'];
$versionObj->icon = $versionRow['icon'] ?? '';
if( $versionObj->icon !== $versionRepoIcon ) {
    mm_icon_fail('version-row object did not keep the supplied repository icon');
}
$versionResolved = modmgr_module_icons::url_for_repo($versionObj->name, $versionObj->icon);
if( $versionResolved !== $versionRepoIcon ) {
    mm_icon_fail('version-row helper did not keep the supplied repository icon');
}
$versionHtml = modmgr_module_icons::smarty_function(array(
    'name' => $versionObj->name,
    'repo' => $versionObj->icon,
), null);
if( strpos($versionHtml, $versionRepoIcon) === false ) {
    mm_icon_fail('version-row markup did not use the supplied repository icon');
}
if( strpos($versionHtml, 'cdn.cmsmadesimple.org/modules/'.$versionModule.'/') !== false ) {
    mm_icon_fail('version-row markup replaced the supplied repository icon with the CDN path');
}

$showmoduleTpl = $root.'/templates/showmodule.tpl';
if( !is_file($showmoduleTpl) ) {
    $showmoduleTpl = $root.'/modules/ModuleManager/templates/showmodule.tpl';
}
if( !is_file($showmoduleTpl) ) {
    mm_icon_fail('showmodule.tpl missing for version-row icon test');
}
else {
    $showmoduleSrc = file_get_contents($showmoduleTpl);
    if( $showmoduleSrc === false || strpos($showmoduleSrc, 'repo=$entry->icon') === false ) {
        mm_icon_fail('version-list template does not pass the repository icon to {module_icon}');
    }
}

$cleanupFiles = array();
$cleanupDirs = array();
foreach( $cleanup as $path ) {
    if( is_file($path) ) {
        $cleanupFiles[] = $path;
    }
    elseif( is_dir($path) ) {
        $cleanupDirs[] = $path;
    }
}
foreach( $cleanupFiles as $path ) {
    @unlink($path);
}
usort($cleanupDirs, function($a, $b) {
    return strlen($b) - strlen($a);
});
foreach( $cleanupDirs as $path ) {
    if( is_dir($path) ) {
        @rmdir($path);
    }
}

if( $fail ) {
    fwrite(STDERR, "FAILED $fail\n");
    exit(1);
}
echo "OK\n";
exit(0);
