<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the level "Applies" of the assistant box: a change of a job
 * written at once with its journal line, Undo on the work card, Undo this
 * run on the card and the job record, and the box's "Changes that cannot
 * be undone" (tier 3).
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
require_once(__DIR__ . '/helpers/source_reader.php');

// A function's source without its comment lines.
function workspace_flow_assist_undo_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// The tier of a job's change for the gate's line six.
function test_workspace_flow_assist_undo_change_tier()
{
	$types = array(
		'product' => array('fields' => array('name' => array('text', 255, 'Name', 'name'), 'price' => array('money', 0, 'Price', 'price'))),
		'order'   => array('fields' => array('status' => array('choice', 0, 'Status', 'status'), 'notes' => array('text', 0, 'Notes', 'notes'))),
		'note'    => array('fields' => array(), 'create' => array('title' => array('text', 255, 'Title', ''))),
		'stock'   => array('fields' => array('quantity' => array('int', 0, 'Quantity', 'quantity'))),
	);

	pg_assert_same(WS_TIER_REVERSIBLE, ws_assist_change_tier('product', 'update', array('name'), $types));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('product', 'update', array('name', 'price'), $types), 'a price');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('product', 'delete', array(), $types), 'a deletion');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('order', 'update', array('status'), $types), 'an order\'s status');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_assist_change_tier('order', 'update', array('notes'), $types));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('user', 'update', array(), $types), 'a kind that is tier 3 as a whole');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_assist_change_tier('note', 'create', array('title'), $types), 'a new note is not raised by its create-only field');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_assist_change_tier('product', 'update', array('nonsense'), $types), 'an unknown field is the catalogue\'s to refuse');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('stock', 'update', array('quantity'), $types), 'a stock count');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('order', 'update', array('cancellation_reason'), $types), 'an order\'s cancellation reason');
}

// Every field ws_change_tier() holds irreversible is irreversible for a job
// too, so the two tiers read one map and cannot drift.
function test_workspace_flow_assist_undo_change_tier_follows_agent_map()
{
	$types = ws_change_types();

	foreach (ws_change_tier3_fields() as $type => $fields) {
		foreach ($fields as $field) {
			pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($type, 'update', array($field), $types), $type . '.' . $field . ' for an agent');
			pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier($type, 'update', array($field), $types), $type . '.' . $field . ' for a job');
		}
	}

	$source = workspace_flow_assist_undo_test_source('ws_assist_change_tier');
	pg_assert_contains('ws_change_tier3_fields()', $source);
	pg_assert_false(strpos($source, "'cancellation_reason'") !== false, 'no list of its own');
}

// A job closing with "apply" leaves a pending change at tier 3 to a person:
// the stock count is read through the same tier.
function test_workspace_flow_assist_undo_close_apply_reads_tier()
{
	pg_assert_contains("ws_assist_change_tier((string) \$change['record_type'], (string) \$change['action'], \$fields) < WS_TIER_IRREVERSIBLE", workspace_flow_assist_undo_test_source('ws_assist_decide_close'));
}

// The gate gets the change's tier and both switches.
function test_workspace_flow_assist_undo_gate_wiring()
{
	$gate = workspace_flow_assist_undo_test_source('ws_assist_gate');
	pg_assert_contains("'tier'         => \$change ? ws_assist_change_tier(\$type, \$action", $gate);
	pg_assert_contains("'tier3_box'    => !empty(\$config['tier3'])", $gate);
	pg_assert_contains("'tier3_site'   => !empty(\$site['tier3'])", $gate);

	pg_assert_contains("!empty(\$config['tier3'])", workspace_flow_assist_undo_test_source('ws_assist_job_tools'), 'a deletion is offered with tier 3 on');
	$run = workspace_flow_assist_undo_test_source('ws_assist_tool_run');
	pg_assert_contains('ws_assist_gate($job, $type, $action, $id, $fields)', $run, 'propose_change asks with its fields');
	pg_assert_contains('$fields = ws_ai_fields_sent($args);', $run, 'every one of them, field or fields');
}

