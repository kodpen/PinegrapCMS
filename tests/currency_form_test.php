<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency form shared by the create and the edit screens
 * (includes/forms/currency_form.php): the exchange rate a posted currency
 * is saved with, and that both screens use the shared form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php');

function test_currency_form_exchange_rate()
{
	pg_assert_same('1.50000000', pg_currency_form_exchange_rate('1.5', ''), 'a rate is saved with eight decimals');
	pg_assert_same('0.00006000', pg_currency_form_exchange_rate('0.00006', '0'), 'a small rate is not written in exponent form');
	pg_assert_same('0.00003630', pg_currency_form_exchange_rate('0.0000363', '0'), 'EUR on a VND store keeps its figures, not 0.00004');
	pg_assert_same(1, pg_currency_form_exchange_rate('3.2', '1'), 'the base currency is saved with rate 1');
	pg_assert_same('', pg_currency_form_exchange_rate('', ''), 'an empty rate stays empty');
}

// The list's quick edit has no mask: a rate typed with the other decimal
// mark than the panel's ("0,025" on a panel writing "0.025") was read as a
// thousands group and stored as 25. Digits before the mark that cannot lead
// a grouped number (a leading 0, none, four or more) make it a decimal.
function test_currency_form_rate_with_the_other_decimal_mark()
{
	$s = pg_number_separators();
	$other = ($s['decimal'] === '.') ? ',' : '.';

	pg_assert_same('0.02500000', pg_currency_form_exchange_rate('0' . $other . '025', ''), 'a leading 0 never starts a thousands group');
	pg_assert_same('0.02500000', pg_currency_form_exchange_rate($other . '025', ''), 'nothing before the mark');
	pg_assert_same('1234.56700000', pg_currency_form_exchange_rate('1234' . $other . '567', ''), 'four digits before the mark are no group');
	pg_assert_same('0.02500000', pg_currency_form_exchange_rate('0' . $s['decimal'] . '025', ''), 'the panel decimal mark as before');
	pg_assert_same('0.02853000', pg_currency_form_exchange_rate('0' . $other . '02853', ''), 'five decimals as before');
	pg_assert_same('1500.00000000', pg_currency_form_exchange_rate('1' . $other . '500', ''), 'a real thousands group as before');
	pg_assert_same('', pg_currency_form_exchange_rate_error('0' . $other . '025', ''), 'accepted, not refused');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/currency_list_edit.php');
	$quick = pg_currency_quick_change(array('id' => 4, 'name' => 'Euro', 'base' => '0', 'code' => 'EUR', 'symbol' => '&euro;', 'exchange_rate' => '0.92000'), 'exchange_rate', '0' . $other . '025');
	pg_assert_same('0.02500000', $quick['values']['exchange_rate'] ?? '', 'the quick edit stores the rate typed');
}

function test_currency_form_exchange_rate_error()
{
	$message = lang('Enter an exchange rate greater than zero.');

	pg_assert_same('', pg_currency_form_exchange_rate_error('1.5', ''), 'a positive rate is accepted');
	pg_assert_same('', pg_currency_form_exchange_rate_error('0,00006', '0'), 'a small masked rate is accepted');
	pg_assert_same('', pg_currency_form_exchange_rate_error('', '1'), 'the base currency needs no rate (it is saved as 1)');
	pg_assert_same($message, pg_currency_form_exchange_rate_error('', ''), 'an empty rate is refused: it is saved as 0');
	pg_assert_same($message, pg_currency_form_exchange_rate_error('0', '0'), 'a zero rate is refused: checkout divides by it');
	pg_assert_same('', pg_currency_form_exchange_rate_error('0.000001', ''), 'a rate under 0.00001 is kept at eight decimals');
	pg_assert_same($message, pg_currency_form_exchange_rate_error('0.000000004', ''), 'a rate that rounds to 0 at eight decimals is refused');
	pg_assert_same($message, pg_currency_form_exchange_rate_error('-2', ''), 'a negative rate is refused');
	pg_assert_same($message, pg_currency_form_exchange_rate_error('abc', ''), 'a non-numeric rate is refused');
	pg_assert_same($message, pg_currency_form_exchange_rate_error(array('1'), ''), 'a non-scalar rate is refused');
}

