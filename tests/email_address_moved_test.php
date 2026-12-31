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

function _email_moved_run($call, array $args, array $values = array(), array $items = array(), array $missing = array(), $user = 0)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/email_address_moved_run.php') . ' '
		. escapeshellarg((string) json_encode(array('call' => $call, 'args' => $args, 'values' => $values, 'items' => $items, 'missing' => $missing, 'user' => $user))) . ' 2>&1');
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

// One opted-out contact of the address opts all of them out; with none, nothing
// is written. Without the mark of a contact nobody asked, which has its own
// tests (contact_unasked_test.php).
function test_email_keep_opt_out_wins()
{
	$seen = _email_moved_run('pg_email_keep_opt_out', array(4, "o'neil@example.com"), array(1), array(), array('contacts.opt_in_unasked'));

	pg_assert_same(true, $seen['answer'], 'opted out');
	pg_assert_same(array("UPDATE contacts SET opt_in = '0' WHERE (email_address = 'o\\'neil@example.com') AND (opt_in = '1')"), $seen['writes'], 'the write');
	pg_assert_same(array(array('panel', array(9))), $seen['audit'], 'the contact written has its line from the caller');
	pg_assert_same(array("refused panel 4 token of o'neil@example.com"), $seen['staff'], 'the refusal stands for the address');

	$seen = _email_moved_run('pg_email_keep_opt_out', array(4, 'a@example.com', true), array(1, 200, 'A@example.com'), array(), array(), 5);
	pg_assert_same(array(array('site', array(9))), $seen['audit'], 'a member\'s change');
	pg_assert_false(strpos($seen['writes'][0], "id = '4'"), 'reaches every contact of a proven address');
	pg_assert_false(isset($seen['staff']), 'whose own answer the site keeps');

	foreach (array(
		'a guest' => array(array(1, 0), 0),
		'an address not proven' => array(array(1, 0, 0), 5),
		'another address than the account\'s' => array(array(1, 200, 'b@example.com', 0), 5),
	) as $label => $case) {
		$seen = _email_moved_run('pg_email_keep_opt_out', array(4, 'a@example.com', true), $case[0], array(), array(), $case[1]);
		pg_assert_same(true, $seen['answer'], $label . ': the refusal holds');
		pg_assert_contains("(id = '4')", $seen['writes'][0], $label . ': the visitor\'s own contact alone');
	}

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
	pg_assert_contains("} elseif (pg_email_given(\$stored_contact['email_address'] ?? '', \$_POST['email_address'])) { pg_email_keep_opt_out((int) \$contact_id, \$_POST['email_address']); }", $edit, 'Edit Contact, the switch left alone');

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
	pg_assert_contains("if ( (\$user_id > 0) && pg_email_given(\$current_email_address, \$liveform->get_field_value('email_address')) && !((\$opt_in_saved === '1') && (\$answer['ticked_now'] || pg_email_opt_in_answered(\$stored_opt_in, \$opt_in_saved))) ) { \$address_opted_out = pg_email_keep_opt_out((int) \$contact_id, \$liveform->get_field_value('email_address'), true, !\$contact_unasked && !in_array('marketing', \$answers_kept, true)); }", $source, 'the address keeps its opt-out');
	pg_assert_contains("if ((\$opt_in_saved !== null) && !(\$address_opted_out && (\$opt_in_saved === '1'))) {", $source, 'no yes is recorded for it');
}

// A contact that started at 0 because nobody was asked has refused nothing:
// its own 0 is left out of the count, another contact's still holds.
function test_email_keep_opt_out_leaves_out_an_unasked_start()
{
	$asked = _email_moved_run('pg_email_keep_opt_out', array(4, 'a@example.com', true), array(1, 0));
	pg_assert_false(strpos(implode(' ', array_slice($asked['values'], 0, 1)), "id != '4'"), 'an answered 0 counts');

	$unasked = _email_moved_run('pg_email_keep_opt_out', array(4, 'a@example.com', true, false), array(0));
	pg_assert_contains("id != '4'", implode(' ', $unasked['values']), 'its own 0 is left out');
	pg_assert_same(array(), $unasked['writes'], 'the subscribed contacts stay');

	$refused = _email_moved_run('pg_email_keep_opt_out', array(4, 'a@example.com', true, false), array(1, 0));
	pg_assert_same(true, $refused['answer'], 'another contact\'s opt-out holds');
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

	$seen = _email_moved_run('pg_email_unsubscribe_addresses', array('old_a@example.com'), array(0), array(array($moved), array(array('id' => 3, 'email_address' => 'latest@example.com'))));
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

	pg_assert_contains('pg_email_unsubscribe($one_click_address);', _email_moved_source('email_preferences.php'), 'the one-click handler');
}

