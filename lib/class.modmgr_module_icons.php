<?php
#--------------------------------------------------
# See DOCS/LICENSE for full license information.
#--------------------------------------------------

/**
 * Resolve a module icon URL for Module Manager admin lists.
 *
 * Prefer a local icon shipped with the module. The Forge CDN path
 * cdn.cmsmadesimple.org/modules/{Name}/icon.png is no longer reliable
 * (many official modules now return HTTP 403), so missing local files
 * fall back to the bundled ModuleManager icon instead of an empty cell.
 */
class modmgr_module_icons
{
    /**
     * Request-aware public root URL.
     *
     * Uses CMSMS smart_root_url() so HTTPS admin pages do not emit HTTP
     * image URLs when the public root is HTTP.
     *
     * @return string
     */
    public static function root_url()
    {
        try {
            if( class_exists('cms_config') ) {
                $config = cms_config::get_instance();
                if( is_object($config) && method_exists($config, 'smart_root_url') ) {
                    $url = trim((string)$config->smart_root_url());
                    if( $url !== '' ) return rtrim($url, '/');
                }
            }
        }
        catch( \Throwable $e ) {
            // Fall through to CMS_ROOT_URL when CMSMS is not fully bootstrapped.
        }

        if( defined('CMS_ROOT_URL') ) return rtrim((string)CMS_ROOT_URL, '/');
        return '';
    }

    /**
     * Bundled ModuleManager icon used when a module has no local icon.
     *
     * @return string
     */
    public static function default_url()
    {
        return self::root_url().'/modules/ModuleManager/images/icon.png';
    }

    /**
     * Return a display URL for the named module.
     *
     * Installed modules should not hit the CDN: a missing local file uses
     * the default icon. Repository rows that are not on disk may try the
     * CDN URL; the Smarty helper falls back if the image fails to load.
     *
     * @param string $name Module name
     * @param bool $allow_cdn Try the Forge CDN when no local file exists
     * @return string
     */
    public static function url_for($name, $allow_cdn = false)
    {
        $local = self::local_url($name);
        if( $local ) return $local;

        if( $allow_cdn ) {
            $safe = self::safe_name($name);
            if( $safe !== '' ) {
                return 'https://cdn.cmsmadesimple.org/modules/'.rawurlencode($safe).'/icon.png';
            }
        }

        return self::default_url();
    }

    /**
     * Prefer a local icon, then a repository icon URL, then CDN/default.
     *
     * A nonempty repository icon never wins over a local file.
     *
     * @param string $name
     * @param string $repo_icon Optional icon URL from repository JSON
     * @return string
     */
    public static function url_for_repo($name, $repo_icon = '')
    {
        $local = self::local_url($name);
        if( $local ) return $local;

        $repo_icon = trim((string)$repo_icon);
        if( self::is_http_url($repo_icon) ) {
            return $repo_icon;
        }

        return self::url_for($name, true);
    }

    /**
     * Build escaped image markup for one module icon.
     *
     * Pass $repo_icon as null for Installed (local file or bundled fallback
     * only). Pass a string, even empty, for repository views.
     *
     * @param string $name Raw module name
     * @param string|null $repo_icon Optional repository icon URL
     * @param array $opts Optional width, height, class, style, alt, title
     * @return string
     */
    public static function markup($name, $repo_icon = null, array $opts = array())
    {
        $name = trim((string)$name);
        $allow_remote = ($repo_icon !== null);
        if( array_key_exists('remote', $opts) ) {
            $allow_remote = (bool)$opts['remote'];
        }

        if( $allow_remote ) {
            $src = self::url_for_repo($name, $repo_icon === null ? '' : $repo_icon);
        }
        else {
            $src = self::url_for($name, false);
        }

        $fallback = self::default_url();
        $width = isset($opts['width']) ? (int)$opts['width'] : 24;
        $height = isset($opts['height']) ? (int)$opts['height'] : 24;
        if( $width < 1 ) $width = 24;
        if( $height < 1 ) $height = 24;

        $class = isset($opts['class']) && $opts['class'] !== '' ? (string)$opts['class'] : 'mm-module-icon';
        $style = 'width:'.$width.'px;height:'.$height.'px;';
        if( isset($opts['style']) && trim((string)$opts['style']) !== '' ) {
            $style .= (string)$opts['style'];
        }

        $alt = array_key_exists('alt', $opts) ? (string)$opts['alt'] : '';
        $title = array_key_exists('title', $opts) ? (string)$opts['title'] : $name;

        $html = '<img class="'.self::esc($class).'" src="'.self::esc($src).'" alt="'.self::esc($alt).'"';
        if( $title !== '' ) {
            $html .= ' title="'.self::esc($title).'"';
        }
        $html .= ' width="'.$width.'" height="'.$height.'" style="'.self::esc($style).'"';
        if( $src !== $fallback ) {
            $html .= ' onerror="this.onerror=null;this.src=\''.self::esc_js($fallback).'\';"';
        }
        $html .= '/>';
        return $html;
    }

