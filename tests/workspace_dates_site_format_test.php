<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The dates a person reads in the Workspace follow the site's date order and
 * clock (pg_short_time_text()): approvals, share links, guests, mail,
 * meetings, notes on a thread, the settings' status lines. A site with the
 * day first and the 24-hour clock reads 24.12.2026 16:05, one with the month
 * first and the 12-hour clock 12/24/2026 4:05 PM.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar_sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

// Draws the lines in a fresh PHP (DATE_FORMAT and TIME_FORMAT are constants a
// test run cannot define twice); null when PHP cannot be started again.
function workspace_dates_site_format_run($date_format, $time_format, $zone = 'Europe/Istanbul')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsfmt');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('SOFTWARE_LANGUAGE', 'en');
foreach (array('URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'site.test', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap') as $name => $value) {
	defined($name) || define($name, $value);
}
date_default_timezone_set($pg_zone);
class db { public static $con = null; }
require $pg_dir . '/functions.php';
require $pg_dir . '/includes/workspace/bootstrap.php';
require_once $pg_dir . '/includes/workspace/meetings.php';
require_once $pg_dir . '/includes/workspace/calendar_sync.php';
require_once $pg_dir . '/includes/workspace/channel_activity.php';
require_once $pg_dir . '/includes/workspace/ai_kind_files.php';
require_once $pg_dir . '/includes/workspace/assistants_fold.php';
require_once $pg_dir . '/includes/workspace/assistants_list.php';
require_once $pg_dir . '/includes/fn/mail_sending_rows.php';
require_once $pg_dir . '/includes/install/run.php';
require_once $pg_dir . '/includes/install/states.php';
defined('PG_ERP_ENTRY') || define('PG_ERP_ENTRY', true);
require_once $pg_dir . '/includes/erp/account_form.php';

$at = mktime(16, 5, 9, 12, 24, 2026);
$link = array('id' => 5, 'message_id' => 7, 'kind' => 'file', 'expires_at' => $at, 'opens' => 0, 'show_people' => 0);
$mail = array('from_name' => 'Can', 'from_email' => 'can@client.test', 'sent_at' => $at, 'created_at' => 0, 'subject' => 'Order',
	'body_text' => 'Where is it?', 'to_list' => '', 'cc_list' => '');
$context = array('title' => function () { return ''; }, 'place' => function () { return ''; }, 'assistant' => 'a', 'list' => false,
	'memory' => array(), 'names' => array(), 'change' => function () { return array('type' => '', 'id' => 0); }, 'errors' => true);
$windows = json_encode(array(array('name' => 'weekly', 'percent' => 10, 'resets_at' => $at)));
$agent = array('id' => 1, 'handle' => 'a', 'name' => 'A', 'kind' => 'app', 'report_at' => $at, 'report_model' => 'm', 'report_usage' => $windows);
$poll = array('kind' => 'app', 'door_kind' => 'poll', 'door_url' => '', 'door_error' => '', 'door_failures' => 0, 'door_last_knock' => 0, 'seen_at' => $at);
$push = array('door_kind' => 'push', 'door_url' => 'https://door.test/x', 'door_last_knock' => $at) + $poll;
$series = array('id' => 1, 'frequency' => 'daily', 'interval_count' => 1, 'weekdays' => 0, 'anchor_date' => '2026-12-01', 'next_date' => '2026-12-02', 'end_date' => '2026-12-24');
$task = array('id' => 3, 'title' => 'Call', 'priority' => 'normal', 'due_date' => '2026-12-24', 'due_time' => '16:05:00');
$test = array('ok' => true, 'time' => $at, 'reason' => '');
$facts = array('enabled' => true, 'missing' => array(), 'last_run' => $at, 'pages_lacking' => false);

