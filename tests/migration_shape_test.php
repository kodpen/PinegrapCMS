<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for tools/migration_shape_rules.php, the reader of a migration
 * file's tables, and for what it finds in 2026.11.0: every table the version
 * creates is created in its last shape, so no later step adds, retypes or
 * drops something the creating step does not already show.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/tools/migration_shape_rules.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A migration file whose first step creates the table t and whose second
// step holds $later; $columns stand in the CREATE TABLE.
function migration_shape_test_file($later, $columns = "id INT NOT NULL,\n\t\tPRIMARY KEY (id)", $more = '')
{
	return "<?php\nfunction upgrade_to_2030_1_0() {\n\tupgrade_2030_1_0_first();\n\tupgrade_2030_1_0_second();\n}\n"
		. "function upgrade_2030_1_0_second() {\n" . $later . "\n}\n"
		. "function upgrade_2030_1_0_first() {\n\tinstall_create_table('t', \"CREATE TABLE t (\n\t\t" . $columns . "\n\t) ENGINE=InnoDB\");\n" . $more . "\n}\n";
}

// "op name reason" of every finding.
function migration_shape_test_found($source)
{
	$found = array();

	foreach (migration_shape_findings($source) as $finding) {
		$found[] = $finding['op'] . ' ' . $finding['table'] . '.' . $finding['name'] . ' ' . $finding['reason'];
	}

	return $found;
}

function test_migration_shape_open_version_creates_its_last_shape()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$created = 0;

	foreach (migration_shape_events($source) as $event) {
		if ($event['op'] === 'create') {
			$created++;
			pg_assert_true(count($event['columns']) > 0, $event['table'] . ' is read with its columns');
		}
	}

	pg_assert_same(substr_count($source, "install_create_table('"), $created, 'every creating step is read');
	pg_assert_same(array(), migration_shape_test_found($source), 'the creating step holds what the later steps add');
}

