<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the work card of the "Complete with an assistant" flow box
 * (kind assist). A job posts one message in its report channel as the
 * assistant (ws_assist_card_post()); the message carries the card, drawn
 * for each reader from the job, its items and its proposals every time the
 * conversation is read, never kept as markup. Each change to the job
 * stamps the message (ws_assist_card_touch()), so an open channel reads it
 * again with its tick while the job works.
 *
 * The card has four states: working (progress, the records touched so far,
 * Stop), waiting for a decision (each proposal with See the difference, approve
 * and dismiss, the questions, Approve all and Dismiss all, the time left),
 * done (each record with what became of it and the job's figures) and left
 * unfinished or failed (the reason and the rows so far). A job with nothing
 * to look at shows its head and one sentence.
 *
 * The proposals of a job are today's change proposals under the card's
 * message: a row's approve and dismiss are the change routes as they are,
 * and Approve all and Dismiss all decide one by one through them, each
 * with its own check.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/**
 * The state the card draws, from the job's status and outcome. Pure.
 *
 * @param array $job   ws_assist_jobs (status, outcome)
 * @param int   $items the job's items, skipped ones included
 * @return string working | waiting | done | unfinished | failed | empty
 */
function ws_assist_card_state($job, $items)
{
    $status = (string) ($job['status'] ?? '');
    $outcome = (string) ($job['outcome'] ?? '');

    if (in_array($status, array('queued', 'running'), true)) {
        return 'working';
    }

    if ($status === 'waiting') {
        return 'waiting';
    }

    if (($status === 'failed') || ($outcome === 'failed')) {
        return 'failed';
    }

    if (($status === 'stopped') || ($outcome === 'partial')) {
        return 'unfinished';
    }

    return (($outcome === 'nothing') && ((int) $items === 0)) ? 'empty' : 'done';
}

/**
 * Did a job end with nothing changed because something it wanted to do was not
 * done? "Nothing to do" would say that it found no work, and "Rejected" that a
 * person refused what the site itself set aside. Pure.
 *
 * @param array $job ws_assist_jobs (status, outcome, log)
 * @return bool
 */
function ws_assist_nothing_held($job)
{
    if (((string) ($job['status'] ?? '') !== 'done') || !in_array((string) ($job['outcome'] ?? ''), array('nothing', 'rejected'), true)) {
        return false;
    }

    $kinds = array_column(ws_assist_log_lines((string) ($job['log'] ?? '')), 'kind');

    return in_array('not_done', $kinds, true) && !in_array('decided', $kinds, true);
}

/**
 * ws_assist_card_pill() of a job, one that was held said as such. Pure but
 * for lang().
 *
 * @param array  $job    ws_assist_jobs (status, outcome, log)
 * @param string $state  ws_assist_card_state()
 * @param array  $counts ws_assist_counts()
 * @param bool   $made   the job proposed nothing: what it did is what it made
 * @return array label, tone
 */
function ws_assist_job_pill($job, $state, $counts, $made = false)
{
    return ws_assist_nothing_held($job) ? array('label' => lang('Nothing was changed'), 'tone' => 'gray')
        : ws_assist_card_pill($state, (string) ($job['outcome'] ?? ''), $counts, $made);
}

/**
 * The pill at the right of the card's head: its words and tone. Pure but
 * for lang().
 *
 * @param string $state   ws_assist_card_state()
 * @param string $outcome the job's
 * @param array  $counts  ws_assist_counts()
 * @param bool   $made    the job proposed nothing: what it did is what it made
 * @return array label, tone
 */
function ws_assist_card_pill($state, $outcome, $counts, $made = false)
{
    switch ($state) {
        case 'working':
            return array('label' => lang('Working'), 'tone' => 'blue');

        case 'waiting':
            $parts = array(lang(array('string' => '{var:1} proposal{suffix:1}', 'vars' => (int) $counts['pending'], 'suffix' => ws_assist_card_plural((int) $counts['pending']))));

            if ((int) $counts['questions'] > 0) {
                $parts[] = lang(array('string' => '{var:1} question{suffix:1}', 'vars' => (int) $counts['questions'], 'suffix' => ws_assist_card_plural((int) $counts['questions'])));
            }

            return array('label' => implode(' · ', $parts), 'tone' => 'amber');

        case 'failed':
            return array('label' => lang('Failed'), 'tone' => 'rose');

        case 'unfinished':
            return array('label' => lang('Left unfinished'), 'tone' => 'amber');
    }

    if (($outcome === 'changed') && $made) {
        return array('label' => lang('Made'), 'tone' => 'teal');
    }

    if (($outcome === 'changed') && ((int) $counts['applied'] === 0) && ((int) ($counts['undone'] ?? 0) > 0)) {
        return array('label' => lang('Undone'), 'tone' => 'gray');
    }

    if ($outcome === 'changed') {
        $label = lang(array('string' => '{var:1} change{suffix:1} applied', 'vars' => (int) $counts['applied'], 'suffix' => ws_assist_card_plural((int) $counts['applied'])));
        $undone = (int) ($counts['undone'] ?? 0);

        // A part of it was taken back: the pill says so beside what stands.
        return ($undone === 0) ? array('label' => $label, 'tone' => 'teal')
            : array('label' => $label . ' · ' . lang(array('string' => '{var:1} undone', 'vars' => $undone)), 'tone' => 'gray');
    }

    if ($outcome === 'question') {
        return array('label' => lang('Has a question'), 'tone' => 'violet');
    }

    if ($outcome === 'rejected') {
        return array('label' => lang('Rejected'), 'tone' => 'rose');
    }

    return array('label' => lang('Nothing to do'), 'tone' => 'gray');
}

/**
 * The time a decision has left, in words: hours, or minutes in the last
 * hour; '' once it has passed. Pure but for lang().
 *
 * @param int $until decide_until
 * @param int $now
 * @return string
 */
function ws_assist_card_time_left($until, $now)
{
    $left = (int) $until - (int) $now;

    if (((int) $until <= 0) || ($left <= 0)) {
        return '';
    }

    if ($left >= 3600) {
        return lang(array('string' => '{var:1} hour{suffix:1} left', 'vars' => (int) floor($left / 3600), 'suffix' => ws_assist_card_plural((int) floor($left / 3600))));
    }

    $minutes = max(1, (int) floor($left / 60));

    return lang(array('string' => '{var:1} minute{suffix:1} left', 'vars' => $minutes, 'suffix' => ws_assist_card_plural($minutes)));
}

/**
 * A job's duration in words: "4 min 12 s", or seconds alone. Pure but for
 * lang().
 *
 * @param int $seconds
 * @return string
 */
function ws_assist_card_duration($seconds)
{
    $seconds = max(0, (int) $seconds);

    if ($seconds < 60) {
        return lang(array('string' => '{var:1} s', 'vars' => $seconds));
    }

    return lang(array('string' => '{var:1} min {var:2} s', 'vars' => array((int) floor($seconds / 60), $seconds % 60)));
}

/**
 * The English plural ending a count takes; other languages' words carry
 * their own. Pure.
 *
 * @param int $count
 * @return string
 */
function ws_assist_card_plural($count)
{
    return ((int) $count === 1) ? '' : 's';
}

/**
 * A count with the site's thousands separator.
 *
 * @param int $number
 * @return string
 */
function ws_assist_card_number($number)
{
    return function_exists('pg_format_number') ? pg_format_number((int) $number, 0) : number_format((int) $number);
}

/**
 * That the site's changes of the day are used up, in the one sentence every
 * place says it with: a job's card and record, the Site keeper's report and
 * "This week". Pure but for lang() and the setting.
 *
 * @param int|null $day "Changes a day" as it was then, null for the setting now
 * @return string
 */
function ws_assist_day_used_said($day = null)
{
    if ($day === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_site.php');
        $day = ws_assist_site_settings()['changes_day'];
    }

    return lang(array('string' => 'The site\'s changes of the day are used up ({var:1}, Site Settings, Assistant jobs in flows). It goes on tomorrow.', 'vars' => ws_assist_card_number((int) $day)));
}

/**
 * Why a job ended before its list did, from its last stopped line: a
 * person's Stop, the time, the change limit, the tokens, the run. Pure but
 * for lang().
 *
 * @param array  $log  ws_assist_log_lines()
 * @param string $name the name of whoever stopped it, '' for none
 * @return string
 */
function ws_assist_card_stop_reason($log, $name = '')
{
    $why = '';
    $of = '';
    $day = null;
    $early = false;

    foreach ((array) $log as $line) {
        if ((string) ($line['kind'] ?? '') === 'stopped') {
            $early = isset($line['values']['rest']);
            $why = (string) ($line['values']['why'] ?? '');
            $of = (string) ($line['values']['of'] ?? '');
            $day = $line['values']['day'] ?? null;
        }
    }

    if ($early) {
        return lang('It stopped writing: the tokens it had left did not cover another step.');
    }

    switch ($why) {
        case 'person':
            return ($name !== '') ? lang(array('string' => 'Stopped by {var:1}.', 'vars' => $name)) : lang('Stopped by a person.');

        case 'time':
            return lang('The job\'s time ran out.');

        case 'changes':
            return ($of === 'day') ? ws_assist_day_used_said($day) : lang('The job reached its limit of changes.');

        case 'made':
            return lang('The job reached its limit of made things.');

        case 'tokens':
            return lang('The assistant\'s tokens ran out.');

        case 'budget':
            return lang('The job reached its token budget.');

        case 'steps':
            return lang('The job used up its turns.');

        case 'run':
            return lang('The run was cancelled.');

        case 'ceiling':
            return ($of === 'records') ? lang('It stopped at its ceiling of opened records.') : (($of === 'calls') ? lang('It stopped at its ceiling of tool calls.') : lang('It stopped at its ceiling of tokens.'));

        case 'share':
            return lang('The Site keeper used its share of the day\'s tokens.');

        case 'model':
            return lang('The version of the Site keeper\'s assistant must not work unattended for now.');

        case 'paused':
            return lang('The Site keeper was paused.');

        case 'duty_held':
            return lang('A person paused this duty.');
    }

    return lang('The job ended before its list did.');
}

/**
 * Why something the job made was not saved, from its last refused save: the
 * folder was opened to visitors or closed to the person the flow runs for.
 * '' when none was refused. Pure but for lang().
 *
 * @param array $log ws_assist_log_lines()
 * @return string
 */
function ws_assist_card_unsaved($log)
{
    $why = '';

    foreach ((array) $log as $line) {
        if (((string) ($line['kind'] ?? '') === 'refused') && ((string) ($line['values']['tool'] ?? '') === 'made_folder')) {
            $why = (string) ($line['values']['why'] ?? 'right');
        }
    }

    if ($why === '') {
        return '';
    }

    return ($why === 'public') ? lang('What it made was not saved: any visitor may open the folder now.')
        : lang('What it made was not saved: the person the flow runs for may not add files to the folder.');
}

/**
 * The tile of a row by its record kind: a page, a submitted form, a
 * question. Pure.
 *
 * @param string $type
 * @param bool   $question
 * @return array icon, tone
 */
function ws_assist_card_tile($type, $question = false)
{
    if ($question) {
        return array('icon' => 'bi-question-lg', 'tone' => 'violet');
    }

    return ((string) $type === 'page') ? array('icon' => 'bi-file-earmark-text', 'tone' => 'blue') : array('icon' => 'bi-journal-text', 'tone' => 'blue');
}

/**
 * Everything the card draws for one reader, from the job, its items, the
 * changes it proposed and what the reader may do. Pure but for lang().
 *
 * @param array   $job     ws_assist_jobs, with config
 * @param array[] $items   ws_assist_items, in their order
 * @param array[] $changes ws_ai_changes of the job (id, record_type, record_id, status, error)
 * @param array   $entries change id => ws_changes_map() entry for this reader
 * @param array   $reader  sees (record type => bool), closed (record type => ids
 *                         not theirs to open), may_stop, run_url, actor (name),
 *                         stopped_by (name), design (the sentence on a
 *                         page design that waits for others)
 * @param int     $now
 * @return array
 */
function ws_assist_card_data($job, $items, $changes, $entries, $reader, $now)
{
    $config = json_decode((string) ($job['config'] ?? ''), true);
    $config = is_array($config) ? $config : array();
    $items = array_values((array) $items);
    $counts = ws_assist_counts($items, $changes);
    $state = ws_assist_card_state($job, count($items));
    $list = ((string) ($job['mode'] ?? '') === 'list');
    $sees = (array) ($reader['sees'] ?? array());

    $by_record = array();
    // The proposals a person typed again before deciding (assist_diff.php).
    $edited = ws_assist_diff_edited_ids(ws_assist_log_lines((string) ($job['log'] ?? '')));
    $cut = ws_assist_cut_ids($job);

    foreach ((array) $changes as $at => $change) {
        $changes[$at]['cut'] = $change['cut'] = ((string) $change['status'] === 'pending') && isset($cut[(int) $change['id']]);
        $by_record[ws_assist_change_item($change, $items)][] = $change;
    }

    // The Site keeper's flow is a duty: it carries the duty's name and its box none.
    $title = (string) ($config['box_title'] ?? '');
    $title = (($title === '') && pg_user_id_is_keeper($job['actor_id'] ?? 0)) ? (string) ($config['flow_name'] ?? '') : $title;

    $card = array(
        'job_id'    => (int) $job['id'],
        'state'     => $state,
        'title'     => ($title !== '') ? $title : lang('Complete with an assistant'),
        'pill'      => ws_assist_job_pill($job, $state, $counts, (int) ($job['proposed'] ?? 1) === 0),
        'progress'  => null,
        'line'      => '',
        'rows'      => array(),
        'questions' => array(),
        'foot'      => array('stop' => false, 'approve' => 0, 'cut' => 0, 'dismiss' => 0, 'others' => '', 'time_left' => '', 'stats' => '', 'run_url' => '', 'undo_run' => 0),
    );

    $done = 0;
    $reading = '';
    $skipped = 0;
    $current = 0;

    foreach ($items as $item) {
        $status = (string) $item['status'];
        $type = (string) $item['record_type'];
        // A record of a kind the reader sees, and one they could open.
        $seen = ws_assist_record_open($reader, $type, (int) $item['record_id']);
        $title = $seen ? (string) $item['title'] : lang('A record');
        $done += in_array($status, array('queued', 'running'), true) ? 0 : 1;

        if ($status === 'running') {
            $reading = $title;
            continue;
        }

        if ($status === 'skipped') {
            $skipped++;
            continue;
        }

        // A question answered on the card (assist_answers.php): "Answer:
        // <choice>" and what came of it.
        $answer = $seen ? (string) ($item['answer'] ?? '') : '';
        $said = ($answer !== '') ? lang(array('string' => 'Answer: {var:1}', 'vars' => $answer)) : '';

        if (((string) ($item['answer'] ?? '') !== '') && empty($by_record[$type . ':' . (int) $item['record_id']]) && ($status !== 'question')) {
            $card['rows'][] = array(
                'kind'    => 'item',
                'title'   => $title,
                'line'    => $said . (($seen && ((string) ($item['note'] ?? '') !== '')) ? ' · ' . (string) $item['note'] : ''),
                'tile'    => ws_assist_card_tile($type, true),
                'pill'    => ($status === 'answered') ? array('label' => lang('Answered'), 'tone' => 'violet') : (($status === 'failed') ? array('label' => lang('Failed'), 'tone' => 'rose') : null),
                'change'  => 0,
                'buttons' => array(),
            );
            continue;
        }

        if (in_array($status, array('queued', 'left', 'nothing'), true) && empty($by_record[$type . ':' . (int) $item['record_id']])) {
            $current += ($status === 'nothing') ? 1 : 0;
            continue;
        }

        foreach ($by_record[$type . ':' . (int) $item['record_id']] ?? array() as $change) {
            $card['rows'][] = ws_assist_card_row($state, $title, $type, (int) $item['record_id'], $change, $entries[(int) $change['id']] ?? null, $edited, $seen, $said);
        }

        if (!empty($by_record[$type . ':' . (int) $item['record_id']])) {
            continue;
        }

        $question = json_decode((string) ($item['question'] ?? ''), true);
        $question = is_array($question) ? $question : array('text' => '', 'choices' => array());

        // A question waits in its own box while decisions are asked for.
        if (($status === 'question') && ($state === 'waiting')) {
            $card['questions'][] = array(
                'item_id'    => (int) ($item['id'] ?? 0),
                // Answered by a choice, a typed answer or "Leave it" by the
                // box's deciders (assist_answers.php).
                'may_answer' => !empty($reader['answers'][(int) ($item['id'] ?? 0)]),
                // Of a record the reader does not open, only "Leave it".
                'closed'     => !$seen,
                'title'      => $title,
                'text'    => $seen ? (string) ($question['text'] ?? '') : '',
                'choices' => $seen ? array_values((array) ($question['choices'] ?? array())) : array(),
            );
            continue;
        }

        $card['rows'][] = array(
            'kind'   => 'item',
            'title'  => $title,
            'line'   => $seen ? (($status === 'question') ? (string) ($question['text'] ?? '') : (string) ($item['note'] ?? '')) : '',
            'tile'   => ws_assist_card_tile($type, $status === 'question'),
            'pill'   => ($status === 'question') ? array('label' => lang('Question'), 'tone' => 'violet')
                : (($status === 'failed') ? array('label' => lang('Failed'), 'tone' => 'rose') : array('label' => ws_assist_state_label($status), 'tone' => 'gray')),
            'change' => 0,
            'buttons' => array(),
        );
    }

    // Whatever no item shows is named too: nothing is decided from the card
    // that does not stand on it.
    foreach (($state === 'working') ? array() : ws_assist_card_unlisted($items, $changes) as $change) {
        $type = ws_assist_item_type((string) $change['record_type']);
        $seen = ws_assist_record_open($reader, $type, (int) $change['record_id']);
        $title = ($seen && ((string) ($change['title'] ?? '') !== '')) ? (string) $change['title'] : lang('A record');
        $card['rows'][] = ws_assist_card_row($state, $title, $type, (int) $change['record_id'], $change, $entries[(int) $change['id']] ?? null, $edited, $seen, '');
    }

    $total = count($items);

    if ($state === 'working') {
        // "Show progress live on the card" off: only that the job is at work.
        if (array_key_exists('live', $config) && empty($config['live'])) {
            $card['line'] = lang('The assistant is at work on the job.');
            $card['foot']['stop'] = !empty($reader['may_stop']);

            return $card;
        }

        // A list shows how far it has got; one job only what it reads.
        if ($list && ($total > 0)) {
            $card['progress'] = array('done' => $done, 'total' => $total, 'percent' => (int) floor($done * 100 / $total));
            $card['line'] = ($reading !== '')
                ? lang(array('string' => '{var:1} / {var:2} record{suffix:2} · reading {var:3}', 'vars' => array($done, $total, $reading), 'suffix' => array('', ((int) $total === 1) ? '' : 's')))
                : lang(array('string' => '{var:1} / {var:2} record{suffix:2}', 'vars' => array($done, $total), 'suffix' => array('', ((int) $total === 1) ? '' : 's')));
        } else {
            $card['line'] = ($reading !== '') ? lang(array('string' => 'Reading {var:1}', 'vars' => $reading)) : lang('The assistant is at work on the job.');
        }

        // What was looked at without a change, folded into a row each.
        foreach (array(array($current, lang('Looked at, up to date')), array($skipped, lang('Not changed, skipped'))) as $fold) {
            if ($fold[0] > 0) {
                $card['rows'][] = array('kind' => 'fold', 'title' => lang(array('string' => '{var:1} record{suffix:1}', 'vars' => $fold[0], 'suffix' => ws_assist_card_plural($fold[0]))),
                    'line' => $fold[1], 'tile' => array('icon' => 'bi-dash', 'tone' => 'gray'), 'pill' => null, 'change' => 0, 'buttons' => array());
            }
        }

        $card['foot']['stop'] = !empty($reader['may_stop']);

        return $card;
    }

    // A made file that could not be saved is told before anything else.
    $unsaved = ws_assist_card_unsaved(ws_assist_log_lines((string) ($job['log'] ?? '')));

    // So is what a run of the Site keeper had no room left to check.
    if (!empty($config['no_room'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_record.php');
        $unsaved = trim($unsaved . ' ' . ws_keeper_no_room_said($config));
    }

    if ($state === 'waiting') {
        $card['line'] = lang(array('string' => 'Looked at {var:1} record{suffix:1}: {var:2} waiting for a yes, {var:3} up to date.',
            'vars' => array((int) $counts['looked'] + $skipped, (int) $counts['pending'], $current + $skipped),
            'suffix' => (((int) $counts['looked'] + $skipped) === 1) ? '' : 's'));

        // A job stopped before its list ended says so while its proposals
        // still wait, not only once it ends.
        $log = ws_assist_log_lines((string) ($job['log'] ?? ''));

        if (in_array('stopped', array_column($log, 'kind'), true)) {
            $card['line'] = ws_assist_card_stop_reason($log, (string) ($reader['stopped_by'] ?? '')) . ' ' . $card['line'];
        }

        $card['line'] = trim($unsaved . ' ' . $card['line']);
        $approve = 0;
        $cut = 0;
        $dismiss = 0;
        $asked = 0;
        $designs = 0;
        $stuck = 0;
        $own = 0;

        foreach ((array) $changes as $change) {
            $designs += (((string) $change['record_type'] === 'page_design') && ((string) $change['status'] === 'pending')) ? 1 : 0;

            if (in_array((string) $change['status'], array('pending', 'applying'), true)) {
                $entry = $entries[(int) $change['id']] ?? array();
                // One asked every time, or of a kind only a person presses, is
                // answered on its own row, never by "Approve all".
                // A drafted scheduled action is opened there (assist_work.php).
                $asks = ((!empty($entry['asks']) || ws_change_person_only((string) $change['record_type'])) && !empty($entry['can_apply'])) || !empty($entry['draft']);
                $may = !$asks && !empty($entry['can_apply']);
                // One whose write was cut is approved on its own row too.
                $approve += ($may && empty($change['cut'])) ? 1 : 0;
                $cut += ($may && !empty($change['cut'])) ? 1 : 0;
                $asked += $asks ? 1 : 0;
                $dismiss += !empty($entry['can_dismiss']) ? 1 : 0;
                // Approved by everybody asked, held for the job's own question or work.
                $own += !empty($entry['waits_job']) ? 1 : 0;
                // Another person's yes would not write it either.
                $stuck += (!$asks && (!empty($entry['record_gone']) || ((string) ($entry['held'] ?? '') !== ''))) ? 1 : 0;
            }
        }

        $card['foot']['approve'] = $approve;
        $card['foot']['cut'] = $cut;
        $card['foot']['dismiss'] = $dismiss;
        $card['foot']['time_left'] = ws_assist_card_time_left((int) ($job['decide_until'] ?? 0), $now);

        // What the reader may not decide waits for the people the box names,
        // else for the person the flow runs for, and says so; a page's design
        // for whoever may change the page.
        $pending = (int) $counts['pending'] - $designs - $own;

        $whom = (string) ($reader['waits_for'] ?? ($reader['actor'] ?? ''));

        if (($pending > 0) && ($approve === 0) && ($cut === 0) && ($dismiss === 0) && ($asked === 0) && (($reader['waits_for'] ?? null) !== '')) {
            $card['foot']['others'] = lang(array('string' => 'Waiting for {var:1} to decide.', 'vars' => ($whom !== '') ? $whom : lang('the person the flow runs for')));
        } elseif (($approve + $cut + $asked + $stuck) < $pending) {
            $card['foot']['others'] = lang(array('string' => '{var:1} of them wait for another person.', 'vars' => $pending - $approve - $cut - $asked - $stuck));
        }

        $card['foot']['others'] = trim($card['foot']['others'] . ' ' . (string) ($reader['design'] ?? ''));

        return $card;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');

    if ($state === 'empty') {
        $summary = ($list || empty($reader['told']) || !ws_assist_records_open($reader, $items)) ? '' : ws_assist_words_short($job);
        $held = !$list && ($summary === '') && (trim((string) ($job['summary'] ?? '')) !== '');
        $card['line'] = ($summary !== '') ? $summary : ($held ? ws_assist_told_held($job, (string) ($reader['run_url'] ?? '') !== '') : (($unsaved !== '') ? '' : lang('There was nothing to look at in this run.')));
        $card['line'] = trim($unsaved . ' ' . $card['line']);
        $card['foot']['run_url'] = (string) ($reader['run_url'] ?? '');

        return $card;
    }

    if ($state === 'failed') {
        $card['line'] = empty($reader['told']) ? ws_assist_told_reason($job) . (pg_user_id_is_keeper($job['actor_id'] ?? 0) ? ' ' . lang('The administrators read more on the Site keeper\'s screen.') : '') : (((string) ($job['error'] ?? '') !== '') ? (string) $job['error'] : lang('The assistant could not do the job.'));
    } elseif ($state === 'unfinished') {
        $card['line'] = ws_assist_card_stop_reason(ws_assist_log_lines((string) ($job['log'] ?? '')), (string) ($reader['stopped_by'] ?? ''));
    } elseif (!$list && (empty($reader['told']) || !ws_assist_records_open($reader, $items))) {
        $card['line'] = ((string) ($job['summary'] ?? '') !== '') ? ws_assist_told_held($job, (string) ($reader['run_url'] ?? '') !== '') : '';
    } elseif (!$list) {
        $card['line'] = ws_assist_words_short($job);
    }

    // One that was cut after it changed something says so too.
    if (($state !== 'failed') && ($state !== 'unfinished')) {
        $log = ws_assist_log_lines((string) ($job['log'] ?? ''));

        if (in_array('stopped', array_column($log, 'kind'), true)) {
            $said = ws_assist_card_stop_reason($log, (string) ($reader['stopped_by'] ?? ''));
            $card['line'] = (strpos((string) $card['line'], $said) !== false) ? $card['line'] : trim($said . ' ' . $card['line']);
        }
    }

    $card['line'] = trim($unsaved . ' ' . $card['line']);

    // The foot line: what was looked at, the tokens, the time it took and
    // what waits for the next run; a zero is left out.
    $left = (int) ($job['left_over'] ?? 0);

    foreach ($items as $item) {
        $left += in_array((string) $item['status'], array('left', 'queued'), true) ? 1 : 0;
    }

    $tokens = (int) ($job['tokens_in'] ?? 0) + (int) ($job['tokens_out'] ?? 0);
    $stats = array(lang(array('string' => '{var:1} looked at', 'vars' => (int) $counts['looked'] + $skipped)));
    $stats[] = lang(array('string' => '{var:1} up to date', 'vars' => $current + $skipped));

    if ($tokens > 0) {
        $stats[] = lang(array('string' => '{var:1} tokens', 'vars' => ws_assist_card_number($tokens)));
    }

    if (((int) ($job['finished_at'] ?? 0) > 0) && ((int) ($job['started_at'] ?? 0) > 0)) {
        $stats[] = ws_assist_card_duration((int) $job['finished_at'] - (int) $job['started_at']);
    }

    if ($left > 0) {
        $stats[] = lang(array('string' => '{var:1} left for the next run', 'vars' => $left));
    }

    $card['foot']['stats'] = implode(' · ', $stats);

    // A stopped job's proposals can be decided until their time ends.
    if (((string) ($job['status'] ?? '') === 'stopped') && ((int) $counts['pending'] > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
        $card['foot']['time_left'] = ws_assist_card_time_left(ws_assist_stopped_until($job), $now);
    }

    $card['foot']['run_url'] = (string) ($reader['run_url'] ?? '');
    $card['foot']['undo_run'] = ws_assist_undo_run_count($changes, $entries) + (int) ($reader['design_undo'] ?? 0);

    return $card;
}

/**
 * What a record still to be made is called, out of what its reader is shown.
 * Pure.
 *
 * @param array[]  $fields name, label, to
 * @param string   $by     the field it goes by
 * @param string[] $labels the labels that come before the first, if any
 * @return string '' for none
 */
function ws_assist_card_new_name($fields, $by, $labels)
{
    $first = '';

    foreach ($fields as $field) {
        if ((($field['name'] ?? '') !== $by) || ((string) ($field['to'] ?? '') === '')) {
            continue;
        }

        if (in_array((string) ($field['label'] ?? ''), $labels, true)) {
            return (string) $field['to'];
        }

        $first = ($first === '') ? (string) $field['to'] : $first;
    }

    return $first;
}

/**
 * The labels of the title fields of the collection a new record is for.
 *
 * @param array $change record_type, fields
 * @return string[]
 */
function ws_assist_card_title_labels($change)
{
    if ((string) $change['record_type'] !== 'record_new') {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    $form = array_column((array) json_decode((string) ($change['fields'] ?? ''), true), 'to', 'name')['form'] ?? 0;
    $labels = array();

    foreach (ws_change_form_known(is_scalar($form) ? (int) $form : 0)['fields'] as $name => $field) {
        if ($field['title']) {
            $labels[] = ws_change_answer_label($field['label'], $name);
        }
    }

    return $labels;
}

/**
 * The row of one change on the card, by its kind. Pure but for lang().
 *
 * @param string     $state     ws_assist_card_state()
 * @param string     $title     the record's, as the reader may see it
 * @param string     $type      the kind of the item it stands under
 * @param int        $record_id the item's, 0 for a record still to be made
 * @param array      $change    ws_ai_changes
 * @param array|null $entry     its ws_changes_map() entry for the reader
 * @param array      $edited    change id => true, typed again by a person
 * @param bool       $seen      the reader opens the record
 * @param string     $said      "Answer: <choice>" of an answered question
 * @return array
 */
function ws_assist_card_row($state, $title, $type, $record_id, $change, $entry, $edited, $seen, $said)
{
    // Its buttons stand under the card (assist_design.php).
    if ((string) $change['record_type'] === 'page_design') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
        $design = ws_assist_design_card_row($title, $change) + array('closed' => !$seen);
        $design['line'] .= ($seen && ($says = ws_assist_design_waits_says($change))) ? ' · ' . $says : '';

        return $design;
    }

    if ((string) $change['record_type'] === 'flow') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');

        return ws_assist_work_flow_row($state, $change, $entry);
    }

    if (is_array($entry) && isset($edited[(int) $change['id']])) {
        $entry['edited'] = true;
    }

    $row = ws_assist_card_change_row($state, $title, $type, $change, $entry, $seen);

    // Many records at once say how many, and how far it is.
    if ((($entry['action'] ?? '') === 'bulk') && $seen) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');
        $row['line'] .= (((string) $row['line'] !== '') ? ' · ' : '') . ws_assist_bulk_line($entry);
    }

    // One still to be made is named as "See the difference" names it,
    // by its Product ID or title, a collection's by the answer its form calls
    // the title, else its first one: it has no record yet.
    $by = $seen ? (array('product_new' => 'name', 'page_new' => 'title', 'record_new' => 'answers', 'task_note' => 'text')[$type] ?? '') : '';

    // Another without a record is named by its own words: a task by its
    // title, a note by its text, many records by what is done to them. So is
    // a made one whose item kept no title (a note of the Workspace).
    if ($seen && (((int) $record_id === 0) || ((string) $title === '')) && ((string) ($entry['record_label'] ?? '') !== '')) {
        $row['title'] = (string) $entry['record_label'];
    }

    $first = ws_assist_card_new_name(($by !== '') ? (array) ($entry['fields'] ?? array()) : array(), $by, ($by === 'answers') ? ws_assist_card_title_labels($change) : array());

    if ($first !== '') {
        $row['title'] = $first;
    }

    // "Winter care · EN, DE", "Translation written".
    if (isset(ws_assist_tr_kinds()[(string) $change['record_type']])) {
        $row['title'] = ws_assist_tr_card_title($title, $change);
        if ((string) $change['status'] === 'applied') {
            $approved = empty($entry['by_agent']) ? (string) $row['line'] : '';
            $row['line'] = lang('Translation written') . (($approved !== '') ? ' · ' . $approved : '');
        }
    }

    // What is said beside the row of a record the reader could not
    // open stays off it (assist_second.php, assist_record_new.php).
    $row['closed'] = !$seen;

    if ($said !== '') {
        $row['tile'] = ws_assist_card_tile($type, true);
        $row['line'] = $said . (((string) $row['line'] !== '') ? ' · ' . $row['line'] : '');
    }

    return $row;
}

/**
 * The changes of a job no row of its items shows: one without an item of its
 * own (a new page's publishing, stored as the page is made), or one of a
 * record a stopped job still had in hand. The card draws them after the
 * items, as "Approve all" would decide them too. Pure.
 *
 * @param array[] $items   ws_assist_items
 * @param array[] $changes ws_ai_changes of the job
 * @return array[]
 */
function ws_assist_card_unlisted($items, $changes)
{
    $shown = array();

    foreach ((array) $items as $item) {
        if (!in_array((string) $item['status'], array('running', 'skipped'), true)) {
            $shown[(string) $item['record_type'] . ':' . (int) $item['record_id']] = true;
        }
    }

    return array_values(array_filter((array) $changes, function ($change) use ($items, $shown) {
        return !isset($shown[ws_assist_change_item($change, $items)]);
    }));
}

/**
 * The title of a collection's record, by which a person knows it; its
 * reference code says nothing there.
 *
 * @param string $type
 * @param int    $id
 * @return string '' for another kind, or without a Title field
 */
function ws_assist_card_record_title($type, $id)
{
    if ((string) $type !== 'form') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    $title = trim((string) db_value("SELECT title_data.data " . ws_form_title_from_sql("'" . (int) $id . "'") . " ORDER BY title_data.id LIMIT 1"));

    return ($title !== '') ? ws_form_ref_name('', '', ws_change_name_text($title))[0] : '';
}

/**
 * The changes of a job with the name of each record no item gives one, and
 * the address of a page that is to be published, both only where the reader
 * opens the record.
 *
 * @param array   $viewer
 * @param array[] $items   ws_assist_items of the job, as read
 * @param array[] $changes ws_ai_changes of the job
 * @return array[]
 */
function ws_assist_card_named($viewer, $items, $changes)
{
    $unlisted = array_flip(array_column(ws_assist_card_unlisted($items, $changes), 'id'));
    $titles = array();
    $ask = array();

    foreach ((array) $items as $item) {
        $titles[(string) $item['record_type'] . ':' . (int) $item['record_id']] = (string) $item['title'];
    }

    foreach ((array) $changes as $at => $change) {
        $publishes = ((string) $change['record_type'] === 'page_publish');

        if (!isset($unlisted[$change['id']]) && !$publishes) {
            continue;
        }

        $type = ws_assist_item_type((string) $change['record_type']);
        $known = $titles[ws_assist_change_item($change, $items)] ?? null;

        if (($known !== null) && !$publishes) {
            $changes[$at]['title'] = $known;
            continue;
        }

        $record = ws_change_record($type, (int) $change['record_id']);
        $ask[$at] = array('record_type' => $type, 'record_id' => (int) $change['record_id'], 'title' => $record ? (ws_assist_card_record_title($type, (int) $change['record_id']) ?: ws_change_record_name($type, $record)) : lang('A record'));
        $changes[$at]['address'] = ($publishes && $record) ? '/' . (string) ($record['page_name'] ?? '') : '';
    }

    foreach ($ask ? ws_assist_api_items_as_read($viewer, $ask) : array() as $at => $item) {
        $changes[$at]['title'] = $item['title'];
        $changes[$at]['address'] = (!empty($item['reach']['open']) && !empty($item['reach']['scoped'])) ? $changes[$at]['address'] : '';
    }

    return $changes;
}

/**
 * What a yes to a change puts on the site for visitors, said on its row; ''
 * for one that publishes no page. Pure but for lang().
 *
 * @param array $change ws_ai_changes (record_type, fields)
 * @return string
 */
function ws_assist_card_goes_live($change)
{
    $type = (string) ($change['record_type'] ?? '');

    if (!in_array($type, array('page_publish', 'page_new'), true)) {
        return '';
    }

    $to = array_column((array) json_decode((string) ($change['fields'] ?? ''), true), 'to', 'name');

    if ($type === 'page_publish') {
        return !empty($to['published']) ? lang('Approving puts it on the site.') : '';
    }

    return !empty($to['publish']) ? lang('Once made, it is put on the site too, or waits here for a second yes.') : '';
}

/**
 * How many changes of a job the reader may still undo: "Undo this run" is
 * offered while one is left. Pure.
 *
 * @param array[] $changes ws_ai_changes of the job (id, status)
 * @param array   $entries their ws_changes_map() entries by id
 * @return int
 */
function ws_assist_undo_run_count($changes, $entries)
{
    $count = 0;

    foreach ((array) $changes as $change) {
        $entry = $entries[(int) $change['id']] ?? array();
        $count += (((string) $change['status'] === 'applied') && !empty($entry['can_undo'])) ? 1 : 0;
    }

    return $count;
}

/**
 * The row of one proposed change, as the card's state shows it. Pure but
 * for lang().
 *
 * @param string     $state ws_assist_card_state()
 * @param string     $title the record's, as the reader may see it
 * @param string     $type
 * @param array      $change ws_ai_changes (id, status, error)
 * @param array|null $entry  its ws_changes_map() entry for the reader
 * @param bool       $sees   the reader opens the record: its words are told
 * @return array
 */
function ws_assist_card_change_row($state, $title, $type, $change, $entry, $sees)
{
    $entry = is_array($entry) ? $entry : array();
    $status = (string) $change['status'];
    $what = (string) ($entry['type_label'] ?? '');

    if ($sees && ((string) ($entry['reason'] ?? '') !== '')) {
        $what .= (($what !== '') ? ' · ' : '') . (string) $entry['reason'];
    }

    $row = array('kind' => 'change', 'title' => $title, 'line' => $what, 'tile' => ws_assist_card_tile($type), 'pill' => null, 'change' => (int) $change['id'], 'buttons' => array());
    $pending = in_array($status, array('pending', 'applying'), true);

    // "1 / 2 approvals (Ayşe)" while the approvals the box asks for wait.
    if ($pending && ((string) ($entry['approvals'] ?? '') !== '')) {
        $row['line'] .= (($row['line'] !== '') ? ' · ' : '') . (string) $entry['approvals'];
    }

    // Pressed once and left waiting, as a picture of it could not be put.
    if (($status === 'pending') && $sees && ((string) ($change['error'] ?? '') !== '')) {
        $row['line'] = lang(array('string' => 'Not applied yet: {var:1}', 'vars' => (string) $change['error'])) . (($row['line'] !== '') ? ' · ' . $row['line'] : '');
    }

    // Its write was cut half way: "Approve all" leaves it to this row.
    if (!empty($change['cut'])) {
        $row['cut'] = true;
        $row['line'] .= (($row['line'] !== '') ? ' · ' : '') . ws_assist_cut_says();
    }

    // Why nobody's yes can write it now (ws_assist_decide_actor_refusal()).
    if (($status === 'pending') && ((string) ($entry['held'] ?? '') !== '')) {
        $row['line'] .= (($row['line'] !== '') ? ' · ' : '') . (string) $entry['held'];
    }

    // Why it waits for a person though the box applies (content_rules.php),
    // or how far it reaches.
    if ($pending && $sees && ((string) ($entry['note'] ?? '') !== '')) {
        $row['line'] .= (($row['line'] !== '') ? ' · ' : '') . (string) $entry['note'];
    }

    // First that the yes puts a page before visitors, and at which address.
    if ($pending && $sees) {
        $row['line'] = implode(' · ', array_filter(array(ws_assist_card_goes_live($change), (string) ($change['address'] ?? ''), (string) $row['line']), 'strlen'));
    }

    // What the press does beside: an upload it deletes for good, who does
    // not see the new file.
    if ($pending && $sees) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php');
        $row['line'] = implode(' · ', array_filter(array_merge(array((string) $row['line']), ws_cp_told($entry)), 'strlen'));
    }

    // A duty's rhythm is short: the row itself says which gives way to which
    // and what the new one costs, and that its run read words from outside.
    if ($pending && $sees && ((string) ($change['record_type'] ?? '') === 'keeper_rhythm')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rhythm.php');
        $row['title'] = (string) ($entry['record_label'] ?? '');
        $row['line'] = implode(' · ', array_filter(array(ws_keeper_rhythm_told($entry), (string) $row['line'], (string) ($entry['warning'] ?? '')), 'strlen'));
    }

    // A step of a chain is applied with the others, never on its own; a
    // change whose record is gone not at all.
    if ($pending && (!empty($entry['chain']) || !empty($entry['record_gone']))) {
        $row['line'] .= (($row['line'] !== '') ? ' · ' : '') . (string) $entry['blocked'];
    }

    // A proposal still pending is decided on the card in every state but
    // working: also on a job its run left (cancelled while it waited).
    // "See the difference" opens its drawer (assist_diff.php).
    if ($pending && ($state !== 'working')) {
        $row['buttons'][] = 'diff';

        if (($status === 'pending') && !empty($entry['can_apply'])) {
            $row['buttons'][] = 'apply';

            // Who decides without seeing the values is told so, as the
            // drawer tells it.
            if (!empty($entry['hidden'])) {
                $row['line'] .= (($row['line'] !== '') ? ' · ' : '') . lang('You may not read this record, so the values are not shown.');
            }
        }

        // Asked every time: the two answers in words, on this row alone.
        if (!empty($entry['asks'])) {
            $row['words'] = $entry['words'];

            // "Allow for good" beside the yes (standing_leave.php).
            if (in_array('apply', $row['buttons'], true) && is_array($entry['for_good'] ?? null)) {
                $row['buttons'][] = 'for_good';
                $row['for_good'] = $entry['for_good'];
            }
        }

        if (($status === 'pending') && !empty($entry['can_dismiss'])) {
            $row['buttons'][] = 'dismiss';
        }

        // What the yes asks first, as the change's own card does.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
        $row['asks'] = ws_change_press_asks($entry);

        // What the person sets as they approve it (change_choices.php).
        $row['choices_html'] = $sees ? (string) ($entry['choices_html'] ?? '') : '';

        // Whoever may decide nothing sees the row's state.
        if (count($row['buttons']) === 1) {
            $row['pill'] = array('label' => lang('Proposal'), 'tone' => 'amber');
        }

        return $row;
    }

    if ($pending) {
        $row['pill'] = array('label' => lang('Proposal'), 'tone' => 'amber');
    } elseif ($status === 'applied') {
        $by = (string) ($entry['decided_by'] ?? '');

        // Applied by the job itself: Undo while it is open (7 days).
        if (!empty($entry['by_agent'])) {
            $row['pill'] = array('label' => lang('Applied'), 'tone' => 'teal');

            if (!empty($entry['can_undo'])) {
                $row['buttons'][] = 'undo';
            }

            // A post that stands on the site by it (site_keeper_publish.php).
            if (!empty($entry['published'])) {
                $row['pill']['label'] = lang('Published on the site');
                $row['link'] = (string) $entry['published']['url'];
            }
        } elseif (($state === 'working') || ($by === '')) {
            $row['pill'] = array('label' => lang('Applied'), 'tone' => 'teal');
        } elseif (!empty($entry['edited'])) {
            $row['line'] = lang(array('string' => 'Edited and approved by {var:1}', 'vars' => $by));
        } else {
            $row['line'] = lang(array('string' => 'Applied · approved by {var:1}', 'vars' => $by));
        }

        $row['line'] = implode(' · ', array_merge(($row['line'] !== '') ? array($row['line']) : array(), $sees ? (array) ($entry['chosen'] ?? array()) : array(),
            !empty($entry['found']['owed']) ? array((string) $entry['found']['line']) : array()));

        // Written, but a draft still: why (ws_keeper_after_web_stays()).
        if ($sees && ((string) ($change['error'] ?? '') !== '')) {
            $row['line'] = (string) $change['error'] . (($row['line'] !== '') ? ' · ' . $row['line'] : '');
        }

        // A record with no Recycle Bin says so before it goes.
        $row['undo_asks'] = (string) ($entry['undo_asks'] ?? '');

        // A person's own yes that goes back (ws_agent_undo_asked()).
        if (empty($entry['by_agent']) && !empty($entry['can_undo'])) {
            $row['buttons'][] = 'undo';
        }
    } elseif ($status === 'undone') {
        $row['pill'] = array('label' => lang('Undone'), 'tone' => 'gray');

        if ((string) ($entry['undone_by'] ?? '') !== '') {
            $row['line'] = lang(array('string' => 'Undone by {var:1} · {var:2}', 'vars' => array((string) $entry['undone_by'], (string) ($entry['undone'] ?? ''))));
        }
    } elseif ($status === 'dismissed') {
        $row['pill'] = array('label' => lang('Dismissed'), 'tone' => 'rose');

        if ($sees && ((string) ($change['error'] ?? '') !== '')) {
            $row['line'] = (string) $change['error'];
        }
    } else {
        // Stale or failed: the record changed meanwhile, or the write failed.
        $row['pill'] = array('label' => lang('Not applied'), 'tone' => 'rose');
        $row['line'] = ($sees && ((string) ($change['error'] ?? '') !== '')) ? (string) $change['error'] : $row['line'];
    }

    return $row;
}

/**
 * The card's markup from ws_assist_card_data(): look A's inner card, pills,
 * icon tiles and buttons; every word escaped. The screen binds the buttons
 * by their data-ws-assist attribute. Pure but for lang().
 *
 * @param array $card
 * @return string
 */
function ws_assist_card_html($card)
{
    $pill = function ($pill, $class = '') {
        return is_array($pill) ? '<span class="pg-pill pg-tone-' . h($pill['tone']) . ($class !== '' ? ' ' . $class : '') . '">' . h($pill['label']) . '</span>' : '';
    };

    $html = '<div class="pg-card-inner ws-assist-card ws-assist-' . h($card['state']) . '" data-ws-assist-job="' . (int) $card['job_id'] . '">'
        . '<div class="ws-assist-head"><i class="bi bi-stars ws-assist-mark" aria-hidden="true"></i>'
        . '<strong class="ws-assist-title" title="' . h($card['title']) . '">' . h($card['title']) . '</strong>' . $pill($card['pill'], 'ws-assist-pill') . '</div>';

    if (is_array($card['progress'])) {
        $html .= '<div class="progress ws-assist-progress" role="progressbar" aria-label="' . h($card['line']) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int) $card['progress']['percent'] . '">'
            . '<div class="progress-bar" style="width: ' . (int) $card['progress']['percent'] . '%"></div></div>';
    }

    if ((string) $card['line'] !== '') {
        $html .= '<p class="pg-text-2 ws-assist-line">' . h($card['line']) . '</p>';
    }

    // The pictures and designs it made (assist_making.php).
    if (!empty($card['made'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
        $html .= ws_assist_made_html($card['made'], (string) ($card['base'] ?? ''));
    }

    if (!empty($card['rows'])) {
        $html .= '<div class="ws-assist-rows" role="list">';

        foreach ($card['rows'] as $row) {
            $html .= ws_assist_card_row_html($row, $pill);
        }

        $html .= '</div>';
    }

    foreach ($card['questions'] as $question) {
        $html .= '<div class="ws-assist-question">'
            . '<div class="ws-assist-question-head">' . $pill(array('label' => lang('Question'), 'tone' => 'violet')) . '<strong class="ws-assist-row-title" title="' . h($question['title']) . '">' . h($question['title']) . '</strong></div>'
            . (((string) $question['text'] !== '') ? '<p class="ws-assist-question-text">' . h($question['text']) . '</p>' : '')
            . (empty($question['may_answer']) ? (!empty($question['choices']) ? '<p class="pg-text-meta ws-assist-choices">' . h(lang(array('string' => 'Choices: {var:1}', 'vars' => implode(' · ', $question['choices'])))) . '</p>' : '')
                : ws_assist_card_answer_html($question))
            . '</div>';
    }

    // "Make your dismissal a rule?" (assist_notes.php).
    $html .= ws_assist_notes_card_html($card['rule'] ?? null);

    $foot = $card['foot'];
    $buttons = '';

    if ($foot['stop']) {
        $buttons .= '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-assist="stop"><i class="bi bi-stop-circle" aria-hidden="true"></i>' . h(lang('Stop')) . '</button>'
            . '<span class="pg-text-meta ws-assist-note">' . h(lang('What is done stays. The records left wait for the next run.')) . '</span>';
    }

    if ((int) $foot['approve'] > 0) {
        $buttons .= '<button type="button" class="pg-button pg-button-fill pg-button-sm" data-ws-assist="apply-all" data-count="' . (int) $foot['approve'] . '"'
            . (((int) ($foot['cut'] ?? 0) > 0) ? ' data-cut="' . h(ws_assist_cut_left_text((int) $foot['cut'])) . '"' : '') . '><i class="bi bi-check2-all" aria-hidden="true"></i>' . h(lang('Approve all')) . '</button>';
    }

    if ((int) $foot['dismiss'] > 0) {
        $buttons .= '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-ws-assist="dismiss-all" data-count="' . (int) $foot['dismiss'] . '">' . h(lang('Dismiss all')) . '</button>';
    }

    if ((int) ($foot['undo_run'] ?? 0) > 0) {
        $buttons .= '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-assist="undo-run" data-count="' . (int) $foot['undo_run'] . '"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Undo this run')) . '</button>';
    }

    if ((string) $foot['run_url'] !== '') {
        $buttons .= '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($foot['run_url']) . '" data-ws-assist="run">' . h(lang('Run record')) . '</a>';
    }

    if ((string) $foot['time_left'] !== '') {
        $buttons .= '<span class="pg-text-meta ws-assist-time">' . h($foot['time_left']) . '</span>';
    }

    if ((string) $foot['stats'] !== '') {
        $html .= '<p class="pg-text-meta ws-assist-stats">' . h($foot['stats']) . '</p>';
    }

    if ($buttons !== '') {
        $html .= '<div class="ws-assist-foot">' . $buttons . '</div>';
    }

    if ((int) ($foot['undo_run'] ?? 0) > 0) {
        $html .= '<p class="pg-text-meta ws-assist-others">' . h(lang('within 7 days')) . '</p>';
    }

    if ((string) $foot['others'] !== '') {
        $html .= '<p class="pg-text-meta ws-assist-others">' . h($foot['others']) . '</p>';
    }

    return $html . '</div>';
}

/**
 * The answers a decider gives a question on the card: a button for each
 * choice, "Leave it", and a typed answer; "Leave it" alone where the record
 * is closed to them. Pure but for lang().
 *
 * @param array $question ws_assist_card_data()'s questions entry
 * @return string
 */
function ws_assist_card_answer_html($question)
{
    $item = (int) $question['item_id'];
    $html = '<div class="ws-assist-answers">';

    foreach ((array) $question['choices'] as $choice) {
        $html .= '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-assist="answer" data-item="' . $item . '" data-answer="' . h($choice) . '">' . h($choice) . '</button>';
    }

    $label = lang('Write an answer');
    $html .= '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-ws-assist="leave" data-item="' . $item . '">' . h(lang('Leave it')) . '</button></div>';

    if (!empty($question['closed'])) {
        return $html;
    }

    return $html
        . '<div class="ws-assist-answer-row"><input type="text" class="pg-input pg-input-sm ws-assist-answer-input" maxlength="500" data-ws-assist-input="' . $item . '" placeholder="' . h($label) . '" aria-label="' . h($label) . '">'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-assist="answer-text" data-item="' . $item . '">' . h(lang('Send')) . '</button></div>';
}

/**
 * One row of the card. Pure but for lang().
 *
 * @param array    $row
 * @param callable $pill
 * @return string
 */
function ws_assist_card_row_html($row, $pill)
{
    $side = $pill($row['pill']);

    if ((string) ($row['link'] ?? '') !== '') {
        $side .= '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($row['link']) . '" target="_blank" rel="noopener" aria-label="' . h(lang('Open the post') . ': ' . $row['title']) . '">' . h(lang('Open the post')) . '</a>';
    }

    foreach ($row['buttons'] as $button) {
        if ($button === 'diff') {
            $side .= '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-ws-assist="diff" data-change="' . (int) $row['change'] . '">' . h(lang('See the difference')) . '</button>';
            continue;
        }

        if ($button === 'open-flow') {
            $side .= '<button type="button" class="pg-button pg-button-fill pg-button-sm" data-ws-assist="open-flow" data-change="' . (int) $row['change'] . '"><i class="bi bi-diagram-3" aria-hidden="true"></i>' . h(lang('Open as a flow')) . '</button>';
            continue;
        }

        if ($button === 'undo') {
            $label = lang(array('string' => 'Undo the change to {var:1}', 'vars' => $row['title']));
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
            $side .= '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-ws-assist="undo" data-change="' . (int) $row['change'] . '"' . ws_change_asks_attribute($row['undo_asks'] ?? '') . ' aria-label="' . h($label) . '">'
                . '<i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Undo')) . '</button>';
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
        $asks = isset($row['asks']) ? ws_change_asks_attribute($row['asks']) : '';

        if ($button === 'for_good') {
            $side .= '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-assist="for-good" data-change="' . (int) $row['change'] . '"' . $asks . ' title="' . h($row['for_good']['help']) . '">'
                . h($row['for_good']['text']) . '</button>';
            continue;
        }

        $label = ($button === 'apply')
            ? lang(array('string' => 'Approve the change to {var:1}', 'vars' => $row['title']))
            : lang(array('string' => 'Dismiss the change to {var:1}', 'vars' => $row['title']));

        if (!empty($row['words'][$button])) {
            $side .= '<button type="button" class="pg-button ' . (($button === 'apply') ? 'pg-button-fill' : 'pg-button-ghost') . ' pg-button-sm" data-ws-assist="' . h($button) . '" data-change="' . (int) $row['change'] . '"' . (($button === 'apply') ? $asks : '') . ' title="' . h($label) . '">'
                . h($row['words'][$button]) . '</button>';
            continue;
        }

        $side .= '<button type="button" class="pg-icon-button pg-icon-button-sm" data-ws-assist="' . h($button) . '" data-change="' . (int) $row['change'] . '"' . (($button === 'apply') ? $asks : '') . ' title="' . h($label) . '" aria-label="' . h($label) . '">'
            . '<i class="bi ' . (($button === 'apply') ? 'bi-check2' : 'bi-x-lg') . '" aria-hidden="true"></i></button>';
    }

    return '<div class="pg-card-inner-row ws-assist-row' . (!empty($row['for_good']) ? ' ws-assist-row-long' : '') . '" role="listitem">'
        . '<span class="pg-icon-tile pg-tone-' . h($row['tile']['tone']) . '" aria-hidden="true"><i class="bi ' . h($row['tile']['icon']) . '"></i></span>'
        . '<div class="ws-assist-row-text"><strong class="ws-assist-row-title" title="' . h($row['title']) . '">' . h($row['title']) . '</strong>'
        . (((string) $row['line'] !== '') ? '<span class="pg-text-meta ws-assist-row-line">' . h($row['line']) . '</span>' : '') . ws_assist_card_said_html($row['said'] ?? array()) . ($row['pictures_html'] ?? '') . ($row['sources_html'] ?? '') . ($row['choices_html'] ?? '')
        . (!empty($row['for_good']) ? '<span class="pg-text-meta">' . h($row['for_good']['help']) . '</span>' : '') . '</div>'
        . (($side !== '') ? '<div class="ws-assist-row-side">' . $side . '</div>' : '')
        . '</div>';
}

