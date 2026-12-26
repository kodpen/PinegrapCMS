<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the Applications and Decisions tabs of an application programme read
 * one page at a time (includes/fn/application_lists.php): the page of a
 * ranked category with its ranks and its cut-off row, the address a save
 * goes back to, the search, the counts over all entries, the marks of the
 * entries drawn, and the scores written many rows at a time.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/application_lists.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_lists.php');
}

function test_application_lists_range_holds_the_page_to_the_list()
{
	pg_assert_same(array('page' => 1, 'pages' => 3, 'total' => 250, 'offset' => 0, 'first' => 1, 'last' => 100), pg_application_list_range(250, 1));
	pg_assert_same(array('page' => 3, 'pages' => 3, 'total' => 250, 'offset' => 200, 'first' => 201, 'last' => 250), pg_application_list_range(250, '3'));
	pg_assert_same(3, pg_application_list_range(250, 99)['page'], 'a page past the end is the last one');
	pg_assert_same(1, pg_application_list_range(250, '-2')['page']);
	pg_assert_same(1, pg_application_list_range(250, array('2'))['page']);
	pg_assert_same(array('page' => 1, 'pages' => 1, 'total' => 0, 'offset' => 0, 'first' => 0, 'last' => 0), pg_application_list_range(0, 4));
	pg_assert_same(1, pg_application_list_range(100, 2)['pages'], 'a hundred entries are one page');
}

function test_application_lists_address_keeps_the_view()
{
	pg_assert_same('', pg_application_list_address(array()));
	pg_assert_same('&category=Law+%26+Arts', pg_application_list_address(array('category' => 'Law & Arts', 'query' => '')));
	pg_assert_same('&category=&page=2', pg_application_list_address(array('category' => ''), 2), 'the entries with no category are a category too');
	pg_assert_same('&filter=all&query=MER+12&page=3', pg_application_list_address(array('filter' => 'all', 'query' => 'MER 12'), 3));
	pg_assert_same('&filter=round', pg_application_list_address(array('filter' => 'round', 'category' => null), 1));
}

// Rank and cut-off are those of the category, not of the page.
function test_application_lists_entries_page_keeps_ranks_and_the_cut()
{
	$ranked = range(1001, 1250);
	$rest = range(2001, 2030);

	$first = pg_application_entries_page($ranked, $rest, 150, 1);
	pg_assert_same(280, $first['total']);
	pg_assert_same(100, count($first['rows']));
	pg_assert_same(1, $first['rows'][1001]);
	pg_assert_same(-1, $first['cut_at'], 'the cut is on another page');
	pg_assert_same(2, $first['cut_page']);

	$second = pg_application_entries_page($ranked, $rest, 150, 2);
	pg_assert_same(101, $second['rows'][1101], 'the rank goes on from the page before');
	pg_assert_same(50, $second['cut_at']);

	$third = pg_application_entries_page($ranked, $rest, 150, 3);
	pg_assert_same(250, $third['rows'][1250]);
	pg_assert_same(0, $third['rows'][2001], 'an entry with no review has no rank');
	pg_assert_same(80, count($third['rows']));
}

function test_application_lists_entries_page_draws_the_cut_once()
{
	$ranked = range(1, 200);

	// At a page's edge it opens the next page.
	pg_assert_same(-1, pg_application_entries_page($ranked, array(), 100, 1)['cut_at']);
	pg_assert_same(0, pg_application_entries_page($ranked, array(), 100, 2)['cut_at']);

	// Everybody in: after the last entry, on the last page.
	pg_assert_same(-1, pg_application_entries_page($ranked, array(), 200, 1)['cut_at']);
	$last = pg_application_entries_page($ranked, array(), 200, 2);
	pg_assert_same(100, $last['cut_at']);
	pg_assert_same(2, $last['cut_page']);

	// Everybody ranked is in and unranked ones follow: before the first of them.
	pg_assert_same(3, pg_application_entries_page(array(1, 2, 3), array(9), 3, 1)['cut_at']);

	pg_assert_same(0, pg_application_entries_page(array(1, 2), array(), 0, 1)['cut_at'], 'nobody in');
	pg_assert_same(-1, pg_application_entries_page(array(), array(), 0, 1)['cut_at'], 'an empty category has no cut row');
	pg_assert_same(-1, pg_application_entries_page(array(1, 2), array(), -1, 1)['cut_at'], 'no cut set');
	pg_assert_same(0, pg_application_entries_page(array(1, 2), array(), -1, 1)['cut_page']);
}

function test_application_lists_a_found_entry_keeps_its_rank()
{
	$page = pg_application_entries_page(range(1, 250), array(900), 120, 1, array(180 => true, 7 => true, 900 => true, 5555 => true));
	pg_assert_same(array(7 => 7, 180 => 180, 900 => 0), $page['rows'], 'in the order of the ranking; one of another category is left out');
	pg_assert_same(3, $page['total']);
	pg_assert_same(-1, $page['cut_at'], 'no cut row across found entries');
	pg_assert_same(0, $page['cut_page']);
}

function test_application_lists_search_reads_the_code_or_the_number()
{
	$where = pg_application_list_search_where(array('mer', '#123'));
	pg_assert_same(2, substr_count($where['sql'], 'forms.reference_code LIKE ?'), 'every word is looked for');
	pg_assert_contains(' AND ', $where['sql']);
	pg_assert_same(1, substr_count($where['sql'], 'application_entries.form_id = ?'), 'only a number is one');
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));
	pg_assert_true(in_array(123, $where['params'], true));
	pg_assert_same(array('sql' => '', 'params' => array()), pg_application_list_search_where(array()));
}

