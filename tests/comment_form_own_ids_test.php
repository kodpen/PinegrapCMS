<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two comment forms on one page (pg_comments_page_own_ids() in
 * includes/fn/widgets_comments.php): a product page's reviews and questions
 * give no id twice, every label names a field of its own form, and a page
 * with one form keeps the ids it always had.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A widget as the renderer draws it: every field and section of the form,
// the watch form, the watcher list and the staff's open-or-close form.
function comment_own_ids_test_widget($anchor, $row_id)
{
	$row_id = (int) $row_id;
	$names = pg_product_question_list_names($anchor === 'software_add_question');
	$tree = pg_comments_default_tree();
	$message = array('type' => 'semantic', 'props' => array('tag' => 'form', '_bindings' => array('action' => 'comment_allow_new_form')), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'button', 'text' => 'Stop', '_bindings' => array('action' => 'comment_close')), 'children' => array()),
	));
	$tree['children'][] = $message;
	$tree['children'][] = array('type' => 'semantic', 'props' => array('tag' => 'form', '_bindings' => array('action' => 'comment_watch_form')), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'button', 'text' => 'Follow', '_bindings' => array('action' => 'comment_watch')), 'children' => array()),
	));

	return pg_comments_widget_draw($tree, array(
		'widget_id' => $row_id,
		'list_anchor' => $names['anchor'],
		'thread_flags' => pg_comments_widget_thread_flags(array('allow_new' => true, 'signed_in' => true, 'require_login' => false, 'search_index' => false,
			'count' => 1, 'featured_view' => false, 'has_featured' => false, 'featured_mode' => 'first', 'staff' => true, 'name_mode' => 'typed',
			'rating_on' => true, 'files_on' => true, 'watching_on' => true, 'pages' => 1, 'replying' => false, 'is_watcher' => false,
			'submitter_notified' => false, 'manage_watchers' => true)),
		'thread_values' => array('__comments_title' => 'Title'),
		'rows' => array(array('id' => $row_id, 'flags' => array('comment_is_root' => true), 'values' => array('__comment_id' => (string) $row_id, '__comment_name' => 'Jane'), 'datetime' => '')),
		'form' => array('can_comment' => true, 'action_url' => '/add_comment.php', 'anchor' => $anchor, 'hidden_html' => '', 'multipart' => true,
			'watcher_checked' => true, 'state' => array('files_on' => true, 'watcher_box' => true, 'name_mode' => 'typed', 'rating_on' => true, 'captcha_on' => false, 'can_publish' => true)),
		'sections' => array(
			'comment_rating_input' => pg_comments_rating_input_html('4'),
			'comment_publish' => pg_comments_publish_html('now', '', true, 'comment'),
			'comment_watchers' => pg_comments_watchers_html(array('action_url' => '/w.php')),
		),
		'slots' => array('pg_comment_form_message' => pg_sw_filter_value_html('see id="comment_name" for="comment_name"'), 'pg_comment_form_name' => '', 'pg_comment_form_label' => 'comment'),
		'controls' => array('is_staff' => true, 'allow_new' => true, 'can_watch' => true, 'is_watcher' => false, 'watch_action_url' => '/w.php', 'allow_action_url' => '/a.php'),
	));
}

function comment_own_ids_test_xpath($html)
{
	$dom = new DOMDocument();
	$errors = libxml_use_internal_errors(true);
	$dom->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
	libxml_clear_errors();
	libxml_use_internal_errors($errors);

	return new DOMXPath($dom);
}

// No id twice, and every label names a field of the form it stands in.
function comment_own_ids_test_check($html, $forms, $what)
{
	$xpath = comment_own_ids_test_xpath($html);
	$ids = array();

	foreach ($xpath->query('//*[@id]') as $node) {
		$ids[] = $node->getAttribute('id');
	}

	pg_assert_same(array(), array_keys(array_filter(array_count_values($ids), function ($n) {
		return $n > 1;
	})), $what . ': no id twice');
	pg_assert_same($forms, $xpath->query('//textarea[@name="message"]')->length, $what . ': the message boxes');

	foreach ($xpath->query('//label[@for]') as $label) {
		$for = $label->getAttribute('for');
		$form = $xpath->query('ancestor::form', $label)->item(0);
		pg_assert_same(1, $form ? $xpath->query('.//*[@id="' . $for . '"]', $form)->length : 0, $what . ': the label for ' . $for . ' has its field in its own form');
	}

	return $ids;
}

