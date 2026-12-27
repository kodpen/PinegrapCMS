<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency of the amounts a proposed change sets
 * (includes/workspace/change_currency.php): where every kind of change holds
 * one, what a person's words name, the conversion, what the card says and
 * what a shop with one currency meets. The shop is US dollars with Turkish
 * lira at 51.604 and euros at 0.9.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function change_currency_test_shop()
{
	return array(
		'USD' => array('name' => 'US Dollar', 'symbol' => '$', 'rate' => '1'),
		'TRY' => array('name' => 'Turkish Lira', 'symbol' => '₺', 'rate' => '51.604'),
		'EUR' => array('name' => 'Euro', 'symbol' => '€', 'rate' => '0.9'),
	);
}

/**
 * What a child process answers: the module over a shop, a catalogue and
 * rights written out (tests/helpers/change_currency_run.php).
 */
function change_currency_test_run($ask)
{
	$said = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_currency_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1');
	$read = json_decode((string) $said, true);

	pg_assert_true(is_array($read), 'the run answers: ' . substr((string) $said, 0, 400));

	return (array) $read;
}

/** Every kind a whole site has: a sort of value nobody looked at fails. */
function test_change_currency_every_kind()
{
	$kinds = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' 2>/dev/null'), true);
	$told = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' guides 2>/dev/null'), true)['told'] ?? array();
	pg_assert_true(is_array($kinds) && (count($kinds) > 90) && (count($told) > 90), 'the whole catalogue is read');

	// Sorts whose value never is an amount. A new sort goes here or into
	// ws_change_currency_sorts() with its walk.
	$none = array('text', 'long', 'bool', 'int', 'decimal', 'enum', 'role', 'ids', 'date', 'datetime', 'email', 'code', 'country', 'keywords', 'words', 'texts',
		'images', 'image_alts', 'options', 'address', 'page_address', 'zones', 'stock_places', 'shelves', 'bundle_items', 'sale_values', 'axes', 'parcels',
		'record_files', 'page_picture', 'page_pictures', 'file_picture', 'form_fields', 'task_items', 'task_ticks', 'task_refs');
	$with = array();

	foreach ($kinds as $type => $kind) {
		foreach ($kind['fields'] + $kind['own'] as $name => $field) {
			$holds = ws_change_currency_holds($type, $name, $field);

			if ($holds) {
				$with[$type][] = $name;
			}

			pg_assert_true($holds || in_array($field[0], $none, true) || in_array($field[0], array('lines', 'objects', 'answers'), true), $type . '.' . $name . ' (' . $field[0] . '): does it hold an amount?');
		}

		// What the model is told in minor units is known here.
		if (preg_match('/minor units|in hundredths/', (string) ($told[$type] ?? ''))) {
			pg_assert_true(isset($with[$type]), $type . ' is told an amount and has none in ws_change_currency_holds()');
		}
	}

	ksort($with);
	pg_assert_same(array('erp_account', 'erp_invoice', 'erp_quote', 'gift_card', 'offer', 'order', 'product', 'product_new', 'return', 'shipping_method', 'shipping_zone', 'table_row', 'task', 'variant_set'), array_keys($with), 'the kinds with an amount');
	pg_assert_same(array('conditions', 'actions'), $with['offer'], 'an offer\'s are in its conditions and results');
	pg_assert_true(in_array('base_rates', $with['shipping_method'], true), 'and a shipping method\'s in its tiers too');
}

function test_change_currency_named()
{
	$shop = change_currency_test_shop();
	$first = function ($text) use ($shop) {
		$figure = ws_change_currency_named($text, $shop)['figures'][0] ?? null;

		return $figure ? implode('/', $figure['codes']) . ' ' . implode(',', $figure['minors']) : '';
	};

	foreach (array(
		'100 TL üzeri siparişlerde kargoyu ücretsiz yap' => 'TRY 10000',
		'500 lira üzeri alışverişe 50 lira indirim'      => 'TRY 50000',
		'Sepeti 1.000 lirayı geçenlere'                  => 'TRY 100000,100',
		'750 liraya çıkaran'                             => 'TRY 75000',
		'300 liralık hediye çeki'                        => 'TRY 30000',
		'₺100 ve üzeri'                                  => 'TRY 10000',
		'fiyatı 50 try yap'                              => 'TRY 5000',
		'5 bin TL'                                       => 'TRY 500000',
		'1.250,50 TL'                                    => 'TRY 125050',
		'orders over 100 euros'                          => 'EUR 10000',
		'$20 off'                                        => 'USD 2000',
		'100 European clients'                           => '',
		'try to set the price to 50'                     => '',
		'Kupa boyu 30, stok 5'                           => '',
	) as $text => $expected) {
		pg_assert_same($expected, $first($text), $text);
	}

	pg_assert_same(array(array('TRY')), ws_change_currency_named('evet, liradan çevir', $shop)['codes'], 'a currency without a figure');
	pg_assert_same(array(), ws_change_currency_named('evet', $shop)['codes'], 'none');

	// A sign two currencies of the shop share is no other currency's.
	$dollars = array('AUD' => array('name' => 'Australian Dollar', 'symbol' => '$', 'rate' => '1'), 'USD' => array('name' => 'US Dollar', 'symbol' => '$', 'rate' => '0.65'));
	pg_assert_true(in_array('AUD', ws_change_currency_named('$50', $dollars)['figures'][0]['codes'], true), 'the shop\'s own is one of them');
}

