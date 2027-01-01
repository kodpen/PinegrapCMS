<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose a form submission without a visitor address is
 * (includes/fn/privacy_own_forms.php): sent over IPv6 by a member, or entered
 * in the panel by staff.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

function test_privacy_own_forms_right()
{
	pg_assert_same(false, pg_privacy_forms_right(array('user_role' => '3', 'user_manage_forms' => 'no')), 'an ordinary member');
	pg_assert_same(true, pg_privacy_forms_right(array('user_role' => '3', 'user_manage_forms' => 'yes')));
	pg_assert_same(true, pg_privacy_forms_right(array('user_role' => '3', 'user_manage_forms' => '1')), 'as some releases wrote it');

	foreach (array('0', '1', '2') as $role) {
		pg_assert_same(true, pg_privacy_forms_right(array('user_role' => $role, 'user_manage_forms' => 'no')), $role);
	}

	pg_assert_same(false, pg_privacy_forms_right(array('user_role' => null, 'user_email' => 'a@example.test')), 'a line that says nothing of it');
}

// A trail line keeps only what changed, so a right shows on either side.
function test_privacy_own_forms_right_in_the_trail()
{
	pg_assert_same(true, pg_privacy_forms_right_in_trail('{"user_role":"2"}'), 'was a manager');
	pg_assert_same(false, pg_privacy_forms_right_in_trail('{"user_role":"3"}'));
	pg_assert_same(true, pg_privacy_forms_right_in_trail('{"user_manage_forms":"yes"}'));
	pg_assert_same(false, pg_privacy_forms_right_in_trail('{"user_email":"a@example.test"}'));
	pg_assert_same(false, pg_privacy_forms_right_in_trail(null));
	pg_assert_same(false, pg_privacy_forms_right_in_trail('not json'));
	pg_assert_same(true, pg_privacy_forms_right_in_trail('{"truncated":true,"fields":["user_role","user_email"]}'), 'a value not kept is not known');
	pg_assert_same(false, pg_privacy_forms_right_in_trail('{"truncated":true,"fields":["user_email"]}'));
}

function test_privacy_own_forms_condition()
{
	pg_assert_same('(`f`.`user_id` IN (7) AND (f.contact_id = 0) AND ((f.ip_address <> 0) OR `f`.`user_id` IN (7)))', pg_privacy_own_forms_sql(array(7), array(7), 'f.'), 'a member: with an address or without one');
	pg_assert_same('(`user_id` IN (7,9) AND (contact_id = 0) AND ((ip_address <> 0) OR `user_id` IN (9)))', str_replace(', ', ',', pg_privacy_own_forms_sql(array(7, 9), array(9, 11))), 'one of two accounts was staff, one is nobody\'s here');
	pg_assert_same('(`user_id` IN (7) AND (contact_id = 0) AND (ip_address <> 0))', pg_privacy_own_forms_sql(array(7), array()), 'staff: only what has an address');
	pg_assert_same('', pg_privacy_own_forms_sql(array(), array()));
}

function test_privacy_own_forms_of_a_row()
{
	$sent = array('user_id' => '7', 'contact_id' => '0', 'ip_address' => '0');

	pg_assert_same(7, pg_privacy_own_form_user_id($sent, array(7)), 'a member over IPv6');
	pg_assert_same(0, pg_privacy_own_form_user_id($sent, array()), 'staff in the panel');
	pg_assert_same(7, pg_privacy_own_form_user_id(array('ip_address' => '3221225985') + $sent, array()), 'staff on the site over IPv4');
	pg_assert_same(0, pg_privacy_own_form_user_id(array('contact_id' => '4') + $sent, array(7)), 'filled in for somebody else');
	pg_assert_same(0, pg_privacy_own_form_user_id(array(), array(7)));

	pg_assert_same(array(7), pg_privacy_own_forms_asked(array($sent, $sent, array('user_id' => '8', 'ip_address' => '5') + $sent, array('user_id' => '9', 'contact_id' => '4') + $sent, array('user_id' => '0') + $sent)));
}