// A moved contact merged into another one is gone: the address the person
// gave last is looked for instead, and counts only while a contact has it.
function test_unsubscribe_follows_a_moved_contact_merged_away()
{
	$line = function ($before, $after) {
		return array('entity_id' => 3, 'before_json' => json_encode(array('email_address' => $before)), 'after_json' => json_encode(array('email_address' => $after)));
	};
	$first = $line('old@example.com', 'second@example.com');
	$last = $line('second@example.com', "o'third@example.com");

	$seen = _email_moved_run('pg_email_unsubscribe_addresses', array('old@example.com'), array(0), array(array($first), array(), array($first, $last), array(array('email_address' => "o'third@example.com"))));
	pg_assert_same(array("o'third@example.com"), $seen['answer'], 'the last address the person gave');
	pg_assert_contains("(source = 'site')", $seen['reads'][2], 'only the moves the person made');
	pg_assert_contains("email_address = 'o\\'third@example.com'", $seen['reads'][3], 'while a contact has it');

	$seen = _email_moved_run('pg_email_unsubscribe_addresses', array('old@example.com'), array(0), array(array($first), array(), array($first), array()));
	pg_assert_same(array('old@example.com'), $seen['answer'], 'no contact has it');
}

// The person's refusal is written for the address they have now: every
// contact of it, and one consent row.
function test_unsubscribe_writes_the_address_the_person_has_now()
{
	$moved = array('entity_id' => 3, 'before_json' => '{"email_address":"old@example.com"}', 'after_json' => '{"email_address":"new@example.com"}');
	$seen = _email_moved_run('pg_email_unsubscribe', array('old@example.com'), array(0, 3), array(array($moved), array(array('id' => 3, 'email_address' => 'new@example.com'))), array('contacts.opt_in_unasked'));

	pg_assert_same(array("UPDATE contacts SET opt_in = '0', timestamp = UNIX_TIMESTAMP() WHERE email_address = 'new@example.com'"), $seen['writes'], 'the write');
	pg_assert_same(array(array('site', array(4, 9))), $seen['audit'], 'the visitor\'s change');
	pg_assert_same(array(array(array('email' => 'new@example.com', 'user_id' => 0, 'contact_id' => 3), array('email:marketing' => false), 'unsubscribe')), $seen['consent'], 'the refusal');
}

// Which links get the unsubscribe card instead of the whole page. A link that
// carries its contact opens the page while that contact has the address.
function test_link_of_a_contact_opens_only_for_that_contact()
{
	$id = base64_encode(str_rot13('old@example.com'));

	$seen = _email_moved_run('pg_email_link_left', array($id, ' 7-good '), array(7));
	pg_assert_same('', $seen['answer'], 'the contact still has the address');
	pg_assert_same(array("SELECT id FROM contacts WHERE (id = '7') AND (email_address = 'old@example.com')"), $seen['values'] ?? array(), 'that contact and the address are asked together');
	pg_assert_same(array(), $seen['reads'] ?? array(), 'the audit log is not needed');

	pg_assert_same('old@example.com', _email_moved_run('pg_email_link_left', array($id, '7-good'), array(null))['answer'], 'the contact moved or is gone, whoever has the address now');
	pg_assert_same(7, _email_moved_run('pg_email_link_contact', array('old@example.com', '7-good'), array(7))['answer'], 'whose preferences open');
	pg_assert_same(0, _email_moved_run('pg_email_link_contact', array('old@example.com', '7-good'), array(null))['answer'], 'nobody\'s');
}

