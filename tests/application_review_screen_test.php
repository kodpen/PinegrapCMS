<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Markup of the application programme's screens that no other test draws:
 * the tables of its Applications, Decisions and Report tabs, the Reviewers tab's
 * rows, the Set-up tab's criterion rows and the scoring screen of "My
 * reviews" and an outside juror's page. Each holds a fault seen at 390 px
 * or on a card; the source is read, as the screens need a database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _application_review_screen_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// .table carries a 3rem top margin for a table on the page; in a .pg-card
// (not a .card) it stood as an empty band above the header row.
function test_application_review_screen_card_tables_start_at_the_card_edge()
{
	preg_match_all('/<table class="table[^"]*"/', _application_review_screen_source('edit_application_program.php'), $tables);

	pg_assert_same(3, count($tables[0]), 'the Applications, Decisions and Report tables');

	foreach ($tables[0] as $table) {
		pg_assert_contains(' mt-0', $table, $table);
	}
}

// A reviewer's name is a <strong>: inline, it ignored the row title's
// ellipsis, so a long outside juror's name ran out of the Reviewers card and
// the page scrolled sideways at 390 px.
function test_application_review_screen_reviewer_name_is_cut_inside_its_row()
{
	pg_assert_contains('<strong class="pg-list-row-title d-block">\' . h($reviewer[\'display\'])', _application_review_screen_source('edit_application_program.php'), 'the Reviewers tab row');
}

// The scoring screen of "My reviews" and of an outside juror's page cut a
// long criterion's name with an ellipsis: the reviewer could not read what
// they scored. The name wraps beside its weight.
function test_application_review_screen_criterion_name_wraps()
{
	pg_assert_contains('<div class="pg-list-row-head-wrap d-flex align-items-baseline gap-2 mb-2"><strong class="pg-list-row-title flex-grow-1" id="mr_c_', _application_review_screen_source('includes/fn/application_my_reviews.php'), 'the scoring screen');
}

// A number field keeps its own width (about 8rem), so at 390 px the
// criterion's weight took the row and its name shrank to a few letters.
function test_application_review_screen_criterion_weight_is_narrow()
{
	pg_assert_contains('<span class="pg-input pg-ap-weight"><input type="number"', _application_review_screen_source('edit_application_program.php'), 'the Set-up tab criterion row');
	pg_assert_contains('.pg-ap-weight {', _application_review_screen_source('assets/css/backend.src.css'), 'its width');
}

// A Report card with no rows drew its empty words in a cell spanning a
// table wider than a phone: at 390 px they sat off screen and the card
// showed an empty table. With no rows the card says them under its title.
function test_application_review_screen_empty_report_card_says_so_on_a_phone()
{
	$source = _application_review_screen_source('edit_application_program.php');

	pg_assert_contains('if ($rows === \'\') {', $source, 'the empty case is its own');
	pg_assert_contains('return \'<p class="pg-text-meta px-5 pb-5 mb-0">\' . h($empty) . \'</p>\';', $source, 'the words under the title');
}

// Categories are the form's own choices, as many and as long as they come:
// on a phone their switch ran past the screen's edge and the whole page
// scrolled sideways.
function test_application_review_screen_category_switch_wraps_on_a_phone()
{
	pg_assert_contains('<span class="pg-seg pg-seg-wrap" role="group" aria-label="\' . h(lang(\'Categories\'))', _application_review_screen_source('edit_application_program.php'));
}

// The empty words of the Applications and Decisions tables were centred in a cell
// as wide as the table, so a phone cut them in the middle.
function test_application_review_screen_empty_tables_begin_at_the_edge()
{
	pg_assert_same(0, preg_match('/colspan="[0-9]" class="[^"]*text-center/', _application_review_screen_source('edit_application_program.php')));
}
