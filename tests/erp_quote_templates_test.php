<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for sales quote templates (includes/erp/quote_templates.php) that
 * need no database: who sees a template, who may write one, what form_data
 * keeps and gives back, and the migration step that brings the table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/quote_templates.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// One stored line as erp_invoice_form_read() gives it.
function erp_quote_templates_test_line($extra = array())
{
	return array_merge(array(
		'product_id'          => 12,
		'description'         => 'Installation',
		'quantity'            => 2.0,
		'unit_code'           => 'C62',
		'unit_price'          => 150000,
		'discount_rate'       => 5.0,
		'tax_rate'            => 20.0,
		'tax2_rate'           => 0.0,
		'withholding_code'    => '',
		'withholding_rate'    => 0.0,
	), $extra);
}

// A personal template is its owner's alone; a site template is everyone's.
function test_erp_quote_template_visibility()
{
	$personal = array('scope' => 'personal', 'user_id' => 7);
	$site = array('scope' => 'site', 'user_id' => 7);

	pg_assert_true(erp_quote_template_visible($personal, 7), 'the owner sees a personal template');
	pg_assert_false(erp_quote_template_visible($personal, 8), 'nobody else does');
	pg_assert_false(erp_quote_template_visible(array('scope' => 'personal', 'user_id' => 0), 0), 'no owner, no reader');
	pg_assert_true(erp_quote_template_visible($site, 8), 'a site template for every ERP user');
	pg_assert_true(erp_quote_template_visible($site, 7), 'its maker too');
	pg_assert_false(erp_quote_template_visible(array('scope' => 'team', 'user_id' => 7), 7), 'an unknown scope for nobody');
}

// The list query reads the same rule.
function test_erp_quote_templates_list_reads_the_rule()
{
	$source = pg_test_function_source('erp_quote_templates_for_user');

	pg_assert_contains("scope = 'site'", $source, 'site templates');
	pg_assert_contains("scope = 'personal' AND user_id = ", $source, 'personal ones by owner');
}

// Writing needs the right to edit a quote; a personal template is changed
// only by its owner, a site one by anyone who may write quotes.
function test_erp_quote_template_write_refusal()
{
	pg_assert_same('', erp_quote_template_write_refusal('personal', 7, 7, false), 'the owner writes a personal template');
	pg_assert_same('', erp_quote_template_write_refusal('site', 7, 8, false), 'anyone with the right writes a site template');
	pg_assert_true(erp_quote_template_write_refusal('personal', 7, 8, false) !== '', 'not someone else\'s personal template');
	pg_assert_true(erp_quote_template_write_refusal('site', 0, 8, true) !== '', 'the accountant\'s read-only right writes none');
	pg_assert_true(erp_quote_template_write_refusal('personal', 8, 8, true) !== '', 'not even a personal one');
	pg_assert_true(erp_quote_template_write_refusal('team', 8, 8, false) !== '', 'an unknown scope');
	pg_assert_true(erp_quote_template_write_refusal('personal', 0, 0, false) !== '', 'nobody signed in');
}

// form_data keeps the lines and nothing else, and gives back only lines.
function test_erp_quote_template_form_data_round_trip()
{
	$line = erp_quote_templates_test_line();
	$blank = erp_quote_templates_test_line(array('product_id' => 0, 'description' => '  '));
	$extra = erp_quote_templates_test_line(array('account_id' => 3, 'issue_date' => '2026-10-30', 'full_number' => 'TS1', 'source_line' => 'x', 'offer_id' => 4, 'offer_discount_rate' => 10.0));

	$json = erp_quote_template_encode(array($line, $blank, $extra));
	$decoded = json_decode($json, true);

	pg_assert_same(array('lines'), array_keys($decoded), 'only lines are kept');
	pg_assert_same(2, count($decoded['lines']), 'an empty row is not kept');

	$lines = erp_quote_template_lines($json);

	pg_assert_same($line, $lines[0], 'a line comes back as it was saved');
	pg_assert_same($line, $lines[1], 'the account, dates, number, source line and offer are dropped');

	$foreign = json_encode(array(
		'account_id'  => 3,
		'issue_date'  => '2026-10-30',
		'due_date'    => '2026-11-30',
		'full_number' => 'TS2026000001',
		'lines'       => array($extra),
	));

	pg_assert_same(array($line), erp_quote_template_lines($foreign), 'a row written elsewhere gives lines only');
	pg_assert_same(array(), erp_quote_template_lines('not json'), 'broken data gives no lines');
	pg_assert_same(array(), erp_quote_template_lines(null), 'no data gives no lines');
}

