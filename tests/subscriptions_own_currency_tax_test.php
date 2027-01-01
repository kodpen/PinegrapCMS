<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a subscription kept in another currency than the store's
 * (includes/fn/subscription_own_currency.php): a euro shop with a dollar, a
 * yen and a dinar subscription, a tax rate that changed and a VAT id that
 * ended. The tax is the rate on its own net price in its own currency, told
 * 14 days ahead; what the customer is told is what is charged. No payment
 * service and no VIES: the answers are stand-ins and the clock is moved.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The daily job over the days given, for a shop in $base. $days: Y-m-d =>
// rate (the address's tax rate from that day on), vat ('ended', 'valid').
// Gives the notices (amount@detail), the new amounts the mails name, the
// charges (what the card is asked, the order's net, tax and rate) and what
// the screens and the API show as the next change. include_tax and own_rate in
// $over: the first order's prices hold their tax, and the shop's own rate.
// price in a day: the product's from that day on.
function subscriptions_own_currency_days(array $over, array $days, $base = 'EUR', array $order = array(), array $notices = array(), $last = null)
{
	$row = array_merge(array(
		'id' => '7', 'user_id' => '17', 'order_id' => '501', 'order_item_id' => '9001', 'product_id' => '44', 'driver' => 'stripe',
		'status' => 'active', 'period' => 'monthly', 'amount' => '11900', 'currency' => 'USD', 'card_ref' => 'x', 'retry_count' => '0',
		'next_charge_at' => (string) mktime(10, 0, 0, 2, 1, 2027), 'created_at' => (string) mktime(10, 0, 0, 12, 1, 2026),
		'price' => '10000', 'product_price' => '777700', 'quantity' => '1', 'tax_total' => '1900', 'tax_rate' => '19.000',
		'recurring_start_date' => '', 'recurring_number_of_payments' => '0', 'renewed_count' => '0', 'notice_amount' => null,
	), $over);
	$order += array('id' => '501', 'tax_exempt' => '0', 'vat_id' => '', 'vat_checked_at' => '1', 'vat_request_id' => '');
	$out = array('told' => array(), 'mailed' => array(), 'charged' => array(), 'pending' => array(), 'asked' => array(), 'due' => array());
	$rate = (float) $row['tax_rate'];
	$detail = null;
	$now = 0;

	$today = function ($row) use (&$rate, &$order, &$detail, &$notices, &$last, $base) {
		$answer = array('price' => $row['product_price'], 'rate' => $rate, 'step' => pg_currency_minor_step($row['currency']))
			+ (empty($row['include_tax']) ? array() : array('include_tax' => 1, 'own_rate' => $row['own_rate']));
		$vat = pg_subscription_vat_state($order, $detail);

		if ($vat !== null) {
			$answer = array('rate' => ($vat['status'] === 'ended') ? $rate : 0.0, 'vat' => $vat, 'free_rate' => 0.0, 'taxed_rate' => $rate) + $answer;
		}

		return pg_subscription_price_comparable($row, $base) ? $answer
			: pg_subscription_own_today($row, $answer, array_intersect_key($row, array_flip(array('price', 'quantity', 'tax_total', 'tax_rate', 'include_tax'))), $last, $notices);
	};
	$io = array(
		'lock' => function ($id, $wait = 0) { return true; },
		'unlock' => function ($id) {},
		'read' => function ($id) use (&$row) { return $row; },
		'notice_read' => function ($id) use (&$row) { return $row; },
		'today' => $today,
		'first_order' => function ($asked) use (&$order, &$last, &$notices, &$detail, &$now, $today) {
			$item = $asked;
			$item['today'] = $today($asked);
			$item['today'] = is_array($item['today']) ? $item['today'] + array('last' => $last) : null;

			if (isset($item['today']['vat'])) {
				$item['today']['charged_rate'] = $item['today'][pg_subscription_vat_charged_ended($asked['amount'], $notices, date('Y-m-d', $now)) ? 'taxed_rate' : 'free_rate'];
			}

			return array('order' => $order, 'item' => $item, 'vat' => pg_subscription_vat_state($order, $detail));
		},
		'charge' => function ($driver, $driver_row) use (&$out) {
			$out['asked'][] = (int) $driver_row['amount'] . ' ' . $driver_row['currency'];

			return array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1');
		},
		'seal' => function ($token) { return $token; },
		'save' => function ($old, $plan) use (&$row) { $row = array_merge($row, $plan['fields']); return true; },
		'write_order' => function ($asked, $first, $answer, $now) use (&$out, &$last, &$row) {
			$figures = pg_subscription_renewal_figures($asked, $first['item']);
			$line_rate = pg_subscription_renewal_line_rate($first['item'], $figures);
			$written = pg_subscription_renewal_tax_columns(pg_subscription_renewal_tax_order($first['order'], $first['vat'], $first['item']['today']['rate'] ?? null, $line_rate));
			$last = array('price' => $figures['price'], 'quantity' => $figures['quantity'], 'tax_total' => $figures['tax'], 'tax_rate' => $line_rate);
			$row['renewed_count']++;
			$include = $first['item']['include_tax'] ?? 0;
			$last += array('include_tax' => $include);
			pg_assert_same($figures['total'], $figures['subtotal'] - ($figures['discount'] ?? 0) + pg_order_tax_added($include, $figures['tax']), 'the order adds up');
			pg_assert_same($figures['subtotal'], $figures['price'] * $figures['quantity'], 'and its line');
			$out['charged'][] = date('m-d', $now) . ' ' . $figures['price'] . 'x' . $figures['quantity'] . '+' . $figures['tax'] . '=' . $figures['total'] . ' at ' . (float) $line_rate
				. ($written['tax_exempt'] ? ' ' . $written['vat_id'] : '');
			return 880;
		},
		'log' => function ($message) {},
		'mail' => function ($id, $event_id, $event, $before, $after, $order_id = 0, $detail = '') use (&$out, &$row, &$notices) {
			if ($event === 'price_notice') {
				$out['mailed'][] = implode(' | ', array_slice(array_column(pg_subscription_price_mail_fields(array('vat_profile_idle' => false) + $row, $notices[0]), 'data'), 0, 2));
			}
		},
		'price_notice' => function ($id) use (&$notices) { return $notices; },
		'event' => function ($id, $kind, $order_id, $amount, $text, $remote = '') use (&$notices, &$row, &$out) {
			if ($kind === 'price_notice') {
				array_unshift($notices, array('amount' => (string) $amount, 'detail' => $text));
				$row['notice_amount'] = (string) $amount;
				$out['told'][] = $amount . '@' . $text;
			}
			return 900;
		},
	);

	foreach ($days as $day => $change) {
		$now = strtotime($day . ' 03:00:00');
		$rate = isset($change['rate']) ? (float) $change['rate'] : $rate;

		$row['product_price'] = isset($change['price']) ? (string) $change['price'] : $row['product_price'];

		if (isset($change['vat'])) {
			$detail = $change['vat'] . ' ' . $order['vat_id'] . ' ' . $now . ' 1';
		}

		if (pg_subscription_renewal_is_due($row, $now)) {
			// The run reads the constant's base currency; the shop of these
			// tests is asked for with its own.
			$new = pg_subscription_price_due($row, $notices, $now, $base);
			$out['due'][] = $new;
			$asked = array('price_notice' => function ($id) use ($new, $day, &$row) {
				return ($new > 0) ? array(array('amount' => (string) $new, 'detail' => $day . ' ' . $row['currency'] . ' 1')) : array();
			}) + $io;
			pg_subscription_renewal_run_row(7, $now, $asked);
		}

		pg_subscription_price_notice_run_row($row, $now, $io);
		$pending = pg_subscription_price_pending_of($row, pg_subscription_own_notices($row, array_map(function ($notice) use ($row) {
			return $notice + $row;
		}, $notices), $base), $day);
		$out['pending'][$day] = is_array($pending) ? $pending['amount'] . '@' . $pending['date'] . (isset($pending['reason']) ? ' ' . $pending['reason'] : '') : '';
	}

	$out['row'] = $row;

	return $out;
}

