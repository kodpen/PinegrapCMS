<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a write carrying an Idempotency-Key does with the row on file
 * for its key (api_idempotency_decision(), includes/api/idempotency.php),
 * including a retry that arrives while the first attempt is still running.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/idempotency.php');

// Nothing on file: the write runs, after reserving the key.
function test_api_idempotency_runs_with_nothing_on_file()
{
	pg_assert_same('run', api_idempotency_decision(null, 'h1', 1000));
}

// A finished request with the same fingerprint is answered from its record.
function test_api_idempotency_replays_a_finished_request()
{
	$row = array('request_hash' => 'h1', 'status_code' => '200', 'created_timestamp' => '900');

	pg_assert_same('replay', api_idempotency_decision($row, 'h1', 1000));
}

// The same key with another body is refused, finished or not.
function test_api_idempotency_refuses_a_key_reused_for_another_request()
{
	pg_assert_same('reused', api_idempotency_decision(array('request_hash' => 'h1', 'status_code' => '201', 'created_timestamp' => '900'), 'h2', 1000), 'finished');
	pg_assert_same('reused', api_idempotency_decision(array('request_hash' => 'h1', 'status_code' => '0', 'created_timestamp' => '999'), 'h2', 1000), 'still running');
}

// A retry that arrives while the first attempt holds the key is not run: that
// is the overlapping retry that used to apply the write twice.
function test_api_idempotency_holds_a_retry_while_the_first_attempt_runs()
{
	$row = array('request_hash' => 'h1', 'status_code' => '0', 'created_timestamp' => '990');

	pg_assert_same('in_progress', api_idempotency_decision($row, 'h1', 1000));
	pg_assert_same('in_progress', api_idempotency_decision($row, 'h1', 990 + api_idempotency_pending_ttl()), 'up to the last second');
}

// A reservation whose request never answered is taken over once it is older
// than the window, so a request killed hard does not lock its key for a day.
function test_api_idempotency_takes_over_a_stale_reservation()
{
	$row = array('request_hash' => 'h1', 'status_code' => '0', 'created_timestamp' => '990');

	pg_assert_same('stale', api_idempotency_decision($row, 'h1', 991 + api_idempotency_pending_ttl()));
}

// A body JSON can write keeps the text its fingerprint has always been taken
// over, so a key recorded before still matches its retry.
function test_api_idempotency_input_text_is_json_for_a_readable_body()
{
	$input = array('name' => 'Çay', 'price' => 1250, 'tags' => array('a', 'b'));

	pg_assert_same(json_encode($input), api_idempotency_input_text($input));
}

// Bytes that are not UTF-8 (a form field from a client encoding Windows-1254)
// made json_encode() fail, and every such body read as the same request: the
// same key with another body was answered from the first one's record.
function test_api_idempotency_input_text_tells_apart_bodies_json_cannot_write()
{
	$first = api_idempotency_input_text(array('name' => "x\xFDy"));
	$second = api_idempotency_input_text(array('name' => "x\xFEy"));

	pg_assert_true(is_string($first) && ($first !== ''), 'a text to hash');
	pg_assert_true($first !== $second, 'two bodies, two fingerprints');
	pg_assert_same($first, api_idempotency_input_text(array('name' => "x\xFDy")), 'the same body, the same fingerprint');
	pg_assert_true(api_idempotency_input_text(array('n' => INF)) !== api_idempotency_input_text(array('n' => -INF)), 'INF and -INF too');
}

