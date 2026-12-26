<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which open PRs a job or a PR would meet: before a job starts, before a PR
 * is labelled and before a merge train is built. Drafts count.
 *
 * Usage:  php tools/overlap.php --files=<path,path> [--issue=<n>] [--step="[plan:x] AB1"]
 *         php tools/overlap.php --pr=<n>
 *         php tools/overlap.php --all
 *
 *   --files  the open PRs that change these files, or files in these folders
 *   --issue  the open PRs whose title or body names the issue
 *   --step   the open PRs whose title claims the plan step
 *   --pr     the PR against every other open one: a function both touch the
 *            signature of, or one does while the other adds or changes a call
 *            of it; the same issue or plan step; the same files
 *   --all    every pair of open PRs that meets in a function, nothing else
 *
 * Exit:   0 nothing met; 2 something to look at; 1 git or gh failed, a wrong
 *         option, or nothing met but a PR could not be read.
 *
 * GitHub is asked for the list of open PRs alone (one call a hundred PRs);
 * the changes are read through git, against the merge base with
 * development. A PR of a merge train is left out: it holds the others'
 * commits. git reads a copy of the repository's history under the system's
 * temp folder, made on the first run: this clone is not touched, and may be
 * a shallow one, which knows no merge base of an older PR.
 *
 * Not seen: a function that means something else under the same signature, a
 * call by a name in a string, JavaScript. Of `$x->name()` only the name is
 * known, not the class.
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

// Both return before their own command line when another script loads them.
require_once(__DIR__ . '/free_work.php');
require_once(__DIR__ . '/merge_train.php');

// The base branch in the copy of the history.
define('OVERLAP_BASE', 'refs/heads/development');
// The object id git prints for the missing side of an added or deleted file.
define('OVERLAP_NO_BLOB', '0000000000000000000000000000000000000000');
// Object ids in one git command: a Windows command line holds 32,767 characters.
define('OVERLAP_IDS', 500);
// The longest call or signature printed, in characters.
define('OVERLAP_TEXT', 160);

// ---- Reading PHP ----

// The source's tokens without whitespace, comments, attributes and text
// outside PHP, each as array(id or 0, text). A name with a namespace is one
// token, as PHP 8 reads it; PHP 7 gives its parts.
function overlap_tokens($source)
{
	$skip = array(T_WHITESPACE => true, T_COMMENT => true, T_DOC_COMMENT => true, T_INLINE_HTML => true, T_OPEN_TAG => true, T_CLOSE_TAG => true);
	$name = array(T_STRING => true, T_NAMESPACE => true, T_NS_SEPARATOR => true);
	$tokens = array();
	$attribute = 0;
	// Whether the token before was part of a name that may go on.
	$joins = false;

	foreach (token_get_all((string) $source) as $token) {
		list($id, $text) = is_array($token) ? $token : array(0, $token);

		if (($text === '#[') && ($id !== 0) && !isset($skip[$id])) {
			$attribute++;
		} elseif ($attribute) {
			$attribute += (($id === 0) && ($text === '[')) ? 1 : ((($id === 0) && ($text === ']')) ? -1 : 0);
		} elseif (isset($skip[$id])) {
			$joins = false;
		} else {
			$last = count($tokens) - 1;

			if ($joins && isset($name[$id]) && (($id === T_NS_SEPARATOR) || (substr($tokens[$last][1], -1) === '\\'))) {
				$tokens[$last] = array(T_STRING, $tokens[$last][1] . $text);
			} else {
				$tokens[] = array($id, $text);
			}

			$joins = isset($name[$id]);
		}
	}

	return $tokens;
}

// The place of the bracket that closes the one at $open, or -1.
function overlap_closing(array $tokens, $open)
{
	$depth = 0;

	for ($at = $open, $count = count($tokens); $at < $count; $at++) {
		list($id, $text) = $tokens[$at];

		// "{$" and "${" in a string open a bracket that a plain "}" closes; a
		// bracket among a string's own words is none.
		if (($id === T_CURLY_OPEN) || ($id === T_DOLLAR_OPEN_CURLY_BRACES)) {
			$depth++;
		} elseif ($id !== 0) {
			continue;
		} elseif (($text === '(') || ($text === '[') || ($text === '{')) {
			$depth++;
		} elseif (($text === ')') || ($text === ']') || ($text === '}')) {
			$depth--;

			if ($depth === 0) {
				return $at;
			}
		}
	}

	return -1;
}

// The tokens from $from up to and without $to as one line of code, written
// the same however the source is wrapped: no comma before a closing bracket.
function overlap_text(array $tokens, $from, $to)
{
	$text = '';

	for ($at = $from; $at < $to; $at++) {
		$next = $tokens[$at][1];

		if (($next === ',') && (($at + 1 === $to) || in_array($tokens[$at + 1][1], array(')', ']'), true))) {
			continue;
		}

		if (($next === '=') || ($next === '=>')) {
			$text = rtrim($text) . ' ' . $next . ' ';
		} elseif ($next === ',') {
			$text .= ', ';
		} else {
			// A word, a variable, "&" or "..." after a word or a bracket.
			$gap = preg_match('/[\w)\]]$/', $text) && preg_match('/^(?:[\w$\\\\&]|\.\.\.)/', $next);
			$text .= ($gap ? ' ' : '') . $next;
		}
	}

	return trim($text);
}

// Whether a token can be the name of a function or a method.
function overlap_is_name($text)
{
	return (bool) preg_match('/^[a-zA-Z_\x80-\xff][\w\x80-\xff]*$/', $text);
}

