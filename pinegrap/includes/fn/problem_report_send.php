<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The problem report's send: the site's choice (the settings text
 * problem_report: 0 or none off, 1 anonymous, 2 with the Hostname), the
 * installation id and the send state kept in data/problem_report.json, the request to the Kodpen API, and what
 * each answer does to the state.
 *
 * A report goes out only from the general job's daily pass
 * (pg_problem_report_daily()) or the card's Send now button
 * (pg_problem_report_send_now()); never from a visitor's request, and never
 * in hosted or demo mode. A failed send is tried on the next day's pass and
 * never reaches a page.
 *
 * The request is built here, not by pg_vendor_api_options(): that function
 * adds the site and the environment to every call, and an anonymous report
 * must carry neither.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report.php');

/** Most bytes a report's body may have. */
define('PG_PROBLEM_REPORT_MAX_BYTES', 262144);

/** Seconds between two daily passes, and the wait of a 429 without Retry-After. */
define('PG_PROBLEM_REPORT_DAY', 86400);

// ── The choice ───────────────────────────────────────────────────────────────

/**
 * A stored or posted choice as 0 (off), 1 (anonymous) or 2 (with the
 * Hostname); anything else is off. Pure.
 *
 * @param mixed $value
 * @return int
 */
function pg_problem_report_mode_value($value)
{
    $value = is_scalar($value) ? (string) $value : '';

    return in_array($value, array('1', '2'), true) ? (int) $value : 0;
}

/**
 * Whether this site may send a report at all: never in hosted or demo mode.
 *
 * @param bool|null $hosted null asks pg_hosted() (demo mode counts as hosted)
 * @return bool
 */
function pg_problem_report_allowed($hosted = null)
{
    if ($hosted === null) {
        $hosted = function_exists('pg_hosted') && pg_hosted();
    }

    return !$hosted;
}

/**
 * The settings text is there (config_text, 2026.11.0 step 11.0.48).
 *
 * @return bool
 */
function pg_problem_report_store_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('config_text');
}

/**
 * The site's choice as it counts: 0 before the upgrade, in hosted and demo
 * mode, and when it is off.
 *
 * @return int
 */
function pg_problem_report_mode()
{
    if (!pg_problem_report_allowed() || !pg_problem_report_store_ready()) {
        return 0;
    }

    return pg_problem_report_mode_value(pg_config_text('problem_report'));
}

/**
 * Store the choice: the settings text problem_report, removed for Off.
 *
 * @param int $mode
 * @return bool
 */
function pg_problem_report_mode_save($mode)
{
    $mode = pg_problem_report_mode_value($mode);

    return pg_config_text_save('problem_report', ($mode === 0) ? '' : (string) $mode);
}

// ── The question ─────────────────────────────────────────────────────────────

/**
 * What the question under Update Channel opens on: the switch, and the
 * identity, which opens on Anonymous while the report is off. Pure.
 *
 * @param mixed $mode the stored choice
 * @return array on (bool), identity ('1' anonymous, '2' with the Hostname)
 */
function pg_problem_report_question_open($mode)
{
    $mode = pg_problem_report_mode_value($mode);

    return array('on' => ($mode !== 0), 'identity' => ($mode === 2) ? '2' : '1');
}

/**
 * The choice the question saves: off while the switch is not ticked (an
 * unticked box posts nothing), else 2 for With domain and 1 for anything
 * else. Pure.
 *
 * @param mixed $on       the switch's posted value, null when not ticked
 * @param mixed $identity the identity's posted value
 * @return int 0, 1 or 2
 */
function pg_problem_report_question_mode($on, $identity)
{
    if (!is_scalar($on) || ((string) $on !== '1')) {
        return 0;
    }

    return (is_scalar($identity) && ((string) $identity === '2')) ? 2 : 1;
}

