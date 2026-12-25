<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Change a record" step of a flow and of a scheduled action:
 * a record that is gone is named as gone, a record that already holds the
 * values ends the step well with nothing written or asked, and the box names
 * its record and its day as the other boxes do (assets/js/workspace_flow.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');

// What tests/helpers/change_box_run.php answers, null where PHP cannot be
// started again.
function ws_flow_change_record_test_run($ask)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_box_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1', $lines, $code);
	$result = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($result), 'the step ran: ' . implode("\n", $lines));

	return $result;
}

function test_workspace_flow_change_names_the_record_that_is_gone()
{
	$fields = array('nickname' => 'VIP');
	$gone = ws_flow_change_record_test_run(array('door' => 'check', 'action' => array('record' => 'contact', 'id' => 3, 'fields' => $fields)));

	if ($gone === null) {
		return;
	}

	pg_assert_same(false, $gone['answer']['ok']);
	pg_assert_same('The record to change is not there: Contact #3. It may have been deleted.', $gone['answer']['error'], 'kind and number');

	$empty = ws_flow_change_record_test_run(array('door' => 'check', 'action' => array('record' => 'contact', 'id' => 0, 'fields' => $fields)));
	pg_assert_same('Choose the record to change.', $empty['answer']['error'], 'an empty setting alone');

	$there = ws_flow_change_record_test_run(array('door' => 'check', 'action' => array('record' => 'contact', 'id' => 5, 'fields' => $fields)));
	pg_assert_same(true, $there['answer']['ok']);

	// A page that is gone has no folder left to ask for the right.
	$page = ws_flow_change_record_test_run(array('door' => 'check', 'action' => array('record' => 'page', 'id' => 9, 'fields' => array('title' => 'Hi'))));
	pg_assert_same('The record to change is not there: Page #9. It may have been deleted.', $page['answer']['error']);
}

// A member who reaches some contacts only is told the same of one that is
// gone and of one they do not reach.
function test_workspace_flow_change_does_not_tell_a_member_which_records_exist()
{
	$gone = ws_flow_change_record_test_run(array('door' => 'check', 'role' => 3, 'action' => array('record' => 'contact', 'id' => 3, 'fields' => array('nickname' => 'VIP'))));

	if ($gone !== null) {
		pg_assert_same('You may not change a record of this kind.', $gone['answer']['error']);
	}
}

function test_workspace_flow_change_ends_well_where_the_record_holds_the_values()
{
	$same = array('record' => 'contact', 'id' => 5, 'fields' => array('nickname' => 'VIP'));
	$held = ws_flow_change_record_test_run(array('door' => 'run', 'action' => $same));

	if ($held === null) {
		return;
	}

	pg_assert_same(true, $held['answer']['ok'], 'the step went well');
	pg_assert_same('“Ann” already held these values: nothing was changed', $held['answer']['text']);
	pg_assert_same(array('record_id' => 5), $held['answer']['data'], 'the boxes after it have the record');
	pg_assert_same(array(), $held['written'], 'nothing written, nothing logged as changed');

	// A scheduled action written in a channel names the record as its
	// decisions do.
	$said = ws_flow_change_record_test_run(array('door' => 'run', 'channel' => 2, 'action' => $same));
	pg_assert_same('Contact #5 already held these values: nothing was changed', $said['answer']['text'], 'a name the channel may not read stays back');
	$said = ws_flow_change_record_test_run(array('door' => 'run', 'channel' => 2, 'open' => true, 'action' => $same));
	pg_assert_same('Contact #5 already held these values: nothing was changed', $said['answer']['text'], 'a tag goes by its number');
}