/**
 * What the write of an applied change had to say, under its row. Pure.
 *
 * @param array[] $said ws_assist_decided_kept()'s of the change
 * @return string HTML, '' for nothing
 */
function ws_assist_card_said_html($said)
{
    $lines = array_map(function ($one) {
        return '<li>' . h($one['text'] ?? '') . (((string) ($one['url'] ?? '') !== '') ? ' <a href="' . h($one['url']) . '">' . h($one['label'] ?? '') . '</a>' : '') . '</li>';
    }, (array) $said);

    return $lines ? '<ul class="pg-text-meta mb-0">' . implode('', $lines) . '</ul>' : '';
}

/**
 * The cards of a page of messages for one reader: message id => assist
 * payload (job_id, state, flow, open, html, changes by id).
 * The changes are the ones ws_changes_map() already read for the page.
 *
 * @param array $viewer
 * @param int[] $ids     message ids
 * @param array $changes ws_changes_map() of the same messages
 * @return array
 */
function ws_assist_cards_map($viewer, $ids, $changes)
{
    $ids = array_values(array_filter(array_map('intval', (array) $ids)));

    if (empty($ids) || !function_exists('ws_assist_ready') || !ws_assist_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
    $jobs = (array) db_items("SELECT * FROM ws_assist_jobs WHERE message_id IN (" . implode(',', $ids) . ")");

    if (empty($jobs)) {
        return array();
    }

    $job_ids = array_map(function ($job) {
        return (int) $job['id'];
    }, $jobs);
    $items = array();
    $proposed = array();
    $designed = array();

    // The records are named as the reader may read them now, those of every
    // card of the page together.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');

    foreach (ws_assist_api_items_as_read($viewer, (array) db_items("SELECT * FROM ws_assist_items WHERE job_id IN (" . implode(',', $job_ids) . ") ORDER BY job_id, position, id")) as $item) {
        $items[(int) $item['job_id']][] = $item;
    }

    // A translation's row names its languages, a page's says whether it goes
    // on the site and a new record's needs its form, so only their fields are
    // read.
    foreach ((array) db_items("SELECT id, assist_job_id, record_type, record_id, status, error,
        IF(record_type IN ('translation', 'record_translation', 'page_publish') OR record_type = 'record_new' OR (record_type = 'page_new' AND status = 'pending'), fields, '') AS fields
        FROM ws_ai_changes WHERE assist_job_id IN (" . implode(',', $job_ids) . ") ORDER BY id") as $change) {
        $proposed[(int) $change['assist_job_id']][] = $change;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    $by_id = array_column($jobs, null, 'id');

    foreach (ws_assist_design_rows($job_ids) as $change) {
        $change['approvals'] = ($change['status'] === 'pending') ? ws_assist_design_approvals($by_id[$change['assist_job_id']], -$change['id'])['label'] : '';
        $proposed[$change['assist_job_id']][] = $change;
        $designed[$change['assist_job_id']][] = $change;
    }

    // A bulk change that wrote nothing is not counted as applied; those of
    // every card are read together.
    $weighed = $proposed ? ws_assist_changes_weighed(array_merge(...array_values($proposed))) : array();
    $proposed = array();

    foreach ($weighed as $change) {
        $proposed[(int) $change['assist_job_id']][] = $change;
    }

    $sees = ws_assist_record_kinds($viewer);

    $now = time();
    $out = array();
    $cards = array();
    $made = array();

    // The files every card's job made, by the reader's right on each
    // (assist_making.php).
    foreach ($jobs as $job) {
        if ((strpos((string) $job['config'], '"made":[{') !== false) || (strpos((string) $job['config'], '"posts":[{') !== false)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
            $made[(int) $job['id']] = json_decode((string) $job['config'], true);
        }
    }

    if ($made) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
    }

    $made = $made ? ws_assist_made_rows($viewer, $made) : array();
    $said = ws_assist_decided_kept($viewer, $jobs);
    $pictures = array();
    $holders = array();

    // The proposals of a kind that takes a picture, a canvas alone in a
    // record's upload field too (assist_picture_card.php).
    foreach ($proposed as $list) {
        foreach ($list as $change) {
            if (in_array((string) $change['record_type'], array('product', 'product_new', 'product_group', 'file', 'form', 'page', 'page_new', 'record_new'), true)) {
                $holders[] = (int) $change['id'];
            }
        }
    }

    if ($holders) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_card.php');
        $pictures = array_map('ws_assist_picture_row_html', ws_assist_picture_sides($viewer, (array) db_items("SELECT id, assist_job_id, record_type, record_id, action, fields
            FROM ws_ai_changes WHERE action <> 'bulk' AND id IN (" . implode(',', $holders) . ")"), true));
    }

    foreach ($jobs as $job) {
        $message_id = (int) $job['message_id'];
        $entries = array();

        foreach ((array) ($changes[$message_id] ?? array()) as $entry) {
            $entries[(int) $entry['id']] = $entry;
        }

        // Only the people the box names decide (assist_deciders.php).
        $entries = ws_assist_decide_entries($viewer, $job, $entries);
        $reader = ws_assist_card_reader($viewer, $job);
        $reader['sees'] = $sees;
        $listed = $items[(int) $job['id']] ?? array();
        $proposed[(int) $job['id']] = ws_assist_card_named($viewer, $listed, $proposed[(int) $job['id']] ?? array());
        $reader['closed'] = ws_assist_card_closed($viewer, $job, array_merge($listed, array_map(function ($change) {
            return array('record_type' => ws_assist_item_type((string) $change['record_type']), 'record_id' => (int) $change['record_id']);
        }, ws_assist_card_unlisted($listed, $proposed[(int) $job['id']]))));
        $reader['answers'] = array();
        $reader['design_undo'] = isset($designed[(int) $job['id']]) ? count(ws_assist_design_undo_ids($viewer, $job)) : 0;
        $reader['design'] = ws_assist_design_waits($viewer, $designed[(int) $job['id']] ?? array(), $job);
        $reader['told'] = ws_assist_told($viewer, $job);

        if (ws_assist_decide_routed(ws_assist_job_settings($job))) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_decide_record.php');
            $reader['waits_for'] = ws_assist_decide_waits_for($job, array_keys(array_filter($entries, function ($entry) {
                return (string) ($entry['status'] ?? '') === 'pending';
            })));
        }

        // Who answers each open question (assist_answers.php).
        if ((string) $job['status'] === 'waiting') {
            foreach ($items[(int) $job['id']] ?? array() as $item) {
                if ((string) $item['status'] === 'question') {
                    $reader['answers'][(int) $item['id']] = ws_assist_reply_may($viewer, $job, $item);
                }
            }
        }

        // A failed job's line says the assistant's reason whole.
        if ((string) $job['status'] === 'failed') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');
            $job['error'] = ws_fail_job_said($job);
        }

        $card = ws_assist_card_data($job, $items[(int) $job['id']] ?? array(), $proposed[(int) $job['id']] ?? array(), $entries, $reader, $now);
        // What the Site keeper's run published is public, so every reader is told.
        if (pg_user_id_is_keeper($job['actor_id'] ?? 0) && in_array($card['state'], array('done', 'empty', 'unfinished'), true)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');
            $card['line'] = trim($card['line'] . ' ' . ws_keeper_made_card($job));
        }

        // The hand-over and the second pair of eyes (assist_second.php).
        $card = ws_assist_second_card($card, $job);
        // Each record's checks of the instruction (assist_record_new.php).
        $card = function_exists('ws_assist_checks_card') ? ws_assist_checks_card($card, $job, $items[(int) $job['id']] ?? array(), $proposed[(int) $job['id']] ?? array()) : $card;
        $card['rule'] = $reader['told'] ? ws_assist_notes_card_rule($viewer, $job, $card['state']) : null;

        // A reply not written into the channel, for whoever is told it.
        $held = (string) (json_decode((string) $job['config'], true)['reply_held'] ?? '');

        if (($held !== '') && $reader['told'] && ws_assist_records_open($reader, $items[(int) $job['id']] ?? array())) {
            $card['line'] = trim($card['line'] . ' ' . lang(array('string' => 'Its last reply: {var:1}', 'vars' => $held)));
        }

        // The pictures a proposal puts, for a reader of its values, and what
        // an applied change's write had to say, by the reader's own right.
        foreach ($card['rows'] as $at => $row) {
            // A row closed to the reader holds the general line alone.
            if (isset($said[(int) $row['change']])) {
                $card['rows'][$at]['said'] = empty($row['closed']) ? $said[(int) $row['change']] : ws_change_said_general($said[(int) $row['change']]);
            }

            if (isset($pictures[(int) $row['change']]) && empty($row['closed']) && empty($entries[(int) $row['change']]['hidden'])) {
                $card['rows'][$at]['pictures_html'] = $pictures[(int) $row['change']];
            }
        }

        // The pages a researched article was written from.
        if (strpos((string) $job['config'], '"research":') !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_record.php');
            $card = ws_keeper_research_card($card, $job, $proposed[(int) $job['id']] ?? array(), $entries);
        }

        $config = json_decode((string) $job['config'], true);

        // A working card that shows no progress keeps to its line and Stop.
        if (isset($made[(int) $job['id']]) && (($card['state'] !== 'working') || ws_assist_job_settings($job)['live'])) {
            $card['made'] = $made[(int) $job['id']];
            $card['base'] = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
        }

        $cards[$message_id] = $card;
        $out[$message_id] = array(
            'job_id'  => (int) $job['id'],
            'state'   => $card['state'],
            'flow'    => (string) ($config['flow_name'] ?? ''),
            'open'    => in_array($card['state'], array('working', 'waiting'), true),
            'html'    => '',
            'changes' => (object) $entries,
        );
    }

    // A tagged record is named as the reader may read it (assist_words.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');

    foreach (ws_assist_words_named($viewer, $cards) as $message_id => $card) {
        $out[$message_id]['html'] = ws_assist_card_html($card);
    }

    return $out;
}

/**
 * Whether a job tells its reader the name and the words of a record: they
 * hold the kind's right and open the record. Pure.
 *
 * @param array  $reader sees (record type => bool), closed (record type => ids)
 * @param string $type
 * @param int    $id
 * @return bool
 */
function ws_assist_record_open($reader, $type, $id)
{
    return !empty($reader['sees'][(string) $type]) && !in_array((int) $id, (array) ($reader['closed'][(string) $type] ?? array()), true);
}

/**
 * Whether a job's reader opens every record it worked on: what the assistant
 * wrote of the job as a whole may speak of any of them. Pure.
 *
 * @param array   $reader
 * @param array[] $rows   rows with record_type and record_id
 * @return bool
 */
function ws_assist_records_open($reader, $rows)
{
    foreach ((array) $rows as $row) {
        if (!ws_assist_record_open($reader, (string) $row['record_type'], (int) $row['record_id'])) {
            return false;
        }
    }

    return true;
}

/**
 * The records of a job whose words a reader is not told now: the card, the
 * run view, a trial and the API's answer leave out what was asked, answered
 * and noted of them, by the rule their titles follow (assist_names.php). For
 * the person the job runs for and the managers too; anybody else also needs
 * what the record's own card asks (ws_change_closed()).
 *
 * @param array   $viewer
 * @param array   $job
 * @param array[] $items ws_assist_items of the job
 * @return array record type => ids
 */
function ws_assist_card_closed($viewer, $job, $items)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');
    $closed = ws_assist_drafts_closed($viewer, $job, $items, ws_assist_records_closed($viewer, $items));

    if (((int) $job['actor_id'] === (int) $viewer['id']) || ((int) ($viewer['role'] ?? 9) < 3)) {
        return $closed;
    }

    ws_change_open_load();
    $ids = array();

    foreach ($items as $item) {
        $ids[(string) $item['record_type']][] = (int) $item['record_id'];
    }

    foreach ($ids as $type => $of_type) {
        $closed[$type] = array_values(array_unique(array_merge($closed[$type] ?? array(), ws_change_closed($viewer, ($type === 'page_design') ? 'page' : $type, $of_type))));
    }

    return $closed;
}

/**
 * Where an administrator opens a run of the Site keeper, whose flow is
 * nobody's: on its own screen.
 *
 * @param array $viewer
 * @param array $job
 * @return string '' for another job or another reader
 */
function ws_assist_card_keeper_url($viewer, $job)
{
    if (!pg_user_id_is_keeper($job['actor_id'] ?? 0) || ((int) ($job['trial'] ?? 0) !== 0)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

    return ws_site_keeper_may($viewer) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/site_keeper.php?run=' . (int) $job['id'] . '#ws-keeper-runs' : '';
}

/**
 * What a reader may do with a job's run: stop the job (who may edit the
 * flow or cancel the run), open the run record (who may see the run); the
 * name of the person the flow runs for, and of whoever stopped it.
 *
 * @param array $viewer
 * @param array $job
 * @return array may_stop, run_url, actor, stopped_by
 */
function ws_assist_card_reader($viewer, $job)
{
    $flow = ws_flow((int) $job['flow_id']);
    $run = ws_flow_run((int) $job['run_id']);
    $access = ($flow && $run) ? ws_flow_run_access($viewer, $flow, $run) : '';
    $stopped_by = 0;

    foreach (ws_assist_log_lines((string) $job['log']) as $line) {
        if (((string) $line['kind'] === 'stopped') && ((string) ($line['values']['why'] ?? '') === 'person')) {
            $stopped_by = (int) ($line['values']['by'] ?? 0);
        }
    }

    return array(
        'may_stop'   => ($access !== '') && ws_flow_run_cancel_allowed($access, (int) $run['started_by'] === (int) $viewer['id']),
        'run_url'    => ($access !== '') ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_flows.php?flow=' . (int) $job['flow_id'] . '&run=' . (int) $job['run_id'] . '&box=' . rawurlencode((string) $job['node_id']) : ws_assist_card_keeper_url($viewer, $job),
        'actor'      => ws_person_name((int) $job['actor_id']),
        'stopped_by' => ($stopped_by > 0) ? ws_person_name($stopped_by) : '',
    );
}

/**
 * Posts the job's card: one message as the assistant in the report
 * channel, its text the flow's name. A model assistant writes through its
 * own application, Pinegrap AI through its own; where neither its owner nor
 * the person the flow runs for may write in the channel nothing is posted.
 *
 * @param array $job     ws_assist_jobs, just written
 * @param array $channel the report channel
 * @param array $config  the job's settings
 * @return int the message's id, 0 when none was posted
 */
function ws_assist_card_post($job, $channel, $config)
{
    $writer = ws_assist_card_writer($job, $channel, (string) $config['assistant']);

    if (!$writer) {
        return 0;
    }

    $name = trim((string) ($config['flow_name'] ?? ''));
    $sent = ws_message_send($writer['writer'], $channel, ($name !== '') ? $name : lang('Complete with an assistant'), array('app_id' => (int) $writer['app_id'], 'flow_id' => (int) ($job['flow_id'] ?? 0)));

    if (!$sent['ok']) {
        return 0;
    }

    db("UPDATE ws_assist_jobs SET message_id = '" . (int) $sent['message_id'] . "' WHERE id = '" . (int) $job['id'] . "'");

    return (int) $sent['message_id'];
}

/**
 * Who writes as a job's assistant in its report channel: a model assistant
 * and Claude through their own applications, Pinegrap AI through its own; null where
 * neither its owner nor the person the flow runs for may write there. The
 * card and the assistant's replies under it (assist_answers.php).
 *
 * @param array  $job
 * @param array  $channel
 * @param string $assistant the job's assistant (ai, claude, model:<id>, agent:<id>, mcp:<id>)
 * @return array|null writer, app_id
 */
function ws_assist_card_writer($job, $channel, $assistant)
{
    // Claude writes through its own application (assist_claude.php).
    if ((string) $assistant === 'claude') {
        return ws_assist_claude_card_writer($job, $channel);
    }

    // An app agent through its application, an MCP agent in the actor's
    // name (assist_agents.php).
    if (function_exists('ws_assist_agents_kind') && (ws_assist_agents_kind((string) $assistant) !== '')) {
        return ws_assist_agents_card_writer($job, $channel);
    }

    $model = (strpos($assistant, 'model:') === 0) ? ws_model_agent_row(ws_model_agent_id_of($assistant)) : null;
    $before = function_exists('ws_model_running') ? ws_model_running() : null;

    // The application the assistant writes through is the one ws_ai_app()
    // gives while that assistant runs.
    if ($model) {
        ws_model_running($model);
    }

    $app = ws_ai_app();
    $writer = $app ? ws_assistant_writer(ws_ai_owner(), ws_ai_viewer((int) $job['actor_id']), $channel) : null;

    if ($model) {
        ws_model_running(is_array($before) ? $before : null);
    }

    return $writer ? array('writer' => $writer, 'app_id' => (int) $app['id']) : null;
}

/**
 * Whether a job's card shows its progress live (the box's "Show progress
 * live on the card"), once a request for each job.
 *
 * @param int $job_id
 * @return bool
 */
function ws_assist_card_live($job_id)
{
    static $live = array();

    if (!isset($live[(int) $job_id])) {
        $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);
        $live[(int) $job_id] = !is_array($config) || !array_key_exists('live', $config) || !empty($config['live']);
    }

    return $live[(int) $job_id];
}

/**
 * Stamps a job's card so an open channel draws it again. A step of the
 * work's progress (a record read or skipped, the next record handed over)
 * stamps it only while the card shows progress live.
 *
 * @param int  $job_id
 * @param bool $progress
 */
function ws_assist_card_touch($job_id, $progress = false)
{
    if ($progress && !ws_assist_card_live($job_id)) {
        return;
    }

    if (function_exists('ws_interact_ready') && ws_interact_ready()) {
        db("UPDATE ws_messages SET touched_at = '" . time() . "'
            WHERE id = (SELECT message_id FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "') AND id > 0");
    }
}

/**
 * Approve all or Dismiss all: each pending change of the job decided one
 * by one through today's route and its own check, so only what the reader
 * may decide is decided. What the check refuses is left for others; what
 * passes it but cannot be written (the record changed meanwhile) is
 * counted apart, and so is an approval that only waits for the other
 * deciders (assist_deciders.php). An approval is counted by what its change
 * holds after the last press (ws_assist_decided_as()).
 *
 * @param array  $viewer
 * @param int    $job_id
 * @param string $decision apply | dismiss
 * @param string|null $listed the changes the card offered to approve, by id
 * @return array ok, error, done, waiting, left, failed, nothing, writing,
 *               refused, cut (left out, their write was cut half way), text
 */
function ws_assist_decide_all($viewer, $job_id, $decision, $listed = null)
{
    $job = ws_assist_job($job_id);
    $channel = $job ? ws_channel((int) $job['channel_id']) : null;

    if (!$job || !$channel || !ws_can_read_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('That job could not be found.'), 'done' => 0, 'waiting' => 0, 'left' => 0, 'failed' => 0, 'nothing' => 0, 'writing' => 0, 'refused' => 0, 'cut' => 0, 'text' => '');
    }

    $apply = ($decision === 'apply');
    $rows = (array) db_items("SELECT id, record_type, action, fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'pending' ORDER BY id");
    // Approve all leaves out what is asked every time.
    $ids = array_map('intval', array_column($apply ? ws_assist_decide_all_takes($rows) : $rows, 'id'));
    $asked = count($rows) - count($ids);
    $ids = $apply ? ws_assist_decide_all_listed($ids, $listed) : $ids;
    $config = json_decode((string) $job['config'], true);

    // Approve all leaves a row the second pair of eyes set aside to be
    // decided on its own (assist_second.php).
    $ids = $apply ? array_values(array_diff($ids, ws_assist_second_aside_ids(is_array($config) ? $config : array()))) : $ids;

    // Nor does it take one whose write was cut half way: a part of it may
    // stand already, so a person looks at it on its own row.
    $cut = $apply ? array_values(array_intersect($ids, array_keys(ws_assist_cut_ids($job)))) : array();
    $ids = array_values(array_diff($ids, $cut));
    $counts = ws_assist_decide_each($ids, function ($id) use ($viewer, $apply) {
        return $apply ? ws_change_apply_check($viewer, $id)['ok'] : ws_change_dismiss_check($viewer, $id)['ok'];
    }, function ($id) use ($viewer, $apply) {
        if (!$apply) {
            return ws_change_dismiss($viewer, $id)['ok'];
        }

        $result = ws_change_apply($viewer, $id);

        return ($result['ok'] && !empty($result['waiting'])) ? 'waiting' : $result['ok'];
    }, $apply ? function ($ids) {
        return array_map('ws_assist_decided_as', array_column((array) db_items("SELECT id, status, action, IF(action = 'bulk', snapshot, '') AS snapshot FROM ws_ai_changes WHERE id IN (" . implode(',', $ids) . ')'), null, 'id'));
    } : null);

    $mine = count(array_filter($cut, function ($id) use ($viewer) {
        return ws_change_apply_check($viewer, $id)['ok'];
    }));
    $counts['left'] += count($cut) - $mine;
    $counts['cut'] = $mine;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
    $waits = ($counts['waiting'] > 0) ? ws_assist_decide_waits(ws_assist_job($job_id)) : '';

    return array('ok' => true, 'error' => '') + $counts + array('text' => ws_assist_decide_all_text($apply, $counts['done'], $counts['left'], $counts['failed'], $counts['waiting'], $asked, $counts, $waits));
}

/**
 * The pending changes Approve all takes: not one that is asked every time
 * (ws_change_row_asks_always()) or of a kind only a person presses
 * (ws_change_person_only()), which has its own answer on its row. Pure
 * but for the catalogue.
 *
 * @param array[]    $rows  ws_ai_changes
 * @param array|null $types ws_change_types()
 * @return array[]
 */
function ws_assist_decide_all_takes($rows, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;

    return array_values(array_filter((array) $rows, function ($row) use ($types) {
        return !ws_change_row_asks_always($row, $types) && !ws_change_person_only((string) ($row['record_type'] ?? ''), $types);
    }));
}

/**
 * Of the changes Approve all may take, the ones that stood on the card as it
 * was pressed: one proposed since waits for its own yes. Pure.
 *
 * @param int[]       $ids
 * @param string|null $listed ids with commas between; null from a page that sends none
 * @return int[]
 */
function ws_assist_decide_all_listed($ids, $listed)
{
    return ($listed === null) ? array_values($ids) : array_values(array_intersect($ids, array_map('intval', explode(',', (string) $listed))));
}

/**
 * Decides each change in turn: one the check refuses is left for others,
 * one that passes it is decided, and counted apart when the decision
 * fails or only waits for the other deciders. Pure but for the callables.
 *
 * @param int[]    $ids
 * @param callable $may    id => bool, the route's own check
 * @param callable $decide id => bool|'waiting', the route; 'waiting' for an
 *                         approval counted but not written yet
 * @param callable|null $became the ids accepted => id => what each came to
 *                         (ws_assist_decided_as()), read after the last
 *                         press; null counts the answers
 * @return array done, waiting, left, failed, nothing (written, but no record
 *               changed), writing, refused (none of its records could be)
 */
function ws_assist_decide_each($ids, $may, $decide, $became = null)
{
    $out = array('done' => 0, 'waiting' => 0, 'left' => 0, 'failed' => 0, 'nothing' => 0, 'writing' => 0, 'refused' => 0);
    $accepted = array();
    $denied = array();

    foreach ((array) $ids as $id) {
        if (!$may((int) $id)) {
            $out['left']++;
            continue;
        }

        $decided = $decide((int) $id);

        if ($decided) {
            $accepted[(int) $id] = ($decided === 'waiting') ? 'waiting' : 'done';
        } else {
            $denied[] = (int) $id;
        }
    }

    // Only a stale row's record changed meanwhile. One the write refused, or
    // that still waits, says no more than that it was not applied: its row
    // gives the reason.
    $now = ($denied && $became) ? $became($denied) : array();

    foreach ($denied as $id) {
        $out[in_array($now[$id] ?? '', array('refused', 'waiting'), true) ? 'refused' : 'failed']++;
    }

    // One yes can write the changes whose own yes only waited.
    if ($accepted && $became) {
        $accepted = array_intersect_key($became(array_keys($accepted)), $accepted) + $accepted;
    }

    foreach ($accepted as $as) {
        $out[$as]++;
    }

    return $out;
}

/**
 * What a change whose approval was accepted came to. A bulk change is
 * accepted as it starts: only its row knows what it wrote. Pure.
 *
 * @param array $row ws_ai_changes (status, action, snapshot)
 * @return string done | nothing | writing | refused | waiting | failed
 */
function ws_assist_decided_as($row)
{
    switch ((string) $row['status']) {
        case 'applied':
            return ws_assist_bulk_wrote_nothing($row) ? 'nothing' : 'done';

        case 'undone':
            return 'done';

        case 'applying':
            return 'writing';

        case 'pending':
            return 'waiting';

        case 'failed':
            return 'refused';
    }

    return 'failed';
}

/**
 * What Approve all or Dismiss all says it did. Pure but for lang().
 *
 * @param bool $apply
 * @param int  $done
 * @param int  $left    left for others
 * @param int  $failed  could not be applied
 * @param int  $waiting approved, waiting for the other deciders
 * @param int  $asked   answered on their own rows
 * @param array $bulk   nothing, writing, refused: bulk changes that changed
 *                      no record, are still written, could change none; cut:
 *                      those left out as their write was cut half way
 * @param string $waits ws_assist_decide_waits(): what the approved wait for
 * @return string
 */
function ws_assist_decide_all_text($apply, $done, $left, $failed, $waiting = 0, $asked = 0, $bulk = array(), $waits = '')
{
    $parts = array();
    $nothing = (int) ($bulk['nothing'] ?? 0);
    $writing = (int) ($bulk['writing'] ?? 0);
    $refused = (int) ($bulk['refused'] ?? 0);

    // "0 changes applied." is left out when the approvals only wait, when
    // their records are still written, and when they changed nothing.
    if (($done <= 0) && ($waiting <= 0) && ($writing <= 0) && ($nothing > 0)) {
        $parts[] = lang('Nothing was changed.');
        $nothing = 0;
    } elseif (($done > 0) || (($waiting <= 0) && ($writing <= 0))) {
        $parts[] = $apply
            ? lang(array('string' => '{var:1} change{suffix:1} applied.', 'vars' => (int) $done, 'suffix' => ws_assist_card_plural((int) $done)))
            : lang(array('string' => '{var:1} change{suffix:1} dismissed.', 'vars' => (int) $done, 'suffix' => ws_assist_card_plural((int) $done)));
    }

    if ($writing > 0) {
        $parts[] = lang(array('string' => '{var:1} still being applied.', 'vars' => $writing));
    }

    if ($nothing > 0) {
        $parts[] = lang(array('string' => '{var:1} changed nothing.', 'vars' => $nothing));
    }

    if ($waiting > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
        $parts[] = ws_assist_decide_waiting_said((int) $waiting, $waits);
    }

    if ($failed > 0) {
        $parts[] = lang(array('string' => '{var:1} could not be applied: the record changed meanwhile.', 'vars' => (int) $failed));
    }

    if ($refused > 0) {
        $parts[] = lang(array('string' => '{var:1} could not be applied.', 'vars' => $refused));
    }

    if ($left > 0) {
        $parts[] = lang(array('string' => '{var:1} left for others to decide.', 'vars' => (int) $left));
    }

    if ($asked > 0) {
        $parts[] = lang(array('string' => '{var:1} to be answered on their own row.', 'vars' => (int) $asked));
    }

    if ((int) ($bulk['cut'] ?? 0) > 0) {
        $parts[] = ws_assist_cut_left_text((int) $bulk['cut']);
    }

    return implode(' ', $parts);
}

/**
 * How many changes "Approve all" leaves out as their write was cut half way,
 * for its question and for what it did. Pure but for lang().
 *
 * @param int $count
 * @return string
 */
function ws_assist_cut_left_text($count)
{
    return lang(array('string' => '{var:1} left out: cut off while being written, to be approved on its own row.', 'vars' => (int) $count));
}

/**
 * Undo this run (the done card and the job record): every change the job
 * applied that is still open is undone through ws_agent_change_undo() and
 * its checks, newest first, so a record changed twice goes back in order.
 * The records it made go last: a new page's publishing is applied inside the
 * page's own write and can carry the older time of the two.
 * One the check refuses (the record changed since, no right) is counted
 * with its reason. A record it made has no way back; as a draft it stays,
 * which is said and is no failure.
 *
 * @param array $viewer
 * @param int   $job_id
 * @return array ok, error, done, failed, text
 */
function ws_assist_undo_run($viewer, $job_id)
{
    $job = ws_assist_job($job_id);
    $channel = $job ? ws_channel((int) $job['channel_id']) : null;

    // The undo is written in the report channel: not while the Workspace is off.
    if (!$job || !$channel || !ws_enabled() || !ws_can_read_channel($viewer, $channel) || !ws_agent_undo_ready()) {
        return array('ok' => false, 'error' => lang('That job could not be found.'), 'done' => 0, 'failed' => 0, 'text' => '');
    }

    $now = time();
    $reasons = array();
    $done = 0;
    $drafts = 0;

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'applied' AND applied_by_kind = 'assist'
            ORDER BY (action = 'create'), decided_at DESC, id DESC") as $change) {
        if (!ws_agent_undo_open($change, $now)) {
            continue;
        }

        $undone = ws_agent_change_undo($viewer, (int) $change['id']);

        if ($undone['ok']) {
            $done++;
        } elseif (((string) $change['record_type'] === 'record_new') && ((string) db_value("SELECT complete FROM forms WHERE id = '" . (int) $change['record_id'] . "'") === '0')) {
            $drafts++;
        } else {
            $reasons[] = (string) $undone['error'];
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    foreach (ws_assist_design_undo_ids($viewer, $job) as $id) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
        $undone = pg_design_ai_ws_action($viewer, 'revert', $id);

        if ($undone['ok']) {
            $done++;
        } else {
            $reasons[] = (string) $undone['error'];
        }
    }

    // A draft that stays is told beside what was undone; alone it is nothing done.
    if (($done === 0) && empty($reasons)) {
        return array('ok' => false, 'error' => lang('Nothing of this run can be undone any more.'), 'done' => 0, 'failed' => 0, 'text' => '');
    }

    // Nothing goes on with a run of the Site keeper that a person undid, nor
    // with the runs that carried it on, also when one of them still works.
    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_carry_on.php');
        ws_assist_config_change((int) $job['id'], function ($config) {
            return array('keeper' => array('undone' => true) + (array) ($config['keeper'] ?? array())) + (array) $config;
        });
        ws_site_keeper_waiting_remove(ws_keeper_chain_waiting((int) $job['id']), (int) $viewer['id'], $now);
    }

    return array('ok' => true, 'error' => '', 'done' => $done, 'failed' => count($reasons), 'text' => ws_assist_undo_run_text($done, $reasons, $drafts));
}

