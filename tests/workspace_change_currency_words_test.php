<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words around a sum in the check of a proposed amount
 * (includes/workspace/change_currency.php): a date, a day or an hour beside
 * the sum, a word that is a number in one language and something else in
 * another, and a sum that really is written in words. The shop is US dollars
 * with Turkish lira at 51.604 and euros at 0.9.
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

/** What is said of amounts (hundredths) beside a person's line, '' for nothing. */
function change_currency_words_ask($request, $minors, $said = 'USD')
{
	$amounts = array_map(function ($minor) use ($said) {
		return array('minor' => $minor, 'own' => 'USD', 'said' => $said, 'converts' => true, 'field' => 'price');
	}, (array) $minors);

	return ws_change_currency_unsaid($amounts, $request, function () {
		return array();
	}, array(
		'USD' => array('name' => 'US Dollar', 'symbol' => '$', 'rate' => '1'),
		'TRY' => array('name' => 'Turkish Lira', 'symbol' => '₺', 'rate' => '51.604'),
		'EUR' => array('name' => 'Euro', 'symbol' => '€', 'rate' => '0.9'),
	));
}

/** Each case: the line, the sum as it is written, the currency. A hundredth of the sum is refused, the sum passes. */
function change_currency_words_caught($cases)
{
	foreach ($cases as $case) {
		list($request, $sum, $code) = $case;
		pg_assert_contains('send ' . ($sum * 100), change_currency_words_ask($request, $sum, $code), $sum . ' beside: ' . $request);
		pg_assert_same('', change_currency_words_ask($request, $sum * 100, $code), ($sum * 100) . ' beside: ' . $request);
	}
}

/** The sentences of a flow whose sum goes on with "on", as they were asked. */
function test_change_currency_words_on_after_the_sum()
{
	change_currency_words_caught(array(
		array('Prepare a flow that sets the price of PG-TEST-MUG to 400 TL on 5 January 2027 at 9 in the morning.', 400, 'TRY'),
		array('Set the price of PG-TEST-MUG to 400 TL on Monday.', 400, 'TRY'),
		array('Prepare a flow that sets the price of PG-TEST-MUG to $14 on 5 January 2027 at 9 in the morning.', 14, 'USD'),
		array('Prepare a flow that sets the price of PG-TEST-MUG to 400 TL at 9 in the morning on 5 January 2027.', 400, 'TRY'),
		array('On 5 January 2027 set the price of PG-TEST-MUG to 400 TL.', 400, 'TRY'),
		array('Prepare a flow that sets the price of PG-TEST-MUG to 400 TL.', 400, 'TRY'),
	));
}

/** A date, a day or an hour after the sum and before it, however the sum is written. */
function test_change_currency_words_date_beside_the_sum()
{
	$cases = array();

	foreach (array('on 5 January 2027', 'on Monday', 'on January 5th', 'at nine', 'at 9', 'at 9 pm', 'by Friday', 'by 5 January', 'from Monday', 'from 5 January at 9', 'until Friday', 'until 5 January', 'for one week', 'for two days from Monday', 'at six in the morning', 'on the 5th', 'at ten on 5 January') as $when) {
		foreach (array(array('400 TL', 400, 'TRY'), array('₺400', 400, 'TRY'), array('$1,250', 1250, 'USD'), array('1.250 TL', 1250, 'TRY'), array('1 250 €', 1250, 'EUR'), array('$14.00', 14, 'USD')) as $sum) {
			$cases[] = array('Set the price of PG-TEST-MUG to ' . $sum[0] . ' ' . $when . '.', $sum[1], $sum[2]);
			$cases[] = array(ucfirst($when) . ' set the price of PG-TEST-MUG to ' . $sum[0] . '.', $sum[1], $sum[2]);
			$cases[] = array('Set the price ' . $when . ' to ' . $sum[0], $sum[1], $sum[2]);
		}
	}

	// The figure of the day or the hour is the figure of the sum, or the word is.
	change_currency_words_caught(array_merge($cases, array(
		array('Set the price of PG-TEST-MUG to 9 TL at 9 in the morning', 9, 'TRY'),
		array('Set the price of PG-TEST-MUG to $9 on Monday at 9', 9, 'USD'),
		array('Set the price of PG-TEST-MUG to $5 on 5 January 2027 at 9', 5, 'USD'),
		array('Set the price of PG-TEST-MUG to $5 on January 5', 5, 'USD'),
		array('Set the price of PG-TEST-MUG to $5 on the 5th', 5, 'USD'),
		array('Set the price to $9 from 9 am', 9, 'USD'),
		array('Raise it to $1,000 on Monday at ten', 1000, 'USD'),
		array('Set it to 5 thousand USD 5 January', 5000, 'USD'),
		array('Set the price to 100 TL for one product, one by one', 100, 'TRY'),
		array('Set the price to $10 on Monday', 10, 'USD'),
		array('Set the price to $1 for one week', 1, 'USD'),
		array('Set the price of one of the mugs to $1', 1, 'USD'),
		array('Set it to one of the campaign prices, $1', 1, 'USD'),
		array('fiyatı 5 Ocak\'ta 5 TL yap', 5, 'TRY'),
		array('fiyatı sabah 9\'da 9 TL yap', 9, 'TRY'),
		array('fiyatı saat 9\'dan itibaren 9 TL yap', 9, 'TRY'),
	)));
}

