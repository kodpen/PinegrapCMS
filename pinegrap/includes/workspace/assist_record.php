<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the job record of the "Complete with an assistant" flow box
 * (kind assist) in a flow's run view: a job's six figures, its outcome and
 * its log, a row a line. The log keeps each line's kind and values, never a
 * sentence: the sentences are made here when a run is read, in the
 * reader's language, with a record's title only where the reader may read
 * records of its kind ("A record" otherwise), as the work card does.
 *
 * The run's answer to the Flows screen (ws_flow_run_get) carries the
 * records of its assistant boxes (ws_assist_records_of_run()); the canvas
 * draws one under the box's result (assets/js/workspace_flow.js,
 * assistRecord()).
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
 * What a job made, by its kind in the log. Pure but for lang().
 *
 * @param string $thing
 * @return string
 */
function ws_assist_made_thing($thing)
{
    $things = array('design' => lang('Design'), 'page' => lang('Live page'), 'document' => lang('Document'), 'post' => lang('Draft post'), 'schedule' => lang('Scheduled action'), 'bulk' => lang('Records'), 'task' => lang('Task'));

    return $things[(string) $thing] ?? lang('Picture');
}

/**
 * The tile of a log line: its icon and tone. A refusal is rose, a question
 * violet, a proposal amber, an applied change teal. Pure.
 *
 * @param string $kind
 * @param array  $values
 * @return array icon, tone ('' for the quiet tone)
 */
function ws_assist_record_tile($kind, $values)
{
    $tiles = array(
        'started'     => array('bi-stars', 'violet'),
        'memory_read' => array('bi-bookmark', ''),
        'reads_left'  => array('bi-eye-slash', ''),
        'record_read' => array('bi-journal-text', ''),
        'looked'      => array('bi-search', ''),
        'made'        => array('bi-image', 'teal'),
        'would'       => array('bi-image', 'amber'),
        'skipped'     => array('bi-skip-forward', ''),
        'proposed'    => array('bi-pencil', 'amber'),
        'rule'        => array('bi-bookmark-check', ''),
        'edited'      => array('bi-pencil-square', 'amber'),
        'refused'     => array('bi-shield-x', 'rose'),
        'not_done'    => array('bi-shield-x', 'amber'),
        'cause'       => array('bi-hand-index', ''),
        'mend_looked' => array('bi-clock-history', ''),
        'question'    => array('bi-question-lg', 'violet'),
        'answered'    => array('bi-reply', ''),
        'waiting'     => array('bi-hourglass-split', ''),
        'waits_tick'  => array('bi-hourglass-split', ''),
        'queued'      => array('bi-hourglass', ''),
        'decided'     => array('bi-x-lg', ''),
        'approved'    => array('bi-check2', 'teal'),
        'declined'    => array('bi-x-lg', 'rose'),
        'not_applied' => array('bi-exclamation-circle', 'amber'),
        'outside_read' => array('bi-chat-left-quote', 'amber'),
        'undone'      => array('bi-arrow-counterclockwise', ''),
        'stopped'     => array('bi-stop-circle', ''),
        'failed'      => array('bi-exclamation-triangle', 'rose'),
        'ended'       => array('bi-flag', ''),
        'source_read' => array('bi-link-45deg', ''),
        'note'        => array('bi-journal-bookmark', ''),
        'handed'      => array('bi-person-check', 'violet'),
        'restore'     => array('bi-shield-check', ''),
        'wake_set'    => array('bi-alarm', ''),
        'box_left'    => array('bi-square', 'amber'),
        'shown_set'   => array('bi-calendar-check', ''),
        'not_translated' => array('bi-translate', 'amber'),
        'rule_offered' => array('bi-lightbulb', 'amber'),
        'rule_added'  => array('bi-bookmark-plus', 'teal'),
        'passed'      => array('bi-arrow-left-right', 'amber'),
        'second_asked' => array('bi-eye', ''),
        'second'      => array('bi-eye', ''),
    );
    $tile = $tiles[$kind] ?? array('bi-dot', '');

    if (isset($values['folded'])) {
        $tile = array('bi-arrows-collapse', '');
    } elseif (($kind === 'second') && empty($values['ok'])) {
        $tile = array('bi-eye-slash', 'rose');
    } elseif (ws_assist_record_is_search($kind, $values)) {
        $tile = array('bi-globe', '');
    } elseif (($kind === 'decided') && ((string) ($values['status'] ?? '') === 'applied') && empty($values['nothing'])) {
        $tile = array('bi-check2-all', 'teal');
    } elseif ($kind === 'visited') {
        $tile = array('bi-globe2', array('fine' => 'teal', 'back' => 'rose', 'left' => 'rose')[(string) ($values['state'] ?? '')] ?? 'amber');
    }

    return array('icon' => $tile[0], 'tone' => $tile[1]);
}

/**
 * The words of a box outcome, as its arrows name it. Pure but for lang().
 *
 * @param string $outcome
 * @return string
 */
function ws_assist_record_outcome_label($outcome)
{
    $labels = array(
        'changed'  => lang('Made changes'),
        'nothing'  => lang('Nothing to do'),
        'question' => lang('Has a question'),
        'partial'  => lang('Left unfinished'),
        'rejected' => lang('Rejected'),
        'failed'   => lang('Failed'),
    );

    return $labels[$outcome] ?? (string) $outcome;
}

/**
 * The sentence of one log line from its kind and values, with its details
 * apart (drawn in the meta tone). Pure but for lang().
 *
 * @param array $line    {t, kind, values, tokens, item}
 * @param array $context title (callable: type, id, item id => title as the
 *                       reader may see it), place (callable: item id =>
 *                       "[n/N] " or ''), assistant, list (bool), memory
 *                       (titles the reader may read), names (id => name),
 *                       change (callable: change id => array type, id),
 *                       errors (bool: the reader may see a failure's reason)
 * @return array text, detail
 */
