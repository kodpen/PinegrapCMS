<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/email_address_moved.php and the saves that use it:
 * what goes with a person whose e-mail address changes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
}

function _email_moved_run($call, array $args, array $values = array(), array $items = array(), array $missing = array())
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/email_address_moved_run.php') . ' '
		. escapeshellarg((string) json_encode(array('call' => $call, 'args' => $args, 'values' => $values, 'items' => $items, 'missing' => $missing))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	return is_array($seen) ? $seen : array('answer' => $output, 'writes' => array(), 'audit' => array(), 'reads' => array());
}

function _email_moved_source($file)
{
	return (string) preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

function test_email_given_only_for_an_address_not_held()
{
	pg_assert_true(pg_email_given('old@example.com', 'new@example.com'), 'another address');
	pg_assert_true(pg_email_given(null, 'new@example.com'), 'none before');
	pg_assert_false(pg_email_given('old@example.com', ' OLD@Example.com '), 'letter case and spaces');
	pg_assert_false(pg_email_given('old@example.com', ''), 'emptied');
}

function test_email_opt_in_answered_only_when_it_differs()
{
	pg_assert_false(pg_email_opt_in_answered('1', '1'), 'left on');
	pg_assert_false(pg_email_opt_in_answered(0, ''), 'left off: an unticked box posts nothing');
	pg_assert_false(pg_email_opt_in_answered('1', null), 'not written');
	pg_assert_true(pg_email_opt_in_answered('0', '1'), 'switched on');
	pg_assert_true(pg_email_opt_in_answered('1', '0'), 'switched off');
}

// One opted-out contact of the address opts all of them out; with none, nothing is written.
function test_email_keep_opt_out_wins()
{
	$seen = _email_moved_run('pg_email_keep_opt_out', array(4, "o'neil@example.com"), array(1));

	pg_assert_same(true, $seen['answer'], 'opted out');
	pg_assert_same(array("UPDATE contacts SET opt_in = '0' WHERE (email_address = 'o\\'neil@example.com') AND (opt_in = '1')"), $seen['writes'], 'the write');
	pg_assert_same(array(array('panel', array(9))), $seen['audit'], 'the contact written has its line from the caller');

	$seen = _email_moved_run('pg_email_keep_opt_out', array(4, 'a@example.com', true), array(1));
	pg_assert_same(array(array('site', array(9))), $seen['audit'], 'a visitor\'s change');

	foreach (array(array(4, 'a@example.com'), array(4, ' ')) as $args) {
		$seen = _email_moved_run('pg_email_keep_opt_out', $args, array(0));
		pg_assert_same(false, $seen['answer'], 'no opt-out');
		pg_assert_same(array(), $seen['writes'], 'nothing written');
	}
}

// Staff who give a contact the address of somebody who unsubscribed do not
// subscribe that address again, unless they turn the switch themselves.
function test_staff_address_change_keeps_the_address_opted_out()
{
	$edit = _email_moved_source('edit_contact.php');
	pg_assert_contains("if (pg_email_given(\$stored_contact['email_address'] ?? '', \$_POST['email_address']) && !pg_email_opt_in_answered(\$stored_contact['opt_in'] ?? 0, \$columns['opt_in'])) { pg_email_keep_opt_out((int) \$contact_id, \$_POST['email_address']); } else { pg_contact_form_sync_opt_in(", $edit, 'Edit Contact');

	$list = _email_moved_source('includes/fn/contact_list_edit.php');
	pg_assert_contains("if (\$field === 'opt_in') { pg_contact_form_sync_opt_in(", $list, 'the list passes on a switched opt-in');
	pg_assert_contains("} elseif (\$field === 'email') { pg_email_keep_opt_out(\$contact_id, (string) \$after['email_address']); }", $list, 'the list keeps the opt-out');

	$api = _email_moved_source('includes/api/resources/customers.php');
	pg_assert_contains("if ((api_customer_opt_in_sent(\$params) === null) && pg_email_given(\$existing['email_address'], \$email)) { pg_email_keep_opt_out(\$id, \$email); }", $api, 'the API without opt_in');
	pg_assert_contains("api_customer_reachable_or_fail(\$id, 'contacts.id, contacts.lead_source, contacts.email_address')", $api, 'the stored address is read');
}

// A signed-in member who moves to an address with a contact of its own: an
// opt-out on either side holds for the address, a box ticked just now is the
// member's answer, and a box that only stood ticked is not recorded as one.
function test_member_address_change_keeps_an_unsubscribe()
{
	$source = _email_moved_source('email_preferences.php');

	pg_assert_contains("\$stored_opt_in = (int) db_value(\"SELECT opt_in FROM contacts WHERE id = '\" . (int) \$contact_id . \"'\");", $source, 'the opt-in before the save');
	pg_assert_contains("if ( (\$user_id > 0) && pg_email_given(\$current_email_address, \$liveform->get_field_value('email_address')) && !((\$opt_in_saved === '1') && pg_email_opt_in_answered(\$stored_opt_in, \$opt_in_saved)) ) { \$address_opted_out = pg_email_keep_opt_out((int) \$contact_id, \$liveform->get_field_value('email_address'), true); }", $source, 'the address keeps its opt-out');
	pg_assert_contains("if (pg_sw_posted_control(\$pg_controls, 'opt_in') && !(\$address_opted_out && (\$opt_in_saved === '1'))) {", $source, 'no yes is recorded for it');

	$affiliate = _email_moved_source('affiliate_sign_up_form.php');
	pg_assert_contains("if (pg_email_given(\$contact_email_address, \$liveform->get_field_value('email_address'))) { pg_email_keep_opt_out((int) \$contact_id, \$liveform->get_field_value('email_address'), true); }", $affiliate, 'the affiliate sign-up');
}
