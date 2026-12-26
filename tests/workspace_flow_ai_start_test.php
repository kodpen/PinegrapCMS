<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Flows gallery's card that opens the assistant
 * (ws_flow_ai_start(), includes/workspace/flow_draft.php; aiStartCard(),
 * assets/js/workspace_flow.js): who may press it and the sentence of whoever
 * may not, the examples it offers and that a flow can be drawn for each,
 * what opening a drafted flow answers the screen, and the scripts' guide.
 * Nothing here reads the database.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_flow_ai_start_js($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

// One function of a script: from its line to the first line that closes at
// the same depth.
function workspace_flow_ai_start_js_function($file, $line)
{
	$found = preg_match('/^( *)' . preg_quote($line, '/') . '.*?^\1\}/ms', workspace_flow_ai_start_js($file), $match);
	pg_assert_true((bool) $found, $line . ' is in ' . $file);

	return $found ? $match[0] : '';
}

// Ready for a person who may use the assistants while one is set up; else
// one sentence, the person's own right told before the site's setting.
function test_ws_flow_ai_start_state()
{
	pg_assert_same(array('ready' => true, 'why' => ''), ws_flow_ai_start_state(true, true));

	$none = ws_flow_ai_start_state(true, false);
	pg_assert_false($none['ready']);
	pg_assert_same('No assistant is set up on this site yet. An administrator can set one up under Site Settings › Assistants and agents.', $none['why']);

	foreach (array(true, false) as $there) {
		$off = ws_flow_ai_start_state(false, $there);
		pg_assert_false($off['ready']);
		pg_assert_same(ws_assistants_off_note(), $off['why'], 'the account\'s switch is named');
	}

	$code = pg_test_function_source('ws_flow_ai_start');
	pg_assert_contains('ws_user_may_use_assistants(', $code, 'the right of the person');
	pg_assert_contains('pg_assistant_panel_assistants(array_intersect_key(ws_assistants(), array_flip(ws_talk_assistants_own())))', $code, 'Pinegrap AI or Claude, as the column lists them');
	pg_assert_contains("'ai_start' => \$staff_build ? ws_flow_ai_start(", pg_test_function_source('ws_flow_js_config'), 'nobody else is offered the card');
}

// Three examples, each on an event the site offers; one the site does not
// have makes room for one that needs none.
function test_ws_flow_ai_start_examples()
{
	$all = ws_flow_ai_start_examples(array('form.submitted', 'erp.invoice.overdue', 'order.created'));
	pg_assert_same(3, count($all));
	pg_assert_contains('sales channel', $all[0]);
	pg_assert_contains('invoice', $all[1]);
	pg_assert_contains('another country', $all[2]);

	$plain = ws_flow_ai_start_examples(array('form.submitted'));
	pg_assert_same(3, count($plain));
	pg_assert_same($all[0], $plain[0]);
	pg_assert_same(array(), array_values(array_filter($plain, function ($text) {
		return (strpos($text, 'invoice') !== false) || (strpos($text, 'order') !== false);
	})), 'no shop and no accounting: neither is offered');

	// Of no one country: no place, currency, tax or date form.
	pg_assert_same(0, preg_match('/TRY|EUR|USD|VAT|KDV|Turk|[$€₺]/u', implode(' ', array_merge($all, $plain))));
}

// The flow each example asks for, as propose_flow is called for it: read,
// laid out and free of anything that stops it from being published.
function test_ws_flow_ai_start_examples_can_be_drawn()
{
	$keys = ws_flow_ai_setting_keys(ws_flow_kind_catalogue());
	$flows = array(
		'form' => array(
			'boxes'  => array(
				array('id' => 'start', 'kind' => 'event', 'settings' => array('event' => 'form.submitted')),
				array('id' => 'tell', 'kind' => 'post', 'settings' => array('channel_id' => 3, 'body' => 'A form was answered.')),
			),
			'arrows' => array(array('from' => 'start', 'to' => 'tell')),
		),
		'invoice' => array(
			'boxes'  => array(
				array('id' => 'start', 'kind' => 'event', 'settings' => array('event' => 'erp.invoice.overdue')),
				array('id' => 'tell', 'kind' => 'post', 'settings' => array('channel_id' => 3, 'body' => '{{trigger.number}}: {{trigger.days_overdue}}')),
			),
			'arrows' => array(array('from' => 'start', 'to' => 'tell')),
		),
		'order' => array(
			'boxes'  => array(
				array('id' => 'start', 'kind' => 'event', 'settings' => array('event' => 'order.created')),
				array('id' => 'order', 'kind' => 'record_get', 'settings' => array('record' => 'order', 'id' => '{{trigger.record_id}}')),
				array('id' => 'abroad', 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'value', 'ref' => '{{node.order.country}}', 'op' => 'neq', 'value' => 'DE'))),
				array('id' => 'parcel', 'kind' => 'task_open', 'settings' => array('title' => 'Pack order {{node.order.order_number}}', 'assignees' => array(2))),
			),
			'arrows' => array(array('from' => 'start', 'to' => 'order'), array('from' => 'order', 'to' => 'abroad'), array('from' => 'abroad', 'to' => 'parcel', 'on' => 'yes')),
		),
		'monday' => array(
			'boxes'  => array(
				array('id' => 'start', 'kind' => 'schedule', 'settings' => array('date' => '2027-01-04', 'time' => '09:00', 'repeat' => 'weekly', 'days' => array(1))),
				array('id' => 'sum', 'kind' => 'report', 'settings' => array('title' => 'Open tasks', 'metrics' => array(array('key' => 'tasks_open')), 'channel_id' => 3)),
			),
			'arrows' => array(array('from' => 'start', 'to' => 'sum')),
		),
		'approval' => array(
			'boxes'  => array(
				array('id' => 'start', 'kind' => 'manual', 'settings' => array()),
				array('id' => 'ask', 'kind' => 'approval', 'settings' => array('channel_id' => 3, 'title' => 'Shall we go on?', 'approvers' => array(2))),
				array('id' => 'open', 'kind' => 'task_open', 'settings' => array('title' => 'Go on', 'assignees' => array(2))),
			),
			'arrows' => array(array('from' => 'start', 'to' => 'ask'), array('from' => 'ask', 'to' => 'open', 'on' => 'approved')),
		),
		'closing' => array(
			'boxes'  => array(
				array('id' => 'start', 'kind' => 'schedule', 'settings' => array('date' => '2027-01-04', 'time' => '18:00', 'repeat' => 'daily')),
				array('id' => 'ask', 'kind' => 'checkin', 'settings' => array('channel_id' => 3, 'question' => 'What is left for tomorrow?')),
			),
			'arrows' => array(array('from' => 'start', 'to' => 'ask')),
		),
	);

	foreach ($flows as $name => $flow) {
		$made = ws_flow_ai_graph(array('name' => $name) + $flow, $keys);
		pg_assert_same('', $made['error'], $name . ' is read');

		if (!$made['ok']) {
			continue;
		}

		$stops = array_filter(ws_flow_graph_check($made['graph']), function ($problem) {
			return empty($problem['warning']);
		});
		pg_assert_same(array(), array_column($stops, 'text'), $name . ' could be published');
	}
}

