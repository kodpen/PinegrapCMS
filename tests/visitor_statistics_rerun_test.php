<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the steps of 2026.3.4 and 2026.3.8 leave the visitor statistics
 * of a site alone that is past them (the steps run again from Repair
 * Software), and still fill them on the way up from an older version.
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
 * Runs both steps in a PHP process of its own, on a stand-in database that
 * has the tables of $tables.
 *
 * @return array written: the statements that touch the statistics, notes:
 *               what the steps told, by version
 */
function _vsr_run(array $tables)
{
	$file = tempnam(sys_get_temp_dir(), 'pgvsr');
	file_put_contents($file, "<?php\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . '; $tables = ' . var_export($tables, true) . ";\n" . <<<'PHP'
define('INSTALL_OR_UPDATE', true);
$written = array();
function e($text) { return $text; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db($sql) {
	$sql = trim(preg_replace('/\s+/', ' ', $sql));
	if (preg_match('/^(TRUNCATE|UPDATE config|DELETE)/', $sql)) { $GLOBALS['written'][] = $sql; }
	return true;
}
function db_item($sql) { return array('there' => 1); }
function db_items($sql) { return array(); }
function db_value($sql) {
	if (preg_match("/TABLE_NAME = '(\w+)'/", $sql, $table)) { return in_array($table[1], $GLOBALS['tables'], true) ? 1 : 0; }
	return 50;
}
$versions = array();
require $pg_dir . '/includes/migrations/runner.php';
require $pg_dir . '/includes/migrations/2026.3.4.php';
require $pg_dir . '/includes/migrations/2026.3.8.php';
foreach (array('2026.3.4' => 'upgrade_to_2026_3_4', '2026.3.8' => 'upgrade_to_2026_3_8') as $version => $step) {
	$install_runner['version'] = $version;
	$step();
}
echo json_encode(array('written' => $written, 'notes' => install_told()));
PHP
	);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stdout -d error_reporting=-1 ' . escapeshellarg($file), $out, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $out), true);

	return is_array($result) ? $result : array('written' => null, 'notes' => null, 'raw' => implode("\n", $out));
}

function test_visitor_statistics_an_update_from_an_older_version_fills_them()
{
	// Cut after 2026.3.8's tables came and started again: the table of
	// 2026.4.1 is not there yet.
	$r = _vsr_run(array('visitor_stats_hourly', 'visitor_content_hourly', 'config'));

	pg_assert_same(4, count((array) $r['written']), json_encode($r));
	pg_assert_true(in_array('TRUNCATE visitor_content_hourly', (array) $r['written'], true), 'the first rebuild');
	pg_assert_same(array(), $r['notes']);
}

function test_visitor_statistics_a_rerun_leaves_them_and_says_so()
{
	$r = _vsr_run(array('visitor_stats_hourly', 'visitor_content_hourly', 'config', 'submitted_form_view_stats'));

	pg_assert_same(array(), $r['written'], json_encode($r));

	foreach (array('2026.3.4', '2026.3.8') as $version) {
		pg_assert_contains('were left as they are', json_encode(isset($r['notes'][$version]) ? $r['notes'][$version] : ''), $version);
	}
}
