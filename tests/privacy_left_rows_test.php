<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an erasure lists beside the texts it cleans (bank
 * statements not read yet, accountant packs, site log lines with an address
 * or a user name) and for the events that wait in the webhook queue
 * (includes/fn/privacy_names_left.php, includes/fn/privacy_webhook_queue.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/privacy_copied_texts_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

// A statement whose columns are not chosen yet is read as the chosen lines
// are, whether it is a CSV's lines or a workbook's cells.
function test_privacy_left_unread_bank_statement()
{
	$csv = json_encode(array('csv' => array('Date;Words;Amount', '01.12.2026;EFT DEFNE ORNEK CANTA;50,00')), JSON_UNESCAPED_UNICODE);
	$cells = json_encode(array(array('01.12.2026', 'Havale Örnek Defne', 50)), JSON_UNESCAPED_UNICODE);
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('account_ids' => array(5)),
		'titles' => array('Defne Örnek'),
		'tables' => array('erp_bank_statements' => array(
			array('id' => 1, 'status' => 'mapping', 'raw_rows' => $csv),
			array('id' => 2, 'status' => 'mapping', 'raw_rows' => $cells),
			array('id' => 3, 'status' => 'mapping', 'raw_rows' => json_encode(array(array('01.12.2026', 'Defne Örnekçi', 1)), JSON_UNESCAPED_UNICODE)),
			array('id' => 4, 'status' => 'open', 'raw_rows' => null),
		)),
	));

	pg_assert_same(array(1, 2), array_map('intval', $out['left1']['bank_unread']['ids']), 'the two that name the person');
	pg_assert_same($csv, $out['now']['erp_bank_statements'][1], 'the bank\'s own words stay');
	pg_assert_contains('erp_bank_statement.php?id=2', $out['html1'], 'with a link to each');
}

// The same statement taken in again after an erasure adds no line twice:
// a line is known by its words, and neither the chosen lines nor the rows
// that still wait for their columns lose them.
function test_privacy_left_bank_statement_taken_in_again()
{
	if (!defined('PG_ERP_ENTRY')) {
		define('PG_ERP_ENTRY', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');

	$words = 'EFT DEFNE ORNEK CANTA';
	$file = array(array('2026-12-01', $words, 5000), array('2026-12-01', $words, 5000), array('2026-12-02', 'Havale Örnek Defne', -700));
	$hashes = function (array $rows) {
		$seen = array();

		return array_map(function ($row) use (&$seen) {
			return erp_bank_line_hash(2, $row[0], $row[2], $row[1], erp_bank_line_occurrence($seen, 2, $row[0], $row[2], $row[1]));
		}, $rows);
	};
	$lines = array();

	foreach ($file as $index => $row) {
		$lines[] = array('id' => $index + 1, 'statement_id' => 9, 'cash_account_id' => 2, 'doc_date' => $row[0], 'amount' => $row[2], 'description' => $row[1], 'status' => 'recorded', 'cash_id' => 11 + $index);
	}

	$out = privacy_copied_texts_test_run(array(
		'scope' => array('account_ids' => array(5)),
		'titles' => array('Defne Örnek'),
		'tables' => array(
			'erp_bank_statement_lines' => $lines,
			'erp_bank_statements' => array(array('id' => 10, 'status' => 'mapping', 'raw_rows' => json_encode($file, JSON_UNESCAPED_UNICODE))),
			'erp_cash_transactions' => array(array('id' => 11, 'cash_account_id' => 2, 'doc_date' => '2026-12-01', 'direction' => 'in', 'amount' => 5000, 'account_id' => 5, 'doc_type' => 'collection', 'doc_id' => 11, 'description' => $words)),
		),
	));

	$kept = array();

	foreach ($file as $index => $row) {
		$kept[] = array($row[0], $out['now']['erp_bank_statement_lines'][$index + 1], $row[2]);
	}

	pg_assert_same('Bank statement line', $out['now']['erp_cash_transactions'][11], 'the erasure ran: the payment lost the words');
	pg_assert_same($hashes($file), $hashes($kept), 'the lines taken in are known again');
	pg_assert_same($hashes($file), $hashes(erp_bank_statement_rows($out['now']['erp_bank_statements'][10], 'auto')), 'and so are those built from the waiting rows');
	pg_assert_same(3, count(array_unique($hashes($file))), 'each line by itself');
}

// A pack is on the list for a document, a payment or a balance of the
// person's account in it.
function test_privacy_left_accountant_packs()
{
	$pack = function ($id, $month) {
		return array('id' => $id, 'period_from' => '2026-' . $month . '-01', 'period_to' => '2026-' . $month . '-31');
	};
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('account_ids' => array(5)),
		'titles' => array('Defne Örnek'),
		'tables' => array(
			'erp_accountant_packages' => array($pack(1, '01'), $pack(2, '03'), $pack(3, '05'), $pack(4, '07'), $pack(5, '09'), $pack(6, '11')),
			'erp_invoices' => array(
				array('id' => 1, 'account_id' => 5, 'status' => 'issued', 'issue_date' => '2026-03-05', 'gib_number' => ''),
				array('id' => 2, 'account_id' => 5, 'status' => 'draft', 'issue_date' => '2026-09-05', 'gib_number' => ''),
				array('id' => 3, 'account_id' => 6, 'status' => 'issued', 'issue_date' => '2026-01-05', 'gib_number' => ''),
			),
			'erp_account_transactions' => array(
				array('id' => 1, 'account_id' => 5, 'direction' => 'debit', 'amount_base' => 900, 'doc_date' => '2026-03-05'),
				array('id' => 2, 'account_id' => 5, 'direction' => 'credit', 'amount_base' => 900, 'doc_date' => '2026-07-02'),
			),
			'erp_cash_transactions' => array(array('id' => 9, 'account_id' => 5, 'doc_date' => '2026-07-02', 'doc_type' => 'collection')),
		),
	));

	pg_assert_same(3, (int) $out['left1']['accountant_packs']['rows'], 'the document\'s month, one with a balance open, the payment\'s month');
	pg_assert_same(array(), $out['left1']['accountant_packs']['ids'], 'the packs have one screen');
	pg_assert_contains('erp_accountant.php?tab=packs', $out['html1']);
}

