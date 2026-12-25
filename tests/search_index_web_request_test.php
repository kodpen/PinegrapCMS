<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a search index run started from the panel: it is accepted only as
 * a POST carrying the session's form token (a cross-site link cannot start a
 * crawl in a manager's session), and it saves and closes the session before
 * the first page is drawn, so the manager's other panel requests do not wait
 * on the session lock for the whole run. The run itself needs a database, so
 * its wiring is read from the source.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');

function test_search_index_web_request_needs_post_and_token()
{
	pg_assert_true(pg_search_index_web_request_valid('POST', 'abc', 'abc'), 'POST with the token');
	pg_assert_true(pg_search_index_web_request_valid('post', 'abc', 'abc'), 'method letter case');
	pg_assert_false(pg_search_index_web_request_valid('GET', 'abc', 'abc'), 'GET, even with the token');
	pg_assert_false(pg_search_index_web_request_valid('POST', '', 'abc'), 'no token posted');
	pg_assert_false(pg_search_index_web_request_valid('POST', 'abd', 'abc'), 'wrong token');
	pg_assert_false(pg_search_index_web_request_valid('POST', '', ''), 'no session token');
	pg_assert_false(pg_search_index_web_request_valid('POST', array('abc'), 'abc'), 'token posted as an array');
	pg_assert_false(pg_search_index_web_request_valid(null, 'abc', 'abc'), 'no method');
}

function test_search_index_closes_session_before_rendering()
{
	$src = pg_test_read_source(PG_FUNCTIONS_DIR . '/update_search_index.php');
	$read = strpos($src, "\$userid = \$_SESSION['sessionuserid']");
	$close = strpos($src, 'session_write_close();');
	$check = strpos($src, 'pg_user_row_runs_manager_tools(pg_session_manager_row(');
	$valid = strpos($src, 'pg_search_index_web_request_valid(');
	$render = strpos($src, 'get_page_content(');
	pg_assert_true($read !== false && $close !== false && $check !== false && $valid !== false && $render !== false, 'wiring present');
	pg_assert_true($read < $close && $close < $check && $check < $valid && $valid < $render, 'session read, closed, user checked, request checked, then pages drawn');
	pg_assert_false(strpos($src, 'unset($_SESSION);'), 'session closed, not only unset');
	pg_assert_false(strpos($src, 'window.location.replace('), 'the window carries on with a POST, not a GET');
}

function test_search_audits_screen_posts_index_step()
{
	$src = pg_test_read_source(PG_FUNCTIONS_DIR . '/search_audits.php');
	pg_assert_false(strpos($src, 'fetch("update_search_index.php?continue=1", { credentials: "same-origin" })'), 'no bare GET');
	pg_assert_contains('fetch("update_search_index.php", { method: "POST", body: indexBody, credentials: "same-origin" })', $src);
	pg_assert_contains('indexBody.append("token", token);', $src);
}

function test_search_index_background_run_like_other_jobs()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/update_search_index.php');

	// The Host header says nothing about who started the run: only the
	// command line and the general job's dispatcher are background runs.
	pg_assert_false(strpos($src, 'HTTP_HOST'), 'no run decision read from the Host header');

	$kind = strpos($src, '$search_index_web = !pg_cron_is_background_run() && !defined(\'PG_SEARCH_INDEX_INSTALL\');');
	$gate = strpos($src, 'if ($search_index_web) {');
	$read = strpos($src, "\$userid = \$_SESSION['sessionuserid']");
	$check = strpos($src, 'pg_user_row_runs_manager_tools(pg_session_manager_row(');
	$render = strpos($src, 'get_page_content(');
	pg_assert_true($kind !== false && $gate !== false && $read !== false && $check !== false && $render !== false, 'wiring present');
	pg_assert_true($kind < $gate && $gate < $read && $read < $check && $check < $render, 'a web run is checked before any page is drawn');

	pg_assert_contains("pg_cron_claim('update_search_index', pg_search_index_claim_seconds(\$search_index_web))", $src);
	pg_assert_contains('} elseif ($search_index_web) {' . "\n" . '    $search_index_budget = ', $src);
	pg_assert_false(strpos($src, "if (!defined('PG_CRON_DISPATCH')\n        && !pg_search_index_web_request_valid("), 'every web run posts the token');
}