// A link that names no contact: the audit log tells whether a contact left the address.
function test_link_without_a_contact_asks_who_left_the_address()
{
	$id = base64_encode(str_rot13('old@example.com'));
	$moved = array('entity_id' => 3, 'before_json' => '{"email_address":"old@example.com"}', 'after_json' => '{"email_address":"new@example.com"}');

	pg_assert_same('old@example.com', _email_moved_run('pg_email_link_left', array($id, 'good'), array(0))['answer'], 'nobody has the address');
	pg_assert_same('', _email_moved_run('pg_email_link_left', array($id, 'good'), array(9), array(array()))['answer'], 'a contact has it and none left it');

	$seen = _email_moved_run('pg_email_link_left', array($id, 'good'), array(9), array(array($moved)));
	pg_assert_same('old@example.com', $seen['answer'], 'another contact has it now');
	pg_assert_false(strpos($seen['reads'][0], 'source'), 'whoever made the change');

	foreach (array(
		'a deleted contact' => '',
		'an emptied address' => '{"email_address":""}',
		'an address set to nothing' => '{"email_address":null}',
	) as $label => $after) {
		$row = array('entity_id' => 3, 'before_json' => '{"email_address":"Old@example.com"}', 'after_json' => $after);
		pg_assert_same('old@example.com', _email_moved_run('pg_email_link_left', array($id, 'good'), array(9), array(array($row)))['answer'], $label);
	}

	foreach (array(
		'another field held the address' => array('{"email_address":"","website":"old@example.com"}', ''),
		'only the letter case changed' => array('{"email_address":"old@example.com"}', '{"email_address":"OLD@example.com"}'),
		'a longer address' => array('{"email_address":"very-old@example.com"}', ''),
	) as $label => $sides) {
		$row = array('entity_id' => 3, 'before_json' => $sides[0], 'after_json' => $sides[1]);
		pg_assert_same('', _email_moved_run('pg_email_link_left', array($id, 'good'), array(9), array(array($row)))['answer'], $label);
	}

	pg_assert_same('', _email_moved_run('pg_email_link_left', array($id, 'good'), array(9), array(), array('audit_log.'))['answer'], 'no audit table');
	pg_assert_same('', _email_moved_run('pg_email_link_left', array($id, 'bad'), array(0))['answer'], 'a wrong signature');
	pg_assert_same('', _email_moved_run('pg_email_link_left', array('', ''), array(0))['answer'], 'no link');
	pg_assert_same('', _email_moved_run('pg_email_link_left', array(array('x'), array('y')), array(0))['answer'], 'lists');
}

// A link that tells when it was made: only a contact that left after that counts.
function test_link_without_a_contact_asks_since_it_was_made()
{
	$gone = array('before_json' => '{"email_address":"old@example.com"}', 'after_json' => '');

	$seen = _email_moved_run('pg_email_link_contact', array('old@example.com', 'good', 1760000000), array(9), array(array($gone)));
	pg_assert_same(0, $seen['answer'], 'a contact left');
	pg_assert_contains("(created_at >= '1760000000')", $seen['reads'][0], 'since the link');

	pg_assert_same(9, _email_moved_run('pg_email_link_contact', array('old@example.com', 'good', 1760000000), array(9), array(array()))['answer'], 'none left');
	pg_assert_false(strpos(_email_moved_run('pg_email_link_contact', array('old@example.com', 'good'), array(9), array(array()))['reads'][0], 'created_at'), 'without a time the whole log');
	pg_assert_same(array(), _email_moved_run('pg_email_link_contact', array('old@example.com', '7-good', 1760000000), array(null))['reads'] ?? array(), 'a named contact needs no log');
}

// The contact the sender knows is taken only while it has the address.
function test_contact_of_recipient_is_the_known_one_or_the_addresss()
{
	pg_assert_same(5, _email_moved_run('pg_contact_of_recipient', array(' ann@example.com ', 5), array('5'))['answer'], 'the known one');
	pg_assert_same(9, _email_moved_run('pg_contact_of_recipient', array('ann@example.com', 5), array(null, '9'))['answer'], 'it has another address: the contact of this one');
	pg_assert_same(9, _email_moved_run('pg_contact_of_recipient', array('ann@example.com'), array('9'))['answer'], 'none known');
	pg_assert_same(0, _email_moved_run('pg_contact_of_recipient', array('ann@example.com', 5), array(null, null))['answer'], 'nobody\'s');
}