/**
 * The question under Update Channel: whether the site sends the report, as
 * whom, and what happens to what is sent. The hidden marker tells the save
 * the question was drawn, since an unticked switch posts nothing. Nothing in
 * hosted or demo mode, nor before the upgrade.
 *
 * @param int  $mode    the stored choice
 * @param bool $allowed pg_problem_report_allowed()
 * @param bool $ready   pg_problem_report_store_ready()
 * @return string HTML, columns of the card's row
 */
function pg_problem_report_question_html($mode, $allowed, $ready)
{
    if (!$allowed || !$ready) {
        return '';
    }

    $open = pg_problem_report_question_open($mode);

    return '
                    <input type="hidden" name="problem_report_question" value="1"/>'
        . pg_maintenance_settings_group(lang('Problem report'))
        . pg_maintenance_settings_switch('problem_report_on', $open['on'], lang('Send a problem report to Kodpen'),
            lang('Once a day: the site\'s errors of the last day, counted, with no address, name, path or value in them.'))
        . pg_maintenance_settings_seg(lang('Send it as'), 'problem_report_identity', array(
            '1' => lang('Anonymous'),
            '2' => lang('With domain'),
        ), $open['identity'], lang('Anonymous: a random installation id, no domain and no licence key. With domain: the site\'s Hostname goes with it. A new id is made when this changes.')) . '
                    <div class="col-12">
                        <p class="pg-text-meta fg-secondary mb-0">' . h(lang('Kodpen keeps each report for 90 days and stores no IP address with it. Switching the report off stops the sending; reports already sent are not erased and are deleted when their 90 days end.')) . '</p>
                    </div>';
}

/**
 * The report as a transfer of the Privacy centre (pg_privacy_transfers()
 * shape): to Kodpen, once a day, no personal data, listed while it is on.
 * The words are English source text the Privacy centre translates. Pure.
 *
 * @param mixed $mode the choice: 0 off, 1 anonymous, 2 with the Hostname
 * @return array|null null while off
 */
function pg_problem_report_transfer($mode)
{
    $mode = pg_problem_report_mode_value($mode);

    if ($mode === 0) {
        return null;
    }

    return array(
        'name'     => 'Pinegrap problem report',
        'group'    => 'other',
        'uses'     => 'A counted summary of the site\'s errors',
        'country'  => 'TR',
        'data'     => array(),
        'personal' => false,
        'abroad'   => false,
        'unknown'  => false,
        'listed'   => true,
        'note'     => ($mode === 2)
            ? 'Sent to Kodpen once a day: the site\'s errors, counted, with the site\'s Hostname. Kept 90 days; no IP address is stored.'
            : 'Sent to Kodpen once a day: the site\'s errors, counted, with a random installation id and no domain. Kept 90 days; no IP address is stored.',
    );
}

// ── The state file ───────────────────────────────────────────────────────────

/**
 * @return string data/problem_report.json
 */
function pg_problem_report_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/problem_report.json';
}

/**
 * The state with every key in place. Pure.
 *
 * install_id  32 hex, '' until the report is first switched on
 * id_mode     the choice the id was made for (1 or 2)
 * last_sent   time of the last answer 202, 0 never
 * last_try    time of the last send, whatever came of it
 * last_result '', sent, refused, waiting or failed
 * last_status the HTTP status of the last answer, 0 for none
 * next_try    the daily pass sends nothing before it
 * hold_until  a 429's wait: nothing is sent before it, Send now included
 * feedback_hold_until  a 429's wait for Send feedback (vendor_feedback.php),
 *             apart from the report's own
 * feedback_id Send feedback's own installation id, 32 hex, '' until the
 *             first feedback; never the report's install_id
 * photos_id   the free photo search's own installation id (photo_route.php),
 *             32 hex, '' until the first search; never one of the two above
 * photos_busy_until, photos_away_until  until when a photo search asks
 *             nothing (busy) or asks the photo source itself (away)
 * photos_sources  the photo sources the last search's answer listed, by id
 *
 * @param mixed $state
 * @return array
 */
