<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the certificates on the contact card and the API's customer: what
 * is refused, what End today, Remove and a sent list write, what the list
 * draws, and what a deleted, merged, exported and erased contact does with
 * them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

function tax_exemption_card_test_places()
{
	return array(
		'US' => array('label' => 'United States', 'states' => array('CA' => 'California', 'TX' => 'Texas')),
		'TR' => array('label' => 'Türkiye', 'states' => array(34 => 'İstanbul')),
		'MC' => array('label' => 'Monaco', 'states' => array()),
	);
}

function tax_exemption_card_test_row($id, $contact, $country, $state, $number, $until, $note = '')
{
	return array('id' => $id, 'contact_id' => $contact, 'country' => $country, 'state' => $state, 'certificate_number' => $number, 'valid_until' => $until, 'note' => $note);
}

function tax_exemption_card_test_run(array $rows, array $calls)
{
	$out = array();

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_exemption_writes_run.php') . ' ' . escapeshellarg(json_encode(array('rows' => $rows, 'call' => $calls))), $out, $code);
	$answer = json_decode(implode("\n", $out), true);

	pg_assert_true(($code === 0) && is_array($answer), 'the run answers: ' . implode("\n", $out));

	return $answer;
}

function test_tax_exemption_checked_keeps_the_shops_own_codes()
{
	$places = tax_exemption_card_test_places();
	$checked = pg_tax_exemption_checked(array('country' => ' us ', 'state' => 'tx', 'certificate_number' => ' A-1 ', 'valid_until' => '2027-02-28', 'note' => ''), $places);

	pg_assert_same(array(), $checked['errors']);
	pg_assert_same(array('country' => 'US', 'state' => 'TX', 'certificate_number' => 'A-1', 'valid_until' => '2027-02-28', 'note' => ''), $checked['row']);

	$everywhere = pg_tax_exemption_checked(array('certificate_number' => '7', 'valid_until' => null), $places);

	pg_assert_same(array(), $everywhere['errors'], 'no country: everywhere, no day: no end');
	pg_assert_same(null, $everywhere['row']['valid_until']);
	pg_assert_same('34', pg_tax_exemption_checked(array('country' => 'TR', 'state' => '34', 'certificate_number' => '7'), $places)['row']['state'], 'a code of digits');
}

function test_tax_exemption_checked_refuses()
{
	$cases = array(
		'country' => array('country' => 'XX'),
		'state' => array('country' => 'US', 'state' => 'BY'),
		'certificate_number' => array('certificate_number' => ' '),
		'valid_until' => array('valid_until' => '2027-02-30'),
		'note' => array('note' => str_repeat('n', 256)),
	);

	foreach ($cases as $field => $sent) {
		pg_assert_same(array($field), array_keys(pg_tax_exemption_checked($sent + array('certificate_number' => '7'), tax_exemption_card_test_places())['errors']), $field);
	}

	foreach (array(array('state' => 'TX'), array('country' => 'MC', 'state' => 'X')) as $sent) {
		pg_assert_same(array('state'), array_keys(pg_tax_exemption_checked($sent + array('certificate_number' => '7'), tax_exemption_card_test_places())['errors']), 'a state that is in no such country');
	}

	foreach (array('31.12.2027', '0000-00-00', "2027-01-01\n;", '1') as $day) {
		$errors = pg_tax_exemption_checked(array('certificate_number' => '7', 'valid_until' => $day), tax_exemption_card_test_places())['errors'];
		pg_assert_same(array('valid_until'), array_keys($errors), 'day ' . json_encode($day));
	}

	pg_assert_same(array('certificate_number'), array_keys(pg_tax_exemption_checked(array('certificate_number' => array('7')), array())['errors']), 'a list is no number');
	pg_assert_same(array('certificate_number'), array_keys(pg_tax_exemption_checked(array('certificate_number' => str_repeat('1', 101)), array())['errors']), 'longer than its column');
}

