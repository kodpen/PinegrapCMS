<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words a new site starts with (includes/fn/install_seed.php): the
 * language-bound values of the install baseline written in the language of
 * the installer's Language step, the site name typed on the screen first,
 * and the 240 country names with their codes.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php');

function test_install_seed_english_values_are_the_english_texts()
{
	$values = pg_install_seed_values('en');

	pg_assert_same('My Website', $values['config']['title']);
	pg_assert_same('Our Organization', $values['config']['organization_name']);
	pg_assert_same('At Once', $values['arrival_dates']['AT-ONCE']['name']);
	pg_assert_same('Word of Mouth', $values['referral_sources'][6]['name']);
	pg_assert_same('Referral', $values['referral_sources'][6]['code']);
	pg_assert_same('Registered Guests', $values['contact_groups'][1]['name']);
	pg_assert_same('All Pages and Files', $values['folder'][1]['folder_name']);
	pg_assert_same('All Product Groups', $values['product_groups'][31]['name']);
	pg_assert_same('<p>All Product Groups.</p>', $values['product_groups'][31]['full_description']);
	pg_assert_same('United States', $values['countries']['US']);
}

function test_install_seed_turkish_values_come_from_the_language_file()
{
	$values = pg_install_seed_values('tr');

	pg_assert_same('Web Sitem', $values['config']['title']);
	pg_assert_same('En kısa sürede', $values['arrival_dates']['AT-ONCE']['name']);
	pg_assert_same('Tüm Sayfalar ve Dosyalar', $values['folder'][1]['folder_name']);
	pg_assert_same('Tüm Ürün Grupları', $values['product_groups'][31]['short_description']);
	pg_assert_same('Türkiye', $values['countries']['TR']);
	pg_assert_same('Almanya', $values['countries']['DE']);
}

// The 19 names the Turkish starter dump translated stay as it had them.
function test_install_seed_keeps_the_turkish_dump_country_names()
{
	$dump = array(
		'AF' => 'Afganistan', 'AL' => 'Arnavutluk', 'DZ' => 'Cezayir', 'AR' => 'Arjantin',
		'AM' => 'Ermenistan', 'AU' => 'Avustralya', 'AT' => 'Avusturya', 'AZ' => 'Azerbaycan',
		'BS' => 'Bahamalar', 'BH' => 'Bahreyn', 'BD' => 'Bangladeş', 'BE' => 'Belçika',
		'BT' => 'Butan', 'BO' => 'Bolivya', 'MK' => 'Kuzey Makedonya', 'SZ' => 'Esvatini',
		'EH' => 'Batı Sahra', 'RS' => 'Sırbistan', 'ME' => 'Karadağ',
	);
	$countries = pg_install_seed_values('tr')['countries'];

	foreach ($dump as $code => $name) {
		pg_assert_same($name, $countries[$code], $code);
	}
}

function test_install_seed_typed_site_name_wins()
{
	pg_assert_same('Kodpen Shop', pg_install_seed_values('tr', '  Kodpen Shop ')['config']['title']);
	pg_assert_same('Web Sitem', pg_install_seed_values('tr', '   ')['config']['title']);
}

function test_install_seed_unknown_language_speaks_english()
{
	pg_assert_same('My Website', pg_install_seed_values('xx')['config']['title']);
	pg_assert_same('My Website', pg_install_seed_values('../tr')['config']['title']);
}

function test_install_seed_lists_240_countries_by_code()
{
	$names = pg_install_seed_country_names();

	pg_assert_same(240, count($names));

	foreach ($names as $code => $entry) {
		pg_assert_true((bool) preg_match('/^[A-Z]{2}$/', $code), $code);
		pg_assert_true(is_array($entry) && isset($entry['string']) && ($entry['string'] !== ''), $code);
	}
}

// Every English text the seed writes has a Turkish wording, so a Turkish
// site starts with no English left in these rows.
function test_install_seed_every_text_is_translated_to_turkish()
{
	$map = pg_lang_map('tr');

	foreach (pg_install_seed_texts() as $entry) {
		pg_assert_true(isset($map[$entry['string']]), $entry['string']);
	}

	foreach (pg_install_seed_country_names() as $code => $entry) {
		pg_assert_true(isset($map[$entry['string']]), $code . ' ' . $entry['string']);
	}
}

function test_install_seed_update_statements_name_rows_by_key()
{
	$statements = pg_install_seed_statements(pg_install_seed_values('en', "Joe's"));

	pg_assert_contains("UPDATE config SET title = 'Joe\\'s'", $statements[0]);
	pg_assert_contains("WHERE code = 'AT-ONCE'", implode("\n", $statements));
	pg_assert_contains("UPDATE countries SET name = 'Turkey' WHERE code = 'TR'", implode("\n", $statements));
	pg_assert_contains("UPDATE folder SET folder_name = 'All Pages and Files' WHERE folder_id = 1", implode("\n", $statements));
}

// The field the seed names a shelf is not printed for the buyer; the names of
// the field in other languages change nothing, as the seed's own text is asked.
function test_install_seed_shelf_field_is_not_printed_on_a_new_site()
{
	pg_assert_same(array(1), pg_install_seed_shelf_fields());
	pg_assert_same('Envanter Konumu', pg_install_seed_values('tr')['config']['ecommerce_custom_product_field_1_label']);

	$text = pg_install_seed_fields_printed_text();

	pg_assert_same(array(1 => false, 2 => true, 3 => true, 4 => true), pg_product_fields_printed_read($text));
}

// The ticks are written by the last steps of a new site alone: after the
// versions made config_text, never by a restored backup or an upgrade.
function test_install_seed_fields_printed_are_written_for_a_new_site_only()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');

	$step = pg_test_function_source('pg_install_owed_step');
	$from = strpos($step, "case 'new_site_mark':");
	$call = strpos($step, 'pg_install_seed_fields_printed_write();');

	pg_assert_true(($from !== false) && ($call > $from) && ($call < strpos($step, 'break;', $from)), 'written with the mark of a new site');
	pg_assert_contains("pg_config_text_claim(PG_PRODUCT_FIELDS_PRINTED, '',", pg_test_function_source('pg_install_seed_fields_printed_write'), 'ticks already stored stay');

	pg_assert_true(in_array('new_site_mark', pg_install_owed_pending(pg_install_owed_new('de', array(), 1, false, null)), true), 'a new site owes it');
	pg_assert_false(in_array('new_site_mark', pg_install_owed_pending(pg_install_owed_new('', array(), 1, true, null)), true), 'a restored backup does not');

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents($file), 'fields_printed'), basename($file) . ' writes no ticks');
	}
}