function test_change_currency_unsaid()
{
	$shop = change_currency_test_shop();
	$amount = function ($minor, $said = '', $own = 'USD') {
		return array('minor' => $minor, 'own' => $own, 'said' => $said, 'converts' => $own === 'USD', 'field' => 'amount');
	};
	$ask = function ($amounts, $request, $before = array()) use ($shop) {
		return ws_change_currency_unsaid($amounts, $request, function () use ($before) {
			return $before;
		}, $shop);
	};

	pg_assert_contains('"100 TL"', $ask(array($amount(10000)), '100 TL üzeri siparişlerde kargo ücretsiz'), 'the same figure in dollars is refused');
	pg_assert_contains('"100 TL"', $ask(array($amount(10000, 'USD')), '100 TL üzeri'), 'also when the call says it is dollars');
	pg_assert_same('', $ask(array($amount(10000, 'TRY')), '100 TL üzeri'), 'given with its currency it stands');
	pg_assert_contains('TRY', $ask(array($amount(194)), '100 TL üzeri'), 'converted by the model without a word it is asked for');
	pg_assert_contains('"5 dolar"', $ask(array($amount(50000, 'TRY'), $amount(500, 'TRY')), '500 TL üzerine 5 dolar indirim'), 'each figure by its own currency');
	pg_assert_same('', $ask(array($amount(50000, 'TRY'), $amount(500)), '500 TL üzerine 5 dolar indirim'), 'and both right');

	// Never asked about where the person is in the shop's own.
	pg_assert_same('', $ask(array($amount(5000)), 'fiyatı 50 dolar yap'), 'dollars are dollars');
	pg_assert_same('', $ask(array($amount(5000)), 'fiyatı 50 yap'), 'a bare figure is the shop\'s');
	pg_assert_same('', $ask(array($amount(10000)), '100 TL değil 100 dolar'), 'both named: the shop\'s stands');

	// The line before counts where this one names none.
	pg_assert_contains('TRY', $ask(array($amount(10000)), 'evet', array('100 TL üzeri kargo ücretsiz')), 'yes to lira');
	pg_assert_same('', $ask(array($amount(10000)), 'dolar olsun', array('100 TL üzeri kargo ücretsiz')), 'the answer settles it');
	pg_assert_same('', $ask(array($amount(10000, 'USD')), 'evet', array('100 TL üzeri kargo ücretsiz')), 'said out loud it stands');

	// Money of a document: asked for, not converted.
	pg_assert_same('', $ask(array($amount(1000, '', 'EUR')), '10 euro iade et'), 'a refund in the order\'s currency');
	pg_assert_contains('never converted', $ask(array($amount(10000, '', 'EUR')), '100 TL iade et'), 'in another it is asked');

	pg_assert_same('', ws_change_currency_unsaid(array($amount(10000)), '100 TL', function () {
		pg_assert_true(false, 'nothing is read');
	}, array('USD' => $shop['USD'])), 'a shop with one currency');
}

