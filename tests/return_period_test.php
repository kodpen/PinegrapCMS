<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shop's return period (includes/fn/return_period.php): the
 * legal days of each country, a running shop before and after its settings
 * are saved, the last day and the day after, what the page markup tells, who
 * pays for sending goods back, and where the settings are drawn and saved.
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

// A shop, delivered on 1 October 2026; $over replaces what differs.
function return_period_test_shop($over = array())
{
	$site = array_merge(array('country' => 'DE', 'days' => -1, 'fees' => 0, 'rows' => array(), 'save' => null,
		'delivered' => '2026-10-01', 'today' => '2026-10-10', 'reason' => 'changed_mind'), $over);
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/return_period_run.php') . ' ' . escapeshellarg(json_encode($site)) . ' 2>&1');
	$result = json_decode($output, true);

	pg_assert_true(is_array($result), 'the shop answers: ' . substr($output, 0, 300));

	return $result;
}

// The fields as the screen posts them.
function return_period_test_post($days, $legal_payer = 'shop', $after_payer = 'shop')
{
	return array('return_period_days' => $days, 'return_shipping_legal' => $legal_payer, 'return_shipping_after' => $after_payer);
}

function return_period_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

function test_return_period_days_of_each_law()
{
	$laws = pg_return_legal_countries();

	foreach (array('DE' => 14, 'NO' => 14, 'GB' => 14, 'TR' => 14, 'BR' => 7, 'KR' => 7, 'CN' => 7) as $code => $days) {
		pg_assert_same($days, $laws[$code][0], $code);
	}

	pg_assert_same(35, count($laws), '27 of the EU, 3 of the EEA and 5 more');
	pg_assert_false(isset($laws['US']), 'a country with no such law is not listed');
}

// 30, nothing and 0 in the old field: every running shop keeps 14 days, and
// its markup what it told.
function test_return_period_nothing_changes_before_the_save()
{
	foreach (array(30, -1, 0) as $stored) {
		foreach (array('DE', 'BR', 'US', '') as $country) {
			$shop = return_period_test_shop(array('days' => $stored, 'country' => $country, 'today' => '2026-10-15'));
			$name = $country . ' ' . $stored;

			pg_assert_same('2026-10-15', $shop['window']['deadline'], $name . ': 14 days');
			pg_assert_same('2026-10-15', $shop['window']['legal_deadline'], $name . ': the right too');
			pg_assert_true($shop['window']['open'], $name . ': the last day');
			pg_assert_same($stored, $shop['told'], $name . ': the markup');
			pg_assert_same('FreeReturn', $shop['fees'], $name . ': the fees');
			pg_assert_same(array('', '', ''), array($shop['payer'], $shop['of']['payer'], $shop['form_text'] . $shop['terms']), $name . ': nobody is told who pays');
			pg_assert_same(($stored >= 0) ? (string) $stored : '', $shop['form']['days'], $name . ': the old number is in the field');
			pg_assert_same($stored >= 0, $shop['unsaved'], $name . ': System Status');
		}
	}

	pg_assert_same('ReturnShippingFees', return_period_test_shop(array('days' => 30, 'fees' => 1))['fees'], 'the old fees stay as told');
}

function test_return_period_counts_once_saved()
{
	$shop = return_period_test_shop(array('days' => 30, 'save' => return_period_test_post('30'), 'today' => '2026-10-31'));
	pg_assert_same('2026-10-31', $shop['window']['deadline'], '30 days');
	pg_assert_true($shop['window']['open'], 'the last day');
	pg_assert_true($shop['timing']['in_time'], 'in time on it');
	pg_assert_same('2026-10-15', $shop['timing']['legal_deadline'], 'the legal day is shown apart');
	pg_assert_same(30, $shop['told'], 'the markup reads the same');
	pg_assert_false($shop['unsaved'], 'System Status is quiet');

	$late = return_period_test_shop(array('days' => 30, 'save' => return_period_test_post('30'), 'today' => '2026-11-01'));
	pg_assert_false($late['window']['open'], 'the day after');
	pg_assert_false($late['timing']['in_time'], 'late');

	$none = return_period_test_shop(array('days' => 0, 'save' => return_period_test_post('0')));
	pg_assert_same('2026-10-15', $none['window']['deadline'], 'no returns of its own: the law stays');
	pg_assert_same(14, $none['told'], 'and is what the markup tells');

	$empty = return_period_test_shop(array('save' => return_period_test_post('')));
	pg_assert_same('2026-10-15', $empty['window']['deadline'], 'empty: the law alone');
	pg_assert_same(-1, $empty['told'], 'and no word in the markup');
	pg_assert_same('', $empty['form']['days'], 'the field stays empty');

	$short = return_period_test_shop(array('save' => return_period_test_post('7')));
	pg_assert_same('2026-10-15', $short['window']['deadline'], 'never under the law');
}