// A field a route marks 'secret' (a password) enters the fingerprint as an
// HMAC keyed with the site's key, never as sent: the fingerprint is kept for a
// day beside the key, where a plain SHA-256 over a short password is a fast
// offline guess.
function test_api_idempotency_fingerprint_keys_a_secret_field()
{
	$route = array('params' => array(
		array('name' => 'audience', 'in' => 'body', 'type' => 'enum'),
		array('name' => 'password', 'in' => 'body', 'type' => 'string', 'secret' => true),
	));

	$input = api_idempotency_secret_input($route, array('audience' => 'anyone', 'password' => 'hunter2x'), 'site-key');

	pg_assert_same('anyone', $input['audience'], 'other fields as they came');
	pg_assert_true($input['password'] !== 'hunter2x', 'not the password itself');
	pg_assert_false(strpos(api_idempotency_input_text($input), 'hunter2x') !== false, 'nowhere in the hashed text');
	pg_assert_false(strpos(api_idempotency_input_text($input), hash('sha256', 'hunter2x')) !== false, 'nor its plain hash');
	pg_assert_same($input, api_idempotency_secret_input($route, array('audience' => 'anyone', 'password' => 'hunter2x'), 'site-key'), 'the same request, the same fingerprint');
	pg_assert_true($input !== api_idempotency_secret_input($route, array('audience' => 'anyone', 'password' => 'hunter3x'), 'site-key'), 'another password, another fingerprint');
	pg_assert_true($input !== api_idempotency_secret_input($route, array('audience' => 'anyone', 'password' => 'hunter2x'), 'other-key'), 'keyed');
	pg_assert_same(array('audience' => 'team'), api_idempotency_secret_input($route, array('audience' => 'team'), 'site-key'), 'a secret not sent is not added');
	pg_assert_same(array('n' => 1), api_idempotency_secret_input(array(), array('n' => 1), 'site-key'), 'a route without params');
}

// The fields a route names in 'idempotency_redact' are recorded as null: a
// secret answered once (a share link's address) does not sit readable in
// api_idempotency for the day the row lives.
function test_api_idempotency_record_leaves_out_a_routes_redacted_fields()
{
	$answer = array('url' => 'https://example.com/pinegrap/prototype.php?link=secret', 'link' => array('id' => 4, 'url' => 'kept'));

	pg_assert_same(array('url' => null, 'link' => array('id' => 4, 'url' => 'kept')), api_idempotency_redacted($answer, array('url')), 'top-level fields only');
	pg_assert_same($answer, api_idempotency_redacted($answer, array()), 'nothing named');
	pg_assert_same($answer, api_idempotency_redacted($answer, array('token_url')), 'a name not in the answer is not added');
	pg_assert_same('text', api_idempotency_redacted('text', array('url')), 'not an object');

	// The route's list travels with the key to the line that records the
	// answer.
	$context = api_idempotency_context(3, 'k1', 'h1', array('url'));
	pg_assert_same(array('url'), $context['redact']);
	$context = api_idempotency_context(3, 'k1', 'h1');
	pg_assert_same(array(), $context['redact'], 'none unless the route names some');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/idempotency.php');
	pg_assert_contains("api_idempotency_redacted(\$response, \$context['redact'])", $source);
	pg_assert_contains("api_idempotency_secret_input(\$route, \$params,", $source);

	$bootstrap = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');
	pg_assert_contains("api_idempotency_context((int)\$app['id'], \$key, \$hash, isset(\$route['idempotency_redact']) ? (array)\$route['idempotency_redact'] : array(), isset(\$route['idempotency_restore']) ? (string)\$route['idempotency_restore'] : '');", $bootstrap);
}

// A route's 'idempotency_restore' function, as a test stands one in: fills
// the field the record left out.
function api_idempotency_test_restore($stored)
{
	$stored['url'] = 'read back';

	return $stored;
}

// One that answers something that is not an object.
function api_idempotency_test_restore_text($stored)
{
	return 'text';
}

// What the record left out ('idempotency_redact') a replay fills in again
// through the route's 'idempotency_restore' function, so the retry gets the
// first answer; a route without one, or a function that answers anything
// but an object, leaves the record as it is.
function test_api_idempotency_replay_restores_a_routes_redacted_fields()
{
	$stored = array('url' => null, 'link' => array('id' => 4));

	pg_assert_same(array('url' => 'read back', 'link' => array('id' => 4)), api_idempotency_restored($stored, 'api_idempotency_test_restore'));
	pg_assert_same($stored, api_idempotency_restored($stored, ''), 'no restore function');
	pg_assert_same($stored, api_idempotency_restored($stored, 'api_idempotency_test_no_such_function'), 'a name that is not a function');
	pg_assert_same($stored, api_idempotency_restored($stored, 'api_idempotency_test_restore_text'), 'an answer that is not an object');

	$context = api_idempotency_context(3, 'k1', 'h1', array('url'), 'api_idempotency_test_restore');
	pg_assert_same('api_idempotency_test_restore', $context['restore']);
	$context = api_idempotency_context(3, 'k1', 'h1', array('url'));
	pg_assert_same('', $context['restore'], 'none unless the route names one');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/idempotency.php');
	pg_assert_contains("api_send((int)\$row['status_code'], api_idempotency_restored(\$stored, \$context['restore']));", $source);
}

