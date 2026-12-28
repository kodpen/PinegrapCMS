<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two parts drawn in a narrow column: a System Status detail row
 * keeps its status dot beside the first line of a long label (the dot and
 * the words are two grid columns, so no line break falls between them), and
 * a message table's frame always draws its sideways bar, in the panel and
 * on the guest page, so a column clipped by a narrow side panel is seen to
 * scroll.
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

// The declarations of the first rule whose selector is exactly $selector.
function narrow_column_css_test_rule($css, $selector)
{
	if (!preg_match('/(?:^|\n|\})\s*' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $m)) {
		return null;
	}

	return $m[1];
}

function narrow_column_css_test_guest()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/workspace_guest.css');
}

function test_status_row_dot_stays_beside_first_line()
{
	$rule = narrow_column_css_test_rule((string) pg_test_css_bundle_text('assets/css/backend.min.css'), '.pg-job-panel-text:has(> .pg-health-dot:first-child)');

	pg_assert_true($rule !== null, 'a label led by its dot has its own rule');
	pg_assert_true(strpos($rule, 'display: grid') !== false, 'the dot and the words are laid out as a grid');
	pg_assert_true(strpos($rule, 'grid-template-columns: auto minmax(0, 1fr)') !== false, 'the words wrap in their own column, under themselves');
}

function test_message_table_frame_draws_its_bar()
{
	$sheets = array(
		'panel' => (string) pg_test_css_bundle_text('assets/css/backend.min.css'),
		'guest' => narrow_column_css_test_guest(),
	);

	foreach ($sheets as $name => $css) {
		$bar = narrow_column_css_test_rule($css, '.ws-table-wrap::-webkit-scrollbar');
		pg_assert_true($bar !== null && strpos($bar, 'height: 6px') !== false, $name . ': the sideways bar is styled, so Chromium and Safari always draw it');

		$thumb = narrow_column_css_test_rule($css, '.ws-table-wrap::-webkit-scrollbar-thumb');
		pg_assert_true($thumb !== null && strpos($thumb, 'var(--pg-scrollbar-thumb)') !== false, $name . ': the thumb reads the scrollbar token');

		pg_assert_true(strpos($css, '@supports not selector(::-webkit-scrollbar)') !== false, $name . ': Firefox takes the standard pair only where the WebKit rules are unknown');
	}

	pg_assert_true(strpos(narrow_column_css_test_guest(), '--pg-scrollbar-thumb:') !== false, 'the guest page defines the scrollbar token');
}

// A job card's head: the state's pill goes to a line of its own rather than
// leave its title a few letters.
function test_assist_card_head_keeps_room_for_its_title()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend_ws_assist.src.css');

	pg_assert_contains('flex-wrap: wrap', (string) narrow_column_css_test_rule($css, '.ws-assist-head'));
	pg_assert_same(1, preg_match('/\n  \.ws-assist-title \{\s*flex: 1 1 11rem;/', $css));
}

// A submitted form's card: one long label took the whole width and left the
// values of every field one letter a line.
function test_form_card_label_leaves_room_for_the_values()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains('grid-template-columns: fit-content(40%) minmax(0, 1fr)', (string) narrow_column_css_test_rule($css, '.ws-form-card-fields'), 'the label stops at two fifths and the value takes the rest');
	pg_assert_contains('overflow-wrap: anywhere', (string) narrow_column_css_test_rule($css, '.ws-form-card-fields dt'), 'a label without a space wraps too');

	// The slash commands' preview holds column names a person wrote.
	pg_assert_contains('grid-template-columns: fit-content(40%) minmax(0, 1fr)', (string) narrow_column_css_test_rule($css, '.ws-preview dl'), 'the preview card alike');
	pg_assert_contains('overflow-wrap: anywhere', (string) narrow_column_css_test_rule($css, '.ws-preview dt'));
}
