<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who reads what an applied or undone change has to say
 * (includes/workspace/change_said.php): each sentence by the right of the
 * record it names, on the card, in the answer and in the API's answer; none
 * of it in a message's text; and the list of every writer's sentences with
 * the kinds they name.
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
require_once(__DIR__ . '/helpers/php_run.php');

// Runs $call where a booking (7) is cancelled, or its cancelling undone, by
// the product's own ws_change_apply(), ws_agent_change_undo() and reading
// functions. Its write names an order. The readers: 1 the change is written
// for, 2 reads bookings and orders, 3 bookings alone, 4 orders alone. Answers
// $call's value, the messages posted and the change's row.
function workspace_change_said_test_run($call, $extra = '')
{
	$code = '';

	foreach (array('ws_change_apply', 'ws_change_notice_lines', 'ws_change_told_job', 'ws_agent_change_undo', 'ws_agent_undo_said',
		'ws_change_right_held', 'ws_change_right_narrowed', 'ws_change_asker_reads', 'ws_change_sees', 'ws_change_values_read') as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	$code = str_replace('mysqli_affected_rows(db::$con)', '1', $code);
	$code = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', $code);
	preg_match_all('/\b((?:ws|pg)_\w+)\(/', $code . pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php'), $called);

	$result = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/includes/fn/site_keeper_number.php"; require $pg_dir . "/includes/workspace/change_said.php";' . "\n" . <<<'PHP'
define('WS_MESSAGE_MAX', 5000);
$order = 'Its unpaid order #1042 was cancelled too.';
$back = 'The order #1042 stays cancelled.';
$loose = '';
$posted = array();
$row = array('id' => 5, 'status' => 'pending', 'requested_by' => 1, 'decided_by' => 0, 'decided_at' => 0, 'record_type' => 'booking', 'record_id' => 7, 'action' => 'update',
	'channel_id' => 3, 'message_id' => 9, 'assist_job_id' => 0, 'snapshot' => '', 'fields' => json_encode(array(array('name' => 'status', 'from' => 'confirmed', 'to' => 'cancelled'))));
$people = array(1 => array('ecommerce' => false, 'bookings' => true), 2 => array('ecommerce' => true, 'bookings' => true), 3 => array('ecommerce' => false, 'bookings' => true), 4 => array('ecommerce' => true, 'bookings' => false));
foreach ($people as $id => $person) { $people[$id] += array('id' => $id, 'role' => 3); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function e($text) { return addslashes($text); }
function db($sql) { if (preg_match("/SET status = '([a-z]+)'/", $sql, $m)) { $GLOBALS['row']['status'] = $m[1]; } if (preg_match("/decided_by = '([0-9]+)'/", $sql, $m)) { $GLOBALS['row']['decided_by'] = (int) $m[1]; } return true; }
function db_q($sql, $params = array()) { if (strpos($sql, 'SET snapshot') !== false) { $GLOBALS['row']['snapshot'] = $params[0]; } return true; }
function db_item($sql) { return $GLOBALS['row']; }
function db_value($sql) { return $GLOBALS['row']['snapshot']; }
function ws_record_kinds() { return array('order' => array('right' => 'ecommerce', 'scope' => 'orders:read', 'change' => 'order'), 'booking' => array('right' => '', 'scope' => 'bookings:read', 'change' => '')); }
function ws_change_types() { return array('booking' => array('right' => '', 'tag' => 'booking', 'fields' => array()), 'order' => array('right' => 'ecommerce', 'tag' => 'order', 'fields' => array())); }
function ws_change_allowed($viewer, $type, $id) { return !empty($viewer['bookings']); }
function ws_change_apply_check($viewer, $id, $by_kind = '') { return array('ok' => true, 'change' => $GLOBALS['row'], 'channel' => array('id' => 3), 'mcp' => false, 'choices' => array()); }
function ws_change_apply_record_check($viewer, $change) { return array('ok' => true, 'error' => '', 'stale' => false, 'record' => array('id' => 7), 'fields' => array(), 'values' => array('status' => 'cancelled')); }
function ws_change_write($viewer, $type, $action, $record, $values, $as_job = false, $choices = array()) {
	$text = ($GLOBALS['row']['status'] === 'undone') ? $GLOBALS['back'] : $GLOBALS['order'];
	return array('ok' => true, 'error' => '', 'id' => 7, 'notice' => trim($text . "\n" . $GLOBALS['loose']), 'kinds' => ws_change_said_kinds($text, array('booking' => 7, 'order' => 0)));
}
function ws_agent_change_undo_check($viewer, $id, $reverse = null) { return array('ok' => true, 'change' => $GLOBALS['row'], 'channel' => array('id' => 3), 'reverse' => array('action' => 'update', 'fields' => array())); }
function ws_change_decision_named() { return true; }
function ws_change_decision_text() { return array('body' => 'Booking #7: cancelled.', 'lines' => array()); }
function ws_change_undo_name() { return 'Booking #7'; }
function ws_message_send($viewer, $channel, $body, $more) { $GLOBALS['posted'][] = $body; return array('ok' => true, 'message_id' => 11); }
function ws_assist_job($id) { return array('id' => $id, 'actor_id' => 1); }
function ws_change_card_only() { return false; }
function ws_off_sale_said() { return ''; }
function ws_ways_in_after() { return ''; }
function ws_ai_voice($body) { return $body; }
function ws_change_maker() { return 'Claude'; }
PHP
	. "\n" . $extra . "\n" . $code . '$quiet = ' . var_export(implode(' ', array_unique($called[1])), true) . ";\n" . <<<'PHP'
// Every other function of the site answers with nothing.
$lists = array('ws_assist_tr_kinds', 'ws_ai_tw_undone', 'ws_bulk_work_types', 'ws_agent_undo_kinds', 'ws_agent_undo_always', 'ws_change_channel_read', 'ws_change_place_gated', 'ws_change_record_gated', 'ws_ai_bk_scopes', 'ws_change_site_lines');
foreach (explode(' ', $quiet) as $name) { if (!in_array($name, array('', 'ws_change_own_scope', 'ws_change_reader_scopes'), true) && !function_exists($name)) { eval('function ' . $name . '() { return ' . (in_array($name, $lists, true) ? 'array()' : 'null') . '; }'); } }
$card = function ($id) { global $people, $row; return array_column(ws_change_said_card($people[$id], $row), 'text'); };
$answer = function ($id, $done, $scopes = null) { global $people, $row; return ws_change_said_answer($people[$id], $done, $row, $scopes)['warnings']; };
PHP
		. "\n" . '$out = (function () use ($people, $card, $answer) { global $row, $posted, $loose; ' . $call . ' })();
echo json_encode(array("out" => $out, "posted" => $posted, "row" => $row));');

	if (is_array($result)) {
		pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));
	}

	return $result;
}

// The number stands in no message's text, though everybody in the channel
// reads the booking; on the card it is read by who reads orders as well.
function test_workspace_change_said_channel_card()
{
	$ran = workspace_change_said_test_run('$done = ws_change_apply($people[1], 5); return array($done["warnings"], $card(1), $card(2), $card(3), $card(4));');

	if ($ran === null) {
		return;
	}

	$order = 'Its unpaid order #1042 was cancelled too.';
	$line = 'The change was applied. The person it was written for sees the details on its card.';
	pg_assert_same(array('Booking #7: cancelled.'), $ran['posted'], 'no message holds it');
	pg_assert_same(array($order), $ran['out'][0], 'who applied it in their own name reads it whole');
	pg_assert_same(array($order), $ran['out'][1], 'on the card too');
	pg_assert_same(array($order), $ran['out'][2], 'a reader with the orders right');
	pg_assert_same(array($line), $ran['out'][3], 'one without it');
	pg_assert_same(array($line), $ran['out'][4], 'and one who may not open the booking');
}

// Undone: the line in the channel says that alone, and the card says what
// undoing it did, no more what applying it had done.
function test_workspace_change_said_undo()
{
	$ran = workspace_change_said_test_run('ws_change_apply($people[1], 5); $row["applied_by_kind"] = "assist"; $with = ws_agent_change_undo($people[2], 5);
		$out = array($with["warnings"], $card(1), $card(2), $card(3)); $row["status"] = "applied"; $without = ws_agent_change_undo($people[3], 5); return array_merge($out, array($without["warnings"]));');

	if ($ran === null) {
		return;
	}

	$back = 'The order #1042 stays cancelled.';
	$line = 'The change was undone. The person it was written for sees the details on its card.';
	pg_assert_same(3, count($ran['posted']));
	pg_assert_false(strpos(implode("\n", $ran['posted']), '1042'), 'neither line in the channel holds it');
	pg_assert_contains('Undone: Booking #7', $ran['posted'][1]);
	pg_assert_same(array($back), $ran['out'][0], 'who pressed Undo and reads orders');
	pg_assert_same(array($back), $ran['out'][1], 'the person it was written for');
	pg_assert_same(array($back), $ran['out'][2]);
	pg_assert_same(array($line), $ran['out'][3], 'a reader without the right');
	pg_assert_same(array($line), $ran['out'][4], 'and who pressed without it');
	pg_assert_same(array('said', 'undo_said'), array_values(array_intersect(array('said', 'undo_said'), array_keys(json_decode($ran['row']['snapshot'], true)))), 'the two are kept apart');
}

// Approved by another than the person a job runs for: in the answer.
function test_workspace_change_said_job_answer()
{
	$ran = workspace_change_said_test_run('$row["assist_job_id"] = 4; $done = ws_change_apply($people[1], 5); $row["decided_by"] = 2;
		$out = array($answer(1, $done), $answer(2, $done), $answer(3, $done)); $row["snapshot"] = ""; $done["warnings"] = array(); return array_merge($out, array($answer(2, $done), $answer(3, $done)));');

	if ($ran === null) {
		return;
	}

	$order = array('Its unpaid order #1042 was cancelled too.');
	$line = array('The change was applied. The person the job runs for sees the details in the job\'s row.');
	pg_assert_same($order, $ran['out'][0], 'the person the job runs for, always');
	pg_assert_same($order, $ran['out'][1], 'an approver with the right');
	pg_assert_same($line, $ran['out'][2], 'one without it');
	pg_assert_same($ran['out'][3], $ran['out'][4], 'a write that said nothing answers both alike');
}

// A bulk change is only started by the approval: while it is written, and
// where every record was refused, nobody is told that it was applied.
function test_workspace_change_said_bulk_not_applied()
{
	$ran = workspace_change_said_test_run('$row["assist_job_id"] = 4; $row["action"] = "bulk"; $row["decided_by"] = 2; $out = array();
		foreach (array("applying", "failed", "stale", "applied") as $status) { $row["status"] = $status; $out[] = ws_change_said_answer($people[2], array("ok" => true), $row)["warnings"] ?? array(); } return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array(), array(), array(), array('The change was applied.')), $ran['out']);
}

// A sentence no writer gave a kind goes to the person it was written for.
function test_workspace_change_said_without_a_kind()
{
	$ran = workspace_change_said_test_run('$row["assist_job_id"] = 4; $loose = "Loose words."; $done = ws_change_apply($people[1], 5); return array($card(1), $card(2), $answer(2, $done), $answer(2, $done, array("bookings:read", "orders:read")));');

	if ($ran === null) {
		return;
	}

	$order = 'Its unpaid order #1042 was cancelled too.';
	$line = 'The change was applied. The person the job runs for sees the details in the job\'s row.';
	pg_assert_same(array($order, 'Loose words.'), $ran['out'][0]);
	pg_assert_same(array($order, $line), $ran['out'][1], 'the line stands in its place, once');
	pg_assert_same(array($order, $line), $ran['out'][2]);
	pg_assert_same(array($order, $line), $ran['out'][3], 'no scope reads a kind nobody named');
}

// A job of the Site keeper runs for no person.
function test_workspace_change_said_site_keeper()
{
	$ran = workspace_change_said_test_run('$row["assist_job_id"] = 4; $people[PG_SITE_KEEPER_ID] = array("id" => PG_SITE_KEEPER_ID) + $people[1]; $done = ws_change_apply($people[PG_SITE_KEEPER_ID], 5); return array($answer(2, $done), $answer(3, $done));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('Its unpaid order #1042 was cancelled too.'), $ran['out'][0], 'an approver with the right');
	pg_assert_same(array('The change was applied.'), $ran['out'][1], 'the line names nobody');
}

// Through the API: an application by its scopes, whoever it acts for.
function test_workspace_change_said_api_scopes()
{
	$ran = workspace_change_said_test_run('$done = ws_change_apply($people[1], 5); return array($answer(1, $done, array("bookings:read")), $answer(2, $done, array("bookings:read", "orders:read")), $answer(3, $done, array("bookings:read", "orders:read")));');

	if ($ran === null) {
		return;
	}

	$line = array('The change was applied. The person it was written for sees the details on its card.');
	pg_assert_same($line, $ran['out'][0], 'no scope for orders');
	pg_assert_same(array('Its unpaid order #1042 was cancelled too.'), $ran['out'][1]);
	pg_assert_same($line, $ran['out'][2], 'a scope gives no right');

	$apply = pg_test_function_source('ws_api_changes_apply');
	pg_assert_contains('ws_change_said_answer($viewer, $result, ', $apply);
	pg_assert_contains('ws_change_reader_scopes()', $apply, 'the one list of scopes');
}

// Every place a writer answers with sentences: file.function => how many, and
// the kinds they name. A new place fails here until its kinds are given.
function workspace_change_said_test_writers()
{
	return array(
		'ai_agenda_kinds.ws_change_write_booking'            => array(1, 'booking order'),
		'ai_booking_room_kinds.ws_ai_br_write'               => array(1, 'booking'),
		'ai_store_kinds.ws_ai_store_return_unmailed'         => array(1, 'order'),
		'ai_store_setting_kinds.ws_ai_setting_write'         => array(1, '$type order'),
		'change_calendar_day.ws_change_write_calendar_day'   => array(1, 'calendar_event'),
		'change_erp_invoice.ws_erp_invoice_issue'            => array(1, 'invoice erp_account product order'),
		'change_erp_invoice.ws_erp_invoice_send'             => array(1, 'invoice'),
		'change_erp_invoice.ws_erp_invoice_email'            => array(1, 'invoice'),
		'change_erp_make.ws_change_write_erp_make'           => array(2, 'order product erp_make'),
		'change_erp_payment.ws_erp_payment_record'           => array(1, 'receipt'),
		'change_erp_reminder.ws_erp_reminder_send'           => array(1, 'erp_account'),
		'change_form_reply.ws_change_form_reply_write'       => array(1, 'form'),
		'change_order_documents.ws_order_documents_write'    => array(1, 'order invoice'),
		'change_order_label.ws_order_label_write'            => array(1, 'label'),
		'change_order_money.ws_order_paid_write'             => array(1, 'order'),
		'change_order_money.ws_order_credit_write'           => array(1, 'order erp_account'),
		'change_order_parasut.ws_order_parasut_write'        => array(1, 'order'),
		'change_order_part_paid.ws_order_part_paid_write'    => array(1, 'receipt order'),
		'change_order_refund.ws_order_refund_write'          => array(1, ''),
		// What the one above hands over.
		'change_order_refund.ws_order_refund_told'           => array(0, 'order product contact_group booking invoice'),
		'change_return_money.ws_return_credit_told'          => array(1, 'order'),
		'change_return_money.ws_return_invoice_write'        => array(1, 'invoice product'),
		'change_return_open.ws_return_open_write'            => array(1, 'order'),
		'change_return_open.ws_return_label_write'           => array(1, 'label'),
		'change_said_line.ws_change_said_beside'             => array(1, '$type'),
		'changes.ws_change_apply'                            => array(4, '$type'),
		'changes.ws_change_write_calendar_event'             => array(2, 'calendar_event order'),
		'assist_page_new.ws_change_write_page_publish'       => array(1, 'page'),
		'changes.ws_change_write_erp_quote'                  => array(1, 'erp_quote invoice'),
		'changes.ws_change_write_form'                       => array(2, 'form order'),
		'changes.ws_change_write_order'                      => array(1, 'order product contact_group booking'),
		'changes.ws_change_write_product'                    => array(1, 'product'),
	);
}

function test_workspace_change_said_every_writer_names_its_kinds()
{
	// Kinds of their own files, which a site without their tables has not.
	$types = pg_test_ws_change_types() + array('erp_make' => 1, 'contact_group' => 1);
	$found = array();
	// Kinds that go to who applied it alone: a settings change names
	// campaigns, pages and texts together, which no one right reads.
	$alone = array('changes.ws_change_write_setting');
	$bare = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		$source = (string) pg_test_read_source($file);

		if (basename($file) === 'change_said.php') {
			continue;
		}

		preg_match_all('/^function (\w+)\(.*?^\}$/ms', $source, $functions, PREG_SET_ORDER);

		foreach ($functions as $function) {
			$name = basename($file, '.php') . '.' . $function[1];
			$count = preg_match_all('/ws_change_said_(?:kinds|told)\(/', $function[0]);

			if ($count > 0) {
				$found[$name] = $count;
			}

			// An answer of a write (ok, error) with sentences and no kinds.
			if (preg_match("/'ok' => true[^;]*'(?:notice|told)' => (?!'')/", $function[0]) && (strpos($function[0], "'kinds' => ") === false) && !preg_match("/'(?:note_id|message_id|created|sent)' =>/", $function[0])) {
				$bare[] = $name;
			}
		}
	}

	$listed = workspace_change_said_test_writers();
	pg_assert_same(array(), array_values(array_diff($bare, workspace_change_said_test_no_change())), 'sentences without their kinds');
	pg_assert_same(array(), array_values(array_diff(array_keys($found), array_keys($listed))), 'a writer that is not listed');

	foreach ($listed as $name => $entry) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . substr($name, 0, strpos($name, '.')) . '.php');
		$source = pg_test_function_source(substr($name, strpos($name, '.') + 1));
		pg_assert_same($entry[0], $found[$name] ?? 0, $name . ': another place with sentences');

		foreach (array_filter(explode(' ', $entry[1])) as $kind) {
			pg_assert_contains(($kind[0] === '$') ? $kind . ' =>' : "'" . $kind . "' =>", $source, $name);
			pg_assert_true(($kind[0] === '$') || isset(ws_record_kinds()[$kind]) || isset($types[$kind]), $kind . ' is a kind with a right');
		}
	}

	foreach ($alone as $name) {
		pg_assert_contains("'kinds' => array()", pg_test_function_source(substr($name, 8)), $name);
	}
}