function pg_problem_report_state_normalize($state)
{
    $state = is_array($state) ? $state : array();
    $hex = function ($key) use ($state) {
        return (isset($state[$key]) && is_string($state[$key]) && (preg_match('/\A[0-9a-f]{32}\z/', $state[$key]) === 1)) ? $state[$key] : '';
    };
    $id = $hex('install_id');
    $result = (isset($state['last_result']) && in_array($state['last_result'], array('sent', 'refused', 'waiting', 'failed'), true)) ? $state['last_result'] : '';
    $out = array(
        'install_id'  => $id,
        'id_mode'     => ($id === '') ? 0 : pg_problem_report_mode_value(isset($state['id_mode']) ? $state['id_mode'] : 0),
        'last_result' => $result,
        'feedback_id' => $hex('feedback_id'),
        'photos_id'   => $hex('photos_id'),
    );

    foreach (array('last_sent', 'last_try', 'last_status', 'next_try', 'hold_until', 'feedback_hold_until', 'photos_busy_until', 'photos_away_until') as $key) {
        $out[$key] = (isset($state[$key]) && is_numeric($state[$key])) ? max(0, (int) $state[$key]) : 0;
    }

    $out['photos_sources'] = array_slice(array_values(array_filter((isset($state['photos_sources']) && is_array($state['photos_sources'])) ? $state['photos_sources'] : array(), function ($source) {
        return is_string($source) && (preg_match('/\A[a-z0-9_-]{1,32}\z/', $source) === 1);
    })), 0, 20);

    return $out;
}

/**
 * @param string|null $path
 * @return array pg_problem_report_state_normalize()
 */
function pg_problem_report_state_read($path = null)
{
    $path = ($path === null) ? pg_problem_report_state_path() : (string) $path;
    $json = is_file($path) ? (string) @file_get_contents($path) : '';

    return pg_problem_report_state_normalize(($json === '') ? array() : json_decode($json, true));
}

/**
 * Written to a temporary file beside it and renamed, so a reader never meets
 * half a file.
 *
 * @param array       $state
 * @param string|null $path
 * @return bool
 */
function pg_problem_report_state_write(array $state, $path = null)
{
    $path = ($path === null) ? pg_problem_report_state_path() : (string) $path;
    $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $json = json_encode(pg_problem_report_state_normalize($state), JSON_PRETTY_PRINT);

    if (!is_string($json)) {
        return false;
    }

    // A full disk leaves the bytes that fitted, so the temporary file goes too.
    if ((@file_put_contents($temporary, $json . "\n") === false) || !@rename($temporary, $path)) {
        @unlink($temporary);
        return false;
    }

    return true;
}

/**
 * The state after the choice is set to $mode. A new installation id is made
 * when the report is first switched on and whenever the identity changes
 * either way, so an anonymous id is never tied to a Hostname; switching off
 * keeps the id. A change of choice lets the next daily pass send at once.
 * Pure: the new id is given.
 *
 * @param array  $state    pg_problem_report_state_normalize()
 * @param int    $mode
 * @param string $fresh_id 32 hex, used only when a new id is needed
 * @return array
 */
function pg_problem_report_state_for_mode(array $state, $mode, $fresh_id)
{
    $state = pg_problem_report_state_normalize($state);
    $mode = pg_problem_report_mode_value($mode);

    if (($mode !== 0) && (($state['install_id'] === '') || ($state['id_mode'] !== $mode))) {
        $state['install_id'] = (string) $fresh_id;
        $state['id_mode'] = $mode;
        $state['next_try'] = 0;
    }

    return pg_problem_report_state_normalize($state);
}

/**
 * pg_problem_report_state_for_mode() for the saved choice, written to the
 * state file when it changes anything.
 *
 * @param int $mode
 * @return void
 */
function pg_problem_report_choice_saved($mode)
{
    $state = pg_problem_report_state_read();
    $next = pg_problem_report_state_for_mode($state, $mode, bin2hex(random_bytes(16)));

    if ($next !== $state) {
        pg_problem_report_state_write($next);
    }
}

