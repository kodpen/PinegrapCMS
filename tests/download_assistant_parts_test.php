<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the download assistant's download in parts: a software server
 * played here that gives parts, gives none, cuts the line, stands still or
 * changes the package between two parts, and what the assistant's page says
 * and asks meanwhile.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function download_assistant_parts_test_load()
{
	if (!defined('DA_FUNCTIONS_ONLY')) {
		define('DA_FUNCTIONS_ONLY', true);
	}

	require_once dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php';
}

/**
 * Steps until something else than 'next' comes, at most 40 calls.
 *
 * @param callable $server function ($call, $range, $validator): status,
 *                         headers, body and, when told, write_failed
 * @return array run, outcome, calls, bytes on disk, ranges
 */
function download_assistant_parts_test_run($server, $max = 1000000, $run = array(), $bytes = null)
{
	download_assistant_parts_test_load();

	$path = tempnam(sys_get_temp_dir(), 'pgda');
	$run += array('file' => 'x', 'action' => 'install', 'total' => 0, 'validator' => '', 'size' => 0, 'again' => 0, 'idle' => 0);
	$ranges = array();

	if ($bytes !== null) {
		file_put_contents($path, $bytes);
	}

	$fetch = function ($range, $validator, $file, $limit, $fits) use ($server, &$ranges) {
		$ranges[] = $range;
		$said = $server(count($ranges), $range, $validator);
		$answer = array('status' => $said[0], 'headers' => $said[1], 'received' => 0, 'refused' => false, 'write_failed' => false);

		if (($said[2] !== '') && (!$fits($said[0], $said[1]) || (strlen($said[2]) > $limit))) {
			$answer['refused'] = true;
		} elseif ($said[2] !== '') {
			$answer['received'] = fwrite($file, $said[2]);
		}

		return $answer;
	};

	do {
		list($run, $outcome) = da_part_step($run, $path, $max, $fetch);
	} while (($outcome === 'next') && (count($ranges) < 40));

	$bytes = file_get_contents($path);
	unlink($path);

	return array($run, $outcome, count($ranges), $bytes, $ranges);
}

/**
 * The honest server's answer: at most $step bytes of the package from the
 * range's start, and the whole of it when If-Range names another one.
 */
function download_assistant_parts_test_answer($package, $range, $validator, $step, $tag = '"a"')
{
	if (($validator !== '') && ($validator !== $tag)) {
		return array(200, "HTTP/1.1 200 OK\r\nETag: " . $tag . "\r\n\r\n", $package);
	}

	list($from, $to) = explode('-', $range);
	$body = substr($package, (int) $from, ($to === '') ? $step : 1);

	return array(206, "HTTP/1.1 206 Partial Content\r\nETag: " . $tag . "\r\nContent-Range: bytes " . $from . '-' . (strlen($package) - 1) . '/' . strlen($package) . "\r\n\r\n", $body);
}

function test_download_assistant_parts_make_the_package()
{
	$package = random_bytes(50000);
	$result = download_assistant_parts_test_run(function ($call, $range, $validator) use ($package) {
		return download_assistant_parts_test_answer($package, $range, $validator, 20000);
	});

	pg_assert_same('complete', $result[1], 'complete');
	pg_assert_true($result[3] === $package, 'the same bytes');
	pg_assert_same(array('0-0', '1-', '20001-', '40001-'), $result[4], 'one byte first, then what is missing');
	pg_assert_same(0, $result[0]['wait'], 'no wait before it is unpacked');
}

// Bytes left on disk without a run that knows them are not gone on with.
function test_download_assistant_parts_unknown_bytes_are_dropped()
{
	$package = random_bytes(30000);
	$server = function ($call, $range, $validator) use ($package) {
		return download_assistant_parts_test_answer($package, $range, $validator, 30000);
	};

	$result = download_assistant_parts_test_run($server, 1000000, array(), 'something else');
	pg_assert_true($result[3] === $package, 'begun from zero');

	$result = download_assistant_parts_test_run($server, 1000000, array('total' => 30000, 'validator' => '"a"'), substr($package, 0, 12000));
	pg_assert_same(array('12000-'), $result[4], 'a run goes on from the size on disk');
	pg_assert_true($result[3] === $package, 'and makes the package');
}

function test_download_assistant_parts_changed_package_begins_again()
{
	$old = str_repeat('o', 50000);
	$new = random_bytes(50000);

	// Same length, another ETag; once a 200 for If-Range, once a server that
	// gives the part of the new package all the same.
	foreach (array(true, false) as $honours) {
		$result = download_assistant_parts_test_run(function ($call, $range, $validator) use ($old, $new, $honours) {
			return ($call < 3)
				? download_assistant_parts_test_answer($old, $range, $validator, 20000)
				: download_assistant_parts_test_answer($new, $range, $honours ? $validator : '', 20000, '"b"');
		});

		pg_assert_same('complete', $result[1], 'complete');
		pg_assert_true($result[3] === $new, 'the new package alone');
		pg_assert_same(1, $result[0]['again'], 'begun again once');
	}

	// One that changes on every call ends in the one request.
	$result = download_assistant_parts_test_run(function ($call, $range, $validator) use ($new) {
		return download_assistant_parts_test_answer($new, $range, $validator, 20000, '"' . $call . '"');
	});
	pg_assert_same('whole', $result[1], 'not for ever');
	pg_assert_same('', $result[3], 'and nothing is left of the parts');
}

