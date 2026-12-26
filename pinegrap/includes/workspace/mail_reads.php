<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: who has read which e-mail conversation (ws_mail_reads). A
 * conversation is unread for a person while its newest incoming mail is
 * past both their mark on it and their floor, the row with conversation 0
 * that says everything up to that mail is read. The floor is written at
 * the newest mail the first time a person's count is asked for, so nobody
 * starts with a backlog, and moved by Mark all as read. Opening a
 * conversation in the E-mails screen's pane, or its card and replies in
 * the channel, marks it.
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
 * Whether a conversation is unread. Pure.
 *
 * @param int $last_in_id the newest incoming mail of the conversation
 * @param int $mark       the person's mark on it, 0 for none
 * @param int $floor      the person's floor
 * @return bool
 */
function ws_mail_unread($last_in_id, $mark, $floor)
{
    return (int) $last_in_id > max((int) $mark, (int) $floor);
}

/**
 * The person's marks on some conversations.
 *
 * @param int   $user_id
 * @param int[] $conversation_ids
 * @return array conversation id => item id
 */
function ws_mail_read_marks($user_id, $conversation_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $conversation_ids)));
    $out = array();

    if (!$ids) {
        return $out;
    }

    foreach ((array) db_items("SELECT conversation_id, item_id FROM ws_mail_reads
        WHERE user_id = '" . (int) $user_id . "' AND conversation_id IN (" . implode(',', $ids) . ")") as $row) {
        $out[(int) $row['conversation_id']] = (int) $row['item_id'];
    }

    return $out;
}

/**
 * The mails behind the mailbox's messages among some channel messages.
 * Pure.
 *
 * @param array[] $rows ws_messages rows
 * @return int[] ws_mail_items ids
 */
function ws_mail_read_item_ids($rows)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if (((string) ($row['sender_kind'] ?? '') === 'mail') && ((int) ($row['sender_id'] ?? 0) > 0)) {
            $ids[(int) $row['sender_id']] = (int) $row['sender_id'];
        }
    }

    return array_values($ids);
}

/**
 * Marks read the conversations whose card or replies a person was just
 * shown in a channel, each up to the newest of its mails among them.
 *
 * @param array   $viewer
 * @param array[] $rows   ws_messages rows the screen drew
 * @return void
 */
function ws_mail_read_rows($viewer, $rows)
{
    $ids = ws_mail_read_item_ids($rows);

    if (!$ids || !ws_mail_reads_ready()) {
        return;
    }

    $newest = array();

    foreach ((array) db_items("SELECT conversation_id, MAX(id) AS item_id FROM ws_mail_items
        WHERE id IN (" . implode(',', $ids) . ") AND conversation_id > 0 GROUP BY conversation_id ORDER BY conversation_id") as $row) {
        $newest[(int) $row['conversation_id']] = (int) $row['item_id'];
    }

    if ($newest) {
        ws_mail_read_marks_write((int) $viewer['id'], $newest);
        ws_mail_notice_read((int) $viewer['id'], array_keys($newest));
    }
}

/**
 * ws_mail_read_mark() for several conversations: one read of the marks, one
 * write of those that move. Opening the same channel again writes nothing.
 * The rows are written in the order of their key, so that two people who
 * open a channel at the same moment never wait for each other in a circle.
 *
 * @param int   $user_id
 * @param array $newest conversation id => item id, by conversation id
 * @return void
 */
function ws_mail_read_marks_write($user_id, $newest)
{
    if ((int) $user_id <= 0) {
        return;
    }

    ksort($newest);
    $marks = ws_mail_read_marks($user_id, array_keys($newest));
    $values = array();

    foreach ($newest as $conversation_id => $item_id) {
        if (!isset($marks[$conversation_id]) || ($marks[$conversation_id] < (int) $item_id)) {
            $values[] = "('" . (int) $conversation_id . "', '" . (int) $user_id . "', '" . (int) $item_id . "')";
        }
    }

    if ($values) {
        db("INSERT INTO ws_mail_reads (conversation_id, user_id, item_id)
            VALUES " . implode(', ', $values) . "
            ON DUPLICATE KEY UPDATE item_id = GREATEST(item_id, VALUES(item_id))");
    }

    // Read now: the reminders that brought them back are done (mail_remind.php).
    if (function_exists('ws_mail_reminds_read')) {
        ws_mail_reminds_read($user_id, array_keys($newest));
    }
}

/**
 * Mark all as read: the floor moves to the newest mail and the marks it
 * covers go.
 *
 * @param array $viewer
 * @return void
 */
function ws_mail_read_all($viewer)
{
    $user_id = (int) $viewer['id'];
    $newest = (int) db_value("SELECT MAX(id) FROM ws_mail_items");

    ws_mail_read_mark($user_id, 0, $newest);
    db("DELETE FROM ws_mail_reads WHERE user_id = '" . $user_id . "' AND conversation_id > 0 AND item_id <= '" . $newest . "'");

    if (function_exists('ws_mail_remind_read')) {
        ws_mail_remind_read($user_id, 0);
    }

    ws_mail_notice_read($user_id, 0);
}