// ── The body ─────────────────────────────────────────────────────────────────

/**
 * The report as the body sent: one JSON line. Pure.
 *
 * @param array $report
 * @return string
 */
function pg_problem_report_body(array $report)
{
    $json = json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

    return is_string($json) ? $json : '';
}

/**
 * The report cut to fit $max bytes as a body: signatures leave its longest
 * list one at a time, the least seen first, and that list's `more` counts
 * each. A report is never cut in the middle of a value. Pure.
 *
 * @param array $report
 * @param int   $max
 * @return array|null the report; null when it cannot fit with every list empty
 */
function pg_problem_report_fit(array $report, $max = PG_PROBLEM_REPORT_MAX_BYTES)
{
    while (strlen(pg_problem_report_body($report)) > $max) {
        $longest = '';
        $length = 0;

        foreach ($report as $key => $section) {
            if (is_array($section) && isset($section['signatures']) && is_array($section['signatures'])
                && (count($section['signatures']) > $length)) {
                $longest = $key;
                $length = count($section['signatures']);
            }
        }

        if ($longest === '') {
            return null;
        }

        // The least seen; among equals the last, which the list holds as the
        // oldest.
        $signatures = array_values($report[$longest]['signatures']);
        $drop = 0;

        foreach ($signatures as $i => $signature) {
            $count = isset($signature['count']) ? (int) $signature['count'] : 0;
            $least = isset($signatures[$drop]['count']) ? (int) $signatures[$drop]['count'] : 0;

            if ($count <= $least) {
                $drop = $i;
            }
        }

        array_splice($signatures, $drop, 1);
        $report[$longest]['signatures'] = $signatures;
        $report[$longest]['more'] = (isset($report[$longest]['more']) ? (int) $report[$longest]['more'] : 0) + 1;
    }

    return $report;
}

// ── The request ──────────────────────────────────────────────────────────────

/**
 * The pg_curl_run() options of a send. Always X-Pinegrap-Install and a
 * User-Agent of Pinegrap/<version>; with the Hostname (2) X-Pinegrap-Site as
 * well. Never X-Pinegrap-Env, Authorization or a cookie. No redirect, 4 s to
 * connect, 20 s in all; the answer's headers are kept for Retry-After. Pure.
 *
 * @param int    $mode       1 or 2
 * @param string $install_id 32 hex
 * @param string $body       pg_problem_report_body()
 * @param string $site       pg_vendor_api_site_value() of the hostname
 * @param string $version    pg_vendor_api_version()
 * @return array
 */
function pg_problem_report_request_options($mode, $install_id, $body, $site, $version)
{
    $headers = array(
        'Accept: application/json, application/problem+json',
        'Content-Type: application/json',
        'X-Pinegrap-Install: ' . $install_id,
    );

    if ((pg_problem_report_mode_value($mode) === 2) && ((string) $site !== '')) {
        $headers[] = 'X-Pinegrap-Site: ' . $site;
    }

    return array(
        'body'             => (string) $body,
        'headers'          => $headers,
        'user_agent'       => ((string) $version !== '') ? 'Pinegrap/' . $version : 'Pinegrap',
        'timeout'          => 20,
        'connect_timeout'  => 4,
        'follow'           => 0,
        'max_size'         => 65536,
        'response_headers' => true,
    );
}

/**
 * The seconds of a Retry-After header in a raw header block: a number of
 * seconds or an HTTP date; a day when there is none or it cannot be read,
 * thirty days at most. Pure.
 *
 * @param string $headers
 * @param int    $now
 * @return int
 */
function pg_problem_report_retry_after($headers, $now)
{
    $wait = 0;

    if (preg_match('/^Retry-After:[ \t]*([^\r\n]*)/mi', (string) $headers, $match) === 1) {
        $value = trim($match[1]);

        if (preg_match('/\A[0-9]{1,10}\z/', $value) === 1) {
            $wait = (int) $value;
        } elseif ($value !== '') {
            $time = strtotime($value);
            $wait = ($time === false) ? 0 : ($time - (int) $now);
        }
    }

    if ($wait <= 0) {
        $wait = PG_PROBLEM_REPORT_DAY;
    }

    return min($wait, 30 * PG_PROBLEM_REPORT_DAY);
}

