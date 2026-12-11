<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Assistant card. Connected (ws_claude_ready()): the proposals waiting
 * for the person (record changes they asked for, ws_ai_changes, and task
 * drafts from their requests, ws_ai_drafts) as chips opening each card, and
 * a box that gives Claude a job by posting "@Claude …" in a channel where
 * Claude may be asked. First of all, connected or not, the daily digest
 * Claude or Pinegrap AI writes (workspace/digest.php): today's lines, or
 * before they come yesterday's, or why today's failed, to who reads its
 * channel; to an administrator, that it is off. Not connected: a notice at the top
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
 * The longest question chip text, in characters: two lines of the chip.
 */
if (!defined('PG_DASHBOARD_V2_AI_QUESTION_TEXT')) {
    define('PG_DASHBOARD_V2_AI_QUESTION_TEXT', 140);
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
        // Two lines of its words before the chip cuts them.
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
 * The first lines of a summary message as plain text, empty ones left out.
 * Pure.
 *
 * @param string $text the message as plain text
 * @param int    $limit
 * @return string[]
 */
function pg_dashboard_v2_ai_summary_lines($text, $limit = 3)
{
    $lines = array();

    foreach (preg_split('/\R/u', (string) $text) as $line) {
        // A list marker the answer may start its lines with.
        $line = trim(preg_replace('/^\s*(?:[-*•]|[0-9]+[.)])\s+/u', '', $line));

        if ($line !== '') {
            $lines[] = pg_dashboard_v2_ai_cut($line, 140);
        }

        if (count($lines) >= $limit) {
            break;
        }
    }

    return $lines;
}

/**
 * The digest's message as rows: its lines as plain text, list markers and
 * empty lines left out, at most the digest's own count, each opening the
 * first record it tags that the reader may open, else the message.
 *
 * @param array  $viewer ws_viewer()
 * @param string $body   the message as stored
 * @param string $url    the message's address
 * @return array[] text, url
 */
function pg_dashboard_v2_ai_digest_rows($viewer, $body, $url)
{
    $refs = ws_refs_resolve($viewer, ws_tokens((string) $body));
    $rows = array();

    foreach (preg_split('/\R/u', (string) $body) as $line) {
        $text = pg_dashboard_v2_ai_summary_lines(ws_plain_text($viewer, $line, $refs), 1);

        if (empty($text)) {
            continue;
        }

        $open = $url;

        if (preg_match_all('/<#(' . ws_token_types_pattern() . '):([0-9]{1,10})>/', $line, $tags, PREG_SET_ORDER)) {
            foreach ($tags as $tag) {
                $ref = $refs[$tag[1] . ':' . (int) $tag[2]] ?? null;

                if (is_array($ref) && !empty($ref['known']) && empty($ref['gone']) && ((string) $ref['url'] !== '')) {
                    $open = (string) $ref['url'];
                    break;
                }
            }
        }

        $rows[] = array('text' => $text[0], 'url' => $open);

        if (count($rows) >= (defined('WS_DIGEST_AI_LINES') ? WS_DIGEST_AI_LINES : 8)) {
            break;
        }
    }

    return $rows;
}

/**
 * The Assistant card's first part, the daily digest, from what was read.
 * Pure but for lang().
 *
 * @param array $facts digest (ws_digest_config()), writer (its name), admin
 *                     (may switch it on), settings_url, avatar (Pinegrap
 *                     AI's picture), reads (the person reads its channel),
 *                     ready (the writer is ready; true when left out),
 *                     now_hour, today (null, or status, error, rows,
 *                     message_url, message_id), yesterday (null, or rows,
 *                     message_url, message_id), ask (a chat option asking the
 *                     writer in the digest's channel, or null)
 * @return array|null writer, avatar, title, meta, state (today, waiting, failed,
 *                    off), text, reason, rows, earlier, open, ask, link
 */
function pg_dashboard_v2_ai_digest_data($facts)
{
    $digest = (array) ($facts['digest'] ?? array());

    if (empty($digest['on'])) {
        if (empty($facts['admin'])) {
            return null;
        }

        return array(
            'state' => 'off',
            'text'  => lang('Daily digest is off.'),
            'link'  => array('label' => lang('Turn it on'), 'url' => (string) ($facts['settings_url'] ?? '')),
        );
    }

    if (empty($facts['reads'])) {
        return null;
    }

    $writer = (($digest['writer'] ?? '') === 'ai') ? 'ai' : 'claude';
    $hour = sprintf('%02d:00', (int) ($digest['hour'] ?? 0));
    $today = $facts['today'] ?? null;
    $shown = null;
    $data = array(
        'state'   => 'waiting',
        'writer'  => $writer,
        'avatar'  => ($writer === 'ai') ? (string) ($facts['avatar'] ?? '') : '',
        'title'   => lang('Today\'s digest'),
        // The hour and the writer's name, as written: never in capitals.
        'meta'    => $hour . ' · ' . (string) ($facts['writer'] ?? ''),
        'text'    => '',
        'reason'  => '',
        'rows'    => array(),
        'earlier' => null,
    );

    if ($today && (($today['status'] ?? '') === 'answered') && !empty($today['rows'])) {
        $data['state'] = 'today';
        $data['rows'] = $today['rows'];
        $shown = $today;
    } elseif ($today && (($today['status'] ?? '') === 'answered')) {
        // Closed with no lines: Claude's no_answer, or its message deleted.
        // It is done, so not "being written" for the rest of the day.
        $data['state'] = 'today';
        $data['text'] = lang('Today\'s digest has no lines to show.');
    } elseif ($today && in_array((string) ($today['status'] ?? ''), array('failed', 'cancelled'), true)) {
        $data['state'] = 'failed';
        $data['text'] = lang('Today\'s digest could not be written.');
        $data['reason'] = (string) ($today['error'] ?? '');
    } elseif (isset($facts['ready']) && !$facts['ready']) {
        // Nothing is queued while the writer is not ready: never "being
        // written", the line of the setting's row instead.
        $data['state'] = 'failed';
        $data['text'] = lang(array('string' => '{var:1} is not ready, so no digest is written.', 'vars' => (string) ($facts['writer'] ?? '')));
    } elseif ((int) ($facts['now_hour'] ?? 0) < (int) ($digest['hour'] ?? 0)) {
        $data['text'] = lang(array('string' => 'Today\'s digest comes at {var:1}.', 'vars' => $hour));
    } else {
        $data['text'] = lang('Today\'s digest is being written.');
    }

    $yesterday = $facts['yesterday'] ?? null;

    if (($data['state'] !== 'today') && $yesterday && !empty($yesterday['rows'])) {
        $data['earlier'] = array('title' => lang('Yesterday'), 'rows' => $yesterday['rows']);
        $shown = $yesterday;
    }

    if ($shown) {
        $data['open'] = array('label' => lang('Open it'), 'url' => (string) $shown['message_url']);
        $ask = $facts['ask'] ?? null;

        if ($ask) {
            $data['ask'] = array_merge($ask, array(
                'label' => lang('Ask about it'),
                'root'  => (int) $shown['message_id'],
                'note'  => lang(array('string' => 'Your question goes under the digest in the #{var:1} channel, where everybody who reads it sees it.', 'vars' => (string) $ask['channel'])),
            ));
        }
    }

    return $data;
}

/**
 * The latest digest request of the writer in the digest's channel made in
 * [$from, $to), with the rows of its message when it was answered.
 *
 * @param array  $viewer
 * @param string $writer claude or ai
 * @param int    $channel_id
 * @param int    $from
 * @param int    $to
 * @param bool   $answered only an answered one
 * @return array|null status, error, rows, message_url, message_id
 */
function pg_dashboard_v2_ai_digest_request($viewer, $writer, $channel_id, $from, $to, $answered)
{
    $row = db_item("SELECT status, error, reply_message_id FROM ws_ai_requests
        WHERE channel_id = '" . (int) $channel_id . "' AND message_id = 0 AND note_text = '" . e(WS_CLAUDE_SUMMARY_MARK) . "'
            AND created_at >= '" . (int) $from . "' AND created_at < '" . (int) $to . "'"
            . ($answered ? " AND status = 'answered' AND reply_message_id > 0" : '')
            . ws_ai_agent_where($writer) . "
        ORDER BY id DESC LIMIT 1");

    if (!$row) {
        return null;
    }

    $out = array('status' => (string) $row['status'], 'error' => (string) $row['error'], 'rows' => array(), 'message_url' => '', 'message_id' => 0);
    $message = ((int) $row['reply_message_id'] > 0) ? ws_message((int) $row['reply_message_id']) : null;

    if ($message && ((int) $message['deleted_at'] === 0) && ((int) $message['channel_id'] === (int) $channel_id)) {
        $out['message_id'] = (int) $message['id'];
        $out['message_url'] = pg_dashboard_v2_ai_proposal_url($channel_id, $message['id'], 0);
        $out['rows'] = pg_dashboard_v2_ai_digest_rows($viewer, (string) $message['body'], $out['message_url']);
    }

    return $out;
}

/**
 * The daily digest for the person (digest.php): today's, or before it is
 * written yesterday's, when they read its channel; to an administrator,
 * the line saying it is off.
 *
 * @param array $viewer ws_viewer()
 * @param array $chat   pg_dashboard_v2_ai_chat(): its options ask the writer
 * @return array|null pg_dashboard_v2_ai_digest_data()
 */
function pg_dashboard_v2_ai_digest($viewer, $chat)
{
    if (!function_exists('ws_digest_config') || !function_exists('ws_ai_agent_where') || !ws_claude_schema_ready()) {
        return null;
    }

    $digest = ws_digest_config();
    $facts = array(
        'digest'       => $digest,
        'admin'        => ((int) ($viewer['role'] ?? 99) === 0),
        'settings_url' => pg_settings_link('workspace_assistants', 'pgset-ws-digest'),
    );

    if (!empty($digest['on'])) {
        $channel = ((int) $digest['channel_id'] > 0) ? ws_channel((int) $digest['channel_id']) : null;
        $facts['reads'] = $channel && ws_can_read_channel($viewer, $channel);

        if ($facts['reads']) {
            $now = time();
            $midnight = strtotime(date('Y-m-d', $now));
            $writer = $digest['writer'];
            $facts['writer'] = ws_digest_writer_name($writer);
            $facts['ready'] = isset(ws_digest_writers()[$writer]);
            $facts['avatar'] = PATH . SOFTWARE_DIRECTORY . '/assets/images/pinegrap-ai.svg';
            $facts['now_hour'] = (int) date('G', $now);
            $facts['today'] = pg_dashboard_v2_ai_digest_request($viewer, $writer, $channel['id'], $midnight, $now + 1, false);
            $facts['yesterday'] = pg_dashboard_v2_ai_digest_request($viewer, $writer, $channel['id'], strtotime('-1 day', $midnight), $midnight, true);
            $facts['ask'] = null;

            // The writer may be asked about it only where the chat may ask it.
            foreach ((array) ($chat['options'] ?? array()) as $option) {
                if ($option['key'] === $writer) {
                    $allowed = ($writer === 'ai') ? ws_ai_channel_allowed($channel) : ws_claude_channel_allowed($channel);

                    if ($allowed && ws_can_post_channel($viewer, $channel)) {
                        $facts['ask'] = array_merge($option, array(
                            'channel_id' => (int) $channel['id'],
                            'channel'    => (string) $channel['name'],
                            'sent'       => lang(array('string' => 'Sent to #{var:1}. The answer shows here when it comes.', 'vars' => $channel['name'])),
                        ));
                    }
                    break;
                }
            }
        }
    }

    return pg_dashboard_v2_ai_digest_data($facts);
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
 * @param bool $digest   the daily digest is written all the same (by
 *                       Pinegrap AI), so only the jobs are missing
 * @return array title, text, button (label, url, main) or null, ask
 */
function pg_dashboard_v2_ai_notice($settings, $digest = false)
{
    return array(
        'title'  => lang('Claude is not connected'),
        'text'   => $digest ? lang('No jobs for Claude until it is connected.') : lang('No daily summary and no jobs for Claude until it is connected.'),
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
 * The card while Claude is not ready. The daily digest comes first when
 * there is one (Pinegrap AI writes it, or an administrator reads that it is
 * off). With nothing else to hold (no digest written, chat option, question
 * or proposal) it is the pitch as before; otherwise the notice comes first,
 * then the questions and proposals that wait and the chat. Either way the
 * agent note closes it while no agent is active. Pure.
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
    $written = $digest && (($digest['state'] ?? '') !== 'off');

    if (!$written && empty($chat['options']) && empty($chips) && empty($questions)) {
        $data = pg_dashboard_v2_ai_offline($settings, $manager);
    } else {
        $data = array_merge(array(
            'connected' => false,
            'chip'      => array('text' => lang('Claude · not connected'), 'tone' => ''),
            'notice'    => pg_dashboard_v2_ai_notice($settings, $written),
        ), pg_dashboard_v2_ai_chip_parts($chips, $questions, false));

        if (!empty($chat['options'])) {
            $data['chat'] = $chat;
        }
    }

    if ($digest) {
        $data['digest'] = $digest;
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
    $parts = array(
        'chips'        => pg_dashboard_v2_ai_proposals($viewer),
        // Agent questions asked of the person (agent_question.php), above the proposals.
        'questions'    => pg_dashboard_v2_ai_question_chips(function_exists('ws_agent_questions_for') ? ws_agent_questions_for($viewer, 20) : array()),
        'chat'         => pg_dashboard_v2_ai_chat(pg_dashboard_v2_ai_chat_options($assistants, $chat_channels,
            pg_dashboard_v2_ai_chat_askable($assistants, $chat_channels), defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000),
            pg_dashboard_v2_ai_chat_store(defined('PATH') ? PATH : '/', (int) $user['id'])),
        'agent_active' => pg_dashboard_v2_ai_agent_active(function_exists('ws_agents_list') ? ws_agents_list() : array()),
    );

    $parts['digest'] = pg_dashboard_v2_ai_digest($viewer, $parts['chat']);

    if (!$ready) {
        return array('status' => 'success', 'data' => pg_dashboard_v2_ai_off_data($settings, ((int) $user['role'] < 3), $parts));
    }

    $parts['job_channel'] = pg_dashboard_v2_ai_job_channel($viewer);
    $parts['tag'] = ws_claude_tag();
    $parts['settings'] = $settings;

    return array('status' => 'success', 'data' => pg_dashboard_v2_ai_on_data($parts));
}