/** A sum with no currency named goes on with a date as well. */
function test_change_currency_words_bare_sum()
{
	foreach (array('on 5 January 2027', 'on Monday', 'at 9 in the morning', 'by Friday', 'from Monday', 'until Friday', 'tomorrow', 'for two weeks') as $when) {
		pg_assert_contains('send 40000', change_currency_words_ask('Set the price of PG-TEST-MUG to 400 ' . $when, 400), $when);
		pg_assert_same('', change_currency_words_ask('Set the price of PG-TEST-MUG to 400 ' . $when, 40000), $when);
	}

	pg_assert_contains('send 40000', change_currency_words_ask('fiyatı 5 Ocak\'ta 400 yap', 400));
}

/** The same in Turkish, German, French and Spanish, mixed, and with several sums. */
function test_change_currency_words_languages()
{
	change_currency_words_caught(array(
		array('PG-TEST-MUG ürününün fiyatını 5 Ocak 2027 sabah 9\'da 400 TL yapan bir akış hazırla.', 400, 'TRY'),
		array('fiyatı 400 TL yap, pazartesiden itibaren', 400, 'TRY'),
		array('Fiyatı 400 TL altında olsun', 400, 'TRY'),
		array('Fiyatı 6 TL altında olsun', 6, 'TRY'),
		array('Fiyatı 6 TL altı olarak belirle', 6, 'TRY'),
		array('Fiyatı 1 TL yapan bir güncelleme hazırla', 1, 'TRY'),
		array('1 dolarlık bir indirim yap', 1, 'USD'),
		array('10 TL yap, onu güncelle', 10, 'TRY'),
		array('200 TL\'lik iki çek hazırla', 200, 'TRY'),
		array('600 TL\'nin altına indir', 600, 'TRY'),
		array('Hepsini birden 1 TL yap, hepsini birden güncelle', 1, 'TRY'),
		array('Ab dem 5. Januar soll der Preis 400 € sein', 400, 'EUR'),
		array('Setze den Preis am 5. Januar um 9 Uhr auf 400 Euro', 400, 'EUR'),
		array('Setze den Preis am 5. Januar um 9 Uhr auf 9 Euro', 9, 'EUR'),
		array('Ich bin sicher: Preis auf $400 ab Montag', 400, 'USD'),
		array('Mets le prix à 400 € le 5 janvier à 9 h', 400, 'EUR'),
		array('On met le prix à 5 € le 5 janvier', 5, 'EUR'),
		array('Mets le prix à 6 euros à six heures', 6, 'EUR'),
		array('Pon el precio a 400 € el 5 de enero a las 9', 400, 'EUR'),
		array('Pon el precio a 5 euros el 5 de enero', 5, 'EUR'),
		array('PG-TEST-MUG fiyatını to 400 TL on Monday yap', 400, 'TRY'),
		array('Set fiyat to 10 TL on Pazartesi', 10, 'TRY'),
	));

	$two = 'Set PG-7 to $14 on Monday and PG-8 to $25 on 5 January 2027';
	pg_assert_contains('send 1400', change_currency_words_ask($two, array(14, 2500)));
	pg_assert_contains('send 2500', change_currency_words_ask($two, array(1400, 25)));
	pg_assert_same('', change_currency_words_ask($two, array(1400, 2500)));

	$three = 'From $40 to $31 on Monday, then to $25 on Friday';
	pg_assert_contains('send 3100', change_currency_words_ask($three, array(31, 2500)));
	pg_assert_contains('send 2500', change_currency_words_ask($three, 25));
}

