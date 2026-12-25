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

function _contact_of_person_row($id, $first, $last, $user_id = 0, $company = '')
{
	return array('id' => (string) $id, 'first_name' => $first, 'last_name' => $last, 'company' => $company, 'user_id' => $user_id ? (string) $user_id : null);
}

// The contact a name finds behind an older one of somebody else on the same
// address (id 1): the given ones follow it as 2, 3 …
function _contact_of_person_found($name, $contacts, $user_id = 0)
{
	$rows = array(_contact_of_person_row(1, 'Robert', 'Fischer'));

	foreach ($contacts as $index => $contact) {
		$rows[] = _contact_of_person_row($index + 2, $contact[0], $contact[1], $contact[2] ?? 0, $contact[3] ?? '');
	}

	return pg_contact_of_person_pick($rows, $name, $user_id);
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

// Hungarian, Japanese, Chinese and Vietnamese names begin with the family
// name, and mail programs write "Doe, Jane".
function test_contact_of_person_family_name_first()
{
	pg_assert_same(2, _contact_of_person_found('Nagy László', array(array('László', 'Nagy'))), 'Hungarian');
	pg_assert_same(2, _contact_of_person_found('Nagy László Péter', array(array('László', 'Nagy'))), 'with a second name');
	pg_assert_same(2, _contact_of_person_found('山田 太郎', array(array('太郎', '山田'))), 'Japanese');
	pg_assert_same(2, _contact_of_person_found('山田太郎', array(array('太郎', '山田'))), 'without a space');
	pg_assert_same(3, _contact_of_person_found('李小红', array(array('小明', '李'), array('小红', '李'))), 'Chinese, one family');
	pg_assert_same(2, _contact_of_person_found('Wang Xiaoming', array(array('Xiao Ming', 'Wang'))), 'a given name in two parts');
	pg_assert_same(2, _contact_of_person_found('Doe, Jane', array(array('Jane', 'Doe'))), 'with a comma');
	pg_assert_same(3, _contact_of_person_found('Can Ali', array(array('Ali', 'Can'), array('Can', 'Ali'))), 'the order as written comes first');
	pg_assert_same(3, _contact_of_person_found('Nguyễn Thị An', array(array('Văn An', 'Nguyễn'), array('Thị An', 'Nguyễn'))), 'Vietnamese');
	pg_assert_same(1, _contact_of_person_found('Nguyễn Thị An', array(array('Văn An', 'Nguyễn'))), 'another middle name is another person');
}

function test_contact_of_person_letters_left_out()
{
	pg_assert_same(2, _contact_of_person_found('Ayse Yilmaz', array(array('Ayşe', 'Yılmaz'))), 'Turkish');
	pg_assert_same(2, _contact_of_person_found('IŞIL ILGIN', array(array('Işıl', 'Ilgın'))), 'ı in capitals');
	pg_assert_same(2, _contact_of_person_found('Erdos Zsofia', array(array('Zsófia', 'Erdős'))), 'Hungarian');
	pg_assert_same(2, _contact_of_person_found('Joerg Mueller', array(array('Jörg', 'Müller'))), 'German, in two letters');
	pg_assert_same(2, _contact_of_person_found('Jorg Muller', array(array('Jörg', 'Müller'))), 'German, in one');
	pg_assert_same(1, _contact_of_person_found('Michal Nowak', array(array('Michael', 'Nowak'))), 'two other names');
	pg_assert_same(2, _contact_of_person_found("Rene\u{301}e Dupont", array(array('Renée', 'Dupont'))), 'an accent as a letter of its own');
	pg_assert_same(2, _contact_of_person_found('Sean OBrien', array(array('Seán', "O'Brien"))), 'an apostrophe');
	pg_assert_same(2, _contact_of_person_found('Федор Иванов', array(array('Фёдор', 'Иванов'))), 'Russian ё');
	pg_assert_same(2, _contact_of_person_found('ΓΙΩΡΓΟΣ ΠΑΠΑΣ', array(array('Γιώργος', 'Παπάς'))), 'Greek capitals');
	pg_assert_same(1, _contact_of_person_found('Мария Иванова', array(array('Maria', 'Ivanova'))), 'another alphabet is not read across');
}

function test_contact_of_person_one_name_alone()
{
	pg_assert_same(2, _contact_of_person_found('Ayşe', array(array('Ayşe', 'Yılmaz'))), 'the only one of that first name');
	pg_assert_same(2, _contact_of_person_found('Ayşe Yılmaz', array(array('Ayşe', ''))), 'the contact has only the first name');
	pg_assert_same(3, _contact_of_person_found('Suharto', array(array('Suharto', 'Widodo'), array('Suharto', ''))), 'the one with no other name first');
	pg_assert_same(1, _contact_of_person_found('Yılmaz', array(array('Ayşe', 'Yılmaz'))), 'a last name is the family\'s');
	pg_assert_same(1, _contact_of_person_found('Ana', array(array('Ana', 'García'), array('Ana', 'Ruiz'))), 'two people: the oldest of the address');
	pg_assert_same(3, _contact_of_person_found('Ana', array(array('Ana', 'García'), array('Ana', 'Ruiz', 9)), 9), 'two people: the account\'s own');
	pg_assert_same(2, _contact_of_person_found('Ana', array(array('Ana', 'García'), array('Ana', 'García'))), 'one person twice');
}

function test_contact_of_person_part_of_a_name()
{
	pg_assert_same(2, _contact_of_person_found('María García', array(array('María', 'García López'))), 'the second last name left out');
	pg_assert_same(2, _contact_of_person_found('Dr. Jane Doe', array(array('Jane', 'Doe'))), 'a title');
	pg_assert_same(2, _contact_of_person_found('John Q. Smith', array(array('John Quincy', 'Smith'))), 'a middle initial');
	pg_assert_same(3, _contact_of_person_found('Ayşe Nur Yılmaz', array(array('Ayşe', 'Yılmaz'), array('Ayşe Nur', 'Yılmaz'))), 'the whole name first');
	pg_assert_same(1, _contact_of_person_found('Ayşe Yılmaz', array(array('Ayşe Nur', 'Yılmaz'), array('Ayşe Gül', 'Yılmaz'))), 'two people: the oldest of the address');
	pg_assert_same(1, _contact_of_person_found('J. Doe', array(array('Jane', 'Doe'))), 'an initial names nobody');
}

function test_contact_of_person_company_in_its_place()
{
	$office = array(array('Jane', 'Doe', 0, 'Acme GmbH'), array('', '', 0, 'ACME GmbH'));

	pg_assert_same(3, _contact_of_person_found('Acme GmbH', $office), 'the contact that is the company');
	pg_assert_same(1, _contact_of_person_found('Acme GmbH', array($office[0])), 'somebody who works there is not it');
	pg_assert_same(2, _contact_of_person_found('Jane Doe', $office), 'the person');
	pg_assert_same(1, _contact_of_person_found('info@acme.example', $office), 'an address as the name');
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
	pg_assert_same(array(10), pg_contacts_going_along($rows, 10), 'a mover without a name leaves the family');
	pg_assert_same(array(10, 11), pg_contacts_going_along(array($rows[0], $rows[1], $rows[3], _contact_of_person_row(11, ' ', 'Yılmaz')), 10), 'the others without a name go along');
	pg_assert_same(array(8, 10, 12), pg_contacts_going_along(array($rows[1], $rows[3], $rows[4]), 10), 'the others are one person: all of them, as before');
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
	pg_assert_contains("WHERE (\" . pg_email_address_sql('email_address', \$old) . \") AND (id IN (\" . implode(', ', \$ids) . \"))\"", $proof, 'the write');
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
		'includes/fn/booking_agenda.php' => "pg_contact_of_person(\$booking['email'] ?? '', \$booking['name'] ?? '', (int) (\$booking['user_id'] ?? 0))",
		'includes/workspace/mail.php' => "\$contact_id = (\$auth === 'pass') ? pg_contact_of_person(\$from_email, \$from_name, \$user_id) : 0;",
		'includes/api/outbound/orders.php' => 'pg_contact_of_person($email, $name)',
	);

	foreach ($callers as $file => $call) {
		$source = _contact_of_person_source($file);

		pg_assert_contains($call, $source, $file);
		pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');", $source, $file . ' loads it');
	}
}

