<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency of an amount in a flow and in a scheduled action an
 * assistant drafts (includes/workspace/change_currency_draft.php): a sum the
 * person named in another currency is converted by the site or refused, in
 * the unit each box keeps it in. Run in a child process over a shop in US
 * dollars (tests/helpers/change_currency_run.php); nothing reads a database
 * and no model is called.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function draft_currency_test_run($ask)
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_currency_run.php') . ' ' . base64_encode(json_encode($ask)) . ' 2>&1');
	$read = json_decode($out, true);
	pg_assert_true(is_array($read), 'the run answers: ' . substr($out, 0, 300));

	return (array) $read;
}

// A box that goes on when today's sales are above a figure.
function draft_currency_test_sales($value, $id = 'check')
{
	return array('id' => $id, 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'metric', 'metric' => 'sales_today', 'op' => 'gt', 'value' => $value)));
}

function draft_currency_test_scheduled($value, $currency = null)
{
	return array('name' => 'x', 'when' => array('type' => 'at'), 'conditions' => array(array('type' => 'metric', 'metric' => 'sales_today', 'op' => 'gt', 'value' => $value) + (($currency === null) ? array() : array('currency' => $currency))), 'action' => array('type' => 'post'));
}

function test_draft_currency_flow_refuses_another_currency()
{
	$run = draft_currency_test_run(array('do' => 'flow', 'request' => 'Günlük satış 100 TL yi geçerse bana haber ver', 'args' => array('name' => 'x', 'boxes' => array(draft_currency_test_sales('100')))));
	pg_assert_same(null, $run['draft'], 'no draft with 100 dollars for 100 lira');
	pg_assert_contains('"100 TL"', $run['answer']['error'] ?? '', 'the model is told what the person wrote');
	pg_assert_contains('box id', $run['answer']['error'] ?? '', 'and how to say the currency of a box');
}

function test_draft_currency_scheduled_refuses_another_currency()
{
	$run = draft_currency_test_run(array('do' => 'scheduled', 'request' => 'Her akşam satış 100 TL üzerindeyse yaz', 'draft' => draft_currency_test_scheduled(100)));
	pg_assert_same(null, $run['draft'], 'no draft with 100 dollars for 100 lira');
	pg_assert_contains('"100 TL"', $run['told'], 'the model is told what the person wrote');
}

function test_draft_currency_flow_converts()
{
	$boxes = array(
		draft_currency_test_sales('100'),
		draft_currency_test_sales('5', 'orders'),
		array('id' => 'read', 'kind' => 'record_get', 'settings' => array('record' => 'order')),
		array('id' => 'total', 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'value', 'ref' => '{{node.read.total}}', 'op' => 'gt', 'value' => '100'))),
		array('id' => 'mail', 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'value', 'ref' => '{{node.read.email}}', 'op' => 'eq', 'value' => '100'))),
		array('id' => 'price', 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'record', 'record' => 'product', 'id' => 3, 'field' => 'price', 'op' => 'lt', 'value' => 10000))),
		array('id' => 'find', 'kind' => 'records_find', 'settings' => array('record' => 'order', 'where' => '[{"column":"total","op":"gt","value":"100"},{"column":"email","op":"eq","value":"100"}]')),
		array('id' => 'bills', 'kind' => 'records_find', 'settings' => array('record' => 'erp_invoice', 'where' => array(array('column' => 'total', 'op' => 'gt', 'value' => '100')))),
		array('id' => 'set', 'kind' => 'change', 'settings' => array('record' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => 10000, 'name' => '100'))),
		array('id' => 'ref', 'kind' => 'change', 'settings' => array('record' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => '{{node.read.total}}'))),
	);
	$boxes[1]['settings']['rule']['metric'] = 'orders_today';
	$run = draft_currency_test_run(array('do' => 'flow', 'request' => '100 TL üzerinde haber ver', 'args' => array('name' => 'x', 'currency' => 'TL', 'reason' => 'Tells you.', 'boxes' => $boxes)));
	pg_assert_same(true, $run['answer']['ok'] ?? $run['answer'], 'drafted');
	$config = array_column($run['draft']['data']['graph']['nodes'], 'config', 'id');

	pg_assert_same('1.94', $config['check']['rule']['value'], 'a count in money, in whole units');
	pg_assert_same('5', $config['orders']['rule']['value'], 'a count of orders is no amount');
	pg_assert_same('1.94', $config['total']['rule']['value'], 'a total a box read');
	pg_assert_same('100', $config['mail']['rule']['value'], 'another value a box read');
	pg_assert_same(194, $config['price']['rule']['value'], 'a record\'s price, in minor units');
	pg_assert_same('[{"column":"total","op":"gt","value":"1.94"},{"column":"email","op":"eq","value":"100"}]', $config['find']['where'], 'a condition on the records found');
	pg_assert_same('100', $config['bills']['where'][0]['value'], 'an invoice is in its own currency');
	pg_assert_same(array('price' => 194, 'name' => '100'), $config['set']['fields'], 'a price a box sets');
	pg_assert_same('{{node.read.total}}', $config['ref']['fields']['price'], 'a value of the run');
	pg_assert_same(array('Converted: ₺100.00 = $1.94 (1 USD = 51.604 TRY). Tells you.'), $run['draft']['notes'], 'the card says both, once');
	pg_assert_contains('₺100.00 = $1.94', $run['answer']['note'], 'and the model is told');
}

