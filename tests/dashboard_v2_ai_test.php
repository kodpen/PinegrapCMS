<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Assistant card
 * (includes/dashboard/v2/cards/ai.php): chip texts and order, where a
 * proposal opens, a change's name, the card when Claude is not connected,
 * the field "Ask the assistant", the talk's newest line under it and the
 * job box.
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

function test_dashboard_v2_ai_offline()
{
	$all = pg_dashboard_v2_ai_offline(true, true);
	pg_assert_same(false, $all['connected'], 'not connected');
	pg_assert_same(array('settings_workspace_assistants.php#pgset-ws-claude', 'api_settings.php'), array_column($all['buttons'], 'url'), 'both buttons');
	pg_assert_same('', $all['ask'], 'no line for somebody who connects it');

	$manager = pg_dashboard_v2_ai_offline(false, true);
	pg_assert_same(array('api_settings.php'), array_column($manager['buttons'], 'url'), 'Connections only');

	$member = pg_dashboard_v2_ai_offline(false, false);
	pg_assert_same(array(), $member['buttons'], 'no buttons');
	pg_assert_true($member['ask'] !== '', 'who connects it');
	pg_assert_true($member['note'] !== '', 'the MCP note for everyone');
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
		'chips'        => array(),
		'questions'    => array(),
		'talk'         => null,
		'agent_active' => false,
		'digest'       => null,
		'job_channel'  => array('id' => 3, 'name' => 'general'),
		'tag'          => '<@app:6>',
	), $overrides);
}

/**
 * The field "Ask the assistant" asking Pinegrap AI, with the talk's newest
 * line or none.
 */
function dashboard_v2_ai_talk_part($last = null)
{
	return pg_dashboard_v2_ai_talk_data(array('key' => 'ai', 'name' => 'Pinegrap AI'), $last, 4000);
}

function dashboard_v2_ai_talk_line($html, $mine = false, $time = '15:24')
{
	return array('id' => 9, 'mine' => $mine, 'quiet' => false, 'html' => $html, 'time' => $time, 'day' => '2026-12-15', 'day_label' => 'Today', 'place' => 'Dashboard');
}

/**
 * Every filled (main) button in a card's data.
 */
