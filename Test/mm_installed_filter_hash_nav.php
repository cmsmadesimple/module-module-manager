<?php
/**
 * Regression: Installed filter must reveal a hidden Depends on target.
 *
 * Reproduces: filter Installed, click a Depends on link whose row is hidden,
 * then confirm the target row is shown before navigation/scroll.
 * Also rechecks normal filter, clear, and no-match behavior.
 *
 * Usage:
 *   php Test/mm_installed_filter_hash_nav.php
 */
$root = dirname(__DIR__);
$tplPath = $root.'/templates/admin_installed.tpl';
$fail = 0;
$tmpDir = '';
$cleanup = array();

function mm_nav_fail($message)
{
    global $fail;
    fwrite(STDERR, $message."\n");
    $fail++;
}

function mm_nav_ok($message)
{
    echo $message."\n";
}

function mm_nav_read($path)
{
    if( !is_file($path) ) {
        mm_nav_fail('missing '.$path);
        return '';
    }
    $src = file_get_contents($path);
    if( $src === false ) {
        mm_nav_fail('cannot read '.$path);
        return '';
    }
    return $src;
}

function mm_nav_rm_tree($path)
{
    if( $path === '' || !file_exists($path) ) {
        return;
    }
    if( is_file($path) || is_link($path) ) {
        @unlink($path);
        return;
    }
    $items = @scandir($path);
    if( !is_array($items) ) {
        return;
    }
    foreach( $items as $item ) {
        if( $item === '.' || $item === '..' ) {
            continue;
        }
        mm_nav_rm_tree($path.DIRECTORY_SEPARATOR.$item);
    }
    @rmdir($path);
}

function mm_nav_find_jquery($root)
{
    $candidates = array();
    $env = getenv('MM_TEST_JQUERY');
    if( is_string($env) && $env !== '' ) {
        $candidates[] = $env;
    }
    $candidates[] = $root.'/../../lib/jquery/js/jquery-1.11.1.min.js';
    $candidates[] = $root.'/../../lib/jquery/js/jquery.min.js';
    $parent = dirname($root);
    $candidates[] = $parent.'/cmsmadesimple/lib/jquery/js/jquery-1.11.1.min.js';
    $candidates[] = $parent.'/cmsms/lib/jquery/js/jquery-1.11.1.min.js';
    foreach( $candidates as $path ) {
        if( is_file($path) && is_readable($path) ) {
            return $path;
        }
    }
    return '';
}

function mm_nav_find_browser()
{
    $candidates = array();
    $env = getenv('MM_TEST_BROWSER');
    if( is_string($env) && $env !== '' ) {
        $candidates[] = $env;
    }
    if( strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ) {
        $candidates[] = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
        $candidates[] = 'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe';
        $candidates[] = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
        $candidates[] = 'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe';
    }
    else {
        $candidates[] = '/usr/bin/google-chrome';
        $candidates[] = '/usr/bin/chromium';
        $candidates[] = '/usr/bin/chromium-browser';
        $candidates[] = '/usr/bin/microsoft-edge';
    }
    foreach( $candidates as $path ) {
        if( is_file($path) ) {
            return $path;
        }
    }
    return '';
}

function mm_nav_file_uri($path)
{
    $real = realpath($path);
    if( $real === false ) {
        $real = $path;
    }
    $real = str_replace('\\', '/', $real);
    if( preg_match('#^[A-Za-z]:/#', $real) ) {
        return 'file:///'.$real;
    }
    return 'file://'.$real;
}

function mm_nav_extract_script($tpl)
{
    if( !preg_match('#<script type="text/javascript">(.*?)</script>#s', $tpl, $m) ) {
        mm_nav_fail('Installed template is missing the client script block');
        return '';
    }
    $js = $m[1];
    $js = preg_replace('/\{\$ModuleManager->Lang\(\'[^\']+\'\)(?:\|escape:\'javascript\')?\}/', 'confirm', $js);
    if( !is_string($js) ) {
        mm_nav_fail('could not neutralize Smarty in Installed script');
        return '';
    }
    if( preg_match('/\{\$|\{if |\{foreach /', $js) ) {
        mm_nav_fail('Installed script still contains Smarty tags');
        return '';
    }
    return $js;
}

