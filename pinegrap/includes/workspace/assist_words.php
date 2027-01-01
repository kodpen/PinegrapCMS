<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the closing words of a job of the "Complete with an assistant"
 * flow box: what the assistant wrote is kept with how its changes stood
 * then, and the sentence people read is made of it and of what became of the
 * changes since. The tags in it are named for the card's reader; a value
 * that leaves the card holds no names of records. Loaded where it is used,
 * not with the module.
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
 * A job's conversation as it starts, the shared rule on proposing in the
 * job's own words: its permissions may apply a change, so no person is said
 * to decide on it. A review by the second pair of eyes proposes nothing and
 * is left as it is.
 *
 * @param array $row   ws_ai_requests
 * @param array $start ws_assist_start()
 * @return array
 */
function ws_assist_words_started($row, $start)
{
    if (is_string($start['state']['messages'][0]['content'] ?? null) && !ws_assist_second_is($row)) {
        $start['state']['messages'][0]['content'] = strtr($start['state']['messages'][0]['content'], array_combine(pg_ai_prompt_rules('assistant'), pg_ai_prompt_rules('job')));
    }

    return $start;
}

/**
 * What a job is told of a change it proposed that its permissions let it
 * apply by itself; '' where a person applies it, and outside a job. Whether
 * it was applied is known only after the answer, and the site writes it
 * (ws_assist_words_now()).
 *
 * @param array    $row    ws_ai_requests
 * @param string   $type
 * @param string   $action
 * @param int      $id     0 for a new record
 * @param string[] $fields the names of the fields the whole change writes
 * @return string
 */
function ws_assist_words_note($row, $type, $action, $id, $fields)
{
    $job = ((int) ($row['assist_job_id'] ?? 0) > 0) ? ws_assist_job((int) $row['assist_job_id']) : null;

    return ($job && (ws_assist_gate($job, $type, $action, (int) $id, array_map('strval', $fields)) === 'apply'))
        ? 'Kept for this job, not done yet: the site writes beside your answer what becomes of it. '
        : '';
}

/**
 * What a job says now of its changes. Words written by an assistant that
 * was told of every change that it is applied stay beside the count. Any
 * others were written before that was known, whether a person or the job
 * applied the changes, and may say that they wait: they stand apart under
 * the count, whatever they say. A run of the Site keeper that applied every
 * change by itself has the count alone, also once one was undone, as nothing
 * of it ever waited; in any other job the boxes after it read the words.
 * Pure but for lang().
 *
 * @param array $said   text, total, applied (the changes as the words were
 *                      written), claims (the words say it is done), told
 *                      (the assistant knew what became of its changes)
 * @param array $counts ws_assist_words_counts() of the changes now
 * @param bool  $keeper a run of the Site keeper
 * @return array text (the whole), short (the sentence alone, '' where the
 *               text's own first sentences serve)
 */
function ws_assist_words_now($said, $counts, $keeper = false)
{
    $text = (string) $said['text'];
    $total = (int) $counts['proposed'];
    $applied = (int) $counts['applied'];
    $claims = !empty($said['claims']);

    if ($total === 0) {
        return array('text' => $text, 'short' => '');
    }

    if ((int) $counts['pending'] > 0) {
        // Words of a job that had proposed nothing yet do not tell of these.
        return array('text' => ws_assist_answer_words($text, $total, $applied, $claims || ((int) $said['total'] === 0)), 'short' => '');
    }

    if (($applied === $total) && !empty($said['told']) && ((int) $said['total'] > 0) && ((int) $said['applied'] === (int) $said['total'])) {
        return array('text' => ws_assist_answer_words($text, $total, $applied, $claims), 'short' => '');
    }

    if ($applied === $total) {
        $short = ws_assist_answer_words('', $total, $applied, false);
    } elseif ($applied > 0) {
        $short = lang(array('string' => 'Applied {var:1} of {var:2} changes.', 'vars' => array($applied, $total)));
    } elseif ((int) $counts['undone'] > 0) {
        $short = lang(array('string' => '{var:1} change{suffix:1} undone.', 'vars' => (int) $counts['undone'], 'suffix' => ((int) $counts['undone'] === 1) ? '' : 's'));
    } else {
        $short = lang('None of the proposed changes was applied.');
    }

    // Words that say it is done are not repeated where it is not, nor those
    // of a keeper's run that was not told where it applied all by itself,
    // whether they stand or were undone since.
    $alone = $keeper && ($applied + (int) $counts['undone'] === $total) && ((int) ($counts['by_job'] ?? 0) === $total) && empty($said['told']);
    $kept = (($claims && ($applied < $total)) || $alone || ($text === '')) ? '' : "\n\n" . lang('Written when it was proposed:') . "\n" . $text;

    return array('text' => $short . $kept, 'short' => $short);
}

