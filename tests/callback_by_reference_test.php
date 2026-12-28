<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * No array_map() names a function that takes its argument by reference
 * (reset, end, sort …): PHP hands it a value and writes a warning to the
 * error log for every element.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_no_array_map_calls_a_function_that_takes_a_reference()
{
	$found = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/{fn,erp,erp/*,api,panel,workspace}/*.php', GLOB_BRACE)) as $file) {
		if (preg_match('/array_map\(\s*[\'"](?:reset|end|next|prev|r?sort|array_pop|array_shift|settype)[\'"]/', (string) file_get_contents($file))) {
			$found[] = substr($file, strlen(PG_FUNCTIONS_DIR) + 1);
		}
	}

	pg_assert_same(array(), $found, 'array_map() with a function that takes a reference');
}
