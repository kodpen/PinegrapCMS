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
