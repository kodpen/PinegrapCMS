<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the storefront API orders paid on iyzico's own page whose shopper
 * never comes back (includes/fn/storefront_payment_unattended.php): when
 * iyzico is asked, what each answer makes of the order, and that it is
 * completed once. iyzico is played here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/storefront_payment_unattended.php');

function storefront_unattended_row($id, $age, $changes = array())
{
	return $changes + array('id' => (string) $id, 'order_id' => (string) ($id + 400), 'conversation_id' => 'token-' . $id, 'transaction_id' => 'iyzico-page-token-' . $id, 'age' => (string) $age);
}

// A run with everything around it played. $says is what iyzico answers to the
// look and to the question that acts. Gives the steps, the orders placed and
// what the run keeps.
function storefront_unattended_run(array $waiting, array $says, $asked = '', array $io = array())
{
	$steps = array();
	$kept = $asked;
	$note = function ($step) use (&$steps) {
		return function () use (&$steps, $step) {
			$steps[] = $step;

			return true;
		};
	};
	$orders = array();

	foreach ($waiting as $row) {
		$orders[$row['order_id']] = array('id' => $row['order_id'], 'status' => 'incomplete', 'transaction_id' => $row['transaction_id'], 'total' => '12345', 'order_number' => '0');
	}

	$placed = pg_storefront_payments_run($waiting, $io + array(
		'lock'     => function ($id) use (&$steps) { $steps[] = 'lock ' . $id; return true; },
		'unlock'   => $note('unlock'),
		'order'    => function ($id) use (&$orders) { return $orders[$id]; },
		'asked'    => function () use (&$kept) { return $kept; },
		'note'     => function ($text) use (&$steps, &$kept) { $steps[] = 'note'; $kept = $text; },
		'clock'    => function () { return 1000; },
		'look'     => function ($driver, $order, $total) use (&$steps, $says) {
			$steps[] = 'look ' . $driver . ' ' . $total;

			return pg_payment_answer('look', $says[0]);
		},
		'ask'      => function ($driver, $order, $total) use (&$steps, $says) {
			$steps[] = 'ask ' . $driver . ' ' . $total;

			return pg_payment_answer('earlier', $says[1]);
		},
		'complete' => function ($order, $answer) use (&$steps, &$orders) {
			$steps[] = 'complete ' . $answer['transaction_id'];
			$orders[$order['id']]['status'] = 'complete';

			return array('status' => 'completed');
		},
		'record'   => $note('record'),
		'fee'      => $note('fee'),
		'log'      => $note('log'),
		'alert'    => $note('alert'),
		'unhold'   => $note('release'),
		'unsure'   => $note('kept'),
		'forget'   => $note('forget'),
	));

	return array($steps, $placed, $kept);
}

const STOREFRONT_UNATTENDED_PAID = array('success' => true, 'status' => 'paid', 'transaction_id' => '24680', 'amount' => 12345);
const STOREFRONT_UNATTENDED_NONE = array('success' => true, 'status' => 'none');
const STOREFRONT_UNATTENDED_UNCLEAR = array('success' => false, 'unclear' => true, 'error' => 'x', 'log' => array('no answer'));

/* ---------------------------------------------------------------------------
   When it is asked
   --------------------------------------------------------------------------- */

function test_storefront_unattended_steps_grow_and_end()
{
	foreach (array(0 => 0, 299 => 0, 300 => 1, 899 => 1, 900 => 2, 2160 => 3, 86399 => 7, 86400 => 8, 2000000 => 8) as $age => $step) {
		pg_assert_same($step, pg_storefront_payment_step($age), (string) $age);
	}

	$steps = PG_STOREFRONT_PAYMENT_STEPS;
	pg_assert_true($steps[1] < pg_payment_iyzico_open_seconds() && $steps[2] > pg_payment_iyzico_open_seconds(), 'the third falls after the page closed');
}

