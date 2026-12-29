<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a personal data erasure that can be finished
 * (includes/fn/privacy_erase_state.php): each section on its own, the ones
 * the person is found by last, what is kept, counted and said.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

function _privacy_erase_unfinished_run()
{
	static $got = null;

	if ($got === null) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_erase_unfinished_run.php') . ' 2>&1', $lines);
		$got = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($got), 'the run answers: ' . substr(implode(' ', $lines), 0, 500));
		$got = is_array($got) ? $got : array();
	}

	return $got;
}

/**
 * The tables a function and what it calls read, by FROM, JOIN and the names
 * a table variable may hold.
 */
function _privacy_erase_tables_read($start)
{
	$sources = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/fn/privacy*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/booking*.php'), array(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php')) as $file) {
		preg_match_all('/^function (\w+)\(.*?^\}$/ms', (string) pg_test_read_source($file), $found, PREG_SET_ORDER);

		foreach ($found as $function) {
			$sources[$function[1]] = preg_replace('~/\*.*?\*/|//[^\n]*~s', '', $function[0]);
		}
	}

	$seen = array();
	$tables = array();
	$queue = array($start);

	while ($queue) {
		$name = array_pop($queue);

		if (isset($seen[$name]) || !isset($sources[$name])) {
			continue;
		}

		$seen[$name] = true;
		preg_match_all('/\b(?:FROM|JOIN)\s+`?([a-z_]+)`?/', $sources[$name], $read);
		$tables = array_merge($tables, $read[1]);

		// "FROM " . $table: the names it may be.
		if (preg_match('/\b(?:FROM|JOIN)\s+`?["\']\s*\.\s*\$table/', $sources[$name]) && preg_match_all('/\$table = ([^;]+);/', $sources[$name], $set)) {
			preg_match_all("/'(ws_[a-z_]+|[a-z]+_[a-z_]+)'/", implode(' ', $set[1]), $names);
			$tables = array_merge($tables, $names[1]);
		}

		preg_match_all('/\b(\w+)\(/', $sources[$name], $calls);
		$queue = array_merge($queue, $calls[1]);
	}

	return array_values(array_unique($tables));
}

// What the person is found by goes last. An entry on a table the scope reads
// and without the mark would leave a second press nobody to find.
function test_privacy_erase_finders_carry_the_mark()
{
	$read = _privacy_erase_tables_read('pg_privacy_erase_scope');
	$checked = array();

	foreach (array('contacts', 'user', 'orders', 'forms', 'form_data', 'erp_accounts', 'audit_log', 'ws_wtable_rows', 'ws_wtable_row_bin') as $table) {
		pg_assert_true(in_array($table, $read, true), $table . ' is read by the scope');
	}

	foreach (pg_privacy_erase_tables() as $key => $spec) {
		// These rows are another record's, and only the lists in form_data
		// say so: their link to the person is cut before the lists go.
		if ($key === 'shared_rows') {
			pg_assert_same(array(0, 1), array((int) ($spec['last'] ?? 0), (int) (pg_privacy_erase_tables()['form_data']['last'] ?? 0)), 'cut before the lists go');
			continue;
		}

		if (in_array($spec['table'] ?? $key, $read, true)) {
			pg_assert_true((int) ($spec['last'] ?? 0) > 0, $key . ': the scope finds the person by its table, so it carries \'last\'');
			$checked[] = $key;
		}
	}

	pg_assert_true(count($checked) > 20, 'the entries are found');

	// Read by what fills the scope after it, for the sections found through
	// them.
	foreach (array('erp_audit_log', 'erp_bank_cash', 'erp_invoices', 'cart_quotes', 'ws_approval_guests', 'ws_flow_runs', 'user_passkeys') as $key) {
		pg_assert_true(!empty(pg_privacy_erase_tables()[$key]['last']), $key);
	}
}

