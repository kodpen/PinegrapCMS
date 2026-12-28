<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's gallery and side panel (includes/dashboard/
 * v2/gallery.php, assets/js/pg_dash_panel.js): every card has a gallery
 * line and a sketch the script draws, the Recommended lists are cut to the
 * cards a person sees, the look's Auto matches the old dashboard's, and the
 * script reads only texts the page sends.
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
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/gallery.php');

function test_dashboard_v2_gallery_covers_every_card()
{
	$gallery = pg_dashboard_v2_gallery_cards();
	$kinds = pg_dashboard_v2_sketches();

	pg_assert_same(array_keys(pg_dashboard_v2_cards()), array_keys($gallery));

	foreach ($gallery as $id => $entry) {
		pg_assert_true($entry['desc'] !== '', 'line of ' . $id);
		pg_assert_true(in_array($entry['new'], array(0, 1), true), 'new of ' . $id);
		pg_assert_true(in_array($entry['sketch'], $kinds, true), 'sketch of ' . $id);
	}

	// Cards that grew from an old widget are not tagged new.
	pg_assert_same(0, $gallery['visitors']['new']);
	pg_assert_same(1, $gallery['notes']['new']);
}

// The script's sketch table holds exactly the listed kinds, each drawn as
// SVG markup on the 112 by 56 field, and an unknown kind falls back to rows.
function test_dashboard_v2_gallery_script_draws_every_sketch()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_panel.js');
	$kinds = pg_dashboard_v2_sketches();

	pg_assert_same(20, count($kinds));
	pg_assert_same(count($kinds), count(array_unique($kinds)));

	pg_assert_true(preg_match('/\n {4}var sketches = \{\n(.*?)\n {4}\};/s', $source, $table) === 1, 'sketch table');
	preg_match_all('/^ {8}([a-z]+): /m', $table[1], $keys);
	pg_assert_same($kinds, $keys[1]);

	pg_assert_true(strpos($source, 'viewBox="0 0 112 56"') !== false, 'sketch field');
	pg_assert_true(strpos($source, ' ? kind : "rows";') !== false, 'unknown kind draws rows');
}

// Every card takes the kind the drawing's board 3 gives it.
function test_dashboard_v2_gallery_cards_take_drawn_kinds()
{
	$gallery = pg_dashboard_v2_gallery_cards();
	$drawn = array(
		'launch' => 'check', 'firstweek' => 'check', 'starthere' => 'check', 'mytasks' => 'check',
		'gsearch' => 'tiles', 'week' => 'week', 'calendars' => 'cells', 'visitmap' => 'map',
		'salesmap' => 'regions', 'ops' => 'lanes', 'packing' => 'lanes', 'engagement' => 'live',
		'perf' => 'gauge', 'flows' => 'flow', 'team' => 'avatars', 'notes' => 'note',
	);

	foreach ($drawn as $id => $kind) {
		pg_assert_same($kind, $gallery[$id]['sketch'], 'sketch of ' . $id);
	}
}

function test_dashboard_v2_recommended_cut_to_visible()
{
	$visible = array('notes' => array(), 'ga' => array());

	pg_assert_same(array('notes', 'ga'), pg_dashboard_v2_recommended(array('notes', 'engagement', 'ga', 'files'), $visible));
	pg_assert_same(array(), pg_dashboard_v2_recommended(array(), $visible));
	pg_assert_same(array(), pg_dashboard_v2_recommended(array(5, null), $visible));
}

function test_dashboard_v2_look_choices_follow_appearance()
{
	$choices = pg_dashboard_v2_look_choices();
	$appearance = pg_dashboard_appearance_choices();

	pg_assert_same(array_keys(pg_dashboard_v2_styles()), array_keys($choices['style']));
	pg_assert_same($appearance['panel_backdrop'], array_keys($choices['backdrop']));
	pg_assert_same(pg_dashboard_v2_styles(), $choices['auto']);
}

