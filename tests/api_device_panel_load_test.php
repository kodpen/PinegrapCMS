<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for api_current_device() (includes/api/devices.php) when the panel
 * loads devices.php alone, without includes/api/auth.php: the account menu
 * does that with pg_api_panel_require('devices') for "Pair a device". Outside
 * an API call there is no calling application and no device, so the function
 * answers null instead of calling the undefined api_current_app(), and the
 * direct message read check (ws_direct_can_read()) that guards on it keeps
 * working on panel pages such as the home screen's "Signals".
 *
 * Each case runs in a PHP process of its own: the runner loads auth.php for
 * other tests, so this process cannot show the panel's state.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script after functions.php and devices.php, loaded as the panel loads
// them, and gives back what it printed as JSON. Null when PHP cannot be
// started again.
function api_device_panel_load_run($script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdevpanel');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. "require \$pg_dir . '/functions.php';\n"
		. "if (!defined('PG_INIT_LOADED')) { define('PG_INIT_LOADED', true); }\n"
		. "pg_api_panel_require('scopes');\n"
		. "pg_api_panel_require('devices');\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode((string) end($lines), true);

	if (($code !== 0) || !is_array($result)) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// devices.php loaded without auth.php: no device, and no fatal error.
function test_api_device_panel_load_current_device_is_null()
{
	$result = api_device_panel_load_run(<<<'PHP'
echo "\n" . json_encode(array(
	'auth_loaded' => function_exists('api_current_app'),
	'device'      => api_current_device(),
));
PHP
	);

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_false(isset($result['error']), $result['error'] ?? '');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_false($result['auth_loaded'], 'auth.php is not loaded, as on a panel page');
	pg_assert_same(null, $result['device'], 'no device outside an API call');
}

// The direct message read check passes the device guard in that state and
// goes on to the membership lookup. This process has no database, so the
// lookup throws; what matters is that the throw comes from there and not from
// api_current_app().
function test_api_device_panel_load_direct_read_check_passes_the_device_guard()
{
	$result = api_device_panel_load_run(<<<'PHP'
if (!defined('PG_API_PANEL')) { define('PG_API_PANEL', true); }
require_once($pg_dir . '/includes/workspace/bootstrap.php');
$out = array('message' => '', 'functions' => array());
try {
	ws_direct_can_read(array('id' => 1, 'member' => true), array('id' => 1, 'kind' => 'direct'));
	$out['message'] = 'answered';
} catch (Throwable $e) {
	$out['message'] = $e->getMessage();
	foreach ($e->getTrace() as $frame) {
		$out['functions'][] = isset($frame['function']) ? $frame['function'] : '';
	}
}
echo "\n" . json_encode($out);
PHP
	);

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_false(isset($result['error']), $result['error'] ?? '');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_false(strpos($result['message'], 'api_current_app') !== false, $result['message']);
	pg_assert_true(($result['message'] === 'answered') || in_array('ws_channel_membership', $result['functions'], true),
		'reached the membership lookup: ' . $result['message']);
}
