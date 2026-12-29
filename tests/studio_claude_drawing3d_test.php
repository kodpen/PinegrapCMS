<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for 3D drawings in the Page Design Studio's own chat
 * (includes/fn/picture_drawing_3d.php): Claude's routes and brief for a page,
 * a draft laid under a picture within an answer's limits, and the row a draft
 * of either assistant has on the tab's work list, drawn, refused or stopped.
 * The address is the stand-in for sandboxes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/claude_drawing3d_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing_3d.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas_drawing3d.php');

const STUDIO_CLAUDE_DRAWING3D_SCENE = '{"size":[1600,900],"stage":"lilac","items":[{"id":"cup","object":"sneaker","at":[0.7,0]}]}';

// Runs $test with a request of the Studio, a context whose request stands in
// $status, and takes both of its files away again.
function studio_claude_drawing3d_test_request($test, array $options = array())
{
	$status = 'running';
	$row = array('id' => 1900000000 + random_int(1, 9999999), 'requested_by' => 3, 'channel_id' => 0, 'page_id' => 7, 'note_id' => 0, 'agent' => 'claude');
	$context = canvas_ai_drawing3d_test_context($options) + array(
		'sees'   => true,
		'design' => function () {
			return array();
		},
	);
	$context['status'] = function () use (&$status) {
		return $status;
	};

	try {
		$test($row, $context, $status);
	} finally {
		@unlink(ws_talk_work_path($row['id']));
		@unlink(pg_design_ai_work_path($row['id']));
	}
}

function studio_claude_drawing3d_test_draw($row, $context, array $args = array())
{
	$state = array();

	return pg_picture_drawing_3d_run($row, $state, 'draw_3d', $args + array('as' => 'ground', 'scene' => STUDIO_CLAUDE_DRAWING3D_SCENE), $context);
}

function studio_claude_drawing3d_test_rows($row, $status)
{
	return array_map(function ($line) {
		return array($line['state'], $line['what'], $line['result']);
	}, pg_design_ai_work_present(pg_design_ai_work_read($row['id'])['lines'], $status));
}

// ── Claude's routes ──────────────────────────────────────────────────────────

function test_studio_claude_drawing3d_routes()
{
	$windows = ws_assistant_claude_routes();

	foreach (array('drawing_guide', 'drawing_draft', 'drawing_picture') as $name) {
		pg_assert_true(in_array('studio', $windows['workspace.claude.requests.' . $name]['kinds'], true), $name);
	}

	$picture = array_column(claude_drawing3d_test_routes()['workspace.claude.requests.picture']['params'], null, 'name');
	pg_assert_true(isset($picture['drawing']), 'a draft under the words of a picture');
	$source = pg_test_function_source('ws_api_claude_picture');
	pg_assert_contains("'drawing'", $source);
	pg_assert_contains('pg_picture_drawing_3d_draw($row, $asker, $page', $source);
	$refused = strpos($source, "elsewhere it is laid on a canvas.'), 'drawing');");
	$stop    = strpos($source, "api_dry_run_stop('drawn'");
	pg_assert_true($refused !== false && $stop !== false && $refused < $stop, 'refused elsewhere before the rehearsal\'s stop');
}

// The gate the three routes share asks for the page and the right to change
// it, before anything of 3D is run.
function test_studio_claude_drawing3d_right()
{
	$gate = pg_test_function_source('ws_api_claude_drawing_request');

	foreach (array('pg_design_ai_tools_allowed($talk[\'row\'], $talk[\'asker\'])', 'pg_design_ai_page($talk[\'row\'][\'page_id\'])', "api_fail(403, 'forbidden'") as $part) {
		pg_assert_contains($part, $gate);
	}

	pg_assert_same(false, pg_design_ai_user_may(array('id' => 9, 'role' => 3)), 'a person who may not change a page\'s design');
	pg_assert_same(true, pg_design_ai_user_may(array('id' => 9, 'role' => 1)));

	// Asked again as a draft is ordered: nothing is drawn for that person.
	studio_claude_drawing3d_test_request(function ($row, $context) {
		$told = studio_claude_drawing3d_test_draw($row, array('design' => function () {
			return null;
		}) + $context);
		pg_assert_same('not_canvas', $told['code'] ?? '');
		pg_assert_same(409, ws_api_claude_drawing_refusal($told)['status']);
		pg_assert_true(empty(ws_talk_work_file($row['id'])['drawings3d']));
	});
}

// ── What it is told ──────────────────────────────────────────────────────────

