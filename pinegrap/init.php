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

// This file bootstraps every entry point and it is not idempotent: it requires
// functions.php outright, so a second load would fatal on the first redeclared
// function. The general job can run another scheduled job in the same process
// and every one of those scripts starts by requiring this file, so loading it
// twice has to be a no-op instead.
if (defined('PG_INIT_LOADED')) {
    return;
}

define('PG_INIT_LOADED', true);

// What PHP said while it read the request, before a later error takes its
// place (pg_post_vars_refuse_lost()).
$pg_request_error = error_get_last();

// Query errors are handled where the query is written: "or exit(...)", a
// false return, an @ in front of the call. Since PHP 8.1 mysqli reports them
// as exceptions instead, which none of those checks ever see - the request
// ends as an uncaught fatal, a blank 500 with the reason in the error log
// only. install/index.php has turned reporting off since it was written; the
// rest of the software is written against the same contract and needs it too.
mysqli_report(MYSQLI_REPORT_OFF);

try {
    if (!@include_once(dirname(__FILE__) . '/data/config.php')) {
        if (!file_exists(dirname(__FILE__) . '/data/config.php')) {
            if (!file_exists(dirname(__FILE__) . '/data')) {
                mkdir(dirname(__FILE__) . '/data', 0755);
            }

            $config_file = fopen(dirname(__FILE__) . '/data/config.php', 'w');
            fwrite($config_file, '<?php ?>');
            fclose($config_file);
        } else {
            require_once(dirname(__FILE__) . '/data/config.php');
        }
    }
} catch (Exception $e) {
    echo "Message : " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    echo " Code : " . (int) $e->getCode();
}

// Database availability guard, checked before functions.php is parsed.
//
// Placed here rather than next to db_connect() on purpose: by that point this
// request has already loaded megabytes of code it is about to throw away. When
// the breaker is open this costs one stat() and answers 503 instead.
require_once(dirname(__FILE__) . '/includes/db_guard.php');
pg_db_guard_check();

