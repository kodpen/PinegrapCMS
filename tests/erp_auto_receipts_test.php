<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The automatic receipts' setting (includes/erp/auto_receipts.php): off when
 * nothing is stored, one till for a payment method and a currency, a till
 * that was taken off, deleted or moved to another currency read as none, the
 * methods read from the installed ones, and what the card draws and saves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipts.php');

// A shop whose store currency is the pound and which sells in euro too.
function erp_auto_receipts_test_tills()
{
	return array(
		1 => array('id' => '1', 'name' => 'Counter', 'currency' => '', 'is_active' => '1'),
		2 => array('id' => '2', 'name' => 'Euro bank', 'currency' => 'EUR', 'is_active' => '1'),
		3 => array('id' => '3', 'name' => 'Old bank', 'currency' => 'GBP', 'is_active' => '0'),
		4 => array('id' => '4', 'name' => 'Main bank', 'currency' => 'GBP', 'is_active' => '1'),
	);
}

function erp_auto_receipts_test_rows()
{
	return erp_auto_receipt_rows(
		array('Credit/Debit Card' => 'Card', 'Offline Payment' => 'Bank transfer', '#cod' => 'Payment on delivery'),
		array('GBP', 'EUR'),
		array('Credit/Debit Card' => true, 'Offline Payment' => true, '#cod' => false),
		function ($method, $currency) {
			return ($method !== 'Credit/Debit Card') || ($currency === 'GBP');
		}
	);
}

function test_erp_auto_receipts_nothing_stored_is_off()
{
	pg_assert_same(array('on' => false, 'tills' => array()), erp_auto_receipts_parse('', ''), 'no rows');
	pg_assert_same(false, erp_auto_receipts_parse('0', '')['on'], 'a stored 0');
	pg_assert_same(false, erp_auto_receipts_parse('yes', '')['on'], 'an unknown value');
	pg_assert_same(true, erp_auto_receipts_parse('1', '')['on'], 'on');
}

function test_erp_auto_receipts_map_reads_only_whole_entries()
{
	pg_assert_same(array(), erp_auto_receipts_parse('1', '{broken')['tills'], 'broken JSON');
	pg_assert_same(array(), erp_auto_receipts_parse('1', '"text"')['tills'], 'JSON that is no map');
	pg_assert_same(
		array('Credit/Debit Card' => array('EUR' => 2)),
		erp_auto_receipts_parse('1', '{"Credit/Debit Card":{"EUR":"2","gbp":4,"USD":0,"JPY":[1]},"#cod":7,"":{"EUR":2}}')['tills'],
		'a code that is no currency, a till of 0 and what is no till are left out'
	);

	$tills = array('Ödeme Sağlayıcı' => array('EUR' => 2, 'GBP' => 4));
	pg_assert_same($tills, erp_auto_receipts_parse('', erp_auto_receipts_encode($tills))['tills'], 'what is written is read back');
	pg_assert_same('', erp_auto_receipts_encode(array('#cod' => array())), 'an empty map leaves no row');
}

function test_erp_auto_receipts_order_method()
{
	pg_assert_same('Credit/Debit Card', erp_auto_receipt_method('Credit/Debit Card', 0, true, true), 'a card');
	pg_assert_same('Offline Payment', erp_auto_receipt_method('Offline Payment', 0, false, true), 'a bank transfer');
	pg_assert_same('#cod', erp_auto_receipt_method('Offline Payment', '0', true, true), 'paid at the door');
	pg_assert_same('Offline Payment', erp_auto_receipt_method('Offline Payment', '0', true, false), 'no goods: a bank transfer');
	pg_assert_same('', erp_auto_receipt_method('Offline Payment', '1', true, true), 'on the account nothing was paid');
	pg_assert_same('', erp_auto_receipt_method('', 0, false, true), 'an order without a payment method');
}