// A one-time short link's address is its credential: only its hash is kept,
// so the Idempotency-Key record leaves it out and a retry answers it null.
function test_api_idempotency_short_link_token_url_is_kept_out_of_the_record()
{
	if (!defined('PG_INIT_LOADED')) {
		define('PG_INIT_LOADED', true);
	}
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

	$route = null;
	foreach (api_schema() as $row) {
		if ($row['id'] === 'short_links.create') {
			$route = $row;
		}
	}

	pg_assert_same(array('token_url'), $route['idempotency_redact'] ?? null, 'the one-time address is kept in no Idempotency-Key record');
	pg_assert_false(isset($route['idempotency_restore']), 'and cannot be read back: only its hash is kept');
	pg_assert_contains('carries token_url null', (string) ($route['description'] ?? ''), 'the description tells a client what a retry answers');
}

// A write that fails after it was written (the answer could not be read, the
// request died) keeps its key: the retry is answered from what was written
// and does not write it a second time.
function test_api_idempotency_a_failure_after_the_write_keeps_the_key()
{
	$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/idempotency_written_run.php') . ' 2>&1'), true);

	pg_assert_true(is_array($out), 'the helper answered');
	pg_assert_same(array(array(500, array('error' => 'server_error')), array(201, array('id' => 41)), 1), $out['late'], 'a failure');
	pg_assert_same(array('fatal', array(201, array('id' => 41)), 1), $out['fatal'], 'a fatal error');
	pg_assert_same(array(array(201, array('id' => 41, 'first' => true)), array(201, array('id' => 41, 'first' => true)), 1, '201'), $out['well'], 'the first answer replaces the note');
	pg_assert_same(array(array(500, array('error' => 'server_error')), null), $out['unknown'], 'a name that is not a function is not kept');
	pg_assert_same(array(array(500, array('error' => 'server_error')), null), $out['hook'], 'a tool call keeps no note');
	pg_assert_same(array(array(201, array('id' => 43, 'first' => true)), '201'), $out['refused'], 'a note the database refused');
}

// The writes a second run would repeat (a sale, a card, credit, goods, money)
// say that they are written before anything after them can fail.
function test_api_idempotency_writes_that_must_not_repeat_say_so()
{
	foreach (array(
		'api/resources/orders_create.php'      => array('api_orders_create' => 'api_orders_create_answer'),
		'api/resources/gift_cards.php'         => array('api_gift_cards_create' => 'api_gift_card_answer'),
		'api/resources/customer_credit.php'    => array('api_customers_credit_issue' => 'api_store_credit_card_answer'),
		'api/resources/inventory.php'          => array('api_inventory_transfer' => 'api_ok', 'api_inventory_apply' => 'api_inventory_level_answer'),
		'api/resources/order_follow_moves.php' => array('api_orders_send_again' => 'api_order_follow_answer'),
		'erp/api_resources.php'                => array('erp_api_receipts_create' => 'erp_api_receipt_answer', 'erp_api_expenses_create' => 'erp_api_expense_answer'),
		'erp/api_cash.php'                     => array('erp_api_cash_transfers_create' => 'erp_api_cash_transfer_answer', 'erp_api_cheques_create' => 'erp_api_cheque_answer')
	) as $file => $handlers) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file);

		foreach ($handlers as $handler => $answer) {
			$body = substr($source, (int) strpos($source, 'function ' . $handler . '('));
			$body = substr($body, 0, (int) strpos($body, "\n}"));
			$note = strpos($body, "api_idempotency_written('" . $answer . "'");

			pg_assert_true($note !== false, $handler . ' notes that it wrote');
			pg_assert_true($note < max((int) strrpos($body, 'log_activity('), (int) strrpos($body, 'erp_api_log(')), $handler . ' notes it before the log line');
		}
	}

	// The retry's answer runs without the handler, which loads this file.
	pg_assert_contains("\$reads_accounts, \$status) {\n\n\trequire_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php'));
}