register_shutdown_function(function() {
    global $tmpDir, $cleanup;
    foreach( $cleanup as $path ) {
        mm_nav_rm_tree($path);
    }
    if( $tmpDir !== '' ) {
        mm_nav_rm_tree($tmpDir);
    }
});

$tpl = mm_nav_read($tplPath);
if( $tpl === '' ) {
    fwrite(STDERR, "FAILED\n");
    exit(1);
}

if( strpos($tpl, 'id="mm_installed_filter"') === false ) {
    mm_nav_fail('Installed filter input is missing');
}
else {
    mm_nav_ok('Installed filter input is present');
}

if( strpos($tpl, 'function filter_installed_modules()') === false ) {
    mm_nav_fail('filter_installed_modules() is missing');
}
else {
    mm_nav_ok('filter_installed_modules() is present');
}

if( !preg_match('/id="_\\{\\$item\\.name\\}"/', $tpl) ) {
    mm_nav_fail('Installed rows no longer use id="_ModuleName"');
}
else {
    mm_nav_ok('Installed rows keep fragment ids');
}

if( strpos($tpl, 'href="{cms_action_url}#_{$one}"') === false ) {
    mm_nav_fail('Depends on links no longer point at Installed row fragments');
}
else {
    mm_nav_ok('Depends on links still target Installed row fragments');
}

if( strpos($tpl, 'function reveal_installed_hash_target(') === false ) {
    mm_nav_fail('reveal_installed_hash_target() is missing');
}
else {
    mm_nav_ok('reveal_installed_hash_target() is present');
}

if( strpos($tpl, "$('#installed-modules').on('click', 'a[href*=\"#_\"]'") === false
    && strpos($tpl, '$("#installed-modules").on("click", "a[href*=\'#_\']"') === false ) {
    mm_nav_fail('Depends on click handling is missing');
}
else {
    mm_nav_ok('Depends on click handling is present');
}

if( strpos($tpl, "hashchange") === false ) {
    mm_nav_fail('hashchange handling is missing');
}
else {
    mm_nav_ok('hashchange handling is present');
}

if( strpos($tpl, "$('#mm_installed_filter').val('')") === false
    && strpos($tpl, '$("#mm_installed_filter").val("")') === false ) {
    mm_nav_fail('hidden fragment targets do not clear or adjust the filter');
}
else {
    mm_nav_ok('hidden fragment targets clear the filter before reveal');
}

if( strpos($tpl, 'id="importbtn"') === false ) {
    mm_nav_fail('Import Module control is missing');
}
else {
    mm_nav_ok('Import Module control is present');
}

if( strpos($tpl, '{module_icon name=$item.name') === false ) {
    mm_nav_fail('Installed rows no longer render module icons');
}
else {
    mm_nav_ok('Installed rows keep module icons');
}

if( strpos($tpl, '#mm_installed_pageoptions #importbtn') === false
    || strpos($tpl, 'display: inline-flex') === false
    || strpos($tpl, 'align-items: center') === false ) {
    mm_nav_fail('Import Module icon and label alignment rules are missing');
}
else {
    mm_nav_ok('Import Module icon and label alignment rules are present');
}

$js = mm_nav_extract_script($tpl);
$jquery = mm_nav_find_jquery($root);
$browser = mm_nav_find_browser();

if( $js === '' ) {
    fwrite(STDERR, "FAILED (".$fail." check(s))\n");
    exit(1);
}

if( $jquery === '' ) {
    mm_nav_fail('could not find a local jQuery copy for the navigation fixture (set MM_TEST_JQUERY)');
}
if( $browser === '' ) {
    mm_nav_fail('could not find Chrome or Edge for the navigation fixture (set MM_TEST_BROWSER)');
}

