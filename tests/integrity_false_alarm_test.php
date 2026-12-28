<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file integrity check (includes/fn/system_status.php) reports changed
 * files against the tree of the build on disk: for more files than a hand fix
 * explains GitHub is asked at once which build they are, and while an update
 * writes the files nothing is compared.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/security_scan_files.php');

/**
 * Runs $script beside the real check over a software folder of its own.
 * build('b') puts the 30 files of a build in place, $tags is what GitHub
 * lists, $github answers each request ('' as listed, 403 for a refusal), and
 * check($minutes) looks again after so many minutes.
 */
function _integrity_alarm_run($script)
{
	return pg_test_php_run(<<<'PHP'
define('PG_TEST_RUNNER', true); define('VERSION', '2026.11.0'); define('HOSTNAME', 'example.test');
$folder = sys_get_temp_dir() . '/pg_integrity_alarm_' . bin2hex(random_bytes(6));
mkdir($folder . '/includes/migrations', 0777, true); mkdir($folder . '/data/temp', 0777, true);
define('PG_FUNCTIONS_DIR', $folder); chdir($folder);
file_put_contents($folder . '/includes/migrations/versions.php', "<?php return array(\n'2026.11.0',\n);\n");
$ref = ''; $replacing = false; $tags = array(); $github = function ($n, $tag) { return ''; }; $asked = 0; $log = array(); $hashed = null; $branches = array();
function pull($build, $commit) { build($build); if (!is_dir('.git')) { mkdir('.git'); } file_put_contents('.git/HEAD', $commit . "\n"); }
function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => $text['vars'][0])) : $text; }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function pg_update_replacing_active() { return $GLOBALS['replacing']; }
function pg_update_build_read() { return array('version' => '', 'build' => '', 'git_ref' => $GLOBALS['ref']); }
// The builds differ in size: a request keeps a file's digest by size and time.
function files($build) { $files = array(); for ($i = 0; $i < 30; $i++) { $files['includes/f' . $i . '.php'] = '<?php // ' . str_repeat($build, ord($build) - 96) . $i; } return $files; }
function build($build) { foreach (files($build) as $path => $text) { file_put_contents(PG_FUNCTIONS_DIR . '/' . $path, $text); } }
function answer($url) {
	global $tags, $github, $asked;
	$tag = preg_match('#/git/trees/([^?]+?)(%3Apinegrap)?\?#', $url, $m) ? rawurldecode($m[1]) : '';
	$status = $github(++$asked, $tag);
	if (preg_match('#/compare/(\w+)\.\.\.(\w+)\?#', $url, $c)) { $on = $GLOBALS['branches'][$c[1]] ?? null;
		return ($status !== '') ? array('status' => $status, 'body' => '') : (($on === null) ? array('status' => 404, 'body' => '{}') : array('status' => 200, 'body' => json_encode(array('behind_by' => ($on === $c[2]) ? 0 : 3, 'merge_base_commit' => array('sha' => ($on === $c[2]) ? $c[1] : str_repeat('0', 40)))))); }
	if ($status !== '') { return $status ? array('status' => $status, 'body' => '') : false; }
	if ($tag === '') { return array('status' => 200, 'body' => json_encode(array_map(function ($name) { return array('ref' => 'refs/tags/' . $name); }, preg_grep('/beta/', array_keys($tags))))); }
	if (!isset($tags[$tag])) { return array('status' => 404, 'body' => '{}'); }
	$tree = array();
	foreach (files($tags[$tag]) as $path => $text) { $tree[] = array('path' => (isset($m[2]) ? '' : 'pinegrap/') . $path, 'mode' => '100644', 'type' => 'blob', 'sha' => sha1('blob ' . strlen($text) . "\0" . $text)); }
	return array('status' => 200, 'body' => json_encode(array('sha' => $tag, 'tree' => $tree)));
}
$code = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/fn/system_status.php'));
preg_match_all('/^define\(\'PG_INTEGRITY_\w+\', [^)]+\);$/m', $code, $found); eval(implode("\n", $found[0]));
preg_match_all('/^function (pg_integrity_\w+|check_directory_file_integrity)\(.*?^\}/ms', $code, $found);
foreach ($found[0] as $i => $text) { if ($found[1][$i] !== 'pg_integrity_http_get') { eval(str_replace('pg_integrity_git_blob_matches($full_path, $expected_hash)', 'seen(pg_integrity_git_blob_matches($full_path, $expected_hash))', $text)); } }
function pg_integrity_http_get($url, $headers) { return answer($url); }
function seen($intact) { if ($GLOBALS['hashed']) { $GLOBALS['hashed'](); } return $intact; }
function check($minutes = 60) {
	foreach (array('state' => array('last_local_check', 'github_attempt'), 'github' => array('fetched')) as $name => $times) {
		$path = 'data/temp/hash_reference_' . $name . '.json';
		$held = is_file($path) ? json_decode(file_get_contents($path), true) : null;
		if ($held) { if (isset($held['early_asks'])) { foreach ($held['early_asks'] as $i => $at) { $held['early_asks'][$i] = $at - $minutes * 60; } } foreach ($times as $time) { if (!empty($held[$time])) { $held[$time] -= $minutes * 60; } } file_put_contents($path, json_encode($held)); }
	}
	return check_directory_file_integrity();
}
$out = array();
PHP
	. "\n" . $script . "\n" . <<<'PHP'
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $path) { $path->isDir() ? rmdir((string) $path) : unlink((string) $path); }
chdir(sys_get_temp_dir()); rmdir($folder); echo json_encode($out);
PHP
	);
}

