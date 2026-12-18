<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the ERP account add and edit screens
 * (includes/erp/account_form.php): figures too large for an integer of
 * kurus and the Turkish state that fills an empty province.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');

// Stands in for the liveform: the builder only reads posted values.
class pg_test_account_hunt_post
{
	public $values = array();

	public function __construct($values)
	{
		$this->values = $values;
	}

	public function get_field_value($name)
	{
		return $this->values[$name] ?? '';
	}
}

// A credit limit is a figure the box can hold: up to the line cap it is
// taken, past it (or past an integer) it is refused instead of being cast
// to a random number on save.
function test_erp_account_credit_limit_fits()
{
	pg_assert_true(erp_account_amount_fits(erp_kurus('1.250,00')));
	pg_assert_true(erp_account_amount_fits(ERP_MAX_LINE_AMOUNT));
	pg_assert_false(erp_account_amount_fits(ERP_MAX_LINE_AMOUNT + 1));
	pg_assert_false(erp_account_amount_fits(erp_kurus('99999999999999999999')), 'twenty digits read as a float');
	pg_assert_false(erp_account_amount_fits(-ERP_MAX_LINE_AMOUNT - 1));
}
