<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_menu_use() and pg_menu_use_link_components()
 * (includes/fn/menu_use.php) over designs, pages, regions and components held
 * in arrays. Prints the outcome as JSON after @@RESULT@@, with the number of
 * queries. The search inside the pages is the database's: here each condition
 * is read back into the texts it looks for.
 *
 * Usage: php menu_use_run.php <a case of $worlds> [assistant <request> <role>]
 *
 * With "assistant" it prints what includes/workspace/ai_menu_use.php tells the
 * assistant and the card instead: the item 90 "Hakkımızda" stands in the menu
 * site-menu (12), 91 "Bize ulaşın" in footer (13).
 *
 * Not a test file: tests/menu_use_test.php and
 * tests/workspace_ai_menu_use_test.php run it as a process of its own,
 * because it declares its own database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

function run_node($type, $props, $children = array()) { return array('type' => $type, 'props' => $props, 'children' => $children); }
function run_tree($children) { return json_encode(run_node('root', array(), $children), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

$link = function ($text) { return run_node('content', array('contentType' => 'link', 'text' => $text, 'href' => '/x')); };
$header = array('id' => 5, 'name' => 'Site header', 'category' => '', 'tree_json' => run_tree(array($link('Anasayfa'), $link('Hizmetlerimiz'), run_node('content', array('contentType' => 'paragraph', 'text' => 'Kampanyalar'), array()))), 'system_region_config' => null);
$widget = array('id' => 6, 'name' => 'Menu', 'category' => '', 'tree_json' => '', 'system_region_config' => json_encode(array('regionType' => 'menu_region', 'menu_name' => 'site-menu')));
$holder = array('id' => 7, 'name' => 'Old header', 'category' => '', 'tree_json' => run_tree(array(run_node('shared_ref', array('sharedId' => 6)))), 'system_region_config' => null);
$page = function ($id, $code, $folder = 1, $style = 0, $tree = '') { return array('page_id' => $id, 'page_folder' => $folder, 'page_style' => $style, 'mobile_style_id' => 0, 'page_tree_code' => $code, 'page_tree_json' => $tree, 'layout_type' => ''); };
$studio = '<main><!--pg-shared-ref:5--></main>';

$worlds = array(
	// The header is a component; no page draws the classic menu.
	'studio' => array('pages' => array($page(1, $studio), $page(2, $studio)), 'components' => array($header)),
	// The classic menu stands in the design its folder's pages are drawn with.
	'classic' => array('pages' => array($page(1, '')), 'styles' => array(7 => '<nav><MENU>Site-Menu</MENU></nav>')),
	// Both: the pages hold the component, one design draws the other menu.
	'both' => array('pages' => array($page(1, $studio), $page(2, '', 1, 8)), 'styles' => array(8 => '<menu>footer</menu>'), 'components' => array($header)),
	// The tag stands only in a design no page is drawn with.
	'design_unused' => array('pages' => array($page(1, $studio, 1, 9)), 'styles' => array(9 => '<menu>site-menu</menu>'), 'components' => array($header)),
	'page_binned' => array('pages' => array($page(1, '<menu>site-menu</menu>', 3)), 'components' => array($header)),
	'page_code' => array('pages' => array($page(1, '<menu>site-menu</menu><div></div>'))),
	// The page places a component that places a Menu widget.
	'widget' => array('pages' => array($page(1, '<!--pg-shared-ref:7-->')), 'components' => array($widget, $holder)),
	'widget_unplaced' => array('pages' => array($page(1, $studio)), 'components' => array($header, $widget, $holder)),
	'placement' => array('pages' => array($page(1, '<!--pg-placement:eyJ--><!--pg-shared-ref:6-->', 1, 0, run_tree(array(run_node('shared_ref', array('sharedId' => 6, 'placement' => array('menu_name' => 'footer'))))))), 'components' => array($widget)),
	'popup' => array('pages' => array($page(1, $studio)), 'components' => array($header, $widget, $holder), 'popups' => array(7)),
	'region' => array('pages' => array($page(1, '<cregion>Top</cregion>')), 'regions' => array(array('cregion_id' => 3, 'cregion_name' => 'top', 'cregion_content' => '<menu_sequence>site-menu</menu_sequence>'))),
	'region_component' => array('pages' => array($page(1, '<cregion>Top</cregion>')), 'regions' => array(array('cregion_id' => 3, 'cregion_name' => 'top', 'cregion_content' => '<p>x</p>')),
		'components' => array(array('id' => 8, 'name' => 'Top', 'category' => 'common_region:3', 'tree_json' => run_tree(array(run_node('region', array('regionType' => 'menu', 'regionName' => 'site-menu')))), 'system_region_config' => null))),
);

$GLOBALS['world'] = $worlds[(string) ($argv[1] ?? 'studio')] + array('pages' => array(), 'styles' => array(), 'components' => array(), 'regions' => array(), 'popups' => array());
$GLOBALS['queries'] = 0;

function e($value) { return addslashes((string) $value); }
function escape_like($value) { return $value; }
function lang($text) { return (string) $text; }
function pg_multi_page_design_ready() { return true; }
function pg_designer_not_binned_sql($column) { return ' AND ' . $column . ' NOT IN (3)'; }
function _pg_tpl_pop_up_component_ids() { return $GLOBALS['world']['popups']; }

function db_items($sql)
{
	$GLOBALS['queries']++;
	$world = $GLOBALS['world'];

	if (strpos($sql, 'FROM cregion') !== false) return $world['regions'];
	if (strpos($sql, 'FROM folder') !== false) return array(array('folder_id' => 1, 'folder_parent' => 0, 'folder_style' => 7, 'mobile_style_id' => 0), array('folder_id' => 3, 'folder_parent' => 0, 'folder_style' => 0, 'mobile_style_id' => 0));
	if (strpos($sql, 'FROM shared_components') !== false) {
		return (strpos($sql, 'LIMIT 20') === false) ? $world['components'] : ((strpos($sql, "id > '0'") === false) ? array() : array_values(array_filter($world['components'], function ($row) { return !$row['system_region_config']; })));
	}
	if (strpos($sql, 'FROM style') !== false) {
		return array_map(function ($id) use ($world) { return array('style_id' => $id, 'style_code' => $world['styles'][$id]); }, array_keys($world['styles']));
	}
	// One group a page.
	if (strpos($sql, 'GROUP BY page.page_folder') !== false) {
		$rows = array();

		foreach ($world['pages'] as $page) {
			if ($page['page_folder'] !== 3) $rows[] = $page + array('bare' => ($page['page_tree_code'] === '')) + run_marks($sql, array($page));
		}

		return $rows;
	}

	fwrite(STDERR, 'Unexpected query: ' . $sql);
	exit(1);
}

function db_values($sql)
{
	$GLOBALS['queries']++;

	return (strpos($sql, 'page_tree_json') !== false) ? array_column($GLOBALS['world']['pages'], 'page_tree_json') : array();
}

function db_item($sql)
{
	$GLOBALS['queries']++;

	if (strpos($sql, 'FROM menu_items') !== false) {
		return (strpos($sql, "'90'") !== false) ? array('id' => 12, 'name' => 'site-menu', 'item' => 'Hakkımızda') : array('id' => 13, 'name' => 'footer', 'item' => 'Bize ulaşın');
	}

	if (strpos($sql, 'FROM menus') !== false) {
		return (strpos($sql, "'12'") !== false) ? array('id' => 12, 'name' => 'site-menu') : array('id' => 13, 'name' => 'footer');
	}

	if (strpos($sql, 'FROM ws_tasks') !== false) {
		return array('title' => 'Change the site-menu', 'description' => '');
	}

	return run_marks($sql, $GLOBALS['world']['pages']);
}

// The pages each condition holds for: its texts are looked for in them, the
// gates on the tag alone left out.
function run_marks($sql, $pages)
{
	preg_match_all('/(?:MAX|SUM)\((.*?)\) AS ([mc]\d+)/s', $sql, $marks, PREG_SET_ORDER);
	$row = array();

	foreach ($marks as $mark) {
		preg_match_all("/(?:LIKE|BINARY) '%?(.*?)%?'/", $mark[1], $texts);
		$row[$mark[2]] = 0;

		foreach ($pages as $page) {
			foreach (array_diff($texts[1], array('<menu', '<MENU', '<cregion>')) as $text) {
				if (($page['page_folder'] !== 3) && (stripos($page['page_tree_code'], $text) !== false)) {
					$row[$mark[2]]++;
					break;
				}
			}
		}
	}

	return $row;
}

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require PG_FUNCTIONS_DIR . '/includes/fn/menu_use.php';

if (($argv[2] ?? '') === 'assistant') {
	define('URL_SCHEME', 'https://');
	define('HOSTNAME_SETTING', 'site.test');
	define('PATH', '/');
	define('SOFTWARE_DIRECTORY', 'pinegrap');
	define('ROLE', (int) $argv[4]);

	function ws_ai_viewer($id) { return array('id' => $id, 'role' => ROLE); }
	function ws_talk_person_words($text) { return $text; }
	function ws_channel($id) { return null; }
	function pg_schema_has() { return false; }
	function ws_channel_is_assistant_talk($channel) { return false; }

	require PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php';
	require PG_FUNCTIONS_DIR . '/includes/workspace/ai_menu_use.php';

	$viewer = ws_ai_viewer(1);
	$row = array('requested_by' => 1);
	$state = array('request' => $argv[3]);
	$items = array(array('id' => 90, 'menu_id' => 12, 'menu' => 'site-menu', 'name' => 'Hakkımızda'), array('id' => 91, 'menu_id' => 13, 'menu' => 'footer', 'name' => 'Bize ulaşın'));
	$none = array();
	$menus = array('data' => array(array('id' => 12, 'name' => 'site-menu'), array('id' => 13, 'name' => 'footer')));
	$out = array('told' => ws_ai_menu_use_told($viewer, array(), $items, 'menu_id', 'menu', array('Hakkımızda')), 'rows' => $items);
	$out['empty'] = ws_ai_menu_use_told($viewer, array(), $none, 'menu_id', 'menu', array('Hizmetlerimiz'));
	$out['site'] = ws_ai_menu_use_site($viewer, $menus, '');
	$out['update'] = ws_ai_menu_use_refusal($row, $state, 'update', 90, 'name', 'Biz Kimiz');
	$out['footer'] = ws_ai_menu_use_refusal($row, $state, 'delete', 91, '', '');
	$out['create'] = ws_ai_menu_use_refusal($row, $state, 'create', 0, 'menu_id', 12);
	$out['create_name'] = ws_ai_menu_use_refusal($row, $state, 'create', 0, 'name', 'Kampanyalar');
	$out['task'] = ws_ai_menu_use_refusal($row + array('task_id' => 4), array('request' => ''), 'update', 90, 'name', 'Biz Kimiz');
	$out['card'] = array(ws_ai_menu_use_card_line('update', 90, array()), ws_ai_menu_use_card_line('create', 0, array('menu_id' => 13)));

	echo '@@RESULT@@' . json_encode($out);
	exit;
}

$drawn = pg_menu_use(array(12 => 'site-menu', 13 => 'footer'));
$queries = $GLOBALS['queries'];

echo '@@RESULT@@' . json_encode(array(
	'drawn' => $drawn,
	'queries' => $queries,
	'word' => pg_menu_use_link_components(array('hizmetlerimiz'), 3),
	'text' => pg_menu_use_link_components(array('Kampanyalar'), 3),
	'links' => pg_menu_use_link_components(array(), 3),
));
