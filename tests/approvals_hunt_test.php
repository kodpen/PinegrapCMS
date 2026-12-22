<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults of Workspace approval requests found by a hunt of
 * includes/workspace/approvals.php: a deadline past what the table keeps, a
 * request taken back or closed after its deadline, a request whose message
 * is deleted.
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

// Function definitions only: nothing in the file runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');

function test_approvals_hunt_a_deadline_later_than_the_column_keeps_is_refused()
{
	$now = 1700000000;

	pg_assert_same('', ws_approval_deadline_problem(0, $now), 'no deadline');
	pg_assert_same('', ws_approval_deadline_problem($now + 3600, $now));
	pg_assert_same('', ws_approval_deadline_problem(4294967295, $now), 'the last second the column keeps');
	pg_assert_same('past', ws_approval_deadline_problem($now + 60, $now), 'within the minute');
	pg_assert_same('past', ws_approval_deadline_problem($now - 10, $now));
	// 31.12.9999 from the form's date field, or a big number over the API:
	// the insert failed after the request's message was already posted.
	pg_assert_same('far', ws_approval_deadline_problem(253402297200, $now));
	pg_assert_same('far', ws_approval_deadline_problem(4294967296, $now));
}

function test_approvals_hunt_due_reads_the_deadline()
{
	pg_assert_same(false, ws_approval_due(array('closes_at' => 0), 2000), 'no deadline');
	pg_assert_same(false, ws_approval_due(array('closes_at' => 2001), 2000));
	pg_assert_same(true, ws_approval_due(array('closes_at' => 2000), 2000));
	pg_assert_same(true, ws_approval_due(array('closes_at' => 1999), 2000));
}

// Runs ws_approval_close_check() in a PHP process of its own on stubs of the
// channel helpers. Null when PHP cannot be started again.
function approvals_hunt_close_check($closes_at)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgapvclose');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function ws_channel($id) { return array('id' => (int) $id); }
function ws_can_read_channel($viewer, $channel) { return true; }

require PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php';

$approval = array('id' => 5, 'channel_id' => 3, 'created_by' => 7, 'closed_at' => 0, 'closes_at' => (int) $argv[2]);
echo json_encode(ws_approval_close_check(array('id' => 7, 'role' => 3), $approval));
PHP;

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . (int) $closes_at . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('output' => implode("\n", $output));
}

function test_approvals_hunt_take_back_after_the_deadline_lets_it_expire()
{
	$late = approvals_hunt_close_check(time() - 60);

	if ($late === null) {
		return;
	}

	// Taken back after its deadline it was settled as withdrawn, and a flow
	// waiting on it left on its withdrawn arrow, not on expired.
	pg_assert_same(false, $late['ok'] ?? null, json_encode($late));
	pg_assert_same('closed', $late['refusal'] ?? null);
	pg_assert_same(true, $late['expired'] ?? null);

	$open = approvals_hunt_close_check(time() + 3600);
	pg_assert_same(true, $open['ok'] ?? null, json_encode($open));
	pg_assert_same(false, $open['expired'] ?? null);
}

function test_approvals_hunt_close_settles_an_expired_request_as_expired()
{
	$source = approvals_hunt_function_source('ws_approval_close');

	pg_assert_true(strpos($source, "\$checked['expired']") !== false && strpos($source, 'ws_approval_evaluate(') !== false,
		'ws_approval_close() lets a request whose deadline passed expire');
}

function approvals_hunt_function_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = pg_test_read_source_lines($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

function test_approvals_hunt_a_deleted_request_message_closes_the_request()
{
	// The request stayed open with its message gone: nobody could answer
	// it, a flow box without a deadline waited for ever, and a deadline
	// posted "Expired" under the deleted message.
	pg_assert_true(function_exists('ws_approval_message_deleted'), 'ws_approval_message_deleted() exists');

	$source = approvals_hunt_function_source('ws_approval_message_deleted');
	pg_assert_true(strpos($source, "'withdrawn'") !== false, 'it settles the request as withdrawn');
	pg_assert_true(strpos($source, "closed_at") !== false, 'only an open request');

	$messages = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
	$start = strpos($messages, 'function ws_message_delete($viewer');
	$end = strpos($messages, "\n}\n", $start);
	pg_assert_true(($start !== false) && (strpos(substr($messages, $start, $end - $start), 'ws_approval_message_deleted(') !== false),
		'ws_message_delete() closes the request its message carries');
}

function test_approvals_hunt_the_card_offers_no_answer_after_the_deadline()
{
	$source = approvals_hunt_function_source('ws_approvals_map');

	pg_assert_true(strpos($source, 'ws_approval_due(') !== false, 'the card reads the deadline before it offers Approve, Take back or Close');
}
