<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A save of the Accounting settings keeps the allowed currencies that had no
 * box to tick: the base currency and a code the store does not list yet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');

function test_settings_currencies_without_a_box_stay()
{
	pg_assert_same(array('USD', 'EUR', 'GBP'), erp_fx_codes_to_store(array(), array(), 'USD,EUR,GBP'), 'a store with only its base currency keeps the list');
	pg_assert_same(array('EUR', 'USD'), erp_fx_codes_to_store(array('EUR'), array('EUR', 'GBP'), 'USD,EUR,GBP'), 'an unticked currency goes, one without a box stays');
	pg_assert_same(array('EUR'), erp_fx_codes_to_store(array('eur', 'EUR', 'XXX', array('GBP')), array('EUR', 'GBP'), ''), 'a posted code the store does not list is not added');
	pg_assert_same(array(), erp_fx_codes_to_store(array(), array('EUR'), 'EUR, e'), 'nothing ticked, nothing else stored');
}
