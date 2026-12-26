<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the update package's download in parts
 * (includes/fn/update_download.php): an update server played here that gives
 * parts, gives none, cuts the line, stands still, is in trouble for a moment
 * or changes the package between two parts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/update.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/vendor_api.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/update_download.php';

// A release at version 2099.1.0, its package and a download whose manifest
// and signatures were verified, so that the package is what is asked for.
function update_parts_test_start()
{
	$folder = sys_get_temp_dir() . '/pg_update_parts_' . bin2hex(random_bytes(4));
	mkdir($folder);

	$zip = new ZipArchive();
	$zip->open($folder . '/package', ZipArchive::CREATE);
	$zip->addFromString('pinegrap/includes/migrations/versions.php', "<?php\nreturn array(\n    '2099.1.0',\n);\n");
	$zip->addFromString('pinegrap/noise', random_bytes(40000));
	$zip->close();

	$package = file_get_contents($folder . '/package');
	$pin = array(
		'mode'            => 'update',
		'version'         => '2099.1.0',
		'channel'         => 'stable',
		'build'           => '',
		'package_url'     => 'https://updates.example.com/v1/package.zip',
		'size'            => strlen($package),
		'sha256'          => hash('sha256', $package),
		'manifest_sha256' => str_repeat('a', 64),
		'sig_key_id'      => 'k1',
		'manifest_url'    => 'https://updates.example.com/v1/manifest.json',
		'signature_url'   => 'https://updates.example.com/v1/manifest.sig',
		'package_file'    => 'vendor_update_0123456789abcdef.zip',
	);

	return array(
		'folder'  => $folder,
		'path'    => $folder . '/' . $pin['package_file'],
		'package' => $package,
		'pin'     => $pin,
		'state'   => array('observed' => array(
			'openssl_verify_result' => 1,
			'slh_dsa_verify_result' => true,
			'manifest_sha256'       => $pin['manifest_sha256'],
			'manifest'              => array(
				'version' => '2099.1.0',
				'channel' => 'stable',
				'build'   => '',
				'git_ref' => 'v2099.1.0',
				'update'  => array('size' => $pin['size'], 'sha256' => $pin['sha256']),
			),
		)),
	);
}

function update_parts_test_end($t)
{
	array_map('unlink', glob($t['folder'] . '/*'));
	rmdir($t['folder']);
}

// The update server. $server: body, range (false: 200 always), etag (null:
// none), modified, total (what Content-Range says), take (bytes a call brings
// before its time is up, 0 a line that stands still), status (an answer
// without the package), down (no answer), seen (the Range of every request).
function update_parts_test_fetch(&$server)
{
	return function ($method, $url, $options) use (&$server) {
		$answer = array('status' => 0, 'body' => null, 'errno' => 0, 'error' => '', 'received' => 0, 'capped' => false, 'write_failed' => false,
			'headers' => '', 'declined' => false, 'answer_status' => 0);
		$range = '';
		$if = '';

		foreach (isset($options['headers']) ? $options['headers'] : array() as $line) {
			$range = (strpos($line, 'Range: bytes=') === 0) ? substr($line, 13) : $range;
			$if = (strpos($line, 'If-Range: ') === 0) ? substr($line, 10) : $if;
		}

		$server['seen'][] = $range;
		pg_assert_same('https://updates.example.com/v1/package.zip', $url);

		if (!empty($server['down'])) {
			return array('errno' => 7, 'error' => 'refused') + $answer;
		}

		$body = $server['body'];
		$size = strlen($body);
		$etag = array_key_exists('etag', $server) ? $server['etag'] : '"one"';
		$modified = isset($server['modified']) ? $server['modified'] : null;
		$status = 200;
		$headers = "HTTP/1.1 200 OK\r\n";

		if (!empty($server['status'])) {
			$status = $server['status'];
			$body = 'trouble';
			$headers = 'HTTP/1.1 ' . $status . " X\r\n";
		} elseif (($range !== '') && (!isset($server['range']) || $server['range']) && (($if === '') || ($if === $etag) || ($if === $modified) || !empty($server['careless']))) {
			list($from, $to) = explode('-', $range);
			$to = ($to === '') ? ($size - 1) : (int) $to;
			$status = 206;
			$headers = "HTTP/1.1 206 Partial Content\r\ncontent-range: bytes " . $from . '-' . $to . '/' . (isset($server['total']) ? $server['total'] : $size) . "\r\n";
			$body = (string) substr($body, (int) $from, $to - $from + 1);
		}

		$headers .= ($etag !== null) ? 'ETag: ' . $etag . "\r\n" : '';
		$headers .= ($modified !== null) ? 'Last-Modified: ' . $modified . "\r\n" : '';
		$answer['headers'] = $headers . "\r\n";
		$answer['answer_status'] = $status;

		if (isset($options['accept']) && ($body !== '') && !call_user_func($options['accept'], $status, $answer['headers'])) {
			return array('declined' => true, 'errno' => 23, 'error' => 'declined') + $answer;
		}

		$cut = isset($server['take']) && ($server['take'] < strlen($body)) && ($range !== '0-0');
		$body = $cut ? substr($body, 0, $server['take']) : $body;

		if (strlen($body) > $options['cap']) {
			return array('capped' => true, 'errno' => 23, 'error' => 'capped') + $answer;
		}

		if (isset($options['sink'])) {
			fwrite($options['sink'], $body);
		}

		$answer['received'] = strlen($body);

		return ($cut ? array('errno' => isset($server['errno']) ? $server['errno'] : 28, 'error' => 'cut') : array('status' => $status)) + $answer;
	};
}

