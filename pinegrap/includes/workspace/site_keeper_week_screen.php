<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "This week" on the Site keeper's screen: a fold a duty with the
 * wakes of the next seven days, "Skip" beside each, and what the duty takes
 * in a month beside what it took. A wake nobody skips starts; there is
 * nothing to confirm (site_keeper_week.php keeps what is skipped).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week.php');

/**
 * The card, read anew. A duty is rehearsed here as it is allowed; while a
 * changed plan waits a rehearsal takes that one, on the step "Permission".
 *
 * @param array $viewer
 * @param array $keeper ws_site_keeper()
 * @param int   $now
 * @return string HTML
 */
function ws_keeper_week_card($viewer, $keeper, $now)
{
    $permission = ws_keeper_permission($keeper);
    $plan = $permission['allowed'];
    $places = array();

    if ($plan && !$permission['proposed'] && ws_site_keeper_offered()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal_screen.php');
        $last = ws_keeper_rehearsal_last($viewer, $plan);

        foreach ($plan['duties'] as $duty) {
            $places[$duty['key']] = ws_keeper_rehearsal_place_html($viewer, $duty, $last[$duty['key']] ?? null);
        }
    }

    return ws_keeper_week_html(ws_keeper_week($keeper, $now), $plan ? ws_keeper_cost($plan, $now) : array(), $keeper['state'] === 'set_up', $places, ws_keeper_week_day_used());
}

/**
 * The line of a site whose changes of the day are used up, '' while some are
 * left: what starts today may change nothing more. A site that allows none
 * at all has none to use up.
 *
 * @return string
 */
function ws_keeper_week_day_used()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_site.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_card.php');

    return (((int) ws_assist_site_settings()['changes_day'] > 0) && (ws_assist_changes_day_left() <= 0)) ? ws_assist_day_used_said() : '';
}

/**
 * The card. Reads the catalogue of events.
 *
 * @param array[] $week ws_keeper_week()
 * @param array   $cost ws_keeper_cost()
 * @param bool    $on   the keeper is not paused
 * @param array   $places duty key => ws_keeper_rehearsal_place_html()
 * @param string  $day    ws_keeper_week_day_used()
 * @return string HTML
 */
function ws_keeper_week_html($week, $cost, $on, $places = array(), $day = '')
{
    $folds = '';

    foreach ($week as $line) {
        $folds .= pg_sub_fold($line['name'], ws_keeper_week_state($line, $on, !empty($cost[$line['key']]['over'])),
            '<div class="ws-keeper-allow ws-keeper-kept">' . (($line['does'] !== '') ? '<p class="pg-text-2 mb-0">' . h($line['does']) . '</p>' : '')
            . ws_keeper_week_wakes_html($line, $on) . (isset($cost[$line['key']]) ? ws_keeper_week_cost_html($cost[$line['key']]) : '') . ($places[$line['key']] ?? '') . '</div>',
            'ws-keeper-week-' . $line['key']);
    }

    return '<section class="pg-card ws-keeper-card" data-ws-keeper-part="week" aria-labelledby="ws-keeper-week"><div><h2 class="pg-title-section mb-0" id="ws-keeper-week" tabindex="-1">' . h(lang('This week')) . '</h2>'
        . '<p class="pg-text-2 mb-0">' . h($on ? lang('What it starts in the next seven days. You need to confirm nothing; skip what should not start.') : lang('The Site keeper is paused, so it starts nothing.')) . '</p></div>'
        . (($on && ($folds !== '') && ($day !== '')) ? '<div class="alert theme-warning small py-3 mb-0">' . h($day) . '</div>' : '')
        . (($folds !== '') ? '<div class="ws-keeper-allow ws-keeper-kept ws-keeper-week">' . $folds . '</div>' : '<p class="pg-text-2 mb-0">' . h(lang('It has no duty now, so it does nothing.')) . '</p>') . '</section>';
}

/**
 * A duty's week in a few words, at the end of its closed fold. Pure but for
 * lang().
 *
 * @param array $line one of ws_keeper_week()
 * @param bool  $on
 * @param bool  $over it took more than twice what was expected
 * @return string
 */
function ws_keeper_week_state($line, $on, $over)
{
    $skipped = count(array_filter(array_column($line['wakes'], 'skipped')));
    $times = count($line['wakes']);

    if (!$on || $line['paused']) {
        $said = lang('Paused');
    } elseif (!$line['made']) {
        $said = lang('Not started');
    } elseif ($line['often']) {
        $said = lang(array('string' => 'More than {var:1} times', 'vars' => $times));
    } elseif ($times > 0) {
        $said = lang(array('string' => '{var:1} time{suffix:1}', 'vars' => $times, 'suffix' => ($times === 1) ? '' : 's'));
    } else {
        $said = $line['events'] ? lang('When something happens') : lang('Not in these days');
    }

    if ($on && !$line['paused'] && $line['made'] && ($skipped > 0)) {
        $said .= ' · ' . lang(array('string' => '{var:1} skipped', 'vars' => $skipped));
    }

    return $over ? $said . ' · ' . lang('takes more than expected') : $said;
}

