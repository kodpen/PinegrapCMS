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

// pg_record_sender_leave() and the account lookup with the database answered
// here. $GLOBALS['_sender']: address (the record's, stored), users (rows by
// id, with 'proven'), record (over the sample one), sql (what was written).
function _record_sender_load()
{
	if (function_exists('PgRecordSender\\pg_record_sender_leave')) {
		return;
	}

	$source = '';

	foreach (array('pg_record_sender_account_of', 'pg_record_sender_leave') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	eval('namespace PgRecordSender;
		function pg_proven_email_address($user_id, $email) {
			$row = $GLOBALS["_sender"]["users"][(int) $user_id] ?? null;
			return ($row && $row["proven"]) ? trim((string) $email) : "";
		}
		function pg_user_enabled_sql($alias = "") { return ""; }
		function pg_record_sender($form_id) { return $GLOBALS["_sender"]["record"]; }
		function pg_record_sender_addresses($form_id) { return array(5 => $GLOBALS["_sender"]["address"]); }
		function pg_record_sender_is_staff($sender) { return false; }
		function pg_record_sender_follow($form_id, $page_id) { $GLOBALS["_sender"]["sql"][] = "follow"; }
		function log_activity($text, $user) { $GLOBALS["_sender"]["log"][] = array($text, $user); }
		function db_value($sql) { return "Repairs"; }
		function db_items($sql) {
			return array_filter($GLOBALS["_sender"]["users"], function ($row) {
				return \pg_email_address_matches($row["user_email"], $GLOBALS["_sender"]["address"]);
			});
		}
		function db_item($sql) {
			preg_match("/user_id = \'(\d+)\'/", $sql, $id);
			return $GLOBALS["_sender"]["users"][(int) $id[1]];
		}
		function db($sql) { $GLOBALS["_sender"]["sql"][] = $sql; return !$GLOBALS["_sender"]["fails"]; }
		' . $source);
}

function _record_sender_leave($address, array $record = array(), $sender_id = 7, $fails = false)
{
	_record_sender_load();
	$user = function ($id, $name, $email, $contact, $proven) {
		return array('user_id' => $id, 'user_username' => $name, 'user_email' => $email, 'user_contact' => $contact, 'proven' => $proven);
	};
	$GLOBALS['_sender'] = array(
		'address' => $address,
		'fails'   => $fails,
		'sql'     => array(),
		'log'     => array(),
		'users'   => array(
			7  => $user(7, 'jonas', 'jonas@example.de', 70, true),
			8  => $user(8, 'marie', 'Marie@example.fr', 80, true),
			9  => $user(9, 'nora', 'nora@example.no', 90, false),
			10 => $user(10, 'twin1', 'twins@example.org', 0, true),
			11 => $user(11, 'twin2', 'twins@example.org', 0, true),
		),
		'record'  => $record + array('id' => 31, 'page_id' => 4, 'user_id' => 7, 'contact_id' => 70, 'reference_code' => 'AB12', 'user_username' => 'jonas', 'user_email' => 'jonas@example.de', 'user_contact' => 70),
	);

	return \PgRecordSender\pg_record_sender_leave(31, $sender_id, 'clerk');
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
	$sql = $GLOBALS['_sender']['sql'];

	pg_assert_same(array('state' => 'moved', 'user_id' => 8, 'staff' => false), $left);
	pg_assert_contains("SET user_id = '8', contact_id = '80'", $sql[1], 'with the account, its own contact');
	pg_assert_contains("(user_id = '7')", $sql[1], 'only while the record is still the account\'s');
	pg_assert_contains('DELETE FROM watchers', $sql[0]);
	pg_assert_contains("(item_id = '31')", $sql[0]);
	pg_assert_contains("(user_id = '7')", $sql[0]);
	pg_assert_contains('jonas@example.de', $sql[0], 'also a follower by address');
	pg_assert_same('follow', $sql[2], 'the new account follows its own thread');
	pg_assert_same(1, count($GLOBALS['_sender']['log']));
	pg_assert_same('clerk', $GLOBALS['_sender']['log'][0][1]);
	pg_assert_contains('marie', $GLOBALS['_sender']['log'][0][0]);
}

function test_record_sender_no_account_until_the_address_is_proven()
{
	foreach (array('nora@example.no' => 'not proven', 'guest@example.jp' => 'no account', 'twins@example.org' => 'two accounts', '' => 'emptied') as $address => $label) {
		pg_assert_same(array('state' => 'moved', 'user_id' => 0, 'staff' => false), _record_sender_leave($address), $label);
		pg_assert_contains("SET user_id = '0', contact_id = '0'", $GLOBALS['_sender']['sql'][1], $label);
		pg_assert_false(in_array('follow', $GLOBALS['_sender']['sql'], true), $label);
	}
}

function test_record_sender_what_is_left_alone()
{
	pg_assert_same('kept', _record_sender_leave('JONAS@example.de')['state'], 'the new address is its own');
	pg_assert_same(array(), $GLOBALS['_sender']['sql']);

	pg_assert_same('gone', _record_sender_leave('marie@example.fr', array(), 8)['state'], 'the record names another account by now');
	pg_assert_same(array(), $GLOBALS['_sender']['sql']);

	_record_sender_leave('marie@example.fr', array('contact_id' => 55));
	pg_assert_false(strpos($GLOBALS['_sender']['sql'][1], 'contact_id') !== false, 'a record filled in for somebody else keeps that contact');

	pg_assert_same('failed', _record_sender_leave('marie@example.fr', array(), 7, true)['state']);
	pg_assert_same(array(), $GLOBALS['_sender']['log'], 'nothing is logged as done');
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
}

function test_record_sender_texts_say_what_happened()
{
	$texts = function ($state, $user_id = 0, $staff = false) {
		return array_map('strlen', pg_record_sender_texts(array('state' => $state, 'user_id' => $user_id, 'staff' => $staff), 'jonas'));
	};

	foreach (array(array('moved', 0, false), array('moved', 8, false)) as $args) {
		pg_assert_true(($texts(...$args)['notice'] > 0) && ($texts(...$args)['warning'] === 0));
	}

	foreach (array(array('moved', 0, true), array('kept', 7, false), array('failed', 7, false)) as $args) {
		pg_assert_true(($texts(...$args)['notice'] === 0) && ($texts(...$args)['warning'] > 0), $args[0]);
	}

	pg_assert_same(array('notice' => 0, 'warning' => 0), $texts('gone'));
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
