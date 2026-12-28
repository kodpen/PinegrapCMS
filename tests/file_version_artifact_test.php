<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for file_versions.artifact, the mark of a version made in the
 * Artifact Canvas: which document counts, on the documents the editor saved
 * on a test site (tests/fixtures/file_version_documents.json), and that one
 * function alone writes the rows and sets the mark.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

$file_version_rows = PG_FUNCTIONS_DIR . '/includes/fn/file_version_rows.php';

if (is_file($file_version_rows)) {
	require_once($file_version_rows);
}

// name => array(document, redacted, artifact)
function file_version_artifact_documents()
{
	$documents = array();

	foreach (json_decode((string) file_get_contents(__DIR__ . '/fixtures/file_version_documents.json')) as $row) {
		$documents[$row->name] = array(json_encode($row->doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), (int) $row->redacted, (int) $row->artifact);
	}

	return $documents;
}

function test_file_version_artifact_reads_what_the_editor_saved()
{
	$documents = file_version_artifact_documents();

	pg_assert_same(23, count($documents), 'every document of the fixture is read');

	foreach ($documents as $name => $document) {
		pg_assert_same($document[2], pg_file_version_artifact($document[0], $document[1]), $name);
	}
}

// The same documents, redacted: a picture with something hidden in it is
// never listed.
function test_file_version_artifact_never_marks_a_redacted_save()
{
	foreach (file_version_artifact_documents() as $name => $document) {
		pg_assert_same(0, pg_file_version_artifact($document[0], 1), $name . ', redacted');
	}
}

function test_file_version_artifact_needs_a_document_it_can_read()
{
	$page = '{"page":1,"by":{"id":3,"kind":"agent","handle":"site"},"libraries":[]}';

	foreach (array('', '{"v":1,"source":null,"artb', 'null', '7', '"canvas"', '[]', '{}', '{"layers":"none"}', '{"layers":[1,"a",null]}', '{"animation":{"format":"gif"}}', $page) as $json) {
		pg_assert_same(0, pg_file_version_artifact($json, 0), 'no artifact: ' . $json);
	}
}

// Redactions and areas erased or adjusted are kept as layers, yet change the
// photo's own pixels: with a text beside them the photo is an artifact.
function test_file_version_artifact_looks_past_the_areas_of_the_photo()
{
	$documents = file_version_artifact_documents();

	foreach (array('a photo with an area erased', 'a photo with an area adjusted') as $name) {
		$doc = json_decode($documents[$name][0]);
		$text = json_decode($documents['a photo with a text'][0]);
		$doc->layers[] = $text->layers[0];

		pg_assert_same(1, pg_file_version_artifact(json_encode($doc), 0), $name . ' and a text');
	}
}

function test_file_version_artifact_is_set_by_the_one_writer()
{
	$row = array('file_id' => 7, 'version_no' => 2, 'doc_json' => file_version_artifact_documents()['a photo with a text'][0], 'doc_hash' => 'h',
		'stored_name' => '7-2-abc.jpg', 'format' => 'jpg', 'width' => 10, 'height' => 5, 'size' => 99, 'redacted' => 0, 'user_id' => 3, 'source' => 'save');

	pg_assert_same($row + array('artifact' => 1), pg_file_version_values($row, true), 'the mark goes with the row');
	pg_assert_same($row, pg_file_version_values($row, false), 'a table without the column yet takes the row as before');

	$row['redacted'] = 1;
	pg_assert_same(0, pg_file_version_values($row, true)['artifact'], 'redacted: no mark');
}

// A second INSERT into the table would be rows without a mark.
function test_file_version_rows_have_one_writer()
{
	$writers = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (($file->getExtension() !== 'php') || (strpos($file->getPathname(), '/data/') !== false)) {
			continue;
		}

		$found = preg_match_all('/\b(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+`?file_versions`?\b/i', (string) file_get_contents($file->getPathname()));

		if ($found > 0) {
			$writers[substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1)] = $found;
		}
	}

	pg_assert_same(array('includes/fn/file_version_rows.php' => 1), $writers, 'only pg_file_version_insert() writes a version row');
}

/**
 * Copies file 1 to file 2 with pg_file_versions_copy() over an SQLite table.
 *
 * @param array  $rows  of file 1: version_no, doc_json, bytes, format, redacted, source
 * @param string $bytes the copy's bytes
 * @return array|null the answer and file 2's rows; null without SQLite
 */
