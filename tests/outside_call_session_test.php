<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A panel page that asks an outside service holds only its own request: the
 * session is let go before the call, what the page leaves for the next screen
 * is written back after it, and what must not go out twice is kept from it by
 * a lock of its own.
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

/**
 * One request to a copy of the page (tests/helpers/outside_call_session_run.php).
 *
 * @return array|null error, answer, calls, lock_free, order, session; null
 *                    when PHP cannot be started again
 */
function outside_call_session_test_run($case, $lock = 'free', $token = 'form-token')
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/outside_call_session_run.php') . ' ' . escapeshellarg($case)
		. ' ' . escapeshellarg($lock) . ' ' . escapeshellarg($token) . ' 2>&1', $lines);
	$parts = explode('@@RESULT@@', implode("\n", $lines), 2);
	$result = isset($parts[1]) ? json_decode($parts[1], true) : null;

	pg_assert_true(is_array($result), $case . ' ran: ' . $parts[0]);

	if (!is_array($result)) {
		return null;
	}

	pg_assert_same('', $result['error'], $case . ': no fatal error');
	pg_assert_same('', trim($parts[0]), $case . ': no warning');
	pg_assert_same(($lock === 'gone') ? null : 'untouched', $result['session']['software']['cart'] ?? null, $case . ': the rest of the session stays');

	return $result;
}

/**
 * The notices a page left for the next screen of a form.
 */
function outside_call_session_test_notices($result, $form)
{
	return $result['session']['software']['liveforms'][$form][0]['notices'] ?? array();
}

function test_outside_call_session_free_and_notice_arrives()
{
	$pages = array(
		'marketplace_test'         => array('marketplace_settings', 'Connected to {var:1}.'),
		'marketplace_invoice_link' => array('marketplace_settings', 'The invoice link of order {var:1} was sent to {var:2}.'),
		'common_label'             => array('marketplace_settings', 'The shipping label of order {var:1} is kept with the order. Print it below or on the order screen.'),
		'mark_invoiced'            => array('marketplace_settings', 'Order {var:1} was marked invoiced on {var:2}.'),
		'webhook_register'         => array('marketplace_settings', 'Webhook registered. {var:1} now sends new orders to this site as they happen.'),
		'webhook_remove'           => array('marketplace_settings', 'Webhook removed. Orders are read every five minutes again.'),
		'claims_read'              => array('marketplace_settings', 'The returns could not be read: {var:1}'),
		'claim_approve'            => array('marketplace_settings', 'The return of order {var:1} was approved on {var:2}.'),
		'claim_reject'             => array('marketplace_settings', 'The rejection of the return of order {var:1} was sent to {var:2}. The marketplace decides on it; the next read of the returns shows its answer.'),
		'question_answer'          => array('marketplace_settings', 'The answer was sent to {var:1}. It is published after their review.'),
		'label'                    => array('view_order', 'The shipping label was created. Tracking number: {var:1}'),
		'label_question'           => array('view_order', 'Ask'),
		'label_cancel'             => array('view_order', 'The shipping label was cancelled.'),
		'label_bulk'               => array('view_orders', '{var:1} shipping label(s) were created.'),
		'label_pickup'             => array('view_orders', 'A pickup was booked for {var:1} label(s).'),
		'rates'                    => array('view_currencies', '{var:1} exchange rates were updated.'),
		'inbox'                    => array('erp_inbox', '{var:1} document(s) read from the provider, {var:2} of them new.'),
		'accounts_fetch'           => array('erp_account_sync', '{var:1} card(s) read from {var:2}, {var:3} of them new; {var:4} linked by tax number.'),
		'accounts_push'            => array('erp_account_sync', '{var:1} account(s) sent to {var:2}.'),
		'account_align'            => array('erp_account_sync_item', 'Written'),
		'feed_pull'                => array('edit_supplier_feed', 'A pull of this feed is running already.'),
		'whatsapp'                 => array('messages_templates', 'The templates were read from Meta: {var:1} added, {var:2} updated, {var:3} removed.'),
		'cloudflare'               => array('cloudflare', 'Cloudflare development mode updated to {var:1}.'),
		'marketplace_read'         => array('', ''),
		'marketplace_categories'   => array('', ''),
		'search_console'           => array('', ''),
	);

	foreach ($pages as $case => $expected) {
		if (($result = outside_call_session_test_run($case)) === null) {
			return;
		}

		pg_assert_same(1, $result['calls'], $case . ': the service is asked once');
		pg_assert_same(array(true), $result['lock_free'], $case . ': the session is free meanwhile');
		pg_assert_same('kept', $result['session']['other_request'] ?? null, $case . ': the write of another request stays');
		pg_assert_same('written', $result['session']['software']['late'] ?? null, $case . ': a write of this request is stored');

		if ($expected[0] !== '') {
			pg_assert_same(array($expected[1]), outside_call_session_test_notices($result, $expected[0]), $case . ': the notice waits for the screen');
		} elseif ($case === 'search_console') {
			pg_assert_same('notice', $result['session']['software']['connect_flash']['kind'] ?? null, $case . ': the message waits for the screen');
		} else {
			pg_assert_same(true, $result['answer']['ok'] ?? null, $case . ': answered');
		}

		if ($case === 'label_question') {
			pg_assert_same('create-4', $result['session']['software']['shipment_label_confirm']['request'] ?? null, 'the question of the order screen is kept');
		}
	}
}

