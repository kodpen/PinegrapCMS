<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A remote backup copy counts as sent only when the destination holds it
 * whole (includes/fn/backup.php, includes/fn/backup_cloud.php). An FTP
 * server on a full disk or a quota can keep a short file and still answer
 * that the transfer is complete. The upload runs against a small FTP server
 * in a PHP process of its own on 127.0.0.1, which keeps its files in a
 * folder the test reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_cloud.php');

// The server: one connection, then it ends. $mode: '' keeps what it is sent,
// 'short' keeps $keep bytes and answers 226, 'full' keeps $keep bytes and
// answers 552, 'long' adds a byte, 'nosize' does not know SIZE.
function backup_copy_whole_test_server_source()
{
	return <<<'PHP'
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
$data = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$server || !$data) { exit(1); }
$name = explode(':', stream_socket_get_name($server, false));
echo end($name) . "\n";
$name = explode(':', stream_socket_get_name($data, false));
$port = (int) end($name);
$client = @stream_socket_accept($server, 20);
if (!$client) { exit(1); }
stream_set_timeout($client, 20);
$say = function ($line) use ($client) { fwrite($client, $line . "\r\n"); };
$say('220 ready');
$type = 'A';
$from = '';
while (($line = fgets($client)) !== false) {
	$words = explode(' ', rtrim($line, "\r\n"), 2);
	$command = strtoupper($words[0]);
	$file = $folder . '/' . basename(isset($words[1]) ? $words[1] : '');
	file_put_contents($folder . '/.commands', $command . "\n", FILE_APPEND);
	if ($command === 'USER') { $say('331 password'); }
	elseif ($command === 'PASS') { $say('230 in'); }
	elseif ($command === 'TYPE') { $type = $words[1]; $say('200 type'); }
	elseif ($command === 'PASV') { $say('227 Entering Passive Mode (127,0,0,1,' . ($port >> 8) . ',' . ($port & 255) . ')'); }
	elseif ($command === 'STOR') {
		$say('150 go on');
		$from_client = stream_socket_accept($data, 20);
		$bytes = (string) stream_get_contents($from_client);
		fclose($from_client);
		if (($mode === 'short') || ($mode === 'full')) { $bytes = substr($bytes, 0, $keep); }
		if ($mode === 'long') { $bytes .= '.'; }
		file_put_contents($file, $bytes);
		$say(($mode === 'full') ? '552 Disk full' : '226 Transfer complete');
	}
	elseif ($command === 'SIZE') {
		clearstatcache();
		if ($mode === 'nosize') { $say('502 Command not implemented'); }
		elseif ($type !== 'I') { $say('550 SIZE not allowed in ASCII mode'); }
		elseif (!is_file($file)) { $say('550 No such file'); }
		else { $say('213 ' . filesize($file)); }
	}
	elseif ($command === 'DELE') { $say(@unlink($file) ? '250 deleted' : '550 No such file'); }
	elseif ($command === 'RNFR') { $from = $file; $say(is_file($file) ? '350 to' : '550 No such file'); }
	elseif ($command === 'RNTO') { $say(@rename($from, $file) ? '250 renamed' : '553 refused'); }
	elseif ($command === 'QUIT') { $say('221 bye'); break; }
	else { $say('502 Command not implemented'); }
}
PHP;
}

