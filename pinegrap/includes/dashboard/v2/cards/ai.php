<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Assistant card, for every assistant of the site. While one works
 * (pg_dashboard_v2_ai_ready_ones()): the daily digest (workspace/digest.php),
 * today's lines, or before they come yesterday's, or why today's failed, to
 * who reads its channel, and to an administrator that it is off; what waits
 * for the person as one list, agent questions first, then the proposals
 * (record changes, ws_ai_changes, and task drafts, ws_ai_drafts), each chip
 * opening its card; a box that gives Claude a job while Claude is connected;
 * the field "Ask the assistant"; while no application agent is active a short
 * note saying what an agent is and where one is connected. The head's chip
 * names one of the assistants that work.
 *
 * While none works: a lead and four tiles of one weight, Pinegrap AI, a model
 * assistant, Claude and an agent, each with the way to its settings for who
 * may open them, and under them what still waits.
 *
 * The field "Ask the assistant" writes into the person's
 * own talk with the assistant (includes/workspace/assistant_talk*.php)
 * through api.php assistant_talk_send, with the place "dashboard", and
 * opens the panel's Assistant column on it; the answer is read there.
 * Under the field, the talk's newest line and "Open the talk". The field is
 * drawn only for a person who may open the talk (ws_talk_open_refusal()).
 *
 * The job is posted through the Workspace's own ws_send action, which
 * checks the channel, the person and the assistant's limits again; nothing
 * here writes.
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
 * The longest text the card's job box takes, in characters.
 */
if (!defined('PG_DASHBOARD_V2_AI_JOB_MAX')) {
    define('PG_DASHBOARD_V2_AI_JOB_MAX', 2000);
}

/**
 * The chips shown, questions and proposals together; the count says how
 * many wait in all.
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
 * The longest text of the talk's newest line under the field, in characters.
 */