// The named functions and methods a source declares, in order, as
// array(key, signature): the key is the lower-case name, "class::name" for a
// method, with the namespace in front when there is one; the signature is the
// name, the arguments with their types and defaults, and the return type.
// Methods of a class without a name are left out: nothing outside names them.
function overlap_signatures($source)
{
	$tokens = overlap_tokens($source);
	$count = count($tokens);
	$class_ids = array(T_CLASS => true, T_INTERFACE => true, T_TRAIT => true);

	if (defined('T_ENUM')) {
		$class_ids[constant('T_ENUM')] = true;
	}

	$found = array();
	$namespace = '';
	$depth = 0;
	// The open classes, innermost last: array(name or '', depth of the body).
	$classes = array();
	$pending = null;

	for ($at = 0; $at < $count; $at++) {
		list($id, $text) = $tokens[$at];

		if (($id === T_CURLY_OPEN) || ($id === T_DOLLAR_OPEN_CURLY_BRACES) || (($id === 0) && ($text === '{'))) {
			$depth++;

			if (($pending !== null) && ($id === 0)) {
				$classes[] = array($pending, $depth);
				$pending = null;
			}
		} elseif (($text === '}') && ($id === 0)) {
			if ($classes && ($classes[count($classes) - 1][1] === $depth)) {
				array_pop($classes);
			}

			$depth--;
		} elseif ($id === T_NAMESPACE) {
			$namespace = '';

			for ($next = $at + 1; ($next < $count) && !in_array($tokens[$next][1], array(';', '{', '('), true); $next++) {
				$namespace .= $tokens[$next][1];
			}

			$namespace = strtolower($namespace);
			$at = $next - 1;
		} elseif (isset($class_ids[$id]) && (($at === 0) || ($tokens[$at - 1][0] !== T_DOUBLE_COLON))) {
			$name = isset($tokens[$at + 1]) ? $tokens[$at + 1][1] : '';
			$pending = (overlap_is_name($name) && ($at > 0 ? $tokens[$at - 1][0] !== T_NEW : true)) ? $name : '';

			// The arguments of `new class(...) {` may hold brackets of their own.
			if (($pending === '') && ($name === '(')) {
				$at = max($at, overlap_closing($tokens, $at + 1));
			}
		} elseif ($id === T_FUNCTION) {
			$open = $at + 1;
			$reference = '';

			if (isset($tokens[$open]) && ($tokens[$open][1] === '&')) {
				$reference = '&';
				$open++;
			}

			if (!isset($tokens[$open + 1]) || ($tokens[$open + 1][1] !== '(') || !overlap_is_name($tokens[$open][1])) {
				continue;
			}

			$name = $tokens[$open][1];
			$close = overlap_closing($tokens, $open + 1);

			if ($close < 0) {
				continue;
			}

			for ($end = $close + 1; ($end < $count) && !in_array($tokens[$end][1], array('{', ';'), true); $end++);

			$class = $classes ? $classes[count($classes) - 1] : null;
			$owner = (($class !== null) && ($class[1] === $depth)) ? $class[0] : null;
			$signature = $reference . $name . '(' . overlap_text($tokens, $open + 2, $close) . ')';
			$returns = overlap_text($tokens, $close + 1, $end);
			$signature .= ($returns === '') ? '' : (': ' . ltrim($returns, ': '));

			if ($owner !== '') {
				$found[] = array(
					(($namespace === '') ? '' : $namespace . '\\') . (($owner === null) ? '' : strtolower($owner) . '::') . strtolower($name),
					(($owner === null) ? '' : $owner . '::') . $signature,
				);
			}

			$at = $close;
		}
	}

	return $found;
}

// The calls in a source of the functions named in $wanted (lower-case bare
// name => anything), each as array(target, call): the target is "name" for a
// function, "class::name" for a static call or `new` (its __construct), and
// "->name" for a method of an object, self, static or parent.
function overlap_calls($source, array $wanted)
{
	$tokens = overlap_tokens($source);
	$found = array();

	for ($at = 0, $count = count($tokens) - 1; $at < $count; $at++) {
		if ($tokens[$at + 1] !== array(0, '(')) {
			continue;
		}

		$written = $tokens[$at][1];
		$cut = strrpos($written, '\\');
		$name = strtolower(($cut === false) ? $written : substr($written, $cut + 1));
		$before = ($at > 0) ? $tokens[$at - 1] : array(0, '');

		if (!overlap_is_name($name)) {
			continue;
		}

		if ($before[0] === T_NEW) {
			$target = (($name === 'static') || ($name === 'self') || ($name === 'parent')) ? '->__construct' : ($name . '::__construct');
			$bare = '__construct';
		} else {
			$bare = $name;

			// A declaration, by reference or not, is no call.
			if (($before[0] === T_FUNCTION) || (($before[1] === '&') && ($at > 1) && ($tokens[$at - 2][0] === T_FUNCTION))) {
				continue;
			}

			if (($before[1] === '->') || ($before[1] === '?->')) {
				$target = '->' . $name;
			} elseif ($before[0] === T_DOUBLE_COLON) {
				$class = ($at > 1) ? strtolower($tokens[$at - 2][1]) : '';
				$cut = strrpos($class, '\\');
				$class = ($cut === false) ? $class : substr($class, $cut + 1);
				$target = (overlap_is_name($class) && !in_array($class, array('self', 'static', 'parent'), true)) ? ($class . '::' . $name) : ('->' . $name);
			} else {
				$target = $name;
			}
		}

		if (!isset($wanted[$bare])) {
			continue;
		}

		$close = overlap_closing($tokens, $at + 1);

		if ($close > 0) {
			$found[] = array($target, (($before[0] === T_NEW) ? 'new ' : '') . $written . '(' . overlap_text($tokens, $at + 2, $close) . ')');
		}
	}

	return $found;
}

