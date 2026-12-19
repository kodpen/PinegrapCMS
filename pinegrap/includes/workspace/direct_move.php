<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the team's old chat talks moved into direct messages. A
 * chat_conversations row of channel "backend" whose two sides are both of
 * the team now is written into the pair's direct message, line by line in
 * its order, and then deleted from the chat tables, one transaction a
 * conversation. A talk one of whose sides is outside the team, or gone,
 * stays the chat's. Run by the upgrade step 11.0.297; a rerun finds only
 * what has not moved.
 *
 * A person's text becomes a plain message no tag syntax reads, its time
 * kept; an attachment the message's file, moved into the direct message's
 * folder so only its two people open it (get_file.php); a system line (a
 * closing note) is not moved. Each side's read cursor becomes the new id
 * of the line it had read up to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/direct.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/files.php');

/** Zero-width space: put before a mark so no reader of a message takes it as syntax. */
define('WS_DIRECT_MOVE_BREAK', "\xE2\x80\x8B");

/**
 * Does this chat conversation move into a direct message: a panel talk
 * (channel "backend") whose two sides are two different accounts, both of
 * the team now? Pure.
 *
 * @param array $conversation chat_conversations row
 * @param array $initiator    ws_rights() of its initiator
 * @param array $target       ws_rights() of its target
 * @return bool
 */
function ws_direct_move_takes($conversation, $initiator, $target)
{
    if ((string) ($conversation['channel'] ?? '') !== 'backend') {
        return false;
    }

    if (((int) ($initiator['id'] ?? 0) !== (int) ($conversation['initiator_user_id'] ?? 0))
        || ((int) ($target['id'] ?? 0) !== (int) ($conversation['target_user_id'] ?? 0))) {
        return false;
    }

    return ws_direct_can_pair($initiator, $target);
}

/**
 * A chat line's text as a plain message: a tag (<@user:1>, <#task:2>) and
 * a block a line starts (a table's |, a checklist's - [ ], a code fence, a
 * ::: title) are broken by a zero-width space, so the text reads as it was
 * typed and links, mentions or makes nothing. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_direct_chat_plain($text)
{
    $text = preg_replace('/<([@#])/u', '<' . WS_DIRECT_MOVE_BREAK . '$1', (string) $text);

    return preg_replace('/^([ \t]*)(\||[-*][ \t]\[[ xX]\]|```|~~~|:::)/mu', '$1' . WS_DIRECT_MOVE_BREAK . '$2', $text);
}

/**
 * A chat line as the direct message's message, or null when it is not
 * moved: a system line (a closing note), a line with no sender, a line
 * with neither text nor file. An attachment becomes the message's file; a
 * recording too, which the Workspace plays by its name. An attachment
 * whose file is gone keeps its name as the text. Pure.
 *
 * @param array $line        chat_messages row
 * @param bool  $file_exists whether the attachment's files row is there
 * @return array|null sender_id, body, file_id, file_name, created_at
 */
function ws_direct_from_chat_line($line, $file_exists)
{
    if ((string) ($line['sender_kind'] ?? '') !== 'user') {
        return null;
    }

    $sender = (int) ($line['sender_user_id'] ?? 0);

    if ($sender <= 0) {
        return null;
    }

    $body = trim((string) ($line['body'] ?? ''));
    $kind = (string) ($line['attachment_kind'] ?? 'none');
    $file_id = (int) ($line['attachment_file_id'] ?? 0);
    $name = trim((string) ($line['attachment_name'] ?? ''));
    $attached = ($kind !== '') && ($kind !== 'none') && ($file_id > 0);

    if ($attached && !$file_exists) {
        $body = trim($body . (($body !== '' && $name !== '') ? "\n" : '') . $name);
        $attached = false;
    }

    if (!$attached && ($body === '')) {
        return null;
    }

    return array(
        'sender_id'  => $sender,
        'body'       => ws_direct_chat_plain($body),
        'file_id'    => $attached ? $file_id : 0,
        'file_name'  => $attached ? mb_substr(($name !== '') ? $name : ('file-' . $file_id), 0, 255) : '',
        'created_at' => max(0, (int) ($line['created_at'] ?? 0)),
    );
}

/**
 * The lines of a talk that move, as messages keyed by their old chat line
 * id, in the talk's order. Empty for a talk closed with nothing said: its
 * only line is the closing note, so the direct message gets no line at
 * all, not even "Earlier talk, moved from the chat.". Pure.
 *
 * @param array[] $lines          chat_messages rows, in id order
 * @param int[]   $existing_files ids of the attachments whose files row is there
 * @return array old line id => ws_direct_from_chat_line()
 */
