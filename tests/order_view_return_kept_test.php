<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order view's return request form after a refused request:
 * what the customer sent (the quantities, the reason, the note) is read
 * back into the widget's rows (includes/fn/widgets_lists_order.php) and the
 * classic form (pg_return_form_html(), includes/fn/returns.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Two deliveries, the first with a shirt (2 may go back) and a mug.
function _ovrk_deliveries()
{
	return array(
		array('ship_to_id' => 7, 'label' => 'Home', 'deadline' => '1 Jan', 'lines' => array(
			array('id' => 11, 'name' => 'Shirt', 'quantity' => 2, 'returnable' => 2),
			array('id' => 12, 'name' => 'Mug', 'quantity' => 1, 'returnable' => 1),
		)),
		array('ship_to_id' => 8, 'label' => 'Office', 'deadline' => '1 Jan', 'lines' => array(
			array('id' => 13, 'name' => 'Pen', 'quantity' => 3, 'returnable' => 3),
		)),
	);
}

// What order_return.php keeps for a refused request, read for this order only.
function test_order_view_return_kept_sent_is_read_for_its_order()
{
	$stored = array('order_id' => '5', 'ship_to_id' => '7', 'qty' => array('11' => '1', '12' => 'x', 'a' => '2'), 'reason' => 'other', 'note' => '  ');
	$sent = pg_return_form_sent($stored, 5);
	pg_assert_same(7, $sent['ship_to_id'], 'the delivery');
	pg_assert_same(array(11 => '1', 12 => '0'), $sent['qty'], 'whole numbers only, by item id');
	pg_assert_same('other', $sent['reason'], 'a reason of the shop');
	pg_assert_same('  ', $sent['note'], 'the note as typed');
	pg_assert_same(array(), pg_return_form_sent($stored, 6), 'another order gets nothing');
	pg_assert_same(array(), pg_return_form_sent(null, 5), 'nothing kept');
	$odd = pg_return_form_sent(array('order_id' => 5, 'ship_to_id' => 7, 'qty' => 'x', 'reason' => 'bogus', 'note' => array()), 5);
	pg_assert_same(array(), $odd['qty'], 'no quantities');
	pg_assert_same('', $odd['reason'], 'an unknown reason is dropped');
	pg_assert_same('', $odd['note'], 'a note that is no text');
	$long = pg_return_form_sent(array('order_id' => 5, 'ship_to_id' => 7, 'note' => str_repeat('ğ', PG_RETURN_NOTE_MAX + 5)), 5);
	pg_assert_same(PG_RETURN_NOTE_MAX, mb_strlen($long['note'], 'UTF-8'), 'the note is cut to the box, whole letters');
}

// The delivery the refused request named gets its quantities, reason and
// note back; the other delivery's form stays empty.
function test_order_view_return_kept_rows_get_the_sent_values()
{
	$sent = pg_return_form_sent(array('order_id' => 5, 'ship_to_id' => 7, 'qty' => array(11 => '2'), 'reason' => 'other', 'note' => '<b>"too small"</b>'), 5);
	$rows = pg_sw_list_order_return_form_rows(_ovrk_deliveries(), $sent);
	$d = $rows['order.return_deliveries'][0];
	pg_assert_same('<b>"too small"</b>', $d[0]['__return_delivery_note'], 'the note, raw: the pass escapes it once');
	pg_assert_contains('<option value="other" selected>', $d[0]['__return_reason_options_html'], 'the reason chosen');
	pg_assert_same(1, substr_count($d[0]['__return_reason_options_html'], ' selected'), 'one choice chosen');
	pg_assert_same('', $d[1]['__return_delivery_note'], 'the other delivery: no note');
	pg_assert_false(strpos($d[1]['__return_reason_options_html'], ' selected') !== false, 'the other delivery: no reason');
	pg_assert_same('2', $rows['order.return_delivery_lines'][7][0]['__return_item_qty'], 'the shirt');
	pg_assert_same('0', $rows['order.return_delivery_lines'][7][1]['__return_item_qty'], 'the mug was not sent');
	pg_assert_same('0', $rows['order.return_delivery_lines'][8][0]['__return_item_qty'], 'the other delivery');
}

// Nothing refused: the form is drawn as before, every box at 0.
function test_order_view_return_kept_rows_empty_without_a_refusal()
{
	$a = pg_sw_list_order_return_form_rows(_ovrk_deliveries());
	$b = pg_sw_list_order_return_form_rows(_ovrk_deliveries(), array());
	pg_assert_same($a, $b, 'no sent values');
	pg_assert_false(strpos($a['order.return_deliveries'][0][0]['__return_reason_options_html'], ' selected') !== false, 'no reason chosen');
	pg_assert_same('0', $a['order.return_delivery_lines'][7][0]['__return_item_qty'], 'box at 0');
	pg_assert_same('', $a['order.return_deliveries'][0][0]['__return_delivery_note'], 'no note');
}

// The form's controls draw the row's values; the endpoint keeps them only
// when the request is refused.
function test_order_view_return_kept_wiring()
{
	$ctx = array('action' => '/software/x.php', 'token' => '', 'order_id' => 9, 'send_to' => '/order?id=9');
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_sw_part_order_return_form());
	pg_sw_order_return_form_wire($tree, $ctx);
	$json = json_encode($tree);
	pg_assert_contains('"name":"value","value":"^^__return_item_qty^^"', $json, 'the quantity box');
	pg_assert_contains('"text":"^^__return_delivery_note^^"', $json, 'the note');
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_return.php');
	pg_assert_contains("\$messages->assign_field_value('return_request'", $src, 'kept on a refusal');
	$w = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("pg_return_form_sent(", $w, 'the order view reads it');
	$c = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	pg_assert_contains('pg_return_classic_block($order_id, REQUEST_URL, $return_sent)', $c, 'the classic view reads it');
}

