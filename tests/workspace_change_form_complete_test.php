<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a proposed change that completes a submitted form
 * (includes/workspace/change_form_complete.php, ws_change_write_form() in
 * changes.php): it completes through pg_submitted_form_complete(), so an
 * empty required field refuses it before anything is written, what a
 * completed record sends goes out once, and one change is one revision. It
 * writes to people, so a person applies it: no application, job, scheduled
 * action or flow completes a submission without a press.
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

// Runs $body in a process of its own over the product's functions that check,
// complete, write and undo; what they call beyond that writes its name to
// $log. $site holds the stored record: complete, answers by field id, the
// name of the field that is hidden, whether the form has e-mails to send.
function workspace_change_form_complete_test_run($body)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php');
$log = array();
$site = array('complete' => 0, 'answers' => array('1' => 'Ada', '2' => ''), 'hidden' => array(), 'sends' => array('visitor' => true, 'staff' => 2, 'campaigns' => true, 'flow' => '', 'fee_page' => false));

function said($what) { $GLOBALS['log'][] = $what; }
function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function h($text) { return htmlspecialchars((string) $text); }
function ws_change_log($text) { said('log'); }
function check_if_pretty_urls_are_enabled($page_id) { return true; }
function ws_cp_form_write($record, $files) { said('file'); }
function db_items($sql) { return array(array('id' => 5, 'name' => 'Cover')); }
function update_submitted_form_address_name($id) { said('address name'); }
function pg_email_one_spelling($text) { return $text; }
function pg_submitted_form_field_caption($field) { return $field['name']; }
function pg_submitted_form_quick_stored_fields($id, $page_id)
{
	return array('fields' => array(
		array('id' => 1, 'name' => 'Full name', 'type' => 'text box', 'required' => 1),
		array('id' => 2, 'name' => 'City', 'type' => 'text box', 'required' => 1),
		array('id' => 3, 'name' => 'Note', 'type' => 'text box', 'required' => 0),
		array('id' => 5, 'name' => 'Cover', 'type' => 'file upload', 'required' => $GLOBALS['site']['cover'] ?? 0),
		array('id' => 6, 'name' => 'I wrote this', 'type' => 'check box', 'required' => $GLOBALS['site']['statement'] ?? 0),
	), 'stored' => $GLOBALS['site']['answers'] + array('5' => ''));
}
function pg_submitted_form_statements($page_id) { return pg_submitted_form_statements_of(pg_submitted_form_quick_stored_fields(4, $page_id)['fields'], array(6 => 1)); }
function pg_submitted_form_rule_hidden($page_id, $id, $given = array()) { return $GLOBALS['site']['hidden']; }
function pg_submitted_form_completing_sends($page_id, $id, $contact_id, array $given = array()) { return $GLOBALS['site']['sends']; }
function pg_submitted_form_take_complete($id)
{
	$took = !$GLOBALS['site']['complete'];
	$GLOBALS['site']['complete'] = 1;
	said($took ? 'taken' : 'not taken');

	return $took;
}
function pg_record_revision_before($id) { return array('id' => $id); }
function pg_record_revision_after($id, $before, $source, $user_id) { said('revision ' . $source); }
function pg_form_status_keep($id, $code, $before, $after) { said('status ' . (int) $before . ' ' . (int) $after); }
function pg_submitted_form_completed_actions($page_id, $id, $contact_id) { said('sent ' . $contact_id); }
function ws_keeper_publishes_silently($user_id, $id) { return !empty($GLOBALS['site']['keeper']); }
function pg_tr_records_saved($page_id, $user_id) { said('translated'); }
function pg_record_sender($id) { return array('user_id' => 9); }
function pg_record_sender_leave($id) { $GLOBALS['site']['contact'] = 88; said('sender left'); return array(); }
function ws_account_username($id) { return "person " . (int) $id; }
function pg_record_sender_texts($left, $name) { return array('warning' => 'It left.'); }
function pg_record_sender_fee_notices($left, $may) { return array(); }
function ws_change_form_address_changes($record, $values) { return true; }
function db_value($sql)
{
	if (strpos($sql, 'contact_id') !== false) {
		return $GLOBALS['site']['contact'] ?? 77;
	}

	return (strpos($sql, 'form_data') !== false) ? 5 : 'x';
}
function db_q($sql, $values = array()) { return db($sql); }
function db($sql)
{
	if (strpos($sql, 'form_data') !== false) {
		said('answer');
	} elseif (preg_match("/complete = '([01])'/", $sql, $found)) {
		$GLOBALS['site']['complete'] = (int) $found[1];
		said('forms complete ' . $found[1]);
	} else {
		said('forms');
	}

	return true;
}

function take($file, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . $file));

	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new RuntimeException($name . '() is not in ' . $file);
		}

		eval(preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^;]*;$/m', '', $found[0]));
	}
}

take('/includes/fn/submitted_form_list_edit.php', array('pg_submitted_form_quick_missing', 'pg_submitted_form_complete_missing', 'pg_submitted_form_statements_of', 'pg_submitted_form_complete'));
take('/includes/workspace/changes.php', array('ws_change_write_form', 'ws_change_value'));
take('/includes/workspace/change_form_complete.php', array('ws_change_form_finishes', 'ws_change_form_completes', 'ws_change_form_given', 'ws_change_form_left', 'ws_change_form_file_road', 'ws_change_form_complete_refusal', 'ws_change_form_complete_warning'));
take('/includes/workspace/change_picture.php', array('ws_cp_job_picture', 'ws_cp_form_given'));

