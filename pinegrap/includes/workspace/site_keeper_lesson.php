<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper learns from an Undo: a person who undoes
 * a change of its run leaves a line on the duty's page of the notebook
 * (site_keeper_notebook.php), written by the site and never taken out by the
 * keeper or the upkeep. The same kind of change undone in two runs is paused
 * in that duty until an administrator deletes one of the two lines. What a
 * person says of a whole run ("Good", "Not like this") is such a line too and
 * pauses nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');

/** The runs a kind of change is undone in before it is paused. */
define('WS_KEEPER_UNDONE_PAUSES', 2);

/** What the matter of a line about a whole run begins with; no kind of change is named so. */
define('WS_KEEPER_JUDGED', 'run.');

/**
 * The kinds of change paused on a page: undone in so many runs. Changes of
 * one run undone together count once. Pure.
 *
 * @param array[] $lines ws_keeper_line()
 * @return string[] type.action
 */
function ws_keeper_paused_of($lines)
{
    $runs = array();

    foreach ((array) $lines as $line) {
        // A proposal turned down is no work taken back.
        if (($line['kind'] === 'lesson') && empty($line['no']) && (strpos($line['about'], WS_KEEPER_JUDGED) !== 0)) {
            $runs[$line['about']][$line['job']] = true;
        }
    }

    return array_keys(array_filter($runs, function ($jobs) {
        return count($jobs) >= WS_KEEPER_UNDONE_PAUSES;
    }));
}

/**
 * Whether a kind of change is paused in a duty, asked at the gate of its run.
 *
 * @param string $duty its key
 * @param string $type
 * @param string $action
 * @return bool
 */
function ws_keeper_paused($duty, $type, $action)
{
    return ((string) $duty !== '') && in_array($type . '.' . $action, ws_keeper_paused_of(ws_keeper_lines(ws_site_keeper(), (string) $duty)), true);
}

/**
 * The duty a job of the keeper was made for, while the permission has it: a
 * pause of the keeper, which often comes before the Undo, hides nothing.
 *
 * @param array $keeper ws_site_keeper()
 * @param array $job    ws_assist_jobs
 * @return string its key, '' for none
 */
