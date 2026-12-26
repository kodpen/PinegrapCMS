<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How much room a merge train leaves of the memory ceilings of an ordinary
 * request (tools/load_peaks.php) on PHP 7.1, and which of its PRs took how
 * much: --build of tools/merge_train.php runs it before it pushes, so a train
 * over a ceiling is known before CI's PHP 7.1 job says so.
 *
 * Usage:  php tools/train_memory.php [--base=<commit>]
 *             Measures HEAD against --base (where the branch left
 *             origin/development when none is named). PHP 7.1 is the one
 *             PG_PHP71=<path> names, else php7.1 on the PATH, else the php
 *             running this when it is 7.1.
 *
 * Exit:   0 every load is under its ceiling; 1 one is over, or a load or git
 *         failed; 3 not measured, as this machine has no PHP 7.1.
 *
 * The commits are read in a work tree of their own under the system's temp
 * folder, whose path is as long as the one CI checks out to: compiled code
 * holds each file's path, and a shorter one reads 1 to 2 MB less. A commit is
 * measured by its own tools/load_peaks.php, so a train that moves a ceiling
 * is held to the new one.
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

// The path tools/load_peaks.php reads its ceilings at.
define('TRAIN_MEMORY_CI_PATH', '/home/runner/work/PinegrapCMS/PinegrapCMS');
// Less room than this many MB is said to be close.
define('TRAIN_MEMORY_CLOSE', 0.5);
// A change of a load smaller than this many MB is no cost worth a line.
define('TRAIN_MEMORY_COST', 0.01);

// Whether a changed file can move a load: functions.php and what is loaded
// from includes/, and the Turkish words each load reads.
function train_memory_touches($path)
{
	return ($path === 'pinegrap/functions.php')
		|| ($path === 'pinegrap/includes/local/tr/s.json')
		|| (bool) preg_match('~^pinegrap/includes/.+\.php$~', $path);
}

// The work tree's path under $temp, filled up to $length characters; longer
// when $temp leaves no room for the name.
function train_memory_folder($temp, $id, $length)
{
	return str_pad(rtrim($temp, '/\\') . '/pg-memory-' . $id, $length, '-');
}

// The lines of the loads: array(lines, whether one is over, whether one is
// close). $loads is name => array('used' => MB, 'ceiling' => MB), $before the
// same of the base, or array().
function train_memory_lines(array $loads, array $before)
{
	$lines = array();
	$over = false;
	$close = false;

	foreach ($loads as $name => $load) {
		$left = $load['ceiling'] - $load['used'];
		$mark = '';

		if ($left < 0) {
			$over = true;
			$mark = '  OVER';
		} elseif ($left < TRAIN_MEMORY_CLOSE) {
			$close = true;
			$mark = '  close';
		}

		$grew = isset($before[$name]) ? sprintf(', the train\'s part %+.2f', $load['used'] - $before[$name]['used']) : '';
		$lines[] = sprintf('  %-30s peak %6.2f MB of %d, %5.2f left%s%s', $name, $load['used'], $load['ceiling'], $left, $grew, $mark);
	}

	return array($lines, $over, $close);
}

// One line for each step that moved a load, the largest first; $steps is
// array(label, loads after it) in the train's order, $before the base's.
function train_memory_costs(array $steps, array $before)
{
	$rows = array();

	foreach ($steps as $step) {
		$costs = array();

		foreach ($step[1] as $name => $load) {
			$cost = isset($before[$name]) ? round($load['used'] - $before[$name]['used'], 2) : 0;

			if (abs($cost) >= TRAIN_MEMORY_COST) {
				$costs[$name] = sprintf('%+.2f', $cost);
			}
		}

		if ($costs) {
			// Most files are loaded by every request: said once.
			$same = (count($costs) === count($step[1])) && (count(array_unique($costs)) === 1);
			$parts = $same ? array('every load ' . reset($costs)) : array();

			foreach ($same ? array() : $costs as $name => $cost) {
				$parts[] = $name . ' ' . $cost;
			}

			$rows[] = array((float) max(array_map('floatval', $costs)), '  ' . $step[0] . ': ' . implode('; ', $parts));
		}

		$before = $step[1];
	}

	usort($rows, function ($a, $b) {
		return ($a[0] < $b[0]) ? 1 : (($a[0] > $b[0]) ? -1 : 0);
	});

	return array_column($rows, 1);
}

// "#12" of a merge commit's "Title (#12)", else its short id and title.
function train_memory_label($sha, $subject)
{
	return preg_match('/\(#(\d+)\)$/', $subject, $match) ? '#' . $match[1] : substr($sha, 0, 10) . ' ' . $subject;
}

if (defined('PG_TEST_RUNNER')) {
	return;
}

// ---- Below here every function runs programs ----

// One program's standard output and exit code, without a shell on Windows.
function train_memory_run(array $command, &$output)
{
	$windows = (DIRECTORY_SEPARATOR === '\\');
	$quoted = array();

	foreach ($command as $part) {
		// None of the arguments here holds a quote or ends in a backslash.
		$quoted[] = $windows ? '"' . $part . '"' : escapeshellarg($part);
	}

	$process = proc_open(implode(' ', $quoted), array(1 => array('pipe', 'w'), 2 => STDERR), $pipes, null, null, array('bypass_shell' => true));

	if (!is_resource($process)) {
		$output = '';

		return -1;
	}

	$output = (string) stream_get_contents($pipes[1]);
	fclose($pipes[1]);

	return proc_close($process);
}

function train_memory_fail($message)
{
	fwrite(STDERR, "train_memory: $message\n");
	exit(1);
}