function test_return_period_by_country_after_the_save()
{
	$brazil = return_period_test_shop(array('country' => 'BR', 'save' => return_period_test_post('')));
	pg_assert_same('2026-10-08', $brazil['window']['deadline'], 'Brazil: 7 days');

	$posted = return_period_test_shop(array('country' => 'DE', 'save' => array('return_legal_days' => '3') + return_period_test_post('')));
	pg_assert_same('2026-10-15', $posted['window']['deadline'], 'a listed law is not lowered by a post');

	$own = array('return_legal_days' => '0') + return_period_test_post('30');
	$us = return_period_test_shop(array('country' => 'US', 'save' => $own));
	pg_assert_same('', $us['window']['legal_deadline'], 'no legal period');
	pg_assert_same('2026-10-31', $us['window']['deadline'], 'the shop\'s 30 days');

	$closed = return_period_test_shop(array('country' => 'US', 'today' => '2026-10-01', 'save' => array('return_legal_days' => '0') + return_period_test_post('0')));
	pg_assert_false($closed['window']['open'], 'a shop that takes nothing back, on the day of delivery');
	pg_assert_false($closed['timing']['in_time'], 'nor in time');
	pg_assert_same(0, $closed['told'], 'no returns in the markup');

	$first = return_period_test_shop(array('country' => 'US', 'save' => return_period_test_post('')));
	pg_assert_same('2026-10-15', $first['window']['deadline'], '14 until the shop writes its own');
}

function test_return_period_who_pays()
{
	$split = return_period_test_post('30', 'customer', 'shop');
	pg_assert_same('customer', return_period_test_shop(array('save' => $split, 'today' => '2026-10-15'))['payer'], 'the last legal day');
	pg_assert_same('shop', return_period_test_shop(array('save' => $split, 'today' => '2026-10-16'))['payer'], 'the day after');
	pg_assert_same('ReturnFeesCustomerResponsibility', return_period_test_shop(array('save' => $split))['fees'], 'not free while a buyer may pay');

	$after = return_period_test_post('30', 'shop', 'customer');
	pg_assert_same('customer', return_period_test_shop(array('save' => $after, 'today' => '2026-10-16'))['payer'], 'after the legal period');
	pg_assert_same('ReturnFeesCustomerResponsibility', return_period_test_shop(array('save' => $after))['fees'], '30 days');
	pg_assert_same('FreeReturn', return_period_test_shop(array('save' => return_period_test_post('14', 'shop', 'customer')))['fees'], 'no days after the legal ones');

	$turkey = return_period_test_shop(array('country' => 'TR', 'save' => return_period_test_post('30', 'customer', 'customer')));
	pg_assert_same('shop', $turkey['payer'], 'the law comes first');
	pg_assert_same('shop', $turkey['form']['shipping_legal'], 'and the field shows it');

	$period = pg_return_period_from('30', '', 'DE');
	pg_assert_same('', pg_return_shipping_payer($period, array('legal' => 'shop', 'after' => 'customer'), null, '2026-10-10', 'other'), 'no day known, two answers: none');
	pg_assert_same('customer', pg_return_shipping_payer($period, array('legal' => 'customer', 'after' => 'customer'), null, '2026-10-10', 'other'), 'one answer');
	pg_assert_same('', pg_return_shipping_text(''), 'nothing said');
	pg_assert_true(pg_return_shipping_text('shop') !== pg_return_shipping_text('customer'), 'two sentences');
}

// The approval's mail carries the sentence, and none for an unsaved shop.
function test_return_period_mail_says_who_pays()
{
	$data = array('status' => 'approved', 'reference' => 'R-1', 'order_number' => '10', 'send_to' => 'Warehouse', 'items' => array());

	pg_assert_contains(h(pg_return_shipping_text('shop')), pg_return_decision_mail_body($data + array('shipping' => pg_return_shipping_text('shop'))));
	pg_assert_contains(h(pg_return_shipping_text('customer')), pg_return_decision_mail_body($data + array('shipping' => pg_return_shipping_text('customer'))));
	pg_assert_false(strpos(pg_return_decision_mail_body($data), h(pg_return_shipping_text('shop'))) !== false, 'nothing said');
}

