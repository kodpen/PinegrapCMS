<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the link in the payer's e-mail (includes/fn/form_paid_link.php,
 * open_paid_form.php): it gives what a paid form gives once, to the account
 * of the form's address, signed in with a proof.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_paid_link.php');

// A paid record of form 31 whose gift waits for account 5.
function _form_paid_link_gift(array $gift = array())
{
	return $gift + array('paid' => true, 'paid_at' => 100, 'address' => 'marie@example.fr', 'user_id' => 5, 'owner_id' => 0, 'waits' => true, 'kept' => true);
}

function _form_paid_link_state(array $gift = array(), array $viewer = array(), $signed = null)
{
	$link = array('f' => 31, 's' => ($signed === null) ? pg_form_paid_link_token(31, 100, 'marie@example.fr', 'key') : $signed);
	$gift = ($gift === array('deleted')) ? array() : _form_paid_link_gift($gift);

	return pg_form_paid_link_state($link, $gift, $viewer + array('user_id' => 5, 'proven' => true), 'key');
}

function test_form_paid_link_gives_to_the_account_of_the_address()
{
	pg_assert_same('give', _form_paid_link_state());
	pg_assert_same('give', _form_paid_link_state(array('address' => ' Marie@Example.FR ')), 'another spelling of the address');
}

function test_form_paid_link_refuses_everybody_else_alike()
{
	foreach (array(
		'another account'                    => _form_paid_link_state(array(), array('user_id' => 9)),
		'another account, given already'     => _form_paid_link_state(array('owner_id' => 5, 'waits' => false, 'kept' => false), array('user_id' => 9)),
		'another account, not paid'          => _form_paid_link_state(array('paid' => false), array('user_id' => 9)),
		'a record of another account'        => _form_paid_link_state(array('owner_id' => 9)),
		'the form record deleted'            => _form_paid_link_state(array('deleted')),
		'not paid, or the payment went back' => _form_paid_link_state(array('paid' => false)),
		'went back after it was given'       => _form_paid_link_state(array('paid' => false, 'owner_id' => 5)),
		'a changed signature'                => _form_paid_link_state(array(), array(), str_repeat('a', 64)),
		'another record\'s signature'        => _form_paid_link_state(array(), array(), pg_form_paid_link_token(32, 100, 'marie@example.fr', 'key')),
		'another address on the record'      => _form_paid_link_state(array('address' => 'paul@example.fr')),
		'no address any more'                => _form_paid_link_state(array('address' => '')),
		'no account has the address now'     => _form_paid_link_state(array('user_id' => 0)),
		'another key'                        => _form_paid_link_state(array(), array(), pg_form_paid_link_token(31, 100, 'marie@example.fr', 'other')),
	) as $what => $state) {
		pg_assert_same('refused', $state, $what);
	}

	pg_assert_same('refused', pg_form_paid_link_state(null, array(), array('user_id' => 0, 'proven' => false), 'key'), 'no link at all');
	pg_assert_same('refused', pg_form_paid_link_state(array('f' => 31, 's' => ''), _form_paid_link_gift(), array('user_id' => 5, 'proven' => true), ''), 'a site without a key of its own');
}

// Signed out, the answer tells nothing about the record.
function test_form_paid_link_asks_for_the_sign_in_first()
{
	foreach (array(array(), array('paid' => false), array('owner_id' => 5), array('deleted')) as $gift) {
		pg_assert_same('sign_in', _form_paid_link_state($gift, array('user_id' => 0, 'proven' => false)));
		pg_assert_same('sign_out', _form_paid_link_state($gift, array('proven' => false)), 'a sign-in without a proof');
	}

	pg_assert_same('sign_in', _form_paid_link_state(array(), array('user_id' => 0, 'proven' => false), str_repeat('a', 64)), 'a changed signature');
}

function test_form_paid_link_knows_a_sign_in_with_a_proof()
{
	$session = array('sessionuserid' => 5, 'software' => array());
	pg_assert_same(array('user_id' => 5, 'proven' => true), pg_form_paid_link_viewer($session, true, 5));
	pg_assert_same(array('user_id' => 0, 'proven' => false), pg_form_paid_link_viewer(array(), false, 0), 'signed out');
	pg_assert_false(pg_form_paid_link_viewer(array('software' => array('form_account_user' => 5)) + $session, true, 5)['proven'], 'only a form opened the session');
	pg_assert_false(pg_form_paid_link_viewer(array('software' => array('logged_in_as_different_user' => true)) + $session, true, 5)['proven'], 'staff signed in as the member');
}