function update_parts_test_call($t, $state, &$server)
{
	return pg_vendor_update_download($t['pin'], $state, array(
		'fetch'   => update_parts_test_fetch($server),
		'site'    => array('installed_version' => '2026.1.0', 'installed_build' => '', 'update_channel' => 'stable', 'api_base' => 'https://updates.example.com/v1', 'openssl_verify_exists' => true),
		'keys'    => array('k1' => array('ecdsa' => '', 'slh_dsa' => '')),
		'path'    => $t['path'],
		// Few bytes a second are progress here.
		'seconds' => 1,
	));
}

// Calls until the download is over; the answer, with the calls it took.
function update_parts_test_run($t, $state, &$server)
{
	for ($calls = 1; $calls < 60; $calls++) {
		$answer = update_parts_test_call($t, $state, $server);

		if (!$answer['ok'] || $answer['done']) {
			break;
		}

		$state = $answer['state'];
	}

	return $answer + array('calls' => $calls);
}

function test_update_parts_make_the_package()
{
	$t = update_parts_test_start();
	$server = array('body' => $t['package'], 'take' => 10000);
	$first = update_parts_test_call($t, $t['state'], $server);

	pg_assert_same(array('0-0'), $server['seen'], 'one byte tells whether there are parts');
	pg_assert_same('parts', $first['state']['mode']);
	pg_assert_same(0, filesize($t['path']));

	$second = update_parts_test_call($t, $first['state'], $server);
	pg_assert_false($second['done']);
	clearstatcache(true, $t['path']);
	pg_assert_same(10000, filesize($t['path']));
	pg_assert_same(10000 / $t['pin']['size'], $second['part']);
	pg_assert_contains(convert_bytes_to_string(10000, 1), $second['message']);
	pg_assert_contains(convert_bytes_to_string($t['pin']['size'] - 10000, 1), $second['message'], 'what is left');

	if (DIRECTORY_SEPARATOR === '/') {
		pg_assert_same('600', decoct(fileperms($t['path']) & 0777), 'the part is private');
	}

	$last = update_parts_test_run($t, $second['state'], $server);
	pg_assert_true($last['ok'] && $last['done']);
	pg_assert_same('v2099.1.0', $last['pin']['git_ref']);
	pg_assert_same($t['pin']['sha256'], hash_file('sha256', $t['path']));
	pg_assert_same(array('0-0', '0-', '10000-', '20000-', '30000-', '40000-'), $server['seen'], 'each goes on where the last stopped');

	// Asked once more (the answer was lost): the same answer, no request.
	$again = update_parts_test_call($t, $last['state'], $server);
	pg_assert_true($again['done']);
	pg_assert_same(6, count($server['seen']));
	update_parts_test_end($t);
}

// No part, no length, another length, nothing that names the package: one
// request, as before.
function test_update_parts_fall_back_to_one_request()
{
	$cases = array(
		'no Range'      => array('range' => false),
		'other length'  => array('total' => 5),
		'length untold' => array('total' => '*'),
		'nothing names' => array('etag' => null),
		'a weak ETag'   => array('etag' => 'W/"one"'),
	);

	foreach ($cases as $name => $case) {
		$t = update_parts_test_start();
		$server = $case + array('body' => $t['package']);
		$first = update_parts_test_call($t, $t['state'], $server);

		pg_assert_true($first['ok'] && $first['whole'], $name);
		pg_assert_contains('one piece', $first['message'], $name);

		$last = update_parts_test_call($t, $first['state'], $server);
		pg_assert_true($last['ok'] && $last['done'], $name);
		pg_assert_same(array('0-0', ''), $server['seen'], $name);
		pg_assert_same($t['pin']['sha256'], hash_file('sha256', $t['path']), $name);
		update_parts_test_end($t);
	}
}