function file_version_artifact_copied($rows, $bytes)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	require_once(__DIR__ . '/helpers/php_run.php');

	return pg_test_php_run('
		require_once($pg_dir . "/../tests/helpers/sqlite.php");
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$pdo = pg_test_sqlite();
		$dir = sys_get_temp_dir() . "/pg_copy_" . getmypid();
		mkdir($dir);
		register_shutdown_function(function () use ($dir) { array_map("unlink", (array) glob($dir . "/*")); @rmdir($dir); });
		$pdo->exec("CREATE TABLE file_versions (file_id INT, version_no INT, doc_json TEXT, stored_name TEXT, format TEXT, redacted INT, source TEXT)");
		function pg_schema_has($table, $column = "") { return true; }
		function db_item($sql) { return $GLOBALS["pdo"]->query($sql)->fetch(PDO::FETCH_ASSOC); }
		function pg_picture_load() {}
		function pg_image_editor_canvas_is_doc($doc) { return !empty($doc["canvas"]); }
		function pg_image_editor_animation_of($json) { $doc = json_decode($json, true); return $doc["animation"] ?? null; }
		function pg_image_editor_animation_source() { return "animation"; }
		function pg_image_editor_animation_copied($format) { return $format !== "pdf"; }
		function pg_picture_tr_saved($id, $doc, $user_id, $motion) { $GLOBALS["words"][] = array($id, is_array($doc), $motion); }
		function pg_file_versions_path($row) { return $GLOBALS["dir"] . "/" . $row["stored_name"]; }
		function pg_file_versions_matches_file($row, $path) { return sha1_file(pg_file_versions_path($row)) === sha1_file($path); }
		function pg_file_versions_base_no($row) { $doc = json_decode($row["doc_json"], true); return (int) ($doc["source"]["base"] ?? 0); }
		function put($id, $no, $json, $bytes, $format, $redacted, $source) {
			$name = $id . "-" . $no;
			file_put_contents($GLOBALS["dir"] . "/" . $name, $bytes);
			$GLOBALS["pdo"]->prepare("INSERT INTO file_versions VALUES (?, ?, ?, ?, ?, ?, ?)")->execute(array($id, $no, $json, $name, $format, $redacted, $source));
		}
		function pg_file_versions_add($id, $path, $json, $source, $user_id, $redacted = false, $format = "") {
			$no = 1 + (int) $GLOBALS["pdo"]->query("SELECT MAX(version_no) FROM file_versions WHERE file_id = " . (int) $id)->fetchColumn();
			put($id, $no, $json, file_get_contents($path), $format, $redacted ? 1 : 0, $source);
			return array("version_no" => $no);
		}
		$words = array();
		foreach (' . var_export($rows, true) . ' as $row) { put(1, ...$row); }
		file_put_contents($dir . "/copy", ' . var_export($bytes, true) . ');
		require($pg_dir . "/includes/fn/file_version_rows.php");
		$made = pg_file_versions_copy(1, 2, $dir . "/copy", 7);
		$rows = array();
		foreach ($pdo->query("SELECT * FROM file_versions WHERE file_id = 2 ORDER BY version_no")->fetchAll(PDO::FETCH_ASSOC) as $row) {
			$rows[] = array((int) $row["version_no"], $row["doc_json"], file_get_contents($dir . "/" . $row["stored_name"]), $row["format"], $row["source"]);
		}
		echo json_encode(array("made" => $made, "rows" => $rows, "words" => $words));');
}

// Copy and paste, Duplicate and a folder's copy: the copy opens with its
// layers, as the original does.
function test_file_version_artifact_a_copy_keeps_the_layers()
{
	$canvas = '{"canvas":{"w":10},"look":{},"layers":[]}';
	$copied = file_version_artifact_copied(array(array(1, $canvas, 'old', 'png', 0, 'new'), array(2, $canvas, 'now', 'png', 0, 'saved')), 'now');

	if ($copied === null) {
		return;
	}

	pg_assert_same(array('made' => true, 'rows' => array(array(1, $canvas, 'now', '', 'saved')), 'words' => array(array(2, true, false))), $copied, 'the newest version alone, as its first');

	$photo = '{"source":{"fileId":1,"base":4},"look":{},"layers":[{"type":"text"}]}';
	$copied = file_version_artifact_copied(array(array(4, '', 'photo', 'jpg', 0, 'save'), array(6, $photo, 'now', 'jpg', 0, 'save')), 'now');
	pg_assert_same(array(
		array(1, '', 'photo', '', 'save'),
		array(2, '{"source":{"fileId":2,"base":1},"look":{},"layers":[{"type":"text"}]}', 'now', '', 'save'),
	), $copied['rows'], 'a photo with the version its layers lie on, numbered anew');

	$film = '{"canvas":{"w":10},"animation":{"source":9,"format":"mp4"}}';
	$copied = file_version_artifact_copied(array(array(1, $film, 'film', 'mp4', 0, 'animation')), 'film');
	pg_assert_same(array(array(1, $film, 'film', 'mp4', 'animation')), $copied['rows'], 'a video stays one');
	pg_assert_same(array(array(2, true, true)), $copied['words'], 'its words are read over its scenes');
}

function test_file_version_artifact_a_flat_file_copies_flat()
{
	$canvas = '{"canvas":{"w":10}}';
	$photo = '{"source":{"base":4},"layers":[{"type":"text"}]}';

	foreach (array(
		'changed outside the canvas' => array(array(1, $canvas, 'made', 'png', 0, 'new')),
		'redacted' => array(array(1, $canvas, 'now', 'png', 1, 'redact')),
		'no document' => array(array(1, '', 'now', 'png', 0, 'save')),
		'no version' => array(),
		'the version its layers lie on is gone' => array(array(6, $photo, 'now', 'jpg', 0, 'save')),
	) as $why => $rows) {
		$copied = file_version_artifact_copied($rows, 'now');

		if ($copied === null) {
			return;
		}

		pg_assert_same(array('made' => false, 'rows' => array(), 'words' => array()), $copied, $why);
	}
}

function test_file_version_artifact_every_copy_of_a_file_is_given_them()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	foreach (array('/includes/explorer/handle_files.php', '/view_folder_and_files_f.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		pg_assert_same(1, substr_count($source, 'pg_file_versions_copy('), $file);
		pg_assert_contains("/includes/fn/file_version_rows.php'", $source);
	}
}
