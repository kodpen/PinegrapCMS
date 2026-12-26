<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the box "For the customer" of Add a submission
 * (includes/fn/submission_customer.php): what it proposes, what a choice
 * needs to stand, what a new contact takes from the answers, and whose the
 * submission is for My Account, the e-mails and the lead report.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_repeats.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');
}

function test_submission_customer_field()
{
	$name = array('id' => 1, 'type' => 'text box', 'contact_field' => 'first_name');
	$plain = array('id' => 2, 'type' => 'email address', 'contact_field' => '');
	$second = array('id' => 3, 'type' => 'email address', 'contact_field' => '');
	$connected = array('id' => 4, 'type' => 'email address', 'contact_field' => 'email_address');

	pg_assert_same(null, pg_submission_customer_field(array($name)), 'no e-mail field, no box');
	pg_assert_same(2, pg_submission_customer_field(array($name, $plain))['id'], 'the only one');
	pg_assert_same(null, pg_submission_customer_field(array($plain, $second)), 'two, none connected: nobody is guessed');
	pg_assert_same(4, pg_submission_customer_field(array($plain, $second, $connected))['id'], 'the connected one decides');
}

function test_submission_customer_choice_stands_only_for_what_was_shown()
{
	$refusal = function ($choice, $typed, $shown, $offered, $seen, $may_new = true) {
		return pg_submission_customer_refusal($choice, $typed, $shown, $offered, $seen, $may_new);
	};

	pg_assert_same('', $refusal('', 'a@example.com', '', array(5), array()), 'no choice: saved as before');
	pg_assert_same('address', $refusal('ask', '', '', array(), array()), 'no address to look for');
	pg_assert_same('ask', $refusal('ask', 'a@example.com', '', array(5), array()), 'without scripts the choices come back');
	pg_assert_same('', $refusal('5', 'a@example.com', 'a@example.com', array(5, 6), array(5, 6)));
	pg_assert_same('', $refusal('5', 'A@Example.com ', 'a@example.com', array(5), array(5)), 'the same address written otherwise');
	pg_assert_same('changed', $refusal('5', 'b@example.com', 'a@example.com', array(5), array(5)), 'another address was typed after the choice');
	pg_assert_same('changed', $refusal('7', 'a@example.com', 'a@example.com', array(5), array(5)), 'a contact that is gone, of another address or not the person\'s to open');
	pg_assert_same('', $refusal('new', 'a@example.com', 'a@example.com', array(5), array(5)), 'a new one beside the one shown');
	pg_assert_same('changed', $refusal('new', 'a@example.com', 'a@example.com', array(5), array()), 'a contact made meanwhile is shown first');
	pg_assert_same('changed', $refusal('new', 'a@example.com', 'a@example.com', array(), array(), false), 'a person who may not make one');
}

function test_submission_customer_posted_values()
{
	pg_assert_same(array('choice' => '12', 'seen' => array(12, 13)), pg_submission_customer_posted('12', '12,13'));
	pg_assert_same('new', pg_submission_customer_posted('new', '')['choice']);

	foreach (array('0', '-3', '1 OR 1=1', 'all', array('5'), null) as $odd) {
		pg_assert_same('', pg_submission_customer_posted($odd, array('x'))['choice']);
	}

	pg_assert_same(array(), pg_submission_customer_posted('new', "0,x,')")['seen']);
}

function test_submission_customer_groups_of_a_new_contact()
{
	pg_assert_same(array('may' => true, 'groups' => array(), 'pick' => array()), pg_submission_customer_groups(0, null), 'whoever reaches every contact needs none');
	pg_assert_same(array(4), pg_submission_customer_groups(4, null)['groups'], 'the form\'s own group');
	pg_assert_same(false, pg_submission_customer_groups(4, array())['may'], 'nowhere the person could open the contact again');
	pg_assert_same(array(8), pg_submission_customer_groups(4, array(8 => 'Mine'))['groups'], 'the form\'s group is not theirs');
	pg_assert_same(array(4), pg_submission_customer_groups(4, array(4 => 'Form', 8 => 'Mine'))['groups']);

	$own = array(8 => 'Mine', 9 => 'Ours');
	pg_assert_same(array('may' => true, 'groups' => array(), 'pick' => $own), pg_submission_customer_groups(4, $own), 'one has to be picked');
	pg_assert_same(array(9), pg_submission_customer_groups(4, $own, 9)['groups']);
	pg_assert_same(array(), pg_submission_customer_groups(4, $own, 4)['groups'], 'not one that is not theirs');
}