function test_update_parts_go_by_last_modified()
{
	$t = update_parts_test_start();
	$server = array('body' => $t['package'], 'etag' => null, 'modified' => 'Sat, 26 Dec 2026 05:00:00 GMT', 'take' => 30000);
	$last = update_parts_test_run($t, $t['state'], $server);

	pg_assert_true($last['ok'] && $last['done']);
	pg_assert_same('0-', $server['seen'][1]);
	update_parts_test_end($t);
}

// Another package at the address between two parts: never put together.
function test_update_parts_of_two_packages_are_never_joined()
{
	foreach (array('honest' => array(), 'careless' => array('careless' => true)) as $name => $case) {
		$t = update_parts_test_start();
		$server = $case + array('body' => $t['package'], 'take' => 10000);
		$state = update_parts_test_call($t, $t['state'], $server)['state'];
		$state = update_parts_test_call($t, $state, $server)['state'];

		$server['body'] = strrev($t['package']);
		$server['etag'] = '"two"';
		unset($server['take']);
		$next = update_parts_test_call($t, $state, $server);
		pg_assert_true($next['whole'], $name);
		clearstatcache(true, $t['path']);
		pg_assert_same(10000, filesize($t['path']), $name . ': nothing of the other one was written');

		$last = update_parts_test_call($t, $next['state'], $server);
		pg_assert_false($last['ok'], $name);
		pg_assert_same('package_mismatch', $last['reason'], $name);
		pg_assert_true($last['security'] && !$last['keep'], $name);
		update_parts_test_end($t);
	}
}

// The server names the same package but sends other bytes: the hash of the
// whole file refuses it, and one whole request decides.
function test_update_parts_are_checked_as_a_whole()
{
	$t = update_parts_test_start();
	$server = array('body' => strrev($t['package']), 'take' => 30000);
	$state = $t['state'];
	$seen = array();

	do {
		$answer = update_parts_test_call($t, $state, $server);
		$state = $answer['state'];
		$seen[] = $state['mode'];
	} while ($answer['ok'] && !$answer['done'] && !$answer['whole']);

	pg_assert_same('whole', end($seen));

	$good = array('body' => $t['package']);
	pg_assert_true(update_parts_test_call($t, $state, $good)['done']);

	unset($server['take']);
	$bad = update_parts_test_call($t, $state, $server);
	pg_assert_same('package_mismatch', $bad['reason']);

	$long = array('body' => $t['package'] . 'x');
	pg_assert_same('package_mismatch', update_parts_test_call($t, $state, $long)['reason'], 'a longer body');
	update_parts_test_end($t);
}

// A line that stands still or breaks: tried again, then said, and the part
// stays for the next run.
function test_update_parts_keep_what_came()
{
	$t = update_parts_test_start();
	$server = array('body' => $t['package'], 'take' => 10000, 'errno' => 56);
	$state = update_parts_test_call($t, $t['state'], $server)['state'];
	$state = update_parts_test_call($t, $state, $server)['state'];
	$server['take'] = 0;

	$waits = array();

	for ($i = 0; $i < PG_UPDATE_DOWNLOAD_TRIES; $i++) {
		$answer = update_parts_test_call($t, $state, $server);
		$state = $answer['state'];
		$waits[] = isset($answer['wait']) ? $answer['wait'] : null;
	}

	pg_assert_same(array(PG_UPDATE_DOWNLOAD_WAIT, PG_UPDATE_DOWNLOAD_WAIT, null), $waits);
	pg_assert_false($answer['ok']);
	pg_assert_true($answer['keep']);
	pg_assert_contains('10000', $answer['message']);
	pg_assert_contains('/install/', $answer['message']);
	clearstatcache(true, $t['path']);
	pg_assert_same(10000, filesize($t['path']));

	unset($server['take']);
	pg_assert_true(update_parts_test_call($t, $state, $server)['done'], 'it goes on from there');
	pg_assert_same('10000-', end($server['seen']));
	update_parts_test_end($t);
}

