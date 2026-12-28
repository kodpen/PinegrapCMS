<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What loading the product costs a request without OPcache, one line a file:
 * the megabytes it leaves in memory and the files it brings along. Read when
 * tests/request_memory_limit_test.php says the room under PHP's default
 * memory_limit is getting short.
 *
 * Usage:  php tools/measure_load.php [functions|workspace|api] [lines]
 *         functions  the modules functions.php loads (the default)
 *         workspace  the files of includes/workspace/bootstrap.php, on top
 *         api        the files of includes/api/bootstrap.php, on top
 *         lines      how many of the largest to print, all of them by default
 *
 * A file that grows one of PHP's own tables shows some megabytes that are not
 * its own (1 to 3, at most three such files in a run).
 *
 * The last lines are the loads that test holds to a ceiling, measured as the
 * test measures them (tools/load_peaks.php): the figure of a cut's proof.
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

if (ini_get('opcache.enable_cli') && extension_loaded('Zend OPcache')) {
	fwrite(STDERR, "OPcache runs on this command line, so the files cost nothing here: use php -d opcache.enable_cli=0\n");
	exit(2);
}

ini_set('memory_limit', '-1');

require __DIR__ . '/load_peaks.php';

define('PG_FUNCTIONS_DIR', dirname(__DIR__) . '/pinegrap');
define('ECOMMERCE', true);

$lists = array(
	'functions' => '/functions.php',
	'workspace' => '/includes/workspace/bootstrap.php',
	'api'       => '/includes/api/bootstrap.php',
);
$asked = isset($argv[1]) ? $argv[1] : 'functions';

if (!isset($lists[$asked])) {
	fwrite(STDERR, "Usage: php tools/measure_load.php [functions|workspace|api] [lines]\n");
	exit(2);
}

if ($asked !== 'functions') {
	require PG_FUNCTIONS_DIR . '/functions.php';
}

if ($asked === 'api') {
	// The gates of the API's files, as integration.php and init.php define them.
	define('PG_API_ENTRY', true);
	define('PG_INIT_LOADED', true);
}

$rows = array();
$start = memory_get_usage();
$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $lists[$asked]);

// The list's own lines, each file loaded on its own; what a file requires
// itself counts to it.
preg_match_all('/^require_once\s*\(?\s*(PG_FUNCTIONS_DIR|dirname\(__FILE__\)|__DIR__|\$pg_api_directory) \. \'([^\']+)\'/m', $source, $match);

foreach ($match[2] as $at => $file) {
	$path = (($match[1][$at] === 'PG_FUNCTIONS_DIR') ? PG_FUNCTIONS_DIR : dirname(PG_FUNCTIONS_DIR . $lists[$asked])) . $file;
	$before = memory_get_usage();
	$files = count(get_included_files());

	require_once $path;

	$rows[] = array(memory_get_usage() - $before, substr($path, strlen(PG_FUNCTIONS_DIR) + 1), count(get_included_files()) - $files);
}

$total = memory_get_usage() - $start;

usort($rows, function ($a, $b) {
	return $b[0] - $a[0];
});

foreach (array_slice($rows, 0, isset($argv[2]) ? (int) $argv[2] : null) as $row) {
	printf("%6.2f MB  %s%s\n", $row[0] / 1048576, $row[1], ($row[2] > 1) ? ' (' . $row[2] . ' files)' : '');
}

printf("%6.2f MB  %s, %d lines, PHP %s\n", $total / 1048576, ltrim($lists[$asked], '/'), count($rows), PHP_VERSION);

echo "\n";

foreach (pg_loads() as $name => $load) {
	$peak = pg_load_peak($load);

	echo is_array($peak) ? pg_load_line($name, $load, $peak) : $name . ' ended under ' . $load[1] . ': ' . substr($peak, 0, 300), "\n";
}
