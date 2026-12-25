<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a small shop's month of e-mail and SMS campaigns
 * (docs/memory/platform/campaign-month-hunt.md): the recipients' marks of a
 * new campaign, a run longer than its claims, an SMS campaign cut off while
 * it is queued, and the figures told of it later.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function _campaign_month_sqlite()
{
	return class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true);
}

// The purpose decides which contacts of a hand-kept group are marked as put
// there by hand, so an opted-out customer keeps their place in a
// transactional campaign.
function test_new_campaign_marks_its_recipients_by_its_own_purpose()
{
	$functions = '';

	foreach (array('pg_email_campaign_insert', 'pg_email_campaign_recipient_batches', 'pg_email_campaign_recipient_insert_query') as $name) {
		$functions .= pg_test_function_source($name) . "\n";
	}

	$run = pg_test_php_run('
$out = array("warnings" => array());
set_error_handler(function ($level, $text) { $GLOBALS["out"]["warnings"][] = $text; return true; });
class db { public static $con = null; }
function db_q($sql, $params = array()) { return true; }
function pg_email_campaign_pick_later($id, $picked, $status, $purpose) { $GLOBALS["out"]["purpose"] = $purpose; return true; }
' . str_replace('mysqli_insert_id(db::$con)', '5', $functions) . '
$out["id"] = pg_email_campaign_insert(array("from_name" => "S", "from_email_address" => "s@x.test", "reply_email_address" => "", "subject" => "T", "format" => "plain_text", "body" => "B", "page_id" => "0", "start_time" => "", "purpose" => "transactional", "status" => "paused"),
	array("recipients" => array("a@x.test"), "contact_ids" => array("a@x.test" => 1), "included" => array(2), "excluded" => array()), 1);
echo json_encode($out);
');

	pg_assert_same(array('warnings' => array(), 'purpose' => 'transactional', 'id' => 5), $run, 'the purpose reaches the marks');
}

// A run that sends for longer than a claim is good for asks before each
// message whether the recipient is still its own.
function test_a_long_run_sends_only_what_it_still_holds()
{
	if (!_campaign_month_sqlite()) {
		return;
	}

	$functions = '';

	foreach (array('pg_email_campaign_stale_claim_query', 'pg_email_campaign_claim_query', 'pg_email_campaign_claim_renew') as $name) {
		$functions .= pg_test_function_source($name) . "\n";
	}

	$run = pg_test_php_run('
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$now = 10000;
$pdo->sqliteCreateFunction("UNIX_TIMESTAMP", function () { return $GLOBALS["now"]; });
$pdo->exec("CREATE TABLE email_campaigns (id INTEGER, status TEXT)");
$pdo->exec("INSERT INTO email_campaigns VALUES (1, \'ready\')");
$pdo->exec("CREATE TABLE email_recipients (id INTEGER, email_campaign_id INTEGER, complete INTEGER DEFAULT 0, claimed_at INTEGER DEFAULT 0, claim_token TEXT DEFAULT \'\', next_attempt_at INTEGER DEFAULT 0)");
$pdo->exec("INSERT INTO email_recipients (id, email_campaign_id) VALUES (1, 1), (2, 1)");
function e($value) { return $value; }
function db($sql) { return $GLOBALS["pdo"]->exec($sql); }
function db_q($sql, $params = array()) { $s = $GLOBALS["pdo"]->prepare($sql); $s->execute($params); return $s; }
function db_value($sql) { return $GLOBALS["pdo"]->query($sql)->fetchColumn(); }
' . $functions . '
db(pg_email_campaign_claim_query(array(1, 2), "one"));
$out = array("at once" => pg_email_campaign_claim_renew(1, "one"));
$now += 800;
$out["still held"] = pg_email_campaign_claim_renew(1, "one");
$now += 200;
// Another run frees what is over fifteen minutes old and takes it.
db(pg_email_campaign_stale_claim_query());
db(pg_email_campaign_claim_query(array(1, 2), "two"));
$out["renewed one"] = pg_email_campaign_claim_renew(1, "one");
$out["taken one"] = pg_email_campaign_claim_renew(2, "one");
$out["the other run"] = pg_email_campaign_claim_renew(2, "two");
$pdo->exec("UPDATE email_campaigns SET status = \'paused\'");
$out["paused meanwhile"] = pg_email_campaign_claim_renew(1, "one");
echo json_encode($out);
');

	pg_assert_same(array(
		'at once'          => true,
		'still held'       => true,
		'renewed one'      => true,
		'taken one'        => false,
		'the other run'    => true,
		'paused meanwhile' => false,
	), $run, 'one run at a time, and none for a campaign that was stopped');

	foreach (array('email_campaign_job.php', 'send_email_campaign.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$renew = strpos($source, 'pg_email_campaign_claim_renew(');

		pg_assert_true($renew !== false, $file . ' asks before each message');
		pg_assert_true(($renew !== false) && ($renew < strpos($source, 'pg_email_campaign_skip_suppressed(')), $file . ' asks first');
	}
}
