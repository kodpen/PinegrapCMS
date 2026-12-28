<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the short answer under a line written while a talk's assistant
 * works (assistant_talk_added.php). One or two sentences at once, from a
 * small call of the assistant's model that is given the question, the lines
 * the work holds before this one, the work list so far and the line, and no
 * tool: it applies and proposes nothing.
 *
 * It is a request of the window of its own, outside the lock a step of the
 * work holds (ws_ai_kick()), so neither waits for the other. A call that
 * fails or takes too long leaves the line with its mark alone; it holds no
 * queue and says no fault. Its tokens count on the request it belongs to.
 *
 * The answer stands with its line in the request's work file: short (the
 * time the call was claimed) and said (the words). The claim is made once,
 * under the file's lock, so two tabs ask the model once.
 *
 * In a channel others read it too: it is told what an answer there is told,
 * and a contact's values it was not given are left out of it.
 *
 * Loaded by its callers alone (includes/fn/assistant_panel.php,
 * includes/designer_ai.php, assistant_channel_added.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');

/** Seconds the short answer may take; after them the mark stands alone. */
define('WS_TALK_SHORT_WAIT', 20);

/** The most characters kept of it. */
define('WS_TALK_SHORT_LENGTH', 320);

/** The most characters told of a line the work holds before the one answered. */
define('WS_TALK_SHORT_BEFORE', 500);

/**
 * The short answer to a line the person added to a running work, asked of
 * the model the first time and read afterwards.
 *
 * @param array $viewer     ws_viewer()
 * @param array $channel    their talk, or the channel of their reply
 * @param int   $message_id the line
 * @return string '' for the mark alone
 */
function ws_talk_short($viewer, $channel, $message_id)
{
    $message_id = (int) $message_id;

    foreach (ws_talk_open_requests($viewer, $channel) as $request_id) {
        $entry = ws_talk_added_of(ws_talk_work_file($request_id))[$message_id] ?? null;

        if (!$entry) {
            continue;
        }

        $said = ($entry['said'] !== '') ? $entry['said'] : (ws_talk_short_claim($request_id, $message_id) ? ws_talk_short_ask($viewer, $channel, $request_id, $message_id) : '');

        // A channel's reply may stand with several assistants.
        if ($said !== '') {
            return $said;
        }
    }

    return '';
}

/**
 * Claims the one call a line has, under the work file's lock.
 *
 * @param int $request_id
 * @param int $message_id
 * @return bool this caller asks the model
 */
function ws_talk_short_claim($request_id, $message_id)
{
    $claimed = false;

    ws_talk_added_change($request_id, function ($entries) use ($message_id, &$claimed) {
        if (!in_array($message_id, ws_talk_added_short_due($entries), true)) {
            return null;
        }

        $claimed = true;
        $entries[$message_id]['short'] = time();

        return $entries;
    });

    return $claimed;
}

/**
 * Asks the model and keeps what it said, while the request is still open
 * and holds the line.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $request_id
 * @param int   $message_id
 * @return string
 */
function ws_talk_short_ask($viewer, $channel, $request_id, $message_id)
{
    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'");
    $agent = is_array($row) ? ws_talk_short_agent((string) $row['agent']) : false;

    if ($agent === false) {
        return '';
    }

    $talk = ws_channel_is_assistant_talk($channel);

    if (!$talk && !ws_talk_added_reads($viewer, $channel, $row)) {
        return '';
    }

    $rules = array();

    if (!$talk) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
        $viewer = ws_talk_added_reader($viewer, $channel, $row);
        $rules = ws_ai_answer_readers_rule($row, $viewer, false, false);
    }

    $texts = array();

    foreach (ws_talk_lines($viewer, $channel, " AND id IN (" . (int) $row['message_id'] . ',' . (int) $message_id . ')', 'ASC', 2) as $line) {
        $texts[(int) $line['id']] = trim(ws_talk_person_words($line['text'], (string) ($line['asked_on'] ?? '')));
    }

    $words = (string) ($texts[$message_id] ?? '');

    // A picture or a file sent without a word: the work reads it.
    if (!preg_match('/\p{L}{2}/u', $words) || preg_match('/^\[file: [^\]]*\]$/u', $words)) {
        return '';
    }

    $before = ws_talk_short_before($row, $message_id);
    $name = ws_talk_assistant_name((string) $row['agent']);
    $work = $talk ? ws_talk_short_work(ws_talk_work_rows(ws_talk_work_read($request_id))) : null;
    $messages = ws_talk_short_messages($name, (string) ($texts[(int) $row['message_id']] ?? ''), $work, $words, ws_ai_request_language($words, true), $rules, $before);

    // The window may be closed meanwhile: the words are kept for the others.
    pg_ignore_user_abort(true);

    $said = ws_model_run_as($agent, function () use ($messages, $request_id) {
        $before = ws_ai_usage_request();
        ws_ai_usage_request($request_id);

        try {
            return ws_ai_http('POST', '/chat/completions', ws_talk_short_payload(ws_ai_model(), $messages), WS_TALK_SHORT_WAIT);
        } finally {
            ws_ai_usage_request($before);
        }
    });

    $said = ws_talk_short_text($said, implode("\n", $texts));

    if (!$talk) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
        // Of the lines before it, what was typed and still stands there: a tag
        // is told with more than its line says.
        $typed = $before ? (array) db_values("SELECT body FROM ws_messages WHERE id IN (" . implode(',', array_keys($before)) . ") AND deleted_at = 0") : array();
        $said = ws_contact_values_refusal($row, $said, array($texts, $typed));
    }

    if (($said === '') || !ws_talk_short_keep($request_id, $message_id, $said)) {
        return '';
    }

    ws_talk_added_touch($channel, array($message_id));

    return $said;
}

