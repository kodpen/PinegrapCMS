<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hold a live download link puts on an erasure
 * (includes/fn/privacy.php): an answered information request whose link
 * still works and has not been downloaded holds the person's erasure, at
 * every door; a downloaded, ended or withdrawn link does not.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

function privacy_erase_link_hold_test_db_stub()
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}
}

// Only a link that works and was not downloaded since it was made holds.
function test_privacy_erase_link_holds_only_a_live_link_not_downloaded()
{
	$now = mktime(12, 0, 0, 12, 5, 2026);
	$sent = array(array('action' => 'link', 'created_at' => $now - 3600));
	$downloaded = array_merge(array(array('action' => 'download', 'created_at' => $now - 60)), $sent);
	$withdrawn = array_merge(array(array('action' => 'revoke', 'created_at' => $now - 60)), $sent);

	pg_assert_true(pg_privacy_erase_link_holds(pg_privacy_link_state($sent, $now + 86400, $now)), 'live, not downloaded: holds');
	pg_assert_false(pg_privacy_erase_link_holds(pg_privacy_link_state($downloaded, $now + 86400, $now)), 'downloaded: free');
	pg_assert_false(pg_privacy_erase_link_holds(pg_privacy_link_state($sent, $now - 1, $now)), 'ended: free');
	pg_assert_false(pg_privacy_erase_link_holds(pg_privacy_link_state($withdrawn, null, $now)), 'withdrawn: free');
	pg_assert_false(pg_privacy_erase_link_holds(pg_privacy_link_state(array(), null, $now)), 'no link: free');

	// A link sent again starts the wait again: the download came through the
	// earlier link.
	$again = array_merge(array(array('action' => 'link', 'created_at' => $now - 30)), $downloaded);
	pg_assert_true(pg_privacy_erase_link_holds(pg_privacy_link_state($again, $now + 86400, $now)), 'a new link not downloaded: holds');
}

// The person's answered information requests, found as the erase entry finds
// their requests: no other person's, no other kind, no open one.
function test_privacy_erase_link_requests_query()
{
	privacy_erase_link_hold_test_db_stub();
	$scope = array(
		'user_ids' => array(7), 'contact_ids' => array(12), 'emails' => array('ali@example.com'),
		'order_ids' => array(), 'form_ids' => array(), 'phones' => array(), 'tokens' => array(), 'request_ids' => array(),
	);
	$sql = pg_privacy_erase_link_requests_query($scope);

	pg_assert_contains('FROM privacy_requests WHERE (' . pg_privacy_erase_where(pg_privacy_erase_tables()['privacy_requests']['find'], $scope) . ')', $sql, 'the erase entry\'s scope');
	pg_assert_contains("(kind = 'information') AND (status = 'answered')", $sql, 'answered information requests');

	$empty = array_map(function () { return array(); }, $scope);
	pg_assert_same('', pg_privacy_erase_link_requests_query($empty), 'nothing to match: no statement');
}

// The engine holds on the dry run and the apply, after an open request's
// hold, with the requests whose links hold it.
function test_privacy_erase_holds_for_a_live_link()
{
	$erase = pg_test_function_source('pg_privacy_erase');

	pg_assert_contains("\$result['links'] = pg_privacy_erase_live_links(\$scope);", $erase, 'the reader');
	pg_assert_contains("\$result['status'] = 'link';", $erase, 'its own status');
	pg_assert_true(strpos($erase, "'request';") < strpos($erase, "'link';"), 'after the open request');
	pg_assert_true(strpos($erase, "'link';") < strpos($erase, 'pg_privacy_erase_run($scope, false)'), 'before the dry run, so before the apply');

	$reader = pg_test_function_source('pg_privacy_erase_live_links');
	pg_assert_contains('pg_privacy_link_state(pg_privacy_request_history(', $reader, 'downloaded is what the drawer reads');
	pg_assert_contains('pg_privacy_erase_link_holds(', $reader, 'the one rule');
}

// "Erase and send" stops before the e-mail, the gather shows the warning and
// no "Erase and send" button, the screen shows the links.
function test_privacy_erase_link_hold_doors()
{
	$send = pg_test_function_source('pg_privacy_request_send');
	pg_assert_contains("return 'link';", $send, 'Send answers its own code');
	pg_assert_true(strpos($send, "return 'link';") < strpos($send, 'email('), 'before the e-mail');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/privacy_erase.php');
	pg_assert_contains("\$privacy_erase_result['status'] === 'link'", $screen, 'the erase screen reads the status');
	pg_assert_contains("pg_privacy_request_link_links(\$privacy_erase_result['links'], time())", $screen, 'and links the requests');

	$drawer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
	pg_assert_contains("in_array(\$gathered['status'] ?? '', array('request', 'link', 'invoice'), true)", $drawer, 'no Erase and send while held');

	$errors = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/privacy_centre_requests.php');
	pg_assert_contains("'link'       => lang(", $errors, 'Send\'s message');
}

// Each held request is a link to its Answer tab with the link's end.
function test_privacy_request_link_links()
{
	$now = mktime(12, 0, 0, 12, 5, 2026);
	$html = pg_privacy_request_link_links(array(array('id' => 8, 'kind' => 'information', 'received_at' => $now - 86400, 'due_at' => $now, 'expires_at' => $now + 86400)), $now);

	pg_assert_contains('href="privacy_centre.php?view=requests&amp;request=8&amp;tab=answer"', $html, 'the request\'s Answer tab');
	pg_assert_contains(h(lang('Not downloaded yet')), $html, 'not downloaded');
	pg_assert_same('', pg_privacy_request_link_links(array(), $now), 'none');
}

// The passive contacts rule skips the person, after an open request.
function test_privacy_retention_skips_a_live_link()
{
	$reasons = pg_privacy_rule_skip_reasons();

	pg_assert_true(array_search('link', $reasons, true) === array_search('request', $reasons, true) + 1, 'right after the open request');
	pg_assert_true(pg_privacy_rules_labels()['skips']['link'] !== '', 'its label');
	pg_assert_contains("\$facts['link'] = count(pg_privacy_erase_live_links(\$scope));", pg_test_function_source('pg_privacy_rule_facts'), 'the one reader');
}
