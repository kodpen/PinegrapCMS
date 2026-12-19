<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The problem report: a counted summary of the site's own error records, with
 * no personal data in it. Site Settings › Updates and maintenance › Problem
 * report shows it and offers it as a JSON download; nothing here sends it.
 *
 * Each record the report reads has a source function of its own, listed in
 * pg_problem_report_sources(): a new record is one line there. A source
 * returns plain arrays; pg_problem_report_build() runs them, and a source
 * that fails leaves its section marked unreadable without stopping the rest.
 *
 * Nothing in a report may name a person or a request: messages are folded
 * (numbers, quoted values, addresses, URLs and server paths replaced), files
 * are named relative to the software directory, and the finished report is
 * scanned once more (pg_problem_report_leaks()) and any string that still
 * carries an e-mail address, an IP address, a host name or a full path is
 * folded again.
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
 * The report's sources in the order they appear in it: section key =>
 * function name. Every function takes ($since, $now) and returns an array.
 *
 * @return array
 */
function pg_problem_report_sources()
{
    return array(
        'environment'  => 'pg_problem_report_source_environment',
        'php_errors'   => 'pg_problem_report_source_php_errors',
        'js_errors'    => 'pg_problem_report_source_js_errors',
        'slow_screens' => 'pg_problem_report_source_slow_screens',
        'stopped_jobs' => 'pg_problem_report_source_stopped_jobs',
        'upgrade'      => 'pg_problem_report_source_upgrade',
        'alerts'       => 'pg_problem_report_source_alerts',
        'integrity'    => 'pg_problem_report_source_integrity',
    );
}

/**
 * How many hours a report covers, ending now.
 *
 * @return int
 */
function pg_problem_report_hours()
{
    return 24;
}

/**
 * The software directory as the paths in records may spell it: as defined,
 * resolved, and with either slash. Longest first, so the most specific
 * spelling is stripped first.
 *
 * @return string[]
 */
function pg_problem_report_roots()
{
    $roots = array();

    foreach (array(PG_FUNCTIONS_DIR, realpath(PG_FUNCTIONS_DIR)) as $root) {
        if (is_string($root) && ($root !== '')) {
            $root = rtrim(str_replace('\\', '/', $root), '/');
            $roots[] = $root;
            $roots[] = str_replace('/', '\\', $root);
        }
    }

    $roots = array_values(array_unique($roots));

    usort($roots, function ($a, $b) {
        return strlen($b) - strlen($a);
    });

    return $roots;
}

/**
 * The site's own host names from its addresses (a host, a URL, a host with a
 * port): lower case, without scheme, port, path or a trailing dot, each with
 * its "www." and bare form, longest first. An IP address and a name without
 * a dot ("localhost") are left out: the IP rule folds the one, and the other
 * would fold a plain word. Pure.
 *
 * @param string[] $names
 * @return string[]
 */
function pg_problem_report_own_hosts(array $names)
{
    $hosts = array();

    foreach ($names as $name) {
        $name = strtolower(trim((string) $name));

        if (strpos($name, '://') !== false) {
            $host = @parse_url($name, PHP_URL_HOST);
            $name = is_string($host) ? $host : '';
        }

        $name = preg_replace('#[/?\#].*$#s', '', $name);
        $name = rtrim(preg_replace('/:\d+$/', '', $name), '.');

        if (($name === '') || (strpos($name, '.') === false)
            || !preg_match('/^[\w\-\x80-\xFF]+(?:\.[\w\-\x80-\xFF]+)+$/', $name)
            || filter_var($name, FILTER_VALIDATE_IP)) {
            continue;
        }

        $bare = (strpos($name, 'www.') === 0) ? substr($name, 4) : $name;

        if (strpos($bare, '.') !== false) {
            $hosts[] = 'www.' . $bare;
            $hosts[] = $bare;
        } else {
            $hosts[] = $name;
        }
    }

    $hosts = array_values(array_unique($hosts));

    usort($hosts, function ($a, $b) {
        return (strlen($b) - strlen($a)) ?: strcmp($a, $b);
    });

    return $hosts;
}

/**
 * The addresses the site knows itself by: the saved Hostname, the host of
 * the request building the report (the panel's, or an alias it is opened
 * on), the server's name, the database and SMTP hosts and the ERP web
 * address, as pg_problem_report_own_hosts() names.
 *
 * @return string[]
 */
function pg_problem_report_site_hosts()
{
    $names = array();

    foreach (array('HOSTNAME_SETTING', 'HOSTNAME', 'DB_HOST', 'SYSTEM_SMTP_HOSTNAME', 'CAMPAIGN_SMTP_HOSTNAME', 'ERP_WEB_ADDRESS') as $constant) {
        if (defined($constant)) {
            $names[] = (string) constant($constant);
        }
    }

    foreach (array('HTTP_HOST', 'SERVER_NAME') as $key) {
        if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
            $names[] = $_SERVER[$key];
        }
    }

    return pg_problem_report_own_hosts($names);
}

/**
 * Build the report. Reads files and the database.
 *
 * @param int $now
 * @return array
 */
function pg_problem_report_build($now)
{
    $now = (int) $now;
    $hours = pg_problem_report_hours();
    $since = $now - ($hours * 3600);

    $report = array(
        'format' => 1,
        'generated' => gmdate('Y-m-d\TH:i:s\Z', $now),
        'period' => array(
            'from' => gmdate('Y-m-d\TH:i:s\Z', $since),
            'to' => gmdate('Y-m-d\TH:i:s\Z', $now),
            'hours' => $hours,
        ),
    );

    foreach (pg_problem_report_sources() as $key => $source) {
        try {
            $report[$key] = is_callable($source) ? (array) call_user_func($source, $since, $now) : array('unreadable' => true);
        } catch (Throwable $error) {
            $report[$key] = array('unreadable' => true);
        }
    }

    return pg_problem_report_scrub($report, pg_problem_report_roots(), pg_problem_report_site_hosts());
}

