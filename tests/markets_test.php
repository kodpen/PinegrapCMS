<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for markets (includes/fn/markets.php): the rounding codes, a market
 * form's values and refusals, a country held by another market, a move in
 * the list, the countries cell, and the Markets screen's registration.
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
require_once(__DIR__ . '/helpers/language_map.php');

// A stored rule is one of the three codes, 'none' for anything else.
function test_markets_rounding_code()
{
	pg_assert_same('whole', pg_market_rounding_code(' Whole '));
	pg_assert_same('end99', pg_market_rounding_code('end99'));
	pg_assert_same('none', pg_market_rounding_code('none'));
	pg_assert_same('none', pg_market_rounding_code('99'), 'unknown');
	pg_assert_same('none', pg_market_rounding_code(null));
	pg_assert_same(array('none', 'whole', 'end99'), array_keys(pg_market_rounding_options()));
}

// The post is trimmed and narrowed to known countries and a known currency.
function test_markets_form_values_clean()
{
	$form = pg_market_form_values(array(
		'name' => "  Europe \t zone ",
		'currency_code' => 'eur',
		'rounding' => 'end99',
		'enabled' => '1',
		'countries' => array('3', '3', '7', '99', 'x', '-1'),
	), array('TRY', 'EUR'), array(3, 7, 8));

	pg_assert_same(array(), $form['errors']);
	pg_assert_same(array('name' => 'Europe zone', 'currency_code' => 'EUR', 'rounding' => 'end99', 'enabled' => 1, 'countries' => array(3, 7)), $form['values']);
}

// A name, a store currency and one country at least are needed.
function test_markets_form_values_refused()
{
	$form = pg_market_form_values(array('name' => ' ', 'currency_code' => 'USD', 'countries' => array(99)), array('TRY', 'EUR'), array(3));

	pg_assert_same(array('name', 'currency_code', 'countries'), array_keys($form['errors']));
	pg_assert_same(0, $form['values']['enabled'], 'off when the switch is not posted');
	pg_assert_same('none', $form['values']['rounding']);

	$long = pg_market_form_values(array('name' => str_repeat('ş', PG_MARKET_NAME_MAX + 1), 'currency_code' => 'TRY', 'countries' => array(3)), array('TRY'), array(3));
	pg_assert_same(array('name'), array_keys($long['errors']), 'too long, counted in characters');

	$fits = pg_market_form_values(array('name' => str_repeat('ş', PG_MARKET_NAME_MAX), 'currency_code' => 'TRY', 'countries' => array(3)), array('TRY'), array(3));
	pg_assert_same(array(), $fits['errors']);
}

// A country is in one market: one held by another market conflicts, one the
// market itself holds does not.
function test_markets_country_conflicts()
{
	$taken = array(3 => 1, 7 => 2);

	pg_assert_same(array(7 => 2), pg_market_country_conflicts(array(3, 7, 8), $taken, 1));
	pg_assert_same(array(3 => 1, 7 => 2), pg_market_country_conflicts(array(3, 7), $taken, 0), 'a new market');
	pg_assert_same(array(), pg_market_country_conflicts(array(8), $taken, 0));
}

// A move swaps with the neighbour; the ends and an unknown id stay.
function test_markets_move_ids()
{
	pg_assert_same(array(2, 1, 3), pg_market_move_ids(array(1, 2, 3), 2, 'up'));
	pg_assert_same(array(1, 3, 2), pg_market_move_ids(array(1, 2, 3), 2, 'down'));
	pg_assert_same(array(1, 2, 3), pg_market_move_ids(array(1, 2, 3), 1, 'up'), 'top');
	pg_assert_same(array(1, 2, 3), pg_market_move_ids(array(1, 2, 3), 3, 'down'), 'bottom');
	pg_assert_same(array(1, 2, 3), pg_market_move_ids(array('1', '2', '3'), 9, 'up'), 'unknown');
}

