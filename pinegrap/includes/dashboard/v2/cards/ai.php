<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Assistant card. Connected (ws_claude_ready()): the proposals waiting
 * for the person (record changes they asked for, ws_ai_changes, and task
 * drafts from their requests, ws_ai_drafts) as chips opening each card, and
 * a box that gives Claude a job by posting "@Claude …" in a channel where
 * Claude may be asked; above them the daily digest Claude or Pinegrap AI
 * writes at the hour of its row (ws_digest_config()), when it is on and the
 * person reads its channel, or the line saying it is off for an
 * administrator. Not connected: a notice at the top
 * above the agent questions, the proposals and the chat while any of them
 * holds something; else what connecting brings, Connect Claude (Workspace
 * settings) and Connections (Application Access) for the people who may
 * open them, and the MCP note. While no application agent is active a
 * short note at the foot says what an agent is and where one is connected.
 *
 * Beside the job box a chat box talks with any assistant of ws_assistants()
 * that may be asked in a channel the person writes in: its messages are
 * Workspace messages, a reply chain under the first, and the answers are
 * read back with ws_sync.
 *
 * The job and the chat are posted through the Workspace's own ws_send
 * action, which checks the channel, the person and the assistant's limits
 * again; nothing here writes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * The proposal chips shown; the count says how many wait in all.
 */
if (!defined('PG_DASHBOARD_V2_AI_CHIPS')) {
    define('PG_DASHBOARD_V2_AI_CHIPS', 4);
}

/**
 * The longest chip text, in characters.
 */
if (!defined('PG_DASHBOARD_V2_AI_CHIP_TEXT')) {
    define('PG_DASHBOARD_V2_AI_CHIP_TEXT', 60);
}

/**
 * The longest agent question a chip takes, in characters: the chip wraps it
 * to two lines and cuts what is left with an ellipsis.
 */
if (!defined('PG_DASHBOARD_V2_AI_QUESTION_TEXT')) {
    define('PG_DASHBOARD_V2_AI_QUESTION_TEXT', 200);
}

/**
 * The longest job the box takes, in characters.
 */
if (!defined('PG_DASHBOARD_V2_AI_JOB_MAX')) {
    define('PG_DASHBOARD_V2_AI_JOB_MAX', 2000);
}

/**
 * A text cut to a chip's length on a word where it can be. Pure.
 *
 * @param string $text
 * @param int    $max
 * @return string
 */
function pg_dashboard_v2_ai_cut($text, $max = PG_DASHBOARD_V2_AI_CHIP_TEXT)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

    if (mb_strlen($text) <= $max) {
        return $text;
    }

    $cut = mb_substr($text, 0, $max - 1);
    $space = mb_strrpos($cut, ' ');

    if (($space !== false) && ($space > ($max / 2))) {
        $cut = mb_substr($cut, 0, $space);
    }

    return rtrim($cut, " ,.;:-") . '…';
}

/**
 * Where a proposal's card is: its message in the channel, or the task it was
 * proposed on. Pure.
 *
 * @param int $channel_id
 * @param int $message_id
 * @param int $task_id
 * @return string empty when it has neither
 */
function pg_dashboard_v2_ai_proposal_url($channel_id, $message_id, $task_id)
{
    if ((int) $channel_id > 0) {
        return 'workspace.php?' . http_build_query(array('channel' => (int) $channel_id, 'message' => (int) $message_id));
    }

    if ((int) $task_id > 0) {
        return 'workspace_tasks.php?task=' . (int) $task_id;
    }

    return '';
}

/**
 * What a proposed change is called on its chip: its reason, else the kind
 * of record and what is done to it. Pure.
 *
 * @param array $change record_type, action, reason
 * @param array $types  ws_change_types()
 * @return string
 */
function pg_dashboard_v2_ai_change_title($change, $types)
{
    $reason = trim((string) ($change['reason'] ?? ''));

    if ($reason !== '') {
        return $reason;
    }

    $type = (string) ($change['record_type'] ?? '');
    $label = (string) ($types[$type]['label'] ?? $type);

    switch ((string) ($change['action'] ?? 'update')) {
        case 'create':
            return lang(array('string' => 'New {var:1}', 'vars' => $label));
        case 'delete':
            return lang(array('string' => 'Delete {var:1}', 'vars' => $label));
    }

    return lang(array('string' => 'Update {var:1}', 'vars' => $label));
}

/**
 * A proposal as a chip: "Task: …" or "Change: …", the newest first. Pure.
 *
 * @param string $kind  task or change
 * @param string $title
 * @param string $url
 * @param int    $time  when it was proposed
 * @return array kind, text, url, time
 */
function pg_dashboard_v2_ai_chip($kind, $title, $url, $time)
{
    $kind = ($kind === 'task') ? 'task' : 'change';
    $prefix = ($kind === 'task') ? lang('Task') : lang('Change');

    return array(
        'kind' => $kind,
        'text' => $prefix . ': ' . pg_dashboard_v2_ai_cut($title),
        'url'  => (string) $url,
        'time' => (int) $time,
    );
}

