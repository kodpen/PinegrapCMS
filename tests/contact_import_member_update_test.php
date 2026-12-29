<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the mode of Import Contacts that updates the contacts whose
 * member ID matches: what a row does, which cells are written, what the
 * result says; and of the contact groups a person already on file joins.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

function contact_import_update_action($cell, $matches, $may_edit = true, $end_problem = false, $length = 50)
{
	return pg_contact_import_member_action(
		pg_contact_import_value('member_id', $cell, $length, 'Member ID'),
		$matches,
		function ($contact_id) use ($may_edit) {
			return $may_edit;
		},
		$end_problem
	);
}

function test_contact_import_member_action()
{
	$create = array('action' => 'create', 'contact_id' => 0, 'reason' => '');

	pg_assert_same(array('action' => 'update', 'contact_id' => 7, 'reason' => ''), contact_import_update_action('M-1', array('7')), 'one match');
	pg_assert_same($create, contact_import_update_action('M-1', array()), 'no match');
	pg_assert_same($create, contact_import_update_action(' ', array()), 'no member id');
	pg_assert_same($create, contact_import_update_action('', array(7)), 'an empty member id matches nobody');
	pg_assert_same(array('action' => 'skip', 'contact_id' => 0, 'reason' => 'several'), contact_import_update_action('M-1', array(7, 9)), 'several matches');
	pg_assert_same('several', contact_import_update_action('M-1', array(7, 9), false)['reason'], 'several matches, none of them open to the user');
	pg_assert_same(array('action' => 'skip', 'contact_id' => 0, 'reason' => 'access'), contact_import_update_action('M-1', array(7), false), 'a contact the user may not edit');
	pg_assert_same(array('action' => 'skip', 'contact_id' => 0, 'reason' => 'end'), contact_import_update_action('M-1', array(7), true, true), 'an unreadable end date');
	pg_assert_same('end', contact_import_update_action('M-1', array(), true, true)['reason'], 'an unreadable end date of a new member');
	pg_assert_same('unreadable', contact_import_update_action('9,05321E+11', array())['reason'], 'a member id the spreadsheet shortened');
	pg_assert_same('unreadable', contact_import_update_action('ABCDEF', array(7), true, false, 5)['reason'], 'a member id cut to the column is another one');
}

function test_contact_import_member_skip_sentence()
{
	foreach (array('several', 'access', 'unreadable') as $reason) {
		pg_assert_contains('M-1', pg_contact_import_member_skip_sentence($reason, 'M-1'), $reason . ' names the member id');
	}

	pg_assert_same('', pg_contact_import_member_skip_sentence('end', 'M-1'), 'the end date has its own sentence');
}

function test_contact_import_names_a_member_id_repeated_in_the_file()
{
	$again = pg_contact_import_member_again_sentence(' 00007 ', 8, 903);

	pg_assert_contains('"00007"', $again, 'the member id as written, with its zeros');
	pg_assert_contains('8', $again, 'the line that had it first');
	pg_assert_same('', pg_contact_import_member_again_sentence('00007', 0, 8), 'the first row of the file for this contact');
	pg_assert_same('', pg_contact_import_member_again_sentence('00007', 8, 8), 'the same row, done over after a cut');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/import_contacts.php');
	pg_assert_contains("\$note('=', 'member_lines', \$contact_id, \$line)", $screen, 'a new contact keeps its line');
	pg_assert_contains("\$note('=', 'member_lines', \$known_id, \$line)", $screen, 'a corrected one keeps its line');
	pg_assert_contains('$name_row($line, $again, true)', $screen, 'named before the changed values');
}