echo json_encode(array(
	'share_line'  => ws_share_link_line(true, '@a', 'plan.png', $at),
	'share_mark'  => ws_share_link_item_mark($link, true)['until'],
	'share_row'   => ws_share_link_row($link, 'plan.png', 'Ayşe', true)['line'],
	'board_mark'  => ws_share_link_board_mark($link, true)['until'],
	'board_page'  => ws_share_link_board_html('Site', 'sales', array(), $at),
	'guest'       => ws_channel_info_guest(array('id' => 4, 'name' => 'Zeynep', 'access' => 'read', 'created_at' => $at, 'last_seen_at' => 0), array(), 'Erdal', false, $at + 5)['line'],
	'seen'        => ws_seen_ago_words($at, $at + 5 * 86400),
	'mail_fwd'    => ws_mail_forward_quote_mail($mail),
	'talk_fwd'    => ws_mail_forward_quote_messages('x', array(array('name' => 'Ali', 'time' => $at, 'text' => 'hi', 'file_name' => ''))),
	'mail_reply'  => ws_mail_reply_quote($mail),
	'meeting'     => ws_meeting_note_body(array('id' => 3, 'all_day' => 0, 'starts_at' => $at, 'ends_at' => $at + 3600, 'scope' => 'company', 'meeting_url' => '')),
	'meeting_day' => ws_meeting_note_body(array('id' => 3, 'all_day' => 1, 'starts_at' => $at, 'ends_at' => $at, 'scope' => 'company', 'meeting_url' => '')),
	'thread'      => ws_thread_conclude_line(4, $at),
	'holiday'     => ws_team_fold_holiday_when($at, $at + 86400, false),
	'holiday_yearly' => ws_team_fold_holiday_when($at, $at, true),
	'trello'      => ws_board_import_comment_when($at),
	'send_hours'  => ws_flow_hours_moment($at),
	'moved_at'    => ws_calsync_due_text(array('due_date' => date('Y-m-d'), 'due_time' => '16:05:00')),
	'moved_day'   => ws_calsync_due_text(array('due_date' => date('Y-m-d', time() + 86400), 'due_time' => null)),
	'moved_want'  => array(pg_short_time_text(strtotime('today 16:05')), pg_short_time_text(time() + 86400, 'date')),
	'moved_kept'  => ws_calsync_due_text(array('due_date' => '2026-12-24', 'due_time' => '16:05')),
	'moved_none'  => ws_calsync_due_text(null),
	'report'      => ws_agent_report_words($agent, $at + 60)['text'],
	'window'      => ws_channel_activity_windows(array($agent))[0]['words'],
	'claude_today' => ws_assistants_list_claude($facts, $at + 60)['line'],
	'claude_older' => ws_assistants_list_claude($facts, $at + 5 * 86400)['line'],
	'decide_by'   => array(implode(' ', ws_assist_record_sentence(array('kind' => 'waiting', 'values' => array('pending' => 1, 'until' => $at)), $context)['detail']), date('Y', $at) === date('Y')),
	'decide_soon' => array(implode(' ', ws_assist_record_sentence(array('kind' => 'waiting', 'values' => array('pending' => 1, 'until' => $soon = time())), $context)['detail']), pg_short_time_text($soon, 'day_and_time')),
	'record_time' => ws_assist_record_rows(array(array('t' => $at, 'kind' => 'waiting', 'values' => array('pending' => 1))), array(), 0, $context, array())[0]['time'],
	'model_due'   => ws_status_ai_tasks(array(array('id' => 1, 'title' => 't', 'due' => 'x', 'due_date' => '2026-12-24', 'days' => 0)))[0],
	'at_once'     => ws_scheduled_rule_text(array(), array('type' => 'at', 'date' => '2026-12-24', 'time' => '16:05', 'repeat' => 'none')),
	'at_daily'    => ws_scheduled_rule_text(array(), array('type' => 'at', 'date' => '2026-12-24', 'time' => '16:05', 'repeat' => 'daily', 'until' => '2026-12-25')),
	'at_yearly'   => ws_scheduled_rule_text(array(), array('type' => 'at', 'date' => '2026-12-24', 'time' => '16:05', 'repeat' => 'yearly')),
	'at_hours'    => ws_scheduled_rule_text(array(), array('type' => 'hours', 'from' => '16:05', 'to' => '17:05')),
	'at_next'     => array(ws_scheduled_moment(strtotime('today 16:05')), ws_scheduled_moment(mktime(16, 5, 0, 12, 24, 2020)), ws_scheduled_moment(0)),
	'chain_later' => array(ws_scheduled_start_text('Report', 60, strtotime('today 16:05')), ws_scheduled_start_text('Report', 1440, strtotime('tomorrow 16:05'))),
	'chain_want'  => array(pg_short_time_text(strtotime('today 16:05')), pg_short_time_text(strtotime('tomorrow 16:05'))),
	'chain_now'   => ws_scheduled_start_text('Report', 0, $at),
	'word_date'   => array(ws_scheduled_fill('{{date}}|{{time}}', array()), pg_short_time_text(time(), 'date') . '|' . pg_short_time_text(time(), 'time')),
	'seen_words'  => ws_agent_seen_words($poll, $at + 5 * 86400)['label'],
	'door_poll'   => ws_agent_door_state_words($poll, $at + 5 * 86400),
	'door_push'   => ws_agent_door_state_words($push, $at + 60),
	'door_failed' => ws_agent_door_state_words(array('door_error' => 'x', 'door_failures' => 2) + $push, $at + 60),
	'page_time'   => ws_ai_dk_show('page_times', 'publish_at', '2026-12-24 16:05', 0),
	'gone'        => ws_channel_gone_conclude_line($at),
	'card_moment' => ws_customer_date_text($at),
	'card_day'    => array(ws_customer_date_text('2026-12-24'), ws_customer_date_text('0000-00-00'), ws_customer_date_text(''), ws_customer_date_text(0)),
	'repeat'      => ws_recurrence_label($series),
	'remind_mail' => ws_task_reminder_mail($task)['body'],
	'remind_day'  => ws_task_reminder_mail(array('due_time' => null) + $task)['body'],
	'mail_test'   => array(pg_mail_sending_fold_test($test, $at + 60)['line'], pg_mail_sending_fold_test($test, $at + 5 * 86400)['line']),
	'einvoice'    => erp_account_form_einvoice_state(array('einvoice_checked_at' => $at, 'einvoice_user' => 0, 'einvoice_alias' => '')),
	'backup'      => pg_install_ui_backup_line(array('installable' => true, 'modified' => $at)),
	'rollback'    => pg_install_ui_rollback(array(array('name' => 'old.zip', 'version' => '2026.10.0', 'created' => $at))),
	'change_card' => array(ws_change_show('task', 'due_date', '2026-12-24'), ws_change_show('task', 'due_date', ''), ws_change_show('task', 'due_date', 'soon'),
		ws_change_show('calendar_event', 'start_time', '2026-12-24 16:05:00'), ws_change_show('calendar_event', 'start_time', '')),
	'review_line' => ws_assist_rd_line(array(array('name' => 'review_on', 'from' => '', 'to' => '2026-12-24'))),
	'due_label'   => array(ws_task_due_label(array('due_date' => '2026-12-24', 'due_time' => '16:05:00'), '2026-12-24'), ws_task_due_label(array('due_date' => '2026-12-24', 'due_time' => null), '2026-12-24')),
	'plan_step'   => array(ws_ai_pk_step_text(array('title' => 'Call', 'day' => '2026-12-24')), ws_ai_pk_step_text(array('title' => 'Call', 'day' => ''))),
	'flow_short'  => array_map('ws_flow_start_short', array(
		array('type' => 'at', 'date' => '2026-12-24', 'time' => '16:05', 'repeat' => 'none'),
		array('type' => 'at', 'date' => '2026-12-24', 'time' => '16:05', 'repeat' => 'daily'),
		array('type' => 'at', 'date' => '2026-12-24', 'time' => '16:05', 'repeat' => 'yearly'))),
	'restore_step' => pg_install_short_time_text($at),
	'model_none'  => ws_status_ai_tasks(array(array('id' => 1, 'title' => 't', 'due' => '', 'due_date' => '', 'days' => 2)))[0],
));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$pg_zone = ' . var_export($zone, true) . ";\n"
		. "define('DATE_FORMAT', " . var_export($date_format, true) . ");\n"
		. "define('TIME_FORMAT', " . var_export($time_format, true) . ");\n"
		. $script . "\n");

	// Some lines say the time to the minute, beside what is expected of them.
	list($lines, $code) = pg_test_in_one(PG_TEST_ONE_MINUTE, function () use ($file) {
		$lines = array();
		$code = 1;
		@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);

		return array($lines, $code);
	});
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : array('error' => implode("\n", $lines));
}

