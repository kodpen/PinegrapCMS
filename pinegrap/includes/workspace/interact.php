<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what people do to a message after it is written: leave an
 * emoji on it, tick the items of a checklist in it, vote in the poll it asks.
 *
 * None of it sends a notification. A reaction is a nod, not a message; a
 * poll's result is written into the channel as a decision when it closes,
 * and that is the part people are told about by reading the channel.
 *
 * Every change stamps the message's touched_at, which is what an open
 * conversation asks for to draw the messages that changed.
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
 * Are the tables there? The 2026.4.4 step 4.85 adds them; until it has run
 * the conversation works as before, without these three.
 *
 * @return bool
 */
function ws_interact_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_reactions') && pg_schema_has('ws_checks') && pg_schema_has('ws_polls')
            && pg_schema_has('ws_poll_options') && pg_schema_has('ws_poll_votes')
            && pg_schema_has('ws_messages', 'touched_at');
    }

    return $ready;
}

/**
 * Something about a message changed: an open conversation draws it again.
 *
 * @param int $message_id
 */
function ws_message_touch($message_id)
{
    if (ws_interact_ready()) {
        db("UPDATE ws_messages SET touched_at = '" . time() . "' WHERE id = '" . (int) $message_id . "'");
    }
}

/* ---------------------------------------------------------------------------
   Reactions
   --------------------------------------------------------------------------- */

/**
 * The emoji one click away, above every message.
 *
 * @return string[]
 */
function ws_reaction_quick()
{
    return array('👍', '❤️', '😂', '🎉', '👀', '✅', '🙏', '🔥');
}

/**
 * Is this an emoji and nothing else? Letters, spaces and markup are refused;
 * the picker only ever sends one emoji, so a longer string is not one.
 *
 * @param string $emoji
 * @return bool
 */
function ws_reaction_valid($emoji)
{
    $emoji = (string) $emoji;

    if (($emoji === '') || (strlen($emoji) > 32) || (mb_strlen($emoji) > 10)) {
        return false;
    }

    return (bool) preg_match('/^[^\x00-\x22\x24-\x29\x2B-\x2F\x3A-\x7F\s]+$/u', $emoji)
        && (bool) preg_match('/[\x{20E3}\x{2190}-\x{2BFF}\x{3030}\x{303D}\x{3297}\x{3299}\x{1F000}-\x{1FAFF}]/u', $emoji);
}

/**
 * Whether this emoji may be left on a message or taken back: the checks of
 * ws_reaction_set(), made on their own so that the API's dry run meets the
 * same refusals.
 *
 * @param array     $viewer
 * @param array     $message
 * @param string    $emoji
 * @param int       $app_id an application reacting for its owner (0 = the person)
 * @param bool|null $on     true to leave, false to take back, null to toggle
 * @return array ok, error, emoji (trimmed), on (what the call does), changes
 *               (false when the emoji already is, or is not, there), and
 *               kind, sender and where: the reaction's row
 */
function ws_reaction_check($viewer, $message, $emoji, $app_id = 0, $on = null)
{
    if (!ws_interact_ready()) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    $emoji = trim((string) $emoji);

    if (!ws_reaction_valid($emoji)) {
        return array('ok' => false, 'error' => lang('That is not an emoji.'));
    }

    if (((int) $message['deleted_at'] > 0) || ($message['kind'] === 'system')) {
        return array('ok' => false, 'error' => lang('That message could not be found.'));
    }

    // An earlier version of a cleared conversation is kept as it was, for
    // every caller: the panel's action, the API's reaction route, an agent.
    if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
        return array('ok' => false, 'error' => lang('This message is in an earlier version of the conversation, which is kept as it was.'));
    }

    $channel = ws_channel($message['channel_id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'));
    }

    $kind = ($app_id > 0) ? 'app' : 'user';
    $sender = ($app_id > 0) ? (int) $app_id : (int) $viewer['id'];
    $where = "message_id = '" . (int) $message['id'] . "' AND sender_kind = '" . $kind . "' AND sender_id = '" . $sender . "' AND emoji = '" . e($emoji) . "'";
    $has = ((int) db_value("SELECT COUNT(*) FROM ws_reactions WHERE " . $where) > 0);

    if ($on === null) {
        $on = !$has;
    }

    // A message is not a place for a hundred different emoji; an emoji
    // somebody already left there takes one more person at the cap.
    if ($on && !$has && ws_reaction_over_cap((int) db_value("SELECT COUNT(DISTINCT emoji) FROM ws_reactions WHERE message_id = '" . (int) $message['id'] . "'"),
        (int) db_value("SELECT COUNT(*) FROM ws_reactions WHERE message_id = '" . (int) $message['id'] . "' AND emoji = '" . e($emoji) . "'") > 0)) {
        return array('ok' => false, 'error' => lang('This message already carries as many different reactions as it can.'));
    }

    return array('ok' => true, 'error' => '', 'emoji' => $emoji, 'on' => (bool) $on, 'changes' => ((bool) $on !== $has),
        'kind' => $kind, 'sender' => $sender, 'where' => $where);
}

/**
 * Would this emoji go past the cap of different emoji on one message? Only a
 * new one does: an emoji already there adds a person, not an emoji. Pure.
 *
 * @param int  $distinct the different emoji on the message now
 * @param bool $present  this emoji is one of them
 * @return bool
 */
function ws_reaction_over_cap($distinct, $present)
{
    return !$present && ((int) $distinct >= 20);
}

/**
 * Leaves an emoji on a message, or takes it back.
 *
 * @param array    $viewer
 * @param array    $message
 * @param string   $emoji
 * @param int      $app_id an application reacting for its owner (0 = the person)
 * @param bool|null $on    true to leave, false to take back, null to toggle
 * @return array ok, error
 */