// Without OPcache the product's code alone is 75 MB, 130 with the Workspace, so
// PHP's default memory_limit is raised here for every request, before the code
// is read. For every request, not only the heavy ones: a PHP worker keeps the
// memory of a heavy request for the next one, which then has no room left
// under a lower limit.
if (!defined('PG_FUNCTIONS_DIR')) {
    define('PG_FUNCTIONS_DIR', dirname(__FILE__));
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_limit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ini_set.php');
pg_memory_limit_raise();

require(dirname(__FILE__) . '/functions.php');
pg_error_install(); // Record uncaught exceptions and fatal errors in data/temp/php_errors.log.

// Capture per-request performance baseline as early as possible.
// The actual recording happens in a register_shutdown_function() handler
// after fastcgi_finish_request(), so this call adds no user-visible latency.
perf_monitor_init();

// Autoload the liveform class so it is only loaded if it is used,
// and so that we don't have to manually load it when necessary.
// It is not used for many front-end pages, so we don't just want to always load it.
spl_autoload_register('autoload_liveform');

// If we have not already updated the PHP settings in the router.php script,
// then update them now.
if (!defined('PHP_SETTINGS_UPDATED')) {

    // Pinegrap error reporting: suppress notices and deprecated warnings.
    // Set SET_ERROR_REPORTING to false in config.php to let php.ini take over.
    if (!defined('SET_ERROR_REPORTING') or SET_ERROR_REPORTING) {
        pg_ini_set('error_reporting', E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    }


    pg_ini_set('default_charset', 'utf-8');
    mb_internal_encoding('UTF-8');
    mb_http_output('UTF-8');

    // Drop the "X-Powered-By: PHP/8.x" banner. See router.php for why this
    // cannot be left to the web server rules on IIS.
    header_remove('X-Powered-By');
}

// get software directory

// if this server is on Windows, then path delimiter is a backslash
if (mb_strtoupper(mb_substr(PHP_OS, 0, 3)) == 'WIN') {
    $delimiter = '\\';

    // else this server is not on Windows, so path delimiter is a forward slash
} else {
    $delimiter = '/';
}
$path_parts = explode($delimiter, dirname(__FILE__));
if (!defined('SOFTWARE_DIRECTORY')) {
    define('SOFTWARE_DIRECTORY', $path_parts[count($path_parts) - 1]);
}


// prepare escaped version of software directory because we will use this a lot
if (!defined('OUTPUT_SOFTWARE_DIRECTORY')) {
    define('OUTPUT_SOFTWARE_DIRECTORY', h(SOFTWARE_DIRECTORY));
}


// if this request was made over the web (i.e. not a cron job),
// then get the path (e.g. /~example) to the software root (i.e. the level above the software directory)
// For cron jobs, we will set the path later from the value that we get from the database
if (($_SERVER['HTTP_HOST'] ?? '') != '') {
    // get the url path parts in order to get the file name
    $url_path_parts = explode('/', $_SERVER['SCRIPT_NAME']);
    $file_name = $url_path_parts[count($url_path_parts) - 1];

    // if the index.php in the software root was requested, then get the path in a certain way
    if (
        ($file_name == 'index.php')
        && (defined('NON_ROOT_INDEX') == FALSE)
    ) {
        // get the path without the file name on the end
        $url_path = dirname($_SERVER['SCRIPT_NAME']);

        // convert backslashes to forward slashes
        // backslashes seem to only appear on Windows when only the root is left (e.g. \).
        $url_path = str_replace('\\', '/', $url_path);

        // else the software root index.php file was not requested, so get the path in a different way
    } else {
        // The last occurrence of the software directory in the address, in
        // any case: SOFTWARE_DIRECTORY is the folder's name on disk, the
        // address is spelled as it was typed, and on Windows (and macOS)
        // /shop/Pinegrap/ reaches the same folder as /shop/pinegrap/.
        $position = mb_strripos($_SERVER['SCRIPT_NAME'], '/' . SOFTWARE_DIRECTORY);

        // Not found (should never happen): this request is drawn from the
        // root, but the guess is not stored as the site's path.
        if ($position === FALSE) {
            $url_path = '/';
            $pg_path_guessed = true;

            // else the software directory was found, so set the path to everything up to the software directory
        } else {
            $url_path = mb_substr($_SERVER['SCRIPT_NAME'], 0, $position);
        }
    }

    // if the path is not the root, then add a slash on the end
    if ($url_path != '/') {
        $url_path .= '/';
    }
    if (!defined('PATH')) {
        define('PATH', $url_path);
    }
    // prepare escaped version of path because we will use this a lot
    define('OUTPUT_PATH', h(PATH));

    // If the REQUEST_URL has not been defined by the router already,
    // then set it (e.g. for control panel screens).
    if (!defined('REQUEST_URL')) {
        define('REQUEST_URL', get_request_uri());
    }
}

// If a config file path is not set, then set it to the default which is a path
// inside the software directory. A custom config file path is used when
// an adminstrator wants the config file to be located in a different area.
// For example, this is required under a multitenant architecture where multiple sites
// are using the same software directory.
if (defined('CONFIG_FILE_PATH') == false) {
    define('CONFIG_FILE_PATH', dirname(__FILE__) . '/data/config.php');
}

// If a file directory path is not set, then set it to the default which is a path
// inside the software directory. A custom file directory path is used when
// an adminstrator wants the file directory to be located in a different area.
// For example, this is required under a multitenant architecture where multiple sites
// are using the same software directory.
if (defined('FILE_DIRECTORY_PATH') == false) {
    define('FILE_DIRECTORY_PATH', dirname(__FILE__) . '/data/files');
}

// If a layout directory path is not set, then set it to the default which is a path
// inside the software directory. A custom layout directory path is used when
// an adminstrator wants the layout directory to be located in a different area.
// For example, this is required under a multitenant architecture where multiple sites
// are using the same software directory.
if (!defined('LAYOUT_DIRECTORY_PATH')) {
    define('LAYOUT_DIRECTORY_PATH', dirname(__FILE__) . '/data/layouts');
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
    if (stristr($_SERVER['SERVER_SOFTWARE'] ?? '', 'iis')) {
        define('HTACCESS_FILE_PATH', dirname(__FILE__) . '/../httpd.ini');
        define('HTACCESS_FILE_NAME', 'httpd.ini');

        // Otherwise the web server is Apache, so set the htaccess file info to the .htaccess location.
    } else {
        define('HTACCESS_FILE_PATH', dirname(__FILE__) . '/../.htaccess');
        define('HTACCESS_FILE_NAME', '.htaccess');
    }
}

// If DB_HOST is not defined, then config.php is not setup properly, so
// installation has probably not been completed: the router's answer.
if (defined('DB_HOST') == false) {
    require_once(dirname(__FILE__) . '/includes/fn/not_installed.php');
    pg_not_installed_stop();
}

// If we have not already connected to the database in the router.php script, then connect to it.
if (!defined('DB_CONNECTED') or DB_CONNECTED !== true) {
    db_connect();
}

// In development mode (config.php's ENVIRONMENT or the Site Settings switch,
// read from the database just connected) the source files are served instead
// of the minified ones.
define('ENVIRONMENT_SUFFIX', pg_development_mode() ? 'src' : 'min');

// get configuration constants from database
// A page view comes through router.php, which has read the row already and
// handed it to the firewall (waf_prime_config()): it is taken from there
// rather than read a second time. The panel and the jobs load waf.php below,
// so they read it here.
$row = function_exists('waf_config_row') ? waf_config_row() : null;
$query = "SELECT * FROM config";
$result = is_array($row) ? true : mysqli_query(db::$con, $query);

// A database that answers but has no config table is an installation that was
// never run, or one whose tables are gone. router.php says so on the front end
// and stops; the panel and the scheduled jobs come through this file without
// ever loading router.php, so the same answer has to be given here. What stood
// here exited with the raw mysqli error, which told the operator nothing, and
// since PHP 8.1 it was not even reached: the query threw first (see
// mysqli_report above) and the screen was a blank 500.
if ($result === false) {
    // Lost half way: the site is busy, and the message below would be wrong.
    if (function_exists('pg_db_guard_stop_if_lost')) {
        pg_db_guard_stop_if_lost();
    }

    // The interface language is normally read from the row this query was
    // supposed to return, so without this the one screen an operator sees when
    // the database is empty is the one screen that speaks English at them.
    // config.php is all there is to go on, and router.php reads the same two
    // constants in the same order before rendering its own version of this.
    if (!defined('SOFTWARE_LANGUAGE')) {
        if (defined('ENFORCEMENT_SOFTWARE_LANGUAGE') && (ENFORCEMENT_SOFTWARE_LANGUAGE !== '')) {
            define('SOFTWARE_LANGUAGE', ENFORCEMENT_SOFTWARE_LANGUAGE);
        } elseif (defined('DEFAULT_SOFTWARE_LANGUAGE')) {
            define('SOFTWARE_LANGUAGE', DEFAULT_SOFTWARE_LANGUAGE);
        } elseif (function_exists('dedect_user_language')) {
            // Defined by router.php, so only there for a front-end request.
            define('SOFTWARE_LANGUAGE', dedect_user_language());
        }
    }

    $config_error = lang('Sorry, this website could not found the required config table in a database. The server administrator should check the status of the database.');

    if (defined('OUTPUT_PATH')) {
        $config_error .= ' <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/">'
            . lang('Install or Reinstall Software') . '</a>';
    }

    // A 500 like the other database failures: a monitor reading the status
    // code sees a site that cannot serve.
    if (!headers_sent()) {
        http_response_code(500);
    }

    print $config_error;
    exit();
}

if ($result !== true) {
    $row = mysqli_fetch_assoc($result);
}

// Upgrade bridge: a config row from a database behind the code lacks the
// columns this release added, and the two hundred reads below are plain
// $row['...'] - each would log a warning per request until the upgrade runs,
// which on shared hosting with a disk quota is a full log within the day.
// Rather than guard every read, the keys this file reads are taken from this
// very file and the missing ones are given null, which every read below
// already treats as "not set". Only while behind: on a current schema a
// missing key is a real bug and must keep warning.
if (is_array($row) && isset($row['version'])
    && version_compare((string) $row['version'], pg_code_version(), '<')) {
    if (preg_match_all('/\$row\[\'([a-z0-9_]+)\'\]/i', (string) @file_get_contents(__FILE__), $config_keys)) {
        $row += array_fill_keys(array_unique($config_keys[1]), null);
    }
}

// The database version, before the security headers below: the policy header
// asks pg_schema_has() about tables, and the schema cache picks its file
// (data/temp/schema_<version>_<code>.json) from VERSION. Defined later, the
// first question settled the request on no file, and every table asked
// after it went to information_schema again.
define('VERSION', $row['version']);

// Hand the firewall the config row we just read, so it does not query the
// same table again. Loading it here (rather than at waf_run below) also means
// the settings screen can call waf_* helpers without a second read.
require_once(dirname(__FILE__) . '/waf.php');
waf_prime_config($row);

// Security response headers, before anything can be printed. The policy
// header is sent from this bootstrap only: it renders documents, the router
// serves files.
waf_send_security_headers();
waf_send_csp_header();

// change type of values that should be boolean
settype($row['private_label'], 'boolean');
settype($row['software_update_available'], 'boolean');
settype($row['forgot_password_link'], 'boolean');
settype($row['mobile'], 'boolean');
settype($row['social_networking'], 'boolean');
settype($row['social_networking_facebook'], 'boolean');
settype($row['social_networking_twitter'], 'boolean');
settype($row['social_networking_addthis'], 'boolean');
settype($row['social_networking_plusone'], 'boolean');
settype($row['social_networking_linkedin'], 'boolean');
settype($row['captcha'], 'boolean');
settype($row['auto_dialogs'], 'boolean');
settype($row['mass_deletion'], 'boolean');
settype($row['strong_password'], 'boolean');
settype($row['password_hint'], 'boolean');
settype($row['remember_me'], 'boolean');
settype($row['oauth_google_enabled'], 'boolean');
settype($row['membership_expiration_warning_email'], 'boolean');
settype($row['visitor_tracking'], 'boolean');
settype($row['google_analytics'], 'boolean');
settype($row['ecommerce'], 'boolean');
settype($row['ecommerce_multicurrency'], 'boolean');
settype($row['ecommerce_tax'], 'boolean');
settype($row['ecommerce_tax_exempt'], 'boolean');
settype($row['ecommerce_shipping'], 'boolean');
settype($row['ecommerce_address_verification'], 'boolean');
settype($row['ups'], 'boolean');
settype($row['fedex'], 'boolean');
settype($row['ecommerce_gift_card'], 'boolean');
settype($row['ecommerce_givex'], 'boolean');
settype($row['ecommerce_credit_debit_card'], 'boolean');
settype($row['ecommerce_american_express'], 'boolean');
settype($row['ecommerce_diners_club'], 'boolean');
settype($row['ecommerce_discover_card'], 'boolean');
settype($row['ecommerce_mastercard'], 'boolean');
settype($row['ecommerce_visa'], 'boolean');
settype($row['ecommerce_troy'], 'boolean');
settype($row['ecommerce_paypal_express_checkout'], 'boolean');
settype($row['ecommerce_offline_payment'], 'boolean');
settype($row['ecommerce_iyzipay_threeds'], 'boolean');
settype($row['ecommerce_pay_with_iyzico'], 'boolean');
settype($row['ecommerce_offline_payment_only_specific_orders'], 'boolean');
settype($row['ecommerce_reward_program'], 'boolean');
settype($row['ecommerce_reward_program_membership'], 'boolean');
settype($row['ecommerce_reward_program_email'], 'boolean');
settype($row['forms'], 'boolean');
settype($row['calendars'], 'boolean');
settype($row['ads'], 'boolean');
settype($row['affiliate_program'], 'boolean');
settype($row['affiliate_automatic_approval'], 'boolean');
settype($row['mailchimp'], 'boolean');
settype($row['debug'], 'boolean');
settype($row['strutured_data'], 'boolean');
settype($row['advanced_visual_effects'], 'boolean');
settype($row['enable_parasut'], 'boolean');
settype($row['enable_iyzipay_protected_currency'], 'boolean');

// define all constants 

if (!defined('EDITION')) {
    define('EDITION', 'CE');
}

$private_label = $row['private_label'];
define('LAST_SOFTWARE_UPDATE_CHECK_TIMESTAMP', $row['last_software_update_check_timestamp']);
$current_timestamp = time();
if (
    (defined('SOFTWARE_UPDATE_CHECK') == false or SOFTWARE_UPDATE_CHECK == true)
    and ($current_timestamp >= (LAST_SOFTWARE_UPDATE_CHECK_TIMESTAMP + 259200))
) {

    define('SOFTWARE_UPDATE_CHECK_NEEDED', true);
}else{
    define('SOFTWARE_UPDATE_CHECK_NEEDED', false);
}

// don't define constant yet for SOFTWARE_UPDATE_AVAILABLE, because we might check further below if a software update is available
// just set value in variable
$original_software_update_available = $row['software_update_available'];

define('URL_SCHEME', $row['url_scheme']);

// if script was requested from a browser, then define $_SERVER['HTTP_HOST'] for hostname
//
// HOSTNAME is the host the REQUEST named, taken verbatim from the Host header,
// which the client controls. It is right for redirects back to the page the
// visitor is on. Anything that leaves the request - a link in an e-mail, a
// canonical URL, a feed - must be built from HOSTNAME_SETTING below, or a
// spoofed header decides where the recipient is sent.
if (isset($_SERVER['HTTP_HOST']) == true) {
    define('HOSTNAME', $_SERVER['HTTP_HOST']);

    // else if script was not requested from a browser (e.g. scheduled task), then define hostname setting for hostname
} else {
    define('HOSTNAME', $row['hostname']);
}

// also define the hostname setting because in some areas we need to know the exact setting
define('HOSTNAME_SETTING', $row['hostname']);

define('EMAIL_ADDRESS', $row['email_address']);
define('TITLE', $row['title']);
define('META_DESCRIPTION', $row['meta_description']);
define('META_KEYWORDS', $row['meta_keywords']);
define('REMEMBER_ME', $row['remember_me']);
define('FORGOT_PASSWORD_LINK', $row['forgot_password_link']);
define('OAUTH_GOOGLE_ENABLED', $row['oauth_google_enabled']);
define('OAUTH_GOOGLE_CLIENT_ID', $row['oauth_google_client_id']);
// Sign-in providers besides Google whose buttons are shown (10.74).
define('SIGNIN_PROVIDERS', (string) ($row['signin_providers'] ?? ''));
define('BANNED_EMAIL_ADDRESSES', (string) ($row['banned_email_addresses'] ?? ''));
define('REMEMBER_ME_DEVICE_LIMIT_ENABLED', (int) ($row['remember_me_device_limit_enabled'] ?? 0));
define('REMEMBER_ME_DEVICE_LIMIT', (int) ($row['remember_me_device_limit'] ?? 0));
define('REMEMBER_ME_DEVICE_LIMIT_STRICT', (int) ($row['remember_me_device_limit_strict'] ?? 0));
// Two-step sign-in: accounts whose role is <= this value must have a second
// factor; 99 (also before the 8.40 upgrade adds the column) means none must.
define('MFA_REQUIRED_ROLE', (int) ($row['mfa_required_role'] ?? 99));
// Sign-in with a passkey alone offered on the sign-in screens; off before the
// upgrade adds the column.
define('PASSKEY_SIGNIN', (int) ($row['passkey_signin'] ?? 0));
define('MOBILE', $row['mobile']);
define('SEARCH_TYPE', $row['search_type']);
define('SOCIAL_NETWORKING', $row['social_networking']);
define('SOCIAL_NETWORKING_TYPE', $row['social_networking_type']);
define('SOCIAL_NETWORKING_PLUSONE', $row['social_networking_plusone']);
define('SOCIAL_NETWORKING_ADDTHIS', $row['social_networking_addthis']);
define('SOCIAL_NETWORKING_FACEBOOK', $row['social_networking_facebook']);
define('SOCIAL_NETWORKING_TWITTER', $row['social_networking_twitter']);
define('SOCIAL_NETWORKING_LINKEDIN', $row['social_networking_linkedin']);
define('SOCIAL_NETWORKING_WHATSAPP', $row['social_networking_whatsapp']);
define('SOCIAL_NETWORKING_TELEGRAM', $row['social_networking_telegram']);
define('SOCIAL_NETWORKING_PINTEREST', $row['social_networking_pinterest']);
define('SOCIAL_NETWORKING_REDDIT', $row['social_networking_reddit']);
define('SOCIAL_NETWORKING_EMAIL', $row['social_networking_email']);
define('CAPTCHA', $row['captcha']);
define('AUTO_DIALOGS', $row['auto_dialogs']);
define('MASS_DELETION', $row['mass_deletion']);
define('STRONG_PASSWORD', $row['strong_password']);
define('PASSWORD_HINT', $row['password_hint']);
define('PROXY_ADDRESS', $row['proxy_address']);
define('BADGE_LABEL', $row['badge_label']);
// An old zone name (US/Eastern) is read as its current one; a name this PHP
// does not know is '' so that the server's zone is used without a warning.
define('TIMEZONE', pg_timezone_canonical($row['timezone']));
define('DATE_FORMAT', $row['date_format']);
define('TIME_FORMAT', $row['time_format']);
define('ORGANIZATION_NAME', $row['organization_name']);
define('ORGANIZATION_ADDRESS_1', $row['organization_address_1']);
define('ORGANIZATION_ADDRESS_2', $row['organization_address_2']);
define('ORGANIZATION_CITY', $row['organization_city']);
define('ORGANIZATION_STATE', $row['organization_state']);
define('ORGANIZATION_ZIP_CODE', $row['organization_zip_code']);
define('ORGANIZATION_COUNTRY', $row['organization_country']);
define('OPT_IN_LABEL', $row['opt_in_label']);
define('VISITOR_TRACKING', $row['visitor_tracking']);
// Firewall master switch, defined from the config row exactly like every
// other feature flag (ECOMMERCE, ADS, VISITOR_TRACKING). Anything that needs
// to know whether the firewall is armed reads this constant rather than
// querying, so the answer is identical everywhere in the request.
define('WAF_ENABLED', isset($row['waf_enabled']) ? (int) $row['waf_enabled'] : 0);
// Update channel, same pattern: the column arrives with 2026.4.4, and a
// database that has not run that step yet reads 'stable' — the channel every
// installation was on before the setting existed. Only the two names the enum
// can hold are accepted, so a value edited by hand into something else cannot
// send the site looking for a package that does not exist.
define('SOFTWARE_UPDATE_CHANNEL',
    (isset($row['software_update_channel']) && ($row['software_update_channel'] === 'beta')) ? 'beta' : 'stable');
// Performance monitor switch, same pattern. Read here rather than acted on in
// perf_monitor_init(): that runs before this config row is loaded, so the
// shutdown handler is where the setting can actually be consulted. What it
// gates is all of the cost — one upsert — while the init half is a few
// microseconds of timers that are not worth a second config read to avoid.
define('PERF_MONITOR_ENABLED', isset($row['perf_monitor']) ? (int) $row['perf_monitor'] : 1);
// Signature time stamping, same pattern again: the columns arrive with
// 2026.4.4 and a database that has not run that step yet reads an empty
// address, which is what "no authority is used" looks like - so the code can
// land before the schema without the signature field breaking.
//
// Only the two schemes the panel offers are accepted; a value edited by hand
// into something else falls back to sending no credentials, rather than
// sending them in a way nobody chose.
define('SIGNATURE_TSA_URL', isset($row['signature_tsa_url']) ? (string) $row['signature_tsa_url'] : '');
define('SIGNATURE_TSA_AUTH', (isset($row['signature_tsa_auth']) && ($row['signature_tsa_auth'] === 'basic')) ? 'basic' : 'none');
define('SIGNATURE_TSA_USERNAME', isset($row['signature_tsa_username']) ? (string) $row['signature_tsa_username'] : '');
define('SIGNATURE_TSA_PASSWORD', isset($row['signature_tsa_password']) ? (string) $row['signature_tsa_password'] : '');
// Live chat switches, following the WAF_ENABLED pattern: the code may be
// newer than the database — when the column is missing the feature acts
// disabled, the page does not break. CHAT_ENABLED is absolute: while off,
// both the launcher and the actions are fully disabled (chat.php / api.php
// read this constant).
define('CHAT_ENABLED', isset($row['chat_enabled']) ? (int) $row['chat_enabled'] : 0);
define('CHAT_SITE_ENABLED', isset($row['chat_site_enabled']) ? (int) $row['chat_site_enabled'] : 0);
define('CHAT_OPERATOR_USER_ID', isset($row['chat_operator_user_id']) ? (int) $row['chat_operator_user_id'] : 0);
define('CHAT_WELCOME_MESSAGE', isset($row['chat_welcome_message']) ? $row['chat_welcome_message'] : '');
define('CHAT_OFFLINE_EMAIL', isset($row['chat_offline_email']) ? (int) $row['chat_offline_email'] : 1);
define('CHAT_CAPTCHA', isset($row['chat_captcha']) ? (int) $row['chat_captcha'] : 1);
// Site widget appearance settings (2026.4.3): theme, accent color, icon.
define('CHAT_WIDGET_THEME', isset($row['chat_widget_theme']) ? $row['chat_widget_theme'] : 'auto');
define('CHAT_WIDGET_COLOR', isset($row['chat_widget_color']) ? $row['chat_widget_color'] : '#0d6efd');
define('CHAT_WIDGET_ICON', isset($row['chat_widget_icon']) ? $row['chat_widget_icon'] : 'chat');
// Widget label (2026.4.2): empty = "Live Support" from the language file.
define('CHAT_WIDGET_TITLE', isset($row['chat_widget_title']) ? $row['chat_widget_title'] : '');
// Chat attachments (2026.4.2): off by default — no upload endpoint works
// until the operator enables them.
define('CHAT_ALLOW_FILES', isset($row['chat_allow_files']) ? (int) $row['chat_allow_files'] : 0);
define('CHAT_ALLOW_IMAGES', isset($row['chat_allow_images']) ? (int) $row['chat_allow_images'] : 0);
// Voice messages and audio files (2026.4.4): a separate switch from files -
// allowing documents is not the same decision as handing out a microphone.
define('CHAT_ALLOW_AUDIO', isset($row['chat_allow_audio']) ? (int) $row['chat_allow_audio'] : 0);
define('CHAT_VISITOR_IMAGE_LIMIT', isset($row['chat_visitor_image_limit']) ? (int) $row['chat_visitor_image_limit'] : 5);
// Scheduled-job dispatch (2026.4.2), same pattern: off when the columns are
// not there yet, so the general job on an installation that has not run the
// upgrade simply dispatches nothing. JOB_DISPATCH is a comma separated list of
// job names; the master switch and the list are read separately so that
// turning the switch off keeps the operator's selection for next time.
define('JOB_DISPATCH_ENABLED', isset($row['job_dispatch_enabled']) ? (int) $row['job_dispatch_enabled'] : 0);
define('JOB_DISPATCH', isset($row['job_dispatch']) ? $row['job_dispatch'] : '');
define('ALLOWED_BOTS', $row['allowed_bots']);
define('BLOCK_UNKNOWN_BOTS', (int) $row['block_unknown_bots']);
define('PAY_PER_CLICK_FLAG', $row['pay_per_click_flag']);
define('STATS_URL', $row['stats_url']);
define('GOOGLE_ANALYTICS', $row['google_analytics']);
define('GOOGLE_ANALYTICS_WEB_PROPERTY_ID', $row['google_analytics_web_property_id']);
// Cookie consent (2026.4.8): off until the columns exist, so an installation
// that has the files but not the upgrade sets its cookies as before.
define('COOKIE_CONSENT', isset($row['cookie_consent']) ? (int) $row['cookie_consent'] : 0);
define('COOKIE_CONSENT_POLICY_URL', (string) ($row['cookie_consent_policy_url'] ?? ''));
define('REGISTRATION_CONTACT_GROUP_ID', $row['registration_contact_group_id']);
define('REGISTRATION_EMAIL_ADDRESS', $row['registration_email_address']);
define('MEMBER_ID_LABEL', $row['member_id_label']);
define('MEMBERSHIP_CONTACT_GROUP_ID', $row['membership_contact_group_id']);
define('MEMBERSHIP_EMAIL_ADDRESS', $row['membership_email_address']);
define('MEMBERSHIP_EXPIRATION_WARNING_EMAIL', $row['membership_expiration_warning_email']);
define('MEMBERSHIP_EXPIRATION_WARNING_EMAIL_SUBJECT', $row['membership_expiration_warning_email_subject']);
define('MEMBERSHIP_EXPIRATION_WARNING_EMAIL_PAGE_ID', $row['membership_expiration_warning_email_page_id']);
define('MEMBERSHIP_EXPIRATION_WARNING_EMAIL_DAYS_BEFORE_EXPIRATION', $row['membership_expiration_warning_email_days_before_expiration']);
define('ECOMMERCE', $row['ecommerce']);
define('ECOMMERCE_MULTICURRENCY', $row['ecommerce_multicurrency']);
define('ECOMMERCE_TAX', $row['ecommerce_tax']);
define('ECOMMERCE_TAX_EXEMPT', $row['ecommerce_tax_exempt']);
define('ECOMMERCE_TAX_EXEMPT_LABEL', $row['ecommerce_tax_exempt_label']);
define('ECOMMERCE_SHIPPING', $row['ecommerce_shipping']);
define('ECOMMERCE_RECIPIENT_MODE', $row['ecommerce_recipient_mode']);
define('USPS_USER_ID', $row['usps_user_id']);
define('ECOMMERCE_ADDRESS_VERIFICATION', $row['ecommerce_address_verification']);
define('ECOMMERCE_ADDRESS_VERIFICATION_ENFORCEMENT_TYPE', $row['ecommerce_address_verification_enforcement_type']);
define('UPS', $row['ups']);
define('FEDEX', $row['fedex']);
define('ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE', $row['ecommerce_product_restriction_message']);
define('ECOMMERCE_NO_SHIPPING_METHODS_MESSAGE', $row['ecommerce_no_shipping_methods_message']);
define('ECOMMERCE_END_OF_DAY_TIME', mb_substr($row['ecommerce_end_of_day_time'], 0, 5));
define('ECOMMERCE_EMAIL_ADDRESS', $row['ecommerce_email_address']);
define('ECOMMERCE_LEGAL_DOCUMENTS', (int) ($row['ecommerce_legal_documents'] ?? 0) === 1);
define('ECOMMERCE_KVKK_PAGE_ID', (int) ($row['ecommerce_kvkk_page_id'] ?? 0));
define('ECOMMERCE_GIFT_CARD', $row['ecommerce_gift_card']);
define('ECOMMERCE_GIFT_CARD_VALIDITY_DAYS', $row['ecommerce_gift_card_validity_days']);
define('ECOMMERCE_GIVEX', $row['ecommerce_givex']);
define('ECOMMERCE_GIVEX_PRIMARY_HOSTNAME', $row['ecommerce_givex_primary_hostname']);
define('ECOMMERCE_GIVEX_SECONDARY_HOSTNAME', $row['ecommerce_givex_secondary_hostname']);
define('ECOMMERCE_GIVEX_USER_ID', $row['ecommerce_givex_user_id']);
define('ECOMMERCE_GIVEX_PASSWORD', $row['ecommerce_givex_password']);
define('ECOMMERCE_CREDIT_DEBIT_CARD', $row['ecommerce_credit_debit_card']);
define('ECOMMERCE_AMERICAN_EXPRESS', $row['ecommerce_american_express']);
define('ECOMMERCE_DINERS_CLUB', $row['ecommerce_diners_club']);
define('ECOMMERCE_DISCOVER_CARD', $row['ecommerce_discover_card']);
define('ECOMMERCE_MASTERCARD', $row['ecommerce_mastercard']);
define('ECOMMERCE_VISA', $row['ecommerce_visa']);
define('ECOMMERCE_TROY', $row['ecommerce_troy']);
define('ECOMMERCE_PAYMENT_GATEWAY', $row['ecommerce_payment_gateway']);
define('ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE', $row['ecommerce_payment_gateway_transaction_type']);
define('ECOMMERCE_PAYMENT_GATEWAY_MODE', $row['ecommerce_payment_gateway_mode']);
define('ECOMMERCE_AUTHORIZENET_API_LOGIN_ID', $row['ecommerce_authorizenet_api_login_id']);
// The gateways' secrets are stored sealed (pg_gateway_secret_fields()); a
// plain value from before still reads as it is.
define('ECOMMERCE_AUTHORIZENET_TRANSACTION_KEY', pg_gateway_secret_value($row['ecommerce_authorizenet_transaction_key']));
define('ECOMMERCE_CLEARCOMMERCE_CLIENT_ID', $row['ecommerce_clearcommerce_client_id']);
define('ECOMMERCE_CLEARCOMMERCE_USER_ID', $row['ecommerce_clearcommerce_user_id']);
define('ECOMMERCE_CLEARCOMMERCE_PASSWORD', $row['ecommerce_clearcommerce_password']);
define('ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_STORE_NUMBER', $row['ecommerce_first_data_global_gateway_store_number']);
define('ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_PEM_FILE_NAME', $row['ecommerce_first_data_global_gateway_pem_file_name']);
define('ECOMMERCE_PAYPAL_PAYFLOW_PRO_PARTNER', $row['ecommerce_paypal_payflow_pro_partner']);
define('ECOMMERCE_PAYPAL_PAYFLOW_PRO_MERCHANT_LOGIN', $row['ecommerce_paypal_payflow_pro_merchant_login']);
define('ECOMMERCE_PAYPAL_PAYFLOW_PRO_USER', $row['ecommerce_paypal_payflow_pro_user']);
define('ECOMMERCE_PAYPAL_PAYFLOW_PRO_PASSWORD', pg_gateway_secret_value($row['ecommerce_paypal_payflow_pro_password']));
define('ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_USERNAME', $row['ecommerce_paypal_payments_pro_api_username']);
define('ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_PASSWORD', pg_gateway_secret_value($row['ecommerce_paypal_payments_pro_api_password']));
define('ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_SIGNATURE', $row['ecommerce_paypal_payments_pro_api_signature']);
define('ECOMMERCE_SAGE_MERCHANT_ID', $row['ecommerce_sage_merchant_id']);
define('ECOMMERCE_SAGE_MERCHANT_KEY', $row['ecommerce_sage_merchant_key']);
define('ECOMMERCE_STRIPE_API_KEY', $row['ecommerce_stripe_api_key']);
define('ECOMMERCE_SURCHARGE_PERCENTAGE', $row['ecommerce_surcharge_percentage']);
define('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT', $row['ecommerce_paypal_express_checkout']);
define('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_TRANSACTION_TYPE', $row['ecommerce_paypal_express_checkout_transaction_type']);
define('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_MODE', $row['ecommerce_paypal_express_checkout_mode']);
define('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_USERNAME', $row['ecommerce_paypal_express_checkout_api_username']);
define('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_PASSWORD', pg_gateway_secret_value($row['ecommerce_paypal_express_checkout_api_password']));
define('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_API_SIGNATURE', $row['ecommerce_paypal_express_checkout_api_signature']);
define('ECOMMERCE_OFFLINE_PAYMENT', $row['ecommerce_offline_payment']);
define('ECOMMERCE_OFFLINE_PAYMENT_ONLY_SPECIFIC_ORDERS', $row['ecommerce_offline_payment_only_specific_orders']);
// Days after which the periodic job cancels an unpaid bank transfer order; 0 disables the sweep.
define('ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS', (int) ($row['ecommerce_offline_payment_cancel_days'] ?? 0));
define('ECOMMERCE_PRIVATE_FOLDER_ID', $row['ecommerce_private_folder_id']);
define('ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID', $row['ecommerce_retrieve_order_next_page_id']);
define('ECOMMERCE_REWARD_PROGRAM', $row['ecommerce_reward_program']);
define('ECOMMERCE_REWARD_PROGRAM_POINTS', $row['ecommerce_reward_program_points']);
define('ECOMMERCE_REWARD_PROGRAM_MEMBERSHIP', $row['ecommerce_reward_program_membership']);
define('ECOMMERCE_REWARD_PROGRAM_MEMBERSHIP_DAYS', $row['ecommerce_reward_program_membership_days']);
define('ECOMMERCE_REWARD_PROGRAM_EMAIL', $row['ecommerce_reward_program_email']);
define('ECOMMERCE_REWARD_PROGRAM_EMAIL_BCC_EMAIL_ADDRESS', $row['ecommerce_reward_program_email_bcc_email_address']);
define('ECOMMERCE_REWARD_PROGRAM_EMAIL_SUBJECT', $row['ecommerce_reward_program_email_subject']);
define('ECOMMERCE_REWARD_PROGRAM_EMAIL_PAGE_ID', $row['ecommerce_reward_program_email_page_id']);
define('ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL', $row['ecommerce_custom_product_field_1_label']);
define('ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL', $row['ecommerce_custom_product_field_2_label']);
define('ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL', $row['ecommerce_custom_product_field_3_label']);
define('ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL', $row['ecommerce_custom_product_field_4_label']);
define('ECOMMERCE_IYZIPAY_API_KEY', $row['ecommerce_iyzipay_api_key']);
define('ECOMMERCE_IYZIPAY_SECRET_KEY', pg_gateway_secret_value($row['ecommerce_iyzipay_secret_key']));
define('ECOMMERCE_IYZIPAY_INSTALLMENT', $row['ecommerce_iyzipay_installment']);
define('ECOMMERCE_IYZIPAY_THREEDS', $row['ecommerce_iyzipay_threeds']);
define('ECOMMERCE_PAY_WITH_IYZICO', $row['ecommerce_pay_with_iyzico']);
define('ECOMMERCE_SHOW_PRODUCT_IMAGES', $row['ecommerce_show_product_images']);
define('FORMS', $row['forms']);
define('CALENDARS', $row['calendars']);
define('ADS', $row['ads']);
define('AFFILIATE_PROGRAM', $row['affiliate_program']);
define('AFFILIATE_DEFAULT_COMMISSION_RATE', $row['affiliate_default_commission_rate']);
define('AFFILIATE_AUTOMATIC_APPROVAL', $row['affiliate_automatic_approval']);
define('AFFILIATE_CONTACT_GROUP_ID', $row['affiliate_contact_group_id']);
define('AFFILIATE_EMAIL_ADDRESS', $row['affiliate_email_address']);
define('AFFILIATE_GROUP_OFFER_ID', $row['affiliate_group_offer_id']);
define('MAILCHIMP', $row['mailchimp']);
define('DEBUG', $row['debug']);
define('SEO_ANALYSES', $row['number_of_queries']);
define('NUMBER_OF_EMAIL_RECIPIENTS', $row['number_of_email_recipients']);
define('SPECIAL_USER_ID', $row['special_user_id']);
define('LAST_SITEMAP_CHECK_TIMESTAMP', $row['last_sitemap_check_timestamp']);
define('LAST_SITEMAP_CHECK_HASH', $row['last_sitemap_check_hash']);
define('LAST_RECURRING_COMMISSION_CHECK_TIMESTAMP', $row['last_recurring_commission_check_timestamp']);
define('INSTALLER', $row['installer']);
define('SUBSCRIPTION_ID', $row['subscription_id']);
define('SUBSCRIPTION_KEY', $row['subscription_key']);
define('STRUTURED_DATA', $row['strutured_data']);
define('ADVANCED_VISUAL_EFFECTS', $row['advanced_visual_effects']);
define('LAST_SOFTWARE_AUTO_BACKUP', $row['last_software_auto_backup']);
define('ENABLE_PARASUT', $row['enable_parasut'] ?? 0);
define('PARASUT_TC_IN_FIELD', $row['parasut_tc_in_field'] ?? 'do not use');
define('PARASUT_CLIENT_ID', $row['parasut_client_id'] ?? '');
define('PARASUT_USERNAME', $row['parasut_username'] ?? '');
// The client secret and the account password live inside this blob, still
// encrypted. They are decoded on the request that actually calls Parasut
// (_parasut_credentials()) rather than being unwrapped into a constant that
// every page of the site would carry.
define('PARASUT_CREDENTIALS_ENC', $row['parasut_credentials_enc'] ?? '');
// Workspace module: channels, tasks and the planning board. Read defensively for
// the same reason as the ERP switch below - the files can land before the columns.
// The day and the week are the defaults a person's own profile falls back to; the
// week is a bit mask with Monday as bit 0.
define('WORKSPACE_ENABLED', isset($row['workspace_enabled']) ? (int) $row['workspace_enabled'] : 0);
define('WS_DAY_MINUTES', isset($row['ws_day_minutes']) ? (int) $row['ws_day_minutes'] : 480);
define('WS_WORKDAYS', isset($row['ws_workdays']) ? (int) $row['ws_workdays'] : 31);
define('WS_DEFAULT_TASK_MINUTES', isset($row['ws_default_task_minutes']) ? (int) $row['ws_default_task_minutes'] : 60);
// ERP module. Read defensively: code lands before the schema does on a site that
// has its files replaced and its upgrade run afterwards, and a missing column has
// to read as "off" rather than as a notice on every page.
define('ERP_ENABLED', isset($row['erp_enabled']) ? (int) $row['erp_enabled'] : 0);
define('ERP_PARASUT_ENABLED', isset($row['erp_parasut_enabled']) ? (int) $row['erp_parasut_enabled'] : 0);
define('ERP_DEFAULT_SERIES', $row['erp_default_series'] ?? 'PGF');
define('ERP_AUTO_INVOICE_ON', $row['erp_auto_invoice_on'] ?? 'off');
// The two filters of that invoice (2026.11.0, 11.0.58): buyers with a tax
// number only, and the smallest order in minor units of the base currency.
// Off and 0 until the step has run.
define('ERP_AUTO_INVOICE_TAX_NUMBER_ONLY', isset($row['erp_auto_invoice_tax_number_only']) ? (int) $row['erp_auto_invoice_tax_number_only'] : 0);
define('ERP_AUTO_INVOICE_MIN_TOTAL', isset($row['erp_auto_invoice_min_total']) ? (int) $row['erp_auto_invoice_min_total'] : 0);
// Whether marketplace orders are invoiced on their own too (2026.11.0,
// 11.0.62). Off until the step has run.
define('ERP_AUTO_INVOICE_MARKETPLACE', isset($row['erp_auto_invoice_marketplace']) ? (int) $row['erp_auto_invoice_marketplace'] : 0);
// The e-Fatura thresholds (2026.11.0, 11.0.61) in minor units of the base
// currency: sales over the internet and every sale. 0 (off) until the step
// has run.
define('ERP_EFATURA_WEB_THRESHOLD', isset($row['erp_efatura_web_threshold']) ? (int) $row['erp_efatura_web_threshold'] : 0);
define('ERP_EFATURA_GENERAL_THRESHOLD', isset($row['erp_efatura_general_threshold']) ? (int) $row['erp_efatura_general_threshold'] : 0);
define('ERP_DEFAULT_CASH_ACCOUNT_ID', isset($row['erp_default_cash_account_id']) ? (int) $row['erp_default_cash_account_id'] : 0);
// The account a counter sale with no customer is billed to (4.59); 0 = none named.
define('ERP_WALKIN_ACCOUNT_ID', isset($row['erp_walkin_account_id']) ? (int) $row['erp_walkin_account_id'] : 0);
define('ERP_EINVOICE_SCENARIO', $row['erp_einvoice_scenario'] ?? 'basic');
// A document created at the e-document provider is handed to the tax authority
// in the same step unless the store says otherwise (4.63). On by default: a
// button that says "send" is expected to finish the job.
define('ERP_EDOC_AUTOSEND', isset($row['erp_edoc_autosend']) ? (int) $row['erp_edoc_autosend'] : 1);
define('ERP_WEB_ADDRESS', $row['erp_web_address'] ?? '');
define('ERP_SELLER_VKN', $row['erp_seller_vkn'] ?? '');
define('ERP_SELLER_TAX_OFFICE', $row['erp_seller_tax_office'] ?? '');
// Foreign currency in the ERP is opt-in; off, everything is in the base currency.
define('ERP_FX_ENABLED', isset($row['erp_fx_enabled']) ? (int) $row['erp_fx_enabled'] : 0);
define('ERP_FX_CURRENCIES', $row['erp_fx_currencies'] ?? 'USD,EUR,GBP');
define('ERP_FX_AUTO_DIFF', isset($row['erp_fx_auto_diff']) ? (int) $row['erp_fx_auto_diff'] : 1);
define('ERP_DEFAULT_DUE_DAYS', isset($row['erp_default_due_days']) ? (int) $row['erp_default_due_days'] : 0);
// The prices an account has agreed, shown and charged in the store to the
// member whose contact the account is linked to (2026.4.10, 10.59;
// pg_erp_member_prices()). Off by default.
define('ERP_STOREFRONT_ACCOUNT_PRICES', !empty($row['erp_storefront_account_prices']));
// "Put it on my account" at checkout for a member whose account has a credit
// limit (2026.4.10, 10.60; pg_erp_open_account()). Off by default.
define('ERP_OPEN_ACCOUNT_PAYMENT', !empty($row['erp_open_account_payment']));

// Overdue receivable reminders; zero days is off. The switches default on so
// that setting the days is the only step.
define('ERP_OVERDUE_NOTIFY_DAYS', isset($row['erp_overdue_notify_days']) ? (int) $row['erp_overdue_notify_days'] : 0);
define('ERP_OVERDUE_NOTIFY_PANEL', isset($row['erp_overdue_notify_panel']) ? (int) $row['erp_overdue_notify_panel'] : 1);
define('ERP_OVERDUE_NOTIFY_EMAIL', isset($row['erp_overdue_notify_email']) ? (int) $row['erp_overdue_notify_email'] : 1);
define('ERP_OVERDUE_NOTIFY_PUSH', isset($row['erp_overdue_notify_push']) ? (int) $row['erp_overdue_notify_push'] : 1);
define('ERP_OVERDUE_NOTIFY_RECIPIENTS', $row['erp_overdue_notify_recipients'] ?? '');
define('ERP_OVERDUE_NOTIFY_FREQUENCY', (($row['erp_overdue_notify_frequency'] ?? 'daily') === 'weekly') ? 'weekly' : 'daily');
define('ERP_OVERDUE_NOTIFY_HOUR', isset($row['erp_overdue_notify_hour']) ? (int) $row['erp_overdue_notify_hour'] : 9);
// The reminder e-mail to the customer is outbound mail, so it starts off.
define('ERP_OVERDUE_NOTIFY_CUSTOMER', isset($row['erp_overdue_notify_customer']) ? (int) $row['erp_overdue_notify_customer'] : 0);
define('PARASUT_COMPANY_ID', $row['parasut_company_id'] ?? '');
define('PARASUT_DEFAULT_PRODUCT_ID', $row['parasut_default_product_id'] ?? '');
define('PARASUT_DEFAULT_WAREHOUSE_ID', $row['parasut_default_warehouse_id'] ?? '');
define('PARASUT_API_BASE', 'https://api.parasut.com');
// Where the Parasut token was kept until 2026.4.10, in plain text. Read once
// to move it into the sealed service tokens (includes/fn/parasut.php).
define('PARASUT_TOKEN_CACHE', dirname(__FILE__) . '/data/parasut_token.json');
define('ENABLE_IYZIPAY_PROTECTED_CURRENCY', $row['enable_iyzipay_protected_currency']);
define('IYZIPAY_PROTECTED_CURRENCY_CODE', $row['iyzipay_protected_currency_code']);
define('INDEXNOW_KEY', $row['indexnow_key']);
// The code Google Search Console asks the pages to carry in a meta tag
// (2026.4.10, 10.73; includes/fn/search_console.php). Empty before the upgrade.
define('GOOGLE_SITE_VERIFICATION', (string) ($row['google_site_verification'] ?? ''));
// Large image previews for every indexed page (2026.11.0, 11.0.51;
// pg_page_robots_content()). Off before the upgrade.
define('MAX_IMAGE_PREVIEW_LARGE', (int) ($row['max_image_preview_large'] ?? 0) == 1);
// Page requests on another host name go to config.hostname with a 301
// (2026.11.0, 11.0.52; get_page.php). Off before the upgrade.
define('MAIN_HOST_REDIRECT', (int) ($row['main_host_redirect'] ?? 0) == 1);
// A product review may carry one image (2026.11.0, 11.0.57;
// includes/fn/reviews.php). Off before the upgrade.
define('REVIEW_PHOTOS', (int) ($row['review_photos'] ?? 0) == 1);

// Open Graph and structured data settings (2026.4.4). Read with a fallback so
// an installation that takes the code without running the database upgrade
// keeps today's behaviour: every one of these reads as "not configured".
define('OG_DEFAULT_IMAGE', $row['og_default_image'] ?? '');
define('APP_ICON', $row['app_icon'] ?? '');
define('ORGANIZATION_LOGO', $row['organization_logo'] ?? '');
define('MERCHANT_COUNTRY', $row['merchant_country'] ?? '');
define('MERCHANT_SHIPPING_RATE', (int) ($row['merchant_shipping_rate'] ?? -1));
define('MERCHANT_TRANSIT_DAYS_MIN', (int) ($row['merchant_transit_days_min'] ?? 1));
define('MERCHANT_TRANSIT_DAYS_MAX', (int) ($row['merchant_transit_days_max'] ?? 3));
define('MERCHANT_RETURN_DAYS', (int) ($row['merchant_return_days'] ?? -1));
define('MERCHANT_RETURN_FEES', (int) ($row['merchant_return_fees'] ?? 0));
define('SITE_CUSTOM_JSONLD', $row['custom_jsonld'] ?? '');
define('BARCODE_ENABLED', !empty($row['barcode_enabled']));
define('BARCODE_DEFAULT_TYPE', $row['barcode_default_type'] ?? 'CODE128');
define('BARCODE_LABEL_WIDTH', $row['barcode_label_width'] ?? 60);
define('BARCODE_LABEL_HEIGHT', $row['barcode_label_height'] ?? 40);
define('BARCODE_LABEL_TEMPLATE', $row['barcode_label_template'] ?? '');

// Front-end translation (2026.4.6, 6.2; includes/fn/translate.php). Read
// defensively like the modules above: the files land before the upgrade runs.
// TRANSLATION_READY is the whole "is the schema there" answer - the columns and
// the tables arrive in one step. The source language is the language the pages
// are written in; empty means the panel language, read here from the row rather
// than from SOFTWARE_LANGUAGE, which a request may have set to something else.
define('TRANSLATION_READY', is_array($row) && array_key_exists('translation_prefixes', $row));
define('TRANSLATION_SOURCE_LANGUAGE', (($row['translation_source_language'] ?? '') !== '')
    ? (string) $row['translation_source_language']
    : ((isset($row['software_language']) && $row['software_language'] !== '' && $row['software_language'] !== 'undefined') ? (string) $row['software_language'] : 'en'));
// Whether that is a choice of the site: without one the pages are in the
// panel's language (pg_page_language()).
define('TRANSLATION_SOURCE_CHOSEN', ($row['translation_source_language'] ?? '') !== '');
define('TRANSLATION_PREFIXES', (string) ($row['translation_prefixes'] ?? ''));
// The Google Cloud key stays encrypted (cipher:iv) in the constant and is
// decoded on the request that calls Google (pg_tr_google_key()).
define('TRANSLATION_GOOGLE_KEY_ENC', (string) ($row['translation_google_key'] ?? ''));
define('TRANSLATION_STYLE_NOTE', (string) ($row['translation_style_note'] ?? ''));
define('TRANSLATION_ATTRIBUTION', isset($row['translation_attribution']) ? (int) $row['translation_attribution'] : 1);
// Automatic language redirect (2026.4.10, 10.1; includes/fn/language_redirect.php).
// Off, and the defaults of its schema step, while the columns are not there.
define('LANGUAGE_REDIRECT', !empty($row['language_redirect']));
define('LANGUAGE_REDIRECT_MODE', in_array(($row['language_redirect_mode'] ?? ''), array('language', 'country', 'both'), true) ? (string) $row['language_redirect_mode'] : 'both');
define('LANGUAGE_REDIRECT_SCOPE', (($row['language_redirect_scope'] ?? '') === 'all') ? 'all' : 'home');
define('LANGUAGE_REDIRECT_FALLBACK', (string) ($row['language_redirect_fallback'] ?? ''));

// Operations alerts (2026.11.0, 11.0.5; includes/fn/ops_alerts.php). Off
// while the columns are not there: the general job of a site that has the
// files but not the upgrade raises nothing. The step turns them on, with the
// e-mail and device channels, to the site's own address.
define('OPS_ALERTS', isset($row['ops_alerts']) ? (int) $row['ops_alerts'] : 0);
define('OPS_ALERT_EMAIL', isset($row['ops_alert_email']) ? (int) $row['ops_alert_email'] : 0);
define('OPS_ALERT_PUSH', isset($row['ops_alert_push']) ? (int) $row['ops_alert_push'] : 0);
define('OPS_ALERT_RECIPIENTS', (string) ($row['ops_alert_recipients'] ?? ''));
// The thresholds of the checks, 0 switching one off; the step's defaults while
// a column is missing.
define('OPS_ALERT_ERROR_RATE', isset($row['ops_alert_error_rate']) ? (int) $row['ops_alert_error_rate'] : 50);
define('OPS_ALERT_DISK_PERCENT', isset($row['ops_alert_disk_percent']) ? (int) $row['ops_alert_disk_percent'] : 10);
define('OPS_ALERT_MAIL_FAILURES', isset($row['ops_alert_mail_failures']) ? (int) $row['ops_alert_mail_failures'] : 10);
define('OPS_ALERT_CERT_DAYS', isset($row['ops_alert_cert_days']) ? (int) $row['ops_alert_cert_days'] : 14);
// Whether an update backs up the files it replaces and the database first
// (2026.11.0, 11.0.6; pg_update_backup_create()). On while the column is not
// there: the step defaults it on too.
define('UPDATE_BACKUP', isset($row['update_backup']) ? (int) $row['update_backup'] : 1);
// Maintenance mode (2026.11.0, 11.0.7; includes/fn/maintenance_mode.php):
// off, with no end and no listed address, while the columns are not there.
define('MAINTENANCE_MODE', isset($row['maintenance_mode']) ? (int) $row['maintenance_mode'] : 0);
define('MAINTENANCE_UNTIL', isset($row['maintenance_until']) ? (int) $row['maintenance_until'] : 0);
define('MAINTENANCE_ALLOW_IPS', (string) ($row['maintenance_allow_ips'] ?? ''));
// Page revisions (2026.11.0, 11.0.15; includes/fn/page_revisions.php): how
// many revisions of a page are kept whatever their age, and for how many days
// a revision is kept whatever its place. The step's defaults while the
// columns are not there.
define('PAGE_REVISIONS_KEEP', isset($row['page_revisions_keep']) ? (int) $row['page_revisions_keep'] : 30);
define('PAGE_REVISIONS_DAYS', isset($row['page_revisions_days']) ? (int) $row['page_revisions_days'] : 90);

// Speculation Rules prefetch of menu links (2026.11.0, 11.0.127;
// includes/fn/speculation.php). Off while the column is not there: before the
// upgrade there is no switch to turn it off.
define('SPECULATION_PREFETCH', isset($row['speculation_prefetch']) ? (int) $row['speculation_prefetch'] : 0);


if (!defined('SOFTWARE_LANGUAGE')) {
    $lang = isset($row['software_language']) && $row['software_language'] !== '' && $row['software_language'] !== 'undefined'
        ? $row['software_language']
        : (defined('DEFAULT_SOFTWARE_LANGUAGE') ? DEFAULT_SOFTWARE_LANGUAGE : null);

    if ($lang !== null) {
        define('SOFTWARE_LANGUAGE', $lang);
    }
}


// If PHP is at least v5.1.3, then update timezone in PHP and MySQL.
// The timezone functions were added in v5.1.0, however the date('P') feature that we are using
// below to update MySQL was not added until v5.1.3, so that is why we are choosing that version.
if (version_compare(PHP_VERSION, '5.1.3', '>=') == true) {
    // Define the server timezone before we update the default timezone, so that we can know the server's default
    // timezone for the default option in the site settings.
    define('SERVER_TIMEZONE', @date_default_timezone_get());

    // If there is a timezone set in the site settings, then update PHP to use that.
    if (TIMEZONE != '') {
        date_default_timezone_set(TIMEZONE);

        // Otherwise there is not a timezone set, so update PHP to use server's timezone.
    } else {
        date_default_timezone_set(SERVER_TIMEZONE);
    }

    // Update timezone in MySQL to match PHP timezone.
    pg_site_session_zone_set();

    // Otherwise this is a site with an old PHP version, so just set the server timezone to empty string.
} else {
    define('SERVER_TIMEZONE', '');
}

// if the path is not defined yet, then that means this request was made from a cron job,
// so set path to value from the database
if (defined('PATH') == FALSE) {
    define('PATH', $row['path']);

    // prepare escaped version of path because we will use this a lot
    define('OUTPUT_PATH', h(PATH));

    // else the path is defined, so if the defined path is different from the path in the database,
// then update the path in the database, so that the next time the e-mail campaign job runs,
// it will have the correct path
} else if ((PATH != $row['path']) && empty($pg_path_guessed)) {
    $result = db_q("UPDATE config SET path = ?", array((string) PATH)) or output_error('Query failed.');
}

// A form posted from a page served in another language (/en/...) carries
// pg_lang, and so does an AJAX call made from one: the script that answers -
// its messages, its redirect, the e-mail it sends - answers in that language.
// A page request has its language from its address alone (the router), so
// ?pg_lang= on a page address changes nothing.
if (!defined('FRONTEND_LANGUAGE') && isset($_REQUEST['pg_lang']) && function_exists('pg_tr_define_from_request')
    && (basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) !== 'router.php')) {
    pg_tr_define_from_request();
}

// Check if we need to set a default value for logo_url
if (!defined('LOGO_URL')) {
    define('LOGO_URL', PATH . SOFTWARE_DIRECTORY . '/assets/images/logo.png?v=' . @filemtime(dirname(__FILE__) . '/assets/images/logo.png'));
}

// Check if we need to set a default value for control_panel_stylesheet_url
if (!defined('CONTROL_PANEL_STYLESHEET_URL')) {
    define('CONTROL_PANEL_STYLESHEET_URL', pg_default_control_panel_stylesheet_url());
}

// Where a form goes once it is saved (send_to) and the screen it was opened
// from (from) are single values that every screen reads from the request
// itself (174 files), so an array is turned away here, once, before any of
// them runs. See pg_request_single_values().
pg_request_single_values(array('send_to', 'from'));


// If this request was made over the web instead of a cron job,
// then deal with forcing secure mode and starting session.
if (!empty($_SERVER['HTTP_HOST'])) {

    // Determine if request is secure or not.
    $secure_request = check_if_request_is_secure();

    // Get secure_mode parameter safely (default: null)
    $secure_mode = isset($_GET['secure_mode']) ? $_GET['secure_mode'] : null;

    // If secure mode is enabled, and the visitor is not in secure mode,
    // and REQUIRE_SECURE_MODE has not been disabled in the config.php file,
    // then don't complete this request for the visitor.
    if (
        (URL_SCHEME === 'https://')
        && ($secure_request === false)
        && (
            (defined('REQUIRE_SECURE_MODE') === false)
            || (REQUIRE_SECURE_MODE !== false)
        )
    ) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            output_error(
                lang('Sorry, this website does not allow insecure requests. Please submit the form to a secure address (i.e. "https" instead of "http").'),
                403
            );

            // Redirect loop guard. A proxy or CDN is telling us the visitor already
            // arrived over HTTPS, but the peer that said so is not trusted (not on
            // Trusted Proxies, not a Cloudflare edge, no TRUST_PROXY_SSL_HEADERS),
            // so that claim was not honoured above. Redirecting to HTTPS would come
            // straight back to this point over the proxy's plain HTTP leg and loop
            // forever - the classic Cloudflare "Flexible" SSL lockout. Stop and
            // explain instead.
        } elseif (check_proxy_ssl_headers() === true) {
            output_error(pg_secure_mode_loop_guard_message(PATH . SOFTWARE_DIRECTORY . '/test_secure_mode.php'), 500);
        } else {
            // Use a temporary redirect. A 301 is cached by the browser, so a
            // misconfiguration keeps looping from cache even after the server side
            // has been corrected. An entry point that wrote a secret out of the
            // request's address before this file ran (prototype.php: a share
            // link's token) names the address as it came, which REQUEST_URL no
            // longer is.
            header('Location: https://' . HOSTNAME_SETTING . pg_uri_ascii(defined('PG_SECURE_MODE_REDIRECT_URL') ? PG_SECURE_MODE_REDIRECT_URL : REQUEST_URL), true, 302);
            exit();
        }

        // Otherwise, on a site without Secure Mode, a secure request asking for
        // secure_mode=false is sent to the plain address. A Secure Mode site never
        // sends a visitor to http (the parameter is ignored there), and the switch
        // is temporary: a 301 would stay cached in the visitor's browser.
    } elseif (
        (URL_SCHEME !== 'https://')
        && ($secure_request === true)
        && ($secure_mode === 'false')
    ) {
        header('Location: http://' . HOSTNAME_SETTING . pg_uri_ascii(defined('PG_SECURE_MODE_REDIRECT_URL') ? PG_SECURE_MODE_REDIRECT_URL : REQUEST_URL), true, 302);
        exit();
    }

    // Mark the session cookie Secure only when this request actually arrived
    // over https. URL_SCHEME is a static setting; a Secure cookie set over a
    // plain-http request (localhost, LAN) is discarded by the browser and no
    // new session could ever start there.
    if (pg_request_is_https() == true) {
        pg_ini_set('session.cookie_secure', '1');
    }

    // If PHP version is greater or equal to 5.2.0 then set HttpOnly flag
    if (version_compare(PHP_VERSION, '5.2.0', '>=')) {
        pg_ini_set('session.cookie_httponly', '1');
    }

    // Lax, said explicitly rather than left to the browser's default: the
    // cookie then never rides on a cross-site POST, except where a checkout
    // screen re-issues it as None for a payment gateway's return
    // (pg_session_cookie_allow_cross_site()). The setting exists from 7.3.
    if (version_compare(PHP_VERSION, '7.3.0', '>=')) {
        pg_ini_set('session.cookie_samesite', 'Lax'); // phpcs:ignore PHPCompatibility.IniDirectives.NewIniDirectives.session_cookie_samesiteFound -- guarded by version_compare() above
    }

    // The id in the cookie must be one this server issued: with strict mode
    // an id the browser was given elsewhere (a planted link) is not adopted
    // but replaced, so a fixation attempt never gets a session of its own.
    pg_ini_set('session.use_strict_mode', '1');

    // Start session after secure mode checks.
    //
    // An entry point that carries its own credentials asks for none: the
    // external API (integration.php) defines PG_NO_SESSION before including
    // this file. Without that, a signed-in operator's cookie in the same
    // browser would decide what an API call presenting no credentials is
    // allowed to do, and every anonymous request would leave a session file
    // behind. Those entry points set $_SESSION to an empty array first, so the
    // shared code that reads it finds nothing rather than warning.
    //
    // The cookie's name and path are set for those entry points too: they may
    // ask for its name.
    pg_session_install_cookie();

    if (!defined('PG_NO_SESSION')) {
        pg_session_install_open();

        // While the page cache is on, the pg_nc cookie follows the session
        // (includes/fn/page_cache.php).
        if (function_exists('pg_page_cache_watch_session')) {
            pg_page_cache_watch_session();
        }

        // A download answer tells the panel page that asked for it to stop
        // its leaving bar (includes/fn/output.php, pg_preloader_markup()).
        if (function_exists('pg_download_marker_watch')) {
            pg_download_marker_watch();
        }
    }
}