// The classic form (and the widget's old __return_form token) draws the
// same values, escaped.
function test_order_view_return_kept_classic_form()
{
	$form = array('action' => '/x.php', 'send_to' => '/o', 'token' => '', 'order_id' => 5);
	$sent = pg_return_form_sent(array('order_id' => 5, 'ship_to_id' => 7, 'qty' => array(11 => '2'), 'reason' => 'other', 'note' => '<b>"too small"</b>'), 5);
	$html = pg_return_form_html(_ovrk_deliveries(), $form + array('sent' => $sent));
	pg_assert_contains('name="qty[11]" min="0" max="2" step="1" value="2"', $html, 'the shirt');
	pg_assert_contains('name="qty[12]" min="0" max="1" step="1" value="0"', $html, 'the mug');
	pg_assert_contains('<option value="other" selected>', $html, 'the reason');
	pg_assert_same(1, substr_count($html, ' selected'), 'only the refused delivery');
	pg_assert_contains('>&lt;b&gt;&quot;too small&quot;&lt;/b&gt;</textarea>', $html, 'the note, escaped');
	pg_assert_same(1, substr_count($html, 'too small'), 'only once');
	pg_assert_same(pg_return_form_html(_ovrk_deliveries(), $form), pg_return_form_html(_ovrk_deliveries(), $form + array('sent' => array())), 'nothing sent: as before');
}

// The order view's status badge shows the status in the site's language
// (pg_order_log_status()), never the stored key ("cancelled").
function test_order_view_status_badge_is_translated()
{
	pg_assert_same(lang('Cancelled'), pg_order_log_status('cancelled'), 'cancelled');
	pg_assert_same(lang('Complete'), pg_order_log_status('complete'), 'complete');
	pg_assert_same(lang('Exported'), pg_order_log_status('exported'), 'exported');
	$w = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("\$status_text  = \$_ov_state['text'];", $w, 'the badge text');
	pg_assert_contains("\$status_stage = \$_ov_state['stage'];", $w, 'and its colour');
	pg_assert_same(array('text' => lang('Exported'), 'stage' => 'complete'), pg_order_customer_state(array('status' => 'exported'), false), 'the colour still from the stored key');
}