function dashboard_v2_ai_main_buttons($data)
{
	$main = 0;

	foreach ((array) ($data['buttons'] ?? array()) as $button) {
		$main += !empty($button['main']) ? 1 : 0;
	}

	foreach (array('notice', 'agent') as $part) {
		if (!empty($data[$part]['button']['main'])) {
			$main++;
		}
	}

	return $main;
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

function test_dashboard_v2_ai_off_with_an_assistant()
{
	$data = pg_dashboard_v2_ai_off_data(true, true, dashboard_v2_ai_parts(array('talk' => dashboard_v2_ai_talk_part(), 'agent_active' => true)));

	pg_assert_same(false, $data['connected'], 'not connected');
	pg_assert_same('Claude · not connected', $data['chip']['text'], 'the head chip names Claude');
	pg_assert_true(!isset($data['title']), 'no pitch title');
	pg_assert_same('Claude is not connected', $data['notice']['title'], 'one notice');
	pg_assert_same('ai', $data['talk']['assistant'], 'the field is drawn');
	pg_assert_true(!array_key_exists('job', $data) && !array_key_exists('no_job', $data), 'no job box');
	pg_assert_true(!array_key_exists('digest', $data), 'no digest');
	pg_assert_true(!array_key_exists('agent', $data), 'an active agent: no agent note');
}

function test_dashboard_v2_ai_off_with_nothing()
{
	$pitch = pg_dashboard_v2_ai_offline(true, true);
	$data = pg_dashboard_v2_ai_off_data(true, true, dashboard_v2_ai_parts());

	foreach (array('title', 'text', 'ask', 'buttons', 'note') as $key) {
		pg_assert_same($pitch[$key], $data[$key], 'the pitch as today: ' . $key);
	}
	pg_assert_true(!isset($data['notice']), 'no notice beside the pitch');
	pg_assert_true(!isset($data['talk']), 'no field without a talk to ask into');
	pg_assert_same('Workspace agents', $data['agent']['title'], 'then the agent note');

	$agent = pg_dashboard_v2_ai_off_data(true, true, dashboard_v2_ai_parts(array('agent_active' => true)));
	pg_assert_true(!isset($agent['agent']), 'no note while an agent is active');
	pg_assert_same($pitch['title'], $agent['title'], 'the pitch still');
}

function test_dashboard_v2_ai_off_with_chips()
{
	$question = pg_dashboard_v2_ai_question_chips(array(array('question' => 'Which one?', 'asker' => array('name' => 'Architect'), 'url' => 'agent_question.php?id=1', 'created_at' => 5)));
	$change = array(pg_dashboard_v2_ai_chip('change', 'H1', 'workspace.php?channel=1&message=2', 9));

	$asked = pg_dashboard_v2_ai_off_data(false, false, dashboard_v2_ai_parts(array('questions' => $question)));
	pg_assert_same('Claude is not connected', $asked['notice']['title'], 'a question: the notice');
	pg_assert_same(1, count($asked['questions']['chips']), 'the question under it');
	pg_assert_true(!isset($asked['title']), 'no pitch');
	pg_assert_true(!isset($asked['talk']), 'no field without a talk to ask into');

	$proposed = pg_dashboard_v2_ai_off_data(false, false, dashboard_v2_ai_parts(array('chips' => $change)));
	pg_assert_same(1, count($proposed['proposals']['chips']), 'a proposal under the notice');
	pg_assert_same('', $proposed['proposals']['none'], 'no "nothing waiting" line while Claude is off');
}

function test_dashboard_v2_ai_on_as_today()
{
	$data = pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true, 'talk' => dashboard_v2_ai_talk_part())));

	pg_assert_same(array('connected', 'chip', 'proposals', 'questions', 'digest', 'job', 'no_job', 'talk'), array_keys($data), 'the data: the field in the chat\'s place');
	pg_assert_same(true, $data['connected'], 'connected');
	pg_assert_same('Claude · connected', $data['chip']['text'], 'the chip');
	pg_assert_true($data['proposals']['none'] !== '', 'nothing waiting is said while Claude is ready');
	pg_assert_same(3, $data['job']['channel_id'], 'the job box');
	pg_assert_same('<@app:6>', $data['job']['tag'], 'Claude\'s tag');

	$none = pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('job_channel' => null)));
	pg_assert_same(null, $none['job'], 'no channel: no box');
	pg_assert_true($none['no_job'] !== '', 'the line saying why');
	pg_assert_same('Workspace agents', $none['agent']['title'], 'no agent: the note, Claude ready too');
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

function test_dashboard_v2_ai_notice()
{
	$settings = pg_dashboard_v2_ai_notice(true);
	pg_assert_same('Connect Claude', $settings['button']['label'], 'Connect Claude for who may open the settings');
	pg_assert_same('', $settings['ask'], 'no line beside it');

	$member = pg_dashboard_v2_ai_notice(false);
	pg_assert_same(null, $member['button'], 'no button');
	pg_assert_true($member['ask'] !== '', 'the administrator line');
}

function test_dashboard_v2_ai_one_filled_button()
{
	foreach (array(true, false) as $settings) {
		foreach (array(true, false) as $manager) {
			foreach (array(array(), array('talk' => dashboard_v2_ai_talk_part())) as $parts) {
				$data = pg_dashboard_v2_ai_off_data($settings, $manager, dashboard_v2_ai_parts($parts));
				pg_assert_true(dashboard_v2_ai_main_buttons($data) <= 1, 'at most one filled button');
			}
		}
	}

	foreach (array(pg_dashboard_v2_ai_notice(true), pg_dashboard_v2_ai_agent_note(true)) as $part) {
		pg_assert_same(false, $part['button']['main'], 'the notice\'s and the note\'s buttons are quiet');
	}
}