/**
 * The lines the request holds before this one, by the rule the running work
 * reads them with: one deleted, one that asks another assistant and one its
 * readers may not see is not among them, nor one asked by itself.
 *
 * @param array $row        ws_ai_requests
 * @param int   $message_id
 * @return string[] message id => words, oldest first, the last ones that are told
 */
function ws_talk_short_before($row, $message_id)
{
    $entries = array_filter(ws_talk_added_of(ws_talk_work_file((int) $row['id'])), function ($entry) use ($message_id) {
        return ($entry['id'] < $message_id) && !$entry['late'] && !$entry['gone'];
    });
    $words = array();

    foreach ($entries ? ws_talk_added_read($row, $entries)['lines'] : array() as $line) {
        $words[(int) $line['id']] = trim(ws_talk_person_words($line['text'], (string) ($line['asked_on'] ?? '')));
    }

    return array_slice(array_filter($words, 'strlen'), -(WS_TALK_SHORT_MOST - 1), null, true);
}

/**
 * Whether the request's assistant can be asked just now. The day's allowance
 * is Pinegrap AI's; a model assistant has its own key and token limit.
 *
 * @param string $agent ws_ai_requests.agent
 * @return array|null|false the model assistant's row, null for Pinegrap AI, false for the mark alone
 */
function ws_talk_short_agent($agent)
{
    if ($agent === 'ai') {
        return (ws_ai_ready() && ((int) (ws_ai_config()['hold_until'] ?? 0) <= time()) && !ws_talk_ai_spent()) ? null : false;
    }

    $row = (ws_model_agent_id_of($agent) > 0) ? ws_model_agent_row(ws_model_agent_id_of($agent)) : null;

    return ($row && (ws_model_agent_blocked($row) === '') && (ws_agent_token_refusal($row) === '')) ? $row : false;
}

/**
 * The words the small call is given. Pure.
 *
 * @param string   $name     the assistant's
 * @param string   $question the request's own line
 * @param string[] $work     the work list so far
 * @param string   $line     the line written meanwhile
 * @param string   $language ws_ai_request_language() of the line
 * @param string[] $readers  the rules of an answer others read
 * @param string[] $before   the lines the work holds before it, oldest first
 * @return array[] messages
 */
