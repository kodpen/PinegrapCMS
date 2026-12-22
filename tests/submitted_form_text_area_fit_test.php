<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for the submitted form's text area that opens as tall as its
 * text: the field markup marks a plain text area .pg-fit-text (a rich text
 * one is sized by its editor), backend.src.js fits every marked field on the
 * page and on injected markup, and a touch screen draws no resize grip.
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

function test_submitted_form_text_area_is_marked_to_fit()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

	pg_assert_contains("\$fit_class = (\$field['wysiwyg'] == 1) ? '' : ' pg-fit-text';", $source,
		'a plain text area gets the fit class, a rich text one does not');
	pg_assert_contains("'class'=>'form-control' . \$fit_class", $source,
		'the text area carries the fit class');
}

function test_backend_js_fits_marked_text_areas()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_contains('function pgFitTextArea(el)', $source, 'the fitting function exists');
	pg_assert_contains('Math.round(window.innerHeight / 3)', $source, 'a fitted field stops at a third of the window');
	pg_assert_contains("\$(document).on('focus input', 'textarea.pg-fit-text'", $source,
		'a field is fitted again on focus and while typing');
	$init = (string) substr($source, (int) strpos($source, 'function pgInitInjected(scope) {'), 1500);
	pg_assert_contains('pgFitTextAreas($scope);', $init, 'injected markup gets its text areas fitted');
	pg_assert_contains("    pgFitTextAreas(document);\n", $source, 'the page fits its text areas on load');
}

function test_backend_css_drops_the_grip_on_touch()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_same(1, preg_match('/@media \(pointer: coarse\) \{\s*textarea\.pg-fit-text \{\s*resize: none;/', $source),
		'a touch screen draws no resize grip on a fitted field');
}
