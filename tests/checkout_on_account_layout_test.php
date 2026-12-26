<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Put it on my account" on the express order and order preview pages with a
 * custom layout (includes/fn/checkout_on_account.php): offered only by a
 * layout that prints it, counted as a method, printed by every shipped
 * layout. Also the shopper's own recipient on an express order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_on_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_page_methods.php');

function _test_coal_option()
{
	return array('value' => 'On Account', 'label' => 'Put it on <my> account', 'note' => 'Available credit: 5.000,00');
}

// The layouts an install draws the two pages with.
function _test_coal_layouts()
{
	$files = array('includes/templates/express_order.php', 'includes/templates/order_preview.php');

	foreach (array(101, 256, 476, 497, 1077) as $id) {
		$files[] = 'data/backups/english_default/layouts/' . $id . '.php';
	}

	return $files;
}

function _test_coal_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// The part of a layout that prints the choice, drawn with these values.
function _test_coal_draw($code, $on_account, $number_of_payment_methods)
{
	$start = strpos($code, '<?php if ($on_account): ?>');

	if ($start === false) {
		return null;
	}

	// To the endif that closes it.
	$depth = 0;
	$end = null;
	preg_match_all('/\bif \(|\bendif\b/', $code, $found, PREG_OFFSET_CAPTURE, $start);

	foreach ($found[0] as $word) {
		$depth += ($word[0] === 'endif') ? -1 : 1;

		if ($depth === 0) {
			$end = strpos($code, '?>', $word[1]) + 2;
			break;
		}
	}

	ob_start();
	eval('?>' . substr($code, $start, $end - $start));

	return ob_get_clean();
}

function test_coal_a_layout_that_prints_the_choice_is_found()
{
	pg_assert_true(pg_layout_prints_on_account('<?php if ($on_account): ?>x<?php endif ?>'));
	pg_assert_false(pg_layout_prints_on_account('<?php if ($offline_payment): ?>x<?php endif ?>'), 'an older layout');
	pg_assert_false(pg_layout_prints_on_account("<p>\$on_account</p>\n<?php // \$on_account ?>"), 'the words alone, in text or a comment');
	pg_assert_false(pg_layout_prints_on_account('<?php if ($on_account_note): ?>x<?php endif ?>'), 'another variable');
	pg_assert_false(pg_layout_prints_on_account(''));
}

function test_coal_who_is_offered_the_choice()
{
	$option = _test_coal_option();

	pg_assert_same($option, pg_checkout_on_account_choice($option, false, null), 'the generated layout prints it');
	pg_assert_same($option, pg_checkout_on_account_choice($option, false, '<?php if ($on_account): ?>x<?php endif ?>'));
	pg_assert_same(null, pg_checkout_on_account_choice($option, false, '<p>older layout</p>'), 'a choice nobody could see');
	pg_assert_same(null, pg_checkout_on_account_choice($option, true, null), 'a recurring line is refused on submit');
	pg_assert_same(null, pg_checkout_on_account_choice(null, false, null), 'no account to put it on');
}

function test_coal_every_shipped_layout_prints_the_choice()
{
	foreach (_test_coal_layouts() as $file) {
		$code = _test_coal_source($file);

		pg_assert_true(pg_layout_prints_on_account($code), $file);

		$two = (string) _test_coal_draw($code, _test_coal_option(), 2);
		pg_assert_contains('type="radio" name="payment_method" value="On Account"', $two, $file);
		pg_assert_contains('Put it on &lt;my&gt; account', $two, $file);
		pg_assert_contains('Available credit: 5.000,00', $two, $file);

		$one = (string) _test_coal_draw($code, _test_coal_option(), 1);
		pg_assert_false(strpos($one, 'type="radio"'), $file . ': the one method posts through the hidden field');
		pg_assert_contains('Put it on &lt;my&gt; account', $one, $file);

		pg_assert_same('', trim((string) _test_coal_draw($code, null, 1)), $file . ': nothing without an account');
	}
}

function test_coal_both_pages_pass_and_count_the_choice()
{
	foreach (array('get_express_order.php', 'get_order_preview.php') as $file) {
		$source = _test_coal_source($file);

		pg_assert_true(strpos($source, "'on_account' => \$on_account,") !== false, $file);
		pg_assert_true(strpos($source, 'pg_checkout_on_account_for_layout(') !== false, $file);
	}

	pg_assert_true(strpos(_test_coal_source('get_order_preview.php'),
		'$on_account = $layout_data_only ? null : pg_checkout_on_account_for_layout(') !== false, 'the widget adds the choice itself');
}

function test_coal_the_converter_knows_the_choice()
{
	foreach (array('express order', 'order preview') as $type) {
		$code = '<?php if ($on_account): ?><p><?=h($on_account[\'label\'])?></p><?php endif ?>';
		$result = pg_layout_convert($type, $code, array());

		pg_assert_same(array(), $result['dropped'], $type . ': the widget offers it, nothing is lost');
	}
}

function test_coal_the_shopper_is_found_in_every_language()
{
	$source = _test_coal_source('get_express_order.php');

	pg_assert_true(strpos($source, "pg_own_recipient_is(\$recipient['ship_to_name'])") !== false);
	pg_assert_false(strpos($source, "\$recipient['ship_to_name'] == lang('myself')"), 'no word list of its own');
}

// The conditions under a comment of a page's source, each evaluated with every
// other payment method and gift cards off.
function _test_coal_conditions($file, $comment, $account)
{
	$source = _test_coal_source($file);
	$results = array();
	$at = 0;

	while (($at = strpos($source, $comment, $at)) !== false) {
		$start = strpos($source, 'if (', $at) + 2;
		preg_match('/\n *(\)+) \{/', $source, $end, PREG_OFFSET_CAPTURE, $start);
		$condition = preg_replace('/\bECOMMERCE_[A-Z_]+/', 'false', substr($source, $start, $end[0][1] - $start) . $end[1][0]);
		$at = $end[0][1];

		$nonrecurring_transaction = true;
		$recurring_transaction = false;
		$total = $grand_total = 1000;
		$payment_driver_methods = array();
		$offline_payment_offered = $offline_payment = false;
		$show_credit_debit_card_payment_method = $show_paypal_express_checkout_payment_method = $show_pay_with_iyzico_payment_method = false;
		$credit_debit_card = $paypal_express_checkout = $pay_with_iyzico = $iyzico_drawn = $iyzico_offered = false;
		$on_account = $on_account_option = $account;
		$condition = str_replace('pg_payment_checkout_driver_methods($recurring_transaction == TRUE)', 'array()', $condition);

		$results[] = eval('return ' . $condition . ';');
	}

	return $results;
}

function test_coal_the_account_alone_is_a_payment_method()
{
	$opens = 'if a non-recurring or recurring transaction is required and at least one payment method will be outputted';
	$refuses = 'if the order asks for a payment method and none is left, then prepare error';

	foreach (array('get_express_order.php', 'get_order_preview.php') as $file) {
		pg_assert_same(array(true, true), _test_coal_conditions($file, $opens, _test_coal_option()), $file . ': the section opens');
		pg_assert_same(array(false, false), _test_coal_conditions($file, $refuses, _test_coal_option()), $file . ': no "no payment method" error');
		pg_assert_same(array(false, false), _test_coal_conditions($file, $opens, null), $file . ': nothing to pay with');
		pg_assert_same(array(true, true), _test_coal_conditions($file, $refuses, null), $file . ': the error stays without an account');
	}
}
