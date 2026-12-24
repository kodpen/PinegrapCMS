<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the explorer's "Where used" sub-action for pages
 * (includes/explorer/handle_page_usage.php): which links count as links to
 * the page's address, which columns choose a page, the site settings that
 * hold the page's id and the cap on what is listed. The whole handler is run
 * on the install schema with a stand-in for the database.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// The handler is loaded with the explorer and called by its case, behind
// the folder check.
function test_explorer_page_usage_handler_wired()
{
	$explorer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php');
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/explorer.php');

	pg_assert_true(function_exists('pg_explorer_handle_page_usage'), 'handler loaded');
	pg_assert_contains("case 'explorer_page_usage':\n            pg_explorer_handle_page_usage(\$type, \$request, \$user, \$folders_that_user_has_access_to);\n            break;", $explorer, 'called by its case');
	pg_assert_contains("case 'explorer_page_usage':", $panel, 'routed by the panel action');
	pg_assert_contains("if (!defined('PG_FUNCTIONS_DIR')) {", $handler, 'gate');
	pg_assert_contains("pg_explorer_folder_visible(\$usage_page['page_folder'], \$folders_that_user_has_access_to) == false", $handler, 'the folder check');
	pg_assert_true(in_array('explorer_page_usage', pg_page_cache_panel_sub_actions()['file_explorer']['clean'], true), 'reads only: the page cache stays');
}

// A link is "/<name>" ending where an address ends; a longer name or a
// deeper path is another address.
function test_explorer_page_link_found()
{
	pg_assert_true(pg_explorer_page_link_found('<a href="/about">About</a>', 'about'), 'site path');
	pg_assert_true(pg_explorer_page_link_found("<a href='https://example.com/about?x=1'>", 'about'), 'full address with a query');
	pg_assert_true(pg_explorer_page_link_found('{"href":"\\/about#team"}', 'about'), 'JSON-escaped path with a fragment');
	pg_assert_true(pg_explorer_page_link_found('/About', 'about'), 'case does not count');
	pg_assert_true(pg_explorer_page_link_found('/shop/about', 'about'), 'a site under a path');
	pg_assert_true(pg_explorer_page_link_found('/about', 'about'), 'the whole text');
	pg_assert_false(pg_explorer_page_link_found('<a href="/about-us">', 'about'), 'a longer name');
	pg_assert_false(pg_explorer_page_link_found('<a href="/about/team">', 'about'), 'a deeper path');
	pg_assert_false(pg_explorer_page_link_found('all about us', 'about'), 'a word, no address');
	pg_assert_false(pg_explorer_page_link_found('<a href="/a.b">', 'a-b'), 'the name is matched literally');
	pg_assert_true(pg_explorer_page_link_found('<a href="/a.b">', 'a.b'), 'a dot in the name');
	pg_assert_false(pg_explorer_page_link_found('/about', ''), 'no name');
	pg_assert_false(pg_explorer_page_link_found(null, 'about'), 'no text');
}

// A menu item's address stored without its start leads to the page as well.
function test_explorer_page_usage_old_menu_address()
{
	foreach (array('about', 'about#team', 'about?x=1', '/about') as $url) {
		pg_assert_true(pg_explorer_page_link_found(pg_menu_item_url_whole($url, '/'), 'about'), $url);
	}

	pg_assert_false(pg_explorer_page_link_found(pg_menu_item_url_whole('about-us', '/'), 'about'), 'a longer name');

	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php');
	pg_assert_contains("OR menu_items.link_url LIKE '" . '" . e(escape_like($usage_name)) . "' . "%'", $handler, 'such rows are read');
	pg_assert_contains("pg_explorer_page_link_found(pg_menu_item_url_whole(\$row['link_url'], PATH), \$usage_name)", $handler, 'and compared whole');
}

// "<something>_page_id" and the products' two older columns choose a page;
// the owner's page_id and look-alikes do not.
function test_explorer_page_usage_pointer_columns()
{
	pg_assert_same(
		array('next_page_id', 'confirmation_page_id', 'send_to_page', 'email_page'),
		pg_explorer_page_usage_pointer_columns(array('page_id', 'next_page_id', 'confirmation_alternative_page', 'confirmation_page_id', 'maximum_number_of_results_per_page', 'send_to_page', 'email_page', 'name')),
		'pointer columns');
	pg_assert_same(
		array('next_page_id_with_shipping', 'next_page_id_without_shipping'),
		pg_explorer_page_usage_pointer_columns(array('page_id', 'next_page_id_with_shipping', 'next_page_id_without_shipping', 'page_identity')),
		'the cart page\'s two next pages');
	pg_assert_same(array(), pg_explorer_page_usage_pointer_columns(array()), 'none');
}

