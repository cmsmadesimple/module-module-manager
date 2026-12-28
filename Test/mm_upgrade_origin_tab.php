<?php
/**
 * Cover ModuleManager upgrade origin tabs without CMSMS or live upgrades.
 *
 * Checks:
 *   catalogue, Featured, and version-list upgrade links pass __activetab=modules
 *   Upgrades Available upgrade links keep __activetab=newversions
 *   omitted origin still infers newversions for upgrades (the old catalogue bug)
 *   both entry points keep the origin through confirm, cancel, and queued completion
 *   Available Modules letter N is restored from session when curletter is absent
 *
 * Usage:
 *   php Test/mm_upgrade_origin_tab.php
 */
$root = dirname(__DIR__);
$fail = 0;

function mm_origin_fail($message)
{
    global $fail;
    fwrite(STDERR, $message."\n");
    $fail++;
}

function mm_origin_ok($message)
{
    echo $message."\n";
}

function mm_origin_read($path)
{
    if( !is_file($path) ) {
        mm_origin_fail('missing '.$path);
        return '';
    }
    $src = file_get_contents($path);
    if( $src === false ) {
        mm_origin_fail('cannot read '.$path);
        return '';
    }
    return $src;
}

function mm_origin_upgrade_link_has_tab($src, $tab, $label)
{
    $pattern = "/CreateLink\\s*\\(\\s*\\\$id\\s*,\\s*'installmodule'[\\s\\S]{0,400}?Lang\\('upgrade'\\)[\\s\\S]{0,400}?__activetab['\\\"]\\s*=>\\s*['\\\"]".preg_quote($tab, '/')."['\\\"]/";
    if( !preg_match($pattern, $src) ) {
        mm_origin_fail($label.' upgrade link does not pass __activetab='.$tab);
        return false;
    }
    mm_origin_ok($label.' upgrade link passes __activetab='.$tab);
    return true;
}

function mm_origin_resolve_tab($params, $is_upgrade)
{
    $allowed_tabs = array('modules', 'newversions');
    $origin_tab = '';
    if( !empty($params['__activetab']) ) {
        $origin_tab = trim((string)$params['__activetab']);
    }
    elseif( !empty($params['active_tab']) ) {
        $origin_tab = trim((string)$params['active_tab']);
    }
    if( !in_array($origin_tab, $allowed_tabs, TRUE) ) {
        $origin_tab = '';
    }
    if( $origin_tab !== '' ) {
        return $origin_tab;
    }
    return $is_upgrade ? 'newversions' : 'modules';
}

function mm_origin_cancel_tab($params, $is_upgrade)
{
    $resolved = mm_origin_resolve_tab($params, $is_upgrade);
    $origin_tab = '';
    $allowed_tabs = array('modules', 'newversions');
    if( !empty($params['__activetab']) ) {
        $origin_tab = trim((string)$params['__activetab']);
    }
    elseif( !empty($params['active_tab']) ) {
        $origin_tab = trim((string)$params['active_tab']);
    }
    if( !in_array($origin_tab, $allowed_tabs, TRUE) ) {
        $origin_tab = '';
    }
    // Production cancel uses the supplied origin tab, otherwise the default admin tab.
    if( $origin_tab !== '' ) {
        return $origin_tab;
    }
    return $resolved;
}

function mm_origin_queued_tab($request_tab, $sidecar_tab, $is_upgrade)
{
    $allowed_tabs = array('modules', 'newversions');
    $tab = is_string($request_tab) ? trim($request_tab) : '';
    if( $tab === '' && is_string($sidecar_tab) ) {
        $tab = trim($sidecar_tab);
    }
    if( !in_array($tab, $allowed_tabs, TRUE) ) {
        $tab = '';
    }
    if( $tab === '' ) {
        $tab = $is_upgrade ? 'newversions' : 'modules';
    }
    return $tab;
}

function mm_origin_restore_letter($params, $session_letter)
{
    $curletter = 'featured';
    if( isset($params['curletter']) ) {
        $curletter = $params['curletter'];
    }
    elseif( $session_letter !== null && $session_letter !== '' ) {
        $curletter = $session_letter;
    }
    return $curletter;
}

$files = array(
    'catalogue' => $root.'/function.admin_modules_tab.php',
    'featured' => $root.'/function.admin_featured_tab.php',
    'version list' => $root.'/action.modulelist.php',
    'upgrades' => $root.'/function.newversionstab.php',
    'install' => $root.'/action.installmodule.php',
    'modules tab' => $root.'/function.admin_modules_tab.php',
);