function test_change_currency_converts()
{
	$done = change_currency_test_run(array('do' => 'apply', 'changes' => array(
		array('type' => 'gift_card', 'action' => 'create', 'fields' => array('amount' => 30000), 'currency' => 'TRY'),
		array('type' => 'offer', 'action' => 'create', 'fields' => array('conditions' => array(array('type' => 'subtotal', 'amount' => 50000)), 'actions' => '[{"type":"discount_order","amount":500},{"type":"discount_shipping","percentage":100}]'), 'currency' => array('conditions' => 'TRY')),
		array('type' => 'shipping_method', 'action' => 'create', 'fields' => array('base_rates' => array('0: 5160', '75000: 0'), 'item_rate' => '5160'), 'currency' => 'try'),
		array('type' => 'variant_set', 'action' => 'create', 'fields' => array('variants' => array(array('name' => 'A', 'price' => 51604, 'compare_at_price' => 103208)), 'price_rules' => array(array('attribute' => 'Size', 'mode' => 'adjust', 'options' => array(array('option' => 'M', 'amount' => -5160))))), 'currency' => 'TRY'),
		array('type' => 'gift_card', 'action' => 'create', 'fields' => array('amount' => 30000), 'currency' => 'USD'),
		array('type' => 'gift_card', 'action' => 'create', 'fields' => array('amount' => 30000), 'currency' => 'JPY'),
		array('type' => 'gift_card', 'action' => 'create', 'fields' => array('amount' => 10), 'currency' => 'TRY'),
		array('type' => 'order', 'action' => 'refund', 'fields' => array('amount' => 10000), 'currency' => 'TRY', 'record' => array('id' => 5, 'charged_currency' => 'EUR')),
		array('type' => 'erp_quote', 'action' => 'create', 'fields' => array('currency' => 'TRY', 'lines' => array(array('unit_price' => 10000))), 'currency' => 'TRY'),
		array('type' => 'erp_quote', 'action' => 'create', 'fields' => array('lines' => array(array('unit_price_exact' => '100.5'))), 'currency' => 'TRY'),
	)))['applied'];

	pg_assert_same(581, $done[0]['fields']['amount'], '300 TL is 5.81 dollars');
	pg_assert_same('₺300.00 = $5.81 (1 USD = 51.604 TRY)', $done[0]['words'], 'the card says both and the rate');
	pg_assert_same(969, $done[1]['fields']['conditions'][0]['amount'], 'an offer\'s condition');
	pg_assert_contains('"amount":500', $done[1]['fields']['actions'], 'the other field is left as it is');
	pg_assert_same(array('0: 100', '1453: 0'), $done[2]['fields']['base_rates'], 'both sides of a tier');
	pg_assert_same(100, $done[2]['fields']['item_rate'], 'beside a plain amount');
	pg_assert_same(array(1000, 2000), array($done[3]['fields']['variants'][0]['price'], $done[3]['fields']['variants'][0]['compare_at_price']), 'a variant\'s prices');
	pg_assert_same(-100, $done[3]['fields']['price_rules'][0]['options'][0]['amount'], 'and what a rule takes off');
	pg_assert_same(array(30000, ''), array($done[4]['fields']['amount'], $done[4]['words']), 'the shop\'s own is not touched');
	pg_assert_contains('no exchange rate for JPY', $done[5]['error'], 'a currency without a rate');
	pg_assert_contains('less than the smallest', $done[6]['error'], 'nothing becomes free');
	pg_assert_contains('kept in EUR', $done[7]['error'], 'a refund is asked for in the order\'s');
	pg_assert_same('', $done[8]['error'], 'a quote written in lira takes lira');
	pg_assert_contains('kept in USD', $done[9]['error'], 'one in dollars does not');
}

function test_change_currency_amounts_read()
{
	$run = change_currency_test_run(array('do' => 'refuse', 'request' => '100 TL üzeri siparişte kargo ücretsiz, fiyat 400 lira', 'sets' => array(
		'offer'  => array(array('type' => 'offer', 'action' => 'create', 'fields' => array('conditions' => array(array('type' => 'subtotal', 'amount' => 10000))))),
		'right'  => array(array('type' => 'offer', 'action' => 'create', 'currency' => 'TRY', 'fields' => array('conditions' => array(array('type' => 'subtotal', 'amount' => 10000))))),
		'chain'  => array(array('chain' => array(array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => 40000))))),
		'bulk'   => array(array('type' => 'product', 'action' => 'bulk', 'bulk' => array('field' => 'price', 'operation' => 'set', 'value' => 40000))),
		'rows'   => array(array('type' => 'product', 'action' => 'bulk', 'bulk' => array('action' => 'create', 'rows' => '[{"name":"A","price":40000}]'))),
		'raise'  => array(array('type' => 'product', 'action' => 'bulk', 'bulk' => array('field' => 'price', 'operation' => 'percent', 'value' => 10))),
		'words'  => array(array('type' => 'offer', 'action' => 'update', 'id' => 2, 'fields' => array('description' => 'x'))),
	)))['refused'];

	foreach (array('offer', 'chain', 'bulk', 'rows') as $name) {
		pg_assert_contains('the person wrote', $run[$name], $name);
	}

	foreach (array('right', 'raise', 'words') as $name) {
		pg_assert_same('', $run[$name], $name);
	}
}

