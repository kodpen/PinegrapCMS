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

$run = json_decode($argv[1], true) + array('door' => 'address', 'captcha' => false, 'staff' => false, 'provider' => false, 'setting' => '1', 'ttl' => 120, 'server' => array(), 'post' => array(), 'get' => array(), 'files' => array(), 'cookies' => array('x' => '1'), 'session' => array());

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_TEST_FORM_VALUES_SETTING', $run['setting']);
define('PAGE_CACHE_TTL', $run['ttl']);
define('URL_SCHEME', 'https://');
define('HOSTNAME', 'www.example.com');
define('PATH', '/');
define('ENCRYPTION_KEY', 'k');
define('CAPTCHA', $run['captcha']);
define('PG_TEST_FORM_VALUES_STAFF', $run['staff']);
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
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), $text['vars'], $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function waf_user_is_staff() { return PG_TEST_FORM_VALUES_STAFF; }
function pg_tr_script_url($url) { return $url; }

if ($run['provider']) {
	function pg_captcha_active() { return array('provider' => 'turnstile', 'site_key' => 'k'); }
	function pg_captcha_widget() { return '<div class="cf-turnstile" data-sitekey="k"></div>'; }
}
function pg_full_width_plain($text) { return $text; }
function pg_email_one_spelling($text) { return $text; }

register_shutdown_function(function () {
	$body = '';

	while (ob_get_level()) {
		$body = ob_get_clean() . $body;
	}

	echo json_encode(array('status' => http_response_code(), 'body' => $body, 'no_session' => defined('PG_NO_SESSION'),
		'init' => !empty($GLOBALS['form_values_run']['init']), 'post' => $_POST,
		'pending' => $_SESSION['software']['form_captcha'] ?? array(),
		'forms' => isset($_SESSION['software']['liveforms']) ? $_SESSION['software']['liveforms'] : null) + $GLOBALS['form_values_run']['out']);
});

// The comment form's own words, whichever of its two states they stand in.
function pg_form_values_run_errors()
{
	$errors = array();

	foreach (array('add_comment', 'add_question') as $state) {
		$fields = $_SESSION['software']['liveforms'][$state][12] ?? array();

		if (isset($fields['_form_error_0'])) {
			$errors[$state] = array($fields['_form_error_0']['error_message'] ?? '', isset($fields['notices']), $fields['message']['value'] ?? '');
		}
	}

	return $errors;
}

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
		require_once(PG_FUNCTIONS_DIR . "/includes/fn/auth.php");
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_questions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

if ($run['door'] === 'drawn') {
	// A classic screen's form, drawn and taken away.
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

	$form = new liveform('catalog');
	$form->set('currency_id', '1');
	$form->remove();
	exit;
}

if ($run['door'] === 'page') {
	// A drawn page with one site form for each entry of forms, and what the
	// gate makes of it.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

	$page = '<html><body>';

	foreach ($run['forms'] as $id => $mark) {
		$form = new liveform($id);

		// A classic comment form, or a classic form of a custom layout, which
		// writes the question's words, its box and its hidden fields apart.
		if ($mark === 'comment') {
			$page .= '<form method="post" action="/pinegrap/add_comment.php"' . pg_form_values_mark('comment:' . $id) . '><input type="hidden" name="token" value="'
				. $_SESSION['software']['token'] . '">' . get_captcha_fields(new liveform('add_comment', $id)) . '</form>';
			continue;
		} elseif (is_array($mark)) {
			$info = get_captcha_info($form);
			$page .= $form->prepare('<form action="/pinegrap/custom_form.php" method="post"' . pg_form_values_mark('form:' . $id) . '>'
				. str_replace('QUESTION', h($info['question']), $mark['layout']) . '<input type="hidden" name="token" value="' . $_SESSION['software']['token'] . '">'
				. pg_cf_issued_field() . $info['system'] . '</form>');
			continue;
		}

		$page .= '<form' . ($mark ? pg_form_values_mark('form:' . $id) : '') . ' method="post" action="/pinegrap/custom_form.php"><input type="hidden" name="token" value="'
			. $_SESSION['software']['token'] . '">' . pg_cf_issued_field() . get_captcha_fields($form) . '</form>';
	}

	if (!empty($run['loose'])) {
		pg_captcha_question_new('9/0');
	}

	$page .= '</body></html>';
	$GLOBALS['form_values_run']['out'] += array('drawn' => $page, 'taken' => pg_page_cache_forms_taken($page, $_SESSION['software']['token']),
		'reasons' => pg_page_cache_personal_reasons(), 'questions' => array_keys($_SESSION['software']['form_captcha'] ?? array()),
		'anonymous' => pg_page_cache_session_anonymous($_SESSION));
	exit;
}

$GLOBALS['form_values_run']['out']['kept_post'] = pg_form_values_kept_post($_POST, $_GET, $_SERVER);
$GLOBALS['form_values_run']['out']['location'] = ($run['door'] === 'site')
	? pg_form_values_again_site($_POST, $run['files'])
	: (($run['door'] === 'comment') ? pg_form_values_again_comment($_POST, $run['files'])
	: pg_form_values_again('1097', '/contact?r=AB'));
$GLOBALS['form_values_run']['out']['errors'] = ($run['door'] === 'comment') ? pg_form_values_run_errors() : null;