function test_privacy_erase_order_of_the_marks()
{
	$order = array_flip(array_keys(pg_privacy_erase_order(pg_privacy_erase_tables())));

	// The notes are searched by the numbers the other two hold.
	pg_assert_true($order['invoice_vat_notes'] < min($order['order_vat_ids'], $order['subscription_vat_checks']), 'invoice_vat_notes');

	pg_assert_same(count(pg_privacy_erase_tables()), count($order), 'every entry once');

	// The record before the one that finds it.
	foreach (array('files' => 'record_revisions', 'form_data' => 'orders', 'erp_audit_log' => 'erp_accounts', 'site_log' => 'audit_log', 'sms_outbox' => 'bookings', 'volunteer_documents' => 'volunteers', 'chat_messages' => 'chat_conversations',
		'public_addresses' => 'cart_quotes', 'erp_bank_ledger' => 'erp_bank_cash', 'orders' => 'contacts', 'bookings' => 'user', 'contacts' => 'privacy_requests', 'user' => 'privacy_requests',
		'ws_own_lines' => 'ws_channels', 'ws_guest_sessions' => 'ws_channels', 'ws_channels' => 'ws_guests', 'ws_guests' => 'contacts') as $first => $then) {
		pg_assert_true($order[$first] < $order[$then], $first . ' before ' . $then);
	}
}

// Every entry made to fail in turn: a failed query, an undefined function, a
// refused statement its function went on after.
function test_privacy_erase_each_section_may_fail()
{
	$got = _privacy_erase_unfinished_run();
	$tables = pg_privacy_erase_tables();

	pg_assert_same(count($tables) + 4, count($got['entries'] ?? array()), 'every entry and the closing steps');
	pg_assert_same(array(1, true), array($got['whole']['mails'], $got['whole']['whole']), 'a whole erasure, one answer');
	pg_assert_same(count($tables), $got['whole']['entries'], 'each entry counted');
	pg_assert_same(array(), array_intersect(array('partial', 'left_sections', 'finished', 'answer'), array_keys($got['whole']['entry'])), 'its line says neither partial nor finished');

	foreach ($got['entries'] as $key => $row) {
		$entry = (strpos($key, ':') === false) ? $key : strstr($key, ':', true);

		pg_assert_same(array($entry), $row['failed'], $key . ': named');
		pg_assert_same(array(true, $entry), array($row['partial'], $row['left']), $key . ': the line says partial and which');
		pg_assert_false($row['counted'], $key . ': not counted before it is done');
		pg_assert_same(1, $row['kept'], $key . ': kept to be finished');
		pg_assert_true($row['rollback'], $key . ': an open transaction is undone');
		pg_assert_same(array(), $row['over'], $key . ': nothing after its mark runs');
		pg_assert_false(strpos($row['said'] . $row['state'], 'ora') !== false && preg_match('/dora/i', $row['said'] . $row['state']), $key . ': no person in what is kept or logged');

		if ($row['mark'] < 3) {
			pg_assert_same(array(2, 2), $row['roots'], $key . ': the contact and the account are still there');
		}

		if ($row['mark'] < 4) {
			pg_assert_same(0, $row['mails_first'], $key . ': no answer before it is whole');
		}

		if (empty($tables[$entry]['last']) && ($entry === $key) && !isset($tables[$key]['files'])) {
			pg_assert_true($row['beside'] >= $got['unmarked'] - 1, $key . ': the sections beside it ran');
		}

		pg_assert_same(array(true, true, 1, true, array()), array($row['whole'], $row['finished'], $row['mails'], $row['counts'], $row['left_rows']), $key . ': the second press finishes it, one answer, each row counted once');
	}
}

function test_privacy_erase_answer_goes_last_and_once()
{
	$got = _privacy_erase_unfinished_run();

	pg_assert_same(array('failed' => array('answer'), 'requests' => false, 'mails' => 1, 'whole' => true, 'once' => 1), $got['mail'], 'the request keeps the address until the answer has gone');
	pg_assert_same(array('rows' => 5, 'whole' => true, 'kept' => 0), $got['ended'], 'the rows of a section cut off are counted by the next run');
}

function test_privacy_erase_dry_run_calls_the_sections()
{
	$got = _privacy_erase_unfinished_run();

	pg_assert_same(array('cannot' => array('chat_messages'), 'failed' => array(), 'entries' => count(pg_privacy_erase_tables()), 'done' => array(), 'whole' => false, 'kept' => 0), $got['dry']);
}