// The arguments of a signature overlap_signatures() wrote, one text each.
function overlap_arguments($signature)
{
	$tokens = overlap_tokens('<?php ' . $signature . ';');

	for ($open = 0; isset($tokens[$open]) && ($tokens[$open][1] !== '('); $open++);

	$close = isset($tokens[$open]) ? overlap_closing($tokens, $open) : -1;
	$arguments = array();
	$start = $open + 1;

	for ($at = $start; $at <= $close; $at++) {
		if (($at === $close) || ($tokens[$at][1] === ',')) {
			if ($at > $start) {
				$arguments[] = overlap_text($tokens, $start, $at);
			}

			$start = $at + 1;
		} elseif (in_array($tokens[$at][1], array('(', '[', '{'), true)) {
			$at = overlap_closing($tokens, $at);

			if ($at < 0) {
				break;
			}
		}
	}

	return $arguments;
}

// Whether every call written for $before still fits $after: the same
// arguments, then only ones that may be left out.
function overlap_old_calls_fit($before, $after)
{
	$old = overlap_arguments($before);
	$new = overlap_arguments($after);

	if (array_slice($new, 0, count($old)) !== $old) {
		return false;
	}

	foreach (array_slice($new, count($old)) as $argument) {
		if ((strpos($argument, ' = ') === false) && (strpos($argument, '...') === false)) {
			return false;
		}
	}

	return true;
}

// ---- Comparing ----

// What two lists of array(name, text) do not share, counted: array(only in
// $before, only in $after). A line moved elsewhere in the list is no change.
function overlap_difference(array $before, array $after)
{
	$left = array();

	foreach ($before as $row) {
		$left[$row[0] . "\n" . $row[1]][] = $row;
	}

	$added = array();

	foreach ($after as $row) {
		$at = $row[0] . "\n" . $row[1];

		if (empty($left[$at])) {
			$added[] = $row;
		} else {
			array_pop($left[$at]);
		}
	}

	return array($left ? array_merge(array(), ...array_values($left)) : array(), $added);
}

// Whether a file runs by itself and not in the test run: what it declares (a
// stand-in for a product function, often) meets only the same file.
function overlap_stands_alone($path)
{
	return (strpos($path, 'tests/') === 0) && !preg_match('#^tests/[^/]+_test\.php$#', $path);
}

// A PR's changed signatures, from its files' differences ($files is path =>
// array(removed, added) of overlap_difference()): key => array(kind, before,
// after, path), kind being new, gone or changed, before and after lists of
// signatures. A function moved to another file unchanged is no change.
function overlap_signature_changes(array $files)
{
	$removed = array();
	$added = array();
	$paths = array();

	foreach ($files as $path => $difference) {
		foreach (array(0, 1) as $side) {
			foreach ($difference[$side] as $row) {
				$key = (overlap_stands_alone($path) ? $path . '|' : '') . $row[0];

				if ($side === 0) {
					$removed[] = array($key, $row[1]);
				} else {
					$added[] = array($key, $row[1]);
				}

				$paths[$key] = $path;
			}
		}
	}

	list($removed, $added) = overlap_difference($removed, $added);
	$changes = array();

	foreach (array(1 => $removed, 2 => $added) as $side => $rows) {
		foreach ($rows as $row) {
			if (!isset($changes[$row[0]])) {
				$changes[$row[0]] = array('', array(), array(), $paths[$row[0]]);
			}

			$changes[$row[0]][$side][] = $row[1];
		}
	}

	foreach ($changes as $key => $change) {
		$changes[$key][0] = !$change[1] ? 'new' : (!$change[2] ? 'gone' : 'changed');
	}

	return $changes;
}

// The bare name of a key: "geo\map::read" is "read".
function overlap_bare($key)
{
	return preg_replace('/^.*(?:::|\\\\|\|)/s', '', (string) $key);
}

// Whether a call's target (overlap_calls()) can be the function of a key. Of a
// method called on an object only the name is known.
function overlap_call_reaches($target, $key)
{
	if (strpos($key, '|') !== false) {
		return false;
	}

	if (strpos($target, '->') === 0) {
		return (strpos($key, '::') !== false) && (overlap_bare($key) === substr($target, 2));
	}

	$cut = strrpos($key, '\\');

	return $target === (($cut === false) ? $key : substr($key, $cut + 1));
}

// Where two PRs meet in a function. Each side is array(changes, calls):
// overlap_signature_changes() and the added calls as array(target, call).
// Returns rows of array(key, kind, side): kind "both" (both change or remove
// its signature), "added" (both add it) or "call" ($side, 0 or 1, changes the
// signature, the other adds or changes a call of it), with the calls fourth.
function overlap_functions(array $a, array $b)
{
	$rows = array();

	foreach ($a[0] as $key => $change) {
		if (!isset($b[0][$key]) || (($change[0] === 'gone') && ($b[0][$key][0] === 'gone'))) {
			continue;
		}

		$rows[$key] = array($key, (($change[0] === 'new') && ($b[0][$key][0] === 'new')) ? 'added' : 'both', 0, array());
	}

	foreach (array(array($a, $b), array($b, $a)) as $side => $pair) {
		foreach ($pair[0][0] as $key => $change) {
			if (isset($rows[$key]) || ($change[0] === 'new')) {
				continue;
			}

			$calls = array();

			foreach ($pair[1][1] as $call) {
				if (overlap_call_reaches($call[0], $key)) {
					$calls[] = $call[1];
				}
			}

			if ($calls) {
				$rows[$key] = array($key, 'call', $side, array_values(array_unique($calls)));
			}
		}
	}

	return array_values($rows);
}