function record($complete = 0)
{
	return array('id' => 4, 'page_id' => 6, 'contact_id' => 77, 'reference_code' => 'ABC', 'complete' => $complete,
		'__answers' => array('Full name' => 'Ada', 'City' => '', 'Note' => ''),
		'__answer_kinds' => array('Full name' => array('id' => 1, 'type' => 'text box'), 'City' => array('id' => 2, 'type' => 'text box'), 'Note' => array('id' => 3, 'type' => 'text box')));
}
function write($values, $complete = 0) { return ws_change_write_form(array('id' => 3), 'update', record($complete), $values); }

$out = array();
PHP
	. "\n" . $body . "\necho json_encode(\$out + array('log' => \$log, 'site' => \$site));");
}

function test_change_form_complete_refuses_an_empty_required_field()
{
	$got = workspace_change_form_complete_test_run('
		$values = array("complete" => true, "answers" => array("Full name" => "Ada", "City" => "", "Note" => "New"));
		$out["proposed"] = ws_change_form_complete_refusal(record(), $values);
		$out["written"] = write($values);');

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same('City is required.', $got['proposed'] ?? $got, 'refused when it is proposed, in the screen\'s words');
	pg_assert_same(array(false, 'City is required.'), array($got['written']['ok'], $got['written']['error']), 'and when it is written');
	pg_assert_same(array(), $got['log'], 'nothing is written: no answer, no status, no revision');
}

function test_change_form_complete_counts_the_answers_given_with_it()
{
	$got = workspace_change_form_complete_test_run('
		$values = array("complete" => true, "answers" => array("Full name" => "Ada", "City" => "Ankara", "Note" => ""));
		$out["proposed"] = ws_change_form_complete_refusal(record(), $values);
		$out["emptied"] = ws_change_form_complete_refusal(record(), array("complete" => true, "answers" => array("Full name" => "", "City" => "Ankara", "Note" => "")));
		$out["written"] = write($values);');

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same('', $got['proposed'] ?? $got, 'the last required field filled by the change itself');
	pg_assert_same('Full name is required.', $got['emptied'], 'an answer the change empties is empty');
	pg_assert_true($got['written']['ok'], 'written');
	pg_assert_same('To open the submission again, use Convert Incomplete on its own screen.', $got['written']['notice'], 'its result says where it is opened again');
	pg_assert_same(array('taken', 'answer', 'address name', 'forms complete 1', 'revision workspace', 'status 0 1', 'sent 77', 'translated', 'log'), $got['log'],
		'the answers are stored before the record is sent, in one revision');
}

function test_change_form_complete_counts_the_file_given_with_it()
{
	$got = workspace_change_form_complete_test_run('
		$site["cover"] = 1;
		$values = array("complete" => true, "answers" => array("City" => "Ankara"));
		$file = function ($id) use ($values) { return $values + array("files" => array("Cover" => array("id" => $id, "name" => "a.jpg"))); };
		$out["none"] = ws_change_form_complete_refusal(record(), $values);
		$out["taken_off"] = write($file(0));
		$out["refused_log"] = $log;
		$out["proposed"] = ws_change_form_complete_refusal(record(), $file(9));
		$out["written"] = write($file(9));');

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same('Cover is required.', $got['none'] ?? $got, 'a required file nobody gave');
	pg_assert_same('Cover is required.', $got['taken_off']['error'], 'one the change takes off is empty');
	pg_assert_same(array(), $got['refused_log'], 'and the file is not touched where completing is refused');
	pg_assert_same('', $got['proposed'], 'the file the change gives fills its field');
	pg_assert_true($got['written']['ok'], 'written');
	pg_assert_same(array('taken', 'file', 'answer', 'address name', 'forms complete 1', 'revision workspace', 'status 0 1', 'sent 77', 'translated', 'log'), $got['log'],
		'the file is stored before the record is sent, in the same revision');
}

function test_change_form_complete_sends_once()
{
	$raced = workspace_change_form_complete_test_run('
		$site["complete"] = 1;
		$out["written"] = write(array("complete" => true, "answers" => array("City" => "Ankara")));');

	if ($raced === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_true($raced['written']['ok'] ?? $raced, 'completed by somebody else meanwhile: the answers are still kept');
	pg_assert_same(array('not taken', 'answer', 'address name', 'forms complete 1', 'revision workspace', 'translated', 'log'), $raced['log'], 'and nothing is sent a second time');

	$already = workspace_change_form_complete_test_run('$out["written"] = write(array("complete" => true), 1);');
	pg_assert_same(array(), array_values(array_filter($already['log'], function ($line) {
		return (strpos($line, 'sent') === 0) || ($line === 'taken');
	})), 'a record complete already sends nothing');
}

// The Site keeper puts a record it made on the site: the same status, revision
// and languages, and nothing that writes to people.
function test_change_form_complete_sends_nothing_for_the_keepers_own_record()
{
	$got = workspace_change_form_complete_test_run('
		$site["keeper"] = true;
		$out["written"] = write(array("complete" => true, "answers" => array("City" => "Ankara")));');

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_true($got['written']['ok'] ?? $got, 'completed');
	pg_assert_same(array('taken', 'answer', 'address name', 'forms complete 1', 'revision workspace', 'status 0 1', 'translated', 'log'), $got['log'], 'no e-mail, no campaign');
}

function test_change_form_complete_sends_to_the_account_that_stays()
{
	$got = workspace_change_form_complete_test_run('
		$out["written"] = write(array("complete" => true, "remove_sender" => true, "answers" => array("City" => "Ankara")));');

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_contains("\nIt left.", $got['written']['notice'] ?? '', 'the sender\'s leaving is still said');
	pg_assert_true(array_search('sender left', $got['log'], true) < array_search('sent 88', $got['log'], true), 'the sender leaves first, and the contact is read again');
}

function test_change_form_incomplete()
{
	$back = workspace_change_form_complete_test_run('$site["complete"] = 1; $out["written"] = write(array("complete" => false), 1);');

	if ($back === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same(array('forms complete 0', 'revision workspace', 'status 1 0', 'log'), $back['log'] ?? $back, 'set back to incomplete as before');
	pg_assert_same('', $back['written']['notice'], 'and says nothing of a completion');
}

// The writer as it stands, with its own loads: nothing beside it has loaded
// the file that keeps the change of status.
function test_change_form_incomplete_loads_what_keeps_the_status()
{
	$back = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php');
$log = array();
function said($what) { $GLOBALS['log'][] = $what; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return (string) $text; }
function db($sql) { said(strtok(trim($sql), ' ')); return true; }
function pg_record_revision_before($id) { return array(); }
function pg_record_revision_after($id, $before, $source, $user_id) { said('revision'); }
function pg_audit($action, $type, $id, $before, $after, $label) { said($label . ' ' . $before['complete'] . ' ' . $after['complete']); return true; }
function ws_change_log($text) { said('log'); }
PHP
		. "\n" . pg_test_function_source('ws_change_write_form') . "\n"
		. 'echo json_encode(array("written" => ws_change_write_form(array("id" => 3), "update", array("id" => 4, "reference_code" => "ABC", "complete" => 1), array("complete" => false)), "log" => $log));');

	if ($back === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same(array('UPDATE', 'revision', 'ABC 1 0', 'log'), $back['log'] ?? $back, 'written, kept in the audit trail, and brought to its end');
	pg_assert_same(true, $back['written']['ok'] ?? null, 'the change is applied');
}

function test_change_form_complete_card_line()
{
	$got = workspace_change_form_complete_test_run('
		$line = function ($values, $complete = 0) { return ws_change_form_complete_warning("update", record($complete), $values); };
		$out["back"] = $line(array("complete" => false), 1);
		$out["lines"] = array($line(array("complete" => true)), $line(array("complete" => false)), $line(array("answers" => array("City" => "x"))), $line(array("complete" => true), 1));
		$site["sends"] = array("visitor" => false, "staff" => 1, "campaigns" => false, "flow" => "", "fee_page" => false);
		$out["staff"] = $line(array("complete" => true));
		$site["sends"]["flow"] = "maybe";
		$out["staff, perhaps a flow"] = $line(array("complete" => true));
		$site["sends"]["staff"] = 0;
		$out["perhaps a flow"] = $line(array("complete" => true));
		$site["sends"] = array("visitor" => true, "staff" => 0, "campaigns" => true, "flow" => "sure", "fee_page" => false);
		$out["flow"] = $line(array("complete" => true));
		$site["sends"]["fee_page"] = true;
		$out["all of them"] = $line(array("complete" => true));
		$site["sends"] = array("visitor" => false, "staff" => 0, "campaigns" => false, "flow" => "maybe", "fee_page" => true);
		$out["the fee product"] = $line(array("complete" => true));
		$site["sends"] = array("visitor" => false, "staff" => 0, "campaigns" => false, "flow" => "", "fee_page" => false);
		$out["none"] = $line(array("complete" => true));
		$new = function ($values) { return ws_change_form_complete_warning("create", null, $values); };
		$out["new"] = array($new(array("form_id" => 6)), $new(array("complete" => true)), $new(array("complete" => false)));');

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same(array('Completing it writes to people. 1 e-mail goes to the visitor. 1 e-mail goes to 2 staff addresses. The form\'s automatic campaigns start.', '', '', ''), $got['lines'] ?? $got,
		'said of a change that completes, and of no other: how many, to whom, no address');
	pg_assert_same('It is set back to incomplete. Nothing is sent.', $got['back']);
	pg_assert_same('Completing it writes to people. 1 e-mail goes to a staff address.', $got['staff']);
	pg_assert_same('Completing it writes to people. 1 e-mail goes to the visitor. The form\'s automatic campaigns start. An automation flow e-mails the visitor.', $got['flow'], 'each said once');
	pg_assert_same($got['flow'] . ' The e-mail of the fee\'s product goes to the visitor.', $got['all of them']);
	pg_assert_same('Completing it writes to people. The e-mail of the fee\'s product goes to the visitor. An automation flow may e-mail the visitor.', $got['the fee product']);
	pg_assert_same('Completing it writes to people. 1 e-mail goes to a staff address. An automation flow may e-mail the visitor.', $got['staff, perhaps a flow']);
	pg_assert_same('An automation flow may e-mail the visitor.', $got['perhaps a flow'], 'its boxes decide, so nothing is promised');
	pg_assert_same('', $got['none'], 'nor of a form with none to send');
	pg_assert_same(array('It is added as complete. No notification e-mail goes out.', 'It is added as complete. No notification e-mail goes out.', ''), $got['new'], 'a new one says that none goes out, but for one saved for later');
}

// $form: the form's row; $stored: what the queries for the staff an answer
// names, the sender's address and the campaigns give; owed: a fee without an
// order yet; payment: the state of the record's fee order.
function test_change_form_completing_sends()
{
	$got = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php');
function db_item($sql) { return $GLOBALS['form']; }
function db_value($sql) { return $GLOBALS['stored']['campaigns']; }
function db_values($sql) { return array('8'); }
function db_items($sql)
{
	return (strpos($sql, 'form_data') !== false) ? $GLOBALS['stored']['answered'] : array(array('form_field_id' => '7', 'value' => 'Sales', 'email_address' => 'sales@example.com, A@example.com'));
}
function pg_cf_option_answer_sql($page_id) { return '1'; }
function pg_form_finish_staff_owed($page_id, $id, $given) { return $GLOBALS['stored']['owed'] ? array('fee' => array('product_id' => 9)) : null; }
function pg_typed_fee_mails_page($id, $fee, $given) { return $GLOBALS['stored']['fee_page'] && ($fee['product_id'] === 9); }
function pg_form_payment_record($id) { return $GLOBALS['stored']['payment'] ? array('state' => $GLOBALS['stored']['payment']) : null; }
function get_submitter_email_address($id) { return $GLOBALS['stored']['address']; }
function pg_submitted_form_flow_mails($page_id) { return $GLOBALS['stored']['flow']; }
function pg_submitted_form_fee_flow_mails($id, $fee, $given) { return ($fee['product_id'] === 9) ? $GLOBALS['stored']['fee_flow'] : ''; }
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php'));
preg_match('/^function pg_submitted_form_completing_sends\(.*?^\}/ms', $source, $found);
eval($found[0]);
$out = array();
$named = array('form_field_id' => '7', 'email_address' => 'sales@example.com');
foreach (array(
	'staff' => array(array('administrator_email' => 1, 'administrator_email_to_email_address' => 'a@example.com')),
	'no draft kept' => array(array('save' => 0, 'administrator_email' => 1, 'administrator_email_to_email_address' => 'a@example.com')),
	'off' => array(array('enabled' => 0, 'administrator_email' => 1, 'administrator_email_to_email_address' => 'a@example.com')),
	'staff, copied' => array(array('administrator_email' => 1, 'administrator_email_to_email_address' => 'a@example.com', 'administrator_email_bcc_email_address' => 'c@example.com'), array(), array('7' => 'Sales')),
	'staff of no answer' => array(array('administrator_email' => 1)),
	'staff of an answer' => array(array('administrator_email' => 1), array('answered' => array($named))),
	'that answer changed' => array(array('administrator_email' => 1), array('answered' => array($named)), array('7' => 'Other')),
	'staff of a given answer' => array(array('administrator_email' => 1), array(), array('7' => 'Sales')),
	'sender without an address' => array(array('submitter_email' => 1)),
	'sender' => array(array('submitter_email' => 1), array('address' => 'b@example.com')),
	'sender given' => array(array('submitter_email' => 1), array(), array('8' => 'b@example.com')),
	'campaign' => array(array(), array('campaigns' => 1)),
	'campaign of nobody' => array(array(), array('campaigns' => 1), array(), 0),
	'fee owed' => array(array('administrator_email' => 1, 'administrator_email_to_email_address' => 'a@example.com'), array('owed' => true)),
	'fee owed, a campaign' => array(array(), array('owed' => true, 'campaigns' => 1)),
	'fee order unpaid, a campaign' => array(array(), array('payment' => 'unpaid', 'campaigns' => 1)),
	'fee paid, a campaign' => array(array(), array('payment' => 'paid', 'campaigns' => 1)),
	'flow' => array(array(), array('flow' => 'sure', 'address' => 'b@example.com'), array(), 0),
	'flow, sender given' => array(array(), array('flow' => 'maybe'), array('8' => 'b@example.com')),
	'flow, sender without an address' => array(array(), array('flow' => 'sure')),
	'flow, a form that is off' => array(array('enabled' => 0), array('flow' => 'sure', 'address' => 'b@example.com')),
	'flow, no draft kept' => array(array('save' => 0), array('flow' => 'sure', 'address' => 'b@example.com')),
	'flow, fee owed' => array(array('submitter_email' => 1), array('flow' => 'sure', 'address' => 'b@example.com', 'owed' => true, 'campaigns' => 1)),
	'fee owed, its page' => array(array('submitter_email' => 1), array('address' => 'b@example.com', 'owed' => true, 'fee_page' => true)),
	'fee owed, its page, a form that is off' => array(array('enabled' => 0), array('owed' => true, 'fee_page' => true)),
	'fee not owed, its page' => array(array(), array('payment' => 'unpaid', 'fee_page' => true)),
	'fee owed, a flow on its order' => array(array(), array('owed' => true, 'fee_flow' => 'sure')),
	'fee owed, a flow that may, a form that is off' => array(array('enabled' => 0), array('owed' => true, 'fee_flow' => 'maybe')),
	'fee owed, no draft kept, a flow on its order' => array(array('save' => 0), array('owed' => true, 'fee_flow' => 'sure')),
	'fee not owed, a flow on its order' => array(array(), array('payment' => 'unpaid', 'fee_flow' => 'sure')),
	'fee owed, the form\'s flow may, its order\'s does' => array(array(), array('owed' => true, 'address' => 'b@example.com', 'flow' => 'maybe', 'fee_flow' => 'sure')),
	'fee owed, the form\'s flow does, its order\'s may' => array(array(), array('owed' => true, 'address' => 'b@example.com', 'flow' => 'sure', 'fee_flow' => 'maybe')),
	'fee owed, the form\'s flow has no address' => array(array(), array('owed' => true, 'flow' => 'sure', 'fee_flow' => 'maybe')),
) as $name => $case) {
	$form = $case[0] + array('enabled' => 1, 'save' => 1, 'submitter_email' => 0, 'administrator_email' => 0, 'administrator_email_to_email_address' => '', 'administrator_email_bcc_email_address' => '');
	$stored = ($case[1] ?? array()) + array('answered' => array(), 'address' => '', 'campaigns' => 0, 'owed' => false, 'payment' => '', 'flow' => '', 'fee_page' => false, 'fee_flow' => '');
	$sends = pg_submitted_form_completing_sends(6, 4, $case[3] ?? 77, $case[2] ?? array());
	$out[$name] = ($sends['visitor'] ? 'visitor ' : '') . $sends['staff'] . ($sends['campaigns'] ? ' campaigns' : '') . (($sends['flow'] !== '') ? ' flow ' . $sends['flow'] : '') . ($sends['fee_page'] ? ' fee page' : '');
}
echo json_encode(array_diff($out, array('0')));
PHP
	);

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same(array(
		'staff' => '1',
		'staff, copied' => '3',
		'staff of an answer' => '1',
		'staff of a given answer' => '2',
		'sender' => 'visitor 0',
		'sender given' => 'visitor 0',
		'campaign' => '0 campaigns',
		'fee paid, a campaign' => '0 campaigns',
		'flow' => '0 flow sure',
		'flow, sender given' => '0 flow maybe',
		'flow, fee owed' => '0 flow sure',
		'fee owed, its page' => '0 fee page',
		'fee owed, its page, a form that is off' => '0 fee page',
		'fee owed, a flow on its order' => '0 flow sure',
		'fee owed, a flow that may, a form that is off' => '0 flow maybe',
		'fee owed, no draft kept, a flow on its order' => '0 flow sure',
		'fee owed, the form\'s flow may, its order\'s does' => '0 flow sure',
		'fee owed, the form\'s flow does, its order\'s may' => '0 flow sure',
		'fee owed, the form\'s flow has no address' => '0 flow maybe',
	), $got, 'what a completed record sends, an address counted once; the e-mails and campaigns of an owed fee wait for its payment, a flow does not');
}

// What a live flow on the order of a fee says: a Condition on a value the start
// is known to tell is answered, any other leaves it possible.
function test_change_form_completing_fee_flow()
{
	$got = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WS_STEP_TRIGGER', '@trigger');
function e($text) { return addslashes($text); }
function pg_flows_enabled() { return true; }
function pg_schema_has($table, $column = '') { return true; }
function pg_user_enabled_sql($alias) { return ''; }
function db_values($sql) { return array(); }
function db_item($sql) { return array('id' => '36', 'name' => 'DL1', 'short_description' => ' Entry fee '); }
function db_items($sql)
{
	$rows = array();
	foreach ($GLOBALS['flows'] as $graph) {
		if (strpos($sql, '"' . $graph['nodes'][0]['config']['event'] . '"') !== false) { $rows[] = array('graph' => json_encode($graph)); }
	}
	return $rows;
}
function pg_typed_fee_answers($id, $given) { return $given; }
function pg_typed_fee_payer($answers) { return array('email_address' => $answers['mail'] ?? 'a@example.com'); }
function ws_flow_condition_value_holds($rule, $values)
{
	preg_match('/trigger\\.([a-z_]+)/', $rule['ref'], $match);
	$is = $values[WS_STEP_TRIGGER][$match[1]];
	return array('holds' => ($rule['op'] === 'empty') ? ($is === '') : ($is === $rule['value']));
}
function ws_flow_edge_takes($on, $outcome) { return ($on === 'always') || ($on === $outcome); }
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php'));
$code = '';
foreach (array('pg_submitted_form_event_flow_mails', 'pg_submitted_form_flow_graph_told', 'pg_submitted_form_fee_flow_mails') as $name) {
	preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $found);
	$code .= $found[0] . "\n";
}
eval($code);
// $boxes: a Condition's [field, op, value], or the kind of another box, by id.
$flow = function (array $edges, array $boxes = array(), $event = 'order.created', array $mail = array()) {
	$nodes = array(array('id' => 's', 'kind' => 'event', 'config' => array('event' => $event)));
	foreach ($boxes as $id => $box) {
		$nodes[] = is_array($box)
			? array('id' => $id, 'kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{' . $box[0] . '}}', 'op' => $box[1], 'value' => $box[2] ?? '')))
			: array('id' => $id, 'kind' => $box, 'config' => array());
	}
	$nodes[] = array('id' => 'm', 'kind' => 'email', 'config' => $mail + array('recipient' => 'record_person', 'to' => '', 'purpose' => 'info', 'page_id' => 0));
	$arrows = array();
	foreach ($edges as $edge) { $arrows[] = array('from' => $edge[0], 'to' => $edge[1], 'on' => $edge[2] ?? 'next'); }
	return array('nodes' => $nodes, 'edges' => $arrows);
};
$line = array(array('s', 'm'));
$yes = array(array('s', 'c'), array('c', 'm', 'yes'));
$no = array(array('s', 'c'), array('c', 'm', 'no'));
$product = 'order.product_ordered';
$out = array();
foreach (array(
	'no flow' => array(),
	'a placed order' => array($flow($line)),
	'an ordered product' => array($flow($line, array(), $product)),
	'another event' => array($flow($line, array(), 'order.shipped')),
	'staff' => array($flow($line, array(), 'order.created', array('recipient' => 'typed', 'to' => 'office@example.com'))),
	'a new sale alone' => array($flow($yes, array('c' => array('trigger.follows_kind', 'empty')))),
	'an exchange alone' => array($flow($yes, array('c' => array('trigger.follows_kind', 'eq', 'exchange')))),
	'this product' => array($flow($yes, array('c' => array('trigger.product_id', 'eq', '36')), $product)),
	'its name' => array($flow($yes, array('c' => array('trigger.product_name', 'eq', 'Entry fee')), $product)),
	'another product' => array($flow($yes, array('c' => array('trigger.product_id', 'eq', '35')), $product)),
	'any but another product' => array($flow($no, array('c' => array('trigger.product_id', 'eq', '35')), $product)),
	'however it answered' => array($flow(array(array('s', 'c'), array('c', 'm', 'always')), array('c' => array('trigger.product_id', 'eq', '35')), $product)),
	'two answers' => array($flow(array(array('s', 'c'), array('c', 'd', 'yes'), array('d', 'm', 'yes')), array('c' => array('trigger.product_id', 'eq', '36'), 'd' => array('trigger.follows_kind', 'empty')), $product)),
	'the second is no' => array($flow(array(array('s', 'c'), array('c', 'd', 'yes'), array('d', 'm', 'yes')), array('c' => array('trigger.product_id', 'eq', '36'), 'd' => array('trigger.follows_kind', 'eq', 'exchange')), $product)),
	'its number' => array($flow($yes, array('c' => array('trigger.order_number', 'eq', '36')))),
	'a product of a placed order' => array($flow($yes, array('c' => array('trigger.product_id', 'eq', '36')))),
	'a value another box reads' => array($flow(array(array('s', 'r'), array('r', 'c', 'done'), array('c', 'm', 'yes')), array('r' => 'record_get', 'c' => array('node.r.total', 'eq', '5')))),
	'a wait' => array($flow(array(array('s', 'w'), array('w', 'm', 'done')), array('w' => 'delay'))),
	'a wait behind a no' => array($flow(array(array('s', 'c'), array('c', 'w', 'yes'), array('w', 'm', 'done')), array('c' => array('trigger.follows_kind', 'eq', 'exchange'), 'w' => 'delay'))),
	'a wait beside a yes' => array($flow(array(array('s', 'w'), array('w', 'm', 'done')), array('w' => 'delay')), $flow($line, array(), $product)),
) as $name => $flows) {
	$out[$name] = pg_submitted_form_fee_flow_mails(4, array('product_id' => 36));
}
$flows = array($flow($line));
$out['no address'] = pg_submitted_form_fee_flow_mails(4, array('product_id' => 36), array('mail' => ''));
$out['no address that can be written to'] = pg_submitted_form_fee_flow_mails(4, array('product_id' => 36), array('mail' => 'by phone'));
$out['no graph'] = pg_submitted_form_flow_graph_told(null, array()) === array('nodes' => array(), 'edges' => array()) ? '' : 'a graph';
echo json_encode(array_filter($out));
PHP
	);

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same(array(
		'a placed order' => 'sure',
		'an ordered product' => 'sure',
		'a new sale alone' => 'sure',
		'this product' => 'sure',
		'its name' => 'sure',
		'any but another product' => 'sure',
		'however it answered' => 'sure',
		'two answers' => 'sure',
		'its number' => 'maybe',
		'a product of a placed order' => 'maybe',
		'a value another box reads' => 'maybe',
		'a wait' => 'maybe',
		'a wait beside a yes' => 'sure',
	), $got);
}

// Which flows are a form's own, and whether they mail its sender for certain.
function test_change_form_completing_flow()
{
	$got = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php'));
preg_match('/^function pg_submitted_form_flow_graph\(.*?^\}/ms', $source, $found);
eval($found[0]);
$flow = function ($page_id, array $mail = array(), $between = '', $event = 'form.submitted') {
	$nodes = array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => $event, 'page_id' => $page_id)),
		array('id' => 'mail', 'kind' => 'email', 'config' => $mail + array('recipient' => 'record_person', 'to' => '', 'purpose' => 'info', 'page_id' => 0)));
	$edges = array(array('from' => 'start', 'to' => 'mail', 'on' => 'done'));
	if ($between !== '') {
		$nodes[] = array('id' => 'between', 'kind' => $between, 'config' => array());
		$edges = array(array('from' => 'start', 'to' => 'between', 'on' => 'done'), array('from' => 'between', 'to' => 'mail', 'on' => 'yes'));
	}
	return json_decode(json_encode(array('nodes' => $nodes, 'edges' => $edges)), true);
};
$staff = array('recipient' => 'typed', 'to' => 'office@example.com');
$out = array();
foreach (array(
	'this form' => $flow(6),
	'this form, its id as text' => $flow('6'),
	'another form' => $flow(7),
	'every form' => $flow(0),
	'a condition' => $flow(6, array(), 'condition'),
	'marketing' => $flow(6, array('purpose' => 'marketing')),
	'staff' => $flow(6, $staff),
	'a page that is gone' => $flow(6, array('page_id' => 71)),
	'another event' => $flow(6, array(), '', 'form.paid'),
	'no graph' => null,
) as $name => $graph) {
	$graph = pg_submitted_form_flow_graph($graph, 6);
	$out[$name] = pg_event_flow_mails_of($graph, 'form.submitted', array(), true) ? 'sure' : (pg_event_flow_mails_of($graph, 'form.submitted') ? 'maybe' : '');
}
echo json_encode(array_filter($out));
PHP
	);

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same(array(
		'this form' => 'sure',
		'this form, its id as text' => 'sure',
		'every form' => 'sure',
		'a condition' => 'maybe',
		'marketing' => 'maybe',
	), $got);
}