function test_draft_currency_flow_changed()
{
	$ask = array('do' => 'flow', 'request' => 'sınırı 100 TL yap', 'graph' => array('nodes' => array(
		array('id' => 'find', 'kind' => 'records_find', 'config' => array('record' => 'order', 'where' => '')),
		array('id' => 'old', 'kind' => 'condition', 'config' => array('rule' => array('type' => 'metric', 'metric' => 'sales_today', 'op' => 'gt', 'value' => '100'))),
	)), 'args' => array('flow_id' => 4, 'changes' => array(array('op' => 'set', 'id' => 'find', 'settings' => array('where' => '[{"column":"total","op":"gt","value":"100"}]')))));
	$run = draft_currency_test_run($ask);
	pg_assert_contains('find: the person wrote "100 TL"', $run['answer']['error'] ?? '', 'the kind and the record are the flow\'s');

	$ask['args']['currency'] = '{"find":"TRY"}';
	$run = draft_currency_test_run($ask);
	pg_assert_contains('"value":"1.94"', $run['draft']['patch'][0]['settings']['where'] ?? '', 'the change is kept converted');
	pg_assert_contains('Converted: ₺100.00', $run['draft']['notes'][0] ?? '', 'and said');

	// What the changes do not touch is the person's own.
	$ask['args'] = array('flow_id' => 4, 'changes' => array(array('op' => 'set', 'id' => 'old', 'label' => 'Limit')));
	pg_assert_same(true, draft_currency_test_run($ask)['answer']['ok'] ?? false, 'an amount already there is not asked about');
}

function test_draft_currency_flow_table_cells()
{
	$ask = array('do' => 'flow', 'request' => '100 TL olan satırı ekle', 'args' => array('boxes' => array(array('id' => 'row', 'kind' => 'row_add', 'settings' => array('table_id' => 2, 'cells' => '{"5":10000,"6":10000}')))));
	pg_assert_contains('never converted: ask the person how much it is in EUR', draft_currency_test_run($ask)['answer']['error'] ?? '', 'a cell is in its column\'s currency');

	$ask['args']['currency'] = 'TRY';
	pg_assert_contains('kept in EUR', draft_currency_test_run($ask)['answer']['error'] ?? '', 'and stays so when the call says another');
	unset($ask['args']['currency']);

	$ask['args']['boxes'][0] = array('id' => 'row', 'kind' => 'rows_get', 'settings' => array('table_id' => 2, 'where' => '[{"column":5,"op":"gt","value":"10000"}]'));
	pg_assert_contains('never converted', draft_currency_test_run($ask)['answer']['error'] ?? '', 'a condition on the rows as well');

	$ask['request'] = '100 euro olan satırları oku';
	pg_assert_same(true, draft_currency_test_run($ask)['answer']['ok'] ?? false, 'in the column\'s own it stands');

	$ask['request'] = '100 TL';
	$ask['args']['boxes'][0]['settings']['where'] = '[{"column":6,"op":"gt","value":"10000"}]';
	pg_assert_same(true, draft_currency_test_run($ask)['answer']['ok'] ?? false, 'a number is no amount');
}

function test_draft_currency_flow_answered()
{
	$box = draft_currency_test_sales('100');
	$change = array('type' => 'flow', 'action' => 'draft', 'data' => array('nodes' => array(array('id' => 'check', 'kind' => 'condition', 'config' => $box['settings']))));
	$run = draft_currency_test_run(array('do' => 'answered', 'request' => 'satış 100 TL yi geçerse', 'change' => $change));
	pg_assert_contains('"100 TL"', $run['refused'], 'Claude\'s answer is held too');

	$run = draft_currency_test_run(array('do' => 'answered', 'request' => 'satış 100 TL yi geçerse', 'change' => $change + array('currency' => 'TRY')));
	pg_assert_same('', $run['refused'], 'with its currency it stands');
	pg_assert_same('1.94', $run['made']['row']['snapshot']['data']['graph']['nodes'][0]['config']['rule']['value'], 'and is converted');

	$run = draft_currency_test_run(array('do' => 'answered', 'request' => 'x', 'change' => $change + array('currency' => 'JPY')));
	pg_assert_contains('no exchange rate for JPY', $run['made']['error'], 'a currency without a rate');
}

