<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Courses screen's side (includes/fn/courses_admin.php): who
 * may open it, a posted course and its lessons read and checked, the
 * problems a course is named with, a lesson outside the folder gating
 * nothing, a learner's row and the learners' CSV rows. The runner has no
 * connection, so only the pure functions are called.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/courses_admin.php');

function _courses_admin_test_post(array $extra = array())
{
	return array_merge(array(
		'name'              => '  Photography   basics ',
		'folder_id'         => '7',
		'classroom_page_id' => '40',
		'in_order'          => '1',
		'lesson_id'         => array('3', '0', '0'),
		'lesson_page'       => array('41', '0', '42'),
		'lesson_days'       => array('0', '5', '7'),
		'lesson_quiz'       => array('0', '0', '90'),
		'lesson_score'      => array('', '', '70'),
	), $extra);
}

function test_courses_admin_staff_allowed()
{
	pg_assert_true(pg_course_staff_allowed(array('role' => 0)), 'an administrator');
	pg_assert_true(pg_course_staff_allowed(array('role' => 2)), 'a manager');
	pg_assert_false(pg_course_staff_allowed(array('role' => 3)), 'a user');
	pg_assert_false(pg_course_staff_allowed(array()), 'no role');
}

function test_courses_admin_input_reads_course_and_lessons()
{
	$input = pg_course_input(_courses_admin_test_post());

	pg_assert_same(array(), $input['errors'], 'no errors');
	pg_assert_same('Photography basics', $input['course']['name'], 'the name is trimmed and its spaces folded');
	pg_assert_same(7, $input['course']['folder_id'], 'the folder');
	pg_assert_same(1, $input['course']['in_order'], 'lessons in order');
	pg_assert_same(0, $input['course']['certificate'], 'no certificate when not posted');
	pg_assert_same(2, count($input['lessons']), 'a row without a page is skipped');
	pg_assert_same(array(1, 2), array_column($input['lessons'], 'sort_order'), 'numbered in the order shown');
	pg_assert_same(3, $input['lessons'][0]['id'], 'a kept lesson keeps its id');
	pg_assert_same(0, $input['lessons'][0]['quiz_pass_score'], 'no quiz: score 0');
	pg_assert_same(90, $input['lessons'][1]['quiz_page_id'], 'the quiz page');
	pg_assert_same(70, $input['lessons'][1]['quiz_pass_score'], 'the score needed');
	pg_assert_same(7, $input['lessons'][1]['open_days'], 'the days of the third row, not of the skipped one');
}

function test_courses_admin_input_refuses_bad_values()
{
	$input = pg_course_input(_courses_admin_test_post(array('name' => ' ', 'folder_id' => '0')));
	pg_assert_true(isset($input['errors']['name']), 'a name is needed');
	pg_assert_true(isset($input['errors']['folder_id']), 'a folder is needed');

	$input = pg_course_input(_courses_admin_test_post(array('lesson_page' => array('41', '0', '41'))));
	pg_assert_true(isset($input['errors']['lessons']), 'a page twice is refused');

	$input = pg_course_input(_courses_admin_test_post(array('lesson_score' => array('', '', '0'))));
	pg_assert_true(isset($input['errors']['lessons']), 'a quiz lesson with score 0 is refused');

	$input = pg_course_input(_courses_admin_test_post(array('lesson_score' => array('', '', '101'))));
	pg_assert_true(isset($input['errors']['lessons']), 'a score over 100 is refused');

	$input = pg_course_input(_courses_admin_test_post(array('lesson_days' => array('-1', '0', '0'))));
	pg_assert_true(isset($input['errors']['lessons']), 'negative days are refused');

	$input = pg_course_input(_courses_admin_test_post(array('lesson_days' => array((string) (PG_COURSE_OPEN_DAYS_MAX + 1), '0', '0'))));
	pg_assert_true(isset($input['errors']['lessons']), 'too many days are refused');

	$input = pg_course_input(_courses_admin_test_post(array('lesson_quiz' => array('0', '0', '0'), 'lesson_score' => array('', '', '55'))));
	pg_assert_same(array(), $input['errors'], 'a score without a quiz is not asked');
	pg_assert_same(0, $input['lessons'][1]['quiz_pass_score'], 'and is not kept');
}