// A card that makes a new flow may be shown on the canvas of the screen it
// is read on; a change to a flow there is, and a scheduled draft, open as
// they did.
function test_ws_flow_ai_start_card_opens_here()
{
	$draft = array('data' => array('name' => 'Forms to sales'), 'notes' => array());
	$change = array('id' => 4, 'type' => 'flow', 'type_label' => 'Flow', 'action' => 'draft', 'status' => 'pending', 'fields' => array(), 'draft' => $draft, 'new_flow' => true, 'can_dismiss' => true);

	pg_assert_true(ws_talk_change_card($change, '')['opens_here'], 'a new flow');
	pg_assert_false(ws_talk_change_card(array('new_flow' => false) + $change, '')['opens_here'], 'changes to a flow');
	pg_assert_false(ws_talk_change_card(array('type' => 'scheduled') + $change, '')['opens_here'], 'a scheduled draft');
	pg_assert_false(ws_talk_change_card(array('draft' => null) + $change, '')['opens_here'], 'not the person it waits for');
	pg_assert_contains("'new_flow'     => \$may && !isset(\$draft['base'])", pg_test_function_source('ws_flow_draft_change_entry'));
}

// Opening answers which flow was made and what its strip says, and the
// column's action passes both on.
function test_ws_flow_ai_start_open_answers_the_flow()
{
	pg_assert_same(array('Posts to a channel.', 'Check the price.'), ws_talk_flow_notes(array('record_type' => 'flow', 'snapshot' => json_encode(array('notes' => array('Posts to a channel.', '', 'Check the price.'))))));
	pg_assert_same(array(), ws_talk_flow_notes(array('record_type' => 'flow', 'snapshot' => '')));
	pg_assert_same(array(), ws_talk_flow_notes(array('record_type' => 'product', 'snapshot' => json_encode(array('notes' => array('x'))))));

	$code = pg_test_function_source('ws_talk_decide');
	pg_assert_contains("\$out['flow_id'] = (int) (\$done['data']['flow_id'] ?? 0);", $code);
	pg_assert_contains("\$out['notes'] = ws_talk_flow_notes(\$row);", $code);
	pg_assert_contains("'flow_url', 'left', 'flow_id', 'notes'", pg_test_function_source('pg_assistant_talk_decide'));
}