function ws_assist_record_sentence($line, $context)
{
    $values = (array) ($line['values'] ?? array());
    $item = (int) ($line['item'] ?? 0);
    $title = function ($type, $id) use ($context, $item) {
        return (string) call_user_func($context['title'], (string) $type, (int) $id, $item);
    };
    $place = (string) call_user_func($context['place'], $item);
    $plural = function ($count) {
        return ((int) $count === 1) ? '' : 's';
    };
    $detail = array();

    switch ((string) ($line['kind'] ?? '')) {
        case 'started':
            $detail[] = (string) $context['assistant'];

            if ((string) ($values['mode'] ?? '') === 'list') {
                $taken = (int) ($values['taken'] ?? 0);
                $detail[] = lang(array('string' => '{var:1} of {var:2} record{suffix:2} in line', 'vars' => array($taken, $taken + (int) ($values['left_over'] ?? 0)), 'suffix' => array('', ((int) ($taken + (int) ($values['left_over'] ?? 0)) === 1) ? '' : 's')));

                if (!empty($values['again'])) {
                    $detail[] = lang('from the start of the list');
                }
            } else {
                $detail[] = lang('One job');
            }

            // The preset of the box's Permissions tab; a job begun before
            // the tab only proposed.
            $detail[] = isset($values['preset']) ? ws_assist_preset_label((string) $values['preset']) : lang('mode: Proposes');

            return array('text' => lang('Job started'), 'detail' => $detail);

        case 'reads_left':
            return array('text' => lang('Left out of what it reads'), 'detail' => array(((string) ($values['held'] ?? '') === 'guest')
                ? lang('every channel: what the job writes goes to more than one place and a guest reads one of them')
                : lang('the channel it reports to: not everybody who reads what the job writes may open it')));

        case 'memory_read':
            $count = count((array) ($values['ids'] ?? array()));
            $names = array_values((array) ($context['memory'] ?? array()));
            $left = (int) ($values['left'] ?? 0);

            if (($count > 0) || ($left <= 0)) {
                $detail[] = !empty($names) ? implode(', ', $names) . ((count($names) < $count) ? ' (+' . ($count - count($names)) . ')' : '')
                    : lang(array('string' => '{var:1} memory entr{suffix:1}', 'vars' => $count, 'suffix' => ($count === 1) ? 'y' : 'ies'));
            }

            if ($left > 0) {
                $detail[] = lang(array('string' => '{var:1} chosen record{suffix:1} left out: not everybody who reads what the job writes may open them, or the assistant is not let into their channel', 'vars' => $left, 'suffix' => ($left === 1) ? '' : 's'));
            }

            if (!empty($values['cut'])) {
                $detail[] = lang('the rest did not fit');
            }

            if (!empty($values['unlooked'])) {
                $detail[] = lang('not every record of the tag was looked at');
            }

            return array('text' => lang('Memory read'), 'detail' => $detail);

        case 'record_read':
            if (isset($values['folded'])) {
                $count = (int) $values['folded'];

                return array('text' => lang(array('string' => '{var:1} record{suffix:1} read or skipped, folded', 'vars' => $count, 'suffix' => $plural($count))), 'detail' => array());
            }

            return array('text' => $place . lang('Record read'), 'detail' => array($title($values['record_type'] ?? '', $values['record_id'] ?? 0)));

        // A report, an e-mail, a file... read by its own tool (assist_reading.php).
        case 'looked':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');

            return array('text' => lang('Looked up'), 'detail' => ws_assist_reading_detail($values, (string) (($context['names'] ?? array())[(int) ($values['by'] ?? 0)] ?? '')));

        // What the Site keeper published, opened as a visitor.
        case 'visited':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');

            return ws_keeper_look_record_sentence($values, $title($values['record_type'] ?? '', $values['record_id'] ?? 0));

        // A picture or a design (assist_making.php): its name stays with the
        // card, which asks the reader's right on the file.
        case 'made':
            $detail[] = ws_assist_made_thing((string) ($values['thing'] ?? ''));
            $detail[] = (string) ($values['id'] ?? '');

            return array('text' => $place . (empty($values['changed']) ? lang('Made') : lang('Made thing changed')), 'detail' => $detail);

        // What a trial held back (assist_trial.php); its row says the name.
        case 'would':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

            return array('text' => $place . ws_assist_trial_would_text($values, false), 'detail' => array());

        case 'skipped':
            return array('text' => $place . lang('Skipped'), 'detail' => array(lang('not changed since the last look')));

        case 'proposed':
            $detail[] = $title($values['record_type'] ?? '', $values['record_id'] ?? 0);
            $detail[] = isset($values['design']) ? lang('Page design') : lang(array('string' => 'change #{var:1}', 'vars' => (int) ($values['change'] ?? 0)));

            return array('text' => lang('Change proposed'), 'detail' => $detail);

        case 'rule':
            return array('text' => lang('Rule followed'), 'detail' => array($title($values['record_type'] ?? '', $values['record_id'] ?? 0), (string) ($values['rule'] ?? '')));

        // A person typed a proposed value again before deciding (assist_diff.php).
        case 'edited':
            $name = (string) (($context['names'] ?? array())[(int) ($values['by'] ?? 0)] ?? '');
            $detail[] = $title($values['record_type'] ?? '', $values['record_id'] ?? 0);
            $detail[] = lang(array('string' => 'change #{var:1}', 'vars' => (int) ($values['change'] ?? 0)));

            if ($name !== '') {
                $detail[] = $name;
            }

            return array('text' => lang('The proposal was edited'), 'detail' => $detail);

        case 'mend_looked':
            $results = array('helped' => lang('The mend helped'), 'not_helped' => empty($values['back']) ? lang('The mend did not help; the page was saved since and stays') : lang('The mend did not help; the page was put back'),
                'person' => lang('A person took the mend back'));

            return array('text' => $results[(string) ($values['result'] ?? '')] ?? lang('Too few page views to say whether the mend helped'), 'detail' => array((string) ($values['page'] ?? '')));

        // The duty "Mend the pages": what was seen at an element (page_mending.php).
        case 'cause':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_mending.php');
            $what = array('rage' => lang('Rage click'), 'dead' => lang('Dead click'), 'left' => lang('Form left'));
            $detail = array((string) ($values['label'] ?? ''), (string) ($values['page'] ?? ''), $what[(string) ($values['what'] ?? '')] ?? '',
                ws_mend_cause_labels()[(string) ($values['cause'] ?? '')] ?? '', (string) ($values['seen'] ?? ''));

            return array('text' => ((string) ($values['cause'] ?? '') === 'not_verified') ? lang('Not verified: no cause could be seen') : lang('A cause was seen'),
                'detail' => array_values(array_filter($detail, 'strlen')));

        // The Site keeper's job: what its permission does not name, by name.
        case 'not_done':
            if (in_array((string) ($values['why'] ?? ''), array('right', 'gone', 'template', 'page_words'), true)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

                return ws_keeper_held_said($values);
            }

            if ((string) ($values['why'] ?? '') === 'design') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');

                return array('text' => lang('Not done: the page was not changed'), 'detail' => array_values(array_filter(array((string) ($values['page'] ?? ''),
                    ws_keeper_mend_said((string) ($values['reason'] ?? '')), (string) ($values['more'] ?? '')), 'strlen')));
            }

            if ((string) ($values['why'] ?? '') === 'words') {
                return array('text' => lang('Not done: words from outside were read'), 'detail' => array());
            }

            if ((string) ($values['why'] ?? '') === 'undone') {
                return array('text' => lang('Not done: people undid this kind of change twice'), 'detail' => array());
            }

            if ((string) ($values['why'] ?? '') === 'site') {
                return array('text' => lang('Not done: the site\'s settings'), 'detail' => array());
            }

            if ((string) ($values['why'] ?? '') === 'dismissed') {
                return array('text' => lang('Not done: a person turned the same proposal down before'), 'detail' => array());
            }

            if ((string) ($values['why'] ?? '') === 'site_fields') {
                return array('text' => lang('Left out: these fields of an article are the site\'s to set'), 'detail' => array_map('strval', array_values((array) ($values['names'] ?? array()))));
            }

            if ((string) ($values['why'] ?? '') === 'waits') {
                return array('text' => lang('Not done: the same proposal waits for a person already'), 'detail' => array());
            }

            if ((string) ($values['why'] ?? '') === 'away') {
                return array('text' => lang('Not done: after a reading from outside nothing is taken away from visitors'),
                    'detail' => array_values(array_filter(array($title($values['record_type'] ?? '', $values['record_id'] ?? 0)), 'strlen')));
            }

            if ((string) ($values['why'] ?? '') === 'full') {
                return array('text' => lang('Not done: too many proposals of this duty wait for a person'), 'detail' => array());
            }

            if ((string) ($values['why'] ?? '') === 'service') {
                return array('text' => lang('Not done: the connected service is not ticked in the permission'), 'detail' => array_values(array_map('strval', (array) ($values['names'] ?? array()))));
            }

            if ((string) ($values['why'] ?? '') === 'approval') {
                return array('text' => lang('Not done: it waits for an approval'), 'detail' => array());
            }

            if ((string) ($values['why'] ?? '') === 'touch') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');

                return array('text' => lang('Not done: on the "Do not touch" list'), 'detail' => array_values(array_intersect_key(ws_keeper_touch_topics(), array_flip(array_map('strval', (array) ($values['names'] ?? array()))))));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');

            return array('text' => lang('Not done: outside the permission'), 'detail' => array_map('ws_keeper_named', array_map('strval', (array) ($values['names'] ?? array()))));

        case 'refused':
            $action = (string) ($values['action'] ?? '');

            // A second article on a subject (site_keeper_articles.php).
            if ((string) ($values['why'] ?? '') === 'twin') {
                return array('text' => lang('Refused: the site has an article on this subject'), 'detail' => array((string) ($values['what'] ?? '')));
            }

            // On a subject it wrote on before (site_keeper_twins.php).
            if ((string) ($values['why'] ?? '') === 'own_twin') {
                return array('text' => lang('Refused: it wrote on this subject before, and that one waits'), 'detail' => array_filter(array((string) ($values['what'] ?? '')), 'strlen'));
            }

            // On a subject a person turned down (site_keeper_dismissed.php).
            if ((string) ($values['why'] ?? '') === 'dismissed_twin') {
                return array('text' => lang('Refused: a person turned down its proposal on this subject'), 'detail' => array());
            }

            // A claim of the Site keeper that rests on nothing its run read.
            if (in_array((string) ($values['why'] ?? ''), array('unread', 'unsaid'), true)) {
                $about = array(
                    'record' => $title($values['record_type'] ?? '', $values['record_id'] ?? 0),
                    'link'   => (string) ($values['what'] ?? ''),
                    'embed'  => lang('a script, a form or an embedded page'),
                    'number' => lang('a figure that stands in nothing it read'),
                    'unlisted' => lang('a link to no content a visitor finds') . ': ' . (string) ($values['what'] ?? ''),
                    'language' => lang('a link to content in another language') . ': ' . (string) ($values['what'] ?? ''),
                    'amount' => lang('a figure that stands in nothing it read'),
                    'field'  => lang('a field it is not given') . ': ' . (string) ($values['what'] ?? ''),
                    'source' => lang('a text from the web without its source'),
                    'found'  => lang('an address from a search that is not said to be unchecked'),
                );

                return array('text' => ($values['why'] === 'unsaid') ? lang('Taken out of its report: not read in this run') : lang('Refused: not read in this run'), 'detail' => array_values(array_filter(array($about[(string) ($values['about'] ?? '')] ?? ''), 'strlen')));
            }

            // A new page the Site keeper may not make (ws_keeper_page_why()).
            if ((string) ($values['why'] ?? '') === 'keeper_page') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');

                return array('text' => lang('No new page was made'), 'detail' => array_values(array_filter(array(ws_keeper_page_said((string) ($values['about'] ?? ''))), 'strlen')));
            }

            // A making tool names no record (assist_making.php).
            if (in_array((string) ($values['tool'] ?? ''), array('made_folder', 'find_photos', 'draw_picture', 'draw_canvas', 'read_canvas', 'edit_canvas', 'make_live_page', 'edit_live_page', 'read_live_page'), true)) {
                return array('text' => lang('Outside its permission'), 'detail' => array(
                    ((string) $values['tool'] === 'made_folder')
                        ? (((string) ($values['why'] ?? '') === 'public') ? lang('wanted to save a file in a folder any visitor may open') : lang('wanted to save a file where the person the flow runs for may not'))
                        : ((strpos((string) $values['tool'], 'live_page') === false) ? lang('wanted to make a picture or a design')
                            : (((string) ($values['why'] ?? '') === 'guest') ? lang('wanted to put a live page where a guest reads') : lang('wanted to work on a live page'))),
                    lang('not done'),
                ));
            }

            // A reading that is no record is named by what it reads.
            if (isset($values['reading'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
                $record = ws_assist_reading_label((string) ($values['tool'] ?? ''), (string) $values['reading']);
            } else {
                $record = $title($values['record_type'] ?? '', $values['record_id'] ?? 0);
            }

            if ($action === 'other') {
                $detail[] = lang('wanted to work on a record other than the one in hand');
            } elseif ($action === 'read') {
                $detail[] = lang(array('string' => 'wanted to read {var:1}', 'vars' => $record));
            } else {
                $detail[] = lang(array('string' => 'wanted to change {var:1}', 'vars' => $record));
            }

            // The fields held, and the switch of the box that held them.
            if ((string) ($values['held'] ?? '') === 'tier3') {
                $kind = ws_change_types()[(string) ($values['record_type'] ?? '')] ?? array();
                $detail[] = implode(', ', array_map(function ($name) use ($kind) {
                    return (string) (ws_change_field($kind, (string) $name)[2] ?? $name);
                }, (array) ($values['fields'] ?? array())));
                $detail[] = lang(array('string' => '“{var:1}” is off', 'vars' => lang('Changes that cannot be undone')));
            }

            $detail[] = lang('not done');

            return array('text' => lang('Outside its permission'), 'detail' => $detail);

        case 'question':
            return array('text' => lang('Question asked'), 'detail' => array($title($values['record_type'] ?? '', $values['record_id'] ?? 0)));

        case 'answered':
            $name = (string) (($context['names'] ?? array())[(int) ($values['by'] ?? 0)] ?? '');
            $detail[] = $title($values['record_type'] ?? '', $values['record_id'] ?? 0);

            if ($name !== '') {
                $detail[] = $name;
            }

            // An erasure of personal data takes the question away with the
            // record's words (_pg_privacy_erase_apply_ws_assist_items()).
            return array('text' => !empty($values['erased']) ? lang('Question closed by a personal data erasure')
                : (!empty($values['leave']) ? lang('Question left') : lang('Question answered')), 'detail' => $detail);

        case 'queued':
            return array('text' => lang('Queued behind the job before it'), 'detail' => array());

        case 'waiting':
            $pending = (int) ($values['pending'] ?? 0);
            $detail[] = lang(array('string' => '{var:1} proposal{suffix:1}', 'vars' => $pending, 'suffix' => $plural($pending)));

            if ((int) ($values['until'] ?? 0) > 0) {
                $detail[] = lang(array('string' => 'decide by {var:1}', 'vars' => pg_short_time_text((int) $values['until'], (date('Y', (int) $values['until']) === date('Y')) ? 'day_and_time' : 'date_and_time')));
            }

            return array('text' => lang('Waiting for a decision'), 'detail' => $detail);

        case 'decided':
            if (isset($values['closed'])) {
                $count = (int) $values['closed'];

                return array('text' => lang('Closed unanswered'), 'detail' => array(lang(array('string' => '{var:1} proposal{suffix:1}', 'vars' => $count, 'suffix' => $plural($count)))));
            }

            if (isset($values['applied_on_close'])) {
                $count = (int) $values['applied_on_close'];

                return array('text' => lang('Applied when the decision time ended'), 'detail' => array(lang(array('string' => '{var:1} proposal{suffix:1}', 'vars' => $count, 'suffix' => $plural($count)))));
            }

            $change = (array) call_user_func($context['change'], (int) ($values['change'] ?? 0));
            $status = (string) ($values['status'] ?? '');
            // A page's design is no change of the record's list (assist_design.php).
            $change = isset($values['design']) ? array((string) $values['record_type'], (int) $values['record_id']) : $change;
            $detail[] = !empty($change) ? $title($change[0], $change[1]) : lang('A record');
            $detail[] = isset($values['design']) ? lang('Page design') : lang(array('string' => 'change #{var:1}', 'vars' => (int) ($values['change'] ?? 0)));
            $text = !empty($values['nothing']) ? lang('Nothing was changed.') : (($status === 'applied') ? lang('The change was applied') : (in_array($status, array('dismissed', 'rejected'), true) ? lang('The change was dismissed') : lang('Change not applied')));

            return array('text' => $text, 'detail' => $detail);

        case 'approved':
        case 'declined':
            $change = (array) call_user_func($context['change'], (int) ($values['change'] ?? 0));
            $name = (string) (($context['names'] ?? array())[(int) ($values['by'] ?? 0)] ?? '');
            $detail[] = !empty($change) ? $title($change[0], $change[1]) : lang('A record');
            $detail[] = lang(array('string' => 'change #{var:1}', 'vars' => (int) ($values['change'] ?? 0)));

            if ($name !== '') {
                $detail[] = $name;
            }

            return array('text' => ((string) $line['kind'] === 'approved') ? lang('The change was approved') : lang('The change was refused'), 'detail' => $detail);

        // A record of another hand a run of the Site keeper opened, by its number.
        case 'outside_read':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');

            return array('text' => lang('Opened words from outside the site'), 'detail' => array(ws_keeper_words_named(($values['record_type'] ?? '') . ':' . (int) ($values['record_id'] ?? 0))));

        case 'not_applied':
            $detail[] = $title($values['record_type'] ?? '', $values['record_id'] ?? 0);
            $detail[] = isset($values['design']) ? lang('Page design') : lang(array('string' => 'change #{var:1}', 'vars' => (int) ($values['change'] ?? 0)));

            if (trim((string) ($values['error'] ?? '')) !== '') {
                $detail[] = trim((string) $values['error']);
            }

            // A publication kept for a person (ws_assist_pn_held_why()), and what
            // the Site keeper's run was cut before (ws_keeper_job_stop()).
            $why = array('ceiling' => lang('the run stopped at its ceiling first'), 'share' => lang('the Site keeper\'s share of the day was used up first'),
                'paused' => lang('the Site keeper was paused first'), 'duty_held' => lang('a person paused this duty first'), 'model' => lang('the version of its assistant must not work unattended for now'), 'not_own' => lang('this job did not make the draft'), 'outside_words' => lang('it read words from outside, so a person publishes it'));

            if (isset($why[(string) ($values['why'] ?? '')])) {
                $detail[] = $why[(string) $values['why']];
            }

            // A draft whose publication was refused leaves no proposal.
            return array('text' => ((string) ($values['why'] ?? '') === 'draft') ? lang('Not published') : lang('Not applied at once, left as a proposal'), 'detail' => $detail);

        // The Status and the date a publication got (ws_publish_change()).
        case 'shown_set':
            $detail[] = $title($values['record_type'] ?? '', $values['record_id'] ?? 0);

            foreach ((array) ($values['set'] ?? array()) as $name => $set) {
                $detail[] = $name . ': ' . $set;
            }

            return array('text' => lang('Filled at the publication, so that the page shows it'), 'detail' => $detail);

        // An article whose contents no widget includes in the translation.
        case 'not_translated':
            $detail[] = $title($values['record_type'] ?? '', $values['record_id'] ?? 0);
            $detail[] = lang('Its contents are not in the translation. Turn on “Include the contents in translation” for each list and page that shows them.');

            return array('text' => lang('Stays in one language'), 'detail' => $detail);

        // A required statement of a person a submission was completed without.
        case 'box_left':
            $detail[] = $title($values['record_type'] ?? '', $values['record_id'] ?? 0);

            return array('text' => lang(array('string' => 'Left empty, as only a person ticks it for themselves: {var:1}', 'vars' => (string) ($values['box'] ?? ''))), 'detail' => $detail);

        case 'undone':
            $name = (string) (($context['names'] ?? array())[(int) ($values['by'] ?? 0)] ?? '');
            $detail[] = $title($values['record_type'] ?? '', $values['record_id'] ?? 0);
            $detail[] = lang(array('string' => 'change #{var:1}', 'vars' => (int) ($values['change'] ?? 0)));

            if ($name !== '') {
                $detail[] = $name;
            }

            return array('text' => lang('The change was undone'), 'detail' => $detail);

        case 'stopped':
            $name = (string) (($context['names'] ?? array())[(int) ($values['by'] ?? 0)] ?? '');
            $detail[] = rtrim(ws_assist_card_stop_reason(array($line), $name), '.');

            if ((int) ($values['left'] ?? 0) > 0) {
                $detail[] = lang(array('string' => '{var:1} left for the next run', 'vars' => (int) $values['left']));
            }

            return array('text' => lang('Stopped'), 'detail' => $detail);

        case 'failed':
            $error = !empty($context['errors']) ? trim((string) ($values['error'] ?? '')) : '';

            if ($item > 0) {
                $detail[] = $title('', 0);
            }

            if ($error !== '') {
                $detail[] = $error;
            }

            return array('text' => $place . lang('Failed'), 'detail' => $detail);

        case 'ended':
            $detail[] = empty($values['held']) ? ws_assist_record_outcome_label((string) ($values['outcome'] ?? '')) : lang('Nothing was changed');

            if (!empty($values['empty'])) {
                $detail[] = lang('nothing to look at');
            }

            return array('text' => lang('Job ended'), 'detail' => $detail);

        case 'source_read': return ws_assist_record_is_search('source_read', $values) ? ws_assist_record_searched($values) : ws_assist_record_source_read($values);

        // A large change of the Site keeper (site_keeper_restore.php).
        case 'restore':
            return array('text' => lang(array('string' => '{var:1} records changed: from here on only what "Undo this run" can put back', 'vars' => (int) ($values['records'] ?? 0))), 'detail' => array());

        // The Site keeper gave a matter to a person (site_keeper_hand_over.php).
        case 'handed':
            $task = ws_task_number((int) ($values['task'] ?? 0));

            return array('text' => !empty($values['again'])
                ? lang(array('string' => 'A note was added to task {var:1}', 'vars' => $task))
                : lang(array('string' => 'Handed over to a person as task {var:1}', 'vars' => $task)), 'detail' => array());

        case 'wake_set':
            return array('text' => empty($values['carries']) ? lang('Set a single wake') : lang('The site wakes the duty once more to go on where this run was cut'), 'detail' => array_values(array_filter(array(pg_short_time_text((int) ($values['at'] ?? 0)), ((string) ($values['note'] ?? '') !== '') ? '"' . (string) $values['note'] . '"' : ''))));

        // Its request goes on at the next tick (assist_carry.php).
        case 'waits_tick':
            return array('text' => lang('Waits for the next scheduled run'), 'detail' => array());

        case 'note':
        case 'rule_offered':
        case 'rule_added': return ws_assist_notes_record_sentence((string) $line['kind'], $values, $context);

        // A hand-over and the second pair of eyes (assist_second.php).
        case 'passed':
        case 'second_asked':
        case 'second': return ws_assist_second_record_sentence((string) $line['kind'], $line);

        // A record's checks of the instruction (assist_record_new.php).
        case 'checks': return ws_assist_checks_record_sentence($values);
    }

    return array('text' => (string) ($line['kind'] ?? ''), 'detail' => array());
}

