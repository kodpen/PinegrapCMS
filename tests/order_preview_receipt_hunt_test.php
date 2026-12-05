<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of the customer's Order Preview and Order Receipt
 * (get_order_preview.php, get_order_receipt.php and the receipt templates).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_preview_receipt_hunt_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// An empty cart hands a custom layout and the designer widget the reverse
// charge note too: it starts empty beside the tax-exempt flag, before only
// a cart with recipients sets it.
function test_order_preview_vat_note_starts_empty()
{
	$source = order_preview_receipt_hunt_source('get_order_preview.php');
	$start = strpos($source, "\$tax_exempt = false;\n        \$vat_note = '';");
	$recipients = strpos($source, 'if ($recipients) {', (int) $start);
	$set = strpos($source, "\$vat_note = \$vat_billing['note'];");

	pg_assert_true($start !== false, 'vat note starts empty');
	pg_assert_true($recipients !== false && $start < $recipients && $recipients < $set, 'before the cart sets it');
}

// The classic Order Preview writes the billing city line as the receipts do:
// no lone comma before a missing state, no empty line for a missing country.
function test_order_preview_billing_city_line()
{
	$source = order_preview_receipt_hunt_source('get_order_preview.php');

	pg_assert_false(strpos($source, "\$output_billing_information .= h(\$billing_city) . ', ';") !== false, 'no comma written after the city alone');
	pg_assert_true(strpos($source, '$billing_city_line = pg_order_receipt_city_line($billing_city, $billing_state, $billing_zip_code);') !== false, 'city line helper');
	pg_assert_true(strpos($source, "\$billing_country_label = pg_geo_country_label_site(\$billing_country);") !== false, 'country named once');
	pg_assert_true(strpos($source, "if ((string) \$billing_country_label !== '') {") !== false, 'no line for a missing country');
}