function ws_direct_move_messages($lines, $existing_files)
{
    $existing = array_map('intval', (array) $existing_files);
    $out = array();

    foreach ((array) $lines as $line) {
        $file_id = (int) ($line['attachment_file_id'] ?? 0);
        $message = ws_direct_from_chat_line($line, in_array($file_id, $existing, true));

        if ($message !== null) {
            $out[(int) $line['id']] = $message;
        }
    }

    return $out;
}

/**
 * A side's read cursor in the direct message after the move: the new id of
 * the last moved line its chat cursor had reached. A direct message that
 * already held lines keeps the cursor its member had there, and takes the
 * moved one only when that member had read everything in it. Pure.
 *
 * @param int   $chat_cursor the side's chat last_read_id
 * @param array $map         old chat line id => new message id, in order
 * @param int   $existing    the member's last_read_id in the direct message before the move
 * @param int   $last_before the direct message's last message id before the move (0: empty)
 * @return int
 */
function ws_direct_moved_cursor($chat_cursor, $map, $existing, $last_before)
{
    $chat_cursor = (int) $chat_cursor;
    $existing = (int) $existing;
    $moved = 0;

    foreach ((array) $map as $old => $new) {
        if (((int) $old <= $chat_cursor) && ((int) $new > $moved)) {
            $moved = (int) $new;
        }
    }

    if (((int) $last_before > 0) && ($existing < (int) $last_before)) {
        return $existing;
    }

    return max($existing, $moved);
}

/**
 * Does the moved talk start after the line "Earlier talk, moved from the
 * chat.": the direct message already holds a line newer than the talk's
 * first, so the old lines, written after it, would read as its sequel. A
 * pair's second chat talk follows its first without one, a rerun too. Pure.
 *
 * @param int $last_before     the direct message's last message id before the move
 * @param int $last_at         its last_message_at
 * @param int $first_line_time the talk's first line's time
 * @return bool
 */
function ws_direct_move_separated($last_before, $last_at, $first_line_time)
{
    return ((int) $last_before > 0) && ((int) $last_at > (int) $first_line_time);
}

/**
 * The chat's panel talks, oldest first, after a conversation id.
 *
 * @param int $after
 * @param int $limit
 * @return array[]
 */