// The kind of a file most PRs touch and that is settled at the landing or in
// its turn, or '' for any other file.
function overlap_common_file($path)
{
	if (strpos($path, 'pinegrap/includes/local/') === 0) {
		return 'language files';
	}

	if (preg_match('#^pinegrap/includes/migrations/#', $path)) {
		return 'the migration files';
	}

	return (merge_train_generated($path) !== '') ? 'generated files' : '';
}

// The files of $paths that $wanted names: a path itself, or a folder of it;
// "includes/…" is looked for under pinegrap/ too.
function overlap_files_named(array $paths, array $wanted)
{
	$found = array();

	foreach ($wanted as $name) {
		$name = preg_replace('#^\./#', '', rtrim(str_replace('\\', '/', trim($name)), '/'));

		foreach (($name === '') ? array() : $paths as $path) {
			foreach (array($name, 'pinegrap/' . $name) as $candidate) {
				if (($path === $candidate) || (strpos($path, $candidate . '/') === 0)) {
					$found[$path] = $path;
				}
			}
		}
	}

	return array_values($found);
}

// ---- Issues and plan steps ----

// The issues a text works on ("Fixes #1, #2", "Closes kodpen/pinegrapcms#3",
// "Bulgu: #4", a title's "[fix] #5 —") as number => true.
function overlap_issues($title, $body)
{
	$reference = '(?:[\w.-]+/[\w.-]+)?#\d+|https?://github\.com/[\w.-]+/[\w.-]+/issues/\d+';
	$found = '';

	if (preg_match_all('~\b(?:fix(?:e[sd])?|close[sd]?|resolve[sd]?|bulgu)\b\W{0,3}((?:' . $reference . ')(?:(?:\s*(?:,|&|\band\b|\bve\b)\s*|\s+)(?:' . $reference . '))*)~iu', $title . "\n" . $body, $match)) {
		$found = implode(' ', $match[1]);
	}

	if (preg_match('/^\s*(?:\[[^\]]*\]\s*)*((?:#\d+[\s,&]*)+)/u', $title, $match)) {
		$found .= ' ' . $match[1];
	}

	preg_match_all('~(?:#|/issues/)(\d+)~', $found, $match);

	return array_fill_keys(array_map('intval', $match[1]), true);
}

// Whether a text names an issue at all: "#5" as a number of its own, or its
// address.
function overlap_names_issue($text, $issue)
{
	return (bool) preg_match('~(?:(?<![\w&])#|/issues/)' . (int) $issue . '(?!\d)~', (string) $text);
}

// The plan and the steps a title claims, "[plan:x] AB1, AB2 — topic", as
// array(plan, ids); array('', array()) for any other title.
function overlap_steps($title)
{
	if (!preg_match('/\[plan:([a-z0-9-]+?)(?:\.md)?\]\s*(.*)$/su', (string) $title, $match)) {
		return array('', array());
	}

	$named = preg_split('/\s+(?:\x{2014}|--?)\s+/u', $match[2], 2)[0];
	preg_match_all('/(?<![A-Za-z0-9.])(?:[A-Z]{1,4}\d+[a-z]?|\d+[a-z]?)(?![A-Za-z0-9])/', $named, $ids);

	return array($match[1], array_values(array_unique($ids[0])));
}

// Every PR of $titles (number => title) that holds one of the steps, as
// number => the steps' ids.
function overlap_step_holders($plan, array $ids, array $titles, array $related)
{
	$found = array();

	foreach ($ids as $id) {
		foreach ($titles as $number => $title) {
			if (free_work_holder($plan, $id, array($number => $title), $related)) {
				$found[$number][] = $id;
			}
		}
	}

	return $found;
}

// ---- Options ----

// The command line as array(files, issue, step, pr, all), or a string that
// says what is wrong with it.
function overlap_options(array $arguments)
{
	$options = array('files' => array(), 'issue' => 0, 'step' => '', 'pr' => 0, 'all' => false);

	foreach ($arguments as $argument) {
		if ($argument === '--all') {
			$options['all'] = true;
		} elseif (preg_match('/^--(issue|pr)=#?([1-9]\d*)$/', $argument, $match)) {
			$options[$match[1]] = (int) $match[2];
		} elseif (preg_match('/^--files=(.*)$/s', $argument, $match)) {
			$options['files'] = array_values(array_filter(array_map('trim', explode(',', $match[1])), 'strlen'));

			if (!$options['files']) {
				return '--files names no file';
			}
		} elseif (preg_match('/^--step=(.*)$/s', $argument, $match)) {
			$options['step'] = $match[1];

			if (!overlap_steps($match[1])[1]) {
				return '--step is written "[plan:<plan>] <step>"';
			}
		} else {
			return 'not an option: ' . $argument;
		}
	}

	$by_name = $options['files'] || $options['issue'] || $options['step'];

	if (((int) (bool) $by_name + (int) (bool) $options['pr'] + (int) $options['all']) !== 1) {
		return 'one of --files / --issue / --step, --pr or --all is needed';
	}

	return $options;
}

