<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Assistant card
 * (includes/dashboard/v2/cards/ai.php): chip texts and order, where a
 * proposal opens, a change's name, which assistant the head's chip names,
 * what waits for the person as one list, the four ways while no assistant
 * works, the one writing box (includes/dashboard/v2/ai_box.php): whom a job
 * can be given, its channel, what is posted, and the talk's newest line; the
 * foot (includes/dashboard/v2/ai_foot.php); and what a job is refused for
 * (includes/workspace/job_send.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

if (!defined('PATH')) {
	define('PATH', '/');
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/job_send.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_dashboard_v2_ai_cut()
{
	pg_assert_same('Short text', pg_dashboard_v2_ai_cut("  Short \n text "), 'spaces folded');
	pg_assert_same('Write an answer to…', pg_dashboard_v2_ai_cut('Write an answer to the barista', 20), 'cut on a word');
	pg_assert_same('Abcdefghi…', pg_dashboard_v2_ai_cut('Abcdefghijklmnop', 10), 'one long word is cut where it ends');
	pg_assert_same(10, mb_strlen(pg_dashboard_v2_ai_cut('Çğıöşüçğıöşüçğıö', 10)), 'multibyte length');
}

function test_dashboard_v2_ai_proposal_url()
{
	pg_assert_same('workspace.php?channel=4&message=91', pg_dashboard_v2_ai_proposal_url(4, 91, 0), 'a channel: its message');
	pg_assert_same('workspace_tasks.php?task=12', pg_dashboard_v2_ai_proposal_url(0, 0, 12), 'a task: the task');
	pg_assert_same('', pg_dashboard_v2_ai_proposal_url(0, 5, 0), 'neither');
}

function test_dashboard_v2_ai_change_title()
{
	$types = array('page' => array('label' => 'Page'));

	pg_assert_same('H1 for 75 pages', pg_dashboard_v2_ai_change_title(array('record_type' => 'page', 'action' => 'update', 'reason' => ' H1 for 75 pages '), $types), 'the reason');
	pg_assert_same('Update Page', pg_dashboard_v2_ai_change_title(array('record_type' => 'page', 'action' => 'update', 'reason' => ''), $types), 'update');
	pg_assert_same('New Page', pg_dashboard_v2_ai_change_title(array('record_type' => 'page', 'action' => 'create'), $types), 'create');
	pg_assert_same('Delete widget', pg_dashboard_v2_ai_change_title(array('record_type' => 'widget', 'action' => 'delete'), $types), 'an unknown kind keeps its key');
}

function test_dashboard_v2_ai_chips()
{
	$task = pg_dashboard_v2_ai_chip('task', 'Answer the barista', 'workspace.php?channel=1&message=2', 100);
	pg_assert_same('task', $task['kind'], 'kind');
	pg_assert_same('Task: Answer the barista', $task['text'], 'task text');

	$change = pg_dashboard_v2_ai_chip('anything', 'H1', '', 300);
	pg_assert_same('change', $change['kind'], 'any other kind is a change');
	pg_assert_same('Change: H1', $change['text'], 'change text');

	$ordered = pg_dashboard_v2_ai_chips_order(array($task, $change, pg_dashboard_v2_ai_chip('task', 'B', '', 200)), 2);
	pg_assert_same(array(300, 200), array_column($ordered, 'time'), 'newest first, cut to the limit');
}

// A job that asks the person by name: a chip a change, in the words of its
// card. Of a record they may not read only the kind is said.
function test_dashboard_v2_ai_asked_by_a_job()
{
	$types = array('contact' => array('label' => 'Contact'));
	$entry = array('id' => 11, 'type' => 'contact', 'action' => 'update', 'hidden' => false, 'reason' => 'Ada Lovelace moved');
	$asked = array(array('job' => array('channel_id' => 3, 'message_id' => 30, 'updated_at' => 500), 'changes' => array(11, 12, 13), 'pages' => 1));
	$chips = pg_dashboard_v2_ai_asked_chips($asked, array(30 => array($entry, array('id' => 12, 'hidden' => true) + $entry)), $types);

	pg_assert_same(array('Change: Ada Lovelace moved', 'Change: Update Contact', 'Change: Update A record', 'Change: Page design'), array_column($chips, 'text'));
	pg_assert_same(array(pg_dashboard_v2_ai_proposal_url(3, 30, 0)), array_values(array_unique(array_column($chips, 'url'))), 'each opens the card');
	pg_assert_same(array(), pg_dashboard_v2_ai_asked_chips(array(), array(), $types));
}

function test_dashboard_v2_ai_summary_lines()
{
	pg_assert_same(array('3 orders wait to be shipped', 'Task #12 is late', 'Two comments wait'), pg_dashboard_v2_ai_summary_lines("- 3 orders wait to be shipped\n\n2) Task #12 is late\r\n• Two comments wait\nA fourth line"), 'list markers dropped, empty lines left out, three kept');
	pg_assert_same(array('One line only'), pg_dashboard_v2_ai_summary_lines('One line only'));
	pg_assert_same(array(), pg_dashboard_v2_ai_summary_lines("  \n "), 'nothing to show');
	$long = pg_dashboard_v2_ai_summary_lines(str_repeat('word ', 60))[0];
	pg_assert_true(mb_strlen($long) <= 140, 'a long line is cut');
	pg_assert_same('…', mb_substr($long, -1), 'and says so');
}

function test_dashboard_v2_ai_links_read_as_a_verb()
{
	// lang('Open') is the state ("Açık"); a link says what it does.
	foreach (array('ai.php', 'queue.php', 'waiting.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $file);
		pg_assert_same(0, preg_match("/lang\\('Open'\\)/", $source), $file . ' labels no link with the state word');
	}
}

/**
 * Runs a script after the card's file in Node and returns what it prints,
 * or null without Node.
 */
function dashboard_v2_ai_talk_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdashai');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_assistant.js')
		. "\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

/**
 * The card's parts as the server gathers them, for the state builders.
 */
function dashboard_v2_ai_parts($overrides = array())
{
	return array_merge(array(
		'chip'         => array('text' => 'Pinegrap AI · ready', 'tone' => 'good', 'avatar' => '/pg/ai.svg', 'avatar_kind' => ''),
		'chips'        => array(),
		'questions'    => array(),
		'talk'         => null,
		'agent_active' => false,
		'digest'       => null,
		'box'          => dashboard_v2_ai_box(),
	), $overrides);
}

/**
 * The writing box of a site with Pinegrap AI, a model assistant and an agent,
 * Claude not connected; the model assistant in no channel.
 */
function dashboard_v2_ai_box($talk = true, $able = array('ai', 'model:7'))
{
	$ready = array('ai' => 'Pinegrap AI', 'model:7' => 'Atlas', 'agent:9' => 'Stock agent');
	$channels = array('ai' => array('id' => 3, 'name' => 'general'), 'agent:9' => array('id' => 5, 'name' => 'stock'), 'claude' => array('id' => 3, 'name' => 'general'));
	$rows = pg_dashboard_v2_ai_job_rows(pg_dashboard_v2_ai_job_ones($ready, $able), $channels, array('agent:9' => array('avatar' => '/pg/agent.svg', 'avatar_kind' => 'mark')));

	return pg_dashboard_v2_ai_box_data($talk ? dashboard_v2_ai_talk_part() : null, $rows, 4000, 12);
}

/**
 * The talk with Pinegrap AI, with its newest line or none.
 */
function dashboard_v2_ai_talk_part($last = null)
{
	return pg_dashboard_v2_ai_talk_data(array('key' => 'ai', 'name' => 'Pinegrap AI'), $last)
		+ array('ones' => array(array('key' => 'ai', 'name' => 'Pinegrap AI', 'avatar' => '/pg/ai.svg', 'avatar_kind' => '')));
}

function dashboard_v2_ai_talk_line($html, $mine = false, $time = '15:24')
{
	return array('id' => 9, 'mine' => $mine, 'quiet' => false, 'html' => $html, 'time' => $time, 'day' => '2026-12-15', 'day_label' => 'Today', 'place' => 'Dashboard');
}

function test_dashboard_v2_ai_agent_active()
{
	pg_assert_same(false, pg_dashboard_v2_ai_agent_active(array()), 'no agents');
	pg_assert_same(false, pg_dashboard_v2_ai_agent_active(array(
		array('kind' => 'claude', 'status' => 'active'),
		array('kind' => 'app', 'status' => 'paused'),
	)), 'Claude\'s row and a paused application are no active agent');
	pg_assert_same(true, pg_dashboard_v2_ai_agent_active(array(array('kind' => 'app', 'status' => 'active'))), 'an active application agent');
}

function test_dashboard_v2_ai_ready_ones()
{
	$agents = array(
		array('id' => 4, 'kind' => 'claude', 'status' => 'active', 'name' => 'Claude'),
		array('id' => 7, 'kind' => 'model', 'status' => 'active', 'name' => 'Atlas'),
		array('id' => 8, 'kind' => 'app', 'status' => 'paused', 'name' => 'Asleep'),
		array('id' => 9, 'kind' => 'app', 'status' => 'active', 'name' => 'Stock agent'),
	);

	pg_assert_same(array('ai' => 'Pinegrap AI', 'model:7' => 'Atlas', 'agent:9' => 'Stock agent'),
		pg_dashboard_v2_ai_ready_ones(array('ai' => 'Pinegrap AI', 'model:7' => 'Atlas'), $agents), 'the talks\' assistants, then the active application agents');
	pg_assert_same(array('agent:9' => 'Stock agent'), pg_dashboard_v2_ai_ready_ones(array(), $agents), 'an agent alone is an assistant that works');
	pg_assert_same(array(), pg_dashboard_v2_ai_ready_ones(array(), array_slice($agents, 0, 3)), 'Claude\'s row, a model\'s and a paused agent are none');
}

function test_dashboard_v2_ai_named_one()
{
	$ready = array('ai' => 'Pinegrap AI', 'claude' => 'Claude', 'model:7' => 'Atlas', 'agent:9' => 'Stock agent');
	$all = array('ai', 'claude', 'model:7');

	pg_assert_same(array('key' => 'claude', 'able' => true), pg_dashboard_v2_ai_named_one($ready, $all, 'claude'), 'the digest\'s writer');
	pg_assert_same(array('key' => 'ai', 'able' => true), pg_dashboard_v2_ai_named_one($ready, $all, ''), 'no digest: the first');
	pg_assert_same(array('key' => 'ai', 'able' => true), pg_dashboard_v2_ai_named_one($ready, $all, 'model:99'), 'a writer that is gone: the first');
	pg_assert_same(array('key' => 'claude', 'able' => true), pg_dashboard_v2_ai_named_one($ready, array('claude', 'model:7'), 'ai'), 'a writer that lacks something: the first that lacks nothing');
	pg_assert_same(array('key' => 'agent:9', 'able' => true), pg_dashboard_v2_ai_named_one(array('ai' => 'Pinegrap AI', 'agent:9' => 'Stock agent'), array(), 'ai'), 'an agent before an assistant that lacks something');
	pg_assert_same(array('key' => 'ai', 'able' => false), pg_dashboard_v2_ai_named_one(array('ai' => 'Pinegrap AI'), array(), 'ai'), 'switched on alone');
	pg_assert_same(array('key' => 'ai', 'able' => false), pg_dashboard_v2_ai_named_one(array('ai' => 'Pinegrap AI', 'claude' => 'Claude'), array(), 'claude'), 'two that lack something: the first, whoever writes the digest');
	pg_assert_same(array('key' => '', 'able' => false), pg_dashboard_v2_ai_named_one(array(), array(), 'ai'), 'none');
}

function test_dashboard_v2_ai_head_chip()
{
	$chip = pg_dashboard_v2_ai_head_chip('Atlas', array('avatar' => '/pg/atlas.png', 'avatar_kind' => 'agent'));
	pg_assert_same(array('text' => 'Atlas · ready', 'tone' => 'good', 'name' => 'Atlas', 'avatar' => '/pg/atlas.png', 'avatar_kind' => 'agent'), $chip, 'its name, its face, the good tone');
	pg_assert_same(array('text' => 'Atlas · not ready', 'tone' => '', 'name' => 'Atlas', 'avatar' => '/pg/atlas.png', 'avatar_kind' => 'agent'), pg_dashboard_v2_ai_head_chip('Atlas', array('avatar' => '/pg/atlas.png', 'avatar_kind' => 'agent'), false), 'on but lacking something: no tone, the same face');
	pg_assert_same(array('text' => 'No assistant', 'tone' => ''), pg_dashboard_v2_ai_head_chip('', array()), 'none: no tone, no face');
}

/**
 * So many chips of one kind, the newest last.
 */
function dashboard_v2_ai_some_chips($kind, $count)
{
	$chips = array();

	for ($i = 1; $i <= $count; $i++) {
		$chips[] = array('kind' => $kind, 'text' => $kind . ' ' . $i, 'url' => 'workspace.php?channel=1&message=' . $i, 'time' => $i);
	}

	return $chips;
}

function test_dashboard_v2_ai_waiting()
{
	$changes = dashboard_v2_ai_some_chips('change', 7);
	$questions = dashboard_v2_ai_some_chips('question', 2);
	$both = pg_dashboard_v2_ai_waiting($changes, $questions, true);

	pg_assert_same('Waiting for you · 9', $both['title'], 'one title with both counted');
	pg_assert_same(array('question 2', 'question 1', 'change 7', 'change 6'), array_column($both['chips'], 'text'), 'questions first, each the newest first, four in all');
	pg_assert_same('2 questions, 7 proposals · 5 more in the Workspace', $both['count'], 'how many of each, and how many do not fit');

	$fits = pg_dashboard_v2_ai_waiting(dashboard_v2_ai_some_chips('task', 1), dashboard_v2_ai_some_chips('question', 1), true);
	pg_assert_same('1 question, 1 proposal', $fits['count'], 'all fit: no second half');

	pg_assert_same('4 proposals', pg_dashboard_v2_ai_waiting(dashboard_v2_ai_some_chips('change', 4), array(), true)['count'], 'no question: not named');
	pg_assert_same('5 questions · 1 more in the Workspace', pg_dashboard_v2_ai_waiting(array(), dashboard_v2_ai_some_chips('question', 5), true)['count'], 'no proposal: not named');

	pg_assert_same(array('none' => 'Nothing is waiting for you.'), pg_dashboard_v2_ai_waiting(array(), array(), true), 'nothing waits: one line');
	pg_assert_same(null, pg_dashboard_v2_ai_waiting(array(), array(), false), 'and none of it while no assistant works');
}

function test_dashboard_v2_ai_on()
{
	$data = pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true, 'talk' => dashboard_v2_ai_talk_part())));

	pg_assert_same(array('ready', 'chip', 'waiting', 'digest', 'box', 'talk', 'team'), array_keys($data), 'the data');
	pg_assert_same(true, $data['ready'], 'an assistant works');
	pg_assert_same('Pinegrap AI · ready', $data['chip']['text'], 'the chip');
	pg_assert_same('Nothing is waiting for you.', $data['waiting']['none'], 'nothing waiting is said');

	$none = pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts());
	pg_assert_same('Workspace agents', $none['agent']['title'], 'no agent: the note');
}

