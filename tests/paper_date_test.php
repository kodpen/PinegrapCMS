<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the date on a paper (pg_paper_date(), includes/fn/paper_date.php):
 * the month is a word where the paper's language and the site write day and
 * month in different orders, nothing changes where they agree, and every
 * paper asks the one helper while the files a machine reads never do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/paper_date.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function paper_date_in($language, $site, $value = '2026-04-03', $type = 'date')
{
	return pg_tr_hold_language($language, function () use ($value, $type, $site) {
		return pg_paper_date($value, $type, null, $site);
	});
}

function test_paper_date_month_is_a_word_where_the_orders_differ()
{
	pg_assert_same('3 April 2026', paper_date_in('en', 'day_month'), 'an English paper of a day-first shop');
	pg_assert_same('3 Nisan 2026', paper_date_in('tr', 'month_day'), 'a Turkish one of a month-first shop');
	pg_assert_same('3. April 2026', paper_date_in('de', 'month_day'), 'German keeps its full stop');
	pg_assert_same('3 de abril de 2026', paper_date_in('es', 'month_day'), 'Spanish its "de"');
	pg_assert_same('3 avril 2026', paper_date_in('fr', 'month_day'), 'French');
	pg_assert_same('31 December 2026', paper_date_in('en', 'day_month', '2026-12-31'), 'a day that could be read one way only follows the others');
}

function test_paper_date_changes_nothing_where_the_orders_agree()
{
	pg_assert_same('', paper_date_in('en', 'month_day'), 'an English paper of a month-first shop');

	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		pg_assert_same('', paper_date_in($language, 'day_month'), $language . ' in a day-first shop');
	}
}

// A year that stands first is read one way only, and an English month in the
// line of a language without wording would help nobody.
function test_paper_date_leaves_other_languages_alone()
{
	pg_assert_same('', paper_date_in('ja', 'month_day'), 'the year first');
	pg_assert_same('', paper_date_in('sv', 'day_month'), 'the year first, with hyphens');
	pg_assert_same('', paper_date_in('it', 'month_day'), 'no month names');
}

function test_paper_date_time_and_what_is_no_date()
{
	pg_assert_same('3 April 2026 ' . date(pg_time_format_code(), strtotime('2026-04-03 14:05:00')), paper_date_in('en', 'day_month', '2026-04-03 14:05:00', 'date and time'), 'the site\'s clock');
	pg_assert_same('3 April 2026', paper_date_in('en', 'day_month', '2026-04-03 14:05:00'), 'the day alone');
	pg_assert_same('', paper_date_in('en', 'day_month', '0000-00-00'), 'an unset date');
	pg_assert_same('', paper_date_in('en', 'day_month', '2026-02-30'), 'no such day');
	pg_assert_same('', paper_date_in('en', 'day_month', 'soon'), 'words');
}

function test_paper_date_order_of_a_pattern()
{
	foreach (array('j.n.Y' => 'day_month', 'd/m/Y' => 'day_month', 'j \d\e F' => 'day_month', 'n/j/Y' => 'month_day', 'M j, Y' => 'month_day', 'Y-m-d' => '', 'Y. n. j.' => '', '' => '') as $pattern => $order) {
		pg_assert_same($order, pg_paper_date_order($pattern), '"' . $pattern . '"');
	}
}

// The helper answers for the document's own date, so the paper's mail and
// the paper write it alike; where the orders agree it is the date as before.
function test_paper_date_is_what_an_erp_document_writes()
{
	foreach (array('en', 'de', 'tr') as $language) {
		list($written, $worded, $before) = pg_tr_hold_language($language, function () {
			return array(erp_document_date('2026-04-03'), pg_paper_date('2026-04-03'),
				(string) prepare_form_data_for_output('2026-04-03', 'date', false, pg_sw_default_date_format('date')));
		});

		pg_assert_same(($worded !== '') ? $worded : $before, $written, $language);
	}
}

// The papers, and the function or file that writes the dates of each. A new
// paper joins the list with the way it asks.
function test_paper_date_every_paper_asks_the_helper()
{
	$papers = array(
		'invoice, return, quote and purchase order' => array('erp_invoice_document_data', 'erp_document_date('),
		'delivery note' => array('erp_waybill_document_data', 'erp_document_date('),
		'statement (reconciliation letter)' => array('erp_reconciliation_data', 'erp_document_date('),
		'signature on a quote' => array('erp_signature_document_block', 'pg_paper_date('),
		'the quote\'s page' => array('erp_quote_page_date', 'pg_paper_date('),
	);

	pg_assert_contains('pg_paper_date(', pg_test_function_source('erp_document_date'), 'the ERP\'s documents');

	foreach ($papers as $paper => $asks) {
		$source = pg_test_function_source($asks[0]);
		pg_assert_contains($asks[1], $source, $paper);

		if ($asks[1] === 'erp_document_date(') {
			pg_assert_same(false, strpos($source, 'prepare_form_data_for_output('), $paper . ' writes no date past it');
			pg_assert_same(false, strpos($source, 'pg_short_time_text('), $paper . ' nor another way');
		}
	}

	$summary = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/order_invoice_print.php');
	pg_assert_same(1, substr_count($summary, 'pg_paper_date('), 'the buyer\'s order summary');
	pg_assert_same(1, substr_count($summary, 'pg_short_time_text('), 'which writes no date past it');

	$printed = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/print_order.php');
	pg_assert_same(1, substr_count($printed, 'pg_paper_date('), 'the printed order');
	pg_assert_same(1, preg_match_all('/prepare_form_data_for_output\([^;]*\'date\'\)/', $printed), 'which writes no date past it');
}

// An e-document, an export and the API state a day as Y-m-d.
function test_paper_date_is_never_in_what_a_machine_reads()
{
	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/includes/erp/edoc/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/erp/edoc/*/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/erp/api*.php'),
		array(PG_FUNCTIONS_DIR . '/includes/erp/export.php', PG_FUNCTIONS_DIR . '/includes/erp/accountant.php', PG_FUNCTIONS_DIR . '/includes/erp/webhook_payloads.php'));

	pg_assert_true(count($files) > 10, 'the files are found');

	foreach ($files as $file) {
		pg_assert_same(0, preg_match('/\b(pg_paper_date|erp_document_date)\(/', (string) file_get_contents($file)), basename($file));
	}
}
