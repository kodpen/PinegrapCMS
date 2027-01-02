<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the move run's types step: the kinds whose starter layouts
 * Convert posts, the posted trees kept or dropped, the widget a page type
 * target becomes (a missing kind leaves the page as it is), the System
 * region replaced, the "Page types" row of the dry run and the wiring of the
 * move screen.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');

function _let_type($name, $kind, $state, $held = array())
{
	return array('page_name' => $name, 'kind' => $kind, 'state' => $state, 'held' => $held);
}

function _let_style($types, $skip = '')
{
	return array('kind' => 'style', 'id' => 3, 'name' => 'home', 'skip' => $skip, 'components' => array(), 'pages' => array(),
	             'widgets' => array(), 'stays' => array(), 'designer_php' => array(), 'custom_layouts' => 0, 'types' => $types);
}

function _let_starter()
{
	return array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'loop_area', 'props' => array(), 'children' => array(
			array('type' => 'col', 'props' => array('xs' => '12', 'sm' => '6', 'md' => '4'), 'children' => array(
				array('type' => 'content', 'props' => array('contentType' => 'image', '_bindings' => array('src' => '__image_url')), 'children' => array()),
			)),
		)),
	));
}

function test_let_plan_type_kinds()
{
	$plan = array(
		_let_style(array(_let_type('Shop', 'catalog_listing', 'convert'), _let_type('List', 'form_list_view', 'held', array('sort_3')),
		                 _let_type('Item', 'catalog_item_view', 'file'), _let_type('Shop 2', 'catalog_listing', 'convert'))),
		array('kind' => 'set', 'skip' => '', 'styles' => array(_let_style(array(_let_type('Cart', 'shopping_cart', 'convert'))),
		                                                        _let_style(array(_let_type('Gone', 'search_results', 'convert')), 'refusal'))),
		_let_style(array(_let_type('Skipped', 'order_form', 'convert')), 'refusal'),
	);
	pg_assert_same(array('catalog_listing', 'shopping_cart'), pg_ltd_plan_type_kinds($plan));
	pg_assert_same(array(), pg_ltd_plan_type_kinds(array()));
}

function test_let_starters_clean_drops_what_was_not_listed()
{
	$posted = json_encode(array(
		'catalog_listing' => _let_starter(),
		'shopping_cart'   => _let_starter(),
		'order_form'      => array('type' => 'container', 'props' => array(), 'children' => array()),
		'search_results'  => array('type' => 'root', 'children' => array(array('type' => 'shared_ref', 'props' => array('sharedId' => 9)))),
	));
	$kept = pg_ltd_starters_clean($posted, array('catalog_listing', 'order_form', 'search_results', 'photo_gallery'));
	pg_assert_same(array('catalog_listing'), array_keys($kept), 'an unlisted kind, a tree not rooted at root and one placing a component are dropped');
	pg_assert_same(_let_starter(), $kept['catalog_listing']);
	pg_assert_same(array(), pg_ltd_starters_clean('not json', array('catalog_listing')));
	pg_assert_same(array(), pg_ltd_starters_clean(array('catalog_listing' => _let_starter()), array('catalog_listing')), 'only posted text is read');
	pg_assert_same(array(), pg_ltd_starters_clean(str_repeat(' ', PG_LTD_STARTERS_BYTES + 1), array('catalog_listing')));
}

function test_let_type_widget_puts_the_settings_in()
{
	$facts = array('cfg' => array('product_group_id' => 4, 'search_enabled' => true), 'tree' => array('columns' => 2, 'image_width' => 150));
	$w = pg_ltd_type_widget(_let_type('Shop', 'catalog_listing', 'convert'), $facts, array('catalog_listing' => _let_starter()));
	pg_assert_same(array('regionType' => 'catalog_listing', 'product_group_id' => 4, 'search_enabled' => true), $w['cfg']);
	$col = $w['tree']['children'][0]['children'][0];
	pg_assert_same(array('12', '6', ''), array($col['props']['xs'], $col['props']['sm'], $col['props']['md']));
	pg_assert_same('150', $col['children'][0]['props']['width']);
}

