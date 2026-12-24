<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/contact_of_person.php: which of the contacts that
 * share an e-mail address a person is, and who goes along when one of them
 * moves to another address; and that the records with a name ask it.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
}

function _contact_of_person_row($id, $first, $last, $user_id = 0)
{
	return array('id' => (string) $id, 'first_name' => $first, 'last_name' => $last, 'user_id' => $user_id ? (string) $user_id : null);
}

function _contact_of_person_source($file)
{
	return (string) preg_replace('/\s+/', ' ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));
}

function test_person_name_same()
{
	pg_assert_true(pg_person_name_same('AYŞE YILMAZ', 'Ayse Yilmaz'), 'accents and letter case');
	pg_assert_true(pg_person_name_same(' Ayşe  Nur Yılmaz', 'Ayşe Yılmaz'), 'a second name');
	pg_assert_true(pg_person_name_same('İlker Işık', 'ilker ışık'), 'Turkish i and ı');
	pg_assert_true(pg_person_name_same('Мария Иванова', 'мария иванова'), 'another alphabet');
	pg_assert_false(pg_person_name_same('Ayşe Yılmaz', 'Mehmet Yılmaz'), 'one family');
	pg_assert_false(pg_person_name_same('Ayşe', 'Ayşe Yılmaz'), 'one word is not enough');
	pg_assert_false(pg_person_name_same('', ''), 'no name is nobody\'s');
	pg_assert_false(pg_person_name_same(array('x'), null), 'no text');
}

function test_person_told_apart_by_first_name_only()
{
	pg_assert_true(pg_person_told_apart('Ayşe', 'Mehmet'), 'two people');
	pg_assert_false(pg_person_told_apart('Ayşe', 'AYSE'), 'one, typed differently');
	pg_assert_false(pg_person_told_apart('Ayşe Nur', 'Nur'), 'a second name');
	pg_assert_false(pg_person_told_apart('A.', 'Ayşe'), 'an initial');
	pg_assert_true(pg_person_told_apart('M.', 'Ayşe'), 'another initial');
	pg_assert_false(pg_person_told_apart('', 'Ayşe'), 'no name tells nobody apart');
	pg_assert_false(pg_person_told_apart('Ayşe', null), 'nor does a missing one');
}

function test_contact_of_person_pick()
{
	$family = array(
		_contact_of_person_row(5, 'Mehmet', 'Yılmaz', 7),
		_contact_of_person_row(8, 'Ayşe', 'Yılmaz'),
		_contact_of_person_row(9, 'Zeynep', 'Yılmaz'),
		_contact_of_person_row(12, 'Ayşe', 'Yılmaz', 3),
	);

	pg_assert_same(8, pg_contact_of_person_pick($family, 'Ayse Yilmaz', 0), 'by name, the oldest of two');
	pg_assert_same(12, pg_contact_of_person_pick($family, 'Ayşe Yılmaz', 3), 'the account\'s own of two');
	pg_assert_same(9, pg_contact_of_person_pick($family, 'Zeynep Yılmaz', 7), 'the name before the account it was made with');
	pg_assert_same(5, pg_contact_of_person_pick($family, 'Can Yılmaz', 0), 'nobody of that name: the oldest');
	pg_assert_same(12, pg_contact_of_person_pick($family, 'Can Yılmaz', 3), 'nobody of that name: the account\'s own');
	pg_assert_same(12, pg_contact_of_person_pick($family, '', 3), 'no name: the account\'s own');
	pg_assert_same(5, pg_contact_of_person_pick($family, '', 0), 'nothing known: the oldest');
	pg_assert_same(0, pg_contact_of_person_pick(array(), 'Ayşe Yılmaz', 3), 'no contact');
	pg_assert_same(0, pg_contact_of_person_pick(false, 'Ayşe Yılmaz', 3), 'a failed query');
}

// Guest orders make a contact each, so one person's others go along; the
// rest of the family stays.
function test_contacts_going_along()
{
	$rows = array(
		_contact_of_person_row(5, 'Mehmet', 'Yılmaz'),
		_contact_of_person_row(8, 'Ayşe', 'Yılmaz'),
		_contact_of_person_row(9, 'Zeynep', 'Yılmaz'),
		_contact_of_person_row(10, '', ''),
		_contact_of_person_row(12, 'AYSE', 'Demir'),
	);

	pg_assert_same(array(8, 10, 12), pg_contacts_going_along($rows, 8), 'her own contacts and the nameless one');
	pg_assert_same(array(5, 8, 9, 10, 12), pg_contacts_going_along($rows, 10), 'a mover without a name takes all, as before');
	pg_assert_same(array(), pg_contacts_going_along(false, 8), 'a failed query');
}

// The confirmation link of a new address moves the contact it names with its
// person's others, and records only those.
function test_address_confirmation_leaves_the_others_of_the_address()
{
	$proof = _contact_of_person_source('includes/fn/email_address_proof.php');
	$page = _contact_of_person_source('confirm_email_address.php');

	pg_assert_contains("pg_eap_confirm(\$pg_eap_link['o'], \$pg_eap_link['n'], \$pg_eap_contact_id)", $page, 'the page names the contact');
	pg_assert_contains('$ids = pg_contacts_going_along(', $proof, 'who goes along');
	pg_assert_contains("WHERE (email_address = '\" . e(\$old) . \"') AND (id IN (\" . implode(', ', \$ids) . \"))\"", $proof, 'the write');
	pg_assert_contains('$audit_before = array_intersect_key(pg_audit_fetch_by(\'contacts\', \'email_address\', $old), array_flip($ids));', $proof, 'the audit lines');
}

function test_lead_name_pick()
{
	$answer = function ($field, $data) {
		return array('type' => 'text box', 'contact_field' => $field, 'data' => $data);
	};

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/customer.php');

	pg_assert_same('Ayşe Yılmaz', ws_lead_name_pick(array($answer('last_name', ' Yılmaz '), $answer('email_address', 'a@example.com'), $answer('first_name', 'Ayşe'), $answer('first_name', 'Can'))), 'the first answer of each');
	pg_assert_same('Ayşe', ws_lead_name_pick(array($answer('first_name', 'Ayşe'))), 'only a first name');
	pg_assert_same('', ws_lead_name_pick(false), 'a failed query');
}

// A record that holds a name asks for the person, not for the address alone.
function test_records_with_a_name_ask_for_the_person()
{
	$callers = array(
		'includes/fn/booking_messages.php' => "pg_contact_of_person(\$row['email'], \$row['name'] ?? '', (int) (\$row['user_id'] ?? 0))",
		'includes/fn/feedback_sends.php' => "pg_contact_of_person(\$row['email'], \$row['name'] ?? '', (int) (\$row['user_id'] ?? 0))",
		'includes/workspace/flow_mail_person.php' => "pg_contact_of_person(\$row['email'], \$row['name'], (int) \$row['user_id'])",
		'includes/workspace/customer.php' => 'pg_contact_of_person($address, ws_lead_name_pick($rows))',
	);

	foreach ($callers as $file => $call) {
		$source = _contact_of_person_source($file);

		pg_assert_contains($call, $source, $file);
		pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');", $source, $file . ' loads it');
	}
}