function test_dashboard_v2_ai_box_data()
{
	$box = dashboard_v2_ai_box();
	pg_assert_same(array('Just ask', 'Give a job'), array($box['ask']['label'], $box['job']['label']), 'the switch');
	pg_assert_same(array('Ask the assistant', 'What should be done?'), array($box['ask']['placeholder'], $box['job']['placeholder']), 'the field');
	pg_assert_same(false, $box['ask']['off'], 'somebody can be asked');
	pg_assert_same(array('ai'), array_column($box['ask']['ones'], 'key'), 'whom the column lists');
	pg_assert_same(4000, $box['max'], 'the message\'s own limit');
	pg_assert_same('pg_dash_ai_job_12', $box['job']['keep'], 'the chosen one is kept for the person');
	pg_assert_same(true, dashboard_v2_ai_box(false)['ask']['off'], 'only agents work: nobody is asked');
}

function test_dashboard_v2_ai_job_ones()
{
	$ready = array('ai' => 'Pinegrap AI', 'claude' => 'Claude', 'model:7' => 'Atlas', 'agent:9' => 'Stock agent');
	$ones = pg_dashboard_v2_ai_job_ones($ready, array('ai', 'claude', 'model:7'));
	pg_assert_same(array('ai', 'model:7', 'agent:9', 'claude'), array_column($ones, 'key'), 'the order');
	pg_assert_same(array('ready', 'model assistant', 'agent', 'ready'), array_column($ones, 'line'), 'the line under each');
	pg_assert_same(array(false, false, false, false), array_column($ones, 'off'), 'each can take one');

	$apart = pg_dashboard_v2_ai_job_ones(array('agent:9' => 'Stock agent'), array());
	pg_assert_same(array('agent:9', 'claude'), array_column($apart, 'key'), 'Claude is listed where it was never connected');
	pg_assert_same(array('not connected', true), array($apart[1]['line'], $apart[1]['off']), 'and cannot be chosen');

	$lacking = pg_dashboard_v2_ai_job_ones($ready, array());
	pg_assert_same(array('not ready', 'not ready', 'agent', 'not connected'), array_column($lacking, 'line'), 'switched on but lacking something');
	pg_assert_same(array(true, true, false, true), array_column($lacking, 'off'), 'an agent lacks nothing');
}