function test_storefront_unattended_due_payments()
{
	$ids = function ($waiting, $asked) {
		return array_column(pg_storefront_payments_due($waiting, $asked), 'step', 'id');
	};

	pg_assert_same(array(), $ids(array(storefront_unattended_row(1, 200)), array()), 'just started');
	pg_assert_same(array(), $ids(array(storefront_unattended_row(1, 1000)), array(1 => 2)), 'asked at this step');
	pg_assert_same(array('1' => 3), $ids(array(storefront_unattended_row(1, 2200)), array(1 => 2)));
	pg_assert_same(array(), $ids(array(storefront_unattended_row(1, 900000)), array(1 => 8)), 'no question after the last');
	pg_assert_same(array('1' => 8), $ids(array(storefront_unattended_row(1, 900000)), array()), 'missed steps take one question');
	pg_assert_same(array(), $ids(array(storefront_unattended_row(1, 2200, array('transaction_id' => 'iyzico-page-newer'))), array()), 'an earlier page of the order');
	pg_assert_same(array(2, 3, 1), array_keys($ids(array(storefront_unattended_row(1, 310), storefront_unattended_row(2, 2100), storefront_unattended_row(3, 3000)), array())), 'the longest overdue first');
}

function test_storefront_unattended_run_is_bounded()
{
	$waiting = array();

	for ($id = 1; $id <= 12; $id++) {
		$waiting[] = storefront_unattended_row($id, 3000);
	}

	list($steps, , $kept) = storefront_unattended_run($waiting, array(STOREFRONT_UNATTENDED_UNCLEAR, STOREFRONT_UNATTENDED_UNCLEAR));
	pg_assert_same(PG_STOREFRONT_PAYMENT_A_RUN, count(array_keys($steps, 'look pay_with_iyzico 12345', true)));
	pg_assert_same(array(1, 2, 3, 4, 5), array_keys(json_decode($kept, true)));

	// The next run goes on with the others; one that no longer waits is forgotten.
	list(, , $kept) = storefront_unattended_run(array_slice($waiting, 2), array(STOREFRONT_UNATTENDED_UNCLEAR, STOREFRONT_UNATTENDED_UNCLEAR), $kept);
	pg_assert_same(array(3, 4, 5, 6, 7, 8, 9, 10), array_keys(json_decode($kept, true)));

	// A slow iyzico ends the run.
	$now = 0;
	list($steps) = storefront_unattended_run($waiting, array(STOREFRONT_UNATTENDED_UNCLEAR, STOREFRONT_UNATTENDED_UNCLEAR), '', array('clock' => function () use (&$now) { return $now += 11; }));
	pg_assert_same(1, count(array_keys($steps, 'look pay_with_iyzico 12345', true)));
}

function test_storefront_unattended_nothing_due_writes_nothing()
{
	list($steps, $placed) = storefront_unattended_run(array(storefront_unattended_row(1, 100)), array(STOREFRONT_UNATTENDED_PAID, STOREFRONT_UNATTENDED_PAID));
	pg_assert_same(array(array(), 0), array($steps, $placed));
}

/* ---------------------------------------------------------------------------
   What the answer makes of the order
   --------------------------------------------------------------------------- */

function test_storefront_unattended_paid_completes_the_order()
{
	foreach (array(300, 2200, 90000) as $age) {
		list($steps, $placed) = storefront_unattended_run(array(storefront_unattended_row(1, $age)), array(STOREFRONT_UNATTENDED_PAID, STOREFRONT_UNATTENDED_PAID));
		pg_assert_same(array('lock 401', 'note', 'look pay_with_iyzico 12345', 'ask pay_with_iyzico 12345', 'complete 24680', 'record', 'fee', 'unlock'), $steps, (string) $age);
		pg_assert_same(1, $placed);
	}
}