// The same lines on one site: $date_time, $date, $day, $time as it writes them.
function workspace_dates_site_format_check($date_format, $time_format, $date_time, $date, $day, $time, $hour_later, $next_day, $clock)
{
	$result = workspace_dates_site_format_run($date_format, $time_format);

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_false(isset($result['error']), $result['error'] ?? '');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_same('@a shared plan.png by link until ' . $date_time, $result['share_line']);
	pg_assert_same($date_time, $result['share_mark']);
	pg_assert_same('Ayşe · until ' . $date_time . ' · not opened yet', $result['share_row']);
	pg_assert_same($date_time, $result['board_mark']);
	pg_assert_contains('Ends on ' . $date . '<', $result['board_page']);
	pg_assert_contains('Shared by Erdal on ' . $date, $result['guest']);
	pg_assert_same($date_time, $result['seen'], 'an agent seen days ago');
	pg_assert_contains('Date: ' . $date_time . "\n", $result['mail_fwd']);
	pg_assert_contains('Ali · ' . $date_time . "\nhi", $result['talk_fwd']);
	pg_assert_contains('On ' . $date_time . ', Can <can@client.test> wrote:', $result['mail_reply']);
	pg_assert_contains('<#plan:3> · ' . $date . ' ' . $time . '–' . $hour_later . "\n", $result['meeting']);
	pg_assert_contains('<#plan:3> · ' . $date . "\n", $result['meeting_day'], 'a whole day has no clock');
	pg_assert_contains('It is kept until ' . $date . ',', $result['thread']);
	pg_assert_same($date . '–' . $next_day, $result['holiday']);
	pg_assert_same($day, $result['holiday_yearly'], 'kept every year: no year');
	pg_assert_same($date_time, $result['trello']);
	pg_assert_same($date_time, $result['send_hours']);
	pg_assert_same($date_time, $result['moved_kept'], 'a task moved from a calendar, in the Site Log');
	pg_assert_same($result['moved_want'], array($result['moved_at'], $result['moved_day']), 'today and tomorrow are dates in a kept line');
	pg_assert_same('No due date', $result['moved_none']);
	pg_assert_contains('resets ' . $day . ' ' . $time, $result['report']);
	pg_assert_contains('resets ' . $day . ' ' . $time, $result['window']);
	pg_assert_contains('last run ' . $time, $result['claude_today']);
	pg_assert_contains('last run ' . $date_time, $result['claude_older']);
	// The year stands only in a date of another year than today's.
	pg_assert_contains('decide by ' . ($result['decide_by'][1] ? $day . ' ' . $time : $date_time), $result['decide_by'][0]);
	pg_assert_contains('decide by ' . $result['decide_soon'][1], $result['decide_soon'][0], 'this year');
	pg_assert_same($clock, $result['record_time']);

	// Scheduled actions: when one runs, as its card, list and preview say it.
	pg_assert_same('On ' . $date . ' at ' . $time, $result['at_once']);
	pg_assert_same('Every day at ' . $time . ', from ' . $date . ' until ' . $next_day, $result['at_daily']);
	pg_assert_same('Every year on ' . $day . ' at ' . $time, $result['at_yearly']);
	pg_assert_same('Only between ' . $time . ' and ' . $hour_later, $result['at_hours']);
	pg_assert_same(array('Today ' . $time, str_replace('2026', '2020', $date_time), ''), $result['at_next']);
	pg_assert_same(array('“Report” starts at ' . $result['chain_want'][0], '“Report” starts at ' . $result['chain_want'][1]), $result['chain_later'], 'a chain\'s line is kept: a date, never Today or Tomorrow');
	pg_assert_same('“Report” started', $result['chain_now']);
	pg_assert_same($result['word_date'][1], $result['word_date'][0], 'the words a text is filled with');

	// The agents' cards, the change cards, the customer card, a task's repeat
	// and reminder mail.
	pg_assert_same('Last seen ' . $date_time, $result['seen_words']);
	pg_assert_contains('last ' . $date_time . '.', $result['door_poll']);
	pg_assert_contains('The last knock, ' . $date_time . ', was answered.', $result['door_push']);
	pg_assert_contains('The last knock, ' . $date_time . ', failed', $result['door_failed']);
	pg_assert_same($date_time, $result['page_time']);
	pg_assert_contains('It is kept until ' . $date . ',', $result['gone']);
	pg_assert_same($date, $result['card_moment']);
	pg_assert_same(array($date, '', '', ''), $result['card_day'], 'a date column, and none');
	pg_assert_contains(' · until ' . $date, $result['repeat']);
	pg_assert_contains('Due: ' . $date_time . "\n", $result['remind_mail']);
	pg_assert_contains('Due: ' . $date . "\n", $result['remind_day'], 'no hour: no clock');

	// A change card's fields, an assistant's review date, a roadmap's step, a
	// flow's start; the last step of an unfinished restore.
	pg_assert_same(array($date, '(empty)', 'soon', $date_time, ''), $result['change_card']);
	pg_assert_same(array('(empty)', $date), $result['review_line']);
	pg_assert_same(array('Call · ' . $date, 'Call'), $result['plan_step']);
	pg_assert_same(array('Today ' . $time, 'Today'), $result['due_label'], 'a due time follows the clock');
	pg_assert_same(array('On ' . $date . ' at ' . $time, 'Every day ' . $time, 'Every year on ' . $day . ' ' . $time), $result['flow_short']);
	pg_assert_same($date_time, $result['restore_step']);

	// Outside the Workspace: Site Settings, an ERP account, the installer.
	pg_assert_same(array('Last test ' . $time . ' · accepted', 'Last test ' . $date_time . ' · accepted'), $result['mail_test']);
	pg_assert_contains('asked ' . $date_time . '<', $result['einvoice']);
	pg_assert_same($date_time, $result['backup']);
	pg_assert_contains('>' . $date_time . ' · old.zip<', $result['rollback']);

	// What a model reads does not change with the site's format.
	pg_assert_same(array('id' => 1, 'title' => 't', 'due' => '24.12.2026', 'days' => 0), $result['model_due']);
	pg_assert_same(array('id' => 1, 'title' => 't', 'due' => '', 'days' => 2), $result['model_none']);
}