if (defined('PG_TEST_RUNNER') || (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__)) {
	return;
}

// ---- Command line ----

chdir(dirname(__DIR__));
ini_set('memory_limit', '1024M');
exit(overlap_main(array_slice($argv, 1)));

function overlap_fail($message)
{
	fwrite(STDERR, "overlap: $message\n");
	exit(1);
}

// The copy of the history this tool reads: every commit and tree of
// development, and the PRs' heads and files as they are asked for. The first
// run gives its folder.
function overlap_mirror($set = null)
{
	static $dir = '';

	if ($set !== null) {
		$dir = $set;
	}

	return $dir;
}

// git in that copy: its stdout lines, or null when it fails.
function overlap_git(array $args)
{
	return free_work_git(array_merge(array('-C', overlap_mirror(), '-c', 'core.quotepath=off'), $args));
}

// Makes the copy or brings its development up to date.
function overlap_open_mirror()
{
	$url = free_work_git(array('remote', 'get-url', 'origin'));

	if (!$url) {
		overlap_fail('this clone has no remote named origin');
	}

	$dir = sys_get_temp_dir() . '/pinegrap-overlap-' . substr(md5($url[0]), 0, 12) . '.git';
	overlap_mirror($dir);

	if (!is_dir($dir)) {
		// Under another name until it is whole: a second run may start now.
		$making = $dir . '.' . getmypid();

		if (free_work_history_mirror($url[0], $making, 'blob:none') === null) {
			overlap_fail('git clone of the history failed');
		}

		if (!@rename($making, $dir) && !is_dir($dir)) {
			overlap_fail("$making could not be renamed to $dir");
		}
	}

	if (free_work_history_mirror($url[0], $dir) === null) {
		// Two runs at once can meet at the branch's lock: tried once more.
		sleep(2);

		if (free_work_history_mirror($url[0], $dir) === null) {
			overlap_fail("git fetch of development failed in $dir; delete that folder if it is damaged");
		}
	}
}

// The ids of $ids the copy does not hold. Every object is listed and none
// asked for by name, which would make git fetch it by itself.
function overlap_missing(array $ids)
{
	$missing = array_fill_keys($ids, true);
	unset($missing[OVERLAP_NO_BLOB]);

	foreach ($missing ? (overlap_git(array('cat-file', '--batch-all-objects', '--batch-check=%(objectname)')) ?: array()) : array() as $id) {
		unset($missing[$id]);
	}

	return array_map('strval', array_keys($missing));
}

// Fetches the objects of $ids the copy does not hold. One git cannot have
// fails its whole fetch: commits are then asked for one by one.
function overlap_fetch(array $ids, $one_by_one)
{
	foreach (array_chunk(overlap_missing($ids), OVERLAP_IDS) as $part) {
		if ((overlap_git(array_merge(array('fetch', '-q', '--no-tags', 'origin'), $part)) === null) && $one_by_one) {
			foreach ($part as $id) {
				overlap_git(array('fetch', '-q', '--no-tags', 'origin', $id));
			}
		}
	}
}

// Reads files by id through one `git cat-file`; each content goes to
// $each(id, content) and nothing is kept. Returns id => whether it was read.
function overlap_objects(array $ids, $each)
{
	$ids = array_values(array_unique($ids));
	$answers = array_fill_keys($ids, false);

	if (!$ids) {
		return $answers;
	}

	overlap_fetch($ids, false);

	// The ids come from a file: written to a pipe, git's answers would fill
	// the other pipe before the last id is sent.
	$list = tempnam(sys_get_temp_dir(), 'pgo');
	file_put_contents($list, implode("\n", $ids) . "\n");
	$process = proc_open(free_work_git_command(array('-C', overlap_mirror(), 'cat-file', '--batch'), DIRECTORY_SEPARATOR === '\\'), array(0 => array('file', $list, 'r'), 1 => array('pipe', 'w'), 2 => STDERR), $pipes, null, null, array('bypass_shell' => true));

	if (!is_resource($process)) {
		overlap_fail('git cat-file could not be started');
	}

	while (($line = fgets($pipes[1])) !== false) {
		if (!preg_match('/^([0-9a-f]{40}) (\w+) (\d+)$/', rtrim($line), $match)) {
			continue;
		}

		$content = ($match[3] > 0) ? (string) stream_get_contents($pipes[1], (int) $match[3]) : '';
		fgetc($pipes[1]);

		if (strlen($content) === (int) $match[3]) {
			$answers[$match[1]] = true;
			$each($match[1], $content);
		}
	}

	fclose($pipes[1]);
	$code = proc_close($process);
	unlink($list);

	if ($code !== 0) {
		overlap_fail('git cat-file failed');
	}

	return $answers;
}

// The open PRs of the repository but the merge trains, by number: number,
// title, body, draft, branch, head.
function overlap_open_prs()
{
	$prs = array();

	foreach (merge_train_gh_all('pulls?state=open') as $pr) {
		if (!isset($pr['number'], $pr['head']['sha'], $pr['head']['ref'])) {
			overlap_fail('GitHub answered the list of open PRs with something else');
		}

		if (strpos($pr['head']['ref'], 'merge-train/') !== 0) {
			$prs[(int) $pr['number']] = array(
				'number' => (int) $pr['number'],
				'title' => (string) $pr['title'],
				'body' => (string) $pr['body'],
				'draft' => !empty($pr['draft']),
				'branch' => $pr['head']['ref'],
				'head' => $pr['head']['sha'],
			);
		}
	}

	// An empty answer is read as a failed one, never as "nothing meets".
	if (!$prs) {
		overlap_fail('GitHub listed no open PR');
	}

	krsort($prs);

	return $prs;
}

