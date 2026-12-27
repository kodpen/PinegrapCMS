<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI saying how much of the day's AI tokens is left
 * (includes/workspace/ai_allowance.php): the answers, a day that has ended
 * since, no call to the gateway for a fresh figure, whom the tool is offered
 * to, the words that ask for it, the Site API's route of the same figures,
 * and the allowance's times written in the site's date order and clock.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');

// A kept counter, read a moment before $now.
function workspace_ai_allowance_left_quota($now, $overrides = array())
{
	return array_merge(array('enabled' => true, 'limit' => 5000, 'used' => 1900, 'resets_at' => $now + 7200, 'checked' => $now - 5), $overrides);
}

function test_workspace_ai_allowance_left_a_figure()
{
	$now = mktime(22, 0, 0, 12, 22, 2026);
	$told = ws_ai_allowance_told(workspace_ai_allowance_left_quota($now), $now);

	pg_assert_same(true, $told['known']);
	pg_assert_same(62, $told['left_percent'], 'the share left');
	pg_assert_same(pg_ai_quota_number(3100), $told['left_tokens']);
	pg_assert_same(pg_ai_quota_number(5000), $told['daily_limit_tokens']);
	pg_assert_same(pg_ai_quota_number(1900), $told['used_tokens']);
	pg_assert_same(pg_short_time_text($now + 7200, 'time'), $told['renews_at'], 'in the site\'s clock');
	pg_assert_contains('Every site of the licence shares', $told['note']);
	pg_assert_contains('not counted yet', $told['note']);
	pg_assert_false(strpos($told['note'], 'last one known') !== false, 'a fresh figure');
}

function test_workspace_ai_allowance_left_no_daily_limit()
{
	$now = mktime(22, 0, 0, 12, 22, 2026);
	$quota = workspace_ai_allowance_left_quota($now, array('limit' => 0));
	$told = ws_ai_allowance_told($quota, $now);

	pg_assert_same('none', $told['daily_limit']);
	pg_assert_same(pg_ai_quota_number(1900), $told['used_tokens']);
	pg_assert_false(isset($told['left_percent']) || isset($told['left_tokens']), 'no share of no limit');
	pg_assert_same(array('used' => 1900, 'limit' => 0, 'left' => null, 'percent_left' => null, 'resets_at' => $now + 7200, 'checked' => $now - 5), ws_ai_allowance_figures($quota, $now));
}

function test_workspace_ai_allowance_left_not_known_is_said()
{
	$now = time();

	foreach (array(null, workspace_ai_allowance_left_quota($now, array('enabled' => false))) as $quota) {
		$told = ws_ai_allowance_told($quota, $now);

		pg_assert_same(array('known', 'note'), array_keys($told), 'no figure at all');
		pg_assert_same(false, $told['known']);
		pg_assert_contains('never guess', $told['note']);
	}
}

function test_workspace_ai_allowance_left_used_up()
{
	$now = mktime(22, 0, 0, 12, 22, 2026);
	$figures = ws_ai_allowance_figures(workspace_ai_allowance_left_quota($now, array('used' => 5200)), $now);

	pg_assert_same(0, $figures['left'], 'never below nothing');
	pg_assert_same(0, $figures['percent_left']);
}

// The gateway did not answer after the day ended: the new day's use is not
// known, so no share is told.
function test_workspace_ai_allowance_left_a_day_that_has_ended()
{
	$now = mktime(8, 0, 0, 12, 23, 2026);
	$quota = workspace_ai_allowance_left_quota($now, array('resets_at' => $now - 3600, 'checked' => $now - 7200));
	$told = ws_ai_allowance_told($quota, $now);

	pg_assert_same(array('known', 'note'), array_keys($told), 'no figure of the new day');
	pg_assert_same(false, $told['known']);
	pg_assert_same(null, ws_ai_allowance_figures($quota, $now));
	pg_assert_contains('never guess', $told['note']);

	$old = ws_ai_allowance_told(workspace_ai_allowance_left_quota($now, array('checked' => $now - PG_AI_QUOTA_TTL)), $now);
	pg_assert_same(62, $old['left_percent'], 'an old figure of the same day');
	pg_assert_contains('last one known, from ' . pg_short_time_text($now - PG_AI_QUOTA_TTL), $old['note'], 'with when it was read');
}

function test_workspace_ai_allowance_left_offered_as_the_licence_card()
{
	$row = array('id' => 5, 'requested_by' => 7, 'channel_id' => 40, 'agent' => 'ai');
	$asker = array('id' => 7, 'member' => true);

	pg_assert_true(ws_ai_allowance_allowed($row, $asker, 'KEY'), 'a talk or a channel');
	pg_assert_false(ws_ai_allowance_allowed($row, $asker, ' '), 'no key, no licence card');
	pg_assert_false(ws_ai_allowance_allowed($row, null, 'KEY'), 'nobody');
	pg_assert_false(ws_ai_allowance_allowed($row, array('id' => 7, 'member' => false), 'KEY'), 'not in the panel');
	pg_assert_false(ws_ai_allowance_allowed(array('channel_id' => 0) + $row, $asker, 'KEY'), 'no channel');
	pg_assert_false(ws_ai_allowance_allowed(array('agent' => 'model') + $row, $asker, 'KEY'), 'another model\'s tokens are not the licence\'s');

	foreach (array('note_id', 'task_id', 'page_id', 'assist_job_id', 'mcp_server_id') as $column) {
		pg_assert_false(ws_ai_allowance_allowed(array($column => 3) + $row, $asker, 'KEY'), $column);
	}
}