// Answers with words of their own that no change's write gives: what the
// assistant is told as it proposes a cover.
function workspace_change_said_test_no_change()
{
	return array('change_cover.ws_change_cover_propose');
}

// Nothing the write says goes into a message's text on any road.
function test_workspace_change_said_in_no_message()
{
	foreach (array('ws_change_apply', 'ws_agent_change_undo', 'ws_quick_edit_save', 'ws_bulk_finish') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_false(strpos($source, '"\n" . $notice'), $name);
		pg_assert_false(strpos($source, '$named ? ws_change_notice_lines('), $name);
		pg_assert_false(strpos($source, 'implode("\n", $warnings)'), $name);
		pg_assert_false(strpos($source, "\$state['said'])"), $name);
	}

	pg_assert_false(strpos(pg_test_function_source('ws_scheduled_change'), '$named ? $notice'), 'a scheduled change in a channel');
	pg_assert_false(strpos(pg_test_function_source('ws_scheduled_change'), '$named ? $beside'));
}

// The record drawer has no card: its answer is read by the person's own right.
function test_workspace_change_said_quick_edit()
{
	$kinds = ws_change_said_kinds("Order words.\nStock words.", array('order' => 0));
	pg_assert_same(array('Order words.', 'Stock words.'), ws_change_said_own(array('id' => 5, 'role' => 3, 'ecommerce' => true), array('Order words.', 'Stock words.'), $kinds));
	pg_assert_same(array(lang('The change was applied.')), ws_change_said_own(array('id' => 5, 'role' => 3, 'ecommerce' => false), array('Order words.', 'Stock words.'), $kinds));
	pg_assert_same(array(), ws_change_said_own(array('id' => 5, 'role' => 3, 'ecommerce' => false), array(), array()));
	pg_assert_contains('ws_change_said_own($viewer, ', pg_test_function_source('ws_quick_edit_save'));
}