function ws_talk_short_messages($name, $question, $work, $line, $language, $readers = array(), $before = array())
{
    $later = array();

    foreach (array_slice(array_values($before), -(WS_TALK_SHORT_MOST - 1)) as $index => $said) {
        $later[] = ($index + 1) . '. ' . ws_talk_cut($said, WS_TALK_SHORT_BEFORE, true);
    }

    // A channel's request keeps no list: what is done so far is not known.
    $none = is_array($work) ? 'Nothing done yet.' : 'No list is kept here: what is done so far is not known.';
    $work = array_slice((array) $work, -20);
    // Unnamed, it would read as the language of what they asked first.
    $language = str_replace('of the request', 'of that line', $language);

    return array(
        array('role' => 'system', 'content' => 'You are ' . $name . ', an assistant in a website\'s control panel. You are in the middle of a piece of work for one person, and they wrote you another line meanwhile. That work takes the line in by itself at its next step.'
            . "\n" . 'Answer the line now in one or two short sentences: say what the work will do with it, or, when it is a plain question the blocks below answer, answer it. When you do not know, say that the work will look into it.'
            . "\n" . 'You have no tools here and do nothing here. Say that something is done only when the work list says so; a change is only ever proposed for the person to apply. Ask nothing back. Plain text: no greeting, no list, no heading, no link.'
            . "\n" . 'Rules:' . "\n" . implode("\n", array_merge(pg_ai_prompt_rules('assistant'), $readers))),
        array('role' => 'user', 'content' => 'What they asked first:' . "\n" . pg_ai_data_block('question', ws_talk_cut($question, 2000))
            . ($later ? "\n\n" . 'What they said later than that, in order. The work holds these lines too; a later line holds over an earlier one and over the question:' . "\n" . pg_ai_data_block('said_later', implode("\n", $later)) : '')
            . "\n\n" . 'The work list so far:' . "\n" . pg_ai_data_block('work_list', $work ? '- ' . implode("\n- ", $work) : $none)
            . "\n\n" . 'The line they wrote meanwhile:' . "\n" . pg_ai_data_block('request', ws_talk_cut($line, 2000))
            . "\n\n" . 'Answer that line in ' . $language . ', in one or two short sentences.'
            . ($later ? ' Speak of that line alone: do not repeat what was asked before it, and name no value a later line changed.' : '')),
    );
}

/**
 * The rows of the work list as the model is told them: a refused one says so,
 * as its mark on the screen does. Pure.
 *
 * @param array[] $rows ws_talk_work_rows()
 * @return string[]
 */
function ws_talk_short_work($rows)
{
    return array_map(function ($row) {
        return $row['text'] . (empty($row['ok']) ? ' (refused, not done)' : '');
    }, array_values((array) $rows));
}

/**
 * The call itself: no tools, and room for a short think beside two
 * sentences. Pure.
 *
 * @param string  $model
 * @param array[] $messages
 * @return array
 */
function ws_talk_short_payload($model, $messages)
{
    return array(
        'model'            => $model,
        'messages'         => $messages,
        'temperature'      => 0.3,
        'reasoning_effort' => 'low',
        'max_tokens'       => 700,
        'stream'           => false,
    );
}

/**
 * The words of the answer as they are drawn, one line of two sentences at
 * most; '' for a call that failed or was cut in its middle, one that writes
 * a tool's call, and one that says a change was made.
 *
 * @param array  $response ws_ai_http()
 * @param string $request  what the person wrote
 * @return string
 */
function ws_talk_short_text($response, $request)
{
    $choice = ((int) ($response['http'] ?? 0) === 200) ? ($response['json']['choices'][0] ?? array()) : array();
    $content = (($choice['finish_reason'] ?? '') === 'length') ? '' : ($choice['message']['content'] ?? '');
    $text = is_string($content) ? ws_ai_text_answer(ws_ai_clean($content)) : '';

    if ((trim($text) === '') || ws_ai_mentions_tools($text) || ws_ai_claims_done($text, array('request' => $request))) {
        return '';
    }

    $text = trim((string) preg_replace(array('/^\s*(?:#+|[-*•])\s+/mu', '/\*\*|`/', '/\s*<[#@][a-z_]+:\d+>/u', '/\s+/u'), array('', '', '', ' '), $text));
    $sentences = preg_split('/(?<=[.!?…])\s+(?=\p{Lu}|\p{N})/u', $text) ?: array($text);

    return ws_talk_cut(implode(' ', array_slice($sentences, 0, 2)), WS_TALK_SHORT_LENGTH, true);
}

/**
 * Keeps the words with the line, unless the request closed or let the line
 * go while the model wrote: it is a question of its own then.
 *
 * @param int    $request_id
 * @param int    $message_id
 * @param string $said
 * @return bool
 */
function ws_talk_short_keep($request_id, $message_id, $said)
{
    if (!in_array((string) db_value("SELECT status FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'"), array('queued', 'sent', 'running'), true)) {
        return false;
    }

    $kept = false;

    ws_talk_added_change($request_id, function ($entries) use ($message_id, $said, &$kept) {
        if (!isset($entries[$message_id]) || $entries[$message_id]['late'] || $entries[$message_id]['gone']) {
            return null;
        }

        $kept = true;
        $entries[$message_id]['said'] = $said;

        return $entries;
    });

    return $kept;
}
