<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 2026.11.0 data step that counts the comments of form records
 * on designed pages again (upgrade_2026_11_0_comment_record_counts(),
 * 11.0.33): it is called once under its own label after 11.0.31, changes no
 * schema, rebuilds each pair through pg_comment_refresh_record_info() in two
 * walks (pairs with record comments, and counter rows whose comments are
 * gone), reads from the database which of them are still wrong and keeps no
 * marker of its own, pauses by time and ends with a note. The step runs here
 * in PHP processes of its own on a small site kept in memory: whole, pass by
 * pass, and again after the site was put back. Its SQL needs a database and
 * is run in a sandbox.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function comment_record_recount_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
}

// The bodies of the step's functions, by name.
function comment_record_recount_test_functions()
{
	preg_match_all('/^function &?(upgrade_2026_11_0_comment_record_counts[a-z_]*)\([^)]*\) \{\n(.*?)\n\}\n/ms', comment_record_recount_test_source(), $matches, PREG_SET_ORDER);

	$functions = array();

	foreach ($matches as $match) {
		$functions[$match[1]] = $match[2];
	}

	return $functions;
}

function comment_record_recount_test_all()
{
	return implode("\n", comment_record_recount_test_functions());
}

function test_comment_record_recount_is_called_once_after_the_reply_column()
{
	$source = comment_record_recount_test_source();
	$line = "\tupgrade_2026_11_0_comment_record_counts();  // 11.0.33\n";

	pg_assert_same(1, substr_count($source, $line), 'called once');

	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);

	$list = isset($entry[1]) ? $entry[1] : '';
	$replies = strpos($list, "\tupgrade_2026_11_0_comment_replies();        // 11.0.31\n");
	$recount = strpos($list, $line);

	pg_assert_true(($replies !== false) && ($recount !== false) && ($replies < $recount), 'inside the entry function, after 11.0.31');

	preg_match_all('#// (11\.0\.\d+)\n#', $list, $labels);

	pg_assert_same(1, count(array_keys($labels[1], '11.0.33', true)), 'no other step carries 11.0.33');
	pg_assert_same(count($labels[1]), count(array_unique($labels[1])), 'every label of the call list is used once');
}

function test_comment_record_recount_is_data_only()
{
	$functions = comment_record_recount_test_functions();
	$all = comment_record_recount_test_all();

	foreach (array('upgrade_2026_11_0_comment_record_counts', 'upgrade_2026_11_0_comment_record_counts_commented', 'upgrade_2026_11_0_comment_record_counts_stale', 'upgrade_2026_11_0_comment_record_counts_one', 'upgrade_2026_11_0_comment_record_counts_progress') as $name) {
		pg_assert_true(isset($functions[$name]), $name . ' is found');
	}

	foreach (array('ALTER', 'install_add_', 'install_create_table', 'install_modify', 'CREATE TABLE', 'DROP') as $schema) {
		pg_assert_false(strpos($all, $schema) !== false, 'no schema statement: ' . $schema);
	}
}

function test_comment_record_recount_rebuilds_designed_record_pairs()
{
	$functions = comment_record_recount_test_functions();
	$all = comment_record_recount_test_all();

	pg_assert_contains("pg_comment_refresh_record_info(\$page_id, 'submitted_form', \$item_id)", $all, 'each pair is rebuilt by the moderation helper');
	pg_assert_same(2, substr_count($all, "(page.page_type <> 'form item view')"), 'both walks leave classic record pages alone');
	pg_assert_contains("(comments.item_type = 'submitted_form')", $all, 'record comments only');
	pg_assert_contains('NOT EXISTS', isset($functions['upgrade_2026_11_0_comment_record_counts_stale']) ? $functions['upgrade_2026_11_0_comment_record_counts_stale'] : '', 'the second walk takes counter rows whose comments are gone');
	pg_assert_contains("function_exists('pg_comment_refresh_record_info')", isset($functions['upgrade_2026_11_0_comment_record_counts']) ? $functions['upgrade_2026_11_0_comment_record_counts'] : '', 'an out-of-date module is reported, not run into');
}

// The time is asked after the work of a pair, so every pass moves on.
function test_comment_record_recount_asks_the_time_after_the_pair()
{
	$functions = comment_record_recount_test_functions();
	$one = isset($functions['upgrade_2026_11_0_comment_record_counts_one']) ? $functions['upgrade_2026_11_0_comment_record_counts_one'] : '';

	$rebuild = strpos($one, 'pg_comment_refresh_record_info(');
	$guard = strpos($one, 'install_pass_seconds()');

	pg_assert_true(($rebuild !== false) && ($guard !== false) && ($rebuild < $guard), 'the time is asked after the pair');
	pg_assert_false(strpos(comment_record_recount_test_all(), 'install_pass_spent()') !== false, 'not the statement count, which the helper\'s queries do not raise');
	pg_assert_true(preg_match("/install_note\\([^;]+\\);\\s*\$/", $functions['upgrade_2026_11_0_comment_record_counts']) === 1, 'ends with a note for the operator');
}

