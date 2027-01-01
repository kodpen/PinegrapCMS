<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Runs" on the Site keeper's screen: the runs of its duties,
 * the newest first, each opening the job record the flows' run view draws,
 * what woke it, why it was cut, what it wrote at its end and "Undo this
 * run" with the reason a person gives. A run is read as it is opened.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lesson.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asks.php');

/** The runs drawn at once; "Older runs" brings as many more. */
define('WS_KEEPER_RUNS_SHOWN', 20);

/**
 * The runs of the keeper the site has, the newest first, one more than is
 * drawn. A trial is no run, and one from before this keeper is another's.
 *
 * @param array  $keeper ws_site_keeper()
 * @param string $duty   its key, '' for every duty
 * @param int    $before a run's number: only older ones, 0 for the newest
 * @return array[] ws_assist_jobs, with undone: its changes that were taken back
 */
function ws_keeper_runs($keeper, $duty, $before)
{
    return (array) db_items("SELECT id, node_id, status, outcome, proposed, applied, error, tokens_in, tokens_out, created_at, started_at, finished_at,
            (SELECT COUNT(*) FROM ws_ai_changes c WHERE c.assist_job_id = ws_assist_jobs.id AND c.status = 'undone') AS undone,
            IF(outcome IN ('nothing', 'rejected'), log, '') AS log FROM ws_assist_jobs
        WHERE flow_id IN (SELECT id FROM ws_flows WHERE owner_id = '" . PG_SITE_KEEPER_ID . "') AND actor_id = '" . PG_SITE_KEEPER_ID . "' AND trial = 0
            AND created_at >= '" . (int) $keeper['created_at'] . "'"
        . (($duty !== '') ? " AND node_id = '" . e('d_' . $duty) . "'" : '') . (($before > 0) ? " AND id < '" . (int) $before . "'" : '')
        . " ORDER BY id DESC LIMIT " . (WS_KEEPER_RUNS_SHOWN + 1));
}

/**
 * One run of this keeper, whole.
 *
 * @param array $keeper ws_site_keeper()
 * @param int   $id
 * @return array|null ws_assist_jobs
 */
function ws_keeper_run_of($keeper, $id)
{
    $job = (!empty($keeper['living']) && ($id > 0)) ? ws_assist_job($id) : null;

    return ($job && pg_user_id_is_keeper($job['actor_id']) && ((int) $job['trial'] === 0) && ((int) $job['created_at'] >= (int) $keeper['created_at'])) ? $job : null;
}

/**
 * The rows of a list of runs, each a fold whose body is asked as it opens,
 * and "Older runs" where there are more. Pure but for lang().
 *
 * @param array[] $runs  ws_keeper_runs()
 * @param array   $names duty key => name, ws_keeper_report_duties()
 * @param int     $open  the run that is drawn open, 0 for none
 * @return string HTML, '' for none
 */
function ws_keeper_runs_rows_html($runs, $names, $open = 0)
{
    $html = '';

    foreach (array_slice($runs, 0, WS_KEEPER_RUNS_SHOWN) as $run) {
        $key = (string) preg_replace('/^d_/', '', (string) $run['node_id']);
        $pill = ws_keeper_run_pill($run);
        $html .= '<details class="pg-sub-fold" data-ws-keeper-run="' . (int) $run['id'] . '"' . (((int) $run['id'] === $open) ? ' open' : '') . '><summary class="pg-sub-fold-head"><span class="pg-sub-fold-name">' . h($names[$key] ?? lang('A duty that is no longer there')) . '</span>'
            . '<span class="pg-sub-fold-state pg-tabular">' . h(ws_keeper_run_time((int) $run['started_at'] ?: (int) $run['created_at'])) . '</span>'
            . '<span data-ws-keeper-run-state class="pg-pill pg-tone-' . h($pill['tone']) . '">' . h($pill['label']) . '</span><i class="bi bi-chevron-down pg-sub-fold-chevron" aria-hidden="true"></i></summary>'
            . '<div class="pg-sub-fold-body" data-ws-keeper-run-body aria-live="polite"><p class="pg-text-2 mb-0">' . h(lang('Loading…')) . '</p></div><div role="status" data-ws-keeper-run-says></div></details>';
    }

    if (count($runs) > WS_KEEPER_RUNS_SHOWN) {
        $html .= '<div data-ws-keeper-older><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-runs="' . (int) $runs[WS_KEEPER_RUNS_SHOWN - 1]['id'] . '">' . h(lang('Older runs')) . '</button></div>';
    }

    return $html;
}

/**
 * What of a run's changes stands, for its pill. Pure.
 *
 * @param array $run applied, undone
 * @return array applied, undone
 */
