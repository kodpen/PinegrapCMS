<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the web server itself whether the rules of the web root run.
 *
 * includes/server_config.php reads the text of the file; whether the server
 * follows it is another matter: OpenLiteSpeed reads .htaccess when it is
 * started, Apache may be told to pass it by, nginx reads what somebody
 * pasted. So the site asks its own stored address for two harmless files the
 * rules refuse, one under data/ and one of a leftover's kind in the web root,
 * and beside them for a file of the software anybody may have. A 403 counts
 * only when that last one came: a firewall, a password or a bot check in
 * front of the site refuses all three alike.
 *
 * Asked when an administrator opens System Status, by its Fix and on the
 * installer's last screen; never on other pages, in a job or for a visitor.
 * The files are plain text, so no second PHP worker is needed. They are made
 * for the question and removed after it, also when it is cut off. No cookie
 * and no credentials are sent, no redirect to another host is followed, and
 * the question ends after PG_SERVER_RULES_ASK_SECONDS.
 *
 * The answer is kept in data/temp and read by pg_server_rules_asked().
 * Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Seconds the whole question may take. */
define('PG_SERVER_RULES_ASK_SECONDS', 3);

/** What the two files hold: the answer is theirs when it says this. */
define('PG_SERVER_RULES_ASK_TEXT', "Pinegrap: this file asks whether the web server's rules run. It may be deleted.\n");

/**
 * The three files of the question, each with its path on disk and its
 * address after the site's own. The name in the web root is one no site
 * file has; a file already there with other words is left alone.
 *
 * @return array private, leftovers, open => array(path, address)
 */
function pg_server_rules_ask_files()
{
    $target = pg_server_config_target();
    $extensions = pg_server_config_refused_extensions($target['server']);
    $software = pg_server_config_path() . rawurlencode(pg_server_config_software_dir()) . '/';
    $name = 'pinegrap-server-rules-question.';

    return array(
        'private'   => array(PG_FUNCTIONS_DIR . '/data/temp/' . $name . 'txt', $software . 'data/temp/' . $name . 'txt'),
        'leftovers' => array(dirname($target['file']) . '/' . $name . $extensions[0], pg_server_config_path() . $name . $extensions[0]),
        'open'      => array(PG_FUNCTIONS_DIR . '/assets/lib/bootstrap-6/license.txt', $software . 'assets/lib/bootstrap-6/license.txt'),
    );
}

/**
 * Write one of the files. One left by a question that was killed is used
 * again; a file with other words is somebody's and is neither asked for nor
 * removed.
 *
 * @param string $path
 * @return bool
 */
function pg_server_rules_ask_make($path)
{
    if (!is_dir(dirname($path))) {
        @mkdir(dirname($path), 0755, true);
    }

    if (is_file($path)) {
        return (string) @file_get_contents($path) === PG_SERVER_RULES_ASK_TEXT;
    }

    $handle = @fopen($path, 'xb');

    if ($handle === false) {
        return false;
    }

    $written = (@fwrite($handle, PG_SERVER_RULES_ASK_TEXT) === strlen(PG_SERVER_RULES_ASK_TEXT));
    fclose($handle);

    if (!$written) {
        @unlink($path);
    }

    return $written;
}

/**
 * Remove the files that are ours by their words.
 *
 * @param string[] $paths
 */
function pg_server_rules_ask_clear(array $paths)
{
    foreach ($paths as $path) {
        if (is_file($path) && ((string) @file_get_contents($path) === PG_SERVER_RULES_ASK_TEXT)) {
            @unlink($path);
        }
    }
}

/**
 * Where a redirect of the open file leads, when it is the same file on the
 * same host by https: the scheme and host to ask instead. Any other target
 * answers ''. Pure.
 *
 * @param string $base     scheme and host asked, "http://example.com"
 * @param string $address  the path asked
 * @param string $location the Location header
 * @return string
 */
function pg_server_rules_ask_https($base, $address, $location)
{
    $from = parse_url($base);
    $to = parse_url(trim($location));

    if (!is_array($from) || !is_array($to) || !isset($from['scheme'], $from['host'], $to['scheme'], $to['host'])) {
        return '';
    }

    if ((strtolower($from['scheme']) !== 'http') || (strtolower($to['scheme']) !== 'https') || (strcasecmp($from['host'], $to['host']) !== 0)) {
        return '';
    }

    if (!isset($to['path']) || ($to['path'] !== $address) || (isset($to['port']) && ((int) $to['port'] !== 443))) {
        return '';
    }

    return 'https://' . $to['host'];
}