/** The small sum is the person's: written in figures or in words. */
function test_change_currency_words_rightful()
{
	foreach (array(
		array('Set the price from 400 TL to 4,00 TL on Monday', 400, 'TRY'),
		array('Set the price from $8 to $0.08 on Monday', 8, 'USD'),
		array('fiyatı 8 TL değil 0,08 TL yap', 8, 'TRY'),
		array('400 TL değil 4 yap', 400, 'TRY'),
		// In words, with a currency or a price word.
		array('1.000 lira değil on lira', 1000, 'TRY'),
		array('Not $1,000: change it to ten dollars on Monday', 1000, 'USD'),
		array('Not $1,000, make it ten.', 1000, 'USD'),
		array('Not $1,000, set the price to ten on Monday', 1000, 'USD'),
		array('Change $400 to four', 400, 'USD'),
		array('Not $400. Price: four', 400, 'USD'),
		array('Not $400, sell it for four please', 400, 'USD'),
		array('Not 1,000 euros, to ten EUR', 1000, 'EUR'),
		array('1.000.000 TL değil on bin TL', 1000000, 'TRY'),
		array('100.000 TL değil bin TL', 100000, 'TRY'),
		array('15.000 TL değil yüz elli TL', 15000, 'TRY'),
		array('1.500 TL değil onbeş TL', 1500, 'TRY'),
		array('2.500 TL olanı yirmi beş liraya indir', 2500, 'TRY'),
		array('450 TL değil dört buçuk lira', 450, 'TRY'),
		array('450 TL değil 4 buçuk lira', 450, 'TRY'),
		array('Not $450 but four and a half dollars', 450, 'USD'),
		array('Not $15,000, one hundred and fifty dollars', 15000, 'USD'),
		array('Not $10,000, a hundred dollars', 10000, 'USD'),
		array('Not $2,500, set it to twenty-five', 2500, 'USD'),
		array('Not $499, set it to four ninety-nine', 499, 'USD'),
		array('400 TL olan fiyatı dörde indir', 400, 'TRY'),
		array('1.000 TL olan fiyatı ona düşür', 1000, 'TRY'),
		array('600 TL değil altı TL', 600, 'TRY'),
		array('700 TL olan fiyatı yediye çek', 700, 'TRY'),
		array('Was $400 on Monday, sell it at four from Tuesday', 400, 'USD'),
		array('600 TL olanı altı yap', 600, 'TRY'),
		array('Not $50, fifty cents', 50, 'USD'),
		array('50 TL değil elli kuruş', 50, 'TRY'),
		// Shares and counts.
		array('400 TL olanı yüzde bir indir', 400, 'TRY'),
		array('400 TL olanı yüzde doksan dokuz indir', 400, 'TRY'),
		array('Take ninety-nine percent off $400', 400, 'USD'),
		array('yüz adet kupa toplam 400 TL, birim fiyatını yaz', 400, 'TRY'),
		array('One hundred mugs for $400 in total, write the price of each', 400, 'USD'),
		array('400 mugs at the price in the file on Monday', 400, 'USD'),
		array('On 5 January at 9 raise prices by 10%', 10, 'USD'),
	) as $case) {
		pg_assert_same('', change_currency_words_ask($case[0], $case[1], $case[2]), $case[1] . ' beside: ' . $case[0]);
	}
}