function test_privacy_erase_retention_rule_leaves_its_row()
{
	$got = _privacy_erase_unfinished_run();

	pg_assert_same(array('failed' => array('ship_tos'), 'first' => array('shipment_labels'), 'second' => array('ship_tos', 'order_returns', 'orders'), 'whole' => true, 'kept' => 0), $got['rule'], 'the order stays a candidate and nothing is counted twice');

	// Every rule's own row carries the mark.
	foreach (pg_privacy_rules_catalogue() as $key => $rule) {
		foreach (pg_privacy_erase_tables() as $entry => $spec) {
			// No rule runs shared_rows on its own row: it is another record's.
			if (($entry !== 'shared_rows') && (($spec['table'] ?? $entry) === $rule['table'])) {
				pg_assert_true(!empty($spec['last']), $key . ': ' . $entry);
			}
		}
	}

	$counts = pg_privacy_rule_counts_add(pg_privacy_rule_counts(), array('skip' => '', 'tables' => array('shipment_labels' => array('action' => 'anonymise', 'rows' => 1)), 'failed' => array('ship_tos')));
	$counts = pg_privacy_rule_counts_add($counts, array('skip' => '', 'tables' => array(), 'failed' => array('ship_tos')));
	pg_assert_same(array('ship_tos' => 2), $counts['failed']);
	pg_assert_same(array('ship_tos' => 2), pg_privacy_rule_audit_entry('orders', array('period' => 10), $counts)['failed'], 'the pass\'s line');
	pg_assert_false(array_key_exists('failed', pg_privacy_rule_audit_entry('orders', array('period' => 10), pg_privacy_rule_counts())), 'none without a failure');

	$line = pg_tr_hold_language('en', function () { return pg_privacy_rule_failed_line('orders', array('ship_tos' => 2), 2); });
	pg_assert_contains(pg_tr_hold_language('en', function () { return pg_privacy_erase_labels()['ship_tos']; }), $line, 'the section by its name');
}

function test_privacy_erase_left_work_is_matched()
{
	$work = function (array $kept) { return pg_privacy_erase_work($kept); };
	$found = function (array $contacts, array $users, $meant = null) { return array('meant' => $meant, 'person' => array('contact_ids' => $contacts, 'user_ids' => $users)); };
	$works = array(
		'a' => $work(array('id' => 'a', 'request' => 12, 'contact_ids' => array(5), 'tokens' => array('t5'))),
		'b' => $work(array('id' => 'b', 'user_ids' => array(8), 'tokens' => array('t8'), 'choice' => array('people' => array('n1'), 'address_only' => false, 'number_only' => false))),
		'c' => $work(array('id' => 'c', 'tokens' => array('t9'))),
		'd' => $work(array('id' => 'd', 'contact_ids' => array(6), 'whole' => true)),
	);

	pg_assert_same($works['a'], pg_privacy_erase_left_match($works, $found(array(), array()), array(), '', 12), 'the request\'s');
	pg_assert_same($works['a'], pg_privacy_erase_left_match($works, $found(array(5), array()), array()), 'the contact\'s');
	pg_assert_same($works['b'], pg_privacy_erase_left_match($works, $found(array(), array(8)), array()), 'the account\'s');
	pg_assert_same(null, pg_privacy_erase_left_match($works, $found(array(77), array()), array('t8')), 'an address people were ticked for says nothing alone');
	pg_assert_same($works['c'], pg_privacy_erase_left_match($works, $found(array(), array()), array('t9')), 'an address of one person');
	pg_assert_same(null, pg_privacy_erase_left_match($works, $found(array(), array(), array('own' => array())), array('t9')), 'not for one of several');
	pg_assert_same(null, pg_privacy_erase_left_match($works, $found(array(6), array()), array()), 'a whole one is no longer left');
	pg_assert_same($works['c'], pg_privacy_erase_left_match($works, $found(array(), array()), array(), 'c'), 'opened by its id');

	pg_assert_true(pg_privacy_erase_needs_address($works['c'], array()), 'found by the address alone: typed again');
	pg_assert_false(pg_privacy_erase_needs_address($works['c'], array('t9')));
	pg_assert_false(pg_privacy_erase_needs_address($work(array('id' => 'e', 'tokens' => array('t9'), 'roots' => true)), array()), 'nothing is found by it any more');
	pg_assert_false(pg_privacy_erase_needs_address($work(array()), array()));
}

