<?php
#--------------------------------------------------
# See DOCS/LICENSE for full license information.
#--------------------------------------------------

/**
 * Soft schema helpers for module install / last-updated timestamps.
 *
 * Core historically stored no install or upgrade times on cms_modules.
 * Module Manager adds missing nullable date columns during Install/Upgrade,
 * then backfills legacy NULL rows from local filesystem evidence.
 *
 * Installed page view only reads dates. It does not alter the modules table.
 */
class modmgr_module_dates
{
    /**
     * @var bool|null
     */
    private static $_has_columns = null;

    /**
     * @var bool|null
     */
    private static $_has_src_columns = null;

    /**
     * Date and source columns managed by Module Manager.
     *
     * @return array<string,string>
     */
    public static function schema_column_defs()
    {
        return array(
            'install_date' => 'DT',
            'modified_date' => 'DT',
            'install_date_src' => 'C(16)',
            'modified_date_src' => 'C(16)',
        );
    }

    /**
     * Return missing schema columns, checking each name independently.
     *
     * Source columns are planned only after both date columns exist, or after
     * the missing date columns in this same plan would be added.
     *
     * @param array $existing
     * @return array
     */
    public static function missing_schema_columns(array $existing)
    {
        $have = array();
        foreach( $existing as $col ) {
            $have[strtolower((string)$col)] = true;
        }

        $missing = array();
        foreach( array('install_date', 'modified_date') as $col ) {
            if( empty($have[$col]) ) $missing[] = $col;
        }

        $dates_ready = (!empty($have['install_date']) || in_array('install_date', $missing, true))
            && (!empty($have['modified_date']) || in_array('modified_date', $missing, true));
        if( $dates_ready ) {
            foreach( array('install_date_src', 'modified_date_src') as $col ) {
                if( empty($have[$col]) ) $missing[] = $col;
            }
        }
        return $missing;
    }

    /**
     * Whether the modules table has install_date and modified_date.
     *
     * @return bool
     */
    public static function has_date_columns()
    {
        if( self::$_has_columns !== null ) return self::$_has_columns;

        $normalized = self::column_names();
        self::$_has_columns = in_array('install_date', $normalized, true)
            && in_array('modified_date', $normalized, true);
        return self::$_has_columns;
    }

    /**
     * Whether optional source columns exist.
     *
     * @return bool
     */
    public static function has_source_columns()
    {
        if( self::$_has_src_columns !== null ) return self::$_has_src_columns;
        $normalized = self::column_names();
        self::$_has_src_columns = in_array('install_date_src', $normalized, true)
            && in_array('modified_date_src', $normalized, true);
        return self::$_has_src_columns;
    }

    /**
     * @return array
     */
    public static function column_names()
    {
        $db = CmsApp::get_instance()->GetDb();
        $table = CMS_DB_PREFIX.'modules';
        $normalized = array();

        try {
            $dict = NewDataDictionary($db);
            $cols = $dict->MetaColumns($table);
            if( is_array($cols) ) {
                foreach( array_keys($cols) as $col ) {
                    $normalized[] = strtolower((string)$col);
                }
            }
        }
        catch( \Throwable $e ) {
            $normalized = array();
        }

        if( !count($normalized) ) {
            $rs = $db->Execute('SHOW COLUMNS FROM '.$table);
            if( !$rs ) {
                throw new RuntimeException('Could not read modules table columns');
            }
            while( $row = $rs->FetchRow() ) {
                $field = isset($row['Field']) ? $row['Field'] : (isset($row['field']) ? $row['field'] : null);
                if( $field ) $normalized[] = strtolower((string)$field);
            }
        }
        return $normalized;
    }

    /**
     * Return SQL type for a modules-table column, or null if missing.
     *
     * @param string $column
     * @return string|null
     */
    private static function column_sql_type($column)
    {
        $db = CmsApp::get_instance()->GetDb();
        $table = CMS_DB_PREFIX.'modules';
        $rs = $db->Execute('SHOW COLUMNS FROM '.$table.' LIKE '.$db->qstr($column));
        if( !$rs ) {
            throw new RuntimeException('Could not inspect modules column '.$column);
        }
        if( !$rs->RecordCount() ) return null;
        $row = $rs->FetchRow();
        return isset($row['Type']) ? strtolower((string)$row['Type']) : null;
    }

    /**
     * Reset cached column flags after a schema change.
     */
    public static function reset_column_cache()
    {
        self::$_has_columns = null;
        self::$_has_src_columns = null;
    }

    /**
     * Add one missing modules-table column and verify the SQL result.
     *
     * @param object $dict
     * @param string $table
     * @param string $column
     * @param string $type
     * @return bool
     */
    private static function add_column($dict, $table, $column, $type)
    {
        $existing = self::column_names();
        if( in_array(strtolower($column), $existing, true) ) return true;

        $sqlarray = $dict->AddColumnSQL($table, $column.' '.$type);
        if( !is_array($sqlarray) || !count($sqlarray) ) {
            self::reset_column_cache();
            $existing = self::column_names();
            return in_array(strtolower($column), $existing, true);
        }

        $result = $dict->ExecuteSQLArray($sqlarray, false);
        self::reset_column_cache();
        $existing = self::column_names();
        if( in_array(strtolower($column), $existing, true) ) return true;

        if( $result === false || $result === 0 || $result === '0' ) {
            return false;
        }
        return false;
    }