// Nothing outside the database says what may be skipped.
function test_comment_record_recount_keeps_no_marker()
{
	foreach (array('file_put_contents', 'file_get_contents', 'data/temp', "'done'") as $marker) {
		pg_assert_false(strpos(comment_record_recount_test_all(), $marker) !== false, 'no marker: ' . $marker);
	}
}

/**
 * One pass of the step in a PHP process of its own, on a site in memory.
 *
 * @param array  $site    'comments' and 'info': "page:record" => array(count,
 *                        newest); a pair without an info row has none
 * @param string $dir     the software directory of the site
 * @param int    $seconds what rebuilding one pair takes; the budget is 30
 * @param array  $failing pairs whose rebuild fails
 * @param int    $clock   the seconds earlier steps took of this pass
 * @return array|null site, paused, rebuilt (the pairs, in order), tried,
 *                    note; null when PHP cannot be started again
 */
function comment_record_recount_test_pass(array $site, $dir, $seconds = 0, array $failing = array(), $clock = 0)
{
	return pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
define("PG_FUNCTIONS_DIR", ' . var_export($dir, true) . ');
define("DB_DATABASE", "site");
$site = ' . var_export($site, true) . ';
$failing = ' . var_export($failing, true) . ';
$clock = ' . (int) $clock . ';
$rebuilt = array();
$tried = 0;
$note = "";
class Paused extends Exception {}
function install_pass_seconds() { global $clock; return $clock; }
function install_pause_budget() { return 30; }
function install_pause($text, $wait = 0) { throw new Paused($text); }
function install_note($text) { global $note; $note = $text; }
function install_skipped($text) { install_note($text); }
function install_log($text) {}
function pg_comment_refresh_record_info($page, $type, $item) {
	global $site, $failing, $clock, $rebuilt, $tried;
	$tried++;
	$clock += ' . (int) $seconds . ';
	$pair = (int) $page . ":" . (int) $item;
	if (in_array($pair, $failing, true)) { return false; }
	$site["info"][$pair] = isset($site["comments"][$pair]) ? $site["comments"][$pair] : array(0, 0);
	$rebuilt[] = $pair;
	return true;
}
function pairs($of) {
	global $site;
	$pairs = array();
	foreach (array_keys($site[$of]) as $pair) { $pairs[] = array_map("intval", explode(":", $pair)); }
	sort($pairs);
	return $pairs;
}
function db_values($sql) {
	$page = preg_match("/page_id = \'(\d+)\'/", $sql, $match) ? (int) $match[1] : 0;
	$after = preg_match("/item_id > \'(\d+)\'\)/", $sql, $match) ? (int) $match[1] : 0;
	$from = preg_match("/page_id >= \'(\d+)\'/", $sql, $match) ? (int) $match[1] : 0;
	$values = array();
	foreach (pairs("comments") as $pair) {
		if ($page === 0) { if ($pair[0] >= $from) { $values[$pair[0]] = $pair[0]; } }
		elseif (($pair[0] === $page) && ($pair[1] > $after)) { $values[$pair[1]] = $pair[1]; }
	}
	return ($page === 0) ? array_values($values) : array_slice(array_values($values), 0, 500);
}
function db_items($sql) {
	global $site;
	$rows = array();
	if (strpos($sql, "NOT EXISTS") !== false) {
		preg_match("/page_id > \'(\d+)\'/", $sql, $page);
		preg_match("/submitted_form_id > \'(\d+)\'/", $sql, $item);
		foreach (pairs("info") as $pair) {
			$key = implode(":", $pair);
			if (!isset($site["comments"][$key]) && ($site["info"][$key] !== array(0, 0)) && ($pair > array((int) $page[1], (int) $item[1]))) { $rows[] = array("page_id" => $pair[0], "item_id" => $pair[1]); }
		}
		return array_slice($rows, 0, 500);
	}
	$of = (strpos($sql, "FROM submitted_form_info") !== false) ? "info" : "comments";
	preg_match("/page_id = \'(\d+)\'/", $sql, $page);
	preg_match("/ > \'(\d+)\'\)/", $sql, $after);
	preg_match("/ <= \'(\d+)\'\)/", $sql, $last);
	foreach (pairs($of) as $pair) {
		if (($pair[0] !== (int) $page[1]) || ($pair[1] <= (int) $after[1]) || ($pair[1] > (int) $last[1])) { continue; }
		$values = $site[$of][implode(":", $pair)];
		if ($of === "info") { $rows[] = array("item_id" => (string) $pair[1], "total" => "1", "comments" => (string) $values[0], "newest" => (string) $values[1]); }
		elseif ($values[0] > 0) { $rows[] = array("item_id" => (string) $pair[1], "total" => (string) $values[0], "newest" => "1700000000" . str_pad((string) $values[1], 10, "0", STR_PAD_LEFT)); }
	}
	return $rows;
}
require $pg_dir . "/includes/migrations/2026.11.0.php";
$paused = false;
try { upgrade_2026_11_0_comment_record_counts(); } catch (Paused $e) { $paused = true; }
ksort($site["info"]);
echo json_encode(array("site" => $site, "paused" => $paused, "rebuilt" => $rebuilt, "tried" => $tried, "note" => $note));');
}

