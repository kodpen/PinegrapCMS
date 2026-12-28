<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests by whose day a task's due day is worded where it is mentioned
 * (ws_refs_resolve(), the hover text of its tag), found by the search and on
 * the dashboard's My Tasks cards: the reader's, as My Tasks says it, while an assistant, an
 * application, cron and a reader who is not signed in keep the site's day.
 * The two zones of each pair are 25 hours apart, so their days differ at any
 * hour the test runs.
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
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/mytasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_27.php');

/**
 * A script run by a process of its own, with the site on one zone and the
 * person signed in (number 4) on another.
 *
 * @param string $site
 * @param string $person zone of the person signed in, '' for none of their own
 * @param string $script fills $out; $site_day and $person_day are today in each zone
 * @param string $defines more PHP run first
 * @return mixed pg_test_php_run()
 */
function workspace_mentioned_task_day_run($site, $person, $script, $defines = '')
{
	$sources = '';

	foreach (array('ws_refs_resolve', 'ws_refs_task_day', 'ws_viewer_filled', 'ws_chip_html', 'ws_ref_status_tone', 'ws_task_due_label', 'ws_task_is_open', 'ws_task_is_overdue',
		'ws_task_reader_today', 'ws_task_day_in_zone', 'pg_time_uses_user_zone', 'pg_time_in_user_zone',
		'ws_palette_tasks', 'pg_dashboard_v2_card_mytasks', 'pg_dashboard_v2_mytasks_today', 'pg_dashboard_v2_task_tone', 'pg_dashboard_widget_27', 'pg_dashboard_tasks_list') as $name) {
		$sources .= preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source($name)) . "\n";
	}

	$world = <<<'PHP'
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
$due = '';
$asked = array();
function lang($text) { return is_array($text) ? strtr($text['string'], array_combine(array_map(function ($n) { return '{var:' . ($n + 1) . '}'; }, array_keys((array) $text['vars'])), (array) $text['vars'])) : $text; }
function h($text) { return htmlspecialchars((string) $text); }
function e($text) { return addslashes((string) $text); }
function pg_timezone_object($zone) { return new DateTimeZone(($zone !== '') ? $zone : date_default_timezone_get()); }
function pg_format_number($number, $decimals) { return (string) $number; }
function db_items($sql) { return array(array('id' => 7, 'title' => 'Proof the leaflet', 'status' => 'todo', 'due_date' => $GLOBALS['due'])); }
function db_value($sql) { $GLOBALS['asked'][] = $sql; return 0; }
function ws_rows_ahead_all($kind, $ids) { return null; }
function ws_task_live_sql($alias = '') { return '1'; }
function ws_task_assignees_map($ids) { return array(); }
function ws_can_see_task($viewer, $task, $people) { return true; }
function ws_task_number($id) { return 'G-' . $id; }
function ws_task_status_label($status) { return 'To do'; }
function ws_mail_invitation_day($day, $year) { return $day; }
function ws_icon_badged_html($icon, $badge) { return ''; }
function ws_change_scoped_refs($refs, $scopes) { return $refs; }
function ws_task_number_asked($query) { return (int) $query; }
function ws_search_whole($query) { return ''; }
function pg_dashboard_workspace_rights($user) { return array('id' => 4); }
function pg_widget_empty($icon, $text) { return $text; }
function pg_widget_row($row) { return $row['meta']; }
function pg_widget_lanes($key, $title, $lanes) { return $lanes; }
function ws_task_status_icons() { return array(); }
function ws_tasks_list($viewer, $filters, &$more = null) {
	$task = db_items('')[0];
	$day = (string) ($filters['today'] ?? '');
	return array($task + array('number' => 'G-7', 'channel_id' => 0, 'assignees' => array(), 'open' => true, 'priority' => 'normal', 'url' => '', 'progress' => null, 'status_label' => 'To do', 'due_label' => ws_task_due_label($task, $day),
		'overdue' => ws_task_is_overdue($task['due_date'], 'todo', ($day !== '') ? $day : date('Y-m-d'))));
}
function mentioned($viewer) { return ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => 'task', 'id' => 7)))['task:7']; }
PHP;

	return pg_test_php_run($defines . "\ndate_default_timezone_set('" . $site . "');\n" . $world . "\n" . $sources . '
$site_day = date("Y-m-d");
$person_day = (new DateTime("now", new DateTimeZone("' . (($person !== '') ? $person : $site) . '")))->format("Y-m-d");
$out = array("days_differ" => $site_day !== $person_day);
' . $script . "\necho json_encode(\$out);");
}

/** Signed in as number 4, in a time zone. */
function workspace_mentioned_task_day_signed_in($zone)
{
	return "define('USER_LOGGED_IN', true); define('USER_ID', 4); define('USER_TIMEZONE', '" . $zone . "');";
}

/** The two pairs: the person a day behind the site, and a day ahead of it. */
function workspace_mentioned_task_day_pairs()
{
	return array(array('Pacific/Kiritimati', 'Pacific/Pago_Pago'), array('Pacific/Pago_Pago', 'Pacific/Kiritimati'));
}

