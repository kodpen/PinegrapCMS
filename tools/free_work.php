<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a coordinator can give its workers, in one short listing: the plan
 * steps that are not done and that no open PR holds, and the queue count.
 * The plans come highest priority first (the `priority:` line of a plan's
 * frontmatter, docs/memory/workflow/plan-priority.md), the number in brackets
 * beside each plan's name. The steps of the design templates come in a list
 * of their own, after the others: they are given out only when none of the
 * others can be.
 * Bug issues and the bug-hunt plan files are not listed: workers are not
 * given them. It stands in for reading docs/memory/plans/README.md and the
 * plan files one by one, which filled a new coordinator's context in its
 * first turn.
 *
 * Usage:  php tools/free_work.php [--worktree]
 *         --worktree reads the plans from this checkout instead, to see what
 *         a plan edit not yet pushed would list.
 * Exit:   0; 1 when git or gh fails.
 *
 * The plans are read from origin/development after a fetch, so a stale clone
 * does not matter. GitHub is read through `gh api` (REST): gh pr, gh issue,
 * GraphQL and the search API are blocked in cloud sessions.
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

define('FREE_WORK_REPO', 'repos/kodpen/pinegrapcms');
define('FREE_WORK_QUEUE_LIMIT', 80);
define('FREE_WORK_LINE', 110);
// While true the low-priority list (the design templates) is not printed:
// none of its steps is given out and no new template is started. Set back to
// false to list them again (docs/memory/workflow/coordinator-no-plans.md).
define('FREE_WORK_LOW_PRIORITY_PAUSED', true);
// The priority of a plan that has no `priority:` line and that the default
// rule does not rate: below the owner's requests, above the look steps.
define('FREE_WORK_PRIORITY_UNRATED', 4);

// The plan a file belongs to: the X of "[plan:X]" in its description (the
// steps files say "claim as [plan:X] <step>"), else the file name without
// .md and without a -steps or -steps-<n> ending.
function free_work_plan_name($file, $description)
{
	if (preg_match('/\[plan:([a-z0-9-]+)\]/', (string) $description, $match)) {
		return $match[1];
	}

	return preg_replace('/-steps(-\d+)?$/', '', basename((string) $file, '.md'));
}

// A plan the coordinators leave alone: shelved (in its description or its
// file name), a draft not to be started, on a watch list or waiting for a
// release.
function free_work_shelved($description, $file = '')
{
	return (bool) preg_match('/not to be started|\bshelved\b|watch list|not before/i', (string) $description)
		|| (strpos(basename((string) $file), 'shelved') !== false);
}

// A low-priority plan: a design template plan (a new template or the
// polishing round of the shipped ones) or one whose description says "low
// priority". Its steps are listed apart, after the others.
function free_work_low_priority($file, $description = '')
{
	return (strpos(basename((string) $file), 'design-template-') === 0)
		|| (bool) preg_match('/\blow priority\b/i', (string) $description);
}

