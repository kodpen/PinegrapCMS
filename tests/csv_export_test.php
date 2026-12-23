<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel CSV exports start with a UTF-8 byte order mark and a charset so
 * Excel keeps Turkish letters, and stamp their times on the site's clock.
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

function test_csv_export_time_follows_the_site_clock()
{
	$timestamp = mktime(17, 5, 9, 3, 4, 2026);
	$zone = date('T', $timestamp);

	pg_assert_same('3/4/2026 17:05:09 ' . $zone, pg_csv_export_time($timestamp, 'month_day', 'twenty_four_hours'), 'month first, 24-hour');
	pg_assert_same('4/3/2026 17:05:09 ' . $zone, pg_csv_export_time($timestamp, 'day_month', 'twenty_four_hours'), 'day first, 24-hour');
	pg_assert_same('3/4/2026 5:05:09 PM ' . $zone, pg_csv_export_time($timestamp, 'month_day', 'twelve_hours'), 'month first, 12-hour');
	pg_assert_same('4/3/2026 5:05:09 PM ' . $zone, pg_csv_export_time($timestamp, 'day_month', 'twelve_hours'), 'day first, 12-hour');
}

function test_csv_export_headers_name_utf8_and_the_file()
{
	pg_assert_same(
		array('Content-Type: text/csv; charset=utf-8', 'Content-Disposition: attachment; filename=contacts.csv'),
		pg_csv_download_headers('contacts.csv'));
}

function test_csv_export_download_start_writes_the_byte_order_mark()
{
	ob_start();
	@pg_csv_download_start('forms.csv');
	$output = ob_get_clean();

	pg_assert_same("\xEF\xBB\xBF", $output);
}

function test_csv_export_screens_use_the_helpers()
{
	$files = array('view_contacts.php', 'view_gift_cards.php', 'view_key_codes.php', 'view_submitted_forms.php', 'view_email_campaign_profiles.php', 'view_orders.php');

	foreach ($files as $file) {
		$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $file);

		// An export held back until it is whole sends the same headers at its end.
		$held = in_array($file, array('view_submitted_forms.php', 'view_orders.php'), true);
		pg_assert_true(strpos($source, $held ? 'pg_export_hold_send(pg_csv_download_headers(' : 'pg_csv_download_start(') !== false, $file . ' takes its download headers from the helper');
		pg_assert_true(stripos($source, 'Content-type: text/csv') === false, $file . ' sends no bare text/csv header');
		pg_assert_true(strpos($source, 'g:i:s A T') === false, $file . ' stamps no fixed 12-hour time');
	}
}

function test_csv_export_words_in_the_panel_language()
{
	$gift_cards = pg_test_read_source(dirname(__DIR__) . '/pinegrap/view_gift_cards.php');
	pg_assert_true(strpos($gift_cards, "\$gift_card['from_name'] = 'Anonymous'") === false, 'gift card sender translated');
	pg_assert_true(strpos($gift_cards, "\$delivery_date = 'Immediate'") === false, 'gift card delivery translated');

	$forms = pg_test_read_source(dirname(__DIR__) . '/pinegrap/view_submitted_forms.php');
	pg_assert_true(strpos($forms, "\$status = 'Complete'") === false, 'form status translated');
	pg_assert_true(strpos($forms, "\$status = 'Incomplete'") === false, 'form status translated');
	pg_assert_true(strpos($forms, '\'", "\' . $address_name') === false, 'no space before the address name cell');
}

function test_csv_export_orders_zip_files_start_with_the_byte_order_mark()
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/view_orders.php');

	foreach (array('orders.csv', 'ship_tos.csv', 'order_items.csv', 'shipping_tracking_numbers.csv') as $file) {
		pg_assert_true(preg_match('/add_file\\("\\\\xEF\\\\xBB\\\\xBF" \\. \\$\\w+, \'' . preg_quote($file, '/') . '\'\\)/', $source) === 1, $file . ' in the zip starts with the byte order mark');
	}

	pg_assert_true(strpos($source, "lang('One file per order')") === false, 'the zip choice is named for what it holds');
}

function test_csv_export_products_csv_starts_with_the_byte_order_mark()
{
	require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');

	ob_start();
	@pg_products_export_csv(array('headings' => array('name'), 'rows' => array(array('Çay'))));
	$output = ob_get_clean();

	pg_assert_same("\xEF\xBB\xBF\"name\"\n\"Çay\"\n", $output);
}

