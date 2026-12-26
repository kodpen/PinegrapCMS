<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a course on plain pages: the standard "Mark as done" button of a
 * lesson page without the block and the standard lesson list of a classroom
 * page without one (includes/fn/course_blocks.php), who gets them, and the way
 * on in a closed lesson's notice (includes/fn/courses.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/courses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/course_blocks.php');

// A drawn page around $main.
function _test_plain_page($main, $after = '')
{
	return '<!DOCTYPE html><html><head></head><body><nav>Menu</nav><main><div class="container"><h1>Clay</h1>' . $main . '</div></main>'
		. $after . '<footer>Studio</footer></body></html>';
}

function _test_plain_lesson($content)
{
	return pg_course_standard_blocks_add($content, array('lesson' => true, 'classroom' => false));
}

function _test_plain_done_count($html)
{
	return substr_count($html, 'data-pg-course="done"');
}

function test_course_plain_lesson_gets_the_button()
{
	$html = _test_plain_lesson(_test_plain_page('<p>Knead.</p>'));

	pg_assert_same(1, _test_plain_done_count($html), 'one standard block');
	pg_assert_contains('data-pg-course-press', $html, 'with the button the script presses');
	pg_assert_contains('data-pg-course-status', $html, 'and the line that says what happened');
	pg_assert_contains('<div class="container"><div class="my-4" data-pg-course=', $html, 'in the site\'s container');
	pg_assert_true(strpos($html, 'data-pg-course="done"') < strpos($html, '</main>'), 'inside the page\'s main part');
	pg_assert_true(strpos($html, 'Knead.') < strpos($html, 'data-pg-course="done"'), 'after its content');
	pg_assert_same($html, _test_plain_lesson($html), 'asked twice: added once');
}

function test_course_plain_lesson_with_the_block_is_left_alone()
{
	$block = '<section data-pg-course="done" hidden><button data-pg-course-press>Done</button></section>';
	$page = _test_plain_page($block);
	pg_assert_same($page, _test_plain_lesson($page), 'the block in the page');

	$page = _test_plain_page('<p>Knead.</p>', '<aside>' . $block . '</aside>');
	pg_assert_same($page, _test_plain_lesson($page), 'the block in a shared region outside the page\'s own content');

	$page = _test_plain_page("<section class='x' data-pg-course='done'></section>");
	pg_assert_same($page, _test_plain_lesson($page), 'whatever its quotes');

	$page = _test_plain_page('<section data-pg-course="progress" hidden></section>');
	pg_assert_same(1, _test_plain_done_count(_test_plain_lesson($page)), 'another course block is no button');

	$page = _test_plain_page('<!-- ' . $block . ' --><script>var a = \'<section data-pg-course="done">\';</script><template>' . $block . '</template>');
	pg_assert_same(4, _test_plain_done_count(_test_plain_lesson($page)), 'one in a comment, a script or a template shows no button');
}

function test_course_plain_block_place()
{
	$html = _test_plain_lesson('<html><body><main class="py-4 container-lg"><p>x</p></main></body></html>');
	pg_assert_contains('<p>x</p><div class="my-4" data-pg-course=', $html, 'a main part that is a container gets no second one');

	$html = _test_plain_lesson('<html><body><div><p>x</p></div><footer>f</footer></body></html>');
	pg_assert_contains('</p></div></div><footer>', $html, 'without a main part: before the footer');

	$html = _test_plain_lesson('<html><body><article><blockquote>q<footer>who</footer></blockquote></article></body></html>');
	pg_assert_contains('</p></div></div></body>', $html, 'a quote\'s footer is not the page\'s');

	$html = _test_plain_lesson('<html><body><main><p>x</p></main><script>var m = "</main>";</script></body></html>');
	pg_assert_contains('</p></div></div></main><script>', $html, 'a closing tag inside a script is text');

	$html = _test_plain_lesson('<p>x</p>');
	pg_assert_contains('<p>x</p><div class="container">', $html, 'a fragment gets it at its end');
}

