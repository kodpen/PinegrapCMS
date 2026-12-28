<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the files made in the Artifact Canvas
 * (includes/fn/explorer_artifacts.php): the kind of one, which files are
 * artifacts by their newest version, the counts of the chips, and where the
 * File Manager reads them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/explorer_artifacts.php');

// The small file on an SQLite table, in a process of its own.
function _explorer_artifacts_run($ready, $rows, $answer)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
		$pdo = new PDO("sqlite::memory:");
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->exec("CREATE TABLE files (id INTEGER, size INTEGER)");
		$pdo->exec("CREATE TABLE file_versions (file_id INTEGER, version_no INTEGER, format TEXT, source TEXT, artifact INTEGER, size INTEGER)");
		$pdo->exec("INSERT INTO files VALUES (1, 100), (2, 100), (3, 100), (4, 100), (5, 100), (6, 100)");
		foreach (' . var_export($rows, true) . ' as $row) { $pdo->prepare("INSERT INTO file_versions VALUES (?, ?, ?, ?, ?, ?)")->execute(array_pad($row, 6, 100)); }
		$queries = 0;
		function pg_schema_has($table, $column) { return ' . var_export($ready, true) . ' && ($table . "." . $column === "file_versions.artifact"); }
		function escape($value) { return str_replace("\'", "\'\'", (string) $value); }
		function db_items($sql) { $GLOBALS["queries"]++; return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
		require($pg_dir . "/includes/fn/explorer_artifacts.php");
		' . $answer);
}

function _explorer_artifacts_rows()
{
	return array(
		array(1, 1, 'png', 'upload', 0), array(1, 2, 'png', 'editor', 1),
		array(2, 1, 'png', 'editor', 1), array(2, 2, 'png', 'upload', 0),
		array(3, 1, 'png', 'editor', 2),
		array(4, 1, 'pptx', 'editor', 1), array(4, 9, 'pptx', 'editor', 1), array(4, 10, 'pptx', 'editor', 1),
		array(5, 1, 'png', 'upload', 0),
	);
}

function test_explorer_artifacts_kind_from_the_format()
{
	foreach (array('png', 'jpg', 'webp', 'svg', 'avif', '') as $format) {
		pg_assert_same('picture', pg_artifact_kind($format, 'editor'), 'a still picture: ' . $format);
	}

	pg_assert_same('animation', pg_artifact_kind('gif'), 'a GIF');
	pg_assert_same('animation', pg_artifact_kind('webp', 'animation'), 'a moving WebP, by how it was saved');
	pg_assert_same('video', pg_artifact_kind('mp4', 'animation'), 'a video is one however it was saved');
	pg_assert_same('video', pg_artifact_kind('.WebM'), 'case and dot do not matter');
	pg_assert_same('video', pg_artifact_kind('m4v'), 'M4V');
	pg_assert_same('presentation', pg_artifact_kind('PPTX'), 'a presentation');
	pg_assert_same('picture', pg_artifact_kind('pdf', 'animation'), 'a PDF of the scenes is kept as an animation and does not move');
}

function test_explorer_artifacts_counts_only_what_it_is_given()
{
	pg_assert_same(array('all' => 0, 'picture' => 0, 'animation' => 0, 'video' => 0, 'presentation' => 0), pg_artifact_counts(array()), 'nothing');
	pg_assert_same(array('all' => 3, 'picture' => 2, 'animation' => 0, 'video' => 1, 'presentation' => 0), pg_artifact_counts(array('picture', '', 'video', 'picture', 'all', 'other')), 'a file that is none is not counted');
}