// 100.00 USD and 19% tax in a euro shop, 20% from the middle of January: no
// exchange rate, the product's price in euros is never read.
function test_own_currency_changed_rate_is_told_and_charged_in_dollars()
{
	$run = subscriptions_own_currency_days(array(), array('2027-01-10' => array(), '2027-01-15' => array('rate' => 20), '2027-01-16' => array(), '2027-02-01' => array(), '2027-03-01' => array()));

	pg_assert_same(array('12000@2027-02-01 USD 10000'), $run['told'], 'once, with the date and its own net price');
	pg_assert_same(array('01-10' => '', '01-15' => '12000@2027-02-01'), array('01-10' => $run['pending']['2027-01-10'], '01-15' => $run['pending']['2027-01-15']), 'the screens and the API name it');
	pg_assert_same(array('12000 USD', '12000 USD'), $run['asked']);
	pg_assert_same(array('02-01 10000x1+2000=12000 at 20', '03-01 10000x1+2000=12000 at 20'), $run['charged']);
	pg_assert_same('', $run['pending']['2027-03-01'], 'nothing left to come');
}

// Inside the 14 days the next charge stays as it was.
function test_own_currency_changed_rate_waits_for_its_notice()
{
	$run = subscriptions_own_currency_days(array(), array('2027-01-25' => array('rate' => 7), '2027-02-01' => array(), '2027-03-01' => array()));

	pg_assert_same(array('10700@2027-03-01 USD 10000'), $run['told'], 'a fall is told as well');
	pg_assert_same(array('02-01 10000x1+1900=11900 at 19', '03-01 10000x1+700=10700 at 7'), $run['charged']);
}

