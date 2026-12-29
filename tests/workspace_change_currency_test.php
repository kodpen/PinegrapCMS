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
	$none = array('text', 'long', 'bool', 'int', 'decimal', 'enum', 'role', 'ids', 'date', 'datetime', 'email', 'code', 'country', 'keywords', 'words', 'texts', 'content',
		'images', 'image_alts', 'options', 'address', 'page_address', 'zones', 'stock_places', 'shelves', 'bundle_items', 'sale_values', 'axes', 'parcels',
		'record_files', 'page_picture', 'page_pictures', 'file_picture', 'form_fields', 'task_items', 'task_ticks', 'task_refs', 'keeper_rhythm', 'keeper_cost');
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

/**
 * A hundredth of the sum a person wrote, in a shop with one currency and in
 * one with three: refused with the value to send, and nothing else is.
 */
function test_change_currency_hundredth()
{
	$many = change_currency_test_shop();
	$one = array('USD' => $many['USD']);
	$ask = function ($request, $minors, $shop, $said = '', $own = 'USD') {
		$amounts = array_map(function ($minor) use ($said, $own) {
			return array('minor' => $minor, 'own' => $own, 'said' => $said, 'converts' => $own === 'USD', 'field' => 'price');
		}, (array) $minors);

		return ws_change_currency_unsaid($amounts, $request, function () {
			return array();
		}, $shop);
	};

	$said = $ask('PG-TEST-MUG ürününün fiyatını 400 TL yap.', 400, $many, 'TRY');
	pg_assert_contains('"400 TL"', $said, 'the words of the person');
	pg_assert_contains('send 40000', $said, 'and the value to send');
	pg_assert_same('', $ask('PG-TEST-MUG ürününün fiyatını 400 TL yap.', 40000, $many, 'TRY'), 'the right one passes');
	pg_assert_contains('"400 TL" is 40000', $ask('fiyatını 400 TL yap', 400, $many), 'told with the currency that is missing');

	foreach (array('one' => $one, 'many' => $many) as $name => $shop) {
		// The sum, the wrong amount, the right one.
		foreach (array(
			array('<#product:206> ürününün fiyatını 31,00 dolar yap.', 31, 3100),
			array('<#product:206> ürününün fiyatını 31 dolar yap.', 31, 3100),
			array('Set the price of <#product:206> to $31.00.', 31, 3100),
			array('$1,250.50 olsun', 1251, 0),
			array('5 bin dolar', 5000, 500000),
			array('<#product:4> fiyatını 400 dolar yap', 400, 40000),
			array('4 ürünün fiyatını 400 dolar yap', 400, 40000),
			array('4 Ocak için fiyat 400 dolar', 400, 40000),
			array('PG-4 fiyatını 400 dolar yap', 400, 40000),
			array('fiyatı 100 dolar yap', 100, 10000),
			// No currency named: the shop's own.
			array('fiyatı 31 yap', 31, 3100),
			array('PG-TEST-MUG fiyatını 31,50 yap', 0, 3150),
			array('<#product:206> ürününün fiyatını lütfen 31 olarak güncelle', 31, 3100),
			array('fiyatı 40\'tan 31\'e düşür', 31, 3100),
			array('Make the price 31', 31, 3100),
			array('Set the price of the blue mug PG-7 to 31, please', 31, 3100),
			array('Change the price from 40 to 31', 31, 3100),
			array("Name: Mug\nPrice: 31\nStock: 400", 31, 3100),
			array('fiyat 1.000 olsun', 1000, 100000),
			array('stok 400, fiyat 31', 31, 3100),
		) as $case) {
			if ($case[1] && $case[2]) {
				pg_assert_contains('send ' . $case[2], $ask($case[0], $case[1], $shop), $name . ': ' . $case[0]);
			}

			pg_assert_same('', $ask($case[0], $case[2], $shop), $name . ': ' . $case[2] . ' beside ' . $case[0]);
		}

		// Rightful amounts, whose hundredfold may stand in the line.
		foreach (array(
			array('fiyatı 4 dolar yap', 400),
			array('fiyatı 0,31 dolar yap', 31),
			array('Set the price to $0.31', 31),
			array('fiyatı 31 sent yap', 31),
			array('fiyatı 400 dolar değil 4 dolar yap', 400),
			array('400 dolarlık ürünü 4 yap', 400),
			array('400 dolarlık ürünü 4e indir', 400),
			array('400 dolar değil dört dolar', 400),
			array('400 dolar değil, fiyatı dört yap', 400),
			array('Not $400, make it four dollars', 400),
			array('1.000 dolar', 100),
			array('400 adet kupanın fiyatını 4 yap', 400),
			array('400 adet kupa ekle, fiyatı dosyadaki gibi', 400),
			array('Stoğu 400 yap, fiyatı kayıttaki gibi kalsın', 400),
			array('fiyatı aynı kalsın stoğu 400 yap', 400),
			array('fiyatı 400 olan ürünleri tablodaki fiyata çek', 400),
			array('Add 400 mugs at the price in the file', 400),
			array('set the price of 400 mugs as in the file', 400),
			array('PG-400 ürününün fiyatını kayıttaki gibi yap', 400),
			array('<#product:400> fiyatını dosyadaki gibi yap', 400),
			array('400 numaralı ürünün fiyatını dosyadan al', 400),
			array('fiyatı %10 indir', 10),
			array('400 dolarlık ürünün yüzde 1 i kadar indirim', 400),
			array('400 dolarlık üründe %99 indirim', 400),
			array('10 % cheaper than $40', 3600),
			array('100 adet kupa toplam 400 dolar, birim fiyatını yaz', 400),
			array('evet', 400),
			array('', 400),
		) as $case) {
			pg_assert_same('', $ask($case[0], $case[1], $shop), $name . ': ' . $case[1] . ' beside ' . $case[0]);
		}

		// The person's sum is set by another amount of the call: the small
		// one is a figure of the record sent along.
		pg_assert_same('', $ask('limiti 400 dolar yap', array(40000, 400), $shop), $name . ': beside the right one');
	}

	// A shop with one currency is asked nothing about another.
	pg_assert_same('', $ask('fiyatı 400 TL yap', 40000, $one));
	pg_assert_same('', $ask('fiyatı 400 TL yap', 400, $one));

	// A figure in another currency that the model turned into the shop's.
	pg_assert_same('', $ask('fiyatı 400 TL yap, dolar olarak', 400, $many, 'USD'));

	// A box of a drafted flow has its own unit.
	$box = ws_change_currency_unsaid(array(array('minor' => 400, 'own' => 'USD', 'said' => '', 'converts' => true, 'field' => 'check', 'whole' => true, 'mend' => ' Box words.')), 'satış 400 doları geçerse', function () {
		return array();
	}, $one);
	pg_assert_contains('whole units: send 400.', $box);
	pg_assert_true(strpos($box, 'send 40000') === false, 'a setting in whole units takes no hundredths');
}

