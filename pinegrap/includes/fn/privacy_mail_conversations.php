<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The retention rule "Customer conversations": e-mail, SMS and WhatsApp
 * conversations of the Workspace's mailboxes whose last message is older
 * than the period. The conversation goes with its messages, the customer's
 * name and address or number, and its files. Its card stays in its channel
 * with one line saying why it is empty, and so does what the team wrote
 * under it.
 *
 * What goes beside the messages: unsent drafts, delivery failures, the
 * stored source of a mail, reminders and read marks, the inbox lines, voice
 * transcripts, the copy in a forward, the suggestion Pinegrap AI made
 * unasked, the reply it prepared, and the line about the conversation in
 * the customer's own channels. A file something else uses stays.
 *
 * pg_privacy_mail_conversations_erase() is the ws_mail_conversations entry
 * of pg_privacy_erase_tables(). Only the rule names conversations to it: an
 * erased person's conversations stay.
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
 * The kind of a ws_mail_conversations row as SQL: mail, sms or whatsapp, by
 * its mailbox. A conversation whose mailbox was removed is told by itself:
 * without a number it is an e-mail; with one it is WhatsApp when a message
 * carries Meta's id, SMS otherwise. Pure.
 *
 * @param array $has transport (ws_mail_boxes.transport is there), phone
 *                   (ws_mail_conversations.customer_phone is there)
 * @return string
 */
function pg_privacy_mail_conversation_kind_sql(array $has)
{
    if (empty($has['transport'])) {
        return "'mail'";
    }

    $alone = empty($has['phone'])
        ? "'mail'"
        : "IF(ws_mail_conversations.customer_phone = '', 'mail', IF(EXISTS (SELECT 1 FROM ws_mail_items w WHERE w.conversation_id = ws_mail_conversations.id AND w.rfc_message_id LIKE 'wamid.%'), 'whatsapp', 'sms'))";

    return "COALESCE((SELECT IF(b.transport IN ('sms', 'whatsapp'), b.transport, 'mail') FROM ws_mail_boxes b WHERE b.id = ws_mail_conversations.box_id), " . $alone . ")";
}

/**
 * The conversations the rule takes: of a ticked kind, with no message in or
 * out since the cutoff, none waiting to be sent, no draft written since, and
 * nothing set for a day since or still to come: a snooze, a plan. Pure.
 *
 * @param string[] $kinds  the ticked kinds
 * @param int      $cutoff
 * @param array    $has    see pg_privacy_mail_conversation_kind_sql();
 *                         states (ws_mail_items.send_state is there),
 *                         reminders (ws_mail_reminders), plans
 *                         (ws_personal_plans.mail_conversation_id)
 * @return string '' when nothing is ticked
 */
function pg_privacy_mail_conversations_where(array $kinds, $cutoff, array $has)
{
    $kinds = array_values(array_intersect(pg_privacy_rule_conversation_kinds(), $kinds));

    if (!$kinds || ((int) $cutoff <= 0)) {
        return '';
    }

    return "(GREATEST(ws_mail_conversations.last_in_at, ws_mail_conversations.last_out_at, ws_mail_conversations.created_at) < '" . (int) $cutoff . "')"
        . " AND (" . pg_privacy_mail_conversation_kind_sql($has) . " IN ('" . implode("', '", $kinds) . "'))"
        . (empty($has['states']) ? '' : " AND NOT EXISTS (SELECT 1 FROM ws_mail_items i WHERE i.conversation_id = ws_mail_conversations.id"
            . " AND (i.send_state IN ('queued', 'later') OR (i.send_state = 'draft' AND i.created_at >= '" . (int) $cutoff . "')))")
        . (empty($has['reminders']) ? '' : " AND NOT EXISTS (SELECT 1 FROM ws_mail_reminders r WHERE r.conversation_id = ws_mail_conversations.id AND (r.due_at >= '" . (int) $cutoff . "'))")
        . (empty($has['plans']) ? '' : " AND NOT EXISTS (SELECT 1 FROM ws_personal_plans p WHERE p.mail_conversation_id = ws_mail_conversations.id AND (p.starts_at >= '" . (int) $cutoff . "'))");
}