/**
 * How many changes of a job a person may still undo, for "Undo this run"
 * on the job record: applied by the job, open (7 days), with a way back,
 * of a kind the person may change, in a channel they post in.
 *
 * @param array $viewer
 * @param array $job
 * @return int
 */
function ws_assist_undo_run_offered($viewer, $job)
{
    $channel = (ws_agent_undo_ready() && ws_enabled()) ? ws_channel((int) $job['channel_id']) : null;

    if (!$channel || !ws_can_post_channel($viewer, $channel)) {
        return 0;
    }

    $now = time();
    $count = 0;

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'applied' AND applied_by_kind = 'assist'") as $change) {
        $count += (ws_agent_undo_open($change, $now) && (ws_agent_undo_reverse($change) !== null)
            && ws_change_allowed($viewer, (string) $change['record_type'], (int) $change['record_id'])
            && (ws_assist_pn_undo_held($change) === '') && (ws_agent_undo_draft_stays($viewer, $change) === '')) ? 1 : 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    return $count + count(ws_assist_design_undo_ids($viewer, $job));
}

/**
 * What Undo this run says it did: how many were undone, how many could not
 * be and why, each reason once. Pure but for lang().
 *
 * @param int      $done
 * @param string[] $reasons one for each change not undone
 * @param int      $drafts  records it made that stay as drafts
 * @return string
 */
