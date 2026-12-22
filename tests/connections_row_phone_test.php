<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A connection's row on a phone (assets/css/backend.src.css): its state and
 * its button go below one another when a longer language does not fit both
 * on one line, so the button is never cut.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_connections_row_side_wraps_on_a_phone()
{
	$css = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css'));
	$found = preg_match('/  \.connections-row-side \{\n    order: 3;(.*?)\}/s', $css, $rule);

	pg_assert_same(1, $found, 'the phone rule of the row\'s side');
	pg_assert_contains('flex-wrap: wrap;', $rule[1]);
}