/**
 * The report as the JSON a person downloads and, later, the site sends.
 *
 * @param array $report
 * @return string
 */
function pg_problem_report_json(array $report)
{
    $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE; // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined() above
    } else {
        $flags |= JSON_PARTIAL_OUTPUT_ON_ERROR;
    }

    $json = json_encode($report, $flags);

    return is_string($json) ? $json : '{}';
}

// ── Folding ──────────────────────────────────────────────────────────────────

/**
 * The pattern of a host name: two or more dot-separated labels whose last
 * label is a top-level domain ("db.mysite.com", "mysite.com.tr",
 * "mysite.co.id"). The fold and the leak check share it.
 *
 * The last label decides: a file name ends in an extension ("feed.class.php",
 * "jquery.min.js"), a version or decimal in digits, and a JavaScript name
 * ("this.form.submit") in a property that is no domain. Two-letter country
 * domains that are also common file extensions or JavaScript properties
 * ("x.md", "redis.so", "e.target.id", "arr.at") count only after a second
 * level such as "co" or "com" ("mysite.co.id"). A name followed by another
 * label is judged by its last one, so "mysite.com.php" stays a file. Pure.
 *
 * @return string
 */
function pg_problem_report_host_pattern()
{
    static $pattern = null;

    if ($pattern !== null) {
        return $pattern;
    }

    // Two-letter country domains (ICANN), without those kept for a second level below.
    $countries = 'ac ad ae af ag ai al am ao aq ar as au aw ax az ba bb bd be bf bg bh bi bj bm bn bo br bs bt bv bw by bz '
        . 'ca cc cd cf cg ch ci cl cm cn co cr cu cv cw cx cy cz de dj dk dm dz ec ee eg es et eu fi fj fm fo fr '
        . 'gb gd ge gf gg gh gi gl gm gn gp gq gr gs gt gu gw gy hk hm hn hr ht hu ie il im in io iq ir it je jo jp '
        . 'ke kg ki km kn kp kr kw ky kz la lb lc li lk lr ls lt lu lv ly ma mc me mg mh mk ml mn mp mq mr ms mt mu '
        . 'mv mw mx my mz na nc ne nf ng ni nl no nr nu nz om pa pe pf ph pk pl pm pn pr ps pt pw qa re ro rs ru rw '
        . 'sa sb sc sd se sg si sj sk sl sm sn sr ss st su sv sx sy sz tc td tf tg th tj tk tl tm tn to tr tt tv tw tz '
        . 'ua ug uk us uy uz va vc ve vg vi vn vu wf yt ye zm zw';
    // Country domains that are also file extensions (md, so, sh, py, mo) or
    // JavaScript names (id, is, at, do, ga, ws): a host only after a second level.
    $shared = 'id is at do ga ws md so sh py mo';
    // Generic domains sites are commonly on, and the names of local networks.
    $generic = 'com net org info biz edu gov mil int pro mobi asia xyz online site website shop store app dev cloud tech '
        . 'blog digital agency studio design club life live world today news media academy art global center company '
        . 'solutions services systems network space istanbul ist local localhost localdomain lan internal intranet corp example';
    $second = 'com co net org gov edu ac or go web biz info gen ltd plc sch mil nom ne gob gouv';

    $list = function ($words) {
        return implode('|', preg_split('/\s+/', trim($words)));
    };

    // A label: letters, digits, "_" and "-", and letters outside ASCII
    // (bytes 0x80-0xFF), so "çiçek.com.tr" goes whole. An e-mail address's
    // domain is left to the e-mail rule.
    $pattern = '#(?<![\w.\-\x80-\xFF@])(?:[\w\-\x80-\xFF]+\.)+'
        . '(?:(?:' . $list($second) . ')\.(?:' . $list($countries . ' ' . $shared) . ')|' . $list($generic . ' ' . $countries) . ')'
        . '(?![\w\-\x80-\xFF]|\.[\w\-\x80-\xFF])#i';

    return $pattern;
}

/**
 * The pattern of the site's own names (pg_problem_report_own_hosts()) and
 * any name under them, whatever their top-level domain; '' when there is
 * none. The fold and the leak check share it. Pure.
 *
 * @param string[] $hosts
 * @return string
 */
function pg_problem_report_own_host_pattern(array $hosts)
{
    $quoted = array();

    foreach ($hosts as $host) {
        if ((string) $host !== '') {
            $quoted[] = preg_quote((string) $host, '#');
        }
    }

    if (!$quoted) {
        return '';
    }

    return '#(?<![\w.\-\x80-\xFF@])(?:[\w\-\x80-\xFF]+\.)*(?:' . implode('|', $quoted) . ')(?![\w\-\x80-\xFF]|\.[\w\-\x80-\xFF])#i';
}

/**
 * A message with everything that could name a person, a request or the
 * server taken out: "Duplicate entry 'a@b.c' for key 5" becomes
 * "Duplicate entry '?' for key N". Pure.
 *
 * @param string   $message
 * @param string[] $roots pg_problem_report_roots(); paths under them become relative
 * @param string[] $hosts pg_problem_report_site_hosts(); they and names under them become <host>
 * @return string
 */