function test_let_type_widget_missing_kind_leaves_the_page()
{
	pg_assert_same(null, pg_ltd_type_widget(_let_type('Cart', 'shopping_cart', 'convert'), array(), array('catalog_listing' => _let_starter())));
	pg_assert_same(null, pg_ltd_type_widget(_let_type('Cart', 'shopping_cart', 'convert'), array(), array()));
}

function test_let_type_splice_takes_the_own_system_region()
{
	$own = array('_id' => 'n7', 'type' => 'region', 'props' => array('regionType' => 'system', 'regionName' => ''), 'children' => array());
	$named = array('type' => 'region', 'props' => array('regionType' => 'system', 'regionName' => 'Sidebar'), 'children' => array());
	$in_shared = array('type' => 'shared_ref', 'props' => array('sharedId' => 3), 'children' => array($own));
	$tree = array('type' => 'root', 'props' => array(), 'children' => array($in_shared, $named,
		array('type' => 'container', 'props' => array(), 'children' => array($own, $own))));
	$ref = array('type' => 'shared_ref', 'props' => array('sharedId' => 12, 'sharedName' => 'shop-catalog-listing-widget'), 'children' => array());
	$count = 0;
	$out = pg_ltd_type_splice($tree, $ref, $count);
	pg_assert_same(1, $count);
	pg_assert_same($in_shared, $out['children'][0], 'a shared component is not entered');
	pg_assert_same($named, $out['children'][1], 'a named System region stays');
	pg_assert_same(array_merge($ref, array('_id' => 'n7')), $out['children'][2]['children'][0], 'the first own one is replaced, its id kept');
	pg_assert_same($own, $out['children'][2]['children'][1], 'only the first');
	$none = 0;
	pg_ltd_type_splice(array('type' => 'root', 'children' => array($named)), $ref, $none);
	pg_assert_same(0, $none);
}

function test_let_page_types_row_in_the_dry_run()
{
	$g = pg_ltd_plan_groups(_let_style(array(_let_type('Shop', 'catalog_listing', 'convert'), _let_type('List', 'form_list_view', 'held', array('sort_3')))));
	$rows = array();
	foreach ($g['editable'] as $r) $rows[$r['key']] = $r['names'];
	pg_assert_same(array('Shop'), $rows['types'] ?? null);
	pg_assert_same(true, strpos(pg_ltd_plan_groups_html($g), 'bi-window-stack') !== false);
}

function test_let_widget_name_by_kind()
{
	pg_assert_same(1, preg_match('/^shop-catalog-listing-widget$/', pg_ltd_widget_name('Shop', 'catalog_listing')));
}

function test_let_wiring()
{
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/temp/legacy_to_designer_starters.json', pg_ltd_starters_path());
	$screen = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/legacy_to_designer.php');
	pg_assert_same(true, strpos($screen, 'hash_equals(') < strpos($screen, 'pg_designer_i18n_map()'), 'the texts are given after the token check');
	pg_assert_same(true, strpos($screen, 'validate_token_field()') < strpos($screen, 'pg_ltd_starters_clean('), 'the posted trees after the form token');
	$run = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	pg_assert_same(true, strpos($run, '_validate_and_clean_tree_json(json_encode($tree), true)') !== false, 'each starter passes the editor\'s tree check as a widget\'s layout');
	pg_assert_same(true, strpos($run, "@unlink(pg_ltd_starters_path());\n") !== false, 'the starters go when the run ends');
	pg_assert_same(true, strpos(pg_ltd_convert_script(), 'StyleDesigner.starterTree(') !== false);
}

// A page given the frame's tree holds its own System region only when the
// frame is split and the region sits in the page content: in an unsplit
// frame, or in a part around the content, it is a shared component's and
// the types step leaves it.
function test_let_page_system_only_in_the_page_content()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_style_design.php');
	$frame = function ($body) {
		return pg_classic_style_frame('<!DOCTYPE html><html><head><title>Site</title></head><body>' . $body . '</body></html>', function ($name) {
			return array('regionType' => 'common');
		})['frame'];
	};
	pg_assert_same(true, pg_ltd_frame_page_system($frame('<header>Top</header><main><pregion></pregion><system></system><pregion></pregion></main><footer>End</footer>')),
		'between the page regions');
	pg_assert_same(false, pg_ltd_frame_page_system($frame('<header>Top</header><main><pregion></pregion><system></system></main><footer>End</footer>')),
		'after the last page region: in the part after the content');
	pg_assert_same(false, pg_ltd_frame_page_system($frame('<header>Top</header><main><system></system></main><footer>End</footer>')),
		'no page region: the frame is one shared component');
	pg_assert_same(false, pg_ltd_frame_page_system($frame('<header><system></system></header><main><pregion></pregion></main><footer>End</footer>')),
		'in the part before the page content');
	pg_assert_same(false, pg_ltd_frame_page_system($frame('<main><pregion></pregion></main>')), 'no System region');
}

