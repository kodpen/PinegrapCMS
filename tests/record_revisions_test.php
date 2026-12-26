<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for collection item revisions (includes/fn/record_revisions.php,
 * 2026.11.0 step 11.0.123): the values read from form_data rows, the hash
 * that leaves the complete flag out, when a save writes a revision and when
 * an item is seeded first, the size guard, the source labels, the writers
 * that take the state before their save, the erasure's record list and the
 * migration step.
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

// Values by field id in field order, a file by its id, empty values dropped.
function test_record_revisions_values_from_rows()
{
	$rows = array(
		array('form_field_id' => '12', 'data' => 'b', 'file_id' => '0'),
		array('form_field_id' => '3', 'data' => 'Title', 'file_id' => '0'),
		array('form_field_id' => '12', 'data' => 'a', 'file_id' => '0'),
		array('form_field_id' => '7', 'data' => '', 'file_id' => '55'),
		array('form_field_id' => '9', 'data' => '', 'file_id' => '0'),
		array('form_field_id' => '0', 'data' => 'stray', 'file_id' => '0'),
	);

	pg_assert_same(array(
		'3'  => array('Title'),
		'7'  => array(array('file_id' => 55)),
		'12' => array('b', 'a'),
	), pg_record_revision_values($rows));

	pg_assert_same('{"3":["Title"],"7":[{"file_id":55}],"12":["b","a"]}', pg_record_revision_json(pg_record_revision_values($rows)));
	pg_assert_same('{}', pg_record_revision_json(pg_record_revision_values(array())), 'no values');
	pg_assert_same('{"3":["Çay"]}', pg_record_revision_json(array('3' => array('Çay'))), 'unicode kept as is');
}

// A value that is not valid UTF-8 (text saved before the database spoke
// UTF-8) keeps its field and the other fields: the whole item is never
// stored as {}, which a restore would empty every field from.
function test_record_revisions_invalid_utf8_value()
{
	$values = pg_record_revision_values(array(
		array('form_field_id' => 3, 'data' => 'Title', 'file_id' => 0),
		array('form_field_id' => 4, 'data' => "Caf\xE9", 'file_id' => 0),
	));
	$json = pg_record_revision_json($values);

	pg_assert_true($json !== '{}', 'the item is not stored as {}');
	pg_assert_same(array('Title'), pg_record_revision_decode($json)['3'], 'the valid field is kept');
	pg_assert_true(isset(pg_record_revision_decode($json)['4']), 'the field with the broken byte is kept');
	pg_assert_true(pg_record_revision_json(pg_record_revision_record_fields(array('address_name' => "caf\xE9", 'complete' => 0))) !== '{}', 'the record columns are not stored as {}');
}

// A blank row where there was none reads as the same state.
function test_record_revisions_blank_rows_do_not_count()
{
	$a = pg_record_revision_values(array(array('form_field_id' => 3, 'data' => 'x', 'file_id' => 0)));
	$b = pg_record_revision_values(array(
		array('form_field_id' => 3, 'data' => 'x', 'file_id' => 0),
		array('form_field_id' => 8, 'data' => '', 'file_id' => 0),
	));

	pg_assert_same(pg_record_revision_json($a), pg_record_revision_json($b));
}

// The hash covers the values and the address name, not the complete flag.
function test_record_revisions_hash()
{
	$values = '{"3":["Title"]}';
	$record = pg_record_revision_record_fields(array('address_name' => 'title', 'complete' => '1'));

	pg_assert_same(array('address_name' => 'title', 'complete' => 1), $record);
	pg_assert_same(array('address_name' => '', 'complete' => 0), pg_record_revision_record_fields(null));
	pg_assert_same(40, strlen(pg_record_revision_hash($values, 'title')));
	pg_assert_true(pg_record_revision_hash($values, 'title') !== pg_record_revision_hash($values, 'title-2'), 'address name counts');
	pg_assert_true(pg_record_revision_hash($values, 'title') !== pg_record_revision_hash('{"3":["Other"]}', 'title'), 'values count');
	pg_assert_true(pg_record_revision_hash('{"3":["a"]}', '') !== pg_record_revision_hash('{"3":["a', '"]}'), 'values and name kept apart');
}

// When a save writes a revision, and when the item is seeded first.
function test_record_revisions_plan()
{
	$a = sha1('a');
	$b = sha1('b');

	// An item with history: one row when the new state differs from the newest.
	pg_assert_same(array('seed' => false, 'write' => true), pg_record_revision_plan($a, $a, $b));
	pg_assert_same(array('seed' => false, 'write' => false), pg_record_revision_plan($b, $a, $b), 'equal to the newest');
	pg_assert_same(array('seed' => false, 'write' => false), pg_record_revision_plan($a, $a, $a), 'complete-only save');

	// No history: the state before is recorded first, then the new one.
	pg_assert_same(array('seed' => true, 'write' => true), pg_record_revision_plan(null, $a, $b));
	pg_assert_same(array('seed' => false, 'write' => false), pg_record_revision_plan(null, $a, $a), 'unchanged save seeds nothing');
	pg_assert_same(array('seed' => false, 'write' => false), pg_record_revision_plan(null, null, $b), 'state before unknown');
}

