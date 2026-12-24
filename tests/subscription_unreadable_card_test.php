<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the renewal of a subscription whose stored card this site's
 * encryption key does not open (includes/fn/subscription_renewal.php): the
 * row waits as it is, the customer is told nothing, the staff get one
 * alert, the rows behind the waiting ones are still charged, and a waiting
 * row is charged once the key is back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function unreadable_card_test_row($id, $card_ref, array $over = array())
{
	return array_merge(array(
		'id' => (string) $id, 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'stripe', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'retry_count' => '0', 'card_last4' => '4242',
		'card_ref' => $card_ref, 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2027), 'cancelled_at' => '0', 'ended_at' => '0',
	), $over);
}

// An older value: AES-256-CBC without a tag, "<ciphertext>:<iv>".
function unreadable_card_test_old($plain, $key)
{
	$iv = str_repeat('i', 16);

	return base64_encode(openssl_encrypt($plain, 'aes-256-cbc', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv)) . ':' . base64_encode($iv);
}

// Stand-ins for the database and the payment service: the stored rows by id,
// the site's key, and what each step was called with.
function unreadable_card_test_io(array &$rows, array &$calls, &$key, $answer)
{
	return array(
		'lock' => function ($id, $wait = 0) {
			return true;
		},
		'unlock' => function ($id) use (&$calls) {
			$calls[] = array('unlock', $id);
		},
		'read' => function ($id) use (&$rows) {
			return $rows[$id];
		},
		'due' => function ($now, $after_at, $after_id, $count) use (&$rows) {
			$due = array_filter($rows, function ($row) use ($now, $after_at, $after_id) {
				$at = (int) $row['next_charge_at'];

				return pg_subscription_renewal_is_due($row, $now)
					&& (($at > $after_at) || (($at === $after_at) && ((int) $row['id'] > $after_id)));
			});
			usort($due, function ($a, $b) {
				return array((int) $a['next_charge_at'], (int) $a['id']) <=> array((int) $b['next_charge_at'], (int) $b['id']);
			});

			return array_slice($due, 0, $count);
		},
		'unreadable' => function ($stored) use (&$key) {
			return pg_subscription_renewal_card_unreadable($stored, $key);
		},
		'first_order' => function ($row) {
			return array(
				'order' => array('id' => '501', 'billing_email_address' => 'a@example.com'),
				'item'  => array('id' => '9001', 'ship_to_id' => '0', 'product_id' => '44', 'product_name' => 'Box', 'quantity' => '1', 'price' => '14990'),
			);
		},
		'charge' => function ($driver, $driver_row) use (&$calls, $answer) {
			$calls[] = array('charge', (int) $driver_row['id']);

			return $answer;
		},
		'seal' => function ($token) {
			return 'sealed:' . $token;
		},
		'save' => function ($row, $plan) use (&$rows, &$calls) {
			$calls[] = array('save', (int) $row['id']);
			$rows[$row['id']] = array_merge($rows[$row['id']], $plan['fields'], ($plan['status'] !== '') ? array('status' => $plan['status']) : array());

			return true;
		},
		'write_order' => function () {
			return 880;
		},
		'log' => function ($message) use (&$calls) {
			$calls[] = array('log', $message);
		},
		'event' => function ($id, $kind) use (&$calls) {
			$calls[] = array('event', $kind);

			return 900;
		},
		'mail' => function ($id, $event_id, $event) use (&$calls) {
			$calls[] = array('mail', $event);
		},
	);
}

function unreadable_card_test_ids(array $calls, $name)
{
	$ids = array();

	foreach ($calls as $call) {
		if ($call[0] === $name) {
			$ids[] = $call[1];
		}
	}

	return $ids;
}