// Every account there at the upgrade has to read 1 and one opened later 0,
// so the column comes in with the default 1 and gets 0 in the same step.
function test_migration_shape_existing_accounts_keep_their_mark()
{
	$steps = array();

	foreach (migration_shape_events((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php')) as $event) {
		if ($event['name'] === 'user_email_verified_at') {
			$steps[] = $event['step'] . ' ' . $event['op'] . ' ' . $event['definition'];
		}
	}

	pg_assert_same(array(
		'upgrade_2026_11_0_user_email_verified add_column INT UNSIGNED NOT NULL DEFAULT 1',
		'upgrade_2026_11_0_user_email_verified modify_column INT UNSIGNED NOT NULL DEFAULT 0',
	), $steps);
}

function test_migration_shape_finds_every_way_a_step_changes_a_table()
{
	$ways = array(
		"install_add_column('t', 'a', \"INT NULL\");" => array('add_column t.a missing'),
		"install_add_index('t', 'idx_a', \"INDEX idx_a (id)\");" => array('add_index t.idx_a missing'),
		"\$c = array('a' => \"INT NULL\", 'b' => \"INT NULL\");\nif (!install_add_columns_instant('t', \$c)) { foreach (\$c as \$n => \$d) { install_add_column('t', \$n, \$d); } }" => array('add_column t.a missing', 'add_column t.b missing'),
		"foreach (array('other', 't') as \$x) { if (!install_table_exists(\$x)) { continue; } install_add_column(\$x, 'a', 'INT NULL'); }" => array('add_column t.a missing'),
		"\$list = array(array('t', 'idx_a', 'KEY idx_a (id)'));\nforeach (\$list as \$i) install_add_index(\$i[0], \$i[1], \$i[2]);" => array('add_index t.idx_a missing'),
		"foreach (array(array('t', 'id')) as \$pair) { list(\$x, \$n) = \$pair; install_modify_column(\$x, \$n, 'BIGINT'); }" => array('modify_column t.id other shape'),
		"\$add = function (\$x, \$n) { install_add_column(\$x, \$n, 'INT NULL'); };\n\$add('t', 'a');" => array('add_column t.a missing'),
		"upgrade_2030_1_0_help('t');\n}\nfunction upgrade_2030_1_0_help(\$x) {\n\tinstall_drop_column(\$x, 'id');" => array('drop_column t.id dropped'),
		"db(\"ALTER TABLE t ADD a INT NULL, ADD UNIQUE KEY uq_a (a), DROP PRIMARY KEY\");" => array('add_column t.a missing', 'add_index t.uq_a missing', 'drop_index t.PRIMARY dropped'),
		"db(\"ALTER TABLE \" . install_quote_name('t') . \" ADD a INT NULL\");" => array('add_column t.a missing'),
		"install_modify_column('t', 'id', \"BIGINT NOT NULL\");" => array('modify_column t.id other shape'),
		"install_drop_table('t');" => array('drop_table t. dropped'),
	);

	foreach ($ways as $later => $expected) {
		pg_assert_same($expected, migration_shape_test_found(migration_shape_test_file($later)), $later);
	}
}

function test_migration_shape_says_nothing_of_a_catch_up()
{
	$held = "id INT UNSIGNED NOT NULL,\n\t\ta VARCHAR(8) NOT NULL DEFAULT '',\n\t\tb TEXT NULL,\n\t\tkind ENUM('x','y,z') NOT NULL DEFAULT 'x',\n\t\tPRIMARY KEY (id),\n\t\tKEY idx_a (a, id)";

	pg_assert_same(array(), migration_shape_test_found(migration_shape_test_file(
		"install_add_column('t', 'a', \"VARCHAR(8) NOT NULL DEFAULT '' AFTER id\");
		install_add_column('t', 'b', 'TEXT');
		install_modify_column('t', 'id', \"INT(10) UNSIGNED NOT NULL\");
		install_add_index('t', 'idx_a', \"INDEX idx_a (a,id)\");
		install_drop_column('t', 'gone');
		install_drop_index('t', 'idx_gone');", $held)));
}

function test_migration_shape_reads_a_widened_enum()
{
	$widen = "\$info = install_column_info('t', 'kind');
		preg_match_all('/x/', \$info['Type'], \$m);
		\$values = array();
		foreach (\$m[1] as \$value) { \$values[] = \"'\" . \$value . \"'\"; }
		\$values[] = \"'late'\";
		install_modify_column('t', 'kind', \"ENUM(\" . implode(',', \$values) . \") NOT NULL DEFAULT '\" . \$info['Default'] . \"'\");";

	pg_assert_same(array('modify_column t.kind other shape'), migration_shape_test_found(migration_shape_test_file($widen, "kind ENUM('x') NOT NULL DEFAULT 'x'")));
	pg_assert_same(array(), migration_shape_test_found(migration_shape_test_file($widen, "kind ENUM('x','late') NOT NULL DEFAULT 'x'")));
	pg_assert_same(array('modify_column t.kind unread'), migration_shape_test_found(migration_shape_test_file("install_modify_column('t', 'kind', some_type());", "kind ENUM('x') NOT NULL DEFAULT 'x'")));
}

function test_migration_shape_columns_of_older_tables()
{
	$add = "\tinstall_add_column('older', 'a', \"INT NOT NULL DEFAULT 1\");";

	pg_assert_same(array('modify_column older.a other shape'), migration_shape_test_found(migration_shape_test_file("install_modify_column('older', 'a', 'INT NOT NULL DEFAULT 0');", 'id INT', $add)));
	pg_assert_same(array('drop_column older.a dropped'), migration_shape_test_found(migration_shape_test_file("install_drop_column('older', 'a');", 'id INT', $add)));
	pg_assert_same(array(), migration_shape_test_found(migration_shape_test_file("install_modify_column('older', 'released', 'BIGINT');", 'id INT', $add)), 'a released column is changed by a step');
	pg_assert_same(array(), migration_shape_test_found(migration_shape_test_file('', 'id INT', $add . "\n\tinstall_modify_column('older', 'a', 'INT NOT NULL DEFAULT 0');")), 'one step may need two statements');
}

function test_migration_shape_names_both_lines()
{
	$found = migration_shape_findings(migration_shape_test_file("install_add_column('t', 'a', 'INT');"));

	pg_assert_same('upgrade_2030_1_0_second', $found[0]['step']);
	pg_assert_same(7, $found[0]['line']);
	pg_assert_same(10, $found[0]['created_line']);
}
