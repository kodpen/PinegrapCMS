<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's summary by e-mail (site_keeper_report.php):
 * what each duty did, what was not done and why, the refusals and what the
 * month cost, daily or weekly, and the one mail of the trial week's last day.
 * Every figure is counted from the site's own rows, never taken from an
 * assistant's text. Nothing here runs by itself; its caller loads what
 * site_keeper_report.php asks for, that file and this one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The row of config_text that keeps what was told, and until when. */
define('WS_KEEPER_TOLD_ROW', 'ws_site_keeper_told');

/**
 * The last moment at or before $now a summary was due, by the site's clock.
 * Pure.
 *
 * @param array  $report ws_keeper_report()
 * @param string $zone
 * @param int    $now
 * @return int unix time
 */
function ws_keeper_summary_slot($report, $zone, $now)
{
    $day = new DateTime('@' . (int) $now);
    $day->setTimezone(pg_timezone_object($zone));
    $step = ($report['every'] === 'daily') ? 1 : 7;
    $back = ($step === 1) ? 0 : (((int) $day->format('N') - $report['day'] + 7) % 7);
    $day->modify('-' . $back . ' days')->setTime($report['hour'], 0);

    if ($day->getTimestamp() > (int) $now) {
        $day->modify('-' . $step . ' days')->setTime($report['hour'], 0);
    }

    return $day->getTimestamp();
}

/**
 * The figures of a duty that did nothing in the period. Pure.
 *
 * @return array one duty's row of ws_keeper_figures()
 */
function ws_keeper_figures_none()
{
    return array('runs' => 0, 'ended' => 0, 'changes' => 0, 'waits' => 0, 'refused' => 0, 'tokens' => 0, 'reasons' => array(), 'flow_id' => 0);
}

/**
 * What the keeper's runs did, counted from the site's rows, by duty: the runs
 * that began in a period, what those that ended in it did, and what still
 * waits for a person now. "runs" are the runs that began, those that still
 * wait among them, so nothing is added to it; "ended" those that ended, a run
 * that began before the period too, and what a run spent and changed goes by it.
 *
 * @param int $actor the keeper's number
 * @param int $from  first second counted
 * @param int $to    first second not counted
 * @return array duty key => runs, ended, changes, waits, refused, tokens, reasons
 *               (code => count), flow_id
 */
