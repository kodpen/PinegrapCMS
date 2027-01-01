<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - discussions: a room of its own for talking over one message of
 * a channel, so the channel's conversation does not run on and bury what
 * matters, and the back-and-forth reaches only the people taking part.
 *
 * A discussion is started from a message (a message, a decision, a note or a
 * task card) by anybody who may write in its channel. It is a channel row of
 * kind "thread" tied to that message (ws_threads): the person who started it
 * and the one who wrote the message are in it, staff who read the channel
 * may join it, and those in it may bring in others who read the channel.
 * Nobody else reads it; the channel shows, under the message, that a
 * discussion is going on, who is in it and how far it has got.
 *
 * Everything decided in a discussion belongs to the channel. A message
 * marked as a decision or a note there, and a task opened there, is copied
 * into the channel as well (ws_thread_copies), where it stays when the
 * discussion is gone; the copy follows the original while the discussion
 * lasts and says which discussion it came from. A task opened in a
 * discussion is a task of the channel.
 *
 * The assistants may be asked in a discussion wherever they may be asked in
 * its channel; the first time one is, the channel's message says so. The
 * discussion then follows the last one asked (ws_threads.follow_agent, also
 * set when it was started from an assistant's answer or a request to one):
 * a person's later message there that asks nobody and mentions nobody asks
 * the followed one, without its @name.
 *
 * Anybody in a discussion may conclude it: it is kept as it was, read only,
 * for WS_THREAD_KEEP_DAYS days, and then deleted with everything in it
 * (ws_threads_purge(), run with the scheduled actions). A discussion whose
 * channel is gone is deleted at once. The decisions and tasks it produced
 * stay in the channel.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

/**
 * How long a concluded discussion is kept, in days.
 */
define('WS_THREAD_KEEP_DAYS', 30);

/**
 * The longest title of a discussion (the channel name column).
 */
define('WS_THREAD_TITLE_MAX', 80);

/**
 * The most discussions one purge deletes.
 */
define('WS_THREAD_PURGE_BATCH', 10);

/**
 * How many discussions one statement counts the messages of
 * (ws_threads_counts()): each opens the table twice.
 */
define('WS_THREADS_COUNTED', 50);

/**
 * The id of the channel a discussion is about, 0 for any other channel.
 *
 * @param array|null $channel
 * @return int
 */
function ws_thread_parent_id($channel)
{
    $parent = ws_thread_parent_channel($channel);

    return $parent ? (int) $parent['id'] : 0;
}

/**
 * The channels a search narrowed to one channel reads: the channel and the
 * discussions opened on its messages, which show beside it. Each row found is
 * still checked with ws_can_read_channel() by the search that asks.
 *
 * @param int $channel_id
 * @return int[] the channel first, then its discussions
 */
function ws_channel_search_ids($channel_id)
{
    $channel_id = (int) $channel_id;

    if ($channel_id <= 0) {
        return array();
    }

    $threads = (array) db_values("SELECT channel_id FROM ws_threads WHERE parent_channel_id = '" . $channel_id . "'");

    return array_merge(array($channel_id), array_map('intval', $threads));
}

/**
 * The SQL condition that narrows ws_messages to a search's channels
 * (ws_channel_search_ids()): empty for every channel.
 *
 * @param int[] $channel_ids
 * @return string " AND channel_id ..." or ''
 */
function ws_channel_search_sql($channel_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $channel_ids), function ($id) { return $id > 0; })));

    if (!$ids) {
        return '';
    }

    if (count($ids) === 1) {
        return " AND channel_id = '" . $ids[0] . "'";
    }

    return " AND channel_id IN ('" . implode("', '", $ids) . "')";
}

/**
 * A title as it is kept: one line, at most WS_THREAD_TITLE_MAX characters.
 *
 * @param string $title
 * @return string
 */
function ws_thread_clean_title($title)
{
    return trim(mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $title)), 0, WS_THREAD_TITLE_MAX));
}

/**
 * Why this person may not start a discussion about a message, '' when they
 * may: they write in its channel, the channel is a channel of the team, and
 * the message is one somebody said.
 *
 * @param array $viewer
 * @param array $message
 * @return string
 */
function ws_thread_start_refusal($viewer, $message)
{
    if (!ws_threads_ready()) {
        return lang('The workspace is not installed yet: the database has to be updated first.');
    }

    $channel = ws_channel((int) $message['channel_id']);

    if (!$channel || !in_array((string) $channel['kind'], array('public', 'private'), true)) {
        return lang('A discussion is started from a message of a channel.');
    }

    if (!ws_can_post_channel($viewer, $channel)) {
        return lang('You cannot post in that channel.');
    }

    if (((int) $message['deleted_at'] > 0) || !in_array((string) $message['kind'], array('message', 'decision', 'note', 'task'), true)) {
        return lang('That message could not be found.');
    }

    if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
        return lang('This message is in an earlier version of the conversation, which is kept as it was.');
    }

    return '';
}

/**
 * The discussion about a message, open or concluded, if there is one.
 *
 * @param int $message_id
 * @return array|null
 */
function ws_thread_for_message($message_id)
{
    if (!ws_threads_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_threads WHERE message_id = '" . (int) $message_id . "' ORDER BY channel_id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Starts a discussion about a message: its own room, with the person who
 * starts it and the one who wrote the message in it. A message has one
 * discussion; asked again, the one there is answered.
 *
 * @param array  $viewer
 * @param array  $message
 * @param string $title empty for the first words of the message
 * @return array ok, error, thread_id (the discussion's channel), existing
 */
function ws_thread_start($viewer, $message, $title = '')
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'thread_id' => 0, 'existing' => false);
    };

    $refusal = ws_thread_start_refusal($viewer, $message);

    if ($refusal !== '') {
        return $fail($refusal);
    }

    $existing = ws_thread_for_message($message['id']);

    if ($existing && ws_channel((int) $existing['channel_id'])) {
        return array('ok' => true, 'error' => '', 'thread_id' => (int) $existing['channel_id'], 'existing' => true);
    }

    $channel = ws_channel((int) $message['channel_id']);
    $title = ws_thread_clean_title($title);

    if ($title === '') {
        // The title is every reader's: a message tag reads as its number and
        // every other # tag as its kind's word, never named by the starter's
        // rights (a private channel, a page, a contact). Nor is the record
        // of a request to approve a change.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_titles.php');
        $title = ws_thread_clean_title(ws_plain_excerpt($viewer, ws_app_text_as_read($message['body'], null, null), WS_THREAD_TITLE_MAX, true));
    }

    if (($title === '') && ((int) $message['task_id'] > 0)) {
        $task = ws_task((int) $message['task_id']);
        $title = $task ? ws_thread_clean_title($task['title']) : '';
    }

    if (($title === '') && ((string) $message['file_name'] !== '')) {
        $title = ws_thread_clean_title($message['file_name']);
    }

    if ($title === '') {
        $title = lang('Discussion');
    }

    $now = time();

    db("INSERT INTO ws_channels (name, kind, topic, owner_user_id, contact_id, department_id, created_by, created_at, last_message_at)
        VALUES ('" . e($title) . "', 'thread', '', '" . (int) $viewer['id'] . "', 0, '" . (int) $channel['department_id'] . "',
            '" . (int) $viewer['id'] . "', '" . $now . "', '" . $now . "')");

    $thread_id = (int) mysqli_insert_id(db::$con);

    if ($thread_id <= 0) {
        return $fail(lang('The discussion could not be started.'));
    }

    db("INSERT INTO ws_threads (channel_id, parent_channel_id, message_id, created_by, created_at)
        VALUES ('" . $thread_id . "', '" . (int) $channel['id'] . "', '" . (int) $message['id'] . "', '" . (int) $viewer['id'] . "', '" . $now . "')");

    ws_thread_forget();

    db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, joined_at)
        VALUES ('" . $thread_id . "', '" . (int) $viewer['id'] . "', 'owner', '" . $now . "')");

    // The one who wrote the message takes part, if they still read the
    // channel.
    $author = ($message['sender_kind'] === 'user') ? (int) $message['sender_id'] : 0;

    if (($author > 0) && ($author !== (int) $viewer['id']) && ws_is_team_member($author) && ws_can_read_channel(ws_rights_for_id($author), $channel)) {
        db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, joined_at)
            VALUES ('" . $thread_id . "', '" . $author . "', 'member', '" . $now . "')");
    } else {
        $author = 0;
    }

    // Started from an assistant's answer or a request to one: that
    // assistant follows the discussion.
    if (ws_thread_follow_ready()) {
        ws_thread_follow_set($thread_id, ws_thread_message_agent($message, ws_channel($thread_id)));
    }

    ws_channel_membership_forget();

    $opening_id = ws_message_system($thread_id, lang(array('string' => '{var:1} started this discussion', 'vars' => '<@user:' . (int) $viewer['id'] . '>')));

    // The author's line names the discussion and a message of it, so opening
    // the discussion reads it (ws_channel_notices_read()).
    if ($author > 0) {
        ws_notify($author, 'thread', array('channel_id' => $thread_id, 'message_id' => (int) $opening_id, 'actor_id' => (int) $viewer['id']));
    }

    // The channel's screens draw the message again, with the discussion
    // under it.
    ws_message_touch($message['id']);

    return array('ok' => true, 'error' => '', 'thread_id' => $thread_id, 'existing' => false);
}

/**
 * May this person join a discussion they are not in? Staff who read its
 * channel, while it is open. A private channel opened only for inspection
 * (ws_audit_open()) is read, not taken part in, so it lets nobody into its
 * discussions: the channel must be one the person writes in.
 *
 * @param array $viewer
 * @param array $channel the discussion
 * @return bool
 */
function ws_thread_can_join($viewer, $channel)
{
    return ws_thread_can_join_from($viewer, $channel, ws_thread_parent_channel($channel));
}

/**
 * ws_thread_can_join() with the channel the discussion is about read already.
 *
 * @param array      $viewer
 * @param array      $channel the discussion
 * @param array|null $parent  ws_thread_parent_channel() of it
 * @return bool
 */
function ws_thread_can_join_from($viewer, $channel, $parent)
{
    return $parent && !empty($viewer['member']) && ((int) $viewer['role'] < 3)
        && ((int) $channel['archived_at'] === 0) && ((int) $parent['archived_at'] === 0)
        && !ws_channel_membership($channel['id'], $viewer['id'])
        && ws_can_post_channel($viewer, $parent);
}

/**
 * Joins a discussion.
 *
 * @param array $viewer
 * @param array $channel the discussion
 * @return array ok, error
 */
