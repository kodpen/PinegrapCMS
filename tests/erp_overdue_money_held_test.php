<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the overdue reminder and the money that stands on the account
 * (includes/erp/notify.php): a customer whose payment had come in and was
 * matched to no invoice was still reminded of the invoices it covers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');

// An overdue document past its threshold, with what the digest would do. A
// rate other than 1: at 1, with foreign currencies off, a row is read as being
// in the base currency, which is not the pound here (erp_fx_money_currency()).
function erp_overdue_money_doc($id, $open, $phase = 'new', $currency = 'GBP', $account_id = 7)
{
	return array('id' => $id, 'account_id' => $account_id, 'title' => 'Harbour Books Ltd', 'currency' => $currency,
		'exchange_rate' => '1.25000000', 'open' => $open, 'open_base' => $open, 'phase' => $phase);
}

function erp_overdue_money_held_of($amounts, $account_id = 7)
{
	$held = array();
	foreach ($amounts as $code => $amount) {
		$held[$account_id][$code] = array('amount' => $amount, 'amount_base' => $amount);
	}

	return $held;
}

// phase => ids
function erp_overdue_money_ids($documents, $unallocated)
{
	return array_map(function ($rows) {
		return array_column($rows, 'id');
	}, erp_overdue_notify_sort($documents, $unallocated));
}

function test_erp_overdue_money_that_covers_the_overdue_stops_the_reminder()
{
	$documents = array(erp_overdue_money_doc(3, 5000, 'known'), erp_overdue_money_doc(2, 10000, 'second'), erp_overdue_money_doc(1, 20000));

	pg_assert_same(array('new' => array(), 'second' => array(), 'known' => array(), 'snoozed' => array(), 'covered' => array(3, 2, 1)),
		erp_overdue_money_ids($documents, erp_overdue_money_held_of(array('GBP' => 35000))), 'to the penny');
	pg_assert_same(array('new' => array(1), 'second' => array(2), 'known' => array(), 'snoozed' => array(), 'covered' => array(3)),
		erp_overdue_money_ids($documents, erp_overdue_money_held_of(array('GBP' => 34999))), 'a penny short: the two to be listed stay together');
	pg_assert_same(array(1), erp_overdue_money_ids($documents, array())['new'], 'nothing on the account');
}

function test_erp_overdue_money_counts_a_document_put_off()
{
	$documents = array(erp_overdue_money_doc(1, 20000, 'snoozed'), erp_overdue_money_doc(2, 20000));

	$sorted = erp_overdue_money_ids($documents, erp_overdue_money_held_of(array('GBP' => 20000)));
	pg_assert_same(array(2), $sorted['new'], 'the money covers the one put off, which fell due first');

	$sorted = erp_overdue_money_ids($documents, erp_overdue_money_held_of(array('GBP' => 40000)));
	pg_assert_same(array(2), $sorted['covered'], 'both covered');
	pg_assert_same(array(1), $sorted['snoozed'], 'one put off stays put off');
}

function test_erp_overdue_money_in_another_currency_covers_nothing()
{
	$documents = array(erp_overdue_money_doc(1, 20000), erp_overdue_money_doc(2, 10000, 'new', 'EUR'));
	$sorted = erp_overdue_notify_sort($documents, erp_overdue_money_held_of(array('EUR' => 30000)));

	pg_assert_same(array(1), array_column($sorted['new'], 'id'), 'pounds are still asked for');
	pg_assert_same(array(2), array_column($sorted['covered'], 'id'), 'euros are not');
	pg_assert_same(array('EUR' => 30000), $sorted['new'][0]['money_on_account'], 'staff are told of the euros');
	pg_assert_same(0, $sorted['new'][0]['money_held'], 'the customer is not');
}

function test_erp_overdue_money_of_one_account_is_not_anothers()
{
	$documents = array(erp_overdue_money_doc(1, 20000), erp_overdue_money_doc(2, 20000, 'new', 'GBP', 8), erp_overdue_money_doc(3, 20000, 'new', 'GBP', 0));
	$sorted = erp_overdue_money_ids($documents, erp_overdue_money_held_of(array('GBP' => 20000)));

	pg_assert_same(array(2, 3), $sorted['new']);
	pg_assert_same(array(1), $sorted['covered']);
}