// A setting counts when it holds the page's id; a page id of 0 matches
// nothing (every unset setting holds 0).
function test_explorer_page_usage_setting_hits()
{
	$labels = array('a_page_id' => 'A', 'b_page_id' => 'B', 'c_page_id' => 'C');
	$config = array('a_page_id' => '7', 'b_page_id' => '0', 'c_page_id' => 7);

	pg_assert_same(
		array(array('name' => 'A', 'note' => '', 'url' => ''), array('name' => 'C', 'note' => '', 'url' => '')),
		pg_explorer_page_usage_setting_hits($config, $labels, 7),
		'matches by id');
	pg_assert_same(array(), pg_explorer_page_usage_setting_hits($config, $labels, 0), 'no page');
	pg_assert_same(array(), pg_explorer_page_usage_setting_hits(array(), $labels, 7), 'a column the database lacks');
}

// Rows the filter drops do not count; past the cap the answer says more.
function test_explorer_page_usage_take()
{
	$rows = array(array('n' => 1), array('n' => 2), array('n' => 3), array('n' => 4));
	$odd = function ($row) { return ($row['n'] % 2) === 1; };
	$item = function ($row) { return $row['n']; };

	pg_assert_same(array('items' => array(1, 3), 'truncated' => false), pg_explorer_page_usage_take($rows, $odd, $item, 40), 'filtered');
	pg_assert_same(array('items' => array(1), 'truncated' => true), pg_explorer_page_usage_take($rows, $odd, $item, 1), 'capped');
	pg_assert_same(array('items' => array(), 'truncated' => false), pg_explorer_page_usage_take(false, $odd, $item, 40), 'a failed query');
}

// An ad links to pages as page regions do: renaming the page breaks the
// ad's link, so the ads that name its address are listed, content and
// caption both, and linked only for a role that may open the ad.
function test_explorer_page_usage_reads_ads()
{
	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php');

	pg_assert_contains("defined('ADS') && ADS === true", $handler, 'only while ads are on');
	pg_assert_contains("\$usage_texts('ads')", $handler, 'content and caption');
	pg_assert_contains("in_array((int) \$row['ad_region_id'], \$usage_ad_regions, true)) ? ('edit_ad.php?id='", $handler, 'the link follows the ad screen\'s rule');
}

// Rows are read window by window: a link past the first window is found,
// the cap still holds, and rows left unread mark the answer as partial.
function test_explorer_page_usage_take_paged()
{
	$rows = array();

	for ($n = 1; $n <= 25; $n++) {
		$rows[] = array('n' => $n);
	}

	$fetch = function ($offset, $limit) use ($rows) {
		return array_slice($rows, $offset, $limit);
	};
	$keep = function ($row) { return in_array($row['n'], array(3, 12, 24), true); };
	$item = function ($row) { return $row['n']; };

	pg_assert_same(array('items' => array(3, 12, 24), 'truncated' => false), pg_explorer_page_usage_take_paged($fetch, $keep, $item, 40, 10, 100), 'hits past the first window');
	pg_assert_same(array('items' => array(3, 12), 'truncated' => true), pg_explorer_page_usage_take_paged($fetch, $keep, $item, 2, 10, 100), 'capped');
	pg_assert_same(array('items' => array(3, 12), 'truncated' => true), pg_explorer_page_usage_take_paged($fetch, $keep, $item, 40, 10, 20), 'rows left unread');
	pg_assert_same(array('items' => array(3, 12), 'truncated' => false), pg_explorer_page_usage_take_paged(function ($offset, $limit) use ($rows) {
		return array_slice(array_slice($rows, 0, 20), $offset, $limit);
	}, $keep, $item, 40, 10, 20), 'every row read at the limit');
	pg_assert_same(array('items' => array(), 'truncated' => false), pg_explorer_page_usage_take_paged(function () { return false; }, $keep, $item, 40, 10, 100), 'a failed query');
}

// A binned page is searched by its own name; descriptions, campaign bodies
// and events are read by address, and every scan is ordered so its windows
// do not overlap.
function test_explorer_page_usage_reads_its_sources()
{
	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php');

	pg_assert_contains("\$usage_name = pg_explorer_usage_search_name(\$usage_page['page_name'], \$usage_page_id);", $handler, 'the binned page\'s own name');
	pg_assert_contains('ORDER BY " . $order . " LIMIT " . (int) $offset', $handler, 'ordered windows');
	pg_assert_contains("ORDER BY menus.name, menu_items.sort_order, menu_items.id", $handler, 'menu items in a fixed order');
	pg_assert_contains("array('calendar_events', 'name', lang('Calendar Events'), \$usage_event_item, ', published')", $handler, 'events chosen by id follow their screen\'s rule');
}

