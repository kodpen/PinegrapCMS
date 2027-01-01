<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the retention rule "Customer conversations" takes and what
 * it leaves (includes/fn/privacy_mail_conversations.php): the kinds, the
 * conversations it picks, the files kept elsewhere, and the invoices,
 * documents and accounting records it never reaches.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_mail_conversations.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_centre.php');

// The tables the module writes, with how: "DELETE ws_refs".
function privacy_mail_conversations_test_writes()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_mail_conversations.php');
	preg_match_all('/"(DELETE) FROM ([a-z_]+)|"(UPDATE) ([a-z_]+) SET|"(INSERT|REPLACE) INTO ([a-z_]+)/', $source, $found, PREG_SET_ORDER);
	$writes = array();

	foreach ($found as $match) {
		$match = array_values(array_filter(array_slice($match, 1)));
		$writes[$match[0] . ' ' . $match[1]] = true;
	}

	$writes = array_keys($writes);
	sort($writes);

	return $writes;
}

function test_privacy_mail_conversations_picked()
{
	$has = array('transport' => true, 'phone' => true, 'states' => true);

	pg_assert_same('', pg_privacy_mail_conversations_where(array(), 1000, $has), 'nothing ticked takes nothing');
	pg_assert_same('', pg_privacy_mail_conversations_where(array('fax'), 1000, $has), 'an unknown kind takes nothing');
	pg_assert_same('', pg_privacy_mail_conversations_where(array('mail'), 0, $has), 'no cutoff takes nothing');

	$where = pg_privacy_mail_conversations_where(array('sms', 'mail'), 1000, $has);
	pg_assert_contains("(GREATEST(ws_mail_conversations.last_in_at, ws_mail_conversations.last_out_at, ws_mail_conversations.created_at) < '1000')", $where, 'from the last message, theirs or ours');
	pg_assert_contains("IN ('mail', 'sms')", $where, 'the ticked kinds');
	pg_assert_contains("i.send_state IN ('queued', 'later')", $where, 'an answer that waits keeps the conversation');
	pg_assert_contains("i.send_state = 'draft' AND i.created_at >= '1000'", $where, 'a draft written since keeps it');
	pg_assert_false(strpos(pg_privacy_mail_conversations_where(array('mail'), 1000, array()), 'send_state') !== false, 'a site without send states');
	pg_assert_false(strpos($where, 'ws_mail_reminders') !== false, 'a site without reminders');
}

// Somebody snoozed it, or planned to come back to it: the day they set keeps
// it, and the period counts on from that day.
function test_privacy_mail_conversations_set_for_a_later_day_stays()
{
	$where = pg_privacy_mail_conversations_where(array('mail'), 1000, array('reminders' => true, 'plans' => true));
	pg_assert_contains("NOT EXISTS (SELECT 1 FROM ws_mail_reminders r WHERE r.conversation_id = ws_mail_conversations.id AND (r.due_at >= '1000'))", $where, 'a snooze or a reminder');
	pg_assert_contains("NOT EXISTS (SELECT 1 FROM ws_personal_plans p WHERE p.mail_conversation_id = ws_mail_conversations.id AND (p.starts_at >= '1000'))", $where, 'a plan');

	$has = pg_test_function_source('pg_privacy_mail_conversations_has');
	pg_assert_contains("pg_schema_has('ws_mail_reminders', 'due_at')", $has, 'asked of the site');
	pg_assert_contains("pg_schema_has('ws_personal_plans', 'mail_conversation_id')", $has, 'asked of the site');
}

function test_privacy_mail_conversations_kind()
{
	pg_assert_same("'mail'", pg_privacy_mail_conversation_kind_sql(array()), 'before SMS and WhatsApp all were e-mail');

	$sql = pg_privacy_mail_conversation_kind_sql(array('transport' => true, 'phone' => true));
	pg_assert_contains("IF(b.transport IN ('sms', 'whatsapp'), b.transport, 'mail')", $sql, 'by its mailbox');
	pg_assert_contains("w.rfc_message_id LIKE 'wamid.%'", $sql, 'a removed mailbox: WhatsApp by Meta\'s id');
	pg_assert_false(strpos(pg_privacy_mail_conversation_kind_sql(array('transport' => true)), 'customer_phone') !== false, 'no number column yet');
}

