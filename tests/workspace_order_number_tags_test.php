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
