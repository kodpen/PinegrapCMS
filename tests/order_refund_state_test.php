<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the word an order carries once its money came back: the payment
 * and the part gift cards or store credit paid, together
 * (includes/fn/order_refund_state.php). The rule in PHP and its SQL twin are
 * run on the same rows, and with them the order screen's pill, the orders
 * list's search word, My Account's words, a form's fee and the commission
 * badge.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_state.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_payments.php');

/**
 * id => array(the order's columns that differ, what each card gave, what
 * returns gave back of the cards, the state, the payment word of the lists).
 */
function _order_refund_state_samples()
{
	$transfer = array('payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0);

	return array(
		1 => array(array(), array(5000), array(), '', 'paid'),
		2 => array(array('refunded_amount' => 10000), array(5000), array(), 'partly', 'partly'),
		3 => array(array(), array(5000), array(5000), 'partly', 'partly'),
		4 => array(array('refunded_amount' => 10000), array(5000), array(5000), 'refunded', 'refunded'),
		5 => array(array('refunded_amount' => 10000), array(5000), array(2000), 'partly', 'partly'),
		6 => array(array('refunded_amount' => 10000), array(3000, 2000), array(2000, 3000), 'refunded', 'refunded'),
		// Paid by cards alone.
		7 => array(array('total' => 0, 'payment_method' => ''), array(5000), array(), '', 'paid'),
		8 => array(array('total' => 0, 'payment_method' => ''), array(5000), array(1500), 'partly', 'partly'),
		9 => array(array('total' => 0, 'payment_method' => ''), array(5000), array(5000), 'refunded', 'refunded'),
		// A free order, and one whose only card failed at checkout.
		10 => array(array('total' => 0, 'payment_method' => ''), array(), array(), '', ''),
		11 => array(array('refunded_amount' => 10000, 'gift_card_discount' => 5000), array(), array(), 'refunded', 'refunded'),
		// No card: as before.
		12 => array(array(), array(), array(), '', 'paid'),
		13 => array(array('refunded_amount' => 2500), array(), array(), 'partly', 'partly'),
		// Cancelled: the refund recorded as made writes no amount.
		14 => array(array('status' => 'cancelled', 'refund_status' => 'refunded'), array(5000), array(), 'refunded', 'refunded'),
		15 => array(array('status' => 'cancelled', 'refund_status' => 'manual_required'), array(5000), array(), '', 'paid'),
		// Cancelled before the transfer came: only the cards' part was paid.
		16 => array(array('status' => 'cancelled') + $transfer, array(5000), array(5000), 'refunded', 'refunded'),
		17 => array(array('status' => 'cancelled') + $transfer, array(5000), array(), '', 'not_received'),
		18 => array(array('status' => 'cancelled', 'refunded_amount' => 4000) + $transfer, array(), array(), 'partly', 'partly'),
		// A currency without decimals (1,200 and 300) and one with three
		// (12.340 and 0.010), both kept in hundredths.
		19 => array(array('charged_currency' => 'JPY', 'total' => 120000, 'refunded_amount' => 120000), array(30000), array(30000), 'refunded', 'refunded'),
		20 => array(array('charged_currency' => 'JPY', 'total' => 120000, 'refunded_amount' => 120000), array(30000), array(29900), 'partly', 'partly'),
		21 => array(array('charged_currency' => 'KWD', 'total' => 1234, 'refunded_amount' => 1234), array(1), array(1), 'refunded', 'refunded'),
		22 => array(array('charged_currency' => 'KWD', 'total' => 1234, 'refunded_amount' => 1233), array(1), array(1), 'partly', 'partly'),
		// On the customer's account, paid by cards alone: nothing is owed.
		23 => array(array('total' => 0, 'payment_method' => '', 'erp_on_account' => 1), array(5000), array(), '', 'paid'),
		// The transfer is still awaited: that comes first.
		24 => array($transfer, array(5000), array(5000), 'partly', 'offline'),
		// A cart says nothing.
		25 => array(array('status' => 'incomplete'), array(5000), array(), '', ''),
	);
}

function _order_refund_state_row($id, array $sample)
{
	return $sample[0] + array('id' => $id, 'status' => 'complete', 'type' => '', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'tx-1',
		'paid_at' => 1790000000, 'total' => 10000, 'refunded_amount' => 0, 'refund_status' => '', 'gift_card_discount' => 0, 'gift_card_short' => 0,
		'erp_on_account' => 0, 'charged_currency' => '', 'order_date' => 1790000000);
}

/** The rows with their cards' part, as the screens read them. */
function _order_refund_state_rows()
{
	$rows = array();

	foreach (_order_refund_state_samples() as $id => $sample) {
		$rows[$id] = _order_refund_state_row($id, $sample) + array(
			'gift_card_redeemed' => array_sum($sample[1]),
			'gift_card_owed' => pg_order_gift_card_owed_amount(array_sum($sample[1]), array_sum($sample[2])),
		);
	}

	return $rows;
}

function _order_refund_state_db()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$define = ($class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
	$db = new $class('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->$define('GREATEST', 'max', 2);
	$db->$define('CONCAT', function ($a, $b) {
		return $a . $b;
	}, 2);
	$columns = array_keys(_order_refund_state_row(1, array(array())));
	$db->exec('CREATE TABLE applied_gift_cards (order_id INT, amount INT)');
	$db->exec('CREATE TABLE order_refunds (order_id INT, amount_cents INT, refund_type TEXT, notes TEXT DEFAULT NULL)');
	$db->exec('CREATE TABLE forms (id INT, order_id INT, paid_at INT)');
	$db->exec('CREATE TABLE config_text (name TEXT, value TEXT)');
	$text = array('status', 'type', 'payment_method', 'transaction_id', 'refund_status', 'charged_currency');
	$db->exec('CREATE TABLE orders (' . implode(', ', array_map(function ($column) use ($text) {
		return $column . (in_array($column, $text, true) ? ' TEXT' : ' INT');
	}, $columns)) . ')');

	foreach (_order_refund_state_samples() as $id => $sample) {
		$row = _order_refund_state_row($id, $sample);
		$values = array();
		foreach ($columns as $column) {
			$values[] = $row[$column];
		}
		$db->prepare('INSERT INTO orders VALUES (?' . str_repeat(', ?', count($columns) - 1) . ')')->execute($values);
		$db->exec('INSERT INTO forms VALUES (' . $id . ', ' . $id . ', 1790000000)');
		foreach ($sample[1] as $amount) {
			$db->exec('INSERT INTO applied_gift_cards VALUES (' . $id . ', ' . $amount . ')');
		}
		foreach ($sample[2] as $amount) {
			$db->exec('INSERT INTO order_refunds (order_id, amount_cents, refund_type) VALUES (' . $id . ', ' . $amount . ", 'return_gift_card')");
		}
		// The payment's own refund rows are no part of the cards' money.
		if ($row['refunded_amount'] > 0) {
			$db->exec('INSERT INTO order_refunds (order_id, amount_cents, refund_type) VALUES (' . $id . ', ' . $row['refunded_amount'] . ", 'return_manual')");
		}
	}

	return $db;
}

function _order_refund_state_known()
{
	return array('refunded_amount' => true, 'refund_status' => true, 'paid_at' => true, 'order_refunds' => true);
}

function test_order_refund_state_php()
{
	$samples = _order_refund_state_samples();

	foreach (_order_refund_state_rows() as $id => $row) {
		pg_assert_same($samples[$id][3], pg_order_refund_state($row), 'the state of ' . $id);
	}

	pg_assert_same('', pg_order_refund_state(array()), 'an empty row');
	pg_assert_same('refunded', pg_order_refund_state(array('total' => '5000', 'refunded_amount' => '5000')), 'database strings, no cards read');
	pg_assert_same('partly', pg_order_refund_state(array('status' => 'cancelled', 'payment_method' => 'Offline Payment', 'total' => 5000, 'gift_card_redeemed' => 100, 'gift_card_owed' => 0)), 'without paid_at nobody knows that the payment never came');
}

function test_order_refund_state_sql_is_its_twin()
{
	$db = _order_refund_state_db();
	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$rows = $db->query('SELECT orders.*, ' . pg_order_refund_cards_select_sql(true) . ', ' . pg_order_refund_state_sql(_order_refund_state_known()) . ' AS state FROM orders')->fetchAll(PDO::FETCH_ASSOC);
	pg_assert_same(count(_order_refund_state_samples()), count($rows), 'every row was read');

	$samples = _order_refund_state_samples();
	foreach ($rows as $row) {
		pg_assert_same($samples[(int) $row['id']][3], $row['state'], 'the SQL state of ' . $row['id']);
		pg_assert_same($row['state'], pg_order_refund_state($row), 'and the PHP one of the same row ' . $row['id']);
	}

	$old = pg_order_refund_state_sql(array());
	pg_assert_same(false, strpos($old, 'refund_status'), 'a schema without the column');
	pg_assert_same(false, strpos($old, 'orders.paid_at'), 'nor paid_at');
	pg_assert_same(false, strpos($old, 'order_refunds'), 'nor the refund rows');
	pg_assert_same('', $db->query('SELECT ' . $old . ' FROM orders WHERE id = 4')->fetchColumn(), 'nothing came back there');
}

function test_order_refund_state_pill_and_list_word()
{
	$labels = array('' => '', 'paid' => lang('Paid'), 'partly' => lang('Partially refunded'), 'refunded' => lang('Refunded'),
		'offline' => lang('Awaiting bank transfer'), 'not_received' => lang('No payment received'));
	$samples = _order_refund_state_samples();

	foreach (_order_refund_state_rows() as $id => $row) {
		$pill = pg_order_view_states($row, array(), '2026-12-25')['payment'];
		pg_assert_same($labels[$samples[$id][4]], ($pill === null) ? '' : $pill[0], 'the pill of ' . $id);
	}

	$db = _order_refund_state_db();
	if ($db === null) {
		return;
	}

	$word = pg_order_page_list_payment_word_sql(true, 'orders.erp_on_account', pg_order_refund_state_sql(_order_refund_state_known()), '(1 = 0)',
		pg_order_list_quick_sql('awaiting_payment', '2026-12-25', true, true, false, false, false, true), '', '', '', pg_order_gift_card_redeemed_sql());
	foreach ($db->query('SELECT id, ' . $word . ' AS word FROM orders') as $row) {
		pg_assert_same($samples[(int) $row['id']][4], $row['word'], 'the search word of ' . $row['id']);
	}
}

function test_order_refund_state_my_account_words()
{
	$rows = _order_refund_state_rows();
	$words = array('' => '', 'partly' => lang('Partially refunded'), 'refunded' => lang('Refunded'));

	foreach (_order_refund_state_samples() as $id => $sample) {
		if ($id !== 15) {
			pg_assert_same($words[$sample[3]], pg_order_page_refund_words($rows[$id]), 'the words of ' . $id);
		}
	}

	pg_assert_same(lang('Refund in progress'), pg_order_page_refund_words($rows[15]), 'a refund still to make comes first');

	$html = pg_order_page_state_html($rows[9]);
	pg_assert_contains('<strong>' . lang('Refunded') . '</strong>', $html, 'the notice says it');
	pg_assert_same(false, strpos($html, lang('Total Refunded')), 'and names no payment money, for none came back');
	pg_assert_same(lang('Partially refunded'), pg_sw_entity_refund_words('partly'), 'the designed order page');
}

function test_order_refund_state_form_fee()
{
	$db = _order_refund_state_db();
	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$orders = _order_refund_state_rows();
	$samples = _order_refund_state_samples();
	foreach ($db->query('SELECT id, ' . pg_form_payment_ended_sql('forms') . ' AS ended, ' . pg_form_payment_taken_back_sql('forms') . ' AS taken_back, ' . pg_form_payment_stands_sql('forms') . ' AS stands, paid_at FROM forms') as $row) {
		$id = (int) $row['id'];
		$want = ($samples[$id][3] === 'refunded') ? 'refunded' : (($orders[$id]['status'] === 'cancelled') ? 'cancelled' : (empty($orders[$id]['paid_at']) ? 'taken_back' : ''));
		pg_assert_same($want, $row['ended'], 'the fee of ' . $id);
		pg_assert_same((intval($row['paid_at']) > 0) && ($want === '') ? 1 : 0, intval($row['stands']), 'the short form of the rule says the same of ' . $id);
		pg_assert_same(empty($orders[$id]['paid_at']) ? 1 : 0, intval($row['taken_back']), 'its payment is there, or not: ' . $id);
	}
}

/** What a record's fee reads as, by the rule every screen asks. */
function _order_refund_state_fee($db, $form_id)
{
	$row = $db->query('SELECT order_id, paid_at, ' . pg_form_payment_ended_sql('forms') . ' AS fee_ended, ' . pg_form_payment_unpaid_where('forms') . ' AS unpaid, ' . pg_form_payment_stands_sql('forms') . ' AS stands FROM forms WHERE id = ' . $form_id)->fetch(PDO::FETCH_ASSOC);
	$state = pg_form_payment_state($row);

	pg_assert_same($state === 'unpaid' ? 1 : 0, (int) $row['unpaid'], 'the Unpaid filter keeps what reads Unpaid');

	pg_assert_same($state === 'paid' ? 1 : 0, (int) $row['stands'], 'get_file.php reads it Paid when the screens do');

	return $state;
}

// One fee through its life. The record's paid_at stays from the first payment.
function test_order_refund_state_form_fee_taken_back()
{
	$db = _order_refund_state_db();
	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$order = function ($columns) use ($db) {
		$db->exec('UPDATE orders SET ' . $columns . ' WHERE id = 12');
	};

	$order('paid_at = 0');
	$db->exec('UPDATE forms SET paid_at = 0 WHERE id = 12');
	pg_assert_same('unpaid', _order_refund_state_fee($db, 12), 'never paid');

	$order('paid_at = 1790000000');
	$db->exec('UPDATE forms SET paid_at = 1790000000 WHERE id = 12');
	pg_assert_same('paid', _order_refund_state_fee($db, 12), 'paid');

	$order('paid_at = 0');
	pg_assert_same('unpaid', _order_refund_state_fee($db, 12), 'taken back');

	$order('paid_at = 1790000500');
	pg_assert_same('paid', _order_refund_state_fee($db, 12), 'paid again');

	$order('refunded_amount = 2500');
	pg_assert_same('paid', _order_refund_state_fee($db, 12), 'a part refunded');

	$order('refunded_amount = 10000');
	pg_assert_same('refunded', _order_refund_state_fee($db, 12), 'refunded in full');

	$order("refunded_amount = 0, paid_at = 0, status = 'cancelled'");
	pg_assert_same('cancelled', _order_refund_state_fee($db, 12), 'taken back, then cancelled');

	$order("total = 0, status = 'complete'");
	pg_assert_same('paid', _order_refund_state_fee($db, 12), 'nothing to pay: settled without a payment');

	// Deleted: the record goes by what was kept of the order, else by its paid_at.
	$db->exec('DELETE FROM orders WHERE id = 12');
	pg_assert_same('paid', _order_refund_state_fee($db, 12), 'a paid order deleted');

	foreach (array('taken_back' => 'unpaid', 'refunded' => 'refunded', 'cancelled' => 'cancelled') as $kept => $state) {
		$db->exec('DELETE FROM config_text');
		$db->exec("INSERT INTO config_text VALUES ('form_fee_ended_12', '" . $kept . "')");
		pg_assert_same($state, _order_refund_state_fee($db, 12), 'deleted once ' . $kept);
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/delete_order.php');
	$kept = strpos($source, "pg_config_text_save('form_fee_ended_' . (int) \$order['id'], \$fee_ended)");
	pg_assert_true(($kept !== false) && ($kept < strpos($source, 'DELETE FROM orders WHERE')), 'read while the order is there');
}

function test_order_refund_state_commission_badge()
{
	$badge = function ($redeemed, $owed, $refunded) {
		return pg_commission_list_refunded_badge(array('order_status' => 'complete', 'order_total' => 10000, 'order_refunded' => $refunded,
			'gift_card_redeemed' => $redeemed, 'gift_card_owed' => $owed));
	};

	pg_assert_same('', $badge(5000, 5000, 0));
	pg_assert_contains(lang('Partly refunded order'), $badge(5000, 5000, 10000), 'the cards\' part is still out');
	pg_assert_contains(lang('Partly refunded order'), $badge(5000, 0, 0), 'only the cards\' part came back');
	pg_assert_contains('>' . lang('Refunded order') . '<', $badge(5000, 0, 10000));
}
