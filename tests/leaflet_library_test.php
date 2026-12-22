<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for the vendored Leaflet, the map of the "Map of places"
 * block (assets/js/pg_map.js): the release files sit unmodified under
 * assets/lib/leaflet/ with their licence and the marker pictures the
 * stylesheet points at, and pg_map.js loads them itself, never by a tag of
 * the page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function leaflet_library_test_source($path)
{
	$file = PG_FUNCTIONS_DIR . '/' . $path;

	return is_file($file) ? (string) file_get_contents($file) : '';
}

function test_leaflet_library_is_the_release_file()
{
	$library = leaflet_library_test_source('assets/lib/leaflet/leaflet.js');

	pg_assert_contains(' * Leaflet 1.9.4, a JS library for interactive maps.', substr($library, 0, 200), 'leaflet.js opens with its own banner');
	// An update copies dist/leaflet.js, dist/leaflet.css, dist/images and
	// LICENSE from the npm package and changes these hashes and the version.
	pg_assert_same('db49d009c841f5ca34a888c96511ae936fd9f5533e90d8b2c4d57596f4e5641a', hash('sha256', $library), 'leaflet.js is the npm release file byte for byte');
	pg_assert_same('a7837102824184820dfa198d1ebcd109ff6d0ff9a2672a074b9a1b4d147d04c6', hash('sha256', leaflet_library_test_source('assets/lib/leaflet/leaflet.css')), 'leaflet.css too');
}

function test_leaflet_library_ships_its_licence()
{
	$licence = leaflet_library_test_source('assets/lib/leaflet/LICENSE');

	pg_assert_same('53e8dc25862014e4324741ca18fbe3611e11d42ef69f59f86ea8c5389647d4cb', hash('sha256', $licence), 'the licence as the package ships it');
	pg_assert_contains('BSD 2-Clause License', $licence);
	pg_assert_contains('Volodymyr Agafonkin', $licence);
}

function test_leaflet_library_has_the_pictures_its_stylesheet_names()
{
	$css = leaflet_library_test_source('assets/lib/leaflet/leaflet.css');

	preg_match_all('~url\(images/([a-z0-9-]+\.png)\)~', $css, $named);
	pg_assert_true(count($named[1]) > 0, 'the stylesheet names pictures');

	foreach (array_unique(array_merge($named[1], array('marker-icon.png', 'marker-icon-2x.png', 'marker-shadow.png'))) as $picture) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/assets/lib/leaflet/images/' . $picture), $picture . ' is there');
	}
}

function test_leaflet_library_loaded_only_by_the_map_script()
{
	$script = leaflet_library_test_source('assets/js/pg_map.js');

	pg_assert_same(1, substr_count($script, "createElement('script')"), 'pg_map.js adds the library\'s tag once');
	pg_assert_same(0, substr_count(leaflet_library_test_source('includes/fn/place_list.php'), 'leaflet.js'), 'the page prints no tag of its own');
	pg_assert_contains("\$lib . '/leaflet.js'", leaflet_library_test_source('includes/fn/place_tiles.php'), 'the address comes from the page\'s settings');
}

// The library is waited for whole, asked for once, and told where its marker
// pictures are: run under Node with a page that records the tags added.
function test_leaflet_library_waits_for_its_stylesheet_under_node()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}

	$script = 'var m = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_map.js') . ');'
		. 'var map = { style: "/site/pinegrap/assets/lib/leaflet/leaflet.css?v=17", script: "/site/pinegrap/assets/lib/leaflet/leaflet.js?v=17" };'
		. 'function page() { var p = { tags: [], n: 0 }; p.win = { document: { createElement: function (t) { return { tag: t }; }, head: { appendChild: function (e) { p.tags.push(e); } } } };'
		. ' p.tag = function (t) { return p.tags.filter(function (e) { return e.tag === t; })[0]; };'
		. ' p.script = function () { p.win.L = { map: function () {}, Icon: { Default: {} } }; p.tag("script").onload(); };'
		. ' p.load = m.libraryLoader(p.win); p.ask = function () { p.load(map, function () { p.n++; }); }; return p; }'
		. 'var r = {};'
		. 'var a = page(); a.ask(); a.ask(); a.script(); r.scriptOnly = a.n; a.ask(); r.between = a.n; a.tag("link").onload(); r.both = a.n; a.ask(); r.later = a.n; r.tags = a.tags.length; r.folder = a.win.L.Icon.Default.imagePath;'
		. 'var b = page(); b.ask(); b.tag("link").onload(); r.styleOnly = b.n; b.script(); r.styleFirst = b.n;'
		. 'var c = page(); c.ask(); c.tag("link").onerror(); c.script(); r.styleFailed = c.n; r.rules = (c.tag("style") || {}).textContent || ""; r.failedFolder = c.win.L.Icon.Default.imagePath;'
		. 'var d = page(); d.win.L = { map: function () {} }; d.ask(); r.own = d.n; r.ownTags = d.tags.length;'
		. 'console.log(JSON.stringify(r));';
	$file = tempnam(sys_get_temp_dir(), 'pgleaflet');
	file_put_contents($file, $script);
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);
	$r = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($r), 'the script runs under Node: ' . implode("\n", $lines));

	if (!is_array($r)) {
		return;
	}

	pg_assert_same(0, $r['scriptOnly'], 'the script alone mounts nothing');
	pg_assert_same(0, $r['between'], 'nor does a map asked for while the stylesheet is on its way');
	pg_assert_same(3, $r['both'], 'every map is mounted once both are there');
	pg_assert_same(4, $r['later'], 'a later map at once');
	pg_assert_same(2, $r['tags'], 'one stylesheet and one script for them all');
	pg_assert_same('/site/pinegrap/assets/lib/leaflet/images/', $r['folder'], 'Leaflet is told its pictures\' folder');
	pg_assert_same(0, $r['styleOnly'], 'the stylesheet alone mounts nothing');
	pg_assert_same(1, $r['styleFirst'], 'the stylesheet may come first');
	pg_assert_same(1, $r['styleFailed'], 'a stylesheet that fails does not keep the map away');
	pg_assert_same('/site/pinegrap/assets/lib/leaflet/images/', $r['failedFolder'], 'and its markers have their pictures');
	pg_assert_contains('.leaflet-container{overflow:hidden}', $r['rules'], 'and its layers stay inside its box');
	pg_assert_same(1, $r['own'], 'a Leaflet the page already has is used');
	pg_assert_same(0, $r['ownTags'], 'without a second one');
}
