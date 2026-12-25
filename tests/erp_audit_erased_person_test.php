<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the erasure of a person changes in the ERP audit trail
 * (includes/erp/audit.php, includes/fn/privacy.php): the name goes from the
 * lines of the person's current account, everything else a line says stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function erp_audit_erased_person_token($value)
{
	return ($value === '') ? '' : 'token';
}

function erp_audit_erased_person_change(array $row)
{
	return erp_audit_erase_event_row($row, pg_privacy_erase_erp_audit_fields(), 'Deleted customer', 'erp_audit_erased_person_token');
}

// The account's own line: the title it is shown under after the erasure, the
// tax number the erasure writes; the kind, ids and currency as they were.
function test_erp_audit_erase_account_line()
{
	$row = array(
		'object_type' => 'account',
		'label' => 'Defne Örnek',
		'detail' => '{"id":5,"kind":"customer","title":"Defne Örnek","tax_number":"11111111110","contact_id":9,"currency":"TRY"}',
	);
	$changes = erp_audit_erased_person_change($row);

	pg_assert_same(array('label', 'detail'), array_keys($changes), 'only the label and the detail');
	pg_assert_same('Deleted customer', $changes['label'], 'the label is the account title after the erasure');
	pg_assert_same('{"id":5,"kind":"customer","title":"Deleted customer","tax_number":"","contact_id":9,"currency":"TRY"}', $changes['detail'], 'the other keys stay');
	pg_assert_same(array(), erp_audit_erased_person_change(array_merge($row, $changes)), 'a second run changes nothing');
}

// A document's line keeps its number; only a key naming the buyer changes.
// A quote's "state" is where the quote stands, not the province.
function test_erp_audit_erase_document_lines()
{
	$quote = array(
		'object_type' => 'quote',
		'label' => 'TKL-7',
		'detail' => '{"id":7,"number":"TKL-7","state":"accepted","account_id":5,"grand_total":1200,"signer_name":"Defne Örnek","signed_at":"2026-11-17T11:02:00Z"}',
	);
	$changes = erp_audit_erased_person_change($quote);

	pg_assert_same(array('detail'), array_keys($changes), 'the number stays');
	pg_assert_same('{"id":7,"number":"TKL-7","state":"accepted","account_id":5,"grand_total":1200,"signer_name":"Deleted customer","signed_at":"2026-11-17T11:02:00Z"}', $changes['detail'], 'the signer only');

	foreach (array('invoice', 'receipt', 'waybill', 'purchase_order') as $type) {
		pg_assert_same(array(), erp_audit_erased_person_change(array(
			'object_type' => $type,
			'label' => 'A-1',
			'detail' => '{"id":1,"number":"A-1","account_id":5,"grand_total":100,"carrier_title":"Örnek Kargo","edoc":{"provider":"","status":""}}',
		)), $type . ' names no buyer');
	}

	pg_assert_same(array(), erp_audit_erased_person_change(array('object_type' => 'quote', 'label' => 'x', 'detail' => 'not json')), 'nothing to read');
	pg_assert_same(array(), erp_audit_erased_person_change(array('object_type' => 'quote', 'label' => 'x', 'detail' => null)), 'no detail');
}

function test_erp_audit_erase_fields_follow_the_account()
{
	$fields = pg_privacy_erase_erp_audit_fields();
	$tables = pg_privacy_erase_tables();

	foreach (array('title', 'tax_number', 'tax_office', 'address', 'phone', 'email') as $column) {
		pg_assert_same($tables['erp_accounts']['fields'][$column], $fields['account'][$column], $column . ' as on the account');
	}

	pg_assert_false(isset($fields['account']['contact_id']), 'the ids stay');
	pg_assert_same(array('signer_name' => '{name}', 'note' => ''), $fields['quote'], 'a quote names its signer and keeps what the customer wrote');
}

// The title goes where it stands whole, never as a part of a longer name.
function test_erp_audit_erase_title_in_a_line()
{
	pg_assert_same('erp account (Deleted customer) was created', erp_audit_erase_title_in_line('erp account (Defne Örnek) was created', array('Defne Örnek'), 'Deleted customer'), 'the whole title');
	pg_assert_same('erp account (Defne Örnek Su) was created', erp_audit_erase_title_in_line('erp account (Defne Örnek Su) was created', array('Defne Örnek'), 'Deleted customer'), 'a longer title is another account');
	pg_assert_same('erp invoice (A-1) was created', erp_audit_erase_title_in_line('erp invoice (A-1) was created', array('Defne Örnek', ''), 'Deleted customer'), 'no title');

	pg_assert_same('erp quote (T-1) was signed by Deleted customer', erp_audit_erase_signer_in_line('erp quote (T-1) was signed by Defne Örnek', array('Defne Örnek'), 'Deleted customer'), 'the signer at the end');
	pg_assert_same('erp teklifi (T-1) Deleted customer tarafından imzalandı', erp_audit_erase_signer_in_line('erp teklifi (T-1) Defne Örnek tarafından imzalandı', array('Defne Örnek'), 'Deleted customer'), 'the signer inside');
	pg_assert_same('erp quote (T-1) was signed by Defne Örnekçi', erp_audit_erase_signer_in_line('erp quote (T-1) was signed by Defne Örnekçi', array('Defne Örnek'), 'Deleted customer'), 'a part of a word stays');
	pg_assert_same('by $1 \\0', erp_audit_erase_signer_in_line('by Ada', array('Ada'), '$1 \\0'), 'the new name is text');
}

