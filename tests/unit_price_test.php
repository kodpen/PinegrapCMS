<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's content and its price per kilo, litre, metre or
 * piece (includes/fn/unit_price.php): the rounding, when there is none, how
 * an amount and its unit are read, and the two texts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function unit_price_test_product($amount, $unit, $more = array())
{
	return $more + array('content_amount' => $amount, 'content_unit' => $unit, 'gift_card' => '0', 'selection_type' => 'quantity');
}

function test_unit_price_is_rounded_once_to_the_smallest_unit()
{
	$cases = array(
		array(8990, '250.0000', 'g', 1, 35960),
		array(12950, '0.7500', 'l', 1, 17267),
		array(1005, '2.2200', 'm2', 1, 453),
		// Yen is kept in hundredths and has no smaller coin than one yen.
		array(49900, '330', 'ml', 100, 151200),
		array(100, '0.8', 'kg', 1, 125),
		// Exactly half goes up: 1.25 cents, 2.5 cents.
		array(1, '0.4', 'kg', 1, 3),
		array(1, '0.8', 'kg', 1, 1),
		array(500, '500', 'mg', 1, 1000000),
		array(300, '33', 'cl', 1, 909),
		array(700, '250', 'cm', 1, 280),
		array(4500, '1.5', 'm', 1, 3000),
		array(9000, '0.25', 'm3', 1, 36000),
		array(1200, '6', 'piece', 1, 200),
	);

	foreach ($cases as $case) {
		$price = pg_unit_price($case[0], unit_price_test_product($case[1], $case[2]), $case[3]);
		pg_assert_same($case[4], $price, $case[0] . ' for ' . $case[1] . ' ' . $case[2]);
	}

	pg_assert_same(35960, pg_unit_price('8990', unit_price_test_product('250', 'g'), 1), 'a price as the database gives it');
}

function test_unit_price_has_none()
{
	$cases = array(
		'no content'                 => array(1000, null, '', 1),
		'an amount without a unit'   => array(1000, '250', '', 1),
		'an unknown unit'            => array(1000, '250', 'lb', 1),
		'a unit in capitals'         => array(1000, '250', 'KG', 1),
		'nothing in it'              => array(1000, '0.0000', 'g', 1),
		'less than nothing'          => array(1000, '-250', 'g', 1),
		'the base itself'            => array(1000, '1.0000', 'kg', 1),
		'the base in grams'          => array(1000, '1000', 'g', 1),
		'the base in milligrams'     => array(1000, '1000000', 'mg', 1),
		'the base in millilitres'    => array(1000, '1000', 'ml', 1),
		'the base in centilitres'    => array(1000, '100', 'cl', 1),
		'the base in centimetres'    => array(1000, '100', 'cm', 1),
		'one piece'                  => array(1000, '1', 'piece', 1),
		'a fifth of a cent'          => array(199, '1000', 'piece', 1),
		'under a cent, over a half'  => array(600, '1000', 'piece', 1),
		'under one yen'              => array(9900, '100', 'piece', 100),
		'free'                       => array(0, '250', 'g', 1),
		'a price below zero'         => array(-1000, '250', 'g', 1),
	);

	foreach ($cases as $name => $case) {
		pg_assert_same(null, pg_unit_price($case[0], unit_price_test_product($case[1], $case[2]), $case[3]), $name);
	}

	pg_assert_same(1, pg_unit_price(1000, unit_price_test_product('1000', 'piece'), 1), 'exactly one cent is a price');
	pg_assert_same(null, pg_unit_price(1000, array(), 1), 'a row read before the upgrade');
	pg_assert_same(null, pg_unit_price(1000, unit_price_test_product('250', 'g', array('gift_card' => '1')), 1), 'a gift card');
	pg_assert_same(null, pg_unit_price(1000, unit_price_test_product('250', 'g', array('selection_type' => 'donation')), 1), 'a donation');
}

// The largest price and the smallest or largest content the columns hold.
function test_unit_price_of_large_amounts()
{
	pg_assert_same(2147483646, pg_unit_price(1073741823, unit_price_test_product('0.5', 'kg'), 1), 'just inside');
	pg_assert_same(null, pg_unit_price(1073741824, unit_price_test_product('0.5', 'kg'), 1), 'one past what an INT holds');
	pg_assert_same(null, pg_unit_price(2147483647, unit_price_test_product('0.0001', 'mg'), 1));
	pg_assert_same(21, pg_unit_price(2147483647, unit_price_test_product('99999999.9999', 'kg'), 1));
	pg_assert_same(2147484, pg_unit_price(2147483647, unit_price_test_product('1000', 'kg'), 1));
	// 2147483647 x 10^10 / 99999999999 = 214748364.70214...
	pg_assert_same(214748365, pg_unit_price(2147483647, unit_price_test_product('9999999.9999', 'mg'), 1));
}

// The product of two whole numbers as decimal text, six digits at a time.
function unit_price_test_times($one, $two)
{
	$limbs = array();

	foreach (str_split(strrev((string) $one), 6) as $i => $a) {
		foreach (str_split(strrev((string) $two), 6) as $j => $b) {
			$limbs[$i + $j] = ($limbs[$i + $j] ?? 0) + (int) strrev($a) * (int) strrev($b);
		}
	}

	$text = '';
	$carry = 0;

	for ($i = 0; ($i < count($limbs)) || ($carry > 0); $i++) {
		$carry += $limbs[$i] ?? 0;
		$text = str_pad((string) ($carry % 1000000), 6, '0', STR_PAD_LEFT) . $text;
		$carry = intdiv($carry, 1000000);
	}

	return str_pad(ltrim($text, '0'), 1, '0');
}

