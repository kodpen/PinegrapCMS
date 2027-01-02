<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - answers to an assistant's job on its work card (the flow box
 * "Complete with an assistant", assist_jobs.php, assist_card.php).
 *
 * A question the job asked (ask_question, up to four choices) is answered
 * on the card by a choice, a typed answer or "Leave it". The answer is kept
 * on the record's item (ws_assist_items.answer) and, but for "Leave it",
 * starts a further request of the job for that record with the question
 * and the answer as data: the job works again for it.
 *
 * A reply a decider writes under the card while the job waits is a further
 * instruction: a request with the open proposals and the reply. A new
 * proposal for a record replaces the one still pending for it (dismissed,
 * "Replaced"), and the assistant's answer is written under the card as a
 * reply. Replies of others are not read; at most WS_ASSIST_REPLIES_MAX a
 * job, inside its token budget.
 *
 * A further request is told apart from the job's own by its message: the
 * card for an answer, the reply for a reply (a job's own requests have
 * none). Its failure fails neither the job nor the record's other work.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Replies under its card one job reads. */
define('WS_ASSIST_REPLIES_MAX', 5);

/** Characters of an answer (ws_assist_items.answer) and of a reply read. */
define('WS_ASSIST_ANSWER_CHARS', 500);
define('WS_ASSIST_REPLY_CHARS', 2000);

/**
 * An answer as the card sends it: a choice or a typed answer on one line,
 * at most WS_ASSIST_ANSWER_CHARS; '' for none. "Leave it" needs no words.
 * Pure.
 *
 * @param mixed $answer
 * @param mixed $leave
 * @return array answer, leave
 */
function ws_assist_answer_input($answer, $leave)
{
    $answer = is_scalar($answer) ? trim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $answer)), 0, WS_ASSIST_ANSWER_CHARS)) : '';

    return array('answer' => $answer, 'leave' => !empty($leave));
}

/**
 * The first message of an answer's request: the record, the question asked
 * and the person's answer, each as data. Pure but for the data blocks.
 *
 * @param array  $item     ws_assist_items (record_type, record_id, title)
 * @param array  $question {text, choices}
 * @param string $answer
 * @param string $name     who answered
 * @param string $fields   the record's fields as they are now
 * @return string
 */
function ws_assist_answer_brief($item, $question, $answer, $name, $fields)
{
    return implode("\n", array(
        'Earlier in this job you asked a person about the record <#' . $item['record_type'] . ':' . (int) $item['record_id'] . '> "' . str_replace('"', '\'', (string) $item['title']) . '". ' . $name . ' answered. Your question:',
        pg_ai_data_block('question', (string) ($question['text'] ?? '')),
        'The answer:',
        pg_ai_data_block('answer', (string) $answer),
        'The record\'s fields as they are now:',
        pg_ai_data_block('record', (string) $fields),
        'Do what the instruction asks for this record as the answer decides: propose the changes it needs, or nothing. Work on this record only, then call answer with one sentence on what you proposed.',
    ));
}

/**
 * The first message of a reply's request: the proposals still waiting and
 * the reply, each as data. Pure but for the data blocks.
 *
 * @param string   $name      who replied
 * @param string   $reply
 * @param string[] $proposals a line for each pending proposal
 * @return string
 */
function ws_assist_reply_brief($name, $reply, $proposals)
{
    return implode("\n", array(
        $name . ' replied under the job\'s card while its proposals wait. The proposals still waiting:',
        pg_ai_data_block('proposals', empty($proposals) ? '(none)' : implode("\n", (array) $proposals)),
        'The reply, a further instruction for this job:',
        pg_ai_data_block('reply', (string) $reply),
        'Do what the reply asks. A new proposal for a record replaces the one waiting for it, so propose every field it should have. A field told only as changed, filled or emptied holds a value you are not given: a new proposal without it would lose it, so unless the reply gives you the value, leave that proposal and say what to change on its card. Then call answer with one or two sentences to ' . $name . ' on what you changed.',
    ));
}