if (!defined('PG_DASHBOARD_V2_AI_TALK_LINE')) {
    define('PG_DASHBOARD_V2_AI_TALK_LINE', 80);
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
 * What jobs ask the person to decide on by name, as chips: each change in the
 * words of its card for this reader, so one of a record they may not read says
 * its kind alone, and a page's design by its kind. Pure but for lang().
 *
 * @param array[] $asked   ws_assist_asked()
 * @param array[] $entries message id => ws_changes_map() entries
 * @param array   $types   ws_change_types()
 * @return array[]
 */
function pg_dashboard_v2_ai_asked_chips($asked, $entries, $types)
{
    $chips = array();

    foreach ((array) $asked as $one) {
        $message_id = (int) $one['job']['message_id'];
        $url = pg_dashboard_v2_ai_proposal_url((int) $one['job']['channel_id'], $message_id, 0);
        $time = (int) $one['job']['updated_at'];
        $shown = array_column((array) ($entries[$message_id] ?? array()), null, 'id');

        foreach ($one['changes'] as $id) {
            $entry = (array) ($shown[$id] ?? array());
            $title = pg_dashboard_v2_ai_change_title(array(
                'reason'      => empty($entry['hidden']) ? (string) ($entry['reason'] ?? '') : '',
                'record_type' => (string) ($entry['type'] ?? ''),
                'action'      => (string) ($entry['action'] ?? 'update'),
            ), $types + array('' => array('label' => lang('A record'))));
            $chips[] = pg_dashboard_v2_ai_chip('change', $title, $url, $time);
        }

        for ($page = 0; $page < (int) $one['pages']; $page++) {
            $chips[] = pg_dashboard_v2_ai_chip('change', lang('Page design'), $url, $time);
        }
    }

    return $chips;
}

/**
 * The proposals waiting for the person: changes they asked for and may
 * apply, those of a job whose box names them to decide, and task drafts from their own requests in channels where they may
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
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_decide_record.php');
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

            // A job's change that others decide does not wait for the person.
            if (!ws_assist_decide_mine($viewer, $change)) {
                continue;
            }

            $chips[] = pg_dashboard_v2_ai_chip('change', pg_dashboard_v2_ai_change_title($change, $types),
                pg_dashboard_v2_ai_proposal_url($channel_id, (int) $change['message_id'], $task_id), (int) $change['created_at']);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_told.php');
        $asked = ws_assist_asked($viewer);

        if ($asked) {
            $entries = ws_changes_map($viewer, array_column(array_column($asked, 'job'), 'message_id'));
            $chips = array_merge($chips, pg_dashboard_v2_ai_asked_chips($asked, $entries, $types));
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

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_ai.php');

        if (count($rows) >= (defined('WS_DIGEST_AI_LINES') ? WS_DIGEST_AI_LINES : 8)) {
            break;
        }
    }

    return $rows;
}

/**
 * The picture of the digest's writer: Pinegrap AI's moving one, as it stands
 * once on the card, else the assistant's face (ws_agent_face_of_key()).
 *
 * @param string $writer ai | claude | model:<id>
 * @return array avatar, avatar_kind (agent | mark, '' for a picture shown as it is)
 */
function pg_dashboard_v2_ai_digest_face($writer)
{
    if ($writer === 'ai') {
        return array('avatar' => PATH . SOFTWARE_DIRECTORY . '/assets/images/pinegrap-ai.svg', 'avatar_kind' => '');
    }

    $face = ws_agent_face_of_key($writer);

    return array('avatar' => $face['avatar'], 'avatar_kind' => (string) ($face['avatar_kind'] ?? ''));
}

/**
 * The Assistant card's first part, the daily digest, from what was read.
 * Pure but for lang().
 *
 * @param array $facts digest (ws_digest_config()), writer (its name), admin
 *                     (may switch it on), settings_url, avatar (Pinegrap
 *                     AI's picture), reads (the person reads its channel),
 *                     ready (the writer is ready; true when left out),
 *                     now_hour, quiet (today's sheet had nothing, so
 *                     nothing was asked), today (null, or status, error, rows,
 *                     message_url, message_id), yesterday (null, or rows,
 *                     message_url, message_id), ask (the card's field asks
 *                     the writer: key; or null)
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

    $writer = ws_talk_assistant_known((string) ($digest['writer'] ?? '')) ? (string) $digest['writer'] : 'claude';
    $hour = pg_form_output_time(sprintf('%02d:00', (int) ($digest['hour'] ?? 0)));
    $name = (string) ($facts['writer'] ?? '');
    // Today's is the Site keeper's: at its own time, under its name.
    $keeper = $facts['keeper'] ?? null;

    if ($keeper) {
        $hour = (string) $keeper['when'];
        $name = lang('Site keeper');
    }

    $today = $facts['today'] ?? null;
    $shown = null;
    $data = array(
        'state'   => 'waiting',
        'writer'  => $writer,
        'avatar'  => (string) ($keeper['avatar'] ?? $facts['avatar'] ?? ''),
        // 'agent': a picture of its own, cut to the hexagon.
        'avatar_kind' => $keeper ? '' : (string) ($facts['avatar_kind'] ?? ''),
        'title'   => lang('Today\'s digest'),
        // The hour and the writer's name, as written: never in capitals.
        'meta'    => implode(' · ', array_filter(array($hour, $name), 'strlen')),
        'text'    => '',
        'reason'  => '',
        'rows'    => array(),
        'earlier' => null,
    );

    if ($today && (($today['status'] ?? '') === 'answered') && !empty($today['rows'])) {
        $data['state'] = 'today';
        $data['rows'] = $today['rows'];
        $shown = $today;
    } elseif (!empty($facts['quiet'])) {
        // The sheet had nothing: no request was made, or the one waiting
        // found nothing left as it started.
        $data['state'] = 'today';
        $data['text'] = lang('Nothing needs you today.');
    } elseif ($today && (($today['status'] ?? '') === 'answered')) {
        // Closed with no lines: Claude's no_answer, or its message deleted.
        // It is done, so not "being written" for the rest of the day.
        $data['state'] = 'today';
        $data['text'] = lang('Today\'s digest has no lines to show.');
    } elseif ($today && in_array((string) ($today['status'] ?? ''), array('failed', 'cancelled'), true)) {
        $data['state'] = 'failed';
        $data['text'] = lang('Today\'s digest could not be written.');
        $data['reason'] = (string) ($today['error'] ?? '');
    } elseif ($keeper && !empty($keeper['before']) && ($hour !== '')) {
        $data['text'] = lang(array('string' => 'Today\'s digest comes at {var:1}.', 'vars' => $hour));
    } elseif ($keeper) {
        $data['text'] = lang('Today\'s digest is being written.');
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

        // The question goes into the person's talk through the card's
        // field, which it starts with the words naming the digest.
        if ($ask) {
            $data['ask'] = array(
                'label' => lang('Ask about it'),
                'key'   => (string) ($ask['key'] ?? ''),
                'text'  => ($data['state'] === 'today') ? lang('About today\'s digest:') : lang('About yesterday\'s digest:'),
            );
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
    $row = db_item("SELECT status, error, reply_message_id, requested_by" . (pg_schema_has('ws_ai_requests', 'note_reply') ? ', note_reply' : '') . " FROM ws_ai_requests
        WHERE channel_id = '" . (int) $channel_id . "' AND message_id = 0 AND note_text = '" . e(WS_CLAUDE_SUMMARY_MARK) . "'
            AND created_at >= '" . (int) $from . "' AND created_at < '" . (int) $to . "'"
            . ($answered ? " AND status = 'answered' AND reply_message_id > 0" : '')
            . ws_ai_agent_where($writer) . "
        ORDER BY id DESC LIMIT 1");

    if (!$row) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');
    $out = array('status' => (string) $row['status'], 'error' => ws_fail_said($row), 'rows' => array(), 'message_url' => '', 'message_id' => 0,
        'keeper' => pg_user_id_is_keeper((int) $row['requested_by']));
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
 * @param array      $viewer ws_viewer()
 * @param array|null $talk   pg_dashboard_v2_ai_talk(): the field may ask the writer
 * @return array|null pg_dashboard_v2_ai_digest_data()
 */
function pg_dashboard_v2_ai_digest($viewer, $talk)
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
            $facts['ready'] = ws_digest_writer_ready($writer);
            $facts = pg_dashboard_v2_ai_digest_face($writer) + $facts;
            $facts['now_hour'] = (int) date('G', $now);
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_sheet.php');
            $facts['quiet'] = function_exists('ws_digest_sheet_quiet') && ws_digest_sheet_quiet($digest, $now);
            $facts['today'] = pg_dashboard_v2_ai_digest_request($viewer, $writer, $channel['id'], $midnight, $now + 1, false);
            $facts['yesterday'] = pg_dashboard_v2_ai_digest_request($viewer, $writer, $channel['id'], strtotime('-1 day', $midnight), $midnight, true);
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest.php');
            $keeper = ws_keeper_digest_setting($digest, $now);
            // Its name stands on what it wrote and on the day it holds.
            $facts['keeper'] = ($keeper && ($facts['today'] ? !empty($facts['today']['keeper']) : ($keeper['state'] === 'holds'))) ? $keeper : null;
            // Asked about only where the card's field asks its writer.
            $facts['ask'] = ($talk && (($talk['assistant'] ?? '') === $writer)) ? array('key' => $writer) : null;
        }
    }

    return pg_dashboard_v2_ai_digest_data($facts);
}