    /**
     * Idempotently add missing date columns. Check each column independently.
     *
     * @return bool True when both date columns exist after the call
     */
    public static function ensure_schema()
    {
        $db = CmsApp::get_instance()->GetDb();
        $dict = NewDataDictionary($db);
        $table = CMS_DB_PREFIX.'modules';
        $defs = self::schema_column_defs();

        self::reset_column_cache();
        $missing = self::missing_schema_columns(self::column_names());
        foreach( $missing as $column ) {
            if( !isset($defs[$column]) ) continue;
            if( !self::add_column($dict, $table, $column, $defs[$column]) ) {
                return false;
            }
        }

        foreach( array('install_date', 'modified_date') as $col ) {
            $type = self::column_sql_type($col);
            if( $type && strpos($type, 'time') === 0 && strpos($type, 'timestamp') === false && strpos($type, 'datetime') === false ) {
                $ok = $db->Execute('ALTER TABLE '.$table.' MODIFY COLUMN '.$col.' DATETIME NULL');
                if( !$ok ) return false;
            }
        }

        self::reset_column_cache();
        $ok = self::has_date_columns();
        if( $ok && class_exists('\\CMSMS\\internal\\global_cache') ) {
            \CMSMS\internal\global_cache::clear('modules');
        }
        return $ok;
    }

    /**
     * Normalize a DB datetime / empty value to a displayable string or null.
     *
     * @param mixed $value
     * @return string|null
     */
    public static function normalize_db_datetime($value)
    {
        if( $value === null || $value === false ) return null;
        $value = trim((string)$value);
        if( $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00' ) {
            return null;
        }
        return $value;
    }

    /**
     * Load current date fields keyed by module name. Read-only.
     *
     * @return array
     */
    public static function load_all_dates()
    {
        $out = array();
        $normalized = array();
        try {
            $normalized = self::column_names();
        }
        catch( \Exception $e ) {
            return $out;
        }

        $has_install = in_array('install_date', $normalized, true);
        $has_modified = in_array('modified_date', $normalized, true);
        if( !$has_install && !$has_modified ) return $out;

        $db = CmsApp::get_instance()->GetDb();
        $table = CMS_DB_PREFIX.'modules';
        $fields = array('module_name');
        if( $has_install ) $fields[] = 'install_date';
        if( $has_modified ) $fields[] = 'modified_date';
        if( in_array('install_date_src', $normalized, true) ) $fields[] = 'install_date_src';
        if( in_array('modified_date_src', $normalized, true) ) $fields[] = 'modified_date_src';

        $rs = $db->Execute('SELECT '.implode(', ', $fields).' FROM '.$table);
        if( !$rs ) {
            throw new RuntimeException('Could not load module dates');
        }
        while( $row = $rs->FetchRow() ) {
            $name = isset($row['module_name']) ? $row['module_name'] : null;
            if( !$name ) continue;
            $out[$name] = array(
                'install_date' => $has_install ? self::normalize_db_datetime(isset($row['install_date']) ? $row['install_date'] : null) : null,
                'modified_date' => $has_modified ? self::normalize_db_datetime(isset($row['modified_date']) ? $row['modified_date'] : null) : null,
                'install_date_src' => isset($row['install_date_src']) ? trim((string)$row['install_date_src']) : '',
                'modified_date_src' => isset($row['modified_date_src']) ? trim((string)$row['modified_date_src']) : '',
            );
        }
        return $out;
    }

    /**
     * Prefer recorded DB dates. Fill remaining gaps from filesystem evidence
     * for display only. Does not write to the database.
     *
     * @param string $name
     * @param array $row
     * @return array
     */
    public static function resolve_display_dates($name, array $row = array())
    {
        $install = self::normalize_db_datetime(isset($row['install_date']) ? $row['install_date'] : null);
        $modified = self::normalize_db_datetime(isset($row['modified_date']) ? $row['modified_date'] : null);
        $install_src = isset($row['install_date_src']) ? trim((string)$row['install_date_src']) : '';
        $modified_src = isset($row['modified_date_src']) ? trim((string)$row['modified_date_src']) : '';

        if( !$install || !$modified ) {
            $evidence = self::filesystem_evidence($name);
            if( !$install && !empty($evidence['oldest']) ) {
                $install = date('Y-m-d H:i:s', $evidence['oldest']);
                $install_src = 'filesystem';
            }
            if( !$modified && !empty($evidence['newest']) ) {
                $modified = date('Y-m-d H:i:s', $evidence['newest']);
                $modified_src = 'filesystem';
            }
        }

        return array(
            'install_date' => $install,
            'modified_date' => $modified,
            'install_date_src' => $install_src,
            'modified_date_src' => $modified_src,
        );
    }