function ws_reaction_set($viewer, $message, $emoji, $app_id = 0, $on = null)
{
    $checked = ws_reaction_check($viewer, $message, $emoji, $app_id, $on);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    if ($checked['on'] && $checked['changes']) {
        db("INSERT IGNORE INTO ws_reactions (message_id, sender_kind, sender_id, emoji, created_at)
            VALUES ('" . (int) $message['id'] . "', '" . $checked['kind'] . "', '" . $checked['sender'] . "', '" . e($checked['emoji']) . "', '" . time() . "')");
    } elseif (!$checked['on'] && $checked['changes']) {
        db("DELETE FROM ws_reactions WHERE " . $checked['where']);
    }

    ws_message_touch($message['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * The reactions on a set of messages, grouped by emoji in the order they were
 * first left.
 *
 * @param int[] $message_ids
 * @param array $viewer
 * @return array message id => [ [emoji, count, mine, who[]] ]
 */
function ws_reactions_map($message_ids, $viewer)
{
    $message_ids = array_values(array_filter(array_map('intval', (array) $message_ids)));

    if (empty($message_ids) || !ws_interact_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT message_id, sender_kind, sender_id, emoji, created_at FROM ws_reactions
        WHERE message_id IN (" . implode(',', $message_ids) . ")
        ORDER BY id");

    $user_ids = array();

    foreach ($rows as $row) {
        if ($row['sender_kind'] === 'user') {
            $user_ids[] = (int) $row['sender_id'];
        }
    }

    $people = ws_people($user_ids);
    $out = array();

    foreach ($rows as $row) {
        $message_id = (int) $row['message_id'];
        $emoji = (string) $row['emoji'];

        if (!isset($out[$message_id][$emoji])) {
            $out[$message_id][$emoji] = array('emoji' => $emoji, 'count' => 0, 'mine' => false, 'who' => array());
        }

        $out[$message_id][$emoji]['count']++;

        if ($row['sender_kind'] === 'user') {
            $out[$message_id][$emoji]['who'][] = $people[(int) $row['sender_id']]['name'] ?? ws_person_name($row['sender_id']);

            if ((int) $row['sender_id'] === (int) $viewer['id']) {
                $out[$message_id][$emoji]['mine'] = true;
            }
        } elseif (($row['sender_kind'] === 'guest') && function_exists('ws_guest_sender')) {
            $out[$message_id][$emoji]['who'][] = ws_guest_sender((int) $row['sender_id'])['name'];
        } else {
            $out[$message_id][$emoji]['who'][] = ws_app_sender((int) $row['sender_id'], (int) $row['created_at'])['name'];
        }
    }

    foreach ($out as $message_id => $groups) {
        $out[$message_id] = array_values($groups);
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   Checklists
   --------------------------------------------------------------------------- */

/**
 * The checklist lines of a text: "- [ ] item" and "- [x] item", in order.
 *
 * @param string $body
 * @return array[] index, checked (as written), text
 */
function ws_checklist_items($body)
{
    $items = array();
    $code = false;

    foreach (preg_split('/\r\n|\r|\n/', (string) $body) as $line) {
        // Lines inside a block of code are code, whatever they look like.
        if ($code) {
            $code = ws_code_fence_close($line, $code) ? false : $code;
            continue;
        }

        if (ws_code_fence_open($line) !== null) {
            $code = $line;
            continue;
        }

        if (preg_match('/^\s*[-*]\s\[( |x|X)\]\s+(.+)$/u', $line, $match)) {
            $items[] = array('index' => count($items), 'checked' => ($match[1] !== ' '), 'text' => trim($match[2]));
        }
    }

    return $items;
}

/**
 * A checklist item's words as a short mark: the screen's box carries it and
 * the tick sends it back beside the item's number. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_checklist_mark($text)
{
    return substr(md5(trim((string) $text)), 0, 10);
}

/**
 * Where the item pressed on a screen stands in the list as it is now: a line
 * put in, moved or taken out meanwhile moves the numbers, never the words.
 * The same number while its words are the same, else the one item with those
 * words, else -1. A press without a mark names the number alone. Pure.
 *
 * @param string $body the text the list is written in
 * @param int    $item the number on the screen
 * @param string $mark ws_checklist_mark() of the words on the screen
 * @return int
 */
function ws_checklist_item_now($body, $item, $mark)
{
    $item = (int) $item;

    if ((string) $mark === '') {
        return $item;
    }

    $same = array();

    foreach (ws_checklist_items($body) as $entry) {
        if (ws_checklist_mark($entry['text']) === (string) $mark) {
            $same[] = (int) $entry['index'];
        }
    }

    if (in_array($item, $same, true)) {
        return $item;
    }

    return (count($same) === 1) ? $same[0] : -1;
}

/**
 * Does a text ask with a checklist: at least one item written unticked? A
 * list written all ticked reports what is done and asks nothing.
 *
 * @param string $body
 * @return bool
 */
function ws_checklist_asks($body)
{
    foreach (ws_checklist_items($body) as $item) {
        if (empty($item['checked'])) {
            return true;
        }
    }

    return false;
}

/**
 * Whom an application's question rings: the people it mentions, or the
 * channel's owners when none of them is left. Each once, in order. With
 * $reads, only the people it accepts (team members who read the channel)
 * count, before the choice: a question that mentions only people who cannot
 * read the channel asks its owners, not nobody.
 *
 * @param int[]         $mentioned user ids the message mentions
 * @param int[]         $owners    user ids of the channel's owners
 * @param callable|null $reads     user id => may they be asked
 * @return int[]
 */
function ws_question_ring_pick($mentioned, $owners, $reads = null)
{
    $keep = function ($ids) use ($reads) {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));

        return ($reads === null) ? $ids : array_values(array_filter($ids, $reads));
    };

    return $keep($mentioned) ?: $keep($owners);
}

/**
 * The members of the departments these questions mention, and the rights of
 * the people they mention, read in a query each into $held, for a caller
 * that asks about several questions.
 *
 * @param array[] $rows rows with body
 * @param array   $held see ws_question_asked_ids()
 */
function ws_question_departments_hold($rows, &$held)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        foreach (ws_tokens($row['body']) as $token) {
            if ((($token['type'] ?? '') === 'dept') && !isset($held['departments'][(int) $token['id']])) {
                $ids[(int) $token['id']] = (int) $token['id'];
                $held['departments'][(int) $token['id']] = array();
            }
        }
    }

    if ($ids) {
        foreach ((array) db_items("SELECT department_id, user_id FROM ws_department_members WHERE department_id IN (" . implode(',', $ids) . ")") as $row) {
            $held['departments'][(int) $row['department_id']][] = (int) $row['user_id'];
        }
    }

    // The rights of everybody they mention, which ws_question_reads() asks.
    $people = array();

    foreach ((array) $rows as $row) {
        $people = array_merge($people, ws_question_mentioned_ids(ws_tokens($row['body']), $held));
    }

    $held['rights'] = ($held['rights'] ?? array()) + ws_rights_for_ids(array_diff($people, array_keys($held['rights'] ?? array())));
}

/**
 * The people a question mentions, a department's members among them.
 *
 * @param array $tokens ws_tokens() of the message
 * @param array $held   see ws_question_asked_ids()
 * @return int[]
 */
function ws_question_mentioned_ids($tokens, &$held)
{
    $mentioned = array();

    foreach ((array) $tokens as $token) {
        if ((($token['sigil'] ?? '@') !== '@')) {
            continue;
        }

        $id = (int) ($token['id'] ?? 0);

        if (($token['type'] ?? '') === 'user') {
            $mentioned[] = $id;
        } elseif (($token['type'] ?? '') === 'dept') {
            if (!isset($held['departments'][$id])) {
                $held['departments'][$id] = ws_department_member_ids($id);
            }

            $mentioned = array_merge($mentioned, $held['departments'][$id]);
        }
    }

    return array_map('intval', $mentioned);
}

/**
 * The conversation a question was asked in, read once per $held.
 *
 * @param int   $channel_id
 * @param array $held see ws_question_asked_ids()
 * @return array|null
 */
function ws_question_place($channel_id, &$held)
{
    $channel_id = (int) $channel_id;

    if (!isset($held['places']) || !array_key_exists($channel_id, $held['places'])) {
        $held['places'][$channel_id] = ws_channel($channel_id);
    }

    return $held['places'][$channel_id];
}

/**
 * The owners a question that mentions nobody asks: the channel's, for a
 * discussion those of the channel it was started in.
 *
 * @param int   $channel_id
 * @param array $held see ws_question_asked_ids()
 * @return int[]
 */
function ws_question_owner_ids($channel_id, &$held)
{
    $channel_id = (int) $channel_id;

    if (!isset($held['owners'][$channel_id])) {
        $channel = ws_question_place($channel_id, $held);

        // A talk's questions are asked of its one person, who is a member of
        // it and no owner.
        if ($channel && ws_channel_is_assistant_talk($channel)) {
            return $held['owners'][$channel_id] = array((int) $channel['created_by']);
        }

        $place = (function_exists('ws_thread_parent_channel') ? ws_thread_parent_channel($channel) : null) ?: $channel;
        $held['owners'][$channel_id] = $place ? array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members
            WHERE channel_id = '" . (int) $place['id'] . "' AND role = 'owner'")) : array();
    }

    return $held['owners'][$channel_id];
}

/**
 * Is this person a team member who reads the conversation?
 *
 * @param int   $user_id
 * @param int   $channel_id
 * @param array $held see ws_question_asked_ids()
 * @return bool
 */
function ws_question_reads($user_id, $channel_id, &$held)
{
    $key = (int) $channel_id . ':' . (int) $user_id;

    if (!isset($held['reads'][$key])) {
        if (!isset($held['rights'][(int) $user_id])) {
            $held['rights'][(int) $user_id] = ws_rights_for_id($user_id);
        }

        $held['reads'][$key] = ws_is_team_member($user_id) && ws_can_read_channel($held['rights'][(int) $user_id], ws_question_place($channel_id, $held));
    }

    return $held['reads'][$key];
}

/**
 * The people an application's question is asked of: those it mentions (a
 * department's members too), else the owners of the channel (of the channel
 * a discussion was started in). Only team members who read the channel, on
 * both sides: when none of the mentioned people reads it, the owners do.
 *
 * @param array $channel
 * @param array $tokens ws_tokens() of the message
 * @param array $held   what was read already (places, owners, departments,
 *                      reads), kept by a caller that asks about several
 *                      questions in one reading; nothing is kept beyond it
 * @return int[]
 */
function ws_question_asked_ids($channel, $tokens, &$held = array())
{
    $channel_id = (int) $channel['id'];
    $held['places'][$channel_id] = $channel;

    // Only team members who read the channel are asked, and they are
    // filtered before the choice, so the owners stand in when none of the
    // mentioned people is left.
    $reads = function ($user_id) use ($channel_id, &$held) {
        return ws_question_reads($user_id, $channel_id, $held);
    };
    $mentioned = ws_question_ring_pick(ws_question_mentioned_ids($tokens, $held), array(), $reads);

    return ws_question_ring_pick($mentioned, $mentioned ? array() : ws_question_owner_ids($channel_id, $held), $reads);
}

/**
 * Rings the people an application asks with a checklist question or a poll
 * (question_asked), whatever their channel's notify level: an approval
 * request rings its approvers the same way. Somebody who already holds an
 * unread mention of the message is not rung twice. People's own checklists
 * and polls ring nobody beyond their mentions.
 *
 * @param array $channel
 * @param int   $message_id
 * @param array $tokens ws_tokens() of the message
 * @return int[] the people rung
 */
function ws_question_ring($channel, $message_id, $tokens)
{
    $rung = array();

    // A talk is on its person's screen, with a mark of its own for what is
    // unread: a round of four questions does not ring four times.
    if (ws_channel_is_assistant_talk($channel)) {
        return $rung;
    }

    foreach (ws_question_asked_ids($channel, $tokens) as $user_id) {
        $mention = (int) db_value("SELECT id FROM ws_inbox
            WHERE user_id = '" . $user_id . "' AND kind = 'mention' AND message_id = '" . (int) $message_id . "' AND read_at = 0 LIMIT 1");

        if ($mention > 0) {
            continue;
        }

        ws_notify($user_id, 'question_asked', array('channel_id' => (int) $channel['id'], 'message_id' => (int) $message_id, 'actor_id' => 0));
        $rung[] = $user_id;
    }

    return $rung;
}

/**
 * Who ticked what since the message was written.
 *
 * @param int[] $message_ids
 * @return array message id => item => [checked, user_id, name, at, updated_at]
 */
function ws_checks_map($message_ids)
{
    $message_ids = array_values(array_filter(array_map('intval', (array) $message_ids)));

    if (empty($message_ids) || !ws_interact_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT * FROM ws_checks WHERE message_id IN (" . implode(',', $message_ids) . ")");
    $user_ids = array();

    foreach ($rows as $row) {
        $user_ids[] = (int) $row['user_id'];
    }

    $people = ws_people($user_ids);
    $out = array();

    foreach ($rows as $row) {
        $who = ws_check_who($row);

        if (($who === 'guest') && !function_exists('ws_guest_sender')) {
            $who = 'user';
        }

        if ($who === 'app') {
            $name = ws_app_sender((int) $row['app_id'], (int) $row['updated_at'])['name'];
        } elseif ($who === 'guest') {
            // Ticked by the guest of the room (guests.php).
            $name = ws_guest_sender((int) $row['guest_id'])['name'];
        } else {
            $name = $people[(int) $row['user_id']]['name'] ?? ws_person_name($row['user_id']);
        }

        $out[(int) $row['message_id']][(int) $row['item']] = array(
            'checked' => ((int) $row['checked'] === 1),
            'user_id' => (int) $row['user_id'],
            'name'    => $name,
            'at'      => ws_time_label($row['updated_at']),
            // The time itself, for the API (ws_api_message_checks()).
            'updated_at' => (int) $row['updated_at'],
            'guest'   => ($who === 'guest'),
            // The application that ticked it with its key, 0 for a person.
            'app_id'  => ($who === 'app') ? (int) $row['app_id'] : 0,
        );
    }

    return $out;
}

/**
 * Who gave a ws_checks row: an application with its key ('app'), the guest
 * of the room ('guest') or a person ('user'). Before the schema step the row
 * has no app_id and reads as a person's. Pure.
 *
 * @param array $row ws_checks row
 * @return string app | guest | user
 */
function ws_check_who($row)
{
    if ((int) ($row['app_id'] ?? 0) > 0) {
        return 'app';
    }

    return ((int) ($row['guest_id'] ?? 0) > 0) ? 'guest' : 'user';
}

/**
 * Is ws_checks.app_id there? The 2026.11.0 step that adds ws_agents.seen_at
 * adds it; until it has run an application's tick is kept as its owner's.
 *
 * @return bool
 */
function ws_checks_app_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_interact_ready() && pg_schema_has('ws_checks', 'app_id');
    }

    return $ready;
}

/**
 * The checks ws_check_set() makes before it writes, so that the API's dry
 * run meets the same refusals: anyone who may write in the channel may tick,
 * an application where its owner may.
 *
 * @param array $viewer
 * @param array $message
 * @param int   $item
 * @return array ok, error, field (the input the refusal is about)
 */
function ws_check_check($viewer, $message, $item)
{
    if (!ws_interact_ready() || ((int) $message['deleted_at'] > 0)) {
        return array('ok' => false, 'error' => lang('Invalid request.'), 'field' => 'id');
    }

    // An earlier version of a cleared conversation is kept as it was, for
    // every caller: the panel's action, the API's tick route, an application.
    if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
        return array('ok' => false, 'error' => lang('This message is in an earlier version of the conversation, which is kept as it was.'), 'field' => 'message_id');
    }

    if (!ws_can_post_channel($viewer, ws_channel($message['channel_id']))) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'), 'field' => 'id');
    }

    $items = ws_checklist_items($message['body']);

    if (!isset($items[(int) $item])) {
        return array('ok' => false, 'error' => lang('That item is no longer in the list.'), 'field' => 'item');
    }

    return array('ok' => true, 'error' => '', 'field' => '');
}

/**
 * Ticks one item of a message's checklist, or clears it. Anyone who may write
 * in the channel may.
 *
 * @param array $viewer
 * @param array $message
 * @param int   $item
 * @param bool  $checked
 * @param int   $app_id  the application ticking with its key (0 = the person)
 * @return array ok, error
 */
function ws_check_set($viewer, $message, $item, $checked, $app_id = 0)
{
    $check = ws_check_check($viewer, $message, $item);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error']);
    }

    $item = (int) $item;

    // A tick a guest gave before is the person's now.
    $guest_column = function_exists('ws_guest_votes_ready') && ws_guest_votes_ready();
    // A tick an application gave before is whoever gives it now.
    $app_column = ws_checks_app_ready();
    $app_id = $app_column ? max(0, (int) $app_id) : 0;

    db("INSERT INTO ws_checks (message_id, item, checked, user_id, updated_at" . ($app_column ? ', app_id' : '') . ")
        VALUES ('" . (int) $message['id'] . "', '" . $item . "', '" . ($checked ? 1 : 0) . "', '" . (int) $viewer['id'] . "', '" . time() . "'" . ($app_column ? ", '" . $app_id . "'" : '') . ")
        ON DUPLICATE KEY UPDATE checked = VALUES(checked), user_id = VALUES(user_id), updated_at = VALUES(updated_at)"
        . ($guest_column ? ", guest_id = 0" : '') . ($app_column ? ", app_id = VALUES(app_id)" : ''));

    ws_message_touch($message['id']);
    ws_checklist_tasks_refresh($message['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * After an edit, the ticks follow their items: an item that is still in the
 * list, word for word, keeps its tick wherever it moved; the rest go.
 *
 * @param int    $message_id
 * @param string $old_body
 * @param string $new_body
 */
function ws_checks_remap($message_id, $old_body, $new_body)
{
    if (!ws_interact_ready()) {
        return;
    }

    ws_checks_remap_in('ws_checks', 'message_id', $message_id, $old_body, $new_body);
}

/**
 * The same for any list of ticks kept by item number: a message's
 * (ws_checks) or a task's own (ws_task_checks).
 *
 * @param string $table  ws_checks | ws_task_checks
 * @param string $column message_id | task_id
 * @param int    $owner_id
 * @param string $old_body
 * @param string $new_body
 */
function ws_checks_remap_in($table, $column, $owner_id, $old_body, $new_body)
{
    if (!in_array($table . '.' . $column, array('ws_checks.message_id', 'ws_task_checks.task_id'), true)) {
        return;
    }

    $owner_id = (int) $owner_id;
    $rows = (array) db_items("SELECT * FROM " . $table . " WHERE " . $column . " = '" . $owner_id . "'");

    if (empty($rows)) {
        return;
    }

    // Who gave the tick goes with it: the guest of the room or the
    // application, where the table keeps them (ws_checks does).
    $columns = array('checked', 'user_id', 'updated_at');

    foreach (array('guest_id', 'app_id') as $who) {
        if (array_key_exists($who, reset($rows))) {
            $columns[] = $who;
        }
    }

    $values = array();

    foreach (ws_checks_remap_rows($rows, $old_body, $new_body) as $row) {
        $item = (int) $row['item'];

        if (isset($values[$item])) {
            continue;
        }

        $values[$item] = "('" . $owner_id . "', '" . $item . "'";

        foreach ($columns as $name) {
            $values[$item] .= ", '" . (int) $row[$name] . "'";
        }

        $values[$item] .= ')';
    }

    // The ticks take their new places in one statement before the places left
    // go, so a refused write leaves them as they were.
    if ($values) {
        db("INSERT INTO " . $table . " (" . $column . ", item, " . implode(', ', $columns) . ")
            VALUES " . implode(', ', $values) . "
            ON DUPLICATE KEY UPDATE " . implode(', ', array_map(function ($name) {
                return $name . ' = VALUES(' . $name . ')';
            }, $columns)));
    }

    db("DELETE FROM " . $table . " WHERE " . $column . " = '" . $owner_id . "'" . ($values ? " AND item NOT IN (" . implode(', ', array_keys($values)) . ")" : ''));
}

