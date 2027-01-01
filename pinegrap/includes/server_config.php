<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The web server configuration file in the WEB ROOT — web.config on IIS,
 * .htaccess on Apache, a sample snippet on nginx.
 *
 * That file is the site's, not the software's. It sits outside the software
 * folder, the update package never contains it, and the operator is free to
 * edit it. The consequence is that a rule added to the installer reaches
 * nobody who is already installed: every site created before it keeps the file
 * it was given on its first day, forever.
 *
 * So the rules live here, once, as blocks:
 *
 *   - the installer writes a file made of every block (pg_server_config_default),
 *   - an installed site is scanned block by block (pg_server_config_scan) and
 *     the System Status widget reports whatever is missing,
 *   - the operator presses one button and the missing blocks are inserted into
 *     the file they already have (pg_server_config_repair).
 *
 * Under includes/ rather than install/, for the reason the migration runner is:
 * the install folder can be deleted from a live server and this has to keep
 * working. install/index.php requires functions.php, and functions.php requires
 * this, so the installer and the running site read one list.
 *
 * Every path in a block is built from PATH and SOFTWARE_DIRECTORY at the moment
 * it is written. The software folder can be renamed and the site can live in a
 * sub-directory; a rule with "pinegrap/" typed into it is a rule that silently
 * protects nothing on a site whose folder is called something else.
 *
 * Compatibility: PHP 7.1 - 8.6
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INIT_LOADED') && !defined('INSTALL_OR_UPDATE') && !defined('PG_FUNCTIONS_DIR')) {
    // Same guard the other includes carry: this file expects the constants
    // its callers set up and has nothing to say to a direct request.
    //
    // PG_FUNCTIONS_DIR - functions.php, which requires this file - is in the
    // list because functions.php is not always reached through init.php.
    // router.php loads it on its own to render the "database unavailable"
    // page, and with only the first two constants in the guard that page
    // exited here instead: a blank 200 on the one request whose whole purpose
    // is to say what is wrong.
    exit;
}


/**
 * The directory the configuration file is written to.
 *
 * Computed, never assumed: this file sits at
 * <web root>/<software>/includes/server_config.php, so three dirname() calls
 * land on the root whatever the software folder happens to be called and
 * wherever the installation has been moved to.
 */
function pg_server_config_web_root()
{
    return dirname(dirname(dirname(__FILE__)));
}


/**
 * Which server this is.
 *
 * SERVER_SOFTWARE first, because that is what the installer has always keyed
 * on. It is absent on some CGI setups and on the command line, and there the
 * file already sitting in the web root is the better witness: a web.config was
 * put there by IIS's world, an .htaccess by Apache's. Guessing Apache from
 * nothing would write directives into a server that ignores them and then
 * report the site protected.
 *
 * @return string iis | nginx | apache | unknown
 */
function pg_server_config_detect_server()
{
    $software = isset($_SERVER['SERVER_SOFTWARE']) ? (string) $_SERVER['SERVER_SOFTWARE'] : '';

    if (stristr($software, 'iis')) {
        return 'iis';
    }

    if (stristr($software, 'nginx')) {
        return 'nginx';
    }

    if (stristr($software, 'apache') || stristr($software, 'litespeed')) {
        return 'apache';
    }

    $root = pg_server_config_web_root();

    if (file_exists($root . '/web.config')) {
        return 'iis';
    }

    if (file_exists($root . '/.htaccess')) {
        return 'apache';
    }

    return 'unknown';
}


/**
 * Whether LiteSpeed serves this request, either edition. It reads .htaccess
 * like Apache, so pg_server_config_detect_server() answers 'apache' for it.
 *
 * @return bool
 */
function pg_server_config_litespeed()
{
    return stristr(isset($_SERVER['SERVER_SOFTWARE']) ? (string) $_SERVER['SERVER_SOFTWARE'] : '', 'litespeed') !== false;
}

/**
 * Whether it is OpenLiteSpeed: it reads .htaccess when it is started, not on
 * each request, and follows its rewrite rules alone. LiteSpeed Enterprise
 * names another edition or none.
 *
 * @return bool
 */
function pg_server_config_openlitespeed()
{
    return pg_server_config_litespeed()
        && (stristr(isset($_SERVER['LSWS_EDITION']) ? (string) $_SERVER['LSWS_EDITION'] : '', 'openlitespeed') !== false);
}


/**
 * Which server, and which file belongs to it.
 *
 * @return array server, label, file (absolute path), name (for the screen)
 */
function pg_server_config_target()
{
    $software = isset($_SERVER['SERVER_SOFTWARE']) ? (string) $_SERVER['SERVER_SOFTWARE'] : '';
    $server   = pg_server_config_detect_server();
    $root     = pg_server_config_web_root();

    if ($server === 'iis') {
        return array(
            'server' => 'iis',
            'label'  => 'IIS',
            'file'   => $root . '/web.config',
            'name'   => 'web.config',
        );
    }

    if ($server === 'nginx') {
        // nginx reads neither file. Its rules go in the server block, which is
        // not ours to write, so the sample is all this can offer.
        return array(
            'server' => 'nginx',
            'label'  => 'nginx',
            'file'   => $root . '/nginx.conf.sample',
            'name'   => 'nginx.conf.sample',
        );
    }

    // HTACCESS_FILE_PATH is the documented override for a multitenant layout
    // where one software folder serves several web roots. Honoured only here:
    // on IIS the installer points that same constant at httpd.ini, which is a
    // different product's file and not what any of this writes.
    $htaccess = (defined('HTACCESS_FILE_PATH') && substr(HTACCESS_FILE_PATH, -9) === '.htaccess')
        ? HTACCESS_FILE_PATH
        : $root . '/.htaccess';

    if ($server === 'apache') {
        return array(
            'server' => 'apache',
            'label'  => stristr($software, 'litespeed') ? 'LiteSpeed' : 'Apache',
            'file'   => $htaccess,
            'name'   => '.htaccess',
        );
    }

    return array(
        'server' => 'unknown',
        'label'  => ($software !== '') ? $software : '',
        'file'   => $htaccess,
        'name'   => '.htaccess',
    );
}


/**
 * The URL prefix rules are written against.
 *
 * PATH is "/" at the root and "/shop/" in a sub-directory.
 *
 * The file is written next to the software folder, which is the directory PATH
 * points at — so a PATTERN in it is already relative to PATH and must NOT
 * repeat it. An IIS rewrite match is "the path relative to the location of the
 * web.config", and an Apache RewriteRule pattern is relative to the directory
 * holding the .htaccess; a rule written as `^shop/pinegrap/data/` in
 * /shop/web.config matches nothing at all, and looks right while doing so.
 *
 * An ACTION is the opposite: the rewrite target is resolved against the site
 * root, so that one carries PATH. Same for an nginx `location`, which is an
 * absolute URI. Hence two accessors — the distinction is the whole reason
 * sub-directory installs go wrong.
 */
function pg_server_config_path()
{
    return defined('PATH') ? PATH : '/';
}

/**
 * The name of the software folder, as it is on disk.
 *
 * An installation can be renamed and the rules have to name the folder that is
 * actually there. SOFTWARE_DIRECTORY is derived from the running file's own
 * path and is the authority whenever it is defined -- an operator may also
 * have pinned it in config.php, and the rest of the software follows that.
 * Where it is not defined this file's own location gives the same answer, so
 * the fallback is still measured rather than guessed. A literal name here
 * would produce rules that read correctly and protect nothing.
 */
