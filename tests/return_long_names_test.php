<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a stock code without a space wraps in the lines of the return
 * screens, so the quantity to give back stays in the card.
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

function test_return_long_names_wrap_in_the_lines()
{
	$screens = array('pinegrap/add_return.php' => "\$line['name']", 'pinegrap/view_return.php' => "\$item['name']");

	foreach ($screens as $file => $name) {
		pg_assert_contains(
			'<td class="text-break" style="min-width:6.5rem">\' . h((string) ' . $name . ')',
			pg_test_read_source($file),
			$file . ': the product cell'
		);
	}
}