/**
 * Which of the columns the condition reads this site has.
 *
 * @return array transport, phone, states, reminders, plans
 */
function pg_privacy_mail_conversations_has()
{
    return array(
        'transport' => pg_schema_has('ws_mail_boxes', 'transport'),
        'phone'     => pg_schema_has('ws_mail_conversations', 'customer_phone'),
        'states'    => pg_schema_has('ws_mail_items', 'send_state'),
        'reminders' => pg_schema_has('ws_mail_reminders', 'due_at'),
        'plans'     => pg_schema_has('ws_personal_plans', 'mail_conversation_id'),
    );
}

/**
 * How many conversations of each ticked kind a condition finds, for the dry
 * run.
 *
 * @param string   $where pg_privacy_mail_conversations_where()
 * @param string[] $kinds the ticked kinds
 * @return array kind => count, every ticked kind
 */
function pg_privacy_mail_conversation_counts($where, array $kinds)
{
    $counts = array_fill_keys(array_values(array_intersect(pg_privacy_rule_conversation_kinds(), $kinds)), 0);

    if ((string) $where === '') {
        return $counts;
    }

    foreach ((array) db_items("SELECT " . pg_privacy_mail_conversation_kind_sql(pg_privacy_mail_conversations_has()) . " AS kind, COUNT(*) AS total
        FROM ws_mail_conversations WHERE " . $where . " GROUP BY kind") as $row) {
        $counts[(string) $row['kind']] = (int) $row['total'];
    }

    return $counts;
}

/**
 * What stays of the conversations a condition finds, for the dry run: the
 * tasks made from their messages or from what an assistant wrote under
 * their cards, and the assistant's answers somebody asked for there.
 *
 * @param string $where pg_privacy_mail_conversations_where()
 * @return array tasks, answers => count
 */
function pg_privacy_mail_conversations_kept($where)
{
    $kept = array('tasks' => 0, 'answers' => 0);

    if ((string) $where === '') {
        return $kept;
    }

    if (pg_schema_has('ws_tasks', 'source_message_id')) {
        $kept['tasks'] = (int) db_value("SELECT COUNT(*) FROM (
            SELECT t.id FROM ws_tasks t
                INNER JOIN ws_messages s ON s.id = t.source_message_id AND s.sender_kind = 'mail'
                INNER JOIN ws_mail_items m ON m.id = s.sender_id
                INNER JOIN ws_mail_conversations ON ws_mail_conversations.id = m.conversation_id
                WHERE " . $where . "
            UNION SELECT t.id FROM ws_tasks t
                INNER JOIN ws_messages s ON s.id = t.source_message_id AND s.sender_kind = 'app' AND s.parent_id > 0
                INNER JOIN ws_mail_conversations ON ws_mail_conversations.message_id = s.parent_id
                WHERE " . $where . ") found");
    }

    if (pg_schema_has('ws_ai_requests', 'reply_message_id')) {
        $kept['answers'] = (int) db_value("SELECT COUNT(DISTINCT s.id) FROM ws_ai_requests r
            INNER JOIN ws_messages s ON s.id = r.reply_message_id AND s.parent_id > 0 AND s.deleted_at = 0
            INNER JOIN ws_mail_conversations ON ws_mail_conversations.message_id = s.parent_id
            WHERE " . $where);
    }

    return $kept;
}

/**
 * One conversation's kind, read before the rule deletes it.
 *
 * @param int $id
 * @return string '' for none
 */
function pg_privacy_mail_conversation_kind($id)
{
    return (string) db_value("SELECT " . pg_privacy_mail_conversation_kind_sql(pg_privacy_mail_conversations_has()) . "
        FROM ws_mail_conversations WHERE id = '" . (int) $id . "'");
}

/**
 * The Site Log line of a run: how many conversations of each kind it
 * deleted, nobody's name, address or subject. Pure but for lang().
 *
 * @param array $kinds  kind => count
 * @param array $labels kind => label (pg_privacy_rules_labels()['kinds'])
 * @return string '' when none went
 */
function pg_privacy_mail_conversations_log_line(array $kinds, array $labels)
{
    $parts = array();

    foreach (pg_privacy_rule_conversation_kinds() as $kind) {
        if ((int) ($kinds[$kind] ?? 0) > 0) {
            $parts[] = $labels[$kind] . ': ' . pg_format_number((int) $kinds[$kind], 0);
        }
    }

    return $parts
        ? lang(array('string' => 'general job deleted the customer conversations past their period: {var:1}', 'vars' => array(implode(', ', $parts))))
        : '';
}

/**
 * The files of a conversation that go with it: those neither a record nor a
 * text of the site still uses. Pure.
 *
 * @param array    $files files rows (id, name)
 * @param int[]    $named the ids a record still holds (pg_record_files_named())
 * @param callable $shown (file) => bool, whether a text shows it by name
 * @return array files rows
 */
function pg_privacy_mail_files_going(array $files, array $named, $shown)
{
    $named = array_flip(array_map('intval', $named));

    return array_values(array_filter($files, function ($file) use ($named, $shown) {
        return !isset($named[(int) $file['id']]) && !$shown($file);
    }));
}

/**
 * Whether a message under the card is the suggestion Pinegrap AI writes
 * unasked for a new conversation (mail_triage.php): of its application, no
 * answer to a request, and opening with its own bold head. Pure.
 *
 * @param array $row     ws_messages row
 * @param int   $app_id  Pinegrap AI's application
 * @param int[] $answers the messages that answer a request
 * @return bool
 */
function pg_privacy_mail_is_suggestion(array $row, $app_id, array $answers)
{
    return ((int) $app_id > 0) && ((string) $row['sender_kind'] === 'app') && ((int) $row['sender_id'] === (int) $app_id)
        && !in_array((int) $row['id'], array_map('intval', $answers), true)
        && (preg_match('/^\*\*[^*\n]+\*\* · /u', (string) $row['body']) === 1);
}

/**
 * Whether a system line of a customer's channel tells of the conversation
 * (ws_mail_customer_line_text(), in whatever language it was written): it
 * names the sender and the subject. Pure.
 *
 * @param string   $body
 * @param string[] $names    what the sender may be named by
 * @param string   $subject  the subject, or a phone conversation's first words
 * @return bool
 */
function pg_privacy_mail_line_tells(string $body, array $names, string $subject)
{
    $plain = function ($text) {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    };
    // The writer takes a live mark apart; what is left of it is not compared.
    $subject = mb_substr($plain(preg_replace('/<[@#][a-z_]+:[0-9]+>.*$/is', '', $subject)), 0, 200);

    if (($subject !== '') && (mb_strpos($body, $subject) === false)) {
        return false;
    }

    foreach ($names as $name) {
        $name = mb_substr($plain($name), 0, 200);

        if (($name !== '') && (mb_strpos($body, $name) !== false)) {
            return true;
        }
    }

    return false;
}

/**
 * A prepared reply's fields without its words: every text in them emptied,
 * the numbers that say what it was for kept. Pure.
 *
 * @param string $json ws_ai_changes.fields or snapshot
 * @return string
 */
function pg_privacy_mail_fields_emptied(string $json)
{
    $fields = json_decode($json, true);

    if (!is_array($fields)) {
        return '';
    }

    array_walk_recursive($fields, function (&$value) {
        $value = is_string($value) && !ctype_digit($value) ? '' : $value;
    });

    return (string) json_encode($fields);
}

/**
 * Counts the conversations, and deletes them when the rule runs.
 *
 * @param array $ids   ws_mail_conversations ids
 * @param bool  $apply
 * @return int how many conversations
 */
function pg_privacy_mail_conversations_erase(array $ids, $apply)
{
    $ids = array_filter(array_map('intval', $ids));

    if (!$ids || !pg_schema_has('ws_mail_conversations')) {
        return 0;
    }

    if (!$apply) {
        return (int) db_value("SELECT COUNT(*) FROM ws_mail_conversations WHERE id IN (" . implode(',', $ids) . ")");
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    if (!pg_user_ws_load()) {
        return 0;
    }

    $done = 0;

    foreach ((array) db_items("SELECT * FROM ws_mail_conversations WHERE id IN (" . implode(',', $ids) . ") ORDER BY id") as $conversation) {
        _pg_privacy_mail_conversation_delete($conversation);
        $done++;
    }

    return $done;
}

/**
 * Deletes one conversation, whole or not at all: a pass that is cut off
 * finds it again the next night.
 *
 * @param array $conversation ws_mail_conversations row
 */
function _pg_privacy_mail_conversation_delete(array $conversation)
{
    $id = (int) $conversation['id'];
    $card_id = (int) $conversation['message_id'];
    $items = (array) db_items("SELECT * FROM ws_mail_items WHERE conversation_id = '" . $id . "' ORDER BY id");
    $items = array_merge($items, _pg_privacy_mail_bounces($items));
    $item_ids = array_map('intval', array_column($items, 'id'));
    $rows = _pg_privacy_mail_messages($conversation, $items);
    $line = pg_staff_lang(function () {
        return lang('The conversation with this customer was deleted by a retention rule.');
    });
    $file_ids = array();

    foreach ($rows as $row) {
        $file_ids[] = (int) $row['file_id'];
    }

    foreach ($items as $item) {
        foreach (explode(',', (string) ($item['draft_files'] ?? '')) as $file_id) {
            $file_ids[] = (int) $file_id;
        }
    }

    // All or nothing: once a message is emptied, nothing else names its files.
    db("START TRANSACTION");

    foreach ($rows as $row) {
        $message_id = (int) $row['id'];

        if (($message_id === $card_id) && ((int) $row['deleted_at'] === 0)) {
            db("UPDATE ws_messages SET sender_id = 0, body = '" . e($line) . "', file_id = 0, file_name = '' WHERE id = '" . $message_id . "'");
        } else {
            // A system row leaves no "This message was deleted." behind it.
            db("UPDATE ws_messages SET kind = 'system', body = '', file_id = 0, file_name = '',
                deleted_at = IF(deleted_at > 0, deleted_at, '" . time() . "') WHERE id = '" . $message_id . "'");
        }

        _pg_privacy_mail_message_traces($row, $line);
        ws_message_touch($message_id);
    }

    _pg_privacy_mail_ai_texts($conversation);

    if ($item_ids) {
        db("DELETE FROM ws_mail_items WHERE id IN (" . implode(',', $item_ids) . ")");
    }

    _pg_privacy_mail_files_delete($file_ids);

    foreach ($items as $item) {
        $path = (string) ($item['raw_path'] ?? '');

        if ((strpos($path, 'mail/') === 0) && (strpos($path, '..') === false) && is_file(PG_FUNCTIONS_DIR . '/data/' . $path)) {
            @unlink(PG_FUNCTIONS_DIR . '/data/' . $path);
        }
    }

    foreach (array('ws_mail_reads', 'ws_mail_reminders') as $table) {
        if (pg_schema_has($table, 'conversation_id')) {
            db("DELETE FROM " . $table . " WHERE conversation_id = '" . $id . "'");
        }
    }

    // A person's own plan stays theirs, without the mail it was made from.
    if (pg_schema_has('ws_personal_plans', 'mail_conversation_id')) {
        db("UPDATE ws_personal_plans SET mail_conversation_id = 0 WHERE mail_conversation_id = '" . $id . "'");
    }

    db("DELETE FROM ws_mail_conversations WHERE id = '" . $id . "'");
    db("COMMIT");
}

/**
 * The delivery failures of a conversation's answers: held outside every
 * conversation, each names the answer it returns.
 *
 * @param array[] $items ws_mail_items rows of the conversation
 * @return array[] ws_mail_items rows
 */
function _pg_privacy_mail_bounces(array $items)
{
    $sent = array();

    foreach ($items as $item) {
        if (((string) $item['direction'] === 'out') && ((string) $item['rfc_message_id'] !== '')) {
            $sent[] = "'" . e((string) $item['rfc_message_id']) . "'";
        }
    }

    return $sent
        ? (array) db_items("SELECT * FROM ws_mail_items WHERE conversation_id = 0 AND direction = 'in' AND user_id > 0 AND in_reply_to IN (" . implode(',', $sent) . ")")
        : array();
}

/**
 * The messages that carry the conversation: its card, each mail's lines
 * (the deleted lines of a held draft too), the changes of the customer's
 * address, the suggestion made unasked and the line in the customer's own
 * channels. Never what the team wrote.
 *
 * @param array   $conversation
 * @param array[] $items ws_mail_items rows, the delivery failures too
 * @return array[] ws_messages rows, each once
 */
function _pg_privacy_mail_messages(array $conversation, array $items)
{
    $id = (int) $conversation['id'];
    $card_id = (int) $conversation['message_id'];
    $channel_id = (int) $conversation['channel_id'];
    $item_ids = array_map('intval', array_column($items, 'id'));
    $own = array_filter(array_merge(array($card_id), array_map('intval', array_column($items, 'message_id'))));
    $rows = array();
    $add = function ($found) use (&$rows) {
        foreach ((array) $found as $row) {
            $rows[(int) $row['id']] = $row;
        }
    };

    if ($own) {
        $add(db_items("SELECT * FROM ws_messages WHERE id IN (" . implode(',', $own) . ") AND sender_kind = 'mail'"));
    }

    $channels = array_filter(array_unique(array_merge(array($channel_id), array_map('intval', array_column($rows, 'channel_id')))));

    if ($item_ids && $channels) {
        $add(db_items("SELECT * FROM ws_messages WHERE channel_id IN (" . implode(',', $channels) . ") AND sender_kind = 'mail' AND sender_id IN (" . implode(',', $item_ids) . ")"));
    }

    if (($card_id > 0) && $channels) {
        $under = (array) db_items("SELECT * FROM ws_messages WHERE channel_id IN (" . implode(',', $channels) . ") AND parent_id = '" . $card_id . "' AND sender_kind IN ('app', 'system')");
        $answers = ($under && pg_schema_has('ws_ai_requests', 'reply_message_id'))
            ? (array) db_values("SELECT reply_message_id FROM ws_ai_requests WHERE reply_message_id IN (" . implode(',', array_map('intval', array_column($under, 'id'))) . ")")
            : array();
        $app_id = (function_exists('ws_ai_config') && ws_ai_schema_ready()) ? (int) (ws_ai_config()['app_id'] ?? 0) : 0;

        $add(array_filter($under, function ($row) use ($id, $app_id, $answers) {
            return ((string) $row['sender_kind'] === 'system')
                ? (strpos((string) $row['file_name'], 'T' . $id . ' ') === 0)
                : pg_privacy_mail_is_suggestion($row, $app_id, $answers);
        }));
    }

    $add(_pg_privacy_mail_customer_lines($conversation, $items));

    return $rows;
}

/**
 * The lines ws_mail_customer_lines() wrote into the customer's channels as
 * the conversation opened: within seconds of its first row.
 *
 * @param array   $conversation
 * @param array[] $items
 * @return array[] ws_messages rows
 */
function _pg_privacy_mail_customer_lines(array $conversation, array $items)
{
    // The archived channels too, which ws_customer_channels() leaves out.
    $contact_id = (int) $conversation['contact_id'];
    $user_id = (int) $conversation['user_id'];
    $contact_id = (($contact_id <= 0) && ($user_id > 0)) ? (int) ws_customer_contact_of('user_account', $user_id) : $contact_id;
    $where = array();

    if ($contact_id > 0) {
        $where[] = "contact_id = '" . $contact_id . "'";
    }

    if (($user_id > 0) && ws_customer_ready()) {
        $where[] = "(customer_type = 'user_account' AND customer_id = '" . $user_id . "')";
    }

    $channel_ids = $where ? array_map('intval', (array) db_values("SELECT id FROM ws_channels WHERE " . implode(' OR ', $where))) : array();

    if (!$channel_ids) {
        return array();
    }

    $first = array('from_name' => '', 'from_email' => '', 'body_text' => '');

    foreach ($items as $item) {
        if ((string) $item['direction'] === 'in') {
            $first = $item;
            break;
        }
    }

    $names = array($first['from_name'], $first['from_email'], $conversation['customer_name'], $conversation['customer_email'], $conversation['customer_phone'] ?? '');
    $subject = ((string) ($conversation['customer_phone'] ?? '') !== '') ? (string) $first['body_text'] : (string) $conversation['subject'];
    $from = (int) $conversation['created_at'];

    return array_filter(
        (array) db_items("SELECT * FROM ws_messages WHERE channel_id IN (" . implode(',', $channel_ids) . ") AND sender_kind = 'system' AND created_at BETWEEN '" . $from . "' AND '" . ($from + 300) . "'"),
        function ($row) use ($names, $subject) {
            return pg_privacy_mail_line_tells((string) $row['body'], $names, $subject);
        }
    );
}

/**
 * What hangs on a message that carried the conversation: its links, link
 * preview, blocks, readers' highlights, inbox lines, transcript, and the
 * copy of its text in a forward.
 *
 * @param array  $row  ws_messages row as it was
 * @param string $line the line the card now shows; a forward shows it too
 */
function _pg_privacy_mail_message_traces(array $row, $line)
{
    $id = (int) $row['id'];

    db("DELETE FROM ws_refs WHERE source_type = 'message' AND source_id = '" . $id . "'");

    if (function_exists('ws_forward_message_deleted')) {
        ws_forward_message_deleted($id);
    }

    if (pg_schema_has('ws_message_forwards', 'source_message_id')) {
        db("UPDATE ws_message_forwards SET body = '" . e($line) . "', file_name = '' WHERE source_message_id = '" . $id . "'");
    }

    if (function_exists('ws_link_preview_message_deleted')) {
        ws_link_preview_message_deleted($id);
    }

    if (function_exists('ws_blocks_index')) {
        ws_blocks_index('message', $id, '');
    }

    if (function_exists('ws_highlights_message_deleted')) {
        ws_highlights_message_deleted($id);
    }

    ws_inbox_delete("message_id = '" . $id . "'");

    // The recording's transcript goes unless another message carries it.
    if (((int) $row['file_id'] > 0) && pg_schema_has('ws_voice', 'file_id')) {
        $other = db_item("SELECT id, channel_id FROM ws_messages WHERE file_id = '" . (int) $row['file_id'] . "' AND id <> '" . $id . "' AND deleted_at = 0 ORDER BY (sender_kind = 'mail'), id LIMIT 1");

        if (is_array($other) && $other) {
            db("UPDATE ws_voice SET message_id = '" . (int) $other['id'] . "', channel_id = '" . (int) $other['channel_id'] . "' WHERE file_id = '" . (int) $row['file_id'] . "'");
        } else {
            db("DELETE FROM ws_voice WHERE file_id = '" . (int) $row['file_id'] . "'");
        }
    }
}

/**
 * The replies an assistant prepared for the conversation lose their words,
 * and a question asked under its card forgets what it had read.
 *
 * @param array $conversation
 */
function _pg_privacy_mail_ai_texts(array $conversation)
{
    $id = (int) $conversation['id'];
    $card_id = (int) $conversation['message_id'];

    if (pg_schema_has('ws_ai_changes', 'record_type')) {
        foreach ((array) db_items("SELECT id, fields, snapshot FROM ws_ai_changes WHERE record_type = 'mail_reply' AND fields LIKE '%\"conversation_id\"%'") as $change) {
            $fields = json_decode((string) $change['fields'], true);

            if (!is_array($fields) || ((int) (is_scalar($fields['conversation_id'] ?? null) ? $fields['conversation_id'] : 0) !== $id)) {
                continue;
            }

            db("UPDATE ws_ai_changes SET fields = '" . e(pg_privacy_mail_fields_emptied((string) $change['fields'])) . "', snapshot = NULL, reason = '',
                status = IF(status = 'pending', 'dismissed', status) WHERE id = '" . (int) $change['id'] . "'");
        }
    }

    if (($card_id > 0) && pg_schema_has('ws_ai_requests', 'ai_state')) {
        db("UPDATE ws_ai_requests SET ai_state = NULL WHERE channel_id = '" . (int) $conversation['channel_id'] . "'
            AND message_id IN (SELECT id FROM ws_messages WHERE channel_id = '" . (int) $conversation['channel_id'] . "' AND (id = '" . $card_id . "' OR parent_id = '" . $card_id . "'))");
    }
}

/**
 * The files the team kept beside the conversation: tagged in a task, a note
 * or another message, or moved out of the channels' folders into another.
 *
 * @param int[] $ids
 * @return int[]
 */
function _pg_privacy_mail_files_kept(array $ids)
{
    $in = implode(',', $ids);
    $kept = array_map('intval', (array) db_values("SELECT DISTINCT ref_id FROM ws_refs WHERE ref_type = 'file' AND ref_id IN (" . $in . ")"));

    if (pg_schema_has('ws_channels', 'folder_id')) {
        $kept = array_merge($kept, array_map('intval', (array) db_values("SELECT id FROM files WHERE id IN (" . $in . ") AND folder > 0
            AND folder NOT IN (SELECT c.folder_id FROM ws_channels c)")));
    }

    return $kept;
}

/**
 * Deletes the conversation's files that nothing else uses, asked once its
 * messages and mails no longer hold them.
 *
 * @param int[] $file_ids
 */
function _pg_privacy_mail_files_delete(array $file_ids)
{
    $file_ids = array_unique(array_filter(array_map('intval', $file_ids)));

    if (!$file_ids) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_bin.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_notes.php');

    $files = (array) db_items("SELECT id, name FROM files WHERE id IN (" . implode(',', $file_ids) . ")
        AND design = 0 AND activated_desktop_theme = 0 AND activated_mobile_theme = 0"
        // An accounting document's own file names its document in its row.
        . (pg_schema_has('files', 'erp_doc_type') ? " AND erp_doc_type = ''" : ''));
    $ids = array_map('intval', array_column($files, 'id'));
    $gone = pg_privacy_mail_files_going($files, $ids ? array_merge(pg_record_files_named($ids), _pg_privacy_mail_files_kept($ids)) : array(), '_pg_privacy_own_note_file_shown');

    if (!$gone) {
        return;
    }

    pg_cloudflare_note_files(array_column($gone, 'id'));
    pg_record_files_delete($gone);

    // The versions of a picture file are kept by the picture editor's file.
    pg_picture_load();

    foreach ($gone as $file) {
        pg_file_versions_delete_file($file['id']);
        pg_recycle_forget('file', $file['id']);
    }
}