function test_update_parts_wait_for_a_server_in_trouble()
{
	$t = update_parts_test_start();
	$server = array('body' => $t['package'], 'status' => 503);
	$answer = update_parts_test_call($t, $t['state'], $server);
	pg_assert_same('', $answer['state']['mode'], 'a 503 is no answer about parts');

	$server['status'] = 0;
	$state = update_parts_test_call($t, $answer['state'], $server)['state'];
	pg_assert_same('parts', $state['mode']);

	$server['status'] = 502;

	for ($i = 0; $i < PG_UPDATE_DOWNLOAD_TRIES; $i++) {
		$answer = update_parts_test_call($t, $state, $server);
		$state = $answer['state'];
	}

	pg_assert_same('package_unavailable', $answer['reason']);
	pg_assert_true($answer['keep']);
	pg_assert_contains('502', $answer['message']);

	$server = array('body' => $t['package'], 'down' => true);
	$last = update_parts_test_run($t, $t['state'], $server);
	pg_assert_same(PG_UPDATE_DOWNLOAD_TRIES, $last['calls']);
	pg_assert_contains('/install/', $last['message']);
	update_parts_test_end($t);
}

// One call writes at a time; the others wait for it.
function test_update_parts_one_writer()
{
	$t = update_parts_test_start();
	$server = array('body' => $t['package']);
	$writer = fopen($t['path'], 'c+b');
	flock($writer, LOCK_EX);
	fwrite($writer, 'abc');
	fflush($writer);

	$answer = update_parts_test_call($t, $t['state'], $server);
	pg_assert_true($answer['ok'] && $answer['busy'] && !$answer['done']);
	pg_assert_same(PG_UPDATE_DOWNLOAD_WAIT, $answer['wait']);
	pg_assert_false(isset($server['seen']), 'the update server is not asked');
	pg_assert_same('abc', file_get_contents($t['path']));
	fclose($writer);
	update_parts_test_end($t);
}

// The one request, started before and with nobody writing any more.
function test_update_parts_one_request_the_server_ended()
{
	$t = update_parts_test_start();
	$server = array('body' => $t['package'], 'range' => false);
	$state = update_parts_test_call($t, $t['state'], $server)['state'] + array('began' => true);

	file_put_contents($t['path'], substr($t['package'], 0, 500));
	$answer = update_parts_test_call($t, $state, $server);
	pg_assert_false($answer['ok']);
	pg_assert_false($answer['keep']);
	pg_assert_contains('500', $answer['message']);
	pg_assert_same(1, count($server['seen']), 'not begun anew by itself');

	// The call that wrote it is over its download and checks the file.
	file_put_contents($t['path'], $t['package']);
	pg_assert_true(update_parts_test_call($t, $state, $server)['done']);

	file_put_contents($t['path'], strrev($t['package']));
	pg_assert_same('package_mismatch', update_parts_test_call($t, $state, $server)['reason']);
	update_parts_test_end($t);
}

// Not a byte of the package before both signatures are good.
function test_update_parts_start_with_the_signature()
{
	$t = update_parts_test_start();
	$asked = array();
	$answer = pg_vendor_update_download($t['pin'], array(), array(
		'fetch' => function ($method, $url) use (&$asked) {
			$asked[] = basename($url);

			return array('status' => 200, 'body' => 'x', 'errno' => 0, 'error' => '');
		},
		'site'  => array('installed_version' => '2026.1.0', 'installed_build' => '', 'update_channel' => 'stable', 'api_base' => 'https://updates.example.com/v1', 'openssl_verify_exists' => true),
		'keys'  => array('k1' => array('ecdsa' => '', 'slh_dsa' => '')),
		'path'  => $t['path'],
	));

	pg_assert_same('signature_invalid', $answer['reason']);
	pg_assert_same(array('manifest.json', 'manifest.sig'), $asked);
	update_parts_test_end($t);
}