function test_erp_auto_receipts_a_booking_deposit_paid_at_the_counter_is_no_bank_transfer()
{
	pg_assert_same('#arrival', erp_auto_receipt_method('Offline Payment', 0, false, false, true), 'paid on arrival');
	pg_assert_same('#arrival', erp_auto_receipt_method('Offline Payment', 0, true, true, true), 'as the order screen says it, before the payment at the door');
	pg_assert_same('Credit/Debit Card', erp_auto_receipt_method('Credit/Debit Card', 0, false, false, false), 'a deposit paid online by card');
	pg_assert_same('', erp_auto_receipt_method('Offline Payment', 1, false, false, false), 'on the account nothing was paid');
	pg_assert_same(lang('Payment on arrival'), erp_auto_receipt_method_label('#arrival'), 'the words of the order screen');
	pg_assert_same(lang('Bank transfer'), erp_auto_receipt_method_label('Offline Payment'));
	pg_assert_same(lang('Payment on delivery'), erp_auto_receipt_method_label('#cod'));
	pg_assert_contains('pg_order_paid_on_arrival($order)', pg_test_function_source('erp_auto_receipt_ask'), 'the receipt asks it of the order');
}

function test_erp_auto_receipts_till_picked_by_method_and_currency()
{
	$settings = array('on' => true, 'tills' => array('Credit/Debit Card' => array('GBP' => 1, 'EUR' => 2, 'USD' => 2), '#cod' => array('GBP' => 3, 'EUR' => 9)));
	$tills = erp_auto_receipts_test_tills();
	$pick = function ($method, $currency) use ($settings, $tills) {
		return erp_auto_receipt_till_pick($settings['tills'], $tills, $method, $currency, 'GBP');
	};

	pg_assert_same(array('till' => 1, 'reason' => ''), $pick('Credit/Debit Card', 'GBP'), 'a blank till currency is the store\'s');
	pg_assert_same(array('till' => 2, 'reason' => ''), $pick('Credit/Debit Card', 'eur'), 'the euro till');
	pg_assert_same(array('till' => 0, 'reason' => 'currency'), $pick('Credit/Debit Card', 'USD'), 'a till kept in another currency');
	pg_assert_same(array('till' => 0, 'reason' => 'closed'), $pick('#cod', 'GBP'), 'a till taken off');
	pg_assert_same(array('till' => 0, 'reason' => 'deleted'), $pick('#cod', 'EUR'), 'a deleted till');
	pg_assert_same(array('till' => 0, 'reason' => 'none'), $pick('Offline Payment', 'GBP'), 'no till named');
}

function test_erp_auto_receipts_methods_come_from_the_installed_ones()
{
	pg_payment_driver_register('receipttest', array('label' => 'Receipt Test Pay', 'kind' => 'redirect', 'method' => 'Receipt Test Pay', 'file' => __FILE__));
	$methods = erp_auto_receipt_methods();
	$values = pg_payment_method_values();
	$registered = &pg_payment_registered_drivers();
	unset($registered['receipttest']);

	foreach ($values as $method) {
		pg_assert_true(isset($methods[$method]), $method . ' is listed');
	}

	pg_assert_same('Receipt Test Pay', $methods['Receipt Test Pay'] ?? '', 'a provider added later shows by itself');
	pg_assert_true(isset($methods['#cod']), 'the payment at the door is one too');
	pg_assert_true(isset($methods['#arrival']), 'and the payment on arrival');
	pg_assert_same(count($values) + 2, count($methods), 'and nothing else is');
}

function test_erp_auto_receipts_a_row_per_currency_the_method_can_charge()
{
	$seen = array();

	foreach (erp_auto_receipts_test_rows() as $row) {
		$seen[] = $row['currency'] . ' ' . $row['method'];
	}

	pg_assert_same(array('GBP Credit/Debit Card', 'GBP Offline Payment', 'GBP #cod', 'EUR Offline Payment', 'EUR #cod'), $seen, 'the store currency first');
	pg_assert_same(count($seen), count(array_unique(array_column(erp_auto_receipts_test_rows(), 'field'))), 'every field has a name of its own');
	pg_assert_same(erp_auto_receipt_field('Ödeme', 'EUR') === erp_auto_receipt_field('支付', 'EUR'), false, 'names in any script');
}

