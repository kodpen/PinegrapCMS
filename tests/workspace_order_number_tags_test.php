<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a tag that holds an order's number in place of its id
 * (includes/workspace/order_number_tags.php): put right only where it opens
 * nothing and the card made with the answer says which order was meant.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The words of an answer after they were read beside a card of rows, with
// the orders its asker may open.
function pg_test_order_number_tags($text, $known, $rows, $type = 'order')
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
function ws_refs_resolve($asker, $tokens) {
	$out = array();
	foreach ($tokens as $token) { $out[$token["type"] . ":" . $token["id"]] = array("known" => in_array($token["id"], ' . var_export($known, true) . ', true)); }
	return $out;
}
require $pg_dir . "/includes/workspace/order_number_tags.php";
$rows = array();
foreach (' . var_export($rows, true) . ' as $row) { $rows[] = array("id" => $row[0], "number" => $row[1], "action" => "ship"); }
echo json_encode(ws_answer_order_numbers_said(' . var_export($text, true) . ', array("id" => 7), array(array("type" => "' . $type . '", "action" => "bulk", "fields" => array("type" => "' . $type . '", "rows" => $rows)))));');
}

function test_a_number_in_a_tag_gets_the_id_of_the_cards_order()
{
	// An order has a row for each step.
	$rows = array(array(1019, '1731'), array(1019, '1731'), array(1023, '1735'));

	pg_assert_same('Ship <#order:1019> and <#order:1023>.', pg_test_order_number_tags('Ship <#order:1731> and <#order:1735>.', array(1019, 1023), $rows));
	pg_assert_same('Ship <#order:1019>, #1735.', pg_test_order_number_tags('Ship <#order:1019>, #1735.', array(1019, 1023), $rows), 'a right tag and a plain number stay');
}

function test_a_tag_is_left_where_it_opens_an_order_or_nothing_says_what_was_meant()
{
	$rows = array(array(1019, '1731'));

	pg_assert_same('<#order:1731>', pg_test_order_number_tags('<#order:1731>', array(1019, 1731), $rows), 'the id of an order the asker may open');
	pg_assert_same('<#order:1800>', pg_test_order_number_tags('<#order:1800>', array(1019), $rows), 'no order of the card');
	pg_assert_same('<#order:1731>', pg_test_order_number_tags('<#order:1731>', array(), $rows), 'an order of the card the asker may not open');
	pg_assert_same('<#order:1731>', pg_test_order_number_tags('<#order:1731>', array(1019, 1020), array(array(1019, '1731'), array(1020, '1731'))), 'two orders of one number');
	pg_assert_same('<#contact:1731>', pg_test_order_number_tags('<#contact:1731>', array(1019), $rows), 'another kind');
	pg_assert_same('<#order:1731>', pg_test_order_number_tags('<#order:1731>', array(1019), $rows, 'task'), 'a card of tasks');
}

// Each place an answer is stored with its card reads it so.
function test_an_answer_is_read_beside_its_card_before_it_is_stored()
{
	$source = pg_test_function_source('ws_ai_deliver');

	pg_assert_same(3, substr_count($source, '$text = ws_answer_order_numbers_said($text, '));
	pg_assert_same(3, substr_count($source, "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/order_number_tags.php');"));
}

// The orders a side read of the same request looked at stand beside the
// answer as a card's do.
function test_a_number_in_a_tag_gets_the_id_of_an_order_read_aside()
{
	$said = function ($text, $known, $state) {
		return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
function ws_ai_viewer($id) { return array("id" => $id); }
function ws_refs_resolve($asker, $tokens) {
	$out = array();
	foreach ($tokens as $token) { $out[$token["type"] . ":" . $token["id"]] = array("known" => ($asker["id"] === 7) && in_array($token["id"], ' . var_export($known, true) . ', true)); }
	return $out;
}
require $pg_dir . "/includes/workspace/order_number_tags.php";
echo json_encode(ws_answer_aside_numbers_said(array("requested_by" => "7"), ' . var_export($state, true) . ', ' . var_export($text, true) . '));');
	};
	$state = array('asides_done' => array(array('question' => 'a'), array('question' => 'b', 'orders' => array(1018 => '1730', 1008 => '1725')), array('question' => 'c', 'orders' => array(1018 => '1730'))));

	pg_assert_same('<#order:1018>, <#order:1008>', $said('<#order:1730>, <#order:1725>', array(1018, 1008), $state));
	pg_assert_same('<#order:1730>', $said('<#order:1730>', array(1018, 1730), $state), 'a tag that opens an order stays');
	pg_assert_same('<#order:1730>', $said('<#order:1730>', array(1018), array()), 'nothing was read aside');

	foreach (array('ws_ai_final', 'ws_ai_finish_answer') as $function) {
		pg_assert_contains('ws_answer_aside_numbers_said($row, $state, $text)', pg_test_function_source($function));
	}
}

// An answer after a side read looked at order 1048 (number 1746) and 1041
// (1739); $orders: the asker may open these, with the number of each.
function pg_test_order_number_twice($text, $more = array(), $orders = array(1048 => '1746', 1041 => '1739', 1746 => ''))
{
	$state = $more + array('seen' => array('order:1048', 'order:1041'), 'asides_done' => array(array('orders' => array(1048 => '1746', 1041 => '1739'))));

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
function ws_ai_viewer($id) { return array("id" => $id); }
function ws_order_ref_label($row) { return ($row["order_number"] !== "") ? "Order #" . $row["order_number"] : "Cart 1746"; }
function ws_refs_resolve($asker, $tokens) {
	$orders = ' . var_export($orders, true) . ';
	$out = array();
	foreach ($tokens as $token) {
		if (isset($orders[$token["id"]])) { $out["order:" . $token["id"]] = array("known" => true, "label" => ws_order_ref_label(array("order_number" => $orders[$token["id"]]))); }
	}
	return $out;
}
require $pg_dir . "/includes/workspace/order_number_tags.php";
echo json_encode(ws_answer_aside_numbers_said(array("requested_by" => 7), ' . var_export($state, true) . ', ' . var_export($text, true) . '));');
}

