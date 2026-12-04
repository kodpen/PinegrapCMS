<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the ADRES cell (column F) of the contacts sheet that Orders > Export
 * for Paraşüt Selected writes (pg_order_parasut_address()): the two billing
 * address lines and the postal code with a space between each, so
 * "Atatürk Cad. No 5" and "Daire 3" no longer reach Paraşüt as
 * "Atatürk Cad. No 5Daire 3".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_parasut_order_address_joins_with_spaces()
{
	pg_assert_same('Atatürk Cad. No 5 Daire 3 34000', pg_order_parasut_address('Atatürk Cad. No 5', 'Daire 3', '34000'), 'both lines and the code');
	pg_assert_same('Atatürk Cad. No 5 34000', pg_order_parasut_address('Atatürk Cad. No 5', '', '34000'), 'no second line');
	pg_assert_same('Atatürk Cad. No 5', pg_order_parasut_address(' Atatürk Cad. No 5 ', null, ''), 'no code, spaces trimmed');
	pg_assert_same('', pg_order_parasut_address('', '', ''), 'nothing');
}

// The export writes the cell from it.
function test_parasut_order_address_used_by_the_export()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_orders.php');

	pg_assert_contains('$billing_combined_address = pg_order_parasut_address($billing_address_1, $billing_address_2, $billing_zip_code);', $source);
}