function pg_problem_report_fold_message($message, array $roots = array(), array $hosts = array())
{
    $text = (string) $message;

    // PHP's own "Uncaught ..." text carries a stack trace with arguments.
    $text = preg_replace('/\s*Stack trace:.*$/s', '', $text);

    if (strlen($text) > 2000) {
        $text = substr($text, 0, 2000);
    }

    // A file of the software keeps its relative name: it says where.
    foreach ($roots as $root) {
        if ((string) $root !== '') {
            $text = str_ireplace(array($root . '/', $root . '\\'), '', $text);
            $text = str_ireplace($root, '<path>', $text);
        }
    }

    $rules = array(
        // Addresses with a scheme: a query string or a visitor's page.
        '#\b[a-z][a-z0-9+.\-]*://[^\s\'"<>]+#i' => '<url>',
        // A query string without a scheme: after a path or a bare script name.
        '#\?[^\s\'"<>()]*=[^\s\'"<>()]*#' => '?<query>',
        // Quoted values: SQL values, array keys a visitor chose, file names.
        '#\'[^\']*\'#' => '\'?\'',
        '#"[^"]*"#' => '"?"',
        '#“[^”]*”#u' => '"?"',
        // An address's name and domain may hold letters outside ASCII.
        '#[A-Z0-9._%+\-\x80-\xFF]+@[A-Z0-9.\-\x80-\xFF]+\.[A-Z]{2,}#i' => '<email>',
        // Windows and UNC paths, then Unix paths not part of a word; a
        // folder's name may hold letters outside ASCII (bytes 0x80-0xFF)
        // and spaces ("C:\Users\Ada Lovelace\..."): words after a space
        // belong to the path when another separator follows them.
        '#\b[A-Z]:[\\\\/][^\s\'"<>(),;]*(?:(?: [^\s\'"<>(),;\\\\/]+)+[\\\\/][^\s\'"<>(),;]*)*#i' => '<path>',
        '#\\\\\\\\[^\s\'"<>(),;]+(?:(?: [^\s\'"<>(),;\\\\/]+)+[\\\\/][^\s\'"<>(),;]*)*#' => '<path>',
        '#(?<![\w./<>-])(?<!::)/[\w.~@+\-\x80-\xFF]+(?:/[\w.~@+\-\x80-\xFF]*)*(?:(?: [\w.~@+\-\x80-\xFF]+)+/[\w.~@+\-\x80-\xFF]*(?:/[\w.~@+\-\x80-\xFF]*)*)*#' => '<path>',
        // IPv4, then IPv6 in full or compressed form, holding a digit, so
        // a static call such as Feed::add() stays.
        '#(?<![\w.])\d{1,3}(?:\.\d{1,3}){3}(?![\w.])#' => '<ip>',
        '#(?<![\w:])(?=[0-9a-f:]*\d)(?:[0-9a-f]{1,4}:){2,7}[0-9a-f]{1,4}(?![\w:])#i' => '<ip>',
        '#(?<![\w:])(?=[0-9a-f:]*\d)(?:[0-9a-f]{1,4}:)*:(?::?[0-9a-f]{1,4})+(?![\w:])#i' => '<ip>',
        '#(?<![\w:])(?=[0-9a-f:]*\d)(?:[0-9a-f]{1,4}:)+:(?![\w:])#i' => '<ip>',
        // A host name, whatever the report names the site by: the site's own
        // names first, on any top-level domain, then any name on a listed one.
        pg_problem_report_own_host_pattern($hosts) => '<host>',
        pg_problem_report_host_pattern() => '<host>',
        // A licence key, with its dashes or as saved without them.
        '#\b[0-9A-HJKMNP-TV-Z]{4}(?:-[0-9A-HJKMNP-TV-Z]{4}){3}\b#i' => '<key>',
        '#\b[0-9A-HJKMNP-TV-Z]{16}\b#' => '<key>',
        // Long hexadecimal runs (tokens, hashes) holding a digit. These and
        // the two rules below end at any character that is not a letter or
        // a digit, "_" too, so a prefixed token ("tok_9f86d0...") and a
        // number in a name ("upload_1712345678.tmp") are folded.
        '#(?<![A-Za-z0-9])(?=[0-9a-f]*\d)[0-9a-f]{12,}(?![A-Za-z0-9])#i' => 'X',
        // Other tokens: a run of 16 or more letters and digits holding both.
        '#(?<![A-Za-z0-9])(?=[A-Za-z0-9]*\d)(?=[A-Za-z0-9]*[A-Za-z])[A-Za-z0-9]{16,}(?![A-Za-z0-9])#' => 'X',
        '#(?<![A-Za-z0-9])\d+(?:[.,]\d+)*(?![A-Za-z0-9])#' => 'N',
    );

    foreach ($rules as $pattern => $replacement) {
        if ($pattern === '') {
            continue;
        }

        $folded = preg_replace($pattern, $replacement, $text);

        // Broken UTF-8 fails a /u pattern; that rule is then skipped.
        if (is_string($folded)) {
            $text = $folded;
        }
    }

    $text = trim(preg_replace('/\s+/', ' ', $text));

    if (function_exists('mb_substr') && (mb_strlen($text, 'UTF-8') > 300)) {
        $text = mb_substr($text, 0, 300, 'UTF-8') . '…';
    }

    return $text;
}

/**
 * A file named relative to the software directory, or "<outside>" for a file
 * elsewhere on the server (PHP's own, a library outside the software). Pure.
 *
 * @param string   $file
 * @param string[] $roots
 * @return string
 */
function pg_problem_report_file($file, array $roots)
{
    $file = str_replace('\\', '/', (string) $file);

    if ($file === '') {
        return '';
    }

    foreach ($roots as $root) {
        $root = str_replace('\\', '/', (string) $root);

        if (($root !== '') && (stripos($file, $root . '/') === 0)) {
            return substr($file, strlen($root) + 1);
        }
    }

    return '<outside>';
}

/**
 * The function an error happened in, from a log entry's short trace
 * ("file:line Class->method()" lines, pg_error_trace_short()). Pure.
 *
 * For an error the handler's trace holds the call made at the error's own
 * line; the function around it is the next frame's call. For an exception
 * the first frame's call is the function that threw.
 *
 * @param string[] $trace
 * @param string   $file
 * @param int      $line
 * @return string
 */
