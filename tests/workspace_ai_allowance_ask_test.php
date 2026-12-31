<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A spent daily Pinegrap AI allowance is asked about again before it renews
 * (ws_ai_allowance_ask(), includes/workspace/ai_allowance.php): raised, still
 * spent, spent again, no answer, another hold; how often the licence is
 * asked; and the line of a question that waits, on the screens that draw it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What a case of helpers/ai_allowance_ask_run.php leaves; null when PHP
// cannot be started again or has no SQLite.
function workspace_ai_allowance_ask_run($case)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/ai_allowance_ask_run.php') . ' ' . escapeshellarg($case) . ' 2>&1', $lines);
	$parts = explode('@@RESULT@@', implode("\n", $lines), 2);
	$read = json_decode($parts[1] ?? '', true);
	pg_assert_true(is_array($read) && (trim($parts[0]) === ''), $case . ' answers cleanly: ' . implode("\n", $lines));

	return $read;
}

function test_workspace_ai_allowance_ask_still_spent_waits_out_loud()
{
	$read = workspace_ai_allowance_ask_run('spent');

	if ($read === null) {
		return;
	}

	pg_assert_false($read['ran'], 'a site refused with tokens left is not let through by them');
	pg_assert_true($read['held'], 'the hold stays');
	pg_assert_true(($read['asked'] >= 11) && ($read['asked'] <= 12), 'ten questions, an hour: ' . $read['asked'] . ' askings');
	pg_assert_same(1, preg_match('/^Waiting: Today\'s Pinegrap AI allowance is used up\. It renews at \d\d:\d\d\. Next try: \d\d\.\d\d\.\d{4} \d\d:\d\d\.$/', $read['line']), $read['line']);
}

function test_workspace_ai_allowance_ask_raised_lifts_the_hold()
{
	$read = workspace_ai_allowance_ask_run('raised');

	if ($read === null) {
		return;
	}

	pg_assert_false($read['at_once'], 'just refused: not asked yet');
	pg_assert_same(0, $read['asked_at_once']);
	pg_assert_true($read['later'], 'asked five minutes later: the question runs');
	pg_assert_same(1, $read['asked']);
	pg_assert_false($read['held']);
	pg_assert_same('', $read['error'], 'the settings screen has no error left');
	pg_assert_same('', $read['line'], 'nothing holds the question');
	pg_assert_same(array(70), $read['touched'], 'its line is drawn again');
	pg_assert_same(20000000, $read['limit'], 'the figure the settings screen shows');
}

function test_workspace_ai_allowance_ask_raised_and_spent_again()
{
	$read = workspace_ai_allowance_ask_run('spent_again');

	if ($read === null) {
		return;
	}

	pg_assert_true($read['first'], 'raised');
	pg_assert_false($read['second'], 'spent again: held until it renews or is raised once more');
	pg_assert_true($read['held']);
}

function test_workspace_ai_allowance_ask_without_an_answer()
{
	$read = workspace_ai_allowance_ask_run('no_answer');

	if ($read === null) {
		return;
	}

	pg_assert_false($read['first'], 'no answer lifts nothing');
	pg_assert_false($read['second']);
	pg_assert_true($read['answered'], 'the next asking does');
	pg_assert_same(2, $read['asked'], 'an asking without an answer spends the turn');
}

function test_workspace_ai_allowance_ask_after_a_refusal_with_an_old_count()
{
	$read = workspace_ai_allowance_ask_run('unread');

	if ($read === null) {
		return;
	}

	pg_assert_false($read['spent'], 'nothing is left: held');
	pg_assert_true($read['raised'], 'raised by less than the old count had left: the question runs');
	pg_assert_false($read['held']);
}

function test_workspace_ai_allowance_used_up_is_said_until_it_renews()
{
	$read = workspace_ai_allowance_ask_run('renewed');

	if ($read === null) {
		return;
	}

	pg_assert_contains('Today\'s Pinegrap AI allowance is used up.', $read['during']);
	pg_assert_same('', $read['after'], 'yesterday\'s refusal is no fault of today');
	pg_assert_same('Pinegrap AI answered HTTP 502.', $read['fault'], 'a failed call is said until one is answered');

	pg_assert_contains('ws_ai_error_now($config, time())', pg_test_function_source('ws_settings_ai_drawer'), 'the settings drawer');
	pg_assert_contains('ws_ai_error_now(ws_ai_config(), time())', pg_test_function_source('ws_mcp_settings_card'), 'the list of MCP servers');
}

function test_workspace_ai_allowance_ask_leaves_other_holds()
{
	foreach (array('month', 'passing') as $case) {
		$read = workspace_ai_allowance_ask_run($case);

		if ($read === null) {
			return;
		}

		pg_assert_false($read['ran'], $case);
		pg_assert_true($read['held'], $case);
		pg_assert_same(0, $read['asked'], $case . ': the licence is not asked');
		pg_assert_contains('Waiting: ', $read['line'], $case . ': says why it waits');
	}
}

function test_workspace_ai_allowance_ask_before_a_talks_line_is_refused()
{
	$read = workspace_ai_allowance_ask_run('talk');

	if ($read === null) {
		return;
	}

	pg_assert_same(array(true, true), $read['spent']);
	pg_assert_same(1, $read['asked_spent'], 'the second line finds the turn spent');
	pg_assert_false($read['raised'], 'raised: the line is asked');
	pg_assert_false($read['held'], 'and nothing holds it');
}

// The other reasons a question does not run: its turn, and a model
// assistant's provider that does not answer. A stopped one waits for nothing.
function test_workspace_ai_question_says_that_it_waits_its_turn()
{
	$read = workspace_ai_allowance_ask_run('turn');

	if ($read === null) {
		return;
	}

	pg_assert_same('', $read['alone'], 'about to run');
	pg_assert_same('Waiting for Pinegrap AI', $read['behind'], 'another one runs first');
	pg_assert_same('', $read['runs']);
	pg_assert_same('', $read['other_agent'], 'another assistant\'s work is not ahead of it');
	pg_assert_same('@model:3 queued', $read['model_held']);
	pg_assert_same('@model:3 queued', $read['model_held_running'], 'taken before the failure, waits for the next try');
	pg_assert_same('', $read['model_stopped']);
}

function test_workspace_ai_allowance_ask_every_screen_draws_the_line()
{
	pg_assert_contains("\$data['waits'] = ws_talk_waits_line(\$viewer, \$open);", pg_test_function_source('pg_assistant_talk_open'));
	pg_assert_contains("'waits'   => ws_talk_waits_line(\$viewer, \$open),", pg_test_function_source('pg_assistant_talk_sync'));

	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	pg_assert_same(3, substr_count($talk, 'waitsFor = got.waits || "";'), 'every reading of the talk takes it');
	pg_assert_contains('wait.appendChild(el("span", "", waitsFor));', $talk);
	pg_assert_contains('esc(req.waits)', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js'), 'the Studio\'s tab');
	pg_assert_contains('words.textContent = held || (', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'a note\'s line');
	pg_assert_contains("claudeTag.title = note.claude_waits || '';", pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'a note\'s row in the list');
}