// The source of a function without its comments.
function workspace_change_form_complete_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return (string) preg_replace('~^\s*(//|\*|/\*).*$~m', '', implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1)));
}

function workspace_change_form_complete_test_row($action, array $values)
{
	return array('record_type' => 'form', 'action' => $action, 'record_id' => 4, 'fields' => json_encode(array_map(function ($name, $value) {
		return array('name' => $name, 'from' => '', 'to' => $value);
	}, array_keys($values), $values)));
}

function test_change_form_complete_is_irreversible()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	$types = ws_change_types();

	foreach (array('ws_change_tier', 'ws_assist_change_tier') as $tier) {
		pg_assert_same(3, $tier('form', 'update', array('complete'), $types), $tier . '(): a completed submission writes to people');
		pg_assert_same(3, $tier('form', 'update', array('answers', 'complete'), $types));
		pg_assert_same(3, $tier('form', 'create', array('form_id', 'answers'), $types), 'a new one is made complete');
		pg_assert_same(2, $tier('form', 'update', array('answers'), $types), 'answers alone reach nobody');
	}

	pg_assert_same(null, ws_agent_undo_reverse(workspace_change_form_complete_test_row('update', array('complete' => true)), $types), 'no Undo');
	pg_assert_same(null, ws_agent_undo_reverse(workspace_change_form_complete_test_row('update', array('answers' => 'x', 'complete' => true)), $types));
}