function pg_server_config_software_dir()
{
    if (defined('SOFTWARE_DIRECTORY') && SOFTWARE_DIRECTORY !== '') {
        return SOFTWARE_DIRECTORY;
    }

    return basename(dirname(dirname(__FILE__)));
}

/**
 * The extensions the leftovers rule refuses, in the order it writes them.
 *
 * The one list: the rule of all three servers is written from it, and the
 * file manager asks it which uploaded files do not open at their own address.
 * The rule looks at the address alone, so it refuses an uploaded file as well
 * as a dump left in the web root.
 *
 * @param string $server 'apache' | 'iis' | 'nginx' | 'unknown', or '' for the server in use
 * @return array lower-case extensions without the dot
 */
function pg_server_config_refused_extensions($server = '')
{
    if ($server === '') {
        $server = pg_server_config_detect_server();
    }

    if ($server === 'iis') {
        return array('sql', 'bak', 'log', 'env');
    }

    return array('sql', 'bak', 'log', 'env', 'ini', 'swp', 'dist', 'orig', 'rej');
}

/**
 * Whether the leftovers rule refuses an extension in capitals too.
 *
 * IIS compares without case. Apache and nginx compare with case ("notes.LOG"
 * reaches the router) unless they run on Windows, whose file names have none.
 *
 * @param string $server  as above
 * @param bool   $windows null for the machine in use
 * @return bool
 */
function pg_server_config_refuses_any_case($server = '', $windows = null)
{
    if ($server === '') {
        $server = pg_server_config_detect_server();
    }

    if ($windows === null) {
        $windows = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN');
    }

    return ($server === 'iis') || $windows;
}

/**
 * The extension for which the web server refuses a name's address before the
 * software is asked, as the name writes it; '' when the address opens.
 *
 * @param string $name    a file's stored name
 * @param string $server  as above
 * @param bool   $windows as above
 * @return string
 */
function pg_server_config_refused_extension($name, $server = '', $windows = null)
{
    $dot = strrpos((string) $name, '.');

    if ($dot === false) {
        return '';
    }

    $extension = (string) substr($name, $dot + 1);
    $asked = pg_server_config_refuses_any_case($server, $windows) ? strtolower($extension) : $extension;

    return in_array($asked, pg_server_config_refused_extensions($server), true) ? $extension : '';
}


/**
 * The scripts that go on working when the browser leaves: each calls
 * pg_ignore_user_abort(), itself or through what it loads. LiteSpeed
 * Enterprise ends PHP when the browser leaves unless a rule names the script.
 *
 * router.php and get_file.php are left out on purpose: they answer every
 * visitor, and LiteSpeed's documentation warns against the rule for a whole
 * site. tests/server_config_long_scripts_test.php compares the list with the
 * calls in the code.
 *
 * @return array names without .php; the installer's folder is added by the rule
 */
function pg_server_config_long_scripts()
{
    return array(
        'api', 'api_settings', 'database_engine', 'edit_contacts', 'edit_currency', 'edit_orders',
        'edit_products', 'edit_subscriptions', 'erp_orders_to_invoice', 'get_share_card', 'import',
        'import_contacts', 'import_key_codes', 'import_payments', 'import_products', 'import_submitted_forms',
        'import_users', 'integration', 'job', 'legacy_to_designer', 'marketplace_products', 'mcp',
        'privacy_erase', 'search_console', 'settings_security', 'update_search_index', 'view_contacts',
        'view_orders', 'view_submitted_forms', 'workspace_recurring_job',
    );
}


/**
 * The blocks, for the server in use.
 *
 * Each block is:
 *   key       stable id — the scan, the repair and the report all key on it
 *   label     short name for a detail row, translated by the caller
 *   why       one sentence: what is exposed without it
 *   level     'required'    the site is unsafe without it
 *             'recommended' worth having, not a hole
 *             'core'        the site does not work without it
 *   detect    regex tested against the file, or '' for "cannot be missing"
 *   snippet   the text to insert
 *   anchor    where it goes, per server (see the insert functions)
 *   only      optional, 'litespeed': a new file always carries the block, but
 *             only a site LiteSpeed serves is told that it is missing
 *
 * @param string $server 'apache' | 'iis' | 'nginx' | 'unknown'
 * @return array
 */
