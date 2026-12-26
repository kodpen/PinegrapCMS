<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Syntax-checks every PHP file in the product tree with `php -l`.
 * Vendored third-party libraries are skipped: they ship as-is and a parse
 * error there is the vendor's, not ours. With --vendored they are checked
 * too, as CI's PHP 7.1 job does: a bundled file that does not parse on the
 * oldest PHP the product supports breaks whatever loads it there (typed
 * properties in the iyzico SDK stopped its refunds on PHP 7.1-7.3).
 *
 * Usage:  php tools/lint.php [--vendored] [directory]   (default: pinegrap/)
 *         php tools/lint.php --files=<list>   checks the files named in the
 *         list, one a line from the repository root, wherever they are: what
 *         CI does on a pull request (tools/ci_changed_files.php) and
 *         tools/pre_push.sh before a push. Pinegrap's own code among them
 *         is read for what PHP 8.1 to 8.6 deprecates too, whatever version
 *         runs this (tools/deprecated_calls.php): a container's older PHP
 *         says nothing of a call that fails a test on CI
 * Exit:   0 when every file parses and calls nothing deprecated, 1 otherwise.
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

// Vendored libraries, relative to the scanned root; tools/test.php lets their
// deprecations through by the same list.
$vendored_directories = array(
	'includes/phpmailer',
	'includes/stripe',
	'includes/iyzipay-php',
	'includes/boxpacker',
	'includes/dompdf',
	'assets/lib',
);

// Generated output and an installation's own data, never checked.
$skip_directories = array(
	'data/backups',
	'data/temp',
	'data/cache',
);

$check_vendored = false;
$root = dirname(__DIR__) . '/pinegrap';
$files_list = null;

foreach (array_slice($argv, 1) as $argument) {

	if ($argument === '--vendored') {
		$check_vendored = true;
	} elseif (strpos($argument, '--files=') === 0) {
		$files_list = substr($argument, 8);
	} else {
		$root = rtrim($argument, '/\\');
	}

}

// Prints the files that did not parse, their paths shortened by $prefix.
// Returns whether there is none.
function lint_report(array $failures, $prefix)
{
	foreach ($failures as $path => $message) {
		echo 'FAIL  ' . str_replace($prefix, '', $path) . "\n";
		echo '      ' . str_replace("\n", "\n      ", $message) . "\n";
	}

	return count($failures) === 0;
}

// What php -l says about a file that does not parse, or '' for one that does.
function lint_file($path)
{
	$output = array();
	$status = 0;

	exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $output, $status);

	return ($status === 0) ? '' : (trim(implode("\n", $output)) ?: 'php -l ended with ' . $status);
}

if ($files_list !== null) {

	$names = @file($files_list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

	if (!is_array($names)) {
		fwrite(STDERR, "The list $files_list could not be read.\n");
		exit(1);
	}

	require_once(__DIR__ . '/deprecated_calls.php');

	$failures = array();
	$deprecated = array();

	foreach ($names as $name) {

		$path = dirname(__DIR__) . '/' . $name;
		$message = is_file($path) ? lint_file($path) : 'The file does not exist.';

		if ($message !== '') {
			$failures[$path] = $message;
		} elseif (deprecated_calls_is_own('/' . $name)) {
			foreach (deprecated_calls_file($name) as $use) {
				$instead = deprecated_calls_instead($use);
				$deprecated[] = $name . ':' . $use . (($instead !== '') ? "\n      Write instead: " . $instead : '');
			}
		}

	}

	$passed = lint_report($failures, dirname(__DIR__) . '/');

	foreach ($deprecated as $use) {
		echo 'DEPRECATED  ' . $use . "\n";
	}

	echo 'Checked ' . count($names) . " named file(s).\n";
	echo $passed ? "OK: every file parses.\n" : 'FAILED: ' . count($failures) . " file(s) did not parse.\n";

	if ($deprecated) {
		echo 'FAILED: ' . count($deprecated) . " call(s) a newer PHP deprecates (the version stands behind each); a test that makes one is an error on CI (docs/memory/core/deprecated-resource-free-calls.md).\n";
	}

	exit(($passed && !$deprecated) ? 0 : 1);

}

if (!$check_vendored) {
	$skip_directories = array_merge($vendored_directories, $skip_directories);
}

if (!is_dir($root)) {
	fwrite(STDERR, "Directory not found: $root\n");
	exit(1);
}

$root_real = realpath($root);

$skip_real = array();

foreach ($skip_directories as $relative) {

	$path = realpath($root_real . '/' . $relative);

	if ($path !== false) {
		$skip_real[] = $path . DIRECTORY_SEPARATOR;
	}

}

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator($root_real, FilesystemIterator::SKIP_DOTS),
	RecursiveIteratorIterator::LEAVES_ONLY
);

$checked = 0;
$skipped = 0;
$failures = array();

foreach ($iterator as $file) {

	if (strtolower($file->getExtension()) !== 'php') {
		continue;
	}

	$path = $file->getPathname();

	$in_skipped_directory = false;

	foreach ($skip_real as $prefix) {

		if (strpos($path, $prefix) === 0) {
			$in_skipped_directory = true;
			break;
		}

	}

	if ($in_skipped_directory) {
		$skipped++;
		continue;
	}

	$checked++;

	$message = lint_file($path);

	if ($message !== '') {
		$failures[$path] = $message;
	}

}

$relative_root = $root_real . DIRECTORY_SEPARATOR;

lint_report($failures, $relative_root);

echo "\n";
echo 'Checked ' . $checked . ' file(s), skipped ' . $skipped . ' in ' . ($check_vendored ? 'data/' : 'vendored libraries and data/') . '.' . "\n";

if (count($failures) > 0) {
	echo 'FAILED: ' . count($failures) . ' file(s) did not parse.' . "\n";
	exit(1);
}

echo "OK: every file parses.\n";
exit(0);