/** More lines of the kind, each word in the other of its two meanings. */
function test_change_currency_words_more_lines()
{
	change_currency_words_caught(array(
		array('Set it to 400 TL on both products', 400, 'TRY'),
		array('Make it 400 TL on the 5th of January', 400, 'TRY'),
		array('Set the price to 1000 TL on dollar items', 1000, 'TRY'),
		array('Fiyatı 100 TL yap ve bir yazı hazırla', 100, 'TRY'),
		array('100 TL\'lik bir hediye çeki hazırla', 100, 'TRY'),
		array('Fiyatı 100 TL yapan bir arttırma planla', 100, 'TRY'),
		array('600 TL altı olsun', 600, 'TRY'),
		array('Set all six mugs to $6 from Monday', 6, 'USD'),
		array('Set the price to 5 TL from January 5, 2027', 5, 'TRY'),
		array('Fiyatı 5.1.2027 tarihinde 5 TL yap', 5, 'TRY'),
		array('Ab 9:30 Uhr auf 9 Euro', 9, 'EUR'),
		array('Setze auf 5 € ab dem 5. Januar', 5, 'EUR'),
		array('Set the price to 5 bin TL on 5 January', 5000, 'TRY'),
		array('Fiyatı 5 bin TL 5 Ocak\'ta yap', 5000, 'TRY'),
		array('Set PG-1 to $4 on Monday and PG-2 to $8 at eight', 8, 'USD'),
		array('400TL on 5 January', 400, 'TRY'),
		array('$400 on Monday, four products', 400, 'USD'),
		array('Mets-le à $6 dès six heures', 6, 'USD'),
		array('A las 9 pon $9', 9, 'USD'),
		array('Set the price to 9 TL at 9.30', 9, 'TRY'),
		array('At 9 set the price to $9', 9, 'USD'),
		array('Set 5 half-price mugs to $400', 400, 'USD'),
		array('PG-7 fiyatını on lira bir de PG-8 fiyatını 400 lira yap', 400, 'TRY'),
	));

	// "sabah 31 yap" is a price, "sabah 9'da" an hour.
	pg_assert_contains('send 3100', change_currency_words_ask('fiyatı sabah 31 yap', 31));
	pg_assert_contains('send 3100', change_currency_words_ask('Make the price 31. May I see it?', 31));

	foreach (array(
		array('Not 400 TL but 4 on Monday', 400, 'TRY'),
		array('Sell at 4 on Monday instead of $400', 400, 'USD'),
		array('$400 olanı 5 Ocak\'ta 4 yap', 400, 'USD'),
		array('Fiyatı 1.200 TL yerine on iki lira yap', 1200, 'TRY'),
		array('30.000 TL değil üç yüz lira', 30000, 'TRY'),
		array('From $400 to four, on Monday', 400, 'USD'),
		array('From $400 to $4 on 5 January', 400, 'USD'),
		array('10 % off, not $1,000: ten dollars', 1000, 'USD'),
		array('1.000 euro değil on euro', 1000, 'EUR'),
		array('400 TL değil, sabah 4 yap', 400, 'TRY'),
		array('Nicht 400 €, sondern 4 am Montag', 400, 'EUR'),
		array('Not $400. At 4 it sells.', 400, 'USD'),
		array('dört lira elli kuruş, 450 TL değil', 450, 'TRY'),
		array('Not $150,000: one thousand five hundred dollars', 150000, 'USD'),
	) as $case) {
		pg_assert_same('', change_currency_words_ask($case[0], $case[1], $case[2]), $case[1] . ' beside: ' . $case[0]);
	}

	// A long text is read, not given up.
	foreach (array(str_repeat('to on bir yüz ', 4000), str_repeat('onbiriki', 6000), str_repeat('five january 5 at 9 ', 4000), str_repeat('bir yapamadım ', 4000)) as $long) {
		ws_change_currency_plain($long);
		pg_assert_same(PREG_NO_ERROR, preg_last_error(), substr($long, 0, 20));
	}
}

/** Another sum in words does not switch the check off. */
function test_change_currency_words_other_sum()
{
	change_currency_words_caught(array(
		array('Set PG-7 to 400 TL and PG-8 to ten dollars', 400, 'TRY'),
		array('PG-7 fiyatını 400 TL, PG-8 fiyatını on lira yap', 400, 'TRY'),
		array('400 TL olanı yüzde on indir', 400, 'TRY'),
	));
}