// A line whose request announced nothing is the account's when it is one of
// the sentences that name an account, with the title in the account's place.
function test_erp_audit_erase_account_sentence()
{
	$name = 'Deleted customer';
	$erase = function ($line) use ($name) {
		return erp_audit_erase_account_sentence($line, array('Defne Örnek'), $name, erp_audit_account_sentences('en') + erp_audit_account_sentences('tr'));
	};

	pg_assert_same('erp account (Deleted customer) was changed', $erase('erp account (Defne Örnek) was changed'), 'English');
	pg_assert_same('cari hesap (Deleted customer) değiştirildi', $erase('cari hesap (Defne Örnek) değiştirildi'), 'Turkish');
	pg_assert_same('erp account (Deleted customer) was changed (API: Depo, k1)', $erase('erp account (Defne Örnek) was changed (API: Depo, k1)'), 'through the API');
	pg_assert_same('erp product (Defne Örnek) was taken off the price list of account (Deleted customer)', $erase('erp product (Defne Örnek) was taken off the price list of account (Defne Örnek)'), 'the account place only');

	foreach (array('erp till (Defne Örnek) was changed', 'erp stock count (#4) was started', 'erp account (Defne Örnek Su) was changed', 'erp product (Defne Örnek) was taken off the price list of account (Su)') as $line) {
		pg_assert_same($line, $erase($line), $line);
	}
}

// Every log line that names an account by its title is a known sentence, so
// a line added later cannot keep an erased name unnoticed.
function test_erp_audit_account_sentences_are_complete()
{
	$known = erp_audit_account_sentence_keys();
	$found = array();
	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/*erp*.php'), glob(PG_FUNCTIONS_DIR . '/includes/erp/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/erp/*/*.php'));

	foreach ($files as $file) {
		if (basename($file) === 'audit.php') {
			continue;
		}

		preg_match_all("/'(erp [^'\\n]*\\baccount \\(\\{var:(\\d)\\}\\)[^'\\n]*)'/u", (string) file_get_contents($file), $matches, PREG_SET_ORDER);

		foreach ($matches as $match) {
			$found[$match[1]] = (int) $match[2];
		}
	}

	ksort($found);
	ksort($known);
	pg_assert_same($found, $known, 'the sentences and the place of the title');
}

// What an erasure writes to a line of the trail: three text columns, by id.
function test_erp_audit_erase_leaves_who_what_and_when()
{
	$write = pg_test_function_source('erp_audit_erase_write');
	preg_match_all("/'(\\w+)'/", substr($write, 0, strpos($write, 'UPDATE')), $columns);
	pg_assert_same(array('label', 'description', 'detail'), $columns[1], 'the columns it may write');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');
	pg_assert_same(1, substr_count($source, 'UPDATE erp_audit_log'), 'one UPDATE');
	pg_assert_false(strpos($source, 'DELETE FROM erp_audit_log') !== false, 'no row is deleted');
}

// The trail is read by the account's old title, so its lines go before the
// account; a retention rule, which leaves the accounts, leaves them too.
function test_erp_audit_erase_runs_with_the_account()
{
	$order = array_keys(pg_privacy_erase_tables());
	pg_assert_true(array_search('erp_audit_log', $order, true) < array_search('erp_accounts', $order, true), 'before the account loses its title');

	foreach (array('erp_invoices', 'orders', 'contacts', 'user') as $table) {
		pg_assert_true(array_search('erp_audit_log', $order, true) < array_search($table, $order, true), 'before ' . $table . ' loses the addresses looked for');
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
	pg_assert_true(in_array('erp_audit_log', pg_privacy_rules_never_entries(), true), 'no retention rule reaches it');

	// The summary promises the name and the e-mail address, not the IP address
	// a line was written from.
	$words = pg_privacy_erase_section_words('erp_audit_log', pg_privacy_erase_tables()['erp_audit_log'], pg_privacy_inventory(), array('identity' => 'Identity', 'contact' => 'Contact', 'ip_cookie' => 'IP'), 'strval');
	pg_assert_same('Identity, Contact', $words, 'what the summary says is replaced');

	$row = array('event' => 'erp.account.erased', 'detail' => null);
	pg_assert_same(lang('Personal data erased'), erp_audit_event_text($row), 'the erasure has its sentence');
}
