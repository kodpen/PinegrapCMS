<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a make in the stock ledger: goods go in at their average cost and
 * other goods come out with it (the kinds make_out, make_in and make_undo of
 * includes/erp/stock.php). The moves are written by
 * tests/helpers/erp_purchase_undone_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/erp_purchase_undone_test.php';

// The steps on a shop whose documents change the count; 'whole' gives the rows as stored.
function erp_make_ledger_steps(array $steps, array $shop = array())
{
	return erp_purchase_undone_steps($steps, $shop + array('documents_on' => 1, 'products' => array(1 => array('stock' => 0), 2 => array('stock' => 0))));
}

// The average of a product after each step, in hundredths; null without a cost row.
function erp_make_ledger_averages(array $steps, array $shop = array(), $product_id = 1)
{
	return array_map(function ($step) use ($product_id) {
		return $step[$product_id][0];
	}, erp_make_ledger_steps($steps, $shop));
}

function test_erp_make_moves_the_cost_of_what_went_in_to_what_came_out()
{
	$out = erp_make_ledger_steps(array(
		array('buy', 1, array(10 => array(1, 10, 4000))),
		array('make', 1, array(1 => array(1, 6)), array(2 => array(2, 12, null))),
		array('undo make', 1),
	), array('whole' => 1));

	$made = $out[1];
	pg_assert_same(array(400, 200), array((int) $made['costs'][1]['avg_cost'], (int) $made['costs'][2]['avg_cost']), 'what went in keeps its average, what came out has its share');
	pg_assert_same(array(4, 12), array_map('intval', array_column($made['stock'], 'inventory_quantity')));
	pg_assert_same(array(0, '0000-00-00', 0), array((int) $made['costs'][2]['last_cost'], $made['costs'][2]['last_cost_date'], (int) $made['costs'][2]['last_move_id']), 'a make is no purchase price');
	pg_assert_same(400, (int) $made['costs'][1]['last_cost']);

	$undone = $out[2];
	pg_assert_same(array(10, 0), array_map('intval', array_column($undone['stock'], 'inventory_quantity')));
	pg_assert_same(400, (int) $undone['costs'][1]['avg_cost']);
	pg_assert_true(!isset($undone['costs'][2]), 'made goods taken back leave no cost');
	pg_assert_same(array('purchase', 'make_out', 'make_in', 'make_undo', 'make_undo'), array_column($undone['moves'], 'kind'));
	pg_assert_same(array(2400, 2400), array_map('intval', array(end($undone['moves'])['cost_total'], $undone['moves'][3]['cost_total'])));
}

function test_erp_make_undone_after_a_sale_gives_the_average_back()
{
	$steps = array(
		array('buy', 1, array(10 => array(1, 10, 4000))),
		array('make', 1, array(), array(1 => array(1, 10, 6000))),
		array('sell', 2, array(20 => array(1, 5))),
		array('undo make', 1),
	);
	pg_assert_same(array(400, 500, 500, 400), erp_make_ledger_averages($steps));
	pg_assert_same(array(400, 600, 600, 400), erp_make_ledger_averages($steps, array('documents_on' => 0)), 'a purchase the count never held');
	pg_assert_same(array(400, 500, 500, 400), erp_make_ledger_averages($steps, array('products' => array(1 => array('tracked' => 0)))), 'a product that tracks no stock');
}

function test_erp_make_undone_alone_leaves_no_cost()
{
	$make = array('make', 1, array(), array(1 => array(1, 10, 6000)));
	pg_assert_same(array(600, null), erp_make_ledger_averages(array($make, array('undo make', 1))));
	pg_assert_same(array(600, 600, null), erp_make_ledger_averages(array($make, array('sell', 2, array(20 => array(1, 10))), array('undo make', 1))), 'all of it sold since');
	pg_assert_same(array(600, null), erp_make_ledger_averages(array($make, array('undo make', 1)), array('products' => array(1 => array('stock' => 7)))), 'beside goods without a cost');
	pg_assert_same(array(600, 400, 400), erp_make_ledger_averages(array($make, array('make', 2, array(), array(2 => array(1, 10, 2000))), array('undo make', 9))), 'two makes are averaged');
	pg_assert_same(array(600, 400, 200, null), erp_make_ledger_averages(array($make, array('make', 2, array(), array(2 => array(1, 10, 2000))), array('undo make', 1), array('undo make', 2))));
}

