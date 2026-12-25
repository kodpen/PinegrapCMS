<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for stopping an SMS campaign whose texts are going out
 * (pg_sms_campaign_stop(), includes/fn/sms_campaigns.php): what still waits
 * in the SMS queue is taken out of it, what was sent stays. The statements
 * run on SQLite.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Runs $steps on two campaigns: 7 is being sent (one text sent, one with the
// provider, three waiting), 70 waits with one text of its own.
function sms_campaign_stop_test_run($steps)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$functions = '';

	foreach (array('pg_sms_campaign_reference_like', 'pg_sms_campaign_unqueue', 'pg_sms_campaign_stop') as $name) {
		$functions .= pg_test_function_source($name) . "\n";
	}

	return pg_test_php_run('
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sms_campaigns (id INTEGER, status TEXT, queued_count INTEGER, updated_at INTEGER, updated_by INTEGER)");
$pdo->exec("INSERT INTO sms_campaigns VALUES (7, \'queued\', 5, 0, 0), (70, \'queued\', 1, 0, 0), (8, \'ready\', 0, 0, 0)");
$pdo->exec("CREATE TABLE sms_outbox (id INTEGER, status TEXT, reference TEXT)");
$pdo->exec("INSERT INTO sms_outbox VALUES (1, \'sent\', \'smscampaign:7:1\'), (2, \'sending\', \'smscampaign:7:2\'), (3, \'queued\', \'smscampaign:7:3\'), (4, \'queued\', \'smscampaign:7:4\'), (5, \'queued\', \'smscampaign:7:5\'), (6, \'queued\', \'smscampaign:70:1\'), (7, \'queued\', \'order:7\')");
$changed = 0;
function db_q($sql, $params = array()) { $s = $GLOBALS["pdo"]->prepare($sql); $s->execute($params); $GLOBALS["changed"] = $s->rowCount(); return true; }
function pg_sms_campaign_changed_rows() { return $GLOBALS["changed"]; }
function left() { return $GLOBALS["pdo"]->query("SELECT id FROM sms_outbox ORDER BY id")->fetchAll(PDO::FETCH_COLUMN); }
function campaign($id) { return $GLOBALS["pdo"]->query("SELECT status, queued_count FROM sms_campaigns WHERE id = " . $id)->fetch(PDO::FETCH_NUM); }
' . $functions . $steps . '
echo json_encode($out);
');
}

function test_sms_campaign_stop_takes_the_waiting_texts_out()
{
	$run = sms_campaign_stop_test_run('
$out = array("answer" => pg_sms_campaign_stop(7, 3), "left" => array_map("intval", left()), "campaign" => array_map("strval", campaign(7)), "other" => array_map("strval", campaign(70)));
$out["again"] = pg_sms_campaign_stop(7, 3);
');

	if ($run === null) {
		pg_assert_true(true, 'PHP or SQLite is not available here');
		return;
	}

	pg_assert_same(array(
		'answer'   => 3,
		'left'     => array(1, 2, 6, 7),
		'campaign' => array('cancelled', '2'),
		'other'    => array('queued', '1'),
		'again'    => -1,
	), $run, 'the sent text, the one with the provider and other messages stay');
}

function test_sms_campaign_stop_only_a_campaign_being_sent()
{
	$run = sms_campaign_stop_test_run('
$out = array("answer" => pg_sms_campaign_stop(8, 3), "campaign" => array_map("strval", campaign(8)));
');

	if ($run === null) {
		pg_assert_true(true, 'PHP or SQLite is not available here');
		return;
	}

	pg_assert_same(array('answer' => -1, 'campaign' => array('ready', '0')), $run, 'a scheduled one has Cancel Campaign');
}

// A stopped campaign still says what went out.
function test_sms_campaign_stop_keeps_the_result()
{
	pg_assert_true(pg_sms_campaign_has_result(array('status' => 'queued', 'queued_at' => 5)));
	pg_assert_true(pg_sms_campaign_has_result(array('status' => 'cancelled', 'queued_at' => 5)), 'stopped while sending');
	pg_assert_false(pg_sms_campaign_has_result(array('status' => 'cancelled', 'queued_at' => 0)), 'cancelled before its time');
	pg_assert_false(pg_sms_campaign_has_result(array('status' => 'ready', 'queued_at' => 0)));
}

function test_sms_campaign_stop_is_wired()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_sms_campaign.php');
	pg_assert_true(preg_match('/name="submit_stop"[^>]*data-confirm-content=/', $screen) === 1, 'the button asks first');
	pg_assert_contains('pg_sms_campaign_stop($id', $screen);

	// Stopped while the job was still queueing it: the rest goes as well.
	$queue_all = pg_test_function_source('pg_sms_campaign_queue_all');
	pg_assert_true(strpos($queue_all, 'pg_sms_campaign_take_back(') > strpos($queue_all, 'pg_sms_campaign_queue('), 'the job takes back what it queued after the stop');
	pg_assert_contains('pg_sms_campaign_unqueue(', pg_test_function_source('pg_sms_campaign_take_back'));

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/messages_campaigns.php');
	pg_assert_contains('pg_sms_campaign_has_result($campaign)', $list, 'the list keeps the result of a stopped campaign');
}
