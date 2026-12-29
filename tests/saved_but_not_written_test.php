<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for saves the database refuses half way: what a record had is still
 * there, and whoever saved is told. db_q() answers false and goes on, so a
 * list emptied before its new rows are written is lost without a word.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs $script over a stand-in database that refuses the statements matching
 * $refuse and keeps the others.
 *
 * @param array  $functions the ones under test; one that does not exist is left out
 * @param string $refuse    regular expression
 * @param string $script    sets $answer
 * @return array|null answer, written (first words and table of each write
 *                    that went through); null when no second process can run
 */
function saved_but_not_written_test_run($functions, $refuse, $script)
{
	if (!function_exists('pg_pb_save_zones')) {
		require_once PG_FUNCTIONS_DIR . '/product_builder.php';
	}

	require_once PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php';
	$source = '';

	foreach (array_filter($functions, 'function_exists') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	return pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		class db { public static $con; }
		$GLOBALS["refuse"] = ' . var_export($refuse, true) . ';
		$GLOBALS["written"] = array();
		$GLOBALS["rows"] = array();
		function db_q($sql, $values = array()) {
			$sql = trim(preg_replace("/\s+/", " ", $sql));
			if (preg_match($GLOBALS["refuse"], $sql)) { return false; }
			if (preg_match("/^(INSERT (?:IGNORE )?INTO|UPDATE|DELETE(?: FROM)?) ([a-z_]+)/", $sql, $found)) { $GLOBALS["written"][] = $found[1] . " " . $found[2]; }
			return true;
		}
		function db($sql) { if (!db_q($sql)) { output_error("Query failed."); } return true; }
		function db_values($sql) { foreach ($GLOBALS["rows"] as $like => $rows) { if (strpos($sql, $like) !== false) { return $rows; } } return array(); }
		function db_value($sql) { return (strpos($sql, "SELECT id FROM markets") === 0) ? "7" : ""; }
		function db_item($sql) { return array(); }
		function output_error($text) { echo json_encode(array("answer" => "error", "written" => $GLOBALS["written"])); exit; }
		function lang($text) { return is_array($text) ? $text["string"] : $text; }
		function e($text) { return addslashes((string) $text); }
		function h($text) { return htmlspecialchars((string) $text); }
		' . $source . $script . '
		echo json_encode(array("answer" => $answer, "written" => $GLOBALS["written"]));');
}

function saved_but_not_written_test_same($expected, $out, $label)
{
	if ($out === null) {
		pg_assert_true(true, 'no second process here');
		return;
	}

	pg_assert_same($expected, array($out['answer'] ?? null, $out['written'] ?? null), $label);
}

function test_saved_but_not_written_zone_keeps_its_places()
{
	$functions = array('pg_store_links_write', 'pg_store_zone_tables', 'pg_store_zone_link_ids', 'pg_store_zone_save_links');
	$script = '$GLOBALS["rows"] = array("state_id" => array("5", "6"), "country_id" => array("1", "2")); $answer = pg_store_zone_save_links("zone", 3, array(1, 9), array(6, 7));';

	saved_but_not_written_test_same(array(false, array()), saved_but_not_written_test_run($functions, '/^INSERT INTO zones_states_xref/', $script), 'the states are refused');
	saved_but_not_written_test_same(array(true, array('INSERT INTO zones_states_xref', 'DELETE FROM zones_states_xref', 'INSERT INTO zones_countries_xref', 'DELETE FROM zones_countries_xref')),
		saved_but_not_written_test_run($functions, '/^$/', $script), 'and written');
}

function test_saved_but_not_written_links_write_only_what_is_missing()
{
	$functions = array('pg_store_links_write');
	$rows = '$GLOBALS["rows"] = array("zone_id" => array("1", "2")); ';

	saved_but_not_written_test_same(array(true, array('DELETE FROM products_zones_xref')), saved_but_not_written_test_run($functions, '/^$/', $rows . '$answer = pg_store_links_write("products_zones_xref", "product_id", 3, "zone_id", array(2, 1));'), 'nothing is new');
	saved_but_not_written_test_same(array(true, array('DELETE FROM products_zones_xref')), saved_but_not_written_test_run($functions, '/ NOT IN \(/', $rows . '$answer = pg_store_links_write("products_zones_xref", "product_id", 3, "zone_id", array());'), 'an empty list takes all');
	saved_but_not_written_test_same(array(false, array()), saved_but_not_written_test_run($functions, '/^DELETE/', '$answer = pg_store_links_write("products_zones_xref", "product_id", 3, "zone_id", array());'), 'a refused delete is told');
}

function test_saved_but_not_written_shipping_method_keeps_its_zones_and_dates()
{
	$functions = array('pg_store_links_write', 'pg_store_zone_link_ids', 'pg_shipping_method_save_zones', 'pg_shipping_method_save_links');
	$script = '$GLOBALS["rows"] = array("FROM zones" => array("4")); $answer = pg_shipping_method_save_links(3, array(4), array("2027-01-01"));';

	saved_but_not_written_test_same(array(false, array()), saved_but_not_written_test_run($functions, '/^INSERT INTO shipping_methods_zones_xref/', $script), 'the zones are refused');
	saved_but_not_written_test_same(array(false, array('INSERT INTO shipping_methods_zones_xref', 'DELETE FROM shipping_methods_zones_xref')),
		saved_but_not_written_test_run($functions, '/^INSERT INTO excluded_transit_dates/', $script), 'the dates are refused');
}

function test_saved_but_not_written_product_keeps_its_zones()
{
	saved_but_not_written_test_same(array(false, array()), saved_but_not_written_test_run(array('pg_store_links_write', 'pg_pb_insert_row', 'pg_pb_save_zones'), '/^INSERT INTO products_zones_xref/', '
		$answer = pg_pb_save_zones(3, array(4, 5));'), 'the zones are refused');
}

function test_saved_but_not_written_market_keeps_its_countries()
{
	$save = array('pg_store_links_write', 'pg_market_save');
	$around = '
		function pg_market_values_error($values) { return ""; }
		function pg_markets_ready() { return true; }
		function pg_market_get($id) { return array("id" => $id, "name" => "EU", "currency_code" => "EUR"); }
		function pg_market_list() { return array(7 => array("id" => 7, "name" => "EU", "currency_code" => "EUR")); }
		function pg_market_currency_change_error() { return ""; }
		function pg_market_prices_count_market($id) { return 0; }
		function pg_market_country_map() { return array(); }
		function pg_market_country_conflicts() { return array(); }
		function pg_market_order_count($id) { return 0; }
		function pg_market_prices_delete_market($id) { $GLOBALS["written"][] = "prices"; }
		$values = array("name" => "EU", "currency_code" => "EUR", "rounding" => "none", "enabled" => 1, "countries" => array(1, 2));';

	saved_but_not_written_test_same(array(array('ok' => false, 'id' => 7, 'error' => 'The countries of the market could not be saved. Please try again.'), array('UPDATE markets')),
		saved_but_not_written_test_run($save, '/^INSERT (IGNORE )?INTO market_countries/', $around . '$answer = pg_market_save($values, 7);'), 'the countries are refused');
	saved_but_not_written_test_same(array(array('ok' => true, 'id' => 7, 'error' => ''), array('UPDATE markets', 'INSERT INTO market_countries', 'DELETE FROM market_countries')),
		saved_but_not_written_test_run($save, '/^$/', $around . '$answer = pg_market_save($values, 7);'), 'and written');
	saved_but_not_written_test_same(array(array('ok' => false, 'error' => 'The market could not be deleted. Please try again.'), array()),
		saved_but_not_written_test_run(array('pg_market_delete'), '/^DELETE (FROM )?markets\b/', $around . '$answer = pg_market_delete(7);'), 'a market that stays keeps its countries');
}

function test_saved_but_not_written_bundle_keeps_its_contents()
{
	$around = '
		function pg_bundles_ready() { return true; }
		function pg_bundle_items_normalize($items, $id) { return $items; }
		function pg_bundle_items_problem() { return ""; }
		$answer = pg_bundle_items_save(3, array(array("product_id" => 4, "quantity" => 1), array("product_id" => 5, "quantity" => 2)));';

	saved_but_not_written_test_same(array('The bundle contents could not be saved.', array()), saved_but_not_written_test_run(array('pg_bundle_items_save'), '/^INSERT INTO product_bundle_items/', $around), 'refused');
	saved_but_not_written_test_same(array('', array('INSERT INTO product_bundle_items', 'DELETE FROM product_bundle_items')), saved_but_not_written_test_run(array('pg_bundle_items_save'), '/^$/', $around), 'and written');
	pg_assert_contains("\$result['bundle_refused']", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_product.php'), 'the product screen says so');
}

function test_saved_but_not_written_order_tax_number_is_told()
{
	$around = 'function pg_order_tax_ready() { return true; }
		function pg_order_tax_number_clean($text) { return $text; }
		function pg_order_tax_office_clean($text) { return $text; }
		$answer = pg_order_tax_write(3, array("tax_number" => "1234567890"));';

	saved_but_not_written_test_same(array(false, array()), saved_but_not_written_test_run(array('pg_order_tax_write'), '/^UPDATE orders/', $around), 'refused');
	saved_but_not_written_test_same(array(true, array('UPDATE orders')), saved_but_not_written_test_run(array('pg_order_tax_write'), '/^$/', $around), 'and written');

	require_once PG_FUNCTIONS_DIR . '/includes/fn/order_tax_edit.php';
	$save = pg_test_function_source('pg_order_tax_edit_save');
	pg_assert_contains('if (!pg_order_tax_write(', $save, 'the correction reads the answer');
	pg_assert_true(strpos($save, 'pg_order_tax_write(') < strpos($save, 'pg_audit('), 'before it is recorded as made');
}

function test_saved_but_not_written_settings_are_told()
{
	foreach (array('screen.php', 'fragment.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/' . $file);
		$before = strpos($source, '$pg_settings_refused_before = pg_db_refused();');
		$include = strpos($source, ".save.php');");
		$told = strpos($source, 'pg_settings_mark_refused($liveform, $pg_settings_refused_before)');

		pg_assert_true(($before !== false) && ($before < $include) && ($include < $told), $file . ' tells a refused write of a save module');
	}

	pg_assert_contains("!validate_time(trim((string) post_value('ecommerce_end_of_day_time')))", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php'), 'an end of day that is no time is not midnight');
}

function test_saved_but_not_written_attribute_is_all_or_nothing()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_product_attribute.php');
	$at = array();

	foreach (array('$refused_before = pg_db_refused();', 'START TRANSACTION', 'pg_product_attribute_settings_write(', '(pg_db_refused() === $refused_before) && db_q("COMMIT")', 'if (!$attribute_saved) {') as $part) {
		$at[] = strpos($source, $part);
	}

	$sorted = $at;
	sort($sorted);
	pg_assert_true(!in_array(false, $at, true) && ($at === $sorted), 'the options are written in one transaction that ends in a refusal or a save');
}

function test_saved_but_not_written_answer_stays_when_the_new_is_refused()
{
	$functions = array('pg_submitted_form_answer_rows', 'pg_submitted_form_answer_rows_delete', 'pg_submitted_form_save_value', 'pg_submitted_form_set_upload', 'pg_submitted_form_remove_upload');
	$around = '
		class form_stand_in { function get_field_value($id) { return array("a", "b"); } function assign_field_value() {} }
		function prepare_form_data_for_input($value, $type) { return $value; }
		function pg_record_files_owned() { return array(); }
		function pg_record_files_delete() { return array(); }
		function pg_record_old_file_keep() {}
		$field = array("id" => 5, "name" => "size", "type" => "check box", "wysiwyg" => 0);';

	saved_but_not_written_test_same(array('error', array()), saved_but_not_written_test_run($functions, '/^INSERT INTO form_data/', $around . '$answer = pg_submitted_form_set_upload(3, $field, 9);'), 'a refused file leaves the one there');
	saved_but_not_written_test_same(array(null, array('INSERT INTO form_data')), saved_but_not_written_test_run($functions, '/^$/', $around . '$answer = pg_submitted_form_save_value(new form_stand_in, 3, $field);'), 'two values are one statement');

	foreach (array('edit_submitted_form.php', 'includes/fn/record_edit.php', 'includes/fn/application_jurors.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, preg_match_all('/DELETE FROM form_data\s+WHERE\s+\(?form_id = (\?|\'")/', $source), $file . ' empties no answer before the new one is written');
		pg_assert_true((strpos($source, 'pg_submitted_form_answer_rows(') !== false) && (strpos($source, 'pg_submitted_form_answer_rows(') < strpos($source, 'pg_submitted_form_answer_rows_delete($replaced_rows)')), $file . ' takes the old rows away after it');
	}
}
