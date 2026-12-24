<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Guards that a [[...]] conditional without an else part ("||") is read
 * without a warning on the classic list and item views: preg_match_all()
 * leaves an unmatched last group out of the row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_form_view_conditional_without_an_else_part()
{
	foreach (array('get_form_list_view.php', 'get_form_item_view.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(1, preg_match("/preg_match_all\('([^\n]+)', \\$[^\n]+, \\\$conditionals, PREG_SET_ORDER\);/", $source, $call), $file . ' reads its conditionals');
		preg_match_all(str_replace('\\\\', '\\', $call[1]), '[[a ^^title^^ b]] [[c ^^name^^||none]]', $rows, PREG_SET_ORDER);
		pg_assert_false(isset($rows[0][4]), 'no else part, no fourth group');
		pg_assert_same('none', $rows[1][4]);

		pg_assert_contains("\$negative_string = \$conditional[4] ?? '';", $source);
		pg_assert_same(0, substr_count($source, '= $conditional[4];'), $file . ' reads a missing else part as empty');
	}
}