function test_change_form_finishes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');

	foreach (array(true, 1, '1', 'true', 'yes') as $yes) {
		pg_assert_true(ws_change_form_finishes('form', 'update', array('complete' => $yes)), json_encode($yes));
	}

	foreach (array(false, 0, '0', 'false', 'no') as $no) {
		pg_assert_same(false, ws_change_form_finishes('form', 'update', array('complete' => $no)), json_encode($no));
		pg_assert_same(false, ws_change_form_finishes('form', 'create', array('complete' => $no)), 'saved for later');
	}

	pg_assert_true(ws_change_form_finishes('form', 'create', array('form_id' => 6)), 'a new one is complete unless it says otherwise');
	pg_assert_same(false, ws_change_form_finishes('form', 'update', array('answers' => 'x')));
	pg_assert_same(false, ws_change_form_finishes('form', 'delete', array()));
	pg_assert_same(false, ws_change_form_finishes('order', 'update', array('complete' => true)), 'no other kind');
}

// Every way a change is written without a person's press.
function test_change_form_complete_waits_for_a_person()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	$types = ws_change_types();
	$row = 'workspace_change_form_complete_test_row';

	// An application's proposal.
	pg_assert_same(false, ws_agent_applies_at_once(array($row('update', array('complete' => true))), 3, $types));
	pg_assert_same(false, ws_agent_applies_at_once(array($row('create', array('form_id' => 6))), 3, $types));
	pg_assert_true(ws_agent_applies_at_once(array($row('update', array('complete' => false))), 3, $types), 'set back to incomplete, it sends nothing');
	$apply = workspace_change_form_complete_test_source('ws_change_apply');
	$gate = strpos($apply, "(\$by_kind !== '') && (\$type === 'form')");
	pg_assert_true(($gate !== false) && (strpos($apply, 'ws_change_form_row_finishes($change)') > $gate) && (strpos($apply, 'ws_change_form_row_finishes($change)') < strpos($apply, 'UPDATE ws_ai_changes')), 'nor when a job\'s time ends: refused before the change is taken');

	// A job proposes it at most.
	pg_assert_true(ws_change_form_waits('form', 'update', array('complete')));
	pg_assert_true(ws_change_form_waits('form', 'create', array()));
	pg_assert_same(false, ws_change_form_waits('form', 'update', array('answers')));
	pg_assert_contains('ws_change_form_waits(', workspace_change_form_complete_test_source('ws_assist_gate'));

	// The writer itself, for whatever runs by itself; a person's approval of
	// the change passes it.
	foreach (array(array('update', array('id' => 4, 'complete' => 0), array('complete' => true)), array('create', null, array('form_id' => 6))) as $case) {
		$written = ws_change_write(array('id' => 3), 'form', $case[0], $case[1], $case[2], true);
		pg_assert_same(array(false, ws_change_form_job_refusal()), array($written['ok'], $written['error']), $case[0]);
	}

	// The person decides it themselves.
	pg_assert_contains('ws_change_form_row_finishes($change)', workspace_change_form_complete_test_source('ws_api_proposal_decision_gate'));
	pg_assert_contains('ws_step_change_asks_person($approval)', workspace_change_form_complete_test_source('ws_api_approvals_decide'));
}

