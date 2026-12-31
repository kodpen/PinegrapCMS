<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a firm that hires: the share description of a record page in
 * another language, what a visitor who moved an interview is told, and the
 * notification addresses of a form that do not fit.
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');

function _firm_hires_translated($html)
{
	return pg_tr_render_db_html($html, function ($text) {
		$known = array(
			'Payroll officer' => 'Salarisadministrateur',
			'You & your team pay 400 people.' => 'U & uw team betalen 400 mensen.',
		);

		return isset($known[$text]) ? array($known[$text], 'text') : null;
	});
}

// The head writes one tag for the search engine's and the share card's
// description. The title was translated and this tag was not, so a Dutch page
// was shared with a Dutch title over an English description.
function test_firm_hires_shared_description_tag_is_translated()
{
	pg_assert_same(
		'<meta property="og:description" name="description" content="U &amp; uw team betalen 400 mensen.">',
		_firm_hires_translated('<meta property="og:description" name="description" content="You &amp; your team pay 400 people.">'));
	pg_assert_same('<meta name="description" content="U &amp; uw team betalen 400 mensen.">',
		_firm_hires_translated('<meta name="description" content="You &amp; your team pay 400 people.">'), 'a page without the share tags');
	pg_assert_same('<meta property="og:title" content="Salarisadministrateur">',
		_firm_hires_translated('<meta property="og:title" content="Payroll officer">'));

	foreach (array(
		'<meta property="og:site_name" content="Payroll officer">',
		'<meta property="og:description" name="description" content="No translation yet">',
	) as $kept) {
		pg_assert_same($kept, _firm_hires_translated($kept));
	}
}

// The structured data of a record is written once for all languages.
function test_firm_hires_structured_data_takes_the_page_language()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains("'headline'    => \$pg_jsonld_title,", $source);
	pg_assert_contains("'description' => \$pg_jsonld_description,", $source);
	pg_assert_contains("array('name' => \$pg_jsonld_title, 'url' => \$canonical_url)", $source);
	pg_assert_contains("\$pg_jsonld_title = pg_tr_data_text(\$page_title, 'text', 'seo');", $source);
}

// A move replaces the booking's link. Without an e-mail (no profile for a
// moved booking, a guest who left only a phone number) nothing brings the new
// one, and the page promised a mail that never came.
function test_firm_hires_moved_booking_promises_only_a_mail_that_was_made()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_manage.php');

	$mailed = pg_booking_manage_moved_text(true);
	$alone = pg_booking_manage_moved_text(false);

	pg_assert_contains('Your booking has been moved.', $mailed);
	pg_assert_contains('is on its way', $mailed);
	pg_assert_contains('Your booking has been moved.', $alone);
	pg_assert_false(strpos($alone, 'e-mail'), 'no mail is named');
	pg_assert_contains('The link you have opens it as before', $alone);

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_manage.php');
	pg_assert_contains("pg_booking_manage_moved_text(pg_booking_message_mailed(\$bm_id, 'rescheduled', (int) \$bm_row['updated_at']))", $page);
	pg_assert_false(strpos($page, 'is on its way'), 'the page asks before it promises');
}

// The column holds 100 characters and cut a longer list in the middle of an
// address: the third colleague was never told, or somebody else was.
function test_firm_hires_notification_addresses_that_do_not_fit_are_refused()
{
	$two = 'personeelszaken@installatiebedrijf-vandenberg.nl, marieke@installatiebedrijf-vandenberg.nl';
	$three = $two . ', pieter@installatiebedrijf-vandenberg.nl';

	pg_assert_same(array('administrator_email_to_email_address' => $two, 'administrator_email' => '1'), pg_cf_notify_email_columns(' ' . $two . ' '));
	pg_assert_same(array('administrator_email_to_email_address' => '', 'administrator_email' => '0'), pg_cf_notify_email_columns('  '));
	pg_assert_same(array(), pg_cf_notify_email_refused(), 'nothing refused so far');

	pg_assert_same(array(), pg_cf_notify_email_columns($three), 'what is stored stays');
	pg_assert_same(array($three), pg_cf_notify_email_refused());
	pg_assert_same(array(), pg_cf_notify_email_refused(), 'told once');

	pg_assert_same(2, count(pg_cf_notify_email_columns(str_repeat('é', 90) . '@firma.nl')), 'characters are counted, not bytes');
}

function test_firm_hires_designer_says_that_the_addresses_do_not_fit()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php');
	pg_assert_true(strpos($screen, 'pg_cf_notify_email_refused()') !== false, 'the save says it');

	$editor = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($editor, 'id="sd-cf-notify-long"') !== false, 'the line under the box');
	pg_assert_true(strpos($editor, '_cfNotifyTooLong(_cfPageSettings())') !== false, 'as the addresses are typed');
}
