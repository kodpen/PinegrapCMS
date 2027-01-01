<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the days told in a visitor's sentence (pg_tr_day_text()): on a
 * page in the site's second language the day a pre-order ships, an access
 * ended or a membership ended stands in that language's form, as the order's
 * own dates on the same page do. "4/10/2027" beside "7.3.2027" read as
 * 4 October.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');

// The functions in a namespace of their own, where the page's language is a
// value of the test.
function _translated_day_text_copy()
{
	static $made = false;

	if (!$made) {
		$made = true;
		eval('namespace PgTranslatedDayTest;
			function pg_tr_locale($what) { return $GLOBALS["pg_translated_day_form"]; }
			' . pg_test_function_source('pg_tr_day_text') . '
			' . pg_test_function_source('pg_order_access_bought_rows'));
	}
}

function test_translated_day_text_takes_the_page_language_form()
{
	_translated_day_text_copy();

	$GLOBALS['pg_translated_day_form'] = 'j.n.Y';
	pg_assert_same('10.4.2027', \PgTranslatedDayTest\pg_tr_day_text('2027-04-10'), 'a German page');
	$rows = \PgTranslatedDayTest\pg_order_access_bought_rows(array(array('name' => 'Novel', 'expiration_date' => '2027-03-05')), '2027-03-07');
	pg_assert_same('5.3.2027', $rows[0]['until'], 'Purchased Access');

	$GLOBALS['pg_translated_day_form'] = '';
	pg_assert_same(prepare_form_data_for_output('2027-04-10', 'date', false), \PgTranslatedDayTest\pg_tr_day_text('2027-04-10'), 'the site\'s own language keeps the site\'s date order');
}

function test_translated_day_text_is_asked_by_every_told_day()
{
	foreach (array('pg_preorder_date_text', 'pg_order_access_ended_html', 'pg_order_access_bought_rows', 'pg_order_access_receipt_texts',
		'pg_membership_account_note_html', 'pg_membership_page_ended_message', 'pg_membership_album_refusal_message') as $function) {
		pg_assert_contains('pg_tr_day_text(', pg_test_function_source($function), $function);
	}
}

// The contract names the pre-order's day and its own date in one text.
function test_translated_day_text_in_the_legal_documents()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');

	pg_assert_contains("pg_tr_day_text(date('Y-m-d'))", $source, 'the day of the order');
	pg_assert_contains('pg_tr_day_text($arrival)', $source, 'the requested arrival');
}