define('PRIVATE_LABEL', $private_label);

// custom_form.php: a form sent by another person than the one a form signed in
// here is handled as a new visitor's (includes/fn/form_account.php). Before the
// user is read, as the request keeps the user it starts with.
if (defined('PG_CUSTOM_FORM_ENTRY')) {
    pg_form_account_leave();
}

// Initialize user in order to handle remember me and set user information if user is logged in.
initialize_user();

// Numbers a visitor typed with an Arabic or Persian keyboard. The staff's own
// texts are left as typed (a heading that is only a year).
if (!empty($_POST) && !(defined('USER_ROLE') && ((int) USER_ROLE < 3) && USER_LOGGED_IN)) {
    $_REQUEST = array_replace($_REQUEST, array_intersect_key(pg_posted_digits($_POST), $_REQUEST));
    $_POST = pg_posted_digits($_POST);
}

// A form with more fields than max_input_vars, completed before the firewall
// reads it (includes/fn/post_vars.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/post_vars.php');
pg_post_vars_restore();

// Letters an old program sent in its country's code page. The external API
// (integration.php, mcp.php, oauth.php) answers such a field itself.
if (!defined('PG_API_ENTRY')) {
    pg_request_fields_utf8();
}

// ── Web Application Firewall (second pass) ───────────────────────────────
// Runs after initialize_user() so a "remember me" administrator is already
// recognised. Anything the router pass already did is latched and skipped;
// what happens here that could not happen there is content inspection, which
// needs to know whether the request comes from an authenticated designer
// (who edits HTML, JavaScript and SQL for a living) or from a stranger.
waf_run('init');