/**
 * The state after an answer. Pure.
 *
 * 202: sent, Last sent written. 400, 413, 422: refused, this report is not
 * tried again. 429: nothing goes out before Retry-After (a day when absent).
 * Any other status or no answer: failed, tried on the next day's pass.
 *
 * @param array $state  pg_problem_report_state_normalize()
 * @param array $answer pg_curl_run()'s: status (0 for no answer), headers
 * @param int   $now
 * @return array
 */
function pg_problem_report_after_answer(array $state, array $answer, $now)
{
    $state = pg_problem_report_state_normalize($state);
    $now = (int) $now;
    $status = isset($answer['status']) ? (int) $answer['status'] : 0;

    $state['last_try'] = $now;
    $state['last_status'] = $status;
    $state['next_try'] = $now + PG_PROBLEM_REPORT_DAY;

    if ($status === 202) {
        $state['last_result'] = 'sent';
        $state['last_sent'] = $now;
    } elseif (in_array($status, array(400, 413, 422), true)) {
        $state['last_result'] = 'refused';
    } elseif ($status === 429) {
        $state['last_result'] = 'waiting';
        $state['hold_until'] = $now + pg_problem_report_retry_after(isset($answer['headers']) ? $answer['headers'] : '', $now);
        $state['next_try'] = max($state['next_try'], $state['hold_until']);
    } else {
        $state['last_result'] = 'failed';
    }

    return $state;
}

/**
 * Why nothing may be sent now, or '' when a send may go. Pure.
 *
 * @param int   $mode    pg_problem_report_mode()
 * @param bool  $allowed pg_problem_report_allowed()
 * @param array $state   pg_problem_report_state_normalize()
 * @param int   $now
 * @param bool  $daily   true for the daily pass, which also waits for next_try
 * @return string off, hosted, no_id, hold, not_due or ''
 */
function pg_problem_report_blocked($mode, $allowed, array $state, $now, $daily)
{
    if (!$allowed) {
        return 'hosted';
    }

    if (pg_problem_report_mode_value($mode) === 0) {
        return 'off';
    }

    if ($state['install_id'] === '') {
        return 'no_id';
    }

    if ($state['hold_until'] > (int) $now) {
        return 'hold';
    }

    if ($daily && ($state['next_try'] > (int) $now)) {
        return 'not_due';
    }

    return '';
}

/**
 * One send: the report built, cut to fit, posted, and the state written.
 * Tests hand in what a request would ask for itself.
 *
 * @param bool  $daily   the daily pass (waits for next_try)
 * @param array $context (all optional) now; mode (pg_problem_report_mode());
 *                       allowed (pg_problem_report_allowed()); path (the state
 *                       file); report (a built report, else
 *                       pg_problem_report_build()); site; transport
 *                       (function ($method, $url, $options), pg_curl_run()'s
 *                       answer, else pg_curl_run())
 * @return array result (sent, refused, waiting, failed, or the reason of
 *               pg_problem_report_blocked(), or empty, no_address, no_state
 *               when the state file cannot be written), state
 */
