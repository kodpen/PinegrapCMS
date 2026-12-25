<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Says what the PHP checks of a pull request read: the PHP files it changes,
 * or everything (.github/workflows/php-checks.yml,
 * docs/memory/workflow/ci-changed-files.md). The unit tests are not cut by
 * it; the syntax pass, PHPStan and PHP compatibility are. What a pull
 * request's run cannot see, a fault in a file it does not change, its merge
 * train finds: a train and a push always check everything.
 *
 * Usage:  php tools/ci_changed_files.php --branch=<head branch> --lists=<directory> [<base> <head>]
 *             The change is the one between <base> and <head>; without them
 *             the checked out commit is the pull request's merge commit, whose
 *             first parent is the base. Writes <directory>/php-changed.txt
 *             (every changed PHP file that still exists, for tools/lint.php
 *             --files=) and <directory>/php-analysed.txt (those the two
 *             analysers read, for tools/static_analysis.sh --files=), one
 *             name a line.
 *         php tools/ci_changed_files.php --analysed=<file with names>
 *             Prints the names of that list the two analysers read.
 *         php tools/ci_changed_files.php --phpstan=<file with names>
 *             Prints a PHPStan configuration that analyses these files alone.
 * Prints: name=value lines for $GITHUB_OUTPUT; the reason goes to standard
 *         error.
 *             skip=docs      every changed file is under docs/
 *             files=changed  read the lists; without it everything is checked
 *             lint=yes       php-changed.txt is not empty
 *             analyse=yes    php-analysed.txt is not empty
 * Exit:   0 when it answered; 1 when it could not (nothing is printed then,
 *         and the caller checks everything).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

// The entries of "git diff --no-renames --name-status -z" as path => status
// letter, or null when the text is not one. A renamed file is two entries:
// its old name deleted and its new one added.
function ci_changed_parse($text)
{
	if (!is_string($text) || ($text === '') || (substr($text, -1) !== "\0")) {
		return null;
	}

	$parts = explode("\0", substr($text, 0, -1));

	if (count($parts) % 2 !== 0) {
		return null;
	}

	$changes = array();

	for ($i = 0; $i < count($parts); $i += 2) {
		if (!preg_match('/^[AMTD]$/', $parts[$i]) || ($parts[$i + 1] === '')) {
			return null;
		}

		$changes[$parts[$i + 1]] = $parts[$i];
	}

	return $changes;
}

// The patterns of the files the analysers leave out, from tools/phpcs.xml;
// tests/ci_changed_files_test.php keeps tools/phpstan.neon's list the same.
// Null when the file does not hold any.
function ci_changed_analysis_excludes($ruleset)
{
	if (!preg_match_all('#<exclude-pattern>([^<]+)</exclude-pattern>#', (string) $ruleset, $match)) {
		return null;
	}

	$patterns = array();

	foreach ($match[1] as $pattern) {
		$patterns[] = '#' . str_replace('*', '.*', $pattern) . '#i';
	}

	return $patterns;
}

// Whether PHPStan and PHP compatibility read this file when they read
// everything.
function ci_changed_analysed($path, array $excludes)
{
	if (!preg_match('/\.php$/', $path)) {
		return false;
	}

	if ((strpos($path, 'pinegrap/') !== 0) && !in_array($path, array('index.php', 'download_assistant.php'), true)) {
		return false;
	}

	foreach ($excludes as $pattern) {
		if (preg_match($pattern, '/' . $path)) {
			return false;
		}
	}

	return true;
}

// What PHPStan leaves out so that of its paths only $files are analysed: the
// folders that hold none of them, and the other files beside them, relative
// to $root. Nothing that is the beginning of a kept name is given, whatever
// the rest of that name is, so a kept file is never left out; nor is a name
// that would read as a pattern, whose file is then analysed too.
function ci_changed_phpstan_excludes($root, array $files, array $paths)
{
	$excludes = array();

	while ($paths) {
		$path = array_shift($paths);
		$kept = false;

		foreach ($files as $file) {
			$kept = $kept || (strpos($file, $path) === 0);
		}

		if (!$kept && !preg_match('/[*?\[\]\\\\]/', $path)) {
			$excludes[] = $path;
		} elseif (is_dir($root . '/' . $path)) {
			foreach (array_diff(scandir($root . '/' . $path), array('.', '..')) as $name) {
				if (is_dir($root . '/' . $path . '/' . $name) || preg_match('/\.php$/', $name)) {
					$paths[] = $path . '/' . $name;
				}
			}
		}
	}

	return $excludes;
}

