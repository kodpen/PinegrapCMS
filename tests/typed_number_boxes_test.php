<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the boxes that take a figure with a decimal part: they are text
 * boxes with the decimal keyboard, since a number box drops the comma in a
 * browser whose language writes a point ("50,00" is given to the page as
 * 5000) and cuts "1.234,56" to 1.23456 in every language, and what is typed
 * in them reaches the save as it was meant.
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

/**
 * The input tags of a source whose name attribute starts with $name.
 */
function typed_number_boxes_tags($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	preg_match_all('/<input\b(?:<\?.*?\?>|\' \. .*? \. \'|[^>])*\bname="' . preg_quote($name, '/') . '.*$/m', $source, $found);

	return $found[0];
}

function typed_number_boxes_assert_text($file, $name, $count)
{
	$tags = typed_number_boxes_tags($file, $name);
	pg_assert_same($count, count($tags), $file . ': ' . $name . ' boxes found');

	foreach ($tags as $tag) {
		pg_assert_contains('type="text"', $tag, $file . ': ' . $name . ' keeps the comma typed in it');
		pg_assert_contains('inputmode="decimal"', $tag, $file . ': ' . $name . ' opens the decimal keyboard');
	}
}

/**
 * The classic sample site brings its own copies of these pages' layouts.
 */
function test_sample_site_donation_boxes_keep_the_comma_typed()
{
	$folder = 'data/backups/english_default/layouts/';
	$found = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/' . $folder . '*.php') as $path) {
		foreach (array('donation_<', 'donations[', 'quick_add_amount') as $name) {
			$count = count(typed_number_boxes_tags($folder . basename($path), $name));
			typed_number_boxes_assert_text($folder . basename($path), $name, $count);
			$found += $count;
		}
	}

	pg_assert_true(($found > 0), 'the sample site has donation boxes');
}

function test_donation_boxes_keep_the_comma_typed()
{
	typed_number_boxes_assert_text('includes/templates/order_form.php', 'donation_', 1);

	foreach (array('shopping_cart', 'express_order') as $page) {
		typed_number_boxes_assert_text('includes/templates/' . $page . '.php', 'donations[', 2);
		typed_number_boxes_assert_text('includes/templates/' . $page . '.php', 'quick_add_amount', 1);
	}
}

/**
 * Runs JavaScript over pg_typed_amount.js; null without Node.
 *
 * @param string $script Uses pgTypedAmount(); prints one JSON value
 * @return mixed
 */
function typed_number_boxes_js($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgtyped');
	file_put_contents($file, 'var window = {};' . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . 'var pgTypedAmount = window.pgTypedAmount;' . $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The panel scripts read an amount as pg_parse_amount() does: one reader.
function test_panel_scripts_read_an_amount_as_the_server_does()
{
	$typed = array('1.234,56', '1,234.56', '12,5', '12.5', '1 234,56', '1.234.567', '0,025', '1234.567', '-3,20', '1.500', '1,500', '100');
	$answer = typed_number_boxes_js('console.log(JSON.stringify(' . json_encode($typed) . '.map(function (t) { return pgTypedAmount(t, ' . json_encode(pg_number_separators()) . '); })));');

	if ($answer === null) {
		return;
	}

	foreach ($typed as $index => $text) {
		pg_assert_same((float) pg_parse_amount($text), (float) $answer[$index], $text);
	}

	$turkish = typed_number_boxes_js('var tr = {decimal: ",", thousands: "."}; console.log(JSON.stringify([pgTypedAmount("1.500", tr), pgTypedAmount("1,500", tr), pgTypedAmount("", tr), pgTypedAmount("abc", tr)]));');
	pg_assert_same(array(1500, 1.5, null, null), $turkish, 'the site language decides 1.500; no digit is no amount');
}

// Total spent of a contact group rule: "1.234,56" was read as 1.23.
function test_contact_group_money_is_a_text_box_with_the_shared_reader()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_audience_editor.js');
	pg_assert_contains("window.pgTypedAmount(value, config.separators)", $source);
	pg_assert_contains("inputmode: 'decimal'", $source);
	pg_assert_false(strpos($source, "parseFloat("), 'no reader of its own');
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/contact_group_form.php');
	pg_assert_contains("'separators' => pg_number_separators()", $form);
	pg_assert_true(strpos($form, 'pg_typed_amount.js') < strpos($form, 'pg_audience_editor.js?v='), 'the reader loads first');
}

// Counts of an offer: a total usage limit typed 1.500 was saved as 1.
function test_offer_counts_read_a_grouped_figure_and_refuse_a_fraction()
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/offer_editor.js'));
	$functions = '';

	foreach (array('isWhole', 'count', 'wholeError', 'quantityError', 'conditionClientError', 'upsellQuantityError') as $name) {
		pg_assert_same(1, preg_match('/^    function ' . $name . '\(.*?(?:\}$|^    \}$)/ms', $source, $match), $name . '() is found');

		if (strpos($match[0], "\n") !== false) {
			preg_match('/^    function ' . $name . '\(.*?^    \}$/ms', $source, $match);
		}

		$functions .= $match[0] . "\n";
	}

	foreach (array('cond-quantity', 'cond-days', 'cond-total-limit', 'cond-customer-limit', 'act-quantity', 'upsell-quantity') as $box) {
		pg_assert_same(1, preg_match("/case '" . $box . "':\s*S\.[^;]* = count\(el\.value\);/", $source), $box . ' is read by count()');
	}

	$answer = typed_number_boxes_js('var C = {money_separators: {decimal: ",", thousands: "."}}, MAX_NUMBER = 2147483647;'
		. 'var L = {numberWhole: "whole", enterQuantity: "quantity", enterLimit: "limit", enterDays: "days", maxDays: "max"};'
		. 'var S = {offer: {upsell: {trigger_quantity: 2.5}}}; function numberMax() { return "most"; }' . $functions
		. 'console.log(JSON.stringify([count("1.500"), count("2,5"), count(""), count("7"),'
		. ' quantityError(1500), quantityError(2.5), quantityError(0),'
		. ' conditionClientError({type: "usage limit", total_limit: 1.5, customer_limit: 0}), conditionClientError({type: "usage limit", total_limit: 1500, customer_limit: 0}),'
		. ' conditionClientError({type: "new customer", days: 1.5}), upsellQuantityError()]));');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(1500, 2.5, 0, 7, '', 'whole', 'quantity', 'whole', '', 'whole', 'whole'), $answer);
}