// The step lines of a plan file: "- <ID> …" or "<n>. <ID> …" with an ID
// such as AP3, BK10, X12a or N10d, bold or not, under a "## Which steps …?"
// heading; a file with no such heading has them in any section. Lines under
// the order, side-by-side and "beside" headings name steps without being
// one, and so do lines whose ID is followed by a comma, a colon or "alone",
// "first", "is done".
// A bare number (the design templates' "- 4 Topic: …", "- 4: …",
// "- 4 (done, #n): …", "- 4 Done (#n). …") is a step only under a steps
// heading, where "- 4: …" is one too (its colon is dropped); a number
// followed by "-" or "×" is a date, a range or a size, not a step.
// An indented "  - <ID> …" line is a step of its own, or more of the step
// above when it names the same ID; an indented line that is no list item
// ("   Cut in two: …") is more of the step above. "- Done: N1 #n, V2 #n"
// marks the steps it names done. A step done in several PRs whose line says
// "Next: part <n>" is open as "<ID> part <n>".
// Returns a list of array(id, rest of the line).
function free_work_steps($text)
{
	$lines = preg_split('/\R/', (string) $text);
	$aside = 'side by side|\brun\b|order|\bown\b|start|taken|\bbeside\b';
	$headed = (bool) preg_grep('/^## (?=.*step)(?!.*(?:' . $aside . '))/i', $lines);
	$steps = array();
	$done = array();
	$take = !$headed;
	$last = -1;

	foreach ($lines as $line) {
		if (strpos($line, '## ') === 0) {
			$take = !preg_match('/' . $aside . '/i', $line) && (!$headed || preg_match('/step/i', $line));
			$last = -1;

			continue;
		}

		if (!$take || (trim($line) === '')) {
			continue;
		}

		if (preg_match('/^- \**Done:\**\s*(.*)$/', $line, $match)) {
			preg_match_all('/\b([A-Z]{1,3}\d+[a-z]?)\s+#\d+/', $match[1], $ids);
			$done += array_flip($ids[1]);
			$last = -1;

			continue;
		}

		$nested = (bool) preg_match('/^\s/', $line);

		if (!preg_match('/^(\s*)(?:-|(\d+)\.) \**([A-Z]{1,3})?(\d+[a-z]?)\b\**(?![-\x{2013}\x{00D7}\d])\s*(.*)$/u', $line, $match)) {
			if ($nested && ($last >= 0) && !preg_match('/^\s*-\s/', $line)) {
				$steps[$last][1] .= ' ' . trim($line);
			} elseif (!$nested) {
				$last = -1;
			}

			continue;
		}

		$numbered = ($match[3] === '');
		$id = $match[3] . $match[4];
		$rest = $match[5];

		if ($numbered && ($nested || ($match[2] !== '') || !$headed)) {
			if (!$nested) {
				$last = -1;
			}

			continue;
		}

		if ($numbered) {
			$rest = preg_replace('/^:\s*/', '', $rest);
		}

		if (preg_match('/^(?:[,:]|alone\b|first\b|is done\b)/i', $rest)) {
			continue;
		}

		// A lettered ID followed by a lowercase word ("CX9 done in two: …",
		// "P9 keeps …", "P9 tests: …", "OS1 census: …", "AG13b (the report)
		// follows …") is a note on a step, not one: a step goes on with its
		// size "(M)" or a capitalised title. The note is more of the step
		// with its ID above it, so "CX9 done in two" marks CX9 done.
		if (!$numbered && preg_match('/^\(?[a-z]/', $rest)) {
			for ($at = count($steps) - 1; $at >= 0; $at--) {
				if ($steps[$at][0] === $id) {
					$steps[$at][1] .= ' ' . trim($rest);

					break;
				}
			}

			continue;
		}

		if ($nested && ($last >= 0) && ($steps[$last][0] === $id)) {
			$steps[$last][1] .= ' ' . trim($rest);

			continue;
		}

		$steps[] = array($id, trim($rest));
		$last = count($steps) - 1;
	}

	$open = array();

	foreach ($steps as $step) {
		if (isset($done[$step[0]])) {
			continue;
		}

		if (preg_match('/\bNext:\s*(part \d+)\W*(.*)$/', $step[1], $match)) {
			$step = array($step[0] . ' ' . $match[1], $match[2]);
		}

		$open[] = $step;
	}

	return $open;
}

// Whether a step is not for a worker: the owner's work ("(S, owner's
// machine)", "(S, the owner's public keys)"), or a step without `free` in a
// plan whose holder marks the free lines `free`.
function free_work_step_blocked($rest, $plan_text)
{
	if (preg_match("/^\\([^)]*\\bowner's\\b/", (string) $rest)) {
		return true;
	}

	return (strpos((string) $plan_text, 'marks lines `free`') !== false)
		&& (strpos((string) $rest, '`free`') === false);
}

// Whether a plan's steps run one after another ("each waits for the one
// before it"): then only its first step not done is work.
function free_work_sequential($text)
{
	return (bool) preg_match('/each waits for the one before it/i', (string) $text);
}