/**
 * The wakes of a duty, each with its button, and what else wakes it. One that
 * is paused or that the site could not start starts nothing, so nothing of it
 * can be skipped.
 *
 * @param array $line one of ws_keeper_week()
 * @param bool  $on
 * @return string HTML
 */
function ws_keeper_week_wakes_html($line, $on)
{
    if (!$on || $line['paused']) {
        return $on ? '<p class="pg-text-2 mb-0">' . h(lang('This duty is paused, so it starts nothing.')) . '</p>' : '';
    }

    if (!$line['made']) {
        return '<p class="pg-text-2 mb-0">' . h(lang('The site could not start this duty. Press “Change” above and allow it again.')) . '</p>';
    }

    $rows = '';

    foreach ($line['wakes'] as $wake) {
        $at = ws_recurrence_weekday_names()[(int) date('N', $wake['at'])] . ', ' . pg_short_time_text($wake['at'], 'day_and_time');
        $label = $wake['skipped'] ? lang('Do not skip') : lang('Skip');
        $rows .= '<div class="pg-value-row"><span class="pg-value-row-text"><span class="pg-value-row-name">' . h($at) . '</span>'
            . ($wake['skipped'] ? '<span class="pg-value-row-line">' . h(lang('Skipped: it does not start then.')) . '</span>' : '') . '</span>'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-do="' . ($wake['skipped'] ? 'ws_site_keeper_week_start' : 'ws_site_keeper_week_skip') . '" data-key="' . h($line['key'] . ':' . $wake['at']) . '" aria-label="' . h($label . ': ' . $line['name'] . ', ' . $at) . '">' . h($label) . '</button></div>';
    }

    $events = implode(', ', array_unique(array_filter(array_map(function ($event) {
        return (string) (ws_events_catalog()[$event]['label'] ?? '');
    }, $line['events']), 'strlen')));

    return (($rows !== '') ? '<div class="pg-card-inner">' . $rows . '</div>' : '')
        . ($line['often'] ? '<p class="pg-text-2 mb-0">' . h(lang(array('string' => 'It starts more often than can stand here; these are the next {var:1}.', 'vars' => count($line['wakes'])))) . '</p>' : '')
        . (($events !== '') ? '<p class="pg-text-2 mb-0">' . h(lang(array('string' => 'It also starts when this happens: {var:1}', 'vars' => $events))) . '</p>' : '')
        . ((($rows === '') && ($events === '')) ? '<p class="pg-text-2 mb-0">' . h(lang('It does not start in these days.')) . '</p>' : '');
}

/**
 * What a duty is expected to take in a month beside what it took. The site
 * knows no price of a token, so none is told. Pure but for lang().
 *
 * @param array $cost one of ws_keeper_cost()
 * @return string HTML
 */
function ws_keeper_week_cost_html($cost)
{
    $said = ws_keeper_cost_said($cost) . ' ' . lang(array('string' => 'In the last 30 days it used {var:1} tokens.', 'vars' => pg_format_number($cost['spent'], 0)));

    return $cost['over']
        ? '<div class="alert theme-warning small py-3 mb-0">' . h($said . ' ' . lang('That is more than twice what was expected. Let it start less often, or give it less to read.')) . '</div>'
        : '<p class="pg-text-meta mb-0">' . h($said) . '</p>';
}

/**
 * "Skip" and "Do not skip"; answers with the card.
 *
 * @param string $action
 * @param array  $viewer
 * @param string $key    the duty's key and the wake's time, "key:time"
 * @param int    $now
 * @return array ws_action_ok() with part and html, or ws_action_error()
 */
function ws_keeper_week_action($action, $viewer, $key, $now)
{
    $skip = $action === 'ws_site_keeper_week_skip';
    $cut = (int) strrpos($key, ':');
    $done = ws_keeper_skip($viewer, substr($key, 0, $cut), (int) substr($key, $cut + 1), $skip, $now);

    return $done['ok'] ? ws_action_ok(array('part' => 'week', 'html' => ws_keeper_week_card($viewer, ws_site_keeper(), $now), 'said' => $skip ? lang('This start is skipped.') : lang('It starts at this time again.')))
        : ws_action_error($done['error']);
}