function pg_problem_report_send($daily, array $context = array())
{
    $now = isset($context['now']) ? (int) $context['now'] : time();
    $allowed = isset($context['allowed']) ? (bool) $context['allowed'] : pg_problem_report_allowed();
    $mode = $allowed ? (isset($context['mode']) ? pg_problem_report_mode_value($context['mode']) : pg_problem_report_mode()) : 0;
    $path = isset($context['path']) ? (string) $context['path'] : pg_problem_report_state_path();
    $state = pg_problem_report_state_read($path);

    // A site switched on without the card (a hand-written settings text) has no id
    // for its choice yet. An id that cannot be kept is not sent: the next send
    // would make another.
    if (($mode !== 0) && (($state['install_id'] === '') || ($state['id_mode'] !== $mode))) {
        $state = pg_problem_report_state_for_mode($state, $mode, bin2hex(random_bytes(16)));

        if (!pg_problem_report_state_write($state, $path)) {
            return array('result' => 'no_state', 'state' => $state);
        }
    }

    $blocked = pg_problem_report_blocked($mode, $allowed, $state, $now, $daily);

    if ($blocked !== '') {
        return array('result' => $blocked, 'state' => $state);
    }

    $url = pg_vendor_api_url('/reports');

    if ($url === '') {
        return array('result' => 'no_address', 'state' => $state);
    }

    $report = pg_problem_report_fit(isset($context['report']) ? (array) $context['report'] : pg_problem_report_build($now));

    // The next try is written before the call, so a second run of the
    // general job in the same minute finds the day taken. A state file that
    // cannot be written would keep no day at all: every tick of the general
    // job would send again, so nothing is sent.
    $state['next_try'] = $now + PG_PROBLEM_REPORT_DAY;

    if (!pg_problem_report_state_write($state, $path)) {
        return array('result' => 'no_state', 'state' => $state);
    }

    if ($report === null) {
        return array('result' => 'empty', 'state' => $state);
    }

    $site = isset($context['site']) ? (string) $context['site'] : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '');
    $options = pg_problem_report_request_options($mode, $state['install_id'], pg_problem_report_body($report),
        pg_vendor_api_site_value($site), pg_vendor_api_version());

    $answer = isset($context['transport']) ? call_user_func($context['transport'], 'POST', $url, $options) : pg_curl_run('POST', $url, $options);
    $state = pg_problem_report_after_answer($state, is_array($answer) ? $answer : array(), $now);
    pg_problem_report_state_write($state, $path);

    return array('result' => $state['last_result'], 'state' => $state);
}

/**
 * The general job's daily pass: one send a day while the choice is not Off.
 * A tick with nothing due reads one small file.
 *
 * @return void
 */
function pg_problem_report_daily()
{
    if (!pg_problem_report_allowed()) {
        return;
    }

    $state = pg_problem_report_state_read();
    $now = time();

    if (($state['hold_until'] > $now) || ($state['next_try'] > $now)) {
        return;
    }

    pg_problem_report_send(true, array('now' => $now));
}

// ── The card ─────────────────────────────────────────────────────────────────

/**
 * The card's Last sent line. Pure but for lang() and get_absolute_time().
 *
 * @param array $state pg_problem_report_state_normalize()
 * @param int   $now
 * @return string
 */
function pg_problem_report_last_line(array $state, $now)
{
    $when = function ($time) {
        return function_exists('get_absolute_time') ? get_absolute_time(array('timestamp' => $time, 'format' => 'plain_text')) : gmdate('Y-m-d H:i', $time);
    };

    // A clock not yet set when the report went (a server just started) is a
    // time in the first days of 1970: not a day to print.
    $sent = ($state['last_sent'] > 86400 * 365) ? $when($state['last_sent']) : lang('Never');

    if ($state['last_result'] === 'refused') {
        return lang(array('string' => '{var:1}; the last report was refused (HTTP {var:2})', 'vars' => array($sent, $state['last_status'])));
    }

    if (($state['last_result'] === 'waiting') && ($state['hold_until'] > (int) $now)) {
        return lang(array('string' => '{var:1}; Kodpen asked to wait until {var:2}', 'vars' => array($sent, $when($state['hold_until']))));
    }

    if ($state['last_result'] === 'failed') {
        return lang(array('string' => '{var:1}; the last try did not get through, tried again tomorrow', 'vars' => array($sent)));
    }

    return $sent;
}

/**
 * What Send now answers, in one sentence. Pure but for lang().
 *
 * @param string $result pg_problem_report_send()'s result
 * @return array status (success or error), message, summary
 */
