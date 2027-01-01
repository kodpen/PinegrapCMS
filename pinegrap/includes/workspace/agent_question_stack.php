<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an agent question (agent_question.php) gives the
 * conversation beside its own box.
 *
 * The answer's line: the answer writes one system line into the question's
 * conversation, "<name> answered" with the question and the answer. It rings
 * and wakes nobody and is no decision of its own; ws_polls.result_message_id
 * holds its id. Its stored words are those of the moment; a reader's own
 * (their language, the records they may see) are put together when it is
 * drawn.
 *
 * The stack: the open agent questions of a channel and of its discussions
 * that wait for the reader, oldest first, for the cards above the message
 * box.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most questions the stack is given at once. */
define('WS_QUESTION_STACK_MAX', 20);

/** The most waiting questions the stack counts; past it the screen says 99+. */
define('WS_QUESTION_STACK_COUNT', 100);

/** The most letters of the question, and of the answer, in the answer's line. */
define('WS_QUESTION_LINE_TEXT', 160);

/* ---------------------------------------------------------------------------
   The answer's line
   --------------------------------------------------------------------------- */

/**
 * Words cut to a length on one line, a tag (<#task:5>) counted as one letter
 * and never cut in half. Pure.
 *
 * @param string $text
 * @param int    $length
 * @return string
 */
function ws_agent_question_line_cut($text, $length = WS_QUESTION_LINE_TEXT)
{
    $tags = array();

    // Each tag stands as one private-use letter while the words are cut.
    $text = preg_replace_callback('/<[@#][a-z_]+:[0-9]+>/', function ($match) use (&$tags) {
        $tags[] = $match[0];

        return "\u{E000}";
    }, str_replace("\u{E000}", '', (string) $text));

    return preg_replace_callback('/\x{E000}/u', function () use (&$tags) {
        return (string) array_shift($tags);
    }, ws_message_ref_cut($text, $length));
}

/**
 * The line's text: who answered, the question, the answer, each cut to one
 * line's length (the opened line has them whole). A question with no words
 * (a picture alone) leaves the answer. Pure but for lang().
 *
 * @param int    $user_id  who answered
 * @param string $question ws_agent_question_line_question()
 * @param string $answer   ws_agent_question_answer_text()
 * @return string
 */
function ws_agent_question_line_text($user_id, $question, $answer)
{
    $words = array_filter(array(ws_agent_question_line_cut($question), ws_agent_question_line_cut($answer)), 'strlen');

    return lang(array('string' => '{var:1} answered: {var:2}', 'vars' => array('<@user:' . (int) $user_id . '>', implode(' — ', $words))));
}

/**
 * The question as the line keeps it, for every reader of the conversation:
 * people by name, a message tag as its number, every other # tag kept as a
 * tag, so that each reader's own rights decide what it shows.
 *
 * @param array  $viewer
 * @param string $body the question's message
 * @return string
 */
function ws_agent_question_line_question($viewer, $body)
{
    $body = ws_message_refs_as_numbers($body);
    $tokens = ws_tokens($body);
    $people = array_values(array_filter($tokens, function ($token) {
        return $token['sigil'] === '@';
    }));

    return ws_plain_line($viewer, $body, ($people ? ws_refs_resolve($viewer, $people) : array()) + ws_plain_refs_kept_as_tags($tokens));
}

/**
 * Can a system line be the line of an answer? By its stored words alone: they
 * name a person and part who answered from the question with a colon, in every
 * language the panel ships. Most lines (joined, renamed, archived) do not, so
 * a page holding only those asks nothing. Pure.
 *
 * @param string $body ws_messages.body
 * @return bool
 */
function ws_agent_question_line_may_be($body)
{
    $words = preg_replace('/<[@#][a-z_]+:[0-9]+>/', '', (string) $body, -1, $tags);

    return ($tags > 0) && (strpos((string) $body, '<@user:') !== false) && (preg_match('/[:\x{FF1A}]/u', (string) $words) === 1);
}

