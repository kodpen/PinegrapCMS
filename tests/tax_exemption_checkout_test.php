<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax-exempt box of the checkout and a contact's tax exemption
 * certificates (includes/fn/tax_exemption.php, tax_exemption_box.php): which
 * lines a certificate exempts, its last day, the box that is refused, a shop
 * without a certificate, and the lines the page shows.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_box.php');

// Two recipients, one in Texas and one in California, one line each.
function exempt_checkout_test_run(array $case)
{
	$case += array(
		'certificates' => array(),
		'zones' => array('US/TX' => 8.25, 'US/CA' => 7.25),
		'ship_tos' => array(1 => array('US', 'TX'), 2 => array('US', 'CA')),
		'lines' => array(11 => array(1, 10000), 12 => array(2, 10000)),
		'billing' => array('US', 'TX'),
	);
	$lines = array();

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_exemption_checkout_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $lines);

	$answer = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($answer), implode("\n", $lines));

	return (array) ($answer['steps'] ?? array());
}

// Prices, rates and taxes: 0 and 0.0 are one figure.
function exempt_checkout_test_figures(array $expected, array $actual, $message = '')
{
	array_walk_recursive($expected, function (&$figure) { $figure = (float) $figure; });
	array_walk_recursive($actual, function (&$figure) { $figure = (float) $figure; });
	pg_assert_same($expected, $actual, $message);
}

// The same moment is a day apart in the two zones, so a last day that is
// today in the first is over in the second.
function exempt_checkout_test_today($zone)
{
	return (new DateTime('now', new DateTimeZone($zone)))->format('Y-m-d');
}

function test_exempt_checkout_lines_follow_their_own_place()
{
	$steps = exempt_checkout_test_run(array(
		'certificates' => array(array('US', 'TX', null)),
		'steps' => array(array('open'), array('post', '1'), array('settle')),
	));

	pg_assert_same(array(true, '1', true), $steps[0]['answer'], 'ticked for a certificate that holds where a line goes');

	foreach ($steps as $step) {
		pg_assert_same(1, $step['flag']);
		exempt_checkout_test_figures(array(11 => array(10000, 0, 0), 12 => array(10000, 7.25, 725)), $step['lines'], 'Texas without tax, California taxed');
		pg_assert_true($step['in_part'], 'the papers say so');
	}

	pg_assert_same('', $steps[2]['answer']);
	pg_assert_same(array('Your tax exemption certificate holds in: Texas, United States. Items that go elsewhere are taxed.'), $steps[0]['said']);
}

function test_exempt_checkout_without_a_certificate_works_as_before()
{
	foreach (array(true, false) as $signed_in) {
		$steps = exempt_checkout_test_run(array(
			'signed_in' => $signed_in,
			'steps' => array(array('open'), array('post', '1'), array('settle'), array('open'), array('post', '')),
		));

		pg_assert_same(array(true, '', false), $steps[0]['answer'], 'offered, not ticked');
		exempt_checkout_test_figures(array(11 => array(10000, 8.25, 825), 12 => array(10000, 7.25, 725)), $steps[0]['lines']);
		pg_assert_same(array(), $steps[0]['said'], 'the page says nothing new');
		exempt_checkout_test_figures(array(11 => array(10000, 0, 0), 12 => array(10000, 0, 0)), $steps[1]['lines'], 'the whole order');
		pg_assert_same(array('', 1), array($steps[2]['answer'], $steps[2]['flag']));
		pg_assert_false($steps[2]['in_part']);
		pg_assert_same(array(true, '1', false), $steps[3]['answer']);
		pg_assert_same(0, $steps[4]['flag'], 'unticked');
	}
}

function test_exempt_checkout_an_order_exempt_before_the_update_stays_so()
{
	$steps = exempt_checkout_test_run(array('flag' => 1, 'steps' => array(array('open'), array('settle'))));

	exempt_checkout_test_figures(array(11 => array(10000, 0, 0), 12 => array(10000, 0, 0)), $steps[1]['lines']);
}