// "Applies": the answered request writes each change the gate lets apply,
// through a person's approval and its checks, kept as applied by the job;
// a refusal stays a proposal with its reason in the log.
function test_workspace_flow_assist_undo_apply_and_refusal()
{
	$answered = workspace_flow_assist_undo_test_source('ws_assist_answered');
	pg_assert_contains('ws_assist_apply_at_once($job, $actor, $change, $item)', $answered);
	pg_assert_true(strpos($answered, "'proposed'") < strpos($answered, 'ws_assist_apply_at_once('), 'logged as proposed, then applied');

	$apply = workspace_flow_assist_undo_test_source('ws_assist_apply_at_once');
	pg_assert_contains('!== \'apply\')', $apply, 'only where the gate answers apply');
	pg_assert_contains("ws_change_apply(\$actor, (int) \$change['id'], 'assist')", $apply, 'the change\'s own route and checks');
	pg_assert_contains("'not_applied'", $apply, 'a refusal is logged');
	pg_assert_true(strpos($apply, 'ws_assist_applying(true);') < strpos($apply, 'ws_change_apply(') && strpos($apply, 'ws_change_apply(') < strpos($apply, 'ws_assist_applying(false);'));

	$changed = workspace_flow_assist_undo_test_source('ws_assist_job_changed');
	pg_assert_contains('if (!ws_assist_applying()) {', $changed, 'the job moves on once the answer is done, not after each change');

	$write = workspace_flow_assist_undo_test_source('ws_change_apply');
	pg_assert_contains("\$by_kind = (\$by_app === 'assist') ? 'assist' : (\$by_app ? 'app' : '');", $write);
	pg_assert_contains("applied_by_kind = '\" . \$by_kind . \"'", $write, 'the journal says who applied it');

	$sentence = ws_assist_record_sentence(array('t' => 1, 'kind' => 'not_applied', 'values' => array('change' => 7, 'record_type' => 'page', 'record_id' => 3, 'error' => 'You may not change a record of this kind.'), 'tokens' => 0, 'item' => 0),
		array('title' => function ($type, $id) { return 'Page ' . $id; }, 'place' => function () { return ''; }));
	pg_assert_same('Not applied at once, left as a proposal', $sentence['text']);
	pg_assert_same(array('Page 3', 'change #7', 'You may not change a record of this kind.'), $sentence['detail']);
	pg_assert_same(array('icon' => 'bi-exclamation-circle', 'tone' => 'amber'), ws_assist_record_tile('not_applied', array()));
}

// Undo is one function for an agent's change and a job's.
function test_workspace_flow_assist_undo_open_for_jobs()
{
	$row = array('applied_by_kind' => 'assist', 'status' => 'applied', 'decided_at' => 1000);

	pg_assert_true(ws_agent_undo_open($row, 1000 + WS_AGENT_UNDO_SECONDS), 'a job\'s change for 7 days');
	pg_assert_false(ws_agent_undo_open($row, 1001 + WS_AGENT_UNDO_SECONDS));
	pg_assert_true(ws_agent_undo_open(array('applied_by_kind' => 'app') + $row, 1000), 'an agent\'s still');
	pg_assert_false(ws_agent_undo_open(array('applied_by_kind' => 'user') + $row, 1000), 'a person approved it');

	$undo = workspace_flow_assist_undo_test_source('ws_agent_change_undo');
	pg_assert_contains("applied_by_kind IN ('\" . implode(\"','\", ws_agent_undo_kinds()) . \"')", $undo, 'one conditional claim for both');
	pg_assert_contains("ws_assist_log((int) \$change['assist_job_id'], 'undone'", workspace_flow_assist_undo_test_source('ws_agent_undo_said'), 'a job\'s log says it was undone');
	pg_assert_contains('ws_agent_undo_kinds(), true)', workspace_flow_assist_undo_test_source('ws_changes_map'), 'the card offers Undo for a job\'s change');
}