function test_dashboard_v2_ai_job_rows()
{
	$rows = array_column(dashboard_v2_ai_box()['job']['ones'], null, 'key');

	pg_assert_same('Written to #general; the team reads it too. If it changes a record, it comes for your approval first.', $rows['ai']['note'], 'the note names the channel');
	pg_assert_same('#general', $rows['ai']['mark'], 'which stands out in it');
	pg_assert_same('Sent to #general. Pinegrap AI answers there.', $rows['ai']['sent'], 'sent');
	pg_assert_same('agent · in #stock', $rows['agent:9']['line'], 'an agent\'s line names its channel');
	pg_assert_same(array('ws_ai_kick', 'ws_ai_kick', '', 'ws_claude_kick'), array_column($rows, 'kick'), 'what starts each; an agent wakes by its mention');

	pg_assert_same(array(0, ''), array($rows['model:7']['channel_id'], $rows['model:7']['sent']), 'no channel');
	pg_assert_same('There is no channel where you may ask Atlas. Somebody who manages a channel can allow it from the channel menu.', $rows['model:7']['note'], 'and who can change that');
	pg_assert_same(0, $rows['claude']['channel_id'], 'one that cannot take a job has no channel, whatever was found');
	pg_assert_same('Claude cannot take a job yet.', $rows['claude']['note'], 'said by name');
}

/**
 * Runs the real channel choice and the real refusal in a process of its own,
 * with stand-ins for the module around them.
 */
function dashboard_v2_ai_job_run($script)
{
	$made = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/job_send.php');
	$box = pg_test_function_source('pg_dashboard_v2_ai_job_channel');

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); ' . <<<'PHP'
function lang($s) { if (is_array($s)) { foreach ((array) $s['vars'] as $i => $v) { $s['string'] = str_replace('{var:' . ($i + 1) . '}', $v, $s['string']); } return $s['string']; } return $s; }
define('WS_CLAUDE_PER_PERSON', 5); define('WS_AI_PER_PERSON', 5);
$may = true; $on = true; $waiting = 0; $row = array('allowed' => 1);
function ws_user_may_use_assistants($u) { return $GLOBALS['may']; }
function ws_assistants_off_note() { return 'OFF'; }
function ws_ai_schema_ready() { return true; }
function ws_claude_schema_ready() { return true; }
function ws_ai_ready() { return $GLOBALS['on']; }
function ws_claude_ready() { return $GLOBALS['on']; }
function ws_ai_config() { return array('app_id' => 2); }
function ws_claude_config() { return array('app_id' => 6); }
function ws_ai_channel_allowed($c) { return ($c['ai'] ?? 1) === 1; }
function ws_claude_channel_allowed($c) { return ($c['claude'] ?? 1) === 1; }
function ws_model_channel_verdict($c, $r) { return is_array($r) && ((int) $r['allowed'] === 1) && (($c['ai'] ?? 1) === 1); }
function ws_ai_agent_where($a) { return ''; }
function db_value($q) { return $GLOBALS['waiting']; }
function ws_agent($id) { return array(9 => array('kind' => 'app', 'status' => $GLOBALS['on'] ? 'active' : 'paused', 'app_id' => 19, 'name' => 'Stock agent'), 7 => array('kind' => 'model', 'status' => 'active', 'app_id' => 17, 'name' => 'Atlas'))[$id] ?? null; }
function ws_channel_agent_row($c, $a) { return $GLOBALS['row']; }
function ws_can_post_channel($v, $c) { return empty($c['shut']); }
PHP
		. preg_replace('/^<\?php/', '', $made) . $box . $script);
}

function test_dashboard_v2_ai_job_channel()
{
	$got = dashboard_v2_ai_job_run(<<<'PHP'
$rooms = array(1 => array('id' => 1, 'kind' => 'public', 'name' => 'general', 'claude' => 0), 2 => array('id' => 2, 'kind' => 'private', 'name' => 'desk'), 4 => array('id' => 4, 'kind' => 'public', 'name' => 'stock'));
$to = function ($key, $last, $rooms, $allowed = array()) { return pg_dashboard_v2_ai_job_channel(array('id' => 12), $key, $last, $rooms, $allowed)['name'] ?? null; };
$shut = $rooms; $shut[2]['shut'] = true;
$closed = $rooms; $closed[2]['ai'] = 0;
echo json_encode(array(
	$to('ai', 0, $rooms), $to('ai', 2, $rooms), $to('ai', 2, $shut), $to('ai', 2, $closed), $to('ai', 77, $rooms), $to('claude', 0, $rooms),
	$to('agent:9', 0, $rooms, array(4 => array(9 => array('allowed' => 1)))), $to('agent:9', 0, $rooms, array(4 => array(9 => array('allowed' => 0)))), $to('agent:9', 2, $rooms, array(2 => array(9 => array('allowed' => 1)))),
	$to('model:7', 0, $rooms, array(4 => array(7 => array('allowed' => 1)))), $to('model:7', 0, $rooms, array(4 => array(9 => array('allowed' => 1)))), $to('ai', 0, array()),
	$to('agent:9', 0, $rooms, array(2 => array(9 => array('allowed' => 1)))), $to('model:7', 0, $rooms, array(2 => array(7 => array('allowed' => 1)))),
	$to('agent:9', 0, $rooms, array(2 => array(9 => array('allowed' => 1)), 4 => array(9 => array('allowed' => 1)))),
	$to('agent:9', 0, $shut, array(2 => array(9 => array('allowed' => 1)))), $to('agent:9', 2, $shut, array(2 => array(9 => array('allowed' => 1)))),
	$to('ai', 0, array(2 => $rooms[2])),
));
PHP
	);

	pg_assert_same(array(
		'general', // the oldest public one
		'desk',    // where the person last asked it
		'general', // not where they may post no more
		'general', // nor where it may be asked no more
		'general', // nor one that is archived or gone
		'stock',   // the oldest public one that lets Claude in
		'stock', null, 'desk',
		'stock', null, null,
		'desk', 'desk', // never asked there, and it stands nowhere else
		'stock',        // a public one goes before a private one
		null, null,     // a private one the person is not in is never named
		null,           // Pinegrap AI: a private one only where it was asked
	), $got, 'the channel for each kind, and none');
}

// The private channels are read only through the person's own membership, so
// the name of one they are not in never reaches the card.
function test_dashboard_v2_ai_job_private_channels_read()
{
	$source = pg_test_function_source('pg_dashboard_v2_ai_job_channels');
	pg_assert_contains("c.kind = 'private' AND c.archived_at = 0", $source, 'the private ones an agent stands in');
	pg_assert_contains('INNER JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = ', $source, 'where the person is a member');
}