function test_privacy_erase_scope_keeps_the_ids()
{
	$scope = array('tokens' => array('t1'), 'emails' => array('dora@example.com'), 'phones' => array('905321112233'), 'order_ids' => array(3, '4'), 'form_ids' => array(), 'names' => array('Dora'), 'gone_form_ids' => array(9), 'kept_form_ids' => array(10));
	$ids = pg_privacy_erase_scope_ids($scope);
	pg_assert_same(array('order_ids' => array(3, 4), 'gone_form_ids' => array(9), 'kept_form_ids' => array(10)), $ids, 'numbers only');

	$again = pg_privacy_erase_scope_kept(array('tokens' => array(), 'order_ids' => array(4, 6), 'gone_form_ids' => array(10, 11), 'kept_form_ids' => array()), pg_privacy_erase_work(array('ids' => $ids, 'tokens' => array('t1'))));
	pg_assert_same(array(4, 6, 3), $again['order_ids']);
	$again_accounts = pg_privacy_erase_scope_kept(array('tokens' => array(), 'account_ids' => array(6, 7), 'left_account_ids' => array(5)), pg_privacy_erase_work(array('ids' => array('account_ids' => array(5), 'left_account_ids' => array(6)))));
	pg_assert_same(array(array(7, 5), array(6)), array($again_accounts['account_ids'], $again_accounts['left_account_ids']), 'nor does an account left out change sides');
	$older = pg_privacy_erase_scope_kept(array('tokens' => array(), 'account_ids' => array(6), 'left_account_ids' => array(5, 7)), pg_privacy_erase_work(array('ids' => array('account_ids' => array(5)))));
	pg_assert_same(array(array(6, 5), array(7)), array($older['account_ids'], $older['left_account_ids']), 'one begun before the accounts left out were kept: none is on both sides');
	pg_assert_same(array(11, 9), $again['gone_form_ids'], 'a submission that stays is not deleted by the next run');
	pg_assert_same(array(10), $again['kept_form_ids']);
	pg_assert_same(array('t1'), $again['tokens']);

	$empty = pg_privacy_erase_empty_scope(array('user_ids' => array(4), 'copied' => array('site_log' => array(4 => 'x'), 'import_reports' => array()), 'wtable_form_rows' => array(4 => array('name' => 'x')), 'meant' => array('own' => array('a'))));
	pg_assert_same(array('user_ids' => array(), 'copied' => array('site_log' => array(), 'import_reports' => array()), 'wtable_form_rows' => array(), 'meant' => null), $empty, 'nobody, with the same keys');
}

function test_privacy_erase_fediverse_account_is_said()
{
	pg_tr_hold_language('en', function () {
		$said = function (array $state, array $actors = array()) {
			return pg_privacy_erase_fediverse_text(pg_privacy_erase_work($state), $actors);
		};
		$own = 'erase it by its own address';
		pg_assert_contains($own, $said(array('id' => 'a')), 'a state from before the list was kept');
		pg_assert_contains('after the erasure began', $said(array('id' => 'a', 'fediverse' => 'listed')));
		pg_assert_same(array('', '', '', '', ''), array($said(array()), $said(array('id' => 'a', 'fediverse' => 'none')), $said(array('id' => 'a', 'request' => 3)),
			$said(array('id' => 'a'), array('https://social.example/users/dora')), $said(array('id' => 'a', 'fediverse' => 'listed'), array('https://social.example/users/dora'))));
	});
}

