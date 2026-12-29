<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Waiting wakes" on the Site keeper's screen: the single wakes
 * its runs set to look at something again, each removable. The note is the
 * assistant's words and is drawn as text. They are kept by
 * site_keeper_single_wakes.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');

/**
 * The next times of the duties with the single wakes among them, the sooner
 * of the two for each. Pure.
 *
 * @param array   $next    ws_site_keeper_next_wakes()
 * @param array[] $waiting ws_site_keeper_wakes_waiting()
 * @param int     $now
 * @return array duty key => unix time
 */
function ws_keeper_wakes_with_single($next, $waiting, $now)
{
    foreach ($waiting as $wake) {
        if (($wake['due_at'] > (int) $now) && (!isset($next[$wake['duty']]) || ($wake['due_at'] < $next[$wake['duty']]))) {
            $next[$wake['duty']] = $wake['due_at'];
        }
    }

    return $next;
}

/**
 * "Waiting wakes". Pure but for lang().
 *
 * @param array[] $waiting ws_site_keeper_wakes_waiting()
 * @param int     $now
 * @return string HTML
 */
function ws_keeper_wakes_html($waiting, $now)
{
    $rows = '';

    foreach ($waiting as $wake) {
        $name = ($wake['name'] !== '') ? $wake['name'] : lang('A duty that is no longer there');
        $time = pg_short_time_text($wake['due_at']);
        // One that is due waits for the keeper or its duty to go on.
        $rows .= '<li class="ws-keeper-note-row"><div class="ws-keeper-note-text"><div><strong>' . h($time) . '</strong> · ' . h($name) . '</div>'
            . (!empty($wake['carries']) ? '<div>' . h(lang('A ceiling cut its run, so it goes on where that one stopped.')) . '</div>' : (($wake['note'] !== '') ? '<div>' . h($wake['note']) . '</div>' : ''))
            . '<div class="pg-text-meta">' . h(lang(array('string' => 'Set on {var:1}', 'vars' => pg_short_time_text($wake['set_at']))) . (($wake['due_at'] <= (int) $now) ? ' · ' . lang('due, runs as soon as it can') : '')) . '</div>'
            . ($wake['outside'] ? '<div class="pg-text-meta"><i class="bi bi-chat-left-quote" aria-hidden="true"></i> ' . h(lang('Written after reading words from outside your team')) . '</div>' : '') . '</div>'
            . '<button type="button" class="pg-icon-button pg-icon-button-sm" data-ws-keeper-do="ws_site_keeper_wake_remove" data-key="' . (int) $wake['id'] . '" aria-label="' . h(lang('Remove') . ': ' . $time . ' ' . $name) . '" title="' . h(lang('Remove')) . '"><i class="bi bi-trash" aria-hidden="true"></i></button></li>';
    }

    return '<section class="pg-card ws-keeper-card" data-ws-keeper-part="wakes" aria-labelledby="ws-keeper-wakes"><div><h2 class="pg-title-section mb-0" id="ws-keeper-wakes" tabindex="-1">' . h(lang('Waiting wakes')) . '</h2>'
        . '<p class="pg-text-2 mb-0 mt-1">' . h(lang('It sets one itself when it wants to look at something again, and the site sets one when a ceiling cut its run.')) . '</p></div>'
        . (($rows !== '') ? '<ul class="ws-keeper-note-list">' . $rows . '</ul>' : '<p class="pg-text-2 mb-0">' . h(lang('None waits now.')) . '</p>') . '</section>';
}

/**
 * Removes one and draws the card again.
 *
 * @param array $viewer
 * @param int   $id
 * @param int   $now
 * @return array ws_action_ok() with part, html and said, or ws_action_error()
 */
function ws_keeper_wakes_action($viewer, $id, $now)
{
    $done = ws_site_keeper_wake_remove($viewer, $id, $now);

    return $done['ok'] ? ws_action_ok(array('part' => 'wakes', 'html' => ws_keeper_wakes_html(ws_site_keeper_wakes_waiting($viewer, ws_keeper_report_duties(ws_site_keeper())), $now), 'said' => lang('The wake is removed.')))
        : ws_action_error($done['error']);
}