// The site log's lines that hold only the address or the user name stay and
// say when they are gone by themselves.
function test_privacy_left_site_log_address_and_user_name()
{
	$line = function ($id, $text, $user = 'ada', $at = 1000) {
		return array('log_id' => $id, 'log_description' => $text, 'log_user' => $user, 'log_timestamp' => $at);
	};
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('plain_emails' => array('defne@example.test')),
		'users' => array(array('user_username' => 'defne.o')),
		'tables' => array('log' => array(
			$line(1, 'user (defne.o) logged in', '', 86400 * 10),
			$line(2, 'mail to Defne@Example.test failed'),
			$line(3, 'mail to adefne@example.test failed'),
			$line(4, 'user (defne.ok) logged in'),
			$line(5, 'page (home) was viewed', 'defne.o'),
			$line(6, 'page (home) was viewed'),
		)),
	));

	$gone = 86400 * 10 + PG_PRIVACY_SITE_LOG_KEEP;
	pg_assert_same(array(3, $gone), array((int) $out['left1']['site_log']['rows'], (int) $out['left1']['site_log']['goes']), 'the three lines and the day of the last of them');
	pg_assert_same(array('rows' => 3, 'goes' => date('Y-m-d', $gone)), $out['entry1']['site_log'], 'the audit line keeps the day, no address');
	pg_assert_contains(date('Y-m-d', $gone), json_encode($out['entry1']) . $out['html1']);
	pg_assert_contains('log_timestamp < (UNIX_TIMESTAMP() - ' . PG_PRIVACY_SITE_LOG_KEEP . ')', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php'), 'the period is the log\'s own');
}

// The PDFs kept with the person's documents are named, each by its record.
function test_privacy_left_kept_pdfs()
{
	$file = function ($id, $type, $doc_id) {
		return array('id' => $id, 'name' => 'x.pdf', 'erp_doc_type' => $type, 'erp_doc_id' => $doc_id);
	};
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('account_ids' => array(5)),
		'titles' => array('Defne Örnek'),
		'tables' => array(
			'erp_invoices' => array(array('id' => 70, 'account_id' => 5, 'gib_number' => ''), array('id' => 71, 'account_id' => 6, 'gib_number' => '')),
			'erp_waybills' => array(array('id' => 70, 'account_id' => 6), array('id' => 71, 'account_id' => 5)),
			'erp_reconciliation_log' => array(array('id' => 3, 'account_id' => 5)),
			'files' => array($file(1, 'invoice', 70), $file(2, 'edoc', 70), $file(3, 'invoice', 71), $file(4, 'waybill', 70), $file(5, 'waybill', 71), $file(6, 'reconciliation', 3), $file(7, 'expense', 70), $file(8, '', 0)),
		),
	));
	$of = function ($kind) use ($out) {
		return array((int) $out['left1'][$kind]['rows'], array_map('intval', $out['left1'][$kind]['ids']));
	};

	pg_assert_same(array(2, array(70)), $of('kept_invoices'), 'the invoice and the provider\'s copy');
	pg_assert_same(array(1, array(71)), $of('kept_waybills'), 'the waybill');
	pg_assert_same(array(1, array(5)), $of('kept_letters'), 'the letter, by its account');
}