function test_studio_claude_drawing3d_told()
{
	$context = canvas_ai_drawing3d_test_context();
	$brief = implode("\n", pg_picture_drawing_3d_brief(57, $context));
	pg_assert_contains('GET /workspace/claude/requests/57/3d-guide', $brief);
	pg_assert_contains('page', $brief);

	foreach (array(array('key' => ''), array('on' => false), array('demo' => true)) as $more) {
		pg_assert_same(array(), pg_picture_drawing_3d_brief(57, $more + $context), 'no word of 3D: ' . json_encode($more));
	}

	pg_drawing_3d_state_set(array('used_until' => array('draft' => DRAWING_3D_TEST_NOW + 3600)), $context);
	pg_assert_same(array(), pg_picture_drawing_3d_brief(57, $context), 'the day used up');

	// The page's own line in place of the talk's, for a request of the Studio alone.
	$parts = pg_test_function_source('ws_talk_canvas_design_parts');
	pg_assert_contains('pg_picture_drawing_3d_brief(', $parts);
	pg_assert_contains("(\$row['note_id'] ?? 0) === 0", $parts);

	$how = pg_picture_drawing_3d_how(57, array('read_3d_guide', 'draw_3d'));

	foreach (array('GET /workspace/claude/requests/57/3d-guide', 'POST /workspace/claude/requests/57/3d-drafts', '/3d-drafts/{n}/picture', 'POST /workspace/claude/requests/57/picture', 'POST /design/pages/{id}/proposals') as $route) {
		pg_assert_contains($route, $how);
	}

	pg_assert_same(0, preg_match('/draw_3d|read_3d_guide|_canvas|draw_picture|canvas-steps|next turn/', $how), 'no tool Claude does not have, no canvas');
	pg_assert_same('', pg_picture_drawing_3d_how(57, array()));

	// A refusal names the picture route, not the canvas's.
	$full = ws_api_claude_drawing_routed(ws_canvas_ai_drawing_full()['error'], 57, 'studio');
	pg_assert_contains('Place the best of them with POST /workspace/claude/requests/57/picture', $full);
}

// ── A draft and its limits ───────────────────────────────────────────────────

function test_studio_claude_drawing3d_limits()
{
	studio_claude_drawing3d_test_request(function ($row, $context) {
		$told = studio_claude_drawing3d_test_draw($row, $context);
		pg_assert_same(array('d1', array(1600, 900)), array($told['drawing'] ?? $told, $told['board'] ?? null));
		pg_assert_same('d1', studio_claude_drawing3d_test_draw($row, $context)['drawing'], 'the same recipe keeps its name');

		$turned = studio_claude_drawing3d_test_draw($row, $context, array('turning' => true));
		pg_assert_same(array('invalid', 'turning'), array($turned['code'], $turned['field']), 'a picture of a page stands still');

		for ($n = 2; $n <= WS_CANVAS_AI_DRAFTS + 1; $n++) {
			$told = studio_claude_drawing3d_test_draw($row, $context, array('scene' => '{"size":[1600,900],"items":[{"id":"cup","object":"sneaker","at":[0.' . $n . ',0]}]}'));
		}

		pg_assert_same(array(409, 'limit'), array_slice(array_values(ws_api_claude_drawing_refusal($told)), 0, 2), 'the seventh draft');
		pg_assert_same(0, preg_match('/_canvas/', $told['error']), $told['error']);

		// Three are placed, one that made no picture is given back.
		$place = function ($args, $answer = array('ok' => true, 'laid' => array())) use ($row, $context) {
			return pg_picture_drawing_3d_draw($row, array('id' => 3), array('page_id' => 7), array(), $args, array('draw' => function ($asker, $page, $tree, $args, $ground) use ($answer) {
				return $answer + array('board' => $ground['board']);
			}) + $context);
		};

		$lost = $place(array('drawing' => 'd1'), array('error' => ws_canvas_design3d_lost()));
		pg_assert_same(503, ws_api_claude_drawing_refusal($lost)['status']);
		pg_assert_same(0, (int) ws_talk_work_file($row['id'])['placed3d'], 'given back');

		for ($n = 1; $n <= WS_CANVAS_AI_DRAWINGS; $n++) {
			pg_assert_same(array(1600, 900), $place(array('drawing' => 'd1'))['board']);
		}

		pg_assert_same('limit', $place(array('drawing' => 'd1'))['code'], 'the fourth drawing');
		$unknown = $place(array('drawing' => 'd9'));
		pg_assert_same(array(422, 'validation_failed', 'drawing'), array_slice(array_values(ws_api_claude_drawing_refusal($unknown)), 0, 3));
	});

	// Switched off before anything was drawn; the day used up.
	studio_claude_drawing3d_test_request(function ($row, $context) {
		$off = array('on' => false) + $context;
		pg_assert_same(array(403, 'drawing_off'), array_slice(array_values(ws_api_claude_drawing_refusal(studio_claude_drawing3d_test_draw($row, $off))), 0, 2));
		pg_assert_same('off', pg_picture_drawing_3d_draw($row, array(), array(), array(), array('drawing' => 'd1'), $off)['code']);

		pg_drawing_3d_state_set(array('used_until' => array('draft' => DRAWING_3D_TEST_NOW + 3600)), $context);
		$used = ws_api_claude_drawing_refusal(studio_claude_drawing3d_test_draw($row, $context));
		pg_assert_same(array(429, 'quota_exceeded', 3600), array($used['status'], $used['code'], $used['wait']));
	});
}

// ── The work list ────────────────────────────────────────────────────────────