function test_erp_auto_receipts_card_offers_active_tills_of_the_currency()
{
	$html = erp_auto_receipts_card_html(array('on' => false, 'tills' => array()), erp_auto_receipts_test_tills(), erp_auto_receipts_test_rows(), 'GBP', true);
	$select = function ($method, $currency) use ($html) {
		$field = erp_auto_receipt_field($method, $currency);
		preg_match('/<select[^>]*name="' . $field . '"[^>]*>(.*?)<\/select>/s', $html, $match);
		preg_match_all('/value="([0-9]+)"/', $match[1] ?? '', $values);

		return $values[1];
	};

	pg_assert_same(array('0', '1', '4'), $select('Credit/Debit Card', 'GBP'), 'the store currency: the blank till and the pound till');
	pg_assert_same(array('0', '2'), $select('Offline Payment', 'EUR'), 'euro: the euro till alone');
	pg_assert_false(strpos($html, 'checked') !== false, 'the switch is off');
	pg_assert_contains('<details', $html, 'what the checkout does not offer is folded away');
}

function test_erp_auto_receipts_card_says_which_till_is_gone()
{
	$html = erp_auto_receipts_card_html(
		array('on' => true, 'tills' => array('Offline Payment' => array('GBP' => 3, 'EUR' => 9))),
		erp_auto_receipts_test_tills(), erp_auto_receipts_test_rows(), 'GBP', true
	);

	pg_assert_contains('checked', $html, 'the switch is on');
	pg_assert_contains('<option value="3" selected>Old bank</option>', $html, 'the till taken off stays chosen');
	pg_assert_contains(h(lang(array('string' => '{var:1} was taken off, so no receipt is written. Choose another till or make it active again.', 'vars' => array('Old bank')))), $html, 'and is named');
	pg_assert_contains(h(lang('The till chosen here was deleted, so no receipt is written. Choose another one.')), $html, 'a deleted one is said');
}

function test_erp_auto_receipts_card_without_a_till_in_a_currency()
{
	$tills = erp_auto_receipts_test_tills();
	unset($tills[2]);
	$rows = erp_auto_receipts_test_rows();
	$off = array('on' => false, 'tills' => array());

	pg_assert_contains('add_erp_till.php', erp_auto_receipts_card_html($off, $tills, $rows, 'GBP', true, true), 'it leads to Open a Till');
	$closed = erp_auto_receipts_card_html($off, $tills, $rows, 'GBP', true, false);
	pg_assert_false(strpos($closed, 'add_erp_till.php') !== false, 'not for a person that screen refuses');
	pg_assert_contains(h(lang('A manager can open one, or somebody who may change the ERP and has the right "See cash and bank".')), $closed, 'who reads who can open one');
	$html = erp_auto_receipts_card_html($off, $tills, $rows, 'GBP', false);
	pg_assert_contains(h(lang(array('string' => 'No active till or bank account is kept in {var:1}. Switch foreign currencies on in the accounting settings to open one.', 'vars' => array('EUR')))), $html, 'or says what stands in the way');
	pg_assert_false(strpos($html, '_eur"') !== false, 'with nothing to choose no field is drawn');
	$named = array('on' => false, 'tills' => array('Offline Payment' => array('EUR' => 2)));
	pg_assert_contains('_eur"', erp_auto_receipts_card_html($named, $tills, $rows, 'GBP', true), 'unless a till was named: it can be taken out');
}