/**
 * The tick rows an edit keeps, each with the item number its words have now:
 * an item still in the list word for word keeps its tick wherever it moved;
 * the rest go. Every other field of a row stays as it was. Pure.
 *
 * @param array  $rows     tick rows (item, and whatever else the table keeps)
 * @param string $old_body
 * @param string $new_body
 * @return array the kept rows, item renumbered
 */
function ws_checks_remap_rows($rows, $old_body, $new_body)
{
    $held = array();

    foreach ((array) $rows as $row) {
        $held[] = (int) $row['item'];
    }

    $places = ws_checks_places($old_body, $new_body, $held);
    $out = array();

    foreach ((array) $rows as $row) {
        if (isset($places[(int) $row['item']])) {
            $row['item'] = $places[(int) $row['item']];
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * Where each item of a list stands after an edit, by its words: of items
 * that read the same the first stays the first, the second the second. Where
 * fewer of them are left, the ones in $held (they carry a tick) take the
 * places first. An item that is gone is left out. Pure.
 *
 * @param string $old_body
 * @param string $new_body
 * @param int[]  $held
 * @return int[] item => item
 */
function ws_checks_places($old_body, $new_body, $held = array())
{
    $places = array();
    $same = array();
    $out = array();

    foreach (ws_checklist_items($new_body) as $entry) {
        $places[$entry['text']][] = (int) $entry['index'];
    }

    foreach (ws_checklist_items($old_body) as $entry) {
        $same[$entry['text']][] = (int) $entry['index'];
    }

    foreach ($same as $text => $items) {
        $there = $places[$text] ?? array();

        if (count($items) > count($there)) {
            $items = array_merge(array_values(array_intersect($items, (array) $held)), array_values(array_diff($items, (array) $held)));
        }

        foreach ($there as $at => $item) {
            if (isset($items[$at])) {
                $out[$items[$at]] = $item;
            }
        }
    }

    ksort($out);

    return $out;
}

/* ---------------------------------------------------------------------------
   Polls
   --------------------------------------------------------------------------- */

/**
 * @param int $poll_id
 * @return array|null
 */
function ws_poll($poll_id)
{
    if (!ws_interact_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_polls WHERE id = '" . (int) $poll_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The checks ws_poll_create() makes, without writing, so that a dry run meets
 * the same refusals: a question that fits in a message, two to ten different
 * options, and a closing moment later than now.
 *
 * @param array $data question, options (texts, or objects as ws_poll_option_part() takes them), closes_at (timestamp, 0 = open until closed)
 * @return array ok, error, field, question, options (labels), parts, closes_at
 */
function ws_poll_input($data)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field);
    };

    $question = ws_tokens_normalise(trim((string) ($data['question'] ?? '')));

    if ($question === '') {
        return $fail(lang('A poll needs a question.'), 'question');
    }

    if (mb_strlen($question) > WS_MESSAGE_MAX) {
        return $fail(lang(array('string' => 'A message can be at most {var:1} characters long.', 'vars' => WS_MESSAGE_MAX)), 'question');
    }

    // Texts or objects with an option's parts (poll_parts.php); "Elma" and
    // "elma" are one option: compared folded (ws_fold()).
    $listed = ws_poll_parts_list($data['options'] ?? array());

    if (!$listed['ok']) {
        return $fail($listed['error'], $listed['field']);
    }

    $parts = $listed['parts'];
    $options = array_column($parts, 'label');

    $closes_at = (int) ($data['closes_at'] ?? 0);

    if (($closes_at > 0) && ($closes_at <= time() + 60)) {
        return $fail(lang('The poll has to close later than now.'), 'closes_at');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'question' => $question, 'options' => $options, 'parts' => $parts, 'closes_at' => max(0, $closes_at));
}

/**
 * Asks the channel a question with options to choose from. The question is
 * the message; the options, the settings and the votes are the poll's.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $data question, options (texts or objects, ws_poll_option_part()), multiple, anonymous, closes_at (timestamp, 0 = open until closed),
 *                    picture (the question's own, poll_picture.php: name and bytes, or a kept file_id and file_name)
 * @param int   $app_id
 * @return array ok, error, field, message_id, poll_id, everyone_rung (the people @herkes rang),
 *               apps_unread and apps_untold as ws_message_send() gives them
 */
function ws_poll_create($viewer, $channel, $data, $app_id = 0, $via_client_id = 0)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'message_id' => 0, 'poll_id' => 0);
    };

    if (!ws_interact_ready()) {
        return $fail(lang('Invalid request.'));
    }

    $checked = ws_poll_input($data);

    if (!$checked['ok']) {
        return $fail($checked['error'], $checked['field']);
    }

    $options = $checked['options'];
    $closes_at = $checked['closes_at'];
    $stored = ws_poll_parts_store_check((int) $channel['id'], $checked['parts']);

    if (!$stored['ok']) {
        return $fail($stored['error'], $stored['field']);
    }

    // The question's own picture, carried by its message (poll_picture.php).
    $picture = ws_poll_picture_normal($data['picture'] ?? null);
    $pictured = ws_poll_picture_check($viewer, $channel, $picture);

    if (!$pictured['ok']) {
        return $fail($pictured['error'], 'picture');
    }

    // An application asking makes it an agent question (agent_question.php):
    // set here, never from the request, with no anonymous vote or closing time.
    $flag = ws_agent_question_ready() ? ws_agent_question_flag($app_id, $via_client_id) : 0;
    $data = ws_agent_question_settings(array('multiple' => $data['multiple'] ?? 0, 'anonymous' => $data['anonymous'] ?? 0, 'closes_at' => $closes_at), $flag === 1);
    $closes_at = (int) $data['closes_at'];

    $sent = ws_poll_picture_send($viewer, $channel, $checked['question'], $picture, array('app_id' => $app_id, 'via_client_id' => $via_client_id));

    if (!$sent['ok']) {
        return $fail($sent['error'], 'question');
    }

    db("INSERT INTO ws_polls (message_id, channel_id, multiple, anonymous, closes_at, created_by, created_at" . (ws_agent_question_ready() ? ', agent_question' : '') . ")
        VALUES ('" . (int) $sent['message_id'] . "', '" . (int) $channel['id'] . "', '" . (empty($data['multiple']) ? 0 : 1) . "',
            '" . (empty($data['anonymous']) ? 0 : 1) . "', '" . $closes_at . "', '" . (int) $viewer['id'] . "', '" . time() . "'" . (ws_agent_question_ready() ? ", '" . $flag . "'" : '') . ")");

    $poll_id = (int) mysqli_insert_id(db::$con);

    foreach ($checked['parts'] as $sort => $part) {
        db("INSERT INTO ws_poll_options SET poll_id = '" . $poll_id . "', sort = '" . (int) $sort . "', label = '" . e($part['label']) . "'" . ws_poll_part_sql($part));
    }

    // The question's message was written, and could be read by a screen's
    // look, before its poll existed: its notices, ring and webhooks run in
    // between. Stamping it now makes the next look send it again with its
    // poll (ws_channel_news()'s changed list), or the panel keeps it as a
    // sentence with no options until a reload.
    ws_message_touch((int) $sent['message_id']);

    // An application's poll rings the people it asks.
    if (ws_message_by_app($app_id, $via_client_id)) {
        ws_question_ring($channel, (int) $sent['message_id'], ws_tokens($checked['question']));
    }

    // In an agent channel a tag in the question wakes as a message's does, one
    // in an option when a manager asked.
    require_once(dirname(__FILE__) . '/poll_agent_votes.php');
    ws_poll_ask_tags($viewer, $channel, (int) $sent['message_id'], array(), array('question' => $checked['question'], 'options' => $options), ws_message_by_app($app_id, $via_client_id));

    return array('ok' => true, 'error' => '', 'field' => '', 'message_id' => (int) $sent['message_id'], 'poll_id' => $poll_id, 'everyone_rung' => (int) ($sent['everyone_rung'] ?? 0),
        'apps_unread' => $sent['apps_unread'] ?? array(), 'apps_untold' => $sent['apps_untold'] ?? array());
}

