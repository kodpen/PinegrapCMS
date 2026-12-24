<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an address answers while the software is not installed: a page visit
 * goes to the installer, anything else gets an error status. router.php asks
 * before functions.php is loaded, init.php after it. The error page both of
 * them draw (pg_error_page_html()) is here too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether the text of data/config.php is the one of a folder that was never
 * installed: PHP that names no database, in a comment either, and loads no
 * other file that could. An empty or unreadable file is not: a full disk
 * leaves the first, and either may belong to a site. Pure.
 *
 * @param string|false $config the file's text
 * @return bool
 */
function pg_not_installed_config_shipped($config)
{
    $config = trim((string) $config);

    return (strpos($config, '<?php') === 0) && !preg_match('/DB_|\b(?:include|require)(?:_once)?\b/i', $config);
}

/**
 * What the request can be answered with: 'text' for the command line, 'api'
 * and 'json' as pg_db_guard_answer_kind() tells them apart, 'visit' for a
 * page a person opens, 'page' for one sent with another method, 'line' for a
 * file, a job or a script's fetch. Pure.
 *
 * @param string $sapi   PHP_SAPI
 * @param array  $server $_SERVER
 * @return string
 */
function pg_not_installed_answer_kind($sapi, $server)
{
    $kind = pg_db_guard_answer_kind($sapi, $server);

    if ($kind !== 'html') {
        return $kind;
    }

    $method = isset($server['REQUEST_METHOD']) ? (string) $server['REQUEST_METHOD'] : '';
    $script = isset($server['SCRIPT_NAME']) ? basename((string) $server['SCRIPT_NAME']) : '';
    $path = (string) parse_url('http://h' . (isset($server['REQUEST_URI']) ? (string) $server['REQUEST_URI'] : ''), PHP_URL_PATH);

    // Older browsers do not send Sec-Fetch-Mode. The extension needs a
    // letter: /version-2.0 is a page.
    if (($method === '')
        || preg_match('/^(?:.+_)?job\.php$/i', $script)
        || (isset($server['HTTP_SEC_FETCH_MODE']) && ($server['HTTP_SEC_FETCH_MODE'] !== 'navigate'))
        || (strpos($path, '/.') !== false)
        || (preg_match('/\.((?=[0-9]*[a-z])[a-z0-9]{1,8})$/i', $path, $extension) && !preg_match('/^(?:php|html?)$/i', $extension[1]))
    ) {
        return 'line';
    }

    return in_array($method, array('GET', 'HEAD'), true) ? 'visit' : 'page';
}

/**
 * The address of the software folder without a slash at its end, URL-encoded:
 * '/pinegrap', '/shop/pinegrap'. Read from the running script and the
 * folder's name on disk, as the site's path is in the database. Pure.
 *
 * @param string $script_name $_SERVER['SCRIPT_NAME']
 * @param string $folder      the software folder's name on disk
 * @param bool   $site_root   the script is the site root's own index.php
 * @return string
 */
function pg_not_installed_software_address($script_name, $folder, $site_root)
{
    // One slash at the start: two would make the first part a host name.
    $script = '/' . ltrim(str_replace('\\', '/', (string) $script_name), '/');
    $address = substr($script, 0, (int) strrpos($script, '/'));

    if ($site_root) {
        $address .= '/' . $folder;
    } else {
        // In any case: on Windows the address is spelled as it was typed. Not
        // found (an alias), the script's own folder is the software's.
        $position = strripos($script, '/' . $folder . '/');

        if ($position !== false) {
            $address = substr($script, 0, $position + 1 + strlen($folder));
        }
    }

    return implode('/', array_map('rawurlencode', explode('/', $address)));
}

/**
 * Answers a request on a site whose config.php defines no DB_HOST, and ends it.
 */
function pg_not_installed_stop()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/db_guard.php');

    $kind = pg_not_installed_answer_kind(PHP_SAPI, $_SERVER);
    $line = 'Pinegrap is not installed here yet: data/config.php names no database.';

    // No database, nothing to record: perf_monitor_shutdown() would look for
    // the connection's class and end the answer with a fatal error.
    unset($GLOBALS['perf_monitor']);

    if ($kind === 'text') {
        @file_put_contents('php://stderr', $line . "\n");
        exit(1);
    }

    $script = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';
    $software = pg_not_installed_software_address($script, basename(PG_FUNCTIONS_DIR), (basename($script) === 'index.php') && !defined('NON_ROOT_INDEX'));

    // The folder may be removed after an installation.
    $installer = is_file(PG_FUNCTIONS_DIR . '/install/index.php') ? $software . '/install/' : '';

    if (!headers_sent()) {
        header('Cache-Control: no-store, max-age=0');

        // A path without scheme and host: the browser keeps the ones it used,
        // whatever a proxy in front told this server.
        if (($kind === 'visit') && ($installer !== '') && pg_not_installed_config_shipped(@file_get_contents(PG_FUNCTIONS_DIR . '/data/config.php'))) {
            header('Location: ' . $installer, true, 302);
            exit();
        }

        http_response_code(($kind === 'api') ? 503 : 500);
        header('Content-Type: ' . (($kind === 'line') ? 'text/plain' : ((($kind === 'api') || ($kind === 'json')) ? 'application/json' : 'text/html')) . '; charset=utf-8');
    }

    if ($kind === 'line') {
        exit($line . "\n");
    }

    if ($kind === 'json') {
        exit(json_encode(array('status' => 'error', 'error' => 'not_installed', 'message' => $line)));
    }

    // The Site API's error envelope (api_fail()), whose files need a database.
    if ($kind === 'api') {
        $request_id = pg_db_guard_request_id();

        if (!headers_sent()) {
            header('X-Request-Id: ' . $request_id);
        }

        exit(json_encode(array('error' => array('code' => 'not_installed', 'message' => $line, 'request_id' => $request_id))));
    }

    require_once(PG_FUNCTIONS_DIR . '/functions.php');

    // The panel comes here before db_connect() has declared it.
    if (!class_exists('db')) {
        class db
        {
            public static $con;
        }
    }

    $path = substr($software, 0, strrpos($software, '/') + 1);
    $local = isset($_GET['local']) ? $_GET['local'] : '';

    foreach (array(
        'SOFTWARE_LANGUAGE' => (is_string($local) && pg_software_language_offered($local)) ? $local : pg_secure_mode_loop_guard_language(),
        'PATH' => $path,
        'OUTPUT_PATH' => h($path),
        'SOFTWARE_DIRECTORY' => basename(PG_FUNCTIONS_DIR),
        'OUTPUT_SOFTWARE_DIRECTORY' => h(substr($software, strlen($path))),
        'REQUEST_URL' => get_request_uri(),
        'ENVIRONMENT_SUFFIX' => pg_development_mode() ? 'src' : 'min',
        'EDITION' => 'CE',
    ) as $name => $value) {
        if (!defined($name)) {
            define($name, $value);
        }
    }

    exit(pg_error_page_html(
        lang('Software Configuration Error'),
        lang('Sorry, config.php is not configured properly. This probably means that the software has not been installed. Please install the software, or configure config.php properly.'),
        $installer,
        true,
        array('php_version' => PHP_VERSION, 'mysqli' => function_exists('mysqli_connect'), 'config_read' => false, 'connected' => false)
    ));
}

