<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found on the path of a job opening, from the notice
 * to the hire (docs/memory/core/job-opening-hunt.md).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

// The "Form submissions" rule deletes an applicant's submission: the entry
// with its scores and decision, and the reviewers' notes on it, go as well.
function test_job_opening_retention_takes_the_entry_and_its_reviews()
{
	$entries = pg_privacy_rule_entries('forms');

	pg_assert_true(in_array('application_reviews', $entries, true), 'the reviews');
	pg_assert_true(in_array('application_entries', $entries, true), 'the entry');
	pg_assert_false(in_array('application_reviewers', $entries, true), 'a juror is not the applicant');

	$scope = _pg_privacy_rule_scope(array('form_ids' => array(5), 'application_entry_ids' => array(9)));
	pg_assert_same(array(9), $scope['application_entry_ids'] ?? null, 'the scope carries the entries');
	pg_assert_same(array(), _pg_privacy_rule_scope(array())['application_entry_ids'] ?? null, 'none for another rule');

	pg_assert_contains("'application_entry_ids' =>", pg_test_function_source('pg_privacy_rule_one'), 'the rule finds them');
}
