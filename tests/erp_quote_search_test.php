<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the search of ERP > Quotes (erp_quote_search_where(),
 * includes/erp/quotes.php), shared with the Workspace's # list: the note, the
 * lines' text and the account's phone, e-mail and tax number, and a line's
 * text read out of the stored JSON.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');

/** The search with no database: the word's lines are the ones given. */
function erp_quote_search_test_where($search, $turkish = '')
{
	return erp_quote_search_where($search, $turkish, function ($term) {
		return ($term === 'gasket') ? array(7, 9) : array();
	});
}

function test_erp_quote_search_reads_note_lines_and_account()
{
	$where = erp_quote_search_test_where('gasket');

	foreach (array('q.full_number LIKE ?', 'q.notes LIKE ?', 'q.id IN (7, 9)', 'si.full_number LIKE ?', 'sa.title LIKE ?', 'sa.tax_number LIKE ?', 'sa.email LIKE ?') as $part) {
		pg_assert_contains($part, $where['sql']);
	}

	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));
	pg_assert_false(strpos($where['sql'], 'form_data') !== false, 'never the raw form');
	pg_assert_same(array('sql' => '', 'params' => array()), erp_quote_search_test_where(' '));
	pg_assert_contains('q.id IN (0)', erp_quote_search_test_where('price')['sql'], 'a word no line holds');
}

function test_erp_quote_search_every_word_in_any_field()
{
	$where = erp_quote_search_test_where('Miller SN-7781 (555) 123-4567 !gasket');

	pg_assert_same(4, substr_count($where['sql'], 'q.full_number LIKE ?'), 'a name, a serial number, one phone number, a word left out');
	pg_assert_same(1, substr_count($where['sql'], 'NOT COALESCE('));
	pg_assert_true(in_array('%5551234567%', $where['params'], true));
}

function test_erp_quote_search_wildcards_stand_for_themselves()
{
	$where = erp_quote_search_test_where('10%_');

	pg_assert_true(in_array('%10\\%\\_%', $where['params'], true));
	pg_assert_true(erp_quote_search_line_has('[{"description":"Labor 10%_ off"}]', '10%_'));
	pg_assert_false(erp_quote_search_line_has('[{"description":"Labor 100 off"}]', '10%_'));
}

function test_erp_quote_search_amount_and_date_as_the_invoice_search()
{
	$where = erp_quote_search_test_where('1,860.00');

	foreach (array('q.grand_total LIKE ?', 'q.grand_total_base LIKE ?', 'q.tax_total LIKE ?') as $part) {
		pg_assert_contains($part, $where['sql']);
	}

	pg_assert_true(in_array('%186000%', $where['params'], true));
	pg_assert_false(strpos(erp_quote_search_test_where('SN-1860')['sql'], 'q.grand_total') !== false);
}

function test_erp_quote_search_line_reads_descriptions_only()
{
	$line = '[{"product_id":12,"description":"Grouphead gasket","quantity":1,"unit_code":"C62","unit_price":4500,"tax_rate":8.25}]';

	pg_assert_true(erp_quote_search_line_has($line, 'GASKET'));
	pg_assert_true(erp_quote_search_line_has($line, 'head gas'));

	foreach (array('description', 'price', 'unit', '4500', 'C62', '":"') as $word) {
		pg_assert_false(erp_quote_search_line_has($line, $word), $word . ' is not in the text');
	}

	pg_assert_false(erp_quote_search_line_has('', 'gasket'));
	pg_assert_false(erp_quote_search_line_has('[null, 5, {"description":["gasket"]}]', 'gasket'), 'a damaged row');
}

function test_erp_quote_search_line_letters_and_escapes()
{
	pg_assert_true(erp_quote_search_line_has('[{"description":"S\u0131zd\u0131rmazl\u0131k contas\u0131"}]', 'sızdırmazlık'));
	pg_assert_true(erp_quote_search_line_has('[{"description":"Sızdırmazlık contası"}]', 'SIZDIRMAZLIK'));
	pg_assert_true(erp_quote_search_line_has('[{"description":"IŞIK"}]', 'ışık'));
	pg_assert_true(erp_quote_search_line_has('[{"description":"Türdichtung für Kühlschrank"}]', 'KÜHLSCHRANK'));
	pg_assert_true(erp_quote_search_line_has('[{"description":"Türdichtung"}]', 'turdichtung'), 'the database reads ü as u too');
	pg_assert_true(erp_quote_search_line_has('[{"description":"Großer Filter"}]', 'großer'));
	pg_assert_true(erp_quote_search_line_has('[{"description":"Fitting 1\/2\" brass"}]', '1/2"'));
}

function test_erp_quote_search_line_candidates()
{
	$where = erp_quote_search_line_where('1/2"', '');

	pg_assert_true(in_array('%1\\\\/2\\\\"%', $where['params'], true), 'as the JSON holds it');
	pg_assert_true(in_array('%1/2\\\\"%', $where['params'], true), 'a slash left alone');
	pg_assert_true(in_array('%\\\\u%', $where['params'], true), 'letters written as codes are decoded, not guessed');
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));
}

function test_erp_quote_search_one_account_condition()
{
	$account = erp_document_search_account_where('+1 (555) 123-4567');

	pg_assert_contains($account['sql'], erp_invoice_search_where('+1 (555) 123-4567')['sql']);
	pg_assert_contains($account['sql'], erp_quote_search_test_where('+1 (555) 123-4567', null)['sql']);
}

function test_erp_quote_search_has_one_reader()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');
	pg_assert_contains("erp_quote_search_sql((string) (\$filters['search'] ?? ''))", $source, 'the list');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
	pg_assert_contains('erp_quote_search_sql($query, pg_list_search_connection_charset())', $source, 'the # list');
	pg_assert_contains("pg_phone_search_or_sql(array('phone'), \$query)", $source, 'an account by its phone');
	pg_assert_contains("pg_phone_search_or_sql(array('c.mobile_phone', 'c.business_phone', 'c.home_phone'), \$query)", $source, 'a cart quote by its contact\'s phone');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_quotes.php');
	pg_assert_contains("erp_invoice_search_text(\$_GET['search'] ?? '')", $source);
	pg_assert_contains("lang('Number, account, phone, note or line')", $source, 'the box says what it reads');
}