function ws_thread_join($viewer, $channel)
{
    if (!ws_thread_can_join($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('Access denied.'));
    }

    // What was written before is there to read, and is not new to them, as in
    // a channel one joins (ws_channel_join()): from 0, somebody who left a
    // discussion and came back met every line of it as unread.
    db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, last_read_id, joined_at)
        VALUES ('" . (int) $channel['id'] . "', '" . (int) $viewer['id'] . "', 'member', '" . (int) $channel['last_message_id'] . "', '" . time() . "')");

    ws_channel_membership_forget();

    // Somebody who left it once has what their inbox said about it again.
    ws_inbox_reach_regained($channel, array((int) $viewer['id']));

    ws_message_system($channel['id'], lang(array('string' => '{var:1} joined the discussion', 'vars' => '<@user:' . (int) $viewer['id'] . '>')));

    $thread = ws_thread($channel['id']);

    if ($thread) {
        ws_message_touch((int) $thread['message_id']);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Leaves a discussion. Once nobody is left in it, it is concluded, as if the
 * last one had concluded it (ws_channel_leave(), ws_thread_conclude_left()).
 *
 * @param array $viewer
 * @param array $channel the discussion
 * @return array ok, error
 */
function ws_thread_leave($viewer, $channel)
{
    return ws_channel_leave($viewer, $channel);
}

/**
 * Whether a person leaving a discussion concludes it: it was open and
 * nobody is left in it. Pure.
 *
 * @param int $closed_at the discussion's closed_at, 0 while it is open
 * @param int $remaining the people still in it
 * @return bool
 */
function ws_thread_left_concludes($closed_at, $remaining)
{
    return ((int) $closed_at === 0) && ((int) $remaining === 0);
}

/**
 * After somebody left a discussion, by whatever door (its Leave, the
 * channel's member removal in the API): once nobody is left in it, it is
 * concluded, kept read only and purged after WS_THREAD_KEEP_DAYS days, as if
 * the last one had concluded it. Without this an emptied discussion was only
 * archived and never purged.
 *
 * @param array $channel the discussion
 * @param array $thread  its ws_threads row
 * @param int   $user_id who left last
 * @return bool concluded now
 */
function ws_thread_conclude_left($channel, $thread, $user_id)
{
    if (!is_array($thread) || !ws_thread_left_concludes($thread['closed_at'],
        db_value("SELECT COUNT(*) FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "'"))) {
        return false;
    }

    // The line a person's Conclude writes, naming who left last and the
    // date it is kept until.
    return ws_thread_conclude($channel, $thread, (int) $user_id, function ($purge) use ($user_id) {
        return ws_thread_conclude_line((int) $user_id, $purge);
    });
}

/**
 * The line a person concluding a discussion writes, by its Conclude or by
 * leaving it last. Pure.
 *
 * @param int $user_id who concluded it
 * @param int $purge   when it is deleted
 * @return string
 */
function ws_thread_conclude_line($user_id, $purge)
{
    return lang(array('string' => '{var:1} concluded the discussion. It is kept until {var:2}, then deleted; its decisions and tasks stay in the channel.', 'vars' => array(
        '<@user:' . (int) $user_id . '>', pg_short_time_text((int) $purge, 'date'))));
}

/**
 * Whether the person may conclude a discussion: the checks of
 * ws_thread_close(), with nothing written, so the external API's dry run
 * meets the same refusal. One already concluded is no error.
 *
 * @param array $viewer
 * @param array $channel the discussion
 * @return array ok, error, concluded (it already was)
 */
function ws_thread_close_check($viewer, $channel)
{
    $thread = ws_thread($channel['id']);

    if (!$thread || !ws_channel_membership($channel['id'], $viewer['id'])) {
        return array('ok' => false, 'error' => lang('Only the people in a discussion can conclude it.'), 'concluded' => false);
    }

    return array('ok' => true, 'error' => '', 'concluded' => ((int) $thread['closed_at'] > 0));
}

/**
 * Concludes a discussion: kept, read only, for WS_THREAD_KEEP_DAYS days,
 * then deleted. Anybody in it may.
 *
 * @param array $viewer
 * @param array $channel the discussion
 * @return array ok, error
 */
function ws_thread_close($viewer, $channel)
{
    $checked = ws_thread_close_check($viewer, $channel);

    if (!$checked['ok'] || $checked['concluded']) {
        return array('ok' => $checked['ok'], 'error' => $checked['error']);
    }

    $thread = ws_thread($channel['id']);

    ws_thread_conclude($channel, $thread, (int) $viewer['id'], function ($purge) use ($viewer) {
        return ws_thread_conclude_line((int) $viewer['id'], $purge);
    });

    return array('ok' => true, 'error' => '');
}

/**
 * The write of concluding a discussion, shared by a person's Conclude and
 * an agent's answer: read only from now, deleted after WS_THREAD_KEEP_DAYS
 * days. Only an open discussion is concluded, so two at once write one line.
 *
 * @param array    $channel   the discussion
 * @param array    $thread    its ws_threads row
 * @param int      $closed_by the person who concluded it, or asked for it
 * @param callable $line      the system line, given the purge time
 * @return bool concluded now
 */
function ws_thread_conclude($channel, $thread, $closed_by, $line)
{
    $now = time();
    $purge = strtotime('+' . WS_THREAD_KEEP_DAYS . ' days', $now);

    db("UPDATE ws_threads SET closed_at = '" . $now . "', closed_by = '" . (int) $closed_by . "', purge_at = '" . $purge . "'
        WHERE channel_id = '" . (int) $channel['id'] . "' AND closed_at = 0");

    $concluded = (mysqli_affected_rows(db::$con) >= 1);

    ws_thread_forget();

    if (!$concluded) {
        return false;
    }

    ws_message_system($channel['id'], $line($purge));
    db("UPDATE ws_channels SET archived_at = '" . $now . "' WHERE id = '" . (int) $channel['id'] . "'");

    ws_message_touch((int) $thread['message_id']);

    return true;
}

/**
 * The one sentence an agent is told about concluding a discussion: the app
 * agent's brief and the model assistant's answer tool both read it. Pure.
 *
 * @return string
 */
function ws_thread_agent_close_sentence()
{
    return 'When a person in this discussion asks you to conclude (close) it, answer with conclude true: your answer, or no_answer, is written first and the discussion is then concluded at their request; never conclude it unasked.';
}

/**
 * The one sentence an agent is told about offering to conclude a discussion
 * unasked: the app agent's brief and the model assistant's answer tool both
 * read it. Pure.
 *
 * @return string
 */
function ws_thread_agent_offer_sentence()
{
    return 'When you think this discussion has reached its end and nobody asked you to conclude it, you may answer with offer_conclude true: a Conclude the discussion button then stands under your answer for a person in it to press.';
}

/**
 * Why an agent may not conclude a discussion for a request, '' when it may:
 * the request was asked in an open discussion, by a message of the person
 * the request names, written by that person (not a guest, an application,
 * a mail or an OAuth connection), who is in the discussion. Pure.
 *
 * @param array|null $thread   ws_threads row of the request's channel, null for a channel
 * @param array      $row      ws_ai_requests
 * @param array|null $message  the asking message
 * @param bool       $asker_in the person who asked is in the discussion
 * @return string
 */
function ws_thread_agent_close_problem($thread, $row, $message, $asker_in)
{
    if (!is_array($thread)) {
        return lang('Only a request asked in a discussion can conclude it.');
    }

    if ((int) ($thread['closed_at'] ?? 0) > 0) {
        return lang('The discussion is already concluded.');
    }

    if (!is_array($message) || ((int) ($message['id'] ?? 0) <= 0) || ((int) ($message['deleted_at'] ?? 0) > 0)
        || ((int) $message['channel_id'] !== (int) $thread['channel_id'])) {
        return lang('No message in the discussion asked for it.');
    }

    if (!ws_message_by_person($message) || ((int) $message['sender_id'] !== (int) ($row['requested_by'] ?? 0)) || ((int) ($row['requested_by'] ?? 0) <= 0)) {
        return lang('Only a person in the discussion can ask an agent to conclude it.');
    }

    if (!$asker_in) {
        return lang('The person who asked is not in the discussion, so it cannot be concluded at their request.');
    }

    return '';
}

/**
 * Whether an agent's offer to conclude shows to a reader under its message:
 * the discussion is open, the reader is in it, and the message is the
 * newest offer made in it. Pure.
 *
 * @param array|null $thread     ws_threads row
 * @param bool       $member     the reader is in the discussion
 * @param int        $message_id the message the offer is tied to
 * @param int        $newest_id  the newest offer's message in the discussion
 * @return bool
 */
function ws_thread_offer_shown($thread, $member, $message_id, $newest_id)
{
    return is_array($thread) && ((int) ($thread['closed_at'] ?? 0) === 0) && $member
        && ((int) $message_id > 0) && ((int) $message_id === (int) $newest_id);
}

/**
 * Ties an agent's offer to conclude the discussion to its answer: one
 * ws_refs row (ref_type conclude_offer, ref_id the discussion), read by no
 * record list, so no column is needed. Inserted beside the answer's own
 * tags rather than through ws_refs_store(), which replaces them; an edit of
 * the answer stores its tags again and drops the offer.
 *
 * @param int $message_id the agent's answer
 * @param int $thread_id  the discussion
 */
function ws_thread_offer_store($message_id, $thread_id)
{
    if (((int) $message_id <= 0) || ((int) $thread_id <= 0)) {
        return;
    }

    db("INSERT INTO ws_refs (source_type, source_id, channel_id, ref_type, ref_id, created_at)
        VALUES ('message', '" . (int) $message_id . "', '" . (int) $thread_id . "', 'conclude_offer', '" . (int) $thread_id . "', '" . time() . "')");
}

/**
 * The offers to conclude a discussion among the messages drawn, as the
 * reader sees them (ws_thread_offer_shown()): message id => thread_id.
 *
 * @param array $viewer
 * @param int[] $ids message ids
 * @return array
 */
function ws_thread_offers_map($viewer, $ids)
{
    $ids = array_filter(array_map('intval', (array) $ids));

    if (empty($ids)) {
        return array();
    }

    $links = (array) db_items("SELECT source_id, ref_id FROM ws_refs
        WHERE source_type = 'message' AND ref_type = 'conclude_offer' AND source_id IN (" . implode(',', $ids) . ")");
    $out = array();
    $newest = array();

    foreach ($links as $link) {
        $thread_id = (int) $link['ref_id'];

        if (!isset($newest[$thread_id])) {
            $newest[$thread_id] = (int) db_value("SELECT MAX(r.source_id) FROM ws_refs r
                INNER JOIN ws_messages m ON m.id = r.source_id AND m.deleted_at = 0
                WHERE r.source_type = 'message' AND r.ref_type = 'conclude_offer' AND r.ref_id = '" . $thread_id . "'");
        }

        if (ws_thread_offer_shown(ws_thread($thread_id), (bool) ws_channel_membership($thread_id, $viewer['id']), (int) $link['source_id'], $newest[$thread_id])) {
            $out[(int) $link['source_id']] = array('thread_id' => $thread_id);
        }
    }

    return $out;
}

/**
 * Why an agent may not offer to conclude a discussion under its answer, ''
 * when it may: the same asker rule as concluding (a person in the
 * discussion asked, ws_thread_agent_close_problem()), and words under which
 * the button can stand.
 *
 * @param array $row      ws_ai_requests
 * @param bool  $has_text the answer writes a message
 * @return string
 */
function ws_thread_offer_problem($row, $has_text)
{
    if (!$has_text) {
        return lang('An offer to conclude the discussion goes under an answer with words.');
    }

    return ws_thread_close_for_agent($row, '', true)['error'];
}

/**
 * Concludes the discussion an agent was asked in, after its answer was
 * written: closed_by is the person who asked, and the system line names the
 * agent and that person. Refused (with the reason, and a line in the open
 * discussion saying so) unless ws_thread_agent_close_problem() allows it.
 *
 * @param array  $row    ws_ai_requests: the request the agent answers
 * @param string $handle the agent's handle, without @
 * @param bool   $check  only check, write nothing (a dry run)
 * @return array ok, error
 */
function ws_thread_close_for_agent($row, $handle, $check = false)
{
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;
    $thread = ws_channel_is_thread($channel) ? ws_thread($channel['id']) : null;
    $message = ((int) ($row['message_id'] ?? 0) > 0) ? ws_message((int) $row['message_id']) : null;
    $asker = (int) ($row['requested_by'] ?? 0);
    $parent = $thread ? ws_thread_parent_channel($channel) : null;
    // A disabled account stands for nobody, as for every read of an assistant.
    $reader = (($asker > 0) && !pg_user_id_is_disabled($asker)) ? ws_change_viewer_for_id($asker) : null;
    $asker_in = $thread && $parent && $reader && ws_channel_membership($channel['id'], $asker) && ws_can_read_channel($reader, $parent);
    $problem = ws_thread_agent_close_problem($thread, $row, $message, $asker_in);
    $who = '@' . trim((string) $handle);

    if (($problem === '') && !$check) {
        ws_thread_conclude($channel, $thread, $asker, function ($purge) use ($who, $asker) {
            return lang(array('string' => '{var:1} concluded the discussion at {var:2}\'s request. It is kept until {var:3}, then deleted; its decisions and tasks stay in the channel.', 'vars' => array(
                $who, '<@user:' . $asker . '>', pg_short_time_text($purge, 'date'))));
        });
    }

    // Told in the open discussion, so the people in it see why it stays open.
    if (($problem !== '') && !$check && $thread && ((int) $thread['closed_at'] === 0)) {
        ws_message_system($channel['id'], lang(array('string' => '{var:1} did not conclude the discussion: {var:2}', 'vars' => array($who, $problem))));
    }

    return array('ok' => ($problem === ''), 'error' => $problem);
}

/**
 * Whether the person may give a discussion this title: the checks of
 * ws_thread_rename(), with nothing written.
 *
 * @param array  $viewer
 * @param array  $channel the discussion
 * @param string $title
 * @return array ok, error, title (cleaned), field ('' when the person may not change it, title)
 */
function ws_thread_rename_check($viewer, $channel, $title)
{
    $thread = ws_thread($channel['id']);
    $title = ws_thread_clean_title($title);

    if (!$thread || !ws_can_post_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('Only the people in a discussion can change it.'), 'title' => $title, 'field' => '');
    }

    if ($title === '') {
        return array('ok' => false, 'error' => lang('A discussion needs a title.'), 'title' => $title, 'field' => 'title');
    }

    return array('ok' => true, 'error' => '', 'title' => $title, 'field' => '');
}

/**
 * Renames a discussion. Anybody in it may, while it is open.
 *
 * @param array  $viewer
 * @param array  $channel the discussion
 * @param string $title
 * @return array ok, error
 */
function ws_thread_rename($viewer, $channel, $title)
{
    $checked = ws_thread_rename_check($viewer, $channel, $title);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    $thread = ws_thread($channel['id']);
    $title = $checked['title'];

    db("UPDATE ws_channels SET name = '" . e($title) . "' WHERE id = '" . (int) $channel['id'] . "'");
    db("UPDATE ws_thread_copies SET title = '" . e($title) . "' WHERE thread_channel_id = '" . (int) $channel['id'] . "'");

    ws_message_touch((int) $thread['message_id']);

    // The rename's line in the discussion (channel_state_lines.php).
    ws_channel_state_lines_write($channel, (int) $viewer['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * Notes that an assistant was asked in a discussion: the channel's message
 * says so from then on.
 *
 * @param array  $channel the discussion
 * @param string $agent   ai | claude
 */
function ws_thread_assistant_asked($channel, $agent)
{
    $thread = ws_channel_is_thread($channel) ? ws_thread($channel['id']) : null;

    if (!$thread) {
        return;
    }

    $agents = array_filter(explode(',', (string) $thread['assistants']));

    if (in_array($agent, $agents, true)) {
        return;
    }

    $agents[] = ($agent === 'claude') ? 'claude' : 'ai';

    db("UPDATE ws_threads SET assistants = '" . e(implode(',', array_unique($agents))) . "' WHERE channel_id = '" . (int) $channel['id'] . "'");
    ws_thread_forget();

    ws_message_touch((int) $thread['message_id']);
}

/**
 * Is ws_threads.follow_agent there (2026.11.0, 11.0.113)? The files land
 * before the upgrade runs, so every read and write asks first.
 *
 * @return bool
 */
function ws_thread_follow_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_threads_ready() && pg_schema_has('ws_threads', 'follow_agent');
    }

    return $ready;
}

/**
 * An agent's key as follow_agent keeps it: claude, ai, mcp:<server id>, or
 * a registry agent's agent:<id> / model:<id> (the value its requests carry,
 * ws_agent_request_value()); '' for anything else.
 *
 * @param string $agent
 * @return string
 */
function ws_thread_follow_clean($agent)
{
    $agent = strtolower(trim((string) $agent));

    if (($agent === 'claude') || ($agent === 'ai')) {
        return $agent;
    }

    return preg_match('/^(mcp|agent|model):([1-9][0-9]{0,9})$/', $agent, $match) ? $match[1] . ':' . (int) $match[2] : '';
}

/**
 * Is the key a registry agent's (agent:<id> or model:<id>)? Pure.
 *
 * @param string $agent a clean key
 * @return bool
 */
function ws_thread_follow_is_registry($agent)
{
    return (strpos((string) $agent, 'agent:') === 0) || (strpos((string) $agent, 'model:') === 0);
}

/**
 * The row among those reaching a discussion (ws_agent_reach_rows()) that
 * belongs to a registry agent's key; null when none does. Pure.
 *
 * @param array[] $rows
 * @param string  $agent agent:<id> | model:<id>
 * @return array|null
 */
function ws_thread_follow_reach_pick($rows, $agent)
{
    foreach ((array) $rows as $row) {
        if (function_exists('ws_agent_request_value') && (ws_agent_request_value($row) === (string) $agent)) {
            return $row;
        }
    }

    return null;
}

/**
 * The registry agents a message names among the rows reaching its channel:
 * their @handle as a word or their application's tag. The rows' other wake
 * rules never count: only a name starts a follow. Pure.
 *
 * @param array[] $rows ws_agent_reach_rows(), in their id order
 * @param string  $body normalised
 * @return string[] agent:<id> | model:<id>
 */
function ws_thread_agents_named($rows, $body)
{
    $out = array();

    foreach ((array) $rows as $row) {
        $value = function_exists('ws_agent_request_value') ? ws_agent_request_value($row) : '';

        if (($value !== '') && ws_agent_wake_matches(array_merge($row, array('wake_rule' => 'mention')), $body, false)) {
            $out[] = $value;
        }
    }

    return $out;
}

/**
 * Does the agent reach the discussion? Claude, Pinegrap AI and MCP agents
 * check their own rights when asked; a registry agent only while a row
 * reaches it (its own, or the channel's it is about), read live.
 *
 * @param array|null $channel the discussion
 * @param string     $agent   a clean key
 * @param array[]|null $rows  ws_agent_reach_rows() of the discussion when read already
 * @return bool
 */
function ws_thread_follow_reaches($channel, $agent, $rows = null)
{
    if (!ws_thread_follow_is_registry($agent)) {
        return $agent !== '';
    }

    return function_exists('ws_agent_reach_rows') && (ws_thread_follow_reach_pick($rows ?? ws_agent_reach_rows($channel), $agent) !== null);
}

/**
 * The agent a discussion follows, '' for none.
 *
 * @param int $channel_id the discussion
 * @return string
 */
function ws_thread_follow_agent($channel_id)
{
    if (!ws_thread_follow_ready()) {
        return '';
    }

    $agent = ws_thread_follow_clean(db_value("SELECT follow_agent FROM ws_threads WHERE channel_id = '" . (int) $channel_id . "'"));

    // A registry agent that no longer reaches the discussion is not followed.
    return (ws_thread_follow_is_registry($agent) && !ws_thread_follow_reaches(ws_channel((int) $channel_id), $agent)) ? '' : $agent;
}

/**
 * Sets the agent a discussion follows; '' follows nobody.
 *
 * @param int    $channel_id the discussion
 * @param string $agent      claude | ai | mcp:<server id> | agent:<id> | model:<id> | ''
 */
function ws_thread_follow_set($channel_id, $agent)
{
    if (!ws_thread_follow_ready()) {
        return;
    }

    db("UPDATE ws_threads SET follow_agent = '" . e(ws_thread_follow_clean($agent)) . "' WHERE channel_id = '" . (int) $channel_id . "'");
    ws_thread_forget();
}

/**
 * The handle an agent is written with: @Claude, @ai, an MCP server's @alias
 * or a registry agent's @handle; '' for an agent that is not there any more
 * or, a registry agent, does not reach the discussion.
 *
 * @param string     $agent   claude | ai | mcp:<server id> | agent:<id> | model:<id>
 * @param array|null $channel the discussion, for a registry agent
 * @param array[]|null $rows  ws_agent_reach_rows() of the discussion when read already
 * @return string
 */
function ws_thread_follow_handle($agent, $channel = null, $rows = null)
{
    $agent = ws_thread_follow_clean($agent);

    if (ws_thread_follow_is_registry($agent)) {
        $row = (is_array($channel) && function_exists('ws_agent_reach_rows')) ? ws_thread_follow_reach_pick($rows ?? ws_agent_reach_rows($channel), $agent) : null;

        return ($row && ((string) ($row['handle'] ?? '') !== '')) ? '@' . (string) $row['handle'] : '';
    }

    if ($agent === 'claude') {
        return '@Claude';
    }

    if ($agent === 'ai') {
        return '@ai';
    }

    if (($agent === '') || !function_exists('ws_mcp_server')) {
        return '';
    }

    $server = ws_mcp_server((int) substr($agent, 4));

    return (is_array($server) && ((string) ($server['alias'] ?? '') !== '')) ? '@' . (string) $server['alias'] : '';
}

/**
 * The agent Follow again brings back to a discussion that follows nobody:
 * the one asked last there, else the one its message belongs to, else the
 * last assistant noted on it.
 *
 * @param array $thread the ws_threads row
 * @return string agent key, '' for none
 */
function ws_thread_follow_last($thread)
{
    $id = (int) $thread['channel_id'];
    $channel = ws_channel($id);

    return ws_threads_follow_last(array($thread), array($id => $channel), array($id => function_exists('ws_agent_reach_rows') ? ws_agent_reach_rows($channel) : array()))[$id];
}

/**
 * ws_thread_follow_last() of several discussions: the last request of each,
 * the messages they are about and what those answer are read in one query
 * each, however many discussions are asked.
 *
 * @param array[] $threads  ws_threads rows
 * @param array   $channels discussion id => ws_channels row, null when gone
 * @param array   $reach    discussion id => ws_agent_reach_rows()
 * @return string[] discussion id => agent key, '' for none
 */
function ws_threads_follow_last($threads, $channels, $reach)
{
    $out = array();
    $about = array();

    foreach ((array) $threads as $thread) {
        $out[(int) $thread['channel_id']] = '';
    }

    if (!$out) {
        return $out;
    }

    $mcp = function_exists('ws_mcp_agent_ready') && ws_mcp_agent_ready();

    foreach ((array) db_items("SELECT r.channel_id, r.agent" . ($mcp ? ", r.mcp_server_id" : "") . " FROM ws_ai_requests r
        INNER JOIN (SELECT MAX(id) AS id FROM ws_ai_requests WHERE channel_id IN (" . implode(',', array_keys($out)) . ") GROUP BY channel_id) newest ON newest.id = r.id") as $row) {
        $id = (int) $row['channel_id'];
        $agent = ((string) $row['agent'] === 'mcp') ? 'mcp:' . (int) ($row['mcp_server_id'] ?? 0) : (string) $row['agent'];
        $agent = ws_thread_follow_clean($agent);

        // A registry agent comes back only while it reaches the discussion.
        if (($agent !== '') && ws_thread_follow_reaches($channels[$id] ?? null, $agent, $reach[$id] ?? array())) {
            $out[$id] = $agent;
        }
    }

    foreach ((array) $threads as $thread) {
        if (($out[(int) $thread['channel_id']] === '') && ((int) $thread['message_id'] > 0)) {
            $about[(int) $thread['message_id']] = (int) $thread['message_id'];
        }
    }

    $messages = $about ? array_column((array) db_items("SELECT * FROM ws_messages WHERE id IN (" . implode(',', $about) . ")"), null, 'id') : array();
    $read = ws_thread_messages_read($messages);

    foreach ((array) $threads as $thread) {
        $id = (int) $thread['channel_id'];
        $message = $messages[(int) $thread['message_id']] ?? null;

        if ($out[$id] !== '') {
            continue;
        }

        // A registry agent counts only while it reaches the discussion.
        $out[$id] = $message ? ws_thread_message_agent($message, $channels[$id] ?? null, $reach[$id] ?? array(), $read[(int) $message['id']]) : '';

        if ($out[$id] === '') {
            $noted = array_values(array_filter(explode(',', (string) $thread['assistants'])));
            $out[$id] = empty($noted) ? '' : ws_thread_follow_clean((string) end($noted));
        }
    }

    return $out;
}

/**
 * What ws_thread_message_agent() asks of messages beyond their own rows,
 * read together: the requests each of them answered, the message each
 * replies to, and the MCP server whose answer that one was.
 *
 * @param array[] $messages ws_messages rows
 * @return array message id => registry (the agent:<id> or model:<id> it answered for, ''),
 *               server (the MCP agent's server it answered for, 0),
 *               parent (ws_messages row or null), parent_server (server id, 0)
 */
function ws_thread_messages_read($messages)
{
    $parent_ids = array();
    $out = array();

    foreach ((array) $messages as $message) {
        $out[(int) $message['id']] = array('registry' => '', 'server' => 0, 'parent' => null, 'parent_server' => 0);

        if ((int) $message['parent_id'] > 0) {
            $parent_ids[(int) $message['parent_id']] = (int) $message['parent_id'];
        }
    }

    if (!$out) {
        return $out;
    }

    $parents = $parent_ids ? array_column((array) db_items("SELECT id, sender_kind, sender_id, deleted_at FROM ws_messages
        WHERE id IN (" . implode(',', $parent_ids) . ")"), null, 'id') : array();
    $servers = array();
    $requests = array_column((array) db_items("SELECT id, reply_message_id, agent, status, " . ((function_exists('ws_mcp_ready') && ws_mcp_ready()) ? "mcp_server_id" : "0 AS mcp_server_id") . " FROM ws_ai_requests
        WHERE reply_message_id IN (" . implode(',', array_keys($out + $parent_ids)) . ")"), null, 'id');

    // Oldest first, so the newest request of a message is the one kept.
    ksort($requests);

    foreach ($requests as $row) {
        $id = (int) $row['reply_message_id'];
        $server_id = (int) $row['mcp_server_id'];

        if (isset($out[$id]) && ((string) $row['status'] === 'answered')) {
            if (preg_match('/^(agent|model):/', (string) $row['agent'])) {
                $out[$id]['registry'] = (string) $row['agent'];
            } elseif ((string) $row['agent'] === 'mcp') {
                $out[$id]['server'] = $server_id;
            }
        }

        if (($server_id > 0) && in_array((string) $row['agent'], array('ai', 'mcp'), true)) {
            $servers[$id] = $server_id;
        }
    }

    foreach ((array) $messages as $message) {
        $id = (int) $message['id'];
        $out[$id]['parent'] = $parents[(int) $message['parent_id']] ?? null;
        $out[$id]['parent_server'] = ((int) $message['parent_id'] > 0) ? ($servers[(int) $message['parent_id']] ?? 0) : 0;
    }

    return $out;
}

/**
 * Is the message a reply was written to an application's own, and still
 * there, as ws_claude_answers_claude() and ws_ai_answers_ai() ask it. Pure.
 *
 * @param array|null $parent the message replied to
 * @param int        $app_id
 * @return bool
 */
function ws_thread_answers_app($parent, $app_id)
{
    return is_array($parent) && ((int) $app_id > 0) && ((string) $parent['sender_kind'] === 'app')
        && ((int) $parent['sender_id'] === (int) $app_id) && ((int) $parent['deleted_at'] === 0);
}

/**
 * What the header of a discussion says about the agent it follows, and what
 * the person reading it may do: anybody in an open discussion may stop the
 * following or bring the last agent back.
 *
 * @param string $followed the agent followed now, '' for none
 * @param string $last     the agent Follow again brings back (ws_thread_follow_last())
 * @param bool   $mine     the reader is in the discussion
 * @param bool   $closed   the discussion is concluded
 * @return array follow (agent key or ''), again (agent key or ''), can_change (bool)
 */
function ws_thread_follow_state($followed, $last, $mine, $closed)
{
    $followed = ws_thread_follow_clean($followed);
    $again = ($followed === '') ? ws_thread_follow_clean($last) : '';

    return array(
        'follow'     => $followed,
        'again'      => $again,
        'can_change' => $mine && !$closed && (($followed !== '') || ($again !== '')),
    );
}

/**
 * Why a person may not stop or start the following of a discussion: '' when
 * they may. The panel and the API ask the same.
 *
 * @param array $viewer
 * @param array $channel the discussion
 * @param bool  $follow  follow again (true) or stop (false)
 * @return string
 */
function ws_thread_follow_refusal($viewer, $channel, $follow)
{
    $thread = ws_channel_is_thread($channel) ? ws_thread($channel['id']) : null;

    if (!$thread) {
        return lang('That discussion could not be found.');
    }

    if (!ws_thread_follow_ready()) {
        return lang('The workspace is not installed yet: the database has to be updated first.');
    }

    if (!ws_channel_membership($channel['id'], $viewer['id'])) {
        return lang('Only the people in a discussion can change it.');
    }

    if (((int) $thread['closed_at'] > 0) || ((int) $channel['archived_at'] > 0)) {
        return lang('The discussion was concluded.');
    }

    // Nothing is written in a discussion of an archived channel, and the
    // change writes a line in it.
    if ((int) (ws_thread_parent_channel($channel)['archived_at'] ?? 1) > 0) {
        return lang('This channel is archived. It can be read but not written in.');
    }

    if ($follow && (ws_thread_follow_agent($channel['id']) === '') && (ws_thread_follow_last($thread) === '')) {
        return lang('No assistant was asked in this discussion yet.');
    }

    return '';
}

/**
 * Stops the following of a discussion, or brings the last agent back. The
 * discussion gets a line saying who did it; nothing changes when it is as
 * asked already.
 *
 * @param array $viewer
 * @param array $channel the discussion
 * @param bool  $follow  follow again (true) or stop (false)
 * @return array ok, error, follow (agent key or '')
 */
function ws_thread_follow_change($viewer, $channel, $follow)
{
    $error = ws_thread_follow_refusal($viewer, $channel, $follow);

    if ($error !== '') {
        return array('ok' => false, 'error' => $error, 'follow' => '');
    }

    $thread = ws_thread($channel['id']);
    $now = ws_thread_follow_agent($channel['id']);
    $agent = $follow ? (($now !== '') ? $now : ws_thread_follow_last($thread)) : '';

    if ($agent === $now) {
        return array('ok' => true, 'error' => '', 'follow' => $now);
    }

    ws_thread_follow_set($channel['id'], $agent);

    $handle = ws_thread_follow_handle($follow ? $agent : $now, $channel);
    $handle = ($handle !== '') ? $handle : lang('the assistant');
    $who = '<@user:' . (int) $viewer['id'] . '>';

    ws_message_system($channel['id'], $follow
        ? lang(array('string' => '{var:1} asked {var:2} to follow the discussion again', 'vars' => array($who, $handle)))
        : lang(array('string' => '{var:1} stopped {var:2} following the discussion', 'vars' => array($who, $handle))));

    ws_message_touch((int) $thread['message_id']);

    return array('ok' => true, 'error' => '', 'follow' => $agent);
}

/**
 * The agents a message asks by name or by answering one of their answers,
 * as ws_message_ask_assistants() asks them: Claude, then an MCP server that
 * is an agent itself or Pinegrap AI, then, given the channel, the registry
 * agents reaching it that it names (ws_thread_agents_named(), by id). The
 * last of them is followed.
 *
 * @param string     $body       normalised (ws_tokens_normalise())
 * @param int        $message_id
 * @param array|null $channel    the discussion; null leaves registry agents out
 * @param array[]|null $rows     ws_agent_reach_rows() of the discussion when read already
 * @param array|null $read       the message's ws_thread_messages_read() entry when read already
 * @return string[] agent keys
 */
function ws_thread_agents_asked($body, $message_id, $channel = null, $rows = null, $read = null)
{
    $out = array();

    if (function_exists('ws_claude_schema_ready') && ws_claude_schema_ready() && (ws_claude_asked($body)
        || ($read ? ws_thread_answers_app($read['parent'], ws_claude_config()['app_id']) : ws_claude_answers_claude($message_id)))) {
        $out[] = 'claude';
    }

    $server = function_exists('ws_mcp_ask_server') ? ws_mcp_ask_server($body, $message_id, $read ? $read['parent_server'] : null) : null;

    if ($server && function_exists('ws_mcp_agent_mode') && ws_mcp_agent_ready() && ws_mcp_agent_mode($server)) {
        $out[] = 'mcp:' . (int) $server['id'];
    } elseif ($server || (function_exists('ws_ai_schema_ready') && ws_ai_schema_ready() && (ws_ai_asked($body)
        || ($read ? ws_thread_answers_app($read['parent'], ws_ai_config()['app_id']) : ws_ai_answers_ai($message_id))))) {
        // Pinegrap AI, with a server's tools or without.
        $out[] = 'ai';
    }

    if (is_array($channel) && function_exists('ws_agent_reach_rows')) {
        $out = array_merge($out, ws_thread_agents_named($rows ?? ws_agent_reach_rows($channel), $body));
    }

    return $out;
}

/**
 * A registry agent's key as a discussion takes it from an answer: kept
 * while one of the rows reaching the discussion is the agent's, else ''.
 * Pure.
 *
 * @param string  $value the answered request's ws_ai_requests.agent
 * @param array[] $rows  ws_agent_reach_rows() of the discussion
 * @return string agent:<id> | model:<id> | ''
 */
function ws_thread_answer_agent($value, $rows)
{
    $agent = ws_thread_follow_clean($value);

    return (ws_thread_follow_is_registry($agent) && (ws_thread_follow_reach_pick($rows, $agent) !== null)) ? $agent : '';
}

/**
 * The registry agent whose application wrote a message, as a discussion
 * started from it takes it: the first row reaching the discussion whose
 * application wrote it, else ''. A message a person wrote has none. Pure.
 *
 * @param array   $message ws_messages row: sender_kind, sender_id
 * @param array[] $rows    ws_agent_reach_rows() of the discussion, in their id order
 * @return string agent:<id> | model:<id> | ''
 */
function ws_thread_writer_agent($message, $rows)
{
    $app_id = (int) ($message['sender_id'] ?? 0);

    if (((string) ($message['sender_kind'] ?? '') !== 'app') || ($app_id <= 0)) {
        return '';
    }

    foreach ((array) $rows as $row) {
        $value = function_exists('ws_agent_request_value') ? ws_agent_request_value($row) : '';

        if (($value !== '') && ((int) ($row['app_id'] ?? 0) === $app_id)) {
            return $value;
        }
    }

    return '';
}

/**
 * The agent a message belongs to as a discussion started from it sees it:
 * the one that wrote it as an answer, the registry agent whose application
 * wrote it, or the last one it asks. Given the discussion, a registry agent
 * counts too, while a row reaches it.
 *
 * @param array      $message
 * @param array|null $channel the discussion; null leaves registry agents out
 * @param array[]|null $rows  ws_agent_reach_rows() of the discussion when read already
 * @param array|null $read    the message's ws_thread_messages_read() entry when read already
 * @return string agent key, '' for none
 */
function ws_thread_message_agent($message, $channel = null, $rows = null, $read = null)
{
    $read = $read ?? ws_thread_messages_read(array($message))[(int) $message['id']];

    // A registry agent's or model assistant's answer, found by the request
    // it answered; one that does not reach the discussion is nobody's.
    if (is_array($channel) && function_exists('ws_agents_ready') && ws_agents_ready() && function_exists('ws_agent_reach_rows')) {
        $rows = $rows ?? ws_agent_reach_rows($channel);

        if ($read['registry'] !== '') {
            return ws_thread_answer_agent($read['registry'], $rows);
        }

        // A message an agent's application wrote by itself, not as an answer.
        $writer = ws_thread_writer_agent($message, $rows);

        if ($writer !== '') {
            return $writer;
        }
    }

    if ((string) $message['sender_kind'] === 'app') {
        $app_id = (int) $message['sender_id'];

        if (function_exists('ws_claude_schema_ready') && ws_claude_schema_ready() && ($app_id === (int) ws_claude_config()['app_id'])) {
            return 'claude';
        }

        if (function_exists('ws_ai_schema_ready') && ws_ai_schema_ready() && ($app_id === (int) ws_ai_config()['app_id'])) {
            return 'ai';
        }

        return '';
    }

    // An MCP agent's answer is posted in the name of the person who asked.
    if (function_exists('ws_mcp_agent_ready') && ws_mcp_agent_ready() && ($read['server'] > 0)) {
        return 'mcp:' . $read['server'];
    }

    $asked = ws_thread_agents_asked(ws_tokens_normalise(trim((string) $message['body'])), (int) $message['id'], $channel, $rows, $read);

    return empty($asked) ? '' : (string) end($asked);
}

/**
 * Whom a message in a discussion leaves followed, and whom it asks as the
 * followed one. An agent asked by name becomes the followed one (the last
 * one asked); a person's message that asks nobody and mentions nobody asks
 * the followed agent. A message an application or a bot wrote asks nobody,
 * so two agents never answer each other.
 *
 * An assistant whose request is held for the writer's "Remember / Do not
 * remember" card (assistant_talk_channel.php) is not followed by that line:
 * the person has not yet agreed to talk with it. A line that names only held
 * assistants leaves the follow as it was and asks nobody.
 *
 * @param string   $followed the agent followed now, '' for none
 * @param string[] $asked    the agents the message asks (ws_thread_agents_asked())
 * @param bool     $person   a person wrote it
 * @param bool     $mentions it mentions colleagues, teams or applications
 * @param string[] $held     assistants whose request waits for the card (ai, claude)
 * @return array follow (agent key or ''), ask (agent key or '')
 */
function ws_thread_follow_decide($followed, $asked, $person, $mentions, $held = array())
{
    $followed = ws_thread_follow_clean($followed);

    if (!$person) {
        return array('follow' => $followed, 'ask' => '');
    }

    $all = array_values(array_filter(array_map('ws_thread_follow_clean', (array) $asked)));
    $asked = array_values(array_diff($all, array_map('strval', (array) $held)));

    if (!empty($asked)) {
        return array('follow' => (string) end($asked), 'ask' => '');
    }

    if (!empty($all)) {
        return array('follow' => $followed, 'ask' => '');
    }

    return array('follow' => $followed, 'ask' => $mentions ? '' : $followed);
}

/**
 * Applies a discussion line to the followed agent: the one place a line
 * sets the follow, used by a send (ws_message_ask_assistants()) and by the
 * card's Remember once the held line is queued (ws_talk_memory_choose()).
 *
 * @param array    $channel    the discussion
 * @param int      $message_id
 * @param string   $body       normalised
 * @param string[] $named      the agents the line asks (ws_thread_agents_asked())
 * @param string[] $held       assistants whose request waits for the card
 * @return array ws_thread_follow_decide(); follow '' and ask '' outside a
 *               discussion or before the schema holds the follow
 */
function ws_thread_follow_line($channel, $message_id, $body, $named, $held = array())
{
    if (!ws_channel_is_thread($channel) || !ws_thread_follow_ready()) {
        return array('follow' => '', 'ask' => '');
    }

    $followed = ws_thread_follow_agent($channel['id']);
    $decision = ws_thread_follow_decide($followed, $named, ws_message_by_person(ws_message((int) $message_id)), ws_thread_body_mentions($body), $held);

    if ($decision['follow'] !== $followed) {
        ws_thread_follow_set($channel['id'], $decision['follow']);
    }

    return $decision;
}

/**
 * Whether a message mentions anybody: a colleague, a team or an application.
 *
 * @param string $body normalised
 * @return bool
 */
function ws_thread_body_mentions($body)
{
    foreach (ws_tokens($body) as $token) {
        if ($token['sigil'] === '@') {
            return true;
        }
    }

    return false;
}

/**
 * What a new message does with the followed agent's open requests in the
 * discussion. One sent (a run took it, or it waits for its asker's
 * approval) or one that asked by name is answered with the latest messages
 * read: no new request. Otherwise a new request is queued for the latest
 * message, and the queued ones that only followed are dropped once it is,
 * so the answer goes to the latest message and the agent answers once.
 *
 * @param array[] $open rows: id, status (queued | sent), named (its message asked the agent by name)
 * @return array queue (bool), drop (request ids)
 */
function ws_thread_follow_pending_plan($open)
{
    $drop = array();

    foreach ((array) $open as $row) {
        if (((string) $row['status'] !== 'queued') || !empty($row['named'])) {
            return array('queue' => false, 'drop' => array());
        }

        $drop[] = (int) $row['id'];
    }

    return array('queue' => true, 'drop' => $drop);
}

/**
 * Asks the agent a discussion follows about a person's message that asks
 * nobody: the usual checks of each agent stay (allowed there, waiting
 * limits, an MCP server's account; a registry agent's reach, own-message
 * rule, brakes and push door), only its name need not be written.
 *
 * @param array  $viewer
 * @param array  $channel    the discussion
 * @param int    $message_id
 * @param string $body       normalised
 * @param string $agent      the followed agent's key
 * @return string claude | agent (an MCP agent) | ai | the registry agent's
 *                agent:<id> / model:<id>: whose request was queued, '' for none
 */
function ws_thread_follow_ask($viewer, $channel, $message_id, $body, $agent)
{
    $agent = ws_thread_follow_clean($agent);

    if (($agent === '') || !ws_thread_follow_reaches($channel, $agent)) {
        return '';
    }

    $server_id = (strpos($agent, 'mcp:') === 0) ? (int) substr($agent, 4) : 0;
    $where = ($server_id > 0)
        ? " AND agent = 'mcp' AND mcp_server_id = '" . $server_id . "'"
        : ws_ai_agent_where($agent);

    $open = array();

    // Only requests a message asked: a registry agent's scheduled wake made
    // in this discussion (message_id 0) answers no message here, so it must
    // neither hold the new message back nor be dropped in its favour.
    foreach ((array) db_items("SELECT id, message_id, status, note_text FROM ws_ai_requests
        WHERE channel_id = '" . (int) $channel['id'] . "' AND message_id > 0 AND status IN ('queued', 'sent')" . $where) as $row) {
        $asked = ws_message((int) $row['message_id']);
        $named = $asked && in_array($agent, ws_thread_agents_asked(ws_tokens_normalise(trim((string) $asked['body'])), (int) $asked['id'], $channel), true);
        // Made of messages that waited (agent_wait.php): dropped, they would be lost.
        $named = $named || !empty(ws_agent_waited_of($row));
        $open[] = array('id' => (int) $row['id'], 'status' => (string) $row['status'], 'named' => $named, 'message_id' => (int) $row['message_id']);
    }

    $plan = ws_thread_follow_pending_plan($open);

    if (!$plan['queue']) {
        return '';
    }

    if (ws_thread_follow_is_registry($agent)) {
        // Its own wake path, never Pinegrap AI's.
        $queued = function_exists('ws_agent_after_send') && in_array($agent, ws_agent_after_send($viewer, $channel, $message_id, $body, $agent), true);
        $kind = $agent;
    } elseif ($agent === 'claude') {
        $queued = function_exists('ws_claude_after_send') && ws_claude_after_send($viewer, $channel, $message_id, $body, true);
        $kind = 'claude';
    } elseif ($server_id > 0) {
        $queued = function_exists('ws_mcp_agent_after_send') && (ws_mcp_agent_after_send($viewer, $channel, $message_id, $body, $server_id) === true);
        $kind = 'agent';
    } else {
        $queued = function_exists('ws_ai_after_send') && ws_ai_after_send($viewer, $channel, $message_id, $body, true);
        $kind = 'ai';
    }

    if (!$queued) {
        return '';
    }

    foreach ($open as $row) {
        if (in_array($row['id'], $plan['drop'], true)) {
            db("DELETE FROM ws_ai_requests WHERE id = '" . $row['id'] . "' AND status = 'queued'");
            ws_message_touch($row['message_id']);
        }
    }

    return $kind;
}

/**
 * Whether deleting a message ends the follow it started: the agent it named
 * last is the followed one, the agent has not answered in the discussion
 * since, and no later message still there names it. Pure.
 *
 * @param string   $followed    the agent followed now, '' for none
 * @param string[] $named       the agents the deleted message asked (ws_thread_agents_asked())
 * @param bool     $answered    the followed agent answered in the discussion since the message
 * @param bool     $named_since a later message still there names the followed agent
 * @return bool
 */
function ws_thread_follow_delete_ends($followed, $named, $answered, $named_since)
{
    $followed = ws_thread_follow_clean($followed);
    $named = array_values(array_filter(array_map('ws_thread_follow_clean', (array) $named)));

    return ($followed !== '') && !empty($named) && ((string) end($named) === $followed) && !$answered && !$named_since;
}

/**
 * A person's message deleted in a discussion: when its name started the
 * follow and the agent has not answered since (ws_thread_follow_delete_ends()),
 * the discussion follows nobody again, as after Stop, and the agent's open
 * request for that message is cancelled. Follow again can bring it back.
 *
 * @param array $message the ws_messages row as it was before the delete (body kept)
 * @return bool whether the follow ended
 */
function ws_thread_follow_message_deleted($message)
{
    if (!ws_thread_follow_ready() || !ws_message_by_person($message)) {
        return false;
    }

    $channel = ws_channel((int) $message['channel_id']);

    if (!$channel || !ws_channel_is_thread($channel)) {
        return false;
    }

    $followed = ws_thread_follow_agent($channel['id']);
    $message_id = (int) $message['id'];
    $named = ws_thread_agents_asked(ws_tokens_normalise(trim((string) $message['body'])), $message_id, $channel);

    // Most deletes name nobody followed: nothing more is read for them.
    if (!ws_thread_follow_delete_ends($followed, $named, false, false)) {
        return false;
    }

    $server_id = (strpos($followed, 'mcp:') === 0) ? (int) substr($followed, 4) : 0;
    $where = ($server_id > 0)
        ? " AND agent = 'mcp' AND mcp_server_id = '" . $server_id . "'"
        : ws_ai_agent_where($followed);

    $answered = (int) db_value("SELECT COUNT(*) FROM ws_ai_requests
        WHERE channel_id = '" . (int) $channel['id'] . "' AND message_id >= '" . $message_id . "' AND status = 'answered'" . $where) > 0;

    $named_since = false;

    foreach ((array) db_items("SELECT id, body FROM ws_messages
        WHERE channel_id = '" . (int) $channel['id'] . "' AND id > '" . $message_id . "' AND deleted_at = 0 AND sender_kind = 'user'
        ORDER BY id LIMIT 200") as $row) {
        if (in_array($followed, ws_thread_agents_asked(ws_tokens_normalise(trim((string) $row['body'])), (int) $row['id'], $channel), true)) {
            $named_since = true;
            break;
        }
    }

    if (!ws_thread_follow_delete_ends($followed, $named, $answered, $named_since)) {
        return false;
    }

    ws_thread_follow_set($channel['id'], '');

    if (function_exists('ws_agent_request_cancel')) {
        foreach ((array) db_values("SELECT id FROM ws_ai_requests
            WHERE channel_id = '" . (int) $channel['id'] . "' AND message_id = '" . $message_id . "' AND status IN ('queued', 'sent', 'running')" . $where) as $request_id) {
            ws_agent_request_cancel((int) $request_id, lang('The message that asked was deleted.'));
        }
    }

    // The bar under the channel message drops its follow line.
    $thread = ws_thread($channel['id']);

    if ($thread) {
        ws_message_touch((int) $thread['message_id']);
    }

    return true;
}

/**
 * Whether the discussion panel's look brings the head and the agents again:
 * the follow the panel shows ($known, null when the look sent none) is no
 * longer the one followed now. Pure.
 *
 * @param string|null $known the follow the panel shows
 * @param string      $now   ws_thread_follow_agent()
 * @return bool
 */
function ws_thread_follow_sync_changed($known, $now)
{
    return ($known !== null) && (ws_thread_follow_clean($known) !== ws_thread_follow_clean($now));
}

/**
 * What ws_thread_present() asks of discussions, read together: one query a
 * kind of row, however many discussions are asked. Nothing here decides what
 * the person may see: who may join, who is in a discussion and which agent
 * reaches it is asked of the same functions as for one.
 *
 * @param array   $viewer
 * @param array[] $threads  ws_threads rows
 * @param array   $channels discussion id => its ws_channels row
 * @return array discussion id => parent (the channel it is about or null), people (user ids),
 *               total, last_at, unread, reach (ws_agent_reach_rows()), followed, last
 */
function ws_threads_read($viewer, $threads, $channels)
{
    $threads = array_column((array) $threads, null, 'channel_id');

    if (!$threads) {
        return array();
    }

    $ids = implode(',', array_map('intval', array_keys($threads)));
    $rooms = ws_channels_by_ids(array_column($threads, 'parent_channel_id'));
    $people = array();
    $members = &ws_channel_membership_rows();
    $generation = (int) ($GLOBALS['ws_membership_generation'] ?? 0) . ':';
    $me = ':' . ws_person_key($viewer['id']);

    foreach ((array) db_items("SELECT * FROM ws_channel_members WHERE channel_id IN (" . $ids . ")
        ORDER BY channel_id, role = 'owner' DESC, joined_at, user_id") as $row) {
        $people[(int) $row['channel_id']][(int) $row['user_id']] = $row;
    }

    // ws_channel_membership() answers for the person from these rows.
    foreach ($threads as $id => $thread) {
        if (!array_key_exists($generation . (int) $id . $me, $members)) {
            $members[$generation . (int) $id . $me] = $people[$id][(int) $viewer['id']] ?? null;
        }
    }

    unset($members);

    $ready = ws_thread_follow_ready();
    $last_read = array();
    $registry = array();
    $parents = array();
    $again = array();
    $out = array();

    foreach ($threads as $id => $thread) {
        $member = ws_channel_membership($id, $viewer['id']);
        $parent = $rooms[(int) $thread['parent_channel_id']] ?? null;
        $parent = ($parent && !ws_channel_is_thread($parent)) ? $parent : null;
        $followed = $ready ? ws_thread_follow_clean($thread['follow_agent'] ?? '') : '';
        $open = $member && ((int) $thread['closed_at'] === 0) && $parent && ((int) $parent['archived_at'] === 0);

        $last_read[$id] = $member ? (int) $member['last_read_id'] : null;
        $parents[$id] = $parent ? (int) $parent['id'] : 0;
        $registry[$id] = ws_thread_follow_is_registry($followed);
        $again[$id] = $ready && $open;
        $out[$id] = array('parent' => $parent, 'people' => array_keys($people[$id] ?? array()), 'reach' => array(), 'followed' => $followed, 'last' => '');
    }

    foreach (array_chunk($last_read, WS_THREADS_COUNTED, true) as $some) {
        foreach (ws_threads_counts($viewer, $some) as $id => $counts) {
            $out[$id] += $counts;
        }
    }

    // Read only where an agent is followed by its registry key, or Follow
    // again looks for one to bring back.
    $asked = array_filter($parents, function ($id) use ($registry, $again, $out) {
        return $registry[$id] || ($again[$id] && ($out[$id]['followed'] === ''));
    }, ARRAY_FILTER_USE_KEY);

    foreach (function_exists('ws_agent_reach_rows_map') ? ws_agent_reach_rows_map($asked, $rooms) : array() as $id => $rows) {
        $out[$id]['reach'] = $rows;
    }

    $wanted = array();

    foreach ($threads as $id => $thread) {
        if (!ws_thread_follow_reaches($channels[$id] ?? null, $out[$id]['followed'], $out[$id]['reach'])) {
            $out[$id]['followed'] = '';
        }

        if ($again[$id] && ($out[$id]['followed'] === '')) {
            $wanted[$id] = $thread;
        }
    }

    foreach (ws_threads_follow_last($wanted, $channels, array_column(array_map(function ($id) use ($out) {
        return array('id' => $id, 'reach' => $out[$id]['reach']);
    }, array_keys($wanted)), 'reach', 'id')) as $id => $agent) {
        $out[$id]['last'] = $agent;
    }

    return $out;
}

/**
 * How many messages discussions hold, when the last was written and how many
 * of them a person has not read, in one statement: a count for each
 * discussion, joined with UNION ALL, so that each walks idx_channel. One
 * grouped count can leave that index for the whole table when a single
 * discussion holds very many messages.
 *
 * @param array $viewer
 * @param array $last_read discussion id => the person's last_read_id, null for one they are not in
 * @return array discussion id => total, last_at, unread
 */
function ws_threads_counts($viewer, $last_read)
{
    // A group of files counts once, by its head.
    $where = "deleted_at = 0 AND sender_kind <> 'system'" . ws_file_group_counted_sql();
    $selects = array();
    $out = array();

    foreach ((array) $last_read as $id => $read_id) {
        $id = (int) $id;
        $out[$id] = array('total' => 0, 'last_at' => 0, 'unread' => 0);
        $selects[] = "SELECT " . $id . " AS channel_id, 0 AS is_unread, COUNT(*) AS total, MAX(created_at) AS last_at
            FROM ws_messages WHERE channel_id = '" . $id . "' AND " . $where;

        if ($read_id !== null) {
            $selects[] = "SELECT " . $id . ", 1, COUNT(*), 0
                FROM ws_messages WHERE channel_id = '" . $id . "' AND id > '" . (int) $read_id . "' AND " . $where . "
                AND NOT (sender_kind = 'user' AND sender_id = '" . (int) $viewer['id'] . "')" . ws_unread_hidden_sql($viewer['id']);
        }
    }

    foreach ($selects ? (array) db_items(implode("\nUNION ALL\n", $selects)) : array() as $row) {
        if ((int) $row['is_unread'] === 1) {
            $out[(int) $row['channel_id']]['unread'] = (int) $row['total'];
        } else {
            $out[(int) $row['channel_id']]['total'] = (int) $row['total'];
            $out[(int) $row['channel_id']]['last_at'] = (int) $row['last_at'];
        }
    }

    return $out;
}

/**
 * A discussion as the screens show it: in the channel under its message,
 * and at the head of its own panel.
 *
 * @param array $viewer
 * @param array $thread  the ws_threads row
 * @param array $channel the discussion's channel row
 * @param array|null $read the discussion's ws_threads_read() entry; a list reads all of them first
 * @return array
 */
function ws_thread_present($viewer, $thread, $channel, $read = null)
{
    $read = $read ?? ws_threads_read($viewer, array($thread), array((int) $channel['id'] => $channel))[(int) $channel['id']];
    $member = ws_channel_membership($channel['id'], $viewer['id']);
    $closed = ((int) $thread['closed_at'] > 0);
    // Stop and Follow again write a line, which an archived channel's
    // discussion does not take (ws_thread_follow_refusal()).
    $parent_archived = ((int) ($read['parent']['archived_at'] ?? 1) > 0);
    $agents = array_values(array_filter(explode(',', (string) $thread['assistants'])));
    $follow = ws_thread_follow_state($read['followed'], $read['last'], (bool) $member, $closed || $parent_archived);
    $names = array();

    foreach ($agents as $agent) {
        $names[] = ($agent === 'claude') ? 'Claude' : 'Pinegrap AI';
    }

    return array(
        'id'         => (int) $channel['id'],
        'title'      => (string) $channel['name'],
        'channel_id' => (int) $thread['parent_channel_id'],
        'message_id' => (int) $thread['message_id'],
        'people'     => array_values(ws_people(array_slice($read['people'], 0, 8))),
        'count'      => $read['total'],
        'last'       => ($read['last_at'] > 0) ? ws_time_label($read['last_at']) : '',
        'unread'     => $read['unread'],
        'mine'       => (bool) $member,
        'can_join'   => ws_thread_can_join_from($viewer, $channel, $read['parent']),
        'closed'     => $closed,
        'closed_text' => $closed ? lang(array('string' => 'Concluded by {var:1} on {var:2}; kept until {var:3}', 'vars' => array(
            ws_person_name($thread['closed_by']), pg_short_time_text((int) $thread['closed_at'], 'date'), pg_short_time_text((int) $thread['purge_at'], 'date')))) : '',
        'assistants' => $names,
        'follow'     => $follow['follow'],
        'follow_handle' => ws_thread_follow_handle($follow['follow'], $channel, $read['reach']),
        'follow_again' => $follow['again'],
        'follow_again_handle' => ws_thread_follow_handle($follow['again'], $channel, $read['reach']),
        'can_follow' => $follow['can_change'],
    );
}

/**
 * The message a discussion is about, as its panel draws it for this reader
 * (who reads the discussion, so its channel too): who wrote it, when, its
 * text and the name of its file. Nothing under a message of the channel
 * (reactions, cards, the discussion itself) is read for it.
 *
 * @param array $viewer
 * @param array $channel the discussion
 * @return array|null null when it is no longer there
 */
function ws_thread_about($viewer, $channel)
{
    $thread = ws_thread((int) $channel['id']);
    $message = $thread ? ws_message((int) $thread['message_id']) : null;
    $drawn = $message ? ws_message_payloads($viewer, array($message), array('hidden_as_deleted' => true, 'words' => true)) : array();

    if (!isset($drawn[0])) {
        return null;
    }

    return array_intersect_key($drawn[0], array_flip(array('id', 'channel_id', 'deleted', 'sender', 'time', 'html'))) + array(
        'file' => (!$drawn[0]['deleted'] && ((int) $message['file_id'] > 0)) ? array('name' => (string) $message['file_name']) : null,
    );
}

/**
 * The discussions about these messages, for the bar under each.
 *
 * @param array $viewer
 * @param int[] $message_ids
 * @return array message id => ws_thread_present()
 */
function ws_threads_map($viewer, $message_ids)
{
    $message_ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));

    if (empty($message_ids) || !ws_threads_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT t.*, c.id AS c_id, c.name AS c_name, c.archived_at AS c_archived
        FROM ws_threads t
        INNER JOIN ws_channels c ON c.id = t.channel_id
        WHERE t.message_id IN (" . implode(',', $message_ids) . ")");

    return array_column(ws_threads_present($viewer, $rows, ws_channels_by_ids(array_column($rows, 'channel_id'))), null, 'message_id');
}

/**
 * ws_thread_present() of several discussions, what it asks read together
 * (ws_threads_read()), and the people it names in one query.
 *
 * @param array   $viewer
 * @param array[] $threads  ws_threads rows
 * @param array   $channels discussion id => ws_channels row; one that is gone is left out
 * @return array discussion id => ws_thread_present(), in the order of the rows
 */
function ws_threads_present($viewer, $threads, $channels)
{
    $threads = array_filter((array) $threads, function ($thread) use ($channels) {
        return !empty($channels[(int) $thread['channel_id']]);
    });
    $read = ws_threads_read($viewer, $threads, $channels);
    $people = array();
    $out = array();

    foreach ($threads as $thread) {
        $people[] = array_slice($read[(int) $thread['channel_id']]['people'], 0, 8);
        $people[] = array((int) $thread['closed_by']);
    }

    // ws_people() keeps who it read.
    ws_people($people ? array_merge(...$people) : array());

    foreach ($threads as $thread) {
        $id = (int) $thread['channel_id'];
        $out[$id] = ws_thread_present($viewer, $thread, $channels[$id], $read[$id]);
    }

    return $out;
}

/**
 * Of these messages of a channel, the ones that are copies of what was
 * decided in a discussion: which discussion, and whether it is still there.
 *
 * @param int[] $message_ids
 * @return array message id => title, thread_id (0 once deleted), open
 */
function ws_thread_copies_map($message_ids)
{
    $message_ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));

    if (empty($message_ids) || !ws_threads_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT p.channel_message_id, p.thread_channel_id, p.title, t.closed_at, t.channel_id AS alive
        FROM ws_thread_copies p
        LEFT JOIN ws_threads t ON t.channel_id = p.thread_channel_id
        WHERE p.channel_message_id IN (" . implode(',', $message_ids) . ")") as $row) {
        $out[(int) $row['channel_message_id']] = array(
            'title'     => (string) $row['title'],
            'thread_id' => ($row['alive'] !== null) ? (int) $row['thread_channel_id'] : 0,
            'open'      => ($row['alive'] !== null) && ((int) $row['closed_at'] === 0),
        );
    }

    return $out;
}

/**
 * The open discussions this person is in, for the sidebar: the newest
 * first, with what they have not read. Empty when there are none, and the
 * sidebar leaves its section out then.
 *
 * @param array $viewer
 * @return array[]
 */
function ws_threads_for($viewer)
{
    if (!ws_threads_ready() || empty($viewer['member'])) {
        return array();
    }

    $me = (int) $viewer['id'];
    $rows = (array) db_items("SELECT c.id, c.name, c.last_message_at, m.last_read_id, t.parent_channel_id, t.message_id, p.name AS parent_name, p.kind AS parent_kind
        FROM ws_channel_members m
        INNER JOIN ws_channels c ON c.id = m.channel_id AND c.kind = 'thread' AND c.archived_at = 0
        INNER JOIN ws_threads t ON t.channel_id = c.id AND t.closed_at = 0
        INNER JOIN ws_channels p ON p.id = t.parent_channel_id AND p.archived_at = 0
        WHERE m.user_id = '" . $me . "'
        ORDER BY c.last_message_at DESC, c.id DESC
        LIMIT 50");

    // The channels the discussions are about and the person's membership of
    // them are read together, before each is asked for.
    $parents = ws_channels_by_ids(array_column($rows, 'parent_channel_id'));
    ws_channels_can_read_ahead($viewer, $parents);

    // A discussion of a channel the person no longer reads waits until they
    // read it again.
    $rows = array_values(array_filter($rows, function ($row) use ($viewer, $parents) {
        return ws_can_read_channel($viewer, $parents[(int) $row['parent_channel_id']] ?? null);
    }));

    $unread = ws_threads_unread($me, array_column($rows, 'last_read_id', 'id'));
    $out = array();

    foreach ($rows as $row) {
        $out[] = array(
            'id'         => (int) $row['id'],
            'title'      => (string) $row['name'],
            'channel_id' => (int) $row['parent_channel_id'],
            'channel'    => (string) $row['parent_name'],
            'message_id' => (int) $row['message_id'],
            'unread'     => $unread[(int) $row['id']] ?? 0,
            'last_message_at' => (int) $row['last_message_at'],
        );
    }

    return $out;
}

/**
 * How many messages of each discussion a person has not read, in one
 * statement however many are asked: a count for each discussion, joined with
 * UNION ALL, so that each walks idx_channel from the person's own place. One
 * grouped count over all of them leaves that index for the whole table when
 * a single discussion holds very many unread messages.
 *
 * @param int            $user_id
 * @param array<int,int> $last_read discussion id => the person's last_read_id
 * @return array<int,int> discussion id => unread
 */
function ws_threads_unread($user_id, $last_read)
{
    $user_id = (int) $user_id;
    $where = "deleted_at = 0 AND sender_kind <> 'system' AND NOT (sender_kind = 'user' AND sender_id = '" . $user_id . "')"
        // A group of files counts once, by its head.
        . ws_file_group_counted_sql()
        // A message deleted for oneself is no longer there to read.
        . ws_unread_hidden_sql($user_id);
    $counts = array();

    foreach ((array) $last_read as $channel_id => $read_id) {
        $counts[] = "SELECT " . (int) $channel_id . " AS channel_id, COUNT(*) AS unread FROM ws_messages
            WHERE channel_id = '" . (int) $channel_id . "' AND id > '" . (int) $read_id . "' AND " . $where;
    }

    if (!$counts) {
        return array();
    }

    return array_map('intval', array_column((array) db_items(implode("\nUNION ALL\n", $counts)), 'unread', 'channel_id'));
}

/**
 * Keeps the channel's copy of a message of a discussion in step with it: a
 * decision, a note or a task card of the discussion has a copy in the
 * channel, written as by the same person, marked by the same person; one
 * that is no longer any of those, or is deleted, takes its copy away. A copy
 * somebody deleted in the channel stays deleted.
 *
 * @param int $message_id a message of a discussion (any other is left alone)
 */
function ws_thread_copy_sync($message_id)
{
    if (!ws_threads_ready()) {
        return;
    }

    $message = ws_message((int) $message_id);
    $channel = $message ? ws_channel((int) $message['channel_id']) : null;
    $parent = ws_thread_parent_channel($channel);

    if (!$parent) {
        return;
    }

    $copy = db_item("SELECT * FROM ws_thread_copies WHERE thread_message_id = '" . (int) $message['id'] . "'");
    $copied = is_array($copy) ? ws_message((int) $copy['channel_message_id']) : null;
    $wanted = ((int) $message['deleted_at'] === 0) && in_array((string) $message['kind'], array('decision', 'note', 'task'), true);
    $locked = function_exists('ws_changes_ready') && ws_changes_ready();

    if (!$wanted) {
        if ($copied && ((int) $copied['deleted_at'] === 0)) {
            db("UPDATE ws_messages SET body = '', file_id = 0, file_name = '', deleted_at = '" . time() . "' WHERE id = '" . (int) $copied['id'] . "'");
            db("DELETE FROM ws_refs WHERE source_type = 'message' AND source_id = '" . (int) $copied['id'] . "'");
            ws_message_touch($copied['id']);
        }

        if (is_array($copy)) {
            db("DELETE FROM ws_thread_copies WHERE channel_message_id = '" . (int) $copy['channel_message_id'] . "'");
        }

        return;
    }

    if ($copied) {
        if ((int) $copied['deleted_at'] > 0) {
            return;
        }

        db("UPDATE ws_messages SET
                kind = '" . e($message['kind']) . "',
                body = '" . e($message['body']) . "',
                task_id = '" . (int) $message['task_id'] . "',
                file_id = '" . (int) $message['file_id'] . "',
                file_name = '" . e($message['file_name']) . "',
                marked_by = '" . (int) $message['marked_by'] . "',
                marked_at = '" . (int) $message['marked_at'] . "'"
                . (ws_marks_kind_ready() ? ", marked_by_kind = '" . (ws_mark_by_app($message) ? 'app' : 'user') . "'" : '')
                . ($locked ? ", locked = '" . (int) ($message['locked'] ?? 0) . "'" : '') . "
            WHERE id = '" . (int) $copied['id'] . "'");

        ws_refs_store('message', (int) $copied['id'], (int) $parent['id'], ws_tokens($message['body']), (int) $message['created_at'], ws_tokens($copied['body']));
        ws_message_touch($copied['id']);

        return;
    }

    $now = time();
    $unattended = (strpos((string) ($message['asked_place'] ?? ''), WS_MESSAGE_UNATTENDED) === 0);

    db("INSERT INTO ws_messages (channel_id, parent_id, sender_kind, sender_id, kind, body, task_id, file_id, file_name,
            marked_by, marked_at, created_at" . ($locked ? ', locked' : '') . ($unattended ? ', asked_place' : '') . ")
        VALUES ('" . (int) $parent['id'] . "', 0, '" . e($message['sender_kind']) . "', '" . (int) $message['sender_id'] . "',
            '" . e($message['kind']) . "', '" . e($message['body']) . "', '" . (int) $message['task_id'] . "',
            '" . (int) $message['file_id'] . "', '" . e($message['file_name']) . "',
            '" . (int) $message['marked_by'] . "', '" . (int) $message['marked_at'] . "', '" . $now . "'"
            . ($locked ? ", '" . (int) ($message['locked'] ?? 0) . "'" : '')
            . ($unattended ? ", '" . WS_MESSAGE_UNATTENDED . "'" : '') . ")");

    $copy_id = (int) mysqli_insert_id(db::$con);

    if ($copy_id <= 0) {
        return;
    }

    // An agent's mark stays the agent's in the channel's copy.
    if (ws_marks_kind_ready() && ws_mark_by_app($message)) {
        db("UPDATE ws_messages SET marked_by_kind = 'app' WHERE id = '" . $copy_id . "'");
    }

    db("UPDATE ws_channels SET last_message_id = '" . $copy_id . "', last_message_at = '" . $now . "' WHERE id = '" . (int) $parent['id'] . "'");
    db("INSERT INTO ws_thread_copies (channel_message_id, thread_channel_id, thread_message_id, title, created_at)
        VALUES ('" . $copy_id . "', '" . (int) $channel['id'] . "', '" . (int) $message['id'] . "', '" . e((string) $channel['name']) . "', '" . $now . "')");

    // Which of its contacts are of the message's day, the message's own tags
    // say; the copy has none yet.
    $tokens = ws_tokens($message['body']);
    $dated = ws_ref_contacts_dated('message', (int) $message['id'], $tokens);
    ws_refs_store('message', $copy_id, (int) $parent['id'], $tokens, (int) $message['created_at'], array_filter($tokens, function ($token) use ($dated) {
        return ($token['type'] === 'contact') && in_array((int) $token['id'], $dated, true);
    }));

    // A task card: the task's own message is the channel's, which outlives
    // the discussion.
    if ((int) $message['task_id'] > 0) {
        db("UPDATE ws_tasks SET source_message_id = '" . $copy_id . "'
            WHERE id = '" . (int) $message['task_id'] . "' AND source_message_id IN (0, '" . (int) $message['id'] . "')");
    }
}

/**
 * Deletes the discussions whose time is up, and those whose channel is
 * gone, with everything said in them. What they decided stays in the
 * channel (ws_thread_copies keeps the title the copies show). A few at a
 * time; run with the scheduled actions.
 *
 * @param int $limit
 * @return int how many were deleted
 */
function ws_threads_purge($limit = WS_THREAD_PURGE_BATCH)
{
    if (!ws_threads_ready()) {
        return 0;
    }

    $due = array_map('intval', (array) db_values("SELECT t.channel_id FROM ws_threads t
        LEFT JOIN ws_channels p ON p.id = t.parent_channel_id
        WHERE (t.purge_at > 0 AND t.purge_at <= '" . time() . "') OR p.id IS NULL
        ORDER BY t.purge_at LIMIT " . max(1, (int) $limit)));

    foreach ($due as $thread_id) {
        $messages = "SELECT id FROM ws_messages WHERE channel_id = '" . $thread_id . "'";
        $polls = "SELECT id FROM ws_polls WHERE channel_id = '" . $thread_id . "'";

        foreach (array('ws_reactions', 'ws_checks', 'ws_message_hides', 'ws_message_quotes', 'ws_message_forwards', 'ws_file_edits') as $table) {
            db("DELETE FROM " . $table . " WHERE message_id IN (" . $messages . ")");
        }

        db("DELETE FROM ws_poll_votes WHERE poll_id IN (" . $polls . ")");
        db("DELETE FROM ws_poll_options WHERE poll_id IN (" . $polls . ")");

        // Approval requests and read receipts (approvals.php, acks.php); the
        // decisions they wrote stay in the channel as copies.
        if (function_exists('ws_approvals_ready') && ws_approvals_ready()) {
            db("DELETE FROM ws_approval_people WHERE approval_id IN (SELECT id FROM ws_approvals WHERE channel_id = '" . $thread_id . "')");

            if (function_exists('ws_approval_agents_ready') && ws_approval_agents_ready()) {
                db("DELETE FROM ws_approval_agents WHERE approval_id IN (SELECT id FROM ws_approvals WHERE channel_id = '" . $thread_id . "')");
            }
            db("DELETE FROM ws_approvals WHERE channel_id = '" . $thread_id . "'");
        }

        // The tables a canvas in the thread bound (canvas_tables.php).
        if (function_exists('ws_canvas_tables_ready') && ws_canvas_tables_ready()) {
            db("DELETE FROM ws_canvas_tables WHERE message_id IN (" . $messages . ")");
        }

        // The second parts of its canvases (canvas_parts.php); their files
        // stay in the channel's folder, as the thread's other files do.
        if (function_exists('ws_canvas_parts_ready') && ws_canvas_parts_ready()) {
            db("DELETE FROM ws_canvas_parts WHERE message_id IN (" . $messages . ")");
        }

        // The readers' answers to a canvas's first write (canvas_consents.php).
        if (function_exists('ws_canvas_consents_ready') && ws_canvas_consents_ready()) {
            db("DELETE FROM ws_canvas_consents WHERE message_id IN (" . $messages . ")");
        }

        // Readers' highlights (highlights.php).
        if (function_exists('ws_highlights_ready') && ws_highlights_ready()) {
            db("DELETE FROM ws_highlights WHERE channel_id = '" . $thread_id . "'");
        }

        if (function_exists('ws_acks_ready') && ws_acks_ready()) {
            db("DELETE FROM ws_acks WHERE message_id IN (" . $messages . ")");
            db("DELETE FROM ws_ack_requests WHERE message_id IN (" . $messages . ")");
        }

        ws_inbox_delete("channel_id = '" . $thread_id . "'");

        // The notes written in it are its own (notes.php).
        if (function_exists('ws_note_channel_purge')) {
            ws_note_channel_purge($thread_id);
        }

        $shared = function_exists('ws_note_ids_shared_in') ? ws_note_ids_shared_in($thread_id) : array();

        foreach (array('ws_polls', 'ws_refs', 'ws_blocks', 'ws_note_shares', 'ws_channel_eras', 'ws_ai_drafts', 'ws_ai_changes', 'ws_ai_requests', 'design_proposals') as $table) {
            // A content editor's waiting change outlives the conversation its
            // approval request was asked in (includes/fn/content_proposals.php).
            db("DELETE FROM " . $table . " WHERE channel_id = '" . $thread_id . "'" . (($table === 'design_proposals') ? " AND agent <> 'editor'" : ''));
        }

        // Its stored hourly rates (time_rates.php).
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/time_rates.php');
        ws_time_rates_forget('channel_id', $thread_id);

        // A note group shared in it is no longer shared there
        // (note_group_shares.php).
        if (function_exists('ws_note_group_shares_channel_gone')) {
            ws_note_group_shares_channel_gone($thread_id);
        }

        if (function_exists('ws_memory_ready') && ws_memory_ready()) {
            db("DELETE FROM ws_channel_memory WHERE channel_id = '" . $thread_id . "'");
        }

        // The agents added to it (channel_agents_panel.php): a scheduled
        // agent whose only channel it was would wake into a channel that is
        // gone.
        if (function_exists('ws_agents_ready') && ws_agents_ready()) {
            db("DELETE FROM ws_channel_agents WHERE channel_id = '" . $thread_id . "'");
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
            ws_standing_forget('', (int) $thread_id);
        }

        // Applications' answers to commands typed in it (app_answers.php).
        if (function_exists('ws_app_answers_delete_for')) {
            ws_app_answers_delete_for('channel_id', $thread_id);
        }

        if (function_exists('ws_link_preview_channel_purged')) {
            ws_link_preview_channel_purged($thread_id);
        }

        // The transcripts of its recordings (voice.php); a queued one would
        // otherwise wait for the watchdog.
        if (function_exists('ws_voice_channel_purge')) {
            ws_voice_channel_purge($thread_id);
        }

        // A discussion whose channel was gone kept its files in a folder of
        // its own: nobody's right on it outlives the discussion.
        $folder_id = ws_folders_ready() ? (int) db_value("SELECT folder_id FROM ws_channels WHERE id = '" . $thread_id . "'") : 0;

        db("START TRANSACTION");
        ws_folder_left_behind($folder_id);
        db("DELETE FROM ws_messages WHERE channel_id = '" . $thread_id . "'");
        db("DELETE FROM ws_channel_members WHERE channel_id = '" . $thread_id . "'");
        db("DELETE FROM ws_threads WHERE channel_id = '" . $thread_id . "'");
        db("DELETE FROM ws_channels WHERE id = '" . $thread_id . "' AND kind = 'thread'");
        db("COMMIT");

        // The notes of others that were shared in it: its people read them
        // no more.
        ws_channel_membership_forget();

        if ($shared) {
            ws_note_folders_follow($shared);
        }
    }

    ws_thread_forget();

    return count($due);
}

/**
 * The texts of discussions, on the channel screen.
 *
 * @return array key => text
 */
function ws_threads_js_strings()
{
    return array(
        'th_start'          => lang('Start a discussion'),
        'th_start_help'     => lang('Talk it over with the people concerned in a room of its own, beside the channel. What you decide there, and the tasks you open, go into the channel too.'),
        'th_title'          => lang('Title'),
        'th_title_help'     => lang('Left empty, the first words of the message.'),
        'th_create'         => lang('Start the discussion'),
        'th_open'           => lang('Open the discussion'),
        'th_join'           => lang('Join'),
        'th_joined'         => lang('You joined the discussion.'),
        'th_bar'            => ws_js_template('Discussion: {var:1}', 1),
        'th_bar_none'       => lang('No replies yet'),
        'th_bar_reply'      => lang('1 reply'),
        'th_bar_replies'    => ws_js_template('{var:1} replies', 1),
        'th_bar_last_reply' => ws_js_template('last reply {var:1}', 1),
        'th_bar_closed'     => lang('Concluded'),
        'th_bar_assistants' => ws_js_template('{var:1} was asked in this discussion', 1),
        'th_follows'        => ws_js_template('{var:1} follows this discussion', 1),
        'th_follows_help'   => lang('It answers every message here that mentions nobody, without its name being written.'),
        'th_follow_stop'    => lang('Stop'),
        'th_follow_again'   => lang('Follow again'),
        'th_follow_again_label' => ws_js_template('Ask {var:1} to follow the discussion again', 1),
        'th_follow_stop_label' => ws_js_template('Stop {var:1} following the discussion', 1),
        'th_section'        => lang('Discussions'),
        'th_in'             => ws_js_template('in #{var:1}', 1),
        'th_about'          => lang('The message it is about'),
        'th_go_message'     => lang('Show it in the channel'),
        'th_about_toggle'   => lang('Show the whole message'),
        'th_close_panel'    => lang('Close the discussion panel'),
        'th_resize'         => lang('Drag to resize the discussion panel'),
        'th_conclude'       => lang('Conclude the discussion'),
        'th_conclude_confirm' => lang('Conclude the discussion? It is kept, read only, for 30 days and then deleted. The decisions and tasks it produced stay in the channel.'),
        'th_concluded'      => lang('The discussion was concluded.'),
        'th_edit'           => lang('Edit discussion'),
        'th_name'           => lang('Name'),
        'th_people'         => lang('People in the discussion'),
        'th_add_people'     => lang('Bring people in'),
        'th_add_people_help' => lang('Only people who read the channel can take part.'),
        'th_bring_one'      => lang('Bring in 1 person'),
        'th_bring_n'        => ws_js_template('Bring in {var:1} people', 1),
        'th_leave'          => lang('Leave the discussion'),
        'th_leave_confirm'  => lang('Leave the discussion? You will no longer read it.'),
        'th_from'           => ws_js_template('From the discussion “{var:1}”', 1),
        'th_readonly'       => lang('The discussion is concluded; it can be read but not written in.'),
        'th_empty'          => lang('Nobody has written yet. Start the discussion.'),
        'th_show_all'       => ws_js_template('Show all ({var:1})', 1),
        'th_show_fewer'     => lang('Show fewer'),
    );
}
