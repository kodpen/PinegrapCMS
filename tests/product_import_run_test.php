<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Import Products cut off and going on
 * (includes/fn/product_import_run.php): a small file is cut at every
 * statement and every line of its log and continued, sold from, begun again
 * or given up; what is read of a file, and what a changed currency, location
 * or market does to the rest of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_import_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_erase.php');

// The history, the stock moves, the orders that waited, the queue and the
// result after a cut are those of an import that was not cut.
function test_product_import_run_cut_at_every_step()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_import_run.php')), true);
	pg_assert_true(is_array($out), 'the trial ran');
	pg_assert_true($out['calls'] > 50, 'it is cut at each of its steps');
	pg_assert_same(array(array('5 (BAD)'), array(3 => 2, 1 => 3, 4 => 6), array(1, 3), 2, 2, array()), $out['whole'][0], 'the result of the whole file');
	pg_assert_same(array(), $out['gone on'], 'continued');
	pg_assert_same(array(), $out['cut twice'], 'cut again as it goes on');
	pg_assert_same(array(), $out['sold meanwhile'], 'a piece sold while it stood still stays sold');
	pg_assert_same(array(), $out['given up'], 'given up: the bundles and the marketplaces follow, no mark stays');
	pg_assert_same(array(), $out['begun again'], 'begun again: no product twice');
}

// Every way through a row that writes begins and commits, and nothing leaves
// the row in between.
function test_product_import_run_rows_are_written_whole()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products.php');
	$parts = explode('pg_product_run_write($run', $source);
	pg_assert_same(3, count($parts), 'an updated and a new product');

	foreach (array_slice($parts, 1) as $part) {
		$end = strpos($part, 'pg_product_run_commit($run, $run_kept, $product_id');
		pg_assert_true($end !== false, 'and commits');
		pg_assert_same(0, preg_match('/^ {0,28}(continue|break);/m', substr($part, 0, (int) $end)), 'nothing leaves the row before its commit');
	}

	$before = substr($source, (int) strpos($source, 'while ($entry = pg_product_run_next('), (int) strpos($source, 'pg_product_run_write($run') - (int) strpos($source, 'while ($entry = pg_product_run_next('));
	pg_assert_same(0, preg_match('/\b(UPDATE|INSERT INTO|DELETE FROM) /', $before), 'nothing is written before the row begins');
	pg_assert_contains("preg_grep('/^rows_/'", $source, 'every list of the result is kept');
}

function test_product_import_run_rows_of_a_file()
{
	$handle = fopen('php://temp', 'w+b');
	fwrite($handle, "A,1,\n\n , \t,\xC2\xA0\n,,left\n'-5,2,\n");
	rewind($handle);
	pg_assert_same(array(2 => array('A', '1', ''), 5 => array('', '', 'left'), 6 => array("'-5", '2', '')), iterator_to_array(pg_product_run_rows($handle, ',')),
		'numbered as read, empty rows left out, cells as they stand');
}

function test_product_import_run_other_currency_refuses()
{
	$before = array('shop' => 'TRY', 'markets' => array('m1' => 'EUR', 'm2' => 'USD'));
	pg_assert_same('', pg_product_run_money_refusal($before, $before), 'as it was');
	pg_assert_same('', pg_product_run_money_refusal($before, array('shop' => 'TRY', 'markets' => array('m2' => 'USD'))), 'a deleted market');
	pg_assert_true(pg_product_run_money_refusal($before, array('shop' => 'EUR') + $before) !== '', 'the shop\'s currency');
	pg_assert_true(pg_product_run_money_refusal($before, array('shop' => 'TRY', 'markets' => array('m1' => 'GBP', 'm2' => 'USD'))) !== '', 'a market\'s');
}

function test_product_import_run_columns_deleted_since()
{
	$layout = array('stock_positions' => array(3 => 7, 4 => 8), 'bin_positions' => array(5 => 0, 6 => 8), 'market_price_positions' => array(1 => 2), 'unknown_headings' => array('colour'));
	$columns = array('name', 'price:Germany', 'colour', 'stock:Main', 'stock:Repairs', 'shelf', 'shelf:Repairs');
	pg_assert_same($layout, pg_product_run_columns($layout, $columns, array('7', '8'), array(2)), 'all there, whatever their names are now');

	$now = pg_product_run_columns($layout, $columns, array('7'), array());
	pg_assert_same(array(array(3 => 7), array(5 => 0), array()), array($now['stock_positions'], $now['bin_positions'], $now['market_price_positions']), 'the rest');
	pg_assert_same(array('colour', 'stock:Repairs', 'shelf:Repairs', 'price:Germany'), $now['unknown_headings'], 'named in the result');
}

