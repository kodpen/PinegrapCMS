<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a renewal the provider refuses with a number of its own
 * (TikTok Shop): once the access token's time is over the account reads
 * "Renewal refused" while its row stays active; a busy service, a timeout
 * and an answer without a number change nothing, a good renewal clears it.
 *
 * TikTok is never called: every answer is handed in by a transport.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tiktok_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

// Runs pg_connect_refresh() in a fresh PHP whose database functions keep one
// row in memory. Each step is array(token seconds left, HTTP result or OAuth
// answer); the answer is the row after each step and what was returned.
function connect_renewal_refused_run($provider, $steps, $last_error = '')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgrenew');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_INIT_LOADED', true);
define('ENCRYPTION_KEY', str_repeat('k', 32));

$state = array('status' => 'active', 'last_error' => $last_error);
$answer = null;

function e($value) { return addslashes((string) $value); }
function h($value) { return htmlspecialchars((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has() { return true; }
function encrypt_string_with_iv($text) { return array(base64_encode($text), 'iv'); }
function decode_ssl_keys($text) { return base64_decode($text); }
function db_value($sql) { return 1; }
function db_items($sql) { return array(); }
function db_item($sql) {
	return array('client_id' => 'key', 'secret' => pg_connect_seal(array('client_secret' => 'sec')), 'options' => '{}', 'enabled' => 1);
}
function db($sql) {
	global $state;
	foreach (array('status', 'last_error') as $column) {
		if (preg_match("/SET\b.*?\b" . $column . " = '((?:[^'\\\\]|\\\\.)*)'/s", $sql, $found)) {
			$state[$column] = stripslashes($found[1]);
		}
	}
	return false;
}

require $pg_dir . '/includes/fn/connect.php';
require $pg_dir . '/includes/fn/tiktok_shop.php';

function parasut_environment() { return ''; }
function parasut_api_base() { return ''; }
function parasut_sign_in() { return array('authorize' => '', 'token' => '', 'issuer' => ''); }

function renewal_transport($provider, $app, $params) {
	global $answer;
	return pg_tiktok_shop_token_request($provider, $app, $params, function () use ($answer) { return $answer; });
}
function renewal_oauth($provider, $app, $params) {
	global $answer;
	return $answer;
}

$provider = array('key' => $provider_key, 'token_request' => ($provider_key === 'tiktok_shop') ? 'renewal_transport' : 'renewal_oauth');
$out = array();

foreach ($steps as $step) {
	$answer = $step[1];
	$secret = array('refresh_token' => 'r', 'access' => array('default' => array('token' => 'a', 'expires' => time() + $step[0])));
	$row = array('id' => 7, 'provider' => $provider_key, 'label' => 'Shop', 'user_id' => 0, 'last_used_timestamp' => 0) + $state;
	$result = pg_connect_refresh($row, $provider, $secret, array(), 'default');
	$out[] = $state + array('ok' => $result['ok'], 'error' => $result['error']);
}

echo json_encode($out);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$provider_key = ' . var_export($provider, true) . ";\n"
		. '$last_error = ' . var_export($last_error, true) . ";\n"
		. '$steps = ' . var_export($steps, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	pg_assert_true(($code === 0) && is_array($result), 'the renewal runs: ' . implode("\n", $lines));

	return is_array($result) ? $result : null;
}

function connect_renewal_refused_http($status, $body, $error = '')
{
	return array('ok' => ($status >= 200) && ($status < 300), 'status' => $status, 'body' => is_array($body) ? json_encode($body) : $body, 'error' => $error);
}

function connect_renewal_refused_answer()
{
	return connect_renewal_refused_http(200, array('code' => 36004999, 'message' => 'refresh token is not valid', 'data' => array()));
}

function test_connect_renewal_refused_with_a_number_and_the_token_over()
{
	$steps = connect_renewal_refused_run('tiktok_shop', array(array(-10, connect_renewal_refused_answer())));

	if ($steps === null) {
		return;
	}

	pg_assert_same('active', $steps[0]['status'], 'the row stays active, so the next renewal is tried');
	pg_assert_true(pg_connect_renewal_refused($steps[0]['last_error']), 'and is marked');
	pg_assert_same('TikTok Shop: 36004999 refresh token is not valid', pg_connect_error_text($steps[0]['last_error']), 'TikTok\'s own words are shown');
	pg_assert_same('TikTok Shop: 36004999 refresh token is not valid', $steps[0]['error'], 'the caller hears them without the mark');

	// A refusal with an HTTP error status and a number is a refusal too.
	$steps = connect_renewal_refused_run('tiktok_shop', array(array(-10, connect_renewal_refused_http(400, array('code' => 12, 'message' => 'no')))));
	pg_assert_true(pg_connect_renewal_refused($steps[0]['last_error']), 'HTTP 400 with a number');
}

function test_connect_renewal_refused_while_the_token_is_good()
{
	$steps = connect_renewal_refused_run('tiktok_shop', array(array(60, connect_renewal_refused_answer())));

	if ($steps === null) {
		return;
	}

	pg_assert_same('active', $steps[0]['status']);
	pg_assert_false(pg_connect_renewal_refused($steps[0]['last_error']), 'a token with a minute left still works');
	pg_assert_same('connected', pg_connections_screen_provider_state($steps, 'ready'));
}

function test_connect_renewal_refused_is_not_a_busy_service()
{
	$busy = array(
		'timeout'         => connect_renewal_refused_http(0, '', 'Operation timed out after 20000 milliseconds'),
		'HTTP 503'        => connect_renewal_refused_http(503, 'Service Unavailable'),
		'HTTP 500 number' => connect_renewal_refused_http(500, array('code' => 5, 'message' => 'internal')),
		'HTTP 429 number' => connect_renewal_refused_http(429, array('code' => 5, 'message' => 'slow down')),
		'rate limit code' => connect_renewal_refused_http(200, array('code' => 36009002, 'message' => 'too many requests')),
		'no number'       => connect_renewal_refused_http(200, array('message' => 'odd')),
		'not JSON'        => connect_renewal_refused_http(200, '<html>'),
	);

	$steps = array();

	foreach ($busy as $answer) {
		$steps[] = array(-10, $answer);
	}

	$fresh = connect_renewal_refused_run('tiktok_shop', $steps);

	if ($fresh === null) {
		return;
	}

	$kept = connect_renewal_refused_run('tiktok_shop', array_merge(array(array(-10, connect_renewal_refused_answer())), $steps));

	foreach (array_keys($busy) as $index => $name) {
		pg_assert_false(pg_connect_renewal_refused($fresh[$index]['last_error']), $name . ' is no refusal');
		pg_assert_same('active', $fresh[$index]['status'], $name);
		pg_assert_same($kept[0]['last_error'], $kept[$index + 1]['last_error'], $name . ' does not take back a refusal');
	}
}

function test_connect_renewal_refused_is_cleared_by_a_good_renewal()
{
	$good = connect_renewal_refused_http(200, array('code' => 0, 'message' => 'success', 'data' => array(
		'access_token' => 'new', 'refresh_token' => 'newer', 'access_token_expire_in' => time() + 604800)));

	$steps = connect_renewal_refused_run('tiktok_shop', array(array(-10, connect_renewal_refused_answer()), array(-10, $good)));

	if ($steps === null) {
		return;
	}

	pg_assert_true($steps[1]['ok']);
	pg_assert_same('', $steps[1]['last_error']);
	pg_assert_same('connected', pg_connections_screen_provider_state(array($steps[1]), 'ready'));
}

function test_connect_renewal_refused_leaves_other_providers_as_they_were()
{
	$refused = array('ok' => false, 'data' => array(), 'error_code' => 'invalid_grant', 'error' => 'invalid_grant: Token has been expired or revoked.');
	$number = array('ok' => false, 'data' => array(), 'error_code' => '400', 'error' => '400: Bad request');
	$timeout = array('ok' => false, 'data' => array(), 'error_code' => '', 'error' => 'HTTP 500');

	$steps = connect_renewal_refused_run('dropbox', array(array(-10, $number), array(-10, $timeout), array(-10, $refused)));

	if ($steps === null) {
		return;
	}

	pg_assert_same(array('active', '400: Bad request'), array($steps[0]['status'], $steps[0]['last_error']), 'an error code is kept as it is');
	pg_assert_same(array('active', 'HTTP 500'), array($steps[1]['status'], $steps[1]['last_error']), 'a bad moment replaces the error');
	pg_assert_same(array('reauth', 'invalid_grant: Token has been expired or revoked.'), array($steps[2]['status'], $steps[2]['last_error']), 'a withdrawn permission is reauth');
}

function test_connect_renewal_refused_reads_the_mark_only_at_the_start()
{
	pg_assert_false(pg_connect_renewal_refused(''), 'no error');
	pg_assert_false(pg_connect_renewal_refused('TikTok Shop: 5 renewal_refused: x'), 'not at the start');
	pg_assert_false(pg_connect_renewal_refused('invalid_client: Unauthorized'), 'the application\'s fault');
	pg_assert_same('invalid_client: Unauthorized', pg_connect_error_text('invalid_client: Unauthorized'), 'another error is shown whole');
}

function test_connect_renewal_refused_counts_as_needing_a_look()
{
	$account = array('provider' => 'tiktok_shop', 'purposes' => array('tiktok_shop'), 'status' => 'active', 'last_error' => 'renewal_refused: TikTok Shop: 5 no');
	$row = array('state' => array('kind' => 'account', 'provider' => 'tiktok_shop', 'purpose' => 'tiktok_shop', 'attention' => true));

	$rows = array(
		'provider' => array('state' => pg_connections_screen_provider_state(array($account), 'ready')),
		'service'  => array('state' => pg_connections_screen_state($row, array('accounts' => array($account)))),
		'other'    => array('state' => pg_connections_screen_provider_state(array(array('last_error' => 'HTTP 500') + $account), 'ready')),
	);

	$counts = pg_connections_screen_counts($rows);

	pg_assert_same(2, $counts['attention']);
	pg_assert_same(1, $counts['connected']);
}