function test_submission_customer_new_contact_has_no_consent()
{
	pg_assert_same(
		array('first_name' => 'Ada', 'email_address' => 'ada@example.com'),
		pg_submission_customer_columns(array('first_name' => 'Ada', 'opt_in' => '1', 'opt_in_unasked' => '0', 'email_address' => 'ada@example.com'), 'ada@example.com'),
		'a box staff ticked is not the person\'s answer');
	pg_assert_same(array('email_address' => 'ada@example.com'), pg_submission_customer_columns(array(), 'ada@example.com'), 'a field not connected to the contact');
}

function test_submission_customer_choices_choose_nobody()
{
	$groups = array('may' => true, 'groups' => array(), 'pick' => array());
	$contacts = array(
		array('id' => 5, 'first_name' => 'Ada', 'last_name' => '<Lovelace>', 'company' => 'Engines', 'mobile_phone' => '', 'home_phone' => '555', 'business_phone' => '', 'home_city' => 'Leeds', 'business_city' => ''),
		array('id' => 6, 'first_name' => '', 'last_name' => '', 'company' => ''),
	);
	$html = pg_submission_customer_choices('a@example.com', $contacts, $groups);

	pg_assert_same(1, preg_match_all('/ checked>/', $html), 'one choice is made');
	pg_assert_contains('value="" id="customer_none" checked>', $html, 'and it is no customer');
	pg_assert_contains('value="5"', $html);
	pg_assert_contains('value="6"', $html, 'every contact of the address');
	pg_assert_contains('value="new"', $html);
	pg_assert_contains('&lt;Lovelace&gt;', $html);
	pg_assert_contains('Engines · 555 · Leeds', $html);
	pg_assert_contains('name="customer_seen" value="5,6"', $html);

	pg_assert_contains('id="customer_6" checked>', pg_submission_customer_choices('a@example.com', $contacts, $groups, '6'), 'a refused save keeps the choice');
	pg_assert_contains('id="customer_none" checked>', pg_submission_customer_choices('a@example.com', $contacts, $groups, '7'), 'one no longer offered falls');

	$none = pg_submission_customer_choices('', array(), $groups);
	pg_assert_false(strpos($none, 'value="new"'), 'no address, no contact to make');
	pg_assert_false(strpos(pg_submission_customer_choices('a@example.com', array(), array('may' => false) + $groups), 'value="new"'));

	$pick = pg_submission_customer_choices('a@example.com', array(), array('may' => true, 'groups' => array(), 'pick' => array(8 => 'Mine', 9 => 'Ours')), 'new', 9);
	pg_assert_contains('<option value="9" selected>Ours</option>', $pick);
}

function _test_submission_customer_db()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec("CREATE TABLE user (user_id INTEGER, user_role INTEGER, user_manage_forms TEXT, user_contact INTEGER);
		CREATE TABLE forms (id INTEGER, user_id INTEGER, contact_id INTEGER, ip_address INTEGER);
		CREATE TABLE form_fields (id INTEGER, contact_field TEXT);
		CREATE TABLE form_data (form_id INTEGER, form_field_id INTEGER, data TEXT);
		INSERT INTO form_fields VALUES (1, 'email_address'), (2, '');
		INSERT INTO user VALUES (1, 0, 'no', NULL), (2, 3, 'yes', 20), (3, 3, 'no', 30), (4, 3, 'no', 40);
		INSERT INTO forms VALUES (10, 1, 30, 0), (11, 2, 30, 0), (12, 2, 20, 0), (13, 1, 0, 0), (14, 3, 30, 99), (15, 4, 30, 99), (16, 1, 30, 0), (17, 9, 30, 0), (18, 0, 30, 99);
		INSERT INTO form_data SELECT id, 1, 'c@example.com' FROM forms WHERE id <> 16;
		INSERT INTO form_data VALUES (16, 1, 'corrected@example.com')");

	return $db;
}