// Goods that came damaged, faulty, wrong or not as described: the shop pays,
// whatever is chosen, on the last day and after it, in every country.
function test_return_period_the_shops_fault_is_the_shops_cost()
{
	$faults = array('damaged', 'faulty', 'wrong_item', 'not_as_described');

	foreach (array_keys(pg_return_reasons()) as $code) {
		pg_assert_same(in_array($code, $faults, true), pg_return_reason_is_fault($code), $code);
	}

	pg_assert_false(pg_return_reason_is_fault(''), 'no reason given');
	pg_assert_same(lang('It is faulty'), pg_return_reasons()['faulty'], 'the list is still code => label');

	foreach (array('DE', 'TR', 'US') as $country) {
		foreach (array('2026-10-15', '2026-10-16', '2026-12-01') as $day) {
			$shop = return_period_test_shop(array('country' => $country, 'today' => $day, 'reason' => 'faulty', 'save' => return_period_test_post('30', 'customer', 'customer') + array('return_legal_days' => '14')));
			pg_assert_same(array('payer' => 'shop', 'carrier' => ''), $shop['of'], $country . ' ' . $day);
		}
	}

	$period = pg_return_period_from('30', '', 'DE');
	pg_assert_same('shop', pg_return_shipping_payer($period, array('legal' => 'shop', 'after' => 'customer'), null, '', 'damaged'), 'no day needed');
}

// The question every door asks, for a return as it is stored.
function test_return_period_who_pays_for_a_return()
{
	$both = array('save' => return_period_test_post('30', 'customer', 'customer'));

	pg_assert_same('customer', return_period_test_shop($both)['of']['payer'], 'inside the legal period');
	pg_assert_same('customer', return_period_test_shop($both + array('today' => '2026-12-01'))['of']['payer'], 'after the shop\'s own day too');
	pg_assert_same('shop', return_period_test_shop($both + array('carrier_code' => 'RT5'))['of']['payer'], 'a return code is paid by the shop');
	pg_assert_same('', return_period_test_shop($both + array('ship_to_id' => 0))['of']['payer'], 'nothing was sent of a counter sale');
	pg_assert_same('', return_period_test_shop(array('carrier_code' => 'RT5'))['of']['payer'], 'unsaved: nothing, a code or not');

	$turkey = array('country' => 'TR', 'carrier' => 'Fast Cargo', 'save' => return_period_test_post('30', 'customer', 'customer'));
	pg_assert_same(array('payer' => 'shop', 'carrier' => 'Fast Cargo'), return_period_test_shop($turkey)['of'], 'by law, with the carrier named');
	pg_assert_same(array('payer' => 'customer', 'carrier' => ''), return_period_test_shop($turkey + array('today' => '2026-10-16'))['of'], 'the day after the last legal one');
	pg_assert_same('', return_period_test_shop(array('country' => 'BR') + $turkey)['of']['carrier'], 'Brazil names no carrier');
	pg_assert_contains('with Fast Cargo', pg_return_shipping_text('shop', 'Fast Cargo'));
}

// Before a return exists the buyer reads what a reason or a carrier changes.
function test_return_period_told_before_a_return()
{
	$fault = pg_return_shipping_fault_text();
	$pays = return_period_test_shop(array('save' => return_period_test_post('30', 'customer', 'customer')));

	foreach (array('form_text', 'terms') as $place) {
		pg_assert_same(pg_return_shipping_text('customer') . ' ' . $fault, $pays[$place], $place);
	}

	$free = return_period_test_shop(array('save' => return_period_test_post('30')));
	pg_assert_same(array(pg_return_shipping_text('shop'), pg_return_shipping_text('shop')), array($free['form_text'], $free['terms']));

	$split = return_period_test_shop(array('save' => return_period_test_post('30', 'shop', 'customer')));
	pg_assert_same(pg_return_shipping_text('shop'), $split['form_text'], 'the form speaks of today');
	pg_assert_contains('you pay nothing for sending the goods back; after that you pay the cost. ' . $fault, $split['terms']);
	pg_assert_contains('you pay the cost of sending the goods back; after that you pay nothing. ' . $fault,
		return_period_test_shop(array('save' => return_period_test_post('30', 'customer', 'shop')))['terms']);
	pg_assert_same(pg_return_shipping_text('shop'), return_period_test_shop(array('save' => return_period_test_post('14', 'shop', 'customer')))['terms'], 'no days after the legal ones');

	$turkey = return_period_test_shop(array('country' => 'TR', 'save' => return_period_test_post('30', 'shop', 'customer')));
	pg_assert_contains('the carrier we name in the approval', $turkey['form_text']);
	pg_assert_contains('It is free with the carrier we name in the approval.', $turkey['terms']);

	$closed = array('country' => 'US', 'save' => array('return_legal_days' => '0') + return_period_test_post('0'));
	pg_assert_same('', return_period_test_shop($closed)['terms'], 'a shop that takes nothing back');
}

// Free in the markup only when the shop pays in both parts.
function test_return_period_markup_of_each_choice()
{
	foreach (array(array('shop', 'shop'), array('shop', 'customer'), array('customer', 'shop'), array('customer', 'customer')) as $choice) {
		$shop = return_period_test_shop(array('save' => return_period_test_post('30', $choice[0], $choice[1])));
		pg_assert_same(($choice === array('shop', 'shop')) ? 'FreeReturn' : 'ReturnFeesCustomerResponsibility', $shop['fees'], implode(', ', $choice));
		pg_assert_same(30, $shop['told'], 'the later day');
	}
}

