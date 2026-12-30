<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * New dashboard - the Site keeper's strip at the foot of the greeting card:
 * whether it runs, what it did today or why it starts nothing, when it wakes
 * next and how much of its day is used, or the way to set it up. It shows the
 * keeper's state and changes nothing; its one button leads to the keeper's
 * own screen.
 *
 * page_greeting.php loads this file for an administrator alone.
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
 * The strip of a person, '' where none is drawn: somebody who is no
 * administrator, a site whose workspace is off or that is not offered the
 * keeper. Of those, nothing of the keeper is read.
 *
 * @param array $user the row validate_user() returned
 * @param int   $now
 * @return string HTML
 */
function pg_dashboard_v2_keeper_strip($user, $now)
{
    if ((int) ($user['role'] ?? 3) !== 0) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

    if (!ws_enabled() || !ws_site_keeper_offered() || !ws_site_keeper_ready()) {
        return '';
    }

    $viewer = ws_viewer($user);

    return ws_site_keeper_may($viewer) ? pg_dashboard_v2_keeper_strip_markup(pg_dashboard_v2_keeper_facts($viewer, $now)) : '';
}

/**
 * What the strip says of the keeper. One that ended, and one whose set-up
 * was left before anything was allowed, is not set up.
 *
 * @param array $viewer ws_viewer() of an administrator
 * @param int   $now
 * @return array|null null for a keeper that is not set up; else on (bool),
 *                    reason (why one that is on starts nothing, '' for none; with a
 *                    reason nothing is counted), runs and changes of today, waits (now),
 *                    next (unix time of the next wake, 0 for none), allowance (ws_keeper_allowance())
 */
function pg_dashboard_v2_keeper_facts($viewer, $now)
{
    $keeper = ws_site_keeper();

    if (!$keeper || !$keeper['living']) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');
    $allowed = ws_keeper_permission($keeper)['allowed'];

    if ($allowed === null) {
        return null;
    }

    $facts = array('on' => ($keeper['state'] === 'set_up'), 'reason' => '', 'runs' => 0, 'changes' => 0, 'waits' => 0, 'next' => 0, 'allowance' => ws_keeper_allowance($keeper, $now));

    // A paused keeper says that it is paused in place of its day's work.
    if (!$facts['on']) {
        return $facts;
    }

    // Asked in the order of the keeper screen's band (ws_keeper_running_html()):
    // what the assistant lacks is said in place of any other reason.
    $unfit = ws_site_keeper_assistant_refusal((string) $keeper['assistant']) !== '';
    $lack = ws_keeper_running_lack((string) $keeper['assistant']);
    $facts['reason'] = $lack ? $lack['text'] : ws_keeper_running_stop($unfit ? 'assistant_unfit' : ws_keeper_start_code($keeper, $facts['allowance'], 0, $now), $facts['allowance']);

    if ($facts['reason'] === '') {
        foreach (ws_keeper_figures(PG_SITE_KEEPER_ID, $facts['allowance']['starts_at'], (int) $now + 1) as $duty) {
            foreach (array('runs', 'changes', 'waits') as $name) {
                $facts[$name] += $duty[$name];
            }
        }
    }

    // An assistant that may not work starts nothing, so no wake is ahead.
    if (!$unfit) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes_card.php');
        $next = ws_keeper_wakes_with_single(ws_site_keeper_next_wakes(), ws_site_keeper_wakes_waiting($viewer, array()), $now);
        $ahead = ws_keeper_wakes_ahead($next, $allowed['duties'], ws_keeper_stops($keeper['id'])['stops']['paused'], $now);
        $facts['next'] = $ahead ? (int) reset($ahead) : 0;
    }

    return $facts;
}

/**
 * The strip's markup. Pure but for lang() and the site's date format.
 *
 * @param array|null $facts pg_dashboard_v2_keeper_facts()
 * @return string HTML
 */
