<?php
/**
 * Regression: Import Module icon and label stay aligned beside the Installed filter.
 *
 * Reproduces the Installed toolbar with admin-theme rules that top-align
 * system icons and baseline-align inputs. The icon and label bottoms must
 * stay aligned when the Filter input is on the same row.
 *
 * Usage:
 *   php Test/mm_installed_import_align.php
 */
$root = dirname(__DIR__);
$tplPath = $root.'/templates/admin_installed.tpl';
$fail = 0;
$tmpDir = '';
$cleanup = array();

function mm_align_fail($message)
{
    global $fail;
    fwrite(STDERR, $message."\n");
    $fail++;
}

function mm_align_ok($message)
{
    echo $message."\n";
}

function mm_align_read($path)
{
    if( !is_file($path) ) {
        mm_align_fail('missing '.$path);
        return '';
    }
    $src = file_get_contents($path);
    if( $src === false ) {
        mm_align_fail('cannot read '.$path);
        return '';
    }
    return $src;
}

function mm_align_rm_tree($path)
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
        mm_align_rm_tree($path.DIRECTORY_SEPARATOR.$item);
    }
    @rmdir($path);
}

function mm_align_find_browser()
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

function mm_align_file_uri($path)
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

function mm_align_extract_style($tpl)
{
    if( !preg_match('#<style>(.*?)</style>#s', $tpl, $m) ) {
        mm_align_fail('Installed template is missing the toolbar style block');
        return '';
    }
    return $m[1];
}

register_shutdown_function(function() {
    global $tmpDir, $cleanup;
    foreach( $cleanup as $path ) {
        mm_align_rm_tree($path);
    }
    if( $tmpDir !== '' ) {
        mm_align_rm_tree($tmpDir);
    }
});

$tpl = mm_align_read($tplPath);
if( $tpl === '' ) {
    fwrite(STDERR, "FAILED\n");
    exit(1);
}

if( strpos($tpl, 'id="mm_installed_pageoptions"') === false ) {
    mm_align_fail('Installed toolbar id is missing');
}
else {
    mm_align_ok('Installed toolbar id is present');
}

if( strpos($tpl, 'id="importbtn"') === false ) {
    mm_align_fail('Import Module control is missing');
}
else {
    mm_align_ok('Import Module control is present');
}

$style = mm_align_extract_style($tpl);
$browser = mm_align_find_browser();
if( $browser === '' ) {
    mm_align_fail('could not find Chrome or Edge for the alignment fixture (set MM_TEST_BROWSER)');
}

if( $style !== '' && $browser !== '' ) {
    $tmpDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mm-installed-align-'.bin2hex(random_bytes(4));
    if( !mkdir($tmpDir, 0775, true) && !is_dir($tmpDir) ) {
        mm_align_fail('could not create temp dir '.$tmpDir);
    }
    else {
        $runner = <<<'JS'
function mmFinish(ok, message) {
  var el = document.getElementById('mm_test_result');
  el.setAttribute('data-status', ok ? 'PASS' : 'FAIL');
  el.textContent = (ok ? 'PASS' : 'FAIL') + ': ' + message;
}
function mmTextRect(btn) {
  var textNode = null;
  for( var i = 0; i < btn.childNodes.length; i++ ) {
    var node = btn.childNodes[i];
    if( node.nodeType === 3 && String(node.textContent || '').replace(/\s+/g, '') !== '' ) {
      textNode = node;
    }
  }
  if( !textNode ) return null;
  var range = document.createRange();
  range.selectNodeContents(textNode);
  return range.getBoundingClientRect();
}
window.addEventListener('load', function(){
  try {
    var btn = document.getElementById('importbtn');
    var img = btn ? btn.querySelector('img.systemicon') : null;
    var filter = document.getElementById('mm_installed_filter');
    if( !btn || !img || !filter ) {
      mmFinish(false, 'Import Module icon, label, or Filter input is missing');
      return;
    }
    var textRect = mmTextRect(btn);
    if( !textRect ) {
      mmFinish(false, 'Import Module label text was not found');
      return;
    }
    var imgRect = img.getBoundingClientRect();
    var bottomDelta = Math.abs(imgRect.bottom - textRect.bottom);
    if( bottomDelta > 3 ) {
      mmFinish(false, 'Import Module icon and label bottoms differ by ' + bottomDelta.toFixed(2) + 'px');
      return;
    }
    mmFinish(true, 'Import Module icon and label bottoms stayed aligned');
  } catch( err ) {
    mmFinish(false, String(err && err.message ? err.message : err));
  }
});
JS;

        $themeCss = 'img.systemicon{border:none;vertical-align:top;}'
            .'button,input,select,textarea{font-size:100%;margin:0;vertical-align:baseline;}'
            .'div.pageoptions{padding:2px 0;}'
            .'div.pageoptions a{padding:2px 0;display:inline;color:#585858;cursor:pointer;}';
        $icon = 'data:image/gif;base64,R0lGODlhEAAQAIAAAP///////ywAAAAAEAAQAAACBkQBADs=';
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>mm installed import align</title>'
            .'<style>'.$themeCss.$style.'</style>'
            .'</head><body>'
            .'<div class="pageoptions" id="mm_installed_pageoptions">'
            .'<a id="importbtn"><img class="systemicon" src="'.$icon.'" alt="import.gif"/> Import Module</a>'
            .'<span class="mm_installed_filter_wrap">'
            .'<label for="mm_installed_filter">Filter:</label>'
            .'<input type="search" id="mm_installed_filter" size="30" value="" autocomplete="off"/>'
            .'</span></div>'
            .'<div id="mm_test_result" data-status="PENDING">PENDING</div>'
            .'<script>'.$runner.'</script>'
            .'</body></html>';

        $htmlPath = $tmpDir.DIRECTORY_SEPARATOR.'fixture.html';
        if( file_put_contents($htmlPath, $html) === false ) {
            mm_align_fail('could not write alignment fixture');
        }
        else {
            $profile = $tmpDir.DIRECTORY_SEPARATOR.'browser-profile';
            if( !mkdir($profile, 0775, true) && !is_dir($profile) ) {
                mm_align_fail('could not create browser profile dir');
            }
            $uri = mm_align_file_uri($htmlPath);
            $cmd = escapeshellarg($browser)
                .' --headless=new --disable-gpu --no-first-run --disable-extensions'
                .' --user-data-dir='.escapeshellarg($profile)
                .' --virtual-time-budget=3000 --dump-dom '
                .escapeshellarg($uri);
            $output = array();
            $code = 0;
            exec($cmd.' 2>&1', $output, $code);
            $dump = implode("\n", $output);
            if( $code !== 0 ) {
                mm_align_fail('headless browser exited '.$code);
            }
            if( !preg_match('/id="mm_test_result"[^>]*data-status="PASS"/', $dump)
                && strpos($dump, 'PASS: Import Module icon and label bottoms stayed aligned') === false ) {
                $snippet = $dump;
                if( preg_match('/id="mm_test_result"[^>]*>(.*?)<\\/div>/s', $dump, $rm) ) {
                    $snippet = trim(html_entity_decode(strip_tags($rm[1])));
                }
                elseif( strlen($snippet) > 400 ) {
                    $snippet = substr($snippet, 0, 400);
                }
                mm_align_fail('alignment fixture failed: '.$snippet);
            }
            else {
                mm_align_ok('headless alignment fixture kept Import Module icon and label bottoms aligned');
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