// Everything that shows or saves the lists of a link asks the same question.
function test_every_door_of_the_link_asks_whose_it_is()
{
	pg_assert_contains('$contact_id = pg_email_link_contact($current_email_address, $posted_sig);', _email_moved_source('email_preferences.php'), 'the save');
	pg_assert_contains('$contact_id = pg_email_link_contact($email_address, $link_signature);', _email_moved_source('get_email_preferences.php'), 'the page');
	pg_assert_contains('$contact_id = pg_email_link_contact($linked, $link_sig);', _email_moved_source('includes/fn/widgets_account.php'), 'the designed page');
}

// The card says the same to a person who moved and for a deleted contact: it
// is drawn from the link alone, and the answer names no address.
function test_link_left_card_tells_nothing_about_the_new_address()
{
	$ask = _email_moved_run('pg_email_link_left_html', array('old@example.com', 'the-id', 'the-sig', false));
	pg_assert_same(array(), $ask['reads'] ?? array(), 'nothing is looked up');
	pg_assert_contains('old@example.com', $ask['answer'], 'the address of the link');
	pg_assert_contains('name="unsubscribe" value="1"', $ask['answer'], 'the button');
	pg_assert_contains('name="id" value="the-id"', $ask['answer'], 'the id');
	pg_assert_contains('name="sig" value="the-sig"', $ask['answer'], 'the signature');
	pg_assert_contains('name="token"', $ask['answer'], 'the form token');
	pg_assert_contains('/registration_entrance.php?send_to=', $ask['answer'], 'sign in');

	$done = _email_moved_run('pg_email_link_left_html', array('old@example.com', 'the-id', 'the-sig', true));
	pg_assert_same(array(), $done['reads'] ?? array(), 'nothing is looked up');
	pg_assert_false(strpos($done['answer'], '@'), 'no address');
	pg_assert_false(strpos($done['answer'], '<form'), 'no second button');

	$source = _email_moved_source('email_preferences.php');
	pg_assert_true(strpos($source, 'validate_token_field();') < strpos($source, "(\$_POST['unsubscribe'] ?? '') === '1'"), 'the token before the button');
	foreach (array('email_preferences.php', 'get_email_preferences.php') as $file) {
		pg_assert_false(strpos(_email_moved_source($file), 'A contact for that email address could not be found.'), $file);
	}
}

// An account's coming bookings made with its old address take the new one.
function test_account_address_change_takes_its_coming_bookings()
{
	$seen = _email_moved_run('pg_email_move_bookings', array(7, 'old@example.com', "n'ew@example.com", 1000));
	pg_assert_same("UPDATE bookings SET email = 'n\\'ew@example.com' WHERE (user_id = '7') AND (email = 'old@example.com') AND (end_at > '1000') AND (status IN ('held', 'requested', 'confirmed'))", $seen['writes'][0] ?? '', 'the account\'s own, still to come, made with the old address');

	foreach (array(
		'no account' => array(array(0, 'old@example.com', 'new@example.com', 1000), array()),
		'the same address' => array(array(7, 'old@example.com', 'OLD@example.com', 1000), array()),
		'none before' => array(array(7, '', 'new@example.com', 1000), array()),
		'neither table yet' => array(array(7, 'old@example.com', 'new@example.com', 1000), array('bookings.hold_until', 'stock_notify.sent_at')),
	) as $label => $case) {
		$seen = _email_moved_run('pg_email_move_bookings', $case[0], array(), array(), $case[1]);
		pg_assert_same(array(), $seen['writes'], $label);
	}

	pg_assert_contains('pg_email_move_bookings((int) $user_id, $current_email_address, $liveform->get_field_value(\'email_address\'));', _email_moved_source('email_preferences.php'), 'E-mail Preferences');
	pg_assert_contains("pg_email_move_bookings(\$user_id, \$stored['user_email'], \$fields['email'] ?? '');", _email_moved_source('includes/fn/user_write.php'), 'Edit User and the /users API');
	pg_assert_contains("pg_email_move_bookings(\$user_id, \$stored['email'], \$change['value']);", _email_moved_source('includes/fn/user_list_edit.php'), 'the Users list');
}