/**
 * Changes an open poll: its question, its options, how it is answered and
 * when it closes. Only the person who asked. Once somebody has voted, the poll
 * stays what they voted on: an option with votes keeps its text and stays,
 * and whether it takes several answers or shows who voted no longer changes
 * (a secret vote must not turn public, and a second answer must not be taken
 * away). New options can still be added and the question worded better.
 *
 * @param array $viewer
 * @param array $poll
 * @param array $data question, options (list of {id, label} and an option's parts; id 0 for a new one), multiple, anonymous, closes_at (timestamp, 0 = open until closed)
 * @param int   $as_app the asking application changing its own poll, 0 for a person
 * @param int   $via_client_id the OAuth client a person's own change comes through
 * @return array ok, error, field
 */
function ws_poll_edit($viewer, $poll, $data, $as_app = 0, $via_client_id = 0)
{
    // No vote and no other change comes between the check, which reads what was
    // voted for, and the options written.
    require_once(dirname(__FILE__) . '/poll_vote_write.php');
    $held = ws_poll_votes_hold((int) $poll['id']);
    $checked = ws_poll_edit_check($viewer, $poll, $data, $as_app);

    if (!$checked['ok']) {
        ws_poll_votes_release($held);

        return array('ok' => false, 'error' => $checked['error'], 'field' => $checked['field']);
    }

    $message = $checked['message'];
    $question = $checked['question'];
    $options = $checked['options'];
    $multiple = $checked['multiple'];
    $anonymous = $checked['anonymous'];
    $closes_at = $checked['closes_at'];
    $before = array('question' => (string) $message['body'], 'options' => (array) db_values("SELECT label FROM ws_poll_options WHERE poll_id = '" . (int) $poll['id'] . "' ORDER BY sort"));

    // The question is the message: its edit keeps tags, mentions and
    // checklists right and tells whoever it newly mentions.
    if ($question !== trim((string) $message['body'])) {
        $edited = ws_message_edit($viewer, $message, $question, $as_app);

        if (!$edited['ok']) {
            ws_poll_votes_release($held);

            return array('ok' => false, 'error' => $edited['error'], 'field' => 'question');
        }
    } else {
        db("UPDATE ws_messages SET edited_at = '" . time() . "' WHERE id = '" . (int) $message['id'] . "'");
        ws_message_touch($message['id']);
    }

    $keep = array();

    foreach ($options as $sort => $option) {
        if ($option['id'] > 0) {
            db("UPDATE ws_poll_options SET sort = '" . (int) $sort . "', label = '" . e($option['label']) . "'" . ws_poll_part_sql($option) . "
                WHERE id = '" . (int) $option['id'] . "' AND poll_id = '" . (int) $poll['id'] . "'");
            $keep[] = (int) $option['id'];
        } else {
            db("INSERT INTO ws_poll_options SET poll_id = '" . (int) $poll['id'] . "', sort = '" . (int) $sort . "', label = '" . e($option['label']) . "'" . ws_poll_part_sql($option));
            $keep[] = (int) mysqli_insert_id(db::$con);
        }
    }

    // Left out: only options nobody voted for can be, as checked above.
    db("DELETE FROM ws_poll_options WHERE poll_id = '" . (int) $poll['id'] . "' AND id NOT IN (" . implode(',', $keep) . ")");

    db("UPDATE ws_polls SET multiple = '" . ($multiple ? 1 : 0) . "', anonymous = '" . ($anonymous ? 1 : 0) . "', closes_at = '" . $closes_at . "'
        WHERE id = '" . (int) $poll['id'] . "'");
    ws_poll_votes_release($held);

    // A look that came between the question and its options holds the old
    // ones: the last touch is later than the one it read, in the same second
    // too.
    db("UPDATE ws_messages SET touched_at = GREATEST('" . time() . "', touched_at + 1) WHERE id = '" . (int) $message['id'] . "'");

    // Only the tags the edit adds to the question or the options ask.
    require_once(dirname(__FILE__) . '/poll_agent_votes.php');
    ws_poll_ask_tags($viewer, ws_channel($poll['channel_id']), (int) $message['id'], $before, array('question' => $question, 'options' => $options), ws_message_by_app($as_app, $via_client_id));

    return array('ok' => true, 'error' => '', 'field' => '');
}

/**
 * A poll's words as one text, for its tags: the question, then each
 * option on its own line. Pure.
 *
 * @param string $question
 * @param array  $options texts, or rows with a label
 * @return string
 */
function ws_poll_tag_text($question, $options)
{
    $lines = array((string) $question);

    foreach ((array) $options as $option) {
        $lines[] = is_array($option) ? (string) ($option['label'] ?? '') : (string) $option;
    }

    return implode("\n", $lines);
}

/**
 * The checks ws_poll_edit() makes, without writing, so that a dry run meets
 * the same refusals. What comes back is the poll as it is about to be saved.
 *
 * @param array $viewer
 * @param array $poll
 * @param array $data as ws_poll_edit() takes it
 * @param int   $as_app the asking application changing its own poll, 0 for a person
 * @return array ok, error, field, message, question, options (parts with id: ws_poll_option_part()), multiple, anonymous, closes_at
 */
function ws_poll_edit_check($viewer, $poll, $data, $as_app = 0)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field);
    };

    if (!ws_interact_ready()) {
        return $fail(lang('Invalid request.'));
    }

    $message = ws_message($poll['message_id']);

    if (!is_array($message) || ((int) $message['deleted_at'] > 0)) {
        return $fail(lang('That poll could not be found.'));
    }

    if (!ws_poll_is_asker($poll, $message, (int) $viewer['id'], $as_app)) {
        return $fail(lang('Only the person who asked can change the poll.'));
    }

    if ((int) ($poll['withdrawn_at'] ?? 0) > 0) {
        return $fail(ws_poll_withdrawn_text($poll), 'withdrawn_at');
    }

    if (((int) $poll['closed_at'] > 0) || (((int) $poll['closes_at'] > 0) && ((int) $poll['closes_at'] <= time()))) {
        return $fail(lang('The poll is closed.'));
    }

    if (!ws_can_post_channel($viewer, ws_channel($poll['channel_id']))) {
        return $fail(lang('You cannot post in that channel.'));
    }

    $question = ws_tokens_normalise(trim((string) ($data['question'] ?? '')));

    if ($question === '') {
        return $fail(lang('A poll needs a question.'), 'question');
    }

    if (mb_strlen($question) > WS_MESSAGE_MAX) {
        return $fail(lang(array('string' => 'A message can be at most {var:1} characters long.', 'vars' => WS_MESSAGE_MAX)), 'question');
    }

    // Each option's stored parts: a field an existing option is sent
    // without keeps its value, so a form that knows only the labels does not
    // wipe a description or a picture.
    $stored = ws_poll_parts_stored((int) $poll['id']);
    $existing = array_map(function ($part) {
        return $part['label'];
    }, $stored);

    $votes = array();

    foreach ((array) db_items("SELECT option_id, COUNT(*) AS votes FROM ws_poll_votes WHERE poll_id = '" . (int) $poll['id'] . "' GROUP BY option_id") as $row) {
        $votes[(int) $row['option_id']] = (int) $row['votes'];
    }

    $voted = (array_sum($votes) > 0);
    $items = array();

    // Each option once: sent twice, the later words would be written over
    // the earlier, past the check below that keeps a voted option's text.
    if (ws_poll_option_id_repeated($data['options'] ?? array())) {
        return $fail(lang('Invalid request.'), 'options');
    }

    foreach ((array) ($data['options'] ?? array()) as $option) {
        $option = is_array($option) ? $option : array('label' => $option);
        $option_id = (int) ($option['id'] ?? 0);

        if ($option_id > 0) {
            if (!isset($stored[$option_id])) {
                return $fail(lang('Invalid request.'), 'options');
            }

            $option += $stored[$option_id];
        }

        $items[] = $option;
    }

    $listed = ws_poll_parts_list($items);

    if (!$listed['ok']) {
        return $fail($listed['error'], $listed['field']);
    }

    $options = $listed['parts'];
    $storable = ws_poll_parts_store_check((int) $poll['channel_id'], $options);

    if (!$storable['ok']) {
        return $fail($storable['error'], $storable['field']);
    }

    // What people voted for stays, word for word.
    foreach ($votes as $option_id => $count) {
        $kept = false;

        foreach ($options as $option) {
            if (($option['id'] === $option_id) && ($option['label'] === ($existing[$option_id] ?? null)) && ($option['other'] === ($stored[$option_id]['other'] ?? false))) {
                $kept = true;
            }
        }

        if (($count > 0) && !$kept) {
            return $fail(lang('An option somebody voted for cannot be changed or removed.'), 'options');
        }
    }

    // An agent question keeps no anonymous vote and no closing time.
    $data = ws_agent_question_settings($data, ws_agent_question_is($poll));
    $multiple = !empty($data['multiple']);
    $anonymous = !empty($data['anonymous']);

    if ($voted && (($multiple !== ((int) $poll['multiple'] === 1)) || ($anonymous !== ((int) $poll['anonymous'] === 1)))) {
        return $fail(lang('Somebody has voted, so whether the poll takes several answers and whether it is anonymous no longer change.'));
    }

    $closes_at = max(0, (int) ($data['closes_at'] ?? 0));

    if (($closes_at > 0) && ($closes_at !== (int) $poll['closes_at']) && ($closes_at <= time() + 60)) {
        return $fail(lang('The poll has to close later than now.'), 'closes_at');
    }

    // A new wording of the question is held to the rules of a message edit.
    if ($question !== trim((string) $message['body'])) {
        $editable = ws_message_edit_check($viewer, $message, $question, $as_app);

        if (!$editable['ok']) {
            return $fail($editable['error'], 'question');
        }
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'message' => $message, 'question' => $question, 'options' => $options,
        'multiple' => $multiple, 'anonymous' => $anonymous, 'closes_at' => $closes_at);
}

