<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the numbers beside the ids an assistant's reading names
 * (includes/workspace/ai_record_numbers.php): a return or a gift card was
 * told with its order's database id, which is another order's number.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_numbers.php');

// $asked collects each read, to see that one is made a kind.
function workspace_ai_record_numbers_told($answer, $readable, &$asked = array())
{
	return ws_ai_record_numbered($answer, array_fill_keys($readable, 'x'), function ($record, $ids) use (&$asked) {
		$asked[] = $record . ':' . implode(',', $ids);

		return array_intersect_key(array('order' => array(1015 => '1729', 66 => '1025'), 'invoice' => array(7 => 'INV-7'), 'erp_quote' => array(3 => 'Q-3'), 'purchase_order' => array(4 => 'PO-4'), 'receipt' => array(9 => 'R-9'))[$record], array_flip($ids));
	});
}

function test_workspace_ai_record_numbers_beside_the_id()
{
	$asked = array();
	$told = workspace_ai_record_numbers_told(array('results' => array(
		array('type' => 'gift_card', 'id' => 1, 'order_id' => 66, 'notes' => ''),
		array('type' => 'return', 'id' => 2, 'order' => '<#order:1015>', 'status' => 'requested'),
		array('type' => 'return', 'id' => 3, 'order' => '<#order:1015>', 'order_id' => 1015),
		array('type' => 'gift_card', 'id' => 4, 'order_id' => 0),
		array('type' => 'gift_card', 'id' => 5, 'order_id' => 77),
	)), array('order'), $asked)['results'];

	pg_assert_same(array('type', 'id', 'order_id', 'order_number', 'notes'), array_keys($told[0]));
	pg_assert_same('1025', $told[0]['order_number']);
	pg_assert_same('1729', $told[1]['order_number'], 'a row that names it by its tag alone');
	pg_assert_same('1729', $told[2]['order_number']);
	pg_assert_false(array_key_exists('order_number', $told[3]), 'no order');
	pg_assert_same(null, $told[4]['order_number'], 'an order that is gone has no number');
	pg_assert_same(array('order:66,1015,77'), $asked, 'one read for all rows');
}

function test_workspace_ai_record_numbers_of_the_accounting()
{
	$told = workspace_ai_record_numbers_told(array('read' => array('id' => 8, 'order_id' => 66, 'parent_invoice_id' => 7, 'quote_id' => 3, 'purchase_order_id' => 4,
		'gives_back_receipt_id' => 9)), array('order', 'invoice', 'erp_quote', 'receipt'))['read'];

	pg_assert_same(array('1025', 'INV-7', 'Q-3', 'PO-4', 'R-9'), array($told['order_number'], $told['parent_invoice_number'], $told['quote_number'], $told['purchase_order_number'], $told['gives_back_receipt_number']));
}

// A number the answer has stays, and nothing is read for it.
function test_workspace_ai_record_numbers_already_told()
{
	$asked = array();
	$row = array('order_id' => 66, 'order_number' => null, 'invoice_id' => 7, 'invoice_number' => 'A');
	pg_assert_same($row, workspace_ai_record_numbers_told($row, array('order', 'invoice'), $asked));
	pg_assert_same(array(), $asked);
}

// Whoever may not see the order is told no number, and none is read.
function test_workspace_ai_record_numbers_only_of_what_is_readable()
{
	$asked = array();
	$row = array('order_id' => 66, 'invoice_id' => 7, 'purchase_order_id' => 4);
	pg_assert_same($row, workspace_ai_record_numbers_told($row, array('task'), $asked));
	pg_assert_same(array(), $asked);

	$told = workspace_ai_record_numbers_told($row, array('invoice'), $asked);
	pg_assert_false(array_key_exists('order_number', $told), 'the accounting right shows no order');
	pg_assert_same(array('invoice:7', 'purchase_order:4'), $asked);

	$refused = array('error' => 'no', 'order_id' => 66);
	pg_assert_same($refused, workspace_ai_record_numbers_told($refused, array('order')));
}

// Each of the four reading tools passes its answer through it.
function test_workspace_ai_record_numbers_said_by_every_reading_tool()
{
	pg_assert_same(2, substr_count(pg_test_function_source('ws_ai_tool_run'), 'ws_ai_record_numbered('));

	foreach (array('ws_ai_reads_read', 'ws_ai_module_reads_read') as $name) {
		pg_assert_contains('ws_ai_record_numbered(', pg_test_function_source($name), $name);
	}
}
