<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency an order is charged in (includes/fn/order_currency.php):
 * the pair an order is written with, one amount and a sum in base units, the
 * symbol an amount is printed with, and the fill of the older marketplace
 * orders.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A code is three letters in upper case, '' for anything else.
function test_order_currency_code()
{
	pg_assert_same('USD', pg_order_currency_code(' usd '));
	pg_assert_same('', pg_order_currency_code(''));
	pg_assert_same('', pg_order_currency_code('US'), 'too short');
	pg_assert_same('', pg_order_currency_code("US'"), 'not a letter');
	pg_assert_same('', pg_order_currency_code(null));
}

// The base currency, or none, is stored as '' with rate 0; another currency
// takes the rate of its day, else today's, else 0.
function test_order_currency_charged_pair()
{
	pg_assert_same(array('currency' => '', 'rate' => '0.00000000'), pg_order_charged_pair('', 'TRY', 0, 0), 'no currency');
	pg_assert_same(array('currency' => '', 'rate' => '0.00000000'), pg_order_charged_pair('try', 'TRY', 40, 41), 'the base currency');
	pg_assert_same(array('currency' => 'USD', 'rate' => '32.12345679'), pg_order_charged_pair('usd', 'TRY', 32.123456789, 40), 'the day rate first');
	pg_assert_same(array('currency' => 'USD', 'rate' => '40.00000000'), pg_order_charged_pair('USD', 'TRY', 0, 40), 'today when the day has none');
	pg_assert_same(array('currency' => 'USD', 'rate' => '0.00000000'), pg_order_charged_pair('USD', 'TRY', 0, 0), 'not known');
}

// An order's amounts are in its charged currency, the base one when none.
function test_order_currency_amount_currency()
{
	pg_assert_same('TRY', pg_order_amount_currency(array(), 'TRY'), 'no column');
	pg_assert_same('TRY', pg_order_amount_currency(array('charged_currency' => ''), 'TRY'));
	pg_assert_same('EUR', pg_order_amount_currency(array('charged_currency' => 'EUR'), 'TRY'));
}

// One amount in base minor units: as it is for the base currency, times
// the rate rounded for another, 0 when the rate is not known.
function test_order_currency_base_amount()
{
	pg_assert_same(1234, pg_order_base_amount(1234, array(), 'TRY'), 'an order from before the columns');
	pg_assert_same(1234, pg_order_base_amount(1234, array('charged_currency' => '', 'charged_rate' => '0'), 'TRY'), 'a base order');
	pg_assert_same(1234, pg_order_base_amount(1234, array('charged_currency' => 'TRY', 'charged_rate' => '0'), 'TRY'), 'the base code');
	pg_assert_same(4000, pg_order_base_amount(100, array('charged_currency' => 'USD', 'charged_rate' => '40.00000000'), 'TRY'));
	pg_assert_same(3, pg_order_base_amount(1, array('charged_currency' => 'USD', 'charged_rate' => '2.5'), 'TRY'), 'half rounds away from zero');
	pg_assert_same(-3, pg_order_base_amount(-1, array('charged_currency' => 'USD', 'charged_rate' => '2.5'), 'TRY'), 'a negative amount');
	pg_assert_same(0, pg_order_base_amount(100, array('charged_currency' => 'USD', 'charged_rate' => '0'), 'TRY'), 'rate not known');
}

// The SQL counts base orders as they are, converts the others with their
// rate, and leaves the expression alone while the columns are missing.
function test_order_currency_base_sql()
{
	pg_assert_same('orders.total', pg_order_base_sql_build('orders.total', 'TRY', false), 'not ready');

	$sql = pg_order_base_sql_build('orders.total - orders.tax', 'try', true);

	pg_assert_same("(CASE WHEN orders.charged_currency IN ('', 'TRY') THEN (orders.total - orders.tax)"
		. " WHEN orders.charged_rate > 0 THEN ROUND((orders.total - orders.tax) * orders.charged_rate)"
		. " ELSE 0 END)", $sql);

	pg_assert_contains("o.charged_currency IN ('')", pg_order_base_sql_build('o.total', '', true, 'o'), 'no base code, an alias');
	pg_assert_contains("x.charged_rate", pg_order_base_sql_build('x.total', 'TRY', true, "x'; --"), 'the alias is cleaned');

	// The test run has no database, so the live helper answers as not ready.
	pg_assert_same('SUM(orders.total)', 'SUM(' . pg_order_base_sql('orders.total') . ')');
}

