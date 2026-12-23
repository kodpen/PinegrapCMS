<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that no live product group is opened under a parent that is gone or
 * in the Recycle Bin (pg_catalog_open_parent(), the variant set writer, the
 * product import's categories), and the upgrade step that moves the live
 * groups of older sites out from under such a parent
 * (upgrade_2026_11_0_lost_product_groups(), 11.0.347). The database is an
 * array of product groups in a child process.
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
require_once(__DIR__ . '/helpers/php_run.php');

function product_group_open_parent_test_row($name, $parent_id, $recycled = 0, $sort_order = 0, $enabled = 1)
{
	return array('name' => $name, 'parent_id' => $parent_id, 'recycled' => $recycled, 'sort_order' => $sort_order, 'enabled' => $enabled);
}

// 1 Shop > 2 Furniture (live, 9999), 3 Office (binned); below the binned 3:
// 4 Chairs (live) > 5 Stools (live) > 6 Low Stools (live), 7 Desks (live,
// disabled), 8 Lamps (binned); 9 Sofas (live, its parent 99 gone); 10 Beds
// (binned, its parent 99 gone).
function product_group_open_parent_test_groups()
{
	return array(
		1  => product_group_open_parent_test_row('Shop', 0),
		2  => product_group_open_parent_test_row('Furniture', 1, 0, 9999),
		3  => product_group_open_parent_test_row('Office', 1, 1),
		4  => product_group_open_parent_test_row('Chairs', 3, 0, 1),
		5  => product_group_open_parent_test_row('Stools', 4, 0, 2),
		6  => product_group_open_parent_test_row('Low Stools', 5, 0, 3),
		7  => product_group_open_parent_test_row('Desks', 3, 0, 4, 0),
		8  => product_group_open_parent_test_row('Lamps', 3, 1, 5),
		9  => product_group_open_parent_test_row('Sofas', 99, 0, 6),
		10 => product_group_open_parent_test_row('Beds', 99, 1, 7),
	);
}

// Runs $body with $groups as the table; null when PHP cannot be started again.
function product_group_open_parent_test_run($groups, $body)
{
	return pg_test_php_run('$GLOBALS["fake_groups"] = ' . var_export($groups, true) . ";\n" . <<<'PHP'
define('INSTALL_OR_UPDATE', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
$GLOBALS["fake_log"] = array();
$GLOBALS["fake_writes"] = 0;

function e($value) { return addslashes((string) $value); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}
	foreach (array_values((array) $text['vars']) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}
	return $text['string'];
}

function pg_schema_has($table, $column = '') { return true; }
function log_activity($text, $user = '') { $GLOBALS["fake_log"][] = $user . ': ' . $text; }
function get_unique_name($properties) { return $properties['name']; }

// The rows a WHERE of this file's statements keeps, by id.
function fake_rows($sql)
{
	$rows = array();
	foreach ($GLOBALS["fake_groups"] as $id => $row) {
		if (preg_match("/\bid = '(\d+)'/", $sql, $m) && ((int) $m[1] !== $id)) { continue; }
		if (preg_match("/parent_id = '(\d+)'/", $sql, $m) && ((int) $m[1] !== (int) $row['parent_id'])) { continue; }
		if (preg_match("/recycled = '(\d)'/", $sql, $m) && ((int) $m[1] !== $row['recycled'])) { continue; }
		if (preg_match("/\(name = '([^']*)'\)/", $sql, $m) && ($m[1] !== $row['name'])) { continue; }
		$rows[$id] = array('id' => (string) $id) + $row;
	}
	return $rows;
}

function db_items($sql) { return array_values(fake_rows($sql)); }

function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }

function db_value($sql)
{
	if (strpos($sql, 'information_schema') !== false) { return 1; }
	$where = (string) strstr($sql, 'WHERE');
	if (strpos($sql, 'COUNT(*)') !== false) { return count(fake_rows($where)); }
	$rows = db_items($where);
	return $rows ? $rows[0]['id'] : null;
}

function db($sql)
{
	if (!preg_match("/^UPDATE product_groups SET parent_id = '(\d+)', sort_order = '(\d+)', timestamp = UNIX_TIMESTAMP\(\)( WHERE .*)$/s", $sql, $m)) {
		throw new Exception('unexpected db: ' . $sql);
	}
	foreach (array_keys(fake_rows($m[3])) as $id) {
		$GLOBALS["fake_groups"][$id]['parent_id'] = (int) $m[1];
		$GLOBALS["fake_groups"][$id]['sort_order'] = (int) $m[2];
		$GLOBALS["fake_writes"]++;
	}
	return true;
}

require $pg_dir . '/view_folder_and_files_f.php';
require $pg_dir . '/includes/fn/ecommerce.php';

PHP
	. $body);
}

function test_product_group_open_parent()
{
	$answer = product_group_open_parent_test_run(product_group_open_parent_test_groups(), <<<'PHP'
$out = array();
foreach (array(0, 2, 5, 3, 99) as $id) {
	$open = pg_catalog_open_parent($id);
	$out[$id] = array($open['id'], $open['reason'], $open['binned_id'], pg_catalog_restore_note('New', $open, $open['live'], $open['binned']));
}
// A group made after the maps were read is a parent like any other.
$GLOBALS["fake_groups"][20] = array('name' => 'Made now', 'parent_id' => 1, 'recycled' => 0, 'sort_order' => 0, 'enabled' => 1);
$out[20] = array(pg_catalog_open_parent(20)['id']);
echo json_encode($out);
PHP
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		0  => array(0, '', 0, ''),
		2  => array(2, '', 0, ''),
		5  => array(5, '', 0, ''),
		3  => array(1, 'binned', 3, 'New was put under Shop: its parent group Office is in the Recycle Bin.'),
		99 => array(1, 'gone', 0, 'New was put under Shop: its parent group is gone.'),
		20 => array(20),
	), $answer, 'the parent a group is opened under');
}

