<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Workspace change keeps the shared rules of the panel's save
 * (includes/workspace/changes.php): a parcel recorded while an order's
 * tracking numbers are applied stays, a contact a user or an ERP account
 * holds is not deleted, and a calendar event that waits for being published
 * is told in the bell, and a published one is changed only by those who may
 * publish. The API's event writes keep the last one too
 * (includes/api/resources/calendars.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Runs $script in a PHP process of its own, on a fake db layer that keeps
// what was asked in $asked, with the named functions of changes.php.
function workspace_shared_rules_on_write_run($names, $fakes, $script)
{
	$code = '';

	foreach ($names as $name) {
		if (function_exists($name)) {
			$code .= pg_test_function_source($name) . "\n";
		}
	}

	$code = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', $code);

	$result = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/workspace/change_said.php';
$asked = array();
function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function e($text) { return addslashes($text); }
function db($sql) { $GLOBALS['asked'][] = trim(preg_replace('/\s+/', ' ', $sql)); return true; }
function db_q($sql, $params = array()) { return db($sql); }
function ws_change_log($line) { $GLOBALS['asked'][] = 'LOG'; }
PHP
		. "\n" . $fakes . "\n" . $code . "\n" . $script);

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', (string) $result['error'], 'the run answers');
	}

	return $result;
}

// The tracking numbers $values asks for, applied to an order whose proposal
// was laid against $shown, with $stored there once the write is done.
function workspace_shared_rules_on_write_order($shown, $asked, $stored)
{
	return workspace_shared_rules_on_write_run(array('ws_change_write_order', 'ws_order_document_is', 'ws_order_document_actions', 'ws_change_order_tracking_kept'),
		'$stored = ' . var_export($stored, true) . ";\n" . <<<'PHP'
function db_value($sql) { return 31; }
function pg_order_status_move($from, $to) { return 'none'; }
function pg_shipment_number_key($number) { return strtolower(str_replace(array(' ', '-'), '', $number)); }
function ws_change_order_tracking($order_id) { return $GLOBALS['stored']; }
function update_order($request) { $GLOBALS['request'] = $request['order']['recipients'][0]; return array('status' => 'success'); }
PHP
		, '$done = ws_change_write_order(array("id" => 1, "role" => 0), "update", array("id" => 7, "order_number" => "1007", "status" => "complete", "__tracking_numbers" => '
			. var_export($shown, true) . '), array("tracking_numbers" => ' . var_export($asked, true) . '));
echo json_encode(array("done" => $done, "request" => $request));');
}

function test_workspace_shared_rules_order_sends_the_numbers_shown()
{
	$result = workspace_shared_rules_on_write_order(array('1Z 999', 'OLD1'), array('1Z999', 'NEW1'), array('1Z 999', 'NEW1'));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('1Z 999', 'OLD1'), $result['request']['tracking_numbers_shown'] ?? null, 'only these can be removed');
	pg_assert_same(array('1Z999', 'NEW1'), $result['request']['tracking_numbers']);
	pg_assert_true($result['done']['ok']);
	pg_assert_same('', $result['done']['notice'], 'another spelling is the same parcel: nothing to say');
}

function test_workspace_shared_rules_order_names_the_parcel_kept()
{
	$result = workspace_shared_rules_on_write_order(array('OLD1'), array('NEW1'), array('RM123456785GB', 'NEW1'));

	if ($result === null) {
		return;
	}

	pg_assert_same('Recorded on the order meanwhile and kept: RM123456785GB.', $result['done']['notice']);

	$first = workspace_shared_rules_on_write_order(array(), array('NEW1'), array('NEW1', 'RM123456785GB'));

	pg_assert_same(array(), $first['request']['tracking_numbers_shown'] ?? null, 'none was shown, so none is removed');
	pg_assert_contains('RM123456785GB', $first['done']['notice']);
}