function test_studio_drawing3d_row_ends()
{
	$words = ws_talk_work_label('draw_3d');

	studio_claude_drawing3d_test_request(function ($row, $context) use ($words) {
		studio_claude_drawing3d_test_draw($row, $context);
		pg_assert_same(array(array('done', $words, '')), studio_claude_drawing3d_test_rows($row, 'running'), 'the canvas\'s words, drawn');

		studio_claude_drawing3d_test_draw($row, $context, array('scene' => 'no recipe'));
		pg_assert_same(array('refused', $words, lang('Not done')), studio_claude_drawing3d_test_rows($row, 'running')[1], 'refused');

		// The page's other lines stay as they were.
		pg_assert_same('done', pg_design_ai_work_present(array(array('kind' => 'read', 'where' => 'Home', 'ok' => true)))[0]['state']);
	});

	// Pinegrap AI's draft leaves the same row.
	studio_claude_drawing3d_test_request(function ($row, $context) use ($words) {
		$state = array();
		$told = ws_canvas_ai_drawing_run(array('agent' => 'ai') + $row, $state, 'draw_3d', array('as' => 'ground', 'scene' => STUDIO_CLAUDE_DRAWING3D_SCENE), $context);
		pg_assert_same('d1', $told['drawing'] ?? $told);
		pg_assert_same(array(array('done', $words, '')), studio_claude_drawing3d_test_rows($row, 'answered'));
	});
}

function test_studio_drawing3d_row_stopped()
{
	$words = ws_talk_work_label('draw_3d');

	studio_claude_drawing3d_test_request(function ($row, $context, &$status) use ($words) {
		// Stop while the draft is waited for: its place is asked after the order.
		$design = $context['design'];
		$context['design'] = function ($row, $message_id) use ($design, &$status) {
			pg_assert_same(array(), studio_claude_drawing3d_test_rows($row, 'running'), 'the list\'s turning line stands for it');
			$status = 'cancelled';

			return $design($row, $message_id);
		};
		studio_claude_drawing3d_test_draw($row, $context);
		pg_assert_same(array(array('stopped', $words, lang('Stopped'))), studio_claude_drawing3d_test_rows($row, 'cancelled'), 'stopped, not done');
		pg_assert_same(array(array('refused', $words, lang('Not done'))), studio_claude_drawing3d_test_rows($row, 'failed'), 'any other end');
		pg_assert_contains('(not finished)', pg_design_ai_work_line_text(pg_design_ai_work_read($row['id'])['lines'][0]));

		// After Stop nothing more is ordered or laid, and no row is added.
		$told = studio_claude_drawing3d_test_draw($row, $context, array('scene' => '{"items":[]}'));
		pg_assert_same(array(409, 'closed'), array_slice(array_values(ws_api_claude_drawing_refusal($told)), 0, 2));
		pg_assert_same('closed', pg_picture_drawing_3d_draw($row, array(), array(), array(), array('drawing' => 'd1'), $context)['code']);
		pg_assert_same(1, count(ws_talk_work_file($row['id'])['drawings3d']));
		pg_assert_same(1, count(studio_claude_drawing3d_test_rows($row, 'cancelled')));
	});

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	pg_assert_contains("stopped: 'bi-pause-fill'", $script);
	pg_assert_contains("line.state === 'stopped'", $script);
}

// A draft still being drawn after the two waits keeps one row until the call
// that asks for it again.
function test_studio_drawing3d_row_slow()
{
	studio_claude_drawing3d_test_request(function ($row, $context) {
		$mark = pg_picture_drawing_3d_begun($row['id'], array('as' => 'ground'));
		pg_picture_drawing_3d_ended($row['id'], $mark, array('drawing' => 'd1', 'state' => 'running'));
		pg_assert_same(array(), studio_claude_drawing3d_test_rows($row, 'running'));

		$mark = pg_picture_drawing_3d_begun($row['id'], array('from' => 'd1'));
		pg_picture_drawing_3d_ended($row['id'], $mark, array('drawing' => 'd1'));
		pg_assert_same(array('done'), array_column(pg_design_ai_work_present(pg_design_ai_work_read($row['id'])['lines'], 'running'), 'state'));
	});
}

// Calls sent at once each keep their row.
function test_designer_ai_work_changed_at_once()
{
	studio_claude_drawing3d_test_request(function ($row) {
		$code = 'define("PG_TEST_RUNNER", true); define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); require PG_FUNCTIONS_DIR . "/includes/designer_ai_work.php";'
			. ' for ($i = 0; $i < 40; $i++) { pg_design_ai_work_change(' . $row['id'] . ', function ($work) { $work["n"] = ($work["n"] ?? 0) + 1; usleep(200); return $work; }); }';
		$runs = array();

		for ($i = 0; $i < 4; $i++) {
			$runs[] = proc_open(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code), array(), $pipes);
		}

		array_map('proc_close', $runs);
		pg_assert_same(160, pg_design_ai_work_read($row['id'])['n'] ?? 0);
	});
}