function test_form_paid_link_opened_twice()
{
	pg_assert_same('given', _form_paid_link_state(array('owner_id' => 5, 'waits' => false, 'kept' => false)));
	pg_assert_same('given', _form_paid_link_state(array('waits' => false)), 'given by hand since');
	pg_assert_same('broken', _form_paid_link_state(array('owner_id' => 5, 'waits' => false)), 'the giving broke off');
	pg_assert_same('broken', _form_paid_link_state(array('owner_id' => 5, 'waits' => false, 'kept' => false, 'not_given' => array('folder_left' => 137))), 'the folder could not be given');
	pg_assert_same('given', _form_paid_link_state(array('owner_id' => 5, 'waits' => false, 'kept' => false, 'not_given' => array('offer_off' => 3))), 'an offer is no part of the link');
	pg_assert_same('refused', _form_paid_link_state(array('kept' => false)), 'nothing is kept for the account');
}

function test_form_paid_link_values()
{
	$link = array('f' => '31', 's' => str_repeat('b', 64));
	pg_assert_same(array('f' => 31, 's' => str_repeat('b', 64)), pg_form_paid_link_parse($link));

	foreach (array(null, 'f=31', array(), array('f' => '31'), array('f' => array('31')) + $link, array('f' => '031') + $link, array('f' => '-1') + $link,
		array('f' => '0') + $link, array('s' => 'B' . str_repeat('b', 63)) + $link, array('s' => str_repeat('b', 65)) + $link, array('s' => array('b')) + $link) as $source) {
		pg_assert_same(null, pg_form_paid_link_parse($source));
	}

	$token = pg_form_paid_link_token(31, 100, 'marie@example.fr', 'key');
	pg_assert_same(64, strlen($token));

	foreach (array(array(32, 100, 'marie@example.fr', 'key'), array(31, 101, 'marie@example.fr', 'key'), array(31, 100, 'paul@example.fr', 'key')) as $other) {
		pg_assert_true($token !== pg_form_paid_link_token(...$other));
	}

	foreach (array(array(0, 100, 'marie@example.fr', 'key'), array(31, 0, 'marie@example.fr', 'key'), array(31, 100, '', 'key'), array(31, 100, 'marie@example.fr', '')) as $part) {
		pg_assert_same('', pg_form_paid_link_token(...$part), 'a part is missing');
	}
}

// What goes to an account stays kept for it; the rest was given at the payment.
function test_form_paid_link_what_stays_for_the_account()
{
	$wait = array('member_days' => 30, 'member_page' => 12, 'group' => 7, 'more_groups' => '2', 'folder' => 137, 'folder_days' => 60, 'offer' => 3, 'volunteer' => '4', 'known_address' => 1, 'at' => 5);

	pg_assert_same(array('member_days' => 30, 'member_page' => 12, 'folder' => 137, 'folder_days' => 60, 'for_account' => 1), pg_form_gives_for_account($wait, 0));
	pg_assert_same(array(), pg_form_gives_for_account($wait, 5), 'the record has an account');
	pg_assert_same(array(), pg_form_gives_for_account(array('known_address' => 0) + $wait, 0), 'no account had the address');
	pg_assert_same(array(), pg_form_gives_for_account(array('group' => 7, 'offer' => 3, 'known_address' => 1), 0), 'nothing for an account');
}