function test_course_plain_classroom_gets_the_list()
{
	$part = array('lesson' => false, 'classroom' => true);
	$html = pg_course_standard_blocks_add(_test_plain_page('<p>Welcome.</p>'), $part);

	pg_assert_contains('data-pg-course="lessons"', $html, 'the lesson list');
	pg_assert_same(1, substr_count($html, 'data-pg-course-item'), 'with the one row the script copies');
	pg_assert_contains('data-pg-course-next', $html, 'and "Continue"');
	pg_assert_contains('data-pg-course-count', $html, 'and the progress line the certificate\'s link comes after');
	pg_assert_same(0, _test_plain_done_count($html), 'no button: it is no lesson');

	$page = _test_plain_page('<section data-pg-course="progress" hidden></section>');
	pg_assert_same($page, pg_course_standard_blocks_add($page, $part), 'a classroom with any course block is left alone');

	$html = pg_course_standard_blocks_add(_test_plain_page(''), array('lesson' => true, 'classroom' => true));
	pg_assert_true((_test_plain_done_count($html) === 1) && (substr_count($html, 'data-pg-course="lessons"') === 1), 'a page that is both gets both');
}

function test_course_plain_page_outside_a_course()
{
	$page = _test_plain_page('<p>x</p>');
	pg_assert_same($page, pg_course_standard_blocks_add($page, array('lesson' => false, 'classroom' => false)), 'no part of a course: nothing');
	pg_assert_same(null, pg_course_page_part(987654), 'a page the gate did not let a member into has no part');

	$course = array('id' => 5, 'folder_id' => 7);
	pg_assert_same(null, pg_course_page_part_of(null, null, 7), 'no lesson and no classroom');
	pg_assert_same(null, pg_course_page_part_of(array('course' => $course), null, 8), 'a lesson that left the folder');
	pg_assert_same(null, pg_course_page_part_of(null, $course, 8), 'a classroom outside the folder');
	pg_assert_same(array('lesson' => true, 'classroom' => false), pg_course_page_part_of(array('course' => $course), null, 7), 'a lesson');
	pg_assert_same(array('lesson' => false, 'classroom' => true), pg_course_page_part_of(null, $course, 7), 'a classroom');
	pg_assert_same(array('lesson' => true, 'classroom' => false), pg_course_page_part_of(array('course' => $course), array('id' => 6, 'folder_id' => 7), 7), 'the script fills a lesson page from its own course only');
}

// A visitor, a member without the folder and a site with the switch off never
// reach the line that remembers the part.
function test_course_plain_part_is_kept_after_every_check()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/courses.php');
	$at = strpos($source, 'function pg_course_gate(');
	$gate = substr($source, $at, strpos($source, "\n}\n", $at) - $at);

	pg_assert_true(strpos($gate, '!USER_LOGGED_IN') < strpos($gate, 'pg_course_page_roles('), 'a visitor is let out before the first query');
	pg_assert_true(strpos($gate, "if (!\$answer['closed'])") < strrpos($gate, 'pg_course_page_part('), 'a lesson is kept once it is open');

	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php');
	pg_assert_contains('pg_course_page_part($page_id)', $page, 'the page asks for its part');
	pg_assert_true(strpos($page, 'pg_course_standard_blocks(') < strpos($page, 'pg_page_cache_apply($content'), 'before the shared cache');

	$blocks = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/course_blocks.php');
	pg_assert_contains("pg_page_cache_personal('course_blocks')", $blocks, 'the page is this member\'s alone');
}