function test_tax_exemption_card_writes_only_its_own_contact()
{
	$rows = array(
		tax_exemption_card_test_row(1, 7, 'US', 'TX', 'A-1', null),
		tax_exemption_card_test_row(2, 7, 'US', 'CA', 'A-2', '2020-01-01'),
		tax_exemption_card_test_row(3, 9, '', '', 'B-1', null),
	);

	$ran = tax_exemption_card_test_run($rows, array(
		array('pg_tax_exemption_end', array(7, 1, '2026-12-25')),
		array('pg_tax_exemption_end', array(7, 2, '2026-12-25')),
		array('pg_tax_exemption_end', array(7, 3, '2026-12-25')),
		array('pg_tax_exemption_remove', array(7, 3)),
	));

	pg_assert_same(array('2026-12-25', '2020-01-01', null), array_column($ran['rows'], 'valid_until'), 'today is the last day; an ended one and another contact\'s stay');
	pg_assert_same(1, count($ran['audit']), 'one line, for the one change');
	pg_assert_same(array('update', 'contact', 7), array_slice($ran['audit'][0], 0, 3));
	pg_assert_same("US-TX | A-1\nUS-CA | A-2 | 2020-01-01", $ran['audit'][0][3]['tax_exemptions']);
	pg_assert_same("US-TX | A-1 | 2026-12-25\nUS-CA | A-2 | 2020-01-01", $ran['audit'][0][4]['tax_exemptions']);

	$removed = tax_exemption_card_test_run($rows, array(array('pg_tax_exemption_remove', array(7, 2))));

	pg_assert_same(array(1, 3), array_column($removed['rows'], 'id'));
}

function test_tax_exemption_list_sent_replaces_and_keeps_what_is_the_same()
{
	$rows = array(
		tax_exemption_card_test_row(1, 7, 'US', 'TX', 'A-1', null),
		tax_exemption_card_test_row(2, 7, 'US', 'CA', 'A-2', '2020-01-01'),
		tax_exemption_card_test_row(3, 9, '', '', 'B-1', null),
	);
	$same = array('country' => 'US', 'state' => 'TX', 'certificate_number' => 'A-1', 'valid_until' => null, 'note' => '');
	$new = array('country' => '', 'state' => '', 'certificate_number' => 'A-3', 'valid_until' => '2027-01-31', 'note' => 'n');

	$ran = tax_exemption_card_test_run($rows, array(array('pg_tax_exemptions_replace', array(7, array($same, $new), 5))));

	pg_assert_same(array(1, 3, 4), array_column($ran['rows'], 'id'));
	pg_assert_same('5', $ran['rows'][2]['created_user_id'], 'who sent it');

	$kept = array('country' => '', 'state' => '', 'certificate_number' => 'B-1', 'valid_until' => null, 'note' => '');
	$again = tax_exemption_card_test_run($rows, array(array('pg_tax_exemptions_replace', array(9, array($kept), 5))));

	pg_assert_same(array(), $again['asked'], 'the same list writes nothing');
	pg_assert_same(array(), $again['audit']);

	$none = tax_exemption_card_test_run($rows, array(array('pg_tax_exemptions_replace', array(7, array(), 5))));

	pg_assert_same(array(3), array_column($none['rows'], 'id'), 'an empty list takes every one off');
}

function test_tax_exemption_card_list()
{
	$html = pg_tax_exemption_card_rows(array(
		tax_exemption_card_test_row(1, 7, 'US', '', 'OLD', '2026-12-24'),
		tax_exemption_card_test_row(2, 7, 'US', 'TX', '<b>', null, 'n & m'),
		tax_exemption_card_test_row(3, 7, 'ZZ', 'Q', 'LAST', '2026-12-25'),
	), tax_exemption_card_test_places(), '2026-12-25');

	pg_assert_contains('United States · Texas', $html);
	pg_assert_contains('&lt;b&gt;', $html);
	pg_assert_contains('n &amp; m', $html);
	pg_assert_contains('ZZ · Q', $html, 'a code the shop no longer lists');
	pg_assert_same(2, substr_count($html, 'pg-tone-teal'), 'the last day itself is valid');
	pg_assert_same(1, substr_count($html, 'pg-tone-gray'));
	pg_assert_true(strpos($html, 'OLD') > strpos($html, 'LAST'), 'the ended ones last');
	pg_assert_same(1, substr_count($html, 'data-pg-tax-exemption="end"'), 'nothing to end on an ended one or on its last day');
	pg_assert_same(3, substr_count($html, 'data-pg-tax-exemption="remove"'));
	pg_assert_same(false, strpos(pg_tax_exemption_card_rows(array(), array(), '2026-12-25'), 'data-pg-tax-exemption'));
}

function test_tax_exemption_card_countries_of_the_dialog()
{
	pg_assert_same(
		array(array('US', 'United States', array(array('CA', 'California'), array('TX', 'Texas'))), array('TR', 'Türkiye', array(array('34', 'İstanbul'))), array('MC', 'Monaco', array())),
		pg_tax_exemption_card_places(tax_exemption_card_test_places())
	);

	pg_assert_same(array(), pg_tax_exemption_places(array('', '')), 'certificates that hold everywhere name no country to read');
}