function test_workspace_dates_site_format_month_first_twelve_hours()
{
	workspace_dates_site_format_check('month_day', 'twelve_hours', '12/24/2026 4:05 PM', '12/24/2026', '12/24', '4:05 PM', '5:05 PM', '12/25/2026', '4:05:09 PM');
}

function test_workspace_dates_site_format_day_first_twenty_four_hours()
{
	workspace_dates_site_format_check('day_month', 'twenty_four_hours', '24.12.2026 16:05', '24.12.2026', '24.12', '16:05', '17:05', '25.12.2026', '16:05:09');
}

// A day without a time (a due day, a review day, a step's day) is the same day
// on a site far west and far east of Greenwich.
function test_workspace_dates_site_format_day_alone_in_any_zone()
{
	foreach (array('Pacific/Honolulu', 'Pacific/Tongatapu') as $zone) {
		foreach (array('month_day' => '12/24/2026', 'day_month' => '24.12.2026') as $date_format => $date) {
			$result = workspace_dates_site_format_run($date_format, 'twelve_hours', $zone);

			if ($result === null) {
				return;
			}

			pg_assert_false(isset($result['error']), $result['error'] ?? '');
			pg_assert_same($date, $result['change_card'][0] ?? null, $zone);
			pg_assert_same($date . ' 4:05 PM', $result['change_card'][3] ?? null, $zone);
			pg_assert_same(array('(empty)', $date), $result['review_line'] ?? null, $zone);
			pg_assert_same('Call · ' . $date, $result['plan_step'][0] ?? null, $zone);
		}
	}
}