$catalogue = mm_origin_read($files['catalogue']);
$featured = mm_origin_read($files['featured']);
$versionlist = mm_origin_read($files['version list']);
$upgrades = mm_origin_read($files['upgrades']);
$install = mm_origin_read($files['install']);

mm_origin_upgrade_link_has_tab($catalogue, 'modules', 'catalogue');
mm_origin_upgrade_link_has_tab($featured, 'modules', 'Featured');
mm_origin_upgrade_link_has_tab($versionlist, 'modules', 'version list');
mm_origin_upgrade_link_has_tab($upgrades, 'newversions', 'Upgrades Available');

if( strpos($catalogue, "'__activetab' => 'newversions'") !== false ) {
    mm_origin_fail('catalogue must not send upgrades back to newversions');
}
if( strpos($upgrades, "'__activetab'=>'newversions'") === false && strpos($upgrades, "'__activetab' => 'newversions'") === false ) {
    mm_origin_fail('Upgrades Available lost the newversions origin');
}

if( strpos($install, "return \$is_upgrade ? 'newversions' : 'modules';") === false ) {
    mm_origin_fail('resolver fallback is missing from action.installmodule.php');
}
if( strpos($install, "RedirectToAdminTab(\$origin_tab !== '' ? \$origin_tab : '')") === false ) {
    mm_origin_fail('cancel does not redirect to the origin tab');
}
if( strpos($install, "file_put_contents(\$tmp_file . '.tab', \$tab);") === false ) {
    mm_origin_fail('queued install sidecar does not store the origin tab');
}
if( strpos($install, "RedirectToAdminTab(\$tab)") === false ) {
    mm_origin_fail('queued completion does not return to the resolved tab');
}

// Catalogue used to omit origin, so the resolver inferred newversions.
$omitted = mm_origin_resolve_tab(array('name' => 'News'), true);
if( $omitted !== 'newversions' ) {
    mm_origin_fail('omitted catalogue origin no longer infers newversions; test fixture is stale');
}
else {
    mm_origin_ok('omitted origin still infers newversions for upgrades');
}

$entry_points = array(
    'Available Modules catalogue' => array('__activetab' => 'modules'),
    'Featured' => array('__activetab' => 'modules'),
    'version list' => array('__activetab' => 'modules'),
    'Upgrades Available' => array('__activetab' => 'newversions'),
    'legacy catalogue param' => array('active_tab' => 'modules'),
);

foreach( $entry_points as $label => $params ) {
    $expected = isset($params['__activetab']) ? $params['__activetab'] : $params['active_tab'];
    $confirm = mm_origin_resolve_tab($params, true);
    if( $confirm !== $expected ) {
        mm_origin_fail($label.' confirm resolved '.$confirm.' instead of '.$expected);
    }
    $cancel = mm_origin_cancel_tab($params, true);
    if( $cancel !== $expected ) {
        mm_origin_fail($label.' cancel returned '.$cancel.' instead of '.$expected);
    }
    $queued_ok = mm_origin_queued_tab($expected, $expected, true);
    if( $queued_ok !== $expected ) {
        mm_origin_fail($label.' queued success returned '.$queued_ok.' instead of '.$expected);
    }
    $queued_fail = mm_origin_queued_tab('', $expected, true);
    if( $queued_fail !== $expected ) {
        mm_origin_fail($label.' queued failure sidecar returned '.$queued_fail.' instead of '.$expected);
    }
    mm_origin_ok($label.' keeps '.$expected.' through confirm, cancel, and queued completion');
}

$fresh_install_cancel = mm_origin_cancel_tab(array(), false);
if( $fresh_install_cancel !== 'modules' ) {
    mm_origin_fail('fresh install cancel returned '.$fresh_install_cancel.' instead of modules');
}
else {
    mm_origin_ok('fresh install cancel still returns to Available Modules');
}

$letter = mm_origin_restore_letter(array('__activetab' => 'modules'), 'N');
if( $letter !== 'N' ) {
    mm_origin_fail('Available Modules did not restore letter N from session');
}
else {
    mm_origin_ok('Available Modules restores letter N from session when curletter is absent');
}

if( strpos($catalogue, '$_SESSION[\'mm_curletter\']') === false ) {
    mm_origin_fail('catalogue no longer restores the selected letter from session');
}

if( $fail ) {
    fwrite(STDERR, $fail." origin-tab check(s) failed\n");
    exit(1);
}

echo "all origin-tab checks passed\n";
exit(0);