function test_csv_export_erp_audit_trail_uses_the_store_separator()
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/erp/audit.php');
	$start = strpos($source, 'function erp_audit_csv(');
	$body = substr($source, $start, strpos($source, 'fclose($out);', $start) - $start);

	pg_assert_true(strpos($body, 'erp_csv_delimiter()') !== false, 'audit CSV reads the store separator');
	pg_assert_true(strpos($body, "';', '\"'") === false, 'audit CSV has no fixed semicolon');
}

function test_csv_export_formula_guard_keeps_a_formula_as_text()
{
	pg_assert_same("'=HYPERLINK(\"x\")", pg_csv_formula_guard('=HYPERLINK("x")'), 'equals sign');
	pg_assert_same("'+1", pg_csv_formula_guard('+1'), 'plus sign');
	pg_assert_same("'-1+1", pg_csv_formula_guard('-1+1'), 'minus sign');
	pg_assert_same("'@SUM(A1)", pg_csv_formula_guard('@SUM(A1)'), 'at sign');
	pg_assert_same("'\tx", pg_csv_formula_guard("\tx"), 'tab');
	pg_assert_same("'\rx", pg_csv_formula_guard("\rx"), 'carriage return');
	pg_assert_same('Acme Ltd = 1', pg_csv_formula_guard('Acme Ltd = 1'), 'a trigger later in the text stays');
	pg_assert_same('', pg_csv_formula_guard(''), 'empty');
	pg_assert_same('12', pg_csv_formula_guard(12), 'number as text');
	pg_assert_same("'=1+1", csv_cell('=1+1'), 'csv_cell() keeps its guard');
	pg_assert_same("'=\"\"a\"\"", csv_cell('="a"'), 'csv_cell() still doubles quotes');
}

// The body of function $name in $file, up to the next top-level function.
function csv_export_test_function_body($file, $name)
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $file);
	$start = strpos($source, 'function ' . $name . '(');
	$end = strpos($source, "\nfunction ", $start + 1);

	return substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);
}

function test_csv_export_erp_audit_trail_guards_its_text_cells()
{
	$body = csv_export_test_function_body('includes/erp/audit.php', 'erp_audit_csv');

	foreach (array("(string) \$row['username']", "(string) \$row['description']", 'erp_audit_event_text($row)', "(string) \$row['label']", "(string) \$row['detail']") as $cell) {
		pg_assert_true(strpos($body, 'pg_csv_formula_guard(' . $cell . ')') !== false, 'audit CSV guards ' . $cell);
	}
	pg_assert_true(strpos($body, "pg_csv_formula_guard(number_format(") === false, 'audit CSV leaves the amount a number');
}

function test_csv_export_erp_aging_guards_the_account_title()
{
	$body = csv_export_test_function_body('includes/erp/aging.php', 'erp_aging_csv');

	pg_assert_true(strpos($body, "pg_csv_formula_guard(\$account['title'])") !== false, 'aging CSV guards the account title');
	pg_assert_true(strpos($body, 'pg_csv_formula_guard(erp_export_amount(') === false, 'aging CSV leaves amounts numbers');

	$export = csv_export_test_function_body('includes/erp/export.php', 'erp_export_write_csv');
	pg_assert_true(strpos($export, 'pg_csv_formula_guard(') === false, 'the export profile writer stays unguarded');
}

function test_csv_export_formula_unguard_undoes_the_guard()
{
	foreach (array('+90 532 111 22 33', '@pinegrap', '-5', '=1+1', "\tx", "\rx", 'plain text', '', "'quoted", "it's") as $value) {
		pg_assert_same($value, pg_csv_formula_unguard(pg_csv_formula_guard($value)), 'round trip of ' . json_encode($value));
	}

	pg_assert_same("'quoted", pg_csv_formula_unguard("'quoted"), 'an apostrophe before plain text stays');
	pg_assert_same("'", pg_csv_formula_unguard("'"), 'a lone apostrophe stays');
	pg_assert_same('+1', pg_csv_formula_unguard("'+1"), 'one apostrophe is taken off');
	pg_assert_same("''+1", pg_csv_formula_unguard("''+1"), 'two apostrophes are not a guard and stay');
}

