<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Opens a session again after the first output, twice: once with another
 * request having written to it meanwhile, once with another person in it.
 * Prints the outcome as JSON on the last line.
 *
 * Not a test file: tests/outside_call_session_test.php runs it as a process
 * of its own, because output sent cannot be taken back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$run_directory = sys_get_temp_dir() . '/pg_session_reopen_' . getmypid();
mkdir($run_directory, 0700);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PATH', '/');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_install.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

ini_set('session.save_handler', 'files');
ini_set('session.save_path', $run_directory);
ini_set('session.serialize_handler', 'php');
ini_set('session.use_strict_mode', '1');

$run_file = $run_directory . '/sess_reopen';
file_put_contents($run_file, 'sessionuserid|s:1:"7";scans|a:0:{}');
session_id('reopen');
pg_session_install_open();
$written = pg_session_release();

echo "a line of the scan\n";
flush();

// Another request stores its own scan meanwhile.
file_put_contents($run_file, 'sessionuserid|s:1:"7";scans|a:1:{s:5:"other";i:1;}');
$run = array('sent' => headers_sent(), 'open' => pg_session_reopen($written));
$_SESSION['scans']['own'] = 2;
$run['stored'] = array_diff_key($_SESSION, array(PG_SESSION_INSTALL_KEY => 1));
session_write_close();

// Another person signed in under the same id.
file_put_contents($run_file, 'sessionuserid|s:1:"8";');
$run['other_person'] = pg_session_reopen($written);
$_SESSION['scans'] = array('late' => 3);
$run['theirs'] = array('sessionuserid' => (strpos((string) file_get_contents($run_file), 'late') === false) ? '8' : '');

array_map('unlink', glob($run_directory . '/sess_*'));
rmdir($run_directory);

echo json_encode($run) . "\n";
