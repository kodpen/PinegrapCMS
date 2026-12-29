<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the drafting step of a scheduled action
 * (includes/workspace/scheduled_draft.php) over a catalogue of a few kinds of
 * record, a drafting call that answers what the test gives and no database,
 * for tests/workspace_scheduled_draft_change_test.php and
 * tests/workspace_draft_start_condition_test.php.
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
define('WS_AI_MAX_STEPS', 8);

$ask = (array) json_decode((string) base64_decode((string) ($argv[1] ?? '')), true);
$out = array('loaded' => array(), 'drafted' => 0);

function scheduled_draft_change_load($file, $names)
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^}$/ms', $code, $match)) {
			eval(str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');", '', $match[0]));
		}
	}
}

function lang($text)
{
	$vars = is_array($text) ? (array) ($text['vars'] ?? array()) : array();
	$text = is_array($text) ? $text['string'] : $text;

	foreach ($vars as $at => $var) {
		$text = str_replace('{var:' . ($at + 1) . '}', $var, $text);
	}

	return $text;
}

// A product anybody here may change, a contact this person may not, a kind
// that is only added, one no run changes and one only a person decides.
function ws_change_types()
{
	return array(
		'product'      => array('label' => 'Product', 'actions' => array('create', 'update')),
		'contact'      => array('label' => 'Contact', 'actions' => array('update', 'delete')),
		'product_new'  => array('label' => 'New product', 'actions' => array('create')),
		'setting'      => array('label' => 'Setting', 'actions' => array('update')),
		'only_persons' => array('label' => 'Decided by a person', 'actions' => array('update')),
	);
}