// The card: an applied change of the job with Undo, an undone one with who
// and when, Undo this run while one is left.
function test_workspace_flow_assist_undo_card()
{
	$job = array('id' => 9, 'flow_id' => 3, 'run_id' => 40, 'node_id' => 'job', 'mode' => 'single', 'status' => 'done', 'outcome' => 'changed', 'error' => '',
		'config' => json_encode(array('box_title' => 'Blog upkeep')), 'log' => '', 'summary' => 'Two pages done.', 'decide_until' => 0,
		'started_at' => 1000, 'finished_at' => 1060, 'tokens_in' => 0, 'tokens_out' => 0, 'left_over' => 0);
	$items = array(
		array('id' => 1, 'position' => 1, 'record_type' => 'page', 'record_id' => 1, 'title' => 'Winter guide', 'status' => 'applied', 'note' => '', 'question' => ''),
		array('id' => 2, 'position' => 2, 'record_type' => 'page', 'record_id' => 2, 'title' => 'Shipping', 'status' => 'applied', 'note' => '', 'question' => ''),
	);
	$changes = array(
		array('id' => 101, 'record_type' => 'page', 'record_id' => 1, 'status' => 'applied', 'error' => ''),
		array('id' => 102, 'record_type' => 'page', 'record_id' => 2, 'status' => 'undone', 'error' => ''),
	);
	$entries = array(
		101 => array('id' => 101, 'type_label' => 'Page', 'by_agent' => true, 'can_undo' => true, 'decided_by' => 'Ayşe'),
		102 => array('id' => 102, 'type_label' => 'Page', 'by_agent' => true, 'can_undo' => false, 'undone_by' => 'Erdal', 'undone' => '09:41'),
	);
	$reader = array('sees' => array('page' => true), 'may_stop' => false, 'run_url' => '', 'actor' => 'Ayşe', 'stopped_by' => '');
	$card = ws_assist_card_data($job, $items, $changes, $entries, $reader, 2000);

	pg_assert_same(array('label' => 'Applied', 'tone' => 'teal'), $card['rows'][0]['pill']);
	pg_assert_same(array('undo'), $card['rows'][0]['buttons']);
	pg_assert_same(array('label' => 'Undone', 'tone' => 'gray'), $card['rows'][1]['pill']);
	pg_assert_same('Undone by Erdal · 09:41', $card['rows'][1]['line']);
	pg_assert_same(array(), $card['rows'][1]['buttons']);
	pg_assert_same(1, $card['foot']['undo_run']);

	$html = ws_assist_card_html($card);
	pg_assert_contains('data-ws-assist="undo" data-change="101"', $html);
	pg_assert_contains('data-ws-assist="undo-run" data-count="1"', $html);
	pg_assert_contains('Undo this run', $html);
	pg_assert_contains('within 7 days', $html);

	// Nothing left to undo: no Undo this run.
	$entries[101]['can_undo'] = false;
	$card = ws_assist_card_data($job, $items, $changes, $entries, $reader, 2000);
	pg_assert_same(array(), $card['rows'][0]['buttons'], 'past 7 days or without the right');
	pg_assert_false(strpos(ws_assist_card_html($card), 'undo-run') !== false);

	// A change a person approved keeps its line, with no Undo.
	$entries[101] = array('id' => 101, 'type_label' => 'Page', 'by_agent' => false, 'decided_by' => 'Ayşe');
	$card = ws_assist_card_data($job, $items, $changes, $entries, $reader, 2000);
	pg_assert_same('Applied · approved by Ayşe', $card['rows'][0]['line']);
}

// An undone change counts neither as applied nor as rejected.
function test_workspace_flow_assist_undo_counts()
{
	$counts = ws_assist_counts(array(), array(array('status' => 'applied'), array('status' => 'undone'), array('status' => 'dismissed')));

	pg_assert_same(array(1, 1, 1), array($counts['applied'], $counts['undone'], $counts['rejected']));
}