/**
 * The error page of a site that cannot serve: the reason, the way to the
 * installer, the server checks and the help links. Needs functions.php and
 * the OUTPUT_PATH, OUTPUT_SOFTWARE_DIRECTORY, ENVIRONMENT_SUFFIX and EDITION
 * constants.
 *
 * @param string $title     the browser tab's title
 * @param string $message   the reason, HTML
 * @param string $installer address of the installer, '' for no link
 * @param bool   $support   whether support is offered
 * @param array  $checks    for pg_system_info_error_checks()
 * @return string HTML
 */
function pg_error_page_html($title, $message, $installer, $support, array $checks)
{
    $link = function ($url, $icon, $text, $attributes = '') {
        return '<div class="col-12"><a ' . $attributes . 'href="' . h($url) . '" class="pg-button pg-button-quiet mb-2"><span class="material-icons">' . $icon . '</span>' . $text . '</a></div>';
    };

    $output_quick_fixes = ($installer !== '') ? '<p>' . lang('Possible quick fixes') . ':</p>' . $link($installer, 'install_desktop', lang('Install or Reinstall Software')) : '';
    $output_help = $support ? $link('https://www.kodpen.com/iletisim', 'support_agent', lang('Get Support'), 'target="_blank" ') : '';

    // The installation guide covers the configuration file and the web
    // server rules, which is what this screen is usually about.
    $documents_url = pg_help_url(array('topic' => 'installation'));

    if ($documents_url !== '') {
        $output_help .= $link($documents_url, 'article', lang('Documents'), 'target="_blank" rel="noopener" ');
    }

    if ($output_help !== '') {
        $output_help = '<p class="mt-5">' . lang('Other help links') . ':</p>' . $output_help;
    }

    return output_header_secure(array('title' => $title, 'icon' => 'setting')) . '
    <meta name="robots" content="noindex">
    <style>@layer custom {
    .alert.alert-danger{
        background: #ffe4e4ed !important;
        backdrop-filter: blur(4rem) brightness(3) saturate(8);
    }
    .card{
        background: #ffffffde;
        backdrop-filter: blur(8rem) brightness(2) saturate(9);
    }
    body{
        background: #0000008c;
    }
    h2.title{
        color:#fff;
    }
    @media (prefers-color-scheme: dark) {
        .alert.alert-danger{
            background: #0c0a0aed !important;
    
        }

        .card{
            background: #000000de;
        }
    }

    
    }</style>
    <main id="content" class="container">
        <div class="row">
            <div class="col-12">
                <div class="row mb-3  flex-wrap">
                    <div class="col-12 sm:col-12 text-center md:text-start">
                        <h2 class="d-inline-block title">' . lang('Error') . '</h2>
                    </div>
                </div>
                <div class="row" id="install_fields">
                    <div class="col-12 ">
                    <div class="alert theme-danger d-flex align-items-center">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" class="bi bi-exclamation-triangle-fill flex-shrink-0 me-3" viewBox="0 0 16 16" role="img" aria-label="Warning:">
                            <path d="M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767L8.982 1.566zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5zm.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/>
                        </svg>
                        <div>' . $message . '</div>
                    </div>
                        <div class="card my-7">
                         
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-12  my-3">
                                        <p>' . lang('The reason for the error is written above.') . '</p>
                                        ' . $output_quick_fixes . pg_system_info_error_checks_html(pg_system_info_error_checks($checks)) . $output_help . '
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <div id="footer" class="footer p-5  d-flex flex-wrap justify-content-center md:justify-content-between fg-white pg-print-none">
                    <h6 class="mx-auto">' . lang('Pinegrap Content Management System') . '</h6>
                    <h6 class="version_and_copyright mx-auto">' . EDITION . ' - <span class="material-icons" >copyright</span>' . date('Y', time()) . '</h6>
                </div>
            </body>
        </html>';
}