// The configuration that adds them to tools/phpstan.neon. The paths stay
// those of the full run on purpose: a file named on PHPStan's command line is
// searched for functions before the rest of the tree, so the copy get_file.php
// has of a function would stand for the real one in every other changed file.
function ci_changed_phpstan_config($root, array $excludes)
{
	$quote = function ($path) {
		return json_encode(str_replace('%', '%%', $path), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	};
	$text = "includes:\n\t- " . $quote($root . '/tools/phpstan.neon') . "\nparameters:\n\texcludePaths:\n\t\tanalyse:\n";

	foreach ($excludes as $path) {
		$text .= "\t\t\t- " . $quote($root . '/' . $path) . "\n";
	}

	return $text;
}

// What to check for a change (ci_changed_parse(), null for one that could
// not be read) on this head branch: array('mode' => 'all' | 'docs' |
// 'changed', 'reason', 'lint' => names, 'analyse' => names).
function ci_changed_choice($changes, $branch, $excludes)
{
	$all = function ($reason) {
		return array('mode' => 'all', 'reason' => $reason, 'lint' => array(), 'analyse' => array());
	};

	if (!is_string($branch) || ($branch === '')) {
		return $all('the head branch is not known');
	}

	if (strpos($branch, 'merge-train/') === 0) {
		return $all('a merge train');
	}

	if (!is_array($changes) || !$changes) {
		return $all('the change could not be read');
	}

	if (!is_array($excludes) || !$excludes) {
		return $all('the analysers\' file list could not be read');
	}

	$docs = true;
	$lint = array();
	$analyse = array();

	foreach ($changes as $path => $status) {
		$path = (string) $path;

		// The lists hold one name a line, and a name may not read as an option.
		if (preg_match('/[\x00-\x1f\x7f]|^[-\s]|\s$/', $path)) {
			return $all('a file name that does not fit a list');
		}

		if ((strpos($path, 'tools/') === 0) || ($path === '.github/workflows/php-checks.yml')) {
			return $all($path . ' is part of the checks');
		}

		$docs = $docs && (strpos($path, 'docs/') === 0);

		if (($status === 'D') || (strtolower(substr($path, -4)) !== '.php')) {
			continue;
		}

		$lint[] = $path;

		if (ci_changed_analysed($path, $excludes)) {
			$analyse[] = $path;
		}
	}

	if ($docs) {
		return array('mode' => 'docs', 'reason' => 'every changed file is under docs/', 'lint' => array(), 'analyse' => array());
	}

	return array(
		'mode' => 'changed',
		'reason' => count($lint) . ' changed PHP file(s), ' . count($analyse) . ' of them analysed',
		'lint' => $lint,
		'analyse' => $analyse,
	);
}

// The name=value lines of a choice; none of them means everything.
function ci_changed_output(array $choice)
{
	if ($choice['mode'] === 'docs') {
		return "skip=docs\n";
	}

	if ($choice['mode'] !== 'changed') {
		return '';
	}

	return "files=changed\n"
		. ($choice['lint'] ? "lint=yes\n" : '')
		. ($choice['analyse'] ? "analyse=yes\n" : '');
}

// The change between two commits as git prints it, or null. Without them it
// is that of the checked out merge commit; a commit with one parent is no
// pull request's checkout.
function ci_changed_diff($base, $head)
{
	if ($base === null) {
		exec('git rev-parse --verify --quiet HEAD^2 2>&1', $output, $status);

		if ($status !== 0) {
			return null;
		}

		$base = 'HEAD^1';
		$head = 'HEAD';
	}

	ob_start();
	passthru('git diff --no-renames --name-status -z ' . escapeshellarg($base) . ' ' . escapeshellarg($head) . ' --', $status);
	$text = ob_get_clean();

	return ($status === 0) ? $text : null;
}

// The test runner loads this file for the functions above.
if (defined('PG_TEST_RUNNER')) {
	return;
}

$options = array();
$commits = array();

foreach (array_slice($argv, 1) as $argument) {
	if (preg_match('/^--(branch|lists|analysed|phpstan)=(.+)$/s', $argument, $match)) {
		$options[$match[1]] = $match[2];
	} elseif (strpos($argument, '-') !== 0) {
		$commits[] = $argument;
	} else {
		fwrite(STDERR, "Unknown argument: $argument\n");
		exit(1);
	}
}

$excludes = ci_changed_analysis_excludes(@file_get_contents(__DIR__ . '/phpcs.xml'));

if (isset($options['phpstan'])) {
	$names = @file($options['phpstan'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

	if (!$names) {
		fwrite(STDERR, 'Could not read ' . $options['phpstan'] . ", or it is empty.\n");
		exit(1);
	}

	$root = str_replace('\\', '/', dirname(__DIR__));
	echo ci_changed_phpstan_config($root, ci_changed_phpstan_excludes($root, $names, array('pinegrap', 'download_assistant.php', 'index.php')));
	exit(0);
}

if (isset($options['analysed'])) {
	$names = @file($options['analysed'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

	if (!is_array($names) || ($excludes === null)) {
		fwrite(STDERR, 'Could not read ' . (is_array($names) ? 'tools/phpcs.xml' : $options['analysed']) . "\n");
		exit(1);
	}

	foreach ($names as $name) {
		if (ci_changed_analysed($name, $excludes)) {
			echo $name . "\n";
		}
	}

	exit(0);
}

if (!isset($options['branch'], $options['lists']) || !in_array(count($commits), array(0, 2), true)) {
	fwrite(STDERR, "Usage: php tools/ci_changed_files.php --branch=<head branch> --lists=<directory> [<base> <head>]\n");
	exit(1);
}

$text = ci_changed_diff(isset($commits[0]) ? $commits[0] : null, isset($commits[1]) ? $commits[1] : null);
$choice = ci_changed_choice(ci_changed_parse($text), $options['branch'], $excludes);

foreach (array('php-changed.txt' => $choice['lint'], 'php-analysed.txt' => $choice['analyse']) as $file => $names) {
	if (file_put_contents($options['lists'] . '/' . $file, $names ? implode("\n", $names) . "\n" : '') === false) {
		fwrite(STDERR, "Could not write $file\n");
		exit(1);
	}
}

$labels = array('all' => 'Everything is checked', 'docs' => 'Docs-only, the memory check alone runs', 'changed' => 'The changed files are checked');
fwrite(STDERR, $labels[$choice['mode']] . ': ' . $choice['reason'] . ".\n");
echo ci_changed_output($choice);
exit(0);