function ws_assist_undo_run_text($done, $reasons, $drafts = 0)
{
    $parts = array(lang(array('string' => '{var:1} change{suffix:1} undone.', 'vars' => (int) $done, 'suffix' => ws_assist_card_plural((int) $done))));
    $reasons = array_values((array) $reasons);

    if (!empty($reasons)) {
        $parts[] = lang(array('string' => '{var:1} could not be undone:', 'vars' => count($reasons)));
        $parts[] = implode(' ', array_values(array_unique(array_filter($reasons))));
    }

    if ((int) $drafts === 1) {
        $parts[] = lang('The draft it wrote stays, and no visitor sees it. Delete it on its own screen if you do not want it.');
    } elseif ((int) $drafts > 1) {
        $parts[] = lang(array('string' => 'The {var:1} drafts it wrote stay, and no visitor sees them. Delete them on their own screens if you do not want them.', 'vars' => (int) $drafts));
    }

    return implode(' ', $parts);
}

/**
 * Whether the person may stop the job now: who may edit the flow or cancel
 * its run, while the job is queued or running. The record in hand finishes,
 * the rest wait for the next run.
 *
 * @param array      $viewer
 * @param array|null $job ws_assist_job()
 * @return array ok, error, status (403 or 422 when refused)
 */
function ws_assist_card_stop_check($viewer, $job)
{
    if (!$job || !ws_assist_card_reader($viewer, $job)['may_stop']) {
        return array('ok' => false, 'error' => lang('Only the owner of the flow or the person who started the run can stop the job.'), 'status' => 403);
    }

    if (!in_array((string) $job['status'], array('queued', 'running'), true)) {
        return array('ok' => false, 'error' => lang('The job is no longer working.'), 'status' => 422);
    }

    return array('ok' => true, 'error' => '', 'status' => 200);
}