/** Every kind of proposal asks the check, with "on" and a date after the sum. */
function test_change_currency_words_doors()
{
	$run = function ($ask) {
		$said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_currency_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1');
		$read = json_decode($said, true);
		pg_assert_true(is_array($read), 'the run answers: ' . substr($said, 0, 300));

		return (array) $read;
	};
	$request = 'Set the price of <#product:3> to 400 TL on 5 January 2027 at 9 in the morning.';
	$change = function ($minor) {
		return array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => $minor), 'currency' => 'TRY');
	};
	$box = function ($minor) {
		return array('id' => 'set', 'kind' => 'change', 'settings' => array('record' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => $minor)));
	};
	$sets = array();

	foreach (array('wrong' => 400, 'right' => 40000) as $name => $minor) {
		$sets['card ' . $name] = array($change($minor));
		$sets['chain ' . $name] = array(array('chain' => array($change($minor))));
		$sets['bulk ' . $name] = array(array('type' => 'product', 'action' => 'bulk', 'currency' => 'TRY', 'bulk' => array('field' => 'price', 'operation' => 'set', 'value' => $minor, 'currency' => 'TRY')));
		$sets['bulk values ' . $name] = array(array('type' => 'product', 'action' => 'bulk', 'bulk' => array('field' => 'price', 'operation' => 'values', 'values' => array('3' => $minor), 'currency' => 'TRY')));
		$sets['bulk rows ' . $name] = array(array('type' => 'product', 'action' => 'bulk', 'bulk' => array('action' => 'create', 'rows' => array(array('name' => 'A', 'price' => $minor)), 'currency' => 'TRY')));
	}

	foreach ($run(array('do' => 'refuse', 'request' => $request, 'sets' => $sets))['refused'] as $name => $said) {
		if (substr($name, -5) === 'wrong') {
			pg_assert_contains('send 40000', $said, $name);
		} else {
			pg_assert_same('', $said, $name);
		}
	}

	// A drafted flow: no draft at $0.08, one at $7.75.
	$flow = function ($minor) use ($run, $request, $box) {
		return $run(array('do' => 'flow', 'request' => $request, 'args' => array('currency' => 'TRY', 'boxes' => array($box($minor)))));
	};
	$wrong = $flow(400);
	pg_assert_contains('send 40000', $wrong['answer']['error'] ?? '', 'a flow');
	pg_assert_same(null, $wrong['draft'], 'no draft is made');
	pg_assert_same(775, $flow(40000)['draft']['data']['graph']['nodes'][0]['config']['fields']['price'] ?? null, 'the right one is');

	// The same draft in Claude's answer.
	$answered = function ($minor) use ($run, $request, $box) {
		return $run(array('do' => 'answered', 'request' => $request, 'change' => array('type' => 'flow', 'action' => 'draft', 'currency' => 'TRY', 'data' => array('nodes' => array(array('id' => 'set', 'kind' => 'change', 'config' => $box($minor)['settings']))))))['refused'];
	};
	pg_assert_contains('send 40000', $answered(400), 'a flow in an answer');
	pg_assert_same('', $answered(40000));

	// A scheduled action takes whole units.
	$scheduled = function ($value) use ($run) {
		return $run(array('do' => 'scheduled', 'request' => 'Write to me when sales pass 400 TL on Monday', 'draft' => array('name' => 'x', 'when' => array('type' => 'at'), 'conditions' => array(array('type' => 'metric', 'metric' => 'sales_today', 'op' => 'gt', 'value' => $value, 'currency' => 'TRY')), 'action' => array('type' => 'post'))));
	};
	$wrong = $scheduled(4);
	pg_assert_same(null, $wrong['draft'], 'a scheduled action');
	pg_assert_contains('whole units: send 400.', $wrong['told']);
	pg_assert_same(775, $scheduled(400)['draft']['data']['rules'][1]['value'] ?? null, 'the right one stands');

	// An outside agent's job, by its instruction.
	$job = $run(array('do' => 'job', 'config' => array('instruction' => 'Set the price of <#product:3> to $31 on 5 January 2027'), 'follow' => 'yes', 'fields' => array(array('price' => 31), array('price' => 3100))));

	foreach (array('api', 'mcp') as $door) {
		pg_assert_contains('send 3100', $job[$door][0], $door);
		pg_assert_same('kept', $job[$door][1], $door);
	}
}