function test_unreadable_card_is_told_by_its_seal()
{
	$sealed = pg_sealed_value_seal('cus_1|pm_2', 'key-a');

	pg_assert_false(pg_subscription_renewal_card_unreadable($sealed, 'key-a'), 'the site\'s own key');
	pg_assert_true(pg_subscription_renewal_card_unreadable($sealed, 'key-b'), 'the tag does not hold');
	pg_assert_true(pg_subscription_renewal_card_unreadable($sealed, ''), 'no key at all');
	pg_assert_true(pg_subscription_renewal_card_unreadable($sealed), 'the site\'s key when none is given: the runner has none');

	pg_assert_false(pg_subscription_renewal_card_unreadable('', 'key-b'), 'no stored card is not a sealed one');
	pg_assert_false(pg_subscription_renewal_card_unreadable(null, 'key-b'));
	pg_assert_false(pg_subscription_renewal_card_unreadable('cus_1|pm_2', 'key-b'), 'a plain token has no seal');

	$old = unreadable_card_test_old('cus_1|pm_2', 'key-a');
	pg_assert_false(pg_subscription_renewal_card_unreadable($old, 'key-a'), 'an older value opens with its key');

	// The older form has no tag: a wrong key gives nothing, or, now and
	// then, meaningless bytes, which are taken for a card.
	$garbage = null;
	$nothing = null;

	for ($i = 0; ($i < 20000) && (($garbage === null) || ($nothing === null)); $i++) {
		if (pg_ssl_keys_open(explode(':', $old)[0], explode(':', $old)[1], 'other-' . $i) === null) {
			$nothing = 'other-' . $i;
		} else {
			$garbage = 'other-' . $i;
		}
	}

	pg_assert_true(pg_subscription_renewal_card_unreadable($old, $nothing), 'an older value that does not open');
	pg_assert_false(pg_subscription_renewal_card_unreadable($old, $garbage), 'an older value that opens to other bytes');
}

function test_unreadable_card_leaves_the_renewal_as_it_is()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$sealed = pg_sealed_value_seal('cus_1|pm_2', 'key-a');
	$refused = array('success' => false, 'status' => 'failed', 'error' => 'The subscription has no stored card.');

	foreach (array(array(), array('status' => 'past_due', 'retry_count' => '3')) as $over) {
		$rows = array(7 => unreadable_card_test_row(7, $sealed, $over));
		$before = $rows;
		$calls = array();
		$key = 'key-b';

		// Past the whole 1/3/7 ladder.
		for ($day = 0; $day < 15; $day++) {
			pg_assert_same('waiting', pg_subscription_renewal_run_row(7, $now + $day * 86400, unreadable_card_test_io($rows, $calls, $key, $refused)));
		}

		pg_assert_same($before, $rows, 'status, tries and date stay');
		pg_assert_same(array_fill(0, 15, array('unlock', 7)), $calls, 'no charge, save, event or mail; the lock is let go');
	}
}

function test_unreadable_card_waits_also_without_its_first_order()
{
	$rows = array(7 => unreadable_card_test_row(7, pg_sealed_value_seal('cus_1|pm_2', 'key-a')));
	$calls = array();
	$key = 'key-b';
	$io = unreadable_card_test_io($rows, $calls, $key, array());
	$io['first_order'] = function () {
		return null;
	};

	pg_assert_same('waiting', pg_subscription_renewal_run_row(7, mktime(10, 0, 0, 4, 1, 2027), $io));
	pg_assert_same(array(array('unlock', 7)), $calls);
}

function test_unreadable_card_goes_on_when_the_key_is_back()
{
	$now = mktime(10, 0, 0, 4, 20, 2027);
	$rows = array(7 => unreadable_card_test_row(7, pg_sealed_value_seal('cus_1|pm_2', 'key-a')));
	$calls = array();
	$key = 'key-b';
	$io = unreadable_card_test_io($rows, $calls, $key, array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 17688));

	pg_assert_same(1, pg_subscription_renewals_charge_due($now, 200, $io)['waiting']);
	pg_assert_same(array(), unreadable_card_test_ids($calls, 'charge'));

	$key = 'key-a';
	$counts = pg_subscription_renewals_charge_due($now + 86400, 200, $io);

	pg_assert_same(0, $counts['waiting']);
	pg_assert_same(1, $counts['paid'], 'charged once, at the next run');
	pg_assert_same(array('renewed'), unreadable_card_test_ids($calls, 'event'));
	pg_assert_same('active', $rows[7]['status']);
	pg_assert_true((int) $rows[7]['next_charge_at'] > $now + 86400);
}