// The base currency prints with the base symbol; another with its own,
// else with its code after the figure.
function test_order_currency_money_parts()
{
	$symbols = array('EUR' => '&euro;', 'GBP' => ' ');

	pg_assert_same(array('symbol' => '&#8378;', 'suffix' => '', 'code' => 'TRY'), pg_order_money_parts('', 'TRY', '&#8378;', $symbols));
	pg_assert_same(array('symbol' => '&#8378;', 'suffix' => '', 'code' => 'TRY'), pg_order_money_parts('TRY', 'TRY', '&#8378;', $symbols));
	pg_assert_same(array('symbol' => '&euro;', 'suffix' => '', 'code' => 'EUR'), pg_order_money_parts('EUR', 'TRY', '&#8378;', $symbols));
	pg_assert_same(array('symbol' => '', 'suffix' => ' GBP', 'code' => 'GBP'), pg_order_money_parts('GBP', 'TRY', '&#8378;', $symbols), 'a blank symbol');
	pg_assert_same(array('symbol' => '', 'suffix' => ' USD', 'code' => 'USD'), pg_order_money_parts('USD', 'TRY', '&#8378;', $symbols), 'not listed');
}

// The fill takes a marketplace order in another currency that has no
// charged currency yet, nothing else.
function test_order_currency_fill_needs()
{
	$row = array('type' => 'marketplace', 'currency_code' => 'EUR', 'charged_currency' => '');

	pg_assert_true(pg_order_currency_fill_needs($row, 'TRY'));
	pg_assert_false(pg_order_currency_fill_needs(array_merge($row, array('type' => 'online')), 'TRY'), 'a web order');
	pg_assert_false(pg_order_currency_fill_needs(array_merge($row, array('currency_code' => 'try')), 'TRY'), 'the base currency');
	pg_assert_false(pg_order_currency_fill_needs(array_merge($row, array('currency_code' => '')), 'TRY'), 'no currency');
	pg_assert_false(pg_order_currency_fill_needs(array_merge($row, array('charged_currency' => 'EUR')), 'TRY'), 'already filled');
}

// The fill's place goes on past a full batch and ends after a short one;
// a broken marker starts from the beginning.
function test_order_currency_fill_cursor()
{
	pg_assert_same(array('after' => 0, 'done' => false), pg_order_currency_fill_cursor(''));
	pg_assert_same(array('after' => 0, 'done' => false), pg_order_currency_fill_cursor('{bad'));
	pg_assert_same(array('after' => 0, 'done' => true), pg_order_currency_fill_cursor('{"done":1}'));
	pg_assert_same(array('after' => 500, 'done' => false), pg_order_currency_fill_cursor('{"after":500}'));

	$cursor = array('after' => 500, 'done' => false);

	pg_assert_same(array('after' => 1500, 'done' => false), pg_order_currency_fill_next($cursor, 1500, 1000, 1000), 'a full batch');
	pg_assert_same(array('after' => 1700, 'done' => true), pg_order_currency_fill_next($cursor, 1700, 200, 1000), 'a short batch');
	pg_assert_same(array('after' => 500, 'done' => true), pg_order_currency_fill_next($cursor, 500, 0, 1000), 'nothing left');
}

// Without a database the writer leaves the columns out and the fill waits.
function test_order_currency_not_ready_without_columns()
{
	pg_assert_same(null, pg_order_charged_for('USD', 1700000000));
	pg_assert_same(array('after' => 0, 'done' => false), pg_order_currency_fill_run(1));
}