function test_change_form_complete_by_a_flow_or_a_scheduled_action()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	$action = array('type' => 'change', 'record' => 'form', 'action' => 'update', 'id' => 4, 'fields' => array('complete' => true));

	pg_assert_true(ws_scheduled_completes_form($action));
	pg_assert_same(false, ws_scheduled_completes_form(array('fields' => array('answers' => 'x')) + $action));
	pg_assert_same(false, ws_scheduled_completes_form(array('type' => 'message') + $action));

	// A scheduled action is refused when it is saved, its follow-ups too, and
	// told the way that works; one kept from before asks at its hour
	// (tests/workspace_scheduled_ask_test.php).
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
	pg_assert_contains('use a flow with a “Change a record” box and choose the channel', ws_change_form_scheduled_refusal());
	pg_assert_same(2, substr_count($source, 'return $fail(ws_change_form_scheduled_refusal(),'));

	// A change box of anybody's flow asks; without a channel it is refused.
	pg_assert_contains("ws_scheduled_completes_form(\$check['action'])", workspace_change_form_complete_test_source('ws_step_check'));
	$asked = ws_step_change_ask_check(array('id' => 3), array('channel_id' => 0), $action);
	pg_assert_same(array(false, 'Completing a submitted form writes to people, so you are asked to approve it first: choose the channel to ask in.'), array($asked['ok'], $asked['error']));

	// Only the write that follows the approval says so to the writer.
	pg_assert_contains("array('approved' => true) + \$check['action']", workspace_change_form_complete_test_source('ws_step_change_approved_write'));
	pg_assert_contains("empty(\$action['approved']) ? true : 'approved'", workspace_change_form_complete_test_source('ws_scheduled_change'));
	pg_assert_same(false, strpos(workspace_change_form_complete_test_source('ws_scheduled_action_input'), "'approved'"), 'no setting of a box gives it');
}