/** Amounts are hundredths in a currency without decimals and in one of three. */
function test_change_currency_hundredth_other_decimals()
{
	foreach (array('JPY' => array('Japanese Yen', '¥', array('fiyatı 5000 JPY yap', '¥5,000', 'fiyatı 5000 yap'), 5000, 500000), 'KWD' => array('Kuwaiti Dinar', 'KD', array('fiyatı 31.000 KWD yap', '31 KWD', 'fiyatı 31 yap'), 31, 3100)) as $code => $case) {
		$shop = array($code => array('name' => $case[0], 'symbol' => $case[1], 'rate' => '1'));

		foreach (array($shop, $shop + change_currency_test_shop()) as $currencies) {
			foreach ($case[2] as $request) {
				$ask = function ($minor) use ($code, $request, $currencies) {
					return ws_change_currency_unsaid(array(array('minor' => $minor, 'own' => $code, 'said' => '', 'converts' => true, 'field' => 'price')), $request, function () {
						return array();
					}, $currencies);
				};
				pg_assert_contains((string) $case[4], $ask($case[3]), $request);
				pg_assert_same('', $ask($case[4]), $request);
			}
		}
	}
}

/**
 * A hundred times the sum a person wrote, where a setting takes whole units:
 * refused with the value to send, and nothing else is.
 */