/**
 * How the changes of a job stand, its page designs among them; one a newer
 * proposal took the place of is not counted. by_job are those the job's own
 * permission applied, no person asked, and that stand or were undone since:
 * a record's change by its journal, a page design by its note
 * (ws_assist_design_write()); an undo leaves both as they are.
 *
 * @param array $job     ws_assist_jobs
 * @param int   $request 0 for the whole job, else one request's changes
 * @return array ws_assist_counts() and by_job
 */
function ws_assist_words_counts($job, $request = 0)
{
    $rows = array();
    $by_job = 0;
    $replaced = array();

    foreach (ws_assist_log_lines((string) ($job['log'] ?? '')) as $line) {
        if (((string) $line['kind'] === 'decided') && ((string) ($line['values']['status'] ?? '') === 'replaced')) {
            $replaced[(int) $line['values']['change']] = true;
        }
    }

    foreach ((array) db_items("SELECT id, status, applied_by_kind FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "'"
        . (((int) $request > 0) ? " AND request_id = '" . (int) $request . "'" : '')) as $row) {
        if (!isset($replaced[(int) $row['id']])) {
            $rows[] = $row;
            $by_job += (in_array((string) $row['status'], array('applied', 'undone'), true) && ((string) $row['applied_by_kind'] === 'assist')) ? 1 : 0;
        }
    }

    if (pg_schema_has('design_proposals', 'request_id')) {
        $newer = array();

        foreach ((array) db_items("SELECT p.id, p.page_id, p.status, p.decided_by, p.steps FROM ws_ai_requests r JOIN design_proposals p ON p.request_id = r.id
            WHERE r.assist_job_id = '" . (int) $job['id'] . "'" . (((int) $request > 0) ? " AND r.id = '" . (int) $request . "'" : '') . " ORDER BY p.id DESC") as $row) {
            // Dismissed by nobody with a newer one of its page: replaced.
            if (((string) $row['status'] === 'dismissed') && ((int) $row['decided_by'] === 0) && isset($newer[(int) $row['page_id']])) {
                continue;
            }

            $newer[(int) $row['page_id']] = true;
            $rows[] = array('status' => ((string) $row['status'] === 'reverted') ? 'undone' : (string) $row['status']);
            $by_job += (in_array((string) $row['status'], array('applied', 'reverted'), true) && (strpos((string) $row['steps'], '{"by_job":1') === 0)) ? 1 : 0;
        }
    }

    return array('by_job' => $by_job) + ws_assist_counts(array(), ws_assist_changes_weighed($rows));
}

/**
 * Keeps the assistant's own words of an answer (ws_assist_answered()) with
 * how its changes stand, and writes the job's sentence of them. A reply
 * under the card keeps the words the job had; an answered question's take
 * their place.
 *
 * @param array  $row  ws_ai_requests
 * @param string $text the answer, the asker's tag taken off
 * @param bool   $told the assistant was told what became of its changes
 *                     before it wrote (the job's changes route)
 */
function ws_assist_words_kept($row, $text, $told = false)
{
    $job = ws_assist_job((int) $row['assist_job_id']);

    // A run that mends what it published says no more than that: its report
    // stays, and the look's own lines stand under it.
    if (!$job || (ws_assist_followup_of($row) === 'reply') || (ws_assist_words_looks($job, 'mend') && isset(json_decode((string) $job['config'], true)['said']))) {
        return;
    }

    // Every later reader finds the tags in their right form, and none beside
    // its record's name (kind_tags.php).
    $text = ws_loose_tags_read((string) $text, function ($tokens) use ($job) {
        return ws_loose_tag_names((int) ($job['actor_id'] ?? 0), $tokens);
    }, true);

    // Each record of a list has an answer and changes of its own.
    $request = ((string) $job['mode'] === 'list') ? (int) $row['id'] : 0;
    $counts = ws_assist_words_counts($job, $request);
    $said = array(
        'text'    => mb_substr((string) $text, 0, WS_ASSIST_ANSWER_MAX),
        'total'   => (int) $counts['proposed'],
        'applied' => (int) $counts['applied'],
        'claims'  => ((int) $counts['proposed'] > 0) && ws_ai_claims_done((string) $text, array('proposals' => array('changes' => array(1)))),
        'told'    => (bool) $told,
        'request' => $request,
        'short'   => '',
    );

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

    // Said once by the site: the run of the Site keeper is read by somebody
    // who was not there when the box said what this server draws.
    if ((int) ($job['actor_id'] ?? 0) === PG_SITE_KEEPER_ID) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');
        $config = (array) json_decode((string) $job['config'], true);
        $words = (string) ($config['instruction'] ?? '');
        $made = (array) db_items("SELECT fields FROM ws_ai_changes
            WHERE assist_job_id = '" . (int) $job['id'] . "' AND record_type = 'record_new' AND status IN ('pending', 'applied')");
        $said['undrawn'] = ws_assist_making_missing(ws_assist_making_cause(pg_image_draw_can()), $config, $words, $made);
        $said['no_logo'] = $made && ws_assist_making_logo_missed(ws_keeper_job_duty($job), $words, $made);
    }

    ws_assist_config_change((int) $job['id'], function ($config) use ($said) {
        return array('said' => $said) + $config;
    });
    ws_assist_words_renew((int) $job['id']);
}

/**
 * The looks a run of the Site keeper keeps of what it published
 * (site_keeper_look_after.php), none for any other job. Pure.
 *
 * @param array  $job   ws_assist_jobs
 * @param string $state '' for all of them
 * @return array
 */
function ws_assist_words_looks($job, $state = '')
{
    $config = json_decode((string) ($job['config'] ?? ''), true);

    return array_filter((array) ($config['keeper_looks'] ?? array()), function ($look) use ($state) {
        return ($state === '') || ((string) ($look['state'] ?? '') === $state);
    });
}

/**
 * Writes a job's sentence again from its changes as they are now. A job
 * whose words were not kept is left as it is.
 *
 * @param int $job_id
 */
function ws_assist_words_renew($job_id)
{
    $job = ws_assist_job((int) $job_id);
    $said = $job ? (json_decode((string) $job['config'], true)['said'] ?? null) : null;

    if (!is_array($said)) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
    // Words left out stay in the job's config.said.
    $now = ws_assist_words_now($said, ws_assist_words_counts($job, (int) $said['request']), pg_user_id_is_keeper($job['actor_id'] ?? 0));
    // First, as the assistant's own words may say that the record or its
    // picture is there.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');
    $config = json_decode((string) $job['config'], true);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');
    $refused = $config['record_refused'] ?? '';
    $left = implode(' ', array_filter(array(ws_assist_rn_refused_said($refused, ws_assist_rn_made($job, $refused)), ws_assist_rn_left_said($config['pictures_left'] ?? array()),
        ws_assist_making_missing_said($said['undrawn'] ?? ''), ws_assist_making_logo_said($said['no_logo'] ?? false)), 'strlen'));

    if ($left !== '') {
        $now = array('text' => trim($left . "\n\n" . $now['text']), 'short' => ($now['short'] !== '') ? $left . ' ' . $now['short'] : '');
    }

    if (!empty($config['source_pictures_elsewhere'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_source_picture.php');
        $elsewhere = ws_source_pictures_elsewhere_said($config, (array) db_items("SELECT fields FROM ws_ai_changes
            WHERE assist_job_id = '" . (int) $job['id'] . "' AND record_type = 'record_new' AND status IN ('pending', 'applied')"));

        if ($elsewhere !== '') {
            $now = array('text' => trim($elsewhere . "\n\n" . $now['text']), 'short' => ($now['short'] !== '') ? $now['short'] . ' ' . $elsewhere : '');
        }
    }

    // What a visitor met on what the Site keeper's run published.
    $looks = ws_assist_words_looks($job);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
    $seen = $looks ? implode("\n", ws_keeper_look_said($looks)) : '';
    $text = mb_substr((($seen !== '') ? $seen . "\n\n" : '') . $now['text'], 0, WS_ASSIST_ANSWER_MAX);

    if ($now['short'] !== (string) $said['short']) {
        ws_assist_config_change((int) $job['id'], function ($config) use ($now) {
            $config['said']['short'] = $now['short'];

            return $config;
        });
    } elseif ($text === (string) $job['summary']) {
        return;
    }

    db_q("UPDATE ws_assist_jobs SET summary = ? WHERE id = ?", array($text, (int) $job['id']));
    ws_assist_card_touch((int) $job['id']);
}

/**
 * The sentence of a job for its card and its box's summary. Pure.
 *
 * @param array $job ws_assist_jobs
 * @return string
 */
function ws_assist_words_short($job)
{
    $config = json_decode((string) ($job['config'] ?? ''), true);
    $short = (string) ($config['said']['short'] ?? '');

    // A tag cut by the length is left out whole.
    return ($short !== '') ? $short : rtrim((string) preg_replace('/<[@#][a-z_]*:?[0-9]*$/', '', ws_assist_two_sentences((string) ($job['summary'] ?? ''))));
}

/**
 * The values of an ended job's box with no names of records: a record's tag
 * reads as a word of its kind, as in every text that goes to others
 * (ws_plain_refs_neutral()), a person's as the name everyone reads.
 *
 * @param array $job  ws_assist_jobs
 * @param array $data ws_assist_result_data()'s values
 * @return array
 */
function ws_assist_words_values($job, $data)
{
    foreach (array('summary', 'answer', 'questions') as $key) {
        // Words kept before, and a question, which is kept as it came.
        $data[$key] = ws_loose_tags_read((string) ($data[$key] ?? ''));
        $tokens = ws_tokens($data[$key]);

        if (!$tokens) {
            continue;
        }

        $people = array_filter($tokens, function ($token) {
            return $token['sigil'] === '@';
        });
        $refs = ws_plain_refs_neutral($tokens) + ($people ? ws_refs_resolve((array) ws_ai_viewer((int) ($job['actor_id'] ?? 0)), $people) : array());

        // The tags alone: the lines and marks of the text stay as written.
        $data[$key] = preg_replace_callback('/<[@#](' . ws_token_types_pattern() . '):([0-9]{1,10})>/', function ($match) use ($refs) {
            return (string) ($refs[$match[1] . ':' . (int) $match[2]]['label'] ?? '');
        }, $data[$key]);
    }

    return $data;
}

/**
 * Cards whose texts name a tagged record as their reader may read it, as a
 * message does; the tags of all of them are read together.
 *
 * @param array   $viewer
 * @param array[] $cards  ws_assist_card_data() by message id
 * @return array[]
 */
function ws_assist_words_named($viewer, $cards)
{
    $each = function ($card, $do) {
        // The assistant's own words; a row's line also holds a record's values.
        $card['line'] = $do(ws_loose_tags_read((string) ($card['line'] ?? '')));

        foreach ($card['rows'] ?? array() as $at => $row) {
            $card['rows'][$at]['line'] = $do((string) ($row['line'] ?? ''));
        }

        foreach ($card['questions'] ?? array() as $at => $question) {
            $card['questions'][$at]['text'] = $do(ws_loose_tags_read((string) ($question['text'] ?? '')));
        }

        return $card;
    };
    $tokens = array();

    foreach ($cards as $card) {
        $each($card, function ($text) use (&$tokens) {
            $tokens = array_merge($tokens, ws_tokens($text));

            return $text;
        });
    }

    if (!$tokens) {
        return $cards;
    }

    $refs = ws_refs_resolve($viewer, $tokens);

    return array_map(function ($card) use ($each, $viewer, $refs) {
        return $each($card, function ($text) use ($viewer, $refs) {
            return ws_tokens($text) ? ws_plain_line($viewer, $text, $refs) : $text;
        });
    }, $cards);
}