// The editor stores a site link as "{path}<name>", and a typed one may be
// the bare name; an address that ends a sentence of a plain text counts.
function test_explorer_page_link_found_as_the_editor_stores_it()
{
	foreach (array(
		'<a href="{path}about">About</a>',
		'<a href="{path}about?x=1">',
		'<a href="{path}about#team">',
		'<a href=\"{path}about\">',
		'<a href="about">',
		"<a href='about#team'>",
		'{"html":"<a href=\"about\">"}',
		'Read https://example.com/about. Then write to us.',
		'Read https://example.com/about.') as $text) {
		pg_assert_true(pg_explorer_page_link_found($text, 'about'), $text);
	}

	foreach (array(
		'<a href="{path}about-us">',
		'<a href="{path}about/team">',
		'<a href="{path}about.html">',
		'<a href="about-us">',
		'<a title="about" href="/x">',
		'{path}x about') as $text) {
		pg_assert_false(pg_explorer_page_link_found($text, 'about'), $text);
	}

	pg_assert_true(pg_explorer_page_link_found('<a href="{path}my%20page">', 'my page'), 'a name written encoded');
}

// The columns of each table of the install schema.
function explorer_page_usage_test_schema()
{
	static $schema = null;

	if ($schema !== null) {
		return $schema;
	}

	$schema = array();
	$table = '';

	foreach (file(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql') as $line) {
		if (preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`(\w+)`/', $line, $match)) {
			$table = $match[1];
		} elseif (($table !== '') && preg_match('/^\s+`(\w+)` /', $line, $match)) {
			$schema[$table][] = $match[1];
		}
	}

	return $schema;
}

// A column the schema does not have is skipped without a word, so a wrong
// name would leave its text or its setting unread.
function test_explorer_page_usage_asks_for_columns_that_exist()
{
	$schema = explorer_page_usage_test_schema();
	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php');

	pg_assert_true(preg_match_all("/\\\$usage_columns\('(\w+)', array\(([^)]*)\)/", $handler, $asked, PREG_SET_ORDER) > 0, 'columns are asked for');

	foreach ($asked as $ask) {
		preg_match_all("/'(\w+)'/", $ask[2], $columns);
		pg_assert_same(array(), array_values(array_diff($columns[1], $schema[$ask[1]] ?? array())), $ask[1]);
	}

	$texts = pg_explorer_file_usage_text_columns();

	pg_assert_true(preg_match_all("/\\\$usage_texts\('(\w+)'\)/", $handler, $shared) > 0, 'the shared list is read');

	foreach ($shared[1] as $table) {
		pg_assert_true(isset($texts[$table]), $table . ' is in the shared list');
	}

	preg_match('/\$usage_setting_labels = array\((.*?)\);\n/s', $handler, $labels);
	preg_match_all("/'(\w+_page_id)' =>/", $labels[1] ?? '', $settings);

	pg_assert_same(4, count($settings[1]), 'the settings');
	pg_assert_same(array(), array_values(array_diff($settings[1], $schema['config'])), 'config');
}

// Runs the handler for the page "about" (page 9) as a viewer of the role.
// The stand-in database answers the rows ($rows: table => rows) whose
// columns match the LIKEs and the ids a query asks for.
function explorer_page_usage_test_answer($role, $commerce, $rows)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
$schema = ' . var_export(explorer_page_usage_test_schema(), true) . ';
$rows = ' . var_export($rows, true) . ';
$user = array("id" => 5, "role" => ' . (int) $role . ');
define("USER_MANAGE_ECOMMERCE", ' . var_export((bool) $commerce, true) . ');
' . <<<'PHP'
define('ECOMMERCE', true);
define('PATH', '/');

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes($text); }
function escape_like($text) { return addcslashes($text, '\\%_'); }
function respond($answer) { echo json_encode($answer); exit; }
function log_activity($text, $name) {}
function pg_explorer_folder_visible($folder, $folders) { return true; }
function pg_explorer_page_type_name($type) { return $type; }
function check_edit_access($folder) { return true; }
function validate_calendars_access($user, $quiet) { return false; }
function validate_calendar_event_access($id) { return false; }
function get_items_user_can_edit($kind, $id) { return array(); }
function pg_menu_item_url_whole($url, $path) { return $url; }
function pg_geo_sort_by_label($rows, $key) { return array_values($rows); }