/**
 * Is a log line a search of the web (ai_web_search.php)? It is kept with the
 * kind of a read from outside, and its source is "search": its name is the
 * words searched for, no source that was opened. Pure.
 *
 * @param string $kind
 * @param array  $values
 * @return bool
 */
function ws_assist_record_is_search($kind, $values)
{
    return ((string) $kind === 'source_read') && (($values['source'] ?? '') === 'search');
}

/**
 * The line of a search of the web, with the words searched for. The log does
 * not say why one was not made (a limit, no answer), so neither does the
 * line. Pure but for lang().
 *
 * @param array $values source, name, bytes, cut, refused
 * @return array text, detail
 */
function ws_assist_record_searched($values)
{
    return array('text' => empty($values['refused']) ? lang('Searched the web') : lang('The web was not searched'), 'detail' => array((string) ($values['name'] ?? '')));
}

/**
 * The line of a read from outside (assist_outside.php): "Source read" with
 * the address or the server and tool, its size and that it was handed over
 * as untrusted data. A read the job's permission did not allow (off the
 * list, a redirect off it, a private address, a port of its own) is
 * "Outside its permission"; any other failed read (an error answer, no
 * answer, not text, a service that answers later, an unknown reason) is
 * "Source not read" with its reason. With "fell" it says how many entries
 * waited there and were never read. Pure but for lang().
 *
 * @param array $values source, name, bytes, cut, refused, fell, more
 * @return array text, detail
 */
