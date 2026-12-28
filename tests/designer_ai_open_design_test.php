<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Whole design" on a site with several designs
 * (includes/fn/designer_ai_design.php): what the assistant is told of the
 * open design, the order and the designs of the places it finds, the change
 * outside it that is refused, what counts as named, and the card's words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_prompts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_design.php');
require_once(__DIR__ . '/helpers/php_run.php');

// The live design 1 (Kodpen) and the draft 2 (Night Market), which is open.
// Header 10 and footer 11 are the live one's, 20 the draft's, 30 both's, 21
// stands inside 20, 40 is placed nowhere.
function _dai_open_site()
{
	$pages = array(
		array('page_id' => 1, 'page_name' => 'about', 'page_title' => '', 'page_style' => 1, 'style_name' => 'Kodpen'),
		array('page_id' => 5, 'page_name' => 'night-home', 'page_title' => '', 'page_style' => 2, 'style_name' => 'Night Market'),
		array('page_id' => 4, 'page_name' => 'night-contact', 'page_title' => '', 'page_style' => 2, 'style_name' => 'Night Market'),
	);
	$components = array();

	foreach (array(30 => 'Cookie bar', 11 => 'Kodpen footer', 10 => 'Main header', 21 => 'Menu', 20 => 'Night header', 40 => 'Old banner') as $id => $name) {
		$components[] = array('id' => $id, 'name' => $name);
	}

	return pg_design_ai_open_design_of(array('page_id' => 5, 'style_id' => 2, 'style_name' => 'Night Market'), $pages, $components,
		array(10 => array(1 => 1), 11 => array(1 => 1), 30 => array(1 => 1, 2 => 1)), array(21 => array(20)), array(20));
}

function test_designer_ai_open_design_owns_its_places()
{
	$open = _dai_open_site();

	pg_assert_same(array(21, 20), $open['here'], 'placed in the tab, saved or not, and what stands in it');
	pg_assert_same(array(21 => 'Menu', 20 => 'Night header', 30 => 'Cookie bar'), $open['components'], 'the open page\'s first');
	pg_assert_same(array(5 => 'night-home', 4 => 'night-contact'), $open['pages']);
	pg_assert_same(array('Night Market', 'Kodpen'), pg_design_ai_design_names($open, 30));

	$told = implode("\n", pg_design_ai_open_design_lines($open));
	pg_assert_contains('design 2: Night Market', $told);
	pg_assert_contains('component_id 20: Night header (on the open page)', $told);
	pg_assert_true(strpos($told, 'Main header') === false, 'the live header is not the open design\'s');
}

// A component standing in one that stands in itself ends the walk.
function test_designer_ai_open_design_loop_ends()
{
	pg_assert_same(array(1 => array(7), 2 => array(7)), pg_design_ai_component_designs(array(1 => array(7 => 1)), array(1 => array(2), 2 => array(1))));
}

function test_designer_ai_open_design_first_in_lists()
{
	$open = _dai_open_site();
	$pages = array();

	foreach (array(1 => 1, 4 => 2, 5 => 2) as $id => $style) {
		$pages[] = array('page_id' => $id, 'page_name' => 'p' . $id, 'page_title' => '', 'page_style' => $style);
	}

	$list = pg_design_ai_site_list_present(pg_design_ai_open_first($pages, $open), array(), pg_design_ai_open_components_first(array(array('id' => 10, 'name' => 'Main header'), array('id' => 20, 'name' => 'Night header'), array('id' => 30, 'name' => 'Cookie bar')), $open), array(), '/', 200, $open);

	pg_assert_same(array(5, 4, 1), array_column($list['pages'], 'page_id'));
	pg_assert_same(array('Night Market', 'Night Market', 'Kodpen'), array_column($list['pages'], 'design'));
	pg_assert_same(array(20, 30, 10), array_column($list['components'], 'component_id'));
	pg_assert_same(array(true, true, false), array_column($list['components'], 'open_design'));
	pg_assert_same(array('Night Market', 'Kodpen'), $list['components'][1]['designs'], 'a component of both');
}

