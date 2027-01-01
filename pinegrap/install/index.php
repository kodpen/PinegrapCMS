<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Asked before anything is loaded or written: the software cannot say what the server lacks once
// one of its files calls what is not there. This file itself keeps to what an old PHP can read (no
// "??", no types), so that such a PHP gets the page too. See includes/install/server_needs.php.
if (!defined('PG_FUNCTIONS_DIR')) {
	define('PG_FUNCTIONS_DIR', dirname(dirname(__FILE__)));
}

$install_lacking = array_diff(array('mysqli', 'mbstring', 'json', 'session', 'ctype', 'openssl', 'curl'), get_loaded_extensions());

if ((version_compare(PHP_VERSION, '7.1.0', '<')) || (count($install_lacking) > 0)) {

	require_once(PG_FUNCTIONS_DIR . '/includes/install/server_needs.php');

	pg_install_needs_stop($install_lacking);

}

// A file that did not reach the server ends the request with a page that says so, in place of an
// empty 500: here for what is loaded before functions.php, which asks the same for what follows.
register_shutdown_function(function () {

	$install_error = error_get_last();

	if ((is_array($install_error)) && ($install_error['type'] & (E_ERROR | E_PARSE | E_COMPILE_ERROR)) && (@include_once(PG_FUNCTIONS_DIR . '/includes/files_incomplete.php'))) {

		pg_files_incomplete_answer($install_error);

	}

});

// The second request of an installation made with a design template. It runs as the site does
// (init.php), which this screen never is, so it is handed over before anything of the installer
// is defined. See includes/install_design_template.php.
if ((isset($_GET['install_action'])) && ($_GET['install_action'] === 'design_template')) {

	define('PG_INSTALL_DESIGN_TEMPLATE', true);

	require(dirname(__FILE__) . '/../includes/install_design_template.php');

	exit();

}

// The request after it: the site search lines of the pages the template brought. See
// includes/install_search_index.php.
if ((isset($_GET['install_action'])) && ($_GET['install_action'] === 'search_index')) {

	define('PG_INSTALL_SEARCH_INDEX', true);

	require(dirname(__FILE__) . '/../includes/install_search_index.php');

	exit();

}

// "Set up your site" on a new installation's last screen. It signs in as the site does
// (init.php), so it is handed over the same way. See includes/install_first_sign_in.php.
if ((isset($_GET['install_action'])) && ($_GET['install_action'] === 'first_sign_in')) {

	define('PG_INSTALL_FIRST_SIGN_IN', true);

	require(dirname(__FILE__) . '/../includes/install_first_sign_in.php');

	exit();

}

// "Check again" on that screen: whether the web server follows the rules by now. See
// includes/install_server_rules.php.
if ((isset($_GET['install_action'])) && ($_GET['install_action'] === 'server_rules')) {

	define('PG_INSTALL_SERVER_RULES', true);

	require(dirname(__FILE__) . '/../includes/install_server_rules.php');

	exit();

}

// Settings are changed through pg_ini_set(): a host may have disabled ini_set().
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ini_set.php');

// If an admin has not specifically requested that error reporting not be set by PineGrap, then
// set error_reporting to what is generally best for PineGrap. Don't show PHP notices, strict,
// and deprecated messages. E_DEPRECATED is only available in newer PHP versions.  We allow
// an admin to disable this by setting SET_ERROR_REPORTING to false in config.php, because in
// PHP 7.2+, PHP is showing more warnings, so an admin might not want PineGrap to control this.
if (!defined('SET_ERROR_REPORTING') or SET_ERROR_REPORTING) {
    if (defined('E_DEPRECATED')) {
        pg_ini_set('error_reporting', E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    } else {
        pg_ini_set('error_reporting', E_ALL & ~E_NOTICE);
    }
}


pg_ini_set('max_execution_time', '9999');
pg_ini_set('default_charset', 'utf-8');

// The key given for a backup is read by the restore alone. The form keeps every posted field in
// the session, so it is taken out before anything reads the post.
$install_site_key_post = array_intersect_key($_POST, array('backup_site_key' => ''));
unset($_POST['backup_site_key'], $_REQUEST['backup_site_key']);

define('VERSION', true);
// Turn off mysqli error reporting, because we will handle errors manually.
mysqli_report(MYSQLI_REPORT_OFF);
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');
// Define a constant so that if an error occurs the error handling function
// will know to output the database error, regardless of what the debug setting is set to,
// because we always want to output the database error if an error happens in this script.
define('INSTALL_OR_UPDATE', true);
$automated_upgrade = false;

// How the automated upgrade was asked for: 'cli' for a cron that runs php directly,
// 'secret' for a cron that fetches the URL with the key from data/config.php, 'session' for
// the redirect that software_update.php sends a signed-in administrator through.
$automated_upgrade_via = '';

// The query string only asks. Whether it gets the upgrade is decided further down, once the
// database is connected and the key or the administrator's session can be checked; until
// then it is an ordinary request, with a session and a token like any other.
$automated_upgrade_requested = false;

// A signed-in administrator who arrives with ?automated_upgrade=true (software_update.php
// sends them here once the software files are updated) gets the upgrade screen, and the
// screen starts by itself and applies one version per request.
$install_autostart = false;

// php install/index.php install: a site installed without the screen, from the
// PG_INSTALL_* environment variables (includes/install_cli.php). The fields the screen would
// post are filled in before anything reads them, the installation below runs as the screen's
// does, and its steps are printed as lines of text.
$install_cli = false;

if (pg_command_line() && (isset($argv[1])) && ($argv[1] == 'automated_upgrade')) {

	$automated_upgrade = true;

	$automated_upgrade_via = 'cli';

} elseif (pg_command_line() && (isset($argv[1])) && ($argv[1] == 'install')) {

	$install_cli = true;

} elseif ((isset($_REQUEST['automated_upgrade'])) && ($_REQUEST['automated_upgrade'] == 'true')) {

	$automated_upgrade_requested = true;

}

// Run by root, the configuration, the pictures and the layouts would stay root's, and the
// control panel could change none of them.
if (($install_cli == true) || (($automated_upgrade == true) && ($automated_upgrade_via == 'cli'))) {

	require_once(dirname(__FILE__) . '/../includes/site_user.php');

	register_shutdown_function('pg_site_user_hand_over_site', dirname(dirname(__FILE__)));

}

if (isset($_SERVER['HTTPS']) &&
    ($_SERVER['HTTPS'] == 'on' || $_SERVER['HTTPS'] == 1) ||
    isset($_SERVER['HTTP_X_FORWARDED_PROTO']) &&
    $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https') {
  $protocol = 'https://';
}
else {
  $protocol = 'http://';
}

//if there is no config file, create one.
if (!file_exists(dirname(__FILE__) . '/../data/config.php')) {
    // create data directory if it does not exist
    if (!is_dir(dirname(__FILE__) . '/../data')) {
        @mkdir(dirname(__FILE__) . '/../data', 0755, true);
    }
    $file_config = @fopen(dirname(__FILE__) . '/../data/config.php','w');
    if ($file_config !== false) {
        fwrite($file_config, '<?php ?>');
        fclose($file_config);
    }
}
// Where it could not be created the screen opens all the same, and its server check says that
// the folder cannot be written to.
if (is_file(dirname(__FILE__) . '/../data/config.php')) {
    require (dirname(__FILE__) . '/../data/config.php');
}

// The installation from the command line reads its variables now: the language, the address
// and the database a data/config.php names are needed by what follows.
if ($install_cli == true) {

	require(dirname(__FILE__) . '/../includes/install_cli.php');

	$install_cli_starter_sites = array();

	foreach (get_available_starter_sites() as $install_cli_starter_site) {

		$install_cli_starter_sites[$install_cli_starter_site['folder']] = $install_cli_starter_site['language'];

	}

	$install_cli_settings = install_cli_begin($install_cli_starter_sites);

	// The command line has no request to take the scheme from: PG_INSTALL_SCHEME names it.
	if ($install_cli_settings['scheme'] !== '') {

		$protocol = $install_cli_settings['scheme'];

	}

}

define('URL_SCHEME', $protocol);


$output_enforcement ='';
// check if user request a language with url




// The panel's languages, read before functions.php loads.
require_once(dirname(__FILE__) . '/../includes/fn/software_languages.php');

// The browser's first offered language (pg_software_languages()), else English.
function dedect_user_language(){
	return pg_software_language_from_header(isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '', dirname(__FILE__) . '/../includes/local');
}

if(
	(isset($_GET['local']))
	&& pg_software_language_offered($_GET['local'], dirname(__FILE__) . '/../includes/local')
){
	// A language in the URL always wins, also over one that config.php defines for a site that
	// is already installed; defining the constant a second time would only warn and keep that one.
	if (!defined('DEFAULT_SOFTWARE_LANGUAGE')) {
		define('DEFAULT_SOFTWARE_LANGUAGE', $_GET['local']);
	}
	define('SOFTWARE_LANGUAGE', $_GET['local']);
}else{
	
	//else user is not request we check config defines. if ENFORCEMENT_SOFTWARE_LANGUAGE exits use it
	if( defined('ENFORCEMENT_SOFTWARE_LANGUAGE') && (ENFORCEMENT_SOFTWARE_LANGUAGE !== '') ){
		// config.php may define DEFAULT_SOFTWARE_LANGUAGE as well; do not redefine it.
		if( !defined('DEFAULT_SOFTWARE_LANGUAGE') ){
			define('DEFAULT_SOFTWARE_LANGUAGE', ENFORCEMENT_SOFTWARE_LANGUAGE);
		}
		$output_enforcement = '(' . ENFORCEMENT_SOFTWARE_LANGUAGE . ')';
	}elseif( !defined('DEFAULT_SOFTWARE_LANGUAGE') ){
		// else DEFAULT_SOFTWARE_LANGUAGE is not set up in config, so detect it.
		define('DEFAULT_SOFTWARE_LANGUAGE', dedect_user_language());
	}

}


// While the installation runs it writes every step into a small file, and the install screen reads
// that file to show the steps.  Some servers hold the output of a running script back until it
// finishes, and this way the screen fills up on those servers too.  Nothing here needs the session,
// so this answer never has to wait for the installation to release it.
if ((isset($_REQUEST['install_action'])) && ($_REQUEST['install_action'] == 'progress')) {

	header('Content-Type: application/json; charset=utf-8');

	header('Cache-Control: no-store');

	$progress_id = '';

	if (isset($_REQUEST['progress_id'])) {

		$progress_id = $_REQUEST['progress_id'];

	}

	if (preg_match('/^[a-f0-9]{8,32}$/', $progress_id) != 1) {

		print '{"steps":[],"done":false}';

		exit();

	}

	$progress_file = dirname(__FILE__) . '/../data/temp/install_progress_' . $progress_id . '.json';

	if (!file_exists($progress_file)) {

		print '{"steps":[],"done":false}';

		exit();

	}

	$progress_contents = @file_get_contents($progress_file);

	if ($progress_contents == false) {

		print '{"steps":[],"done":false}';

		exit();

	}

	// Whether the run is still at work is said too: the browser itself never learns that the
	// answer it is reading was cut off.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_cut_run.php');

	print pg_install_progress_answer($progress_contents, pg_install_run_state($progress_file));

	exit();

}

// Whether the step at work stands still, asked beside the running upgrade. Answered here, before
// the first connection of this screen reads a table: the step may hold any of them locked.
if ((isset($_POST['install_action'])) && ($_POST['install_action'] === 'upgrade_watch')) {

	require_once(PG_FUNCTIONS_DIR . '/includes/install/upgrade_watch.php');

	pg_install_watch_answer(isset($_POST['token']) ? $_POST['token'] : '');

	exit();

}

// The translation function reads SOFTWARE_LANGUAGE, and that constant is normally set by the site
// itself.  The install screen runs before a site exists, so we set it here.  Without this the whole
// install screen is always in English.
//
// If a site is already installed in the database, then we use the language of that site, because an
// administrator who comes here to restore a backup expects the same language they use every day.
// A language in the URL always wins, so the screen can still be read in another language.
if ((!defined('SOFTWARE_LANGUAGE')) && (!isset($_GET['local'])) && (defined('DB_HOST')) && (DB_HOST != '')) {

	$language_connection = @mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE);

	if ($language_connection != false) {

		$language_result = @mysqli_query($language_connection, "SELECT software_language FROM config LIMIT 1");

		if ($language_result != false) {

			$language_row = @mysqli_fetch_assoc($language_result);

			if ((isset($language_row['software_language'])) && ($language_row['software_language'] != '')) {

				define('SOFTWARE_LANGUAGE', $language_row['software_language']);

			}

		}

		@mysqli_close($language_connection);

	}

}

if (!defined('SOFTWARE_LANGUAGE')) {

	define('SOFTWARE_LANGUAGE', DEFAULT_SOFTWARE_LANGUAGE);

}

function get_software_language_options() {
    $software_language_options          = array();
    $software_language_options['-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('language')) )) . '-']		= '';
    foreach (pg_software_languages() as $code => $language) {
        $software_language_options[$language['name']] = $code;
    }
    return $software_language_options;
}

if(defined('EDITION')){
	define('EDITION', EDITION);
}else{
	define('EDITION', 'CE');
}

// The installer comes without init.php, which raises PHP's memory limit for
// every other request before the code is read.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_limit.php');
pg_memory_limit_raise();

// A shown error would send the path and the headers before that page.
$install_display_errors = pg_ini_set('display_errors', '0');

require (dirname(__FILE__) . '/../functions.php');

if ($install_display_errors !== false) {

	pg_ini_set('display_errors', $install_display_errors);

}

// The "Site name" field of the Administrator step.
require_once(dirname(__FILE__) . '/../includes/fn/install_first_day.php');

// The site log line of a request that may meet a database without a site.
require_once(dirname(__FILE__) . '/../includes/fn/install_log.php');

// The last steps a new installation owes until a door that finishes its versions runs them.
require_once(dirname(__FILE__) . '/../includes/fn/install_owed.php');

// A new installation cut before its site was ready, and the log line of an update.
require_once(dirname(__FILE__) . '/../includes/fn/install_cut_run.php');
require_once(dirname(__FILE__) . '/../includes/fn/upgrade_log_line.php');

// What the upgrade's list says of each version, and the zone the times are written in.
require_once(dirname(__FILE__) . '/../includes/fn/install_version_news.php');

// A new site from the baseline: its words and its region in the chosen language.
require_once(dirname(__FILE__) . '/../includes/fn/install_seed.php');

require_once(dirname(__FILE__) . '/../includes/fn/install_region.php');

// The country the first step asks, and what a site starts with in each.
require_once(dirname(__FILE__) . '/../includes/fn/install_country.php');

// The problem report's question of the Summary step.
require_once(dirname(__FILE__) . '/../includes/fn/install_problem_report.php');

// another language chosen on the screen, and what a version's database step says in it
require_once(dirname(__FILE__) . '/../includes/fn/install_language.php');

// What a copy of a site sends out, and what waits on it.
require_once(dirname(__FILE__) . '/../includes/fn/site_outside.php');
require_once(dirname(__FILE__) . '/../includes/fn/site_copy.php');

// The campaigns of a restored backup that may be sent again.
require_once(dirname(__FILE__) . '/../includes/fn/restore_campaigns.php');

// A backup restored on another address.
require_once(dirname(__FILE__) . '/../includes/fn/site_address_move.php');

require_once(dirname(__FILE__) . '/../includes/fn/user_number.php');

// The columns with a character set of their own, kept when a loaded dump is converted
require_once(dirname(__FILE__) . '/../includes/fn/exact_columns.php');

// The screen's frame and its Language, Database, Administrator and Summary steps.
require_once(dirname(__FILE__) . '/../includes/install/frame.php');
require_once(dirname(__FILE__) . '/../includes/install/language.php');
require_once(dirname(__FILE__) . '/../includes/install/database.php');
require_once(dirname(__FILE__) . '/../includes/install/administrator.php');
require_once(dirname(__FILE__) . '/../includes/install/design.php');
require_once(dirname(__FILE__) . '/../includes/install/summary.php');
require_once(dirname(__FILE__) . '/../includes/install/run.php');
require_once(dirname(__FILE__) . '/../includes/install/states.php');
require_once(dirname(__FILE__) . '/../includes/install/told.php');
require_once(dirname(__FILE__) . '/../includes/install/upgrade_watch.php');

// The firewall's functions, which the sign-in throttle counts with: the unlock form below
// goes through pg_login_throttle_guard() and pg_login_record_failure() like the sign-in
// screen, and without these pg_login_throttle_ready() is false and neither of them counts
// or locks anything.  Only loaded: the firewall itself (waf_run()) does not run on this
// screen.
require_once (dirname(__FILE__) . '/../waf.php');
waf_send_server_cache_header();

// The upgrade runner: the version list, the migration files, the schema helpers and the
// loop that applies them.  It lives under includes/ so that it survives the install
// directory being removed from a server.
require (dirname(__FILE__) . '/../includes/migrations/runner.php');

// The LiveSite-era steps are plain functions in one file; they are loaded here so that the
// screen can tell which of those versions touch the database.
install_include_legacy();

// The editor's words in the language of a starter site, for the widget layouts that the screen
// builds with the editor's own code when a design template is chosen. The same lookup lang()
// makes, read from the language's files directly: the language of this screen is fixed by the time
// this runs, and it need not be the starter site's. A language that config.php enforces wins,
// as it does in lang() when the template is written.
if ((isset($_GET['install_action'])) && ($_GET['install_action'] === 'designer_i18n')) {

	header('Content-Type: application/json; charset=utf-8');

	header('Cache-Control: no-store');

	$designer_i18n_language = ((isset($_GET['language'])) && (pg_software_language_offered($_GET['language']))) ? $_GET['language'] : 'en';

	if ((defined('ENFORCEMENT_SOFTWARE_LANGUAGE')) && (pg_software_language_offered(ENFORCEMENT_SOFTWARE_LANGUAGE))) {

		$designer_i18n_language = ENFORCEMENT_SOFTWARE_LANGUAGE;

	}

	$designer_i18n = array();

	if ($designer_i18n_language !== 'en') {

		// The shards in includes/local/<code>/, else the single <code>.json.
		$designer_i18n_file = pg_lang_map($designer_i18n_language);

		if (count($designer_i18n_file) > 0) {

			foreach (pg_designer_i18n_keys() as $designer_i18n_key) {

				if ((isset($designer_i18n_file[$designer_i18n_key])) && ($designer_i18n_file[$designer_i18n_key] !== $designer_i18n_key)) {

					$designer_i18n[$designer_i18n_key] = $designer_i18n_file[$designer_i18n_key];

				}

			}

		}

	}

	print json_encode((count($designer_i18n) > 0) ? $designer_i18n : new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	exit();

}

// If this script is not being called from an automated upgrade script or the installation from
// the command line (which keeps the form in this process), then start session.
if (($automated_upgrade == false) && ($install_cli == false)) {

	// If this is a secure request then prepare to start a secure session.
	// We do this so that if a visitor accidentally requests an insecure URL,
	// then their session id is not sent in clear text
	// which would allow their session to be hijacked.
	if (check_if_request_is_secure() == true) {

		pg_ini_set('session.cookie_secure', true);

	}

	// If PHP version is greater or equal to 5.2.0 then
	// set the session cookie so that it is not available through JavaScript.
	// This prevents various hacking methods.
	if (version_compare(PHP_VERSION, '5.2.0', '>=') == true) {

		pg_ini_set('session.cookie_httponly', true);

	}

	pg_session_install_open();

}

// certain versions of PHP 5.3+ will display a warning if a timezone is not set
// (e.g. date.timezone not being set in the php.ini file),
// so we are going to force a timezone to be set
if (

(ini_get('date.timezone') == false) && (function_exists('date_default_timezone_set') == true)) {

	date_default_timezone_set(@date_default_timezone_get());

}

// if this server is on Windows, then path delimiter is a backslash
if (mb_strtoupper(mb_substr(PHP_OS, 0, 3)) == 'WIN') {

	$delimiter = '\\';

	// else this server is not on Windows, so path delimiter is a forward slash
	
}
else {

	$delimiter = '/';

}

$path_parts = explode($delimiter, dirname(__FILE__));

define('SOFTWARE_DIRECTORY', $path_parts[count($path_parts) - 2]);

// prepare escaped version of software directory
define('OUTPUT_SOFTWARE_DIRECTORY', h(SOFTWARE_DIRECTORY));

// get the path by going 3 levels up from the current script request
$url_path = dirname(dirname(dirname($_SERVER['SCRIPT_NAME'])));

// convert backslashes to forward slashes
// backslashes seem to only appear on Windows when only the root is left (e.g. \).
$url_path = str_replace('\\', '/', $url_path);

// if the path is not the root, then add a slash on the end
if ($url_path != '/') {

	$url_path .= '/';

}

// The command line has no address to read the path from ("./", or the file's folder). A step
// that draws a page writes the path into it, so the update takes the site's own, which init.php
// keeps in the database for its jobs.
if (($automated_upgrade_via == 'cli') && (defined('DB_HOST')) && (DB_HOST != '')) {

	db::$con = @mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE);

	if (db::$con) {

		$path_result = db_q("SELECT path FROM config LIMIT 1");

		$path_row = $path_result ? mysqli_fetch_assoc($path_result) : null;

		if ((isset($path_row['path'])) && (mb_substr($path_row['path'], 0, 1) == '/')) {

			$url_path = $path_row['path'];

		}

		mysqli_close(db::$con);

	}

	// The upgrade opens its own connection further down.
	db::$con = null;

}

define('PATH', $url_path);

// prepare escaped version of path
define('OUTPUT_PATH', h(PATH));

// One page of a design template, drawn without a site for the preview of the design step
// (pg_design_template_preview_html()), in the look and the palette chosen there. The page is in
// the language of the URL (?local=), which the screen sets to the starter site's. Both starter
// sites ship with the shop switched on, so the template is read as a site with the shop reads it.
if ((isset($_GET['install_action'])) && ($_GET['install_action'] === 'design_preview')) {

	if (!defined('ECOMMERCE')) {

		define('ECOMMERCE', true);

	}

	$design_preview_looks = pg_design_looks();

	$design_preview_palettes = pg_design_palettes();

	$design_preview_template = (isset($_GET['template'])) ? (string) $_GET['template'] : '';

	$design_preview_look = ((isset($_GET['look'])) && (isset($design_preview_looks[(string) $_GET['look']]))) ? (string) $_GET['look'] : '';

	$design_preview_palette = ((isset($_GET['palette'])) && (isset($design_preview_palettes[(string) $_GET['palette']]))) ? (string) $_GET['palette'] : '';

	$design_preview_link = '?' . http_build_query(array(
		'install_action' => 'design_preview',
		'template' => $design_preview_template,
		'look' => $design_preview_look,
		'palette' => $design_preview_palette,
		'local' => SOFTWARE_LANGUAGE
	)) . '&page={page}';

	$design_preview_html = pg_design_template_preview_html($design_preview_template, (isset($_GET['page'])) ? (string) $_GET['page'] : '', $design_preview_look, $design_preview_palette, $design_preview_link);

	header('Content-Type: text/html; charset=utf-8');

	header('Cache-Control: no-store');

	header('X-Robots-Tag: noindex');

	if ($design_preview_html === '') {

		http_response_code(404);

		exit();

	}

	print $design_preview_html;

	exit();

}

// The tour of a design template opened from the design step in a new tab: every page and e-mail
// of the template with a bar to walk them (pg_design_tour_html()); its continue button closes the
// tab, or says it can be closed.
if ((isset($_GET['install_action'])) && ($_GET['install_action'] === 'design_tour')) {

	if (!defined('ECOMMERCE')) {

		define('ECOMMERCE', true);

	}

	$design_tour_options = array(
		'where' => 'install',
		'template' => (isset($_GET['template'])) ? (string) $_GET['template'] : '',
		'page' => (isset($_GET['page'])) ? (string) $_GET['page'] : '',
		'local' => SOFTWARE_LANGUAGE
	);

	// a look or a palette the address leaves out is the template's own
	foreach (array('look', 'palette') as $design_tour_key) {

		if ((isset($_GET[$design_tour_key])) && (is_string($_GET[$design_tour_key]))) {

			$design_tour_options[$design_tour_key] = $_GET[$design_tour_key];

		}

	}

	$design_tour_html = pg_design_tour_html($design_tour_options);

	header('Content-Type: text/html; charset=utf-8');

	header('Cache-Control: no-store');

	header('X-Robots-Tag: noindex');

	if ($design_tour_html === '') {

		http_response_code(404);

		exit();

	}

	print $design_tour_html;

	exit();

}

// If a config file path is not set, then set it to the default which is a path
// inside the software directory. A custom config file path is used when
// an adminstrator wants the config file to be located in a different area.
// For example, this is required under a multitenant architecture where multiple sites
// are using the same software directory.
if (defined('CONFIG_FILE_PATH') == false) {

	define('CONFIG_FILE_PATH', dirname(__FILE__) . '/../data/config.php');

}

// If a file directory path is not set, then set it to the default which is a path
// inside the software directory. A custom file directory path is used when
// an adminstrator wants the file directory to be located in a different area.
// For example, this is required under a multitenant architecture where multiple sites
// are using the same software directory.
if (defined('FILE_DIRECTORY_PATH') == false) {

	define('FILE_DIRECTORY_PATH', dirname(__FILE__) . '/../data/files');

}

// If a layout directory path is not set, then set it to the default which is a path
// inside the software directory. A custom layout directory path is used when
// an adminstrator wants the layout directory to be located in a different area.
// For example, this is required under a multitenant architecture where multiple sites
// are using the same software directory.
if (!defined('LAYOUT_DIRECTORY_PATH')) {

	define('LAYOUT_DIRECTORY_PATH', dirname(__FILE__) . '/../data/layouts');

}

// If an htaccess file path is not set, then set it to the default which is a path
// in the web root. A custom htaccess file path is used when the .htaccess file is
// is located in a separate location from the software.
// For example, this is required under a multitenant architecture where multiple sites
// are using the same software directory.
if (defined('HTACCESS_FILE_PATH') == false) {

	// We are using stristr instead of mb_stristr because mb_stristr requires PHP 5.2,
	// and we still have some sites on PHP 5.1 (probably won't cause any utf-8 issue).
	

	// If the web server is IIS then set the htaccess file info to the httpd.ini location.
	if (stristr(isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '', 'iis')) {

		define('HTACCESS_FILE_PATH', dirname(__FILE__) . '/../../httpd.ini');

		define('HTACCESS_FILE_NAME', 'httpd.ini');

		// Otherwise the web server is Apache, so set the htaccess file info to the .htaccess location.
		
	}
	else {

		define('HTACCESS_FILE_PATH', dirname(__FILE__) . '/../../.htaccess');

		define('HTACCESS_FILE_NAME', '.htaccess');

	}

}

// The starter site folders that ship with the software.  These are offered as starter
// sites on the install screen, so they are not mixed in with the site backups that an
// administrator has created on the server.
function get_starter_site_folders() {

	return array(

		'turkish_default' => array('label' => 'Türkçe', 'language' => 'tr'),

		'english_default' => array('label' => 'English', 'language' => 'en')

	);

}

// Returns the starter site folders that actually exist on the server.
function get_available_starter_sites() {

	$directory_path = dirname(__FILE__) . '/../data/backups/';

	$starter_sites = array();

	foreach (get_starter_site_folders() as $folder => $starter_site) {

		if (is_dir($directory_path . $folder)) {

			$starter_site['folder'] = $folder;

			$starter_sites[] = $starter_site;

		}

	}

	return $starter_sites;

}

// The language of a starter site folder, or '' when the folder is not a starter site.
function get_starter_site_language($folder) {

	if (!is_string($folder)) {

		return '';

	}

	$starter_sites = get_starter_site_folders();

	return isset($starter_sites[$folder]) ? $starter_sites[$folder]['language'] : '';

}

// The layouts of the widgets a design template leaves to the editor, as the installation screen
// built them with the editor's own code (StyleDesigner.starterTree()): one tree per kind the
// template has, each rooted at 'root'. Returns them, or false when one is missing or the value
// cannot be read.
function get_install_design_template_starters($template, $json) {

	if ((!is_string($json)) || ($json === '') || (strlen($json) > 8388608)) {

		return false;

	}

	$received = json_decode($json, true);

	if (!is_array($received)) {

		return false;

	}

	$starters = array();

	foreach (pg_design_template_starter_kinds($template, true) as $kind) {

		if ((!isset($received[$kind])) || (!is_array($received[$kind])) || (!isset($received[$kind]['type'])) || ($received[$kind]['type'] !== 'root')) {

			return false;

		}

		$starters[$kind] = $received[$kind];

	}

	return $starters;

}

// Leave the note that the second request of a design template installation works from
// (includes/install_design_template.php) and return the key that request has to present. Only
// the hash of the key is written. $baseline: the site was loaded from the baseline, so it has no
// starter pages for that request to take away. Returns '' when the note cannot be written.
function write_install_design_template_note($template_id, $language, $starters, $user_id, $look = '', $palette = '', $baseline = false) {

	$path = dirname(__FILE__) . '/../data/temp/install_design_template.json';

	if (!is_dir(dirname($path))) {

		@mkdir(dirname($path), 0755, true);

	}

	// What a killed run of the same template had already put in place stays known: the request
	// with the new key then only answers. A note of an earlier installation is of no use.
	$taken = json_decode((string) (is_file($path . '.running') ? @file_get_contents($path . '.running') : ''), true);

	$written = ((is_array($taken)) && (isset($taken['written'], $taken['template'])) && ($taken['template'] === $template_id)) ? $taken['written'] : null;

	@unlink($path . '.running');

	@unlink($path . '.done');

	$key = bin2hex(random_bytes(16));

	$note = array(
		'key' => hash('sha256', $key),
		'template' => $template_id,
		'language' => $language,
		'user_id' => (int) $user_id,
		'look' => $look,
		'palette' => $palette,
		'starters' => $starters,
		'baseline' => (bool) $baseline,
		'created' => time()
	);

	if ($written !== null) {

		$note['written'] = $written;

	}

	if (@file_put_contents($path, json_encode($note, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {

		return '';

	}

	return $key;

}

// Returns the site backups that are on the server, without the starter sites: the folders, and
// the archives (.zip) the automatic backup writes or someone copied there.  Newest first.  A
// backup that cannot be installed says why in 'problem'.
function get_site_backups() {

	$directory_path = dirname(__FILE__) . '/../data/backups/';

	$starter_site_folders = get_starter_site_folders();

	$backups = array();

	if (!is_dir($directory_path)) {

		return $backups;

	}

	$entries = @scandir($directory_path);

	if ($entries == false) {

		return $backups;

	}

	foreach ($entries as $entry) {

		if (($entry == '.') || ($entry == '..') || (mb_substr($entry, 0, 1) == '.')) {

			continue;

		}

		// a starter site, or a name the baseline's restore goes by (pg_restore_baseline_name())
		if ((isset($starter_site_folders[$entry])) || (pg_restore_is_baseline($entry))) {

			continue;

		}

		// An archive is read the way the restore reads it (includes/fn/backup_restore.php).
		if ((is_file($directory_path . $entry)) && (pg_restore_is_archive($entry))) {

			$archive = pg_restore_archive_read($directory_path . $entry);

			$backups[] = array(

				'folder' => $entry,

				'modified' => @filemtime($directory_path . $entry),

				'installable' => $archive['ok'],

				'problem' => $archive['error']

			);

			continue;

		}

		if (!is_dir($directory_path . $entry)) {

			continue;

		}

		$backups[] = array(

			'folder' => $entry,

			// When the backup was taken (its dump's time), not the folder's own
			// time, which moves whenever anything is written into the folder.
			'modified' => pg_backup_taken_time($directory_path . $entry),

			// A folder can only be installed when it holds a database dump and its
			// writer finished it (pg_backup_folder_complete()).
			'installable' => pg_backup_folder_complete($directory_path . $entry) && (pg_restore_dump_cut($directory_path . $entry . '/sql.sql') == false),

			'problem' => pg_restore_folder_problem($directory_path . $entry)

		);

	}

	// sort the backups so that the newest backup is first
	usort($backups, 'compare_site_backups');

	return $backups;

}

// The backup of that name as get_site_backups() lists it, or null when the list does not have it.
function get_site_backup($folder) {

	if (!is_string($folder)) {

		return null;

	}

	foreach (get_site_backups() as $backup) {

		if ($backup['folder'] === $folder) {

			return $backup;

		}

	}

	return null;

}

function compare_site_backups($first_backup, $second_backup) {

	if ($first_backup['modified'] == $second_backup['modified']) {

		return strcasecmp($first_backup['folder'], $second_backup['folder']);

	}

	return ($first_backup['modified'] < $second_backup['modified']) ? 1 : -1;

}

// While the software installs we keep a note of every step and how long it took, so the screen
// that comes back can show what actually happened instead of just saying that it worked.
$install_log = array();

$install_started_at = 0;

// While the installation streams, every step is sent to the browser as it happens instead of being
// kept until the end.  The number below is only used for the progress bar.
$install_streaming = false;

$install_expected_steps = 10;

// the file that the screen reads while the installation runs
$install_progress_file = '';

// what the runner is doing right now, and what stopped it; both go into the progress file
$install_progress_running = '';

$install_progress_error = null;

// The id of the installation the screen posts again when a request was cut (see the frame's load).
$install_progress_restore_id = '';

function start_install_log() {

	global $install_started_at;

	$install_started_at = microtime(true);

}

// Prepares the file that the install screen reads while the installation runs.  The screen makes up
// the name, so nobody can read the progress of somebody else without knowing it.
function start_install_progress_file() {

	global $install_progress_file, $install_run_lock;

	$progress_id = '';

	if (isset($_POST['progress_id'])) {

		$progress_id = $_POST['progress_id'];

	}

	if (preg_match('/^[a-f0-9]{8,32}$/', $progress_id) != 1) {

		return;

	}

	// These belong with the rest of the scratch files rather than loose in data/, where
	// they sat next to config.php and the backups and looked like something that mattered.
	$directory_path = dirname(__FILE__) . '/../data/temp';

	if ((!is_dir($directory_path)) && (!@mkdir($directory_path, 0755, true))) {

		return;

	}

	// remove the files of older installations, so they do not pile up.  The second sweep
	// clears out the old location, for a site that was installed before they moved.
	$old_files = array_merge(
		(array) @glob($directory_path . '/install_progress_*.json'),
		(array) @glob($directory_path . '/install_progress_*.json.lock'),
		(array) @glob(dirname(__FILE__) . '/../data/install_progress_*.json'));

	foreach ($old_files as $old_file) {

		if ((@filemtime($old_file) + 3600) < time()) {

			@unlink($old_file);

		}

	}

	$install_progress_file = $directory_path . '/install_progress_' . $progress_id . '.json';

	@file_put_contents($install_progress_file, '{"steps":[],"done":false}', LOCK_EX);

	// held until this request ends, however it ends
	$install_run_lock = pg_install_run_hold($install_progress_file);

}

// Writes everything that has happened so far into that file.
function write_install_progress_file($done = false, $undone = array()) {

	global $install_progress_file, $install_log, $install_expected_steps, $install_progress_running, $install_progress_error, $install_progress_restore_id;

	if ($install_progress_file == '') {

		return;

	}

	$steps = array();

	foreach ($install_log as $index => $step) {

		$percent = (int) round((($index + 1) / $install_expected_steps) * 100);

		if ($percent > 99) {

			$percent = 99;

		}

		$steps[] = array(
			'i' => $index,
			's' => number_format($step['seconds'], 1),
			'l' => $step['label'],
			'd' => $step['detail'],
			't' => $step['state'],
			'p' => $percent
		);

	}

	$progress = array(
		'steps' => $steps,
		'done' => $done,
		// the result a screen draws whose answer was cut, when steps could not do their work
		'undone' => $undone ? pg_install_ui_cut_done($undone) : '',
		'running' => (string) $install_progress_running,
		'error' => $install_progress_error,
		'notes' => function_exists('install_notes') ? install_notes() : array(),
		// the installation's id, which the screen posts again after a request that was cut
		'restore' => (string) $install_progress_restore_id
	);

	@file_put_contents($install_progress_file, json_encode($progress), LOCK_EX);

}

function add_install_step($label, $detail = '', $state = 'ok') {

	global $install_log, $install_started_at, $install_streaming, $install_expected_steps, $install_cli;

	if ($install_started_at == 0) {

		start_install_log();

	}

	$seconds = microtime(true) - $install_started_at;

	$install_log[] = array(
		'label' => $label,
		'detail' => $detail,
		'state' => $state,
		'seconds' => $seconds
	);

	// the screen reads this file while the installation runs
	write_install_progress_file(false);

	// the command line prints the step as it happens
	if ($install_cli == true) {

		require_once(dirname(__FILE__) . '/../includes/install_cli.php');
		install_cli_print(install_cli_step_line($seconds, $label, $detail, $state));

	}

	// if the installation is being streamed, then send this step to the browser right away
	if ($install_streaming == true) {

		$percent = (int) round((count($install_log) / $install_expected_steps) * 100);

		if ($percent > 99) {

			$percent = 99;

		}

		print '<script>pg_install_stream_step(' .
			(count($install_log) - 1) . ', ' .
			json_encode(number_format($seconds, 1)) . ', ' .
			json_encode($label) . ', ' .
			json_encode($detail) . ', ' .
			json_encode($state) . ', ' .
			$percent . ');</script>' . "\n";

		flush_install_stream();

	}

}

// Sends whatever has been printed so far to the browser.  Servers like to hold output back, so we
// turn every buffer off before the installation starts and push after every step.
function flush_install_stream() {

	if (ob_get_level() > 0) {

		@ob_flush();

	}

	@flush();

}

// Turns a php.ini size like "8M" into bytes.
function get_install_ini_bytes($value) {

	$value = trim($value);

	if ($value == '') {

		return 0;

	}

	$unit = mb_strtolower(mb_substr($value, -1));

	$number = (float) $value;

	if ($unit == 'g') {

		return (int) ($number * 1024 * 1024 * 1024);

	}

	if ($unit == 'm') {

		return (int) ($number * 1024 * 1024);

	}

	if ($unit == 'k') {

		return (int) ($number * 1024);

	}

	return (int) $number;

}

// The size of a file that this server really accepts.  A big upload is refused by post_max_size
// before it ever reaches us, and that setting is usually the smaller one, so we have to look at
// both of them.  PHP throws the whole request away in that case, which is why an upload that is
// too large used to look like nothing happened at all.
function get_install_upload_limit() {

	$upload_limit = get_install_ini_bytes(ini_get('upload_max_filesize'));

	$post_limit = get_install_ini_bytes(ini_get('post_max_size'));

	if (($post_limit > 0) && (($upload_limit == 0) || ($post_limit < $upload_limit))) {

		return $post_limit;

	}

	return $upload_limit;

}

// Writes a size in a way that a person reads it.
function get_install_size_label($bytes) {

	if ($bytes <= 0) {

		return lang('Unknown');

	}

	if ($bytes >= (1024 * 1024 * 1024)) {

		return number_format($bytes / (1024 * 1024 * 1024), 1) . ' GB';

	}

	if ($bytes >= (1024 * 1024)) {

		return number_format($bytes / (1024 * 1024), 0) . ' MB';

	}

	return number_format($bytes / 1024, 0) . ' KB';

}

// Runs the checks that we show on the install screen, so the person who is installing can see
// what the server can do before they start.  Each check returns a state of ok, warning or error.
function get_install_system_checks() {

	$checks = array();

	$php_state = 'ok';

	if (version_compare(PHP_VERSION, '7.1.0', '<')) {

		$php_state = 'error';

	}

	$checks[] = array('label' => lang('PHP version'), 'value' => PHP_VERSION, 'state' => $php_state);

	// Advice only: Pinegrap runs without OPcache and under PHP's default memory limit.
	$memory_raised = pg_memory_limit_raise();
	$memory_advice = pg_memory_limit_advice(pg_lang_cache_useful(), pg_memory_limit_given(), $memory_raised);

	$checks[] = array(
		'label' => lang('PHP memory'),
		'value' => (pg_memory_limit_given() > 0) ? get_install_size_label(pg_memory_limit_given()) : lang('No limit'),
		'state' => ($memory_advice === '') ? 'ok' : 'warning',
		'detail' => $memory_advice
	);

	// Pinegrap runs without it, on the settings the host chose.
	if (!function_exists('ini_set')) {

		$checks[] = array(
			'label' => lang('PHP settings'),
			'value' => lang('Fixed by the host'),
			'state' => 'warning',
			'detail' => lang('ini_set() is disabled on this server. Pinegrap works without it; ask your host to allow it, so that long tasks get the time and memory they need.')
		);

	}

	$database_value = lang('Not available');

	$database_state = 'error';

	if (function_exists('mysqli_connect')) {

		$database_value = lang('Available');

		$database_state = 'ok';

		// if we are already connected to a database, then show the server version instead
		if (isset(db::$con) && (db::$con != false)) {

			$server_version = @mysqli_get_server_info(db::$con);

			if ($server_version != '') {

				$database_value = $server_version;

			}

		}

	}

	$checks[] = array('label' => lang('MySQL'), 'value' => $database_value, 'state' => $database_state);

	$checks[] = array(
		'label' => lang('Zip support'),
		'value' => (class_exists('ZipArchive') ? lang('Available') : lang('Not available')),
		'state' => (class_exists('ZipArchive') ? 'ok' : 'warning')
	);

	$image_value = lang('Not available');

	$image_state = 'warning';

	if (extension_loaded('imagick')) {

		$image_value = 'Imagick';

		$image_state = 'ok';

	}
	elseif (extension_loaded('gd')) {

		$image_value = 'GD';

		$image_state = 'ok';

	}

	$checks[] = array('label' => lang('Image engine'), 'value' => $image_value, 'state' => $image_state);

	$upload_setting = ini_get('upload_max_filesize');

	$post_setting = ini_get('post_max_size');

	$upload_detail = 'upload_max_filesize ' . $upload_setting . ' · post_max_size ' . $post_setting;

	$upload_state = 'warning';

	// The smaller of the two is what really counts, and when post_max_size is the smaller one a big
	// upload is thrown away before the script sees it, so we point at the setting that has to change.
	if (get_install_ini_bytes($post_setting) < get_install_ini_bytes($upload_setting)) {

		$upload_state = 'error';

		$upload_detail = lang('post_max_size is smaller than upload_max_filesize, so it decides the limit. Raise both.') . ' ' . $upload_detail;

	}

	$checks[] = array(
		'label' => lang('Upload limit'),
		'value' => get_install_size_label(get_install_upload_limit()),
		'state' => $upload_state,
		'detail' => $upload_detail
	);

	$data_directory_path = dirname(__FILE__) . '/../data';

	// pg_dir_writable(), not is_writable(): Windows folders (see there)
	$data_directory_writable = pg_dir_writable($data_directory_path);

	$checks[] = array(
		'label' => lang('Write permission'),
		'value' => ($data_directory_writable ? lang('Available') : lang('Not available')),
		'state' => ($data_directory_writable ? 'ok' : 'error')
	);

	return $checks;

}

// Reads the changelog file and keeps every version section, so the install screen can show what is
// in the version that is about to be installed and what every upgrade step does.  The sections come
// back newest first, keyed by the version number.
// Drops an entry whose text came out empty - a stray tag, or a heading that
// was mistaken for one.
function filter_install_changelog_entry($entry) {

	return (trim($entry['text']) != '');

}

function get_install_changelog_sections() {

	static $sections = null;

	if ($sections !== null) {

		return $sections;

	}

	$sections = array();

	$file_path = dirname(__FILE__) . '/../changelog.txt';

	if (!file_exists($file_path)) {

		return $sections;

	}

	$contents = @file_get_contents($file_path);

	if ($contents == false) {

		return $sections;

	}

	$contents = str_replace("\r\n", "\n", $contents);

	// A version heading is a version number on its own line with a rule of equal signs directly above
	// it (the current layout) or directly below it (older files).  Versions released together share
	// one heading ("2026.2 / 2026.2.1").  The branch reset keeps the version in group 1 for both
	// shapes.  Same pattern as pg_changelog_heading_pattern(), which this screen cannot include.
	$version_pattern = '[0-9][0-9.]*(?:[ \t]*\/[ \t]*[0-9][0-9.]*)*';

	$matched = preg_match_all('/^(?|[ \t]*={5,}[ \t]*\n[ \t]*(' . $version_pattern . ')[ \t]*|[ \t]*(' . $version_pattern . ')[ \t]*\n[ \t]*={5,}[ \t]*)$/m', $contents, $matches, PREG_OFFSET_CAPTURE);

	if (($matched == false) || (count($matches[0]) == 0)) {

		return $sections;

	}

	foreach ($matches[0] as $index => $heading) {

		$version = preg_replace('/[ \t]*\/[ \t]*/', ' / ', $matches[1][$index][0]);

		// preg gives us byte offsets, so we slice with the byte functions here
		$section_start = $heading[1] + strlen($heading[0]);

		$section_end = strlen($contents);

		if (isset($matches[0][$index + 1])) {

			$section_end = $matches[0][$index + 1][1];

		}

		$section = substr($contents, $section_start, $section_end - $section_start);

		$entries = array();

		// A version with many entries is written under topic headings: a line of
		// capitals at the margin over a rule of hyphens.  They are read here so
		// this panel can show the same grouping the file has - and so a heading
		// never ends up glued to the end of the entry above it, which is what
		// the tag-only parse below did with it.
		$group = '';

		$section_lines = explode("\n", $section);

		$entry_tag = '';

		$entry_text = '';

		$entry_group = '';

		foreach ($section_lines as $line_index => $line) {

			$next_line = isset($section_lines[$line_index + 1]) ? $section_lines[$line_index + 1] : '';

			// a topic heading, recognised by the rule of hyphens under it
			if ((preg_match('/^[ \t]{0,4}([A-ZÇĞİÖŞÜ0-9][A-ZÇĞİÖŞÜ0-9 ,:\/&()-]*[A-ZÇĞİÖŞÜ0-9)])[ \t]*$/u', $line, $heading_match))
				&& (preg_match('/^[ \t]{0,4}-{5,}[ \t]*$/', $next_line))) {

				if ($entry_tag != '') {

					$entries[] = array('tag' => $entry_tag, 'text' => trim(preg_replace('/\s+/', ' ', $entry_text)), 'group' => $entry_group);

					$entry_tag = '';

					$entry_text = '';

				}

				$group = trim($heading_match[1]);

				continue;

			}

			// The rule under a heading, the rule that opens the next version and any other divider.
			// It ends the entry above it, so the note under the closing rule at the end of the file
			// never becomes part of the oldest entry.
			if (preg_match('/^[ \t]{0,4}(?:-{5,}|={5,})[ \t]*$/', $line)) {

				if ($entry_tag != '') {

					$entries[] = array('tag' => $entry_tag, 'text' => trim(preg_replace('/\s+/', ' ', $entry_text)), 'group' => $entry_group);

					$entry_tag = '';

					$entry_text = '';

				}

				continue;

			}

			// an entry opens with one or more tags in square brackets
			if (preg_match('/^[ \t]{0,4}\[([^\]\n]+)\][ \t]*(.*)$/', $line, $entry_match)) {

				if ($entry_tag != '') {

					$entries[] = array('tag' => $entry_tag, 'text' => trim(preg_replace('/\s+/', ' ', $entry_text)), 'group' => $entry_group);

				}

				$entry_tag = trim($entry_match[1]);

				$entry_text = $entry_match[2];

				$entry_group = $group;

				continue;

			}

			if (($entry_tag != '') && (trim($line) != '')) {

				$entry_text .= ' ' . trim($line);

			}

		}

		if ($entry_tag != '') {

			$entries[] = array('tag' => $entry_tag, 'text' => trim(preg_replace('/\s+/', ' ', $entry_text)), 'group' => $entry_group);

		}

		$entries = array_values(array_filter($entries, 'filter_install_changelog_entry'));

		if (count($entries) == 0) {

			continue;

		}

		$sections[$version] = array('version' => $version, 'entries' => $entries);

	}

	return $sections;

}

// Shortens a piece of text for the narrow panels on this screen.
function get_install_short_text($text, $length) {

	if (mb_strlen($text) <= $length) {

		return $text;

	}

	return mb_substr($text, 0, $length) . '…';

}

// Returns the color that we use for a changelog tag.  The tags come from the changelog file, so
// we match on the tags that we write in both languages.
function get_install_changelog_tag_class($tag) {

	$tag = mb_strtoupper($tag);

	if (($tag == 'GÜVENLIK') || ($tag == 'GÜVENLİK') || ($tag == 'SECURITY')) {

		return 'theme-danger';

	}

	if (($tag == 'ŞEMA') || ($tag == 'SCHEMA') || ($tag == 'SCHEME')) {

		return 'theme-warning';

	}

	if (($tag == 'DÜZELTME') || ($tag == 'FIX')) {

		return 'theme-primary';

	}

	if (($tag == 'HIZ') || ($tag == 'SPEED') || ($tag == 'PERFORMANCE')) {

		return 'theme-info';

	}

	return 'theme-success';

}

// The install screen is locked when a site exists in the database and nobody has proven that
// they are an administrator of that site.  While it is locked we only output the authentication
// card, because otherwise the names of the backups on the server, the database fields, and the
// submit button would be public information on every site.
define('INSTALL_UNLOCK_SECONDS', 1800);

define('INSTALL_ATTEMPT_LIMIT', 5);

define('INSTALL_ATTEMPT_WINDOW', 900);

function get_install_attempt_file() {

	// Kept with the rest of the scratch files. Nothing here has to survive a tidy-up of
	// data/temp: losing the file only means the attempt counter starts over.
	return dirname(__FILE__) . '/../data/temp/install_attempts.json';

}

// We store a hash of the address instead of the address itself, so the file does not
// become a list of addresses that have visited the install screen.
function get_install_visitor_key() {

	$address = '';

	if (isset($_SERVER['REMOTE_ADDR'])) {

		$address = $_SERVER['REMOTE_ADDR'];

	}

	return md5('pinegrap_install_' . $address);

}

// Reads the failed attempts file and removes everything that is outside of the time window.
function get_install_attempts() {

	$attempts = array();

	$file_path = get_install_attempt_file();

	if (file_exists($file_path)) {

		$contents = @file_get_contents($file_path);

		if ($contents != false) {

			$decoded = @json_decode($contents, true);

			if (is_array($decoded)) {

				$attempts = $decoded;

			}

		}

	}

	// remove attempts that are older than the time window
	foreach ($attempts as $key => $attempt) {

		if ((!isset($attempt['time'])) || (($attempt['time'] + INSTALL_ATTEMPT_WINDOW) < time())) {

			unset($attempts[$key]);

		}

	}

	return $attempts;

}

// Returns the number of seconds that this visitor has to wait before they can try again.
function get_install_attempt_wait() {

	$attempts = get_install_attempts();

	$key = get_install_visitor_key();

	if ((isset($attempts[$key])) && ($attempts[$key]['count'] >= INSTALL_ATTEMPT_LIMIT)) {

		$seconds = ($attempts[$key]['time'] + INSTALL_ATTEMPT_WINDOW) - time();

		if ($seconds > 0) {

			return $seconds;

		}

	}

	return 0;

}

// Returns how many attempts this visitor has left before they are locked out.
function get_install_attempts_remaining() {

	$attempts = get_install_attempts();

	$key = get_install_visitor_key();

	$used = 0;

	if (isset($attempts[$key])) {

		$used = $attempts[$key]['count'];

	}

	$remaining = INSTALL_ATTEMPT_LIMIT - $used;

	if ($remaining < 0) {

		$remaining = 0;

	}

	return $remaining;

}

function add_install_attempt() {

	$attempts = get_install_attempts();

	$key = get_install_visitor_key();

	if (!isset($attempts[$key])) {

		$attempts[$key] = array('count' => 0, 'time' => time());

	}

	$attempts[$key]['count'] = $attempts[$key]['count'] + 1;

	$attempts[$key]['time'] = time();

	write_install_attempts($attempts);

}

function clear_install_attempts() {

	$attempts = get_install_attempts();

	$key = get_install_visitor_key();

	if (isset($attempts[$key])) {

		unset($attempts[$key]);

	}

	write_install_attempts($attempts);

}

function write_install_attempts($attempts) {

	$directory_path = dirname(__FILE__) . '/../data/temp';

	if ((!is_dir($directory_path)) && (!@mkdir($directory_path, 0755, true))) {

		return;

	}

	// The data directory is not reachable from the web, however we still write a file that
	// cannot be executed, and we do not care if the write fails, because the session lock and
	// the password check are what protect the screen.  This file only slows down guessing.
	@file_put_contents(get_install_attempt_file(), json_encode($attempts), LOCK_EX);

}

// Returns true when this session has already authenticated on the install screen and the
// unlock has not expired yet.
function check_install_unlocked() {

	if ((isset($_SESSION['software']['install']['unlocked_until'])) && ($_SESSION['software']['install']['unlocked_until'] > time())) {

		return true;

	}

	return false;

}

// Unlocks the screen for this session, or renews the unlock.  The name the administrator
// unlocked with is kept for the site log, because unlocking signs nobody in.
function set_install_unlocked($username = '') {

	$_SESSION['software']['install']['unlocked_until'] = time() + INSTALL_UNLOCK_SECONDS;

	if ($username !== '') {

		$_SESSION['software']['install']['unlocked_by'] = $username;

	}

}

// The name the site log records for what is done on this screen: the signed-in user's, or the
// one this screen was unlocked with.  An empty string when neither is known, which is the case
// before the unlock and on a new installation.
function get_install_log_username() {

	if ((isset($_SESSION['sessionusername'])) && (is_string($_SESSION['sessionusername'])) && ($_SESSION['sessionusername'] !== '')) {

		return $_SESSION['sessionusername'];

	}

	if ((check_install_unlocked() == true) && (isset($_SESSION['software']['install']['unlocked_by'])) && (is_string($_SESSION['software']['install']['unlocked_by']))) {

		return $_SESSION['software']['install']['unlocked_by'];

	}

	return '';

}

// Returns the number of minutes that are left on the unlock, so we can tell the user.
function get_install_unlock_minutes() {

	if (check_install_unlocked() == false) {

		return 0;

	}

	return (int) ceil(($_SESSION['software']['install']['unlocked_until'] - time()) / 60);

}

// If the ENVIRONMENT constant is set to "development", then set the ENVIRONMENT_SUFFIX to "src".
// This allows us to use source files instead of minified files during development.
if (defined('ENVIRONMENT') and ENVIRONMENT == 'development') {

	define('ENVIRONMENT_SUFFIX', 'src');

	// Otherwise the ENVIRONMENT constant is not defined or set to something else, so set the ENVIRONMENT_SUFFIX to "min".
	
}
else {

	define('ENVIRONMENT_SUFFIX', 'min');

}

// if this script is not being called from an automated upgrade script,
// then generate token and add it to session for visitor if it has not already been done in order to prevent CSRF attacks.
if ($automated_upgrade == false) {

	initialize_token();

}

// create liveform object for form handling
require_once (dirname(__FILE__) . '/../liveform.class.php');

$liveform = new liveform('install');

//Version history
$versions = install_get_versions();

$software_version = $versions[count($versions) - 1]['number'];

$software_version_key = count($versions) - 1;

class db {

	public static $con;

}

// A demonstration site shows this screen to anyone who wants to walk through it, but
// nothing on it acts: no database is tested, created, backed up or upgraded and no file
// is written. The platform that restores the site upgrades it from the command line,
// which this leaves alone.
$install_demo = ((defined('PG_DEMO')) && (PG_DEMO === true) && (PHP_SAPI !== 'cli'));

if ($install_demo == true) {

	if ($automated_upgrade_requested == true) {
		set_response_code(403);
		header('Content-Type: text/plain; charset=utf-8');
		exit('Forbidden');
	}

	$install_demo_action = ((isset($_POST['install_action'])) && (is_string($_POST['install_action']))) ? $_POST['install_action'] : '';

	if ($install_demo_action == 'test_database') {
		header('Content-Type: application/json; charset=utf-8');
		print json_encode(array('state' => 'ok', 'message' => lang('This is a demonstration site: the connection is not tested and nothing is installed.')));
		exit();
	}

	if (in_array($install_demo_action, array('upgrade_step', 'backup_database'), true)) {
		header('Content-Type: application/json; charset=utf-8');
		print json_encode(array('ok' => false, 'error' => lang('This is a demonstration site: nothing is installed or upgraded here.')));
		exit();
	}

	if ($_SERVER['REQUEST_METHOD'] == 'POST') {
		output_install_demo_notice();
	}

}

// if there are database constants in config.php and we can't connect to the database or select the database, then output error
// this is done in order to make sure that someone does not install over an existing site while a database is just having connection issues
if (

(defined('DB_HOST') == true) and (DB_HOST != '') and (!(db::$con = @mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE)))) {

	output_install_database_fault(mysqli_connect_errno());

}

// Find out whether a site already exists in this database before anything is sent to the
// browser.  When a site exists, the install screen only shows the authentication card until
// an administrator of that site has authenticated.  The install script is always public, so
// without this the names of the backups on the server, the database fields and the submit
// button would be readable by anyone who requests this directory.
$install_site_exists = false;

$install_locked = false;

$install_upgrade_continues = false;

if ($automated_upgrade == false) {

	if (

	(defined('DB_HOST') == true) and (DB_HOST != '') and (db::$con = @mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE))) {

		init_mysql_charset();

		// Pin the session sql_mode instead of inheriting the server default, which differs
		// between MySQL 5.7, MySQL 8.0 and MariaDB. Pinegrap relies on non-strict writes,
		// so only NO_ENGINE_SUBSTITUTION is kept.
		mysqli_query(db::$con, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");

		$result = @mysqli_query(db::$con, "SHOW TABLES");

		if ($result != false) {

			while ($row = mysqli_fetch_row($result)) {

				if (($row[0] == 'config') || ($row[0] == 'page') || ($row[0] == 'user')) {

					$install_site_exists = true;

					break;

				}

			}

		}

	}

	// The command line installs into an empty database only. A site that is already there is
	// left as it is, whatever the variables say, so the container that runs this on every
	// start can run it again; one whose database is behind the software is pointed at the
	// upgrade, which stays a step of its own.
	if ($install_cli == true) {

		if ($install_site_exists == true) {

			$install_cli_database_version = (string) db_value("SELECT version FROM config LIMIT 1");

			install_cli_finish('skipped', 'a site is already installed in ' . DB_DATABASE . '@' . DB_HOST . ' (database ' . $install_cli_database_version . ', software ' . $software_version . ')' .
				((($install_cli_database_version !== '') && (version_compare($install_cli_database_version, $software_version, '<'))) ? '; php pinegrap/install/index.php automated_upgrade brings the database up to the software.' : '.'), 0);

		}

		install_cli_check();

	}

	// A cron asked for the automated upgrade over the web.  It gets it with the key from
	// data/config.php (AUTOMATED_UPGRADE_SECRET, opt-in: no constant, no key path), or with a
	// signed-in administrator's session, which is how software_update.php arrives here.
	// Anything else is refused, and the refusal counts towards the same attempt limit as a
	// wrong password on the lock screen, so the key cannot be guessed in a hurry.
	if ($automated_upgrade_requested == true) {

		$automated_upgrade_secret = isset($_REQUEST['secret']) ? (string) $_REQUEST['secret'] : '';

		if (install_secret_matches($automated_upgrade_secret)) {

			$automated_upgrade = true;

			$automated_upgrade_via = 'secret';

		} elseif (($install_site_exists == true) && (check_if_administrator_is_logged_in() == true)) {

			// The administrator gets the screen rather than a single long request: it starts
			// by itself and applies one version per request, so a server limit can only cut
			// one version short and the screen offers to continue from it.  A form that is
			// posted back to this URL is handled by the form handler as usual.
			$automated_upgrade_via = 'session';

			$install_autostart = ($_SERVER['REQUEST_METHOD'] != 'POST');

		} elseif (($install_site_exists == true) && pg_session_install_upgrade_plain(
			$_SERVER['REQUEST_METHOD'], $_REQUEST, $_COOKIE, session_name(), pg_session_install_server_name(), install_bridge_open())) {

			// Relative, so the browser keeps the scheme it came with.
			header('Location: index.php');

			exit();

		} else {

			add_install_attempt();

			if ($install_site_exists == true) {

				log_activity(lang('An automated upgrade was refused because the key did not match and no administrator was signed in.'), '');

			}

			set_response_code(403);

			header('Content-Type: text/plain; charset=utf-8');

			exit('Forbidden');

		}

	}

	// The installation that put this site in place runs its versions over several requests,
	// and its screen posts the installation form again for each. Only that post, with the id
	// this session was given, gets past the lock (pg_install_cut_continues()); no other
	// action, and nothing after the last step or after the window. A new installation cut
	// before its site was ready goes on the same way.
	if (($install_site_exists == true) && ($automated_upgrade == false) && ($install_cli == false)
		&& ($_SERVER['REQUEST_METHOD'] == 'POST') && (isset($_POST['submit'])) && (isset($_POST['restore_id']))
		&& (!isset($_REQUEST['install_action'])) && ((!isset($_POST['install_type'])) || ($_POST['install_type'] === 'install') || ($_POST['install_type'] === ''))) {

		$install_upgrade_continues = install_cut_run_continues();

	}

	// A site exists, so the screen stays locked until this session proves that it belongs to
	// an administrator.  A user who is already logged in to the control panel is never asked.
	if (($install_site_exists == true) && ($automated_upgrade == false) && ($install_upgrade_continues == false)) {

		if ((check_if_administrator_is_logged_in() == false) && (check_install_unlocked() == false)) {

			$install_locked = true;

		}

	}

}

// On a demonstration site the screen opens for anyone the way it does for a new
// installation: the existing site is not offered for upgrade or reinstallation, and
// every request that would act has already been answered above.
if ($install_demo == true) {

	$install_site_exists = false;
	$install_locked = false;

}

// The step and backup requests of the upgrade screen expect JSON.  When the session behind
// them has expired they get a short answer that says so, instead of the lock screen's HTML.
if (($install_locked == true) && (isset($_POST['install_action'])) && ((in_array($_POST['install_action'], array('upgrade_step', 'backup_database'))) || (isset($_POST['update_rollback_call'])))) {

	set_response_code(403);

	header('Content-Type: application/json; charset=utf-8');

	print json_encode(array('ok' => false, 'session' => true, 'status' => 'error', 'error' => lang('Sorry, we could not accept your request because it appears that your session expired.'), 'message' => lang('Sorry, we could not accept your request because it appears that your session expired.')));

	exit();

}

// A continuation the lock turned away runs in the screen's hidden frame, where the lock
// screen would be read as a cut request and posted again for ever. The request before it may
// have finished the installation (its session lock held this one back until then): the
// result says so. Otherwise the way on is signing in on the installation screen, which goes
// on from where it stopped.
if (pg_restore_continuation_refused($_POST, $install_locked) == true) {

	$install_cut_progress = ((isset($_POST['progress_id'])) && (is_string($_POST['progress_id'])) && (preg_match('/^[a-f0-9]{8,32}$/', $_POST['progress_id']) == 1))
		? (string) @file_get_contents(dirname(__FILE__) . '/../data/temp/install_progress_' . $_POST['progress_id'] . '.json')
		: '';

	$install_cut_progress_done = pg_install_progress_done($install_cut_progress);

	start_install_stream();

	if ($install_cut_progress_done == true) {

		@file_put_contents($install_progress_file, $install_cut_progress, LOCK_EX);

		print '
		<div id="pg_stream_result">' . pg_install_progress_result($install_cut_progress) . '</div>
		<script>pg_install_stream_complete();</script>' . get_footer();

		exit();

	}

	// What the installation screen will say: there is nobody to sign in as yet, the site was cut
	// before it was ready, or signing in is enough.
	$install_cut_unowned = install_cut_run_without_administrator();

	if ($install_cut_unowned == true) {

		$install_cut_words = lang('Your session expired or the installation waited too long, and its administrator was not added yet. The installation screen says how to start again.');

	} elseif (install_cut_run_is_new_site() == true) {

		$install_cut_words = lang('Your session expired or the installation waited too long. Sign in on the installation screen as an administrator: it says how to go on.');

	} else {

		$install_cut_words = lang('Your session expired or the installation waited too long. What was done is kept: sign in on the installation screen as an administrator, and it goes on from where it stopped.');

	}

	print '
	<div id="pg_stream_result">
		' . pg_install_ui_fault(
			lang('This installation can no longer be continued from this window.'),
			'<div class="small mt-1">' . h($install_cut_words) . '</div>',
			'<a class="pg-button pg-button-fill" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/" target="_top"><i class="bi ' . (($install_cut_unowned == true) ? 'bi-arrow-left' : 'bi-box-arrow-in-right') . '" aria-hidden="true"></i>' . h(($install_cut_unowned == true) ? lang('Installation') : lang('Sign in')) . '</a>'
		) . '
	</div>
	<script>pg_install_stream_complete();</script>' . get_footer();

	exit();

}

// if the install screen is locked, then handle the unlock form and output the authentication
// screen.  This function never returns.
if ($install_locked == true) {

	output_install_lock_screen();

}

// The install screen can test the database connection before anything is written.  We only answer
// this after the lock, so on a site that already exists it can only be used by an administrator.
if ((isset($_POST['install_action'])) && ($_POST['install_action'] == 'test_database') && ($automated_upgrade == false)) {

	output_install_database_test();

}

// Another language chosen on the screen: what was typed waits in the session for the page that
// the address then draws in that language.
if ((isset($_POST['install_action'])) && ($_POST['install_action'] == 'language') && ($automated_upgrade == false)) {

	output_install_language_switch($liveform);

}

// The upgrade screen applies one version per request through this answer, and it can write
// a backup of the database before the first one.  Both are only answered after the lock, so
// on a site that already exists they can only be used by an administrator.
if ((isset($_POST['install_action'])) && ($_POST['install_action'] == 'upgrade_step') && ($automated_upgrade == false)) {

	output_install_upgrade_step($versions);

}

if ((isset($_POST['install_action'])) && ($_POST['install_action'] == 'restore_discard') && ($automated_upgrade == false)) {

	output_install_restore_discard();

}

if ((isset($_POST['install_action'])) && ($_POST['install_action'] == 'update_rollback') && ($automated_upgrade == false) && ($install_site_exists == true)) {

	output_install_update_rollback();

}

if ((isset($_POST['install_action'])) && ($_POST['install_action'] == 'backup_database') && ($automated_upgrade == false)) {

	output_install_database_backup($versions);

}

// if user has not yet completed install form and this is not being run as part of an automated upgrade, output form
if ((!isset($_POST['submit'])) && ($automated_upgrade == false)) {

	// PHP throws the whole request away when it is larger than post_max_size, so nothing arrives
	// here: no fields, no file, not even the button that was pressed.  Without this the screen just
	// came back empty handed and it looked like the upload did nothing.
	// PHP sets CONTENT_LENGTH to zero when it discards the body, so we go by the fact that a form
	// upload always leaves something behind in $_POST unless the whole request was thrown away.
	if (($_SERVER['REQUEST_METHOD'] == 'POST') && (count($_POST) == 0) && (count($_FILES) == 0) &&
		(isset($_SERVER['CONTENT_TYPE'])) && (stripos($_SERVER['CONTENT_TYPE'], 'multipart/form-data') !== false)) {

		$liveform->mark_error('', lang(array(
			'string' => 'The file you sent is larger than the {var:1} that this server accepts in one request. Copy the backup folder into the backups folder with FTP, or raise post_max_size and upload_max_filesize on the server.',
			'vars' => get_install_size_label(get_install_upload_limit())
		)));

	}

	// If a backup archive was uploaded, then extract it into the backups folder before the form is
	// rendered, so that the new folder is in the list when the form comes back.
	if (isset($_POST['submit_backup_zip'])) {

		// keep everything the visitor already typed in the form
		$liveform->add_fields_to_session();

		process_install_backup_upload($liveform, $install_site_exists);

	}

	// initialize variables
	$upgrade_option = false;

	$output_upgrade_message = '';

	// what the screen tells its script about the upgrade that is ahead
	$database_version = '';

	$upgrade_version_count = 0;

	$upgrade_first_version = '';

	$output_upgrade_button_label = lang('Start the upgrade');

	// shown when the version in the database cannot be matched to this package
	$output_version_warning = '';

	// set when the database already holds a Pinegrap site, so the screen says so before any step
	$install_site_exists = false;

	// what an installation that was cut before its last steps had applied when it is opened again
	$output_install_owed = '';

	// set on the run that applied those owed steps: the screen then shows only that result
	$install_owed_result = false;
	$output_submit_button_value = 'Install';
	$output_submit_button_label = lang('Install');
	$output_submit_button_icon ='bi-play-fill';

	$output_upgrade = '';

	// The install screen is locked until an administrator authenticates, so the
	// install form does not ask for a login again. Initialised here because the
	// screen is printed on paths that never reach the branch below - a first
	// install into an empty database among them, which is exactly when the
	// installer is used.
	$output_install_authentication = '';

	// if DB_HOST is defined,
	// and a connection can be made to the database,
	// and the database can be selected,
	// then check if software is already installed
	if (

	(defined('DB_HOST') == true) and (db::$con = @mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE))) {

		init_mysql_charset();

		// Pin the session sql_mode instead of inheriting the server default, which differs
		// between MySQL 5.7, MySQL 8.0 and MariaDB. Pinegrap relies on non-strict writes,
		// so only NO_ENGINE_SUBSTITUTION is kept.
		mysqli_query(db::$con, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");

		// initialize variable
		$software_installed = false;

		// get all tables in database in order to determine if software is already installed
		$query = "SHOW TABLES";

		$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

		while ($row = mysqli_fetch_row($result)) {

			if (($row[0] == 'config') || ($row[0] == 'page') || ($row[0] == 'user')) {

				$software_installed = true;

				break;

			}

		}

		// if software is already installed, then check if upgrade option should be given
		if ($software_installed == true) {

			$install_site_exists = true;

			$database_version = get_database_version();

			// if the database version cannot be found, then it is probably before 4.5.0, so prepare notice
			if ($database_version == false) {

				$output_upgrade_message = lang('It appears that the software is already installed, however the version is less than 4.5.0. The upgrade feature only supports version 4.5.0 and greater. Alternatively, if you want to replace the existing site with a new site, you may complete the install form below.') . ' ';

				// else the database version can be found, so continue
				
			}
			else {

				$database_version_key = get_version_key($database_version, $versions);

				// An installation cut before its last steps ran (or before the screen sent its design
				// template): once its versions are done, the administrator who opens the installer
				// again gets them, and the screen says which were applied.
				if (($database_version_key !== false) && ($database_version_key >= $software_version_key) && ($_SERVER['REQUEST_METHOD'] != 'POST')) {

					$install_owed_answer = pg_install_owed_finish(true);

					if ($install_owed_answer !== null) {

						$install_owed_result = pg_install_owed_is_result($install_owed_answer);

						$output_install_owed = pg_install_owed_notice_html($install_owed_answer, $install_owed_result);

					}

				}

				// An administrator sent here after the software files were updated, with a database
				// that is already at this version (a release without schema changes): there is
				// nothing to show, so the update flags are reset and they go straight back to the
				// control panel, as the automated upgrade always did.
				if (($install_autostart == true) && ($database_version_key !== false) && ($database_version_key >= $software_version_key) && ($output_install_owed == '')) {

					install_run_upgrades($versions, $database_version_key);

					header('Location: ../welcome.php');

					exit();

				}

				// The version that the database reports is not in the version list of this package.
				// We must not offer an upgrade here, because the upgrade would then start at the very
				// first version and run every step again on a site that is already up to date.
				if ($database_version_key === false) {

					$output_version_warning = pg_install_ui_version_warning($database_version);

				}

				// if database version key is less than software version key, then offer upgrade option
				if (($database_version_key !== false) && ($database_version_key < $software_version_key)) {

					$upgrade_option = true;

					$output_upgrade_message = lang('Please select whether you want to upgrade the existing site or replace the existing site with a new site.') . ' ';

					// if an install type has not already been selected, then select upgrade by default
					if ($liveform->get_field_value('install_type') != 'install') {
						$liveform->assign_field_value('install_type', 'upgrade');
						$output_submit_button_value = 'Upgrade';
						$output_submit_button_label = lang('Start the upgrade');
						$output_submit_button_icon ='bi-arrow-up-circle';

					}

					

					// The install screen is locked until an administrator authenticates, so the upgrade
					// form does not ask for a login again.
					$output_upgrade_authentication = '';

					// Work out what the upgrade will actually do.  A version only touches the database when
					// it has an upgrade function, and the changelog tells us what that change is, so the
					// administrator can read what every step does before starting.
					$output_upgrade_versions = '';

					$upgrade_version_count = 0;

					$upgrade_touches_database = false;

					foreach ($versions as $upgrade_version_key => $upgrade_version) {

						if ($upgrade_version_key <= $database_version_key) {

							continue;

						}

						$upgrade_version_count++;

						if ($upgrade_first_version == '') {

							$upgrade_first_version = $upgrade_version['number'];

						}

						$upgrade_function_name = 'upgrade_to_' . str_replace('.', '_', $upgrade_version['number']);

						$upgrade_version_icon = 'bi-check-circle-fill';

						$upgrade_version_state = 'ok';

						$upgrade_version_note = lang('no database change');

						if ((install_migration_file($upgrade_version['number']) != '') || (function_exists($upgrade_function_name))) {

							$upgrade_touches_database = true;

							$upgrade_version_icon = 'bi-database';

							$upgrade_version_state = 'warning';

							$upgrade_version_note = pg_install_schema_note($upgrade_version['number']);

						}

						if (install_step_missing($upgrade_version['number'])) {

							$upgrade_version_icon = 'bi-x-circle-fill';

							$upgrade_version_state = 'error';

							$upgrade_version_note = install_step_file_text($upgrade_version['number']);

						}

						$output_upgrade_versions .= pg_install_ui_upgrade_row($upgrade_version_icon, $upgrade_version_state, $upgrade_version['number'], $upgrade_version_note);

					}

					// What this server looks like before the first step: the privileges of the database
					// user, the large tables the pending versions rewrite, a run that is still going,
					// what the last run left behind, and room for a backup.  Nothing here stops the
					// upgrade; it says what is likely to go wrong while something can still be done.
					$upgrade_preflight = install_preflight($versions, $database_version_key);

					$output_upgrade_preflight_rows = '';

					foreach ($upgrade_preflight['checks'] as $upgrade_check) {

						$upgrade_check_icons = array('ok' => 'bi-check-circle-fill', 'warning' => 'bi-exclamation-triangle-fill', 'error' => 'bi-x-circle-fill', 'info' => 'bi-info-circle');

						$upgrade_check_state = isset($upgrade_check_icons[$upgrade_check['state']]) ? $upgrade_check['state'] : 'ok';

						$output_upgrade_preflight_rows .= pg_install_ui_upgrade_row($upgrade_check_icons[$upgrade_check_state], $upgrade_check_state, $upgrade_check['label'], $upgrade_check['detail'], $upgrade_check['value']);

					}

					// An update that began and has not reached its end says so when the screen is opened again:
					// a request that was killed leaves its note of the start, a failed version its message.
					$upgrade_state = pg_install_upgrade_state($upgrade_preflight['locked'], ($upgrade_preflight['last'] !== null)
						|| (pg_upgrade_start_from(is_file(pg_upgrade_start_path()) ? file_get_contents(pg_upgrade_start_path()) : '', $database_version, $software_version) !== ''));

					if ($upgrade_state !== 'ready') {

						$output_upgrade_button_label = ($upgrade_state === 'running') ? lang('Follow the upgrade') : lang('Continue the upgrade');

						$output_submit_button_label = $output_upgrade_button_label;

					}

					// what has been added to the software since the version that is installed here
					$output_upgrade_changelog_rows = '';

					foreach (get_install_changelog_sections() as $changelog_section) {

						$changelog_section_key = get_version_key($changelog_section['version'], $versions);

						if (($changelog_section_key === false) || ($changelog_section_key <= $database_version_key)) {

							continue;

						}

						$output_upgrade_changelog_rows .= '<li class="pg-install-check"><span class="pg-code-chip">' . h($changelog_section['version']) . '</span><div class="pg-install-check-text"><span>' . h(pg_install_version_news($changelog_section['version'])) . '</span></div></li>';

					}

					// An update whose upgrade failed leaves the code ahead of the database, and every
					// panel screen, Repair Software included, sends the administrator here. The
					// archive the update took of the old files is offered here, so the old version
					// can be put back without the panel (output_install_update_rollback()).
					$upgrade_rollback_offers = pg_hosted() ? array() : pg_update_rollback_offers(pg_update_backup_list(), $database_version, pg_code_version());

					// Version 2026.4.2 removes the old dashboard's note, and the panel that showed it
					// is closed by now: while the column is there, the note is shown here.
					$upgrade_dashboard_note = db_value("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'dashboard' AND column_name = 'notes_widget_data'")
						? pg_install_dashboard_note(db_value("SELECT notes_widget_data FROM dashboard LIMIT 1"))
						: '';

					// On a demonstration site this screen is open to anyone, and nothing runs there.
					if ($install_demo == false) {

						pg_install_watch_allow(install_lock_name());

					}

					$output_upgrade = pg_install_ui_upgrade(array(
						'from' => $database_version,
						'to' => $software_version,
						'software' => $software_version,
						'state' => $upgrade_state,
						'count' => $upgrade_version_count,
						'versions' => $output_upgrade_versions,
						'checks' => $output_upgrade_preflight_rows,
						'backup' => ($upgrade_preflight['backup_available'] == true),
						'touches' => $upgrade_touches_database,
						'changes' => $output_upgrade_changelog_rows,
						'note' => $upgrade_dashboard_note,
						'rollback' => pg_install_ui_rollback($upgrade_rollback_offers),
						'radios' => $liveform->output_field(array(
							'type' => 'radio',
							'name' => 'install_type',
							'id' => 'upgrade',
							'value' => 'upgrade',
							'class' => 'radio d-none'
						)),
						'install_radio' => $liveform->output_field(array(
							'type' => 'radio',
							'name' => 'install_type',
							'id' => 'install',
							'value' => 'install',
							'class' => 'radio d-none'
						))
					), ($liveform->get_field_value('install_type') == 'install'));

				}

			}


		}

	}




	// initialize variable
	$output_install_option = '';
	// only set for a reinstallation below, but always printed in the form further down
	$reinstallation_verification = '';

	// if there is an upgrade option, then prepare to output install option as a radio button
	if ($upgrade_option != true) {
		//there is no upgrade option, so prepare to output install option as a hidden field
		$output_install_option = $liveform->output_field(array(
			'type' => 'hidden',
			'name' => 'install_type',
			'value' => 'install'
		));
	}

	// The card that asks whether an existing site may be replaced is always part of the form, so the
	// wizard can show it as soon as the database check finds a site.  Until then it stays hidden.
	$reinstallation_verification = pg_install_ui_reinstall(empty($_SESSION['software']['install']['reinstall']), $liveform->output_field(array(
		'type' => 'hidden',
		'name' => 'reinstall_software'
	)) . $liveform->output_field(array(
		'type' => 'checkbox',
		'name' => 'reinstall_software',
		'id' => 'reinstall_software',
		'value' => '1',
		'class' => 'no-bs pg-checkbox'
	)), (!empty($_SESSION['software']['install']['reinstall_tables'])) ? (array) $_SESSION['software']['install']['reinstall_tables'] : array());

	// The starter sites that ship with the software are offered separately from the backups that an
	// administrator has made, so the person who is installing can tell the two apart.
	$install_starter_sites = get_available_starter_sites();

	$install_backups = get_site_backups();

	$install_selected_folder = $liveform->get_field_value('install_from_folder');

	$starter_site_folders = get_starter_site_folders();

	// work out which source the form should open on
	$install_source_type = 'starter';

	if (($install_selected_folder != '') && (!isset($starter_site_folders[$install_selected_folder]))) {

		$install_source_type = 'backup';

	}

	// A restore that was started and did not finish: the site still runs on its own tables, and
	// the form opens on that backup with the id of the restore, so starting the installation
	// continues where the last step stopped.
	$install_unfinished_restore = pg_restore_unfinished();

	$install_unfinished_restore_id = '';

	// The Summary step's problem report question: the form's answer, or a stopped installation's.
	$output_problem_report = pg_install_problem_report_html(pg_install_problem_report_open(
		(string) $liveform->get_field_value('problem_report_question'),
		(string) $liveform->get_field_value('problem_report_on'),
		(string) $liveform->get_field_value('problem_report_identity'),
		$install_unfinished_restore), pg_problem_report_allowed());

	$output_restore_unfinished = '';

	if ($install_unfinished_restore !== null) {

		$install_unfinished_restore_id = $install_unfinished_restore['id'];

		// A new site from the baseline is continued from the new site's card, never as a backup.
		$install_unfinished_baseline = pg_restore_is_baseline($install_unfinished_restore['folder']);

		if (($install_unfinished_baseline == false) && ($install_selected_folder == '') && (is_file(pg_restore_source_path($install_unfinished_restore['folder'])))) {

			$install_selected_folder = $install_unfinished_restore['folder'];

			$install_source_type = 'backup';

			$liveform->assign_field_value('install_from_folder', $install_selected_folder);

		}

		// Its tables are in place and its files are not: it is finished, not discarded, as long as
		// what it needs is still there.
		$install_restore_closed = (($install_unfinished_restore['phase'] === 'swapped') && (pg_restore_holds_site() == true));

		$install_restore_lost = ($install_restore_closed == true) ? pg_restore_lost_files($install_unfinished_restore, array('files' => FILE_DIRECTORY_PATH, 'layouts' => LAYOUT_DIRECTORY_PATH)) : array();

		$output_restore_unfinished = '
		<div class="alert theme-warning d-flex gap-3 align-items-start">
			<i class="bi bi-hourglass-split"></i>
			<div class="flex-grow-1">
				<b>' . lang('An unfinished restore') . '</b>
				<div class="small">' . h(lang(array('string' => '{var:1} · {var:2} · last step {var:3}', 'vars' => array(($install_unfinished_baseline == true) ? lang('A new site') : $install_unfinished_restore['folder'], pg_restore_progress_text($install_unfinished_restore), pg_install_short_time_text((int) $install_unfinished_restore['updated']))))) . '</div>
				<div class="small mt-1">' . ((count($install_restore_lost) > 0) ? lang('The database is the backup\'s already, but its files are not all in place.') : pg_install_unfinished_restore_hint($install_unfinished_baseline, $install_unfinished_restore['phase'] === 'swapped', $install_restore_closed)) . '</div>
				' . (($install_restore_closed == false) ? '<button type="submit" class="pg-button pg-button-quiet pg-button-sm mt-3" name="install_action" value="restore_discard" formnovalidate><i class="bi bi-trash" aria-hidden="true"></i>' . lang('Discard') . '</button>'
					: pg_install_ui_restore_closed($install_restore_lost, ((isset($_GET['restore_discard'])) && ($_GET['restore_discard'] === 'ask')))) . '
			</div>
		</div>';

	}

	// The upload field is only offered when the screen was unlocked, which can only happen when a
	// site exists in the database and an administrator authenticated on the lock screen.  On a
	// server that has no site yet we never offer a public upload.
	$install_upload_allowed = $install_site_exists;

	// The panel's language, asked first, is also the language of a new site's content. A language
	// not chosen yet is the one this screen is shown in.
	if (((string) $liveform->get_field_value('default_software_language') === '') && (pg_software_language_offered(SOFTWARE_LANGUAGE))) {

		$liveform->assign_field_value('default_software_language', SOFTWARE_LANGUAGE);

	}

	// The new site's card carries the classic sample site's folder whatever the language: with a
	// template or "later" the server loads the baseline instead (pg_install_from_baseline()).
	$install_new_site_folder = pg_install_classic_starter(array_column($install_starter_sites, 'folder'));

	$install_card_language = (string) $liveform->get_field_value('default_software_language');

	if ($install_card_language === '') {

		$install_card_language = 'en';

	}

	// The new site is chosen by "Install a new site instead" (and is chosen while the backups
	// are closed); this hidden holder carries the classic folder and the chosen language.
	$output_starter_sites = '';

	if ($install_new_site_folder !== '') {

		$output_starter_site_selected = '';

		if ($install_source_type == 'starter') {

			$output_starter_site_selected = ' selected';

			$install_selected_folder = $install_new_site_folder;

			$liveform->assign_field_value('install_from_folder', $install_new_site_folder);

		}

		$output_starter_sites = '
		<div class="pg-source d-none' . $output_starter_site_selected . '" data-source="starter" data-folder="' . h($install_new_site_folder) . '" data-language="' . h($install_card_language) . '" id="pg_source_new_site">
			<input type="radio" class="visually-hidden pg-choice-input" name="pg_source_choice" value="starter" tabindex="-1" aria-label="' . h(lang('A new site')) . '"' . (($output_starter_site_selected != '') ? ' checked' : '') . '>
		</div>';

	}

	// The backups on the server as rows: when each was taken, its size (the dump and the files
	// the restore puts back) and the version it was taken with, as far as its dump says.
	$install_backup_rows = array();

	$install_backup_selected = ($install_source_type == 'backup') ? $install_selected_folder : '';

	foreach ($install_backups as $backup) {

		$backup_path = dirname(__FILE__) . '/../data/backups/' . $backup['folder'];

		$backup['size'] = '';

		$backup['version'] = '';

		if (is_file($backup_path)) {

			$backup['size'] = get_install_size_label((float) @filesize($backup_path));

		} elseif ($backup['installable'] == true) {

			$backup['size'] = get_install_size_label((float) pg_restore_folder_bytes($backup_path) + (float) pg_restore_folder_bytes($backup_path . '/files') + (float) pg_restore_folder_bytes($backup_path . '/layouts'));

			$backup['version'] = pg_install_backup_version($backup_path . '/sql.sql');

		}

		$install_backup_rows[] = $backup;

	}

	$output_backup_source = pg_install_ui_backup_rows($install_backup_rows, $install_backup_selected);

	// A server whose config.php has no key of its own takes the one of the backup's site.
	if ((count($install_backup_rows) > 0) && (pg_encryption_key_own() === '')) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_key_check.php');

		$output_backup_source .= pg_site_key_field_html($install_backup_selected !== '');

	}

	$output_source_warning = '';

	if ((count($install_starter_sites) == 0) && (count($install_backups) == 0)) {

		$output_source_warning = '<p class="pg-field-help pg-field-error" role="alert">' . lang('There is nothing in the backups folder to install from. The starter sites are normally in the data/backups folder of the software.') . '</p>';

	}

	// The upload is a drop area under the rows; once extracted the backup is one of them. It is
	// only offered when the screen was unlocked (a site exists and an administrator signed in on
	// the lock screen); on a server without a site there is no public upload.
	if ($install_upload_allowed == true) {

		$output_upload_area = pg_install_ui_backup_drop(get_install_upload_limit(), get_install_size_label(get_install_upload_limit()));

	}
	else {

		$output_upload_area = '<p class="pg-field-help">' . lang('To restore a backup that is not on this server yet, copy the backup folder or its .zip archive into the backups folder with FTP, or place the backup archive next to the download assistant and run it again.') . '</p>';

	}

	// prepare the design step: one of the templates of the visual editor, which is what a new
	// site is offered first, or the starter site as it is. The layouts of the widgets a template
	// leaves to the editor are built by the editor's own code when the installation starts, so
	// each template names their kinds, and names the pages its preview can show.
	// Both starter sites ship with the shop switched on, so the templates are read as a site with
	// the shop reads them (the order receipt among the e-mail pages), as the preview reads them.
	if (!defined('ECOMMERCE')) {

		define('ECOMMERCE', true);

	}

	$install_design_templates = pg_install_ui_design_templates();

	$install_design_selected = (string) $liveform->get_field_value('design_template');

	if (!in_array($install_design_selected, array('standard', 'later'), true) && (!isset($install_design_templates[$install_design_selected]))) {

		$install_design_selected = (count($install_design_templates) > 0) ? key($install_design_templates) : 'standard';

	}

	// The designer's addresses in load order: its .min.js, or its sources one by one (development
	// mode, or the .min.js missing), loaded one after another by the design step.
	$output_designer_scripts = json_encode(array_values(pg_js_bundle_urls('assets/js/style_designer.min.js')), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

	$output_design_choices = '';

	$install_design_purposes = array();

	// the first template is the one recommended
	$design_template_number = 0;

	// The language the tiles' pictures are drawn in until the screen knows the starter site's.
	$install_design_local = (defined('SOFTWARE_LANGUAGE')) ? SOFTWARE_LANGUAGE : 'en';

	foreach ($install_design_templates as $design_template) {

		$design_template_number++;

		$design_template_summary = pg_design_template_summary($design_template);

		// The tile shows the template's home page in the look and the palette its file names;
		// the large preview above the grid follows the pickers. A template that names no look
		// wears the default one, as the pickers do (pg_design_template_theme()).
		$design_template_look = ($design_template_summary['look'] !== null) ? (string) $design_template_summary['look'] : pg_design_default_look();

		$design_template_palette = (string) $design_template_summary['palette'];

		$design_template_home = (string) key(pg_design_template_preview_pages($design_template));

		// The ready themes made for the template, for the whole theme picker, and the four the
		// chosen template's block offers: its own pair first.
		$design_template_pairs = pg_design_template_pairs($design_template);

		$design_template_cards = pg_install_ui_design_pairs($design_template_look, $design_template_palette, $design_template_pairs, pg_design_theme_pairs());

		$design_template_picture = pg_design_preview_address('install', array(
			'template' => $design_template['id'],
			'look' => $design_template_look,
			'palette' => $design_template_palette,
			'local' => $install_design_local,
			'page' => $design_template_home
		));

		$design_template_selected = ($install_design_selected == $design_template['id']);

		// The purpose the template is made for, which the chips filter by.
		$install_design_purposes[$design_template['id']] = pg_launch_journey_template_purpose($design_template['id']);

		$output_design_choices .= '
			<div class="pg-source pg-design pg-design-template pg-design-tile mb-0' . ($design_template_selected ? ' selected' : '') . '" data-design="' . h($design_template['id']) . '" data-purpose="' . h($install_design_purposes[$design_template['id']]) . '" data-kinds="' . h(json_encode($design_template['starter_kinds'])) . '" data-home="' . h($design_template_home) . '" data-look="' . h($design_template_look) . '" data-palette="' . h($design_template_palette) . '" data-pairs="' . h(json_encode($design_template_pairs)) . '" data-cards="' . h(json_encode($design_template_cards)) . '" data-icon="' . h($design_template_summary['icon']) . '" data-pages="' . h(lang(array('string' => '{var:1} pages', 'vars' => count($design_template_summary['pages'])))) . '" data-description="' . h($design_template_summary['description']) . '" data-highlights="' . h(json_encode($design_template_summary['highlights'])) . '">
				<input type="radio" class="visually-hidden pg-choice-input" name="pg_design_choice" value="' . h($design_template['id']) . '" aria-labelledby="pg_design_name_' . $design_template_number . '"' . ($design_template_selected ? ' checked' : '') . '>
				<div class="pg-design-tile-picture">
					' . pg_design_live_picture($design_template_picture, array(
						'fallback' => pg_design_thumb_svg($design_template_look, $design_template_palette, '', '', $design_template_summary['thumb'])
					)) . '
					' . (($design_template_number == 1) ? '<span class="badge theme-primary pg-design-tile-badge"><i class="bi bi-stars me-1"></i>' . lang('Recommended') . '</span>' : '') . '
					<span class="pg-design-tile-check" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
				</div>
				<div class="pg-design-tile-text">
					<div class="fw-semibold pg-design-name" id="pg_design_name_' . $design_template_number . '"><i class="bi ' . h($design_template_summary['icon']) . ' me-1 fg-primary"></i>' . h($design_template_summary['name']) . '</div>
					<div class="small fg-secondary text-truncate">' . h($design_template_summary['description']) . '</div>
				</div>
			</div>';

	}

	// The look and the colour palette a template is installed in, the theme picker's built-in
	// choices without the looks and palettes a site makes of its own: there is no site yet.
	$install_design_look = (string) $liveform->get_field_value('design_template_look');

	$install_design_palette = (string) $liveform->get_field_value('design_template_palette');

	// Only the keys are read: '' is "No theme" and "Bootstrap".
	$install_design_looks = array_merge(array('' => array()), pg_design_looks());

	$install_design_palettes = array_merge(array('' => array()), pg_design_palettes());

	// Until the form has been sent, the fields hold the chosen template's own look and palette,
	// as picking a template sets them.
	if (($liveform->field_in_session('design_template_look') == false) && (isset($install_design_templates[$install_design_selected]))) {

		$install_design_selected_theme = pg_design_template_theme($install_design_templates[$install_design_selected]);

		$install_design_look = ($install_design_selected_theme['look'] !== null) ? (string) $install_design_selected_theme['look'] : pg_design_default_look();

		$install_design_palette = (string) $install_design_selected_theme['palette'];

	} elseif (($liveform->field_in_session('design_template_look') == false) || (!isset($install_design_looks[$install_design_look]))) {

		$install_design_look = pg_design_default_look();

	}

	if (!isset($install_design_looks[$install_design_look])) {

		$install_design_look = '';

	}

	if (!isset($install_design_palettes[$install_design_palette])) {

		$install_design_palette = '';

	}

	// The look and the palette travel as two hidden fields the theme picker sets; its cards
	// are drawn from the built-in catalogue, which reads no database.
	$output_design_theme_fields = '<input type="hidden" name="design_template_look" id="design_template_look" value="' . h($install_design_look) . '">'
		. '<input type="hidden" name="design_template_palette" id="design_template_palette" value="' . h($install_design_palette) . '">';

	$output_design_theme_data = json_encode(array(
		'catalog' => pg_design_theme_builtin_catalog(),
		'texts' => pg_design_theme_picker_texts(),
		'done' => lang('Done'),
		'close' => lang('Close')
	), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	// work out which step holds the first error, so the wizard can open that step
	$install_error_step = 0;

	if ($liveform->check_form_errors() == true) {

		$install_error_step = 2;

		if (($liveform->check_field_error('site_name') == true) || ($liveform->check_field_error('admin_username') == true) || ($liveform->check_field_error('admin_email_address') == true) || ($liveform->check_field_error('admin_confirm_email_address') == true) || ($liveform->check_field_error('admin_password') == true) || ($liveform->check_field_error('admin_confirm_password') == true)) {

			$install_error_step = 3;

		}

		if (($liveform->check_field_error('db_host') == true) || ($liveform->check_field_error('db_username') == true) || ($liveform->check_field_error('db_password') == true) || ($liveform->check_field_error('db_database') == true)) {

			$install_error_step = 2;

		}

		if ($liveform->check_field_error('design_template') == true) {

			$install_error_step = 4;

		}

		if ($liveform->check_field_error('default_software_language') == true) {

			$install_error_step = 1;

		}

		if ($liveform->check_field_error('install_from_folder') == true) {

			$install_error_step = 1;

		}

		if ($liveform->check_field_error('install_country') == true) {

			$install_error_step = 1;

		}

		if ($liveform->check_field_error('backup_site_key') == true) {

			$install_error_step = 1;

		}

	}

	// the question about replacing an existing site belongs to the last step
	if ((!empty($_SESSION['software']['install']['reinstall'])) || ($liveform->check_field_error('reinstall_software') == true)) {

		$install_error_step = 5;

	}

	// the language was changed: the step that was open, and the passwords to type again
	$install_language_step = ((isset($_SESSION['software']['install']['language_step'])) && (is_array($_SESSION['software']['install']['language_step'])))
		? $_SESSION['software']['install']['language_step']
		: array('step' => 0, 'again' => array());

	unset($_SESSION['software']['install']['language_step']);

	if ($install_error_step == 0) {

		$install_error_step = $install_language_step['step'];

	}

	// let an administrator see that the screen is unlocked and for how long
	$output_unlock_notice = '';

	$install_unlock_minutes = get_install_unlock_minutes();

	if ($install_unlock_minutes > 0) {

		$output_unlock_notice = '<span class="pg-pill pg-tone-teal">' . h(lang(array('string' => 'Unlocked for {var:1} more minutes', 'vars' => $install_unlock_minutes))) . '</span>';

	}

	// A Pinegrap site in this database is said first, before any step: going on deletes it. It is
	// hidden with the hero while the upgrade of that site is the chosen action. The run that has
	// just applied an installation's owed last steps shows only that result, never this warning.
	$output_existing_site_warning = '';

	// The installation of this site was cut before it was ready, and the window that could go on
	// with it is gone: said above the way to install it again.
	$output_install_cut = '';

	if (($install_site_exists == true) && (pg_install_cut_told(pg_restore_state_read(), install_cut_run_is_new_site(), time()) == true)) {

		$output_install_cut = pg_install_ui_cut_unready();

	}

	if (($install_site_exists == true) && ($install_owed_result == false)) {

		$output_existing_site_warning = pg_install_ui_existing_site(($upgrade_option == true) && ($liveform->get_field_value('install_type') != 'install'), ($database_version == $software_version) ? $database_version : '');

	}

	// the server checks, under the languages of the first step
	$install_system_checks = get_install_system_checks();

	// the languages of the first step's tiles and the top bar's menu
	$install_languages = array();

	foreach (pg_software_languages() as $install_language_code => $install_language) {

		$install_languages[$install_language_code] = $install_language['name'];

	}

	print

	get_header() . '' . pg_css_bundle_tags('assets/css/pg_theme_picker.min.css') . pg_js_bundle_tags('assets/js/pg_live_picture.min.js') . pg_js_bundle_tags('assets/js/pg_theme_picker.min.js') . pg_js_bundle_tags('assets/js/pg_install.min.js') . pg_fields_script() . '
  	<main id="content" class="xl:container pg-install">
		' . pg_install_ui_top($software_version, $install_languages, (string) $liveform->get_field_value('default_software_language'), true) . '
		<div class="pg-install-column">
			' . $liveform->output_errors() . '
			' . $liveform->get_warnings() . '
			' . $liveform->output_notices() . '
			' . $output_version_warning . '
			' . $output_install_owed . '
			' . $output_install_cut . '
		</div>
		' . $output_existing_site_warning . '
				' . (($install_owed_result == true) ? '' : '
				' . ((($output_unlock_notice != '') || ($upgrade_option == true)) ? '<div class="pg-install-column pg-install-hero" id="pg_install_hero">
					' . $output_unlock_notice . '
					' . (($upgrade_option == true) ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" id="pg_back_to_upgrade"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . lang('Software upgrade') . '</button>' : '') . '
				</div>' : '') . '
				<form method="post" enctype="multipart/form-data" id="install_form" style="margin: 0px" novalidate data-pg-language="' . h(((defined('ENFORCEMENT_SOFTWARE_LANGUAGE')) && (ENFORCEMENT_SOFTWARE_LANGUAGE !== '')) ? '' : SOFTWARE_LANGUAGE) . '">
    	  	  	  	' . get_token_field() . '
					<input type="hidden" name="progress_id" id="progress_id" value="">
					<input type="hidden" name="restore_id" id="restore_id" value="' . h($install_unfinished_restore_id) . '">
					' . $output_upgrade . '
					' . $output_install_option . '
					<div class="pg-install-column" id="install_fields">
						' . $output_install_authentication . '
						' . pg_install_ui_stepper() . '
						<div class="pg-panels">
						' . pg_install_ui_language_step(array(
							'languages' => $install_languages,
							'chosen' => (string) $liveform->get_field_value('default_software_language'),
							'checks' => $install_system_checks,
							'has_new_site' => ($install_new_site_folder !== ''),
							'restore_open' => (($install_source_type != 'starter') || ($output_restore_unfinished != '') || ($install_new_site_folder === '')),
							'hidden' => $liveform->output_field(array(
								'type' => 'hidden',
								'id' => 'default_software_language',
								'name' => 'default_software_language'
							)) . $liveform->output_field(array(
								'type' => 'hidden',
								'id' => 'install_from_folder',
								'name' => 'install_from_folder'
							)),
							'country' => pg_install_ui_country_field(
								pg_install_country_page($install_languages, (string) $liveform->get_field_value('default_software_language'), isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '', $liveform->get_field_value('install_country')),
								(($install_source_type == 'starter') && ($install_new_site_folder !== '')),
								($liveform->check_field_error('install_country') == true) ? pg_install_country_refusal('', true) : ''
							),
							'sources' => $output_restore_unfinished . $output_source_warning . $output_starter_sites . $output_backup_source . $output_upload_area
						)) . '
						' . pg_install_ui_database_step($liveform, in_array('db_password', $install_language_step['again'], true)) . '
						' . pg_install_ui_administrator_step($liveform, in_array('admin_password', $install_language_step['again'], true)) . '

						' . pg_install_ui_design_step(array(
							'purposes' => pg_install_ui_design_purposes($install_design_purposes, pg_launch_journey_purpose_cards()),
							'purpose' => pg_install_site_purpose($liveform->get_field_value('site_purpose')),
							'hidden' => $liveform->output_field(array(
								'type' => 'hidden',
								'id' => 'design_template',
								'name' => 'design_template'
							)) . $liveform->output_field(array(
								'type' => 'hidden',
								'id' => 'site_purpose',
								'name' => 'site_purpose'
							)) . '<input type="hidden" name="design_template_starters" id="design_template_starters" value="">',
							'theme_fields' => $output_design_theme_fields,
							'theme_data' => $output_design_theme_data,
							'tiles' => $output_design_choices,
							'count' => count($install_design_templates),
							'selected' => $install_design_selected,
							'language' => (string) $liveform->get_field_value('default_software_language')
						)) . '

						' . pg_install_ui_summary_step($reinstallation_verification, pg_install_ui_run(), $output_problem_report) . '
						</div>
					</div>
    	  	  	  	<div class="buttons navigation" id="install_submit_nav" aria-label="' . h(lang('data edit buttons')) . '">
						<button type="submit" id="submit" name="submit" value="' . $output_submit_button_value . '" class="pg-button pg-button-fill"><i class="bi ' . $output_submit_button_icon . '" aria-hidden="true"></i><span class="pg-btn-label">' . $output_submit_button_label . '</span></button>
    	  	  	  	</div>
				</form>
				') . '
				' . pg_install_first_sign_in_form(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/?install_action=first_sign_in') . '
				<iframe name="pg_install_frame" id="pg_install_frame" title="installation" style="display:none;width:0;height:0;border:0;"></iframe>
  	</main>
  	<script type="text/javascript">
	  	function upgrade_install_switch() {
	  		if ($("input[name=\'install_type\']").length > 0) {
				if(	$("#upgrade").is(":checked")) {
					$("#submit").val("Upgrade");
					$("#submit").html("<i class=\'bi bi-arrow-up-circle\' aria-hidden=\'true\'></i><span class=\'pg-btn-label\'>' . escape_javascript($output_upgrade_button_label) . '</span>");
				}
				if(	$("#install").is(":checked")) {
					$("#submit").val("Install");
					$("#submit").html("<i class=\'bi bi-play-fill\' aria-hidden=\'true\'></i><span class=\'pg-btn-label\'>' . escape_javascript(lang('Install')) . '</span>");
				}
    		}
		}

		// The installation runs in a hidden frame and calls these three functions while it works, so
		// the output appears inside the card on this page.
		// The page address in the language it is drawn in, for the requests and links of this script.
		var pg_install_address = window.location.pathname + "?local=' . rawurlencode(SOFTWARE_LANGUAGE) . '";

		var pg_install_started = false;

		var pg_install_finished = false;

		// The upgrade runs one version per request (pg_upgrade_start below).  These come from
		// the server: how many versions are ahead, and whether the screen should start by
		// itself because an administrator was sent here after the files were updated.
		var pg_upgrade_total = ' . (int) $upgrade_version_count . ';

		var pg_upgrade_from = "' . escape_javascript($database_version) . '";

		var pg_upgrade_to = "' . escape_javascript($software_version) . '";

		var pg_upgrade_database = "' . escape_javascript(defined('DB_DATABASE') ? DB_DATABASE . '@' . DB_HOST : '') . '";

		var pg_upgrade_first = "' . escape_javascript($upgrade_first_version) . '";

		var pg_install_autostart = ' . (($install_autostart == true) ? 'true' : 'false') . ';

		// the name of the file that the installation reports into
		function pg_install_make_id() {
			var id = "";
			var characters = "0123456789abcdef";
			for (var index = 0; index < 16; index++) {
				id += characters.charAt(Math.floor(Math.random() * 16));
			}
			return id;
		}

		var pg_install_seen_steps = {};

		// A share of the run in the order of the language ("42%", "%42"): pg_install_ui_percent().
		function pg_install_percent(percent) {
			return ' . json_encode(pg_install_ui_percent('{n}')) . '.replace("{n}", percent);
		}

		var pg_install_poll_timer = null;

		// The id of the restore whose next step is posted as soon as the frame has loaded, and
		// the flag that lets that post through without starting the screen over.
		var pg_install_continue_id = "";

		var pg_install_resuming = false;

		function pg_install_stream_continue(id) {
			pg_install_continue_id = id;
			$("#restore_id").val(id);
		}

		function pg_install_stream_step(index, seconds, label, detail, state, percent) {
			var console_element = document.getElementById("pg_run_console");
			if (!console_element) { return; }
			if (pg_install_seen_steps[index]) { return; }
			pg_install_seen_steps[index] = true;
			console_element.appendChild(pg_install_run_row(seconds, label, detail, state));
			console_element.scrollTop = console_element.scrollHeight;
			document.getElementById("pg_run_bar").style.width = percent + "%";
			document.getElementById("pg_run_percent").textContent = pg_install_percent(percent);
			document.getElementById("pg_run_now").textContent = label;
		}

		// One step of the run as a row of the list, as pg_install_ui_run_row() draws it: a check,
		// a warning or an error mark with its hidden word, the name, what it did, the seconds.
		function pg_install_run_row(seconds, label, detail, state) {
			var icon = (state === "warning") ? "bi-exclamation-triangle-fill" : ((state === "error") ? "bi-x-circle-fill" : "bi-check-circle-fill");
			var word = (state === "warning") ? "' . escape_javascript(lang('Warning')) . '" : ((state === "error") ? "' . escape_javascript(lang('Error')) . '" : "");
			var row = document.createElement("li");
			row.className = "pg-install-check pg-install-check-" + (((state === "warning") || (state === "error")) ? state : "ok");
			var mark = document.createElement("i");
			mark.className = "bi " + icon;
			mark.setAttribute("aria-hidden", "true");
			row.appendChild(mark);
			if (word) {
				var hidden = document.createElement("span");
				hidden.className = "visually-hidden";
				hidden.textContent = word + ": ";
				row.appendChild(hidden);
			}
			var text = document.createElement("div");
			text.className = "pg-install-check-text";
			var name = document.createElement("span");
			name.textContent = label;
			text.appendChild(name);
			if (detail) {
				var line = document.createElement("div");
				line.className = "pg-field-help";
				line.textContent = detail;
				text.appendChild(line);
			}
			row.appendChild(text);
			var time = document.createElement("span");
			time.className = "pg-text-meta";
			time.textContent = seconds + " s";
			row.appendChild(time);
			return row;
		}

		function pg_install_stream_done(title) {
			if (pg_install_finished === true) { return; }
			pg_install_finished = true;
			if (pg_install_poll_timer) { clearInterval(pg_install_poll_timer); }
			document.getElementById("pg_run_bar").style.width = "100%";
			document.getElementById("pg_run_percent").textContent = pg_install_percent(100);
			document.getElementById("pg_run_now").textContent = title;
		}

		function pg_install_stream_complete(html) {
			pg_install_finished = true;
			if (pg_install_poll_timer) { clearInterval(pg_install_poll_timer); }
			$("#pg_run_result").html(html);
			if ($("#pg_run_result .pg-install-result").length > 0) { PGInstall.forgetCountry(); }
			pg_install_run_heading($("#pg_run_result .pg-install-fault").length > 0);
			pg_install_focus_result();
			pg_install_apply_design();
		}

		// The run takes the column of the Summary: its rows and note give way to the run, and the
		// heading says what is happening, then how it ended. The upgrade has its own panel.
		function pg_install_run_start() {
			var panel = $(".pg-step-panel[data-panel=5]");
			if (panel.length === 0) { return; }
			panel.addClass("pg-install-running");
			// what the try before this one answered must not stand above the answer of this one
			$("#content > .pg-install-column > [role=alert]").remove();
			// The question it asks is answered: over a run it would offer a way back that no longer
			// keeps the site, and over the result it would speak of the site just put in place.
			$("#pg_existing_site_warning").addClass("d-none");
			$(".pg-install-top-language").addClass("d-none");
			panel.find(".pg-install-lead").removeClass("d-none");
			panel.find(".pg-install-heading").text("' . escape_javascript(lang('The installation is running')) . '");
			panel.find(".pg-install-lead").text("' . escape_javascript(lang('Please do not close this window. Each step is listed as it is done.')) . '");
		}

		function pg_install_run_heading(stopped) {
			var panel = $(".pg-step-panel[data-panel=5].pg-install-running");
			if (panel.length === 0) { return; }
			panel.find(".pg-install-heading").text(stopped ? "' . escape_javascript(lang('The installation was stopped.')) . '" : (document.getElementById("pg_install_undone") ? "' . escape_javascript(lang('The update is not finished')) . '" : "' . escape_javascript(lang('Congratulations, the installation is complete!')) . '"));
			panel.find(".pg-install-lead").addClass("d-none");
		}

		// The run hides the buttons that started it, so focus moves into the run area.
		function pg_install_focus_run() {
			var area = document.getElementById("pg_run_area");
			if (area) { area.focus(); }
		}

		// A result (done, stopped, failed) is read out from where focus lands.
		function pg_install_focus_result() {
			var result = document.getElementById("pg_run_result");
			if ((result) && (result.children.length > 0)) { result.focus(); }
		}

		var pg_install_started_at = new Date().getTime();

		function pg_install_seconds() {
			return ((new Date().getTime() - pg_install_started_at) / 1000).toFixed(1);
		}

		// The line under the progress bar of the run; the result screen of owed steps has none.
		function pg_install_say_now(text) {
			var now = document.getElementById("pg_run_now");
			if (now) { now.textContent = text; }
		}

		// An installation made with a design template has a second half, which the site runs
		// itself once the installation is complete (install_action=design_template). Until it
		// has answered the confirmation waits; when it fails the site is the starter site as it
		// was installed, and it can be asked again.

		// A row of the design template: the installing screen writes it into its console; the
		// installer opened again has none, so it joins the list of the notice above.
		function pg_install_design_row(index, label, detail, state) {
			if (document.getElementById("pg_run_console")) {
				pg_install_stream_step(index, pg_install_seconds(), label, detail, state, 100);
				return;
			}
			var notice = $("#pg_install_owed .alert .flex-grow-1").first();
			if (notice.length === 0) { return; }
			var list = $("#pg_install_owed ul");
			if (list.length === 0) {
				list = $("<ul class=\"small mt-2 mb-0\"></ul>");
				notice.children("b").first().after(list);
			}
			var item = $("<li></li>").text(label);
			if (detail) { item.append(" ").append($("<span class=\"fg-secondary\"></span>").text(detail)); }
			list.first().append(item);
		}

		function pg_install_apply_design() {
			var holder = $("#pg_design_apply");
			if (holder.length === 0) { return; }
			var done = $("#pg_run_result .pg-install-done, #pg_install_owed .pg-install-done");
			var working = "' . escape_javascript(lang('Installing the design template…')) . '";
			done.addClass("d-none");
			holder.removeClass("d-none").html("<div class=\"small fg-secondary mt-5\"><span class=\"spinner-border spinner-border-sm me-3\"></span>" + working + "</div>");
			pg_install_say_now(working);
			$.ajax({
				url: pg_install_address + "&install_action=design_template",
				type: "POST",
				dataType: "json",
				timeout: 0,
				data: { key: holder.attr("data-key") }
			}).done(function(answer) {
				if ((answer) && (answer.ok)) {
					// The new pages are written into the site search behind the finished screen;
					// the request goes on when the screen is left (keepalive).
					if ((answer.search) && (window.fetch)) {
						window.fetch(pg_install_address + "&install_action=search_index", {
							method: "POST",
							credentials: "same-origin",
							keepalive: true,
							body: new URLSearchParams({ key: answer.search })
						}).catch(function() {});
					}
					pg_install_design_row("design_1", "' . escape_javascript(lang('Installed the design template')) . '",
						answer.design + (answer.look ? " · " + answer.look : "") + (answer.palette ? " · " + answer.palette : "") + " · " + "' . escape_javascript(lang('{var:1} pages')) . '".replace("{var:1}", answer.pages) + (answer.home ? " · ' . escape_javascript(lang('Home Page')) . ': " + answer.home : ""), "ok");
					// a site from the baseline had no starter pages to take away
					if ((answer.removed) && (answer.removed.pages !== undefined)) {
						pg_install_design_row("design_2", "' . escape_javascript(lang('Removed the pages and page styles of the starter site')) . '",
							"' . escape_javascript(lang('{var:1} pages, {var:2} page styles')) . '".replace("{var:1}", answer.removed.pages).replace("{var:2}", answer.removed.styles), "ok");
					}
					if (answer.mail) {
						pg_install_design_row("design_3", "' . escape_javascript(lang('Switched on the shipping e-mail')) . '", "' . escape_javascript(lang('My Campaign Profiles')) . '", "ok");
					}
					holder.addClass("d-none").empty();
					done.removeClass("d-none");
					pg_install_say_now(document.getElementById("pg_install_undone") ? "' . escape_javascript(lang('The update is not finished')) . '" : "' . escape_javascript(lang('The installation is complete')) . '");
					return;
				}
				var message = "' . escape_javascript(lang('The design template could not be installed.')) . '";
				var retry = true;
				if ((answer) && (answer.error)) { message = answer.error; }
				if ((answer) && ((answer.code === "key") || (answer.code === "missing") || (answer.code === "expired"))) {
					message = "' . escape_javascript(lang('The note that the installation left for the design template was not found, or it has expired.')) . '";
					retry = false;
				}
				if ((answer) && (answer.code === "busy")) {
					message = "' . escape_javascript(lang('The design template is already being installed. Wait a minute, then look at the site.')) . '";
				}
				pg_install_design_failed(message, retry);
			}).fail(function(xhr, status) {
				pg_install_design_failed("' . escape_javascript(lang('The server did not answer while the design template was being installed.')) . '" + ((xhr) && (xhr.status) ? " (HTTP " + xhr.status + ")" : ""), true);
			});
		}

		function pg_install_design_failed(message, retry) {
			var holder = $("#pg_design_apply");
			var safe = document.createElement("div");
			safe.textContent = message;
			pg_install_stream_step("design_error_" + new Date().getTime(), pg_install_seconds(), "' . escape_javascript(lang('The design template could not be installed.')) . '", message, "error", 100);
			holder.html(
				"<div class=\"alert theme-warning d-flex gap-3 align-items-start py-3 px-5 small mb-0\" role=\"alert\"><i class=\"bi bi-exclamation-triangle-fill\" aria-hidden=\"true\"></i><div class=\"flex-grow-1\">" +
				"<b>' . escape_javascript(lang('The design template could not be installed.')) . '</b>" +
				"<div class=\"small mt-1\">" + safe.innerHTML + "</div>" +
				"<div class=\"small mt-1\">' . escape_javascript(lang('The site is installed as the starter site, with its own pages and page styles.')) . '</div>" +
				(retry ? "<div class=\"d-flex gap-3 flex-wrap mt-3\"><button type=\"button\" class=\"pg-button pg-button-fill\" onclick=\"pg_install_apply_design();\"><i class=\"bi bi-arrow-repeat\" aria-hidden=\"true\"></i>' . escape_javascript(lang('Try again')) . '</button></div>" : "") +
				"</div></div>");
			$("#pg_run_result .pg-install-done, #pg_install_owed .pg-install-done").removeClass("d-none");
			pg_install_say_now("");
		}

		// The progress file carries the steps, what the runner is doing right now, the notes of
		// every version (which statements were already in place) and, when a step failed, the
		// version, the message and the statement.  "after" runs once with the answer.
		function pg_install_poll(after) {
			$.get(pg_install_address, {
				install_action: "progress",
				progress_id: $("#progress_id").val(),
				at: new Date().getTime()
			}, null, "json").done(function(answer) {
				if ((!answer) || (!answer.steps)) { if (after) { after(null); } return; }
				if (answer.restore) { $("#restore_id").val(answer.restore); }
				if (answer.run) { pg_install_run_seen = answer.run; }
				$.each(answer.steps, function(index, step) {
					pg_install_stream_step(step.i, step.s, step.l, step.d, step.t, step.p);
				});
				if ((answer.running) && (pg_install_finished !== true)) {
					document.getElementById("pg_run_now").textContent = answer.running;
				}
				if (answer.notes) { pg_install_notes = answer.notes; }
				if (answer.error) {
					pg_install_stream_error(answer.error);
				} else if (answer.done === true) {
					pg_install_stream_done(answer.undone ? "' . escape_javascript(lang('The update is not finished')) . '" : "' . escape_javascript(lang('The installation is complete')) . '");
					if (pg_install_poll_timer) { clearInterval(pg_install_poll_timer); }
				}
				if (after) { after(answer); } else { pg_install_watch_gone(answer); }
			}).fail(function() {
				if (after) { after(null); }
			});
		}

		// A request cut in the middle of its answer: the frame gets no load event and stays at
		// "loading", so the end is read from the progress, which says when the run is gone. Three
		// answers in a row, so that a run that ended by itself is left to the load event; a run
		// whose end was seen to is not looked at again while the next one starts.
		var pg_install_run_seen = "";
		var pg_install_run_judged = "";
		var pg_install_gone_answers = 0;

		function pg_install_watch_gone(answer) {
			if ((!answer.gone) || (answer.run === pg_install_run_judged) || (pg_install_started !== true) || (pg_install_finished !== false)) {
				pg_install_gone_answers = 0;
				return;
			}
			pg_install_gone_answers++;
			if (pg_install_gone_answers >= 3) { pg_install_frame_ended(); }
		}

		// The request in the frame ended without the end of the installation: the next step of
		// a restore is posted, or the cut is looked into.
		function pg_install_frame_ended() {
			if ((pg_install_started !== true) || (pg_install_finished !== false)) { return; }
			pg_install_gone_answers = 0;
			pg_install_run_judged = pg_install_run_seen;
			if (pg_install_continue_id !== "") {
				pg_install_continue_id = "";
				pg_install_resuming = true;
				$("#submit").trigger("click");
				return;
			}
			pg_install_poll_after_cut(5);
		}

		var pg_install_notes = {};

		// A failed step: the console already carries the red line, this is the explanation and
		// the way forward.  Every step is safe to repeat, so "try again" simply resubmits.
		function pg_install_stream_error(error) {
			if (pg_install_finished === true) { return; }
			pg_install_finished = true;
			if (pg_install_poll_timer) { clearInterval(pg_install_poll_timer); }
			document.getElementById("pg_run_now").textContent = "";
			if ($("#pg_run_result").children().length > 0) { return; }
			var safe = document.createElement("div");
			safe.textContent = error.message || "";
			var safe_statement = document.createElement("div");
			safe_statement.textContent = error.statement || "";
			var safe_version = document.createElement("span");
			safe_version.textContent = error.version || "";
			var notes = "";
			if ((error.version) && (pg_install_notes[error.version])) {
				var safe_notes = document.createElement("div");
				safe_notes.textContent = pg_install_notes[error.version].join("\n");
				notes = "<pre class=\"small fg-secondary mt-3 mb-0\" style=\"white-space:pre-wrap;max-height:10rem;overflow:auto;\">" + safe_notes.innerHTML + "</pre>";
			}
			var title = (pg_upgrade_total > 0) ? "' . escape_javascript(lang('The upgrade stopped at version')) . ' " : "' . escape_javascript(lang('The installation stopped at version')) . ' ";
			$("#pg_run_result").html(
				"<div class=\"pg-install-fault\"><div class=\"alert theme-danger d-flex gap-3 align-items-start mb-0\"><i class=\"bi bi-exclamation-triangle-fill\" aria-hidden=\"true\"></i><div class=\"flex-grow-1\">" +
				"<b>" + title + safe_version.innerHTML + "</b>" +
				"<div class=\"small mt-1\">" + safe.innerHTML + "</div>" +
				(error.statement ? "<div class=\"small font-monospace fg-secondary mt-1\">" + safe_statement.innerHTML + "</div>" : "") +
				notes +
				"<div class=\"small mt-3\">' . escape_javascript(lang('The versions before it are recorded, and every step can be run again: start the upgrade once more and it continues from here. If the same statement fails again, the message above says what the database objected to.')) . '</div>" +
				"</div></div>" +
				"<div class=\"pg-install-result-actions\"><button type=\"button\" class=\"pg-button pg-button-fill\" onclick=\"pg_install_retry();\"><i class=\"bi bi-arrow-repeat\" aria-hidden=\"true\"></i>' . escape_javascript(lang('Try again')) . '</button></div>" +
				"</div>");
			pg_install_run_heading(true);
			pg_install_focus_result();
		}

		// Runs the same request again.  The server continues from the last version it recorded.
		function pg_install_retry() {
			if (pg_upgrade_total > 0) { pg_upgrade_resume(); return; }
			pg_install_started = false;
			pg_install_finished = false;
			$("#pg_run_result").empty();
			$("#submit").trigger("click");
		}

		// ── The upgrade, one version per request ──────────────────────────────────
		//
		// The screen asks the server for the next version, shows what came back and asks
		// again, until the server says it is done.  The server writes the version number the
		// moment a step returns, so whatever interrupts a request - a timeout, a closed tab,
		// a lost connection - loses at most the one version that was running, and every
		// step is safe to run again.  A long ALTER TABLE therefore lives inside one request
		// of its own rather than in a request that has to carry a hundred of them.
		var pg_upgrade_active = false;

		var pg_upgrade_applied = 0;

		var pg_upgrade_line = 0;

		var pg_upgrade_started_at = 0;

		var pg_upgrade_current = "";

		var pg_upgrade_failures = 0;

		var pg_upgrade_lock_waits = 0;

		var pg_upgrade_pauses = 0;

		var pg_upgrade_timer = null;

		var pg_upgrade_clock = null;

		var pg_upgrade_asked_at = 0;

		// another run held the lock at the last answer
		var pg_upgrade_behind = false;

		var pg_upgrade_watch_timer = null;

		// the message of the last run that is already in the list
		var pg_upgrade_last_told = "";

		var pg_upgrade_success_html = ' . json_encode(pg_install_ui_upgrade_done()) . ';

		function pg_upgrade_seconds() {
			return ((new Date().getTime() - pg_upgrade_started_at) / 1000).toFixed(1);
		}

		// The heading of the upgrade follows its run: "running", then "done", "undone" (every
		// version applied, a step left out) or, however it stopped, "stopped". What was to be read before the start gives way with the first press.
		function pg_upgrade_say_state(state) {
			var panel = $("#pg_upgrade_panel");
			var running = (state === "running");
			var heading = "' . escape_javascript(lang('The upgrade is not finished')) . '";
			if (running) { heading = "' . escape_javascript(lang('The upgrade is running')) . '"; }
			if (state === "undone") { heading = "' . escape_javascript(lang('The update is not finished')) . '"; }
			if (state === "done") { heading = "' . escape_javascript(lang('The upgrade is complete')) . '"; }
			panel.find(".pg-install-heading").first().text(heading);
			panel.find(".pg-install-lead").first().toggleClass("d-none", !running)
				.text("' . escape_javascript(lang('Please do not close this window. Each step is listed as it is done.')) . '");
			$("#pg_upgrade_count, #pg_upgrade_preflight, #pg_upgrade_notice").addClass("d-none");
			$("#pg_run_bar").toggleClass("progress-bar-striped progress-bar-animated", running);
			if (pg_upgrade_clock) { clearInterval(pg_upgrade_clock); pg_upgrade_clock = null; }
			if (running) {
				pg_upgrade_say_time();
				pg_upgrade_clock = setInterval(pg_upgrade_say_time, 1000);
			}
			clearTimeout(pg_upgrade_watch_timer);
			pg_upgrade_say_watch("");
			if (running) { pg_upgrade_watch_timer = setTimeout(pg_upgrade_watch, 3000); }
		}

		// Beside the run, twice a minute: whether one statement has been at work for minutes, and
		// whether the disk is full. Only a notice comes of it, the run itself is left alone.
		function pg_upgrade_watch() {
			$.ajax({
				url: pg_install_address,
				type: "POST",
				dataType: "json",
				timeout: 25000,
				data: { install_action: "upgrade_watch", token: $("input[name=token]").val() }
			}).done(function(answer) {
				if (pg_upgrade_active) { pg_upgrade_say_watch((answer && answer.state) || ""); }
			}).fail(function(xhr) {
				// a session that may no longer ask cannot tell when the step moves on
				if (xhr.status === 403) { pg_upgrade_say_watch(""); }
			}).always(function() {
				clearTimeout(pg_upgrade_watch_timer);
				if (pg_upgrade_active) { pg_upgrade_watch_timer = setTimeout(pg_upgrade_watch, 30000); }
			});
		}

		function pg_upgrade_say_watch(state) {
			$("#pg_upgrade_watch").children().each(function() {
				$(this).toggleClass("d-none", $(this).attr("data-state") !== state);
			});
		}

		// Beside the line of what runs: the time gone by and, with several versions, their share.
		// How much of one version is done nobody knows, so a single one moves over the whole
		// width without a percentage.
		function pg_upgrade_say_time() {
			if (!pg_upgrade_active) { return; }
			var time = Math.floor((new Date().getTime() - pg_upgrade_started_at) / 1000) + " s";
			var percent = Math.min(99, Math.round((pg_upgrade_applied / Math.max(1, pg_upgrade_total)) * 100));
			var several = (pg_upgrade_total > 1);
			$("#pg_run_bar").css("width", (several ? Math.max(5, percent) : 100) + "%");
			$("#pg_run_percent").text(several ? (pg_install_percent(percent) + " · " + time) : time);
			// The lock answers at once: a request that takes longer is applying the version itself.
			if ((pg_upgrade_asked_at > 0) && (pg_upgrade_behind) && (new Date().getTime() - pg_upgrade_asked_at > 3000)) {
				pg_upgrade_say_version();
			}
		}

		function pg_upgrade_say_version() {
			if (!pg_upgrade_current) { return; }
			var text = "' . escape_javascript(lang(array('string' => 'Version {var:1} is being applied', 'vars' => '{n}'))) . '".replace("{n}", pg_upgrade_current);
			// read out once, not every second
			if ($("#pg_run_now").text() !== text) { $("#pg_run_now").text(text); }
		}

		function pg_upgrade_add_line(label, detail, state) {
			var percent = Math.min(99, Math.round((pg_upgrade_applied / Math.max(1, pg_upgrade_total)) * 100));
			pg_install_stream_step(pg_upgrade_line, pg_upgrade_seconds(), label, detail, state, percent);
			pg_upgrade_line++;
			pg_upgrade_say_time();
		}

		function pg_upgrade_start() {
			if (pg_upgrade_active) { return; }
			pg_upgrade_active = true;
			pg_upgrade_started_at = new Date().getTime();
			pg_upgrade_applied = 0;
			pg_upgrade_line = 0;
			pg_upgrade_current = pg_upgrade_first;
			pg_upgrade_failures = 0;
			pg_upgrade_lock_waits = 0;
			pg_upgrade_pauses = 0;
			pg_install_finished = false;
			pg_install_seen_steps = {};
			pg_install_notes = {};
			$("#pg_run_console").empty();
			pg_upgrade_last_told = "";
			$("#pg_run_result").empty();
			$("#pg_run_now").text("' . escape_javascript(lang('Please Wait')) . '");
			pg_upgrade_behind = false;
			pg_upgrade_say_state("running");
			$("#pg_run_area").removeClass("d-none");
			$("#pg_upgrade_actions").addClass("d-none");
			pg_install_focus_run();
			$("#pg_upgrade_reinstall, #pg_update_rollback").addClass("d-none");
			pg_upgrade_add_line("' . escape_javascript(lang('Connected to the database')) . '", pg_upgrade_database, "ok");
			pg_upgrade_add_line("' . escape_javascript(lang('Worked out the version chain')) . '", pg_upgrade_from + " → " + pg_upgrade_to, "ok");
			pg_upgrade_step();
		}

		// After a failure or a lost connection: ask again.  The server continues from the last
		// version it recorded, so the version that stopped is simply run once more.
		function pg_upgrade_resume() {
			if (pg_upgrade_active) { return; }
			pg_upgrade_active = true;
			pg_upgrade_failures = 0;
			pg_upgrade_lock_waits = 0;
			pg_upgrade_pauses = 0;
			pg_install_finished = false;
			$("#pg_run_result").empty();
			if (pg_upgrade_started_at === 0) { pg_upgrade_start(); pg_upgrade_active = true; return; }
			pg_upgrade_say_state("running");
			pg_upgrade_step();
		}

		function pg_upgrade_step() {
			if (pg_upgrade_timer) { clearTimeout(pg_upgrade_timer); pg_upgrade_timer = null; }
			// while another run holds the lock, its line stays
			if (!pg_upgrade_behind) { pg_upgrade_say_version(); }
			pg_upgrade_asked_at = new Date().getTime();
			$.ajax({
				url: pg_install_address,
				type: "POST",
				dataType: "json",
				timeout: 0,
				data: { install_action: "upgrade_step", token: $("input[name=token]").val(), at: new Date().getTime() }
			}).done(function(answer) {
				pg_upgrade_answer(answer);
			}).fail(function(xhr, status) {
				pg_upgrade_failed(xhr, status);
			});
		}

		function pg_upgrade_answer(answer) {
			if ((!answer) || (typeof answer !== "object")) { pg_upgrade_failed(null, "empty"); return; }
			pg_upgrade_asked_at = 0;
			// an answer of the run itself: the step went on
			if (!answer.locked) { pg_upgrade_say_watch(""); }
			pg_upgrade_failures = 0;
			if (answer.session) { pg_upgrade_session_lost(answer.error); return; }
			if (answer.notes) {
				$.each(answer.notes, function(version, notes) { pg_install_notes[version] = notes; });
			}
			// told once: while another run holds the lock, every answer brings it again
			if ((answer.last) && (answer.last.message) && (pg_upgrade_last_told !== answer.last.message)) {
				pg_upgrade_last_told = answer.last.message;
				pg_upgrade_add_line("' . escape_javascript(lang('The last run stopped at')) . ' " + answer.last.version,
					answer.last.message + (answer.last.statement ? " — " + answer.last.statement : ""), "warning");
			}
			if (answer.locked) {
				// another request holds the lock: a cron, another tab, or the previous request
				// of this very screen, which the web server gave up on while the server kept going.
				// The lock goes away with that connection, so we simply ask again in a moment.
				pg_upgrade_lock_waits++;
				pg_upgrade_behind = true;
				if (pg_upgrade_lock_waits === 1) {
					pg_upgrade_add_line("' . escape_javascript(lang('Another upgrade is running')) . '", answer.error || "", "warning");
				}
				$("#pg_run_now").text("' . escape_javascript(lang('Another upgrade is running')) . '");
				if (pg_upgrade_lock_waits > 720) {
					pg_upgrade_stop("' . escape_javascript(lang('Another upgrade has held the lock for an hour. Refresh this screen to see where it is.')) . '", true);
					return;
				}
				pg_upgrade_timer = setTimeout(pg_upgrade_step, 5000);
				return;
			}
			pg_upgrade_behind = false;
			if (answer.paused) {
				// The version is not finished: it stopped before the request could run into
				// the limit of the web server (or is waiting for something on the database server)
				// and continues in a new request. Nothing was applied, so the count stays.
				pg_upgrade_pauses++;
				pg_upgrade_add_line("' . escape_javascript(lang('Version')) . ' " + (answer.next || ""), answer.paused_note || "", "ok");
				if (pg_upgrade_pauses > 720) {
					pg_upgrade_stop("' . escape_javascript(lang('A version has been continuing for an hour. Refresh this screen to see where it is.')) . '", true);
					return;
				}
				pg_upgrade_current = answer.next || "";
				pg_upgrade_timer = setTimeout(pg_upgrade_step, Math.max(0, (answer.wait || 0)) * 1000);
				return;
			}
			if (answer.steps) {
				$.each(answer.steps, function(index, step) {
					pg_upgrade_applied++;
					if (step.touched) {
						pg_upgrade_add_line("' . escape_javascript(lang('Version')) . ' " + step.number, step.detail, "ok");
					}
				});
			}
			if (!answer.ok) {
				pg_upgrade_add_line("' . escape_javascript(lang('Version')) . ' " + (answer.failed || "") + " ' . escape_javascript(lang('failed')) . '",
					(answer.error || "") + (answer.statement ? " — " + answer.statement : ""), "error");
				pg_upgrade_active = false;
				pg_upgrade_say_state("stopped");
				pg_install_stream_error({ version: answer.failed, message: answer.error, statement: answer.statement });
				return;
			}
			if (answer.done) {
				pg_upgrade_active = false;
				pg_upgrade_say_state(answer.undone ? "undone" : "done");
				// the last steps an installation that was cut still owed, run by this request
				$.each(answer.owed || [], function(index, line) {
					pg_upgrade_add_line(line[0], line[1], line[2]);
				});
				var end = answer.undone ? "' . escape_javascript(lang('The update is not finished')) . '" : "' . escape_javascript(lang('The upgrade is complete')) . '";
				pg_upgrade_add_line(end, pg_upgrade_to, answer.undone ? "warning" : "ok");
				pg_install_stream_done(end);
				var count = "' . escape_javascript(lang('{var:1} versions were applied')) . '".replace("{var:1}", pg_upgrade_applied);
				if (pg_upgrade_applied === 1) { count = "' . escape_javascript(lang('1 version was applied')) . '"; }
				if (pg_upgrade_applied === 0) { count = "' . escape_javascript(lang('the versions were applied by the other run')) . '"; }
				var success = (answer.undone || pg_upgrade_success_html).replace("{from}", $("<span>").text(pg_upgrade_from).html()).replace("{to}", $("<span>").text(pg_upgrade_to).html()).replace("{count}", count);
				if (answer.design_key) {
					var holder = document.createElement("div");
					holder.id = "pg_design_apply";
					holder.className = "d-none";
					holder.setAttribute("data-key", answer.design_key);
					success += holder.outerHTML;
				}
				pg_install_stream_complete(success);
				pg_upgrade_told(answer);
				return;
			}
			pg_upgrade_current = answer.next || "";
			pg_upgrade_step();
		}

		// What the steps said to people, put into the result that already stands with its way on:
		// what is left to do under the Result line, what changed under the buttons.
		function pg_upgrade_told(answer) {
			var block = $("#pg_run_result .pg-install-result").first();
			if (answer.todo) { block.children(".pg-result, #pg_install_undone").first().after(answer.todo); }
			if (answer.changes) { block.children(".pg-install-result-actions").first().after(answer.changes); }
		}

		// No answer, or one that is not JSON: the request died on the way, or the web server
		// gave up on it while the step kept running.  We ask again a few times - while the
		// server is still busy the lock answers, and when it is done the next version
		// follows - and then leave it to the person with a button that continues.
		function pg_upgrade_failed(xhr, status) {
			if ((xhr) && (xhr.status === 403) && (xhr.responseJSON) && (xhr.responseJSON.session)) {
				pg_upgrade_session_lost(xhr.responseJSON.error);
				return;
			}
			pg_upgrade_asked_at = 0;
			pg_upgrade_failures++;
			var what = "";
			if (status === "parsererror") { what = "' . escape_javascript(lang('the answer could not be read')) . '"; }
			if (status === "timeout") { what = "' . escape_javascript(lang('timeout')) . '"; }
			if ((xhr) && (xhr.status)) { what += (what ? " · " : "") + "HTTP " + xhr.status; }
			if (!what) { what = status || ""; }
			// An answer that says why (the database cannot be reached) is told in its own words:
			// the server did answer, and nothing is at work on it.
			var reason = ((xhr) && (xhr.responseJSON) && (xhr.responseJSON.state === "error") && (typeof xhr.responseJSON.error === "string")) ? xhr.responseJSON.error : "";
			if (reason) { what = reason; }
			if (pg_upgrade_failures <= 3) {
				if (pg_upgrade_failures === 1) {
					pg_upgrade_add_line(reason ? "' . escape_javascript(lang('The database of this site cannot be reached')) . '" : "' . escape_javascript(lang('The server did not answer')) . '", what + " · ' . escape_javascript(lang('asking again')) . '", "warning");
				}
				pg_upgrade_timer = setTimeout(pg_upgrade_step, 5000);
				return;
			}
			if (reason) {
				pg_upgrade_add_line("' . escape_javascript(lang('The database of this site cannot be reached')) . '", "", "error");
				pg_upgrade_stop(reason + " ' . escape_javascript(lang('What was done is kept: the upgrade goes on from here.')) . '", false);
				return;
			}
			pg_upgrade_add_line("' . escape_javascript(lang('The server did not answer')) . '", what, "error");
			pg_upgrade_stop("' . escape_javascript(lang('The connection to the server was lost while a version was being applied. The server may still be working on it, or a limit stopped it. The versions before it are recorded, so the upgrade can continue from the same version.')) . '" + (pg_upgrade_current ? " (" + pg_upgrade_current + ", " + what + ")" : ""), false);
		}

		function pg_upgrade_stop(message, refresh_only) {
			pg_upgrade_active = false;
			pg_upgrade_say_state("stopped");
			$("#pg_run_now").text("");
			var safe = document.createElement("div");
			safe.textContent = message;
			$("#pg_run_result").html(
				"<div class=\"pg-install-fault\"><div class=\"alert theme-warning d-flex gap-3 align-items-start py-3 px-5 small mb-0\" role=\"alert\"><i class=\"bi bi-exclamation-triangle-fill\" aria-hidden=\"true\"></i><div class=\"flex-grow-1\">" + safe.innerHTML + "</div></div>" +
				"<div class=\"pg-install-result-actions\">" +
				(refresh_only ? "" : "<button type=\"button\" class=\"pg-button pg-button-fill\" onclick=\"pg_upgrade_resume();\"><i class=\"bi bi-arrow-repeat\" aria-hidden=\"true\"></i>' . escape_javascript(lang('Continue')) . '</button>") +
				"<a class=\"pg-button " + (refresh_only ? "pg-button-fill" : "pg-button-quiet") + "\" href=\"" + pg_install_address + "\"><i class=\"bi bi-arrow-clockwise\" aria-hidden=\"true\"></i>' . escape_javascript(lang('Refresh')) . '</a>" +
				"</div></div>");
			pg_install_focus_result();
		}

		function pg_upgrade_session_lost(message) {
			pg_upgrade_active = false;
			pg_upgrade_say_state("stopped");
			$("#pg_run_now").text("");
			var safe = document.createElement("div");
			safe.textContent = message || "";
			$("#pg_run_result").html(
				"<div class=\"pg-install-fault\"><div class=\"alert theme-danger d-flex gap-3 align-items-start py-3 px-5 small mb-0\" role=\"alert\"><i class=\"bi bi-exclamation-triangle-fill\" aria-hidden=\"true\"></i><div class=\"flex-grow-1\">" +
				"<b>' . escape_javascript(lang('Your session expired')) . '</b>" +
				"<div class=\"small mt-1\">" + safe.innerHTML + "</div>" +
				"<div class=\"small mt-1\">' . escape_javascript(lang('The versions that were applied are recorded. Sign in again and open this screen; the upgrade continues from the version that was recorded last.')) . '</div>" +
				"</div></div>" +
				"<div class=\"pg-install-result-actions\"><a class=\"pg-button pg-button-fill\" href=\"" + pg_install_address + "\"><i class=\"bi bi-arrow-clockwise\" aria-hidden=\"true\"></i>' . escape_javascript(lang('Refresh')) . '</a></div>" +
				"</div>");
			pg_install_focus_result();
		}

		// A request that ended without its end (the server cut it off) is posted again with the
		// id of the installation, and goes on from what the requests before it wrote down. Only a cut
		// at the same point as the one before says that the installation stopped, with a button
		// that continues.
		var pg_install_cut_point = null;

		var pg_install_cut_done_html = ' . json_encode(pg_install_ui_cut_done()) . ';

		// The server that cut the request may need a moment before it answers again: the
		// progress file is asked a few times, two seconds apart, before the cut is judged.
		function pg_install_poll_after_cut(tries) {
			pg_install_poll(function(answer) {
				// The server finished the run all the same: its end came from the progress file,
				// without the result of the answer, which is drawn here with the way on.
				if ((answer) && (answer.done === true) && (!answer.error) && ($("#pg_run_result").children().length === 0)) {
					pg_install_stream_complete(answer.undone || pg_install_cut_done_html);
					return;
				}
				if (pg_install_finished !== false) { return; }
				if ((!answer) && (tries > 1)) {
					setTimeout(function() { pg_install_poll_after_cut(tries - 1); }, 2000);
					return;
				}
				if ((!answer) || (!answer.error)) {
					pg_install_after_cut(answer);
				}
			});
		}

		function pg_install_after_cut(answer) {
			var id = ((answer) && (answer.restore)) ? answer.restore : $("#restore_id").val();
			var point = ((answer) && (answer.steps)) ? answer.steps.length : -1;
			if (id) { $("#restore_id").val(id); }
			if ((id) && (point !== pg_install_cut_point)) {
				pg_install_cut_point = point;
				pg_install_console_rebuild();
				pg_install_resuming = true;
				$("#submit").trigger("click");
				return;
			}
			pg_install_cut_point = null;
			pg_install_stream_failed("<b>' . escape_javascript(lang('The installation stopped before it finished. Please check the server error log.')) . '</b>" +
				(id ? "<div class=\"small mt-1\">' . escape_javascript(lang('It was started again and stopped at the same point. What was done is kept, and Continue goes on from there.')) . '</div>" : ""),
				id ? "<button type=\"button\" class=\"pg-button pg-button-fill\" onclick=\"pg_install_continue_after_cut();\"><i class=\"bi bi-arrow-repeat\" aria-hidden=\"true\"></i>' . escape_javascript(lang('Continue')) . '</button>" : "");
		}

		// The steps the cut request had shown but not written down are not in the state, so
		// the next request numbers its steps from what was: the console is filled again from
		// the progress file instead of keeping lines whose numbers come back.
		function pg_install_console_rebuild() {
			pg_install_seen_steps = {};
			$("#pg_run_console").empty();
		}

		function pg_install_continue_after_cut() {
			pg_install_console_rebuild();
			$("#pg_run_result").empty();
			pg_install_poll_timer = setInterval(pg_install_poll, 700);
			pg_install_resuming = true;
			$("#submit").trigger("click");
		}

		// $action is the way on (Continue, Try again), drawn under the message.
		function pg_install_stream_failed(message, action) {
			if (pg_install_poll_timer) { clearInterval(pg_install_poll_timer); }
			$("#pg_run_result").html("<div class=\"pg-install-fault\"><div class=\"alert theme-danger d-flex gap-3 mb-0\"><i class=\"bi bi-exclamation-triangle-fill\" aria-hidden=\"true\"></i><div>" + message + "</div></div>" +
				(action ? "<div class=\"pg-install-result-actions\">" + action + "</div>" : "") + "</div>");
			pg_install_run_heading(true);
			pg_install_focus_result();
		}

		// The install form is one long form, and the wizard only changes how it is presented.
		// Without JavaScript every step stays visible, so the form still works.
		var pg_install_step = 1;

		var pg_install_step_titles = {
			1: "' . escape_javascript(lang('Language')) . '",
			2: "' . escape_javascript(lang('Database')) . '",
			3: "' . escape_javascript(lang('Administrator')) . '",
			4: "' . escape_javascript(lang('Design')) . '",
			5: "' . escape_javascript(lang('Summary')) . '"
		};

		// The step of the design; a restored backup keeps its own and never sees it.
		var pg_install_design_step = 4;

		// The steps this installation walks through, in order.
		function pg_install_steps() {
			return pg_install_source_is_starter() ? [1, 2, 3, 4, 5] : [1, 2, 3, 5];
		}

		var pg_install_step_word = "' . escape_javascript(lang('Step')) . '";

		var pg_install_step_count = "' . escape_javascript(lang('{var:1} of {var:2}')) . '";

		// Every step checks its own fields before the wizard moves on, so nobody lands on the
		// summary with an empty database or administrator.  Going back is always allowed.  A
		// problem names the field it is said under, or none (said at the top of the step).
		function pg_install_check_step(step) {
			var problems = [];
			var required = function(fields) {
				$.each(fields, function(field, message) {
					if (!$.trim($("#" + field).val())) { problems.push({ field: field, message: message }); }
				});
			};

			if (step === 1) {
				if (!$("#default_software_language").val()) {
					problems.push({ field: "default_software_language", message: "' . escape_javascript(lang('Default Language is required.')) . '" });
				}
				if ((pg_install_source_is_starter()) && (!$("#install_country").val())) {
					problems.push({ field: "install_country", message: "' . escape_javascript(pg_install_country_refusal('', true)) . '" });
				}
				if (!$("#install_from_folder").val()) {
					problems.push({ field: "", message: "' . escape_javascript(lang('Please choose what the site should be installed from.')) . '" });
				}
			}

			if (step === 2) {
				required({
					db_host: "' . escape_javascript(lang('Database server is required.')) . '",
					db_database: "' . escape_javascript(lang('Database Name is required.')) . '",
					db_username: "' . escape_javascript(lang('Database Username is required.')) . '"
				});
			}

			if (step === 3) {
				// A restored backup keeps its own name, so the field is hidden and not asked.
				if (!$("#pg_site_name_row").hasClass("d-none")) {
					required({ site_name: "' . escape_javascript(lang('Site name is required.')) . '" });
				}
				required({ admin_email_address: "' . escape_javascript(lang('E-mail Address is required.')) . '" });
				var email = $.trim($("#admin_email_address").val());
				if ((email) && (!/^[^\\s@]+@[^\\s@]+\\.[^\\s@]+$/.test(email))) {
					problems.push({ field: "admin_email_address", message: "' . escape_javascript(lang('Please enter a valid e-mail address.')) . '" });
				}
				required({
					admin_username: "' . escape_javascript(lang('Username is required.')) . '",
					admin_password: "' . escape_javascript(lang('Password is required.')) . '"
				});
				// The rule the server asks (validate_password_strength()), as the meter reads it.
				if ($("#admin_password").val() && window.pgPasswordStrength && !window.pgPasswordStrength.isStrong($("#admin_password").val())) {
					problems.push({ field: "admin_password", message: "' . escape_javascript(pg_install_admin_password_refusal('')) . '" });
				}
			}

			return problems;
		}

		// The question of the Summary about what the entered database holds: a site, tables of another
		// program that would be replaced, or nothing. What was agreed to for one is asked again
		// for the other.
		function pg_install_show_reinstall(answer) {
			var box = $("#pg_reinstall_box");
			var tables = answer.tables || "";
			var asked = (answer.state === "warning");
			if ((!asked) || ($("#pg_reinstall_tables").text() !== tables)) { $("#reinstall_software").prop("checked", false); }
			$("#pg_reinstall_tables").text(tables);
			box.find("[data-kind=site]").toggleClass("d-none", tables !== "");
			box.find("[data-kind=tables]").toggleClass("d-none", tables === "");
			box.toggleClass("d-none", !asked);
		}

		// As soon as the database step is left we ask the server whether a site is already in that
		// database, so the question about replacing it is asked here instead of after the install
		// button was pressed.
		function pg_install_check_database_state() {
			if ((!$.trim($("#db_host").val())) || (!$.trim($("#db_database").val()))) { return; }
			$.post(pg_install_address, {
				install_action: "test_database",
				token: $("input[name=token]").val(),
				db_host: $("#db_host").val(),
				db_username: $("#db_username").val(),
				db_password: $("#db_password").val(),
				db_database: $("#db_database").val()
			}, null, "json").done(function(answer) {
				if ((answer.state === "ok") || (answer.state === "warning")) { pg_install_show_reinstall(answer); }
			});
		}

		// Each problem under its field, the rest at the top of the step (pg_install.js).
		function pg_install_show_problems(step, problems) {
			return PGInstall.showProblems($(".pg-step-panel[data-panel=" + step + "]")[0], problems);
		}

		// Continue on the Database step tests the connection first: a fault is said under the
		// fields and the step stays; a site found in that database opens the question about
		// replacing it on the Summary.
		var pg_install_testing = false;

		function pg_install_test_database(next) {
			if (pg_install_testing) { return; }
			var problems = pg_install_check_step(2);
			var fault = $("#pg_db_fault");
			fault.prop("hidden", true).text("");
			if (pg_install_show_problems(2, problems)) { return; }
			var button = $(".pg-step-panel[data-panel=2] .pg-install-next");
			pg_install_testing = true;
			button.prop("disabled", true).attr("aria-busy", "true");
			$.post(pg_install_address, {
				install_action: "test_database",
				token: $("input[name=token]").val(),
				db_host: $("#db_host").val(),
				db_username: $("#db_username").val(),
				db_password: $("#db_password").val(),
				db_database: $("#db_database").val()
			}, null, "json").done(function(answer) {
				if ((answer) && ((answer.state === "ok") || (answer.state === "warning"))) {
					pg_install_show_reinstall(answer);
					next();
					return;
				}
				fault.text(((answer) && (answer.message)) ? answer.message : "' . escape_javascript(lang('The connection could not be tested. Please try again.')) . '").prop("hidden", false);
				$("#db_host").trigger("focus");
			}).fail(function() {
				fault.text("' . escape_javascript(lang('The connection could not be tested. Please try again.')) . '").prop("hidden", false);
			}).always(function() {
				pg_install_testing = false;
				button.prop("disabled", false).removeAttr("aria-busy");
			});
		}

		// The step line, the bar and the rail count the steps this installation walks through:
		// a backup has no Design step.
		function pg_install_show_count() {
			var steps = pg_install_steps();
			var position = steps.indexOf(pg_install_step) + 1;
			var text = pg_install_step_word + " " + pg_install_step_count.replace("{var:1}", position).replace("{var:2}", steps.length) + ": " + pg_install_step_titles[pg_install_step];
			$("#pg_rail_design").toggleClass("d-none", steps.indexOf(pg_install_design_step) < 0);
			$("#pg_step_line").text(text);
			$("#pg_step_status").text(text);
			$("#pg_progress_bar").css("width", Math.round(position * 100 / steps.length) + "%");
		}

		// move_focus is true when a person changed the step (Continue, Back, the rail): the
		// panel that held the focused button is hidden, so focus goes to the new step.
		function pg_install_set_step(step, move_focus) {
			var steps = pg_install_steps();
			if (step < 1) { step = 1; }
			if (step > 5) { step = 5; }
			// a step this installation skips: the next one forward, the one before going back
			if (steps.indexOf(step) < 0) { step = (step > pg_install_step) ? step + 1 : step - 1; }
			var refused = false;

			// walk forward one step at a time, so the first step with a problem is the one we stop on
			if (step > pg_install_step) {
				for (var check = pg_install_step; check < step; check++) {
					var problems = pg_install_check_step(check);
					if (problems.length > 0) {
						pg_install_show_problems(check, problems);
						step = check;
						refused = true;
						break;
					}
					pg_install_show_problems(check, []);

					// leaving the database step, so find out what is in that database
					if (check === 2) {
						pg_install_check_database_state();
					}
				}
			}
			var previous_step = pg_install_step;
			pg_install_step = step;
			$(".pg-step-panel").removeClass("active");
			$(".pg-step-panel[data-panel=" + step + "]").addClass("active");
			$("#install_fields").toggleClass("pg-wide-step", step === pg_install_design_step);
			// a finished step is a button back to it; the current and the later ones are not
			$(".pg-install-step").each(function() {
				var number = parseInt($(this).attr("data-step"), 10);
				var item = $(this).closest(".stepper-item");
				item.toggleClass("is-done", number < step);
				$(this).prop("disabled", number >= step);
				$(this).find(".pg-step-done-text").prop("hidden", number >= step);
				if (number === step) { item.attr("aria-current", "step"); } else { item.removeAttr("aria-current"); }
			});
			pg_install_show_count();
			$("#install_submit_nav").toggleClass("d-none", step !== 5);
			if (step === pg_install_design_step) { pg_install_update_design(); }
			if (step === 5) { pg_install_update_review(); }

			// a refused step: its first marked field, else the header of the refused panel, else
			// (nothing to point at on the same step) focus stays and the alert speaks
			if (move_focus === true) {
				var invalid = $(".pg-step-panel[data-panel=" + step + "] [aria-invalid]").first();
				if ((refused) && (invalid.length > 0) && (invalid.is(":visible"))) {
					invalid.trigger("focus");
					return;
				}
				if ((!refused) || (step !== previous_step)) {
					var header = $(".pg-step-panel[data-panel=" + step + "]").find(".pg-install-heading").first();
					header.attr("tabindex", "-1");
					if (header.length > 0) { header[0].focus({ preventScroll: true }); }
				}
			}
			$("html, body").animate({ scrollTop: 0 }, 200);
		}

		function pg_install_update_review() {
			var starter = pg_install_source_is_starter();
			$("#pg_review_language").text($.trim($("input[name=pg_language_choice]:checked").closest(".form-field").find("strong").text()) || "-");
			// only a new site from the baseline takes the country: a backup and the classic
			// sample site bring their own
			var country = ((starter) && ($("#design_template").val() !== "standard")) ? PGInstall.countryStart() : null;
			$("#pg_review_country_row, #pg_review_currency_row, #pg_review_timezone_row").toggleClass("d-none", !country);
			$("#pg_review_country").text(country ? country.name : "-");
			$("#pg_review_currency").text(country ? country.currency : "-");
			$("#pg_review_currency_note").toggleClass("d-none", !country || $("#pg_review_currency_note").attr("data-codes").split(" ").indexOf(country.code) < 0);
			$("#pg_review_timezone").text(country ? country.place : "-");
			$("#pg_review_design_row").toggleClass("d-none", !starter);
			$("#pg_review_backup_row").toggleClass("d-none", starter);
			// a backup brings its own setting of the problem report
			$("#pg_problem_report_row").toggleClass("d-none", !starter);
			$("#pg_review_backup").text(starter ? "-" : ($("#install_from_folder").val() || "-"));
			var review_design = $(".pg-design.selected").attr("data-review") || $.trim($(".pg-design.selected .pg-design-name").first().text()) || "-";
			if ($(".pg-design.selected").hasClass("pg-design-template")) {
				review_design += " · " + pg_install_theme_name();
			}
			$("#pg_review_design").text(review_design);
			var database = $("#db_database").val();
			var host = $("#db_host").val();
			$("#pg_review_database").text(database ? (database + "@" + host) : "-");
			var administrator = $("#admin_username").val();
			var email = $("#admin_email_address").val();
			$("#pg_review_admin").text(administrator ? (administrator + " · " + email) : "-");
		}

		// A design template can only be used with a starter site: a backup or a zip file is
		// restored exactly as it was.
		function pg_install_source_is_starter() {
			var selected = $(".pg-source.selected").not(".pg-design").first();
			return (selected.length > 0) && (selected.attr("data-source") === "starter");
		}

		// Set once the design is chosen by hand: until then a starter site gets the template
		// the screen offers first, and a backup or a zip file the standard installation.
		var pg_install_design_chosen = false;

		// apply_theme: the pickers take the template\'s own look and palette (a template picked
		// by hand, or offered first)
		function pg_install_select_design(element, apply_theme) {
			if ((!element) || ($(element).hasClass("disabled"))) { return; }
			$(".pg-design").removeClass("selected");
			$(element).addClass("selected");
			$("#pg_design_standard").attr("aria-pressed", ($(element).attr("id") === "pg_design_standard") ? "true" : "false");
			if ((apply_theme) && ($(element).hasClass("pg-design-template"))) { pg_install_apply_template_theme($(element)); }
			$(element).find(".pg-choice-input").prop("checked", true);
			$("#design_template").val($(element).attr("data-design"));
			// layouts built for another choice are built again when the installation starts
			$("#design_template_starters").val("");
			pg_install_update_preview();
		}

		function pg_install_update_design() {
			var starter = pg_install_source_is_starter();
			$("#pg_design_only_starter").toggleClass("d-none", starter);
			$(".pg-design-template").toggleClass("disabled", !starter);
			$(".pg-design-template .pg-choice-input").prop("disabled", !starter);
			if ((!starter) && ($("#design_template").val() !== "standard")) {
				pg_install_select_design(document.getElementById("pg_design_standard"));
			} else if ((starter) && (!pg_install_design_chosen) && ($("#design_template").val() === "standard") && ($(".pg-design-template").length > 0)) {
				pg_install_select_design($(".pg-design-template")[0], true);
			}
			pg_install_update_preview();
		}

		// The preview of the chosen template: its home page drawn by the server without a site
		// (install_action=design_preview), in the look and the palette chosen here and in the
		// language of the starter site. The frame holds a 1280 pixel wide page scaled down to
		// the block, or a phone-wide one; a click on it opens the tour of every page and e-mail
		// (install_action=design_tour) in a new tab.
		// the desktop page scaled down, on every screen; the phone view on request
		var pg_design_preview_mobile = false;

		function pg_install_preview_device(mobile) {
			pg_design_preview_mobile = mobile;
			$("#pg_design_desktop").toggleClass("active", !mobile).attr("aria-pressed", mobile ? "false" : "true");
			$("#pg_design_mobile").toggleClass("active", mobile).attr("aria-pressed", mobile ? "true" : "false");
			$("#pg_design_frame_box").toggleClass("pg-mobile", mobile);
			pg_install_scale_preview();
		}

		function pg_install_preview_language() {
			return $(".pg-source.selected").not(".pg-design").first().attr("data-language") || "en";
		}

		function pg_install_preview_url(action, template, page, look, palette) {
			return window.location.pathname + "?" + $.param({
				install_action: action,
				template: template,
				page: page,
				look: look,
				palette: palette,
				local: pg_install_preview_language()
			});
		}

		function pg_install_scale_preview() {
			var box = document.getElementById("pg_design_frame_box");
			var frame = document.getElementById("pg_design_frame");
			if ((!box) || (!frame)) { return; }
			if (pg_design_preview_mobile) {
				frame.style.transform = "";
				frame.style.height = "";
				return;
			}
			var scale = box.clientWidth / 1280;
			if (!scale) { return; }
			frame.style.transform = "scale(" + scale + ")";
			frame.style.height = Math.ceil(box.clientHeight / scale) + "px";
		}

		// Each tile shows its template\'s home page in the template\'s own look and palette, in the
		// language of the starter site; the pictures are drawn when they come into view.
		var pg_design_tiles_language = null;

		function pg_install_update_tiles() {
			var language = pg_install_preview_language();
			if ((language === pg_design_tiles_language) || (!window.PGLivePicture)) { return; }
			pg_design_tiles_language = language;
			$(".pg-design-tile").each(function() {
				var tile = $(this);
				var box = tile.find("[data-pg-live-picture]")[0];
				if (box) {
					window.PGLivePicture.set(box, pg_install_preview_url("design_preview", tile.attr("data-design"), tile.attr("data-home") || "", tile.attr("data-look") || "", tile.attr("data-palette") || ""));
				}
			});
		}

		// The theme: two hidden fields, four ready-theme cards of the theme picker
		// (PGThemePicker, assets/js/pg_theme_picker.js) and "All themes", the whole picker in
		// a dialog. A press on a card sets both fields and redraws the home page picture.
		var pg_design_theme = null;
		var pg_design_theme_cards = null;
		var pg_design_theme_dialog = null;

		function pg_install_theme_data() {
			if (pg_design_theme === null) {
				try { pg_design_theme = JSON.parse($("#pg_design_theme_data").text() || "{}"); } catch (error) { pg_design_theme = {}; }
			}
			return pg_design_theme;
		}

		function pg_install_theme_pairs(card, attribute) {
			try { return JSON.parse(card.attr(attribute) || "[]"); } catch (error) { return []; }
		}

		// The cards follow the panel\'s colour mode.
		function pg_install_theme_mode() {
			var theme = document.documentElement.getAttribute("data-bs-theme");
			if ((theme === "dark") || (theme === "light")) { return theme; }
			return ((window.matchMedia) && (window.matchMedia("(prefers-color-scheme: dark)").matches)) ? "dark" : "light";
		}

		// The worn pair\'s name: "palette · look".
		function pg_install_theme_name() {
			var data = pg_install_theme_data();
			if (!window.PGThemePicker) { return ""; }
			return window.PGThemePicker.pure.pairName(data.catalog || {}, $("#design_template_look").val() || "", $("#design_template_palette").val() || "", data.texts || {});
		}

		function pg_install_theme_wear(look, palette) {
			$("#design_template_look").val(look);
			$("#design_template_palette").val(palette);
			if (pg_design_theme_cards) { pg_design_theme_cards.set(look, palette); }
			if (pg_design_theme_dialog) { pg_design_theme_dialog.picker.set(look, palette); }
			pg_install_update_preview();
		}

		function pg_install_theme_cards(card) {
			var box = document.getElementById("pg_design_theme_cards");
			if ((!box) || (!window.PGThemePicker)) { return; }
			var data = pg_install_theme_data();
			var options = {
				catalog: data.catalog || {},
				templatePairs: pg_install_theme_pairs(card, "data-cards"),
				look: $("#design_template_look").val() || "",
				palette: $("#design_template_palette").val() || "",
				mode: pg_install_theme_mode()
			};
			if (pg_design_theme_cards) {
				pg_design_theme_cards.update(options);
				return;
			}
			options.width = "column";
			options.head = false;
			options.templateLimit = 4;
			options.cardsOnly = true;
			options.texts = data.texts || {};
			pg_design_theme_cards = window.PGThemePicker.mount(box, options);
			box.addEventListener("pg-theme-picker-pick", function(event) {
				pg_install_theme_wear(event.detail.look, event.detail.palette);
			});
		}

		// "All themes": the whole picker over the step; a pick is worn at once behind it.
		function pg_install_theme_open() {
			if ((!window.PGThemePicker) || (!window.pgUI) || (pg_design_theme_dialog)) { return; }
			var data = pg_install_theme_data();
			var texts = data.texts || {};
			var opener = document.getElementById("pg_design_theme_all");
			var parts = pgUI.dialog.build({ id: "pg_design_theme_dialog", size: "xl", scrollable: true, title: texts.theme || "", closeLabel: data.close || "" });
			var done = document.createElement("button");
			done.type = "button";
			done.className = "pg-button pg-button-fill";
			done.textContent = data.done || "";
			done.addEventListener("click", function() { pgUI.dialog.hide(parts.root); });
			parts.footer.appendChild(done);
			var host = document.createElement("div");
			parts.body.appendChild(host);
			document.body.appendChild(parts.root);
			pg_design_theme_dialog = {
				root: parts.root,
				picker: window.PGThemePicker.mount(host, {
					catalog: data.catalog || {},
					templatePairs: pg_install_theme_pairs($(".pg-design.selected"), "data-pairs"),
					look: $("#design_template_look").val() || "",
					palette: $("#design_template_palette").val() || "",
					width: "wide",
					head: false,
					mode: pg_install_theme_mode(),
					texts: texts
				})
			};
			host.addEventListener("pg-theme-picker-pick", function(event) {
				pg_install_theme_wear(event.detail.look, event.detail.palette);
			});
			pgUI.on(parts.root, "dialog", "hidden", function() {
				if (pg_design_theme_dialog) { pg_design_theme_dialog.picker.destroy(); }
				pg_design_theme_dialog = null;
				parts.root.remove();
				if (opener) { opener.focus(); }
			}, { once: true });
			pgUI.dialog.show(parts.root);
		}

		// Picking a template wears its own look and palette; both stay changeable.
		function pg_install_apply_template_theme(card) {
			pg_install_theme_wear(card.attr("data-look") || "", card.attr("data-palette") || "");
		}

		function pg_install_update_preview() {
			var card = $(".pg-design.selected");
			var template = card.hasClass("pg-design-template");
			$("#pg_design_custom").toggleClass("d-none", !template);
			pg_install_update_tiles();
			if (!template) { return; }
			pg_install_theme_cards(card);
			$("#pg_design_theme_name").text(pg_install_theme_name());
			$("#pg_design_chosen_icon").attr("class", "bi me-1 fg-primary " + (card.attr("data-icon") || ""));
			$("#pg_design_chosen_name").text($.trim(card.find(".pg-design-name").text()));
			$("#pg_design_chosen_pages").text(card.attr("data-pages") || "");
			$("#pg_design_chosen_description").text(card.attr("data-description") || "");
			var points = [];
			try { points = JSON.parse(card.attr("data-highlights") || "[]"); } catch (error) { points = []; }
			var list = $("#pg_design_chosen_points").empty();
			$.each(points, function(index, point) {
				$("<li><i class=\"bi bi-check2 fg-primary\" aria-hidden=\"true\"></i><span></span></li>").find("span").text(point).end().appendTo(list);
			});
			$("#pg_design_chosen_more").toggleClass("d-none", points.length === 0);
			var look = $("#design_template_look").val() || "";
			var palette = $("#design_template_palette").val() || "";
			var tour = pg_install_preview_url("design_tour", card.attr("data-design"), "", look, palette);
			$("#pg_design_tour, #pg_design_tour_cover").attr("href", tour);
			// drawn only when it can be seen
			if (!$(".pg-step-panel[data-panel=" + pg_install_design_step + "]").hasClass("active")) { return; }
			var url = pg_install_preview_url("design_preview", card.attr("data-design"), card.attr("data-home") || "", look, palette);
			var frame = document.getElementById("pg_design_frame");
			if ((frame) && (frame.getAttribute("data-url") !== url)) {
				frame.setAttribute("data-url", url);
				$("#pg_design_frame_box").addClass("pg-loading");
				frame.src = url;
			}
			pg_install_scale_preview();
		}

		// Whether the installation still has to build the layouts of a template\'s widgets.
		function pg_install_design_pending() {
			return ($("#design_template").val() !== "standard") && (pg_install_source_is_starter()) && ($("#design_template_starters").val() === "");
		}

		// The widgets a template leaves to the editor get the layouts that the editor\'s own code
		// builds for their kinds, in the language of the starter site, and the layouts travel
		// with the form. The editor script is only loaded for this.
		function pg_install_prepare_design() {
			var card = $(".pg-design.selected");
			var kinds = [];
			try { kinds = JSON.parse(card.attr("data-kinds") || "[]"); } catch (error) { kinds = []; }
			var language = $(".pg-source.selected").not(".pg-design").first().attr("data-language") || "en";
			var status = $("#pg_design_prepare");
			var button = $("#submit");
			var failed = function() {
				button.prop("disabled", false);
				status.attr("class", "alert theme-danger small d-flex gap-3 mt-5 mb-0").html("<i class=\"bi bi-exclamation-triangle\"></i><div>' . escape_javascript(lang('The design template could not be prepared in this browser. Choose the standard installation, or try again in another browser.')) . '</div>");
			};
			var submit = function(starters) {
				$("#design_template_starters").val(JSON.stringify(starters));
				status.attr("class", "d-none").text("");
				button.prop("disabled", false);
				document.getElementById("submit").click();
			};
			if (kinds.length === 0) { submit({}); return; }
			button.prop("disabled", true);
			status.attr("class", "small fg-secondary mt-5").html("<span class=\"spinner-border spinner-border-sm me-3\"></span>' . escape_javascript(lang('Preparing the design template…')) . '");
			$.get(pg_install_address, { install_action: "designer_i18n", language: language }, null, "json").done(function(map) {
				window.sdDesign = { i18n: ((map) && (typeof map === "object")) ? map : {} };
				var build = function() {
					var starters = {};
					try {
						for (var index = 0; index < kinds.length; index++) {
							var tree = StyleDesigner.starterTree(kinds[index]);
							if (!tree) { failed(); return; }
							starters[kinds[index]] = tree;
						}
					} catch (error) { failed(); return; }
					submit(starters);
				};
				if ((typeof StyleDesigner !== "undefined") && (StyleDesigner.starterTree)) { build(); return; }
				var scripts = ' . $output_designer_scripts . ';
				var next = function(index) {
					if (index >= scripts.length) {
						if ((typeof StyleDesigner !== "undefined") && (StyleDesigner.starterTree)) { build(); } else { failed(); }
						return;
					}
					var script = document.createElement("script");
					script.src = scripts[index];
					script.onload = function() { next(index + 1); };
					script.onerror = failed;
					document.head.appendChild(script);
				};
				next(0);
			}).fail(failed);
		}

		function pg_install_select_source(element) {
			if ((!element) || ($(element).hasClass("disabled"))) { return; }
			var source = $(element).attr("data-source");
			$(".pg-source").not(".pg-design").removeClass("selected");
			$(element).addClass("selected");
			$(element).find(".pg-choice-input").prop("checked", true);
			$("#pg_site_name_row").toggleClass("d-none", source !== "starter");
			$("#pg_backup_key_row").toggleClass("d-none", source !== "backup");
			if (source === "starter") {
				$("#install_from_folder").val($(element).attr("data-folder"));
			} else if (source === "backup") {
				$("#install_from_folder").val($(element).attr("data-folder"));
			} else {
				$("#install_from_folder").val("");
			}
			$("#pg_country_row").toggleClass("d-none", source !== "starter");
			pg_install_update_design();
			pg_install_show_count();
		}

		// The language of step 1 is also the language of a new site\'s content: its card carries
		// it for the design previews and the template\'s widget layouts; the folder stays the
		// classic sample site\'s.
		function pg_install_update_new_site() {
			var card = $("#pg_source_new_site");
			var language = $("#default_software_language").val() || "en";
			if ((card.length === 0) || (card.attr("data-language") === language)) { return; }
			card.attr("data-language", language);
			if (card.hasClass("selected")) {
				// layouts built in another language are built again when the installation starts
				$("#design_template_starters").val("");
				pg_install_update_tiles();
			}
			pg_install_update_classic_note();
		}

		// The classic sample site is in English: its link says so under any other language.
		function pg_install_update_classic_note() {
			var language = $("#default_software_language").val() || "en";
			$("#pg_design_classic_english").toggleClass("d-none", language === "en");
		}

		function pg_install_update_mode() {
			var upgrading = ($("#upgrade").length > 0) && ($("#upgrade").is(":checked"));
			$("#install_fields").css("display", "").toggleClass("d-none", upgrading);
			$("#pg_progress_row").toggleClass("d-none", upgrading);
			$("#pg_install_hero").toggleClass("d-none", upgrading);
			$(".pg-install-top-language").toggleClass("d-none", upgrading);
			$("#pg_existing_site_warning").toggleClass("d-none", upgrading);
			$("#pg_upgrade_panel").css("display", "").toggleClass("d-none", !upgrading);
			if (upgrading) {
				$("#install_submit_nav").removeClass("d-none").appendTo("#pg_upgrade_actions");
				$("#pg_run_area").appendTo("#pg_upgrade_run");
			} else {
				$("#install_submit_nav").appendTo("#pg_install_actions");
				$("#pg_run_area").insertAfter("#pg_install_actions");
				pg_install_set_step(pg_install_step);
			}
		}

		$(document).ready(function() {
			upgrade_install_switch();

			// the installer opened again has run the last steps, and the design template waits
			if ($("#pg_install_owed #pg_design_apply").length > 0) { pg_install_apply_design(); }

			// that run shows only its result: there is no wizard to set up
			if ($("#pg_install_result").length > 0) { return; }

			$("input[name=\'install_type\']").on("click focus keydown", function(){
				upgrade_install_switch();
				pg_install_update_mode();
			});

			$(".pg-install #install_fields").closest("form").addClass("pg-wizard-on");

			$(".pg-install-step").on("click", function() {
				pg_install_set_step(parseInt($(this).attr("data-step"), 10), true);
			});

			$(".pg-install-next").on("click", function() {
				if (pg_install_step === 2) {
					pg_install_test_database(function() { pg_install_set_step(3, true); });
					return;
				}
				pg_install_set_step(pg_install_step + 1, true);
			});

			$(".pg-install-change").on("click", function() {
				pg_install_set_step(parseInt($(this).attr("data-step"), 10), true);
			});

			// a field left with a fault says it at once
			PGInstall.onLeave = function(field) {
				var problems = $.grep(pg_install_check_step(pg_install_step), function(problem) { return problem.field === field; });
				PGInstall.showField(field, problems.length ? problems[0].message : "");
			};

			$(".pg-previous").on("click", function() {
				pg_install_set_step(pg_install_step - 1, true);
			});

			$("#pg_install_mode_card").on("click", function() {
				$("#install").prop("checked", true);
				upgrade_install_switch();
				pg_install_update_mode();
				$("html, body").animate({ scrollTop: 0 }, 200);
			});

			$("#pg_back_to_upgrade").on("click", function() {
				$("#upgrade").prop("checked", true);
				upgrade_install_switch();
				pg_install_update_mode();
				$("html, body").animate({ scrollTop: 0 }, 200);
			});

			$(".pg-source").not(".pg-mode-card, .pg-design").on("click", function(event) {
				if ($(event.target).is("select, option")) { return; }
				pg_install_select_source(this);
			});

			$(".pg-design").on("click", function() {
				if ($(this).hasClass("disabled")) { return; }
				pg_install_design_chosen = true;
				pg_install_select_design(this, !$(this).hasClass("selected"));
			});

			$("#default_software_language").on("change", pg_install_update_new_site);

			// the language and the country chosen before a reload, and the browser\'s time zone
			PGInstall.openCountry();

			// Each card holds a visually hidden radio, so Tab reaches the chosen card of a
			// group and Space or the arrow keys choose one; the card follows its radio.
			$(".pg-source .pg-choice-input").on("change", function() {
				if (this.checked) { $(this).closest(".pg-source").trigger("click"); }
			});

			// Enter would submit the form from a radio; it chooses the card instead.
			$(".pg-source .pg-choice-input").on("keydown", function(event) {
				if (event.key !== "Enter") { return; }
				event.preventDefault();
				$(this).closest(".pg-source").trigger("click");
			});

			// If the frame finishes without reporting the end, then something went wrong on the
			// server.  The progress file is read one last time first: a step that failed, or a
			// fatal error the runner caught on shutdown, is written there with its message, and
			// that is far more useful than a pointer to the error log.
			$("#pg_install_frame").on("load", pg_install_frame_ended);

			// hide the question again as soon as it is answered
			$("#reinstall_software").on("change", function() {
				if ($(this).is(":checked")) { $("#pg_reinstall_message").addClass("d-none"); }
			});

			// A file that is larger than the server accepts never reaches the script, so we say so
			// here instead of letting the person wait for a page that comes back unchanged.
			$("#backup_zip").on("change", function() {
				var limit = parseInt($(this).attr("data-limit"), 10);
				var warning = $("#pg_zip_too_large");
				var button = $("button[name=submit_backup_zip]");
				warning.addClass("d-none").text("");
				button.prop("disabled", false);
				if ((!this.files) || (this.files.length === 0) || (!limit)) { return; }
				var file = this.files[0];
				if (file.size > limit) {
					warning.removeClass("d-none").text("' . escape_javascript(lang('This file is larger than the server accepts. Copy the backup folder into the backups folder with FTP instead.')) . '");
					button.prop("disabled", true);
				}
			});

			// a copy of the database before the first step, written by the server
			$("#pg_upgrade_backup").on("click", function() {
				var button = $(this);
				var result = $("#pg_upgrade_backup_result");
				button.prop("disabled", true);
				$("#submit").prop("disabled", true);
				result.attr("class", "small fg-secondary").text("' . escape_javascript(lang('The backup is being written. Depending on the size of the database this takes between a few seconds and a few minutes.')) . '");
				$.ajax({
					url: pg_install_address,
					type: "POST",
					dataType: "json",
					timeout: 0,
					data: { install_action: "backup_database", token: $("input[name=token]").val() }
				}).done(function(answer) {
					if ((answer) && (answer.ok)) {
						result.attr("class", "small fg-success").text("' . escape_javascript(lang('The backup is ready')) . ': data/backups/" + answer.folder + "/sql.sql · " + answer.size + " · " + answer.seconds + " s");
						$("#pg_upgrade_notice.theme-warning").addClass("d-none");
					} else {
						result.attr("class", "small fg-danger").text(((answer) && (answer.error)) ? answer.error : "' . escape_javascript(lang('The backup could not be written.')) . '");
						button.prop("disabled", false);
					}
				}).fail(function(xhr) {
					var message = "' . escape_javascript(lang('The backup could not be written.')) . '";
					if ((xhr) && (xhr.responseJSON) && (xhr.responseJSON.error)) { message = xhr.responseJSON.error; }
					result.attr("class", "small fg-danger").text(message + ((xhr && xhr.status) ? " (HTTP " + xhr.status + ")" : ""));
					button.prop("disabled", false);
				}).always(function() {
					$("#submit").prop("disabled", false);
				});
			});

			// The installation itself runs in a hidden frame and reports every step back to this
			// page, so the output appears right here instead of on another screen.  The upgrade
			// does not: the screen drives it one version per request (pg_upgrade_start).
			$("#submit").on("click", function(event) {
				// the next step of a restore: same form, same console, same progress file
				if (pg_install_resuming === true) {
					pg_install_resuming = false;
					pg_install_gone_answers = 0;
					pg_install_run_judged = pg_install_run_seen;
					return true;
				}

				var upgrading = ($("#upgrade").length > 0) && ($("#upgrade").is(":checked"));

				if ((upgrading) && (pg_upgrade_total > 0)) {
					event.preventDefault();
					pg_upgrade_start();
					return false;
				}

				if ((!upgrading) && (!$("#pg_reinstall_box").hasClass("d-none")) && (!$("#reinstall_software").is(":checked"))) {
					event.preventDefault();
					$("#pg_reinstall_message").removeClass("d-none");
					$("#reinstall_software").trigger("focus");
					$("#pg_reinstall_box")[0].scrollIntoView({ behavior: "smooth", block: "center" });
					return false;
				}

				if ((!upgrading) && (pg_install_design_pending())) {
					event.preventDefault();
					pg_install_prepare_design();
					return false;
				}

				pg_install_started = true;
				pg_install_started_at = new Date().getTime();
				pg_install_finished = false;
				pg_install_seen_steps = {};
				$("#pg_run_console").empty();
				$("#pg_run_result").empty();
				$("#pg_run_bar").css("width", "0");
				$("#pg_run_percent").text(pg_install_percent(0));
				$("#progress_id").val(pg_install_make_id());
				pg_install_poll_timer = setInterval(pg_install_poll, 700);
				$("#install_form").attr("target", "pg_install_frame");
				$("#pg_run_area").removeClass("d-none");
				if (upgrading) {
					$("#pg_upgrade_actions").addClass("d-none");
					$("#pg_upgrade_reinstall, #pg_update_rollback").addClass("d-none");
				} else {
					$("#pg_install_actions").addClass("d-none");
					$("#pg_reinstall_box").addClass("d-none");
					pg_install_run_start();
					$(".pg-install-step").prop("disabled", true);
				}
				pg_install_focus_run();
				return true;
			});

			// make sure the hidden field matches the source that is selected on screen
			if (!$("#install_from_folder").val()) {
				var selected_source = $(".pg-source.selected").not(".pg-design").first();
				if (selected_source.length > 0) {
					pg_install_select_source(selected_source[0]);
				}
			}

			if (!$("#design_template").val()) { $("#design_template").val($(".pg-design.selected").attr("data-design") || "standard"); }
			pg_install_design_chosen = ($("#design_template").val() !== ($(".pg-design").first().attr("data-design") || ""));
			pg_install_update_design();

			$("#pg_design_theme_all").on("click", function() {
				pg_install_theme_open();
			});

			$("#pg_design_desktop, #pg_design_mobile").on("click", function() {
				pg_install_preview_device(this.id === "pg_design_mobile");
			});

			$("#pg_design_frame").on("load", function() {
				$("#pg_design_frame_box").removeClass("pg-loading");
			});

			// The tour opens from a script, so its continue button can close its tab again.
			$("#pg_design_tour, #pg_design_tour_cover").on("click", function(event) {
				var tour = window.open(this.href, "_blank");
				if (tour) {
					event.preventDefault();
					try { tour.opener = null; } catch (error) {}
				}
			});

			$(window).on("resize", pg_install_scale_preview);

			// If the form came back with an error, then open the step that holds it.
			var error_step = ' . (int) $install_error_step . ';

			pg_install_set_step((error_step > 0) ? error_step : 1, ' . (($install_language_step['step'] > 0) ? 'true' : 'false') . ');

			pg_install_update_mode();

			// sent here after the software files were updated: start without a click
			if ((pg_install_autostart) && (pg_upgrade_total > 0) && ($("#upgrade").length > 0)) {
				$("#upgrade").prop("checked", true);
				upgrade_install_switch();
				pg_install_update_mode();
				pg_upgrade_start();
			}
		});
  	</script>' .

	get_footer();

	$liveform->remove_form('install');

	$_SESSION['software']['install']['reinstall'] = false;

	// else user has completed install form or this is being run as part of an automated upgrade, so process form
	
}
else {

	// The widget layouts of a design template travel with the form but not into the session:
	// they are large, and nothing but the installation below reads them.
	$install_design_starters_json = '';

	if ((isset($_POST['design_template_starters'])) && (is_string($_POST['design_template_starters']))) {

		$install_design_starters_json = $_POST['design_template_starters'];

	}

	unset($_POST['design_template_starters'], $_REQUEST['design_template_starters']);

	// The screen asks the e-mail address and the password once; the form reads $_REQUEST.
	$_POST = pg_install_fill_confirm_fields($_POST);

	$_REQUEST = pg_install_fill_confirm_fields($_REQUEST);

	// The tile is the language the person sees chosen. The page's script copies it into the
	// field; without a script only the tile says it.
	if ((isset($_POST['pg_language_choice'])) && (pg_software_language_offered($_POST['pg_language_choice']))) {

		$_POST['default_software_language'] = $_REQUEST['default_software_language'] = $_POST['pg_language_choice'];

	}

	// Without a script nothing chooses a design, and an empty one is the classic sample site,
	// which brings its own country. The person was asked for one, so the site starts from the
	// baseline, as with "I will choose the design later in the panel".
	if ((isset($_POST['install_country'], $_POST['design_template'])) && ($_POST['design_template'] === '')) {

		$_POST['design_template'] = $_REQUEST['design_template'] = 'later';

	}

	// "Try again" posts the form from the screen that shows what stopped it, so the messages
	// are still in the session: this post is judged on its own.
	$liveform->unmark_errors();

	$liveform->clear_notices();

	$liveform->add_fields_to_session();

	// if software should be upgraded, then upgrade site
	if (($liveform->get_field_value('install_type') == 'upgrade') || ($automated_upgrade == true)) {

		db::$con = @mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE);

		init_mysql_charset();

		// Pin the session sql_mode instead of inheriting the server default, which differs
		// between MySQL 5.7, MySQL 8.0 and MariaDB. Pinegrap relies on non-strict writes,
		// so only NO_ENGINE_SUBSTITUTION is kept.
		mysqli_query(db::$con, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");

		// The install screen locks itself when a site already exists in the database, so by the time
		// this form can be submitted the session is either logged in as an administrator or it has
		// authenticated on the lock screen.  We check it again here, because this is the request that
		// actually changes the site.
		if (($automated_upgrade == false) && (check_if_administrator_is_logged_in() == false) && (check_install_unlocked() == false)) {

			log_activity(lang('access denied to submit installation form because an administrator was not authenticated'), get_install_log_username());

			exit(lang('Please authenticate as an administrator of this site before you install or upgrade.'));

		}

		// The install form carries the session token.  The automated upgrade has no form and is
		// authenticated by its key or by the administrator's session above, so only the form
		// submission is checked: without this an administrator's browser could be made to start
		// the upgrade from a page on another site.
		if ($automated_upgrade == false) {

			$upgrade_session_token = (string) (isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : '');

			$upgrade_posted_token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';

			if (($upgrade_session_token === '') || (!hash_equals($upgrade_session_token, $upgrade_posted_token))) {

				log_activity(lang('access denied to submit installation form because visitor\'s session expired or because request might have come from an unauthorized location'), get_install_log_username());

				exit(lang('Sorry, we could not accept your request because it appears that your session expired.'));

			}

		}

		// if an error exists, then return to form
		if ($liveform->check_form_errors() == true) {

			return_to_form();

		}

		$database_version = get_database_version();

		$database_version_key = get_version_key($database_version, $versions);

		// Refuse to upgrade from a version that is not in the version list of this package.  Without
		// this the loop below would start at the first version and run every step again.
		if ($database_version_key === false) {

			$liveform->mark_error('', lang(array(
				'string' => 'The version in the database ({var:1}) is not part of this package, so the upgrade is not offered. Correct the version in the config table, or install the site again.',
				'vars' => h($database_version)
			)));

			return_to_form();

		}

		// Count what is ahead of us, so the screen can show how far along the upgrade is.  Only the
		// versions that really do something to the database are reported, otherwise a site that is
		// years behind would print hundreds of lines.
		$upgrade_applied_count = 0;

		$upgrade_database_steps = 0;

		foreach ($versions as $version_key => $version) {

			if ($version_key <= $database_version_key) {

				continue;

			}

			$upgrade_applied_count++;

			if ((install_migration_file($version['number']) != '') || (function_exists(install_upgrade_function($version['number'])))) {

				$upgrade_database_steps++;

			}

		}

		$install_expected_steps = $upgrade_database_steps + 3;

		// from here on the page is sent to the browser step by step
		if ($automated_upgrade == false) {

			start_install_stream();

			add_install_step(lang('Connected to the database'), DB_DATABASE . '@' . DB_HOST);

			add_install_step(lang('Worked out the version chain'), $database_version . ' → ' . $software_version);

		}

		// The runner takes a lock, applies every version after the one in the database, writes
		// each number into config.version the moment its step returns, and turns a failing
		// statement into a reported failure instead of a dead page.  Every step is safe to run
		// twice, so after a failure the answer is simply to start the upgrade again.
		$upgrade_result = install_run_upgrades($versions, $database_version_key, array('stream' => ($automated_upgrade == false)));

		if ($upgrade_result['ok'] == false) {

			output_install_upgrade_failure($upgrade_result, $database_version, $automated_upgrade, $automated_upgrade_via);

		}

		// This request ran every version, so its own notes are the whole.
		$install_told_shown = pg_install_told_still(pg_install_told_shown(pg_install_told_join(null, install_told()), $upgrade_result['undone']), 'install_table_engine');

		// What an installation that was cut still owes runs once its versions are done. An
		// upgrade without a screen leaves the design template to a door that has one.
		$install_owed_answer = pg_install_owed_finish($install_streaming == true);

		$output_install_owed_apply = '';

		if ($install_owed_answer !== null) {

			foreach ($install_owed_answer['lines'] as $install_owed_line) {

				if ($automated_upgrade == false) {

					add_install_step($install_owed_line[0], $install_owed_line[1], $install_owed_line[2]);

				}

			}

			if ($install_owed_answer['design_key'] != '') {

				$output_install_owed_apply = '<div class="d-none" id="pg_design_apply" data-key="' . h($install_owed_answer['design_key']) . '"></div>';

			}

		}

		if ($automated_upgrade == false) {

			add_install_step(pg_install_end_title(lang('The upgrade is complete'), $upgrade_result['undone']), $software_version, $upgrade_result['undone'] ? 'warning' : 'ok');

		}

		// When the upgrade was streamed we answer with a short result, because the screen that
		// started it is still there and only needs the outcome.
		if ($install_streaming == true) {

			finish_install_stream(lang('The installation is complete'), $upgrade_result['undone']);

			print '
			<div id="pg_stream_result">
				' . str_replace(array('{from}', '{to}', '{count}'), array(h($database_version), h($software_version), h(pg_install_ui_versions_count($upgrade_applied_count, true))), pg_install_ui_upgrade_done($upgrade_result['undone'], $install_told_shown)) . '
				' . $output_install_owed_apply . '
			</div>
			<script>pg_install_stream_complete();</script>' . get_footer();

			$liveform->remove_form('install');

			exit();

		}

		// A signed-in administrator who came through software_update.php goes back to the control
		// panel.  A cron (php from the command line, or the URL with the key) gets a plain text
		// summary that reads well in a cron log.
		if ($automated_upgrade == true) {

			if (($automated_upgrade_via == 'session') && ($upgrade_result['undone'])) {

				print get_header() . pg_install_ui_page($software_version, pg_install_ui_upgraded($database_version, $software_version, $upgrade_result['undone'], $install_told_shown)) . get_footer();

			} else if ($automated_upgrade_via == 'session') {

				header('Location: ../welcome.php');

				print 'complete';

			} else {

				header('Content-Type: text/plain; charset=utf-8');

				print 'ok: ' . $database_version . ' -> ' . $software_version . ' (' . count($upgrade_result['applied']) . ' versions applied)' . "\n";

				foreach ($upgrade_result['undone'] as $install_undone_text) {

					print 'not finished, run the update again: ' . $install_undone_text . "\n";

				}

			}

			// else this is not being run from an automated upgrade, so display full confirmation HTML

		}
		else {

			print get_header() . pg_install_ui_page($software_version, pg_install_ui_upgraded($database_version, $software_version, $upgrade_result['undone'], $install_told_shown)) . get_footer();

			

		}

		$liveform->remove_form('install');

		// else if software should be installed, then install software
		
	}
	elseif (($liveform->get_field_value('install_type') == 'install') || ($liveform->get_field_value('install_type') == '')) {

		// if there are existing database contents in config.php file, then determine if there is an existing site and if we need to authenticate user
		if (defined('DB_HOST') == true) {

			db::$con = @mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE);

			init_mysql_charset();

			// Pin the session sql_mode instead of inheriting the server default, which differs
			// between MySQL 5.7, MySQL 8.0 and MariaDB. Pinegrap relies on non-strict writes,
			// so only NO_ENGINE_SUBSTITUTION is kept.
			mysqli_query(db::$con, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");

			// If the token does not exist in the session,
			// or the passed token does not match the token from the session,
			// then this might be a CSRF attack so log activity and exit with error.
			// We only care about the token for this area of the code (i.e. installs where it appears there is an existing site),
			// because it is the only dangerous area.  We don't want an attacker to be able to use CSRF
			// to overwrite an existing site without the admin's permission.  We don't add CSRF protection to other areas
			// of this script, because we need systems to be able to do fresh installs from a remote location (i.e. our trial system).
			// The command line has no browser to forge a request from, and it has already turned
			// away a database that holds a site.
			if (

			($install_cli == false) && (

			($_SESSION['software']['token'] == '') ||

			(

			($_POST['token'] != $_SESSION['software']['token']) && ($_GET['token'] != $_SESSION['software']['token'])))) {

				pg_install_log_activity(lang('access denied to submit installation form because visitor\'s session expired or because request might have come from an unauthorized location'), get_install_log_username());

				exit(lang('Sorry, we could not accept your request because it appears that your session expired.'));

			}

			// initialize variable
			$software_installed = false;

			// get all tables in database in order to determine if software is already installed
			$query = "SHOW TABLES";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			while ($row = mysqli_fetch_row($result)) {

				if (($row[0] == 'config') || ($row[0] == 'page') || ($row[0] == 'user')) {

					$software_installed = true;

					break;

				}

			}

			// A site already exists in this database, so this request has to come from an administrator.
			// The install screen only unlocks after an administrator authenticates, and we verify that
			// again here, because this is the request that replaces the site.
			if (($software_installed == true) && ($install_upgrade_continues == false) && (check_if_administrator_is_logged_in() == false) && (check_install_unlocked() == false)) {

				log_activity(lang('access denied to submit installation form because an administrator was not authenticated'), get_install_log_username());

				exit(lang('Please authenticate as an administrator of this site before you install or upgrade.'));

			}

		}


    	$liveform->validate_required_field('install_from_folder', lang('Install From Folder is required.'));
		
		$liveform->validate_required_field('default_software_language', lang('Default Language is required.'));
	
		$liveform->validate_required_field('db_host', lang('Database server is required.'));

		$liveform->validate_required_field('db_username', lang('Database Username is required.'));

		$liveform->validate_required_field('db_database', lang('Database Name is required.'));

		$liveform->validate_required_field('admin_username', lang('Username is required.'));

		$liveform->validate_required_field('admin_email_address', lang('E-mail Address is required.'));

		$liveform->validate_required_field('admin_confirm_email_address', lang('Confirm E-mail Address is required.'));

		$liveform->validate_required_field('admin_password', lang('Password is required.'));

		$liveform->validate_required_field('admin_confirm_password', lang('Confirm Password is required.'));

		if ($liveform->get_field_value('install_from_folder') != '') {
			$install_directory_path = $liveform->get_field_value('install_from_folder');
		}

		// The site's name, asked only with a starter site (a restored backup keeps its own). A
		// request without the field, such as an installation from the command line, keeps the
		// starter's names.
		if (get_starter_site_language($liveform->get_field_value('install_from_folder')) !== '') {

			$install_site_name_refusal = pg_install_site_name_refusal(isset($_POST['site_name']) ? $_POST['site_name'] : null, isset($_POST['site_name']));

			if ($install_site_name_refusal !== '') {

				$liveform->mark_error('site_name', h($install_site_name_refusal));

			}

		}

		// Only a starter site or a backup that the screen lists is installed: the name becomes a
		// path under data/backups, and a backup that cannot be installed (a folder without a
		// dump, an archive that cannot be read) stops here, before anything is touched.
		if (($liveform->get_field_value('install_from_folder') != '') && ((!is_string($install_directory_path)) || (get_starter_site_language($install_directory_path) == ''))) {

			$install_backup = get_site_backup($install_directory_path);

			if ($install_backup === null) {

				$liveform->mark_error('install_from_folder', lang('The backup could not be found in the backups folder.'));

			} elseif ($install_backup['installable'] == false) {

				$liveform->mark_error('install_from_folder', h($install_directory_path . ': ' . $install_backup['problem']));

			}

		}

		// A design template replaces the pages and page styles of a starter site, so it is only
		// taken with one, and only with the layouts of its widgets that the screen built.
		$install_design_template = '';

		$install_design_starters = array();

		$install_design_look = '';

		$install_design_palette = '';

		// "standard" is the classic sample site and "later" the starter's own pages too, the
		// design chosen later in the panel; neither is a template.
		if (!in_array((string) $liveform->get_field_value('design_template'), array('', 'standard', 'later'), true)) {

			// The templates are read the way the design step offered them: both starter sites
			// ship with the shop switched on, so a template made for the shop (Online Store,
			// Boutique, Bookshop) is found here too. Without this the step offered them and
			// the installation then stopped with "The template could not be found".
			if (!defined('ECOMMERCE')) {

				define('ECOMMERCE', true);

			}

			$install_design_template_row = pg_design_template($liveform->get_field_value('design_template'));

			if (get_starter_site_language($liveform->get_field_value('install_from_folder')) == '') {

				$liveform->mark_error('design_template', lang('A design template can only be installed with a starter site.'));

			} elseif (!$install_design_template_row) {

				$liveform->mark_error('design_template', lang('The template could not be found.'));

			} else {

				$install_design_starters = get_install_design_template_starters($install_design_template_row, $install_design_starters_json);

				if ($install_design_starters === false) {

					$liveform->mark_error('design_template', lang('The design template could not be prepared in this browser. Choose the standard installation, or try again in another browser.'));

				} else {

					$install_design_template = $install_design_template_row['id'];

					// Built-in looks and palettes only: a site's own are files it does not have yet.
					$install_design_looks = pg_design_looks();

					$install_design_palettes = pg_design_palettes();

					$install_design_look = isset($install_design_looks[$liveform->get_field_value('design_template_look')]) ? $liveform->get_field_value('design_template_look') : '';

					$install_design_palette = isset($install_design_palettes[$liveform->get_field_value('design_template_palette')]) ? $liveform->get_field_value('design_template_palette') : '';

				}

			}

		}


		// The language of the new site's content, '' for a backup. A new site with a design
		// template or "later" starts from the baseline, its words and region written in the
		// chosen language (pg_install_from_baseline()); the classic sample site loads the English
		// starter folder whatever the language; the command line without
		// PG_INSTALL_DESIGN loads the folder it posts.
		$install_new_site_language = get_starter_site_language($liveform->get_field_value('install_from_folder'));

		$install_baseline = pg_install_from_baseline($install_new_site_language, (string) $liveform->get_field_value('design_template'), is_file(pg_restore_dump_path(pg_restore_baseline_name())));

		if ($install_baseline == true) {

			$install_directory_path = pg_restore_baseline_name();

			$install_new_site_language = pg_install_seed_language((string) $liveform->get_field_value('default_software_language'));

		} elseif (($install_new_site_language !== '') && ((string) $liveform->get_field_value('design_template') === 'standard')) {

			$install_classic_folder = pg_install_classic_starter(array_column(get_available_starter_sites(), 'folder'));

			if ($install_classic_folder !== '') {

				$install_directory_path = $install_classic_folder;

				$install_new_site_language = get_starter_site_language($install_classic_folder);

			}

		}

		// The country a new site from the baseline starts in: one that is not in the list is
		// refused here, before anything is written. A backup and the classic sample site bring
		// their own, and a request without the field takes the language's home country.
		$install_country_refusal = pg_install_country_refusal(isset($_POST['install_country']) ? $_POST['install_country'] : null, $install_baseline);

		if ($install_country_refusal !== '') {

			$liveform->mark_error('install_country', h($install_country_refusal));

		}

		$install_country = (isset($_POST['install_country']) && is_string($_POST['install_country'])) ? $_POST['install_country'] : '';

		$install_timezone = (isset($_POST['install_timezone']) && is_string($_POST['install_timezone'])) ? $_POST['install_timezone'] : '';

		// if an error does not exist for the database fields
		if (($liveform->check_field_error('db_host') == false) && ($liveform->check_field_error('db_username') == false) && ($liveform->check_field_error('db_password') == false) && ($liveform->check_field_error('db_database') == false)) {
			
			db::$con = @mysqli_connect($liveform->get_field_value('db_host') , $liveform->get_field_value('db_username') , $liveform->get_field_value('db_password'));

			// if connection is made to database with login information that was supplied
			if (db::$con) {

				// if database cannot be selected
				if (@mysqli_select_db(db::$con, $liveform->get_field_value('db_database')) == false) {

					$liveform->mark_error('db_database', lang('A connection to the MySQL server was successful, however the database name that you entered could not be selected. Please correct the database name. If the database name is correct, then the user might not have correct permissions to access the database. MySQL error') . ': ' . h(mysqli_error(db::$con)));

					// else the database can be selected, so check to see if there is an existing site
					
				}
				else {

					init_mysql_charset();

					// Pin the session sql_mode instead of inheriting the server default, which differs
					// between MySQL 5.7, MySQL 8.0 and MariaDB. Pinegrap relies on non-strict writes,
					// so only NO_ENGINE_SUBSTITUTION is kept.
					mysqli_query(db::$con, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");

					// A server too old for the schema is refused here, while the database is untouched.
					$install_server_problem = install_server_problem();

					if ($install_server_problem != '') {

						$liveform->mark_error('db_host', h($install_server_problem));

					}

					// So is a user without the rights the installation needs.
					require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_grants.php');

					$install_grants_problem = pg_install_grants_refusal(install_check_grants($liveform->get_field_value('db_database'), pg_install_grants_needed()), $liveform->get_field_value('db_username'), $liveform->get_field_value('db_database'));

					if ($install_grants_problem != '') {

						$liveform->mark_error('db_username', h($install_grants_problem));

					}

					// initialize variable
					$software_installed = false;

					$install_live_tables = array();

					// get all tables in database in order to determine if software is already installed in new database
					$query = "SHOW TABLES";

					$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

					while ($row = mysqli_fetch_row($result)) {

						$install_live_tables[] = $row[0];

						if (($row[0] == 'config') || ($row[0] == 'page') || ($row[0] == 'user')) {

							$software_installed = true;

						}

					}

					// Tables of another program that the installation would replace.
					$install_replaced_tables = pg_install_replaced_tables($install_live_tables, get_tables());

					$_SESSION['software']['install']['reinstall_tables'] = $install_replaced_tables;

					// if software is already installed in new database (the installation's own site,
					// whose versions this request continues, is not one to confirm again)
					$install_own_site = ((install_cut_run_continues() == true) && (pg_restore_matches(pg_restore_state_read(), (string) $_POST['restore_id'], $install_directory_path, $liveform->get_field_value('db_database'), $liveform->get_field_value('db_host')) == true));

					if (($software_installed == true) && ($install_own_site == false)) {

						$_SESSION['software']['install']['reinstall'] = true;

						// if the reinstall check box did not appear on the form, then add notice
						if ($liveform->field_in_session('reinstall_software') == false) {

							$liveform->add_notice(lang('A site is already installed in the database that you entered. If you wish to reinstall please check to verify reinstallation.'));

							// else the reinstall check box appeared on the form, so require it
							
						}
						else {

							$liveform->validate_required_field('reinstall_software', lang('Please verify that you want to reinstall.'));

						}

						// else software is not already installed
						
					}
					elseif (count($install_replaced_tables) > 0) {

						$_SESSION['software']['install']['reinstall'] = true;

						if ($liveform->get_field_value('reinstall_software') != '1') {

							$liveform->mark_error('reinstall_software', h(pg_install_replaced_tables_text($install_replaced_tables)));

						}

					}
					else {

						$_SESSION['software']['install']['reinstall'] = false;

					}

				}

				// else a connection was not made to database
				
			}
			else {

				$liveform->mark_error('', lang('A connection to the MySQL server failed. Please correct the hostname, username, and/or password.  MySQL error') . ': ' . h(mysqli_connect_error()));

			}

		}
		
		// if there is not already an error for the admin password fields, check to see if admin password and confirm password do not match
		if (($liveform->check_field_error('admin_password') == false) && ($liveform->check_field_error('admin_confirm_password') == false)) {

			if ($liveform->get_field_value('admin_password') != $liveform->get_field_value('admin_confirm_password')) {

				$liveform->mark_error('admin_password', lang('The two administrator passwords you entered did not match.'));

				$liveform->mark_error('admin_confirm_password');

				$liveform->assign_field_value('admin_password', '');

				$liveform->assign_field_value('admin_confirm_password', '');

			}

		}

		// The administrator's password is asked by the strong password rule, which a
		// new site starts with (pg_install_secure_settings()).
		if (($liveform->check_field_error('admin_password') == false) && ($liveform->check_field_error('admin_confirm_password') == false)) {

			$admin_password_refusal = pg_install_admin_password_refusal($liveform->get_field_value('admin_password'));

			if ($admin_password_refusal !== '') {

				$liveform->mark_error('admin_password', $admin_password_refusal);

				$liveform->mark_error('admin_confirm_password');

				$liveform->assign_field_value('admin_password', '');

				$liveform->assign_field_value('admin_confirm_password', '');

			}

		}

		// A username or e-mail address the user table cannot hold, or an address that is not one.
		foreach (pg_install_admin_problems($liveform->get_field_value('admin_username'), $liveform->get_field_value('admin_email_address')) as $install_admin_field => $install_admin_problem) {

			if ($liveform->check_field_error($install_admin_field) == false) {

				$liveform->mark_error($install_admin_field, h($install_admin_problem));

			}

		}

		// if there is not already an error for the admin e-mail address fields, check to see if admin e-mail address and confirm e-mail adress do not match
		if (($liveform->check_field_error('admin_email_address') == false) && ($liveform->check_field_error('admin_confirm_email_address') == false)) {

			if ($liveform->get_field_value('admin_email_address') != $liveform->get_field_value('admin_confirm_email_address')) {

				$liveform->mark_error('admin_email_address', lang('The two administrator e-mail addresses you entered did not match.'));

				$liveform->mark_error('admin_confirm_email_address');

			}

		}

		// determine if config.php can be written to
		$handle = @fopen(CONFIG_FILE_PATH, 'a');

		// if config.php can be written to, close handle
		if ($handle == true) {

			fclose($handle);

			// else config.php cannot be written to, so mark error
			
		}
		else {

			$liveform->mark_error('config_access', lang(array('string'=>'The system could not write to the config.php file ({var:1}). Please configure the config.php file so it can be written to.  For Unix, set the permissions for the file to 777.  For Windows, give the anonymous web user rights to write to and delete the file.','vars'=> OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/data/config.php')) );

		}

		// create test file for writing in order to determine if files directory can be written to
		$handle = @fopen(FILE_DIRECTORY_PATH . '/test.txt', 'w');

		// if files directory can be written to, then delete test file
		if ($handle == true) {

			fclose($handle);

			unlink(FILE_DIRECTORY_PATH . '/test.txt');

			// else files directory cannot be written to, so mark error
			
		}
		else {

			$liveform->mark_error('files_access', lang(array('string'=>'The system could not write to the files directory ({var:1}). Please configure the files directory so it can be written to.  For Unix, set the permissions for the directory to 777.  For Windows, give the anonymous web user rights to write, delete, and "Delete subfolders and files".','vars'=> OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/data/files')));

		}

		// if there are errors or notices, then send user to previous screen
		if (($liveform->check_form_errors() == true) || ($liveform->check_form_notices() == true)) {

			return_to_form();

		}

		// The dump is loaded next to the site, a step at a time, and the loaded tables replace
		// the site's tables in one rename at the end (includes/fn/backup_restore.php).  A step
		// that is not the last one ends this request and the screen posts the same form again
		// with the id of the restore, which continues where the step stopped.
		$install_restore_id = '';

		if ((isset($_POST['restore_id'])) && (is_string($_POST['restore_id'])) && (preg_match('/^[a-f0-9]{16}$/', $_POST['restore_id']) == 1)) {

			$install_restore_id = $_POST['restore_id'];

		}

		$install_restore = pg_restore_state_read();

		$install_restore_continues = pg_restore_matches($install_restore, $install_restore_id, $install_directory_path, $liveform->get_field_value('db_database'), $liveform->get_field_value('db_host'));

		// The id this installation goes by is fixed before anything is sent, and the session is
		// written with it right away: a request the server kills never writes its session at
		// the end, and the screen's next post only gets past the lock of the site this request
		// may put in place with the id in the session (pg_restore_upgrade_continues()).
		$install_restore_new_id = ($install_restore_continues == true) ? (string) $install_restore['id'] : bin2hex(random_bytes(8));

		if ($install_cli == false) {

			$_SESSION['software']['install']['continue_id'] = $install_restore_new_id;

			session_write_close();

			@pg_session_install_open();

		}

		// the screen reads the id from the progress file, so it can post again after a cut
		$install_progress_restore_id = $install_restore_new_id;

		// from here on the page is sent to the browser step by step
		start_install_stream();

		// One restore per database at a time: a second window would drop the tables the first
		// one is loading.  The lock goes with the connection when the request ends.  A request
		// that continues the installation waits for it: the request before it, cut off for the
		// browser by the web server, may still be at work, since PHP goes on with it.
		$install_restore_lock_step = pg_restore_continuation_step($install_restore_continues, pg_restore_lock($liveform->get_field_value('db_database'), ($install_restore_continues == true) ? pg_restore_continuation_wait() : 0), true);

		// Still at work: the steps written so far stay on the screen, which posts once more.
		if ($install_restore_lock_step === 'again') {

			$install_log = (isset($install_restore['log'])) ? (array) $install_restore['log'] : array();

			$install_expected_steps = (isset($install_restore['expected'])) ? (int) $install_restore['expected'] : $install_expected_steps;

			write_install_progress_file(false);

			print '
			<div id="pg_stream_continue" data-restore-id="' . h($install_restore['id']) . '"></div>
			<script>pg_install_stream_continue(' . json_encode($install_restore['id']) . ');</script>' . get_footer();

			exit();

		}

		if ($install_restore_lock_step === 'busy') {

			$liveform->mark_error('', lang('Another window is restoring a backup into this database right now. Wait for it to finish, then try again.'));

			return_to_form();

		}

		// What the state says now, under the lock: the request before this one may have moved
		// it on while this one waited, or ended the installation and forgotten it.
		if ($install_restore_continues == true) {

			$install_restore = pg_restore_state_read();

			$install_restore_lock_step = pg_restore_continuation_step(true, true, pg_restore_matches($install_restore, $install_restore_id, $install_directory_path, $liveform->get_field_value('db_database'), $liveform->get_field_value('db_host')));

		}

		// Never a new installation over the one the request before ended: the screen says so and
		// leads to the control panel, or to the installation screen when it stopped.
		if ($install_restore_lock_step === 'ended') {

			write_install_progress_file(true);

			unset($_SESSION['software']['install']['continue_id']);

			print '
			<div id="pg_stream_result">
				' . pg_install_ui_fault(
					lang('The request before this one ended the installation while this one waited.'),
					'<div class="small mt-1">' . h(lang('If it finished, the site is in place and you can sign in to the control panel. If it stopped, open the installation screen again to see where it stands.')) . '</div>',
					'<a class="pg-button pg-button-fill" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/"><i class="bi bi-arrow-right" aria-hidden="true"></i>' . h(lang('Control Panel')) . '</a>'
						. '<a class="pg-button pg-button-quiet" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Installation')) . '</a>'
				) . '
			</div>
			<script>pg_install_stream_complete();</script>' . get_footer();

			exit();

		}

		if ($install_restore_continues == true) {

			// the steps of the earlier requests stay on the screen and keep their numbers
			$install_log = (isset($install_restore['log'])) ? (array) $install_restore['log'] : array();

			$install_started_at = microtime(true) - ((isset($install_restore['elapsed'])) ? (float) $install_restore['elapsed'] : 0);

			$install_expected_steps = (isset($install_restore['expected'])) ? (int) $install_restore['expected'] : $install_expected_steps;

			write_install_progress_file(false);

			// A long restore must not run out of the unlock it started with.
			if (check_install_unlocked() == true) {

				set_install_unlocked();

			}

		}
		else {

			add_install_step(lang('Connected to the database'), $liveform->get_field_value('db_database') . '@' . $liveform->get_field_value('db_host'));

			// Get the MySQL version so we know whether to use utf8mb4 or utf8.
			$mysql_version = preg_replace('#[^0-9\.]#', '', mysqli_get_server_info(db::$con));

			if (version_compare($mysql_version, '5.5.3', '>=') == true) {

				$character_set = 'utf8mb4';

			}
			else {

				$character_set = 'utf8';

			}

			// Update the charset for the db so that when future tables are created,
			// they will have the correct charset. A server that refuses it says why: db() would
			// end the request without an answer for the screen.
			$install_database_quoted = '`' . str_replace('`', '``', $liveform->get_field_value('db_database')) . '`';

			if (!db_q(

			"ALTER DATABASE " . $install_database_quoted . "

				CHARACTER SET = " . $character_set . "

				COLLATE = " . $character_set . "_unicode_ci")) {

				$liveform->mark_error('db_database', h(lang('The database could not be prepared for the installation. MySQL error') . ': ' . mysqli_error(db::$con)));

				return_to_form();

			}

			add_install_step(lang('Set the character set'), $character_set . '_unicode_ci');

			$install_restore = pg_restore_begin($install_directory_path, $liveform->get_field_value('db_database'), $liveform->get_field_value('db_host'), $install_restore_new_id, ($software_installed == false));

			if ($install_restore['dropped'] > 0) {

				add_install_step(lang('Removed the tables of an unfinished restore'), lang(array('string' => '{var:1} tables', 'vars' => $install_restore['dropped'])));

			}

		}

		// The problem report's answer, kept beside the run: the screen opened again after a
		// stop asks with it. A backup keeps its own setting and has none.
		$install_problem_report = ($install_new_site_language !== '')
			? pg_install_problem_report_answer((string) $liveform->get_field_value('problem_report_question'), (string) $liveform->get_field_value('problem_report_on'), (string) $liveform->get_field_value('problem_report_identity'), pg_problem_report_allowed())
			: array();

		if (count($install_problem_report) > 0) {

			$install_restore = array_merge($install_restore, $install_problem_report);

			pg_restore_state_write($install_restore);

		}

		// Remembers the screen's steps with the restore, so the next request shows them too.
		$install_restore_save = function () use (&$install_restore) {

			global $install_log, $install_started_at, $install_expected_steps;

			$install_restore['log'] = $install_log;

			$install_restore['elapsed'] = microtime(true) - $install_started_at;

			$install_restore['expected'] = $install_expected_steps;

			pg_restore_state_write($install_restore);

		};

		// The log table belongs to the site that is still in place, so a failure is recorded there.
		// A new installation has none yet, and the form has to come back with the reason anyway.
		$install_restore_failed = function ($message, $statement, $extracting = false) use (&$install_restore, $liveform) {

			pg_restore_discard();

			pg_install_log_activity(lang(array('string' => 'The backup {var:1} could not be restored: {var:2} The site was not changed.', 'vars' => array($install_restore['folder'], $message))), get_install_log_username());

			$output_reason = h($message) . (($statement != '') ? ' — <code class="text-break">' . h($statement) . '</code>' : '') . '<br>';

			if ($extracting == true) {

				$liveform->mark_error('', lang('The archive could not be extracted') . ': ' . $output_reason . lang('The site was not changed: nothing was loaded from the archive, and what was extracted has been removed.'));

				return_to_form();

			}

			if ($install_restore['phase'] == 'copy') {

				$liveform->mark_error('', lang('The files of the backup could not be copied') . ': ' . $output_reason . lang('The site was not changed: nothing was loaded, and what was copied has been removed.'));

				return_to_form();

			}

			// A full disk also keeps the database server from dropping what was loaded.
			$install_restore_left = count(pg_restore_tables(pg_restore_prefix_new()));

			$output_removed = ($install_restore_left > 0)
				? lang(array('string' => 'The site was not changed, but {var:1} tables that were loaded next to it could not be removed and still take room. The next restore removes them first.', 'vars' => $install_restore_left))
				: lang('The site was not changed: the backup was loaded next to it, and the part that was loaded has been removed.');

			if (pg_restore_disk_error($message) == true) {

				$liveform->mark_error('', lang('The database server could not write, most likely because its disk is full. Make room on it, then try again. MySQL error') . ': ' . $output_reason . $output_removed);

			// The restore's own words; only the server's come with the statement they are about.
			} else if ($statement == '') {

				$liveform->mark_error('', $output_reason . $output_removed);

			} else {

				$liveform->mark_error('', lang('There was an error while the database was being initialized. Please contact the software provider and include the error that appears next. MySQL error') . ': ' . $output_reason . $output_removed);

			}

			return_to_form();

		};

		// The tables of an earlier restore are still there, so the dump would only meet them.
		if (($install_restore_continues == false) && ($install_restore['drop_error'] != '')) {

			$install_restore_failed($install_restore['drop_error'], '');

		}

		// Ends this request and lets the screen post the next step of the restore.
		$install_restore_continue = function () use (&$install_restore) {

			print '
			<div id="pg_stream_continue" data-restore-id="' . h($install_restore['id']) . '"></div>
			<script>pg_install_stream_continue(' . json_encode($install_restore['id']) . ');</script>' . get_footer();

			exit();

		};

		// The site is in place and config.php written: an earlier request ran out of time
		// between two versions. What it set up is not done again; the versions go on from
		// config.version, and what the last steps need comes from the state.
		if (($install_restore_continues == true) && ($install_restore['phase'] === 'upgrade')) {

			$user_id = (int) $install_restore['site']['user_id'];

			$install_admin_created = !empty($install_restore['site']['admin_created']);

			$install_admin_message = (string) $install_restore['site']['admin_message'];

			$install_versions_continue = true;

			goto install_versions;

		}

		// An archive is extracted first, in steps of its own; the dump is loaded from the next
		// request on.
		if ($install_restore['phase'] == 'extract') {

			$install_restore_beat = function ($state) {

				global $install_progress_running;

				$install_progress_running = lang(array('string' => 'Extracting the archive: {var:1}', 'vars' => pg_restore_progress_text($state)));

				write_install_progress_file(false);

			};

			$install_restore_result = pg_restore_extract_step($install_restore, $install_restore_beat);

			$install_progress_running = '';

			if ($install_restore_result['recovered'] == true) {

				add_install_step(lang('The server stopped the previous step, so the archive is extracted again from the last point it recorded'), lang(array('string' => '{var:1} seconds per step', 'vars' => $install_restore['step_seconds'])), 'warning');

			}

			if ($install_restore_result['status'] == 'error') {

				$install_restore_failed($install_restore_result['error'], $install_restore_result['statement'], true);

			}

			$install_expected_steps++;

			if ($install_restore_result['status'] == 'more') {

				add_install_step(lang('Extracting the archive'), pg_restore_progress_text($install_restore));

			} else {

				add_install_step(lang('Extracted the archive'), $install_directory_path . ' · ' . lang(array('string' => '{var:1} files', 'vars' => $install_restore['extracted'])) . ' · ' . convert_bytes_to_string((float) $install_restore['size'], 1) . ' sql.sql');

			}

			$install_restore_save();

			$install_restore_continue();

		}

		// The files and the design templates of a backup, and where they go.
		$install_restore_folders = array(
			'files'   => array(FILE_DIRECTORY_PATH, lang('Copied the files of the site'), lang('The backup has no files folder, so the files of the site were kept')),
			'layouts' => array(LAYOUT_DIRECTORY_PATH, lang('Copied the design templates'), lang('The backup has no layouts folder, so the design templates of the site were kept')),
		);

		// The baseline brings no files and no design templates: a template brings its own
		// pictures, and a site chosen "later" starts empty.
		if ($install_baseline == true) {

			$install_restore_folders = array();

		}

		$install_restore_targets = array_map(function ($info) { return $info[0]; }, $install_restore_folders);

		// The files of the backup are brought beside the site's before anything is loaded, so a
		// full disk stops the restore while the site is still its own.
		if ($install_restore['phase'] == 'copy') {

			$install_restore_copy_started = microtime(true);

			$install_restore_beat = function ($state) {

				global $install_progress_running;

				$install_progress_running = lang(array('string' => 'Copying the files of the backup: {var:1}', 'vars' => pg_restore_progress_text($state)));

				write_install_progress_file(false);

			};

			$install_restore_result = pg_restore_copy_step($install_restore, $install_restore_targets, $install_restore_beat);

			// The command line has no request to end, so it copies on here.
			while (($install_cli == true) && ($install_restore_result['status'] == 'more')) {

				$install_restore_result = pg_restore_copy_step($install_restore, $install_restore_targets, $install_restore_beat);

			}

			$install_progress_running = '';

			if ($install_restore_result['status'] == 'error') {

				$install_restore_failed($install_restore_result['error'], $install_restore_result['statement']);

			}

			$install_expected_steps++;

			if ($install_restore_result['status'] == 'more') {

				add_install_step(lang('Copying the files of the backup'), pg_restore_progress_text($install_restore));

			} else {

				if (empty($install_restore['fresh'])) {

					add_install_step(lang('Copied the files of the backup next to the site'), lang(array('string' => '{var:1} files', 'vars' => array_sum($install_restore['staged']))));

				}

			}

			$install_restore_save();

			// The dump has a step's seconds of its own: a copy that took long ends its request.
			if (($install_cli == false) && (($install_restore_result['status'] == 'more') || ((microtime(true) - $install_restore_copy_started) > 5))) {

				$install_restore_continue();

			}

		}

		if ($install_restore['phase'] == 'load') {

			$install_restore_beat = function ($state) {

				global $install_progress_running;

				$install_progress_running = lang(array('string' => 'Loading the database: {var:1}', 'vars' => pg_restore_progress_text($state)));

				write_install_progress_file(false);

			};

			$install_restore_result = pg_restore_step($install_restore, $install_restore_beat);

			// The screen loads for a step's seconds and then sends the next request. The command
			// line has no request to end, so it loads the next step here, until the dump is in or a
			// statement fails.
			while (($install_cli == true) && ($install_restore_result['status'] == 'more')) {

				add_install_step(lang('Loading the database'), pg_restore_progress_text($install_restore));

				$install_restore_result = pg_restore_step($install_restore, $install_restore_beat);

			}

			$install_progress_running = '';

			if ($install_restore_result['recovered'] !== null) {

				add_install_step(lang('The server stopped the previous step, so the table it was loading is loaded again from its start'), $install_restore_result['recovered'] . ' · ' . lang(array('string' => '{var:1} seconds per step', 'vars' => $install_restore['step_seconds'])), 'warning');

			}

			if ($install_restore_result['status'] == 'error') {

				$install_restore_failed($install_restore_result['error'], $install_restore_result['statement']);

			}

			if ($install_restore_result['status'] == 'more') {

				// one line per step, and the bar keeps its room for the steps that come after
				$install_expected_steps++;

				add_install_step(lang('Loading the database'), pg_restore_progress_text($install_restore));

				$install_restore_save();

				$install_restore_continue();

			}

			add_install_step(lang('Loaded the content of the database'), (($install_baseline == true) ? 'baseline.sql' : $install_directory_path . '/sql.sql') . ' · ' . lang(array('string' => '{var:1} tables', 'vars' => count($install_restore['tables']))) . ' · ' . convert_bytes_to_string((float) $install_restore['size'], 1));

			$install_restore_save();

		}

		// A backup of a newer version is refused while the site is still its own: the older
		// code cannot run on the newer tables, and the screen would then find a database
		// version that is not in this package. Only before the swap; a swapped restore that
		// is finished again has put its tables in place already.
		if ($install_restore['phase'] == 'loaded') {

			$install_restore_version = pg_restore_loaded_version();

			if (pg_restore_version_newer($install_restore_version, $software_version) == true) {

				pg_restore_discard();

				$install_restore_refusal = lang(array('string' => 'The backup {var:1} was taken with version {var:2}, newer than this software ({var:3}). Update the software to {var:2} or later first, then restore the backup.', 'vars' => array($install_restore['folder'], $install_restore_version, $software_version)));

				pg_install_log_activity(lang(array('string' => 'The backup {var:1} could not be restored: {var:2} The site was not changed.', 'vars' => array($install_restore['folder'], $install_restore_refusal))), get_install_log_username());

				$liveform->mark_error('', h($install_restore_refusal) . '<br>' . lang('The site was not changed: the backup was loaded next to it, and the part that was loaded has been removed.'));

				return_to_form();

			}

		}

		// The key the backup's stored values need, while the loaded tables still wait beside the
		// site; again when only config.php is missing, as that request brings the key anew.
		$install_site_key = '';

		if (($install_new_site_language === '') && (in_array($install_restore['phase'], array('loaded', 'swapped'), true))) {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_key_check.php');

			$install_site_key = pg_site_key_posted($install_site_key_post, pg_encryption_key_own());

			$install_site_key_prefix = ($install_restore['phase'] === 'loaded') ? pg_restore_prefix_new() : '';

			$install_site_key_verdict = pg_site_key_of_tables($install_site_key_prefix, pg_restore_tables($install_site_key_prefix), ($install_site_key !== '') ? $install_site_key : pg_encryption_key_own());

			$install_site_key_refusal = pg_site_key_refusal($install_site_key, $install_site_key_verdict);

			if ($install_site_key_refusal !== '') {

				$install_restore_save();

				$liveform->mark_error('backup_site_key', h($install_site_key_refusal) . (($install_restore['phase'] === 'loaded') ? '<br>' . lang('The site was not changed. The loaded backup waits beside it, so trying again goes on from here.') : ''));

				return_to_form();

			}

			// A server without a key of its own is not the one the backup was taken on; kept, as a
			// later request finds the key written.
			$install_restore['new_server'] = !empty($install_restore['new_server']) || (pg_encryption_key_own() === '');

			$install_restore['key_missing'] = pg_site_key_missing($install_site_key, pg_encryption_key_own(), $install_site_key_verdict);

			if (($install_site_key !== '') && ($install_site_key_verdict === 'unknown') && ($install_restore['phase'] === 'loaded')) {

				add_install_step(lang('The encryption key could not be checked'), lang('The backup was taken by a version that wrote nothing to check a key with. The key you gave is used; sign in and look whether the stored passwords and keys can be read.'), 'warning');

			}

		}

		// A request cut after the rename left the rest to this one: the tables of an earlier
		// site go first, then the site is set up as it was going to be.
		$install_swapped_before = ($install_restore['phase'] === 'swapped');

		$install_new_site_continues = ($install_restore_continues == true) && ($install_new_site_language !== '');

		if (($install_new_site_continues == true) && ($install_swapped_before == true)) {

			pg_install_cut_drop_leftovers($install_restore, get_tables());

		}

		// A backup that may lack its end: what it does not bring is shown first, and only an
		// answer goes on. The loaded tables wait beside the site until then.
		$install_restore_report = pg_restore_report($install_restore, get_tables(), isset($_POST['restore_accept']) ? $_POST['restore_accept'] : '', FILE_DIRECTORY_PATH, LAYOUT_DIRECTORY_PATH);

		if ($install_restore_report !== null) {

			$install_restore_save();

			print '
			<div id="pg_stream_result">' . pg_install_ui_restore_question($install_restore_report, $install_restore['id']) . '</div>
			<script>pg_install_stream_complete();</script>' . get_footer();

			exit();

		}

		if (($install_restore['phase'] == 'loaded') && (empty($install_restore['dump_whole'])) && ($install_baseline == false)) {

			add_install_step(lang('The end of the backup\'s database file could not be checked'), lang('Look through the restored site for missing content.'), 'warning');

		} else if (($install_restore['phase'] == 'loaded') && (empty($install_restore['dump_announced'])) && (pg_install_writes_new_site_state($install_new_site_language) == false)) {

			add_install_step(lang('The backup was taken by a version that did not write how many tables it holds'), lang(array('string' => '{var:1} tables', 'vars' => count($install_restore['tables']))) . (pg_restore_may_lack_emoji(pg_restore_loaded_version()) ? ' · ' . lang('Emoji in its texts may have been lost: a backup of version 2026.4.10 or older may hold a question mark in their place.') : ''), 'warning');

		}

		pg_restore_fill_missing($install_restore, get_tables());

		$install_restore_swap = pg_restore_swap($install_restore, get_tables());

		if ($install_restore_swap['ok'] == false) {

			// Nothing was renamed, so the site is still the old one and the loaded tables stay
			// where they are: trying again only repeats the rename.
			if ($install_restore_swap['retry'] == true) {

				$install_restore_save();

				$liveform->mark_error('', ((pg_restore_disk_error($install_restore_swap['error']) == true) ? lang('The database server could not write, most likely because its disk is full. Make room on it, then try again. MySQL error') . ': ' : '') . h($install_restore_swap['error']) . '<br>' . lang('The site was not changed. The loaded backup is kept, so trying again only puts it in place.'));

				return_to_form();

			}

			$install_restore_failed($install_restore_swap['error'], '');

		}

		// The files follow the tables at once, before anything else is written: the site answers
		// 503 from the swap until they are in place. A request that was cut after a folder was
		// placed does not place it again.
		$install_placed_steps = array();

		require_once(dirname(__FILE__) . '/../includes/fn/backup_file_list.php');

		foreach (($install_restore['phase'] == 'swapped') ? $install_restore_folders : array() as $install_restore_folder => $install_restore_folder_info) {

			if (!empty($install_restore['placed'][$install_restore_folder])) {

				continue;

			}

			if (!isset($install_restore['staged'][$install_restore_folder])) {

				$install_placed_steps[] = array($install_restore_folder_info[2], '', 'warning');

			} else {

				$install_placed = pg_restore_place_folder(pg_restore_content_path($install_restore) . '/' . $install_restore_folder, pg_restore_stage_path($install_restore['id'], $install_restore_folder, $install_restore_folder_info[0]), $install_restore_folder_info[0], pg_backup_file_list_kept(isset($install_restore['damage']) ? $install_restore['damage'] : null, $install_restore_folder));

				// Counted against the backup: what is missing is never called complete.
				if (($install_placed['error'] != '') || ($install_placed['failed']) || ($install_placed['copied'] < $install_restore['staged'][$install_restore_folder])) {

					$install_restore_save();

					$liveform->mark_error('', h(lang(array('string' => 'The restore is not finished: the tables of the backup are in place, but {var:1} of the {var:2} files of its {var:3} folder are not.', 'vars' => array(max(1, count($install_placed['failed']), $install_restore['staged'][$install_restore_folder] - $install_placed['copied']), $install_restore['staged'][$install_restore_folder], $install_restore_folder)))
						. ' ' . (($install_placed['error'] != '') ? $install_placed['error'] : implode(', ', array_slice($install_placed['failed'], 0, 3)) . ((count($install_placed['failed']) > 3) ? ', ...' : '')))
						. '<br>' . h(lang('Until they are, visitors are told that the site is temporarily unavailable. Check that the disk is not full and that the web server can write to the folder, then try again: the restore goes on from here.')));

					return_to_form();

				}

				$install_placed_steps[] = array($install_restore_folder_info[1], lang(array('string' => '{var:1} files', 'vars' => $install_restore['staged'][$install_restore_folder])), 'ok');

			}

			$install_restore['placed'][$install_restore_folder] = true;

			$install_restore_save();

		}

		// The tables are counted in the database itself. Nothing below may call the restore
		// complete, and the site does not open, before both counts are right.
		$install_restore_short = pg_restore_count_error($install_restore, pg_restore_tables(''));

		if ($install_restore_short !== '') {

			$install_restore_save();

			log_activity($install_restore_short, get_install_log_username());

			$liveform->mark_error('', h($install_restore_short));

			return_to_form();

		}

		// Both are in: the site opens, and the old side goes.
		pg_restore_release_site();

		pg_restore_drop_old_files($install_restore['id'], $install_restore_targets);

		$install_old_removed = pg_restore_drop_prefixed(array(pg_restore_prefix_old()));

		// listed already when the request before this one recorded it
		if (($install_swapped_before == false) || ($install_new_site_continues == false)) {

			add_install_step(lang('Put the loaded tables in place of the old ones'), lang(array('string' => '{var:1} tables', 'vars' => $install_restore_swap['tables'])) . ' · ' . lang(array('string' => '{var:1} old tables removed', 'vars' => $install_old_removed)));

		}

		foreach ($install_placed_steps as $install_placed_step) {

			add_install_step($install_placed_step[0], $install_placed_step[1], $install_placed_step[2]);

		}

		// The files that did not come whole, by name, also in the site's own log; once, as the
		// next request comes by here again.
		foreach (pg_backup_file_list_lines(isset($install_restore['damage']) ? $install_restore['damage'] : null, true) as $install_damage_line) {

			add_install_step($install_damage_line[0], pg_backup_file_list_names($install_damage_line[1], 200), 'warning');

			// For the result, which a later request may write.
			$install_restore['damage_told'][] = array($install_damage_line[0], pg_backup_file_list_names($install_damage_line[1], 20));

			log_activity($install_damage_line[0] . (($install_damage_line[1]) ? ': ' . pg_backup_file_list_names($install_damage_line[1], 200) : ''), get_install_log_username());

		}

		$install_restore['damage'] = null;

		$install_restore_save();

		// The tables are now the backup's (or the starter site's). What
		// pg_schema_has() remembered in data/temp was about the replaced ones,
		// and a backup of the same version runs no upgrade that would clear it;
		// the sign-in path reads those answers before it names a column.
		if (function_exists('pg_schema_cache_clear')) {
			pg_schema_cache_clear();
		}

		// The table sweep and the System Status checks cached for up to ten minutes are the
		// replaced site's too, in its language: the new site's dashboard would show them.
		if (function_exists('pg_db_forget_health_caches')) {
			pg_db_forget_health_caches();
		}

		// The loaded tables are brought to utf8mb4: an old dump is utf8 or latin1. A column
		// that is ASCII or utf8mb4_bin on an upgraded site is kept so, or made so again
		// (includes/fn/exact_columns.php), and a table that is right already is left alone:
		// a copy of a large table takes longer than a request may run.
		if (version_compare(preg_replace('#[^0-9\.]#', '', mysqli_get_server_info(db::$con)), '5.5.3', '>=') == true) {

			pg_exact_columns_convert(get_tables());

		}

		// Check database if software_language column exists.
		$query ="SHOW COLUMNS FROM config LIKE 'software_language'";
		$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));
		// if software_language exist in config we can update it
    	if (mysqli_num_rows($result) != 0) {
			// Update config settings.
			$result = db_q("UPDATE config SET software_language = ?", array((string) $liveform->get_field_value('default_software_language'))) or exit(mysqli_error(db::$con));
		}else{
			//else software_language not exist, we add column to config
			db("ALTER TABLE config ADD software_language ENUM('" . implode("','", pg_software_language_codes()) . "') NOT NULL DEFAULT 'en'");
			// Update config settings.
			$result = db_q("UPDATE config SET software_language = ?", array((string) $liveform->get_field_value('default_software_language'))) or exit(mysqli_error(db::$con));
		}

		// The address a restored backup was taken on, read before it is replaced.
		$install_old_address = db_q("SELECT hostname, path FROM config");
		$install_old_address = $install_old_address ? mysqli_fetch_assoc($install_old_address) : null;

		// Whether the site is at another address than its backup's.
		$install_address_moved = (pg_install_writes_new_site_state($install_new_site_language) == false)
			&& is_array($install_old_address)
			&& pg_address_move_moved($install_old_address['hostname'], (string) $_SERVER['HTTP_HOST'], $install_old_address['path'], (string) PATH);

		// A backup of a Secure Mode site on a new server opened over http, as before the domain or
		// its certificate is there: the site starts on http, else its panel leads to an https
		// address nobody answers. The command line has no request to judge by.
		$install_plain = ($install_cli == false)
			&& (pg_install_writes_new_site_state($install_new_site_language) == false)
			&& pg_install_restore_plain(
				check_if_request_is_secure() || (pg_forwarded_https($_SERVER) && pg_https_peer_trusted((string) (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''), (string) db_value("SELECT waf_trusted_proxies FROM config"))),
				$install_address_moved,
				!empty($install_restore['new_server'])
			);

		$install_restore['secure_mode_off'] = !empty($install_restore['secure_mode_off']) || ($install_plain && (db_value("SELECT url_scheme FROM config") === 'https://'));

		// The site's host name and path. The starter dump carries the path it was
		// made on (/dev/); init.php corrects it on the first web request, but a job
		// run from the command line reads PATH from this column, so an installation
		// from the command line linked its e-mails to /dev/ until the site was opened. The
		// baseline leaves the scheme empty, and every redirect then lost its "http://".
		// The command line may name the scheme (PG_INSTALL_SCHEME).
		$install_scheme = (($install_cli == true) && ($install_cli_settings['scheme'] !== '')) ? $install_cli_settings['scheme'] : db_value("SELECT url_scheme FROM config");

		$result = db_q("UPDATE config SET url_scheme = ?, hostname = ?, path = ?", array(pg_install_url_scheme($install_scheme, $install_plain), (string) $_SERVER['HTTP_HOST'], (string) PATH)) or exit(mysqli_error(db::$con));

		// A backup restored on another address: its campaigns waiting to be sent hold the
		// address they were made on in their stored links.
		if ($install_address_moved == true) {

			pg_address_move_campaigns($install_old_address['hostname'], $install_old_address['path'], db_value("SELECT url_scheme FROM config") . $_SERVER['HTTP_HOST'], (string) PATH);

			pg_address_move_notes($install_old_address['hostname'], $install_old_address['path'], db_value("SELECT url_scheme FROM config") . $_SERVER['HTTP_HOST'], (string) PATH);

			// What is kept outside the site stays the old address's until an administrator
			// says that the site itself moved. A backup without the table for it is noted
			// again by the last steps ('old_address').
			pg_outside_moved($install_old_address['hostname'], $install_old_address['path'], (string) $_SERVER['HTTP_HOST'], (string) PATH);

		}

		
		// if a settings e-mail address was passed, then use it
		if ($liveform->get_field_value('settings_email_address') != '') {

			$settings_email_address = $liveform->get_field_value('settings_email_address');

			// else a settings e-mail address was not passed, so use admin e-mail address
			
		}
		else {

			$settings_email_address = $liveform->get_field_value('admin_email_address');

		}

		// set e-mail address in various places
		

		// A new site's placeholder addresses become the settings address. A restored backup
		// keeps its own: its forms, products and campaigns still mail the people they named.
		if (pg_install_writes_new_site_state($install_new_site_language) == true) {

			// The baseline leaves the site's addresses blank: they are written here.
			if ($install_baseline == true) {

				db_q("UPDATE config SET email_address = ?, ecommerce_email_address = ?, affiliate_email_address = ?", array((string) $settings_email_address, (string) $settings_email_address, (string) $settings_email_address)) or exit(mysqli_error(db::$con));

			}

			$result = db_q("UPDATE config SET email_address = ? WHERE email_address != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			$result = db_q("UPDATE config SET registration_email_address = ? WHERE registration_email_address != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			$result = db_q("UPDATE config SET membership_email_address = ? WHERE membership_email_address != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			$result = db_q("UPDATE config SET ecommerce_email_address = ? WHERE ecommerce_email_address != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			$result = db_q("UPDATE config SET affiliate_email_address = ? WHERE affiliate_email_address != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			$result = db_q("UPDATE custom_form_pages SET submitter_email_from_email_address = ? WHERE submitter_email_from_email_address != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			$result = db_q("UPDATE custom_form_pages SET administrator_email_to_email_address = ? WHERE administrator_email_to_email_address != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			$result = db_q("UPDATE custom_form_pages SET administrator_email_bcc_email_address = ? WHERE administrator_email_bcc_email_address != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			$result = db_q("UPDATE page SET comments_administrator_email_to_email_address = ? WHERE comments_administrator_email_to_email_address != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			$result = db_q("UPDATE products SET email_bcc = ? WHERE email_bcc != ''", array((string) $settings_email_address)) or exit(mysqli_error(db::$con));

			db("UPDATE email_campaign_profiles SET from_email_address = '" . escape($settings_email_address) . "' WHERE from_email_address != ''");

			db("UPDATE email_campaign_profiles SET reply_email_address = '" . escape($settings_email_address) . "' WHERE reply_email_address != ''");

			db("UPDATE email_campaign_profiles SET bcc_email_address = '" . escape($settings_email_address) . "' WHERE bcc_email_address != ''");

		}

		// A backup keeps its own users.  When it already has the user the form names (the same
		// e-mail address first, otherwise the same username), no second row is added: sign-in
		// reads the first row it finds, so the new one could never be signed into.  That user
		// stays as the backup has it, becomes an administrator if it is not one, and gets the
		// password from the form, so the person who restores can sign in with what they typed.
		$install_admin = db_item(
			"SELECT user_id, user_username, user_email, user_role
			FROM user
			WHERE
				(" . pg_email_address_sql('user_email', $liveform->get_field_value('admin_email_address')) . ")
				OR (" . pg_email_address_sql('user_username', $liveform->get_field_value('admin_username')) . ")
			ORDER BY (" . pg_email_address_sql('user_email', $liveform->get_field_value('admin_email_address')) . ") DESC, user_id
			LIMIT 1");

		$install_admin_message = '';

		// Whether the installer created the administrator (a restored backup may already have it):
		// only that administrator starts on the new dashboard and is signed in by the last screen.
		$install_admin_created = false;

		// A new site has no users of its own: the one found is the administrator the request before
		// this one added before it was cut.
		$install_admin_added_before = ($install_new_site_continues == true) && (is_array($install_admin)) && (isset($install_admin['user_id']));

		if ((is_array($install_admin)) && (isset($install_admin['user_id'])) && ($install_admin_added_before == false)) {

			$user_id = (int) $install_admin['user_id'];

			// The legacy MD5 is what the row below is written with too; the end of the installation
			// stores the modern hash once the upgrades have added its column.
			$install_admin_algo = '';

			$result = mysqli_query(db::$con, "SHOW COLUMNS FROM user LIKE 'user_password_algo'") or exit(mysqli_error(db::$con));

			if (mysqli_num_rows($result) != 0) {

				$install_admin_algo = ", user_password_algo = 0";

			}

			db(
				"UPDATE user
				SET
					user_password = '" . md5($liveform->get_field_value('admin_password')) . "'" . $install_admin_algo . ",
					user_role = '0'
				WHERE user_id = '" . $user_id . "'");

			$install_admin_message = lang(array('string' => 'The backup already has the user {var:1} ({var:2}), so no administrator was added: that user is an administrator and signs in with the password you entered.', 'vars' => array($install_admin['user_username'], $install_admin['user_email'])));

			add_install_step($install_admin_message, '', 'warning');

		} else {

			// Add the administrator. No home page: the first sign-in opens the dashboard, not a
			// page of the site.
			$user_id = ($install_admin_added_before == true) ? (int) $install_admin['user_id'] : pg_user_insert(
				"user_username, user_email, user_password, user_role, user_home, user_timestamp",
				"'" . escape($liveform->get_field_value('admin_username')) . "',
				'" . escape($liveform->get_field_value('admin_email_address')) . "',
				'" . md5($liveform->get_field_value('admin_password')) . "',
				'0', '0', UNIX_TIMESTAMP()");

			$install_admin_created = true;

			add_install_step(lang('Created the administrator account'), $liveform->get_field_value('admin_username') . ' · ' . $liveform->get_field_value('admin_email_address'));

			// Check if appmenu_items exist in users
			$query = "SHOW COLUMNS FROM user LIKE 'selected_appmenu_items_array'";		
			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));
			// If the column exists, then we can update user with 'default' selected_appmenu_items_array value
			if (mysqli_num_rows($result) != 0) {
				$result = db_q("UPDATE user SET selected_appmenu_items_array = 'default' WHERE user_id = ?", array((string) $user_id)) or output_error('Query failed.');
			}

		}

		// Update last modified site settings info to contain info for this admin user, so that
		// software update check will immediately start sending admin email info to us.
		

		db(

		"UPDATE config

			SET

				last_modified_user_id = '$user_id',

				last_modified_timestamp = UNIX_TIMESTAMP()");

		// A new site's rows carry the times its starter folder or baseline was made in; they
		// become the installation's. A restored backup keeps its own, the submitted forms'
		// dates among them.
		if (pg_install_writes_new_site_state($install_new_site_language) == true) {

			// set all timestamps to the current timestamp
		

			$query = "UPDATE ad_regions SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE ad_regions SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE ads SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE ads SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE arrival_dates SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			db(

			"UPDATE auto_dialogs

				SET

					created_timestamp = UNIX_TIMESTAMP(),

					last_modified_timestamp = UNIX_TIMESTAMP()");

			$query = "UPDATE calendar_event_locations SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE calendar_event_locations SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE calendars SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE calendars SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE contact_groups SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE contact_groups SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE countries SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE cregion SET cregion_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE currencies SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE currencies SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE dregion SET dregion_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			db("UPDATE email_campaign_profiles SET created_timestamp = UNIX_TIMESTAMP()");

			db("UPDATE email_campaign_profiles SET last_modified_timestamp = UNIX_TIMESTAMP()");

			$query = "UPDATE files SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE folder SET folder_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE form_fields SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			db(

			"UPDATE forms

				SET

					submitted_timestamp = UNIX_TIMESTAMP(),

					last_modified_timestamp = UNIX_TIMESTAMP()");

			// the starter's sample records belong to the administrator, not to visitors
			$install_samples_owner_sql = pg_install_samples_owner_sql($install_new_site_language, $user_id);

			if ($install_samples_owner_sql !== '') {

				db($install_samples_owner_sql);

			}

			$query = "UPDATE key_codes SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE login_regions SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE login_regions SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE menus SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE menus SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE menu_items SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE menu_items SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE offers SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE offer_rules SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE offer_actions SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE order_reports SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE order_reports SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE page SET page_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE pregion SET pregion_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			db("UPDATE product_attributes SET created_timestamp = UNIX_TIMESTAMP()");

			db("UPDATE product_attributes SET last_modified_timestamp = UNIX_TIMESTAMP()");

			$query = "UPDATE products SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE product_groups SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE referral_sources SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE shipping_methods SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE short_links SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE short_links SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE states SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE style SET style_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE tax_zones SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE verified_shipping_addresses SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE verified_shipping_addresses SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE visitor_reports SET created_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE visitor_reports SET last_modified_timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

			$query = "UPDATE zones SET timestamp = UNIX_TIMESTAMP()";

			$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

		}

		require_once(dirname(__FILE__) . '/../includes/fn/install_campaign_job.php');

		// The text of config.php. Every value of the form goes in through
		// pg_config_install_content(), so a password with a quote, a backslash
		// or a closing tag in it is written as the installer used it to connect,
		// and the command-line installation (includes/install_cli.php) writes
		// the same file from the same fields. A restore keeps the site's key
		// (pg_install_encryption_key()), or takes the one given for the backup.
		$install_encryption_key = pg_install_encryption_key($install_new_site_language, defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : '', ($install_site_key !== '') ? $install_site_key : generate_encryption_key());

		$config_data = pg_config_install_content(function ($field) use ($liveform, $install_new_site_language) {

			// A new site sends its campaigns and automatic e-mails from the first day.
			if ($field === 'email_campaign_job') {

				return pg_install_campaign_job_value($install_new_site_language, $liveform->get_field_value($field));

			}

			return $liveform->get_field_value($field);

		}, $install_encryption_key);

		// A restore over the site's own file keeps its other settings.
		$config_data = pg_install_config_content($install_new_site_language, (string) @file_get_contents(CONFIG_FILE_PATH), $config_data, get_defined_constants(true)['user']);

		if ($install_cli == true) {

			$config_data = install_cli_config_content($config_data, $install_cli_settings['scheme']);

		}

		// A host whose own certificate store cannot verify HTTPS gets the
		// bundled root list (data/cacert.pem) as the CURL_CA_BUNDLE override,
		// so updates, Pinegrap AI and payment calls work from the first
		// request, before the site's own probe (pg_ca_bundle_probe_run())
		// has run. One HEAD request with a five-second limit; a probe that
		// reaches nothing at all says nothing about the store and leaves
		// the setting out: the site then chooses on its own.
		if (function_exists('curl_init') && (strpos($config_data, 'CURL_CA_BUNDLE') === false) && is_file(dirname(CONFIG_FILE_PATH) . '/cacert.pem')) {
			$ca_probe = curl_init('https://curl.se/ca/cacert.pem');
			curl_setopt_array($ca_probe, array(
				CURLOPT_NOBODY         => true,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 5,
				CURLOPT_TIMEOUT        => 5,
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
			));
			curl_exec($ca_probe);
			$ca_probe_errno = (int) curl_errno($ca_probe);
			unset($ca_probe);

			if (in_array($ca_probe_errno, array(35, 51, 60, 77), true)) {
				$config_data = pg_config_insert_line($config_data, "define('CURL_CA_BUNDLE', dirname(__FILE__) . '/cacert.pem');");
			}
		}

		// create data directory if it does not exist (failsafe for FTP deployments)
		if (!is_dir(dirname(CONFIG_FILE_PATH))) {
			mkdir(dirname(CONFIG_FILE_PATH), 0755, true);
		}

		// Over an existing site this file holds the key its records are encrypted with: the old
		// text stays until the new one is whole (pg_write_config_file()). The tables are in place
		// by now and the state says so, so trying again starts here.
		if (!pg_write_config_file($config_data)) {

			$liveform->mark_error('', lang('The configuration (data/config.php) could not be written. Check that the web server can write to the data/ folder and that the disk is not full, then try again: the database is in place, and the installation goes on from here.'));
			$liveform->mark_error('', pg_encryption_key_install_help());

			return_to_form();

		}

		if (!defined('ENCRYPTION_KEY')) {

			define('ENCRYPTION_KEY', $install_encryption_key);

		}

		add_install_step(lang('Wrote the configuration'), 'data/config.php');

		// Generate the redirection file if it does not exist — the software does
		// not work without it.
		//
		// The content is NOT written here. It comes from includes/server_config.php,
		// which the running site also reads: a rule added for a new install has to
		// reach the thousands of sites that already have this file, and the only
		// way that happens is if both ends read one list. See the header of that
		// file. It picks the server and the path itself.
		$server_config_target = pg_server_config_target();

		if (!file_exists($server_config_target['file'])) {
		    if (pg_file_write_in_place($server_config_target['file'], pg_server_config_default($server_config_target['server']))) {
		        add_install_step(lang('Wrote the web server rules'), $server_config_target['name']);
		    } else {
		        add_install_step(lang('The web server rules could not be written. Check the permissions of the web root and that the disk is not full.'), $server_config_target['name'], 'warning');
		    }
		} else {
		    // A file that is already there is the operator's. Only the blocks it
		    // is missing are added, and nothing that is present is rewritten.
		    $server_config_repair = pg_server_config_repair(false);
		    if (($server_config_repair['status'] == 'success') && $server_config_repair['applied']) {
		        add_install_step(lang('Updated the web server rules'), $server_config_target['name']);
		    }
		}

		// Uncomment RewriteBase when installed in a sub-directory (Apache).
		//
		// This one stays here rather than moving into the block list: it is not a
		// rule that is present or absent, it is a line the default file ships
		// commented out and that only an alias install (http://host/~example/)
		// needs uncommenting. Only the exact commented default is replaced, so an
		// operator who has already set their own RewriteBase keeps it.
		//
		// The IIS half of this used to live here too, rewriting the router action
		// for a sub-directory install with 'pinegrap' typed into the search string
		// — which did nothing at all on a site whose software folder is called
		// anything else. The default now carries PATH and SOFTWARE_DIRECTORY from
		// the start, and a stale target is reported by the System Status check.
		if ((PATH != '/') && ($server_config_target['server'] == 'apache')) {

		    $htaccess_content = @file_get_contents($server_config_target['file']);
		    if (($htaccess_content !== false) && (strpos($htaccess_content, '#RewriteBase /~example/') !== false)) {
		        pg_file_write_in_place($server_config_target['file'], str_replace('#RewriteBase /~example/', 'RewriteBase ' . PATH, $htaccess_content));
		    }
		}

		// From here on the site is in place: the versions may take more than one request
		// (each runs inside the pass budget), and the request that continues them comes back
		// here with what the last steps need. The session's copy of the id is what opens the
		// installer's lock for that request (pg_restore_upgrade_continues()).
		// A site from the baseline gets its words and its region in the chosen language, once:
		// a request cut after them and posted again finds them written (the region refuses a
		// second run). They take the place of the starter's many versions on the run's lines.
		if (($install_baseline == true) && (empty($install_restore['words_region']))) {

			// All of it or none: a request cut between two statements leaves nothing behind, and
			// one cut after them left the currencies, which the baseline does not bring.
			$install_region_written = ($install_new_site_continues == true) && ((int) db_value("SELECT COUNT(*) FROM currencies") > 0);

			if ($install_region_written == false) {

				db('START TRANSACTION');

				$install_words_written = pg_install_seed_write($install_new_site_language, pg_install_site_name_clean(isset($_POST['site_name']) ? $_POST['site_name'] : ''));

				$install_region_written = ($install_words_written == true) && (pg_install_region_write($install_new_site_language, $install_country, $install_timezone) == true);

				$install_words_error = mysqli_error(db::$con);

				db('COMMIT');

			}

			$install_expected_steps++;

			if ($install_region_written == true) {

				add_install_step(lang('Words and region'), pg_install_words_region_detail($install_new_site_language, $install_country, $install_timezone));

			} else {

				add_install_step(lang('The words and the region of the site could not be written'), $install_words_error, 'warning');

			}

			$install_restore['words_region'] = true;

			$install_restore_save();

		}

		$install_restore['phase'] = 'upgrade';

		$install_restore['site'] = array('user_id' => (int) $user_id, 'admin_created' => $install_admin_created, 'admin_message' => $install_admin_message);

		// What the last steps need is owed from here on, whichever door finishes the versions
		// (includes/fn/install_owed.php). The password stays in the form.
		$install_restore['owed'] = pg_install_owed_new(
			$install_new_site_language,
			($install_new_site_language !== '') ? pg_install_site_name_values(isset($_POST['site_name']) ? $_POST['site_name'] : null) : array(),
			$user_id,
			$install_admin_created,
			($install_design_template != '') ? array('template' => $install_design_template, 'name' => $install_design_template_row['name'], 'starters' => $install_design_starters, 'look' => $install_design_look, 'palette' => $install_design_palette, 'baseline' => $install_baseline) : null);

		// What the Design step answered for the site's first day: its purpose, and whether the
		// design is chosen later in the panel. A template's own design leaves no "later".
		$install_restore['owed']['answers'] = ($install_new_site_language !== '')
			? pg_install_first_day_answers($liveform->get_field_value('site_purpose'), ($install_design_template != '') ? 'template' : $liveform->get_field_value('design_template')) + $install_problem_report
			: array();

		// The language chosen at the installation and the site's country: the checkout legal
		// documents follow the country on every path, the classic sample site included, and
		// without one the language's home country.
		$install_restore['owed']['chosen_language'] = pg_install_owed_chosen_language($install_new_site_language, (string) $liveform->get_field_value('default_software_language'));

		$install_restore['owed']['country'] = pg_install_owed_country($install_restore['owed'], $install_country);

		// A site from the baseline (a template or "later") is owed the "Sample pictures"
		// folder; the classic sample site and a backup are not.
		$install_restore['owed']['baseline'] = ($install_baseline == true);

		// The address the backup was taken at, when this is another one: the last steps and
		// the result need it, and either may be a later request's.
		$install_restore['owed']['moved'] = ($install_address_moved == true)
			? array('hostname' => (string) $install_old_address['hostname'], 'path' => (string) $install_old_address['path'])
			: null;

		$install_restore['owed']['old_server'] = ($install_address_moved == false) && !empty($install_restore['new_server']);

		$install_restore['owed']['secure_mode_off'] = !empty($install_restore['secure_mode_off']);

		$install_restore['owed']['key_missing'] = !empty($install_restore['key_missing']);

		$install_restore_save();

		if ($install_cli == false) {

			$_SESSION['software']['install']['continue_id'] = $install_restore['id'];

		}

		// This request still holds the shipped key config.php had when it began; the versions and
		// the last steps run in the next one, which reads the key just written.
		if (($install_cli == false) && ($install_new_site_language === '') && (ENCRYPTION_KEY !== $install_encryption_key)) {

			$install_restore_continue();

		}

		$install_versions_continue = false;

		install_versions:

		// If the installed version is not the most recent version, then update also. The
		// starter sites are of an old version, so a new site always runs versions here.

		$installed_version = db("SELECT version FROM config");

		if ($installed_version != $software_version) {

			$installed_version_key = get_version_key($installed_version, $versions);

			// A backup taken from a newer package carries a version this package does not know.
			// Running the whole history against it would be the worst possible answer, so the
			// site is left as restored and the person is told what to do.
			if ($installed_version_key === false) {

				add_install_step(
					lang(array('string' => 'The version of the backup ({var:1}) is not part of this package', 'vars' => $installed_version)),
					lang('The site was restored but not upgraded. Install a package that knows this version, then run the upgrade from this screen.'),
					'warning');

			} else {

				// the versions still to come are reported one by one, so the bar keeps moving; a
				// continuing request has them counted already
				foreach ($versions as $version_key => $version) {

					if (($install_versions_continue == false) && ($version_key > $installed_version_key) && ((install_migration_file($version['number']) != '') || (function_exists(install_upgrade_function($version['number']))))) {

						$install_expected_steps++;

					}

				}

				// No new version is started once this request has used up the pass budget, or
				// the time a step of the dump was given when that is shorter: a web server
				// cuts a request off after 60 to 90 seconds whatever PHP allows. The command
				// line has no such limit and stays one run.
				$install_versions_deadline = 0;

				if ($install_cli == false) {

					$install_request_started = (isset($_SERVER['REQUEST_TIME_FLOAT'])) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime(true);

					$install_step_seconds = (isset($install_restore['step_seconds'])) ? (int) $install_restore['step_seconds'] : install_pause_budget();

					$install_versions_deadline = $install_request_started + min(install_pause_budget(), max(4, $install_step_seconds));

				}

				$upgrade_result = install_run_upgrades($versions, $installed_version_key, array('stream' => true, 'deadline' => $install_versions_deadline));

				if ($upgrade_result['ok'] == false) {

					// The command line gets the plain text answer of the automated upgrade, which
					// is the last line and sets the exit status.
					$install_cli_reported = $install_cli;

					// "Try again" posts the form with the installation's id, so it continues the
					// versions instead of meeting the lock of the site that is now in place.
					if ($install_streaming == true) {

						$install_restore_save();

						print '<script>(function () { var host = pg_install_host(); var field = (host) ? host.document.getElementById("restore_id") : null; if (field) { field.value = ' . json_encode($install_restore['id']) . '; } })();</script>';

					}

					output_install_upgrade_failure($upgrade_result, $installed_version, $install_cli, ($install_cli == true) ? 'cli' : '');

				}

				// Out of time between two versions: the next request goes on from config.version.
				if ($upgrade_result['done'] == false) {

					$install_restore_save();

					$install_restore_continue();

				}

			}

		}

		// The language is written again once the versions have run: an old dump's
		// software_language ENUM lacks the newer codes (de until 2026.11.0), and the non-strict
		// write above stored '' for them.
		db_q("UPDATE config SET software_language = ? WHERE software_language <> ?", array((string) $liveform->get_field_value('default_software_language'), (string) $liveform->get_field_value('default_software_language')));

		// The administrator row above was written as MD5 because the starter
		// template predates user_password_algo. Now that the upgrades have added
		// the column, store the modern hash right away instead of leaving the
		// MD5 in place until the first sign-in upgrades it. Only this request holds
		// the password: a door that finishes the installation later leaves it to
		// the first sign-in.
		if (function_exists('pg_password_store') && install_column_exists('user', 'user_password_algo')) {
			pg_password_store($user_id, $liveform->get_field_value('admin_password'));
		}

		// The last steps (the site's name, the starter's first-day switches, the new dashboard,
		// the design template's note, the shipping e-mail), each run once and written down as
		// done in the state as it runs (includes/fn/install_owed.php). A request cut among them
		// is posted again and runs only those it had not reached.
		$install_expected_steps += count(pg_install_owed_pending(isset($install_restore['owed']) ? $install_restore['owed'] : null));

		$install_owed_result = pg_install_owed_run($install_restore, $install_restore_save, true);

		foreach ($install_owed_result['lines'] as $install_owed_line) {

			add_install_step($install_owed_line[0], $install_owed_line[1], $install_owed_line[2]);

		}

		// The design template is written by the site itself, in a request of its own that the
		// screen sends as soon as this one has finished (includes/install_design_template.php).
		$install_design_key = $install_owed_result['design_key'];

		// Old tables the server could not drop after the swap are tried once more.
		pg_restore_drop_prefixed(array(pg_restore_prefix_old()));

		$install_old_tables = count(pg_restore_tables(pg_restore_prefix_old()));

		if ($install_old_tables > 0) {

			add_install_step(lang('Some tables of the site before the restore could not be removed'), lang(array('string' => '{var:1} tables whose names begin with {var:2} still take room in the database. The next restore removes them.', 'vars' => array($install_old_tables, pg_restore_prefix_old()))), 'warning');

		}

		// The campaigns of a backup that may be sent again: a line here, which a run cut off
		// for the browser shows too, and the lists under the result.
		$install_campaign_rows = array();

		if ($install_new_site_language === '') {

			$install_campaign_rows = pg_restore_campaigns_rows(pg_restore_campaigns_counts(time()), pg_restore_campaigns_job_on((string) @file_get_contents(CONFIG_FILE_PATH)));

			if (count($install_campaign_rows) > 0) {

				add_install_step(lang('Some campaigns may be sent again'), pg_restore_campaigns_line($install_campaign_rows), 'warning');

			}

		}

		// Whether the web server follows the rules written above: OpenLiteSpeed does not before it
		// is restarted. Asked at the site's stored address; the command line has no web server.
		$install_rules_notice = '';

		if ($install_cli == false) {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/server_rules_ask.php');

			$install_rules_base = (string) db_value("SELECT CONCAT(url_scheme, hostname) FROM config");

			$install_rules_notice = pg_server_rules_install_notice(pg_server_rules_ask($install_rules_base), $install_rules_base);

			if ($install_rules_notice !== '') {

				add_install_step(lang('Web Server Rules'), $install_rules_notice, 'warning');

			}

		}

		// Steps of the versions that could not do their work, also those a request before this
		// one left (install_undone()).
		$install_undone = install_undone_texts();

		add_install_step(pg_install_end_title(lang('The installation is complete'), $install_undone), $software_version, $install_undone ? 'warning' : 'ok');

		log_activity(lang('The software was installed'), $liveform->get_field_value('admin_username'));

		// A backup (not a starter site) says in the restored site's own log what was restored.
		if ($install_new_site_language === '') {

			log_activity(lang(array('string' => 'The backup {var:1} was restored: {var:2} in {var:3} steps, {var:4} seconds.', 'vars' => array($install_directory_path, convert_bytes_to_string((float) $install_restore['size'], 1), (int) $install_restore['steps'], number_format(microtime(true) - $install_started_at, 0)))), $liveform->get_field_value('admin_username'));

		}

		// The design template is owed until its request puts it in place
		// (includes/install_design_template.php ends the state) or it is given up after a day:
		// while its note waits, a request cut before its last frame is posted again with the
		// installation's id, and the run writes the note again with a new key.
		$install_note_waits = pg_install_owed_note_waits($install_restore['owed'], is_file(pg_install_owed_design_note_path()), time());

		// Another door running the last steps right now keeps the state until it is done.
		if (($install_owed_result['busy'] == false) && ($install_owed_result['gone'] == false) && (count($install_owed_result['pending']) == 0) && ($install_note_waits == false)) {

			pg_restore_state_clear();

		}

		if ($install_note_waits == false) {

			unset($_SESSION['software']['install']['continue_id']);

		}

		// If no mail server was entered under the advanced options, then we do not try to send the
		// confirmation, because there is nothing to send it with and the message would only be
		// confusing.  The administrator can set this up later under the email settings.
		$install_email_sent = false;

		// if an e-mail should be sent to the administrator, then send e-mail
		if (($liveform->get_field_value('send_email') != 'false') && ($liveform->get_field_value('system_smtp_hostname') != '')) {

			// prepare confirmation e-mail to administrator
			$to = $liveform->get_field_value('admin_email_address');

			$subject = lang(array('string'=>'Pinegrap: Installation Complete for {var:1}','vars'=>$_SERVER['HTTP_HOST']));
			


			// prepare hidden password
			$hidden_password = '';

			for ($i = 1;$i <= mb_strlen($liveform->get_field_value('admin_password'));$i++) {

				$hidden_password .= '*';

			}

			$body =

			lang('Congratulations, your Pinegrap installation is complete!  You may find your login information below') . ':
' . lang('Email') . ': ' . $liveform->get_field_value('admin_email_address') . '
' . lang('Password') . ': ' . $hidden_password . '
' . lang('Login') . ':
http://' . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/';

			$headers = 'From: noreply@kodpen.com' . "\r\n";

			// send e-mail to administrator
			@mb_send_mail($to, $subject, $body, $headers);

			$install_email_sent = true;

		}

		// The command line has printed the steps; its last line says what is where.
		if ($install_cli == true) {

			// A site from the baseline has no starter folder to name.
			$install_cli_name = ($install_baseline == true) ? 'a new site' : $install_directory_path;

			$install_cli_summary = 'installed ' . $install_cli_name . ' ' . $software_version .
				' into ' . $liveform->get_field_value('db_database') . '@' . $liveform->get_field_value('db_host') .
				'; administrator ' . $liveform->get_field_value('admin_username') . ' (' . $liveform->get_field_value('admin_email_address') . ')' .
				'; control panel ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/' .
				(($install_baseline == true) ? '; closed to visitors until its first design is on it' : '');

			$liveform->remove_form('install');

			install_cli_finish('ok', $install_cli_summary, 0);

		}

		// The last screen's "Set up your site" signs the administrator the installer created in,
		// in this browser and once. The output may be streamed, so this request cannot sign in
		// itself: it leaves a grant in the session for the button's own request
		// (includes/install_first_sign_in.php).
		$install_first_sign_in_key = '';

		if ($install_admin_created == true) {

			$install_first_sign_in_key = bin2hex(random_bytes(16));

			$_SESSION['software']['install']['first_sign_in'] = pg_install_first_sign_in_grant($user_id, $install_first_sign_in_key, time());

		}

		// The filled "Set up your site" posts the key to that request; the quiet "View site" opens
		// the site. When the backup already had the administrator, nobody is signed in and the
		// filled button is the plain "Control Panel" link.
		$output_install_view_site = '<a class="pg-button pg-button-quiet" href="' . OUTPUT_PATH . '" target="_blank"><i class="bi bi-eye" aria-hidden="true"></i>' . h(lang('View site')) . '</a>';

		if ($install_first_sign_in_key != '') {

			// The key and the button name the sign-in form printed outside the wizard's form:
			// this markup is copied into it, where a nested <form> would be dropped.
			$output_install_buttons = pg_install_ui_result_actions(
				'<input type="hidden" name="key" value="' . h($install_first_sign_in_key) . '" form="' . pg_install_first_sign_in_form_id() . '">'
				. '<button type="submit" form="' . pg_install_first_sign_in_form_id() . '" class="pg-button pg-button-fill"><i class="bi bi-arrow-right" aria-hidden="true"></i>' . h(lang('Set up your site')) . '</button>',
				$output_install_view_site
			);

		} else {

			$output_install_buttons = pg_install_ui_result_actions(
				'<a class="pg-button pg-button-fill" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/"><i class="bi bi-arrow-right" aria-hidden="true"></i>' . h(lang('Control Panel')) . '</a>',
				$output_install_view_site
			);

		}

		// The steps recorded during the installation, as the run's list: the plain page shows them
		// under its result; the streamed screen already listed them while they ran.
		$output_install_log = '';

		foreach ($install_log as $install_step) {

			$output_install_log .= pg_install_ui_run_row($install_step['label'], $install_step['detail'], $install_step['seconds'], isset($install_step['state']) ? $install_step['state'] : 'ok');

		}

		if ($output_install_log == '') {

			$output_install_log = '<li class="pg-install-check"><div class="pg-install-check-text">' . h(lang('No steps were recorded.')) . '</div></li>';

		}

		$install_total_seconds = 0;

		if (count($install_log) > 0) {

			$install_total_seconds = $install_log[count($install_log) - 1]['seconds'];

		}

		$install_result_details =
			lang(array('string' => '{var:1} seconds', 'vars' => number_format($install_total_seconds, 1))) . ' · ' .
			lang(array('string' => '{var:1} tables', 'vars' => count(db_values("SHOW TABLES")))) . ' · ' .
			lang(array('string' => '{var:1} files', 'vars' => count(array_diff((array) @scandir(FILE_DIRECTORY_PATH), array('.', '..')))));

		$install_result_email = lang('No mail server was entered, so no confirmation e-mail was sent. Features that rely on e-mail (password resets, form notifications and user invitations) work once you set up e-mail under the settings.');

		if ((pg_install_writes_new_site_state($install_new_site_language) == false) && defined('SYSTEM_SMTP_HOSTNAME') && (SYSTEM_SMTP_HOSTNAME != '')) {

			$install_result_email = lang('The site goes on sending e-mail with the mail server it had. No confirmation e-mail was sent.');

		}

		if ($install_email_sent == true) {

			$install_result_email = lang('A confirmation e-mail has been sent to your e-mail address.  If you do not receive the confirmation e-mail, then e-mail is probably not configured correctly for your website.  There are features that rely on e-mail (i.e. e-mailing pages, creating users, and etc.), so it is important that you configure e-mail to work.');

		}

		// A backup restored on another address: the work this copy sends out, what waits, and
		// what still holds the old address.
		$install_result_moved = array();

		$install_result_copy = '';

		if (!empty($install_restore['owed']['moved'])) {

			$install_moved_from = $install_restore['owed']['moved'];

			$install_copy_list = pg_site_copy_list(pg_site_copy_facts());

			$install_result_copy = pg_install_ui_copy(
				pg_site_copy_sentence(pg_outside_address($install_moved_from['hostname'], $install_moved_from['path']), count($install_copy_list) === 0),
				$install_copy_list,
				PATH . SOFTWARE_DIRECTORY . '/');

			$install_result_moved = pg_address_move_lines($install_moved_from['hostname'], pg_address_move_left($install_moved_from['hostname'], (string) $_SERVER['HTTP_HOST']));

			// Asked of the table, not of pg_config_text(), which may have looked before the
			// versions made it.
			$install_outside_owner = pg_schema_has('config_text') ? (string) db_value("SELECT value FROM config_text WHERE name = 'outside_site'") : '';

			if (pg_outside_differs($install_outside_owner, pg_outside_address((string) $_SERVER['HTTP_HOST'], (string) PATH))) {

				array_unshift($install_result_moved, pg_outside_line($install_outside_owner));

			}

			$install_result_moved = array_map('h', $install_result_moved);

		} elseif (!empty($install_restore['owed']['old_server'])) {

			// On another server at its own address: the old one may still run.
			$install_copy_list = pg_site_copy_list(pg_site_copy_facts() + pg_site_copy_shared_facts());

			$install_result_copy = pg_install_ui_copy(pg_site_copy_same_sentence(count($install_copy_list) === 0), $install_copy_list, PATH . SOFTWARE_DIRECTORY . '/');

		}

		if (!empty($install_restore['new_server'])) {

			array_unshift($install_result_moved, h(pg_install_restore_scheduler_line()));

		}

		if (!empty($install_restore['secure_mode_off'])) {

			array_unshift($install_result_moved, h(pg_install_restore_plain_line()));

		}

		if (!empty($install_restore['key_missing'])) {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_key_check.php');

			$install_result_moved = array_merge($install_result_moved, array_map('h', pg_site_key_missing_lines(pg_address_move_count("SELECT COUNT(*) FROM user_mfa WHERE (enabled_at > 0) AND (totp_secret <> '')"), pg_site_key_lost())));

		}

		if (!empty($install_restore['damage_told'])) {

			$install_result_copy = pg_install_ui_restore_damage($install_restore['damage_told']) . $install_result_copy;

		}

		$install_result_copy .= pg_restore_campaigns_html($install_campaign_rows, PATH . SOFTWARE_DIRECTORY . '/');

		// One success block on both copies: the figures, the administrator, "Set up your site"
		// first, then the notes on e-mail and on the stored database login.
		$output_install_result = pg_install_ui_result(
			lang('The installation is complete'),
			$install_result_details,
			$install_admin_message,
			$output_install_buttons,
			array_merge($install_result_moved, array(
				$install_result_email,
				lang('Your database login information has been stored in the config.php file in the software directory. If you need to change the database login information in the future, you will need to update the config.php file.')
			)),
			$install_result_copy,
			$install_undone
		);

		// What the web server does not follow yet stands above everything else.
		$output_install_result = pg_install_ui_server_rules($install_rules_notice, $install_first_sign_in_key, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/?install_action=server_rules') . $output_install_result;

		// When the installation was streamed we answer with a short result instead of a whole page,
		// because the wizard is still on screen and only needs the outcome.
		if ($install_streaming == true) {

			finish_install_stream(lang('The installation is complete'), $install_undone);

			$output_install_design_apply = '';

			if ($install_design_key != '') {

				$output_install_design_apply = '<div class="d-none" id="pg_design_apply" data-key="' . h($install_design_key) . '"></div>';

			}

			print '
			' . pg_install_first_sign_in_form(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/?install_action=first_sign_in') . '
			<div id="pg_stream_result">
				' . $output_install_design_apply . '
				' . $output_install_result . '
			</div>
			<script>pg_install_stream_complete();</script>' . get_footer();

			$liveform->remove_form('install');

			$_SESSION['software']['install']['reinstall'] = false;

			exit();

		}

		// The plain page (the installation posted without the screen's script): the frame's top
		// bar and column, the heading, the same result and the steps that ran.
		print
		get_header() . '
		<main id="content" class="xl:container pg-install">
			' . pg_install_ui_top($software_version, array(), '', false) . '
			<div class="pg-install-column">
				<section class="pg-step-panel" aria-labelledby="pg_result_heading">
					<h1 class="pg-install-heading" id="pg_result_heading">' . h(pg_install_end_title(lang('Congratulations, the installation is complete!'), $install_undone)) . '</h1>
					<p class="pg-install-lead">' . h(lang(array('string' => 'Pinegrap {var:1} is installed and your administrator account is ready.', 'vars' => $software_version))) . '</p>
					' . pg_install_first_sign_in_form(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/?install_action=first_sign_in') . '
					' . $output_install_result . '
					<div class="pg-group-label">' . h(lang('Installation steps')) . '</div>
					<ul class="pg-install-check-list pg-install-run-list">' . $output_install_log . '</ul>
				</section>
			</div>
		</main>' . get_footer();

		$liveform->remove_form('install');

		$_SESSION['software']['install']['reinstall'] = false;

	}

}

// Opens the page that shows the installation while it runs.  From here on every step that the
// installer records is sent to the browser as soon as it happens, so the person who is installing
// can watch what the server is doing instead of looking at a blank tab.
function start_install_stream() {

	global $install_streaming, $install_cli, $software_version;

	start_install_log();

	// The command line prints every step as a line of text (add_install_step()); there is no
	// page to open.
	if ($install_cli == true) {

		return;

	}

	start_install_progress_file();

	$install_streaming = true;

	// turn off everything that would hold the output back
	@pg_ini_set('zlib.output_compression', 'Off');

	@pg_ini_set('output_buffering', 'Off');

	@pg_ini_set('implicit_flush', '1');

	if (!headers_sent()) {

		header('X-Accel-Buffering: no');

		header('Content-Type: text/html; charset=utf-8');

	}

	while (ob_get_level() > 0) {

		@ob_end_flush();

	}

	@ob_implicit_flush(true);

	print

	get_header() . '
	<main id="content" class="xl:container pg-install">
		' . pg_install_ui_top($software_version, array(), '', false) . '
		<div class="pg-install-column" id="pg_stream_area">
			<h1 class="pg-install-heading" id="pg_stream_title">' . h(lang('The installation is running')) . '</h1>
			<p class="pg-install-lead" id="pg_stream_text">' . h(lang('Please do not close this window. Depending on the server this takes between ten seconds and a minute, and the steps are listed when it is done.')) . '</p>
			<div class="pg-install-run">
				<div class="pg-install-run-now">
					<span class="pg-install-run-text" id="pg_stream_now" role="status">' . h(lang('Please Wait')) . '</span>
					<span class="pg-text-meta" id="pg_stream_percent">' . h(pg_install_ui_percent(0)) . '</span>
				</div>
				<div class="progress pg-install-run-bar" aria-hidden="true"><div class="progress-bar" id="pg_stream_bar" style="width:0;"></div></div>
				<ul class="pg-install-check-list pg-install-run-list" id="pg_stream_console" aria-label="' . h(lang('Installation steps')) . '"></ul>
			</div>
		</div>
	</main>
	<script type="text/javascript">
		// When the installation runs inside the wizard, every step is handed to that page so the
		// output appears where the person started it.  On its own the page shows the steps itself.
		function pg_install_host() {
			try {
				if ((window.parent) && (window.parent !== window) && (window.parent.pg_install_stream_step)) {
					return window.parent;
				}
			} catch (error) { }
			return null;
		}
		function pg_install_stream_complete() {
			var host = pg_install_host();
			var result = document.getElementById("pg_stream_result");
			if ((host) && (result)) {
				host.pg_install_stream_complete(result.innerHTML);
				result.style.display = "none";
			} else if (result) {
				var area = document.getElementById("pg_stream_area");
				if (area) { area.appendChild(result); }
			}
		}
		function pg_install_retry() {
			var host = pg_install_host();
			if ((host) && (host.pg_install_retry)) { host.pg_install_retry(); return; }
			window.location.href = "' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/";
		}
		function pg_install_stream_step(index, seconds, label, detail, state, percent) {
			var host = pg_install_host();
			if (host) { host.pg_install_stream_step(index, seconds, label, detail, state, percent); return; }
			var console_element = document.getElementById("pg_stream_console");
			if (!console_element) { return; }
			var icon = (state === "warning") ? "bi-exclamation-triangle-fill" : ((state === "error") ? "bi-x-circle-fill" : "bi-check-circle-fill");
			var word = (state === "warning") ? "' . escape_javascript(lang('Warning')) . '" : ((state === "error") ? "' . escape_javascript(lang('Error')) . '" : "");
			var line = document.createElement("li");
			line.className = "pg-install-check pg-install-check-" + (((state === "warning") || (state === "error")) ? state : "ok");
			line.innerHTML = "<i class=\"bi " + icon + "\" aria-hidden=\"true\"></i>" +
				(word ? "<span class=\"visually-hidden\">" + word + ": </span>" : "") +
				"<div class=\"pg-install-check-text\"><span>" + pg_install_stream_escape(label) + "</span>" +
				(detail ? "<div class=\"pg-field-help\">" + pg_install_stream_escape(detail) + "</div>" : "") + "</div>" +
				"<span class=\"pg-text-meta\">" + pg_install_stream_escape(seconds) + " s</span>";
			console_element.appendChild(line);
			console_element.scrollTop = console_element.scrollHeight;
			document.getElementById("pg_stream_bar").style.width = percent + "%";
			document.getElementById("pg_stream_percent").textContent = ' . json_encode(pg_install_ui_percent('{n}')) . '.replace("{n}", percent);
			document.getElementById("pg_stream_now").textContent = label;
		}
		// A restore is loaded a step per request: the host screen posts the form again with
		// the id of the restore when this request ends.
		function pg_install_stream_continue(id) {
			var host = pg_install_host();
			if ((host) && (host.pg_install_stream_continue)) { host.pg_install_stream_continue(id); return; }
			document.getElementById("pg_stream_text").textContent = ' . json_encode(lang('The backup is loaded in steps and this step is done. Start the installation again from the installation screen to load the next one.')) . ';
		}
		function pg_install_stream_escape(value) {
			var element = document.createElement("span");
			element.textContent = value;
			return element.innerHTML;
		}
		function pg_install_stream_done(title) {
			var host = pg_install_host();
			if (host) { host.pg_install_stream_done(title); return; }
			document.getElementById("pg_stream_bar").style.width = "100%";
			document.getElementById("pg_stream_percent").textContent = ' . json_encode(pg_install_ui_percent(100)) . ';
			document.getElementById("pg_stream_now").textContent = "";
			document.getElementById("pg_stream_title").textContent = title;
			document.getElementById("pg_stream_text").classList.add("d-none");
		}
	</script>
	<!--' . str_repeat(' ', 4096) . '-->
	';

	flush_install_stream();

}

// What a failed or locked upgrade run looks like, on every path that can run one: the
// streamed screen, the plain confirmation page, a cron.  Never returns.
function output_install_upgrade_failure($upgrade_result, $database_version, $automated_upgrade, $automated_upgrade_via) {

	global $install_streaming, $liveform;

	$locked = !empty($upgrade_result['locked']);

	$failed_version = (string) $upgrade_result['failed'];

	$message = (string) $upgrade_result['error'];

	$statement = (string) $upgrade_result['statement'];

	// a cron reads plain text; the exit code says the same thing to a shell
	if ($automated_upgrade == true) {

		if ($automated_upgrade_via == 'session') {

			// the administrator came from the control panel and should see the screen
			header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/');

			exit();

		}

		header('Content-Type: text/plain; charset=utf-8');

		if ($locked) {

			print 'locked: ' . $message . "\n";

		} else {

			print 'error at ' . $failed_version . ': ' . $message . (($statement != '') ? ' :: ' . $statement : '') . "\n";

		}

		exit(1);

	}

	// the streamed answer: the host screen copies pg_stream_result into its own result area
	write_install_progress_file(true);

	if ($locked) {

		$alert = pg_install_ui_upgrade_locked($message);

	} else {

		// The step that failed, its message and Try again, as the screen draws it from the
		// progress file (pg_install_stream_error()).
		$alert = pg_install_ui_fault(
			lang(array('string' => 'The upgrade stopped at version {var:1}', 'vars' => $failed_version)),
			'<div class="small mt-1">' . h($message) . '</div>'
				. (($statement != '') ? '<div class="small font-monospace fg-secondary mt-1">' . h($statement) . '</div>' : '')
				. '<div class="small mt-3">' . lang('The versions before it are recorded, and every step can be run again: start the upgrade once more and it continues from here. If the same statement fails again, the message above says what the database objected to.') . '</div>',
			'<button type="button" class="pg-button pg-button-fill" onclick="pg_install_retry();"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . h(lang('Try again')) . '</button>'
				. '<a class="pg-button pg-button-quiet" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Installation')) . '</a>'
		);

	}

	if ($install_streaming == true) {

		print '
		<div id="pg_stream_result">' . $alert . '</div>
		<script>pg_install_stream_complete();</script>' . get_footer();

		if (is_object($liveform)) {

			$liveform->remove_form('install');

		}

		exit();

	}

	// no stream: a plain page with the same alert
	print get_header() . pg_install_ui_page($GLOBALS['software_version'], pg_install_ui_state('pg_upgrade_stopped', lang('Software upgrade'), lang('The upgrade did not finish.'), $alert)) . get_footer();

	exit();

}

// Closes the page that was opened above.
function finish_install_stream($title, $undone = array()) {

	write_install_progress_file(true, $undone);

	print '<script>pg_install_stream_done(' . json_encode(pg_install_end_title($title, $undone)) . ');</script>';

	flush_install_stream();

}

// Drops what an unfinished restore loaded next to the site and forgets the restore.  Like the
// other actions of this screen it is only answered after the lock.  On a server without a site
// the database is the one in the form.  This function never returns.
function output_install_restore_discard() {

	global $liveform;

	if ((!isset($_SESSION['software']['token'])) || ($_SESSION['software']['token'] == '') || (!isset($_POST['token'])) || ($_POST['token'] !== $_SESSION['software']['token'])) {

		exit(lang('Sorry, we could not accept your request because it appears that your session expired.'));

	}

	$state = pg_restore_state_read();

	// Between the tables and the files, discarding deletes the site before the restore for good:
	// refused while the restore can be finished, and asked first when it cannot.
	if (($state !== null) && ($state['phase'] === 'swapped') && (pg_restore_holds_site() == true)) {

		$lost = pg_restore_lost_files($state, array('files' => FILE_DIRECTORY_PATH, 'layouts' => LAYOUT_DIRECTORY_PATH));

		if ((count($lost) == 0) || (!isset($_POST['restore_discard_confirm'])) || ($_POST['restore_discard_confirm'] !== $state['id'])) {

			header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/' . ((count($lost) > 0) ? '?restore_discard=ask#pg_restore_discard_question' : ''));

			exit();

		}

	}

	if ($state !== null) {

		if ((!db::$con) && (isset($_POST['db_host'], $_POST['db_username'], $_POST['db_password'], $_POST['db_database'])) && (is_string($_POST['db_host'])) && (is_string($_POST['db_username'])) && (is_string($_POST['db_password'])) && (is_string($_POST['db_database']))) {

			db::$con = @mysqli_connect($_POST['db_host'], $_POST['db_username'], $_POST['db_password'], $_POST['db_database']);

		}

		if (db::$con) {

			pg_restore_discard();

			pg_install_log_activity(lang(array('string' => 'The unfinished restore of the backup {var:1} was discarded.', 'vars' => array($state['folder']))), get_install_log_username());

		} else {

			// Without the database only the record goes; the next restore drops the tables.
			pg_restore_state_clear();

		}

		$liveform->add_notice(lang(array('string' => 'The unfinished restore of the backup {var:1} was discarded.', 'vars' => array(h($state['folder'])))));

		// Its tables are the site's by now, without its files: the site stays closed.
		if (pg_restore_holds_site() == true) {

			$liveform->add_notice(lang('The tables of the backup are in place without its files, so the site stays closed to visitors. Restore a backup to open it.'));

		}

	}

	header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/');

	exit();

}

// Answers the "test the connection" button on the install screen.  It only reports what the
// installation itself would find, so nothing is written and nothing is remembered.  This function
// prints a small json answer and never returns.
// Keeps the form without its passwords and sends the browser to the address of the chosen language,
// the same one as a link with ?local= opens. A request without the session's token or with a
// language that is not offered only opens the screen again.
function output_install_language_switch($liveform) {

	$language = ((isset($_POST['default_software_language'])) && (is_string($_POST['default_software_language']))) ? $_POST['default_software_language'] : '';

	$known = ((isset($_POST['token'])) && (is_string($_POST['token'])) && (!empty($_SESSION['software']['token'])) && (hash_equals((string) $_SESSION['software']['token'], $_POST['token'])));

	if (($known == false) || (!pg_software_language_offered($language))) {

		header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/install/', true, 303);

		exit();

	}

	$_SESSION['software']['install']['language_step'] = pg_install_language_step(isset($_POST['install_step']) ? $_POST['install_step'] : 1, isset($_POST['typed_passwords']) ? $_POST['typed_passwords'] : '');

	$_REQUEST = pg_install_language_fields($_POST, $language);

	$liveform->add_fields_to_session();

	header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/install/?local=' . $language, true, 303);

	exit();

}

function output_install_database_test() {

	header('Content-Type: application/json; charset=utf-8');

	$response = array('state' => 'error', 'message' => '');

	$posted_token = '';

	if (isset($_POST['token'])) {

		$posted_token = $_POST['token'];

	}

	if (($_SESSION['software']['token'] == '') || ($posted_token != $_SESSION['software']['token'])) {

		$response['message'] = lang('Sorry, we could not accept your request because it appears that your session expired.');

		print json_encode($response);

		exit();

	}

	// A visitor could otherwise use this to look for database servers, so we only allow a handful
	// of tests before the visitor has to come back later.
	if (!isset($_SESSION['software']['install']['test_count'])) {

		$_SESSION['software']['install']['test_count'] = 0;

		$_SESSION['software']['install']['test_time'] = time();

	}

	if (($_SESSION['software']['install']['test_time'] + 600) < time()) {

		$_SESSION['software']['install']['test_count'] = 0;

		$_SESSION['software']['install']['test_time'] = time();

	}

	$_SESSION['software']['install']['test_count'] = $_SESSION['software']['install']['test_count'] + 1;

	if ($_SESSION['software']['install']['test_count'] > 25) {

		$response['message'] = lang('Too many connection tests. Please try again later.');

		print json_encode($response);

		exit();

	}

	$test_host = '';

	if (isset($_POST['db_host'])) {

		$test_host = trim($_POST['db_host']);

	}

	$test_username = '';

	if (isset($_POST['db_username'])) {

		$test_username = trim($_POST['db_username']);

	}

	$test_password = '';

	if (isset($_POST['db_password'])) {

		$test_password = $_POST['db_password'];

	}

	$test_database = '';

	if (isset($_POST['db_database'])) {

		$test_database = trim($_POST['db_database']);

	}

	if (($test_host == '') || ($test_username == '') || ($test_database == '')) {

		$response['message'] = lang('Please enter the hostname, the username and the name of the database first.');

		print json_encode($response);

		exit();

	}

	$connection = @mysqli_connect($test_host, $test_username, $test_password);

	if ($connection == false) {

		$response['message'] = lang('A connection to the MySQL server failed. Please correct the hostname, username, and/or password.  MySQL error') . ': ' . mysqli_connect_error();

		print json_encode($response);

		exit();

	}

	if (@mysqli_select_db($connection, $test_database) == false) {

		$response['message'] = lang('A connection to the MySQL server was successful, however the database name that you entered could not be selected. Please correct the database name. If the database name is correct, then the user might not have correct permissions to access the database. MySQL error') . ': ' . mysqli_error($connection);

		@mysqli_close($connection);

		print json_encode($response);

		exit();

	}

	$server_version = @mysqli_get_server_info($connection);

	// a server too old for the schema is said here, before the installation is started
	$server_problem = install_server_problem((string) $server_version);

	if ($server_problem != '') {

		$response['message'] = h($server_problem);

		@mysqli_close($connection);

		print json_encode($response);

		exit();

	}

	// so is a user without the rights the installation needs, which would stop it half way
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_grants.php');

	db::$con = $connection;

	$grants_problem = pg_install_grants_refusal(install_check_grants($test_database, pg_install_grants_needed()), $test_username, $test_database);

	if ($grants_problem != '') {

		$response['message'] = $grants_problem;

		@mysqli_close($connection);

		print json_encode($response);

		exit();

	}

	// see whether a site is already in there, because that is what the installation would replace
	$site_found = false;

	$table_count = 0;

	$live_tables = array();

	$result = @mysqli_query($connection, "SHOW TABLES");

	if ($result != false) {

		while ($row = mysqli_fetch_row($result)) {

			$table_count++;

			$live_tables[] = $row[0];

			if (($row[0] == 'config') || ($row[0] == 'page') || ($row[0] == 'user')) {

				$site_found = true;

			}

		}

	}

	@mysqli_close($connection);

	$replaced_tables = pg_install_replaced_tables($live_tables, get_tables());

	if (count($replaced_tables) > 0) {

		$response['state'] = 'warning';

		$response['tables'] = pg_install_table_names_text($replaced_tables);

		$response['message'] = pg_install_replaced_tables_text($replaced_tables);

	}
	elseif ($site_found == true) {

		$response['state'] = 'warning';

		$response['message'] = lang('The connection was successful.') . ' MySQL ' . h($server_version) . ' · ' . lang('A site is already installed in the database that you entered. If you wish to reinstall please check to verify reinstallation.');

	}
	else {

		$response['state'] = 'ok';

		$response['message'] = lang('The connection was successful.') . ' MySQL ' . h($server_version) . ' · ' . (($table_count == 0) ? lang('The database is empty and ready for the installation.') : lang(array('string' => 'The database holds {var:1} tables that do not belong to Pinegrap. They are left alone.', 'vars' => $table_count)));

	}

	print json_encode($response);

	exit();

}

// The token and the administrator behind a request of the upgrade screen.  Both endpoints
// below are only reached after the lock, so on a site that exists the session already
// belongs to an administrator; this is the check that the request that changes the site
// carries the token of that session.  Prints a json answer and exits when it does not.
function check_install_upgrade_request() {

	global $install_site_exists;

	$posted_token = '';

	if (isset($_POST['token'])) {

		$posted_token = $_POST['token'];

	}

	if (($_SESSION['software']['token'] == '') || ($posted_token != $_SESSION['software']['token'])) {

		set_response_code(403);

		print json_encode(array('ok' => false, 'session' => true, 'error' => lang('Sorry, we could not accept your request because it appears that your session expired.')));

		exit();

	}

	if (($install_site_exists != true) || ((check_if_administrator_is_logged_in() == false) && (check_install_unlocked() == false))) {

		set_response_code(403);

		print json_encode(array('ok' => false, 'session' => true, 'error' => lang('Please authenticate as an administrator of this site before you install or upgrade.')));

		exit();

	}

	// PHP holds the session file for the whole request, and a schema step can hold it for
	// minutes.  Nothing below writes to the session, so it is released here: the control
	// panel stays usable in another tab while a version runs, and a second request from
	// the same browser meets the upgrade lock instead of waiting in the dark.
	session_write_close();

}

// Applies the next version and reports it.  The screen calls this again and again until the
// answer says done; the server writes every version number the moment its step returns, so
// a request that is cut short costs one version, and that version is run again.  Prints a
// json answer and never returns.
function output_install_upgrade_step($versions) {

	global $software_version_key;

	header('Content-Type: application/json; charset=utf-8');

	header('Cache-Control: no-store');

	check_install_upgrade_request();

	$database_version = get_database_version();

	$database_version_key = get_version_key($database_version, $versions);

	if ($database_version_key === false) {

		print json_encode(array('ok' => false, 'error' => lang(array(
			'string' => 'The version in the database ({var:1}) is not part of this package, so the upgrade is not offered. Correct the version in the config table, or install the site again.',
			'vars' => $database_version
		))));

		exit();

	}

	$software_version = $versions[$software_version_key]['number'];

	// Before the start is kept: whether an update begins with this request.
	$told_first = version_compare($database_version, $software_version, '<')
		&& (pg_upgrade_start_from(is_file(pg_upgrade_start_path()) ? file_get_contents(pg_upgrade_start_path()) : '', $database_version, $software_version) === '');

	$start_kept = pg_upgrade_start_keep($database_version, $software_version, pg_upgrade_start_path());

	$result = install_run_upgrades($versions, $database_version_key, array('one' => true));

	// A request the lock turned away has said nothing and leaves the kept notes to the other.
	$told = $result['locked'] ? array() : pg_install_told_keep(install_told(), $told_first, pg_install_told_path());

	$told_shown = ($result['done'] == true) ? pg_install_told_still(pg_install_told_shown($told, $result['undone']), 'install_table_engine') : null;

	// where the database is now, and how much is left
	$version_now = $database_version;

	if (count($result['applied']) > 0) {

		$version_now = $result['applied'][count($result['applied']) - 1];

	}

	$version_now_key = get_version_key($version_now, $versions);

	$remaining = ($version_now_key === false) ? 0 : ($software_version_key - $version_now_key);

	// One line per update, with the version it started from: the request before this one may have
	// been cut from the screen and still have finished (includes/fn/upgrade_log_line.php).
	$upgraded_from = ($result['done'] == true) ? pg_upgrade_line_from($start_kept, $result['applied'], $database_version, $software_version, pg_upgrade_start_path()) : '';

	if ($upgraded_from !== '') {

		log_activity(lang(array('string' => 'The software was upgraded from version {var:1} to {var:2}.', 'vars' => array($upgraded_from, $software_version))), get_install_log_username());

	}

	// The versions of an installation that was cut are done: what it still owes runs now, and
	// the screen lists it (and sends the design template's request with the key).
	$owed = ($result['done'] == true) ? pg_install_owed_finish(true) : null;

	print json_encode(array(
		'ok' => $result['ok'],
		'locked' => $result['locked'],
		'error' => $result['error'],
		'statement' => $result['statement'],
		'failed' => $result['failed'],
		'applied' => $result['applied'],
		'steps' => $result['steps'],
		'done' => $result['done'],
		'next' => $result['next'],
		'last' => $result['last'],
		'paused' => !empty($result['paused']),
		'wait' => (int) (isset($result['wait']) ? $result['wait'] : 0),
		'paused_note' => (string) (isset($result['paused_note']) ? $result['paused_note'] : ''),
		'notes' => install_notes(),
		'from' => $database_version,
		'version' => $version_now,
		'remaining' => $remaining,
		'owed' => ($owed === null) ? array() : $owed['lines'],
		'design_key' => ($owed === null) ? '' : $owed['design_key'],
		'undone' => (($result['done'] == true) && ($result['undone'])) ? pg_install_ui_upgrade_done($result['undone']) : '',
		// drawn into the result once it stands
		'todo' => $told_shown ? pg_install_ui_told_todo($told_shown) : '',
		'changes' => $told_shown ? pg_install_ui_told_changes($told_shown) : ''
	));

	exit();

}

// Puts back the files of an archive an update took before it replaced them
// (pg_update_rollback()), while the code is ahead of the database: the panel sends
// every screen here then, so this is the one place the rollback can be reached.
// Only answered after the lock; only an archive this screen offers is accepted.
// The work goes in calls like the replace step: the first one answers with a page whose
// script calls again (update_rollback_call, a json answer) until it is done; without the
// script its button does.  Everything a call needs is loaded before a file is replaced, and
// the files are replaced within the last call.
// This function never returns.
function output_install_update_rollback() {

	global $liveform;

	$install_url = URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/';

	if ((!isset($_SESSION['software']['token'])) || ($_SESSION['software']['token'] == '') || (!isset($_POST['token'])) || ($_POST['token'] !== $_SESSION['software']['token'])) {

		exit(lang('Sorry, we could not accept your request because it appears that your session expired.'));

	}

	$name = ((isset($_POST['update_rollback_name'])) && (is_string($_POST['update_rollback_name']))) ? $_POST['update_rollback_name'] : '';

	$panel_url = URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/';

	$run = pg_update_backup_run_id(isset($_POST['update_rollback_run']) ? $_POST['update_rollback_run'] : '');

	$key = pg_update_run_key();

	// The answer to the page's script, or the way the form's own post goes on.
	$answer = function ($response, $url) {

		if (isset($_POST['update_rollback_call'])) {

			header('Content-Type: application/json; charset=utf-8');

			header('Cache-Control: no-store');

			print json_encode($response);

		} else {

			header('Location: ' . $url);

		}

		exit();

	};

	// The last call finished although its answer was cut.
	if (($run !== '') && (pg_extract_archive_finished('rollback_' . $run, $key) !== null)) {

		$answer(array('status' => 'success', 'url' => $panel_url), $panel_url);

	}

	$offered = false;

	if ((pg_hosted() == false) && (install_bridge_open() == true)) {

		foreach (pg_update_rollback_offers(pg_update_backup_list(), get_database_version(), pg_code_version()) as $offer) {

			if ($offer['name'] === $name) {

				$offered = true;

			}

		}

	}

	if ($offered == false) {

		if (!isset($_POST['update_rollback_call'])) {

			$liveform->mark_error('', lang('That backup cannot be used.'));

		}

		$answer(array('status' => 'error', 'message' => lang('That backup cannot be used.')), $install_url);

	}

	pg_ini_set('max_execution_time', '9999');

	$rollback = pg_update_rollback($name, array('seconds' => pg_update_replace_step_seconds(), 'run' => $run, 'key' => $key));

	if (($rollback['ok'] == true) && ($rollback['done'] == false)) {

		if (isset($_POST['update_rollback_call'])) {

			$answer(array('status' => 'success', 'done' => false, 'run' => $rollback['run'], 'wait' => $rollback['wait'], 'message' => $rollback['progress']), '');

		}

		print get_header() . pg_install_ui_page($GLOBALS['software_version'], pg_install_ui_rollback_run(array(
			'token' => $_SESSION['software']['token'],
			'name' => $name,
			'run' => $rollback['run'],
			'progress' => $rollback['progress'],
			'url' => $install_url
		))) . get_footer();

		exit();

	}

	log_activity(
		$rollback['ok']
			? lang(array('string' => 'Software rolled back to {var:1} from {var:2}.', 'vars' => array($rollback['version'], $name)))
			: lang(array('string' => 'The software could not be rolled back from {var:1}: {var:2}', 'vars' => array($name, $rollback['message']))),
		get_install_log_username());

	if ($rollback['ok'] == false) {

		if (!isset($_POST['update_rollback_call'])) {

			$liveform->mark_error('', h($rollback['message']));

		}

		$answer(array('status' => 'error', 'message' => $rollback['message']), $install_url);

	}

	// The old files are back and match the database, so the panel opens again.
	$liveform->remove_form('install');

	$answer(array('status' => 'success', 'message' => $rollback['message'], 'url' => $panel_url), $panel_url);

}

// Writes a copy of the database into data/backups before the upgrade starts.  Prints a json
// answer and never returns.
function output_install_database_backup($versions) {

	header('Content-Type: application/json; charset=utf-8');

	header('Cache-Control: no-store');

	check_install_upgrade_request();

	$database_version = get_database_version();

	$result = install_backup_database($database_version);

	if ($result['ok'] == true) {

		log_activity(lang('A backup of the database was written before the upgrade') . ': ' . $result['folder'], get_install_log_username());

	}

	print json_encode(array(
		'ok' => $result['ok'],
		'error' => $result['error'],
		'folder' => $result['folder'],
		'size' => install_size_label($result['bytes']),
		'seconds' => $result['seconds']
	));

	exit();

}

// Extracts an uploaded backup archive into the backups folder.  This is only offered when a site
// exists in the database, which means that the install screen has been unlocked by an
// administrator, so we never accept an upload from an anonymous visitor.
function process_install_backup_upload($liveform, $install_site_exists) {

	if ($install_site_exists != true) {

		$liveform->mark_error('', lang('A backup can only be uploaded here after an administrator has unlocked this screen.'));

		return;

	}

	$posted_token = '';

	if (isset($_POST['token'])) {

		$posted_token = $_POST['token'];

	}

	if (($_SESSION['software']['token'] == '') || ($posted_token != $_SESSION['software']['token'])) {

		$liveform->mark_error('', lang('Sorry, we could not accept your request because it appears that your session expired.'));

		return;

	}

	if (!class_exists('ZipArchive')) {

		$liveform->mark_error('', lang('Zip support is not available on this server, so the archive cannot be extracted.'));

		return;

	}

	if ((!isset($_FILES['backup_zip'])) || ($_FILES['backup_zip']['name'] == '')) {

		$liveform->mark_error('', lang('Please select a backup archive to upload.'));

		return;

	}

	$upload = $_FILES['backup_zip'];

	// the server refused the upload before it reached us
	if ($upload['error'] != UPLOAD_ERR_OK) {

		if (($upload['error'] == UPLOAD_ERR_INI_SIZE) || ($upload['error'] == UPLOAD_ERR_FORM_SIZE)) {

			$liveform->mark_error('', lang(array(
				'string' => 'The archive is larger than the upload limit of this server, which is {var:1}. Copy the backup folder into the backups folder with FTP instead.',
				'vars' => ini_get('upload_max_filesize')
			)));

		}
		else {

			$liveform->mark_error('', lang('The archive could not be uploaded. Please try again.'));

		}

		return;

	}

	if (!is_uploaded_file($upload['tmp_name'])) {

		$liveform->mark_error('', lang('The archive could not be uploaded. Please try again.'));

		return;

	}

	if (mb_strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)) != 'zip') {

		$liveform->mark_error('', lang('Only a .zip archive can be uploaded here.'));

		return;

	}

	$zip = new ZipArchive();

	if ($zip->open($upload['tmp_name']) !== true) {

		$liveform->mark_error('', lang('The archive could not be opened. It might be damaged.'));

		return;

	}

	// Work out where the site backup sits inside the archive.  A backup folder is a folder that
	// holds a database dump, so we look for sql.sql and refuse anything else.  This also stops
	// someone from unpacking a random archive into the backups folder.
	$entry_count = $zip->numFiles;

	$total_size = 0;

	$entry_names = array();

	for ($index = 0; $index < $entry_count; $index++) {

		$entry_names[] = (string) $zip->getNameIndex($index);

		$statistics = $zip->statIndex($index);

		if ($statistics != false) {

			$total_size = $total_size + $statistics['size'];

		}

	}

	// sql.sql at the top wins over any folder's, as the restore reads an archive
	// (pg_restore_archive_root()): a site file named sql.sql under files/ is no dump.
	$archive_root = pg_restore_archive_root($entry_names);

	if ($archive_root === null) {

		$zip->close();

		$liveform->mark_error('', lang('This archive does not look like a site backup, because it does not contain a folder with sql.sql inside it. Nothing was extracted.'));

		return;

	}

	// refuse archives that would fill up the server
	if (($entry_count > 20000) || ($total_size > 2147483648)) {

		$zip->close();

		$liveform->mark_error('', lang('The archive is too large to be extracted here. Copy the backup folder into the backups folder with FTP instead.'));

		return;

	}

	// name the new folder after the folder inside the archive, or after the archive itself
	$folder_name = $archive_root;

	if ($folder_name == '') {

		$folder_name = pg_file_name_stem($upload['name']);

	}

	$folder_name = get_clean_backup_folder_name($folder_name);

	if ($folder_name == '') {

		$folder_name = 'backup';

	}

	$backups_path = dirname(__FILE__) . '/../data/backups/';

	$folder_name = get_unique_backup_folder_name($backups_path, $folder_name);

	$destination_path = $backups_path . $folder_name;

	// The archive is extracted into a working folder in data/temp and moved into the backups
	// folder only when every file came out whole, so an upload that is cut short never leaves a
	// backup with half a database dump behind.  Every file is copied a megabyte at a time
	// (pg_restore_archive_copy()), so a large dump does not have to fit in memory.
	$temp_path = dirname(__FILE__) . '/../data/temp';

	// An upload the server killed (time limit, restart) leaves its working folder behind.
	$leftovers = is_dir($temp_path) ? @scandir($temp_path) : false;

	if ($leftovers !== false) {

		foreach ($leftovers as $leftover) {

			if ((preg_match('/^upload_[0-9a-f]{16}$/', $leftover) == 1) && is_dir($temp_path . '/' . $leftover) && ((int) @filemtime($temp_path . '/' . $leftover) < (time() - 86400))) {

				pg_backup_delete_tree($temp_path . '/' . $leftover);

			}

		}

	}

	$free_space = function_exists('disk_free_space') ? @disk_free_space(dirname(__FILE__) . '/../data') : false;

	if (($free_space !== false) && ($free_space < ($total_size + 67108864))) {

		$zip->close();

		$liveform->mark_error('', lang(array('string' => 'There is not enough free disk space to extract the archive: {var:1} is needed, {var:2} is free.', 'vars' => array(convert_bytes_to_string($total_size + 67108864, 1), convert_bytes_to_string((float) $free_space, 1)))));

		return;

	}

	$work_path = $temp_path . '/upload_' . bin2hex(random_bytes(8));

	if (!@mkdir($work_path, 0755, true)) {

		$zip->close();

		$liveform->mark_error('', lang('The folder could not be created.') . ' data/temp/' . basename($work_path));

		return;

	}

	// A request that dies half-way (memory, time limit) takes its working folder with it.
	register_shutdown_function(function () use ($work_path) {

		if (is_dir($work_path)) {

			pg_backup_delete_tree($work_path);

		}

	});

	$extracted_files = 0;

	for ($index = 0; $index < $entry_count; $index++) {

		$entry_name = str_replace('\\', '/', $zip->getNameIndex($index));

		// only take what is inside the backup folder of the archive
		if (($archive_root != '') && (mb_strpos($entry_name, $archive_root) !== 0)) {

			continue;

		}

		$relative_path = mb_substr($entry_name, mb_strlen($archive_root));

		if ($relative_path == '') {

			continue;

		}

		// Rebuild the path from clean parts.  Anything that tries to walk up the tree, and any
		// part that is empty or only dots, is dropped, so the archive can only write inside of
		// the folder that we just created.
		$clean_parts = array();

		foreach (explode('/', $relative_path) as $part) {

			$part = trim($part);

			if (($part == '') || ($part == '.') || ($part == '..')) {

				continue;

			}

			$clean_parts[] = $part;

		}

		// A name with a character Windows cannot create (a colon opens a stream there) is left in
		// the archive, the way the restore leaves it (pg_restore_archive_read()).  Any other file
		// that cannot be written stops the upload.
		if ((count($clean_parts) == 0) || (preg_match('/[\x00-\x1f:*?"<>|]/', implode('/', $clean_parts)) == 1)) {

			continue;

		}

		$is_directory = (mb_substr($entry_name, -1) == '/');

		$target_path = $work_path . '/' . implode('/', $clean_parts);

		if ($is_directory == true) {

			if (!is_dir($target_path)) {

				@mkdir($target_path, 0755, true);

			}

			continue;

		}

		$parent_path = dirname($target_path);

		if (!is_dir($parent_path)) {

			@mkdir($parent_path, 0755, true);

		}

		$copy_error = pg_restore_archive_copy($zip, $index, $target_path);

		if ($copy_error != '') {

			$zip->close();

			pg_backup_delete_tree($work_path);

			$liveform->mark_error('', h($copy_error));

			return;

		}

		$extracted_files++;

	}

	$zip->close();

	if ($extracted_files == 0) {

		pg_backup_delete_tree($work_path);

		$liveform->mark_error('', lang('The archive was empty, so nothing was extracted.'));

		return;

	}

	// The backups folder is already closed to the web, however we also close the new folder, so a
	// server that ignores the parent rule still cannot serve anything from it.
	@file_put_contents($work_path . '/.htaccess', 'deny from all');

	if (((!is_dir($backups_path)) && (!@mkdir($backups_path, 0755, true))) || (!@rename($work_path, $destination_path))) {

		pg_backup_delete_tree($work_path);

		$liveform->mark_error('', lang('The backups folder is not writable, so the archive could not be extracted.'));

		return;

	}

	// select the folder that we just extracted
	$liveform->assign_field_value('install_from_folder', $folder_name);

	log_activity(lang(array('string' => 'uploaded a backup archive to the installation screen and extracted it to {var:1}', 'vars' => $folder_name)), get_install_log_username());

	$liveform->add_notice(lang(array(
		'string' => 'The archive was extracted to {var:1} and selected. {var:2} files were extracted.',
		'vars' => array($folder_name, $extracted_files)
	)));

}

// Removes everything from a folder name that we do not want on disk.
function get_clean_backup_folder_name($folder_name) {

	$folder_name = trim(str_replace('\\', '/', $folder_name), '/ ');

	$folder_name = preg_replace('/[^A-Za-z0-9._\- ]/', '', $folder_name);

	$folder_name = trim(preg_replace('/\s+/', ' ', $folder_name));

	$folder_name = trim($folder_name, '.');

	return mb_substr($folder_name, 0, 100);

}

// Adds a number to the folder name when a folder with that name already exists.
function get_unique_backup_folder_name($backups_path, $folder_name) {

	if (!file_exists($backups_path . $folder_name)) {

		return $folder_name;

	}

	$counter = 2;

	while (file_exists($backups_path . $folder_name . '-' . $counter)) {

		$counter++;

		// never loop forever
		if ($counter > 999) {

			break;

		}

	}

	return $folder_name . '-' . $counter;

}

// The answer a demonstration site gives to a submitted form: the wizard can be walked
// through to its last step, but installing is not something it does.
// Whether the site in the connected database is a new installation that was cut before it was
// ready (includes/fn/install_cut_run.php).
function install_cut_run_is_new_site() {

	return pg_install_cut_new_site_here(pg_restore_state_read(), array_keys(get_starter_site_folders()));

}

// Whether this request posts the form of the window that started the installation of the site
// in the connected database.
function install_cut_run_continues() {

	return pg_install_cut_continues(
		pg_restore_state_read(),
		install_cut_run_is_new_site(),
		$_POST,
		(isset($_SESSION['software']['install']['continue_id'])) ? $_SESSION['software']['install']['continue_id'] : '',
		time());

}

// Whether the site in the connected database is a new installation that was cut before its
// administrator was added: the lock screen has nobody to ask for.
function install_cut_run_without_administrator() {

	return (install_cut_run_is_new_site() == true) && (pg_install_cut_without_administrator() == true);

}

// The database that data/config.php names cannot be reached. The site installed there is left
// alone, and the answer says what happened in the form the request can read: 503, or a failing
// exit status on the command line, so that nothing that watches reads it as done. $errno:
// mysqli_connect_errno(). This function never returns.
function output_install_database_fault($errno) {

	global $install_cli;

	require_once(dirname(__FILE__) . '/../includes/fn/install_database_fault.php');

	$kind = pg_install_database_fault_kind($errno);

	$answer = pg_install_database_fault_answer(PHP_SAPI, $_REQUEST, $_POST);

	if ($answer == 'text') {

		if ($install_cli == true) {

			require_once(dirname(__FILE__) . '/../includes/install_cli.php');
			install_cli_finish('error', pg_install_database_fault_line($kind), 1);

		}

		print 'error: ' . pg_install_database_fault_line($kind) . "\n";

		exit(1);

	}

	set_response_code(503);

	header('Retry-After: 30');

	header('Cache-Control: no-store');

	if ($answer == 'cron') {

		header('Content-Type: text/plain; charset=utf-8');

		exit('error: ' . pg_install_database_fault_line($kind) . "\n");

	}

	$words = pg_install_database_fault_words($kind);

	if ($answer == 'json') {

		header('Content-Type: application/json; charset=utf-8');

		$message = $words['happened'] . ' ' . $words['todo'];

		print json_encode(array('ok' => false, 'state' => 'error', 'status' => 'error', 'error' => $message, 'message' => $message));

		exit();

	}

	// The installation's own form, posted into the screen's hidden frame: the screen shows
	// this result under its steps, and Try again posts the form again.
	if ($answer == 'frame') {

		start_install_stream();

		print '
		<div id="pg_stream_result">' . pg_install_ui_fault(
			lang('The database of this site cannot be reached'),
			'<div class="small mt-1">' . h($words['happened'] . ' ' . $words['todo']) . '</div><div class="small mt-3">' . h($words['keep']) . '</div>',
			'<button type="button" class="pg-button pg-button-fill" onclick="pg_install_retry();"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . h(lang('Try again')) . '</button>'
		) . '</div>
		<script>pg_install_stream_complete();</script>' . get_footer();

		exit();

	}

	// A language asked for in the address stays when the page is opened again.
	print get_header() . pg_install_ui_page($GLOBALS['software_version'], pg_install_ui_database_fault($words, 'index.php' . (isset($_GET['local']) ? '?local=' . rawurlencode(SOFTWARE_LANGUAGE) : ''))) . get_footer();

	exit();

}

function output_install_demo_notice() {

	print get_header() . pg_install_ui_page($GLOBALS['software_version'], pg_install_ui_demo()) . get_footer();

	exit();

}

// Unlocks the screen of a site whose table of users is gone, for whoever knows the database
// user and password of data/config.php. Returns when they are wrong; no account exists that
// could owe a second step.
function install_unlock_by_owner($username, $password) {

	if ((pg_restore_table_missing('user') == false) || (pg_restore_owner_proved($username, $password, DB_USERNAME, DB_PASSWORD) == false)) {

		return;

	}

	clear_install_attempts();

	set_install_unlocked($username);

	log_activity(lang('unlocked the installation screen'), $username);

	header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/');

	exit();

}

// Outputs the authentication screen that is shown when a site is already installed in the
// database and this session has not authenticated yet.  Nothing about the site is sent to the
// browser here, so the backups on the server stay private.  This function never returns.
function output_install_lock_screen() {

	// A new installation cut before its administrator was added has nobody to ask for. The
	// screen stays shut and says what happened and who can start again.
	if (install_cut_run_without_administrator() == true) {

		print get_header() . pg_install_ui_page($GLOBALS['software_version'], pg_install_ui_cut_unowned()) . get_footer();

		exit();

	}

	$error_message = '';

	$wait_seconds = get_install_attempt_wait();

	// if the unlock form was submitted and this visitor is not locked out, then check the login
	if ((isset($_POST['install_unlock'])) && ($wait_seconds == 0)) {

		$posted_token = '';

		if (isset($_POST['token'])) {

			$posted_token = $_POST['token'];

		}

		if (($_SESSION['software']['token'] == '') || ($posted_token != $_SESSION['software']['token'])) {

			$error_message = lang('Sorry, we could not accept your request because it appears that your session expired.');

		}
		else {

			$unlock_username = '';

			if (isset($_POST['install_unlock_username'])) {

				$unlock_username = trim($_POST['install_unlock_username']);

			}

			$unlock_password = '';

			if (isset($_POST['install_unlock_password'])) {

				$unlock_password = $_POST['install_unlock_password'];

			}

			if (($unlock_username == '') || ($unlock_password == '')) {

				$error_message = lang('Please enter the email address and password for an administrator of this site.');

			}
			else {

				// This is a password check like the sign-in screen's, so it is
				// counted by the same address and account lockout: the session
				// counter slows one browser, the shared one stops a run that
				// drops its cookie. A locked-out attempt stops here, before the
				// password is looked at.
				if (function_exists('pg_login_throttle_guard')) {

					pg_login_throttle_guard($unlock_username);

				}

				// Without the table of users the owner of the server is the one who knows
				// the database's password; a wrong one counts as any other below.
				$unlock_no_users = pg_restore_table_missing('user');

				if ($unlock_no_users == true) {

					install_unlock_by_owner($unlock_username, $unlock_password);

				}

				// Find an administrator by name, then verify the raw password against
				// the stored hash (legacy MD5, wrapped or modern) in PHP.
				// The algo column is asked for only when it exists: this screen is
				// the one that runs BEFORE the upgrade adds it (pg_user_has_password_algo).
				$unlock_admin = ($unlock_no_users == true) ? null : db_item(
					"SELECT " . pg_password_select_columns() . "
						FROM user
						WHERE
							(user_role = 0)
							AND
							(
								(" . pg_email_address_sql('user_username', $unlock_username) . ")
								OR (" . pg_email_address_sql('user_email', $unlock_username) . ")
							)
						LIMIT 1");

				// if an administrator was found and the password checks out, unlock
				if (is_array($unlock_admin)
					&& isset($unlock_admin['user_id'])
					&& pg_password_verify($unlock_admin['user_id'], $unlock_password, $unlock_admin['user_password'], pg_password_row_algo($unlock_admin))) {

					// The lock keeps the control panel's sign-in rules: a disabled
					// account is answered as a wrong password, and an account that
					// owes a second step is handed to the panel's second-step screen,
					// which signs it in and sends it back here. Every kept passkey
					// counts, because this screen runs without init.php and cannot
					// tell whether a ceremony runs on this host; mfa.php then offers
					// what it can (a passkey or a recovery code).
					$unlock_user_id = (int) $unlock_admin['user_id'];

					$unlock_step = pg_mfa_install_unlock_step(
						pg_user_id_is_disabled($unlock_user_id),
						pg_mfa_enabled($unlock_user_id),
						function_exists('pg_passkey_count') && (pg_passkey_count($unlock_user_id) > 0),
						pg_mfa_install_factor_required());

					if ($unlock_step === 'open') {

						clear_install_attempts();

						set_install_unlocked($unlock_username);

						log_activity(lang('unlocked the installation screen'), $unlock_username);

						header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/');

						exit();

					}

					if ($unlock_step !== 'refuse') {

						clear_install_attempts();

						pg_mfa_pending_begin($unlock_user_id, $unlock_username, PATH . SOFTWARE_DIRECTORY . '/install/', false, $unlock_step, 'index.php');

						header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/mfa.php');

						exit();

					}

				}

				// else the login was wrong, so count the attempt and slow the visitor down
				add_install_attempt();

				if (function_exists('pg_login_record_failure')) {

					pg_login_record_failure($unlock_username);

				}

				log_activity(lang('failed to unlock the installation screen'), $unlock_username);

				$wait_seconds = get_install_attempt_wait();

				$error_message = ($unlock_no_users == true) ? lang('The database user name or password that you entered was incorrect.') : lang('The email address or password that you entered was incorrect.');

			}

		}

	}

	global $software_version;

	// Between an update's files and its database steps the site leads here from
	// its account pages and sign-in as well, so a visitor who has no business
	// with the installer is told what is going on.
	$update_notice = '';

	if (install_bridge_open() == true) {

		$update_notice = '<div class="pg-install-column mb-7">' . pg_install_ui_notice('primary', 'bi-info-circle-fill', h(pg_upgrade_visitor_message()) . ' ' . h(lang('If you are a visitor, please try again in a few minutes.'))) . '</div>';

	}

	print get_header() . pg_install_ui_page($software_version, $update_notice . pg_install_ui_lock(array(
		'token' => get_token_field(),
		'error' => $error_message,
		'wait' => ($wait_seconds > 0) ? (int) ceil($wait_seconds / 60) : 0,
		'remaining' => get_install_attempts_remaining(),
		'no_users' => pg_restore_table_missing('user')
	))) . pg_js_bundle_tags('assets/js/pg_install.min.js') . get_footer();

	exit();

}

function get_header() {
	return output_header_secure(array(
		'title' => lang('Install or Upgrade'),
		'icon' => 'setting'
	));
}

function get_footer() {
	global $software_version;
	return '<footer class="pg-install-footer pg-text-meta">' . h(lang('Pinegrap Content Management System')) . ' · v' . h($software_version) . ' ' . h(EDITION) . ' · © ' . date('Y') . '</footer>
	</div>
	</div>
    </body>
    </html>';

}

function return_to_form()
 {

	global $install_streaming, $liveform, $install_cli;

	// The command line has no form to go back to: it prints what the form collected and ends
	// with the failure.
	if ($install_cli == true) {

		require_once(dirname(__FILE__) . '/../includes/install_cli.php');
		install_cli_fail(is_object($liveform) ? array_merge($liveform->get_errors(), $liveform->get_notices()) : array());

	}

	// The screen posts the installation into its hidden frame with a progress id. A redirect
	// there would load the installation screen in the frame, which the screen reads as a cut
	// request ("Please check the server error log") while the reason, such as a config.php that
	// cannot be written, is never shown. The answer is streamed instead, as below.
	if (($install_streaming == false) && (headers_sent() == false) && (pg_install_posted_from_screen($_POST) == true)) {

		start_install_stream();

	}

	// Once the installation is being streamed the page has already started, so we cannot redirect
	// any more.  We show what went wrong instead and let the visitor go back themselves.  The
	// errors the form collected are printed here, because the screen that started the
	// installation shows this answer and nothing else.
	if (($install_streaming == true) || (headers_sent())) {

		$output_errors = '';

		if (is_object($liveform)) {

			$output_errors = $liveform->output_errors();

		}

		add_install_step(lang('The installation was stopped.'), '', 'error');

		write_install_progress_file(true);

		// The message, the form's errors, Try again (which posts the same form again) and the
		// way back to the steps.
		print '
		<div id="pg_stream_result">
			' . pg_install_ui_fault(
				lang('The installation was stopped.'),
				'<div class="small mt-1">' . lang('The installation was stopped. Please go back to the installation screen and check the information that you entered.') . '</div>' . $output_errors,
				'<button type="button" class="pg-button pg-button-fill" onclick="pg_install_retry();"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . h(lang('Try again')) . '</button>'
					. '<a class="pg-button pg-button-quiet" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Installation')) . '</a>'
			) . '
		</div>
		<script>pg_install_stream_complete();</script>' . get_footer();

		exit();

	}

	header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/');

	exit();

}

function get_version_key($number, $versions)
 {

	// loop through all versions in order to find the key
	foreach ($versions as $key => $version) {

		// if this is the version, then return the key
		if ($version['number'] == $number) {

			return $key;

		}

	}

	// if we have gotten here, then a key was not found, so return false
	return false;

}

function check_if_administrator_is_logged_in()
 {

	// Without the table of users no session can be checked (output_install_lock_screen()).
	if (pg_restore_table_missing('user') == true) {

		return false;

	}

	// if a signed-in user id is set in the session, check it belongs to an administrator
	if ((isset($_SESSION['sessionuserid']) == true) && ($_SESSION['sessionuserid'] !== '')) {

		$result = db_q(

		"SELECT user_id

			FROM user

			WHERE

				(user_role = '0')

				AND (user_id = ?)" . pg_user_enabled_sql(),

		array((string) (int) $_SESSION['sessionuserid'])) or exit(mysqli_error(db::$con));

		// if a user was found, then return true
		if (mysqli_num_rows($result) > 0) {

			return true;

		}

	}

	// ── Upgrade bridge: the previous release's credentials ──────────────────
	//
	// Only while the database is behind the code (install_bridge_open()). In
	// that window this screen is the only way to the upgrade, and whoever
	// arrives holds the PREVIOUS release's proof of identity, in one of two
	// shapes that release used:
	//
	//   session   sessionusername + sessionpassword (the MD5 sign-in stored
	//             server-side) - what software_update.php arrives with right
	//             after the file swap;
	//   cookie    software[username] + software[password] (the old remember-me
	//             pair) - an administrator whose session ended before the
	//             upgrade ran, but who had ticked "remember me".
	//
	// Both are checked the way that release checked them: bare MD5 against
	// user_password, administrator role only, enabled accounts with no second
	// step set up (that account signs in on the lock below). Refusing them
	// locked 2026.4.3 sites out of their own upgrade. Once config.version has caught up the
	// bridge closes and this block is dead code; it can go when no supported
	// site is below 2026.4.4.
	if ((!isset($_SESSION['sessionuserid'])) && (install_bridge_open() == true)) {

		$legacy_pairs = array();

		if ((isset($_SESSION['sessionusername'])) && ($_SESSION['sessionusername'] !== '')
			&& (isset($_SESSION['sessionpassword'])) && ($_SESSION['sessionpassword'] !== '')) {

			$legacy_pairs[] = array($_SESSION['sessionusername'], $_SESSION['sessionpassword']);

		}

		if ((isset($_COOKIE['software']['username'])) && ($_COOKIE['software']['username'] !== '')
			&& (isset($_COOKIE['software']['password'])) && ($_COOKIE['software']['password'] !== '')) {

			$legacy_pairs[] = array($_COOKIE['software']['username'], $_COOKIE['software']['password']);

		}

		foreach ($legacy_pairs as $legacy_pair) {

			$legacy_admin_id = db_value(
				"SELECT user_id FROM user
					WHERE (user_role = '0')
						AND (user_username = '" . escape($legacy_pair[0]) . "')
						AND (user_password = '" . escape($legacy_pair[1]) . "')" . pg_user_enabled_sql() . "
					LIMIT 1");

			// The pair proves the password only: an account with a second step
			// set up is left to the lock, which asks for it. Every kept passkey
			// counts, as on the lock. Before the second-step tables exist both
			// reads are false and the bridge opens as before.
			if ($legacy_admin_id
				&& pg_mfa_install_bridge_opens(
					pg_mfa_enabled((int) $legacy_admin_id),
					function_exists('pg_passkey_count') && (pg_passkey_count((int) $legacy_admin_id) > 0))) {

				return true;

			}

		}

	}

	// if we got here then an administrator is not logged in, so return false
	return false;

}

// True while the database (config.version) is behind the version this code
// knows (pg_code_version(), the last line of versions.php): the window in
// which the bridge above is the only way in. Asked once per request.
function install_bridge_open() {

	static $open = null;

	if ($open === null) {

		// A database that lost its settings has no version to compare.
		$database_version = (pg_restore_table_missing('config') == true) ? '' : (string) db_value("SELECT version FROM config LIMIT 1");

		$code_version = pg_code_version();

		$open = (($database_version !== '') && ($code_version !== '') && (version_compare($database_version, $code_version, '<')));

	}

	return $open;

}

function get_database_version()
 {

	if (pg_restore_table_missing('config') == true) {

		return false;

	}

	// Check database if version column exists.
	$query = "SHOW COLUMNS FROM config LIKE 'version'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If the column exists, then we can get the version from the database.
	if (mysqli_num_rows($result) != 0) {

		// Query the database for versions value.
		$query = "SELECT version FROM config";

		$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

		$row = mysqli_fetch_assoc($result);

		// Return the value from the database.
		return $row['version'];

	}

	// if the email_recipients table does not exist, then the version is too old to detect
	$query = "SHOW TABLES LIKE 'email_recipients'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are no results, then this version is too old to detect.
	if (mysqli_num_rows($result) == 0) {

		return false;

	}

	// query the database to see if the visitors table exists
	$query = "SHOW TABLES LIKE 'visitors'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// if the table does not exist, then the version is 4.5.0
	if (mysqli_num_rows($result) == 0) {

		return '4.5.0';

	}

	// query the database to see if the po_number column exists in the billing_information_pages table
	$query = "SHOW COLUMNS FROM billing_information_pages LIKE 'po_number'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// if the column does not exist, then the version is 4.5.1
	if (mysqli_num_rows($result) == 0) {

		return '4.5.1';

	}

	// query the database to see if the upsell column exists in the offers table
	$query = "SHOW COLUMNS FROM offers LIKE 'upsell'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// if the column does not exist, then the version is 4.5.2
	if (mysqli_num_rows($result) == 0) {

		return '4.5.2';

	}

	// query the database to see if the contact_groups table exists
	$query = "SHOW TABLES LIKE 'contact_groups'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// if the table does not exist, then the version is 4.5.3
	if (mysqli_num_rows($result) == 0) {

		return '4.5.3';

	}

	// Check if the version is 4.5.5
	// Query the database to see if the custom_field_1 column exists in the orders table.
	$query = "SHOW COLUMNS FROM orders LIKE 'custom_field_1'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If the column does not exist, then the version is 4.5.4
	if (mysqli_num_rows($result) == 0) {

		return '4.5.4';

	}

	// Check if the version is 5.0.0
	// If the calendars table exists, then this is atleast version 5.0.0
	$query = "SHOW TABLES LIKE 'calendars'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are no results, then this is version 4.5.5
	if (mysqli_num_rows($result) == 0) {

		return '4.5.5';

	}

	// Check if the version is 5.0.2
	// Query the database to see if the url_host column exists in the config table.
	$query = "SHOW COLUMNS FROM config LIKE 'url_host'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are results, then this is version 5.0.0 or 5.0.1
	if (mysqli_num_rows($result) != 0) {

		return '5.0.1';

	}

	// Check if the version is 5.0.3
	// Query the database to see if the type column exists in the contact_groups_email_campaigns_xref table.
	$query = "SHOW COLUMNS FROM contact_groups_email_campaigns_xref LIKE 'type'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are no results, then this is version 5.0.2
	if (mysqli_num_rows($result) == 0) {

		return '5.0.2';

	}

	// Check if the version is 5.0.4
	// Query the database to see if the quiz column exists in the custom_form_pages table.
	$query = "SHOW COLUMNS FROM custom_form_pages LIKE 'quiz'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are no results, then this is version 5.0.3
	if (mysqli_num_rows($result) == 0) {

		return '5.0.3';

	}

	// Check if the version is 5.0.5
	// Query the database to see if the ecommerce_authorizenet_api_login_id column exists in the config table.
	$query = "SHOW COLUMNS FROM config LIKE 'ecommerce_authorizenet_api_login_id'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are no results, then this is version 5.0.4
	if (mysqli_num_rows($result) == 0) {

		return '5.0.4';

	}

	// Check if the version is 5.0.6
	// Query the database to see if the table calendar_event_exceptions exists.
	$query = "SHOW TABLES LIKE 'calendar_event_exceptions'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are no results, then this is version 5.0.5
	if (mysqli_num_rows($result) == 0) {

		return '5.0.5';

	}

	// Check if the version is 5.0.7
	// Query the database to see if the formats table exists.
	$query = "SHOW TABLES LIKE 'formats'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are results, then this is version 5.0.6
	if (mysqli_num_rows($result) != 0) {

		return '5.0.6';

	}

	// Check if the version is 5.0.8
	// Query the database to see if the currencies table exists.
	$query = "SHOW TABLES LIKE 'currencies'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are no results, then this is version 5.0.7
	if (mysqli_num_rows($result) == 0) {

		return '5.0.7';

	}

	// Check if the version is 5.0.9
	// Query the database to see if the express_order_pages table exists.
	$query = "SHOW TABLES LIKE 'express_order_pages'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are no results, then this is version 5.0.8
	if (mysqli_num_rows($result) == 0) {

		return '5.0.8';

	}

	// Check if the version is 5.5.0
	// Query the database to see if the menus table exists.
	$query = "SHOW TABLES LIKE 'menus'";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	// If there are no results, then this is version 5.0.9
	if (mysqli_num_rows($result) == 0) {

		return '5.0.9';

	}

	// If we made it this far without returning anything, something is wrong and we are unable to detect the version.
	return false;

}

function add_content_to_stylesheets($content)
 {

	// get all design stylesheets so that the CSS can be added to them
	$query = "SELECT name FROM files WHERE (design = '1') AND (type = 'css') ORDER BY name ASC";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	$stylesheets = array();

	while ($row = mysqli_fetch_assoc($result)) {

		$stylesheets[] = $row;

	}

	// loop through all stylesheets in order to add content to them
	foreach ($stylesheets as $stylesheet) {

		$stylesheet_path = FILE_DIRECTORY_PATH . '/' . $stylesheet['name'];

		// open stylesheet for appending
		$handle = @fopen($stylesheet_path, 'a');

		// if stylesheet could be opened, then write content
		if ($handle) {

			fwrite($handle, $content);

			fclose($handle);

		}

	}

}

// Create a function that will create a backup of all system themes,
// so if there is a problem from updating system themes, a site can use the backup.
// We create a backup as a custom theme. $version is used in order to give a backup
// a unique name associated with the version that we are updating to.  It is also
// included in the description of the backup file that is created.
function backup_system_themes($version)
 {

	// Get all themes so we can back them up.
	$query =

	"SELECT

			id,

			name,

			folder AS folder_id

		FROM files

		WHERE

			(design = '1')

			AND (type = 'css')";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	$themes = mysqli_fetch_items($result);

	foreach ($themes as $theme) {

		// Check to see if this is a system or custom theme.
		$result = db_q("SELECT COUNT(*) FROM system_theme_css_rules WHERE file_id = ?", array((string) $theme['id'])) or exit(mysqli_error(db::$con));

		$row = mysqli_fetch_row($result);

		// If this is a system theme then back it up.
		if ($row[0] > 0) {

			// Get theme name with and without file extension. We will use this in order to create a backup.
			$theme_name_without_extension = mb_substr($theme['name'], 0, mb_strrpos($theme['name'], '.'));

			$theme_extension = mb_substr($theme['name'], mb_strrpos($theme['name'], '.') + 1);

			// Prepare the backup theme name.
			$backup_theme_name = $theme_name_without_extension . '-backup-pre-v' . $version . '.' . $theme_extension;

			// Check if the backup theme name already exists (unlikely)
			$result = db_q("SELECT COUNT(*) FROM files WHERE name = ?", array((string) $backup_theme_name)) or exit(mysqli_error(db::$con));

			$row = mysqli_fetch_row($result);

			// If the backup theme name does not exist, then create backup theme.
			if ($row[0] == 0) {

				$result = db_q(

				"INSERT INTO files (

						name,

						folder,

						description,

						type,

						size,

						design,

						timestamp)

					VALUES (?, ?, ?, ?, ?, '1', UNIX_TIMESTAMP())",

				array(
					(string) $backup_theme_name,
					(string) $theme['folder_id'],
					'This backup Theme was automatically created during the v' . $version . ' update.',
					(string) $theme_extension,
					(string) filesize(FILE_DIRECTORY_PATH . '/' . $theme['name']))) or exit(mysqli_error(db::$con));

				$backup_theme_id = mysqli_insert_id(db::$con);

				// Create file handle in order to create file for backup theme.
				$handle = @fopen(FILE_DIRECTORY_PATH . '/' . $backup_theme_name, 'w');

				// If the backup theme could be opened for writing, then continue to update it.
				if ($handle == true) {

					// Get content of original theme in order to use it for backup theme.
					$theme_content = @file_get_contents(FILE_DIRECTORY_PATH . '/' . $theme['name']);

					// Update backup theme with the content.
					@fwrite($handle, $theme_content);

					// Close the backup theme.
					@fclose($handle);

				}

			}

		}

	}

}

// Create function that will regenerate CSS for system themes.
// We use this sometimes during an update so themes have CSS for new features.
function update_system_themes()
 {

	// Get all themes so we can update them.
	$query =

	"SELECT

			id,

			name

		FROM files

		WHERE

			(design = '1')

			AND (type = 'css')";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	$themes = mysqli_fetch_items($result);

	// Loop through the themes in order to update them.
	foreach ($themes as $theme) {

		// Check to see if this is a system theme.
		$result = db_q("SELECT COUNT(*) FROM system_theme_css_rules WHERE file_id = ?", array((string) $theme['id'])) or exit(mysqli_error(db::$con));

		$row = mysqli_fetch_row($result);

		// If this is a system theme then update it.
		if ($row[0] > 0) {

			// Get the properties from the database.
			$result = db_q(

			"SELECT

					area,

					`row`, # Backticks for reserved word.

					col,

					module,

					property,

					value,

					region_type,

					region_name

				FROM system_theme_css_rules 

				WHERE file_id = ?",

			array((string) $theme['id'])) or exit(mysqli_error(db::$con));

			$rules = mysqli_fetch_items($result);

			$properties = array();

			// Loop through the system theme css rules in order to prepare css properties.
			foreach ($rules as $rule) {

				// If this is an ad region, then set the properties in the ad regions area of the array.
				if ($rule['region_type'] == 'ad') {

					$properties['ad_region'][$rule['region_name']][$rule['module']][$rule['property']] = $rule['value'];

					// Otherwise if this is a menu region, then set the properties in the menu regions area of the array.
					
				}
				else if ($rule['region_type'] == 'menu') {

					$properties['menu_region'][$rule['region_name']][$rule['module']][$rule['property']] = $rule['value'];

					// Otherwise, this is not an ad or menu region, so process rule differently.
					
				}
				else {

					// If there is a row then output the object.
					if ($rule['row'] != 0) {

						$object = 'r' . $rule['row'] . 'c' . $rule['col'];

						// Otherwise there is not a row so set the object as the base object.
						
					}
					else {

						$object = 'base_object';

					}

					// If the module is not blank, then set the module.
					if ($rule['module'] != '') {

						$module = $rule['module'];

						// Otherwise the module is blank, so set the module to the base module
						
					}
					else {

						$module = 'base_module';

					}

					$properties[$rule['area']][$object][$module][$rule['property']] = $rule['value'];

				}

			}

			require_once (dirname(__FILE__) . '/../generate_system_theme_css.php');

			$system_theme_css = generate_system_theme_css($properties);

			$theme_path = FILE_DIRECTORY_PATH . '/' . $theme['name'];

			// Open theme in order to update CSS.
			$handle = @fopen($theme_path, 'w');

			// If theme could be opened, then write content.
			if ($handle) {

				fwrite($handle, $system_theme_css);

				fclose($handle);

			}

		}

	}

}

// Create function that will allow us to add content to the end of custom themes.
// We use this sometimes during an update so custom themes have CSS for new features.
function update_custom_themes($content)
 {

	// Get all themes so we can update them.
	$query =

	"SELECT

			id,

			name

		FROM files

		WHERE

			(design = '1')

			AND (type = 'css')";

	$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

	$themes = mysqli_fetch_items($result);

	// Loop through the themes in order to update them.
	foreach ($themes as $theme) {

		// Check to see if this is a custom theme.
		$result = db_q("SELECT COUNT(*) FROM system_theme_css_rules WHERE file_id = ?", array((string) $theme['id'])) or exit(mysqli_error(db::$con));

		$row = mysqli_fetch_row($result);

		// If this is a custom theme then update it.
		if ($row[0] == 0) {

			$theme_path = FILE_DIRECTORY_PATH . '/' . $theme['name'];

			// Open the theme for writing so it can be updated.
			$handle = @fopen($theme_path, 'a');

			// If the theme could be opened for writing, then continue to update it.
			if ($handle == true) {

				@fwrite($handle, $content);

				@fclose($handle);

			}

		}

	}

}

// Returns an array of all PineGrap tables that we use to know which tables in the database we can
// delete when doing a fresh install, so that we don't delete any custom tables.


// Every table the software creates has to be listed here: this is the list a
// reinstall drops. A table missing from it survives the reinstall with its old
// rows and its old structure, and the fresh schema is then built around it -
// which is how a "clean" install ends up carrying another site's statistics.
function get_tables() {

	return array(
		'accounting_sync',
		'aclfolder',
		'ad_conversion_events',
		'ad_regions',
		'address_book',
		'ads',
		'affiliate_sign_up_form_pages',
		'allow_new_comments_for_items',
		'api_apps',
		'api_device_pairings',
		'api_device_rate',
		'api_devices',
		'api_idempotency',
		'api_rate_bucket',
		'api_request_log',
		'api_webhook_queue',
		'api_webhooks',
		'application_entries',
		'application_programs',
		'application_reviewers',
		'application_reviews',
		'applied_gift_cards',
		'arrival_dates',
		'audit_log',
		'auth_tokens',
		'auto_dialogs',
		'banned_ip_addresses',
		'billing_information_pages',
		'calendar_event_exceptions',
		'calendar_event_locations',
		'calendar_event_products',
		'calendar_event_view_pages',
		'calendar_event_views_calendars_xref',
		'calendar_events',
		'calendar_events_calendar_event_locations_xref',
		'calendar_events_calendars_xref',
		'calendar_view_pages',
		'calendar_views_calendars_xref',
		'calendars',
		'cart_quote_items',
		'cart_quotes',
		'cart_recovery_touch',
		'catalog_detail_pages',
		'catalog_pages',
		'comment_likes',
		'comments',
		'commissions',
		'config',
		'config_text',
		'connect_accounts',
		'connect_apps',
		'consent_log',
		'contact_groups',
		'contact_groups_email_campaigns_xref',
		'contact_groups_sms_campaigns_xref',
		'contact_journey',
		'contact_scores',
		'contact_tax_exemptions',
		'contacts',
		'contacts_contact_groups_xref',
		'containers',
		'content_review',
		'cookies',
		'countries',
		'course',
		'course_lesson',
		'course_progress',
		'cregion',
		'currencies',
		'currency_rates',
		'custom_form_confirmation_pages',
		'custom_form_pages',
		'customer_rhythm',
		'dregion',
		'email_a_friend_pages',
		'email_campaign_profiles',
		'email_campaigns',
		'email_confirmations',
		'email_recipients',
		'erp_account_prices',
		'erp_account_transactions',
		'erp_accountant_packages',
		'erp_accounts',
		'erp_audit_log',
		'erp_bank_statement_lines',
		'erp_bank_statements',
		'erp_cash_accounts',
		'erp_cash_transactions',
		'erp_cheques',
		'erp_cost_rates',
		'erp_document_mails',
		'erp_document_series',
		'erp_edoc_accounts',
		'erp_edoc_inbox',
		'erp_edoc_log',
		'erp_edoc_providers',
		'erp_edoc_queue',
		'erp_expense_categories',
		'erp_expense_recurrences',
		'erp_expenses',
		'erp_export_log',
		'erp_invoice_items',
		'erp_invoice_recurrences',
		'erp_invoices',
		'erp_make_items',
		'erp_makes',
		'erp_order_costs',
		'erp_order_profit',
		'erp_parasut_log',
		'erp_product_costs',
		'erp_purchase_orders',
		'erp_quote_links',
		'erp_quote_templates',
		'erp_quotes',
		'erp_reconciliation_log',
		'erp_settlements',
		'erp_signatures',
		'erp_stock_count_items',
		'erp_stock_counts',
		'erp_stock_days',
		'erp_stock_minimums',
		'erp_stock_moves',
		'erp_stock_plan',
		'erp_waybill_items',
		'erp_waybills',
		'event_ticket_checkins',
		'event_tickets',
		'excluded_transit_dates',
		'experiment_hourly',
		'experiment_variants',
		'experiments',
		'express_order_pages',
		'feedback_responses',
		'feedback_surveys',
		'file_translation',
		'file_versions',
		'files',
		'folder',
		'folder_view_pages',
		'form_data',
		'form_field_options',
		'form_fields',
		'form_signatures',
		'form_item_view_pages',
		'form_list_view_browse_fields',
		'form_list_view_filters',
		'form_list_view_pages',
		'form_view_directories_form_list_views_xref',
		'form_view_directory_pages',
		'forms',
		'gift_cards',
		'import_items',
		'imports',
		'kb_votes',
		'key_codes',
		'launch_summary_lines',
		'lead_browsers',
		'lead_visits',
		'log',
		'login_regions',
		'mail_bounces',
		'mail_outbox',
		'market_countries',
		'marketplace_accounts',
		'marketplace_categories',
		'marketplace_category_attributes',
		'marketplace_category_map',
		'marketplace_order_map',
		'marketplace_price_log',
		'marketplace_price_rules',
		'marketplace_price_state',
		'marketplace_product_map',
		'marketplace_remote_products',
		'markets',
		'market_prices',
		'marketplace_sync_queue',
		'membership_activations',
		'menu_items',
		'menus',
		'messages',
		'next_order_number',
		'not_found_log',
		'site_search_daily',
		'auto_dialog_daily',
		'ai_fetch_daily',
		'ap_blocks',
		'ap_followers',
		'ap_outbox',
		'ap_reactions',
		'booking_resource_uses',
		'booking_resources',
		'booking_service_resources',
		'booking_services',
		'booking_staff',
		'bookings',
		'oauth_clients',
		'oauth_codes',
		'offer_actions',
		'offer_actions_shipping_methods_xref',
		'offer_conditions',
		'offer_rules',
		'offer_rules_products_xref',
		'offers',
		'offers_offer_actions_xref',
		'opt_in',
		'order_documents',
		'order_form_pages',
		'order_item_gift_cards',
		'order_item_proofs',
		'order_items',
		'order_packs',
		'order_preview_pages',
		'order_receipt_pages',
		'order_refund_attempts',
		'order_report_filters',
		'order_reports',
		'order_return_item_parts',
		'order_return_items',
		'order_returns',
		'order_tax_parts',
		'order_withdrawal_items',
		'order_withdrawals',
		'orders',
		'page',
		'page_bundle',
		'page_bundle_item',
		'page_click_daily',
		'page_vitals_hourly',
		'photo_gallery_pages',
		'pick_wave_orders',
		'pick_waves',
		'pregion',
		'preview_styles',
		'privacy_requests',
		'product_attribute_options',
		'product_attributes',
		'product_bins',
		'product_groups',
		'product_groups_attributes_xref',
		'products_images_xref',
		'product_groups_images_xref',
		'product_price_history',
		'product_stock',
		'product_submit_form_fields',
		'products',
		'push_subscriptions',
		'push_queue',
		'products_attributes_xref',
		'products_groups_xref',
		'products_zones_xref',
		'recurring_commission_profiles',
		'referral_sources',
		'remaining_reservation_spots',
		'search_items',
		'search_results_pages',
		'ship_date_adjustments',
		'ship_tos',
		'shipping_address_and_arrival_pages',
		'shipping_cutoffs',
		'shipping_delivery_dates',
		'shipping_method_pages',
		'shipping_methods',
		'shipping_methods_zones_xref',
		'shipping_rates',
		'shipping_tracking_numbers',
		'shopping_cart_pages',
		'short_links',
		'site_push_message',
		'site_push_queue',
		'site_push_subscription',
		'site_push_watch',
		'sms_campaigns',
		'sms_outbox',
		'states',
		'stock_locations',
		'stock_holds',
		'stock_moves',
		'stock_notify',
		'style',
		'submitted_form_info',
		'submitted_form_view_stats',
		'submitted_form_views',
		'subscription_events',
		'subscriptions',
		'supplier_feed_items',
		'supplier_feed_runs',
		'supplier_feeds',
		'system_style_cells',
		'system_theme_css_rules',
		'tag_cloud_keywords',
		'tag_cloud_keywords_xref',
		'target_options',
		'tax_zone_taxes',
		'tax_zones',
		'tax_zones_countries_xref',
		'tax_zones_states_xref',
		'talks',
		'update_address_book_pages',
		'user',
		'user_identities',
		'user_mfa',
		'user_mfa_recovery',
		'user_passkeys',
		'users_ad_regions_xref',
		'users_calendars_xref',
		'users_common_regions_xref',
		'users_contact_groups_xref',
		'users_menus_xref',
		'users_messages_xref',
		'users_shared_components_xref',
		'verified_shipping_addresses',
		'visitor_report_filters',
		'visitor_reports',
		'visitors',
		'volunteer_documents',
		'volunteer_programmes',
		'volunteer_shifts',
		'volunteer_signups',
		'volunteers',
		'waiting_desks',
		'waiting_places',
		'waiting_tickets',
		'watchers',
		'whatsapp_outbox',
		'whatsapp_templates',
		'whatsapp_inbox',
		'wishlist_items',
		'zones',
		'zones_countries_xref',
		'zones_states_xref',
		'dashboard',
		'dashboard_layout',
		'notifications',
		'notification_reads',
		'iyzipay_3ds_state',
		'order_refunds',
		'product_barcodes',
		'product_bundle_items',
		'order_item_components',
		'erp_invoice_item_components',
		'erp_invoice_tax_parts',
		'shared_components',
		'perf_log',
		'perf_stats',
		'waf_bot_ranges',
		'waf_log',
		'waf_rate',
		'waf_ip_reputation',
		'chat_conversations',
		'chat_messages',
		'ws_profiles',
		'ws_departments',
		'ws_department_members',
		'ws_channels',
		'ws_channel_members',
		'ws_messages',
		'ws_refs',
		'ws_tasks',
		'ws_task_assignees',
		'ws_events',
		'ws_event_people',
		'ws_inbox',
		'ws_inbox_deleted',
		'ws_reactions',
		'ws_checks',
		'ws_polls',
		'ws_poll_options',
		'ws_poll_votes',
		'ws_task_checks',
		'ws_task_notes',
		'ws_task_recurrences',
		'ws_holiday_feeds',
		'ws_ai_requests',
		'ws_ai_drafts',
		'ws_ai_changes',
		'ws_notes',
		'ws_note_shares',
		'ws_note_versions',
		'ws_note_deletions',
		'ws_note_sources',
		'ws_note_groups',
		'ws_note_places',
		'ws_note_group_shares',
		'ws_note_locks',
		'ws_agents',
		'ws_agents_deleted',
		'ws_channel_agents',
		'ws_channel_memory',
		'ws_channel_links',
		'ws_channel_link_deliveries',
		'ws_app_answers',
		'ws_app_commands',
		'ws_voice',
		'ws_file_edits',
		'ws_message_hides',
		'ws_scheduled_actions',
		'ws_scheduled_runs',
		'ws_channel_eras',
		'ws_channel_groups',
		'ws_channel_group_access',
		'ws_scheduled_queue',
		'ws_scheduled_notices',
		'ws_message_quotes',
		'ws_message_forwards',
		'ws_link_previews',
		'ws_blocks',
		'ws_guests',
		'ws_guest_sessions',
		'ws_calls',
		'ws_call_members',
		'ws_call_signals',
		'ws_threads',
		'ws_thread_copies',
		'ws_events_in',
		'ws_templates',
		'ws_task_time',
		'ws_time_rates',
		'ws_standing_leaves',
		'ws_site_keepers',
		'ws_site_keeper_wakes',
		'ws_task_links',
		'ws_labels',
		'ws_task_labels',
		'ws_channel_task_fields',
		'ws_assistant_memory_choices',
		'ws_approvals',
		'ws_approval_people',
		'ws_approval_guests',
		'ws_share_links',
		'ws_approval_agents',
		'ws_agent_feedback',
		'ws_highlights',
		'ws_status_updates',
		'ws_checkins',
		'ws_checkin_answers',
		'ws_ack_requests',
		'ws_acks',
		'ws_calendar_feeds',
		'ws_mcp_servers',
		'ws_mcp_calls',
		'ws_flows',
		'ws_flow_versions',
		'ws_flow_runs',
		'ws_flow_run_steps',
		'ws_flow_variables',
		'ws_flow_shares',
		'ws_assist_jobs',
		'ws_assist_items',
		'ws_channel_stages',
		'ws_wtables',
		'ws_wtable_columns',
		'ws_wtable_rows',
		'ws_wtable_shares',
		'ws_wtable_site_people',
		'ws_wtable_row_bin',
		'ws_canvas_tables',
		'ws_canvas_consents',
		'ws_canvas_parts',
		'ws_mail_blocks',
		'ws_mail_boxes',
		'ws_mail_conversations',
		'ws_mail_items',
		'ws_mail_reads',
		'ws_mail_reminders',
		'ws_saved_replies',
		'ws_personal_plans',
		'ws_personal_plan_steps',
		'ws_personal_plan_people',
		'ws_roadmap_templates',
		'ws_roadmap_template_steps',
		'ws_personal_plan_skips',
		'ws_flow_templates',
		'cron_runs',
		'recycle_bin',
		'seo_issue',
		'seo_link',
		'seo_record',
		'seo_search_daily',
		'visitor_stats_hourly',
		'visitor_content_hourly',
		'visitor_stats_daily',
		'visitor_texts',
		'local_sale_history',
		'local_sale_history_items',
		'designer_presence',
		'designer_page_lock',
		'design_proposals',
		'design_template',
		'site_languages',
		'translation_strings',
		'translations',
		'translation_uses',
		'translation_jobs',
		'translation_job_items',
		'translation_glossary',
		'page_translations',
		'page_item_translations',
		'page_drafts',
		'page_revisions',
		'record_likes',
		'record_revisions',
		'shipment_labels',
		'shipment_problems',
		'prototype_links',
		'prototype_comments',
		'prototype_verdicts',
		'security_finding',
		'form_old_address',
		'form_old_file',
	);

}
