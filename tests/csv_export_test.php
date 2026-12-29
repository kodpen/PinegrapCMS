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
	$files = array('view_contacts.php', 'view_gift_cards.php', 'view_key_codes.php', 'view_submitted_forms.php', 'view_email_campaign_profiles.php');

	foreach ($files as $file) {
		$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $file);

		// An export is held back until it is whole and sends its headers at its end.
		pg_assert_true(strpos($source, 'pg_export_hold_send(pg_csv_download_headers(') !== false, $file . ' takes its download headers from the helper');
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

function test_csv_export_products_csv_starts_with_the_byte_order_mark()
{
	require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');

	ob_start();
	pg_products_export_csv_print(array('headings' => array('name'), 'rows' => array(array('Çay'))));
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

	pg_assert_true(strpos($body, "pg_csv_formula_guard(\$account['label'])") !== false, 'aging CSV guards the account title');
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
	pg_assert_same("'+1", pg_csv_formula_unguard("''+1"), 'of two apostrophes the guard is one');
}

function test_csv_export_submitted_forms_import_unguards_its_cells()
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/import_submitted_forms.php');

	$module = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/submitted_form_import.php');

	pg_assert_true(strpos($source, 'pg_submitted_form_import_values(') !== false, 'a non-file cell is read through pg_submitted_form_import_values()');
	pg_assert_true(strpos($module, '$data = pg_csv_formula_unguard((string) $cell);') !== false, 'which takes the export guard off');
}

// Every text cell of the orders exports goes through the formula guard, with
// its quotes doubled once: what the checkout posts from a pick list can carry
// any text too, and old orders keep what was stored.
function test_csv_export_orders_guard_every_text_cell()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');
	$text = '=1"2';
	$guarded = "'=1\"\"2";
	$row = function ($function, array $set) use ($source, $text) {
		$start = strpos($source, 'function ' . $function . '(');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
		preg_match_all("/'(\\w+)'/", $body, $names);

		return $set + array_fill_keys($names[1], $text);
	};

	$money = array_fill_keys(array('subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'total', 'commission', 'installment_charges'), 100);
	$order = $row('pg_order_export_order_cells', $money + array('id' => 1, 'order_number' => 7, 'card_number' => '4111111111111111', 'card_verification_number' => $text, 'order_date' => 0, 'tax_exempt' => 0, 'opt_in' => 1));
	$cells = pg_order_export_order_cells($order, array('Note' => $text), array('billing' => array('Note'), 'currency' => false), array('role' => 0, 'view_card_data' => 1));

	pg_assert_same(39, count(array_keys($cells, $guarded, true)), 'order: every text cell, the custom answer and the note');
	pg_assert_same(array(), array_values(preg_grep('/^=/', $cells)), 'order: no formula');
	pg_assert_same('7', (string) $cells[0], 'the order number is unchanged');
	pg_assert_true(in_array(pg_order_export_card_cell('4111111111111111'), $cells, true), 'the card number is unguarded');

	$dates = array_fill_keys(array('arrival_date', 'ship_date', 'delivery_date'), '');
	$cells = pg_order_export_ship_to_cells($row('pg_order_export_ship_to_cells', $dates + array('address_verified' => 0)));
	pg_assert_same(14, count(array_keys($cells, $guarded, true)), 'recipient: every text cell');
	pg_assert_same(3, count(array_keys($cells, '', true)), 'recipient: the empty dates');

	// Cells with names or answers written outside those functions.
	pg_assert_contains("csv_cell(implode(', ', \$tracking[\$id][\$ship_to_id] ?? array()))", $source, 'tracking numbers of a recipient');
	pg_assert_contains("csv_cell(\$number['number'])", $source, 'tracking numbers file');
	pg_assert_same(2, substr_count($source, "csv_cell(\$line['product_name'])"), 'product names, both exports');
	pg_assert_contains("csv_cell(\$line['short_description'])", $source, 'product descriptions');
	pg_assert_contains("csv_cell(\$line['notes'])", $source, 'product notes');
	pg_assert_contains('$cells[] = csv_cell($line[$name]);', $source, 'custom product fields');
	pg_assert_contains("array_map('csv_cell', \$look['billing'])", $source, 'billing form headings');
	pg_assert_same(2, substr_count($source, "array_map('csv_cell', \$look['shipping'])"), 'shipping form headings');
	pg_assert_same(false, strpos($source, 'escape_csv('), 'nothing is only quote-escaped');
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

// The full-width forms of the same signs, which a spreadsheet set to Japanese,
// Chinese or Korean reads as the plain ones.
function test_csv_formula_guard_full_width_signs()
{
	foreach (array('＝1+1', '＋90 532', '－5', '＠SUM(A1)') as $value) {
		pg_assert_same("'" . $value, pg_csv_formula_guard($value));
	}

	foreach (array('Ａ＝1', '（1）', '、', '｜', '東京') as $value) {
		pg_assert_same($value, pg_csv_formula_guard($value), 'no sign first: ' . $value);
	}
}

// Whatever a cell held, an unchanged export gives it back.
function test_csv_formula_guard_round_trip_of_any_text()
{
	foreach (array('', "'", "''", "'=1", "''+1", "'＝1", "'plain", '＝1', "\tx", "\rx", '+90 532', '-12.50', "\xEF\xBC", '東京') as $value) {
		pg_assert_same($value, pg_csv_formula_unguard(pg_csv_formula_guard($value)), json_encode(bin2hex($value)));
	}
}

// The two scripts that write a CSV themselves know the same signs.
function test_csv_formula_guard_scripts_know_the_full_width_signs()
{
	foreach (array('pg_proto_hotspots.js', 'pg_office_view.js') as $file) {
		pg_assert_contains("/^'*[=+\\-@\\t\\r\\n\\uFF1D\\uFF0B\\uFF0D\\uFF20]/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $file), $file);
	}
}
