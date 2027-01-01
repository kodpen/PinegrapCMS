<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Rehearse" on the Site keeper's screens: a duty's card of the
 * step "Permission" and its fold of "This week". It says before the press
 * that a rehearsal reads and changes nothing, and after it what the duty
 * would have done (site_keeper_rehearsal.php runs it). The page asks again
 * until it ended (assets/js/site_keeper_rehearsal.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_runs.php');

/**
 * The person's last rehearsal, by the duty it was of. The page draws this one
 * alone: each found takes about twenty queries, and one at a time runs. One
 * whose duty has changed since says nothing of the duty as it is.
 *
 * @param array $viewer
 * @param array $plan ws_keeper_plan()
 * @return array duty key => ws_assist_jobs row, one entry at most
 */
function ws_keeper_rehearsal_last($viewer, $plan)
{
    $job = db_item("SELECT * FROM ws_assist_jobs WHERE flow_id = 0 AND actor_id = '" . (int) $viewer['id'] . "' AND trial = 1 AND node_id LIKE '~k%' ORDER BY id DESC LIMIT 1");
    $rehearsed = ws_keeper_rehearsed($job ?: null);
    $duty = $rehearsed ? ws_keeper_plan_duty($plan, $rehearsed['key']) : null;

    // Written and read back once, as the job's own copy was.
    return ($duty && (ws_keeper_duty(json_decode((string) json_encode($duty), true)) === $rehearsed)) ? array($rehearsed['key'] => $job) : array();
}

/**
 * Whether a rehearsal is still at work. Pure.
 *
 * @param array $job ws_assist_jobs row
 * @return bool
 */
function ws_keeper_rehearsal_open($job)
{
    return in_array((string) $job['status'], array('queued', 'running'), true);
}

/**
 * The place of a duty's rehearsal: what it is, its button and the last one.
 *
 * @param array      $viewer
 * @param array      $duty ws_keeper_duty()
 * @param array|null $job  of ws_keeper_rehearsal_last()
 * @return string HTML
 */
function ws_keeper_rehearsal_place_html($viewer, $duty, $job)
{
    $open = $job && ws_keeper_rehearsal_open($job);
    $id = 'ws-keeper-rehearsal-' . $duty['key'];

    return '<div data-ws-keeper-rehearsal="' . h($duty['key']) . '"' . ($open ? ' data-job="' . (int) $job['id'] . '"' : '') . ' data-lost="' . h(lang('The connection was lost. Try again.')) . '">'
        . '<div class="pg-card-inner"><div class="pg-value-row"><span class="pg-value-row-text"><span class="pg-value-row-name">' . h(lang('Rehearsal')) . '</span>'
        . '<span class="pg-value-row-line" id="' . h($id) . '">' . h(lang('Does this duty once, now, over the last seven days. It only reads: it changes nothing and sends nothing. Its tokens count as yours.')) . '</span></span>'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-rehearse aria-describedby="' . h($id) . '" aria-label="' . h(lang('Rehearse') . ': ' . ws_site_keeper_duty_name($duty)) . '"' . ($open ? ' disabled' : '') . '><i class="bi bi-play-circle" aria-hidden="true"></i>' . h(lang('Rehearse')) . '</button></div></div>'
        . '<div role="status" class="pg-text-2 my-3" data-ws-keeper-rehearsal-says>' . ($open ? h(ws_keeper_rehearsal_said(true, false)) : '') . '</div>'
        . '<div data-ws-keeper-rehearsal-found>' . (($job && !$open) ? ws_keeper_rehearsal_found_html($viewer, $job) : '') . '</div></div>';
}

/**
 * Where a rehearsal stands, in a sentence. Pure but for lang().
 *
 * @param bool $open
 * @param bool $failed
 * @return string
 */
function ws_keeper_rehearsal_said($open, $failed)
{
    if ($open) {
        return lang('The rehearsal is under way. It can take some minutes; you can leave this page and come back.');
    }

    return $failed ? lang('The rehearsal could not be finished.') : lang('The rehearsal has ended.');
}

/**
 * What an ended rehearsal found: what the duty would have done, the rights it
 * lacked, its words, its record, and what it would take in a month.
 *
 * @param array $viewer
 * @param array $job    ws_assist_jobs row
 * @return string HTML
 */
function ws_keeper_rehearsal_found_html($viewer, $job)
{
    $found = ws_keeper_rehearsal($viewer, (int) $job['id']);

    if (!$found || !$found['ended']) {
        return '';
    }

    $shown = ws_keeper_run_record($viewer, $job);
    $record = $shown['record'];
    // Its proposals are held, so its own pill, figures and last line would
    // read as refused by a person.
    $record['pill'] = null;
    $record['figures'] = array_filter($record['figures'], function ($figure) {
        return !in_array($figure['key'], array('applied', 'rejected'), true);
    });
    $would = 0;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_record.php');

    foreach ($record['lines'] as $at => $line) {
        $would += ((string) $line['kind'] === 'would') ? 1 : 0;

        if ((string) $line['kind'] === 'ended') {
            $record['lines'][$at]['detail'] = ws_keeper_no_room_said(json_decode((string) $job['config'], true));
        }
    }

    // As the assistant wrote it: the job's own summary counts what was applied.
    $words = trim((string) (json_decode((string) $job['config'], true)['said']['text'] ?? $found['summary']));
    $requests = array_column((array) db_items("SELECT DISTINCT request_id FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND request_id > 0"), 'request_id');
    $entries = $requests ? array_merge(array(), ...array_values(ws_changes_map($viewer, $requests, 'request_id'))) : array();

    return ws_keeper_rehearsal_summary_html($found, $would, $shown['told'] ? $words : '', ($words !== '') && !$shown['told'])
        . ws_keeper_rehearsal_changes_html($entries)
        . pg_sub_fold(lang('What it did, step by step'), pg_short_time_text($job['finished_at'], 'day_and_time'), ws_assist_record_html($record, lang('Rehearsal · nothing is written')));
}

/**
 * The short of a rehearsal. Pure but for lang() and the catalogues.
 *
 * @param array  $found  ws_keeper_rehearsal()
 * @param int    $would  what it would have made beside its proposals
 * @param string $words  what it wrote at its end
 * @param bool   $hidden it wrote something this person may not read
 * @return string HTML
 */
function ws_keeper_rehearsal_summary_html($found, $would, $words, $hidden)
{
    $changes = count($found['changes']) + (int) $would;
    $alerts = array();

    if ($found['failed']) {
        $alerts[] = trim(ws_keeper_rehearsal_said(false, true) . ' ' . $found['error']);
    }

    if ($found['not_done']) {
        $alerts[] = lang('It wanted something its permission does not hold.') . ' ' . implode(', ', array_map('ws_keeper_named', $found['not_done']));
    }

    $says = array(($changes > 0) ? lang(array('string' => 'It would have made {var:1} change{suffix:1}.', 'vars' => $changes, 'suffix' => ($changes === 1) ? '' : 's')) : lang('It would have changed nothing.'));

    if ($found['mails'] > 0) {
        $says[] = lang(array('string' => 'It would have written to customers {var:1} time{suffix:1}.', 'vars' => $found['mails'], 'suffix' => ($found['mails'] === 1) ? '' : 's'));
    }

    $says[] = lang(array('string' => 'It took {var:1} tokens; as often as this duty starts, that is about {var:2} a month.', 'vars' => array(pg_format_number($found['tokens'], 0), pg_format_number($found['month'], 0))));

    return implode('', array_map(function ($alert) {
        return '<div class="alert theme-warning small py-3 mb-3">' . h($alert) . '</div>';
    }, $alerts))
        . '<p class="pg-text-2 mb-3">' . h(implode(' ', $says)) . '</p>'
        . (($words !== '') ? '<div class="ws-keeper-run-words mb-3">' . nl2br(h($words)) . '</div>' : '')
        . ($hidden ? '<p class="pg-text-2 mb-3">' . h(lang('It read records you may not open, so what it wrote is not shown.')) . '</p>' : '');
}

/**
 * The changes it would have made, each with the fields and their new values
 * as this person may read them. Pure.
 *
 * @param array[] $entries of ws_changes_map()
 * @return string HTML
 */
function ws_keeper_rehearsal_changes_html($entries)
{
    $rows = '';

    foreach ($entries as $entry) {
        $lines = '';

        foreach (empty($entry['hidden']) ? $entry['fields'] : array() as $field) {
            $lines .= '<span class="pg-value-row-line">' . h($field['label'] . ': ' . mb_strimwidth(trim(strip_tags((string) $field['to'])), 0, 200, '…')) . '</span>';
        }

        $rows .= '<div class="pg-value-row"><span class="pg-value-row-text"><span class="pg-value-row-name">' . (((string) $entry['record_html'] !== '') ? $entry['record_html'] : h($entry['record_label'] ?: $entry['type_label'])) . '</span>' . $lines . '</span></div>';
    }

    return ($rows !== '') ? '<div class="pg-group-label mb-3">' . h(lang('What it would have changed')) . '</div><div class="pg-card-inner mb-3">' . $rows . '</div>' : '';
}

/**
 * "Rehearse", and the page asking how far it is.
 *
 * @param string $action
 * @param array  $viewer
 * @param array  $request key (a duty's, or the job's number), channel_id (the
 *                        one chosen on the step "Permission")
 * @param int    $now
 * @return array ws_action_ok() with job, open, said and html, or ws_action_error()
 */
function ws_keeper_rehearsal_action($action, $viewer, $request, $now)
{
    $key = is_scalar($request['key'] ?? null) ? (string) $request['key'] : '';

    if ($action === 'ws_site_keeper_rehearse') {
        // The site looks as a run looks, so without the inspections of the
        // person's page.
        $done = ws_request_carry(function () use ($viewer, $key, $request, $now) {
            return ws_keeper_rehearse($viewer, $key, $now, ws_scheduled_draft_int($request['channel_id'] ?? 0));
        });

        return $done['ok'] ? ws_action_ok(array('job' => $done['job_id'], 'open' => true, 'said' => ws_keeper_rehearsal_said(true, false), 'html' => '')) : ws_action_error($done['error']);
    }

    $job = ws_assist_job((int) $key);

    if (ws_keeper_rehearsal($viewer, (int) $key) === null) {
        return ws_action_error(lang('That job could not be found.'));
    }

    if (ws_keeper_rehearsal_open($job)) {
        $most = (int) (json_decode((string) $job['config'], true)['time'] ?? WS_ASSIST_TIME);

        // The hourly look stops runs, not trials.
        if ((int) $now - (int) $job['started_at'] > $most) {
            ws_assist_job_stop($job, 'time');
            ws_assist_job_settle((int) $job['id']);
            $job = ws_assist_job((int) $job['id']);
        } else {
            ws_assist_kick_later();
        }
    }

    $open = ws_keeper_rehearsal_open($job);

    return ws_action_ok(array('job' => (int) $job['id'], 'open' => $open, 'said' => ws_keeper_rehearsal_said($open, (string) $job['outcome'] === 'failed'), 'html' => $open ? '' : ws_keeper_rehearsal_found_html($viewer, $job)));
}