// Undo this run: newest first through the one undo, and what it could not
// undo counted with its reason (a record changed since).
function test_workspace_flow_assist_undo_run()
{
	pg_assert_same(0, ws_assist_undo_run_count(array(array('id' => 1, 'status' => 'applied')), array()), 'no entry, no undo');
	pg_assert_same(1, ws_assist_undo_run_count(array(array('id' => 1, 'status' => 'applied'), array('id' => 2, 'status' => 'undone')),
		array(1 => array('can_undo' => true), 2 => array('can_undo' => true))));

	$stale = 'The record changed after this change, so it cannot be undone.';
	pg_assert_same('2 changes undone.', ws_assist_undo_run_text(2, array()));
	pg_assert_same('1 change undone. 1 could not be undone: ' . $stale, ws_assist_undo_run_text(1, array($stale)));
	pg_assert_same('1 change undone. The draft it wrote stays, and no visitor sees it. Delete it on its own screen if you do not want it.', ws_assist_undo_run_text(1, array(), 1), 'a draft left is no failure');
	pg_assert_contains('2 drafts', ws_assist_undo_run_text(2, array($stale), 2));
	pg_assert_same('0 changes undone. 2 could not be undone: ' . $stale, ws_assist_undo_run_text(0, array($stale, $stale)), 'each reason once');

	$run = workspace_flow_assist_undo_test_source('ws_assist_undo_run');
	pg_assert_contains("ORDER BY (action = 'create'), decided_at DESC, id DESC", $run, 'newest first, what it made last');
	pg_assert_contains("ws_agent_change_undo(\$viewer, (int) \$change['id'])", $run, 'the card\'s own undo, never a copy');
	pg_assert_contains('ws_agent_undo_open($change, $now)', $run, 'only what is still open');

	pg_assert_contains("'ws_assist_undo_run'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'));
	pg_assert_contains("case 'ws_assist_undo_run':", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));

	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_assist.js');
	pg_assert_contains("'ws_agent_change_undo', { change_id: changeId }", $card);
	pg_assert_contains("'ws_assist_undo_run', { job_id: card.job_id }", $card);

	$flow = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_contains("K.api('ws_assist_undo_run', { job_id: record.job_id })", $flow, 'the job record has it too');

	$sentence = ws_assist_record_sentence(array('t' => 1, 'kind' => 'undone', 'values' => array('change' => 7, 'record_type' => 'page', 'record_id' => 3, 'by' => 5), 'tokens' => 0, 'item' => 0),
		array('title' => function ($type, $id) { return 'Page ' . $id; }, 'place' => function () { return ''; }, 'names' => array(5 => 'Erdal')));
	pg_assert_same(array('The change was undone', array('Page 3', 'change #7', 'Erdal')), array($sentence['text'], $sentence['detail']));

	$html = ws_assist_record_html(array('job_id' => 9, 'title' => 'Pinegrap AI', 'pill' => null, 'figures' => array(), 'empty' => 'x', 'lines' => array(), 'card_url' => '', 'undo_run' => 2), 'Job record');
	pg_assert_contains('data-assist-undo-run="9"', $html, 'the PHP twin draws it as the run view does');
}

// The Permissions tab: "Applies" and "Changes that cannot be undone".
function test_workspace_flow_assist_undo_permissions_tab()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_perm.js');
	pg_assert_contains("apply: 'fl_assist_level_apply'", $js);
	pg_assert_contains('drawTier3(box, node, h);', $js);
	pg_assert_contains('node.config.tier3 = on.input.checked;', $js);

	$strings = workspace_flow_assist_undo_test_strings();
	pg_assert_same('Applies', $strings['fl_assist_level_apply']);
	pg_assert_same('Changes that cannot be undone', $strings['fl_assist_irreversible']);
	pg_assert_same('tier 3', $strings['fl_assist_irreversible_pill']);
}

// The tab's words, read from the flows' string list.
function workspace_flow_assist_undo_test_strings()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	$out = array();

	foreach (array('fl_assist_level_apply', 'fl_assist_irreversible', 'fl_assist_irreversible_pill') as $key) {
		$out[$key] = preg_match("~'" . $key . "'\s*=>\s*lang\('([^']*)'\)~", $source, $match) ? $match[1] : '';
	}

	return $out;
}
