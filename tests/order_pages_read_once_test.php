<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipping method step, the order preview and the receipt ask once for
 * all lines of an order: which products may go to the address, and what was
 * answered on their product forms. The taxes are written only to the lines
 * whose row holds another.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_pages_run($lines)
{
	static $answers = array();

	if (!isset($answers[$lines])) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_pages_read_once_run.php') . ' ' . (int) $lines . ' 2>&1');
		$answers[$lines] = json_decode($output, true);
		pg_assert_true(is_array($answers[$lines]), 'the order was run: ' . substr($output, 0, 500));
	}

	return (array) $answers[$lines];
}

function test_order_pages_destination_is_asked_once()
{
	$few = order_pages_run(3);
	$many = order_pages_run(45);

	foreach ($many['together'] as $country => $asked) {
		pg_assert_same($many['alone'][$country], $asked['list'], $country . ': each product as asked alone');
		pg_assert_same(count($few['together'][$country]['ran']), count($asked['ran']), $country . ': as many queries for 45 lines as for 3');
	}

	pg_assert_true(in_array(true, $many['alone']['US'], true) && in_array(false, $many['alone']['US'], true), 'some may go, some may not');
	pg_assert_same(array(false), array_values(array_unique($many['alone']['XX'])), 'nothing goes to an address in no zone');
}

function test_order_pages_form_pieces_are_asked_once()
{
	$many = order_pages_run(45);

	pg_assert_same($many['pieces alone'], $many['pieces']['list'], 'each line as asked alone');
	pg_assert_true(max($many['pieces alone']) > 1, 'some lines have answers');
	pg_assert_same(1, count($many['pieces']['ran']), 'one query for the order');
}

function test_order_pages_taxes_are_written_where_they_differ()
{
	$writes = function ($run) {
		return array_values(array_filter($run['ran'], function ($sql) { return strpos($sql, 'UPDATE') === 0; }));
	};

	foreach (array(3, 45) as $lines) {
		$run = order_pages_run($lines);

		pg_assert_same($lines, count($writes($run['taxes'])), 'a new cart writes each of its ' . $lines . ' lines');
		pg_assert_same(array(), $writes($run['taxes again']), 'shown again it writes none');
		pg_assert_same($run['taxes']['rows'], $run['taxes again']['rows'], 'and holds the same');

		foreach ($run['changed'] as $change => $again) {
			$written = $writes($again);
			pg_assert_same(1, count($written), $change . ': that line alone is written');
			pg_assert_contains("WHERE id = '2'", $written[0], $change);
		}

		// Every later difference is put right to the same row.
		$rows = array_values(array_map(function ($again) { return $again['rows']; }, $run['changed']));
		pg_assert_same(1, count(array_unique(array_map('json_encode', $rows))), 'whatever differed, the row ends the same');
		pg_assert_same(array(), $writes($run['old database']), 'without the later columns it is told from the amounts');
	}
}

function test_order_pages_tax_held_compares_exactly()
{
	$row = array('held_tax_total' => '83', 'held_tax' => '0', 'held_tax_rate' => '8.250', 'held_tax_country' => '');

	pg_assert_true(pg_order_line_tax_held($row, 83, 8.25, ''));
	pg_assert_false(pg_order_line_tax_held($row, 84, 8.25, ''), 'another amount');
	pg_assert_false(pg_order_line_tax_held($row, 83, 8.251, ''), 'another rate');
	pg_assert_false(pg_order_line_tax_held($row, 83, 8.25, 'DE'), 'another country');
	pg_assert_false(pg_order_line_tax_held(array('held_tax_rate' => null) + $row, 83, 0.0, ''), 'a rate never written is no zero rate');
	pg_assert_false(pg_order_line_tax_held(array('held_tax_country' => null) + $row, 83, 8.25, ''), 'nor is a country');
	pg_assert_true(pg_order_line_tax_held(array('held_tax_total' => '-5', 'held_tax' => '0'), -5, 8.25, 'DE'), 'a database without the columns');
}

// The pages hand the answers over instead of asking for a line.
function test_order_pages_ask_for_no_line_alone()
{
	$source = function ($file) { return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file); };

	foreach (array('get_shipping_method.php', 'includes/fn/widgets_shipping_method.php') as $file) {
		pg_assert_same(0, substr_count($source($file), 'validate_product_for_destination('), $file);
	}

	foreach (array('get_order_receipt.php', 'get_view_order_screen_content.php') as $file) {
		pg_assert_same(2, substr_count($source($file), ', $forms_answered)'), $file);
		pg_assert_same(2, substr_count($source($file), '$forms_answered = pg_product_form_order_answered($order_id);'), $file);
	}
}