// "From template" on the new quote screen fills the lines and nothing else.
function test_erp_quote_template_fills_only_the_lines()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_quote.php');
	$start = strpos($screen, "if (\$template_action === 'apply')");

	pg_assert_true($start !== false, 'the screen fills from a template');

	$branch = substr($screen, $start, strpos($screen, "} elseif (\$template_action === 'save')", $start) - $start);

	pg_assert_contains("assign_field_value('lines'", $branch, 'the lines are filled');
	foreach (array('account_id', 'issue_date', 'due_date', 'currency', 'notes') as $field) {
		pg_assert_false(strpos($branch, "assign_field_value('" . $field . "'") !== false, $field . ' stays the operator\'s');
	}
}

// One migration step brings the table and the follow-up column.
function test_erp_quote_templates_migration_step()
{
	$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$start = strpos($file, 'function upgrade_2026_11_0_erp_quote_templates()');

	pg_assert_true($start !== false, 'the step exists');
	pg_assert_contains("upgrade_2026_11_0_erp_quote_templates();    // 11.0.63", $file, 'called on its ERP label');

	$step = substr($file, $start, strpos($file, "\n}\n", $start) - $start);

	pg_assert_contains("install_create_table('erp_quote_templates'", $step, 'the table');
	foreach (array(
		'id INT UNSIGNED NOT NULL AUTO_INCREMENT',
		"name VARCHAR(100) NOT NULL DEFAULT ''",
		"scope VARCHAR(16) NOT NULL DEFAULT 'personal'",
		'user_id INT UNSIGNED NOT NULL DEFAULT 0',
		'form_data MEDIUMTEXT NULL',
		'created_at INT UNSIGNED NOT NULL DEFAULT 0',
		'updated_at INT UNSIGNED NOT NULL DEFAULT 0',
		'KEY idx_scope_user (scope, user_id)',
	) as $column) {
		pg_assert_contains($column, $step, $column);
	}
	pg_assert_false(stripos($step, 'ENUM') !== false, 'scope is no ENUM');
	pg_assert_contains("install_add_column('config', 'erp_quote_expiry_followup', \"TINYINT(1) NOT NULL DEFAULT 0\")", $step, 'the follow-up column');
	pg_assert_false(stripos($step, 'ALTER TABLE') !== false, 'no bare ALTER');
	pg_assert_false(strpos($step, 'db(') !== false, 'no direct query');
}

// A reinstall drops it with the other tables.
function test_erp_quote_templates_in_get_tables()
{
	pg_assert_contains("\t\t'erp_quote_templates',\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'), 'listed in get_tables()');
}

// A name is the same template whatever its letter case, Turkish I and İ
// included, but another letter (ş against s) is another template: the
// column's collation called "PG-TEST API SABLON" and "pg-test API şablon"
// one name and wrote over the other's lines.
function test_erp_quote_template_name_match()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');

	$rows = array(
		array('id' => 2, 'name' => 'pg-test API şablon'),
		array('id' => 5, 'name' => 'Yıllık Bakım'),
		array('id' => 9, 'name' => 'İSTANBUL kurulum'),
	);

	pg_assert_same(null, erp_quote_template_name_match($rows, 'PG-TEST API SABLON'), 'ş and s are two letters');
	pg_assert_same(array('id' => 2, 'name' => 'pg-test API şablon'), erp_quote_template_name_match($rows, 'PG-TEST  api ŞABLON'), 'case and spaces ignored, stored spelling kept');
	pg_assert_same(5, erp_quote_template_name_match($rows, 'YILLIK BAKIM')['id'], 'I is ı');
	pg_assert_same(9, erp_quote_template_name_match($rows, 'istanbul Kurulum')['id'], 'İ is i');
	pg_assert_same(null, erp_quote_template_name_match($rows, 'Yillik Bakim 2'), 'another name');
	pg_assert_same(3, erp_quote_template_name_match(array(array('id' => 7, 'name' => 'Pack'), array('id' => 3, 'name' => 'PACK')), 'pack')['id'], 'the oldest of two');
	pg_assert_same(null, erp_quote_template_name_match(array(), 'Pack'), 'none');
}

// The save reports the template it writes over by its stored name, so the
// reply, the Site Log and the event name the same template; the database
// lookup compares in PHP, never with the column's collation.
function test_erp_quote_template_save_check_reports_stored_name()
{
	$lines = array(array('description' => 'Installation', 'unit_price' => 100));
	$lookup = function ($scope, $owner_id, $name) {
		return array('id' => 2, 'name' => 'pg-test API şablon');
	};

	$check = erp_quote_template_save_check('PG-TEST API ŞABLON', 'personal', $lines, 7, false, $lookup);
	pg_assert_same(2, $check['replaces']);
	pg_assert_same('pg-test API şablon', $check['name'], 'the stored spelling');

	$existing = pg_test_function_source('erp_quote_template_existing');
	pg_assert_contains('erp_quote_template_name_match(', $existing);
	pg_assert_false(strpos($existing, "name = '") !== false, 'no collation compare on name');

	$save = pg_test_function_source('erp_quote_template_save');
	pg_assert_contains("'name' => \$check['name']", $save, 'event and answer carry the checked name');
	pg_assert_false(strpos($save, 'SET name') !== false, 'an overwrite keeps the stored name');
}

