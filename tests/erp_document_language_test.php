<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the ERP writes to an outsider is in the account's document language,
 * the site's when the account names none, whatever language the panel or the
 * job that sends it speaks. The mail and the document attached to it ask the
 * same reader.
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

// One of the site's languages, or nothing: a language the site has removed
// reads as blank, and the code is kept as the site writes it.
function test_erp_document_language_known()
{
	$site = pg_tr_source_language();

	pg_assert_same('', erp_account_language_known('', array('fr', 'en-GB')), 'blank stays blank');
	pg_assert_same($site, erp_account_language_known($site, array('fr')), 'the site\'s own language');
	pg_assert_same('fr', erp_account_language_known('fr', array('fr')), 'a language the site serves');
	pg_assert_same('fr', erp_account_language_known(' FR ', array('fr')), 'written another way');
	pg_assert_same('en-GB', erp_account_language_known('en-gb', array('en-GB')), 'the code as the site keeps it');
	pg_assert_same('', erp_account_language_known('it', array('fr')), 'a language the site has removed');
	pg_assert_same('', erp_account_language_known(array('fr'), array('fr')), 'not a code');
}

// A spreadsheet names a language by its code or by its name.
function test_erp_document_language_parse()
{
	$options = array('de' => 'Deutsch', 'fr' => 'Français', 'pt-BR' => 'Português (Brasil)');

	pg_assert_same('', erp_account_language_parse('', $options), 'blank');
	pg_assert_same('fr', erp_account_language_parse('fr', $options), 'code');
	pg_assert_same('pt-BR', erp_account_language_parse('PT-br', $options), 'code in another case');
	pg_assert_same('de', erp_account_language_parse('Deutsch', $options), 'the name the form shows');
	pg_assert_same('de', erp_account_language_parse('German', $options), 'English name');
	pg_assert_same('fr', erp_account_language_parse(' FRANÇAIS ', $options), 'capitals');
	pg_assert_same(null, erp_account_language_parse('Italian', $options), 'a language the site does not have');
}

// The wrapper holds the language it is given, the site's for none, and gives
// the request its own back.
function test_erp_document_language_wrapper()
{
	$site = pg_tr_source_language();
	$panel = ($site === 'tr') ? 'en' : 'tr';

	$seen = pg_tr_hold_language($panel, function () {
		return array(
			'none'  => erp_outsider_lang('', 'pg_tr_language'),
			'named' => erp_outsider_lang('fr', 'pg_tr_language'),
			'after' => pg_tr_language(),
		);
	});

	pg_assert_same($site, $seen['none'], 'no language named: the site\'s');
	pg_assert_same('fr', $seen['named'], 'the language named');
	pg_assert_same($panel, $seen['after'], 'the panel gets its language back');
}

// Words that were read once in the panel's language are not carried into the
// document: a withholding's label follows the language held now.
function test_erp_document_language_withholding_labels()
{
	$read = function () {
		$codes = erp_withholding_codes();

		return $codes['612']['label'];
	};

	$english = pg_tr_hold_language('en', $read);
	$turkish = pg_tr_hold_language('tr', $read);

	pg_assert_same('Cleaning service', $english, 'English');
	pg_assert_true($turkish !== $english, 'Turkish after English');
	pg_assert_same($english, pg_tr_hold_language('en', $read), 'and back');
}

// The day is written the way of the document's language: a German document
// has points, an American store's English one starts with the month.
function test_erp_document_language_dates()
{
	pg_assert_same(
		pg_tr_hold_language('de', function () {
			return prepare_form_data_for_output('2026-12-24', 'date', false, pg_sw_default_date_format('date'));
		}),
		pg_tr_hold_language('de', function () {
			return erp_document_date('2026-12-24');
		}),
		'the held language\'s pattern'
	);
	pg_assert_same('', erp_document_date('0000-00-00'), 'an unset date');
}

