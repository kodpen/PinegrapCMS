<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product choice of the short link screens
 * (includes/fn/product_choice_search.php): a short catalogue is printed
 * whole, a longer one is searched on the server, the product a link has is
 * named without a search, and only who may open the screen is answered.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_list_edit.php');

// Runs $body against five products and $more live ones; the shared search is
// stood in for by a match on the name, the code DISK ranked first. "read"
// counts the rows read.
function product_choice_search_run($body, $more = 0)
{
	return pg_test_php_run('$more = ' . (int) $more . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/sqlite.php';
$GLOBALS['pdo'] = pg_test_sqlite();
$GLOBALS['pdo']->exec("CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT, enabled INTEGER, recycled INTEGER, price INTEGER)");
foreach (array("1,'DISK','Zebra lamp',1,0,100", "2,'LMP-2','Amber & lamp',1,0,200", "3,'LMP-3','',0,0,300", "4,'LMP-4','Lamp in the bin',1,1,400", "5,'CHR','Chair',1,0,500") as $row) {
	$GLOBALS['pdo']->exec("INSERT INTO products VALUES ($row)");
}
for ($i = 0; $i < $more; $i++) {
	$GLOBALS['pdo']->exec("INSERT INTO products VALUES (" . (100 + $i) . ",'MANY-" . $i . "','',1,0,100)");
}
$GLOBALS['read'] = 0;
function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { $rows = $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); $GLOBALS['read'] += count($rows); return $rows; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function prepare_amount($amount) { return '&euro;' . number_format($amount, 2); }
function pg_product_pair_name($name, $text) { return implode(' - ', array_filter(array($name, $text), 'strlen')); }
function pg_catalog_bin_ready() { return true; }
function pg_catalog_bin_live_sql($table) { return " AND ($table.recycled = '0')"; }
function pg_product_search_sql($q) { return "(name LIKE '%" . e($q) . "%' OR short_description LIKE '%" . e($q) . "%')"; }
function pg_product_search_order_sql($q) { return "CASE WHEN name = 'DISK' THEN 0 ELSE 1 END, "; }
require $pg_dir . '/includes/fn/product_choice_search.php';
PHP
	. "\n" . $body);
}

function test_product_choice_search_finds_live_products_best_first()
{
	$r = product_choice_search_run('echo json_encode(array(
		"found" => pg_product_choice_results(" lamp "),
		"none" => array(pg_product_choice_results(""), pg_product_choice_results(null), pg_product_choice_results(array("a")), pg_product_choice_results("nothing")),
		"many" => count(pg_product_choice_results("MANY"))));', 60);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(
		array('id' => 1, 'text' => 'DISK - Zebra lamp (€1.00)'),
		array('id' => 2, 'text' => 'LMP-2 - Amber & lamp (€2.00)'),
	), $r['found'], 'the best match first, the bin left out, the name as text');
	pg_assert_same(array(array(), array(), array(), array()), $r['none'], 'nothing typed, nothing found');
	pg_assert_same(50, $r['many'], 'no more than the limit');
}