function test_exempt_checkout_last_day_in_the_sites_time_zone()
{
	$day = exempt_checkout_test_today('Pacific/Pago_Pago');
	$case = array('certificates' => array(array('US', 'TX', $day)), 'steps' => array(array('open'), array('post', ''), array('post', '1')));

	$steps = exempt_checkout_test_run(array('zone' => 'Pacific/Pago_Pago') + $case);
	pg_assert_same('1', $steps[0]['answer'][1], 'the last day itself');
	exempt_checkout_test_figures(array(10000, 0, 0), $steps[0]['lines'][11]);

	$steps = exempt_checkout_test_run(array('zone' => 'Pacific/Kiritimati') + $case);
	pg_assert_same(array(false, '', false), $steps[0]['answer'], 'the day after: the box is not offered');
	exempt_checkout_test_figures(array(10000, 8.25, 825), $steps[0]['lines'][11]);
	pg_assert_same(array('Your tax exemption certificate for Texas, United States ran out on ' . $day . '.', 'To buy without tax, send your tax exemption certificate to the shop.'), $steps[0]['said']);
	exempt_checkout_test_figures(array(10000, 7.25, 725), $steps[2]['lines'][12], 'a posted box exempts nothing');
	pg_assert_same(0, $steps[2]['flag']);
}

// A box the certificate ticked yesterday is no box ticked by hand today.
function test_exempt_checkout_certificate_that_ran_out_meanwhile()
{
	$case = array('certificates' => array(array('US', '', '2020-01-01')), 'flag' => 1, 'mark' => array('by' => 'certificate'));
	$taxed = array(11 => array(10000, 8.25, 825), 12 => array(10000, 7.25, 725));

	$steps = exempt_checkout_test_run($case + array('steps' => array(array('post', '1'), array('settle'), array('open'), array('post', ''))));
	pg_assert_same(1, $steps[0]['flag'], 'left for the settling, which says why');
	exempt_checkout_test_figures($taxed, $steps[0]['lines'], 'and taxed already');
	pg_assert_contains('no tax exemption certificate that is valid today', $steps[1]['answer']);
	pg_assert_same(0, $steps[1]['flag']);
	pg_assert_same(array(false, '', false), $steps[2]['answer']);

	$steps = exempt_checkout_test_run($case + array('steps' => array(array('open'))));
	pg_assert_same(array(array(false, '', true), 0), array($steps[0]['answer'], $steps[0]['flag']), 'taken off when the page is drawn');
	pg_assert_same(array('Your tax exemption certificate for United States ran out on 2020-01-01.', 'To buy without tax, send your tax exemption certificate to the shop.'), $steps[0]['said']);

	unset($case['mark']);
	$steps = exempt_checkout_test_run($case + array('steps' => array(array('settle'))));
	pg_assert_same(0, $steps[0]['flag'], 'the visit that ticked it is over');
}

function test_exempt_checkout_only_with_a_certificate()
{
	$taxed = array(11 => array(10000, 8.25, 825), 12 => array(10000, 7.25, 725));
	$steps = array(array('open'), array('post', '1'), array('settle'));

	foreach (array(array(), array(array('US', 'TX', '2020-01-01'))) as $certificates) {
		$ran = exempt_checkout_test_run(array('needs' => true, 'certificates' => $certificates, 'steps' => $steps));

		pg_assert_same(array(false, '', false), $ran[0]['answer'], 'not offered');
		pg_assert_same('To buy without tax, send your tax exemption certificate to the shop.', end($ran[0]['said']));
		pg_assert_same(array(0, 0), array($ran[1]['answer'], $ran[1]['flag']), 'a posted box is refused');
		exempt_checkout_test_figures($taxed, $ran[1]['lines']);
	}

	$ran = exempt_checkout_test_run(array('needs' => true, 'signed_in' => false, 'certificates' => array(array('', '', null)), 'steps' => $steps));
	pg_assert_same(0, $ran[1]['flag'], 'a guest has no certificate');

	$ran = exempt_checkout_test_run(array('needs' => true, 'ghost' => true, 'certificates' => array(array('', '', null)), 'steps' => $steps));
	pg_assert_same(0, $ran[1]['flag'], 'nor staff seeing the page as a customer');

	$ran = exempt_checkout_test_run(array('needs' => true, 'flag' => 1, 'mark' => array('by' => 'hand'), 'steps' => array(array('settle'))));
	pg_assert_same(0, $ran[0]['flag'], 'turned on while the cart was open');
	exempt_checkout_test_figures($taxed, $ran[0]['lines']);

	$ran = exempt_checkout_test_run(array('needs' => true, 'certificates' => array(array('', '', null)), 'steps' => $steps));
	pg_assert_same(array(true, '1', true), $ran[0]['answer']);
	pg_assert_same(array(), $ran[0]['said'], 'holds everywhere: nothing to say');
	exempt_checkout_test_figures(array(11 => array(10000, 0, 0), 12 => array(10000, 0, 0)), $ran[2]['lines']);
}