// The statement a contributor makes ("I wrote this article myself").
function test_change_form_complete_leaves_a_statement_to_the_person()
{
	$got = workspace_change_form_complete_test_run('
		$site["statement"] = 1;
		$values = array("complete" => true, "answers" => array("City" => "Ankara"));
		$ours = array("by_assistant" => true) + record();
		$out["flow"] = ws_change_form_complete_refusal(record(), $values);
		$out["flow_written"] = write($values);
		$out["screen"] = pg_submitted_form_complete(array("id" => 4, "page_id" => 6, "complete" => 0), 3, "edit", array("given" => array("2" => "Ankara")));
		$out["proposed"] = ws_change_form_complete_refusal($ours, $values);
		$out["other"] = ws_change_form_complete_refusal($ours, array("complete" => true));
		$site["cover"] = 1;
		$out["file"] = ws_change_form_complete_refusal($ours, $values);
		$out["file_flow"] = ws_change_form_complete_refusal(array("complete" => 0) + record(), $values);
		unset($site["cover"]);
		$out["card"] = ws_change_form_complete_warning("update", $ours, $values);
		$out["flow_card"] = ws_change_form_complete_warning("update", record(), $values);
		$site["answers"]["6"] = "Yes";
		$out["ticked"] = ws_change_form_left($ours, $values);
		unset($site["answers"]["6"]);
		$out["written"] = ws_change_write_form(array("id" => 3), "update", $ours, $values);
		$out["again"] = ws_change_form_left(array("by_assistant" => true) + record(1), $values);');

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same('I wrote this is required.', $got['flow'] ?? $got, 'a flow is asked for it');
	pg_assert_same('I wrote this is required.', $got['flow_written']['error']);
	pg_assert_same('I wrote this is required.', $got['screen'], 'and Convert Complete');
	pg_assert_same('', $got['proposed'], 'an assistant is not');
	pg_assert_same('City is required.', $got['other'], 'another required field still stops it');
	pg_assert_same(array('Cover is required. Give one of the site\'s files by its id: files: {"Cover": {"id": FILE_ID}}.', 'Cover is required.'), array($got['file'], $got['file_flow']));
	pg_assert_contains('This required box stays empty, as nobody ticks it for another person: I wrote this', $got['card'], 'the waiting card names it');
	pg_assert_same(false, strpos($got['flow_card'], 'stays empty'), 'a flow\'s does not: it is asked for the box');
	pg_assert_same(array(), $got['ticked'], 'the person ticked it: nothing is left to say');
	pg_assert_same(array(true, array('6' => 'I wrote this')), array($got['written']['ok'], $got['written']['left']));
	pg_assert_same(1, count(array_keys($got['log'], 'answer')), 'the box is not written, only the city');
	pg_assert_same(array(), $got['again'], 'said once, when it completes');
}

function test_change_form_complete_says_the_statement_once()
{
	$apply = workspace_change_form_complete_test_source('ws_change_apply');
	pg_assert_same(1, substr_count($apply, "'box_left'"));
	pg_assert_contains("array('by_assistant')", str_replace("\$record['by_assistant'] = true", "array('by_assistant')", workspace_change_form_complete_test_source('ws_change_apply_record_check')));
	pg_assert_contains("\$record['by_assistant'] = !\$typed;", workspace_change_form_complete_test_source('ws_changes_input'), 'what a person typed or a flow holds is asked');
	pg_assert_contains("case 'box_left':", workspace_change_form_complete_test_source('ws_assist_record_sentence'));
}

function test_change_form_complete_doors()
{
	$changes = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$check = substr($changes, strpos($changes, "\n        case 'form':"), 3500);
	pg_assert_true(strpos($check, 'ws_change_form_complete_refusal(') !== false, 'asked when it is proposed and when it is applied');
	pg_assert_contains('ws_change_form_complete_warning(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php'), 'the card says it');
}