function pg_server_config_blocks($server = '')
{
    if ($server === '') {
        $target = pg_server_config_target();
        $server = $target['server'];
    }

    $path = pg_server_config_path();         // /  or  /shop/  — actions only
    $dir  = pg_server_config_software_dir(); // pinegrap

    if ($server === 'iis') {
        return array(

            array(
                'key'    => 'router',
                'label'  => 'Router rule',
                'why'    => 'Without this rule no page of the site can be reached: every address other than a real file answers 404.',
                'level'  => 'core',
                'detect' => '/<rule\s+name="Pinegrap Rule"/i',
                'anchor' => 'rules-end',
                'snippet' =>
'                <rule name="Pinegrap Rule" stopProcessing="true">
                    <match url=".*" />
                    <conditions>
                        <add input="{REQUEST_FILENAME}" matchType="IsFile" negate="true" />
                        <add input="{REQUEST_FILENAME}" matchType="IsDirectory" negate="true" />
                    </conditions>
                    <action type="Rewrite" url="' . $path . $dir . '/router.php" />
                </rule>',
            ),

            array(
                'key'    => 'api',
                'label'  => 'API address rule',
                'why'    => 'The external API carries the resource in the path (integration.php/products), and the router rule below hands any address that is not a file to the site. IIS normally splits the script off the path itself and the rule does not fire - but the check is a file lookup, and while the folder is being written to it can miss, at which point an API call is answered with the shop\'s 404 page instead of JSON. This rule takes the API address out of that question.',
                'level'  => 'recommended',
                'detect' => '/<rule\s+name="Pinegrap API"/i',
                'anchor' => 'rules-start',
                'snippet' =>
'                <rule name="Pinegrap API" stopProcessing="true">
                    <match url="^(' . $dir . '/)?integration\.php(/.*)?$" ignoreCase="true" />
                    <action type="None" />
                </rule>',
            ),

            array(
                'key'    => 'data',
                'label'  => 'Block data folder',
                'why'    => 'data/ holds config.php with the database password, the database backups and every uploaded file. IIS ignores the "deny from all" in data/.htaccess — that is Apache syntax — so without this rule the folder is readable over HTTP, and an uploaded .php file there would be executed.',
                'level'  => 'required',
                'detect' => '/<rule\s+name="Block direct access to data"/i',
                'anchor' => 'rules-start',
                'snippet' =>
'                <rule name="Block direct access to data" stopProcessing="true">
                    <match url="^(' . $dir . '/)?data/" ignoreCase="true" />
                    <action type="CustomResponse" statusCode="403" statusDescription="Forbidden" />
                </rule>',
            ),

            array(
                'key'    => 'includes',
                'label'  => 'Block includes folder',
                'why'    => 'Nothing under includes/ is fetched by a browser — it is PHP that other PHP requires. Requested directly it runs with none of the constants it expects and dies, which is how library files end up in the error log.',
                'level'  => 'required',
                'detect' => '/<rule\s+name="Block direct access to includes"/i',
                'anchor' => 'rules-start',
                'snippet' =>
'                <rule name="Block direct access to includes" stopProcessing="true">
                    <match url="^(' . $dir . '/)?includes/" ignoreCase="true" />
                    <action type="CustomResponse" statusCode="403" statusDescription="Forbidden" />
                </rule>',
            ),

            array(
                'key'    => 'hidden',
                'label'  => 'Hidden and leftover files',
                'why'    => 'A .git folder or a database dump left in the web root is served like any other file. IIS has no MIME type for .sql so it answers 404, which reads as protection but is not: rename it .txt and it downloads.',
                'level'  => 'required',
                'detect' => '/<hiddenSegments>/i',
                'anchor' => 'request-filtering',
                'snippet' =>
'                <hiddenSegments>
                    <add segment=".git" />
                    <add segment=".svn" />
                    <add segment=".vscode" />
                    <add segment="node_modules" />
                </hiddenSegments>
                <fileExtensions allowUnlisted="true">
' . implode('', array_map(function ($extension) {
                    return '                    <add fileExtension=".' . $extension . '" allowed="false" />' . "\n";
                }, pg_server_config_refused_extensions('iis'))) . '                </fileExtensions>',
            ),

            array(
                'key'    => 'limits',
                'label'  => 'Request limits',
                'why'    => 'IIS refuses a request body over 30 MB by default, so a larger upload fails with a 404.13 the operator cannot read as a size limit.',
                'level'  => 'recommended',
                'detect' => '/<requestLimits\b/i',
                'anchor' => 'request-filtering',
                'snippet' =>
'                <requestLimits maxAllowedContentLength="500000000" maxUrl="40960" maxQueryString="20480" />',
            ),

            array(
                'key'    => 'charset',
                'label'  => 'UTF-8 for static files',
                'why'    => 'IIS serves .css and .js with no charset and the browser guesses. It guesses Latin-1 often enough that a "›" in a stylesheet reaches the screen as "â€º" until the page is reloaded.',
                'level'  => 'recommended',
                'detect' => '/<staticContent>/i',
                'anchor' => 'web-server',
                'snippet' =>
'        <staticContent>
            <remove fileExtension=".css" />
            <mimeMap fileExtension=".css" mimeType="text/css; charset=utf-8" />
            <remove fileExtension=".js" />
            <mimeMap fileExtension=".js" mimeType="application/javascript; charset=utf-8" />
            <remove fileExtension=".json" />
            <mimeMap fileExtension=".json" mimeType="application/json; charset=utf-8" />
            <remove fileExtension=".svg" />
            <mimeMap fileExtension=".svg" mimeType="image/svg+xml; charset=utf-8" />
        </staticContent>',
            ),

            // Inside the <staticContent> of the charset block, like the cache
            // block below. IIS on many servers maps no .webp, so the
            // panel logo's poster and fallback picture answer 404.3. The
            // <remove> comes first because a duplicate mimeMap on a server
            // that already maps it is a 500.
            array(
                'key'    => 'webp',
                'label'  => 'WebP pictures',
                'why'    => 'IIS without a .webp type answers every WebP picture with a 404, the panel logo included.',
                'level'  => 'recommended',
                'detect' => '/<mimeMap\s+fileExtension="\.webp"/i',
                'anchor' => 'static-content',
                'snippet' =>
'            <remove fileExtension=".webp" />
            <mimeMap fileExtension=".webp" mimeType="image/webp" />',
            ),

            // Inside the <staticContent> of the charset block, which comes
            // first so that a repair has written the element by the time this
            // one is placed. A second <staticContent> is a 500.19 for the
            // whole site. The static file handler alone reads it: PHP output,
            // get_file.php included, keeps the headers PHP sends.
            array(
                'key'    => 'cache',
                'label'  => 'Browser caching for static files',
                'why'    => 'Without a lifetime the browser asks again for every stylesheet, script, picture and font on every page, and a slow connection waits for each answer.',
                'level'  => 'recommended',
                'detect' => '/<clientCache\b/i',
                'anchor' => 'static-content',
                'snippet' =>
'            <clientCache cacheControlMode="UseMaxAge" cacheControlMaxAge="7.00:00:00" />',
            ),

            // No Referrer-Policy is added here: PHP sends it on every page
            // (waf_send_security_headers) and the pages that must not leak
            // their address replace it with no-referrer. IIS appends a
            // <customHeaders> value to whatever PHP sent, and a browser takes
            // the last valid policy, so a server copy turned those pages back
            // to strict-origin-when-cross-origin. The <remove> keeps a policy
            // inherited from the server level from doing the same. A static
            // file without the header gets the browser default, which is the
            // same policy.
            array(
                'key'    => 'headers',
                'label'  => 'Security headers',
                'why'    => 'Without X-Content-Type-Options a browser may run an uploaded file as script because of what is inside it rather than what it is served as.',
                'level'  => 'recommended',
                'detect' => '/X-Content-Type-Options/i',
                'anchor' => 'web-server',
                'snippet' =>
'        <httpProtocol>
            <customHeaders>
                <remove name="X-Content-Type-Options" />
                <add name="X-Content-Type-Options" value="nosniff" />
                <remove name="Referrer-Policy" />
                <remove name="X-Powered-By" />
            </customHeaders>
        </httpProtocol>',
            ),

            // Static files only. Dynamic compression holds a PHP answer back
            // until the buffer fills, which stops the installer's streamed
            // progress and server-sent events. <httpCompression> is locked at
            // the server level and is left alone.
            array(
                'key'    => 'compression',
                'label'  => 'Compression for static files',
                'why'    => 'Stylesheets and scripts are sent at full size, several times larger than they need to be, and a slow connection waits for every byte.',
                'level'  => 'recommended',
                'detect' => '/<urlCompression\b/i',
                'anchor' => 'web-server',
                'snippet' =>
'        <urlCompression doStaticCompression="true" doDynamicCompression="false" />',
            ),

            // IIS's defaults are errorMode="DetailedLocalOnly" and
            // existingResponse="Auto". Auto replaces the body of any error
            // answer whose handler did not set the SetStatus flag, and the
            // FastCGI handler PHP runs under never sets it: a visitor from
            // another computer gets IIS's bare "404 - File or directory not
            // found." instead of the site's 404 page, the firewall's 403 and
            // 429 pages, the maintenance and database pages, the panel's
            // error screens and the API's JSON errors. A request IIS counts
            // as local, which is every request that arrives through a reverse
            // proxy or tunnel on the same machine, gets the detailed page
            // instead, with the physical path, the handler and the logon
            // method on it, for everything IIS refuses before PHP runs (a "+"
            // in a path, a hidden segment, a denied extension).
            //
            // PassThrough keeps whatever PHP answered; Custom gives the
            // requests that never reach PHP the server's generic page, never
            // the detailed one. Neither attribute is locked at the server
            // level by default. Any <httpErrors> the operator already has
            // counts as present: a second one is a 500.19 for the whole site.
            array(
                'key'    => 'errors',
                'label'  => 'Software error pages',
                'why'    => 'IIS replaces the error pages PHP sends with its own: a visitor sees a bare server page instead of the site\'s 404 page, an API client gets HTML instead of JSON, and a request IIS counts as local sees the detailed page with the server\'s folder path.',
                'level'  => 'recommended',
                'detect' => '/<httpErrors\b/i',
                'anchor' => 'web-server',
                'snippet' =>
'        <httpErrors errorMode="Custom" existingResponse="PassThrough" />',
            ),
        );
    }

    if ($server === 'nginx') {
        // One block: the sample is written or it is not. nginx does not read a
        // file from the web root, so there is nothing to merge into.
        return array(
            array(
                'key'    => 'sample',
                'label'  => 'nginx sample',
                'why'    => 'nginx reads no configuration file from the web root. The rules have to be pasted into the server block by hand; this file is the copy to paste.',
                'level'  => 'recommended',
                'detect' => '/location/i',
                'anchor' => 'end',
                'snippet' => pg_server_config_default('nginx'),
            ),
        );
    }

    // Apache / LiteSpeed / unknown.
    //
    // Every deny is written twice: Require is 2.4, Order/Deny is 2.2, and a
    // 2.4 server without mod_access_compat answers 500 to the old syntax
    // rather than ignoring it. Both forms are guarded by IfModule so exactly
    // one of them is ever read.
    $deny =