function test_contact_import_update_values_writes_filled_cells_only()
{
	$names = array(0 => 'first_name', 1 => 'member_id', 2 => 'mobile_phone', 3 => 'company', 4 => 'opt_in', 5 => 'expiration_date', 7 => 'home_phone');
	$headings = array('First Name', 'Member ID', 'Mobile Phone', 'Company', 'Opt In', 'Expiration Date', 'x', 'Home Phone');

	$read = pg_contact_import_update_values(array('Zoë', 'M-1', "'+44 20 7946 0018", ' ', 'yes', '2027-03-04', 'x'), $names, $headings, array());

	pg_assert_same(array('first_name' => 'Zoë', 'mobile_phone' => '+44 20 7946 0018', 'expiration_date' => '2027-03-04'), $read['values'], 'no empty cell, no missing one, no opt-in, no member id');
	pg_assert_same(array(), $read['problems'], 'nothing to say');
}

function test_contact_import_update_values_keeps_what_a_bad_cell_would_clear()
{
	$names = array(0 => 'mobile_phone', 1 => 'affiliate_approved', 2 => 'affiliate_commission_rate', 3 => 'company');
	$headings = array('Mobile', 'Approved', 'Rate', 'Company');
	$read = pg_contact_import_update_values(array('9,05321E+11', 'maybe', '-5', 'Ångström'), $names, $headings, array('company' => 4));

	pg_assert_same(array('company' => 'Ångs'), $read['values'], 'an unusable cell writes nothing, a long one is cut as in a new contact');
	pg_assert_same(4, count($read['problems']), 'each is named');

	foreach (array('Mobile', 'Approved', 'Rate') as $key => $heading) {
		pg_assert_contains($heading, $read['problems'][$key], $heading);
		pg_assert_contains('keeps', $read['problems'][$key], $heading . ' keeps its value');
	}

	$read = pg_contact_import_update_values(array('', '0', '0'), $names, $headings, array());
	pg_assert_same(array('affiliate_approved' => '0', 'affiliate_commission_rate' => '0.00'), $read['values'], 'a zero is a value');
}

function test_contact_import_update_names_an_unread_opt_in()
{
	$read = pg_contact_import_update_values(array('belki'), array('opt_in'), array('Consent'), array());
	pg_assert_same(array(), $read['values'], 'the opt-in is not among the values');
	pg_assert_same(array(pg_contact_import_kept_sentence('Consent', 'belki')), $read['problems'], 'a word that is neither yes nor no is named and the choice stays');

	foreach (array('no', 'nein', 'ja', 'yes') as $word) {
		$read = pg_contact_import_update_values(array($word), array('opt_in'), array('Consent'), array());
		pg_assert_same(array('values' => array(), 'problems' => array()), $read, $word . ' is not a problem');
	}
}

function test_contact_import_update_refuses()
{
	foreach (array('', ' ', 'yes', 'ja', 'Oui', 'maybe', 'belki', '?', "'-") as $cell) {
		pg_assert_same(false, pg_contact_import_opt_in(true, $cell, '')['refused'], '"' . $cell . '" takes no consent away');
	}

	foreach (array('no', '0', ' NEIN ', 'Hayır', 'non', 'FALSCH') as $cell) {
		pg_assert_same(true, pg_contact_import_opt_in(true, $cell, '')['refused'], '"' . $cell . '" is a no');
	}
}

function test_contact_import_names_an_opt_out_of_the_new_address()
{
	$result = pg_contact_import_opt_in_result(0, 0, 0, 0, true, 3);
	pg_assert_same(array(), $result['notices'], 'nothing else to say');
	pg_assert_same(1, count($result['warnings']), 'one line');
	pg_assert_contains('3', $result['warnings'][0], 'how many');
	pg_assert_same(array(), pg_contact_import_opt_in_result(0, 0, 0, 0, true)['warnings'], 'none, no line');
}

function test_contact_import_known_contact()
{
	$may_edit = function ($contact_id) {
		return $contact_id !== 4;
	};

	pg_assert_same(8, pg_contact_import_known_contact(array('4', '8', '9'), $may_edit), 'the oldest the user may edit');
	pg_assert_same(0, pg_contact_import_known_contact(array(4), $may_edit), 'none');
	pg_assert_same(0, pg_contact_import_known_contact(array(), $may_edit), 'nobody');
}