/** Number words read as one number, null where they are not one. */
function test_change_currency_words_number()
{
	foreach (array('yüz elli' => 150, 'on bin' => 10000, 'onbeş' => 15, 'iki yüz elli bin' => 250000, 'dört buçuk' => 4.5, 'bin beş yüz' => 1500, 'iki buçuk milyon' => 2500000,
		'twenty-five' => 25, 'one hundred and fifty' => 150, 'four and a half' => 4.5, 'four ninety-nine' => null, 'ten five' => null, 'half' => null, 'fünfundzwanzig' => 25, 'quatre-vingts' => 80, 'quatre-vingt-dix' => 90, 'soixante-quinze' => 75, 'treinta y cinco' => 35) as $words => $number) {
		pg_assert_same(($number === null) ? null : (float) $number, ws_change_currency_word_number($words), $words);
	}
}

/** Currency words, number words and counts in German, French and Spanish. */
function test_change_currency_words_five_languages()
{
	change_currency_words_caught(array(
		array('Pon el precio a 400 dólares el lunes', 400, 'USD'),
		array('Pon el precio a 400 dolares', 400, 'USD'),
		array('Pon el precio a 400 liras turcas', 400, 'TRY'),
		array('Mets le prix à 400 dollars lundi', 400, 'USD'),
		array('Mets le prix à 400 livres turques', 400, 'TRY'),
		array('Setze den Preis auf 400 türkische Lira', 400, 'TRY'),
		array('4 Stück für 400 €', 400, 'EUR'),
		array('4 pièces pour 400 €', 400, 'EUR'),
		array('4 piezas por 400 €', 400, 'EUR'),
		array('In 4 Tagen auf 400 Euro', 400, 'EUR'),
		array('Dans 4 jours à 400 euros', 400, 'EUR'),
		array('En 4 días a 400 euros', 400, 'EUR'),
		array('PG-7 auf 400 Dollar, PG-8 auf zehn Dollar', 400, 'USD'),
		array('Mets un des produits à 100 €', 100, 'EUR'),
		array('Setze eine Tasse auf 100 €', 100, 'EUR'),
		array('Pon una taza a 100 euros', 100, 'EUR'),
	));

	foreach (array(
		array('Nicht $400, sondern vier Dollar', 400, 'USD'),
		array('Nicht 1.500 €, sondern fünfzehn Euro', 1500, 'EUR'),
		array('Nicht 2.500 €, sondern fünfundzwanzig Euro', 2500, 'EUR'),
		array('Nicht 40.000 €, sondern vierhundert Euro', 40000, 'EUR'),
		array('Pas 400 €, quatre euros', 400, 'EUR'),
		array('Pas 2.100 €, vingt et un euros', 2100, 'EUR'),
		array('Pas 1.700 €, dix-sept euros', 1700, 'EUR'),
		array('Pas 40.000 €, quatre cents euros', 40000, 'EUR'),
		array('Pas 8.000 €, quatre-vingts euros', 8000, 'EUR'),
		array('No 400 dólares, sino cuatro dólares', 400, 'USD'),
		array('No 1.100 €, once euros', 1100, 'EUR'),
		array('No 3.500 €, treinta y cinco euros', 3500, 'EUR'),
		array('No 50.000 €, quinientos euros', 50000, 'EUR'),
		array('99 Prozent Rabatt auf 400 €', 400, 'EUR'),
		array('99 pour cent de remise sur 400 €', 400, 'EUR'),
		array('99 por ciento de descuento sobre 400 €', 400, 'EUR'),
		array('100 Stück für 400 € insgesamt, Preis pro Stück?', 400, 'EUR'),
		array('Not $50, fifty cents', 50, 'USD'),
	) as $case) {
		pg_assert_same('', change_currency_words_ask($case[0], $case[1], $case[2]), $case[1] . ' beside: ' . $case[0]);
	}

	foreach (array('four ninety-nine' => 499, 'dört elli' => 450, 'twelve fifty' => 1250, 'ten five' => null, 'four' => null) as $words => $price) {
		pg_assert_same($price, ws_change_currency_word_price($words), $words);
	}
}