if( $jquery !== '' && $browser !== '' ) {
    $tmpDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mm-installed-filter-'.bin2hex(random_bytes(4));
    if( !mkdir($tmpDir, 0775, true) && !is_dir($tmpDir) ) {
        mm_nav_fail('could not create temp dir '.$tmpDir);
    }
    else {
        $jqueryCopy = $tmpDir.DIRECTORY_SEPARATOR.'jquery.min.js';
        if( !copy($jquery, $jqueryCopy) ) {
            mm_nav_fail('could not copy jQuery into the fixture dir');
        }

        $runner = <<<'JS'
function mmVisible(id) {
  var el = document.getElementById(id);
  if( !el ) return false;
  if( el.style.display === 'none' ) return false;
  return window.jQuery ? jQuery(el).is(':visible') : true;
}
function mmSetFilter(value) {
  var $input = jQuery('#mm_installed_filter');
  $input.val(value);
  $input.trigger('input');
}
function mmFinish(ok, message) {
  var el = document.getElementById('mm_test_result');
  el.setAttribute('data-status', ok ? 'PASS' : 'FAIL');
  el.textContent = (ok ? 'PASS' : 'FAIL') + ': ' + message;
}
jQuery(function(){
  try {
    if( !mmVisible('_Backups') || !mmVisible('_CmsJobManager') || !mmVisible('_News') ) {
      mmFinish(false, 'initial Installed rows were not visible');
      return;
    }
    mmSetFilter('Backups');
    if( !mmVisible('_Backups') || mmVisible('_CmsJobManager') || mmVisible('_News') ) {
      mmFinish(false, 'filter Backups did not hide non-matching rows');
      return;
    }
    if( jQuery('#mm_installed_filter_empty').is(':visible') ) {
      mmFinish(false, 'empty-filter message showed for a matching query');
      return;
    }
    var link = document.querySelector('#_Backups a[href="#_CmsJobManager"]');
    if( !link ) {
      mmFinish(false, 'Depends on CmsJobManager link is missing');
      return;
    }
    link.click();
    window.setTimeout(function(){
      try {
        if( window.location.hash !== '#_CmsJobManager' ) {
          mmFinish(false, 'fragment did not change to the dependency target');
          return;
        }
        if( !mmVisible('_CmsJobManager') ) {
          mmFinish(false, 'dependency target stayed hidden after navigation');
          return;
        }
        if( jQuery.trim(jQuery('#mm_installed_filter').val()) !== '' ) {
          mmFinish(false, 'filter was not cleared before revealing the hidden target');
          return;
        }
        if( !mmVisible('_Backups') || !mmVisible('_News') ) {
          mmFinish(false, 'clearing the filter did not restore the full Installed list');
          return;
        }
        mmSetFilter('zzzz-no-installed-match');
        if( mmVisible('_Backups') || mmVisible('_CmsJobManager') || mmVisible('_News') ) {
          mmFinish(false, 'no-match filter still showed Installed rows');
          return;
        }
        if( !jQuery('#mm_installed_filter_empty').is(':visible') ) {
          mmFinish(false, 'no-match filter did not show the empty-result message');
          return;
        }
        mmSetFilter('');
        if( !mmVisible('_Backups') || !mmVisible('_CmsJobManager') || !mmVisible('_News') ) {
          mmFinish(false, 'clearing the filter did not restore rows after no-match');
          return;
        }
        if( jQuery('#mm_installed_filter_empty').is(':visible') ) {
          mmFinish(false, 'empty-result message stayed visible after clear');
          return;
        }
        mmSetFilter('s');
        if( !mmVisible('_Backups') || !mmVisible('_CmsJobManager') ) {
          mmFinish(false, 'broad filter did not keep matching rows visible');
          return;
        }
        link.click();
        window.setTimeout(function(){
          try {
            if( jQuery.trim(jQuery('#mm_installed_filter').val()) !== 's' ) {
              mmFinish(false, 'visible dependency navigation cleared a still-matching filter');
              return;
            }
            if( !mmVisible('_CmsJobManager') ) {
              mmFinish(false, 'visible dependency target was hidden after navigation');
              return;
            }
            window.location.hash = '#mm-reset';
            window.setTimeout(function(){
              try {
                mmSetFilter('Backups');
                if( mmVisible('_CmsJobManager') ) {
                  mmFinish(false, 'filter Backups did not hide the dependency target before hashchange');
                  return;
                }
                window.location.hash = '#_CmsJobManager';
                window.setTimeout(function(){
                  try {
                    if( !mmVisible('_CmsJobManager') ) {
                      mmFinish(false, 'hashchange did not reveal a filtered-out dependency target');
                      return;
                    }
                    mmFinish(true, 'filtered Depends on navigation revealed the hidden target');
                  } catch( err3 ) {
                    mmFinish(false, String(err3 && err3.message ? err3.message : err3));
                  }
                }, 50);
              } catch( err2 ) {
                mmFinish(false, String(err2 && err2.message ? err2.message : err2));
              }
            }, 50);
          } catch( err1 ) {
            mmFinish(false, String(err1 && err1.message ? err1.message : err1));
          }
        }, 50);
      } catch( err0 ) {
        mmFinish(false, String(err0 && err0.message ? err0.message : err0));
      }
    }, 50);
  } catch( err ) {
    mmFinish(false, String(err && err.message ? err.message : err));
  }
});
JS;

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>mm installed filter hash nav</title>'
            .'<script src="jquery.min.js"></script>'
            .'<script>'.$js.'</script>'
            .'</head><body>'
            .'<div class="pageoptions"><span><label for="mm_installed_filter">Filter:</label>'
            .'<input type="search" id="mm_installed_filter" value="" autocomplete="off"/></span></div>'
            .'<p id="mm_installed_filter_empty" class="information" style="display:none;">No installed modules match this filter.</p>'
            .'<table class="pagetable" id="installed-modules"><thead><tr><th></th><th>Name</th><th>Version</th><th>Status</th></tr></thead><tbody>'
            .'<tr class="row1" id="_Backups"><td></td><td><span title="Backup the site">Backups</span></td><td>1.0</td>'
            .'<td>Depends on: <a href="#_CmsJobManager">CmsJobManager</a></td></tr>'
            .'<tr class="row2" id="_CmsJobManager"><td></td><td><span title="Job queue">CmsJobManager</span></td><td>1.0</td><td>Installed</td></tr>'
            .'<tr class="row1" id="_News"><td></td><td><span title="News articles">News</span></td><td>1.0</td><td>Installed</td></tr>'
            .'</tbody></table>'
            .'<div id="mm_test_result" data-status="PENDING">PENDING</div>'
            .'<script>'.$runner.'</script>'
            .'</body></html>';

        $htmlPath = $tmpDir.DIRECTORY_SEPARATOR.'fixture.html';
        if( file_put_contents($htmlPath, $html) === false ) {
            mm_nav_fail('could not write navigation fixture');
        }
        else {
            $profile = $tmpDir.DIRECTORY_SEPARATOR.'browser-profile';
            if( !mkdir($profile, 0775, true) && !is_dir($profile) ) {
                mm_nav_fail('could not create browser profile dir');
            }
            $uri = mm_nav_file_uri($htmlPath);
            $cmd = escapeshellarg($browser)
                .' --headless=new --disable-gpu --no-first-run --disable-extensions'
                .' --user-data-dir='.escapeshellarg($profile)
                .' --virtual-time-budget=4000 --dump-dom '
                .escapeshellarg($uri);
            $output = array();
            $code = 0;
            exec($cmd.' 2>&1', $output, $code);
            $dump = implode("\n", $output);
            if( $code !== 0 ) {
                mm_nav_fail('headless browser exited '.$code);
            }
            if( !preg_match('/id="mm_test_result"[^>]*data-status="PASS"/', $dump)
                && strpos($dump, 'PASS: filtered Depends on navigation revealed the hidden target') === false ) {
                $snippet = $dump;
                if( preg_match('/id="mm_test_result"[^>]*>(.*?)<\\/div>/s', $dump, $rm) ) {
                    $snippet = trim(html_entity_decode(strip_tags($rm[1])));
                }
                elseif( strlen($snippet) > 400 ) {
                    $snippet = substr($snippet, 0, 400);
                }
                mm_nav_fail('navigation fixture failed: '.$snippet);
            }
            else {
                mm_nav_ok('headless navigation fixture revealed the hidden Depends on target');
            }
        }
    }
}

if( $fail > 0 ) {
    fwrite(STDERR, 'FAILED ('.$fail." check(s))\n");
    exit(1);
}

echo "OK\n";
exit(0);
