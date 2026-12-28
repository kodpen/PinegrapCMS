<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the Contacts list reads a batch (the 'joins' of
 * pg_list_table_source(), pg_contact_list_filter()): the count and the ids
 * of the batch with only the joins their condition and order name, then the
 * rows of those ids alone, and the same rows, counts and cursors as one read
 * of everything gives. The site is read by
 * helpers/contacts_list_batches_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The two walks of a case; null where the run is not possible.
function contacts_list_batches_test_run(array $case)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$case += array('role' => 0, 'filter' => 'default', 'groups' => array(1, 2, 3), 'state' => new stdClass(), 'sort' => null, 'search' => '');
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contacts_list_batches_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($answer) ? $answer : null;
}

function test_contacts_list_batch_reads_no_join_it_does_not_need()
{
	$answer = contacts_list_batches_test_run(array('role' => 3));

	if ($answer === null) {
		return;
	}

	list($ids, $count, $rows) = $answer['screen']['queries'][0];
	pg_assert_same(3, count($answer['screen']['queries'][0]), 'the ids, the count, the rows');
	pg_assert_same(2, count($answer['screen']['queries'][1]), 'a further batch is not counted');

	pg_assert_contains('SELECT COUNT(*), MAX(contacts.id) FROM contacts WHERE', $count, 'the count reads the contacts alone');

	foreach (array($count, $ids) as $query) {
		pg_assert_false(strpos($query, 'JOIN') !== false, 'no join: ' . $query);
		pg_assert_false(strpos($query, 'GROUP BY') !== false, 'nothing to group: ' . $query);
	}

	pg_assert_contains('LIMIT 6', $ids, 'one more than the batch');
	pg_assert_false(strpos($ids, 'first_name') !== false, 'the ids and the sort values only');
	pg_assert_contains('WHERE contacts.id IN (?, ?, ?, ?, ?) GROUP BY contacts.id', $rows, 'the rows of the batch alone');
}

function test_contacts_list_batch_joins_what_it_sorts_or_searches_by()
{
	$answer = contacts_list_batches_test_run(array('sort' => array('sort' => 'user', 'order' => 'asc')));

	if ($answer === null) {
		return;
	}

	list($ids, $count) = $answer['screen']['queries'][0];
	pg_assert_false(strpos($count, 'JOIN') !== false, 'the count needs no order');
	pg_assert_contains('AS contact_user', $ids);
	pg_assert_contains('GROUP BY contacts.id', $ids, 'two users may name one contact');
	pg_assert_false(strpos($ids, 'contact_scores') !== false);

	$answer = contacts_list_batches_test_run(array('search' => 'editor', 'joined_search' => true));
	pg_assert_contains('GROUP BY contacts.id', $answer['screen']['queries'][0][0], 'a joined search is grouped');

	// The screen's own search names the users as sets.
	$answer = contacts_list_batches_test_run(array('search' => 'p1'));
	pg_assert_false(strpos($answer['screen']['queries'][0][0], 'JOIN') !== false, 'a search joins nothing');
	pg_assert_contains('SELECT COUNT(*)', $answer['screen']['queries'][0][1]);
}

// A list that fits in its first batch is all there: counting it again read
// every contact a second time.
function test_contacts_list_that_fits_a_batch_is_not_counted()
{
	$answer = contacts_list_batches_test_run(array('search' => 'member'));

	if ($answer === null) {
		return;
	}

	pg_assert_same(2, count($answer['screen']['queries'][0]), 'the ids and the rows');
	pg_assert_same(1, $answer['screen']['batches'][0]['total'], 'the contact of two users counts once');
	pg_assert_same(4, $answer['screen']['batches'][0]['newest'], 'the highest id, as the count names it');

	$answer = contacts_list_batches_test_run(array('role' => 3, 'groups' => array()));
	pg_assert_same(1, count($answer['screen']['queries'][0]), 'no contact, no row to read');
}

