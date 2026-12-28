<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop's currency beside an amount of a flow: which values, counts and
 * fields are marked as money in the shop's own currency, the part that draws
 * the code beside the field, and what read_flow with ready says about a
 * setup that asks for an amount.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_ready_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_records_find.php');

// The keys of a list's entries that are marked as money.
function ws_flow_amount_test_money($list, $key = 'key')
{
	return array_values(array_map(function ($item) use ($key) {
		return (string) $item[$key];
	}, array_filter($list, function ($item) {
		return !empty($item['money']);
	})));
}

// The mark follows the field's own type: every money field of a record has
// it, a count, a day and a text have none, and an ERP document's amounts are
// in its own currency.
function test_ws_flow_amount_marks_what_a_record_gives()
{
	foreach (ws_flow_record_get_fields() as $kind => $info) {
		$money = ($kind === 'erp_invoice') ? array() : array_keys(array_filter($info['fields'], function ($field) {
			return $field[0] === 'money';
		}));

		pg_assert_same($money, ws_flow_amount_test_money(ws_flow_record_get_outputs($kind)), $kind . ': what a read box gives');
		pg_assert_same($money, ws_flow_amount_test_money(ws_step_records_find_form($kind)['where'], 'id'), $kind . ': what a find box compares');
	}

	pg_assert_true(in_array('total', ws_flow_amount_test_money(ws_flow_record_get_outputs('order')), true));
	pg_assert_same('number', array_column(ws_flow_record_get_outputs('order'), 'type', 'key')['total'], 'compared as a number as before');
}

// The quick setup's "Only when" carries the mark for every start that reads
// a record with an amount.
function test_ws_flow_amount_marks_only_when()
{
	$catalogue = ws_flow_quick_test_catalogue(array('currency' => 'USD'));
	$starts = 0;

	pg_assert_same('USD', $catalogue['currency']);

	foreach ($catalogue['starts'] as $key => $start) {
		$expected = empty($start['read']) ? array() : array_map(function ($name) {
			return 'record.' . $name;
		}, ws_flow_amount_test_money(ws_flow_record_get_outputs($start['read']['record'])));

		pg_assert_same($expected, ws_flow_amount_test_money($start['fields']), $key);
		$starts += $expected ? 1 : 0;
	}

	pg_assert_true($starts > 1, 'more than one start reads an amount');
	pg_assert_same('', ws_flow_quick_test_catalogue()['currency'], 'a site with no shop names none');
}

// A record's field of a condition and of a change: the shop's amounts only.
function test_ws_flow_amount_marks_the_fields_of_a_kind()
{
	$fields = array('price' => array('kind' => 'money'), 'name' => array('kind' => 'text'), 'stock' => array('kind' => 'int'));
	$kinds = ws_flow_shop_money(array(
		'product'     => array('label' => 'Product', 'fields' => $fields),
		'erp_invoice' => array('label' => 'Invoice', 'fields' => array('total' => array('kind' => 'money'))),
		'order'       => array('label' => 'Order', 'fields' => array('total' => array('kind' => 'money'), 'amount' => array('kind' => 'money'))),
	));

	pg_assert_same(array('kind' => 'money', 'money' => true), $kinds['product']['fields']['price']);
	pg_assert_same($fields['name'], $kinds['product']['fields']['name']);
	pg_assert_same($fields['stock'], $kinds['product']['fields']['stock']);
	pg_assert_true(empty($kinds['erp_invoice']['fields']['total']['money']), 'a document has its own currency');
	pg_assert_true(!empty($kinds['order']['fields']['total']['money']));
	pg_assert_true(empty($kinds['order']['fields']['amount']['money']), 'a refund is in the order\'s currency');
}

// The ask names the currency; the line for an assistant stands with a setup
// that asks for an amount and with no other.
function test_ws_flow_amount_told_with_a_setup()
{
	$entries = ws_flow_ready_test_entries(array('currency' => 'USD'));
	$by_key = ws_flow_ready_test_by_key($entries);
	$with = array();

	foreach ($entries as $entry) {
		if (isset(ws_flow_ready_ai_entry($entry, '')['amount'])) {
			$with[] = $entry['key'];
		}
	}

	sort($with);
	pg_assert_same(array('approve_order', 'big_order'), $with);
	pg_assert_contains('USD', $by_key['big_order']['asks'][0]);
	pg_assert_contains('USD', ws_flow_ready_ai_entry($by_key['big_order'], '')['amount']);
	pg_assert_true(!isset(ws_flow_ready_test_by_key(ws_flow_ready_test_entries())['big_order']['amount_in'])
		|| (ws_flow_ready_test_by_key(ws_flow_ready_test_entries())['big_order']['amount_in'] === ''), 'no shop, no currency');
}