// Two pages whose names give the same slug (or none, a name in another
// script) and the same settings: a page type widget is found again by its
// layout too, so the second page never takes the first one's layout.
function test_let_type_widget_found_again_by_its_layout()
{
	if (!class_exists('db')) {
		eval('class db { public static $con; }');
	}
	$cfg = json_encode(array('regionType' => 'catalog_detail'));
	$where = pg_ltd_widget_row_where($cfg, 'design-catalog-detail-widget', 100, '{"type":"root","children":[]}');
	pg_assert_same(true, strpos($where, "MD5(tree_json) = '" . md5('{"type":"root","children":[]}') . "'") !== false, 'the layout is compared');
	pg_assert_same(true, strpos($where, "created_at >= '100'") !== false, 'made by this run');
	pg_assert_same(true, strpos($where, "name = 'design-catalog-detail-widget'") !== false, 'by its name');
	$region = pg_ltd_widget_row_where($cfg, 'home-menu-widget', 100, null);
	pg_assert_same(false, strpos($region, 'tree_json'), 'a region widget is found by name and settings, its starter is the same for every region');
}

// No kind has been measured to look the same: whatever a page type's facts
// are, the run converts none.
function test_let_no_page_type_converts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
	pg_assert_same(array(), pg_ltd_type_kinds_measured());
	foreach (array('catalog_listing', 'login', 'form_item_view', 'order_preview', '') as $kind) {
		$stock = pg_ltd_type_target('Page', array('kind' => $kind, 'held' => array()), false);
		$file = pg_ltd_type_target('Page', array('kind' => $kind, 'held' => array(), 'modified' => true, 'dropped' => array()), false);
		pg_assert_same(array('look', 'look'), array($stock['state'], $file['state']), $kind);
		pg_assert_same(array(false, true), array(isset($stock['file']), $file['file'] ?? false), $kind);
	}
	pg_assert_same('convert', pg_ltd_type_target('Page', array('kind' => 'login', 'held' => array()), false, array('login'))['state'], 'a measured kind');
	pg_assert_same('held', pg_ltd_type_target('Page', array('kind' => 'login', 'held' => array('header')), false, array('login'))['state'], 'a held setting still keeps it');
}

function _let_code_rows($groups)
{
	$out = array();
	foreach ($groups['code'] as $r) $out[$r['label']] = $r;
	return $out;
}

function test_let_dry_run_lists_the_page_types_that_stay()
{
	$g = pg_ltd_plan_groups(array('kind' => 'set', 'skip' => '', 'styles' => array(
		_let_style(array(_let_type('Shop', 'catalog_listing', 'look'), _let_type('Login', 'login', 'look') + array('file' => true))),
		_let_style(array(_let_type('Shop', 'catalog_listing', 'look'), _let_type('Item', 'form_item_view', 'look'))),
	)));
	pg_assert_same(array(), $g['editable'], 'nothing becomes editable by it');
	$row = _let_code_rows($g)[lang('Page types')] ?? null;
	pg_assert_same(array(3, array('Shop', 'Login', 'Item')), array($row['count'] ?? null, $row['names'] ?? null), 'each page once');
	pg_assert_same(true, $g['by_hand']);
	$html = pg_ltd_plan_groups_html($g);
	pg_assert_same(1, substr_count($html, h(lang('To convert a page type by hand, open the page in the Page Design Studio, select its System region and press "Convert to design elements". You see the page before you save it.'))), 'the way by hand, once');
	pg_assert_same(false, pg_ltd_plan_groups(_let_style(array()))['by_hand'], 'not said with no page type');
	pg_assert_same(array(), pg_ltd_plan_type_kinds(array(_let_style(array(_let_type('Shop', 'catalog_listing', 'look'))))), 'the browser builds no starter for them');
}