// The kept rows hold costs and suppliers: no server hands the folder out.
function test_product_import_run_files_are_not_served()
{
	$root = dirname(PG_FUNCTIONS_DIR);
	pg_assert_same(1, preg_match('/rule name="Block direct access to data" stopProcessing="true">\s*<match url="([^"]+)"/', (string) file_get_contents($root . '/web.config'), $rule), 'IIS has the rule');
	pg_assert_same(1, preg_match('#' . $rule[1] . '#i', 'pinegrap/data/list_imports/' . str_repeat('a', 32) . '.rows'), 'and it takes the kept rows');
	pg_list_run_directory();

	foreach (array('/data/.htaccess', '/data/list_imports/.htaccess') as $file) {
		pg_assert_same(1, preg_match('/deny from all|all denied/i', (string) file_get_contents(PG_FUNCTIONS_DIR . $file)), 'Apache: ' . $file);
	}
}

// Only the person's own run of this screen is found; another one's address
// answers as one that is over.
function test_product_import_run_is_its_owners()
{
	pg_list_run_directory();
	$token = substr(hash('sha256', 'product_import_run_test ' . getmypid()), 0, 32);
	file_put_contents(pg_list_run_path($token, 'json'), json_encode(array('kind' => 'products', 'user_id' => 74, 'total' => 2, 'name' => 'p.csv', 'post' => array(), 'date_format' => DATE_FORMAT)));
	file_put_contents(pg_list_run_path($token, 'rows'), "[2,{\"0\":\"A\",\"1\":\"Ask ann@example.com\"}]\n[3,{\"0\":\"B\",\"1\":\"\"}]\n");
	file_put_contents(pg_list_run_path($token, 'log'), "[\"b\",2]\n[\"d\",[[\"=\",\"rows_cut\",0,\"2 (ann@example.com)\"],[\"=\",\"counts\",\"added\",1]]]\n");

	pg_assert_true(in_array($token, array_column(pg_list_run_own('products', 74), 'token'), true), 'the owner\'s');
	pg_assert_true(!in_array($token, array_column(pg_list_run_own('products', 75), 'token'), true), 'nobody else is offered it');

	$post = $_POST;

	foreach (array(array('products', 75), array('users', 74)) as $asked) {
		foreach (array('go', 'again', 'drop') as $answer) {
			$_POST = array('list_run' => $token, 'list_run_answer' => $answer);
			$run = pg_list_run_answer($asked[0], array('id' => $asked[1]));
			pg_assert_true(($run['refusal'] !== '') && !isset($run['head']), $answer . ' refused');
		}
	}

	$_POST = $post;
	pg_assert_true(is_file(pg_list_run_path($token, 'rows')), 'and nothing is removed');

	// Products are about nobody: only what names the person goes.
	pg_assert_true(pg_list_run_erase_files($token, array('ann@example.com')), 'erased');
	pg_assert_same(array(2 => null, 3 => array('B', '')), iterator_to_array(pg_list_run_kept_rows($token)), 'the row that names the address');
	pg_assert_same(array('counts' => array('added' => 1)), pg_list_run_read(pg_list_run_path($token, 'log'))['totals'], 'and the text about it, not the count');

	foreach (array('json', 'rows', 'log') as $part) {
		unlink(pg_list_run_path($token, $part));
	}

	// The right to the shop is asked before anything is answered.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products.php');
	$right = strpos($source, 'validate_ecommerce_access($user);');
	pg_assert_true(($right !== false) && ($right < strpos($source, "pg_list_run_notes('products'")) && ($right < strpos($source, "pg_list_run_answer('products'")), 'by whoever opens the address');
	pg_assert_true(strpos($source, 'validate_token_field();') < strpos($source, "pg_list_run_answer('products'"), 'and the form\'s token');
}

function test_product_run_long_cells()
{
	$names = array(0 => 'name', 1 => 'title', 2 => 'gtin', 3 => 'image_name', 5 => 'weight');
	$heads = array('Product ID', 'Web Browser Title', 'gtin', 'image_name', 'Unread', 'weight');
	$lengths = array('name' => 100, 'title' => 255, 'gtin' => 50, 'image_name' => 100);

	pg_assert_same(array(), pg_product_run_long_cells(array('A', str_repeat('ş', 255), str_repeat('1', 50)), $names, $heads, $lengths), 'characters, not bytes, and a missing cell');
	pg_assert_same(array('Web Browser Title (255)', 'gtin (50)'),
		pg_product_run_long_cells(array('A', str_repeat('a', 256), str_repeat('1', 51)), $names, $heads, $lengths));
	pg_assert_same(array(), pg_product_run_long_cells(array(str_repeat('a', 101), '', '', 'https://example.com/' . str_repeat('a', 100), str_repeat('a', 999), str_repeat('1', 300)), $names, $heads, $lengths),
		'the name and a picture address have readers of their own');
}