    /**
     * Fill NULL date columns from filesystem evidence and persist the result.
     * Existing recorded timestamps are never overwritten.
     * Does not create schema; call ensure_schema() first from Install/Upgrade.
     *
     * @return array{ok:bool,updated:int,failed:int,error:?string}
     */
    public static function backfill_missing_from_filesystem()
    {
        $result = array('ok' => false, 'updated' => 0, 'failed' => 0, 'error' => null);
        if( !self::has_date_columns() ) {
            $result['error'] = 'Date columns are missing';
            return $result;
        }

        $db = CmsApp::get_instance()->GetDb();
        $table = CMS_DB_PREFIX.'modules';
        $rs = $db->Execute('SELECT module_name, install_date, modified_date FROM '.$table);
        if( !$rs ) {
            $result['error'] = 'Could not read module dates for backfill';
            return $result;
        }

        while( $row = $rs->FetchRow() ) {
            $name = isset($row['module_name']) ? (string)$row['module_name'] : '';
            if( $name === '' || !preg_match('/^[A-Za-z0-9_]+$/', $name) ) continue;

            $install = self::normalize_db_datetime(isset($row['install_date']) ? $row['install_date'] : null);
            $modified = self::normalize_db_datetime(isset($row['modified_date']) ? $row['modified_date'] : null);
            if( $install && $modified ) continue;

            $evidence = self::filesystem_evidence($name);
            if( !$evidence['oldest'] && !$evidence['newest'] ) continue;

            $sets = array();
            $params = array();
            if( !$install && $evidence['oldest'] ) {
                $sets[] = 'install_date = ?';
                $params[] = date('Y-m-d H:i:s', $evidence['oldest']);
                if( self::has_source_columns() ) {
                    $sets[] = 'install_date_src = ?';
                    $params[] = 'filesystem';
                }
            }
            elseif( $install && self::has_source_columns() ) {
                $sets[] = 'install_date_src = COALESCE(NULLIF(install_date_src, \'\'), ?)';
                $params[] = 'recorded';
            }

            if( !$modified && $evidence['newest'] ) {
                $sets[] = 'modified_date = ?';
                $params[] = date('Y-m-d H:i:s', $evidence['newest']);
                if( self::has_source_columns() ) {
                    $sets[] = 'modified_date_src = ?';
                    $params[] = 'filesystem';
                }
            }
            elseif( $modified && self::has_source_columns() ) {
                $sets[] = 'modified_date_src = COALESCE(NULLIF(modified_date_src, \'\'), ?)';
                $params[] = 'recorded';
            }

            if( !count($sets) ) continue;
            $params[] = $name;
            $ok = $db->Execute('UPDATE '.$table.' SET '.implode(', ', $sets).' WHERE module_name = ?', $params);
            if( $ok ) {
                $result['updated']++;
            }
            else {
                $result['failed']++;
            }
        }

        if( $result['updated'] && class_exists('\\CMSMS\\internal\\global_cache') ) {
            \CMSMS\internal\global_cache::clear('modules');
        }
        if( $result['failed'] ) {
            $result['error'] = 'Could not persist '.$result['failed'].' module date row(s)';
            return $result;
        }
        $result['ok'] = true;
        return $result;
    }

    /**
     * Oldest / newest usable file mtimes inside a module directory.
     *
     * @param string $name
     * @return array{oldest:?int,newest:?int}
     */
    public static function filesystem_evidence($name)
    {
        $out = array('oldest' => null, 'newest' => null);
        if( !defined('CMS_ROOT_PATH') ) return $out;
        $dir = rtrim(CMS_ROOT_PATH, '/\\').DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.$name;
        if( !is_dir($dir) ) return $out;

        $main = $dir.DIRECTORY_SEPARATOR.$name.'.module.php';
        if( is_file($main) ) {
            $mt = @filemtime($main);
            if( $mt ) {
                $out['newest'] = $mt;
                $out['oldest'] = $mt;
            }
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
            );
            foreach( $iterator as $file ) {
                if( !$file->isFile() ) continue;
                $base = $file->getFilename();
                if( $base === 'index.html' || $base === '.' || $base === '..' ) continue;
                $path = $file->getPathname();
                if( strpos($path, DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR) !== false ) continue;
                $mt = @$file->getMTime();
                if( !$mt ) continue;
                if( $out['oldest'] === null || $mt < $out['oldest'] ) $out['oldest'] = $mt;
                if( $out['newest'] === null || $mt > $out['newest'] ) $out['newest'] = $mt;
            }
        }
        catch( \Exception $e ) {
            if( function_exists('debug_to_log') ) {
                debug_to_log('modmgr_module_dates filesystem scan failed for '.$name.': '.$e->getMessage());
            }
        }

        return $out;
    }
}