// 1,999 yen at 10%: 199.9 is 200 yen; at 8% 159.92 is 160 yen.
function test_own_currency_yen_in_whole_units()
{
	$yen = array('currency' => 'JPY', 'price' => '199900', 'tax_total' => '20000', 'tax_rate' => '10.000', 'amount' => '219900');
	$run = subscriptions_own_currency_days($yen, array('2027-01-10' => array('rate' => 8), '2027-02-01' => array()));

	pg_assert_same(array('215900@2027-02-01 JPY 199900'), $run['told']);
	pg_assert_same(array('02-01 199900x1+16000=215900 at 8'), $run['charged']);

	// Three units: the tax is taken on the line, 5,997 at 8% is 479.76.
	$run = subscriptions_own_currency_days(array('quantity' => '3', 'tax_total' => '60000', 'amount' => '659700') + $yen, array('2027-01-10' => array('rate' => 8), '2027-02-01' => array()));
	pg_assert_same(array('02-01 199900x3+48000=647700 at 8'), $run['charged']);

	// Charged in fractions of a yen before: as it is while the rate stands,
	// whole once it moves.
	$old = array('price' => '199950', 'tax_total' => '19995', 'amount' => '219945') + $yen;
	$run = subscriptions_own_currency_days($old, array('2027-01-10' => array(), '2027-02-01' => array()));
	pg_assert_same(array(), $run['told'], 'no notice of half a yen');
	pg_assert_same(array('219945 JPY'), $run['asked']);
	$run = subscriptions_own_currency_days($old, array('2027-01-10' => array('rate' => 8), '2027-02-01' => array()));
	pg_assert_same(array('02-01 200000x1+16000=216000 at 8'), $run['charged']);
}

// A dollar subscription of a yen shop keeps its cents.
function test_own_currency_cents_in_a_yen_shop()
{
	$run = subscriptions_own_currency_days(array('price' => '1999', 'tax_total' => '200', 'tax_rate' => '10.000', 'amount' => '2199'), array('2027-01-10' => array('rate' => 8), '2027-02-01' => array()), 'JPY');
	pg_assert_same(array('02-01 1999x1+160=2159 at 8'), $run['charged']);
}

// A dinar has three decimals and is kept in hundredths, as every amount.
function test_own_currency_three_decimals()
{
	$run = subscriptions_own_currency_days(array('currency' => 'KWD', 'price' => '1235', 'quantity' => '3', 'tax_total' => '0', 'tax_rate' => '0.000', 'amount' => '3705'), array('2027-01-10' => array('rate' => 5), '2027-02-01' => array()));
	pg_assert_same(array('3890@2027-02-01 KWD 1235'), $run['told']);
	pg_assert_same(array('02-01 1235x3+185=3890 at 5'), $run['charged'], '37.05 at 5% is 1.8525');
}

function subscriptions_own_currency_company()
{
	return array('tax_exempt' => '1', 'vat_id' => 'FR40303265045');
}