function ws_assist_record_source_read($values)
{
    $name = (string) ($values['name'] ?? '');

    $refused = (string) ($values['refused'] ?? '');

    if (in_array($refused, array('not_listed', 'redirect_out', 'private', 'port'), true)) {
        return array('text' => lang('Outside its permission'), 'detail' => array(lang(array('string' => 'wanted to read {var:1}', 'vars' => $name)), lang('not done')));
    }

    if ($refused !== '') {
        $reasons = array(
            'status'       => lang('answered with an error'),
            'failed'       => lang('could not be reached'),
            'type'         => lang('not text'),
            'redirect_bad' => lang('redirects too many times or to nowhere'),
            'later'        => lang('the service answers later'),
        );
        $detail = array($name);

        if (isset($reasons[$refused])) {
            $detail[] = $reasons[$refused];
        }

        return array('text' => lang('Source not read'), 'detail' => $detail);
    }

    $fell = (int) ($values['fell'] ?? 0);

    if ($fell > 0) {
        return array('text' => lang('News left unread'), 'detail' => array($name, ws_assist_record_unread_words($fell, !empty($values['more']))));
    }

    $bytes = (int) ($values['bytes'] ?? 0);
    $size = function_exists('pg_format_number') ? pg_format_number($bytes / 1024, 1) : number_format($bytes / 1024, 1);
    $detail = array($name, lang(array('string' => '{var:1} KB', 'vars' => $size)));

    if (!empty($values['cut'])) {
        $detail[] = lang('the rest did not fit');
    }

    $detail[] = lang('untrusted data');

    return array('text' => lang('Source read'), 'detail' => $detail);
}

/**
 * How many entries of a feed were never read. Pure but for lang().
 *
 * @param int  $fell
 * @param bool $more still more of them may stand there than were counted
 * @return string
 */