/**
 * A line of the talk as plain words: its markup and its marks taken off,
 * the spaces made one. Pure.
 *
 * @param string $html ws_talk_line()'s html
 * @return string
 */
function pg_dashboard_v2_ai_talk_plain($html)
{
    $text = preg_replace('~<(br|/p|/li|/div|/h[1-6]|/blockquote|/pre)\b[^>]*>~i', '$0 ', (string) $html);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return trim(preg_replace('/\s+/u', ' ', $text));
}

/**
 * The field "Ask the assistant" and what stands under it: the talk's
 * newest line as "Pinegrap AI · 15:24 · This week has…", cut to
 * PG_DASHBOARD_V2_AI_TALK_LINE characters, and "Open the talk"; with no
 * line yet, neither. Pure but for lang().
 *
 * @param array      $assistant key, name: the assistant the field asks
 * @param array|null $last      ws_talk_line() of the newest line, null for none
 * @param int        $max       the longest line the talk takes
 * @return array assistant, label, send, max, failed, last (null or line),
 *               open
 */
function pg_dashboard_v2_ai_talk_data($assistant, $last, $max)
{
    $line = null;

    if ($last) {
        $plain = pg_dashboard_v2_ai_talk_plain($last['html'] ?? '');

        // A file sent with no words: its name stands for them.
        if (($plain === '') && !empty($last['file']['name'])) {
            $plain = (string) $last['file']['name'];
        }

        $text = pg_dashboard_v2_ai_cut($plain, PG_DASHBOARD_V2_AI_TALK_LINE);
        $who = !empty($last['mine']) ? lang('You') : (string) ($assistant['name'] ?? '');
        $line = implode(' · ', array_filter(array($who, (string) ($last['time'] ?? ''), $text), 'strlen'));
    }

    return array(
        'assistant' => (string) ($assistant['key'] ?? ''),
        'label'     => lang('Ask the assistant'),
        'send'      => lang('Send'),
        'max'       => (int) $max,
        'failed'    => lang('That could not be sent. Please try again.'),
        'last'      => $line,
        'open'      => ($line !== null) ? lang('Open the talk') : '',
    );
}