// The polishing round's next step per template (design-template-own-looks-
// order.md): `<name>-1`, the blocks, then `<name>-2`, the pages. Templates
// with a "- Name: `-1` …" status line come first, in their order, then the
// names of the numbered order lists. A step is done when "done" follows its
// `-1` or `-2`; "needs no `-2`" ends a template at `-1`. Returns a list of
// array(id, started), started when its `-1` is done; empty for any other
// plan file.
function free_work_own_looks($text)
{
	if (strpos((string) $text, 'Step `<id>-1`') === false) {
		return array();
	}

	$lines = preg_split('/\R/', (string) $text);
	$state = array();

	foreach ($lines as $line) {
		if (preg_match('/^- ([A-Z][a-z]+): (.*`-1`.*)$/', $line, $match)) {
			$after_one = substr($match[2], strpos($match[2], '`-1`'));
			$two_at = strpos($match[2], '`-2`');
			$after_two = ($two_at === false) ? '' : substr($match[2], $two_at + 4);
			$state[strtolower($match[1])] = array(
				(bool) preg_match('/\bdone\b/', $after_one),
				(bool) preg_match('/\bdone\b/', $after_two) || (strpos($match[2], 'needs no `-2`') !== false),
			);
		}
	}

	foreach ($lines as $line) {
		if (preg_match('/^\d+\. (.*)$/', $line, $match) && !preg_match('/\bDone\b/', $line)) {
			$names = preg_replace('/\s*\([^()]*\)/', '', $match[1]);
			$names = substr($names, strrpos($names, ': ') ?: 0);

			foreach (explode(',', trim($names, " :.")) as $name) {
				$name = trim($name);

				if (preg_match('/^[a-z]+$/', $name) && !isset($state[$name])) {
					$state[$name] = array(false, false);
				}
			}
		}
	}

	$steps = array();

	foreach ($state as $name => $done) {
		if (!$done[0]) {
			$steps[] = array($name . '-1', false);
		} elseif (!$done[1]) {
			$steps[] = array($name . '-2', true);
		}
	}

	return $steps;
}

// Whether a step line says the step is done: "`done` (#n)", "Done in #n",
// "Done (#n)", "done in PR #n", ": PR #n" or ": PRs #a, #b", "merged",
// "… are done", "<ID> done", "done in two" (or three, several, <n>), or a
// capitalised "Done" anywhere.
function free_work_step_done($line)
{
	$line = (string) $line;

	return (bool) (preg_match('/`done`|\bdone\b\W{0,3}(?:in\s+)?(?:PRs?\s+)?#\d+|:\s*PRs?\s+#\d+|\bmerged\b|\bare done\b|\bdone in (?:two|three|four|several|\d+)\b/i', $line)
		|| preg_match('/\b[A-Z]{1,3}\d+[a-z]?\s+done\b/', $line)
		|| preg_match('/\bDone\b/', $line));
}

