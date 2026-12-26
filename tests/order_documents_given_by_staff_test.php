<?php

/**
 * Pinegrap
 *
 * Documents accepted by staff who act as the customer (an order taken on the
 * phone): the kept copies and the consent log say so, without an address and
 * a browser. The store runs in a namespace of its own, with its queries kept.
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');

/**
 * Runs pg_legal_documents_store() for one order.
 *
 * @param array $software  $_SESSION['software']
 * @param array $given     documents (bool), column (bool), types (string[]),
 *                         ip, agent, at (what a payment's message hands in)
 * @return array sql (the INSERTs), events (the consent rows), count
 */
function order_documents_staff_stored(array $software, array $given = array())
{
	static $space = null;

	if ($space === null) {
		$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php'));
		pg_assert_same(1, preg_match('/^function pg_legal_documents_store\(.*?^\}$/ms', $source, $match), 'the store is found');
		$space = 'PgStaffDocuments' . bin2hex(random_bytes(6));

		eval('namespace ' . $space . '; class shop { public static $documents; public static $column; public static $sql; public static $events; }
			function pg_legal_documents_enabled() { return shop::$documents; }
			function pg_legal_kvkk_enabled() { return true; }
			function pg_legal_kvkk_settings() { return array("full_url" => "https://example.com/kvkk", "consent" => "I agree"); }
			function pg_legal_documents_for_order($id) { return array("preinfo" => "<p>P</p>", "contract" => "<p>C</p>"); }
			function pg_schema_has($table, $column = null) { return shop::$column; }
			function waf_client_ip() { return "203.0.113.9"; }
			function function_exists($name) { return true; }
			function db_value($sql) { return (strpos($sql, "FROM orders") !== false) ? "1" : "0"; }
			function db_item($sql) { return array("billing_email_address" => "buyer@example.com", "user_id" => "12", "contact_id" => "34"); }
			function db($sql) { shop::$sql[] = $sql; return true; }
			function e($value) { return addslashes($value); }
			function pg_consent_log_record($event) { shop::$events[] = $event; }
			' . $match[0]);
	}

	$shop = '\\' . $space . '\\shop';
	$shop::$documents = $given['documents'] ?? true;
	$shop::$column = $given['column'] ?? true;
	$shop::$sql = array();
	$shop::$events = array();

	$session = $_SESSION ?? null;
	$agent = $_SERVER['HTTP_USER_AGENT'] ?? null;
	$_SESSION = array('software' => $software);
	$_SERVER['HTTP_USER_AGENT'] = 'Agent/1.0';

	try {
		$count = ('\\' . $space . '\\pg_legal_documents_store')(17, $given['types'] ?? array('preinfo', 'contract', 'kvkk'), $given['ip'] ?? null, $given['agent'] ?? null, $given['at'] ?? null, $given['source'] ?? 'checkout');
	} finally {
		if ($session === null) {
			unset($_SESSION);
		} else {
			$_SESSION = $session;
		}

		if ($agent === null) {
			unset($_SERVER['HTTP_USER_AGENT']);
		} else {
			$_SERVER['HTTP_USER_AGENT'] = $agent;
		}
	}

	return array('sql' => $shop::$sql, 'events' => $shop::$events, 'count' => $count);
}

function test_order_documents_staff_acceptance_is_theirs()
{
	foreach (array('logged_in_as_different_user', 'ghost') as $flag) {
		$run = order_documents_staff_stored(array($flag => true));

		pg_assert_same(3, $run['count'], $flag);

		foreach ($run['sql'] as $sql) {
			pg_assert_contains("ip, user_agent, source, created_at)", $sql);
			pg_assert_same(1, preg_match("/, '\d+', '', '', 'panel', '\d+'\)$/", $sql), 'accepted, no address, no browser, staff: ' . $sql);
		}

		pg_assert_same(array('preinfo', 'contract', 'kvkk'), array_column($run['events'], 'purpose'));
		pg_assert_same(array('panel'), array_values(array_unique(array_column($run['events'], 'source'))), 'the consent log says the same');
		pg_assert_same(array(''), array_values(array_unique(array_merge(array_column($run['events'], 'ip'), array_column($run['events'], 'user_agent')))));
		pg_assert_true(is_array(pg_consent_log_row($run['events'][0], 1)), 'a row the log takes');
	}
}

function test_order_documents_buyer_acceptance_is_as_before()
{
	$run = order_documents_staff_stored(array());

	pg_assert_same(3, $run['count']);
	pg_assert_same(1, preg_match("/, '\d+', '203\.0\.113\.9', 'Agent\/1\.0', '', '\d+'\)$/", $run['sql'][0]), $run['sql'][0]);
	pg_assert_same(array('checkout', '203.0.113.9', 'Agent/1.0'), array($run['events'][0]['source'], $run['events'][0]['ip'], $run['events'][0]['user_agent']));
}

// Files updated, update not run: the documents are kept all the same.
function test_order_documents_are_kept_before_the_column_is_there()
{
	foreach (array(array(), array('logged_in_as_different_user' => true)) as $software) {
		$run = order_documents_staff_stored($software, array('column' => false));

		pg_assert_same(3, $run['count']);
		pg_assert_contains('ip, user_agent, created_at)', $run['sql'][0]);
		pg_assert_false(strpos($run['sql'][0], 'panel'), 'no value without its column');
	}
}

function test_order_documents_kvkk_alone()
{
	$run = order_documents_staff_stored(array('logged_in_as_different_user' => true), array('documents' => false, 'types' => array('kvkk')));

	pg_assert_same(1, $run['count']);
	pg_assert_contains("'panel'", $run['sql'][0]);
	pg_assert_same(array('panel'), array_column($run['events'], 'source'));

	$unticked = order_documents_staff_stored(array('logged_in_as_different_user' => true), array('documents' => false, 'types' => array()));

	pg_assert_same(1, preg_match("/, NULL, '', '', 'panel', '\d+'\)$/", $unticked['sql'][0]), 'the copy is kept, nothing is accepted');
	pg_assert_same(array(), $unticked['events'], 'and no consent is recorded');
}

// The address handed in is that of the request the boxes were ticked in: this
// request's session has no say, whoever's it is.
function test_order_documents_of_a_later_message_keep_what_it_hands_in()
{
	$run = order_documents_staff_stored(array('logged_in_as_different_user' => true), array('ip' => '198.51.100.4', 'agent' => 'Buyer/2.0', 'at' => 1700000000));

	pg_assert_contains("'1700000000', '198.51.100.4', 'Buyer/2.0', '', '", $run['sql'][0]);
	pg_assert_same(array('checkout', '198.51.100.4', 1700000000), array($run['events'][0]['source'], $run['events'][0]['ip'], $run['events'][0]['created_at']));
}

// Staff sent the order to pay and the service's message completes it: no
// session is there, the source comes with the acceptance.
function test_order_documents_of_a_later_message_are_staffs()
{
	$run = order_documents_staff_stored(array(), array('ip' => '', 'agent' => '', 'at' => 1700000000, 'source' => 'panel'));

	pg_assert_contains("'1700000000', '', '', 'panel', '", $run['sql'][0]);
	pg_assert_same(array('panel', '', 1700000000), array($run['events'][0]['source'], $run['events'][0]['ip'], $run['events'][0]['created_at']));
}

// What the order keeps when it is sent to pay, read back by the message.
function test_order_sent_to_pay_keeps_who_ticked()
{
	$types = array('preinfo', 'contract');
	$staff = pg_order_legal_acceptance_json($types, '203.0.113.9', 'Staff/1', 1700000000, 'de', true, 'panel');
	$buyer = pg_order_legal_acceptance_json($types, '198.51.100.4', 'Buyer/1', 1700000500, 'de');

	$read = pg_order_legal_acceptance_read($staff, '203.0.113.9', 1, array('de'));
	pg_assert_same(array('panel', '', '', 1700000000), array($read['source'], $read['ip'], $read['user_agent'], $read['at']), 'staff');

	$read = pg_order_legal_acceptance_read($buyer, '', 1, array('de'));
	pg_assert_same(array('checkout', '198.51.100.4', 'Buyer/1'), array($read['source'], $read['ip'], $read['user_agent']), 'the buyer');
	pg_assert_false(array_key_exists('source', json_decode($buyer, true)), 'a buyer\'s row keeps its shape');

	pg_assert_same('checkout', pg_order_legal_acceptance_read(null, '', 1)['source'], 'a row from before');
	pg_assert_same('checkout', pg_order_legal_acceptance_read('{"types":["preinfo"],"source":["panel"]}', '', 1)['source'], 'no text');

	$off = pg_order_legal_acceptance_json($types, '203.0.113.9', 'Staff/1', 1, '', false, 'panel');
	pg_assert_same('checkout', pg_order_legal_acceptance_read($off, '', 1)['source'], 'nothing was shown, nobody ticked');
}

// Each way to pay writes the whole answer over the one before: staff send the
// order to pay, then the buyer opens it and ticks; and the reverse.
function test_order_sent_to_pay_twice_keeps_the_later_answer_whole()
{
	$staff = pg_order_legal_acceptance_json(array('preinfo', 'contract', 'kvkk'), '203.0.113.9', 'Staff/1', 100, '', true, 'panel');
	$buyer = pg_order_legal_acceptance_json(array('preinfo', 'contract'), '198.51.100.4', 'Buyer/1', 200);

	foreach (array(array($staff, $buyer), array($buyer, $staff)) as $pair) {
		$query = pg_order_payment_started_query(17, array('transaction_id' => 'T2', 'total' => 1000), array('legal_acceptance' => $pair[1]), array('legal_acceptance'));
		pg_assert_true(is_array($query), 'the query');
		pg_assert_contains('legal_acceptance = ?', $query['sql']);
		pg_assert_true(in_array($pair[1], $query['params'], true), 'the later answer as it is');
	}

	// The later answer completes the order in its own request.
	$kept = json_decode(pg_order_legal_acceptance_in_language($staff, array('preinfo', 'contract'), 200, '', true, 'checkout'), true);
	pg_assert_same(array(array('preinfo', 'contract'), 200, '', false), array($kept['types'], $kept['at'], $kept['ip'], isset($kept['source'])), 'the buyer after staff');

	$kept = json_decode(pg_order_legal_acceptance_in_language($buyer, array('contract'), 300, '', true, 'panel'), true);
	pg_assert_same(array(array('contract'), 300, '', '', 'panel'), array($kept['types'], $kept['at'], $kept['ip'], $kept['user_agent'], $kept['source']), 'staff after the buyer');

	pg_assert_same(null, pg_order_legal_acceptance_in_language($staff, array('contract'), 300, '', true, 'panel'), 'the same hand: the row stays');
}

// Only staff leave the line that they sent the order to be paid.
function test_order_sent_to_pay_log_line_is_staffs()
{
	pg_assert_same(1, preg_match('/^function pg_order_sent_to_pay_log\(.*?^\}$/ms', str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/payments.php')), $match));
	$space = 'PgSentToPay' . bin2hex(random_bytes(6));
	eval('namespace ' . $space . '; class shop { public static $lines = array(); } function log_activity($line) { shop::$lines[] = $line; } ' . $match[0]);
	$shop = '\\' . $space . '\\shop';
	$before = $_SESSION ?? null;

	try {
		foreach (array(array(), array('logged_in_as_different_user' => false), array('logged_in_as_different_user' => true)) as $software) {
			$_SESSION = array('software' => $software);
			('\\' . $space . '\\pg_order_sent_to_pay_log')('REF123');
		}
	} finally {
		if ($before === null) {
			unset($_SESSION);
		} else {
			$_SESSION = $before;
		}
	}

	pg_assert_same(1, count($shop::$lines));
	pg_assert_contains('REF123', $shop::$lines[0]);

	$submit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_same(1, substr_count($submit, 'pg_order_sent_to_pay_log($reference_code)'));
	pg_assert_true(strpos($submit, 'pg_order_sent_to_pay_log(') < strpos($submit, "header('Location: ' . \$payment_answer['redirect_url'])"), 'before the browser leaves');
}

function test_order_documents_note_names_staff()
{
	$at = 1700000000;
	$time = pg_legal_document_time_text($at);
	$contract = array('type' => 'contract', 'accepted_at' => $at, 'ip' => '', 'user_agent' => '', 'source' => 'panel');
	$said = lang(array('string' => 'Accepted by staff for the customer, by telephone, on {var:1}.', 'vars' => array($time)));

	pg_assert_same($said, pg_legal_document_acceptance_note($contract));
	pg_assert_same($said, pg_legal_document_acceptance_proof($contract), 'no address and no browser to show');
	pg_assert_same(
		lang(array('string' => 'Explicit consent given by staff for the customer, by telephone, on {var:1}.', 'vars' => array($time))),
		pg_legal_document_acceptance_note(array('type' => 'kvkk') + $contract));

	pg_assert_same(lang('This copy was kept with the order without being accepted.'), pg_legal_document_acceptance_note(array('accepted_at' => null) + $contract), 'not accepted by anyone');
	pg_assert_same(lang('The customer gave no explicit consent.'), pg_legal_document_acceptance_note(array('type' => 'kvkk', 'accepted_at' => null) + $contract));

	$old = array('type' => 'contract', 'accepted_at' => $at, 'ip' => '203.0.113.9', 'user_agent' => 'Agent/1.0');
	$buyer = lang(array('string' => 'Accepted by the customer on {var:1}.', 'vars' => array($time)));

	pg_assert_same($buyer, pg_legal_document_acceptance_note($old), 'a row read without the column');
	pg_assert_same($buyer, pg_legal_document_acceptance_note($old + array('source' => '')), 'a row kept before it');
	pg_assert_same($buyer, pg_legal_document_acceptance_note(array('ip' => '', 'user_agent' => '', 'source' => '') + $old), 'an empty address is no sign of staff');
}

// The order screen says it once, under the list, and shows a buyer's address
// as before.
function test_order_documents_panel_card_says_it_once()
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php'));
	pg_assert_same(1, preg_match('/^function pg_legal_documents_panel_card\(.*?^\}$/ms', $source, $match), 'the card is found');
	$space = 'PgStaffDocumentsCard' . bin2hex(random_bytes(6));

	eval('namespace ' . $space . '; class shop { public static $rows; }
		function pg_legal_documents_of_order($id) { return shop::$rows; }
		function pg_legal_withdrawal_of_order($id) { return null; }
		function pg_legal_document_copy_url($id, $type) { return "copy?type=" . $type; }
		' . $match[0]);

	$card = function (array $changes) use ($space) {
		$shop = '\\' . $space . '\\shop';
		$shop::$rows = array();

		foreach (array('preinfo', 'contract', 'kvkk') as $type) {
			$shop::$rows[$type] = $changes + array('type' => $type, 'accepted_at' => 1700000000, 'ip' => '', 'user_agent' => '');
		}

		return ('\\' . $space . '\\pg_legal_documents_panel_card')(17);
	};
	$said = h(lang('Accepted by staff for the customer, by telephone.'));

	pg_assert_same(1, substr_count($card(array('source' => 'panel')), $said), 'staff');
	pg_assert_same(0, substr_count($card(array('source' => 'panel', 'accepted_at' => null)), $said), 'nothing was accepted');

	foreach (array(array(), array('source' => '')) as $buyer) {
		$html = $card($buyer + array('ip' => '203.0.113.9'));
		pg_assert_same(0, substr_count($html, $said), 'the buyer');
		pg_assert_same(3, substr_count($html, '203.0.113.9'), 'with the address');
	}
}

// The table is made with the column, and the later step adds it to one that
// is there already.
function test_order_documents_source_column()
{
	$steps = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	pg_assert_same(1, preg_match("/order_documents \(.*?source\s+VARCHAR\(16\) NOT NULL DEFAULT '',.*?PRIMARY KEY/s", $steps));
	pg_assert_contains("install_add_column('order_documents', 'source', \"VARCHAR(16) NOT NULL DEFAULT '' AFTER user_agent\")", $steps);
	pg_assert_same(1, preg_match("/CREATE TABLE `order_documents` \([^;]*`source` varchar\(16\) NOT NULL DEFAULT ''/", $baseline));
}

// Erasing the person takes the address and the browser; who accepted stays.
function test_order_documents_erasure_leaves_the_source()
{
	$fields = array_keys(pg_privacy_erase_tables()['order_documents']['fields']);

	pg_assert_same(array('ip', 'user_agent'), $fields);
}
