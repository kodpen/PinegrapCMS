<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the count of the old article views into the daily table
 * (pg_sfv_backfill_step(), includes/fn/seo.php) and the step of version
 * 2026.4.1 that starts it: whatever is cut or run again, no view is counted
 * twice.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs $body in a PHP process of its own over a small stand-in database: two
 * full days of old views and one begun, the daily counts, the three config
 * columns and one transaction. $config_rolls_back is false for a site whose
 * config table is MyISAM.
 *
 * @return array what $body returns
 */
function _avb_run($body, $config_rolls_back = true)
{
	$script = <<<'PHP'
class db { public static $con = true; }
class Cut extends Exception {}

$day = strtotime('-2 days', strtotime(date('Y-m-d')));
$GLOBALS['w'] = array(
	'old' => array($day + 60, $day + 120, $day + 90000, $day + 90060, $day + 90120, strtotime(date('Y-m-d')) + 0),
	'stats' => array(),
	'config' => array('sfv_rollup_cutover' => 0, 'sfv_rollup_cursor' => 0, 'sfv_rollup_done' => 0),
	'before' => null, 'rows' => 0, 'cut' => '', 'other' => null, 'columns' => true,
);

// A cut: the connection goes, and with it what was not committed.
function cut_at($name)
{
	if ($GLOBALS['w']['cut'] !== $name) {
		return;
	}
	$GLOBALS['w']['cut'] = '';
	back();
	throw new Cut($name);
}
function back()
{
	$w = &$GLOBALS['w'];
	if ($w['before'] !== null) {
		$w['stats'] = $w['before']['stats'];
		if (CONFIG_ROLLS_BACK) {
			$w['config'] = $w['before']['config'];
		}
	}
	$w['before'] = null;
}
function run_sql($sql, $params = array())
{
	$w = &$GLOBALS['w'];
	$sql = trim(preg_replace('/\s+/', ' ', $sql));
	if ($sql === 'START TRANSACTION') { $w['before'] = array('stats' => $w['stats'], 'config' => $w['config']); return true; }
	if ($sql === 'COMMIT') { $w['before'] = null; return true; }
	if ($sql === 'ROLLBACK') { back(); return true; }
	if (strpos($sql, 'CREATE TABLE IF NOT EXISTS submitted_form_view_stats') === 0) { return true; }
	if (strpos($sql, 'INSERT INTO submitted_form_view_stats') === 0) {
		cut_at('before the counts');
		foreach ($w['old'] as $time) {
			if ($time >= $params[0] && $time < $params[1]) {
				$key = date('Y-m-d', $time);
				$w['stats'][$key] = (isset($w['stats'][$key]) ? $w['stats'][$key] : 0) + 1;
			}
		}
		if ($w['other'] !== null) { $w['config']['sfv_rollup_cursor'] = $w['other']; $w['other'] = null; }
		cut_at('after the counts');
		return true;
	}
	if (strpos($sql, 'UPDATE config SET sfv_rollup_cursor = ? WHERE') === 0) {
		$w['rows'] = ($w['config']['sfv_rollup_cursor'] === $params[1]) ? 1 : 0;
		if ($w['rows']) { $w['config']['sfv_rollup_cursor'] = $params[0]; }
		return true;
	}
	if (strpos($sql, 'UPDATE config SET') === 0) {
		cut_at('before the start');
		preg_match_all("/(sfv_\w+) = '?(\d+)'?/", $sql, $set, PREG_SET_ORDER);
		foreach ($set as $one) { $w['config'][$one[1]] = (int) $one[2]; }
		return true;
	}
	throw new Exception('unexpected statement: ' . $sql);
}
function db($sql) { return run_sql($sql); }
function db_q($sql, $params = array()) { return run_sql($sql, $params); }
function db_item($sql)
{
	if (strpos($sql, 'SHOW') === 0) { return array('there' => 1); }
	return $GLOBALS['w']['config'];
}
function db_value($sql)
{
	if ($sql === 'SELECT ROW_COUNT()') { return $GLOBALS['w']['rows']; }
	if (strpos($sql, 'SELECT MIN(timestamp)') === 0) { return min($GLOBALS['w']['old']); }
	return $GLOBALS['w']['config']['sfv_rollup_cutover'];
}
function pg_schema_has() { return true; }
function pg_schema_forget() {}
function pg_site_session_zone_set() {}
function step() { try { upgrade_to_2026_4_1(); return 'done'; } catch (Cut $e) { return $e->getMessage(); } }

define('INSTALL_OR_UPDATE', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/fn/seo.php';
require $pg_dir . '/includes/migrations/2026.4.1.php';
PHP;

	$file = tempnam(sys_get_temp_dir(), 'pgavb');
	file_put_contents($file, "<?php\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. "date_default_timezone_set('UTC');\n"
		. "define('CONFIG_ROLLS_BACK', " . ($config_rolls_back ? 'true' : 'false') . ");\n"
		. $script . "\n" . 'echo json_encode((function () {' . "\n" . $body . "\n" . '})());');

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stdout -d error_reporting=-1 ' . escapeshellarg($file), $out, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $out), true);

	return is_array($result) ? $result : array('raw' => implode("\n", $out));
}

function test_article_views_a_repeated_step_counts_nothing_again()
{
	$r = _avb_run('step(); $once = $GLOBALS["w"]["stats"]; $start = $GLOBALS["w"]["config"]["sfv_rollup_cutover"]; $GLOBALS["w"]["old"][] = time() + 5; step(); step();
		return array("once" => array_values($once), "again" => array_values($GLOBALS["w"]["stats"]), "same" => ($start === $GLOBALS["w"]["config"]["sfv_rollup_cutover"]), "done" => $GLOBALS["w"]["config"]["sfv_rollup_done"]);');

	pg_assert_same(array('once' => array(2, 3, 1), 'again' => array(2, 3, 1), 'same' => true, 'done' => 1), $r);
}

function test_article_views_a_cut_before_the_start_begins_again()
{
	$r = _avb_run('$GLOBALS["w"]["cut"] = "before the start"; $first = step(); $empty = $GLOBALS["w"]["config"]["sfv_rollup_cutover"]; $second = step();
		return array($first, $empty, $second, array_values($GLOBALS["w"]["stats"]), $GLOBALS["w"]["config"]["sfv_rollup_done"]);');

	pg_assert_same(array('before the start', 0, 'done', array(2, 3, 1), 1), $r);
}

function test_article_views_a_cut_between_the_counts_and_the_cursor_adds_no_day_twice()
{
	foreach (array(true, false) as $config_rolls_back) {
		foreach (array('before the counts', 'after the counts') as $cut) {
			$r = _avb_run('$GLOBALS["w"]["cut"] = "' . $cut . '"; $first = step(); $second = step();
				return array($first, $second, array_values($GLOBALS["w"]["stats"]));', $config_rolls_back);

			pg_assert_same(array($cut, 'done', array(2, 3, 1)), $r, $cut . ($config_rolls_back ? '' : ', config is MyISAM'));
		}
	}
}

// Two requests read the same cursor: the one that finds it moved takes its
// counts back.
function test_article_views_a_day_another_request_counted_is_left()
{
	$r = _avb_run('step(); $w = &$GLOBALS["w"]; $w["stats"] = array(); $w["config"]["sfv_rollup_done"] = 0; $w["config"]["sfv_rollup_cursor"] = strtotime("-2 days", strtotime(date("Y-m-d"))); $w["other"] = $w["config"]["sfv_rollup_cursor"] + 86400;
		$state = pg_sfv_backfill_step(3); return array($w["stats"], $state["done"]);', false);

	pg_assert_same(array(array(), false), $r);
}