// The renewal of the same contact asks pg_subscription_exemption_holds(): both
// doors read the rows once there is one, whatever the setting.
function test_exempt_checkout_answers_as_the_renewal()
{
	$cases = array(
		'no row' => array(array(), array(true, true)),
		'ended' => array(array(array('US', 'TX', '2020-01-01')), array(false, false)),
		'valid here' => array(array(array('US', 'TX', null)), array(true, false)),
		'another place' => array(array(array('DE', '', null)), array(false, false)),
		'ended here, valid elsewhere' => array(array(array('US', '', '2020-01-01'), array('DE', '', null)), array(false, false)),
		'ended and renewed' => array(array(array('US', '', '2020-01-01'), array('US', '', null)), array(true, true)),
	);

	foreach ($cases as $name => $case) {
		foreach (array(false, true) as $needs) {
			$expected = ($needs && !$case[0]) ? array(false, false) : $case[1];
			$ran = exempt_checkout_test_run(array('needs' => $needs, 'certificates' => $case[0], 'steps' => array(array('open'), array('post', '1'), array('settle'))));
			$name_of = $name . ($needs ? ', setting on' : ', setting off');

			pg_assert_same(in_array(true, $expected, true), $ran[0]['answer'][0], $name_of . ': the box');
			pg_assert_same($expected, array($ran[2]['lines'][11][2] === 0, $ran[2]['lines'][12][2] === 0), $name_of . ': the lines');
			pg_assert_same($expected, $ran[2]['renewal'], $name_of . ': the renewal');
		}
	}
}

function test_exempt_checkout_ended_certificate_closes_the_box()
{
	$taxed = array(11 => array(10000, 8.25, 825), 12 => array(10000, 7.25, 725));
	$case = array('certificates' => array(array('US', 'TX', '2020-01-01')));

	$ran = exempt_checkout_test_run($case + array('flag' => 1, 'mark' => array('by' => 'hand'), 'steps' => array(array('settle'))));
	pg_assert_contains('no tax exemption certificate that is valid today', $ran[0]['answer'], 'a cart ticked by hand before the row came');
	exempt_checkout_test_figures($taxed, $ran[0]['lines']);

	foreach (array(array('signed_in' => false), array('ghost' => true)) as $unknown) {
		$ran = exempt_checkout_test_run($unknown + $case + array('steps' => array(array('open'), array('post', '1'), array('settle'))));
		pg_assert_same(array(true, '', false), $ran[0]['answer'], 'the checkout does not know whose rows these are');
		pg_assert_same(array(), $ran[0]['said']);
		exempt_checkout_test_figures(array(11 => array(10000, 0, 0), 12 => array(10000, 0, 0)), $ran[2]['lines']);
	}

	// Signed out on a page that had not offered the box: a guest's own tick counts.
	$ran = exempt_checkout_test_run(array('signed_in' => false, 'mark' => array('by' => 'certificate', 'box' => false, 'offered' => false)) + $case + array('steps' => array(array('post', '1'), array('settle'))));
	pg_assert_same(array('', 1), array($ran[1]['answer'], $ran[1]['flag']));
	exempt_checkout_test_figures(array(11 => array(10000, 0, 0), 12 => array(10000, 0, 0)), $ran[1]['lines']);

	// Sent to a payment ticked by hand, before the contact had a row.
	$ran = exempt_checkout_test_run($case + array('flag' => 1, 'mark' => array('by' => 'hand'), 'steps' => array(array('returned'))));
	exempt_checkout_test_figures(array(11 => array(10000, 0, 0), 12 => array(10000, 0, 0)), $ran[0]['lines'], 'comes back as it was sent');
}