/**
 * Does a poll's change list one of its options more than once? New options
 * (id 0, or a plain text) may be many. Pure.
 *
 * @param array $options texts, or rows with an id
 * @return bool
 */
function ws_poll_option_id_repeated($options)
{
    $seen = array();

    foreach ((array) $options as $option) {
        $option_id = is_array($option) ? (int) ($option['id'] ?? 0) : 0;

        if ($option_id <= 0) {
            continue;
        }

        if (isset($seen[$option_id])) {
            return true;
        }

        $seen[$option_id] = true;
    }

    return false;
}

/**
 * The polls asked by a set of messages, as this reader sees them.
 *
 * @param int[] $message_ids
 * @param array $viewer
 * @return array message id => poll
 */
function ws_polls_map($message_ids, $viewer)
{
    $message_ids = array_values(array_filter(array_map('intval', (array) $message_ids)));

    if (empty($message_ids) || !ws_interact_ready()) {
        return array();
    }

    $polls = (array) db_items("SELECT * FROM ws_polls WHERE message_id IN (" . implode(',', $message_ids) . ")");

    if (empty($polls)) {
        return array();
    }

    $poll_ids = array();

    foreach ($polls as $poll) {
        $poll_ids[] = (int) $poll['id'];
    }

    $options = array();

    foreach ((array) db_items("SELECT * FROM ws_poll_options WHERE poll_id IN (" . implode(',', $poll_ids) . ") ORDER BY poll_id, sort, id") as $row) {
        $options[(int) $row['poll_id']][] = $row;
    }

    $votes = array();
    $user_ids = array();
    $agent_votes = array();
    require_once(dirname(__FILE__) . '/poll_agent_votes.php');

    // A guest of the room votes too (guests.php): a user's vote has guest_id
    // 0, a guest's user_id 0. The reader is a guest when $viewer carries
    // guest_id. An agent's vote has neither, only app_id
    // (poll_agent_votes.php).
    $guest_votes = function_exists('ws_guest_votes_ready') && ws_guest_votes_ready();
    $guest_reader = (int) ($viewer['guest_id'] ?? 0);
    // The option parts (poll_parts.php): plain labels before the upgrade.
    $parts_ready = ws_poll_parts_ready();
    $file_ids = array();

    foreach ($options as $rows) {
        foreach ($rows as $row) {
            $file_ids[] = $parts_ready ? (int) ($row['file_id'] ?? 0) : 0;
        }
    }

    $pictures = ws_poll_pictures_map($file_ids);
    $again = ws_poll_again_links($polls);
    // What the agent questions among them share, read once.
    $held = array();
    $polls = ws_agent_questions_hold($polls, $held);

    foreach ((array) db_items("SELECT poll_id, option_id, user_id" . ($guest_votes ? ', guest_id' : ', 0 AS guest_id') . ($parts_ready ? ', other_text' : ", '' AS other_text") . ws_poll_agent_votes_column() . ", created_at FROM ws_poll_votes WHERE poll_id IN (" . implode(',', $poll_ids) . ") ORDER BY created_at") as $row) {
        $votes[(int) $row['poll_id']][] = $row;

        if (ws_poll_vote_is_agents($row)) {
            $agent_votes[] = $row;
        } elseif (!ws_poll_vote_is_nobodys($row)) {
            $user_ids[] = (int) $row['user_id'];
        }
    }

    $people = ws_people($user_ids);
    $agents = ws_poll_agent_voters($agent_votes);
    // An agent reading with its own key: where it may vote, the choice shown
    // as the reader's is its own, not its owner's.
    $calling = ws_poll_calling_agent();
    // The application behind each poll in the reader's own name, where
    // nothing above read it: only there does it say whose question it is.
    $asker_apps = ws_message_app_ids(array_map(function ($poll) use ($viewer) {
        return (!isset($poll['asker_app']) && ((int) $poll['created_by'] === (int) $viewer['id'])) ? (int) $poll['message_id'] : 0;
    }, $polls));
    $out = array();

    foreach ($polls as $poll) {
        $poll_id = (int) $poll['id'];
        $anonymous = ((int) $poll['anonymous'] === 1);
        $closed = ((int) $poll['closed_at'] > 0);
        $counts = array();
        $voters = array();
        $mine = array();
        $my_text = '';
        $people_voted = array();
        $agents_voted = array();
        $agent_counts = array();
        $reader_app = ($calling && ws_poll_agent_may_vote($calling, $poll)) ? (int) $calling['app_id'] : 0;
        $words = array();
        // An anonymous poll that takes no more votes reads for everybody as
        // for somebody who did not vote, its voters replaced yet or not.
        $over = $anonymous && ws_poll_anonymous_over($poll, ws_poll_in_past($poll));

        foreach ($votes[$poll_id] ?? array() as $vote) {
            $option_id = (int) $vote['option_id'];
            $voter_guest = (int) $vote['guest_id'];
            $counts[$option_id] = ($counts[$option_id] ?? 0) + 1;
            $people_voted[ws_poll_voter_key($vote)] = true;

            if (ws_poll_vote_is_agents($vote)) {
                $agent_counts[$option_id] = ($agent_counts[$option_id] ?? 0) + 1;
                $agents_voted[ws_poll_voter_key($vote)] = true;
            }

            // The words on the "Other" row go with the voter's name; an
            // anonymous poll lists them alone (poll_anonymous.php).
            $text = (string) $vote['other_text'];

            if ($anonymous) {
                if (($text !== '') && ws_poll_words_shown($vote, ws_poll_words_since())) {
                    $words[$option_id][] = $text;
                }
            } elseif (ws_poll_vote_is_nobodys($vote)) {
                // Counted, and nobody's.
            } elseif (ws_poll_vote_is_agents($vote)) {
                $voters[$option_id][] = array('text' => $text) + $agents[(int) $vote['app_id']];
            } elseif (($voter_guest > 0) && function_exists('ws_guest_sender')) {
                $voter = ws_guest_sender($voter_guest);
                $voters[$option_id][] = array('id' => 0, 'name' => (string) $voter['name'], 'avatar' => (string) $voter['avatar'], 'guest' => true, 'text' => $text);
            } else {
                $voters[$option_id][] = array('id' => (int) $vote['user_id'], 'name' => $people[(int) $vote['user_id']]['name'] ?? ws_person_name($vote['user_id']),
                    'avatar' => $people[(int) $vote['user_id']]['avatar'] ?? '', 'text' => $text);
            }

            // A replaced voter has both numbers, so it is no reader's vote.
            $is_reader = ($guest_reader > 0) ? (((int) $vote['user_id'] === 0) && ($voter_guest === $guest_reader))
                : (($voter_guest === 0) && (($reader_app > 0) ? ((int) $vote['app_id'] === $reader_app)
                    : (!ws_poll_vote_is_agents($vote) && ((int) $vote['user_id'] === (int) $viewer['id']))));

            if ($is_reader && !$over) {
                $mine[] = $option_id;
                $my_text = ($text !== '') ? $text : $my_text;
            }
        }

        $top = empty($counts) ? 0 : max($counts);
        $list = array();

        foreach ($options[$poll_id] ?? array() as $option) {
            $option_id = (int) $option['id'];
            $count = $counts[$option_id] ?? 0;

            $part = ws_poll_part_of_row($option, $parts_ready);
            $is_mine = in_array($option_id, $mine, true);

            $list[] = array(
                'id'          => $option_id,
                'label'       => (string) $option['label'],
                'count'       => $count,
                // How many of the count are agents' votes, also where the
                // poll is anonymous.
                'agents'      => $agent_counts[$option_id] ?? 0,
                'mine'        => $is_mine,
                'leading'     => ($top > 0) && ($count === $top),
                'voters'      => $voters[$option_id] ?? array(),
                // An anonymous poll's words, nobody's name with them.
                'words'       => $part['other'] ? ws_poll_words_sort($poll_id, $words[$option_id] ?? array()) : array(),
                'description' => $part['description'],
                'picture'     => $pictures[$part['file_id']] ?? null,
                'links'       => $part['links'],
                'recommended' => $part['recommended'],
                'other'       => $part['other'],
                // The reader's own words on the "Other" row, for the form.
                'my_text'     => ($part['other'] && $is_mine) ? $my_text : '',
            );
        }

        $channel = ws_question_place((int) $poll['channel_id'], $held);
        $withdrawn = ((int) ($poll['withdrawn_at'] ?? 0) > 0);
        $links = $again[$poll_id] ?? array('again_of' => 0, 'again_of_message' => 0, 'asked_again' => 0, 'asked_again_message' => 0);
        // The person who asked, with the question their own message; an
        // application's poll is changed and taken back through its key, never
        // by its owner (ws_poll_is_asker()).
        $own_question = ws_poll_person_asked($poll, $viewer['id'], (int) ($poll['asker_app'] ?? ($asker_apps[(int) $poll['message_id']] ?? 0)));

        if (!isset($held['can_post'][(int) $poll['channel_id']])) {
            $held['can_post'][(int) $poll['channel_id']] = ws_can_post_channel($viewer, $channel);
        }

        $can_post = $held['can_post'][(int) $poll['channel_id']];
        $in_past = ws_poll_in_past($poll);

        // Asked of named people, settled by the first answer (agent_question.php).
        $question = ws_agent_question_map_fields($poll, $viewer, $held);
        $can_vote = ws_poll_vote_state($poll, $in_past)['ok'] && $can_post;
        $rights = ws_poll_asker_rights(array(
            'closed'         => $closed,
            'withdrawn'      => $withdrawn,
            'in_past'        => $in_past,
            'agent_question' => !empty($question['agent_question']),
            'own_question'   => $own_question,
            'can_post'       => $can_post,
            'again_ready'    => ws_poll_again_ready(),
            'closer'         => ws_can_close_poll($viewer, $poll, $channel),
        ));

        $out[(int) $poll['message_id']] = $question + array(
            'id'         => $poll_id,
            'multiple'   => ((int) $poll['multiple'] === 1),
            'anonymous'  => $anonymous,
            'closed'     => $closed,
            'closes_at'  => (int) $poll['closes_at'],
            'closes'     => ((int) $poll['closes_at'] > 0) ? pg_short_time_text($poll['closes_at']) : '',
            'closed_on'  => $closed ? ws_time_label($poll['closed_at']) : '',
            'closed_at'  => (int) $poll['closed_at'],
            'voters'     => count($people_voted),
            'agent_voters' => count($agents_voted),
            'options'    => $list,
            // What the answer to an agent question was given to.
            'words_mark' => $question['agent_question'] ? ws_agent_question_words_mark($poll, $options[$poll_id] ?? array()) : '',
            'voted'      => !empty($mine),
            // Refused past closes_at before anything closes the poll, and in an
            // earlier version of the conversation, as the vote refuses it.
            'can_vote'   => $can_vote && (!$question['agent_question'] || $question['can_answer']),
            'can_close'  => $rights['can_close'],
            // The asker changes it while it is open; the form is filled from these.
            'can_edit'   => $rights['can_edit'],
            // Taken back and asked again (poll_again.php).
            'withdrawn'           => $withdrawn,
            'withdrawn_at'        => (int) ($poll['withdrawn_at'] ?? 0),
            'can_withdraw'        => $rights['can_withdraw'],
            'can_ask_again'       => $rights['can_ask_again'],
            'again_of'            => $links['again_of'],
            'again_of_message'    => $links['again_of_message'],
            'asked_again'         => $links['asked_again'],
            'asked_again_message' => $links['asked_again_message'],
            'closes_date' => ((int) $poll['closes_at'] > 0) ? date('Y-m-d', (int) $poll['closes_at']) : '',
            'closes_time' => ((int) $poll['closes_at'] > 0) ? date('H:i', (int) $poll['closes_at']) : '',
            'result_id'  => (int) $poll['result_message_id'],
        );
    }

    return $out;
}