// The giving with stand-ins for the database and the two writers.
function _form_paid_link_give(array $state = array(), array $wait = array())
{
	if (!function_exists('PgFormPaidLink\\pg_form_paid_link_give')) {
		$code = '';

		foreach (array('pg_form_paid_link_give', 'pg_form_paid_link_contact', 'pg_form_gives_paid_form') as $function) {
			$code .= pg_test_function_source($function);
		}

		eval('namespace PgFormPaidLink;
			class db { public static $con = null; }
			function mysqli_affected_rows($con) { return $GLOBALS["_paid_link"]["claimed"]; }
			function pg_form_payment_ended_sql($table) { return "\'\'"; }
			function pg_form_payment_taken_back_sql($table) { return "taken_back"; }
			function pg_log_lang($text) { return $text; }
			function pg_record_give_claimed($form_id, $claim) { return $claim(); }
			function pg_contact_since_of($table, $id, $contact_id) { return !empty($GLOBALS["_paid_link"]["earlier"]) ? 0 : $contact_id; }
			function log_activity($text) { $GLOBALS["_paid_link"]["log"][] = $text; }
			function e($text) { return addslashes((string) $text); }
			function pg_email_address_sql($column, $address) { return $column . " = \'" . $address . "\'"; }
			function db_q($sql, $params) { $GLOBALS["_paid_link"]["writes"][] = array($sql, $params); return true; }
			function db_value($sql) { return (strpos($sql, "FROM contacts") !== false) ? ((strpos($sql, "contacts.id = \'0\'") !== false) ? "" : $GLOBALS["_paid_link"]["free_contact"]) : $GLOBALS["_paid_link"]["contact"]; }
			function pg_form_give_private(array $form, $user_id) { $GLOBALS["_paid_link"]["gave"][] = array("folder", $user_id, $form["private_folder_id"], $form["private_days"]); return !$GLOBALS["_paid_link"]["folder_left"]; }
			function pg_form_gives_column($form_id) { return array("waits" => array(), "not_given" => $GLOBALS["_paid_link"]["not_given"]); }
			function pg_form_contact_part(array $form, array $sender, array $answers) {
				$GLOBALS["_paid_link"]["programmes"] = $form["volunteer_programmes"] ?? null;
				$GLOBALS["_paid_link"]["gave"][] = array("member", $sender["user_id"], $sender["contact_id"], $form["membership_days"], $form["contact_group_id"], $answers["sql"]);
				return 70;
			}
			function pg_form_gives_keep($form_id, $reference_code, array $wait) { $GLOBALS["_paid_link"]["gave"][] = array("kept", $form_id, $wait); }
			' . $code);
	}

	$GLOBALS['_paid_link'] = $state + array('claimed' => 1, 'folder_left' => false, 'not_given' => array(), 'contact' => 70, 'free_contact' => 0, 'writes' => array(), 'gave' => array(), 'log' => array());

	return \PgFormPaidLink\pg_form_paid_link_give(array(
		'record' => array('id' => 31, 'page_id' => 4, 'reference_code' => 'AB12', 'contact_id' => 80),
		'address' => 'marie@example.fr', 'user_id' => 5, 'wait' => $wait + array('folder' => 137, 'folder_days' => 60, 'for_account' => 1),
	));
}

function test_form_paid_link_gives_once()
{
	pg_assert_same('done', _form_paid_link_give());
	$state = $GLOBALS['_paid_link'];
	pg_assert_same(array(array('folder', 5, 137, 60), array('kept', 31, array())), $state['gave'], 'the folder, then what was kept is emptied');
	pg_assert_contains('user_id = 0', $state['writes'][0][0], 'taken by one request alone');
	pg_assert_contains('paid_at > 0', $state['writes'][0][0], 'and only while it is paid');
	pg_assert_contains('AND NOT taken_back', $state['writes'][0][0], 'by its order too');
	pg_assert_same(array('5', '31'), $state['writes'][0][1]);

	pg_assert_same('', _form_paid_link_give(array('claimed' => 0)), 'the second of two at once');
	pg_assert_same(array(), $GLOBALS['_paid_link']['gave']);

	pg_assert_same('broken', _form_paid_link_give(array('folder_left' => true, 'not_given' => array('offer_off' => 3))), 'the page does not say that it is open');
	pg_assert_same(array('kept', 31, array('offer_off' => 3, 'folder_left' => 137)), $GLOBALS['_paid_link']['gave'][1], 'staff can read what was left out');
}

function test_form_paid_link_gives_a_membership_to_the_accounts_contact()
{
	$member = array('member_days' => 30, 'folder' => 0);

	_form_paid_link_give(array(), $member);
	pg_assert_same(array('member', 5, 70, 30, 0, ''), $GLOBALS['_paid_link']['gave'][0], 'its own contact, and no group of the form');
	pg_assert_same(array(), $GLOBALS['_paid_link']['programmes'], 'the volunteer application was made at the payment');

	_form_paid_link_give(array('contact' => 0, 'free_contact' => 80), $member);
	pg_assert_same(80, $GLOBALS['_paid_link']['gave'][0][2], 'an account without a contact takes the one the form made');
	pg_assert_contains('user_contact', $GLOBALS['_paid_link']['writes'][1][0]);

	_form_paid_link_give(array('contact' => 0, 'free_contact' => 80, 'earlier' => true), $member);
	pg_assert_same('', $GLOBALS['_paid_link']['gave'][0][2], 'not one whose number is another person\'s since the form was sent');

	_form_paid_link_give(array('contact' => 0), $member);
	pg_assert_same(array('', "email_address = 'marie@example.fr', "), array($GLOBALS['_paid_link']['gave'][0][2], $GLOBALS['_paid_link']['gave'][0][5]), 'or gets one with its address');
}

// The press against small tables (tests/helpers/form_paid_link_consent_run.php).
function _form_paid_link_press(array $rows, array $yes = array(), array $more = array())
{
	$case = $more + array('rows' => $rows, 'wait' => array('group' => 6, 'double_opt_in' => 0)) + ($yes ? array('yes' => $yes) : array());
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_paid_link_consent_run.php') . ' ' . base64_encode(json_encode($case)) . ' 2>&1');
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), $out);

	return $answer;
}

