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

// The second request of an installation made with a design template. It runs as the site does
// (init.php), which this screen never is, so it is handed over before anything of the installer
// is defined. See includes/install_design_template.php.
if ((isset($_GET['install_action'])) && ($_GET['install_action'] === 'design_template')) {

	define('PG_INSTALL_DESIGN_TEMPLATE', true);

	require(dirname(__FILE__) . '/../includes/install_design_template.php');

	exit();

}

// "Set up your site" on a new installation's last screen. It signs in as the site does
// (init.php), so it is handed over the same way. See includes/install_first_sign_in.php.
if ((isset($_GET['install_action'])) && ($_GET['install_action'] === 'first_sign_in')) {

	define('PG_INSTALL_FIRST_SIGN_IN', true);

	require(dirname(__FILE__) . '/../includes/install_first_sign_in.php');

	exit();

}

// If an admin has not specifically requested that error reporting not be set by PineGrap, then
// set error_reporting to what is generally best for PineGrap. Don't show PHP notices, strict,
// and deprecated messages. E_DEPRECATED is only available in newer PHP versions.  We allow
// an admin to disable this by setting SET_ERROR_REPORTING to false in config.php, because in
// PHP 7.2+, PHP is showing more warnings, so an admin might not want PineGrap to control this.
if (!defined('SET_ERROR_REPORTING') or SET_ERROR_REPORTING) {
    if (defined('E_DEPRECATED')) {
        ini_set('error_reporting', E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    } else {
        ini_set('error_reporting', E_ALL & ~E_NOTICE);
    }
}


ini_set('max_execution_time', '9999');
ini_set('default_charset', 'utf-8');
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

// php install/index.php install: a starter site installed without the screen, from the
// PG_INSTALL_* environment variables (includes/install_cli.php). The fields the screen would
// post are filled in before anything reads them, the installation below runs as the screen's
// does, and its steps are printed as lines of text.
$install_cli = false;

if ((PHP_SAPI === 'cli') && (isset($argv[1])) && ($argv[1] == 'automated_upgrade')) {

	$automated_upgrade = true;

	$automated_upgrade_via = 'cli';

} elseif ((PHP_SAPI === 'cli') && (isset($argv[1])) && ($argv[1] == 'install')) {

	$install_cli = true;

} elseif ((isset($_REQUEST['automated_upgrade'])) && ($_REQUEST['automated_upgrade'] == 'true')) {

	$automated_upgrade_requested = true;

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
define('URL_SCHEME', $protocol);

//if there is no config file, create one.
if (!file_exists(dirname(__FILE__) . '/../data/config.php')) {
    // create data directory if it does not exist
    if (!is_dir(dirname(__FILE__) . '/../data')) {
        mkdir(dirname(__FILE__) . '/../data', 0755, true);
    }
    $file_config = fopen(dirname(__FILE__) . '/../data/config.php','w');
    if ($file_config !== false) {
        fwrite($file_config, '<?php ?>');
        fclose($file_config);
    }
}
require (dirname(__FILE__) . '/../data/config.php');

// The installation from the command line reads its variables now: the language, the address
// and the database a data/config.php names are needed by what follows.
if ($install_cli == true) {

	require(dirname(__FILE__) . '/../includes/install_cli.php');

	$install_cli_starter_sites = array();

	foreach (get_available_starter_sites() as $install_cli_starter_site) {

		$install_cli_starter_sites[$install_cli_starter_site['folder']] = $install_cli_starter_site['language'];

	}

	install_cli_begin($install_cli_starter_sites);

}


$output_enforcement ='';
// check if user request a language with url




// The panel's languages, read before functions.php loads.
require_once(dirname(__FILE__) . '/../includes/fn/software_languages.php');

// The browser's first offered language (pg_software_languages()), else English.
function dedect_user_language(){
	return pg_software_language_from_header($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '', dirname(__FILE__) . '/../includes/local');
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

	print $progress_contents;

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
require (dirname(__FILE__) . '/../functions.php');

// The "Site name" field of the Administrator step.
require_once(dirname(__FILE__) . '/../includes/fn/install_first_day.php');

// The last steps a new installation owes until a door that finishes its versions runs them.
require_once(dirname(__FILE__) . '/../includes/fn/install_owed.php');

// The firewall's functions, which the sign-in throttle counts with: the unlock form below
// goes through pg_login_throttle_guard() and pg_login_record_failure() like the sign-in
// screen, and without these pg_login_throttle_ready() is false and neither of them counts
// or locks anything.  Only loaded: the firewall itself (waf_run()) does not run on this
// screen.
require_once (dirname(__FILE__) . '/../waf.php');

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

		ini_set('session.cookie_secure', true);

	}

	// If PHP version is greater or equal to 5.2.0 then
	// set the session cookie so that it is not available through JavaScript.
	// This prevents various hacking methods.
	if (version_compare(PHP_VERSION, '5.2.0', '>=') == true) {

		ini_set('session.cookie_httponly', true);

	}

	session_start();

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
// the hash of the key is written. Returns '' when the note cannot be written.
function write_install_design_template_note($template_id, $language, $starters, $user_id, $look = '', $palette = '') {

	$path = dirname(__FILE__) . '/../data/temp/install_design_template.json';

	if (!is_dir(dirname($path))) {

		@mkdir(dirname($path), 0755, true);

	}

	// a note an earlier installation left behind is of no use to this one
	@unlink($path . '.running');

	$key = bin2hex(random_bytes(16));

	$note = array(
		'key' => hash('sha256', $key),
		'template' => $template_id,
		'language' => $language,
		'user_id' => (int) $user_id,
		'look' => $look,
		'palette' => $palette,
		'starters' => $starters,
		'created' => time()
	);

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

		if (isset($starter_site_folders[$entry])) {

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
			'installable' => pg_backup_folder_complete($directory_path . $entry),

			'problem' => file_exists($directory_path . $entry . '/sql.sql') ? lang('the backup was not finished') : lang('no database file')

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

	global $install_progress_file;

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
		(array) @glob(dirname(__FILE__) . '/../data/install_progress_*.json'));

	foreach ($old_files as $old_file) {

		if ((@filemtime($old_file) + 3600) < time()) {

			@unlink($old_file);

		}

	}

	$install_progress_file = $directory_path . '/install_progress_' . $progress_id . '.json';

	@file_put_contents($install_progress_file, '{"steps":[],"done":false}', LOCK_EX);

}

// Writes everything that has happened so far into that file.
function write_install_progress_file($done = false) {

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

// Returns the newest section of the changelog.
function get_install_changelog() {

	$sections = get_install_changelog_sections();

	if (count($sections) == 0) {

		return false;

	}

	foreach ($sections as $section) {

		return $section;

	}

	return false;

}

// Returns what the changelog says about the database changes of a version, so the upgrade screen can
// tell the administrator what every step does.  Empty when the version does not say anything.
function get_install_schema_note($version_number) {

	$sections = get_install_changelog_sections();

	if (!isset($sections[$version_number])) {

		return '';

	}

	foreach ($sections[$version_number]['entries'] as $entry) {

		$tag = mb_strtoupper($entry['tag']);

		if (($tag == 'ŞEMA') || ($tag == 'SEMA') || ($tag == 'SCHEMA') || ($tag == 'SCHEME')) {

			return get_install_short_text($entry['text'], 150);

		}

	}

	return '';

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
include_once (dirname(__FILE__) . '/../liveform.class.php');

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

	exit(lang('It appears that a site may already be installed here.  If you want to reinstall please remove all content from the config.php file and then refresh this page.'));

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
	// this session was given, gets past the lock (pg_restore_upgrade_continues()); no other
	// action, and nothing after the last step or after the window.
	if (($install_site_exists == true) && ($automated_upgrade == false) && ($install_cli == false)
		&& ($_SERVER['REQUEST_METHOD'] == 'POST') && (isset($_POST['submit'])) && (isset($_POST['restore_id']))
		&& (!isset($_REQUEST['install_action'])) && ((!isset($_POST['install_type'])) || ($_POST['install_type'] === 'install') || ($_POST['install_type'] === ''))) {

		$install_upgrade_continues = pg_restore_upgrade_continues(
			pg_restore_state_read(),
			$_POST['restore_id'],
			(isset($_SESSION['software']['install']['continue_id'])) ? $_SESSION['software']['install']['continue_id'] : '',
			time());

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
if (($install_locked == true) && (isset($_POST['install_action'])) && (in_array($_POST['install_action'], array('upgrade_step', 'backup_database')))) {

	set_response_code(403);

	header('Content-Type: application/json; charset=utf-8');

	print json_encode(array('ok' => false, 'session' => true, 'error' => lang('Sorry, we could not accept your request because it appears that your session expired.')));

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

	$output_upgrade_preflight = '';

	// shown when the version in the database cannot be matched to this package
	$output_version_warning = '';

	// set when the database already holds a Pinegrap site, so the screen says so before any step
	$install_site_exists = false;

	// what an installation that was cut before its last steps had applied when it is opened again
	$output_install_owed = '';

	// set on the run that applied those owed steps: the screen then shows only that result
	$install_owed_result = false;
	$output_submit_button_value = 'Install';
	$output_submit_button_label = lang('Start the installation');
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

					$output_version_warning = '
					<div class="alert theme-danger d-flex gap-3 mt-5">
						<i class="bi bi-exclamation-octagon-fill"></i>
						<div>' . lang(array(
							'string' => 'The version in the database ({var:1}) is not part of this package, so the upgrade is not offered. Correct the version in the config table, or install the site again.',
							'vars' => h($database_version)
						)) . '</div>
					</div>';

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

						$upgrade_version_icon = 'bi-check-lg fg-success';

						$upgrade_version_note = lang('no database change');

						if ((install_migration_file($upgrade_version['number']) != '') || (function_exists($upgrade_function_name))) {

							$upgrade_touches_database = true;

							$upgrade_version_icon = 'bi-database fg-warning';

							$upgrade_version_note = lang('the database is updated');

							$upgrade_schema_note = get_install_schema_note($upgrade_version['number']);

							if ($upgrade_schema_note != '') {

								$upgrade_version_note = $upgrade_schema_note;

							}

						}

						$output_upgrade_versions .= '
						<div class="d-flex gap-3 py-1 small align-items-start">
							<i class="bi ' . $upgrade_version_icon . '" style="margin-top:.2rem;"></i>
							<div><b>' . h($upgrade_version['number']) . '</b> <span class="fg-secondary">— ' . h($upgrade_version_note) . '</span></div>
						</div>';

					}

					// What this server looks like before the first step: the privileges of the database
					// user, the large tables the pending versions rewrite, a run that is still going,
					// what the last run left behind, and room for a backup.  Nothing here stops the
					// upgrade; it says what is likely to go wrong while something can still be done.
					$upgrade_preflight = install_preflight($versions, $database_version_key);

					$output_upgrade_preflight_rows = '';

					foreach ($upgrade_preflight['checks'] as $upgrade_check) {

						$upgrade_check_icon = 'bi-check-lg fg-success';

						if ($upgrade_check['state'] == 'warning') {

							$upgrade_check_icon = 'bi-exclamation-triangle fg-warning';

						} elseif ($upgrade_check['state'] == 'error') {

							$upgrade_check_icon = 'bi-x-lg fg-danger';

						} elseif ($upgrade_check['state'] == 'info') {

							$upgrade_check_icon = 'bi-info-circle fg-secondary';

						}

						$upgrade_check_detail = '';

						if ($upgrade_check['detail'] != '') {

							$upgrade_check_detail = '<div class="small fg-secondary" style="padding-left:1.6rem;line-height:1.4;">' . h($upgrade_check['detail']) . '</div>';

						}

						$output_upgrade_preflight_rows .= '
						<div class="d-flex align-items-center gap-3 py-1 small">
							<i class="bi ' . $upgrade_check_icon . '"></i>
							<span class="text-nowrap">' . h($upgrade_check['label']) . '</span>
							<span class="ms-auto fg-secondary font-monospace text-end">' . h($upgrade_check['value']) . '</span>
						</div>' . $upgrade_check_detail;

					}

					// the backup is written from here when the server can do it
					$output_upgrade_backup = '';

					if ($upgrade_preflight['backup_available'] == true) {

						$output_upgrade_backup = '
						<div class="d-flex flex-wrap align-items-center gap-3 mt-3" id="pg_upgrade_backup_row">
							<button type="button" class="btn btn-outline theme-primary btn-sm" id="pg_upgrade_backup"><i class="bi bi-download me-1"></i>' . lang('Back up the database now') . '</button>
							<span class="small fg-secondary" id="pg_upgrade_backup_result">' . lang('Writes sql.sql into a pre_upgrade folder under data/backups, which this screen can restore later.') . '</span>
						</div>';

					}

					$output_upgrade_preflight = '
					<div class="mt-5 pt-5 border-top" id="pg_upgrade_preflight">
						<div class="small text-uppercase fw-bold fg-secondary mb-1">' . lang('Before you start') . '</div>
						' . $output_upgrade_preflight_rows . $output_upgrade_backup . '
					</div>';

					// a run that stopped at one of the pending versions is continued, not started
					if ($upgrade_preflight['last'] !== null) {

						$output_upgrade_button_label = lang('Continue the upgrade');

						$output_submit_button_label = $output_upgrade_button_label;

					}

					// what has been added to the software since the version that is installed here
					$output_upgrade_changelog = '';

					$output_upgrade_changelog_rows = '';

					foreach (get_install_changelog_sections() as $changelog_section) {

						$changelog_section_key = get_version_key($changelog_section['version'], $versions);

						if (($changelog_section_key === false) || ($changelog_section_key <= $database_version_key)) {

							continue;

						}

						$changelog_section_summary = '';

						// A release written under topic headings is summarised by the
						// headings themselves.  One sentence lifted out of sixty entries
						// is not a summary of that release - it is whichever entry
						// happened to be typed first - and the areas it touched are what
						// an operator deciding whether to upgrade actually wants.
						// Counted, not just listed: the four areas the release actually
						// weighs most in are a better answer than the four that happen to
						// come first in the file.
						$changelog_section_groups = array();

						foreach ($changelog_section['entries'] as $changelog_section_entry) {

							$changelog_entry_group = isset($changelog_section_entry['group']) ? trim($changelog_section_entry['group']) : '';

							if ($changelog_entry_group == '') {

								continue;

							}

							if (!isset($changelog_section_groups[$changelog_entry_group])) {

								$changelog_section_groups[$changelog_entry_group] = 0;

							}

							$changelog_section_groups[$changelog_entry_group]++;

						}

						if (count($changelog_section_groups) > 1) {

							arsort($changelog_section_groups);

							$changelog_section_named = array_slice(array_keys($changelog_section_groups), 0, 4);

							// Left in the capitals the file writes them in: mbstring has no
							// Turkish casing, and MB_CASE_TITLE turns "İ" into an "i" with a
							// separate dot above it.
							// Joined with a middot rather than a comma: a heading can carry
							// its own comma ("Oturum, hesap ve güvenlik") and a comma-joined
							// list of those reads as one long run-on.
							$changelog_section_summary = implode(' · ', $changelog_section_named);

							if (count($changelog_section_groups) > count($changelog_section_named)) {

								$changelog_section_summary .= ' ' . lang(array(
									'string' => 'and {var:1} more areas',
									'vars' => (count($changelog_section_groups) - count($changelog_section_named))));

							}

						}

						// A version with no headings - every release before this one -
						// keeps the old summary: its first new-feature entry.
						if ($changelog_section_summary == '') {

							foreach ($changelog_section['entries'] as $changelog_section_entry) {

								$changelog_section_tag = mb_strtoupper($changelog_section_entry['tag']);

								if (($changelog_section_tag == 'YENİ') || ($changelog_section_tag == 'NEW')) {

									$changelog_section_summary = get_install_short_text($changelog_section_entry['text'], 120);

									break;

								}

							}

						}

						if ($changelog_section_summary == '') {

							$changelog_section_summary = get_install_short_text($changelog_section['entries'][0]['text'], 120);

						}

						$output_upgrade_changelog_rows .= '
						<div class="d-flex gap-3 py-3 border-bottom border-1">
							<span class="badge theme-primary pg-tag">' . h($changelog_section['version']) . '</span>
							<div class="small">' . h($changelog_section_summary) . '</div>
						</div>';

					}

					if ($output_upgrade_changelog_rows != '') {

						$output_upgrade_changelog = '
						<div class="card mb-7">
							<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
								<i class="bi bi-star me-3"></i>' . lang(array('string' => 'Added since {var:1}', 'vars' => $database_version)) . '
							</div>
							<div class="card-body pt-0">
								<div class="pg-changelog">' . $output_upgrade_changelog_rows . '</div>
							</div>
						</div>';

					}

					$output_upgrade_warning = '
					<div class="alert theme-primary d-flex gap-3 mt-5 mb-0">
						<i class="bi bi-info-circle"></i>
						<div>' . lang('This upgrade does not change your database. Your pages, files and settings stay exactly as they are.') . '</div>
					</div>';

					if ($upgrade_touches_database == true) {

						$output_upgrade_warning = '
					<div class="alert theme-warning d-flex gap-3 mt-5 mb-0">
						<i class="bi bi-exclamation-triangle"></i>
						<div>' . lang('This version touches your database. It is recommended that you make a backup from the Backups area of the File Manager before you upgrade.') . '</div>
					</div>';

					}

					// An update whose upgrade failed leaves the code ahead of the database, and every
					// panel screen, Repair Software included, sends the administrator here. The
					// archive the update took of the old files is offered here, so the old version
					// can be put back without the panel (output_install_update_rollback()).
					$output_upgrade_rollback = '';

					$upgrade_rollback_offers = pg_hosted() ? array() : pg_update_rollback_offers(pg_update_backup_list(), $database_version);

					if ($upgrade_rollback_offers) {

						$output_upgrade_rollback_rows = '';

						foreach ($upgrade_rollback_offers as $upgrade_rollback_index => $upgrade_rollback_offer) {

							$output_upgrade_rollback_rows .= '
										<label class="pg-source pg-mode-card mb-3" for="update_rollback_' . $upgrade_rollback_index . '">
											<input type="radio" class="radio mt-1" name="update_rollback_name" id="update_rollback_' . $upgrade_rollback_index . '" value="' . h($upgrade_rollback_offer['name']) . '"' . (($upgrade_rollback_index == 0) ? ' checked' : '') . '>
											<div class="flex-grow-1">
												<div class="fw-semibold">' . h(lang(array('string' => 'Version {var:1}', 'vars' => array($upgrade_rollback_offer['version'])))) . '</div>
												<div class="small fg-secondary">' . h(date('d.m.Y H:i', (int) $upgrade_rollback_offer['created'])) . ' · ' . h($upgrade_rollback_offer['name']) . '</div>
											</div>
										</label>';

						}

						$output_upgrade_rollback = '
								<div class="card mb-7" id="pg_update_rollback">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										<i class="bi bi-arrow-counterclockwise me-3"></i>' . lang('Roll back the update') . '
									</div>
									<div class="card-body">
										<p class="fg-secondary">' . lang('The update took a copy of the files it replaced. If the upgrade fails, put them back and the site runs on its earlier version again. The database is not changed.') . '</p>
										' . $output_upgrade_rollback_rows . '
										<button type="submit" class="pg-button mt-2" name="install_action" value="update_rollback" formnovalidate><i class="bi bi-arrow-counterclockwise me-1"></i>' . lang('Roll back the update') . '</button>
									</div>
								</div>';

					}

					$output_upgrade ='
					<div class="col-12" id="pg_upgrade_panel">
						<div class="d-flex flex-wrap align-items-center gap-5 pt-5 pb-3">
							<span class="pg-install-logo" style="--pg-logo-h: 50px;">' . pg_logo_markup('-in1') . '</span>
							<div class="flex-grow-1" style="min-width:16rem;">
								<h1 class="h3 mb-1">' . lang('A new version is ready') . '</h1>
								<p class="fg-secondary mb-0">' . lang('The content of your site stays where it is. The upgrade only updates the database schema and the software files.') . '</p>
							</div>
						</div>
						<div class="pg-wizard-grid pg-upgrade-grid">
							<div class="pg-panels">
								<div class="card mb-7">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										<i class="bi bi-arrow-up-circle me-3"></i>' . lang('Software upgrade') . '
									</div>
									<div class="card-body">
										<p class="fg-secondary">' . lang('Every step between the version on this server and the version of this package is applied in order.') . '</p>
										<div class="d-flex align-items-center flex-wrap gap-3 mb-5">
											<span class="badge rounded-pill theme-secondary" style="font-size:.95rem;padding:.4rem .8rem;">' . h($database_version) . '</span>
											<i class="bi bi-arrow-right fg-secondary"></i>
											<span class="badge rounded-pill theme-primary" style="font-size:.95rem;padding:.4rem .8rem;">' . h($software_version) . '</span>
											<span class="small fg-secondary ms-1">' . lang(array('string' => '{var:1} versions are applied', 'vars' => $upgrade_version_count)) . '</span>
										</div>
										' . $output_upgrade_versions . $output_upgrade_preflight . $output_upgrade_warning . '
										<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-5" id="pg_upgrade_actions">
											<a class="btn btn-outline theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/"><i class="bi bi-arrow-left me-1"></i>' . lang('Give up') . '</a>
										</div>
										<div id="pg_upgrade_run"></div>
										' . $liveform->output_field(array(
											'type' => 'radio',
											'name' => 'install_type',
											'id' => 'upgrade',
											'value' => 'upgrade',
											'class' => 'radio d-none'
										)) . '
									</div>
								</div>
								' . $output_upgrade_rollback . '
								<div class="card mb-7">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-danger fw-bold">
										<i class="bi bi-exclamation-triangle me-3"></i>' . lang('If you want to reinstall instead') . '
									</div>
									<div class="card-body">
										<div class="pg-source pg-mode-card mb-0" id="pg_install_mode_card">
											<span class="pg-radio"></span>
											<div class="flex-grow-1">
												<div class="fw-semibold">' . lang(array('string'=>'Install version {var:1} and replace existing site','vars'=>$software_version)) . '</div>
												<div class="small fg-secondary">' . lang('All site data is permanently deleted. This option asks for a written confirmation.') . '</div>
												' . $liveform->output_field(array(
													'type' => 'radio',
													'name' => 'install_type',
													'id' => 'install',
													'value' => 'install',
													'class' => 'radio radio d-none'
												)) . '
											</div>
										</div>
									</div>
								</div>
							</div>
							<aside class="pg-side">' . $output_upgrade_changelog . '</aside>
						</div>
					</div>';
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
	$reinstallation_verification_class = ' d-none';

	if (!empty($_SESSION['software']['install']['reinstall'])) {

		$reinstallation_verification_class = '';

	}

	$reinstallation_verification ='
		<div class="pg-danger-panel d-flex gap-3 align-items-start' . $reinstallation_verification_class . '" id="pg_reinstall_box">
			<i class="bi bi-exclamation-octagon-fill fg-danger"></i>
			<div class="flex-grow-1">
				<div class="fw-semibold">' . lang('A site already exists in this database') . '</div>
				<div class="small fg-secondary">' . lang('The installation permanently deletes everything that belongs to it: pages, files, styles and products.') . '</div>
				<div class="form-field mt-3">
					' . $liveform->output_field(array(
						'type' => 'hidden',
						'name' => 'reinstall_software'
					)) . $liveform->output_field(array(
						'type' => 'checkbox',
						'name' => 'reinstall_software',
						'id' => 'reinstall_software',
						'value' => '1',
						'class' => 'check'
					)) . '
					<label class="small" for="reinstall_software">' . lang('Reinstall anyway and delete the data') . '</label>
				</div>
				<div class="small fg-danger mt-1 d-none" id="pg_reinstall_message" role="alert">' . lang('Please verify that you want to reinstall.') . '</div>
			</div>
		</div>';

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

	$output_restore_unfinished = '';

	if ($install_unfinished_restore !== null) {

		$install_unfinished_restore_id = $install_unfinished_restore['id'];

		if (($install_selected_folder == '') && (is_file(pg_restore_source_path($install_unfinished_restore['folder'])))) {

			$install_selected_folder = $install_unfinished_restore['folder'];

			$install_source_type = 'backup';

			$liveform->assign_field_value('install_from_folder', $install_selected_folder);

		}

		$output_restore_unfinished = '
		<div class="alert theme-warning d-flex gap-3 align-items-start">
			<i class="bi bi-hourglass-split"></i>
			<div class="flex-grow-1">
				<b>' . lang('An unfinished restore') . '</b>
				<div class="small">' . h(lang(array('string' => '{var:1} · {var:2} · last step {var:3}', 'vars' => array($install_unfinished_restore['folder'], pg_restore_progress_text($install_unfinished_restore), date('d.m.Y H:i', (int) $install_unfinished_restore['updated']))))) . '</div>
				<div class="small mt-1">' . lang('The site still runs on its own tables. Choose the same backup and start the installation to continue where it stopped, or discard what was loaded.') . '</div>
				<button type="submit" class="btn btn-sm btn-outline theme-danger mt-3" name="install_action" value="restore_discard" formnovalidate><i class="bi bi-trash me-1"></i>' . lang('Discard') . '</button>
			</div>
		</div>';

	}

	// The upload field is only offered when the screen was unlocked, which can only happen when a
	// site exists in the database and an administrator authenticated on the lock screen.  On a
	// server that has no site yet we never offer a public upload.
	$install_upload_allowed = $install_site_exists;

	// prepare the starter sites
	$output_starter_sites = '';

	$starter_site_number = 0;

	foreach ($install_starter_sites as $starter_site) {

		$starter_site_number++;

		$output_starter_site_selected = '';

		if (($install_source_type == 'starter') && (($install_selected_folder == $starter_site['folder']) || ($install_selected_folder == ''))) {

			$output_starter_site_selected = ' selected';

			// only the first matching starter site is selected
			$install_selected_folder = $starter_site['folder'];

		}

		$output_starter_sites .= '
		<div class="pg-source' . $output_starter_site_selected . '" data-source="starter" data-folder="' . h($starter_site['folder']) . '" data-language="' . h($starter_site['language']) . '">
			<input type="radio" class="visually-hidden pg-choice-input" name="pg_source_choice" value="starter" aria-labelledby="pg_source_starter_' . $starter_site_number . '"' . (($output_starter_site_selected != '') ? ' checked' : '') . '>
			<span class="pg-radio"></span>
			<div class="flex-grow-1">
				<div class="fw-semibold" id="pg_source_starter_' . $starter_site_number . '"><i class="bi bi-star me-1 fg-primary"></i>' . lang(array('string' => '{var:1} starter site', 'vars' => $starter_site['label'])) . '</div>
				<div class="small fg-secondary">' . lang('Sample pages, a ready made design and content are installed.') . ' <span class="font-monospace">' . h($starter_site['folder']) . '</span></div>
			</div>
		</div>';

	}

	// prepare the backups that are on the server
	$output_backup_options = '';

	foreach ($install_backups as $backup) {

		$output_backup_selected = '';

		if (($install_source_type == 'backup') && ($install_selected_folder == $backup['folder'])) {

			$output_backup_selected = ' selected="selected"';

		}

		$output_backup_label = $backup['folder'];

		if ($backup['modified'] != false) {

			$output_backup_label .= ' · ' . date('d.m.Y H:i', $backup['modified']);

		}

		if ($backup['installable'] == false) {

			$output_backup_label .= ' · ' . $backup['problem'];

		}

		$output_backup_options .= '<option value="' . h($backup['folder']) . '"' . $output_backup_selected . '>' . h($output_backup_label) . '</option>';

	}

	$output_backup_source = '';

	if (count($install_backups) > 0) {

		$output_backup_source = '
		<div class="pg-source' . (($install_source_type == 'backup') ? ' selected' : '') . '" data-source="backup">
			<input type="radio" class="visually-hidden pg-choice-input" name="pg_source_choice" value="backup" aria-labelledby="pg_source_backup"' . (($install_source_type == 'backup') ? ' checked' : '') . '>
			<span class="pg-radio"></span>
			<div class="flex-grow-1">
				<div class="fw-semibold" id="pg_source_backup"><i class="bi bi-folder2-open me-1 fg-primary"></i>' . lang('A backup on the server') . ' <span class="badge theme-secondary">' . count($install_backups) . '</span></div>
				<div class="small fg-secondary">' . lang('The site is restored exactly as it was when the backup was made.') . '</div>
				<select class="form-control form-control-sm mt-3" id="pg_backup_select" aria-label="' . h(lang('A backup on the server')) . '">' . $output_backup_options . '</select>
			</div>
		</div>';

	}

	$output_source_warning = '';

	if ((count($install_starter_sites) == 0) && (count($install_backups) == 0)) {

		$output_source_warning = '
		<div class="alert theme-danger small d-flex gap-3">
			<i class="bi bi-exclamation-triangle"></i>
			<div>' . lang('There is nothing in the backups folder to install from. The starter sites are normally in the data/backups folder of the software.') . '</div>
		</div>';

	}

	$output_upload_source = '';

	// the upload area follows the group of source cards, it is not one of the choices
	$output_upload_area = '';

	if ($install_upload_allowed == true) {

		$output_upload_source = '
		<div class="pg-source" data-source="upload">
			<input type="radio" class="visually-hidden pg-choice-input" name="pg_source_choice" value="upload" aria-labelledby="pg_source_upload">
			<span class="pg-radio"></span>
			<div class="flex-grow-1">
				<div class="fw-semibold" id="pg_source_upload"><i class="bi bi-cloud-arrow-up me-1 fg-primary"></i>' . lang('Upload a backup from my computer') . '</div>
				<div class="small fg-secondary">' . lang('The archive is extracted into the backups folder and then appears in the list above.') . '</div>
			</div>
		</div>';

		$output_upload_area = '
		<div class="pg-drop d-none" id="pg_zip_area">
			<div class="mb-3"><i class="bi bi-file-earmark-zip fs-2xl fg-primary"></i></div>
			<div class="fw-semibold">' . lang('Upload a backup archive') . '</div>
			<div class="small fg-secondary mb-3">' . lang(array('string' => 'Only .zip files, and the server accepts at most {var:1}.', 'vars' => get_install_size_label(get_install_upload_limit()))) . '</div>
			<input type="file" name="backup_zip" id="backup_zip" accept=".zip,application/zip" class="form-control form-control-sm mb-3" data-limit="' . (int) get_install_upload_limit() . '">
			<div class="alert theme-danger small text-start d-none mb-3" id="pg_zip_too_large"></div>
			<button type="submit" class="btn btn-sm btn-outline theme-primary" name="submit_backup_zip" value="1"><i class="bi bi-upload me-1"></i>' . lang('Upload and Extract') . '</button>
			<div class="alert theme-warning small text-start mt-5 mb-0 d-flex gap-3">
				<i class="bi bi-shield-check"></i>
				<div>' . lang('The archive has to contain a folder with sql.sql inside it, otherwise nothing is extracted. Paths in the archive are trimmed, so a prepared file cannot write outside of the backups folder.') . '</div>
			</div>
		</div>';

	}
	else {

		$output_upload_area = '
		<div class="alert theme-secondary small d-flex gap-3 mt-5 mb-0">
			<i class="bi bi-info-circle"></i>
			<div>' . lang('To restore a backup that is not on this server yet, copy the backup folder or its .zip archive into the backups folder with FTP, or place the backup archive next to the download assistant and run it again.') . '</div>
		</div>';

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

	$install_design_templates = pg_design_templates();

	$install_design_selected = (string) $liveform->get_field_value('design_template');

	if (($install_design_selected != 'standard') && (!isset($install_design_templates[$install_design_selected]))) {

		$install_design_selected = (count($install_design_templates) > 0) ? key($install_design_templates) : 'standard';

	}

	// The designer's addresses in load order: its .min.js, or its sources one by one (development
	// mode, or the .min.js missing), loaded one after another by the design step.
	$output_designer_scripts = json_encode(array_values(pg_js_bundle_urls('assets/js/style_designer.min.js')), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

	$output_design_choices = '';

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

		$design_template_picture = pg_design_preview_address('install', array(
			'template' => $design_template['id'],
			'look' => $design_template_look,
			'palette' => $design_template_palette,
			'local' => $install_design_local,
			'page' => $design_template_home
		));

		$design_template_selected = ($install_design_selected == $design_template['id']);

		$output_design_choices .= '
			<div class="pg-source pg-design pg-design-template pg-design-tile mb-0' . ($design_template_selected ? ' selected' : '') . '" data-design="' . h($design_template['id']) . '" data-kinds="' . h(json_encode(pg_design_template_starter_kinds($design_template, true))) . '" data-home="' . h($design_template_home) . '" data-look="' . h($design_template_look) . '" data-palette="' . h($design_template_palette) . '" data-icon="' . h($design_template_summary['icon']) . '" data-pages="' . h(lang(array('string' => '{var:1} pages', 'vars' => count($design_template_summary['pages'])))) . '" data-description="' . h($design_template_summary['description']) . '" data-highlights="' . h(json_encode($design_template_summary['highlights'])) . '">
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

	$output_design_standard = '
			<div class="pg-source pg-design pg-design-standard mb-0' . (($install_design_selected == 'standard') ? ' selected' : '') . '" id="pg_design_standard" data-design="standard">
				<input type="radio" class="visually-hidden pg-choice-input" name="pg_design_choice" value="standard" aria-labelledby="pg_design_name_standard"' . (($install_design_selected == 'standard') ? ' checked' : '') . '>
				<span class="pg-radio"></span>
				<div class="flex-grow-1">
					<div class="fw-semibold pg-design-name" id="pg_design_name_standard"><i class="bi bi-box-seam me-1 fg-primary"></i>' . lang('Standard installation') . '</div>
					<div class="small fg-secondary">' . lang('The starter site is installed with its own classic pages; they are not built in the Page Design Studio.') . '</div>
				</div>
			</div>';

	// The look and the colour palette a template is installed in, the same choices the
	// template dialog of the editor offers (pg_designer_template_theme_picker()), without the
	// looks and palettes a site makes of its own: there is no site yet.
	$install_design_look = (string) $liveform->get_field_value('design_template_look');

	$install_design_palette = (string) $liveform->get_field_value('design_template_palette');

	$install_design_looks = array_merge(array('' => array('name' => lang('Plain Bootstrap'), 'description' => lang('Plain Bootstrap 5.3, as it comes.'))), pg_design_looks());

	$install_design_palettes = array_merge(array('' => array_merge(array('name' => lang('Bootstrap')), pg_design_bootstrap_colors())), pg_design_palettes());

	// Until the form has been sent, the pickers hold the chosen template's own look and palette,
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

	$output_design_looks = '';

	$design_theme_number = 0;

	foreach ($install_design_looks as $design_look_key => $design_look) {

		$design_theme_number++;

		$output_design_looks .= '<input type="radio" class="btn-check" name="design_template_look" id="pg_design_look_' . $design_theme_number . '" value="' . h($design_look_key) . '" data-name="' . h($design_look['name']) . '"' . (($design_look_key === $install_design_look) ? ' checked' : '') . ' autocomplete="off">'
			. '<label class="btn btn-sm btn-outline theme-secondary rounded-pill" for="pg_design_look_' . $design_theme_number . '" title="' . h($design_look['description']) . '">' . h($design_look['name']) . '</label>';

	}

	$output_design_palettes = '';

	foreach ($install_design_palettes as $design_palette_key => $design_palette) {

		$design_theme_number++;

		$output_design_palettes .= '<input type="radio" class="btn-check" name="design_template_palette" id="pg_design_palette_' . $design_theme_number . '" value="' . h($design_palette_key) . '" data-name="' . h($design_palette['name']) . '"' . (($design_palette_key === $install_design_palette) ? ' checked' : '') . ' autocomplete="off">'
			. '<label class="pg-design-swatch" for="pg_design_palette_' . $design_theme_number . '" title="' . h($design_palette['name']) . '"><i style="background:' . h($design_palette['primary']) . '"></i><i style="background:' . h($design_palette['secondary']) . '"></i><span class="visually-hidden">' . h($design_palette['name']) . '</span></label>';

	}

	// work out which step holds the first error, so the wizard can open that step
	$install_error_step = 0;

	if ($liveform->check_form_errors() == true) {

		$install_error_step = 4;

		if (($liveform->check_field_error('site_name') == true) || ($liveform->check_field_error('admin_username') == true) || ($liveform->check_field_error('admin_email_address') == true) || ($liveform->check_field_error('admin_confirm_email_address') == true) || ($liveform->check_field_error('admin_password') == true) || ($liveform->check_field_error('admin_confirm_password') == true)) {

			$install_error_step = 5;

		}

		if (($liveform->check_field_error('db_host') == true) || ($liveform->check_field_error('db_username') == true) || ($liveform->check_field_error('db_password') == true) || ($liveform->check_field_error('db_database') == true)) {

			$install_error_step = 4;

		}

		if ($liveform->check_field_error('design_template') == true) {

			$install_error_step = 3;

		}

		if ($liveform->check_field_error('default_software_language') == true) {

			$install_error_step = 2;

		}

		if ($liveform->check_field_error('install_from_folder') == true) {

			$install_error_step = 1;

		}

	}

	// the question about replacing an existing site belongs to the last step
	if ((!empty($_SESSION['software']['install']['reinstall'])) || ($liveform->check_field_error('reinstall_software') == true)) {

		$install_error_step = 6;

	}

	// let an administrator see that the screen is unlocked and for how long
	$output_unlock_notice = '';

	$install_unlock_minutes = get_install_unlock_minutes();

	if ($install_unlock_minutes > 0) {

		$output_unlock_notice = '<span class="badge rounded-pill theme-secondary"><i class="bi bi-unlock-fill me-1"></i>' . lang(array('string' => 'Unlocked for {var:1} more minutes', 'vars' => $install_unlock_minutes)) . '</span>';

	}

	// A Pinegrap site in this database is said first, before any step: going on deletes it. It is
	// hidden with the hero while the upgrade of that site is the chosen action. The run that has
	// just applied an installation's owed last steps shows only that result, never this warning.
	$output_existing_site_warning = '';

	if (($install_site_exists == true) && ($install_owed_result == false)) {

		$output_existing_site_warning = '
					<div class="alert theme-warning d-flex gap-3 mt-5' . ((($upgrade_option == true) && ($liveform->get_field_value('install_type') != 'install')) ? ' d-none' : '') . '" id="pg_existing_site_warning" role="note">
						<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
						<div class="flex-grow-1">
							<b>' . lang('A site is already installed in this database.') . '</b>
							<div class="small">' . lang('Going on with the installation replaces it: its pages, content, users and settings are deleted. To keep the site, go back to the control panel.') . '</div>
							<a class="pg-button pg-button-sm pg-button-quiet mt-3" href="../welcome.php"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . lang('Back to the control panel') . '</a>
						</div>
					</div>';

	}

	// prepare the server checks
	$output_system_checks = '';

	foreach (get_install_system_checks() as $check) {

		$output_check_icon = 'bi-check-lg fg-success';

		if ($check['state'] == 'warning') {

			$output_check_icon = 'bi-exclamation-triangle fg-warning';

		}

		if ($check['state'] == 'error') {

			$output_check_icon = 'bi-x-lg fg-danger';

		}

		$output_check_detail = '';

		if ((isset($check['detail'])) && ($check['detail'] != '')) {

			$output_check_detail = '<div class="small fg-secondary" style="padding-left:1.6rem;line-height:1.4;">' . h($check['detail']) . '</div>';

		}

		$output_system_checks .= '
		<div class="d-flex align-items-center gap-3 py-1 small">
			<i class="bi ' . $output_check_icon . '"></i>
			<span>' . h($check['label']) . '</span>
			<span class="ms-auto fg-secondary font-monospace">' . h($check['value']) . '</span>
		</div>' . $output_check_detail;

	}

	// prepare the release notes for the version that is about to be installed
	$output_changelog = '';

	$install_changelog = get_install_changelog();

	if ($install_changelog != false) {

		$output_changelog_entries = '';

		$changelog_group = '';

		foreach ($install_changelog['entries'] as $changelog_entry) {

			// A release written under topic headings keeps them here too, so the
			// panel reads as the file does rather than as one long column.
			$changelog_entry_group = isset($changelog_entry['group']) ? $changelog_entry['group'] : '';

			if ($changelog_entry_group != $changelog_group) {

				$changelog_group = $changelog_entry_group;

				if ($changelog_group != '') {

					$output_changelog_entries .= '
			<div class="small fw-bold text-uppercase fg-secondary pt-5 pb-1">' . h($changelog_group) . '</div>';

				}

			}

			// the entries in the file are long, so we shorten them for this panel
			$changelog_entry['text'] = get_install_short_text($changelog_entry['text'], 190);

			$output_changelog_entries .= '
			<div class="d-flex gap-3 py-3 border-bottom border-1">
				<span class="badge ' . get_install_changelog_tag_class($changelog_entry['tag']) . ' pg-tag">' . h($changelog_entry['tag']) . '</span>
				<div class="small">' . h($changelog_entry['text']) . '</div>
			</div>';

		}

		$output_changelog = '
		<div class="card mb-7">
			<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
				<i class="bi bi-star me-3"></i>' . lang('What is new in this version') . '
			</div>
			<div class="card-body pt-0">
				<div class="mb-3"><span class="badge theme-primary">' . h($install_changelog['version']) . '</span></div>
				<div class="pg-changelog">' . $output_changelog_entries . '</div>
			</div>
		</div>';

	}

	print

	get_header() . '
	<style>@layer custom {
		.pg-install-logo {
			display: inline-flex;
		}
		.pg-wizard-on .pg-step-panel { display: none; }
		.pg-wizard-on .pg-step-panel.active { display: block; }
		/* The Bootstrap stepper: a finished step is .active.theme-success, the
		   current one .active (primary), so the line runs green up to it; each
		   step text is a button that opens it */
		.pg-install-steps { --bs-stepper-gap: .25rem; --bs-stepper-size: 1.75rem; margin: 0; }
		.pg-install-steps .stepper-item.done::before { content: "\2713"; }
		.pg-install-step {
			width: 100%;
			text-align: start;
			padding: .55rem .7rem;
			border: 1px solid transparent;
			border-radius: 1rem;
			background: transparent;
			color: inherit;
		}
		.pg-install-step:hover { background: var(--pg-bg-2); }
		.pg-install-step[aria-current="step"] { background: var(--pg-bg-2); border-color: var(--pg-border-color); }
		.pg-source {
			display: flex;
			gap: .75rem;
			align-items: flex-start;
			padding: .8rem .9rem;
			margin-bottom: .6rem;
			border: 2px solid var(--pg-border-color);
			border-radius: 1rem;
			background: var(--pg-bg-body);
			cursor: pointer;
		}
		.pg-source.selected { border-color: var(--pg-primary); background: color-mix(in srgb, var(--pg-primary) 8%, transparent); }
		.pg-source.disabled { opacity: .55; cursor: not-allowed; }
		.pg-source:has(> .pg-choice-input:focus-visible) { outline: 2px solid var(--pg-primary-ink); outline-offset: 2px; }
		.pg-design-points li { display: flex; gap: .4rem; margin-top: .2rem; }
		.pg-design-custom { padding: 1rem; border: 1px solid var(--pg-border-color); border-radius: 1rem; background: var(--pg-bg-1); }
		.pg-design-chosen:not(.d-none) { display: grid; gap: 1.15rem; grid-template-columns: minmax(0, 1fr); }
		@media (min-width: 1280px) { .pg-design-chosen:not(.d-none) { grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr); } }
		.pg-design-chosen-description { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden; }
		.pg-design-chosen summary { cursor: pointer; }
		.pg-design-frame-open { position: absolute; inset: 0; }
		.pg-design-frame:not(.pg-mobile) iframe { pointer-events: none; }
		.pg-design-frame.pg-mobile .pg-design-frame-open { display: none; }
		.pg-design-tour-link { position: absolute; right: .75rem; bottom: .75rem; box-shadow: 0 .25rem .75rem color-mix(in srgb, #000 18%, transparent); }
		.pg-design-tiles { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
		@media (min-width: 768px) { .pg-design-tiles { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
		@media (min-width: 1280px) { .pg-design-tiles { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
		@media (min-width: 1536px) { .pg-design-tiles { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
		.pg-source.pg-design-tile { display: flex; flex-direction: column; align-items: stretch; gap: 0; padding: 0; overflow: hidden; border-radius: .75rem; }
		.pg-design-tile-picture { position: relative; }
		.pg-design-tile .pg-live-picture { border: 0; border-bottom: 1px solid var(--pg-border-color); border-radius: 0; }
		.pg-design-tile-badge { position: absolute; top: .4rem; left: .4rem; }
		.pg-design-tile-check { position: absolute; top: .4rem; right: .4rem; display: none; width: 1.5rem; height: 1.5rem; align-items: center; justify-content: center; border-radius: 50%; background: var(--pg-primary); color: var(--pg-bg-body); }
		.pg-design-tile.selected .pg-design-tile-check { display: inline-flex; }
		.pg-design-tile-text { padding: .5rem .65rem .6rem; min-width: 0; }
		.pg-design-standard { border-style: dashed; }
		.pg-design-swatch { display: inline-flex; width: 28px; height: 28px; padding: 0; border-radius: 50%; overflow: hidden; border: 2px solid transparent; transform: rotate(-45deg); box-shadow: 0 0 0 1px var(--pg-border-color); cursor: pointer; }
		.pg-design-swatch i { flex: 1; }
		.btn-check:checked + .pg-design-swatch { border-color: var(--pg-bg-body); box-shadow: 0 0 0 2px var(--pg-fg-emphasis); }
		.btn-check:focus-visible + .pg-design-swatch { outline: 2px solid var(--pg-primary-ink); outline-offset: 3px; }
		.pg-design-frame { position: relative; width: 100%; aspect-ratio: 16 / 10; overflow: hidden; border: 1px solid var(--pg-border-color); border-radius: .75rem; background: var(--pg-bg-body); }
		.pg-design-frame iframe { position: absolute; top: 0; left: 0; width: 1280px; height: 800px; border: 0; transform-origin: 0 0; background: #fff; }
		.pg-design-frame.pg-mobile { aspect-ratio: auto; height: 34rem; background: var(--pg-bg-2); }
		.pg-design-frame.pg-mobile iframe { left: 50%; width: 390px; height: 100%; margin-left: -195px; transform: none; box-shadow: 0 0 0 1px var(--pg-border-color); }
		.pg-design-frame-wait { position: absolute; inset: 0; display: none; align-items: center; justify-content: center; background: color-mix(in srgb, var(--pg-bg-body) 70%, transparent); font-size: .875rem; }
		.pg-design-frame.pg-loading .pg-design-frame-wait { display: flex; }
		.pg-radio {
			width: 20px;
			height: 20px;
			margin-top: .15rem;
			border-radius: 50%;
			border: 2px solid var(--pg-border-color);
			flex: none;
			display: flex;
			align-items: center;
			justify-content: center;
		}
		.pg-source.selected .pg-radio { border-color: var(--pg-primary); }
		.pg-source.selected .pg-radio:after {
			content: "";
			width: 10px;
			height: 10px;
			border-radius: 50%;
			background: var(--pg-primary);
		}
		.pg-drop {
			border: 2px dashed var(--pg-border-color);
			border-radius: 1rem;
			padding: 1.1rem;
			text-align: center;
			background: var(--pg-bg-body);
		}
		.pg-changelog { max-height: 320px; overflow: auto; }
		.pg-tag { font-size: .62rem; height: fit-content; }
		.pg-review { display: grid; grid-template-columns: 1fr; gap: 0 1.5rem; }
		.pg-review div { display: flex; justify-content: space-between; gap: 1rem; padding: .4rem 0; border-bottom: 1px dashed var(--pg-border-color); }
		@media (min-width: 768px) { .pg-review { grid-template-columns: 1fr 1fr; } }
		main#content.pg-install { max-width: 1440px; }
		.pg-wizard-grid { display: grid; gap: 1.15rem; grid-template-columns: minmax(0, 1fr); }
		@media (min-width: 1024px) {
			.pg-wizard-grid { grid-template-columns: 240px minmax(0, 1fr); }
			.pg-side { grid-column: 1 / -1; display: grid; grid-template-columns: 1fr 1fr; gap: 1.15rem; align-items: start; }
		}
		@media (min-width: 1280px) {
			.pg-wizard-grid { grid-template-columns: 250px minmax(0, 1fr) 310px; }
			.pg-side { grid-column: auto; display: block; position: sticky; top: 5rem; }
			/* the design step takes the side column\'s room */
			.pg-wizard-grid.pg-wide-step { grid-template-columns: 250px minmax(0, 1fr); }
			.pg-wizard-grid.pg-wide-step .pg-side { display: none; }
		}
		/* the upgrade screen has no step rail, so it only has the panel and the side column */
		@media (min-width: 1024px) {
			.pg-upgrade-grid { grid-template-columns: minmax(0, 1fr) 310px; }
			.pg-upgrade-grid .pg-side { grid-column: auto; display: block; }
		}
		#pg_progress_bar { background: linear-gradient(90deg, var(--pg-logo-color-1), var(--pg-logo-color-2)); }

		/* softer notices, closer to the rest of the screen */
		.pg-install .alert {
			border: 0;
			border-radius: 1rem;
			padding: .7rem .9rem;
			font-size: .85rem;
		}
		.pg-install .alert-primary { background: color-mix(in srgb, var(--pg-primary) 10%, transparent); color: var(--pg-fg-body); }
		.pg-install .alert-primary i { color: var(--pg-primary); }
		.pg-install .alert-warning { background: color-mix(in srgb, var(--pg-warning) 13%, transparent); color: var(--pg-fg-body); }
		.pg-install .alert-warning i { color: var(--pg-warning-fg-emphasis); }
		.pg-install .alert-danger { background: color-mix(in srgb, var(--pg-danger) 12%, transparent); color: var(--pg-fg-body); }
		.pg-install .alert-danger i { color: var(--pg-danger); }
		.pg-install .alert-success { background: color-mix(in srgb, var(--pg-success) 12%, transparent); color: var(--pg-fg-body); }
		.pg-install .alert-success i { color: var(--pg-success); }
		.pg-install .alert-secondary { background: var(--pg-bg-2); color: var(--pg-fg-body); }

		/* buttons keep the size of their text, so an icon does not make them tall */
		.pg-install .btn i { font-size: 1rem; line-height: 1; }
		.pg-install .btn .material-icons { font-size: 1.1rem; }

		/* the question about replacing an existing site */
		.pg-danger-panel {
			border: 1px solid color-mix(in srgb, var(--pg-danger) 35%, transparent);
			background: color-mix(in srgb, var(--pg-danger) 8%, transparent);
			border-radius: 1rem;
			padding: .85rem .95rem;
			margin-top: .9rem;
		}

		.pg-install-console {
			background: #0f1115;
			color: #d7dee8;
			border-radius: 1rem;
			padding: .9rem 1rem;
			font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
			font-size: .78rem;
			line-height: 1.75;
			max-height: 320px;
			overflow: auto;
		}
		.pg-install-console .pg-time { color: #6b7688; }
		.pg-install-console .pg-ok { color: #4ade80; }
		.pg-install-console .pg-warning { color: #fbbf24; }
		.pg-install-console .pg-error { color: #f87171; }
		.pg-install-console .pg-detail { opacity: .6; }
		#pg_run_bar { background: linear-gradient(90deg, var(--pg-logo-color-1), var(--pg-logo-color-2)); }
	}</style>' . pg_js_bundle_tags('assets/js/pg_live_picture.min.js') . '
	<nav id="header" class="navbar sticky-top rounded-0 navbar-expand border-bottom shadow-sm bg-body pg-print-none">
	  	<ul class="navbar-nav me-auto">
			<li class="nav-item"><button onclick="javascript:history.go(-1)" type="button" class="nav-link" title="' . h(lang('Cancel')) . '" aria-label="' . h(lang('Cancel')) . '"><span class=" material-icons">arrow_back</span></button></li>
	  	</ul>
	  	<ul class="navbar-nav ms-auto">
			<li class="nav-item pg-menu-wrap no-popover"  title="' . lang('Software Theme') . '">
				<button class="nav-link nav-link-sm position-relative pg-menu-caret d-none" data-bs-toggle="menu" data-bs-placement="bottom-end" id="bd-theme" type="button"><span class="bi bi-circle-half"></span></button>
				<ul aria-labelledby="bd-theme" class="menu shadow pg-menu-end p-1 bg-body backdrop mt-nav-link-sm border-dropdown-menu" data-bs-popper="static" style="--bs-menu-min-width: 8rem;">
					<li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center" data-bs-theme-value="light" type="button"><i class="bi bi-sun-fill m-3"></i>' . lang('Light') . '</button></li>
					<li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center active" data-bs-theme-value="dark" type="button"><i class="bi bi-moon-stars-fill m-3"></i>' . lang('Dark') . '</button></li>
					<li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center" data-bs-theme-value="auto" type="button"><i class="bi bi-circle-half m-3"></i>' . lang('Auto') . '</button></li>
				</ul>
			</li>
	  	</ul>
	</nav>
  	<main id="content" class="xl:container pg-install">
    	<div class="row">
    	  	<div class="col-12">
    	  	  	' . $liveform->output_errors() . '
    	  	  	' . $liveform->get_warnings() . '
    	  	  	' . $liveform->output_notices() . '
					' . $output_version_warning . '
					' . $output_install_owed . '
					' . $output_existing_site_warning . '
				' . (($install_owed_result == true) ? '' : '
				<div class="d-flex flex-wrap align-items-center gap-5 pt-5 pb-3" id="pg_install_hero">
					<span class="pg-install-logo" style="--pg-logo-h: 50px;">' . pg_logo_markup('-in2') . '</span>
					<div class="flex-grow-1" style="min-width:16rem;">
						<h1 class="h3 mb-1" title="' . lang('Installation') . '">' . lang('Pinegrap installation') . '</h1>
						<p class="fg-secondary mb-0">' . (($install_site_exists == true) ? lang('A new installation replaces the site in this database.') : lang('Your site will be online in six short steps. If you already have a backup, you can restore it from the same wizard.')) . '</p>
					</div>
					' . $output_unlock_notice . '
					' . (($upgrade_option == true) ? '<button type="button" class="btn btn-sm btn-outline theme-secondary" id="pg_back_to_upgrade"><i class="bi bi-arrow-left me-1"></i>' . lang('Software upgrade') . '</button>' : '') . '
				</div>
				<div class="d-flex align-items-center gap-5 mb-5" id="pg_progress_row">
					<span class="visually-hidden" id="pg_step_status" role="status">' . h(lang('Step') . ' ' . str_replace(array('{var:1}', '{var:2}'), array('1', '6'), lang('{var:1} of {var:2}')) . ': ' . lang('Source')) . '</span>
					<span class="small fg-secondary text-nowrap" aria-hidden="true">' . lang('Step') . ' <b id="pg_step_number">1</b> / 6</span>
					<div class="progress flex-grow-1" style="height:7px;" aria-hidden="true"><div class="progress-bar" id="pg_progress_bar" style="width:17%;"></div></div>
					<span class="small fg-secondary text-nowrap" id="pg_step_title" aria-hidden="true">' . lang('Source') . '</span>
				</div>
				<form method="post" enctype="multipart/form-data" id="install_form" style="margin: 0px">
    	  	  	  	' . get_token_field() . '
					<input type="hidden" name="progress_id" id="progress_id" value="">
					<input type="hidden" name="restore_id" id="restore_id" value="' . h($install_unfinished_restore_id) . '">
    	  	  	  	<div class="row">
    	  	  	  	  	' . $output_upgrade . '
    	  	  	  	  	' . $output_install_option . '
    	  	  	  	</div>
					<div class="row" id="install_fields">
						' . $output_install_authentication . '

						<div class="col-12">
						<div class="pg-wizard-grid">
							<nav class="pg-rail">
								<ol class="stepper pg-install-steps" id="pg_rail">
									<li class="stepper-item active">
										<button type="button" class="pg-install-step" data-step="1" aria-current="step"><span><span class="d-block fw-semibold">' . lang('Source') . '</span><span class="d-block small fg-secondary">' . lang('Starter site, server backup or a zip file') . '</span></span><span class="visually-hidden pg-step-done-text" hidden>' . lang('Completed') . '</span></button>
									</li>
									<li class="stepper-item">
										<button type="button" class="pg-install-step" data-step="2"><span><span class="d-block fw-semibold">' . lang('Software Language') . '</span><span class="d-block small fg-secondary">' . lang('Language of the control panel') . '</span></span><span class="visually-hidden pg-step-done-text" hidden>' . lang('Completed') . '</span></button>
									</li>
									<li class="stepper-item">
										<button type="button" class="pg-install-step" data-step="3"><span><span class="d-block fw-semibold">' . lang('Site Design') . '</span><span class="d-block small fg-secondary">' . lang('Starter site or a design template') . '</span></span><span class="visually-hidden pg-step-done-text" hidden>' . lang('Completed') . '</span></button>
									</li>
									<li class="stepper-item">
										<button type="button" class="pg-install-step" data-step="4"><span><span class="d-block fw-semibold">' . lang('Database') . '</span><span class="d-block small fg-secondary">' . lang('MySQL connection information') . '</span></span><span class="visually-hidden pg-step-done-text" hidden>' . lang('Completed') . '</span></button>
									</li>
									<li class="stepper-item">
										<button type="button" class="pg-install-step" data-step="5"><span><span class="d-block fw-semibold">' . lang('Administrator') . '</span><span class="d-block small fg-secondary">' . lang('The first administrator account') . '</span></span><span class="visually-hidden pg-step-done-text" hidden>' . lang('Completed') . '</span></button>
									</li>
									<li class="stepper-item">
										<button type="button" class="pg-install-step" data-step="6"><span><span class="d-block fw-semibold">' . lang('Installation') . '</span><span class="d-block small fg-secondary">' . lang('Summary and installation') . '</span></span><span class="visually-hidden pg-step-done-text" hidden>' . lang('Completed') . '</span></button>
									</li>
								</ol>
							</nav>

							<div class="pg-panels">

							<div class="pg-step-panel active" data-panel="1">
								<div class="card mb-7">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										<i class="bi bi-box-seam me-3"></i>' . lang('Source') . '
									</div>
									<div class="card-body">
										<p class="fg-secondary">' . lang('What should the site be built from? Choose one of the ready made starter sites for a new site.') . '</p>
										' . $liveform->output_field(array(
										'type' => 'hidden',
										'id' => 'install_from_folder',
										'name' => 'install_from_folder'
										)) . '
										' . $output_restore_unfinished . $output_source_warning . '<div role="radiogroup" aria-label="' . h(lang('Source')) . '">' . $output_starter_sites . $output_backup_source . $output_upload_source . '</div>' . $output_upload_area . '
										<div class="text-end mt-5"><button type="button" class="btn btn-solid theme-primary pg-install-next">' . lang('Continue') . '<i class="bi bi-arrow-right ms-1"></i></button></div>
									</div>
								</div>
							</div>

							<div class="pg-step-panel" data-panel="2">
								<div class="card mb-7">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										<i class="bi bi-globe2 me-3"></i>' . lang('Software Language') . '
									</div>
									<div class="card-body">
										<div class="row">
											<div class="col-12 md:col-8 my-3">
												<label for="default_software_language" class="form-label">' . lang('Default Software Language') . $output_enforcement . '</label>
												' . $liveform->output_field(array(
												'type' => 'select',
												'id' => 'default_software_language',
												'name' => 'default_software_language',
												'class' => 'form-control',
												'options' => get_software_language_options()
												)) . '
											</div>
											<div class="col-12">
												<div class="alert theme-primary small d-flex gap-3 mb-0">
													<i class="bi bi-info-circle"></i>
													<div>' . lang('This is the language of the control panel. It is separate from the language of the content that gets installed, so the two can be different.') . '</div>
												</div>
											</div>
										</div>
										<div class="d-flex justify-content-between mt-5">
											<button type="button" class="btn btn-outline theme-secondary pg-previous"><i class="bi bi-arrow-left me-1"></i>' . lang('Back') . '</button>
											<button type="button" class="btn btn-solid theme-primary pg-install-next">' . lang('Continue') . '<i class="bi bi-arrow-right ms-1"></i></button>
										</div>
									</div>
								</div>
							</div>

							<div class="pg-step-panel" data-panel="3">
								<div class="card mb-7">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										<i class="bi bi-palette me-3"></i>' . lang('Site Design') . '
									</div>
									<div class="card-body">
										<p class="fg-secondary mb-1">' . lang('How should the site look after the installation?') . '</p>
										<p class="small fg-secondary d-flex gap-3"><i class="bi bi-magic fg-primary" aria-hidden="true"></i><span>' . lang('Every template is edited in the Page Design Studio; the look and the colours change with a click, and it fits every screen.') . '</span></p>
										<div class="alert theme-secondary small d-flex gap-3 d-none" id="pg_design_only_starter">
											<i class="bi bi-info-circle"></i>
											<div>' . lang('A design template can be used with a starter site only. A backup or a zip file is restored exactly as it was.') . '</div>
										</div>
										' . $liveform->output_field(array(
										'type' => 'hidden',
										'id' => 'design_template',
										'name' => 'design_template'
										)) . '
										<input type="hidden" name="design_template_starters" id="design_template_starters" value="">
										<div class="pg-design-custom pg-design-chosen mb-5 d-none" id="pg_design_custom">
											<div class="pg-design-chosen-picture">
												<div class="pg-design-frame" id="pg_design_frame_box">
													<iframe id="pg_design_frame" title="' . h(lang('Preview')) . '" sandbox="allow-scripts" tabindex="-1"></iframe>
													<div class="pg-design-frame-wait"><span class="spinner-border spinner-border-sm me-3"></span>' . lang('Loading') . '</div>
													<a class="pg-design-frame-open" id="pg_design_tour_cover" href="#" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true"></a>
													<a class="btn btn-sm btn-solid theme-primary rounded-pill pg-design-tour-link" id="pg_design_tour" href="#" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i>' . lang('See all pages in a new tab') . '</a>
												</div>
											</div>
											<div class="pg-design-chosen-text">
												<div class="d-flex align-items-start gap-3 mb-1">
													<div class="fw-semibold fs-lg flex-grow-1"><i class="bi me-1" id="pg_design_chosen_icon" aria-hidden="true"></i><span id="pg_design_chosen_name"></span> <span class="badge theme-secondary align-middle" id="pg_design_chosen_pages"></span></div>
													<div class="btn-group btn-group-sm" role="group" aria-label="' . h(lang('Preview')) . '">
														<button type="button" class="btn btn-outline theme-secondary active" id="pg_design_desktop" title="' . lang('Desktop') . '" aria-pressed="true"><i class="bi bi-display"></i><span class="visually-hidden">' . lang('Desktop') . '</span></button>
														<button type="button" class="btn btn-outline theme-secondary" id="pg_design_mobile" title="' . lang('Mobile') . '" aria-pressed="false"><i class="bi bi-phone"></i><span class="visually-hidden">' . lang('Mobile') . '</span></button>
													</div>
												</div>
												<div class="small fg-secondary pg-design-chosen-description" id="pg_design_chosen_description"></div>
												<details class="small mt-3" id="pg_design_chosen_more">
													<summary class="fg-primary">' . lang('What this template has') . '</summary>
													<ul class="pg-design-points list-unstyled fg-secondary mb-0 mt-1" id="pg_design_chosen_points"></ul>
												</details>
												<div class="mt-5">
													<div class="small fw-semibold mb-1">' . lang('Look') . ' <span class="fw-normal fg-secondary">— ' . lang('corners, shadows, type and buttons') . '</span></div>
													<div class="d-flex flex-wrap gap-1" role="radiogroup" aria-label="' . h(lang('Look')) . '">' . $output_design_looks . '</div>
												</div>
												<div class="mt-5">
													<div class="small fw-semibold mb-1">' . lang('Colour palette') . ' <span class="fw-normal fg-secondary">— <span id="pg_design_palette_name"></span></span></div>
													<div class="d-flex flex-wrap gap-3" role="radiogroup" aria-label="' . h(lang('Colour palette')) . '">' . $output_design_palettes . '</div>
												</div>
												<div class="form-text">' . lang('You can change both later in the editor, under Settings, Design, Theme.') . '</div>
											</div>
										</div>
										<div class="d-flex flex-wrap justify-content-between align-items-baseline gap-3 mb-3">
											<div class="fw-semibold">' . lang('Templates') . ' <span class="fw-normal fg-secondary">' . count($install_design_templates) . '</span></div>
											<div class="small fg-secondary">' . lang('Click a template; its home page opens above.') . '</div>
										</div>
										<div role="radiogroup" aria-label="' . h(lang('Site Design')) . '">
											<div class="pg-design-tiles">' . $output_design_choices . '</div>
											<div class="mt-5">' . $output_design_standard . '</div>
										</div>
										<div class="alert theme-primary small d-flex gap-3 mt-5 mb-0">
											<i class="bi bi-info-circle"></i>
											<div>' . lang('With a design template the pages and page styles of the starter site are not installed. The template\'s pages are published as a new design of the Page Design Studio and its home page becomes the home page of the site. Products, settings and the rest of the starter content are installed as usual.') . '</div>
										</div>
										<div class="d-flex justify-content-between mt-5">
											<button type="button" class="btn btn-outline theme-secondary pg-previous"><i class="bi bi-arrow-left me-1"></i>' . lang('Back') . '</button>
											<button type="button" class="btn btn-solid theme-primary pg-install-next">' . lang('Continue') . '<i class="bi bi-arrow-right ms-1"></i></button>
										</div>
									</div>
								</div>
							</div>

							<div class="pg-step-panel" data-panel="4">
								<div class="card mb-7">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										<i class="bi bi-database me-3"></i>' . lang('MySQL Database') . '
									</div>
									<div class="card-body">
										<p class="fg-secondary">' . lang('An empty database is enough. You can find this information in the databases section of your hosting panel.') . '</p>
										<div class="row">
											<div class="col-12 md:col-6 my-3">
												<label for="db_host" class="form-label">' . lang('Database Hostname') . '</label>
												<div class="input-group">
													' . $liveform->output_field(array(
													'type' => 'text',
													'name' => 'db_host',
													'id' => 'db_host',
													'class' => 'form-control',
													'value' => 'localhost'
													)) . '
													<div class="input-group-text" title="' . lang('e.g. localhost, mysql.example.com or 192.168.0.1') . '">(?)</div>
												</div>
											</div>
											<div class="col-12 md:col-6 my-3">
												<label for="db_database" class="form-label">' . lang('Database Name') . '</label>
												' . $liveform->output_field(array(
												'type' => 'text',
												'name' => 'db_database',
												'id' => 'db_database',
												'class' => 'form-control',
												'autocomplete' => 'database_name'
												)) . '
											</div>
											<div class="col-12 md:col-6 my-3">
												<label for="db_username" class="form-label">' . lang('Database Username') . '</label>
												' . $liveform->output_field(array(
												'type' => 'text',
												'name' => 'db_username',
												'id' => 'db_username',
												'class' => 'form-control',
												'autocomplete' => 'database_username'
												)) . '
											</div>
											<div class="col-12 md:col-6 my-3">
												<label for="db_password" class="form-label">' . lang('Database Password') . '</label>
												' . $liveform->output_field(array(
												'type' => 'password',
												'name' => 'db_password',
												'id' => 'db_password',
												'class' => 'form-control',
												'autocomplete' => 'new-password'
												)) . '
											</div>
										</div>
										<div class="d-flex flex-wrap align-items-center gap-3 mt-3">
											<button type="button" class="btn btn-sm btn-outline theme-primary" id="pg_test_database"><i class="bi bi-hdd-network me-1"></i>' . lang('Test the connection') . '</button>
											<span class="small fg-secondary" id="pg_test_hint">' . lang('You can verify the connection before you start the installation.') . '</span>
										</div>
										<div class="alert small d-none mt-3 mb-0" id="pg_test_result"></div>
										<div class="d-flex justify-content-between mt-5">
											<button type="button" class="btn btn-outline theme-secondary pg-previous"><i class="bi bi-arrow-left me-1"></i>' . lang('Back') . '</button>
											<button type="button" class="btn btn-solid theme-primary pg-install-next">' . lang('Continue') . '<i class="bi bi-arrow-right ms-1"></i></button>
										</div>
									</div>
								</div>
							</div>

							<div class="pg-step-panel" data-panel="5">
								<div class="card mb-7">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										<i class="bi bi-person me-3"></i>' . lang('Administrator User') . '
									</div>
									<div class="card-body">
										<p class="fg-secondary">' . lang('The first account that manages the site. Password reset e-mails go to this address.') . '</p>
										<div class="row" id="pg_site_name_row">
											<div class="col-12 md:col-8 my-3">
												<label for="site_name" class="form-label">' . lang('Site name') . '</label>
												' . $liveform->output_field(array(
												'type' => 'text',
												'id' => 'site_name',
												'name' => 'site_name',
												'maxlength' => (string) pg_install_site_name_max_length(),
												'class' => 'form-control',
												'aria-describedby' => 'site_name_help',
												'autocomplete' => 'organization'
												)) . '
												<div class="small fg-secondary mt-1" id="site_name_help">' . lang('Shown in the browser\'s title, in e-mails and in search results. It can be changed later.') . '</div>
											</div>
										</div>
										<div class="row">
											<div class="col-12 md:col-4 my-3">
												<label for="admin_username" class="form-label">' . lang('Username') . '</label>
												' . $liveform->output_field(array(
												'type' => 'text',
												'id' => 'admin_username',
												'name' => 'admin_username',
												'class' => 'form-control',
												'autocomplete' => 'username'
												)) . '
											</div>
											<div class="col-12 md:col-4 my-3">
												<label for="admin_email_address" class="form-label">' . lang('E-mail Address') . '</label>
												' . $liveform->output_field(array(
												'type' => 'text',
												'id' => 'admin_email_address',
												'name' => 'admin_email_address',
												'maxlength'=>'100',
												'inputmode'=>'email',
												'data-inputmask-alias'=>'email',
												'class' => 'form-control',
												'autocomplete' => 'off'
												)) . '
											</div>
											<div class="col-12 md:col-4 my-3">
												<label for="admin_confirm_email_address" class="form-label">' . lang('Confirm E-mail Address') . '</label>
												' . $liveform->output_field(array(
												'type' => 'text',
												'id' => 'admin_confirm_email_address',
												'name' => 'admin_confirm_email_address',
												'maxlength'=>'100',
												'inputmode'=>'email',
												'data-inputmask-alias'=>'email',
												'class' => 'form-control',
												'autocomplete' => 'off'
												)) . '
											</div>
											<div class="col-12 md:col-4 my-3">
												<label for="admin_password" class="form-label">' . lang('Password') . '</label>
												' . $liveform->output_field(array(
												'type' => 'password',
												'id' => 'admin_password',
												'name' => 'admin_password',
												'class' => 'form-control',
												'autocomplete' => 'off'
												)) . '
												<div class="mt-2">' . pg_password_strength_meter('admin_password', false) . pg_password_strength_script() . '</div>
											</div>
											<div class="col-12 md:col-4 my-3">
												<label for="admin_confirm_password" class="form-label">' . lang('Confirm Password') . '</label>
												' . $liveform->output_field(array(
												'type' => 'password',
												'id' => 'admin_confirm_password',
												'name' => 'admin_confirm_password',
												'class' => 'form-control',
												'autocomplete' => 'off'
												)) . '
											</div>
										</div>
								<div class="row">
						<div class="col-12">
						  <div class="btn-group justify-content-start">
							  ' . $liveform->output_field(array(
							  'type' => 'checkbox',
							  'id' => 'show_advanced_settings',
							  'name' => 'show_advanced_settings',
							  'class' => 'btn-check collapse-switcher check',
							  'data-bs-target' => '#advanced_row'
							  )) . '
							  <label class="btn btn-outline theme-primary" for="show_advanced_settings"><span class="me-1 material-icons">tune</span>' . lang('Advanced Options') . '</label>
						  </div>
						</div>
						<div class="col-12" >
						  <div class="row collapse" id="advanced_row">
							  <div class="col-12" >
								  <div class="card my-7">
									  <div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										  ' . lang('System SMTP Setup') . '
									  </div>
									  <div class="card-body">
										  <div class="row">
											  <div class="col-12 md:col-4 my-3">
												  <label for="system_smtp_hostname" class="form-label">' . lang('Hostname') . '</label>
												  ' . $liveform->output_field(array(
												  'type' => 'text',
												  'id' => 'system_smtp_hostname',
												  'name' => 'system_smtp_hostname',
												  'class' => 'form-control'
												  )) . ' 
											  </div>
											  <div class="col-12 md:col-2 my-3">
												  <label for="system_smtp_port" class="form-label">' . lang('Port') . '</label>
												  ' . $liveform->output_field(array(
												  'type' => 'number',
												  'id' => 'system_smtp_port',
												  'placeholder' => '587',
												  'name' => 'system_smtp_port',
												  'class' => 'form-control'
												  )) . ' 
											  </div>
											  <div class="col-12 md:col-3 my-3">
												  <label for="system_smtp_username" class="form-label">' . lang('Username') . '</label>
												  ' . $liveform->output_field(array(
												  'type' => 'text',
												  'id' => 'system_smtp_username',
												  'name' => 'system_smtp_username',
												  'class' => 'form-control'
												  )) . ' 
											  </div>
											  <div class="col-12 md:col-3 my-3">
												  <label for="system_smtp_password" class="form-label">' . lang('Password') . '</label>
												  ' . $liveform->output_field(array(
												  'type' => 'password',
												  'id' => 'system_smtp_password',
												  'name' => 'system_smtp_password',
												  'class' => 'form-control'
												  )) . ' 
											  </div>
										  </div>
									  </div>
								  </div>
							  </div>
							  <div class="col-12" >
								  <div class="card my-7">
									  <div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										  ' . lang('Email Campaign Setup') . '
									  </div>
									  <div class="card-body">
										  <div class="row">
											  <div class="col-12 my-5">
												  <div class="form-field">
													  <div class="switch">' . $liveform->output_field(array(
													  'type' => 'checkbox',
													  'id' => 'email_campaign_job',
													  'name' => 'email_campaign_job',
													  'class' => 'collapse-switcher no-bs',
													  'value'=>'true',
													  'data-bs-target' => '#email_campaign_job_row'
													  )) . '</div> 
													  <label class="" for="email_campaign_job">' . lang('Enable Email Campaign Job') . '</label>
												  </div>
												  <div class="collapse popover fade bs-popover-bottom p-0 mb-3" id="email_campaign_job_row">
													  <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(40px, 0px);"></div>
													  <div class="popover-body">
														  <div class="row">
															  <div class="col-12 lg:col-6 my-3">
																  <label for="campaign_smtp_hostname" class="form-label">' . lang('Hostname') . '</label>
																  ' . $liveform->output_field(array(
																  'type' => 'text',
																  'id' => 'campaign_smtp_hostname',
																  'name' => 'campaign_smtp_hostname',
																  'class' => 'form-control'
																  )) . ' 
															  </div>
															  <div class="col-12 md:col-6 lg:col-3 my-3">
																  <label for="campaign_smtp_number_of_emails" class="form-label" title="' . lang('Maximum number of Emails each time.') . '">' . lang('Max.') . '(?)</label>
																  ' . $liveform->output_field(array(
																  'type' => 'number',
																  'id' => 'campaign_smtp_number_of_emails',
																  'name' => 'campaign_smtp_number_of_emails',
																  'placeholder' => '25',
																  'class' => 'form-control'
																  )) . ' 
															  </div>
															  <div class="col-12 md:col-6 lg:col-3 my-3">
																  <label for="campaign_smtp_port" class="form-label">' . lang('Port') . '</label>
																  ' . $liveform->output_field(array(
																  'type' => 'number',
																  'id' => 'campaign_smtp_port',
																  'name' => 'campaign_smtp_port',
																  'placeholder' => '587',
																  'class' => 'form-control'
																  )) . ' 
															  </div>
															  <div class="col-12 lg:col-6 my-3">
																  <label for="campaign_smtp_username" class="form-label">' . lang('Username') . '</label>
																  ' . $liveform->output_field(array(
																  'type' => 'text',
																  'id' => 'campaign_smtp_username',
																  'name' => 'campaign_smtp_username',
																  'class' => 'form-control'
																  )) . ' 
															  </div>
															  <div class="col-12 lg:col-6 my-3">
																  <label for="campaign_smtp_password" class="form-label">' . lang('Password') . '</label>
																  ' . $liveform->output_field(array(
																  'type' => 'password',
																  'id' => 'campaign_smtp_password',
																  'name' => 'campaign_smtp_password',
																  'class' => 'form-control'
																  )) . ' 
															  </div>
														  </div>
													  </div>
												  </div>
											  </div>
										  </div>
									  </div>
								  </div>
							  </div>
						  </div>
						</div>
								</div>
										<div class="d-flex justify-content-between mt-5">
											<button type="button" class="btn btn-outline theme-secondary pg-previous"><i class="bi bi-arrow-left me-1"></i>' . lang('Back') . '</button>
											<button type="button" class="btn btn-solid theme-primary pg-install-next">' . lang('Continue') . '<i class="bi bi-arrow-right ms-1"></i></button>
										</div>
									</div>
								</div>
							</div>

							<div class="pg-step-panel" data-panel="6">
								<div class="card mb-7">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										<i class="bi bi-lightning-charge me-3"></i>' . lang('Summary and installation') . '
									</div>
									<div class="card-body">
										<p class="fg-secondary">' . lang('Everything is ready. Please do not close this window while the installation runs.') . '</p>
										<div class="pg-review small">
											<div><span class="fg-secondary">' . lang('Source') . '</span><b id="pg_review_folder">-</b></div>
											<div><span class="fg-secondary">' . lang('Software Language') . '</span><b id="pg_review_language">-</b></div>
											<div><span class="fg-secondary">' . lang('Site Design') . '</span><b id="pg_review_design">-</b></div>
											<div><span class="fg-secondary">' . lang('MySQL Database') . '</span><b id="pg_review_database">-</b></div>
											<div><span class="fg-secondary">' . lang('Administrator User') . '</span><b id="pg_review_admin">-</b></div>
											<div><span class="fg-secondary">' . lang('Version') . '</span><b>' . h($software_version) . '</b></div>
										</div>
										<div class="alert theme-warning small d-flex gap-3 mt-5 mb-0">
											<i class="bi bi-exclamation-triangle"></i>
											<div>' . lang('The installation resets the Pinegrap tables in the database that you entered. If you are restoring an existing site, it is recommended that you make a backup first.') . '</div>
										</div>
										' . $reinstallation_verification . '
										<div class="d-none" id="pg_design_prepare"></div>
										<div class="d-flex flex-wrap align-items-center gap-3 mt-5" id="pg_install_actions">
											<button type="button" class="btn btn-outline theme-secondary pg-previous"><i class="bi bi-arrow-left me-1"></i>' . lang('Back') . '</button>
										</div>

										<div class="d-none" id="pg_run_area" tabindex="-1" role="region" aria-label="' . h(lang('Progress')) . '">
											<div class="d-flex align-items-center gap-5 mt-5 mb-3">
												<span class="small fg-secondary font-monospace" id="pg_run_percent">%0</span>
												<div class="progress flex-grow-1" style="height:7px;" aria-hidden="true"><div class="progress-bar" id="pg_run_bar" style="width:0;"></div></div>
												<span class="small fg-secondary text-truncate" style="max-width:14rem;" id="pg_run_now" role="status">' . lang('Please Wait') . '</span>
											</div>
											<div class="pg-install-console" id="pg_run_console"></div>
											<div id="pg_run_result" tabindex="-1"></div>
										</div>
									</div>
								</div>
							</div>

							</div>

							<aside class="pg-side">
								<div class="card mb-7">
									<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
										<i class="bi bi-shield-check me-3"></i>' . lang('Server check') . '
									</div>
									<div class="card-body pt-0">
										' . $output_system_checks . '
									</div>
								</div>
								' . $output_changelog . '
							</aside>
						</div>
						</div>

					</div>
    	  	  	  	<div class="buttons navigation text-center" id="install_submit_nav" aria-label="' . h(lang('data edit buttons')) . '">
    	  	  	        	<div class=" btn-group flex-wrap justify-content-center">
    	  	  	            	<button type="submit" id="submit" name="submit" value="' . $output_submit_button_value . '" class="btn my-1  btn-solid theme-success "><i class="bi ' . $output_submit_button_icon . ' me-3"></i><span class="pg-btn-label" >' . $output_submit_button_label . '</span></button>
    	  	  	        	</div>
    	  	  	  	</div>
				</form>
				') . '
				' . pg_install_first_sign_in_form(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/?install_action=first_sign_in') . '
				<iframe name="pg_install_frame" id="pg_install_frame" title="installation" style="display:none;width:0;height:0;border:0;"></iframe>
    	  	</div>
    	</div>
  	</main>
  	<script type="text/javascript">
	  	function upgrade_install_switch() {
	  		if ($("input[name=\'install_type\']").length > 0) {
				if(	$("#upgrade").is(":checked")) {
					$("#submit").val("Upgrade");
					$("#submit").html("<i class=\'bi bi-arrow-up-circle me-3\'></i><span class=\'pg-btn-label\'>' . escape_javascript($output_upgrade_button_label) . '</span>");
				}
				if(	$("#install").is(":checked")) {
					$("#submit").val("Install");
					$("#submit").html("<i class=\'bi bi-play-fill me-3\'></i><span class=\'pg-btn-label\'>' . lang('Start the installation') . '</span>");
				}
    		}
		}

		// The installation runs in a hidden frame and calls these three functions while it works, so
		// the output appears inside the card on this page.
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
			var mark = (state === "warning") ? "<span class=\"pg-warning\"><span aria-hidden=\"true\">&#9650;</span><span class=\"visually-hidden\">' . escape_javascript(lang('Warning')) . '</span></span>" : ((state === "error") ? "<span class=\"pg-error\"><span aria-hidden=\"true\">&#10007;</span><span class=\"visually-hidden\">' . escape_javascript(lang('Error')) . '</span></span>" : "<span class=\"pg-ok\" aria-hidden=\"true\">&#10003;</span>");
			var line = document.createElement("div");
			var safe = document.createElement("span");
			safe.textContent = label;
			var safe_detail = document.createElement("span");
			safe_detail.textContent = detail;
			line.innerHTML = "<span class=\"pg-time\">[" + seconds + " s]</span> " + mark + " " + safe.innerHTML +
				(detail ? " <span class=\"pg-detail\">" + safe_detail.innerHTML + "</span>" : "");
			if (state === "error") { line.className = "pg-error"; }
			console_element.appendChild(line);
			console_element.scrollTop = console_element.scrollHeight;
			document.getElementById("pg_run_bar").style.width = percent + "%";
			document.getElementById("pg_run_percent").textContent = "%" + percent;
			document.getElementById("pg_run_now").textContent = label;
		}

		function pg_install_stream_done(title) {
			if (pg_install_finished === true) { return; }
			pg_install_finished = true;
			if (pg_install_poll_timer) { clearInterval(pg_install_poll_timer); }
			document.getElementById("pg_run_bar").style.width = "100%";
			document.getElementById("pg_run_percent").textContent = "%100";
			document.getElementById("pg_run_now").textContent = title;
		}

		function pg_install_stream_complete(html) {
			pg_install_finished = true;
			if (pg_install_poll_timer) { clearInterval(pg_install_poll_timer); }
			$("#pg_run_result").html(html);
			pg_install_focus_result();
			pg_install_apply_design();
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

		function pg_install_apply_design() {
			var holder = $("#pg_design_apply");
			if (holder.length === 0) { return; }
			var done = $("#pg_run_result .pg-install-done, #pg_install_owed .pg-install-done");
			var working = "' . escape_javascript(lang('Installing the design template…')) . '";
			done.addClass("d-none");
			holder.removeClass("d-none").html("<div class=\"small fg-secondary mt-5\"><span class=\"spinner-border spinner-border-sm me-3\"></span>" + working + "</div>");
			pg_install_say_now(working);
			$.ajax({
				url: window.location.pathname + "?install_action=design_template",
				type: "POST",
				dataType: "json",
				timeout: 0,
				data: { key: holder.attr("data-key") }
			}).done(function(answer) {
				if ((answer) && (answer.ok)) {
					pg_install_stream_step("design_1", pg_install_seconds(), "' . escape_javascript(lang('Installed the design template')) . '",
						answer.design + (answer.look ? " · " + answer.look : "") + (answer.palette ? " · " + answer.palette : "") + " · " + "' . escape_javascript(lang('{var:1} pages')) . '".replace("{var:1}", answer.pages) + (answer.home ? " · ' . escape_javascript(lang('Home Page')) . ': " + answer.home : ""), "ok", 100);
					pg_install_stream_step("design_2", pg_install_seconds(), "' . escape_javascript(lang('Removed the pages and page styles of the starter site')) . '",
						"' . escape_javascript(lang('{var:1} pages, {var:2} page styles')) . '".replace("{var:1}", answer.removed.pages).replace("{var:2}", answer.removed.styles), "ok", 100);
					if (answer.mail) {
						pg_install_stream_step("design_3", pg_install_seconds(), "' . escape_javascript(lang('Switched on the shipping e-mail')) . '", "' . escape_javascript(lang('My Campaign Profiles')) . '", "ok", 100);
					}
					holder.addClass("d-none").empty();
					done.removeClass("d-none");
					pg_install_say_now("' . escape_javascript(lang('The installation is complete')) . '");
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
				"<div class=\"alert theme-warning d-flex gap-3 align-items-start mt-5 mb-0\"><i class=\"bi bi-exclamation-triangle-fill\"></i><div class=\"flex-grow-1\">" +
				"<b>' . escape_javascript(lang('The design template could not be installed.')) . '</b>" +
				"<div class=\"small mt-1\">" + safe.innerHTML + "</div>" +
				"<div class=\"small mt-1\">' . escape_javascript(lang('The site is installed as the starter site, with its own pages and page styles.')) . '</div>" +
				(retry ? "<div class=\"d-flex gap-3 flex-wrap mt-3\"><button type=\"button\" class=\"btn btn-solid theme-primary\" onclick=\"pg_install_apply_design();\"><i class=\"bi bi-arrow-repeat me-1\"></i>' . escape_javascript(lang('Try again')) . '</button></div>" : "") +
				"</div></div>");
			$("#pg_run_result .pg-install-done, #pg_install_owed .pg-install-done").removeClass("d-none");
			pg_install_say_now("");
		}

		// The progress file carries the steps, what the runner is doing right now, the notes of
		// every version (which statements were already in place) and, when a step failed, the
		// version, the message and the statement.  "after" runs once with the answer.
		function pg_install_poll(after) {
			$.get(window.location.pathname, {
				install_action: "progress",
				progress_id: $("#progress_id").val(),
				at: new Date().getTime()
			}, null, "json").done(function(answer) {
				if ((!answer) || (!answer.steps)) { if (after) { after(null); } return; }
				if (answer.restore) { $("#restore_id").val(answer.restore); }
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
					pg_install_stream_done("' . escape_javascript(lang('The installation is complete')) . '");
					if (pg_install_poll_timer) { clearInterval(pg_install_poll_timer); }
				}
				if (after) { after(answer); }
			}).fail(function() {
				if (after) { after(null); }
			});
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
			$("#pg_run_result").html(
				"<div class=\"alert theme-danger d-flex gap-3 align-items-start mt-5 mb-0\"><i class=\"bi bi-exclamation-triangle-fill\"></i><div class=\"flex-grow-1\">" +
				"<b>' . escape_javascript(lang('The upgrade stopped at version')) . ' " + safe_version.innerHTML + "</b>" +
				"<div class=\"small mt-1\">" + safe.innerHTML + "</div>" +
				(error.statement ? "<div class=\"small font-monospace fg-secondary mt-1\">" + safe_statement.innerHTML + "</div>" : "") +
				notes +
				"<div class=\"small mt-3\">' . escape_javascript(lang('The versions before it are recorded, and every step can be run again: start the upgrade once more and it continues from here. If the same statement fails again, the message above says what the database objected to.')) . '</div>" +
				"<div class=\"d-flex gap-3 flex-wrap mt-3\"><button type=\"button\" class=\"btn btn-solid theme-primary\" onclick=\"pg_install_retry();\"><i class=\"bi bi-arrow-repeat me-1\"></i>' . escape_javascript(lang('Try again')) . '</button></div>" +
				"</div></div>");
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

		var pg_upgrade_success_html = ' . json_encode('
			<div class="alert theme-success d-flex gap-3 align-items-start mt-5 mb-0">
				<i class="bi bi-check-circle-fill"></i>
				<div class="flex-grow-1">
					<b>' . lang('The upgrade is complete') . '</b> <span class="fg-secondary">{from} → {to} · {count}</span>
					<div class="d-flex gap-3 flex-wrap mt-3">
						<a class="btn btn-solid theme-primary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/"><i class="bi bi-arrow-right me-1"></i>' . lang('Control Panel') . '</a>
						<a class="btn btn-outline theme-secondary" href="' . OUTPUT_PATH . '" target="_blank"><i class="bi bi-eye me-1"></i>' . lang('View Site') . '</a>
					</div>
				</div>
			</div>') . ';

		function pg_upgrade_seconds() {
			return ((new Date().getTime() - pg_upgrade_started_at) / 1000).toFixed(1);
		}

		function pg_upgrade_add_line(label, detail, state) {
			var percent = Math.min(99, Math.round((pg_upgrade_applied / Math.max(1, pg_upgrade_total)) * 100));
			pg_install_stream_step(pg_upgrade_line, pg_upgrade_seconds(), label, detail, state, percent);
			pg_upgrade_line++;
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
			$("#pg_run_result").empty();
			$("#pg_run_bar").css("width", "0");
			$("#pg_run_percent").text("%0");
			$("#pg_run_now").text("' . escape_javascript(lang('Please Wait')) . '");
			$("#pg_run_area").removeClass("d-none");
			$("#pg_upgrade_actions").addClass("d-none");
			pg_install_focus_run();
			$("#pg_upgrade_backup_row").addClass("d-none");
			$("#pg_install_mode_card").closest(".card").addClass("d-none");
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
			pg_upgrade_step();
		}

		function pg_upgrade_step() {
			if (pg_upgrade_timer) { clearTimeout(pg_upgrade_timer); pg_upgrade_timer = null; }
			if (pg_upgrade_current) {
				$("#pg_run_now").text("' . escape_javascript(lang('Version')) . ' " + pg_upgrade_current);
			}
			$.ajax({
				url: window.location.pathname,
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
			pg_upgrade_failures = 0;
			if (answer.session) { pg_upgrade_session_lost(answer.error); return; }
			if (answer.notes) {
				$.each(answer.notes, function(version, notes) { pg_install_notes[version] = notes; });
			}
			if ((answer.last) && (answer.last.message)) {
				pg_upgrade_add_line("' . escape_javascript(lang('The last run stopped at')) . ' " + answer.last.version,
					answer.last.message + (answer.last.statement ? " — " + answer.last.statement : ""), "warning");
			}
			if (answer.locked) {
				// another request holds the lock: a cron, another tab, or the previous request
				// of this very screen, which the web server gave up on while the server kept going.
				// The lock goes away with that connection, so we simply ask again in a moment.
				pg_upgrade_lock_waits++;
				$("#pg_run_now").text(answer.error || "");
				if (pg_upgrade_lock_waits === 1) {
					pg_upgrade_add_line("' . escape_javascript(lang('Another upgrade is running')) . '", answer.error || "", "warning");
				}
				if (pg_upgrade_lock_waits > 720) {
					pg_upgrade_stop("' . escape_javascript(lang('Another upgrade has held the lock for an hour. Refresh this screen to see where it is.')) . '", true);
					return;
				}
				pg_upgrade_timer = setTimeout(pg_upgrade_step, 5000);
				return;
			}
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
				pg_install_stream_error({ version: answer.failed, message: answer.error, statement: answer.statement });
				return;
			}
			if (answer.done) {
				pg_upgrade_active = false;
				// the last steps an installation that was cut still owed, run by this request
				$.each(answer.owed || [], function(index, line) {
					pg_upgrade_add_line(line[0], line[1], line[2]);
				});
				pg_upgrade_add_line("' . escape_javascript(lang('The upgrade is complete')) . '", pg_upgrade_to, "ok");
				pg_install_stream_done("' . escape_javascript(lang('The upgrade is complete')) . '");
				var count = "' . escape_javascript(lang('{var:1} versions were applied')) . '".replace("{var:1}", pg_upgrade_applied);
				if (pg_upgrade_applied === 0) { count = "' . escape_javascript(lang('the versions were applied by the other run')) . '"; }
				var success = "<div class=\"pg-install-done\">" + pg_upgrade_success_html.replace("{from}", pg_upgrade_from).replace("{to}", pg_upgrade_to).replace("{count}", count) + "</div>";
				if (answer.design_key) {
					var holder = document.createElement("div");
					holder.id = "pg_design_apply";
					holder.className = "d-none";
					holder.setAttribute("data-key", answer.design_key);
					success += holder.outerHTML;
				}
				pg_install_stream_complete(success);
				return;
			}
			pg_upgrade_current = answer.next || "";
			pg_upgrade_step();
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
			pg_upgrade_failures++;
			var what = "";
			if (status === "parsererror") { what = "' . escape_javascript(lang('the answer could not be read')) . '"; }
			if (status === "timeout") { what = "' . escape_javascript(lang('timeout')) . '"; }
			if ((xhr) && (xhr.status)) { what += (what ? " · " : "") + "HTTP " + xhr.status; }
			if (!what) { what = status || ""; }
			if (pg_upgrade_failures <= 3) {
				if (pg_upgrade_failures === 1) {
					pg_upgrade_add_line("' . escape_javascript(lang('The server did not answer')) . '", what + " · ' . escape_javascript(lang('asking again')) . '", "warning");
				}
				pg_upgrade_timer = setTimeout(pg_upgrade_step, 5000);
				return;
			}
			pg_upgrade_add_line("' . escape_javascript(lang('The server did not answer')) . '", what, "error");
			pg_upgrade_stop("' . escape_javascript(lang('The connection to the server was lost while a version was being applied. The server may still be working on it, or a limit stopped it. The versions before it are recorded, so the upgrade can continue from the same version.')) . '" + (pg_upgrade_current ? " (" + pg_upgrade_current + ", " + what + ")" : ""), false);
		}

		function pg_upgrade_stop(message, refresh_only) {
			pg_upgrade_active = false;
			$("#pg_run_now").text("");
			var safe = document.createElement("div");
			safe.textContent = message;
			$("#pg_run_result").html(
				"<div class=\"alert theme-warning d-flex gap-3 align-items-start mt-5 mb-0\"><i class=\"bi bi-exclamation-triangle-fill\"></i><div class=\"flex-grow-1\">" +
				"<div class=\"small\">" + safe.innerHTML + "</div>" +
				"<div class=\"d-flex gap-3 flex-wrap mt-3\">" +
				(refresh_only ? "" : "<button type=\"button\" class=\"btn btn-solid theme-primary\" onclick=\"pg_upgrade_resume();\"><i class=\"bi bi-arrow-repeat me-1\"></i>' . escape_javascript(lang('Continue')) . '</button>") +
				"<a class=\"btn btn-outline theme-secondary\" href=\"" + window.location.pathname + "\"><i class=\"bi bi-arrow-clockwise me-1\"></i>' . escape_javascript(lang('Refresh')) . '</a>" +
				"</div></div></div>");
			pg_install_focus_result();
		}

		function pg_upgrade_session_lost(message) {
			pg_upgrade_active = false;
			$("#pg_run_now").text("");
			var safe = document.createElement("div");
			safe.textContent = message || "";
			$("#pg_run_result").html(
				"<div class=\"alert theme-danger d-flex gap-3 align-items-start mt-5 mb-0\"><i class=\"bi bi-exclamation-triangle-fill\"></i><div class=\"flex-grow-1\">" +
				"<b>' . escape_javascript(lang('Your session expired')) . '</b>" +
				"<div class=\"small mt-1\">" + safe.innerHTML + "</div>" +
				"<div class=\"small mt-1\">' . escape_javascript(lang('The versions that were applied are recorded. Sign in again and open this screen; the upgrade continues from the version that was recorded last.')) . '</div>" +
				"<div class=\"d-flex gap-3 flex-wrap mt-3\"><a class=\"btn btn-solid theme-primary\" href=\"" + window.location.pathname + "\"><i class=\"bi bi-arrow-clockwise me-1\"></i>' . escape_javascript(lang('Refresh')) . '</a></div>" +
				"</div></div>");
			pg_install_focus_result();
		}

		// A request that ended without its end (the server cut it off) is posted again with the
		// id of the installation, and goes on from what the requests before it wrote down. Only a cut
		// at the same point as the one before says that the installation stopped, with a button
		// that continues.
		var pg_install_cut_point = null;

		// The server that cut the request may need a moment before it answers again: the
		// progress file is asked a few times, two seconds apart, before the cut is judged.
		function pg_install_poll_after_cut(tries) {
			pg_install_poll(function(answer) {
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
				(id ? "<div class=\"small mt-1\">' . escape_javascript(lang('It was started again and stopped at the same point. What was done is kept, and Continue goes on from there.')) . '</div>" +
				"<div class=\"d-flex gap-3 flex-wrap mt-3\"><button type=\"button\" class=\"pg-button pg-button-fill\" onclick=\"pg_install_continue_after_cut();\"><i class=\"bi bi-arrow-repeat me-1\"></i>' . escape_javascript(lang('Continue')) . '</button></div>" : ""));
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

		function pg_install_stream_failed(message) {
			if (pg_install_poll_timer) { clearInterval(pg_install_poll_timer); }
			$("#pg_run_result").html("<div class=\"alert theme-danger d-flex gap-3 mt-5 mb-0\"><i class=\"bi bi-exclamation-triangle-fill\"></i><div>" + message + "</div></div>");
			pg_install_focus_result();
		}

		// The install form is one long form, and the wizard only changes how it is presented.
		// Without JavaScript every step stays visible, so the form still works.
		var pg_install_step = 1;

		var pg_install_step_titles = {
			1: "' . escape_javascript(lang('Source')) . '",
			2: "' . escape_javascript(lang('Software Language')) . '",
			3: "' . escape_javascript(lang('Site Design')) . '",
			4: "' . escape_javascript(lang('Database')) . '",
			5: "' . escape_javascript(lang('Administrator')) . '",
			6: "' . escape_javascript(lang('Installation')) . '"
		};

		var pg_install_step_word = "' . escape_javascript(lang('Step')) . '";

		var pg_install_step_count = "' . escape_javascript(lang('{var:1} of {var:2}')) . '";

		// Every step checks its own fields before the wizard moves on, so nobody lands on the
		// summary with an empty database or administrator.  Going back is always allowed.
		function pg_install_check_step(step) {
			var problems = [];
			$("#install_fields .is-invalid").removeClass("is-invalid");
			$("#install_fields [aria-invalid]").removeAttr("aria-invalid");

			if (step === 1) {
				if (!$("#install_from_folder").val()) {
					problems.push("' . escape_javascript(lang('Please choose what the site should be installed from.')) . '");
				}
			}

			if (step === 2) {
				if (!$("#default_software_language").val()) {
					$("#default_software_language").addClass("is-invalid").attr("aria-invalid", "true");
					problems.push("' . escape_javascript(lang('Default Language is required.')) . '");
				}
			}

			if (step === 4) {
				var database_fields = {
					db_host: "' . escape_javascript(lang('Database Hostname is required.')) . '",
					db_username: "' . escape_javascript(lang('Database Username is required.')) . '",
					db_database: "' . escape_javascript(lang('Database Name is required.')) . '"
				};
				$.each(database_fields, function(field, message) {
					if (!$.trim($("#" + field).val())) {
						$("#" + field).addClass("is-invalid").attr("aria-invalid", "true");
						problems.push(message);
					}
				});
			}

			if (step === 5) {
				var administrator_fields = {
					admin_username: "' . escape_javascript(lang('Username is required.')) . '",
					admin_email_address: "' . escape_javascript(lang('E-mail Address is required.')) . '",
					admin_confirm_email_address: "' . escape_javascript(lang('Confirm E-mail Address is required.')) . '",
					admin_password: "' . escape_javascript(lang('Password is required.')) . '",
					admin_confirm_password: "' . escape_javascript(lang('Confirm Password is required.')) . '"
				};
				// A restored backup keeps its own name, so the field is hidden and not asked.
				if (!$("#pg_site_name_row").hasClass("d-none") && !$.trim($("#site_name").val())) {
					$("#site_name").addClass("is-invalid").attr("aria-invalid", "true");
					problems.push("' . escape_javascript(lang('Site name is required.')) . '");
				}
				$.each(administrator_fields, function(field, message) {
					if (!$.trim($("#" + field).val())) {
						$("#" + field).addClass("is-invalid").attr("aria-invalid", "true");
						problems.push(message);
					}
				});
				if ($.trim($("#admin_email_address").val()) && ($.trim($("#admin_email_address").val()) !== $.trim($("#admin_confirm_email_address").val()))) {
					$("#admin_email_address, #admin_confirm_email_address").addClass("is-invalid").attr("aria-invalid", "true");
					problems.push("' . escape_javascript(lang('The two administrator e-mail addresses you entered did not match.')) . '");
				}
				if ($("#admin_password").val() && ($("#admin_password").val() !== $("#admin_confirm_password").val())) {
					$("#admin_password, #admin_confirm_password").addClass("is-invalid").attr("aria-invalid", "true");
					problems.push("' . escape_javascript(lang('The two administrator passwords you entered did not match.')) . '");
				} else if ($("#admin_password").val() && (Array.from($("#admin_password").val()).length < ' . (int) pg_password_min_length() . ')) {
					// The server counts characters (mb_strlen()), so an emoji is one.
					$("#admin_password, #admin_confirm_password").addClass("is-invalid").attr("aria-invalid", "true");
					problems.push("' . escape_javascript(pg_password_refusal('', false, '')) . '");
				}
			}

			return problems;
		}

		// As soon as the database step is left we ask the server whether a site is already in that
		// database, so the question about replacing it is asked here instead of after the install
		// button was pressed.
		function pg_install_check_database_state() {
			if ((!$.trim($("#db_host").val())) || (!$.trim($("#db_database").val()))) { return; }
			$.post(window.location.pathname, {
				install_action: "test_database",
				token: $("input[name=token]").val(),
				db_host: $("#db_host").val(),
				db_username: $("#db_username").val(),
				db_password: $("#db_password").val(),
				db_database: $("#db_database").val()
			}, null, "json").done(function(answer) {
				if (answer.state === "warning") {
					$("#pg_reinstall_box").removeClass("d-none");
				} else if (answer.state === "ok") {
					$("#pg_reinstall_box").addClass("d-none");
					$("#reinstall_software").prop("checked", false);
				}
			});
		}

		function pg_install_show_problems(step, problems) {
			var panel = $(".pg-step-panel[data-panel=" + step + "] .card-body");
			panel.find(".pg-step-problem").remove();
			if (problems.length === 0) { return; }
			var list = "";
			$.each(problems, function(index, message) { list += "<div>" + message + "</div>"; });
			panel.prepend("<div class=\"alert theme-danger small d-flex gap-3 pg-step-problem\" role=\"alert\"><i class=\"bi bi-exclamation-triangle\" aria-hidden=\"true\"></i><div>" + list + "</div></div>");
		}

		// move_focus is true when a person changed the step (Continue, Back, the rail): the
		// panel that held the focused button is hidden, so focus goes to the new step.
		function pg_install_set_step(step, move_focus) {
			if (step < 1) { step = 1; }
			if (step > 6) { step = 6; }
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
					if (check === 4) {
						pg_install_check_database_state();
					}
				}
			}
			var previous_step = pg_install_step;
			pg_install_step = step;
			$(".pg-step-panel").removeClass("active");
			$(".pg-step-panel[data-panel=" + step + "]").addClass("active");
			$(".pg-wizard-grid").not(".pg-upgrade-grid").toggleClass("pg-wide-step", step === 3);
			$(".pg-install-step").each(function() {
				var number = parseInt($(this).attr("data-step"), 10);
				var item = $(this).closest(".stepper-item");
				item.toggleClass("active", number <= step);
				item.toggleClass("done theme-success", number < step);
				$(this).find(".pg-step-done-text").prop("hidden", number >= step);
				if (number === step) { $(this).attr("aria-current", "step"); } else { $(this).removeAttr("aria-current"); }
			});
			$("#pg_step_number").text(step);
			$("#pg_step_title").text(pg_install_step_titles[step]);
			$("#pg_step_status").text(pg_install_step_word + " " + pg_install_step_count.replace("{var:1}", step).replace("{var:2}", 6) + ": " + pg_install_step_titles[step]);
			$("#pg_progress_bar").css("width", Math.round(step * 100 / 6) + "%");
			$("#install_submit_nav").toggleClass("d-none", step !== 6);
			if (step === 3) { pg_install_update_design(); }
			if (step === 6) { pg_install_update_review(); }

			// a refused step: its first marked field, else the header of the refused panel, else
			// (nothing to point at on the same step) focus stays and the alert speaks
			if (move_focus === true) {
				var invalid = $(".pg-step-panel[data-panel=" + step + "] [aria-invalid]").first();
				if ((refused) && (invalid.length > 0) && (invalid.is(":visible"))) {
					invalid.trigger("focus");
					return;
				}
				if ((!refused) || (step !== previous_step)) {
					var header = $(".pg-step-panel[data-panel=" + step + "] .card-header").first();
					header.attr("tabindex", "-1");
					if (header.length > 0) { header[0].focus({ preventScroll: true }); }
				}
			}
			$("html, body").animate({ scrollTop: 0 }, 200);
		}

		function pg_install_update_review() {
			var folder = $("#install_from_folder").val();
			$("#pg_review_folder").text(folder ? folder : "-");
			$("#pg_review_language").text($("#default_software_language option:selected").text());
			var review_design = $.trim($(".pg-design.selected .pg-design-name").first().text()) || "-";
			if ($(".pg-design.selected").hasClass("pg-design-template")) {
				review_design += " · " + ($("input[name=design_template_look]:checked").attr("data-name") || "") + " · " + ($("input[name=design_template_palette]:checked").attr("data-name") || "");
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

		// The look and the palette pickers take the template\'s own; both stay changeable.
		function pg_install_apply_template_theme(card) {
			$("input[name=design_template_look]").filter(function() { return this.value === (card.attr("data-look") || ""); }).prop("checked", true);
			$("input[name=design_template_palette]").filter(function() { return this.value === (card.attr("data-palette") || ""); }).prop("checked", true);
		}

		function pg_install_update_preview() {
			var card = $(".pg-design.selected");
			var template = card.hasClass("pg-design-template");
			$("#pg_design_custom").toggleClass("d-none", !template);
			$("#pg_design_palette_name").text($("input[name=design_template_palette]:checked").attr("data-name") || "");
			pg_install_update_tiles();
			if (!template) { return; }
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
			var look = $("input[name=design_template_look]:checked").val() || "";
			var palette = $("input[name=design_template_palette]:checked").val() || "";
			var tour = pg_install_preview_url("design_tour", card.attr("data-design"), "", look, palette);
			$("#pg_design_tour, #pg_design_tour_cover").attr("href", tour);
			// drawn only when it can be seen
			if (!$(".pg-step-panel[data-panel=3]").hasClass("active")) { return; }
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
			$.get(window.location.pathname, { install_action: "designer_i18n", language: language }, null, "json").done(function(map) {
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
			var source = $(element).attr("data-source");
			$(".pg-source").not(".pg-design").removeClass("selected");
			$(element).addClass("selected");
			$(element).find(".pg-choice-input").prop("checked", true);
			$("#pg_zip_area").toggleClass("d-none", source !== "upload");
			$("#pg_site_name_row").toggleClass("d-none", source !== "starter");
			if (source === "starter") {
				$("#install_from_folder").val($(element).attr("data-folder"));
			} else if (source === "backup") {
				$("#install_from_folder").val($("#pg_backup_select").val());
			} else {
				$("#install_from_folder").val("");
			}
			pg_install_update_design();
		}

		function pg_install_update_mode() {
			var upgrading = ($("#upgrade").length > 0) && ($("#upgrade").is(":checked"));
			$("#install_fields").css("display", "").toggleClass("d-none", upgrading);
			$("#pg_progress_row").toggleClass("d-none", upgrading);
			$("#pg_install_hero").toggleClass("d-none", upgrading);
			$("#pg_existing_site_warning").toggleClass("d-none", upgrading);
			$("#pg_upgrade_panel").css("display", "").toggleClass("d-none", !upgrading);
			$("#pg_install_mode_card").toggleClass("selected", !upgrading);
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
				pg_install_set_step(pg_install_step + 1, true);
			});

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

			$("#pg_backup_select").on("change", function() {
				pg_install_select_source($(this).closest(".pg-source")[0]);
			});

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
			$("#pg_install_frame").on("load", function() {
				if ((pg_install_continue_id !== "") && (pg_install_started === true) && (pg_install_finished === false)) {
					pg_install_continue_id = "";
					pg_install_resuming = true;
					$("#submit").trigger("click");
					return;
				}
				if ((pg_install_started === true) && (pg_install_finished === false)) {
					pg_install_poll_after_cut(5);
				}
			});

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

			// test the database connection without writing anything
			$("#pg_test_database").on("click", function() {
				var button = $(this);
				var result = $("#pg_test_result");
				button.prop("disabled", true);
				$("#pg_test_hint").text("' . escape_javascript(lang('Please Wait')) . '");
				result.addClass("d-none");
				$.post(window.location.pathname, {
					install_action: "test_database",
					token: $("input[name=token]").val(),
					db_host: $("#db_host").val(),
					db_username: $("#db_username").val(),
					db_password: $("#db_password").val(),
					db_database: $("#db_database").val()
				}, null, "json").done(function(answer) {
					var style = "theme-danger";
					if (answer.state === "ok") { style = "theme-success"; }
					if (answer.state === "warning") { style = "theme-warning"; }
					result.attr("class", "alert small mt-3 mb-0 " + style).text(answer.message);
				}).fail(function() {
					result.attr("class", "alert small mt-3 mb-0 theme-danger").text("' . escape_javascript(lang('The connection could not be tested. Please try again.')) . '");
				}).always(function() {
					button.prop("disabled", false);
					$("#pg_test_hint").text("");
				});
			});

			// a copy of the database before the first step, written by the server
			$("#pg_upgrade_backup").on("click", function() {
				var button = $(this);
				var result = $("#pg_upgrade_backup_result");
				button.prop("disabled", true);
				$("#submit").prop("disabled", true);
				result.attr("class", "small fg-secondary").text("' . escape_javascript(lang('The backup is being written. Depending on the size of the database this takes between a few seconds and a few minutes.')) . '");
				$.ajax({
					url: window.location.pathname,
					type: "POST",
					dataType: "json",
					timeout: 0,
					data: { install_action: "backup_database", token: $("input[name=token]").val() }
				}).done(function(answer) {
					if ((answer) && (answer.ok)) {
						result.attr("class", "small fg-success").text("' . escape_javascript(lang('The backup is ready')) . ': data/backups/" + answer.folder + "/sql.sql · " + answer.size + " · " + answer.seconds + " s");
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
				$("#pg_run_percent").text("%0");
				$("#progress_id").val(pg_install_make_id());
				pg_install_poll_timer = setInterval(pg_install_poll, 700);
				$("#install_form").attr("target", "pg_install_frame");
				$("#pg_run_area").removeClass("d-none");
				if (upgrading) {
					$("#pg_upgrade_actions").addClass("d-none");
					$("#pg_install_mode_card").closest(".card").addClass("d-none");
				} else {
					$("#pg_install_actions").addClass("d-none");
					$("#pg_reinstall_box").addClass("d-none");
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

			$("input[name=design_template_look], input[name=design_template_palette]").on("change", function() {
				pg_install_update_preview();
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

			pg_install_set_step((error_step > 0) ? error_step : 1);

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

			$upgrade_session_token = (string) ($_SESSION['software']['token'] ?? '');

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

			add_install_step(lang('The upgrade is complete'), $software_version);

		}

		// When the upgrade was streamed we answer with a short result, because the screen that
		// started it is still there and only needs the outcome.
		if ($install_streaming == true) {

			finish_install_stream();

			print '
			<div id="pg_stream_result">
				<div class="alert theme-success d-flex gap-3 align-items-start mt-5 mb-0 pg-install-done">
					<i class="bi bi-check-circle-fill"></i>
					<div class="flex-grow-1">
						<b>' . lang('The upgrade is complete') . '</b> <span class="fg-secondary">' . h($database_version) . ' → ' . h($software_version) . ' · ' . lang(array('string' => '{var:1} versions were applied', 'vars' => $upgrade_applied_count)) . '</span>
						<div class="d-flex gap-3 flex-wrap mt-3">
							<a class="btn btn-solid theme-primary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/"><i class="bi bi-arrow-right me-1"></i>' . lang('Control Panel') . '</a>
							<a class="btn btn-outline theme-secondary" href="' . OUTPUT_PATH . '" target="_blank"><i class="bi bi-eye me-1"></i>' . lang('View Site') . '</a>
						</div>
					</div>
				</div>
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

			if ($automated_upgrade_via == 'session') {

				header('Location: ../welcome.php');

				print 'complete';

			} else {

				header('Content-Type: text/plain; charset=utf-8');

				print 'ok: ' . $database_version . ' -> ' . $software_version . ' (' . count($upgrade_result['applied']) . ' versions applied)' . "\n";

			}

			// else this is not being run from an automated upgrade, so display full confirmation HTML

		}
		else {

			print
			get_header() . '
			<nav id="header" class="navbar sticky-top rounded-0 navbar-expand border-bottom shadow-sm bg-body pg-print-none">
				  <ul class="navbar-nav me-auto">
					<li class="nav-item"><button onclick="javascript:history.go(-1)" type="button" class="nav-link" title="' . h(lang('Cancel')) . '" aria-label="' . h(lang('Cancel')) . '"><span class=" material-icons">arrow_back</span></button></li>
				  </ul>
				  <ul class="navbar-nav ms-auto">	
					<li class="nav-item pg-menu-wrap no-popover"  title="' . lang('Software Theme') . '">
						<button class="nav-link nav-link-sm position-relative pg-menu-caret d-none" data-bs-toggle="menu" data-bs-placement="bottom-end" id="bd-theme" type="button"><span class="bi bi-circle-half"></span></button>
						<ul aria-labelledby="bd-theme" class="menu shadow pg-menu-end p-1 bg-body backdrop mt-nav-link-sm border-dropdown-menu" data-bs-popper="static" style="--bs-menu-min-width: 8rem;">
							<li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center" data-bs-theme-value="light" type="button"><i class="bi bi-sun-fill m-3"></i>' . lang('Light') . '</button></li>
							<li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center active" data-bs-theme-value="dark" type="button"><i class="bi bi-moon-stars-fill m-3"></i>' . lang('Dark') . '</button></li>
							<li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center" data-bs-theme-value="auto" type="button"><i class="bi bi-circle-half m-3"></i>' . lang('Auto') . '</button></li>
						</ul>
					</li>
				  </ul>
			</nav>
			<main id="content" class="container">
			    <div class="row">
			      	<div class="col-12">
			        	<div class="row mb-3  flex-wrap">
			        	    <div class="col-12 sm:col-12 text-center md:text-start">
			        	        <h2 class="d-inline-block ">' . lang('Installation') . '</h2>
			        	    </div>
			        	</div>
			        </div>
					<div class="col-12 md:col-8 md:offset-2">
						<div class="card my-12 border-4">
							<div class="card-body">
								<h4 class="fg-success text-center"><span class="material-icons" style="line-height:1em;font-size:4em;">check_circle</span><br/>' . lang(array('string'=>'Congratulations, the software has been upgraded successfully from version {var:1} to {var:2}.','vars'=>array($database_version,$software_version) )) . '</h4>
							</div>
							<div class="card-footer">
								<div class="text-center"><a class="btn" href="../" class="button_primary">' . lang('Continue') . '<span class="ms-1 material-icons">arrow_forward</span></a></div>
							</div>
						</div>
					</div>
			    </div>
			</main>' . get_footer();

			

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

				log_activity(lang('access denied to submit installation form because visitor\'s session expired or because request might have come from an unauthorized location'), get_install_log_username());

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
	
		$liveform->validate_required_field('db_host', lang('Database Hostname is required.'));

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

		if (($liveform->get_field_value('design_template') != '') && ($liveform->get_field_value('design_template') != 'standard')) {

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

					// initialize variable
					$software_installed = false;

					// get all tables in database in order to determine if software is already installed in new database
					$query = "SHOW TABLES";

					$result = mysqli_query(db::$con, $query) or exit(mysqli_error(db::$con));

					while ($row = mysqli_fetch_row($result)) {

						if (($row[0] == 'config') || ($row[0] == 'page') || ($row[0] == 'user')) {

							$software_installed = true;

						}

					}

					// if software is already installed in new database (the installation's own site,
					// whose versions this request continues, is not one to confirm again)
					if (($software_installed == true) && ($install_upgrade_continues == false)) {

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

		// The administrator's password has the site's minimum length: a new
		// site starts with Require Strong Password off (pg_password_refusal()).
		if (($liveform->check_field_error('admin_password') == false) && ($liveform->check_field_error('admin_confirm_password') == false)) {

			$admin_password_refusal = pg_password_refusal($liveform->get_field_value('admin_password'), false, '');

			if ($admin_password_refusal !== '') {

				$liveform->mark_error('admin_password', $admin_password_refusal);

				$liveform->mark_error('admin_confirm_password');

				$liveform->assign_field_value('admin_password', '');

				$liveform->assign_field_value('admin_confirm_password', '');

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

			@session_start();

		}

		// the screen reads the id from the progress file, so it can post again after a cut
		$install_progress_restore_id = $install_restore_new_id;

		// from here on the page is sent to the browser step by step
		start_install_stream();

		// One restore per database at a time: a second window would drop the tables the first
		// one is loading.  The lock goes with the connection when the request ends.
		if (pg_restore_lock($liveform->get_field_value('db_database')) == false) {

			$liveform->mark_error('', lang('Another window is restoring a backup into this database right now. Wait for it to finish, then try again.'));

			return_to_form();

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
			// they will have the correct charset.
			db(

			"ALTER DATABASE `" . e($liveform->get_field_value('db_database')) . "`

				CHARACTER SET = " . $character_set . "

				COLLATE = " . $character_set . "_unicode_ci");

			add_install_step(lang('Set the character set'), $character_set . '_unicode_ci');

			$install_restore = pg_restore_begin($install_directory_path, $liveform->get_field_value('db_database'), $liveform->get_field_value('db_host'), $install_restore_new_id);

			if ($install_restore['dropped'] > 0) {

				add_install_step(lang('Removed the tables of an unfinished restore'), lang(array('string' => '{var:1} tables', 'vars' => $install_restore['dropped'])));

			}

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
		$install_restore_failed = function ($message, $statement, $extracting = false) use (&$install_restore, $liveform) {

			pg_restore_discard();

			log_activity(lang(array('string' => 'The backup {var:1} could not be restored: {var:2} The site was not changed.', 'vars' => array($install_restore['folder'], $message))), get_install_log_username());

			if ($extracting == true) {

				$liveform->mark_error('', lang('The archive could not be extracted') . ': ' . h($message) . (($statement != '') ? ' — <code>' . h($statement) . '</code>' : '') . '<br>' . lang('The site was not changed: nothing was loaded from the archive, and what was extracted has been removed.'));

			} else {

				$liveform->mark_error('', lang('There was an error while the database was being initialized. Please contact the software provider and include the error that appears next. MySQL error') . ': ' . h($message) . (($statement != '') ? ' — <code>' . h($statement) . '</code>' : '') . '<br>' . lang('The site was not changed: the backup was loaded next to it, and the part that was loaded has been removed.'));

			}

			return_to_form();

		};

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

			add_install_step(lang('Loaded the content of the database'), $install_directory_path . '/sql.sql · ' . lang(array('string' => '{var:1} tables', 'vars' => count($install_restore['tables']))) . ' · ' . convert_bytes_to_string((float) $install_restore['size'], 1));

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

				log_activity(lang(array('string' => 'The backup {var:1} could not be restored: {var:2} The site was not changed.', 'vars' => array($install_restore['folder'], $install_restore_refusal))), get_install_log_username());

				$liveform->mark_error('', h($install_restore_refusal) . '<br>' . lang('The site was not changed: the backup was loaded next to it, and the part that was loaded has been removed.'));

				return_to_form();

			}

		}

		$install_restore_swap = pg_restore_swap($install_restore, get_tables());

		if ($install_restore_swap['ok'] == false) {

			// Nothing was renamed, so the site is still the old one and the loaded tables stay
			// where they are: trying again only repeats the rename.
			if ($install_restore_swap['retry'] == true) {

				$install_restore_save();

				$liveform->mark_error('', h($install_restore_swap['error']) . '<br>' . lang('The site was not changed. The loaded backup is kept, so trying again only puts it in place.'));

				return_to_form();

			}

			$install_restore_failed($install_restore_swap['error'], '');

		}

		add_install_step(lang('Put the loaded tables in place of the old ones'), lang(array('string' => '{var:1} tables', 'vars' => $install_restore_swap['tables'])) . ' · ' . lang(array('string' => '{var:1} old tables removed', 'vars' => $install_restore_swap['removed'])));

		$install_restore_save();

		// The tables are now the backup's (or the starter site's). What
		// pg_schema_has() remembered in data/temp was about the replaced ones,
		// and a backup of the same version runs no upgrade that would clear it;
		// the sign-in path reads those answers before it names a column.
		if (function_exists('pg_schema_cache_clear')) {
			pg_schema_cache_clear();
		}

		// If the MySQL server supports utf8mb4, then convert all tables that were
		// created above from utf8 to utf8mb4.  The sql.sql file has utf8 set by default
		// so that is why this is necessary.  A table that is already in the right character
		// set is left alone: converting it changes nothing, and on MySQL it copies the whole
		// table, which on a large table takes longer than a request may run.
		$character_set = (version_compare(preg_replace('#[^0-9\.]#', '', mysqli_get_server_info(db::$con)), '5.5.3', '>=') == true) ? 'utf8mb4' : 'utf8';

		if ($character_set == 'utf8mb4') {

			$tables = db_values(
				"SELECT t.TABLE_NAME
				FROM information_schema.TABLES AS t
				WHERE
					(t.TABLE_SCHEMA = DATABASE())
					AND (t.TABLE_TYPE = 'BASE TABLE')
					AND (
						(t.TABLE_COLLATION <> 'utf8mb4_unicode_ci')
						OR (t.TABLE_COLLATION IS NULL)
						OR EXISTS (
							SELECT 1
							FROM information_schema.COLUMNS AS c
							WHERE
								(c.TABLE_SCHEMA = t.TABLE_SCHEMA)
								AND (c.TABLE_NAME = t.TABLE_NAME)
								AND (c.COLLATION_NAME IS NOT NULL)
								AND (c.COLLATION_NAME <> 'utf8mb4_unicode_ci')))");

			foreach ($tables as $table) {

				db(

				"ALTER TABLE `" . $table . "`

					CONVERT TO CHARACTER SET " . $character_set . "

					COLLATE " . $character_set . "_unicode_ci");

				// We were having an issue with MariaDB (and maybe MySQL)
				// where the default character set was not set for tables
				// with only number type columns after the command above was run,
				// so we have to run the following similar command also.
				// We don't know why.
				db(

				"ALTER TABLE `" . $table . "`

					CHARACTER SET " . $character_set . "

					COLLATE " . $character_set . "_unicode_ci");

			}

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

		// The site's host name and path. The starter dump carries the path it was
		// made on (/dev/); init.php corrects it on the first web request, but a job
		// run from the command line reads PATH from this column, so an installation
		// from the command line linked its e-mails to /dev/ until the site was opened.
		$result = db_q("UPDATE config SET hostname = ?, path = ?", array((string) $_SERVER['HTTP_HOST'], (string) PATH)) or exit(mysqli_error(db::$con));

		
		// if a settings e-mail address was passed, then use it
		if ($liveform->get_field_value('settings_email_address') != '') {

			$settings_email_address = $liveform->get_field_value('settings_email_address');

			// else a settings e-mail address was not passed, so use admin e-mail address
			
		}
		else {

			$settings_email_address = $liveform->get_field_value('admin_email_address');

		}

		// set e-mail address in various places
		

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

		// A backup keeps its own users.  When it already has the user the form names (the same
		// e-mail address first, otherwise the same username), no second row is added: sign-in
		// reads the first row it finds, so the new one could never be signed into.  That user
		// stays as the backup has it, becomes an administrator if it is not one, and gets the
		// password from the form, so the person who restores can sign in with what they typed.
		$install_admin = db_item(
			"SELECT user_id, user_username, user_email, user_role
			FROM user
			WHERE
				(user_email = '" . escape($liveform->get_field_value('admin_email_address')) . "')
				OR (user_username = '" . escape($liveform->get_field_value('admin_username')) . "')
			ORDER BY (user_email = '" . escape($liveform->get_field_value('admin_email_address')) . "') DESC, user_id
			LIMIT 1");

		$install_admin_message = '';

		// Whether the installer created the administrator (a restored backup may already have it):
		// only that administrator starts on the new dashboard and is signed in by the last screen.
		$install_admin_created = false;

		if ((is_array($install_admin)) && (isset($install_admin['user_id']))) {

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
			$result = db_q(

			"INSERT INTO user (

					user_username,

					user_email,

					user_password,

					user_role,

					user_home,

					user_timestamp)

				VALUES (?, ?, ?, '0', '0', UNIX_TIMESTAMP())",

			array(
				(string) $liveform->get_field_value('admin_username'),
				(string) $liveform->get_field_value('admin_email_address'),
				md5($liveform->get_field_value('admin_password')))) or exit(mysqli_error(db::$con));

			$user_id = mysqli_insert_id(db::$con);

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

		// The files and the design templates come from the backup folder, or from the folder an
		// archive was extracted into.  A backup without one of the two folders leaves the site's
		// own in place: deleting them first would leave the site with none.
		$install_content_path = pg_restore_content_path($install_restore);

		// Each folder is replaced only when the disk holds the backup's files
		// (pg_restore_place_folder()); otherwise the site keeps its own, and a
		// file that could not be written is named instead of passing as copied.
		$install_restore_folders = array(
			'files'   => array(FILE_DIRECTORY_PATH, lang('Copied the files of the site'), lang('The backup has no files folder, so the files of the site were kept')),
			'layouts' => array(LAYOUT_DIRECTORY_PATH, lang('Copied the design templates'), lang('The backup has no layouts folder, so the design templates of the site were kept')),
		);

		foreach ($install_restore_folders as $install_restore_folder => $install_restore_folder_info) {

			if (!is_dir($install_content_path . '/' . $install_restore_folder)) {

				add_install_step($install_restore_folder_info[2], '', 'warning');

				continue;

			}

			$install_placed = pg_restore_place_folder($install_content_path . '/' . $install_restore_folder, $install_restore_folder_info[0]);

			if ($install_placed['ok'] == false) {

				add_install_step($install_placed['error'], '', 'warning');

			} elseif ($install_placed['failed']) {

				add_install_step($install_restore_folder_info[1], lang(array('string' => '{var:1} files could not be copied: {var:2}', 'vars' => array(count($install_placed['failed']), implode(', ', array_slice($install_placed['failed'], 0, 3)) . ((count($install_placed['failed']) > 3) ? ', ...' : '')))), 'warning');

			} else {

				add_install_step($install_restore_folder_info[1], lang(array('string' => '{var:1} files', 'vars' => $install_placed['copied'])));

			}

		}

		// The text of config.php. Every value of the form goes in through
		// pg_config_install_content(), so a password with a quote, a backslash
		// or a closing tag in it is written as the installer used it to connect,
		// and the command-line installation (includes/install_cli.php) writes
		// the same file from the same fields.
		$config_data = pg_config_install_content(function ($field) use ($liveform) {

			return $liveform->get_field_value($field);

		}, generate_encryption_key());

		// A host whose own certificate store cannot verify HTTPS gets the
		// bundled root list (data/cacert.pem) as the CURL_CA_BUNDLE override,
		// so updates, Pinegrap AI and payment calls work from the first
		// request, before the site's own probe (pg_ca_bundle_probe_run())
		// has run. One HEAD request with a five-second limit; a probe that
		// reaches nothing at all says nothing about the store and leaves
		// the setting out: the site then chooses on its own.
		if (function_exists('curl_init') && is_file(dirname(CONFIG_FILE_PATH) . '/cacert.pem')) {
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
		$handle = fopen(CONFIG_FILE_PATH, 'w');
		if ($handle === false) {
			exit(lang('Unable to write to config file. Please check that the data/ directory exists and is writable by the web server.'));
		}
		fwrite($handle, $config_data);
		fclose($handle);

		// This request included the empty config.php; OPcache would serve
		// that copy to the next request until it revalidates.
		pg_opcache_forget(CONFIG_FILE_PATH);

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
		    @file_put_contents(
		        $server_config_target['file'],
		        pg_server_config_default($server_config_target['server']));
		    add_install_step(lang('Wrote the web server rules'), $server_config_target['name']);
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
		    if ($htaccess_content !== false) {
		        $handle = @fopen($server_config_target['file'], 'w');
		        if ($handle == true) {
		            $htaccess_content = str_replace('#RewriteBase /~example/', 'RewriteBase ' . PATH, $htaccess_content);
		            @fwrite($handle, $htaccess_content);
		            @fclose($handle);
		        }
		    }
		}




		// From here on the site is in place: the versions may take more than one request
		// (each runs inside the pass budget), and the request that continues them comes back
		// here with what the last steps need. The session's copy of the id is what opens the
		// installer's lock for that request (pg_restore_upgrade_continues()).
		$install_restore['phase'] = 'upgrade';

		$install_restore['site'] = array('user_id' => (int) $user_id, 'admin_created' => $install_admin_created, 'admin_message' => $install_admin_message);

		// What the last steps need is owed from here on, whichever door finishes the versions
		// (includes/fn/install_owed.php). The password stays in the form.
		$install_restore['owed'] = pg_install_owed_new(
			get_starter_site_language($install_directory_path),
			(get_starter_site_language($install_directory_path) !== '') ? pg_install_site_name_values(isset($_POST['site_name']) ? $_POST['site_name'] : null) : array(),
			$user_id,
			$install_admin_created,
			($install_design_template != '') ? array('template' => $install_design_template, 'name' => $install_design_template_row['name'], 'starters' => $install_design_starters, 'look' => $install_design_look, 'palette' => $install_design_palette) : null);

		$install_restore_save();

		if ($install_cli == false) {

			$_SESSION['software']['install']['continue_id'] = $install_restore['id'];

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

		add_install_step(lang('The installation is complete'), $software_version);

		log_activity(lang('The software was installed'), $liveform->get_field_value('admin_username'));

		// A backup (not a starter site) says in the restored site's own log what was restored.
		if (get_starter_site_language($install_directory_path) == '') {

			log_activity(lang(array('string' => 'The backup {var:1} was restored: {var:2} in {var:3} steps, {var:4} seconds.', 'vars' => array($install_directory_path, convert_bytes_to_string((float) $install_restore['size'], 1), (int) $install_restore['steps'], number_format(microtime(true) - $install_started_at, 0)))), $liveform->get_field_value('admin_username'));

		}

		// Another door running the last steps right now keeps the state until it is done.
		if (($install_owed_result['busy'] == false) && (count($install_owed_result['pending']) == 0)) {

			pg_restore_state_clear();

		}

		unset($_SESSION['software']['install']['continue_id']);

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

			$install_cli_summary = 'installed ' . $install_directory_path . ' ' . $software_version .
				' into ' . $liveform->get_field_value('db_database') . '@' . $liveform->get_field_value('db_host') .
				'; administrator ' . $liveform->get_field_value('admin_username') . ' (' . $liveform->get_field_value('admin_email_address') . ')' .
				'; control panel ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/';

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
		$output_install_view_site = '<a class="btn btn-outline theme-secondary" href="' . OUTPUT_PATH . '" target="_blank"><i class="bi bi-eye me-1"></i>' . lang('View site') . '</a>';

		if ($install_first_sign_in_key != '') {

			// The key and the button name the sign-in form printed outside the wizard's form:
			// this markup is copied into it, where a nested <form> would be dropped.
			$output_install_buttons = '
				<div class="d-flex gap-3 flex-wrap mt-3">
					<input type="hidden" name="key" value="' . h($install_first_sign_in_key) . '" form="' . pg_install_first_sign_in_form_id() . '">
					<button type="submit" form="' . pg_install_first_sign_in_form_id() . '" class="btn btn-solid theme-primary"><i class="bi bi-arrow-right me-1"></i>' . lang('Set up your site') . '</button>
					' . $output_install_view_site . '
				</div>';

		} else {

			$output_install_buttons = '
				<div class="d-flex gap-3 flex-wrap mt-3">
					<a class="btn btn-solid theme-primary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/"><i class="bi bi-arrow-right me-1"></i>' . lang('Control Panel') . '</a>
					' . $output_install_view_site . '
				</div>';

		}

		// turn the steps that we recorded during the installation into a small console output, so
		// the person who installed can see what actually happened and how long it took
		$output_install_log = '';

		foreach ($install_log as $install_step) {

			$output_install_step_detail = '';

			if ($install_step['detail'] != '') {

				$output_install_step_detail = ' <span class="pg-detail">' . h($install_step['detail']) . '</span>';

			}

			$output_install_log .= '<div><span class="pg-time">[' . str_pad(number_format($install_step['seconds'], 1), 5, ' ', STR_PAD_LEFT) . ' s]</span> <span class="pg-ok">&#10003;</span> ' . h($install_step['label']) . $output_install_step_detail . '</div>';

		}

		if ($output_install_log == '') {

			$output_install_log = '<div>' . h(lang('No steps were recorded.')) . '</div>';

		}

		// When the installation was streamed we answer with a short result instead of a whole page,
		// because the wizard is still on screen and only needs the outcome.
		if ($install_streaming == true) {

			$install_total_seconds = 0;

			if (count($install_log) > 0) {

				$install_total_seconds = $install_log[count($install_log) - 1]['seconds'];

			}

			$install_result_details =
				lang(array('string' => '{var:1} seconds', 'vars' => number_format($install_total_seconds, 1))) . ' · ' .
				lang(array('string' => '{var:1} tables', 'vars' => count(db_values("SHOW TABLES")))) . ' · ' .
				lang(array('string' => '{var:1} files', 'vars' => count(array_diff((array) @scandir(FILE_DIRECTORY_PATH), array('.', '..')))));

			$install_result_email = lang('No mail server was entered, so no confirmation e-mail was sent. Features that rely on e-mail (password resets, form notifications and user invitations) work once you set up e-mail under the settings.');

			if ($install_email_sent == true) {

				$install_result_email = lang('A confirmation e-mail has been sent to your e-mail address.  If you do not receive the confirmation e-mail, then e-mail is probably not configured correctly for your website.  There are features that rely on e-mail (i.e. e-mailing pages, creating users, and etc.), so it is important that you configure e-mail to work.');

			}

			finish_install_stream();

			$output_install_design_apply = '';

			if ($install_design_key != '') {

				$output_install_design_apply = '<div class="d-none" id="pg_design_apply" data-key="' . h($install_design_key) . '"></div>';

			}

			print '
			' . pg_install_first_sign_in_form(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/?install_action=first_sign_in') . '
			<div id="pg_stream_result">
				' . $output_install_design_apply . '
				<div class="alert theme-success d-flex gap-3 align-items-start mt-5 mb-0 pg-install-done">
					<i class="bi bi-check-circle-fill"></i>
					<div class="flex-grow-1">
						<b>' . lang('The installation is complete') . '</b> <span class="fg-secondary">' . h($install_result_details) . '</span>
						' . (($install_admin_message != '') ? '<div class="small mt-1"><i class="bi bi-person-check me-1"></i>' . h($install_admin_message) . '</div>' : '') . '
						' . $output_install_buttons . '
						<div class="small fg-secondary mt-3">' . $install_result_email . '</div>
						<div class="small fg-secondary mt-1">' . lang('Your database login information has been stored in the config.php file in the software directory. If you need to change the database login information in the future, you will need to update the config.php file.') . '</div>
					</div>
				</div>
			</div>
			<script>pg_install_stream_complete();</script>' . get_footer();

			$liveform->remove_form('install');

			$_SESSION['software']['install']['reinstall'] = false;

			exit();

		}

		// The page is already open when the installation was streamed, so the header may not be sent
		// a second time.  We only close the live output and print the confirmation into the page
		// that is already there.
		$output_install_page_start = '';

		$output_install_log_card = '';

		if ($install_streaming == true) {

			finish_install_stream();

		}
		else {

			$output_install_page_start =
			get_header() . '
		<nav id="header" class="navbar sticky-top rounded-0 navbar-expand border-bottom shadow-sm bg-body pg-print-none">
			  <ul class="navbar-nav me-auto">
				<li class="nav-item"><button onclick="javascript:history.go(-1)" type="button" class="nav-link" title="' . h(lang('Cancel')) . '" aria-label="' . h(lang('Cancel')) . '"><span class=" material-icons">arrow_back</span></button></li>
			  </ul>
		</nav>';

			$output_install_log_card = '
					<div class="card mb-7">
						<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
							<i class="bi bi-terminal me-3"></i>' . lang('Installation steps') . '
						</div>
						<div class="card-body">
							<div class="pg-install-console">' . $output_install_log . '</div>
						</div>
					</div>';

		}

		$output_install_email_notice = '
					<div class="alert theme-secondary small d-flex gap-3">
						<i class="bi bi-envelope-exclamation"></i>
						<div>' . lang('No mail server was entered, so no confirmation e-mail was sent. Features that rely on e-mail (password resets, form notifications and user invitations) work once you set up e-mail under the settings.') . '</div>
					</div>';

		if ($install_email_sent == true) {

			$output_install_email_notice = '
					<div class="alert theme-secondary small d-flex gap-3">
						<i class="bi bi-envelope-check"></i>
						<div>' . lang('A confirmation e-mail has been sent to your e-mail address.  If you do not receive the confirmation e-mail, then e-mail is probably not configured correctly for your website.  There are features that rely on e-mail (i.e. e-mailing pages, creating users, and etc.), so it is important that you configure e-mail to work.') . '</div>
					</div>';

		}

		// output confirmation
		print
		$output_install_page_start . '
		<style class="d-none">@layer custom {
			.pg-install-console {
				background: #0f1115;
				color: #d7dee8;
				border-radius: 1rem;
				padding: .9rem 1rem;
				font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
				font-size: .8rem;
				line-height: 1.8;
				max-height: 320px;
				overflow: auto;
			}
			.pg-install-console .pg-time { color: #6b7688; }
			.pg-install-console .pg-ok { color: #4ade80; }
			.pg-install-console .pg-detail { opacity: .6; }
			.pg-install-logo {
				display: inline-flex;
			}
		}</style>
		<main id="content" class="container">
		    <div class="row">
				<div class="col-12 lg:col-8 lg:offset-2">
					<div class="text-center my-7">
						<span class="pg-install-logo mb-5" style="--pg-logo-h: 60px;">' . pg_logo_markup('-in3') . '</span>
						<h1 class="h3 fg-success"><span class="material-icons align-middle" style="font-size:1.6em;line-height:1;">check_circle</span> ' . lang('Congratulations, the installation is complete!') . '</h1>
						<p class="fg-secondary mb-0">' . lang(array('string' => 'Pinegrap {var:1} is installed and your administrator account is ready.', 'vars' => $software_version)) . '</p>
					</div>

					' . pg_install_first_sign_in_form(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/?install_action=first_sign_in') . '
					<div class="d-flex justify-content-center mb-7">
						' . $output_install_buttons . '
					</div>

					' . $output_install_log_card . '

					<div class="alert theme-primary small d-flex gap-3">
						<i class="bi bi-info-circle"></i>
						<div>' . lang('Your database login information has been stored in the config.php file in the software directory. If you need to change the database login information in the future, you will need to update the config.php file.') . '</div>
					</div>
					' . $output_install_email_notice . '
				</div>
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

	global $install_streaming, $install_cli;

	start_install_log();

	// The command line prints every step as a line of text (add_install_step()); there is no
	// page to open.
	if ($install_cli == true) {

		return;

	}

	start_install_progress_file();

	$install_streaming = true;

	// turn off everything that would hold the output back
	@ini_set('zlib.output_compression', 'Off');

	@ini_set('output_buffering', 'Off');

	@ini_set('implicit_flush', '1');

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
	<style>@layer custom {
		.pg-install-console {
			background: #0f1115;
			color: #d7dee8;
			border-radius: 1rem;
			padding: .9rem 1rem;
			font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
			font-size: .8rem;
			line-height: 1.8;
			max-height: 360px;
			overflow: auto;
		}
		.pg-install-console .pg-time { color: #6b7688; }
		.pg-install-console .pg-ok { color: #4ade80; }
		.pg-install-console .pg-warning { color: #fbbf24; }
		.pg-install-console .pg-error { color: #f87171; }
		.pg-install-console .pg-detail { opacity: .6; }
		.pg-install-logo {
			display: inline-flex;
		}
		#pg_stream_bar { background: linear-gradient(90deg, var(--pg-logo-color-1), var(--pg-logo-color-2)); }
	}</style>
	<nav id="header" class="navbar sticky-top rounded-0 navbar-expand border-bottom shadow-sm bg-body pg-print-none">
	  	<ul class="navbar-nav me-auto"></ul>
	</nav>
	<div class="xl:container" style="max-width:960px;" id="pg_stream_area">
		<div class="d-flex flex-wrap align-items-center gap-5 pt-7 pb-3">
			<span class="pg-install-logo" style="--pg-logo-h: 46px;">' . pg_logo_markup('-in4') . '</span>
			<div class="flex-grow-1" style="min-width:16rem;">
				<h1 class="h4 mb-1" id="pg_stream_title">' . lang('The installation is running') . '</h1>
				<p class="fg-secondary mb-0" id="pg_stream_text">' . lang('Please do not close this window. Depending on the server this takes between ten seconds and a minute, and the steps are listed when it is done.') . '</p>
			</div>
		</div>
		<div class="d-flex align-items-center gap-5 mb-5">
			<span class="small fg-secondary font-monospace" id="pg_stream_percent">%0</span>
			<div class="progress flex-grow-1" style="height:7px;" aria-hidden="true"><div class="progress-bar" id="pg_stream_bar" style="width:0;"></div></div>
			<span class="small fg-secondary text-truncate" style="max-width:16rem;" id="pg_stream_now" role="status">' . lang('Please Wait') . '</span>
		</div>
		<div class="pg-install-console mb-7" id="pg_stream_console"></div>
	</div>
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
			var mark = (state === "warning") ? "<span class=\"pg-warning\"><span aria-hidden=\"true\">&#9650;</span><span class=\"visually-hidden\">' . escape_javascript(lang('Warning')) . '</span></span>" : ((state === "error") ? "<span class=\"pg-error\"><span aria-hidden=\"true\">&#10007;</span><span class=\"visually-hidden\">' . escape_javascript(lang('Error')) . '</span></span>" : "<span class=\"pg-ok\" aria-hidden=\"true\">&#10003;</span>");
			var line = document.createElement("div");
			line.innerHTML = "<span class=\"pg-time\">[" + seconds + " s]</span> " + mark + " " +
				pg_install_stream_escape(label) +
				(detail ? " <span class=\"pg-detail\">" + pg_install_stream_escape(detail) + "</span>" : "");
			console_element.appendChild(line);
			console_element.scrollTop = console_element.scrollHeight;
			document.getElementById("pg_stream_bar").style.width = percent + "%";
			document.getElementById("pg_stream_percent").textContent = "%" + percent;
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
			document.getElementById("pg_stream_percent").textContent = "%100";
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

		$alert = '
			<div class="alert theme-warning d-flex gap-3 align-items-start mt-5 mb-0">
				<i class="bi bi-hourglass-split"></i>
				<div class="flex-grow-1">
					<b>' . lang('Another upgrade is running') . '</b>
					<div class="small">' . h($message) . '</div>
					<div class="d-flex gap-3 flex-wrap mt-3">
						<a class="btn btn-outline theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/"><i class="bi bi-arrow-clockwise me-1"></i>' . lang('Refresh') . '</a>
					</div>
				</div>
			</div>';

	} else {

		$alert = '
			<div class="alert theme-danger d-flex gap-3 align-items-start mt-5 mb-0">
				<i class="bi bi-exclamation-triangle-fill"></i>
				<div class="flex-grow-1">
					<b>' . lang(array('string' => 'The upgrade stopped at version {var:1}', 'vars' => h($failed_version))) . '</b>
					<div class="small mt-1">' . h($message) . '</div>
					' . (($statement != '') ? '<div class="small font-monospace fg-secondary mt-1">' . h($statement) . '</div>' : '') . '
					<div class="small mt-3">' . lang('The versions before it are recorded, and every step can be run again: start the upgrade once more and it continues from here. If the same statement fails again, the message above says what the database objected to.') . '</div>
					<div class="d-flex gap-3 flex-wrap mt-3">
						<button type="button" class="btn btn-solid theme-primary" onclick="pg_install_retry();"><i class="bi bi-arrow-repeat me-1"></i>' . lang('Try again') . '</button>
						<a class="btn btn-outline theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/"><i class="bi bi-arrow-left me-1"></i>' . lang('Installation') . '</a>
					</div>
				</div>
			</div>';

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
	print get_header() . '
	<div class="xl:container" style="max-width:960px;">' . $alert . '</div>' . get_footer();

	exit();

}

// Closes the page that was opened above.
function finish_install_stream() {

	write_install_progress_file(true);

	print '<script>pg_install_stream_done(' . json_encode(lang('The installation is complete')) . ');</script>';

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

	if ($state !== null) {

		if ((!db::$con) && (isset($_POST['db_host'], $_POST['db_username'], $_POST['db_password'], $_POST['db_database'])) && (is_string($_POST['db_host'])) && (is_string($_POST['db_username'])) && (is_string($_POST['db_password'])) && (is_string($_POST['db_database']))) {

			db::$con = @mysqli_connect($_POST['db_host'], $_POST['db_username'], $_POST['db_password'], $_POST['db_database']);

		}

		if (db::$con) {

			pg_restore_discard();

			log_activity(lang(array('string' => 'The unfinished restore of the backup {var:1} was discarded.', 'vars' => array($state['folder']))), get_install_log_username());

		} else {

			// Without the database only the record goes; the next restore drops the tables.
			pg_restore_state_clear();

		}

		$liveform->add_notice(lang(array('string' => 'The unfinished restore of the backup {var:1} was discarded.', 'vars' => array(h($state['folder'])))));

	}

	header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/');

	exit();

}

// Answers the "test the connection" button on the install screen.  It only reports what the
// installation itself would find, so nothing is written and nothing is remembered.  This function
// prints a small json answer and never returns.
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

	// see whether a site is already in there, because that is what the installation would replace
	$site_found = false;

	$table_count = 0;

	$result = @mysqli_query($connection, "SHOW TABLES");

	if ($result != false) {

		while ($row = mysqli_fetch_row($result)) {

			$table_count++;

			if (($row[0] == 'config') || ($row[0] == 'page') || ($row[0] == 'user')) {

				$site_found = true;

			}

		}

	}

	@mysqli_close($connection);

	if ($site_found == true) {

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

	$result = install_run_upgrades($versions, $database_version_key, array('one' => true));

	// where the database is now, and how much is left
	$version_now = $database_version;

	if (count($result['applied']) > 0) {

		$version_now = $result['applied'][count($result['applied']) - 1];

	}

	$version_now_key = get_version_key($version_now, $versions);

	$remaining = ($version_now_key === false) ? 0 : ($software_version_key - $version_now_key);

	if ($result['done'] == true) {

		log_activity(lang(array('string' => 'The software was upgraded from version {var:1} to {var:2}.', 'vars' => array($database_version, $version_now))), get_install_log_username());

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
		'wait' => (int) ($result['wait'] ?? 0),
		'paused_note' => (string) ($result['paused_note'] ?? ''),
		'notes' => install_notes(),
		'from' => $database_version,
		'version' => $version_now,
		'remaining' => $remaining,
		'owed' => ($owed === null) ? array() : $owed['lines'],
		'design_key' => ($owed === null) ? '' : $owed['design_key']
	));

	exit();

}

// Writes a copy of the database into data/backups before the upgrade starts.  Prints a json
// answer and never returns.
// Puts back the files of an archive an update took before it replaced them
// (pg_update_rollback()), while the code is ahead of the database: the panel sends
// every screen here then, so this is the one place the rollback can be reached.
// Only answered after the lock; only an archive this screen offers is accepted.
// This function never returns.
function output_install_update_rollback() {

	global $liveform;

	$install_url = URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/';

	if ((!isset($_SESSION['software']['token'])) || ($_SESSION['software']['token'] == '') || (!isset($_POST['token'])) || ($_POST['token'] !== $_SESSION['software']['token'])) {

		exit(lang('Sorry, we could not accept your request because it appears that your session expired.'));

	}

	$name = ((isset($_POST['update_rollback_name'])) && (is_string($_POST['update_rollback_name']))) ? $_POST['update_rollback_name'] : '';

	$offered = false;

	if ((pg_hosted() == false) && (install_bridge_open() == true)) {

		foreach (pg_update_rollback_offers(pg_update_backup_list(), get_database_version()) as $offer) {

			if ($offer['name'] === $name) {

				$offered = true;

			}

		}

	}

	if ($offered == false) {

		$liveform->mark_error('', lang('That backup cannot be used.'));

		header('Location: ' . $install_url);

		exit();

	}

	ini_set('max_execution_time', '9999');

	$rollback = pg_update_rollback($name);

	log_activity(
		$rollback['ok']
			? lang(array('string' => 'Software rolled back to {var:1} from {var:2}.', 'vars' => array($rollback['version'], $name)))
			: lang(array('string' => 'The software could not be rolled back from {var:1}: {var:2}', 'vars' => array($name, $rollback['message']))),
		get_install_log_username());

	if ($rollback['ok'] == false) {

		$liveform->mark_error('', h($rollback['message']));

		header('Location: ' . $install_url);

		exit();

	}

	// The old files are back and match the database, so the panel opens again.
	$liveform->remove_form('install');

	header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/');

	exit();

}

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
	$archive_root = false;

	$entry_count = $zip->numFiles;

	$total_size = 0;

	for ($index = 0; $index < $entry_count; $index++) {

		$entry_name = $zip->getNameIndex($index);

		$entry_name = str_replace('\\', '/', $entry_name);

		$statistics = $zip->statIndex($index);

		if ($statistics != false) {

			$total_size = $total_size + $statistics['size'];

		}

		if ($entry_name == 'sql.sql') {

			$archive_root = '';

		}
		elseif (preg_match('/^([^\/]+)\/sql\.sql$/', $entry_name, $matches)) {

			$archive_root = $matches[1] . '/';

		}

	}

	if ($archive_root === false) {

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

// Outputs the authentication screen that is shown when a site is already installed in the
// database and this session has not authenticated yet.  Nothing about the site is sent to the
// browser here, so the backups on the server stay private.  This function never returns.
// The answer a demonstration site gives to a submitted form: the wizard can be walked
// through to its last step, but installing is not something it does.
function output_install_demo_notice() {

	print
	get_header() . '
		<div class="container py-12" style="max-width: 40rem">
			<div class="card">
				<div class="card-body p-7 text-center">
					<i class="bi bi-info-circle pg-display-5 fg-primary"></i>
					<h1 class="h4 mt-5">' . lang('This is a demonstration site') . '</h1>
					<p class="fg-secondary mb-7">' . lang('The installer can be walked through to its last step here, but it does not install anything. The demonstration site is restored every hour.') . '</p>
					<a class="btn btn-solid theme-primary rounded-pill" href="index.php">' . lang('Back to the installer') . '</a>
				</div>
			</div>
		</div>' .
	get_footer();

	exit();

}

function output_install_lock_screen() {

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

				// Find an administrator by name, then verify the raw password against
				// the stored hash (legacy MD5, wrapped or modern) in PHP.
				// The algo column is asked for only when it exists: this screen is
				// the one that runs BEFORE the upgrade adds it (pg_user_has_password_algo).
				$unlock_admin = db_item(
					"SELECT " . pg_password_select_columns() . "
						FROM user
						WHERE
							(user_role = 0)
							AND
							(
								(user_username = '" . escape($unlock_username) . "')
								OR (user_email = '" . escape($unlock_username) . "')
							)
						LIMIT 1");

				// if an administrator was found and the password checks out, unlock
				if (is_array($unlock_admin)
					&& isset($unlock_admin['user_id'])
					&& pg_password_verify($unlock_admin['user_id'], $unlock_password, $unlock_admin['user_password'], pg_password_row_algo($unlock_admin))) {

					clear_install_attempts();

					set_install_unlocked($unlock_username);

					log_activity(lang('unlocked the installation screen'), $unlock_username);

					header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/install/');

					exit();

				}

				// else the login was wrong, so count the attempt and slow the visitor down
				add_install_attempt();

				if (function_exists('pg_login_record_failure')) {

					pg_login_record_failure($unlock_username);

				}

				log_activity(lang('failed to unlock the installation screen'), $unlock_username);

				$wait_seconds = get_install_attempt_wait();

				$error_message = lang('The email address or password that you entered was incorrect.');

			}

		}

	}

	$output_error = '';

	if ($error_message != '') {

		$output_error = '<div class="alert theme-danger d-flex gap-3 py-3 px-5"><i class="bi bi-exclamation-triangle-fill"></i><div>' . h($error_message) . '</div></div>';

	}

	$output_wait = '';

	$output_disabled = '';

	if ($wait_seconds > 0) {

		$output_wait = '<div class="alert theme-warning d-flex gap-3 py-3 px-5"><i class="bi bi-hourglass-split"></i><div>' . lang(array(
			'string' => 'Too many failed attempts. Please try again in {var:1} minutes.',
			'vars' => (int) ceil($wait_seconds / 60)
		)) . '</div></div>';

		$output_disabled = ' disabled';

	}

	print

	get_header() . '
	<style>@layer custom {
		.install-lock-logo {
			display: inline-flex;
		}
		.install-lock-ghost {
			height: 54px;
			border-radius: 1.25rem;
			border: 2px solid var(--pg-border-color);
			background: var(--pg-bg-2);
		}
		.install-lock-ghosts {
			filter: blur(5px);
			opacity: .5;
			user-select: none;
		}
	}</style>
	<nav id="header" class="navbar sticky-top rounded-0 navbar-expand border-bottom shadow-sm bg-body pg-print-none">
		<ul class="navbar-nav ms-auto">
			<li class="nav-item pg-menu-wrap no-popover" title="' . lang('Software Theme') . '">
				<button class="nav-link nav-link-sm position-relative pg-menu-caret d-none" data-bs-toggle="menu" data-bs-placement="bottom-end" id="bd-theme" type="button"><span class="bi bi-circle-half"></span></button>
				<ul aria-labelledby="bd-theme" class="menu shadow pg-menu-end p-1 bg-body backdrop mt-nav-link-sm border-dropdown-menu" data-bs-popper="static" style="--bs-menu-min-width: 8rem;">
					<li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center" data-bs-theme-value="light" type="button"><i class="bi bi-sun-fill m-3"></i>' . lang('Light') . '</button></li>
					<li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center active" data-bs-theme-value="dark" type="button"><i class="bi bi-moon-stars-fill m-3"></i>' . lang('Dark') . '</button></li>
					<li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center" data-bs-theme-value="auto" type="button"><i class="bi bi-circle-half m-3"></i>' . lang('Auto') . '</button></li>
				</ul>
			</li>
		</ul>
	</nav>
	<main id="content" class="container py-7 md:py-12">
		<div class="row justify-content-center">
			<div class="col-12" style="max-width:540px;">
				<div class="text-center mb-7">
					<span class="install-lock-logo mb-5" style="--pg-logo-h: 68px;">' . pg_logo_markup('-in5') . '</span>
					<h1 class="h4 fw-bold mb-3">' . lang('A Pinegrap site is already installed on this server') . '</h1>
					<p class="fg-secondary mb-0">' . lang('Verify your identity with an administrator account of the existing site to see the installation and restore options.') . '</p>
				</div>
				<div class="card">
					<div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
						<i class="bi bi-lock-fill me-3"></i>' . lang('Authentication') . '
					</div>
					<div class="card-body">
						' . $output_error . $output_wait . '
						<form method="post" autocomplete="on">
							' . get_token_field() . '
							<div class="mb-5">
								<label class="form-label" for="install_unlock_username">' . lang('Email') . '</label>
								<input type="text" class="form-control" id="install_unlock_username" name="install_unlock_username" autocomplete="username"' . $output_disabled . '>
							</div>
							<div class="mb-5">
								<label class="form-label" for="install_unlock_password">' . lang('Password') . '</label>
								<input type="password" class="form-control" id="install_unlock_password" name="install_unlock_password" autocomplete="current-password"' . $output_disabled . '>
							</div>
							<button type="submit" class="btn btn-solid theme-primary w-100" name="install_unlock" value="1"' . $output_disabled . '><i class="bi bi-unlock-fill me-3"></i>' . lang('Unlock') . '</button>
						</form>
						<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mt-5 small">
							<a class="pg-link-secondary" href="../forgot_password.php" target="_blank">' . lang('forgot password') . '</a>
							<span class="fg-secondary">' . lang('Attempts remaining') . ': <b>' . get_install_attempts_remaining() . '</b></span>
						</div>
						<hr>
						<div class="alert theme-primary d-flex gap-3 py-3 px-5 small mb-3">
							<i class="bi bi-shield-lock-fill"></i>
							<div><b>' . lang('Why this screen?') . '</b> ' . lang('The install script is always public. The names of the backups on your server, the database fields and the restore button are not shown to anyone until an administrator has authenticated. The screen stays unlocked for 30 minutes.') . '</div>
						</div>
						<div class="alert theme-warning d-flex gap-3 py-3 px-5 small mb-0">
							<i class="bi bi-clock-history"></i>
							<div>' . lang('If you can sign in to the control panel, this step is never asked, because your session is recognized automatically.') . '</div>
						</div>
					</div>
				</div>
				<div class="install-lock-ghosts mt-7" aria-hidden="true">
					<div class="d-flex gap-5 mb-5"><div class="install-lock-ghost flex-grow-1"></div><div class="install-lock-ghost" style="width:35%;"></div></div>
					<div class="d-flex gap-5 mb-5"><div class="install-lock-ghost flex-grow-1"></div></div>
					<div class="d-flex gap-5 mb-5"><div class="install-lock-ghost" style="width:35%;"></div><div class="install-lock-ghost flex-grow-1"></div></div>
				</div>
				<p class="text-center small fg-secondary"><i class="bi bi-lock me-1"></i>' . lang('Installation options appear after the screen is unlocked') . '</p>
			</div>
		</div>
	</main>' .

	get_footer();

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
	return '<div id="footer" class="footer p-5 d-flex flex-wrap justify-content-center md:justify-content-between fg-secondary pg-print-none">
                <h6 class="mx-auto">' . lang(array(
		'string' => 'Pinegrap Content Management System'
	)) . '</h6>
                <h6 class="version_and_copyright mx-auto">v' . $software_version . ' ' . EDITION . ' - <span class="material-icons" >copyright</span>' . date('Y', time()) . '</h6>
            </div>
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

		install_cli_fail(is_object($liveform) ? array_merge($liveform->get_errors(), $liveform->get_notices()) : array());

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

		print '
		<div id="pg_stream_result">
			<div class="xl:container px-0" style="max-width:960px;">
				<div class="alert theme-danger d-flex gap-3 mt-5 mb-3">
					<i class="bi bi-exclamation-triangle-fill"></i>
					<div>' . lang('The installation was stopped. Please go back to the installation screen and check the information that you entered.') . '</div>
				</div>
				' . $output_errors . '
				<a class="btn btn-solid theme-primary mb-7" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/"><span class="me-1 material-icons">arrow_back</span>' . lang('Installation') . '</a>
			</div>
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

	// if a signed-in user id is set in the session, check it belongs to an administrator
	if ((isset($_SESSION['sessionuserid']) == true) && ($_SESSION['sessionuserid'] !== '')) {

		$result = db_q(

		"SELECT user_id

			FROM user

			WHERE

				(user_role = '0')

				AND (user_id = ?)",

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
	// user_password, administrator role only. Refusing them locked 2026.4.3
	// sites out of their own upgrade. Once config.version has caught up the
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
						AND (user_password = '" . escape($legacy_pair[1]) . "')
					LIMIT 1");

			if ($legacy_admin_id) {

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

		$database_version = (string) db_value("SELECT version FROM config LIMIT 1");

		$code_version = pg_code_version();

		$open = (($database_version !== '') && ($code_version !== '') && (version_compare($database_version, $code_version, '<')));

	}

	return $open;

}

function get_database_version()
 {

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
		'order_items',
		'order_packs',
		'order_preview_pages',
		'order_receipt_pages',
		'order_report_filters',
		'order_reports',
		'order_return_items',
		'order_returns',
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
		'ws_task_links',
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
		'ws_flow_shares',
		'ws_wtables',
		'ws_wtable_columns',
		'ws_wtable_rows',
		'ws_wtable_shares',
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
		'page_drafts',
		'page_revisions',
		'record_revisions',
		'shipment_labels',
		'shipment_problems',
		'prototype_links',
		'prototype_comments',
		'prototype_verdicts',
		'security_finding',
		'form_old_address',
	);

}