function test_privacy_own_forms_unsure_are_named()
{
	$unsure = array(array('user_id' => '7', 'username' => 'a&b', 'rows' => '12', 'oldest' => (string) mktime(12, 0, 0, 3, 5, 2025)));

	foreach (array('erase' => 'They are not erased.', 'erased' => 'They were not erased.', 'export' => 'They are not in the export.') as $for => $words) {
		$text = pg_privacy_unsure_forms_texts($unsure, $for)[0];
		pg_assert_contains('a&b', $text, $for);
		pg_assert_contains('12', $text, $for);
	}

	parse_str((string) parse_url(pg_privacy_unsure_forms_url($unsure[0], mktime(12, 0, 0, 4, 9, 2026)), PHP_URL_QUERY), $query);
	pg_assert_same(array('a&b', '[All]', '0', '03', '05', '2025', '04', '09', '2026'), array($query['query'], $query['custom_form'], $query['unread'], $query['start_month'], $query['start_day'], $query['start_year'], $query['stop_month'], $query['stop_day'], $query['stop_year']), 'every date, no other filter');

	pg_assert_contains('href="view_submitted_forms.php?query=a%26b&amp;', pg_privacy_unsure_forms_html($unsure, 'erase', 0));
	pg_assert_same(false, strpos(pg_privacy_unsure_forms_html($unsure, 'erased', 0), 'href'), 'the account is gone');
	pg_assert_same('', pg_privacy_unsure_forms_card(array(), 'erase', 0));

	$document = pg_privacy_export_document(array(), array('unsure_forms' => $unsure), array('time' => 1));
	pg_assert_contains(h($document['unsure_forms'][0]['note']), pg_privacy_export_summary_html($document), 'the pack and its summary say it');
	pg_assert_same(false, isset(pg_privacy_export_document(array(), array(), array())['unsure_forms']), 'no key for anybody else');
}

// Erasure, export, the choice between people and the retention rule ask one rule.
function test_privacy_own_forms_readers()
{
	$scope = pg_test_function_source('pg_privacy_erase_scope');
	pg_assert_contains("'member_ids'       => pg_privacy_member_accounts(\$person['user_ids'])", $scope);
	pg_assert_contains("pg_privacy_export_forms_where(\$scope['user_ids'], pg_privacy_scope_plain_contacts(\$scope), array(), '', \$scope['member_ids'])", $scope);

	foreach (array('_pg_privacy_form_rows', 'pg_privacy_rule_one') as $reader) {
		pg_assert_contains('pg_privacy_own_form_user_id(', pg_test_function_source($reader), $reader);
	}

	pg_assert_contains("\$result['unsure_forms'] = pg_privacy_unsure_forms(\$scope)", pg_test_function_source('pg_privacy_erase'));
	pg_assert_same(false, strpos(pg_test_function_source('pg_privacy_erase_run'), 'unsure'), 'nothing of them is erased');
	pg_assert_contains('pg_privacy_member_accounts(pg_privacy_own_forms_asked(array($row)), false)', pg_test_function_source('pg_privacy_rule_one'), 'a nightly row does not read the whole table');
}

// A member who has a contact is tied to it when the form is sent, a form
// without contact fields too: the account is asked only for one without.
function test_privacy_own_forms_sender_is_tied_to_the_contact()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');
	$from = strpos($source, '// if there is a contact, then add contact to contact groups and connect contact to submitted form');
	$tie = strpos($source, 'SET contact_id = ?', (int) $from);

	pg_assert_true(($from !== false) && ($tie !== false));
	pg_assert_same(0, strpos(ltrim(substr($source, strpos($source, "\n", $from))), 'if ($contact_id) {'), 'not inside the contact fields\' part');
}

// A parent sends or saves a form for a child: the name answered tells whose
// it is where the record has no contact of its own.
function test_privacy_own_forms_sent_for_another()
{
	pg_assert_same(true, pg_privacy_form_names_another('Zoë', 'Nour'), 'a child under the parent\'s account');
	pg_assert_same(false, pg_privacy_form_names_another('NOUR', 'Nour'), 'the person, as the passport writes it');
	pg_assert_same(false, pg_privacy_form_names_another('Nour Lina', 'Nour'), 'a second name');
	pg_assert_same(false, pg_privacy_form_names_another('', 'Nour'), 'no name answered');
	pg_assert_same(false, pg_privacy_form_names_another('Zoë', null), 'an account without a name');

	pg_assert_contains('pg_privacy_forms_for_another($found)', pg_test_function_source('_pg_privacy_form_rows'), 'the choice between people');
	pg_assert_contains('pg_privacy_forms_for_another(', pg_test_function_source('pg_privacy_erase_scope'), 'the erasure');
	pg_assert_contains("\$erase_scope['another_form_ids']", pg_test_function_source('pg_privacy_export_collect'), 'the export');
}
