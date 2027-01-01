<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether the web server follows the rules of the web root
 * (includes/fn/server_rules_ask.php): what each answer means, the three
 * results, the one redirect that is followed, the files that come and go and
 * the row of System Status.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/server_rules_ask.php');

function server_rules_ask_test_answer($status, $body = '', $headers = '', $errno = 0)
{
	return array('status' => $status, 'body' => $body, 'headers' => $headers, 'errno' => $errno);
}

function server_rules_ask_test_read($private, $leftovers, $server = 'apache', $open = null)
{
	$answers = array('open' => ($open === null) ? server_rules_ask_test_answer(200, "licence\n") : $open);

	foreach (array('private' => $private, 'leftovers' => $leftovers) as $key => $answer) {
		if ($answer !== null) {
			$answers[$key] = is_int($answer) ? server_rules_ask_test_answer($answer, ($answer === 200) ? PG_SERVER_RULES_ASK_TEXT : 'page') : $answer;
		}
	}

	$read = pg_server_rules_ask_read($answers, $server, "licence\n");

	return $read['state'] . ' ' . $read['reason'] . ' ' . $read['place'];
}

function test_server_rules_ask_three_results()
{
	pg_assert_same('run  ', server_rules_ask_test_read(403, 403));
	pg_assert_same('not  ', server_rules_ask_test_read(200, 200));
	pg_assert_same('not  ', server_rules_ask_test_read(403, 200), 'one file that came is enough');
	pg_assert_same('not  ', server_rules_ask_test_read(200, null), 'also when the other could not be asked');
	pg_assert_same('unknown unwritable ', server_rules_ask_test_read(403, null), 'the web root cannot be written to');
	pg_assert_same('unknown other 404', server_rules_ask_test_read(403, 404));
	pg_assert_same('unknown silent ', server_rules_ask_test_read(403, 0));
	pg_assert_same('unknown other 200', server_rules_ask_test_read(403, server_rules_ask_test_answer(200, '<html>Are you a person?')), 'a page in the file\'s place');
}

// IIS refuses an extension with a 404 of its own; elsewhere that is another folder.
function test_server_rules_ask_iis_refuses_an_extension_with_404()
{
	pg_assert_same('run  ', server_rules_ask_test_read(403, 404, 'iis'));
	pg_assert_same('unknown other 404', server_rules_ask_test_read(404, 404, 'iis'));
}

// A 403 counts only when the file anybody may have came.
function test_server_rules_ask_something_in_front_is_no_answer()
{
	$said = array(
		'unknown other 403'         => server_rules_ask_test_answer(403, 'challenge'),
		'unknown other 404'         => server_rules_ask_test_answer(404, 'page'),
		'unknown other 503'         => server_rules_ask_test_answer(503, 'busy'),
		'unknown other 200'         => server_rules_ask_test_answer(200, 'another site'),
		'unknown password '         => server_rules_ask_test_answer(401, ''),
		'unknown silent '           => server_rules_ask_test_answer(0, '', '', 28),
		'unknown certificate '      => server_rules_ask_test_answer(0, '', '', 60),
		'unknown redirect https://www.example.com' => server_rules_ask_test_answer(301, '', "HTTP/1.1 301 Moved\r\nLocation: https://www.example.com/x\r\n"),
	);

	foreach ($said as $wanted => $open) {
		pg_assert_same($wanted, server_rules_ask_test_read(403, 403, 'apache', $open));
	}
}

function test_server_rules_ask_follows_https_of_the_same_host_alone()
{
	$ask = function ($location, $base = 'http://example.com') {
		return pg_server_rules_ask_https($base, '/shop/a.txt', $location);
	};

	pg_assert_same('https://example.com', $ask('https://example.com/shop/a.txt?asked=1'));
	pg_assert_same('https://Example.com', $ask('https://Example.com:443/shop/a.txt'));
	pg_assert_same('', $ask('https://www.example.com/shop/a.txt'), 'www is another host');
	pg_assert_same('', $ask('https://example.com/login'), 'another page');
	pg_assert_same('', $ask('https://example.com:8443/shop/a.txt'), 'another port');
	pg_assert_same('', $ask('http://example.com/shop/a.txt'));
	pg_assert_same('', $ask('/shop/a.txt'));
	pg_assert_same('', $ask(''));
	pg_assert_same('', $ask('https://example.com/shop/a.txt', 'https://example.com'), 'https already');
}