function train_memory_git(array $arguments)
{
	if (train_memory_run(array_merge(array('git'), $arguments), $output) !== 0) {
		train_memory_fail('git ' . implode(' ', $arguments) . ' failed');
	}

	return trim($output);
}

// The path of a PHP 7.1, or ''.
function train_memory_php()
{
	if (PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION === '7.1') {
		return PHP_BINARY;
	}

	$names = array();
	$named = getenv('PG_PHP71');

	if (($named !== false) && ($named !== '')) {
		$names[] = $named;
	} else {
		foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $folder) {
			foreach (array('php7.1', 'php7.1.exe', 'php71.exe') as $name) {
				$names[] = rtrim($folder, '/\\') . DIRECTORY_SEPARATOR . $name;
			}
		}
	}

	foreach ($names as $name) {
		if (is_file($name) && (train_memory_run(array($name, '-r', 'echo PHP_VERSION;'), $version) === 0) && (strpos($version, '7.1.') === 0)) {
			return $name;
		}
	}

	return '';
}

// The loads of the commit the work tree is moved to.
function train_memory_measure($php, $tree, $commit)
{
	train_memory_git(array('-C', $tree, '-c', 'core.hooksPath=/dev/null', 'checkout', '-q', '--detach', '--force', $commit));

	if (train_memory_run(array($php, __FILE__, '--measure=' . $tree), $output) !== 0) {
		train_memory_fail("the loads of $commit could not be read: " . substr($output, 0, 500));
	}

	return json_decode($output, true);
}

// --measure=<work tree>: run by PHP 7.1 itself, as the loads start the PHP
// that measures them.
function train_memory_measure_here($tree)
{
	define('PG_TEST_RUNNER', true);
	require $tree . '/tools/load_peaks.php';

	$loads = array();

	foreach (pg_loads() as $name => $load) {
		$peak = pg_load_peak($load);

		if (!is_array($peak)) {
			fwrite(STDOUT, $name . ': ' . $peak);
			exit(1);
		}

		$loads[$name] = array('used' => $peak['used'], 'ceiling' => $load[0]);
	}

	echo json_encode($loads);
	exit(0);
}

function train_memory_main($base)
{
	$php = train_memory_php();

	if ($php === '') {
		fwrite(STDOUT, "Memory on PHP 7.1: NOT MEASURED, this machine has no PHP 7.1 (PG_PHP71=<path> names one). Whether the train is under its ceilings is not known until CI's PHP 7.1 job.\n");
		exit(3);
	}

	$started = microtime(true);
	train_memory_run(array($php, '-r', 'echo PHP_MAJOR_VERSION, chr(46), PHP_MINOR_VERSION, chr(46), PHP_RELEASE_VERSION;'), $version);
	$head = train_memory_git(array('rev-parse', 'HEAD'));
	$base = train_memory_git(array('merge-base', ($base !== '') ? $base : 'origin/development', 'HEAD'));
	$tree = train_memory_folder(sys_get_temp_dir(), substr(md5($head . getmypid()), 0, 6), strlen(TRAIN_MEMORY_CI_PATH));

	register_shutdown_function(function () use ($tree) {
		if (is_dir($tree)) {
			train_memory_run(array('git', 'worktree', 'remove', '--force', $tree), $output);
		}
	});

	train_memory_git(array('-c', 'core.hooksPath=/dev/null', 'worktree', 'add', '--quiet', '--detach', $tree, $base));

	$before = train_memory_measure($php, $tree, $base);
	$steps = array();
	$after = $before;

	foreach (array_filter(explode("\n", train_memory_git(array('log', '--first-parent', '--reverse', '--format=%H %s', $base . '..' . $head)))) as $line) {
		list($sha, $subject) = explode(' ', $line, 2);
		$paths = explode("\n", train_memory_git(array('-c', 'core.quotepath=off', 'diff', '--name-only', $sha . '^1', $sha)));

		if (array_filter($paths, 'train_memory_touches')) {
			$after = train_memory_measure($php, $tree, $sha);
			$steps[] = array(train_memory_label($sha, $subject), $after);
		}
	}

	list($lines, $over, $close) = train_memory_lines($after, $before);
	$costs = train_memory_costs($steps, $before);

	fwrite(STDOUT, "Memory on PHP $version, bare loads against their ceilings:\n" . implode("\n", $lines) . "\n");
	fwrite(STDOUT, $costs ? "What moved it, the largest first:\n" . implode("\n", $costs) . "\n" : "No PR of the train moved a load.\n");

	if (strlen($tree) > strlen(TRAIN_MEMORY_CI_PATH)) {
		fwrite(STDOUT, 'Read at a path ' . (strlen($tree) - strlen(TRAIN_MEMORY_CI_PATH)) . " letters longer than CI's, so a little higher than there.\n");
	}

	if ($close) {
		fwrite(STDOUT, 'close: a load has less than ' . TRAIN_MEMORY_CLOSE . " MB left.\n");
	}

	fwrite(STDOUT, sprintf("Measured %d commits in %d seconds.\n", count($steps) + 1, round(microtime(true) - $started)));

	if ($over) {
		fwrite(STDOUT, "RED: a load is over its ceiling, and CI's PHP 7.1 job would be red. Take the PR that costs the most out of the train, or have it load its file where it is used (docs/memory/platform/request-memory-limit.md).\n");
		exit(1);
	}

	exit(0);
}

$base = '';

foreach (array_slice($argv, 1) as $argument) {
	if (strpos($argument, '--measure=') === 0) {
		train_memory_measure_here(substr($argument, 10));
	} elseif (preg_match('/^--base=(\S+)$/', $argument, $match)) {
		$base = $match[1];
	} else {
		train_memory_fail("Unknown argument: $argument\nUsage: php tools/train_memory.php [--base=<commit>]");
	}
}

train_memory_main($base);
