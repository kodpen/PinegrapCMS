<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the figures read_watch tells (watch_reads.php). Each is read
 * with the functions of the screen that shows it, so an assistant and the
 * panel never disagree about what is open, stale or stopped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');

// What a figure the site does not keep reads.
define('WS_WATCH_NOT_COUNTED', 'not counted on this site');

/**
 * A time as every read tells it to an assistant (ai_times.php), in the
 * site's zone; null for none.
 *
 * @param int $at unix time
 * @return string|null
 */
function ws_watch_time($at)
{
    return ((int) $at > 0) ? ws_ai_time_in_zone($at) : null;
}

/**
 * A text from outside as one opened record tells it: one line without control
 * characters, e-mail and IP addresses taken out, cut short. Pure.
 *
 * @param mixed $text
 * @return string
 */
function ws_watch_text($text)
{
    $text = mb_check_encoding((string) $text, 'UTF-8') ? (string) $text : mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8');
    $text = trim((string) preg_replace('/[\p{Cc}\p{Cf}\s]+/u', ' ', $text));
    $text = (string) preg_replace('/[^\s@\/<>:]+(?:@|%40)[^\s@\/<>:]+\.[^\s@\/<>:.]+/ui', '[e-mail]', $text);
    $text = (string) preg_replace('/(?<![\d.])(?:\d{1,3}\.){3}\d{1,3}(?![\d.]*\d)/', '[IP]', $text);
    $text = (string) preg_replace_callback('/(?<![\w:])[0-9a-f:]*:[0-9a-f:]*(?:\d{1,3}(?:\.\d{1,3}){3})?(?![\w:])/i', function ($found) {
        return filter_var($found[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '[IP]' : $found[0];
    }, $text);

    return (mb_strlen($text) > WS_WATCH_TEXT) ? rtrim(mb_substr($text, 0, WS_WATCH_TEXT)) . '…' : $text;
}

// ---- Operations alerts -----------------------------------------------------

/**
 * The alerts as the list tells them: those the person may see, each with its
 * code, label, state, time and id, never its text. Pure but for the catalogue.
 *
 * @param array $recent  pg_ops_alert_recent()
 * @param array $facts   pg_ops_alert_facts()
 * @param int   $role
 * @param bool  $shop    ECOMMERCE
 * @return array count, open, state, alerts
 */
function ws_watch_alerts_told($recent, $facts, $role, $shop)
{
    $codes = pg_ops_alert_codes();
    $rows = array();
    $open = 0;

    foreach ((array) $recent as $code => $row) {
        if (!pg_ops_alert_visible($code, $role, $shop)) {
            continue;
        }

        $state = pg_ops_alert_row_state(pg_ops_alert_holds($code, $facts));
        $open += ($state === 'open') ? 1 : 0;
        $rows[] = array(
            'id'    => (int) $row['id'],
            'code'  => (string) $code,
            'label' => (string) $row['label'],
            'tone'  => (string) ($codes[$code]['type'] ?? ''),
            'state' => $state,
            'sent'  => ws_watch_time($row['timestamp']),
        );
    }

    return array(
        'count'  => count($rows),
        'open'   => $open,
        'state'  => ($open > 0) ? 'open' : ($rows ? 'none known open' : 'none sent'),
        'note'   => 'The last alert of each code. "sent" means the site cannot tell whether the problem still holds: say so, do not call it open or solved.',
        'alerts' => $rows,
    );
}

/**
 * The alerts of the period.
 *
 * @param int $days
 * @param int $role
 * @param int $now
 * @return array
 */
function ws_watch_alerts($days, $role, $now)
{
    if (!pg_schema_has('config', 'ops_alerts')) {
        return array('count' => 0, 'state' => WS_WATCH_NOT_COUNTED);
    }

    if (!pg_ops_alerts_enabled()) {
        return array('count' => 0, 'state' => 'off', 'note' => 'Operations alerts are switched off on this site, so nothing watches for them.');
    }

    $recent = pg_ops_alert_recent($days);
    $jobs = pg_cron_health_last_runs();
    $facts = pg_ops_alert_facts($recent, array(
        'backup_age' => pg_backup_age_state(pg_backup_newest()['newest'], $now) !== 'pass',
        'cron'       => ($jobs === null) ? null : (ws_watch_jobs_told(pg_cron_jobs(), $jobs, $now, pg_cron_dispatch_list(), defined('JOB_DISPATCH_ENABLED') && JOB_DISPATCH_ENABLED, pg_cron_inactive_jobs())['stopped'] > 0),
        'base_move'  => pg_base_move_sale_stuck_now(),
    ));

    return array('days' => $days) + ws_watch_alerts_told($recent, $facts, $role, defined('ECOMMERCE') && ECOMMERCE);
}

/**
 * One alert opened: its text, cut short. An alert that names people tells
 * none of them.
 *
 * @param int $id
 * @param int $role
 * @return array
 */
function ws_watch_alert($id, $role)
{
    $result = db_q("SELECT id, order_total AS code, title, timestamp FROM notifications WHERE id = ? AND action = 'ops'", array($id));
    $row = $result ? mysqli_fetch_assoc($result) : null;
    $codes = pg_ops_alert_codes();
    $code = (string) ($row['code'] ?? '');

    if (!$row || !isset($codes[$code]) || !pg_ops_alert_visible($code, $role, defined('ECOMMERCE') && ECOMMERCE)) {
        return array('error' => 'There is no such alert.');
    }

    return array('alert' => array(
        'id'    => (int) $row['id'],
        'code'  => $code,
        'label' => (string) $codes[$code]['label'],
        'sent'  => ws_watch_time($row['timestamp']),
        'text'  => ($code === 'contacts_hot') ? 'It names people, so it is read in the panel only.' : (((string) $row['title'] !== $code) ? ws_watch_text($row['title']) : ''),
    ));
}

// ---- Firewall --------------------------------------------------------------

/**
 * The firewall's counts from its rows by action, rule and category. A ban
 * stands beside the request that earned it, so it is counted on its own, as
 * on the Firewall Log. Pure.
 *
 * @param array  $rows action, rule_id, category, hits
 * @param string $mode waf_mode()
 * @return array
 */
function ws_watch_firewall_told($rows, $mode)
{
    $told = array('blocked' => 0, 'would_block' => 0, 'bans' => 0);
    $by = array();

    foreach ((array) $rows as $row) {
        foreach (array_keys($told) as $group) {
            if (!in_array((string) $row['action'], pg_waf_log_list_request_actions($group), true)) {
                continue;
            }

            $told[$group] += (int) $row['hits'];
            $key = $row['rule_id'] . '|' . $row['category'];
            $by[$key] = $by[$key] ?? array('rule' => (string) $row['rule_id'], 'category' => (string) $row['category'], 'blocked' => 0, 'would_block' => 0, 'bans' => 0);
            $by[$key][$group] += (int) $row['hits'];
        }
    }

    $weight = function ($one) {
        return $one['blocked'] + $one['would_block'] + $one['bans'];
    };

    uasort($by, function ($a, $b) use ($weight) {
        return ($weight($b) <=> $weight($a)) ?: strcmp($a['rule'] . '|' . $a['category'], $b['rule'] . '|' . $b['category']);
    });

    return array(
        'state'   => (string) $mode,
        'verdict' => WS_WATCH_NOT_COUNTED,
        'note'    => 'state is the firewall\'s mode: off, monitor (records what it would block, refuses nothing) or block. The site gives no verdict on these counts.',
    ) + $told + array('rules_count' => count($by), 'rules' => array_values(array_slice($by, 0, WS_WATCH_ROWS)));
}

/**
 * The firewall's counts of the period.
 *
 * @param int $days
 * @param int $now
 * @return array
 */
function ws_watch_firewall($days, $now)
{
    $mode = function_exists('waf_mode') ? waf_mode() : 'off';

    if (!pg_schema_has('waf_log')) {
        return array('state' => $mode, 'verdict' => WS_WATCH_NOT_COUNTED, 'note' => 'The firewall keeps no log on this site.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/waf_log_list.php');

    $result = db_q("SELECT action, rule_id, category, SUM(hit_count) AS hits FROM waf_log WHERE log_timestamp >= ? GROUP BY action, rule_id, category", array($now - ($days * 86400)));

    return $result ? array('days' => $days) + ws_watch_firewall_told(mysqli_fetch_items($result), $mode) : array('error' => 'The firewall\'s log could not be read now. Say so; do not take it for zero.');
}

// ---- Backups ---------------------------------------------------------------

/**
 * The backups as System Status judges them. Pure but for the age rule.
 *
 * @param array $found  pg_backup_newest(): count, newest
 * @param bool  $off    the automatic backup is switched off
 * @param bool  $remote a copy is sent to another place
 * @param bool  $failed the last such copy failed
 * @param int   $now
 * @return array
 */
function ws_watch_backup_told($found, $off, $remote, $failed, $now)
{
    $state = pg_backup_age_state($found['newest'], $now);
    $reading = pg_system_status_backup_reading($state, $off, $failed);

    return array(
        'count'       => (int) $found['count'],
        'state'       => $state,
        'verdict'     => (string) $reading['message'],
        'last_backup' => ws_watch_time($found['newest']),
        'age_days'    => ((int) $found['newest'] > 0) ? (int) floor(max(0, $now - (int) $found['newest']) / 86400) : null,
        'automatic'   => $off ? 'off' : 'on',
        'remote_copy' => !$remote ? 'none set' : ($failed ? 'the last copy failed' : 'no failure recorded'),
        'note'        => 'state: pass, warn (more than a month old) or fail (no backup at all).',
    );
}

/**
 * The backups now.
 *
 * @param int $now
 * @return array
 */
function ws_watch_backup($now)
{
    $settings = pg_backup_settings_ready() ? pg_backup_settings() : array();
    $remote = ((string) ($settings['backup_remote_type'] ?? '') !== '');

    return ws_watch_backup_told(
        pg_backup_newest(),
        defined('SOFTWARE_AUTO_BACKUP') && (SOFTWARE_AUTO_BACKUP == false),
        $remote,
        $remote && ((string) ($settings['backup_remote_error'] ?? '') !== ''),
        $now
    );
}

// ---- Missing pages ---------------------------------------------------------

/**
 * What answers an address of the 404 log now, in a word; '' while nothing
 * does. A binned link, a link whose page is gone and a language directory
 * still answer "not found". Pure.
 *
 * @param array|null $answer pg_not_found_log_answers() of the name
 * @return string
 */
function ws_watch_missing_answer($answer)
{
    $words = array('redirect' => 'short link', 'pattern' => 'short link', 'page' => 'page', 'file' => 'file');

    return $words[(string) ($answer['state'] ?? '')] ?? '';
}

/**
 * The missing pages of the period: counts, and the most asked ones by id
 * without their address.
 *
 * @param int $days
 * @param int $now
 * @return array
 */
function ws_watch_missing_list($days, $now)
{
    if (!pg_not_found_log_ready()) {
        return array('count' => 0, 'state' => WS_WATCH_NOT_COUNTED);
    }

    $since = $now - ($days * 86400);
    $counted = db_q("SELECT COUNT(*) AS asked, COALESCE(SUM(first_seen >= ?), 0) AS fresh, COALESCE(SUM(hit_count > crawler_hits), 0) AS visitors, COALESCE(SUM(crawler_hits > 0), 0) AS crawlers FROM not_found_log WHERE last_seen >= ?", array($since, $since));
    $listed = db_q(pg_not_found_log_page_sql('hits', $since, null, WS_WATCH_ROWS, $now));

    if (!$counted || !$listed) {
        return array('error' => 'The 404 log could not be read now. Say so; do not take it for zero.');
    }

    $counts = mysqli_fetch_assoc($counted);
    $rows = mysqli_fetch_items($listed);
    $answers = pg_not_found_log_answers(array_column($rows, 'path'));

    return array(
        'days'                   => $days,
        'count'                  => (int) $counts['asked'],
        'new'                    => (int) $counts['fresh'],
        'asked_by_visitors'      => (int) $counts['visitors'],
        'asked_by_crawlers'      => (int) $counts['crawlers'],
        'requests_in_the_period' => WS_WATCH_NOT_COUNTED,
        'state'                  => ((int) $counts['asked'] > 0) ? 'some' : 'none',
        'verdict'                => WS_WATCH_NOT_COUNTED,
        'note'                   => 'count is addresses asked for in the period, new those first asked for in it. requests of a row run from first_seen, not from the period\'s start. answered_by names what answers the address now; null still answers "not found". The most asked are listed.',
        'addresses'              => array_map(function ($row) use ($answers) {
            return array(
                'id'               => (int) $row['id'],
                'requests'         => (int) $row['hit_count'],
                'crawler_requests' => (int) $row['crawler_hits'],
                'first_seen'       => ws_watch_time($row['first_seen']),
                'last_seen'        => ws_watch_time($row['last_seen']),
                'answered_by'      => ws_watch_missing_answer($answers[(string) $row['path']] ?? null) ?: null,
            );
        }, $rows),
    );
}

/**
 * One missing page opened: its address and the host it was asked from.
 *
 * @param int $id
 * @param int $now
 * @return array
 */
function ws_watch_missing($id, $now)
{
    $result = pg_not_found_log_ready() ? db_q("SELECT id, path, referrer, hit_count, crawler_hits, first_seen, last_seen FROM not_found_log WHERE id = ? AND last_seen >= ?", array($id, pg_not_found_log_since($now))) : false;
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!$row) {
        return array('error' => 'There is no such address in the 404 log.');
    }

    $path = (string) $row['path'];

    return array('address' => array(
        'id'               => (int) $row['id'],
        'asked_for'        => ws_watch_text('/' . $path),
        'came_from'        => ws_watch_text(parse_url((string) $row['referrer'], PHP_URL_HOST) ?: '') ?: null,
        'requests'         => (int) $row['hit_count'],
        'crawler_requests' => (int) $row['crawler_hits'],
        'first_seen'       => ws_watch_time($row['first_seen']),
        'last_seen'        => ws_watch_time($row['last_seen']),
        'answered_by'      => ws_watch_missing_answer(pg_not_found_log_answers(array($path))[$path] ?? null) ?: null,
    ));
}

// ---- Scheduled jobs --------------------------------------------------------

/**
 * The jobs as the Scheduled Tasks check reads them. A run that failed is
 * kept nowhere: only a job's last finish is. Pure.
 *
 * @param array $jobs        pg_cron_jobs()
 * @param array $runs        pg_cron_health_last_runs()
 * @param int   $now
 * @param array $dispatched  pg_cron_dispatch_list()
 * @param bool  $dispatching JOB_DISPATCH_ENABLED
 * @param array $inactive    pg_cron_inactive_jobs()
 * @return array
 */
function ws_watch_jobs_told($jobs, $runs, $now, $dispatched, $dispatching, $inactive)
{
    $counts = array('ok' => 0, 'stopped' => 0, 'never' => 0, 'off' => 0);
    $rows = array();

    foreach ($jobs as $key => $job) {
        $last = (int) ($runs[$key] ?? 0);
        $state = pg_system_status_cron_state($last, (int) $job['stale_after'], $now, pg_ops_cron_expected($key, $job, $dispatched, $dispatching, $inactive));
        $counts[$state]++;

        if ($state === 'stopped') {
            $rows[] = array('id' => (string) $key, 'label' => (string) $job['label'], 'last_finished' => ws_watch_time($last));
        }
    }

    return array(
        'count'       => count($jobs),
        'state'       => ($counts['stopped'] > 0) ? 'stopped' : 'ok',
        'running'     => $counts['ok'],
        'stopped'     => $counts['stopped'],
        'never_ran'   => $counts['never'],
        'off'         => $counts['off'],
        'failed_runs' => WS_WATCH_NOT_COUNTED,
        'note'        => 'stopped: a job somebody expects has not finished within its limit. A job that never ran is no failure. All jobs wait on the general job (id job).',
        'jobs'        => $rows,
    );
}

/**
 * The jobs now, with the part the general job's last run ended in.
 *
 * @param int $now
 * @return array
 */
function ws_watch_jobs_now($now)
{
    $runs = pg_cron_health_last_runs();

    if ($runs === null) {
        return array('count' => 0, 'state' => WS_WATCH_NOT_COUNTED);
    }

    $stop = pg_job_stop_now();

    return ws_watch_jobs_told(pg_cron_jobs(), $runs, $now, pg_cron_dispatch_list(), defined('JOB_DISPATCH_ENABLED') && JOB_DISPATCH_ENABLED, pg_cron_inactive_jobs())
        + array('general_job_ended_in' => ($stop === null) ? null : (string) $stop['part']);
}

/**
 * One job opened: when it finished last and, for the general job, where and
 * why its last run ended.
 *
 * @param string $key
 * @param int    $now
 * @return array
 */
function ws_watch_job($key, $now)
{
    $jobs = pg_cron_jobs();

    if (!isset($jobs[$key])) {
        return array('error' => 'There is no such job.');
    }

    $stop = ($key === 'job') ? pg_job_stop_now() : null;

    return array('job' => array(
        'id'            => $key,
        'label'         => (string) $jobs[$key]['label'],
        'last_finished' => ws_watch_time((pg_cron_health_last_runs() ?? array())[$key] ?? 0),
        'ended'         => ($stop === null) ? null : ws_watch_text(pg_job_stop_text($stop)),
    ));
}

// ---- Sign-ins --------------------------------------------------------------

/**
 * The Site Log's sentences about a sign-in, by what each is counted as. A
 * sentence that names an account, a provider or an address holds a
 * placeholder there. Pure.
 *
 * @return array successful => sentences, locks => sentences, refused =>
 *               (reason => sentences)
 */
function ws_watch_sign_in_sentences()
{
    return array(
        // pg_sign_in_log_text() writes these.
        'successful' => array(
            'user signed in with a password',
            'user signed in with {var:1} and two-step verification ({var:2})',
            'user signed in by a remembered browser',
            'user signed in with {var:1}',
            'user signed in with a passkey ({var:1})',
            'User set password and was automatically logged in.',
            'user signed in after clearing older devices',
            'user opened an account and was signed in',
            'user was auto-logged in by custom form auto-registration',
            'user was auto-logged in by order auto-registration',
            'user signed in from the last screen of the installation',
            'user signed in',
        ),
        'locks' => array('sign-in locked for {var:1} after {var:2} failed attempts'),
        'refused' => array(
            'wrong password' => array('access denied (password invalid) (email or username: {var:1})'),
            'unknown account' => array('access denied (email or username invalid: {var:1})'),
            'wrong password or account, from a device' => array('access denied from a device (email or username: {var:1})'),
            'two-step code not accepted' => array(
                'access denied (two-step code invalid)',
                'access denied (sign-in code sent by SMS not accepted)',
                'access denied from a device (two-step code invalid)',
            ),
            'too many two-step attempts' => array('access denied (too many two-step verification attempts)'),
            'two-step verification not possible on the device' => array(
                'access denied from a device (two-step verification by passkey only)',
                'access denied from a device (two-step verification not set up)',
            ),
            'passkey not accepted' => array('access denied (passkey not accepted: {var:1})'),
            'blocked e-mail address' => array(
                'sign-in refused because the email address is blocked ({var:1})',
                'remembered sign-in refused because the email address is blocked',
            ),
            'device limit reached' => array('sign-in refused because the account is at its device limit ({var:1})'),
            'sign-in with a provider' => array(
                '{var:1} sign-in refused: {var:2}',
                '{var:1} sign-in failed: the private key could not sign',
                '{var:1} sign-in refused: the e-mail address is too long to open an account with ({var:2})',
                'sign-in refused: no sign-in started in this browser session was waiting for the answer',
            ),
        ),
    );
}

/**
 * The patterns a Site Log line is recognised by: each sentence in every
 * language the log may have been written in, whole from its first character
 * to its last. What stands in a placeholder may be a visitor's words, so the
 * pattern with the longest fixed beginning is asked first and a line is
 * counted once. Pure but for the language files.
 *
 * @return array[] like, as (successful, locks or a reason)
 */
function ws_watch_sign_in_patterns()
{
    $sentences = ws_watch_sign_in_sentences();
    $patterns = array();

    foreach (array('successful' => $sentences['successful'], 'locks' => $sentences['locks']) + $sentences['refused'] as $as => $texts) {
        foreach ($texts as $text) {
            foreach (pg_lang_wordings($text) as $wording) {
                $parts = preg_split('/\{var:\d+\}/', $wording);
                $like = implode('%', array_map('escape_like', $parts));
                $patterns[$like] = $patterns[$like] ?? array('like' => $like, 'as' => (string) $as, 'fixed' => strlen($parts[0]), 'words' => strlen(implode('', $parts)));
            }
        }
    }

    usort($patterns, function ($a, $b) {
        return ($b['fixed'] <=> $a['fixed']) ?: (($b['words'] <=> $a['words']) ?: strcmp($a['like'], $b['like']));
    });

    return $patterns;
}

/**
 * The sign-ins as counts. Pure.
 *
 * @param array $counts what a line was counted as => lines
 * @param bool  $lock   failed attempts lock a sign-in on this site
 * @return array
 */
function ws_watch_sign_ins_told($counts, $lock)
{
    $refused = array();

    foreach (array_keys(ws_watch_sign_in_sentences()['refused']) as $reason) {
        if ((int) ($counts[$reason] ?? 0) > 0) {
            $refused[$reason] = (int) $counts[$reason];
        }
    }

    arsort($refused);
    $locks = (int) ($counts['locks'] ?? 0);

    return array(
        'state'                  => ($locks > 0) ? 'sign-ins were locked' : ($refused ? 'some refused' : 'none refused'),
        'verdict'                => WS_WATCH_NOT_COUNTED,
        'successful'             => (int) ($counts['successful'] ?? 0),
        'refused'                => array_sum($refused),
        'refused_by_reason'      => $refused,
        'locks'                  => $locks,
        'lock_after_failures'    => $lock ? 'on' : 'off',
        'refused_while_locked'   => WS_WATCH_NOT_COUNTED,
        'note'                   => 'Counted from the Site Log, which names each of them: who it was is read there, not here. The site gives no verdict on these counts.',
    );
}

/**
 * The sign-ins of the period.
 *
 * @param int $days
 * @param int $now
 * @return array
 */
function ws_watch_sign_ins($days, $now)
{
    $since = $now - ($days * 86400);
    $cases = '';
    $values = array();

    foreach (ws_watch_sign_in_patterns() as $pattern) {
        // A line of a sign-in that succeeded always names its account.
        $cases .= ' WHEN log_description LIKE ?' . (($pattern['as'] === 'successful') ? " AND log_user NOT IN ('', 'UNKNOWN')" : '') . ' THEN ?';
        $values[] = $pattern['like'];
        $values[] = $pattern['as'];
    }

    $values[] = $since;
    $result = db_q("SELECT counted, COUNT(*) AS lines_count FROM (SELECT CASE" . $cases . " ELSE '' END AS counted FROM log WHERE log_timestamp >= ?) AS sign_ins WHERE counted <> '' GROUP BY counted", $values);
    $first = $result ? db_q('SELECT MIN(log_timestamp) AS first_line FROM log') : false;

    if (!$first) {
        return array('error' => 'The Site Log could not be read now. Say so; do not take it for zero.');
    }

    $from = (int) (mysqli_fetch_assoc($first)['first_line'] ?? 0);

    // A log that was emptied, or a new site's, does not cover the period.
    return array('days' => $days, 'records_from' => (($from === 0) || ($from > $since)) ? ws_watch_time($from) : ws_watch_time($since))
        + ws_watch_sign_ins_told(array_column(mysqli_fetch_items($result), 'lines_count', 'counted'), pg_login_throttle_enabled());
}

// ---- File integrity --------------------------------------------------------

/**
 * The file names a Site Log line of the integrity check holds. Pure but for
 * the language files.
 *
 * @param mixed $line
 * @return string[]|null null for a line of another kind
 */
function ws_watch_integrity_line($line)
{
    foreach (pg_lang_wordings('Tampered or missing files detected: {var:1}') as $wording) {
        list($before, $after) = explode('{var:1}', $wording, 2) + array('', '');

        if (($before !== '') && preg_match('/^' . preg_quote($before, '/') . '(.*)' . preg_quote($after, '/') . '$/s', (string) $line, $found)) {
            return array_values(array_filter(array_map('trim', explode(', ', $found[1])), 'strlen'));
        }
    }

    return null;
}

/**
 * The check's last result as System Status words it. Pure.
 *
 * @param string     $result  the kept result, '' for none
 * @param int        $checked when, 0 for never
 * @param bool       $off     development mode, in which nothing is checked
 * @param array|null $line    id and names of the Site Log line, null for none
 * @return array
 */
function ws_watch_integrity_told($result, $checked, $off, $line)
{
    $words = array(
        'success'                      => array('intact', 'All files are intact.'),
        'missing_or_tampered_files'    => array('changed', 'Warning: Missing or tampered files detected!'),
        'unable_to_fetch_reference'    => array('not known', 'The integrity reference for this version could not be retrieved from GitHub. The version may not be released yet, or GitHub may be unreachable from this server.'),
        'unable_to_resolve_directory'  => array('not known', 'Unable to resolve directory for file integrity check.'),
    );

    if ($off) {
        return array(
            'state'      => 'off',
            'verdict'    => 'This feature cannot be used in development mode. For security, disable development mode if it is not required.',
            'last_check' => ws_watch_time($checked),
        );
    }

    if (($checked < 1) || ($result === '')) {
        return array('state' => 'never checked', 'verdict' => WS_WATCH_NOT_COUNTED, 'last_check' => null, 'note' => 'The site has not checked its files yet, so say neither that they are intact nor that they changed.');
    }

    $told = array(
        'state'      => $words[$result][0] ?? 'not known',
        'verdict'    => $words[$result][1] ?? WS_WATCH_NOT_COUNTED,
        'last_check' => ws_watch_time($checked),
    );

    if ($result !== 'missing_or_tampered_files') {
        return $told;
    }

    if ($line === null) {
        return $told + array('files' => WS_WATCH_NOT_COUNTED, 'id' => null);
    }

    $missing = count(preg_grep('/ \(missing\)$/', $line['names']));

    return $told + array('files' => count($line['names']), 'changed' => count($line['names']) - $missing, 'missing' => $missing, 'id' => $line['id']);
}

/**
 * The integrity check's last result. The check itself hashes the site's files
 * and may ask GitHub, so it is never called: its kept answer is read.
 *
 * @return array
 */
function ws_watch_integrity()
{
    // Its one reader of the kept answer.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report.php');

    $kept = pg_problem_report_source_integrity(0, 0);
    $checked = (int) strtotime($kept['checked']);
    $line = null;

    if ($kept['result'] === 'missing_or_tampered_files') {
        // The check writes its line right after it kept its answer, with the
        // database's clock.
        $result = db_q("SELECT log_id, log_description FROM log WHERE log_timestamp >= ? AND log_user = 'SYSTEM' ORDER BY log_timestamp, log_id LIMIT 200", array($checked - 60));

        foreach ($result ? mysqli_fetch_items($result) : array() as $row) {
            $names = ws_watch_integrity_line($row['log_description']);

            if ($names !== null) {
                $line = array('id' => (int) $row['log_id'], 'names' => $names);
                break;
            }
        }
    }

    return ws_watch_integrity_told($kept['result'], $checked, pg_development_mode(), $line);
}

/**
 * The files one check found, opened: their names, cut short, never what they
 * hold.
 *
 * @param int $id
 * @return array
 */
function ws_watch_integrity_files($id)
{
    $result = db_q("SELECT log_id, log_description, log_timestamp FROM log WHERE log_id = ? AND log_user = 'SYSTEM'", array($id));
    $row = $result ? mysqli_fetch_assoc($result) : null;
    $names = $row ? ws_watch_integrity_line($row['log_description']) : null;

    if ($names === null) {
        return array('error' => 'There is no such record of the integrity check.');
    }

    return array('check' => array(
        'id'    => (int) $row['log_id'],
        'at'    => ws_watch_time($row['log_timestamp']),
        'files' => count($names),
        'names' => ws_watch_text(implode(', ', $names)),
    ));
}

// ---- Software update -------------------------------------------------------

/**
 * The update state as System Status words it. Pure.
 *
 * @param string $state    pg_update_check_state()
 * @param int    $asked    the last check, 0 for never
 * @param int    $answered the last answer, 0 for none
 * @param string $warning  pg_update_one_signature_warning()
 * @return array
 */
function ws_watch_update_told($state, $asked, $answered, $warning)
{
    $words = array(
        'available' => 'A software update is available.',
        'off'       => 'Update checks are turned off in data/config.php (SOFTWARE_UPDATE_CHECK), so it is not known whether an update is waiting.',
        'never'     => 'The software has never been checked for updates, so it is not known whether one is waiting.',
        'failed'    => 'The last update check got no answer from the update server, so it is not known whether an update is waiting. The Site Log has the reason.',
        'stale'     => 'The last answer of the update server is more than a week old, so it is not known whether an update is waiting.',
        'current'   => 'The software is up to date.',
    );

    return array(
        'state'             => (string) $state,
        'verdict'           => $words[$state] ?? WS_WATCH_NOT_COUNTED,
        'installed_version' => defined('VERSION') ? (string) VERSION : null,
        'waiting_version'   => WS_WATCH_NOT_COUNTED,
        'last_check'        => ws_watch_time($asked),
        'last_answer'       => ws_watch_time($answered),
    ) + (($warning !== '') ? array('warning' => (string) $warning) : array());
}

/**
 * The update state now, by what the site keeps of its last check.
 *
 * @param int $now
 * @return array
 */
function ws_watch_update($now)
{
    $asked = defined('LAST_SOFTWARE_UPDATE_CHECK_TIMESTAMP') ? (int) LAST_SOFTWARE_UPDATE_CHECK_TIMESTAMP : 0;
    $answered = pg_update_check_last_answer();
    $state = pg_update_check_state(
        defined('SOFTWARE_UPDATE_AVAILABLE') && SOFTWARE_UPDATE_AVAILABLE,
        !(defined('SOFTWARE_UPDATE_CHECK') && (SOFTWARE_UPDATE_CHECK != true)),
        $asked,
        $answered,
        $now
    );

    return ws_watch_update_told($state, $asked, $answered, pg_update_one_signature_warning());
}