function privacy_left_test_event($id, $event, $data, $webhook_id = 3)
{
	return array('id' => $id, 'webhook_id' => $webhook_id, 'event' => $event, 'attempts' => 0, 'next_attempt_at' => 5,
		'payload' => json_encode(array('event' => $event, 'created_at' => '2026-12-01T10:00:00Z', 'data' => $data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

// An event still to be sent, or sent again, goes out without the person. It
// is theirs by a record, an address or a number, never by the name alone.
function test_privacy_webhook_queue_without_the_person()
{
	$rows = array(
		privacy_left_test_event(1, 'booking.created', array('id' => 418, 'user_id' => 0, 'name' => 'Defne Örnek', 'email' => 'Defne@example.test', 'status' => 'requested', 'service_name' => 'Haircut')),
		privacy_left_test_event(2, 'booking.created', array('id' => 419, 'user_id' => 0, 'name' => 'Defne Örnek', 'email' => 'other@example.test')),
		privacy_left_test_event(3, 'erp.account.created', array('id' => 5, 'title' => 'D. Örnek', 'tax_number' => '123', 'contact_id' => 0, 'currency' => 'TRY')),
		privacy_left_test_event(4, 'order.created', array('id' => 30, 'order_number' => '9', 'notes' => 'Ring at Defne')),
		privacy_left_test_event(5, 'queue.joined', array('id' => 1, 'contact_id' => 0, 'name' => 'Defne', 'phone' => '+90 532 111 22 33', 'email' => '')),
		privacy_left_test_event(6, 'workspace.task.fields_changed', array('id' => 7, 'title' => 'Call Defne Örnek, defne@example.test', 'fields' => new stdClass())),
		privacy_left_test_event(7, 'workspace.message.created', array('id' => 8, 'text' => 'Defne Örnek called')),
		privacy_left_test_event(8, 'erp.receipt.created', array('id' => 11, 'account_id' => 5, 'amount' => 5000, 'description' => 'EFT ORNEK DEFN')),
		privacy_left_test_event(9, 'order.shipped', array('id' => 30, 'order_number' => '9')),
		array('id' => 10, 'webhook_id' => 0, 'event' => 'x', 'attempts' => 2, 'next_attempt_at' => 0, 'payload' => '{"target":"t1","body":{"text":"Defne Örnek <defne@example.test> wrote"}}'),
		array('id' => 11, 'webhook_id' => 3, 'event' => 'x', 'attempts' => 0, 'next_attempt_at' => 5, 'payload' => 'not json'),
	);

	for ($id = 100; $id < 700; $id++) {
		$rows[] = privacy_left_test_event($id, 'customer.updated', array('id' => ($id === 699) ? 8 : $id, 'email' => ($id === 699) ? 'defne@example.test' : 'c' . $id . '@example.test'));
	}

	$out = privacy_copied_texts_test_run(array(
		'scope' => array('account_ids' => array(5), 'contact_ids' => array(8), 'order_ids' => array(30), 'emails' => array('defne@example.test'), 'plain_emails' => array('defne@example.test'), 'phones' => array('905321112233')),
		'contacts' => array(array('id' => 8, 'first_name' => 'Defne', 'last_name' => 'Örnek')),
		'tables' => array('api_webhook_queue' => $rows,
			'erp_bank_statement_lines' => array(array('id' => 1, 'statement_id' => 9, 'cash_account_id' => 2, 'doc_date' => '2026-12-01', 'amount' => 5000, 'description' => 'EFT ORNEK DEFN', 'status' => 'recorded', 'cash_id' => 11)),
			'erp_cash_transactions' => array(array('id' => 11, 'cash_account_id' => 2, 'doc_date' => '2026-12-01', 'direction' => 'in', 'amount' => 5000, 'account_id' => 5, 'doc_type' => 'collection', 'doc_id' => 11, 'description' => 'EFT ORNEK DEFN'))),
	));
	$now = $out['now']['api_webhook_queue'];
	$data = function ($id) use ($now) {
		return json_decode($now[$id], true)['data'];
	};

	pg_assert_same(array(1, 3, 4, 5, 6, 8, 10, 699), array_map('intval', $out['found1']['webhooks']), 'counted: the rows that change');
	pg_assert_same(array('id' => 418, 'user_id' => 0, 'name' => 'Deleted customer', 'email' => null, 'status' => 'requested', 'service_name' => 'Haircut'), $data(1), 'a booking');
	pg_assert_same($rows[1]['payload'], $now[2], 'somebody of the same name');
	pg_assert_same(array('Deleted customer', ''), array($data(3)['title'], $data(3)['tax_number']), 'a current account');
	pg_assert_same('', $data(4)['notes'], 'what the buyer wrote');
	pg_assert_same(array('', '', ''), array($data(5)['name'], $data(5)['phone'], $data(5)['email']), 'by the number');
	pg_assert_contains('"title":"Call Deleted customer, Deleted customer","fields":{}', $now[6], 'an address inside a text; an empty object stays one');
	pg_assert_same($rows[6]['payload'], $now[7], 'the name alone ties nothing');
	pg_assert_same('Bank statement line', $data(8)['description'], 'a payment\'s words from the bank');
	pg_assert_same($rows[8]['payload'], $now[9], 'an event that says nothing of them');
	pg_assert_contains('"text":"Deleted customer <Deleted customer> wrote"', $now[10], 'a chat message');
	pg_assert_same(null, $data(699)['email'], 'past the first pieces of a long queue');
	pg_assert_same(array(), $out['found2']['webhooks'], 'a second run changes nothing');

	foreach ($now as $id => $payload) {
		pg_assert_false(!in_array($id, array(2, 7), true) && (stripos($payload, 'defne') !== false), 'row ' . $id . ' sends nothing of them');
	}
}

// A number several people share ties no event until it is ticked.
function test_privacy_webhook_shared_number()
{
	$data = array('id' => 1, 'contact_id' => 0, 'name' => 'Ada', 'phone' => '905321112233');
	$scope = array('phones' => array('905321112233'), 'number_meant' => array('own' => array(), 'address_only' => false));

	pg_assert_false(pg_privacy_webhook_names_person('queue.joined', $data, $scope), 'not ticked');
	$scope['number_meant']['address_only'] = true;
	pg_assert_true(pg_privacy_webhook_names_person('queue.joined', $data, $scope), 'ticked');
	pg_assert_false(pg_privacy_webhook_is_phone('90532111223', array('905321112233')), 'the whole number');
}

// The sender reads an event's text after it has taken the row, and the
// erasure goes through the queue once more when the records are done.
function test_privacy_webhook_queue_and_the_sender()
{
	$run = pg_test_function_source('api_webhook_dispatch');
	pg_assert_true(strpos($run, 'mysqli_affected_rows') < strpos($run, 'SELECT payload FROM api_webhook_queue'), 'read after the claim');
	pg_assert_true(strpos($run, 'SELECT payload FROM api_webhook_queue') < strpos($run, 'api_webhook_deliver($row'), 'and before it is sent');
	pg_assert_true(strpos(pg_test_function_source('api_webhook_due_row_sql'), 'payload') === false, 'not before the claim');

	$erase = pg_test_function_source('pg_privacy_erase');
	pg_assert_true(strpos($erase, 'pg_privacy_erase_run($scope, true)') < strpos($erase, "_pg_privacy_erase_apply_webhook_queue('', array(), \$scope, '')"), 'once more after the records');
	pg_assert_true(in_array('webhook_queue', pg_privacy_rules_never_entries(), true), 'no retention rule reaches it');
}

// The uploaded file of an import still in use stays, listed with the day it
// goes by itself.
function test_privacy_left_import_files_in_use()
{
	$day = 86400;
	$made = strtotime('2026-12-01 12:00:00');
	$out = privacy_copied_texts_test_run(array(
		'scope'  => array('import_running_ids' => array(3), 'import_waiting_ids' => array(1, 2)),
		'tables' => array('imports' => array(
			array('id' => 1, 'status' => 'dry_run', 'report' => '', 'created_at' => $made, 'started_at' => 0),
			array('id' => 2, 'status' => 'uploaded', 'report' => '', 'created_at' => $made + $day, 'started_at' => 0),
			array('id' => 3, 'status' => 'running', 'report' => '', 'created_at' => $made, 'started_at' => $made),
			array('id' => 4, 'status' => 'done', 'report' => '', 'created_at' => $made, 'started_at' => $made),
		)),
	));
	$waiting = $out['left1']['import_files_waiting'];
	$running = $out['left1']['import_files_running'];

	pg_assert_same(array(array(1, 2), $made + 8 * $day), array(array_map('intval', $waiting['ids']), intval($waiting['goes'])), 'not started: a week after the last upload');
	pg_assert_same(array(3), array_map('intval', $running['ids']), 'the one that runs');
	pg_assert_true(abs(intval($running['goes']) - time() - 30 * $day) < 60, 'thirty days after an end today');
	pg_assert_contains('The file of an import is deleted 30 days after the import ends', $out['html1'], 'said as what it is');
	pg_assert_contains('import.php?id=3', $out['html1'], 'with a link');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
	pg_assert_same(array(PG_IMPORT_UNDO_DAYS * $day, PG_IMPORT_UNSTARTED_DAYS * $day), array(PG_PRIVACY_IMPORT_FILE_KEEP, PG_PRIVACY_IMPORT_WAIT_KEEP), 'the importer\'s own periods');
}