function test_erp_auto_receipts_save_checks_and_keeps()
{
	$tills = erp_auto_receipts_test_tills();
	$rows = erp_auto_receipts_test_rows();
	$card = erp_auto_receipt_field('Credit/Debit Card', 'GBP');
	$transfer = erp_auto_receipt_field('Offline Payment', 'GBP');
	$euro = erp_auto_receipt_field('Offline Payment', 'EUR');
	$stored = array('Offline Payment' => array('GBP' => 3, 'EUR' => 2, 'USD' => 8), 'Gone Pay' => array('GBP' => 4));

	$merged = erp_auto_receipts_merge($stored, array($card => '1', $transfer => '3', $euro => '0'), $rows, $tills, 'GBP', true);
	pg_assert_same(array(), $merged['refusals'], 'nothing refused: a till taken off that nobody changed stays');
	pg_assert_same(array('Offline Payment' => array('GBP' => 3, 'USD' => 8), 'Gone Pay' => array('GBP' => 4), 'Credit/Debit Card' => array('GBP' => 1)), $merged['tills'], 'what is not on the screen is kept, an emptied field is taken out');

	$merged = erp_auto_receipts_merge($stored, array(), $rows, $tills, 'GBP', true);
	pg_assert_same($stored, $merged['tills'], 'a field that did not come changes nothing');

	foreach (array('3' => 'taken off', '2' => 'in euro', '99' => 'missing', 'x' => 'no number', '1 OR 1' => 'no number either') as $value => $why) {
		$merged = erp_auto_receipts_merge(array(), array($card => (string) $value), $rows, $tills, 'GBP', true);
		pg_assert_same(array($card), array_keys($merged['refusals']), 'refused: ' . $why);
		pg_assert_same(array(), $merged['tills'], 'and not written: ' . $why);
	}

	pg_assert_same(array(), erp_auto_receipts_merge(array(), array($card => array('1')), $rows, $tills, 'GBP', true)['tills'], 'an array counts as not given');
}

// A role 3 user has the card on ERP Settings, everybody else a row in Site
// Settings › Accounting.
function test_erp_auto_receipts_card_stands_in_both_places()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_settings.php');
	pg_assert_contains('$output_auto_receipts = $can_site_settings ? \'\' : erp_auto_receipts_card();', $screen, 'the screen asks the module');
	pg_assert_contains("'auto_receipts' => array('#erp_auto_receipts_card'", $screen, 'a post of the card never reaches the template form');

	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/accounting.php');
	pg_assert_contains('<div id="pgset-auto-receipts" class="pg-set-card">', $pane, 'the pane\'s row');
	pg_assert_contains('<input type="hidden" name="auto_receipts" value="1">', $pane, 'a post that carries the card says so');
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/accounting.save.php');
	$refusals = strpos($save, 'erp_auto_receipts_refusals($_POST)');
	pg_assert_true(($refusals !== false) && ($refusals < strpos($save, 'check_form_errors()')), 'a refused till stops the save before anything is written');
	pg_assert_contains('erp_auto_receipts_save($_POST)', $save, 'the save writes it');
}

function test_erp_auto_receipts_row_says_what_is_missing()
{
	$tills = erp_auto_receipts_test_tills();
	pg_assert_same(array('named' => 2, 'broken' => 1), erp_auto_receipts_count(array('Credit/Debit Card' => array('GBP' => 4, 'EUR' => 2), 'Offline Payment' => array('GBP' => 3, 'EUR' => 2)), $tills, 'GBP'), 'a till taken off counts apart');
	pg_assert_false(pg_accounting_fold_auto_receipts(false, 0, 0)['attention'], 'off asks for nothing');
	pg_assert_true(pg_accounting_fold_auto_receipts(true, 0, 0)['attention'], 'on without a till');
	pg_assert_true(pg_accounting_fold_auto_receipts(true, 2, 1)['attention'], 'on with a till that cannot be used');
	pg_assert_false(pg_accounting_fold_auto_receipts(true, 2, 0)['attention'], 'on and set');
}
