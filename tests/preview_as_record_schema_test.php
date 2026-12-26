<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the record statements of the Preview's "Preview as"
 * (includes/fn/designer_preview_render.php) on the tables of the install
 * schema, so a statement that names a column the table does not have fails
 * here and not in the Preview.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/sqlite.php');
require_once(__DIR__ . '/helpers/php_run.php');

// The CREATE TABLE statements of the named tables, columns and their types
// as the install schema has them, for SQLite.
function preview_as_record_schema_test_tables($names)
{
	$columns = array();
	$table = '';

	foreach (file(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql') as $line) {
		if (preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`(\w+)`/', $line, $match)) {
			$table = $match[1];
		} elseif (in_array($table, $names, true) && preg_match('/^\s+`(\w+)` (\w+)/', $line, $match)) {
			$columns[$table][] = $match[1] . ' ' . $match[2];
		}
	}

	$tables = array();

	foreach ($names as $name) {
		$tables[] = 'CREATE TABLE ' . $name . ' (' . implode(', ', isset($columns[$name]) ? $columns[$name] : array()) . ')';
	}

	return $tables;
}

// The events of the tests: one past, two to come, one whose series started
// in the past, one not published and one of another calendar.
function preview_as_record_schema_test_events()
{
	return array(
		"INSERT INTO calendar_events (id, name, published, full_description, start_time, recurrence) VALUES"
			. " (1, 'Past lecture', 1, 'Short', '2026-05-01 10:00:00', 0),"
			. " (2, 'Coming concert', 1, 'Short', '2026-06-11 19:00:00', 0),"
			. " (3, 'Later fair', 1, 'The longest description of them all', '2026-07-20 09:00:00', 0),"
			. " (4, 'Weekly yoga', 1, 'Short', '2026-04-01 08:00:00', 1),"
			. " (5, 'Hidden concert', 0, 'A description longer than that of every other event here', '2026-06-02 08:00:00', 0),"
			. " (6, 'Staff concert', 1, 'A description longer than that of every other event here', '2026-06-03 08:00:00', 0)",
		"INSERT INTO calendar_events_calendars_xref (calendar_event_id, calendar_id) VALUES (1, 1), (2, 1), (2, 2), (3, 1), (4, 1), (5, 1), (6, 9)",
	);
}

function preview_as_record_schema_test_db($tables, $rows)
{
	$pdo = pg_test_sqlite(array(
		'IF' => function ($test, $yes, $no) { return $test ? $yes : $no; },
		'CHAR_LENGTH' => function ($text) { return ($text === null) ? null : mb_strlen((string) $text, 'UTF-8'); },
	));

	foreach (array_merge(preview_as_record_schema_test_tables($tables), $rows) as $sql) {
		$pdo->exec($sql);
	}

	return $pdo;
}

// The ids a statement finds, or why it could not run. They come as text on
// PHP before 8.1.
function preview_as_record_schema_test_ids($pdo, $source, $pick, $args)
{
	$sql = pg_preview_as_record_sql($source, $pick, $args);

	if ($sql === '') {
		return 'no statement';
	}

	try {
		return array_map('intval', $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN, 0));
	} catch (PDOException $problem) {
		return $problem->getMessage();
	}
}

function test_preview_as_record_schema_events()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = preview_as_record_schema_test_db(array('calendar_events', 'calendar_events_calendars_xref'), preview_as_record_schema_test_events());
	$args = array('calendar_ids' => array(1, 2), 'now' => '2026-06-01 12:00:00');

	pg_assert_same(array(2), preview_as_record_schema_test_ids($pdo, 'event', 'default', $args), 'the next to come');
	pg_assert_same(array(3), preview_as_record_schema_test_ids($pdo, 'event', 'default', array('now' => '2026-06-11 19:00:01') + $args), 'the one after it once it has started');
	pg_assert_same(array(3), preview_as_record_schema_test_ids($pdo, 'event', 'default', array('now' => '2026-12-01 00:00:00') + $args), 'the latest when none is to come');
	pg_assert_same(array(1), preview_as_record_schema_test_ids($pdo, 'event', 'chosen', array('id' => 1) + $args));
	pg_assert_same(array(), preview_as_record_schema_test_ids($pdo, 'event', 'chosen', array('id' => 6) + $args), 'an event of another calendar');
	pg_assert_same(array(3), preview_as_record_schema_test_ids($pdo, 'event', 'longest', $args));
	pg_assert_same(array(3, 2, 1, 4), preview_as_record_schema_test_ids($pdo, 'event', 'search', array('like' => '%%') + $args), 'the latest first, each once');
	pg_assert_same(array(2), preview_as_record_schema_test_ids($pdo, 'event', 'search', array('like' => '%concert%') + $args));
}