// What the check step does with what an earlier run left.
function test_update_parts_after_another_check()
{
	$t = update_parts_test_start();
	$new = $t['pin'];
	unset($new['package_file']);
	$old = $t['pin'] + array('download' => array('mode' => 'parts', 'validator' => '"one"', 'idle' => 2, 'observed' => array()));

	file_put_contents($t['path'], 'part');
	$kept = pg_vendor_update_download_pin($new, $old, $t['folder']);
	pg_assert_same($t['pin']['package_file'], $kept['package_file'], 'the same release goes on');
	pg_assert_same(0, $kept['download']['idle']);
	pg_assert_same('part', file_get_contents($t['path']));

	$stray = $t['folder'] . '/vendor_update_ffffffffffffffff.zip';
	$other = $t['folder'] . '/vendor_update_eeeeeeeeeeeeeeee.zip';
	file_put_contents($stray, 'x');
	file_put_contents($other, 'x');
	touch($stray, time() - 90000);

	$next = pg_vendor_update_download_pin(array('sha256' => str_repeat('b', 64)) + $new, $old, $t['folder']);
	pg_assert_true($next['package_file'] !== $t['pin']['package_file']);
	pg_assert_true(pg_vendor_update_package_path($next['package_file']) !== '');
	pg_assert_false(isset($next['download']));
	pg_assert_false(is_file($t['path']), 'another release: its part goes');
	pg_assert_false(is_file($stray), 'a day old');
	pg_assert_true(is_file($other), 'another person may be at it');

	file_put_contents($t['path'], 'part');
	$old['download']['mode'] = 'whole';
	$next = pg_vendor_update_download_pin($new, $old, $t['folder']);
	pg_assert_true($next['package_file'] !== $t['pin']['package_file'], 'one request is begun anew');

	$old['package_file'] = '../../config.php';
	pg_assert_true(pg_vendor_update_package_path(pg_vendor_update_download_pin($new, $old, $t['folder'])['package_file']) !== '');
	update_parts_test_end($t);
}

// accept is asked once with the answer's own header block, before a byte is
// taken; a proxy's or a 100's block before it does not count.
function test_update_parts_curl_accept()
{
	if (!function_exists('proc_open') || !function_exists('curl_init')) {
		return;
	}

	$folder = sys_get_temp_dir() . '/pg_update_accept_' . bin2hex(random_bytes(4));
	mkdir($folder);
	file_put_contents($folder . '/server.php', '<?php
$s = stream_socket_server("tcp://127.0.0.1:0");
file_put_contents(__DIR__ . "/port", stream_socket_get_name($s, false));
for ($i = 0; $i < 2; $i++) {
	$c = stream_socket_accept($s, 10);
	while (trim((string) fgets($c)) !== "");
	fwrite($c, "HTTP/1.1 103 Early Hints\r\nETag: \"no\"\r\n\r\nHTTP/1.1 206 Partial Content\r\nETag: \"yes\"\r\nContent-Length: 6\r\n\r\nabc");
	usleep(100000);
	fwrite($c, "def");
	fclose($c);
}');
	$pipes = array();
	$server = proc_open(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($folder . '/server.php'), array(array('pipe', 'r'), array('file', $folder . '/log', 'w'), array('file', $folder . '/log', 'a')), $pipes);

	for ($i = 0; ($i < 50) && !@filesize($folder . '/port'); $i++) {
		usleep(100000);
		clearstatcache();
	}

	$url = 'http://' . file_get_contents($folder . '/port') . '/';
	$no_proxy = getenv('no_proxy');
	putenv('no_proxy=127.0.0.1');
	$asked = array();

	foreach (array(true, false) as $yes) {
		$sink = fopen($folder . '/body', 'w+b');
		$answers[] = pg_curl_run('GET', $url, array('allow_http' => true, 'timeout' => 10, 'sink' => $sink, 'cap' => 100, 'accept' => function ($status, $headers) use ($yes, &$asked) {
			$asked[] = array($status, pg_vendor_update_part_read($headers)['validator']);

			return $yes;
		}));
		rewind($sink);
		$bodies[] = stream_get_contents($sink);
		fclose($sink);
	}

	putenv(($no_proxy === false) ? 'no_proxy' : 'no_proxy=' . $no_proxy);
	proc_terminate($server);
	proc_close($server);
	array_map('unlink', glob($folder . '/*'));
	rmdir($folder);

	pg_assert_same(array(array(206, '"yes"'), array(206, '"yes"')), $asked, $answers[0]['error']);
	pg_assert_same(array('abcdef', ''), $bodies);
	pg_assert_same(array(6, false, 206), array($answers[0]['received'], $answers[0]['declined'], $answers[0]['answer_status']));
	pg_assert_same(array(0, true, 206), array($answers[1]['received'], $answers[1]['declined'], $answers[1]['answer_status']));
}

// functions.php does not load the download: only the panel action does.
function test_update_parts_are_loaded_by_the_action_alone()
{
	pg_assert_false(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'update_download'));
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/update_download.php');", file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/software.php'));
}