function test_privacy_erase_unfinished_is_said()
{
	pg_tr_hold_language('en', function () {
		$work = pg_privacy_erase_work(array('id' => 'a', 'request' => 3, 'failed' => array('files', 'chat_messages')));
		$labels = pg_privacy_erase_labels();
		pg_assert_contains($labels['files'] . ', ' . $labels['chat_messages'], pg_privacy_erase_left_text($work));
		pg_assert_contains('stopped before its end', pg_privacy_erase_left_text(pg_privacy_erase_work(array('id' => 'a'))));
		$unanswered = pg_privacy_erase_work(array('id' => 'a', 'request' => 3, 'roots' => true, 'failed' => array('answer')));
		pg_assert_contains('The answer has not been sent. The request keeps the address only to send it.', pg_privacy_erase_left_text($unanswered));
		pg_assert_contains('it may have gone', pg_privacy_erase_left_text(pg_privacy_erase_work(array('sending' => true))), 'the server stopped while it was sent');
		pg_assert_contains('finish without the answer', pg_privacy_request_answer_state($unanswered));
		pg_assert_contains('goes when everything is erased', pg_privacy_request_answer_state($work));
		pg_assert_contains('not sent again', pg_privacy_request_answer_state(pg_privacy_erase_work(array('mailed' => true))));
		pg_assert_contains('closed without an answer', pg_privacy_request_answer_state(pg_privacy_erase_work(array('unsent' => true))));
		pg_assert_same('', pg_privacy_erase_cannot_html(array()));
		pg_assert_contains(h($labels['files']), pg_privacy_erase_cannot_html(array('files')));

		$row = array('id' => 3, 'name' => 'Dora', 'email' => 'dora@example.com', 'kind' => 'erasure', 'status' => 'open', 'result' => '', 'received_at' => 1, 'due_at' => time() + 86400, 'assigned_name' => '');
		$cells = json_encode(pg_privacy_request_list_cells($row, pg_privacy_request_labels(), time(), array('a' => $work)));
		pg_assert_contains('Erasure not finished', $cells);
		pg_assert_contains('pg-tone-amber', $cells);
		pg_assert_false(strpos(json_encode(pg_privacy_request_list_cells($row, pg_privacy_request_labels(), time())), 'Erasure not finished') !== false);

		// The answer alone is missing: its row says so, and names nobody.
		$cells = json_encode(pg_privacy_request_list_cells($row, pg_privacy_request_labels(), time(), array('a' => $unanswered)));
		pg_assert_contains('Answer not sent', $cells);
		pg_assert_contains('Deleted customer', $cells);
		pg_assert_false(stripos($cells, 'dora') !== false, 'no name and no address');
		pg_assert_contains('Erasure not finished', json_encode(pg_privacy_request_list_cells(array('id' => 4) + $row, pg_privacy_request_labels(), time(), array('a' => pg_privacy_erase_work(array('request' => 3, 'siblings' => array(4)))))), 'a request answered together');

		$gathered = array('status' => 'ok', 'mode' => 'erase', 'work' => $work, 'lists' => array());
		pg_assert_same($work, pg_privacy_request_begun($gathered));
		pg_assert_same(null, pg_privacy_request_begun(array('work' => pg_privacy_erase_work()) + $gathered));

		$all = pg_privacy_erase_all_rows(array('files' => array('action' => 'delete', 'rows' => 1)), pg_privacy_erase_work(array('done' => array('files' => 2, 'orders' => 3))));
		pg_assert_same(array('files' => array('action' => 'delete', 'rows' => 3), 'orders' => array('action' => 'anonymise', 'rows' => 3)), $all, 'the answer says what is done and what is left');
	});
}