function test_own_currency_vat_id_ended_is_taxed_from_the_date_told()
{
	$free = array('tax_total' => '0', 'tax_rate' => '0.000', 'amount' => '10000');
	$run = subscriptions_own_currency_days($free, array('2027-01-16' => array('rate' => 20, 'vat' => 'ended'), '2027-02-01' => array(), '2027-03-01' => array()), 'EUR', subscriptions_own_currency_company());
	pg_assert_same(array('12000@2027-02-01 vat_ended USD 10000'), $run['told']);
	pg_assert_same('12000@2027-02-01 vat_ended', $run['pending']['2027-01-16'], 'with its reason for the screens and the API');
	pg_assert_same(array('02-01 10000x1+2000=12000 at 20', '03-01 10000x1+2000=12000 at 20'), $run['charged'], 'no VAT id on the order');

	// Found late: one more charge without tax, in yen.
	$yen = array('currency' => 'JPY', 'price' => '199900', 'amount' => '199900') + $free;
	$run = subscriptions_own_currency_days($yen, array('2027-01-27' => array('rate' => 8, 'vat' => 'ended'), '2027-02-01' => array(), '2027-03-01' => array()), 'EUR', subscriptions_own_currency_company());
	pg_assert_same(array('215900@2027-03-01 vat_ended JPY 199900'), $run['told']);
	pg_assert_same(array('02-01 199900x1+0=199900 at 0 FR40303265045', '03-01 199900x1+16000=215900 at 8'), $run['charged']);

	// Confirmed again in time: taken back, and nothing was taxed.
	$run = subscriptions_own_currency_days($free, array('2027-01-16' => array('rate' => 20, 'vat' => 'ended'), '2027-01-25' => array('vat' => 'valid'), '2027-02-01' => array(), '2027-03-01' => array()), 'EUR', subscriptions_own_currency_company());
	pg_assert_same('10000@2027-03-01 vat_confirmed USD 10000', ($run['told'][1] ?? ''));
	pg_assert_same(array('02-01 10000x1+0=10000 at 0 FR40303265045', '03-01 10000x1+0=10000 at 0 FR40303265045'), $run['charged']);

	// Confirmed after the tax began: ended by a notice of its own.
	$run = subscriptions_own_currency_days($free, array('2027-01-16' => array('rate' => 20, 'vat' => 'ended'), '2027-02-01' => array(), '2027-02-10' => array('vat' => 'valid'), '2027-03-01' => array()), 'EUR', subscriptions_own_currency_company());
	pg_assert_same(array('02-01 10000x1+2000=12000 at 20', '03-01 10000x1+0=10000 at 0 FR40303265045'), $run['charged']);
}

// The id ends and the rate moves before its date: one amount at the rate of
// the date, told again.
function test_own_currency_both_at_once()
{
	$free = array('tax_total' => '0', 'tax_rate' => '0.000', 'amount' => '10000');
	$run = subscriptions_own_currency_days($free, array('2027-01-05' => array('rate' => 20, 'vat' => 'ended'), '2027-01-10' => array('rate' => 21), '2027-02-01' => array()), 'EUR', subscriptions_own_currency_company());
	pg_assert_same(array('12000@2027-02-01 vat_ended USD 10000', '12100@2027-02-01 vat_ended USD 10000'), $run['told']);
	pg_assert_same(array('02-01 10000x1+2100=12100 at 21'), $run['charged']);
}

// Twice inside one window, and back to where it was.
function test_own_currency_rate_changed_twice()
{
	$run = subscriptions_own_currency_days(array(), array('2027-01-05' => array('rate' => 20), '2027-01-12' => array('rate' => 21), '2027-02-01' => array()));
	pg_assert_same(array('12000@2027-02-01 USD 10000', '12100@2027-02-01 USD 10000'), $run['told']);
	pg_assert_same(array('02-01 10000x1+2100=12100 at 21'), $run['charged']);

	$run = subscriptions_own_currency_days(array(), array('2027-01-05' => array('rate' => 20), '2027-01-12' => array('rate' => 19), '2027-02-01' => array()));
	pg_assert_same('11900@2027-02-01 USD 10000', ($run['told'][1] ?? ''));
	pg_assert_same(array('02-01 10000x1+1900=11900 at 19'), $run['charged']);

	// The second one too late for the date: the amount before stays, as in
	// the shop's own currency.
	$run = subscriptions_own_currency_days(array(), array('2027-01-05' => array('rate' => 20), '2027-01-25' => array('rate' => 21), '2027-02-01' => array(), '2027-03-01' => array()));
	pg_assert_same(array('02-01 10000x1+1900=11900 at 19', '03-01 10000x1+2100=12100 at 21'), $run['charged']);

	// A told fall is charged on its date whatever comes after it.
	$run = subscriptions_own_currency_days(array(), array('2027-01-05' => array('rate' => 7), '2027-01-25' => array('rate' => 21), '2027-02-01' => array(), '2027-03-01' => array()));
	pg_assert_same(array('10700 USD', '12100 USD'), $run['asked']);
}