// The files a PR changes against its merge base with development: path =>
// array(id before, id after); null when git cannot tell.
function overlap_changed_files($head)
{
	$lines = overlap_git(array('diff', '--raw', '--no-renames', '--abbrev=40', OVERLAP_BASE . '...' . $head));

	if ($lines === null) {
		return null;
	}

	$files = array();

	foreach ($lines as $line) {
		if (preg_match('/^:\d+ \d+ ([0-9a-f]{40}) ([0-9a-f]{40}) \w+\t(.+)$/', $line, $match)) {
			$files[$match[3]] = array($match[1], $match[2]);
		}
	}

	return $files;
}

// Whether a PR's file is read for functions.
function overlap_is_php($path)
{
	return substr($path, -4) === '.php';
}

// The cached signature differences, "<id before>:<id after>" =>
// overlap_difference(), and the file they are in. The name holds a print of
// this file and of PHP's version, so another reading starts afresh.
function overlap_cache_file()
{
	return sys_get_temp_dir() . '/pinegrap-overlap-' . substr(md5(md5_file(__FILE__) . PHP_VERSION), 0, 12) . '.json';
}

// Adds to each PR 'changes' (overlap_signature_changes()) and 'calls' (the
// added calls of a function some PR changes the signature of), and sets
// 'unread' where a file could not be read.
function overlap_read_functions(array &$prs)
{
	$cache_file = overlap_cache_file();
	$cache = is_file($cache_file) ? json_decode((string) file_get_contents($cache_file), true) : null;
	$cache = is_array($cache) ? $cache : array();
	$kept = array();
	$ids = array();

	foreach ($prs as $pr) {
		foreach ($pr['files'] as $path => $pair) {
			if (overlap_is_php($path) && !isset($cache[implode(':', $pair)])) {
				$ids = array_merge($ids, array_diff($pair, array(OVERLAP_NO_BLOB)));
			}
		}
	}

	$declared = array(OVERLAP_NO_BLOB => array());
	overlap_objects($ids, function ($id, $source) use (&$declared) {
		$declared[$id] = overlap_signatures($source);
	});
	$wanted = array();
	$blobs = array();

	foreach ($prs as $number => $pr) {
		$differences = array();

		foreach ($pr['files'] as $path => $pair) {
			if (!overlap_is_php($path)) {
				continue;
			}

			$at = implode(':', $pair);

			if (!isset($cache[$at])) {
				if (!isset($declared[$pair[0]], $declared[$pair[1]])) {
					$prs[$number]['unread'] = "$path could not be read";

					continue;
				}

				$cache[$at] = overlap_difference($declared[$pair[0]], $declared[$pair[1]]);
			}

			$kept[$at] = $cache[$at];
			$differences[$path] = $cache[$at];
			$blobs[$pair[0]] = $blobs[$pair[1]] = array();
		}

		$prs[$number]['changes'] = overlap_signature_changes($differences);

		foreach ($prs[$number]['changes'] as $key => $change) {
			if ($change[0] !== 'new') {
				$wanted[overlap_bare($key)] = true;
			}
		}
	}

	unset($declared, $blobs[OVERLAP_NO_BLOB]);

	// Written beside and renamed, so a run at the same time reads a whole one.
	$text = json_encode($kept);

	if (($text !== false) && (@file_put_contents($cache_file . '.' . getmypid(), $text) !== false)) {
		@rename($cache_file . '.' . getmypid(), $cache_file);
	}

	// A constructor is called by its class's name.
	$pattern = array_map('preg_quote', array_keys($wanted));

	if (isset($wanted['__construct'])) {
		$pattern[] = 'new\s';
	}

	$pattern = '/\b(?:' . implode('|', $pattern) . ')/i';
	$read = !$wanted ? array_fill_keys(array_keys($blobs), true) : overlap_objects(array_keys($blobs), function ($id, $source) use (&$blobs, $wanted, $pattern) {
		if (preg_match($pattern, $source)) {
			$blobs[$id] = overlap_calls($source, $wanted);
		}
	});
	$blobs[OVERLAP_NO_BLOB] = array();
	$read[OVERLAP_NO_BLOB] = true;

	foreach ($prs as $number => $pr) {
		$before = array();
		$after = array();

		foreach ($pr['files'] as $path => $pair) {
			if (!overlap_is_php($path)) {
				continue;
			}

			if (empty($read[$pair[0]]) || empty($read[$pair[1]])) {
				$prs[$number]['unread'] = "$path could not be read";

				continue;
			}

			$before = array_merge($before, $blobs[$pair[0]]);
			$after = array_merge($after, $blobs[$pair[1]]);
		}

		$prs[$number]['calls'] = overlap_difference($before, $after)[1];
	}
}

// A PR on one line.
function overlap_pr_line(array $pr)
{
	return '#' . $pr['number'] . ' ' . ($pr['draft'] ? 'draft' : 'ready') . ' ' . $pr['branch'] . '  ' . free_work_cut($pr['title'], 100);
}

