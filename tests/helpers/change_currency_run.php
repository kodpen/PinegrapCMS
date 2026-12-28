<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/workspace/change_currency.php over a shop in US dollars with
 * lira and euros (or with dollars alone), a catalogue of a few kinds and no
 * database, for tests/workspace_change_currency_test.php. The module's own
 * functions run as they are; the shop's rate table is the stand-in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$ask = (array) json_decode((string) base64_decode((string) ($argv[1] ?? '')), true);
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php'));
// The shop's currencies are written out below.
$source = preg_replace('/^function ws_change_currencies\(.*?^}$/ms', '', $source, 1);

function ws_change_currencies()
{
	global $ask;

	$shop = array(
		'USD' => array('name' => 'US Dollar', 'symbol' => '$', 'rate' => '1'),
		'TRY' => array('name' => 'Turkish Lira', 'symbol' => '₺', 'rate' => '51.604'),
		'EUR' => array('name' => 'Euro', 'symbol' => '€', 'rate' => '0.9'),
	);

	$shop += (array) ($ask['more_currencies'] ?? array());

	return empty($ask['one']) ? $shop : array_slice($shop, 0, 1, true);
}

function ws_change_money_decimal($value) { return is_float($value) || (is_string($value) && (strpbrk($value, '.,') !== false)); }
function pg_shop_currency_code() { return 'USD'; }
function pg_number_separators() { return array('decimal' => '.', 'thousands' => ','); }
function pg_shop_money_step() { return 1; }
function pg_round_to_step($minor, $step) { return $minor; }
function pg_order_currency_code($code) { return preg_match('/^[A-Z]{3}$/', strtoupper(trim((string) $code))) ? strtoupper(trim((string) $code)) : ''; }
function pg_order_amount_currency($order, $base) { return $order['charged_currency'] ?? $base; }
function ws_money_out($minor) { return '$' . number_format($minor / 100, 2); }
function ws_order_money_out($order, $minor) { return ws_change_currencies()[$order['charged_currency']]['symbol'] . number_format($minor / 100, 2); }
function ws_ai_viewer($id) { return $id ? array('id' => $id) : null; }
function ws_talk_person_words($text) { return $text; }
function lang($text) { $vars = is_array($text) ? (array) ($text['vars'] ?? array()) : array(); $text = is_array($text) ? $text['string'] : $text;
	foreach ($vars as $at => $var) { $text = str_replace('{var:' . ($at + 1) . '}', $var, $text); }
	return $text; }
function ws_change_record($type, $id) { return array('id' => $id); }
function ws_change_field($kind, $name) { return $kind['fields'][$name] ?? null; }
function ws_change_fields_for($kind, $action) { return $kind['fields']; }

