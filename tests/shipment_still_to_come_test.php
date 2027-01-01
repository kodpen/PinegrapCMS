<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mail-merge field ^^still_to_come^^ of the "Order Shipped"
 * and "Order Delivered" e-mails (includes/fn/shipping.php): which pieces a
 * part shipment names, whose they are and from which day, when it is empty,
 * and that a flow's e-mail says the same while a webhook does not carry it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');

function shipment_still_to_come_test_line($ship_to_id, $units, $name, $day = '')
{
	return array('ship_to_id' => (string) $ship_to_id, 'units' => $units, 'name' => $name, 'day' => $day, 'preorder_ships' => '1');
}

function shipment_still_to_come_test_addresses()
{
	return array(
		array('id' => '11', 'first_name' => 'Ava', 'last_name' => 'Miller', 'company' => '', 'ship_to_name' => ''),
		array('id' => '12', 'first_name' => 'Ben', 'last_name' => 'Clark', 'company' => '', 'ship_to_name' => ''),
		array('id' => '13', 'first_name' => '', 'last_name' => '', 'company' => '', 'ship_to_name' => ''),
	);
}

// pg_shipment_still_to_come() over stand-in rows, with the statements it
// reads left out: the units are given as pg_orders_units_to_send() does.
function shipment_still_to_come_test_read(array $order, array $units, array $lines, $ship_to_ids)
{
	$source = '';

	foreach (array('pg_shipment_recipient_name', 'pg_shipment_sent_addresses', 'pg_shipment_order_addresses', 'pg_shipment_still_to_come_text', 'pg_shipment_still_to_come') as $function) {
		$source .= pg_test_function_source($function) . "\n";
	}

	return pg_test_php_run('$order = ' . var_export($order, true) . '; $units = ' . var_export($units, true) . '; $lines = ' . var_export($lines, true) . ";\n"
		. '$addresses = ' . var_export(shipment_still_to_come_test_addresses(), true) . ";\n" . str_replace("require_once(PG_FUNCTIONS_DIR", "(string) (''", $source) . <<<'PHP'
$held = 0;
function e($text) { return addslashes($text); }
function lang($text) { return $text['string']; }
function pg_preorder_address_ready() { return false; }
function pg_preorder_ships_sql($table) { return '1'; }
function pg_preorder_today() { return '2026-12-28'; }
function pg_preorder_date_text($day) { return $day; }
function pg_auto_campaign_lang($order_id, $build) { $GLOBALS['held'] = $order_id; return $build(); }
function pg_orders_units_to_send($ids) { return array($ids[0] => $GLOBALS['units']); }
function pg_withdrawal_line_names($ids) { return array_intersect_key(array(1 => 'Red wine', 2 => 'Corkscrew', 3 => 'Gift card'), array_flip($ids)); }
function db_item($sql) { return $GLOBALS['order']; }
function db_items($sql) { return (strpos($sql, 'FROM ship_tos') !== false) ? array_slice($GLOBALS['addresses'], 0, $GLOBALS['order']['addresses']) : $GLOBALS['lines']; }
PHP
		. "\necho json_encode(array(pg_shipment_still_to_come(" . var_export($ship_to_ids, true) . "), \$held));");
}

function test_shipment_still_to_come_text()
{
	$addresses = shipment_still_to_come_test_addresses();
	$wine = shipment_still_to_come_test_line(11, 6, 'Red wine', '2027-05-01');
	$opener = shipment_still_to_come_test_line(11, 1, 'Corkscrew');
	$text = pg_shipment_still_to_come_text(array($wine, $opener), $addresses, false);

	pg_assert_same('6 × Red wine (' . lang(array('string' => 'Pre-order, ships from {var:1}', 'vars' => array(pg_preorder_date_text('2027-05-01')))) . '), 1 × Corkscrew', $text, 'the pieces, a pre-order with its day');
	pg_assert_same('', pg_shipment_still_to_come_text(array(), $addresses, false), 'all of it left');
	pg_assert_same('', pg_shipment_still_to_come_text(array(shipment_still_to_come_test_line(11, 0, 'Red wine')), $addresses, true), 'a line sent whole');
	pg_assert_same('3 × Shirt', pg_shipment_still_to_come_text(array(shipment_still_to_come_test_line(11, 1, 'Shirt'), shipment_still_to_come_test_line(11, 2, 'Shirt')), $addresses, false), 'lines that read the same are one');

	$lines = array(shipment_still_to_come_test_line(13, 4, 'Glass'), shipment_still_to_come_test_line(12, 2, 'Red wine'), $opener);
	pg_assert_same('Ava Miller: 1 × Corkscrew; Ben Clark: 2 × Red wine; 4 × Glass', pg_shipment_still_to_come_text($lines, $addresses, true),
		'several addresses, in the order of the order page; one without a name keeps its pieces');
	pg_assert_same('Ben Clark: 2 × Red wine', pg_shipment_still_to_come_text(array($lines[1]), $addresses, true), 'another recipient\'s goods alone wait');
	pg_assert_same('1 × Red wine 0.75 l', pg_shipment_still_to_come_text(array(shipment_still_to_come_test_line(11, 1, "Red\r\n wine\t0.75 l")), $addresses, false), 'one line, whatever the name holds');
}

