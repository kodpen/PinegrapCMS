<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_ckeditor_safety_config() (includes/fn/editor.php): the rich
 * text editor asks no outside host about its version, and an iframe the
 * IFrame dialog writes or an editor loads keeps working as a map or video
 * embed under CKEditor 4.21+'s sandbox (config.iframe_attributes).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The version check (a request to CKSource and a "not secure" notice) is off.
function test_ckeditor_safety_config_version_check_off()
{
	pg_assert_true(strpos(pg_ckeditor_safety_config(), 'versionCheck: false,') !== false, 'versionCheck is off');
}

// An iframe without its own sandbox gets one that keeps maps and videos
// playing: scripts, its own origin, popups (open on YouTube or Maps) and
// full screen.
function test_ckeditor_safety_config_iframe_sandbox()
{
	$out = pg_ckeditor_safety_config();
	pg_assert_true(strpos($out, 'iframe_attributes: function (iframe) {') !== false, 'iframe_attributes is a function');

	foreach (array('allow-scripts', 'allow-same-origin', 'allow-popups', 'allow-popups-to-escape-sandbox', 'allow-presentation', 'allow-forms') as $token) {
		pg_assert_true(strpos($out, $token) !== false, $token . ' is allowed');
	}

	pg_assert_true(strpos($out, 'allow-top-navigation') === false, 'an embed may not navigate the page');
}

// An iframe that already carries a sandbox keeps it as written.
function test_ckeditor_safety_config_keeps_written_sandbox()
{
	pg_assert_true(strpos(pg_ckeditor_safety_config(), 'iframe.attributes.sandbox !== undefined') !== false, 'a written sandbox is kept');
}

// The editor's config object carries the settings.
function test_ckeditor_safety_config_in_editor_code()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/editor.php');
	pg_assert_true(strpos($code, "' . pg_ckeditor_safety_config() . '") !== false, 'get_wysiwyg_editor_code() prints it');
}