function pg_problem_report_trace_function(array $trace, $file, $line)
{
    $frames = array();

    foreach ($trace as $frame) {
        if (!is_string($frame)) {
            continue;
        }

        if (preg_match('/^(.*?):(\d+)(?: (.+)\(\))?$/', $frame, $match) === 1) {
            $frames[] = array('at' => $match[1] . ':' . $match[2], 'call' => isset($match[3]) ? $match[3] : '');
        } elseif (preg_match('/^\[internal\](?: (.+)\(\))?$/', $frame, $match) === 1) {
            $frames[] = array('at' => '', 'call' => isset($match[1]) ? $match[1] : '');
        }
    }

    if (!$frames) {
        return '';
    }

    $at = (string) $file . ':' . (int) $line;
    $call = $frames[0]['call'];

    foreach ($frames as $index => $frame) {
        if ($frame['at'] === $at) {
            $call = isset($frames[$index + 1]) ? $frames[$index + 1]['call'] : '';
            break;
        }
    }

    // A closure's name and an include are kept as PHP names them; anything
    // else that is not a PHP name is left out.
    if (!preg_match('/^[A-Za-z0-9_\\\\{}]+(?:(?:->|::)[A-Za-z0-9_{}]+)?$/', $call)) {
        return '';
    }

    return $call;
}

// ── PHP errors ───────────────────────────────────────────────────────────────

/**
 * The PHP error signatures in log lines written since $since. Pure.
 *
 * A signature is the level, the type, the folded message, the file under the
 * software directory and the function; the line numbers seen are kept beside
 * it (at most five), not in it, so the same fault on two builds counts once.
 *
 * @param string[] $lines raw lines of data/temp/php_errors.log
 * @param int      $since
 * @param string[] $roots
 * @param int      $limit signatures kept, the most frequent first
 * @param string[] $hosts the site's own names (pg_problem_report_site_hosts())
 * @return array lines (entries counted), signatures, more (signatures left out)
 */
function pg_problem_report_php_signatures(array $lines, $since, array $roots, $limit = 50, array $hosts = array())
{
    $signatures = array();
    $counted = 0;

    foreach ($lines as $raw) {
        if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] (\{.*\})\s*$/', (string) $raw, $parts) !== 1) {
            continue;
        }

        $stamp = strtotime($parts[1]);

        if (($stamp === false) || ($stamp < (int) $since)) {
            continue;
        }

        $entry = json_decode($parts[2], true);

        if (!is_array($entry) || !isset($entry['message'])) {
            continue;
        }

        $counted++;

        $file = isset($entry['file']) ? (string) $entry['file'] : '';
        $line = isset($entry['line']) ? (int) $entry['line'] : 0;
        $type = isset($entry['type']) ? (string) $entry['type'] : '';

        $signature = array(
            'level' => isset($entry['level']) ? preg_replace('/[^a-z]/', '', strtolower((string) $entry['level'])) : '',
            'type' => preg_match('/^[A-Za-z0-9_\\\\]{1,100}$/', $type) ? $type : '',
            'message' => pg_problem_report_fold_message((string) $entry['message'], $roots, $hosts),
            'file' => pg_problem_report_file($file, $roots),
            'function' => pg_problem_report_trace_function((isset($entry['trace']) && is_array($entry['trace'])) ? $entry['trace'] : array(), $file, $line),
        );

        $id = substr(sha1(implode('|', $signature)), 0, 12);

        if (!isset($signatures[$id])) {
            $signatures[$id] = array('id' => $id) + $signature + array('lines' => array(), 'count' => 0, 'first' => $stamp, 'last' => $stamp);
        }

        $signatures[$id]['count']++;
        $signatures[$id]['first'] = min($signatures[$id]['first'], $stamp);
        $signatures[$id]['last'] = max($signatures[$id]['last'], $stamp);

        if (($line > 0) && !in_array($line, $signatures[$id]['lines'], true) && (count($signatures[$id]['lines']) < 5)) {
            $signatures[$id]['lines'][] = $line;
        }
    }

    $signatures = array_values($signatures);

    usort($signatures, function ($a, $b) {
        if ($a['count'] !== $b['count']) {
            return $b['count'] - $a['count'];
        }

        return $b['last'] - $a['last'];
    });

    $kept = array_slice($signatures, 0, max(0, (int) $limit));

    foreach ($kept as $index => $signature) {
        sort($kept[$index]['lines']);
        $kept[$index]['first'] = gmdate('Y-m-d\TH:i:s\Z', $signature['first']);
        $kept[$index]['last'] = gmdate('Y-m-d\TH:i:s\Z', $signature['last']);
    }

    return array('lines' => $counted, 'signatures' => $kept, 'more' => count($signatures) - count($kept));
}

/**
 * Source: the PHP error log's end (the last megabyte of each file written
 * within the period, as the error_spike alert reads it).
 *
 * @param int $since
 * @param int $now
 * @return array
 */
function pg_problem_report_source_php_errors($since, $now)
{
    $text = '';

    // Oldest first, so the lines keep their order.
    foreach (array_reverse(pg_error_log_files()) as $file) {
        if ((int) @filemtime($file) >= (int) $since) {
            $text .= pg_ops_read_tail($file, 1048576) . "\n";
        }
    }

    return pg_problem_report_php_signatures(preg_split('/\r?\n/', $text), $since, pg_problem_report_roots(), 50, pg_problem_report_site_hosts());
}

// ── Panel JavaScript errors ──────────────────────────────────────────────────

