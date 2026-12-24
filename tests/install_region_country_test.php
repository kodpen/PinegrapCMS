<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region a new site takes from its country (includes/fn/install_region.php):
 * the country's own file or a region built for it, the currency and the time
 * zone of all 240 countries (includes/install/countries.php), the country the
 * installer suggests from the language and the browser, and what the writer
 * does with a country or a time zone it does not know.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');

// The country codes the baseline's countries rows carry.
function install_region_country_test_codes()
{
	static $codes = null;

	if ($codes === null) {
		$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
		preg_match_all("/^\\('\\d+','[^']*','([A-Z]{2})',/m", $sql, $matches);
		$codes = $matches[1];
	}

	return $codes;
}

function test_install_region_country_every_country_has_a_currency_and_a_time_zone()
{
	$data = pg_install_countries_data();

	pg_assert_same(240, count($data['countries']));
	pg_assert_same(install_region_country_test_codes(), array_keys($data['countries']), 'the countries of the table, in its order');

	$used = array();

	foreach ($data['countries'] as $country => $row) {
		pg_assert_true(isset($data['currencies'][$row[0]]), $country . ' currency ' . $row[0]);
		pg_assert_true(pg_timezone_canonical($row[1]) !== '', $country . ' time zone ' . $row[1]);
		$used[$row[0]] = true;
	}

	pg_assert_same(array(), array_values(array_diff(array_keys($data['currencies']), array_keys($used))), 'no currency without a country');
}

// currencies.symbol is varchar(10) and currencies.name varchar(100): the
// installer's connection is not strict and would cut a longer one in silence.
function test_install_region_country_every_currency_fits_its_columns()
{
	foreach (pg_install_countries_data()['currencies'] as $code => $currency) {
		pg_assert_true(preg_match('/^[A-Z]{3}$/D', $code) === 1, $code);
		pg_assert_true($currency['symbol'] !== '' && mb_strlen($currency['symbol'], 'UTF-8') <= 10, $code . ' symbol');

		foreach (array('en', 'tr', 'de', 'es', 'fr') as $language) {
			$name = lang($currency['name'] + array('language' => $language));
			pg_assert_true($name !== '' && mb_strlen($name, 'UTF-8') <= 100, $code . ' name in ' . $language);
			pg_assert_true($language !== 'tr' || in_array($code, array('EUR'), true) || $name !== $currency['name']['string'], $code . ' is translated');
		}
	}
}

// The shop counts a currency in none or two decimals; the list's numbers and
// the shop's rule agree but for the seven currencies the shop cannot hold.
function test_install_region_country_decimals_agree_with_the_shop()
{
	$three = array();

	foreach (pg_install_countries_data()['currencies'] as $code => $currency) {
		if ($currency['decimals'] === 3) {
			$three[] = $code;
			pg_assert_same(2, pg_currency_decimals($code), $code);
			continue;
		}

		pg_assert_same($currency['decimals'], pg_currency_decimals($code), $code . ' decimals');
	}

	pg_assert_same(array('BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'), $three);
}

function test_install_region_country_currencies_of_hard_cases()
{
	$expected = array(
		'DE' => 'EUR', 'BG' => 'EUR', 'HR' => 'EUR', 'CH' => 'CHF', 'LI' => 'CHF', 'GB' => 'GBP', 'JP' => 'JPY', 'KR' => 'KRW', 'CL' => 'CLP',
		'KW' => 'KWD', 'TN' => 'TND', 'IN' => 'INR', 'PL' => 'PLN',
		// Territories: their own money, or their country's.
		'PR' => 'USD', 'GU' => 'USD', 'GL' => 'DKK', 'FO' => 'DKK', 'GI' => 'GIP', 'RE' => 'EUR', 'NC' => 'XPF', 'BV' => 'NOK', 'HM' => 'AUD', 'EH' => 'MAD',
		// Two currencies in the list, or none.
		'BT' => 'BTN', 'HT' => 'HTG', 'LS' => 'LSL', 'NA' => 'NAD', 'PA' => 'PAB', 'SV' => 'USD', 'VE' => 'VES', 'UY' => 'UYU',
		'AQ' => 'USD', 'PS' => 'ILS', 'GS' => 'GBP',
	);

	foreach ($expected as $country => $currency) {
		$currencies = pg_install_region_for_country($country)['currencies'];
		pg_assert_same(1, count($currencies), $country);
		pg_assert_same($currency, $currencies[0]['code'], $country);
	}
}