// What the mail names is what the card is asked, for every currency, rate and
// quantity; and the store's own currency comes to the same figures.
function test_own_currency_told_is_charged()
{
	foreach (array('USD' => 1, 'JPY' => 100, 'KWD' => 1) as $currency => $step) {
		foreach (array(33300, 149900, 1234500) as $price) {
			foreach (array(1, 3, 7) as $quantity) {
				foreach (array(array(19, 20), array(10, 8.1), array(0, 22.5), array(21, 0)) as $pair) {
					$tax = pg_order_line_taxes(array(array('amount' => $price * $quantity, 'rate' => $pair[0])), $step)[0];
					$over = array('currency' => $currency, 'price' => (string) $price, 'quantity' => (string) $quantity, 'tax_total' => (string) $tax, 'tax_rate' => number_format($pair[0], 3, '.', ''), 'amount' => (string) ($price * $quantity + $tax));
					$days = array('2027-01-10' => array('rate' => $pair[1]), '2027-02-01' => array());
					$run = subscriptions_own_currency_days($over, $days);
					$label = $currency . ' ' . $price . 'x' . $quantity . ' ' . $pair[1];
					$told = (int) ($run['told'][0] ?? 0);

					pg_assert_same(array($told . ' ' . $currency), $run['asked'], $label);
					pg_assert_same($told, (int) $run['row']['amount'], $label);
					pg_assert_same(pg_money_figure($told / 100, $currency) . ' ' . $currency . ' | 2027-02-01', $run['mailed'][0] ?? '', $label . ': the mail');
					pg_assert_same(0, $told % $step, $label . ': whole units');

					$own = subscriptions_own_currency_days(array('product_price' => (string) $price) + $over, $days, $currency);
					pg_assert_same($run['charged'], $own['charged'], $label . ': the same in a shop of that currency');
				}
			}
		}
	}
}

// Written while the store compared the product's price: never in this money.
function test_own_currency_notice_of_the_base_price_is_not_read()
{
	$row = array('currency' => 'USD', 'amount' => '11900');
	$notices = array(array('amount' => '777700', 'detail' => '2027-02-01'), array('amount' => '12000', 'detail' => '2027-01-01 USD 10000'), array('amount' => '9', 'detail' => '2027-01-01 GBP 9'));
	pg_assert_same(array($notices[1]), pg_subscription_own_notices($row, $notices, 'EUR'));
	pg_assert_same($notices, pg_subscription_own_notices($row, $notices, 'USD'), 'in the store\'s own currency every notice counts');

	$run = subscriptions_own_currency_days(array('notice_amount' => '777700'), array('2027-01-10' => array(), '2027-02-01' => array()), 'EUR', array(), array($notices[0]));
	pg_assert_same(array(array(), array('11900 USD'), ''), array($run['told'], $run['asked'], $run['pending']['2027-01-10']));

	$run = subscriptions_own_currency_days(array('notice_amount' => '777700'), array('2027-01-10' => array('rate' => 20), '2027-02-01' => array()), 'EUR', array(), array($notices[0]));
	pg_assert_same(array('12000 USD'), $run['asked']);
}