function test_dashboard_v2_ai_short_lines()
{
	foreach (array(true, false) as $settings) {
		$notice = pg_dashboard_v2_ai_notice($settings);
		$note = pg_dashboard_v2_ai_agent_note($settings);
		$lines = array_merge(array($notice['title'], $notice['text'], $notice['ask'], $note['title'], $note['ask']), $note['lines']);

		foreach (array($notice['button'], $note['button']) as $button) {
			if ($button) {
				$lines[] = $button['label'];
			}
		}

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
Node.prototype.removeChild = function (c) { this.children.splice(this.children.indexOf(c), 1); };
Node.prototype.setAttribute = function (k, v) { this.attrs[k] = String(v); };
Node.prototype.addEventListener = function () {};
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

function test_dashboard_v2_ai_rendered_off()
{
	$question = pg_dashboard_v2_ai_question_chips(array(array('question' => 'Which one?', 'url' => 'agent_question.php?id=1', 'created_at' => 5)));
	$drawn = dashboard_v2_ai_render_node(pg_dashboard_v2_ai_off_data(true, true, dashboard_v2_ai_parts(array('talk' => dashboard_v2_ai_talk_part(), 'questions' => $question))));

	if ($drawn === null) {
		return;
	}

	$classes = dashboard_v2_ai_classes($drawn);
	$at = function ($class) use ($classes) {
		$index = array_search($class, $classes, true);
		return ($index === false) ? -1 : $index;
	};

	pg_assert_same(1, count(array_keys($classes, 'pg-dash-ai-notice', true)), 'one notice');
	pg_assert_same(-1, $at('pg-dash-ai-off-title'), 'no pitch title');
	pg_assert_same(-1, $at('pg-dash-ai-job'), 'no job box');
	pg_assert_same(-1, $at('pg-dash-ai-summary'), 'no summary');
	pg_assert_true($at('pg-dash-ai-job pg-dash-ai-ask') > 0, 'the field is drawn');
	pg_assert_true(($at('pg-dash-ai-notice') < $at('pg-dash-ai-chips')) && ($at('pg-dash-ai-chips') < $at('pg-dash-ai-talk')) && ($at('pg-dash-ai-talk') < $at('pg-dash-ai-agents')), 'notice, question, field, agent note');
	pg_assert_same(0, count(array_keys($classes, 'pg-dash-btn pg-dash-btn-main', true)), 'no filled button beside the field\'s send');
	pg_assert_same(2, count(array_keys($classes, 'pg-dash-btn-sm', true)), 'the notice\'s and the note\'s buttons are quiet and small');
}

function test_dashboard_v2_ai_rendered_pitch()
{
	$drawn = dashboard_v2_ai_render_node(pg_dashboard_v2_ai_off_data(false, false, dashboard_v2_ai_parts()));

	if ($drawn === null) {
		return;
	}

	$classes = dashboard_v2_ai_classes($drawn);
	pg_assert_true(in_array('pg-dash-ai-off-title', $classes, true), 'the pitch');
	pg_assert_true(!in_array('pg-dash-ai-notice', $classes, true), 'no notice');
	pg_assert_true(!in_array('pg-dash-ai-talk', $classes, true) && !in_array('pg-dash-card-empty', $classes, true), 'nothing else');
	pg_assert_true(array_search('pg-dash-ai-off', $classes, true) < array_search('pg-dash-ai-agents', $classes, true), 'the agent note last');
	pg_assert_true(!in_array('pg-dash-btn-sm', $classes, true), 'no button: the administrator line');
}

function test_dashboard_v2_ai_rendered_on()
{
	$data = pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true, 'talk' => dashboard_v2_ai_talk_part())));
	$drawn = dashboard_v2_ai_render_node($data);

	if ($drawn === null) {
		return;
	}

	pg_assert_same(array('pg-dash-card-empty', 'pg-dash-ai-job', 'visually-hidden', 'pg-input pg-dash-ai-input', 'pg-icon-button pg-icon-button-fill pg-dash-ai-send', 'bi bi-arrow-right', 'pg-dash-card-note pg-dash-ai-status', 'pg-dash-ai-talk'),
		array_slice(dashboard_v2_ai_classes($drawn), 0, 8), 'none waiting in one line without a heading, job box, the field');
	pg_assert_true(!in_array('pg-dash-ai-agents', dashboard_v2_ai_classes($drawn), true), 'no note with an active agent');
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