/**
 * The agent questions waiting for the person's answer as chips: "Question:
 * …", the asking agent named. Pure.
 *
 * @param array[] $questions ws_agent_questions_for() rows
 * @return array[] kind (question), text, url, time
 */
function pg_dashboard_v2_ai_question_chips($questions)
{
    $chips = array();

    foreach ((array) $questions as $question) {
        $asker = trim((string) ($question['asker']['name'] ?? ''));
        $text = pg_dashboard_v2_ai_cut((string) ($question['question'] ?? ''), PG_DASHBOARD_V2_AI_QUESTION_TEXT);

        $chips[] = array(
            'kind' => 'question',
            'text' => lang('Question') . ': ' . (($asker !== '') ? $asker . ' · ' : '') . $text,
            'url'  => (string) ($question['url'] ?? ''),
            'time' => (int) ($question['created_at'] ?? 0),
        );
    }

    return $chips;
}

/**
 * The newest chips first, at most $limit of them. Pure.
 *
 * @param array $chips pg_dashboard_v2_ai_chip() rows
 * @param int   $limit
 * @return array
 */
function pg_dashboard_v2_ai_chips_order($chips, $limit = PG_DASHBOARD_V2_AI_CHIPS)
{
    usort($chips, function ($a, $b) {
        return $b['time'] <=> $a['time'];
    });

    return array_slice($chips, 0, $limit);
}

/**
 * The proposals waiting for the person: changes they asked for and may
 * apply, and task drafts from their own requests in channels where they may
 * decide. Read as the Workspace decides them (ws_change_apply_check(),
 * ws_claude_drafts_map()): an agent's change on a task the person no longer
 * sees, or in a channel they cannot post in, is left out.
 *
 * @param array $viewer ws_viewer()
 * @return array chips (all of them, unordered)
 */