// The store left this currency after a price change was charged: the net is
// the last renewal's, not the first order's.
function test_own_currency_net_after_the_store_changed_its_currency()
{
	$before = array(array('amount' => '14280', 'detail' => '2027-01-01'));
	$last = array('price' => '12000', 'quantity' => '1', 'tax_total' => '2280', 'tax_rate' => '19.000');

	$run = subscriptions_own_currency_days(array('amount' => '14280', 'notice_amount' => '14280'), array('2027-01-10' => array(), '2027-02-01' => array()), 'EUR', array(), $before, $last);
	pg_assert_same(array(), $run['told']);
	pg_assert_same(array('02-01 12000x1+2280=14280 at 19'), $run['charged']);

	$run = subscriptions_own_currency_days(array('amount' => '14280', 'notice_amount' => '14280'), array('2027-01-10' => array('rate' => 20), '2027-02-01' => array(), '2027-03-01' => array()), 'EUR', array(), $before, $last);
	pg_assert_same(array('14400@2027-02-01 USD 12000'), $run['told']);
	pg_assert_same(array('02-01 12000x1+2400=14400 at 20', '03-01 12000x1+2400=14400 at 20'), $run['charged']);

	// No line holds the amount: taken out of it at the first line's rate.
	$own = pg_subscription_own_today(array('currency' => 'USD', 'amount' => '14280'), array('price' => '777700', 'rate' => 19.0, 'step' => 1), array('price' => '10000', 'quantity' => '1', 'tax_total' => '1900', 'tax_rate' => '19.000'), null, array());
	pg_assert_same('12000', $own['price']);
}

// The price the line was sold at counts, whatever stood beside it: a line
// taxed after a discount on the order holds less tax than its rate on its
// price, and is not told of a change while its rate stands.
function test_own_currency_line_of_a_discounted_order()
{
	$line = array('price' => '10000', 'tax_total' => '1710', 'amount' => '11710');
	$run = subscriptions_own_currency_days($line, array('2027-01-10' => array(), '2027-02-01' => array()));
	pg_assert_same(array(array(), array('02-01 10000x1+1710=11710 at 19')), array($run['told'], $run['charged']));
}

function test_own_currency_notice_detail()
{
	pg_assert_same(array('date' => '2027-02-01', 'reason' => 'vat_ended', 'currency' => 'JPY', 'net' => 200000), pg_subscription_notice_parts('2027-02-01 vat_ended JPY 200000'));
	pg_assert_same(array('date' => '2027-02-01', 'reason' => '', 'currency' => 'USD', 'net' => 10000), pg_subscription_notice_parts('2027-02-01 USD 10000'));
	pg_assert_same(array('date' => '2027-02-01', 'reason' => 'vat_confirmed', 'currency' => '', 'net' => 0), pg_subscription_notice_parts('2027-02-01 vat_confirmed'));
	pg_assert_same('', pg_subscription_notice_parts('2027-02-01 USD')['date']);
	pg_assert_same('2027-02-01', pg_subscription_notice_detail('2027-02-01', '', array('price' => '10000')));
	pg_assert_same('2027-02-01 vat_ended JPY 200000', pg_subscription_notice_detail('2027-02-01', 'vat_ended', array('price' => '199950', 'currency' => 'JPY', 'step' => 100)));
	pg_assert_same('1.2.2027', pg_subscription_operator_event_detail('price_notice', '2027-02-01 JPY 200000', function ($time) { return date('j.n.Y', $time); }), 'the history shows the date alone');
}

// Told at 8%, 12% on the day of the charge: no line holds the amount, so it
// is split at the day's rate, net and tax in whole yen.
function test_own_currency_split_of_a_told_amount_in_whole_yen()
{
	foreach (array(1, 3) as $quantity) {
		$over = array('currency' => 'JPY', 'price' => '199900', 'quantity' => (string) $quantity, 'tax_total' => (string) (20000 * $quantity), 'tax_rate' => '10.000', 'amount' => (string) (219900 * $quantity));
		$run = subscriptions_own_currency_days($over, array('2027-01-05' => array('rate' => 8), '2027-01-25' => array('rate' => 12), '2027-02-01' => array()));
		pg_assert_same(array(($quantity === 1) ? '02-01 192800x1+23100=215900 at 12' : '02-01 192800x3+69400=647700 at 12'), $run['charged']);
	}

	$figures = array('price' => 1928, 'quantity' => 1, 'subtotal' => 1928, 'tax' => 231, 'total' => 2159, 'rate' => 12.0);
	pg_assert_same($figures, pg_subscription_whole_unit_figures($figures, 1), 'a currency with decimals');
	pg_assert_same(array(100, 0), array_values(array_intersect_key(pg_subscription_whole_unit_figures(array('price' => 60, 'quantity' => 1, 'subtotal' => 60, 'tax' => 40, 'total' => 100), 100), array('price' => 1, 'tax' => 1))));
	pg_assert_same(219945, pg_subscription_whole_unit_figures(array('price' => 199950, 'quantity' => 1, 'subtotal' => 199950, 'tax' => 19995, 'total' => 219945), 100)['total']);
}

