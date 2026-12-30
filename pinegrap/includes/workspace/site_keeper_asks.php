<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a person asks of the Site keeper on its screen: "Tell the keeper"
 * under the duties, "Good" and "Not like this" in a run, how an urgent mail
 * goes on until somebody has seen it, and the switch of the mail for a silent
 * site. The acts themselves are the keeper's own functions
 * (site_keeper_person.php, site_keeper_lesson.php, site_keeper_seen.php,
 * fn/site_keeper_heartbeat.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_FUNCTIONS_DIR')) {
    http_response_code(403);
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_heartbeat.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lesson.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_seen.php');

/**
 * The page opened from an urgent mail's link: the mail goes no further, and
 * the person is told so. Nothing for a mark that waits no longer.
 *
 * @param array $viewer
 * @param mixed $mark   keeper_seen of the address
 * @return string HTML
 */
function ws_keeper_seen_opened_html($viewer, $mark)
{
    return (ws_site_keeper_ready() && ws_keeper_seen_mark($viewer, $mark))
        ? '<div class="alert theme-success small py-3 mb-3" role="status">' . h(lang('You have seen this mail, so it goes to nobody else.')) . '</div>' : '';
}

/**
 * "Tell the keeper": one order in a person's words for a duty, under the
 * list of duties. Pure but for lang().
 *
 * @param array $duties duty key => name, those that can start now
 * @return string HTML, '' where none can
 */
function ws_keeper_tell_html($duties)
{
    if (!$duties) {
        return '';
    }

    $options = '';

    foreach ($duties as $key => $name) {
        $options .= '<option value="' . h($key) . '">' . h($name) . '</option>';
    }

    return pg_sub_fold(lang('Tell the keeper'), '', '<div class="ws-keeper-tell" data-ws-keeper-form>'
        . '<div><label class="pg-field-label" for="ws-keeper-tell-duty">' . h(lang('With the rights of the duty')) . '</label><select class="pg-input" id="ws-keeper-tell-duty" name="key">' . $options . '</select></div>'
        . '<div><label class="pg-field-label" for="ws-keeper-tell-order">' . h(lang('What should it do now?')) . '</label><textarea class="pg-input" id="ws-keeper-tell-order" name="order" rows="3" maxlength="' . (int) WS_KEEPER_ORDER_MAX . '" aria-describedby="ws-keeper-tell-help"></textarea>'
        . '<p class="pg-field-help mb-0" id="ws-keeper-tell-help">' . h(lang('One run does this in the place of the duty\'s own text. It may do no more than the duty is allowed, and its tokens count on you.')) . '</p></div>'
        . '<div><button type="button" class="pg-button pg-button-quiet" data-ws-keeper-do="ws_site_keeper_tell" data-once><i class="bi bi-send" aria-hidden="true"></i>' . h(lang('Send')) . '</button></div></div>');
}

/**
 * What a person said of a run before, '' for nothing.
 *
 * @param array $keeper
 * @param array $job    ws_assist_jobs row
 * @return string
 */
function ws_keeper_judged_said($keeper, $job)
{
    foreach (ws_keeper_lines($keeper, ws_keeper_lesson_duty($keeper, $job)) as $line) {
        if (($line['kind'] === 'lesson') && ((int) $line['job'] === (int) $job['id']) && (strpos($line['about'], WS_KEEPER_JUDGED) === 0)) {
            return (string) $line['text'];
        }
    }

    return '';
}

/**
 * "Good" and "Not like this" in a run that ended, of a duty that is still
 * allowed. Pure but for lang().
 *
 * @param array  $job  ws_assist_jobs row
 * @param string $duty ws_keeper_lesson_duty()
 * @param string $said ws_keeper_judged_said()
 * @return string HTML
 */
function ws_keeper_judge_html($job, $duty, $said)
{
    if (($duty === '') || ((int) $job['finished_at'] < 1)) {
        return '';
    }

    $id = 'ws-keeper-judge-' . (int) $job['id'];
    $button = function ($good, $label, $icon) use ($job) {
        return '<button type="button" class="pg-button pg-button-quiet" data-ws-keeper-run-judge="' . $good . '"><i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($label) . '</button>';
    };

    return '<div class="ws-keeper-judge"><label class="pg-field-label" for="' . $id . '">' . h(lang('How was this run?')) . '</label>'
        . '<input type="text" class="pg-input" id="' . $id . '" maxlength="' . (WS_KEEPER_LINE_MAX - 160) . '" placeholder="' . h(lang('What to change or keep')) . '" aria-describedby="' . $id . '-help">'
        . '<div class="d-flex flex-wrap gap-2 mt-2">' . $button('1', lang('Good'), 'bi-hand-thumbs-up') . $button('0', lang('Not like this'), 'bi-hand-thumbs-down') . '</div>'
        . '<p class="pg-field-help mb-0" id="' . $id . '-help">' . h(($said !== '') ? $said : lang('It stands in the notebook, and the next runs of the duty read it.')) . '</p></div>';
}

/**
 * How an urgent mail goes on until it is seen, on the card "Report". Pure
 * but for lang().
 *
 * @param string[] $to  ws_keeper_report_to()
 * @param array    $row ws_keeper_seen_read()
 * @param int      $now
 * @return string HTML, '' where nobody is mailed
 */
function ws_keeper_seen_html($to, $row, $now)
{
    if (!$to) {
        return '';
    }

    $away = ($row['away']['until'] > (int) $now) && in_array($row['away']['deputy'], $to, true);
    $options = '';

    foreach ($to as $address) {
        $options .= '<option value="' . h($address) . '"' . (($away && ($row['away']['deputy'] === $address)) ? ' selected' : '') . '>' . h($address) . '</option>';
    }

    // With one address there is nobody who could stand in.
    $deputy = (count($to) < 2) ? '' : '<div><label class="pg-field-label" for="ws-keeper-away">' . h(lang('Somebody is away until')) . '</label><input type="date" class="pg-input" id="ws-keeper-away" data-pg-date autocomplete="off" name="until" min="' . date('Y-m-d', (int) $now) . '" value="' . ($away ? date('Y-m-d', $row['away']['until'] - 1) : '') . '"></div>'
        . '<div><label class="pg-field-label" for="ws-keeper-deputy">' . h(lang('Until then it goes first to')) . '</label><select class="pg-input" id="ws-keeper-deputy" name="deputy">' . $options . '</select></div>';

    return '<div class="ws-keeper-part"><h3 class="pg-group-label mb-0">' . h(lang('Urgent mails')) . '</h3>'
        . '<p class="pg-field-help mb-0">' . h(lang('An urgent mail goes to the first address. Until somebody has opened its link “Seen” it goes on to the next one, and at last to every administrator.') . ' ' . lang('Only an administrator of this site can mark it as seen, after signing in: at any other address it is read, and still goes on.')) . '</p>'
        . '<div class="ws-keeper-summary" data-ws-keeper-form><div><label class="pg-field-label" for="ws-keeper-seen-wait">' . h(lang('It goes on after, in minutes')) . '</label><input type="number" class="pg-input" id="ws-keeper-seen-wait" name="wait" min="' . WS_KEEPER_SEEN_WAIT_LEAST . '" max="' . WS_KEEPER_SEEN_WAIT_MOST . '" step="1" value="' . (int) $row['wait'] . '"></div>'
        . $deputy . '<button type="button" class="pg-button pg-button-quiet" data-ws-keeper-do="ws_site_keeper_seen">' . h(lang('Save')) . '</button></div></div>';
}

/**
 * The switch of the mail the licence service sends when the site is silent.
 * Pure but for lang().
 *
 * @param string[] $to ws_keeper_report_to()
 * @param bool     $on
 * @return string HTML
 */
function ws_keeper_beat_html($to, $on)
{
    return '<div class="ws-keeper-part"><div class="ws-keeper-may-head"><h3 class="pg-group-label mb-0" id="ws-keeper-beat">' . h(lang('A mail when the site is silent')) . '</h3>'
        . '<input type="checkbox" class="pg-switch" aria-labelledby="ws-keeper-beat" aria-describedby="ws-keeper-beat-help" data-ws-keeper-do="ws_site_keeper_beat"' . ($on ? ' checked' : '') . '></div>'
        . '<p class="pg-field-help mb-0 text-break" id="ws-keeper-beat-help">' . h(pg_keeper_beat_text($to)) . '</p></div>';
}

/**
 * The acts of these parts, but for a run's judgement (ws_keeper_runs_action()).
 *
 * @param string $action
 * @param array  $viewer
 * @param array  $request key, order, start_token (`token` of a panel request
 *                        is the CSRF token); wait, until, deputy; on
 * @param int    $now
 * @return array ws_action_ok() or ws_action_error()
 */
function ws_keeper_asks_action($action, $viewer, $request, $now)
{
    if ($action === 'ws_site_keeper_seen') {
        $done = ws_keeper_seen_save($viewer, $request['wait'] ?? '', $request['until'] ?? null, $request['deputy'] ?? '', $now);
    } elseif ($action === 'ws_site_keeper_beat') {
        $done = pg_keeper_beat_save($viewer, !empty($request['on']));
    } else {
        $order = ($action === 'ws_site_keeper_tell') ? ($request['order'] ?? '') : '';

        // An empty order would run the duty's own text, which nobody asked for here.
        if (($action === 'ws_site_keeper_tell') && (!is_string($order) || (trim($order) === ''))) {
            return ws_action_error(lang('Write what it should do.'));
        }

        $done = ws_keeper_run_for($viewer, is_string($request['key'] ?? null) ? $request['key'] : '', $order, $request['start_token'] ?? '', $now);
    }

    if (!$done['ok']) {
        return ws_action_error($done['error']);
    }

    // The run's record is made a moment after its start, so there is nothing
    // to open yet.
    return ws_action_ok(isset($done['run_id']) ? array('said' => lang('It has started. In a moment it stands under “Latest runs”: open this page again to read it.')) : array('url' => 'site_keeper.php'));
}
