<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the job of a "Complete with an assistant" flow box reads
 * besides records (includes/workspace/assist_reading.php): each reading
 * under its area, the gate before every tool, a disabled or left person,
 * the first step's size and the line in the job record.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates_assist.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_mending.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_drawn_page.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

/**
 * The gate and the reading's run, copied under the prefix wart_ with the
 * person, the box's areas, the site's settings and the readers played:
 * each reader answers "nothing there" for what the person may not open.
 */
function workspace_assist_reading_load()
{
	if (function_exists('wart_ws_assist_gate')) {
		return;
	}

	$reader = 'return $GLOBALS["wart"]["open"] ? array("text" => "read") : array("error" => "There is no such thing.");';
	$answers = array(
		'ws_ai_asker'             => 'return func_get_arg(1);',
		'ws_ai_viewer'            => '$GLOBALS["wart"]["asked"][] = (int) func_get_arg(0); return $GLOBALS["wart"]["person"];',
		'ws_ai_readable_types'    => 'return array("order" => "x");',
		'ws_assist_job_settings'  => 'return array("areas" => $GLOBALS["wart"]["areas"], "never" => array(), "scope" => array(), "hours" => array(), "reads" => $GLOBALS["wart"]["reads"]);',
		'ws_mend_job_duty'        => 'return array("ready" => "mend_pages");',
		'ws_watch_offered'        => 'return ws_watch_named(func_get_arg(1));',
		'ws_assist_site_settings' => 'return array("never" => array(), "ceiling" => "apply", "outside" => $GLOBALS["wart"]["outside"], "outside_areas" => array("files"), "tier3" => false);',
		'ws_assist_site_outside_allows' => 'return $GLOBALS["wart"]["outside"] === "all" || (func_get_arg(1) === "ai") || in_array(func_get_arg(2), array("files"), true);',
		'ws_assist_log'           => '$GLOBALS["wart"]["log"][] = array("kind" => func_get_arg(1), "values" => func_get_arg(2));',
		'ws_assist_log_lines'     => 'return $GLOBALS["wart"]["log"];',
		'db_value'                => 'return "";',
		'ws_outside_words_missing_said' => 'return "There is no such record";',
		'ws_assist_second_is'     => 'return !empty(func_get_arg(0)["second"]);',
		'ws_mail_ai_offered'      => 'return true;',
		'ws_search_ai_offered'    => 'return true;',
		'ws_runs_ai_flows_offered' => 'return true;',
		'ws_flows_ready'          => 'return true;',
		'ws_can_schedule'         => 'return true;',
		'ws_ai_vision'            => 'return true;',
		'ws_ai_module_reads_offered' => 'return array_keys(ws_assist_reading_rows()["read_module"]);',
		'ws_report_ai_offered'    => 'return array_keys(ws_assist_reading_rows()["read_report"]);',
		'ws_ai_reads_offered'     => 'return array_keys(ws_assist_reading_rows()["read_site"]);',
		'ws_ai_posts_tools'       => 'return array_map(function ($name) { return array("function" => array("name" => $name)); }, array("find_post_homes", "read_posts", "draft_post"));',
		'ws_ai_pk_seen'           => 'return func_get_arg(1);',
	);

	foreach (array('ws_ai_file_tool_run', 'ws_ai_view_image_run', 'ws_ai_module_reads_read', 'ws_report_ai_read', 'ws_ai_reads_read', 'ws_watch_read', 'ws_mend_tool_read', 'ws_content_look_tool_run',
		'ws_mail_ai_list', 'ws_mail_ai_read', 'ws_search_ai_messages', 'ws_runs_ai_read_flow_runs', 'ws_flow_ai_read', 'ws_ai_drawn_page_tool_run') as $name) {
		$answers[$name] = '$GLOBALS["wart"]["readers"][] = "' . $name . '"; ' . $reader;
	}

	$copied = pg_test_functions_followed(array('ws_assist_gate', 'ws_assist_reading_run', 'ws_assist_reading_kinds', 'ws_assist_reading_log', 'ws_assist_reading_tools'), array_keys($answers));
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function wart_' . $name . '() { ' . $body . " }\n";
	}

	$code .= implode("\n", $copied);

	$names = array_merge(array_keys($copied), array_keys($answers));
	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', $names) . ')\(/', 'wart_$1(', $code));
}

// A site on which everything may be read, with these differences.
function workspace_assist_reading_site($with = array())
{
	workspace_assist_reading_load();
	$GLOBALS['wart'] = $with + array('person' => array('id' => 3, 'role' => 3, 'member' => 1), 'areas' => array(), 'outside' => 'all', 'open' => true, 'reads' => array_keys(ws_watch_kinds()), 'log' => array(), 'readers' => array(), 'asked' => array());
}

// Every reading a job has: tool, kind, area.
function workspace_assist_reading_all()
{
	$all = array();

	foreach (ws_assist_reading_rows() as $tool => $rows) {
		foreach (is_array($rows) ? array_keys($rows) : array('') as $kind) {
			$all[] = array($tool, $kind, ws_assist_reading_of($tool, $kind)['area']);
		}
	}

	return $all;
}

function workspace_assist_reading_call($tool, $kind, $job = array(), $row = array())
{
	$state = array();
	$argument = ws_assist_reading_argument($tool);

	return wart_ws_assist_reading_run($row + array('id' => 1, 'assist_job_id' => 7), $state, $job + array('id' => 7, 'actor_id' => 3, 'assistant' => 'ai'), $tool, ($argument !== '') ? array($argument => $kind) : array());
}

// A record that does not exist: answered after the gate, no reader is asked.
function test_workspace_assist_reading_a_missing_record_is_not_read()
{
	$ask = function ($with) {
		workspace_assist_reading_site($with);
		$state = array();

		return wart_ws_assist_reading_run(array('id' => 1, 'assist_job_id' => 7), $state, array('id' => 7, 'actor_id' => 3, 'assistant' => 'ai'), 'read_module', array('kind' => 'form_submissions', 'of_id' => 12, 'id' => 999), true);
	};
	pg_assert_contains('Outside the job\'s permission', $ask(array('areas' => array('records' => 'off')))['error']);
	pg_assert_contains('There is no such record', $ask(array('areas' => array('records' => 'read')))['error']);
	pg_assert_same(array(), $GLOBALS['wart']['readers']);
}

function workspace_assist_reading_names($tools)
{
	return array_map(function ($tool) {
		return (string) $tool['function']['name'];
	}, $tools);
}

// Every kind the readers know has its row, and every area is one of the box's.
function test_workspace_assist_reading_rows()
{
	$rows = ws_assist_reading_rows();
	$catalogues = array('read_module' => ws_ai_module_reads_catalogue(), 'read_report' => ws_report_ai_catalogue(), 'read_site' => ws_ai_reads_catalogue(), 'read_watch' => ws_watch_kinds());

	foreach ($catalogues as $tool => $catalogue) {
		$known = array_keys($catalogue);
		$listed = array_keys($rows[$tool]);
		sort($known);
		sort($listed);
		pg_assert_same($known, $listed, $tool . ': a new kind needs its area in ws_assist_reading_rows()');
	}

	foreach (workspace_assist_reading_all() as $reading) {
		list($tool, $kind, $area) = $reading;
		pg_assert_true(($area === '') || isset(ws_assist_area_rows()[$area]), $tool . ' ' . $kind . ': ' . $area . ' is an area');
		pg_assert_true(($area !== '') || (ws_assist_reading_of($tool, $kind)['about'] !== ''), $tool . ' ' . $kind . ' says what it is about');
	}

	pg_assert_same(array('area' => '', 'about' => ''), ws_assist_reading_of('read_site', 'a_new_kind'), 'a kind without a row is in no area');
	pg_assert_same(null, ws_assist_reading_of('draw_3d'));
}

// Off gives nothing: no reader is asked, and the job record keeps the refusal.
function test_workspace_assist_reading_off()
{
	foreach (workspace_assist_reading_all() as $reading) {
		list($tool, $kind, $area) = $reading;

		if ($area === '') {
			continue;
		}

		workspace_assist_reading_site(array('areas' => array($area => 'off')));
		$answer = workspace_assist_reading_call($tool, $kind);
		pg_assert_contains('Outside the job\'s permission', (string) ($answer['error'] ?? ''), $tool . ' ' . $kind);
		pg_assert_same(array(), $GLOBALS['wart']['readers'], $tool . ' ' . $kind . ': no reader is asked');
		pg_assert_same(array(array('kind' => 'refused', 'values' => array('tool' => $tool, 'reading' => $kind, 'action' => 'read'))), $GLOBALS['wart']['log']);
	}
}

// "Reads" and above read, with the rights of who the flow runs for.
function test_workspace_assist_reading_reads()
{
	foreach (workspace_assist_reading_all() as $reading) {
		list($tool, $kind, $area) = $reading;

		foreach (array('read', 'propose', 'apply') as $level) {
			workspace_assist_reading_site(array('areas' => ($area === '') ? array() : array($area => $level)));
			pg_assert_same(array('text' => 'read'), workspace_assist_reading_call($tool, $kind), $tool . ' ' . $kind . ' at ' . $level);
			pg_assert_same(1, count($GLOBALS['wart']['readers']));
			pg_assert_same(array(3), array_values(array_unique($GLOBALS['wart']['asked'])), 'the person the flow runs for');
			pg_assert_same(array(array('kind' => 'looked', 'values' => array('tool' => $tool, 'reading' => $kind, 'by' => 3))), $GLOBALS['wart']['log']);
			workspace_assist_reading_call($tool, $kind);
			pg_assert_same(1, count($GLOBALS['wart']['log']), 'read again, one line');
		}
	}
}

// What the person may not open is answered as if it were not there, with no
// line that would tell it apart.
function test_workspace_assist_reading_not_theirs()
{
	foreach (workspace_assist_reading_all() as $reading) {
		workspace_assist_reading_site(array('open' => false));
		pg_assert_same(array('error' => 'There is no such thing.'), workspace_assist_reading_call($reading[0], $reading[1]), $reading[0]);
		pg_assert_same(array(), $GLOBALS['wart']['log']);
	}
}

// A disabled person, or one who left the workspace, is no viewer: nothing is
// read in their name, not even what no area holds.
function test_workspace_assist_reading_person_gone()
{
	foreach (workspace_assist_reading_all() as $reading) {
		workspace_assist_reading_site(array('person' => null));
		pg_assert_contains('Outside the job\'s permission', (string) (workspace_assist_reading_call($reading[0], $reading[1])['error'] ?? ''), $reading[0]);
		pg_assert_same(array(), $GLOBALS['wart']['readers']);
	}

	pg_assert_contains('if (!$actor) {
        return $tools;', pg_test_function_source('ws_assist_job_tools'));
}

// An outside assistant is sent only the site's chosen areas.
function test_workspace_assist_reading_outside()
{
	foreach (workspace_assist_reading_all() as $reading) {
		workspace_assist_reading_site(array('outside' => 'areas'));
		$answer = workspace_assist_reading_call($reading[0], $reading[1], array('assistant' => 'model:2'));
		pg_assert_same($reading[2] === 'files', empty($answer['error']), $reading[0] . ' ' . $reading[1]);
		pg_assert_true(empty(workspace_assist_reading_call($reading[0], $reading[1])['error']), 'Pinegrap AI is not outside');
	}
}

// The second pair of eyes calls none of them.
function test_workspace_assist_reading_second()
{
	workspace_assist_reading_site();
	pg_assert_contains('There is no tool named read_report', (string) workspace_assist_reading_call('read_report', 'sales', array(), array('second' => 1))['error']);
	pg_assert_same(array(), $GLOBALS['wart']['readers']);
}

// The tools offered are those an area leaves something to read.
function test_workspace_assist_reading_tools()
{
	$job = array('id' => 7, 'actor_id' => 3, 'assistant' => 'ai');
	$row = array('id' => 1, 'assist_job_id' => 7);
	workspace_assist_reading_site();
	$all = array_keys(ws_assist_reading_rows());
	$names = workspace_assist_reading_names(wart_ws_assist_reading_tools($row, $job, $GLOBALS['wart']['person']));
	sort($all);
	sort($names);
	pg_assert_same($all, $names, 'draft_post is not among them');

	workspace_assist_reading_site(array('areas' => array_fill_keys(array_keys(ws_assist_area_rows()), 'off')));
	$tools = wart_ws_assist_reading_tools($row, $job, $GLOBALS['wart']['person']);
	$names = workspace_assist_reading_names($tools);
	sort($names);
	pg_assert_same(array('read_module', 'read_report', 'read_site', 'read_watch'), $names);

	foreach ($tools as $tool) {
		$name = $tool['function']['name'];
		$properties = (array) $tool['function']['parameters']['properties'];

		foreach ($properties[ws_assist_reading_argument($name)]['enum'] as $kind) {
			pg_assert_same('', ws_assist_reading_of($name, $kind)['area'], $kind . ' is in no area');
		}
	}

	workspace_assist_reading_site(array('reads' => array()));
	pg_assert_false(in_array('read_watch', workspace_assist_reading_names(wart_ws_assist_reading_tools($row, $job, $GLOBALS['wart']['person'])), true), 'a box that names no watcher has no such tool');

	workspace_assist_reading_site(array('person' => null));
	pg_assert_same(array(), wart_ws_assist_reading_tools($row, $job, array('id' => 3)));
}

// The first step is sent the job's own tools and load_tools; the
// instruction's words or a call bring the rest.
function test_workspace_assist_reading_pick()
{
	workspace_assist_reading_site();
	$own = ws_assist_tools(array('order', 'page'));
	$tools = array_merge($own, wart_ws_assist_reading_tools(array('id' => 1), array('id' => 7, 'actor_id' => 3, 'assistant' => 'ai'), $GLOBALS['wart']['person']));
	$first = ws_assist_reading_pick($tools, array('request' => 'Complete the meta description of each blog item.'));

	pg_assert_same(array_merge(workspace_assist_reading_names($own), array('load_tools')), workspace_assist_reading_names($first));
	pg_assert_true(in_array('read_report', workspace_assist_reading_names(ws_assist_reading_pick($tools, array('request' => 'x', 'tools_loaded' => array('report')))), true));
	pg_assert_true(in_array('list_mail', workspace_assist_reading_names(ws_assist_reading_pick($tools, array('request' => 'Bugünkü e-posta kutusunu özetle'))), true));
	pg_assert_same(workspace_assist_reading_names($own), workspace_assist_reading_names(ws_assist_reading_pick($own, array('request' => 'x'))), 'nothing left to load, no load_tools');

	$grouped = array_merge(...array_values(array_column(ws_assist_reading_groups(), 'tools')));
	$all = array_merge(array_keys(ws_assist_reading_rows()), ws_assist_making_names(), array_keys(ws_assist_design_tool_kinds()), ws_assist_live_names(), ws_assist_work_names(), array('propose_bulk_change'));
	sort($grouped);
	sort($all);
	pg_assert_same($all, $grouped, 'every reading, making, page and work tool is in one group');

	$page = function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name));
	};
	// A server that draws nothing leaves the free photos alone in their group.
	$photos = ws_assist_reading_pick(array($page('find_photos')), array('request' => 'x'))[0]['function']['description'];
	pg_assert_contains('Not loaded: find_photos (', $photos);
	pg_assert_false(strpos($photos, 'draw_') !== false, 'no tool is named that the job is not given');
	$pages = array_map($page, array_keys(ws_assist_design_tool_kinds()));
	$left = ws_assist_reading_pick($pages, array('request' => 'x'));
	pg_assert_contains('Not loaded: read_page (', $left[0]['function']['description'], 'one name stands for the page tools');
	pg_assert_same(count($pages), count(ws_assist_reading_pick($pages, array('request' => 'x', 'tools_loaded' => array('design')))), 'and brings them all');
}