function test_currency_form_screens_use_shared_form()
{
	foreach (array('add_currency.php', 'edit_currency.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('includes/forms/currency_form.php', $source, $file . ' loads the form');
		pg_assert_contains('pg_currency_form_cards($liveform', $source, $file . ' prints the shared cards');
		pg_assert_contains('pg_currency_form_layout(', $source, $file . ' uses the shared layout');
		pg_assert_contains('pg_currency_form_code_in_use(', $source, $file . ' checks the code the shared way');
		pg_assert_contains('pg_currency_form_exchange_rate(', $source, $file . ' saves the rate the shared way');
		pg_assert_contains('pg_currency_form_exchange_rate_error(', $source, $file . ' refuses a rate that is not above zero');
		pg_assert_contains('pg_currency_form_code_error(', $source, $file . ' refuses a code that is not ISO 4217');
		pg_assert_contains("assign_field_value('code', pg_currency_form_code(", $source, $file . ' checks and saves the code in capitals');
		pg_assert_contains('validate_token_field()', $source, $file . ' checks the token');
		pg_assert_contains('validate_ecommerce_access($user)', $source, $file . ' keeps the commerce gate');
		pg_assert_false(strpos($source, "'id'=>'exchange_rate'") !== false, $file . ' keeps no copy of the card');
	}

	// A refused edit goes back to the checked record: the redirect read the
	// posted id, missing ("Undefined array key") when the form was posted to
	// edit_currency.php?id=N without it.
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_currency.php');
	pg_assert_same(false, strpos($edit, "?id=' . \$_POST['id']"), 'edit_currency.php redirects with the checked id');
}

function test_currency_form_rate_above_column_is_refused()
{
	pg_assert_same('', pg_currency_form_exchange_rate_error('123456.5', ''), 'a rate above the old five-digit top is kept');
	pg_assert_same('', pg_currency_form_exchange_rate_error('9999999999', ''), 'the largest rate is accepted');
	pg_assert_same(lang(array('string' => 'Enter an exchange rate no greater than {var:1}.', 'vars' => array(h(pg_format_number(9999999999, 0))))), pg_currency_form_exchange_rate_error('10000000000', ''), 'a rate the column cannot hold is refused, not cut');
	pg_assert_same('', pg_currency_form_exchange_rate_error('10000000000', '1'), 'the base currency is saved with 1 whatever is posted');

	// The add/edit box takes what the column keeps: eight decimals always
	// shown, room for the largest rate written with grouping.
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php');
	pg_assert_contains("'maxlength'=>'22'", $form, 'room for 9.999.999.999,99999999');
	pg_assert_contains('pg_money_mask_attributes(null, PG_STORE_CURRENCY_RATE_DECIMALS)', $form, 'the mask shows eight decimals');
	pg_assert_same(8, PG_STORE_CURRENCY_RATE_DECIMALS, 'the scale of currencies.exchange_rate');
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_currency.php'), "exchange_rate'], 5)"), 'the edit box is filled with eight decimals');
}

function test_currency_form_code()
{
	$message = lang('The code must be a three-letter ISO 4217 code (e.g. USD, EUR).');

	pg_assert_same('USD', pg_currency_form_code(' usd '), 'the code is trimmed and in capitals');
	pg_assert_same('', pg_currency_form_code(array('USD')), 'a non-scalar code is empty');
	pg_assert_same('', pg_currency_form_code_error('EUR'), 'three capitals are accepted');
	pg_assert_same($message, pg_currency_form_code_error('USDX'), 'a fourth letter is refused: the column would cut it to a second USD');
	pg_assert_same($message, pg_currency_form_code_error('PG'), 'two letters are refused');
	pg_assert_same($message, pg_currency_form_code_error(pg_currency_form_code('ğ1')), 'a non-Latin letter or a digit is refused');
}

function test_currency_form_base_cannot_be_removed()
{
	pg_assert_same(lang('The base currency cannot be switched off. Make another currency the base instead.'), pg_currency_form_base_error('1', ''), 'the stored base posted without the switch is refused');
	pg_assert_same('', pg_currency_form_base_error('1', '1'), 'the stored base saved as base is accepted');
	pg_assert_same('', pg_currency_form_base_error('0', ''), 'another currency may stay off');
	pg_assert_same('', pg_currency_form_base_error('0', '1'), 'another currency may become the base');
	pg_assert_same(lang('The base currency cannot be deleted. Make another currency the base first.'), pg_currency_form_delete_error('1'), 'the base currency cannot be deleted');
	pg_assert_same('', pg_currency_form_delete_error('0'), 'another currency can be deleted');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_currency.php');

	pg_assert_contains('pg_currency_form_delete_error($stored_base)', $source, 'the delete branch checks the stored base');
	pg_assert_contains('pg_currency_form_base_error($stored_base,', $source, 'the save checks the stored base');
	pg_assert_contains('pg_currency_form_cards($liveform, $stored_base == 1,', $source, 'the base currency gets a locked switch');
	pg_assert_same(substr_count($source, '<form '), substr_count($source, '</form>'), 'the edit screen closes its form once');
}