function _integrity_alarm_same($expected, $script, $text)
{
	$out = _integrity_alarm_run($script);

	if ($out !== null) {
		pg_assert_same($expected, $out, $text);
	}
}

// Files put in place without the updater, GitHub asked ten minutes before.
function test_integrity_alarm_files_of_another_build_within_the_hour()
{
	_integrity_alarm_same(array('success', array(), 'v2026.11.0-beta.202612020900'), '
		$tags = array("v2026.11.0-beta.202612010900" => "a"); build("a"); check(0);
		$tags["v2026.11.0-beta.202612020900"] = "b"; build("b"); $out[] = check(10); $out[] = $log;
		$out[] = json_decode(file_get_contents("data/temp/hash_reference_github.json"), true)["tag"];', 'GitHub is asked at once and names the build');
}

// GitHub does not answer: reported, and the log says what the files were
// compared with; the first answer puts it right.
function test_integrity_alarm_github_does_not_answer()
{
	_integrity_alarm_same(array('missing_or_tampered_files', 1, true, 'success', false), '
		$tags = array("v2026.11.0-beta.202612010900" => "a"); build("a"); check(0);
		$tags["v2026.11.0-beta.202612020900"] = "b"; build("b"); $older = function () { return json_decode(file_get_contents("data/temp/hash_reference_state.json"), true)["older_list"]; };
		$listed = $github; $github = function () { return 403; }; $out[] = check(10); $out[] = count(preg_grep("/older build/", $log)); $out[] = $older();
		$github = $listed; $out[] = check(); $out[] = $older();', 'reported with its sentence, then over');
}

function test_integrity_alarm_changed_files_are_reported()
{
	$few = 'file_put_contents("includes/f1.php", "<?php // changed");';
	$all = 'foreach (glob("includes/*.php") as $path) { file_put_contents($path, "changed", FILE_APPEND); }';
	$start = '$tags = array("v2026.11.0-beta.202612010900" => "a"); build("a"); check(0); ';
	$refused = ' $github = function () { return 403; };';
	$red = 'missing_or_tampered_files';
	$said = ' $out[] = count(preg_grep("/older build/", $log));';

	_integrity_alarm_same(array($red, 0), $start . $few . $refused . ' $out[] = check(10);' . $said, 'one file, inside the hour');
	_integrity_alarm_same(array($red, $red, 0), $start . $all . ' $out[] = check(10); $out[] = check(10);' . $said, 'every file, GitHub asked in the same check');
	_integrity_alarm_same(array($red, $red), $start . $all . $refused . ' $out[] = check(10); $out[] = check(600);', 'every file, no answer');
	_integrity_alarm_same(array($red), '$tags = array("v2026.11.0" => "a"); $ref = "v2026.11.0"; build("b"); $out[] = check(0);', 'files no tag carries');
}

// Once for each state of the files, twice an hour at most.
function test_integrity_alarm_github_is_not_asked_in_a_loop()
{
	_integrity_alarm_same(array(true, 0, true, 0, true), '
		$tags = array("v2026.11.0-beta.202612010900" => "a"); build("a"); check(0); $n = 0;
		$look = function ($change) use (&$out, &$n) { if ($change) { file_put_contents("includes/f" . $n . ".php", str_repeat("x", ++$n)); } $was = $GLOBALS["asked"]; check($GLOBALS["step"]); return $GLOBALS["asked"] - $was; };
		$step = 5; foreach (glob("includes/*.php") as $path) { file_put_contents($path, "changed", FILE_APPEND); }
		$out[] = ($look(false) > 0); $out[] = $look(false); $out[] = ($look(true) > 0); $out[] = $look(true);
		$step = 61; $out[] = ($look(true) > 0);', 'a new state asks, the same does not, the third in the hour neither');
}

// An update that begins while the files are being read.
function test_integrity_alarm_an_update_begins_during_the_check()
{
	$start = '$tags = array("v2026.11.0-beta.202612010900" => "a", "v2026.11.0-beta.202612020900" => "b"); $ref = "v2026.11.0-beta.202612010900"; build("a"); $out[] = check(0); ';

	_integrity_alarm_same(array('success', 'success', array(), 'success'), $start . '
		$hashed = function () { global $hashed; $hashed = null; $GLOBALS["replacing"] = true; build("b"); };
		$out[] = check(); $out[] = $log; $replacing = false; $ref = "v2026.11.0-beta.202612020900"; $out[] = check();', 'still writing at the end: the last answer');
	_integrity_alarm_same(array('success', 'success', array(), 'success'), $start . '
		$hashed = function () { global $hashed; $hashed = null; build("b"); $GLOBALS["ref"] = "v2026.11.0-beta.202612020900"; };
		$out[] = check(); $out[] = $log; $out[] = check();', 'begun and finished within the check');
}

function test_integrity_alarm_ask_early()
{
	$many = PG_INTEGRITY_BUILD_OFF_MAX + 1;

	pg_assert_same(PG_SECURITY_REFERENCE_MISMATCH_MAX, PG_INTEGRITY_BUILD_OFF_MAX, 'one limit for both');
	pg_assert_true(pg_integrity_ask_early($many, 'b', 'a', array(), 9000), 'a state GitHub was not asked about');
	pg_assert_false(pg_integrity_ask_early(PG_INTEGRITY_BUILD_OFF_MAX, 'b', 'a', array(), 9000), 'a few files');
	pg_assert_true(pg_integrity_ask_early(1, 'b', 'a', array(), 9000, true), 'one file of a checkout that moved to another commit');
	pg_assert_false(pg_integrity_ask_early($many, 'a', 'a', array(), 9000), 'asked about already');
	pg_assert_false(pg_integrity_ask_early($many, 'b', 'a', array(8000, 8100), 9000), 'two in the hour');
	pg_assert_true(pg_integrity_ask_early($many, 'b', 'a', array(5400, 8100), 9000), 'one is over an hour old');
}

// The alert that was sent is told as over once the files compare equal again.
function test_integrity_alarm_sent_alert_is_resolved()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ops_alerts.php');
	$row = function ($state) {
		return pg_ops_alert_row_state(pg_ops_alert_holds('integrity', array('integrity' => pg_ops_alert_integrity_fact($state))));
	};

	pg_assert_same('open', $row(array('last_local_result' => 'missing_or_tampered_files')));
	pg_assert_same('resolved', $row(array('last_local_result' => 'success')));
	pg_assert_same('sent', $row(array('last_local_result' => 'unable_to_fetch_reference')), 'not compared: nobody can tell');
	pg_assert_same('sent', $row(null), 'no check yet');
}

// A checkout runs files no tag carries: they are compared with the list of
// the commit it names, when that lies on a branch of the software's own.
function test_integrity_alarm_checkout_is_compared_with_its_commit()
{
	$start = '$one = str_repeat("1", 40); $two = str_repeat("2", 40); $tags = array("v2026.11.0-beta.202612010900" => "a", $one => "b", $two => "c"); $branches = array($one => "development", $two => "main"); ';
	$red = 'missing_or_tampered_files';

	_integrity_alarm_same(array('success', 'success', array()), $start . 'pull("b", $one); $out[] = check(0); pull("c", $two); $out[] = check(5); $out[] = $log;', 'on development, then pulled to a release');
	_integrity_alarm_same(array($red, 1), $start . 'pull("b", $one); check(0); file_put_contents("includes/f1.php", "changed"); $out[] = check(); $out[] = substr_count(end($log), "includes/");', 'one file changed is reported, that one alone');
	_integrity_alarm_same(array($red), $start . '$branches[$one] = "somebody"; pull("b", $one); $out[] = check(0);', 'a commit on none of the branches');
	_integrity_alarm_same(array($red), $start . '$branches = array(); pull("b", $one); $out[] = check(0);', 'a commit GitHub does not know');
	_integrity_alarm_same(array('success'), $start . 'pull("a", $one); $out[] = check(0);', 'updated since: the files are a beta\'s');
	_integrity_alarm_same(array('success', $red, 'success'), $start . 'pull("b", $one); $out[] = check(0); pull("c", $two); $listed = $github; $github = function () { return 403; }; $out[] = check(5); $github = $listed; $out[] = check();', 'pulled while GitHub does not answer');
}

function test_integrity_alarm_checkout_commit_is_read()
{
	$base = sys_get_temp_dir() . '/pg_integrity_commit_' . bin2hex(random_bytes(6));
	$commit = str_repeat('ab', 20);
	$write = function ($path, $text) use ($base) {
		@mkdir(dirname($base . '/' . $path), 0777, true);
		file_put_contents($base . '/' . $path, $text);
	};
	$write('site/pinegrap/init.php', '');

	pg_assert_same('', pg_integrity_checkout_commit($base . '/site/pinegrap'), 'no checkout');

	$write('site/.git/HEAD', "ref: refs/heads/development\n");
	$write('site/.git/packed-refs', "# pack-refs\n" . $commit . " refs/heads/development\n");
	pg_assert_same($commit, pg_integrity_checkout_commit($base . '/site/pinegrap'), 'a packed branch');

	$write('site/.git/refs/heads/development', str_repeat('cd', 20) . "\n");
	pg_assert_same(str_repeat('cd', 20), pg_integrity_checkout_commit($base . '/site/pinegrap'), 'the loose one is newer');

	$write('site/.git/worktrees/w/HEAD', "ref: refs/heads/development\n");
	$write('site/.git/worktrees/w/commondir', "../..\n");
	$write('tree/.git', "gitdir: ../site/.git/worktrees/w\n");
	$write('tree/pinegrap/init.php', '');
	pg_assert_same(str_repeat('cd', 20), pg_integrity_checkout_commit($base . '/tree/pinegrap'), 'a worktree');

	$write('site/.git/HEAD', "ref: refs/../../secret\n");
	pg_assert_same('', pg_integrity_checkout_commit($base . '/site/pinegrap'), 'no path out of it');

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $path) {
		$path->isDir() ? rmdir((string) $path) : unlink((string) $path);
	}

	rmdir($base);
}
