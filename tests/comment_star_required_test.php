<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the star a comment or review form asks for (issue #21541): the
 * form starts with no star chosen in both places that draw it, the server
 * refuses a post without one, a reply and a form that shows no stars are not
 * asked (includes/fn/comment_stars.php, includes/fn/widgets_comments.php,
 * get_page_content.php, add_comment.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/comment_stars.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_stars.php');
}

function comment_star_test_lacks($needle, $haystack, $label)
{
	pg_assert_same(false, strpos($haystack, $needle), $label);
}

function comment_star_test_xpath($html)
{
	$dom = new DOMDocument();
	$errors = libxml_use_internal_errors(true);
	$dom->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
	libxml_clear_errors();
	libxml_use_internal_errors($errors);

	return new DOMXPath($dom);
}

function test_comment_star_widget_starts_empty()
{
	foreach (array(null, '', '0', 9, 'x') as $none) {
		$xpath = comment_star_test_xpath(pg_comments_rating_input_html($none));
		$what = var_export($none, true);
		pg_assert_same(5, $xpath->query('//input[@type="radio"][@name="rating"]')->length, 'five radios: ' . $what);
		pg_assert_same(0, $xpath->query('//input[@checked]')->length, 'no star chosen: ' . $what);
		pg_assert_same(5, $xpath->query('//span[@data-pg-star-on][contains(@class, "d-none")]')->length, 'no filled star: ' . $what);
		pg_assert_same(0, $xpath->query('//span[@data-pg-star-off][contains(@class, "d-none")]')->length, 'five outlines: ' . $what);
	}

	$xpath = comment_star_test_xpath(pg_comments_rating_input_html('3', true));
	pg_assert_same('3', $xpath->query('//input[@checked]')->item(0)->getAttribute('value'), 'a chosen star stays');
	pg_assert_same(2, $xpath->query('//span[@data-pg-star-on][contains(@class, "d-none")]')->length, 'filled up to it');
}

function test_comment_star_widget_required()
{
	$xpath = comment_star_test_xpath(pg_comments_rating_input_html('', true));
	$group = $xpath->query('//*[@role="radiogroup"]')->item(0);
	pg_assert_same(5, $xpath->query('//input[@name="rating"][@required]')->length, 'required');
	pg_assert_same('Rating', $group->getAttribute('aria-label'), 'the group has a name');
	pg_assert_same('true', $group->getAttribute('aria-required'), 'said to be required');
	pg_assert_same('', $group->getAttribute('aria-invalid'), 'no error yet');
	pg_assert_same(1, $xpath->query('//*[@data-pg-comment-stars-note][@hidden][not(contains(@class, "d-block"))]')->length, 'the sentence waits hidden, with no class that beats it');

	$xpath = comment_star_test_xpath(pg_comments_rating_input_html('', true, 'Say <how> many'));
	$group = $xpath->query('//*[@role="radiogroup"]')->item(0);
	$note = $xpath->query('//*[@data-pg-comment-stars-note]')->item(0);
	pg_assert_same('Say <how> many', $note->textContent, 'the refusal under the stars, escaped');
	pg_assert_false($note->hasAttribute('hidden'), 'and shown');
	pg_assert_same($note->getAttribute('id'), $group->getAttribute('aria-describedby'), 'the group is described by it');
	pg_assert_same('true', $group->getAttribute('aria-invalid'), 'invalid');

	$xpath = comment_star_test_xpath(pg_comments_rating_input_html('', false));
	pg_assert_same(0, $xpath->query('//input[@required]')->length, 'a reply is not asked');
	pg_assert_same('', $xpath->query('//*[@role="radiogroup"]')->item(0)->getAttribute('aria-required'));
}

function test_comment_star_who_is_asked()
{
	$post = function ($over) {
		return pg_comment_star_missing($over + array('comments' => '1', 'comments_rating' => '1', 'rating' => 0, 'parent_id' => null, 'question' => false, 'no_stars' => null, 'page_id' => 7));
	};

	pg_assert_true($post(array()), 'stars on and none chosen');
	pg_assert_true($post(array('parent_id' => '0')), 'parent 0 is no reply');
	pg_assert_true($post(array('no_stars' => '1')), 'a mark somebody made up');
	pg_assert_true($post(array('no_stars' => array('1'))), 'nor an array');
	pg_assert_true($post(array('no_stars' => pg_comment_no_stars_mark(8))), 'nor the mark of another page');
	pg_assert_false($post(array('no_stars' => pg_comment_no_stars_mark(7))), 'a form that shows no stars');
	pg_assert_false($post(array('rating' => 1)), 'one star');
	pg_assert_false($post(array('comments_rating' => '0')), 'the page has no stars');
	pg_assert_false($post(array('comments' => '0')), 'comments are off: the page\'s own refusal answers');
	pg_assert_false($post(array('parent_id' => '12')), 'a reply');
	pg_assert_false($post(array('question' => true)), 'a question');
}

// The form a design draws without the stars says so to the handler; one that
// draws them never does.
function test_comment_star_form_without_stars()
{
	$draw = function ($tree, $flags, $rating_on) {
		pg_comments_apply_form_bindings($tree, array('can_comment' => true, 'action_url' => '/a.php', 'hidden_html' => '', 'flags' => $flags,
			'no_stars' => $rating_on ? '<input type="hidden" name="no_stars" value="MARK">' : '',
			'state' => array('rating_on' => $rating_on, 'files_on' => false, 'watcher_box' => false, 'name_mode' => 'typed', 'captcha_on' => false, 'can_publish' => false)));

		return json_encode($tree);
	};
	$stars = array('type' => 'semantic', 'props' => array('tag' => 'div', '_bindings' => array('section' => 'comment_rating_input')), 'children' => array());
	$form = function ($children) {
		return array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
			array('type' => 'semantic', 'props' => array('tag' => 'form', '_bindings' => array('action' => 'comment_form')), 'children' => $children)));
	};
	$hidden = $stars;
	$hidden['props']['_bindings']['eo_visible_if'] = 'is_staff';

	comment_star_test_lacks('MARK', $draw($form(array($stars)), array(), true), 'the stars are drawn');
	pg_assert_contains('MARK', $draw($form(array()), array(), true), 'left out of the design');
	pg_assert_contains('MARK', $draw($form(array($hidden)), array('is_staff' => false), true), 'hidden from this visitor');
	comment_star_test_lacks('MARK', $draw($form(array()), array(), false), 'the page has no stars at all');
}

// The classic block: the same start, the same rule, reached by the keyboard.
function test_comment_star_classic_block()
{
	$source = str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php'));
	pg_assert_same(5, preg_match_all("/output_field\(array\('type'=>'radio', 'name'=>'rating', [^\n]*/", $source, $radios));

	foreach ($radios[0] as $radio) {
		comment_star_test_lacks("'checked'", $radio, 'no star chosen');
		comment_star_test_lacks('display:none', $radio, 'the browser can focus it');
		pg_assert_contains('$rating_field_attributes', $radio, 'required and named');
	}

	pg_assert_contains('.rating:not(:has(.btn-check:checked)) label', $source, 'outlines while none is chosen');
	pg_assert_contains("role=\"radiogroup\" aria-label=\"' . h(lang('Rating')) . '\"", $source, 'a named group');
}

function test_comment_star_handler_asks()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/add_comment.php');
	$asked = strpos($source, 'pg_comment_star_missing(');
	$refused = strpos($source, 'if ($liveform->check_form_errors() == true)');
	pg_assert_true(($asked !== false) && ($asked < $refused), 'refused with the other fields, before anything is stored');
	pg_assert_true(strpos($source, "mark_error('rating'") > $asked, 'an error of the stars');
}