function test_csv_export_submitted_forms_import_unguards_its_cells()
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/import_submitted_forms.php');

	$module = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/submitted_form_import.php');

	pg_assert_true(strpos($source, 'pg_submitted_form_import_values(') !== false, 'a non-file cell is read through pg_submitted_form_import_values()');
	pg_assert_true(strpos($module, '$data = pg_csv_formula_unguard((string) $cell);') !== false, 'which takes the export guard off');
}

function test_csv_export_orders_guard_shopper_typed_text()
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/view_orders.php');

	// Billing, ship-to, card holder and visitor-set columns in both exports.
	$cells = array(
		"\$order['custom_field_1']" => 2, "\$order['custom_field_2']" => 2, "\$order['billing_first_name']" => 2, "\$order['billing_last_name']" => 2,
		"\$order['billing_company']" => 2, "\$order['billing_address_1']" => 2, "\$order['billing_city']" => 2,
		"\$order['billing_zip_code']" => 2, "\$order['billing_phone_number']" => 2, "\$order['cardholder']" => 2,
		"\$order['po_number']" => 2, "\$order['tracking_code']" => 2, "\$order['utm_source']" => 2,
		"\$order['utm_content']" => 2, "\$order['affiliate_code']" => 2, "\$order['http_referer']" => 2,
		"\$row['ship_to_name']" => 1, "\$row['first_name']" => 1, "\$row['address_1']" => 1, "\$row['zip_code']" => 1,
		"\$ship_to['ship_to_name']" => 1, "\$ship_to['first_name']" => 1, "\$ship_to['address_1']" => 1, "\$ship_to['zip_code']" => 1,
	);

	foreach ($cells as $cell => $count) {
		pg_assert_same($count, substr_count($source, "'\"' . pg_csv_formula_guard(" . $cell . ") . '\",'"), $cell . ' is guarded in every orders export');
		pg_assert_same(0, substr_count($source, "'\"' . " . $cell . " . '\",'"), $cell . ' is not written unguarded');
	}

	// Form answers go through csv_cell(), not a bare quote doubling.
	pg_assert_true(strpos($source, "str_replace('\"', '\"\"', \$data)") === false, 'product form answers use csv_cell()');
	pg_assert_true(strpos($source, "str_replace('\"', '\"\"', \$order['custom_fields']") === false, 'custom billing answers use csv_cell()');
	pg_assert_true(strpos($source, "str_replace('\"', '\"\"', \$ship_to['custom_fields']") === false, 'custom shipping answers use csv_cell()');
	pg_assert_true(strpos($source, "str_replace('\"', '\"\"', \$custom_billing_form_data") === false, 'zip custom billing answers use csv_cell()');
	pg_assert_true(strpos($source, "str_replace('\"', '\"\"', \$ship_tos[") === false, 'zip custom shipping answers use csv_cell()');

	// Card numbers, money and ids stay untouched: the shared quote loops run
	// before card decryption and the money columns.
	pg_assert_same(0, substr_count($source, 'pg_csv_formula_guard($value)'), 'the shared per-row loops add no guard');
	pg_assert_true(strpos($source, "'\"' . pg_order_export_card_cell(\$card_number) . '\",'") !== false, 'the card number cell is unguarded (# + number, or empty)');
	pg_assert_true(strpos($source, "'\"' . \$order['order_number'] . '\",'") !== false, 'the order number cell is unchanged');
}

function test_csv_export_gift_cards_guard_shopper_typed_text()
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/view_gift_cards.php');

	// The sender name, recipient e-mail and message come from the shopper's
	// recipient form; notes and user names are typed in the panel.
	foreach (array('notes', 'from_name', 'recipient_email_address', 'message', 'created_username', 'last_modified_username') as $field) {
		$cell = "\$gift_card['" . $field . "']";
		pg_assert_true(strpos($source, "'\"' . csv_cell(" . $cell . ") . '\"") !== false, $cell . ' goes through csv_cell()');
		pg_assert_true(strpos($source, 'escape_csv(' . $cell . ')') === false, $cell . ' is not only quote-escaped');
	}

	// The code, money and dates stay as they are.
	pg_assert_true(strpos($source, "'\"' . output_gift_card_code(\$gift_card['code']) . '\",'") !== false, 'the code cell is unchanged');
	pg_assert_true(strpos($source, "'\"' . sprintf('%01.2lf', \$gift_card['balance'] / 100) . '\",'") !== false, 'the balance cell is unchanged');
	pg_assert_true(strpos($source, "'\"' . pg_csv_export_time(\$gift_card['created_timestamp']) . '\",'") !== false, 'the created date cell is unchanged');
}