function pg_dashboard_v2_keeper_strip_markup($facts)
{
    $pill = '';
    $bar = '';
    $wake = '';
    $button = lang('Set up the Site keeper');

    if ($facts === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_card.php');
        $line = ws_site_keeper_sentence_html(true);
    } else {
        $button = lang('Open it');
        // On, but nothing starts: amber, so that it does not read as at work.
        $pill = $facts['on'] ? '<span class="pg-pill ' . (($facts['reason'] === '') ? 'pg-tone-teal' : 'pg-tone-amber') . '">' . h(lang('Running')) . '</span>' : '<span class="pg-pill pg-tone-gray">' . h(lang('Paused')) . '</span>';
        $line = h($facts['on'] ? (($facts['reason'] === '') ? pg_dashboard_v2_keeper_today($facts) : $facts['reason']) : lang('Paused: no duty starts and one at work stops. Its permission stays as it is.'));
        // A reason is a sentence of its own, so the wake has a line under it.
        $wake = ($facts['on'] && ($facts['reason'] !== '') && ($facts['next'] > 0)) ? '<p class="pg-dash-keeper-line">' . h(pg_dashboard_v2_keeper_wake($facts['next'])) . '</p>' : '';
        $use = $facts['allowance'];

        // A day whose share cannot be read is no used-up day: no bar.
        if ($use['from'] !== 'unread') {
            $percent = ($use['day'] > 0) ? min(100, (int) round($use['used'] * 100 / $use['day'])) : 0;
            $label = h(lang('Used today'));
            $bar = '
                <div class="pg-dash-keeper-use' . (($percent >= 90) ? ' is-high' : '') . '">
                    <div class="pg-dash-keeper-use-line"><span>' . $label . '</span><span class="pg-tabular">'
                        . h(lang(array('string' => '{var:1} of {var:2} tokens', 'vars' => array(pg_format_number($use['used'], 0), pg_format_number($use['day'], 0))))) . '</span></div>
                    <div class="pg-dash-keeper-bar" role="progressbar" aria-label="' . $label . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $percent . '"><span style="width: ' . $percent . '%"></span></div>
                </div>';
        }
    }

    return '
            <div class="pg-dash-keeper" role="group" aria-labelledby="pg_dash_keeper_name">
                <span class="pg-icon-tile pg-icon-tile-lg pg-tone-teal" aria-hidden="true"><i class="bi bi-house-check"></i></span>
                <div class="pg-dash-keeper-text">
                    <div class="pg-dash-keeper-head"><strong class="pg-dash-keeper-name" id="pg_dash_keeper_name">' . h(lang('Site keeper')) . '</strong>' . $pill . '</div>
                    <p class="pg-dash-keeper-line">' . $line . '</p>' . $wake . '
                </div>' . $bar . '
                <a class="pg-dash-btn" id="pg_dash_keeper_open" href="site_keeper.php"' . (($facts !== null) ? ' aria-labelledby="pg_dash_keeper_open pg_dash_keeper_name"' : '') . '>' . h($button) . '</a>
            </div>';
}

/**
 * The line of a keeper at work: the jobs run today, what they changed, what
 * waits for a person and the next wake. Pure but for lang() and the site's
 * date format.
 *
 * @param array $facts pg_dashboard_v2_keeper_facts()
 * @return string plain text
 */
function pg_dashboard_v2_keeper_today($facts)
{
    $parts = array(lang('No job has run today'));

    if (($facts['runs'] + $facts['changes']) > 0) {
        $parts = array(
            lang(array('string' => '{var:1} job{suffix:1} run today', 'vars' => array(pg_format_number($facts['runs'], 0)), 'suffix' => array(($facts['runs'] === 1) ? '' : 's'))),
            lang(array('string' => '{var:1} change{suffix:1} made', 'vars' => array(pg_format_number($facts['changes'], 0)), 'suffix' => array(($facts['changes'] === 1) ? '' : 's'))),
        );
    }

    if ($facts['waits'] > 0) {
        $parts[] = lang(array('string' => '{var:1} waiting for you', 'vars' => pg_format_number($facts['waits'], 0)));
    }

    if ($facts['next'] > 0) {
        $parts[] = pg_dashboard_v2_keeper_wake($facts['next']);
    }

    return implode(' · ', $parts);
}

/**
 * When the keeper wakes next, in the words of the keeper's screen.
 *
 * @param int $at unix time
 * @return string plain text
 */
function pg_dashboard_v2_keeper_wake($at)
{
    return lang(array('string' => 'Next wake: {var:1}', 'vars' => pg_short_time_text($at)));
}