// The dry run's row and the run's report line count the same pages the same
// way: pages of several styles, one of them read twice by a resumed step.
function test_let_dry_run_and_run_count_the_same()
{
	$a = array(_let_type('Shop', 'catalog_listing', 'look'), _let_type('Held', 'form_list_view', 'held', array('sort_3')), _let_type('Item', 'form_item_view', 'look'));
	$b = array(_let_type('Login', 'login', 'look') + array('file' => true), _let_type('Cart', 'shopping_cart', 'file'));
	$row = _let_code_rows(pg_ltd_plan_groups(array('kind' => 'set', 'skip' => '', 'styles' => array(_let_style($a), _let_style($b)))))[lang('Page types')];

	$state = pg_ltd_state_new(array(3, 4), array('id' => 2, 'username' => 'erdal'), 1764000000);
	$state['index'] = 2;
	$state['type_targets'] = array_merge($a, $b, $a);
	$state = pg_ltd_types_left_line($state);
	pg_assert_same(1, count($state['lines']), 'one line for the run');
	pg_assert_same(3, $row['count']);
	pg_assert_same(lang(array('string' => '{var:1} pages keep their System region: their widget would change how they look.', 'vars' => array((string)$row['count']))), $state['lines'][0]['text']);
	pg_assert_same(array('note', 0), array($state['lines'][0]['kind'], $state['lines'][0]['style']), 'said of the whole run');
	pg_assert_same(0, $state['counts']['skipped'], 'a page that stays by the rule is not a skipped one');
	pg_assert_same(false, isset($state['type_targets']), 'not kept in the report');
	pg_assert_same(array(), pg_ltd_types_left_line(pg_ltd_state_new(array(3), array(), 1))['lines'], 'no line with none');
}

// A starter layout the editor's tree check refuses has a line of its own.
function test_let_refused_starter_has_its_line()
{
	$odd = _let_starter();
	$odd['children'][] = array('type' => 'mystery', 'props' => array(), 'children' => array());
	$check = _validate_and_clean_tree_json(json_encode($odd), true);
	pg_assert_same(false, $check['ok'], 'an element the editor does not know');
	$state = pg_ltd_starters_refused_lines(pg_ltd_state_new(array(3), array(), 1), array('catalog_listing' => $check['error']));
	pg_assert_same(1, count($state['lines']));
	pg_assert_same(array('skipped', 0), array($state['lines'][0]['kind'], $state['lines'][0]['style']));
	pg_assert_same(true, strpos($state['lines'][0]['text'], '"catalog_listing"') !== false && strpos($state['lines'][0]['text'], $check['error']) !== false, 'the kind and the reason');
	$run = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php') . (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legacy_earlier_designs.php');
	pg_assert_same(2, substr_count($run, '$state = pg_ltd_starters_refused_lines($state, pg_ltd_starters_keep($starters));'), 'both runs say it');
}

// The tree StyleDesigner.starterTree() gives for each kind, as the move
// screen posts them; null without Node. The editor's script is loaded whole:
// outside the editor it needs only a page to ask for elements that are not
// there.
function _let_editor_starters($kinds)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$js = <<<'JS'
var box = function () { return { innerHTML: '', style: {}, dataset: {}, classList: { add: function () {}, remove: function () {} }, setAttribute: function () {}, appendChild: function () {}, addEventListener: function () {} }; };
globalThis.window = globalThis;
globalThis.addEventListener = function () {};
globalThis.location = { search: '', hash: '', href: '', pathname: '' };
globalThis.sdDesign = { i18n: {} };
globalThis.document = {
	readyState: 'loading', documentElement: box(), head: box(), body: box(),
	addEventListener: function () {}, createElement: box, createTextNode: box,
	getElementById: function () { return null; }, querySelector: function () { return null; }, querySelectorAll: function () { return []; }
};
require('vm').runInThisContext(require('fs').readFileSync(process.argv[2], 'utf8') + '\n;globalThis.StyleDesigner = StyleDesigner;');
var trees = {};
process.argv[3].split(',').forEach(function (kind) { trees[kind] = StyleDesigner.starterTree(kind); });
require('fs').writeFileSync(process.argv[4], JSON.stringify(trees));
JS;
	$script = tempnam(sys_get_temp_dir(), 'pglet');
	$answer = tempnam(sys_get_temp_dir(), 'pglet');
	file_put_contents($script, $js);
	$out = array();
	exec('node ' . escapeshellarg($script) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js')
		. ' ' . escapeshellarg(implode(',', $kinds)) . ' ' . escapeshellarg($answer) . ' 2>&1', $out, $code);
	$trees = json_decode((string)file_get_contents($answer), true);
	unlink($script);
	unlink($answer);
	pg_assert_same(0, $code, 'the editor\'s script runs: ' . implode("\n", array_slice($out, 0, 8)));
	return (array)$trees;
}