function test_dashboard_v2_ai_job_refused()
{
	$got = dashboard_v2_ai_job_run(<<<'PHP'
$room = array('id' => 1, 'kind' => 'public', 'name' => 'general');
$why = function ($to, $c = array(), $set = array()) use ($room) { $was = array('may' => true, 'on' => true, 'waiting' => 0, 'row' => array('allowed' => 1)); foreach ($set + $was as $k => $v) { $GLOBALS[$k] = $v; } return ws_job_refusal(array('id' => 12), $c + $room, $to); };
echo json_encode(array(
	$why('ai'), $why('claude'), $why('agent:9'),
	$why('agent:9', array(), array('may' => false)),
	$why('agent:9', array(), array('on' => false)), $why('agent:9', array(), array('row' => null)), $why('agent:9', array(), array('row' => array('allowed' => 0))),
	$why('ai', array('ai' => 0)), $why('claude', array('claude' => 0)), $why('claude', array(), array('on' => false)), $why('ai', array(), array('waiting' => 5)),
	$why('agent:7'), $why('agent:99'), $why('mcp:3'), $why(array('ai')), $why('ai', array('kind' => 'assistant')), $why('ai', array('kind' => 'direct')),
	ws_job_body('agent:9', ' /task count the cups '), ws_job_body('ai', 'x'), ws_job_body('claude', '   '),
));
PHP
	);
	$gone = 'This assistant is not available.';

	pg_assert_same(array(
		'', '', '',
		'OFF',
		'This assistant is not switched on.',
		'Stock agent cannot be asked in this channel. Somebody who manages the channel can allow it from the channel menu.',
		'Stock agent cannot be asked in this channel. Somebody who manages the channel can allow it from the channel menu.',
		'Pinegrap AI cannot be asked in this channel. Somebody who manages the channel can allow it from the channel menu.',
		'Claude cannot be asked in this channel. Somebody who manages the channel can allow it from the channel menu.',
		'Claude is not connected yet.',
		'Pinegrap AI already has 5 requests of yours waiting. Please wait for those to be answered.',
		$gone, $gone, $gone, $gone, $gone, $gone,
		'<@app:19> /task count the cups', '<@app:2> x', '',
	), $got, 'what a job is refused for before it is written, and how it is written');
}

function test_dashboard_v2_ai_job_checked_before_it_is_written()
{
	$actions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$send = substr($actions, strpos($actions, "case 'ws_send':"), 4000);
	$order = array(strpos($send, "ws_action_channel(\$viewer, \$request, 'post')"), strpos($send, 'ws_job_refusal($viewer, $channel, $request[\'job_for\'])'), strpos($send, 'ws_command_run('), strpos($send, 'ws_message_send('));
	$sorted = $order;
	sort($sorted);
	pg_assert_true(!in_array(false, $order, true), 'each is there');
	pg_assert_same($sorted, $order, 'the person\'s right to post, the assistant, and only then the message');
}

/**
 * The foot of a site with Pinegrap AI, two model assistants and an agent.
 */
function dashboard_v2_ai_team($overrides = array())
{
	$given = array_merge(array(
		'ready'    => array('ai' => 'Pinegrap AI', 'model:7' => 'Atlas', 'model:8' => 'Gemini', 'agent:9' => 'Stock agent'),
		'able'     => array('ai', 'model:7', 'model:8'),
		'left'     => null,
		'settings' => true,
	), $overrides);
	$face = function ($key) {
		return array('avatar' => '/pg/' . $key . '.svg', 'avatar_kind' => ($key === 'agent:9') ? 'agent' : 'mark');
	};

	return pg_dashboard_v2_ai_team($given['ready'], $given['able'], $face, $given['left'], $given['settings']);
}

function test_dashboard_v2_ai_team()
{
	$team = dashboard_v2_ai_team();
	pg_assert_same('4 assistants work', $team['title'], 'how many');
	pg_assert_same('Pinegrap AI, 2 model assistants, 1 agent · Claude is not connected', $team['text'], 'who');
	pg_assert_same(array('/pg/ai.svg', '/pg/model:7.svg', '/pg/model:8.svg', '/pg/agent:9.svg'), array_column($team['faces'], 'avatar'), 'their faces, in the chip\'s order');
	pg_assert_same('agent', $team['faces'][3]['avatar_kind'], 'a picture of its own is cut to the hexagon');
	pg_assert_same('Assistants and agents', $team['button']['label'], 'the way to the settings');

	$many = dashboard_v2_ai_team(array('ready' => array('ai' => 'Pinegrap AI', 'claude' => 'Claude', 'model:7' => 'Atlas', 'agent:9' => 'A', 'agent:10' => 'B'), 'able' => array('ai', 'claude', 'model:7')));
	pg_assert_same(array('5 assistants work', 'Pinegrap AI, Claude, 1 model assistant, 2 agents'), array($many['title'], $many['text']), 'Claude by name while it is connected');
	pg_assert_same(4, count($many['faces']), 'four faces at most');

	$one = dashboard_v2_ai_team(array('ready' => array('agent:9' => 'A'), 'able' => array()));
	pg_assert_same(array('1 assistant works', '1 agent · Claude is not connected'), array($one['title'], $one['text']), 'one alone');
}

function test_dashboard_v2_ai_team_counts_who_can_answer()
{
	$some = dashboard_v2_ai_team(array('able' => array('model:7')));
	pg_assert_same(array('2 assistants work', '1 model assistant, 1 agent · Claude is not connected', 2), array($some['title'], $some['text'], count($some['faces'])), 'one that lacks something does not work');

	$lacking = dashboard_v2_ai_team(array('ready' => array('ai' => 'Pinegrap AI', 'claude' => 'Claude'), 'able' => array()));
	pg_assert_same(array('', '', array()), array($lacking['title'], $lacking['text'], $lacking['faces']), 'none can answer: nobody is said to work');
	pg_assert_same('Assistants and agents', $lacking['button']['label'], 'the way to the settings stays');

	pg_assert_same(null, dashboard_v2_ai_team(array('settings' => false))['button'], 'no button for who may not open the settings');
	pg_assert_same(null, dashboard_v2_ai_team(array('ready' => array('ai' => 'Pinegrap AI'), 'able' => array(), 'settings' => false)), 'nothing to say: no foot');
}

function test_dashboard_v2_ai_allowance_left()
{
	pg_assert_same(array('label' => 'Pinegrap AI allowance', 'text' => '62% left', 'share' => 62), pg_dashboard_v2_ai_left(true, true, array('percent_left' => 62)), 'the share left');
	pg_assert_same(0, pg_dashboard_v2_ai_left(true, true, array('percent_left' => 0))['share'], 'spent is a figure too');
	pg_assert_same(null, pg_dashboard_v2_ai_left(true, true, array('percent_left' => null)), 'no daily limit');
	pg_assert_same(null, pg_dashboard_v2_ai_left(true, true, null), 'not known');
	pg_assert_same(null, pg_dashboard_v2_ai_left(false, true, array('percent_left' => 62)), 'Pinegrap AI is off');
	pg_assert_same(null, pg_dashboard_v2_ai_left(true, false, array('percent_left' => 62)), 'the licence card does not show it');
}

function test_dashboard_v2_ai_licence_shows_the_allowance()
{
	$today = new DateTime('2027-01-01');
	$valid = array('status' => 'success', 'expiration_date_formatted' => new DateTime('2027-01-01'));

	pg_assert_same(true, pg_dashboard_v2_ai_licence_shows('KEY', $valid, $today), 'a valid licence, its last day included');
	pg_assert_same(false, pg_dashboard_v2_ai_licence_shows(' ', $valid, $today), 'no key: no licence card');
	pg_assert_same(false, pg_dashboard_v2_ai_licence_shows('KEY', array('expiration_date_formatted' => new DateTime('2026-12-31')) + $valid, $today), 'ended');
	pg_assert_same(false, pg_dashboard_v2_ai_licence_shows('KEY', array('status' => 'error') + $valid, $today), 'refused');
	pg_assert_same(false, pg_dashboard_v2_ai_licence_shows('KEY', null, $today), 'not checked in this session yet');
}