/**
 * The Location header of an answer, '' for none. Pure.
 *
 * @param array $answer pg_curl_run_many()'s, with headers
 * @return string
 */
function pg_server_rules_ask_location(array $answer)
{
    $headers = isset($answer['headers']) ? (string) $answer['headers'] : '';

    return preg_match('/^location[ \t]*:[ \t]*(\S+)/im', $headers, $found) ? $found[1] : '';
}

/**
 * What the answers say. Pure.
 *
 * @param array  $answers open, and private and leftovers where their file
 *                        could be made: pg_curl_run_many()'s answers
 * @param string $server  apache, iis, nginx or unknown
 * @param string $open    the words of the open file on disk
 * @return array state, reason, place, private, leftovers (pg_server_rules_asked())
 */
function pg_server_rules_ask_read(array $answers, $server, $open)
{
    $result = array('state' => 'unknown', 'reason' => '', 'place' => '', 'private' => 'unknown', 'leftovers' => 'unknown');

    $first = isset($answers['open']) ? $answers['open'] : array();
    $errno = isset($first['errno']) ? (int) $first['errno'] : 0;
    $status = isset($first['status']) ? (int) $first['status'] : 0;

    if ($status === 0) {
        $result['reason'] = in_array($errno, array(35, 51, 53, 58, 60, 77, 83), true) ? 'certificate' : 'silent';

        return $result;
    }

    if (($status >= 300) && ($status < 400)) {
        $place = parse_url(pg_server_rules_ask_location($first));
        $result['reason'] = 'redirect';
        $result['place'] = (is_array($place) && isset($place['host'])) ? (isset($place['scheme']) ? $place['scheme'] . '://' : '') . $place['host'] : '';

        return $result;
    }

    if (($status === 401) || ($status === 407)) {
        $result['reason'] = 'password';

        return $result;
    }

    // Another number, or a page in the file's place: a CDN, a bot check, a
    // firewall, another site at this address.
    if (($status !== 200) || (trim((string) $first['body']) !== trim($open)) || (trim($open) === '')) {
        $result['reason'] = 'other';
        $result['place'] = (string) $status;

        return $result;
    }

    foreach (array('private', 'leftovers') as $key) {
        if (!isset($answers[$key])) {
            $result['reason'] = 'unwritable';
            continue;
        }

        $status = (int) $answers[$key]['status'];

        if ($status === 403) {
            $result[$key] = 'refused';
        } elseif (($status === 200) && (trim((string) $answers[$key]['body']) === trim(PG_SERVER_RULES_ASK_TEXT))) {
            $result[$key] = 'served';
        } elseif (($server === 'iis') && ($key === 'leftovers') && ($status === 404) && ($result['private'] === 'refused')) {
            // IIS refuses an extension and a folder's name with a 404 of its own (404.7).
            $result[$key] = 'refused';
        } elseif ($result['reason'] === '') {
            $result['reason'] = ($status === 0) ? 'silent' : 'other';
            $result['place'] = ($status === 0) ? '' : (string) $status;
        }
    }

    // One file that came is enough to know that the rules do not run.
    if (($result['private'] === 'served') || ($result['leftovers'] === 'served')) {
        $result['state'] = 'not';
    } elseif (($result['private'] === 'refused') && ($result['leftovers'] === 'refused')) {
        $result['state'] = 'run';
    }

    if ($result['state'] !== 'unknown') {
        $result['reason'] = '';
        $result['place'] = '';
    }

    return $result;
}

/**
 * Ask, and keep the answer.
 *
 * @param string $base the site's stored scheme and host; '' for the
 *                     constants of a running site
 * @return array pg_server_rules_asked()
 */
