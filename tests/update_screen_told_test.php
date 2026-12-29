<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the notes the upgrade screen shows after an update that went
 * well (includes/install/told.php): the requests of one update joined with
 * each text once, what is shown and in which order, the two parts as text,
 * their places in the result, and the kinds the runner gives its notes
 * (includes/migrations/runner.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/install/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/states.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/told.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_update_told_joins_the_passes_with_each_text_once()
{
	$first = array('2026.11.0' => array(array('A', 'tell'), array('B', 'tell'), array('File x', 'do')));
	$second = array('2026.11.0' => array(array('B', 'do'), array('C', 'tell'), array('A', 'tell')));

	pg_assert_same(
		array('2026.11.0' => array(array('A', 'tell'), array('B', 'do'), array('File x', 'do'), array('C', 'tell'))),
		pg_install_told_join($first, $second),
		'a note only the first pass wrote stays, and one that was a to-do in either pass is one'
	);

	pg_assert_same($first, pg_install_told_join(json_decode(json_encode($first), true), array()), 'read back from the file');

	foreach (array(null, 'x', array('2026.4.8' => 'x'), array('2026.4.8' => array('x', array('only a text'), array(1, 'do'), array('', 'do')))) as $broken) {
		pg_assert_same($first, pg_install_told_join($broken, $first), 'a broken file is no note');
	}

	pg_assert_same(array(array('404', 'tell')), pg_install_told_join(null, array('1.0' => array(array('404', 'tell'))))['1.0'], 'a text of digits stays a text');
}

function test_update_told_shows_the_newest_version_first()
{
	$told = array(
		'-' => array(array('no version', 'tell')),
		'2026.4.9' => array(array('older', 'tell'), array('key', 'do')),
		'2026.4.10' => array(array('old 1', 'tell'), array('old 2', 'tell')),
		'2026.11.0' => array(array('new', 'tell'), array('file', 'do'), array('key', 'do'), array('undone', 'do')),
	);

	$shown = pg_install_told_shown($told, array('undone'));

	pg_assert_same(array('file', 'key'), $shown['todo'], 'each once, without what the result names as undone');
	pg_assert_same(array('2026.11.0', '2026.4.10', '2026.4.9', '-'), array_map('strval', array_keys($shown['changes'])));
	pg_assert_same(array('old 1', 'old 2'), $shown['changes']['2026.4.10'], 'in the order the steps said them');
	pg_assert_same(5, $shown['count']);
	pg_assert_same(array('todo' => array(), 'room' => array(), 'refused' => array(), 'changes' => array(), 'count' => 0), pg_install_told_shown(array()));
}

function test_update_told_keeps_one_update_in_its_file()
{
	$path = tempnam(sys_get_temp_dir(), 'pgtold');
	$a = array('2026.4.9' => array(array('A', 'tell')));
	$b = array('2026.11.0' => array(array('B', 'do')));

	file_put_contents($path, json_encode(array('2025.1' => array(array('an earlier update', 'do')))));

	pg_assert_same($a, pg_install_told_keep($a, true, $path), 'the first request starts anew');
	pg_assert_same($a + $b, pg_install_told_keep($b, false, $path));
	pg_assert_same($a + $b, pg_install_told_keep(array(), false, $path), 'a request asked again after a cut answer has them all');
	pg_assert_same(array(), pg_install_told_keep(array(), true, $path), 'and the next update none of them');

	unlink($path);
}

function test_update_told_is_drawn_as_text()
{
	$shown = pg_install_told_shown(array('2026.11.0' => array(array('<b>x</b> {count}', 'tell'), array('<i>y</i> {from}', 'do'))));
	$todo = pg_install_ui_told_todo($shown);
	$changes = pg_install_ui_told_changes($shown);

	pg_assert_contains('<li>&lt;i&gt;y&lt;/i&gt; &#123;from}</li>', $todo, 'neither markup nor a place of the result to fill in');
	pg_assert_contains(h(lang('To do after this update')), $todo);
	pg_assert_contains('theme-warning', $todo);
	pg_assert_contains('<li>&lt;b&gt;x&lt;/b&gt; &#123;count}</li>', $changes);
	pg_assert_contains('>2026.11.0</h3>', $changes, 'the version is its heading');
	pg_assert_contains('<summary>' . h(lang('What changed on this site')) . ' <span class="pg-text-meta">1</span></summary>', $changes, 'folded, with the count');

	$none = pg_install_told_shown(array());
	pg_assert_same('', pg_install_ui_told_todo($none) . pg_install_ui_told_changes($none), 'nothing said, nothing drawn');

	foreach (array(pg_install_ui_upgrade_done(array(), $shown), pg_install_ui_upgrade_done(array('x'), $shown), pg_install_ui_upgraded('1', '2', array(), $shown), pg_install_ui_upgraded('1', '2', array('x'), $shown)) as $index => $result) {
		$way_on = strpos($result, 'pg-button-fill');
		pg_assert_true(($way_on !== false) && (strpos($result, 'pg_install_todo') < $way_on) && (strpos($result, 'pg_install_changes') > $way_on), 'result ' . $index . ': to do above the way on, what changed under it');
	}

	pg_assert_same(pg_install_ui_upgrade_done(), pg_install_ui_upgrade_done(array(), $none), 'a result without notes is as before');
}

function test_update_told_kinds_come_from_the_runner()
{
	$run = pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
define("PG_FUNCTIONS_DIR", $pg_dir);
function lang($text) { return is_array($text) ? $text["string"] : $text; }
require $pg_dir . "/includes/migrations/runner.php";
$install_runner["version"] = "2026.11.0";
install_note("for people");
install_note("to do", "do");
install_ran("t.c added");
install_skipped("t.c already exists");
install_undone("upgrade_2026_11_0_x", "lacks a table");
try { install_pause("goes on"); } catch (InstallPauseException $e) {}
echo json_encode(array(install_told(), install_notes("2026.11.0")));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('2026.11.0' => array(array('for people', 'tell'), array('to do', 'do'))), $run[0]);
	pg_assert_same(array('for people', 'to do', 't.c added', 't.c already exists', 'lacks a table', 'goes on'), $run[1], 'under an error all of them stand, as before');
}

