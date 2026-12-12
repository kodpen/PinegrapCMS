<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the markup of the Surveys screens (messages_surveys.php,
 * edit_feedback_survey.php, messages_survey_results.php) that a unit test
 * reaches only in their source: the edit form's default button, the e-mail
 * preview's box, the delay's unit, the empty list's card, the results'
 * tools row and the frequent words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function messages_surveys_screen_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Enter in a text field clicks the form's first submit button; on the edit
// screen that was "Send me a test" in the status column, so Enter saved and
// mailed a test. The form now opens with a hidden Save.
function test_messages_surveys_edit_enter_saves()
{
	$source = messages_surveys_screen_test_source('edit_feedback_survey.php');

	pg_assert_true((bool) preg_match('/id="fs_form">\s*\'\s*\.\s*get_token_field\(\)\s*\.\s*\'\s*<button type="submit" name="submit_save" value="1"/', $source), 'the first submit button of the form is Save');
}

// The preview is an e-mail drawn in light colours: in the dark theme its
// dark text stood on the dark box, unreadable; and the eleven NPS buttons
// ran out of the status column (the page scrolled sideways at 390 px).
function test_messages_surveys_edit_preview_box()
{
	$source = messages_surveys_screen_test_source('edit_feedback_survey.php');

	pg_assert_contains('<div class="pg-card-inner p-4 overflow-x-auto" data-bs-theme="light" style="color-scheme:light;background:var(--pg-surface-1)" aria-hidden="true">\' . $fs_previews', $source, 'light, and scrolls in its box');
}

// The delay's unit shrank beside the number to "s…" / "g…".
function test_messages_surveys_edit_delay_unit_whole()
{
	$source = messages_surveys_screen_test_source('edit_feedback_survey.php');

	pg_assert_contains('<select class="pg-input w-auto flex-shrink-0" name="delay_unit"', $source, 'the unit keeps its width');
}

// The empty list's card had no padding: its sentence touched the border.
function test_messages_surveys_empty_card_padded()
{
	$source = messages_surveys_screen_test_source('messages_surveys.php');

	pg_assert_contains('<div class="pg-card p-5 mb-5"><p class="pg-text-2">', $source, 'padded like the edit cards');
}

// At 390 px the Group by control (seven choices) ran past the screen; in a
// report strip it scrolls sideways in its row as the tools row's do.
function test_messages_surveys_results_group_strip()
{
	$source = messages_surveys_screen_test_source('messages_survey_results.php');

	pg_assert_contains('<div class="pg-report-strip">\' . pg_messages_seg_filter(\'group\'', $source, 'the grouping scrolls in its row');
}

// A select of the tools row is as wide as its longest option: a survey
// with a long name pushed the page to 1,400 px at a 390 px screen.
function test_messages_surveys_results_select_fits()
{
	$css = messages_surveys_screen_test_source('assets/css/backend.src.css');

	pg_assert_true((bool) preg_match('/\.pg-report-field > \.form-control \{\s*min-width: 0;\s*max-width: 100%;/', $css), 'a tools row select never passes its row');
}

// A long word among the frequent words stood on one line past the card and
// the screen (the line is nowrap).
function test_messages_surveys_results_long_word_wraps()
{
	$css = messages_surveys_screen_test_source('assets/css/backend.src.css');

	pg_assert_true((bool) preg_match('/\.pg-gather-line > \.text-break \{\s*min-width: 0;\s*white-space: normal;/', $css), 'a long word breaks inside the card');
}