function test_dashboard_v2_ai_card_asks_no_allowance()
{
	$source = pg_test_function_source('pg_dashboard_v2_ai_foot') . pg_test_function_source('pg_dashboard_v2_card_ai');
	pg_assert_same(0, preg_match('/ws_ai_quota_refresh\(|ws_ai_license_check\(|\blicense_check\(/', $source), 'the kept figure alone is read');
}

function test_dashboard_v2_ai_none()
{
	$data = pg_dashboard_v2_ai_none_data(true, array(), array());

	pg_assert_same(array('ready', 'chip', 'lead', 'options', 'note', 'waiting'), array_keys($data), 'no digest, field, agent note');
	pg_assert_same(false, $data['ready'], 'no assistant works');
	pg_assert_same('No assistant', $data['chip']['text'], 'the chip');
	pg_assert_same('No assistant works on this site yet', $data['lead']['title'], 'the lead');
	pg_assert_same(array('Pinegrap AI', 'Model assistant', 'Claude', 'AI agent'), array_column($data['options'], 'name'), 'four ways in this order');
	pg_assert_same(array('Comes with your licence', '', '', ''), array_column($data['options'], 'pill'), 'one pill');
	pg_assert_same(array('Turn Pinegrap AI on', 'Connect a model', 'Connect Claude', 'Connect an agent'), array_column(array_column($data['options'], 'button'), 'label'), 'a button each');
	pg_assert_same(array('pgset-ws-ai', 'pgset-ws-agent-0', 'pgset-ws-claude', 'pgset-ws-agent-0'), array_map(function ($option) {
		return substr($option['button']['url'], strpos($option['button']['url'], '#') + 1);
	}, $data['options']), 'where each opens');
	pg_assert_same(array(1, 3, 1, 1), array_map('count', array_column($data['options'], 'faces')), 'three faces for the models');

	foreach (array_merge(...array_column($data['options'], 'faces')) as $face) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . substr($face, strlen(PATH . SOFTWARE_DIRECTORY . '/'))), 'the picture is there: ' . $face);
	}

	pg_assert_same('They all stand under Site Settings › Assistants and agents.', $data['note'], 'the note');
	pg_assert_same(null, $data['waiting'], 'nothing waits: no line');
}

function test_dashboard_v2_ai_none_without_the_settings()
{
	$data = pg_dashboard_v2_ai_none_data(false, dashboard_v2_ai_some_chips('change', 1), array());

	pg_assert_same(array(null, null, null, null), array_column($data['options'], 'button'), 'no button for who may not open the settings');
	pg_assert_same('An administrator turns an assistant on under Site Settings › Assistants and agents.', $data['note'], 'who turns one on, in the note\'s place');
	pg_assert_same('Waiting for you · 1', $data['waiting']['title'], 'what still waits is shown');
}

function test_dashboard_v2_ai_card_state()
{
	$card = pg_test_function_source('pg_dashboard_v2_card_ai');
	pg_assert_contains('if (!$ready) {', $card, 'the state hangs on the assistants that work');
	pg_assert_contains('$ready = pg_dashboard_v2_ai_ready_ones(', $card, 'all of them, not Claude alone');
}

function test_dashboard_v2_ai_agent_note()
{
	$settings = pg_dashboard_v2_ai_agent_note(true);
	pg_assert_same(2, count($settings['lines']), 'two lines');
	pg_assert_same('Connect an agent', $settings['button']['label'], 'one button');
	pg_assert_true(strpos($settings['button']['url'], 'ws-agents') !== false, 'at the Workspace agents row');
	pg_assert_same('', $settings['ask'], 'not the line beside it');

	$member = pg_dashboard_v2_ai_agent_note(false);
	pg_assert_same(null, $member['button'], 'no button');
	pg_assert_same('An administrator connects agents under Site Settings › Assistants and agents.', $member['ask'], 'the administrator line');
}

function test_dashboard_v2_ai_short_lines()
{
	foreach (array(true, false) as $settings) {
		$note = pg_dashboard_v2_ai_agent_note($settings);
		$none = pg_dashboard_v2_ai_none_data($settings, array(), array());
		$lines = array_merge(array($note['title'], $note['ask'], $none['lead']['title'], $none['note']), $note['lines'], array_column($none['options'], 'text'));

		foreach ($lines as $line) {
			pg_assert_true(mb_strlen($line) <= 110, 'at most 110 characters: ' . $line);
		}
	}
}

/**
 * Draws the card with the renderer in Node on a small stand-in DOM and
 * returns the drawn class names in order with their texts, or null without
 * Node.
 */
function dashboard_v2_ai_render_node($data)
{
	$script = <<<'JS'
function Node(tag) { this.tag = tag; this.className = ''; this.textContent = ''; this.children = []; this.attrs = {}; this.hidden = false; }
Node.prototype.appendChild = function (c) { this.children.push(c); return c; };
Node.prototype.replaceChild = function (c, old) { this.children[this.children.indexOf(old)] = c; return old; };
Node.prototype.querySelector = function () { return null; };
Node.prototype.removeChild = function (c) { this.children.splice(this.children.indexOf(c), 1); };
Node.prototype.setAttribute = function (k, v) { this.attrs[k] = String(v); };
Node.prototype.addEventListener = function () {};
Object.defineProperty(Node.prototype, 'style', { get: function () { return { setProperty: function () {} }; } });
Node.prototype.closest = function () { return null; };
Object.defineProperty(Node.prototype, 'firstChild', { get: function () { return this.children[0] || null; } });
document = { createElement: function (t) { return new Node(t); }, createTextNode: function (t) { var n = new Node('#text'); n.textContent = t; return n; } };
window.pgDash.el = function (tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined && text !== null) { n.textContent = String(text); } return n; };
var out = [];
function walk(n) { if (n.className && !n.hidden) { out.push([n.tag, n.className, n.textContent]); } n.children.forEach(walk); }
var body = new Node('div');
window.pgDash.renderers.ai(body, DATA);
walk(body);
process.stdout.write(JSON.stringify(out));
JS;

	return dashboard_v2_ai_talk_node(str_replace('DATA', json_encode($data), $script));
}

function dashboard_v2_ai_classes($drawn)
{
	return array_map(function ($node) {
		return $node[1];
	}, (array) $drawn);
}

function test_dashboard_v2_ai_rendered_waiting()
{
	$drawn = dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('talk' => dashboard_v2_ai_talk_part(),
		'chips' => dashboard_v2_ai_some_chips('change', 7), 'questions' => dashboard_v2_ai_some_chips('question', 2)))));

	if ($drawn === null) {
		return;
	}

	$classes = dashboard_v2_ai_classes($drawn);
	pg_assert_same(array('pg-dash-rows-title', 'pg-dash-ai-chips', 'pg-dash-ai-chip', 'pg-dash-ai-chip', 'pg-dash-ai-chip', 'pg-dash-ai-chip', 'pg-dash-card-note', 'pg-dash-ai-talk'), array_slice($classes, 0, 8), 'one title, one list, the count line, then the box');
	pg_assert_same('2 questions, 7 proposals · 5 more in the Workspace', $drawn[6][2], 'the count line');
	pg_assert_true(array_search('pg-dash-ai-talk', $classes, true) < array_search('pg-dash-ai-agents', $classes, true), 'the agent note last');
}

