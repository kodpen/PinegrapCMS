<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form with a fee (includes/fn/form_gives.php): what it gives, it
 * gives when the payment is recorded, once, to the account and the contact
 * the record holds.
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

// The product's functions with stand-ins for the database and for the three
// writers, which keep what they were asked to give.
function _form_gives_load()
{
	if (function_exists('PgFormGives\\pg_form_gives')) {
		return;
	}

	$code = '';

	foreach (array('pg_form_gives', 'pg_form_gives_later', 'pg_form_gives_waiting', 'pg_form_gives_keep', 'pg_form_gives_paid', 'pg_form_gives_paid_form', 'pg_form_gives_column', 'pg_form_gives_kept', 'pg_form_gives_for_account', 'pg_form_offer_open', 'pg_form_account_gift_missing') as $function) {
		$code .= pg_test_function_source($function);
	}

	eval('namespace PgFormGives;
		function pg_form_gives_ready() { return true; }
		function pg_form_payment_ready() { return true; }
		function pg_form_account_fee_gift($form_id) { return array("user_id" => $GLOBALS["_gives"]["address_account"]); }
		function pg_form_payment_ended_sql($table) { return ""; }
		function pg_folder_binned($folder_id) { return false; }
		function pg_folder_private_access($folder_id, $user_id, $role) { return array("access" => $GLOBALS["_gives"]["access"]); }
		function pg_email_refused_since($contact_id, $email, $since) { return $GLOBALS["_gives"]["refused"]; }
		function pg_fs_contact_email($contact_id) { return "marie@example.fr"; }
		function pg_log_lang($text) { return $text; }
		function pg_contact_since_of($table, $id, $contact_id) { return (($GLOBALS["_gives"]["since"][$contact_id] ?? 0) >= $GLOBALS["_gives"]["sent"]) ? 0 : $contact_id; }
		function pg_volunteer_open_programme_ids($page_id) { return $GLOBALS["_gives"]["programmes"]; }
		function log_activity($text) { $GLOBALS["_gives"]["log"][] = $text; }
		function e($text) { return addslashes((string) $text); }
		function pg_cf_quiz_address_known($email, $page_id, $need) { return $GLOBALS["_gives"]["known"]; }
		function db_q($sql, $params) {
			if (!$GLOBALS["_gives"]["writes"]) { return false; }
			$GLOBALS["_gives"]["kept"][(int) end($params)] = (count($params) === 2) ? $params[0] : null;
			return true;
		}
		function db_item($sql) {
			$state = $GLOBALS["_gives"];
			if (strpos($sql, "FROM forms") !== false) { return $state["record"]; }
			foreach ($state["users"] as $id => $contact) {
				if (strpos($sql, "user_id = \'" . $id . "\'") !== false) { return array("user_id" => $id, "user_contact" => $contact); }
			}
			return null;
		}
		function db_value($sql) {
			$state = $GLOBALS["_gives"];
			if (strpos($sql, "gives_waiting") !== false) { preg_match("/id = \'(\\\\d+)\'/", $sql, $found); return $state["kept"][(int) $found[1]] ?? ""; }
			if (strpos($sql, "FROM folder") !== false) { return $state["folder"]; }
			if (strpos($sql, "SELECT id FROM contacts") !== false) {
				preg_match("/id = \'(-?\\\\d+)\'/", $sql, $found);
				return in_array((int) $found[1], $state["contacts"], true) ? $found[1] : "";
			}
			return $state["other_codes"];
		}
		function pg_form_give_key_code(array $form) {
			if (!$form["offer"]) { return ""; }
			if ($GLOBALS["_gives"]["offer_off"]) { return ""; }
			$GLOBALS["_gives"]["codes"][] = array($form["offer_id"], $form["offer_days"]);
			return $form["reference_code"];
		}
		function pg_form_give_private(array $form, $user_id) {
			if ($form["private"] && $user_id) { $GLOBALS["_gives"]["folders"][] = array($user_id, $form["private_folder_id"], $form["private_days"]); }
			return !($form["private"] && $user_id && $GLOBALS["_gives"]["folder_left"]);
		}
		function pg_form_contact_part(array $form, array $sender, array $answers) {
			$GLOBALS["_gives"]["parts"][] = array("form" => $form, "sender" => $sender, "answers" => $answers);
			return $sender["contact_id"] ? $sender["contact_id"] : 80;
		}
		' . $code);
}

function _form_gives_state(array $state = array())
{
	_form_gives_load();
	$GLOBALS['_gives'] = $state + array('sent' => 900, 'since' => array(), 'writes' => true, 'offer_off' => false, 'folder_left' => false, 'known' => false, 'address_account' => 5, 'kept' => array(), 'folder' => 137, 'record' => null, 'access' => false, 'refused' => false, 'other_codes' => 0, 'programmes' => array(),
		'users' => array(5 => 80, 9 => 90), 'contacts' => array(80, 90), 'codes' => array(), 'folders' => array(), 'parts' => array(), 'log' => array());
}

function _form_gives_send($fee_owed, array $form = array(), array $sender = array(), array $answers = array())
{
	return \PgFormGives\pg_form_gives($form + array(
		'page_id' => 4, 'form_id' => 31, 'reference_code' => 'AB12', 'complete' => true, 'quiz_need' => 0,
		'contact_group_id' => 7, 'double_opt_in' => 0,
		'membership' => 1, 'membership_days' => 30, 'membership_start_page_id' => 12,
		'offer' => 1, 'offer_id' => 3, 'offer_days' => 10, 'offer_eligibility' => 'everyone',
		'private' => 1, 'private_folder_id' => 137, 'private_days' => 60, 'private_start_page_id' => 0,
		'fee_owed' => $fee_owed,
	), $sender + array(
		'user_id' => 5, 'contact_id' => '', 'connect' => true, 'for_someone_else' => false, 'email' => 'marie@example.fr',
		'existing_user_found' => false, 'contact_groups' => array(2), 'address_over' => false, 'own_contact' => false,
	), $answers + array('sql' => "first_name = 'Marie', ", 'opt_in_asked' => false, 'sms_opt_in_asked' => false, 'sms_opt_in' => ''));
}

function _form_gives_pay(array $record = array())
{
	$GLOBALS['_gives']['parts'] = array();

	return \PgFormGives\pg_form_gives_paid($record + array('id' => 31, 'page_id' => 4, 'reference_code' => 'AB12', 'user_id' => 5, 'contact_id' => 80));
}

function test_form_gives_without_a_fee_at_the_send()
{
	_form_gives_state();
	pg_assert_same(array('contact_id' => 80, 'key_code' => 'AB12'), _form_gives_send(false));

	$state = $GLOBALS['_gives'];
	pg_assert_same(array(), array_filter($state['kept']), 'nothing waits');
	pg_assert_same(array(array(array(3, 10)), array(array(5, 137, 60))), array($state['codes'], $state['folders']));
	pg_assert_same(array(1, 7, array(2)), array($state['parts'][0]['form']['membership'], $state['parts'][0]['form']['contact_group_id'], $state['parts'][0]['sender']['contact_groups']));

	_form_gives_pay();
	pg_assert_same(array(1, 1, array()), array(count($GLOBALS['_gives']['codes']), count($GLOBALS['_gives']['folders']), $GLOBALS['_gives']['parts']), 'a payment of such a record gives nothing again');
}

function test_form_gives_unpaid_writes_the_answers_and_nothing_else()
{
	_form_gives_state();
	pg_assert_same(array('contact_id' => 80, 'key_code' => ''), _form_gives_send(true));

	$state = $GLOBALS['_gives'];
	$part = $state['parts'][0];
	pg_assert_same(array(array(), array()), array($state['codes'], $state['folders']), 'no key code, no folder');
	pg_assert_same(array(0, 0, 0, array()), array($part['form']['membership'], $part['form']['contact_group_id'], $part['form']['double_opt_in'], $part['sender']['contact_groups']), 'no membership, no group');
	pg_assert_same("first_name = 'Marie', ", $part['answers']['sql'], 'the answers are written');
	pg_assert_same(1, count($state['parts']));
}

function test_form_gives_when_the_payment_is_recorded()
{
	_form_gives_state();
	_form_gives_send(true);
	pg_assert_same(80, _form_gives_pay());

	$state = $GLOBALS['_gives'];
	$part = $state['parts'][0];
	pg_assert_same(array(array(array(3, 10)), array(array(5, 137, 60))), array($state['codes'], $state['folders']));
	pg_assert_same(array(1, 30, 12, 7, array('2'), true), array($part['form']['membership'], $part['form']['membership_days'], $part['form']['membership_start_page_id'],
		$part['form']['contact_group_id'], $part['sender']['contact_groups'], $part['form']['after_payment']));
	pg_assert_same(array(5, 80, true, ''), array($part['sender']['user_id'], $part['sender']['contact_id'], $part['sender']['new_contact'], $part['answers']['sql']));
}

// The number 80 went to another person on day 500: a record sent before that
// day gives them nothing, whenever it is paid.
function test_form_gives_nothing_to_a_later_holder_of_the_contact_number()
{
	foreach (array('own contact' => array(5 => 90), 'no contact' => array(5 => 0)) as $account => $users) {
		_form_gives_state(array('since' => array(80 => 500), 'sent' => 100, 'users' => $users, 'programmes' => array(4)));
		_form_gives_send(true);
		pg_assert_same(0, _form_gives_pay(), 'the event, the e-mails and the campaigns name no contact: ' . $account);

		$state = $GLOBALS['_gives'];
		pg_assert_same(array(), $state['parts'], 'no contact is written or made, the account keeps its own: ' . $account);
		pg_assert_same(array(array(5, 137, 60)), $state['folders'], 'the account gets its folder: ' . $account);
		pg_assert_same(array(array(3, 10)), $state['codes'], 'the code is the record\'s own: ' . $account);
		pg_assert_same(array(), array_filter($state['kept']), 'nothing waits any more: ' . $account);
	}

	_form_gives_state(array('since' => array(80 => 500), 'sent' => 100));
	pg_assert_same(0, _form_gives_pay(), 'a form that gives nothing names no contact either');

	_form_gives_state(array('since' => array(80 => 500), 'sent' => 900));
	_form_gives_send(true);
	pg_assert_same(80, _form_gives_pay(), 'sent after the day');
	pg_assert_same(array(1, 80), array($GLOBALS['_gives']['parts'][0]['form']['membership'], $GLOBALS['_gives']['parts'][0]['sender']['contact_id']));
}

// The record alone names who gets it.
function test_form_gives_to_the_account_and_contact_of_the_record()
{
	_form_gives_state();
	_form_gives_send(true);
	_form_gives_pay(array('user_id' => 9, 'contact_id' => 90));
	pg_assert_same(array(9, 90), array($GLOBALS['_gives']['folders'][0][0], $GLOBALS['_gives']['parts'][0]['sender']['contact_id']));
	pg_assert_same(false, strpos(preg_replace('~//.*|/\*.*?\*/~s', '', pg_test_function_source('pg_form_gives_paid')), 'USER_'), 'whoever is signed in is not asked');

	// A typed address of an account: the record has no account.
	_form_gives_state();
	_form_gives_send(true, array(), array('user_id' => '', 'existing_user_found' => true));
	_form_gives_pay(array('user_id' => 0));
	pg_assert_same(array(array(), 80, true), array($GLOBALS['_gives']['folders'], $GLOBALS['_gives']['parts'][0]['sender']['contact_id'], $GLOBALS['_gives']['parts'][0]['sender']['existing_user_found']));

	pg_assert_same(array(137, 1), array(json_decode($GLOBALS['_gives']['kept'][31], true)['folder'], json_decode($GLOBALS['_gives']['kept'][31], true)['for_account']), 'the folder stays kept for that account');

	// An account and a contact deleted before the payment.
	_form_gives_state();
	_form_gives_send(true);
	$GLOBALS['_gives']['users'] = array();
	$GLOBALS['_gives']['contacts'] = array();
	_form_gives_pay();
	pg_assert_same(array(array(), array()), array($GLOBALS['_gives']['folders'], $GLOBALS['_gives']['parts']));
}

// The giving stands behind the one UPDATE that sets the paid mark.
function test_form_gives_once_with_the_paid_mark()
{
	$source = pg_test_function_source('pg_form_payment_mark_paid');
	$claim = strpos($source, "if (mysqli_affected_rows(db::\$con) <= 0) {\n        return false;");
	$gives = strpos($source, 'pg_form_gives_paid($row)');

	pg_assert_contains('forms.paid_at = 0', pg_form_payment_mark_paid_query(12, 1)['sql']);
	pg_assert_true(($claim !== false) && ($gives > $claim), 'only the call that set it');
	pg_assert_true($gives < strpos($source, "pg_announce('form.paid'"), 'before the event');
	pg_assert_true($gives < strpos($source, 'pg_cf_form_mails_send_for_record($row)'), 'and the e-mails, which carry the key code and the link');

	$calls = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/fn', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (substr((string) $file, -4) === '.php') {
			$calls += substr_count((string) file_get_contents((string) $file), '= pg_form_gives_paid(');
		}
	}

	pg_assert_same(1, $calls, 'one place gives');
}