// The order page's sentence stands after the address, or before a code.
function test_return_period_said_where_the_goods_are_sent_back()
{
	$free = pg_return_shipping_text('shop');
	$return = array('carrier' => '', 'carrier_code' => '', 'send_to' => 'Dock Road 5', 'shipping' => $free);

	pg_assert_same('Your return was approved. You can send the goods back now. Send it to: Dock Road 5. ' . $free, pg_return_how($return)['text']);
	pg_assert_same(array('text' => $free . ' Give the carrier this return code:', 'code' => 'A1'), pg_return_how(array('carrier_code' => 'A1') + $return));
}

// Every door asks the one function.
function test_return_period_every_door_asks_the_same()
{
	foreach (array('pg_return_send_decision_mail', 'pg_return_customer_view') as $function) {
		pg_assert_contains('pg_return_shipping_of($return, $state ?', pg_test_function_source($function), $function);
	}

	pg_assert_contains('pg_return_shipping_form_text(', pg_test_function_source('pg_return_customer_view'), 'the form');
	pg_assert_contains('pg_return_shipping_of($return, $window)', return_period_test_source('view_return.php'));
	pg_assert_contains('pg_return_shipping_of($row, $window)', return_period_test_source('includes/api/resources/orders.php'));
	pg_assert_contains('pg_return_shipping_terms()', pg_test_function_source('pg_order_receipt_return_shipping'), 'the receipt');
}

// The receipt's sentence is printed only where the notes carry one.
function test_return_period_in_the_receipt_mail()
{
	$notes = array('members' => array(), 'no_renewal' => false, 'card_saved' => '', 'return_shipping' => '', 'booking' => null, 'contents' => array());

	pg_assert_false(isset(pg_order_receipt_layout_messages($notes, null)['return_shipping']), 'nothing to say');
	pg_assert_same('<p>We &amp; you</p>', pg_order_receipt_layout_messages(array('return_shipping' => 'We & you') + $notes, null)['return_shipping']);

	foreach (array('get_order_receipt.php', 'get_order_receipt_in_plain_text.php') as $file) {
		pg_assert_contains("\$receipt_notes['return_shipping']", return_period_test_source($file), $file);
	}
}

function test_return_period_check_and_the_old_columns()
{
	foreach (array('-1', '3.5', '12 days', '10000') as $bad) {
		pg_assert_same(array('return_period_days'), array_keys(pg_return_period_check(return_period_test_post($bad))['errors']), $bad);
	}

	pg_assert_same(array('return_legal_days'), array_keys(pg_return_period_check(array('return_legal_days' => '') + return_period_test_post('5'))['errors']), 'the legal field may not be empty');

	$shop = return_period_test_shop(array('save' => return_period_test_post('30', 'shop', 'customer')));
	pg_assert_same(array('return_period_days' => '30', 'return_shipping_legal' => 'shop', 'return_shipping_after' => 'customer'), $shop['rows']);
	pg_assert_same(1, count($shop['queries']));
	pg_assert_contains("merchant_return_days = '30', merchant_return_fees = '1'", $shop['queries'][0], 'the old columns follow');
	pg_assert_contains("merchant_return_days = '-1', merchant_return_fees = '0'", return_period_test_shop(array('save' => return_period_test_post('')))['queries'][0]);
}

function test_return_period_is_set_in_one_place()
{
	$seo_save = return_period_test_source('includes/settings/seo.save.php');
	pg_assert_false(strpos($seo_save, 'merchant_return') !== false, 'the SEO save writes neither column');

	$prep = return_period_test_source('includes/settings/prep.php');
	pg_assert_false(strpos($prep, 'name="merchant_return') !== false, 'the SEO screen draws no field');
	pg_assert_contains("pg_settings_link('commerce', 'pgset-store')", $prep, 'it points to E-Commerce');

	$save = return_period_test_source('includes/settings/commerce.save.php');
	$check = strpos($save, 'pg_return_period_check(');
	pg_assert_true(($check !== false) && ($check < strpos($save, 'UPDATE config')), 'checked before anything is written');
	pg_assert_true(strpos($save, 'pg_return_period_save(') > $check, 'then stored');

	pg_assert_false(strpos(return_period_test_source('includes/fn/seo.php'), 'MERCHANT_RETURN_') !== false, 'the markup reads the rule');
	pg_assert_false(strpos(return_period_test_source('includes/fn/returns.php'), 'PG_RETURN_WINDOW_DAYS') !== false, 'no period of its own');
}