function test_exempt_checkout_certificate_for_another_place()
{
	$taxed = array(11 => array(10000, 8.25, 825), 12 => array(10000, 7.25, 725));

	foreach (array(false, true) as $needs) {
		$ran = exempt_checkout_test_run(array(
			'needs' => $needs,
			'certificates' => array(array('DE', '', null)),
			'steps' => array(array('open'), array('post', '1'), array('settle'), array('open')),
		));

		pg_assert_same(array(false, '', false), $ran[0]['answer'], 'not offered where it does not hold');
		pg_assert_same(array('Your tax exemption certificate holds in: Germany. Items that go elsewhere are taxed.', 'To buy without tax, send your tax exemption certificate to the shop.'), $ran[0]['said']);
		exempt_checkout_test_figures($taxed, $ran[1]['lines'], 'a box sent by hand exempts nothing');
		pg_assert_contains('does not hold where it goes', $ran[2]['answer']);
		pg_assert_same(0, $ran[2]['flag'], 'nor is the order sold as tax-exempt');
		pg_assert_same(array(false, '', false), $ran[3]['answer']);

		// The page without the box, sent: the order goes on without a word.
		$ran = exempt_checkout_test_run(array(
			'needs' => $needs,
			'certificates' => array(array('DE', '', null)),
			'steps' => array(array('open'), array('post', ''), array('settle'), array('settle')),
		));
		exempt_checkout_test_figures($taxed, $ran[1]['lines']);
		pg_assert_same(array('', 0), array($ran[2]['answer'], $ran[2]['flag']));
		pg_assert_same('', $ran[3]['answer']);
	}
}

// The address changes on the page that did not offer the box.
function test_exempt_checkout_address_moves_to_the_certificates_place()
{
	$elsewhere = array('billing' => array('country' => 'US', 'state' => 'CA'), 'ship_tos' => array(1 => array('country' => 'US', 'state' => 'CA'), 2 => array('country' => 'US', 'state' => 'CA')));
	$case = array('certificates' => array(array('US', 'TX', null)));

	$ran = exempt_checkout_test_run($case + array('steps' => array(array('open', $elsewhere), array('post', ''), array('settle'))));
	pg_assert_same(false, $ran[0]['answer'][0]);
	pg_assert_same(array('', 1), array($ran[2]['answer'], $ran[2]['flag']), 'nobody was asked: the certificate answers');
	exempt_checkout_test_figures(array(11 => array(10000, 0, 0), 12 => array(10000, 7.25, 725)), $ran[2]['lines']);

	// The page comes back for another reason, sent whole or only updated.
	foreach (array(array(array('settle')), array()) as $between) {
		$steps = array_merge(array(array('open', $elsewhere), array('post', '')), $between, array(array('open'), array('drawn', true), array('open'), array('post', '1')));
		$ran = array_slice(exempt_checkout_test_run($case + array('steps' => $steps)), -4);
		pg_assert_same(array(true, '1', true), $ran[0]['answer'], 'the box is told to be ticked');
		pg_assert_same(array(true, '1', false), $ran[2]['answer'], 'once');
		pg_assert_same(1, $ran[3]['flag']);
	}

	$ran = exempt_checkout_test_run($case + array('steps' => array(array('open', $elsewhere), array('open'))));
	pg_assert_same(array(true, '1', true), $ran[1]['answer'], 'the next page offers it, ticked');

	$ran = exempt_checkout_test_run($case + array('steps' => array(array('open'), array('open', $elsewhere))));
	pg_assert_same(array(array(false, '', true), 0), array($ran[1]['answer'], $ran[1]['flag']), 'and away from it: taken off with the box');

	$ran = exempt_checkout_test_run($case + array('steps' => array(array('open'), array('post', ''), array('open', $elsewhere), array('post', ''), array('settle'), array('open'))));
	pg_assert_same(array(true, '', false), $ran[5]['answer'], 'a no given before stands');
}