function pg_dashboard_v2_ai_proposals($viewer)
{
    $chips = array();
    $me = (int) $viewer['id'];
    $postable = array();
    $can_post = function ($channel_id) use ($viewer, &$postable) {
        $channel_id = (int) $channel_id;

        if (!isset($postable[$channel_id])) {
            $channel = ws_channel($channel_id);
            $postable[$channel_id] = $channel && ws_can_post_channel($viewer, $channel);
        }

        return $postable[$channel_id];
    };

    if (function_exists('ws_changes_ready') && ws_changes_ready()) {
        $types = ws_change_types();

        foreach ((array) db_items("SELECT * FROM ws_ai_changes
            WHERE status = 'pending' AND requested_by = '" . $me . "' ORDER BY id DESC LIMIT 50") as $change) {
            $channel_id = (int) $change['channel_id'];
            $task_id = ($channel_id === 0) ? (int) ($change['task_id'] ?? 0) : 0;

            if ($channel_id > 0) {
                if (!$can_post($channel_id)) {
                    continue;
                }
            } elseif (($task_id <= 0) || !ws_can_see_task($viewer, ws_task($task_id))) {
                continue;
            }

            $chips[] = pg_dashboard_v2_ai_chip('change', pg_dashboard_v2_ai_change_title($change, $types),
                pg_dashboard_v2_ai_proposal_url($channel_id, (int) $change['message_id'], $task_id), (int) $change['created_at']);
        }
    }

    if (ws_claude_schema_ready()) {
        foreach ((array) db_items("SELECT d.id, d.channel_id, d.message_id, d.title, d.created_at
            FROM ws_ai_drafts d
            INNER JOIN ws_ai_requests r ON r.id = d.request_id
            WHERE d.status = 'pending' AND r.requested_by = '" . $me . "'
            ORDER BY d.id DESC LIMIT 50") as $draft) {
            if (!$can_post($draft['channel_id'])) {
                continue;
            }

            $chips[] = pg_dashboard_v2_ai_chip('task', (string) $draft['title'],
                pg_dashboard_v2_ai_proposal_url((int) $draft['channel_id'], (int) $draft['message_id'], 0), (int) $draft['created_at']);
        }
    }

    return $chips;
}

/**
 * The channels a message from the card may go to, in the order they are
 * tried: the one the person last asked an assistant in (Claude, when
 * $claude), then the oldest public ones; only unarchived channels the person
 * may post in.
 *
 * @param array $viewer ws_viewer()
 * @param bool  $claude the last channel the person asked Claude in
 * @return array[] ws_channel() rows
 */
function pg_dashboard_v2_ai_channels($viewer, $claude = false)
{
    $ids = array();
    $last = (int) db_value("SELECT channel_id FROM ws_ai_requests
        WHERE requested_by = '" . (int) $viewer['id'] . "' AND channel_id > 0" . ($claude ? ws_claude_only() : '') . "
        ORDER BY id DESC LIMIT 1");

    if ($last > 0) {
        $ids[] = $last;
    }

    foreach ((array) db_values("SELECT id FROM ws_channels WHERE kind = 'public' AND archived_at = 0 ORDER BY id LIMIT 20") as $id) {
        $ids[] = (int) $id;
    }

    $channels = array();

    foreach (array_unique($ids) as $id) {
        $channel = ws_channel($id);

        if ($channel && ((int) ($channel['archived_at'] ?? 0) === 0) && ws_can_post_channel($viewer, $channel)) {
            $channels[] = $channel;
        }
    }

    return $channels;
}

/**
 * The channel a job goes to: the one the person last asked Claude in, else
 * the oldest public channel; either only where they may post and Claude may
 * be asked.
 *
 * @param array $viewer ws_viewer()
 * @return array|null id, name
 */
function pg_dashboard_v2_ai_job_channel($viewer)
{
    foreach (pg_dashboard_v2_ai_channels($viewer, true) as $channel) {
        if (ws_claude_channel_allowed($channel)) {
            return array('id' => (int) $channel['id'], 'name' => (string) $channel['name']);
        }
    }

    return null;
}

/**
 * How long the text after an assistant's tag may be: the box's own limit,
 * or what a message leaves beside the tag when that is less. Pure.
 *
 * @param string $prefix      the tag and its space
 * @param int    $message_max the longest message the Workspace takes
 * @return int
 */
function pg_dashboard_v2_ai_chat_max($prefix, $message_max)
{
    return max(0, min(PG_DASHBOARD_V2_AI_JOB_MAX, (int) $message_max - mb_strlen((string) $prefix)));
}

/**
 * The assistants the chat box offers, each with the first channel in the
 * order where it may be asked: those of ws_assistants() with a tag that asks
 * them, in a channel the person may write in. Pure.
 *
 * @param array $assistants  ws_assistants()
 * @param array $channels    pg_dashboard_v2_ai_channels(): id, name
 * @param array $askable     key => tag, channels (ids where it may be asked)
 * @param int   $message_max the longest message the Workspace takes
 * @return array[] key, name, avatar, channel_id, channel, prefix, max, note, sent
 */
function pg_dashboard_v2_ai_chat_options($assistants, $channels, $askable, $message_max)
{
    $options = array();

    foreach ((array) $assistants as $key => $assistant) {
        $tag = (string) ($askable[$key]['tag'] ?? '');
        $ids = array_map('intval', (array) ($askable[$key]['channels'] ?? array()));

        if ($tag === '') {
            continue;
        }

        foreach ((array) $channels as $channel) {
            if (!in_array((int) $channel['id'], $ids, true)) {
                continue;
            }

            $prefix = $tag . ' ';
            $max = pg_dashboard_v2_ai_chat_max($prefix, $message_max);

            if ($max > 0) {
                $name = (string) ($assistant['name'] ?? $key);
                $options[] = array(
                    'key'        => (string) $key,
                    'name'       => $name,
                    'avatar'     => (string) ($assistant['avatar'] ?? ''),
                    'channel_id' => (int) $channel['id'],
                    'channel'    => (string) $channel['name'],
                    'prefix'     => $prefix,
                    'max'        => $max,
                    'note'       => lang(array('string' => 'The conversation is kept in the #{var:1} channel of the Workspace, where everybody who reads it sees it.', 'vars' => $channel['name'])),
                    'sent'       => lang(array('string' => 'Sent to #{var:1}. The answer shows here when it comes.', 'vars' => $channel['name'])),
                );
            }

            break;
        }
    }

    return $options;
}

/**
 * The chat box: the assistants to pick from and its texts, or the line
 * saying there is nobody to ask. Pure.
 *
 * @param array  $options pg_dashboard_v2_ai_chat_options()
 * @param string $store   pg_dashboard_v2_ai_chat_store(): where the browser
 *                        keeps the talk's ids
 * @return array
 */
function pg_dashboard_v2_ai_chat($options, $store = '')
{
    if (empty($options)) {
        return array(
            'options' => array(),
            'none'    => lang('There is no assistant you may ask in a channel you write in.'),
        );
    }

    return array(
        'options'     => array_values($options),
        'none'        => '',
        'title'       => lang('Chat with an assistant'),
        'label'       => lang('Your message'),
        'pick'        => lang('Assistant'),
        'placeholder' => lang('Write a message'),
        'send'        => lang('Send'),
        'wait'        => lang('Waiting for the answer…'),
        'late'        => lang('No answer yet. It will be in the channel when it comes.'),
        'open'        => lang('Open it'),
        'failed'      => lang('That could not be sent. Please try again.'),
        'you'         => lang('You'),
        'new'         => lang('New chat'),
        'store'       => (string) $store,
    );
}

/**
 * The browser storage key under which the chat box keeps a talk's ids, one
 * per site and person: the site's path tells sites on one host apart (the
 * browser already keeps hosts apart). Pure.
 *
 * @param string $path    the site's path (PATH)
 * @param int    $user_id
 * @return string
 */
function pg_dashboard_v2_ai_chat_store($path, $user_id)
{
    return 'pg_dash_ai_chat_' . substr(sha1((string) $path . '|' . (int) $user_id), 0, 16);
}

/**
 * What asks each assistant by a message, and the channels of $channels
 * where it may be asked: Claude and Pinegrap AI by their channel switch, an
 * MCP alias where Pinegrap AI may be asked, a registry agent where the
 * channel allows it. ws_send checks all of it again.
 *
 * @param array $assistants ws_assistants()
 * @param array $channels   pg_dashboard_v2_ai_channels()
 * @return array key => tag, channels
 */
function pg_dashboard_v2_ai_chat_askable($assistants, $channels)
{
    $claude = ws_claude_ready();
    $ai = function_exists('ws_ai_ready') && ws_ai_ready();
    $askable = array();
    $agents = array();

    foreach ((array) $channels as $channel) {
        $agents[(int) $channel['id']] = function_exists('ws_agent_channel_rows')
            ? array_map('intval', array_column(ws_agent_channel_rows((int) $channel['id']), 'id'))
            : array();
    }

    foreach ((array) $assistants as $key => $assistant) {
        $key = (string) $key;
        $tag = '';
        $where = null;

        if ($key === 'claude') {
            $tag = $claude ? ws_claude_tag() : '';
            $where = 'ws_claude_channel_allowed';
        } elseif ($key === 'ai') {
            $tag = $ai ? ws_ai_tag() : '';
            $where = 'ws_ai_channel_allowed';
        } elseif (strpos($key, 'mcp:') === 0) {
            $tag = (string) ($assistant['handle'] ?? '');
            $where = 'ws_ai_channel_allowed';
        } elseif (((int) ($assistant['agent_id'] ?? 0) > 0) && ((int) ($assistant['app_id'] ?? 0) > 0)) {
            $tag = '<@app:' . (int) $assistant['app_id'] . '>';
        }

        if ($tag === '') {
            continue;
        }

        $ids = array();

        foreach ((array) $channels as $channel) {
            $allowed = ($where !== null)
                ? $where($channel)
                : in_array((int) $assistant['agent_id'], $agents[(int) $channel['id']], true);

            if ($allowed) {
                $ids[] = (int) $channel['id'];
            }
        }

        $askable[$key] = array('tag' => $tag, 'channels' => $ids);
    }

    return $askable;
}

/**
 * The most rows the digest shows: as many lines as a digest is written
 * with (WS_DIGEST_AI_LINES).
 */
if (!defined('PG_DASHBOARD_V2_AI_DIGEST_LINES')) {
    define('PG_DASHBOARD_V2_AI_DIGEST_LINES', 8);
}

/**
 * The longest row of the digest, in characters.
 */
if (!defined('PG_DASHBOARD_V2_AI_DIGEST_TEXT')) {
    define('PG_DASHBOARD_V2_AI_DIGEST_TEXT', 160);
}

/**
 * A digest message as rows: each non-empty line as plain text, a list
 * marker taken off, linked to the first record its tags name that the
 * person may open, else to the message. Pure but for $plain.
 *
 * @param string   $body     the message as written, tags and all
 * @param array    $refs     ws_refs_resolve() of its tags
 * @param string   $fallback the message's own link
 * @param callable $plain    one line's plain text (ws_plain_text())
 * @param int      $limit
 * @return array[] text, url
 */
function pg_dashboard_v2_ai_digest_rows($body, $refs, $fallback, $plain, $limit = PG_DASHBOARD_V2_AI_DIGEST_LINES)
{
    $rows = array();

    foreach (preg_split('/\R/u', (string) $body) as $line) {
        // A list marker the answer may start its lines with.
        $line = preg_replace('/^\s*(?:[-*•]|[0-9]+[.)])\s+/u', '', (string) $line);
        $text = trim((string) $plain($line));

        if ($text === '') {
            continue;
        }

        $url = $fallback;

        if (preg_match_all('/<[@#]([a-z_]+):([0-9]{1,10})>/', $line, $tags, PREG_SET_ORDER)) {
            foreach ($tags as $tag) {
                $ref = $refs[$tag[1] . ':' . (int) $tag[2]] ?? null;

                // A person, a channel or a message is no record of the line.
                if ($ref && !empty($ref['known']) && empty($ref['gone']) && ((string) $ref['url'] !== '')
                    && !in_array($tag[1], array('user', 'dept', 'app', 'channel', 'message'), true)) {
                    $url = (string) $ref['url'];
                    break;
                }
            }
        }

        $rows[] = array('text' => pg_dashboard_v2_ai_cut($text, PG_DASHBOARD_V2_AI_DIGEST_TEXT), 'url' => $url);

        if (count($rows) >= $limit) {
            break;
        }
    }

    return $rows;
}

/**
 * A digest message the person may read, as rows.
 *
 * @param array $viewer     ws_viewer()
 * @param int   $message_id
 * @return array|null id, channel_id, url, rows
 */
function pg_dashboard_v2_ai_digest_message($viewer, $message_id)
{
    $message = ((int) $message_id > 0) ? ws_message((int) $message_id) : null;
    $channel = $message ? ws_channel($message['channel_id']) : null;

    if (!$message || ((int) $message['deleted_at'] !== 0) || !$channel || !ws_can_read_channel($viewer, $channel)) {
        return null;
    }

    $body = (string) $message['body'];
    $refs = ws_refs_resolve($viewer, ws_tokens($body));
    $url = pg_dashboard_v2_ai_proposal_url($channel['id'], $message['id'], 0);
    $rows = pg_dashboard_v2_ai_digest_rows($body, $refs, $url, function ($line) use ($viewer, $refs) {
        return ws_plain_text($viewer, $line, $refs);
    });

    return $rows ? array('id' => (int) $message['id'], 'channel_id' => (int) $channel['id'], 'url' => $url, 'rows' => $rows) : null;
}

/**
 * The digest's requests in its channel since a time, newest first, by its
 * writer: Claude's summary or Pinegrap AI's digest, both carrying the mark.
 *
 * @param int    $channel_id
 * @param string $writer claude or ai
 * @param int    $from
 * @param int    $to
 * @return array|null the newest ws_ai_requests row (status, error,
 *                    reply_message_id)
 */
function pg_dashboard_v2_ai_digest_request($channel_id, $writer, $from, $to)
{
    $where = ($writer === 'ai') ? ws_ai_agent_where('ai') : ws_claude_only();
    $row = db_item("SELECT id, status, error, reply_message_id FROM ws_ai_requests
        WHERE channel_id = '" . (int) $channel_id . "' AND message_id = 0 AND note_text = '" . e(WS_CLAUDE_SUMMARY_MARK) . "'
            AND created_at >= '" . (int) $from . "' AND created_at < '" . (int) $to . "'" . $where . "
        ORDER BY id DESC LIMIT 1");

    return $row ? (array) $row : null;
}

/**
 * The digest's part of the card, from what was read. Today's digest when it
 * was written; it failed, with the reason; before its hour, or while it is
 * written, the hour and yesterday's rows; off, for an administrator only,
 * with the way to switch it on. Pure but for lang().
 *
 * @param array $in on, admin, writer (claude or ai), hour, now_hour, today
 *                  (null, or status, error, message: pg_dashboard_v2_ai_digest_message()
 *                  or null), yesterday (pg_dashboard_v2_ai_digest_message() or
 *                  null), avatar (the writer's picture, '' for the drawn one),
 *                  settings (the settings row's link), ask (the chat option's
 *                  index that answers in its thread, or -1)
 * @return array|null state (today, failed, waiting, off), writer, avatar, title, text,
 *                    reason, rows, yesterday (title, rows), ask, open, button
 */
function pg_dashboard_v2_ai_digest_data($in)
{
    if (empty($in['on'])) {
        if (empty($in['admin'])) {
            return null;
        }

        return array(
            'state'  => 'off',
            'text'   => lang('Daily digest is off.'),
            'button' => array('label' => lang('Turn it on'), 'url' => (string) ($in['settings'] ?? ''), 'main' => false),
        );
    }

    $writer = (($in['writer'] ?? '') === 'ai') ? 'ai' : 'claude';
    $hour = sprintf('%02d:00', (int) ($in['hour'] ?? 0));
    $name = ($writer === 'ai') ? lang('Pinegrap AI') : lang('Claude');
    $today = $in['today'] ?? null;
    $part = array(
        'writer' => $writer,
        'avatar' => (string) ($in['avatar'] ?? ''),
        'title'  => lang(array('string' => 'Today\'s digest · {var:1} · {var:2}', 'vars' => array($hour, $name))),
    );

    if ($today && (($today['status'] ?? '') === 'answered') && !empty($today['message']['rows'])) {
        $part['state'] = 'today';
        $part['rows'] = $today['message']['rows'];
        $part['open'] = array('label' => lang('Open it'), 'url' => (string) $today['message']['url']);

        if ((int) ($in['ask'] ?? -1) >= 0) {
            $part['ask'] = array('label' => lang('Ask about it'), 'option' => (int) $in['ask'], 'root' => (int) $today['message']['id']);
        }

        return $part;
    }

    if ($today && (($today['status'] ?? '') === 'failed')) {
        $part['state'] = 'failed';
        $part['text'] = lang('Today\'s digest could not be written.');
        $part['reason'] = trim((string) ($today['error'] ?? ''));

        return $part;
    }

    // Asked and not answered yet, or answered with nothing the person may
    // read: past the hour it is being written.
    $part['state'] = 'waiting';
    $part['text'] = ((int) ($in['now_hour'] ?? 0) < (int) ($in['hour'] ?? 0))
        ? lang(array('string' => 'Today\'s digest comes at {var:1}.', 'vars' => $hour))
        : lang('Today\'s digest is being written.');

    if (!empty($in['yesterday']['rows'])) {
        $part['yesterday'] = array('title' => lang('Yesterday'), 'rows' => $in['yesterday']['rows'], 'url' => (string) $in['yesterday']['url']);
    }

    return $part;
}

/**
 * The digest for the person: on and in a channel they read, or off and they
 * are an administrator.
 *
 * @param array $viewer ws_viewer()
 * @param array  $chat  pg_dashboard_v2_ai_chat(), an option asking the
 *                      writer in the digest's channel added when missing
 * @param string $store pg_dashboard_v2_ai_chat_store()
 * @param int    $now
 * @return array|null pg_dashboard_v2_ai_digest_data()
 */
function pg_dashboard_v2_ai_digest($viewer, &$chat, $store, $now)
{
    if (!function_exists('ws_digest_config') || !pg_schema_has('config_text')) {
        return null;
    }

    $digest = ws_digest_config();
    $admin = ((int) ($viewer['role'] ?? 3) === 0);
    $in = array('on' => !empty($digest['on']), 'admin' => $admin, 'settings' => pg_settings_link('workspace_assistants', 'pgset-ws-digest'));

    if (!$in['on']) {
        return pg_dashboard_v2_ai_digest_data($in);
    }

    $channel = ((int) $digest['channel_id'] > 0) ? ws_channel((int) $digest['channel_id']) : null;

    if (!$channel || !ws_can_read_channel($viewer, $channel) || !ws_claude_schema_ready()) {
        return null;
    }

    $writer = ($digest['writer'] === 'ai') ? 'ai' : 'claude';
    $midnight = strtotime(date('Y-m-d', (int) $now));
    $today = pg_dashboard_v2_ai_digest_request($channel['id'], $writer, $midnight, $midnight + 86400);

    if ($today) {
        $today['message'] = ($today['status'] === 'answered') ? pg_dashboard_v2_ai_digest_message($viewer, (int) $today['reply_message_id']) : null;
    }

    $yesterday = null;

    if (!$today || ($today['status'] !== 'answered') || !$today['message']) {
        $row = pg_dashboard_v2_ai_digest_request($channel['id'], $writer, strtotime('-1 day', $midnight), $midnight);
        $yesterday = ($row && ($row['status'] === 'answered')) ? pg_dashboard_v2_ai_digest_message($viewer, (int) $row['reply_message_id']) : null;
    }

    // "Ask about it": the chat box asks the writer in the digest's channel,
    // offered only where the person may post and the writer may be asked.
    $ask = -1;

    if ($today && $today['message'] && ws_can_post_channel($viewer, $channel)) {
        $assistants = array_intersect_key(ws_assistants(), array($writer => true));
        $option = pg_dashboard_v2_ai_chat_options($assistants, array($channel), pg_dashboard_v2_ai_chat_askable($assistants, array($channel)),
            defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000);

        if ($option) {
            list($chat, $ask) = pg_dashboard_v2_ai_chat_with($chat, $option[0], $store);
        }
    }

    return pg_dashboard_v2_ai_digest_data(array_merge($in, array(
        'writer'    => $writer,
        'hour'      => (int) $digest['hour'],
        'now_hour'  => (int) date('G', (int) $now),
        'today'     => $today,
        'yesterday' => $yesterday,
        'avatar'    => ($writer === 'ai') ? PATH . SOFTWARE_DIRECTORY . '/assets/images/pinegrap-ai.svg' : '',
        'ask'       => $ask,
    )));
}

/**
 * The chat box with an option in it: the one already there for the same
 * assistant and channel, else added last. Pure but for lang().
 *
 * @param array  $chat   pg_dashboard_v2_ai_chat()
 * @param array  $option pg_dashboard_v2_ai_chat_options() row
 * @param string $store  pg_dashboard_v2_ai_chat_store()
 * @return array the chat, the option's index
 */
function pg_dashboard_v2_ai_chat_with($chat, $option, $store)
{
    $options = (array) ($chat['options'] ?? array());

    foreach ($options as $index => $have) {
        if (($have['key'] === $option['key']) && ((int) $have['channel_id'] === (int) $option['channel_id'])) {
            return array($chat, (int) $index);
        }
    }

    $options[] = $option;

    return array(pg_dashboard_v2_ai_chat($options, $store), count($options) - 1);
}

/**
 * The card when Claude is not connected: who may connect it gets the
 * buttons, everyone the note. Pure.
 *
 * @param bool $settings may open the Workspace settings
 * @param bool $manager  may open Application Access
 * @return array
 */
function pg_dashboard_v2_ai_offline($settings, $manager)
{
    $buttons = array();

    if ($settings) {
        $buttons[] = array('label' => lang('Connect Claude'), 'url' => pg_settings_workspace_link('ws-claude'), 'main' => true);
    }

    if ($manager) {
        $buttons[] = array('label' => lang('Connections'), 'url' => 'api_settings.php', 'main' => false);
    }

    return array(
        'connected' => false,
        'chip'      => array('text' => lang('Claude · not connected'), 'tone' => ''),
        'title'     => lang('Connect Claude'),
        'text'      => lang('Once connected you see a daily summary here and give Claude jobs with @Claude in the channels. Claude changes nothing by itself; you approve its proposals.'),
        'ask'       => $buttons ? '' : lang('An administrator connects Claude under Site Settings › Assistants and agents.'),
        'buttons'   => $buttons,
        'note'      => lang('The site is also open as an MCP server: Claude and other MCP applications can connect with OAuth.'),
    );
}

/**
 * The line at the top of the card while Claude is not connected and the
 * card holds something else: Connect Claude, quiet, for who may open the
 * Workspace settings, else who connects it. Pure.
 *
 * @param bool $settings may open the Workspace settings
 * @return array title, text, button (label, url, main) or null, ask
 */
function pg_dashboard_v2_ai_notice($settings)
{
    return array(
        'title'  => lang('Claude is not connected'),
        'text'   => lang('No daily summary and no jobs for Claude until it is connected.'),
        'button' => $settings ? array('label' => lang('Connect Claude'), 'url' => pg_settings_workspace_link('ws-claude'), 'main' => false) : null,
        'ask'    => $settings ? '' : lang('An administrator connects Claude under Site Settings › Assistants and agents.'),
    );
}

/**
 * The note at the foot of the card while no application agent is active:
 * what an agent and its channel are, and where one is connected. Pure.
 *
 * @param bool $settings may open the Workspace settings
 * @return array title, lines, button (label, url, main) or null, ask
 */
function pg_dashboard_v2_ai_agent_note($settings)
{
    return array(
        'title'  => lang('Workspace agents'),
        'lines'  => array(
            lang('An agent is an application with its own key. It answers under its own name in the channels it is added to.'),
            lang('A channel takes an agent from its menu, Agents in this channel. A channel for agents shows what each does.'),
        ),
        'button' => $settings ? array('label' => lang('Connect an agent'), 'url' => pg_settings_workspace_link('ws-agents'), 'main' => false) : null,
        'ask'    => $settings ? '' : lang('An administrator connects agents under Site Settings › Assistants and agents.'),
    );
}

/**
 * Is any application agent active? Claude's own row is not one. Pure.
 *
 * @param array[] $agents ws_agents_list()
 * @return bool
 */
function pg_dashboard_v2_ai_agent_active($agents)
{
    foreach ((array) $agents as $agent) {
        if (((string) ($agent['kind'] ?? '') === 'app') && ((string) ($agent['status'] ?? '') === 'active')) {
            return true;
        }
    }

    return false;
}

/**
 * The questions' and the proposals' parts: their titles with the full
 * count, the newest chips and how many more wait. "Nothing is waiting" is
 * said only while Claude is ready. Pure.
 *
 * @param array $chips     every proposal chip
 * @param array $questions every question chip
 * @param bool  $ready     Claude is ready
 * @return array proposals, questions
 */
function pg_dashboard_v2_ai_chip_parts($chips, $questions, $ready)
{
    return array(
        'proposals' => array(
            'title' => lang(array('string' => 'Proposals waiting for your approval · {var:1}', 'vars' => pg_format_number(count($chips), 0))),
            'chips' => pg_dashboard_v2_ai_chips_order($chips),
            'more'  => (count($chips) > PG_DASHBOARD_V2_AI_CHIPS)
                ? lang(array('string' => '{var:1} more in the Workspace', 'vars' => pg_format_number(count($chips) - PG_DASHBOARD_V2_AI_CHIPS, 0)))
                : '',
            'none'  => $ready ? lang('Nothing is waiting for your approval.') : '',
        ),
        'questions' => array(
            'title' => lang(array('string' => 'Agent questions waiting for your answer · {var:1}', 'vars' => pg_format_number(count($questions), 0))),
            'chips' => pg_dashboard_v2_ai_chips_order($questions),
            'more'  => (count($questions) > PG_DASHBOARD_V2_AI_CHIPS)
                ? lang(array('string' => '{var:1} more in the Workspace', 'vars' => pg_format_number(count($questions) - PG_DASHBOARD_V2_AI_CHIPS, 0)))
                : '',
        ),
    );
}

/**
 * The card while Claude is not ready. With nothing else to hold (no chat
 * option, question or proposal) it is the pitch as before; otherwise the
 * notice comes first, then the digest, the questions and proposals that
 * wait and the chat. Either way the agent note closes it while no agent is active. Pure.
 *
 * @param bool  $settings may open the Workspace settings
 * @param bool  $manager  may open Application Access
 * @param array $parts    chips, questions, chat, agent_active, digest
 * @return array
 */
function pg_dashboard_v2_ai_off_data($settings, $manager, $parts)
{
    $chat = (array) ($parts['chat'] ?? array());
    $chips = (array) ($parts['chips'] ?? array());
    $questions = (array) ($parts['questions'] ?? array());
    $digest = $parts['digest'] ?? null;
    // A digest that is written (Pinegrap AI writes one without Claude) is
    // something to hold; "Daily digest is off" alone is not.
    $written = $digest && (($digest['state'] ?? '') !== 'off');

    if (empty($chat['options']) && empty($chips) && empty($questions) && !$written) {
        $data = pg_dashboard_v2_ai_offline($settings, $manager);
    } else {
        $data = array_merge(array(
            'connected' => false,
            'chip'      => array('text' => lang('Claude · not connected'), 'tone' => ''),
            'notice'    => pg_dashboard_v2_ai_notice($settings),
        ), pg_dashboard_v2_ai_chip_parts($chips, $questions, false));

        if ($digest) {
            $data['digest'] = $digest;
        }

        if (!empty($chat['options'])) {
            $data['chat'] = $chat;
        }
    }

    if (empty($parts['agent_active'])) {
        $data['agent'] = pg_dashboard_v2_ai_agent_note($settings);
    }

    return $data;
}

/**
 * The card while Claude is ready: the digest, questions, proposals, the
 * job box and the chat; the agent note last while no agent is active. Pure.
 *
 * @param array $parts chips, questions, digest, job_channel (id, name or
 *                     null), tag (Claude's), chat, agent_active, settings
 *                     (may open the Workspace settings)
 * @return array
 */
function pg_dashboard_v2_ai_on_data($parts)
{
    $channel = $parts['job_channel'] ?? null;
    $job = null;

    if ($channel) {
        $job = array(
            'channel_id'  => (int) $channel['id'],
            'tag'         => (string) ($parts['tag'] ?? ''),
            'max'         => PG_DASHBOARD_V2_AI_JOB_MAX,
            'label'       => lang('Give Claude a job'),
            'placeholder' => lang('Give Claude a job: "Prepare this week\'s report"'),
            'send'        => lang('Send'),
            'note'        => lang(array('string' => 'The answer comes to the #{var:1} channel in the Workspace and may take a few minutes. Claude asks for your approval before it changes anything.', 'vars' => $channel['name'])),
            'sent'        => lang(array('string' => 'Sent to #{var:1}. Claude answers there in a few minutes.', 'vars' => $channel['name'])),
            'open'        => lang('Open it'),
            'failed'      => lang('That could not be sent. Please try again.'),
        );
    }

    $chip_parts = pg_dashboard_v2_ai_chip_parts((array) ($parts['chips'] ?? array()), (array) ($parts['questions'] ?? array()), true);

    $data = array(
        'connected' => true,
        'chip'      => array('text' => lang('Claude · connected'), 'tone' => 'good'),
        'proposals' => $chip_parts['proposals'],
        'questions' => $chip_parts['questions'],
        'digest'    => $parts['digest'] ?? null,
        'job'       => $job,
        'no_job'    => $job ? '' : lang('There is no channel where you may ask Claude. Somebody who manages a channel can allow it from the channel menu.'),
        'chat'      => $parts['chat'] ?? pg_dashboard_v2_ai_chat(array()),
    );

    if (empty($parts['agent_active'])) {
        $data['agent'] = pg_dashboard_v2_ai_agent_note(!empty($parts['settings']));
    }

    return $data;
}

function pg_dashboard_v2_card_ai($user, $period, $compare)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    if (pg_dashboard_workspace_rights($user) === null) {
        return array('status' => 'denied');
    }

    $viewer = ws_viewer($user);
    $ready = ws_claude_schema_ready() && ws_claude_ready();
    $settings = !empty($viewer['settings']);
    $assistants = ws_assistants();
    $chat_channels = pg_dashboard_v2_ai_channels($viewer);
    $store = pg_dashboard_v2_ai_chat_store(defined('PATH') ? PATH : '/', (int) $user['id']);
    $parts = array(
        'chips'        => pg_dashboard_v2_ai_proposals($viewer),
        // Agent questions asked of the person (agent_question.php), above the proposals.
        'questions'    => pg_dashboard_v2_ai_question_chips(function_exists('ws_agent_questions_for') ? ws_agent_questions_for($viewer, 20) : array()),
        'chat'         => pg_dashboard_v2_ai_chat(pg_dashboard_v2_ai_chat_options($assistants, $chat_channels,
            pg_dashboard_v2_ai_chat_askable($assistants, $chat_channels), defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000), $store),
        'agent_active' => pg_dashboard_v2_ai_agent_active(function_exists('ws_agents_list') ? ws_agents_list() : array()),
    );

    // The digest first: "Ask about it" may add its channel to the chat box.
    $parts['digest'] = pg_dashboard_v2_ai_digest($viewer, $parts['chat'], $store, time());

    if (!$ready) {
        return array('status' => 'success', 'data' => pg_dashboard_v2_ai_off_data($settings, ((int) $user['role'] < 3), $parts));
    }

    $parts['job_channel'] = pg_dashboard_v2_ai_job_channel($viewer);
    $parts['tag'] = ws_claude_tag();
    $parts['settings'] = $settings;

    return array('status' => 'success', 'data' => pg_dashboard_v2_ai_on_data($parts));
}
