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

// A run cut off while it queues an SMS campaign (3 of 5 numbers done) is
// finished by the next one. $status is the campaign's by then, $lock what
// the database answers for its lock.
function _campaign_month_resume($status, $lock, $now)
{
	$functions = '';

	foreach (array('pg_sms_campaigns_resume', 'pg_sms_campaign_queueing_name', 'pg_sms_campaign_queueing_lock', 'pg_sms_campaign_queueing_unlock', 'pg_sms_campaign_queue_all', 'pg_sms_campaign_take_back', 'pg_sms_campaign_unqueue', 'pg_sms_campaign_queue', 'pg_sms_campaign_reference', 'pg_sms_campaign_reference_like', 'pg_sms_campaign_expiry') as $name) {
		$functions .= pg_test_function_source($name) . "\n";
	}

	return pg_test_php_run('
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE config_text (name TEXT, value TEXT)");
$pdo->exec("INSERT INTO config_text VALUES (\'sms_campaign_queueing_7\', \'1000\'), (\'smsXcampaignXqueueingX8\', \'x\')");
$pdo->exec("CREATE TABLE sms_campaigns (id INTEGER, body TEXT, status TEXT, queued_at INTEGER, queued_count INTEGER, refused_count INTEGER)");
$pdo->exec("INSERT INTO sms_campaigns VALUES (7, \'Hi\', \'' . $status . '\', 1000, 0, 0)");
$pdo->exec("CREATE TABLE sms_outbox (recipient TEXT, status TEXT, reference TEXT UNIQUE, expires_at INTEGER)");
$pdo->exec("INSERT INTO sms_outbox VALUES (\'4911\', \'sent\', \'smscampaign:7:1\', 22600), (\'4912\', \'queued\', \'smscampaign:7:2\', 22600), (\'4913\', \'queued\', \'smscampaign:7:3\', 22600)");
function e($value) { return $value; }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function db_q($sql, $params = array()) { $s = $GLOBALS["pdo"]->prepare($sql); $s->execute($params); $GLOBALS["changed"] = $s->rowCount(); return true; }
function db_value($sql) { return (strpos($sql, "_LOCK(") !== false) ? ' . (int) $lock . ' : $GLOBALS["pdo"]->query($sql)->fetchColumn(); }
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_item($sql) { return $GLOBALS["pdo"]->query($sql)->fetch(PDO::FETCH_ASSOC); }
function pg_sms_campaign_changed_rows() { return $GLOBALS["changed"]; }
function pg_config_text_save($name, $value) { return db_q("DELETE FROM config_text WHERE name = ?", array($name)); }
function pg_sms_dial($number) { return "+" . $number; }
function pg_sms_campaign_saved_groups($id) { return array(); }
function pg_sms_campaign_group_contacts($groups) { return array("included" => array(), "excluded" => array()); }
function pg_sms_campaign_unreadable_pick($in, $out) { return array(); }
// The first number belongs to another contact by now: its reference is new.
function pg_sms_campaign_audience_pick($in, $out) { return array(4911 => 9, 4912 => 2, 4913 => 3, 4914 => 4, 4915 => 5); }
function pg_sms_enqueue($to, $text, $kind, $options) {
	if ($to === "+4915") { return array("ok" => false); }
	db_q("INSERT INTO sms_outbox VALUES (?, ?, ?, ?)", array(substr($to, 1), "queued", $options["reference"], $options["expires_at"]));
	return array("ok" => true);
}
function pg_campaign_sent_event($channel, $id, $type) { return array(); }
function pg_announce($event, $payload) { }
function log_activity($text, $user) { }
' . $functions . '
$done = pg_sms_campaigns_resume(' . (int) $now . ');
echo json_encode(array("done" => $done,
	"campaign" => array_map("strval", $pdo->query("SELECT status, queued_count, refused_count FROM sms_campaigns")->fetch(PDO::FETCH_NUM)),
	"outbox" => $pdo->query("SELECT recipient || \' \' || expires_at FROM sms_outbox ORDER BY recipient")->fetchAll(PDO::FETCH_COLUMN),
	"marks" => (int) db_value("SELECT COUNT(*) FROM config_text WHERE name = \'sms_campaign_queueing_7\'")));
');
}

function test_an_sms_campaign_cut_off_while_it_is_queued_is_finished()
{
	if (!_campaign_month_sqlite()) {
		return;
	}

	pg_assert_same(array(
		'done'     => 1,
		'campaign' => array('queued', '4', '1'),
		'outbox'   => array('4911 22600', '4912 22600', '4913 22600', '4914 22600'),
		'marks'    => 0,
	), _campaign_month_resume('queued', 1, 1300), 'who was left out gets one, nobody gets two, and it expires with the others');

	$waits = _campaign_month_resume('queued', 0, 1300);
	pg_assert_same(array(0, 1, 3), array($waits['done'], $waits['marks'], count($waits['outbox'])), 'a run still at work is left alone');

	$late = _campaign_month_resume('queued', 1, 1000 + 21600);
	pg_assert_same(array(array('queued', '3', '0'), 3), array($late['campaign'], count($late['outbox'])), 'nothing is added past the expiry');

	$stopped = _campaign_month_resume('cancelled', 1, 1300);
	pg_assert_same(array(array('cancelled', '1', '0'), array('4911 22600'), 0), array($stopped['campaign'], $stopped['outbox'], $stopped['marks']), 'one stopped meanwhile sends no more');
}

function test_an_sms_campaign_is_marked_before_it_is_claimed()
{
	$source = pg_test_function_source('pg_sms_campaigns_run_due');
	$places = array_map(function ($text) use ($source) { return strpos($source, $text); }, array(
		'pg_sms_campaigns_resume(', 'pg_sms_campaign_queueing_lock(', 'pg_config_text_save(', "SET status = 'queued'", 'pg_sms_campaign_queue_all(', 'pg_sms_campaign_queueing_unlock(',
	));
	$sorted = $places;
	sort($sorted);

	pg_assert_true(!in_array(false, $places, true) && ($places === $sorted), 'a run cut off at any point leaves its mark');
}

// "Make it ready" on the assistant's card answers a campaign that waits for
// being more than a day late, as Edit Campaign and the Site API do.
function test_the_assistant_releases_a_late_campaign_for_good()
{
	$run = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
date_default_timezone_set("Europe/Istanbul");
$out = array();
class db { public static $con = null; }
function ws_ai_campaign_check() { return ""; }
function ws_ai_campaign_columns($values) { $set = array(); foreach (array("status" => "status", "send_at" => "start_time") as $key => $column) { if (isset($values[$key])) { $set[$column] = $values[$key]; } } return $set; }
function ws_change_log($text) { }
function lang($text) { return ""; }
function pg_email_campaign_held_clear($id) { }
function db_q($sql, $params) { $GLOBALS["out"][] = (strpos($sql, "start_time = ?") === false) ? "kept" : round((time() - strtotime($params[1])) / 3600); return true; }
' . str_replace(
		array("require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');", '(int) mysqli_affected_rows(db::$con)'),
		array('', '', '1'),
		pg_test_function_source('ws_change_write_campaign')
	) . '
define("PG_CAMPAIGN_LATE_SECONDS", 86400);
' . pg_test_function_source('pg_email_campaign_released_start') . pg_test_function_source('pg_campaign_too_late') . pg_test_function_source('pg_messages_campaign_start_time') . '
$at = function ($hours) { return date("Y-m-d H:i:s", time() - $hours * 3600); };
$record = array("id" => 3, "type" => "manual", "status" => "paused", "subject" => "S");
ws_change_write_campaign(array("id" => 1), "update", $record + array("start_time" => $at(72)), array("status" => "ready"));
ws_change_write_campaign(array("id" => 1), "update", $record + array("start_time" => $at(2)), array("status" => "ready"));
ws_change_write_campaign(array("id" => 1), "update", $record + array("start_time" => $at(72)), array("status" => "cancelled"));
ws_change_write_campaign(array("id" => 1), "update", $record + array("start_time" => $at(72)), array("status" => "ready", "send_at" => $at(-5)));
echo json_encode($out);
');

	pg_assert_same(array(0, 'kept', 'kept', -5), $run, 'three days late goes now, a chosen time stays');
}

