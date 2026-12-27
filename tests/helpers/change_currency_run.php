<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/workspace/change_currency.php over a shop in US dollars with
 * lira and euros (or with dollars alone), a catalogue of a few kinds and no
 * database, for tests/workspace_change_currency_test.php. The module's own
 * functions run as they are; the shop's rate table is the stand-in.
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

$ask = (array) json_decode((string) base64_decode((string) ($argv[1] ?? '')), true);
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php'));
// The shop's currencies are written out below.
$source = preg_replace('/^function ws_change_currencies\(.*?^}$/ms', '', $source, 1);

function ws_change_currencies()
{
	global $ask;

	$shop = array(
		'USD' => array('name' => 'US Dollar', 'symbol' => '$', 'rate' => '1'),
		'TRY' => array('name' => 'Turkish Lira', 'symbol' => '₺', 'rate' => '51.604'),
		'EUR' => array('name' => 'Euro', 'symbol' => '€', 'rate' => '0.9'),
	);

	return empty($ask['one']) ? $shop : array_slice($shop, 0, 1, true);
}

function ws_change_money_decimal($value) { return is_float($value) || (is_string($value) && (strpbrk($value, '.,') !== false)); }
function pg_shop_currency_code() { return 'USD'; }
function pg_number_separators() { return array('decimal' => '.', 'thousands' => ','); }
function pg_shop_money_step() { return 1; }
function pg_round_to_step($minor, $step) { return $minor; }
function pg_order_currency_code($code) { return preg_match('/^[A-Z]{3}$/', strtoupper(trim((string) $code))) ? strtoupper(trim((string) $code)) : ''; }
function pg_order_amount_currency($order, $base) { return $order['charged_currency'] ?? $base; }
function ws_money_out($minor) { return '$' . number_format($minor / 100, 2); }
function ws_order_money_out($order, $minor) { return ws_change_currencies()[$order['charged_currency']]['symbol'] . number_format($minor / 100, 2); }
function ws_ai_viewer($id) { return null; }
function ws_talk_person_words($text) { return $text; }
function lang($text) { $vars = is_array($text) ? (array) ($text['vars'] ?? array()) : array(); $text = is_array($text) ? $text['string'] : $text;
	foreach ($vars as $at => $var) { $text = str_replace('{var:' . ($at + 1) . '}', $var, $text); }
	return $text; }
function ws_change_record($type, $id) { return array('id' => $id); }
function ws_change_field($kind, $name) { return $kind['fields'][$name] ?? null; }
function ws_change_fields_for($kind, $action) { return $kind['fields']; }

function ws_change_types()
{
	$money = array('money', 0, 'Amount', '');
	$text = array('text', 255, 'Text', '');

	return array(
		'product'         => array('fields' => array('name' => $text, 'price' => $money)),
		'gift_card'       => array('fields' => array('amount' => $money, 'notes' => $text)),
		'offer'           => array('fields' => array('description' => $text, 'conditions' => array('objects', 0, '', ''), 'actions' => array('objects', 0, '', ''))),
		'shipping_method' => array('fields' => array('base_rates' => array('lines', 0, '', ''), 'item_rate' => $money, 'description' => $text)),
		'variant_set'     => array('fields' => array('variants' => array('variants', 0, '', ''), 'price_rules' => array('price_rules', 0, '', ''))),
		'order'           => array('fields' => array('amount' => $money)),
		'erp_quote'       => array('fields' => array('currency' => array('code', 3, '', 'currency'), 'lines' => array('erp_lines', 0, '', ''))),
		'contact'         => array('fields' => array('first_name' => $text)),
	);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');", '', $source);
eval(substr($source, 5));

$out = array();

switch ($ask['do'] ?? '') {
	case 'apply':
		foreach ($ask['changes'] as $change) {
			$done = ws_change_currency_apply($change['type'], $change['action'], $change['record'] ?? null, $change['fields'], $change['currency']);
			$out['applied'][] = $done + array('words' => ws_change_currency_words($done['named']));
		}
		break;

	case 'refuse':
		foreach ($ask['sets'] as $name => $changes) {
			$out['refused'][$name] = ws_change_currency_refusal(array('requested_by' => 0), $ask['request'], $changes);
		}
		break;

	case 'bulk':
		$out['bulks'] = array_map('ws_change_currency_bulk', $ask['bulks']);
		break;

	case 'text':
		foreach ($ask['lists'] as $list) {
			$out['texts'][] = ws_change_currency_text_refusal('offer', $list);
		}
		break;

	case 'told':
		$out = array('guide' => ws_change_currency_guide(array('product')), 'params' => ws_change_currency_params(), 'none' => ws_change_currency_guide(array('contact')));
		break;
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