/**
 * The field for the person, or null where it is not drawn: before the
 * talk's schema step, with no assistant switched on, or for a person who
 * may not use the assistants. It asks the assistant the panel's column
 * opens on (pg_assistant_panel_pick()); its newest line is read with the
 * card's own load.
 *
 * @param array $viewer ws_viewer()
 * @return array|null pg_dashboard_v2_ai_talk_data()
 */
function pg_dashboard_v2_ai_talk($viewer)
{
    if (!function_exists('ws_talk_ready') || !ws_talk_ready()) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_view.php');

    // The one chosen in the column's picker this session, else the first
    // that is switched on. A chosen model assistant that can be asked no
    // more leaves the field out: its question goes to no other one.
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), pg_assistant_panel_chosen());

    if (($key === '') || (ws_talk_open_refusal(true, $key, !empty($viewer['member']), ws_user_may_use_assistants((int) $viewer['id']), ws_talk_assistant_on($key)) !== '')) {
        return null;
    }

    $talk = ws_talk_find($viewer, $key);

    return pg_dashboard_v2_ai_talk_data(array('key' => $key, 'name' => ws_talk_assistant_name($key)), $talk ? ws_talk_last_line($viewer, $talk) : null,
        defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000);
}

/**
 * The assistants that work on the site, in the order the card names them:
 * those a person can talk with, then the active application agents. Empty,
 * the card shows the ways to connect one. Pure.
 *
 * @param array   $talks  key => name of the ws_talk_assistants() switched on
 * @param array[] $agents ws_agents_list()
 * @return array key (ai | claude | model:<id> | agent:<id>) => name
 */
function pg_dashboard_v2_ai_ready_ones($talks, $agents)
{
    $ready = (array) $talks;

    foreach ((array) $agents as $agent) {
        if (pg_dashboard_v2_ai_agent_active(array($agent))) {
            $ready['agent:' . (int) $agent['id']] = (string) ($agent['name'] ?? '');
        }
    }

    return $ready;
}