function pg_server_rules_ask($base = '')
{
    if (($base === '') && defined('URL_SCHEME') && defined('HOSTNAME_SETTING') && (trim((string) HOSTNAME_SETTING) !== '')) {
        $base = URL_SCHEME . trim((string) HOSTNAME_SETTING);
    }

    $result = array('state' => 'unknown', 'reason' => '', 'place' => '', 'private' => 'unknown', 'leftovers' => 'unknown');
    $folder = dirname(pg_server_rules_asked_file());

    if (!is_dir($folder)) {
        @mkdir($folder, 0755, true);
    }

    // One question at a time: the one that ends first removes the files.
    $lock = @fopen($folder . '/server_rules_asked.lock', 'cb');

    if (is_resource($lock) && !flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        $asked = pg_server_rules_asked();

        return is_array($asked) ? $asked : array('reason' => 'busy', 'time' => time()) + $result;
    }

    if (!function_exists('curl_init') || !function_exists('pg_curl_run_many')) {
        $result['reason'] = 'curl';
    } elseif (!preg_match('#^https?://[^/\s]+$#i', $base)) {
        $result['reason'] = 'address';
    } else {
        $files = pg_server_rules_ask_files();
        $made = array($files['private'][0], $files['leftovers'][0]);

        // The browser may leave, and the host may end the request: the files
        // go all the same.
        pg_ignore_user_abort(true);
        register_shutdown_function('pg_server_rules_ask_clear', $made);

        $asks = array('open' => $files['open'][1]);

        foreach (array('private', 'leftovers') as $key) {
            if (pg_server_rules_ask_make($files[$key][0])) {
                $asks[$key] = $files[$key][1];
            }
        }

        $until = microtime(true) + PG_SERVER_RULES_ASK_SECONDS;
        $answers = pg_server_rules_ask_send($base, $asks, PG_SERVER_RULES_ASK_SECONDS);
        $https = pg_server_rules_ask_https($base, $asks['open'], pg_server_rules_ask_location($answers['open']));
        $left = (int) floor($until - microtime(true));

        if (($https !== '') && ($left >= 1)) {
            $answers = pg_server_rules_ask_send($https, $asks, $left);
        }

        $target = pg_server_config_target();
        $result = pg_server_rules_ask_read($answers, $target['server'], (string) @file_get_contents($files['open'][0]));

        pg_server_rules_ask_clear($made);
    }

    $result = array('about' => pg_server_rules_asked_about(), 'time' => time()) + $result;
    @file_put_contents(pg_server_rules_asked_file(), json_encode($result), LOCK_EX);

    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    return $result;
}

/**
 * The requests of one question, side by side.
 *
 * @param string $base
 * @param array  $asks    key => address after the host
 * @param int    $seconds
 * @return array key => pg_curl_run_many()'s answer
 */
function pg_server_rules_ask_send($base, array $asks, $seconds)
{
    $calls = array();

    foreach ($asks as $key => $address) {
        // A new query each time, so no cache in between answers for the server.
        $calls[$key] = array('GET', $base . $address . '?asked=' . time(), array(
            'timeout'          => $seconds,
            'connect_timeout'  => $seconds,
            'follow'           => 0,
            'max_size'         => 65536,
            'response_headers' => true,
            'forbid_reuse'     => true,
            'allow_http'       => (stripos($base, 'http://') === 0),
        ));
    }

    return pg_curl_run_many($calls);
}

/**
 * Whether System Status asks again when an administrator opens it: an answer
 * is good for ten minutes, as the checks are, but "they do not run" is asked
 * at every opening, as the server may have been restarted since. Pure.
 *
 * @param array|null $asked pg_server_rules_asked()
 * @param int        $now
 * @return bool
 */
function pg_server_rules_ask_due($asked, $now)
{
    if (!is_array($asked)) {
        return true;
    }

    return ((int) $now - (int) $asked['time']) >= (($asked['state'] === 'not') ? 10 : 600);
}

/**
 * What to do when the rules do not run, for the server in use.
 *
 * @param string $server apache, iis, nginx or unknown
 * @return string
 */
function pg_server_rules_ask_remedy($server)
{
    if (pg_server_config_openlitespeed()) {
        return lang('OpenLiteSpeed reads the rules only when it is started: restart it. If they still do not run, switch on "Auto Load from .htaccess" in the Rewrite settings of its virtual host and restart it again.');
    }

    if ($server === 'nginx') {
        return lang('Paste the sample file into the server block of the site and reload nginx.');
    }

    if ($server === 'iis') {
        return lang('Check that the URL Rewrite module is installed on IIS and that this site reads its web.config.');
    }

    return lang('Check that the server reads .htaccess for this folder (on Apache: AllowOverride All and mod_rewrite), or ask your hosting company.');
}

/**
 * Why the server could not be asked, and how to look by hand.
 *
 * @param array  $asked pg_server_rules_asked()
 * @param string $base  the site's scheme and host
 * @return string
 */