function pg_problem_report_send_message($result)
{
    $messages = array(
        'sent'       => array('success', lang('The report was sent.'), lang('Sent')),
        'refused'    => array('error', lang('Kodpen refused the report; it is not sent again.'), lang('Refused')),
        'waiting'    => array('error', lang('Kodpen asked to wait; nothing is sent before the time on the card.'), lang('Waiting')),
        'hold'       => array('error', lang('Kodpen asked to wait; nothing is sent before the time on the card.'), lang('Waiting')),
        'off'        => array('error', lang('The problem report is off.'), lang('Off')),
        'hosted'     => array('error', lang('A problem report is not sent from this site.'), lang('Off')),
        'empty'      => array('error', lang('The report could not be made small enough to send.'), lang('Failed')),
        'no_address' => array('error', lang('There is no Kodpen API address.'), lang('Failed')),
        'no_state'   => array('error', lang('Nothing was sent: data/problem_report.json cannot be written.'), lang('Failed')),
    );

    $message = isset($messages[$result]) ? $messages[$result] : array('error', lang('The report did not get through; it is tried again tomorrow.'), lang('Failed'));

    return array('status' => $message[0], 'message' => $message[1], 'summary' => $message[2]);
}

/**
 * The send on the Problem report card: how the report is sent, with a link
 * to the question under Update Channel (the one place the choice is made, so
 * the two never disagree), and the Last sent line and Send now while the
 * report is on. In hosted and demo mode a line says nothing is sent, and
 * before the upgrade nothing is drawn. Pure but for lang().
 *
 * @param int   $mode    the stored choice
 * @param array $state   pg_problem_report_state_normalize()
 * @param int   $now
 * @param bool  $allowed pg_problem_report_allowed()
 * @param bool  $ready   pg_problem_report_store_ready()
 * @return string HTML, columns of the card's row
 */
function pg_problem_report_send_html($mode, array $state, $now, $allowed, $ready)
{
    if (!$allowed) {
        return '
                    <div class="col-12">
                        <p class="pg-text-meta fg-secondary mb-0">' . h(lang('A problem report is not sent from this site.')) . '</p>
                    </div>';
    }

    if (!$ready) {
        return '';
    }

    $mode = pg_problem_report_mode_value($mode);
    $link = '<a href="#settings/maintenance/pgset-channel">' . h(lang('Update Channel')) . '</a>';
    $html = '
                    <div class="col-12">
                        <p class="pg-text-meta mb-0">' . (($mode === 0)
                            ? lang(array('string' => 'Not sent. It is switched on under {var:1}.', 'vars' => $link))
                            : lang(array('string' => 'Sent as {var:1}, once a day. It is changed under {var:2}.', 'vars' => array(h(($mode === 2) ? lang('With domain') : lang('Anonymous')), $link)))) . '</p>
                    </div>';

    if ($mode === 0) {
        return $html;
    }

    $id = 'pgset_tool_problem_report_send';

    return $html . '
                    <div class="col-12">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div class="pg-text-meta">' . h(lang('Last sent')) . ': <span class="fg-secondary">' . h(pg_problem_report_last_line(pg_problem_report_state_normalize($state), $now)) . '</span></div>
                            <button type="button" class="pg-button pg-button-sm no-submit" id="' . $id . '" data-pg-tool="problem_report_send"'
                                . ' data-busy-label="' . h(lang('Sending')) . '" data-idle-label="' . h(lang('Send now')) . '" data-failed-label="' . h(lang('The report did not get through; it is tried again tomorrow.')) . '">'
                                . '<i class="bi bi-send" aria-hidden="true"></i><span class="pg-btn-label" id="' . $id . '_state">' . h(lang('Send now')) . '</span></button>
                        </div>
                        <div class="pg-text-2 mt-2 d-none" id="' . $id . '_result" role="status"><span id="' . $id . '_message"></span></div>
                    </div>';
}