// load_tools stays a short line of the first step, and none of the ready
// instructions brings a tool it does not need.
function test_workspace_assist_reading_first_step_small()
{
	// read_watch is offered to a job whose box names watchers, read_stuck_pages
	// to the duty "Mend the pages", no other. The web is offered to Pinegrap AI
	// alone, on a site whose licence carries searches.
	$groups = array_diff_key(ws_assist_reading_groups(), array('watch' => 0, 'stuck' => 0, 'web' => 0));
	$size = function ($given) use ($groups) {
		return strlen(json_encode(ws_ai_load_tools_tool(array_map(function ($group) {
			return $group['named'] ?? $group['tools'];
		}, $given), $groups)));
	};

	// The 3D tools are named only where the site draws in 3D.
	$flat = $size(array_diff_key($groups, array('drawing3d' => 1)));
	pg_assert_true($flat < 800, $flat . ' bytes');
	pg_assert_true($size($groups) < $flat + 60, $size($groups) . ' bytes with 3D');

	foreach (ws_assist_ready_instructions() as $ready) {
		pg_assert_same(array(), ws_ai_tool_groups_called($ready['text'], false, array(), $groups), $ready['key']);
	}
}

// A PDF a job read is waited for; the note about a message's files is not its.
function test_workspace_assist_reading_pdf_wait()
{
	$source = pg_test_function_source('ws_ai_files_answer_note');
	pg_assert_true(strpos($source, "file_parts_due") < strpos($source, "'assist_job_id'"));
}