// A member's back-in-stock or waiting list request holds the address it was
// made with, and the notice goes there: it takes the new one with the account.
function test_account_address_change_takes_its_waiting_stock_requests()
{
	$update = "UPDATE stock_notify SET email_address = 'n\\'ew@example.com' WHERE (user_id = '7') AND (email_address = 'old@example.com') AND (sent_at = 0)";

	$seen = _email_moved_run('pg_email_move_bookings', array(7, 'old@example.com', "n'ew@example.com", 1000));
	pg_assert_same($update, $seen['writes'][1] ?? '', 'the account\'s own, still waiting, made with the old address');

	$seen = _email_moved_run('pg_email_move_bookings', array(7, 'old@example.com', "n'ew@example.com", 1000), array(), array(), array('bookings.hold_until'));
	pg_assert_same(array($update), $seen['writes'], 'on a site without bookings too');
}

// A campaign or an automatic e-mail made before the change waits with the old
// address: it goes to the address the contact has now, once per campaign.
function test_waiting_mail_follows_the_contact_to_the_new_address()
{
	$seen = _email_moved_run('pg_email_move_waiting_mail', array('old@example.com', "n'ew@example.com"));
	pg_assert_same(2, count($seen['writes']), 'the others of the address, then the row itself');
	pg_assert_contains("INSERT INTO email_recipients", (string) ($seen['writes'][0] ?? ''), 'who else the campaign was for');
	$sql = (string) ($seen['writes'][1] ?? '');
	pg_assert_contains('INNER JOIN contacts ON contacts.id = email_recipients.contact_id', $sql, 'only a recipient picked from the contacts');
	pg_assert_contains("(email_recipients.email_address = 'old@example.com') AND (contacts.email_address = 'n\\'ew@example.com')", $sql, 'whose contact moved');
	pg_assert_contains("(email_recipients.complete = '0') AND (email_recipients.claimed_at = 0)", $sql, 'not sent and not being sent');
	pg_assert_contains('(twin.id IS NULL)', $sql, 'not where the campaign has the new address already');

	pg_assert_same(array(), _email_moved_run('pg_email_move_waiting_mail', array('', 'new@example.com'))['writes'], 'none before');
	pg_assert_same(array(), _email_moved_run('pg_email_move_waiting_mail', array('a@example.com', 'A@example.com'))['writes'], 'the same address');
	pg_assert_same(array(), _email_moved_run('pg_email_move_waiting_mail', array('old@example.com', 'new@example.com'), array(), array(), array('email_recipients.claimed_at'))['writes'], 'before the upgrade');

	foreach (array(
		'email_preferences.php' => 'pg_email_move_waiting_mail($current_email_address, $liveform->get_field_value(\'email_address\'));',
		'includes/fn/email_address_proof.php' => 'pg_email_move_waiting_mail($old, $new);',
		'edit_contact.php' => 'pg_email_move_waiting_mail($stored_contact[\'email_address\'] ?? \'\', $_POST[\'email_address\']);',
		'includes/fn/contact_list_edit.php' => 'pg_email_move_waiting_mail($stored[\'email_address\'], $after[\'email_address\']);',
		'includes/api/resources/customers.php' => 'pg_email_move_waiting_mail($existing[\'email_address\'], $email);',
	) as $file => $call) {
		pg_assert_contains($call, _email_moved_source($file), $file);
	}
}

