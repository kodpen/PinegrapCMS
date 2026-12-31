<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account a form or an order opens on a site set not to say whether an
 * address has an account (includes/fn/account_opening.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');

function test_account_opening_note_names_no_address()
{
	$note = pg_account_opening_note();

	pg_assert_same(true, pg_account_opening_one_answer($note));
	pg_assert_same(array('kiosk', 'one_answer', 'asked'), array_keys($note), 'nothing about the address or its account');
	pg_assert_same(false, pg_account_opening_one_answer(array('email_address' => 'a@example.com', 'user_id' => 4, 'kiosk' => true)));
	pg_assert_same(false, pg_account_opening_one_answer(null));
}

// What a visitor gets (tests/helpers/account_opening_run.php).
function _account_opening_run(array $case)
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/account_opening_run.php') . ' ' . escapeshellarg(base64_encode((string) json_encode($case))));
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), substr($out, 0, 400));

	return $answer;
}

function _account_opening_sentence()
{
	return 'If we opened an account for your e-mail address, the link to set your password is in a separate e-mail to that address.';
}

// Message, next page, session, sign-in, cookies and the sender's copy.
function test_account_opening_form_answers_every_address_alike()
{
	foreach (array(array(), array('next' => 4), array('next' => 4, 'next_open' => false), array('kiosk' => true), array('user_email' => 'other@example.com')) as $case) {
		$none = _account_opening_run($case + array('address' => 'none'));
		pg_assert_same(9, $none['made'], 'the account is opened');
		pg_assert_same(1, count($none['mails']), 'its link goes by an e-mail of its own');
		pg_assert_same(null, $none['record'], 'the record names no account');
		pg_assert_same(array(array(8 => 0)), $none['kept'], 'its link is tied to the record');
		pg_assert_same('a@example.com', $none['mails'][0][0]);
		pg_assert_contains('/set-password?k=', $none['mails'][0][2]);
		pg_assert_same(0, $none['seen']['sign_ins'] + $none['seen']['cookies'], 'nobody is signed in');
		pg_assert_same('<p>' . _account_opening_sentence() . '</p>', $none['seen']['drawn']['message']);
		pg_assert_contains(_account_opening_sentence(), $none['seen']['drawn']['page']);
		pg_assert_contains(_account_opening_sentence(), $none['seen']['drawn']['copy']);
		pg_assert_same('', $none['seen']['drawn']['watcher'], 'another reader is told nothing');
		pg_assert_same(false, $none['seen']['drawn']['page again'], 'told once');
		pg_assert_same(false, strpos(json_encode($none['seen']), 'a@example.com'), 'no address kept or drawn');

		foreach (array('known', 'unproven', 'blocked', 'held') as $address) {
			$other = _account_opening_run($case + array('address' => $address));
			pg_assert_same($none['seen'], $other['seen'], $address . ' ' . json_encode($case));
			pg_assert_same(array(null, array()), array($other['record'], $other['kept']));
			pg_assert_same(0, $other['made']);
			pg_assert_same(array(), $other['mails']);
		}
	}

	pg_assert_same(1, _account_opening_run(array('address' => 'known'))['told_known'], 'a known address is still told by e-mail');
}

// A next page for those who signed in gives way to the form's message.
function test_account_opening_form_next_page()
{
	pg_assert_same('Location: https://shop.example.com/thank-you', _account_opening_run(array('next' => 4))['seen']['location']);
	pg_assert_same('Location: /form?3_confirmation=true', _account_opening_run(array('next' => 4, 'next_open' => false))['seen']['location']);
	pg_assert_same('Location: https://shop.example.com/thank-you', _account_opening_run(array('next' => 4, 'next_open' => false, 'asks' => 0))['seen']['location'], 'a form that opens no accounts');
}

function test_account_opening_form_that_changes_nothing()
{
	$off = _account_opening_run(array('hidden' => false));
	pg_assert_same(1, $off['seen']['sign_ins'], 'the setting is off: signed in');
	pg_assert_same(array(9, array()), array($off['record'], $off['kept']), 'and the record is the new account\'s');
	pg_assert_same('a@example.com', $off['seen']['session']['software']['custom_form_auto_registration'][8]['email_address']);
	pg_assert_same(false, strpos(json_encode($off), 'If we opened'), 'and no new sentence');

	$kiosk = _account_opening_run(array('hidden' => false, 'kiosk' => true));
	pg_assert_same(0, $kiosk['seen']['sign_ins']);
	pg_assert_contains('is in the e-mail we sent you.', $kiosk['seen']['drawn']['message']);

	$staff = _account_opening_run(array('staff' => true));
	pg_assert_contains('a@example.com', $staff['seen']['drawn']['page'], 'staff go on seeing the account');

	$own = _account_opening_run(array('user_email' => 'a@example.com', 'address' => 'known'));
	pg_assert_same('', $own['seen']['drawn']['page'], 'the visitor\'s own account');
	pg_assert_same('', _account_opening_run(array('asks' => 0))['seen']['drawn']['page'], 'a form that opens no accounts');
}