// What an owner reads after the update is in the site's language: a note of
// the open version that is no technical line goes through lang().
function test_update_told_notes_of_the_open_version_are_translated()
{
	$tokens = token_get_all((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php'));
	$told = 0;

	foreach ($tokens as $index => $token) {
		if (!is_array($token) || ($token[0] !== T_STRING) || ($token[1] !== 'install_note')) {
			continue;
		}

		$call = '';
		$depth = 0;

		for ($i = $index + 1; isset($tokens[$i]); $i++) {
			$call .= is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
			$depth += ($tokens[$i] === '(') ? 1 : (($tokens[$i] === ')') ? -1 : 0);

			if ($depth === 0) {
				break;
			}
		}

		if (preg_match("/, 'work'\\)$/", $call)) {
			continue;
		}

		$told++;
		pg_assert_contains('lang(', $call, 'line ' . $token[2] . ': through lang(), or the kind work');
	}

	pg_assert_true($told > 0);
}

function test_update_told_table_left_for_room_is_named_openly()
{
	$said = array('2026.4.8' => array(array('orders', 'room'), array('Orders: left on MyISAM: orders', 'tell'), array('visitors', 'room')));
	$told = pg_install_told_join(json_decode(json_encode(pg_install_told_join(null, $said)), true), array('2026.4.8' => array(array('orders', 'room'))));

	pg_assert_same(array('orders', 'room'), $told['2026.4.8'][0], 'the kind outlives the requests of one update');

	$shown = pg_install_told_shown($told);

	pg_assert_same(array('orders', 'visitors'), $shown['room'], 'each table once');
	pg_assert_same(array('2026.4.8' => array('Orders: left on MyISAM: orders')), $shown['changes'], 'a table is no line of the folded list');
	pg_assert_same(1, $shown['count']);

	$html = pg_install_ui_told_todo($shown);

	pg_assert_true(strpos($html, 'orders, visitors') !== false, 'one line names them all');
	pg_assert_true(strpos($html, 'href="../database_engine.php"') !== false, 'and leads to the screen that moves them');
	pg_assert_true(strpos($html, '<details') === false, 'not folded');

	$engines = array('orders' => 'innodb', 'visitors' => 'myisam');
	$still = pg_install_told_still($shown, function ($table) use ($engines) {
		return $engines[$table];
	});

	pg_assert_same(array('visitors'), $still['room'], 'a table a later pass did move is not named');

	$engines['visitors'] = '';
	$none = pg_install_told_still($shown, function ($table) use ($engines) {
		return $engines[$table];
	});

	pg_assert_same('', pg_install_ui_told_todo($none), 'nothing left, no notice');
}

function test_update_told_left_table_kind_comes_from_the_error()
{
	$out = pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
define("PG_FUNCTIONS_DIR", $pg_dir);
ini_set("error_log", "/dev/null");
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function pg_restore_disk_error($error) { return strpos($error, "No space left") !== false; }
function pg_innodb_convert_table($table, $options) { global $answer; return $answer + array("table" => $table, "errno" => 0, "error" => ""); }
function pg_innodb_state_text($result) { return $result["state"] . " " . $result["table"]; }
require $pg_dir . "/includes/migrations/runner.php";
$install_runner["version"] = "2026.4.8";
$out = array();
foreach (array(
	array("state" => "failed", "errno" => 1114, "error" => "The table is full"),
	array("state" => "failed", "errno" => 1021, "error" => "Disk full"),
	array("state" => "failed", "errno" => 1030, "error" => "Got error 28 No space left on device"),
	array("state" => "failed", "errno" => 1064, "error" => "syntax"),
	array("state" => "aborted"),
	array("state" => "deferred"),
	array("state" => "too_wide"),
	array("state" => "converted"),
) as $answer) {
	$install_runner["told"] = array();
	install_move_to_innodb("orders");
	$out[] = install_told() ? install_told()["2026.4.8"] : array();
}
echo json_encode($out);');

	if ($out === null) {
		return;
	}

	$room = array(array('orders', 'room'));

	pg_assert_same(array($room, $room, $room, array(array('orders', 'refused')), array(array('aborted orders', 'do')),
		array(array('deferred orders', 'tell')), array(array('too_wide orders', 'tell')), array()), $out, 'a failure is open, a table left by design is a line of its own in the folded list');
}

function test_update_told_refused_table_reads_unlike_a_full_disk()
{
	$shown = pg_install_told_shown(pg_install_told_join(null, array('2026.4.8' => array(array('orders', 'room'), array('contacts', 'refused')))));
	$html = pg_install_ui_told_todo($shown);

	pg_assert_same(2, substr_count($html, '<li>'));
	pg_assert_same(2, substr_count($html, 'href="../database_engine.php"'));
	pg_assert_same(array(), $shown['changes']);

	$moved = pg_install_told_still($shown, function ($table) {
		return ($table === 'orders') ? 'myisam' : 'innodb';
	});

	pg_assert_same(array(array('orders'), array()), array($moved['room'], $moved['refused']));
}

// One line for a whole group named a table that failed and one left by
// design alike.
function test_update_told_step_joins_no_tables_left_behind()
{
	$step = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.4.8.php');

	pg_assert_same(false, strpos($step, 'left on MyISAM: {var:2}'));
}
