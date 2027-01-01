<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that staff who change a form record's e-mail address say whether the
 * account that sent it keeps seeing it (includes/fn/record_sender.php): when
 * the choice is offered, which account the record goes to, what goes with the
 * account that leaves, and that a bulk edit and an import move nobody.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender.php');

// pg_record_sender_leave() and what it calls, with the database answered here.
// $GLOBALS['_sender']: address (the record's, stored), users (rows by id, with
// 'proven'), record (over the sample one), requests, followers, fee, ended
// (what ending the order answers), sql (what was written, in order), fails (a
// piece of the statement that fails).
function _record_sender_load()
{
	if (function_exists('PgRecordSender\\pg_record_sender_leave')) {
		return;
	}

	$source = '';

	foreach (array('pg_record_sender_account_of', 'pg_record_sender_target', 'pg_record_sender_effects', 'pg_record_sender_request_goes', 'pg_record_sender_leave', 'pg_record_sender_steps', 'pg_record_sender_fee_end', 'pg_record_sender_put_back') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	eval('namespace PgRecordSender;
		class db { public static $con = null; }
		function mysqli_affected_rows($con) { return $GLOBALS["_sender"]["affected"]; }
		function pg_proven_email_address($user_id, $email) {
			$row = $GLOBALS["_sender"]["users"][(int) $user_id] ?? null;
			return ($row && $row["proven"]) ? trim((string) $email) : "";
		}
		function pg_support_request_account_addresses($user_id) {
			$row = $GLOBALS["_sender"]["users"][(int) $user_id] ?? null;
			return $row ? array_merge($row["proven"] ? array($row["user_email"]) : array(), $row["earlier"] ?? array()) : null;
		}
		function pg_user_enabled_sql($alias = "") { return ""; }
		function pg_schema_has($table, $column = "") { return true; }
		function pg_form_payment_ready() { return true; }
		function pg_audit_ready() { return true; }
		function pg_audit($action, $type, $id, $before, $after, $label) { $GLOBALS["_sender"]["sql"][] = "audit " . $action . " " . $label; return true; }
		function pg_order_cancel_lock($id) { $GLOBALS["_sender"]["sql"][] = "lock " . $id; return $GLOBALS["_sender"]["fails"] !== "lock"; }
		function pg_order_cancel_unlock($id) { $GLOBALS["_sender"]["sql"][] = "unlock " . $id; }
		function pg_payment_order_lock($id) { return $GLOBALS["_sender"]["fails"] !== "payment"; }
		function pg_payment_order_unlock($id) {}
		function pg_record_sender($form_id) { return $GLOBALS["_sender"]["record"]; }
		function pg_record_sender_addresses($form_id) { return array(5 => $GLOBALS["_sender"]["address"]); }
		function pg_record_sender_fee($sender) { return $GLOBALS["_sender"]["fee"]; }
		function pg_record_sender_is_staff($sender) { return false; }
		function pg_record_likes_forget_own($record_id) { return true; }
		function pg_record_rich_text_given($form_id) { return true; }
		function pg_record_sender_follow($form_id, $page_id) { $GLOBALS["_sender"]["sql"][] = "follow"; return true; }
		function pg_form_fee_delete_one($order_id, $code, $ask) { $GLOBALS["_sender"]["sql"][] = "end " . $order_id; $GLOBALS["_sender"]["ask"] = $ask; return $GLOBALS["_sender"]["ended"]; }
		function log_activity($text, $user) { $GLOBALS["_sender"]["log"][] = array($text, $user); }
		function db_value($sql) { return "Repairs"; }
		function db_items($sql) {
			if (strpos($sql, "FROM ws_mail_conversations") !== false) { return $GLOBALS["_sender"]["requests"]; }
			if (strpos($sql, "FROM watchers") !== false) { $GLOBALS["_sender"]["watchers_sql"] = $sql; return $GLOBALS["_sender"]["followers"]; }
			return array_filter($GLOBALS["_sender"]["users"], function ($row) {
				return \pg_email_address_matches($row["user_email"], $GLOBALS["_sender"]["address"]);
			});
		}
		function db_item($sql) {
			preg_match("/user_id = \'(\d+)\'/", $sql, $id);
			return $GLOBALS["_sender"]["users"][(int) $id[1]];
		}
		function db_q($sql, $params = array()) {
			$line = trim($sql) . ($params ? " <" . implode("|", $params) . ">" : "");
			$GLOBALS["_sender"]["sql"][] = $line;
			$fails = $GLOBALS["_sender"]["fails"];
			return ($fails === "") || (strpos($line, $fails) !== 0);
		}
		' . $source);
}

function _record_sender_leave($address, array $record = array(), $sender_id = 7, $fails = '', array $more = array())
{
	_record_sender_load();
	$user = function ($id, $name, $email, $contact, $proven) {
		return array('user_id' => $id, 'user_username' => $name, 'user_email' => $email, 'user_contact' => $contact, 'proven' => $proven);
	};
	$GLOBALS['_sender'] = $more + array(
		'address'   => $address,
		'fails'     => $fails,
		'affected'  => 1,
		'sql'       => array(),
		'log'       => array(),
		'fee'       => null,
		'ended'     => null,
		'followers' => array(array('id' => '501', 'user_id' => '7', 'page_id' => '6', 'item_id' => '31', 'item_type' => 'submitted_form', 'email_address' => '')),
		'requests'  => array(array('id' => '12', 'channel_id' => '3', 'customer_email' => 'old@example.de', 'user_id' => '7', 'contact_id' => '70')),
		'users'     => array(
			7  => $user(7, 'jonas', 'jonas@example.de', 70, true),
			8  => $user(8, 'marie', 'Marie@example.fr', 80, true),
			9  => $user(9, 'nora', 'nora@example.no', 90, false),
			10 => $user(10, 'twin1', 'twins@example.org', 0, true),
			11 => $user(11, 'twin2', 'twins@example.org', 0, true),
		),
		'record'    => $record + array('id' => 31, 'page_id' => 4, 'user_id' => 7, 'contact_id' => 70, 'reference_code' => 'AB12', 'user_username' => 'jonas', 'user_email' => 'jonas@example.de', 'user_contact' => 70,
			'ip_address' => '3232235777', 'order_id' => 0, 'complete' => 1),
	);

	return \PgRecordSender\pg_record_sender_leave(31, $sender_id, 'clerk', 2);
}

function _record_sender_fee($kind, array $changes = array())
{
	return $changes + array('order_id' => 90, 'reference_code' => 'AB12', 'kind' => $kind, 'order_number' => in_array($kind, array('open', 'started'), true) ? '' : '1042', 'offline' => false, 'mails' => false);
}

function _record_sender_result($outcome)
{
	return array('order_id' => 90, 'order_number' => '1042', 'outcome' => $outcome, 'note' => '');
}

function test_record_sender_an_address_differs_beyond_case_and_spaces()
{
	pg_assert_false(pg_record_sender_address_differs(' Jonas@Example.DE ', 'jonas@example.de'), 'case and spaces');
	pg_assert_false(pg_record_sender_address_differs('a@xn--mnchen-3ya.de', 'a@münchen.de'), 'the two spellings of a domain');
	pg_assert_false(pg_record_sender_address_differs('', null), 'both empty');
	pg_assert_true(pg_record_sender_address_differs('marie@example.fr', 'jonas@example.de'));
	pg_assert_true(pg_record_sender_address_differs('a@munchen.de', 'a@münchen.de'), 'an accent is another domain');
	pg_assert_true(pg_record_sender_address_differs('', 'jonas@example.de'), 'emptied');
	pg_assert_true(pg_record_sender_address_differs('jonas@example.de', ''), 'filled');

	pg_assert_true(pg_record_sender_address_changes(array(5 => 'a@example.com'), array(5 => 'b@example.com')));
	pg_assert_false(pg_record_sender_address_changes(array(5 => 'a@example.com'), array(6 => 'b@example.com')), 'another field');
	pg_assert_false(pg_record_sender_address_changes(array(), array(5 => 'b@example.com')), 'a form that asks no address');
}

function test_record_sender_the_record_goes_to_the_proven_account()
{
	$left = _record_sender_leave('marie@example.fr');

	pg_assert_same(array('state' => 'moved', 'user_id' => 8, 'staff' => false, 'failed' => '', 'fee' => null), array_replace(array_flip(array('state', 'user_id', 'staff', 'failed', 'fee')), $left));
	pg_assert_same(array(
		'START TRANSACTION',
		'UPDATE ws_mail_conversations SET user_id = ?, contact_id = ? WHERE id = ? <0|0|12>',
		'DELETE FROM watchers WHERE id IN (501)',
		'UPDATE forms SET user_id = ?, contact_id = ? WHERE (id = ?) AND (user_id = ?) <8|80|31|7>',
		'follow',
		'UPDATE forms SET ip_address = 0 WHERE id = ? <31>',
		'COMMIT',
	), $GLOBALS['_sender']['sql'], 'the new account follows while the record has its address');
	pg_assert_contains("(item_id = '31')", $GLOBALS['_sender']['watchers_sql']);
	pg_assert_contains('jonas@example.de', $GLOBALS['_sender']['watchers_sql'], 'also a follower by address');
	pg_assert_same(1, count($GLOBALS['_sender']['log']));
	pg_assert_same('clerk', $GLOBALS['_sender']['log'][0][1]);
	pg_assert_contains('marie', $GLOBALS['_sender']['log'][0][0]);
	pg_assert_contains('IP address was removed', $GLOBALS['_sender']['log'][0][0], 'that it was');
	pg_assert_false(strpos($GLOBALS['_sender']['log'][0][0], '3232235777') || strpos($GLOBALS['_sender']['log'][0][0], '192.168.1.1'), 'not what it was');
}

function test_record_sender_a_request_made_with_the_new_address_goes_along()
{
	_record_sender_leave('marie@example.fr', array(), 7, '', array('requests' => array(
		array('id' => '12', 'channel_id' => '3', 'customer_email' => 'MARIE@example.fr', 'user_id' => '7', 'contact_id' => '70'),
		array('id' => '13', 'channel_id' => '3', 'customer_email' => 'old@example.de', 'user_id' => '7', 'contact_id' => '44'),
	)));
	pg_assert_contains('<8|80|12>', $GLOBALS['_sender']['sql'][1], 'made with it');
	pg_assert_contains('<0|44|13>', $GLOBALS['_sender']['sql'][2], 'made with another: tied to no account, another contact stays');
}

function test_record_sender_the_first_account_keeps_a_request_of_its_own_address()
{
	$writes = function ($email, array $users = array()) {
		_record_sender_load();
		$row = array('id' => '12', 'channel_id' => '3', 'customer_email' => $email, 'user_id' => '7', 'contact_id' => '70');
		_record_sender_leave('marie@example.fr', array(), 7, '', array('requests' => array($row)) + ($users ? array('users' => $users) : array()));

		return array_values(preg_grep('/^UPDATE ws_mail_conversations/', $GLOBALS['_sender']['sql']));
	};
	$user = function ($id, $email, $proven, array $earlier = array()) {
		return array('user_id' => $id, 'user_username' => 'u' . $id, 'user_email' => $email, 'user_contact' => $id * 10, 'proven' => $proven, 'earlier' => $earlier);
	};
	$marie = $user(8, 'marie@example.fr', true);

	pg_assert_same(array(), $writes('JONAS@example.de'), 'made with its proven address: not touched');
	pg_assert_contains('<0|0|12>', $writes('jonas@example.de', array(7 => $user(7, 'jonas@example.de', false), 8 => $marie))[0], 'not proven');
	pg_assert_contains('<0|0|12>', $writes('jonas@example.de', array(8 => $marie))[0], 'the first account is gone');
	pg_assert_same(array(), $writes('before@example.de', array(7 => $user(7, 'jonas@example.de', true, array('before@example.de')), 8 => $marie)), 'an earlier address it speaks for');
	pg_assert_contains('<0|0|12>', $writes('marie@example.fr', array(7 => $user(7, 'jonas@example.de', true, array('marie@example.fr')), 8 => $marie))[0], 'both accounts speak for it: tied to none');
}

function test_record_sender_no_account_until_the_address_is_proven()
{
	foreach (array('nora@example.no' => 'not proven', 'guest@example.jp' => 'no account', 'twins@example.org' => 'two accounts', '' => 'emptied') as $address => $label) {
		$left = _record_sender_leave($address);
		pg_assert_same(array('moved', 0), array($left['state'], $left['user_id']), $label);
		pg_assert_contains('<0|0|12>', $GLOBALS['_sender']['sql'][1], $label . ': the request goes to none');
		pg_assert_contains('<0|0|31|7>', $GLOBALS['_sender']['sql'][3], $label);
		pg_assert_false(in_array('follow', $GLOBALS['_sender']['sql'], true), $label);
	}
}

function test_record_sender_what_is_left_alone()
{
	pg_assert_same('kept', _record_sender_leave('JONAS@example.de')['state'], 'the new address is its own');
	pg_assert_same(array(), $GLOBALS['_sender']['sql']);

	pg_assert_same('gone', _record_sender_leave('marie@example.fr', array(), 8)['state'], 'the record names another account by now');
	pg_assert_same(array(), $GLOBALS['_sender']['sql']);

	_record_sender_leave('marie@example.fr', array('contact_id' => 55), 7, '', array('requests' => array(array('id' => '12', 'channel_id' => '3', 'customer_email' => 'old@example.de', 'user_id' => '7', 'contact_id' => '55'))));
	pg_assert_contains('<8|55|31|7>', $GLOBALS['_sender']['sql'][3], 'a record filled in for somebody else keeps that contact');
	pg_assert_contains('<0|55|12>', $GLOBALS['_sender']['sql'][1], 'and so does its request');
}

// The unpaid order ends last, while the record still names it, and the record
// lets go of it: the next account gets an order of its own.
function test_record_sender_the_unpaid_order_ends_last()
{
	foreach (array('cancel' => 'cancelled', 'open' => 'deleted', 'started' => 'deleted') as $kind => $outcome) {
		$left = _record_sender_leave('marie@example.fr', array('order_id' => 90), 7, '', array('fee' => _record_sender_fee($kind), 'ended' => _record_sender_result($outcome)));
		$sql = $GLOBALS['_sender']['sql'];

		pg_assert_same(array('moved', $outcome), array($left['state'], $left['fee']['outcome']), $kind);
		pg_assert_same(array('lock 90', 'START TRANSACTION'), array_slice($sql, 0, 2), 'the locks before the transaction');
		pg_assert_same(array('end 90', 'UPDATE forms SET order_id = 0 WHERE (id = ?) AND (order_id = ?) <31|90>', 'audit fee_order_ended AB12', 'COMMIT', 'unlock 90'), array_slice($sql, -5), $kind);
		pg_assert_same(array(true, 31, 2), array($GLOBALS['_sender']['ask']['service'], $GLOBALS['_sender']['ask']['of_form'], $GLOBALS['_sender']['ask']['user_id']));
		pg_assert_false(array_key_exists('mail', $GLOBALS['_sender']['ask']), 'nobody is told');
	}

	$left = _record_sender_leave('marie@example.fr', array('order_id' => 90), 7, '', array('fee' => _record_sender_fee('ended')));
	pg_assert_same(null, $left['fee'], 'one cancelled before is let go of without a word');
	pg_assert_true(in_array('UPDATE forms SET order_id = 0 WHERE (id = ?) AND (order_id = ?) <31|90>', $GLOBALS['_sender']['sql'], true));
	pg_assert_false(in_array('end 90', $GLOBALS['_sender']['sql'], true));
}

function test_record_sender_a_paid_order_stays()
{
	$cases = array(
		'paid'                              => array(_record_sender_fee('paid'), null, '', 'paid'),
		'pending at the service'            => array(_record_sender_fee('paying'), null, '', 'paying'),
		'the service says it took the money' => array(_record_sender_fee('started'), _record_sender_result('paid'), '', 'paid'),
		'being paid at this moment'         => array(_record_sender_fee('open'), null, 'payment', 'paying'),
		'paid once and cancelled'           => array(_record_sender_fee('closed'), null, '', null),
	);

	foreach ($cases as $label => $case) {
		$left = _record_sender_leave('marie@example.fr', array('order_id' => 90), 7, $case[2], array('fee' => $case[0], 'ended' => $case[1]));
		pg_assert_same(array('moved', $case[3]), array($left['state'], $left['fee']['outcome'] ?? null), $label);
		pg_assert_same(array(), preg_grep('/order_id = 0|user_id = \?.*orders/', $GLOBALS['_sender']['sql']), $label . ': the record keeps it, and its customer is never changed');
	}
}

function test_record_sender_only_its_own_order_goes()
{
	$sender = array('user_id' => 7, 'user_contact' => 70);

	pg_assert_true(pg_record_sender_fee_own(array('customer_email' => 'jonas@example.de', 'user_id' => '7', 'contact_id' => '55'), $sender));
	pg_assert_true(pg_record_sender_fee_own(array('user_id' => '0', 'contact_id' => '70'), $sender));
	pg_assert_false(pg_record_sender_fee_own(array('user_id' => '0', 'contact_id' => '0'), $sender), 'typed in by staff for a caller: the caller\'s');
	pg_assert_false(pg_record_sender_fee_own(array('user_id' => '0', 'contact_id' => '0'), array('user_id' => 7, 'user_contact' => 0)));
	pg_assert_false(pg_record_sender_fee_own(array('user_id' => '8', 'contact_id' => '70'), $sender), 'another account\'s');
}

// Whatever part fails, the record stays as it was and the answer names it.
function test_record_sender_a_part_that_fails_moves_nothing()
{
	$cases = array(
		'support_request' => 'UPDATE ws_mail_conversations',
		'followers'       => 'DELETE FROM watchers',
		'sender'          => 'UPDATE forms SET user_id',
		'ip_address'      => 'UPDATE forms SET ip_address',
		'fee_order'       => 'UPDATE forms SET order_id = 0',
	);

	foreach ($cases as $part => $fails) {
		$left = _record_sender_leave('marie@example.fr', array('order_id' => 90), 7, $fails, array('fee' => _record_sender_fee('open'), 'ended' => _record_sender_result('deleted')));
		$sql = $GLOBALS['_sender']['sql'];
		$back = array_search('ROLLBACK', $sql, true);

		pg_assert_same(array('failed', 7, $part), array($left['state'], $left['user_id'], $left['failed']), $part);
		pg_assert_same(array(), $GLOBALS['_sender']['log'], 'nothing is logged as done');
		pg_assert_false(in_array('COMMIT', $sql, true), $part);
		pg_assert_same($part === 'fee_order', in_array('end 90', $sql, true), 'no service is asked once an earlier part failed: ' . $part);
		pg_assert_true($back !== false, $part);

		// What a table without transactions kept is put back.
		$after = implode("\n", array_slice($sql, $back));
		pg_assert_contains('<7|70|3232235777|31|8>', $after, $part);
		pg_assert_contains('<90|31|90>', $after, $part);
		pg_assert_contains('<7|70|12>', $after, $part);
		pg_assert_contains('INSERT IGNORE INTO watchers (id, user_id, page_id, item_id, item_type, email_address)', $after, $part);
		pg_assert_same('unlock 90', end($sql));
	}

	pg_assert_same('fee_order', _record_sender_leave('marie@example.fr', array('order_id' => 90), 7, '', array('fee' => _record_sender_fee('cancel'), 'ended' => _record_sender_result('failed')))['failed'], 'an order that could not be cancelled');
	pg_assert_same('fee_order', _record_sender_leave('marie@example.fr', array('order_id' => 90), 7, 'lock')['failed'], 'an order being cancelled at this moment');
	pg_assert_same(array('lock 90'), $GLOBALS['_sender']['sql'], 'and nothing was begun');
	pg_assert_same('failed', _record_sender_leave('marie@example.fr', array(), 7, '', array('affected' => 0))['state'], 'somebody else moved it meanwhile');
	pg_assert_same('failed', _record_sender_leave('marie@example.fr', array(), 7, 'COMMIT')['state']);
}

// What a record without an address says of whose it is, once it moved.
function test_record_sender_an_emptied_address_names_nobody_else()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
	$moved = function ($user_id, $contact_id) {
		return array('user_id' => $user_id, 'contact_id' => $contact_id, 'ip_address' => '0');
	};

	pg_assert_same(array(), pg_privacy_own_forms_asked(array($moved(0, 0), $moved(8, 80), $moved(0, 55))), 'no account, or a contact: the address is not asked');
	pg_assert_same(0, pg_privacy_own_form_user_id($moved(0, 0), array()));
	pg_assert_same(8, pg_privacy_own_form_user_id($moved(8, 0), array(8)), 'a member without a contact: their own, as one sent over IPv6');
	pg_assert_same(0, pg_privacy_own_form_user_id($moved(8, 0), array()), 'one of staff is named to a person');
}

function _record_sender_effects(array $changes = array())
{
	return $changes + array('contact' => false, 'followers' => array(), 'requests' => array(), 'fee' => null, 'ip' => false);
}

// The question before the save: a line only for what it touches.
function test_record_sender_lines_leave_out_a_request_that_stays()
{
	$request = array('id' => '12', 'channel_id' => '3', 'customer_email' => 'jonas@example.de', 'user_id' => '7', 'contact_id' => '70', 'own' => true);
	$gone = array('id' => '13', 'customer_email' => 'old@example.de', 'own' => false) + $request;
	$to = array('kept' => false, 'user_id' => 8, 'username' => 'marie', 'contact_id' => 80, 'address' => 'marie@example.fr');
	$open = array('may_open' => function () { return true; });

	foreach (array('address known' => $to, 'not known yet' => null) as $label => $target) {
		pg_assert_false(isset(pg_record_sender_lines(_record_sender_effects(array('requests' => array($request))), $target, true, $open)['support_request']), $label);
		$html = pg_record_sender_lines(_record_sender_effects(array('requests' => array($request, $gone))), $target, true, $open)['support_request']['html'];
		pg_assert_contains('#T13', $html, $label);
		pg_assert_false(strpos($html, '#T12'), $label);
	}
}

function test_record_sender_lines_name_only_what_goes()
{
	$to = array('kept' => false, 'user_id' => 8, 'username' => 'marie', 'contact_id' => 80);
	$none = array('kept' => false, 'user_id' => 0, 'username' => '', 'contact_id' => 0);
	$all = _record_sender_effects(array('contact' => true, 'followers' => array(1), 'requests' => array(array('id' => '12', 'channel_id' => '3')), 'fee' => _record_sender_fee('cancel', array('offline' => true)), 'ip' => true));

	pg_assert_same(array(), pg_record_sender_lines(_record_sender_effects(), null, true));
	pg_assert_same(array('sender'), array_keys(pg_record_sender_lines(_record_sender_effects(), $none, true)));
	pg_assert_same(array('sender', 'contact', 'followers', 'support_request', 'fee_order', 'ip_address'), array_keys(pg_record_sender_lines($all, $to, true)));
	pg_assert_same(array('contact', 'followers', 'support_request', 'fee_order', 'ip_address'), array_keys(pg_record_sender_lines($all, null, true)), 'the screen does not know the new address yet');
	pg_assert_same(array('sender'), array_keys(pg_record_sender_lines($all, array('kept' => true) + $none, true)), 'nothing goes when the address is its own');
	pg_assert_same(array(), array_diff(array_keys(pg_record_sender_lines($all, $to, true)), array_keys(pg_record_sender_part_words())), 'each has its label');

	pg_assert_contains('under no contact', pg_record_sender_lines($all, $none, true)['contact']['text']);
	pg_assert_contains('or under none', pg_record_sender_lines($all, null, true)['contact']['text']);

	foreach (array('ended', 'closed') as $kind) {
		pg_assert_false(isset(pg_record_sender_lines(_record_sender_effects(array('fee' => _record_sender_fee($kind))), null, true)['fee_order']), $kind);
	}
}

function test_record_sender_request_and_order_named_to_who_may_open_them()
{
	$effects = _record_sender_effects(array('requests' => array(array('id' => '12', 'channel_id' => '3')), 'fee' => _record_sender_fee('paid')));
	$opens = function ($may) use ($effects) {
		return pg_record_sender_lines($effects, null, true, array('orders' => $may, 'may_open' => function ($channel_id) use ($may) {
			return $may && ($channel_id === 3);
		}));
	};

	pg_assert_contains('<a class="pg-link-secondary" href="messages_mail.php?conversation=12">#T12</a>', $opens(true)['support_request']['html']);
	pg_assert_same(h($opens(false)['support_request']['text']), $opens(false)['support_request']['html'], 'the sentence without the link');
	pg_assert_false(strpos($opens(true)['support_request']['text'], '#T12'), 'the plain text names none');
	pg_assert_contains('#1042', $opens(true)['fee_order']['text']);
	pg_assert_false(strpos($opens(false)['fee_order']['text'], '1042'));
}

function test_record_sender_fee_line_says_when_the_fee_is_asked_again()
{
	$line = function ($kind, $complete, $orders = true, $changes = array()) {
		return pg_record_sender_fee_line(_record_sender_fee($kind, $changes), $complete, $orders);
	};

	pg_assert_contains('gets an order of their own', $line('open', false));
	pg_assert_contains('set to incomplete', $line('open', true));
	pg_assert_contains('already be on its way', $line('cancel', true, false, array('offline' => true)));
	pg_assert_contains('payment service is asked first', $line('started', true));
	pg_assert_false(strpos($line('started', true, false), 'payment service'), 'not without the order right');
	pg_assert_contains('stays', $line('paying', true));
}

function test_record_sender_choice_is_unticked_and_not_posted_until_it_shows()
{
	$hidden = pg_record_sender_choice('jonas', 7, array(5 => 'jonas@example.de'), false, true);
	$shown = pg_record_sender_choice('<b>jonas', 7, array(5 => 'jonas@example.de'), true, false);

	pg_assert_same(2, preg_match_all('/<input[^>]* disabled>/', $hidden));
	pg_assert_same(0, preg_match_all('/<input[^>]* checked/', $hidden));
	pg_assert_contains(' hidden>', $hidden);
	pg_assert_same(0, preg_match_all('/<input[^>]* (disabled|checked)/', $shown));
	pg_assert_contains('&lt;b&gt;jonas', $shown);
	pg_assert_same(1, preg_match_all('/<input[^>]* checked/', pg_record_sender_choice('jonas', 7, array(5 => ''), true, true)), 'a refused save keeps the tick');
	pg_assert_contains('<li>One &amp; two</li>', pg_record_sender_choice('jonas', 7, array(5 => ''), true, true, array('contact' => array('text' => 'One & two', 'html' => 'One &amp; two'))));
	pg_assert_false(strpos($hidden, '<ul'), 'no empty list');
}

function test_record_sender_texts_say_what_happened()
{
	$texts = function ($state, $user_id = 0, $staff = false) {
		return array_map('strlen', pg_record_sender_texts(array('state' => $state, 'user_id' => $user_id, 'staff' => $staff, 'failed' => '', 'fee' => null), 'jonas'));
	};

	foreach (array(array('moved', 0, false), array('moved', 8, false)) as $args) {
		pg_assert_true(($texts(...$args)['notice'] > 0) && ($texts(...$args)['warning'] === 0));
	}

	foreach (array(array('moved', 0, true), array('kept', 7, false), array('failed', 7, false)) as $args) {
		pg_assert_true(($texts(...$args)['notice'] === 0) && ($texts(...$args)['warning'] > 0), $args[0]);
	}

	pg_assert_same(array('notice' => 0, 'warning' => 0), $texts('gone'));

	foreach (pg_record_sender_part_words() as $part => $word) {
		pg_assert_contains($word, pg_record_sender_texts(array('state' => 'failed', 'user_id' => 7, 'staff' => false, 'failed' => $part, 'fee' => null), 'jonas')['warning'], $part);
	}

	pg_assert_same(array(), pg_record_sender_fee_notices(array('fee' => null), true));
	pg_assert_contains('view_order.php?id=90', pg_record_sender_fee_notices(array('fee' => _record_sender_result('paid')), true)[0]['html']);
	pg_assert_false(strpos(pg_record_sender_fee_notices(array('fee' => _record_sender_result('paid')), false)[0]['html'], '1042'));
}

// Staff alone, on the panel's own screen; the API and the assistant by a
// field of their own; every other door leaves the sender and says so.
function test_record_sender_doors()
{
	$read = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	};
	$screen = $read('edit_submitted_form.php');

	pg_assert_contains('$record_sender = $submitted_forms_manager ? pg_record_sender($id) : null;', $screen);
	pg_assert_contains("if (\$submitted_forms_manager && empty(\$_POST['form_item_view_page_id']) && (\$liveform->get_field_value('record_sender_leaves') == 1)) {", $screen);
	pg_assert_true(strpos($screen, '$sender_left = pg_record_sender_leave(') < strpos($screen, 'pg_submitted_form_completed_actions($custom_form_page_id'), 'before what a completed record sends');

	$api = $read('includes/api/resources/forms.php');
	pg_assert_contains("if (!empty(\$params['remove_sender'])) {", $api);
	pg_assert_true(strpos($api, "'remove_sender');") < strpos($api, "api_dry_run_stop('updated', 'form_submission'"), 'refused before a rehearsal ends');

	pg_assert_contains('pg_record_sender_lines(', $api, 'a dry run lists what goes');
	pg_assert_true(strpos($api, '$leaves[\'sender\'][]') < strpos($api, "api_dry_run_stop('updated', 'form_submission'"));
	pg_assert_same(array('sender_removed' => false, 'sender_failed' => 'followers', 'fee_order' => null), api_form_sender_left_present(array('state' => 'failed', 'failed' => 'followers', 'fee' => null), true));
	pg_assert_same(array('sender_removed' => true, 'sender_failed' => null, 'fee_order' => array('id' => null, 'outcome' => 'cancelled')), api_form_sender_left_present(array('state' => 'moved', 'failed' => '', 'fee' => _record_sender_result('cancelled')), false));
	pg_assert_same(array('sender_removed' => false, 'sender_failed' => null, 'fee_order' => null), api_form_sender_left_present(null, false));

	foreach (array('edit_submitted_form.php', 'includes/api/resources/forms.php', 'includes/workspace/changes.php') as $file) {
		pg_assert_same(1, substr_count($read($file), 'pg_record_sender_leave('), $file);
		pg_assert_contains('pg_record_sender_lines(', $read($file), $file);
	}

	foreach (array('includes/fn/record_import.php', 'includes/fn/record_edit.php', 'find_and_replace.php', 'includes/fn/submitted_form_list_edit.php') as $file) {
		pg_assert_false(strpos($read($file), 'pg_record_sender_leave') !== false, $file);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	$form = ws_change_types()['form'];
	pg_assert_true(isset(ws_change_fields_for($form, 'update')['remove_sender']));
	pg_assert_false(isset(ws_change_fields_for($form, 'create')['remove_sender']));
	pg_assert_same($form['fields'], array_diff_key($form['update'], array('remove_sender' => 1)), 'an update takes the kind\'s own fields too');
	pg_assert_false(ws_change_does_something('form', $form['fields'], array(array('name' => 'remove_sender', 'to' => true))), 'not on its own');
	pg_assert_same(null, ws_agent_undo_reverse(array('record_type' => 'form', 'action' => 'update', 'record_id' => 3,
		'fields' => json_encode(array(array('name' => 'answers', 'from' => array('E' => 'a'), 'to' => array('E' => 'b')), array('name' => 'remove_sender', 'from' => null, 'to' => true)))), ws_change_types()), 'no Undo that would bring back half of it');

	$bulk = ws_change_fields_for($form, 'update')['remove_sender'];
	pg_assert_same('', $bulk[3], 'no column of its own, so a change of many records at once refuses it');
	pg_assert_contains("(\$field === null) || (\$field[3] === '')", $read('includes/workspace/bulk.php'));
	pg_assert_contains("unset(\$allowed['remove_sender']);", $read('includes/workspace/scheduled.php'), 'nor does a step of a flow take it');

	$notes = $read('includes/fn/record_import_screen.php');
	pg_assert_contains("if (!empty(\$state['address'])) {", $notes);
	pg_assert_contains('$address_rows', $read('find_and_replace.php'));
}
