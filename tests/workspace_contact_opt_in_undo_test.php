<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail opt-in on Undo of a contact change
 * (includes/workspace/contact_opt_in_undo.php) and on a contact made in the
 * Workspace or through the API.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_opt_in_undo.php');

function _contact_opt_in_source($file, $function)
{
	preg_match('/^function ' . $function . '\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $found);

	return trim((string) preg_replace('/\s+/', ' ', $found[0] ?? ''));
}

// What the write switched, and only that; the contact itself always.
function test_contact_opt_in_switched()
{
	$before = array(
		4 => array('opt_in' => '1', 'timestamp' => '10'),
		5 => array('opt_in' => '0', 'timestamp' => '20'),
		6 => array('opt_in' => '1', 'timestamp' => '30'),
		7 => array('opt_in' => '1', 'timestamp' => '40'),
	);
	$after = $before;
	$after[4] = array('opt_in' => '0', 'timestamp' => '99');
	$after[6]['opt_in'] = '0';

	pg_assert_same(
		array('was' => array(4 => 1, 6 => 1), 'stamps' => array(4 => 99, 5 => 20, 6 => 30)),
		ws_contact_opt_in_switched($before, $after, 4));

	$after[4]['opt_in'] = '1';
	pg_assert_same(array(4 => 1, 6 => 1), ws_contact_opt_in_switched($before, $after, 4)['was'], 'the contact, also as it was');

	// A new contact had no opt-in to give back.
	unset($before[4]);
	pg_assert_same(array(6 => 1), ws_contact_opt_in_switched($before, $after, 4)['was']);
}

function test_contact_opt_in_back()
{
	pg_assert_same(1, ws_contact_opt_in_back(1, 0, true, false, false), 'switched off, nobody answered');
	pg_assert_same(0, ws_contact_opt_in_back(1, 0, false, false, false), 'not certain');
	pg_assert_same(0, ws_contact_opt_in_back(1, 0, true, false, true), 'the address refused');
	pg_assert_same(0, ws_contact_opt_in_back(1, 1, true, true, true), 'refused in an old mail while the contact was away');
	pg_assert_same(0, ws_contact_opt_in_back(0, 0, true, true, false), 'off before the change: never switched on');
	pg_assert_same(0, ws_contact_opt_in_back(0, 1, true, false, false), 'switched on by the change');
	pg_assert_same(1, ws_contact_opt_in_back(0, 1, false, true, false), 'a yes since stands');
	pg_assert_same(1, ws_contact_opt_in_back(1, 1, false, false, false), 'nothing to do');
}

function test_contact_opt_in_answers()
{
	$row = function ($id, $status, $at, $purpose = 'marketing') {
		return array('id' => (string) $id, 'created_at' => (string) $at, 'channel' => 'email', 'purpose' => $purpose, 'status' => $status);
	};

	pg_assert_same(array('since' => '', 'refused' => false), ws_contact_opt_in_answers(array(), 5));
	pg_assert_same(array('since' => '', 'refused' => true), ws_contact_opt_in_answers(array($row(3, 'refused', 100)), 5), 'a refusal before: another press writes no row');
	pg_assert_same(array('since' => '', 'refused' => false), ws_contact_opt_in_answers(array($row(4, 'granted', 200), $row(3, 'refused', 100)), 5));
	pg_assert_same('refused', ws_contact_opt_in_answers(array($row(4, 'granted', 200), $row(6, 'refused', 50)), 5)['since'], 'an older time from İYS, written since');
	pg_assert_same('', ws_contact_opt_in_answers(array($row(6, 'refused', 300, 'group:2')), 5)['since'], 'a list is not the opt-in');
	pg_assert_same(array('since' => '', 'refused' => false), ws_contact_opt_in_answers(array($row(6, 'refused', 300), $row(4, 'granted', 200)), 5, array(6)), 'the row the change itself wrote is no answer');
	pg_assert_same('refused', ws_contact_opt_in_answers(array($row(7, 'refused', 400), $row(6, 'refused', 300)), 5, array(6))['since'], 'one written after it is');
}

function test_contact_opt_in_untouched()
{
	$rows = array(4 => array('opt_in' => '0', 'timestamp' => '99'), 5 => array('opt_in' => '1', 'timestamp' => '7'));

	pg_assert_same(true, ws_contact_opt_in_untouched($rows, array(4 => 99), array()));
	pg_assert_same(false, ws_contact_opt_in_untouched($rows, array(4 => 98), array()), 'written since');
	pg_assert_same(true, ws_contact_opt_in_untouched($rows, array(4 => 98), array(4 => true)), 'by another Workspace change');
	pg_assert_same(false, ws_contact_opt_in_untouched($rows, array(), array(4 => true)), 'a contact opted out since');
}

// The Undo has written its own time on the change before it reads this.
function test_contact_opt_in_explained_leaves_the_undone_change_out()
{
	$explained = _contact_opt_in_source('includes/workspace/contact_opt_in_undo.php', 'ws_contact_opt_in_explained');

	pg_assert_contains("WHERE id <> '\" . (int) \$change_id . \"' AND record_type = 'contact'", $explained);
	pg_assert_contains("ws_contact_opt_in_explained(\$rows, \$journal['stamps'], (int) \$change['id'])", _contact_opt_in_source('includes/workspace/contact_opt_in_undo.php', 'ws_contact_opt_in_plan'));
}

function test_contact_opt_in_kept()
{
	$journal = array('was' => array(4 => 1), 'stamps' => array(4 => 99), 'consent' => 5, 'audit' => 6);

	pg_assert_same($journal, ws_contact_opt_in_kept(json_decode((string) json_encode(array(array('name' => 'phone'), array('name' => 'email', 'opt_in_was' => $journal))), true)));
	pg_assert_same(null, ws_contact_opt_in_kept(array(array('name' => 'email'))), 'applied before the journal');
	pg_assert_same(null, ws_contact_opt_in_kept(array(array('name' => 'email', 'opt_in_was' => array('was' => array())))), 'half of one');
}

// An unsubscribe between the reading and the write stamped the contact.
function test_contact_opt_in_set_sql()
{
	pg_assert_same("opt_in = IF(timestamp = '99', '1', opt_in)", ws_contact_opt_in_set_sql(array('own' => 1, 'stamp' => 99)));
	pg_assert_same("opt_in = '0'", ws_contact_opt_in_set_sql(array('own' => 0, 'stamp' => 99)));
}

// A new contact keeps the opt-out of its address, before it is announced and
// before its audit line is written.
function test_new_contact_keeps_the_opt_out_of_its_address()
{
	$write = _contact_opt_in_source('includes/workspace/changes.php', 'ws_change_write_contact');
	$kept = strpos($write, 'ws_change_contact_address_kept($id, array(), $values);');

	pg_assert_true($kept !== false, 'the Workspace');
	pg_assert_true($kept < strpos($write, 'pg_announce_contact_created('), 'before the announcement');

	$api = _contact_opt_in_source('includes/api/resources/customers.php', 'api_customers_create');
	$kept = strpos($api, 'pg_email_keep_opt_out($id, (string)$params[\'email\'], false, false, false);');

	pg_assert_true($kept !== false, 'the API');
	pg_assert_contains('$asked = (api_customer_opt_in_sent($params) !== null);', $api);
	pg_assert_contains("if (!\$asked && isset(\$params['email'])) {", $api, 'only without an opt_in of its own');
	pg_assert_true($kept < strpos($api, "pg_audit_record('create', 'contacts', \$id);"), 'before its audit line');
}

// The status given again to a contact that has it leaves a trace.
function test_bulk_opt_in_stamps_the_contact()
{
	pg_assert_contains('UPDATE contacts SET opt_in = ?" . pg_contact_answered_sql() . ", timestamp = UNIX_TIMESTAMP() WHERE id = ?', _contact_opt_in_source('includes/forms/contact_form.php', 'pg_contact_bulk_set_opt_in'));
}