'    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>';

    $long_scripts = 'RewriteRule (^|/)((' . implode('|', pg_server_config_long_scripts()) . ')\\.php(/|$)|install/(index\\.php)?$) - [E=noabort:1,E=noconntimeout:1]';

    return array(

        array(
            'key'    => 'router',
            'label'  => 'Router rule',
            'why'    => 'Without this rule no page of the site can be reached: every address other than a real file answers 404.',
            'level'  => 'core',
            'detect' => '/RewriteRule\s+\.\s+\S*router\.php/i',
            'anchor' => 'end',
            'snippet' =>
'RewriteEngine on

# The following lines redirect all requests to the Pinegrap router,
# except for when an actual file or directory exists for the request.

RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . ' . $dir . '/router.php [L]',
        ),

        array(
            'key'    => 'data',
            'label'  => 'Block data folder',
            'why'    => 'data/ holds config.php with the database password, the database backups and every uploaded file. The folder carries its own .htaccess, but a server configured with AllowOverride None ignores it — this rule is in the file the operator controls.',
            'level'  => 'required',
            'detect' => '/#\s*pg-block-data\b/i',
            'anchor' => 'before-rewrite',
            'snippet' =>
'# pg-block-data
# data/ is read from disk by the software, never over HTTP: it holds
# config.php, the database backups and every uploaded file.
RewriteRule ^(' . $dir . '/)?data/ - [F,L]',
        ),

        array(
            'key'    => 'includes',
            'label'  => 'Block includes folder',
            'why'    => 'Nothing under includes/ is fetched by a browser — it is PHP that other PHP requires. Requested directly it runs with none of the constants it expects and dies.',
            'level'  => 'required',
            'detect' => '/#\s*pg-block-includes\b/i',
            'anchor' => 'before-rewrite',
            'snippet' =>
'# pg-block-includes
# Library and template files, required by other PHP and never fetched directly.
RewriteRule ^(' . $dir . '/)?includes/ - [F,L]',
        ),

        array(
            'key'    => 'hidden',
            'label'  => 'Hidden and leftover files',
            'why'    => 'A .git folder, a .env, a database dump or an editor backup left in the web root is served like any other file, and each of them names or contains a credential.',
            'level'  => 'required',
            'detect' => '/#\s*pg-block-hidden\b/i',
            'anchor' => 'top',
            'snippet' =>
'# pg-block-hidden
# Version control folders, environment files, dumps and editor leftovers.
<FilesMatch "(^\\.|\\.(' . implode('|', pg_server_config_refused_extensions('apache')) . ')$)">
' . $deny . '
</FilesMatch>
RewriteRule (^|/)\\.(git|svn|hg|env)(/|$) - [F,L]',
        ),

        // The <FilesMatch> above once more as a rewrite rule, from the same
        // list: OpenLiteSpeed passes every other line of the file by.
        array(
            'key'    => 'leftovers',
            'label'  => 'Leftover files, for LiteSpeed',
            'why'    => 'OpenLiteSpeed follows the rewrite rules of this file alone and passes the block that refuses leftover files by, so they are served like any other file.',
            'level'  => pg_server_config_openlitespeed() ? 'required' : 'recommended',
            'only'   => 'litespeed',
            'detect' => '/#\s*pg-block-leftovers\b/i',
            'anchor' => 'before-rewrite',
            'snippet' =>
'# pg-block-leftovers
# The files pg-block-hidden refuses, for OpenLiteSpeed, which follows the
# rewrite rules of this file alone.
RewriteRule \\.(' . implode('|', pg_server_config_refused_extensions('apache')) . ')$ - [F,L]
RewriteRule (^|/)\\.(?!well-known$)[^/]+$ - [F,L]',
        ),

        // Detected by the rule itself, so a list that has grown is added to
        // a site that has the older one; two rules do no harm.
        array(
            'key'    => 'long-scripts',
            'label'  => 'Long jobs, for LiteSpeed',
            'why'    => 'LiteSpeed Enterprise ends a script when the browser leaves: an import, a bulk edit, a backup or an update stops in the middle when its window is closed.',
            'level'  => 'recommended',
            'only'   => 'litespeed',
            'detect' => '/' . preg_quote($long_scripts, '/') . '/',
            'anchor' => 'before-rewrite',
            'snippet' =>
'# pg-long-scripts
# Scripts that finish their work after the browser has left. Apache passes
# this block by.
<IfModule LiteSpeed>
' . $long_scripts . '
</IfModule>',
        ),

        // The hidden block's "^\." takes the name .well-known too: when the
        // folder is not on disk, Apache matches <FilesMatch> against the first
        // part of the address that is missing. The section that comes last
        // answers, so this one stands below the hidden block, in a file that
        // already has it as well.
        array(
            'key'    => 'well-known',
            'label'  => 'Addresses under /.well-known/',
            'why'    => 'Without this rule the one that hides dot files also refuses /.well-known/: an AI application cannot sign in to the site, a team device cannot find it and a certificate may not be renewed.',
            'level'  => 'recommended',
            'detect' => '/#\s*pg-well-known\b/i',
            'anchor' => 'before-rewrite',
            'snippet' =>
'# pg-well-known
# Not a hidden file: fixed addresses other software asks for, answered by the
# router or, for a certificate, from the folder.
<Files ".well-known">
    <IfModule mod_authz_core.c>
        Require all granted
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Allow from all
    </IfModule>
</Files>',
        ),

        array(
            'key'    => 'charset',
            'label'  => 'UTF-8 for static files',
            'why'    => 'Apache serves .css and .js with no charset and the browser guesses. It guesses Latin-1 often enough that a "›" in a stylesheet reaches the screen as "â€º" until the page is reloaded.',
            'level'  => 'recommended',
            'detect' => '/AddCharset\s+UTF-8/i',
            'anchor' => 'top',
            'snippet' =>
'AddCharset UTF-8 .css .js .json .svg',
        ),

        // mod_proxy_fcgi and mod_fcgid pass every header on but this one.
        // mod_setenvif rather than CGIPassAuth, which a host that allows only
        // FileInfo in this file answers with a 500, and rather than a rewrite
        // flag, which renames the variable on the way to the router.
        array(
            'key'    => 'authorization',
            'label'  => 'Authorization header',
            'why'    => 'Apache keeps the Authorization header from PHP when PHP runs as FPM or FastCGI: an API call, an AI application or a webhook that sends its key there is answered as one without a key.',
            'level'  => 'recommended',
            'detect' => '/^[ \t]*[^#\s].*HTTP_AUTHORIZATION|^[ \t]*CGIPassAuth\s+On/mi',
            'anchor' => 'top',
            'snippet' =>
'# pg-authorization
<IfModule mod_setenvif.c>
    SetEnvIfNoCase ^Authorization$ "(.+)" HTTP_AUTHORIZATION=$1
</IfModule>',
        ),

        // No Referrer-Policy, for the reason given on the IIS block: PHP
        // sends it, and a server rule would override the no-referrer of the
        // pages that ask for it.
        array(
            'key'    => 'headers',
            'label'  => 'Security headers',
            'why'    => 'Without X-Content-Type-Options a browser may run an uploaded file as script because of what is inside it rather than what it is served as.',
            'level'  => 'recommended',
            'detect' => '/X-Content-Type-Options/i',
            'anchor' => 'top',
            'snippet' =>
'<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always unset X-Powered-By
</IfModule>',
        ),

        // Real files only: a request rewritten to router.php is matched as
        // router.php, so PHP output (pages, the API, get_file.php) is never
        // compressed here. Pages carry CSRF tokens (BREACH), and a compressed
        // stream is held back until the buffer fills.
        array(
            'key'    => 'compression',
            'label'  => 'Compression for static files',
            'why'    => 'Stylesheets and scripts are sent at full size, several times larger than they need to be, and a slow connection waits for every byte.',
            'level'  => 'recommended',
            'detect' => '/#\s*pg-compression\b|AddOutputFilterByType\s+DEFLATE|SetOutputFilter\s+DEFLATE/i',
            'anchor' => 'top',
            'snippet' =>
'# pg-compression
<IfModule mod_deflate.c>
    <FilesMatch "\\.(css|js|json|svg|txt|xml|ttf|otf|eot)$">
        AddOutputFilterByType DEFLATE text/css text/javascript application/javascript application/x-javascript application/json image/svg+xml text/plain text/xml application/xml font/ttf font/otf application/vnd.ms-fontobject
    </FilesMatch>
</IfModule>',
        ),

        // A week, as get_file.php gives: library files such as
        // jquery.min.js carry no ?v= stamp, so a new copy has to reach the
        // browser within days. Scoped to real files, as above, so it never
        // touches the headers PHP sends.
        array(
            'key'    => 'cache',
            'label'  => 'Browser caching for static files',
            'why'    => 'Without a lifetime the browser asks again for every stylesheet, script, picture and font on every page, and a slow connection waits for each answer.',
            'level'  => 'recommended',
            'detect' => '/#\s*pg-static-cache\b|ExpiresActive\s+On/i',
            'anchor' => 'top',
            'snippet' =>
'# pg-static-cache
<IfModule mod_expires.c>
    <FilesMatch "\\.(css|js|svg|png|jpe?g|gif|webp|avif|ico|woff2?|ttf|otf|eot)$">
        ExpiresActive On
        ExpiresByType text/css "access plus 7 days"
        ExpiresByType text/javascript "access plus 7 days"
        ExpiresByType application/javascript "access plus 7 days"
        ExpiresByType application/x-javascript "access plus 7 days"
        ExpiresByType image/svg+xml "access plus 7 days"
        ExpiresByType image/png "access plus 7 days"
        ExpiresByType image/jpeg "access plus 7 days"
        ExpiresByType image/gif "access plus 7 days"
        ExpiresByType image/webp "access plus 7 days"
        ExpiresByType image/avif "access plus 7 days"
        ExpiresByType image/x-icon "access plus 7 days"
        ExpiresByType image/vnd.microsoft.icon "access plus 7 days"
        ExpiresByType font/woff "access plus 7 days"
        ExpiresByType font/woff2 "access plus 7 days"
        ExpiresByType font/ttf "access plus 7 days"
        ExpiresByType font/otf "access plus 7 days"
        ExpiresByType application/font-woff "access plus 7 days"
        ExpiresByType application/font-woff2 "access plus 7 days"
        ExpiresByType application/vnd.ms-fontobject "access plus 7 days"
    </FilesMatch>
</IfModule>',
        ),
    );
}


