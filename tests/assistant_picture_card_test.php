<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a picture an assistant draws in a person's talk
 * (includes/workspace/assistant_talk_picture.php): the talk's draw_picture
 * and its arguments, the refusal for a person who may not add files, the
 * request's pictures, the card under the answer, Claude's picture route, a
 * new product carrying a picture, and the copy made when it is applied.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

function assistant_picture_card_test_source($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
}

// The talk's tool: the Studio's arguments without the page and its element,
// nothing required, the side the talk draws when none is asked.
function test_assistant_picture_tool()
{
	$tool = function ($name, $description, $properties, $required) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => $description,
			'parameters' => array('type' => 'object', 'properties' => (object) $properties, 'required' => $required)));
	};
	$made = ws_talk_picture_tool($tool);

	pg_assert_true(is_array($made), 'the tool is offered where pictures are drawn');
	pg_assert_same('draw_picture', $made['function']['name']);
	pg_assert_same(array(), $made['function']['parameters']['required']);

	$properties = (array) $made['function']['parameters']['properties'];

	pg_assert_false(isset($properties['page_id']), 'no page in a talk');
	pg_assert_false(isset($properties['node']), 'no element in a talk');

	foreach (array('file', 'background', 'width', 'height', 'layers', 'alt', 'name') as $key) {
		pg_assert_true(isset($properties[$key]), $key . ' is kept');
	}

	pg_assert_contains((string) WS_TALK_PICTURE_SIDE, $properties['width']['description']);
	pg_assert_contains('copied to a public folder only when the change is applied', $made['function']['description']);
}

// A basic user with no edit right anywhere adds no file: the refusal's
// sentence, not a picture. Everybody else may.
function test_assistant_picture_refusal()
{
	pg_assert_same('You may not add files, so no picture was drawn.', ws_talk_picture_refusal(3, false));
	pg_assert_same('', ws_talk_picture_refusal(3, true), 'a basic user with an edit right');
	pg_assert_same('', ws_talk_picture_refusal(2, false), 'a manager');
	pg_assert_same('', ws_talk_picture_refusal(0, false), 'an administrator');
}

// A request keeps its newest pictures only.
function test_assistant_picture_append()
{
	$pictures = array();

	for ($i = 1; $i <= WS_TALK_PICTURES + 2; $i++) {
		$pictures = ws_talk_picture_append($pictures, array('file_id' => $i));
	}

	pg_assert_same(WS_TALK_PICTURES, count($pictures));
	pg_assert_same(3, $pictures[0]['file_id'], 'the oldest went first');
	pg_assert_same(WS_TALK_PICTURES + 2, $pictures[WS_TALK_PICTURES - 1]['file_id']);
}

// The picture that makes room is told of, with its name.
function test_assistant_picture_card_one_too_many()
{
	$four = array_map(function ($i) {
		return array('file_id' => $i, 'name' => 'tile-' . $i . '.png');
	}, range(1, WS_TALK_PICTURES));

	pg_assert_same(array(), ws_talk_pictures_left(array_slice($four, 1)));
	pg_assert_same(array('tile-1.png'), ws_talk_pictures_left($four));
	pg_assert_same('', ws_talk_pictures_left_told(array()));
	pg_assert_contains('"tile-1.png" is no longer shown', ws_talk_pictures_left_told(array('tile-1.png')));

	foreach (array('ws_talk_picture_draw', 'ws_ai_task_picture_keep') as $function) {
		pg_assert_contains('ws_talk_pictures_left_told(', pg_test_function_source($function), $function . '()');
	}
}

// The card: the picture's address, its size line and the File Manager's
// addresses for "Edit in Artifact Canvas" and "Send to channel"; a file no
// longer there gives none.
function test_assistant_picture_card()
{
	$card = ws_talk_picture_card(array('file_id' => 41, 'width' => 1200, 'height' => 800, 'pending' => false), 'mug navy.png', '/admin/', '/');

	pg_assert_same(41, $card['file_id']);
	pg_assert_same('mug navy.png', $card['name']);
	pg_assert_same('/mug%20navy.png', $card['url']);
	pg_assert_same('1200 × 800, saved to Files', $card['size']);
	pg_assert_same('/admin/view_folders.php?file=41&canvas=1', $card['edit']);
	pg_assert_same('/admin/view_folders.php?file=41&send=1', $card['send']);
	pg_assert_false($card['pending']);

	$binned = ws_talk_picture_card(array('file_id' => 41), 'pgbin_41_mug.png', '/admin/', '/');
	pg_assert_same('mug.png', $binned['name'], 'a file in the Recycle Bin, under its own name');
	pg_assert_same('/pgbin_41_mug.png', $binned['url'], 'the address stays the stored one');

	pg_assert_same(null, ws_talk_picture_card(array('file_id' => 41), '', '/admin/', '/'), 'a file gone');
	pg_assert_same(null, ws_talk_picture_card(array('file_id' => 0), 'x.png', '/admin/', '/'), 'no file');
}