// The process ends at a point and the next one finishes: the same rows,
// refusals, names left and counts as an erasure in one go.
function test_privacy_erase_cut_off_and_finished()
{
	$cuts = _privacy_erase_unfinished_run()['cuts'] ?? array();
	$whole = $cuts['']['site'] ?? null;

	pg_assert_same(16, count($cuts));
	pg_assert_same(array(true, array('123', '456', '789'), array('contracts', 'products'), array(6)), array($whole['whole'], $whole['refusals'], $whole['names_left'], $whole['siblings']), 'in one go');

	foreach ($cuts as $point => $row) {
		pg_assert_true($row['cut'], $point . ': ended there');
		pg_assert_same($whole, $row['site'], $point . ': the same end');
		pg_assert_same(array(1, 'Hello Deleted customer'), array($row['lines'], $row['text']), $point . ': one line, the answer kept without the name');
		// Only where the server ended with the mail on its way is it unknown
		// whether it went, and the screen says so before it is sent again.
		pg_assert_same(($point === 'inside:answer') ? 2 : 1, $row['mails'], $point . ': the answers sent');
		pg_assert_same(in_array($point, array('before:answer', 'inside:answer'), true), $row['answer_left'], $point . ': the answer alone is missing');
		pg_assert_same($row['answer_left'], $row['sending'], $point . ': it may have gone');
		pg_assert_true($row['request'] || ($row['mails_before'] === 1), $point . ': the request keeps its address until the answer has gone');
	}

	foreach (array('before:watchers', 'before:consent', 'after:orders') as $point) {
		pg_assert_same(array(), $cuts[$point]['held'], $point . ': the person is still there');
	}

	pg_assert_same(array(5, 6), $cuts['before:answer']['held'], 'the requests nobody else reads');
}

function test_privacy_erase_finished_without_the_answer()
{
	pg_assert_same(array('goes' => false, 'left' => true, 'mails' => 0, 'whole' => true, 'said' => 'not_sent', 'still' => false), _privacy_erase_unfinished_run()['unsent'] ?? array());
}

// What is kept of a whole erasure goes with its closed request; one that is
// not whole stays to be finished, whatever its request says.
function test_privacy_erase_nothing_is_kept_of_a_closed_request()
{
	pg_assert_same(array('open' => 1, 'answered' => 0, 'kept' => 0, 'unfinished' => 1), _privacy_erase_unfinished_run()['closed'] ?? array());
}

// A request kept for its answer alone is read by nobody else.
function test_privacy_erase_held_request_is_read_by_nobody()
{
	$works = array('a' => pg_privacy_erase_work(array('request' => 3, 'siblings' => array(4), 'roots' => true)), 'b' => pg_privacy_erase_work(array('request' => 8)));
	$row = array('id' => '3', 'kind' => 'erasure', 'status' => 'open', 'name' => 'Dora', 'email' => 'dora@example.com', 'message' => 'I am Dora', 'answer' => 'Hello Dora', 'due_at' => 9);

	pg_assert_same(array('name' => '', 'email' => '', 'message' => '', 'answer' => '', 'id' => '3', 'kind' => 'erasure', 'status' => 'open', 'due_at' => 9), pg_privacy_request_held($row, $works, ''));
	pg_assert_same('', pg_privacy_request_held(array('id' => '4') + $row, $works, '')['email'], 'one answered together');
	pg_assert_same('Dora', pg_privacy_request_held(array('id' => '8') + $row, $works, '')['name'], 'the person is not erased yet');
	pg_assert_same('Dora', pg_privacy_request_held(array('status' => 'answered') + $row, $works, '')['name'], 'a closed one is as it was closed');

	pg_assert_contains('AND NOT `id` IN (3, 4) ORDER BY', pg_privacy_export_requests_sql(array(), array(), array('dora@example.com'), null, array(3, 4)));
	pg_assert_same(false, strpos(pg_privacy_export_requests_sql(array(), array(), array('dora@example.com')), 'NOT'), 'none held');

	foreach (array('api_privacy_requests_list', 'api_privacy_request_read') as $name) {
		if (function_exists($name)) {
			pg_assert_contains('pg_privacy_request_held(', pg_test_function_source($name), $name);
		}
	}

	pg_assert_contains('pg_privacy_erase_held_requests()', pg_test_function_source('pg_privacy_address_names'), 'nor offered as a person of the address');
}