// A sign-in screen of this directory asked for with a sign-in, registration
// or password page as its send_to is sent on to its plain address; router.php
// does the same for the pages.
if (defined('REQUEST_URL')) {
    pg_membership_redirect(REQUEST_URL, 'pg_tr_prefix_map', true);
}

// Ban notices waf.php queued without a database or mail (includes/fn/
// waf_notice.php): sent by this request, and by the general job, which loads
// this file too. One file check when nothing is queued.
if (function_exists('pg_waf_ban_notice_send')) {
    pg_waf_ban_notice_send();
}

// Page cache: a write by a signed-in user or an API client may change what
// pages show, so every stored page is made old once the request ends
// (includes/fn/page_cache.php). The MCP server and OAuth answer reads with
// POST too, as does the API's POST /batch (pg_page_cache_api_path_reads()):
// the MCP server marks a tool call that wrote itself
// (pg_mcp_route_run()), OAuth changes no page. An API rehearsal (X-Dry-Run)
// writes nothing. A customer's cart and checkout leave the pages alone, a
// staff member's do not (pg_page_cache_customer_scripts()).
if (function_exists('pg_page_cache_request_dirties') && pg_page_cache_request_dirties(
    isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '',
    isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '',
    USER_LOGGED_IN,
    defined('PG_API_ENTRY') && !defined('PG_MCP_ENTRY') && !defined('PG_OAUTH_ENTRY'),
    pg_page_cache_request_api_path(),
    pg_page_cache_api_rehearsal(
        isset($_SERVER['HTTP_X_DRY_RUN']) ? $_SERVER['HTTP_X_DRY_RUN'] : '',
        isset($_GET['dry_run']) ? $_GET['dry_run'] : ''),
    pg_user_has_panel_access())) {
    pg_page_cache_mark_dirty();
}