// Every other text cell of both orders exports goes through the formula
// guard too: the salutation, country, address type, card and payment
// columns, product names and notes, and tracking numbers. The checkout posts
// some of them from a pick list, but a post can carry any text, and old
// orders keep what was stored. Quotes are doubled once: product custom
// fields went through escape_csv() after the shared loop had doubled them.
function test_csv_export_orders_guard_every_text_cell()
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/view_orders.php');

	$cells = array(
		"\$order['billing_salutation']" => 2, "\$order['billing_country']" => 2, "\$order['payment_method']" => 2,
		"\$order['card_type']" => 2, "\$order['expiration_month']" => 2, "\$order['expiration_year']" => 2,
		'$card_verification_number' => 2, "\$order['transaction_id']" => 2, "\$order['authorization_code']" => 2,
		"\$order['reference_code']" => 2, '$ip_address' => 2,
		"\$row['salutation']" => 1, "\$row['country']" => 1, "\$row['address_type']" => 1,
		"\$row['arrival_date_code']" => 1, "\$row['shipping_method_code']" => 1,
		"\$ship_to['salutation']" => 1, "\$ship_to['country']" => 1, "\$ship_to['address_type']" => 1,
		"\$ship_to['arrival_date_code']" => 1, "\$ship_to['shipping_method_code']" => 1,
		"\$row['product_name']" => 1, "\$order_item['product_name']" => 2, "\$order_item['short_description']" => 2,
		'$recurring_payment_period' => 3,
	);

	foreach ($cells as $cell => $count) {
		pg_assert_same($count, substr_count($source, "'\"' . pg_csv_formula_guard(" . $cell . ") . '\",'"), $cell . ' is guarded in every orders export');
		pg_assert_same(0, substr_count($source, "'\"' . " . $cell . " . '\",'"), $cell . ' is not written unguarded');
	}

	pg_assert_contains("pg_csv_formula_guard(pg_order_amount_currency(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php'), 'the currency code');
	pg_assert_same(1, substr_count($source, "'\"' . pg_csv_formula_guard(\$row['notes']) . '\"' . \"\\n\";"), 'item notes, multiple files');
	pg_assert_same(2, substr_count($source, "'\"' . pg_csv_formula_guard(\$order_item['notes']) . '\"' . \"\\n\";"), 'item notes, single file');

	foreach (array('1', '2', '3', '4') as $n) {
		pg_assert_same(0, substr_count($source, "escape_csv(\$row['custom_field_" . $n . "'])"), 'custom product field ' . $n . ' is not doubled twice');
		pg_assert_same(0, substr_count($source, "escape_csv(\$order_item['custom_field_" . $n . "'])"), 'custom product field ' . $n . ' is not doubled twice');
		pg_assert_same(3, substr_count($source, "pg_csv_formula_guard(\$row['custom_field_" . $n . "'])") + substr_count($source, "pg_csv_formula_guard(\$order_item['custom_field_" . $n . "'])"), 'custom product field ' . $n . ' is guarded');
	}

	pg_assert_true(strpos($source, "'\"' . csv_cell(\$shipping_tracking_number['number']) . '\"' . \"\\n\";") !== false, 'tracking numbers file');
	pg_assert_true(strpos($source, "'\"' . csv_cell(\$shipping_tracking_number_list) . '\",'") !== false, 'tracking numbers of a recipient');
	pg_assert_true(strpos($source, "str_replace('\"', '\"\"', \$shipping_tracking_number['number'])") === false, 'no bare quote doubling of a tracking number');
	pg_assert_true(strpos($source, "str_replace('\"', '\"\"', \$form_data_item['name'])") === false, 'form headings guarded');
	pg_assert_true(strpos($source, "str_replace('\"', '\"\"', \$custom_field_name)") === false, 'shipping form headings guarded');
	pg_assert_true(strpos($source, "str_replace('\"', '\"\"', \$custom_billing_field_name)") === false, 'billing form headings guarded');
}