function db_item($sql) {
	if (strpos($sql, 'FROM page') !== false) {
		return array('page_id' => 9, 'page_name' => 'about', 'page_folder' => 1);
	}

	return null;
}

function like_matches($pattern, $text) {
	$pattern = stripslashes($pattern);
	$regex = '';

	for ($at = 0; $at < strlen($pattern); $at++) {
		if ($pattern[$at] === '\\') {
			$regex .= preg_quote($pattern[++$at], '~');
		} else {
			$regex .= ($pattern[$at] === '%') ? '.*' : (($pattern[$at] === '_') ? '.' : preg_quote($pattern[$at], '~'));
		}
	}

	return (bool) preg_match('~^' . $regex . '$~is', $text);
}

function db_items($sql) {
	if (preg_match('/^SHOW COLUMNS FROM (\w+)/', $sql, $match)) {
		return array_map(function ($column) { return array('Field' => $column); }, $GLOBALS['schema'][$match[1]] ?? array());
	}

	if ($sql === 'SHOW TABLES') {
		return array_map(function ($table) { return array($table); }, array_keys($GLOBALS['schema']));
	}

	if (!preg_match('/\sFROM\s+(\w+)/', $sql, $match) || preg_match('/LIMIT [1-9]\d*, /', $sql)) {
		return array();
	}

	$out = array();

	preg_match_all("/(\\w+) LIKE '((?:[^'\\\\]|\\\\.)*)'/", $sql, $likes, PREG_SET_ORDER);
	preg_match_all("/(\\w+) = '9'/", $sql, $ids);

	foreach ($GLOBALS['rows'][$match[1]] ?? array() as $row) {
		foreach ($likes as $like) {
			if (isset($row[$like[1]]) && like_matches($like[2], $row[$like[1]])) {
				$out[] = $row;
				continue 2;
			}
		}

		foreach ($ids[1] as $column) {
			if ((int) ($row[$column] ?? 0) === 9) {
				$out[] = $row;
				continue 2;
			}
		}
	}

	return $out;
}

require PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php';
require PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php';

pg_explorer_handle_page_usage('explorer_page_usage', array('page_id' => 9), $user, array());
PHP
	);
}

// Each text of a product and of a product group that can link to the page,
// in each way a link is written; a look-alike name is not listed.
function test_explorer_page_usage_lists_every_product_text()
{
	$texts = pg_explorer_file_usage_text_columns();
	$ways = array('<a href="{path}about">', '<a href="/about?x=1">', '<a href="https://shop.example/about#team">', '<a href="about">', 'See https://shop.example/about.');
	$rows = array();
	$expected = array();
	$id = 100;

	foreach (array('products' => array('Products', 'edit_product.php?id='), 'product_groups' => array('Product Groups', 'edit_product_group.php?id=')) as $table => $kind) {
		foreach (array_diff($texts[$table], array('image_name')) as $column) {
			$id++;
			$rows[$table][] = array('id' => $id, 'name' => $column, $column => $ways[$id % count($ways)]);
			$expected[$kind[0]][] = array('name' => $column, 'note' => '', 'url' => $kind[1] . $id);
		}

		$rows[$table][] = array('id' => 90, 'name' => 'look-alike', 'full_description' => '<a href="{path}about-us"> <a href="/about/team">');
	}

	pg_assert_true(in_array('order_receipt_message', array_column($expected['Products'], 'name'), true), 'the receipt message is one of them');

	$answer = explorer_page_usage_test_answer(1, true, $rows);

	if ($answer === null) {
		return;
	}

	pg_assert_same('success', $answer['status'] ?? '', (string) ($answer['error'] ?? ''));
	pg_assert_same($expected, array_column($answer['groups'], 'items', 'label'));

	// Without the commerce right the names stand without a link, as before.
	$answer = explorer_page_usage_test_answer(3, false, array('products' => array($rows['products'][0])));
	pg_assert_same(array(array('name' => 'full_description', 'note' => '', 'url' => '')), $answer['groups'][0]['items'] ?? null);
}

// A cart page that sends its visitors on to the page is one of its page
// settings, with shipping or without.
function test_explorer_page_usage_lists_the_cart_page()
{
	$answer = explorer_page_usage_test_answer(1, true, array(
		'shopping_cart_pages' => array(array('page_id' => 4, 'page_name' => 'cart', 'page_folder' => 1, 'page_type' => 'shopping cart', 'next_page_id_without_shipping' => 9))));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('Page Settings' => array(array('name' => 'cart', 'note' => 'shopping cart', 'url' => 'edit_page.php?id=4'))), array_column($answer['groups'] ?? array(), 'items', 'label'), (string) ($answer['error'] ?? ''));
}