// The lines that tell where two PRs meet in a function.
function overlap_function_lines(array $a, array $b, array $rows)
{
	$lines = array();
	$pair = array($a, $b);

	foreach ($rows as $row) {
		list($key, $kind, $side, $calls) = $row;
		$name = overlap_bare($key);

		if ($kind === 'call') {
			$one = $pair[$side];
			$other = $pair[1 - $side];
			$change = $one['changes'][$key];
			$fits = (count($change[1]) === 1) && (count($change[2]) === 1) && overlap_old_calls_fit($change[1][0], $change[2][0]);
			$lines[] = "  $name(): #{$one['number']} " . (($change[0] === 'gone') ? 'removes it' : 'changes its signature') . ", #{$other['number']} adds or changes a call of it"
				. ($fits ? ' (an old call still fits)' : ' (AN OLD CALL MAY NOT FIT)');
			$lines[] = '    was     ' . free_work_cut(implode(' | ', $change[1]), OVERLAP_TEXT);

			if ($change[2]) {
				$lines[] = "    #{$one['number']}  " . free_work_cut(implode(' | ', $change[2]), OVERLAP_TEXT);
			}

			foreach (array_slice($calls, 0, 3) as $call) {
				$lines[] = "    #{$other['number']}  calls " . free_work_cut($call, OVERLAP_TEXT);
			}

			if (count($calls) > 3) {
				$lines[] = '            and ' . (count($calls) - 3) . ' more calls';
			}

			continue;
		}

		$lines[] = "  $name(): " . (($kind === 'added') ? 'BOTH ADD a function of this name' : 'BOTH CHANGE its signature');

		if ($kind === 'both') {
			$was = $a['changes'][$key][1] ?: $b['changes'][$key][1];
			$lines[] = '    was     ' . free_work_cut(implode(' | ', $was), OVERLAP_TEXT);
		}

		foreach ($pair as $pr) {
			$change = $pr['changes'][$key];
			$lines[] = "    #{$pr['number']}  " . ($change[2] ? free_work_cut(implode(' | ', $change[2]), OVERLAP_TEXT) : 'removes it') . '  in ' . $change[3];
		}
	}

	return $lines;
}

// The plan names there are, for the steps claimed under a related plan.
function overlap_plan_names()
{
	$names = array();

	foreach (overlap_git(array('ls-tree', '--name-only', OVERLAP_BASE, 'docs/memory/plans/')) ?: array() as $path) {
		$names[preg_replace('/-steps(-\d+)?$/', '', basename($path, '.md'))] = true;
	}

	return array_keys($names);
}

// The lines about files two sides share: the files by name, the common ones
// counted by kind.
function overlap_file_lines(array $paths)
{
	$lines = array();
	$common = array();

	foreach ($paths as $path) {
		$kind = overlap_common_file($path);

		if ($kind === '') {
			$lines[] = "    $path";
		} else {
			$common[$kind] = isset($common[$kind]) ? $common[$kind] + 1 : 1;
		}
	}

	return array($lines, $common);
}

// What a job without a PR would meet; whether anything was met.
function overlap_job(array $options, array $prs)
{
	$met = false;

	if ($options['issue']) {
		$lines = array();

		foreach ($prs as $pr) {
			if (isset(overlap_issues($pr['title'], $pr['body'])[$options['issue']])) {
				array_unshift($lines, '  works on it   ' . overlap_pr_line($pr));
			} elseif (overlap_names_issue($pr['title'] . "\n" . $pr['body'], $options['issue'])) {
				$lines[] = '  only names it ' . overlap_pr_line($pr);
			}
		}

		echo "Issue #{$options['issue']}:\n" . ($lines ? implode("\n", $lines) : '  no open PR') . "\n";
		$met = $met || $lines;
	}

	if ($options['step'] !== '') {
		list($plan, $ids) = overlap_steps($options['step']);
		$holders = overlap_step_holders($plan, $ids, array_column($prs, 'title', 'number'), free_work_related($plan, overlap_plan_names()));
		echo "Plan step [plan:$plan] " . implode(', ', $ids) . ":\n";

		foreach ($holders as $number => $held) {
			echo '  ' . overlap_pr_line($prs[$number]) . "\n";
		}

		echo $holders ? '' : "  no open PR\n";
		$met = $met || $holders;
	}

	if ($options['files']) {
		$known = overlap_git(array('ls-tree', '-r', '--name-only', OVERLAP_BASE));

		if (!$known) {
			overlap_fail('git ls-tree ' . OVERLAP_BASE . ' failed');
		}

		foreach ($prs as $pr) {
			$known = array_merge($known, array_keys($pr['files']));
		}

		$known = array_values(array_unique($known));
		echo "Files:\n";
		$any = false;

		foreach ($prs as $pr) {
			$shared = overlap_files_named(array_keys($pr['files']), $options['files']);

			if ($shared) {
				echo '  ' . overlap_pr_line($pr) . "\n    " . implode("\n    ", $shared) . "\n";
				$any = true;
			}
		}

		echo $any ? '' : "  no open PR changes them\n";

		foreach ($options['files'] as $name) {
			if (!overlap_files_named($known, array($name))) {
				echo "  $name: not on development and in no open PR; a new file, or misspelt\n";
				$any = true;
			}
		}

		$met = $met || $any;
	}

	return $met;
}