// A file that is also kept elsewhere stays there.
function test_privacy_mail_conversations_a_file_kept_elsewhere_stays()
{
	$files = array(array('id' => 1, 'name' => 'ring.jpg'), array('id' => 2, 'name' => 'order.pdf'), array('id' => 3, 'name' => 'page.png'));
	$going = pg_privacy_mail_files_going($files, array('2'), function ($file) {
		return $file['name'] === 'page.png';
	});
	pg_assert_same(array(1), array_column($going, 'id'), 'one a record holds and one a page shows stay');

	$kept = pg_test_function_source('_pg_privacy_mail_files_kept');
	pg_assert_contains("ref_type = 'file'", $kept, 'a file attached to a task or tagged in a note');
	pg_assert_contains('folder NOT IN (SELECT c.folder_id FROM ws_channels c)', $kept, 'a file moved to a folder of the team');

	$delete = pg_test_function_source('_pg_privacy_mail_files_delete');
	pg_assert_contains('pg_record_files_named($ids), _pg_privacy_mail_files_kept($ids)', $delete, 'both are asked');

	$body = pg_test_function_source('_pg_privacy_mail_conversation_delete');
	pg_assert_true(strpos($body, 'DELETE FROM ws_mail_items') < strpos($body, '_pg_privacy_mail_files_delete('), 'asked once the conversation holds them no more');
}

// A conversation is never a reason to remove an accounting document's file.
function test_privacy_mail_conversations_an_accounting_file_stays()
{
	pg_assert_contains("\" AND erp_doc_type = ''\"", pg_test_function_source('_pg_privacy_mail_files_delete'), 'the file of an issued invoice, delivery note or e-document');
}

// Everything the rule writes, in full: a new table here is a decision.
function test_privacy_mail_conversations_writes_only_the_conversation()
{
	$writes = privacy_mail_conversations_test_writes();

	pg_assert_same(array(
		'DELETE ws_mail_conversations', 'DELETE ws_mail_items', 'DELETE ws_refs', 'DELETE ws_voice',
		'UPDATE ws_ai_changes', 'UPDATE ws_ai_requests', 'UPDATE ws_message_forwards', 'UPDATE ws_messages', 'UPDATE ws_personal_plans', 'UPDATE ws_voice',
	), $writes, 'the tables it writes');
	pg_assert_contains("array('ws_mail_reads', 'ws_mail_reminders')", pg_test_function_source('_pg_privacy_mail_conversation_delete'), 'and the two read from a list');
}

function test_privacy_mail_conversations_no_invoice()
{
	foreach (privacy_mail_conversations_test_writes() as $write) {
		pg_assert_same(0, preg_match('/ (erp_invoices|erp_quotes|erp_waybills|invoice_\w+)$/', $write), $write);
	}

	pg_assert_same(array('ws_mail_conversations'), pg_privacy_rule_entries('conversations'), 'the rule has one entry');
}

function test_privacy_mail_conversations_no_order_document()
{
	foreach (privacy_mail_conversations_test_writes() as $write) {
		pg_assert_same(0, preg_match('/ (orders|order_\w+|forms|form_data)$/', $write), $write);
	}

	pg_assert_false(in_array('ws_mail_conversations', pg_privacy_rules_never_entries(), true), 'no rule reaches a never entry');
}

function test_privacy_mail_conversations_no_accounting_record()
{
	foreach (privacy_mail_conversations_test_writes() as $write) {
		pg_assert_same(0, preg_match('/ erp_\w+$/', $write), $write);
	}

	pg_assert_same(array(), array_intersect(pg_privacy_rule_entries('conversations'), pg_privacy_rules_never_entries()));
}