// A set of ids is read before the sort, unless the sort is the index's own.
function test_contacts_list_group_sorted_by_a_name_is_grouped_first()
{
	$answer = contacts_list_batches_test_run(array('role' => 3, 'sort' => array('sort' => 'last_name', 'order' => 'asc')));

	if ($answer === null) {
		return;
	}

	pg_assert_contains(' GROUP BY contacts.id ORDER BY contacts.last_name asc', $answer['screen']['queries'][0][0]);

	$answer = contacts_list_batches_test_run(array('sort' => array('sort' => 'last_name', 'order' => 'asc')));
	pg_assert_false(strpos($answer['screen']['queries'][0][0], 'GROUP BY') !== false, 'no set, nothing to group');
}

function test_contacts_list_batches_are_the_rows_of_one_read()
{
	$cases = array(
		'the first screen' => array(array(), 23),
		'a user\'s groups' => array(array('role' => 3, 'groups' => array(1, 2)), 18),
		'a user without a group' => array(array('role' => 3, 'groups' => array()), 0),
		'one group' => array(array('state' => array('contact_group' => '2')), 7),
		'no group' => array(array('state' => array('contact_group' => '[None]')), 4),
		'checked groups and none' => array(array('state' => array('advanced_filters' => true, 'contact_groups' => array('3', '[None]'))), 10),
		'checked groups and none, a box typed' => array(array('state' => array('advanced_filters' => true, 'contact_groups' => array('3', '[None]'), 'company' => 'Firm')), 5),
		'checked groups, a box typed' => array(array('state' => array('advanced_filters' => true, 'contact_groups' => array('3', '2'), 'company' => 'Firm')), 7),
		'nothing checked' => array(array('state' => array('advanced_filters' => true, 'contact_groups' => array())), 0),
		'customers' => array(array('filter' => 'my_customers'), 2),
		'contacts of a user' => array(array('filter' => 'my_contacts_by_user'), 2),
		'by name, with empty ones' => array(array('sort' => array('sort' => 'last_name', 'order' => 'desc')), 23),
		'by user' => array(array('sort' => array('sort' => 'user', 'order' => 'desc')), 23),
		'by score' => array(array('sort' => array('sort' => 'score', 'order' => 'desc')), 23),
		'a search' => array(array('search' => 'p1'), 11),
		'a search by the editor' => array(array('search' => 'editor'), 3),
		'a search by the user' => array(array('search' => 'member'), 1),
		'a word left out' => array(array('search' => '!editor'), 20),
		'the whole period' => array(array('whole' => true, 'role' => 3, 'groups' => array(1, 2)), 18),
	);

	foreach ($cases as $name => $case) {
		$answer = contacts_list_batches_test_run($case[0]);

		if ($answer === null) {
			return;
		}

		pg_assert_same($case[1], $answer['screen']['batches'][0]['total'], $name . ': the count');
		pg_assert_same($answer['whole']['batches'], $answer['screen']['batches'], $name . ': the rows, their order and the cursors');

		$ids = array();

		foreach ($answer['screen']['batches'] as $batch) {
			$ids = array_merge($ids, array_column($batch['rows'], 'id'));
		}

		pg_assert_same($case[1], count(array_unique($ids)), $name . ': every contact once');
		pg_assert_same($case[1], count($ids), $name . ': no contact twice');
	}
}

function test_contacts_list_conditions_multiply_no_contact()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

	pg_assert_same('(0 = 1)', pg_contact_list_groups_sql(0, false));
	pg_assert_same(3, substr_count(pg_contact_list_groups_sql(3, true), '?'));

	foreach (array_keys(pg_contact_list_filters(0)) as $filter) {
		if (in_array($filter, array('all_duplicate_contacts', 'hot_contacts', 'suppressed'), true)) {
			continue;
		}

		pg_assert_same('', pg_contact_list_view($filter)['join'], $filter . ' is a condition, not a join');
	}
}

function test_list_table_joined_takes_what_is_named()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

	$joins = array('a' => 'LEFT JOIN x AS a ON 1', 'aa' => 'LEFT JOIN x AS aa ON 1');
	pg_assert_same('t LEFT JOIN x AS a ON 1 LEFT JOIN x AS aa ON 1', pg_list_table_joined('t', $joins));
	pg_assert_same('t LEFT JOIN x AS aa ON 1', pg_list_table_joined('t', $joins, 'aa.id = 1'));
	pg_assert_same('t', pg_list_table_joined('t', $joins, 't.a = 1'));
}