// Set constant to value from database. Updated by async check after it completes.
define('SOFTWARE_UPDATE_AVAILABLE', $original_software_update_available);


// detect and set device type (i.e. desktop or mobile) in session and cookie if it has not already been done
initialize_device_type();

// Generate token and add it to session for visitor if it has not already been done in order to prevent CSRF attacks.
// We use this token in so many places (for post and get requests) so that is why we do this here.
initialize_token();

// Base currency. Defined whether or not the shop is switched on: the ERP keeps
// its books in this currency, and settings screens that carry ERP fields (the
// commerce tab, the account and till forms) print its symbol, so leaving the
// constants undefined on a site without a shop turned those screens into a
// fatal "undefined constant" error and made the ERP fall back to USD. The
// currencies table is small and always present, so this is one cheap read.
$base_currency = db_item("
    SELECT
        id,
        code,
        symbol,
        exchange_rate
    FROM currencies
    WHERE base = '1'
");

if (is_array($base_currency) && isset($base_currency['id']) && $base_currency['id'] !== '') {
    define('BASE_CURRENCY_ID', $base_currency['id']);
    define('BASE_CURRENCY_CODE', $base_currency['code']);
    define('BASE_CURRENCY_SYMBOL', $base_currency['symbol']);
} else {
    // No base currency is marked, so fall back to USD.
    define('BASE_CURRENCY_ID', 0);
    define('BASE_CURRENCY_CODE', 'USD');
    define('BASE_CURRENCY_SYMBOL', '$');
}

define('BASE_CURRENCY_EXCHANGE_RATE', 1);

$visitor_currency = array();
$visitor_market = array();
$posted_order = null;

// The visitor is back from a payment service with a payment started before this
// install had a session of its own. Before the order in the session is checked
// below, as it brings that order.
if (isset($_GET['mode']) && !defined('PG_NO_SESSION') && (session_status() === PHP_SESSION_ACTIVE)) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_payment_bridge.php');
    pg_session_payment_carry();
}

