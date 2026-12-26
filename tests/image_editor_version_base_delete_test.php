<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Delete version of the Artifact Canvas: a base row a kept save's
 * document is drawn on is neither offered for deletion by action versions
 * nor taken away by action delete_version.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Versions of one file, oldest first: each value is the version_no a save
// row's document is drawn on, or 0 for a base row.
function image_editor_version_base_rows(array $bases)
{
	$rows = array();

	foreach (array_values($bases) as $i => $base) {
		$rows[] = array('version_id' => 101 + $i, 'file_id' => 7, 'version_no' => $i + 1,
			'doc_json' => $base ? '{"v":1,"source":{"base":' . $base . '},"layers":[{"type":"text"}]}' : '',
			'doc_hash' => '', 'stored_name' => 'none-' . ($i + 1) . '.jpg', 'format' => 'jpg', 'width' => 10, 'height' => 10,
			'size' => 100, 'redacted' => 0, 'user_id' => 1, 'source' => 'save', 'created_at' => 1);
	}

	return $rows;
}

// Runs the two actions in a PHP process of their own on a fake file_versions
// table: deletes the versions of $delete one after another, then lists.
// Answers the refusals ('' for a delete that went through) and the drawer's
// delete flags by version_no; null when PHP cannot be started.
function image_editor_version_base_run(array $rows, array $delete)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgvbase');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["rows"] = ' . var_export($rows, true) . ';' . "\n"
		. '$GLOBALS["delete"] = ' . var_export($delete, true) . ';' . "\n"
		. <<<'PHP'
define('FILE_DIRECTORY_PATH', sys_get_temp_dir());
function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_folder_binned($id) { return false; }
function pg_files_include_erp_document($ids) { return false; }
function check_edit_access($folder) { return true; }
function pg_file_refused($id, $user) { return false; }
function pg_image_is_animated($path) { return false; }
function pg_image_supported_types() { return array(IMAGETYPE_GIF); }
function get_absolute_time($options) { return 'now'; }
function convert_bytes_to_string($bytes) { return $bytes . ' B'; }
function pg_file_local_copy($id) { return $GLOBALS['picture']; }
function versions_where($sql)
{
	$rows = array();

	foreach ($GLOBALS['rows'] as $row) {
		if (!preg_match("/version_id = '(\d+)'/", $sql, $m) || ((int) $m[1] === $row['version_id'])) {
			$rows[] = $row + array('has_doc' => ($row['doc_json'] !== '') ? 1 : 0);
		}
	}

	return (strpos($sql, 'version_no DESC') !== false) ? array_reverse($rows) : $rows;
}
function db_items($sql) { return (strpos($sql, 'FROM file_versions') !== false) ? versions_where($sql) : array(); }
function db_item($sql)
{
	if (strpos($sql, 'FROM files ') !== false) {
		return array('id' => 7, 'name' => 'photo.gif', 'folder' => 1, 'type' => 'gif', 'design' => 0);
	}

	$rows = db_items($sql);

	return $rows ? $rows[0] : null;
}
function db_value($sql)
{
	$row = (strpos($sql, 'SELECT doc_json') === 0) ? db_item($sql) : null;

	return $row ? $row['doc_json'] : null;
}
function db($sql)
{
	if (preg_match("/^DELETE FROM file_versions WHERE version_id = '(\d+)'$/", $sql, $m)) {
		$GLOBALS['rows'] = array_values(array_filter($GLOBALS['rows'], function ($row) use ($m) { return $row['version_id'] !== (int) $m[1]; }));
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

$GLOBALS['picture'] = tempnam(sys_get_temp_dir(), 'pgvpic');
file_put_contents($GLOBALS['picture'], base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));

$user = array('id' => 1, 'role' => 0);
$answers = array();

foreach ($GLOBALS['delete'] as $no) {
	$answer = pg_image_editor_action_delete_version(array('file_id' => 7, 'version_id' => 100 + $no), $user);
	$answers[] = ($answer[0]['status'] === 'success') ? '' : $answer[0]['message'];
}

$list = pg_image_editor_action_versions(array('file_id' => 7), $user);
$flags = array();

foreach ($list[0]['versions'] as $entry) {
	$flags['v' . $entry['no']] = $entry['delete'];
}

@unlink($GLOBALS['picture']);
echo json_encode(array('answers' => $answers, 'flags' => $flags));
PHP;

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$decoded = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($decoded), 'the fake run answered: ' . implode("\n", $out));

	return is_array($decoded) ? $decoded : null;
}

// Version 3 is the file as it was changed outside the editor and version 4
// the save drawn on it. Deleting version 3 went through, and the file then
// opened as flat pixels, its text no longer a layer.
function test_image_editor_version_base_of_a_kept_save_stays()
{
	$r = image_editor_version_base_run(image_editor_version_base_rows(array(0, 1, 0, 3)), array(3));

	if ($r === null) {
		return;
	}

	pg_assert_contains('a later save is drawn on it', $r['answers'][0], 'refused, with the reason');
	pg_assert_same(array('v4' => false, 'v3' => false, 'v2' => true, 'v1' => false), $r['flags'], 'kept, and no Delete offered on it');
}

// Not only the newest save counts, and a base goes once no kept save is
// drawn on it any more.
function test_image_editor_version_base_goes_after_its_saves()
{
	$r = image_editor_version_base_run(image_editor_version_base_rows(array(0, 1, 0, 3, 0, 5)), array(3, 4, 3, 1, 6));

	if ($r === null) {
		return;
	}

	pg_assert_contains('a later save is drawn on it', $r['answers'][0], 'an older save keeps its base too');
	pg_assert_same(array('', '', 'Invalid request.', 'Invalid request.'), array_slice($r['answers'], 1), 'the save goes, then its base; never version 1 or the newest');
	pg_assert_same(array('v6' => false, 'v5' => false, 'v2' => true, 'v1' => false), $r['flags'], 'what is left');
}

// The base numbers of the saves: a base row names none, an unknown base none.
function test_image_editor_version_bases()
{
	pg_assert_same(array(1, 3), pg_file_versions_bases(array(
		array('version_no' => 1, 'base_no' => 1),
		array('version_no' => 2, 'base_no' => 1),
		array('version_no' => 3, 'base_no' => 3),
		array('version_no' => 4, 'base_no' => 3),
		array('version_no' => 5, 'base_no' => 3),
		array('version_no' => 6, 'base_no' => 6),
		array('version_no' => 7, 'base_no' => 0),
		array('version_no' => 8))), 'each base once');
	pg_assert_same(array(), pg_file_versions_bases(array()), 'no rows');
}