// The answer to an erased person that a server refuses: the site log says so
// without the address, also where the server's own answer repeats it.
function test_privacy_erase_refused_answer_leaves_no_address()
{
	$log = "550 <Dora@Example.com> unknown\nTo: dora@example.com\n";

	pg_assert_same("550 <Deleted customer> unknown\nTo: Deleted customer\n", pg_mail_failure_unnamed($log, 'dora@example.com', array('unnamed' => 'Deleted customer')));
	pg_assert_same($log, pg_mail_failure_unnamed($log, 'dora@example.com', array()), 'any other mail');
	pg_assert_same($log, pg_mail_failure_unnamed($log, '', array('unnamed' => 'Deleted customer')));
	pg_assert_false(pg_mail_failure_body_shown(array('format' => 'plain_text', 'unnamed' => 'Deleted customer')), 'nor its text');
	pg_assert_contains("\$erase ? array('unnamed' => \$erased_word)", pg_test_function_source('pg_privacy_request_send'));
}

function test_privacy_erase_names_left_of_every_run()
{
	$got = pg_privacy_erase_names_left(
		array('products' => array('rows' => 3, 'more' => true, 'ids' => array(8, 9, 10)), 'site_log' => array('rows' => 1, 'more' => false, 'goes' => 500, 'ids' => array())),
		array('products' => array('rows' => 1, 'more' => false, 'ids' => array(9, 11)), 'contracts' => array('rows' => 1, 'more' => false, 'ids' => array(3)))
	);

	pg_assert_same(array('rows' => 3, 'more' => true, 'ids' => array(8, 9, 10, 11)), $got['products']);
	pg_assert_same(array('rows' => 1, 'more' => false, 'ids' => array(), 'goes' => 500), $got['site_log']);
	pg_assert_same(array('rows' => 1, 'more' => false, 'ids' => array(3)), $got['contracts']);
}

function test_privacy_erase_request_is_answered_when_whole()
{
	$send = pg_test_function_source('pg_privacy_request_send');
	$before = function ($first, $then, $message) use ($send) {
		pg_assert_true((strpos($send, $first) !== false) && (strpos($send, $first) < strpos($send, $then)), $message);
	};

	$before('pg_privacy_erase_turn()', 'pg_privacy_request_get(', 'one at a time, the request read again');
	$before("UPDATE privacy_requests SET answer = ?", '$operator, true,', 'the text is kept first');
	$before("if (\$done['status'] !== 'ok') {", "'closed_at' => time()", 'not closed before it is whole');
	$before('$close($sibling', '$close($request', 'the request it is finished from closes last');
	$before('$close($request', 'pg_privacy_erase_forget(', 'forgotten once closed');
	pg_assert_contains("return 'begun';", $send, 'one under way is not refused');
	pg_assert_contains('pg_privacy_erase_turn()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/privacy_erase.php'), 'nor over another from the erase screen');
}

// The functions and screens of pinegrap/ that call a function of
// includes/fn/privacy_erase_state.php, each with whether it loads the file
// itself: array('file function' => bool).
function _privacy_erase_unfinished_callers()
{
	$file = 'privacy_erase_state.php';
	preg_match_all('/^function (\w+)/m', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $names);
	$names = array_flip($names[1]);
	$callers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $path) {
		$path = (string) $path;

		if ((substr($path, -4) !== '.php') || (basename($path) === $file) || (strpos($source = (string) file_get_contents($path), 'pg_privacy_erase') === false)) {
			continue;
		}

		$in = '';
		$depth = 0;
		$calls = array();
		$loads = array();
		$tokens = token_get_all($source);

		foreach ($tokens as $i => $token) {
			if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
				$depth++;
			} elseif ($token === '}') {
				$in = (--$depth === 0) ? '' : $in;
			} elseif (is_array($token) && ($token[0] === T_FUNCTION) && ($depth === 0) && is_array($tokens[$i + 2]) && ($tokens[$i + 2][0] === T_STRING)) {
				$in = $tokens[$i + 2][1];
			} elseif (is_array($token) && in_array($token[0], array(T_STRING, T_CONSTANT_ENCAPSED_STRING), true)) {
				// A callback is named in a string.
				$calls += isset($names[trim($token[1], '\'"')]) ? array($in => true) : array();
				$loads += (strpos($token[1], '/' . $file) !== false) ? array($in => true) : array();
			}
		}

		foreach (array_keys($calls) as $caller) {
			$callers[str_replace('\\', '/', substr($path, strlen(PG_FUNCTIONS_DIR) + 1)) . ' ' . $caller] = isset($loads[$caller]) || isset($loads['']);
		}
	}

	return $callers;
}

