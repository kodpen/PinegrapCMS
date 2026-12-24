<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the star rating of a record and the lists ordered by it: which
 * ratings count and once a member (pg_comment_ratings_sql()), the order of a
 * record list (pg_sw_counter_order(), pg_place_list_order()), and that every
 * average of the product is worked out by the one query.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');

// A comment row: item, member, stars, time, and what differs from a published
// comment on page 12 of a record.
function _test_rating_comment($item, $user, $stars, $time, $more = array())
{
	return $more + array('page_id' => 12, 'item_id' => $item, 'item_type' => 'submitted_form', 'published' => 1,
		'created_user_id' => $user, 'created_timestamp' => $time, 'rating' => $stars);
}

// The rows of $sql over SQLite holding records 1 to 6 and $comments; null
// without SQLite. MySQL's functions SQLite lacks are registered, two of them
// under a name of their own as SQLite reads RIGHT and IF as keywords.
function _test_rating_run($comments, $sql)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$pdo = class_exists('Pdo\\Sqlite') ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	// PDO::sqliteCreateFunction() is deprecated from PHP 8.5 on, where the
	// SQLite class of its own has it.
	$add = function ($name, $does, $takes = -1) use ($pdo) {
		return ($pdo instanceof \Pdo\Sqlite) ? $pdo->createFunction($name, $does, $takes) : $pdo->sqliteCreateFunction($name, $does, $takes);
	};
	$add('LPAD', function ($s, $n, $with) { return str_pad((string) $s, (int) $n, (string) $with, STR_PAD_LEFT); }, 3);
	$add('CONCAT', function () { return implode('', func_get_args()); });
	$add('T_RIGHT', function ($s, $n) { return substr((string) $s, -(int) $n); }, 2);
	$add('T_IF', function ($is, $then, $else) { return $is ? $then : $else; }, 3);
	$pdo->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY, submitted_timestamp INT)');
	$pdo->exec('INSERT INTO forms VALUES (1, 100), (2, 200), (3, 300), (4, 400), (5, 500), (6, 600)');
	$pdo->exec('CREATE TABLE comments (id INTEGER PRIMARY KEY, page_id INT, item_id INT, item_type TEXT, published INT, created_user_id INT, created_timestamp INT, rating INT)');

	foreach ($comments as $c) {
		$pdo->prepare('INSERT INTO comments (page_id, item_id, item_type, published, created_user_id, created_timestamp, rating) VALUES (?, ?, ?, ?, ?, ?, ?)')
			->execute(array($c['page_id'], $c['item_id'], $c['item_type'], $c['published'], $c['created_user_id'], $c['created_timestamp'], $c['rating']));
	}

	return $pdo->query(str_replace(array('RIGHT(', 'IF('), array('T_RIGHT(', 'T_IF('), $sql))->fetchAll(PDO::FETCH_ASSOC);
}

function _test_rating_ids($comments, $order)
{
	$rows = _test_rating_run($comments, 'SELECT forms.id FROM forms ' . $order['join'] . ' ORDER BY ' . $order['sql']);

	return ($rows === null) ? null : array_map('intval', array_column($rows, 'id'));
}

function test_record_rating_counts_a_members_newest_alone()
{
	$comments = array(
		// Member 7 changes their mind, twice within one second.
		_test_rating_comment(1, 7, 1, 1000), _test_rating_comment(1, 7, 2, 2000), _test_rating_comment(1, 7, 5, 2000),
		_test_rating_comment(1, 8, 2, 900),
		// A later comment without stars is no rating: the earlier one stands.
		_test_rating_comment(2, 7, 4, 1000), _test_rating_comment(2, 7, 0, 3000),
		// Two guests are two ratings.
		_test_rating_comment(3, 0, 1, 1000), _test_rating_comment(3, 0, 4, 1000),
		// A newer rating that waits for its moderator does not take the place
		// of the published one; other pages and other things do not count.
		_test_rating_comment(4, 7, 3, 1000), _test_rating_comment(4, 7, 5, 2000, array('published' => 0)),
		_test_rating_comment(4, 9, 1, 1000, array('page_id' => 13)),
		_test_rating_comment(4, 9, 1, 1000, array('item_type' => 'product')),
	);
	$rows = _test_rating_run($comments, pg_comment_record_ratings_sql(12) . ' ORDER BY item_id');

	if ($rows === null) {
		return;
	}

	$read = array();
	foreach ($rows as $row) {
		$read[(int) $row['item_id']] = array((float) $row['average'], (int) $row['number']);
	}

	pg_assert_same(array(1 => array(3.5, 2), 2 => array(4.0, 1), 3 => array(2.5, 2), 4 => array(3.0, 1)), $read);
}

