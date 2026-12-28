<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the File Manager's upload into the backup folder on a folder of its
 * own and prints, as JSON after @@RESULT@@, what each request answers and
 * which files and folders it leaves.
 *
 * Not a test file: tests/explorer_handle_backups_test.php runs it as a
 * process of its own, because it declares its own helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

$work = sys_get_temp_dir() . '/pg_backup_upload_' . getmypid();
mkdir($work . '/files', 0755, true);
mkdir($work . '/backups/kept', 0755, true);
mkdir($work . '/outside', 0755, true);
$linked = @symlink($work . '/outside', $work . '/backups/link');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('FILE_DIRECTORY_PATH', $work . '/files');
define('USER_ROLE', 0);

class backup_upload_answer extends Exception
{
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_backup_role_allowed($role) { return $role === 0; }
function pg_backup_change_role_allowed($role) { return $role === 0; }
function pg_explorer_write_base64($data, $destination) { return file_put_contents($destination, base64_decode($data)); }
function respond($answer) { throw new backup_upload_answer($answer['status'] . (($answer['status'] === 'error') ? ': ' . $answer['message'] : '')); }

require PG_FUNCTIONS_DIR . '/includes/fn/files.php';
require PG_FUNCTIONS_DIR . '/includes/explorer/archives.php';
require PG_FUNCTIONS_DIR . '/includes/explorer/handle_backups.php';

// Everything under $folder, links followed no further than their name.
function backup_upload_tree($folder)
{
	$out = array();

	foreach (array_diff(scandir($folder), array('.', '..')) as $name) {
		$out[] = $name;

		if (is_dir($folder . '/' . $name) && !is_link($folder . '/' . $name)) {
			foreach (backup_upload_tree($folder . '/' . $name) as $inner) {
				$out[] = $name . '/' . $inner;
			}
		}
	}

	return $out;
}

$out = array('linked' => $linked);

foreach (array(
	'no data' => array('relative' => 'new/deep/a.txt'),
	'empty data' => array('relative' => 'new/deep/a.txt', 'data' => ''),
	'name' => array('relative' => 'new/deep/a.php', 'data' => 'YQ=='),
	'climbs' => array('relative' => 'new/../../a.txt', 'data' => 'YQ=='),
	'link' => array('relative' => 'link/new/a.txt', 'data' => 'YQ=='),
	'good' => array('relative' => 'kept/new/a.txt', 'data' => 'YQ=='),
) as $case => $request) {
	if (($case === 'link') && !$linked) {
		continue;
	}

	try {
		pg_explorer_handle_backup_upload('explorer_backup_upload', $request + array('path' => ''), array('id' => 1, 'role' => 0));
	} catch (backup_upload_answer $answer) {
		$out[$case] = array($answer->getMessage(), array_values(array_diff(backup_upload_tree($work . '/backups'), array('link'))), backup_upload_tree($work . '/outside'));
	}
}

// Only what this run made, the deepest first; the link itself, not its target.
if ($linked) {
	unlink($work . '/backups/link');
}

foreach (array_reverse(backup_upload_tree($work)) as $name) {
	is_dir($work . '/' . $name) ? rmdir($work . '/' . $name) : unlink($work . '/' . $name);
}

rmdir($work);

echo '@@RESULT@@' . json_encode($out);
