<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the doors other than Edit Shipping Method that give a method
 * another name: the list's quick edit, the Site API and the Workspace's
 * change. Each says the form's sentence when orders used the method, asks
 * the database about them only when the name changes, and saves in every
 * case.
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

/**
 * Runs $body in a PHP process of its own on method 7, "UPS Ground", whose
 * use by an order is $used. $said answers 'text', the sentence.
 *
 * @param bool   $used
 * @param string $body returns the answer
 * @return array|null answer, asked (questions about its orders), saved
 */
function shipping_rename_doors_run($used, $body)
{
	return pg_test_php_run('$used = ' . var_export($used, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$asked = 0;
$saved = 0;
$noted = null;
$row = array('id' => '7', 'name' => 'UPS Ground', 'description' => '');
class run_result { public $num_rows = 0; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity() {}
function pg_announce() {}
function pg_stock_web_places_changed() {}
function db_item($sql) { return $GLOBALS['row']; }
function db_q($sql, $parameters = array()) {
	if (strpos($sql, 'ship_tos') !== false) {
		$GLOBALS['asked']++;
		$result = new run_result();
		$result->num_rows = $GLOBALS['used'] ? 1 : 0;
		return $result;
	}
	$GLOBALS['saved']++;
	return true;
}
function api_row($sql) { return $GLOBALS['row']; }
function api_answer_warnings($add = null) { $GLOBALS['noted'] = $add; }
function api_dry_run_stop() {}
function pg_shipping_method_save() { $GLOBALS['saved']++; return 7; }
function ws_change_log() {}
function ws_change_types() { return array('shipping_method' => array('label' => 'Shipping Method')); }
function ws_change_record_name() { return 'x'; }

// The functions of a file by name, without the rest of it.
function run_take($file, $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . $file));
	foreach ($names as $name) {
		$start = strpos($source, 'function ' . $name . '(');
		eval(substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start));
	}
}
PHP
		. "\n" . 'require PG_FUNCTIONS_DIR . "/includes/fn/shipping_method_rename.php";' . "\n"
		. '$answer = (function () use ($row) { ' . $body . ' })();' . "\n"
		. 'echo json_encode(array("answer" => $answer, "asked" => $asked, "saved" => $saved, "text" => pg_shipping_method_rename_text()));');
}

/**
 * The three cases of one door: the name as it is, another name with orders,
 * another name without.
 *
 * @param string $door
 * @param string $body  $to is the name sent; returns what the door says
 * @param int    $saves how many writes a changed name makes
 * @param int    $kept  how many the same name makes
 */
function shipping_rename_doors_check($door, $body, $saves, $kept)
{
	foreach (array(array('UPS Ground', true, 0), array('New Carrier', true, 1), array('New Carrier', false, 1)) as $case) {
		$run = shipping_rename_doors_run($case[1], '$to = ' . var_export($case[0], true) . '; ' . $body);

		if ($run === null) {
			return;
		}

		$name = $door . ', ' . $case[0] . ', ' . ($case[1] ? 'orders' : 'no order');
		pg_assert_same('', (string) ($run['error'] ?? ''), $name . ': it runs');
		pg_assert_same($case[2], $run['asked'] ?? null, $name . ': the questions asked');
		pg_assert_same(($case[2] && $case[1]) ? $run['text'] : '', $run['answer'] ?? null, $name . ': what it says');
		pg_assert_same($case[2] ? $saves : $kept, $run['saved'] ?? null, $name . ': the save goes through');
	}
}

