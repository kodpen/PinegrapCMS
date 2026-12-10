<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The record named in an API or MCP 404 ("{var:1} not found."): a label
 * that is a verb as well as a noun in English is a verb in the Turkish
 * shard ("Block" is "Engelle"), so the answer read "Block it not found".
 * Such a record is named by a sentence of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_api_not_found_labels_are_nouns()
{
	// English labels the Turkish shard keeps as a verb.
	$verbs = array('Block', 'Highlight', 'Update');

	$files = array_merge(
		glob(PG_FUNCTIONS_DIR . '/includes/api/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/api/resources/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/workspace/api*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/erp/api*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/translate/api*.php')
	);

	pg_assert_true(count($files) > 10, 'the API files are found');

	foreach ($files as $file) {
		preg_match_all("~api_fail_not_found\\(lang\\('([^']+)'\\)\\)~", (string) file_get_contents($file), $found);

		foreach ($found[1] as $label) {
			pg_assert_false(in_array($label, $verbs, true), basename($file) . ' names a 404 by ' . $label);
		}
	}
}