function ws_keeper_run_stands($run)
{
    $undone = (int) ($run['undone'] ?? 0);

    return array('applied' => max(0, (int) $run['applied'] - $undone), 'undone' => $undone);
}

/**
 * A run's pill in the list. Pure but for lang().
 *
 * @param array $run ws_keeper_runs()
 * @return array label, tone
 */
function ws_keeper_run_pill($run)
{
    return ws_assist_job_pill($run, ws_assist_card_state($run, 1), array('pending' => max(1, (int) $run['proposed'] - (int) $run['applied']), 'questions' => 0) + ws_keeper_run_stands($run));
}

/**
 * When a run was: "24.12 16:05", with its year where that is another one.
 *
 * @param int $time
 * @return string
 */
function ws_keeper_run_time($time)
{
    return pg_short_time_text($time, (date('Y', (int) $time) === date('Y')) ? 'day_and_time' : 'date_and_time');
}

/**
 * "Runs". Pure but for lang().
 *
 * @param array[] $runs  ws_keeper_runs()
 * @param array   $names duty key => name
 * @param array|null $open the run a link leads to, drawn open: in its place, or
 *                       over the list where it is older
 * @return string HTML
 */
function ws_keeper_runs_html($runs, $names, $open = null)
{
    $rows = $runs ? ws_keeper_runs_rows_html($runs, $names, $open ? (int) $open['id'] : 0) : ws_keeper_runs_none_html();
    $rows = ($open && (strpos($rows, 'data-ws-keeper-run="' . (int) $open['id'] . '"') === false)) ? ws_keeper_runs_rows_html(array($open), $names, (int) $open['id']) . $rows : $rows;
    $options = '<option value="">' . h(lang('All duties')) . '</option>';

    foreach ($names as $key => $name) {
        $options .= '<option value="' . h($key) . '">' . h($name) . '</option>';
    }

    return '<section class="pg-card ws-keeper-card" aria-labelledby="ws-keeper-runs"><div class="ws-keeper-may-head"><h2 class="pg-title-section mb-0" id="ws-keeper-runs">' . h(lang('Latest runs')) . '</h2>'
        . (($runs && (count($names) > 1)) ? '<select class="pg-input ws-keeper-runs-of" data-ws-keeper-runs-of aria-label="' . h(lang('Show the runs of')) . '">' . $options . '</select>' : '') . '</div>'
        . '<div class="ws-keeper-allow ws-keeper-kept" data-ws-keeper-run-list data-undo-title="' . h(lang('Undo this run?')) . '" data-undo-message="' . h(lang('Every change of this run that can still be undone goes back as it was.')) . '">' . $rows . '</div></section>';
}

/**
 * What stands where there is no run. Pure but for lang().
 *
 * @return string HTML
 */
function ws_keeper_runs_none_html()
{
    return '<p class="pg-text-2 mb-0">' . h(lang('No run yet. Each run stands here with what it read, changed and left.')) . '</p>';
}

/**
 * What woke a run, by the key its flow was started with. Pure but for lang().
 *
 * @param string $wake    keeper_run.wake of the job's config
 * @param bool   $carries it goes on with a run that was cut
 * @return string '' where it is not known
 */
function ws_keeper_run_woke($wake, $carries = false)
{
    if ($carries) {
        return lang('Goes on with a run that was cut');
    }

    $said = array('at' => lang('Woken at its time'), 'event' => lang('Woken by an event on the site'), 'wake' => lang('Woken by a wake it had set itself'));

    return $said[explode(':', (string) $wake, 2)[0]] ?? '';
}

/**
 * The job record of a run for an administrator, with every record it
 * worked on named as they may read it.
 *
 * @param array $viewer
 * @param array $job    ws_keeper_run_of()
 * @return array record (ws_assist_record_data()), told (its own words may be shown)
 */
function ws_keeper_run_record($viewer, $job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    $id = (int) $job['id'];
    $items = ws_assist_api_items_as_read($viewer, (array) db_items("SELECT * FROM ws_assist_items WHERE job_id = '" . $id . "' ORDER BY position, id"));
    $changes = ws_assist_changes_weighed(array_merge((array) db_items("SELECT id, assist_job_id, record_type, record_id, status FROM ws_ai_changes WHERE assist_job_id = '" . $id . "' ORDER BY id"), ws_assist_design_rows(array($id))));
    $reader = ws_assist_record_reader($viewer, $job, true);
    $reader['sees'] = ws_assist_record_kinds($viewer);
    $reader['closed'] = ws_assist_card_closed($viewer, $job, array_merge($items, $changes));

    return array('record' => ws_assist_record_data($job, $items, $changes, $reader, time()), 'told' => !empty($reader['told']) && ws_assist_records_open($reader, array_merge($items, $changes)));
}

