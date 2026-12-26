<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a proposed change that completes a submitted form
 * (includes/workspace/change_form_complete.php, ws_change_write_form() in
 * changes.php): it completes through pg_submitted_form_complete(), so an
 * empty required field refuses it before anything is written, what a
 * completed record sends goes out once, and one change is one revision.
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
$log = array();
$site = array('complete' => 0, 'answers' => array('1' => 'Ada', '2' => ''), 'hidden' => array(), 'sends' => true);

function said($what) { $GLOBALS['log'][] = $what; }
function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function h($text) { return htmlspecialchars((string) $text); }
function ws_change_log($text) { said('log'); }
function check_if_pretty_urls_are_enabled($page_id) { return true; }
function update_submitted_form_address_name($id) { said('address name'); }
function pg_email_one_spelling($text) { return $text; }
function pg_submitted_form_field_caption($field) { return $field['name']; }
function pg_submitted_form_quick_stored_fields($id, $page_id)
{
	return array('fields' => array(
		array('id' => 1, 'name' => 'Full name', 'type' => 'text box', 'required' => 1),
		array('id' => 2, 'name' => 'City', 'type' => 'text box', 'required' => 1),
		array('id' => 3, 'name' => 'Note', 'type' => 'text box', 'required' => 0),
	), 'stored' => $GLOBALS['site']['answers']);
}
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
function pg_tr_records_saved($page_id, $user_id) { said('translated'); }
function pg_record_sender($id) { return array('user_id' => 9); }
function pg_record_sender_leave($id) { $GLOBALS['site']['contact'] = 88; said('sender left'); return array(); }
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

take('/includes/fn/submitted_form_list_edit.php', array('pg_submitted_form_quick_missing', 'pg_submitted_form_complete_missing', 'pg_submitted_form_complete'));
take('/includes/workspace/changes.php', array('ws_change_write_form'));
take('/includes/workspace/change_form_complete.php', array('ws_change_form_completes', 'ws_change_form_given', 'ws_change_form_complete_refusal', 'ws_change_form_complete_warning', 'ws_change_form_undo_notice'));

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
	pg_assert_same(array('taken', 'answer', 'address name', 'forms complete 1', 'revision workspace', 'status 0 1', 'sent 77', 'translated', 'log'), $got['log'],
		'the answers are stored before the record is sent, in one revision');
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

