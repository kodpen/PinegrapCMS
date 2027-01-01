<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a campaign profile's mail about store credit that ends goes to
 * nobody whose card was spent, taken back or ended while the mail waited, and
 * that the campaign's recipient row says why
 * (includes/fn/store_credit_mail_not_due.php). SQLite in a second PHP.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs the pass over one due campaign about card 7.
 *
 * @param array $over card, campaign and recipient columns, disabled, retry
 * @return array|null closed, status, row, log; null without SQLite
 */
function credit_expiring_not_due_run(array $over = array())
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run('$over = ' . var_export($over, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$now = 1800000000;
$log = array();
function row_in($table, $row)
{
	global $pdo;
	$pdo->exec('CREATE TABLE ' . $table . ' (' . implode(' NUMERIC, ', array_keys($row)) . ' NUMERIC)');
	$pdo->prepare('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
}
row_in('email_campaigns', ($over['campaign'] ?? array()) + array('id' => 3, 'action' => 'credit_expiring', 'action_item_id' => 7, 'status' => 'ready', 'start_time' => '2020-01-01 00:00:00', 'last_modified_user_id' => 0, 'last_modified_timestamp' => 0));
row_in('email_recipients', ($over['recipient'] ?? array()) + array('id' => 4, 'email_campaign_id' => 3, 'complete' => 0, 'failed' => 0, 'attempts' => 0, 'last_error' => '', 'claimed_at' => 0, 'claim_token' => '', 'next_attempt_at' => 0));

function e($text) { return str_replace("'", "''", (string) $text); }
function h($text) { return $text; }
function lang($text) { return is_array($text) ? str_replace(array_map(function ($i) { return '{var:' . ($i + 1) . '}'; }, array_keys($text['vars'])), $text['vars'], $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { global $log; $log[] = $text; }
function q($sql) { global $pdo; return $pdo->query(str_replace(array('NOW()', 'UNIX_TIMESTAMP()'), array("'2027-01-15 00:00:00'", '1800000000'), $sql)); }
function db_items($sql) { return q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db($sql) { global $changed; $changed = q($sql)->rowCount(); return true; }
function changed() { global $changed; return $changed; }
function pg_credit_ready() { return true; }
function pg_email_retry_ready() { global $over; return $over['retry'] ?? true; }
function pg_mail_clip($text, $length) { return substr($text, 0, $length); }
function pg_comment_mail_accounts() { global $over; return array(array('user_id' => 5, 'user_email' => 'a@example.test', 'user_disabled_at' => empty($over['disabled']) ? 0 : 1)); }
function pg_comment_address_disabled($address, $accounts) { return $accounts[0]['user_disabled_at'] > 0; }
$card = file_get_contents($pg_dir . '/includes/fn/store_credit.php');
eval(substr($card, strpos($card, 'function pg_credit_card_open('), strpos($card, "\n}", strpos($card, 'function pg_credit_card_open(')) + 2 - strpos($card, 'function pg_credit_card_open(')));
$source = file_get_contents($pg_dir . '/includes/fn/store_credit_mail_not_due.php');
$source = str_replace('mysqli_affected_rows(db::$con)', 'changed()', $source);
eval('?>' . $source);
function pg_credit_mail_content($id)
{
	global $over, $now;
	return (isset($over['card']) && !$over['card']) ? null : array('card' => ($over['card'] ?? array()) + array('id' => $id, 'balance' => 500, 'expires_at' => $now + 86400, 'expiration_date' => '0000-00-00', 'user_email' => 'a@example.test'), 'fields' => array());
}
$closed = pg_credit_expiring_close_not_due($now, 'job');
echo json_encode(array('closed' => $closed, 'status' => db_item('SELECT status FROM email_campaigns')['status'], 'row' => db_item('SELECT complete, failed, attempts, last_error FROM email_recipients'), 'log' => $log));
PHP
	);
}

function test_credit_expiring_campaign_not_due_is_closed_with_its_reason()
{
	$spent = 'The store credit was spent or has ended, so nothing was sent.';

	foreach (array(
		'spent'       => array(array('card' => array('balance' => 0)), $spent),
		'ended'       => array(array('card' => array('expires_at' => 1799999999)), $spent),
		'stopped'     => array(array('card' => array('expiration_date' => '2020-01-01')), $spent),
		'gone'        => array(array('card' => array()), $spent),
		'disabled'    => array(array('disabled' => true), 'The customer\'s account is disabled, so nothing was sent.'),
	) as $name => $case) {
		$run = credit_expiring_not_due_run($case[0]);

		if ($run === null) {
			pg_assert_true(true, 'SQLite or a second PHP is not available here');
			return;
		}

		pg_assert_same(1, $run['closed'], $name);
		pg_assert_same('cancelled', $run['status'], $name);
		pg_assert_same(array(0, 0, 0, $case[1]), array_map(function ($value) { return is_numeric($value) ? (int) $value : $value; }, array_values($run['row'])), $name . ': the row says why and waits under a cancelled campaign');
		pg_assert_same(1, count($run['log']), $name . ': one Site Log line');
		pg_assert_contains($case[1], $run['log'][0], $name);
	}
}

function test_credit_expiring_campaign_still_due_is_left_alone()
{
	$spent = array('balance' => 0);

	foreach (array(
		'an open card'               => array(),
		'news of a card given'       => array('card' => $spent, 'campaign' => array('action' => 'credit_issued')),
		'a campaign not due yet'     => array('card' => $spent, 'campaign' => array('start_time' => '2099-01-01 00:00:00')),
		'a paused campaign'          => array('card' => $spent, 'campaign' => array('status' => 'paused')),
		'a mail on its way out'      => array('card' => $spent, 'recipient' => array('claimed_at' => 1799999990)),
		'a mail that went'           => array('card' => $spent, 'recipient' => array('complete' => 1)),
	) as $name => $over) {
		$run = credit_expiring_not_due_run($over);

		if ($run === null) {
			pg_assert_true(true, 'SQLite or a second PHP is not available here');
			return;
		}

		pg_assert_same(0, $run['closed'], $name);
		pg_assert_same($over['campaign']['status'] ?? 'ready', $run['status'], $name);
		pg_assert_same('', $run['row']['last_error'], $name);
		pg_assert_same(array(), $run['log'], $name);
	}
}

function test_credit_expiring_campaign_due_again_drops_the_old_reason()
{
	$run = credit_expiring_not_due_run(array('recipient' => array('last_error' => 'The customer\'s account is disabled, so nothing was sent.')));

	if ($run === null) {
		pg_assert_true(true, 'SQLite or a second PHP is not available here');
		return;
	}

	pg_assert_same('ready', $run['status']);
	pg_assert_same('', $run['row']['last_error']);

	// The mail server's own answer to an earlier attempt stays.
	$run = credit_expiring_not_due_run(array('recipient' => array('last_error' => 'Mailbox full', 'attempts' => 1)));

	pg_assert_same('Mailbox full', $run['row']['last_error']);
}

function test_credit_expiring_campaign_not_due_without_the_retry_columns()
{
	$run = credit_expiring_not_due_run(array('card' => array('balance' => 0), 'retry' => false));

	if ($run === null) {
		pg_assert_true(true, 'SQLite or a second PHP is not available here');
		return;
	}

	pg_assert_same('cancelled', $run['status']);
	pg_assert_same('', $run['row']['last_error'], 'no column to say it in');
	pg_assert_contains('was spent or has ended', $run['log'][0]);
}

function test_credit_expiring_not_due_is_asked_by_every_sender()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	$close = strpos($job, 'pg_credit_expiring_close_not_due(');
	pg_assert_true(($close !== false) && ($close < strpos($job, 'pg_email_campaign_claim_query(')), 'the job, before it claims');

	$window = (string) file_get_contents(PG_FUNCTIONS_DIR . '/send_email_campaign.php');
	pg_assert_contains('pg_credit_expiring_close_campaign(', $window, 'Send Campaign');

	$flow = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_fields_credit.php');
	pg_assert_contains('pg_credit_expiring_not_due($content, $now)', $flow, 'the flow box asks the same reader');
}

function test_credit_expiring_not_due_is_loaded_by_its_callers_alone()
{
	$load = 'require_once(PG_FUNCTIONS_DIR . \'/includes/fn/store_credit_mail_not_due.php\');';

	foreach (array(
		'/email_campaign_job.php'                         => 'pg_credit_expiring_close_not_due(',
		'/send_email_campaign.php'                        => 'pg_credit_expiring_close_campaign(',
		'/includes/workspace/flow_mail_fields_credit.php' => 'pg_credit_expiring_not_due(',
	) as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		$at = strpos($source, $load);
		pg_assert_true(($at !== false) && ($at < strpos($source, $call)), $file . ' loads it before it asks');
	}

	foreach (array('/functions.php', '/includes/workspace/bootstrap.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . $file), 'store_credit_mail_not_due'), $file . ' is read by every request');
	}
}