// Under the card only the suggestion Pinegrap AI wrote unasked goes.
function test_privacy_mail_conversations_suggestion_and_answers()
{
	$row = array('id' => 5, 'sender_kind' => 'app', 'sender_id' => 9, 'body' => "**Pinegrap AI suggestion** · Ring size\n\nThe customer asks");

	pg_assert_true(pg_privacy_mail_is_suggestion($row, 9, array()));
	pg_assert_false(pg_privacy_mail_is_suggestion($row, 9, array('5')), 'an answer somebody asked for');
	pg_assert_false(pg_privacy_mail_is_suggestion(array('sender_id' => 8) + $row, 9, array()), 'another application');
	pg_assert_false(pg_privacy_mail_is_suggestion(array('sender_kind' => 'user') + $row, 9, array()), 'a person');
	pg_assert_false(pg_privacy_mail_is_suggestion(array('body' => 'The ring is a size 14') + $row, 9, array()), 'a plain answer');
	pg_assert_false(pg_privacy_mail_is_suggestion($row, 0, array()), 'no Pinegrap AI on the site');
}

function test_privacy_mail_conversations_line_in_the_customers_channel()
{
	$names = array('Ada Deniz', 'ada@example.com', '');

	pg_assert_true(pg_privacy_mail_line_tells('Ada Deniz yazdı: Ring  size', $names, 'Ring  size') || pg_privacy_mail_line_tells('Ada Deniz yazdı: Ring size', $names, 'Ring  size'), 'spaces as the writer makes them');
	pg_assert_true(pg_privacy_mail_line_tells('E-mail from ada@example.com', $names, ''), 'no subject');
	pg_assert_false(pg_privacy_mail_line_tells('Ada Deniz placed an order', $names, 'Ring size'), 'another line about the customer');
	pg_assert_false(pg_privacy_mail_line_tells('Mert Kaya: Ring size', $names, 'Ring size'), 'somebody else');
	pg_assert_false(pg_privacy_mail_line_tells('Any line', array('', ''), ''), 'nobody named');
}

function test_privacy_mail_conversations_prepared_reply_loses_its_words()
{
	pg_assert_same(array('conversation_id' => 7, 'text' => '', 'more' => array('subject' => '', 'n' => '12')), json_decode(pg_privacy_mail_fields_emptied('{"conversation_id":7,"text":"Dear Ada","more":{"subject":"Ring","n":"12"}}'), true));
	pg_assert_same('', pg_privacy_mail_fields_emptied('broken'), 'unreadable: nothing is kept');
}

// The dry run also says what keeps words of the conversations.
function test_privacy_mail_conversations_dry_run_says_what_stays()
{
	pg_assert_same(array('tasks' => 0, 'answers' => 0), pg_privacy_mail_conversations_kept(''), 'nothing found, nothing kept');
	pg_assert_contains("\$result['kept'] = pg_privacy_mail_conversations_kept(\$where);", pg_test_function_source('pg_privacy_rule_dry_run'));

	$labels = pg_privacy_rules_labels();
	$counts = array('checked' => 3, 'changed' => 3, 'deleted' => array('ws_mail_conversations' => 3)) + pg_privacy_rule_counts();
	$effects = pg_privacy_centre_dry_run_effects(array('total' => 3, 'counts' => $counts, 'bases' => array('mail' => 2, 'sms' => 1), 'kept' => array('tasks' => 4, 'answers' => 0)), $labels['skips'], array(), $labels['bases'] + $labels['kinds'] + $labels['kept']);

	pg_assert_same(array('info', 'info', 'info', 'go', 'keep'), array_column($effects, 'kind'), 'the total, each kind, what goes, what stays');
	pg_assert_same(lang(array('string' => '{var:1}: {var:2}', 'vars' => array($labels['kinds']['mail'], pg_format_number(2, 0)))), $effects[1]['text'], 'e-mail by its own count');
	pg_assert_same(lang(array('string' => '{var:1}: {var:2}', 'vars' => array($labels['kept']['tasks'], pg_format_number(4, 0)))), $effects[4]['text'], 'the tasks that keep their text');
}

