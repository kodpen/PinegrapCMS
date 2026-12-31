<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the write of an applied change has to say beside the change (the
 * warnings of ws_change_apply()) is shown to the person who pressed: by
 * changeApplied() of assets/js/workspace.js in a channel, on a task and on
 * the work card of an assistant's job, on the card itself in the Assistant.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');

function test_workspace_change_applied_said_dialog()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$script = '';

	foreach (array('planItemSaved', 'changeApplied') as $name) {
		$start = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($start !== false, $name . '() is there');

		if ($start === false) {
			return;
		}

		$script .= substr($source, $start, strpos($source, "\n    }\n", $start) - $start + 7);
	}

	if (!function_exists('exec')) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgt');
	file_put_contents($file, <<<'JS'
var small = require(process.argv[2]);
var document = small.document;
var out = [];
function t(key) { return key; }
function el(tag, name, text) { var node = small.document.createElement(tag); node.className = name || ''; if (text) { node.textContent = text; } return node; }
function toast() { out.push(['toast'].concat([].slice.call(arguments))); }
function ask(message, ok, danger, details, options) {
    out.push(['ask', message, options.info, details.querySelectorAll('li').map(function (line) {
        var link = line.querySelector('a');

        return line.textContent + (link ? ' => ' + link.href : '');
    })]);
}
JS
		. $script . <<<'JS'

var bookings = { text: 'B', label: 'Open', url: '/b' };
changeApplied({ warnings: [] }, 'Done');
changeApplied({ warnings: ['One', '<b>Two</b>'] }, 'Done');
changeApplied({ warnings: ['B'], bookings: bookings }, 'Done');
changeApplied({ warnings: ['One', 'B'], bookings: bookings }, 'Done');
changeApplied({ warnings: [] }, '');
changeApplied({ warnings: ['One'] }, '');
changeApplied(null, 'Done');
console.log(JSON.stringify(out));
JS
	);
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(__DIR__ . '/helpers/small_document.js') . ' 2>&1', $lines, $code);
	unlink($file);

	if ($code === 127) {
		return;
	}

	pg_assert_same(array(
		array('toast', 'Done', 'success'),
		array('ask', 'Done', true, array('One', '<b>Two</b>')),
		array('toast', 'B', 'warning', array('href' => '/b', 'label' => 'Open', 'delay' => 20000)),
		array('ask', 'Done', true, array('One', 'B Open => /b')),
		array('ask', 'change_done', true, array('One')),
		array('toast', 'Done', 'success'),
	), json_decode(implode("\n", $lines), true), implode("\n", $lines));
}

// Every door of the Workspace that applies one card says it the same way.
function test_workspace_change_applied_said_doors()
{
	$read = function ($name) {
		return pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $name . '.js');
	};
	$channel = $read('workspace');
	$press = substr($channel, (int) strpos($channel, "api('ws_ai_change_apply'"), 600);

	pg_assert_contains("changeApplied(answer, change.agent ? t('mcp_agent_sent') : (self.applied || t('change_done')));", $press, 'a channel and a discussion; a holder\'s own word in its place');
	pg_assert_same(2, substr_count($channel, 'changeApplied: changeApplied'), 'lent to the parts drawn beside it');
	pg_assert_contains("applied: h.t('dg_change_done')", $read('workspace_task_delegate'), 'a task says its own word');
	pg_assert_same(2, substr_count($read('workspace_assist'), 'h.changeApplied(answer, \'\')'), 'a job\'s work card and its difference drawer');
}

function test_workspace_change_applied_said_talk_card()
{
	$card = array('id' => 4, 'chosen' => array('Chosen'), 'found' => array('lines' => array('Found')), 'ways_in' => array('pieces' => array(array('text' => 'Ways', 'url' => '', 'list' => false))));
	$said = function ($card, $answer) {
		return ws_talk_card_said($card, $answer)['said'] ?? null;
	};

	pg_assert_same(array(array('text' => 'One'), array('text' => 'Two')), $said($card, array('warnings' => array('One', 'Found', 'Chosen', 'Ways', 'Two', 'One'))), 'what the card says already is not said twice');
	pg_assert_same(array(array('text' => 'One'), array('text' => 'B', 'label' => 'Open', 'url' => '/b')), $said(array('id' => 4), array('warnings' => array('One', 'B'), 'bookings' => array('text' => 'B', 'label' => 'Open', 'url' => '/b'))), 'the bookings keep their link');
	pg_assert_same(null, $said($card, array('warnings' => array())));
	pg_assert_same(null, $said($card, array()));

	pg_assert_contains('ws_talk_card_said(', pg_test_function_source('ws_talk_decide'));
	pg_assert_contains('ws_talk_card_said(', pg_test_function_source('ws_talk_decide_all'), 'Apply all says it on each card');
}

// The sentences go to who pressed when the change is written in their name.
function test_workspace_change_applied_said_own_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders.php');
	$done = array('ok' => true, 'warnings' => array('One', 'B'), 'bookings' => array('text' => 'B', 'label' => 'Open', 'url' => '/b'));

	pg_assert_same($done, ws_assist_decided_said($done, 7, 7), 'in their own name');
	pg_assert_same(array_merge($done, array('warnings' => array('B'))), ws_assist_decided_said($done, 7, 8));
	pg_assert_same(array('ok' => true, 'warnings' => array(), 'bookings' => null), ws_assist_decided_said(array('ok' => true, 'warnings' => array('One'), 'bookings' => null), 7, 8));
	pg_assert_same(array('ok' => false, 'error' => 'No'), ws_assist_decided_said(array('ok' => false, 'error' => 'No'), 7, 8), 'a refusal as it is');

	pg_assert_contains("ws_assist_decided_said(\$done[(int) \$id], (int) \$job['actor_id'], (int) \$viewer['id'])", pg_test_function_source('ws_assist_decide_count'));
}