function ws_change_person_only($type) { return $type === 'only_persons'; }
function ws_change_allowed($viewer, $type, $id = 0) { return $type !== 'contact'; }
scheduled_draft_change_load('scheduled.php', array('ws_scheduled_change_skipped'));
scheduled_draft_change_load('ai_list.php', array('ws_change_flow_kinds'));
scheduled_draft_change_load('flows.php', array('ws_flow_change_offers'));
eval(preg_replace('/^function (ws_scheduled_draft_lists|ws_scheduled_draft_ready|ws_scheduled_draft_flow_row|ws_scheduled_draft_outline)\(.*?^}$/ms', '', str_replace(
	array('<?php', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/draft_start_condition.php');"),
	'',
	str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_draft.php'))
)));

// The part that hands a condition over, with the reading of a sum.
scheduled_draft_change_load('change_currency.php', array('ws_change_currency_spoken', 'ws_change_currency_named', 'ws_change_currency_number', 'ws_change_currency_minors'));
eval(str_replace(array('<?php', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_ready.php');"), '',
	str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/draft_start_condition.php'))));

function ws_change_currencies() { return array('USD' => array('name' => 'US Dollar', 'symbol' => '$', 'rate' => '1'), 'TRY' => array('name' => 'Turkish Lira', 'symbol' => '₺', 'rate' => '51.604')); }
function ws_flow_ready_ai_entry($entry, $area) { return array('key' => $entry['key'], 'area' => $area, 'title' => $entry['title'], 'address' => '/flows?quick=' . $entry['key']); }

// One setup of each sort: the right one, another start, no amount, one the site cannot run.
function ws_flow_ready_for($viewer, $kind)
{
	global $ask;
	$entry = function ($key, $start, $amount_in, $usable) {
		return array('key' => $key, 'title' => 'Setup ' . $key, 'start' => $start, 'amount_in' => $amount_in, 'usable' => $usable);
	};

	return !empty($ask['no_ready']) ? array() : array($entry('big_order', 'event:order.created', 'USD', true), $entry('paid', 'event:order.paid', 'USD', true),
		$entry('thanks', 'event:order.created', '', true), $entry('erp', 'event:order.created', 'USD', false));
}


function ws_talk_work_tool($row, $name, $args, $result)
{
	global $out;
	$out['rows'][] = array($name, isset($result['error']) ? 'error' : (!empty($result['drafted']) ? 'drafted' : ''));
}

function ws_change_currency_metric_guide($metrics) { return ''; }
function ws_change_currency_held($row, $request, $amounts) { return ''; }
function ws_ai_viewer($id) { return array('id' => $id); }
function ws_ai_request_channel_id($row, $asker) { return 3; }
function ws_ai_request_language($text) { return 'Turkish'; }
function ws_person_name($id) { return 'Ada'; }
function ws_can_schedule($viewer) { return true; }
function ws_scheduled_draft_ready($viewer) { return true; }
function ws_scheduled_repeats() { return array('none' => '', 'daily' => ''); }
function ws_ai_json_at($text, $at) { return substr($text, $at); }
function ws_ai_loose_json($text) { return json_decode($text, true); }
function pg_ai_prompt_rules($kind) { return array(); }
function ws_ai_request_turns($row, $state) { return WS_AI_MAX_STEPS; }

function ws_scheduled_draft_lists($viewer, $channel_id)
{
	return array('today' => '2026-12-28', 'tomorrow' => '2026-12-29', 'now' => '06:30', 'weekday' => 'Monday', 'next' => array(), 'next_month' => '2027-01-01',
		'self' => 1, 'here' => 3, 'chains' => true, 'channels' => array(3 => 'design'), 'people' => array(1 => 'Ada'), 'events' => array('order.created' => array('label' => 'New order')), 'metrics' => array(),
		'repeats' => array('none', 'daily'), 'digest' => array('open'), 'priorities' => array('normal'), 'formats' => array('text'), 'outcomes' => array('done', 'failed'),
		'changes' => function_exists('ws_scheduled_draft_change_kinds') ? ws_scheduled_draft_change_kinds($viewer) : array());
}

function ws_scheduled_draft_flow_row($viewer, $data, $channel_id, $notes)
{
	global $out;
	$out['drafted']++;

	return array('ok' => true, 'row' => array('snapshot' => array('data' => $data, 'notes' => $notes)));
}

function ws_scheduled_draft_outline($viewer, $data, $channel_id) { return array('lines' => array(), 'problem' => ''); }

function ws_ai_load_tools_run($row, &$state, $args)
{
	global $ask, $out;
	$out['loaded'] = $args['names'];

	if (!empty($ask['no_flow'])) {
		return array('error' => 'None of these tools can be loaded for this request.');
	}

	$state['tools_loaded'] = array('flow');

	return array('loaded' => $args['names']);
}

function ws_ai_save($row, $state, $steps)
{
	global $out;
	$out['state'] = $state;
	$out['steps'] = $steps;
}

function pg_ai_chat($messages, $options)
{
	global $ask, $out;
	$out['asked'] = $messages[1]['content'];

	return array('ok' => true, 'text' => json_encode($ask['draft']));
}

$sentence = (string) ($ask['sentence'] ?? '5 Ocak 2027 sabah 9\'da kupanın fiyatını 14 dolar yap.');

if (($ask['do'] ?? '') === 'typed') {
	$out['result'] = ws_scheduled_draft(array('id' => 1), $sentence);
} else {
	$row = array('id' => 1, 'requested_by' => 1, 'ai_steps' => (int) ($ask['steps'] ?? 1));
	ws_scheduled_draft_ai_step($row, array('scheduled_todo' => array($sentence), 'messages' => array()), (int) ($ask['steps'] ?? 1));
	$out['told'] = $out['state']['messages'][0]['content'];
	$state = $out['state'];
	$out['again'] = ws_scheduled_draft_ai_propose($row, $state, array('sentence' => $sentence));
	$out['another'] = ws_scheduled_draft_ai_propose($row, $state, array('sentence' => 'Her sabah 9\'da ekibe yaz.'));
	$out['third'] = ws_scheduled_draft_ai_propose($row, $state, array('sentence' => 'Her akşam ekibe yaz.'));
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