// 150 held of 300 overdue: the customer reads both and what is left.
function test_erp_overdue_customer_reads_what_is_held_and_what_is_left()
{
	$sorted = erp_overdue_notify_sort(array(erp_overdue_money_doc(1, 20000), erp_overdue_money_doc(2, 10000)), erp_overdue_money_held_of(array('GBP' => 15000, 'EUR' => 900)));

	pg_assert_same(array(array('currency' => 'GBP', 'held' => 15000, 'own' => 0, 'left' => 15000)), erp_overdue_money_lines($sorted['new']));
	pg_assert_same(array(), erp_overdue_money_lines(erp_overdue_notify_sort(array(erp_overdue_money_doc(1, 20000)), array())['new']), 'nothing held, nothing said');
}

// Two documents of 100 and money for one and a half: set against the older.
function test_erp_overdue_money_is_set_against_the_oldest_first()
{
	$held = erp_overdue_money_held_of(array('GBP' => 15000));

	$sorted = erp_overdue_notify_sort(array(erp_overdue_money_doc(1, 10000), erp_overdue_money_doc(2, 10000)), $held);
	pg_assert_same(array(1 => 0, 2 => 5000), array_column($sorted['new'], 'money_left', 'id'), 'both are listed, half of the later one is left');
	pg_assert_same(5000, erp_overdue_money_lines($sorted['new'])[0]['left'], 'the list less the money');

	// The older one was announced before, so only the later one is listed.
	$sorted = erp_overdue_notify_sort(array(erp_overdue_money_doc(1, 10000, 'known'), erp_overdue_money_doc(2, 10000)), $held);
	pg_assert_same(array(array('currency' => 'GBP', 'held' => 15000, 'own' => 0, 'left' => 5000)), erp_overdue_money_lines($sorted['new']));

	// Only the older one would be listed, and the money pays it.
	$sorted = erp_overdue_money_ids(array(erp_overdue_money_doc(1, 10000), erp_overdue_money_doc(2, 10000, 'known')), $held);
	pg_assert_same(array(1), $sorted['covered'], 'nobody is asked for 0');
	pg_assert_same(array(2), $sorted['known']);
}

// The later document's order is paid, so the mail drops it and only the
// older one, which the money pays, would stay.
function test_erp_overdue_customer_is_not_asked_for_what_the_money_pays()
{
	$sorted = erp_overdue_notify_sort(array(erp_overdue_money_doc(1, 10000), erp_overdue_money_doc(2, 10000)), erp_overdue_money_held_of(array('GBP' => 15000)));

	pg_assert_same(array(), erp_overdue_money_owed(array($sorted['new'][0])));
	pg_assert_same(array(1, 2), array_column(erp_overdue_money_owed($sorted['new']), 'id'), 'with something left both stay listed');
}

function test_erp_overdue_digest_sums_the_money_once_an_account()
{
	$sorted = erp_overdue_notify_sort(array(erp_overdue_money_doc(1, 20000), erp_overdue_money_doc(2, 10000), erp_overdue_money_doc(3, 10000, 'new', 'GBP', 8)), erp_overdue_money_held_of(array('GBP' => 15000, 'EUR' => 900)));

	pg_assert_same(array(7 => array('title' => 'Harbour Books Ltd', 'money' => array('GBP' => 15000, 'EUR' => 900))), erp_overdue_money_accounts($sorted['new']));
}

// The card on the invoice says what the digest will do with it.
function test_erp_overdue_invoice_the_money_covers_is_not_said_to_be_announced()
{
	$covered = array('covered' => array(erp_overdue_money_doc(4, 10000)));

	pg_assert_same('covered', erp_overdue_phase_with_money('pending', 4, $covered));
	pg_assert_same('covered', erp_overdue_phase_with_money('pending_second', 4, $covered));
	pg_assert_same('pending', erp_overdue_phase_with_money('pending', 5, $covered), 'another document of the account');
	pg_assert_same('announced', erp_overdue_phase_with_money('announced', 4, $covered), 'nothing was ahead of it');
}