// Enter in a field outside the lines of a new quote pressed the form's first
// submit button, the template card's "Fill the lines", and replaced the
// typed lines. The editor stops Enter there (the template name box saves a
// template) and the fill button asks before it replaces anything.
function test_erp_quote_enter_never_fills_the_lines()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');
	$start = strpos($js, "var editorForm = root.closest('form');");
	pg_assert_true($start !== false, 'a form-wide Enter guard');
	$guard = substr($js, $start, 1200);
	pg_assert_contains("editorForm.querySelector('[name=\"template_action\"]')", $guard, 'only on a form with the template card');
	pg_assert_contains('tbody.contains(target)', $guard, 'the lines keep their own Enter');
	pg_assert_contains('event.preventDefault();', $guard);
	pg_assert_contains("button[name=\"template_action\"][value=\"save\"]", $guard, 'Enter in the name box saves a template');

	$card = pg_test_function_source('erp_quote_templates_box');
	pg_assert_contains("value=\"apply\" class=\"btn btn-outline theme-primary\" formnovalidate data-confirm-content=", $card, 'the fill asks first');
}

// A template line whose product was deleted since keeps its description,
// quantity and price but no longer points at the product: the quote, and
// the invoice made from it, would carry a product that is gone.
function test_erp_quote_template_lines_drop_deleted_products()
{
	$lines = array(
		erp_quote_templates_test_line(array('product_id' => 12)),
		erp_quote_templates_test_line(array('product_id' => 13, 'description' => 'Gone')),
		erp_quote_templates_test_line(array('product_id' => 0, 'description' => 'Labour')),
	);

	$known = erp_quote_template_lines_known($lines, array(12));
	$kept = $known['lines'];

	pg_assert_same(array(12, 0, 0), array_column($kept, 'product_id'), 'the deleted product is let go');
	pg_assert_same(array('Installation', 'Gone', 'Labour'), array_column($kept, 'description'), 'every line stays');
	pg_assert_same(150000, $kept[1]['unit_price'], 'its price stays');
	pg_assert_same(1, $known['dropped'], 'one line lost its product');
}

// A template keeps the currency its prices are in beside its lines; one kept
// before carries none.
function test_erp_quote_template_keeps_its_currency()
{
	$line = erp_quote_templates_test_line();

	$json = erp_quote_template_encode(array($line), 'try');
	pg_assert_same(array('lines', 'currency'), array_keys(json_decode($json, true)), 'lines and the currency');
	pg_assert_same('TRY', erp_quote_template_currency($json), 'the code comes back upper case');
	pg_assert_same(array($line), erp_quote_template_lines($json), 'the lines are unchanged');

	pg_assert_same('', erp_quote_template_currency(erp_quote_template_encode(array($line))), 'no currency given, none kept');
	pg_assert_same('', erp_quote_template_currency(json_encode(array('lines' => array($line)))), 'an old template names none');
	pg_assert_same('', erp_quote_template_currency(json_encode(array('lines' => array(), 'currency' => 'TRYX'))), 'not a currency code');
	pg_assert_same('', erp_quote_template_currency(json_encode(array('lines' => array(), 'currency' => array('TRY')))), 'not text');
	pg_assert_same('', erp_quote_template_currency('not json'), 'broken data names none');
}