function test_unreadable_cards_do_not_hold_up_the_rows_behind_them()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$lost = pg_sealed_value_seal('cus_1|pm_2', 'key-a');
	$own = pg_sealed_value_seal('cus_1|pm_3', 'key-b');
	$rows = array();

	// More than a batch and more than the run's limit, all due first.
	for ($id = 1; $id <= 60; $id++) {
		$rows[$id] = unreadable_card_test_row($id, $lost);
	}

	for ($id = 61; $id <= 63; $id++) {
		$rows[$id] = unreadable_card_test_row($id, $own, array('next_charge_at' => (string) mktime(11, 0, 0, 3, 31, 2027)));
	}

	$rows[64] = unreadable_card_test_row(64, $lost, array('next_charge_at' => (string) mktime(12, 0, 0, 3, 31, 2027)));

	$calls = array();
	$key = 'key-b';
	$io = unreadable_card_test_io($rows, $calls, $key, array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 17688));
	$counts = pg_subscription_renewals_charge_due($now, 2, $io);

	pg_assert_same(array(61, 62), unreadable_card_test_ids($calls, 'charge'), 'the limit counts what was charged');
	pg_assert_same(61, $counts['waiting'], 'every waiting row is counted, past the limit too');
	pg_assert_same(2, $counts['paid']);
}

function test_unreadable_card_gets_no_price_notice_while_it_waits()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$found = unreadable_card_test_row(7, pg_sealed_value_seal('cus_1|pm_2', 'key-a'), array(
		'price' => '14990', 'quantity' => '1', 'tax_total' => '2698', 'recurring_start_date' => '', 'product_price' => '19990', 'notice_amount' => null,
	));
	$rows = array(7 => $found);
	$calls = array();
	$key = 'key-b';
	$io = unreadable_card_test_io($rows, $calls, $key, array());
	$io['notice_read'] = function ($id) use (&$rows) {
		return $rows[$id];
	};

	pg_assert_same('nothing', pg_subscription_price_notice_run_row($found, $now, $io));
	pg_assert_same(array(), $calls);

	$key = 'key-a';
	pg_assert_same('noticed', pg_subscription_price_notice_run_row($found, $now, $io), 'told once the key is back');
	pg_assert_contains('s.card_ref', pg_subscription_price_notice_sql(), 'the run reads the card');
}

function test_unreadable_cards_alert()
{
	$codes = pg_ops_alert_codes();

	pg_assert_true(isset($codes['renewals_waiting']));
	pg_assert_same('view_subscriptions.php', $codes['renewals_waiting']['url']);
	pg_assert_same(7 * 86400, pg_ops_alert_window('renewals_waiting'), 'the daily job does not repeat it at each run');

	$detail = pg_subscription_renewals_waiting_line(61);
	pg_assert_contains('61', $detail);
	pg_assert_same($detail, pg_ops_alert_clean_detail($detail), 'fits the alert, nothing cut');

	$turkish = json_decode((string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/local/tr/s.json'), true);
	$key = array_values(array_filter(array_keys($turkish), function ($text) {
		return strpos($text, 'Subscriptions waiting for their renewal: {var:1}. This site\'s encryption key') === 0;
	}));
	pg_assert_same(1, count($key));
	pg_assert_true(mb_strlen(str_replace('{var:1}', '12345', $turkish[$key[0]]), 'UTF-8') <= 250, 'the Turkish fits too');

	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/subscription_renewal.php');
	pg_assert_contains("pg_ops_alert('renewals_waiting', ", $source);
}

function test_unreadable_cards_due_query_walks_past_the_rows_read()
{
	$sql = pg_subscription_renewal_due_sql();

	pg_assert_same(5, substr_count($sql, '?'), 'now, the last row\'s date twice and id, how many');
	pg_assert_contains('card_ref', $sql);
	pg_assert_contains('(next_charge_at > ?) OR ((next_charge_at = ?) AND (id > ?))', $sql);
}
