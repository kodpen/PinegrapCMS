<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the next batch of a list sorted by a date that is empty
 * (pg_list_table_keyset_where(), includes/fn/list_table.php): the condition
 * itself, and a list with 250 empty dates walked to its end on the database
 * server of the sandbox (tools/setup_sandbox.sh) when one runs here. Without
 * one the walk checks nothing. Another server is asked with
 * php -d mysqli.default_socket=<socket> tools/test.php list_table_zero_date.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

function pg_test_zero_date_source($column, $order, $extra = array())
{
	return pg_list_table_source(array_merge(array(
		'list' => 'test_zero_date',
		'columns' => array(
			'name' => array('heading' => 'Name', 'sort' => 'item.id'),
			'day' => array('heading' => 'Day', 'kind' => 'date', 'sort' => $column),
		),
		'from' => 'pg_test_zero_date AS item',
		'where' => '1 = 1',
		'id' => 'item.id',
		'id_order' => 'desc',
		'levels' => array(array('sort' => 'day', 'order' => $order)),
		'rows' => function ($records) {
			return array_map(function ($record) {
				return array('id' => $record['pg_lt_id'], 'cells' => array());
			}, $records);
		},
	), $extra));
}

// IS NULL is true for 0000-00-00 in a NOT NULL date column, <=> NULL is not.
function test_list_table_zero_date_condition_never_asks_is_null()
{
	foreach (array('asc', 'desc') as $order) {
		foreach (array('0000-00-00', '2026-05-01', null) as $value) {
			$keyset = pg_list_table_keyset_where(pg_test_zero_date_source('item.day', $order), array('values' => array($value), 'id' => '9'));

			pg_assert_false(strpos($keyset['sql'], ' IS NULL'), $order . ' after ' . var_export($value, true));
			pg_assert_same(substr_count($keyset['sql'], '?'), count($keyset['params']), 'one value a placeholder');
		}
	}

	$keyset = pg_list_table_keyset_where(pg_test_zero_date_source('item.day', 'desc'), array('values' => array('0000-00-00'), 'id' => '9'));

	pg_assert_same('(((item.day < ? OR item.day <=> NULL)) OR (item.day = ? AND item.id < ?))', $keyset['sql']);
}

// The sandbox's own server, or null: the names are the ones
// tools/setup_sandbox.sh gives, so no other database is ever opened.
function pg_test_zero_date_connection()
{
	if (!extension_loaded('mysqli')) {
		return null;
	}

	mysqli_report(MYSQLI_REPORT_OFF);
	$connection = @mysqli_connect('localhost', 'pinegrap', 'sandbox', 'pinegrap_sandbox');

	return $connection ? $connection : null;
}

// The ids a list hands out, batch after batch, up to its end or the cap.
function pg_test_zero_date_walk(array $source, $most)
{
	$ids = array();
	$cursor = null;

	for ($batch = 0; $batch < $most; $batch++) {
		$page = pg_list_table_page($source, array(), $cursor, 40);

		if ($page === false) {
			return array('failed: ' . mysqli_error(db::$con));
		}

		if ($cursor === null) {
			pg_assert_same(400, $page['total'], 'the count');
			pg_assert_same(400, $page['newest'], 'the highest id a whole-list selection reaches');
		}

		$ids = array_merge($ids, array_map('intval', array_column($page['rows'], 'id')));
		$cursor = $page['next'];

		if ($cursor === null) {
			break;
		}
	}

	return $ids;
}

function test_list_table_zero_date_walks_every_batch_once()
{
	$connection = pg_test_zero_date_connection();

	if ($connection === null) {
		return;
	}

	$kept = db::$con;
	db::$con = $connection;

	// The session a request has (router.php), and a table only it sees.
	db_q("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
	db_q("CREATE TEMPORARY TABLE pg_test_zero_date (id INT UNSIGNED NOT NULL PRIMARY KEY,
		day DATE NOT NULL DEFAULT '0000-00-00', moment DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
		maybe DATE NULL, KEY (day))");

	// 250 empty dates and 150 filled ones, mixed; the nullable column holds
	// NULL, 0000-00-00 and days.
	$rows = array();

	for ($id = 1; $id <= 400; $id++) {
		$day = (($id % 8) < 5) ? '0000-00-00' : '2026-0' . (1 + $id % 9) . '-1' . ($id % 10);
		$rows[] = '(' . $id . ", '" . $day . "', '" . $day . " 00:00:00', "
			. ((($id % 8) < 3) ? 'NULL' : "'" . $day . "'") . ')';
	}

	pg_assert_true((bool) db_q('INSERT INTO pg_test_zero_date VALUES ' . implode(', ', $rows)), 'the rows');
	pg_assert_same('250', mysqli_fetch_row(db_q("SELECT COUNT(*) FROM pg_test_zero_date WHERE day = '0000-00-00'"))[0], 'empty dates');

	// A NOT NULL date of a joined table is NULL where nothing is joined.
	db_q("CREATE TEMPORARY TABLE pg_test_zero_date_joined (id INT UNSIGNED NOT NULL PRIMARY KEY, day DATE NOT NULL)");
	db_q('INSERT INTO pg_test_zero_date_joined SELECT id, day FROM pg_test_zero_date WHERE id % 3 > 0');
	$joined = array('from' => 'pg_test_zero_date AS item LEFT JOIN pg_test_zero_date_joined AS other ON other.id = item.id');

	foreach (array('item.day' => array(), 'item.moment' => array(), 'item.maybe' => array(), 'other.day' => $joined) as $column => $extra) {
		foreach (array('asc', 'desc') as $order) {
			$source = pg_test_zero_date_source($column, $order, $extra);
			$whole = array();
			$result = db_q('SELECT item.id FROM ' . $source['from'] . ' ORDER BY ' . pg_list_table_order_sql($source));

			while ($row = mysqli_fetch_row($result)) {
				$whole[] = (int) $row[0];
			}

			$walked = pg_test_zero_date_walk($source, 12);

			pg_assert_same(400, count($walked), $column . ' ' . $order . ': each row once');
			pg_assert_true($whole === $walked, $column . ' ' . $order . ': in the order the list has as a whole');
		}
	}

	$selection = pg_list_table_selection_parse(array('condition' => array('search' => '', 'params' => array()), 'except' => array(7), 'as_of' => 1, 'up_to' => 390), 2);
	$selected = pg_list_table_selected_ids(pg_test_zero_date_source('item.day', 'desc'), $selection);

	pg_assert_same(array(389, false), array(count($selected['ids']), $selected['more']), 'a whole-list selection');

	db::$con = $kept;
	mysqli_close($connection);
}
