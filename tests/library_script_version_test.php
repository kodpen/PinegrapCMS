<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the panel's library scripts are fetched again after an update:
 * a browser keeps a script under an address that never changes for as long as
 * the server allows, a week with Pinegrap's own server rules.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An import takes a literal address only, so the bridge names the bundle's
// content; the bridge itself is versioned by the page.
function test_bridge_import_names_the_bootstrap_bundle_it_was_written_for()
{
	$hash = substr(hash('sha256', str_replace("\r\n", "\n", pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/lib/bootstrap-6/js/bootstrap.bundle.min.js'))), 0, 12);

	pg_assert_contains(
		"from '../lib/bootstrap-6/js/bootstrap.bundle.min.js?v=" . $hash . "';",
		pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_bs6_bridge.js'),
		'the bundle changed: write ?v=' . $hash . ' into the import of assets/js/pg_bs6_bridge.js'
	);
}

function test_wysiwyg_editor_script_address_is_versioned()
{
	pg_assert_contains(
		"/assets/lib/ckeditor_4_20/ckeditor.js?v=' . pg_code_editor_asset_version('/assets/lib/ckeditor_4_20/ckeditor.js')",
		pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/editor.php')
	);
}