/**
 * Which of them the head's chip names, and whether it can answer: the
 * digest's writer, else the first that can. One that is switched on but
 * still lacks something (its key, its licence) cannot; the first of those is
 * named when there is no other. Pure.
 *
 * @param array    $ready  pg_dashboard_v2_ai_ready_ones()
 * @param string[] $whole  keys of the talks' assistants that lack nothing
 * @param string   $writer the digest's writer, '' while there is no digest
 * @return array key (one of $ready, '' without one), able
 */
function pg_dashboard_v2_ai_named_one($ready, $whole, $writer)
{
    $keys = array_map('strval', array_keys((array) $ready));
    $able = array_values(array_filter($keys, function ($key) use ($whole) {
        return (strpos($key, 'agent:') === 0) || in_array($key, (array) $whole, true);
    }));

    if (!$able) {
        return array('key' => $keys[0] ?? '', 'able' => false);
    }

    return array('key' => in_array((string) $writer, $able, true) ? (string) $writer : $able[0], 'able' => true);
}

/**
 * The chip in the card's head: the assistant named and its face, ready or,
 * without a tone, not ready; or that there is none. Pure.
 *
 * @param string $name '' when no assistant is switched on
 * @param array  $face ws_agent_face()
 * @param bool   $able it can answer
 * @return array text, tone, and with an assistant name, avatar, avatar_kind
 */
