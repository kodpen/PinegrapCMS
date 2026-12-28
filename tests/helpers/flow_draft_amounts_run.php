<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/workspace/flow_draft_amounts.php and a flow draft's card
 * (ws_flow_draft_change_entry()) over a shop in US dollars, with a few kinds
 * of record and no database, for tests/workspace_flow_draft_amounts_test.php.
 * The functions of change_currency.php and change_currency_draft.php run as
 * they are; the shop's currencies, tables and lists are stand-ins.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('WS_FLOW_DRAFT_CARD_PROBLEMS', 3);

$ask = (array) json_decode((string) base64_decode((string) ($argv[1] ?? '')), true);

function pg_shop_currency_code() { return 'USD'; }
function pg_order_currency_code($code) { return preg_match('/^[A-Z]{3}$/', strtoupper(trim((string) $code))) ? strtoupper(trim((string) $code)) : ''; }
function pg_order_amount_currency($order, $base) { return $order['charged_currency'] ?? $base; }
function ws_money_out($minor) { return '$' . number_format($minor / 100, 2); }
function ws_order_money_out($order, $minor) { return array('EUR' => '€', 'TRY' => '₺')[$order['charged_currency']] . number_format($minor / 100, 2); }
function lang($text) { $vars = is_array($text) ? (array) ($text['vars'] ?? array()) : array(); $text = is_array($text) ? $text['string'] : $text;
	foreach ($vars as $at => $var) { $text = str_replace('{var:' . ($at + 1) . '}', $var, $text); }
	return $text; }
function ws_change_fields_for($kind, $action) { return $kind['fields']; }
function ws_change_record($type, $id) { return ($type === 'erp_invoice') ? array('id' => $id, 'currency' => 'EUR') : array('id' => $id); }
function ws_wtable_columns($table_id) { return array(5 => array('name' => 'Price', 'type' => 'money', 'options' => array('currency' => 'EUR')), 6 => array('name' => 'Code', 'type' => 'number', 'options' => array())); }
function ws_scheduled_metrics() { return array('sales_today' => array('kind' => 'money'), 'orders_today' => array('kind' => 'count')); }
function ws_scheduled_record_types() { return ws_change_types(); }
function ws_flow_record_get_fields() { return array('order' => array('fields' => array('total' => array('money', 'total', 'Total'), 'email' => array('text', 'email', 'E-mail')))); }
function ws_calc_decimal_comma() { return false; }
function ws_calc_number($text) { return is_numeric($text) ? (float) $text : null; }

function ws_change_types()
{
	$money = array('money', 0, 'Unit price', 'price');

	return array(
		'product'     => array('fields' => array('name' => array('text', 255, 'Name', 'name'), 'price' => $money, 'variants' => array('variants', 0, 'Variants', ''))),
		'contact'     => array('asks_yes' => array('opt_in'), 'fields' => array('opt_in' => array('bool', 0, 'Opt-In Status', 'opt_in'))),
		'erp_invoice' => array('fields' => array('amount' => $money)),
		'table_row'   => array('fields' => array('cells' => array('answers', 0, 'Cells', ''))),
	);
}

function run_load($file, $names)
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}$/ms', $code, $match);
		eval($match[0]);
	}
}

run_load('changes.php', array('ws_change_money_decimal'));
run_load('flow_values.php', array('ws_flow_typed_number', 'ws_flow_derived_number'));
run_load('flow_conditions.php', array('ws_flow_condition_money'));
run_load('ai_ws_kinds.php', array('ws_ai_wk_cell_sent', 'ws_ai_wk_cells_by_id'));
run_load('flow_draft.php', array('ws_flow_draft_change_entry'));

function ws_flow_kinds() { return array(); }
function ws_flow_box_names($nodes, $kinds = null) { return array_column($nodes, 'label', 'id'); }
function ws_flow_graph_normalize($graph) { return $graph; }
function ws_flow_draft_outline($viewer, $graph, $patch = null) { return array('lines' => array(array('name' => 'start', 'label' => 'Starts', 'text' => 'By hand'), array('name' => 'box_a', 'label' => 'Change a record', 'text' => 'A')), 'problems' => array('Pick one.')); }
function ws_flow_draft_sees($viewer, $row, $draft, $need = 'edit') { return true; }
function ws_can_schedule($viewer) { return true; }

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft_amounts.php');

$out = array();

foreach ((array) ($ask['graphs'] ?? array()) as $name => $one) {
	$out['rows'][$name] = array_column(ws_flow_draft_amount_rows(array('nodes' => $one['nodes']), $one['touched'] ?? null, $one['converted'] ?? ''), 'to', 'label');
}

foreach ((array) ($ask['reasons'] ?? array()) as $pair) {
	$out['converted'][] = ws_flow_draft_converted($pair[0], $pair[1]);
}

if (isset($ask['draft'])) {
	$out['entry'] = ws_flow_draft_change_entry(array('id' => 1, 'role' => 1), array('id' => 9, 'requested_by' => 1, 'decided_by' => 0, 'decided_at' => 0, 'status' => 'pending', 'error' => '', 'snapshot' => json_encode($ask['draft'])), array(), true);
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