function test_dashboard_v2_ai_rendered_none()
{
	$drawn = dashboard_v2_ai_render_node(pg_dashboard_v2_ai_none_data(true, dashboard_v2_ai_some_chips('change', 1), array()));

	if ($drawn === null) {
		return;
	}

	$classes = dashboard_v2_ai_classes($drawn);
	pg_assert_same(array('pg-dash-ai-lead', 'pg-dash-ai-options', 'pg-dash-ai-option', 'pg-dash-ai-option-name', 'pg-pill pg-tone-teal', 'pg-dash-ai-option-text', 'pg-dash-btn-sm', 'pg-dash-ai-option', 'pg-dash-ai-faces'), array_slice($classes, 0, 9), 'the lead, then the tiles');
	pg_assert_same(4, count(array_keys($classes, 'pg-dash-btn-sm', true)), 'four small buttons, none filled');
	pg_assert_same(array('pg-dash-card-note', 'pg-dash-rows-title', 'pg-dash-ai-chips', 'pg-dash-ai-chip', 'pg-dash-card-note'), array_slice($classes, -5), 'the note, and under it what still waits');

	$member = dashboard_v2_ai_classes(dashboard_v2_ai_render_node(pg_dashboard_v2_ai_none_data(false, array(), array())));
	pg_assert_true(!in_array('pg-dash-btn-sm', $member, true), 'no button');
	pg_assert_same(1, count(array_keys($member, 'pg-dash-card-note', true)), 'one line in their place');
}

function test_dashboard_v2_ai_rendered_on()
{
	$data = pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true, 'talk' => dashboard_v2_ai_talk_part())));
	$drawn = dashboard_v2_ai_render_node($data);

	if ($drawn === null) {
		return;
	}

	pg_assert_same(array('pg-dash-card-empty', 'pg-dash-ai-talk', 'pg-dash-ai-box', 'visually-hidden', 'pg-input pg-dash-ai-input', 'pg-dash-ai-box-row', 'pg-seg', 'pg-seg-item', 'visually-hidden', 'pg-seg-item', 'visually-hidden', 'pg-assistant-who', 'pg-icon-button pg-icon-button-fill pg-dash-ai-send', 'bi bi-arrow-up', 'pg-dash-card-note pg-dash-ai-status'),
		array_slice(dashboard_v2_ai_classes($drawn), 0, 15), 'none waiting in one line without a heading, then the box: field, switch, picker, Send');
	pg_assert_true(!in_array('pg-dash-ai-agents', dashboard_v2_ai_classes($drawn), true), 'no note with an active agent');
}

function test_dashboard_v2_ai_rendered_team()
{
	$left = array('label' => 'Pinegrap AI allowance', 'text' => '62% left', 'share' => 62);
	$drawn = dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('talk' => dashboard_v2_ai_talk_part(), 'team' => dashboard_v2_ai_team(array('left' => $left))))));

	if ($drawn === null) {
		return;
	}

	$classes = dashboard_v2_ai_classes($drawn);
	$at = array_search('pg-dash-ai-team', $classes, true);
	pg_assert_same(array('pg-dash-ai-team', 'pg-dash-ai-faces', 'ws-hexagon-cut', 'pg-dash-ai-team-text', 'pg-dash-ai-left', 'pg-dash-ai-left-bar', 'pg-dash-btn-sm'), array_slice($classes, $at), 'faces, who works, what is left, the button, last on the card');
	pg_assert_true(array_search('pg-dash-ai-agents', $classes, true) < $at, 'under the agent note');

	$bare = dashboard_v2_ai_classes(dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('talk' => dashboard_v2_ai_talk_part(), 'team' => dashboard_v2_ai_team(array('settings' => false)))))));
	pg_assert_same('pg-dash-ai-team-text', end($bare), 'no allowance and no button');
}

function test_dashboard_v2_ai_question_two_lines()
{
	$words = str_repeat('Which of the two suppliers should take the order ', 4);
	$chip = pg_dashboard_v2_ai_question_chips(array(array('question' => $words, 'created_at' => 1)))[0];
	pg_assert_true(mb_strlen($chip['text']) > 100, 'two lines of words reach the chip');
	pg_assert_true(mb_strlen($chip['text']) <= PG_DASHBOARD_V2_AI_QUESTION_TEXT + 12, 'then it is cut');
}

/**
 * The facts the digest part is built from, a Pinegrap AI digest at 08:00
 * read by the person.
 */
function dashboard_v2_ai_digest_facts($overrides = array())
{
	return array_merge(array(
		'digest'       => array('on' => true, 'writer' => 'ai', 'hour' => 8, 'channel_id' => 4),
		'writer'       => 'Pinegrap AI',
		'admin'        => false,
		'settings_url' => 'settings.php#x',
		'avatar'       => '/pg/assets/images/pinegrap-ai.svg',
		'reads'        => true,
		'now_hour'     => 10,
		'today'        => null,
		'yesterday'    => null,
		'ask'          => null,
	), $overrides);
}

function dashboard_v2_ai_digest_written($id)
{
	return array('status' => 'answered', 'error' => '', 'message_id' => $id, 'message_url' => 'workspace.php?channel=4&message=' . $id,
		'rows' => array(array('text' => '3 orders wait', 'url' => 'view_order.php?id=7')));
}

function test_dashboard_v2_ai_digest_states()
{
	pg_assert_same(null, pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('digest' => array('on' => false)))), 'off: nothing for a member');
	$off = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('digest' => array('on' => false), 'admin' => true)));
	pg_assert_same('off', $off['state'], 'off: an administrator reads it');
	pg_assert_same('Daily digest is off.', $off['text'], 'the line');
	pg_assert_same('settings.php#x', $off['link']['url'], 'Turn it on opens the row');
	pg_assert_same(null, pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('reads' => false))), 'nothing for who does not read its channel');

	$today = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('today' => dashboard_v2_ai_digest_written(30), 'yesterday' => dashboard_v2_ai_digest_written(20))));
	pg_assert_same('today', $today['state'], 'written');
	pg_assert_same("Today's digest", $today['title'], 'the head line');
	pg_assert_same('08:00 · Pinegrap AI', $today['meta'], 'its hour and writer');
	pg_assert_same('view_order.php?id=7', $today['rows'][0]['url'], 'a line opens its record');
	pg_assert_same(null, $today['earlier'], 'no yesterday beside today');
	pg_assert_same('workspace.php?channel=4&message=30', $today['open']['url'], 'Open it: today\'s message');
	pg_assert_same('/pg/assets/images/pinegrap-ai.svg', $today['avatar'], 'Pinegrap AI\'s picture');
	pg_assert_true(!isset($today['ask']), 'the field does not ask its writer: no Ask about it');

	$early = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('now_hour' => 7, 'yesterday' => dashboard_v2_ai_digest_written(20))));
	pg_assert_same('Today\'s digest comes at 08:00.', $early['text'], 'before the hour');
	pg_assert_same('Yesterday', $early['earlier']['title'], 'yesterday\'s lines under it');
	pg_assert_same('workspace.php?channel=4&message=20', $early['open']['url'], 'Open it: yesterday\'s message');

	$writing = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('today' => array('status' => 'queued', 'error' => '', 'rows' => array(), 'message_id' => 0, 'message_url' => ''))));
	pg_assert_same('Today\'s digest is being written.', $writing['text'], 'past the hour, not yet written');
	pg_assert_true(!isset($writing['open']), 'nothing to open');

	$failed = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('today' => array('status' => 'failed', 'error' => 'No topic can be read.', 'rows' => array(), 'message_id' => 0, 'message_url' => ''))));
	pg_assert_same('failed', $failed['state'], 'failed');
	pg_assert_same('Today\'s digest could not be written.', $failed['text'], 'the sentence');
	pg_assert_same('No topic can be read.', $failed['reason'], 'and the reason');

	// Answered with no lines to show: Claude closed it with no_answer, or its
	// message was deleted. It is done, not being written.
	$empty = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('today' => array('status' => 'answered', 'error' => '', 'rows' => array(), 'message_id' => 0, 'message_url' => ''), 'yesterday' => dashboard_v2_ai_digest_written(20))));
	pg_assert_same('today', $empty['state'], 'answered without lines: done');
	pg_assert_same('Today\'s digest has no lines to show.', $empty['text'], 'said so, not "being written"');
	pg_assert_same(null, $empty['earlier'], 'no yesterday beside today');
	pg_assert_true(!isset($empty['open']), 'no message to open');

	// The writer is not ready (switched off, a licence lapsed): nothing is
	// queued, so the digest is never "being written".
	$unready = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('ready' => false, 'yesterday' => dashboard_v2_ai_digest_written(20))));
	pg_assert_same('Pinegrap AI is not ready, so no digest is written.', $unready['text'], 'not ready, said so');
	pg_assert_same('failed', $unready['state'], 'in the tone of a failure');
	pg_assert_same('Yesterday', $unready['earlier']['title'], 'yesterday\'s lines still shown');
	pg_assert_same('today', pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('ready' => false, 'today' => dashboard_v2_ai_digest_written(30))))['state'], 'a digest written before it stopped is shown');

	// A quiet day: the sheet had nothing, so nothing was asked; where the
	// lines stand, the card says so, with no yesterday beside it.
	$quiet = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('quiet' => true, 'yesterday' => dashboard_v2_ai_digest_written(20))));
	pg_assert_same('today', $quiet['state'], 'quiet: done for today');
	pg_assert_same('Nothing needs you today.', $quiet['text'], 'quiet, said so');
	pg_assert_same(null, $quiet['earlier'], 'no yesterday beside a quiet day');
	pg_assert_same('Nothing needs you today.', pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('quiet' => true, 'today' => array('status' => 'failed', 'error' => 'Nothing needs you today.', 'rows' => array(), 'message_id' => 0, 'message_url' => ''))))['text'], 'a request that found nothing as it started reads quiet, not failed');
	pg_assert_same('today', pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('quiet' => true, 'today' => dashboard_v2_ai_digest_written(30))))['state'], 'written lines win');

	$claude = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('digest' => array('on' => true, 'writer' => 'claude', 'hour' => 9, 'channel_id' => 4), 'writer' => 'Claude', 'avatar' => '/pg/claude.svg', 'avatar_kind' => 'mark')));
	pg_assert_same(array('/pg/claude.svg', 'mark'), array($claude['avatar'], $claude['avatar_kind']), 'Claude\'s mark');

	$keeper = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('avatar' => '/files/a.png', 'avatar_kind' => 'agent', 'keeper' => array('when' => '07:00', 'before' => false, 'avatar' => 'data:k'))));
	pg_assert_same(array('data:k', ''), array($keeper['avatar'], $keeper['avatar_kind']), 'the Site keeper\'s own, never cut');
}

