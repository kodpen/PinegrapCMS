<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's screen once something is allowed: the status
 * band (on or paused, the trial week, today's use of its share) and
 * "Duties", a row a duty with its rhythm, its last run and its week. Every
 * act is a function of the keeper's own that asks who may; the figures come
 * from the site's rows, never from an assistant's words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news.php');

/**
 * The screen of a keeper that is allowed something.
 *
 * @param array $viewer
 * @param array $keeper ws_site_keeper()
 * @param int   $now
 * @param int   $run    a run to open, 0 for none
 * @return string HTML
 */
function ws_keeper_running_html($viewer, $keeper, $now, $run = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_kept.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notes.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_runs.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes_card.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week_screen.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_worth.php');

    $permission = ws_keeper_permission($keeper);
    $allowance = ws_keeper_allowance($keeper, $now);
    $offered = ws_site_keeper_offered();
    $on = $keeper['state'] === 'set_up';
    $stops = ws_keeper_stops($keeper['id'])['stops'];
    $waiting = ws_site_keeper_wakes_waiting($viewer, ws_keeper_report_duties($keeper));
    $ahead = $on ? ws_keeper_wakes_ahead(ws_keeper_wakes_with_single(ws_site_keeper_next_wakes(), $waiting, $now), $permission['allowed']['duties'], $stops['paused'], $now) : array();
    $names = array_map('ws_keeper_duty_called', array_column($permission['allowed']['duties'], null, 'key'));
    $from = (int) $now - 7 * 86400;
    $week = ws_keeper_worth_into(ws_keeper_figures(PG_SITE_KEEPER_ID, $from, $now), array('readings' => ws_keeper_worth_readings(PG_SITE_KEEPER_ID, $from, $now, true)));
    // Asked before each start (ws_keeper_start_waits()): until a person acts
    // no wake starts anything.
    $unfit = ws_site_keeper_assistant_refusal((string) $keeper['assistant']) !== '';
    $ahead = $unfit ? array() : $ahead;

    return '<div class="ws-keeper-running" data-ws-keeper-running data-lost="' . h(lang('The connection was lost. Try again.')) . '">'
        . '<div role="status" data-ws-keeper-says></div>'
        . ws_keeper_band_html(array(
            'on'        => $on,
            'alone'     => ws_keeper_acts_alone($keeper),
            'name'      => ws_assistant_name($keeper['assistant']),
            'trial'     => ($permission['trial_until'] > (int) $now) ? pg_date_day_month($permission['trial_until'], date('Y', $permission['trial_until']) !== date('Y', (int) $now)) : '',
            // One whose ground moved since cannot be allowed any more.
            'waits'     => $permission['proposed'] && (ws_keeper_proposal($keeper, $permission['proposed']['mark'], $now) !== null),
            'offered'   => $offered,
            'allowance' => $allowance,
            'lack'      => ws_keeper_running_lack((string) $keeper['assistant']),
            'stop'      => ws_keeper_running_stop($unfit ? 'assistant_unfit' : ws_keeper_start_code($keeper, $allowance, 0, $now), $allowance),
            'next'      => $ahead ? array('at' => reset($ahead), 'name' => $names[key($ahead)]) : null,
            'day'       => ws_keeper_day_said($allowance, $keeper['assistant']),
            'people'    => ($keeper['assistant'] === 'ai') ? ws_keeper_people_left($keeper['share'], (int) (ws_assist_site_settings()['ai_share'] ?? 0)) : null,
        ))
        . ws_keeper_older_html($permission, $offered)
        . ws_keeper_duties_html($viewer, $permission['allowed'], ws_keeper_last_runs(), $week, $stops, $offered, $ahead, $now, $on ? array_keys(ws_site_keeper_live_flows()) : array())
        . ws_keeper_week_card($viewer, $keeper, $now)
        . (ws_site_keeper_wakes_ready() ? ws_keeper_wakes_html($waiting, $now) : '')
        . ws_keeper_runs_html(ws_keeper_runs($keeper, '', 0), ws_keeper_report_duties($keeper), ws_keeper_run_of($keeper, $run))
        . ws_keeper_notes_html(ws_keeper_notebook($viewer, $now))
        . ws_keeper_kept_html($viewer, $keeper, $permission, $offered)
        . ws_keeper_report_card_html($viewer, $keeper, $permission['allowed'], $offered)
        . '</div>';
}

/**
 * A duty's name on this screen, its first words where it has none. Pure.
 *
 * @param array $duty ws_keeper_duty()
 * @return string
 */
function ws_keeper_duty_called($duty)
{
    return ($duty['name'] !== '') ? $duty['name'] : mb_substr($duty['text'], 0, 80);
}

/**
 * The next wakes that will start something, the soonest first. A duty that
 * is paused by itself keeps its time in the engine and starts nothing, and
 * a time that has passed is no next one. Pure.
 *
 * @param array $next   ws_site_keeper_next_wakes()
 * @param array $duties of ws_keeper_plan(), what is allowed
 * @param array $paused duty key => mark, ws_keeper_stops()['stops']['paused']
 * @param int   $now
 * @return array duty key => unix time
 */
function ws_keeper_wakes_ahead($next, $duties, $paused, $now)
{
    $next = array_filter(array_diff_key(array_intersect_key($next, array_flip(array_column($duties, 'key'))), $paused), function ($at) use ($now) {
        return $at > (int) $now;
    });
    asort($next);

    return $next;
}

/**
 * Why no duty starts now, '' for nothing to say. A figure kept from the day
 * before is asked again at the next start, not by a look at this screen, so
 * it is no reading that failed. Pure but for lang().
 *
 * @param string $code      ws_keeper_start_code(), or assistant_unfit
 * @param array  $allowance ws_keeper_allowance()
 * @return string
 */
function ws_keeper_running_stop($code, $allowance)
{
    if (($code === 'allowance_unread') && ($allowance['from'] !== 'unread')) {
        return '';
    }

    if ($code === 'assistant_unfit') {
        return lang('Its assistant has not passed its test, or its model changed since, so no duty starts') . '.';
    }

    return ($code === 'share_spent') ? lang('The Site keeper used its share of the day\'s tokens.') : ws_keeper_stop_sentence($code);
}

/**
 * What the keeper's assistant lacks before it can be called, with the
 * address where that is set; null for nothing. A start does not ask it: a
 * request made meanwhile waits a day for its answer and fails then.
 *
 * @param string $key a key of ws_assistants()
 * @return array|null text, settings
 */
function ws_keeper_running_lack($key)
{
    if ($key === 'ai') {
        $lacks = (string) (ws_ai_missing()[0] ?? '');

        return ($lacks !== '') ? array('text' => $lacks, 'settings' => pg_settings_return_url('workspace_assistants', 'pgset-ws-ai')) : null;
    }

    $agent = preg_match('/^model:([1-9][0-9]*)$/D', $key, $match) ? ws_model_agent_row((int) $match[1]) : null;
    $lacks = $agent ? ws_model_agent_missing($agent) : '';

    return ($lacks !== '') ? array('text' => lang(array('string' => '{var:1} cannot answer yet: {var:2}', 'vars' => array((string) $agent['name'], $lacks))),
        'settings' => pg_settings_return_url('workspace_assistants', 'pgset-ws-agents')) : null;
}

/**
 * The newest run of each duty, one that is at work included.
 *
 * @return array duty key => status, outcome, applied, undone, log (of a run that changed nothing), at (unix)
 */
function ws_keeper_last_runs()
{
    $out = array();

    foreach ((array) db_items("SELECT j.node_id, j.status, j.outcome, j.applied, j.started_at, j.finished_at, (SELECT COUNT(*) FROM ws_ai_changes c WHERE c.assist_job_id = j.id AND c.status = 'undone') AS undone, IF(j.outcome IN ('nothing', 'rejected'), j.log, '') AS log FROM ws_assist_jobs j
        INNER JOIN (SELECT MAX(id) AS id FROM ws_assist_jobs WHERE actor_id = '" . PG_SITE_KEEPER_ID . "' AND trial = 0 GROUP BY node_id) n ON n.id = j.id") as $row) {
        $out[preg_replace('/^d_/', '', (string) $row['node_id'])] = array('status' => (string) $row['status'], 'outcome' => (string) $row['outcome'],
            'applied' => (int) $row['applied'], 'undone' => (int) $row['undone'], 'log' => (string) $row['log'], 'at' => (int) $row['finished_at'] ?: (int) $row['started_at']);
    }

    return $out;
}

/**
 * What the keeper used of its share today, as a bar; '' for a day whose
 * allowance could not be read, which is no used-up day. Pure but for lang().
 *
 * @param array $use ws_keeper_allowance()
 * @return string HTML
 */
function ws_keeper_use_html($use)
{
    if ($use['from'] === 'unread') {
        return '';
    }

    $percent = ($use['day'] > 0) ? min(100, (int) round($use['used'] * 100 / $use['day'])) : 0;

    return '<div class="ws-agent-card-window' . (($percent >= 90) ? ' is-high' : '') . '"><div class="ws-keeper-use"><span>' . h(lang('Used today')) . '</span><span class="pg-tabular">'
        . h(lang(array('string' => '{var:1} of {var:2} tokens', 'vars' => array(pg_format_number($use['used'], 0), pg_format_number($use['day'], 0))))) . '</span></div>'
        . '<div class="ws-agent-card-bar" role="progressbar" aria-label="' . h(lang('Used today')) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $percent . '"><span style="width: ' . $percent . '%"></span></div></div>';
}

/**
 * The status band. Pure but for lang().
 *
 * @param array $band alone (ws_keeper_acts_alone()), on, name, trial (its last day in words, '' for none), waits (a changed
 *                    plan waits for a person), offered, allowance (ws_keeper_allowance()),
 *                    lack (ws_keeper_running_lack(), said in place of stop), stop, next (at, name; null for none), day, people (ws_keeper_people_left() or null)
 * @return string HTML
 */
function ws_keeper_band_html($band)
{
    $use = $band['allowance'];
    $lines = array_filter(array($band['day'], $band['people'] ? $band['people']['text'] : ''), 'strlen');
    $note = function ($tone, $text, $action = '') {
        return '<div class="alert ' . $tone . ' small py-3 mb-0 ws-keeper-note"><span>' . h($text) . '</span>' . $action . '</div>';
    };

    return '<section class="pg-card ws-keeper-card" aria-labelledby="ws-keeper-band"><div class="ws-keeper-may-head"><span class="pg-icon-tile pg-icon-tile-lg pg-tone-teal" aria-hidden="true"><i class="bi bi-house-check"></i></span>'
        . '<div class="ws-keeper-band-name"><h2 class="pg-title-section mb-0" id="ws-keeper-band">' . h(lang('Site keeper')) . '</h2><span class="pg-text-2">' . h($band['name']) . '</span></div>'
        . '<span class="pg-pill ' . ($band['on'] ? 'pg-tone-teal">' . h(lang('On')) : 'pg-tone-gray">' . h(lang('Paused'))) . '</span>'
        . '<input type="checkbox" class="pg-switch" aria-label="' . h(lang('The Site keeper works')) . '" data-ws-keeper-do="ws_site_keeper_state"' . ($band['on'] ? ' checked' : '') . '></div>'
        . ($band['on'] ? '' : $note('theme-secondary', lang('Paused: no duty starts and one at work stops. Its permission stays as it is.')))
        . (($band['trial'] !== '') ? $note('theme-primary', lang(array('string' => 'Trying: nothing is changed until {var:1}.', 'vars' => $band['trial'])),
            '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-do="ws_site_keeper_trial_end" data-title="' . h(lang('End the trial week now?')) . '" data-message="' . h($band['alone'] ? lang('From now on it does by itself what you allowed.') : lang('The trial week ends. For now every change still waits for you on a card.')) . '" data-confirm="' . h(lang('Start now')) . '" data-variant="primary">' . h(lang('Start now')) . '</button>') : '')
        . (($band['waits'] && $band['offered']) ? $note('theme-primary', lang('A changed plan waits for your answer.'), '<a class="pg-button pg-button-quiet pg-button-sm" href="site_keeper.php?step=3">' . h(lang('Look at it')) . '</a>') : '')
        . ($band['lack'] ? $note('theme-warning', $band['lack']['text'], '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($band['lack']['settings']) . '">' . h(lang('Settings')) . '</a>')
            : (($band['stop'] !== '') ? $note('theme-warning', $band['stop']) : ''))
        . ($band['next'] ? '<p class="pg-text-2 mb-0 ws-keeper-next">' . h(lang(array('string' => 'Next wake: {var:1}', 'vars' => pg_short_time_text($band['next']['at'])))) . ' · ' . h($band['next']['name']) . '</p>' : '')
        . ws_keeper_use_html($use)
        . '<div class="ws-keeper-share"><label class="pg-field-label" for="ws-keeper-share">' . h(lang('Its share of the day, in percent')) . '</label><div class="ws-keeper-share-row"><input type="number" class="pg-input" id="ws-keeper-share" min="1" max="100" step="1" value="' . (int) $use['share'] . '"' . ($lines ? ' aria-describedby="ws-keeper-share-help"' : '') . '>'
        . '<button type="button" class="pg-button pg-button-quiet" data-ws-keeper-do="ws_site_keeper_share" data-field="ws-keeper-share">' . h(lang('Save')) . '</button></div>'
        . ($lines ? '<p class="pg-field-help mb-0" id="ws-keeper-share-help">' . h(implode(' ', $lines)) . '</p>' : '') . '</div></section>';
}

/**
 * "Duties". Reads the names of a wake's form or channel.
 *
 * @param array   $viewer
 * @param array   $plan    ws_keeper_plan(), what is allowed
 * @param array   $last    ws_keeper_last_runs()
 * @param array   $week    ws_keeper_figures() of seven days
 * @param array   $stops   ws_keeper_stops()['stops']
 * @param bool    $offered whether duties can be changed here
 * @param array   $ahead   ws_keeper_wakes_ahead()
 * @param int     $now
 * @param array   $live    the keys of the duties a person can start: with a live flow, while the keeper is at work
 * @return string HTML
 */
function ws_keeper_duties_html($viewer, $plan, $last, $week, $stops, $offered, $ahead, $now, $live = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asks.php');
    $rows = '';
    $start = array();

    foreach ($plan['duties'] as $duty) {
        $paused = ws_keeper_paused_by($stops, $duty['key']);
        $on = in_array((string) $duty['key'], array_map('strval', $live), true);
        $rows .= ws_keeper_duty_row_html($viewer, $duty, $last[$duty['key']] ?? null, $week[$duty['key']] ?? null, $paused, $ahead[$duty['key']] ?? 0, $now, $on);

        if ($on && $duty['can'] && ($paused === '')) {
            $start[$duty['key']] = ws_keeper_duty_called($duty);
        }
    }

    return '<section class="pg-card ws-keeper-card" aria-labelledby="ws-keeper-duties"><div class="ws-keeper-may-head"><h2 class="pg-title-section mb-0" id="ws-keeper-duties">' . h(lang('Duties')) . '</h2>'
        . ($offered ? '<a class="pg-button pg-button-quiet pg-button-sm" href="site_keeper.php?step=2"><i class="bi bi-pencil" aria-hidden="true"></i>' . h(lang('Change')) . '</a>' : '') . '</div>'
        . (($rows !== '') ? '<div class="pg-card-inner ws-agset-list">' . $rows . '</div>' : '<p class="pg-text-2 mb-0">' . h(lang('It has no duty now, so it does nothing.')) . '</p>') . ws_keeper_tell_html($start) . '</section>';
}

/**
 * A duty's pill: that it cannot be done, that it is paused, else how its
 * newest run ended. Pure but for lang().
 *
 * @param array      $duty   ws_keeper_duty()
 * @param array|null $last   of ws_keeper_last_runs()
 * @param array|null $week   of ws_keeper_figures()
 * @param string     $paused ws_keeper_paused_by()
 * @return array label, tone
 */
function ws_keeper_duty_pill($duty, $last, $week, $paused)
{
    if (!$duty['can']) {
        return array('label' => lang('Cannot be done'), 'tone' => 'amber');
    }

    if ($paused !== '') {
        return array('label' => lang('Paused'), 'tone' => 'amber');
    }

    if (!$last) {
        return array('label' => lang('Not run yet'), 'tone' => 'gray');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_runs.php');

    return ws_assist_job_pill($last, ws_assist_card_state($last, 1), array('pending' => max(1, (int) ($week['waits'] ?? 0)), 'questions' => 0) + ws_keeper_run_stands($last));
}

/**
 * When a duty wakes, in words; '' for one that cannot be done.
 *
 * @param array $viewer
 * @param array $duty   ws_keeper_duty()
 * @return string plain text
 */
function ws_keeper_duty_rhythm($viewer, $duty)
{
    return $duty['can'] ? implode(' · ', array_map(function ($wake) use ($viewer) {
        return ws_keeper_wake_text($viewer, $wake);
    }, $duty['wakes'])) : '';
}

/**
 * One duty's row.
 *
 * @param array      $viewer
 * @param array      $duty   ws_keeper_duty()
 * @param array|null $last   of ws_keeper_last_runs()
 * @param array|null $week   of ws_keeper_figures(), with its readings (ws_keeper_worth_into())
 * @param string     $paused ws_keeper_paused_by()
 * @param int        $next   its next wake at a time of its own, 0 for none
 * @param int        $now
 * @param bool       $on     whether a person can start it
 * @return string HTML
 */
function ws_keeper_duty_row_html($viewer, $duty, $last, $week, $paused, $next, $now, $on = false)
{
    $name = ws_keeper_duty_called($duty);
    $lines = array(ws_keeper_duty_rhythm($viewer, $duty));
    $pill = ws_keeper_duty_pill($duty, $last, $week, $paused);

    if ($next > 0) {
        $lines[] = lang(array('string' => 'Next wake: {var:1}', 'vars' => pg_short_time_text($next)));
    }

    if ($last) {
        $lines[] = lang(array('string' => 'Last run: {var:1}', 'vars' => ws_seen_ago_words($last['at'], $now)));
    }

    if ($week && (($week['runs'] > 0) || ($week['waits'] > 0))) {
        $runs = $week['runs'];
        $lines[] = lang(array('string' => 'In 7 days: {var:1} run{suffix:1}, {var:2} change{suffix:2}, {var:3} waiting for you', 'vars' => array($runs, $week['changes'], $week['waits']),
            'suffix' => array(($runs === 1) ? '' : 's', ($week['changes'] === 1) ? '' : 's')));
    }

    if ($duty['can'] && ($duty['ready'] === WS_KEEPER_NEWS)) {
        $lines = array_merge($lines, ws_keeper_news_said(ws_keeper_news_kept(pg_config_text(WS_KEEPER_NEWS_ROW . $duty['key'])), $duty['web'], $now));
    }

    if (isset($week['readings'])) {
        $lines[] = lang('Readings of the records it made') . ': ' . pg_format_number($week['readings'], 0);
    }

    if (!$duty['can']) {
        $lines = array_merge(array_slice($duty['cannot'], 0, 1), $lines);
    } elseif ($paused !== '') {
        $lines[] = ws_keeper_paused_said($paused);
    }

    $button = function ($do, $label, $icon, $marks = '') use ($duty, $name) {
        return '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-do="' . $do . '" data-key="' . h($duty['key']) . '" aria-label="' . h($label . ': ' . $name) . '"' . $marks . '><i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($label) . '</button>';
    };

    return '<div class="ws-agset-row ws-mcp-row ws-keeper-duty-row"><span class="pg-icon-tile ws-agset-face pg-tone-blue" aria-hidden="true"><i class="bi ' . h(ws_keeper_ready_duties()[$duty['ready']]['icon'] ?? 'bi-list-check') . '"></i></span><div class="ws-agset-main"><div class="ws-agset-name"><strong class="pg-list-row-title">' . h($name) . '</strong></div>'
        . implode('', array_map(function ($line) {
            return '<div class="pg-text-meta">' . h($line) . '</div>';
        }, array_filter($lines, 'strlen'))) . '</div><span class="pg-pill ws-agset-state pg-tone-' . $pill['tone'] . '">' . h($pill['label']) . '</span>'
        . '<div class="d-flex flex-wrap gap-2">' . ($duty['can'] ? (($paused !== '') ? $button('ws_site_keeper_duty_resume', lang('Go on'), 'bi-play') : ($on ? $button('ws_site_keeper_run_now', lang('Run now'), 'bi-play', ' data-once') : '') . $button('ws_site_keeper_duty_pause', lang('Pause'), 'bi-pause')) : '')
        . $button('ws_site_keeper_duty_remove', lang('Remove'), 'bi-trash', ' data-title="' . h(lang(array('string' => 'Remove “{var:1}”?', 'vars' => $name))) . '" data-message="' . h(lang('It stops at once and its permission goes. What it changed stays. To have it again you write it and allow it anew.')) . '" data-confirm="' . h(lang('Remove')) . '" data-variant="danger"')
        . '</div></div>';
}

/**
 * The acts of this screen, each answered by the keeper's own function.
 *
 * @param string $action
 * @param array  $viewer
 * @param array  $request on, value, key (a duty's, or a line's, a run's or a wake's number, or "duty:time" of a start); every, day, hour of the summary;
 *                        duty, before of a list of runs
 * @param int    $now
 * @return array
 */
function ws_keeper_running_action($action, $viewer, $request, $now)
{
    $key = is_string($request['key'] ?? null) ? $request['key'] : '';

    switch ($action) {
        case 'ws_site_keeper_state':
            $done = ws_site_keeper_move($viewer, !empty($request['on']) ? 'set_up' : 'paused', $now);
            break;

        case 'ws_site_keeper_remove':
            $done = ws_site_keeper_move($viewer, 'ended', $now);
            break;

        case 'ws_site_keeper_report':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_readers.php');
            // With a key: a yes to that address.
            $done = ($key !== '') ? ws_keeper_reader_yes($viewer, $key, $now)
                : ws_keeper_report_save($viewer, array_filter(array_intersect_key($request, array('every' => 1, 'day' => 1, 'hour' => 1)), 'is_scalar'), $now);
            break;

        case 'ws_site_keeper_left':
        case 'ws_site_keeper_left_runs':
        case 'ws_site_keeper_left_file':
        case 'ws_site_keeper_left_keep':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_left.php');

            return ws_keeper_left_action($action, $viewer, $request, $now);

        case 'ws_site_keeper_wake_remove':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes_card.php');

            return ws_keeper_wakes_action($viewer, (int) $key, $now);

        case 'ws_site_keeper_runs':
        case 'ws_site_keeper_run':
        case 'ws_site_keeper_run_undo':
        case 'ws_site_keeper_run_why':
        case 'ws_site_keeper_run_judge':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_runs.php');

            return ws_keeper_runs_action($action, $viewer, $request);

        case 'ws_site_keeper_week_skip':
        case 'ws_site_keeper_week_start':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week_screen.php');

            return ws_keeper_week_action($action, $viewer, $key, $now);

        case 'ws_site_keeper_note_delete':
        case 'ws_site_keeper_note_back':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notes.php');

            return ws_keeper_notes_action($action, $viewer, (int) $key, $now);

        case 'ws_site_keeper_test_mail':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
            $done = ws_keeper_report_test($viewer, ws_site_keeper(), $now);

            // It changes nothing on the screen, so it is said where the person is.
            return $done['ok'] ? ws_action_ok(array('said' => lang('The test mail is on its way.'))) : ws_action_error($done['error']);

        case 'ws_site_keeper_trial_end':
            $done = ws_keeper_trial_end($viewer, $now);
            break;

        case 'ws_site_keeper_alone':
            $done = ws_keeper_alone_allow($viewer, $key, $now);
            break;

        case 'ws_site_keeper_share':
            $done = ws_keeper_allowance_save($viewer, array('share' => $request['value'] ?? ''), $now);
            break;

        case 'ws_site_keeper_duty_pause':
            $done = ws_keeper_duty_pause($viewer, $key, $now);
            break;

        case 'ws_site_keeper_duty_resume':
            $done = ws_keeper_duty_resume($viewer, $key, $now);
            break;

        case 'ws_site_keeper_duty_remove':
            $done = ws_keeper_narrow($viewer, array('duties' => array($key => true)), $now);
            break;

        case 'ws_site_keeper_emergency':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');
            $done = ws_keeper_emergency_switch($viewer, $key, !empty($request['on']), $now);
            break;

        case 'ws_site_keeper_right_remove':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rights_screen.php');
            $done = ws_keeper_right_remove($viewer, $key, $now);
            break;

        case 'ws_site_keeper_run_now':
        case 'ws_site_keeper_tell':
        case 'ws_site_keeper_seen':
        case 'ws_site_keeper_beat':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asks.php');

            return ws_keeper_asks_action($action, $viewer, $request, $now);

        default:
            return ws_action_error(lang('Invalid action.'));
    }

    return $done['ok'] ? ws_action_ok(array('url' => 'site_keeper.php')) : ws_action_error($done['error']);
}