// The Site Log is read on later days: its line may hold no relative day.
function test_workspace_dates_site_format_calendar_move_log()
{
	$source = pg_test_function_source('ws_calsync_apply_move');

	pg_assert_contains('ws_calsync_due_text($after)', $source);
	pg_assert_false(strpos($source, 'ws_task_due_label(') !== false, 'Today and Tomorrow are not kept');
}

// A run's moments on the flow canvas (when() of workspace_flow.js): the order
// and the clock the page's date picker was given, in the site's zone.
function test_workspace_dates_site_format_flow_run_moment()
{
	$found = preg_match('/\n    (function when\(iso\) \{\n.*?\n    \})\n/s', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'), $match);
	pg_assert_same(1, $found, 'the canvas says a moment from one place');

	$lines = array();
	$code = 1;
	@exec('node --version 2>&1', $lines, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgwhen');
	file_put_contents($file, "var CFG = { locale: 'tr', timezone: 'Europe/Istanbul' }, datetimepicker_options;\n" . $match[1] . "\n"
		. "var out = [when('2026-12-22T09:45:00Z')];\n"
		. "datetimepicker_options = { dateFormat: 'd/m/yy', timeFormat: 'HH:mm' }; out.push(when('2026-12-22T21:05:00Z'));\n"
		. "datetimepicker_options = { dateFormat: 'm/d/yy', timeFormat: 'h:mm TT' }; out.push(when('2026-12-22T09:45:00Z'), when('2026-12-22T21:05:00Z'), when(Date.UTC(2026, 11, 22, 6, 5)));\n"
		. "datetimepicker_options = { dateFormat: 'm/d/yy', timeFormat: 'HH:mm' }; out.push(when('2026-12-22T21:05:00Z'), when(''), when('x'));\n"
		. "CFG.timezone = 'Nowhere/Else'; out.push(when('2026-12-22T09:45:00Z'));\nconsole.log(JSON.stringify(out));");
	$lines = array();
	@exec('TZ=UTC node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	pg_assert_same(array(
		'22.12.2026 12:45', '23.12.2026 00:05',
		'12/22/2026 12:45 PM', '12/23/2026 12:05 AM', '12/22/2026 9:05 AM',
		'12/23/2026 00:05', '', '', '12/22/2026 09:45',
	), json_decode(implode("\n", $lines), true), implode("\n", $lines));
}

// The installer runs without init.php, so the site's two settings are no
// constants there: the config row's are read, else the language's own order.
function test_workspace_dates_site_format_installer_without_settings()
{
	$us = array('month_day', 'twelve_hours');
	$tr = array('day_month', 'twenty_four_hours');

	pg_assert_same($us, pg_install_time_formats(array('date_format' => 'month_day', 'time_format' => 'twelve_hours'), 'tr'), 'the site\'s own');
	pg_assert_same($tr, pg_install_time_formats(array('date_format' => 'day_month', 'time_format' => 'twenty_four_hours'), 'en'));
	pg_assert_same(array('month_day', 'twenty_four_hours'), pg_install_time_formats(array('date_format' => 'month_day', 'time_format' => ''), 'de'), 'each on its own');
	pg_assert_same($tr, pg_install_time_formats(null, 'tr'), 'no site yet');
	pg_assert_same($us, pg_install_time_formats(null, 'en'));
	pg_assert_same($us, pg_install_time_formats(null, 'xx'), 'a language outside the catalogue reads English');
}

// The places drawn from a request or the database: read in the source.
function test_workspace_dates_site_format_places_read_in_source()
{
	foreach (array(
		'cart_quote.php'                      => 'pg_short_time_text($view[\'valid_until\'])',
		'reorder.php'                         => 'pg_short_time_text((int) $ro_link[\'e\'])',
		'order_invoice_print.php'             => 'pg_short_time_text($time, $parts)',
		'includes/fn/ops_alerts.php'          => 'pg_short_time_text((int) $known[\'ends\'], \'date\')',
		'includes/migrations/runner.php'      => 'pg_install_short_time_text($last[\'time\'])',
		'includes/workspace/reminders.php'    => 'pg_short_time_text($sent)',
		'includes/workspace/actions.php'      => '\'until\' => pg_short_time_text((int) $checked[\'expires_at\'])',
		'includes/workspace/refs.php'         => 'pg_short_time_text((int) $row[\'starts_at\'], \'date\')',
		'workspace_wtables.php'               => 'pg_short_time_text((int) $row[\'expires_at\'], \'date\')',
		'install/index.php'                   => 'pg_install_short_time_text((int) $install_unfinished_restore[\'updated\'])',
		'includes/fn/order_list_figures.php'   => 'pg_short_time_text($time, \'day\')',
		'includes/workspace/ai_design_kinds.php' => 'pg_short_time_text((int) $row[\'created_at\'])',
	) as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, $call) !== false, $file . ' calls ' . $call);
		pg_assert_same(array(), preg_grep("/date\\('d\\.m/", explode("\n", $source)), $file . ' has no fixed pattern left');
	}
}