/**
 * The panel JavaScript error signatures seen since $since, from the counted
 * entries of data/temp/js_errors.json (pg_js_error_read()). Pure.
 *
 * The collector folds what it keeps; it is folded again here, so a file
 * written by an older build or by hand cannot carry an address into the
 * report: the message is folded, a script that is not a plain relative name
 * or a host is folded, the screen is kept only as a script name.
 *
 * A count is the signature's count since it was first seen (the file keeps
 * thirty days), not only within the period.
 *
 * @param array[]  $entries
 * @param int      $since
 * @param string[] $roots
 * @param int      $limit signatures kept (pg_js_error_pick()), the most seen first
 * @param string[] $hosts the site's own names (pg_problem_report_site_hosts())
 * @return array reports (counts summed), signatures, more (signatures left out)
 */
function pg_problem_report_js_signatures(array $entries, $since, array $roots, $limit = 50, array $hosts = array())
{
    $seen = array();

    foreach ($entries as $entry) {
        if (is_array($entry) && isset($entry['m'], $entry['n'], $entry['l']) && ((int) $entry['l'] >= (int) $since)) {
            $seen[] = $entry;
        }
    }

    $reports = 0;

    foreach ($seen as $entry) {
        $reports += max(0, (int) $entry['n']);
    }

    $kept = array();

    foreach (pg_js_error_pick($seen, $limit) as $entry) {
        $script = isset($entry['s']) ? (string) $entry['s'] : '';

        // A host (a script from another address) is folded like a message,
        // so the same fault counts once whichever host served the script.
        if (($script !== '(site)') && (!preg_match('#^[A-Za-z0-9_\-]+(?:\.[A-Za-z0-9_\-]+)*(?:/[A-Za-z0-9_\-]+(?:\.[A-Za-z0-9_\-]+)*)*$#', $script) || pg_problem_report_leaks($script, $roots, $hosts))) {
            $script = pg_problem_report_fold_message($script, $roots, $hosts);
        }

        $signature = array(
            'kind' => (isset($entry['k']) && ($entry['k'] === 'rejection')) ? 'rejection' : 'error',
            'message' => pg_problem_report_fold_message((string) $entry['m'], $roots, $hosts),
            'script' => $script,
            'function' => (isset($entry['fn']) && preg_match('/^[A-Za-z0-9_$.<>\/\[\]]{1,80}$/', (string) $entry['fn'])) ? (string) $entry['fn'] : '',
        );

        $kept[] = array('id' => substr(sha1(implode('|', $signature)), 0, 12)) + $signature + array(
            'line' => (isset($entry['ln']) && preg_match('/^\d{1,7}(?::\d{1,7})?$/', (string) $entry['ln'])) ? (string) $entry['ln'] : '',
            'screen' => pg_js_error_screen(isset($entry['sc']) ? $entry['sc'] : ''),
            'count' => max(0, (int) $entry['n']),
            'first' => gmdate('Y-m-d\TH:i:s\Z', isset($entry['f']) ? (int) $entry['f'] : (int) $entry['l']),
            'last' => gmdate('Y-m-d\TH:i:s\Z', (int) $entry['l']),
        );
    }

    return array('reports' => $reports, 'signatures' => $kept, 'more' => count($seen) - count($kept));
}

/**
 * Source: the panel JavaScript errors counted in data/temp/js_errors.json.
 *
 * @param int $since
 * @param int $now
 * @return array
 */
function pg_problem_report_source_js_errors($since, $now)
{
    return pg_problem_report_js_signatures(pg_js_error_read(), $since, pg_problem_report_roots(), 50, pg_problem_report_site_hosts());
}

// ── Slow panel screens ───────────────────────────────────────────────────────

/**
 * Panel screens by script from perf_stats rows, the screens with the most
 * slow requests first. A label that is not a script's name is left out.
 * Pure.
 *
 * @param array $rows label, hits, slow_hits, total_ms, max_ms
 * @param int   $limit
 * @return array[] script, hits, slow, average_ms, max_ms
 */
function pg_problem_report_screens(array $rows, $limit = 20)
{
    $screens = array();

    foreach ($rows as $row) {
        $script = basename(str_replace('\\', '/', (string) $row['label']));

        if (!preg_match('/^[A-Za-z0-9_\-]{1,80}\.php$/', $script)) {
            continue;
        }

        if (!isset($screens[$script])) {
            $screens[$script] = array('script' => $script, 'hits' => 0, 'slow' => 0, 'total_ms' => 0, 'max_ms' => 0);
        }

        $screens[$script]['hits'] += (int) $row['hits'];
        $screens[$script]['slow'] += (int) $row['slow_hits'];
        $screens[$script]['total_ms'] += (int) $row['total_ms'];
        $screens[$script]['max_ms'] = max($screens[$script]['max_ms'], (int) $row['max_ms']);
    }

    $screens = array_values(array_filter($screens, function ($screen) {
        return $screen['slow'] > 0;
    }));

    usort($screens, function ($a, $b) {
        return ($a['slow'] !== $b['slow']) ? ($b['slow'] - $a['slow']) : ($b['max_ms'] - $a['max_ms']);
    });

    $out = array();

    foreach (array_slice($screens, 0, max(0, (int) $limit)) as $screen) {
        $out[] = array(
            'script' => $screen['script'],
            'hits' => $screen['hits'],
            'slow' => $screen['slow'],
            'average_ms' => ($screen['hits'] > 0) ? (int) round($screen['total_ms'] / $screen['hits']) : 0,
            'max_ms' => $screen['max_ms'],
        );
    }

    return $out;
}

/**
 * The slow_screens section: the screens kept (pg_problem_report_screens())
 * and how many slow screens were left out. Pure.
 *
 * @param array $rows  label, hits, slow_hits, total_ms, max_ms
 * @param int   $limit screens kept
 * @return array screens, more
 */