// Sent to a place of another rate: until the notice's date the amount told
// before is split at the new rate. That split is not its net price.
function test_own_currency_net_stays_beside_a_split_renewal()
{
	$line = array('price' => '10000', 'quantity' => '1', 'tax_total' => '1900', 'tax_rate' => '19.000');
	$split = array('price' => '9917', 'quantity' => '1', 'tax_total' => '1983', 'tax_rate' => '20.000');
	$row = array('currency' => 'USD', 'amount' => '11900');
	$today = array('price' => '777700', 'rate' => 20.0, 'step' => 1);

	pg_assert_same('10000', pg_subscription_own_today($row, $today, $line, $split, array())['price']);
	pg_assert_same('10000', pg_subscription_own_today($row, $today, $line, $split, array(array('amount' => '12000', 'detail' => '2027-03-01 USD 10000')))['price']);
}

// 119.00 EUR with its 19 % inside: another rate moves the tax, not what the
// subscriber pays, so nothing is told; a changed price is told as before, and
// the setting of the shop is asked nowhere.
function test_subscription_prices_with_tax_keep_the_amount()
{
	$euro = array('currency' => 'EUR', 'price' => '11900', 'product_price' => '11900', 'include_tax' => 1, 'own_rate' => 19.0);
	$run = subscriptions_own_currency_days($euro, array('2027-01-10' => array('rate' => 20), '2027-02-01' => array(), '2027-03-01' => array('rate' => 7)));

	pg_assert_same(array(), $run['told'], 'no notice for a rate');
	pg_assert_same(array('02-01 11900x1+1983=11900 at 20', '03-01 11900x1+779=11900 at 7'), $run['charged'], 'the tax inside is the day\'s');

	$run = subscriptions_own_currency_days($euro, array('2027-01-25' => array('price' => 12900, 'rate' => 20), '2027-02-01' => array(), '2027-03-01' => array()));
	pg_assert_same(array('12900@2027-03-01'), $run['told'], 'a price is told');
	pg_assert_same(array('02-01 11900x1+1983=11900 at 20', '03-01 12900x1+2150=12900 at 20'), $run['charged'], 'the old price until its date, today\'s tax inside it');

	$run = subscriptions_own_currency_days(array('quantity' => '3', 'amount' => '35700', 'tax_total' => '5700') + $euro, array('2027-02-01' => array()));
	pg_assert_same(array('02-01 11900x3+5700=35700 at 19'), $run['charged'], 'three pieces');
}

// The same subscription sold with the tax on top goes on as it was, although
// the figures typed are read with their tax by now.
function test_subscription_of_before_the_setting_keeps_its_rule()
{
	$run = subscriptions_own_currency_days(array('currency' => 'EUR', 'product_price' => '10000'), array('2027-01-10' => array(), '2027-02-01' => array(), '2027-02-10' => array('rate' => 20), '2027-03-01' => array()));

	pg_assert_same(array('12000@2027-03-01'), $run['told']);
	pg_assert_same(array('02-01 10000x1+1900=11900 at 19', '03-01 10000x1+2000=12000 at 20'), $run['charged']);
}