function test_outside_call_session_edoc_test_answers()
{
	if (($result = outside_call_session_test_run('edoc_test')) === null) {
		return;
	}

	pg_assert_same(array(true), $result['lock_free'], 'the session is free meanwhile');
	pg_assert_same('success', $result['answer']['tone'] ?? null, 'the card gets its answer');
}

function test_outside_call_session_kept_by_a_step_that_asks_nobody()
{
	if (($result = outside_call_session_test_run('marketplace_shop_step')) === null) {
		return;
	}

	pg_assert_same(array(false), $result['lock_free'], 'a step of the shop view keeps the session');
}

function test_outside_call_session_wrong_token_asks_nobody()
{
	foreach (array('marketplace_read', 'label', 'rates', 'cloudflare') as $case) {
		if (($result = outside_call_session_test_run($case, 'free', 'another')) === null) {
			return;
		}

		pg_assert_same(0, $result['calls'], $case . ': refused before the service');
	}
}

function test_outside_call_second_press_sends_nothing()
{
	if (($result = outside_call_session_test_run('marketplace_invoice_link', 'taken')) === null) {
		return;
	}

	pg_assert_same(0, $result['calls'], 'no second invoice link');
	pg_assert_same(array('GET'), $result['order'], 'a lock it does not hold is not released');
	pg_assert_same(array('The invoice link of this order is being sent right now. Look again in a moment.'), outside_call_session_test_notices($result, 'marketplace_settings'), 'and it says so');

	foreach (array('mark_invoiced', 'claim_approve', 'claim_reject', 'question_answer') as $case) {
		$result = outside_call_session_test_run($case, 'taken');
		pg_assert_same(0, $result['calls'], $case . ': nothing is sent twice');
		pg_assert_same(array('This is being sent to the marketplace right now. Look again in a moment.'), outside_call_session_test_notices($result, 'marketplace_settings'), $case . ': and it says so');
	}

	pg_assert_same(0, outside_call_session_test_run('webhook_register', 'taken')['calls'], 'no second webhook');

	$result = outside_call_session_test_run('cloudflare', 'taken');
	pg_assert_same(0, $result['calls'], 'no second change at Cloudflare');
	pg_assert_same(array('Another change is being sent to Cloudflare. Try again in a moment.'), outside_call_session_test_notices($result, 'cloudflare'), 'and it says so');

	foreach (array('marketplace_invoice_link', 'cloudflare', 'mark_invoiced', 'webhook_register', 'webhook_remove', 'claim_approve', 'claim_reject', 'question_answer') as $case) {
		$result = outside_call_session_test_run($case);
		pg_assert_same(array('GET', 'call', 'RELEASE'), $result['order'], $case . ': asked under the lock');
	}
}