function test_server_rules_ask_files_come_and_go()
{
	$folder = sys_get_temp_dir() . '/pg_rules_ask_' . uniqid();
	$ours = $folder . '/sub/a.sql';
	$theirs = $folder . '/b.sql';

	pg_assert_true(pg_server_rules_ask_make($ours));
	pg_assert_same(PG_SERVER_RULES_ASK_TEXT, file_get_contents($ours));
	pg_assert_true(pg_server_rules_ask_make($ours), 'one left by a question that was killed');

	file_put_contents($theirs, 'a dump');
	pg_assert_false(pg_server_rules_ask_make($theirs), 'a file of the site is not asked for');
	pg_server_rules_ask_clear(array($ours, $theirs, $folder . '/none'));
	pg_assert_false(is_file($ours));
	pg_assert_same('a dump', file_get_contents($theirs), 'nor removed');

	unlink($theirs);
	rmdir($folder . '/sub');
	rmdir($folder);
}

function test_server_rules_ask_due()
{
	pg_assert_true(pg_server_rules_ask_due(null, 1000));
	pg_assert_false(pg_server_rules_ask_due(array('state' => 'run', 'time' => 500), 1000));
	pg_assert_true(pg_server_rules_ask_due(array('state' => 'run', 'time' => 400), 1000));
	pg_assert_false(pg_server_rules_ask_due(array('state' => 'unknown', 'time' => 900), 1000));
	pg_assert_true(pg_server_rules_ask_due(array('state' => 'not', 'time' => 980), 1000), 'the server may have been restarted');
	pg_assert_false(pg_server_rules_ask_due(array('state' => 'not', 'time' => 995), 1000), 'the card drawn by the answer does not ask again');
}

function server_rules_ask_test_row($server, $missing, $state, $reason = '')
{
	$scan = array('server' => $server, 'exists' => true, 'valid' => true, 'stale_path' => false, 'missing' => array());

	foreach ($missing as $level) {
		$scan['missing'][] = array('label' => 'Router rule', 'level' => $level);
	}

	$asked = ($state === '') ? null : array('state' => $state, 'reason' => $reason, 'place' => '', 'private' => 'refused', 'leftovers' => 'unknown', 'time' => 1);

	return pg_server_rules_row($scan, $asked);
}

// Green asks for the file and for the answer; without an answer it is grey.
function test_server_rules_row_colours()
{
	$colours = array(
		array('fg-success', 'apache', array(), 'run'),
		array('fg-danger', 'apache', array(), 'not'),
		array('fg-secondary', 'apache', array(), 'unknown'),
		array('fg-secondary', 'apache', array(), ''),
		array('fg-warning', 'apache', array('recommended'), 'run'),
		array('fg-danger', 'apache', array('recommended'), 'not'),
		array('fg-danger', 'apache', array('required'), 'run'),
		array('fg-success', 'nginx', array('recommended'), 'run'),
		array('fg-danger', 'nginx', array(), 'not'),
		array('fg-secondary', 'nginx', array(), 'unknown'),
	);

	foreach ($colours as $case) {
		$row = server_rules_ask_test_row($case[1], $case[2], $case[3], 'silent');
		pg_assert_same($case[0], $row['color'], implode(' ', array($case[1], implode(',', $case[2]), $case[3])));
	}
}

// The sentence to restart is OpenLiteSpeed's own, and there it stands on the
// installer's last screen until the server says that the rules run.
function test_server_rules_restart_is_openlitespeeds_sentence()
{
	$server = $_SERVER;
	$asked = function ($state) {
		return array('state' => $state, 'reason' => 'silent', 'place' => '', 'private' => 'unknown', 'leftovers' => 'unknown', 'time' => 1);
	};

	try {
		$_SERVER['SERVER_SOFTWARE'] = 'Apache/2.4.58';
		unset($_SERVER['LSWS_EDITION']);
		$apache = pg_server_rules_ask_remedy('apache');
		pg_assert_same('', pg_server_rules_install_notice($asked('unknown'), 'http://example.com'));
		pg_assert_contains($apache, pg_server_rules_install_notice($asked('not'), 'http://example.com'));

		$_SERVER['SERVER_SOFTWARE'] = 'LiteSpeed';
		$_SERVER['LSWS_EDITION'] = 'Openlitespeed 1.9.6';
		$restart = pg_server_rules_ask_remedy('apache');
		pg_assert_true($restart !== $apache);
		pg_assert_contains($restart, pg_server_rules_install_notice($asked('unknown'), 'http://example.com'));
		pg_assert_contains($restart, pg_server_rules_install_notice($asked('not'), 'http://example.com'));
		pg_assert_same('', pg_server_rules_install_notice($asked('run'), 'http://example.com'));
	} finally {
		$_SERVER = $server;
	}
}
