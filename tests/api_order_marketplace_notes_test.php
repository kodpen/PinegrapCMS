<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for marketplace_notes on GET /orders/{id}
 * (includes/api/resources/orders.php): the presenter over
 * mp_line_cancel_order_notes() and the Order schema that declares it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_line_cancel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

if (!function_exists('api_money')) {
	function api_money($minor_units)
	{
		return (int) $minor_units;
	}
}

// A map row's held line as lines_json keeps it.
function api_order_marketplace_notes_test_line($name, $quantity, $price, $extra = array())
{
	return $extra + array(
		'code' => $name, 'sku' => $name, 'name' => $name, 'quantity' => $quantity,
		'price' => $price, 'tax' => 0, 'discount' => 0, 'discount_total' => 0
	);
}

function test_api_order_marketplace_notes_warned_and_dropped()
{
	$warned_shipped = api_order_marketplace_notes_test_line('Mug', 3, 1000, array('warned' => 2, 'warned_as' => 'shipped', 'tax' => 200));
	$warned_invoiced = api_order_marketplace_notes_test_line('Cap', 1, 500, array('warned' => 1, 'warned_as' => 'invoiced'));
	$dropped = api_order_marketplace_notes_test_line('Pen', 1, 1000, array('dropped' => 2, 'discount' => 100, 'dropped_discount' => 200));

	$out = api_order_marketplace_notes(array(array(
		'note'    => '',
		'warned'  => array($warned_shipped, $warned_invoiced),
		'dropped' => array($dropped),
		'lines'   => array($warned_shipped, $warned_invoiced, $dropped)
	)));

	pg_assert_same(1, count($out), 'one note a package');
	pg_assert_same('', $out[0]['note'], 'no map note');
	pg_assert_same(array(
		array('name' => 'Mug', 'quantity' => 2, 'amount' => 2400, 'as' => 'shipped'),
		array('name' => 'Cap', 'quantity' => 1, 'amount' => 500, 'as' => 'invoiced')
	), $out[0]['warned'], 'warned units, their amount with tax, and why they stayed');
	pg_assert_same(array(
		array('name' => 'Pen', 'quantity' => 2, 'amount' => 1800)
	), $out[0]['dropped'], 'dropped units and the amount less the discount they carried');
	pg_assert_true(!array_key_exists('lines', $out[0]), 'the raw record is not answered');
}

function test_api_order_marketplace_notes_a_note_alone()
{
	$out = api_order_marketplace_notes(array(
		array('note' => 'The marketplace refused the package', 'warned' => array(), 'dropped' => array(), 'lines' => array())
	));

	pg_assert_same(array(array('note' => 'The marketplace refused the package', 'warned' => array(), 'dropped' => array())), $out, 'the map row note with empty lists');
	pg_assert_same(array(), api_order_marketplace_notes(array()), 'an empty list for a package with nothing to say');
}

function test_api_order_marketplace_notes_unknown_reason_reads_shipped()
{
	$line = api_order_marketplace_notes_test_line('Mug', 1, 1000, array('warned' => 1));
	$out = api_order_marketplace_notes(array(array('note' => '', 'warned' => array($line), 'dropped' => array())));

	pg_assert_same('shipped', $out[0]['warned'][0]['as'], 'as the panel words it: shipped unless invoiced');
}

function test_api_order_marketplace_notes_in_the_schema()
{
	$schema = api_order_schema();

	pg_assert_true(isset($schema['marketplace_notes'][0]['warned'][0]['as']), 'warned lines declare as');
	pg_assert_same('integer', $schema['marketplace_notes'][0]['dropped'][0]['amount'], 'amounts are minor units');
	pg_assert_same('string', $schema['marketplace_notes'][0]['note'], 'note is text');
}