function test_install_region_country_every_region_is_whole()
{
	foreach (install_region_country_test_codes() as $country) {
		$data = pg_install_region_for_country($country);

		pg_assert_same(array(), pg_install_region_problems($data), $country);
		pg_assert_same($country, $data['country'], $country);
		pg_assert_same(1, $data['currencies'][0]['base'], $country);
		pg_assert_same('1.00000', $data['currencies'][0]['exchange_rate'], $country);
	}
}

function test_install_region_country_a_country_with_a_file_takes_it_as_it_is()
{
	pg_assert_same(pg_install_region_data('tr'), pg_install_region_for_country('TR'));
	pg_assert_same(pg_install_region_data('default'), pg_install_region_for_country('US'));
	pg_assert_same('US/Central', pg_install_region_for_country('US')['config']['timezone'], 'letter for letter');
	pg_assert_same('Europe/Istanbul', pg_install_region_for_country('TR', 'Nowhere/Town')['config']['timezone'], 'an unknown zone leaves the file\'s');
	pg_assert_same('America/New_York', pg_install_region_for_country('US', 'America/New_York')['config']['timezone']);
}

function test_install_region_country_a_built_region_has_no_tax_and_no_shipping()
{
	$data = pg_install_region_for_country('CH', 'Europe/Zurich');

	pg_assert_same('CH', $data['country']);
	pg_assert_same(array(), $data['tax_zones']);
	pg_assert_same(array(), $data['zones']);
	pg_assert_same(array(), $data['shipping_methods']);
	pg_assert_same(pg_install_region_data('default')['states'], $data['states']);
	pg_assert_same(array(), array_filter($data['transit_days']));
	pg_assert_same('Europe/Zurich', $data['config']['timezone']);
	pg_assert_same(0, $data['config']['ecommerce_tax_exempt']);

	$statements = implode("\n", pg_install_region_statements($data, 'de'));
	pg_assert_contains("default_selected = 1 WHERE code = 'CH'", $statements);
	pg_assert_contains("VALUES ('Schweizer Franken', 'CHF', 'CHF\u{00A0}', '1.00000'", $statements);
	pg_assert_contains("organization_country = 'Schweiz'", $statements);
	pg_assert_contains("date_format = 'day_month', time_format = 'twenty_four_hours'", $statements);

	foreach (array('tax_zones', 'zones', 'shipping_methods', 'USD', 'Texas Sales Tax') as $word) {
		pg_assert_true(strpos($statements, $word) === false, $word);
	}
}

function test_install_region_country_unknown_codes_have_no_region()
{
	foreach (array('', 'XX', 'AN', 'YU', 'EU', 'default', 'tr.php', '../tr', "DE\n", null, 49, array('DE')) as $country) {
		pg_assert_same($country === "DE\n" ? 'DE' : '', pg_install_country_code($country));
	}

	pg_assert_same(array(), pg_install_region_for_country('AN'));
	pg_assert_same('DE', pg_install_country_code('de'));
}

function test_install_region_country_not_given_is_the_language_home()
{
	foreach (array('tr' => 'TR', 'de' => 'DE', 'es' => 'ES', 'fr' => 'FR', 'en' => 'US', 'xx' => 'US', '' => 'US') as $language => $country) {
		pg_assert_same($country, pg_install_country_for_language($language), $language);
		pg_assert_same($country, pg_install_region_country($language, ''), $language);
	}

	pg_assert_same('US', pg_install_country_for_language(null));
	pg_assert_same('AT', pg_install_region_country('de', 'AT'));
	pg_assert_same('DE', pg_install_region_country('de', 'AN'), 'a country that is no longer one');

	foreach (array_keys(pg_software_language_catalog()) as $language) {
		pg_assert_true($language === 'en' || pg_install_country_for_language($language) !== 'US', $language . ' has a home country');
	}
}