function test_currency_list_sort()
{
	$rows = array(
		array('code' => 'AAA', 'name' => 'US Dolar', 'symbol' => '&#67;', 'base' => '0', 'exchange_rate' => '2.00000', 'created_timestamp' => '3', 'last_modified_timestamp' => '1'),
		array('code' => 'BBB', 'name' => 'US Dolb', 'symbol' => 'B', 'base' => '1', 'exchange_rate' => '1.00000', 'created_timestamp' => '1', 'last_modified_timestamp' => '1'),
		array('code' => 'CCC', 'name' => 'Zed', 'symbol' => 'A', 'base' => '0', 'exchange_rate' => '10.00000', 'created_timestamp' => '2', 'last_modified_timestamp' => '2'),
	);

	$codes = function ($sorted) {
		return implode(',', array_map(function ($row) { return $row['code']; }, $sorted));
	};

	pg_assert_same('BBB,AAA,CCC', $codes(pg_currency_list_sort($rows, array(array('sort' => 'name', 'order' => 'asc')))), 'the name sorts by its label ("US Dollar"), not the stored "US Dolar"');
	pg_assert_same('CCC,BBB,AAA', $codes(pg_currency_list_sort($rows, array(array('sort' => 'symbol', 'order' => 'asc')))), 'the symbol sorts by its character, not the entity');
	pg_assert_same('CCC,AAA,BBB', $codes(pg_currency_list_sort($rows, array(array('sort' => 'exchange_rate', 'order' => 'desc')))), 'a rate sorts by number, descending');
	pg_assert_same('CCC,BBB,AAA', $codes(pg_currency_list_sort($rows, array(array('sort' => 'last_modified', 'order' => 'desc'), array('sort' => 'created', 'order' => 'asc')))), 'a tie falls to the next level');
	pg_assert_same('AAA,BBB,CCC', $codes(pg_currency_list_sort($rows, array(array('sort' => 'unknown', 'order' => 'asc')))), 'an unknown code keeps the order');
}

function test_currency_form_wide_layout_columns_and_save_bar()
{
	$layout = pg_currency_form_layout('<div id="cards"></div>', '<button id="b"></button>');
	pg_assert_contains('<div class="row"><div id="cards"></div>', $layout, 'the cards open the row');
	pg_assert_contains('col-12 order-3 position-sticky', $layout, 'the save bar is sticky under both columns');
	pg_assert_contains('<button id="b"></button>', $layout, 'the buttons go in the bar');

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php');
	$form_column = strpos($src, 'col-12 lg:col-8 2xl:col-9 order-1');
	$status_column = strpos($src, 'col-12 lg:col-4 2xl:col-3 order-2');
	pg_assert_true($form_column !== false, 'the form column');
	pg_assert_true(($status_column !== false) && ($status_column > $form_column), 'the status column follows the form column in the source');
	pg_assert_contains('style="top:3.3rem;"', $src, 'the status box sticks below the top bar');
}

function test_currency_form_rate_sentence()
{
	pg_assert_same('1 TRY = 0,03 USD', pg_currency_form_rate_sentence('TRY', ' 0,03 ', 'usd'), 'base, rate as typed, code in capitals');
	pg_assert_same('', pg_currency_form_rate_sentence('TRY', '', 'USD'), 'no line without a rate');
	pg_assert_same('', pg_currency_form_rate_sentence('TRY', '0,03', ' '), 'no line without a code');
}

// The Summary shows the symbol as the site prints it (€), not the stored
// HTML (&euro;) the Symbol box holds; the script decodes a typed one alike.
function test_currency_form_summary_symbol_is_decoded()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php');

	pg_assert_same('€', pg_currency_form_symbol_text('&euro;'));
	pg_assert_same('₺', pg_currency_form_symbol_text('&#8378;'));
	pg_assert_same('oz.gold', pg_currency_form_symbol_text('oz.gold'));
	pg_assert_contains('h(pg_currency_form_symbol_text((string) $liveform->get_field_value(\'symbol\')))', $source, 'the server draws the decoded symbol');
	pg_assert_contains('DOMParser', $source, 'the script decodes the typed symbol');
}

