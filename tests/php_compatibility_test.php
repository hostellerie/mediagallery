<?php
/**
 * Standalone regression tests. No Geeklog/database installation is required.
 * Keep this harness compatible with PHP 5.6 and treat runtime warnings,
 * notices and deprecations as failures.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
error_reporting(-1);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return false;
});

function mg_check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function DB_getItem($table, $field, $where)
{
    return null; // Plugin metadata not yet available during archive inspection.
}

function COM_isAnonUser()
{
    return $GLOBALS['mg_test_anon'];
}

function COM_getCharset()
{
    return 'UTF-8';
}

function DB_query($sql)
{
    $GLOBALS['mg_test_queries'][] = $sql;
    return true;
}

function DB_numRows($result)
{
    return 1;
}

function DB_fetchArray($result)
{
    return array('album_id' => 42);
}

$root = dirname(__DIR__);
require_once $root . '/tests/fixtures/config.class.php';

// Provide the usual installed directory layout to the real bootstrap.
$tmp = sys_get_temp_dir() . '/mg-compat-' . uniqid('', true);
mkdir($tmp, 0700);
mkdir($tmp . '/plugins', 0700);
mkdir($tmp . '/system', 0700);
symlink($root, $tmp . '/plugins/mediagallery');
symlink($root . '/tests/fixtures', $tmp . '/system/classes');
try {
    define('XHTML', '');
    $_SERVER['PHP_SELF'] = '/index.php';
    $_CONF = array(
        'path' => $tmp . '/',
        'path_system' => $tmp . '/system/',
        'path_html' => $tmp . '/public_html/',
        'site_url' => 'https://example.invalid',
        'site_admin_url' => 'https://example.invalid/admin',
        'site_name' => 'Test',
        'language' => 'english',
        'loginrequired' => 0,
        'image_lib' => 'gd',
    );
    $_DB_table_prefix = 'gl_';
    $_TABLES = array('plugins' => 'gl_plugins');
    $_USER = array('uid' => 2);
    $LANG32 = array(9 => 'Plugin upgraded'); // Geeklog core language message.
    $mg_test_anon = false;
    $mg_test_queries = array();

    require $root . '/functions_legacy.inc';
    mg_check($_MG_CONF['installed_version'] === '', 'Missing installed version was not normalized');
    mg_check($_MG_CONF['up_mp3_player_enabled'] === 0, 'Missing legacy setting was not disabled');
    mg_check($_MG_CONF['up_av_playback_enabled'] === '1', 'Saved setting was overwritten');
    $expected = array(array($LANG_MG01['user_prefs'], $_MG_CONF['site_url'] . '/userprefs.php', 0));
    mg_check(plugin_getuseroption_mediagallery() === $expected, 'Missing MP3 setting broke the menu');

    // All options off, then a legacy install with the MP3 option set.
    $_MG_CONF['up_av_playback_enabled'] = 0;
    mg_check(plugin_getuseroption_mediagallery() === array(), 'Disabled preferences still exposed a link');
    unset($_MG_CONF['up_mp3_player_enabled']);
    mg_check(plugin_getuseroption_mediagallery() === array(), 'An absent MP3 key broke the callback');
    $_MG_CONF['up_mp3_player_enabled'] = '1';
    mg_check(plugin_getuseroption_mediagallery() === $expected, 'Legacy MP3 preference not preserved');

    $_MG_CONF['member_albums'] = 1;
    unset($_MG_CONF['member_album_root']);
    mg_check(plugin_getuseroption_mediagallery() === $expected, 'Incomplete member album configuration broke the menu');
    mg_check(count($mg_test_queries) === 0, 'Queried member albums without a configured root');
    $_MG_CONF['member_album_root'] = 0;
    $menu = plugin_getuseroption_mediagallery();
    mg_check(count($menu) === 2 && $menu[1][1] === $_MG_CONF['site_url'] . '/album.php?aid=42', 'Member album link regressed');
    $mg_test_anon = true;
    mg_check(plugin_getuseroption_mediagallery() === '', 'Anonymous users received personal options');

    require_once $root . '/include/common.php';
    require_once $root . '/include/lib/feedcreator.class.php';
    mg_check(MG_escape(null) === '', 'Missing metadata was not escaped safely');
    mg_check(MG_escape('A & B') === 'A &amp; B', 'Escaping regressed');
    mg_check(FeedCreator::iTrunc('short', 10) === 'short', 'Static feed truncation failed');

    require_once $root . '/include/lib/getid3/getid3.lib.php';
    $latin = "Caf\xE9";
    $utf8 = "Caf\xC3\xA9";
    mg_check(getid3_lib::iconv_fallback_iso88591_utf8($latin) === $utf8, 'Latin-1 metadata conversion failed');
    mg_check(getid3_lib::iconv_fallback_utf8_iso88591($utf8) === $latin, 'UTF-8 metadata conversion failed');
    mg_check(getid3_lib::iconv_fallback_utf8_iso88591("\xE2\x82\xAC") === '?', 'Unsupported Latin-1 character handling failed');

    date_default_timezone_set('Asia/Colombo');
    $stamp = 1700000000;
    $date = new FeedDate($stamp);
    mg_check($date->rfc822() === gmdate('D, d M Y H:i:s', $stamp) . ' +0000', 'RSS date timezone mismatch');

    $rss = new UniversalFeedCreator();
    $rss->title = 'Gallery';
    $rss->description = 'Gallery feed';
    $rss->link = 'https://example.invalid';
    $rss->podcast = new Podcast();
    $item = new FeedItem();
    $item->title = 'Track';
    $item->link = 'https://example.invalid/track';
    $item->description = 'A track';
    $item->date = $stamp;
    $item->podcast = new PodcastItem();
    $rss->addItem($item);
    $xml = $rss->createFeed('PODCAST');
    mg_check(strpos($xml, '<title>Track</title>') !== false, 'Podcast item missing');
    mg_check(strpos($xml, '<pubDate>' . $date->rfc822() . '</pubDate>') !== false, 'Podcast date missing');
    mg_check(strpos($xml, '<enclosure ') === false, 'Empty enclosure was emitted');
} finally {
    unlink($tmp . '/system/classes');
    unlink($tmp . '/plugins/mediagallery');
    rmdir($tmp . '/system');
    rmdir($tmp . '/plugins');
    rmdir($tmp);
}
echo "MediaGallery PHP compatibility regressions: OK\n";