/**
 * Stop on the work card: the job ends once the record in hand is done.
 *
 * @param array $viewer
 * @param int   $job_id
 * @return array ok, error
 */
function ws_assist_card_stop($viewer, $job_id)
{
    $job = ws_assist_job($job_id);
    $checked = ws_assist_card_stop_check($viewer, $job);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    ws_assist_job_stop($job, 'person', (int) $viewer['id']);

    // A job with nothing in hand ends now; one with a record in hand ends
    // once it is done.
    ws_assist_job_advance((int) $job['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * The words the card's script uses.
 *
 * @return array
 */
function ws_assist_card_js_strings()
{
    return array(
        'assist_decided_for' => ws_change_said_line(1, true),
        'assist_decided_none' => ws_change_said_line(0, true),
        'assist_edited'      => lang('The proposal was changed. It still waits for a decision.'),
        'assist_apply_all'   => lang('Approve all'),
        'assist_apply_ask'   => ws_js_template('Apply the {var:1} change{suffix:1} you may decide?', 1),
        'assist_stop_ask'    => lang('Stop the job? What is done stays; the records left wait for the next run.'),
        'assist_stop'        => lang('Stop'),
        'assist_stopped'     => lang('The job stops once the record in hand is done.'),
        'assist_gone'        => lang('This change is no longer on the card.'),
        'assist_undo_run'    => lang('Undo this run'),
        'assist_undo_ask'    => ws_js_template('Undo the {var:1} change{suffix:1} this run applied? A record changed since stays as it is.', 1) . ' ' . lang('A new note or calendar event it made is deleted for good.'),
        'assist_undone'      => lang('The change was undone.'),
        'assist_answered'    => lang('The answer went to the assistant.'),
    );
}