function test_change_currency_hundredfold()
{
	$many = change_currency_test_shop();
	$one = array('USD' => $many['USD']);
	$ask = function ($request, $units, $shop, $said = '', $whole = true) {
		$amounts = array_map(function ($unit) use ($said, $whole) {
			return array('minor' => (int) round($unit * ($whole ? 100 : 1)), 'own' => 'USD', 'said' => $said, 'converts' => true, 'field' => 'check', 'box' => 'check', 'whole' => $whole);
		}, (array) $units);

		return ws_change_currency_unsaid($amounts, $request, function () {
			return array();
		}, $shop);
	};

	pg_assert_contains('"400 TL", and this call sets a hundred times it. This setting takes whole units: send 400.', $ask('toplam 400 TL yi geçerse', 40000, $many, 'TRY'));

	foreach (array('one' => $one, 'many' => $many) as $name => $shop) {
		// The words, the wrong figure, the right one.
		foreach (array(
			array('toplam 400 doları geçerse', 40000, 400),
			array('when the total passes $7.50', 750, 7.5),
			array('toplam 5.000 doları geçerse', 500000, 5000),
			array('toplam 5 bin doları geçerse', 500000, 5000),
			array('tutar 400 olsun', 40000, 400),
			array('toplam 4 doları ve 400 doları geçerse', 40000, 400),
			array('4 kupa alan ve 400 doları geçen', 40000, 400),
		) as $case) {
			pg_assert_contains('send ' . $case[2] . '.', $ask($case[0], $case[1], $shop), $name . ': ' . $case[0]);
			pg_assert_same('', $ask($case[0], $case[2], $shop), $name . ': ' . $case[2] . ' beside ' . $case[0]);
		}

		foreach (array(
			// Both sums are the person's.
			array('fiyatı 400 dolar, toplam 40.000 doları geçerse', 40000),
			array('fiyatı 400 dolar, toplam 40000 i geçerse', 40000),
			array('fiyatı 400 dolar, toplam 40 bin doları geçerse', 40000),
			array('fiyatı 400 dolar, ciro 40 bin i geçerse', 40000),
			array('fiyatı 4 dolar, toplam 400 doları geçerse', 400),
			// A hundred of them.
			array('400 dolarlık kupadan 100 adet satılırsa', 40000),
			array('satış 400 doların 100 katını geçerse', 40000),
			array('satış 400 doların yüz katını geçerse', 40000),
			array('when sales pass 100 times $400', 40000),
			array('when a hundred orders of $400 are in', 40000),
			// A tenth of five thousand, which is no hundred times five.
			array('toplam 5.000 doların %10 unu geçerse', 500),
			// No sum of the line.
			array('toplam dünkü satışı geçerse', 40000),
			array('stok 400 altına inerse ve satış yüksekse', 40000),
			array('', 40000),
		) as $case) {
			pg_assert_same('', $ask($case[0], $case[1], $shop), $name . ': ' . $case[1] . ' beside ' . $case[0]);
		}

		// The person's sum stands in the same box.
		pg_assert_same('', $ask('400 dolar', array(400, 40000), $shop), $name . ': beside the right one');
		// A setting in hundredths has its own right value here.
		pg_assert_same('', $ask('fiyatı 400 dolar yap', 40000, $shop, '', false), $name);
	}

	// Another currency than the figure's.
	pg_assert_same('', $ask('400 TL', 40000, $many, 'EUR'));
	pg_assert_same('', $ask('400 TL', 40000, $one));
}

/** Whole units in a currency without decimals and in one of three. */
function test_change_currency_hundredfold_other_decimals()
{
	foreach (array(
		array('JPY', 'Japanese Yen', '¥', '5000 JPY', 5000, 500000),
		array('JPY', 'Japanese Yen', '¥', '¥5,000', 5000, 500000),
		array('KWD', 'Kuwaiti Dinar', 'KD', '31 KWD', 31, 3100),
		array('KWD', 'Kuwaiti Dinar', 'KD', '1.250 KWD', 1.25, 0),
		array('KWD', 'Kuwaiti Dinar', 'KD', '31.000 KWD', 31, 0),
	) as $case) {
		$shop = array($case[0] => array('name' => $case[1], 'symbol' => $case[2], 'rate' => '1'));

		foreach (array($shop, $shop + change_currency_test_shop()) as $currencies) {
			$ask = function ($unit) use ($case, $currencies) {
				return ws_change_currency_unsaid(array(array('minor' => (int) round($unit * 100), 'own' => $case[0], 'said' => '', 'converts' => true, 'field' => 'check', 'whole' => true)), 'toplam ' . $case[3] . ' geçerse', function () {
					return array();
				}, $currencies);
			};
			pg_assert_same('', $ask($case[4]), $case[3]);

			if ($case[5]) {
				pg_assert_contains('send ' . $case[4], $ask($case[5]), $case[3]);
			}
		}
	}
}

/** What a sum is worth in the shop's currency, sent as if it were in the person's. */
function test_change_currency_converted_twice()
{
	$price = function ($minor, $currency = 'TRY') {
		return array(array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => $minor)) + (($currency === '') ? array() : array('currency' => $currency)));
	};
	$ask = function ($request, $sets) {
		return change_currency_test_run(array('do' => 'refuse', 'request' => $request, 'sets' => $sets))['refused'];
	};
	$said = $ask('fiyatı 1.000 TL yap', array('wrong' => $price(1938), 'right' => $price(100000), 'other' => $price(1950)));
	pg_assert_contains('send 100000', $said['wrong']);
	pg_assert_contains('converts it a second time', $said['wrong']);
	pg_assert_same('', $said['right']);
	pg_assert_same('', $said['other'], 'a figure of the model\'s own is not guessed at');
	pg_assert_same('', $ask('fiyatı 1.000 TL değil 19,38 TL yap', array($price(1938)))[0], 'the person wrote both');
}

