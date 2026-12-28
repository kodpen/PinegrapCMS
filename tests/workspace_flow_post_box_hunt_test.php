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