// The open PR that holds a step: its title names "[plan:<plan>]" and the
// step's ID as a word. A numbered step is looked for only between the tag
// and the " — " before the topic, so a number in the topic holds nothing.
// $titles is number => title; $related lists more plan names whose tag
// holds the step too (free_work_related()). Returns the number or 0.
function free_work_holder($plan, $id, array $titles, array $related = array())
{
	// "[plan:x]", "[plan:x-steps]" and "[plan:x-steps-2]" all name plan x,
	// with or without the file's ".md".
	$bases = array();

	foreach (array_merge(array((string) $plan), $related) as $name) {
		$bases[] = preg_quote(preg_replace('/-steps(-\d+)?$/', '', (string) $name), '/');
	}

	$tag = '/\[plan:(?:' . implode('|', array_unique($bases)) . ')(?:-steps(?:-\d+)?)?(?:\.md)?\]/';
	$pattern = '/(?<![A-Za-z0-9.])' . preg_quote((string) $id, '/') . '(?![A-Za-z0-9])/';

	foreach ($titles as $number => $title) {
		if (!preg_match($tag, (string) $title, $found, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		$named = (string) $title;

		if (ctype_digit(substr((string) $id, 0, 1))) {
			$named = substr($named, $found[0][1] + strlen($found[0][0]));
			$named = preg_split('/\s+(?:\x{2014}|--?)\s+/u', $named, 2)[0];
		}

		if (preg_match($pattern, $named)) {
			return (int) $number;
		}
	}

	return 0;
}

// The plans of the same family as $plan, among the plan names of the files
// there are now: one whose name starts with "$plan-" (a part such as
// assistant-reach-records) or whose name "$plan" starts with (the parent
// plan, as assistant-talk is to assistant-talk-apply-all). A step of one
// family is often claimed under another of its names, so such a PR holds
// it. A deleted plan is no relative: an old plan's step IDs may be reused.
function free_work_related($plan, array $names)
{
	$plan = (string) $plan;
	$related = array();

	foreach ($names as $name) {
		$name = (string) $name;

		if (($name !== $plan) && ((strpos($name, $plan . '-') === 0) || (strpos($plan, $name . '-') === 0))) {
			$related[$name] = true;
		}
	}

	return array_keys($related);
}

// The landed PRs of the plans, as free_work_holder() reads them: the
// subjects "[plan:x] <steps> — <topic> (#n)" of development's log, as
// number => subject without the "(#n)". A step that several PRs share
// ("D5 part 3") is not looked for here: its plan line says which part is next.
function free_work_landed(array $subjects)
{
	$landed = array();

	foreach ($subjects as $subject) {
		if (preg_match('/^(\[plan:[a-z0-9-]+(?:\.md)?\].*?)\s*\(#(\d+)\)\s*$/', (string) $subject, $match)) {
			$landed[(int) $match[2]] = $match[1];
		}
	}

	return $landed;
}

// The number of a plan file's `priority: <n>` frontmatter line, or null
// when the file has none (the line is read only between the two `---`).
function free_work_priority_line($text)
{
	if (!preg_match('/\A---\R(.*?)\R---/s', (string) $text, $front)) {
		return null;
	}

	return preg_match('/^priority:\s*(\d+)\s*$/m', $front[1], $match) ? (int) $match[1] : null;
}

// The priority of a plan file without the line: 2 for the design templates
// and the look steps nobody asked for (panel-old-screens*, report-screens*)
// or a description saying "low priority"; 6 when the description names the
// owner and a date; else FREE_WORK_PRIORITY_UNRATED.
function free_work_priority_default($file, $description)
{
	$base = basename((string) $file, '.md');

	if (preg_match('/^(?:design-template-|panel-old-screens|report-screens)/', $base)
		|| preg_match('/\blow priority\b/i', (string) $description)) {
		return 2;
	}

	if (preg_match('/\bowner\b/i', (string) $description) && preg_match('/\b\d{4}-\d{2}-\d{2}\b/', (string) $description)) {
		return 6;
	}

	return FREE_WORK_PRIORITY_UNRATED;
}

// The priority of every plan file: its own `priority:` line, else its plan's
// (the longest other file name that this one starts with followed by "-",
// so panel-old-screens-census-site-forms follows panel-old-screens-census-
// site, which follows panel-old-screens), else the default rule.
// $files is file name => description and text, as array(description, text).
// Returns file name => priority.
function free_work_priorities(array $files)
{
	$priorities = array();
	$bases = array();

	foreach (array_keys($files) as $file) {
		$bases[basename((string) $file, '.md')] = $file;
	}

	// Shorter names first, so a plan is rated before its steps files.
	uksort($bases, function ($a, $b) {
		return (strlen($a) - strlen($b)) ?: strcmp($a, $b);
	});

	foreach ($bases as $base => $file) {
		list($description, $text) = $files[$file];
		$own = free_work_priority_line($text);

		if ($own !== null) {
			$priorities[$file] = $own;

			continue;
		}

		$parent = '';

		foreach ($bases as $other => $other_file) {
			if ((strlen($other) > strlen($parent)) && (strpos($base, $other . '-') === 0) && isset($priorities[$other_file])) {
				$parent = $other;
			}
		}

		$priorities[$file] = ($parent !== '') ? $priorities[$bases[$parent]] : free_work_priority_default($file, $description);
	}

	return $priorities;
}

// The plans in listing order: highest priority first; at the same priority
// the plan asked first (the earliest date in its description, none last),
// then by name. $plans is name => array(priority, date or ''). Returns the
// names.
function free_work_plan_order(array $plans)
{
	$names = array_keys($plans);

	usort($names, function ($a, $b) use ($plans) {
		$date_a = ($plans[$a][1] === '') ? '9999' : $plans[$a][1];
		$date_b = ($plans[$b][1] === '') ? '9999' : $plans[$b][1];

		return ($plans[$b][0] - $plans[$a][0]) ?: (strcmp($date_a, $date_b) ?: strcmp((string) $a, (string) $b));
	});

	return $names;
}

// The earliest YYYY-MM-DD date in a description, or ''.
function free_work_first_date($description)
{
	if (!preg_match_all('/\b\d{4}-\d{2}-\d{2}\b/', (string) $description, $match)) {
		return '';
	}

	sort($match[0]);

	return $match[0][0];
}

// A line cut to the listing's width, on a character boundary.
function free_work_cut($text, $width = FREE_WORK_LINE)
{
	$text = trim(preg_replace('/\s+/u', ' ', (string) $text));

	if (preg_match('/^.{' . ($width + 1) . ',}$/us', $text)) {
		preg_match('/^.{' . ($width - 1) . '}/us', $text, $cut);

		return rtrim($cut[0]) . '…';
	}

	return $text;
}

// One argument quoted for a Windows command line that starts a program
// without cmd.exe, as the program's C runtime splits the line back into
// arguments: in double quotes, with a double quote escaped by a backslash and
// the backslashes before it, or before the closing quote, doubled.
// escapeshellarg() is written for cmd.exe and turns %, ! and " into spaces.
function free_work_windows_arg($arg)
{
	return '"' . preg_replace_callback('/(\\\\*)("|\z)/', function ($match) {
		return $match[1] . $match[1] . (($match[2] === '"') ? '\\"' : '');
	}, (string) $arg) . '"';
}

// The command line that runs git with $args, started without a shell: no
// redirection, no inline environment and no cd, so the same line works on
// Windows and POSIX. $windows picks the quoting.
function free_work_git_command(array $args, $windows)
{
	return 'git ' . implode(' ', array_map($windows ? 'free_work_windows_arg' : 'escapeshellarg', $args));
}

// Runs git with $args, $env added to this process's environment. Returns its
// stdout lines, or null when it fails; stderr is read and dropped. On Windows
// git starts without cmd.exe (bypass_shell), which would print "the system
// cannot find the path specified" for a 2>/dev/null; the argument list form
// of proc_open() that needs no quoting at all needs PHP 7.4.
function free_work_git(array $args, array $env = array())
{
	$windows = (DIRECTORY_SEPARATOR === '\\');
	$environment = ($env === array()) ? null : array_merge(getenv(), $env);
	$process = proc_open(free_work_git_command($args, $windows), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, null, $environment, array('bypass_shell' => true));

	if (!is_resource($process)) {
		return null;
	}

	fclose($pipes[0]);
	// git writes little to stderr here; reading stdout to the end first is safe.
	$out = (string) stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	stream_get_contents($pipes[2]);
	fclose($pipes[2]);

	if (proc_close($process) !== 0) {
		return null;
	}

	$lines = preg_split('/\r?\n/', rtrim($out, "\r\n"));

	return ($out === '') ? array() : $lines;
}

// A file:// URL git reads for a local $path: forward slashes, and the third
// slash before a Windows drive letter (file:///C:/...).
function free_work_file_url($path)
{
	$path = str_replace('\\', '/', (string) $path);

	return 'file://' . ((substr($path, 0, 1) === '/') ? '' : '/') . $path;
}

// The subjects of every commit reachable from $ref in the repository at
// $git_dir, as free_work_landed() reads them. The whole history is read, no
// date window: a step whose PR landed long ago is still done. null when git
// fails.
function free_work_log_subjects($git_dir, $ref)
{
	return free_work_git(array('-C', (string) $git_dir, 'log', '--format=%s', (string) $ref, '--'));
}

// A bare, commits-only copy of $url's development branch at $dir, made on
// the first call and brought up to date on the next ones: a shallow clone
// (cloud sessions fetch a few days of history) does not reach the older
// landed PRs, and the commits alone (no trees or files, --filter=tree:0) are
// a few megabytes. $filter takes more of it ("blob:none": the trees too).
// Returns the branch's ref in it, or null when git fails.
function free_work_history_mirror($url, $dir, $filter = 'tree:0')
{
	$dir = (string) $dir;

	if (!is_file($dir . '/HEAD')) {
		$out = free_work_git(array('clone', '-q', '--bare', '--filter=' . $filter, '--single-branch', '--branch', 'development', (string) $url, $dir));
	} else {
		$out = free_work_git(array('-C', $dir, 'fetch', '-q', 'origin', '+refs/heads/development:refs/heads/development'));
	}

	return ($out === null) ? null : 'refs/heads/development';
}

// The test runner loads this file for the functions above.
if (defined('PG_TEST_RUNNER') || (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__)) {
	return;
}

chdir(dirname(__DIR__));

// A command's stdout, or exit 1 when it fails.
function free_work_run($command)
{
	exec($command . ' 2>&1', $out, $code);

	if ($code !== 0) {
		fwrite(STDERR, "free_work: failed: $command\n" . implode("\n", $out) . "\n");
		exit(1);
	}

	return $out;
}

// One JSON value per line, as `gh api --paginate --jq '…|@json'` prints them.
function free_work_gh_lines($path, $jq)
{
	$rows = array();

	foreach (free_work_run('gh api --paginate ' . escapeshellarg(FREE_WORK_REPO . '/' . $path) . ' --jq ' . escapeshellarg($jq)) as $line) {
		$row = json_decode($line, true);

		if (is_array($row)) {
			$rows[] = $row;
		}
	}

	return $rows;
}

free_work_run('git fetch -q origin development');

// Every plan PR that landed: a step one of them names is done even when its
// plan line does not say so. A shallow clone's history is read from the
// commits-only mirror; when that fails, from the clone, with a warning.
$subjects = null;

if (trim(implode('', free_work_run('git rev-parse --is-shallow-repository'))) === 'true') {
	$url = trim(implode('', free_work_run('git remote get-url origin')));
	$mirror = sys_get_temp_dir() . '/pinegrap-free-work-' . substr(md5($url), 0, 12) . '.git';
	$ref = free_work_history_mirror($url, $mirror);
	$subjects = ($ref === null) ? null : free_work_log_subjects($mirror, $ref);

	if ($subjects === null) {
		fwrite(STDERR, "free_work: the full history could not be fetched; steps landed before this shallow clone's oldest commit may print as free.\n");
	}
}

if ($subjects === null) {
	$subjects = free_work_run('git log --format=%s origin/development');
}

$landed = free_work_landed($subjects);

$titles = array();
$queue = 0;
$drafts = 0;

foreach (free_work_gh_lines('pulls?state=open&per_page=100', '.[]|[.number,.draft,.head.ref,.title]|@json') as $pr) {
	list($number, $draft, $branch, $title) = $pr;

	if (strpos((string) $branch, 'merge-train/') === 0) {
		continue;
	}

	$titles[(int) $number] = (string) $title;

	if ($draft) {
		$drafts++;
	} else {
		$queue++;
	}

}

$files = array();

$worktree = in_array('--worktree', $argv, true);
$paths = $worktree ? glob('docs/memory/plans/*.md') : free_work_run('git ls-tree --name-only origin/development docs/memory/plans/');

foreach ($paths as $path) {
	if ((substr($path, -3) === '.md') && !in_array(basename($path), array('README.md', 'INDEX.md'), true)) {
		$text = $worktree ? (string) file_get_contents($path) : implode("\n", free_work_run('git show ' . escapeshellarg('origin/development:' . $path)));
		$description = preg_match('/^description:\s*(.*)$/m', $text, $match) ? $match[1] : '';
		$files[basename($path)] = array(free_work_plan_name($path, $description), $description, $text);
	}
}

// A plan is shelved by its own file's description; its steps files follow it.
$shelved = array();

foreach ($files as $file => $plan) {
	if (free_work_shelved($plan[1], $file)) {
		$shelved[$plan[0]] = true;
	}
}

// A plan is low priority by its own file; its steps files follow it.
$low = array();

foreach ($files as $file => $plan) {
	if (free_work_low_priority($file, $plan[1])) {
		$low[$plan[0]] = true;
	}
}

$priorities = array();

foreach ($files as $file => $plan) {
	$priorities[$file] = array($plan[1], $plan[2]);
}

$priorities = free_work_priorities($priorities);

// A plan's number and date: its own file's when it has one, else the highest
// number and the earliest date of the files that name it.
$plans = array();

foreach ($files as $file => $plan) {
	if ($file === $plan[0] . '.md') {
		$plans[$plan[0]] = array($priorities[$file], free_work_first_date($plan[1]));
	}
}

foreach ($files as $file => $plan) {
	list($name, $description) = $plan;

	if (isset($files[$name . '.md'])) {
		continue;
	}

	$date = free_work_first_date($description);

	if (!isset($plans[$name])) {
		$plans[$name] = array($priorities[$file], $date);
	} else {
		$plans[$name][0] = max($plans[$name][0], $priorities[$file]);

		if (($date !== '') && (($plans[$name][1] === '') || ($date < $plans[$name][1]))) {
			$plans[$name][1] = $date;
		}
	}
}

// Every plan name a file has now, by its file name and by its claim tag.
$family_names = array();

foreach ($files as $file => $plan) {
	$family_names[preg_replace('/-steps(-\d+)?$/', '', basename($file, '.md'))] = true;
	$family_names[$plan[0]] = true;
}

$family_names = array_keys($family_names);

$free = array();
$free_low = array();
$held = array();

foreach ($files as $file => $plan) {
	list($name, , $text) = $plan;

	if (isset($shelved[$name])) {
		continue;
	}

	// The bug hunt stopped: its module lists are no work to give out.
	if (strpos($file, 'bug-hunt') === 0) {
		continue;
	}

	// A low-priority plan's free steps go to their own list.
	$plan_free = array();
	$label = $name . ' [' . $plans[$name][0] . ']';
	$sequential = free_work_sequential($text);
	$waiting = false;
	$related = free_work_related($name, $family_names);

	foreach (free_work_steps($text) as $step) {
		list($id, $rest) = $step;

		if (free_work_step_done($rest)) {
			continue;
		}

		if ((strpos($id, ' ') === false) && free_work_holder($name, $id, $landed, $related)) {
			continue;
		}

		// "D5 part 4" is held by a PR on D5.
		$holder = free_work_holder($name, strtok($id, ' '), $titles, $related);

		if ($holder) {
			$held[] = "$name $id #$holder";
		} elseif (!$waiting && !free_work_step_blocked($rest, $text)) {
			$plan_free[] = '  ' . free_work_cut("$label $id $rest");
		}

		// The later steps wait for this one.
		$waiting = $sequential;
	}

	// The polishing round: up to four templates at a time; a started one
	// (its `-1` done) or one with an open PR takes a place.
	$looks = array();
	$busy = 0;

	foreach (free_work_own_looks($text) as $look) {
		list($id, $started) = $look;
		$holder = free_work_holder($name, $id, $titles);

		if ($holder) {
			$held[] = "$name $id #$holder";
		}

		if ($holder || $started) {
			$busy++;
		}

		if (!$holder) {
			$looks[] = $look;
		}
	}

	foreach ($looks as $look) {
		if ($look[1] || ($busy < 4)) {
			$plan_free[] = "  $label {$look[0]}" . ($look[1] ? ' pages on its blocks' : ' blocks');
			$busy += $look[1] ? 0 : 1;
		}
	}

	if (isset($low[$name])) {
		$free_low[$name] = array_merge(isset($free_low[$name]) ? $free_low[$name] : array(), $plan_free);
	} else {
		$free[$name] = array_merge(isset($free[$name]) ? $free[$name] : array(), $plan_free);
	}
}

// Highest priority first; a plan's lines stay in their file order.
foreach (array('free', 'free_low') as $list) {
	$lines = array();

	foreach (free_work_plan_order(array_intersect_key($plans, $$list)) as $name) {
		$lines = array_merge($lines, $$list[$name]);
	}

	$$list = $lines;
}

$architect = array();

foreach (free_work_gh_lines('issues?state=open&labels=architect&per_page=100', '.[]|select(.pull_request|not)|[.number]|@json') as $issue) {
	$architect[] = '#' . $issue[0];
}

echo "Queue: $queue of " . FREE_WORK_QUEUE_LIMIT . " open PRs (drafts and merge trains not counted); $drafts drafts.\n";
echo "Free plan steps, highest priority first, [n] the plan's priority (not done, not landed, no open PR; read the step's \"After\" before giving it out):\n";
echo ($free ? implode("\n", $free) : '  none') . "\n";
if (FREE_WORK_LOW_PRIORITY_PAUSED) {
	echo "Low priority (design templates): paused; give none out and start no new template.\n";
} else {
	echo "Low priority (design templates; only when no step above can be given):\n";
	echo ($free_low ? implode("\n", $free_low) : '  none') . "\n";
}
echo 'Architect issues open: ' . ($architect ? implode(' ', $architect) : 'none') . "\n";
echo 'Held by an open PR: ' . ($held ? implode(', ', $held) : 'none') . "\n";
echo 'Shelved plans skipped: ' . ($shelved ? implode(', ', array_keys($shelved)) : 'none') . "\n";