/**
 * Work that runs under a lock: taken without waiting, before the work, let go
 * after it, and the state read inside.
 */
function test_outside_call_locks_around_what_is_sent_once()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');

	foreach (array('pg_shipment_label_cancel' => 'pg_shipment_label_cancel_locked(', 'pg_shipment_label_pickup_request' => 'pg_shipment_label_pickup_request_locked(') as $name => $work) {
		$source = pg_test_function_source($name);
		$at = array(strpos($source, 'GET_LOCK('), strpos($source, $work), strpos($source, 'RELEASE_LOCK('));
		pg_assert_true(!in_array(false, $at, true) && ($at[0] < $at[1]) && ($at[1] < $at[2]), $name . ' works under its lock');
		pg_assert_true(strpos($source, "', 0)") !== false, $name . ': a second press does not wait');
	}

	pg_assert_true(strpos(pg_test_function_source('pg_shipment_label_pickup_request'), 'pg_shipment_label_pickup_rows_now($rows)') !== false, 'a pickup booked since shows');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/edoc/account_sync.php');
	pg_assert_same(1, preg_match('/function erp_edoc_account_align\(.*?GET_LOCK\(.*?erp_edoc_account_align_now\(.*?RELEASE_LOCK\(.*?\n}/s', $source), 'one alignment of a card at a time');
}

/**
 * What was sent about a return or a question is noted on the last read, which
 * is what refuses the next press; a new read replaces it.
 */
function test_outside_call_marks_the_last_read()
{
	foreach (array('claim_approve' => array('claims', 'approved'), 'claim_reject' => array('claims', 'rejected'), 'question_answer' => array('questions', 'sent')) as $case => $mark) {
		if (($result = outside_call_session_test_run($case)) === null) {
			return;
		}

		$read = $result['session']['software']['marketplace_read'][3];
		pg_assert_true(($read[$mark[0]][$mark[0]][0][$mark[1]] ?? 0) > 0, $case . ': noted');
		pg_assert_same('Used', $read['claim_reasons']['claim_reasons'][0]['name'] ?? null, $case . ': the other reads stay');
	}

	$result = outside_call_session_test_run('questions_read');
	pg_assert_same('72', $result['session']['software']['marketplace_read'][3]['questions']['questions'][0]['id'] ?? null, 'the new read is stored');
}

/**
 * A read that began before an answer was sent keeps the answer's mark.
 */
function test_outside_call_read_keeps_a_mark_set_meanwhile()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');
	pg_assert_same(1, preg_match('/function mp_settings_read_marks_kept\(.*?\n}\n/s', $source, $match));
	eval($match[0]);

	$rows = array(array('claim_id' => 'c1', 'units' => 1), array('claim_id' => 'c2', 'units' => 2));
	$last = array(array('claim_id' => 'c1', 'approved' => 100, 'units' => 9), array('claim_id' => 'c2', 'rejected' => 40), array('claim_id' => 'c9', 'approved' => 100));

	pg_assert_same(array(array('approved' => 100, 'claim_id' => 'c1', 'units' => 1), $rows[1]),
		mp_settings_read_marks_kept($rows, $last, 'claim_id', array('approved', 'rejected'), 90), 'only a mark set while the read ran stays');
	pg_assert_same($rows, mp_settings_read_marks_kept($rows, array(), 'claim_id', array('approved'), 90));
}

/**
 * A person who signs out while the service is asked stays signed out, and
 * nothing the request had left to store goes to the disk.
 */