/**
 * The changes of a run this person has undone, one for each kind of change
 * that left a lesson: where the reason they give is written.
 *
 * @param array $viewer
 * @param array $keeper
 * @param int   $job_id
 * @return int[] ws_ai_changes ids
 */
function ws_keeper_run_undone($viewer, $keeper, $job_id)
{
    $kinds = array();

    foreach (ws_keeper_lines($keeper) as $line) {
        if (($line['kind'] === 'lesson') && empty($line['no']) && ($line['job'] === (int) $job_id)) {
            $kinds[$line['about']] = true;
        }
    }

    $out = array();

    foreach ($kinds ? (array) db_items("SELECT id, record_type, action FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job_id . "' AND status = 'undone' AND undone_by = '" . (int) $viewer['id'] . "' ORDER BY id") : array() as $change) {
        $about = $change['record_type'] . '.' . $change['action'];

        if (isset($kinds[$about])) {
            $out[$about] = (int) $change['id'];
        }
    }

    return array_values($out);
}

/**
 * Did the run ask for something its permission does not hold? Words taken
 * out of its report and a change that rested on nothing it read are refused
 * too, as is one that stands already or was turned down, and a wider
 * permission would not help them. Pure.
 *
 * @param array $lines ws_assist_log_lines()
 * @return bool
 */
function ws_keeper_run_wanted_more($lines)
{
    foreach ($lines as $line) {
        if (((string) $line['kind'] === 'refused') && !in_array((string) ($line['values']['why'] ?? ''), array('unsaid', 'unread', 'twin', 'own_twin', 'dismissed', 'dismissed_twin', 'factless', 'source_gone'), true)) {
            return true;
        }
    }

    return false;
}

/**
 * A run's closing words with each tagged record as its reader may read it:
 * its title, the name of its kind where they may not open it. A tag beside
 * the title it stands for goes, the lines stay as written.
 *
 * @param array  $viewer
 * @param string $words
 * @return string plain text
 */
function ws_keeper_run_words($viewer, $words)
{
    $words = ws_loose_tags_read($words);
    $tokens = ws_tokens($words);

    if (!$tokens) {
        return $words;
    }

    $refs = ws_refs_resolve($viewer, $tokens);
    $words = ws_loose_tags_read($words, function () use ($refs) {
        return ws_loose_tag_labels($refs);
    }, true);

    return (string) preg_replace_callback('/<[@#](' . ws_token_types_pattern() . '):([0-9]{1,10})>/', function ($found) use ($refs) {
        $ref = $refs[$found[1] . ':' . (int) $found[2]] ?? array();

        return (string) ($ref['plain'] ?? ($ref['label'] ?? $found[0]));
    }, $words);
}

/**
 * A run as it opens.
 *
 * @param array $viewer
 * @param array $keeper  ws_site_keeper()
 * @param array $job     ws_keeper_run_of()
 * @param bool  $offered whether the permission can be changed here
 * @return string HTML
 */
function ws_keeper_run_html($viewer, $keeper, $job, $offered)
{
    $shown = ws_keeper_run_record($viewer, $job);
    $config = json_decode((string) $job['config'], true);
    $cut = ws_keeper_job_cut($job['id']);
    $summary = $shown['told'] ? ws_keeper_run_words($viewer, trim((string) $job['summary'])) : '';
    $id = 'ws-keeper-why-' . (int) $job['id'];
    $kicker = implode(' · ', array_filter(array(ws_keeper_run_woke((string) ($config['keeper_run']['wake'] ?? ''), !empty(ws_site_keeper_wake_of((int) $job['run_id'])['carries'])), lang(array('string' => 'Run number {var:1}', 'vars' => (int) $job['run_id']))), 'strlen'));
    $kept = array_values(array_filter(ws_assist_log_lines((string) $job['log']), function ($line) {
        return (string) $line['kind'] === 'not_translated';
    }));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_languages.php');
    $place = $kept ? ws_keeper_translated_link($viewer, (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) ($kept[0]['values']['record_id'] ?? 0) . "'")) : '';
    $refused = ws_keeper_run_wanted_more(ws_assist_log_lines((string) $job['log']));

    return (isset($cut['looked']) ? '<div class="alert theme-warning small py-3 mb-0">' . h($shown['told'] ? ws_keeper_cut_said($cut) : ws_assist_card_stop_reason(array(array('kind' => 'stopped', 'values' => $cut)))) . '</div>' : '')
        . (($summary !== '') ? '<div><div class="pg-group-label mb-3">' . h(lang('What it wrote at its end')) . '</div><div class="ws-keeper-run-words">' . nl2br(h($summary)) . '</div>'
            . (ws_outside_words_read($job) ? '<div class="pg-text-meta mt-1"><i class="bi bi-chat-left-quote" aria-hidden="true"></i> ' . h(lang('Written after reading words from outside your team')) . '</div>' : '') . '</div>' : '')
        . ((!$shown['told'] && ((string) $job['summary'] !== '')) ? '<p class="pg-text-2 mb-0">' . h(lang('It read records you may not open, so what it wrote is not shown.')) . '</p>' : '')
        . ws_assist_record_html($shown['record'], $kicker)
        . (($place !== '') ? '<p class="pg-text-2 mb-0">' . h(lang('What it published stays in one language, as its contents are not in the translation.')) . $place . '</p>' : '')
        . (($refused && $offered) ? '<p class="pg-text-2 mb-0">' . h(lang('It wanted something its permission does not hold.')) . ' <a href="site_keeper.php?step=2">' . h(lang('Change the duties')) . '</a></p>' : '')
        . (ws_keeper_run_undone($viewer, $keeper, (int) $job['id']) ? '<div><label class="pg-field-label" for="' . $id . '">' . h(lang('Why did you undo it?')) . '</label><div class="ws-keeper-share-row"><input type="text" class="pg-input ws-keeper-why" id="' . $id . '" maxlength="300" aria-describedby="' . $id . '-help">'
            . '<button type="button" class="pg-button pg-button-quiet" data-ws-keeper-run-why="' . (int) $job['id'] . '">' . h(lang('Save')) . '</button></div><p class="pg-field-help mb-0" id="' . $id . '-help">' . h(lang('It stands in the notebook, and the next runs of the duty read it.')) . '</p></div>' : '')
        . ws_keeper_judge_html($job, ws_keeper_lesson_duty($keeper, $job), ws_keeper_judged_said($keeper, $job));
}

