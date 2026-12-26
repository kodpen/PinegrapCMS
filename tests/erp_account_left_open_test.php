<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit Account saved after the account changed
 * (includes/erp/account_form.php, edit_erp_account.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
}

function test_an_account_save_puts_the_stored_value_back_for_what_nobody_changed()
{
	$kinds = array('credit_limit' => 'number', 'status' => 'text', 'is_person' => 'number', 'tax_number' => 'text');
	$opened = pg_form_opened_text(array('credit_limit' => '0', 'status' => 'active', 'is_person' => '1', 'tax_number' => ''), $kinds);

	pg_assert_same(array('credit_limit', 'status', 'is_person'), pg_form_opened_untouched($opened,
		array('credit_limit' => 0, 'status' => 'active', 'is_person' => true, 'tax_number' => '7345128907'), $kinds));

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_account.php');
	$asked = strpos($screen, 'erp_account_form_untouched($liveform, $fields)');

	pg_assert_contains("pg_form_opened_field(\$liveform->get_field_value('opened_values'))", $screen);
	pg_assert_same(true, $asked !== false);
	pg_assert_same(true, $asked < strpos($screen, 'erp_account_save('));
}
