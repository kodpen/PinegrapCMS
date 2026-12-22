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
	pg_assert_contains("} elseif (\$field === 'email') { pg_email_keep_opt_out(\$contact_id, (string) \$after['email_address']); pg_email_move_waiting_mail(\$stored['email_address'], \$after['email_address']); }", $list, 'the list keeps the opt-out');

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

function test_email_moved_from_reads_only_moves_off_the_address()
{
	$row = function ($id, $before, $after) {
		return array('entity_id' => (string) $id, 'before_json' => json_encode($before), 'after_json' => json_encode($after));
	};
	$rows = array(
		$row(3, array('email_address' => 'Old@example.com'), array('email_address' => 'new@example.com')),
		$row(3, array('email_address' => 'old@example.com'), array('email_address' => 'third@example.com')),
		$row(5, array('email_address' => 'not-old@example.com'), array('email_address' => 'new@example.com')),
		$row(6, array('website' => 'old@example.com'), array('website' => '')),
		$row(7, array('email_address' => 'old@example.com'), array('email_address' => '')),
		array('entity_id' => '8', 'before_json' => null, 'after_json' => '{'),
	);

	pg_assert_same(array(3), pg_email_moved_from_in($rows, 'old@example.com'), 'the contact that moved, once');
	pg_assert_same(array(), pg_email_moved_from_in(false, 'old@example.com'), 'a failed read');
}

// The unsubscribe button of a mail sent before the person changed the address.
function test_one_click_unsubscribe_follows_the_person_to_the_new_address()
{
	$moved = array('entity_id' => 3, 'before_json' => '{"email_address":"old_a@example.com"}', 'after_json' => '{"email_address":"new@example.com"}');

	$seen = _email_moved_run('pg_email_unsubscribe_addresses', array('old_a@example.com'), array(0), array(array($moved), array(array('email_address' => 'latest@example.com'))));
	pg_assert_same(array('latest@example.com'), $seen['answer'], 'where the contact is now');
	pg_assert_contains("(source = 'site')", $seen['reads'][0], 'only a move the person made');
	pg_assert_contains("LIKE '%old\\\\_a@example.com%'", $seen['reads'][0], 'the address escaped for LIKE');
	pg_assert_contains('id IN (3)', $seen['reads'][1], 'that contact');

	$seen = _email_moved_run('pg_email_unsubscribe_addresses', array('old_a@example.com'), array(1));
	pg_assert_same(array('old_a@example.com'), $seen['answer'], 'a contact has the address: it is meant');

	$seen = _email_moved_run('pg_email_unsubscribe_addresses', array('old_a@example.com'), array(0), array(array()));
	pg_assert_same(array('old_a@example.com'), $seen['answer'], 'nobody moved');

	$seen = _email_moved_run('pg_email_unsubscribe_addresses', array('old_a@example.com'), array(0), array(), array('audit_log.'));
	pg_assert_same(array('old_a@example.com'), $seen['answer'], 'no audit table');

	pg_assert_contains('foreach (pg_email_unsubscribe_addresses($one_click_address) as $one_click_target) {', _email_moved_source('email_preferences.php'), 'the one-click handler');
}

// An account's coming bookings made with its old address: the reminder and
// the link that cancels the booking no longer go to the old mailbox.
function test_account_address_change_takes_its_coming_bookings()
{
	$seen = _email_moved_run('pg_email_move_bookings', array(7, 'old@example.com', "n'ew@example.com", 1000));
	pg_assert_same(array("UPDATE bookings SET email = 'n\\'ew@example.com' WHERE (user_id = '7') AND (email = 'old@example.com') AND (end_at > '1000') AND (status IN ('held', 'requested', 'confirmed'))"), $seen['writes'], 'the account\'s own, still to come, made with the old address');

	foreach (array(
		'no account' => array(array(0, 'old@example.com', 'new@example.com', 1000), array()),
		'the same address' => array(array(7, 'old@example.com', 'OLD@example.com', 1000), array()),
		'none before' => array(array(7, '', 'new@example.com', 1000), array()),
		'no bookings yet' => array(array(7, 'old@example.com', 'new@example.com', 1000), array('bookings.hold_until')),
	) as $label => $case) {
		$seen = _email_moved_run('pg_email_move_bookings', $case[0], array(), array(), $case[1]);
		pg_assert_same(array(), $seen['writes'], $label);
	}

	foreach (array(
		'email_preferences.php' => 'pg_email_move_bookings((int) $user_id, $current_email_address, $liveform->get_field_value(\'email_address\'));',
		'affiliate_sign_up_form.php' => 'pg_email_move_bookings((int) $user_id, $user_email_address, $liveform->get_field_value(\'email_address\'));',
		'includes/fn/user_write.php' => 'pg_email_move_bookings($user_id, $old_email, $fields[\'email\'] ?? \'\');',
		'includes/fn/user_list_edit.php' => 'if ($field === \'email\') { pg_email_move_bookings($user_id, (string) $stored[\'email\'], $change[\'value\']); }',
	) as $file => $call) {
		pg_assert_contains($call, _email_moved_source($file), $file);
	}
}

// A campaign or an automatic e-mail made before the change waits with the old
// address: it goes to the address the contact has now, once per campaign.
function test_waiting_mail_follows_the_contact_to_the_new_address()
{
	$seen = _email_moved_run('pg_email_move_waiting_mail', array('old@example.com', "n'ew@example.com"));
	pg_assert_same(1, count($seen['writes']), 'one write');
	$sql = (string) ($seen['writes'][0] ?? '');
	pg_assert_contains('INNER JOIN contacts ON contacts.id = email_recipients.contact_id', $sql, 'only a recipient picked from the contacts');
	pg_assert_contains("(email_recipients.email_address = 'old@example.com') AND (contacts.email_address = 'n\\'ew@example.com')", $sql, 'whose contact moved');
	pg_assert_contains("(email_recipients.complete = '0') AND (email_recipients.claimed_at = 0)", $sql, 'not sent and not being sent');
	pg_assert_contains('(twin.id IS NULL)', $sql, 'not where the campaign has the new address already');

	pg_assert_same(array(), _email_moved_run('pg_email_move_waiting_mail', array('', 'new@example.com'))['writes'], 'none before');
	pg_assert_same(array(), _email_moved_run('pg_email_move_waiting_mail', array('a@example.com', 'A@example.com'))['writes'], 'the same address');
	pg_assert_same(array(), _email_moved_run('pg_email_move_waiting_mail', array('old@example.com', 'new@example.com'), array(), array(), array('email_recipients.claimed_at'))['writes'], 'before the upgrade');

	foreach (array(
		'email_preferences.php' => 'pg_email_move_waiting_mail($current_email_address, $liveform->get_field_value(\'email_address\'));',
		'affiliate_sign_up_form.php' => 'pg_email_move_waiting_mail($contact_email_address, $liveform->get_field_value(\'email_address\'));',
		'includes/fn/email_address_proof.php' => 'pg_email_move_waiting_mail($old, $new);',
		'edit_contact.php' => 'pg_email_move_waiting_mail($stored_contact[\'email_address\'] ?? \'\', $_POST[\'email_address\']);',
		'includes/fn/contact_list_edit.php' => 'pg_email_move_waiting_mail($stored[\'email_address\'], $after[\'email_address\']);',
		'includes/api/resources/customers.php' => 'pg_email_move_waiting_mail($existing[\'email_address\'], $email);',
	) as $file => $call) {
		pg_assert_contains($call, _email_moved_source($file), $file);
	}
}
