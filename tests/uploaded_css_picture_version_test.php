<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pictures and fonts an uploaded .css file names
 * (includes/fn/asset_version.php): get_file.php sends the file with their
 * versions, and the file's own version (its address in a page, its
 * Last-Modified) is the newest of its own change time and theirs, so a
 * picture replaced under its name reaches browsers that hold the stylesheet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Runs $body in a PHP of its own with a files folder of its own, where
// hero.jpg changed at 1700000500 and site.css at 1700000100; without
// functions.php, as get_file.php loads the module. Returns what it prints.
function uploaded_css_run($css, $body)
{
	$folder = sys_get_temp_dir() . '/pg_css_' . getmypid() . '_' . mt_rand();
	mkdir($folder);
	file_put_contents($folder . '/site.css', $css);
	file_put_contents($folder . '/hero.jpg', 'x');
	file_put_contents($folder . '/my hero.jpg', 'x');
	touch($folder . '/site.css', 1700000100);
	touch($folder . '/hero.jpg', 1700000500);
	touch($folder . '/my hero.jpg', 1700000300);
	file_put_contents($folder . '/run.php', '<?php
		error_reporting(E_ALL); ini_set("display_errors", "1");
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		define("FILE_DIRECTORY_PATH", ' . var_export($folder, true) . ');
		define("PATH", "/shop/");
		define("SOFTWARE_DIRECTORY", "pinegrap");
		require PG_FUNCTIONS_DIR . "/includes/fn/asset_version.php";
		$file = FILE_DIRECTORY_PATH . "/site.css";
		$css = pg_css_placeholders(file_get_contents($file));
		' . $body);
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($folder . '/run.php') . ' 2>&1');
	array_map('unlink', glob($folder . '/*'));
	rmdir($folder);

	return $out;
}

function test_uploaded_css_is_sent_with_its_pictures_versions()
{
	foreach (array(
		'.a{background:url({path}hero.jpg)}' => '.a{background:url(/shop/hero.jpg?v=1700000500)}',
		'.a{background:url("{PATH}hero.jpg")}' => '.a{background:url("/shop/hero.jpg?v=1700000500")}',
		".a{background:url( 'hero.jpg' )}" => ".a{background:url( 'hero.jpg?v=1700000500' )}",
		'.a{background:url("my%20hero.jpg")}' => '.a{background:url("my%20hero.jpg?v=1700000300")}',
		'.a{background:url(hero.jpg?w=960)}' => '.a{background:url(hero.jpg?w=960&v=1700000500)}',
		'.a{background:url(hero.jpg#top)}' => '.a{background:url(hero.jpg?v=1700000500#top)}',
	) as $stored => $sent) {
		pg_assert_same($sent, uploaded_css_run($stored, 'echo pg_version_css($css, "&");'), $stored);
	}
}

function test_uploaded_css_other_addresses_stay()
{
	$css = '@import url("other.css");'
		. '.a{background:url(data:image/png;base64,AAAA)}'
		. '.b{background:url("data:image/svg+xml,%3Csvg/%3E#hero.jpg")}'
		. '.c{background:url(https://cdn.example.org/hero.jpg)}'
		. '.d{background:url(//cdn.example.org/hero.jpg)}'
		. '.e{background:url(gone.jpg)}'
		. '.f{background:url(../hero.jpg)}'
		. '.g{background:url(hero.jpg?v=2)}'
		. '.h{fill:url(#hero)}';

	pg_assert_same($css, uploaded_css_run($css, 'echo pg_version_css($css, "&");'));
	pg_assert_same('1700000100', uploaded_css_run('.c{background:url(https://cdn.example.org/hero.jpg)}', 'echo pg_css_version($file, $css);'), 'and give it no newer time');
}

function test_uploaded_css_is_as_new_as_its_newest_picture()
{
	pg_assert_same('1700000500', uploaded_css_run('.a{background:url({path}hero.jpg)}', 'echo pg_css_version($file, $css);'), 'a newer picture');
	pg_assert_same('1700000100', uploaded_css_run('.a{color:red}', 'echo pg_css_version($file, $css);'), 'no picture');
	pg_assert_same('1700000500', uploaded_css_run('.a{background:url(hero.jpg)}', 'touch(FILE_DIRECTORY_PATH . "/hero.jpg", 1700000050); touch($file, 1700000500); clearstatcache(); echo pg_css_version($file, $css);'), 'an older picture');
	pg_assert_same(
		'<link rel="stylesheet" href="/shop/site.css?v=1700000500">',
		uploaded_css_run('.a{background:url({path}hero.jpg)}', 'echo pg_version_assets("<link rel=\"stylesheet\" href=\"/shop/site.css\">");'),
		'and the page asks for it by that time');
}

// An embedded font of a megabyte before the picture is passed over.
function test_uploaded_css_with_an_embedded_font()
{
	$body = '$css = "@font-face{src:url(data:font/woff2;base64," . str_repeat("QUJD", 300000) . ")}.a{background:url(hero.jpg)}"; echo substr(pg_version_css($css, "&"), -30);';

	pg_assert_contains('hero.jpg?v=1700000500', uploaded_css_run('', $body), 'the picture after it');
	pg_assert_contains('hero.jpg?v=1700000500', uploaded_css_run('', 'ini_set("pcre.jit", "0"); ' . $body), 'without the JIT too');
}

// The version is worked out where the file is sent, after its access checks.
function test_get_file_sends_a_stylesheet_with_versions()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_file.php');
	$version = strpos($source, 'pg_css_version($file[\'path\'], $stylesheet)');

	pg_assert_true($version !== false, 'get_file.php asks for the version');
	pg_assert_true($version > strpos($source, '$access_control_type = '), 'after the access checks');
	pg_assert_true($version < strpos($source, '$last_modified = '), 'before Last-Modified');
	pg_assert_true(strpos($source, 'pg_version_css($stylesheet, \'&\')') < strpos($source, "header('Content-length: ' . strlen(\$content))"), 'the length is that of what is sent');
}