function test_change_form_complete_sends_to_the_account_that_stays()
{
	$got = workspace_change_form_complete_test_run('
		$out["written"] = write(array("complete" => true, "remove_sender" => true, "answers" => array("City" => "Ankara")));');

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same('It left.', $got['written']['notice'] ?? $got, 'the sender\'s leaving is still said');
	pg_assert_true(array_search('sender left', $got['log'], true) < array_search('sent 88', $got['log'], true), 'the sender leaves first, and the contact is read again');
}

function test_change_form_incomplete_and_undo()
{
	$back = workspace_change_form_complete_test_run('$site["complete"] = 1; $out["written"] = write(array("complete" => false), 1);');

	if ($back === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same(array('forms complete 0', 'revision workspace', 'status 1 0', 'log'), $back['log'] ?? $back, 'set back to incomplete as before');
	pg_assert_same('', $back['written']['notice'], 'a person\'s own change says nothing of e-mails');

	$undone = workspace_change_form_complete_test_run('
		$out["said"] = write(array("complete" => false, "__back" => true), 1)["notice"];
		$site["sends"] = false;
		$out["silent"] = write(array("complete" => false, "__back" => true), 1)["notice"];');
	pg_assert_same('What was sent when it was completed is not called back.', $undone['said'], 'the undo of a completion says what it leaves');
	pg_assert_same('', $undone['silent'], 'unless the form had nothing to send');

	// "Incomplete" undone: the record is complete again, as it was.
	$again = workspace_change_form_complete_test_run('
		$values = array("complete" => true, "__back" => true);
		$out["check"] = ws_change_form_complete_refusal(record(), $values);
		$out["warning"] = ws_change_form_complete_warning(record(), $values);
		$out["ok"] = write($values)["ok"];');
	pg_assert_same(array('', '', true), array($again['check'], $again['warning'], $again['ok']), 'put back without the check of a completion');
	pg_assert_same(array('forms complete 1', 'revision workspace', 'status 0 1', 'log'), $again['log'], 'and without sending');
}

function test_change_form_complete_card_line()
{
	$got = workspace_change_form_complete_test_run('
		$line = function ($values, $complete = 0) { return ws_change_form_complete_warning(record($complete), $values); };
		$out["lines"] = array($line(array("complete" => true)), $line(array("complete" => false)), $line(array("answers" => array("City" => "x"))), $line(array("complete" => true), 1));
		$site["sends"] = false;
		$out["none"] = $line(array("complete" => true));');

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same(array('Completing it sends the form\'s e-mails.', '', '', ''), $got['lines'] ?? $got, 'said of a change that completes, and of no other');
	pg_assert_same('', $got['none'], 'nor of a form with none to send');
}

// $form: the form's row; $stored: what the queries for the staff an answer
// names, the sender's address and the campaigns give; $owed: a fee is owed.
function test_change_form_completing_sends()
{
	$got = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function db_item($sql) { return $GLOBALS['form']; }
function db_value($sql) { return $GLOBALS['stored']['campaigns']; }
function db_values($sql) { return (strpos($sql, 'form_data') !== false) ? $GLOBALS['stored']['answered'] : array('8'); }
function db_items($sql) { return array(array('form_field_id' => '7', 'value' => 'Sales')); }
function pg_cf_option_answer_sql($page_id) { return '1'; }
function pg_form_finish_staff_owed($page_id, $id, $given) { return $GLOBALS['stored']['owed'] ? array('fee' => array()) : null; }
function get_submitter_email_address($id) { return $GLOBALS['stored']['address']; }
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php'));
preg_match('/^function pg_submitted_form_completing_sends\(.*?^\}/ms', $source, $found);
eval($found[0]);
$out = array();
foreach (array(
	'staff' => array(array('administrator_email' => 1, 'administrator_email_to_email_address' => 'a@example.com')),
	'no draft kept' => array(array('save' => 0, 'administrator_email' => 1, 'administrator_email_to_email_address' => 'a@example.com')),
	'off' => array(array('enabled' => 0, 'administrator_email' => 1, 'administrator_email_to_email_address' => 'a@example.com')),
	'staff of no answer' => array(array('administrator_email' => 1)),
	'staff of an answer' => array(array('administrator_email' => 1), array('answered' => array('7'))),
	'that answer changed' => array(array('administrator_email' => 1), array('answered' => array('7')), array('7' => 'Other')),
	'staff of a given answer' => array(array('administrator_email' => 1), array(), array('7' => 'Sales')),
	'sender without an address' => array(array('submitter_email' => 1)),
	'sender' => array(array('submitter_email' => 1), array('address' => 'b@example.com')),
	'sender given' => array(array('submitter_email' => 1), array(), array('8' => 'b@example.com')),
	'campaign' => array(array(), array('campaigns' => 1)),
	'campaign of nobody' => array(array(), array('campaigns' => 1), array(), 0),
	'fee owed' => array(array('administrator_email' => 1, 'administrator_email_to_email_address' => 'a@example.com'), array('owed' => true)),
	'fee owed, a campaign' => array(array('save' => 0), array('owed' => true, 'campaigns' => 1)),
) as $name => $case) {
	$form = $case[0] + array('enabled' => 1, 'save' => 1, 'submitter_email' => 0, 'administrator_email' => 0, 'administrator_email_to_email_address' => '', 'administrator_email_bcc_email_address' => '');
	$stored = ($case[1] ?? array()) + array('answered' => array(), 'address' => '', 'campaigns' => 0, 'owed' => false);
	$out[$name] = pg_submitted_form_completing_sends(6, 4, $case[3] ?? 77, $case[2] ?? array());
}
echo json_encode(array_keys(array_filter($out)));
PHP
	);

	if ($got === null) {
		return pg_assert_true(true, 'no second PHP here');
	}

	pg_assert_same(array('staff', 'staff of an answer', 'staff of a given answer', 'sender', 'sender given', 'campaign', 'fee owed, a campaign'), $got,
		'the forms a completed record of which sends an e-mail; those of an owed fee wait for its payment');
}

function test_change_form_complete_doors()
{
	$changes = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$check = substr($changes, strpos($changes, "\n        case 'form':"), 3500);
	pg_assert_true(strpos($check, 'ws_change_form_complete_refusal(') !== false, 'asked when it is proposed and when it is applied');
	pg_assert_true(strpos($changes, 'ws_change_form_complete_warning(') !== false, 'the card says it');

	$undo = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');
	pg_assert_true(strpos($undo, "\$back['undo'] = true;") !== false, 'an Undo is told from a new completion');
}
