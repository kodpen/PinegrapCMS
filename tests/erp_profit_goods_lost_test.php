<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the goods lost in the profit and loss report
 * (includes/erp/profit.php): goods thrown away or missing lower the gross
 * and the net profit.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

function test_erp_profit_goods_lost_lower_the_profit()
{
	$figures = erp_profit_finish(array('sales' => 100000, 'cogs' => 40000, 'goods_lost' => 2500, 'expenses' => 10000) + erp_profit_blank());

	pg_assert_same(57500, $figures['gross'], 'the gross profit falls by the goods lost');
	pg_assert_same(47500, $figures['net'], 'so does the net profit');

	// More was found by a count than was lost.
	$found = erp_profit_finish(array('sales' => 100000, 'goods_lost' => -1000) + erp_profit_blank());
	pg_assert_same(101000, $found['gross'], 'a surplus raises it');
}
