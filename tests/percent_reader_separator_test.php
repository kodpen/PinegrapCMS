<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A percentage a person reads carries the decimal mark of their language: an
 * EU VAT rate that changed (the bell line and the mail) and the surcharge of
 * a card payment, the bounce rates of the mail health card, and the counts
 * beside an import form. The notice's stored title keeps the point: it is parsed
 * back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_percent_reader_separator_eu_rate_change()
{
	$change = array('country' => 'FI', 'old' => 24.0, 'new' => 25.5, 'from' => '2024-09-01');
	$say = function () use ($change) {
		return pg_eu_vat_rate_change_text($change);
	};

	pg_assert_contains('25.5', pg_tr_hold_language('en', $say), 'English');
	pg_assert_contains('25,5', pg_tr_hold_language('tr', $say), 'Turkish');
	pg_assert_contains('25,5', pg_tr_hold_language('de', $say), 'German');
	pg_assert_contains('25,5', pg_tr_hold_language('fr', $say), 'French');

	$title = pg_tr_hold_language('tr', function () use ($change) {
		return pg_eu_vat_rate_notice_title(array($change));
	});
	pg_assert_contains('24>25.5', $title, 'the stored title keeps the point');
	pg_assert_same(25.5, (float) pg_eu_vat_rate_notice_parse($title)[0]['new']);
}

function test_percent_reader_separator_surcharge()
{
	$printed = "str_replace('.', pg_number_separators()['decimal'], (string) ";

	foreach (array('get_order_preview.php', 'get_express_order.php', 'includes/templates/order_preview.php', 'includes/templates/express_order.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$line = substr($source, (int) strpos($source, "'{var:1}% surcharge has been added.'"), 200);

		pg_assert_contains($printed, $line, $file);
	}

	pg_assert_contains("str_replace('.', pg_number_separators()['decimal'], (string)\$d['surcharge_percentage'])",
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_preview.php'), 'the order preview widget');
}

function test_percent_reader_separator_mail_rates()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_domain_health.php');

	$say = function () {
		return pg_mail_reputation_percent(0.0235);
	};

	pg_assert_same('2.35 %', pg_tr_hold_language('en', $say), 'English');
	pg_assert_same('2,35 %', pg_tr_hold_language('tr', $say), 'Turkish');
	pg_assert_same('2,35 %', pg_tr_hold_language('de', $say), 'German');
	pg_assert_same('2,35 %', pg_tr_hold_language('fr', $say), 'French');
}

function test_reader_separator_summary_counts()
{
	foreach (array('add_referral_source.php', 'import_contacts.php', 'import_products.php', 'import_submitted_forms.php', 'import_key_codes.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, preg_match('/(?<!pg_format_)(?<![a-z_])number_format\(/', $source), $file . ' prints no count with an English comma');
	}
}