function test_install_region_country_suggest_reads_the_browser()
{
	$cases = array(
		array('de', 'de-AT', 'AT'),
		array('de', 'de-AT,de;q=0.9,en;q=0.8', 'AT'),
		array('en', 'en-GB,en;q=0.5', 'GB'),
		array('tr', 'en-CA', 'CA'),
		array('en', 'zh-Hant-TW', 'TW'),
		array('en', 'zh-yue-Hant-HK', 'HK'),
		array('en', 'EN-au', 'AU'),
		// No region, or one that is no country: the language's home.
		array('de', 'de,en-US;q=0.8', 'DE'),
		array('es', 'es-419', 'ES'),
		array('es', 'es-419,es-MX;q=0.9', 'ES'),
		array('fr', 'nl-AN', 'FR'),
		array('de', 'de-x-at', 'DE'),
		array('de', 'de-u-co-phonebk', 'DE'),
		// The highest weight is the first language, wherever it stands.
		array('de', 'de-AT;q=0.8, en', 'DE'),
		array('de', 'en;q=0.3, de-CH;q=0.9', 'CH'),
		array('de', 'de-AT;q=0, de-CH;q=0.1', 'CH'),
		array('de', 'de-CH;q=0.7, de-AT;q=0.7', 'CH'),
		array('de', '*, de-CH;q=0.5', 'CH'),
		// Nothing that can be read.
		array('de', '', 'DE'),
		array('tr', '*', 'TR'),
		array('tr', '*;q=0.5', 'TR'),
		array('fr', ';;;,,,q=1,<b>-US</b>,de-AT;q=x', 'FR'),
		array('fr', "\0de-AT\xff", 'FR'),
		array('en', null, 'US'),
		array('en', array('de-AT'), 'US'),
		array('xx', '', 'US'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[2], pg_install_country_suggest($case[0], $case[1]), $case[0] . ' / ' . json_encode($case[1], JSON_PARTIAL_OUTPUT_ON_ERROR));
	}
}

function test_install_region_country_suggest_reads_the_front_of_a_long_header()
{
	pg_assert_same('AT', pg_install_country_suggest('de', 'de-AT,' . str_repeat('en;q=0.5,', 1200)));
	pg_assert_same('DE', pg_install_country_suggest('de', str_repeat('a', 10240)));
	// The entry at the limit would read "de-CH" of "de-CH1996" by half.
	pg_assert_same('DE', pg_install_country_suggest('de', str_repeat(' ', 994) . ',de-CH1996' . str_repeat('x', 9000)));
}

function test_install_region_country_time_zone_is_the_persons_own()
{
	pg_assert_same('Asia/Tokyo', pg_install_region_timezone('Asia/Tokyo', 'Europe/Berlin'), 'another country\'s zone is kept');
	pg_assert_same('Asia/Tokyo', pg_install_region_for_country('DE', 'Asia/Tokyo')['config']['timezone']);
	pg_assert_same('UTC', pg_install_region_timezone('UTC', 'Europe/Berlin'));

	foreach (array('', 'Mars/Olympus', '+03:00', 'CEST', "Europe/Berlin\0", 'x', null, array('Asia/Tokyo')) as $asked) {
		pg_assert_same('Europe/Berlin', pg_install_region_timezone($asked, 'Europe/Berlin'), json_encode($asked));
	}

	pg_assert_same('UTC', pg_install_region_timezone('', 'Mars/Olympus'));
	pg_assert_same(pg_timezone_canonical('Europe/Kyiv'), pg_install_region_timezone('Europe/Kiev', 'Europe/Berlin'), 'an old name');
}

// A country with many zones starts in its capital's, not in its westernmost.
function test_install_region_country_many_zones()
{
	$expected = array(
		'RU' => 'Europe/Moscow', 'CA' => 'America/Toronto', 'AU' => 'Australia/Sydney', 'BR' => 'America/Sao_Paulo', 'MX' => 'America/Mexico_City',
		'ID' => 'Asia/Jakarta', 'CN' => 'Asia/Shanghai', 'ES' => 'Europe/Madrid', 'PT' => 'Europe/Lisbon', 'NZ' => 'Pacific/Auckland',
	);

	foreach ($expected as $country => $zone) {
		pg_assert_same($zone, pg_install_countries_data()['countries'][$country][1], $country);
	}
}

function test_install_region_country_a_file_may_leave_the_transit_days_out()
{
	$data = pg_install_region_data('tr');
	unset($data['transit_days']);
	$filled = pg_install_region_filled($data);

	pg_assert_same(pg_install_region_data('tr')['transit_days'], $filled['transit_days']);
	pg_assert_same(array(), pg_install_region_problems($filled));
}

// Without a country and a time zone English and Turkish write what they
// wrote from their region file, statement for statement.
function test_install_region_country_english_and_turkish_statements_are_the_files()
{
	foreach (array('en' => 'default', 'tr' => 'tr') as $language => $region) {
		pg_assert_same(
			pg_install_region_statements(pg_install_region_data($region), $language),
			pg_install_region_statements(pg_install_region_for_country(pg_install_region_country($language, ''), ''), $language),
			$language
		);
	}
}