// mp_order_contact() with the lookup and the database answered here.
function _contact_of_person_order($customer)
{
	if (!defined('PG_INIT_LOADED')) {
		define('PG_INIT_LOADED', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');

	if (!function_exists('PgContactOfPersonOrder\\mp_order_contact')) {
		eval('namespace PgContactOfPersonOrder;
			function pg_contact_of_person($address, $name = "", $user_id = 0) { $GLOBALS["pg_contact_of_person_asked"][] = array($address, $name, $user_id); return 8; }
			function db($query) { return true; }
			' . pg_test_function_source('mp_order_contact'));
	}

	$GLOBALS['pg_contact_of_person_asked'] = array();
	$contact_id = \PgContactOfPersonOrder\mp_order_contact($customer, array());

	return array($contact_id, $GLOBALS['pg_contact_of_person_asked']);
}

function test_marketplace_order_asks_for_the_buyer()
{
	$email = 'family@example.com';

	pg_assert_same(array(8, array(array($email, 'Jane Doe', 0))), _contact_of_person_order(array('email' => $email, 'first_name' => 'Jane', 'last_name' => 'Doe', 'company' => 'Acme GmbH')), 'the person before the company');
	pg_assert_same(array(8, array(array($email, 'Acme GmbH', 0))), _contact_of_person_order(array('email' => $email, 'first_name' => '', 'last_name' => '', 'company' => ' Acme GmbH ')), 'only a company');
	pg_assert_same(array(8, array(array($email, '', 0))), _contact_of_person_order(array('email' => $email)), 'no name at all');
}