function test_dashboard_v2_ai_digest_face()
{
	pg_assert_same(array('avatar' => PATH . SOFTWARE_DIRECTORY . '/assets/images/pinegrap-ai.svg', 'avatar_kind' => ''), pg_dashboard_v2_ai_digest_face('ai'), 'Pinegrap AI\'s moving picture, whole');
	pg_assert_same(array('avatar' => PATH . SOFTWARE_DIRECTORY . '/assets/images/agent-marks/claude-plain.svg', 'avatar_kind' => 'mark'), pg_dashboard_v2_ai_digest_face('claude'), 'Claude\'s mark, the plain cut at 2rem');
}

function test_dashboard_v2_ai_digest_ask()
{
	$data = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('today' => dashboard_v2_ai_digest_written(30), 'ask' => array('key' => 'ai'))));
	pg_assert_same('Ask about it', $data['ask']['label'], 'the button');
	pg_assert_same('ai', $data['ask']['key'], 'asking its writer');
	pg_assert_same('About today\'s digest:', $data['ask']['text'], 'the field starts the question with the digest\'s name');
	pg_assert_same(array('label', 'key', 'text'), array_keys($data['ask']), 'no channel and no note: the question goes into the person\'s talk');

	$early = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('now_hour' => 7, 'yesterday' => dashboard_v2_ai_digest_written(20), 'ask' => array('key' => 'ai'))));
	pg_assert_same('About yesterday\'s digest:', $early['ask']['text'], 'yesterday\'s lines: yesterday\'s digest');
}

function test_dashboard_v2_ai_rendered_digest()
{
	$digest = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('now_hour' => 7, 'yesterday' => dashboard_v2_ai_digest_written(20), 'ask' => array('key' => 'ai'))));
	$drawn = dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true, 'digest' => $digest,
		'talk' => dashboard_v2_ai_talk_part()))));

	if ($drawn === null) {
		return;
	}

	$classes = dashboard_v2_ai_classes($drawn);
	pg_assert_same(array('pg-dash-ai-chat', 'pg-dash-ai-picture', 'pg-dash-ai-bubble', 'pg-dash-rows-title', 'pg-dash-ai-digest-meta', 'pg-dash-ai-digest-state', 'pg-dash-rows-title pg-dash-ai-digest-earlier', 'pg-dash-ai-summary'),
		array_slice($classes, 0, 8), 'the digest first, Pinegrap AI\'s picture beside it');

	foreach (array('mark' => 'pg-dash-ai-picture', 'agent' => 'pg-dash-ai-picture ws-hexagon-cut') as $kind => $class) {
		$other = array('avatar' => '/pg/x.svg', 'avatar_kind' => $kind) + $digest;
		$drawn = dashboard_v2_ai_classes(dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true, 'digest' => $other)))));
		pg_assert_same($class, $drawn[1], $kind . ': a mark as it is, an agent\'s own picture cut');
	}

	pg_assert_same(0, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_assistant.js') . file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_dash.src.css'), 'pg-dash-ai-avatar'), 'no gradient circle');
	pg_assert_true(in_array('pg-dash-rows-title pg-dash-ai-digest-earlier', $classes, true), 'Yesterday');
	pg_assert_same(2, count(array_keys($classes, 'pg-dash-btn-sm', true)), 'Ask about it and Open it, quiet');

	$off = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('digest' => array('on' => false), 'admin' => true)));
	$classes = dashboard_v2_ai_classes(dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true, 'digest' => $off)))));
	pg_assert_same(array('pg-dash-ai-digest-off', 'pg-dash-ai-digest-state', 'pg-dash-btn-sm'), array_slice($classes, 0, 3), 'off: the line and Turn it on');
}

function test_dashboard_v2_ai_talk_data()
{
	$none = dashboard_v2_ai_talk_part();
	pg_assert_same('ai', $none['assistant'], 'the assistant the panel opens on');
	pg_assert_same(null, $none['last'], 'no talk yet: no line');
	pg_assert_same('', $none['open'], 'and no Open the talk');

	$answer = dashboard_v2_ai_talk_part(dashboard_v2_ai_talk_line('<p>This week has <strong>1,284</strong> visits &amp; 12 orders.</p>'));
	pg_assert_same('Pinegrap AI · 15:24 · This week has 1,284 visits & 12 orders.', $answer['last'], 'who, when and the words, without markup');
	pg_assert_same('Open the talk', $answer['open'], 'Open the talk under it');

	$mine = dashboard_v2_ai_talk_part(dashboard_v2_ai_talk_line('<p>How did the week go?</p>', true, 'Yesterday'));
	pg_assert_same('You · Yesterday · How did the week go?', $mine['last'], 'the person\'s own line, an older time');

	$long = dashboard_v2_ai_talk_part(dashboard_v2_ai_talk_line('<p>' . str_repeat('visits rose ', 20) . '</p>'));
	$words = explode(' · ', $long['last'], 3)[2];
	pg_assert_true(mb_strlen($words) <= PG_DASHBOARD_V2_AI_TALK_LINE, 'the words cut to 80 characters');
	pg_assert_same(80, PG_DASHBOARD_V2_AI_TALK_LINE, 'eighty');
	pg_assert_same('…', mb_substr($words, -1), 'and says so');
}

function test_dashboard_v2_ai_talk_plain()
{
	pg_assert_same('One two three', pg_dashboard_v2_ai_talk_plain("<p>One</p><ul><li>two</li><li>three</li></ul>"), 'blocks part words');
	pg_assert_same('a < b "c"', pg_dashboard_v2_ai_talk_plain('a &lt; b &quot;c&quot;'), 'marks read back');
	pg_assert_same('', pg_dashboard_v2_ai_talk_plain(''), 'nothing');
}

