<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mails still waiting for an order whose shipment or delivery
 * was entered by mistake and taken back (includes/fn/shipment_correction.php,
 * update_order()): they are withdrawn, and the review request can be asked
 * again once the goods really leave. The statements run on SQLite.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php';

function shipment_taken_back_test_state($parcels, $shipped, $delivery_date = '0000-00-00')
{
	return pg_shipment_correction_state(
		array(array('id' => 1, 'delivery_date' => $delivery_date)),
		$parcels,
		$shipped,
		'2026-12-23');
}

function test_shipment_taken_back_state_of_an_order()
{
	$told = array('ship_to_id' => 1, 'number' => 'A1', 'status' => 'created', 'delivered_at' => 0, 'source' => 'panel');

	pg_assert_same(array('shipped' => false, 'delivered' => false), shipment_taken_back_test_state(array(), 0), 'nothing entered');
	pg_assert_same(array('shipped' => true, 'delivered' => false), shipment_taken_back_test_state(array($told), 0), 'a tracking number');
	pg_assert_same(array('shipped' => true, 'delivered' => false), shipment_taken_back_test_state(array(), 2), 'a shipped quantity');
	pg_assert_same(array('shipped' => true, 'delivered' => true), shipment_taken_back_test_state(array(array('delivered_at' => 5) + $told), 0), 'an arrived parcel');
	pg_assert_same(array('shipped' => false, 'delivered' => false), shipment_taken_back_test_state(array(array('number' => ' ') + $told), 0), 'a row without a number');

	// A label is bought without a word to the customer: it is no shipment
	// until the carrier moves the parcel.
	$label = array('source' => 'carrier') + $told;
	pg_assert_same(false, shipment_taken_back_test_state(array($label), 0)['shipped'], 'a label alone');
	pg_assert_same(true, shipment_taken_back_test_state(array(array('status' => 'in_transit') + $label), 0)['shipped'], 'a label on its way');
}

// An address without a number has only its delivery date to say it arrived.
function test_shipment_taken_back_state_by_the_delivery_date()
{
	pg_assert_true(shipment_taken_back_test_state(array(), 1, '2026-12-23')['delivered'], 'today');
	pg_assert_false(shipment_taken_back_test_state(array(), 1, '2026-12-26')['delivered'], 'an estimate');
	pg_assert_false(shipment_taken_back_test_state(array(
		array('ship_to_id' => 1, 'number' => 'A1', 'status' => 'created', 'delivered_at' => 0, 'source' => 'panel'),
	), 1, '2026-12-20')['delivered'], 'a numbered parcel on its way: the date is an old estimate');
}

function test_shipment_taken_back_actions()
{
	$both = array('shipped' => true, 'delivered' => true);
	$none = array('shipped' => false, 'delivered' => false);

	pg_assert_same(array('order_shipped', 'order_review_request', 'order_delivered'), pg_shipment_correction_withdrawn_actions($both, $none));
	pg_assert_same(array('order_delivered'), pg_shipment_correction_withdrawn_actions($both, array('shipped' => true, 'delivered' => false)));
	pg_assert_same(array(), pg_shipment_correction_withdrawn_actions($none, $both), 'entered, not taken back');
	pg_assert_same(array(), pg_shipment_correction_withdrawn_actions($both, $both));
}

// Only what still waits for this order goes; a review request lets go of the
// order, or "once per order" would refuse the one of the real shipment.
function test_shipment_taken_back_statement()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'SQLite is not available here');
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE email_campaigns (id INTEGER, action TEXT, order_id INTEGER, status TEXT, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)");
	$pdo->exec("INSERT INTO email_campaigns VALUES
		(1, 'order_shipped', 9, 'ready', 0, 0),
		(2, 'order_review_request', 9, 'paused', 0, 0),
		(3, 'order_shipped', 9, 'complete', 0, 0),
		(4, 'order_shipped', 8, 'ready', 0, 0),
		(5, 'order_delivered', 9, 'ready', 0, 0),
		(6, 'order_abandoned', 9, 'ready', 0, 0)");

	$pdo->exec(pg_shipment_correction_withdraw_sql(9, array('order_shipped', 'order_review_request'), 3, 1000));

	$rows = array();
	foreach ($pdo->query('SELECT id, status, order_id FROM email_campaigns ORDER BY id') as $row) {
		$rows[(int) $row['id']] = array($row['status'], (int) $row['order_id']);
	}

	pg_assert_same(array(
		1 => array('cancelled', 9),
		2 => array('cancelled', 0),
		3 => array('complete', 9),
		4 => array('ready', 8),
		5 => array('ready', 9),
		6 => array('ready', 9),
	), $rows);
	pg_assert_same('', pg_shipment_correction_withdraw_sql(9, array(), 3, 1000), 'nothing to withdraw');
}

// The waiting e-mails are found by their order, and are withdrawn before the
// save makes new ones.
function test_shipment_taken_back_is_wired()
{
	$update = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php');
	$shipping = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');
	$withdraw = strpos($update, 'pg_shipment_correction_withdraw(');
	$made = strpos($update, "'action' => 'order_shipped'");

	pg_assert_true(($withdraw !== false) && ($withdraw < $made), 'withdrawn before the shipped e-mail is made');
	pg_assert_true(preg_match("/'action' => 'order_shipped',\s+'order_id' =>/", $update) === 1, 'the shipped e-mail names its order');
	pg_assert_true(preg_match("/'action'\s+=> 'order_delivered',\s+'order_id'\s+=>/", $shipping) === 1, 'so does the delivered one');
}