function ws_direct_move_candidates($after, $limit = 200)
{
    return (array) db_items("SELECT * FROM chat_conversations
        WHERE channel = 'backend' AND id > '" . (int) $after . "'
        ORDER BY id
        LIMIT " . max(1, (int) $limit));
}

/**
 * The pair's direct message, found or made (with no member read yet); the
 * conversation's initiator is its maker and its start its time. Written
 * without ws_direct_open(), which asks the chat's switch: the talks move
 * whether the chat is on or not.
 *
 * @param int $a
 * @param int $b
 * @param int $created_at
 * @return int 0 when it could not be made
 */
function ws_direct_move_channel($a, $b, $created_at)
{
    $found = ws_direct_pair_ids($a, $b);

    if ($found) {
        return (int) $found[0];
    }

    $created_at = max(1, (int) $created_at);

    db("INSERT INTO ws_channels (name, kind, topic, owner_user_id, contact_id, department_id, created_by, created_at, last_message_at)
        VALUES ('', 'direct', '', 0, 0, 0, '" . (int) $a . "', '" . $created_at . "', '" . $created_at . "')");

    $channel_id = (int) mysqli_insert_id(db::$con);

    if ($channel_id <= 0) {
        return 0;
    }

    foreach (array((int) $a, (int) $b) as $member) {
        db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, last_read_id, notify, joined_at)
            VALUES ('" . $channel_id . "', '" . $member . "', 'member', 0, 'all', '" . $created_at . "')");
    }

    ws_channel_membership_forget();

    return $channel_id;
}

/**
 * Moves one chat conversation into its pair's direct message, in one
 * transaction. "kept" when it is not the team's or its files have no
 * folder to go to; it then stays the chat's.
 *
 * @param array $conversation chat_conversations row
 * @return string moved | kept
 */
function ws_direct_move_conversation($conversation)
{
    $a = (int) $conversation['initiator_user_id'];
    $b = (int) $conversation['target_user_id'];

    if (!ws_direct_move_takes($conversation, ws_rights_for_id($a), ws_rights_for_id($b))) {
        return 'kept';
    }

    $lines = (array) db_items("SELECT * FROM chat_messages
        WHERE conversation_id = '" . (int) $conversation['id'] . "'
        ORDER BY id");

    $file_ids = array();

    foreach ($lines as $line) {
        if (((string) ($line['attachment_kind'] ?? 'none') !== 'none') && ((int) $line['attachment_file_id'] > 0)) {
            $file_ids[] = (int) $line['attachment_file_id'];
        }
    }

    $existing_files = $file_ids
        ? array_map('intval', (array) db_values("SELECT id FROM files WHERE id IN (" . implode(',', $file_ids) . ")"))
        : array();

    // Found or made outside the transaction: the folder table may be MyISAM,
    // and a direct message made for a talk that is kept after all is left
    // empty, which no list shows.
    $channel_id = ws_direct_move_channel($a, $b, (int) $conversation['created_at']);

    if ($channel_id <= 0) {
        return 'kept';
    }

    $folder_id = 0;

    if ($existing_files) {
        $folder_id = ws_channel_folder_id(array('id' => $channel_id, 'kind' => 'direct', 'name' => ''), $a, true);

        // Without the direct message's folder a file would stay where
        // anyone reaching the chat's folder opens it.
        if ($folder_id <= 0) {
            return 'kept';
        }
    }

    db("START TRANSACTION");

    try {
        $channel = db_item("SELECT id, last_message_id, last_message_at FROM ws_channels WHERE id = '" . $channel_id . "' FOR UPDATE");
        $last_before = (int) $channel['last_message_id'];
        $members = array();

        foreach ((array) db_items("SELECT user_id, last_read_id FROM ws_channel_members WHERE channel_id = '" . $channel_id . "'") as $member) {
            $members[(int) $member['user_id']] = (int) $member['last_read_id'];
        }

        $map = array();
        $last_at = (int) $channel['last_message_at'];

        // The separator stands before the first line that moves, at its
        // time; a talk none of whose lines move gets none.
        $messages = ws_direct_move_messages($lines, $existing_files);
        $first = reset($messages);

        if ($first && ws_direct_move_separated($last_before, (int) $channel['last_message_at'], (int) $first['created_at'])) {
            db("INSERT INTO ws_messages (channel_id, sender_kind, sender_id, kind, body, created_at)
                VALUES ('" . $channel_id . "', 'system', 0, 'system', '" . e(lang('Earlier talk, moved from the chat.')) . "', '" . (int) $first['created_at'] . "')");
        }

        foreach ($messages as $old_id => $message) {
            db("INSERT INTO ws_messages (channel_id, parent_id, sender_kind, sender_id, kind, body, file_id, file_name, created_at)
                VALUES ('" . $channel_id . "', 0, 'user', '" . (int) $message['sender_id'] . "', 'message',
                    '" . e($message['body']) . "', '" . (int) $message['file_id'] . "', '" . e($message['file_name']) . "',
                    '" . (int) $message['created_at'] . "')");

            $new_id = (int) mysqli_insert_id(db::$con);
            $map[(int) $old_id] = $new_id;
            $last_at = max($last_at, (int) $message['created_at']);

            if ($message['file_id'] > 0) {
                // A file another chat talk still carries stays where it is.
                db("UPDATE files SET folder = '" . $folder_id . "'
                    WHERE id = '" . (int) $message['file_id'] . "'
                        AND NOT EXISTS (SELECT 1 FROM chat_messages m
                            WHERE m.attachment_file_id = '" . (int) $message['file_id'] . "'
                                AND m.conversation_id <> '" . (int) $conversation['id'] . "')");
            }
        }

        $last_id = (int) db_value("SELECT MAX(id) FROM ws_messages WHERE channel_id = '" . $channel_id . "'");

        if ($last_id > $last_before) {
            db("UPDATE ws_channels SET last_message_id = '" . $last_id . "', last_message_at = '" . $last_at . "'
                WHERE id = '" . $channel_id . "'");
        }

        $cursors = array(
            $a => (int) $conversation['initiator_last_read_id'],
            $b => (int) $conversation['target_last_read_id'],
        );

        foreach ($cursors as $user_id => $chat_cursor) {
            $cursor = ws_direct_moved_cursor($chat_cursor, $map, $members[$user_id] ?? 0, $last_before);

            db("UPDATE ws_channel_members SET last_read_id = '" . $cursor . "'
                WHERE channel_id = '" . $channel_id . "' AND user_id = '" . (int) $user_id . "'");
        }

        db("DELETE FROM chat_messages WHERE conversation_id = '" . (int) $conversation['id'] . "'");
        db("DELETE FROM chat_conversations WHERE id = '" . (int) $conversation['id'] . "'");

        db("COMMIT");
    } catch (Exception $exception) {
        @mysqli_query(db::$con, "ROLLBACK");

        throw $exception;
    }

    return 'moved';
}
