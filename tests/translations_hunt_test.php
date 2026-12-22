<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Translations screen and its updates: the glossary save over the API
 * refuses the repeats the screen refuses, the Suspicious tile follows a
 * save, an update that failed as a whole can be tried again, and the
 * screen keeps following a Claude update through a dropped request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/activity.php');

// The body of function $name in $file, up to the next top-level function.
function translations_hunt_test_body($file, $name)
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
	$start = strpos($source, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . ' exists in ' . $file);
	$end = strpos($source, "\nfunction ", $start + 1);

	return substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
}

// "apple" beside "Apple", or a term for one language beside the same term
// for every language, sent two instructions to the engines: the API saved
// what the Glossary tab refuses.
function test_translations_api_glossary_save_refuses_a_repeat()
{
	$body = translations_hunt_test_body('includes/translate/api.php', 'translate_api_glossary_save');
	$check = strpos($body, 'pg_tr_glossary_repeat(');
	$repeat = translations_hunt_test_body('includes/translate/glossary.php', 'pg_tr_glossary_repeat');
	$rehearsal = strpos($body, 'api_dry_run_stop(');

	pg_assert_true($check !== false, 'the save looks for a repeat as the screen does');
	pg_assert_true(strpos($body, "'duplicate_term'") !== false, 'a repeat is refused with duplicate_term');
	pg_assert_true(($check !== false) && ($check < $rehearsal), 'a rehearsal makes the check too');
	pg_assert_true(strpos($repeat, 'pg_tr_glossary_duplicate(') !== false, 'compared as the screen compares');
	pg_assert_true(strpos($repeat, "language IN ('', '") !== false, 'a term for one language is held against the every-language ones');
}

// The Suspicious tile carries the class countState() moves.
function test_translations_suspicious_tile_follows_a_save()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/translations.php');

	pg_assert_true((bool) preg_match("~in_array\(\\\$key, array\('all', 'pending', 'machine', 'reviewed', 'suspicious'\), true\) \? ' pg-tr-chip-count~", $source), 'the Suspicious tile is a chip count');
	pg_assert_contains('.pg-tr-chip-count[data-state="suspicious"]', file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/translations.js'), 'the script moves it');
}

// An update that failed as a whole skipped the texts it never reached;
// those are tried again as its failed texts are.
function test_translations_retry_statuses()
{
	pg_assert_same(array('failed'), pg_tr_activity_retry_statuses('done'), 'a done update: its failed texts');
	pg_assert_same(array('failed', 'skipped'), pg_tr_activity_retry_statuses('failed'), 'a failed update: the ones it never reached too');
	pg_assert_same(array('failed'), pg_tr_activity_retry_statuses('cancelled'), 'a cancelled update: what was skipped was stopped on purpose');
}

function test_translations_retry_and_fallback_share_the_statuses()
{
	pg_assert_contains('pg_tr_activity_retry_statuses(', translations_hunt_test_body('includes/translate/activity.php', 'pg_tr_activity_retry'), 'the retry');
	pg_assert_contains('pg_tr_activity_retry_statuses(', translations_hunt_test_body('includes/translate/activity.php', 'pg_tr_activity_job_detail'), 'the drawer counts what it can retry');
	pg_assert_contains('pg_tr_activity_retry_statuses(', translations_hunt_test_body('includes/translate/jobs.php', 'pg_tr_job_fallback'), 'the fallback');
	pg_assert_contains('data.retryable', file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/translations.js'), 'the drawer offers the retry by that count');
}

// Following Claude's update, a request that got no answer is waited out.
function test_translations_queue_watch_waits_out_a_dropped_request()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/translations.js');
	$start = strpos($source, 'function watchQueueJob(');
	$body = substr($source, $start, strpos($source, '    function prepareJob(', $start) - $start);

	pg_assert_contains('error.transient', $body, 'a transient error is told apart');
}
