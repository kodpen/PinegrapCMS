<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Unit tests: the upgrade step that brings the opt-in of the stored contacts
 * to their double opt-in confirmation (includes/fn/opt_in_confirmation.php), run
 * against SQLite in helpers/opt_in_confirmation_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

/** What the runs saw; null without pdo_sqlite. */
function _opt_in_confirmation_seen()
{
	static $seen = false;

	if ($seen === false) {
		$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/opt_in_confirmation_run.php') . ' 2>&1');
		$seen = json_decode((string) $output, true);
		$seen = is_array($seen) ? (empty($seen['skipped']) ? $seen : null) : array('output' => $output);
	}

	return $seen;
}

function test_opt_in_confirmation_changes_only_where_both_records_show_it()
{
	$seen = _opt_in_confirmation_seen();

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	// The line has the time the contact was made: a link still open works.
	$changed = array(
		'confirmation waits'                 => '0 unasked pending 1000',
		'refused before, another contact' => '0 refused 1000',
		'refused before, the log alone'   => '0 refused 1000',
		'another contact nobody asked'    => '0 unasked pending 1000',
		'asked by two contacts'           => '0 unasked pending 1000',
		'line written, contact not'       => '0 unasked pending 1000',
		'in a group that is no list'      => '0 unasked pending 1000',
	);

	foreach ($seen['states'] ?? array('output' => $seen['output'] ?? '') as $name => $state) {
		pg_assert_same($changed[$name] ?? '1', $state, $name);
	}

	pg_assert_same(29, count($seen['states'] ?? array()));

	// 'asked by two contacts' has two, and nothing was announced.
	pg_assert_same(7, $seen['lines'] ?? null);
	pg_assert_same(array('Contacts: the opt-in of 8 contacts is off until they confirm it'), $seen['run'][1] ?? null);
}

function test_opt_in_confirmation_step_writes_nothing_without_a_reason()
{
	$seen = _opt_in_confirmation_seen();

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(0, array('Contacts: no opt-in waits for a confirmation')), $seen['empty'] ?? $seen, 'nobody was asked');
	pg_assert_same(array(0, 0, 0, 0, 0), array_values($seen['without'] ?? array()), 'a table or the column is missing');
	pg_assert_same(array(0, 0), array_values($seen['without_there'] ?? array()), 'missing with contacts there');
	pg_assert_same(array(0, array('Contacts: no opt-in waits for a confirmation')), $seen['again'] ?? null, 'a second run');
}

function test_opt_in_confirmation_step_goes_on_in_the_next_pass()
{
	$seen = _opt_in_confirmation_seen();

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_contains('pause: ', $seen['pass_1'][0] ?? '');
	pg_assert_same(array('0 unasked pending 1000', '1'), array_slice($seen['pass_1'] ?? array(), 1));
	pg_assert_same(array('0 unasked pending 1000', '0 unasked pending 1000'), $seen['pass_last'] ?? null);
	pg_assert_true(($seen['passes'] ?? 20) < 20, 'the step ends');
}

// The line of the upgrade is nobody's answer today: it is neither announced
// nor pushed to İYS, and it is no sign of life for the retention rules.
function test_opt_in_confirmation_line_goes_nowhere()
{
	pg_assert_same(null, pg_consent_changed_event(1, array('channel' => 'email', 'purpose' => 'marketing', 'status' => 'refused', 'source' => 'upgrade'), 5));
	pg_assert_contains("('iys', 'erasure', 'upgrade')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/iys/client.php'));
	pg_assert_contains("array('panel', 'api', 'erasure', 'upgrade', 'account_unproven'), true)", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/iys/client.php'));
	pg_assert_contains("source NOT IN ('erasure', 'upgrade')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php'));
}