// $holder: what pg_contact_delete_refusals() answers for contact 5.
function workspace_shared_rules_on_write_contact($holder)
{
	return workspace_shared_rules_on_write_run(array('ws_change_delete_blocked', 'ws_change_contact_held', 'ws_change_write_contact', 'pg_contact_delete_refusal_text'),
		'$holder = ' . var_export($holder, true) . ";\n" . <<<'PHP'
function db_value($sql) { return 0; }
function ws_change_types() { return array('contact' => array('fields' => array())); }
function pg_contact_delete_refusals(array $ids) { return $GLOBALS['holder'] ? array($ids[0] => $GLOBALS['holder']) : array(); }
function pg_audit_fetch_many($table, $ids) { return array(); }
function pg_contact_left_behind($before) {}
function pg_tax_exemptions_contact_deleted(array $ids) {}
PHP
		, '$blocked = ws_change_delete_blocked("contact", array("id" => 5));
$done = ws_change_write_contact(array("id" => 1), "delete", array("id" => 5), array());
echo json_encode(array("blocked" => $blocked, "done" => $done, "asked" => $asked));');
}

function test_workspace_shared_rules_contact_held_is_not_deleted()
{
	foreach (array(array('reason' => 'erp', 'holder' => 'Northwind Ltd'), array('reason' => 'account', 'holder' => 'jane'),
		array('reason' => 'order', 'holder' => '', 'orders' => array('1042'), 'count' => 1)) as $holder) {
		$result = workspace_shared_rules_on_write_contact($holder);

		if ($result === null) {
			return;
		}

		$sentence = pg_contact_delete_refusal_text($holder);

		pg_assert_same($sentence, $result['blocked'], 'the shared sentence, when it is proposed');
		pg_assert_same($sentence, $result['done']['error'], 'and when it is written');
		pg_assert_false($result['done']['ok']);
		pg_assert_same(array(), $result['asked'], 'nothing is deleted');
	}

	$free = workspace_shared_rules_on_write_contact(null);

	pg_assert_same('', $free['blocked']);
	pg_assert_true($free['done']['ok']);
	pg_assert_same(4, count($free['asked']), 'the contact, its groups, its opt-ins and the log');
}

// Every delete refuses a part of a bundle: the card is refused as it is
// proposed, and does not wait for a press that can only fail.
function test_workspace_shared_rules_part_of_a_bundle_is_not_proposed_for_deletion()
{
	$result = workspace_shared_rules_on_write_run(array('ws_change_delete_blocked'),
		'function pg_bundle_is_component($id) { return $id === 42; }',
		'echo json_encode(array(ws_change_delete_blocked("product", array("id" => "42")), ws_change_delete_blocked("product", array("id" => "43")), ws_change_delete_blocked("product_group", array("id" => "42", "parent_id" => "0"))));');

	if ($result === null) {
		return;
	}

	pg_assert_same('This product is part of a bundle. Take it out of the bundle before deleting it.', $result[0]);
	pg_assert_same('', $result[1]);
	pg_assert_contains('root product group', $result[2], 'a group of that number is no product');
}

// The event writer, by an account that may not publish ($publishes false).
function workspace_shared_rules_on_write_event($action, $values, $clears = false, $commits = true, $published = 0, $orders = array())
{
	return workspace_shared_rules_on_write_run(array('ws_change_write_calendar_event', 'ws_change_event_saver', 'ws_change_event_published_refusal'),
		'$clears = ' . var_export($clears, true) . '; $commits = ' . var_export($commits, true) . '; $published = ' . (int) $published . '; $orders = ' . var_export($orders, true) . ";\n" . <<<'PHP'
function db_value($sql) { return $GLOBALS['published']; }
function ws_change_types() { return array('calendar_event' => array('fields' => array('name' => array('text', 100, 'Name', 'name'), 'start_time' => array('datetime', 0, 'Start', 'start_time')))); }
function ws_change_person($id) { return array('role' => 3, 'delete_pages' => false, 'publish_events' => false, 'username' => 'jane'); }
function ws_change_calendar_access($viewer, $id) { return true; }
function ws_change_calendar_event_clears_dates($record, $values) { return $GLOBALS['clears']; }
function ws_change_calendar_event_dates_cancelled($id, $lock = false) { return $GLOBALS['commits'] ? array(2) : null; }
function ws_change_calendar_event_repeat($record) { return array(); }
function ws_change_calendar_event_dates_words($count) { return ''; }
function pg_calendar_event_messages_waiting($id) { return array(); }
function pg_calendar_event_messages_follow($id, $waiting) {}
function pg_event_checkins_before($id) { return array(); }
function pg_event_checkins_follow($id, array $before) {}
function pg_stock_notify_forget_event($id) {}
function pg_event_ticket_kinds_forget_event($id) {}
function pg_tr_owner_auto_saved($type, $id, $user) {}
function pg_calendar_event_orders_reserved($id) { return $GLOBALS['orders']; }
function pg_calendar_event_orders_kept($name, array $numbers, $user) { return $numbers ? $name . ' #' . implode(', #', $numbers) : ''; }
function pg_calendar_event_back_forget($id) { $GLOBALS['asked'][] = 'BACK ' . $id; }
function pg_calendar_event_waits_saved($id, array $user) { $GLOBALS['asked'][] = 'WAITS ' . $id; $GLOBALS['saver'] = $user; }
$saver = null;
PHP
		, '$done = ws_change_write_calendar_event(array("id" => 4, "role" => 3), ' . var_export($action, true) . ', '
			. (($action === 'create') ? 'null' : 'array("id" => 9, "name" => "Class", "recurrence" => "1")') . ', ' . var_export($values, true) . ');
echo json_encode(array("done" => $done, "asked" => $asked, "saver" => $saver));');
}

function workspace_shared_rules_on_write_told($result)
{
	return array_values(array_filter($result['asked'], function ($step) {
		return in_array($step, array('BACK 9', 'WAITS 9', 'COMMIT'), true);
	}));
}

function test_workspace_shared_rules_event_is_told_in_the_bell()
{
	$result = workspace_shared_rules_on_write_event('update', array('name' => 'Yoga'));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('WAITS 9'), workspace_shared_rules_on_write_told($result), 'saved');
	pg_assert_same(array('role' => 3, 'publish_calendar_events' => false, 'username' => 'jane'), $result['saver'], 'the person it is written for');

	pg_assert_same(array('COMMIT', 'BACK 9', 'WAITS 9'), workspace_shared_rules_on_write_told(workspace_shared_rules_on_write_event('update', array('start_time' => '2027-02-09 10:00:00'), true)), 'the cancelled dates are cleared');
	pg_assert_same(array(), workspace_shared_rules_on_write_told(workspace_shared_rules_on_write_event('update', array('start_time' => '2027-02-09 10:00:00'), true, false)), 'nothing was saved');
	pg_assert_same(array('BACK 9', 'WAITS 9'), workspace_shared_rules_on_write_told(workspace_shared_rules_on_write_event('delete', array())), 'deleted');
}

// Edit Event names the orders that held places on a deleted event: whoever
// deletes it from a card reads them too, others by their right to orders.
function test_workspace_shared_rules_deleted_event_names_its_orders()
{
	$result = workspace_shared_rules_on_write_event('delete', array(), false, true, 0, array('1005', '1006'));

	if ($result === null) {
		return;
	}

	pg_assert_same('Class #1005, #1006', $result['done']['notice'] ?? '');
	pg_assert_same(array('Class #1005, #1006' => array('calendar_event' => 0, 'order' => 0)), $result['done']['kinds'] ?? null);
	pg_assert_same('', workspace_shared_rules_on_write_event('delete', array())['done']['notice'] ?? null, 'nobody held a place');
}

// Edit Event's rule for a published event, when a change is checked and again
// when it is written.
function test_workspace_shared_rules_published_event_is_for_those_who_publish()
{
	foreach (array('update' => array('name' => 'Yoga'), 'delete' => array()) as $action => $values) {
		$result = workspace_shared_rules_on_write_event($action, $values, false, true, 1);

		if ($result === null) {
			return;
		}

		pg_assert_false($result['done']['ok'], $action);
		pg_assert_contains('may not publish calendar events', $result['done']['error']);
		pg_assert_same(array(), $result['asked'], 'nothing is written');
	}

	pg_assert_same('', ws_change_event_published_refusal(array('id' => 1, 'role' => 2), array('published' => '1')), 'a manager');
	pg_assert_same('', ws_change_event_published_refusal(array('id' => 1, 'role' => 3), array('published' => '0')), 'an unpublished one');
	pg_assert_same('', ws_change_event_published_refusal(array('id' => 1, 'role' => 3), null), 'a new one');
	pg_assert_contains('ws_change_event_published_refusal($viewer, $record)', pg_test_function_source('ws_change_check'));
}

// A new one: after its calendars, which decide who is shown the line.
function test_workspace_shared_rules_new_event_is_told_after_its_calendars()
{
	$source = pg_test_function_source('ws_change_write_calendar_event');
	$create = substr($source, strpos($source, 'INSERT INTO calendar_events SET'));
	$create = substr($create, 0, strpos($create, 'was added in the Workspace'));
	$calendars = strpos($create, 'INSERT INTO calendar_events_calendars_xref');
	$told = strpos($create, 'pg_calendar_event_waits_saved($id, ws_change_event_saver($viewer))');

	pg_assert_true(($told !== false) && ($told > $calendars));
}

function test_workspace_shared_rules_api_events()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');
	$body = function ($name) use ($source) {
		$start = (int) strpos($source, 'function ' . $name . '(');

		return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	};
	$after = array(
		'api_calendar_events_create' => array('INSERT INTO calendar_events_calendars_xref', 'api_calendar_event_waits($id)', 'api_calendar_event_answer('),
		'api_calendar_events_update' => array('DELETE FROM calendar_event_exceptions', 'pg_calendar_event_back_forget($id)', 'INSERT INTO calendar_events_calendars_xref', 'api_calendar_event_waits($id)', 'api_calendar_event_answer('),
		'api_calendar_events_delete' => array('DELETE FROM calendar_events WHERE', 'pg_calendar_event_back_forget($id)', 'api_calendar_event_waits($id)', 'api_ok('),
	);

	foreach ($after as $name => $steps) {
		$at = 0;

		foreach ($steps as $step) {
			$found = strpos($body($name), $step, $at);
			pg_assert_true($found !== false, $name . ': ' . $step);
			$at = (int) $found;
		}
	}

	// Run where only its own require_once loads the bell's file.
	$result = pg_test_php_run(<<<'PHP'
$dir = sys_get_temp_dir() . '/pgwaits' . getmypid();
mkdir($dir . '/includes/fn', 0700, true);
file_put_contents($dir . '/includes/fn/calendar_event_waits.php', '<?php function pg_calendar_event_waits_saved($id, array $user) { $GLOBALS["told"] = array($id, $user); }');
define('PG_FUNCTIONS_DIR', $dir);
function api_current_app() { return array('owner' => array('id' => 4, 'role' => 3, 'username' => 'jane')); }
function api_calendar_owner_publishes() { return false; }
PHP
		. "\n" . $body('api_calendar_event_waits') . "\n}\n" . <<<'PHP'
api_calendar_event_waits(9);
unlink($dir . '/includes/fn/calendar_event_waits.php');
rmdir($dir . '/includes/fn');
rmdir($dir . '/includes');
rmdir($dir);
echo json_encode($told);
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(9, array('role' => 3, 'publish_calendar_events' => false, 'username' => 'jane')), $result, 'the owner of the application');
}