function test_designer_ai_open_design_refusal()
{
	$open = _dai_open_site();
	$header = array('component_id' => 10, 'page_name' => 'Main header', 'style_id' => 0);
	$ask = 'Change "Kodpen" in the top menu to "Night"';
	$no = pg_design_ai_design_refusal($open, $header, $ask);

	pg_assert_contains('belongs to the design "Kodpen", not to "Night Market"', $no);
	pg_assert_contains('"Night header" (component_id 20, on the open page)', $no);
	pg_assert_true(pg_design_ai_design_refusal($open, array('component_id' => 0, 'page_name' => 'about', 'style_id' => 1), $ask) !== '', 'a page of another design');

	pg_assert_same('', pg_design_ai_design_refusal($open, $header, 'Change the top menu of the Kodpen design'), 'the design named');
	pg_assert_same('', pg_design_ai_design_refusal($open, $header, 'Make the main header blue'), 'the component named');

	foreach (array(20, 21, 30, 40) as $id) {
		pg_assert_same('', pg_design_ai_design_refusal($open, array('component_id' => $id, 'page_name' => 'x', 'style_id' => 0), $ask), 'its own, both\'s or nobody\'s: ' . $id);
	}

	pg_assert_same('', pg_design_ai_design_refusal($open, array('component_id' => 0, 'page_name' => 'x', 'style_id' => 2), $ask));
	pg_assert_same('', pg_design_ai_design_refusal(null, $header, $ask), 'one design on the site');
}

function test_designer_ai_open_design_named()
{
	$own = array('Night Market', 'Kodpen shop', 'Main menu bar');

	foreach (array(
		array('Kodpen tasarımındaki üst menüyü değiştir', 'Kodpen', true),
		array("KODPEN'in tasarımı", 'Kodpen', true),
		array('in the design "Kodpen" make the menu red', 'Kodpen', true),
		array('write Kodpen in the top menu', 'Kodpen', false),
		array('change the header', 'Header', false),
		array('change the Header component', 'Header', true),
		array('Ana Menü\'yü kısalt', 'Ana menü', true),
		array('Işık Mağazasını düzelt', 'ışık mağaza', true),
		array('replace "Our Main Header" with "Hi"', 'Main Header', false),
		array("replace 'Our Main Header' with 'Hi'", 'Main Header', false),
		array('"Kodpen" parçasında telefonu değiştir', 'Kodpen', true),
		array('make the main menu bar red', 'Main menu', false),
		array('change the Kodpen shop design', 'Shop', false),
		array('anything', '', false),
	) as $one) {
		pg_assert_same($one[2], pg_design_ai_named_in($one[0], $one[1], $own), $one[0] . ' / ' . $one[1]);
	}
}

function test_designer_ai_open_design_card()
{
	$open = _dai_open_site();

	pg_assert_same('Used in the design Kodpen, not in the one that is open', pg_design_ai_design_told(pg_design_ai_design_step($open, 0, 10)));
	pg_assert_same('Used in the designs Night Market, Kodpen', pg_design_ai_design_told(pg_design_ai_design_step($open, 0, 30)));
	pg_assert_same('In the design Kodpen, not in the one that is open', pg_design_ai_design_told(pg_design_ai_design_step($open, 1, 0)));
	pg_assert_same(null, pg_design_ai_design_step($open, 0, 20));
	pg_assert_same(null, pg_design_ai_design_step(null, 1, 0));
	pg_assert_same('', pg_design_ai_design_told(null), 'a card made before');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_reach.php');
	$card = pg_design_ai_talk_card(array('id' => 9, 'status' => 'pending', 'page_name' => 'Main header', 'ops_count' => 1, 'designs_told' => 'Used in the design Kodpen'), false, null, '');
	pg_assert_contains('Used in the design Kodpen', json_encode($card), 'the talk\'s card in the panel');
	$board = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_contains('proposal.designs_told', substr($board, strpos($board, 'designNode: function'), 2500), 'the Workspace\'s card');
}

// One design: the first message and the places say what they said.
function test_designer_ai_open_design_one_design_changes_nothing()
{
	$page = array('page_id' => 4, 'page_name' => 'about');

	pg_assert_same(array(), pg_design_ai_design_facts(null, 1));
	pg_assert_same(array(array('page_id' => 9), array('page_id' => 2)), pg_design_ai_open_first(array(array('page_id' => 9), array('page_id' => 2)), null));
	pg_assert_same(pg_design_ai_site_brief($page, 'Hi', 'English'), pg_design_ai_site_brief($page, 'Hi', 'English', '', null));
	pg_assert_true(strpos(pg_design_ai_site_brief($page, 'Hi', 'English'), 'designs') === false);
	pg_assert_contains('Night Market', pg_design_ai_site_brief($page, 'Hi', 'English', '', _dai_open_site()));
}