function test_dashboard_v2_ai_off_with_a_digest()
{
	$digest = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('today' => dashboard_v2_ai_digest_written(30))));
	$data = pg_dashboard_v2_ai_off_data(true, true, dashboard_v2_ai_parts(array('digest' => $digest)));
	pg_assert_same('Claude is not connected', $data['notice']['title'], 'a written digest: the notice, not the pitch');
	pg_assert_same('No jobs for Claude until it is connected.', $data['notice']['text'], 'the notice does not say there is no digest');
	pg_assert_same('today', $data['digest']['state'], 'the digest on the card');

	$off = pg_dashboard_v2_ai_digest_data(dashboard_v2_ai_digest_facts(array('digest' => array('on' => false), 'admin' => true)));
	$pitch = pg_dashboard_v2_ai_off_data(true, true, dashboard_v2_ai_parts(array('digest' => $off)));
	pg_assert_true(isset($pitch['title']) && !isset($pitch['notice']), 'off: the pitch still');
	pg_assert_same('off', $pitch['digest']['state'], 'with the line for the administrator');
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
	pg_assert_same('Ask the assistant', $none['label'], 'the field');
	pg_assert_same(4000, $none['max'], 'the talk\'s line limit');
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
	pg_assert_contains('ws_talk_open_refusal(true, $key, !empty($viewer[\'member\']), ws_user_may_use_assistants((int) $viewer[\'id\']), ws_talk_assistant_on($key))', $body, 'the talk\'s own gate: of the team, May use assistants, switched on');
	// The column opens on the assistant chosen in its picker this session
	// (assistant_talk_open); the field asks that one, or its line lands in
	// a talk the column does not show.
	pg_assert_contains('pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), pg_assistant_panel_chosen())', $body, 'the assistant the column opens on');
	pg_assert_contains('ws_talk_last_line($viewer, $talk)', $body, 'the newest line read through the talk module');

	$card = pg_test_function_source('pg_dashboard_v2_card_ai');
	pg_assert_contains("'talk'         => pg_dashboard_v2_ai_talk(\$viewer)", $card, 'the card reads its field with its own load');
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
	$from = array_search('pg-dash-ai-talk', $classes, true);
	pg_assert_same(array('pg-dash-ai-talk', 'pg-dash-ai-job pg-dash-ai-ask', 'visually-hidden', 'pg-input pg-dash-ai-input', 'pg-icon-button pg-icon-button-fill pg-dash-ai-send', 'bi bi-arrow-up',
		'pg-dash-ai-last', 'bi bi-chat-left-text', 'pg-dash-ai-last-text', 'pg-dash-ai-open-talk'), array_slice($classes, $from), 'the field, the newest line, Open the talk; the waiting note hidden');
	pg_assert_same('Pinegrap AI · 15:24 · This week has 1,284 visits.', $drawn[$from + 8][2], 'the line');
	pg_assert_same('Open the talk', $drawn[$from + 9][2], 'the link');

	$empty = dashboard_v2_ai_classes(dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true, 'talk' => dashboard_v2_ai_talk_part())))));
	pg_assert_true(in_array('pg-dash-ai-job pg-dash-ai-ask', $empty, true), 'no talk yet: the field');
	pg_assert_true(!in_array('pg-dash-ai-last', $empty, true) && !in_array('pg-dash-ai-open-talk', $empty, true), 'and neither line nor link');

	$off = dashboard_v2_ai_classes(dashboard_v2_ai_render_node(pg_dashboard_v2_ai_on_data(dashboard_v2_ai_parts(array('agent_active' => true)))));
	pg_assert_true(!in_array('pg-dash-ai-talk', $off, true), 'no field where the talk may not be opened');
}

function test_dashboard_v2_ai_talk_asks_into_the_talk()
{
	$card = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_assistant.js');

	pg_assert_contains('{action: "assistant_talk_send", assistant: part.assistant, body: text, place: "dashboard"}', $card, 'Send writes into the talk with the place dashboard');
	pg_assert_contains('openTalk(input, true, part.assistant);', $card, 'then opens the column on it, read again');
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
	pg_assert_contains('openTalk(input, true, part.assistant);', $card, 'after Send');
	pg_assert_contains('openTalk(open, false, part.assistant);', $card, 'and Open the talk');
	pg_assert_contains('open: function (from, fresh, key) {', $panel, 'the column takes it');
	pg_assert_contains('var other = !!key && (key !== ((state === "loading") ? chosen : drawn));', $panel, 'another talk than the drawn one, or the one being read, is read afresh');
}
