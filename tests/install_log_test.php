<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the installer's answer when loading the starter site or a backup
 * fails: the form comes back with the server's reason and the statement,
 * whether the database has no log table yet, cannot take the site log line or
 * can. The installer's own closure runs in a child process on fake helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Runs $install_restore_failed for a failed statement. $log is 'none' (no log
// table), 'full' (its INSERT fails) or 'ok'. Returns what the form was given,
// or array('raw' => output) when the request ended before that.
function install_log_test_fail($log)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$start = (int) strpos($source, '$install_restore_failed = function (');
	$closure = substr($source, $start, strpos($source, "\n\t\t};", $start) - $start) . "\n};";

	$file = tempnam(sys_get_temp_dir(), 'pginstlog');
	$fakes = <<<'PHP'
class db { public static $con = true; }
class InstallLogTestForm { public $errors = array(); public function mark_error($field, $text) { $this->errors[] = $text; } }
$GLOBALS['written'] = array();
$GLOBALS['throws'] = false;
function lang($text) { return is_array($text) ? $text['string'] . ' ' . implode(' ', (array) $text['vars']) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function pg_error_throws($set = null) { if ($set !== null) { $GLOBALS['throws'] = $set; } return $GLOBALS['throws']; }
function pg_restore_discard() {}
function pg_restore_state_error() { return 'the progress cannot be written'; }
function pg_restore_disk_error($error) { return strpos($error, 'No space left') !== false; }
function pg_restore_prefix_new() { return 'pgr_new_'; }
function pg_restore_tables($prefix) { return array(); }
function get_install_log_username() { return ''; }
function db_values($sql) { return ($GLOBALS['log'] === 'none') ? array() : array('log'); }
function log_activity($text, $user = '') {
	if ($GLOBALS['log'] === 'ok') { $GLOBALS['written'][] = $text; return; }
	if ($GLOBALS['throws']) { throw new RuntimeException('Query failed.'); }
	exit("Query failed. Table 'pg_empty.log' doesn't exist");
}
function return_to_form() { echo json_encode(array('errors' => $GLOBALS['liveform']->errors, 'written' => count($GLOBALS['written']), 'throws' => $GLOBALS['throws'])); exit; }
$liveform = new InstallLogTestForm();
$install_restore = array('folder' => 'english_default');
if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/install_log.php')) { require PG_FUNCTIONS_DIR . '/includes/fn/install_log.php'; }
PHP;

	file_put_contents($file, "<?php\nini_set('error_log', '" . (DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null') . "');\n"
		. "define('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
		. '$GLOBALS[\'log\'] = ' . var_export($log, true) . ";\n" . $fakes . "\n" . $closure . "\n"
		. '$install_restore_failed("CREATE command denied to user \'u\'@\'localhost\' for table \'pg_new_ad_regions\'", "CREATE TABLE `ad_regions` (");' . "\n");

	$out = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$answer = json_decode(implode("\n", $out), true);

	return is_array($answer) ? $answer : array('raw' => implode("\n", $out));
}

function test_install_log_failed_load_says_the_reason()
{
	foreach (array('none' => 0, 'full' => 0, 'ok' => 1) as $log => $written) {
		$answer = install_log_test_fail($log);

		pg_assert_true(isset($answer['errors']), $log . ': the form comes back, not: ' . (isset($answer['raw']) ? $answer['raw'] : ''));

		if (!isset($answer['errors'])) {
			continue;
		}

		pg_assert_same(1, count($answer['errors']), $log . ': one message');
		pg_assert_contains('CREATE command denied to user', $answer['errors'][0], $log . ': the server\'s reason');
		pg_assert_contains('CREATE TABLE `ad_regions` (', $answer['errors'][0], $log . ': the statement');
		pg_assert_same($written, $answer['written'], $log . ': the site log');
		pg_assert_same(false, $answer['throws'], $log . ': output_error() prints again afterwards');
	}
}

// The other requests that may meet a database without a site: a backup of a
// newer version, a discarded restore, an expired session.
function test_install_log_requests_without_a_site()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	foreach (array('The backup {var:1} could not be restored: {var:2}' => 2, 'The unfinished restore of the backup {var:1} was discarded.' => 1) as $text => $count) {
		pg_assert_same($count, preg_match_all('/^\s*pg_install_log_activity\(.*' . preg_quote($text, '/') . '/m', $source), $text);
		pg_assert_same(0, preg_match_all('/^\s*log_activity\(.*' . preg_quote($text, '/') . '/m', $source), $text . ' ends no request');
	}

	$start = (int) strpos($source, '// If the token does not exist in the session,');
	$block = substr($source, $start, strpos($source, 'exit(', $start) - $start);
	pg_assert_contains('pg_install_log_activity(', $block, 'the expired session');
}
