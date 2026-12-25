<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a firm and its franchisees: a shop's page edited by somebody who
 * may not delete it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A shop's editor who is not its sender may edit it and not delete it: the
// edit form then has no Delete button, and the page writes no warning.
function test_franchise_edit_form_without_the_delete_right()
{
	$view = file_get_contents(PG_FUNCTIONS_DIR . '/get_form_item_view.php');
	$set = strpos($view, '$output_delete_button = \'\';');
	$given = strpos($view, 'if ($delete_access == TRUE) {');

	pg_assert_true(($set !== false) && ($given !== false) && ($set < $given), 'the button is set for everybody before the right is asked');
}