// The one-sentence draft of the gallery is gone, its action with it.
function test_ws_flow_ai_start_took_the_sketch_out()
{
	foreach (array('includes/workspace/flow_draft.php', 'includes/workspace/actions.php', 'includes/panel/actions.php', 'includes/workspace/flows.php', 'assets/js/workspace_flow.js') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'flow_ai_sketch') !== false, $file);
	}
}

// The gallery's card: no field, the reason in place of the button, and the
// guide handed to the column, or to the screen under the layer.
function test_ws_flow_ai_start_card_script()
{
	$card = workspace_flow_ai_start_js_function('workspace_flow.js', 'function aiStartCard(');
	pg_assert_false((bool) preg_match("/el\('(form|input|textarea)'/", $card), 'no field on the card');
	pg_assert_contains("card.setAttribute('aria-disabled', 'true');", $card);
	pg_assert_contains('state.mounted.onAssistant(guide)', $card, 'the layer over a channel');
	pg_assert_contains('window.pgAssistantPanel.guide(guide, go)', $card, 'the column');

	$free = workspace_flow_ai_start_js_function('workspace_flow.js', 'function draftFree(');

	foreach (array('state.dirty', 'state.saving', 'state.saveError', 'state.conflict', 'state.run', 'state.trial', 'dialog[open]') as $busy) {
		pg_assert_contains($busy, $free, 'a drafted flow waits on its card');
	}

	pg_assert_contains('onAssistant: function (guide)', workspace_flow_ai_start_js('workspace.js'));
}

// "Add a box" belongs to an open flow: on a phone the gallery and the list
// show no button that has no canvas to add to.
function test_ws_flow_ai_start_gallery_has_no_add_box()
{
	pg_assert_contains("wsf-add-box md:d-none d-none', t('fl_palette')", workspace_flow_ai_start_js('workspace_flow.js'));
	pg_assert_contains("ui.addBox.classList.add('d-none');", workspace_flow_ai_start_js_function('workspace_flow.js', 'function clearScreen('));
	pg_assert_contains("ui.addBox.classList.toggle('d-none', !shown);", workspace_flow_ai_start_js_function('workspace_flow.js', 'function drawPalette('));
}

// The talk's guide: a press fills the field and sends nothing; a line sent
// takes it away.
function test_ws_flow_ai_start_guide_script()
{
	$fill = workspace_flow_ai_start_js_function('pg_assistant_talk.js', 'function fillGuide(');
	pg_assert_contains('field.focus();', $fill);
	pg_assert_false((bool) preg_match('/\b(ask|send)\(/', $fill), 'nothing is sent');
	pg_assert_contains('guiding = null;', workspace_flow_ai_start_js_function('pg_assistant_talk.js', 'function ask('));
	pg_assert_contains('guide: function (guide, from) {', workspace_flow_ai_start_js('pg_assistant_panel.js'));

	$own = workspace_flow_ai_start_js_function('pg_assistant_talk.js', 'function openDrafted(');
	pg_assert_contains('waiting.length !== 1', $own, 'of several drafts none is chosen for the person');
	pg_assert_contains('document.hidden', $own);
	pg_assert_contains('canvas.free()', $own);
}