function test_exempt_checkout_answer_of_the_customer_stands()
{
	$ran = exempt_checkout_test_run(array(
		'certificates' => array(array('US', '', null)),
		'steps' => array(array('open'), array('post', ''), array('open'), array('settle')),
	));
	pg_assert_same(array(true, '', false), $ran[2]['answer'], 'unticked once, it is not ticked again');

	// A layout without the box asks nobody: the certificate answers.
	$ran = exempt_checkout_test_run(array(
		'certificates' => array(array('US', '', null)),
		'steps' => array(array('open'), array('drawn', false), array('post', ''), array('settle')),
	));
	pg_assert_same(1, $ran[3]['flag']);
}

function test_exempt_checkout_addresses()
{
	$form = array('billing' => array('country' => 'US', 'state' => 'TX'), 'ship_tos' => array(1 => array('country' => 'DE', 'state' => ''), 2 => array('country' => 'US', 'state' => 'CA')));
	$case = array('certificates' => array(array('US', 'TX', null)));

	$ran = exempt_checkout_test_run($case + array('steps' => array(array('open', $form))));
	pg_assert_same(array(false, '', false), $ran[0]['answer'], 'the addresses the form shows; a billing address no line is taxed on does not count');

	$ran = exempt_checkout_test_run($case + array('ship_tos' => array(1 => array('', ''), 2 => array('', '')), 'steps' => array(array('open'))));
	pg_assert_same('1', $ran[0]['answer'][1], 'no address yet');

	$ran = exempt_checkout_test_run($case + array('lines' => array(11 => array(0, 10000)), 'billing' => array('', ''), 'contact' => array('US', 'CA'), 'steps' => array(array('open'))));
	pg_assert_same('', $ran[0]['answer'][1], 'the contact\'s own address stands in for the billing address');
}

function test_exempt_checkout_order_under_payment()
{
	$case = array('certificates' => array(array('US', 'TX', '2020-01-01')), 'flag' => 1, 'mark' => array('by' => 'certificate', 'day' => '2020-01-01'));

	$ran = exempt_checkout_test_run($case + array('signed_in' => false, 'steps' => array(array('returned'))));
	pg_assert_same(array('', 1), array($ran[0]['answer'], $ran[0]['flag']));
	exempt_checkout_test_figures(array(10000, 0, 0), $ran[0]['lines'][11], 'the payment comes back a day later, signed out: sold as it was sent');

	$ran = exempt_checkout_test_run($case + array('paid_elsewhere' => true, 'steps' => array(array('open'), array('settle'))));
	pg_assert_same(1, $ran[1]['flag'], 'paid by another visit: not written');
}

// Prices that hold their tax: the exempt line is charged the price without
// the shop's own rate, the other one the price as it stands.
function test_exempt_checkout_prices_with_tax()
{
	$ran = exempt_checkout_test_run(array(
		'country' => 'DE', 'currency' => 'EUR', 'include' => 1, 'charges' => '1',
		'zones' => array('DE' => 19.0, 'FR' => 20.0),
		'ship_tos' => array(1 => array('FR', ''), 2 => array('DE', '')),
		'lines' => array(11 => array(1, 11900), 12 => array(2, 11900)),
		'billing' => array('DE', ''),
		'certificates' => array(array('FR', '', 'today')),
		'steps' => array(array('open'), array('post', '1'), array('settle')),
	));

	exempt_checkout_test_figures(array(11 => array(10000, 0, 0), 12 => array(11900, 19, 1900)), $ran[2]['lines']);
	pg_assert_same(array(1), $ran[2]['untaxed'], 'the shipping of that recipient alone is without tax');
}