// The gate stands on both ways a change becomes a card: a tool of the
// request and a proposal made through the API.
function test_designer_ai_open_design_gate_on_both_ways()
{
	$got = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_INIT_LOADED', true);
class db { public static $con = null; }
$GLOBALS['two'] = true;
$GLOBALS['saved'] = 0;
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function e($text) { return addslashes((string) $text); }
function pg_schema_has() { return true; }
function waf_table_has_column() { return true; }
function pg_recycle_bin_folder_id() { return 0; }
function pg_multi_page_design_ready() { return true; }
function get_folders_in_folder() { return array(); }
function pg_sw_away_of($node) { return 0; }
function _tree($child) { return json_encode(array('_id' => 'sd_1', 'type' => 'root', 'props' => array(), 'children' => array($child))); }
function _text() { return _tree(array('_id' => 'sd_2', 'type' => 'content', 'props' => array('contentType' => 'heading', 'tag' => 'h2', 'text' => 'Kodpen'), 'children' => array())); }
function _page($id)
{
	$design = ($id === 1 && $GLOBALS['two']) ? 1 : 2;
	return array('page_id' => $id, 'page_name' => 'p' . $id, 'page_title' => '', 'page_folder' => 0, 'page_style' => $design, 'page_timestamp' => 1, 'style_name' => 'Design ' . $design, 'style_layout' => '', 'style_framework' => 'bootstrap5',
		'page_tree_json' => _tree(array('_id' => 'sd_3', 'type' => 'shared_ref', 'props' => array('sharedId' => ($id === 1) ? 10 : 20), 'children' => array())));
}
function db_item($sql)
{
	if (preg_match("/FROM shared_components WHERE id = '(\d+)'/", $sql, $m)) return array('id' => (int) $m[1], 'name' => 'Part ' . $m[1], 'tree_json' => _text());
	return preg_match("/page\.page_id = '(\d+)'/", $sql, $m) ? _page((int) $m[1]) : null;
}
function db_items($sql)
{
	if (strpos($sql, 'FROM shared_components') !== false) return array(array('id' => 10, 'name' => 'Part 10', 'tree_json' => _text()), array('id' => 20, 'name' => 'Part 20', 'tree_json' => _text()));
	return (strpos($sql, 'FROM page') !== false) ? array(_page(1), _page(5)) : array();
}
function db_value($sql) { return 0; }
function db($sql) { return true; }
function pg_design_ai_placing_rows($sql)
{
	return (strpos($sql, 'FROM page') === false) ? array() : array(array('page_style' => $GLOBALS['two'] ? 1 : 2, 'parts' => array(10)), array('page_style' => 2, 'parts' => array(20)));
}
require $pg_dir . '/includes/fn/tree_search.php';
require $pg_dir . '/includes/fn/designer.php';
require $pg_dir . '/includes/designer_ai.php';
function _try($component, $note)
{
	$row = array('id' => 3, 'page_id' => 5, 'node_id' => PG_DESIGN_AI_SITE, 'message_id' => 0, 'note_id' => 0, 'note_text' => $note, 'agent' => 'ai', 'asked_by' => 3);
	$made = pg_design_ai_proposal_create(array('component_id' => $component, 'ops' => array(array('op' => 'edit_text', 'node' => 'sd_2', 'text' => 'Night')), 'request' => $row, 'agent' => 'claude', 'requested_by' => 3, 'dry_run' => true));
	return (string) ($made['error'] ?? '');
}
$own = _try(20, 'Write Night');
$other = _try(10, 'Write Night');
$named = _try(10, 'Write Night in the Part 10 component');
$GLOBALS['two'] = false;
$one = _try(10, 'Write Night');
echo json_encode(array('own' => $own, 'other' => $other, 'named' => $named, 'one' => $one));
PHP
	);

	if ($got === null) {
		return;
	}

	$out = is_array($got) ? $got : json_decode((string) $got, true);
	pg_assert_true(isset($out['other']), 'the script runs: ' . print_r($got, true));
	pg_assert_contains('belongs to the design "Design 1"', $out['other'], 'the other design\'s component');
	pg_assert_true(strpos($out['own'] . $out['named'] . $out['one'], 'belongs to the design') === false, 'its own, a named one, and a site of one design: ' . print_r($out, true));

	$tool = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
	$tool = substr($tool, strpos($tool, 'function pg_design_ai_tool_run('));
	$gate = strpos($tool, 'pg_design_ai_design_refusal(');
	pg_assert_true(($gate !== false) && ($gate < strpos($tool, 'pg_design_ai_base_tree(')), 'the request\'s own tools ask before anything is read or changed');
}