function test_dashboard_v2_ai_talk_gate()
{
	$body = pg_test_function_source('pg_dashboard_v2_ai_talk');

	pg_assert_contains('ws_talk_ready()', $body, 'not before the talk\'s schema step');
	pg_assert_contains('ws_talk_open_refusal(true, $one[\'key\'], !empty($viewer[\'member\']), ws_user_may_use_assistants((int) $viewer[\'id\']), ws_talk_assistant_on($one[\'key\']))', $body, 'the talk\'s own gate: of the team, May use assistants, switched on');
	// The column opens on the assistant chosen in its picker this session
	// (assistant_talk_open); the field asks that one, or its line lands in
	// a talk the column does not show.
	pg_assert_contains('pg_assistant_panel_pick($ones, pg_assistant_panel_chosen())', $body, 'the assistant the column opens on');
	pg_assert_contains('ws_talk_last_line($viewer, $talk)', $body, 'the newest line read through the talk module');

	$card = pg_test_function_source('pg_dashboard_v2_card_ai');
	pg_assert_contains('$talk = pg_dashboard_v2_ai_talk($viewer);', $card, 'the card reads its field with its own load');
	pg_assert_same(false, strpos($card, 'pg_dashboard_v2_ai_chat'), 'the channel chat is gone from the card');
}

function test_dashboard_v2_ai_talk_rendered()
{
	$drawn = dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true,
		'talk' => dashboard_v2_ai_talk_part(dashboard_v2_ai_talk_line('<p>This week has 1,284 visits.</p>'))))));

	if ($drawn === null) {
		return;
	}

	$classes = dashboard_v2_ai_classes($drawn);
	$from = array_search('pg-dash-ai-last-line', $classes, true);
	pg_assert_same(array('pg-dash-ai-last-line', 'pg-dash-ai-last', 'bi bi-chat-left-text', 'pg-dash-ai-last-text', 'pg-dash-ai-open-talk'), array_slice($classes, $from), 'under the box the newest line and Open the talk');
	pg_assert_same('Pinegrap AI · 15:24 · This week has 1,284 visits.', $drawn[$from + 3][2], 'the line');
	pg_assert_same('Open the talk', $drawn[$from + 4][2], 'the link');

	$empty = dashboard_v2_ai_classes(dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true, 'talk' => dashboard_v2_ai_talk_part())))));
	pg_assert_true(in_array('pg-dash-ai-box', $empty, true), 'no talk yet: the box');
	pg_assert_true(!in_array('pg-dash-ai-last', $empty, true) && !in_array('pg-dash-ai-open-talk', $empty, true), 'and neither line nor link');

	$off = dashboard_v2_ai_render_node(pg_dashboard_v2_ai_switched_off(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true))), 'Off.'));
	pg_assert_same(array(array('p', 'pg-dash-card-empty', 'Nothing is waiting for you.'), array('p', 'pg-dash-card-note', 'Off.')), $off, 'switched off for the person: the note, no box');
}

function test_dashboard_v2_ai_box_script()
{
	$box = json_encode(dashboard_v2_ai_box());
	$only = json_encode(dashboard_v2_ai_box(false));
	$got = dashboard_v2_ai_talk_node('var b = window.pgDash.assistantBox, box = ' . $box . ', only = ' . $only . ', ones = box.job.ones;' . <<<'JS'

var say = function (x) { return [x.placeholder, x.off, x.mark]; };
process.stdout.write(JSON.stringify({
	chosen: [b.chosen(ones, 'agent:9'), b.chosen(ones, 'agent:77'), b.chosen(ones, 'claude'), b.chosen(ones, ''), b.chosen([{key: 'claude', off: true}], ''), b.chosen([], '')],
	ask: say(b.state(box, 'ask', 'ai')), job: say(b.state(box, 'job', 'agent:9')), none: say(b.state(box, 'job', 'model:7')), off: say(b.state(box, 'job', 'claude')), only: say(b.state(only, 'ask', '')),
	about: [b.about('About today:', ''), b.about('About today:', '  which order is late? '), b.about('About today:', 'About today: why'), b.about('', 'typed'), b.about('', '')],
	posts: [b.request('ask', box.ask.ones[0], 'Hi'), b.request('job', ones[2], 'Count')]
}));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('agent:9', 'ai', 'ai', 'ai', 'claude', ''), $got['chosen'], 'the kept one; one that is gone or cannot take a job falls to the first that can');
	pg_assert_same(array('Ask the assistant', false, ''), $got['ask'], 'asking');
	pg_assert_same(array('What should be done?', false, '#stock'), $got['job'], 'giving a job');
	pg_assert_same(array('What should be done?', true, ''), $got['none'], 'no channel: Send is off');
	pg_assert_same(true, $got['off'][1], 'nor to one that cannot take it');
	pg_assert_same(true, $got['only'][1], 'nobody can be asked');
	pg_assert_same(array('About today: ', 'About today: which order is late?', 'About today: why', 'typed', ''), $got['about'], 'Ask about it starts the question and keeps the words already typed');
	pg_assert_same(array(
		array('action' => 'assistant_talk_send', 'assistant' => 'ai', 'body' => 'Hi', 'place' => 'dashboard'),
		array('action' => 'ws_send', 'channel_id' => 5, 'job_for' => 'agent:9', 'body' => 'Count'),
	), $got['posts'], 'what Send posts');
}

function test_dashboard_v2_ai_talk_asks_into_the_talk()
{
	$card = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_assistant.js');

	pg_assert_contains('{action: "assistant_talk_send", assistant: one.key, body: text, place: "dashboard"}', $card, 'Send writes into the talk with the place dashboard');
	pg_assert_contains('openTalk(input, true, one.key);', $card, 'then opens the column on it, read again');
	pg_assert_same(0, preg_match('/pgAskTalk|ws_sync|setTimeout|setInterval/', $card), 'the card draws no talk of its own and polls nothing');

	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js');
	pg_assert_contains('window.pgAssistantPanel = {', $panel, 'the column opens from another part of the screen');

	pg_assert_same('dashboard', pg_assistant_panel_place('dashboard'), 'the card\'s place');
	pg_assert_same('panel', pg_assistant_panel_place('studio'), 'any other: the panel');
	pg_assert_same('panel', pg_assistant_panel_place(null), 'none: the panel');
	pg_assert_contains("pg_assistant_panel_place(\$request['place'] ?? '')", pg_test_function_source('pg_assistant_talk_send'), 'the send action takes it');
}

function test_dashboard_v2_ai_talk_data_file_line()
{
	// A file sent with no words: its name stands for them.
	$file = dashboard_v2_ai_talk_line('', true);
	$file['file'] = array('name' => 'price-list.pdf', 'url' => 'get_file.php?f=1');
	pg_assert_same('You · 15:24 · price-list.pdf', dashboard_v2_ai_talk_part($file)['last'], 'the file\'s name, not a line of who and when alone');

	// Words beside the file are the line, as before.
	$both = dashboard_v2_ai_talk_line('<p>Read this</p>', true);
	$both['file'] = array('name' => 'price-list.pdf', 'url' => 'get_file.php?f=1');
	pg_assert_same('You · 15:24 · Read this', dashboard_v2_ai_talk_part($both)['last'], 'the words first');
}

function test_dashboard_v2_ai_talk_opens_the_asked_talk()
{
	$card = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_assistant.js');
	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js');

	// The column opens on the talk the field wrote into, even when its
	// picker chose the other assistant after the card was drawn.
	pg_assert_contains('panel.open(from, fresh, assistant);', $card, 'the card names its assistant');
	pg_assert_contains('openTalk(input, true, one.key);', $card, 'after Send');
	pg_assert_contains('openTalk(open, false, talk.assistant);', $card, 'and Open the talk');
	pg_assert_contains('open: function (from, fresh, key) {', $panel, 'the column takes it');
	pg_assert_contains('var other = !!key && (key !== ((state === "loading") ? chosen : drawn));', $panel, 'another talk than the drawn one, or the one being read, is read afresh');
}
