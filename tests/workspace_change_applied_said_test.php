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
	pg_assert_same(2, substr_count($read('workspace_assist'), 'appliedSaid(shown.h, answer)') + substr_count($read('workspace_assist'), 'appliedSaid(h, answer);'), 'a job\'s work card and its difference drawer');
}

// On a phone a long address in a sentence stays inside the channel's card, as
// it does in the job's row and on the Assistant's card (their sheet wraps it).
function test_workspace_change_applied_said_long_words_wrap()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($source, 'besideNode: function (card, lines) {');
	pg_assert_true($start !== false);
	pg_assert_contains("el('ul', 'pg-text-meta text-break ", substr($source, $start, 300));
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

// A change written for another person than who approved it is answered by the
// approver's own right on every road (change_said.php, its own test).
function test_workspace_change_applied_said_own_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders.php');
	$refused = array('ok' => false, 'error' => 'No');
	$waiting = array('ok' => true, 'waiting' => true);

	pg_assert_same($refused, ws_change_said_answer(array('id' => 8, 'role' => 3), $refused, array('snapshot' => '')), 'a refusal as it is');
	pg_assert_same($waiting, ws_change_said_answer(array('id' => 8, 'role' => 3), $waiting, array('snapshot' => '')), 'an approval that waits for others too');

	// Every approval is written there, so each road answers with it.
	pg_assert_contains('$out[(int) $id] = ws_change_said_answer(', pg_test_function_source('ws_assist_decide_apply'));
	pg_assert_contains("\$result = ws_change_apply(\$viewer, (int) \$change['id']);", pg_test_function_source('ws_api_changes_apply'), 'the API writes by the same function');

	$words = ws_assist_card_js_strings();
	pg_assert_same(ws_change_said_line(7, true), $words['assist_decided_for'], 'the screen knows the line');
	pg_assert_same(ws_change_said_line(0, true), $words['assist_decided_none'], 'and the one that names nobody');
}

// The person the job runs for reads the sentences whole in the job's row,
// the others by their own right.
function test_workspace_change_applied_said_job_row()
{
	pg_assert_same('', ws_assist_card_said_html(array()));
	pg_assert_same('<ul class="pg-text-meta mb-0"><li>A &lt;b&gt;</li><li>B <a href="/x?a=1&amp;b=2">Open</a></li></ul>',
		ws_assist_card_said_html(array(array('text' => 'A <b>'), array('text' => 'B', 'label' => 'Open', 'url' => '/x?a=1&b=2'))));

	pg_assert_same(array(), ws_assist_decided_kept(array('id' => 8), array()));
	$line = array('text' => ws_change_said_line(7, true));
	pg_assert_same(array($line), ws_change_said_general(array(array('text' => 'Order #1042'), $line)), 'a row closed to the reader');
	pg_assert_contains("empty(\$row['closed']) ? \$said[(int) \$row['change']] : ws_change_said_general(", pg_test_function_source('ws_assist_cards_map'));

	$row = array('id' => 5, 'status' => 'applied', 'assist_job_id' => 4, 'snapshot' => json_encode(array('said_for' => 7, 'said' => array(
		array('text' => 'Chosen', 'shown' => true), array('text' => 'Loose')))));
	pg_assert_same(array('Chosen', 'Loose'), array_column(ws_change_said_card(array('id' => 7), $row, array(), true), 'text'), 'whole in the row');
	pg_assert_same(array('Loose'), array_column(ws_change_said_card(array('id' => 7), $row), 'text'), 'a card says what was chosen itself');
	pg_assert_same(array(ws_change_said_line(7, true)), array_column(ws_change_said_card(array('id' => 8), $row, array(), true), 'text'), 'nothing of no kind to another');
}