// If ecommerce is enabled, then check order and find the visitor's currency.
if (ECOMMERCE == true) {

    // If there is an order in this visitor's session, then check if order is still an incomplete
    // order that is allowed to be active for visitor.  This is important, because there might
    // be multiple users accessing the same order, at the same time.  So, if one user completes
    // the order, then we need to remove the order from the session for the other user.  This
    // will prevent the cart region, cart, and etc. from showing the completed order for the
    // other user.

    if (isset($_SESSION['ecommerce']['order_id']) && ($_SESSION['ecommerce']['order_id'] ?? '')) {

        $order = db_item(
            "SELECT id, status, transaction_id, payment_method FROM orders WHERE id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "'"
        );

        // If order was not found (e.g. deleted), or has already been completed, then this order
        // is not allowed to be active for the visitor, so remove it from session.
        if (!$order or $order['status'] != 'incomplete') {
            if ($order) {
                pg_cart_quote_visit_ordered((int) $order['id']);
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_sent_again.php');
                pg_order_paid_while_away($order);
            }

            unset($_SESSION['ecommerce']['order_id']);

        } elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $posted_order = $order;
        }
    }

    // A link may name the country the page is priced for (?pg_country=DE).
    pg_market_link_take();

    // On a site with markets the visitor's country decides the currency
    // (pg_market_visitor()): the market's, and the picked currency is not
    // read. A market whose currency has no rate above zero prices in base.
    if (pg_markets_on()) {
        $visitor_market_info = pg_market_visitor();

        if ($visitor_market_info['market'] !== null) {
            $visitor_currency = pg_visitor_currency_row(db_item(
                "SELECT id, code, symbol, exchange_rate FROM currencies WHERE code = '" . e($visitor_market_info['market']['currency_code']) . "'"
            ));

            if (isset($visitor_currency['id']) && $visitor_currency['id'] != '') {
                $visitor_market = $visitor_market_info['market'];

                // A market in the base currency rounds base prices; the
                // constants stay the base's (no code after the figure).
                if ($visitor_currency['id'] == BASE_CURRENCY_ID) {
                    $visitor_currency = array();
                }
            }
        }

    // If multi-currency is enabled in the site settings,
    // and the visitor has updated the currency,
    // and the updated currency is different from the base currency,
    // then get info about the visitor's currency. A currency without a rate
    // above zero falls back to the base (pg_visitor_currency_row()).
    } elseif (
        (ECOMMERCE_MULTICURRENCY == true)
        && (isset($_SESSION['ecommerce']['currency_id']) == true)
        && ($_SESSION['ecommerce']['currency_id'] != BASE_CURRENCY_ID)
    ) {
        $visitor_currency = pg_visitor_currency_row(db_item(
            "SELECT
                id,
                code,
                symbol,
                exchange_rate
            FROM currencies
            WHERE id = '" . escape($_SESSION['ecommerce']['currency_id']) . "'"
        ));
    }
}

