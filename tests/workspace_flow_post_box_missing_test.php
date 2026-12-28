<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a post of the flow box "Write a post" needs (includes/
 * workspace/flow_post_box.php): a plain form's record needs its required
 * fields and nothing else, an article its title and its text; the model is
 * told so before it writes, and an answer that lacks one is told which.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function wfpbm_field($name, $type, $more = array())
{
	return $more + array('name' => $name, 'label' => ucfirst($name), 'type' => $type, 'role' => null, 'required' => false, 'rich_text' => false, 'multiple' => false, 'kind' => null, 'format' => null, 'options' => array());
}

function wfpbm_home($kind, $fields)
{
	return array('__fields' => $fields) + ws_ai_posts_home_present(array('page_id' => 12, 'name' => 'Home', 'posts' => 0), $kind, 'studio', $fields);
}

// Text boxes for the subject and the message, both required, and one long
// field that is not.
function wfpbm_contact()
{
	$required = array('required' => true);

	return wfpbm_home('form', array(wfpbm_field('name', 'text box'), wfpbm_field('subject', 'text box', $required), wfpbm_field('message', 'text box', $required),
		wfpbm_field('mail', 'email address', $required), wfpbm_field('photo', 'file upload', $required), wfpbm_field('more', 'text area')));
}

function wfpbm_blog($more = array())
{
	return wfpbm_home('blog', array_merge(array(wfpbm_field('title', 'text box', array('role' => 'title')), wfpbm_field('body', 'text area', array('rich_text' => true))), $more));
}

// The marks and the rules the model is sent for a home.
function wfpbm_told($home)
{
	$messages = ws_step_post_box_messages($home, array(), 'Write.', '', 'English', '2026-12-28');
	preg_match('~<<<fields>>>\s*(.*?)\s*<<<end fields>>>~s', $messages[1]['content'], $block);
	$required = array_filter((array) json_decode((string) ($block[1] ?? ''), true), function ($field) {
		return !empty($field['required']);
	});

	return array('required' => array_values(array_column($required, 'name')), 'rules' => $messages[0]['content']);
}

function test_workspace_flow_post_box_missing_optional_text_of_a_form()
{
	$home = wfpbm_contact();
	$values = array('subject' => 'S', 'message' => 'M', 'mail' => 'a@example.com');

	pg_assert_same($values, ws_step_post_box_parse($home['__fields'], json_encode(array('values' => $values))), 'an answer with every required field is read');
	pg_assert_same('', ws_step_post_box_missing($home, $values), 'the long field and the name may stay empty; the box gives no picture');
	pg_assert_same('Message', ws_step_post_box_missing($home, array('message' => ' ') + $values));
	pg_assert_same('Mail', ws_step_post_box_missing($home, array('subject' => 'S', 'message' => 'M')));
	pg_assert_same(array('subject', 'message', 'mail'), wfpbm_told($home)['required']);
}

// A draft with its title and its text was taken before, whatever else the
// model had nothing for.
function test_workspace_flow_post_box_missing_a_form_with_title_and_text()
{
	$price = wfpbm_home('form', array(wfpbm_field('title', 'text box'), wfpbm_field('body', 'text area'), wfpbm_field('price', 'text box', array('required' => true))));

	pg_assert_same('', ws_step_post_box_missing($price, array('title' => 'T', 'body' => 'B')));
	pg_assert_same('Price', ws_step_post_box_missing($price, array('title' => 'T')));

	$free = wfpbm_home('form', array(wfpbm_field('title', 'text box'), wfpbm_field('body', 'text area')));
	pg_assert_same('Body', ws_step_post_box_missing($free, array('title' => 'T')), 'a form that requires nothing does not say what a post is');
	pg_assert_same(array('title', 'body'), wfpbm_told($free)['required']);
}