/**
 * The acts of "Runs": more of the list, one run, its Undo and the reason.
 *
 * @param string $action
 * @param array  $viewer
 * @param array  $request duty, before (the list); key (a run); value (the reason); good (a judgement)
 * @return array ws_action_ok() with html and, after an act, said; or ws_action_error()
 */
function ws_keeper_runs_action($action, $viewer, $request)
{
    $text = function ($name) use ($request) {
        return is_scalar($request[$name] ?? null) ? (string) $request[$name] : '';
    };
    $keeper = ws_site_keeper();

    if ($action === 'ws_site_keeper_runs') {
        $runs = !empty($keeper['living']) ? ws_keeper_runs($keeper, $text('duty'), (int) $text('before')) : array();

        return ws_action_ok(array('html' => $runs ? ws_keeper_runs_rows_html($runs, ws_keeper_report_duties($keeper)) : ws_keeper_runs_none_html()));
    }

    $job = ws_keeper_run_of($keeper, (int) $text('key'));

    if (!$job) {
        return ws_action_error(lang('That job could not be found.'));
    }

    $said = '';

    if ($action === 'ws_site_keeper_run_undo') {
        $done = ws_assist_undo_run($viewer, $job['id']);
        $said = $done['ok'] ? $done['text'] : '';
    } elseif ($action === 'ws_site_keeper_run_why') {
        $wrote = trim($text('value')) !== '';
        $done = array('ok' => false, 'error' => $wrote ? lang('That line is no longer in the notebook.') : lang('Write the reason first.'));

        foreach ($wrote ? ws_keeper_run_undone($viewer, $keeper, (int) $job['id']) : array() as $change_id) {
            $done = ws_keeper_lesson_why($viewer, $change_id, $text('value'));

            if (!$done['ok']) {
                break;
            }
        }

        $said = $done['ok'] ? lang('The reason is in the notebook.') : '';
    }

    if ($action === 'ws_site_keeper_run_judge') {
        $done = ws_keeper_judge($viewer, (int) $job['id'], !empty($request['good']), $text('value'), time());
        $said = $done['ok'] ? lang('It stands in the notebook now.') : '';
    }

    if (isset($done) && !$done['ok']) {
        return ws_action_error($done['error']);
    }

    // Read anew: an undo has written into its log.
    $job = ws_keeper_run_of($keeper, (int) $job['id']);

    return ws_action_ok(array('html' => ws_keeper_run_html($viewer, $keeper, $job, ws_site_keeper_offered()), 'said' => $said,
        'state' => ws_keeper_run_pill($job + array('undone' => (int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'undone'")))));
}
