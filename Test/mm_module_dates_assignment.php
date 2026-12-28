<?php
/**
 * Regression: Installed date assignment must work with non-null dates.
 *
 * Current core CmsModuleInfo rejects unknown members with CMSEX_INVALIDMEMBER.
 * Later core may already expose install_date / modified_date on CmsExtendedModuleInfo.
 *
 * Usage:
 *   php Test/mm_module_dates_assignment.php
 *   php Test/mm_module_dates_assignment.php --core-dates
 */
$root = dirname(__DIR__);
$infoClass = $root.'/lib/class.ModuleManagerModuleInfo.php';
if( !is_file($infoClass) ) {
    $infoClass = $root.'/modules/ModuleManager/lib/class.ModuleManagerModuleInfo.php';
}
if( !is_file($infoClass) ) {
    fwrite(STDERR, "missing ModuleManagerModuleInfo\n");
    exit(1);
}

$coreDates = in_array('--core-dates', $argv, true);

class CmsLogicException extends Exception
{
    public function __construct($msgid, $a = null, $b = null)
    {
        parent::__construct((string)$msgid);
    }
}

class CmsModuleInfo implements ArrayAccess
{
    private static $_keys = array('name','version','depends','mincmsversion','author','authoremail','help','about',
                                  'lazyloadadmin','lazyloadfrontend','changelog','ver_compatible','dir','writable','root_writable',
                                  'description','has_meta','has_custom','notavailable');
    private $_data = array();

    #[\ReturnTypeWillChange]
    public function OffsetGet($key)
    {
        if( !in_array($key, self::$_keys) ) throw new CmsLogicException('CMSEX_INVALIDMEMBER', null, $key);
        return isset($this->_data[$key]) ? $this->_data[$key] : null;
    }

    public function OffsetSet($key, $value) : void
    {
        if( !in_array($key, self::$_keys) ) throw new CmsLogicException('CMSEX_INVALIDMEMBER', null, $key);
        $this->_data[$key] = $value;
    }

    public function OffsetExists($key) : bool
    {
        if( !in_array($key, self::$_keys) ) throw new CmsLogicException('CMSEX_INVALIDMEMBER', null, $key);
        return isset($this->_data[$key]);
    }

    public function OffsetUnset($key) : void
    {
    }
}

class CmsExtendedModuleInfo extends CmsModuleInfo
{
    private static $_ekeys_base = array('installed','status','active','system_module','installed_version','admin_only',
                                        'allow_fe_lazyload','allow_admin_lazyload','dependants','can_deactivate',
                                        'can_uninstall','missingdeps');
    private $_edata = array();
    private $_core_dates = false;

    public function __construct($core_dates = false)
    {
        $this->_core_dates = (bool)$core_dates;
    }

    private function ekeys()
    {
        $keys = self::$_ekeys_base;
        if( $this->_core_dates ) {
            $keys[] = 'install_date';
            $keys[] = 'modified_date';
            $keys[] = 'install_date_src';
            $keys[] = 'modified_date_src';
        }
        return $keys;
    }

    #[\ReturnTypeWillChange]
    public function OffsetGet($key)
    {
        if( !in_array($key, $this->ekeys()) ) return parent::OffsetGet($key);
        return isset($this->_edata[$key]) ? $this->_edata[$key] : null;
    }

    public function OffsetSet($key, $value) : void
    {
        if( !in_array($key, $this->ekeys()) ) {
            parent::OffsetSet($key, $value);
            return;
        }
        $this->_edata[$key] = $value;
    }

    public function OffsetExists($key) : bool
    {
        if( !in_array($key, $this->ekeys()) ) return parent::OffsetExists($key);
        return isset($this->_edata[$key]);
    }
}

require_once $infoClass;

$fail = 0;
function mm_assign_fail($message)
{
    global $fail;
    fwrite(STDERR, $message."\n");
    $fail++;
}

$ref = new ReflectionClass('ModuleManagerModuleInfo');
$info = $ref->newInstanceWithoutConstructor();
if( $coreDates ) {
    $parent = new ReflectionClass('CmsExtendedModuleInfo');
    $coreFlag = $parent->getProperty('_core_dates');
    $coreFlag->setAccessible(true);
    $coreFlag->setValue($info, true);
    $info['install_date'] = '2026-12-08 10:00:00';
    // Simulate core-populated values by writing through parent storage after clearing local copy.
}

$dates = array(
    'install_date' => '2026-12-08 10:00:00',
    'modified_date' => '2026-12-08 11:30:00',
    'install_date_src' => 'recorded',
    'modified_date_src' => 'recorded',
);

foreach( $dates as $key => $value ) {
    try {
        $info[$key] = $value;
    }
    catch( Exception $e ) {
        mm_assign_fail('assignment of '.$key.' failed: '.$e->getMessage());
        continue;
    }
    try {
        $got = $info[$key];
    }
    catch( Exception $e ) {
        mm_assign_fail('read of '.$key.' failed: '.$e->getMessage());
        continue;
    }
    if( $got !== $value ) {
        mm_assign_fail($key.' read back '.$got.' instead of '.$value);
    }
    try {
        if( !isset($info[$key]) ) {
            mm_assign_fail($key.' should exist after non-null assignment');
        }
    }
    catch( Exception $e ) {
        mm_assign_fail('exists check of '.$key.' failed: '.$e->getMessage());
    }
}

if( $coreDates ) {
    $info2 = $ref->newInstanceWithoutConstructor();
    $coreFlag->setValue($info2, true);
    $parentSet = $parent->getMethod('OffsetSet');
    $parentSet->setAccessible(true);
    foreach( $dates as $key => $value ) {
        $parentSet->invoke($info2, $key, $value);
        try {
            $got = $info2[$key];
        }
        catch( Exception $e ) {
            mm_assign_fail('core date read of '.$key.' failed: '.$e->getMessage());
            continue;
        }
        if( $got !== $value ) {
            mm_assign_fail('core-exposed '.$key.' read back '.$got.' instead of '.$value);
        }
    }
}

if( $fail ) {
    fwrite(STDERR, "FAILED $fail\n");
    exit(1);
}
echo $coreDates ? "OK core-dates\n" : "OK current-core\n";
exit(0);