function test_draft_currency_scheduled_converts()
{
	$run = draft_currency_test_run(array('do' => 'scheduled', 'request' => 'Her akşam satış 100 TL üzerindeyse yaz', 'draft' => draft_currency_test_scheduled(100, 'TRY')));
	pg_assert_same(194, $run['draft']['data']['rules'][1]['value'] ?? null, 'converted, in minor units');
	pg_assert_same(array('Converted: ₺100.00 = $1.94 (1 USD = 51.604 TRY).'), $run['draft']['notes'], 'the card says both');
	pg_assert_contains('$1.94', $run['told'], 'and the model is told');
	pg_assert_contains('"currency":"CODE"', $run['asked'], 'the drafting call is offered the currency');

	$run = draft_currency_test_run(array('do' => 'scheduled', 'request' => 'satış 100 TL üzerindeyse yaz', 'sentence' => 'Post when sales are above 1.94', 'draft' => draft_currency_test_scheduled(1.94)));
	pg_assert_same(null, $run['draft'], 'converted by the model without a word it is refused');
	pg_assert_contains('Call propose_scheduled_action again', $run['told'], 'with what to do');

	$run = draft_currency_test_run(array('do' => 'scheduled', 'request' => 'x', 'draft' => draft_currency_test_scheduled(100, 'JPY')));
	pg_assert_contains('no exchange rate for JPY', $run['told'], 'a currency without a rate');
}

function test_draft_currency_own_and_one()
{
	foreach (array('Satış 100 doları geçerse', 'Satış 100 ü geçerse') as $request) {
		pg_assert_true(!empty(draft_currency_test_run(array('do' => 'flow', 'request' => $request, 'args' => array('boxes' => array(draft_currency_test_sales('100')))))['draft']), 'a flow: ' . $request);
		pg_assert_same(10000, draft_currency_test_run(array('do' => 'scheduled', 'request' => $request, 'draft' => draft_currency_test_scheduled(100)))['draft']['data']['rules'][1]['value'] ?? null, 'scheduled: ' . $request);
	}

	$one = draft_currency_test_run(array('do' => 'flow', 'one' => true, 'request' => '100 TL', 'args' => array('boxes' => array(draft_currency_test_sales('100')))));
	pg_assert_same('100', $one['draft']['data']['graph']['nodes'][0]['config']['rule']['value'] ?? null, 'a shop with one currency is asked nothing');
	$one = draft_currency_test_run(array('do' => 'scheduled', 'one' => true, 'request' => '100 TL', 'draft' => draft_currency_test_scheduled(100)));
	pg_assert_same(10000, $one['draft']['data']['rules'][1]['value'] ?? null, 'nor for a scheduled action');
	pg_assert_true(strpos($one['asked'], 'currency') === false, 'and told nothing');
}

/** A hundredth of the sum in a box of a drafted flow, one currency or more. */
function test_draft_currency_hundredth()
{
	foreach (array(true, false) as $one) {
		$ask = function ($price) use ($one) {
			return draft_currency_test_run(array('do' => 'flow', 'one' => $one, 'request' => 'Her sabah fiyatı 31 dolar yap', 'args' => array('boxes' => array(array('id' => 'set', 'kind' => 'change', 'settings' => array('record' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => $price)))))));
		};
		pg_assert_contains('send 3100', $ask(31)['answer']['error'] ?? '');
		pg_assert_same(3100, $ask(3100)['draft']['data']['graph']['nodes'][0]['config']['fields']['price'] ?? null);
	}

	// A code the call was not offered is left alone in a shop with one.
	$run = draft_currency_test_run(array('do' => 'flow', 'one' => true, 'request' => 'x', 'args' => array('currency' => 'TRY', 'boxes' => array(draft_currency_test_sales('100')))));
	pg_assert_same('100', $run['draft']['data']['graph']['nodes'][0]['config']['rule']['value'] ?? null);
}