// A contact given another address by a change card, the record drawer or a
// scheduled change: the opt-out and the waiting e-mails go as on Edit Contact.
function test_workspace_contact_change_keeps_the_address_opted_out()
{
	$no_mark = array('contacts.opt_in_unasked');
	$stored = array('email_address' => 'old@example.com', 'opt_in' => '1');
	$opt_out = "UPDATE contacts SET opt_in = '0' WHERE (email_address = 'new@example.com') AND (opt_in = '1')";

	$seen = _email_moved_run('ws_change_contact_address_kept', array(4, $stored, array('email' => 'new@example.com')), array(1), array(), $no_mark);
	pg_assert_same($opt_out, $seen['writes'][0] ?? null, 'the opt-out holds');
	pg_assert_same(array(array('panel', array(9))), $seen['audit'], 'staff\'s change, the contact\'s own line left to the caller');
	pg_assert_contains("SET email_recipients.email_address = 'new@example.com'", (string) ($seen['writes'][2] ?? ''), 'the waiting e-mails follow');

	$seen = _email_moved_run('ws_change_contact_address_kept', array(4, $stored, array('email' => 'new@example.com', 'opt_in' => true)), array(1), array(), $no_mark);
	pg_assert_same($opt_out, $seen['writes'][0] ?? null, 'a switch proposed as it stood is no answer');

	$seen = _email_moved_run('ws_change_contact_address_kept', array(4, array('opt_in' => '0') + $stored, array('email' => 'new@example.com', 'opt_in' => true)), array(1), array(), $no_mark);
	pg_assert_same(array("UPDATE contacts SET opt_in = ? WHERE email_address = 'new@example.com'", array('1')), $seen['writes'][0] ?? null, 'a switch turned on answers for the address');

	$seen = _email_moved_run('ws_change_contact_address_kept', array(4, $stored, array('opt_in' => false)), array(), array(), $no_mark);
	pg_assert_same(array(array("UPDATE contacts SET opt_in = ? WHERE email_address = 'old@example.com'", array('0'))), $seen['writes'], 'the opt-in alone goes to the whole address');

	$seen = _email_moved_run('ws_change_contact_address_kept', array(4, array('email_address' => '') + $stored, array('email' => 'new@example.com')), array(1), array(), $no_mark);
	pg_assert_same(array($opt_out), $seen['writes'], 'an address written into an empty box');

	foreach (array(array('phone' => '1'), array('email' => 'OLD@example.com')) as $values) {
		$seen = _email_moved_run('ws_change_contact_address_kept', array(4, $stored, $values), array(), array(), $no_mark);
		pg_assert_same(array(), $seen['writes'], 'the address is as it was');
	}

	$write = _email_moved_source('includes/workspace/changes.php');
	pg_assert_contains("ws_change_contact_address_kept((int) \$record['id'], (array) \$record, \$values);", $write, 'a change');
	pg_assert_contains("pg_email_move_bookings((int) \$record['id'], \$record['user_email'] ?? '', \$values['email']);", $write, 'an account\'s coming bookings');
}

// A signed-in member who applies as an affiliate with another address: the
// contact is written before the opt-out is read, its audit line comes after.
function test_affiliate_sign_up_address_change_keeps_an_unsubscribe()
{
	$source = _email_moved_source('affiliate_sign_up_form.php');
	$keep = "if (pg_email_given(\$current_contact_email, \$liveform->get_field_value('email_address'))) { pg_email_keep_opt_out((int) \$contact_id, \$liveform->get_field_value('email_address'), true); }";

	pg_assert_contains($keep, $source, 'the opt-out holds');
	pg_assert_contains("pg_email_move_waiting_mail(\$current_contact_email, \$liveform->get_field_value('email_address')); pg_audit_site_record('update', 'contacts', (int) \$contact_id, \$audit_before);", $source, 'the waiting e-mails, then the audit line');
	pg_assert_contains("(string) \$user_id)) or output_error('Query failed.'); // An opt-out of the address holds for the new contact as well; its // own 0 is none. pg_email_keep_opt_out((int) \$contact_id, \$liveform->get_field_value('email_address'), true, false);", $source, 'a contact made here');
	pg_assert_contains("pg_email_move_bookings((int) \$user_id, \$current_user_email, \$liveform->get_field_value('email_address'));", $source, 'the account\'s coming bookings');
	pg_assert_contains('contacts.email_address AS contact_email,', $source, 'the contact\'s own address, not the account\'s');
}