function test_workspace_flow_change_writes_only_the_fields_that_differ()
{
	$some = ws_flow_change_record_test_run(array('door' => 'run', 'action' => array('record' => 'contact', 'id' => 5, 'fields' => array('nickname' => 'VIP', 'company' => 'Acme'))));

	if ($some === null) {
		return;
	}

	pg_assert_same(true, $some['answer']['ok']);
	pg_assert_same(array('company' => 'Acme'), $some['written'][0]['values']);
	pg_assert_same('“Ann” changed (Company: “Kodpen” → “Acme”)', $some['answer']['text']);

	// A remark beside no field changes nothing whatever the record holds.
	$remark = ws_flow_change_record_test_run(array('door' => 'run', 'action' => array('record' => 'contact', 'id' => 5, 'fields' => array('remark' => 'because'))));
	pg_assert_same(false, $remark['answer']['ok'], 'a setting that can never change anything is still said');
	pg_assert_same('Nothing in it differs from what the record holds now.', $remark['answer']['text']);
}

// The change a member's flow proposes is not asked for where there is nothing
// to approve, and one approved meanwhile ends well (the same step writes it).
function test_workspace_flow_change_is_not_asked_for_where_nothing_differs()
{
	$held = ws_flow_change_record_test_run(array('door' => 'ask', 'action' => array('record' => 'contact', 'id' => 5, 'fields' => array('nickname' => 'VIP'))));

	if ($held === null) {
		return;
	}

	pg_assert_same(array(), $held['asked'], 'nobody is asked');
	pg_assert_same(true, $held['answer']['ok']);
	pg_assert_same(true, $held['answer']['held'], 'the box ends instead of waiting for a request');
	pg_assert_same('“Ann” already held these values: nothing was changed', $held['answer']['text']);

	$new = ws_flow_change_record_test_run(array('door' => 'ask', 'action' => array('record' => 'contact', 'id' => 5, 'fields' => array('nickname' => 'Annie'))));
	pg_assert_same(1, count($new['asked']), 'a change that differs is asked for');
	pg_assert_true(empty($new['answer']['held']));
	pg_assert_contains("empty(\$done['held'])", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php'), 'ws_step_run() waits only for a request made');
}

// Somebody who may not change the flow is not told of a change that was not
// made.
function test_workspace_flow_change_reader_is_not_told_of_a_change_that_was_not_made()
{
	pg_assert_same('A change box ran.', ws_step_result_shown('change', 'done', '“Ann” already held these values: nothing was changed', false));
	pg_assert_same('The change could not be made.', ws_step_result_shown('change', 'failed', 'secret', false));
}

// metaOf() of workspace_flow.js in Node, with the functions it names a value
// by and the site's dates; null without Node.
function ws_flow_change_record_test_meta($calls, $picker = array('dateFormat' => 'dd.mm.yy', 'timeFormat' => 'HH:mm'))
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

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$kit = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	pg_assert_same(1, preg_match('/^    function dmy\(.*?^    }$/ms', $kit, $day), 'the kit writes a day');
	$script = 'var window = { pgSiteDates: { zone: "America/New_York" } }; var document = { documentElement: { lang: "en" } }; var datetimepicker_options = ' . json_encode($picker) . ";\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_dates.js') . "\n"
		. "function t(key) { return [key].concat([].slice.call(arguments, 1)).join('|'); }\n"
		. $day[0] . "\nvar K = { dmy: dmy }, BOOT = {}, FL = {}, state = { run: null };\n"
		. "function stepLists() { return { changes: { contact: { label: 'Contact' } }, reads: [{ key: 'contact', label: 'Contact' }], repeats: { workdays: 'Every working day' } }; }\n"
		. "function valueNames() { return { '{{trigger.record_id}}': { label: 'Start › Record number' }, '{{trigger.email}}': { label: 'Start › E-mail' }, '{{node.constants_1.no}}': { label: 'Constants › no' }, '{{var.shop}}': { label: 'Variables › shop' } }; }\n"
		. "function recordRead() { return { label: 'Contact' }; } function recordForm() { return null; }\n";

	foreach (array('VALUE_TOKEN', 'VAR_TOKEN') as $name) {
		pg_assert_same(1, preg_match('/^    var ' . $name . ' = .*;$/m', $source, $match), $name);
		$script .= $match[0] . "\n";
	}

	foreach (array('tokenBare', 'valueLabel', 'mailSubjectLine', 'mailRecipientMeta', 'recordGetMeta', 'conditionMeta', 'stepOf', 'metaOf') as $name) {
		pg_assert_same(1, preg_match('/^    function ' . $name . '\(.*?^    }$/ms', $source, $match), $name);
		$script .= $match[0] . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgflowmeta');
	file_put_contents($file, $script . 'console.log(JSON.stringify(' . $calls . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($result), implode("\n", $out));

	return $result;
}

function test_workspace_flow_change_box_names_its_value()
{
	$box = "{ id: 'a', kind: 'change', config: { record: 'contact', action: %s, id: %s } }";
	$metas = ws_flow_change_record_test_meta('[' . implode(', ', array(
		'metaOf(' . sprintf($box, "'update'", "'{{trigger.record_id}}'") . ')',
		'metaOf(' . sprintf($box, "'delete'", "'{{node.constants_1.no}}'") . ')',
		'metaOf(' . sprintf($box, "'update'", '12') . ')',
		'metaOf(' . sprintf($box, "'update'", '0') . ')',
		'metaOf(' . sprintf($box, "'update'", "'{{node.gone.no}}'") . ')',
		"metaOf({ id: 'a', kind: 'record_get', config: { record: 'contact', id: '{{trigger.record_id}}' } })",
	)) . ']');

	if ($metas === null) {
		return;
	}

	pg_assert_same(array(
		'fl_record_meta|Contact|Start › Record number',
		'fl_record_meta|Contact|Constants › no · fl_change_delete',
		'Contact #12',
		'Contact',
		'fl_record_meta|Contact|…',
		'fl_record_meta|Contact|Start › Record number',
	), $metas);
}

function test_workspace_flow_change_box_shows_the_number_a_run_changed()
{
	$box = "{ id: 'a', kind: 'change', config: { record: 'contact', action: 'update', id: '{{trigger.record_id}}' } }";
	$metas = ws_flow_change_record_test_meta("[42, null].map(function (id) { state.run = { steps: [{ node_id: 'a', outputs: { record_id: id } }] }; return metaOf(" . $box . "); })");

	if ($metas !== null) {
		pg_assert_same(array('Contact #42', 'fl_record_meta|Contact|Start › Record number'), $metas, 'the number once the box has one');
	}
}

// The addresses of the sending boxes take values too.
function test_workspace_flow_sending_boxes_name_their_values()
{
	$metas = ws_flow_change_record_test_meta("['email', 'sms', 'whatsapp', 'report'].map(function (kind) { return metaOf({ id: 'a', kind: kind, config: { template: 'x', to: '{{trigger.email|nobody}}, {{var.shop}}, a@example.com' } }); })");

	if ($metas === null) {
		return;
	}

	$to = 'Start › E-mail, Variables › shop, a@example.com';
	pg_assert_same(array('fl_email_meta|' . $to, 'fl_email_meta|' . $to, 'fl_email_meta|' . $to, $to), $metas);
}

function test_workspace_flow_start_box_follows_the_sites_dates()
{
	$calls = "[metaOf({ kind: 'schedule', config: { date: '2027-01-05', time: '09:00', repeat: 'workdays' } }), metaOf({ kind: 'condition', config: { rule: { type: 'hours', from: '09:00', to: '17:30' } } })]";
	$american = ws_flow_change_record_test_meta($calls, array('dateFormat' => 'mm/dd/yy', 'timeFormat' => 'h:mm TT'));

	if ($american === null) {
		return;
	}

	pg_assert_same(array('01/05/2027 9:00 AM · Every working day', '9:00 AM – 5:30 PM'), $american, 'the month first');
	pg_assert_same(array('05.01.2027 09:00 · Every working day', '09:00 – 17:30'), ws_flow_change_record_test_meta($calls), 'the day first');
}