// The visitor's currency, defined whether or not the shop is switched on, as
// the base currency is: a price is also printed without a shop (the services
// of the booking widget), and prepare_price_for_output() reads these. With
// the shop off they stand for the base currency at rate 1, no market.
// If a visitor currency was found, then prepare constants.
if (isset($visitor_currency['id']) && $visitor_currency['id'] != '') {
    define('VISITOR_CURRENCY_ID', $visitor_currency['id']);
    define('VISITOR_CURRENCY_CODE', $visitor_currency['code']);
    define('VISITOR_CURRENCY_CODE_FOR_OUTPUT', ' ' . $visitor_currency['code']);
    define('VISITOR_CURRENCY_SYMBOL', $visitor_currency['symbol']);
    define('VISITOR_CURRENCY_EXCHANGE_RATE', $visitor_currency['exchange_rate']);

    // Otherwise a visitor currency was not found, so just use base currency for visitor currency.
} else {
    define('VISITOR_CURRENCY_ID', BASE_CURRENCY_ID);
    define('VISITOR_CURRENCY_CODE', BASE_CURRENCY_CODE);
    define('VISITOR_CURRENCY_CODE_FOR_OUTPUT', '');
    define('VISITOR_CURRENCY_SYMBOL', BASE_CURRENCY_SYMBOL);
    define('VISITOR_CURRENCY_EXCHANGE_RATE', BASE_CURRENCY_EXCHANGE_RATE);
}