function test_storefront_unattended_open_page_is_only_read()
{
	// A card refused on the page can be tried again there.
	foreach (array(STOREFRONT_UNATTENDED_NONE, array('success' => true, 'status' => 'waiting')) as $says) {
		list($steps, $placed) = storefront_unattended_run(array(storefront_unattended_row(1, 1000)), array($says, STOREFRONT_UNATTENDED_NONE));
		pg_assert_same(array('lock 401', 'note', 'look pay_with_iyzico 12345', 'unlock'), $steps);
		pg_assert_same(0, $placed);
	}
}

function test_storefront_unattended_unpaid_page_opens_the_cart()
{
	list($steps, $placed) = storefront_unattended_run(array(storefront_unattended_row(1, 2200)), array(STOREFRONT_UNATTENDED_NONE, STOREFRONT_UNATTENDED_NONE));
	pg_assert_same(array('lock 401', 'note', 'look pay_with_iyzico 12345', 'ask pay_with_iyzico 12345', 'release', 'forget', 'unlock'), $steps);
	pg_assert_same(0, $placed);
}

function test_storefront_unattended_no_answer_frees_nothing()
{
	$unclear = array(STOREFRONT_UNATTENDED_UNCLEAR, STOREFRONT_UNATTENDED_UNCLEAR);
	list($steps) = storefront_unattended_run(array(storefront_unattended_row(1, 2200)), $unclear);
	pg_assert_same(array('lock 401', 'note', 'look pay_with_iyzico 12345', 'unlock'), $steps);

	list($steps) = storefront_unattended_run(array(storefront_unattended_row(1, 86400)), $unclear, '{"1":7}');
	pg_assert_same(array('lock 401', 'note', 'look pay_with_iyzico 12345', 'log', 'alert', 'kept', 'unlock'), $steps, 'the staff are told when the questions end');
}

/* ---------------------------------------------------------------------------
   With the shopper at the same moment
   --------------------------------------------------------------------------- */

function test_storefront_unattended_leaves_an_order_somebody_settles()
{
	list($steps, , $kept) = storefront_unattended_run(array(storefront_unattended_row(1, 2200)), array(STOREFRONT_UNATTENDED_PAID, STOREFRONT_UNATTENDED_PAID), '{"1":2}', array('lock' => function () { return false; }));
	pg_assert_same(array(array(), '{"1":2}'), array($steps, $kept), 'asked again by the next run');

	// The return completed it, or started another payment, before the lock.
	foreach (array(array('status' => 'complete'), array('transaction_id' => 'iyzico-page-newer'), null) as $now) {
		list($steps, $placed) = storefront_unattended_run(array(storefront_unattended_row(1, 2200)), array(STOREFRONT_UNATTENDED_PAID, STOREFRONT_UNATTENDED_PAID), '', array('order' => function () use ($now) {
			return ($now === null) ? null : $now + array('id' => '401', 'status' => 'incomplete', 'transaction_id' => 'iyzico-page-token-1', 'total' => '12345');
		}));
		pg_assert_same(array(array('lock 401', 'note', 'unlock'), 0), array($steps, $placed));
	}
}

function test_storefront_unattended_unlocks_after_an_error()
{
	$unlocked = 0;
	$thrown = false;

	try {
		storefront_unattended_run(array(storefront_unattended_row(1, 2200)), array(array(), array()), '', array(
			'look'   => function () { throw new Exception('x'); },
			'unlock' => function () use (&$unlocked) { $unlocked++; },
		));
	} catch (Exception $exception) {
		$thrown = true;
	}

	pg_assert_same(array(true, 1), array($thrown, $unlocked));
}

function test_storefront_unattended_job_loads_it_only_when_one_waits()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	$part = substr($job, (int) strpos($job, "pg_job_part('storefront_payments');"));
	$part = substr($part, 0, (int) strpos($part, 'pg_job_part_failed('));

	pg_assert_true(strpos($part, 'if (is_array($storefront_payments) && $storefront_payments)') < strpos($part, 'require_once('));
	pg_assert_same(1, substr_count($part, 'db_items('));
	pg_assert_contains("orders.checkout_page_id = 0", $part);
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'storefront_payment_unattended'));
}
