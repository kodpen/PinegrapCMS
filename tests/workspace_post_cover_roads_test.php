<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a post asked for with a cover (includes/workspace/ai_posts.php,
 * change_cover.php): whatever picture draft_post is given, the draft is
 * written and one card sets the cover, or the answer says how one is made.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * draft_post into a blog with a "cover" upload field, copied under the prefix
 * wpcr_ with the form, the files and the change's own tool played: file 40 is
 * an upload made for the field, 71 one drawn in the talk, 80 one refused.
 *
 * @param mixed $picture the value given for "cover", null for none
 * @param array $with    may (false: the person may not change posts), drew
 * @param array $state   by reference
 * @return array the tool's answer, with saved (the values written) and
 *               proposed (the calls made)
 */
function wpcr_run($picture, $with = array(), &$state = array())
{
	$GLOBALS['wpcr'] = $with + array('may' => true, 'drew' => array(), 'saved' => null, 'proposed' => array());

	if (!function_exists('wpcr_ws_ai_posts_tool_run')) {
		$home = 'array("home" => 12, "name" => "Blog", "kind" => "blog", "__fields" => array(array("name" => "title", "type" => "text box"), array("name" => "cover", "type" => "file upload", "kind" => "image", "role" => "cover")))';
		$answers = array(
			'ws_ai_posts_offered'          => 'return true;',
			'ws_report_ai_channel_passes'  => 'return true;',
			'ws_report_ai_request_channel' => 'return null;',
			'ws_ai_posts_all_homes'        => 'return array("error" => "", "lacks" => "", "caller" => array("owner" => array("id" => 5, "role" => 3)), "homes" => array(12 => ' . $home . '));',
			'ws_ai_posts_save'             => '$GLOBALS["wpcr"]["saved"] = func_get_arg(3); return array("post" => array("id" => 803, "url" => "https://example.com/edit"), "visible" => false, "removed" => array());',
			'ws_ai_posts_keep'             => 'return null;',
			'ws_change_allowed'            => 'return $GLOBALS["wpcr"]["may"];',
			'pg_submitted_form_fields'     => 'return array(array("id" => 1, "name" => "title", "type" => "text box", "upload_folder_id" => 0), array("id" => 2, "name" => "cover", "type" => "file upload", "upload_folder_id" => 9));',
			'api_form_upload_file'         => 'return array("id" => func_get_arg(0));',
			'api_form_upload_file_refusal' => 'return ((func_get_arg(0)["id"] === 40) && (func_get_arg(1)["kind"] === "image")) ? "" : "upload it with POST /files";',
			'ws_change_cover_by_name'      => 'return (func_get_arg(1) === "bell.png") ? 71 : 0;',
			'ws_talk_pictures_of'          => 'return $GLOBALS["wpcr"]["drew"];',
			'ws_ai_propose_change'         => '$state = func_get_arg(1); $call = func_get_arg(2); $GLOBALS["wpcr"]["proposed"][] = array("call" => $call, "seen" => in_array("form:803", $state["seen"], true), "kinds" => isset($state["change_kinds"])); return ($call["fields"]["files"]["cover"] === 80) ? array("error" => "80 is not a file you may use here.") : array("ok" => true, "note" => "Proposed, not done.");',
		);
		$copied = array('ws_ai_posts_tool_run', 'ws_ai_rt_posts', 'ws_change_cover_apart', 'ws_change_cover_propose', 'ws_change_cover_drafted');
		$code = '';

		foreach ($answers as $function => $body) {
			$code .= 'function wpcr_' . $function . '() { ' . $body . " }\n";
		}

		foreach ($copied as $function) {
			$code .= pg_test_function_source($function) . "\n";
		}

		eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($copied, array_keys($answers))) . ')\(/', 'wpcr_$1(', $code));
	}

	$values = array('title' => 'Bike bells') + (($picture === null) ? array() : array('cover' => $picture));
	$done = wpcr_ws_ai_posts_tool_run(array('id' => 1, 'channel_id' => 4), $state, 'draft_post', array('home' => 12, 'values' => $values), array('id' => 5, 'role' => 3));

	return $done + array('saved' => $GLOBALS['wpcr']['saved'], 'proposed' => $GLOBALS['wpcr']['proposed']);
}

// A picture drawn first and given to draft_post: the draft is written without
// it and the picture is on one card, for that draft.
function test_workspace_post_cover_roads_drawn_first()
{
	foreach (array(71, '71', array(71), 'bell.png', 'canvas:12') as $picture) {
		$state = array('change_kinds' => array('page'));
		$done = wpcr_run($picture, array(), $state);
		$named = json_encode($picture);

		pg_assert_same(true, $done['drafted'] ?? null, $named);
		pg_assert_same(array('title' => 'Bike bells'), $done['saved'], $named . ' is not sent to the form');
		pg_assert_same(1, count($done['proposed']), $named . ' one card');
		pg_assert_same(array('type' => 'form', 'action' => 'update', 'id' => 803, 'fields' => array('files' => array('cover' => ($picture === 'canvas:12') ? $picture : 71))), $done['proposed'][0]['call'], $named);
		pg_assert_same(array(true, false), array($done['proposed'][0]['seen'], $done['proposed'][0]['kinds']), 'the draft is known, the kinds are not asked for');
		pg_assert_same(array('page'), $state['change_kinds'], 'the kinds are put back');
		pg_assert_contains('Proposed, not done.', $done['cover']);
	}
}

