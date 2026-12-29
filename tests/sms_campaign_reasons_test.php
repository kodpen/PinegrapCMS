<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reasons an SMS campaign tells of the messages that did not
 * go out (pg_sms_campaign_problems()): grouped, counted, the most frequent
 * first, only of this campaign.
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

function _sms_campaign_reasons_run(array $rows)
{
	$functions = '';

	foreach (array('pg_sms_campaign_problems', 'pg_sms_campaign_outbox_state_sql', 'pg_sms_campaign_reference_like') as $name) {
		$functions .= pg_test_function_source($name) . "\n";
	}

	return pg_test_php_run('
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sms_outbox (reference TEXT, status TEXT, attempts INTEGER, last_error TEXT, provider TEXT, expires_at INTEGER)");
$insert = $pdo->prepare("INSERT INTO sms_outbox VALUES (?, ?, ?, ?, ?, ?)");
foreach (json_decode(' . var_export(json_encode($rows), true) . ', true) as $row) { $insert->execute($row); }
function e($value) { return $value; }
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
' . $functions . '
echo json_encode(array_map(function ($p) { return $p["error"] . "=" . $p["count"]; }, pg_sms_campaign_problems(7)));
');
}

function test_the_reasons_of_a_campaigns_unsent_messages_are_counted()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$later = time() + 3600;
	$past = time() - 10;

	pg_assert_same(array('Refused=3', 'Stopped=2', 'No answer=1'), _sms_campaign_reasons_run(array(
		array('smscampaign:7:1', 'sent', 1, '', 'netgsm', $later),
		array('smscampaign:7:2', 'failed', 1, 'Stopped', 'netgsm', $later),
		array('smscampaign:7:3', 'failed', 1, 'Stopped', 'netgsm', $later),
		array('smscampaign:7:4', 'failed', 1, 'Refused', 'netgsm', $past),
		array('smscampaign:7:5', 'failed', 1, 'Refused', 'netgsm', $later),
		// Waits for its next attempt after a refusal.
		array('smscampaign:7:6', 'queued', 1, 'Refused', 'netgsm', $later),
		// A run was cut off while it sent this one: no attempt is counted.
		array('smscampaign:7:7', 'uncertain', 0, 'No answer', '', $later),
		// Not tried yet; tried again by hand; sent after a refusal.
		array('smscampaign:7:8', 'queued', 0, '', '', $later),
		array('smscampaign:7:9', 'queued', 0, 'Refused', 'netgsm', $later),
		array('smscampaign:7:10', 'sent', 2, 'Refused', 'netgsm', $later),
		// Expired messages have their own figure in the result.
		array('smscampaign:7:11', 'failed', 0, 'Expired', '', $past),
		array('smscampaign:7:12', 'queued', 1, 'Refused', 'netgsm', $past),
		// Another campaign's.
		array('smscampaign:70:1', 'failed', 1, 'Refused', 'netgsm', $later),
	)));

	pg_assert_same(array(), _sms_campaign_reasons_run(array(array('smscampaign:7:1', 'sent', 1, '', 'netgsm', $later))), 'nothing failed, nothing told');
}

function test_the_reason_lines_name_five_and_count_the_rest()
{
	$problems = array();

	foreach (array('<b>One</b>' => 1200, 'Two' => 9, 'Three' => 8, 'Four' => 7, 'Five' => 6, 'Six' => 5, 'Seven' => 1) as $error => $count) {
		$problems[] = array('error' => $error, 'count' => $count);
	}

	$lines = pg_sms_campaign_problem_lines($problems);
	pg_assert_same(6, count($lines));
	pg_assert_contains('<b>One</b>', $lines[0], 'plain text: the screen escapes it');
	pg_assert_contains(pg_format_number(1200, 0), $lines[0]);
	pg_assert_contains('Five', $lines[4]);
	pg_assert_contains('6', $lines[5], 'the sixth and the seventh reason, counted');

	pg_assert_same(1, count(pg_sms_campaign_problem_lines(array_slice($problems, 0, 1))));
	pg_assert_same(array(), pg_sms_campaign_problem_lines(array()));
}

function test_the_campaign_screen_tells_the_reasons()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_sms_campaign.php');
	pg_assert_contains('pg_sms_campaign_problem_lines(pg_sms_campaign_problems(', $source);
	pg_assert_contains("pg_settings_link('contact', 'pgset-sms')", $source, 'the way to the SMS settings');
}