function pg_dashboard_v2_ai_head_chip($name, $face, $able = true)
{
    if ((string) $name === '') {
        return array('text' => lang('No assistant'), 'tone' => '');
    }

    return array(
        'text'        => $able ? lang(array('string' => '{var:1} · ready', 'vars' => $name)) : lang(array('string' => '{var:1} · not ready', 'vars' => $name)),
        'tone'        => $able ? 'good' : '',
        'name'        => (string) $name,
        'avatar'      => (string) ($face['avatar'] ?? ''),
        // 'agent': a picture of its own, cut to the hexagon.
        'avatar_kind' => (string) ($face['avatar_kind'] ?? ''),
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
 * What waits for the person, as one list: agent questions first, then the
 * proposals, each the newest first, at most PG_DASHBOARD_V2_AI_CHIPS in all;
 * the title counts both, the line under the list says how many of each wait
 * and how many more than are shown. Pure.
 *
 * @param array $chips     every proposal chip
 * @param array $questions every question chip
 * @param bool  $ready     an assistant works: "nothing waits" is said
 * @return array|null title, chips, count; none (the line) when nothing
 *                    waits; null when nothing waits and nothing is said
 */
function pg_dashboard_v2_ai_waiting($chips, $questions, $ready)
{
    $asked = count($questions);
    $proposed = count($chips);

    if (($asked + $proposed) === 0) {
        return $ready ? array('none' => lang('Nothing is waiting for you.')) : null;
    }

    $shown = array_slice(array_merge(pg_dashboard_v2_ai_chips_order($questions), pg_dashboard_v2_ai_chips_order($chips)), 0, PG_DASHBOARD_V2_AI_CHIPS);
    $kinds = array();

    if ($asked > 0) {
        $kinds[] = lang(array('string' => ($asked === 1) ? '{var:1} question' : '{var:1} questions', 'vars' => pg_format_number($asked, 0)));
    }

    if ($proposed > 0) {
        $kinds[] = lang(array('string' => ($proposed === 1) ? '{var:1} proposal' : '{var:1} proposals', 'vars' => pg_format_number($proposed, 0)));
    }

    $count = implode(', ', $kinds);
    $more = $asked + $proposed - count($shown);

    if ($more > 0) {
        $count .= ' · ' . lang(array('string' => '{var:1} more in the Workspace', 'vars' => pg_format_number($more, 0)));
    }

    return array(
        'title' => lang(array('string' => 'Waiting for you · {var:1}', 'vars' => pg_format_number($asked + $proposed, 0))),
        'chips' => $shown,
        'count' => $count,
    );
}

/**
 * The card while no assistant works: the lead, four ways of one weight in a
 * fixed order, the note, and what still waits for the person. A person who
 * may not open the Workspace settings gets no buttons, and in the note's
 * place who turns an assistant on. Pure but for lang().
 *
 * @param bool  $settings  may open the Workspace settings
 * @param array $chips     every proposal chip
 * @param array $questions every question chip
 * @return array
 */
function pg_dashboard_v2_ai_none_data($settings, $chips, $questions)
{
    $images = PATH . SOFTWARE_DIRECTORY . '/assets/images/';
    $marks = $images . 'agent-marks/';
    // The list's Add window: a model and an agent are both started there.
    $add = $settings ? pg_settings_link('workspace_assistants', 'pgset-ws-agent-0') : '';

    $options = array(
        array(
            'name'   => lang('Pinegrap AI'),
            'pill'   => lang('Comes with your licence'),
            'text'   => lang('No account or key elsewhere is needed. Turn it on and it works at once.'),
            'faces'  => array($images . 'pinegrap-ai.svg'),
            'button' => $settings ? array('label' => lang('Turn Pinegrap AI on'), 'url' => pg_settings_workspace_link('ws-ai')) : null,
        ),
        array(
            'name'   => lang('Model assistant'),
            'pill'   => '',
            'text'   => lang('OpenAI, Gemini, Mistral, xAI and others, on your own key. It can be asked after a short test.'),
            'faces'  => array($marks . 'chatgpt.svg', $marks . 'gemini.svg', $marks . 'mistral.svg'),
            'button' => $settings ? array('label' => lang('Connect a model'), 'url' => $add) : null,
        ),
        array(
            'name'   => lang('Claude'),
            'pill'   => '',
            'text'   => lang('Connects with your own Claude account. It takes jobs in a channel and can write the daily digest.'),
            'faces'  => array($marks . 'claude.svg'),
            'button' => $settings ? array('label' => lang('Connect Claude'), 'url' => pg_settings_workspace_link('ws-claude')) : null,
        ),
        array(
            // Not "Agent", whose Turkish is an estate agent's.
            'name'   => lang('AI agent'),
            'pill'   => '',
            'text'   => lang('Your own application, or an agent from outside. It works in the channel where it is mentioned.'),
            'faces'  => array($marks . 'agent.svg'),
            'button' => $settings ? array('label' => lang('Connect an agent'), 'url' => $add) : null,
        ),
    );

    return array(
        'ready'   => false,
        'chip'    => pg_dashboard_v2_ai_head_chip('', array()),
        'lead'    => array(
            'title' => lang('No assistant works on this site yet'),
            'text'  => lang('Turn one on: it writes the daily digest, answers your questions and brings the changes it would make to you for approval first. Several can work together.'),
        ),
        'options' => $options,
        'note'    => $settings ? lang('They all stand under Site Settings › Assistants and agents.') : lang('An administrator turns an assistant on under Site Settings › Assistants and agents.'),
        'waiting' => pg_dashboard_v2_ai_waiting((array) $chips, (array) $questions, false),
    );
}

/**
 * The card while an assistant works: the digest, what waits, the job box
 * and the field; the agent note last while no agent is active. The job box,
 * or the line saying why there is none, is drawn only while Claude is
 * connected. Pure.
 *
 * @param array $parts chip (pg_dashboard_v2_ai_head_chip()), chips, questions,
 *                     digest, claude (Claude is connected), job_channel (id,
 *                     name or null), tag (Claude's), talk, agent_active,
 *                     settings (may open the Workspace settings)
 * @return array
 */
function pg_dashboard_v2_ai_on_data($parts)
{
    $claude = !empty($parts['claude']);
    $channel = $claude ? ($parts['job_channel'] ?? null) : null;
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

    $data = array(
        'ready'   => true,
        'chip'    => $parts['chip'],
        'waiting' => pg_dashboard_v2_ai_waiting((array) ($parts['chips'] ?? array()), (array) ($parts['questions'] ?? array()), true),
        'digest'  => $parts['digest'] ?? null,
        'job'     => $job,
        'no_job'  => ($job || !$claude) ? '' : lang('There is no channel where you may ask Claude. Somebody who manages a channel can allow it from the channel menu.'),
        'talk'    => $parts['talk'] ?? null,
    );

    if (empty($parts['agent_active'])) {
        $data['agent'] = pg_dashboard_v2_ai_agent_note(!empty($parts['settings']));
    }

    return $data;
}

/**
 * The card of a person whose "May use assistants" is off: the digest and
 * what waits stay; no field asks (no talk field, no job box, no "Ask about it"),
 * and the job box's place holds the note. The card without an assistant has
 * none of them and stays as it is. Pure.
 *
 * @param array  $data pg_dashboard_v2_ai_on_data() or _none_data()
 * @param string $note ws_assistants_off_note()
 * @return array
 */
function pg_dashboard_v2_ai_switched_off($data, $note)
{
    if (empty($data['ready'])) {
        return $data;
    }

    unset($data['talk']);
    $data['job'] = null;
    $data['no_job'] = (string) $note;

    if (isset($data['digest']) && is_array($data['digest']) && array_key_exists('ask', $data['digest'])) {
        $data['digest']['ask'] = null;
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
    $settings = !empty($viewer['settings']);
    $chips = pg_dashboard_v2_ai_proposals($viewer);
    // Agent questions asked of the person (agent_question.php), above the proposals.
    $questions = pg_dashboard_v2_ai_question_chips(function_exists('ws_agent_questions_for') ? ws_agent_questions_for($viewer, 20) : array());
    $agents = function_exists('ws_agents_list') ? ws_agents_list() : array();
    $talks = array();

    foreach (ws_talk_assistants() as $key) {
        if (ws_talk_assistant_on($key)) {
            $talks[$key] = ws_talk_assistant_name($key);
        }
    }

    $ready = pg_dashboard_v2_ai_ready_ones($talks, $agents);

    if (!$ready) {
        return array('status' => 'success', 'data' => pg_dashboard_v2_ai_none_data($settings, $chips, $questions));
    }

    // "May use assistants" (ws_user_may_use_assistants()): off, the card
    // asks nothing (pg_dashboard_v2_ai_switched_off()).
    $may_use = ws_user_may_use_assistants($user);
    $talk = pg_dashboard_v2_ai_talk($viewer);
    $digest = pg_dashboard_v2_ai_digest($viewer, $talk);
    $named = pg_dashboard_v2_ai_named_one($ready, function_exists('ws_digest_writers') ? array_keys(ws_digest_writers()) : array(), (string) ($digest['writer'] ?? ''));
    $claude = ws_claude_schema_ready() && ws_claude_ready();
    $data = pg_dashboard_v2_ai_on_data(array(
        'chip'         => pg_dashboard_v2_ai_head_chip($ready[$named['key']], ws_agent_face_of_key($named['key']), $named['able']),
        'chips'        => $chips,
        'questions'    => $questions,
        'digest'       => $digest,
        'claude'       => $claude,
        'job_channel'  => ($claude && $may_use) ? pg_dashboard_v2_ai_job_channel($viewer) : null,
        'tag'          => $claude ? ws_claude_tag() : '',
        'talk'         => $talk,
        'agent_active' => pg_dashboard_v2_ai_agent_active($agents),
        'settings'     => $settings,
    ));

    return array('status' => 'success', 'data' => $may_use ? $data : pg_dashboard_v2_ai_switched_off($data, ws_assistants_off_note()));
}