/**
 * Writes the line of an answer. Called once, by the answer that settled the
 * question (ws_agent_question_settle()); a question deleted meanwhile gets
 * no line, as its words would come back with it.
 *
 * @param array $viewer who answered
 * @param array $poll   ws_polls row
 * @return int the line's message id, 0 when none was written
 */
function ws_agent_question_line_write($viewer, $poll)
{
    $poll_id = (int) $poll['id'];
    $message_id = (int) $poll['message_id'];
    $message = ws_message($message_id);

    if (!is_array($message) || ((int) $message['deleted_at'] > 0)) {
        return 0;
    }

    $line_id = (int) ws_message_system((int) $poll['channel_id'], ws_agent_question_line_text(
        (int) $viewer['id'],
        ws_agent_question_line_question($viewer, (string) $message['body']),
        ws_message_refs_as_numbers(ws_agent_question_answer_text(ws_agent_question_answer_of($poll_id)))
    ));

    if ($line_id <= 0) {
        return 0;
    }

    db("UPDATE ws_polls SET result_message_id = '" . $line_id . "' WHERE id = '" . $poll_id . "'");

    // Deleted while the line was written: the delete found no line to take.
    if ((int) db_value("SELECT deleted_at FROM ws_messages WHERE id = '" . $message_id . "'") > 0) {
        ws_agent_question_message_deleted($message_id);

        return 0;
    }

    return $line_id;
}

/**
 * The question's message was deleted: the answer's line, which repeats its
 * words, goes with it.
 *
 * @param int $message_id
 */
function ws_agent_question_message_deleted($message_id)
{
    if (!ws_interact_ready() || !ws_agent_question_ready()) {
        return;
    }

    $line_id = (int) db_value("SELECT result_message_id FROM ws_polls WHERE message_id = '" . (int) $message_id . "' AND agent_question = 1");

    if ($line_id > 0) {
        db("UPDATE ws_messages SET body = '', deleted_at = '" . time() . "' WHERE id = '" . $line_id . "' AND kind = 'system' AND deleted_at = 0");
        ws_message_touch($line_id);
    }
}

/**
 * The answer as the opened line shows it: each chosen option with its
 * description and picture, the "Other" row with the words written on it.
 * Pure.
 *
 * @param array[] $options  ws_poll_options rows: id, label, description, other, file_id
 * @param array[] $votes    ws_poll_votes rows: option_id, other_text
 * @param array[] $pictures ws_poll_pictures_map()
 * @return array[] label, description, text, picture (null for none)
 */
function ws_agent_question_line_answer($options, $votes, $pictures = array())
{
    $texts = array();

    foreach ((array) $votes as $vote) {
        $texts[(int) $vote['option_id']] = trim((string) ($vote['other_text'] ?? ''));
    }

    $out = array();

    foreach ((array) $options as $option) {
        if (isset($texts[(int) $option['id']])) {
            $out[] = array(
                'label'       => (string) $option['label'],
                'description' => (string) ($option['description'] ?? ''),
                'text'        => empty($option['other']) ? '' : $texts[(int) $option['id']],
                'picture'     => $pictures[(int) ($option['file_id'] ?? 0)] ?? null,
            );
        }
    }

    return $out;
}

/**
 * The words written on "Other" as this reader reads them, for the opened
 * line: a tag as they may see it, the line breaks kept.
 *
 * @param array  $viewer
 * @param string $text
 * @param array  $refs ws_refs_resolve() of the tags in it
 * @return string
 */
function ws_agent_question_line_words($viewer, $text, $refs)
{
    $lines = array_map(function ($line) use ($viewer, $refs) {
        return ws_plain_line($viewer, $line, $refs);
    }, explode("\n", (string) $text));

    return trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
}