// A site's order screens print an order kept in another currency in it, at
// rate 1 with its code after the figure; an order in base keeps the visitor's
// display currency.
function test_order_currency_display_for()
{
	$symbols = array('EUR' => '&euro;');

	pg_assert_same(null, pg_order_display_for(array('charged_currency' => ''), 'TRY', $symbols), 'an order in base');
	pg_assert_same(null, pg_order_display_for(array('charged_currency' => 'try'), 'TRY', $symbols), 'the base code');
	pg_assert_same(null, pg_order_display_for(array(), 'TRY', $symbols), 'no column');
	pg_assert_same(array('code' => 'EUR', 'symbol' => '&euro;', 'suffix' => ' EUR', 'rate' => 1.0),
		pg_order_display_for(array('charged_currency' => 'eur'), 'TRY', $symbols));
	pg_assert_same(array('code' => 'USD', 'symbol' => '', 'suffix' => ' USD', 'rate' => 1.0),
		pg_order_display_for(array('charged_currency' => 'USD'), 'TRY', $symbols), 'no symbol listed');
}

// While a display is set, the site's money functions print the amount as it
// is in the order's currency; ending it goes back to the one before.
function test_order_currency_display_scope()
{
	pg_assert_same(null, pg_order_display(), 'none set');
	pg_assert_same(null, pg_order_display_begin(0), 'no order sets none');
	pg_assert_same(null, pg_order_display());

	pg_order_display(pg_order_display_for(array('charged_currency' => 'EUR'), 'TRY', array('EUR' => '€')));

	pg_assert_same(12.5, pg_visitor_amount(12.5), 'not converted');
	pg_assert_same(array('symbol' => '€', 'suffix' => ' EUR', 'code' => 'EUR'), pg_visitor_currency_parts(), 'its symbol and code');
	pg_assert_same(array('symbol' => '€', 'suffix' => ' EUR', 'code' => 'EUR'), pg_visitor_currency_parts('$'), 'whatever symbol the caller passes');
	pg_assert_contains('€' . pg_format_number(12.5, 2) . ' EUR', prepare_price_for_output(1250, false, '', 'html'));
	pg_assert_same('€' . pg_format_number(12.5, 2) . ' EUR', prepare_price_for_output(1250, false, '', 'plain_text'));
	pg_assert_false(pg_order_display_converts(), 'no base total beside it');

	pg_order_display_end(null);
	pg_assert_same(null, pg_order_display(), 'ended');
}