function test_application_lists_counts_are_of_all_entries()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE forms (id INTEGER, complete INTEGER)');
	$pdo->exec('CREATE TABLE application_entries (id INTEGER, form_id INTEGER, program_id INTEGER, round INTEGER, shortlisted INTEGER, decision INTEGER)');

	foreach (array(
		// round, shortlisted, decision, complete
		array(1, 0, 2, 1), array(1, 1, 1, 1), array(2, 1, 0, 1), array(2, 0, 3, 1),
		array(2, 0, 0, 1), array(2, 0, 0, 0), array(2, 0, 4, 0),
	) as $i => $row) {
		$pdo->exec('INSERT INTO forms VALUES (' . $i . ', ' . $row[3] . ')');
		$pdo->exec('INSERT INTO application_entries VALUES (' . $i . ', ' . $i . ', 5, ' . $row[0] . ', ' . $row[1] . ', ' . $row[2] . ')');
	}

	$statement = $pdo->prepare(pg_application_decision_counts_sql());
	$statement->execute(array(2, 2, 5));
	$row = array_map('intval', $statement->fetch(PDO::FETCH_ASSOC));
	pg_assert_same(array('all' => 6, 'round' => 4, 'shortlist' => 3, 'accepted' => 1, 'rejected' => 1, 'waitlisted' => 1, 'declined' => 1), array(
		'all' => $row['all_rounds'], 'round' => $row['this_round'], 'shortlist' => $row['shortlist'],
		'accepted' => $row['accepted'], 'rejected' => $row['rejected'], 'waitlisted' => $row['waitlisted'], 'declined' => $row['declined'],
	));
}

// The marks of the page drawn are those the whole programme gives.
function test_application_lists_repeats_of_a_page_match_the_whole()
{
	$rows = array();

	for ($id = 1; $id <= 400; $id++) {
		$rows[] = array(
			'id' => $id, 'form_id' => 1000 + $id, 'reference_code' => 'MER' . $id, 'decision' => $id % 5, 'mailed_at' => 0, 'email' => '',
			'address' => ($id % 3) ? 'school' . ($id % 40) . '@example.ie' : '',
			'user_id' => ($id % 7) ? 0 : $id % 9,
			'contact_id' => ($id % 11) ? 0 : $id % 13,
		);
	}

	$whole = pg_application_repeats($rows);
	$ids = range(120, 219);
	$near = pg_application_repeat_rows_near($rows, $ids);
	$page = pg_application_repeats($near);
	pg_assert_true(count($near) < 400, 'fewer rows are grouped');

	foreach ($ids as $id) {
		pg_assert_same($whole[$id] ?? null, $page[$id] ?? null, 'entry ' . $id);
	}

	pg_assert_same(array(), pg_application_repeat_rows_near($rows, array()));
}

function test_application_lists_scores_are_written_many_at_a_time()
{
	$changed = array();

	for ($id = 1; $id <= 1201; $id++) {
		$changed[$id] = array(700 + $id % 10, 650, 40, $id % 3);
	}

	$statements = pg_application_scores_write_sql($changed);
	pg_assert_same(3, count($statements), '500 entries a statement');
	pg_assert_same(array(), pg_application_scores_write_sql(array()));

	$one = pg_application_scores_write_sql(array(7 => array('701', 650, 40, 1), 9 => array(702, 651, 41, 0)))[0];
	pg_assert_contains('score_raw = CASE id WHEN 7 THEN 701 WHEN 9 THEN 702 END', $one);
	pg_assert_contains('consensus = CASE id WHEN 7 THEN 1 WHEN 9 THEN 0 END', $one);
	pg_assert_contains('WHERE id IN (7,9)', $one);
}

function test_application_lists_screen_reads_and_draws_one_page()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	$entries = strpos($source, '// The Applications tab');
	$decisions = strpos($source, '// The Decisions tab');
	$entries_tab = substr($source, $entries, $decisions - $entries);
	$decisions_tab = substr($source, $decisions, strpos($source, 'echo pg_page_shell(') - $decisions);

	pg_assert_contains('pg_application_entries_page(', $entries_tab);
	pg_assert_contains('pg_application_decision_counts(', $decisions_tab);
	pg_assert_false(strpos($source, "pg_application_decision_rows(\$ap_program, 'all')") !== false, 'neither the tab nor a save reads every entry');

	foreach (array($entries_tab, $decisions_tab) as $tab) {
		pg_assert_contains('pg_application_list_pager_html(', $tab);
		pg_assert_contains('pg_application_list_search_html(', $tab);
		pg_assert_contains('pg-seg-count', $tab, 'the filters say how many entries they hold');
	}

	// The head's box says what it ticks, and only drawn rows can be ticked.
	pg_assert_contains("lang('Tick all on this page')", $decisions_tab);
	pg_assert_false(strpos($decisions_tab, "lang('Tick all')") !== false);
	pg_assert_contains("lang('Leave without saving the decisions you chose?')", $decisions_tab);
	pg_assert_contains('a[data-pg-ap-leave]', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/application_program.js'));
}
