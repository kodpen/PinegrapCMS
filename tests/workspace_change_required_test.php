<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A change card leaves no record without a field its kind requires
 * (ws_change_required_refusal() in includes/workspace/changes.php), for one
 * record as for many, and says how many filled fields it empties for good
 * (change_way_back.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Asked before anything of the kind itself is read, so each one is refused
// with its field named as its screen names it.
function test_workspace_change_required_refuses_one_record()
{
	$viewer = array('id' => 1, 'role' => 0, 'member' => true);
	$asked = 0;

	foreach (ws_change_types() as $type => $kind) {
		$required = array_values((array) ($kind['required'] ?? array()));

		if (!in_array('update', $kind['actions'], true) || (count($required) !== 1)) {
			continue;
		}

		$label = ws_change_field($kind, $required[0])[2];
		$said = lang(array('string' => '{var:1} is required', 'vars' => array($label)));
		pg_assert_same($said, ws_change_check($viewer, $type, 'update', array('id' => 5), array($required[0] => '')), $type);
		$asked++;
	}

	foreach (array('product', 'product_group', 'calendar_event', 'task') as $type) {
		pg_assert_true(isset(ws_change_types()[$type]), $type . ' is of the kinds asked');
	}

	pg_assert_true($asked >= 4, 'kinds asked: ' . $asked);
	pg_assert_same('', ws_change_required_refusal('product', array('name' => 'MUG'), array('name' => 'CUP', 'brand' => '')), 'another code, and a field that may be empty');
	pg_assert_same('', ws_change_required_refusal('note', array('title' => 'a', 'body' => 'b'), array('title' => '', 'body' => '')), 'a note may be emptied, as on its screen');
}

function test_workspace_change_required_keeps_who_a_contact_is()
{
	$viewer = array('id' => 1, 'role' => 0);
	$contact = array('id' => 5, 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'company' => 'Acme', 'email_address' => 'ada@example.com', 'mobile_phone' => '');
	$bare = array('first_name' => '', 'last_name' => '', 'company' => '', 'email' => '');

	pg_assert_same(pg_contact_identity_message(), ws_change_check($viewer, 'contact', 'update', $contact, $bare), 'nothing is left that says who it is');
	pg_assert_same('', ws_change_check($viewer, 'contact', 'update', $contact, array_slice($bare, 0, 3)), 'the address is left');
	pg_assert_same('', ws_change_check($viewer, 'contact', 'update', $contact, array('phone' => '+1 555 0100') + $bare), 'a phone number is given with it');
	pg_assert_same('', ws_change_check($viewer, 'contact', 'update', array('mobile_phone' => '+1 555 0100') + $contact, $bare), 'the phone number it has is left');
	pg_assert_same('', ws_change_check($viewer, 'contact', 'delete', $contact, array()), 'a deletion empties nothing');
}

// The proposal, the apply and each record of a bulk change ask the one check.
function test_workspace_change_required_is_one_rule()
{
	pg_assert_contains('ws_change_required_refusal($type, $record, (array) $values)', pg_test_function_source('ws_change_check'));

	foreach (array('ws_changes_input', 'ws_change_apply_record_check', 'ws_bulk_step') as $function) {
		pg_assert_contains('ws_change_check(', pg_test_function_source($function), $function);
	}

	pg_assert_contains('ws_change_check(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reach.php'));
}

function test_workspace_change_required_card_counts_what_it_empties()
{
	$types = ws_change_types();
	$row = array('record_type' => 'contact', 'action' => 'update', 'record_id' => 5);
	$item = function ($name, $from, $to) {
		return array('name' => $name, 'from' => $from, 'to' => $to);
	};
	$line = function ($fields, $change = array()) use ($row, $types) {
		$change += $row;

		return ws_change_empties_line($change + array('fields' => json_encode($fields)), $types, $fields);
	};

	pg_assert_same(ws_change_empties_said(2), $line(array($item('title', 'Editor', ''), $item('description', 'Long', ''), $item('city', 'Izmir', 'Ankara'))));
	pg_assert_same(ws_change_empties_said(1), $line(array($item('expiration_date', '2027-01-01', ''))), 'a date is a filled field too');
	pg_assert_same('', $line(array($item('city', 'Izmir', 'Ankara'), $item('expiration_date', '0000-00-00', ''))), 'nothing emptied');
	pg_assert_same('', $line(array($item('title', 'Editor', '')), array('action' => 'delete')), 'a deletion has its own words');
	pg_assert_same(ws_change_empties_said(1), $line(array($item('answers', array('City' => 'Izmir', 'Note' => 'x'), array('City' => 'Izmir', 'Note' => ''))), array('record_type' => 'form')), 'each answer counts');
	pg_assert_same('', ws_change_empties_said(0));
	pg_assert_contains('1', ws_change_empties_said(1));

	// The channel's card and the assistant's column both ask with it.
	pg_assert_contains('change.bulk.empties', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	pg_assert_contains('ws_change_press_asks($change)', pg_test_function_source('ws_talk_change_card'));
	pg_assert_contains(ws_change_empties_said(2), ws_change_press_asks(array('status' => 'pending', 'action' => 'bulk', 'bulk' => array('total' => 2, 'empties' => ws_change_empties_said(2)))));
}

// A new record's required field may hold a list (a cart quote's products): it
// is asked for an entry, and never turned into a text, which PHP warns of. The
// cart quote's kind waits for its tables, so a task stands in for it.
function test_workspace_change_required_asks_a_list_for_an_entry()
{
	$said = lang(array('string' => '{var:1} is required', 'vars' => array('title')));
	$warned = array();
	$answers = array();

	set_error_handler(function ($number, $message) use (&$warned) {
		$warned[] = $message;

		return true;
	});

	foreach (array('one' => array('203 x 10'), 'none' => array(), 'blank' => array('', ' '), 'last' => array('', '203'), 'text' => '203', 'empty text' => ' ') as $name => $lines) {
		$answers[$name] = ws_change_create_check('task', array(array('name' => 'title', 'from' => null, 'to' => $lines)));
	}

	$answers['not given'] = ws_change_create_check('task', array(array('name' => 'due_date', 'from' => null, 'to' => '2030-01-01')));
	restore_error_handler();

	pg_assert_same(array(), $warned, 'no warning');
	pg_assert_same(array('one' => '', 'none' => $said, 'blank' => $said, 'last' => '', 'text' => '', 'empty text' => $said, 'not given' => $said), $answers);
	pg_assert_true(ws_change_value_filled(array(array('product_id' => 5))), 'an entry of several values');
	pg_assert_true(ws_change_value_filled(0) && ws_change_value_filled('0'), 'a nought is a value');
	pg_assert_true(!ws_change_value_filled(array(array(), array(''))), 'entries that hold nothing');
}