/**
 * The asker closes their own poll; so does whoever runs the channel.
 *
 * @param array $viewer
 * @param array $poll
 * @param array $channel
 * @return bool
 */
function ws_can_close_poll($viewer, $poll, $channel)
{
    if ((int) $poll['created_by'] === (int) $viewer['id']) {
        return true;
    }

    return ws_can_manage_channel($viewer, $channel);
}

/**
 * Can a vote be cast in the poll as it stands, before who votes is asked? A
 * poll in an earlier version of the conversation is kept as it was
 * (eras.php); a closed one takes no vote; one whose time ran out is refused
 * as closed and said to be expired, so that the vote closes it. The field
 * names what refused it, as the API answers.
 *
 * @param array    $poll    ws_polls row
 * @param bool     $in_past its message is in an earlier version
 * @param int|null $now
 * @return array ok, error, field, expired
 */
function ws_poll_vote_state($poll, $in_past, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    if ($in_past) {
        return array('ok' => false, 'error' => lang('This message is in an earlier version of the conversation, which is kept as it was.'), 'field' => 'message_id', 'expired' => false);
    }

    // Taken back by its asker (poll_again.php): greyed, no vote, no result.
    if ((int) ($poll['withdrawn_at'] ?? 0) > 0) {
        return array('ok' => false, 'error' => ws_poll_withdrawn_text($poll), 'field' => 'withdrawn_at', 'expired' => false);
    }

    // An agent question is closed by its answer alone.
    if ((int) $poll['closed_at'] > 0) {
        return array('ok' => false, 'error' => ws_agent_question_is($poll) ? lang('The question was already answered.') : lang('The poll is closed.'), 'field' => 'closes_at', 'expired' => false);
    }

    if (((int) $poll['closes_at'] > 0) && ((int) $poll['closes_at'] <= $now)) {
        return array('ok' => false, 'error' => lang('The poll is closed.'), 'field' => 'closes_at', 'expired' => true);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'expired' => false);
}

