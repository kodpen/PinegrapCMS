<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the ERP account add and edit screens
 * (includes/erp/account_form.php): figures too large for an integer of
 * kurus, the Turkish state that fills an empty province and a card
 * without a country that kept no empty choice.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');

// Stands in for the liveform: the builder only reads posted values.
class pg_test_account_hunt_post
{
	public $values = array();

	public function __construct($values)
	{
		$this->values = $values;
	}

	public function get_field_value($name)
	{
		return $this->values[$name] ?? '';
	}
}

// A credit limit is a figure the box can hold: up to the line cap it is
// taken, past it (or past an integer) it is refused instead of being cast
// to a random number on save.
function test_erp_account_credit_limit_fits()
{
	pg_assert_true(erp_account_amount_fits(erp_kurus('1.250,00')));
	pg_assert_true(erp_account_amount_fits(ERP_MAX_LINE_AMOUNT));
	pg_assert_false(erp_account_amount_fits(ERP_MAX_LINE_AMOUNT + 1));
	pg_assert_false(erp_account_amount_fits(erp_kurus('99999999999999999999')), 'twenty digits read as a float');
	pg_assert_false(erp_account_amount_fits(-ERP_MAX_LINE_AMOUNT - 1));
}

// The opening figure is refused when it does not fit an integer of kurus,
// or when its base figure at the opening rate would not: past that bound
// erp_to_base() cast the product to a random number on the ledger row.
function test_erp_account_opening_refusal()
{
	pg_assert_same('', erp_account_opening_refusal(erp_kurus('-1.250,00'), 1.0));
	pg_assert_same('', erp_account_opening_refusal(ERP_MAX_LINE_AMOUNT, 1.0));
	pg_assert_same(lang('The amount is too large.'), erp_account_opening_refusal(erp_kurus('99999999999999999999'), 1.0));
	pg_assert_same(lang('The amount is too large.'), erp_account_opening_refusal(-ERP_MAX_LINE_AMOUNT - 1, 1.0));
	// Nine trillion fits the card but not the home currency at 5,000.
	pg_assert_same(lang('The amount is too large in the home currency.'), erp_account_opening_refusal(erp_kurus('9.000.000.000.000'), 5000.0));
	pg_assert_same('', erp_account_opening_refusal(erp_kurus('1.000.000,00'), 150.0));
}

// A Turkish card keeps no state, but one typed there (or held by a card
// from before 4.71, whose state box the form hides) fills an empty
// province instead of being dropped, as the API and the CSV import do.
function test_erp_account_form_turkish_state_fills_city()
{
	$saved = erp_account_form_save_fields(new pg_test_account_hunt_post(array('city' => '', 'state' => 'İstanbul')), 'TR', 'TRY', 0, '', '', '');
	pg_assert_same('İstanbul', $saved['city']);
	pg_assert_same('', $saved['state']);

	$saved = erp_account_form_save_fields(new pg_test_account_hunt_post(array('city' => 'Ankara', 'state' => 'İstanbul')), 'TR', 'TRY', 0, '', '', '');
	pg_assert_same('Ankara', $saved['city']);
	pg_assert_same('', $saved['state']);

	$saved = erp_account_form_save_fields(new pg_test_account_hunt_post(array('city' => 'Austin', 'state' => 'TX')), 'US', 'USD', 0, '', '', '');
	pg_assert_same('Austin', $saved['city']);
	pg_assert_same('TX', $saved['state']);
}

// A card that holds no country keeps an empty choice in the select: without
// one the browser chose the first country listed and Save wrote it onto the
// card. A card with a country gets no empty choice.
function test_erp_account_form_country_options_keep_empty()
{
	$rows = array(array('code' => 'UM', 'name' => 'United States Minor Outlying Islands'), array('code' => 'TR', 'name' => 'Turkey'), array('code' => 'tr', 'name' => 'Türkiye'));

	$options = erp_account_form_country_options($rows, '');
	pg_assert_same('', reset($options), 'the empty choice comes first');
	pg_assert_same(3, count($options), 'one option a code');

	$options = erp_account_form_country_options($rows, 'TR');
	pg_assert_false(in_array('', $options, true));
	pg_assert_same(2, count($options));
}

// A country the list does not hold stays chosen, so Save is refused for it:
// without an option of its own the browser chose the first country listed
// and Save wrote that onto the card.
function test_erp_account_form_country_options_keep_an_unknown_one()
{
	$rows = array(array('code' => 'UM', 'name' => 'United States Minor Outlying Islands'), array('code' => 'GB', 'name' => 'United Kingdom'));
	$options = erp_account_form_country_options($rows, 'UK');

	pg_assert_same('UK', reset($options));
	pg_assert_same(3, count($options));
}

// The account screen, the API and the Workspace ask one check of the country.
function test_erp_account_country_is_one_the_store_knows()
{
	$out = pg_test_php_run('
		define("PG_ERP_ENTRY", true);
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		function escape($text) { return addslashes($text); }
		function lang($text) { return $text; }
		function db_value($sql) { return (strpos($sql, "= \'GB\'") !== false) ? 1 : 0; }
		require PG_FUNCTIONS_DIR . "/includes/erp/accounts.php";
		echo json_encode(array_map(function ($case) { return erp_account_country_refusal($case[0], $case[1]) === ""; }, array(
			"known" => array("gb", ""), "none" => array("", ""), "unknown" => array("UK", ""), "own" => array("UK", "uk"), "changed" => array("ZZ", "UK"), "no code" => array("1", ""),
		)));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('known' => true, 'none' => true, 'unknown' => false, 'own' => true, 'changed' => false, 'no code' => false), $out);

	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');

	foreach (array('erp_api_accounts_create', 'erp_api_accounts_update', 'erp_account_form_country') as $function) {
		pg_assert_contains('erp_account_country_refusal(', pg_test_function_source($function), $function);
	}
}

// The country select's script reads the empty choice as the store's country,
// the one the save applies, rather than as a country outside Turkey.
function test_erp_account_form_empty_country_follows_store()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/erp/account_form.php');
	pg_assert_contains("'data-erp-store-country' => erp_default_country_code()", $source);
	pg_assert_contains('var tr = ((select.value || select.getAttribute("data-erp-store-country") || "") === "TR");', $source);
}

// The opening amount and the credit limit boxes hold the largest figure the
// save takes, signed and written with separators: at 15 characters the
// opening box stopped one billion with kurus ("1.000.000.000,00") mid-way.
function test_erp_account_amount_box_holds_cap()
{
	$largest = '-' . number_format(ERP_MAX_LINE_AMOUNT / 100, 2, ',', '.');
	pg_assert_true(erp_account_amount_box_width() >= strlen($largest), $largest);

	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/erp/account_form.php');
	pg_assert_contains("'id' => 'opening_amount', 'name' => 'opening_amount',\n                            'class' => 'form-ghost text-end', 'maxlength' => (string) erp_account_amount_box_width(),", $source);
	pg_assert_contains("'class' => 'form-control', 'maxlength' => (string) erp_account_amount_box_width(), 'inputmode' => 'decimal',", $source);
}