function test_exempt_checkout_currency_without_cents()
{
	$ran = exempt_checkout_test_run(array(
		'country' => 'JP', 'currency' => 'JPY', 'step' => 100, 'include' => 1,
		'zones' => array('JP' => 10.0, 'US/TX' => 8.25),
		'ship_tos' => array(1 => array('JP', ''), 2 => array('US', 'TX')),
		'lines' => array(11 => array(1, 99900), 12 => array(2, 99900)),
		'certificates' => array(array('JP', '', null)),
		'steps' => array(array('open')),
	));

	pg_assert_same(90800, $ran[0]['lines'][11][0], '999 yen without 10 % is 908 whole yen');
	pg_assert_same(0, $ran[0]['lines'][11][2]);
	pg_assert_same(99900, $ran[0]['lines'][12][0]);
	pg_assert_same(0, $ran[0]['lines'][12][2] % 100, 'whole yen');
	pg_assert_true($ran[0]['lines'][12][2] > 0);
}

function test_exempt_checkout_not_offered_at_all()
{
	$ran = exempt_checkout_test_run(array('allow' => false, 'certificates' => array(array('', '', null)), 'steps' => array(array('open'), array('post', '1'))));

	pg_assert_same(null, $ran[0]['answer']);
	pg_assert_same(0, $ran[1]['flag']);
}