function ws_keeper_lesson_duty($keeper, $job)
{
    if (empty($keeper['living']) || !pg_user_id_is_keeper($job['actor_id'] ?? 0) || (strpos((string) $job['node_id'], 'd_') !== 0)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $duty = ws_keeper_plan_duty(ws_keeper_permission($keeper)['allowed'], substr((string) $job['node_id'], 2));

    return $duty ? (string) $duty['key'] : '';
}

/**
 * Writes the lesson of a change a person has undone (from
 * ws_agent_undo_said()) or turned down (ws_keeper_dismissed_told()). One line
 * a run and kind of change.
 *
 * @param array $viewer who did it
 * @param array $change ws_ai_changes
 * @param int   $now
 * @param bool  $no     it was turned down
 * @return int the line's number, 0 for none
 */
function ws_keeper_lesson($viewer, $change, $now, $no = false)
{
    $job = ((int) ($change['assist_job_id'] ?? 0) > 0) ? ws_assist_job((int) $change['assist_job_id']) : null;

    if (!$job || pg_user_id_is_keeper($viewer['id'] ?? 0)) {
        return 0;
    }

    $keeper = ws_site_keeper();
    $duty = ws_keeper_lesson_duty($keeper, $job);

    if ($duty === '') {
        return 0;
    }

    $about = $change['record_type'] . '.' . $change['action'];

    foreach (ws_keeper_lines($keeper, $duty) as $line) {
        if (($line['kind'] === 'lesson') && ($line['about'] === $about) && ($line['job'] === (int) $job['id']) && (!empty($line['no']) === (bool) $no)) {
            return $line['id'];
        }
    }

    // A page's design is no record of its own.
    $record = (($change['record_type'] === 'page_design') ? 'page' : $change['record_type']) . ':' . (int) $change['record_id'];

    return ws_keeper_line_write(array(
        'page'    => $duty,
        'about'   => $about,
        'text'    => $no ? lang(array('string' => 'Turned down by a person before: {var:1}', 'vars' => ws_keeper_lesson_label($about)))
            : lang(array('string' => 'A person undid this change: {var:1}', 'vars' => ws_keeper_lesson_label($about))),
        'kind'    => 'lesson',
        'record'  => ((int) $change['record_id'] > 0) ? $record : '',
        'outside' => false,
        'job'     => (int) $job['id'],
        'no'      => (bool) $no,
    ), '', $now);
}

/**
 * A kind of change in words: "Page · Update". Pure but for lang().
 *
 * @param string $about type.action
 * @return string
 */
function ws_keeper_lesson_label($about)
{
    $judged = array(WS_KEEPER_JUDGED . 'good' => lang('Good'), WS_KEEPER_JUDGED . 'bad' => lang('Not like this'));

    if (isset($judged[(string) $about])) {
        return $judged[(string) $about];
    }

    $part = explode('.', (string) $about) + array('', '');
    $actions = array('create' => lang('Create'), 'update' => lang('Update'), 'delete' => lang('Delete'));

    return (($part[0] === 'page_design') ? lang('Page design') : (ws_change_types()[$part[0]]['label'] ?? $part[0])) . ' · ' . ($actions[$part[1]] ?? $part[1]);
}

/**
 * Adds the person's reason to the lesson of the change they undid ("Why?"
 * beside Undo).
 *
 * @param array  $viewer
 * @param int    $change_id
 * @param string $why
 * @return array ok, error
 */
function ws_keeper_lesson_why($viewer, $change_id, $why)
{
    $change = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");
    $why = ws_keeper_one_line($why, WS_KEEPER_LINE_MAX - 160, $read);
    $line = null;

    if (is_array($change) && ((string) $change['status'] === 'undone') && ((int) $change['undone_by'] === (int) ($viewer['id'] ?? 0)) && ($why !== '')) {
        foreach (ws_keeper_lines(ws_site_keeper()) as $one) {
            $line = (($one['kind'] === 'lesson') && empty($one['no']) && ($one['job'] === (int) $change['assist_job_id']) && ($one['about'] === $change['record_type'] . '.' . $change['action'])) ? $one : $line;
        }
    }

    if (!$line) {
        return array('ok' => false, 'error' => lang('That line is no longer in the notebook.'));
    }

    $refused = ws_keeper_line_refusal(array('about' => '', 'text' => $why), '', ws_keeper_opened_names(array($line['record'])), $read);

    if ($refused !== '') {
        return array('ok' => false, 'error' => $refused);
    }

    $text = lang(array('string' => 'A person undid this change: {var:1}', 'vars' => ws_keeper_lesson_label($line['about']))) . '. ' . $why;
    db_q("UPDATE ws_channel_memory SET text = ?, updated_at = ? WHERE id = ? AND expires_at = 0", array(mb_substr($text, 0, WS_KEEPER_LINE_MAX), time(), $line['id']));

    return array('ok' => true, 'error' => '');
}

/**
 * "Good" or "Not like this" beside a run: a line on the duty's page that its
 * later runs read. Said again it takes the place of what was said of that run
 * before; a "Good" with no words takes the place of the last such one, so
 * that a press every morning does not fill the page.
 *
 * @param array|null $viewer
 * @param int        $job_id
 * @param bool       $good
 * @param mixed      $why  the person's words, '' for none
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_judge($viewer, $job_id, $good, $why, $now)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $job = ws_assist_job((int) $job_id);
    $keeper = ws_site_keeper();
    $duty = $job ? ws_keeper_lesson_duty($keeper, $job) : '';

    if (($duty === '') || ((int) $job['finished_at'] < 1)) {
        return array('ok' => false, 'error' => lang('This run has not ended, or its duty is no longer allowed.'));
    }

    $why = ws_keeper_one_line($why, WS_KEEPER_LINE_MAX - 160, $read);

    if (!$good && ($why === '')) {
        return array('ok' => false, 'error' => lang('Say what it should do differently.'));
    }

    $refused = ($why === '') ? '' : ws_keeper_line_refusal(array('about' => '', 'text' => $why), '', ws_keeper_opened_names(ws_keeper_judged_opened($job)), $read);

    if ($refused !== '') {
        return array('ok' => false, 'error' => $refused);
    }

    $said = $good ? lang('A person found this run good') : lang('A person said of this run: not like this');
    $line = array('page' => $duty, 'about' => WS_KEEPER_JUDGED . ($good ? 'good' : 'bad'), 'text' => $said . (($why === '') ? '' : ': ' . $why),
        'kind' => 'lesson', 'record' => '', 'outside' => false, 'job' => (int) $job['id']);
    $old = array();

    foreach (ws_keeper_lines($keeper, $duty) as $one) {
        $judged = ($one['kind'] === 'lesson') && (strpos($one['about'], WS_KEEPER_JUDGED) === 0);

        if ($judged && (($one['job'] === $line['job']) || ($good && ($why === '') && ($one['about'] === $line['about']) && ($one['text'] === $said)))) {
            $old[] = $one['id'];
        }
    }

    // The new line first: a write that fails takes nothing away.
    if (ws_keeper_line_write($line, '', $now) <= 0) {
        return array('ok' => false, 'error' => lang('The Site keeper could not be saved. Try again.'));
    }

    ws_keeper_lines_remove($old, 'replaced', $now);

    return array('ok' => true, 'error' => '');
}

/**
 * The records a run opened, for the names a person's words may not hold.
 * Pure.
 *
 * @param array $job ws_assist_jobs
 * @return string[] kind:id
 */
function ws_keeper_judged_opened($job)
{
    $config = json_decode((string) ($job['config'] ?? ''), true);

    return array_map('strval', (array) ($config['keeper']['opened'] ?? array()));
}