/** "400 TL" in a flow of a shop in dollars: a price in hundredths, a condition in whole units. */
function test_draft_currency_hundredth_units()
{
	$price = function ($value, $id = 'set') {
		return array('id' => $id, 'kind' => 'change', 'settings' => array('record' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => $value)));
	};
	$ask = function ($request, $boxes, $currency = 'TRY') {
		$run = draft_currency_test_run(array('do' => 'flow', 'request' => $request, 'args' => array('currency' => $currency, 'boxes' => $boxes)));

		return isset($run['answer']['error']) ? $run['answer']['error'] : array_column($run['draft']['data']['graph']['nodes'], 'config', 'id');
	};
	$morning = 'PG-TEST-MUG ürününün fiyatını 5 Ocak 2027 sabah 9\'da 400 TL yapan bir akış hazırla.';

	foreach (array(400, '400') as $value) {
		pg_assert_contains('send 40000', (string) json_encode($ask($morning, array($price($value)))), 'the value to send is named');
	}

	pg_assert_contains('40000', (string) json_encode($ask($morning, array($price(400)), '')), 'without the currency too');
	pg_assert_same(775, $ask($morning, array($price(40000)))['set']['fields']['price'] ?? null, 'the right one is converted');

	$over = 'Sipariş toplamı 5.000 TL yi geçerse fiyatı 400 TL yap';
	pg_assert_contains('set.price', (string) json_encode($ask($over, array(draft_currency_test_sales('5000'), $price(400)))));
	$made = $ask($over, array(draft_currency_test_sales('5000'), $price(40000)));
	pg_assert_same(array('96.89', 775), array($made['check']['rule']['value'] ?? null, $made['set']['fields']['price'] ?? null), 'a condition in whole units passes');
	pg_assert_same(1400, $ask('fiyatı 14 dolar yap', array($price(1400)), '')['set']['fields']['price'] ?? null);

	// A sum another box holds rightly says nothing for this one.
	pg_assert_contains('send 40000', (string) json_encode($ask('Satış 400 TL yi geçerse fiyatı 400 TL yap', array(draft_currency_test_sales('400'), $price(400)))));
	pg_assert_contains('send 40000', (string) json_encode($ask('Sabah 400 TL yap, akşam 400 TL yap', array($price(40000), $price(400, 'evening')))));

	// A setting in whole units is told in them.
	$told = (string) json_encode($ask('Satış 400 TL yi geçerse yaz', array(draft_currency_test_sales('4'))));
	pg_assert_contains('whole units: send 400.', $told);
	pg_assert_true(strpos($told, '40000') === false);
}

function draft_currency_test_price($value, $id = 'set')
{
	return array('id' => $id, 'kind' => 'change', 'settings' => array('record' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => $value)));
}

// The boxes' settings by id, or why nothing was drafted.
function draft_currency_test_boxes($request, $boxes, $currency = 'TRY', $one = false)
{
	$run = draft_currency_test_run(array('do' => 'flow', 'one' => $one, 'request' => $request, 'args' => array('currency' => $currency, 'boxes' => $boxes)));

	return isset($run['answer']['error']) ? array('error' => $run['answer']['error'], 'draft' => $run['draft']) : array_column($run['draft']['data']['graph']['nodes'], 'config', 'id');
}

/** One sum in a condition and in a price: each refusal names both units, and only the right pair is drafted. */
function test_draft_currency_hundredfold_beside_a_price()
{
	$request = 'Bir siparişin toplamı 400 TL\'yi geçerse PG-TEST-MUG ürününün fiyatını 400 TL yapan bir akış hazırla.';
	$first = draft_currency_test_boxes($request, array(draft_currency_test_sales('400'), draft_currency_test_price('400')));
	pg_assert_contains('set.price: the person wrote "400 TL"', $first['error'] ?? '');
	pg_assert_contains('This field takes a whole number of hundredths, in every currency: send 40000.', $first['error'] ?? '');
	pg_assert_contains('check takes whole units: 400 there is "400 TL".', $first['error'] ?? '', 'the condition keeps its figure');

	$second = draft_currency_test_boxes($request, array(draft_currency_test_sales('40000'), draft_currency_test_price('40000')));
	pg_assert_contains('check: the person wrote "400 TL", and this call sets a hundred times it.', $second['error'] ?? '');
	pg_assert_contains('This setting takes whole units: send 400.', $second['error'] ?? '');
	pg_assert_contains('set.price takes hundredths: 40000 there is "400 TL".', $second['error'] ?? '', 'the price keeps its figure');
	pg_assert_same(null, $second['draft'], 'no card is made');

	$right = draft_currency_test_boxes($request, array(draft_currency_test_sales('400'), draft_currency_test_price('40000')));
	pg_assert_same(array('7.75', 775), array($right['check']['rule']['value'] ?? null, $right['set']['fields']['price'] ?? null), 'the issue\'s right values');

	// A wrong figure beside it is told its unit alone.
	$both = draft_currency_test_boxes($request, array(draft_currency_test_price('400'), draft_currency_test_sales('40000')));
	pg_assert_contains('check takes whole units.', $both['error'] ?? '');

	// Without the currency the units are told as well.
	$bare = draft_currency_test_boxes($request, array(draft_currency_test_sales('400'), draft_currency_test_price('400')), '');
	pg_assert_contains('set.price takes hundredths.', $bare['error'] ?? '');
	$bare = draft_currency_test_boxes($request, array(draft_currency_test_sales('40000')), '');
	pg_assert_contains('In whole units "400 TL" is 400.', $bare['error'] ?? '');
}

