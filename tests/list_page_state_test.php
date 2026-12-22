<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests Load More in the Ctrl+K search (backend.src.js): it keeps the
 * keyboard's place and survives a failed page.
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

function list_page_state_script()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
}

function test_command_palette_load_more_keeps_focus()
{
	$js = list_page_state_script();

	pg_assert_contains('<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span class="visually-hidden">\' + t(\'Loading...\') + \'</span>', $js, 'the next page spinner is heard');
	pg_assert_contains('<div class="srch-load-more text-center py-3 fg-secondary" role="status">', $js, 'the next page spinner is a status');
	pg_assert_contains("if (\$oldMore.is(':focus')) {\n                \$oldMore.prevAll('button').first().trigger('focus');", $js, 'the result above Load More holds the focus while the page loads');
	pg_assert_contains('var $first = appendResults(resp.results);', $js, 'appendResults() returns the first new result');
	pg_assert_contains("if (offset > 0) {\n                            \$first.trigger('focus');", $js, 'focus moves to the first new result after Load More');
	pg_assert_contains("\$results.append(\$more);\n                        if (offset > 0 && !(resp.results && resp.results.length)) {\n                            \$more.trigger('focus');", $js, 'a page with no results keeps focus on Load More');
}

function test_command_palette_load_more_failure_recovers()
{
	$js = list_page_state_script();

	pg_assert_contains('function loadMoreFailed(resp) {', $js, 'a later page that fails has its own path');
	pg_assert_contains('currentOffset -= 20;', $js, 'the offset goes back so the same page can be asked again');
	pg_assert_contains("if (offset > 0 && !(resp && resp.status === 'success')) {\n                        loadMoreFailed(resp);\n                        return;", $js, 'a non-success answer at offset > 0 reaches the failure path');
	pg_assert_contains("if (offset > 0) { loadMoreFailed(xhr.responseJSON); } else {", $js, 'a network failure at offset > 0 reaches the failure path');
}

// The box keeps its last query when it closes; on reopening the query is
// selected, so the first key typed starts a new search instead of being
// added to the end of the old one (#8996).
function test_command_palette_reopens_with_the_last_query_selected()
{
	$js = list_page_state_script();

	pg_assert_contains("pgUI.dialog.on(\$modal, 'shown', function () {\n            \$input.focus();\n            \$input.trigger('select');", $js, 'the last query is selected when the box opens');
}
