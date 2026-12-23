<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An icon in the Products list's yes / no columns, and the one before the
 * Users list's filter, is not read out as the letters of the icon font
 * (pg_product_list_row() in includes/fn/product_list.php, view_users.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_product_list_check_icon_says_yes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

	pg_assert_same(0, preg_match('/<span class="material-icons">/', $source), 'no icon without a name');
	pg_assert_true(strpos($source, "role=\"img\" aria-label=\"' . h(lang('Yes')) . '\">task_alt</span>'") !== false);
}

function test_user_list_filter_icon_is_not_read()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_users.php');

	pg_assert_true(strpos($source, '<label class="input-group-text material-icons" aria-hidden="true" title') !== false);
}