/**
 * Whether a person's answers and replies are read: the box's deciders as
 * they approve (assist_deciders.php). Staff who may only set aside do not
 * instruct. Pure.
 *
 * @param array $deciders   ws_step_assist_deciders_normalize()
 * @param int   $viewer_id
 * @param int   $actor_id   the person the flow runs for
 * @param bool  $writes     the person writes in the report channel
 * @param bool  $may_change the person may change a record the job works on
 * @param bool  $staff
 * @return bool
 */
function ws_assist_reply_reader($deciders, $viewer_id, $actor_id, $writes, $may_change, $staff)
{
    return ws_assist_decider_is($deciders, $viewer_id, $actor_id, $writes, $may_change, $staff, 'apply');
}

/**
 * Why a reply is not read, '' while it is: five a job, and the job's
 * token budget (0 for none) not spent. Pure but for lang().
 *
 * @param int $replies read so far
 * @param int $spent   the job's tokens
 * @param int $budget
 * @return string
 */
function ws_assist_reply_refusal($replies, $spent, $budget)
{
    if ((int) $replies >= WS_ASSIST_REPLIES_MAX) {
        return lang(array('string' => 'The assistant reads at most {var:1} replies a job.', 'vars' => WS_ASSIST_REPLIES_MAX));
    }

    if (((int) $budget > 0) && ((int) $spent >= (int) $budget)) {
        return lang('The job\'s token budget is spent.');
    }

    return '';
}

/**
 * The pending proposals new ones replace: one for the same record, older
 * than the new; a change over many records only one that writes a field of
 * a record it writes too. The steps of one chain never replace each other, and a chain
 * that loses one waiting step loses them all: its later steps count on the
 * earlier ones. Pure.
 *
 * @param array[] $pending the job's changes (id, record_type, record_id, status, chain_id)
 * @param array[] $new     the request's changes (id, record_type, record_id, chain_id)
 * @return int[]
 */
function ws_assist_replaced_ids($pending, $new)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');
    $newest = array();
    $bulk = array();
    $is_bulk = function ($change) {
        return (string) ($change['action'] ?? '') === 'bulk';
    };
    $key_of = function ($change) {
        // New tasks, and notes of tasks, are told apart by their names.
        return $change['record_type'] . ':' . (int) $change['record_id'] . (((int) $change['record_id'] === 0) ? ':' . ws_assist_work_name($change['record_type'], $change['fields'] ?? '') : '');
    };

    foreach ((array) $new as $change) {
        if ($is_bulk($change)) {
            $bulk[(int) $change['id']] = ws_assist_bulk_touches($change['fields'] ?? '');
            continue;
        }

        $key = $key_of($change);
        $chain = (int) ($change['chain_id'] ?? 0);
        $newest[$key][$chain] = max((int) ($newest[$key][$chain] ?? 0), (int) $change['id']);
    }

    $ids = array();
    $chains = array();

    foreach ((array) $pending as $change) {
        $chain = (int) ($change['chain_id'] ?? 0);

        if ($is_bulk($change)) {
            $touches = ws_assist_bulk_touches($change['fields'] ?? '');

            foreach (((string) $change['status'] === 'pending') ? $bulk : array() as $id => $written) {
                if (($id > (int) $change['id']) && array_intersect($touches, $written)) {
                    $ids[(int) $change['id']] = true;
                }
            }

            continue;
        }

        $by = $newest[$key_of($change)] ?? array();

        if ($chain > 0) {
            unset($by[$chain]);
        }

        if (((string) $change['status'] === 'pending') && !empty($by) && ((int) $change['id'] < max($by))) {
            $ids[(int) $change['id']] = true;
            $chains[$chain] = true;
        }
    }

    unset($chains[0]);
    $out = array();

    foreach ((array) $pending as $change) {
        if (((string) $change['status'] === 'pending') && (isset($ids[(int) $change['id']]) || isset($chains[(int) ($change['chain_id'] ?? 0)]))) {
            $out[] = (int) $change['id'];
        }
    }

    return $out;
}

