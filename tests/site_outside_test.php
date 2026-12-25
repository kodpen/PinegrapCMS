<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A copy of a site at another address (a backup restored elsewhere) holds
 * the same object store as the live site, but not the files uploaded there
 * since: its daily sweep deleted them as objects of no file, and a file
 * replaced on the copy went up over the live site's
 * (includes/fn/site_outside.php, includes/fn/file_storage.php). The sweep
 * and the move run in a PHP process of their own with fake store, database
 * and settings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/site_outside.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_outside.php');
}

// The sweep and one tick of the move on the site test.shop.example, whose
// record names $owner. $mode is the stored switch: '1' to the store, 'back'.
// Returns the calls made, null when PHP cannot be started again.
function site_outside_test_run($owner, $mode = '1')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgoutside');
	$dir = @tempnam(sys_get_temp_dir(), 'pgoutdir');

	if (($file === false) || ($dir === false)) {
		return null;
	}

	@unlink($dir);
	@mkdir($dir, 0755, true);

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('FILE_DIRECTORY_PATH', $files_dir);
define('HOSTNAME_SETTING', 'test.shop.example');

$GLOBALS['calls'] = array();
$GLOBALS['texts'] = array('object_storage_files' => $mode, 'outside_site' => $owner);

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function e($value) { return addslashes((string) $value); }
function get_mime_type($type) { return 'image/jpeg'; }
function log_activity($text, $user) { }
function pg_basename($name) { return basename((string) $name); }
function pg_file_withheld($name) { return false; }
function pg_schema_has($table, $column = null) { return true; }
function pg_config_text($name) { return isset($GLOBALS['texts'][$name]) ? $GLOBALS['texts'][$name] : ''; }
function pg_config_text_save($name, $value) { $GLOBALS['texts'][$name] = $value; }
function pg_os_app_key() { return 'object_storage'; }
function pg_os_settings() { return array('enabled' => true); }
function pg_os_ready($config) { return true; }
function pg_os_fail($code, $message) { return array('ok' => false, 'code' => $code, 'message' => $message); }
function pg_os_put($config, $key, $file, $options = array()) { $GLOBALS['calls'][] = 'put ' . $key; return pg_os_fail('x', 'x'); }
function pg_os_get($config, $key, $file) { $GLOBALS['calls'][] = 'get ' . $key; return pg_os_fail('x', 'x'); }
function pg_os_delete($config, $key) { $GLOBALS['calls'][] = 'delete ' . $key; return array('ok' => true); }
function pg_os_list($config, $prefix, $options = array()) { return array('ok' => true, 'items' => array(array('key' => 'files/900/uploaded-on-the-live-site.jpg', 'modified' => time() - 200000)), 'truncated' => false); }
function db_value($sql) { return (strpos($sql, 'path') !== false) ? '/' : '0'; }
function db_items($sql) { return array(array('id' => 5, 'name' => 'photo.jpg', 'type' => 'jpg', 'design' => 0, 'theme' => 0, 'storage_key' => 'files/5/photo.jpg')); }

file_put_contents(FILE_DIRECTORY_PATH . '/photo.jpg', 'twelve bytes');

if (is_file($pg_dir . '/includes/fn/site_outside.php')) {
	require $pg_dir . '/includes/fn/site_outside.php';
}

// The rows' keys come from mysqli itself; here no row names the live file.
$source = file_get_contents($pg_dir . '/includes/fn/file_storage.php');
$source = str_replace('function pg_file_storage_referenced_keys()', 'function pg_file_storage_referenced_keys_unused()', $source);
eval('?>' . $source);
function pg_file_storage_referenced_keys() { return array('files/5/photo.jpg' => true); }

if ($mode === 'back') {
	unlink(FILE_DIRECTORY_PATH . '/photo.jpg');
}

pg_file_storage_orphan_sweep();
pg_file_move_run(20, 20);

echo json_encode(array('calls' => $GLOBALS['calls'], 'owner' => $GLOBALS['texts']['outside_site']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$files_dir = ' . var_export($dir, true) . ";\n"
		. '$owner = ' . var_export((string) $owner, true) . ";\n"
		. '$mode = ' . var_export((string) $mode, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	array_map('unlink', (array) glob($dir . '/*'));
	@rmdir($dir);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result) && isset($result['calls'])) ? $result : array('calls' => array('error: ' . implode("\n", $lines)), 'owner' => null);
}

function test_site_outside_copy_leaves_the_live_store_alone()
{
	$run = site_outside_test_run('shop.example');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(), $run['calls'], 'nothing deleted from or sent to the live site\'s store');
	pg_assert_same('shop.example', $run['owner'], 'the store stays the live site\'s');
}

function test_site_outside_copy_may_fetch_its_files()
{
	$run = site_outside_test_run('shop.example', 'back');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('get files/5/photo.jpg'), $run['calls'], 'reading takes nothing from the live site');
}

function test_site_outside_owner_works_as_before()
{
	foreach (array('test.shop.example' => 'its own store', '' => 'the first run puts this address on record') as $owner => $why) {
		$run = site_outside_test_run($owner);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same(array('delete files/900/uploaded-on-the-live-site.jpg', 'put files/5/photo.jpg'), $run['calls'], $why);
		pg_assert_same('test.shop.example', $run['owner'], $why);
	}
}

function test_site_outside_addresses()
{
	if (!function_exists('pg_outside_address')) {
		pg_assert_true(false, 'no pg_outside_address()');
		return;
	}

	pg_assert_same('shop.example', pg_outside_address(' WWW.Shop.Example ', '/'), 'case and www. make no other site');
	pg_assert_same('shop.example/test', pg_outside_address('shop.example', '/test/'), 'a copy in a folder of the same host is another site');
	pg_assert_same('127.0.0.1:8000', pg_outside_address('127.0.0.1:8000', ''), 'the port is part of it');
	pg_assert_same('', pg_outside_address('', '/test/'), 'no host, no address');

	pg_assert_true(pg_outside_differs('shop.example', 'test.shop.example'));
	pg_assert_false(pg_outside_differs('', 'test.shop.example'), 'no owner yet');
	pg_assert_false(pg_outside_differs('shop.example', ''), 'a site without a Hostname is not held');
	pg_assert_false(pg_outside_differs('shop.example', 'shop.example'));
}

function test_site_outside_record_after_a_move()
{
	if (!function_exists('pg_outside_after_move')) {
		pg_assert_true(false, 'no pg_outside_after_move()');
		return;
	}

	pg_assert_same('a.example', pg_outside_after_move('', 'a.example', true), 'the old address owns the work');
	pg_assert_same('a.example', pg_outside_after_move('a.example', 'b.example', true), 'a second change keeps the first owner');
	pg_assert_same('', pg_outside_after_move('a.example', 'a.example', false), 'nothing kept outside: nothing to ask');
}

function test_site_outside_counts_the_remote_backup_copies()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_outside.php');
	$used = substr($source, strpos($source, 'function pg_outside_used()'));

	pg_assert_contains('pg_backup_remote_shared(', substr($used, 0, strpos($used, "\n}\n")), 'a bucket the backups go to is outside the site as well');
}