// The copy's memo, by the talk's file: a second apply finds it.
function test_assistant_picture_copy_memo()
{
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/assistant_talk/copy-12.json', ws_talk_picture_copy_path(12));

	$copy = assistant_picture_card_test_source('includes/workspace/assistant_talk_picture.php', 'ws_talk_picture_copy');

	pg_assert_contains('ws_talk_picture_copy_path(', $copy);
	pg_assert_contains("AND folder = '\" . (int) \$folder", $copy, 'the copy made before is used while it is still in the folder');
	pg_assert_contains('ws_talk_picture_copied(', $copy);
	pg_assert_contains('pg_image_editor_canvas_open_doc(', assistant_picture_card_test_source('includes/workspace/assistant_talk_picture.php', 'ws_talk_picture_copied'), 'the layers go with the copy');
}

// The public folder: the product upload folder, else "Products" under the
// top folder; with the applying person's rights.
function test_assistant_picture_folder()
{
	$folder = assistant_picture_card_test_source('includes/workspace/assistant_talk_picture.php', 'ws_talk_picture_folder');

	pg_assert_contains('product_upload_folder_id', $folder);
	pg_assert_contains("pg_top_folder_named('Products', (int) \$user['id'])", $folder, 'a public one, made when there is none');
	pg_assert_contains('pg_folder_edit_access(', $folder);
	pg_assert_contains('pg_recycle_bin_folder_ids(', $folder, 'never into the Recycle Bin');
}

// Claude's route: declared, written with dry run, answering the picture.
function test_assistant_picture_claude_route()
{
	$found = null;

	foreach (ws_claude_api_routes() as $route) {
		if ($route['id'] === 'workspace.claude.requests.picture') {
			$found = $route;
		}
	}

	pg_assert_true(is_array($found), 'the route is declared');
	pg_assert_same('POST', $found['method']);
	pg_assert_same('/workspace/claude/requests/{id}/picture', $found['path']);
	pg_assert_same('workspace:write', $found['scope']);
	pg_assert_true(!empty($found['dry_run']));
	pg_assert_same('WorkspaceClaudePicture', $found['returns']);
	pg_assert_true(function_exists('ws_api_claude_picture'));

	$handler = assistant_picture_card_test_source('includes/workspace/api_claude.php', 'ws_api_claude_picture');

	pg_assert_contains('ws_talk_picture_draw(', $handler, 'in a talk, into its folder');
	pg_assert_contains('pg_design_ai_picture_draw(', $handler, 'in the Studio, for the page');
	pg_assert_true(strpos($handler, 'api_dry_run_stop(') < strpos($handler, 'ws_talk_picture_draw('), 'nothing drawn on a dry run');
	pg_assert_true(strpos($handler, 'ws_api_claude_picture_refusal(') < strpos($handler, 'api_dry_run_stop('), 'a rehearsal refuses the place the drawing would');
	pg_assert_true(strpos($handler, 'pg_design_ai_tools_allowed(') < strpos($handler, 'api_dry_run_stop('), 'and the page');
	pg_assert_contains('/workspace/claude/requests/{id}/picture', ws_claude_instructions_text_for_test());
}

function ws_claude_instructions_text_for_test()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
}

// Pinegrap AI's draw_picture in a talk goes to the talk's folder; in the
// Studio it stays the Studio's.
function test_assistant_picture_ai_routing()
{
	$run = assistant_picture_card_test_source('includes/workspace/ai.php', 'ws_ai_tool_run');

	pg_assert_contains('return ws_talk_picture_draw($asker, $row, (array) $args);', $run);
	pg_assert_true(strpos($run, 'ws_talk_picture_draw(') < strpos($run, 'pg_design_ai_tool_run('), 'before the Studio\'s routing');

	pg_assert_contains('ws_talk_picture_tool($tool)', assistant_picture_card_test_source('includes/workspace/ai.php', 'ws_ai_tools'));
	pg_assert_same('Drew a picture', ws_talk_work_label('draw_picture'));
}

// A new product may carry its pictures.
// A talk's picture of the person counts as a picture they may use, and
// applying the change copies it first, writing nothing when it cannot.
function test_assistant_picture_product()
{
	$check = assistant_picture_card_test_source('includes/workspace/product_reach.php', 'ws_pr_check');

	pg_assert_contains('ws_talk_picture_named(', $check);

	$write = assistant_picture_card_test_source('includes/workspace/changes.php', 'ws_change_write_product');

	pg_assert_true(strpos($write, 'ws_talk_picture_publish(') < strpos($write, 'pg_pb_create_product('), 'copied before anything is written');
	pg_assert_contains("ws_pr_write(array('id' => \$id), ", $write, 'a new product gets its pictures');
	pg_assert_true(in_array('images', ws_pr_field_names(), true));
}

// The panel: the card's words and its drawing under the answer.
function test_assistant_picture_panel()
{
	$words = pg_assistant_panel_words();

	foreach (array('edit_canvas', 'send_channel', 'draw_again', 'draw_again_text', 'drawing') as $key) {
		pg_assert_true(isset($words[$key]) && ($words[$key] !== ''), $key);
	}

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');

	pg_assert_contains('item.pictures', $js);
	pg_assert_contains('words.edit_canvas', $js);
	pg_assert_contains('again: again', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js'));

	$extras = assistant_picture_card_test_source('includes/workspace/assistant_talk_cards.php', 'ws_talk_extras');

	pg_assert_contains("['pictures']", $extras);

	$folders = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains("\$initial_action = 'canvas';", $folders);
	pg_assert_contains("\$initial_action = 'ws_send';", $folders);
}