function pg_server_rules_ask_unknown($asked, $base)
{
    $files = pg_server_rules_ask_files();

    switch ($asked['reason']) {
        case 'silent':
            $why = lang(array('string' => 'The site could not reach its own address, {var:1}, within {var:2} seconds. Many servers do not allow it.', 'vars' => array($base, PG_SERVER_RULES_ASK_SECONDS)));
            break;
        case 'certificate':
            $why = lang('The certificate of the site\'s own address could not be verified.');
            break;
        case 'password':
            $why = lang('The site is behind a password of the web server.');
            break;
        case 'redirect':
            $why = lang(array('string' => 'The site\'s stored address, {var:1}, leads to another one: {var:2}. The address is set in Site Settings › General.', 'vars' => array($base, ($asked['place'] !== '') ? $asked['place'] : '?')));
            break;
        case 'other':
            $why = lang(array('string' => 'Something else answered at the site\'s own address (HTTP {var:1}): a firewall, a bot check or another site.', 'vars' => $asked['place']));
            break;
        case 'unwritable':
            $why = lang('The file to ask for could not be written: the web root or data/temp is not writable.');
            break;
        case 'address':
            $why = lang('The site has no address of its own in Site Settings › General.');
            break;
        case 'curl':
            $why = lang('The PHP extension cURL is missing.');
            break;
        default:
            $why = lang('Another window is asking at this moment.');
    }

    return lang('Whether the server follows the rules could not be asked.') . ' ' . $why . ' '
        . lang(array('string' => 'To look by hand, open {var:1} in a browser: "Forbidden" (403) means that they run, any other page that they do not.', 'vars' => $base . $files['private'][1]));
}

/**
 * The sentence of an answer: that the rules run, that they do not and what
 * to do, or why it is not known.
 *
 * @param array  $asked pg_server_rules_asked()
 * @param string $base  the site's scheme and host; '' for the constants
 * @return string
 */
function pg_server_rules_ask_text($asked, $base = '')
{
    if ($asked['state'] === 'run') {
        return lang('The server follows the rules: it was asked and refused the files they block.');
    }

    if ($asked['state'] === 'not') {
        $target = pg_server_config_target();

        return lang('The rules do not run: the server was asked and handed out a file they block.') . ' ' . pg_server_rules_ask_remedy($target['server']);
    }

    if (($base === '') && defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) {
        $base = URL_SCHEME . HOSTNAME_SETTING;
    }

    return pg_server_rules_ask_unknown($asked, $base);
}

/**
 * The two files asked for, as rows of the check's panel.
 *
 * @param array|null $asked pg_server_rules_asked()
 * @return array[] label, state, word, when
 */
function pg_server_rules_ask_rows($asked)
{
    if (!is_array($asked)) {
        return array();
    }

    $rows = array();
    $labels = array('private' => lang('Private folders of the software'), 'leftovers' => lang('Leftover files in the web root'));
    $words = array('refused' => array('ok', lang('Refused')), 'served' => array('fail', lang('Handed out')), 'unknown' => array('info', lang('Not known')));

    foreach ($labels as $key => $label) {
        // The word is in 'when': the Maintenance scan keeps that alone.
        $said = isset($words[$asked[$key]]) ? $words[$asked[$key]] : $words['unknown'];
        $rows[] = array('label' => $label, 'state' => $said[0], 'word' => '', 'when' => $said[1]);
    }

    return $rows;
}

/**
 * The Web Server Rules row of System Status: what the file holds and what
 * the server answered. Green asks for both; without an answer the row is
 * grey, neither good nor bad.
 *
 * @param array      $scan  pg_server_config_scan()
 * @param array|null $asked pg_server_rules_asked()
 * @return array icon, color, message, value, detail
 */
