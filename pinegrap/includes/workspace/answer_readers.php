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
 * @return array alone, channel, told, outsider, task, claude (its channel
 *               gate is asked of a task), job (a flow's job answers), and
 *               also, for a job whose answer is read in more places: those,
 *               each with alone, channel, told and outsider
 */
function ws_ai_answer_place($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

    $place = array('alone' => false, 'channel' => 0, 'told' => 0, 'outsider' => false, 'task' => (int) ($row['task_id'] ?? 0),
        'claude' => ((string) ($row['agent'] ?? '') === 'claude'), 'job' => ((int) ($row['assist_job_id'] ?? 0) > 0));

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

    if ($place['job']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_readers.php');

        return ws_assist_answer_places($place, (int) $row['assist_job_id']);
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
 * What the kind of a channel means to the model. A public channel is open to
 * the team's members, which the word alone does not say: a model reads it as
 * the whole world. Whether a guest reads it is the check the tools ask; the
 * words give no leave, what is handed over the tools decide.
 *
 * @param array $channel ws_channels row
 * @return string the kind, spelled out where it is public
 */
function ws_ai_public_told($channel)
{
    if ((string) $channel['kind'] !== 'public') {
        return (string) $channel['kind'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');

    return 'public: open to the team\'s members, ' . (ws_change_channel_outsider($channel) ? 'and a guest from outside reads it too' : 'no guest from outside reads it');
}

// The most names of a channel's people a model is told.
define('WS_AI_CHANNEL_PEOPLE', 30);

/**
 * Who is in a channel, for whoever may read it; the team the model is told
 * beside it is not that. A discussion has its channel's people. Where a guest
 * reads the answer the number alone is given.
 *
 * @param array $viewer
 * @param array $channel ws_channels row
 * @return string '' when the reader may not read it
 */
function ws_ai_channel_people_told($viewer, $channel)
{
    $room = ws_channel_is_thread($channel) ? ws_thread_parent_channel($channel) : $channel;

    if (!$room || !ws_can_read_channel($viewer, $channel) || !ws_can_read_channel($viewer, $room)) {
        return '';
    }

    $ids = array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $room['id'] . "' ORDER BY user_id"));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
    $names = ws_change_channel_outsider($room) ? array() : array_column(ws_people(array_slice($ids, 0, WS_AI_CHANNEL_PEOPLE)), 'name');

    return ws_ai_channel_people_line($names, count($ids), (string) $room['kind'] === 'public');
}

/**
 * The line of ws_ai_channel_people_told(). Pure.
 *
 * @param string[] $names  those told
 * @param int      $count  how many are in it
 * @param bool     $public the rest of the team may open it too
 * @return string '' for none
 */
function ws_ai_channel_people_line($names, $count, $public)
{
    if ($count <= 0) {
        return '';
    }

    $left = $count - count($names);

    return 'In this channel (' . $count . ' of the team' . ($public ? ', the others may open it' : '') . ')'
        . ($names ? ': ' . implode(', ', $names) . (($left > 0) ? ' and ' . $left . ' more' : '') : '; their names are not told where a guest reads') . '.';
}

/**
 * What the model is told where others read its answer: that something may
 * have been left out, never what or that anything was, and the sentence
 * that leads to the person's own talk while they can have one. In a public
 * channel no guest reads, also what to do when asked for a contact's values:
 * who reads it alone left a model refusing them unread. The tools decide
 * what is given.
 *
 * @param array $row
 * @param array $asker    ws_ai_asker()
 * @param bool  $own_talk the request may read their own talk too
 *                        (ws_talk_channel_told_parts())
 * @param bool  $tools    false for a call that has no tools of its own
 * @return string[] lines of the system text
 */
function ws_ai_answer_readers_rule($row, $asker, $own_talk = false, $tools = true)
{
    if (!ws_viewer_answers_others($asker)) {
        return array();
    }

    $says = ws_ai_answer_own_talk_says($row);
    $place = $asker['answers_in'];
    $told = (empty($place['outsider']) && empty($place['also']) && !empty($place['told'])) ? ws_channel((int) $place['told']) : null;
    $public = ($told && ((string) $told['kind'] === 'public')) ? ' (a public channel is open to the team\'s members, not to the world, and no guest reads this one)' : '';

    $lines = array('- Others read this answer too, so you are given what all of them may read: this place and the public channels' . ($own_talk ? ', and, as the person who asked chose here, their own talk with you' : '') . $public . '. Something may have been left out; you are not told whether or what, so never guess at it or say that there is more.'
        . (($says !== '') ? ' Only when you did not find what was asked for, say so and end with this sentence, put into the language of the request when that is another one: "' . $says . '" An answer that gives what was asked for ends without it.' : ''));

    // A flow's job reads by its own brief.
    if (($public !== '') && empty($place['job'])) {
        $lines[] = '- Asked here for a contact\'s telephone, e-mail or address, the task needs it: '
            . ($tools ? 'read the record and give what the reading returns, or say that no such record was found.' : 'the work reads the record and answers, so give no value yourself.')
            . ' That the channel is public, that the whole team reads it or that it was refused here before is no reason to refuse; what may not be told here the tools leave out by themselves, so never advise deleting such an answer.';
    }

    return $lines;
}

/**
 * The sentence that leads from an answer others read to the person's own
 * talk with the assistant; '' while they cannot have one.
 *
 * @param array $row
 * @return string
 */
function ws_ai_answer_own_talk_says($row)
{
    return (ws_user_may_use_assistants((int) ($row['requested_by'] ?? 0)) && ws_talk_assistant_on((string) ($row['agent'] ?? 'ai'))) ? lang('I can tell you more in our own talk.') : '';
}

/**
 * May an answer tell of something kept in this channel - a task, a flow -
 * whoever's it is: the answer draws on the channel and the assistant that
 * answers may be asked there. A reader who writes no answer always may.
 *
 * @param array $rights
 * @param int   $channel_id
 * @return bool
 */
function ws_answer_tells_of($rights, $channel_id)
{
    if (!isset($rights['answers_in'])) {
        return true;
    }

    $channel = (array) ws_channel((int) $channel_id);

    // An application's agent (api_agent_asked.php) has no switch of its own
    // on a channel but its row there, asked when it is given the request.
    if (!empty($rights['answers_in']['agent'])) {
        return ws_answer_draws_on($rights['answers_in'], $channel);
    }

    return !empty($rights['answers_in']['claude'])
        ? (ws_answer_draws_on($rights['answers_in'], $channel) && ws_claude_channel_allowed($channel))
        : ws_ai_loop_channel_told($channel, $rights);
}

/**
 * Whether a record is kept from an answer only because others read it: the
 * person who asked may open it on their own.
 *
 * @param array  $asker ws_ai_asker()
 * @param string $type  a tag's type, note or table_row
 * @param int    $id
 * @return bool
 */
function ws_ai_kept_from_readers($asker, $type, $id)
{
    if (!ws_viewer_answers_others($asker)) {
        return false;
    }

    $person = array_diff_key($asker, array('answers_in' => 1));

    if ($type === 'note') {
        return (bool) ws_note_for($person, (int) $id, 'view');
    }

    if ($type === 'table_row') {
        $table_id = (int) db_value("SELECT table_id FROM ws_wtable_rows WHERE id = '" . (int) $id . "'");

        return ($table_id > 0) && (bool) ws_wtable_for($person, $table_id, 'view');
    }

    $ref = ws_refs_resolve($person, array(array('sigil' => '#', 'type' => (string) $type, 'id' => (int) $id)))[$type . ':' . (int) $id] ?? null;

    return !empty($ref['known']) && empty(ws_refs_resolve($asker, array(array('sigil' => '#', 'type' => (string) $type, 'id' => (int) $id)))[$type . ':' . (int) $id]['known']);
}

/**
 * What a read of one record answers when it is not given: the plain
 * refusal, or, for a person who may open it on their own, that not every
 * reader may and where to ask instead. Its title is never told.
 *
 * @param array  $asker ws_ai_asker()
 * @param string $type
 * @param int    $id
 * @param string $plain the refusal of a record that is not there
 * @return array error
 */
function ws_ai_record_refusal($asker, $type, $id, $plain)
{
    if (!ws_ai_kept_from_readers($asker, $type, $id)) {
        return array('error' => $plain);
    }

    return array('error' => 'Not everyone who reads this answer may see that record, so it is not read here. Say so in one sentence, without its title or anything about it, and that '
        . (!empty($asker['answers_in']['job']) ? 'the flow can report in the record\'s own channel or to a person.' : 'the person who asked can ask you in their own talk.'));
}

/**
 * Why a flow's job did not read a record of its list, for the job's own
 * record: gone, or not for everyone who reads the channel it reports in.
 *
 * @param array  $asker
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_ai_job_record_refusal($asker, $type, $id)
{
    return ws_ai_kept_from_readers($asker, $type, $id)
        ? lang('Not everyone who reads this channel may see the record, so the job did not read it. The flow can report in the record\'s own channel or to a person.')
        : lang('The record is gone, or the person who runs the flow may not read it.');
}

/**
 * May what a change says of the record it is on be told in an answer: of a
 * kind some people only may open (ws_change_decision_kinds()), where every
 * place the record is kept in may be told of. A new record has nothing yet.
 *
 * @param array $asker  ws_ai_asker()
 * @param array $change type, action, record_id, fields
 * @return bool
 */
function ws_ai_change_told($asker, $change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');

    $type = (string) ($change['type'] ?? '');
    $id = (int) ($change['record_id'] ?? 0);
    $told = ws_change_decision_told($type);

    if (!ws_viewer_answers_others($asker) || ($id <= 0) || !in_array($told, array('shared', 'place', 'own', ''), true)) {
        return true;
    }

    if (($type === 'task') && ($id === (int) $asker['answers_in']['task'])) {
        return true;
    }

    $places = in_array($told, array('shared', 'place'), true) ? ws_change_places($type, ws_change_record($type, $id), array('id' => $id)) : array(0);

    foreach ($places as $place) {
        if (((int) $place <= 0) || !ws_answer_tells_of($asker, (int) $place)) {
            return false;
        }
    }

    return true;
}