// Seven records on two designed pages: wrong counts, a right one, one with
// no counter row, and one whose comments are gone.
function comment_record_recount_test_site()
{
	return array(
		'comments' => array('3:1' => array(2, 11), '3:2' => array(1, 12), '3:4' => array(5, 19), '8:1' => array(1, 20), '8:2' => array(0, 0), '8:5' => array(3, 27)),
		'info'     => array('3:1' => array(0, 0), '3:2' => array(1, 12), '3:4' => array(5, 14), '8:1' => array(0, 0), '8:5' => array(0, 0), '9:7' => array(3, 999)),
	);
}

function comment_record_recount_test_right()
{
	$info = comment_record_recount_test_site()['comments'];
	$info['9:7'] = array(0, 0);

	return $info;
}

// A software directory with an empty data/temp; removed with its files.
function comment_record_recount_test_dir()
{
	$dir = sys_get_temp_dir() . '/pgrecount' . getmypid() . '_' . mt_rand();
	mkdir($dir . '/data/temp', 0755, true);

	return $dir;
}

function comment_record_recount_test_remove($dir)
{
	array_map('unlink', glob($dir . '/data/temp/*'));
	rmdir($dir . '/data/temp');
	rmdir($dir . '/data');
	rmdir($dir);
}

function test_comment_record_recount_runs_again_on_a_restored_database()
{
	$dir = comment_record_recount_test_dir();
	$first = comment_record_recount_test_pass(comment_record_recount_test_site(), $dir);

	if ($first !== null) {
		pg_assert_same(comment_record_recount_test_right(), $first['site']['info'], 'every count is right');
		pg_assert_same(array('3:1', '3:4', '8:1', '8:2', '8:5', '9:7'), $first['rebuilt'], 'only the wrong ones are written');

		$again = comment_record_recount_test_pass($first['site'], $dir);
		pg_assert_same(array(), $again['rebuilt'], 'the same database a second time: nothing to do');

		$restored = comment_record_recount_test_pass(comment_record_recount_test_site(), $dir);
		pg_assert_same(comment_record_recount_test_right(), $restored['site']['info'], 'the dump restored and updated again at once');
	}

	comment_record_recount_test_remove($dir);
}

function test_comment_record_recount_goes_on_after_a_pause_and_a_restore()
{
	$dir = comment_record_recount_test_dir();
	$run = comment_record_recount_test_pass(comment_record_recount_test_site(), $dir, 10);

	if ($run !== null) {
		pg_assert_same(array(true, array('3:1', '3:4', '8:1')), array($run['paused'], $run['rebuilt']), 'three pairs fill the first pass');

		$next = comment_record_recount_test_pass($run['site'], $dir, 9);
		pg_assert_same(array(false, array('8:2', '8:5', '9:7')), array($next['paused'], $next['rebuilt']), 'the next pass does the rest');
		pg_assert_same(comment_record_recount_test_right(), $next['site']['info'], 'every count is right');

		// Paused again, then the dump comes back before the next pass.
		comment_record_recount_test_pass(comment_record_recount_test_site(), $dir, 10);
		$restored = comment_record_recount_test_pass(comment_record_recount_test_site(), $dir);
		pg_assert_same(comment_record_recount_test_right(), $restored['site']['info'], 'a pass over a restored database leaves no record out');
	}

	comment_record_recount_test_remove($dir);
}

// Records that cannot be counted do not make the version pause for ever.
function test_comment_record_recount_ends_when_no_record_can_be_counted()
{
	$dir = comment_record_recount_test_dir();
	$run = comment_record_recount_test_pass(comment_record_recount_test_site(), $dir, 10, array('3:1', '3:4', '8:1', '8:2', '8:5', '9:7'));

	if ($run !== null) {
		pg_assert_false($run['paused'], 'a pass that put nothing right does not ask for another');
		pg_assert_same(3, $run['tried'], 'and stops once its time is used');
		pg_assert_contains('could not be', $run['note'], 'the operator is told');

		$run = comment_record_recount_test_pass(comment_record_recount_test_site(), $dir, 10, array('3:1'));
		pg_assert_true($run['paused'], 'one that put something right does');

		$run = comment_record_recount_test_pass(comment_record_recount_test_site(), $dir, 1, array('3:1'), 40);
		pg_assert_same(array(true, array('3:4')), array($run['paused'], $run['rebuilt']), 'the time of the steps before does not make one failure the end');
	}

	comment_record_recount_test_remove($dir);
}
