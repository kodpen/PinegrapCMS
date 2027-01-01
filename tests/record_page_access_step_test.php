<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the update step that carries a classic form item view page's
 * access setting over to its record widget, once a site
 * (includes/fn/record_page_access.php), and for the line System Status has
 * about it. The step runs over SQLite in a process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_page_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');
require_once(__DIR__ . '/helpers/migration_step_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $script after the tables are made. It may use page(), widget(),
 * component(), access() (widget id => its setting) and step() (the notes).
 */
function _record_access_run($expected, $script, $message = '')
{
	$got = pg_test_migration_step_run('
require $pg_dir . "/../tests/helpers/function_text.php";
foreach (array(
	"CREATE TABLE page (page_id INT, page_name TEXT, page_folder INT DEFAULT 1, page_style INT DEFAULT 1, page_type TEXT, tree TEXT)",
	"CREATE TABLE style (style_id INT)",
	"INSERT INTO style VALUES (1)",
	"CREATE TABLE shared_components (id INT, tree_json TEXT DEFAULT \'{}\', system_region_config TEXT, updated_at INT DEFAULT 0)",
	"CREATE TABLE form_item_view_pages (page_id INT, collection TEXT, custom_form_page_id INT, submitter_security INT)",
	"CREATE TABLE page_revisions (revision_id INTEGER PRIMARY KEY, page_id INT, page_tree_json TEXT)",
	"CREATE TABLE page_bundle_item (draft_page_id INT, live_page_id INT)",
	"CREATE TABLE search_items (page_id INT, url TEXT)",
	"CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)",
	"CREATE TABLE log (line TEXT)",
) as $sql) { $pdo->exec($sql); }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
// PHP 7.1 does not see a transaction begun by a statement (inTransaction()), so the database says whether one is open.
function db_q($sql) { try { return $GLOBALS["pdo"]->exec($sql) !== false; } catch (PDOException $none_open) { return false; } }
function log_activity($line, $user = "") { if (!empty($GLOBALS["log_cut"])) { throw new RuntimeException("cut"); } $GLOBALS["pdo"]->prepare("INSERT INTO log VALUES (?)")->execute(array($line)); }
function pg_page_tree_sql_expr() { return "page.tree"; }
define("OUTPUT_PATH", "/"); define("OUTPUT_SOFTWARE_DIRECTORY", "pinegrap");
function pg_config_text($name) { return install_place($name); }
function pg_designer_not_binned_sql($column) { return " AND $column <> 70"; }
function pg_page_edit_url_by_id($id) { return "edit?id=" . $id; }
function pg_format_number($n, $d) { return (string) $n; }
$bumps = 0;
$code = "function pg_page_cache_bump() { \$GLOBALS[\"bumps\"]++; }";
foreach (array("_vt_collect_shared_ids", "pg_shared_component_reach_read", "pg_shared_component_holders") as $name) { $code .= "\n" . pg_test_function_text("includes/fn/designer.php", $name); }
$code .= "\n" . pg_test_function_text("includes/fn/widget_helpers.php", "pg_sw_form_widget_form_page_id");
eval($code);

function places($ids) { return json_encode(array("type" => "root", "children" => array_map(function ($id) { return array("type" => "shared_ref", "props" => array("sharedId" => $id)); }, $ids))); }
// A page with a classic row when $security is given.
function page($id, $ids, $security = null, $type = "form item view", $form = 5) {
	$GLOBALS["pdo"]->prepare("INSERT INTO page (page_id, page_name, page_type, tree) VALUES (?, ?, ?, ?)")->execute(array($id, "page-$id", $type, places($ids)));
	if ($security !== null) { $GLOBALS["pdo"]->exec("INSERT INTO form_item_view_pages VALUES ($id, \'a\', $form, $security)"); }
}
function widget($id, $access = "public", $form = 5, $type = "form_item_view") {
	$cfg = array("regionType" => $type, "form_page_id" => $form);
	if ($access !== null) { $cfg["access_control"] = $access; }
	$GLOBALS["pdo"]->prepare("INSERT INTO shared_components (id, system_region_config) VALUES (?, ?)")->execute(array($id, json_encode($cfg)));
}
function component($id, $ids) { $GLOBALS["pdo"]->prepare("INSERT INTO shared_components (id, tree_json) VALUES (?, ?)")->execute(array($id, places($ids))); }
function access() {
	$out = array();
	foreach (db_items("SELECT id, system_region_config AS c FROM shared_components WHERE system_region_config IS NOT NULL ORDER BY id") as $row) { $out[$row["id"]] = json_decode($row["c"], true)["access_control"] ?? null; }
	return $out;
}
function opened($id, $to = "public") { $GLOBALS["pdo"]->exec("UPDATE shared_components SET system_region_config = REPLACE(system_region_config, \'submitter_only\', \'$to\') WHERE id = $id"); }
function step() { return run("upgrade_2026_11_0_record_page_access"); }
function logged() { return db_values("SELECT line FROM log"); }
' . $script);

	if ($got === null) {
		pg_assert_true(true, 'PHP with SQLite is not here');
		return;
	}

	pg_assert_same($expected, $got, $message);
}

function test_record_access_step_carries_the_setting_over()
{
	_record_access_run(array(
		array(10 => 'submitter_only', 11 => 'submitter_only', 12 => 'logged_in', 13 => 'submitter_only', 14 => 'public'),
		array('The update carried the access setting of the classic page over to the record widget of these pages: page-1, page-2.'),
		1, array('page-1', 'page-1a'),
	), '
		page(1, array(10), 1); widget(10);
		page(2, array(11), 1); widget(11, null);
		page(3, array(12), 1); widget(12, "logged_in");
		page(4, array(13), 1); widget(13, "submitter_only");
		page(5, array(14), 0); widget(14);
		$pdo->exec("INSERT INTO search_items VALUES (1, \'page-1\'), (1, \'page-1?r=AB\'), (1, \'page-1/some-name\'), (5, \'page-1a\')");
		step();
		$out = array(access(), logged(), $bumps, db_values("SELECT url FROM search_items"));', 'a setting somebody chose stays');
}

function test_record_access_step_runs_once()
{
	_record_access_run(array(array(10 => 'public', 11 => 'public'), 0, 1, 1), '
		page(1, array(10), 1); widget(10);
		step();
		opened(10);
		page(2, array(11), 1); widget(11);
		$writes = array();
		step();
		$out = array(access(), count($writes), count(logged()), $bumps);', 'a page opened afterwards stays open, and nothing is written');
}

function test_record_access_step_is_silent_without_such_a_page()
{
	_record_access_run(array(array(10 => 'public'), array(), 0, 0, true, null, 0), '
		// Built by hand: no classic row.
		page(1, array(10), null, "standard"); widget(10);
		step();
		$first = array(access(), logged(), $bumps, count($install_runner["told"]), install_place("record_page_access") !== "", pg_record_access_status());
		// The mark stands from the first run on.
		$pdo->exec("INSERT INTO form_item_view_pages VALUES (1, \'a\', 5, 1)");
		step();
		$first[] = count(array_keys(access(), "submitter_only"));
		$out = $first;');
}

function test_record_access_step_reads_collection_a()
{
	_record_access_run(array(10 => 'public'), '
		page(1, array(10), 0); widget(10);
		$pdo->exec("INSERT INTO form_item_view_pages VALUES (1, \'b\', 5, 1)");
		step();
		$out = access();', 'collection B holds a layout alone');
}

function test_record_access_step_finds_every_place_of_the_widget()
{
	_record_access_run(array(array_fill_keys(array(10, 11, 12), 'submitter_only'), 'page-1, page-3, page-4, gone'), '
		// Inside another component; kept in History only; in a draft that stands for the page.
		component(20, array(10));
		page(1, array(20), 1); widget(10); widget(11); widget(12);
		$pdo->exec("INSERT INTO page_revisions (page_id, page_tree_json) VALUES (1, \'" . places(array(11)) . "\')");
		page(3, array(12), null);
		$pdo->exec("INSERT INTO page_bundle_item VALUES (3, 1)");
		// The same widget on a page without the setting, and on one in the bin.
		page(4, array(10), 0);
		page(6, array(10), 1);
		$pdo->exec("UPDATE page SET page_name = \'pgbin_6_gone\', page_folder = 70 WHERE page_id = 6");
		step();
		preg_match("/pages: (.*)\.$/", logged()[0], $m);
		$names = explode(", ", $m[1]); sort($names);
		$out = array(access(), implode(", ", array_merge(array_diff($names, array("gone")), array_intersect($names, array("gone")))));');
}

function test_record_access_step_names_every_page_of_a_shared_widget()
{
	_record_access_run(array(
		array(10 => 'submitter_only', 11 => 'submitter_only'), 2,
		array(
			'The update carried the access setting of the classic page over to the record widget of these pages: page-1, page-2, page-3.',
			'These pages share one record widget, so opening it opens all of them: page-1, page-2. To open only one, first make a copy of the widget for that page.',
		),
		array('page-1, one widget with page-2', 'page-2, one widget with page-1', 'page-3', 'Pages with one widget open together. To open only one, first choose "Make a copy for this page" on its widget.'),
		array('page-3'),
	), '
		page(1, array(10), 1); widget(10);
		page(2, array(10), null, "standard");
		page(3, array(11), 1); widget(11);
		$writes = array();
		step();
		$out = array(access(), count(preg_grep("/^UPDATE shared_components/", $writes)), logged(), array_column(pg_record_access_status()["rows"], "label"));
		opened(10);
		$out[] = array_column(pg_record_access_status()["rows"], "label");', 'one with the setting, one without; the widget is written once');
}

function test_record_access_step_cut_leaves_nothing_half_done()
{
	_record_access_run(array('cut', array(10 => 'public'), '', array(10 => 'submitter_only'), 1), '
		page(1, array(10), 1); widget(10);
		$log_cut = true;
		$said = step();
		$cut = array(end($said), access(), install_place("record_page_access"));
		$log_cut = false;
		step();
		$out = array_merge($cut, array(access(), count(logged())));');
}

function test_record_access_which_widgets_are_meant()
{
	$open = array('form' => 5, 'access' => 'public');
	$other = array('form' => 8, 'access' => 'public');

	pg_assert_same(array(1), pg_record_access_widgets(array(1 => $open, 2 => $other), 5, 'form item view'), 'the one of the row\'s form');
	pg_assert_same(array(2), pg_record_access_widgets(array(2 => $other), 5, 'form item view'), 'given another form since');
	pg_assert_same(array(), pg_record_access_widgets(array(2 => $other), 5, 'standard'), 'a leftover row');
	pg_assert_same(array(1), pg_record_access_widgets(array(1 => $open), 5, 'standard'), 'the type changed after it');
	pg_assert_same(array(), pg_record_access_widgets(array(1 => array('form' => 5, 'access' => 'submitter_only'), 2 => $other), 5, 'form item view'));
	pg_assert_same(array(1), pg_record_access_widgets(array(1 => array('form' => 5, 'access' => 'unknown')), 5, 'form item view'), 'drawn as public');
	pg_assert_same(array(), pg_record_access_widgets(array(), 5, 'form item view'));
}

function test_record_access_written_keeps_the_rest()
{
	pg_assert_same('{"regionType":"form_item_view","a":{},"b":[],"n":1.0,"t":"ğ/","access_control":"submitter_only"}',
		pg_record_access_written('{"regionType":"form_item_view","a":{},"b":[],"n":1.0,"t":"ğ/"}'));
	pg_assert_same('{"access_control":"submitter_only","z":1}', pg_record_access_written('{"access_control":"public","z":1}'), 'at its place');
	pg_assert_same('', pg_record_access_written('{cut'));
}

function test_record_access_status_names_the_pages()
{
	_record_access_run(array(
		array('count' => 1, 'rows' => array(array('label' => 'page-1', 'state' => 'info', 'when' => '', 'href' => '/pinegrap/edit?id=1'))),
		array(23, 21, '3 more'),
		null,
	), '
		page(1, array(10), 1); widget(10);
		page(2, array(11), 1); widget(11);
		page(3, array(12), 1); widget(12);
		$pdo->exec("UPDATE page SET page_folder = 70 WHERE page_id = 3");
		for ($i = 101; $i <= 121; $i++) { page($i, array($i), 1); widget($i); }
		step();
		$all = pg_record_access_status();
		opened(11);
		for ($i = 101; $i <= 121; $i++) { opened($i); }
		$one = pg_record_access_status();
		opened(10);
		$out = array($one, array($all["count"], count($all["rows"]), $all["rows"][20]["label"]), pg_record_access_status());', 'a page opened again, or in the bin, is not named');
}

function test_record_access_status_ends_after_a_month()
{
	$mark = pg_record_access_mark(array(1 => array(10), 2 => array(11)), 1000);

	pg_assert_same(array(1 => array(10)), pg_record_access_told($mark, array(10 => 'submitter_only', 11 => 'public'), 1000));
	pg_assert_same(array(), pg_record_access_told($mark, array(10 => 'submitter_only'), 1000 + PG_RECORD_ACCESS_SHOWN));
	pg_assert_same(array(), pg_record_access_told('', array(), 1000));
	pg_assert_same(array(), pg_record_access_told(pg_record_access_mark(array(), 1000), array(), 1000));
}

function test_record_access_tile_is_reported_not_scored()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');

	pg_assert_contains("'Access of Record Pages',\n            'The update carried", $source);
	pg_assert_same(0, preg_match("/'Access of Record Pages'\s*=> \\\$weights/", $source));
	pg_assert_true(isset(pg_maintenance_scan_fix_map()['check']['Access of Record Pages']));
}