/**
 * The whole file, for a server that has none.
 *
 * Built from the same blocks the scan looks for, so a fresh install cannot
 * start out already missing something.
 *
 * @param string $server
 * @return string
 */
function pg_server_config_default($server = '')
{
    if ($server === '') {
        $target = pg_server_config_target();
        $server = $target['server'];
    }

    $path = pg_server_config_path();
    $dir  = pg_server_config_software_dir();

    if ($server === 'nginx') {
        return
'# Pinegrap nginx sample. Paste inside your server { } block.
#
# nginx reads no file from the web root, so nothing here is applied until it
# is copied into the server configuration and nginx is reloaded.

# The software reads these folders from disk; they are never fetched over HTTP.
location ~ ^' . $path . '(' . $dir . '/)?(data|' . $dir . '/includes)/ {
    deny all;
    return 403;
}

# Version control folders, environment files, dumps and editor leftovers.
location ~ (^|/)\.(git|svn|hg|env)(/|$) {
    deny all;
    return 403;
}
location ~ \.(' . implode('|', pg_server_config_refused_extensions('nginx')) . ')$ {
    deny all;
    return 403;
}

# Static files: compressed and kept by the browser for a week, as
# get_file.php keeps its own (library files carry no ?v= stamp). PHP output
# is not compressed: pages carry CSRF tokens, and a compressed stream is
# held back until the buffer fills. A missing file still goes to the router,
# which serves uploaded files at root addresses.
location ~* ^' . $path . '.+\.(css|js|svg|png|jpe?g|gif|webp|avif|ico|woff2?|ttf|otf|eot)$ {
    gzip on;
    gzip_vary on;
    gzip_comp_level 5;
    gzip_min_length 1024;
    gzip_types text/css application/javascript text/javascript image/svg+xml font/ttf font/otf application/vnd.ms-fontobject;
    expires 7d;
    try_files $uri ' . $path . $dir . '/router.php$is_args$args;
}

# Everything that is not a real file goes to the router, with its query:
# try_files drops what follows the question mark unless it is named.
location ' . $path . ' {
    try_files $uri $uri/ ' . $path . $dir . '/router.php$is_args$args;
}

# Referrer-Policy comes from the software, which narrows it to no-referrer
# on the pages that must not pass their address on. add_header would be
# appended after it and win.
add_header X-Content-Type-Options "nosniff" always;
# Uploads. nginx refuses a request over 1 MB before PHP sees it, whatever
# post_max_size and upload_max_filesize are in php.ini. Set the larger of the
# two here, unless the server block has the line already:
#
# client_max_body_size 64m;

# PHP. The location that hands .php addresses to PHP-FPM is yours, with your
# own fastcgi_pass, and stands below the rules above. The usual one, for
# addresses that END in .php, is not enough: the API, the sign-in of other
# applications and short links carry more after it
# (integration.php/products, oauth.php/token) or name a file that is not there
# (mcp.php), and they would be answered with a 404. Write it like this:
#
# location ~ \.php(/|$) {
#     fastcgi_split_path_info ^(.+?\.php)(/.*)$;
#     set $pinegrap_path_info $fastcgi_path_info;
#     try_files $fastcgi_script_name ' . $path . $dir . '/router.php$is_args$args;
#
#     include fastcgi_params;
#     fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
#     fastcgi_param PATH_INFO $pinegrap_path_info;
#     fastcgi_param HTTP_PROXY "";
#     fastcgi_pass unix:/run/php/php-fpm.sock;
#     fastcgi_read_timeout 300s;
#     fastcgi_buffers 16 16k;
#     fastcgi_buffer_size 32k;
# }
';
    }

    if ($server === 'iis') {

        $blocks = array();
        foreach (pg_server_config_blocks('iis') as $block) {
            $blocks[$block['key']] = $block['snippet'];
        }

        // Order matters: the two 403 rules and the API address have to be
        // tested before the catch-all router rule, which matches everything
        // and stops.
        return
'<?xml version="1.0" encoding="UTF-8"?>
<configuration>
    <system.webServer>
        <defaultDocument>
            <files>
                <clear />
                <add value="index.php" />
                <add value="index.htm" />
                <add value="index.html" />
            </files>
        </defaultDocument>
' . str_replace('        </staticContent>', $blocks['webp'] . "\n" . $blocks['cache'] . "\n        </staticContent>", $blocks['charset']) . '
' . $blocks['headers'] . '
' . $blocks['compression'] . '
' . $blocks['errors'] . '
        <rewrite>
            <rules>
' . $blocks['data'] . '
' . $blocks['includes'] . '
' . $blocks['api'] . '
' . $blocks['router'] . '
            </rules>
        </rewrite>
        <security>
            <requestFiltering>
' . $blocks['hidden'] . '
' . $blocks['limits'] . '
            </requestFiltering>
        </security>
    </system.webServer>
</configuration>
';
    }

    // Apache and anything unrecognised.
    $blocks = array();
    foreach (pg_server_config_blocks('apache') as $block) {
        $blocks[$block['key']] = $block['snippet'];
    }

    return
'# The following rules are used by Pinegrap.

' . $blocks['charset'] . '

' . $blocks['headers'] . '

' . $blocks['authorization'] . '

' . $blocks['compression'] . '

' . $blocks['cache'] . '

' . $blocks['hidden'] . '

' . $blocks['well-known'] . '

RewriteEngine on

# When the system is accessed from a sub-directory with an Apache alias
# (e.g. http://192.168.0.1/~example/), then you might need to uncomment the line
# below and update it to point to where the system is installed.  The system
# will attempt to automatically set the correct value for the line below during
# installation.  You might need to comment out the line below once you launch
# your site at a permanent URL without a sub-directory (e.g. http://www.example.com).

#RewriteBase /~example/

' . $blocks['data'] . '

' . $blocks['includes'] . '

' . $blocks['leftovers'] . '

' . $blocks['long-scripts'] . '

# The following lines redirect all requests to the Pinegrap router,
# except for when an actual file or directory exists for the request.

RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . ' . $dir . '/router.php [L]
';
}