function test_form_gives_double_opt_in_asks_after_the_payment()
{
	_form_gives_state();
	_form_gives_send(true, array('double_opt_in' => 1));
	pg_assert_same(0, $GLOBALS['_gives']['parts'][0]['form']['double_opt_in'], 'no link before the payment');
	_form_gives_pay();
	pg_assert_same(array(7, 1), array($GLOBALS['_gives']['parts'][0]['form']['contact_group_id'], $GLOBALS['_gives']['parts'][0]['form']['double_opt_in']), 'the group still waits for the click');
}

// custom_form.php hands over a submission that did not pass its quiz without
// membership, folder, group and offer.
function test_form_gives_keeps_the_quiz_rule_of_the_send()
{
	_form_gives_state();
	_form_gives_send(true, array('membership' => 0, 'private' => 0, 'contact_group_id' => 0, 'offer_id' => 0), array('contact_groups' => array()));
	pg_assert_same(array(), array_filter($GLOBALS['_gives']['kept']));
	_form_gives_pay();
	pg_assert_same(array(array(), array(), array()), array($GLOBALS['_gives']['codes'], $GLOBALS['_gives']['folders'], $GLOBALS['_gives']['parts']));
}

// The volunteer application of a completed form waits with the rest, for the
// programmes that were open at the send.
function test_form_gives_the_volunteer_application_at_the_payment()
{
	_form_gives_state(array('programmes' => array(4, 9)));
	_form_gives_send(true);
	pg_assert_same(array(), $GLOBALS['_gives']['parts'][0]['form']['volunteer_programmes'], 'no application at the send');
	$GLOBALS['_gives']['programmes'] = array();
	_form_gives_pay();
	pg_assert_same(array(4, 9), $GLOBALS['_gives']['parts'][0]['form']['volunteer_programmes'], 'paused since, and still given');
	_form_gives_pay();
	pg_assert_same(array(), $GLOBALS['_gives']['parts'], 'a second payment gives none');

	$nothing = array('membership' => 0, 'private' => 0, 'contact_group_id' => 0, 'offer_id' => 0);

	_form_gives_state(array('programmes' => array(4)));
	_form_gives_send(true, $nothing, array('contact_groups' => array()));
	_form_gives_pay();
	pg_assert_same(array(4), $GLOBALS['_gives']['parts'][0]['form']['volunteer_programmes'], 'the application alone');

	_form_gives_state(array('programmes' => array(4)));
	_form_gives_send(true, array('complete' => false) + $nothing, array('contact_groups' => array()));
	pg_assert_same(array(), array_filter($GLOBALS['_gives']['kept']), 'an incomplete form applies for nothing');

	_form_gives_state(array('programmes' => array(4)));
	_form_gives_send(false);
	pg_assert_false(isset($GLOBALS['_gives']['parts'][0]['form']['volunteer_programmes']), 'without a fee those open now, at once');
}