// A rate typed by hand lasts until the next Update Exchange Rates; the form
// says so beside the box, or the owner finds it gone the next morning.
function test_currency_form_says_the_next_update_replaces_the_rate()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/currency_form.php');

	pg_assert_contains("lang('The next exchange rate update replaces a rate entered here.')", $source, 'the note');
	pg_assert_contains("' . \$rate_help . ' ' . \$rate_kept_help . '", $source, 'under the rate box');
}

function pg_test_currency_form_drawn(array $fields, $locked_base = false, $keep_rate = true, $rate_day = null)
{
	require_once PG_FUNCTIONS_DIR . '/liveform.class.php';

	$form = new liveform('currency_keep_test');

	foreach ($fields as $name => $value) {
		$form->assign_field_value($name, $value);
	}

	$html = pg_currency_form_cards($form, $locked_base, $keep_rate, $rate_day);
	$form->remove_form();

	return $html;
}

// With "Keep my rate" on, no update replaces the rate: the sentence goes.
function test_currency_form_keep_rate_switch()
{
	$fields = array('name' => 'Dong', 'code' => 'VND', 'exchange_rate' => '25000', 'base' => '0');

	$off = pg_test_currency_form_drawn($fields + array('keep_rate' => '0'));
	pg_assert_contains('id="keep_rate"', $off);
	pg_assert_contains('<span id="exchange_rate_replaced">', $off, 'said while the switch is off');
	pg_assert_contains('<span id="exchange_rate_replaced" hidden>', pg_test_currency_form_drawn($fields + array('keep_rate' => '1')), 'not while it is on');

	$base = pg_test_currency_form_drawn(array('base' => '1') + $fields, true);
	pg_assert_true(strpos($base, 'id="keep_rate"') === false, 'the base has no switch');
	pg_assert_contains('<span id="exchange_rate_replaced" hidden>', $base, 'and no rate an update replaces');

	$before = pg_test_currency_form_drawn($fields, false, false);
	pg_assert_true(strpos($before, 'id="keep_rate"') === false, 'no switch before its column is there');
	pg_assert_contains('<span id="exchange_rate_replaced">', $before);
}

// Edit Currency says of which day the stored rate is and offers to make it
// today's; the create screen, the base and a site without the history do not.
function test_currency_form_rate_today_switch()
{
	foreach (array('DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $name => $value) {
		if (!defined($name)) {
			define($name, $value);
		}
	}

	$fields = array('name' => 'Lira', 'code' => 'TRY', 'exchange_rate' => '40', 'base' => '0', 'keep_rate' => '1');
	$html = pg_test_currency_form_drawn($fields, false, true, '2026-12-01');

	pg_assert_contains('id="rate_today"', $html);
	pg_assert_contains(h(lang(array('string' => 'Rate of {var:1}.', 'vars' => array(prepare_form_data_for_output('2026-12-01', 'date', false))))), $html, 'the day the rate is of');
	pg_assert_true(preg_match('/<input[^>]*id="rate_today"[^>]*checked/', $html) === 0, 'off when the page opens');

	pg_assert_true(strpos(pg_test_currency_form_drawn($fields), 'id="rate_today"') === false, 'no history, no switch');
	pg_assert_true(strpos(pg_test_currency_form_drawn(array('base' => '1') + $fields, true, true, '2026-12-01'), 'id="rate_today"') === false, 'the base is always 1');
	pg_assert_contains('id="rate_today"', pg_test_currency_form_drawn($fields, false, true, ''), 'no day recorded yet: it can be made today\'s');
}

// An untouched rate is left out of the save, unless it is said to be today's.
function test_currency_form_rate_today_is_written()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php';

	$row = array('exchange_rate' => '40.00000000', 'base' => '0', 'keep_rate' => '1');
	$opened = pg_form_opened_text($row, pg_currency_form_opened_kinds());
	$values = array('name' => 'Lira', 'base' => 0, 'code' => 'TRY', 'symbol' => '', 'exchange_rate' => '40.00000000', 'keep_rate' => 1, 'rate_today' => 0);

	pg_assert_true(in_array('exchange_rate', pg_currency_form_kept($opened, $values), true), 'another field saved');
	pg_assert_false(in_array('exchange_rate', pg_currency_form_kept($opened, array('rate_today' => 1) + $values), true), 'said to be today\'s');
}