// A bulk change's sentences stand on its card; one of an earlier version kept
// bare words, which its decision holds.
function test_workspace_change_said_bulk()
{
	$row = function ($said) {
		return array('id' => 5, 'status' => 'applied', 'action' => 'bulk', 'assist_job_id' => 0, 'snapshot' => json_encode(array('said' => $said, 'said_for' => 7)));
	};

	pg_assert_same(array(array('text' => 'Two units.')), ws_change_said_card(array('id' => 7), $row(array(array('text' => 'Two units.', 'kinds' => array('product' => 3))))));
	pg_assert_same(array(), ws_change_said_card(array('id' => 7), $row(array('Two units.'))));

	// Each record's own, the bookings a leave falls on with their link.
	$leave = array('ok' => true, 'bookings' => array('text' => 'Bookings fall on these days: 2.', 'label' => 'Open the bookings', 'url' => '/a'));
	$state = ws_change_said_many(ws_change_said_many(array('rows' => array()), 7, $leave), 7, $leave);
	pg_assert_same(array(array('text' => 'Bookings fall on these days: 2.', 'label' => 'Open the bookings', 'url' => '/a', 'kinds' => array('booking' => 0))), $state['said'], 'the same sentence once');
	pg_assert_same(7, $state['said_for']);
	$state = ws_change_said_many(array(), 7, array('notice' => 'Left.', 'told' => array('Told.'), 'kinds' => array('Left.' => array('product' => 3))), '<#product:3>');
	pg_assert_same(array(array('text' => '<#product:3>: Left.', 'kinds' => array('product' => 3)), array('text' => '<#product:3>: Told.')), $state['said']);
	pg_assert_same(array('rows' => array()), ws_change_said_many(array('rows' => array()), 7, array('ok' => true)), 'nothing to say leaves nothing');

	foreach (array('ws_bulk_step', 'ws_bulk_work_write') as $name) {
		pg_assert_contains("ws_change_said_many(\$state, (int) \$viewer['id'], \$done", pg_test_function_source($name), $name);
	}
}

