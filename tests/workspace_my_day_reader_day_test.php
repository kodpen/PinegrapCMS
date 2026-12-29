<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day the tasks of GET /workspace/my-day are read by
 * (ws_api_my_day_get_for(), includes/workspace/api_day.php): the person's
 * own, as My Tasks counts them, while the plan items keep the site's
 * calendar. The two zones used never share a day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

/**
 * The day of a person of $zone on a site of $site, with every read around it
 * standing in.
 *
 * @return array day: the answer; counts: the days the counting query names;
 *               due: the filters of the due list; events: the plan's day
 */
function workspace_my_day_reader_day_test_run($site, $zone)
{
	$source = function ($file, $names) {
		$text = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		$out = '';

		foreach ($names as $name) {
			pg_assert_same(1, preg_match('/^function ' . $name . '\(.*?^\}$/ms', $text, $found), $name);
			$out .= preg_replace('/^\s*require_once\([^;]*\);$/m', '', $found[0]) . "\n";
		}

		return $out;
	};

	$ran = pg_test_php_run('date_default_timezone_set(' . var_export($site, true) . '); $zone = ' . var_export($zone, true) . ';' . <<<'PHP'

$seen = array('counts' => array(), 'due' => array(), 'events' => '');
function api_has_scope($scopes, $scope) { return true; }
function api_current_scopes() { return array(); }
function pg_timezone_object($name) { return new DateTimeZone(($name !== '') ? $name : date_default_timezone_get()); }
function e($text) { return $text; }
function db_value($sql) { return (strpos($sql, 'SELECT timezone FROM user') === 0) ? $GLOBALS['zone'] : 0; }
function db_item($sql) { preg_match_all('/\d{4}-\d{2}-\d{2}/', str_replace('0000-00-00', '', $sql), $days); $GLOBALS['seen']['counts'] = array_values(array_unique($days[0])); return array(); }
function ws_inbox_unread_count($id) { return 0; }
function ws_task_live_sql($alias = '') { return '1'; }
function ws_task_news_from_sql($id) { return ''; }
function ws_tasks_list($viewer, $filters) { $GLOBALS['seen']['due'] = $filters; return array(); }
function ws_api_tasks_present($viewer, $ids) { return array(); }
function ws_task_time_ready() { return false; }
function ws_user_department_ids($id) { return array(); }
function ws_events_between($from, $to) { $GLOBALS['seen']['events'] = $from; return array(); }
function ws_api_plan_item_contacts($viewer, $events) { return array(); }
function ws_approvals_waiting($viewer, $limit) { return array(); }
function ws_approval_answers_asked($ids) { return array(); }
function ws_api_approval_open_ids($rows) { return array(); }
function ws_acks_waiting($viewer, $limit) { return array(); }
function ws_home_talk($viewer, $limit) { return array(); }
function ws_api_message_times($ids) { return array(); }
function ws_viewer_answers_others($viewer) { return false; }
function ws_api_my_day_question_present($question) { return $question; }
function api_ok($told) { echo json_encode(array('day' => $told) + $GLOBALS['seen']); }

PHP
		. $source('/includes/workspace/tasks.php', array('ws_task_day_in_zone'))
		. $source('/includes/workspace/mail_away.php', array('ws_mail_away_timezone'))
		. $source('/includes/workspace/api_day.php', array('ws_api_my_day_present', 'ws_api_my_day_due_filters', 'ws_api_my_day_get_for'))
		. "ws_api_my_day_get_for(array('id' => 7), array());");
	pg_assert_true(is_array($ran) && isset($ran['day']), 'the day is answered: ' . json_encode($ran));

	return $ran;
}

function test_workspace_my_day_tasks_read_the_persons_own_day()
{
	// A day apart at every hour.
	$told = workspace_my_day_reader_day_test_run('Pacific/Kiritimati', 'Pacific/Pago_Pago');
	$site = (new DateTime('now', new DateTimeZone('Pacific/Kiritimati')))->format('Y-m-d');
	$own = (new DateTime('now', new DateTimeZone('Pacific/Pago_Pago')))->format('Y-m-d');

	pg_assert_same(array($own), $told['counts'], 'overdue and due today, as My Tasks counts them');
	pg_assert_same($own, $told['due']['to'] ?? null, 'the due list ends with that day');
	pg_assert_same($own, $told['day']['tasks_date'] ?? null, 'the answer says which day the tasks were read by');
	pg_assert_same($site, $told['events'], 'the plan keeps the site\'s calendar');
	pg_assert_same($site, $told['day']['date']);
}

function test_workspace_my_day_without_a_zone_reads_the_sites_day()
{
	$told = workspace_my_day_reader_day_test_run('Pacific/Kiritimati', '');
	$site = (new DateTime('now', new DateTimeZone('Pacific/Kiritimati')))->format('Y-m-d');

	pg_assert_same(array($site), $told['counts']);
	pg_assert_same($site, $told['day']['tasks_date'] ?? null);
}