function test_download_assistant_parts_not_given()
{
	$answers = array(
		'no Range'      => array(200, "HTTP/1.1 200 OK\r\nETag: \"a\"\r\n\r\n", 'PKbody'),
		'no validator'  => array(206, "HTTP/1.1 206 Partial Content\r\nContent-Range: bytes 0-0/900\r\n\r\n", 'P'),
		'weak ETag'     => array(206, "HTTP/1.1 206 Partial Content\r\nETag: W/\"a\"\r\nContent-Range: bytes 0-0/900\r\n\r\n", 'P'),
		'no length'     => array(206, "HTTP/1.1 206 Partial Content\r\nETag: \"a\"\r\nContent-Range: bytes 0-0/*\r\n\r\n", 'P'),
		'no such file'  => array(404, "HTTP/1.1 404 Not Found\r\n\r\n", ''),
	);

	foreach ($answers as $name => $answer) {
		$result = download_assistant_parts_test_run(function () use ($answer) {
			return $answer;
		});
		pg_assert_same('whole', $result[1], $name . ': one request');
		pg_assert_same(1, $result[2], $name . ': asked once');
		pg_assert_same('', $result[3], $name . ': nothing written');
	}
}

function test_download_assistant_parts_line_in_trouble()
{
	$package = random_bytes(50000);

	// Two calls stand still, then it goes on where it was.
	$result = download_assistant_parts_test_run(function ($call, $range, $validator) use ($package) {
		return (($call === 3) || ($call === 4)) ? array(($call === 3) ? 0 : 503, '', '') : download_assistant_parts_test_answer($package, $range, $validator, 20000);
	});
	pg_assert_same('complete', $result[1], 'complete');
	pg_assert_true($result[3] === $package, 'the same bytes');

	// Three in a row end it, and what came is kept.
	$result = download_assistant_parts_test_run(function ($call, $range, $validator) use ($package) {
		return ($call > 2) ? array(0, '', '') : download_assistant_parts_test_answer($package, $range, $validator, 20000);
	});
	pg_assert_same('unreachable', $result[1], 'given up');
	pg_assert_same(5, $result[2], 'after three calls');
	pg_assert_same(substr($package, 0, 20001), $result[3], 'the part is kept');
	pg_assert_same(20001, $result[0]['size'], 'and known');

	// A server that never answers is said at once, as with the one request.
	$result = download_assistant_parts_test_run(function () {
		return array(0, '', '');
	});
	pg_assert_same('unreachable', $result[1], 'no answer');
	pg_assert_same(1, $result[2], 'asked once');
}

function test_download_assistant_parts_ceiling_and_second_page()
{
	$package = random_bytes(5000);
	$server = function ($call, $range, $validator) use ($package) {
		return download_assistant_parts_test_answer($package, $range, $validator, 5000);
	};
	$result = download_assistant_parts_test_run($server, 4999);
	pg_assert_same('too_large', $result[1], 'the ceiling is asked of the first byte');

	// Another call writes the file: this one asks for nothing.
	$path = tempnam(sys_get_temp_dir(), 'pgda');
	file_put_contents($path, 'abc');
	$file = fopen($path, 'r+b');
	flock($file, LOCK_EX);
	list($run, $outcome) = da_part_step(array('total' => 5000, 'validator' => '"a"', 'size' => 0, 'again' => 0, 'idle' => 0), $path, 9999, function () {
		throw new Exception('asked while another writes');
	});
	fclose($file);
	pg_assert_same('busy', $outcome, 'busy');
	pg_assert_same(3, $run['size'], 'what has arrived');
	pg_assert_same('abc', file_get_contents($path), 'nothing written');
	unlink($path);
}

function test_download_assistant_parts_left_packages()
{
	download_assistant_parts_test_load();

	$folder = sys_get_temp_dir() . '/pgda_' . bin2hex(random_bytes(4));
	$old = 'pinegrap_software_' . str_repeat('a', 32) . '.part';
	$new = 'pinegrap_software_' . str_repeat('b', 32) . '.part';
	mkdir($folder);

	foreach (array($old, $new, 'pinegrap_software.zip', 'x' . $old) as $name) {
		touch($folder . '/' . $name, ($name === $new) ? time() : time() - 4000);
	}

	da_remove_packages($folder, 3600);
	pg_assert_same(array('pinegrap_software.zip', $new, 'x' . $old), array_values(array_diff(scandir($folder), array('.', '..'))), 'only the one left');
	da_remove_packages($folder);
	pg_assert_same(array('pinegrap_software.zip', 'x' . $old), array_values(array_diff(scandir($folder), array('.', '..'))), 'a new run removes them all');

	array_map('unlink', glob($folder . '/*'));
	rmdir($folder);
}

function test_download_assistant_parts_page_and_order()
{
	download_assistant_parts_test_load();

	$run = array('size' => 21 * 1048576, 'total' => 66 * 1048576);
	$page = da_page('running', '', '', '', '', $run);
	pg_assert_contains('Downloaded 21 of 66 MB (31%).', $page, 'what has arrived');
	pg_assert_contains('>Continue</a>', $page, 'a link for a browser that does not go on');
	pg_assert_false(strpos($page, '<form') !== false, 'nothing to post');
	pg_assert_contains('Unpacking the software...', da_page('running', '', '', '', '', array('size' => 5, 'total' => 5)), 'whole');

	$source = (string) file_get_contents(dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php');
	$user = strpos($source, "validate_area_access(\$user, 'administrator');");
	$goes_on = strpos($source, '$goes_on = (');
	$step = strpos($source, 'list($run, $download_error) = da_part_step(');
	$verdict = strpos($source, '$package_error = da_package_verdict($package,');

	pg_assert_true(($user !== false) && ($user < $goes_on), 'the administrator is asked on every call');
	pg_assert_contains('$run && !$run[\'paused\']', $source, 'a GET goes on only with a run');
	pg_assert_true(($goes_on < $step) && ($step < $verdict), 'the package is judged once it is whole');
	pg_assert_contains("bin2hex(random_bytes(16)) . '.part'", $source, 'a name nobody can guess');
}