/**
 * Everything the status row and the repair tile are drawn from, in one string.
 *
 * The dashboard caches its checks for ten minutes while the tile beside them
 * reads the file live; comparing this against the value stored with the cache
 * tells the cache when it is describing a file that no longer exists in that
 * shape. Cheap on purpose — a scan is one read of a few kilobytes.
 */
function pg_server_rules_signature()
{
    $scan = pg_server_config_scan();

    $keys = array();
    foreach ($scan['missing'] as $block) {
        $keys[] = $block['key'];
    }

    return implode('|', array(
        $scan['server'],
        $scan['exists'] ? '1' : '0',
        $scan['valid'] ? '1' : '0',
        $scan['writable'] ? '1' : '0',
        $scan['stale_path'] ? '1' : '0',
        implode(',', $keys),
        pg_server_rules_asked_mark(pg_server_rules_asked()),
    ));
}


/**
 * Where the server's last answer is kept (pg_server_rules_ask() in
 * includes/fn/server_rules_ask.php writes it).
 */
function pg_server_rules_asked_file()
{
    return dirname(dirname(__FILE__)) . '/data/temp/server_rules_asked.json';
}


/**
 * What an answer was given about: the server and the text of its file. An
 * answer about another text says nothing of this one.
 *
 * @return string
 */
function pg_server_rules_asked_about()
{
    $target = pg_server_config_target();

    return md5($target['server'] . '|' . pg_server_config_path() . '|' . pg_server_config_software_dir() . '|' . (string) @file_get_contents($target['file']));
}


/**
 * What the server answered when it was last asked whether its rules run, or
 * null: never asked, or its file has changed since. Reads only; nothing is
 * asked here, as visitors' requests and jobs come by.
 *
 * @return array|null time, state ('run', 'not', 'unknown'), reason, place,
 *                    private, leftovers ('refused', 'served', 'unknown')
 */
function pg_server_rules_asked()
{
    $file = pg_server_rules_asked_file();
    $asked = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;

    if (!is_array($asked) || !isset($asked['about'], $asked['time'], $asked['state'], $asked['reason'], $asked['place'], $asked['private'], $asked['leftovers'])) {
        return null;
    }

    return ($asked['about'] === pg_server_rules_asked_about()) ? $asked : null;
}


/**
 * An answer without its time, as one string: two alike draw the same row.
 *
 * @param array|null $asked pg_server_rules_asked()
 * @return string
 */
function pg_server_rules_asked_mark($asked)
{
    return is_array($asked)
        ? implode(',', array($asked['state'], $asked['reason'], $asked['place'], $asked['private'], $asked['leftovers']))
        : '';
}


/**
 * Point the rules this file writes at the folder the software is actually in.
 *
 * An installation gets renamed or moved and the file in the web root keeps the
 * old folder name. The router rule is the loud half of that -- every address
 * 404s and somebody notices within the hour. The two deny rules are the quiet
 * half: they go on matching a folder that no longer exists while the real
 * <software>/data/ is handed to anyone who asks for it, and nothing on the
 * screen or in the file looks wrong. A file copied from another installation
 * has the same problem from its first day.
 *
 * Only the folder token inside our own rules is touched; the rest of the
 * operator's file is not ours to rewrite. The replacement is escaped because a
 * directory name may legally contain a dollar sign.
 *
 * @return string the contents, unchanged when every rule already names the
 *                current folder
 */
function pg_server_config_retarget($contents, $server)
{
    if ($server === 'nginx') {
        return $contents;
    }

    $dir  = pg_server_config_software_dir();
    $path = pg_server_config_path();

    $dir_replacement  = str_replace(array('\\', '$'), array('\\\\', '\\$'), $dir);
    $path_replacement = str_replace(array('\\', '$'), array('\\\\', '\\$'), $path);

    if ($server === 'iis') {

        // <action type="Rewrite" url="/pinegrap/router.php" />
        $contents = preg_replace(
            '/(<action\s+type="Rewrite"\s+url=")[^"]*router\.php(")/i',
            '${1}' . $path_replacement . $dir_replacement . '/router.php${2}',
            $contents);

        // <match url="^(pinegrap/)?data/" ignoreCase="true" />
        return preg_replace(
            '/(<match\s+url="\^\()[^"\/)]*(\/\)\?(?:data|includes)\/")/i',
            '${1}' . $dir_replacement . '${2}',
            $contents);
    }

    // RewriteRule . pinegrap/router.php [L]
    $contents = preg_replace(
        '/(RewriteRule\s+\.\s+)\S*router\.php/i',
        '${1}' . $dir_replacement . '/router.php',
        $contents);

    // RewriteRule ^(pinegrap/)?data/ - [F,L]
    return preg_replace(
        '/(RewriteRule\s+\^\()[^\/)]*(\/\)\?(?:data|includes)\/)/i',
        '${1}' . $dir_replacement . '${2}',
        $contents);
}


/**
 * What the live file has and what it is missing.
 *
 * Changes nothing (on Windows the web root may be asked with a file made and
 * removed again, see pg_dir_writable()). The router block is scanned like the
 * others but reported separately: a site whose router rule is missing is a
 * site that is not answering, so it is not a finding the operator needs a
 * dashboard to learn.
 *
 * @return array
 */