// Into the template's own currency the prices fill; into another one they
// come empty; a template naming none fills them and asks for a check on a
// quote outside the main currency.
function test_erp_quote_template_fill_prices_by_currency()
{
	$lines = array(
		erp_quote_templates_test_line(),
		erp_quote_templates_test_line(array('product_id' => 0, 'description' => 'Labour', 'unit_price' => 0)),
		erp_quote_templates_test_line(array('product_id' => 14, 'unit_price' => 2500)),
	);

	$same = erp_quote_template_fill_prices($lines, 'TRY', 'try', 'TRY');
	pg_assert_same($lines, $same['lines'], 'same currency: the lines fill as kept');
	pg_assert_false($same['empty_prices'], 'no price is emptied');
	pg_assert_same(0, $same['emptied'], 'none counted');
	pg_assert_false($same['check'], 'no check asked');

	$other = erp_quote_template_fill_prices($lines, 'TRY', 'USD', 'TRY');
	pg_assert_true($other['empty_prices'], 'another currency: the prices come empty');
	pg_assert_same(array(0, 0, 0), array_column($other['lines'], 'unit_price'), 'no price is filled');
	pg_assert_same(2, $other['emptied'], 'the prices that were kept are counted');
	pg_assert_false($other['check'], 'the warning counts them instead');
	foreach (array('product_id', 'description', 'quantity', 'unit_code', 'discount_rate', 'tax_rate', 'tax2_rate', 'withholding_code', 'withholding_rate') as $key) {
		pg_assert_same(array_column($lines, $key), array_column($other['lines'], $key), $key . ' fills as kept');
	}

	$foreign = erp_quote_template_fill_prices($lines, 'USD', 'TRY', 'TRY');
	pg_assert_true($foreign['empty_prices'], 'a USD template into a main-currency quote: empty too');

	$old_main = erp_quote_template_fill_prices($lines, '', 'TRY', 'TRY');
	pg_assert_same($lines, $old_main['lines'], 'no currency recorded: the prices fill as they are');
	pg_assert_false($old_main['empty_prices'], 'nothing emptied');
	pg_assert_false($old_main['check'], 'a main-currency quote asks no check');

	$old_other = erp_quote_template_fill_prices($lines, '', 'USD', 'TRY');
	pg_assert_same($lines, $old_other['lines'], 'no currency recorded: filled on another-currency quote too');
	pg_assert_true($old_other['check'], 'and the prices are to be checked');

	$unset = erp_quote_template_fill_prices($lines, '', '', 'TRY');
	pg_assert_false($unset['check'], 'a quote with no currency yet is in the main one');
}

// The screen keeps the quote's currency with "Save as template" and fills
// through the currency rule.
function test_erp_quote_screen_reads_the_template_currency()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_quote.php');

	pg_assert_contains('erp_quote_template_fill_prices(', $screen, 'the fill compares the currencies');
	pg_assert_contains("\$read['data']['currency']", $screen, 'the save passes the quote\'s currency');
}

// A box the quote editor cannot read ("abc", "-3") comes from
// erp_invoice_form_read() as -1, which the quote's own line check refuses.
// "Save as template" kept it: the template filled a quantity or a discount of
// -1 into every quote made from it. A line out of the quote's bounds is
// refused, naming the row and the box.
function test_erp_quote_template_save_refuses_lines_the_quote_refuses()
{
	$none = function () {
		return null;
	};
	$typo = array(
		array(),
		erp_quote_templates_test_line(),
		erp_quote_templates_test_line(array('quantity' => -1.0)),
	);

	$check = erp_quote_template_save_check('Pack', 'personal', $typo, 7, false, $none);
	pg_assert_true($check['error'] !== '', 'a quantity of -1 is refused');
	pg_assert_same('lines[2][quantity]', $check['field'], 'on its box, by the form\'s row');
	pg_assert_contains('3', $check['error'], 'the message names the row');

	foreach (array('unit_price' => -5, 'discount_rate' => -1.0, 'tax_rate' => 120.0, 'tax2_rate' => -1.0, 'withholding_rate' => 101.0) as $key => $value) {
		$line = erp_quote_templates_test_line(array($key => $value));
		$refused = erp_quote_template_save_check('Pack', 'personal', array($line), 7, false, $none);
		pg_assert_same('lines[0][' . $key . ']', $refused['field'], $key . ' out of bounds is refused');
	}

	// A box left empty reads as 0: the quote asks for it when it is saved.
	$blank = erp_quote_template_save_check('Pack', 'personal', array(erp_quote_templates_test_line(array('quantity' => 0.0, 'unit_price' => 0))), 7, false, $none);
	pg_assert_same('', $blank['error'], 'an empty quantity or price is kept');

	pg_assert_same(null, erp_quote_template_line_refusal(erp_quote_templates_test_line(array('discount_rate' => 100.0, 'tax_rate' => 0.0)), 1), 'the bounds themselves pass');
}

// A failed UPDATE or DELETE returns false without throwing: the screen said
// the template was saved or deleted, and the event went out, while nothing
// had changed.
function test_erp_quote_template_writes_check_the_query()
{
	$save = pg_test_function_source('erp_quote_template_save');
	pg_assert_true((bool) preg_match('/\$ok\s*=\s*db\("UPDATE erp_quote_templates/', $save), 'the overwrite\'s answer is kept');
	pg_assert_true(substr_count($save, '$ok === false') >= 2, 'the overwrite and the insert are both checked');

	$delete = pg_test_function_source('erp_quote_template_delete');
	pg_assert_true((bool) preg_match('/db\("DELETE FROM erp_quote_templates[^;]*;\s*\n\s*if \(\$ok === false\)/', str_replace('$ok = db(', 'db(', $delete)), 'the delete is checked');
	pg_assert_true(strpos($delete, '$ok === false') < strpos($delete, "erp_event("), 'before the event');
}
