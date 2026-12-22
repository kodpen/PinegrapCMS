<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visual designer's lists of ad regions, menus and other
 * regions: they are read again when the window is returned to and when the
 * Options panel shows a chosen name the list does not hold, so a region made
 * after the editor opened is found. The checks of the editor's functions run
 * under Node; on a machine without Node that half is skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function designer_region_lists_test_js()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The block of the core that reads the lists again, '' when absent.
function designer_region_lists_test_block()
{
	return preg_match('/^    \/\/ ── The region lists, read again ──$.*?^    \/\/ ── end of the region lists ──$/ms', designer_region_lists_test_js(), $m) ? $m[0] : '';
}

// Runs `$code` in Node over the block, with a panel of choices, a server
// that answers `answer` and a count of the panel's draws.
function designer_region_lists_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$block = designer_region_lists_test_block();
	pg_assert_true($block !== '', 'the block is in the core');

	if ($block === '') {
		return null;
	}

	$fixture = <<<'JS'
var on = {}, focused = true, choices = [], draws = 0, asked = 0, folders = 0, selectedNode = null;
var window = { addEventListener: function (t, f) { on[t] = f; } };
var document = {
    hidden: false, hasFocus: function () { return focused; },
    addEventListener: function (t, f) { on[t] = f; },
    getElementById: function () { return { querySelectorAll: function () { return choices; } }; }
};
function choice(key, value) { return { value: value, getAttribute: function (a) { return a === 'data-sw-cfg' ? key : null; } }; }
var regionData = { ad_regions: ['old'], menu_regions: ['main'], tag_cloud_regions: [] };
var answer = { status: 'success', regions: { ad_regions: ['new', 'old'], menu_regions: ['main'], tag_cloud_regions: [] } };
function _pgApiPost(sub, extra) { asked++; out.sub = [sub, extra.action, extra.sub_action]; return Promise.resolve(JSON.parse(JSON.stringify(answer))); }
function _sdTagCloudPageNames() { return regionData.tag_cloud_regions; }
function buildRegionNames(type) { return [['', '-']].concat((regionData[type + '_regions'] || []).map(function (n) { return [n, n]; })); }
function needsName(t) { return t === 'ad' || t === 'menu'; }
function renderProperties() { draws++; _sdRegionsMissing(); }
var _swFoldersCache = null;
function _fetchFolders(cb, force) { if (force) folders++; }
function settle() { return new Promise(function (r) { setTimeout(r, 5); }); }
JS;
	$script = "var out = {};\n" . $fixture . "\n" . $block . "\n(async function () {\n" . $code . "\nconsole.log(JSON.stringify(out));\n})();";
	$file = @tempnam(sys_get_temp_dir(), 'pgrl');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_designer_region_lists_missing_name()
{
	$res = designer_region_lists_test_node(<<<'JS'
choices = [choice('ad_region_name', 'old'), choice('menu_name', '')];
renderProperties(); await settle();
out.known = [asked, draws];
choices = [choice('ad_region_name', 'new')];
renderProperties(); await settle();
out.made = [asked, draws, regionData.ad_regions];
choices = [choice('ad_region_name', 'gone')];
renderProperties(); await settle(); renderProperties(); await settle();
out.gone = [asked, draws];
choices = [];
selectedNode = { type: 'region', props: { regionType: 'menu', regionName: 'side' } };
answer.regions.menu_regions = ['main', 'side'];
renderProperties(); await settle();
out.region = [asked, regionData.menu_regions];
JS
	);

	if ($res === null) {
		return;
	}

	pg_assert_same(array('shared_component', 'list_regions'), array_slice($res['sub'], 1), 'the request');
	pg_assert_same(array(0, 1), $res['known'], 'names the lists hold ask nothing');
	pg_assert_same(array(1, 3, array('new', 'old')), $res['made'], 'a name they do not hold reads them again and draws the panel once more');
	pg_assert_same(array(2, 5), $res['gone'], 'a name that is gone is asked for once, and the same answer draws nothing');
	pg_assert_same(array(3, array('main', 'side')), $res['region'], 'also the name of a classic region');
}

function test_designer_region_lists_return()
{
	$res = designer_region_lists_test_node(<<<'JS'
_swFoldersCache = [];
on.blur(); await settle(); on.focus(); await settle();
out.inside = [asked, folders];
on.blur(); focused = false; await settle(); focused = true; on.focus(); await settle();
out.back = [asked, folders, draws, regionData.ad_regions];
document.hidden = true; on.visibilitychange(); document.hidden = false; on.visibilitychange(); on.focus(); await settle();
out.tab = [asked, draws];
answer = { status: 'error' };
on.blur(); focused = false; await settle(); focused = true; on.focus(); await settle();
out.refused = regionData.ad_regions;
JS
	);

	if ($res === null) {
		return;
	}

	pg_assert_same(array(0, 0), $res['inside'], 'going between the canvas and the panels is not a return');
	pg_assert_same(array(1, 1, 1, array('new', 'old')), $res['back'], 'a return to the window reads the lists again, the folders too');
	pg_assert_same(array(2, 1), $res['tab'], 'a return to the tab asks once, and the same answer draws nothing');
	pg_assert_same(array('new', 'old'), $res['refused'], 'a refused request leaves the lists');
}

function test_designer_region_lists_wiring()
{
	$js = designer_region_lists_test_js();
	pg_assert_same(1, preg_match('/^    function renderProperties\(.*?^    \}$/ms', $js, $m), 'renderProperties()');
	pg_assert_contains('_sdRegionsMissing();', $m[0], 'each draw of the panel looks for a missing name');

	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');
	pg_assert_contains("case 'list_regions':", $php, 'the panel action');
	pg_assert_same(1, preg_match('/\$_sc_read_only = array\((.*?)\);/s', $php, $m), 'the reading actions');
	pg_assert_contains("'list_regions'", $m[1], 'open to whoever may open the editor, as the lists in the page are');
	pg_assert_contains("'list_regions'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php'), 'and it clears no page cache');
}