function unit_price_test_compare($one, $two)
{
	return (strlen($one) === strlen($two)) ? strcmp($one, $two) : strlen($one) - strlen($two);
}

// Over random pairs: twice the exact price lies within one step around twice
// the answer, and there is no answer only where the rules give none.
function test_unit_price_is_exact()
{
	pg_assert_same('4611686014132420609', unit_price_test_times(2147483647, 2147483647), 'the check itself');
	pg_assert_same('214748364700000000000000', unit_price_test_times(2147483647, 100000000000000), 'the check itself');

	mt_srand(19491);
	$units = pg_product_content_units();
	$wrong = array();
	$given = 0;

	for ($i = 0; $i < 20000; $i++) {
		$unit = array_rand($units);
		$price = mt_rand(1, mt_rand(0, 1) ? 2147483647 : 100000);
		$step = mt_rand(0, 3) ? 1 : 100;
		$whole = mt_rand(0, mt_rand(0, 1) ? 99999999 : 2000);
		$part = mt_rand(0, 9999);
		$amount = $whole . '.' . str_pad((string) $part, 4, '0', STR_PAD_LEFT);
		$content = $whole * 10000 + $part;
		$divisor = $content * $step;
		$top = unit_price_test_times($price, '1' . str_repeat('0', $units[$unit]['power'] + 4));
		$twice = unit_price_test_times($top, 2);
		$answer = pg_unit_price($price, unit_price_test_product($amount, $unit), $step);

		if ($answer === null) {
			$right = ($content === 0) || ($content === (int) ('1' . str_repeat('0', $units[$unit]['power'] + 4)))
				|| (unit_price_test_compare($top, (string) $divisor) < 0)
				|| (unit_price_test_compare($twice, unit_price_test_times(2 * intdiv(2147483647, $step) + 1, $divisor)) >= 0);
		} else {
			$given++;
			$steps = intdiv($answer, $step);
			$right = is_int($answer) && (($answer % $step) === 0) && ($steps >= 1)
				&& (unit_price_test_compare($twice, unit_price_test_times(2 * $steps - 1, $divisor)) >= 0)
				&& (unit_price_test_compare($twice, unit_price_test_times(2 * $steps + 1, $divisor)) < 0);
		}

		if (!$right) {
			$wrong[] = $price . ' for ' . $amount . ' ' . $unit . ' by ' . $step . ': ' . json_encode($answer);
		}
	}

	pg_assert_same(array(), array_slice($wrong, 0, 5));
	pg_assert_true($given > 5000, 'most pairs have a price');
}

function test_product_content_parse()
{
	$cases = array(
		array('250.0000', 'g', array('amount' => '250', 'unit' => 'g')),
		array(' 0.75 ', 'l', array('amount' => '0.75', 'unit' => 'l')),
		array('0007.50', 'm2', array('amount' => '7.5', 'unit' => 'm2')),
		array('0.12500', 'kg', array('amount' => '0.125', 'unit' => 'kg')),
		array(100, 'piece', array('amount' => '100', 'unit' => 'piece')),
		array(0.75, 'l', array('amount' => '0.75', 'unit' => 'l')),
		array('99999999.9999', 'mg', array('amount' => '99999999.9999', 'unit' => 'mg')),
		array(null, '', null),
		array('', '', null),
		array('', null, null),
		array('', 'g', false),
		array('250', '', false),
		array('250', 'lb', false),
		array('0', 'g', false),
		array('0.0000', 'g', false),
		array('-1', 'g', false),
		array('0.00001', 'kg', false),
		array('100000000', 'g', false),
		array('1e3', 'g', false),
		array('0,75', 'l', false),
		array('.5', 'l', false),
		array('5.', 'l', false),
		array("5\n", 'l', array('amount' => '5', 'unit' => 'l')),
		array(array('5'), 'l', false),
		array('5', array('l'), false),
		array(true, 'l', false),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[2], pg_product_content_parse($case[0], $case[1]), json_encode(array($case[0], $case[1])));
	}
}

function test_product_content_units()
{
	pg_assert_same(array('mg', 'g', 'kg', 'ml', 'cl', 'l', 'cm', 'm', 'm2', 'm3', 'piece'), array_keys(pg_product_content_units()));

	foreach (pg_product_content_units() as $unit => $row) {
		pg_assert_same(0, pg_product_content_units()[$row['base']]['power'], $unit . ' is measured against a base');
		pg_assert_true(strlen($unit) <= 16, 'fits the column');
	}
}

function test_unit_price_texts()
{
	pg_assert_same('&#8378;359.60 / kg', pg_unit_price_text('&#8378;359.60', 'g'), 'the price stands as it was written');
	pg_assert_same('4.53 / m²', pg_unit_price_text('4.53', 'm2'));
	pg_assert_same('2.00 / ' . lang('piece'), pg_unit_price_text('2.00', 'piece'));
	pg_assert_same('', pg_unit_price_text('2.00', 'lb'));

	pg_assert_same(lang(array('string' => 'Content: {var:1}', 'vars' => array('250 g'))), pg_product_content_text(unit_price_test_product('250.0000', 'g')));
	pg_assert_contains('2 m³', pg_product_content_text(unit_price_test_product('2', 'm3')));
	pg_assert_contains(lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => '100', 'suffix' => 's')), pg_product_content_text(unit_price_test_product('100', 'piece')));
	pg_assert_same('', pg_product_content_text(unit_price_test_product(null, '')));
	pg_assert_same('', pg_product_content_text(array()), 'a row read before the upgrade');
}