function pg_problem_report_slow_screens(array $rows, $limit = 20)
{
    $all = pg_problem_report_screens($rows, PHP_INT_MAX);
    $kept = array_slice($all, 0, max(0, (int) $limit));

    return array('screens' => $kept, 'more' => count($all) - count($kept));
}

/**
 * Source: panel screens that answered slowly in the period.
 *
 * @param int $since
 * @param int $now
 * @return array
 */
function pg_problem_report_source_slow_screens($since, $now)
{
    // No LIMIT: one row a panel script, so "more" counts every slow screen.
    $rows = db_items(
        "SELECT label, SUM(hits) AS hits, SUM(slow_hits) AS slow_hits, SUM(total_ms) AS total_ms, MAX(max_ms) AS max_ms
        FROM perf_stats
        WHERE (area = 'backend') AND (hour_start >= '" . (int) ($since - ((int) $since % 3600)) . "')
        GROUP BY label
        HAVING SUM(slow_hits) > 0
        ORDER BY SUM(slow_hits) DESC");

    return pg_problem_report_slow_screens(is_array($rows) ? $rows : array());
}

// ── The other records ────────────────────────────────────────────────────────

/**
 * Source: versions, the build and the PHP limits.
 *
 * @param int $since
 * @param int $now
 * @return array
 */
function pg_problem_report_source_environment($since, $now)
{
    $build = function_exists('pg_update_build_read') ? pg_update_build_read() : array();
    $database = (string) db_value("SELECT VERSION()");
    $server = isset($_SERVER['SERVER_SOFTWARE']) ? (string) $_SERVER['SERVER_SOFTWARE'] : '';

    return array(
        'version' => (string) pg_code_version(),
        'build' => isset($build['build']) ? (string) $build['build'] : '',
        'git_ref' => isset($build['git_ref']) ? (string) $build['git_ref'] : '',
        'php' => PHP_VERSION,
        'php_sapi' => PHP_SAPI,
        'os' => PHP_OS,
        'database' => preg_match('/^[\w.\-+~]{1,80}$/', $database) ? $database : '',
        // The product and its version only: "Apache/2.4.58".
        'web_server' => preg_match('#^[A-Za-z][\w\-]*(?:/[\d.]+)?#', $server, $match) ? $match[0] : '',
        'limits' => array(
            'memory_limit' => (string) ini_get('memory_limit'),
            'max_execution_time' => (string) ini_get('max_execution_time'),
            'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
            'post_max_size' => (string) ini_get('post_max_size'),
        ),
    );
}

/**
 * Source: the scheduled jobs that stopped, by key, as the cron_stalled
 * alert judges them.
 *
 * @param int $since
 * @param int $now
 * @return array
 */
function pg_problem_report_source_stopped_jobs($since, $now)
{
    $runs = pg_cron_health_last_runs();

    if ($runs === null) {
        return array('jobs' => array());
    }

    return array('jobs' => pg_ops_cron_stalled(
        pg_cron_jobs(),
        $runs,
        $now,
        pg_cron_dispatch_list(),
        (defined('JOB_DISPATCH_ENABLED') && JOB_DISPATCH_ENABLED),
        pg_cron_inactive_jobs()
    ));
}

/**
 * The failed upgrade step from data/temp/upgrade_last.json's content: the
 * version, the MySQL error number and the folded message. The statement is
 * left out: it carries the values it wrote. Pure.
 *
 * @param array|null $marker
 * @param string[]   $roots
 * @param string[]   $hosts the site's own names (pg_problem_report_site_hosts())
 * @return array empty when no step failed
 */
function pg_problem_report_upgrade($marker = null, array $roots = array(), array $hosts = array())
{
    if (!is_array($marker) || empty($marker['version'])) {
        return array();
    }

    $message = isset($marker['message']) ? (string) $marker['message'] : '';

    return array(
        'version' => preg_match('/^[\d.]{1,20}$/', (string) $marker['version']) ? (string) $marker['version'] : '',
        // "MySQL error 1062: ...", in any language: the number the colon
        // follows, so a step file's line ("step.php:1234") or a year is not
        // taken for it.
        'mysql_error' => preg_match('/(?<![\d.:])\b([1-9]\d{3}): /', $message, $match) ? (int) $match[1] : 0,
        'message' => pg_problem_report_fold_message($message, $roots, $hosts),
        'at' => !empty($marker['time']) ? gmdate('Y-m-d\TH:i:s\Z', (int) $marker['time']) : '',
    );
}

/**
 * Source: the upgrade step that failed last, while it has not passed.
 *
 * @param int $since
 * @param int $now
 * @return array
 */
function pg_problem_report_source_upgrade($since, $now)
{
    $path = PG_FUNCTIONS_DIR . '/data/temp/upgrade_last.json';
    $marker = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

    return array('failed' => pg_problem_report_upgrade(is_array($marker) ? $marker : null, pg_problem_report_roots(), pg_problem_report_site_hosts()));
}

/**
 * Source: operations alerts told in the period, counted by code.
 *
 * @param int $since
 * @param int $now
 * @return array
 */
function pg_problem_report_source_alerts($since, $now)
{
    $codes = pg_ops_alert_codes();
    $rows = db_items(
        "SELECT order_total AS code, COUNT(*) AS number
        FROM notifications
        WHERE (action = 'ops') AND (timestamp >= '" . (int) $since . "')
        GROUP BY order_total");

    $counts = array();

    foreach ((array) $rows as $row) {
        // Only the catalogue's codes: the column is free text elsewhere.
        if (isset($codes[(string) $row['code']])) {
            $counts[(string) $row['code']] = (int) $row['number'];
        }
    }

    arsort($counts);

    return array('codes' => $counts);
}

/**
 * Source: the file integrity check's last answer, from its state file.
 *
 * @param int $since
 * @param int $now
 * @return array
 */
function pg_problem_report_source_integrity($since, $now)
{
    $path = PG_FUNCTIONS_DIR . '/data/temp/hash_reference_state.json';
    $state = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    $result = (is_array($state) && isset($state['last_local_result'])) ? (string) $state['last_local_result'] : '';

    return array(
        'result' => preg_match('/^[a-z_]{1,40}$/', $result) ? $result : '',
        'checked' => (is_array($state) && !empty($state['last_local_check'])) ? gmdate('Y-m-d\TH:i:s\Z', (int) $state['last_local_check']) : '',
    );
}

// ── The last check ───────────────────────────────────────────────────────────

/**
 * What in a text could still name a person or the server: e-mail
 * addresses, IP addresses, host names, the software directory, a full path,
 * a query string. Pure.
 *
 * @param string   $text
 * @param string[] $roots
 * @param string[] $hosts the site's own names (pg_problem_report_site_hosts())
 * @return string[] the kinds found: email, ip, host, path, query
 */
function pg_problem_report_leaks($text, array $roots = array(), array $hosts = array())
{
    $text = (string) $text;
    $found = array();

    if (preg_match('#[A-Z0-9._%+\-\x80-\xFF]+@[A-Z0-9.\-\x80-\xFF]+\.[A-Z]{2,}#i', $text)) {
        $found[] = 'email';
    }

    if (preg_match('#(?<![\w.])\d{1,3}(?:\.\d{1,3}){3}(?![\w.])#', $text)
        || preg_match('#(?<![\w:])(?:[0-9a-f]{1,4}:){2,7}[0-9a-f]{1,4}(?![\w:])#i', $text)
        || preg_match('#(?<![\w:])(?=[0-9a-f:]*\d)(?:[0-9a-f]{1,4}:)*:(?::?[0-9a-f]{1,4})+(?![\w:])#i', $text)
        || preg_match('#(?<![\w:])(?=[0-9a-f:]*\d)(?:[0-9a-f]{1,4}:)+:(?![\w:])#i', $text)) {
        $found[] = 'ip';
    }

    $own = pg_problem_report_own_host_pattern($hosts);

    if ((($own !== '') && preg_match($own, $text)) || preg_match(pg_problem_report_host_pattern(), $text)) {
        $found[] = 'host';
    }

    $path = preg_match('#\b[A-Z]:[\\\\/]#i', $text)
        || preg_match('#(?<![\w./<>-])(?<!::)/(?:[\w.~@+\-\x80-\xFF]+/)+#', $text);

    foreach ($roots as $root) {
        if (((string) $root !== '') && (stripos($text, (string) $root) !== false)) {
            $path = true;
        }
    }

    if ($path) {
        $found[] = 'path';
    }

    if (preg_match('#\?[^\s\'"<>()]*=#', $text)) {
        $found[] = 'query';
    }

    return $found;
}

/**
 * The report with every string that still leaks folded once more. Keys are
 * the report's own and stay. Pure.
 *
 * @param array    $report
 * @param string[] $roots
 * @param string[] $hosts the site's own names (pg_problem_report_site_hosts())
 * @return array
 */
function pg_problem_report_scrub(array $report, array $roots, array $hosts = array())
{
    foreach ($report as $key => $value) {
        if (is_array($value)) {
            $report[$key] = pg_problem_report_scrub($value, $roots, $hosts);
        } elseif (is_string($value) && pg_problem_report_leaks($value, $roots, $hosts)) {
            $report[$key] = pg_problem_report_fold_message($value, $roots, $hosts);
        }
    }

    return $report;
}

// ── The card ─────────────────────────────────────────────────────────────────

/**
 * The value rows of the card: one a section, its state in one sentence.
 * Pure but for lang().
 *
 * @param array $report pg_problem_report_build()
 * @return array[] tone, icon, name, line
 */
function pg_problem_report_rows(array $report)
{
    $section = function ($key) use ($report) {
        return (isset($report[$key]) && is_array($report[$key])) ? $report[$key] : array();
    };
    $unreadable = lang('Could not be read');
    $rows = array();

    $php = $section('php_errors');

    if (!empty($php['unreadable'])) {
        $line = $unreadable;
    } elseif (empty($php['lines'])) {
        $line = lang('No PHP error recorded');
    } else {
        $line = lang(array('string' => '{var:1} errors of {var:2} kinds', 'vars' => array((int) $php['lines'], count($php['signatures']) + (int) $php['more'])));
    }

    $rows[] = array('tone' => 'rose', 'icon' => 'bi-bug', 'name' => lang('PHP errors'), 'line' => $line);

    $js = $section('js_errors');

    if (!empty($js['unreadable'])) {
        $line = $unreadable;
    } elseif (empty($js['reports'])) {
        $line = lang('No panel JavaScript error recorded');
    } else {
        $line = lang(array('string' => '{var:1} errors of {var:2} kinds', 'vars' => array((int) $js['reports'], count($js['signatures']) + (int) $js['more'])));
    }

    $rows[] = array('tone' => 'blue', 'icon' => 'bi-filetype-js', 'name' => lang('Panel JavaScript errors'), 'line' => $line);

    $slow = $section('slow_screens');

    if (!empty($slow['unreadable'])) {
        $line = $unreadable;
    } elseif (empty($slow['screens'])) {
        $line = lang('No panel screen answered slowly');
    } else {
        $line = lang(array('string' => '{var:1} screens; the most often slow: {var:2}', 'vars' => array(count($slow['screens']) + (isset($slow['more']) ? (int) $slow['more'] : 0), $slow['screens'][0]['script'])));
    }

    $rows[] = array('tone' => 'amber', 'icon' => 'bi-hourglass-split', 'name' => lang('Slow panel screens'), 'line' => $line);

    $jobs = $section('stopped_jobs');

    if (!empty($jobs['unreadable'])) {
        $line = $unreadable;
    } else {
        $line = empty($jobs['jobs']) ? lang('None stopped') : lang(array('string' => 'Stopped: {var:1}', 'vars' => array(implode(', ', $jobs['jobs']))));
    }

    $rows[] = array('tone' => 'violet', 'icon' => 'bi-clock-history', 'name' => lang('Scheduled jobs'), 'line' => $line);

    $upgrade = $section('upgrade');

    if (!empty($upgrade['unreadable'])) {
        $line = $unreadable;
    } elseif (empty($upgrade['failed'])) {
        $line = lang('No step failed');
    } elseif (empty($upgrade['failed']['mysql_error'])) {
        // A timeout, a fatal error or a server the schema cannot be built on.
        $line = lang(array('string' => '{var:1} stopped', 'vars' => array($upgrade['failed']['version'])));
    } else {
        $line = lang(array('string' => '{var:1} stopped with MySQL error {var:2}', 'vars' => array($upgrade['failed']['version'], $upgrade['failed']['mysql_error'])));
    }

    $rows[] = array('tone' => 'blue', 'icon' => 'bi-database-up', 'name' => lang('Database upgrade'), 'line' => $line);

    $alerts = $section('alerts');

    if (!empty($alerts['unreadable'])) {
        $line = $unreadable;
    } elseif (empty($alerts['codes'])) {
        $line = lang('None told');
    } else {
        $line = lang(array('string' => '{var:1} told: {var:2}', 'vars' => array(array_sum($alerts['codes']), implode(', ', array_keys($alerts['codes'])))));
    }

    $rows[] = array('tone' => 'rose', 'icon' => 'bi-bell', 'name' => lang('Operations alerts'), 'line' => $line);

    $integrity = $section('integrity');

    if (!empty($integrity['unreadable'])) {
        $line = $unreadable;
    } elseif (empty($integrity['result'])) {
        $line = lang('Not checked yet');
    } elseif ($integrity['result'] === 'success') {
        $line = lang('The files match the release');
    } elseif ($integrity['result'] === 'missing_or_tampered_files') {
        $line = lang('Files differ from the release');
    } else {
        $line = lang('The check could not run');
    }

    $rows[] = array('tone' => 'teal', 'icon' => 'bi-shield-check', 'name' => lang('File integrity'), 'line' => $line);

    $environment = $section('environment');

    if (!empty($environment['unreadable'])) {
        $line = $unreadable;
    } else {
        $parts = array();

        foreach (array('version' => 'Pinegrap ', 'php' => 'PHP ', 'database' => '') as $key => $prefix) {
            if (!empty($environment[$key])) {
                $parts[] = $prefix . $environment[$key];
            }
        }

        if (!empty($environment['build'])) {
            $parts[] = lang(array('string' => 'build {var:1}', 'vars' => array($environment['build'])));
        }

        $line = implode(' · ', $parts);
    }

    $rows[] = array('tone' => 'gray', 'icon' => 'bi-hdd', 'name' => lang('Environment'), 'line' => $line);

    return $rows;
}

/**
 * The Problem report card's body: a purpose line, the value rows, the JSON
 * folded under its size, and Download JSON. Pure but for lang().
 *
 * The download is a data: link with the download attribute, so the file is
 * exactly the JSON shown and no endpoint serves it.
 *
 * @param array  $report pg_problem_report_build()
 * @param int    $now
 * @param string $send   the choice and Send now (pg_problem_report_send_html()), '' for none
 * @param int    $mode   the choice (pg_problem_report_mode()): 0 off, 1 anonymous, 2 with the Hostname
 * @return string HTML
 */
function pg_problem_report_card_html(array $report, $now, $send = '', $mode = 0)
{
    $json = pg_problem_report_json($report);
    $rows = '';

    foreach (pg_problem_report_rows($report) as $row) {
        $rows .= '
                        <div class="pg-value-row">
                            <span class="pg-icon-tile pg-tone-' . h($row['tone']) . '" aria-hidden="true"><i class="bi ' . h($row['icon']) . '"></i></span>
                            <span class="pg-value-row-text"><span class="pg-value-row-name">' . h($row['name']) . '</span><span class="pg-value-row-line">' . h($row['line']) . '</span></span>
                        </div>';
    }

    $size = lang(array('string' => '{var:1} KB', 'vars' => array(max(1, (int) ceil(strlen($json) / 1024)))));

    return '
                    <div class="col-12">
                        <p class="pg-text-meta fg-secondary mb-0">' . h(((int) $mode === 0)
                            ? lang(array('string' => 'What a problem report holds: the errors of the last {var:1} hours, counted, with no address, name, path or value in it. Nothing is sent from this site.', 'vars' => array(pg_problem_report_hours())))
                            : lang(array('string' => 'What a problem report holds: the errors of the last {var:1} hours, counted, with no address, name, path or value in it. It is sent to Kodpen once a day.', 'vars' => array(pg_problem_report_hours())))) . '</p>
                    </div>' . $send . '
                    <div class="col-12">
                        <div class="pg-card-inner">' . $rows . '
                        </div>
                    </div>
                    <div class="col-12">' . pg_sub_fold(lang('The report as it would be sent'), $size, '<pre class="pg-text-meta bg-1 rounded-4 p-3 mb-0 overflow-auto" style="white-space: pre-wrap; max-height: 24rem;">' . h($json) . '</pre>') . '
                    </div>
                    <div class="col-12">
                        <a class="pg-button pg-button-quiet pg-button-sm" href="data:application/json;charset=utf-8,' . h(rawurlencode($json)) . '" download="problem-report-' . gmdate('Ymd-Hi', (int) $now) . '.json"><i class="bi bi-download" aria-hidden="true"></i>' . h(lang('Download JSON')) . '</a>
                    </div>';
}