/** Every setting in whole units, in a shop with one currency too. */
function test_draft_currency_hundredfold_doors()
{
	$read = array('id' => 'read', 'kind' => 'record_get', 'settings' => array('record' => 'order'));
	$boxes = function ($value) use ($read) {
		return array(
			'count' => array(draft_currency_test_sales($value)),
			'value' => array($read, array('id' => 'total', 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'value', 'ref' => '{{node.read.total}}', 'op' => 'gt', 'value' => $value)))),
			'find'  => array(array('id' => 'find', 'kind' => 'records_find', 'settings' => array('record' => 'order', 'where' => '[{"column":"total","op":"gt","value":"' . $value . '"}]'))),
		);
	};

	foreach (array(true, false) as $one) {
		foreach ($boxes('40000') as $name => $sent) {
			pg_assert_contains('whole units: send 400.', draft_currency_test_boxes('400 dolar üzerinde haber ver', $sent, '', $one)['error'] ?? '', $name);
		}

		foreach ($boxes('400') as $name => $sent) {
			pg_assert_true(!isset(draft_currency_test_boxes('400 dolar üzerinde haber ver', $sent, '', $one)['error']), $name . ': the right one');
		}

		$run = draft_currency_test_run(array('do' => 'scheduled', 'one' => $one, 'request' => 'Satış 400 dolar üzerindeyse yaz', 'draft' => draft_currency_test_scheduled(40000)));
		pg_assert_same(null, $run['draft'], 'a scheduled action');
		pg_assert_contains('a hundred times it', $run['told']);
		pg_assert_contains('Call propose_scheduled_action again', $run['told']);
	}

	// A record's own price in a condition is in hundredths, a hundredth of it is refused in them.
	$rule = function ($value) {
		return array(array('id' => 'price', 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'record', 'record' => 'product', 'id' => 3, 'field' => 'price', 'op' => 'lt', 'value' => $value))));
	};
	pg_assert_contains('send 40000', draft_currency_test_boxes('fiyat 400 dolar altındaysa yaz', $rule('400'), '')['error'] ?? '');
	pg_assert_true(!isset(draft_currency_test_boxes('fiyat 400 dolar altındaysa yaz', $rule('40000'), '')['error']));

	// Claude's answer and a flow's job come through the same check.
	$change = array('type' => 'flow', 'action' => 'draft', 'currency' => 'TRY', 'data' => array('nodes' => array(array('id' => 'check', 'kind' => 'condition', 'config' => draft_currency_test_sales('40000')['settings']))));
	pg_assert_contains('send 400.', draft_currency_test_run(array('do' => 'answered', 'request' => 'satış 400 TL yi geçerse', 'change' => $change))['refused']);
}

/** A sum the site would convert a second time makes no first, wrong card. */
function test_draft_currency_converted_twice()
{
	$request = 'Bir siparişin toplamı 1.000 TL\'yi geçerse PG-TEST-MUG ürününün fiyatını 600 TL yapan bir akış hazırla.';
	$wrong = draft_currency_test_boxes($request, array(draft_currency_test_sales('19.38'), draft_currency_test_price('60000')));
	pg_assert_contains('check: the person wrote "1.000 TL"', $wrong['error'] ?? '');
	pg_assert_contains('whole units: send 1000.', $wrong['error'] ?? '');
	pg_assert_same(null, $wrong['draft'] ?? null);

	$price = draft_currency_test_boxes($request, array(draft_currency_test_sales('1000'), draft_currency_test_price('1163')));
	pg_assert_contains('send 60000.', $price['error'] ?? '');

	$right = draft_currency_test_boxes($request, array(draft_currency_test_sales('1000'), draft_currency_test_price('60000')));
	pg_assert_same(array('19.38', 1163), array($right['check']['rule']['value'] ?? null, $right['set']['fields']['price'] ?? null));
}