// The job record names what was read and, in no area, whose rights read it.
function test_workspace_assist_reading_record()
{
	$line = function ($kind, $values) {
		return ws_assist_record_sentence(array('t' => 1, 'kind' => $kind, 'values' => $values, 'tokens' => 0, 'item' => 0), array('names' => array(3 => 'Ada'), 'place' => function () { return ''; }, 'title' => function () { return ''; }, 'assistant' => 'Pinegrap AI'));
	};
	$read = $line('looked', array('tool' => 'read_report', 'reading' => 'sales', 'by' => 3));
	pg_assert_contains('Ada', implode(' ', $read['detail']));
	$read = $line('looked', array('tool' => 'list_mail', 'reading' => '', 'by' => 3));
	pg_assert_same(1, count($read['detail']), 'an area\'s reading names no person');
	$read = $line('looked', array('tool' => 'read_watch', 'reading' => 'firewall_counts', 'by' => 3));
	pg_assert_same(1, count($read['detail']), 'the box names what it watches, so no Permissions tab is spoken of');
	pg_assert_contains(ws_watch_labels()['firewall_counts'], $read['detail'][0]);
	pg_assert_true($read['detail'] !== $line('looked', array('tool' => 'read_watch', 'reading' => 'backup_state', 'by' => 3))['detail']);
	$read = $line('looked', array('tool' => 'read_report', 'reading' => 'sales', 'by' => PG_SITE_KEEPER_ID));
	pg_assert_same(1, count($read['detail']), 'the Site keeper has no Permissions tab: its duties\' permission stands on its own screen');
	pg_assert_true($line('refused', array('tool' => 'read_report', 'reading' => 'visitors', 'action' => 'read'))['text'] !== '');

	$searched = array();

	foreach (array('all', 'form', 'contact', 'other') as $kind) {
		$read = $line('looked', array('tool' => 'search_records', 'reading' => $kind, 'by' => PG_SITE_KEEPER_ID));
		pg_assert_same(1, count($read['detail']), $kind);
		$searched[] = $read['detail'][0];
	}

	pg_assert_same(4, count(array_unique($searched)), 'the kind that was searched is named');
	pg_assert_same(false, in_array(lang('Site records'), $searched, true));

	foreach (workspace_assist_reading_all() as $reading) {
		pg_assert_true(ws_assist_reading_label($reading[0], $reading[1]) !== '', $reading[0] . ' ' . $reading[1] . ' has its name');
	}
}

