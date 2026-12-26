<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs form_values.php, or the way of a form without scripts, with an init.php
 * of its own that has no database, and prints what came out as JSON.
 * Usage: php form_values_run.php <JSON: door, setting, ttl, server, post, get, session>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$run = json_decode($argv[1], true) + array('door' => 'address', 'setting' => '1', 'ttl' => 120, 'server' => array(), 'post' => array(), 'get' => array(), 'files' => array(), 'cookies' => array('x' => '1'), 'session' => array());

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_TEST_FORM_VALUES_SETTING', $run['setting']);
define('PAGE_CACHE_TTL', $run['ttl']);
define('URL_SCHEME', 'https://');
define('HOSTNAME', 'www.example.com');
define('PATH', '/');
define('ENCRYPTION_KEY', 'k');
define('SOFTWARE_DIRECTORY', 'pinegrap');

$_SERVER = $run['server'] + $_SERVER;
$_POST = $run['post'];
$_GET = $run['get'];
$_REQUEST = $_GET + $_POST;
$_COOKIE = $run['cookies'];

// The session init.php opened, or the empty list an entry point without one
// has put there.
$GLOBALS['form_values_run'] = array('session' => $run['session'], 'out' => array());

function pg_config_text($name) { return ($name === 'page_cache_forms') ? PG_TEST_FORM_VALUES_SETTING : ''; }
function pg_post_body_discarded() { return false; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_full_width_plain($text) { return $text; }
function pg_email_one_spelling($text) { return $text; }

register_shutdown_function(function () {
	$body = '';

	while (ob_get_level()) {
		$body = ob_get_clean() . $body;
	}

	echo json_encode(array('status' => http_response_code(), 'body' => $body, 'no_session' => defined('PG_NO_SESSION'),
		'init' => !empty($GLOBALS['form_values_run']['init']), 'post' => $_POST,
		'forms' => isset($_SESSION['software']['liveforms']) ? $_SESSION['software']['liveforms'] : null) + $GLOBALS['form_values_run']['out']);
});

ob_start();

if ($run['door'] === 'address') {
	// form_values.php asks for init.php by its name, which is looked up in the
	// working folder first.
	$folder = sys_get_temp_dir() . '/pgformvalues' . getmypid();
	mkdir($folder);
	file_put_contents($folder . '/init.php', '<?php
		$GLOBALS["form_values_run"]["init"] = true;
		if (!defined("PG_NO_SESSION")) { $_SESSION = $GLOBALS["form_values_run"]["session"] + array("software" => array("token" => "' . str_repeat('ab', 32) . '")); }
		require_once(PG_FUNCTIONS_DIR . "/includes/fn/page_cache.php");
		require_once(PG_FUNCTIONS_DIR . "/includes/fn/custom_form.php");');
	register_shutdown_function(function () use ($folder) {
		unlink($folder . '/init.php');
		rmdir($folder);
	});
	chdir($folder);
	require PG_FUNCTIONS_DIR . '/form_values.php';
	exit;
}

$_SESSION = $run['session'] + array('software' => array('token' => str_repeat('ab', 32)));

// What the page's script calls before validate_token_field().
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_mode.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

$GLOBALS['form_values_run']['out']['kept_post'] = pg_form_values_kept_post($_POST, $_GET, $_SERVER);
$GLOBALS['form_values_run']['out']['location'] = ($run['door'] === 'site')
	? pg_form_values_again_site($_POST, $run['files'])
	: pg_form_values_again('1097', '/contact?r=AB');