// A fixed day.month pattern in the Workspace's code reads as a second format
// on a month-first site: a new one uses pg_short_time_text(). The files that
// still have some, with the most each may hold; a number only goes down.
function test_workspace_dates_site_format_no_new_fixed_pattern()
{
	$known = array(
		// Read by a program or a model, or a list of formats to choose from.
		'briefing.php'        => 1, // the recap's prompt
		'channel_export.php'  => 7, // the export file, also an API answer
		'flow_values.php'     => 1, // the shapes a flow can write a date in
		'notes.php'           => 1, // read back by api_threads.php
		'runs_ai.php'         => 1, // told to a model
		'status.php'          => 1, // told to a model
		'answer_inner.php'    => 1, // a day read in an answer, given back as it was written
		// Chosen beside the month-first pattern.
		'steps.php'           => 1,
		'wtable_screen.php'   => 1,
	);
	$files = glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php');
	pg_assert_true(count($files) > 100, 'the files are found');

	foreach ($files as $file) {
		$name = basename($file);
		$lines = preg_grep("/'d\\.m/", (array) file($file));
		pg_assert_true(count($lines) <= ($known[$name] ?? 0), $name . ' prints a fixed d.m date; use pg_short_time_text(): ' . implode(' | ', array_map('trim', $lines)));
	}
}

