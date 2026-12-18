<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults the bug hunt of Accounting > Profitability fixed
 * (includes/erp/profitability.php): the channel filter's choices, the
 * address that keeps the period and channel, and the name of the rate row a
 * refused value was typed in.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php');

function test_erp_profitability_channel_choices_keep_the_shown_channel()
{
	// A channel row of an account removed since links to that channel: the
	// filter must show it, not "All channels" over one channel's figures.
	$choices = erp_profitability_channel_choices('marketplace:9', array(4 => 'Trendyol'));

	pg_assert_same(array('', 'web', 'marketplace:4', 'marketplace:9'), array_keys($choices), 'the asked channel is a choice');
	pg_assert_same('Marketplace account #9', $choices['marketplace:9'], 'named as the channel table names it');
	pg_assert_same('All channels', $choices[''], 'all channels first');
	pg_assert_same('Trendyol', $choices['marketplace:4'], 'an account by its name');

	$choices = erp_profitability_channel_choices('marketplace:4', array(4 => 'Trendyol'));
	pg_assert_same(array('', 'web', 'marketplace:4'), array_keys($choices), 'a listed account is not added twice');
	pg_assert_same(array('', 'web'), array_keys(erp_profitability_channel_choices('', array())), 'no accounts');
}

function test_erp_profitability_query_keeps_period_and_channel()
{
	$period = array('from' => '2026-07-01', 'to' => '2026-09-30', 'range' => 'quarter');

	pg_assert_same(array('range' => 'dates', 'from' => '2026-07-01', 'to' => '2026-09-30', 'channel' => 'web'),
		erp_profitability_query($period, 'web'), 'the period as dates and the channel');
	pg_assert_same(array('range' => 'dates', 'from' => '2026-07-01', 'to' => '2026-09-30'),
		erp_profitability_query($period, ''), 'all channels leaves the channel out');
}

function test_erp_profitability_rate_label_names_the_row()
{
	$rows = array(
		'payment' => array(array('key' => 'paypal', 'label' => 'paypal')),
		'shipping' => array(array('key' => '3', 'label' => 'Courier')),
		'marketplace' => array(array('key' => '4', 'label' => 'Trendyol')),
	);

	pg_assert_same('Courier', erp_profitability_rate_label($rows, 'shipping', '3'), 'a shipping method by its name');
	pg_assert_same('Trendyol', erp_profitability_rate_label($rows, 'marketplace', '4'), 'an account by its name');
	pg_assert_same('paypal', erp_profitability_rate_label($rows, 'payment', 'paypal'), 'a payment method');
	pg_assert_same('#8', erp_profitability_rate_label($rows, 'shipping', '8'), 'a key no longer listed');
	pg_assert_same('', erp_profitability_rate_label($rows, 'other', '1'), 'an unknown kind');
}