function test_comment_form_two_widgets_share_no_id()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();

	$reviews = comment_own_ids_test_widget('software_add_comment', 7);
	$questions = comment_own_ids_test_widget('software_add_question', 8);

	foreach (array(array($reviews, $questions), array($questions, $reviews)) as $i => $order) {
		$pages = array();
		$first = pg_comments_page_own_ids($order[0], $pages);
		$second = pg_comments_page_own_ids($order[1], $pages);
		pg_assert_same($order[0], $first, 'the first form is drawn as it always was');
		$ids = comment_own_ids_test_check($first . $second, 2, 'order ' . $i);

		foreach (array('comment_message', 'comment_name', 'comment_file', 'comment_watcher', 'comment_rating_1', 'comment_rating_5', 'comment_publish',
			'comment_publish_cancel', 'comment_watcher_add', 'software_watcher', 'software_allow_or_disallow_new_comments') as $id) {
			pg_assert_true(in_array($id, $ids, true), 'the first keeps ' . $id);
			pg_assert_true(in_array($id . '_form2', $ids, true), 'the second has its own ' . $id);
		}

		foreach (array('software_add_comment', 'software_add_question', 'software_comments', 'software_questions', 'c-7', 'c-8') as $id) {
			pg_assert_true(in_array($id, $ids, true), 'an anchor stays: ' . $id);
		}

		pg_assert_contains('see id=&quot;comment_name&quot; for=&quot;comment_name&quot;', $second, 'the visitor\'s text is left alone');
	}

	$_SESSION = $saved;
}

function test_comment_form_one_widget_keeps_its_ids()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();

	foreach (array('software_add_comment', 'software_add_question') as $anchor) {
		$pages = array(12 => true);
		$html = comment_own_ids_test_widget($anchor, 7);
		pg_assert_same($html, pg_comments_page_own_ids($html, $pages), $anchor . ': alone, not a byte changes');
		pg_assert_true(pg_comments_widget_drawn(12, $pages), 'the claims stay in the record');
	}

	$_SESSION = $saved;
}

function test_comment_form_own_ids_rewrite()
{
	$pages = array();
	pg_assert_same('', pg_comments_page_own_ids('', $pages), 'nothing drawn');
	pg_comments_page_own_ids('<p id="a"></p><p id="b"></p><p id="b_form2"></p>', $pages);

	pg_assert_same(
		'<label for="a_form2">x</label><input id="a_form2" data-id="a" data-for="a" aria-describedby="hint a_form2" data-bs-target="#a_form2"><a href="#a_form2">y</a><a href="/p#a">z</a><i id="b_form3"></i><i id="c"></i>',
		pg_comments_page_own_ids('<label for="a">x</label><input id="a" data-id="a" data-for="a" aria-describedby="hint a" data-bs-target="#a"><a href="#a">y</a><a href="/p#a">z</a><i id="b"></i><i id="c"></i>', $pages),
		'each id met before, and what names it');
	pg_assert_same('<i id="a_form3"></i><i id="c_form2"></i>', pg_comments_page_own_ids('<i id="a"></i><i id="c"></i>', $pages), 'a third form');
	pg_assert_same('<a href="#a">y</a>', pg_comments_page_own_ids('<a href="#a">y</a>', $pages), 'a link to a part of another form stays');
}

// The classic block draws after the page's widgets and joins their record;
// its scripts find their own form.
function test_comment_form_classic_block_joins_the_record()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains('$_comments_html = pg_comments_page_own_ids($_comments_html, $pg_cw_pages);', $source, 'the classic block');
	pg_assert_false(strpos($source, "getElementById(\\'submit_add_comment\\')"), 'the send button is found in the form that is sent');
	pg_assert_same(2, preg_match_all('/<form[^>]*add_comment\.php[^>]*add_comment_form[^>]*>/', $source, $tags), 'both looks');
	pg_assert_contains('$html = pg_comments_page_own_ids($html, $form_pages);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_comments.php'), 'the widget');

	pg_assert_contains("? lang('Answer') : lang('Question'))\n    : \$comments_label));", (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_comment.php'), 'a refused question is called a question');

	foreach (array('frontend.src.js', 'frontend.min.js') as $file) {
		$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('form[id^="software_watcher_form"]', $js, $file . ': the second watch form is locked on submit');
		pg_assert_contains('form[id^="software_allow_or_disallow_new_comments_form"]', $js, $file . ': and the second open-or-close form');
		pg_assert_contains('document.currentScript', substr($js, (int) strpos($js, 'init_add_comment_publish'), 900), $file . ': the publish list of its own form');
	}
}

// A press that sends nothing (no connection, or a page the browser brought
// back whole) leaves the button usable: pg_send_once.js holds a second press.
function test_comment_form_send_button_is_never_locked()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	preg_match_all('/<form[^>]*add_comment\.php[^>]*>/', $source, $tags);
	pg_assert_same(2, count($tags[0]), 'both looks of the classic form');

	foreach ($tags[0] as $tag) {
		pg_assert_false(strpos($tag, 'disabled'), 'the classic form');
	}

	foreach (array('frontend.src.js', 'frontend.min.js') as $file) {
		pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'data-pg-comment-submit'), $file . ': the designed form');
	}

	pg_assert_contains('/assets/js/pg_send_once.js', $source, 'the script that holds a second press');
}

// The classic block's places to land at are ids, each under the name the
// links and the handlers end at.
function test_comment_form_classic_block_lands_at_ids()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	foreach (array('software_comments' => 2, 'software_add_comment' => 2, 'software_watcher' => 2, 'software_allow_or_disallow_new_comments' => 1) as $anchor => $places) {
		pg_assert_same($places, substr_count($source, '<a id="' . $anchor . '"></a>'), $anchor);
		pg_assert_same(0, substr_count($source, 'name="' . $anchor . '"'), $anchor . ': no named anchor');
	}
}