function test_erp_make_undone_gives_a_typed_cost_back()
{
	pg_assert_same(array(400, 500, 400), erp_make_ledger_averages(array(
		erp_purchase_undone_opening(400),
		array('make', 1, array(), array(1 => array(1, 10, 6000))),
		array('undo make', 1),
	), array('products' => array(1 => array('stock' => 10)))));
}

function test_erp_purchase_undone_beside_a_make_keeps_the_cost()
{
	$make = array('make', 1, array(), array(1 => array(1, 10, 5000)));
	$buy = array('buy', 1, array(10 => array(1, 10, 5000)));
	pg_assert_same(array(500, 500, 500), erp_make_ledger_averages(array($buy, $make, array('cancel', 1))), 'the same price');
	pg_assert_same(array(500, 500, 500), erp_make_ledger_averages(array($make, $buy, array('cancel', 1))));
	pg_assert_same(array(500, 500, 500, null), erp_make_ledger_averages(array($buy, $make, array('give back', 2, array(10 => 10)), array('undo make', 1))));

	$dearer = array('buy', 1, array(10 => array(1, 10, 9000)));
	pg_assert_same(array(900, 700, 500), erp_make_ledger_averages(array($dearer, $make, array('cancel', 1))), 'another price');
	pg_assert_same(array(900, 700, 500, 700), erp_make_ledger_averages(array($dearer, $make, array('give back', 2, array(10 => 10)), array('cancel', 2))));
	pg_assert_same(array(900, null, 500, 700), erp_make_ledger_averages(array($dearer, array('give back', 2, array(10 => 10)), $make, array('cancel', 2))), 'a return cancelled after a make');
	pg_assert_same(array(900, 900, 740, 786), erp_make_ledger_averages(array($dearer, array('give back', 2, array(10 => 4)), array('make', 1, array(), array(1 => array(1, 4, 2000))), array('cancel', 2))), 'a part of it');
}

// The rows of a make and the lines of invoices are numbered apart: the same
// number says nothing about the two.
function test_erp_make_item_with_the_number_of_an_invoice_line()
{
	// The helper numbers the lines of returns from 1001.
	pg_assert_same(array(400, 400, 650), array_slice(erp_make_ledger_averages(array(
		array('buy', 1, array(10 => array(1, 20, 8000))),
		array('give back', 2, array(10 => 10)),
		array('make', 1, array(), array(1001 => array(1, 10, 9000))),
	)), 0, 3));

	foreach (array(10, 1001, 5) as $item) {
		$steps = array(
			array('buy', 1, array(10 => array(1, 10, 4000))),
			array('make', 1, array(), array($item => array(1, 10, 6000))),
			array('give back', 2, array(10 => 5)),
			array('undo make', 1),
			array('cancel', 2),
			array('cancel', 1),
		);
		pg_assert_same(array(400, 500, 533, 400, 400, null), erp_make_ledger_averages($steps), 'item ' . $item);

		// What goes in under the number of a purchase line is no return of it.
		pg_assert_same(array(400, 400, 400, 400, null), erp_make_ledger_averages(array(
			array('buy', 1, array(10 => array(1, 10, 4000))),
			array('make', 1, array($item => array(1, 3)), array()),
			array('count', 1, 9),
			array('undo make', 1),
			array('cancel', 1),
		)), 'item ' . $item . ' used');
	}
}

