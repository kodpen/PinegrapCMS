<?php
/**
 * Pinegrap - Open-Source CMS & Site Builder
 *
 * A day on a translated page or in a customer's e-mail stands in the order of
 * the language it is written in, not in the site's: a German reader of a
 * month-first shop reads 3.4.2027 or 3. April 2027, never 4/3/2027.
 *
 * @package     Pinegrap
 * @link        https://github.com/kodpen/pinegrapcms
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_lookup.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_reader_language_date_order()
{
	pg_assert_same('day_month', pg_date_reader_order('month_day', 'd.m.Y'), 'German in a month-first shop');
	pg_assert_same('month_day', pg_date_reader_order('day_month', 'n/j/Y'), 'English in a day-first shop');
	pg_assert_same('month_day', pg_date_reader_order('month_day', ''), 'the site\'s own language keeps the site\'s order');
	pg_assert_same('month_day', pg_date_reader_order('month_day', 'Y-m-d'), 'a year-first format says nothing of a written date');
}

// The written dates of the receipt, the withdrawal's confirmation and the
// pages (get_absolute_time()) all ask it.
function test_reader_language_date_is_asked_by_the_written_dates()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
	$start = strpos($source, "\nfunction get_absolute_time(");
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('pg_date_reader_order(DATE_FORMAT)', $body, 'the order is asked');
	pg_assert_false(strpos($body, "pg_date_pattern('long', DATE_FORMAT"), 'no long date in the site\'s order');
	pg_assert_false(strpos($body, "pg_date_pattern('short', DATE_FORMAT"), 'no short date in the site\'s order');
}

function test_reader_language_date_of_a_kept_legal_document()
{
	$at = mktime(13, 21, 0, 4, 3, 2027);
	$german = function ($site) use ($at) {
		return pg_tr_hold_language('de', function () use ($at, $site) {
			return pg_legal_document_time_text($at, $site);
		});
	};

	pg_assert_same('3. April 2027 13:21', $german('month_day'), 'the month is a word where the orders differ');
	pg_assert_same('3/4/2027 13:21', $german('day_month'), 'where they agree nothing changes');
	pg_assert_same('3/4/2027 13:21', pg_legal_document_time_text($at), 'the panel is as it was');
}

function test_reader_language_date_of_the_parcel_lookup()
{
	$at = mktime(12, 0, 0, 4, 3, 2027);

	pg_assert_same('3.4.2027', pg_shipment_lookup_date_text($at, 'j.n.Y'), 'the language\'s own form, as every widget of the page writes it');
	pg_assert_same('3/4/2027', pg_shipment_lookup_date_text($at), 'the site\'s own language');
	pg_assert_same('', pg_shipment_lookup_date_text(0), 'no day');
}