// "7,5" in a rate box became 75 in a browser of another language.
function test_tax_rate_boxes_keep_the_comma_typed()
{
	$box = pg_tax_rate_box_attributes();
	pg_assert_contains('type="text" inputmode="decimal"', $box);
	pg_assert_same(1, preg_match('/ pattern="([^"]+)"/', $box, $match), 'the box keeps its bounds');

	foreach (array('0', '7,5', '7.5', '8,250', ' 20 ', '100', '100,00') as $typed) {
		pg_assert_same(1, preg_match('/^(?:' . $match[1] . ')$/', $typed), $typed . ' is taken');
		pg_assert_same('', pg_tax_rate_problem($typed), $typed . ' is read on save');
	}

	foreach (array('100,5', '150', '-1', 'abc', '1.234,5', '7,', '7,1234') as $typed) {
		pg_assert_same(0, preg_match('/^(?:' . $match[1] . ')$/', $typed), $typed . ' is stopped at the box');
	}

	foreach (array('includes/forms/tax_zone_form.php' => 'tax_rates\[\]', 'includes/templates/edit_products.php' => 'edit_tax_rate_value', 'view_orders.php' => 'tax_rate_for_parasut', 'product_builder.php' => 'tax_rate') as $file => $name) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(1, preg_match('/<input <?\??[^<>]*pg_tax_rate_box_attributes\(\)[^<]*name="' . $name . '"/', $source), $file . ' draws the shared box');
	}

	foreach (array('add_tax_zone.php', 'edit_tax_zone.php') as $file) {
		pg_assert_contains("pg_zone_taxes_typed(\$values['taxes'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file . ' reads the rates through the shared reader');
	}

	pg_assert_true(pg_zone_taxes_typed(array(array('name' => '', 'rate' => '150')))['errors'] !== array(), 'which refuses a rate over 100 rather than saving 100');
}

// A container of 12,5 cm was saved as 125 in a browser of another language.
function test_container_boxes_keep_the_comma_typed()
{
	foreach (array('cost', 'length', 'width', 'height', 'weight') as $name) {
		typed_number_boxes_assert_text('includes/forms/container_form.php', $name, 1);
	}

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_container.php');
	pg_assert_same(1, substr_count($edit, "str_replace('.', \$decimal, (string)"), 'the stored cost shows the panel\'s decimal mark');
	pg_assert_contains('pg_container_box_value($container[$field], $field, pg_site_metric_units())', $edit, 'the sizes and the weight are written by the shared function');

	$decimal = pg_number_separators()['decimal'];
	pg_assert_same('20' . $decimal . '4117', pg_container_box_value('45.0000', 'weight', true), 'with the panel\'s decimal mark');
	pg_assert_same('45', pg_container_box_value('45.0000', 'length', false), 'without extra zeros');
	pg_assert_same('', pg_container_box_value('0.0000', 'weight', true), 'a zero weight is left blank');
}