// A blog's article without its text would go live empty.
function test_workspace_flow_post_box_missing_text_of_an_article()
{
	foreach (array('blog', 'collection', 'page') as $kind) {
		$home = array('kind' => $kind) + wfpbm_blog();
		pg_assert_same('Body', ws_step_post_box_missing($home, array('title' => 'T')), $kind);
		pg_assert_same('Body', ws_step_post_box_missing($home, array('title' => 'T', 'body' => '<p> </p>')), $kind);
		pg_assert_same('Title', ws_step_post_box_missing($home, array('body' => '<p>B</p>')), $kind);
		pg_assert_same('', ws_step_post_box_missing($home, array('title' => 'T', 'body' => '<p>B</p>')), $kind);
		pg_assert_same(array('title', 'body'), wfpbm_told($home)['required'], $kind . ': told before it writes');
	}
}

// A form may open with a long field for a film: any of them holds the text.
function test_workspace_flow_post_box_missing_several_long_fields()
{
	$home = wfpbm_blog(array(wfpbm_field('film', 'text area')));

	pg_assert_same('', ws_step_post_box_missing($home, array('title' => 'T', 'film' => 'F')));
	pg_assert_same('Body', ws_step_post_box_missing($home, array('title' => 'T')));

	$told = wfpbm_told($home);
	pg_assert_same(array('title'), $told['required'], 'none of the two is required by itself');
	pg_assert_contains('fill at least one of the fields "body", "film"', $told['rules']);
	pg_assert_false(strpos(wfpbm_told(wfpbm_blog())['rules'], 'at least one of the fields'));
	pg_assert_false(strpos(wfpbm_told(wfpbm_contact())['rules'], 'at least one of the fields'));
}

// The answer that lacks a field is asked for again soon, with the field's
// name for the person and the model.
function test_workspace_flow_post_box_missing_is_told_soon()
{
	$answers = array(
		'ws_step_ai_key'              => 'return "ai:9";',
		'ws_step_ai_tries'            => 'return array();',
		'ws_step_post_box_normalize'  => 'return array("home" => 12, "publish" => false);',
		'ws_step_post_box_ready'      => 'return array("ok" => true, "owner" => array("id" => 5), "home" => wfpbm_blog());',
		'ws_step_ai_stored'           => 'return array("prompt" => "P");',
		'ws_ai_posts_caller'          => 'return array("error" => "");',
		'ws_ai_posts_read'            => 'return array("posts" => array(), "by" => "");',
		'ws_step_post_box_choices_of' => 'return null;',
		'ws_step_post_box_choices'    => 'return func_get_arg(0);',
		'ws_step_post_box_messages'   => 'return array();',
		'ws_ai_site_language_name'    => 'return "English";',
		'ws_content_rules_writer'     => 'return "";',
		'pg_ai_chat'                  => 'return array("ok" => true, "text" => $GLOBALS["wfpbm_answer"]);',
		'ws_step_ai_ask_later'        => '$GLOBALS["wfpbm_later"] = func_get_args(); return false;',
	);
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function wfpbm_' . $name . '() { ' . $body . " }\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge(array('ws_step_post_box_call'), array_keys($answers))) . ')\(/', 'wfpbm_$1(', $code . pg_test_function_source('ws_step_post_box_call')));
	$ask = function ($answer) {
		$GLOBALS['wfpbm_answer'] = $answer;
		wfpbm_ws_step_post_box_call(array('id' => 9, 'effect' => 'ai:9', 'result' => ''), array('id' => 1), array('config' => array()));

		return $GLOBALS['wfpbm_later'];
	};

	$later = $ask('{"values": {"title": "T"}}');
	pg_assert_same('The answer left “Body” empty, and the post needs it.', $later[2]);
	pg_assert_true(($later[3] > time()) && ($later[3] <= time() + WS_STEP_POST_BOX_AGAIN), 'within a minute, not in an hour');
	pg_assert_same(array('refused' => $later[2]), $later[4], 'the next request says it');
	pg_assert_contains($later[2], ws_step_post_box_messages(wfpbm_blog(), array(), 'Write.', '', 'English', '2026-12-28', $later[4]['refused'])[1]['content']);

	$unread = $ask('Here is your post.');
	pg_assert_same('Pinegrap AI gave an answer the box could not read.', $unread[2], 'what cannot be read is still said so');
	pg_assert_same(0, $unread[3]);
}