function test_product_choice_names_the_stored_product_without_a_search()
{
	$r = product_choice_search_run('$texts = pg_product_choice_texts(array(4, 3, 99, 0));
		$read = $GLOBALS["read"];
		echo json_encode(array("ids" => array_keys($texts), "texts" => array_values($texts), "read" => $read, "none" => pg_product_choice_texts(array(0)), "after" => $GLOBALS["read"]));', 60);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(4, 3), $r['ids'], 'one that no longer exists has no name');
	pg_assert_same(array('LMP-4 - Lamp in the bin (€4.00) [IN RECYCLE BIN]', 'LMP-3 (€3.00) [DISABLED]'), $r['texts'], 'binned and disabled ones say so');
	pg_assert_same(array(2, array(), 2), array($r['read'], $r['none'], $r['after']), 'no other product is read');
}

function test_product_choice_a_short_catalogue_is_not_searched()
{
	// Four of the five are live.
	$few = product_choice_search_run('echo json_encode(array("long" => pg_product_choice_is_long()));', 46);
	$many = product_choice_search_run('echo json_encode(array("long" => pg_product_choice_is_long()));', 47);

	if (($few === null) || ($many === null)) {
		return;
	}

	pg_assert_same(array('long' => false), $few, 'fifty live products');
	pg_assert_same(array('long' => true), $many, 'one more');
}

function test_product_choice_search_answers_only_who_may_open_the_screen()
{
	$ask = '$_GET["q"] = "DISK"; pg_product_choice_answer(%s, function ($q) { return array($q); });';
	$denied = product_choice_search_run('define("USER_LOGGED_IN", true); ' . sprintf($ask, 'false'));
	$signed_out = product_choice_search_run('define("USER_LOGGED_IN", false); ' . sprintf($ask, 'true'));
	$allowed = product_choice_search_run('define("USER_LOGGED_IN", true); ' . sprintf($ask, 'true'));

	if (($denied === null) || ($signed_out === null) || ($allowed === null)) {
		return;
	}

	pg_assert_same(array('error' => 'Access denied', 'results' => array()), $denied);
	pg_assert_same(array(), $signed_out['results'] ?? null, 'signed out, whatever the right says');
	pg_assert_same('Your session has expired. Reload the page and sign in again.', $signed_out['error'] ?? '');
	pg_assert_same(array('results' => array('DISK')), $allowed);

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_short_links.php');
	$at = strpos($screen, "pg_product_choice_answer(defined('USER_ROLE') && pg_short_link_visible(array('role' => USER_ROLE)), 'pg_product_choice_results');");
	pg_assert_true(($at !== false) && ($at < strpos($screen, 'pg_short_link_quick_choices()')), 'the right of the short links, before the lists are read');
	pg_assert_true(pg_short_link_visible(array('role' => 2)), 'a manager');
	pg_assert_false(pg_short_link_visible(array('role' => 3)), 'a user');
}

function test_product_choice_quick_edit_cell_searches_a_long_catalogue()
{
	$long = pg_short_link_quick_edit_columns(array('product_source' => 'view_short_links.php?request=products'), true, 191, 2048);
	$short = pg_short_link_quick_edit_columns(array('products' => array('30' => 'Boot'), 'product_source' => ''), true, 191, 2048);

	pg_assert_same('search', $long['product_id']['type']);
	pg_assert_same('view_short_links.php?request=products', $long['product_id']['source']);
	pg_assert_true($long['product_id']['required'], 'a product link keeps a product');
	pg_assert_false(isset($long['product_id']['options']), 'no list of every product');
	pg_assert_same(array('type' => 'select', 'options' => array('30' => 'Boot')), array_intersect_key($short['product_id'], array('type' => 1, 'options' => 1)), 'a short catalogue as before');

	$link = array(
		'id' => '7', 'name' => '', 'token_hint' => 'abc', 'destination_type' => 'product', 'page_id' => '12', 'page_type' => 'catalog detail',
		'product_group_id' => '0', 'product_id' => '30', 'url' => '', 'file_id' => '0', 'tracking_code' => '',
		'page_name' => 'detail', 'product_address_name' => 'boot', 'product_name' => 'BT-1', 'product_short_description' => 'Boot & lace',
		'product_enabled' => '0', 'product_price' => '100', 'product_recycled' => '1',
		'created_timestamp' => 0, 'created_username' => '', 'last_modified_timestamp' => 0, 'last_modified_username' => '',
	);

	$body = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/short_link_list_edit.php');
	pg_assert_contains("(\$column === 'destination') ? \$target_text : ''", $body, 'the cell carries the name');
	pg_assert_contains("isset(\$short_link['product_name'])", $body, 'a deleted product has none');
	pg_assert_same('boot', pg_short_link_list_cells($link, $long)['destination']['html'], 'the cell reads as before');

	$link['name'] = 'promo';
	pg_assert_same('BT-1', pg_short_link_quick_attributes('destination', $link, $long, 'BT-1')['data-pg-edit-text'] ?? '');
	pg_assert_same(array(), pg_short_link_quick_attributes('destination', $link, $long, ''), 'a product that no longer exists stays text');
}

function test_product_choice_file_manager_window_searches_a_long_catalogue()
{
	$options = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_short_links.php');
	pg_assert_contains("(\$short_link_product_source === '')\n        ? get_product_options(true, \$short_link_keep_product)\n        : array_flip(array_map('h', pg_product_choice_texts(array(\$short_link_keep_product))));", $options, 'only the link\'s own product');
	pg_assert_contains("(\$short_link_product_source !== '') || pg_catalog_product_binned(\$short_link_keep_product)", $options, 'that list is not kept for the next window');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains("shortLinkSelectHtml('sl_product', L.product, options.product, '', options.product_source)", $screen);
	pg_assert_contains('data-pg-combobox data-pg-min-length="1" data-pg-source="\' + esc(source)', $screen);
	pg_assert_contains('(focus.pgComboboxToggle || focus).focus();', $screen, 'a refusal brings the eye to the drawn list');
}