function test_contact_import_known_joins()
{
	pg_assert_same(array(3), pg_contact_import_known_joins(array('1', '2', '3', 3, 0), array('1'), array('2')), 'not where a member, not a list left');
	pg_assert_same(array(), pg_contact_import_known_joins(array(), array(1), array()), 'no group ticked');
}

function test_contact_import_result()
{
	$result = pg_contact_import_result('update_member_contacts', array('created' => 1234, 'updated' => 2, 'skipped' => 3, 'joined' => 0, 'unaddressed' => 5));
	$text = implode(' ', $result['notices']);

	pg_assert_contains(pg_format_number(1234, 0), $text, 'created');
	pg_assert_contains('2', $result['notices'][0], 'updated');
	pg_assert_contains('3', $result['notices'][0], 'skipped');
	pg_assert_same(1, count($result['notices']), 'the comparison by address is of the other mode');

	$result = pg_contact_import_result('only_import_unique_contacts', array('created' => 4, 'updated' => 0, 'skipped' => 2, 'joined' => 6, 'unaddressed' => 5));
	pg_assert_same(3, count($result['notices']), 'imported, joined, without an address');
	pg_assert_contains('4', $result['notices'][0], 'imported');
	pg_assert_contains('6', $result['notices'][1], 'joined');
	pg_assert_contains('5', $result['notices'][2], 'without an address');

	$one = pg_contact_import_result('import_all_contacts', array('created' => 1, 'updated' => 0, 'skipped' => 0, 'joined' => 0, 'unaddressed' => 0));
	pg_assert_same('1 contact was imported', $one['notices'][0], 'one contact in the singular');

	$result = pg_contact_import_result('import_all_contacts', array('created' => 4, 'updated' => 0, 'skipped' => 2, 'joined' => 0, 'unaddressed' => 5));
	pg_assert_same(1, count($result['notices']), 'as before');
}

function test_contact_import_skipped_first()
{
	pg_assert_same(
		array(array(5, 'b', true), array(9, 'd', true), array(2, 'a'), array(7, 'c')),
		pg_contact_import_skipped_first(array(array(2, 'a'), array(5, 'b', true), array(7, 'c'), array(9, 'd', true))),
		'the skipped rows, then the rest, each in file order'
	);
}

function test_contact_import_member_update_screen()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/import_contacts.php');

	pg_assert_same(1, preg_match('/<input value="update_member_contacts"[^>]*>/', $source, $match), 'the mode is offered');
	pg_assert_contains("\$mode_checked('update_member_contacts')", $match[0] ?? '', 'and is on only when a refused file brings it back');
	pg_assert_contains("'update_member_contacts'), true) ? \$import_mode : 'import_all_contacts';", $source, 'the first mode stays the chosen one');
	pg_assert_contains('return validate_contact_access($user, $contact_id) == true;', $source, 'a limited user changes only their contacts');
}

function test_contact_import_member_update_writes_as_an_edit()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');
	$start = strpos($source, 'function pg_contact_import_update(');
	pg_assert_true($start !== false, 'the update');
	$body = substr($source, (int) $start, strpos($source, "\n}\n", (int) $start) - (int) $start);

	foreach (array("pg_audit_fetch('contacts'", "pg_audit_record('update', 'contacts'", 'pg_email_keep_opt_out(', 'pg_email_move_waiting_mail(', 'pg_affiliate_codes_switch(', 'pg_contact_form_affiliate_code_taken(', 'pg_contact_form_affiliate_code_loses(', 'timestamp = UNIX_TIMESTAMP()') as $call) {
		pg_assert_contains($call, $body, $call);
	}

	pg_assert_true(strpos($body, "'opt_in = 1") === false, 'never opts in');
}