function test_courses_admin_lesson_in_folder()
{
	pg_assert_true(pg_course_lesson_in_folder(7, 7), 'right in the folder');
	pg_assert_false(pg_course_lesson_in_folder(8, 7), 'in another folder');
	pg_assert_false(pg_course_lesson_in_folder(0, 7), 'a page that is gone');
	pg_assert_false(pg_course_lesson_in_folder(0, 0), 'a course without a folder');
}

function test_courses_admin_problems()
{
	$course = array('folder_id' => 7, 'classroom_page_id' => 40);
	$lessons = array(array('id' => 1, 'page_id' => 41), array('id' => 2, 'page_id' => 42));
	$folders = array(40 => 7, 41 => 7, 42 => 7);

	pg_assert_same(array(), pg_course_problems($course, 'private', $lessons, $folders), 'a working course has none');

	$codes = array_column(pg_course_problems($course, 'public', $lessons, $folders), 'code');
	pg_assert_same(array('folder_not_private'), $codes, 'a public folder');
	pg_assert_true(pg_course_problem_blocks(array('code' => 'folder_not_private')), 'which closes nothing');

	$codes = array_column(pg_course_problems($course, '', $lessons, $folders), 'code');
	pg_assert_same(array('folder_gone'), $codes, 'a deleted folder');

	$problems = pg_course_problems($course, 'private', $lessons, array(40 => 7, 41 => 9));
	pg_assert_same(array('lesson_outside', 'lesson_outside'), array_column($problems, 'code'), 'a page moved away and a page deleted');
	pg_assert_same(array(41, 42), array_column($problems, 'page_id'), 'each names its page');
	pg_assert_false(pg_course_problem_blocks($problems[0]), 'one lesson does not stop the course');

	$codes = array_column(pg_course_problems(array('folder_id' => 7, 'classroom_page_id' => 0), 'private', array(), array()), 'code');
	pg_assert_same(array('no_lessons', 'no_classroom'), $codes, 'no lessons and no classroom');

	$codes = array_column(pg_course_problems($course, 'private', $lessons, array(40 => 3, 41 => 7, 42 => 7)), 'code');
	pg_assert_same(array('classroom_outside'), $codes, 'a classroom page in another folder');

	foreach (array('folder_gone', 'folder_not_private', 'no_lessons', 'no_classroom', 'classroom_outside', 'lesson_outside') as $code) {
		pg_assert_true(pg_course_problem_text(array('code' => $code, 'page_id' => 41), 'Week 1') !== '', $code . ' is said in a sentence');
	}

	pg_assert_contains('Week 1', pg_course_problem_text(array('code' => 'lesson_outside', 'page_id' => 41), 'Week 1'), 'the sentence names the page');
}

function test_courses_admin_learner_row()
{
	$member = array('user_id' => '5', 'username' => 'ayse', 'email' => 'ayse@example.com');
	$order_at = strtotime('2026-11-02 15:00:00');

	$row = pg_course_learner_row($member, array('done' => '3', 'first_open_at' => '0', 'completed_at' => '0', 'last_at' => '1700000000'), $order_at, 4);
	pg_assert_same('2026-11-02', $row['enrolled'], 'enrolled on the first order\'s day');
	pg_assert_same(3, $row['done'], 'three done');
	pg_assert_same(4, $row['lessons'], 'of four');

	$row = pg_course_learner_row($member, array('done' => '9', 'first_open_at' => (string) strtotime('2026-11-05 10:00:00')), 0, 4);
	pg_assert_same('2026-11-05', $row['enrolled'], 'given by hand: the first open\'s day');
	pg_assert_same(4, $row['done'], 'never more done than lessons');

	$row = pg_course_learner_row($member, array('first_open_at' => (string) strtotime('2026-10-28 10:00:00')), $order_at, 4);
	pg_assert_same('2026-10-28', $row['enrolled'], 'opened before buying: the first open\'s day');

	$row = pg_course_learner_row($member, array(), 0, 4);
	pg_assert_same('', $row['enrolled'], 'not enrolled yet');
	pg_assert_same(0, $row['done'], 'nothing done');
}