/**
 * Whether a job waits on its card: a proposal still pending, or a question
 * unanswered while the decision time runs (0: not started yet). Pure.
 *
 * @param int $pending
 * @param int $questions unanswered
 * @param int $decide_until
 * @param int $now
 * @return bool
 */
function ws_assist_job_holds($pending, $questions, $decide_until, $now)
{
    if ((int) $pending > 0) {
        return true;
    }

    return ((int) $questions > 0) && (((int) $decide_until === 0) || ((int) $now < (int) $decide_until));
}

/**
 * Whether a person's answers and replies to a job are read, from their
 * rights now: a decider of the box who writes in the report channel and,
 * where the box lets the channel decide, may change the record (one given)
 * or a record the job waits on.
 *
 * @param array      $viewer
 * @param array      $job
 * @param array|null $record record_type, record_id
 * @return bool
 */
function ws_assist_reply_may($viewer, $job, $record = null)
{
    if (!is_array($viewer) || ((int) ($viewer['id'] ?? 0) <= 0)) {
        return false;
    }

    // What a member writes on the Site keeper's card is no order to it.
    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return false;
    }

    $channel = ws_channel((int) $job['channel_id']);
    $writes = $channel && ws_can_post_channel($viewer, $channel);
    $settings = ws_assist_job_settings($job);
    $records = is_array($record) ? array($record) : array_merge(
        (array) db_items("SELECT record_type, record_id FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'pending' LIMIT 20"),
        (array) db_items("SELECT record_type, record_id FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' AND status = 'question' LIMIT 20"));
    $types = ws_change_types();
    $may_change = false;

    foreach ($records as $row) {
        $type = (string) $row['record_type'];
        $right = isset($types[$type]) ? (string) $types[$type]['right'] : null;

        if (($right !== null) && (($right === '') || !empty($viewer[$right])) && ws_change_allowed($viewer, $type, (int) $row['record_id'])) {
            $may_change = true;
            break;
        }
    }

    return ws_assist_reply_reader($settings['deciders'], (int) $viewer['id'], (int) $job['actor_id'], (bool) $writes, $may_change, ((int) $viewer['role'] < 3));
}

/**
 * What a request of a job is: answer (a question's answer), reply (a reply
 * under the card) or '' for the job's own.
 *
 * @param array $row ws_ai_requests, with assist_job_id
 * @return string
 */
function ws_assist_followup_of($row)
{
    if ((int) ($row['message_id'] ?? 0) <= 0) {
        return '';
    }

    $item = ws_assist_request_item($row);

    return ($item && ((string) $item['answer'] !== '')) ? 'answer' : 'reply';
}

/**
 * A further request as its proposals are kept: as the person the flow runs
 * for, in whose name they are checked and written once they are approved, and
 * not as who answered or replied, who may be another of the deciders. Any
 * other request as it is.
 *
 * @param array $row ws_ai_requests
 * @return array
 */
function ws_assist_followup_owned($row)
{
    $job = (((int) ($row['assist_job_id'] ?? 0) > 0) && ((int) ($row['message_id'] ?? 0) > 0)) ? ws_assist_job((int) $row['assist_job_id']) : null;

    return $job ? array('requested_by' => (int) $job['actor_id']) + $row : $row;
}

/**
 * Writes a further request of a waiting job, asked by the person who
 * answered or replied, and opens the job again for it.
 *
 * @param array  $job
 * @param int    $message_id the card for an answer, the reply for a reply
 * @param string $text
 * @param int    $by
 * @return int the request's id
 */