function test_account_opening_checkout_answers_every_address_alike()
{
	foreach (array(array(), array('kiosk' => true), array('asks' => 0)) as $case) {
		$none = _account_opening_run($case + array('door' => 'order', 'address' => 'none'));
		$asked = !isset($case['asks']);
		pg_assert_same($asked ? 9 : 0, $none['made']);
		pg_assert_same($asked ? 1 : 0, count($none['mails']), 'the link goes by an e-mail of its own');
		pg_assert_same(0, $none['seen']['sign_ins'] + $none['seen']['cookies'], 'nobody is signed in');
		pg_assert_same($asked, strpos($none['seen']['drawn']['page'], _account_opening_sentence()) !== false);
		pg_assert_same($asked, strpos($none['seen']['drawn']['customer'], _account_opening_sentence()) !== false);
		pg_assert_same($asked, strpos($none['seen']['drawn']['store'], 'a@example.com') !== false, 'the store\'s copy names a new account');
		pg_assert_same(array(true, false, true), array($none['seen']['drawn']['customer same'], $none['seen']['drawn']['store same'], $none['seen']['drawn']['page same']));

		foreach (array('known' => 5, 'unproven' => '', 'blocked' => '') as $address => $user_id) {
			$other = _account_opening_run($case + array('door' => 'order', 'address' => $address));
			pg_assert_same($asked ? $user_id : '', $other['seen']['drawn']['order account'], 'the order goes to whom it goes with the setting off');
			// What the store and the order alone hold.
			unset($none['seen']['drawn']['store'], $other['seen']['drawn']['store'], $none['seen']['drawn']['order account'], $other['seen']['drawn']['order account']);
			pg_assert_same($none['seen'], $other['seen'], $address . ' ' . json_encode($case));
			pg_assert_same(array(), $other['mails']);
		}
	}
}

// Member number, waiting access: in an e-mail of its own, one an order.
function test_account_opening_order_mail_says_what_the_receipt_leaves_out()
{
	$member = _account_opening_run(array('door' => 'order', 'address' => 'known', 'member' => 'M-44'));
	pg_assert_same(array(array('a@example.com', 'What you bought - Order Number 1001', "Order Number: 1001\n\nMember ID: M-44")), $member['mails']);

	$waits = _account_opening_run(array('door' => 'order', 'address' => 'unproven', 'waits' => true));
	pg_assert_contains('is not open yet', $waits['mails'][0][2]);

	$new = _account_opening_run(array('door' => 'order', 'member' => 'M-45'));
	pg_assert_same(1, count($new['mails']));
	pg_assert_contains('/set-password?k=', $new['mails'][0][2]);
	pg_assert_contains('M-45', $new['mails'][0][2]);
}

/**
 * The e-mail after a guest's order for a year, for an address whose account
 * nobody proved: the account's own days, and what the order's contact has.
 */
function _account_opening_member_mail($account_days, $bought_days)
{
	$day = function ($days) {
		return date('Y-m-d', strtotime('+' . $days . ' days'));
	};
	$out = (string) shell_exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __DIR__ . '/helpers/account_opening_member_mail_run.php', $day($account_days), $day($bought_days)))));
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), substr($out, 0, 400));

	return $answer;
}

function test_account_opening_order_mail_counts_the_bought_days_once()
{
	// The account's own membership ends after the bought year, and before a
	// second one: nothing waits, so the buyer reads the member number.
	$told = _account_opening_member_mail(490, 365);
	pg_assert_contains('Member ID: M-7', $told['body']);
	pg_assert_same(false, strpos($told['body'], 'is not open yet'));
	pg_assert_same(false, $told['page_waits']);
	pg_assert_same(0, $told['mails_without_address'], 'an order without an address writes to nobody');

	// The account's ends before the bought year: it waits, in both.
	$told = _account_opening_member_mail(100, 365);
	pg_assert_contains('is not open yet', $told['body']);
	pg_assert_same(true, $told['page_waits']);
	pg_assert_same(true, $told['receipt_waits']);
}

function test_account_opening_checkout_that_changes_nothing()
{
	$off = _account_opening_run(array('door' => 'order', 'hidden' => false));
	pg_assert_same(array(1, 1), array($off['seen']['sign_ins'], $off['seen']['cookies']));
	pg_assert_contains('/set-password?k=', $off['seen']['drawn']['customer']);
	pg_assert_same(array(), $off['mails'], 'the receipt carries the link');
	pg_assert_same(false, strpos(json_encode($off), 'If we opened'));

	$ghost = _account_opening_run(array('door' => 'order', 'staff' => true, 'ghost' => true));
	pg_assert_contains('a@example.com', $ghost['seen']['drawn']['page'], 'staff ordering for a customer');
}

// Every other door of the sentence: the designed order view, the layouts'
// messages, the payment service's message, the receipt's copies.
function test_account_opening_is_told_on_every_receipt()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');
	$told = array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(), 'contents' => array(),
		'bookings' => array(), 'events' => array(), 'return_url' => '', 'messages' => array(), 'account_told' => _account_opening_sentence());
	pg_assert_contains(_account_opening_sentence(), pg_order_view_told_html($told, '{"flag":"has_new_account"}'), 'also where the design places the account\'s own parts');
	pg_assert_same('', pg_order_view_told_html(array('account_told' => '') + $told, '{}'));
	pg_assert_same(array('new_account' => '<p>A &amp; B</p>'), pg_account_opening_messages('A & B'));
	pg_assert_same(array(), pg_account_opening_messages(''));

	$completion = pg_test_function_source('pg_order_complete_from_payment');
	pg_assert_contains('$one_answer = ($user_id <= 0) && pg_account_existence_hidden();', $completion, 'a guest\'s order only');
	pg_assert_contains("pg_account_opening_order_entry(\$registration['account'], \$asked)", $completion);

	$receipt = pg_test_function_source('pg_order_complete_receipt');
	pg_assert_contains('$apart = $has_account || $one_answer ||', $receipt, 'the store\'s copies apart for every address');
	pg_assert_contains("\$one_answer && (\$receipt_copy['audience'] === 'customer'))", $receipt, 'no button to the order');
}