function _test_submission_customer_ids($where)
{
	// SQLite has no BINARY type; a BLOB compares byte by byte as it does.
	$sql = str_ireplace(array('AS BINARY', ' TRUE ', ' FALSE '), array('AS BLOB', ' 1 ', ' 0 '), 'SELECT id FROM forms WHERE ' . $where . ' ORDER BY id');

	return array_map('intval', _test_submission_customer_db()->query($sql)->fetchAll(PDO::FETCH_COLUMN));
}

function test_submission_typed_for_somebody_else()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	pg_assert_same(array(10, 11, 16), _test_submission_customer_ids(pg_submission_typed_sql()),
		'staff, for a contact that is not their own; not their own form, one without a contact or one sent on the site');
}

function test_submission_customer_in_my_account()
{
	$where = pg_submission_customer_account_sql(3, 'c@example.com', array(30));
	pg_assert_contains("contact_field = 'email_address'", $where);
	pg_assert_false(strpos(pg_submission_customer_account_sql(3, '', array(30)), 'contact_id IN'), 'an address not proven gives nothing');
	pg_assert_false(strpos(pg_submission_customer_account_sql(3, 'c@example.com', array()), 'contact_id IN'));

	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	pg_assert_same(array(14), _test_submission_customer_ids(pg_submission_customer_account_sql(3, '', array(30))), 'not proven: what the account sent itself');
	pg_assert_same(array(13), _test_submission_customer_ids(pg_submission_customer_account_sql(1, 'staff@example.com', array())), 'the customer\'s request is not the staff member\'s');
	pg_assert_same(array(12), _test_submission_customer_ids(pg_submission_customer_account_sql(2, '', array())), 'their own stays');
	pg_assert_same(array(15), _test_submission_customer_ids(pg_submission_customer_account_sql(4, '', array())), 'a member\'s form for somebody else stays in their list');
}

function test_submission_customer_application_mail_address()
{
	$row = array('id' => 1, 'form_id' => 2, 'reference_code' => 'A', 'decision' => 0, 'mailed_at' => 0, 'user_id' => 1, 'contact_id' => 30,
		'user_email' => 'staff@example.com', 'user_role' => 0, 'user_manage_forms' => 'no', 'user_contact' => null, 'contact_email' => 'c@example.com');
	$got = pg_application_repeat_row($row, array(), array('c@example.com'));

	pg_assert_same('c@example.com', $got['email'], 'the decision goes to the customer');
	pg_assert_same('c@example.com', $got['address']);
	pg_assert_same(30, $got['contact_id']);
	pg_assert_same('staff@example.com', pg_application_repeat_row(array('contact_id' => 0, 'contact_email' => null) + $row, array(), array())['email'], 'typed in without a customer: as before');
}

function test_submission_customer_wiring()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_submitted_form.php');
	pg_assert_contains("&& validate_contacts_access(\$user, true)) ? pg_submission_customer_choices_read(", $screen, 'the contacts are read only by whoever has the contacts right');
	pg_assert_true(strpos($screen, "isset(\$_POST['customer_choices'])") > strpos($screen, 'validate_token_field();'), 'after the form token');
	pg_assert_true(strpos($screen, 'pg_submission_customer_check(') < strpos($screen, 'pg_submitted_form_create($liveform'));

	$create = pg_test_function_source('pg_submitted_form_create', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php'));
	pg_assert_true(strpos($create, 'pg_submission_customer_tie(') < strpos($create, 'pg_send_custom_form_notifications('), 'tied before anything is sent');
	pg_assert_true(strpos($create, 'pg_submission_customer_tie(') < strpos($create, 'pg_application_entry_record('));

	pg_assert_contains('NOT " . pg_submission_typed_sql()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php'), 'no earlier act of the person\'s own');
	pg_assert_contains('pg_submission_customer_address($submitted_form_id)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php'));
	pg_assert_contains('pg_submission_customer_address($form_id)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_mails.php'));
}