function test_shipping_rename_quick_edit()
{
	shipping_rename_doors_check('quick edit', '
		run_take("/includes/fn/shipping_method_list_edit.php", array("pg_shipping_method_quick_update", "pg_shipping_method_quick_column_names"));
		function pg_shipping_method_list_sql($id) { return ""; }
		function pg_shipping_method_list_zones($id) { return array(); }
		function pg_shipping_method_list_cells() { return array(); }
		function pg_shipping_method_quick_ready() { return array(); }
		function pg_shipping_method_quick_value($method, $field) { return ""; }
		function pg_shipping_method_quick_saved($cells, $field) { return array("ok" => true); }
		function pg_shipping_method_quick_change($method, $field, $value, $ready) { return array("ok" => true, "columns" => array("name" => $value)); }
		$answer = pg_shipping_method_quick_update(7, "name", $to, 1, array());
		return $answer["ok"] ? html_entity_decode($answer["notice_html"] ?? "", ENT_QUOTES) : "refused";', 1, 0);
}

function test_shipping_rename_api()
{
	shipping_rename_doors_check('API', '
		run_take("/includes/api/resources/store.php", array("api_store_shipping_methods_update", "api_store_shipping_method_load_or_fail"));
		function api_store_shipping_method_write_prepare($params, $row) { return array("id" => 7, "columns" => array("name" => $params["name"])); }
		function api_store_shipping_method_write_commit($prepared) { return pg_shipping_method_save(); }
		function api_store_shipping_method_answer($id) {}
		api_store_shipping_methods_update(array("id" => 7, "name" => $to));
		return is_array($GLOBALS["noted"]) ? implode("|", $GLOBALS["noted"]) : "no list";', 1, 1);
}

function test_shipping_rename_workspace_write()
{
	shipping_rename_doors_check('Workspace write', '
		run_take("/includes/workspace/ai_store_setting_kinds.php", array("ws_ai_setting_write", "ws_ai_setting_renamed", "ws_ai_setting_save", "ws_ai_setting_pages_old"));
		run_take("/includes/workspace/change_said.php", array("ws_change_said_kinds"));
		function ws_ai_setting_prepare($type, $record, $values, $user_id) {
			return array("error" => "", "value" => array("id" => 7, "columns" => $values, "zone_ids" => array(), "dates" => array()));
		}
		$done = ws_ai_setting_write(array("id" => 1), "shipping_method", "update", $row, array("name" => $to));
		return $done["ok"] ? $done["notice"] : "refused";', 1, 1);
}

function test_shipping_rename_waiting_card()
{
	shipping_rename_doors_check('card', '
		run_take("/includes/workspace/ai_store_setting_kinds.php", array("ws_ai_setting_renamed"));
		return ws_ai_setting_renamed("shipping_method", 7, "UPS Ground", array("name" => $to));', 0, 0);

	$run = shipping_rename_doors_run(true, '
		run_take("/includes/workspace/ai_store_setting_kinds.php", array("ws_ai_setting_renamed"));
		return array(ws_ai_setting_renamed("shipping_method", 7, "UPS Ground", array("code" => "x")), ws_ai_setting_renamed("shipping_zone", 7, "A", array("name" => "B")));');

	if ($run !== null) {
		pg_assert_same(array('', ''), $run['answer'] ?? $run, 'no name in the change, or another kind');
		pg_assert_same(0, $run['asked'] ?? null, 'and nothing is asked');
	}

	$changes = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	pg_assert_contains("} elseif (\$sees && \$pending && (\$action === 'update') && ((\$renamed = ws_ai_setting_renamed(", str_replace("\r\n", "\n", $changes), 'the card says it before it is applied, to who may read it');
}

function test_shipping_rename_api_declares_warnings()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store.php');

	pg_assert_same('string[]', api_store_shipping_method_updated_schema()['warnings']);
	pg_assert_false(isset(api_store_shipping_method_schema()['warnings']), 'a read and a create carry no list');

	foreach (api_schema() as $route) {
		if ($route['id'] === 'store.shipping_methods.update') {
			pg_assert_same('StoreShippingMethodUpdated', $route['returns']);
			pg_assert_contains('warnings', $route['description'], 'the connector tool says it');
		}
	}

	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_shipping_methods.php');
	pg_assert_false(strpos($list, 'has_orders') !== false, 'the list never asks while it is drawn');
}
