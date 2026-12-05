<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kind of a design template's product
 * (_pg_tpl_product_kind() in includes/fn/designer.php): a plain product is
 * taxed and shipped and keeps the column's own selection type; a product
 * that says 'shippable' => false is not shipped; a gift that says
 * 'donation' => true takes the donation selection type, so the visitor
 * types the amount, and is neither taxed nor shipped, whatever else it says.
 * The column's values are the ones the product screen offers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_tpl_product_kind_plain_and_not_shipped()
{
	pg_assert_same(array('selection_type' => '', 'taxable' => '1', 'shippable' => '1'),
		_pg_tpl_product_kind(array('sku' => 'A-1')), 'a plain product is taxed and shipped');
	pg_assert_same(array('selection_type' => '', 'taxable' => '1', 'shippable' => '0'),
		_pg_tpl_product_kind(array('sku' => 'T-1', 'shippable' => false)), 'a ticket is not shipped');
	pg_assert_same('1', _pg_tpl_product_kind(array('shippable' => true))['shippable'], 'shippable true ships');
	pg_assert_same('1', _pg_tpl_product_kind('not an array')['shippable'], 'a broken entry is a plain product');
}

function test_tpl_product_kind_donation()
{
	$gift = array('selection_type' => 'donation', 'taxable' => '0', 'shippable' => '0');
	pg_assert_same($gift, _pg_tpl_product_kind(array('sku' => 'CH-GENERAL', 'donation' => true)), 'a gift');
	pg_assert_same($gift, _pg_tpl_product_kind(array('donation' => true, 'shippable' => true)), 'a gift is never shipped');
	pg_assert_same('', _pg_tpl_product_kind(array('donation' => false))['selection_type'], 'donation false is a plain product');
	// The selection type is one the product screen offers, the one the cart
	// and the order read as a typed amount.
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');
	pg_assert_contains("'donation' => lang('Donation')", $src, 'the product screen offers the donation type');
}

// 'gift_card' => array('subject', 'body') sells a gift card: the product
// screen's Gift Card switch on, its plain-text e-mail, never shipped or
// taxed; any other product gets no such column.
function test_tpl_product_gift_card_columns()
{
	pg_assert_same(array(), _pg_tpl_gift_card_columns(array('sku' => 'A-1')), 'a plain product');
	pg_assert_same(array(), _pg_tpl_gift_card_columns(array('gift_card' => true)), 'a flag without its e-mail is no card');
	pg_assert_same(array(), _pg_tpl_gift_card_columns('not an array'), 'a broken entry');
	$card = _pg_tpl_gift_card_columns(array('sku' => 'G-50', 'shippable' => true,
		'gift_card' => array('subject' => 'Your card ^^code^^', 'body' => 'Code: ^^code^^')));
	pg_assert_same(array(
		'gift_card'               => '1',
		'shippable'               => '0',
		'taxable'                 => '0',
		'gift_card_email_subject' => 'Your card ^^code^^',
		'gift_card_email_format'  => 'plain_text',
		'gift_card_email_body'    => 'Code: ^^code^^',
	), $card, 'a gift card: its e-mail, not shipped, not taxed');
	// The catalog maker lays the columns over the product it builds, so the
	// zones follow the card's own shipping column.
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains('_pg_tpl_gift_card_columns($p), _pg_tpl_recurring_columns($p));', $src, 'the catalog maker applies the card and recurring columns');
	pg_assert_contains("\$ships = \$product['shippable'] === '1';", $src, 'zones follow the merged shipping column');
}

// 'recurring' => array('period', 'payments') sells a subscription: the
// product screen's Recurring switch on, a period of its list, the number of
// payments (0: until cancelled), the first charge on the order day and a
// schedule the customer cannot change; any other product gets no column.
function test_tpl_product_recurring_columns()
{
	pg_assert_same(array(), _pg_tpl_recurring_columns(array('sku' => 'A-1')), 'a plain product');
	pg_assert_same(array(), _pg_tpl_recurring_columns(array('recurring' => true)), 'a flag without a period is not recurring');
	pg_assert_same(array(), _pg_tpl_recurring_columns(array('recurring' => array('period' => 'Daily'))), 'a period outside the list');
	pg_assert_same(array(), _pg_tpl_recurring_columns('not an array'), 'a broken entry');
	pg_assert_same(array(
		'recurring'                               => '1',
		'payment_period'                          => 'Monthly',
		'number_of_payments'                      => 0,
		'start'                                   => 0,
		'recurring_schedule_editable_by_customer' => '0',
	), _pg_tpl_recurring_columns(array('sku' => 'M-1', 'recurring' => array('period' => 'Monthly'))), 'monthly until cancelled');
	pg_assert_same(12, _pg_tpl_recurring_columns(array('recurring' => array('period' => 'Yearly', 'payments' => 12)))['number_of_payments'], 'a set number of payments');
	pg_assert_same(0, _pg_tpl_recurring_columns(array('recurring' => array('period' => 'Weekly', 'payments' => -3)))['number_of_payments'], 'a negative count is no end');
	// Every period is one the product screen and the column offer.
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	foreach (array('Monthly', 'Weekly', 'Every Two Weeks', 'Twice every Month', 'Every Four Weeks', 'Quarterly', 'Twice every Year', 'Yearly') as $period) {
		pg_assert_contains("\$payment_periods[] = '" . $period . "';", $src, 'the product screen offers ' . $period);
		pg_assert_same($period, _pg_tpl_recurring_columns(array('recurring' => array('period' => $period)))['payment_period'], $period . ' is kept');
	}
}
