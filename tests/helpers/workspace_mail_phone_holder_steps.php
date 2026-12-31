<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs steps through workspace_mail_phone_holder_run.php in a process of its
 * own, for the tests of whose a WhatsApp or SMS message is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The steps run by tests/helpers/workspace_mail_phone_holder_run.php, for each
// transport; null without pdo_sqlite.
function _workspace_mail_phone_holder_run(array $steps, $transport)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');

		return null;
	}

	foreach ($steps as $index => $step) {
		$steps[$index] = is_array($step) ? array_merge(array($transport), $step) : $step;
	}

	$pipes = array();
	$process = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/workspace_mail_phone_holder_run.php') . ' 2>&1', array(array('pipe', 'r'), array('pipe', 'w')), $pipes);
	fwrite($pipes[0], json_encode($steps));
	fclose($pipes[0]);
	$said = stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	proc_close($process);
	$got = json_decode($said, true);
	pg_assert_true(is_array($got), 'the run answers: ' . $said);

	return is_array($got) ? $got : null;
}