// The market the visitor's prices are converted and rounded by; 0 none.
define('VISITOR_MARKET_ID', isset($visitor_market['id']) ? (int) $visitor_market['id'] : 0);
define('VISITOR_MARKET_ROUNDING', isset($visitor_market['rounding']) ? $visitor_market['rounding'] : 'none');

// A form may write the customer or the billing details: an order under a
// payment takes them from the visit that started the payment alone. A payment
// found taken completes the order here, so the constants its receipt is
// printed with come first.
if ($posted_order !== null) {
    pg_order_under_payment_visit($posted_order, $_GET);
}

unset($posted_order);



//initialize the developer security page redirect for pin locked pages.
initialize_developer_security();

// A multipart form that lost its last fields at max_input_vars.
pg_post_vars_refuse_lost($pg_request_error);


// Presence ("who is online"). This check used to run here, then moved to the
// backend's AJAX heartbeat (api.php, action user_online_check, fired by
// backend.src.js every 50 seconds) to keep a query off every page load. But
// that heartbeat only runs inside the admin UI, so anyone browsing the public
// site - every ordinary member, and every visitor who signs in with Google -
// never got a stamp and stayed "offline" forever in the user list and in chat.
//
// So it runs here again, throttled through the session: at most one UPDATE per
// signed-in visitor per 50 seconds, instead of a query on every request. The
// backend heartbeat is left alone and still works.
if (defined('DB_CONNECTED')
    && defined('USER_LOGGED_IN') && USER_LOGGED_IN
    && (!defined('UPDATE_SEARCH_INDEX') || UPDATE_SEARCH_INDEX !== true)) {

    if ((time() - ((int) ($_SESSION['software']['presence_stamped_at'] ?? 0))) > 50) {
        $_SESSION['software']['presence_stamped_at'] = time();
        who_is_online(50);
    }
}