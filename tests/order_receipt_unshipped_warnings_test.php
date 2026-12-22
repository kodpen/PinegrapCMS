<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the warnings the HTML order receipt and the order preview wrote
 * for items that are not shipped. Those items sit under ship to 0, which has no
 * ship_tos row, and both pages read the recipient's columns from that missing
 * row: 21 warnings for every copy drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The recipient loop's own read of the ship_tos row, up to its last column.
function order_receipt_unshipped_test_read($file)
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$loop = strpos($source, 'foreach ($ship_tos as $ship_to_id) {');
	$end = strpos($source, "\$ship_to_offer_id = \$row['offer_id'];", (int) $loop);

	pg_assert_true($loop !== false && $end !== false, $file . ' recipient loop');

	return substr($source, (int) $loop, (int) $end - (int) $loop);
}

// Items that are not shipped have no recipient: every column is null, the
// value the missing row gave, before the first one is read.
function test_order_receipt_and_preview_unshipped_items_have_an_empty_recipient()
{
	foreach (array('get_order_receipt.php', 'get_order_preview.php') as $file) {
		$read = order_receipt_unshipped_test_read($file);
		$fallback = strpos($read, "\$row = mysqli_fetch_assoc(\$result) ?: array_fill_keys(array_column(mysqli_fetch_fields(\$result), 'name'), null);");

		pg_assert_true($fallback !== false, $file . ' empty recipient');
		pg_assert_true($fallback !== false && $fallback < strpos($read, "\$ship_to_name = \$row['ship_to_name'];"), $file . ' before the columns are read');
		pg_assert_same(0, substr_count($read, "\$row = mysqli_fetch_assoc(\$result);"), $file . ' no unguarded read');
	}
}