// The starter layout of every kind a classic page becomes passes the check as
// a widget's layout, unchanged; the same tree as a page is refused.
function test_let_every_starter_passes_as_a_widget_layout()
{
	$kinds = array_values(array_unique(pg_classic_widget_kinds()));
	$trees = _let_editor_starters($kinds);
	if ($trees === null) {
		pg_assert_true(true, 'no Node here');
		return;
	}
	$refused = array();
	$changed = array();
	$as_page = array();
	foreach ($kinds as $kind) {
		pg_assert_true(is_array($trees[$kind] ?? null), $kind . ' has a starter layout');
		$json = json_encode($trees[$kind]);
		$check = _validate_and_clean_tree_json($json, true);
		if (!$check['ok']) $refused[$kind] = $check['error'];
		elseif (json_decode($check['cleaned_json'], true) !== $trees[$kind] || $check['warnings']) $changed[] = $kind;
		$page = _validate_and_clean_tree_json($json);
		if ($page['ok']) $as_page[] = $kind;
	}
	pg_assert_same(array(), $refused, 'no starter is refused');
	pg_assert_same(array(), $changed, 'none is changed');
	pg_assert_same(array(), $as_page, 'on a page their lists stand outside a widget');
}

// Only the record list's rule is another one: a page's tree is refused in the
// same words, and a widget's layout keeps every other rule of a page.
function test_let_widget_layout_keeps_the_page_rules()
{
	$page = _validate_and_clean_tree_json(json_encode(_let_starter()));
	pg_assert_same(false, $page['ok']);
	pg_assert_same(lang('A list of a widget\'s values stands outside its widget. Move it back into the widget or remove it, then save again.'), $page['error']);
	pg_assert_same(true, _validate_and_clean_tree_json(json_encode(_let_starter()), true)['ok']);

	$deep = array('type' => 'semantic', 'props' => array('tag' => 'b'), 'children' => array());
	for ($i = 0; $i < 62; $i++) $deep = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array($deep));
	$faults = array(
		'an unknown element'                  => array('type' => 'mystery', 'props' => array(), 'children' => array()),
		'an element without its tag'          => array('type' => 'semantic', 'props' => array(), 'children' => array()),
		'a region with none chosen'           => array('type' => 'region', 'props' => array('regionType' => 'menu', 'regionName' => ''), 'children' => array()),
		'another widget\'s part with a main loop' => array('type' => 'semantic', 'props' => array('tag' => 'div', 'partOf' => 12), 'children' => array(
			array('type' => 'loop_area', 'props' => array(), 'children' => array()))),
		'a tree nested too deeply'            => $deep,
	);
	foreach ($faults as $what => $node) {
		$as_page = _validate_and_clean_tree_json(json_encode(array('type' => 'root', 'props' => array(), 'children' => array($node))));
		// Beside the list, and inside it.
		$beside = _let_starter();
		$beside['children'][] = $node;
		$inside = _let_starter();
		$inside['children'][0]['children'][] = $node;
		foreach (array($beside, $inside) as $tree) {
			$check = _validate_and_clean_tree_json(json_encode($tree), true);
			pg_assert_same(false, $check['ok'], $what . ' is refused');
			pg_assert_same($as_page['error'], $check['error'], $what . ': the page\'s sentence');
		}
	}
}