function ws_assist_record_unread_words($fell, $more)
{
    return $more ? lang(array('string' => 'More than {var:1} waiting articles left the source or were too many', 'vars' => (int) $fell))
        : lang(array('string' => '{var:1} waiting article{suffix:1} left the source or were too many', 'vars' => (int) $fell, 'suffix' => ((int) $fell === 1) ? '' : 's'));
}

/**
 * Puts each item's tokens on its first record_read line (a one-record job's
 * item with no such line: on its first line), where the line has none yet:
 * what reading and working on the record cost. A folded line keeps the sum
 * it was given when it folded. Pure.
 *
 * @param array[] $lines  ws_assist_log_lines()
 * @param array   $tokens item id => tokens
 * @return array[]
 */
function ws_assist_record_item_tokens($lines, $tokens)
{
    $first = array();
    // Once lines are folded an item's record_read line may be in the sum of
    // the folded line already: no other line of it stands in for it then.
    $folded = false;

    foreach ($lines as $line) {
        $folded = $folded || isset($line['values']['folded']);
    }

    foreach ($lines as $index => $line) {
        $item = (int) ($line['item'] ?? 0);

        if (($item > 0) && ((int) ($tokens[$item] ?? 0) > 0) && (!isset($first[$item]) || (((string) $line['kind'] === 'record_read') && ((string) $lines[$first[$item]]['kind'] !== 'record_read')))) {
            $first[$item] = $index;
        }
    }

    foreach ($first as $item => $index) {
        if (((int) ($lines[$index]['tokens'] ?? 0) === 0) && (!$folded || ((string) $lines[$index]['kind'] === 'record_read'))) {
            $lines[$index]['tokens'] = (int) $tokens[$item];
        }
    }

    return $lines;
}

/**
 * The advisor's tokens a job's requests used: request id => tokens, from its
 * config. They are in no token count of the job. Pure.
 *
 * @param array|string|null $config ws_assist_jobs.config, decoded or as kept
 * @return int[]
 */
function ws_assist_advisor_tokens($config)
{
    $config = is_array($config) ? $config : json_decode((string) $config, true);
    $kept = is_array($config) ? ($config['advisor_tokens'] ?? null) : null;

    return array_filter(array_map('intval', array_filter(is_array($kept) ? $kept : array(), 'is_numeric')), function ($tokens) {
        return $tokens > 0;
    });
}

/**
 * A job's config with a call's advisor tokens added to its request. Pure.
 *
 * @param array $config
 * @param int   $request_id
 * @param int   $tokens
 * @return array
 */
function ws_assist_advisor_added($config, $request_id, $tokens)
{
    $kept = ws_assist_advisor_tokens($config);
    $kept[(int) $request_id] = (int) min(WS_AI_TOKENS_MAX, ($kept[(int) $request_id] ?? 0) + (int) $tokens);
    $config['advisor_tokens'] = $kept;

    return $config;
}

/**
 * Adds a call's advisor tokens to its request on the request's job; a request
 * outside a job keeps none.
 *
 * @param int $request_id
 * @param int $tokens above 0
 */
function ws_assist_advisor_add($request_id, $tokens)
{
    $job_id = ws_assist_ready() ? (int) db_value("SELECT assist_job_id FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'") : 0;

    if ($job_id > 0) {
        ws_assist_config_change($job_id, function ($config) use ($request_id, $tokens) {
            return ws_assist_advisor_added($config, $request_id, $tokens);
        });
    }
}

/**
 * A log with an item's advisor tokens on the line that shows its tokens
 * (ws_assist_record_item_tokens()): its first record_read line, else its
 * first line while nothing is folded. They replace what the line had, as the
 * item's tokens are its latest request's. Pure.
 *
 * @param array[] $lines  ws_assist_log_lines()
 * @param int     $item
 * @param int     $tokens 0 takes them off
 * @return array[]
 */
function ws_assist_advisor_on_line($lines, $item, $tokens)
{
    $at = null;
    $folded = false;

    foreach ($lines as $index => $line) {
        $folded = $folded || isset($line['values']['folded']);

        if (((int) ($line['item'] ?? 0) === (int) $item) && (($at === null) || (((string) $line['kind'] === 'record_read') && ((string) $lines[$at]['kind'] !== 'record_read')))) {
            $at = $index;
        }
    }

    if (($at === null) || ($folded && ((string) $lines[$at]['kind'] !== 'record_read'))) {
        return $lines;
    }

    unset($lines[$at]['advisor']);

    if ((int) $tokens > 0) {
        $lines[$at]['advisor'] = (int) $tokens;
    }

    return $lines;
}

/**
 * Puts a request's advisor tokens on its item's line in the job's log:
 * written only over the text it was read from, else read again, so a line
 * added meanwhile stays.
 *
 * @param int $job_id
 * @param int $item
 * @param int $tokens
 */
