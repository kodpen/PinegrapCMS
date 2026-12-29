<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a line a person writes in their talk while its assistant works.
 * It opens no request of its own: the open request takes it in at its next
 * step (ws_ai_step()), told as written while it was working, in order and
 * each once. A line that came after the last step was told is asked as an
 * ordinary question once the request is closed.
 *
 * Which lines wait and which were taken stands in the open request's work
 * file (assistant_talk_cards.php), key added: id (the line), taken, late,
 * gone (times, 0 for not), asked, and what the line was sent with: node (the
 * element selected in the Studio), page (1 when it was written in the
 * Studio), screen_view (the screen's text). short and said are the short
 * answer drawn under it (assistant_talk_short.php). Which of
 * them the conversation holds stands in the request's state (taken), saved
 * with the conversation itself, so a run cut between reading and answering
 * goes on with the lines it had, once.
 *
 * Only the asker's own lines are taken, those of their talk and their
 * replies in a channel (assistant_channel_added.php), read with their rights
 * now; no tool and no reach comes with one. Claude and an application work
 * outside the site and ask for their lines between their steps
 * (api_claude_added.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many lines one request takes in; the next one asks on its own. */
define('WS_TALK_ADDED_MOST', 20);

/** Seconds after which a late line whose asking was cut is asked again. */
define('WS_TALK_ADDED_ASK_AGAIN', 30);

/** How many lines of one request get a short answer (assistant_talk_short.php). */
define('WS_TALK_SHORT_MOST', 3);

/**
 * The lines a work file holds, each once, in the order they were written.
 * Pure.
 *
 * @param array $file ws_talk_work_file()
 * @return array[] line id => id, taken, late, gone, asked, page, node, screen_view, short, said
 */
function ws_talk_added_of($file)
{
    $out = array();

    foreach ((array) ($file['added'] ?? array()) as $entry) {
        $id = is_array($entry) ? (int) ($entry['id'] ?? 0) : 0;

        if (($id <= 0) || isset($out[$id])) {
            continue;
        }

        $out[$id] = array(
            'id'          => $id,
            'taken'       => (int) ($entry['taken'] ?? 0),
            'late'        => (int) ($entry['late'] ?? 0),
            'gone'        => (int) ($entry['gone'] ?? 0),
            'asked'       => empty($entry['asked']) ? 0 : 1,
            'page'        => empty($entry['page']) ? 0 : 1,
            'node'        => is_string($entry['node'] ?? null) ? $entry['node'] : '',
            'screen_view' => is_string($entry['screen_view'] ?? null) ? $entry['screen_view'] : '',
            'short'       => (int) ($entry['short'] ?? 0),
            'said'        => is_string($entry['said'] ?? null) ? $entry['said'] : '',
            'with'        => is_array($entry['with'] ?? null) ? $entry['with'] : array(),
        );
    }

    ksort($out);

    return $out;
}

/**
 * Changes some of the lines of a request's work file, under its lock.
 *
 * @param int      $request_id
 * @param callable $change entries (ws_talk_added_of()) => entries, null to write nothing
 * @return bool written
 */
function ws_talk_added_change($request_id, $change)
{
    return ws_talk_work_file_change((int) $request_id, function ($file) use ($change) {
        $entries = $change(ws_talk_added_of($file));

        if (!is_array($entries)) {
            return null;
        }

        $file['added'] = array_values(array_map('array_filter', $entries));

        return $file;
    });
}

/**
 * The lines the short answer was not asked for yet: of a request's first
 * WS_TALK_SHORT_MOST alone. Pure.
 *
 * @param array[] $entries ws_talk_added_of()
 * @return int[]
 */
function ws_talk_added_short_due($entries)
{
    return array_keys(array_filter(array_slice($entries, 0, WS_TALK_SHORT_MOST, true), function ($entry) {
        return !$entry['short'] && !$entry['late'] && !$entry['gone'];
    }));
}

/**
 * Keeps the line being sent apart: "Go on" under an answer makes a request
 * of its own, tied to its job, so its line joins no open one.
 *
 * @param bool|null $set
 * @return bool
 */
function ws_talk_added_apart($set = null)
{
    static $apart = false;

    if ($set !== null) {
        $apart = (bool) $set;
    }

    return $apart;
}

/**
 * The open request a line joins: the one that runs, else the oldest that
 * waits, asked by an earlier line of the talk. A flow's job, an MCP
 * server's request, a note's and a task's take none. With a page, only a
 * request about that page. Pure.
 *
 * @param array[] $rows       open requests of the talk and its assistant, oldest first
 * @param int     $message_id the line
 * @param int     $page_id    the Studio's page, 0 for a line written anywhere else
 * @return array|null
 */
function ws_talk_added_pick($rows, $message_id, $page_id = 0)
{
    $first = null;

    foreach ((array) $rows as $row) {
        $asked = (int) ($row['message_id'] ?? 0);

        if (($asked <= 0) || (((int) $message_id > 0) && ($asked >= (int) $message_id))
            || (((int) $page_id > 0) && ((int) ($row['page_id'] ?? 0) !== (int) $page_id))) {
            continue;
        }

        foreach (array('assist_job_id', 'mcp_server_id', 'note_id', 'task_id') as $column) {
            if ((int) ($row[$column] ?? 0) > 0) {
                continue 2;
            }
        }

        if (in_array((string) ($row['status'] ?? ''), array('sent', 'running'), true)) {
            return $row;
        }

        $first = $first ?: $row;
    }

    return $first;
}

/**
 * The open request of the talk a line may join now, or null.
 *
 * @param array  $viewer
 * @param array  $channel   the talk
 * @param string $assistant ai | claude | model:<id>
 * @param int    $message_id 0 before the line is written
 * @param int    $page_id   ws_talk_added_pick()
 * @return array|null ws_ai_requests
 */
function ws_talk_added_open($viewer, $channel, $assistant, $message_id = 0, $page_id = 0)
{
    if (ws_talk_added_apart() || !ws_channel_is_assistant_talk($channel)) {
        return null;
    }

    return ws_talk_added_pick((array) db_items("SELECT * FROM ws_ai_requests
        WHERE channel_id = '" . (int) $channel['id'] . "' AND requested_by = '" . (int) $viewer['id'] . "' AND agent = '" . e($assistant) . "'
            AND status IN ('queued', 'sent', 'running') ORDER BY id"), $message_id, $page_id);
}

/**
 * Gives a line to the open request of its talk instead of asking with it.
 * A line it already holds is not given twice. When the request closed
 * meanwhile the line is asked as an ordinary question
 * (ws_talk_added_settle()); when it was stopped, the caller asks it.
 *
 * @param array  $viewer     the line's writer
 * @param array  $channel    the talk
 * @param int    $message_id
 * @param string $assistant  ai | claude | model:<id>
 * @param int    $page_id    ws_talk_added_pick()
 * @param array  $with       node, the element selected in the Studio
 * @return int the request that has the line, 0 for none
 */
function ws_talk_added_join($viewer, $channel, $message_id, $assistant, $page_id = 0, $with = array())
{
    $message_id = (int) $message_id;
    $row = ($message_id > 0) ? ws_talk_added_open($viewer, $channel, $assistant, $message_id, $page_id) : null;

    return $row ? ws_talk_added_join_row($viewer, $channel, $message_id, $row, $page_id, $with) : 0;
}

/**
 * Keeps a line with the open request it was written to.
 *
 * @param array $viewer     the writer
 * @param array $channel
 * @param int   $message_id
 * @param array $row        ws_ai_requests, open
 * @param int   $page_id    as ws_talk_added_join()
 * @param array $with       as ws_talk_added_join()
 * @return int the request that took it, 0 for a line to ask
 */
function ws_talk_added_join_row($viewer, $channel, $message_id, $row, $page_id = 0, $with = array())
{
    $message_id = (int) $message_id;
    $line = ws_message($message_id);

    if (!is_array($line) || ((string) $line['sender_kind'] !== 'user') || ((int) $line['sender_id'] !== (int) $viewer['id'])
        || ((int) $line['channel_id'] !== (int) $channel['id']) || ((int) $line['deleted_at'] > 0) || ws_talk_added_unattended($line)) {
        return 0;
    }

    $request_id = (int) $row['id'];
    $held = false;
    ws_talk_added_change($request_id, function ($entries) use ($message_id, $page_id, $with, &$held) {
        if (isset($entries[$message_id])) {
            $held = true;

            return null;
        }

        if (count($entries) >= WS_TALK_ADDED_MOST) {
            return null;
        }

        $entries[$message_id] = array('id' => $message_id, 'page' => ((int) $page_id > 0) ? 1 : 0) + $with;

        return $entries;
    });

    // Read back: a file that could not be written leaves the line to ask.
    if (!$held && !isset(ws_talk_added_of(ws_talk_work_file($request_id))[$message_id])) {
        return 0;
    }

    $status = (string) db_value("SELECT status FROM ws_ai_requests WHERE id = '" . $request_id . "'");

    if (in_array($status, array('answered', 'failed'), true)) {
        ws_talk_added_settle($request_id);
    } elseif (!$held && ($status === 'cancelled')) {
        ws_talk_added_change($request_id, function ($entries) use ($message_id) {
            unset($entries[$message_id]);

            return $entries;
        });

        return 0;
    }

    ws_talk_added_touch($channel, array($message_id));

    return $request_id;
}

/**
 * The open screens of a channel draw its lines again. A talk's marks go to
 * its one reader by themselves (ws_talk_added_now()).
 *
 * @param array $channel
 * @param int[] $ids
 * @return void
 */
function ws_talk_added_touch($channel, $ids)
{
    if (!ws_channel_is_assistant_talk($channel)) {
        array_map('ws_message_touch', $ids);
    }
}

/**
 * Whether the asker's lines are still given to the assistant of a request.
 *
 * @param array|null $asker   ws_ai_viewer()
 * @param array|null $channel
 * @param array      $row     ws_ai_requests
 * @return bool
 */
function ws_talk_added_reads($asker, $channel, $row)
{
    if (!$asker || !is_array($channel)) {
        return false;
    }

    if (ws_channel_is_assistant_talk($channel)) {
        return ws_talk_asker_reads($asker, $channel);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_added.php');

    return ws_channel_added_reads($asker, $channel, (string) $row['agent']);
}

/**
 * The asker as the one who is told the lines may read: in a channel no more
 * than an answer others read may say, and over the API by the key's scopes,
 * as the request's brief.
 *
 * @param array $asker   ws_ai_viewer()
 * @param array $channel
 * @param array $row     ws_ai_requests
 * @return array
 */
function ws_talk_added_reader($asker, $channel, $row)
{
    $app = (strpos((string) $row['agent'], 'agent:') === 0);

    if (!$app && !ws_channel_is_assistant_talk($channel)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
        $asker = ws_ai_asker($row, $asker);
    }

    return ($app || ((string) $row['agent'] === 'claude')) ? ws_viewer_scoped($asker, ws_change_reader_scopes()) : $asker;
}

/**
 * A line written for the person by a schedule and not by their hand: it
 * asks on its own. Pure.
 *
 * @param array $line ws_messages
 * @return bool
 */
function ws_talk_added_unattended($line)
{
    return defined('WS_MESSAGE_UNATTENDED') && (strpos((string) ($line['asked_place'] ?? ''), WS_MESSAGE_UNATTENDED) === 0);
}

/**
 * The screen's text a line was sent with ("Watch my screen"), kept beside
 * it in the request that has it; a line with its own request keeps it there
 * (ws_talk_screen_view_keep()).
 *
 * @param array  $channel    the talk
 * @param int    $message_id
 * @param int    $user_id
 * @param string $text
 * @return void
 */
function ws_talk_added_screen_keep($channel, $message_id, $user_id, $text)
{
    if (is_string($text) && ($text !== '')) {
        ws_talk_added_held_keep((int) $channel['id'], (int) $message_id, (int) $user_id, array('screen_view' => $text));
    }
}

/**
 * Keeps fields of a line in the open request that holds it.
 *
 * @param int   $channel_id the talk
 * @param int   $message_id
 * @param int   $user_id
 * @param array $fields     screen_view, with; "with" is added to what is there
 * @return void
 */
function ws_talk_added_held_keep($channel_id, $message_id, $user_id, $fields)
{
    if ((int) $message_id <= 0) {
        return;
    }

    foreach ((array) db_values("SELECT id FROM ws_ai_requests WHERE channel_id = '" . (int) $channel_id . "' AND requested_by = '" . (int) $user_id . "'
        AND status IN ('queued', 'sent', 'running') ORDER BY id") as $id) {
        if (isset(ws_talk_added_of(ws_talk_work_file((int) $id))[$message_id])) {
            ws_talk_added_change((int) $id, function ($entries) use ($message_id, $fields) {
                if (!isset($entries[$message_id])) {
                    return null;
                }

                if (isset($fields['with'])) {
                    $fields['with'] += $entries[$message_id]['with'];
                }

                $entries[$message_id] = $fields + $entries[$message_id];

                return $entries;
            });

            return;
        }
    }
}

/**
 * What a line was sent with and only a request's work file holds: the open
 * canvas (canvas_asked) and "Think deeply" (think). It goes to the request
 * the line made; one that joined running work has none, and it is kept
 * beside the line for the question it may still become.
 *
 * @param int   $message_id
 * @param int   $user_id
 * @param array $with canvas_asked, think
 * @return void
 */
function ws_talk_added_with($message_id, $user_id, $with)
{
    if (((int) $message_id <= 0) || !$with) {
        return;
    }

    $own = (array) db_values("SELECT id FROM ws_ai_requests WHERE message_id = '" . (int) $message_id . "' AND requested_by = '" . (int) $user_id . "' AND status IN ('queued', 'sent')");

    foreach ($own as $id) {
        ws_talk_work_file_change((int) $id, function ($file) use ($with) {
            return $with + $file;
        });
    }

    // An agent tagged in the line has a request of it too.
    $line = ws_message((int) $message_id);

    if (is_array($line)) {
        ws_talk_added_held_keep((int) $line['channel_id'], (int) $message_id, (int) $user_id, array('with' => $with));
    }
}

/**
 * Before a step's call of the model: the lines written since the last one
 * go into the conversation as one message of the person. The request's file
 * is read first, so a request with none costs nothing. A line deleted
 * meanwhile, or from before a New conversation, is not told. A leave given
 * for the whole job ends here: it was given for the work as it was asked
 * then (ws_talk_leave_ended_by_line()).
 *
 * @param array $row   ws_ai_requests, running
 * @param array $state the conversation, by reference
 * @return int how many lines were taken in
 */
function ws_talk_added_take($row, &$state)
{
    $known = array_map('intval', (array) ($state['taken'] ?? array()));
    $waiting = array_filter(ws_talk_added_of(ws_talk_work_file((int) ($row['id'] ?? 0))), function ($entry) use ($known) {
        return !in_array($entry['id'], $known, true) && !$entry['late'] && !$entry['gone'];
    });

    if (!$waiting) {
        return 0;
    }

    $read = ws_talk_added_read($row, $waiting);
    $told = $read['told'];

    if ($told && !ws_talk_leave_ended_by_line($row)) {
        return 0;
    }

    if ((ws_talk_added_mark_taken((int) $row['id'], $told, $read['gone']) === null) || !$told) {
        return 0;
    }

    ws_talk_added_tell($read['asker'], $read['channel'], $read['lines'], $waiting, $state);
    $state['taken'] = array_merge($known, $told);
    ws_talk_added_answer_kept($state);
    ws_talk_added_touch($read['channel'], $told);

    return count($told);
}

/**
 * The asker's own lines among some of a request's, read with their rights
 * now, and those deleted or from before a New conversation. A line of
 * another channel or of anybody else is in neither.
 *
 * @param array   $row     ws_ai_requests
 * @param array[] $entries ws_talk_added_of(), at least one
 * @return array asker, channel, lines (ws_talk_lines(), oldest first), told (their ids), gone (ids)
 */
function ws_talk_added_read($row, $entries)
{
    $channel = ws_channel((int) $row['channel_id']);
    $asker = ws_ai_viewer((int) $row['requested_by']);
    $out = array('asker' => $asker, 'channel' => $channel, 'lines' => array(), 'told' => array(), 'gone' => array());

    if (!ws_talk_added_reads($asker, $channel, $row)) {
        return $out;
    }

    $elsewhere = array();

    if (!ws_channel_is_assistant_talk($channel)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_added.php');
        $elsewhere = ws_channel_added_elsewhere($channel, array_keys($entries), (string) $row['agent']);
        $entries = array_diff_key($entries, array_flip($elsewhere));

        if (!$entries) {
            return array('gone' => $elsewhere) + $out;
        }
    }

    $asker = ws_talk_added_reader($asker, $channel, $row);
    $out['asker'] = $asker;

    $out['lines'] = ws_talk_lines($asker, $channel, " AND id > '" . (int) $row['message_id'] . "' AND id IN (" . implode(',', array_keys($entries)) . ")
        AND sender_kind = 'user' AND sender_id = '" . (int) $asker['id'] . "'", 'ASC', count($entries));
    $out['told'] = array_map('intval', array_column($out['lines'], 'id'));
    $out['gone'] = array_merge($elsewhere, array_values(array_filter(array_diff(array_keys($entries), $out['told']), function ($id) {
        $line = ws_message($id);

        return is_array($line) && (((int) $line['deleted_at'] > 0) || ((int) $line['id'] <= ws_channel_floor((int) $line['channel_id'])));
    })));

    return $out;
}

/**
 * Marks lines taken and gone.
 *
 * @param int   $request_id
 * @param int[] $told
 * @param int[] $gone
 * @return int[]|null the lines this call marked taken, null when the file could not be written
 */
function ws_talk_added_mark_taken($request_id, $told, $gone)
{
    $new = array();

    if (!$told && !$gone) {
        return $new;
    }

    $now = time();
    $written = ws_talk_added_change($request_id, function ($entries) use ($told, $gone, $now, &$new) {
        $new = array();

        foreach (array('taken' => $told, 'gone' => $gone) as $key => $ids) {
            foreach ($ids as $id) {
                if (isset($entries[$id]) && empty($entries[$id][$key]) && empty($entries[$id]['late'])) {
                    $entries[$id][$key] = $now;

                    if ($key === 'taken') {
                        $new[] = (int) $id;
                    }
                }
            }
        }

        return $entries;
    });

    return $written ? $new : null;
}

/**
 * Whether a request's answer leaves a line of its asker unread: written
 * since then, never told to a step, not deleted. It may take back what the
 * answer proposes, so nothing of it is applied without asking.
 *
 * @param int $request_id
 * @param int $since a time; 0 for any line
 * @return bool
 */
function ws_talk_added_unread($request_id, $since = 0)
{
    foreach (ws_talk_added_of(ws_talk_work_file((int) $request_id)) as $id => $entry) {
        $line = ($entry['taken'] || $entry['gone']) ? null : ws_message($id);

        if (is_array($line) && ((int) $line['deleted_at'] === 0) && ((int) $line['created_at'] >= (int) $since)) {
            return true;
        }
    }

    return false;
}

/**
 * A request claimed again, by a run that knows nothing of the one before:
 * the lines that one took are told anew.
 *
 * @param int $request_id
 * @return void
 */
function ws_talk_added_again($request_id)
{
    if (!array_filter(array_column(ws_talk_added_of(ws_talk_work_file((int) $request_id)), 'taken'))) {
        return;
    }

    ws_talk_added_change((int) $request_id, function ($entries) {
        foreach ($entries as $id => $entry) {
            if (!$entry['late'] && !$entry['gone']) {
                $entries[$id]['taken'] = 0;
            }
        }

        return $entries;
    });
}

/**
 * Puts the lines into the conversation: their words, what each replies to,
 * its files, the canvas and the screen it was sent with, and its pictures.
 *
 * @param array   $asker
 * @param array   $channel the talk
 * @param array[] $lines   ws_talk_lines(), oldest first
 * @param array[] $entries ws_talk_added_of()
 * @param array   $state   by reference
 * @return void
 */
function ws_talk_added_tell($asker, $channel, $lines, $entries, &$state)
{
    $texts = array();
    $files = array();
    $asked = array();

    foreach ($lines as $line) {
        $message = ws_message($line['id']);
        // Notes pinned on a canvas are the person's words too.
        $notes = function_exists('ws_talk_canvas_notes_of_line') ? array_column(ws_talk_canvas_notes_of_line((int) $line['id']), 'text') : array();
        $parts = ws_talk_added_line_parts($asker, $channel, $message, $entries[$line['id']] ?? array());

        if (function_exists('ws_ai_images_for_request')) {
            $pictures = ws_talk_added_pictures($asker, $message, (string) $line['text'], WS_AI_IMAGE_MAX - ws_ai_images_count($state) - count($files));
            $parts = array_merge($parts, $pictures['lines']);
            $files = array_merge($files, $pictures['files']);
        }

        $said = (string) ($entries[$line['id']]['said'] ?? '');

        if ($said !== '') {
            $parts[] = 'You answered them at once, before your work took the line in; keep to it, or say in your answer what turned out otherwise:';
            $parts[] = pg_ai_data_block('answered_at_once', $said);
        }

        $texts[] = ws_talk_added_line_told($line, $parts);
        $words = trim(ws_talk_person_words($line['text'], (string) ($line['asked_on'] ?? '')) . "\n" . implode("\n", $notes));
        $asked[] = trim($line['text'] . "\n" . implode("\n", $notes));

        // The answer follows the words written last; a line without words
        // (a picture) leaves the language as it is.
        if (preg_match('/\p{L}{2}/u', $words) && !preg_match('/^\s*\[file: [^\]]*\]\s*$/u', $words)) {
            $state['language'] = str_replace('of the request', 'of the line they wrote last', ws_ai_request_language($words, true));
        }
    }

    $told = ws_talk_added_told($texts) . "\n\n" . 'Answer in ' . ($state['language'] ?? 'the language of the request') . '.';
    $state['messages'][] = array('role' => 'user', 'content' => $told);

    if ($files) {
        $state['images'][] = array('at' => count($state['messages']) - 1, 'files' => $files);
    }

    // The tools offered follow the words asked, and a record the person
    // names may be proposed for, as with the question itself.
    $state['request'] = trim((string) ($state['request'] ?? '') . "\n" . implode("\n", $asked));
    ws_ai_seen_add($state, $told);
    ws_ai_tw_seen($state, $told);
}

/**
 * What a line came with, as the brief of a question tells it.
 *
 * @param array $asker
 * @param array $channel
 * @param array $message ws_message()
 * @param array $entry   node, screen_view
 * @param bool  $routes  told to Claude: every file, with the route that reads it
 * @return string[]
 */
function ws_talk_added_line_parts($asker, $channel, $message, $entry, $routes = false)
{
    $parts = array();
    // In a channel it stands under the question it adds to.
    $replied = ws_channel_is_assistant_talk($channel) ? ws_talk_reply_told(ws_talk_reply_line($asker, $channel, $message)) : '';

    if ($replied !== '') {
        $parts[] = 'It replies to this earlier line of the talk:';
        $parts[] = pg_ai_data_block('replying_to', $replied);
    }

    $group = ws_file_group_rows($message);
    $files = $routes ? ws_file_group_files($message, $group) : ws_ai_files_to_read($message, $group);

    if ($files) {
        $parts = array_merge($parts, ws_file_group_brief_lines($files, $routes));
    }

    if ((string) ($entry['node'] ?? '') !== '') {
        $parts[] = 'The element selected on the page when they wrote it: ' . $entry['node'] . '.';
    }

    if (function_exists('ws_talk_canvas_line_parts')) {
        $picture = !$routes && function_exists('ws_ai_images_canvas') && (ws_ai_images_canvas($asker, $message) !== null);
        $parts = array_merge($parts, ws_talk_canvas_line_parts((int) $message['id'], $picture));
    }

    return function_exists('ws_talk_screen_view_told') ? array_merge($parts, ws_talk_screen_view_told((string) ($entry['screen_view'] ?? ''), !empty($entry['page']))) : $parts;
}

/**
 * The pictures of a line: what is said of them and the files to show, as
 * ws_ai_images_start() picks a question's.
 *
 * @param array  $asker
 * @param array  $message
 * @param string $text
 * @param int    $room how many more the conversation takes
 * @return array lines, files
 */
function ws_talk_added_pictures($asker, $message, $text, $room)
{
    $room = max(0, (int) $room);
    $canvas = ($room > 0) ? ws_ai_images_canvas($asker, $message) : null;
    $room -= $canvas ? 1 : 0;
    $screen = ($room > 0) ? ws_ai_images_screen($asker, $message) : array('file' => null, 'line' => '');
    $room -= $screen['file'] ? 1 : 0;
    $picked = ws_ai_images_for_request($asker, $message, $text, $room);

    return array(
        'lines' => array_merge(($screen['line'] !== '') ? array($screen['line']) : array(), ws_ai_images_lines($picked)),
        'files' => array_merge($canvas ? array($canvas) : array(), $screen['file'] ? array($screen['file']) : array(), ws_ai_images_kept($picked['shown'])),
    );
}

/**
 * One line as the conversation tells it. Pure.
 *
 * @param array    $line  ws_talk_lines()
 * @param string[] $parts ws_talk_added_line_parts()
 * @return string
 */
function ws_talk_added_line_told($line, $parts = array())
{
    return 'Line ' . (int) $line['id'] . ' · ' . date('Y-m-d H:i', (int) $line['created_at'])
        . (((string) ($line['place'] ?? '') !== '') ? ' · asked on: ' . ws_talk_cut($line['place'], 120, true) : '')
        . "\n" . (string) $line['text'] . ($parts ? "\n" . implode("\n", $parts) : '');
}

/**
 * The message the lines of a step make. Pure.
 *
 * @param string[] $texts ws_talk_added_line_told(), oldest first
 * @return string
 */
function ws_talk_added_told($texts)
{
    return ((count($texts) > 1) ? 'Lines the person wrote while you were working, in the order they wrote them.' : 'A line the person wrote while you were working.')
        . ' Take it into the work you are doing now: it adds to their request or corrects it, and where it differs from what they said before, the newer words hold. What they asked before still has to be answered: answer every question, and when one has to be left out, say which. Where you answered at once only that something was not at hand, give the answer without a word on that. What you proposed already and it changes is proposed again, corrected.'
        . ' When it changes what you answer, say in your answer in a few words what you took in. When none of your tools here can do what it asks, say in your answer that it has to be asked again on its own.'
        . "\n\n" . implode("\n\n", $texts);
}

/**
 * Keeps the words of an answer sent back because it proposed nothing. Words
 * that say a change is done are not kept: nothing was changed.
 *
 * @param array  $state by reference
 * @param string $text
 * @return void
 */
function ws_talk_added_answer_hold(&$state, $text)
{
    if ((trim((string) $text) !== '') && !ws_ai_claims_done($text, $state)) {
        $state['answer_held'] = trim((string) $text);
    }
}

/**
 * After a line was told: the words held back stand before the next ones, and
 * the message that told the line says so.
 *
 * @param array $state by reference
 * @return void
 */
function ws_talk_added_answer_kept(&$state)
{
    if ((string) ($state['answer_held'] ?? '') !== '') {
        $state['answer_before'] = $state['answer_held'];
        unset($state['answer_held']);
    }

    if ((string) ($state['answer_before'] ?? '') !== '') {
        $state['messages'][count($state['messages']) - 1]['content'] .= ' Your answer sent back before is kept and goes in front of your next words, so write only what is new; call answer with before "replaced" to leave it out.';
    }
}

/**
 * An answer with the words kept from before a line in front of it, unless it
 * says that it takes their place or says them itself. Pure.
 *
 * @param string $text
 * @param array  $state
 * @return string
 */
function ws_talk_added_answer_whole($text, $state)
{
    $before = (string) ($state['answer_before'] ?? '');

    if (($before === '') || (($state['answer_args']['before'] ?? '') === 'replaced')) {
        return $text;
    }

    if (trim((string) $text) === '') {
        return $before;
    }

    $words = function ($said) {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower((string) $said, 'UTF-8'), $found);

        return array_unique($found[0]);
    };
    $first = $words($before);

    // Few words are found again by chance.
    if ((mb_strpos($text, $before) !== false) || ((count($first) >= 8) && !array_diff($first, $words($text)))) {
        return $text;
    }

    return $before . "\n\n" . $text;
}

/**
 * The answer tool after a line was taken in: in the Studio its words are for
 * every question, not for the proposal alone, and where words are kept from
 * before the line it is asked whether they still stand. Pure.
 *
 * @param array $tools
 * @param array $state
 * @return array
 */
function ws_talk_added_answer_tool($tools, $state)
{
    $kept = ((string) ($state['answer_before'] ?? '') !== '');

    if (empty($state['taken']) || (!$kept && empty($state['design']))) {
        return $tools;
    }

    foreach ($tools as $i => $tool) {
        if (($tool['function']['name'] ?? '') !== 'answer') {
            continue;
        }

        $parameters = $tool['function']['parameters'];
        $properties = (array) $parameters['properties'];

        if (!empty($state['design'])) {
            $properties['text'] = array('type' => 'string', 'description' => 'The answer in the language of the request, as the person will read it: every question they asked, and in a sentence or two what the proposal changes, if any. No code, HTML, CSS, element ids or tool calls.');
        }

        if ($kept) {
            $properties['before'] = array('type' => 'string', 'enum' => array('keep', 'replaced'), 'description' => 'Your answer sent back before their last line: keep puts it in front of text, which then holds only what is new; replaced leaves it out, when text answers all of it anew or it no longer holds.');
            $parameters['required'] = array_values(array_unique(array_merge((array) ($parameters['required'] ?? array()), array('before'))));
        }

        $parameters['properties'] = (object) $properties;
        $tools[$i]['function']['parameters'] = $parameters;
    }

    return $tools;
}

/**
 * After a request closed: its lines that no step told are asked as ordinary
 * questions, answered next. Only of an answered or a failed request: what
 * was stopped asks nobody. Each line is claimed under the file's lock, so
 * two readers never ask it twice; one whose asking was cut is asked again
 * after WS_TALK_ADDED_ASK_AGAIN, unless it has its request.
 *
 * @param int $request_id
 * @return int how many lines were asked
 */
function ws_talk_added_settle($request_id)
{
    $request_id = (int) $request_id;
    $now = time();
    $due = function ($entry) use ($now) {
        return !$entry['taken'] && !$entry['gone'] && !$entry['asked'] && (!$entry['late'] || ($entry['late'] <= $now - WS_TALK_ADDED_ASK_AGAIN));
    };

    if (!array_filter(ws_talk_added_of(ws_talk_work_file($request_id)), $due)) {
        return 0;
    }

    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . $request_id . "'");

    if (!is_array($row) || !in_array((string) $row['status'], array('answered', 'failed'), true)) {
        return 0;
    }

    $claimed = array();
    ws_talk_added_change($request_id, function ($entries) use ($due, $now, &$claimed) {
        $claimed = array_filter($entries, $due);

        foreach ($claimed as $id => $entry) {
            $entries[$id]['late'] = $now;
        }

        return $claimed ? $entries : null;
    });

    if (!$claimed) {
        return 0;
    }

    $channel = ws_channel((int) $row['channel_id']);
    $asker = ws_ai_viewer((int) $row['requested_by']);
    $asked = 0;

    if (ws_talk_added_reads($asker, $channel, $row)) {
        foreach ($claimed as $id => $entry) {
            $answer = ws_talk_added_ask($asker, $channel, $entry, $row);

            // Refused, with the line that says why: the others would be too.
            if ($answer === 'refused') {
                break;
            }

            $asked += ($answer === 'asked') ? 1 : 0;
        }
    }

    ws_talk_added_change($request_id, function ($entries) use ($claimed) {
        foreach (array_keys($claimed) as $id) {
            if (isset($entries[$id])) {
                $entries[$id]['asked'] = 1;
                unset($entries[$id]['with']);
            }
        }

        return $entries;
    });

    if (is_array($channel)) {
        ws_talk_added_touch($channel, array_keys($claimed));
    }

    return $asked;
}

/**
 * Asks one late line as the question it would have been.
 *
 * @param array $asker
 * @param array $channel the talk
 * @param array $entry   ws_talk_added_of()
 * @param array $row     the request it came too late for
 * @return string asked | refused | none (deleted, cleared away or asked already)
 */
function ws_talk_added_ask($asker, $channel, $entry, $row)
{
    $line = ws_message($entry['id']);

    if (!is_array($line) || ((int) $line['deleted_at'] > 0) || ((int) $line['id'] <= ws_channel_floor((int) $channel['id']))) {
        return 'none';
    }

    if (!ws_channel_is_assistant_talk($channel)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_added.php');

        return ws_channel_added_ask($asker, $channel, $line, $row);
    }

    if ((int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE message_id = '" . (int) $line['id'] . "'") > 0) {
        return 'none';
    }

    // Written in the Studio: asked about the same page.
    if ($entry['page'] && ((int) ($row['page_id'] ?? 0) > 0)) {
        return ws_talk_added_ask_page($asker, $channel, $line, $entry, $row);
    }

    if (ws_talk_ask($asker, $channel, (int) $line['id'], (string) $line['body']) === ws_message_asked_none()) {
        return 'refused';
    }

    if ($entry['screen_view'] !== '') {
        ws_talk_screen_view_keep((int) $line['id'], (int) $asker['id'], $entry['screen_view']);
        ws_talk_added_screen_keep($channel, (int) $line['id'], (int) $asker['id'], $entry['screen_view']);
    }

    // The open canvas it was written on, and how it was to be thought over.
    ws_talk_added_with((int) $line['id'], (int) $asker['id'], $entry['with']);
    ws_talk_added_plans_known($channel, (int) $line['id']);

    return 'asked';
}

/**
 * Asks a late line of the Studio's Assistant tab as the page request it
 * would have been, on the page as the closed request had it.
 *
 * @param array $asker
 * @param array $channel the talk
 * @param array $line    ws_messages
 * @param array $entry   ws_talk_added_of()
 * @param array $row     the closed request
 * @return string asked | refused
 */
function ws_talk_added_ask_page($asker, $channel, $line, $entry, $row)
{
    $user = pg_load_user_row((int) $asker['id']);
    // The later lines of the page go with the first one asked.
    $joined = ws_talk_added_join($asker, $channel, (int) $line['id'], (string) $row['agent'], (int) $row['page_id'], array('node' => $entry['node'], 'screen_view' => $entry['screen_view']));

    if ($joined > 0) {
        return 'asked';
    }

    if (!function_exists('pg_design_ai_ask')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    }

    $made = pg_design_ai_ask(is_array($user) ? $user : array(), array(
        'agent'     => (string) $row['agent'],
        'page_id'   => (int) $row['page_id'],
        'node_id'   => $entry['node'],
        'prompt'    => (string) $line['body'],
        'tree_json' => (string) $row['design_base'],
        // As it stood when the line was written; its frame is the line's own.
        'screen_view' => $entry['screen_view'],
    ), array('channel_id' => (int) $channel['id'], 'message_id' => (int) $line['id']));

    if (!$made['ok']) {
        ws_message_system($channel['id'], $made['error']);
    }

    return $made['ok'] ? 'asked' : 'refused';
}

/**
 * A late line's request in a talk whose conversation opened something of the
 * person's own (ws_ai_own_marks()) knows it too (ws_ai_own_plans_mark_read()). It reads none itself:
 * the switch "Read my plans" is of the person's session, and whoever carries
 * the queue may be somebody else.
 *
 * @param array $channel    the talk
 * @param int   $message_id
 * @return void
 */
function ws_talk_added_plans_known($channel, $message_id)
{
    if (!function_exists('ws_ai_own_plans_since')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');
    }

    foreach (ws_ai_own_marks() as $mark) {
        if (ws_ai_own_plans_since($channel, array($mark)) <= 0) {
            continue;
        }

        foreach ((array) db_values("SELECT id FROM ws_ai_requests WHERE message_id = '" . (int) $message_id . "' AND status IN ('queued', 'sent', 'running')") as $id) {
            ws_ai_own_plans_mark_read((int) $id, $mark);
        }
    }
}

/**
 * For a talk with no open request: the lines its newest request left, when
 * the process that closed it was cut before asking them.
 *
 * @param array $viewer
 * @param array $channel the talk
 * @return bool a line of it is still being asked
 */
function ws_talk_added_heal($viewer, $channel)
{
    $id = (int) db_value("SELECT id FROM ws_ai_requests WHERE channel_id = '" . (int) $channel['id'] . "' AND requested_by = '" . (int) $viewer['id'] . "' ORDER BY id DESC LIMIT 1");

    if ($id <= 0) {
        return false;
    }

    if (ws_talk_added_settle($id) > 0) {
        return true;
    }

    foreach (ws_talk_added_of(ws_talk_work_file($id)) as $entry) {
        if ($entry['late'] && !$entry['asked'] && ($entry['late'] > time() - WS_TALK_ADDED_ASK_AGAIN)) {
            return true;
        }
    }

    return false;
}

/**
 * ws_talk_open_requests() for a screen: with none open, the lines the last
 * one left are asked first, and count as open.
 *
 * @param array $viewer
 * @param array $channel the talk
 * @return int[] request ids; 0 for a line being asked just now
 */
function ws_talk_added_open_now($viewer, $channel)
{
    $open = ws_talk_open_requests($viewer, $channel);

    if ($open || !ws_talk_added_heal($viewer, $channel)) {
        return $open;
    }

    return ws_talk_open_requests($viewer, $channel) ?: array(0);
}

/**
 * A request asked again: the lines the first one held go with it, to be
 * told anew. Those asked as questions of their own stay so.
 *
 * @param int $from
 * @param int $to
 * @return void
 */
function ws_talk_added_carry($from, $to)
{
    $kept = array_filter(ws_talk_added_of(ws_talk_work_file((int) $from)), function ($entry) {
        return !$entry['late'] && !$entry['gone'];
    });

    if (!$kept) {
        return;
    }

    ws_talk_added_change((int) $to, function ($entries) use ($kept) {
        foreach ($kept as $id => $entry) {
            $entries[$id] = array('taken' => 0) + $entry;
        }

        return $entries;
    });
}

/**
 * What a line's mark says: waiting while its request is open and has not
 * told it, taken once it has, '' for none. Pure.
 *
 * @param array  $entry  ws_talk_added_of()
 * @param string $status the request's
 * @return string waiting | taken | ''
 */
function ws_talk_added_mark($entry, $status)
{
    if ($entry['late'] || $entry['gone']) {
        return '';
    }

    if ($entry['taken']) {
        return 'taken';
    }

    return in_array((string) $status, array('queued', 'sent', 'running'), true) ? 'waiting' : '';
}

/**
 * Which request has each of these lines: only lines with no request of
 * their own are looked for, in the talk's requests before them.
 *
 * @param int   $channel_id the talk
 * @param int[] $ids        lines its person wrote
 * @return array[] line id => entry (ws_talk_added_of()), status, to (the line that request answers)
 */
function ws_talk_added_requests($channel_id, $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));

    if (!$ids) {
        return array();
    }

    $rows = (array) db_items("SELECT id, message_id, status FROM ws_ai_requests
        WHERE channel_id = '" . (int) $channel_id . "' AND message_id > 0 AND message_id <= '" . max($ids) . "' ORDER BY id DESC LIMIT " . (2 * count($ids) + 10));
    $left = array_fill_keys(array_diff($ids, array_map('intval', array_column($rows, 'message_id'))), true);
    $out = array();

    foreach ($rows as $row) {
        if (!$left) {
            break;
        }

        foreach (array_intersect_key(ws_talk_added_of(ws_talk_work_file((int) $row['id'])), $left) as $id => $entry) {
            $out[$id] = array('entry' => $entry, 'status' => (string) $row['status'], 'to' => (int) $row['message_id']);
            unset($left[$id]);
        }
    }

    return $out;
}

/**
 * The marks of a page of lines: added (waiting | taken) on the person's own,
 * and the short answer under it (short).
 *
 * @param array[] $out        ws_talk_view_lines()'s lines
 * @param int     $channel_id the talk
 * @return array[]
 */
function ws_talk_added_marks($out, $channel_id)
{
    $mine = array_column(array_filter((array) $out, function ($line) {
        return !empty($line['mine']) && empty($line['quiet']);
    }), 'id');

    $held = ((int) $channel_id > 0) ? ws_talk_added_requests($channel_id, $mine) : array();

    return ws_talk_added_lines($out, array_map(function ($one) {
        return ws_talk_added_mark($one['entry'], $one['status']);
    }, $held), array_map(function ($one) {
        return $one['entry']['said'];
    }, $held));
}

/**
 * Sets the marks on the lines named. Pure.
 *
 * @param array[]  $out
 * @param string[] $marks line id => waiting | taken | ''
 * @param string[] $said  line id => the short answer, drawn with a mark
 * @return array[]
 */
function ws_talk_added_lines($out, $marks, $said = array())
{
    foreach ($out as $index => $line) {
        $mark = (string) ($marks[(int) ($line['id'] ?? 0)] ?? '');

        if ($mark !== '') {
            $out[$index]['added'] = $mark;
            $out[$index] += array_filter(array('short' => (string) ($said[(int) $line['id']] ?? '')));
        }
    }

    return $out;
}

/**
 * The marks as they stand now for the lines a screen has drawn already:
 * those of the talk's newest requests.
 *
 * @param array $viewer
 * @param array $channel the talk
 * @return array[] id, mark ('' takes a drawn one away); short (its short answer), due (1: the window asks for it)
 */
function ws_talk_added_now($viewer, $channel)
{
    $out = array();

    foreach (array_reverse((array) db_items("SELECT id, status, agent FROM ws_ai_requests WHERE channel_id = '" . (int) $channel['id'] . "' AND requested_by = '" . (int) $viewer['id'] . "'
        ORDER BY id DESC LIMIT 3")) as $row) {
        $entries = ws_talk_added_of(ws_talk_work_file((int) $row['id']));
        // Claude works outside the site: there is no model here to ask.
        $due = (((string) $row['agent'] !== 'claude') && in_array((string) $row['status'], array('queued', 'sent', 'running'), true)) ? ws_talk_added_short_due($entries) : array();

        foreach ($entries as $id => $entry) {
            $mark = ws_talk_added_mark($entry, (string) $row['status']);
            $out[$id] = array('id' => $id, 'mark' => $mark) + array_filter(array(
                'short' => ($mark !== '') ? $entry['said'] : '',
                'due'   => in_array($id, $due, true) ? 1 : 0,
            ));
        }
    }

    return array_values($out);
}

/**
 * The state a turn of the talk tells for a line that has no request of its
 * own, as ws_talk_turns() reads a request's. Pure.
 *
 * @param array $held ws_talk_added_requests()'s entry
 * @return array status, reply_message_id, error
 */
function ws_talk_added_turn($held)
{
    $mark = ws_talk_added_mark($held['entry'], $held['status']);

    if ($mark === 'waiting') {
        return array('status' => 'queued', 'reply_message_id' => 0, 'error' => '');
    }

    return array('status' => 'added', 'reply_message_id' => 0, 'error' => ($mark === 'taken')
        ? 'written while you were working on line ' . (int) $held['to'] . ' and taken into that work; its answer is there'
        : 'written while you were working on line ' . (int) $held['to'] . '; the work ended before you read it');
}