function test_erp_make_of_parts_of_a_unit()
{
	// A product counted in whole units, made by the half: the count never held it.
	pg_assert_same(array(400, 440, 400), erp_make_ledger_averages(array(
		array('buy', 1, array(10 => array(1, 10, 4000))),
		array('make', 1, array(), array(1 => array(1, 2.5, 1500))),
		array('undo make', 1),
	)));
	pg_assert_same(array(400, 440, 475, 440), erp_make_ledger_averages(array(
		array('buy', 1, array(10 => array(1, 10, 4000))),
		array('make', 1, array(), array(1 => array(1, 2.5, 1500))),
		array('make', 2, array(), array(2 => array(1, 10, 5100))),
		array('undo make', 2),
	)));
}

// Made goods stand in the average as bought ones do, whatever order the two
// are written, sold and undone in.
function test_erp_make_is_averaged_as_a_purchase_is()
{
	mt_srand(20547);

	for ($shop = 1; $shop <= 12; $shop++) {
		$bought = array();
		$made = array();
		$standing = array();
		$stock = 0;

		for ($step = 1; $step <= 14; $step++) {
			$what = mt_rand(0, 5);

			if (($what < 3) || !$standing) {
				$goods = array(1, mt_rand(1, 20), mt_rand(100, 20000));
				$stock += $goods[1];
				$standing[$step] = (mt_rand(0, 1) === 1);
				$bought[] = array('buy', $step, array($step => $goods));
				$made[] = $standing[$step] ? array('make', $step, array(), array($step => $goods)) : end($bought);
			} elseif (($what === 3) && ($stock > 0)) {
				$sold = mt_rand(1, $stock);
				$stock -= $sold;
				$bought[] = $made[] = array('sell', $step, array($step => array(1, $sold)));
			} else {
				$undone = array_rand($standing);
				$stock = max(0, $stock - $bought[$undone - 1][2][$undone][1]);
				$bought[] = array('cancel', $undone);
				$made[] = array($standing[$undone] ? 'undo make' : 'cancel', $undone);
				unset($standing[$undone]);
			}
		}

		pg_assert_same(erp_make_ledger_averages($bought), erp_make_ledger_averages($made), 'shop ' . $shop . ': ' . json_encode($made));
	}
}

function test_erp_make_sum_is_what_the_moves_say()
{
	// 12 pieces at 10.0001 are 120.0012: the moves hold 120.00, and that is what the made goods get.
	$out = erp_make_ledger_steps(array(
		array('sql', 'INSERT INTO erp_product_costs (product_id, avg_cost, avg_cost_fine) VALUES (1, 1000, 10000100)'),
		array('make', 1, array_fill_keys(range(1, 12), array(1, 1)), array(13 => array(2, 5, null))),
	), array('whole' => 1, 'products' => array(1 => array('stock' => 20), 2 => array('stock' => 0))));
	$moves = $out[1]['moves'];
	pg_assert_same(12000, array_sum(array_column(array_slice($moves, 0, 12), 'cost_total')));
	pg_assert_same(12000, (int) $moves[12]['cost_total']);
	pg_assert_same(2400, (int) $out[1]['costs'][2]['avg_cost']);
	pg_assert_same(10000100, (int) $out[1]['costs'][1]['avg_cost_fine']);

	// Screws at 0.0085 used one by one cost what they cost in one go.
	$out = erp_make_ledger_steps(array(
		array('sql', 'INSERT INTO erp_product_costs (product_id, avg_cost, avg_cost_fine) VALUES (1, 1, 8500)'),
		array('make', 1, array_fill_keys(range(1, 100), array(1, 1)), array()),
		array('sell', 2, array(20 => array(1, 100))),
	), array('whole' => 1, 'products' => array(1 => array('stock' => 1000))));
	pg_assert_same(85, array_sum(array_column(array_slice($out[1]['moves'], 0, 100), 'cost_total')));
	pg_assert_same(85, (int) end($out[2]['moves'])['cost_total']);
}