function test_courses_admin_learners_read_parent_grants()
{
	// A member given a parent folder of the course's folder has the course
	// (check_private_access() walks the parents): the learners list reads
	// the grant on every folder of the chain, private access only.
	$sql = pg_course_member_acl_sql(array(12, 7, 3));
	pg_assert_contains("aclfolder_folder IN ('12', '7', '3')", $sql, 'the course folder and its parents');
	pg_assert_contains("aclfolder_rights = '1'", $sql, 'private access only');
	pg_assert_same('(1 = 0)', pg_course_member_acl_sql(array()), 'no folder matches nothing');
	pg_assert_same('(1 = 0)', pg_course_member_acl_sql(array(0, -4)), 'no real folder matches nothing');
}

function test_courses_admin_learners_count_counted_lessons()
{
	// The learners list counts the lessons the member side counts: a
	// lesson whose page left the folder is neither a lesson nor a done one.
	$sql = pg_course_learner_done_sql(array(3, 4));
	pg_assert_contains("kind = '" . PG_COURSE_KIND_DONE . "'", $sql, 'done rows');
	pg_assert_contains("lesson_id IN ('3', '4')", $sql, 'of the counted lessons only');
	pg_assert_same('0', pg_course_learner_done_sql(array()), 'no counted lesson: nothing done');
}

function test_courses_admin_learners_csv_rows()
{
	$rows = pg_course_learners_csv_rows(array(array(
		'user_id' => 5, 'name' => '=HYPERLINK("x")', 'email' => 'a@example.com', 'enrolled' => '2026-11-02', 'access_ends' => '2027-01-31',
		'done' => 2, 'lessons' => 4, 'last_at' => 0, 'completed_at' => 0,
	)));

	pg_assert_same(2, count($rows), 'a heading row and one learner');
	pg_assert_same(8, count($rows[0]), 'eight columns');
	pg_assert_same('2027-01-31', $rows[1][3], 'the last day of the access');
	pg_assert_same('=HYPERLINK("x")', $rows[1][0], 'the cell is left for csv_cell() to guard');
	pg_assert_same(array('2', '4', '', ''), array_slice($rows[1], 4), 'figures, and no times for none');
	pg_assert_same('\'=HYPERLINK(""x"")', csv_cell($rows[1][0]), 'the writer guards a formula');
}

// A browser leaves a disabled field out of the post. Every lesson row must
// post one value to each of the five parallel lists, or a quiz lesson after
// a lesson without one reads another row's score (or none, and the save is
// refused).
function test_courses_admin_lesson_row_posts_every_list()
{
	$plain = pg_course_lesson_row_html(array('id' => 3, 'page_id' => 41, 'open_days' => 0, 'quiz_page_id' => 0, 'quiz_pass_score' => 0), '<option value="41">A</option>', '<option value="0">No quiz</option>');
	$quiz = pg_course_lesson_row_html(array('id' => 4, 'page_id' => 42, 'open_days' => 7, 'quiz_page_id' => 90, 'quiz_pass_score' => 70), '<option value="42">B</option>', '<option value="90">Quiz</option>');

	foreach (array('lesson_id', 'lesson_page', 'lesson_days', 'lesson_quiz', 'lesson_score') as $list) {
		pg_assert_same(1, substr_count($plain, 'name="' . $list . '[]"'), 'a lesson without a quiz posts ' . $list);
		pg_assert_same(1, substr_count($quiz, 'name="' . $list . '[]"'), 'a quiz lesson posts ' . $list);
	}

	pg_assert_false((bool) preg_match('/<(input|select)\b[^>]*\bname="lesson_[a-z]+\[\]"[^>]*\sdisabled\b/', $plain), 'no posted field of a lesson without a quiz is disabled');
	pg_assert_contains('readonly', $plain, 'its score field cannot be typed in');
	pg_assert_contains('value="70"', $quiz, 'a quiz lesson shows its score');
	pg_assert_false(strpos($quiz, 'readonly') !== false, 'and can change it');

	// What the browser then posts for the two rows reads back right.
	$input = pg_course_input(array(
		'name' => 'Course', 'folder_id' => '7',
		'lesson_id' => array('3', '4'), 'lesson_page' => array('41', '42'), 'lesson_days' => array('0', '7'),
		'lesson_quiz' => array('0', '90'), 'lesson_score' => array('', '70'),
	));
	pg_assert_same(array(), $input['errors'], 'the save is not refused');
	pg_assert_same(70, $input['lessons'][1]['quiz_pass_score'], 'the quiz lesson keeps its own score');
}