// A company without VAT pays 100.00 for 119.00; its VAT id ends: the full
// price, told ahead, and back again once the id holds.
function test_subscription_prices_with_tax_vat_id_ended()
{
	$free = array('currency' => 'EUR', 'price' => '10000', 'product_price' => '11900', 'include_tax' => 1, 'own_rate' => 19.0, 'tax_total' => '0', 'tax_rate' => '0.000', 'amount' => '10000');
	$run = subscriptions_own_currency_days($free, array('2027-01-10' => array(), '2027-02-01' => array(), '2027-02-10' => array('rate' => 20, 'vat' => 'ended'), '2027-03-01' => array(), '2027-04-01' => array()),
		'EUR', subscriptions_own_currency_company());

	pg_assert_same(array('11900@2027-03-01 vat_ended'), $run['told']);
	pg_assert_same(array('02-01 10000x1+0=10000 at 0 FR40303265045', '03-01 11900x1+1983=11900 at 20', '04-01 11900x1+1983=11900 at 20'), $run['charged']);

	// Found late: one more charge without tax.
	$run = subscriptions_own_currency_days($free, array('2027-01-27' => array('rate' => 20, 'vat' => 'ended'), '2027-02-01' => array(), '2027-03-01' => array()), 'EUR', subscriptions_own_currency_company());
	pg_assert_same(array('02-01 10000x1+0=10000 at 0 FR40303265045', '03-01 11900x1+1983=11900 at 20'), $run['charged']);
}

// In its own currency the price kept is the one with its tax.
function test_own_currency_prices_with_tax()
{
	$dollars = array('price' => '11900', 'include_tax' => 1, 'own_rate' => 19.0);
	$run = subscriptions_own_currency_days($dollars, array('2027-01-10' => array('rate' => 20), '2027-02-01' => array()));
	pg_assert_same(array(), $run['told']);
	pg_assert_same(array('02-01 11900x1+1983=11900 at 20'), $run['charged'], 'the euro price is never read');

	$free = array('price' => '10000', 'tax_total' => '0', 'tax_rate' => '0.000', 'amount' => '10000') + $dollars;
	$run = subscriptions_own_currency_days($free, array('2027-01-16' => array('rate' => 20, 'vat' => 'ended'), '2027-02-01' => array(), '2027-02-10' => array('vat' => 'valid'), '2027-03-01' => array()),
		'EUR', subscriptions_own_currency_company());
	pg_assert_same(array('11900@2027-02-01 vat_ended USD 11900', '10000@2027-03-01 vat_confirmed USD 11900'), $run['told']);
	pg_assert_same(array('02-01 11900x1+1983=11900 at 20', '03-01 10000x1+0=10000 at 0 FR40303265045'), $run['charged']);

	// 1,999 yen with 10 % inside, in whole yen.
	$yen = array('currency' => 'JPY', 'price' => '199900', 'tax_total' => '18200', 'tax_rate' => '10.000', 'amount' => '199900', 'own_rate' => 10.0) + $dollars;
	$run = subscriptions_own_currency_days($yen, array('2027-01-10' => array('rate' => 8), '2027-02-01' => array()));
	pg_assert_same(array('02-01 199900x1+14800=199900 at 8'), $run['charged']);
}

function test_subscription_prices_with_tax_amounts()
{
	$item = array('price' => '11900', 'quantity' => '2', 'tax_total' => '3800', 'include_tax' => 1);

	pg_assert_same(23800, pg_subscription_first_charge($item, 'monthly', 1767225600)['amount'], 'the first charge adds no tax');
	pg_assert_same(27600, pg_subscription_first_charge(array('include_tax' => 0) + $item, 'monthly', 1767225600)['amount'], 'the tax on top');
	pg_assert_same(25800, pg_subscription_price_amount($item, 12900), 'today\'s rate is not known: the price alone');
	pg_assert_same(0, pg_subscription_price_amount(array('tax_total' => '0') + $item, 12900), 'a line without tax then makes no amount');

	// The product or the recipient is gone.
	$figures = pg_subscription_renewal_figures(array('amount' => '23800', 'currency' => 'EUR'), $item);
	pg_assert_same(array(11900, 2, 23800, 3800, 23800), array($figures['price'], $figures['quantity'], $figures['subtotal'], $figures['tax'], $figures['total']));
	pg_assert_same(19.0, (float) $figures['rate'], 'read from the line');

	pg_assert_same(array('tax_exempt' => 0, 'prices_include_tax' => 1), pg_subscription_renewal_tax_columns(array('tax_exempt' => '0', 'prices_include_tax' => '1')), 'the renewal keeps the mark');
	pg_assert_same(array('tax_exempt' => 0, 'prices_include_tax' => 0), pg_subscription_renewal_tax_columns(array('tax_exempt' => '0', 'prices_include_tax' => '0')));
}