function test_erp_make_of_a_product_whose_count_a_supplier_writes()
{
	$shop = array('products' => array(1 => array('stock' => 500)));
	pg_assert_same(array(null, 600, 500, 467, 400), erp_make_ledger_averages(array(
		array('sql', 'INSERT INTO supplier_feed_items (product_id) VALUES (1)'),
		array('make', 1, array(), array(1 => array(1, 10, 6000))),
		array('buy', 1, array(10 => array(1, 10, 4000))),
		array('buy', 2, array(20 => array(1, 10, 4000))),
		array('undo make', 1),
	), $shop), 'made goods are held beside the bought ones');
	pg_assert_same(array(null, 400, 400, 600), erp_make_ledger_averages(array(
		array('sql', 'INSERT INTO supplier_feed_items (product_id) VALUES (1)'),
		array('buy', 1, array(10 => array(1, 10, 4000))),
		array('make', 1, array(1 => array(1, 5)), array()),
		array('buy', 2, array(20 => array(1, 5, 4000))),
	), $shop), 'goods used in a make are gone');
}

function test_erp_make_kinds_have_a_name_and_undo_the_count()
{
	$stock = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/erp/stock.php');

	foreach (array('make_out', 'make_in', 'make_undo') as $kind) {
		pg_assert_contains("'" . $kind . "' => lang('", $stock);
	}

	pg_assert_contains("in_array((string) \$move['kind'], array('cancel', 'make_undo'), true)", $stock, 'the count gives back only what the undone move changed');
}

function test_erp_make_has_its_place_beside_the_other_tables()
{
	$holds = function ($file, $text) {
		pg_assert_true(strpos((string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file), $text) !== false, $file . ' holds ' . $text);
	};

	foreach (array('erp_makes', 'erp_make_items') as $table) {
		$holds('install/index.php', "\t\t'" . $table . "',");
		$holds('includes/migrations/2026.11.0.php', "install_create_table('" . $table . "'");
		$holds('includes/install/baseline.sql', 'CREATE TABLE `' . $table . '`');
	}

	$holds('includes/fn/base_move_erp.php', "'erp_make_items' => array('unit' => array('cost_total'))");
	// The new kinds come after the old ones, so no row is rewritten.
	$holds('includes/migrations/2026.11.0.php', "ENUM('purchase','sale','purchase_return','sales_return','cancel','make_out','make_in','make_undo') NOT NULL DEFAULT 'purchase'");
}

// Opening costs leaves a product to the make that brought it in, until that
// make is undone.
function test_erp_make_keeps_its_product_out_of_opening_costs()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE erp_stock_moves (id INTEGER PRIMARY KEY, product_id INTEGER, kind, reverses_id INTEGER DEFAULT 0)');
	$made = function () use ($pdo) {
		return array_map('intval', $pdo->query('SELECT ' . erp_openings_made_sql('p.id') . ' FROM (SELECT 1 AS id UNION SELECT 2 UNION SELECT 3) p ORDER BY p.id')->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(0, 0, 0), $made());
	$pdo->exec("INSERT INTO erp_stock_moves VALUES (1, 1, 'purchase', 0), (2, 2, 'make_in', 0), (3, 3, 'make_out', 0)");
	pg_assert_same(array(0, 1, 0), $made(), 'only goods that came out of a make have its cost');
	$pdo->exec("INSERT INTO erp_stock_moves VALUES (4, 2, 'make_undo', 2)");
	pg_assert_same(array(0, 0, 0), $made(), 'the make undone');
	$pdo->exec("INSERT INTO erp_stock_moves VALUES (5, 2, 'make_in', 0)");
	pg_assert_same(array(0, 1, 0), $made(), 'made again');

	// The list and the save ask the same.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
	pg_assert_same(3, substr_count($source, 'erp_openings_made_sql('), 'one definition, the list and the save');
}
