<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Saves the licence key of the environment variable PINEGRAP_LICENSE_KEY, a
 * made-up one of the right shape (see tools/setup_sandbox.sh), in the sandbox that tools/setup_sandbox.sh has just
 * installed, as Site Settings > General does: normalised, in
 * config.subscription_key. A value without the shape of a licence key is not
 * saved.
 *
 * Neither the value nor a part of it is ever printed, in case it is a real
 * key after all. It is read with
 * getenv(), never taken as an argument, which the process list would show,
 * and PHP's own messages are off: a stack trace or a database error can quote
 * what it was given.
 *
 * Usage:  php tools/sandbox_license_key.php   (tools/setup_sandbox.sh runs it)
 * Exit:   0 when the key was saved, is missing or was refused for its shape;
 *         1 when it could not be saved.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Forbidden');
}

/**
 * Decides what happens to the value of the environment and says it.
 *
 * @param string|false $value getenv()'s answer
 * @param callable     $save  function ($key): bool, given the normalised key
 * @return array array(the line to print, the exit code)
 */
function sandbox_license_key_run($value, $save)
{
	if (!is_string($value) || ($value === '')) {
		return array('no licence key in the environment', 0);
	}

	$key = pg_license_key_normalize($value);

	if (!pg_license_key_valid($key)) {
		return array('PINEGRAP_LICENSE_KEY has not the shape of a licence key and was not saved', 0);
	}

	try {
		$saved = (call_user_func($save, $key) === true);
	} catch (Throwable $e) {
		$saved = false;
	}

	return $saved ? array('licence key set', 0) : array('the licence key could not be saved in the database', 1);
}

/**
 * Writes the key to the sandbox's database, the one data/config.php names.
 *
 * @param string $key normalised
 * @return bool
 */
function sandbox_license_key_save($key)
{
	if (!defined('DB_HOST') || !defined('DB_USERNAME') || !defined('DB_PASSWORD') || !defined('DB_DATABASE')) {
		return false;
	}

	mysqli_report(MYSQLI_REPORT_OFF);

	$connection = @mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE);

	if (!$connection) {
		return false;
	}

	$statement = mysqli_prepare($connection, 'UPDATE config SET subscription_key = ?');

	if (!$statement || !mysqli_stmt_bind_param($statement, 's', $key) || !mysqli_stmt_execute($statement)) {
		return false;
	}

	// An UPDATE of a table without a row succeeds too.
	$result = mysqli_query($connection, "SELECT COUNT(*) FROM config WHERE subscription_key != ''");
	$row = $result ? mysqli_fetch_row($result) : null;

	return $row && ((int) $row[0] > 0);
}

if (defined('PG_TEST_RUNNER')) {
	return;
}

ini_set('display_errors', '0');
ini_set('log_errors', '0');

require_once(dirname(__DIR__) . '/pinegrap/data/config.php');
require_once(dirname(__DIR__) . '/pinegrap/functions.php');

list($line, $code) = sandbox_license_key_run(getenv('PINEGRAP_LICENSE_KEY'), 'sandbox_license_key_save');

echo $line . "\n";
exit($code);