function test_preview_as_record_schema_products()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = preview_as_record_schema_test_db(array('products', 'products_groups_xref', 'product_stock', 'product_barcodes'), array(
		"INSERT INTO products (id, name, address_name, enabled, full_description, inventory, inventory_quantity, backorder) VALUES"
			. " (1, 'Mug', 'mug', 1, 'Short', 1, 5, 0),"
			. " (2, 'Tea pot', 'tea-pot', 1, 'The longest description of them all', 0, 0, 0),"
			. " (3, 'Tea cup', 'tea-cup', 1, 'Short', 1, 0, 0),"
			. " (4, 'Tea box', 'tea-box', 0, 'Short', 1, 0, 0)",
		"INSERT INTO products_groups_xref (product, product_group) VALUES (2, 7), (3, 7), (4, 7)",
	));

	pg_assert_same(array(1), preview_as_record_schema_test_ids($pdo, 'product', 'default', array()));
	pg_assert_same(array(2), preview_as_record_schema_test_ids($pdo, 'product', 'default', array('group' => 7)));
	pg_assert_same(array(3), preview_as_record_schema_test_ids($pdo, 'product', 'chosen', array('id' => 3)));
	pg_assert_same(array(2), preview_as_record_schema_test_ids($pdo, 'product', 'longest', array()));
	pg_assert_same(array(3), preview_as_record_schema_test_ids($pdo, 'product', 'sold_out', array()));
	pg_assert_same(array(1, 3, 2), preview_as_record_schema_test_ids($pdo, 'product', 'search', array('query' => '')));
	pg_assert_same(array(3, 2), preview_as_record_schema_test_ids($pdo, 'product', 'search', array('query' => 'tea', 'group' => 7)));
}

function test_preview_as_record_schema_forms()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = preview_as_record_schema_test_db(array('forms', 'form_data'), array(
		"INSERT INTO forms (id, page_id, reference_code) VALUES (1, 4, 'AAA'), (2, 4, 'BBB'), (3, 4, 'CCC'), (4, 5, 'DDD')",
		"INSERT INTO form_data (form_id, data) VALUES (1, 'red'), (2, 'a long green answer'), (2, 'blue'), (3, 'blue'), (4, 'blue, and longer than any answer above')",
	));
	$args = array('form_page_id' => 4);

	pg_assert_same(array(3), preview_as_record_schema_test_ids($pdo, 'form', 'default', $args));
	pg_assert_same(array(1), preview_as_record_schema_test_ids($pdo, 'form', 'chosen', array('id' => 1) + $args));
	pg_assert_same(array(2), preview_as_record_schema_test_ids($pdo, 'form', 'longest', $args));
	pg_assert_same(array(3, 2), preview_as_record_schema_test_ids($pdo, 'form', 'search', array('like' => '%blue%') + $args));
	pg_assert_same(array(1), preview_as_record_schema_test_ids($pdo, 'form', 'search', array('like' => '%AA%') + $args));
}

// The chooser's list names each event with its day, and the default pick
// reaches the widget as the event's id. An operator with a calendar of their
// own finds the events of that calendar only.
function test_preview_as_record_schema_event_chooser()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$rows = array_merge(preview_as_record_schema_test_events(), array(
		"INSERT INTO users_calendars_xref (user_id, calendar_id) VALUES (8, 2)",
	));
	$tables = preview_as_record_schema_test_tables(array('calendar_events', 'calendar_events_calendars_xref', 'users_calendars_xref'));

	$answer = pg_test_php_run('$setup = ' . var_export(array_merge($tables, $rows), true) . ';
' . <<<'PHP'
require $pg_dir . '/../tests/helpers/sqlite.php';
$db = pg_test_sqlite(array('IF' => function ($test, $yes, $no) { return $test ? $yes : $no; }));
foreach ($setup as $sql) { $db->exec($sql); }

function e($text) { return str_replace("'", "''", (string) $text); }
function db_items($sql) { global $db; return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function pg_sw_widget_kind($cfg) { return $cfg['regionType']; }
function _pg_sw_calendars($cfg) { return array(array('id' => '1'), array('id' => '2')); }

define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/fn/designer_preview_as.php';
require $pg_dir . '/includes/fn/designer_preview_render.php';

$cfg = array('regionType' => 'calendar_event_view');
$admin = array('id' => 1, 'role' => 0);
$target = pg_preview_as_record_target(array('record' => array('source' => 'event', 'pick' => 'chosen', 'id' => 1)), $cfg, 0, $admin);

echo json_encode(array(
	'all' => pg_preview_as_record_search($cfg, 0, '', $admin),
	'own' => pg_preview_as_record_search($cfg, 0, '', array('id' => 8, 'role' => 3, 'manage_calendars' => true, 'publish_calendar_events' => true)),
	'chosen' => $target['get'],
));
PHP
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		'all' => array(
			array('id' => 3, 'label' => 'Later fair (2026-07-20)'),
			array('id' => 2, 'label' => 'Coming concert (2026-06-11)'),
			array('id' => 1, 'label' => 'Past lecture (2026-05-01)'),
			array('id' => 4, 'label' => 'Weekly yoga (2026-04-01)'),
		),
		'own' => array(array('id' => 2, 'label' => 'Coming concert (2026-06-11)')),
		'chosen' => array('id' => '1'),
	), $answer);
}
