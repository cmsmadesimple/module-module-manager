<?php
#--------------------------------------------------
# See DOCS/LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
if( !$this->CheckPermission('Modify Modules') ) return;

try {
    // Read-only date load. Schema changes and backfill belong on Install/Upgrade.
    $date_rows = array();
    try {
        $date_rows = modmgr_module_dates::load_all_dates();
    }
    catch( \Exception $e ) {
        debug_to_log($e);
        $date_rows = array();
    }

    $allmoduleinfo = ModuleManagerModuleInfo::get_all_module_info($connection_ok);
    foreach( $allmoduleinfo as $name => $info ) {
        if( !is_object($info) ) continue;
        $row = isset($date_rows[$name]) ? $date_rows[$name] : array();
        $resolved = modmgr_module_dates::resolve_display_dates($name, $row);
        if( !empty($resolved['install_date']) ) {
            $info['install_date'] = $resolved['install_date'];
        }
        if( !empty($resolved['modified_date']) ) {
            $info['modified_date'] = $resolved['modified_date'];
        }
        if( !empty($resolved['install_date_src']) ) {
            $info['install_date_src'] = $resolved['install_date_src'];
        }
        if( !empty($resolved['modified_date_src']) ) {
            $info['modified_date_src'] = $resolved['modified_date_src'];
        }
        $info->enrich_installed_display($this);
    }
    uksort($allmoduleinfo,'strnatcasecmp');
    $smarty->assign('module_info',$allmoduleinfo);
}
catch( Exception $e ) {
    debug_to_log($e);
    echo $this->ShowErrors($e->GetMessage()); return;
}
$tpl = $smarty->CreateTemplate($this->GetTemplateResource('admin_installed.tpl'), null, null, $smarty);
$tpl->assign($this->GetName(),$this);
$tpl->assign('allow_export',isset($config['developer_mode'])?1:0);
$tpl->assign('allow_modman_uninstall',$this->GetPreference('allowuninstall',0));
$tpl->display();

?>
