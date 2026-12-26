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