// Sends "new archive bytes" as week.zip to a server that already holds an
// older week.zip. Returns the result and what the server is left with, null
// where such a server cannot be started.
function backup_copy_whole_test_send($mode, $keep = 0)
{
	if (!extension_loaded('ftp') || !function_exists('ftp_connect') || !function_exists('proc_open') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$root = sys_get_temp_dir() . '/pg_ftp_' . getmypid() . '_' . substr(md5(uniqid('', true)), 0, 8);
	mkdir($root . '/server', 0755, true);
	file_put_contents($root . '/week.zip', 'new archive bytes');
	file_put_contents($root . '/server/week.zip', 'older');
	file_put_contents($root . '/server.php', '<?php' . "\n"
		. '$folder = ' . var_export($root . '/server', true) . ";\n"
		. '$mode = ' . var_export($mode, true) . ";\n"
		. '$keep = ' . (int) $keep . ";\n"
		. backup_copy_whole_test_server_source() . "\n");

	// A list as the command is only known from PHP 7.4 on.
	$command = ((DIRECTORY_SEPARATOR === '/') ? 'exec ' : '') . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/server.php');
	$process = proc_open($command, array(1 => array('pipe', 'w')), $pipes, null, null, array('bypass_shell' => true));
	$port = is_resource($process) ? (int) fgets($pipes[1]) : 0;
	$run = null;

	if ($port > 0) {
		$run = array('result' => pg_backup_remote_send($root . '/week.zip', 'ftp', array('host' => '127.0.0.1', 'port' => $port, 'user' => 'u', 'password' => 'p', 'path' => '')));
	}

	if (is_resource($process)) {
		fclose($pipes[1]);
		proc_close($process);
	}

	if ($run !== null) {
		$run['commands'] = file($root . '/server/.commands', FILE_IGNORE_NEW_LINES);
		$run['files'] = array();

		foreach (glob($root . '/server/*') as $file) {
			$run['files'][basename($file)] = file_get_contents($file);
		}
	}

	foreach (array_merge(glob($root . '/server/*'), array($root . '/server/.commands', $root . '/week.zip', $root . '/server.php')) as $file) {
		@unlink($file);
	}

	@rmdir($root . '/server');
	@rmdir($root);

	return $run;
}

function test_backup_remote_copy_whole_on_ftp()
{
	$run = backup_copy_whole_test_send('');

	if ($run === null) {
		pg_assert_true(true, 'no FTP server can be started here');
		return;
	}

	pg_assert_same(array('ok' => true, 'error' => ''), $run['result'], 'sent');
	pg_assert_same(array('week.zip' => 'new archive bytes'), $run['files'], 'the new copy took the older one\'s place');

	$order = array_values(array_intersect($run['commands'], array('STOR', 'SIZE', 'DELE', 'RNFR')));
	pg_assert_same(array('STOR', 'SIZE', 'DELE', 'RNFR'), $order, 'the size is read before the older file goes');
}

function test_backup_remote_copy_short_on_ftp_fails()
{
	foreach (array(array('short', 5, '5'), array('short', 0, '0'), array('long', 0, '18')) as $case) {
		$run = backup_copy_whole_test_send($case[0], $case[1]);

		if ($run === null) {
			pg_assert_true(true, 'no FTP server can be started here');
			return;
		}

		$what = $case[0] . ' ' . $case[2];
		pg_assert_false($run['result']['ok'], $what . ': the copy failed');
		pg_assert_contains('17', $run['result']['error'], $what . ': the size here');
		pg_assert_contains($case[2], $run['result']['error'], $what . ': the size there');
		pg_assert_same(array('week.zip' => 'older'), $run['files'], $what . ': the older copy stays, the part is gone');
	}
}

function test_backup_remote_copy_refused_by_a_full_disk()
{
	$run = backup_copy_whole_test_send('full', 5);

	if ($run === null) {
		pg_assert_true(true, 'no FTP server can be started here');
		return;
	}

	pg_assert_false($run['result']['ok'], 'the copy failed');
	pg_assert_contains('Disk full', $run['result']['error'], 'the server\'s own words');
	pg_assert_same(array('week.zip' => 'older'), $run['files'], 'the older copy stays, the part takes no room');
}

function test_backup_remote_copy_on_a_server_without_size()
{
	$run = backup_copy_whole_test_send('nosize');

	if ($run === null) {
		pg_assert_true(true, 'no FTP server can be started here');
		return;
	}

	pg_assert_true($run['result']['ok'], 'counts as sent');
	pg_assert_true(!empty($run['result']['unchecked']), 'and says that nothing was compared');
	pg_assert_same(array('week.zip' => 'new archive bytes'), $run['files'], 'in its place');
}

function test_backup_remote_copy_sizes_compared()
{
	pg_assert_same(true, pg_backup_copy_whole(17, 17), 'the same');
	pg_assert_same(true, pg_backup_copy_whole(0, 0), 'an empty file');
	pg_assert_same(false, pg_backup_copy_whole(17, 0), 'nothing kept');
	pg_assert_same(false, pg_backup_copy_whole(17, 16), 'shorter');
	pg_assert_same(false, pg_backup_copy_whole(17, 18), 'longer');
	pg_assert_same(true, pg_backup_copy_whole(17, 17.0), 'a JSON number past the integers of 32-bit PHP');
	pg_assert_same(null, pg_backup_copy_whole(17, -1), 'the server does not know SIZE');
	pg_assert_same(null, pg_backup_copy_whole(17, null), 'no size in the answer');
	pg_assert_same(null, pg_backup_copy_whole(17, '17'), 'not a number');
	pg_assert_same(null, pg_backup_copy_whole(17, PHP_INT_MAX), 'past what this PHP counts');
	pg_assert_same(null, pg_backup_copy_whole(-2147483648, 2147483648.0), 'a local size past what this PHP counts');
	pg_assert_same(null, pg_backup_copy_whole(false, 17), 'no size here');
}

// pg_backup_dropbox_put() of 25 bytes in parts of 10 (or in one request),
// with Dropbox answering $size (null: no size). Null when PHP cannot be
// started again.
function backup_copy_whole_test_dropbox($size, $chunk)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/backup.php') . "\n" . (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/backup_cloud.php');
	$functions = '';

	foreach (array('pg_backup_copy_whole', 'pg_backup_copy_not_whole', 'pg_backup_cloud_chunks', 'pg_backup_cloud_read', 'pg_backup_dropbox_path', 'pg_backup_dropbox_put') as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $match)) {
			$functions .= $match[0] . "\n";
		}
	}

	$file = tempnam(sys_get_temp_dir(), 'pgbackup');
	file_put_contents($file, '<?php' . "\n" . $functions
		. '$size = ' . var_export($size, true) . ";\n"
		. 'function pg_backup_cloud_chunk_size() { return ' . (int) $chunk . "; }\n"
		. <<<'PHP'
function lang($text) { return str_replace(array('{var:1}', '{var:2}', '{var:3}'), $text['vars'], $text['string']); }
function pg_backup_dropbox_content($connection_id, $endpoint, array $arguments, $data)
{
	$answer = array('session_id' => 's');

	if (($endpoint === 'upload') || ($endpoint === 'upload_session/finish')) {
		$answer = ($GLOBALS['size'] === null) ? array('name' => 'week.zip') : array('name' => 'week.zip', 'size' => $GLOBALS['size']);
	}

	return array('ok' => true, 'status' => 200, 'data' => ($endpoint === 'upload_session/append_v2') ? null : $answer);
}

$handle = fopen('php://memory', 'w+b');
fwrite($handle, str_repeat('x', 25));
echo json_encode(pg_backup_dropbox_put(1, array('site'), 'week.zip', $handle, 25));
PHP
	);

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return is_array($result) ? $result : array('ok' => null, 'error' => implode("\n", $lines));
}

function test_backup_remote_copy_on_dropbox_reads_the_size_in_the_answer()
{
	foreach (array(10 => 'in parts', 100 => 'in one request') as $chunk => $way) {
		$whole = backup_copy_whole_test_dropbox(25, $chunk);

		if ($whole === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same(array('ok' => true, 'error' => ''), $whole, $way . ': whole');
		pg_assert_same(array('ok' => true, 'error' => ''), backup_copy_whole_test_dropbox(null, $chunk), $way . ': an answer without a size');
		pg_assert_same(array('ok' => false, 'error' => 'The copy of week.zip did not arrive whole: the file has 25 bytes, the copy 21.'), backup_copy_whole_test_dropbox(21, $chunk), $way . ': short');
	}
}