// Sent messages leave the queue after a week, failed ones after a month: in
// between a campaign that reached everybody read "0 sent".
function test_an_sms_campaign_read_a_week_later_claims_no_figure_it_lost()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');
	$counts = pg_sms_campaign_result_counts(35, array('sent' => 28, 'failed' => 3, 'expired' => 4));

	$fresh = pg_sms_campaign_queue_words($counts, 1000, 1000 + 604799);
	pg_assert_same(true, $fresh['sent_known']);
	pg_assert_contains('28', $fresh['text']);

	$swept = array('sent' => 0) + $counts;
	$later = pg_sms_campaign_queue_words($swept, 1000, 1000 + 604800);
	pg_assert_same(false, $later['sent_known'], 'no bar that reads 0 of 31');
	pg_assert_contains('3', $later['text'], 'the failed ones are still told');
	pg_assert_same('', pg_sms_campaign_queue_words(array('failed' => 0) + $swept, 1000, 1000 + 604800)['text']);

	pg_assert_contains('pg_sms_queue_sent_kept()', pg_test_function_source('pg_sms_queue_run'), 'the sweep goes by the same number');
	pg_assert_contains('pg_sms_campaign_queue_words(', pg_test_function_source('pg_messages_campaign_sms_rows'), 'the campaigns list');
	pg_assert_contains('pg_sms_campaign_queue_words(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_sms_campaign.php'), 'the campaign itself');
}

// The links and pictures of pasted HTML that name a page of the site by its
// path are kept: the campaign puts the site's address before them.
function test_pasted_html_keeps_the_links_to_the_site_itself()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_html.php');
	$out = pg_mail_html_clean_outgoing('<body><p><a href="/shop?x=1&amp;y=2#top">Shop</a><a href="/">Home</a><a href="//other.test/a">a</a><a href="/\\other.test">b</a><img src="/files/p.png" alt="P"></p></body>');

	pg_assert_contains('<a href="/shop?x=1&amp;y=2#top">Shop</a>', $out);
	pg_assert_contains('<a href="/">Home</a>', $out);
	pg_assert_contains('src="/files/p.png"', $out, 'a picture of the site');
	pg_assert_true((strpos($out, 'other.test') === false), 'not another host written like a path');
	pg_assert_true(strpos(pg_mail_html_clean('<p><a href="/shop">Shop</a></p>'), 'href') === false, 'a received mail has no such link');
}

// The Twilio account's help says how pg_sms_number() reads a number.
function test_the_twilio_help_reads_a_number_as_the_software_does()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
	$source = pg_test_function_source('pg_sms_providers');

	pg_assert_same('447911000111', pg_sms_number('07911 000 111', 'GB'), 'by the contact\'s country');
	pg_assert_true(strpos($source, 'read as a Turkish one') === false, 'not as a Turkish one');
	pg_assert_contains('read by the country of the contact, else by the country of this site', $source);
}