// A file uploaded for the field goes into the draft as before.
function test_workspace_post_cover_roads_uploaded()
{
	$done = wpcr_run(40);

	pg_assert_same(array('title' => 'Bike bells', 'cover' => 40), $done['saved']);
	pg_assert_same(array(), $done['proposed']);
	pg_assert_true(!isset($done['cover']) || ($done['cover'] === ''), 'nothing to say');
}

// No picture given: the answer gives the call, with what was drawn if any.
function test_workspace_post_cover_roads_none_given()
{
	$done = wpcr_run(null);

	pg_assert_same(array(), $done['proposed'], 'nothing is guessed');
	pg_assert_contains('never answer that you cannot', $done['cover']);
	pg_assert_contains('propose_change with type form, id 803, field files and value {"cover": "canvas:', $done['cover']);

	$done = wpcr_run('', array('drew' => array(array('file_id' => 70), array('file_id' => 71), array('file_id' => 0))));
	pg_assert_same(array('title' => 'Bike bells'), $done['saved']);
	pg_assert_contains('value {"cover": 71}', $done['cover'], 'the newest one drawn');
}

// A picture that cannot be used costs the post nothing: the reason and the
// road are told.
function test_workspace_post_cover_roads_refused()
{
	$done = wpcr_run(80);
	pg_assert_same(true, $done['drafted'] ?? null);
	pg_assert_contains('80 is not a file you may use here.', $done['cover']);
	pg_assert_contains('draw_canvas', $done['cover']);

	$done = wpcr_run('https://openverse.example/bell.jpg');
	pg_assert_same(true, $done['drafted'] ?? null);
	pg_assert_same(array(), $done['proposed']);
	pg_assert_contains('no picture of this site', $done['cover']);
	pg_assert_contains('draw_canvas', $done['cover']);
}

// A person who may not change posts gets the draft and no card.
function test_workspace_post_cover_roads_not_theirs()
{
	$done = wpcr_run(71, array('may' => false));

	pg_assert_same(true, $done['drafted'] ?? null);
	pg_assert_same(array(), $done['proposed']);
	pg_assert_contains('may not change it here', $done['cover']);
	pg_assert_true(empty(wpcr_run(null, array('may' => false))['cover']), 'no road they cannot take');
}

// The homes tell the road before anything is drawn, where a home has a
// picture field; draw_picture tells it with the picture.
function test_workspace_post_cover_roads_told_before()
{
	$upload = array(array('name' => 'cover', 'type' => 'file upload'));

	pg_assert_contains('Write the draft first', ws_change_cover_homes_told(array(array('kind' => 'page'), array('kind' => 'blog', '__fields' => $upload))));
	pg_assert_same('', ws_change_cover_homes_told(array(array('kind' => 'page', '__fields' => $upload), array('kind' => 'blog', '__fields' => array(array('name' => 'title', 'type' => 'text box'))))));
	pg_assert_contains('ws_change_cover_homes_told($homes)', pg_test_function_source('ws_ai_posts_tool_run'));
	pg_assert_contains('draft_post with \' . $file_id', pg_test_function_source('ws_talk_picture_draw'));
}

// The change names a drawn picture by its file.
function test_workspace_post_cover_roads_value()
{
	pg_assert_same('file:71', ws_cp_canvas('canvas:file:71'));
	pg_assert_same('file:71', ws_cp_canvas(array('id' => 0, 'canvas' => 'file:71')));
	pg_assert_same(12, ws_cp_canvas(array('canvas' => '12')));

	foreach (array('canvas:file:0', 'canvas:file:', 'canvas:file:7x', array('canvas' => array(1)), array('id' => 9), 71) as $value) {
		pg_assert_same(0, ws_cp_canvas($value), json_encode($value));
	}

	pg_assert_same(array(71, 0, 0), array(ws_change_cover_file('file:71'), ws_change_cover_file(71), ws_change_cover_file(0)));
	pg_assert_true(ws_change_takes_canvas(array('record_type' => 'form', 'action' => 'update', 'fields' => json_encode(array(array('name' => 'files', 'from' => null, 'to' => array('cover' => array('id' => 0, 'canvas' => 'file:71'))))))), 'a person presses it');
}

// Pressed, the picture is copied to where visitors open it; the rights are
// asked again, and one not drawn yet leaves the card waiting.
function test_workspace_post_cover_roads_applied()
{
	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_cover_run.php') . ' 2>&1', $lines);
	$out = json_decode(implode("\n", $lines), true)['drawn_file'] ?? null;
	pg_assert_true(is_array($out), 'it ran: ' . implode("\n", $lines));

	pg_assert_same(array('cover' => array('id' => 91, 'name' => 'Drawn-1.png', 'new' => 1)), $out['laid']['values']['files']);
	pg_assert_same(array(array(71, 4)), $out['copied'], 'into the open folder');
	pg_assert_contains('not drawn yet', $out['pending']['error']);
	pg_assert_same(1, $out['tried'], 'the server was asked to draw it');
	pg_assert_true(isset($out['closed']['error']) && !isset($out['closed']['fields']), 'asked again at the press: not one they may not open');
	pg_assert_same(1, $out['copies'], 'and no copy of it is made');
	pg_assert_same('', $out['refused'][0]);
	pg_assert_contains('75 is not a file you may use here', $out['refused'][1], 'another conversation\'s');
	pg_assert_contains('76 is not a file you may use here', $out['refused'][2], 'no drawn one');
	pg_assert_same(array('Drawn.png', 'A canvas'), $out['shown'], 'named in its own conversation only');
}