// The product's own contact part and application, with a database that keeps
// the programmes asked for.
function test_form_gives_applies_to_the_programmes_it_was_handed()
{
	if (!function_exists('PgFormGivesPart\\pg_form_contact_part')) {
		eval('namespace PgFormGivesPart;
			const MEMBERSHIP_CONTACT_GROUP_ID = 0;
			function pg_volunteer_ready() { return true; }
			function pg_volunteer_programme_decode($row) { return $row; }
			function pg_volunteer_application_values($answers, $fields) { return array("skills" => array(), "hours" => array()); }
			function pg_application_entry_answers($rows) { return array(); }
			function pg_volunteer_announce($event, $id) { }
			function pg_lead_tie($kind, $contact_id, $id) { }
			function pg_lead_became($kind, $contact_id, $id) { }
			function pg_fs_ask_by_mail($held, $asked, $may) { return false; }
			function pg_fs_global_opt_out($contact_id) { return false; }
			function pg_fs_resubscribe($double, $group, $own, $in) { return false; }
			function pg_fs_group_opt_in($contact_id, $group) { return null; }
			function output_error($text) { throw new \\RuntimeException($text); }
			function mysqli_insert_id($con) { return 1; }
			class db { public static $con = null; }
			function db_value($sql) { return 0; }
			function db_q($sql, $params) {
				if (strpos($sql, "INSERT INTO volunteers") !== false) { $GLOBALS["_gives_part"][] = array($params[0], $params[1], $params[2]); }
				return true;
			}
			function db_items($sql) {
				if (strpos($sql, "volunteer_programmes") === false) { return array(); }
				$rows = array(4 => "paused", 9 => "open", 12 => "open");
				$found = array();
				foreach ($rows as $id => $state) {
					$asked = preg_match("/id IN \\(([0-9, ]+)\\)/", $sql, $in) ? in_array((string) $id, explode(", ", $in[1]), true) : ((strpos($sql, "state = \'open\'") !== false) && ($state === "open"));
					if ($asked) { $found[] = array("id" => $id, "form_fields" => array()); }
				}
				return $found;
			}
			' . pg_test_function_source('pg_form_contact_part') . pg_test_function_source('pg_volunteer_application_record'));
	}

	foreach (array(
		'no fee: those open now'            => array(array(9, 12), array('complete' => true)),
		'a fee is owed: none'               => array(array(), array('complete' => true, 'volunteer_programmes' => array())),
		'paid: those of the send, paused too' => array(array(4, 9), array('complete' => true, 'after_payment' => true, 'volunteer_programmes' => array(4, 9))),
		'paid, none was open at the send'   => array(array(), array('complete' => true, 'after_payment' => true, 'volunteer_programmes' => array())),
		'an incomplete form'                => array(array(), array('complete' => false)),
	) as $what => $case) {
		$GLOBALS['_gives_part'] = array();
		\PgFormGivesPart\pg_form_contact_part($case[1] + array('page_id' => 4, 'form_id' => 31, 'reference_code' => 'AB12', 'contact_group_id' => 0, 'double_opt_in' => 0,
			'membership' => 0, 'membership_days' => 0, 'membership_start_page_id' => 0),
			array('user_id' => 5, 'contact_id' => 80, 'contact_groups' => array()),
			array('sql' => '', 'opt_in_asked' => false, 'sms_opt_in_asked' => false, 'sms_opt_in' => ''));
		pg_assert_same(array_map(function ($id) { return array($id, 80, 31); }, $case[0]), $GLOBALS['_gives_part'], $what);
	}
}

function test_form_gives_an_offer_to_whom_it_was_for_at_the_send()
{
	_form_gives_state();
	_form_gives_send(true, array('offer_eligibility' => 'new_contacts'));
	$GLOBALS['_gives']['known'] = true;
	_form_gives_pay();
	pg_assert_same(1, count($GLOBALS['_gives']['codes']), 'new when they sent it');

	_form_gives_state(array('other_codes' => 1));
	_form_gives_send(true, array('offer_eligibility' => 'new_contacts'));
	_form_gives_pay();
	pg_assert_same(array(), $GLOBALS['_gives']['codes'], 'another paid submission brought theirs');

	_form_gives_state(array('known' => true));
	_form_gives_send(true, array('offer_eligibility' => 'new_contacts'));
	_form_gives_pay();
	pg_assert_same(array(), $GLOBALS['_gives']['codes'], 'known when they sent it');

	pg_assert_true(pg_cf_quiz_only_failed(array(array('quiz_score' => null, 'waits' => '1')), 0), 'an unpaid try makes nobody known');
	pg_assert_false(pg_cf_quiz_only_failed(array(array('quiz_score' => null, 'waits' => '0')), 0), 'a paid one does');
}

function test_form_gives_no_marketing_yes_over_a_later_refusal()
{
	_form_gives_state(array('refused' => true));
	_form_gives_send(true, array(), array('own_contact' => true));
	_form_gives_pay();
	pg_assert_same(array(false, false), array($GLOBALS['_gives']['parts'][0]['sender']['own_contact'], $GLOBALS['_gives']['parts'][0]['sender']['new_contact']));
}

function test_form_gives_says_when_it_could_not_keep()
{
	_form_gives_state(array('writes' => false));
	_form_gives_send(true);
	pg_assert_same(1, count($GLOBALS['_gives']['log']));
}

function test_form_gives_a_membership_never_shorter()
{
	pg_assert_same(array('member_id' => 'AB12', 'expiration_date' => '2027-01-24'), pg_form_membership_after_payment(array('member_id' => '', 'expiration_date' => '0000-00-00'), 'AB12', '2027-01-24'), 'no member yet');
	pg_assert_same(array('member_id' => 'M1', 'expiration_date' => '2027-06-01'), pg_form_membership_after_payment(array('member_id' => 'M1', 'expiration_date' => '2027-06-01'), 'AB12', '2027-01-24'), 'a later end stays');
	pg_assert_same(array('member_id' => 'M1', 'expiration_date' => '2027-01-24'), pg_form_membership_after_payment(array('member_id' => 'M1', 'expiration_date' => '2026-01-01'), 'AB12', '2027-01-24'), 'an ended one starts again');
	pg_assert_same(array('member_id' => 'M1', 'expiration_date' => '0000-00-00'), pg_form_membership_after_payment(array('member_id' => 'M1', 'expiration_date' => '0000-00-00'), 'AB12', '2027-01-24'), 'no end stays so');
	pg_assert_same('0000-00-00', pg_form_membership_after_payment(array('member_id' => 'M1', 'expiration_date' => null), 'AB12', '2027-01-24')['expiration_date']);
}

// A fee of 0 owes nothing (pg_form_fee() answers null), for a form sent in
// one go and for one saved for later.
function test_form_gives_both_doors_tell_of_the_fee()
{
	pg_assert_contains("'fee_owed'                 => (\$form_fee !== null),", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php'));
	pg_assert_contains("\$check['outcome'], \$check['fee'] !== null)", pg_test_function_source('pg_form_finish'));
	pg_assert_contains("'fee_owed'       => \$fee_owed,", pg_test_function_source('pg_form_finish_give'));
	pg_assert_contains('pg_form_finish_staff_keep(', pg_test_function_source('pg_form_finish_staff_fee'), 'a draft staff completed');
}

function test_form_gives_a_draft_staff_typed_gives_its_typist_nothing()
{
	pg_assert_true(pg_form_finish_typed_by_staff('0', '0', 'yes'));
	pg_assert_true(pg_form_finish_typed_by_staff('0', '3', 'yes'));
	pg_assert_false(pg_form_finish_typed_by_staff('0', '3', 'no'), 'a visitor whose address could not be kept');
	pg_assert_false(pg_form_finish_typed_by_staff('2130706433', '0', 'yes'), 'staff who filled in the form on the site');
}

function test_form_gives_no_folder_that_was_deleted_since()
{
	_form_gives_state();
	_form_gives_send(true);
	$GLOBALS['_gives']['folder'] = '';
	_form_gives_pay();

	pg_assert_same(array(), $GLOBALS['_gives']['folders'], 'the folder');
	pg_assert_same(1, count($GLOBALS['_gives']['codes']), 'the rest is given');
}

// What is kept is emptied once it is given; a giving that broke off is read by staff.
function test_form_gives_names_a_paid_record_whose_giving_broke_off()
{
	$record = array('order_id' => 9, 'paid_at' => 100, 'fee_ended' => '', 'user_id' => 5, 'user_role' => 3, 'member_id' => '');
	$folder = array('folder' => 137, 'at' => 100);
	$member = array('member_days' => 30, 'at' => 100);

	foreach (array(
		'the folder never came'       => array(true, $folder, array(), false),
		'the membership never came'   => array(true, $member, array(), false),
		'a contact without account'   => array(true, $member, array('user_id' => null, 'user_role' => null), false),
		'only a group or a key code'  => array(true, array('group' => 7, 'at' => 100), array(), false),
		'nothing is kept'             => array(false, array(), array(), false),
		'not paid'                    => array(false, $folder, array('paid_at' => 0), false),
		'refunded'                    => array(false, $folder, array('fee_ended' => 'refunded'), false),
		'the folder given by hand'    => array(false, $folder, array(), true),
		'the member number, by hand'  => array(false, $member, array('member_id' => 'M1'), false),
		'waits for the link'          => array(false, $folder + array('for_account' => 1), array('user_id' => null, 'user_role' => null), false),
		'broke off after the link'    => array(true, $folder + array('for_account' => 1), array(), false),
		'one of the two by hand'      => array(true, $folder + $member, array(), true),
	) as $what => $case) {
		_form_gives_state(array('record' => $case[2] + $record, 'kept' => array(31 => $case[1] ? json_encode($case[1]) : null), 'access' => $case[3]));
		pg_assert_same($case[0], \PgFormGives\pg_form_account_gift_missing(31), $what);
	}

	_form_gives_state(array('record' => array('user_id' => null, 'user_role' => null) + $record, 'kept' => array(31 => json_encode($folder + array('for_account' => 1))), 'address_account' => 0));
	pg_assert_true(\PgFormGives\pg_form_account_gift_missing(31), 'the address has no account any more, so no link can give it');

	_form_gives_state(array('record' => $record));
	_form_gives_send(true);
	pg_assert_false($GLOBALS['_gives']['kept'][31] === null, 'kept at the send');
	_form_gives_pay();
	pg_assert_same(null, $GLOBALS['_gives']['kept'][31], 'emptied by the giving');
	pg_assert_false(\PgFormGives\pg_form_account_gift_missing(31), 'given');
}

// What the payment had to leave out stays readable for staff; nothing waits.
function test_form_gives_keeps_what_the_payment_could_not_give()
{
	_form_gives_state(array('offer_off' => true, 'folder_left' => true));
	_form_gives_send(true);
	_form_gives_pay();
	pg_assert_same(array('waits' => array(), 'not_given' => array('offer_off' => 3, 'folder_left' => 137)), \PgFormGives\pg_form_gives_column(31));
	pg_assert_same(array(), \PgFormGives\pg_form_gives_kept(31), 'nothing waits');

	_form_gives_state(array('offer_off' => true));
	_form_gives_send(true, array(), array('user_id' => 0, 'existing_user_found' => true));
	_form_gives_pay(array('user_id' => 0));
	$column = \PgFormGives\pg_form_gives_column(31);
	pg_assert_same(array(array('offer_off' => 3), 137, 1), array($column['not_given'], $column['waits']['folder'], $column['waits']['for_account']), 'beside what waits for the account');

	_form_gives_state();
	_form_gives_send(true);
	_form_gives_pay();
	pg_assert_same(null, $GLOBALS['_gives']['kept'][31], 'all was given');
}