function test_record_rating_every_review_of_a_product_counts()
{
	$rows = _test_rating_run(array(_test_rating_comment(1, 7, 1, 1000), _test_rating_comment(1, 7, 4, 2000), _test_rating_comment(1, 7, 0, 3000)),
		pg_comment_ratings_sql('comments.published = 1', false));

	if ($rows === null) {
		return;
	}

	pg_assert_same(array(2.5, 2), array((float) $rows[0]['average'], (int) $rows[0]['number']), 'one purchase, one review');
}

function test_record_rating_order_of_a_list()
{
	$comments = array(
		_test_rating_comment(1, 7, 5, 10), _test_rating_comment(1, 8, 3, 10),
		_test_rating_comment(2, 7, 4, 10),
		_test_rating_comment(3, 7, 4, 10),
		_test_rating_comment(4, 7, 2, 10),
	);
	$cfg = array('detail_page_id' => 12, 'order_by_field' => 'comment_rating_average');
	$none = function () { return null; };

	$down = pg_place_list_order(9, $cfg + array('order_by_direction' => 'DESC'), $none, false);
	$up = pg_place_list_order(9, $cfg + array('order_by_direction' => 'ASC'), $none, false);
	$second = pg_place_list_order(9, $cfg + array('order_by_direction' => 'DESC', 'order_by_2_field' => 'submitted_form_id', 'order_by_2_direction' => 'ASC'), $none, false);

	if (_test_rating_ids($comments, $down) === null) {
		return;
	}

	pg_assert_same(array(1, 3, 2, 4, 6, 5), _test_rating_ids($comments, $down), 'equal averages by the number of ratings, then the newest; the unrated last');
	pg_assert_same(array(4, 1, 3, 2, 6, 5), _test_rating_ids($comments, $up), 'the unrated last from the lowest up, too');
	pg_assert_same(array(1, 2, 3, 4, 5, 6), _test_rating_ids($comments, $second), 'the list\'s second order settles a tie before the date');
}

function test_record_rating_order_as_a_list_reads_it()
{
	$order = pg_sw_counter_order('comment_rating_average', 'ASC; DROP', '12 OR 1=1', null, true, 'sort_data');

	pg_assert_contains('sort_data.average DESC', $order['sql']);
	pg_assert_contains("comments.page_id = '12')", $order['join']);
	pg_assert_same(array(), pg_sw_counter_order('comment_rating_average', 'DESC', 0, null, true, 'sort_data'), 'no detail page, no order');
	pg_assert_same(array(), pg_sw_counter_order('comment_rating_average', 'DESC', 'tab:x', null, true, 'sort_data'));
	pg_assert_same(null, pg_sw_counter_order('title', 'DESC', 12, null, true, 'sort_data'));
	pg_assert_same(array('sql' => pg_sw_counter_order_sql('number_of_views', 'DESC', 12, null, true), 'join' => '', 'last' => ''),
		pg_sw_counter_order('number_of_views', 'DESC', 12, null, true, 'sort_data'), 'the counters as before');
}

// An average written anywhere else could count other ratings than the rest.
function test_record_rating_is_worked_out_in_one_place()
{
	$found = array();
	$dirs = array(PG_FUNCTIONS_DIR => false, PG_FUNCTIONS_DIR . '/includes' => true);

	foreach ($dirs as $dir => $deep) {
		$files = $deep ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) : new DirectoryIterator($dir);
		foreach ($files as $file) {
			if ($file->isFile() && (substr($file->getFilename(), -4) === '.php')
				&& preg_match('/(AVG|SUM)\([^()]*\brat(ing|ed)\b/i', (string) file_get_contents($file->getPathname()))) {
				$found[] = $file->getFilename();
			}
		}
	}

	pg_assert_same(array('comments.php'), $found);
	$reviews = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/reviews.php');
	pg_assert_same(2, substr_count($reviews, 'pg_comment_ratings_sql(pg_review_rating_sql()'), 'both passes over the products');
}

// A classic list that orders by the stars keeps it as the list widget.
function test_record_rating_order_is_carried_from_a_classic_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

	foreach (array('comment_rating_average', 'number_of_views', 'submitted_date_and_time') as $name) {
		pg_assert_same($name, pg_layout_widget_order_field(array('order_by_1_standard_field' => $name), 1, array()));
	}
	pg_assert_same('', pg_layout_widget_order_field(array('order_by_1_standard_field' => 'random'), 1, array()));
}

// The classic list offers it as an order and never as a filter.
function test_record_rating_order_of_a_classic_list()
{
	pg_assert_same('comment_rating_average', pg_form_list_view_order_field('comment_rating_average'));
	pg_assert_true(pg_form_list_view_order_allowed('comment_rating_average', array()));
	pg_assert_true(pg_form_list_view_order_allowed('submitter', array()));
	pg_assert_false(pg_form_list_view_order_allowed('paid', array()));
	pg_assert_false(pg_form_list_view_field_allowed('comment_rating_average', array()), 'no filter');
	pg_assert_same('comment_rating_average', array_values(array_diff(array_column(pg_form_list_view_order_fields(), 'value'), pg_form_list_view_field_values()))[0]);
}