function ws_keeper_figures($actor, $from, $to)
{
    $mine = "j.actor_id = '" . (int) $actor . "' AND j.trial = 0";
    $ended = $mine . " AND j.finished_at >= '" . (int) $from . "' AND j.finished_at < '" . (int) $to . "'";
    // Written by ws_assist_log_line(): a title that holds these words has its
    // quotes escaped there and is not counted.
    $times = function ($words) {
        return "(LENGTH(COALESCE(j.log, '')) - LENGTH(REPLACE(COALESCE(j.log, ''), '" . $words . "', ''))) / " . strlen($words);
    };
    $out = array();
    $duty = function ($row) use (&$out) {
        $key = (strpos((string) $row['node_id'], 'd_') === 0) ? substr((string) $row['node_id'], 2) : (string) $row['node_id'];
        $out += array($key => ws_keeper_figures_none());

        return $key;
    };

    foreach ((array) db_items("SELECT j.node_id, COUNT(*) AS ended, SUM(j.applied) AS changes, SUM(j.tokens_in + j.tokens_out) AS tokens, MAX(j.flow_id) AS flow_id,
            SUM(" . $times('"kind":"refused"') . " + " . $times('"refused":"not_listed"') . ") AS refused, SUM(" . $times('"why":"keeper_replaced"') . ") AS replaced, SUM(" . $times('"why":"unread"') . ") AS unread, SUM(" . $times('"why":"unsaid"') . ") AS unsaid, SUM(" . $times('"cause":"not_verified"') . ") AS not_verified,
            SUM(CASE WHEN j.outcome = 'failed' AND COALESCE(j.config, '') NOT LIKE '%\"failed_by\":\"provider\"%' AND COALESCE(j.config, '') NOT LIKE '%\"failed_by\":\"server\"%' THEN 1 ELSE 0 END) AS failed, SUM(CASE WHEN j.outcome IN ('failed', 'partial') AND j.config LIKE '%\"failed_by\":\"provider\"%' THEN 1 ELSE 0 END) AS unanswered, SUM(CASE WHEN j.outcome IN ('failed', 'partial') AND j.config LIKE '%\"failed_by\":\"server\"%' THEN 1 ELSE 0 END) AS server_cut, SUM(CASE WHEN j.outcome = 'rejected' AND EXISTS (SELECT 1 FROM ws_ai_changes c WHERE c.assist_job_id = j.id AND c.status = 'dismissed' AND c.decided_by > 0) THEN 1 ELSE 0 END) AS rejected
        FROM ws_assist_jobs j WHERE " . $ended . " GROUP BY j.node_id") as $row) {
        $key = $duty($row);

        foreach (array('ended', 'changes', 'tokens', 'flow_id', 'refused') as $name) {
            $out[$key][$name] = (int) round((float) $row[$name]);
        }

        $out[$key]['reasons'] = array_filter(array('outside' => $out[$key]['refused'] - (int) round((float) $row['unread']) - (int) round((float) $row['unsaid']),
            'unread' => (int) round((float) $row['unread']), 'unsaid' => (int) round((float) $row['unsaid']), 'replaced' => (int) round((float) $row['replaced']), 'failed' => (int) $row['failed'], 'unanswered' => (int) $row['unanswered'], 'server' => (int) $row['server_cut'], 'rejected' => (int) $row['rejected'], 'not_verified' => (int) round((float) $row['not_verified'])));
    }

    foreach ((array) db_items("SELECT j.node_id, COUNT(*) AS runs, MAX(j.flow_id) AS flow_id FROM ws_assist_jobs j
        WHERE " . $mine . " AND j.started_at >= '" . max(1, (int) $from) . "' AND j.started_at < '" . (int) $to . "' GROUP BY j.node_id") as $row) {
        $key = $duty($row);
        $out[$key]['runs'] = (int) $row['runs'];
        $out[$key]['flow_id'] = (int) $row['flow_id'];
    }

    // Why a run ended before its work did stands in one of its last lines.
    foreach ((array) db_items("SELECT j.node_id, SUBSTR(j.log, GREATEST(1, CHAR_LENGTH(j.log) - 3999)) AS log FROM ws_assist_jobs j
        WHERE " . $ended . " AND (j.outcome = 'partial' OR j.status = 'stopped') AND COALESCE(j.config, '') NOT LIKE '%\"failed_by\":\"provider\"%' AND COALESCE(j.config, '') NOT LIKE '%\"failed_by\":\"server\"%' ORDER BY j.id DESC LIMIT 1000") as $row) {
        $key = $duty($row);
        $why = 'cut';

        foreach (ws_assist_log_lines((string) $row['log']) as $line) {
            $why = ($line['kind'] === 'stopped') ? (string) ($line['values']['why'] ?? 'cut') . (isset($line['values']['of']) ? ':' . $line['values']['of'] : '') : $why;
        }

        $out[$key]['reasons'][$why] = ($out[$key]['reasons'][$why] ?? 0) + 1;
    }

    foreach ((array) db_items("SELECT j.node_id, COUNT(*) AS waits FROM ws_assist_jobs j INNER JOIN ws_ai_changes c ON c.assist_job_id = j.id
        WHERE " . $mine . " AND j.status IN ('running', 'waiting') AND c.status = 'pending' GROUP BY j.node_id") as $row) {
        $out[$duty($row)]['waits'] = (int) $row['waits'];
    }

    return $out;
}

/**
 * When the keeper was first allowed something. A changed plan moves the
 * row's own date, and what ran before the change is still to be told. Pure.
 *
 * @param array $keeper ws_site_keeper()
 * @return int unix time, 0 while nothing was allowed
 */
function ws_keeper_allowed_since($keeper)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $since = (int) $keeper['allowed_at'];

    foreach (ws_keeper_permission($keeper)['history'] as $entry) {
        $since = (($entry['code'] === 'allowed') && ($entry['at'] > 0)) ? min($since, $entry['at']) : $since;
    }

    return $since;
}

/**
 * What the month cost so far against the plan's estimate, in tokens.
 *
 * @param array  $keeper ws_site_keeper()
 * @param int    $actor  the keeper's number
 * @param string $zone
 * @param int    $now
 * @return array used, expected (0 when the plan holds no estimate)
 */
function ws_keeper_month($keeper, $actor, $zone, $now)
{
    $first = new DateTime('@' . (int) $now);
    $first->setTimezone(pg_timezone_object($zone));
    $first->modify('first day of this month')->setTime(0, 0);
    $from = max($first->getTimestamp(), ws_keeper_allowed_since($keeper));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $plan = ws_keeper_permission($keeper)['allowed'];

    return array(
        'used'     => (int) db_value("SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_assist_jobs WHERE actor_id = '" . (int) $actor . "' AND trial = 0 AND started_at >= '" . $first->getTimestamp() . "'"),
        'expected' => ($plan !== null) ? (int) $plan['tokens_day'] * max(1, (int) ceil(((int) $now - $from) / 86400)) : 0,
    );
}

/**
 * Why something was not done, from its code. Pure but for lang().
 *
 * @param string $code  a ceiling of records or calls names itself: "ceiling:records"
 * @return string
 */
function ws_keeper_reason($code)
{
    $own = array(
        'outside'  => lang('Outside the permission'),
        'unread'   => lang('Not read in this run'),
        'not_verified' => lang('No cause could be seen'),
        'unsaid'   => lang('Sentences not verified'),
        'failed'   => lang('The duty could not finish'),
        'unanswered' => lang('The assistant did not answer'),
        'server' => lang('The server ended the work before the assistant could answer'),
        'rejected' => lang('A person said no'),
        'replaced' => lang('A person changed it since, so it was only proposed'),
    );

    // The work card says the others: time, changes, tokens, budget, steps...
    list($why, $of) = explode(':', (string) $code . ':');

    return $own[$code] ?? rtrim(ws_assist_card_stop_reason(array(array('kind' => 'stopped', 'values' => array('why' => $why, 'of' => $of)))), '.');
}

/**
 * The parts of a summary: one a duty, then the month. Pure but for lang().
 *
 * @param array $figures ws_keeper_figures()
 * @param array $names   duty key => name; a duty here without a run did not run
 * @param array $month   ws_keeper_month()
 * @param array $guesses duty key => the tokens a run the person was shown
 * @param array $cuts    ws_keeper_cut_often()
 * @param array $book    ws_keeper_notebook_figures(), none for no notebook
 * @param int   $dropped ws_site_keeper_wakes_dropped()
 * @return array[] ws_keeper_report_html()'s parts
 */
function ws_keeper_summary_parts($figures, $names, $month, $guesses = array(), $cuts = array(), $book = array(), $dropped = 0)
{
    $parts = array();
    $figure = function ($label, $number) {
        return $label . ': ' . pg_format_number((int) $number, 0);
    };

    foreach ($names + array_fill_keys(array_keys($figures), '') as $key => $name) {
        $did = $figures[$key] ?? null;
        $lines = array();

        if (($did === null) || (($did['runs'] < 1) && ($did['ended'] < 1) && empty($did['published']) && empty($did['pages']) && empty($did['changed']))) {
            $lines[] = lang('Did not run');
        } elseif (($did['runs'] > 0) || ($did['ended'] > 0)) {
            $lines[] = $figure(lang('Runs'), $did['runs']) . ' · ' . $figure(lang('Changes'), $did['changes']) . ' · ' . $figure(lang('Tokens'), $did['tokens']);
        }

        if (!empty($did['published'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');
            $lines = array_merge($lines, ws_keeper_made_said($did['published']));
        }

        if (!empty($did['pages'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
            $lines[] = ws_keeper_pages_said($did['pages'], $did['called'] ?? array());
        }

        if (!empty($did['changed'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_changed_told.php');
            $lines = array_merge($lines, ws_keeper_changes_said($did['changed']));
        }

        $average = (($did !== null) && ($did['ended'] > 0)) ? (int) round($did['tokens'] / $did['ended']) : 0;

        if (isset($cuts[$key])) {
            $lines[] = lang(array('string' => 'Cut at its ceiling in {var:1} of its {var:2} runs of the last seven days: planned with {var:3} tokens a run, it spent {var:4} on average. It wants a larger figure or a narrower job.',
                'vars' => array(pg_format_number($cuts[$key]['cut'], 0), pg_format_number($cuts[$key]['runs'], 0), pg_format_number((int) ($guesses[$key] ?? 0), 0), pg_format_number($cuts[$key]['tokens'], 0))));
        } elseif (((int) ($guesses[$key] ?? 0) > 0) && ($average > (int) $guesses[$key])) {
            $lines[] = lang(array('string' => 'A run spends {var:1} tokens on average, more than the {var:2} it was planned with', 'vars' => array(pg_format_number($average, 0), pg_format_number($guesses[$key], 0))));
        }

        if (($did !== null) && ($did['waits'] > 0)) {
            $lines[] = $figure(lang('Waits for you'), $did['waits']);
        }

        if (!empty($did['mends'])) {
            $lines[] = lang(array('string' => 'Mends looked back at: {var:1} helped, {var:2} did not', 'vars' => array(pg_format_number($did['mends']['helped'] ?? 0, 0), pg_format_number($did['mends']['not_helped'] ?? 0, 0))));
        }

        if (!empty($did['stuck'])) {
            $lines[] = $did['stuck'];
        }

        $reasons = array();

        foreach (($did !== null) ? $did['reasons'] : array() as $code => $count) {
            $reasons[] = ws_keeper_reason((string) $code) . ' (' . pg_format_number($count, 0) . ')';
        }

        if ($reasons) {
            $lines[] = lang('Not done') . ': ' . implode(', ', $reasons);
        }

        if (!empty($book['paused'][$key])) {
            $lines[] = lang(array('string' => 'Paused, as it was undone twice: {var:1}', 'vars' => implode(', ', $book['paused'][$key])));
        }

        if (!empty($book['full'][$key])) {
            $lines[] = lang('Its notebook is full: it keeps nothing new until lines are taken out');
        }

        if (!empty($book['ways'][$key])) {
            $lines[] = lang('It changed its way of working');
        }

        $close = array();

        if (isset($did['readings'])) {
            $lines[] = $figure(lang('Readings of the records it made'), $did['readings']);
        }

        if (isset($did['nothing'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_worth.php');
            $lines[] = ws_keeper_worth_said($did['nothing']);
            $close = array('link' => array('url' => $did['close_url'], 'text' => lang('Close this duty?')));
        }

        $parts[] = array('title' => ($name !== '') ? $name : lang('A duty that is no longer there'), 'lines' => $lines) + $close;
    }

    $refused = array_sum(array_column($figures, 'refused'));
    $cost = ($month['expected'] > 0)
        ? lang(array('string' => 'This month so far: {var:1} tokens, about {var:2} were expected', 'vars' => array(pg_format_number($month['used'], 0), pg_format_number($month['expected'], 0))))
        : lang(array('string' => 'This month so far: {var:1} tokens', 'vars' => pg_format_number($month['used'], 0)));
    $notebook = $book ? array(lang(array('string' => 'Notebook: {var:1} lines cleaned, its fullest page at {var:2} %', 'vars' => array(pg_format_number($book['cleaned'], 0), pg_format_number($book['percent'], 0))))) : array();

    if (!empty($book['full'][''])) {
        $notebook[] = lang('The common page of the notebook is full: nothing new is kept there until lines are taken out');
    }

    if ((int) $dropped > 0) {
        $notebook[] = $figure(lang('Single wakes that were overdue and dropped'), $dropped);
    }

    $parts[] = array('title' => lang('In all'), 'lines' => array_merge(array($figure(lang('Refused by the site'), $refused), $cost), $notebook));

    return $parts;
}

/**
 * What was told and until when, read anew, with the text it stands in.
 *
 * @param int $keeper_id another keeper's row counts as none
 * @return array text, told (keeper, summary, trial, retry)
 */
function ws_keeper_told($keeper_id)
{
    $kept = &pg_config_texts_kept();
    unset($kept[WS_KEEPER_TOLD_ROW]);
    $text = pg_config_text(WS_KEEPER_TOLD_ROW);
    $told = json_decode($text, true);
    $told = (is_array($told) && ((int) ($told['keeper'] ?? 0) === (int) $keeper_id)) ? $told : array();

    return array('text' => $text, 'told' => array('keeper' => (int) $keeper_id) + array_map('intval', $told) + array('summary' => 0, 'trial' => 0, 'retry' => 0));
}

/**
 * Sends one of the mails that go once: writes it down as told first, so of
 * two jobs at the same moment one sends it, and takes the note back for an
 * hour's wait when nothing could be handed over.
 *
 * @param array    $keeper
 * @param array    $was    ws_keeper_told()
 * @param array    $next   what the note reads once told
 * @param int      $now
 * @param callable $build
 * @return array sent, why ('' | no_address | told | failed)
 */
function ws_keeper_tell_once($keeper, $was, $next, $now, $build)
{
    if (!ws_keeper_report_to($keeper)) {
        return array('sent' => false, 'why' => 'no_address');
    }

    $text = (string) json_encode($next + $was['told']);

    if (!pg_config_text_claim(WS_KEEPER_TOLD_ROW, $was['text'], $text)) {
        return array('sent' => false, 'why' => 'told');
    }

    $done = ws_keeper_report_send($keeper, $build);

    if (!$done['sent']) {
        pg_config_text_claim(WS_KEEPER_TOLD_ROW, $text, (string) json_encode(array('retry' => (int) $now + WS_KEEPER_REPORT_RETRY) + $was['told']));
    }

    return $done;
}

/**
 * Sends the summary when it is due: what each duty did since the last one,
 * what was not done and why, the refusals, and what the month cost.
 *
 * @param array|null $keeper      ws_site_keeper()
 * @param int        $actor       the keeper's number
 * @param int        $trial_until the end of the trial week, 0 for none
 * @param int        $now
 * @return array sent, why ('' | not_due | no_address | told | failed)
 */
function ws_keeper_summary_send($keeper, $actor, $trial_until, $now)
{
    $wait = array('sent' => false, 'why' => 'not_due');

    if (empty($keeper['living']) || ($keeper['state'] !== 'set_up') || ($keeper['allowed_at'] < 1)) {
        return $wait;
    }

    $report = ws_keeper_report($keeper['report']);
    $was = ws_keeper_told($keeper['id']);
    $from = max($was['told']['summary'], ws_keeper_allowed_since($keeper));

    if ((ws_keeper_summary_slot($report, ws_keeper_zone(), $now) <= $from) || ($was['told']['retry'] > (int) $now)) {
        return $wait;
    }

    $figures = ws_keeper_figures($actor, $from, $now);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');
    $figures = ws_keeper_made_into($figures, $from, $now);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');
    $figures = ws_keeper_stuck_into($figures, ws_keeper_cut_twice($actor, $now));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
    $figures = ws_keeper_pages_into($figures, $from, $now);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_changed_told.php');
    $figures = ws_keeper_changes_into($figures, $from, $now);
    $names = ws_keeper_report_names($keeper, $figures);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_worth.php');
    $figures = ws_keeper_worth_into($figures, ws_keeper_worth($keeper, $actor, $report, ws_keeper_zone(), $from, $now));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');

    foreach (ws_keeper_mends_counted(ws_keeper_mends(), date('Y-m-d', (int) $from), date('Y-m-d', (int) $now)) as $key => $mends) {
        $figures[$key] = array('mends' => $mends) + ($figures[$key] ?? ws_keeper_figures_none());
    }

    $month = ws_keeper_month($keeper, $actor, ws_keeper_zone(), $now);
    $guesses = ws_keeper_report_guesses($keeper);
    $cuts = ws_keeper_cut_often($actor, $now);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_upkeep.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
    $book = ws_keeper_notebook_figures($keeper, $from, $now);
    $dropped = ws_site_keeper_wakes_dropped($keeper['id'], $from, $now);
    $trial = ((int) $trial_until > (int) $now);
    $permission = ws_keeper_permission($keeper);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $ended = (((int) $trial_until > 0) && !$trial && ($was['told']['trial'] !== (int) $trial_until)) ? ws_keeper_trial_line($trial_until, $now, ws_keeper_acts_alone($keeper)) : '';
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $rules = ws_keeper_rules_changed_line(ws_content_rules_changed(pg_config_text(WS_CONTENT_RULES_CHANGED)), $from, $now);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');

    return ws_keeper_tell_once($keeper, $was, array('summary' => (int) $now, 'retry' => 0) + (($ended !== '') ? array('trial' => (int) $trial_until) : array()), $now, function () use ($keeper, $figures, $names, $month, $guesses, $cuts, $book, $dropped, $trial, $ended, $report, $from, $now, $rules, $permission) {
        $title = ($report['every'] === 'daily') ? lang('The Site keeper\'s day') : lang('The Site keeper\'s week');
        $parts = array_merge(ws_keeper_summary_parts($figures, $names, $month, $guesses, $cuts, $book, $dropped), array_filter(array(ws_keeper_emergency_part($keeper))));
        array_unshift($parts, array('title' => '', 'lines' => array_values(array_filter(array(pg_ops_alert_moment($from) . ' – ' . pg_ops_alert_moment($now), $ended, $rules)))), ...ws_keeper_older_part($permission));

        return array(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(ws_keeper_report_site(), $title))), ws_keeper_report_html($title, $parts, $trial));
    });
}

/**
 * The part of the summary that asks for the one yes an older permission
 * needs, as the keeper's page asks it. The yes itself is given there.
 *
 * @param array $permission ws_keeper_permission()
 * @return array[] no part, or one: title, lines, link
 */
function ws_keeper_older_part($permission)
{
    if (!$permission['allowed'] || $permission['alone']) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    if (!WS_SITE_KEEPER_ALONE || !ws_site_keeper_offered()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_kept.php');
    $duties = ws_keeper_older_duties($permission['allowed']);

    return !$duties ? array() : array(array(
        'title' => lang('May it work by itself now?'),
        'lines' => array_merge(array(lang('You allowed these duties when the Site keeper only proposed. Until you say yes once, every change goes on waiting for you on a card.')), array_map(function ($duty) {
            return $duty['name'] . ' – ' . $duty['line'];
        }, $duties)),
        'link'  => array('url' => ws_keeper_report_url() . '#ws-keeper-older', 'text' => lang('Answer it on the Site keeper\'s page')),
    ));
}

/**
 * The end of the trial week and what comes after it, for its mail and for the
 * summary after a week whose mail never went, as on a site whose scheduled
 * job did not run on the week's last day. Pure.
 *
 * @param int  $trial_until the end of the trial week
 * @param int  $now
 * @param bool $alone       whether the keeper then writes by itself
 * @return string
 */
function ws_keeper_trial_line($trial_until, $now, $alone)
{
    $vars = pg_ops_alert_moment($trial_until);

    if ((int) $trial_until > (int) $now) {
        return $alone
            ? lang(array('string' => 'It ends on {var:1}. From then on the Site keeper makes the changes you allowed by itself.', 'vars' => $vars))
            : lang(array('string' => 'It ends on {var:1}. For now every change waits for you on a card after that too.', 'vars' => $vars));
    }

    return $alone
        ? lang(array('string' => 'Its trial week ended on {var:1}. The Site keeper now makes the changes you allowed by itself.', 'vars' => $vars))
        : lang(array('string' => 'Its trial week ended on {var:1}. For now every change goes on waiting for you on a card.', 'vars' => $vars));
}

/**
 * The line of a change of the site's Content rules, which every duty that
 * writes reads, '' when they did not change since the last summary.
 *
 * @param array $changed ws_content_rules_changed()
 * @param int   $from
 * @param int   $now
 * @return string
 */
function ws_keeper_rules_changed_line($changed, $from, $now)
{
    if (($changed['at'] < (int) $from) || ($changed['at'] >= (int) $now)) {
        return '';
    }

    return ($changed['by'] !== '')
        ? lang(array('string' => 'The Content rules it writes by were changed by {var:1} on {var:2}.', 'vars' => array($changed['by'], pg_ops_alert_moment($changed['at']))))
        : lang(array('string' => 'The Content rules it writes by were changed on {var:1}.', 'vars' => pg_ops_alert_moment($changed['at'])));
}

/**
 * The duties' names a summary uses: the allowed ones, and the flow's name for
 * a duty that ran and was taken out since.
 *
 * @param array $keeper
 * @param array $figures ws_keeper_figures()
 * @return array key => name
 */
function ws_keeper_report_names($keeper, $figures)
{
    $names = ws_keeper_report_duties($keeper);

    foreach (array_diff_key($figures, $names) as $key => $did) {
        $names[$key] = (string) db_value("SELECT name FROM ws_flows WHERE id = '" . (int) $did['flow_id'] . "'");
    }

    return $names;
}

/**
 * The duties cut at their ceiling of tokens on more than half of their runs in the last
 * seven days, whatever the summary's own period.
 *
 * @param int $actor the keeper's number
 * @param int $now
 * @return array duty key => runs, cut, tokens (a run's average)
 */
function ws_keeper_cut_often($actor, $now)
{
    $out = array();

    // A title that holds these words has its quotes escaped in the log.
    foreach ((array) db_items("SELECT node_id, COUNT(*) AS runs, SUM(CASE WHEN log LIKE '%\"why\":\"ceiling\"%' AND log NOT LIKE '%\"of\":\"records\"%' AND log NOT LIKE '%\"of\":\"calls\"%' THEN 1 ELSE 0 END) AS cut, SUM(tokens_in + tokens_out) AS tokens
        FROM ws_assist_jobs WHERE actor_id = '" . (int) $actor . "' AND trial = 0 AND finished_at >= '" . ((int) $now - 7 * 86400) . "' AND finished_at < '" . (int) $now . "' GROUP BY node_id") as $row) {
        if ((2 * (int) $row['cut'] > (int) $row['runs']) && (strpos((string) $row['node_id'], 'd_') === 0)) {
            $out[substr((string) $row['node_id'], 2)] = array('runs' => (int) $row['runs'], 'cut' => (int) $row['cut'], 'tokens' => (int) round((int) $row['tokens'] / (int) $row['runs']));
        }
    }

    return $out;
}

/**
 * The tokens a run of each allowed duty was planned with. Pure.
 *
 * @param array $keeper
 * @return array key => tokens
 */
function ws_keeper_report_guesses($keeper)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $plan = ws_keeper_permission($keeper)['allowed'];

    return array_column(($plan !== null) ? (array) ($plan['duties'] ?? array()) : array(), 'tokens_run', 'key');
}

/**
 * Sends the one mail of the trial week's last day: when it ends, and what
 * the keeper did in it.
 *
 * @param array|null $keeper      ws_site_keeper()
 * @param int        $actor       the keeper's number
 * @param int        $trial_until the end of the trial week, 0 for none
 * @param int        $now
 * @return array sent, why ('' | not_due | no_address | told | failed)
 */
function ws_keeper_trial_mail($keeper, $actor, $trial_until, $now)
{
    $left = (int) $trial_until - (int) $now;
    $was = !empty($keeper['living']) ? ws_keeper_told($keeper['id']) : null;

    if (($was === null) || ($keeper['state'] !== 'set_up') || ($left <= 0) || ($left > 86400)
        || ($was['told']['trial'] === (int) $trial_until) || ($was['told']['retry'] > (int) $now)) {
        return array('sent' => false, 'why' => 'not_due');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $figures = ws_keeper_figures($actor, ws_keeper_allowed_since($keeper), $now);
    $names = ws_keeper_report_names($keeper, $figures);
    $month = ws_keeper_month($keeper, $actor, ws_keeper_zone(), $now);
    $guesses = ws_keeper_report_guesses($keeper);
    $cuts = ws_keeper_cut_often($actor, $now);

    return ws_keeper_tell_once($keeper, $was, array('trial' => (int) $trial_until, 'retry' => 0), $now, function () use ($figures, $names, $month, $guesses, $cuts, $trial_until, $now, $keeper) {
        $title = lang('The Site keeper\'s trial week is about to end');
        $parts = ws_keeper_summary_parts($figures, $names, $month, $guesses, $cuts);
        $alone = ws_keeper_acts_alone($keeper);
        array_unshift($parts, array('title' => '', 'lines' => array_merge(
            array(ws_keeper_trial_line($trial_until, $now, $alone)),
            $alone ? array(lang('To stop that, pause it or change its permission in the panel.')) : array()
        )));

        return array(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(ws_keeper_report_site(), $title))), ws_keeper_report_html($title, $parts, true));
    });
}