// Contact 80 is the form's, 70 the account's own; list 6 is a mailing list, 9
// the site's group of members.
function _form_paid_link_consent_cases()
{
	$held = array("contacts (id, email_address, opt_in, opt_in_unasked) VALUES (80, 'marie@example.fr', 0, 1)", "consent_log VALUES (80, 'pending')");
	$refused = array("contacts (id, email_address, opt_in) VALUES (70, 'marie@example.fr', 0)", 'opt_in VALUES (70, 6, 0)', "consent_log VALUES (70, 'denied')");

	return array(
		'a held sign-up, the contact of the form' => array(array_merge($held, array('user VALUES (5, 0, 0)')),
			array(80 => array('no, not asked', 'AB12')), array('80 9'), array(), array('80 pending', '80 joined 9 at 0')),
		'a held sign-up, a contact of its own' => array(array_merge($held, array("contacts (id, email_address, opt_in, opt_in_unasked) VALUES (70, 'marie@example.fr', 0, 1)", 'user VALUES (5, 70, 0)')),
			array(70 => array('no, not asked', 'AB12'), 80 => array('no, not asked', '')), array('70 9'), array(), array('80 pending', '70 joined 9 at 0')),
		'mail turned off, a contact of its own' => array(array_merge($refused, array('user VALUES (5, 70, 0)')),
			array(70 => array('no', 'AB12')), array('70 9'), array('70 6 0'), array('70 denied', '70 joined 9 at 0')),
		'mail turned off, a new contact' => array(array_merge($refused, array('user VALUES (5, 0, 0)')),
			array(70 => array('no', ''), 71 => array('no', 'AB12')), array('71 9'), array('70 6 0'), array('70 denied', '71 joined 9 at 0')),
	);
}

// Opening what the form gave is no yes to a mailing list.
function test_form_paid_link_press_is_no_consent()
{
	foreach (_form_paid_link_consent_cases() as $what => $case) {
		$after = _form_paid_link_press($case[0]);

		if (!empty($after['skipped'])) {
			return;
		}

		pg_assert_same(array('done', $case[1], $case[2], $case[3], $case[4]), array($after['answer'], $after['contacts'], $after['groups'], $after['lists'], $after['log']), $what);
	}
}