function test_workspace_mentioned_task_day_is_the_readers()
{
	foreach (workspace_mentioned_task_day_pairs() as $pair) {
		$run = workspace_mentioned_task_day_run($pair[0], $pair[1], '
			$due = $person_day;
			$tag = mentioned(array("id" => 4));
			$out += array("meta" => $tag["meta"], "end" => $tag["end"], "hover" => ws_chip_html($tag));
			$due = $site_day;
			$out["site"] = mentioned(array("id" => 4))["meta"];', workspace_mentioned_task_day_signed_in($pair[1]));

		if ($run === null) {
			return;
		}

		pg_assert_same('', $run['error'] ?? '', 'the run');
		pg_assert_same(true, $run['days_differ'], 'the two days differ');
		pg_assert_same('Today', $run['meta'], $pair[1] . ': due on the reader\'s day');
		pg_assert_same('Today', $run['end'], $pair[1] . ': the row end of the # list says the same');
		pg_assert_true(strpos($run['hover'], 'Proof the leaflet · Today · To do"') !== false, $pair[1] . ': the hover text');
		pg_assert_true($run['site'] !== 'Today', $pair[1] . ': the site\'s day is not the reader\'s today');
	}
}

// Everybody a tag is drawn for but the person signed in to the panel.
function test_workspace_mentioned_task_day_of_others_is_the_sites()
{
	$readers = '
		$due = $site_day;
		foreach (array(
			"colleague"   => array("id" => 5),
			"nobody"      => array(),
			"asker"       => array("id" => 4, "of_request" => true),
			"answer"      => array("id" => 4, "answers_in" => array("channel" => 1)),
			"application" => array("id" => 4, "record_scopes" => array("workspace")),
		) as $name => $viewer) {
			$out[$name] = mentioned($viewer)["meta"];
		}';
	$own = '$due = $site_day; $out["person"] = mentioned(array("id" => 4))["meta"];';

	foreach (workspace_mentioned_task_day_pairs() as $pair) {
		$signed_in = workspace_mentioned_task_day_signed_in($pair[1]);

		foreach (array(
			'signed in'    => array($readers, $signed_in),
			'a call'       => array($own, "define('PG_API_ENTRY', true);" . $signed_in),
			'cron'         => array($own, ''),
			'no own zone'  => array($own, workspace_mentioned_task_day_signed_in('')),
		) as $case => $asked) {
			$run = workspace_mentioned_task_day_run($pair[0], $pair[1], $asked[0], $asked[1]);

			if ($run === null) {
				return;
			}

			pg_assert_same('', $run['error'] ?? '', $case . ': the run');
			unset($run['days_differ']);

			foreach ($run as $name => $meta) {
				pg_assert_same('Today', $meta, $case . ', ' . $name . ': the site\'s day');
			}
		}
	}
}

// The search box finds a task by its words and by its number, and words both
// as the tag; the same search answers an application by the site's day.
function test_workspace_mentioned_task_day_in_the_search()
{
	foreach (workspace_mentioned_task_day_pairs() as $pair) {
		$run = workspace_mentioned_task_day_run($pair[0], $pair[1], '
			foreach (array("leaflet", "7") as $query) {
				$due = $person_day;
				$out["person " . $query] = ws_palette_tasks(array("id" => 4), $query, 0, 5)[0];
				$due = $site_day;
				$out["application " . $query] = ws_palette_tasks(array("id" => 4, "record_scopes" => array()), $query, 0, 5)[0];
			}', workspace_mentioned_task_day_signed_in($pair[1]));

		if ($run === null) {
			return;
		}

		pg_assert_same('', $run['error'] ?? '', 'the run');
		unset($run['days_differ']);
		pg_assert_same(4, count($run), 'every search answered');

		foreach ($run as $name => $line) {
			pg_assert_same(array('Today', false), array($line['date'], $line['overdue']), $pair[1] . ', ' . $name . ': the word and the late tone');
		}
	}
}

// The words, the tone, the lane and the count of a dashboard card are of one
// day, the reader's.
function test_workspace_mentioned_task_day_on_the_dashboard()
{
	foreach (workspace_mentioned_task_day_pairs() as $pair) {
		$run = workspace_mentioned_task_day_run($pair[0], $pair[1], '
			$due = $person_day;
			$card = pg_dashboard_v2_card_mytasks(array(), "", false)["data"];
			$out += array("row" => $card["rows"][0], "summary" => $card["summary"], "counted" => strpos($asked[0], $person_day) !== false);
			$lanes = pg_dashboard_widget_27(array(), array())["data"];
			$out += array("late" => $lanes["late"]["count"], "today" => $lanes["today"]["count"], "body" => $lanes["today"]["body"]);',
			workspace_mentioned_task_day_signed_in($pair[1]));

		if ($run === null) {
			return;
		}

		pg_assert_same('', $run['error'] ?? '', 'the run');
		pg_assert_same('Today', $run['row']['note'], $pair[1] . ': the card\'s words');
		pg_assert_same('warn', $run['row']['tone'], $pair[1] . ': due today, not late');
		pg_assert_same(true, $run['row']['today'], $pair[1] . ': a tick moves the line');
		pg_assert_same('Today 0/1 done', $run['summary'], $pair[1] . ': counted for today');
		pg_assert_same(true, $run['counted'], $pair[1] . ': the finished ones are of the same day');
		pg_assert_same(array(0, 1), array($run['late'], $run['today']), $pair[1] . ': widget 27 has it under Today');
		pg_assert_true(strpos($run['body'], 'Today') !== false, $pair[1] . ': widget 27\'s words');
	}
}