function test_shipment_still_to_come_reads_the_order()
{
	$unit = function ($ordered, $to_send, $refunded = 0) {
		return array('ordered' => $ordered, 'refunded' => $refunded, 'sent' => $ordered - $to_send - $refunded, 'to_send' => $to_send, 'known' => true);
	};
	$lines = array(array('id' => '1', 'ship_to_id' => '11', 'day' => ''), array('id' => '2', 'ship_to_id' => '11', 'day' => ''), array('id' => '3', 'ship_to_id' => '0', 'day' => ''));
	$one = array('id' => '7', 'status' => 'complete', 'addresses' => 1);
	$two = array('addresses' => 2) + $one;

	pg_assert_same(array('4 × Red wine', 7), shipment_still_to_come_test_read($one, array(1 => $unit(6, 4), 2 => $unit(1, 0), 3 => $unit(1, 1)), $lines, array(11)),
		'the rest of the line; a gift card is on no address; worded in the order\'s language');
	pg_assert_same('', shipment_still_to_come_test_read($one, array(1 => $unit(6, 0, 2), 2 => $unit(1, 0)), $lines, array(11))[0], 'refunded before sending is not to come');
	pg_assert_same('', shipment_still_to_come_test_read(array('status' => 'cancelled') + $one, array(1 => $unit(6, 4)), $lines, array(11))[0], 'a cancelled order sends nothing more');
	pg_assert_same('', shipment_still_to_come_test_read($one, array(), $lines, array(0))[0], 'no address');

	$lines[1]['ship_to_id'] = '12';
	pg_assert_same('Ben Clark: 1 × Corkscrew', shipment_still_to_come_test_read($two, array(1 => $unit(6, 0), 2 => $unit(1, 1)), $lines, array(11))[0], 'the other recipient\'s goods did not leave');
	pg_assert_same('4 × Red wine', shipment_still_to_come_test_read($two, array(1 => $unit(6, 4), 2 => $unit(1, 0, 1)), $lines, array(11))[0], 'an address refunded whole is nobody to tell apart');
}

function test_shipment_still_to_come_field()
{
	pg_assert_same(array('name' => 'still_to_come', 'data' => ''), pg_shipment_merge_fields(array())[4], 'empty, not missing');

	$fields = pg_shipment_merge_fields(array(), '', array(), '6 × <b>Red</b> wine');
	pg_assert_same('Sent. To come: 6 × <b>Red</b> wine', replace_variables(array('content' => 'Sent.[[ To come: ^^still_to_come^^||]]', 'fields' => $fields, 'format' => 'plain_text')));
	pg_assert_contains('6 × &lt;b&gt;Red', replace_variables(array('content' => '<p>^^still_to_come^^</p>', 'fields' => $fields, 'format' => 'html')), 'a name is no markup in an HTML mail');
	pg_assert_false(strpos(json_encode(pg_shipment_event_values($fields)), 'still_to_come'), 'not in what a webhook gets');
	pg_assert_true(isset(pg_email_campaign_profile_shipment_fields()['still_to_come']), 'offered on the profile form');
}

function test_shipment_still_to_come_in_every_language_of_the_first_mail()
{
	$mail = function ($language, $still_to_come) {
		$fields = array_merge(array(array('name' => 'order_number', 'data' => '1004')), pg_shipment_merge_fields(array(array('number' => 'TRK77')), '', array(), $still_to_come));

		return replace_variables(array('content' => pg_install_order_shipped_profile($language, 'Shop', 'a@b.c')['body'], 'fields' => $fields, 'format' => 'plain_text'));
	};
	$said = array();

	foreach (array_keys(pg_software_languages()) as $language) {
		$part = $mail($language, '6 × Red wine');
		$said[$language] = trim(implode("\n", array_diff(explode("\n", $part), explode("\n", $mail($language, '')))));

		pg_assert_contains('6 × Red wine', $said[$language], $language . ': a line of its own');
		pg_assert_same(1, substr_count($said[$language], "\n") + 1, $language . ': one line more');
		pg_assert_same(0, preg_match('/\^\^|\[\[|\|\||\]\]/', $part), $language);
	}

	pg_assert_same(count($said), count(array_unique($said)), 'worded in each language');
}

function test_shipment_still_to_come_of_a_flow()
{
	$payload = array('id' => 7, 'order_number' => '1004', 'ship_to_id' => 11);

	foreach (array('order.shipped', 'order.delivered') as $event) {
		$asked = array();
		$kept = pg_event_workspace_payload($event, $payload, 'pg_contact_of_address', function () {
			return '';
		}, function ($ship_to_ids) use (&$asked) {
			$asked[] = $ship_to_ids;

			return '6 × Red wine';
		});

		pg_assert_same(array('6 × Red wine', array(array(11))), array($kept['still_to_come'], $asked), $event);
		pg_assert_true(in_array('still_to_come', array_column(ws_flow_trigger_outputs('event', array('event' => $event)), 'key'), true), $event . ': offered in the start box');
	}

	pg_assert_same($payload, pg_event_workspace_payload('order.created', $payload));
}
