<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Closes the roads out of a sandbox that tools/setup_sandbox.sh has installed,
 * so that a trial asks no outside server by mistake.
 *
 *   --write   adds lines to data/config.php, after the installer wrote it: the
 *             licence service and Pinegrap AI at a local address where nothing
 *             listens, and the same address as the proxy of every cURL call,
 *             an assistant with its own provider key included
 *   --check   connects outside through cURL, through a PHP stream and to a
 *             bare address, and names each that got an answer
 *
 * A PHP stream takes no proxy from the environment: what stops it is the
 * network of its own the script starts the site in.
 *
 * Usage:  php tools/sandbox_closed.php --write|--check
 * Exit:   0 when written, or when nothing answered; 1 otherwise.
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
 * The text of data/config.php with the lines that close the roads out. Pure.
 *
 * @param string $config the file as it is
 * @return string the same text when the lines are there already
 */
function sandbox_closed_config($config)
{
	$mark = '// Closed by tools/setup_sandbox.sh';

	if (strpos($config, $mark) !== false) {
		return $config;
	}

	$lines = <<<'PHP'
: no outside server is asked. For a local
// stand-in put its address in place of the first or the second one.
define('PG_VENDOR_API_URL', 'https://127.0.0.1:9/v1');
define('WS_AI_ENDPOINT', 'https://127.0.0.1:9/v1');
foreach (array('http_proxy', 'https_proxy', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY') as $sandbox_proxy) {
	putenv($sandbox_proxy . '=http://127.0.0.1:9');
}
foreach (array('no_proxy', 'NO_PROXY') as $sandbox_proxy) {
	putenv($sandbox_proxy . '=127.0.0.1,localhost');
}
unset($sandbox_proxy);
PHP;

	return rtrim(preg_replace('/\?>\s*\z/', '', $config)) . "\n" . $mark . $lines . "\n?>\n";
}

/**
 * What still gets out. Pure but for $tries.
 *
 * @param array $tries name => callable (): bool, true when it got an answer
 * @return array array(the line to print, the exit code)
 */
function sandbox_closed_said($tries)
{
	$open = array();

	foreach ($tries as $name => $try) {
		if (call_user_func($try)) {
			$open[] = $name;
		}
	}

	return $open
		? array('NOT CLOSED: ' . implode(', ', $open) . ' reached an outside server', 1)
		: array('closed: no outside server can be reached', 0);
}

if (defined('PG_TEST_RUNNER')) {
	return;
}

$file = dirname(__DIR__) . '/pinegrap/data/config.php';

if (($argv[1] ?? '') === '--write') {
	$config = (string) file_get_contents($file);

	// Written over the file it was read from: an empty one is no installed site.
	exit((strpos($config, 'DB_HOST') !== false) && file_put_contents($file, sandbox_closed_config($config)) ? 0 : 1);
}

if (($argv[1] ?? '') !== '--check') {
	fwrite(STDERR, "Usage: php tools/sandbox_closed.php --write|--check\n");
	exit(1);
}

require_once($file);

// The answers carry nothing of the site: a name kept for examples, and an
// address that is only connected to.
list($line, $code) = sandbox_closed_said(array(
	'cURL' => function () {
		$handle = curl_init('https://example.com/');
		curl_setopt_array($handle, array(CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5));
		curl_exec($handle);

		return (int) curl_getinfo($handle, CURLINFO_HTTP_CODE) > 0;
	},
	'a PHP stream' => function () {
		return @file_get_contents('http://example.com/', false, stream_context_create(array('http' => array('timeout' => 5, 'ignore_errors' => true)))) !== false;
	},
	'a bare address' => function () {
		return (bool) @stream_socket_client('tcp://1.1.1.1:443', $errno, $error, 5);
	},
));

echo $line . "\n";
exit($code);
