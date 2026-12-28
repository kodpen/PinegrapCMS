<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Write a post" box of the workspace's flows
 * (includes/workspace/flow_post_box.php) where its answer and the site's own
 * rules met badly: a chosen place far down the site's list, fields that point
 * at records, products or pages, the text a dated field takes, a refusal the
 * next call forgot, the date the site's list stands by, and tags in a title.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_post_pages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// One field as api_form_fields_present() gives it.
function wfpbh_field($name, $type, $more = array())
{
	return $more + array('name' => $name, 'label' => ucfirst($name), 'type' => $type, 'role' => null, 'required' => false, 'rich_text' => false, 'multiple' => false, 'kind' => null, 'format' => null, 'options' => array());
}

// A home with a title, a text and the given fields.
function wfpbh_home($more = array(), $id = 12)
{
	$fields = array_merge(array(wfpbh_field('title', 'text box', array('role' => 'title')), wfpbh_field('body', 'text area', array('rich_text' => true))), $more);
	$home = ws_ai_posts_home_present(array('page_id' => $id, 'name' => 'Home ' . $id, 'posts' => 0), 'collection', 'studio', $fields);

	return array('__fields' => $fields) + $home;
}

// A function copied under a prefix with what it calls played by $answers
// (function => body).
function wfpbh_copy($function, $answers, $prefix = 'wfpbh_')
{
	if (function_exists($prefix . $function)) {
		return;
	}

	$code = '';

	foreach ($answers as $name => $body) {
		$code .= function_exists($prefix . $name) ? '' : 'function ' . $prefix . $name . '() { ' . $body . " }\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge(array($function), array_keys($answers))) . ')\(/', $prefix . '$1(', $code . pg_test_function_source($function)));
}

// A site with seventy forms that keep posts and a folder of article pages: the
// box finds the one it writes in wherever it stands on the site's list.
function test_workspace_flow_post_box_hunt_far_home()
{
	wfpbh_copy('ws_ai_posts_homes', array(
		'pg_blog_form_page_id'     => 'return 1;',
		'api_form_owner_filter'    => 'return "";',
		'pg_coll_ready'            => 'return true;',
		'pg_form_page_sql'         => 'return "1";',
		'pg_ap_record_page'        => 'return array();',
		'ws_ai_posts_home_kind'    => 'return "collection";',
		'api_form_fields_present'  => 'return array(array("asked" => true) + wfpbh_field("body", "text area"));',
		'db_items'                 => '$rows = array(); foreach (range(1, 70) as $id) { $rows[] = array("page_id" => $id, "page_name" => "p" . $id, "form_name" => "", "collection" => 1, "posts" => 0); }'
			. ' if (preg_match("/page\.page_id = \'(\d+)\'\s+ORDER/", func_get_arg(0), $m)) { return array($rows[(int) $m[1] - 1]); } return $rows;',
	));
	$caller = array('owner' => array('id' => 5, 'role' => 3));

	pg_assert_same(range(1, WS_AI_POSTS_HOMES_MAX), array_keys(wfpbh_ws_ai_posts_homes($caller)), 'the list a model reads keeps its length');
	pg_assert_same(range(1, WS_STEP_POST_BOX_HOMES), array_keys(wfpbh_ws_ai_posts_homes($caller, WS_STEP_POST_BOX_HOMES)), 'the box offers more');
	pg_assert_same(array(66), array_keys(wfpbh_ws_ai_posts_homes($caller, WS_AI_POSTS_HOMES_MAX, 66)), 'and finds its own past any list');

	wfpbh_copy('ws_ai_posts_all_homes', array(
		'ws_ai_posts_caller'     => 'return array("error" => "", "owner" => array());',
		'ws_ai_posts_homes'      => '',
		'ws_ai_post_pages_homes' => 'return (func_get_arg(1) > 0) ? array(-7 => array("only" => func_num_args() > 2 ? func_get_arg(2) : 0)) : array();',
	));

	pg_assert_same(WS_AI_POSTS_HOMES_MAX, count(wfpbh_ws_ai_posts_all_homes(array('id' => 5), true)['homes']));
	pg_assert_true(isset(wfpbh_ws_ai_posts_all_homes(array('id' => 5), true, WS_STEP_POST_BOX_HOMES)['homes'][-7]), 'the article folders keep a place behind many forms');
	pg_assert_same(array(66), array_keys(wfpbh_ws_ai_posts_all_homes(array('id' => 5), true, WS_AI_POSTS_HOMES_MAX, 66)['homes']));
	pg_assert_same(array(-7 => array('only' => 7)), wfpbh_ws_ai_posts_all_homes(array('id' => 5), true, WS_AI_POSTS_HOMES_MAX, -7)['homes']);

	// The folder of a chosen place is read alone.
	pg_assert_contains("' AND page.page_folder = \\'' . (int) \$only", pg_test_function_source('ws_ai_post_pages_homes'));

	wfpbh_copy('ws_step_post_box_homes', array(
		'ws_ai_posts_all_homes' => '$GLOBALS["wfpbh_asked"][] = array_slice(func_get_args(), 2); return array("homes" => in_array(func_get_arg(3), array(0, 66), true) ? array(66 => array()) : array());',
	), 'wfpbhb_');

	foreach (array(array(66, array(array(WS_STEP_POST_BOX_HOMES, 66))), array(0, array(array(WS_STEP_POST_BOX_HOMES, 0))), array(99, array(array(WS_STEP_POST_BOX_HOMES, 99), array(WS_STEP_POST_BOX_HOMES, 0)))) as $case) {
		$GLOBALS['wfpbh_asked'] = array();
		wfpbhb_ws_step_post_box_homes(array('id' => 5), $case[0]);
		pg_assert_same($case[1], $GLOBALS['wfpbh_asked'], 'chosen ' . $case[0] . ': the whole list only when it is not found, for the reason');
	}

	pg_assert_contains("ws_step_post_box_homes(\$viewer, \$config['home'])", pg_test_function_source('ws_step_post_box_check'));
	pg_assert_contains('ws_ai_posts_writable($viewer, WS_STEP_POST_BOX_HOMES)', pg_test_function_source('ws_step_post_box_form'));
}

// A field that points at records of another form (a category, an author), at
// products or at pages: the model reads their names beside the codes the form
// takes, and an answer by name is turned into its code.
function test_workspace_flow_post_box_hunt_reference_fields()
{
	$home = wfpbh_home(array(
		wfpbh_field('category', 'pick list', array('kind' => 'reference', 'required' => true, 'kind_target' => array('form_id' => 30))),
		wfpbh_field('related', 'text box', array('kind' => 'product')),
		wfpbh_field('authors', 'check box', array('kind' => 'reference', 'multiple' => true, 'kind_target' => array('form_id' => 31))),
		wfpbh_field('secret', 'pick list', array('kind' => 'reference', 'kind_target' => array('form_id' => 99))),
	));
	$known = ws_step_post_box_choices($home, function ($field) {
		$of = array('category' => array('AAAAAAAAA1' => 'News', 'AAAAAAAAA2' => 'Guides'), 'related' => array(7 => 'Bike bell', 8 => 'Bike lamp'), 'authors' => array('BBBBBBBBB1' => 'Ada', 'BBBBBBBBB2' => 'Linus'), 'secret' => array());

		return $of[$field['name']];
	});
	$read = ws_step_post_box_messages($known, array(), 'Write.', '', 'English', '2026-12-28')[1]['content'];

	pg_assert_contains('{"value":"AAAAAAAAA1","label":"News"}', $read);
	pg_assert_contains('{"value":"7","label":"Bike bell"}', $read);
	pg_assert_false(strpos($read, '"secret"') !== false, 'a field with nothing to choose is not asked for');

	$parse = function ($values) use ($known) {
		return array_diff_key((array) ws_step_post_box_parse($known['__fields'], json_encode(array('values' => $values + array('title' => 'T', 'body' => '<p>B</p>')))), array('title' => 1, 'body' => 1));
	};

	pg_assert_same(array('category' => 'AAAAAAAAA2'), $parse(array('category' => 'AAAAAAAAA2')));
	pg_assert_same(array('category' => 'AAAAAAAAA1', 'related' => '8,7'), $parse(array('category' => ' news ', 'related' => array('Bike lamp', 7))));
	pg_assert_same(array('authors' => array('BBBBBBBBB1', 'BBBBBBBBB2')), $parse(array('authors' => array('Ada', 'BBBBBBBBB2', 'Nobody'))));
	pg_assert_same(array(), $parse(array('category' => 'Sports', 'secret' => 'x')), 'a name that is no choice is left out');

	$gone = wfpbh_home(array(wfpbh_field('topic', 'pick list', array('kind' => 'reference', 'options' => array(array('value' => 'Old'))))));
	$gone = ws_step_post_box_choices($gone, function () {
		return null;
	});
	pg_assert_same('Old', ws_step_post_box_parse($gone['__fields'], '{"values": {"title": "T", "body": "B", "topic": "Old"}}')['topic'], 'the options drawn for a field whose form is gone stand');

	// Read for the form's own people only: a form the flow's owner cannot
	// open tells the model nothing.
	$find = pg_test_function_source('ws_step_post_box_choices_of');
	pg_assert_true(strpos($find, 'api_form_child_in_reach(') < strpos($find, 'pg_coll_kind_options('));
	pg_assert_contains('ws_step_post_box_choices($ready[\'home\'], ws_step_post_box_choices_of($ready[\'owner\']))', pg_test_function_source('ws_step_post_box_call'));
}

// Fields with a format of their own: the model is told the text each takes,
// which the site refuses to read otherwise.
function test_workspace_flow_post_box_hunt_formats()
{
	$fields = array();

	foreach (array('starts' => array('date and time', ''), 'day' => array('date', ''), 'opens' => array('time', ''), 'price' => array('text box', 'number')) as $name => $of) {
		$fields[] = wfpbh_field($name, $of[0], array('format' => api_form_field_format(array('type' => $of[0], 'kind' => $of[1]))));
	}

	$messages = ws_step_post_box_messages(wfpbh_home($fields), array(), 'Write.', '', 'English', '2026-12-28');

	foreach (array('"type":"date and time","format":"YYYY-MM-DD HH:MM"', '"type":"date","format":"YYYY-MM-DD"', '"type":"time","format":"HH:MM"', '"type":"text box","format":"decimal"') as $told) {
		pg_assert_contains($told, $messages[1]['content']);
	}

	pg_assert_contains('A field with a format takes exactly that', $messages[0]['content']);
	pg_assert_false(strpos($messages[0]['content'], 'A date is YYYY-MM-DD') !== false);
	pg_assert_contains('2026-12-28', $messages[0]['content']);
}

// Why the site refused a post reaches the model until a post is written: a
// call in between that failed for another reason does not lose it.
function test_workspace_flow_post_box_hunt_refusal_kept()
{
	wfpbh_copy('ws_step_post_box_call', array(
		'ws_step_ai_key'               => 'return "ai:9";',
		'ws_step_ai_tries'             => 'return array();',
		'ws_step_post_box_normalize'   => 'return array("home" => 12, "publish" => false);',
		'ws_step_post_box_ready'       => 'return array("ok" => true, "owner" => array("id" => 5), "home" => array("kind" => "blog", "__fields" => array()));',
		'ws_step_ai_stored'            => 'return $GLOBALS["wfpbh_kept"];',
		'ws_ai_posts_caller'           => 'return array("error" => "");',
		'ws_ai_posts_read'             => 'return $GLOBALS["wfpbh_read"];',
		'ws_step_post_box_choices_of'  => 'return null;',
		'ws_step_post_box_choices'     => 'return func_get_arg(0);',
		'ws_step_post_box_messages'    => 'return array();',
		'ws_ai_site_language_name'     => 'return "English";',
		'ws_content_rules_writer'      => 'return "";',
		'pg_ai_chat'                   => 'return array("ok" => false, "text" => "");',
		'ws_step_post_box_parse'       => 'return null;',
		'ws_step_ai_unread'            => 'return "x";',
		'ws_step_ai_ask_later'         => '$GLOBALS["wfpbh_extra"] = func_num_args() > 4 ? func_get_arg(4) : array(); return false;',
	), 'wfpbhc_');
	$step = array('id' => 9, 'effect' => 'ai:9', 'result' => '');
	$read = array('posts' => array(), 'by' => '');

	foreach (array('no answer' => $read, 'posts not read' => array('error' => 'x')) as $case => $GLOBALS['wfpbh_read']) {
		$GLOBALS['wfpbh_kept'] = array('prompt' => 'P', 'refused' => 'The Price field is not a number.');
		wfpbhc_ws_step_post_box_call($step, array('id' => 1), array('config' => array()));
		pg_assert_same(array('refused' => 'The Price field is not a number.'), $GLOBALS['wfpbh_extra'], $case);

		$GLOBALS['wfpbh_kept'] = array('prompt' => 'P');
		wfpbhc_ws_step_post_box_call($step, array('id' => 1), array('config' => array()));
		pg_assert_same(array(), $GLOBALS['wfpbh_extra'], $case . ', nothing refused before');
	}
}

// The date field the site's own list stands by: without it a live post is
// the last of the list, so the model is told of it.
function test_workspace_flow_post_box_hunt_list_date()
{
	$home = wfpbh_home(array(wfpbh_field('published on', 'date', array('format' => 'YYYY-MM-DD'))));
	$system = function ($by) use ($home) {
		return ws_step_post_box_messages($home, array(), 'Write.', '', 'English', '2026-12-28', '', '', $by)[0]['content'];
	};

	pg_assert_contains('newest first by its field "published on"', $system('published on'));
	pg_assert_contains('give today there', $system('published on'));
	pg_assert_false(strpos($system(''), 'newest first by') !== false, 'a list that stands by no field');
	pg_assert_false(strpos($system('gone'), 'newest first by') !== false, 'a field the box does not fill');
	pg_assert_contains("(string) (\$read['by'] ?? '')", pg_test_function_source('ws_step_post_box_call'));
}

// A one-line field holds words: tags around them and entities would be read
// on the site as they are written.
function test_workspace_flow_post_box_hunt_plain_title()
{
	$fields = wfpbh_home(array(wfpbh_field('lead', 'text area')))['__fields'];
	$title = function ($title) use ($fields) {
		return ws_step_post_box_parse($fields, json_encode(array('values' => array('title' => $title, 'body' => '<p>R&amp;D</p>', 'lead' => 'a &amp; b'))))['title'];
	};

	pg_assert_same('Bells & "whistles"', $title('<h1><strong>Bells &amp; &quot;whistles&quot;</strong></h1>'));
	pg_assert_same('It’s the shop\'s', $title('It’s the shop&#39;s'));
	pg_assert_same('Prices < 5 and > 3', $title('Prices < 5 and > 3'), 'a sign is no tag');
	pg_assert_same('How to use <video> tags', $title('How to use <video> tags'), 'a tag that is written about stays');
	pg_assert_same('Title', ws_step_post_box_missing(wfpbh_home(), ws_step_post_box_parse($fields, '{"values": {"title": "<b> </b>", "body": "<p>B</p>"}}')), 'tags alone are no title');

	$read = ws_step_post_box_parse($fields, '{"values": {"title": "T", "body": "<p>R&amp;D</p>", "lead": "a &amp; b"}}');
	pg_assert_same(array('<p>R&amp;D</p>', 'a &amp; b'), array($read['body'], $read['lead']), 'long fields are left alone');
}