// "2,5" key codes were joined into 25, and a Turkish "1.500" was refused.
function test_key_code_quantity_is_read_as_the_panel_groups()
{
	$separators = pg_number_separators();
	pg_assert_same(1500, pg_key_code_form_quantity('1' . $separators['thousands'] . '500'), 'a grouped thousand');
	pg_assert_same(0, pg_key_code_form_quantity('2,5'), 'a fraction is no quantity');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/edit_key_code.php');
	pg_assert_same(1, preg_match("/'type' => 'text',\s+'id' => 'quantity'/", $source), 'the box keeps what is typed');
}

// Letters in the tax rate of a task time invoice made a draft at 0 percent.
function test_task_time_invoice_refuses_an_unreadable_tax_rate()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
	$refusal = strpos($source, "pg_tax_rate_problem(\$typed_tax_rate) !== ''");
	pg_assert_true($refusal !== false, 'the rate is checked');
	pg_assert_true($refusal < strpos($source, 'erp_tx_begin()', $refusal), 'before anything is written');
	pg_assert_contains("lang('Enter a tax rate between 0 and 100.'), 'tax_rate')", $source, 'and the box is named');
}

// "5,00" typed as the refund of an order gave 500 back.
function test_order_refund_amount_keeps_the_comma_typed()
{
	typed_number_boxes_assert_text('view_order.php', 'refund_amount', 1);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains("\$refund_remaining_value = pg_money_box(\$refund_remaining_cents, pg_order_amount_currency(\$head_order, BASE_CURRENCY_CODE));", $source, 'the box is filled in the panel\'s format');
	pg_assert_contains("pg_normalize_amount(\$liveform->get_field_value('refund_amount'))", $source, 'and read back by the shared reader');
	pg_assert_same(5.0, (float) pg_normalize_amount('5,00'));
	pg_assert_same(1234.56, (float) pg_normalize_amount('1.234,56'));
	pg_assert_false(is_numeric(pg_normalize_amount('5 lira')), 'words are no amount');

	pg_assert_contains("'cents'           => (\$refund_typed_counts && is_numeric(\$typed_refund_amount)) ? (int) round((float) \$typed_refund_amount * 100) : null", $source, 'an unreadable amount is handed on as none');
	$plan = pg_test_function_source('pg_order_refund_plan');
	$refusal = strpos($plan, "elseif (!isset(\$ask['cents'])) {");
	pg_assert_true($refusal !== false, 'and refused');
	pg_assert_same(false, strpos($plan, 'pg_payment_call('), 'before the payment service is asked');
}

// The rows of the variant table on Create Product: "12,50" was saved as
// 1.250,00. A row is filled in the panel's format, and what is written in it
// is read back as the same price by the script and by the save.
function test_variant_prices_keep_the_comma_typed()
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js'));

	pg_assert_same(1, preg_match("/'<input ([^\n]*)class=\"form-control pg-pb-v-price\"/", $source, $match), 'the box is found');
	pg_assert_contains('type="text"', $match[1], 'it keeps the comma typed in it');
	pg_assert_contains('inputmode="decimal"', $match[1], 'it opens the decimal keyboard');
	pg_assert_same(0, preg_match('/(?:\$price\.val\(|price = )\([^\n]*toFixed\(2\);/', $source), 'no row is filled with a point of its own');

	$functions = '';

	foreach (array('priceToNumber', 'tooFine', 'typedPrice', 'matrixPrice') as $name) {
		pg_assert_same(1, preg_match('/^    function ' . $name . '\(.*?^    \}$/ms', $source, $match), $name . '() is found');
		$functions .= $match[0] . "\n";
	}

	$run = 'var cfg = {moneySeparators: {decimal: ",", thousands: "."}};' . $functions
		. 'var tr = [typedPrice(12.5), matrixPrice("1.234,56"), matrixPrice("1.250"), matrixPrice(""), priceToNumber(typedPrice(1234.5)), matrixPrice("0.085"), matrixPrice("1,085")];'
		. 'cfg = {}; console.log(JSON.stringify(tr.concat([typedPrice(12.5), matrixPrice("1,234.56")])));';
	$answer = typed_number_boxes_js($run);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('12,50', '1234,56', '1250,00', '0', 1234.5, '0,085', '1,085', '12.50', '1234.56'), $answer);
}