// The site's group of members may be a mailing list, and the form's own one
// with double opt-in: the payer joins it as a member with the e-mail as it
// stood, no second mail asks, and only the press on the list's own mailed link
// writes the yes, for the contact it was mailed for.
function test_form_paid_link_members_group_as_the_list()
{
	$held = array("contacts (id, email_address, opt_in, opt_in_unasked) VALUES (80, 'marie@example.fr', 0, 1)", "consent_log VALUES (80, 'pending')");
	$own = "contacts (id, email_address, opt_in, opt_in_unasked) VALUES (70, 'marie@example.fr', %d, %d)";
	$off = array('no, not asked', '');
	$waits = array('members_list' => 1, 'wait' => array('group' => 9, 'double_opt_in' => 1, 'opt_in_asked' => 1, 'opt_in_waits' => 1));
	$yes = array('80 answer {"email:marketing":true}', '80 granted group:9');

	foreach (array(
		'the contact of the form' => array(array('user VALUES (5, 0, 0)'), false,
			array(80 => array('no, not asked', 'AB12')), array('80 9'), array('80 joined 9 at 0')),
		'the contact of the form, then the list\'s link' => array(array('user VALUES (5, 0, 0)'), true,
			array(80 => array('yes', 'AB12')), array('80 9'), array_merge(array('80 joined 9 at 0'), $yes)),
		'a contact of its own, then the list\'s link' => array(array(sprintf($own, 0, 1), 'user VALUES (5, 70, 0)'), true,
			array(70 => array('no, not asked', 'AB12'), 80 => array('yes', '')), array('70 9', '80 9'), array('70 joined 9 at 0', '80 answer {"email:marketing":true}', '80 joined 9 at 1', '80 granted group:9')),
		'a contact of its own that gets e-mail' => array(array(sprintf($own, 1, 0), 'user VALUES (5, 70, 0)'), false,
			array(70 => array('yes', 'AB12'), 80 => $off), array('70 9'), array('70 joined 9 at 1')),
	) as $what => $case) {
		$after = _form_paid_link_press(array_merge($held, $case[0]), array(), array('confirm' => $case[1]) + $waits);

		if (!empty($after['skipped'])) {
			return;
		}

		pg_assert_same(array('done', $case[1] ? true : null, $case[2], $case[3], array_merge(array('80 pending'), $case[4])),
			array($after['answer'], $after['confirmed'], $after['contacts'], $after['groups'], $after['log']), $what);
	}

	// The form's own double opt-in handed on would mail a second question.
	$asked = _form_paid_link_press(array_merge($held, array('user VALUES (5, 0, 0)')),
		array("array('group' => 0, 'offer' => 0, 'double_opt_in' => 0)" => "array('offer' => 0)"), $waits);
	pg_assert_true(in_array('80 asked by mail', $asked['log'], true), 'a second question would show');
}

// The same press with a yes in the call shows it in every one of the tables.
function test_form_paid_link_press_with_a_yes_would_show()
{
	$own_group = "array('group' => 0, 'offer' => 0, 'double_opt_in' => 0)";

	foreach (_form_paid_link_consent_cases() as $what => $case) {
		$joined = _form_paid_link_press($case[0], array($own_group => 'array()', "'connect'             => true" => "'connect' => true, 'own_contact' => true"));

		if (!empty($joined['skipped'])) {
			return;
		}

		pg_assert_true($joined['groups'] !== $case[2], $what . ': joined the list');
		pg_assert_true($joined['contacts'] !== $case[1], $what . ': the opt-in by the list');

		if ($what === 'mail turned off, a contact of its own') {
			pg_assert_same(array('70 6 1'), $joined['lists'], $what . ': subscribed again');
		}

		$asked = _form_paid_link_press($case[0], array($own_group => "array('double_opt_in' => 1)"));
		pg_assert_true($asked['log'] !== $case[4], $what . ': asked by mail');

		$said = _form_paid_link_press($case[0], array("'opt_in_asked'     => false" => "'opt_in_asked' => true", "? '' : \"email_address" => "? \"opt_in = '1', \" : \"opt_in = '1', email_address"));
		pg_assert_true($said['contacts'] !== $case[1], $what . ': the opt-in by an answer');
	}
}

// Opening the address changes nothing: mail scanners open links on their own.
function test_form_paid_link_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/open_paid_form.php');
	$token = strpos($source, 'validate_token_field();');
	$give = strpos($source, 'pg_form_paid_link_give(');

	pg_assert_true(($token !== false) && ($give > $token), 'the form token first');
	pg_assert_contains("if (\$pg_pl_post && (\$pg_pl_state === 'give'))", $source, 'only the button gives');
	pg_assert_contains('no-referrer', $source);

	foreach (array('order_mail_button', 'form_account_mails', 'form_gives', 'form_paid_link', 'mail_link_landing') as $file) {
		pg_assert_contains("/includes/fn/" . $file . ".php');", $source, $file . ' is loaded by the page');
	}

	pg_assert_contains('no-store', $source);
	pg_assert_contains("array('sign_in', 'sign_out', 'refused'), true) ? lang('Your form') :", $source, 'a link not checked, or void, does not say that the form is paid');
	pg_assert_contains('have not begun', $source, 'the page says when the days count from');
	pg_assert_contains('/open_paid_form.php?f=31&s=*', waf_mask_request_url('/pinegrap/open_paid_form.php?f=31&s=' . str_repeat('b', 64), 'open_paid_form.php'), 'the signature stays out of the firewall log');
	pg_assert_true(in_array('open_paid_form.php', waf_sensitive_scripts(), true));
	pg_assert_true(in_array('open_paid_form.php', pg_tr_visitor_scripts(), true));
}