// output_header() prints its heading as markup, so a course's name, typed by
// staff, is escaped before it goes there; the title and the breadcrumb escape
// their own text.
function test_courses_admin_editor_heading_escapes_the_name()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_course.php');

	pg_assert_contains('\'heading\' => h($course_title)', $source, 'the heading is the escaped name');
	pg_assert_false((bool) preg_match('/\'heading\'\s*=>\s*\$course_title/', $source), 'never the raw name');
}

// A lesson's quiz is offered on the editor even when its page is no longer a
// quiz form or was deleted: otherwise the select shows "No quiz" for a lesson
// that still asks one, and the next save drops the quiz without a word.
function test_courses_admin_quiz_choices_keep_the_stored_quiz()
{
	$quizzes = array(90 => 'Final quiz', 91 => 'Week quiz');

	pg_assert_same($quizzes, pg_course_quiz_choices($quizzes, array(), array()), 'the quiz forms alone');
	pg_assert_same($quizzes, pg_course_quiz_choices($quizzes, array(90 => 'Final quiz'), array(90, 0)), 'a stored quiz form is not repeated');

	$choices = pg_course_quiz_choices($quizzes, array(95 => 'Old survey'), array(95, 96));
	pg_assert_same('Old survey', $choices[95] ?? null, 'a page whose form is no longer a quiz stays on offer');
	pg_assert_true(isset($choices[96]) && ($choices[96] !== ''), 'a deleted quiz page stays on offer, named');
	pg_assert_same(array(90, 91, 95, 96), array_keys($choices), 'the quiz forms first');
}

// A quiz lesson whose quiz page is no longer a quiz form, or was deleted,
// can never be done: no submission gets a score. It is named, as the one
// lesson it holds back (and with "Lessons in order" every lesson after it).
function test_courses_admin_problems_name_a_quiz_that_is_gone()
{
	$course = array('folder_id' => 7, 'classroom_page_id' => 40);
	$folders = array(40 => 7, 41 => 7, 42 => 7);
	$lessons = array(
		array('id' => 1, 'page_id' => 41, 'quiz_page_id' => 0),
		array('id' => 2, 'page_id' => 42, 'quiz_page_id' => 90),
	);

	pg_assert_same(array(), pg_course_problems($course, 'private', $lessons, $folders, array(90 => 'Quiz')), 'a quiz form that is one');
	pg_assert_same(array(), pg_course_problems($course, 'private', $lessons, $folders), 'quizzes not read: nothing said');

	$problems = pg_course_problems($course, 'private', $lessons, $folders, array(91 => 'Other quiz'));
	pg_assert_same(array('quiz_gone'), array_column($problems, 'code'), 'a quiz that is no longer one');
	pg_assert_same(42, $problems[0]['page_id'], 'it names the lesson');
	pg_assert_false(pg_course_problem_blocks($problems[0]), 'one lesson does not stop the course');
	pg_assert_contains('Week 2', pg_course_problem_text($problems[0], 'Week 2'), 'said in a sentence naming the lesson');
}

