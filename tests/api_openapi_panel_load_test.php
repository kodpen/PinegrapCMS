<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The API Docs screen builds the OpenAPI document outside the API entry
 * (api_docs.php?openapi=1) and loads every resource file for its declarations
 * (api_openapi_load_declarations()). A file whose gate lets only the API entry
 * in ends that request without a word: the downloaded document is empty.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_api_openapi_panel_load_every_resource_gate_lets_the_panel_in()
{
	$refusing = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/api/resources/*.php') as $file) {

		// The gate is the first condition of the file that ends in exit.
		if (!preg_match('/^if \((.*)\) \{\s*exit;/m', (string) file_get_contents($file), $gate) || (strpos($gate[1], "'PG_API_PANEL'") === false)) {
			$refusing[] = basename($file);
		}
	}

	pg_assert_same(array(), $refusing);
}