// The same outside the Workspace, and the shapes a search for date() does not
// find: a day put together from its parts, in PHP and in the scripts. Each
// place that stays is named with the most lines it may hold.
function test_workspace_dates_site_format_no_date_put_together_by_hand()
{
	$known = array(
		// Files a person keeps or prints from an export: one shape everywhere.
		'workspace_channel_export.php'  => 3,
		'workspace_notes_export.php'    => 1,
		'includes/workspace/channel_export.php' => 6,
		// Told to a model, or read back by a program.
		'includes/workspace/briefing.php' => 1,
		'includes/workspace/notes.php'  => 1,
		'includes/workspace/runs_ai.php' => 1,
		'includes/workspace/status.php' => 1,
		// A template's sample, beside the format its own widget is bound with.
		'includes/design_templates/pinegrap-planetarium/cards.php' => 2,
		'includes/design_templates/pinegrap-zoo/events.php' => 1,
		// The format chosen in a picture's data description.
		'includes/fn/image_draw_data.php' => 1,
		'assets/js/pg_image_editor_model.js' => 1,
		// The designer's sample where the site's own is not handed over.
		'assets/js/style_designer.src.js' => 1,
		// Chosen beside the month first.
		'assets/js/workspace_flow.js'   => 1,
	);
	$php = "/\\bdate\\(\\s*['\"][^'\"]*[dj][.\\/][mn]\\b"
		. "|\\[['\"]?[23]\\w*['\"]?\\]\\s*\\.\\s*['\"][.\\/]['\"]\\s*\\.\\s*\\$\\w+\\[2?1?\\]"
		. "|substr\\([^()]*,\\s*8,\\s*2\\)\\s*\\.\\s*['\"][.\\/]['\"]/";
	$js = "/getDate\\(\\)\\)?\\s*\\+\\s*['\"][.\\/]['\"]|\\[[23]\\]\\s*\\+\\s*['\"][.\\/]['\"]\\s*\\+\\s*\\w+\\[[12]\\]/";
	$skip = '~(^|/)(vendor|lib|data|node_modules|phpmailer|iyzipay-php)/|\.min\.js$~';
	$found = array();
	$seen = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$name = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if (!preg_match('/\.(php|js)$/', $name, $type) || preg_match($skip, $name)) {
			continue;
		}

		$seen++;
		$source = (string) file_get_contents($file->getPathname());
		$pattern = ($type[1] === 'php') ? $php : $js;

		if (!preg_match($pattern, $source)) {
			continue;
		}

		$lines = array_map('trim', preg_grep($pattern, explode("\n", $source)));

		if (count($lines) > ($known[$name] ?? 0)) {
			$found[] = $name . ': ' . implode(' | ', $lines);
		}
	}

	pg_assert_true($seen > 500, 'the files are found');
	pg_assert_same(array(), $found, 'a date is written by pg_short_time_text(), in a script by PGWsDates.text()');
}