function pg_server_rules_row(array $scan, $asked)
{
    $missing = array();
    $required = 0;

    foreach ($scan['missing'] as $block) {
        $missing[] = array(
            'label' => lang($block['label']),
            'state' => ($block['level'] === 'recommended') ? 'info' : 'fail',
            'when'  => lang('Missing'),
        );
        $required += ($block['level'] === 'recommended') ? 0 : 1;
    }

    // A rule that names a folder the software is not in. The router rule makes
    // that obvious -- the site 404s -- but the two deny rules fail silently and
    // this is the only place that says so.
    if ($scan['stale_path']) {
        $missing[] = array(
            'label' => lang(array(
                'string' => 'Rules name another folder, not {var:1}',
                'vars'   => pg_server_config_software_dir(),
            )),
            'state' => 'fail',
            'when'  => lang('Wrong folder'),
        );
    }

    $nginx = ($scan['server'] === 'nginx');
    $state = is_array($asked) ? $asked['state'] : '';
    $said = is_array($asked) ? ' ' . pg_server_rules_ask_text($asked) : '';
    $rows = pg_server_rules_ask_rows($asked);
    $count = lang(array('string' => '{var:1} missing', 'vars' => pg_format_number(count($missing), 0)));

    if (!$nginx && !$scan['exists']) {
        return array('icon' => 'bi-file-earmark-x', 'color' => 'fg-danger',
            'message' => lang('The web server configuration file is missing from the web root, so no address other than a real file can be reached and nothing is blocked.') . $said,
            'value' => lang('Missing'), 'detail' => array_merge($missing, $rows));
    }

    // A web.config IIS cannot parse answers 500.19 to every request. The
    // repair refuses to touch it, and so does this: the number says so.
    if (!$nginx && !$scan['valid']) {
        return array('icon' => 'bi-file-earmark-x', 'color' => 'fg-danger',
            'message' => lang('The web server configuration file is not valid XML. It has to be repaired by hand — nothing here will write to a file it cannot read.'),
            'value' => lang('Invalid'), 'detail' => array());
    }

    if (!$nginx && (($required > 0) || $scan['stale_path'])) {
        return array('icon' => 'bi-file-earmark-excel', 'color' => 'fg-danger',
            'message' => lang('The web server configuration file is missing rules that keep private folders from being downloaded. Open the panel to see which, and use the tile below to add them.') . $said,
            'value' => $count, 'detail' => array_merge($missing, $rows));
    }

    if ($state === 'not') {
        return array('icon' => 'bi-file-earmark-excel', 'color' => 'fg-danger',
            'message' => trim($said), 'value' => lang('Do not run'), 'detail' => array_merge($rows, $nginx ? array() : $missing));
    }

    // Nothing is exposed; a header is absent. Worth a nudge, not a red tile.
    if (!$nginx && $missing) {
        return array('icon' => 'bi-file-earmark-text', 'color' => 'fg-warning',
            'message' => lang('Some recommended rules are not in the file yet: open the panel to see which.') . $said,
            'value' => $count, 'detail' => array_merge($missing, $rows));
    }

    if ($state === 'run') {
        return array('icon' => 'bi-file-earmark-check', 'color' => 'fg-success',
            'message' => trim($said), 'value' => lang('They run'), 'detail' => $rows);
    }

    // nginx reads nothing from the web root, so there is no file to be
    // missing anything: without an answer there is nothing to judge.
    return array('icon' => 'bi-file-earmark-code', 'color' => 'fg-secondary',
        'message' => ($nginx
                ? lang('This server is nginx, which reads no configuration file from the web root. The rules have to be pasted into the server block by hand; the tile writes a sample to copy.')
                : lang('The web server configuration file carries every rule this version expects.'))
            . (($said !== '') ? $said : ' ' . lang('Whether the server follows them is asked when an administrator opens System Status.')),
        'value' => ($state === '') ? lang('Not asked yet') : lang('Could not be asked'), 'detail' => $rows);
}

/**
 * The request a System Status card sends for an administrator once it is
 * drawn, while an answer is due: the card stands at once and is drawn again
 * only when the answer is another one.
 *
 * @param int $role
 * @return string HTML
 */
function pg_server_rules_ask_script($role)
{
    if (((int) $role !== 0) || !pg_server_rules_ask_due(pg_server_rules_asked(), time())) {
        return '';
    }

    return '
            <script>
                pgUI.ready(function () {
                    pg_token_ajax({action: "server_rules_ask"}).done(function (answer) {
                        var card = document.getElementById("pg_dash_status");

                        if (!answer || !answer.changed) {
                            return;
                        }

                        pgHealthReload();

                        if (!card) {
                            return;
                        }

                        pg_token_ajax({action: "dashboard_status"}).done(function (fresh) {
                            var now = document.getElementById("pg_dash_status");

                            if (!now || !fresh || (typeof fresh.html !== "string") || (fresh.html === "")) {
                                return;
                            }

                            var off = now.hasAttribute("data-off");
                            var hidden = now.hidden;

                            $("#changelog_modal").remove();
                            $(now).replaceWith($($.parseHTML(fresh.html, document, true)));
                            now = document.getElementById("pg_dash_status");

                            if (now) {
                                now.toggleAttribute("data-off", off);
                                now.hidden = hidden;
                            }
                        });
                    });
                });
            </script>';
}

/**
 * What stands at the top of the installer's last screen until the server
 * says that its rules run: on OpenLiteSpeed, which has not read the new file
 * yet, whatever the answer was; on another server when it handed a file out.
 *
 * @param array  $asked pg_server_rules_asked()
 * @param string $base  the site's scheme and host
 * @return string the sentence, '' for nothing to say
 */
function pg_server_rules_install_notice($asked, $base)
{
    if (($asked['state'] === 'run') || (($asked['state'] !== 'not') && !pg_server_config_openlitespeed())) {
        return '';
    }

    if ($asked['state'] === 'not') {
        return pg_server_rules_ask_text($asked, $base);
    }

    $target = pg_server_config_target();

    return pg_server_rules_ask_remedy($target['server']) . ' ' . pg_server_rules_ask_text($asked, $base);
}
