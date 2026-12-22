<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the File Manager's upload queue (view_folders.php), run in Node
 * with the screen's own functions: two files of one name picked from two
 * folders are both sent, and folders made for a drop whose files all failed
 * are shown and can be taken back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code after the functions named in $names, taken from the screen;
// $code sets out. Null when Node cannot run.
function explorer_upload_picked_node($names, $code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
	$script = "var out = null;\n";

	foreach ($names as $name) {
		$start = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($start !== false, $name . '() found');
		$end = strpos($source, "\n    }\n", (int) $start);
		$script .= substr($source, (int) $start, $end - (int) $start + 7);
	}

	$script .= $code . "\nconsole.log(JSON.stringify(out));";
	$tmp = @tempnam(sys_get_temp_dir(), 'pgup');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_upload_drop_shows_folders_whose_files_all_failed()
{
	$res = explorer_upload_picked_node(array('uploadEntries'), "
		var undo = [], toasts = [], reloads = 0;
		var state = { folderId: 1, caps: {}, recycle: { available: true } };
		var L = { upload_done: '{var:1} done', uploading: '', request_failed: 'failed' };
		function fmt(text, vars) { return text.replace('{var:1}', vars[0]); }
		function canWriteCurrent() { return true; }
		function uploadNameBlocked() { return false; }
		function uploadReadUsable() { return true; }
		function setProgress() {} function clearProgress() {}
		function exitAllFiles() {}
		function toast(text) { toasts.push(text); }
		function pushUndo(entry) { undo.push(entry.undo.items); }
		function reload() { reloads++; }
		function FileReader() { this.readAsDataURL = function () { this.result = 'data:'; this.onload(); }; }
		function api(payload, done) {
			done((payload.type === 'explorer_create_folder') ? { status: 'success', folder: { id: 9 } } : { status: 'error', message: 'refused' });
		}
		uploadEntries([{ relative: 'album/a.jpg', file: { name: 'a.jpg', size: 1 } }]);
		out = { undo: undo, toasts: toasts.slice(), reloads: reloads };
		undo = []; reloads = 0;
		uploadEntries([{ relative: 'a.jpg', file: { name: 'a.jpg', size: 1 } }]);
		out.loose = [undo, reloads];");

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array(array('kind' => 'folder', 'id' => 9))), $res['undo'], 'the made folder can be taken back');
	pg_assert_same(1, $res['reloads'], 'and is on the screen');
	pg_assert_same(array('refused'), $res['toasts'], 'nothing is said to have been uploaded');
	pg_assert_same(array(array(), 0), $res['loose'], 'a loose file that failed changed nothing');
}
