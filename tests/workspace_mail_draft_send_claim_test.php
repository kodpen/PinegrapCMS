<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the claim Send takes on an e-mail draft
 * (includes/workspace/mail_drafts.php): when a claim counts as free, the
 * conditional UPDATE that takes it, and the wiring into the panel's two
 * send paths and the API's draft send. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_mail_draft_send_claim_test_source($relative)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
}

function test_workspace_mail_draft_send_claim_free()
{
	$now = 1800000000;
	$after = ws_mail_draft_claim_after();

	pg_assert_true($after >= 120 && $after <= 600, 'a short time, past a request\'s run');
	pg_assert_true(ws_mail_draft_claim_free(0, $now), 'a draft nobody is sending');
	pg_assert_false(ws_mail_draft_claim_free($now, $now), 'claimed this second');
	pg_assert_false(ws_mail_draft_claim_free($now - $after + 1, $now), 'a young claim is never raced');
	pg_assert_true(ws_mail_draft_claim_free($now - $after, $now), 'an old claim left by a dead request is free again');
}

function test_workspace_mail_draft_send_claim_sql()
{
	$now = 1800000000;
	$sql = ws_mail_draft_claim_sql(42, $now);

	pg_assert_contains("UPDATE ws_mail_items SET sent_at = '" . $now . "'", $sql, 'the claim time');
	pg_assert_contains("id = '42'", $sql, 'one draft');
	pg_assert_contains("send_state = 'draft'", $sql, 'only a draft');
	pg_assert_contains("(sent_at = 0 OR sent_at <= '" . ($now - ws_mail_draft_claim_after()) . "')", $sql, 'only a free claim');
	pg_assert_contains("sent_at = '" . $now . "'", ws_mail_draft_release_sql(42, $now), 'released only while it is this claim');
	pg_assert_contains("SET sent_at = 0", ws_mail_draft_release_sql(42, $now), 'as it was');
}

function test_workspace_mail_draft_send_claim_wiring()
{
	$actions = workspace_mail_draft_send_claim_test_source('includes/workspace/actions.php');
	pg_assert_same(2, substr_count($actions, '$claim = ws_mail_draft_send_claim($viewer, $request);'), 'the answer and the new mail claim before they send');
	pg_assert_same(3, substr_count($actions, 'ws_mail_draft_release($claim);'), 'both give it back when the send fails, the answer also when somebody wrote meanwhile');
	pg_assert_true(strpos($actions, 'ws_mail_draft_sent_gone(') === false, 'no read without a claim');
	pg_assert_true(strpos($actions, '$claim = ws_mail_draft_send_claim($viewer, $request);') < strpos($actions, "\$result = ws_mail_send(\$viewer, array('conversation_id' => \$conversation_id"),
		'before the answer is stored');

	$api = workspace_mail_draft_send_claim_test_source('includes/workspace/api_mail_drafts.php');
	pg_assert_true(strpos($api, 'ws_mail_draft_claim(') !== false && strpos($api, 'ws_mail_draft_claim(') < strpos($api, 'ws_api_mail_send_checked($viewer, ws_api_mail_draft_mail('),
		'the API claims before it sends');

	$drafts = workspace_mail_draft_send_claim_test_source('includes/workspace/mail_drafts.php');
	pg_assert_contains('mysqli_affected_rows(db::$con) === 1', $drafts, 'the affected row decides');
	pg_assert_contains('register_shutdown_function(', $drafts, 'a fatal error or a timeout gives the claim back');
}
