<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card of the checkout form's answers on View Order and the
 * printed order: get_submitted_form_content_without_form_fields() answers a
 * whole table, and a second table around it made the browser close the
 * page's own containers, so the footer stood at the top of the screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_wine_shop_billing_answers_stand_in_no_second_table()
{
	foreach (array('view_order.php', 'print_order.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(1, preg_match('/\$output_custom_billing_information\s*=\s*\'<.*?;/s', $source, $card), $file);
		pg_assert_contains('$output_custom_billing_form', $card[0], $file);
		pg_assert_same(false, strpos($card[0], '<table>'), $file . ': the answers bring their own table');
	}
}