function test_product_group_open_parent_import_categories()
{
	$answer = product_group_open_parent_test_run(product_group_open_parent_test_groups(), <<<'PHP'
require $pg_dir . '/includes/import/write_product.php';
$out = array();
foreach (array(2, 3, 99, 0) as $mapped) {
	$notes = array();
	$first = pg_import_product_category(array(), $mapped, 1, $notes);
	pg_import_product_category(array(), $mapped, 1, $notes);
	$out[] = array($first, $notes);
}
$notes = array();
$out[] = pg_import_product_category(array('Furniture'), 3, 1, $notes);
echo json_encode($out);
PHP
	);

	if ($answer === null) {
		return;
	}

	$note = 'The group chosen for this import is gone or in the Recycle Bin: the categories are under Shop.';

	pg_assert_same(array(
		array(2, array()),
		array(1, array($note)),
		array(1, array($note)),
		array(1, array()),
		2,
	), $answer, 'the mapped group is used only while it is live, and the note is written once');
}

function test_product_group_open_parent_writers_say_it()
{
	$set = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$set = substr($set, strpos($set, 'function pg_catalog_variant_set_create('));
	$asked = strpos($set, 'pg_catalog_open_parent(');

	pg_assert_true(($asked !== false) && ($asked < strpos($set, 'pg_pb_create_group($group)')), 'the variant set writer asks before the group is written');
	pg_assert_contains("\$landing->add_notice(h(\$created['parent_note']))", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php'), 'group mode tells it on the screen the save lands on');
}

function product_group_open_parent_test_step($groups)
{
	return product_group_open_parent_test_run($groups, <<<'PHP'
require $pg_dir . '/includes/migrations/runner.php';
require $pg_dir . '/includes/migrations/2026.11.0.php';
$before = $GLOBALS["fake_groups"];
$run_writes = array();
foreach (array(1, 2) as $run) {
	$GLOBALS["fake_writes"] = 0;
	upgrade_2026_11_0_lost_product_groups();
	$run_writes[] = $GLOBALS["fake_writes"];
}
$changed = array();
foreach ($GLOBALS["fake_groups"] as $id => $row) {
	if ($row !== $before[$id]) {
		$changed[$id] = array($row['parent_id'], $row['sort_order'], $row['enabled']);
	}
}
echo json_encode(array('writes' => $run_writes, 'changed' => $changed, 'log' => $GLOBALS["fake_log"]));
PHP
	);
}

function test_product_group_lost_step_moves_only_what_lost_its_own_parent()
{
	$answer = product_group_open_parent_test_step(product_group_open_parent_test_groups());

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		'writes'  => array(3, 0),
		'changed' => array(4 => array(1, 10000, 1), 7 => array(1, 10001, 0), 9 => array(1, 10002, 1)),
		'log'     => array("SYSTEM: Product groups whose parent group was gone or in the Recycle Bin were put under Shop: 3 (Chairs, Desks, Sofas). Enabled, so each shows in the shop's top list: Chairs, Sofas."),
	), $answer, 'under the root, last in its order; what is below stays in its branch; the second run writes and logs nothing');
}

function test_product_group_lost_step_edges()
{
	$nothing = array('writes' => array(0, 0), 'changed' => array(), 'log' => array());
	$healthy = array_intersect_key(product_group_open_parent_test_groups(), array(1 => 1, 2 => 1, 3 => 1, 8 => 1));

	$answer = product_group_open_parent_test_step($healthy);

	if ($answer === null) {
		return;
	}

	pg_assert_same($nothing, $answer, 'nothing lost');

	$groups = product_group_open_parent_test_groups();
	$groups[1]['recycled'] = 1;
	pg_assert_same($nothing, product_group_open_parent_test_step($groups), 'no live root');
	pg_assert_same($nothing, product_group_open_parent_test_step(array()), 'no group at all');

	$groups = array(1 => $groups[2], 7 => $groups[7], 9 => $groups[9]);
	$groups[1]['parent_id'] = 0;
	$groups[2] = product_group_open_parent_test_row('Last', 1, 0, 65535);
	$groups[9]['enabled'] = 0;
	$answer = product_group_open_parent_test_step($groups);
	pg_assert_same(array(7 => array(1, 65535, 0), 9 => array(1, 65535, 0)), $answer['changed'], 'the order never passes the column');
	pg_assert_contains('None of them is enabled.', $answer['log'][0], 'none enabled');
}

function test_product_group_lost_step_is_called_once_under_a_label_of_its_own()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_lost_product_groups\(\);\s+\/\/ 11\.0\.(\d+)$/m', $source, $label), 'called once, its label beside the call');
	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_\w+\(\);\s+\/\/ 11\.0\.' . $label[1][0] . '$/m', $source), 'no other step carries its label');
}

function test_product_group_open_parent_design_template_catalog()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	$body = substr($source, strpos($source, 'function _pg_tpl_catalog('));
	$body = substr($body, 0, strpos($body, "\n}\n"));

	pg_assert_contains('pg_catalog_open_parent($parent)', $body, 'a parent that is gone or binned is not used');
	pg_assert_contains("db_item(\$same . pg_catalog_bin_live_sql('product_groups')", $body, 'a group in the bin is not found by its name');
	pg_assert_contains("'notes'      => \$catalog['notes']", $source, 'the opening answers what was made anew');
	pg_assert_contains('(res.notes || [])', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'), 'the editor shows it');
}