// A written row of a card of many orders: what it made is read by the person
// who asked, else by the right of every record it names.
function test_workspace_change_said_order_rows()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
	$spec = array('type' => 'order', 'action' => 'update', 'scope' => 'work', 'operation' => 'run', 'rows' => array());
	$sample = array();

	foreach (array(1 => 'invoice', 2 => 'ship', 3 => 'invoice') as $key => $action) {
		$spec['rows'][$key] = array('id' => 40 + $key, 'number' => '10' . $key, 'action' => $action, 'fields' => array(), 'total' => 100);
		$sample[] = array('label' => '#10' . $key, 'row' => $key, 'from' => '', 'to' => $action);
	}

	$state = array('ids' => array(1, 2, 3), 'sample' => $sample, 'rows' => array(
		1 => array('done', 'Invoice ABC2027000000001 was issued.', array('order' => 41, 'invoice' => 0)),
		2 => array('done', 'Kept before its kinds were.'),
		3 => array('failed', 'No stock.')));
	$row = array('id' => 5, 'record_type' => 'order', 'record_id' => 0, 'action' => 'bulk', 'requested_by' => 1, 'status' => 'applied', 'reason' => '', 'error' => '', 'fields' => json_encode($spec), 'snapshot' => json_encode($state));
	$rows = ws_bulk_work_present($spec, $state)['rows'];
	$why = function ($viewer, $asker = false) use ($row, $spec, $rows) {
		return array_column(ws_bulk_orders_rows_for($viewer + array('role' => 3), $row, $spec, $rows, $asker), 'why');
	};
	$shop = array('id' => 2, 'ecommerce' => true, 'erp' => false);
	pg_assert_same(array('Invoice ABC2027000000001 was issued.', 'Kept before its kinds were.', 'No stock.'), $why(array('id' => 1) + $shop, true), 'who asked reads it whole');
	pg_assert_same(array('', '', 'No stock.'), $why($shop), 'the orders alone');
	pg_assert_same(array('Invoice ABC2027000000001 was issued.', '', 'No stock.'), $why(array('erp' => true) + $shop), 'and the invoices');

	$owner = array('id' => 1, 'role' => 3, 'ecommerce' => true, 'erp' => true);
	$entry = array('action' => 'bulk', 'reason' => '', 'count' => 3, 'record_label' => '', 'fields' => $rows);
	pg_assert_same(array('', '', 'No stock.'), array_column(ws_change_scoped_entry($owner, $row, $entry, array('workspace:read', 'orders:read'))['fields'], 'why'), 'an application by its scopes');
	pg_assert_same('Invoice ABC2027000000001 was issued.', ws_change_scoped_entry($owner, $row, $entry, array('workspace:read', 'orders:read', 'erp:read'))['fields'][0]['why']);
	pg_assert_contains("\$done['kinds']", pg_test_function_source('ws_bulk_work_write'), 'each row is kept with the kinds it names');
}