function test_explorer_artifacts_newest_version_decides()
{
	$found = _explorer_artifacts_run(true, _explorer_artifacts_rows(), '
		$ids = array();
		foreach (db_items("SELECT files.id FROM files WHERE " . pg_artifacts_where_sql("files.id") . " ORDER BY files.id") as $row) { $ids[] = (int) $row["id"]; }
		$queries = 0;
		$one = array();
		foreach (array(1, 2, 3, 4, 5, 6) as $id) { $one[$id] = pg_artifact_of($id); }
		echo json_encode(array("ids" => $ids, "one" => array_values($one), "queries" => $queries));');

	if ($found === null) {
		return;
	}

	$none = array('kind' => '', 'versions' => 0);

	pg_assert_same(array(
		'ids' => array(1, 4),
		'one' => array(array('kind' => 'picture', 'versions' => 2), $none, $none, array('kind' => 'presentation', 'versions' => 3), $none, $none),
		'queries' => 1,
	), $found, 'the newest marked 1 is an artifact, a newer unmarked one ends it, 2 is no mark; one query for every file');
}

// Rotated, optimized or written over outside the canvas: the file no longer
// holds its newest version and opens flat, so it is no artifact any more.
function test_explorer_artifacts_a_file_changed_outside_is_none()
{
	$rows = array(array(1, 1, 'png', 'new', 1), array(2, 1, 'png', 'new', 1, 90), array(3, 1, 'png', 'new', 1, 90), array(3, 2, 'png', 'restore', 1));
	$found = _explorer_artifacts_run(true, $rows, '
		$ids = array();
		foreach (db_items("SELECT files.id FROM files WHERE " . pg_artifacts_where_sql("files.id") . " ORDER BY files.id") as $row) { $ids[] = (int) $row["id"]; }
		echo json_encode(array("ids" => $ids, "map" => array_keys(pg_artifacts_map()), "kinds" => array_keys(pg_artifact_kinds_of(array(1, 2, 3)))));');

	if ($found === null) {
		return;
	}

	pg_assert_same(array('ids' => array(1, 3), 'map' => array(1, 3), 'kinds' => array(1, 3)), $found, 'in the list, on a row and over the API alike; a version put back makes it one again');
}

// One kind of a list, and the kinds of the files of one page.
function test_explorer_artifacts_one_kind_and_one_page()
{
	$found = _explorer_artifacts_run(true, array_merge(_explorer_artifacts_rows(), array(array(6, 1, 'webp', 'animation', 1))), '
		$ids = array();
		foreach (array("picture", "animation", "video", "presentation", "poster") as $kind) {
			$ids[$kind] = array();
			foreach (db_items("SELECT files.id FROM files WHERE " . pg_artifacts_where_sql("files.id", $kind) . " ORDER BY files.id") as $row) { $ids[$kind][] = (int) $row["id"]; }
		}
		$queries = 0;
		$kinds = pg_artifact_kinds_of(array(1, "2", 3, 4, 4, 0, 6));
		$asked = $queries;
		pg_artifact_kinds_of(array());
		echo json_encode(array("ids" => $ids, "kinds" => $kinds, "queries" => array($asked, $queries)));');

	if ($found === null) {
		return;
	}

	pg_assert_same(array(
		'ids' => array('picture' => array(1), 'animation' => array(6), 'video' => array(), 'presentation' => array(4), 'poster' => array()),
		'kinds' => array(1 => 'picture', 4 => 'presentation', 6 => 'animation'),
		'queries' => array(1, 1),
	), $found, 'the newest version alone says the kind; one query a page, none for an empty one');
}

function test_explorer_artifacts_without_the_column()
{
	$found = _explorer_artifacts_run(false, _explorer_artifacts_rows(), '
		echo json_encode(array(pg_artifacts_where_sql(), pg_artifact_of(1), pg_artifacts_where_sql("files.id", "picture"), pg_artifact_kinds_of(array(1)), $queries));');

	if ($found === null) {
		return;
	}

	pg_assert_same(array('0 = 1', array('kind' => '', 'versions' => 0), '0 = 1', array(), 0), $found, 'no file is one and nothing is asked');
}

function test_explorer_artifacts_the_list_keeps_the_persons_rows()
{
	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_list.php');

	// The kinds are counted over the rows the visibility check let through.
	pg_assert_contains("\$artifacts_only ? pg_artifact_counts(array_column(\$files, 'artifact')) : null", $list, 'the counts come from the rows sent');
	pg_assert_contains('$artifacts_only ? " AND " . pg_artifacts_where_sql(\'files.id\') : ""', $list, 'the condition narrows the all-files query');
	pg_assert_contains("(\$request['file_filter'] == 'artifacts') && pg_artifacts_ready()", $list, 'without the mark it is Files');
	pg_assert_contains("'artifact' => ''", $list, 'a closed file in the bin says nothing');
}

// A PDF of a canvas's scenes opens as that canvas, from the menu, a double
// click and its file window.
function test_explorer_artifacts_a_pdf_has_the_door()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains("return !!item.artifact && !!item.can_edit && (item.type === 'pdf');", $screen);
	pg_assert_contains('(!!item.pptx_canvas || itemCanvasVideo(item) || itemCanvasPdf(item) ||', $screen, 'a double click');
	pg_assert_contains('if (itemCanvasVideo(item) || itemCanvasPdf(item)) {', $screen, 'the menu');
	pg_assert_contains("((kind === 'pdf') && file.on_disk && !!file.editor_project)", $screen, 'the file window');
	pg_assert_contains("array_merge(pg_image_editor_clip_types(), array('pdf'))", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_window.php'));
}

function test_explorer_artifacts_the_screen_asks_todays_door()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains('if (item.artifact && !insideBin() && itemCanvasDoor(item)) { openItemCanvas(item); return; }', $screen, 'opening asks the menu\'s own right');
	pg_assert_contains("(!!item.pptx_canvas || itemCanvasVideo(item) || itemCanvasPdf(item) || (!!item.is_image && !!item.can_edit))", $screen, 'the door\'s rule');
	pg_assert_contains("\$explorer_artifacts = (\$explorer_area != 'catalog') && pg_artifacts_ready();", $screen, 'the row waits for the mark');
}
