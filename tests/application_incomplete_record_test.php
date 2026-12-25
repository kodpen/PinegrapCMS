<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of what counts as an entry of an application programme: a record
 * turned back to "Incomplete" is no entry until it is completed again,
 * unless a decision is recorded on it (pg_application_entry_counts() and its
 * SQL twin in includes/fn/application_programs.php), and every list reads
 * that one rule.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_my_reviews.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_lists.php');

function test_application_incomplete_record_is_no_entry()
{
	pg_assert_true(pg_application_entry_counts(1, 0), 'a complete record');
	pg_assert_false(pg_application_entry_counts(0, 0), 'one turned back, with no decision');
	pg_assert_false(pg_application_entry_counts(null, 0), 'one whose record is gone');

	foreach (array(1, 2, 3, 4) as $decision) {
		pg_assert_true(pg_application_entry_counts(0, $decision), 'a decided entry is left as it is: ' . $decision);
	}

	// The database's strings.
	pg_assert_true(pg_application_entry_counts('1', '0'));
	pg_assert_false(pg_application_entry_counts('0', '0'));
}

// The condition the lists read answers as the function does.
function test_application_incomplete_record_sql_agrees()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE forms (id INTEGER, complete INTEGER)');
	$pdo->exec('CREATE TABLE application_entries (id INTEGER, form_id INTEGER, decision INTEGER)');
	$expected = array();
	$id = 0;

	foreach (array(1, 0, null) as $complete) {
		foreach (array(0, 1, 2, 3, 4) as $decision) {
			$id++;

			if ($complete !== null) {
				$pdo->exec("INSERT INTO forms VALUES (" . $id . ", " . $complete . ")");
			}

			$pdo->exec("INSERT INTO application_entries VALUES (" . $id . ", " . $id . ", " . $decision . ")");

			if (pg_application_entry_counts($complete, $decision)) {
				$expected[] = $id;
			}
		}
	}

	$rows = $pdo->query('SELECT id FROM application_entries WHERE ' . pg_application_entry_counts_sql() . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
	pg_assert_same($expected, array_map('intval', $rows));
	// Beside another copy of the forms table, as the lists join it.
	$rows = $pdo->query('SELECT application_entries.id FROM application_entries LEFT JOIN forms ON forms.id = application_entries.form_id WHERE ' . pg_application_entry_counts_sql() . ' ORDER BY application_entries.id')->fetchAll(PDO::FETCH_COLUMN);
	pg_assert_same($expected, array_map('intval', $rows));
}

// Every count, queue, ranking and report asks the one rule.
function test_application_incomplete_record_is_left_out_of_every_list()
{
	foreach (array(
		'pg_application_program_list'       => 1,
		'pg_application_entry_override'     => 1,
		'pg_application_entry_card'         => 1,
		'_pg_application_reviewer_programs' => 2,
		'pg_application_my_queue'           => 1,
		'_pg_application_review_context'    => 1,
		'pg_application_reminders_run'      => 1,
		'pg_application_scores_refresh'     => 1,
		'pg_application_consensus_settle'   => 1,
		'pg_application_round_move_rows'    => 1,
		'pg_application_decision_where'     => 1,
		'pg_application_decision_counts_sql' => 1,
		'pg_application_decide'             => 1,
		'pg_application_repeat_rows'        => 1,
		'pg_application_reviewers'          => 2,
		'pg_application_assignment_read'    => 1,
		'pg_application_conflicts'          => 1,
		'pg_application_report'             => 2,
		'pg_application_fix_send'           => 1,
	) as $function => $times) {
		pg_assert_same($times, substr_count(pg_test_function_source($function), 'pg_application_entry_counts'), $function);
	}

	// The programme's screen (two counts) and the Site API (the count and the list).
	foreach (array('edit_application_program.php', 'includes/api/resources/application_programs.php') as $file) {
		pg_assert_same(2, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'pg_application_entry_counts_sql()'), $file);
	}
}