function ws_assist_followup_add($job, $message_id, $text, $by)
{
    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    db("INSERT INTO ws_ai_requests (channel_id, message_id, note_text, requested_by, status, agent, created_at, assist_job_id" . $pv_column . ")
        VALUES ('" . (int) $job['channel_id'] . "', '" . (int) $message_id . "', '" . e(mb_substr((string) $text, 0, WS_ASSIST_REPLY_CHARS)) . "', '" . (int) $by . "',
            'queued', '" . e((string) $job['assistant']) . "', '" . time() . "', '" . (int) $job['id'] . "'" . $pv_value . ")");
    $id = (int) mysqli_insert_id(db::$con);

    if ($id > 0) {
        db("UPDATE ws_assist_jobs SET status = 'running', updated_at = '" . time() . "' WHERE id = '" . (int) $job['id'] . "' AND status IN ('waiting', 'running')");
        ws_assist_card_touch((int) $job['id']);
        ws_assist_kick_later();
    }

    return $id;
}

/**
 * The checks of answering a job's question, made before anything is
 * written: an open question of the job, a person who decides on it and, but
 * for "Leave it", opens its record, an answer, tokens left for a further
 * request.
 *
 * @param array  $viewer
 * @param int    $job_id
 * @param int    $item_id
 * @param string $answer
 * @param bool   $leave
 * @return array ok, error, status, field, job, item, input
 */
function ws_assist_answer_check($viewer, $job_id, $item_id, $answer, $leave)
{
    $refuse = function ($error, $status, $field = '') {
        return array('ok' => false, 'error' => $error, 'status' => $status, 'field' => $field, 'job' => null, 'item' => null, 'input' => null);
    };
    $job = ws_assist_ready() ? ws_assist_job($job_id) : null;
    $item = $job ? db_item("SELECT * FROM ws_assist_items WHERE id = '" . (int) $item_id . "' AND job_id = '" . (int) $job['id'] . "'") : null;
    $input = ws_assist_answer_input($leave ? lang('Leave it') : $answer, $leave);

    if (!is_array($item) || ((string) $item['status'] !== 'question') || !in_array((string) $job['status'], array('waiting', 'running'), true) || ((int) $job['decide_until'] <= 0)) {
        return $refuse(lang('This question is no longer open.'), 422, 'item_id');
    }

    if (!ws_assist_reply_may($viewer, $job, $item)) {
        return $refuse(lang('Only the people who decide on this job answer its questions.'), 403);
    }

    // Whoever is not told the question does not answer it.
    if (!$input['leave'] && !ws_assist_record_open(array('sees' => ws_assist_record_kinds($viewer), 'closed' => ws_assist_card_closed($viewer, $job, array($item))), (string) $item['record_type'], (int) $item['record_id'])) {
        return $refuse(lang('You cannot open the record this question is about, so you can only leave it.'), 403);
    }

    if ($input['answer'] === '') {
        return $refuse(lang('Write an answer.'), 422, 'answer');
    }

    if (!$input['leave'] && (ws_assist_reply_refusal(0, (int) $job['tokens_in'] + (int) $job['tokens_out'], (int) (json_decode((string) $job['config'], true)['token_budget'] ?? 0)) !== '')) {
        return $refuse(lang('The job\'s token budget is spent.'), 422);
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'job' => $job, 'item' => $item, 'input' => $input);
}

/**
 * A question answered on the card: the answer kept on its item; but for
 * "Leave it" a further request for the record starts, the question and the
 * answer as data.
 *
 * @param array  $viewer
 * @param int    $job_id
 * @param int    $item_id
 * @param string $answer
 * @param bool   $leave
 * @return array ok, error
 */
function ws_assist_answer($viewer, $job_id, $item_id, $answer, $leave)
{
    $checked = ws_assist_answer_check($viewer, $job_id, $item_id, $answer, $leave);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    $job = $checked['job'];
    $item = $checked['item'];
    $input = $checked['input'];

    // The job works again before its question is taken: between the two nobody
    // finds it with nothing in hand (ws_assist_decide_in_hand()).
    if (!$input['leave']) {
        db("UPDATE ws_assist_jobs SET status = 'running', updated_at = '" . time() . "' WHERE id = '" . (int) $job['id'] . "' AND status = 'waiting'");
    }

    $written = ws_assist_answer_write($viewer, $job, $item, $input);

    if ($written !== 'written') {
        ws_assist_job_settle((int) $job['id']);

        return array('ok' => false, 'error' => ($written === 'closed') ? lang('This question is no longer open.') : lang('Sorry, we could not accept your request.'));
    }

    if ($input['leave']) {
        ws_assist_card_touch((int) $job['id']);
        ws_assist_job_settle((int) $job['id']);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Writes an answer and the further request that carries it in one
 * transaction: a process that ends half way leaves the question open. An
 * answer without its request would let the job end as if nothing was said.
 *
 * @param array $viewer
 * @param array $job
 * @param array $item
 * @param array $input ws_assist_answer_input()
 * @return string written | closed (no longer open) | failed
 */
function ws_assist_answer_write($viewer, $job, $item, $input)
{
    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        db("START TRANSACTION");
        db_q("UPDATE ws_assist_items SET answer = ?, status = ? WHERE id = ? AND status = 'question'",
            array($input['answer'], $input['leave'] ? 'nothing' : 'answered', (int) $item['id']));

        if ((int) mysqli_affected_rows(db::$con) !== 1) {
            db("ROLLBACK");

            return 'closed';
        }

        ws_assist_log((int) $job['id'], 'answered', array('record_type' => (string) $item['record_type'], 'record_id' => (int) $item['record_id'], 'by' => (int) $viewer['id'], 'leave' => $input['leave']), (int) $item['id']);

        if (!$input['leave']) {
            $request = ws_assist_followup_add($job, (int) $job['message_id'], $input['answer'], (int) $viewer['id']);
            db_q("UPDATE ws_assist_items SET request_id = ? WHERE id = ?", array($request, (int) $item['id']));
        }

        db("COMMIT");
    } catch (\Throwable $error) {
        @mysqli_query(db::$con, "ROLLBACK");
        error_log('Pinegrap: the answer to a question of job ' . (int) $job['id'] . ' was not written: ' . $error->getMessage());

        return 'failed';
    } finally {
        pg_error_throws($throws);
    }

    return 'written';
}

/**
 * A message written under a waiting job's card (from
 * ws_message_ask_assistants()): a decider's reply becomes a further request
 * with the open proposals; anyone else's is not read.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param int    $message_id
 * @param string $body
 * @return bool whether the message replies to a job's card
 */
function ws_assist_reply_after_send($viewer, $channel, $message_id, $body)
{
    $message = ws_message((int) $message_id);
    $parent = is_array($message) ? (int) $message['parent_id'] : 0;

    if (($parent <= 0) || !ws_assist_ready() || !ws_message_by_person($message)) {
        return false;
    }

    $job = db_item("SELECT * FROM ws_assist_jobs WHERE message_id = '" . $parent . "' AND channel_id = '" . (int) $channel['id'] . "' LIMIT 1");

    if (!is_array($job)) {
        return false;
    }

    if (((string) $job['status'] !== 'waiting') || !ws_assist_reply_may($viewer, $job)) {
        return true;
    }

    $replies = count(array_filter(ws_assist_log_lines((string) $job['log']), function ($line) {
        return (string) $line['kind'] === 'reply';
    }));
    $config = json_decode((string) $job['config'], true);
    $refusal = ws_assist_reply_refusal($replies, (int) $job['tokens_in'] + (int) $job['tokens_out'], (int) ($config['token_budget'] ?? 0));

    if ($refusal !== '') {
        ws_assist_reply_post($job, (int) $message_id, $refusal);

        return true;
    }

    ws_assist_log((int) $job['id'], 'reply', array('message' => (int) $message_id, 'by' => (int) $viewer['id']));
    ws_assist_followup_add($job, (int) $message_id, (string) $body, (int) $viewer['id']);

    return true;
}

/**
 * A line for each proposal of a job that waits, as the assistant is told it:
 * where others read the job a contact field by the kind of change.
 *
 * @param array $row    the reply's request
 * @param int   $job_id
 * @return string[]
 */
function ws_assist_followup_waiting($row, $job_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_card.php');
    $others = ws_change_told_to_others($row);
    $types = ws_change_types();
    $lines = array();

    foreach ((array) db_items("SELECT record_type, record_id, fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job_id . "' AND status = 'pending' ORDER BY id LIMIT 20") as $change) {
        $type = (string) $change['record_type'];
        $tag = (string) ($types[$type]['tag'] ?? $type);
        $fields = (string) json_encode(ws_contact_values_change_fields($change, $others), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $lines[] = '- <#' . $tag . ':' . (int) $change['record_id'] . '> ' . $type . ': ' . mb_substr($fields, 0, 1500);
    }

    return $lines;
}

/**
 * The first message of a further request, in place of the job's brief, and
 * the item an answer works on; null for the job's own request.
 *
 * @param array  $row   ws_ai_requests
 * @param array  $job
 * @param array  $asker the person the flow runs for
 * @param string $brief the job's brief (the instruction and memory)
 * @return array|null ok, error, brief, item
 */
function ws_assist_followup_brief($row, $job, $asker, $brief)
{
    $kind = ws_assist_followup_of($row);

    if ($kind === '') {
        return null;
    }

    $name = ws_person_name((int) $row['requested_by']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');

    if ($kind === 'answer') {
        $item = ws_assist_request_item($row);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
        $fields = ws_contact_values_read($row, 'read_record', ws_assist_item_present($asker, (string) $item['record_type'], (int) $item['record_id']));

        if (!empty($fields['error'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

            return array('ok' => false, 'error' => ws_ai_job_record_refusal($asker, (string) ($item['record_type'] ?? ''), (int) ($item['record_id'] ?? 0)), 'brief' => '', 'item' => null);
        }

        $question = json_decode((string) $item['question'], true);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_note.php');

        return array('ok' => true, 'error' => '', 'item' => $item, 'brief' => $brief . "\n\n"
            . ws_assist_answer_brief($item, is_array($question) ? $question : array(), (string) $item['answer'], $name, ws_ai_record_text((string) $item['record_type'], $fields))
            . "\n" . ws_ai_record_note((string) $item['record_type'], (int) $item['record_id'], false, array()));
    }

    $reply = trim((string) ws_assist_reply_text((int) $row['message_id']));

    return array('ok' => true, 'error' => '', 'item' => null, 'brief' => $brief . "\n\n" . ws_assist_reply_brief($name, ($reply !== '') ? $reply : (string) $row['note_text'], ws_assist_followup_waiting($row, (int) $job['id'])));
}

/**
 * The plain words of a reply, tags kept, at most WS_ASSIST_REPLY_CHARS.
 *
 * @param int $message_id
 * @return string
 */
function ws_assist_reply_text($message_id)
{
    $message = ws_message((int) $message_id);

    return is_array($message) && ((int) $message['deleted_at'] === 0) ? mb_substr((string) $message['body'], 0, WS_ASSIST_REPLY_CHARS) : '';
}

/**
 * The proposals of a further request take the place of the ones pending
 * for the same records: those are dismissed, "Replaced".
 *
 * @param array $job
 * @param array $row the request answered
 */
function ws_assist_replace_older($job, $row)
{
    $chain = pg_schema_has('ws_ai_changes', 'chain_id') ? ', chain_id' : '';
    $new = (array) db_items("SELECT id, record_type, record_id, action, fields" . $chain . " FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND request_id = '" . (int) $row['id'] . "'");

    if (empty($new) || ((int) $row['message_id'] <= 0)) {
        return;
    }

    $pending = (array) db_items("SELECT id, record_type, record_id, action, status, fields" . $chain . " FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'pending'");

    foreach (ws_assist_replaced_ids($pending, $new) as $id) {
        db_q("UPDATE ws_ai_changes SET status = 'dismissed', error = ?, decided_at = ? WHERE id = ? AND status = 'pending'", array(lang('Replaced'), time(), $id));
        ws_assist_log((int) $job['id'], 'decided', array('change' => $id, 'status' => 'replaced'));
    }
}

/**
 * A further request answered (from ws_assist_answered()): an answer's item
 * keeps the assistant's sentence unless it proposed; a reply's answer is
 * written under the card. The job then waits or ends as before.
 *
 * @param array  $row
 * @param array  $job
 * @param string $text the answer, the asker's tag taken off
 * @return bool whether the request was a further one
 */
function ws_assist_followup_answered($row, $job, $text)
{
    $kind = ws_assist_followup_of($row);

    if ($kind === '') {
        return false;
    }

    if ($kind === 'answer') {
        ws_assist_item_done(ws_assist_request_item($row), 'nothing', ws_assist_two_sentences($text));
    } elseif (empty(ws_assist_finishing()['again']) || ((int) $row['reply_message_id'] === (int) $job['message_id'])) {
        // In a finish run again: only where the cut run posted none.
        $posted = ws_assist_reply_words($job, (int) $row['message_id'], ($text !== '') ? $text : lang('The assistant read the reply.'));

        if ($posted > 0) {
            db("UPDATE ws_ai_requests SET reply_message_id = '" . $posted . "' WHERE id = '" . (int) $row['id'] . "'");
        }
    }

    ws_assist_card_touch((int) $job['id']);
    ws_assist_job_settle((int) $job['id']);

    return true;
}

/**
 * A further request failed (from ws_assist_request_failed()): its record
 * keeps the reason, a reply is answered with it; the job goes on waiting.
 *
 * @param array  $row
 * @param array  $job
 * @param string $reason
 * @return bool whether the request was a further one
 */
function ws_assist_followup_failed($row, $job, $reason)
{
    $kind = ws_assist_followup_of($row);

    if ($kind === '') {
        return false;
    }

    $item = ($kind === 'answer') ? ws_assist_request_item($row) : null;
    ws_assist_request_tokens($row);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');
    ws_assist_log((int) $job['id'], 'failed', array('error' => ws_fail_short($reason)), $item ? (int) $item['id'] : 0);

    if ($item) {
        db_q("UPDATE ws_assist_items SET status = 'failed', note = ?, finished_at = ? WHERE id = ?", array(ws_fail_short($reason, 500), time(), (int) $item['id']));
    } else {
        ws_assist_reply_words($job, (int) $row['message_id'], lang(array('string' => 'The assistant could not answer: {var:1}', 'vars' => (string) $reason)));
    }

    ws_assist_card_touch((int) $job['id']);
    ws_assist_job_settle((int) $job['id']);

    return true;
}

/**
 * An answer in the assistant's words under the card: a message where
 * everybody who reads the channel may be told it (assist_told.php), else a
 * sentence of the site's own, and the words stay with the job, whose card
 * shows them to whoever is.
 *
 * @param array  $job
 * @param int    $parent_id
 * @param string $text
 * @return int the message's id, 0 when none was written
 */
function ws_assist_reply_words($job, $parent_id, $text)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
    $job = ws_assist_job((int) $job['id']) ?: $job;
    $told = ws_assist_told_channel($job);

    ws_assist_config_change((int) $job['id'], function ($config) use ($told, $text) {
        return $told ? array_diff_key($config, array('reply_held' => 1)) : array('reply_held' => mb_substr((string) $text, 0, WS_ASSIST_REPLY_CHARS)) + $config;
    });

    return ws_assist_reply_post($job, $parent_id, $told ? $text : lang('The assistant answered. It read records not everyone here may open, so its answer is on the work card for those who may.'));
}

/**
 * Writes the assistant's words under its card, as a reply to a message,
 * the way the card itself is written (ws_assist_card_writer()).
 *
 * @param array  $job
 * @param int    $parent_id
 * @param string $text
 * @return int the message's id, 0 when none was written
 */
function ws_assist_reply_post($job, $parent_id, $text)
{
    $channel = ws_channel((int) $job['channel_id']);
    $writer = $channel ? ws_assist_card_writer($job, $channel, (string) $job['assistant']) : null;

    if (!$writer) {
        return 0;
    }

    $sent = ws_message_send($writer['writer'], $channel, mb_substr((string) $text, 0, WS_ASSIST_ANSWER_MAX), array('parent_id' => (int) $parent_id, 'app_id' => (int) $writer['app_id']));

    return $sent['ok'] ? (int) $sent['message_id'] : 0;
}
