<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A copy of a site at another address carries the live site's remote backup
 * destination. Its weekly run sent the copy's archive there under the live
 * week's name and then deleted the live site's older archives. The sending
 * now waits as the other work kept outside does (includes/fn/backup.php,
 * includes/fn/site_outside.php). The run is tried in a PHP process of its
 * own with a fake destination, database and settings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup.php');

// One function of a file as it is written there, '' when the file has none.
function backup_waits_test_source($file, $name)
{
	$found = preg_match('/^function ' . preg_quote($name, '/') . '\(.*?^}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $match);

	return ($found === 1) ? $match[0] : '';
}

// The weekly run on test.shop.example. Returns the steps it took, null when
// PHP cannot be started again.
function backup_waits_test_run($owner, $type, $config, $arrives = true)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgbackup');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('HOSTNAME_SETTING', 'test.shop.example');
if (!class_exists('ZipArchive')) { class ZipArchive { } }

$GLOBALS['steps'] = array();
$GLOBALS['texts'] = array('outside_site' => $owner);

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function log_activity($text, $user) { $GLOBALS['steps'][] = 'log ' . $text; }
function db($sql) { if (strpos($sql, "backup_remote_error = ''") !== false) { $GLOBALS['steps'][] = 'clear the failure'; } }
function db_value($sql) { return '/'; }
function pg_config_text($name) { return isset($GLOBALS['texts'][$name]) ? $GLOBALS['texts'][$name] : ''; }
function pg_config_text_save($name, $value) { $GLOBALS['texts'][$name] = $value; }
function pg_backup_last_error($text) { }
function pg_backup_directory() { return sys_get_temp_dir(); }
function pg_backup_delete_tree($path) { }
function pg_backup_parts_save($work, $state) { }
function pg_cron_lock_extend($name, $seconds) { }
function pg_backup_settings() { return array('backup_keep' => 4, 'backup_remote_type' => $GLOBALS['type'], 'backup_remote_settings' => '', 'backup_remote_error' => 'refused'); }
function pg_backup_settings_ready() { return true; }
function pg_backup_prune($keep) { $GLOBALS['steps'][] = 'prune here'; }
function pg_backup_remote_config() { return array($GLOBALS['type'], $GLOBALS['config']); }
function pg_backup_remote_send($file, $type, $config) { $GLOBALS['steps'][] = 'send'; return array('ok' => $GLOBALS['arrives'], 'error' => ''); }
function pg_backup_remote_record($sent) { $GLOBALS['steps'][] = 'record'; }
function pg_backup_cloud_folder_record($type, $config) { }
function pg_backup_s3_prune($config, $keep) { $GLOBALS['steps'][] = 'prune there'; return array('ok' => true, 'deleted' => array()); }
function pg_backup_cloud_prune($type, $config, $keep) { $GLOBALS['steps'][] = 'prune there'; return array('ok' => true, 'deleted' => array()); }

require $pg_dir . '/includes/fn/site_outside.php';
eval($functions);

touch($folder = sys_get_temp_dir() . '/week.zip');
$done = (pg_backup_run_close('/work', array('name' => 'week', 'runs' => 1, 'closed' => false, 'sends' => 0), 0, 0.0) === 'done');
@unlink($folder);

echo json_encode(array('done' => $done, 'steps' => $GLOBALS['steps'], 'owner' => $GLOBALS['texts']['outside_site']));
PHP;

	// Only what the run needs: the rest of these files would declare the fakes again.
	$functions = backup_waits_test_source('/includes/fn/backup_cloud.php', 'pg_backup_cloud_is_type') . "\n"
		. backup_waits_test_source('/includes/fn/backup_cloud.php', 'pg_backup_cloud_types') . "\n"
		. backup_waits_test_source('/includes/fn/backup.php', 'pg_backup_remote_shared') . "\n"
		. backup_waits_test_source('/includes/fn/backup_auto.php', 'pg_backup_run_close') . "\n"
		. backup_waits_test_source('/includes/fn/backup_auto.php', 'pg_backup_run_remote');

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$owner = ' . var_export((string) $owner, true) . ";\n"
		. '$type = ' . var_export((string) $type, true) . ";\n"
		. '$config = ' . var_export($config, true) . ";\n"
		. '$arrives = ' . var_export($arrives, true) . ";\n"
		. '$functions = ' . var_export($functions, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result) && isset($result['steps'])) ? $result : array('done' => false, 'steps' => array('error: ' . implode("\n", $lines)), 'owner' => null);
}

function test_backup_remote_copy_waits_on_a_copy_of_the_site()
{
	foreach (array('s3' => array(), 'ftp' => array(), 'dropbox' => array('folder' => 'Backups/Shop')) as $type => $config) {
		$run = backup_waits_test_run('shop.example', $type, $config);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_true($run['done'], $type . ': the backup on the disk is taken');
		pg_assert_same(4, count($run['steps']), $type . ': ' . implode(' | ', $run['steps']));
		pg_assert_true(in_array('prune here', $run['steps'], true), $type . ': the retention on the disk goes on');
		pg_assert_same(array(), array_values(array_intersect(array('send', 'record', 'prune there'), $run['steps'])), $type . ': nothing sent, recorded or deleted there');
		pg_assert_true(in_array('clear the failure', $run['steps'], true), $type . ': the live site\'s failure is not this copy\'s');
		pg_assert_same('shop.example', $run['owner'], $type . ': the destination stays the live site\'s');
	}
}

function test_backup_remote_copy_goes_on_where_it_is_this_sites()
{
	$sent = array('send', 'record', 'prune there');

	foreach (array(
		array('test.shop.example', 's3', array(), 'its own destination'),
		array('', 's3', array(), 'the first run puts this address on record'),
		array('shop.example', 'dropbox', array('folder' => ''), 'an empty folder box is a folder named after the address'),
	) as $case) {
		$run = backup_waits_test_run($case[0], $case[1], $case[2]);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same($sent, array_values(array_intersect($run['steps'], $sent)), $case[3] . ': ' . implode(' | ', $run['steps']));
	}
}

function test_backup_remote_copy_that_failed_deletes_nothing_there()
{
	foreach (array('s3', 'ftp', 'gdrive', 'onedrive', 'dropbox') as $type) {
		$run = backup_waits_test_run('test.shop.example', $type, array('folder' => ''), false);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same(array('send', 'record'), array_values(array_intersect($run['steps'], array('send', 'record', 'prune there'))), $type . ': ' . implode(' | ', $run['steps']));
	}
}

function test_backup_remote_shared_destinations()
{
	if (!function_exists('pg_backup_remote_shared')) {
		pg_assert_true(false, 'no pg_backup_remote_shared()');
		return;
	}

	pg_assert_true(pg_backup_remote_shared('s3', array()));
	pg_assert_true(pg_backup_remote_shared('ftp', array()));
	pg_assert_true(pg_backup_remote_shared('dropbox', array('folder' => 'Backups')), 'a named folder is the live site\'s');
	pg_assert_false(pg_backup_remote_shared('dropbox', array('folder' => '')), 'the default folder carries the address');
	pg_assert_false(pg_backup_remote_shared('', array()), 'no remote copy');
}
