<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record's SEO audit on the panel's screens: the analysis the shared
 * checklist draws from a seo_record row (pg_seo_record_analysis()), the
 * Submitted Forms link of the dashboard's Records row, the score a Visitors
 * "Pages and Google" row of a record carries.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/seo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_pages.php');

function seo_record_screens_test_row(array $over = array())
{
	return $over + array(
		'seo_score' => '71',
		'seo_flags' => '0',
		'seo_checked_at' => '1764900000',
		'seo_meta_score' => '80',
		'seo_struct_score' => '64',
		'seo_link_score' => '50',
		'seo_speed_score' => '90',
	);
}

// The four groups come from the stored columns, the score and its time stay.
function test_seo_record_analysis_carries_the_four_groups()
{
	$row = pg_seo_record_analysis(seo_record_screens_test_row());
	$analysis = json_decode($row['seo_analysis'], true);

	pg_assert_same(71, (int) $row['seo_score']);
	pg_assert_same('1764900000', (string) $row['seo_checked_at']);
	pg_assert_same(array('meta' => 80, 'structure' => 64, 'links' => 50, 'speed' => 90), $analysis['groups']);
	pg_assert_true(pg_seo_row_scored($row), 'scored');
}

// A group never measured is left out, as on a page.
function test_seo_record_analysis_leaves_out_missing_groups()
{
	$row = pg_seo_record_analysis(seo_record_screens_test_row(array('seo_link_score' => null, 'seo_speed_score' => null)));
	$analysis = json_decode($row['seo_analysis'], true);

	pg_assert_same(array('meta' => 80, 'structure' => 64), $analysis['groups']);
}

// Each meta problem the flags hold is a line: a missing text fails, a length
// warns; nothing set is one passing line.
function test_seo_record_analysis_lists_the_meta_flags()
{
	$defs = pg_seo_flag_defs();
	$row = pg_seo_record_analysis(seo_record_screens_test_row(array('seo_flags' => (string) ($defs['desc_missing'] | $defs['title_long'] | $defs['no_h1']))));
	$checks = json_decode($row['seo_analysis'], true)['checks'];

	pg_assert_same(2, count($checks), 'structure flags are not meta lines');
	pg_assert_same(array('record_flag', 'fail', $defs['desc_missing']), array($checks[0]['c'], $checks[0]['s'], $checks[0]['d']['flag']));
	pg_assert_same(array('record_flag', 'warn', $defs['title_long']), array($checks[1]['c'], $checks[1]['s'], $checks[1]['d']['flag']));
	pg_assert_same(lang('Description is missing'), pg_seo_check_label($checks[0]));

	$clean = json_decode(pg_seo_record_analysis(seo_record_screens_test_row())['seo_analysis'], true)['checks'];
	pg_assert_same(1, count($clean));
	pg_assert_same('ok', $clean[0]['s']);
	pg_assert_same(lang('The title and description pass every check.'), pg_seo_check_label($clean[0]));
}

// A flag line has no points: its row prints no "earned/weight" figure.
function test_seo_record_checklist_draws_flag_lines_without_points()
{
	$html = pg_seo_render_checklist(pg_seo_record_analysis(seo_record_screens_test_row()));

	pg_assert_contains('71/100', $html);
	pg_assert_contains(h(lang('The title and description pass every check.')), $html);
	pg_assert_false(strpos($html, '0/0') !== false, 'no points figure');
}

// The dashboard's Records row opens Submitted Forms narrowed to the forms
// whose records are audited.
function test_seo_record_list_url_narrows_to_the_forms()
{
	pg_assert_same('view_submitted_forms.php?advanced_filters=false&custom_form=3%2C9', pg_seo_record_list_url(array(9, '3', 9, 0)));
	pg_assert_same('view_submitted_forms.php', pg_seo_record_list_url(array()));
}

// A record's row takes its record's score; a page's row keeps its own, and a
// record never scored shows none.
function test_visitor_pages_rows_take_the_record_scores()
{
	$rows = array(
		'about' => array('score' => 77, 'record_id' => null),
		'blog/a' => array('score' => null, 'record_id' => 12),
		'blog/b' => array('score' => 40, 'record_id' => 13),
	);

	$rows = pg_visitor_pages_with_record_scores($rows, array(12 => 66));

	pg_assert_same(77, $rows['about']['score']);
	pg_assert_same(66, $rows['blog/a']['score']);
	pg_assert_same(null, $rows['blog/b']['score'], 'the drawing page\'s score is not the record\'s');
}

// Analyze HTML on a record the site map no longer lists (made private,
// moved behind a sign-in, left incomplete) clears its audit, as the next
// pass would, rather than leaving the earlier score on its screens.
function test_seo_record_run_clears_a_record_no_longer_public()
{
	$public = array(12 => array('page_id' => 5));

	pg_assert_same('audit', pg_seo_record_run_step(12, $public));
	pg_assert_same('clear', pg_seo_record_run_step(13, $public));
	pg_assert_same('none', pg_seo_record_run_step(0, $public));
}

// A public record whose record page failed to render says why it has no
// score; any other record without one gets the line about going public.
function test_seo_record_unscored_note_names_a_failed_render()
{
	$failed = array(array('code' => 'render_failed', 'severity' => 'notice', 'occurrences' => 1, 'source' => 'document', 'detail' => 'Division by zero'));

	pg_assert_same(pg_seo_issue_label('render_failed', 1, 'Division by zero'), pg_seo_record_unscored_note($failed));
	pg_assert_same(lang('A record gets its SEO score once it is public on its record page and listed in the site map.'), pg_seo_record_unscored_note(array()));
}

// A form whose records the site map lists gets the SEO card and column as a
// content form does, though visitors only submit it (a staff directory);
// a form neither content nor listed gets none.
function test_seo_record_screen_forms_takes_listed_forms_too()
{
	pg_assert_same(array(296, 313), pg_seo_record_screen_forms(array(296, 313, 40), array(296), array(313)));
	pg_assert_same(array(313), pg_seo_record_screen_forms(array('313', 0, -2, 313), array(), array(313)));
	pg_assert_same(array(), pg_seo_record_screen_forms(array(40), array(296), array(313)));
	pg_assert_same(array(), pg_seo_record_screen_forms(array(), array(296), array(313)));
}

// The Submitted Forms list shows the column only while every narrowed form
// has it: the dashboard's Records link narrows to a blog form and a listed
// staff form, and that list carries the column.
function test_seo_record_screen_every_needs_each_narrowed_form()
{
	pg_assert_true(pg_seo_record_screen_every(array(296, 313), array(296), array(313)), 'content and listed');
	pg_assert_true(pg_seo_record_screen_every(array('313', 313), array(), array(313)), 'one listed form');
	pg_assert_true(!pg_seo_record_screen_every(array(296, 40), array(296), array(313)), 'one form neither');
	pg_assert_true(!pg_seo_record_screen_every(array(), array(296), array(313)), 'not narrowed');
}