function test_outside_call_sign_out_meanwhile_stores_nothing()
{
	foreach (array('mark_invoiced', 'common_label', 'claims_read', 'questions_read', 'claim_approve', 'whatsapp') as $case) {
		if (($result = outside_call_session_test_run($case, 'gone')) === null) {
			return;
		}

		pg_assert_same(1, $result['calls'], $case . ': asked once');
		pg_assert_same(array(), $result['session'], $case . ': the ended session stays ended');
		pg_assert_same(0, $result['left'], $case . ': and no other one is made');
	}
}

/**
 * The scan of the design import prints while it reads: the session is opened
 * again after the first output, on what another request stored meanwhile.
 */
function test_outside_call_session_opens_again_after_output()
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/session_reopen_run.php') . ' 2>&1', $lines);
	$result = json_decode((string) end($lines), true);

	pg_assert_same(array('sent' => true, 'open' => true, 'stored' => array('sessionuserid' => '7', 'scans' => array('other' => 1, 'own' => 2)), 'other_person' => false, 'theirs' => array('sessionuserid' => '8')),
		$result, implode("\n", $lines));
}

/**
 * Pages the helper cannot run whole: the session is let go before the call
 * and settled after it.
 */
function test_outside_call_session_order_in_the_other_pages()
{
	foreach (array(
		'connections.php'        => array('/pg_session_release\(\);\s+\$notify_test = pg_notify_test\(/', '/pg_session_release\(\);\s+\$edoc_test = erp_edoc_test\(/',
			'/connections_ask\(.claude., .Claude.\)\) \{\s+\$claude_fired = ws_claude_fire\(true\);/',
			'/connections_ask\(.merchant_center., .Google Merchant Center.\)\) \{.*?pg_merchant_save_from_screen\(/s',
			'/connections_ask\(.parasut., .*?parasut_page_save\(/s',
			'/connections_ask\(.xero., .Xero.\)\) \{.*?pg_xero_page_save\(/s',
			'/connections_ask\(\$account\[.provider.\], \$account\[.label.\]\)\) \{\s+\$ended = pg_connect_disconnect\(/',
			'/function connections_ask\(.*?GET_LOCK\(.*?, 0\)"\) !== 1\) \{.*?return false;.*?pg_session_release\(\);/s',
			'/function connections_drawn\(.*?pg_session_release\(\);\s+\$answer = \$work\(\);\s+pg_session_settle\(\$session\);\s+pg_session_reopen\(\$session\);/s',
			'/function connections_after_write\(.*?pg_session_settle\(\$connections_session\);.*?return \$back;/s'),
		'import_design.php'      => array('/\$scan_session = pg_session_release\(\);.*?if \(ini_get\(.session.use_cookies.\)\) \{\s+pg_session_reopen\(\$scan_session\);\s+\$scan_session = null;\s+}\s+}\s+echo \$output_head;.*?\$result = scan\(.*?pg_session_settle\(\$scan_session\);\s+pg_session_reopen\(\$scan_session\);\s+\$_SESSION/s',
			'/unset\(\$_SESSION\[.software.\]\[.design.\]\[.import_design.\]\[.scans.\]\[\$scan_id\]\);.*?\$import_session = pg_session_release\(\);.*?fetch_url_response\(.*?pg_session_settle\(\$import_session\);\s+go\(/s'),
		// Drawn on the same request, so the session is open again.
		'edit_supplier_feed.php' => array('/pg_session_release\(\);\s+\$feed_test = .*?pg_session_settle\(\$feed_session\);\s+pg_session_install_open\(\);/s'),
		'cloudflare.php'         => array('/pg_session_release\(\);\s+\/\/ The head line.*?pg_session_settle\(\$cf_session\);\s+pg_session_install_open\(\);\s.*?print pg_page_shell\(/s'),
	) as $page => $patterns) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $page);

		foreach ($patterns as $pattern) {
			pg_assert_same(1, preg_match($pattern, $source), $page . ': ' . $pattern);
		}
	}
}