// The line: the unit typed, the rates, and what is done without one.
function test_ws_flow_amount_line_for_an_assistant()
{
	$shop = array('USD' => array('rate' => '1'), 'TRY' => array('rate' => '51.604'), 'EUR' => array('rate' => '0.9'), 'GBP' => array('rate' => ''));
	$line = ws_flow_ready_amount_told('USD', $shop);

	pg_assert_contains('1250.50', $line);
	pg_assert_contains('whole units', $line);
	pg_assert_contains('1 USD = TRY 51.604, EUR 0.9', $line);
	pg_assert_contains('both amounts and the rate', $line);
	pg_assert_false(strpos($line, 'GBP') !== false, 'a currency without a rate is not told one');
	pg_assert_contains('ask', $line);
	pg_assert_true(strlen($line) < 480, 'short: ' . strlen($line));

	$one = ws_flow_ready_amount_told('USD', array('USD' => array('rate' => '1')));
	pg_assert_contains('USD', $one);
	pg_assert_false(strpos($one, '1 USD =') !== false, 'a shop with one currency has no rate to tell');
	pg_assert_contains('ask', $one);

	$yen = ws_flow_ready_amount_told('JPY', array('JPY' => array('rate' => '1'), 'USD' => array('rate' => '0.0064')));
	pg_assert_contains('1250', $yen);
	pg_assert_false(strpos($yen, '1250.') !== false, 'a currency without decimals is typed without them');

	pg_assert_contains('1250.500', ws_flow_ready_amount_told('KWD', array('KWD' => array('rate' => '1'))), 'three decimals');

	$many = array('USD' => array('rate' => '1'));

	foreach (range('A', 'Z') as $letter) {
		$many['X' . $letter . 'X'] = array('rate' => '2');
	}

	pg_assert_same(WS_CHANGE_CURRENCIES_TOLD, substr_count(ws_flow_ready_amount_told('USD', $many), 'X '), 'no longer a list than a change is told');
}

// The part that draws it: the code beside the field and read with it, one
// time, and nothing without a code.
function test_ws_flow_amount_currency_beside()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_same(1, preg_match('/^    function currencyBeside\(.*?^    }$/ms', $source, $found), 'one part draws it');
	pg_assert_contains('currencyBeside: currencyBeside', $source);
	pg_assert_contains('currencyBeside(', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_quick.js'), 'the quick setup draws with it');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$script = <<<'JS'
var uid = 0;
function Node(tag, cls, text) { this.tag = tag; this.className = cls || ''; this.textContent = text || ''; this.children = []; this.parentNode = null; this.attrs = {}; this.id = ''; }
Node.prototype.appendChild = function (c) { if (c.parentNode) { c.parentNode.children.splice(c.parentNode.children.indexOf(c), 1); } c.parentNode = this; this.children.push(c); return c; };
Node.prototype.replaceChild = function (a, b) { this.children[this.children.indexOf(b)] = a; a.parentNode = this; b.parentNode = null; return b; };
Node.prototype.setAttribute = function (k, v) { this.attrs[k] = v; };
Node.prototype.getAttribute = function (k) { return (k in this.attrs) ? this.attrs[k] : null; };
function el(tag, cls, text) { return new Node(tag, cls, text); }
JS;
	$script .= "\n" . $found[0] . "\n" . <<<'JS'
var row = el('div'), input = el('input', 'pg-input'), last = el('button');
row.appendChild(input); row.appendChild(last);
input.setAttribute('aria-describedby', 'help');
var made = currencyBeside(input, 'USD');
var lone = el('input'), bare = el('input'), none = currencyBeside(bare, '');
var free = currencyBeside(lone, 'EUR');
process.stdout.write(JSON.stringify([row.children[0] === made, row.children[1] === last, made.children[0] === input, made.children[1].textContent,
	input.attrs['aria-describedby'] === 'help ' + made.children[1].id, made.children[1].id !== '', none === bare, free.children[1].textContent, made.className]));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgmoney') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));
	pg_assert_same(array(true, true, true, 'USD', true, true, true, 'EUR', 'input-group input-group-sm'), json_decode(implode("\n", $out), true));
}

// Every place of the canvas that takes an amount goes through it, and the
// config names the shop's currency.
function test_ws_flow_amount_places_of_the_canvas()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	foreach (array('conditionCompare', 'whereValueField', 'changeValues') as $name) {
		pg_assert_same(1, preg_match('/^    function ' . $name . '\(.*?^    }$/ms', $source, $found), $name);
		pg_assert_contains('shopMoney(', $found[0], $name);
	}

	pg_assert_contains("'currency' => pg_shop_currency_code()", pg_test_function_source('ws_flow_js_config'));
	pg_assert_contains("'currency' => pg_shop_currency_code()", pg_test_function_source('ws_flow_quick_fill'));
}
