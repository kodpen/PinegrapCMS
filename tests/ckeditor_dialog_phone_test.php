<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rich text editor's dialogs on a phone (backend.src.css for the panel,
 * livesite.src.css for a site page in Edit mode): below 576 px no part of a
 * dialog widens it past the screen. CKEditor draws a dialog as a table, so
 * the Special Character grid made it 430 px wide on a 390 px screen, the
 * Link dialog's fourth tab was cut off and its OK and Cancel footer stopped
 * half way across.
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

// The phone block of the CKEditor dialog rules in $file, '' when missing.
function ckeditor_dialog_phone_test_block($file)
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($css, ".cke_dialog_container .cke_dialog {\n        width: calc(100vw - 16px);");

	if ($start === false) {
		return '';
	}

	$end = strpos($css, "\n}", $start);

	return (string) substr($css, $start, ($end === false) ? strlen($css) : $end - $start);
}

// Both sheets hold the same rules: a site page in Edit mode opens the same
// dialogs as the panel.
function test_ckeditor_dialog_phone_rules()
{
	$rules = array(
		'grid scrolls in its box' => "/\\.cke_dialog \\.cke_dialog_contents_body \\.cke_dialog_ui_html \\{[^}]*max-width: calc\\(100vw - 52px\\);[^}]*overflow-x: auto;/",
		'character cells without side padding' => "/\\.cke_dialog a\\.cke_specialchar \\{[^}]*padding-left: 0;[^}]*padding-right: 0;/",
		'tabs without the 90 px minimum' => "/\\.cke_dialog a\\.cke_dialog_tab \\{[^}]*min-width: 0;/",
		'help text without its 600 px' => "/\\.cke_dialog \\.cke_accessibility_legend \\{[^}]*width: auto;/",
		'footer as wide as the dialog' => "/\\.cke_dialog \\.cke_dialog_contents \\{[^}]*width: 100%;/",
	);

	foreach (array('assets/css/backend.src.css', 'livesite.src.css') as $file) {
		$block = ckeditor_dialog_phone_test_block($file);
		pg_assert_true($block !== '', $file . ' has the phone block');

		foreach ($rules as $what => $pattern) {
			pg_assert_true(preg_match($pattern, $block) === 1, $file . ': ' . $what);
		}
	}
}