function ws_assist_advisor_put($job_id, $item, $tokens)
{
    for ($try = 0; $try < 8; $try++) {
        $had = (string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'");
        $lines = ws_assist_log_lines($had);
        $put = ws_assist_advisor_on_line($lines, $item, $tokens);

        if ($put === $lines) {
            return;
        }

        db_q("UPDATE ws_assist_jobs SET log = ? WHERE id = ? AND BINARY log = ?", array(implode('', array_map('ws_assist_log_line', $put)), (int) $job_id, $had));

        if ((int) mysqli_affected_rows(db::$con) === 1) {
            return;
        }

        usleep(20000 * ($try + 1));
    }
}

/**
 * A line as its reader is told it: the assistant's words of a record they do
 * not open (the rule it followed, why a change was not applied, a check
 * missed, the second pair of eyes' reason) are left out, and so are its notes
 * on the job as a whole unless the reader opens every record of it. Pure.
 *
 * @param array $line    ws_assist_log_lines()
 * @param array $items   item id => record_type, record_id
 * @param array $context change (callable: change id => array type, id), told
 * @param array $reader  sees, closed
 * @return array
 */
function ws_assist_record_line_told($line, $items, $context, $reader)
{
    $words = array('rule' => 'rule', 'not_applied' => 'error', 'failed' => 'error', 'checks' => 'missed', 'second' => 'reason', 'note' => 'note', 'wake_set' => 'note', 'rule_offered' => 'rule');
    $kind = (string) ($line['kind'] ?? '');

    if (!isset($words[$kind], $line['values'][$words[$kind]])) {
        return $line;
    }

    $values = (array) $line['values'];

    if (in_array($kind, array('note', 'wake_set', 'rule_offered'), true)) {
        $open = !empty($context['told']);
    } else {
        $item = $items[(int) ($line['item'] ?? 0)] ?? null;
        $record = ($kind === 'second') ? (array) call_user_func($context['change'], (int) ($values['change'] ?? 0)) : array();

        if (isset($values['record_type'])) {
            $record = array((string) $values['record_type'], (int) ($values['record_id'] ?? 0));
        } elseif (empty($record) && $item) {
            $record = array((string) $item['record_type'], (int) $item['record_id']);
        }

        $open = empty($record) || ws_assist_record_open($reader, $record[0], $record[1]);
    }

    if (!$open) {
        $line['values'][$words[$kind]] = '';
    }

    return $line;
}

/**
 * The log as rows: each line's time, kind, tile, sentence, details and
 * tokens; skipped records in a row read as one row ("[2–5/20] Skipped").
 * Pure but for lang().
 *
 * @param array[] $lines   ws_assist_log_lines()
 * @param array   $items   item id => position, record_type, record_id, title, tokens
 * @param int     $total   the job's items
 * @param array   $context ws_assist_record_sentence() context but title and place
 * @param array   $reader  sees (record type => bool), closed (record type => ids),
 *                         numbered (a closed record is told by kind and number)
 * @return array[] time, t, kind, icon, tone, text, detail, tokens, tokens_text,
 *                 advisor, advisor_text
 */
function ws_assist_record_rows($lines, $items, $total, $context, $reader)
{
    $list = !empty($context['list']);
    $context['title'] = function ($type, $id, $item) use ($items, $reader) {
        $row = $items[$item] ?? null;

        if (is_array($row) && ((($type === '') && ($id === 0)) || (((string) $row['record_type'] === $type) && ((int) $row['record_id'] === $id)))) {
            $type = (string) $row['record_type'];
            $id = (int) $row['record_id'];
            $title = (string) $row['title'];
        } else {
            $title = '';

            foreach ($items as $one) {
                if (((string) $one['record_type'] === $type) && ((int) $one['record_id'] === $id)) {
                    $title = (string) $one['title'];
                }
            }
        }

        if (!ws_assist_record_open($reader, $type, $id)) {
            if (!empty($reader['numbered']) && ($id > 0)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');
            }

            return (!empty($reader['numbered']) && ($id > 0)) ? ws_assist_record_numbered($type, $id) : lang('A record');
        }

        // A record the job never took (a refused one) is named by its kind.
        $types = function_exists('ws_change_types') ? ws_change_types() : array();

        if (($title === '') && isset($types[$type]) && !ws_change_decision_numbered($type)) {
            return (string) $types[$type]['label'];
        }

        return ($title !== '') ? $title : (isset($types[$type]) ? (string) $types[$type]['label'] . ' ' : '') . '#' . $id;
    };
    $context['place'] = function ($item) use ($items, $total, $list) {
        return ($list && isset($items[$item])) ? '[' . (int) $items[$item]['position'] . '/' . (int) $total . '] ' : '';
    };

    $lines = ws_assist_record_item_tokens(array_values((array) $lines), array_map(function ($item) {
        return (int) ($item['tokens'] ?? 0);
    }, $items));
    $rows = array();
    $run = null;

    foreach ($lines as $line) {
        $kind = (string) ($line['kind'] ?? '');
        $item = (int) ($line['item'] ?? 0);

        // Skipped records one after another read as one row with their range.
        if (($kind === 'skipped') && $list && isset($items[$item]) && ($run !== null) && ((int) $items[$item]['position'] === $run['last'] + 1)) {
            $run['last']++;
            $index = count($rows) - 1;
            $rows[$index]['text'] = '[' . $run['first'] . '–' . $run['last'] . '/' . (int) $total . '] ' . lang('Skipped');
            $rows[$index]['tokens'] += (int) ($line['tokens'] ?? 0);
            $rows[$index]['advisor'] += (int) ($line['advisor'] ?? 0);
            continue;
        }

        $run = (($kind === 'skipped') && $list && isset($items[$item])) ? array('first' => (int) $items[$item]['position'], 'last' => (int) $items[$item]['position']) : null;
        $sentence = ws_assist_record_sentence(ws_assist_record_line_told($line, $items, $context, $reader), $context);
        $values = (array) ($line['values'] ?? array());
        $tile = ws_assist_record_tile($kind, $values);

        $rows[] = array(
            'time'   => date((pg_time_format_code() === 'H:i') ? 'H:i:s' : 'g:i:s A', (int) ($line['t'] ?? 0)),
            't'      => (int) ($line['t'] ?? 0),
            'kind'   => isset($values['folded']) ? 'folded' : (ws_assist_record_is_search($kind, $values) ? 'web_searched' : $kind),
            'icon'   => $tile['icon'],
            'tone'   => $tile['tone'],
            'text'   => (string) $sentence['text'],
            'detail' => implode(' · ', array_filter(array_map('strval', $sentence['detail']), 'strlen')),
            'tokens' => (int) ($line['tokens'] ?? 0),
            'tokens_text' => '',
            'advisor' => (int) ($line['advisor'] ?? 0),
            'advisor_text' => '',
        );
    }

    foreach ($rows as $index => $row) {
        $rows[$index]['tokens_text'] = ws_assist_card_number($row['tokens']);
        $rows[$index]['advisor_text'] = ws_assist_card_number($row['advisor']);
    }

    return $rows;
}

/**
 * A duration as the figure shows it: m:ss, or h:mm:ss from an hour. Pure.
 *
 * @param int $seconds
 * @return string
 */
function ws_assist_record_duration($seconds)
{
    $seconds = max(0, (int) $seconds);

    return ($seconds >= 3600)
        ? sprintf('%d:%02d:%02d', (int) floor($seconds / 3600), (int) floor(($seconds % 3600) / 60), $seconds % 60)
        : sprintf('%d:%02d', (int) floor($seconds / 60), $seconds % 60);
}

/**
 * Everything the run view draws for one job and one reader: the six
 * figures, the state pill, the log's rows and the work card's address. A
 * job whose log has no started line never started: its reason stands in
 * place of the log. Pure but for lang().
 *
 * @param array   $job     ws_assist_jobs
 * @param array[] $items   ws_assist_items of the job
 * @param array[] $changes ws_ai_changes of the job (id, record_type, record_id, status)
 * @param array   $reader  sees (type => bool), closed (type => ids not theirs
 *                         to open), assistant (name), memory
 *                         (titles), names (id => name), errors (bool),
 *                         card_url, tokens (the job's live sum, null: the
 *                         job's own)
 * @param int     $now
 * @return array
 */
function ws_assist_record_data($job, $items, $changes, $reader, $now)
{
    $items = array_values((array) $items);
    $counts = ws_assist_counts($items, $changes);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
    $lines = array_values(ws_keeper_lines_read_after_all(ws_assist_log_lines((string) ($job['log'] ?? ''))));
    $state = ws_assist_card_state($job, count($items));
    $by_id = array();
    $by_change = array();

    foreach ($items as $item) {
        $by_id[(int) $item['id']] = $item;
    }

    foreach ((array) $changes as $change) {
        $by_change[(int) $change['id']] = array((string) $change['record_type'], (int) $change['record_id']);
    }

    $tokens = isset($reader['tokens']) ? (int) $reader['tokens'] : (int) ($job['tokens_in'] ?? 0) + (int) ($job['tokens_out'] ?? 0);
    // Beside the tokens, never in them.
    $advisor = (int) array_sum(ws_assist_advisor_tokens($job['config'] ?? ''));
    $started = (int) ($job['started_at'] ?? 0);
    // An open job counts up to its last step, so a run read again while
    // nothing moved reads the same record (the run view polls more slowly).
    $ended = ((int) ($job['finished_at'] ?? 0) > 0) ? (int) $job['finished_at'] : max($started, (int) ($job['updated_at'] ?? $now));
    $number = 'ws_assist_card_number';
    $held = ws_assist_nothing_held($job);

    foreach ($held ? array_keys(array_column($lines, 'kind'), 'ended', true) : array() as $at) {
        $lines[$at]['values'] = array('held' => 1) + (array) ($lines[$at]['values'] ?? array());
    }

    $record = array(
        'job_id'   => (int) $job['id'],
        'state'    => $state,
        'outcome'  => (string) ($job['outcome'] ?? ''),
        'pill'     => ws_assist_job_pill($job, $state, $counts, (int) ($job['proposed'] ?? 1) === 0),
        'title'    => (string) ($reader['assistant'] ?? ''),
        'figures'  => array(
            array('key' => 'looked', 'label' => lang('looked at'), 'value' => $number((int) $counts['looked'] + (int) $counts['skipped'])),
            array('key' => 'skipped', 'label' => lang('skipped'), 'value' => $number((int) $counts['skipped'])),
            array('key' => 'applied', 'label' => lang('applied'), 'value' => $number((int) $counts['applied'])),
            array('key' => 'rejected', 'label' => lang('rejected'), 'value' => $number((int) $counts['rejected'])),
            array('key' => 'tokens', 'label' => lang('tokens'), 'value' => $number($tokens)),
            array('key' => 'duration', 'label' => lang('duration'), 'value' => ($started > 0) ? ws_assist_record_duration($ended - $started) : '—'),
        ),
        'advisor'  => $advisor,
        'advisor_text' => $number($advisor),
        'lines'    => array(),
        'empty'    => '',
        'card_url' => (string) ($reader['card_url'] ?? ''),
        // Undo this run: how many of its changes the reader may still undo.
        'undo_run' => (int) ($reader['undo_run'] ?? 0),
    );

    if (!in_array('started', array_column($lines, 'kind'), true)) {
        $record['empty'] = ((string) ($job['error'] ?? '') !== '') && !empty($reader['errors']) ? (string) $job['error']
            : (in_array($state, array('working', 'waiting'), true) ? lang('The job has not started yet.') : lang('The job never started.'));

        return $record;
    }

    $context = array(
        'assistant' => (string) ($reader['assistant'] ?? ''),
        'list'      => ((string) ($job['mode'] ?? '') === 'list'),
        'memory'    => (array) ($reader['memory'] ?? array()),
        'names'     => (array) ($reader['names'] ?? array()),
        'errors'    => !empty($reader['errors']),
        'told'      => !empty($reader['told']) && ws_assist_records_open($reader, array_merge($items, (array) $changes)),
        'change'    => function ($id) use ($by_change) {
            return $by_change[$id] ?? array();
        },
    );
    $record['lines'] = ws_assist_record_rows($lines, $by_id, count($items), $context, $reader);

    return $record;
}

/**
 * The record of a box that started no job (another job of the box still
 * open, an assistant not allowed in its channel, the tables missing): its
 * step's result says why. Pure but for lang().
 *
 * @param array $step   ws_flow_run_steps (status, result)
 * @param bool  $reason the reader may see the step's reason
 * @return array|null null for a box not reached or still to start
 */
function ws_assist_record_none($step, $reason)
{
    if (!in_array((string) $step['status'], array('done', 'failed', 'skipped'), true)) {
        return null;
    }

    $text = $reason ? trim((string) ws_flow_result_text((string) $step['result'])) : '';

    return array(
        'job_id'   => 0,
        'state'    => 'none',
        'outcome'  => (string) ($step['outcome'] ?? ''),
        'pill'     => null,
        'title'    => '',
        'figures'  => array(),
        'lines'    => array(),
        'empty'    => ($text !== '') ? $text : lang('This run started no job.'),
        'card_url' => '',
    );
}

/**
 * The job records of a run's assistant boxes for a reader who may see the
 * run (ws_flow_run_for()): one for each pass of each such box, by its box
 * and pass. Records the reader may not open are named "A record"; a failure's
 * reason and a memory entry's title only where the reader may see them.
 *
 * @param array $viewer
 * @param array $run   ws_flow_run_for(), with access
 * @param array $graph the run's graph
 * @return array[] node_id, pass, record
 */
function ws_assist_records_of_run($viewer, $run, $graph)
{
    $nodes = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if ((string) ($node['kind'] ?? '') === 'assist') {
            $nodes[(string) $node['id']] = true;
        }
    }

    if (empty($nodes) || !function_exists('ws_assist_ready') || !ws_assist_ready()) {
        return array();
    }

    $edit = ((string) ($run['access'] ?? '') === 'edit');
    $steps = array();
    $all = ws_flow_run_steps((int) $run['id']);

    foreach ($all as $step) {
        if (isset($nodes[(string) $step['node_id']])) {
            $steps[(int) $step['id']] = $step;
        }
    }

    if (empty($steps)) {
        return array();
    }

    // A box tried again has a job for each try, oldest first.
    $jobs = array();
    $ids = array();

    foreach ((array) db_items("SELECT * FROM ws_assist_jobs WHERE run_id = '" . (int) $run['id'] . "' ORDER BY id") as $job) {
        $jobs[(int) $job['step_id']][] = $job;
        $ids[] = (int) $job['id'];
    }

    // A box that started no job says why in the run's own words.
    if ($edit && array_diff_key($steps, $jobs)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');

        foreach (ws_flow_steps_as_read($viewer, $all, $graph, ws_change_reader_scopes(), $run) as $step) {
            $steps = isset($steps[(int) $step['id']]) ? array((int) $step['id'] => $step) + $steps : $steps;
        }

        ksort($steps);
    }

    $items = array();
    $changes = array();
    $tokens = array();

    if (!empty($ids)) {
        // Named as the reader may read them now, those of every pass together.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');

        foreach (ws_assist_api_items_as_read($viewer, (array) db_items("SELECT * FROM ws_assist_items WHERE job_id IN (" . implode(',', $ids) . ") ORDER BY job_id, position, id")) as $item) {
            $items[(int) $item['job_id']][] = $item;
        }

        foreach (ws_assist_changes_weighed((array) db_items("SELECT id, assist_job_id, record_type, record_id, status FROM ws_ai_changes WHERE assist_job_id IN (" . implode(',', $ids) . ") ORDER BY id")) as $change) {
            $changes[(int) $change['assist_job_id']][] = $change;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

        foreach (ws_assist_design_rows($ids) as $change) {
            $changes[$change['assist_job_id']][] = $change;
        }

        // An open job's tokens are its requests' as they stand.
        if (function_exists('ws_ai_tokens_ready') && ws_ai_tokens_ready()) {
            foreach ((array) db_items("SELECT assist_job_id, SUM(tokens_in + tokens_out) AS tokens FROM ws_ai_requests WHERE assist_job_id IN (" . implode(',', $ids) . ") GROUP BY assist_job_id") as $row) {
                $tokens[(int) $row['assist_job_id']] = (int) $row['tokens'];
            }
        }
    }

    $sees = ws_assist_record_kinds($viewer);
    // The records of every pass are asked together, one query a kind.
    $worked = array_merge(array(), ...array_values($items), ...array_values($changes));
    $closed = array();
    $now = time();
    $out = array();

    foreach ($steps as $step_id => $step) {
        if (empty($jobs[$step_id])) {
            $record = ws_assist_record_none($step, $edit);

            if ($record) {
                $out[] = array('node_id' => (string) $step['node_id'], 'pass' => (int) ($step['pass'] ?? 0), 'record' => $record);
            }

            continue;
        }

        foreach ($jobs[$step_id] as $index => $job) {
            $reader = ws_assist_record_reader($viewer, $job, $edit);
            $reader['sees'] = $sees;
            // Alike for every job that runs for the reader, and for every other;
            // a drafted flow closes its own job alone.
            $mine = (int) ((int) $job['actor_id'] === (int) $viewer['id'])
                . (in_array('flow', array_column($changes[(int) $job['id']] ?? array(), 'record_type'), true) ? ':' . (int) $job['id'] : '');
            $closed[$mine] = $closed[$mine] ?? ws_assist_card_closed($viewer, $job, $worked);
            $reader['closed'] = $closed[$mine];

            $reader['tokens'] = in_array((string) $job['status'], array('queued', 'running', 'waiting'), true) && isset($tokens[(int) $job['id']])
                ? $tokens[(int) $job['id']] : null;

            $out[] = array(
                'node_id' => (string) $step['node_id'],
                'pass'    => (int) ($step['pass'] ?? 0),
                // Which job of the box this is, 0 for its only one.
                'job'     => (count($jobs[$step_id]) > 1) ? $index + 1 : 0,
                'record'  => ws_assist_record_data($job, $items[(int) $job['id']] ?? array(), $changes[(int) $job['id']] ?? array(), $reader, $now),
            );
        }
    }

    return $out;
}

/**
 * The kinds of records a reader holds the right of: the kinds a change is
 * made on, those a job only reads (an invoice, a booking, a plan item) and a
 * page's design, which is its page's. A kind missing here is closed to
 * everybody. A drafted flow has no right of its own: who may see it is asked
 * of each draft (ws_assist_drafts_closed()).
 *
 * @param array $viewer
 * @return array record type => bool
 */
function ws_assist_record_kinds($viewer)
{
    $sees = array('plan' => true, 'flow' => true);

    foreach ((function_exists('ws_change_types') ? ws_change_types() : array()) + ws_record_kinds() as $type => $info) {
        $sees[$type] = ws_change_right_held($viewer, $info['right']);
    }

    return $sees + array('page_design' => !empty($sees['page']));
}

/**
 * What a reader of the run is told about a job beyond its rows: the
 * assistant's name, the titles of the memory entries it read that the
 * reader may read, the names of who stopped it, and the work card's
 * address where the reader reads its channel.
 *
 * @param array $viewer
 * @param array $job
 * @param bool  $edit the reader edits the flow: a failure's reason is theirs to see
 * @return array assistant, memory, names, errors, card_url, undo_run
 */
function ws_assist_record_reader($viewer, $job, $edit)
{
    $assistant = (string) $job['assistant'];
    $name = 'Pinegrap AI';

    if ($assistant === 'claude') {
        $name = 'Claude';
    } elseif (function_exists('ws_assist_agents_kind') && (ws_assist_agents_kind($assistant) !== '')) {
        // An app agent's @handle, an MCP agent's server (assist_agents.php).
        $name = ws_assist_agents_name($assistant);
    } elseif (strpos($assistant, 'model:') === 0) {
        $model = ws_model_agent_row(ws_model_agent_id_of($assistant));
        $name = $model ? (string) $model['name'] : lang('A model assistant');
    }

    $memory = array();
    $names = array();

    foreach (ws_assist_log_lines((string) $job['log']) as $line) {
        if (((string) $line['kind'] === 'memory_read') && function_exists('ws_memory_row')) {
            foreach ((array) ($line['values']['ids'] ?? array()) as $id) {
                $row = ws_memory_row((int) $id);

                if ($row && (ws_memory_kind($row) !== 'person') && ws_memory_can_read($viewer, $row)) {
                    $memory[(int) $id] = ws_assist_notes_read_title($row);
                }
            }
        }

        if (in_array((string) $line['kind'], array('stopped', 'undone', 'approved', 'declined', 'edited', 'answered', 'rule_added', 'looked'), true) && ((int) ($line['values']['by'] ?? 0) > 0)) {
            $names[(int) $line['values']['by']] = ws_person_name((int) $line['values']['by']);
        }
    }

    $channel = ((int) $job['message_id'] > 0) && ws_enabled() ? ws_channel((int) $job['channel_id']) : null;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');

    return array(
        'assistant' => $name,
        // Whether the job's own words are told (assist_told.php).
        'told'      => ws_assist_told($viewer, $job),
        'memory'    => array_values($memory),
        'names'     => $names,
        'errors'    => (bool) $edit,
        'card_url'  => ($channel && ws_can_read_channel($viewer, $channel))
            ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?channel=' . (int) $channel['id'] . '&message=' . (int) $job['message_id'] : '',
        'undo_run'  => ws_assist_undo_run_offered($viewer, $job),
    );
}

/**
 * A job's request has ended: its tokens go onto the record it worked on (a
 * list's item; a one-record job's only item) and the job's sum of all its
 * requests is written again, so the run record shows them while the job
 * still works. The advisor's tokens of the request go onto the item's line in
 * the log, beside them.
 *
 * @param array $row ws_ai_requests, with assist_job_id
 */
function ws_assist_request_tokens($row)
{
    if (((int) ($row['assist_job_id'] ?? 0) <= 0) || !function_exists('ws_ai_tokens_ready') || !ws_ai_tokens_ready()) {
        return;
    }

    $job_id = (int) $row['assist_job_id'];
    $spent = (int) db_value("SELECT tokens_in + tokens_out FROM ws_ai_requests WHERE id = '" . (int) $row['id'] . "'");
    $item = (int) db_value("SELECT id FROM ws_assist_items WHERE job_id = '" . $job_id . "' AND request_id = '" . (int) $row['id'] . "' LIMIT 1");

    if ($item <= 0) {
        $only = (array) db_values("SELECT id FROM ws_assist_items WHERE job_id = '" . $job_id . "' LIMIT 2");
        $item = (count($only) === 1) ? (int) $only[0] : 0;
    }

    if (($item > 0) && ($spent > 0)) {
        db("UPDATE ws_assist_items SET tokens = '" . $spent . "' WHERE id = '" . $item . "'");
    }

    $advisor = ($item > 0) ? ws_assist_advisor_tokens((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . $job_id . "'")) : array();

    if ($advisor) {
        ws_assist_advisor_put($job_id, $item, $advisor[(int) $row['id']] ?? 0);
    }

    db("UPDATE ws_assist_jobs SET " . ws_assist_job_tokens_set($job_id) . " WHERE id = '" . $job_id . "'");
}

/**
 * What a line cost: its tokens and, under them, the advisor's; '' where it
 * cost neither. Pure but for lang().
 *
 * @param array $line ws_assist_record_rows()
 * @return string
 */
function ws_assist_record_cost_html($line)
{
    $said = array();

    if ((int) $line['tokens'] > 0) {
        $said[] = lang(array('string' => '{var:1} tokens', 'vars' => $line['tokens_text']));
    }

    if ((int) $line['advisor'] > 0) {
        $said[] = lang(array('string' => 'Advisor: {var:1} tokens', 'vars' => $line['advisor_text']));
    }

    return $said ? '<span class="pg-text-meta pg-tabular wsf-assist-line-tokens" title="' . h(implode(' · ', $said)) . '">' . (((int) $line['tokens'] > 0) ? h($line['tokens_text']) : '')
        . (((int) $line['advisor'] > 0) ? '<span class="wsf-assist-line-advisor">' . h(lang(array('string' => 'Advisor: {var:1}', 'vars' => $line['advisor_text']))) . '</span>' : '') . '</span>' : '';
}

/**
 * The record's markup, as the run view's assistRecord() (workspace_flow.js)
 * draws it, for the Design examples screen: the same classes and order,
 * every word escaped. Pure but for lang().
 *
 * @param array  $record ws_assist_record_data()
 * @param string $kicker the head's line ("Job record · <time> · version N")
 * @return string
 */
function ws_assist_record_html($record, $kicker)
{
    $html = '<section class="pg-card-inner wsf-assist-record" aria-label="' . h(lang('Job record')) . '"><div class="wsf-assist-record-head">'
        . '<span class="pg-icon-tile pg-tone-violet" aria-hidden="true"><i class="bi bi-clock-history"></i></span>'
        . '<div class="wsf-assist-record-words"><span class="wsf-assist-record-kicker">' . h($kicker) . '</span>'
        . '<strong class="wsf-assist-record-title">' . h(($record['title'] !== '') ? $record['title'] : lang('Job record')) . '</strong></div>'
        . (is_array($record['pill']) ? '<span class="pg-pill pg-tone-' . h($record['pill']['tone']) . '">' . h($record['pill']['label']) . '</span>' : '') . '</div>';

    if (!empty($record['figures'])) {
        $html .= '<div class="pg-figure-grid wsf-assist-figures">';

        foreach ($record['figures'] as $figure) {
            $html .= '<div class="pg-figure-grid-cell" data-figure="' . h($figure['key']) . '"><span class="pg-figure-value">' . h($figure['value']) . '</span>'
                . '<span class="pg-figure-label">' . h($figure['label']) . '</span></div>';
        }

        $html .= '</div>';
    }

    if ((int) ($record['advisor'] ?? 0) > 0) {
        $html .= '<p class="pg-text-meta pg-tabular wsf-assist-advisor">' . h(lang(array('string' => 'Advisor: {var:1} tokens', 'vars' => $record['advisor_text']))) . '</p>';
    }

    if ((string) $record['empty'] !== '') {
        $html .= '<p class="pg-text-2 wsf-assist-record-empty">' . h($record['empty']) . '</p>';
    } else {
        $html .= '<div class="wsf-assist-log" role="list" tabindex="0" aria-label="' . h(lang('The job\'s log')) . '">';

        foreach ($record['lines'] as $line) {
            $tone = ($line['tone'] !== '') ? ' pg-tone-' . h($line['tone']) : '';
            $html .= '<div class="wsf-assist-line' . $tone . ' wsf-assist-' . h($line['kind']) . '" role="listitem"><time class="pg-tabular wsf-assist-line-time">' . h($line['time']) . '</time>'
                . '<span class="pg-icon-tile wsf-assist-line-tile' . $tone . '" aria-hidden="true"><i class="bi ' . h($line['icon']) . '"></i></span>'
                . '<span class="wsf-assist-line-text">' . h($line['text']) . (($line['detail'] !== '') ? '<span class="pg-text-meta"> · ' . h($line['detail']) . '</span>' : '') . '</span>'
                . ws_assist_record_cost_html($line)
                . '</div>';
        }

        $html .= '</div>';
    }

    $foot = '';

    if ((int) ($record['undo_run'] ?? 0) > 0) {
        $foot .= '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-assist-undo-run="' . (int) $record['job_id'] . '"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Undo this run')) . '</button>'
            . '<span class="pg-text-meta">' . h(lang('within 7 days')) . '</span>';
    }

    if ((string) $record['card_url'] !== '') {
        $foot .= '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($record['card_url']) . '">' . h(lang('Open the work card')) . '</a>';
    }

    if ($foot !== '') {
        $html .= '<div class="wsf-assist-record-foot">' . $foot . '</div>';
    }

    return $html . '</section>';
}