// A visitor in a market has every price converted at today's rate and rounded
// by the market's rule: an order's own amounts are never among them, or its
// lines would not add up to its total.
function test_order_currency_prints_as_kept()
{
	pg_assert_true(pg_order_prints_as_kept(array('charged_currency' => 'EUR'), 'TRY', false), 'in another currency');
	pg_assert_true(pg_order_prints_as_kept(array('charged_currency' => '', 'market_id' => '2'), 'TRY', false), 'a market order in base');
	pg_assert_true(pg_order_prints_as_kept(array('charged_currency' => ''), 'TRY', true), 'an order in base, read in a market');
	pg_assert_false(pg_order_prints_as_kept(array('charged_currency' => ''), 'TRY', false), 'an order in base keeps the picked currency');
	pg_assert_false(pg_order_prints_as_kept(array('charged_currency' => 'TRY', 'market_id' => '0'), 'TRY', false), 'the base code');

	pg_assert_contains('pg_order_prints_as_kept($row, $base, pg_market_pricing())', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php'), 'the receipt and the account');

	// The buyer's printed summary is a paper: it never follows the picked
	// currency, whose rate is today's.
	$print = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_invoice_print.php');
	pg_assert_contains('return pg_order_money($order_charged, (int)$cents);', $print, 'the print page');
	pg_assert_true(strpos($print, 'pg_visitor_money(') === false, 'the print page asks no rate of today');
	pg_assert_contains('pg_order_prints_as_kept($row, ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_entity_fields.php'), 'the order fields');
	pg_assert_contains('pg_order_prints_as_kept($order_charged, ', pg_test_function_source('_render_system_widget_order_view'), 'the Order View widget');
	pg_assert_same(array('charged_currency' => '', 'market_id' => 0), pg_order_kept_in(0), 'no order');
	foreach (array('order_invoice_print.php', 'includes/fn/widgets.php', 'includes/fn/widgets_entity_fields.php') as $file) {
		pg_assert_contains('pg_order_kept_in(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file . ' reads the market too');
	}
}

// The orders list prints an order in base as before (an order in another
// currency reads its symbol from the currencies table, pg_order_money()).
function test_order_currency_list_amount()
{
	pg_assert_same(prepare_amount(39.95), pg_order_list_amount_html('complete', 3995, null, array('charged_currency' => '')), 'an order in base');
	pg_assert_same(prepare_amount(39.95), pg_order_list_amount_html('complete', 3995, null, array('charged_currency' => defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '')), 'the base code');
}

// The report adds orders up in base units: an order kept in another currency
// counts at its rate, and 0 when the rate is not known.
function test_order_currency_report_row_in_base()
{
	$row = array('id' => 1, 'order_number' => '1', 'order_date' => 0, 'status' => 'complete',
		'subtotal' => 1000, 'discount' => 0, 'tax' => 180, 'shipping' => 0, 'gift_card_discount' => 0,
		'surcharge' => 0, 'installment_charges' => 0, 'total' => 1180);

	pg_assert_same(1180, pg_order_report_order($row)['total'], 'an order in base');
	pg_assert_same(4130, pg_order_report_order($row + array('charged_currency' => 'ZZZ', 'charged_rate' => '3.5'))['total'], 'at its rate');
	pg_assert_same(630, pg_order_report_order($row + array('charged_currency' => 'ZZZ', 'charged_rate' => '3.5'))['tax'], 'every figure');
	pg_assert_same(0, pg_order_report_order($row + array('charged_currency' => 'ZZZ', 'charged_rate' => '0'))['total'], 'rate not known');
}

// The order page of My Account draws an order as the receipt does: in the
// currency it is kept in, never converted at today's rate as a base amount.
function test_order_currency_view_order_screen()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');

	pg_assert_contains('$display = pg_order_display_begin($order_id);', $source, 'drawn in the order\'s currency');
	pg_assert_contains('pg_order_display_end($display);', $source, 'ended after it');
	pg_assert_same(0, substr_count($source, 'VISITOR_CURRENCY_CODE != BASE_CURRENCY_CODE'), 'no base total beside an amount not converted');
	pg_assert_same(2, substr_count($source, 'if (pg_order_display_converts()) {'), 'asked in both layouts');
	pg_assert_same(0, substr_count($source, "'currency_symbol' => VISITOR_CURRENCY_SYMBOL"), 'a custom layout is given the order\'s symbol');
}

// The price struck through beside a discounted line is the product's, a base
// figure: an order in another currency never prints it under its own symbol,
// and a line no offer lowered prints its own price.
function test_order_currency_line_price_before_discount()
{
	pg_assert_same(null, pg_order_line_was_minor_for(599950, 14900, false, true), 'no offer, in euro');
	pg_assert_same(null, pg_order_line_was_minor_for(599950, 14900, true, true), 'the base figure is not the order\'s');
	pg_assert_same(100000, pg_order_line_was_minor_for('100000', '90000', true, false), 'in base: the product\'s price');
	pg_assert_same(null, pg_order_line_was_minor_for(100000, 80000, false, false), 'an agreed price is the line\'s own');
	pg_assert_same(6780, pg_order_line_was_minor_for(67.8 * 100, 6000, true, false), 'rounded, not cut');

	foreach (array('get_order_receipt.php' => 2, 'get_view_order_screen_content.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $file => $count) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, substr_count($source, 'pg_order_line_price_output('), $file);
		pg_assert_same(0, substr_count($source, 'prepare_price_for_output($original_product_price * 100'), $file . ': not the base price');
		pg_assert_same(0, substr_count($source, "prepare_price_for_output(\$item['product_price'] * 100"), $file . ': not the base price (layout)');
	}
}