// The two templates whose contributors make it, read from their own forms.
function test_change_form_complete_statement_of_the_ready_templates()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php';

	foreach (array('pinegrap-news', 'pinegrap-magazine') as $template) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $template . '.php');
		$fields = array();
		$options = array();
		$names = array();

		foreach (_pg_cf_controls($tpl['widgets']['article_form']['tree'], 0) as $name => $control) {
			$id = count($fields) + 1;
			$fields[] = array('id' => $id, 'name' => $name, 'label' => '', 'type' => $control['type'], 'required' => (int) !empty($control['required']));
			$options[$id] = count((array) ($control['options'] ?? array()));
			$names[$id] = $name;
		}

		pg_assert_same(array('rights'), array_values(array_intersect_key($names, pg_submitted_form_statements_of($fields, $options))), $template);
	}

	// A choice of several and an optional box are no statement.
	$box = array('id' => 1, 'name' => 'diet', 'label' => 'Diet', 'type' => 'check box', 'required' => 1);
	pg_assert_same(array('1' => 'Diet'), pg_submitted_form_statements_of(array($box), array(1 => 1)));
	pg_assert_same(array(), pg_submitted_form_statements_of(array($box), array(1 => 4)));
	pg_assert_same(array(), pg_submitted_form_statements_of(array(array('required' => 0) + $box), array(1 => 1)));
	pg_assert_same(array(), pg_submitted_form_statements_of(array(array('type' => 'radio button') + $box), array(1 => 1)));
}