function ws_change_types()
{
	$money = array('money', 0, 'Amount', '');
	$text = array('text', 255, 'Text', '');

	return array(
		'product'         => array('fields' => array('name' => $text, 'price' => $money)),
		'gift_card'       => array('fields' => array('amount' => $money, 'notes' => $text)),
		'offer'           => array('fields' => array('description' => $text, 'conditions' => array('objects', 0, '', ''), 'actions' => array('objects', 0, '', ''))),
		'shipping_method' => array('fields' => array('base_rates' => array('lines', 0, '', ''), 'item_rate' => $money, 'description' => $text)),
		'variant_set'     => array('fields' => array('variants' => array('variants', 0, '', ''), 'price_rules' => array('price_rules', 0, '', ''))),
		'order'           => array('fields' => array('amount' => $money)),
		'erp_quote'       => array('fields' => array('currency' => array('code', 3, '', 'currency'), 'lines' => array('erp_lines', 0, '', ''))),
		'table_row'       => array('fields' => array('cells' => array('answers', 0, 'Cells', ''))),
		'contact'         => array('fields' => array('first_name' => $text)),
	);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');", '', $source);
$source = str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');"), '', $source);
eval(substr($source, 5));
// The line of a card where the check gives up, over the functions above.
eval(substr(preg_replace('/^\s*require_once\(.*$/m', '', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_doubt.php'))), 5));

// The two doors a draft comes through, the drafting itself aside: the graph
// a flow is drafted with, the condition a scheduled action is.
function change_currency_run_load($file, $names)
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}$/ms', $code, $match);
		eval(str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_doubt.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/draft_start_condition.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');"), '', $match[0]));
	}
}

function change_currency_run_drafts()
{
	define('WS_FLOW_AI_PER_ANSWER', 2);
	// The module it asks for is evaluated above already.
	eval(substr(str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_doubt.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');"), '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php')), 5));
	eval(substr(str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');"), '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/draft_start_condition.php')), 5));
	change_currency_run_load('flow_draft.php', array('ws_flow_draft_again'));
	define('WS_SCHEDULED_DRAFT_MAX', 500);
	change_currency_run_load('flow_draft.php', array('ws_flow_ai_propose', 'ws_flow_draft_proposal_row'));
	change_currency_run_load('scheduled_draft.php', array('ws_scheduled_draft_ai_step', 'ws_scheduled_draft_ai_drafted', 'ws_scheduled_draft', 'ws_scheduled_draft_change', 'ws_scheduled_draft_tidy', 'ws_scheduled_draft_condition', 'ws_scheduled_draft_messages', 'ws_scheduled_draft_line'));

	function ws_calc_decimal_comma() { return false; }
	function ws_calc_number($text) { return is_numeric($text) ? (float) $text : null; }
	change_currency_run_load('flow_values.php', array('ws_flow_typed_number', 'ws_flow_derived_number'));
	change_currency_run_load('flow_conditions.php', array('ws_flow_condition_money'));
	function ws_scheduled_metrics() { return array('sales_today' => array('label' => 'Sales today', 'kind' => 'money', 'scope' => ''), 'orders_today' => array('label' => 'Orders today', 'kind' => 'count', 'scope' => '')); }
	function ws_scheduled_record_types() { return ws_change_types(); }
	function ws_flow_record_get_fields() { return array('order' => array('fields' => array('total' => array('money', 'total', 'Total'), 'email' => array('text', 'email', 'E-mail'))), 'erp_invoice' => array('fields' => array('total' => array('money', 'grand_total', 'Total')))); }

	change_currency_run_load('ai_ws_kinds.php', array('ws_ai_wk_cell_sent', 'ws_ai_wk_cells_by_id'));
	function ws_wtable_columns($table_id) { return array(5 => array('name' => 'Price', 'type' => 'money', 'options' => array('currency' => 'EUR')), 6 => array('name' => 'Code', 'type' => 'number', 'options' => array())); }

	function ws_ai_request_channel_id($row, $asker) { return 3; }
	function ws_flow_ai_offered($row, $asker) { return true; }
	function ws_flow_ai_catalogue() { return array(); }
	function ws_flow_ai_setting_keys($catalogue) { return array(); }
	function ws_flow_ai_problem_texts($graph) { return array(); }
	function ws_flow_empty_notes($viewer, $graph) { return array(); }
	function ws_step_post_box_draft_notes($graph, $touched = null) { return array(); }
	function ws_step_post_box_switch_kept($graph, $was) { return array('graph' => $graph); }
	function ws_flow_draft_outline($viewer, $graph, $ops = null) { return array('lines' => array()); }
	function ws_flow_graph_normalize($graph) { return $graph; }
	function ws_flows_ready() { return true; }
	function ws_can_schedule($viewer) { return true; }
	function ws_channel($id) { return null; }
	function ws_flow_ai_proposal_change($args, $graph) { return array('type' => 'flow', 'action' => 'draft', 'reason' => $args['reason'], 'name' => $args['name'], 'data' => $graph); }
	function ws_flow_draft_proposal_input($change) { return array('ok' => true, 'error' => '', 'data' => array('name' => $change['name'] ?? 'x', 'graph' => $change['data']), 'home' => 0, 'notes' => (($change['reason'] ?? '') !== '') ? array($change['reason']) : array()); }
	function ws_flow_save_check($viewer, $data, $flow = null) { return array('ok' => true, 'sets' => array('name' => $data['name'] ?? 'x', 'channel_id' => 0), 'graph' => $data['graph']); }
	function ws_flow_ai_graph($args, $keys, $context) {
		return array('ok' => true, 'graph' => array('nodes' => array_map(function ($box) {
			return array('id' => $box['id'], 'kind' => $box['kind'], 'config' => $box['settings'] ?? array());
		}, $args['boxes'])));
	}
	function ws_flow_for($viewer, $id, $right) { return array('id' => $id, 'name' => 'x', 'channel_id' => 0, 'draft_rev' => 1, 'status' => 'live'); }
	function ws_flow_graph_of($flow) { global $ask; return $ask['graph']; }
	function ws_flow_patch_apply($graph, $ops, $keys) { return array('ok' => true, 'graph' => $graph, 'ops' => $ops, 'touched' => array_column((array) $ops, 'id')); }

	function ws_scheduled_draft_ready($viewer) { return true; }
	function ws_scheduled_draft_lists($viewer, $channel_id) { return array('chains' => true, 'metrics' => ws_scheduled_metrics(), 'tomorrow' => '2026-11-03', 'repeats' => array('daily'), 'outcomes' => array('done'), 'priorities' => array(), 'digest' => array(), 'next' => array(), 'channels' => array(), 'people' => array(), 'events' => array(), 'today' => '', 'weekday' => '', 'now' => '', 'next_month' => '', 'here' => 3, 'self' => 1); }
	function ws_scheduled_draft_when($rule, $lists) { return $rule; }
	function ws_scheduled_draft_action($action, $lists, $joined) { return $action; }
	function ws_scheduled_draft_flow_row($viewer, $data, $channel_id, $notes) { return array('ok' => true, 'row' => array('snapshot' => array('data' => $data, 'notes' => $notes))); }
	function ws_scheduled_draft_outline($viewer, $data, $channel_id) { return array('lines' => array(), 'problem' => ''); }
	function ws_scheduled_draft_parse($text) { return json_decode($text, true); }
	function ws_ai_request_language($text) { return 'Turkish'; }
	function ws_person_name($id) { return 'Ada'; }
	function ws_ai_lines_before($row, $asker) { global $ask; return (array) ($ask['before'] ?? array()); }
	function ws_ai_save($row, $state, $steps) { global $out; $out['state'] = $state; }
	function pg_ai_prompt_rules($kind) { return array(); }
	function pg_ai_chat($messages, $options) { global $ask, $out; $out['asked'] = $messages[1]['content']; return array('ok' => true, 'text' => json_encode($ask['draft'])); }
}

$out = array();

switch ($ask['do'] ?? '') {
	case 'apply':
		foreach ($ask['changes'] as $change) {
			$done = ws_change_currency_apply($change['type'], $change['action'], $change['record'] ?? null, $change['fields'], $change['currency']);
			$out['applied'][] = $done + array('words' => ws_change_currency_words($done['named']));
		}
		break;

	case 'refuse':
		foreach ($ask['sets'] as $name => $changes) {
			$out['refused'][$name] = ws_change_currency_refusal($ask['row'] ?? array('requested_by' => 0), $ask['request'], $changes);
		}
		break;

	// An outside agent's job: what is said of each change, "kept" when it is
	// stored. The third is the first one again after a person's answer.
	case 'job':
		class change_currency_run_stop extends Exception { }
		define('WS_ASSIST_CHANGES_DEFAULT', 10);
		$job = array('id' => 9, 'actor_id' => 1, 'channel_id' => 3, 'message_id' => 7, 'trial' => empty($ask['trial']) ? 0 : 1, 'config' => json_encode($ask['config']));
		$row = array('id' => 4, 'assist_job_id' => 9, 'requested_by' => 1, 'message_id' => 0, 'note_text' => $ask['config']['instruction']);
		$said = '';
		function ws_assist_api_job() { global $job; return $job; }
		function ws_api_proposal_sent($params) { return $params['changes']; }
		function ws_api_proposal_scopes($sent) { }
		function ws_assist_api_targets_stop($job, $sent) { }
		function ws_proposal_changes_flat($sent) { return $sent; }
		function ws_changes_input($changes) { return array('ok' => true, 'error' => '', 'rows' => array(array('record_id' => 3) + $changes[0])); }
		// Past the checks of the amounts: the change goes on to be kept.
		function api_dry_run_requested() { global $ask; return !empty($ask['dry']); }
		function ws_change_row_of_chain($row) { return false; }
		function ws_assist_api_write_answer($answer) { return $answer; }
		function ws_assist_gate() { throw new change_currency_run_stop('kept'); }
		function ws_assist_changes_cap() { throw new change_currency_run_stop('kept'); }
		function api_fail_validation($error) { throw new change_currency_run_stop($error); }
		function ws_assist_log($id, $kind, $values) { throw new change_currency_run_stop($values['error']); }
		function db_item($sql) { global $row; return $row; }
		function db_value($sql) { return 0; }
		change_currency_run_load('api_assist_jobs.php', array('ws_assist_api_changes_propose'));
		change_currency_run_load('assist_agents.php', array('ws_assist_mcp_store'));

		foreach (array($ask['fields'][0], $ask['fields'][1], $ask['fields'][0]) as $at => $fields) {
			$row = ($at === 2) ? array('message_id' => 7, 'note_text' => $ask['follow']) + $row : $row;
			$changes = array(array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => $fields));

			foreach (array('api' => function () use ($changes) {
				ws_assist_api_changes_propose(array('id' => 9, 'changes' => $changes));
			}, 'mcp' => function () use ($changes) {
				global $row, $job;
				ws_assist_mcp_store($row, $job, array('id' => 1), $changes);
			}) as $door => $send) {
				try {
					$send();
				} catch (change_currency_run_stop $stop) {
					$out[$door][] = $stop->getMessage();
				}
			}
		}
		break;

	// The sentences of a hundredths amount in a currency beside a line.
	case 'doubts':
		foreach ($ask['cases'] as $case) {
			$out['doubts'][] = implode(' ', ws_change_currency_doubts(array(array('minor' => $case[1], 'own' => 'USD', 'said' => $case[2], 'converts' => true, 'field' => 'price')), $case[0], ws_change_currencies()));
		}
		break;

	// The line of kept rows: each a ws_ai_changes row with its fields.
	case 'kept':
		function db_item($sql) { global $ask; return $ask['kept_request']; }
		function db_value($sql) { global $ask; return json_encode($ask['config'] ?? array()); }
		function ws_message($id) { global $ask; return array('body' => $ask['message']); }

		foreach ($ask['rows'] as $name => $row) {
			$out['lines'][$name] = ws_change_currency_doubt_line($row['row'] + array('request_id' => 4, 'record_id' => 3), $row['fields']);
		}
		break;

	case 'bulk':
		$out['bulks'] = array_map('ws_change_currency_bulk', $ask['bulks']);
		break;

	case 'text':
		foreach ($ask['lists'] as $list) {
			$out['texts'][] = ws_change_currency_text_refusal('offer', $list);
		}
		break;

	case 'flow':
		change_currency_run_drafts();
		$state = array('request' => $ask['request']) + (array) ($ask['state'] ?? array());
		$out['answer'] = ws_flow_ai_propose(array('requested_by' => 1), $state, $ask['args']);
		$out['draft'] = $state['proposals']['flows'][0]['snapshot'] ?? null;

		// The same answer goes on: more calls over the same state.
		foreach ((array) ($ask['then'] ?? array()) as $args) {
			$out['then'][] = ws_flow_ai_propose(array('requested_by' => 1), $state, $args);
		}

		$out['drafts'] = array_column((array) ($state['proposals']['flows'] ?? array()), 'snapshot');
		break;

	case 'answered':
		change_currency_run_drafts();
		$out['refused'] = ws_change_currency_refusal(array('requested_by' => 1), $ask['request'], array($ask['change']));
		$out['made'] = ws_flow_draft_proposal_row(1, $ask['change'], 3);
		break;

	case 'scheduled':
		change_currency_run_drafts();
		ws_scheduled_draft_ai_step(array('requested_by' => 1), array('request' => $ask['request'], 'scheduled_todo' => array($ask['sentence'] ?? $ask['request'])), 1);
		$out['draft'] = $out['state']['proposals']['scheduled'][0]['snapshot'] ?? null;
		$out['told'] = $out['state']['messages'][0]['content'];
		break;

	case 'told':
		$out = array('guide' => ws_change_currency_guide(array('product')), 'params' => ws_change_currency_params(), 'none' => ws_change_currency_guide(array('contact')));
		break;
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