// A revision above its columns is skipped, never written cut short.
function test_record_revisions_fits()
{
	pg_assert_true(pg_record_revision_fits('{}', '{}'));
	pg_assert_true(pg_record_revision_fits(str_repeat('a', PG_RECORD_REVISION_VALUES_MAX), '{}'), 'MEDIUMTEXT edge');
	pg_assert_false(pg_record_revision_fits(str_repeat('a', PG_RECORD_REVISION_VALUES_MAX + 1), '{}'));
	pg_assert_false(pg_record_revision_fits('{}', str_repeat('a', PG_RECORD_REVISION_RECORD_MAX + 1)));
}

function test_record_revisions_source_labels()
{
	pg_assert_same(array('edit', 'restore', 'api', 'workspace', 'designer'), pg_record_revision_sources());
	pg_assert_same('designer', pg_record_revision_source('designer'), 'the Page Design Studio writes as itself');
	pg_assert_same('api', pg_record_revision_source(' API '));
	pg_assert_same('edit', pg_record_revision_source('publish'), 'an unknown label is edit');
	pg_assert_true(strlen(PG_RECORD_REVISION_SOURCES) > 0 && max(array_map('strlen', pg_record_revision_sources())) <= 16, 'fits VARCHAR(16)');
}

// A writer's source: a file under the product tree, or one API handler.
function record_revisions_test_writer_source($name)
{
	if (strpos($name, '/') !== false || substr($name, -4) === '.php') {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $name);
	}

	if (!defined('PG_API_PANEL')) {
		define('PG_API_PANEL', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

	$function = new ReflectionFunction($name);
	$lines    = pg_test_read_source_lines($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// Each writer takes the state before its write and records after the
// address name is renamed, with its own source.
function test_record_revisions_writers()
{
	$writers = array(
		'edit_submitted_form.php'          => array('UPDATE forms', "'edit'"),
		'includes/workspace/changes.php'   => array('UPDATE forms', "'workspace'"),
		// The API's two writers share a file: each handler is read on its own.
		'api_form_submission_update'           => array('UPDATE forms', "'api'"),
		'api_form_submission_revision_restore' => array('UPDATE forms', "'restore'"),
	);

	foreach ($writers as $file => $expect) {
		$source = record_revisions_test_writer_source($file);
		$before = strpos($source, 'pg_record_revision_before(');
		$after  = strpos($source, 'pg_record_revision_after(');

		pg_assert_true($before !== false && $after !== false, $file . ' calls both');
		pg_assert_same(1, substr_count($source, 'pg_record_revision_after('), $file . ' one write');
		pg_assert_true($before < strpos($source, $expect[0], $before - 2000 > 0 ? $before - 2000 : 0), $file . ' before the update');
		pg_assert_true($after > strrpos(substr($source, 0, $after), 'update_submitted_form_address_name('), $file . ' after the rename');
		pg_assert_contains($expect[1], substr($source, $after, 200), $file . ' source');
	}
}

// A record whose id was used before (InnoDB on MySQL 5.7 hands the newest
// deleted id out again after a server start) must not inherit the deleted
// record's revisions: every path that inserts a forms row drops that id's
// revisions right after reading the new id. includes/fn/custom_form.php (the
// sample items of a new collection) is held by another open change and is
// listed as not yet covered.
function test_record_revisions_new_record_forgets_reused_id()
{
	$paths = array(
		'import_submitted_forms.php'            => 'return mysqli_insert_id(db::$con);',
		'custom_form.php'                       => '$form_id = mysqli_insert_id(db::$con);',
		'includes/fn/submitted_form_writes.php' => '$form_id = $begun ? (int) $begun[\'id\'] : (int) mysqli_insert_id(db::$con);',
		'includes/fn/collection_rows.php'       => '$id = (int)mysqli_insert_id(db::$con);',
		'includes/fn/order_completion.php'      => '$submitted_form_id = mysqli_insert_id(db::$con);',
		'includes/import/write_record.php'      => '$form_id = $saved ? (int) mysqli_insert_id(db::$con) : 0;',
		'includes/fn/custom_form.php'           => '$form_id = (int)mysqli_insert_id(db::$con);',
	);
	// A new collection's sample items (posts, then rows of other kinds).
	$inserts = array('includes/fn/custom_form.php' => 2);

	foreach ($paths as $file => $insert_id) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$count = isset($inserts[$file]) ? $inserts[$file] : 1;
		pg_assert_same($count, preg_match_all('/INSERT\s+INTO\s+forms\s*\(/', $source), $file . ' has ' . $count . ' forms INSERT');
		pg_assert_same($count, substr_count($source, $insert_id), $file . ' reads the new record id after each INSERT');
		$at = -1;
		while (($at = strpos($source, $insert_id, $at + 1)) !== false) {
			// The import gives its insert to pg_list_run_form(), which drops
			// them before it notes the id: also after a cut in between.
			if ($file === 'import_submitted_forms.php') {
				$form = pg_test_function_source('pg_list_run_form');
				$forget = strpos($form, 'pg_record_revisions_forget($form_id);');
				pg_assert_contains('pg_list_run_form($run, function ($reference_code)', substr($source, 0, $at));
				pg_assert_true(($forget > strpos($form, '$add($code)')) && ($forget < strpos($form, "array('=', 'forms', \$form_id, 1)")), $file . ' drops the reused id\'s revisions');
				continue;
			}

			$next = substr($source, $at + strlen($insert_id), 200);
			pg_assert_true(strpos($next, 'pg_record_revisions_forget(') !== false, $file . ' drops the reused id\'s revisions');
		}
	}

	// No other file inserts a forms row without being listed above.
	$found = array();
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));
	foreach ($it as $f) {
		if (substr($f->getFilename(), -4) !== '.php') {
			continue;
		}
		if (preg_match('/INSERT\s+INTO\s+`?forms`?\s*\(/', (string) pg_test_read_source($f->getPathname()))) {
			$found[] = str_replace('\\', '/', substr($f->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}
	sort($found);
	$listed = array_keys($paths);
	sort($listed);
	pg_assert_same($listed, $found, 'every forms INSERT is covered');
}

// An erasure finds the items whose earlier revision held the address as a
// whole value, written as values_json writes it, LIKE's own characters
// taken literally.
function test_record_revisions_erasure_value_patterns()
{
	pg_assert_same(array('%"ada\\_l@example.com"%'), pg_record_revision_value_patterns(array('ada_l@example.com')));
	pg_assert_same(array('%"a\\%b@x.org"%', '%"çay@x.org"%'), pg_record_revision_value_patterns(array('a%b@x.org', 'çay@x.org', '', 'a%b@x.org')));
	pg_assert_same(array(), pg_record_revision_value_patterns(array()));

	$json = pg_record_revision_json(array('3' => array('ada_l@example.com')));
	pg_assert_true(strpos($json, '"ada_l@example.com"') !== false, 'the pattern matches what values_json stores');
}

// The daily sweep picks only items that hold a revision past the age
// limit: an item whose extra revisions are all young is not picked again
// every day, where it took a place of the 1,000 an item with old rows
// needed.
function test_record_revisions_sweep_items_sql()
{
	$sql = pg_record_revisions_sweep_items_sql(30, 1700000000);

	pg_assert_true(strpos($sql, 'HAVING COUNT(*) > 30 AND MIN(created_at) < 1700000000') !== false, $sql);
	pg_assert_true(strpos($sql, 'LIMIT 1000') !== false, 'still 1,000 items a day');
	pg_assert_true(strpos(pg_record_revisions_sweep_items_sql('5 OR 1', '9; x'), 'COUNT(*) > 5 AND MIN(created_at) < 9') !== false, 'numbers only');
}

// An erasure removes the revisions of records it deletes and of those it
// blanks a field of.
function test_record_revisions_erasure()
{
	pg_assert_same(array(3, 5, 9), pg_privacy_erase_revision_form_ids(array(9, 3), array('5', 3, 0, -1)));
	pg_assert_same(array(), pg_privacy_erase_revision_form_ids(array(), array()));

	$tables = pg_privacy_erase_tables();
	pg_assert_same(array('last' => 2, 'find' => array('form_id' => 'revision_form_ids'), 'action' => 'delete', 'fields' => array()), $tables['record_revisions']);
}

function _record_revisions_migration_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	return preg_match('/function upgrade_2026_11_0_record_revisions\(\) \{(.*?)\n\}\n/s', $source, $m) ? $m[1] : '';
}

// The table is created once, by the guarded helper, under one label, and a
// reinstall knows it.
function test_record_revisions_migration_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_record_revisions();       // 11.0.123\n"), 'called once from upgrade_to_2026_11_0()');
	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	preg_match_all('#// (11\.0\.\d+)\n#', isset($entry[1]) ? $entry[1] : '', $labels);
	pg_assert_same(1, count(array_keys($labels[1], '11.0.123', true)), 'no other step carries 11.0.123');

	$step = _record_revisions_migration_step();
	pg_assert_contains("install_create_table('record_revisions', \"CREATE TABLE record_revisions (", $step);
	foreach (array('values_json  MEDIUMTEXT NOT NULL', 'record_json  TEXT NOT NULL', "values_hash  CHAR(40) NOT NULL DEFAULT ''",
		"source       VARCHAR(16) NOT NULL DEFAULT 'edit'", 'UNIQUE KEY idx_record_revision (form_id, revision_no)',
		'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4') as $part) {
		pg_assert_contains($part, $step);
	}
	pg_assert_true(stripos($step, 'FOREIGN KEY') === false, 'no foreign keys');
	pg_assert_true(stripos($step, 'ALTER TABLE') === false && strpos($step, 'db(') === false, 'no raw statement');
	pg_assert_true(preg_match("/install_note\\('(?:[^'\\\\]|\\\\.)+'\\);\\s*\$/", $step) === 1, 'ends with a note for the operator');

	$install = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	pg_assert_contains("\t\t'record_revisions',\n", $install, 'listed in get_tables()');
}