// (point 2) The lesson to finish first is a link where the gate opens it.
function test_course_plain_way_on()
{
	$lessons = array();
	foreach (array(11, 12, 13) as $i => $id) $lessons[] = array('id' => $id, 'page_id' => $id + 30, 'sort_order' => $i + 1, 'open_days' => 0);
	$answer = array('reason' => 'order', 'before_id' => 12);

	pg_assert_same(array('before' => 42, 'next' => 0), pg_course_gate_way_on($answer, $lessons, array(11), '2026-11-01', true, '2026-11-02'), 'the lesson before is open');
	pg_assert_same(array('before' => 0, 'next' => 41), pg_course_gate_way_on($answer, $lessons, array(), '2026-11-01', true, '2026-11-02'), 'it is closed too: the first open one');
	pg_assert_same(array('before' => 0, 'next' => 0), pg_course_gate_way_on(array('reason' => 'days', 'before_id' => 0), $lessons, array(), '2026-11-01', true, '2026-11-02'), 'a day is waited for');
}

function test_course_plain_notice_link()
{
	$answer = array('reason' => 'order', 'before_id' => 12);
	$html = pg_course_gate_notice_html($answer, 'Glaze <i>', 'Clay & "hands"', '', '/clay?a=1&b="2"', '');

	pg_assert_contains('<a href="/clay?a=1&amp;b=&quot;2&quot;">Clay &amp; &quot;hands&quot;</a>', $html, 'the lesson is a link, escaped');
	pg_assert_contains('Glaze &lt;i&gt;', $html, 'and the closed one is escaped');

	$html = pg_course_gate_notice_html($answer, 'Glaze', 'Wheel', '', '', '/clay');
	pg_assert_same(1, substr_count($html, '<a '), 'one link');
	pg_assert_contains('<a href="/clay">', $html, '"Continue" to the first open lesson');
	pg_assert_contains('Wheel', $html, 'the lesson before is still named');

	pg_assert_same(h(pg_course_gate_notice_text($answer, 'Glaze', 'Wheel', '')), pg_course_gate_notice_html($answer, 'Glaze', 'Wheel', '', '', ''), 'no address: the text alone');
	pg_assert_contains('<a href="/x">', pg_course_notice_box('<a href="/x">x</a>'), 'the strip keeps the link');
}

// A lesson with a quiz gets the same button: the script presses with the
// lesson alone, and the door reads the quiz and refuses until it is passed.
function test_course_plain_quiz_lesson()
{
	$course = array('id' => 5, 'folder_id' => 7);
	$quiz = array('course' => $course, 'quiz_page_id' => 90, 'quiz_pass_score' => 80);
	$plain = array('course' => $course, 'quiz_page_id' => 0, 'quiz_pass_score' => 0);
	$page = _test_plain_page('<p>x</p>');

	pg_assert_same(
		pg_course_standard_blocks_add($page, pg_course_page_part_of($plain, null, 7)),
		pg_course_standard_blocks_add($page, pg_course_page_part_of($quiz, null, 7)),
		'the same standard button');
	pg_assert_same(1, _test_plain_done_count(pg_course_standard_blocks_add($page, pg_course_page_part_of($quiz, null, 7))), 'and one of it');

	$door = pg_test_read_source(PG_FUNCTIONS_DIR . '/course_action.php');
	pg_assert_contains("pg_course_member_quiz_best((int) USER_ID, \$lesson['quiz_page_id'])", $door, 'the door reads the quiz of the lesson itself');
}

function test_course_no_product_hint()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/courses_admin.php');

	pg_assert_same(array(5 => true, 7 => true), pg_course_folders_granted(array(5 => array(5, 2, 1), 6 => array(6, 1), 7 => array(7)), array(2, 7)), 'the folder itself or one above it');
	pg_assert_same('', pg_course_no_product_hint(true, array()), 'a product opens it: nothing said');
	pg_assert_same(lang('No product opens this folder.'), pg_course_no_product_hint(false, array()), 'none does: a hint');

	pg_assert_same('', pg_course_no_product_hint(false, array(array('code' => 'folder_not_private', 'page_id' => 0))), 'a folder that closes nothing has its own line');
}