// A run is one Site Log line: the counts by kind and nothing of anybody.
function test_privacy_mail_conversations_run_is_one_log_line()
{
	$labels = pg_privacy_rules_labels()['kinds'];

	pg_assert_same('', pg_privacy_mail_conversations_log_line(array(), $labels), 'a run that took nothing says nothing');
	pg_assert_same(
		lang(array('string' => 'general job deleted the customer conversations past their period: {var:1}', 'vars' => array($labels['mail'] . ': ' . pg_format_number(12, 0) . ', ' . $labels['whatsapp'] . ': ' . pg_format_number(3, 0)))),
		pg_privacy_mail_conversations_log_line(array('whatsapp' => 3, 'sms' => 0, 'mail' => 12), $labels)
	);

	$one = array('skip' => '', 'kind' => 'mail', 'tables' => array('ws_mail_conversations' => array('action' => 'delete', 'rows' => 1)));
	$counts = pg_privacy_rule_counts_add(pg_privacy_rule_counts_add(pg_privacy_rule_counts(), $one), array('kind' => 'sms') + $one);
	pg_assert_same(array('mail' => 1, 'sms' => 1), $counts['kinds'], 'counted as they go');
	pg_assert_same(array('mail' => 1, 'sms' => 1), pg_privacy_rule_audit_entry('conversations', array('period' => 2), $counts)['kinds'], 'the audit line too');
	pg_assert_false(isset(pg_privacy_rule_audit_entry('chats', array('period' => 60), pg_privacy_rule_counts())['kinds']), 'no other rule has kinds');

	$run = pg_test_function_source('pg_privacy_rules_run');
	pg_assert_same(1, substr_count($run, 'pg_privacy_mail_conversations_log_line('), 'one line');
	pg_assert_true(strpos($run, 'if ($through) {') < strpos($run, 'pg_privacy_mail_conversations_log_line('), 'when the run is through, not at each pass');
}

// A pass that is cut off goes on from the last id done, with its counts.
function test_privacy_mail_conversations_pass_goes_on_from_its_cursor()
{
	$run = pg_test_function_source('pg_privacy_rules_run');

	pg_assert_contains("WHERE (id > '\" . (int) \$st['cursor'] . \"')", $run, 'past the last id done');
	pg_assert_contains("if (!\$st['started_at']) {", $run, 'only a new pass starts from nothing');

	$body = pg_test_function_source('_pg_privacy_mail_conversation_delete');
	preg_match_all('/db\("(\w+(?: FROM)? \w+|COMMIT)/', $body, $writes);
	pg_assert_same('START TRANSACTION', $writes[1][0], 'one cut off is left whole');
	pg_assert_same(array('DELETE FROM ws_mail_conversations', 'COMMIT'), array_slice($writes[1], -2), 'its own row last');
	pg_assert_true(strpos($body, '_pg_privacy_mail_files_delete(') < strpos($body, 'db("COMMIT")'), 'its files with it');
}

// What a message is copied into loses its text with it.
function test_privacy_mail_conversations_a_forward_loses_its_text()
{
	pg_assert_contains("UPDATE ws_message_forwards SET body = '\" . e(\$line) . \"', file_name = '' WHERE source_message_id", pg_test_function_source('_pg_privacy_mail_message_traces'), 'a forward shows the line');
}

// The card keeps neither the name nor the subject.
function test_privacy_mail_conversations_card_keeps_no_subject()
{
	pg_assert_contains("SET sender_id = 0, body = '\" . e(\$line) . \"', file_id = 0, file_name = ''", pg_test_function_source('_pg_privacy_mail_conversation_delete'));
}

// The general job's own line counts the records of the rules that write none:
// a run of the conversations alone leaves one line, its own.
function test_the_general_jobs_line_leaves_the_conversations_out()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	$from = strpos($source, '$privacy_rules_changed = 0;');
	$to = strpos($source, 'if ($privacy_rules_changed > 0)');
	pg_assert_true(($from !== false) && ($to > $from), 'the count stands before its line');
	$count = function (array $privacy_rules) use ($source, $from, $to) {
		eval(substr($source, $from, $to - $from));

		return $privacy_rules_changed;
	};
	$conversations = array('changed' => 3, 'kinds' => array('mail' => 2, 'sms' => 1));

	pg_assert_same(0, $count(array('conversations' => $conversations)), 'they have their own line');
	pg_assert_same(4, $count(array('conversations' => $conversations, 'carts' => array('changed' => 4))), 'another rule is counted');
	pg_assert_same(0, $count(array()), 'nothing done');
}
