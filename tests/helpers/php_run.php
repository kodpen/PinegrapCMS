<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a piece of PHP in a process of its own, for a test that puts a faked
 * outgoing call or database in place of a function the runner has already
 * loaded. Not a test file: a test requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * @param string $script PHP without the opening tag; it echoes one JSON
 *                       value. $pg_dir holds the path of pinegrap/.
 * @return mixed the decoded value, null when PHP cannot be started again,
 *               array('error' => output) when it printed no JSON
 */
function pg_test_php_run($script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgrun');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "<?php\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script . "\n");

	$lines = array();
	$code = 1;
	// A script that measures its memory compiles for itself: files kept
	// compiled by the run (tools/test.php) would change the figure.
	$own = (strpos($script, 'memory_get_') !== false) ? ' -d opcache.enable_cli=0' : '';
	@exec(escapeshellarg(PHP_BINARY) . $own . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code !== 0) || ($result === null)) ? array('error' => implode("\n", $lines)) : $result;
}