function pg_server_config_scan($recheck = false)
{
    // One read per request. The status check and the repair tile beside it
    // both ask, and two reads of the same file can only ever disagree.
    static $memo = null;

    if (!$recheck && ($memo !== null)) {
        return $memo;
    }

    $target = pg_server_config_target();

    $result = array(
        'server'    => $target['server'],
        'label'     => $target['label'],
        'name'      => $target['name'],
        'file'      => $target['file'],
        'exists'    => false,
        'writable'  => false,
        'readable'  => false,
        'valid'     => true,     // XML parses (IIS only; always true elsewhere)
        'missing'   => array(),  // blocks not found
        'present'   => array(),  // keys found
        'stale_path' => false,   // a router rule pointing somewhere else
    );

    $blocks = pg_server_config_blocks($target['server']);

    if (!file_exists($target['file'])) {
        // Nothing there: everything is missing, and the repair writes the
        // whole default rather than merging into a file that is not there.
        $result['missing'] = $blocks;
        // pg_dir_writable(), not is_writable(): Windows folders (see there)
        $result['writable'] = pg_dir_writable(dirname($target['file']));
        $memo = $result;
        return $result;
    }

    $result['exists'] = true;
    $result['writable'] = is_writable($target['file']);

    $contents = @file_get_contents($target['file']);

    if ($contents === false) {
        $memo = $result;
        return $result;
    }

    $result['readable'] = true;

    // A web.config that does not parse cannot be merged into safely, and IIS
    // is answering 500.19 to every request anyway. Say so rather than
    // appending to a broken file.
    if ($target['server'] === 'iis' && trim($contents) !== '') {
        $previous = libxml_use_internal_errors(true);
        $result['valid'] = (simplexml_load_string($contents) !== false);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }

    foreach ($blocks as $block) {
        if ($block['detect'] !== '' && preg_match($block['detect'], $contents)) {
            $result['present'][] = $block['key'];
        } elseif (!isset($block['only']) || pg_server_config_litespeed()) {
            $result['missing'][] = $block;
        }
    }

    // A rule naming a folder that is not the one the software is in is worse
    // than a missing rule: the file looks configured. The router rule makes
    // the site 404 and gets noticed; the deny rules just stop protecting
    // anything. The test is the repair itself — if retargeting would change a
    // byte, a rule is pointing somewhere else — so the two can never drift
    // apart into "reported but not fixable".
    $result['stale_path'] = (pg_server_config_retarget($contents, $target['server']) !== $contents);

    $memo = $result;

    return $result;
}


/**
 * Insert the missing blocks into the file the site already has.
 *
 * Additive only. Nothing the operator wrote is rewritten or reordered — a
 * block is either absent, in which case it is inserted at its anchor, or
 * present, in which case it is left exactly as it is even if it does not look
 * like ours. The one exception is the router path, and only when the caller
 * asks: a rule pointing at a folder that no longer exists is not a preference.
 *
 * The file is copied to data/temp before it is touched, and an IIS file is
 * re-parsed after the merge and discarded if the result is not valid XML.
 *
 * @param bool $fix_path also correct a router rule pointing at the wrong folder
 * @return array status, message, applied (keys), backup (path or '')
 */
function pg_server_config_repair($fix_path = true)
{
    // Fresh, not the request memo: this one is about to write.
    $scan   = pg_server_config_scan(true);
    $target = pg_server_config_target();

    $out = array(
        'status'  => 'error',
        'message' => '',
        'applied' => array(),
        'backup'  => '',
    );

    if ($scan['server'] === 'nginx') {
        // The sample can be written; the server block cannot. Writing the file
        // and reporting success would claim a protection that is not applied
        // until somebody pastes it in.
        $sample = pg_server_config_default('nginx');
        if (!pg_file_write_in_place($target['file'], $sample)) {
            $out['message'] = lang('The file could not be written. Check the permissions of the web root.');
            return $out;
        }
        $out['status'] = 'success';
        $out['applied'] = array('sample');
        $out['message'] = lang('The nginx sample was written. Paste it into your server block and reload nginx — nothing is applied until you do.');
        return $out;
    }

    if (!$scan['valid']) {
        $out['message'] = lang('The file is not valid XML, so nothing was changed. Repair it by hand first.');
        return $out;
    }

    $exists = $scan['exists'];

    if (!$exists && !$scan['writable']) {
        $out['message'] = lang('The file could not be written. Check the permissions of the web root.');
        return $out;
    }

    if ($exists && !$scan['writable']) {
        $out['message'] = lang('The file could not be written. Check the permissions of the web root.');
        return $out;
    }

    // ── Nothing there: write the default whole ──────────────────────────
    if (!$exists) {
        if (!pg_file_write_in_place($target['file'], pg_server_config_default($scan['server']))) {
            $out['message'] = lang('The file could not be written. Check the permissions of the web root.');
            return $out;
        }
        foreach ($scan['missing'] as $block) {
            $out['applied'][] = $block['key'];
        }
        $out['status'] = 'success';
        $out['message'] = lang(array(
            'string' => '{var:1} was created.',
            'vars'   => $target['name'],
        ));
        return $out;
    }

    $original = @file_get_contents($target['file']);

    if ($original === false) {
        $out['message'] = lang('The file could not be read.');
        return $out;
    }

    if (!$scan['missing'] && !($fix_path && $scan['stale_path'])) {
        $out['status'] = 'success';
        $out['message'] = lang('Nothing was missing.');
        return $out;
    }

    $contents = $original;
    $skipped  = array();

    foreach ($scan['missing'] as $block) {
        $merged = ($scan['server'] === 'iis')
            ? pg_server_config_insert_iis($contents, $block)
            : pg_server_config_insert_apache($contents, $block);

        // A block whose anchor is not in the file is skipped rather than
        // appended somewhere it does not belong — an <hiddenSegments> outside
        // <requestFiltering> is a 500 for every request on the site.
        if ($merged === null) {
            $skipped[] = $block['key'];
            continue;
        }

        $contents = $merged;
        $out['applied'][] = $block['key'];
    }

    if ($fix_path && $scan['stale_path']) {
        $contents = pg_server_config_retarget($contents, $scan['server']);
        $out['applied'][] = 'software_folder';
    }

    if ($contents === $original) {

        // Everything that was missing had nowhere to go: the file does not
        // carry the section those rules live in — an IIS file with no
        // <rewrite><rules>, say. Reporting "nothing was missing" here would be
        // a claim the operator can only disprove by pressing the button again
        // and watching the same number of rules stay missing.
        if ($skipped) {
            $out['message'] = lang(array(
                'string' => '{var:1} does not have the section these rules belong in, so nothing was changed. They have to be added by hand.',
                'vars'   => $target['name'],
            ));
            return $out;
        }

        $out['status'] = 'success';
        $out['message'] = lang('Nothing was missing.');
        return $out;
    }

    // The merged file has to parse before it replaces one that does. A
    // web.config IIS cannot read takes the whole site down with 500.19, and
    // the operator pressed a button described as making things safer.
    if ($scan['server'] === 'iis') {
        $previous = libxml_use_internal_errors(true);
        $ok = (simplexml_load_string($contents) !== false);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$ok) {
            $out['message'] = lang('The result would not have been valid XML, so nothing was changed.');
            return $out;
        }
    }

    $out['backup'] = pg_server_config_backup($target['file'], $original);

    if (!pg_file_write_in_place($target['file'], $contents)) {
        $out['message'] = lang('The file could not be written. Check the permissions of the web root.');
        return $out;
    }

    $out['status'] = 'success';
    $out['message'] = lang(array(
        'string' => '{var:1} rule(s) were added to {var:2}.',
        'vars'   => array(pg_format_number(count($out['applied']), 0), $target['name']),
        'suffix' => (count($out['applied']) == 1) ? '' : 's',
    ));

    // Some went in and some did not. The count that stays behind in the status
    // check has to be accounted for here, or the operator reads the difference
    // as the button half working.
    if ($skipped) {
        $out['message'] .= ' ' . lang(array(
            'string' => '{var:1} rule(s) had no place in the file and were left out.',
            'vars'   => pg_format_number(count($skipped), 0),
        ));
    }

    return $out;
}