// A course's folder that is no longer private (its access was changed after
// the course was made) stays on offer in the editor's folder select, named
// as such: otherwise the select shows "Choose a folder", the folder's pages
// are hidden from "Add lesson" and no save of the course goes through until
// another folder is chosen.
function test_courses_admin_folder_choices_keep_the_stored_folder()
{
	$folders = array(7 => 'Academy', 8 => 'Members');

	pg_assert_same($folders, pg_course_folder_choices($folders, 0, ''), 'a new course');
	pg_assert_same($folders, pg_course_folder_choices($folders, 7, 'Academy'), 'a private folder is not repeated');
	pg_assert_same($folders, pg_course_folder_choices($folders, 9, null), 'a deleted folder is not offered');

	$choices = pg_course_folder_choices($folders, 9, 'Photography');
	pg_assert_same(array(7, 8, 9), array_keys($choices), 'the private folders first');
	pg_assert_contains('Photography', $choices[9], 'the stored folder is named');
	pg_assert_contains('not private', $choices[9], 'and said to be not private');
}

// A lesson is its page: exchanging the pages of two lines, or removing a
// lesson and adding its page again before the save, keeps each page's row and
// with it what every member has done of it.
function test_courses_admin_a_page_keeps_its_lesson_row()
{
	$stored = array(11 => 41, 12 => 42, 13 => 43);

	pg_assert_same(array(41 => 11, 42 => 12, 43 => 13), pg_course_lesson_rows($stored, array(41, 42, 43)), 'nothing changed');
	pg_assert_same(array(41 => 11, 42 => 12, 43 => 13), pg_course_lesson_rows($stored, array(42, 41, 43)), 'two lines whose pages were exchanged');
	pg_assert_same(array(41 => 11, 43 => 13), pg_course_lesson_rows($stored, array(41, 44, 43)), 'a page that left the course keeps no row, a new one has none');
	pg_assert_same(array(), pg_course_lesson_rows(array(), array(41)), 'a new course');
}

// What takes pages off the site without deleting them is named as such.
function test_courses_admin_problems_name_what_is_off_the_site()
{
	$course = array('folder_id' => 7, 'classroom_page_id' => 40);
	$lessons = array(array('id' => 1, 'page_id' => 41, 'quiz_page_id' => 0), array('id' => 2, 'page_id' => 42, 'quiz_page_id' => 90));
	$folders = array(40 => 5, 41 => 5, 42 => 7, 90 => 5);
	$quizzes = array(90 => 'Quiz');

	$problems = pg_course_problems($course, 'private', $lessons, $folders, $quizzes, array('archived' => true, 'drafts' => array(40, 41, 90)));
	pg_assert_same(array('folder_archived', 'classroom_draft', 'lesson_draft', 'quiz_draft'), array_column($problems, 'code'), 'the folder, the classroom, a lesson, a quiz');

	foreach ($problems as $problem) {
		pg_assert_false(pg_course_problem_blocks($problem), $problem['code'] . ' does not say that nothing is closed');
		pg_assert_true(pg_course_problem_text($problem, 'Week 2') !== '', $problem['code'] . ' has its sentence');
	}

	pg_assert_same(array('folder_gone'), array_column(pg_course_problems($course, '', $lessons, array(40 => 7, 41 => 7, 42 => 7), $quizzes, array('archived' => true)), 'code'), 'a deleted folder is only that');
}

// A quiz in the Recycle Bin cannot be taken: it is no quiz to offer, and a
// lesson that asks it is named.
function test_courses_admin_quiz_in_the_bin_is_no_quiz()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/courses_admin.php');
	$at = strpos($source, 'function pg_course_quiz_pages(');

	pg_assert_contains('pg_designer_not_binned_sql(', substr($source, $at, strpos($source, "\n}\n", $at) - $at), 'the bin is left out');
}