// Another id, another kind of id or the assistant's own words name no order.
function test_ids_that_are_not_the_orders_do_not_hold_a_tag_back()
{
	foreach (array(array('tool', '{"order_id":17460,"id":1746}'), array('tool', '{"order_id":31746}'), array('tool', '{"purchase_order_id":1746}'), array('assistant', '{"order_id":1746}')) as $message) {
		pg_assert_same('<#order:1048> (1746)', pg_test_order_number_twice('<#order:1746> (1746)', array('messages' => array(array('role' => $message[0], 'content' => $message[1])))), $message[1]);
	}
}

function test_the_number_behind_a_tag_may_be_called_one()
{
	foreach (array('(no. 1746)', '(No: 1746)', '(number 1746)', '(order #1746)', '(sipariş no 1746)', '(numara 1746)', '(1746, $520.00)', '(1746; NL)') as $behind) {
		pg_assert_same('<#order:1048> ' . $behind, pg_test_order_number_twice('<#order:1746> ' . $behind));
	}
}

// The id 1746 is a cart nobody read: the number behind the tag says which
// order was meant.
function test_a_tag_with_its_own_number_behind_it_opens_that_order()
{
	pg_assert_same('Over: <#order:1048> (1746), 700 $', pg_test_order_number_twice('Over: <#order:1746> (1746), 700 $'));
	pg_assert_same('**<#order:1048>** (#1746)', pg_test_order_number_twice('**<#order:1746>** (#1746)'));
	pg_assert_same("<#order:1048> (1746)\n<#order:1048> (1746)\n<#order:1041> (1739)", pg_test_order_number_twice("<#order:1746> (1746)\n<#order:1746> (1746)\n<#order:1041> (1739)"));
	pg_assert_same('<#order:1048> (1746)', pg_test_order_number_twice('<#order:1746> (1746)', array(), array(1048 => '1746')), 'a tag that opens nothing, as before');
}

function test_a_tag_that_opens_an_order_stays_where_it_is_not_certain()
{
	$same = function ($text, $why, $more = array(), $orders = null) {
		pg_assert_same($text, ($orders === null) ? pg_test_order_number_twice($text, $more) : pg_test_order_number_twice($text, $more, $orders), $why);
	};
	$twice = '<#order:1746> (1746)';

	$same('<#order:1746>, 700 $', 'no number behind it');
	$same('<#order:1746> (1739)', 'another number behind it');
	$same('<#order:1746> (17461)', 'a longer number');
	$same('<#order:1746> (1746 $)', 'an amount');
	$same("<#order:1746>\n(1746)", 'on another line');
	$same('<#order:1746> (id 1746)', 'said to be the id');
	$same('<#order:1746> (1746,50 $)', 'an amount with a comma');
	$same('1746 <#order:1746>', 'before the tag');
	$same('| <#order:1746> | 1746 |', 'in a cell of its own, which may be a column of ids');
	$same('<#order:1746> 1746', 'without brackets');
	$same('<#invoice:1746> (1746), <#erp_quote:1746> (1746)', 'an invoice and a quote');
	$same($twice, 'the record was read by the request too', array('seen' => array('order:1048', 'order:1746')));
	$same($twice, 'it was looked at, without a trace of its tag', array('asides_done' => array(array('orders' => array(1048 => '1746', 1746 => '1800')))));
	$same($twice, 'what was read first is no longer known', array('seen' => array_map(function ($id) { return 'product:' . $id; }, range(1, 500))));

	// Named by its id in another record that was read: a return, as it came,
	// inside a text of JSON, and in the words of a side read.
	foreach (array('{"id":3,"order_id":1746,"order_number":"1800"}', '{"rows":"{\\"order_id\\":\\"1746\\"}"}', 'The return of order id 1746 is open.', '{"exchange_order_id": 1746}') as $said) {
		$same($twice, 'the assistant was given that id: ' . $said, array('messages' => array(array('role' => 'tool', 'content' => $said))));
		$same('<#order:1746>', 'and the order is gone: ' . $said, array('messages' => array(array('role' => 'user', 'content' => array(array('type' => 'text', 'text' => $said))))), array(1048 => '1746'));
	}

	$same($twice, 'two orders of one number', array('asides_done' => array(array('orders' => array(1048 => '1746')), array('orders' => array(1050 => '1746')))), array(1048 => '1746', 1050 => '1746', 1746 => ''));
	$same($twice, 'the order meant may not be opened', array(), array(1746 => ''));
	$same($twice, 'its id is its number as well', array(), array(1048 => '1746', 1746 => '1746'));
	$same($twice, 'no order was read aside', array('asides_done' => array(array('question' => 'a'))));

	// Read by its id and deleted meanwhile: it is the one that was meant.
	$same('<#order:1746>, <#order:1746> (1746)', 'a record that was read and is gone', array('seen' => array('order:1746')), array(1048 => '1746'));
}

// Once is all: the answer put right is read again where it is sent back.
function test_a_number_put_right_stays_as_it_is_the_second_time()
{
	pg_assert_same('<#order:1048> (1746)', pg_test_order_number_twice('<#order:1048> (1746)'));
}