/**
 * Is the poll's message in an earlier version of the conversation?
 *
 * @param array $poll ws_polls row
 * @return bool
 */
function ws_poll_in_past($poll)
{
    return function_exists('ws_message_in_past') && ws_message_in_past(array('id' => (int) $poll['message_id'], 'channel_id' => (int) $poll['channel_id']));
}

/**
 * May this person vote in the poll now? The checks ws_poll_vote() makes,
 * without writing, so that a dry run meets the same refusals.
 *
 * @param array $viewer
 * @param array $poll
 * @return array ok, error, field, expired
 */
function ws_poll_vote_check($viewer, $poll)
{
    $state = ws_poll_vote_state($poll, ws_poll_in_past($poll));

    if (!$state['ok']) {
        return $state;
    }

    // A poll whose question was deleted is gone for the panel as for the API.
    $message = ws_message((int) $poll['message_id']);

    if (!is_array($message) || ((int) $message['deleted_at'] > 0)) {
        return array('ok' => false, 'error' => lang('That poll could not be found.'), 'field' => 'message_id', 'expired' => false);
    }

    $channel = ws_channel($poll['channel_id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'), 'field' => '', 'expired' => false);
    }

    // The questions before a job are answered together
    // (ws_talk_questions_send()): one answer alone would wake the assistant.
    if (ws_agent_question_is($poll) && ws_channel_is_assistant_talk($channel)) {
        return array('ok' => false, 'error' => lang('Answer the assistant\'s questions in its talk, all together.'), 'field' => '', 'expired' => false);
    }

    // Only the people an agent question asks answer it.
    $refusal = ws_agent_question_is($poll) ? ws_agent_question_answer_check($viewer, $poll) : '';

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'field' => '', 'expired' => false);
    }

    return $state;
}

/**
 * Casts this person's vote, replacing the one they cast before. An empty
 * choice takes the vote back. Choosing the "Other" row needs the voter's
 * own words.
 *
 * @param array  $viewer
 * @param array  $poll
 * @param int[]  $option_ids
 * @param string $other_text the words on the "Other" row
 * @param int    $app_id     the agent's application voting as itself, whose owner $viewer is; the
 *                           caller asked ws_poll_agent_may_vote(). 0 for the person
 * @param string|null $words_mark what an agent question's card was drawn with
 *                               (ws_agent_question_words_mark()); null: not said
 * @return array ok, error, field
 */
function ws_poll_vote($viewer, $poll, $option_ids, $other_text = '', $app_id = 0, $words_mark = null)
{
    $checked = ws_poll_vote_check($viewer, $poll);

    if (!$checked['ok']) {
        if ($checked['expired']) {
            ws_poll_close(null, $poll);
        }

        return array('ok' => false, 'error' => $checked['error'], 'field' => $checked['field']);
    }

    $valid = array_map('intval', (array) db_values("SELECT id FROM ws_poll_options WHERE poll_id = '" . (int) $poll['id'] . "'"));
    $choice = ws_poll_vote_choice($option_ids, $valid, (int) $poll['multiple'] === 1);

    if (!$choice['ok']) {
        return array('ok' => false, 'error' => lang('That option is no longer in the poll.'), 'field' => 'option_ids');
    }

    $chosen = $choice['chosen'];
    $other_id = ws_poll_other_id((int) $poll['id']);
    $text = ws_poll_other_text($other_text);
    $worded = ws_poll_other_check($chosen, $other_id, $text);

    if (!$worded['ok']) {
        return array('ok' => false, 'error' => $worded['error'], 'field' => $worded['field']);
    }

    // An agent question is settled by its first answer: closed before the
    // answer is written; its line is no decision (agent_question_stack.php),
    // and the asking agent is woken.
    $question = ws_agent_question_is($poll);

    // What an application asked is a person's to answer.
    if ($question && ((int) $app_id > 0)) {
        return array('ok' => false, 'error' => lang('Only the people asked can answer this question.'), 'field' => '');
    }

    if ($question) {
        $refusal = ws_agent_question_choice_refusal($chosen);

        if ($refusal === '') {
            $message = ws_message((int) $poll['message_id']);
            $options = (array) db_items("SELECT * FROM ws_poll_options WHERE poll_id = '" . (int) $poll['id'] . "'");
            $refusal = ws_agent_question_seen_refusal($words_mark, ws_agent_question_words_mark(array('body' => $message['body'] ?? '') + $poll, $options));
        }

        if ($refusal !== '') {
            return array('ok' => false, 'error' => $refusal, 'field' => 'option_ids');
        }

        if (!ws_agent_question_settle($viewer, $poll)) {
            return array('ok' => false, 'error' => lang('The question was already answered.'), 'field' => 'closes_at');
        }
    }

    require_once(dirname(__FILE__) . '/poll_vote_write.php');
    $written = ws_poll_vote_write((int) $poll['id'], ((int) $app_id > 0) ? 0 : (int) $viewer['id'], 0, $chosen, $other_id, $text, $question, $app_id);

    if (!$written['ok']) {
        return $written;
    }

    // The answer as a line of the conversation, before the box is touched so
    // that whoever reads it again finds the line named.
    if ($question) {
        ws_agent_question_line_write($viewer, $poll);
    }

    ws_message_touch($poll['message_id']);

    if ($question) {
        ws_agent_question_wake($viewer, $poll);
    }

    return array('ok' => true, 'error' => '', 'field' => '');
}

/**
 * The options a vote chooses: each once, in the order chosen, the first only
 * where the poll takes one answer. An option that is not the poll's any more
 * (the asker left it out while the voter chose) refuses the vote: left out of
 * the choice it would leave nothing chosen, which takes the earlier vote
 * back. Pure.
 *
 * @param int[] $option_ids what the voter chose
 * @param int[] $valid      the poll's options now
 * @param bool  $multiple   the poll takes several answers
 * @return array ok, chosen
 */
function ws_poll_vote_choice($option_ids, $valid, $multiple)
{
    $valid = array_map('intval', (array) $valid);
    $chosen = array();

    foreach ((array) $option_ids as $option_id) {
        $option_id = (int) $option_id;

        if ($option_id <= 0) {
            continue;
        }

        if (!in_array($option_id, $valid, true)) {
            return array('ok' => false, 'chosen' => array());
        }

        if (!in_array($option_id, $chosen, true)) {
            $chosen[] = $option_id;
        }
    }

    if ((count($chosen) > 1) && !$multiple) {
        $chosen = array($chosen[0]);
    }

    return array('ok' => true, 'chosen' => $chosen);
}

/**
 * Closes a poll and writes its result into the channel. A clear winner is
 * written as a decision, so it lands on the Decisions tab; a tie or a poll
 * nobody voted in is said as a line of the system's, and the decision stays
 * with the people.
 *
 * @param array|null $viewer whoever closed it; null when its time ran out
 * @param array      $poll
 * @return array ok, error, result_message_id
 */