// A buyer's first-open row carries the time of the order: it gives their day
// but no activity, and it still gives the day when the order is not found.
function test_courses_admin_learner_row_with_the_order_kept()
{
	$ordered = mktime(10, 0, 0, 11, 1, 2026);
	$member = array('user_id' => 7, 'username' => 'ada', 'email' => 'ada@example.test');
	$progress = array('done' => 0, 'first_open_at' => $ordered, 'completed_at' => 0, 'last_at' => $ordered, 'since' => $ordered);

	pg_assert_same(0, pg_course_learner_row($member, $progress, $ordered, 6)['last_at'], 'nothing done yet');
	pg_assert_same('2026-11-01', pg_course_learner_row($member, $progress, 0, 6)['enrolled'], 'the day without the order');

	$done = array('done' => 1, 'first_open_at' => 0, 'completed_at' => 0, 'last_at' => $ordered + 86400, 'since' => $ordered + 86400);
	pg_assert_same('2026-11-02', pg_course_learner_row($member, $done, 0, 6)['enrolled'], 'only a done lesson: its day');
}

// A checkout makes the account's username from the e-mail address; the list
// names the person, as their certificate does.
function test_courses_admin_learner_is_named_as_the_person()
{
	$member = array('user_id' => '5', 'username' => 'lzolc7', 'email' => 'l@example.com', 'first_name' => 'Łukasz', 'last_name' => 'Żółć', 'home_country' => 'PL');

	pg_assert_same('Łukasz Żółć', pg_course_learner_row($member, array(), 0, 4)['name'], 'the contact\'s name');
	pg_assert_same('lzolc7', pg_course_learner_row(array('first_name' => ' ', 'last_name' => null) + $member, array(), 0, 4)['name'], 'no name kept: the username');
	pg_assert_same('lzolc7', pg_course_learner_row(array('user_id' => 5, 'username' => 'lzolc7'), array(), 0, 4)['name'], 'no contact: the username');
}

// Who can still get in, and until when: the longest right on the course's
// folder or one above it.
function test_courses_admin_access_ends()
{
	$right = function ($user, $rights, $day, $role = 3) {
		return array('user_id' => (string) $user, 'user_role' => (string) $role, 'aclfolder_rights' => $rights, 'expiration_date' => $day);
	};

	$ends = pg_course_access_ends(array(
		$right(1, '1', '2026-12-01'), $right(1, '1', '2027-02-01'), $right(1, '1', '2027-01-01'),
		$right(2, '1', '0000-00-00'), $right(2, '1', '2027-01-01'),
		$right(3, '1', '2026-12-01'), $right(3, '2', '0000-00-00'),
		$right(4, null, null), $right(5, '0', '0000-00-00'), $right(6, null, null, 1)));

	pg_assert_same(array(1 => '2027-02-01', 2 => '', 3 => '', 6 => ''), $ends);

	$member = array('user_id' => '4', 'username' => 'ada');
	pg_assert_same(null, pg_course_learner_row($member, array(), 0, 4, $ends)['access_ends'], 'taken away');
	pg_assert_same('2027-02-01', pg_course_learner_row(array('user_id' => '1') + $member, array(), 0, 4, $ends)['access_ends']);
	pg_assert_same(false, pg_course_learner_row($member, array(), 0, 4)['access_ends'], 'the folder is not private');
	pg_assert_contains(h(lang('No access')), pg_course_access_cell(null, '2027-01-01')['html']);
	pg_assert_contains(h(lang('No end date')), pg_course_access_cell('', '2027-01-01')['html']);
	pg_assert_contains('pg-tone-rose', pg_course_access_cell('2026-12-31', '2027-01-01')['html'], 'ended yesterday');
	pg_assert_false(strpos(pg_course_access_cell('2027-01-01', '2027-01-01')['html'], 'pg-pill') !== false, 'the last day is open');
}
