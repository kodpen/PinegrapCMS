<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Guards on what a branch carries, run by CI on every pull request to
 * development (.github/workflows/php-checks.yml) and by tools/pre_push.sh
 * before a push:
 * - no commit on the branch carries a Co-Authored-By: or Claude-Session:
 *   trailer;
 * - every commit's author is Erdal Güral <erdaltyy@gmail.com>, and so is its
 *   committer, or GitHub <noreply@github.com>: GitHub writes that committer
 *   on the commits it makes for the signed-in account (a merge from the web
 *   UI or "Update branch", the web editor, the contents API), whose author is
 *   then that account's identity and is judged as any other;
 * - the branch does not change pinegrap/changelog.txt, which only the merging
 *   session writes;
 * - the branch does not change pinegrap/data/config.php in any way: its
 *   tracked content is <?php ?>, and a site's or sandbox's connection details
 *   and encryption key must never reach the repository;
 * - the branch does not change the memory lists tools/memory_index.php
 *   generates (docs/memory/README.md, each folder's README.md and INDEX.md,
 *   workflow/DECISIONS.md, core/fn-modules.md): the landing writes them
 *   (tools/merge_train.php), so two branches never conflict on them. A
 *   folder README's hand-written key rules, between its two marker lines,
 *   may change;
 * - the branch does not change a bundle tools/build_js.php or
 *   tools/build_css.php writes (the .min.js and .min.css files of
 *   pg_js_bundles() and pg_css_bundles()): the landing builds them, so two
 *   branches never conflict on them;
 * - the branch does not delete, or rename away, a PHP file of the integrity
 *   scope (directly in pinegrap/ or under pinegrap/includes/) unless its old
 *   place joins the Cleanup tool's list (pg_clean_up_file_list()): the
 *   update deletes nothing, so the file stays on upgraded sites, and the
 *   Security Scan tells such a file from a planted one by that list;
 * - more than PG_CHECK_PR_SIZE_LIMIT product lines (changed lines under
 *   pinegrap/, minified bundles and language files not counted) prints a
 *   warning, never a failure;
 * - a branch that makes a file of check_pr_no_growth_files() longer by more
 *   than PG_CHECK_PR_GROWTH_LIMIT lines (added minus deleted) prints a
 *   warning, never a failure: those files take no new feature, which lives
 *   in a file of its own and joins them by one line; a fix stays where its
 *   fault is and the PR body says why the file grew
 *   (docs/memory/workflow/large-file-growth-check.md);
 * - when the environment carries the pull request's body (PG_PR_BODY, set
 *   by .github/workflows/screen-check.yml only), a branch that adds markup
 *   under pinegrap/ (language files, built bundles and assets/lib/ not
 *   counted) has a "## Screen check" section that is neither empty nor a
 *   bare "none"; a branch that adds no markup is not asked. Without the
 *   variable (a push, tools/pre_push.sh, php-checks.yml) a branch that adds
 *   markup gets one note naming the need, never a failure. The body is never
 *   printed.
 * - no commit message of the branch, and no pull request body (PG_PR_BODY,
 *   --screen-only), holds an @ word outside a code span or a fenced block:
 *   the repository is public and GitHub mentions the account of that name
 *   (docs/memory/workflow/pr-text-at-words.md). An e-mail address (a letter
 *   or digit before the @) and an @ followed by a space are no mention.
 *   --text=<file> checks any text (a PR body, an issue, a comment) the same
 *   way before it is sent, without a branch.
 * A merge train (merge-train/*), development and main skip the author,
 * changelog, memory list, bundle, retired file, size, growth, @ word and
 * screen checks: they carry the commits of other branches,
 * Dependabot's among them; --identity-exempt does the same for a pull
 * request Dependabot opened. The trailer and config.php checks apply to every
 * branch.
 *
 * Usage:  php tools/check_pr.php <base> <head> [--branch=<name>]
 *             [--identity-exempt] [--screen-only]
 *         php tools/check_pr.php --text=<file>   (- reads standard input)
 *         The branch's commits are those in <head> that <base> does not
 *         reach; its changes are those since their merge base.
 *         --screen-only runs the screen check alone.
 * Exit:   0 when no check failed (a size or growth warning included); 1 otherwise.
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

define('PG_CHECK_PR_IDENTITY', 'Erdal Güral <erdaltyy@gmail.com>');
define('PG_CHECK_PR_GITHUB', 'GitHub <noreply@github.com>');
define('PG_CHECK_PR_SIZE_LIMIT', 1000);
define('PG_CHECK_PR_GROWTH_LIMIT', 50);

// The @ words of a text that GitHub would read as mentions, each once, in
// the order they first appear: an @ followed by a letter, outside a fenced
// block, a code span and an HTML comment. An @ after a letter, a digit or an
// underscore (an e-mail address) and an @ followed by a space are none. A
// team (@org/team) or a scoped package name keeps its slash part.
function check_pr_at_words($text)
{
	$kept = array();
	$fence = null;

	foreach (explode("\n", str_replace(array("\r\n", "\r"), "\n", (string) $text)) as $line) {
		if ($fence !== null) {
			if (preg_match('/^ {0,3}(`{3,}|~{3,})[ \t]*$/', $line, $match) && ($match[1][0] === $fence[0]) && (strlen($match[1]) >= strlen($fence))) {
				$fence = null;
			}

			$kept[] = '';
			continue;
		}

		// A backtick fence's info string holds no backtick: "```a```" is a code span.
		if (preg_match('/^ {0,3}(`{3,}(?=[^`]*$)|~{3,})/', $line, $match)) {
			$fence = $match[1];
			$kept[] = '';
			continue;
		}

		$kept[] = $line;
	}

	$rest = (string) preg_replace('/<!--.*?(-->|$)/s', ' ', implode("\n", $kept));
	$plain = '';
	$offset = 0;

	// A run of backticks opens a code span that the next run of the same
	// length closes; a run that is never closed is plain text.
	while (preg_match('/`+/', $rest, $open, PREG_OFFSET_CAPTURE, $offset)) {
		$run = $open[0][0];
		$start = (int) $open[0][1];
		$plain .= substr($rest, $offset, $start - $offset);

		if (preg_match('/(?<!`)' . $run . '(?!`)/', $rest, $close, PREG_OFFSET_CAPTURE, $start + strlen($run))) {
			$plain .= ' ';
			$offset = (int) $close[0][1] + strlen($run);
		} else {
			$plain .= $run;
			$offset = $start + strlen($run);
		}
	}

	$plain .= substr($rest, $offset);

	// Bytes 0x80-0xFF before the @ are part of a non-ASCII letter.
	preg_match_all('#(?<![A-Za-z0-9_\x80-\xFF])@[A-Za-z][A-Za-z0-9-]*(?:/[A-Za-z0-9][A-Za-z0-9_-]*(?:\.[A-Za-z0-9_-]+)*)?#', $plain, $matches);

	return array_values(array_unique($matches[0]));
}

// The message for @ words found in a text ($where names it) with how it is
// undone ($undo), or '' when there are none.
function check_pr_at_words_problem(array $words, $where, $undo)
{
	if ($words === array()) {
		return '';
	}

	return $where . ' holds ' . implode(', ', $words) . ' outside a code span: GitHub mentions the account of that name; '
		. $undo . ', each word in backticks (`' . $words[0] . '`); php tools/check_pr.php --text=<file> checks a text before it is sent '
		. '(docs/memory/workflow/pr-text-at-words.md)';
}

// The records `git log --format=%H%x1f%an%x1f%ae%x1f%cn%x1f%ce%x1f%B%x1e`
// printed, as a list of array('id', 'author', 'committer', 'message'), each
// identity as "Name <email>".
function check_pr_parse_log($output)
{
	$commits = array();

	foreach (explode("\x1e", (string) $output) as $record) {
		$record = ltrim($record, "\r\n");

		if ($record === '') {
			continue;
		}

		$fields = explode("\x1f", $record, 6);

		if (count($fields) < 6) {
			continue;
		}

		$commits[] = array(
			'id' => $fields[0],
			'author' => $fields[1] . ' <' . $fields[2] . '>',
			'committer' => $fields[3] . ' <' . $fields[4] . '>',
			'message' => $fields[5],
		);
	}

	return $commits;
}

// Whether a branch carries the commits of other branches and so skips the
// author, changelog and size checks.
function check_pr_branch_exempt($branch)
{
	$branch = (string) $branch;

	return ($branch === 'development') || ($branch === 'main') || (strpos($branch, 'merge-train/') === 0);
}

// What is wrong with one commit, as a list of messages; the author and
// committer only when $check_identity is true.
function check_pr_commit_problems(array $commit, $check_identity)
{
	$problems = array();

	if (preg_match_all('/^[ \t]*(Co-Authored-By|Claude-Session)[ \t]*:/im', $commit['message'], $matches)) {
		foreach (array_unique(array_map('strtolower', $matches[1])) as $trailer) {
			$problems[] = 'carries a ' . (($trailer === 'claude-session') ? 'Claude-Session:' : 'Co-Authored-By:') . ' trailer';
		}
	}

	if ($check_identity) {
		if ($commit['author'] !== PG_CHECK_PR_IDENTITY) {
			$problems[] = 'author is ' . $commit['author'] . ', not ' . PG_CHECK_PR_IDENTITY;
		}

		if (($commit['committer'] !== PG_CHECK_PR_IDENTITY) && ($commit['committer'] !== PG_CHECK_PR_GITHUB)) {
			$problems[] = 'committer is ' . $commit['committer'] . ', not ' . PG_CHECK_PR_IDENTITY;
		}
	}

	return $problems;
}

// What `git diff --numstat -z --no-renames` printed, as path => changed
// lines (added plus deleted; 0 for a binary file).
function check_pr_parse_numstat($output)
{
	$files = array();

	foreach (explode("\0", (string) $output) as $record) {
		$record = ltrim($record, "\r\n");
		$fields = explode("\t", $record, 3);

		if (count($fields) < 3) {
			continue;
		}

		$files[$fields[2]] = (ctype_digit($fields[0]) ? (int) $fields[0] : 0) + (ctype_digit($fields[1]) ? (int) $fields[1] : 0);
	}

	return $files;
}

// What `git diff --numstat -z --no-renames` printed, as path => growth in
// lines (added minus deleted; 0 for a binary file).
function check_pr_parse_growth($output)
{
	$files = array();

	foreach (explode("\0", (string) $output) as $record) {
		$record = ltrim($record, "\r\n");
		$fields = explode("\t", $record, 3);

		if (count($fields) < 3) {
			continue;
		}

		$files[$fields[2]] = (ctype_digit($fields[0]) ? (int) $fields[0] : 0) - (ctype_digit($fields[1]) ? (int) $fields[1] : 0);
	}

	return $files;
}

// The very large files many pull requests hold at once, relative to the
// repository root: over 8,000 lines and held by two or more open pull
// requests at once in the census month (docs/memory/workflow/
// large-files-proposal.md). They take no new feature.
function check_pr_no_growth_files()
{
	return array(
		'pinegrap/assets/js/style_designer.src.js',
		'pinegrap/assets/css/backend.src.css',
		'pinegrap/assets/css/style_designer.css',
		'pinegrap/assets/js/workspace.js',
		'pinegrap/includes/fn/output.php',
		'pinegrap/assets/js/pg_image_editor_model.js',
	);
}

// One warning per listed file (check_pr_no_growth_files()) a change makes
// longer by more than $limit lines, given path => growth from
// check_pr_parse_growth().
function check_pr_growth_warnings(array $growth, array $listed, $limit)
{
	$warnings = array();

	foreach ($listed as $path) {
		if (isset($growth[$path]) && ($growth[$path] > $limit)) {
			$warnings[] = $path . ' grows by ' . $growth[$path] . ' lines, above ' . $limit . ': a listed large file takes no new feature; '
				. 'put the feature in a file of its own and join it by one line, or say in the PR body why the file grew '
				. '(docs/memory/workflow/large-file-growth-check.md)';
		}
	}

	return $warnings;
}

// One warning per new file below tests/ (path => content) that cuts product
// functions out of their file by a list of names and runs them: it breaks
// when another change makes one of them call a new function. The way to do
// it is tests/helpers/function_text.php.
function check_pr_copied_function_warnings(array $added)
{
	$warnings = array();

	foreach ($added as $path => $content) {
		$by_name = '/function (?:&\?)?[\'"] \. \$|\bpg_test_function_(?:source|text)\([^()\']*\$/';

		if ((substr($path, -4) === '.php') && (strpos($content, 'eval(') !== false) && preg_match($by_name, $content)) {
			$warnings[] = $path . ' copies functions out of a product file by a list of names; pg_test_functions_followed() or pg_test_functions_define() '
				. 'also brings what they call (docs/memory/workflow/unit-test-copied-functions.md)';
		}
	}

	return $warnings;
}

// What is wrong with the files a change touches (path => changed lines, from
// check_pr_parse_numstat()), as a list of messages. pinegrap/data/config.php
// fails on every branch: the diff is taken with --no-renames, so a rename to
// or from it, a deletion and a mode change all list its path.
// pinegrap/changelog.txt fails only when $exempt is false.
function check_pr_file_problems(array $files, $exempt)
{
	$problems = array();

	if (!$exempt && isset($files['pinegrap/changelog.txt'])) {
		$problems[] = 'the branch changes pinegrap/changelog.txt; name the [NEW] line or the [SCHEME] item in the PR body instead (CLAUDE.md, Working mode 7)';
	}

	if (isset($files['pinegrap/data/config.php'])) {
		$problems[] = 'the branch changes pinegrap/data/config.php, whose tracked content stays <?php ?>; restore it with git checkout origin/development -- pinegrap/data/config.php';
	}

	return $problems;
}

// Whether a path is a memory list tools/memory_index.php generates.
function check_pr_memory_list($path)
{
	$path = (string) $path;

	if (in_array($path, array('docs/memory/README.md', 'docs/memory/workflow/DECISIONS.md', 'docs/memory/core/fn-modules.md'), true)) {
		return true;
	}

	return (bool) preg_match('#^docs/memory/[^/]+/(README|INDEX)\.md$#', $path);
}

// A folder README with its key rules block emptied, so that two copies
// compare equal when only the hand-written rules differ; null for null (the
// file is absent on that side).
function check_pr_without_key_rules($content)
{
	if ($content === null) {
		return null;
	}

	return preg_replace('/(<!-- key-rules:start -->).*?(<!-- key-rules:end -->)/s', '$1$2', str_replace("\r", '', (string) $content));
}

// What is wrong with a branch's change to a generated memory list, given its
// content where the branch left development and at the branch's head (null
// when absent), or '' when nothing is.
function check_pr_memory_list_problem($path, $before, $after, $merge_base)
{
	if (check_pr_without_key_rules($before) === check_pr_without_key_rules($after)) {
		return '';
	}

	return "the branch changes $path, which the landing generates (tools/memory_index.php, run by tools/merge_train.php); "
		. 'restore it with git checkout ' . substr((string) $merge_base, 0, 12) . ' -- ' . $path
		. (preg_match('#/README\.md$#', (string) $path) ? ' and write a key rules change again by hand' : '')
		. '; php tools/memory_index.php --files checks the memory files (docs/memory/workflow/merge-train-tool.md)';
}

// What is wrong with a branch's changes to the generated bundles: one message
// per path of $files that is one of $bundles (paths relative to the
// repository root), naming the commit to restore it from.
function check_pr_bundle_problems(array $files, array $bundles, $merge_base)
{
	$problems = array();

	foreach (array_keys($files) as $path) {
		if (in_array((string) $path, $bundles, true)) {
			$problems[] = "the branch changes $path, which the landing builds (tools/build_js.php, tools/build_css.php, run by tools/merge_train.php); "
				. 'restore it with git checkout ' . substr((string) $merge_base, 0, 12) . ' -- ' . $path
				. '; build it to try the change, but do not commit it (docs/memory/core/js-bundles.md)';
		}
	}

	return $problems;
}

// The bundles of the checked-out tree, relative to the repository root, from
// the lists the build tools read. functions.php loads the modules under
// includes/fn/ without a connection, as tools/build_js.php does.
function check_pr_bundles()
{
	$software = dirname(__DIR__) . '/pinegrap';

	if (!is_file($software . '/functions.php')) {
		return array();
	}

	require_once($software . '/functions.php');
	$bundles = array();

	foreach (array('pg_js_bundles', 'pg_css_bundles') as $list) {
		if (function_exists($list)) {
			foreach (array_keys($list()) as $bundle) {
				$bundles[] = 'pinegrap/' . $bundle;
			}
		}
	}

	return $bundles;
}

// The PHP files of the integrity scope among paths relative to the
// repository root: directly in pinegrap/ or under pinegrap/includes/, as
// places relative to pinegrap/.
function check_pr_integrity_php(array $paths)
{
	$places = array();

	foreach ($paths as $path) {
		$path = (string) $path;

		if ((strpos($path, 'pinegrap/') !== 0) || (strtolower(substr($path, -4)) !== '.php')) {
			continue;
		}

		$place = substr($path, 9);

		if ((strpos($place, '/') === false) || (strpos($place, 'includes/') === 0)) {
			$places[] = $place;
		}
	}

	return $places;
}

// What is wrong with the files a branch deletes (paths relative to the
// repository root; a rename counts as a deletion of its old path), given the
// Cleanup tool's list at the branch's head: one message per PHP file of the
// integrity scope whose place is not on the list.
function check_pr_retired_problems(array $deleted, array $list)
{
	$problems = array();

	foreach (check_pr_integrity_php($deleted) as $place) {
		if (!pg_clean_up_place_listed($place, $list)) {
			$problems[] = "the branch deletes pinegrap/$place without adding '$place' to pg_clean_up_file_list() (pinegrap/includes/fn/files.php); "
				. 'the update deletes nothing, so the file stays on upgraded sites, and the Security Scan reports it as unknown until it is listed (docs/memory/waf/security-scan-file-scan.md)';
		}
	}

	return $problems;
}

// The Cleanup tool's list of the checked-out tree, or null when it cannot be
// read. functions.php loads the modules under includes/fn/ without a
// connection.
function check_pr_clean_up_list()
{
	$software = dirname(__DIR__) . '/pinegrap';

	if (!is_file($software . '/functions.php')) {
		return null;
	}

	require_once($software . '/functions.php');

	return function_exists('pg_clean_up_file_list') ? pg_clean_up_file_list() : null;
}

// The product lines of a change: changed lines in files under pinegrap/,
// minified bundles and the language files under includes/local/ not counted.
function check_pr_product_lines(array $files)
{
	$lines = 0;

	foreach ($files as $path => $changed) {
		$path = (string) $path;

		if ((strpos($path, 'pinegrap/') !== 0) || (strpos($path, 'pinegrap/includes/local/') === 0) || (substr($path, -7) === '.min.js')) {
			continue;
		}

		$lines += $changed;
	}

	return $lines;
}

// The text of a pull request body's "## Screen check" section (heading in any
// letter case, spaces around it, \r\n line ends), up to the next heading of
// level one or two or the end; null when the body has no such heading.
function check_pr_screen_section($body)
{
	$body = str_replace(array("\r\n", "\r"), "\n", (string) $body);

	if (!preg_match('/^[ \t]{0,3}##[ \t]+screen[ \t]+check[ \t]*#*[ \t]*$/im', $body, $match, PREG_OFFSET_CAPTURE)) {
		return null;
	}

	$rest = (string) substr($body, $match[0][1] + strlen($match[0][0]));

	if (preg_match('/^[ \t]{0,3}#{1,2}[ \t]/m', $rest, $next, PREG_OFFSET_CAPTURE)) {
		$rest = substr($rest, 0, $next[0][1]);
	}

	return $rest;
}

// The changed paths a screen check is asked for: under pinegrap/, language
// files (includes/local/), built bundles (.min.js, .min.css) and bundled
// libraries (assets/lib/) not counted.
function check_pr_screen_paths(array $files)
{
	$paths = array();

	foreach (array_keys($files) as $path) {
		$path = (string) $path;

		if ((strpos($path, 'pinegrap/') !== 0)
			|| (strpos($path, 'pinegrap/includes/local/') === 0)
			|| (strpos($path, 'pinegrap/assets/lib/') === 0)
			|| preg_match('/\.min\.(js|css)$/', $path)) {
			continue;
		}

		$paths[] = $path;
	}

	return $paths;
}

// The added lines that carry markup in what `git diff -U0` printed, as a list
// of array(path, line), for the paths check_pr_screen_paths() counts: every
// non-blank line of a stylesheet or HTML file, and a line of PHP or
// JavaScript with an HTML tag or a class attribute (class=, className).
function check_pr_markup_lines($diff)
{
	$lines = array();
	$path = null;
	$header = false;

	foreach (explode("\n", str_replace("\r\n", "\n", (string) $diff)) as $line) {
		if (strpos($line, 'diff --git ') === 0) {
			$header = true;
			$path = null;
			continue;
		}

		if ($header) {
			if (strpos($line, '+++ ') === 0) {
				$target = substr($line, 4);
				$path = (strpos($target, 'b/') === 0) ? substr($target, 2) : null;
			} elseif (strpos($line, '@@') === 0) {
				$header = false;
			}

			continue;
		}

		if (($path === null) || ($line === '') || ($line[0] !== '+')) {
			continue;
		}

		if (check_pr_screen_paths(array($path => 1)) === array()) {
			continue;
		}

		$added = (string) substr($line, 1);
		$extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

		if (in_array($extension, array('css', 'scss', 'less', 'html', 'htm'), true)) {
			$markup = (trim($added) !== '');
		} elseif (in_array($extension, array('php', 'js', 'inc'), true)) {
			$markup = (bool) preg_match('#</?[a-zA-Z][a-zA-Z0-9-]*(?=[\s>/]|$)|\bclass(Name)?\s*=#', $added);
		} else {
			$markup = false;
		}

		if ($markup) {
			$lines[] = array($path, $added);
		}
	}

	return $lines;
}

// What is wrong with a pull request's "Screen check" section (from
// check_pr_screen_section(), null when the body has none) for a change whose
// counted paths and markup lines are given, or '' when nothing is. Only a
// change that adds markup is asked for the section: one without can draw no
// new screen. The section's text is never part of the message.
function check_pr_screen_problem($section, array $paths, array $markup)
{
	if (($paths === array()) || ($markup === array())) {
		return '';
	}

	$rule = ' (docs/memory/workflow/screen-step-opens-screen.md)';
	$adds = 'the branch adds markup under pinegrap/ (' . count($markup) . ' line(s), first in ' . $markup[0][0] . ')';
	$write = 'write one line a screen opened on a sandbox, or "none: <why no screen changes>", then the check runs again on the edit' . $rule;

	if ($section === null) {
		return $adds . ' and the PR body has no "## Screen check" section; ' . $write;
	}

	$text = array();

	foreach (explode("\n", (string) preg_replace('/<!--.*?(-->|$)/s', '', $section)) as $line) {
		$line = trim((string) preg_replace('/^\s*(?:[-*+]|\d+[.)])(?:\s+\[[ xX]?\])?(?=\s|$)/', '', $line));

		if ($line !== '') {
			$text[] = $line;
		}
	}

	if ($text === array()) {
		return $adds . ' and the PR body\'s "## Screen check" section is empty; ' . $write;
	}

	if (preg_match('/^(none|yok)[\s.:;,\-–—]*$/iu', implode(' ', $text))) {
		return $adds . ' and "## Screen check" says "none" without a reason; '
			. 'open the screens it changes on a sandbox and name them, or write "none: <why no screen changes>"' . $rule;
	}

	return '';
}

// The note a run without the pull request's body (a push, CI's branch
// guards) prints for a branch whose markup lines are given, so the section is
// written before the pull request is ready; '' when it adds none.
function check_pr_screen_note(array $markup)
{
	if ($markup === array()) {
		return '';
	}

	return 'Screen check: this branch adds markup (' . count($markup) . ' line(s), first in ' . $markup[0][0] . '): '
		. 'the PR body needs a filled "## Screen check" before the PR is ready (docs/memory/workflow/screen-step-opens-screen.md).';
}

// One argument quoted for a Windows command line that starts a program
// without cmd.exe, as the program's C runtime splits the line back into
// arguments: in double quotes, with a double quote escaped by a backslash and
// the backslashes before it, or before the closing quote, doubled. % and !
// stay as they are: escapeshellarg() turns them and " into spaces for cmd.exe.
function check_pr_windows_arg($arg)
{
	return '"' . preg_replace_callback('/(\\\\*)("|\z)/', function ($match) {
		return $match[1] . $match[1] . (($match[2] === '"') ? '\\"' : '');
	}, (string) $arg) . '"';
}

// Runs git in the current directory and returns its stdout, or false when it
// fails (its stderr then goes to ours). On Windows git starts without cmd.exe
// (bypass_shell), which would expand the % signs of a --format, so its
// arguments are quoted for git itself; the argument list form of proc_open()
// that would do this needs PHP 7.4.
function check_pr_git(array $args)
{
	$quote = (DIRECTORY_SEPARATOR === '\\') ? 'check_pr_windows_arg' : 'escapeshellarg';
	$command = 'git ' . implode(' ', array_map($quote, $args));
	$process = proc_open($command, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, null, null, array('bypass_shell' => true));

	if (!is_resource($process)) {
		return false;
	}

	$out = (string) stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	$err = (string) stream_get_contents($pipes[2]);
	fclose($pipes[2]);

	if (proc_close($process) !== 0) {
		fwrite(STDERR, $err);

		return false;
	}

	return $out;
}

// A file's content at a commit, or null when the commit has no such file.
function check_pr_git_file($commit, $path)
{
	$listed = check_pr_git(array('ls-tree', '--name-only', $commit, '--', $path));

	if (($listed === false) || (trim($listed) === '')) {
		return null;
	}

	$content = check_pr_git(array('show', $commit . ':' . $path));

	return ($content === false) ? null : $content;
}

// The test runner loads this file for the functions above.
if (defined('PG_TEST_RUNNER')) {
	return;
}

$positional = array();
$branch = '';
$identity_exempt = false;
$screen_only = false;
$text_file = null;

foreach (array_slice($argv, 1) as $argument) {
	if (strpos($argument, '--branch=') === 0) {
		$branch = substr($argument, 9);
	} elseif ($argument === '--identity-exempt') {
		$identity_exempt = true;
	} elseif ($argument === '--screen-only') {
		$screen_only = true;
	} elseif (strpos($argument, '--text=') === 0) {
		$text_file = substr($argument, 7);
	} elseif (($argument !== '') && ($argument[0] !== '-')) {
		$positional[] = $argument;
	} else {
		fwrite(STDERR, "Unknown option: $argument\n");
		exit(1);
	}
}

// A text about to be sent (a PR body, an issue, a comment): its @ words.
if ($text_file !== null) {
	$text = ($text_file === '-') ? stream_get_contents(STDIN) : (is_file($text_file) ? file_get_contents($text_file) : false);

	if ($text === false) {
		fwrite(STDERR, "Cannot read $text_file\n");
		exit(1);
	}

	$problem = check_pr_at_words_problem(check_pr_at_words($text), 'the text', 'correct it before it is sent');

	if ($problem !== '') {
		fwrite(STDOUT, 'FAILED: ' . $problem . "\n");
		exit(1);
	}

	fwrite(STDOUT, "No @ word outside a code span.\n");
	exit(0);
}

if (count($positional) !== 2) {
	fwrite(STDERR, "Usage: php tools/check_pr.php <base> <head> [--branch=<name>] [--identity-exempt] [--screen-only]\n"
		. "       php tools/check_pr.php --text=<file>\n");
	exit(1);
}

list($base, $head) = $positional;

$annotate = (getenv('GITHUB_ACTIONS') === 'true');

// One failure line; on GitHub Actions an error annotation.
$fail = function ($message) use ($annotate) {
	fwrite(STDOUT, ($annotate ? '::error title=PR guard::' : 'FAILED: ') . $message . "\n");
};

$merge_base = check_pr_git(array('merge-base', $base, $head));

if ($merge_base === false) {
	fwrite(STDERR, "No merge base between $base and $head\n");
	exit(1);
}

$merge_base = trim($merge_base);
$exempt = check_pr_branch_exempt($branch);
$check_identity = !$exempt && !$identity_exempt;
$failed = false;

// The screen check: only where the pull request's body is in the
// environment, and never on a branch that carries other branches' commits.
$body = getenv('PG_PR_BODY');

if (($body !== false) && !$exempt && !$identity_exempt) {
	$numstat = check_pr_git(array('-c', 'core.quotePath=false', 'diff', '--numstat', '-z', '--no-renames', $merge_base, $head, '--'));
	$diff = check_pr_git(array('-c', 'core.quotePath=false', 'diff', '-U0', '--no-renames', '--no-color', '--no-ext-diff', $merge_base, $head, '--', 'pinegrap'));

	if (($numstat === false) || ($diff === false)) {
		fwrite(STDERR, "git diff $merge_base $head failed\n");
		exit(1);
	}

	$paths = check_pr_screen_paths(check_pr_parse_numstat($numstat));
	$markup = ($paths === array()) ? array() : check_pr_markup_lines($diff);
	$problem = check_pr_screen_problem(check_pr_screen_section($body), $paths, $markup);

	if ($problem !== '') {
		$fail($problem);
		$failed = true;
	}

	// Only the @ words are named, never the rest of the body.
	$problem = check_pr_at_words_problem(check_pr_at_words($body), 'the PR body', 'correct the body at once (GitHub unsubscribes the account when the mention is gone)');

	if ($problem !== '') {
		$fail($problem);
		$failed = true;
	}

	if ($screen_only) {
		if (!$failed) {
			if ($paths === array()) {
				fwrite(STDOUT, "Screen check: no file under pinegrap/ that asks for one.\n");
			} elseif ($markup === array()) {
				fwrite(STDOUT, "Screen check: the change adds no markup, no section is asked.\n");
			} else {
				fwrite(STDOUT, "Screen check: the section is filled.\n");
			}
		}

		exit($failed ? 1 : 0);
	}
} elseif ($screen_only) {
	fwrite(STDOUT, ($body === false) ? "Screen check: no PR body in the environment, skipped.\n" : "Screen check: skipped on this branch.\n");
	exit(0);
} elseif (!$exempt && !$identity_exempt) {
	// Without the body nothing is judged: a branch that adds markup is told
	// the section will be asked, so it is written before the PR is ready.
	$numstat = check_pr_git(array('-c', 'core.quotePath=false', 'diff', '--numstat', '-z', '--no-renames', $merge_base, $head, '--'));
	$diff = check_pr_git(array('-c', 'core.quotePath=false', 'diff', '-U0', '--no-renames', '--no-color', '--no-ext-diff', $merge_base, $head, '--', 'pinegrap'));

	if (($numstat !== false) && ($diff !== false) && (check_pr_screen_paths(check_pr_parse_numstat($numstat)) !== array())) {
		$note = check_pr_screen_note(check_pr_markup_lines($diff));

		if ($note !== '') {
			fwrite(STDOUT, $note . "\n");
		}
	}
}

$log = check_pr_git(array('log', '--format=%H%x1f%an%x1f%ae%x1f%cn%x1f%ce%x1f%B%x1e', $base . '..' . $head));

if ($log === false) {
	fwrite(STDERR, "git log $base..$head failed\n");
	exit(1);
}

$commits = check_pr_parse_log($log);

foreach ($commits as $commit) {
	foreach (check_pr_commit_problems($commit, $check_identity) as $problem) {
		$fail('commit ' . substr($commit['id'], 0, 10) . ' ' . $problem . ' (CLAUDE.md, Fixed rules 2)');
		$failed = true;
	}

	// A branch that carries other branches' commits has had them checked there.
	$problem = ($exempt || $identity_exempt) ? '' : check_pr_at_words_problem(check_pr_at_words($commit['message']), 'commit ' . substr($commit['id'], 0, 10) . ' message',
		'reword the commit before it is pushed (git commit --amend, or git rebase for an older one)');

	if ($problem !== '') {
		$fail($problem);
		$failed = true;
	}
}

$numstat = check_pr_git(array('-c', 'core.quotePath=false', 'diff', '--numstat', '-z', '--no-renames', $merge_base, $head, '--'));

if ($numstat === false) {
	fwrite(STDERR, "git diff $merge_base $head failed\n");
	exit(1);
}

$files = check_pr_parse_numstat($numstat);

foreach (check_pr_file_problems($files, $exempt || $identity_exempt) as $problem) {
	$fail($problem);
	$failed = true;
}

if (!$exempt && !$identity_exempt) {
	foreach (array_keys($files) as $path) {
		if (!check_pr_memory_list($path)) {
			continue;
		}

		$problem = check_pr_memory_list_problem($path, check_pr_git_file($merge_base, $path), check_pr_git_file($head, $path), $merge_base);

		if ($problem !== '') {
			$fail($problem);
			$failed = true;
		}
	}

	$touches_min = false;

	foreach (array_keys($files) as $path) {
		$touches_min = $touches_min || (bool) preg_match('/\.min\.(js|css)$/', (string) $path);
	}

	foreach ($touches_min ? check_pr_bundle_problems($files, check_pr_bundles(), $merge_base) : array() as $problem) {
		$fail($problem);
		$failed = true;
	}

	$deleted = check_pr_git(array('-c', 'core.quotePath=false', 'diff', '--name-only', '-z', '--no-renames', '--diff-filter=D', $merge_base, $head, '--', 'pinegrap'));

	if ($deleted === false) {
		fwrite(STDERR, "git diff --diff-filter=D $merge_base $head failed\n");
		exit(1);
	}

	$deleted = array_values(array_filter(explode("\0", $deleted), 'strlen'));

	if (check_pr_integrity_php($deleted) !== array()) {
		$list = check_pr_clean_up_list();

		if ($list === null) {
			$fail('the branch deletes PHP files of the integrity scope and pg_clean_up_file_list() could not be loaded to check them');
			$failed = true;
		} else {
			foreach (check_pr_retired_problems($deleted, $list) as $problem) {
				$fail($problem);
				$failed = true;
			}
		}
	}

	$lines = check_pr_product_lines($files);

	if ($lines > PG_CHECK_PR_SIZE_LIMIT) {
		$message = $lines . ' product lines changed, above about ' . PG_CHECK_PR_SIZE_LIMIT . ' (CLAUDE.md, Working mode 5); a bigger change is a plan cut into steps';
		fwrite(STDOUT, ($annotate ? '::warning title=PR size::' : 'WARNING: ') . $message . "\n");
	}

	foreach (check_pr_growth_warnings(check_pr_parse_growth($numstat), check_pr_no_growth_files(), PG_CHECK_PR_GROWTH_LIMIT) as $message) {
		fwrite(STDOUT, ($annotate ? '::warning title=Large file::' : 'WARNING: ') . $message . "\n");
	}

	$added = array();

	foreach (explode("\0", (string) check_pr_git(array('-c', 'core.quotePath=false', 'diff', '--name-only', '-z', '--diff-filter=A', $merge_base, $head, '--', 'tests'))) as $path) {
		if (substr($path, -4) === '.php') {
			$added[$path] = (string) check_pr_git(array('show', $head . ':' . $path));
		}
	}

	foreach (check_pr_copied_function_warnings($added) as $message) {
		fwrite(STDOUT, ($annotate ? '::warning title=Copied functions::' : 'WARNING: ') . $message . "\n");
	}
}

if ($failed) {
	exit(1);
}

fwrite(STDOUT, count($commits) . ' commit(s) checked' . ($check_identity ? '' : ' (trailers only)') . ".\n");
exit(0);
