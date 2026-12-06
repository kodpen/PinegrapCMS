<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the region content save of the page's edit mode
 * (save_region_content.php): its refusals are translated.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The first argument of every output_error() call of the file.
function region_content_save_test_errors()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/save_region_content.php');
	preg_match_all('/output_error\(\s*([^,;]+?)(?:,|\);)/', $source, $matches);

	return $matches[1];
}

function test_region_content_save_refusals_are_translated()
{
	$errors = region_content_save_test_errors();
	pg_assert_true(count($errors) > 0, 'the save has refusals');

	foreach ($errors as $error) {
		if ($error === "'Query failed.'") {
			continue;
		}

		pg_assert_contains('lang(', $error, 'refusal shown in the user\'s language: ' . $error);
	}
}