// No general load brings the file (tests/request_memory_limit_test.php), so
// whoever calls into it loads it: the screens, the general job's retention
// rules, the Site API's list and a second press alike.
function test_privacy_erase_every_caller_loads_it()
{
	$callers = _privacy_erase_unfinished_callers();

	pg_assert_same(array(), array_keys(array_filter($callers, function ($loads) {
		return !$loads;
	})), 'each has its own require_once');

	foreach (array('privacy_erase.php ', 'includes/privacy_centre_requests.php ', 'includes/api/resources/privacy.php api_privacy_requests_list', 'includes/fn/privacy_retention.php pg_privacy_rules_run', 'includes/fn/privacy_retention.php pg_privacy_rule_one', 'includes/fn/privacy_requests.php pg_privacy_request_send', 'includes/fn/lone_box_people.php pg_lone_box_forget') as $caller) {
		pg_assert_true(isset($callers[$caller]), $caller . ' is among them');
	}
}

function test_privacy_erase_kept_text_drops_the_lone_lists_last()
{
	$kept = array('names_left' => array(), 'gifts' => array(), 'fediverse' => 'listed', 'ids' => array('order_ids' => array(1, 2), 'remote_comment_ids' => array(7), 'request_ids' => array(9)));
	$read = function (array $kept) {
		$json = pg_privacy_erase_kept_json($kept);
		pg_assert_true(strlen($json) <= 60000, 'it fits');

		return json_decode($json, true);
	};
	pg_assert_same($kept, $read($kept), 'a small state is kept whole');

	$many = $kept;
	$many['ids']['order_ids'] = range(100000, 110000);
	$got = $read($many);
	pg_assert_same(array('remote_comment_ids' => array(7), 'request_ids' => array(9)), $got['ids'], 'the orders are read again, these are not');
	pg_assert_same('listed', $got['fediverse']);

	$some = $kept;
	$some['ids'] += array('contact_ids' => range(1, 900), 'form_ids' => range(1, 500), 'number_sms_outbox_ids' => range(200000, 203000));
	$some['ids']['order_ids'] = range(1000000, 1008000);
	$got = $read($some);
	pg_assert_same(array_diff_key($some['ids'], array('order_ids' => 0)), $got['ids'], 'only the longest list goes');

	$some['ids']['form_ids'] = range(1000000, 1006000);
	$some['ids']['contact_ids'] = range(100000, 104000);
	$got = $read($some);
	pg_assert_same(array(array('remote_comment_ids', 'request_ids', 'contact_ids', 'number_sms_outbox_ids'), 'listed'), array(array_keys($got['ids']), $got['fediverse']), 'one after another until it fits, the contacts last');

	$many['ids']['remote_comment_ids'] = range(100000, 110000);
	$got = $read($many);
	pg_assert_same(array(array(), ''), array($got['ids'], $got['fediverse']), 'without its list the account is not known');
	pg_assert_same('none', $read(array('fediverse' => 'none') + $many)['fediverse'], 'no account was given');
}

// An event announced while the erasure runs waits in the webhooks' queue and
// with the flows, behind the sections that have been through them.
function test_privacy_erase_looks_again_before_the_contact_goes()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php';

	$again = array();

	foreach (pg_privacy_erase_steps(array(), array()) as $step) {
		if ($step[2] === 3) {
			$again[] = $step[0];
		}
	}

	pg_assert_same(array('webhook_queue', 'ws_events_in'), $again);

	$entries = pg_privacy_erase_flow_entries(pg_privacy_erase_tables());
	pg_assert_same(array(), array_diff(array('ws_events_in', 'ws_scheduled_queue', 'ws_flow_runs_open', 'ws_flow_runs'), $entries), 'events, starts and runs');
	pg_assert_false(in_array('contacts', $entries, true), 'nothing but what the flows hold');
}