/**
 * The answers' lines among some messages, as this reader reads them: the
 * line in their language and what the opened line shows, so that opening it
 * asks nothing.
 *
 * @param array   $viewer
 * @param array[] $rows ws_messages rows
 * @return array message id => body (the line's text), card (poll_id,
 *               message_id, by, asker, question, answer, answered_at)
 */
function ws_agent_question_lines_map($viewer, $rows)
{
    $ids = array();
    $channel_ids = array();
    $times = array();

    foreach ((array) $rows as $row) {
        if (((string) $row['kind'] === 'system') && ((int) $row['deleted_at'] === 0) && ws_agent_question_line_may_be($row['body'])) {
            $ids[] = (int) $row['id'];
            $channel_ids[] = (int) $row['channel_id'];
            $times[] = (int) $row['created_at'];
        }
    }

    if (empty($ids) || !ws_interact_ready() || !ws_agent_question_ready()) {
        return array();
    }

    // The line is written right after closed_at, so the index of a channel's
    // polls (channel_id, closed_at) reads only those answered in these times.
    $polls = (array) db_items("SELECT p.id, p.message_id, p.closed_at, p.closed_by, p.result_message_id, m.body, m.sender_kind, m.sender_id, m.created_at AS asked_at
        FROM ws_polls p
        INNER JOIN ws_messages m ON m.id = p.message_id AND m.deleted_at = 0
        WHERE " . ws_agent_question_channels_sql($channel_ids) . "
            AND p.closed_at BETWEEN '" . (min($times) - 3600) . "' AND '" . max($times) . "'
            AND p.agent_question = 1 AND p.result_message_id IN (" . implode(',', $ids) . ")");

    if (empty($polls)) {
        return array();
    }

    $poll_ids = implode(',', array_map(function ($poll) { return (int) $poll['id']; }, $polls));
    $parts = ws_poll_parts_ready();
    $options = array();
    $votes = array();
    $tokens = array();

    foreach ((array) db_items("SELECT id, poll_id, label" . ($parts ? ', description, other, file_id' : ", '' AS description, 0 AS other, 0 AS file_id") . "
        FROM ws_poll_options WHERE poll_id IN (" . $poll_ids . ") ORDER BY poll_id, sort, id") as $row) {
        $options[(int) $row['poll_id']][] = $row;
    }

    $voted = array();

    foreach ((array) db_items("SELECT poll_id, option_id, user_id" . ($parts ? ', other_text' : ", '' AS other_text") . ", created_at
        FROM ws_poll_votes WHERE poll_id IN (" . $poll_ids . ") ORDER BY created_at") as $row) {
        $votes[(int) $row['poll_id']][] = $row;
        $voted[(int) $row['option_id']] = true;
        $tokens = array_merge($tokens, ws_tokens((string) $row['other_text']));
    }

    foreach ($polls as $poll) {
        $tokens = array_merge($tokens, ws_tokens($poll['body']));
    }

    // The pictures of the chosen options; no query where they carry none.
    $file_ids = array();

    foreach ($options as $rows_of_poll) {
        foreach ($rows_of_poll as $row) {
            if (isset($voted[(int) $row['id']]) && ((int) $row['file_id'] > 0)) {
                $file_ids[] = (int) $row['file_id'];
            }
        }
    }

    $pictures = $file_ids ? ws_poll_pictures_map($file_ids) : array();
    $refs = $tokens ? ws_refs_resolve($viewer, $tokens) : array();
    $out = array();
    // Those asked through a person's OAuth connection: both are named.
    $asked = array_column(array_filter($polls, function ($poll) {
        return (string) $poll['sender_kind'] === 'user';
    }), 'message_id');
    $through = ($asked && ws_claude_sessions_ready()) ? array_column((array) db_items("SELECT id, sender_id, via_client_id FROM ws_messages
        WHERE via_client_id > 0 AND id IN (" . implode(',', array_map('intval', $asked)) . ")"), null, 'id') : array();

    foreach ($polls as $poll) {
        $poll_options = $options[(int) $poll['id']] ?? array();
        $poll_votes = $votes[(int) $poll['id']] ?? array();
        $answer = ws_agent_question_answer($poll_options, $poll_votes);
        $by = $answer['by'] ?: (int) $poll['closed_by'];
        $chosen = ws_agent_question_line_answer($poll_options, $poll_votes, $pictures);

        // The words on "Other" are a person's own: a tag in them reads as
        // the reader may see it.
        foreach ($chosen as $index => $row) {
            $chosen[$index]['text'] = ws_agent_question_line_words($viewer, $row['text'], $refs);
        }

        $out[(int) $poll['result_message_id']] = array(
            'body' => ws_agent_question_line_text($by, ws_agent_question_line_question($viewer, (string) $poll['body']), ws_message_refs_as_numbers(ws_agent_question_answer_text($answer))),
            'card' => array(
                'poll_id'     => (int) $poll['id'],
                'message_id'  => (int) $poll['message_id'],
                'by'          => array('id' => $by, 'name' => ws_person_name($by)),
                'asker'       => ((string) $poll['sender_kind'] === 'app') ? ws_app_sender((int) $poll['sender_id'], (int) $poll['asked_at']) : null,
                'question'    => ws_plain_text($viewer, (string) $poll['body'], $refs),
                'answer'      => $chosen,
                'answered_at' => (int) $poll['closed_at'],
            ),
        );

        if (isset($through[(int) $poll['message_id']])) {
            $out[(int) $poll['result_message_id']]['card']['asker'] = array('name' => ws_message_person_writer($through[(int) $poll['message_id']]));
        }
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The stack
   --------------------------------------------------------------------------- */

/**
 * Does a question ask this reader: mentioned by it, or an owner while none
 * of the people it mentions reads the conversation. The same answer as a
 * look for them among ws_question_asked_ids(), asking about the others only
 * when it turns on them. Pure.
 *
 * @param int      $me
 * @param int[]    $mentioned
 * @param int[]    $owners
 * @param callable $reads user id => a team member who reads the conversation
 * @return bool
 */
function ws_question_stack_asks($me, $mentioned, $owners, $reads)
{
    $me = (int) $me;
    $mentioned = array_unique(array_map('intval', (array) $mentioned));

    if (($me <= 0) || !$reads($me)) {
        return false;
    }

    if (in_array($me, $mentioned, true)) {
        return true;
    }

    if (!in_array($me, array_map('intval', (array) $owners), true)) {
        return false;
    }

    foreach ($mentioned as $user_id) {
        if (($user_id > 0) && $reads($user_id)) {
            return false;
        }
    }

    return true;
}

/**
 * The mark of a stack: it moves when a question joins or leaves it, or one
 * of them changes. Pure.
 *
 * @param array[] $rows id, touched_at, edited_at, body
 * @param bool    $more further questions wait past those counted
 * @return string
 */
function ws_question_stack_stamp($rows, $more = false)
{
    $parts = array($more ? 'more' : '');

    foreach ((array) $rows as $row) {
        $parts[] = (int) $row['id'] . ':' . (int) ($row['touched_at'] ?? 0) . ':' . (int) ($row['edited_at'] ?? 0) . ':' . md5((string) ($row['body'] ?? ''));
    }

    return md5(implode('|', $parts));
}

/**
 * The open agent questions of the channel and its discussions that wait for
 * this reader, oldest first, at most $limit of them.
 * Read page by page past those asked of others, each page with one query for
 * what its questions need, however many they are.
 *
 * @param array $viewer
 * @param array $channel not a discussion
 * @param int   $limit
 * @return array[] id, message_id, channel_id, body, touched_at, edited_at
 */
function ws_question_stack_rows($viewer, $channel, $limit)
{
    $me = (int) $viewer['id'];
    $channel_id = (int) $channel['id'];
    $places = array($channel_id);

    // The discussions the reader is in; the others are not theirs to read.
    if (function_exists('ws_threads_ready') && ws_threads_ready()) {
        $places = array_merge($places, array_map('intval', (array) db_values("SELECT t.channel_id FROM ws_threads t
            INNER JOIN ws_channel_members m ON m.channel_id = t.channel_id AND m.user_id = '" . $me . "'
            WHERE t.parent_channel_id = '" . $channel_id . "' AND t.closed_at = 0")));
    }

    $withdrawn = ws_poll_again_ready() ? ' AND p.withdrawn_at = 0' : '';
    // The channel is read already.
    $held = array('places' => array($channel_id => $channel));
    $hidden = array();
    $can_post = array();

    $fetch = function ($after_id, $page) use ($places, $withdrawn, $me, &$held, &$hidden) {
        $rows = (array) db_items("SELECT p.*, m.body, m.touched_at, m.edited_at FROM ws_polls p
            INNER JOIN ws_messages m ON m.id = p.message_id AND m.deleted_at = 0
            WHERE " . ws_agent_question_channels_sql($places) . " AND p.closed_at = 0 AND p.agent_question = 1" . $withdrawn . "
                AND p.id > '" . (int) $after_id . "'
            ORDER BY p.id
            LIMIT " . (int) $page);

        ws_question_departments_hold($rows, $held);
        $hidden = ws_message_hidden_ids($me, array_map(function ($row) { return (int) $row['message_id']; }, $rows));

        return $rows;
    };
    $keep = function ($row) use ($viewer, $me, &$held, &$hidden, &$can_post) {
        $place_id = (int) $row['channel_id'];

        if (isset($hidden[(int) $row['message_id']]) || ws_poll_in_past($row)) {
            return false;
        }

        if (!isset($can_post[$place_id])) {
            $can_post[$place_id] = ws_can_post_channel($viewer, ws_question_place($place_id, $held));
        }

        if (!$can_post[$place_id]) {
            return false;
        }

        // The owners are read only for a question that does not name the reader.
        $mentioned = ws_question_mentioned_ids(ws_tokens($row['body']), $held);
        $owners = in_array($me, $mentioned, true) ? array() : ws_question_owner_ids($place_id, $held);

        return ws_question_stack_asks($me, $mentioned, $owners, function ($user_id) use ($place_id, &$held) {
            return ws_question_reads($user_id, $place_id, $held);
        });
    };

    return ws_agent_questions_collect($fetch, $keep, $limit, 100);
}

/**
 * The cards over the message box on which an agent asks for a push door
 * (agent_door_ask.php), for a reader who may edit agents; null for everybody
 * else, for whom that file is not even loaded.
 *
 * @param array       $viewer
 * @param array       $channel
 * @param string|null $known the stamp the screen holds
 * @return array|null
 */
function ws_agent_door_asks_here($viewer, $channel, $known = null)
{
    if (((int) ($viewer['role'] ?? 3) !== 0) || ((int) ($viewer['guest_id'] ?? 0) !== 0) || ws_channel_is_thread($channel)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_ask.php');

    return ws_agent_door_asks($viewer, $channel, $known, time());
}

/**
 * The stack of a channel for this reader. null when it is still the one the
 * screen holds ($known), so a look that brings nothing costs its reading
 * alone.
 *
 * @param array       $viewer
 * @param array       $channel
 * @param string|null $known the stamp of the stack the screen holds
 * @return array|null stamp, total (all that wait, at most
 *                    WS_QUESTION_STACK_COUNT), more (some of them are past
 *                    the bound and not in items), items:
 *                    poll_id, message_id, channel_id, thread (id and title of
 *                    the discussion it was asked in, null in the channel),
 *                    message (ws_message_payloads(): poll and sender in it)
 */
function ws_question_stack($viewer, $channel, $known = null)
{
    $rows = array();

    // The discussion panel draws no stack: its questions wait in the channel's.
    if (((int) ($viewer['id'] ?? 0) > 0) && ((int) ($viewer['guest_id'] ?? 0) === 0) && is_array($channel) && !ws_channel_is_thread($channel)
        && ws_interact_ready() && ws_agent_question_ready() && ws_can_post_channel($viewer, $channel)) {
        $rows = ws_question_stack_rows($viewer, $channel, WS_QUESTION_STACK_COUNT);
    }

    $total = count($rows);
    $more = $total > WS_QUESTION_STACK_MAX;
    $stamp = ws_question_stack_stamp($rows, $total >= WS_QUESTION_STACK_COUNT);
    $rows = array_slice($rows, 0, WS_QUESTION_STACK_MAX);

    if (($known !== null) && ((string) $known === $stamp)) {
        return null;
    }

    $items = array();

    if (!empty($rows)) {
        $ids = array_map(function ($row) { return (int) $row['message_id']; }, $rows);
        $messages = array();

        foreach (ws_message_payloads($viewer, (array) db_items("SELECT * FROM ws_messages WHERE id IN (" . implode(',', $ids) . ")")) as $message) {
            $messages[(int) $message['id']] = $message;
        }

        $places = ws_channels_by_ids(array_map(function ($row) { return (int) $row['channel_id']; }, $rows));

        foreach ($rows as $row) {
            $message = $messages[(int) $row['message_id']] ?? null;
            $place = $places[(int) $row['channel_id']] ?? null;

            // Answered or deleted between the two reads: the next look tells.
            if (!$message || !$place || empty($message['poll']['can_answer'])) {
                $total--;
                continue;
            }

            $items[] = array(
                'poll_id'    => (int) $row['id'],
                'message_id' => (int) $row['message_id'],
                'channel_id' => (int) $row['channel_id'],
                'thread'     => ws_channel_is_thread($place) ? array('id' => (int) $place['id'], 'title' => (string) $place['name']) : null,
                'message'    => $message,
            );
        }
    }

    return array('stamp' => $stamp, 'total' => $total, 'more' => $more, 'items' => $items);
}

/**
 * The words the screen needs for the stack and the answers' lines.
 *
 * @return array
 */
function ws_question_stack_js_strings()
{
    return array(
        'qs_title'         => lang('Agent questions'),
        'qs_asks_you'      => ws_js_template('{var:1} asks you', 1),
        'qs_via'           => ws_js_template('{var:1} via {var:2}', 2),
        'qs_thread'        => ws_js_template('Discussion: {var:1}', 1),
        'qs_wait_one'      => lang('1 question waits for you'),
        'qs_wait'          => ws_js_template('{var:1} questions wait for you', 1),
        'qs_prev'          => lang('Previous question'),
        'qs_next'          => lang('Next question'),
        'qs_fold'          => lang('Fold the questions'),
        'qs_unfold'        => lang('Open the questions'),
        'qs_place'         => ws_js_template('Question {var:1} of {var:2}', 2),
        'qs_place_short'   => ws_js_template('{var:1} / {var:2}', 2),
        'qs_new'           => ws_js_template('{var:1} asks you a question: {var:2}', 2),
        'qs_choose_first'  => lang('Tick an answer first.'),
        'qs_open'          => lang('Open in the conversation'),
        'qs_left'          => lang('This question no longer waits for an answer.'),
        'qs_left_by'       => ws_js_template('{var:1} answered this question meanwhile.', 1),
        'qs_take_words'    => lang('Put my words in the message box'),
        // The answer's line in the conversation.
        'qs_answered'      => ws_js_template('{var:1} answered', 1),
        'qs_go'            => lang('Go to the question'),
        'qs_line_open'     => lang('Show the question and the answer'),
        'qs_asked'         => ws_js_template('{var:1} asked', 1),
        'qs_final'         => lang('The answer cannot be changed.'),
    );
}