/**
 * Keep the file as it was, under data/ where it is not served.
 *
 * A copy beside the original would be served by the very server whose rules
 * are being changed: web.config.bak has no MIME mapping on IIS but .htaccess
 * .bak is plain text on Apache, and the point of the backup is that it is
 * readable. data/temp is behind the rule this file writes.
 *
 * @return string path written, or '' when it could not be
 */
function pg_server_config_backup($file, $contents)
{
    $folder = dirname(dirname(__FILE__)) . '/data/temp/server_config';

    if (!is_dir($folder) && !@mkdir($folder, 0755, true)) {
        return '';
    }

    $name = basename($file);
    if ($name === '' || $name === '.' || $name === '..') {
        $name = 'server_config';
    }

    $backup = $folder . '/' . $name . '.' . date('Ymd-His') . '.bak';

    if (!pg_file_write_in_place($backup, $contents)) {
        return '';
    }

    return $backup;
}


/**
 * Split a file at the offset of a tag that sits on a line of its own.
 *
 * Everything up to that offset ends with the tag's own indentation, so a
 * snippet appended straight onto it starts out indented twice — a tab from the
 * file plus the eight spaces the snippet carries. Handing the indentation back
 * separately lets the caller open a line for the snippet and then give the tag
 * the indentation it came with.
 *
 * A tag sharing its line with something else has no indentation to reuse; the
 * line is left as it is and the snippet starts on the next one.
 *
 * @return array head (no trailing indentation), indentation, tail
 */
function pg_server_config_split_indent($contents, $at)
{
    $head   = substr($contents, 0, $at);
    $body   = rtrim($head, " \t");
    $indent = substr($head, strlen($body));

    if (($body !== '') && (substr($body, -1) !== "\n")) {
        $body   = $head . "\n";
        $indent = '';
    }

    return array($body, $indent, substr($contents, $at));
}


/**
 * Insert one block into a web.config.
 *
 * String surgery rather than DOM, deliberately: the file is the operator's and
 * carries their comments and their formatting, and DOMDocument::saveXML()
 * would hand it back reindented from top to bottom with every comment moved.
 * A one-line diff is reviewable; a whole-file rewrite is not.
 *
 * Returns null when the anchor is absent — the caller skips the block rather
 * than putting an element where it is not allowed.
 */
function pg_server_config_insert_iis($contents, $block)
{
    $snippet = $block['snippet'];

    switch ($block['anchor']) {

        case 'rules-start':
            // Straight after <rules>, because a 403 rule that runs after the
            // catch-all router rule never runs at all.
            if (!preg_match('/<rules\s*>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                return null;
            }
            $at = $found[0][1] + strlen($found[0][0]);
            // <clear /> belongs to <rules> and has to stay first: it wipes the
            // inherited rule set, so a rule written above it is thrown away.
            if (preg_match('/^\s*<clear\s*\/>/i', substr($contents, $at), $clear)) {
                $at += strlen($clear[0]);
            }
            return substr($contents, 0, $at) . "\n" . $snippet . substr($contents, $at);

        case 'rules-end':
            if (!preg_match('/<\/rules\s*>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                return null;
            }
            list($head, $indent, $tail) = pg_server_config_split_indent($contents, $found[0][1]);
            return $head . $snippet . "\n" . $indent . $tail;

        case 'request-filtering':
            // The section may not exist at all, in which case it is created
            // inside <security>, and <security> inside <system.webServer>.
            if (preg_match('/<requestFiltering\s*>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                $at = $found[0][1] + strlen($found[0][0]);
                return substr($contents, 0, $at) . "\n" . $snippet . substr($contents, $at);
            }
            // A self-closing <requestFiltering /> has to be opened up first.
            if (preg_match('/<requestFiltering\s*\/>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                return substr($contents, 0, $found[0][1])
                     . "<requestFiltering>\n" . $snippet . "\n            </requestFiltering>"
                     . substr($contents, $found[0][1] + strlen($found[0][0]));
            }
            if (preg_match('/<security\s*>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                $at = $found[0][1] + strlen($found[0][0]);
                return substr($contents, 0, $at)
                     . "\n            <requestFiltering>\n" . $snippet . "\n            </requestFiltering>"
                     . substr($contents, $at);
            }
            if (!preg_match('/<\/system\.webServer\s*>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                return null;
            }
            list($head, $indent, $tail) = pg_server_config_split_indent($contents, $found[0][1]);
            return $head
                 . "        <security>\n            <requestFiltering>\n" . $snippet
                 . "\n            </requestFiltering>\n        </security>\n" . $indent . $tail;

        case 'static-content':
            // Into the <staticContent> the file already has, before its
            // closing tag: a second element is a 500.19 for the whole site.
            if (preg_match('/<\/staticContent\s*>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                list($head, $indent, $tail) = pg_server_config_split_indent($contents, $found[0][1]);
                return $head . $snippet . "\n" . $indent . $tail;
            }
            // A self-closing <staticContent /> is opened up.
            if (preg_match('/<staticContent\b([^>]*?)\s*\/>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                return substr($contents, 0, $found[0][1])
                     . '<staticContent' . $found[1][0] . ">\n" . $snippet . "\n        </staticContent>"
                     . substr($contents, $found[0][1] + strlen($found[0][0]));
            }
            if (!preg_match('/<\/system\.webServer\s*>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                return null;
            }
            list($head, $indent, $tail) = pg_server_config_split_indent($contents, $found[0][1]);
            return $head . "        <staticContent>\n" . $snippet . "\n        </staticContent>\n" . $indent . $tail;

        case 'web-server':
        default:
            if (!preg_match('/<\/system\.webServer\s*>/i', $contents, $found, PREG_OFFSET_CAPTURE)) {
                return null;
            }
            list($head, $indent, $tail) = pg_server_config_split_indent($contents, $found[0][1]);
            return $head . $snippet . "\n" . $indent . $tail;
    }
}


/**
 * Insert one block into an .htaccess.
 *
 * Order is the whole question here. mod_rewrite runs its rules in file order
 * and the router rule ends with [L], so a deny written after it is never
 * reached: the request has already been handed to router.php. Anything that
 * denies goes above the first RewriteCond of the router block.
 */
function pg_server_config_insert_apache($contents, $block)
{
    $snippet = $block['snippet'];

    switch ($block['anchor']) {

        case 'before-rewrite':
            // Above the router's conditions, and below RewriteEngine on --
            // a RewriteRule before RewriteEngine on is simply not applied.
            if (preg_match('/^[ \t]*RewriteCond\s+%\{REQUEST_FILENAME\}\s+!-f/mi', $contents, $found, PREG_OFFSET_CAPTURE)) {
                $at = $found[0][1];
                return substr($contents, 0, $at) . $snippet . "\n\n" . substr($contents, $at);
            }
            if (preg_match('/^[ \t]*RewriteEngine\s+on[ \t]*$/mi', $contents, $found, PREG_OFFSET_CAPTURE)) {
                $at = $found[0][1] + strlen($found[0][0]);
                return substr($contents, 0, $at) . "\n\n" . $snippet . substr($contents, $at);
            }
            // No rewrite section at all: the block brings its own engine line.
            return rtrim($contents) . "\n\nRewriteEngine on\n\n" . $snippet . "\n";

        case 'top':
            // Directives that are not rewrite rules; they are order-free, and
            // the top is where a reader looks for them.
            return $snippet . "\n\n" . ltrim($contents, "\r\n");

        case 'end':
        default:
            return rtrim($contents) . "\n\n" . $snippet . "\n";
    }
}