// Every place that deletes a contact, but the merge, which hands the rows to
// the contact that stays before it deletes (pg_contact_holders_move()), and
// the undo of an import, which keeps a contact that has one
// (pg_import_contact_in_use()).
function test_tax_exemption_rows_go_with_a_deleted_contact()
{
	$files = array(
		'edit_contact.php', 'edit_contacts.php', 'view_contacts.php', 'includes/api/resources/customers.php',
		'includes/fn/submitted_form_contacts.php', 'includes/workspace/changes.php',
	);
	$deleting = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) === '.php') && (strpos($path, 'data/') !== 0) && preg_match('/DELETE FROM contacts WHERE|DELETE FROM contacts\s+WHERE/', (string) file_get_contents($file->getPathname()))) {
			$deleting[] = $path;
		}
	}

	$deleting = array_values(array_diff($deleting, array('includes/import/write_contact.php')));
	sort($deleting);
	sort($files);
	pg_assert_same($files, $deleting, 'the places that delete a contact');

	foreach ($files as $file) {
		pg_assert_contains('pg_tax_exemptions_contact_deleted(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	$ran = tax_exemption_card_test_run(array(
		tax_exemption_card_test_row(1, 7, '', '', 'A', null),
		tax_exemption_card_test_row(2, 9, '', '', 'B', null),
	), array(array('pg_tax_exemptions_contact_deleted', array(array(7, '0', 'x')))));

	pg_assert_same(array(2), array_column($ran['rows'], 'id'));

	// An order placed keeps what it stored of the exemption: the delete
	// writes to the certificates' table alone.
	pg_assert_same(array('DELETE FROM contact_tax_exemptions WHERE contact_id IN (7)'), $ran['asked']);
}

function test_tax_exemption_rows_follow_a_merge()
{
	pg_assert_same(array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'), pg_contact_holders()['contact_tax_exemptions']);

	$merge = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');

	pg_assert_true(strpos($merge, 'pg_contact_holders_move($merged_ids, $keep_id);') < strpos($merge, "'contacts' => 'id') as \$table"), 'moved before the merged contacts go');
	pg_assert_same(false, strpos($merge, 'pg_tax_exemptions_contact_deleted'));
}

function test_tax_exemption_rows_are_exported_and_erased()
{
	pg_assert_true(isset(pg_privacy_export_sections()['tax_exemptions']), 'the export names them');
	pg_assert_contains('certificate_number', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php'));
	pg_assert_same('delete', pg_privacy_erase_tables()['contact_tax_exemptions']['action'], 'the erasure deletes them');
	pg_assert_same('', pg_privacy_erase_audit_fields()['contact']['tax_exemptions'], 'the audit trail\'s copy goes too');
}

function test_tax_exemption_on_the_api_customer()
{
	$present = api_customer_exemption_present(tax_exemption_card_test_row(1, 7, 'US', '', 'A-1', '2000-01-01'));

	pg_assert_same(array('country' => 'US', 'state' => null, 'certificate_number' => 'A-1', 'valid_until' => '2000-01-01', 'note' => null, 'valid' => false), $present);
	pg_assert_same(array_keys(api_customer_exemption_schema()), array_keys($present), 'declared');
	pg_assert_same('CustomerTaxExemption[]', api_customer_schema()['tax_exemptions']);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');

	pg_assert_same(4, substr_count($source, 'api_customer_present(api_customer_rows_exemptions(array($row))[0])'), 'one customer, a new, a changed and an allowed one');
	pg_assert_same(1, substr_count($source, 'foreach (api_customer_rows_exemptions($rows) as $row)'), 'the list, in one read');
	pg_assert_same(0, preg_match('/api_ok\(api_customer_present\(\$row\)/', $source), 'no answer without them');

	foreach (api_schema() as $route) {
		if (in_array($route['id'], array('customers.create', 'customers.update'), true)) {
			pg_assert_same('customers:write', $route['scope']);
			pg_assert_true(in_array('tax_exemptions', array_column($route['params'], 'name'), true), $route['id']);
		}
	}
}

// No door reads the table itself.
function test_tax_exemption_table_is_read_in_one_file()
{
	foreach (array('edit_contact.php', 'includes/fn/tax_exemption_card.php', 'includes/api/resources/customers.php') as $file) {
		pg_assert_same(0, preg_match('/(?:FROM|INTO|UPDATE)\s+contact_tax_exemptions/i', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}
}