    /**
     * Register {module_icon} on a Smarty instance or template.
     *
     * @param object $smarty
     * @return void
     */
    public static function register_smarty($smarty)
    {
        if( !is_object($smarty) ) return;

        $callback = array(__CLASS__, 'smarty_function');
        try {
            if( method_exists($smarty, 'registerPlugin') ) {
                $smarty->registerPlugin('function', 'module_icon', $callback, false);
                return;
            }
            if( method_exists($smarty, 'register_function') ) {
                $smarty->register_function('module_icon', $callback, false);
            }
        }
        catch( \Throwable $e ) {
            if( function_exists('debug_to_log') ) debug_to_log($e);
        }
    }

    /**
     * Smarty callback for {module_icon}.
     *
     * Installed: {module_icon name=$item.name}
     * Repository: {module_icon name=$entry->rawname repo=$entry->icon}
     *
     * @param array $params
     * @param object $template
     * @return string
     */
    public static function smarty_function($params, $template)
    {
        $name = isset($params['name']) ? $params['name'] : '';
        $repo = null;
        if( is_array($params) && array_key_exists('repo', $params) ) {
            $repo = $params['repo'];
        }

        $opts = array();
        foreach( array('width', 'height', 'class', 'style', 'alt', 'title', 'remote') as $key ) {
            if( is_array($params) && array_key_exists($key, $params) ) {
                $opts[$key] = $params[$key];
            }
        }

        return self::markup($name, $repo, $opts);
    }

    /**
     * Local icon filenames accepted in each lookup folder.
     *
     * Only icon.* basenames are accepted. Arbitrary names such as
     * jQuery_icon.jpg are ignored. images/Icon.png is kept after
     * images/icon.png for older modules.
     *
     * @return array
     */
    public static function local_icon_names()
    {
        return array(
            'icon.png',
            'icon.gif',
            'icon.jpg',
            'icon.jpeg',
            'icon.webp',
            'icon.svg',
            'icon.ico',
            'icon.avif',
        );
    }

    /**
     * Relative local icon paths in lookup order, or an empty array.
     *
     * Folders are checked as images/, assets/, icons/, then the module
     * root. Each folder uses local_icon_names() order.
     *
     * @param string $name
     * @return array
     */
    public static function local_relative_candidates($name)
    {
        $safe = self::safe_name($name);
        if( $safe === '' ) return array();

        $folders = array('images', 'assets', 'icons', '');
        $names = self::local_icon_names();
        $rel = array();

        foreach( $folders as $folder ) {
            $prefix = ($folder === '') ? '' : ($folder.'/');
            foreach( $names as $filename ) {
                $rel[] = $prefix.$filename;
                if( $folder === 'images' && $filename === 'icon.png' ) {
                    $rel[] = 'images/Icon.png';
                }
            }
        }

        return $rel;
    }

    /**
     * Local filesystem path of a module icon, or null.
     *
     * @param string $name
     * @return string|null
     */
    public static function local_file($name)
    {
        $safe = self::safe_name($name);
        if( $safe === '' ) return null;

        $root = rtrim(CMS_ROOT_PATH, '/\\').DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.$safe;
        foreach( self::local_relative_candidates($safe) as $rel ) {
            $path = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if( is_file($path) && is_readable($path) ) return $path;
        }
        return null;
    }

    /**
     * Public URL for a local module icon, or null.
     *
     * @param string $name
     * @return string|null
     */
    public static function local_url($name)
    {
        $file = self::local_file($name);
        if( !$file ) return null;

        $root = str_replace('\\', '/', rtrim(CMS_ROOT_PATH, '/\\'));
        $norm = str_replace('\\', '/', $file);
        if( strpos($norm, $root) !== 0 ) return null;

        $rel = substr($norm, strlen($root));
        if( $rel === false || $rel === '' ) return null;
        if( $rel[0] !== '/' ) $rel = '/'.$rel;
        return self::root_url().$rel;
    }

    /**
     * Restrict module names to a safe directory token.
     *
     * @param string $name
     * @return string
     */
    private static function safe_name($name)
    {
        $name = trim((string)$name);
        if( $name === '' || !preg_match('/^[A-Za-z0-9_]+$/', $name) ) return '';
        return $name;
    }

    /**
     * Accept only http(s) repository icon URLs.
     *
     * @param string $url
     * @return bool
     */
    private static function is_http_url($url)
    {
        return ($url !== '' && preg_match('#^https?://#i', $url));
    }

    /**
     * HTML-escape an attribute value.
     *
     * @param string $value
     * @return string
     */
    private static function esc($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * JavaScript-escape a value used inside a single-quoted onerror handler.
     *
     * @param string $value
     * @return string
     */
    private static function esc_js($value)
    {
        return strtr((string)$value, array(
            '\\' => '\\\\',
            "'" => "\\'",
            '"' => '\\"',
            "\r" => '\\r',
            "\n" => '\\n',
            '</' => '<\/',
        ));
    }
}
