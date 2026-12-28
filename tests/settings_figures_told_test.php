<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a save of Site Settings does with a value nobody meant: a figure past
 * its limit is refused instead of cut, and a mistyped proxy address is
 * refused instead of stored.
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

function test_settings_figures_past_the_limit_are_refused()
{
	$refused = function ($post) {
		return array_keys(pg_settings_commerce_figure_refusals($post));
	};

	pg_assert_same(array(), $refused(array()), 'a pane that draws none of them');
	pg_assert_same(array(), $refused(array('ecommerce_offline_payment_cancel_days' => '0', 'ecommerce_gift_card_validity_days' => '', 'ecommerce_surcharge_percentage' => '2.900', 'credit_refund_bonus' => '')), 'off, empty and the stored spelling');
	pg_assert_same(array('ecommerce_offline_payment_cancel_days'), $refused(array('ecommerce_offline_payment_cancel_days' => '300')), '300 days were stored as 255');
	pg_assert_same(array('ecommerce_gift_card_validity_days'), $refused(array('ecommerce_gift_card_validity_days' => '99999')));
	pg_assert_same(array('ecommerce_surcharge_percentage', 'credit_refund_bonus'), $refused(array('ecommerce_surcharge_percentage' => '250', 'credit_refund_bonus' => '101')), 'more than all of it');

	pg_assert_contains('pg_settings_commerce_figure_refusals($_POST)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php'));
}

function test_settings_figures_page_revisions_and_proxies_are_checked_before_a_write()
{
	$features = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/features.save.php');

	pg_assert_true(preg_match("/'page_revisions_keep' => array\(lang\('Revisions Kept per Page or Item'\), 1, PG_PAGE_REVISIONS_KEEP_MAX\)/", $features) === 1, 'the revision boxes have their range');
	pg_assert_true(strpos($features, 'PG_PAGE_REVISIONS_KEEP_MAX') < strpos($features, 'pg_search_tuning_save('), 'asked before the first write');

	$firewall = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/firewall.save.php');

	pg_assert_contains("mark_error('waf_trusted_proxies'", $firewall, 'a mistyped proxy address is refused');
	pg_assert_true(strpos($firewall, "mark_error('waf_trusted_proxies'") < strpos($firewall, 'UPDATE config'), 'before the settings are written');
}