// The list names the first three countries in the list's order, then a count.
function test_markets_country_summary()
{
	$names = array(5 => 'Austria', 2 => 'Belgium', 9 => 'France', 1 => 'Germany', 4 => 'Italy');

	pg_assert_same('Belgium, Germany', pg_market_country_summary(array(1, 2), $names));
	pg_assert_same('Austria, Belgium, France', pg_market_country_summary(array(9, 2, 5), $names));
	pg_assert_same('', pg_market_country_summary(array(), $names));
	pg_assert_true(strpos(pg_market_country_summary(array(1, 2, 4, 5, 9), $names), 'Austria, Belgium, France') === 0);
	pg_assert_same('Austria, Belgium, France and 2 more countries', pg_market_country_summary(array(1, 2, 4, 5, 9), $names), 'the rest counted as countries');
}

// The countries cell has a key of its own: the shared "{var:1} and {var:2}
// more" counts people in Turkish ("kişi daha").
function test_markets_country_summary_turkish_counts_countries()
{
	$tr = pg_lang_map('tr');
	$key = '{var:1} and {var:2} more countries';

	pg_assert_true(isset($tr[$key]), 'the Turkish key exists');
	pg_assert_true(strpos($tr[$key], 'ülke') !== false, 'the Turkish counts countries');
	pg_assert_true(strpos($tr[$key], 'kişi') === false, 'the Turkish does not count people');
}

// The screen, its button and its columns say one word; a marketplace is another.
function test_markets_screen_has_one_word_in_turkish()
{
	$words = pg_test_language_map('tr');

	pg_assert_same(array('Pazarlar', 'Pazar', 'Pazar ekle'), array($words['Markets'], $words['Market'], $words['Add market']));
	pg_assert_same('Pazaryerleri', $words['Marketplaces'], 'another screen, another word');
	pg_assert_same('Piyasalar', $words['Financial Markets'], 'exchange rates and indexes');

	$designer = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($designer, "_sdT('Markets')") === false, 'the block of exchange rates has its own key');
}

// A changed currency is refused while the market holds fixed prices; the
// message names the count, the currency they were typed in and both ways out.
function test_markets_currency_change_error()
{
	pg_assert_same('', pg_market_currency_change_error('EUR', 'EUR', 4, 'Europe'), 'same currency');
	pg_assert_same('', pg_market_currency_change_error('EUR', 'eur', 4, 'Europe'), 'case aside');
	pg_assert_same('', pg_market_currency_change_error('EUR', 'USD', 0, 'Europe'), 'no fixed price');
	pg_assert_same('', pg_market_currency_change_error('', 'USD', 3, 'Europe'), 'a new market');

	$error = pg_market_currency_change_error('EUR', 'USD', 3, 'Europe');

	pg_assert_true($error !== '');
	pg_assert_true(strpos($error, '3') !== false, 'the count');
	pg_assert_true(strpos($error, 'EUR') !== false, 'the typed currency');
	pg_assert_true(strpos($error, 'USD') !== false, 'the new currency');
	pg_assert_true(strpos($error, 'Prices by market') !== false, 'the product card');
	pg_assert_true(strpos($error, 'price:Europe') !== false, 'the import column');
}

// The save asks the check before it writes, with the stored currency and
// the market's count of fixed prices.
function test_markets_save_checks_currency_change()
{
	$code = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/markets.php');
	$save = substr($code, strpos($code, 'function pg_market_save('));
	$save = substr($save, 0, strpos($save, "\n}\n"));

	pg_assert_true(strpos($save, 'pg_market_currency_change_error(') !== false);
	pg_assert_true(strpos($save, 'pg_market_prices_count_market(') !== false);
	pg_assert_true(strpos($save, 'pg_market_currency_change_error(') < strpos($save, 'UPDATE markets'), 'refused before the write');
}

// The step creates both tables and the order column, and a reinstall knows
// the tables.
function test_markets_schema_step()
{
	$step = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_true(strpos($step, "upgrade_2026_11_0_markets();                 // 11.0.286") !== false);
	pg_assert_true(strpos($step, "install_create_table('markets'") !== false);
	pg_assert_true(strpos($step, "install_create_table('market_countries'") !== false);
	pg_assert_true(strpos($step, "UNIQUE KEY uniq_country (country_id)") !== false, 'a country in one market');
	pg_assert_true(strpos($step, "'market_id' => \"INT UNSIGNED NOT NULL DEFAULT 0\"") !== false);

	$install = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	pg_assert_true(strpos($install, "'markets',") !== false);
	pg_assert_true(strpos($install, "'market_countries',") !== false);
}
