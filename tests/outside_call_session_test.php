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
	pg_assert_same('untouched', $result['session']['software']['cart'] ?? null, $case . ': the rest of the session stays');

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

	$result = outside_call_session_test_run('cloudflare', 'taken');
	pg_assert_same(0, $result['calls'], 'no second change at Cloudflare');
	pg_assert_same(array('Another change is being sent to Cloudflare. Try again in a moment.'), outside_call_session_test_notices($result, 'cloudflare'), 'and it says so');

	foreach (array('marketplace_invoice_link', 'cloudflare') as $case) {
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
 * Pages the helper cannot run whole: the session is let go before the call
 * and settled after it.
 */
function test_outside_call_session_order_in_the_other_pages()
{
	foreach (array(
		'connections.php'        => array('/pg_session_release\(\);\s+\$notify_test = pg_notify_test\(/', '/pg_session_release\(\);\s+\$edoc_test = erp_edoc_test\(/',
			'/function connections_after_write\(.*?pg_session_settle\(\$connections_session\);.*?return \$back;/s'),
		'import_design.php'      => array('/unset\(\$_SESSION\[.software.\]\[.design.\]\[.import_design.\]\[.scans.\]\[\$scan_id\]\);.*?\$import_session = pg_session_release\(\);.*?fetch_url_response\(.*?pg_session_settle\(\$import_session\);\s+go\(/s'),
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
