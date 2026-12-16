<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ws_approvals_waiting() (includes/workspace/approvals.php): the
 * requests waiting for a person's answer on the overview, the dashboard's
 * waiting card, the briefing and My day. A request whose deadline went by
 * refuses the answer (ws_approval_decide_check()) until the job lets it
 * expire, so it is not listed as waiting.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in the file runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');

// Runs ws_approvals_waiting() in a PHP process of its own, with approvals.php
// loaded on a fake db layer that keeps the query it is asked. Null when PHP
// cannot be started again.
function approvals_waiting_test_query()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgapvwait');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
$GLOBALS['asked'] = '';

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table) { return true; }
function db_items($sql) { $GLOBALS['asked'] = $sql; return array(); }

require PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php';

$out = ws_approvals_waiting(array('id' => 7), 5);
echo json_encode(array('rows' => $out, 'sql' => $GLOBALS['asked'], 'now' => time()));
PHP;

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('sql' => implode("\n", $output), 'now' => 0, 'rows' => array());
}

// The overview reads only the requests still open to an answer: a deadline
// passed leaves the request out, one without a deadline or a later one keeps it.
function test_approvals_waiting_leaves_out_a_passed_deadline()
{
	$result = approvals_waiting_test_query();

	if ($result === null) {
		return;
	}

	$sql = preg_replace('/\s+/', ' ', (string) $result['sql']);

	pg_assert_contains("p.user_id = '7' AND p.decision = 'pending'", $sql, 'the person\'s own pending answers');
	pg_assert_contains('a.closed_at = 0', $sql, 'open requests only');
	pg_assert_true(preg_match("/\\(a\\.closes_at = 0 OR a\\.closes_at > '(\\d+)'\\)/", $sql, $match) === 1, 'a request whose deadline passed is not waiting');
	pg_assert_true(isset($match[1]) && (abs((int) $match[1] - (int) $result['now']) <= 5), 'the deadline is laid against now');
}

// The read itself, as it is built for a person at a moment.
function test_approvals_waiting_sql()
{
	$sql = preg_replace('/\s+/', ' ', ws_approvals_waiting_sql(12, 1700000000));

	pg_assert_contains("(a.closes_at = 0 OR a.closes_at > '1700000000')", $sql, 'the deadline laid against the moment given');
	pg_assert_contains("p.user_id = '12'", $sql, 'the person given');
	pg_assert_contains('ORDER BY a.id DESC LIMIT 50', $sql, 'newest first, as before');
}