/** Through the door each tool calls, with one currency and with more. */
function test_change_currency_hundredth_doors()
{
	$price = function ($minor) {
		return array(array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => $minor)));
	};

	foreach (array(true, false) as $one) {
		$ask = array('do' => 'refuse', 'one' => $one, 'request' => '<#product:3> ürününün fiyatını 31 dolar yap', 'sets' => array(
			'wrong' => $price(31),
			'text'  => $price('31'),
			'right' => $price(3100),
			'chain' => array(array('chain' => $price(31))),
			'bulk'  => array(array('type' => 'product', 'action' => 'bulk', 'bulk' => array('field' => 'price', 'operation' => 'set', 'value' => 31))),
			'raise' => array(array('type' => 'product', 'action' => 'bulk', 'bulk' => array('field' => 'price', 'operation' => 'percent', 'value' => 31))),
			'name'  => array(array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('name' => '31'))),
		));
		$run = change_currency_test_run($ask)['refused'];

		foreach (array('wrong', 'text', 'chain', 'bulk') as $name) {
			pg_assert_contains('send 3100', $run[$name], $name);
		}

		foreach (array('right', 'raise', 'name') as $name) {
			pg_assert_same('', $run[$name], $name);
		}

		// A job is held against its instruction; an answer to its question
		// counts beside it.
		$job = array('requested_by' => 0, 'assist_job_id' => 9, 'message_id' => 0, 'note_text' => $ask['request']);
		pg_assert_contains('send 3100', change_currency_test_run(array('row' => $job) + $ask)['refused']['wrong']);
		pg_assert_same('', change_currency_test_run(array('row' => array('message_id' => 5, 'note_text' => '0,31 olsun') + $job) + $ask)['refused']['wrong']);
		pg_assert_contains('send 3100', change_currency_test_run(array('row' => array('message_id' => 5, 'note_text' => 'Evet') + $job) + $ask)['refused']['wrong']);
	}
}

/** A job is given its instruction as the words its amounts are held against. */
function test_change_currency_job_wired()
{
	$start = pg_test_function_source('ws_assist_start');
	pg_assert_contains("\$instruction = (string) (\$config['instruction'] ?? '');", $start);
	pg_assert_contains("'request'     => \$instruction,", $start);
	pg_assert_contains('ws_ai_propose_change($row, $state, $args)', pg_test_function_source('ws_assist_tool_run'));
	pg_assert_contains('ws_ai_propose_chain($row, $state, $args)', pg_test_function_source('ws_assist_tool_run'));
	pg_assert_contains('ws_ai_propose_change($row, $state, $args)', pg_test_function_source('ws_assist_trial_propose'));
}

function test_change_currency_converts()
{
	$done = change_currency_test_run(array('do' => 'apply', 'changes' => array(
		array('type' => 'gift_card', 'action' => 'create', 'fields' => array('amount' => 30000), 'currency' => 'TRY'),
		array('type' => 'offer', 'action' => 'create', 'fields' => array('conditions' => array(array('type' => 'subtotal', 'amount' => 50000)), 'actions' => '[{"type":"discount_order","amount":500},{"type":"discount_shipping","percentage":100}]'), 'currency' => array('conditions' => 'TRY')),
		array('type' => 'shipping_method', 'action' => 'create', 'fields' => array('base_rates' => array('0: 5160', '75000: 0'), 'item_rate' => '5160'), 'currency' => 'TL'),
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

/** An outside agent's job: through its own route and in an MCP answer. */
function test_change_currency_hundredth_outside_job()
{
	foreach (array(array('one' => true), array('one' => false), array('trial' => true), array('dry' => true)) as $way) {
		$run = change_currency_test_run($way + array('do' => 'job', 'config' => array('instruction' => '<#product:3> fiyatını 31 dolar yap'), 'follow' => '0,31 olsun', 'fields' => array(array('price' => 31), array('price' => 3100))));

		foreach (array('api', 'mcp') as $door) {
			pg_assert_contains('send 3100', $run[$door][0], $door . ': a hundredth is refused');
			pg_assert_same('kept', $run[$door][1], $door . ': the right amount is kept');
			pg_assert_same('kept', $run[$door][2], $door . ': the smaller sum stands in the answer to its question');
		}
	}

	// A rehearsal and a trial are refused alike, and nothing is held or kept.
	$route = pg_test_function_source('ws_assist_api_changes_propose');
	$at = strpos($route, 'ws_change_currency_job_refusal($job, null, $sent)');

	foreach (array('GET_LOCK', 'api_dry_run_requested()', '!empty($job[\'trial\'])', 'ws_changes_store(', 'ws_assist_log(') as $later) {
		pg_assert_true(($at !== false) && ($at < strpos($route, $later)), 'before ' . $later);
	}
}