function ws_poll_close($viewer, $poll)
{
    if ((int) $poll['closed_at'] > 0) {
        return array('ok' => true, 'error' => '', 'result_message_id' => (int) $poll['result_message_id']);
    }

    // A poll taken back writes no result (poll_again.php).
    if ((int) ($poll['withdrawn_at'] ?? 0) > 0) {
        return array('ok' => true, 'error' => '', 'result_message_id' => 0);
    }

    // An agent question closes itself when it is answered (agent_question.php).
    $refusal = ws_agent_question_close_refusal($poll);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'result_message_id' => 0);
    }

    $channel = ws_channel($poll['channel_id']);

    if (($viewer !== null) && !ws_can_close_poll($viewer, $poll, $channel)) {
        return array('ok' => false, 'error' => lang('Only the person who asked, or whoever runs the channel, can close the poll.'), 'result_message_id' => 0);
    }

    $now = time();

    // Closed first, so two requests arriving together do not both write a result.
    db("UPDATE ws_polls SET closed_at = '" . $now . "', closed_by = '" . (($viewer !== null) ? (int) $viewer['id'] : 0) . "'
        WHERE id = '" . (int) $poll['id'] . "' AND closed_at = 0");

    if (mysqli_affected_rows(db::$con) < 1) {
        return array('ok' => true, 'error' => '', 'result_message_id' => 0);
    }

    // A poll whose question was deleted closes without a word: its result
    // would bring the deleted question back into the channel.
    $message = ws_message((int) $poll['message_id']);

    $over = ws_poll_anonymous_over(array('closed_at' => $now) + $poll);

    if (!is_array($message) || ((int) $message['deleted_at'] > 0)) {
        if ($over) {
            ws_poll_anonymise((int) $poll['id']);
        }

        return array('ok' => true, 'error' => '', 'result_message_id' => 0);
    }

    $labels = array();

    foreach ((array) db_items("SELECT id, label FROM ws_poll_options WHERE poll_id = '" . (int) $poll['id'] . "' ORDER BY sort, id") as $option) {
        $labels[(int) $option['id']] = (string) $option['label'];
    }

    // A vote being written this moment is still counted.
    require_once(dirname(__FILE__) . '/poll_vote_write.php');
    require_once(dirname(__FILE__) . '/poll_agent_votes.php');
    ws_poll_votes_wait((int) $poll['id']);

    // A guest of the room votes with user_id 0 and their own guest_id.
    $guest_votes = function_exists('ws_guest_votes_ready') && ws_guest_votes_ready();
    $tally = ws_poll_result_tally($labels, (array) db_items("SELECT option_id, user_id" . ($guest_votes ? ', guest_id' : ', 0 AS guest_id') . ws_poll_agent_votes_column() . " FROM ws_poll_votes WHERE poll_id = '" . (int) $poll['id'] . "'"));

    // Counted: an anonymous poll keeps nothing of who voted from here on.
    if ($over) {
        ws_poll_anonymise((int) $poll['id']);
    }

    $counts = $tally['counts'];
    $voters = $tally['voters'];
    $top = $tally['top'];
    $winners = $tally['winners'];
    $agents = $tally['agents'];

    $asker = ws_viewer((array) pg_load_user_row((int) $poll['created_by']));
    // The result line is posted for every reader of the channel: a message
    // tag in the question reads as its number, and every other # tag (a
    // private channel, a page, an order, a file) stays a tag, drawn by each
    // reader's rights, never named as the asker may read it.
    $question_body = ws_message_refs_as_numbers((string) db_value("SELECT body FROM ws_messages WHERE id = '" . (int) $poll['message_id'] . "'"));
    $question_tokens = ws_tokens($question_body);
    $question_people = array_values(array_filter($question_tokens, function ($token) {
        return $token['sigil'] === '@';
    }));
    $question = ws_plain_line($asker, $question_body, ws_refs_resolve($asker, $question_people) + ws_plain_refs_kept_as_tags($question_tokens));
    $result_id = 0;

    if (count($winners) === 1) {
        // Written in the asker's name: the decision is the channel's answer to
        // their question, and it is theirs to change if it turns out wrong.
        // An agent's poll is answered in the agent's name, so the result never
        // reads as a decision of the person the agent acts for.
        $body = lang(array('string' => 'Poll result: **{var:1}** ({var:2} of {var:3} voter{suffix:3}) - {var:4}', 'vars' => array($winners[0], $top, $voters, $question), 'suffix' => array('', '', ((int) $voters === 1) ? '' : 's')));
        // Where agents voted too, the line tells them from the people.
        if ($agents > 0) {
            $body = lang(array('string' => 'Poll result: **{var:1}** ({var:2} of {var:3} voters; people {var:4} of {var:5}, agents {var:6} of {var:7}) - {var:8}', 'vars' => array($winners[0], $top, $voters,
                $top - $tally['winner_agents'][0], $voters - $agents, $tally['winner_agents'][0], $agents, $question)));
        }

        $app_id = ws_message_app_id($poll['message_id']);

        // A disabled account keeps its role and rights, so it is still a
        // member here; nothing is written in its name.
        if ($asker['member'] && !pg_user_id_is_disabled((int) $poll['created_by']) && ws_can_post_channel($asker, $channel)) {
            $sent = ws_message_send($asker, $channel, $body, array('kind' => 'decision', 'parent_id' => (int) $poll['message_id'], 'app_id' => $app_id, 'unattended' => true));
            $result_id = $sent['ok'] ? (int) $sent['message_id'] : 0;
        }

        if ($result_id === 0) {
            $result_id = ws_message_system($channel['id'], $body);
        }
    } elseif (count($winners) > 1) {
        $tied = array_map(function ($winner, $winner_agents) use ($top, $agents) {
            return ws_poll_split_text($winner, $top, $winner_agents, $agents > 0);
        }, $winners, $tally['winner_agents']);
        $result_id = ws_message_system($channel['id'], lang(array('string' => 'The poll ended in a tie between {var:1} ({var:2} vote{suffix:2} each) - {var:3}', 'vars' => array(implode(', ', $tied), $top, $question), 'suffix' => array('', ((int) $top === 1) ? '' : 's'))));
    } else {
        $result_id = ws_message_system($channel['id'], lang(array('string' => 'The poll closed without a vote - {var:1}', 'vars' => $question)));
    }

    db("UPDATE ws_polls SET result_message_id = '" . (int) $result_id . "' WHERE id = '" . (int) $poll['id'] . "'");
    ws_message_touch($poll['message_id']);

    // Announced for public channels only, the way their messages are.
    if ($channel && ((string) $channel['kind'] === 'public') && function_exists('pg_announce')) {
        $options = array();

        foreach ($labels as $option_id => $label) {
            $options[] = array('id' => (int) $option_id, 'label' => $label, 'votes' => (int) $counts[$option_id], 'agent_votes' => (int) $tally['agent_counts'][$option_id]);
        }

        pg_announce('workspace.poll.closed', array(
            'id'                => (int) $poll['id'],
            'message_id'        => (int) $poll['message_id'],
            'channel_id'        => (int) $channel['id'],
            'channel'           => (string) $channel['name'],
            // Read as the webhooks read a message's text (ws_message_send()).
            'question'          => ws_plain_line($asker, $question_body, null, false, true),
            'options'           => $options,
            'voters'            => $voters,
            'agent_voters'      => $agents,
            'winner'            => (count($winners) === 1) ? $winners[0] : null,
            'tie'               => (count($winners) > 1),
            'closed_by'         => ($viewer !== null) ? (int) $viewer['id'] : 0,
            'result_message_id' => (int) $result_id,
        ));
    }

    return array('ok' => true, 'error' => '', 'result_message_id' => (int) $result_id);
}

/**
 * A closing poll's count: the votes of each listed option, the people and
 * guests who voted (a guest's vote has user_id 0, so each guest is told apart
 * by guest_id) and the agents among them, the most votes and the options that
 * have them, in the options' order. A vote for an option no longer listed
 * counts for nothing.
 * Pure.
 *
 * @param array $labels option id => label, in the options' order
 * @param array $votes  rows of option_id, user_id, guest_id, app_id
 * @return array counts (option id => votes), voters, top, winners (labels),
 *               agent_counts (option id => votes of agents), agents (voters
 *               that are agents), winner_agents (a winner's votes of agents)
 */
function ws_poll_result_tally($labels, $votes)
{
    require_once(dirname(__FILE__) . '/poll_agent_votes.php');
    $counts = array_fill_keys(array_keys((array) $labels), 0);
    $agent_counts = $counts;
    $voters = array();
    $agents = array();

    foreach ((array) $votes as $vote) {
        $option_id = (int) $vote['option_id'];

        if (!array_key_exists($option_id, $counts)) {
            continue;
        }

        $counts[$option_id]++;
        $voter = ws_poll_voter_key($vote);
        $voters[$voter] = true;

        if (ws_poll_vote_is_agents($vote)) {
            $agent_counts[$option_id]++;
            $agents[$voter] = true;
        }
    }

    $top = empty($counts) ? 0 : max($counts);
    $winners = array();
    $winner_agents = array();

    foreach ($counts as $option_id => $count) {
        if (($top > 0) && ($count === $top)) {
            $winners[] = (string) $labels[$option_id];
            $winner_agents[] = $agent_counts[$option_id];
        }
    }

    return array('counts' => $counts, 'voters' => count($voters), 'top' => $top, 'winners' => $winners,
        'agent_counts' => $agent_counts, 'agents' => count($agents), 'winner_agents' => $winner_agents);
}

/**
 * Closes the polls of a channel whose time ran out. Asked whenever the
 * channel is opened or read again, so no scheduled job is needed.
 *
 * @param int $channel_id
 */
function ws_polls_autoclose($channel_id)
{
    if (!ws_interact_ready()) {
        return;
    }

    // A poll of an earlier version of a cleared conversation is kept as it
    // was (eras.php): closing it would write its result into the
    // conversation of now, and the person closing it by hand is refused too.
    $floor = function_exists('ws_channel_floor') ? (int) ws_channel_floor($channel_id) : 0;

    foreach ((array) db_items("SELECT * FROM ws_polls
        WHERE channel_id = '" . (int) $channel_id . "' AND message_id > '" . $floor . "' AND closed_at = 0 AND closes_at > 0 AND closes_at <= '" . time() . "'"
        . (ws_poll_again_ready() ? ' AND withdrawn_at = 0' : '') . "
        LIMIT 10") as $poll) {
        ws_poll_close(null, $poll);
    }
}