function test_workspace_ai_allowance_left_words_and_registration()
{
	foreach (array('Bugün ne kadar AI hakkım kaldı?', 'Kalan KOTA nedir', 'Günlük limitim ne?', 'How many tokens are left today?', 'What is my AI allowance?') as $question) {
		pg_assert_true(in_array('allowance', ws_ai_tool_groups_called($question, false, array()), true), $question);
	}

	pg_assert_true(in_array('read_ai_allowance', ws_ai_tool_names(), true), 'named');
	pg_assert_same(lang('Read today\'s AI allowance'), ws_talk_work_label('read_ai_allowance'), 'its row in the work list');
}

// A fresh PHP: SUBSCRIPTION_KEY, DATE_FORMAT and TIME_FORMAT are constants.
// null when PHP cannot be started again.
function workspace_ai_allowance_left_run($date_format, $time_format)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsleft');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('SOFTWARE_LANGUAGE', 'en');
define('SUBSCRIPTION_KEY', 'KEY');
date_default_timezone_set('Europe/Istanbul');
require $pg_dir . '/functions.php';
require $pg_dir . '/includes/workspace/bootstrap.php';
require_once $pg_dir . '/includes/workspace/ai.php';
require_once $pg_dir . '/includes/workspace/ai_allowance.php';

$now = time();
pg_ai_quota_kept(array('enabled' => true, 'limit' => 5000, 'used' => 1900, 'resets_at' => $now + 7200, 'checked' => $now - 10));
$told = ws_ai_allowance_tool_run(array('id' => 5, 'channel_id' => 40, 'agent' => 'ai'), array('id' => 7, 'member' => true));
$refresh = new ReflectionFunction('ws_ai_quota_refresh');
$renews = mktime(16, 0, 0, 12, 24, 2026);

echo json_encode(array(
	'left'  => $told['left_percent'] ?? null,
	'asked' => $refresh->getStaticVariables()['asked'],
	'day'   => ws_ai_quota_sentence('daily_tokens_used', 3600, $renews - 3600),
	'month' => ws_ai_quota_sentence('month_budget', 3600, $renews - 3600),
	'card'  => pg_ai_quota_reset_text(array('resets_at' => $renews)),
));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. "define('DATE_FORMAT', " . var_export($date_format, true) . ");\n"
		. "define('TIME_FORMAT', " . var_export($time_format, true) . ");\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$read = json_decode((string) end($lines), true);
	pg_assert_true(($code === 0) && is_array($read), 'the run answers: ' . implode("\n", $lines));

	return $read;
}

function test_workspace_ai_allowance_left_fresh_figure_asks_nobody()
{
	$read = workspace_ai_allowance_left_run('day_month', 'twenty_four_hours');

	if ($read === null) {
		return;
	}

	pg_assert_same(62, $read['left'], 'the kept figure');
	pg_assert_same(0, $read['asked'], 'the gateway is not asked');
	pg_assert_same('Today\'s Pinegrap AI allowance is used up. It renews at 16:00.', $read['day']);
	pg_assert_same('This month\'s Pinegrap AI budget is used up. It renews on 24.12.2026 16:00.', $read['month']);
	pg_assert_same('Starts again at 16:00', $read['card']);
}

function test_workspace_ai_allowance_left_twelve_hour_clock()
{
	$read = workspace_ai_allowance_left_run('month_day', 'twelve_hours');

	if ($read === null) {
		return;
	}

	pg_assert_same('Today\'s Pinegrap AI allowance is used up. It renews at 4:00 PM.', $read['day']);
	pg_assert_same('This month\'s Pinegrap AI budget is used up. It renews on 12/24/2026 4:00 PM.', $read['month']);
	pg_assert_same('Starts again at 4:00 PM', $read['card']);
}

// No date or clock is written with a pattern of its own where a person
// reads it; the line the model is told the moment with stays.
function test_workspace_ai_allowance_left_no_fixed_date_patterns()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_false(strpos($source, "date('d.m") !== false, 'no fixed date order');
	pg_assert_same(1, substr_count($source, "date('H:i'"), 'only the model\'s "Now" line');
}

// Claude's half: the same figures by GET /workspace/ai-allowance.
function test_workspace_ai_allowance_left_route()
{
	$routes = array_column(ws_api_routes_for_request(ws_ai_allowance_api_routes()), null, 'id');
	$route = $routes['workspace.ai_allowance.get'];
	$now = mktime(22, 0, 0, 12, 22, 2026);

	pg_assert_true(in_array($route, ws_api_routes(), true), 'merged into the Workspace\'s routes');
	pg_assert_same('GET', $route['method']);
	pg_assert_same('workspace:read', $route['scope'], 'no new scope');
	pg_assert_same('ws_api_ai_allowance_schema', ws_openapi_objects()[$route['returns']] ?? null, 'its answer is declared');
	pg_assert_same('ai_allowance', ws_ai_parity_family_of('workspace.ai_allowance.get', ws_ai_parity()), 'read by both');

	$known = ws_api_ai_allowance_present(ws_ai_allowance_figures(workspace_ai_allowance_left_quota($now), $now));
	pg_assert_same(array(true, 1900, 5000, 3100, 62, api_time($now + 7200), api_time($now - 5)), array_values($known));
	pg_assert_same(array_keys(ws_api_ai_allowance_schema()), array_keys($known), 'the fields declared');

	$unknown = ws_api_ai_allowance_present(null);
	pg_assert_same(false, $unknown['known']);
	pg_assert_same(array(null), array_values(array_unique(array_slice($unknown, 1), SORT_REGULAR)), 'nothing guessed');
}
