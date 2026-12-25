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