function test_exempt_checkout_the_tax_pass_asks_line_by_line()
{
	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$pass = substr($code, strpos($code, 'function update_order_item_taxes('), 14000);

	pg_assert_contains("if ((\$tax_mode === 'exempt') && (\$exempt_places === null)) {", $pass);
	pg_assert_contains('pg_tax_mode_at($tax_mode, $exempt_places, $line_country, $line_state)', $pass);
	pg_assert_contains('pg_buyer_line_tax_rate($order_item, $line_mode,', $pass);

	foreach (array('get_order_preview.php', 'submit_order.php') as $file) {
		$door = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($door, 'pg_checkout_exempt_settle(') < strpos($door, 'update_order_item_taxes();'), $file . ' settles the box before the tax');
	}

	$found = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/{fn,api/resources}/*.php', GLOB_BRACE)) as $file) {
		if (preg_match('/valid_until\s+FROM contact_tax_exemptions\b/', (string) file_get_contents($file)) === 1) {
			$found[] = basename($file);
		}
	}

	pg_assert_same(array('tax_exemption.php'), $found, 'no door reads the table itself');
}

function test_exempt_checkout_mixed_order_notes()
{
	$part = pg_vat_customer_billing(array('tax_exempt' => 1, 'vat_id' => '', 'exempt_in_part' => true), true);
	pg_assert_same(array('tax_exempt' => true, 'note' => lang('Without tax only where the tax exemption certificate holds; the other items are taxed.')), $part);
	pg_assert_same('', pg_vat_customer_billing(array('tax_exempt' => 1, 'vat_id' => ''), true)['note'], 'the whole order: as before');

	pg_assert_same('0', pg_tax_exempt_line_order(array('tax_exempt' => '1', 'vat_id' => ''), 725)['tax_exempt'], 'the renewal of a line that was taxed is taxed');
	pg_assert_same('1', pg_tax_exempt_line_order(array('tax_exempt' => '1', 'vat_id' => ''), 0)['tax_exempt']);
	pg_assert_same('1', pg_tax_exempt_line_order(array('tax_exempt' => '1', 'vat_id' => 'FR1'), 725)['tax_exempt'], 'the reverse charge is no certificate');
	pg_assert_same(null, pg_tax_exempt_line_order(null, 5));
}

function test_exempt_checkout_domestic_recipient_stands_apart()
{
	$line = array('ship_to_id' => 1, 'rate' => 0, 'country' => 'DE');
	$other = array('ship_to_id' => 2, 'rate' => 19, 'country' => 'DE');

	pg_assert_same(array(), pg_order_recipients_apart(array($line, $other), 'DE'), 'goods of 0 % at home');
	pg_assert_same(array(1), pg_order_recipients_apart(array($line + array('exempt' => true), $other), 'DE'), 'a certificate at home');
}

function test_exempt_checkout_lines_placed_on_the_page()
{
	$note = pg_tax_exempt_box_html(array('A <b>'));
	pg_assert_contains('A &lt;b&gt;', $note);
	pg_assert_same('', pg_tax_exempt_box_html(array()));

	$around = '<form><input name="billing_first_name"><label><input type="checkbox" name="tax_exempt" value="1"> Exempt</label><button type="submit">Go</button></form>';
	pg_assert_same(str_replace('</label>', '</label>[n]', $around), pg_tax_exempt_box_place($around, '[n]'));

	$beside = '<form><input type="checkbox" name="tax_exempt" id="t"><label for="t"> Exempt</label><input name="x"><label>X</label></form>';
	pg_assert_same(str_replace('Exempt</label>', 'Exempt</label>[n]', $beside), pg_tax_exempt_box_place($beside, '[n]'));

	$bare = '<form><input type="checkbox" name="tax_exempt"><input name="x"><label>X</label></form>';
	pg_assert_same(str_replace('name="tax_exempt">', 'name="tax_exempt">[n]', $bare), pg_tax_exempt_box_place($bare, '[n]'));

	$none = '<button type="submit">Add</button><input name="billing_first_name"><button class="b" type="submit">Go</button><button type="submit">Last</button>';
	pg_assert_same(str_replace('<button class="b"', '[n]<button class="b"', $none), pg_tax_exempt_box_place($none, '[n]'));
	$gift = '<input name="billing_first_name"><input name="gift_card_code"><button type="submit" name="submit_apply_gift_card">Apply</button><button type="submit" name="submit_update">Update</button>';
	pg_assert_same(str_replace('<button type="submit" name="submit_update"', '[n]<button type="submit" name="submit_update"', $gift), pg_tax_exempt_box_place($gift, '[n]'), 'a field keeps its own button');
	pg_assert_same('<p>empty cart</p>', pg_tax_exempt_box_place('<p>empty cart</p>', '[n]'));
	pg_assert_same($around, pg_tax_exempt_box_place($around, ''));
}

function test_exempt_checkout_lines_placed_in_a_designed_form()
{
	$element = function ($tag, $children = array(), $props = array()) {
		return array('type' => 'semantic', 'props' => array('tag' => $tag) + $props, 'children' => $children);
	};
	$box = $element('input', array(), array('_bindings' => array('eo_field' => 'tax_exempt')));
	$named = $element('input', array(), array('_attrs' => array(array('name' => 'type', 'value' => 'checkbox'), array('name' => 'name', 'value' => 'tax_exempt'))));
	$other = $element('input', array(), array('_bindings' => array('eo_field' => 'po_number')));
	$shape = function ($node) use (&$shape) {
		return ($node['type'] === 'content') ? $node['props']['html'] : $node['props']['tag'] . ($node['children'] ? '(' . implode(' ', array_map($shape, $node['children'])) . ')' : '');
	};

	$form = $element('form', array($element('div', array($other)), $element('section', array($element('div', array($box, $element('label')))))));
	$tree = $form;
	pg_assert_true(pg_tax_exempt_box_tree($tree, true, '[n]'));
	pg_assert_same('form(div(input) section(div(input label) [n]))', $shape($tree));

	$tree = $form;
	pg_tax_exempt_box_tree($tree, false, '[n]');
	pg_assert_same('form(div(input) section([n]))', $shape($tree), 'the line in the box\'s place');

	// The box stands among other controls: they stay.
	$tree = $element('form', array($other, $named, $element('label'), $other));
	pg_tax_exempt_box_tree($tree, false, '[n]');
	pg_assert_same('form(input [n] input)', $shape($tree));

	$tree = $element('form', array($other));
	pg_assert_false(pg_tax_exempt_box_tree($tree, true, '[n]'), 'a design without the box');
	pg_assert_same('form(input)', $shape($tree));
}
