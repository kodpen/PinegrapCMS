<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who reads what an assistant writes: the place a request is
 * answered in, put on the person who asked (ws_ai_asker()), so that every
 * reading made for the request is a reading for that place. The access
 * functions ask the place (ws_answer_draws_on(), access.php).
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
 * Where a request is answered: alone, when only the person who asked reads
 * the answer (their own talk, canvas and Studio, a note nobody else reads);
 * else the channel it is written in, the channel whose readers read it (a
 * discussion's is the one it is about) and whether somebody outside the
 * team reads that one. A task has its channel's readers, a shared note and
 * a task in no channel the team's.
 *
 * @param array $row ws_ai_requests row
 * @return array alone, channel, told, outsider, task
 */
function ws_ai_answer_place($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

    $place = array('alone' => false, 'channel' => 0, 'told' => 0, 'outsider' => false, 'task' => (int) ($row['task_id'] ?? 0));

    if ((int) ($row['note_id'] ?? 0) > 0) {
        $note = ws_note((int) $row['note_id']);
        $place['alone'] = $note && !array_diff(array_map('intval', ws_note_readers($note)), array((int) ($row['requested_by'] ?? 0)));

        return $place;
    }

    $channel = ws_report_ai_request_channel($row);
    $place['channel'] = (int) ($channel['id'] ?? 0);

    if (ws_ai_draft_reads_window($row)) {
        $place['alone'] = true;

        return $place;
    }

    $told = ws_change_told_channel($channel);

    if ($told) {
        $place['told'] = (int) $told['id'];
        $place['outsider'] = ws_change_channel_outsider($told);
    }

    return $place;
}

/**
 * The person who asked, as the reader of one request: ws_ai_viewer() with
 * the place the answer is written in. A row of id 0 is no stored request
 * and no answer is written for it: its reader has no place.
 *
 * @param array      $row   ws_ai_requests row
 * @param array|null $asker ws_ai_viewer(), read here when left out
 * @return array|null
 */
function ws_ai_asker($row, $asker = null)
{
    $asker = $asker ?: ws_ai_viewer((int) ($row['requested_by'] ?? 0));

    if (isset($row['id']) && ((int) $row['id'] === 0)) {
        return $asker;
    }

    return $asker ? array('answers_in' => ws_ai_answer_place($row)) + $asker : null;
}

/**
 * What the model is told where others read its answer: that something may
 * have been left out, never what or that anything was, and the sentence
 * that leads to the person's own talk while they can have one.
 *
 * @param array $row
 * @param array $asker ws_ai_asker()
 * @return string[] lines of the system text
 */
function ws_ai_answer_readers_rule($row, $asker)
{
    if (!ws_viewer_answers_others($asker)) {
        return array();
    }

    $agent = (string) ($row['agent'] ?? 'ai');
    $talk = ws_user_may_use_assistants((int) $asker['id']) && ws_talk_assistant_on($agent);

    return array('- Others read this answer too, so you are given what all of them may read: this place and the public channels. Something may have been left out; you are not told whether or what, so never guess at it or say that there is more.'
        . ($talk ? ' When you did not find what was asked for, say so and end with this sentence, in the language of the request: "' . lang('I can tell you more in our own talk.') . '"' : ''));
}