// What one PR meets; whether anything was met.
function overlap_one(array $one, array $prs)
{
	unset($prs[$one['number']]);
	$functions = array();
	$same = array();
	$files = array();
	$common = array();
	$issues = overlap_issues($one['title'], $one['body']);
	list($plan, $ids) = overlap_steps($one['title']);
	$steps = ($plan === '') ? array() : overlap_step_holders($plan, $ids, array_column($prs, 'title', 'number'), free_work_related($plan, overlap_plan_names()));

	foreach ($prs as $number => $pr) {
		$rows = overlap_functions(array($one['changes'], $one['calls']), array($pr['changes'], $pr['calls']));

		if ($rows) {
			$functions = array_merge($functions, array(overlap_pr_line($pr)), overlap_function_lines($one, $pr, $rows));
		}

		$reasons = array();

		foreach (array_keys(array_intersect_key($issues, overlap_issues($pr['title'], $pr['body']))) as $issue) {
			$reasons[] = "issue #$issue";
		}

		if (isset($steps[$number])) {
			$reasons[] = "[plan:$plan] " . implode(', ', $steps[$number]);
		}

		if ($reasons) {
			$same[] = '  ' . implode('; ', $reasons) . ': ' . overlap_pr_line($pr);
		}

		list($lines, $counted) = overlap_file_lines(array_keys(array_intersect_key($one['files'], $pr['files'])));

		if ($lines) {
			$files = array_merge($files, array('  ' . overlap_pr_line($pr)), $lines);
		}

		foreach (array_keys($counted) as $kind) {
			$common[$kind] = isset($common[$kind]) ? $common[$kind] + 1 : 1;
		}
	}

	echo overlap_pr_line($one) . "\n";

	if (!$one['files']) {
		echo "It changes nothing against development: has it landed?\n";
	}

	echo $functions ? "\n!!! SAME FUNCTION: the calls in other files merge without a conflict and can be wrong\n" . implode("\n", $functions) . "\n" : "\nSame function: none\n";
	echo "\nSame issue or plan step:" . ($same ? "\n" . implode("\n", $same) : ' none') . "\n";
	echo "\nSame files:" . ($files ? "\n" . implode("\n", $files) : ' none') . "\n";
	$counts = array();

	foreach ($common as $kind => $count) {
		$counts[] = "$kind with $count";
	}

	echo $counts ? 'Shared by many and not listed: ' . implode(', ', $counts) . " PRs.\n" : '';

	return $functions || $same || $files || !$one['files'];
}

// Every pair that meets in a function; whether there is one.
function overlap_all(array $prs)
{
	$pairs = 0;
	// The pairs where both change one signature come first.
	$both = '';
	$text = '';

	foreach ($prs as $number => $pr) {
		foreach ($prs as $other_number => $other) {
			if ($other_number >= $number) {
				continue;
			}

			$rows = overlap_functions(array($other['changes'], $other['calls']), array($pr['changes'], $pr['calls']));

			if ($rows) {
				$pairs++;
				$pair = "\n" . overlap_pr_line($other) . "\n" . overlap_pr_line($pr) . "\n" . implode("\n", overlap_function_lines($other, $pr, $rows)) . "\n";

				if (array_diff(array_column($rows, 1), array('call'))) {
					$both .= $pair;
				} else {
					$text .= $pair;
				}
			}
		}
	}

	echo $pairs ? "!!! SAME FUNCTION: $pairs pairs whose calls in other files merge without a conflict and can be wrong\n$both$text" : "Same function: no pair\n";

	return $pairs > 0;
}

function overlap_main(array $arguments)
{
	$options = overlap_options($arguments);

	if (is_string($options)) {
		overlap_fail($options . "\nUsage: php tools/overlap.php --files=<path,path> [--issue=<n>] [--step=\"[plan:x] AB1\"] | --pr=<n> | --all");
	}

	$prs = overlap_open_prs();

	if ($options['pr'] && !isset($prs[$options['pr']])) {
		overlap_fail("#{$options['pr']} is not an open PR (a merge train is not compared)");
	}

	$unread = array();

	$changes = $options['files'] || $options['pr'] || $options['all'];

	// An issue is read from the list alone, a step needs the plans' names.
	if ($changes || ($options['step'] !== '')) {
		overlap_open_mirror();
	}

	if ($changes) {
		overlap_fetch(array_column($prs, 'head'), true);
		// A head git could not have is not asked about: git would try to
		// fetch it again for every question, a minute each.
		$missing = array_fill_keys(overlap_missing(array_column($prs, 'head')), true);

		foreach ($prs as $number => $pr) {
			$files = isset($missing[$pr['head']]) ? null : overlap_changed_files($pr['head']);

			if ($files === null) {
				$unread[$number] = 'its commits or its merge base could not be read';
			}

			$prs[$number]['files'] = $files ?: array();
		}
	}

	if ($options['pr'] && isset($unread[$options['pr']])) {
		overlap_fail("#{$options['pr']}: " . $unread[$options['pr']]);
	}

	if ($options['pr'] || $options['all']) {
		overlap_read_functions($prs);

		foreach ($prs as $number => $pr) {
			if (isset($pr['unread'])) {
				$unread[$number] = $pr['unread'];
			}
		}
	}

	if ($options['all']) {
		$met = overlap_all($prs);
	} elseif ($options['pr']) {
		$met = overlap_one($prs[$options['pr']], $prs);
	} else {
		$met = overlap_job($options, $prs);
	}

	echo "\nRead: " . (count($prs) - count($unread)) . ' of ' . count($prs) . " open PRs, drafts too, merge trains left out.\n";

	foreach ($unread as $number => $reason) {
		echo "NOT READ, so it may meet: #$number, $reason.\n";
	}

	return $met ? 2 : ($unread ? 1 : 0);
}