// A trial reads as the job does.
function test_workspace_assist_reading_trial()
{
	foreach (array_merge(array_keys(ws_assist_reading_rows()), array('load_tools')) as $tool) {
		pg_assert_same('read', ws_assist_trial_tool_kinds()[$tool] ?? '', $tool);
	}
}

function test_workspace_assist_reading_lines_fold_before_a_refusal_goes()
{
    $log = array(array('t' => 1, 'kind' => 'refused', 'values' => array('action' => 'read'), 'tokens' => 0, 'item' => 0));

    for ($i = 0; $i < WS_ASSIST_LOG_LINES + 5; $i++) {
        $log = ws_assist_log_add($log, 'looked', array('tool' => 'read_report', 'reading' => 'not_found'), 0, 0, 2);
    }

    pg_assert_same('refused', $log[0]['kind'], 'the refusal is kept');
    pg_assert_same(WS_ASSIST_LOG_LINES, count($log), 'the log keeps its length');
    pg_assert_same(7, $log[1]['values']['folded'], 'the oldest readings are one line');
}

// A page as a visitor meets it: the page has to be the job's to read as a
// record, a draft is met by nobody, and who reads the answer is asked with
// the job's own request.
function test_workspace_assist_reading_page_as_visitor()
{
	$held = function ($page, $gate) {
		if (!function_exists('PgReadingHeldTest\ws_assist_reading_page_held')) {
			eval('namespace PgReadingHeldTest; function ws_assist_gate($job, $type, $action, $id) { return ($type . $action . $id === "pageread" . $GLOBALS["wart_page"]) ? $GLOBALS["wart_gate"] : "apply"; }
				function pg_page_is_draft($folder) { return $folder === 3; } function pg_folder_binned($folder) { return $folder === 9; } ' . pg_test_function_source('ws_assist_reading_page_held'));
		}

		$GLOBALS['wart_gate'] = $gate;
		$GLOBALS['wart_page'] = 5;

		return \PgReadingHeldTest\ws_assist_reading_page_held(array('id' => 7), array('page_id' => '5', 'page_folder' => (string) $page));
	};

	pg_assert_same('', $held(1, 'read'));
	pg_assert_contains('Outside the job', $held(1, 'off'), 'a page on "Do not touch"');
	pg_assert_same(WS_AI_DRAWN_PAGE_NONE, $held(3, 'apply'), 'a draft');
	pg_assert_same(WS_AI_DRAWN_PAGE_NONE, $held(9, 'apply'), 'in the Recycle Bin');

	$run = pg_test_function_source('ws_assist_reading_run');
	pg_assert_contains('ws_ai_drawn_page_tool_run($row, $actor', $run, 'the request with its job, whose card has more readers');
	pg_assert_contains('ws_assist_reading_page_held($job, $page)', $run);
	pg_assert_same(true, ws_outside_words_tool('read_page_as_visitor', array('page_id' => 5)), 'what a page says is words from outside');
	pg_assert_same(array('page:5'), ws_assist_told_reads('read_page_as_visitor', array('page_id' => 5), array()));
	pg_assert_same(array('other'), ws_assist_told_reads('read_page_as_visitor', array('address' => '/blog/first'), array()));
}