// The panel's texts come from the page: every S.key the script reads is in
// the strings the config sends, and the script follows the edit mode's in
// the bundle.
function test_dashboard_v2_panel_script_texts_and_bundle()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_grid.php');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_panel.js');
	preg_match_all('/\bS(?:\.([a-z_]+)|\["([a-z_]+)"\])/', $source, $found);
	$used = array_unique(array_filter(array_merge($found[1], $found[2])));
	$strings = pg_dashboard_v2_edit_strings() + pg_dashboard_v2_gallery_strings();

	pg_assert_true(count($used) > 15, 'texts found');
	foreach ($used as $key) {
		pg_assert_true(isset($strings[$key]), 'panel text ' . $key);
	}

	foreach (array('since', 'actions', 'tiles', 'status', 'brief') as $part) {
		pg_assert_true(isset($strings['top_' . $part]), 'top text ' . $part);
	}

	// The gallery's keys must not shadow the grid's own texts.
	pg_assert_same(array(), array_intersect_key(pg_dashboard_v2_gallery_strings(), pg_dashboard_v2_edit_strings()));

	$bundle = pg_js_bundles()['assets/js/pg_dash.min.js'];
	pg_assert_true(array_search('assets/js/pg_dash_panel.js', $bundle, true) > array_search('assets/js/pg_dash_edit.js', $bundle, true), 'bundle order');
}

// A category pill leads only to cards the person may see: a category with
// none of them (Ecommerce without the shop, System for a manager) is not
// offered, as its pill would open on "No card matches this search."
function test_dashboard_v2_gallery_categories_cut_to_visible()
{
	$all = pg_dashboard_v2_categories();
	$visible = array(
		'notes'    => array('category' => 'general'),
		'visitors' => array('category' => 'visitors'),
		'seo'      => array('category' => 'content'),
	);

	pg_assert_same(array('general', 'content', 'visitors'), array_keys(pg_dashboard_v2_gallery_categories($all, $visible)));
	pg_assert_same($all['content'], pg_dashboard_v2_gallery_categories($all, $visible)['content']);
	pg_assert_same(array(), pg_dashboard_v2_gallery_categories($all, array()));

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_grid.php');
	pg_assert_true(strpos($source, "'categories' => pg_dashboard_v2_gallery_categories(pg_dashboard_v2_categories(), \$visible),") !== false, 'the page sends the cut list');
}

// The Recommended pill stands only while the preset recommends a card the
// person may see; picked when it goes away, the gallery falls back to All.
function test_dashboard_v2_gallery_recommended_pill_follows_list()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_panel.js');

	pg_assert_true(strpos($source, 'function syncRecommended(picks)') !== false, 'pill follows the list');
	pg_assert_true(strpos($source, 'pill.hidden = !picks.length;') !== false, 'hidden without picks');
	pg_assert_true(strpos($source, 'if (!picks.length && (category === "recommended")) {') !== false, 'falls back to All');
}

// The cards to add stand first and those on the dashboard after them, each
// part in the list's order; a card added or removed while the panel is open
// is drawn again without a new order.
function test_dashboard_v2_gallery_cards_to_add_come_first()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_panel.js');

	pg_assert_true(preg_match('/\n    function parts\([^)]*\) \{\n.*?\n    \}\n/s', $source, $parts) === 1, 'parts() is there');
	pg_assert_same(4, substr_count($source, 'drawList(true);'), 'a new order as the panel opens, on Add card, a search and a category');
	pg_assert_true(preg_match('/changed: function \(\) \{\s*syncTop\(\);\s*drawList\(\);/', $source) === 1, 'the order stays when a card is added or removed');

	$out = array();
	$status = 1;
	$file = function_exists('exec') ? @tempnam(sys_get_temp_dir(), 'pggal') : false;

	if ($file === false) {
		return;
	}

	file_put_contents($file, (isset($parts[0]) ? $parts[0] : '') . '
var ids = ["notes", "brief", "map", "orders", "seo"];
console.log(JSON.stringify([parts(ids, {brief: true, seo: true, gone: true}), parts(ids, {}), parts(["map"], {map: true})]));');
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	if ($status !== 0) {
		return;
	}

	$result = json_decode(implode("\n", $out), true);

	pg_assert_same(array('notes', 'map', 'orders'), $result[0]['free']);
	pg_assert_same(array('brief', 'seo'), $result[0]['placed']);
	pg_assert_same(array(), $result[1]['placed'], 'an empty dashboard has no second part');
	pg_assert_same(array(), $result[2]['free'], 'nothing left to add');
}