// Every mail and document to an outsider asks the one reader.
function test_erp_document_language_readers()
{
	$readers = array(
		'erp_mail_invoice_lang', 'erp_quote_html', 'erp_quote_mail_defaults', 'erp_quote_mail_send',
		'erp_purchase_order_html', 'erp_purchase_order_mail_defaults', 'erp_purchase_order_mail_send',
		'erp_overdue_notify_customers', 'erp_overdue_sms_queue',
		'erp_reconciliation_html', 'erp_reconciliation_send',
	);

	foreach ($readers as $function) {
		pg_assert_contains('erp_account_language(', pg_test_function_source($function), $function);
	}

	foreach (array('erp_invoice_html', 'erp_waybill_html') as $function) {
		pg_assert_contains('return erp_mail_invoice_lang($', pg_test_function_source($function), $function);
	}

	pg_assert_same('said', erp_mail_invoice_lang(array('order_id' => 0), function () {
		return 'said';
	}), 'an invoice with no order');
	pg_assert_contains('pg_order_mail_lang(', pg_test_function_source('erp_mail_invoice_lang'), 'an order keeps its language');
}

// An account opened from an order takes the language the customer ordered in.
function test_erp_document_language_from_order()
{
	$data = erp_account_data_with_order(
		array('title' => 'Dupont', 'address' => 'x', 'email' => 'a@example.com', 'phone' => '1', 'country_code' => 'FR'),
		array('legal_acceptance' => ''),
		5
	);

	pg_assert_true(!array_key_exists('language', $data), 'an order that kept no language names none');
	pg_assert_contains('pg_order_legal_acceptance_read(', pg_test_function_source('erp_account_data_with_order'), 'the order\'s language');
}

// A save that does not name the field keeps what the account has, and the
// column is written only where the update has added it.
function test_erp_document_language_save()
{
	$source = pg_test_function_source('erp_account_save');

	pg_assert_contains("array_key_exists('language', \$data)", $source, 'only when named');
	pg_assert_contains("waf_table_has_column('erp_accounts', 'language')", $source, 'only once the column is there');
}

// A row of the import names the language, keeps the card's own when the cell
// is empty, and says so when the site does not have it.
function test_erp_document_language_import_row()
{
	$site = pg_tr_source_language();
	$row = function ($value) {
		return erp_import_normalize_row(array('Dupont', $value), array(0 => 'title', 1 => 'language'), array('kind' => 'customer', 'currency' => 'EUR', 'country_code' => 'FR'),
			array('title' => array('length' => 255), 'language' => array('length' => 60)));
	};

	pg_assert_same($site, $row(strtoupper($site))['language'], 'the code');
	pg_assert_true(!array_key_exists('language', $row('')), 'an empty cell');
	pg_assert_same(array('language' => 'Klingon'), $row('Klingon')['unparsed'], 'no language of the site');

	$merged = erp_import_merge(array_fill_keys(array('id', 'kind', 'title', 'is_person', 'tax_number', 'tax_office', 'email', 'phone', 'address',
		'district', 'city', 'country_code', 'postcode', 'currency', 'contact_id', 'status', 'notes', 'balance_fc'), ''), $row(''));
	pg_assert_true(!array_key_exists('language', $merged), 'the save is not told of it');
}

// The API answers with the field and takes it; the letter's data names the
// language it is written in.
function test_erp_document_language_api_and_export()
{
	pg_assert_same('string', erp_api_account_schema()['language']);
	pg_assert_same(pg_tr_source_language(), erp_api_account_language(' ' . pg_tr_source_language() . ' '));
	pg_assert_same('', erp_api_account_language(''), 'blank is the site\'s own');
	pg_assert_contains('erp_account_language_known(', pg_test_function_source('erp_export_rows_csv_accounts'));
	pg_assert_contains("\$data['language'] = (string) lang(array('info' => ''))", pg_test_function_source('erp_reconciliation_letter_data'));
}

// The line naming the quote is printed on the invoice.
function test_erp_document_language_quote_reference()
{
	pg_assert_contains('erp_outsider_lang(erp_account_language($quote[\'account_id\']), ', pg_test_function_source('erp_quote_invoice_data'));
}