function test_change_currency_bulk_converts()
{
	$bulk = change_currency_test_run(array('do' => 'bulk', 'bulks' => array(
		array('type' => 'product', 'action' => 'update', 'field' => 'price', 'operation' => 'set', 'value' => '51604', 'currency' => 'TRY'),
		array('type' => 'product', 'action' => 'create', 'rows' => array(array('name' => 'A', 'price' => 51604), array('name' => 'B', 'price' => 103208)), 'currency' => 'TRY'),
		array('type' => 'product', 'action' => 'update', 'field' => 'price', 'operation' => 'values', 'values' => '{"7":51604}', 'currency' => 'TRY'),
		array('type' => 'product', 'action' => 'update', 'field' => 'price', 'operation' => 'percent', 'value' => '10', 'currency' => 'TRY'),
	)))['bulks'];

	pg_assert_same(1000, $bulk[0]['bulk']['value'], 'one value for all');
	pg_assert_same(array(1000, 2000), array_column($bulk[1]['bulk']['rows'], 'price'), 'new records');
	pg_assert_same(1000, $bulk[2]['bulk']['values']['7'], 'a value for each');
	pg_assert_same('10', $bulk[3]['bulk']['value'], 'a percentage is no amount');
	pg_assert_same(1, count($bulk[0]['named']), 'told on the card');
}

function test_change_currency_text()
{
	$offer = function ($text, $amount = 194) {
		return array(array('name' => 'conditions', 'from' => null, 'to' => array(array('type' => 'subtotal', 'amount' => $amount))), array('name' => 'description', 'from' => null, 'to' => $text));
	};
	$said = change_currency_test_run(array('do' => 'text', 'lists' => array(
		$offer('₺100 ve üzeri siparişlerde kargo ücretsiz!'),
		$offer('Free shipping on orders of $1.94 or more'),
		$offer('Kargo ücretsiz'),
		array(array('name' => 'description', 'from' => 'a', 'to' => '₺100 ve üzeri')),
	)))['texts'];

	pg_assert_contains('$1.94', $said[0], 'the message is sent back with the card\'s amount');
	pg_assert_same(array('', '', ''), array_slice($said, 1), 'the shop\'s currency, no sum, or no amount in the change');
}

function test_change_currency_one()
{
	$one = change_currency_test_run(array('do' => 'told', 'one' => true));
	pg_assert_same(array('', array()), array($one['guide'], $one['params']), 'a shop with one currency is told nothing');

	$many = change_currency_test_run(array('do' => 'told'));
	pg_assert_contains('1 USD = TRY 51.604, EUR 0.9', $many['guide'], 'the shop\'s own, the others and their rates');
	pg_assert_true(isset($many['params']['currency']), 'and the parameter');
	pg_assert_same('', $many['none'], 'not where no kind told holds an amount');
	pg_assert_true(strlen($many['guide']) < 800, 'short');
}

function test_change_currency_wired()
{
	$input = pg_test_function_source('ws_changes_input');
	pg_assert_contains('ws_change_currency_apply($type, $action, $record, $fields', $input, 'every change is converted in the one place that checks it');
	pg_assert_contains('ws_change_currency_text_refusal($type, $list)', $input, 'and its message held against it');
	pg_assert_contains('ws_change_currency_bulk($bulk)', pg_test_function_source('ws_bulk_input'), 'a bulk change too');

	foreach (array('ws_ai_propose_change', 'ws_ai_propose_chain', 'ws_ai_propose_bulk') as $door) {
		pg_assert_contains('ws_change_currency_refusal($row,', pg_test_function_source($door), $door . ' holds the call against the person\'s words');
	}

	pg_assert_contains('ws_change_currency_answer_refusal($row,', pg_test_function_source('ws_api_claude_fields_named'), 'and so does Claude\'s answer');
	pg_assert_contains('ws_change_currency_rows($fields)', pg_test_function_source('ws_changes_map'), 'the card tells it');
	pg_assert_contains('ws_change_currency_rows($list)', pg_test_function_source('ws_change_card_told'), 'and the model reads the same row');
}
