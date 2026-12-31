<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person's conversations in every mailbox the Workspace reads: e-mail,
 * SMS and WhatsApp. Those of a support box are the pack's support requests,
 * the others its conversations. One in a mailbox the person making the
 * export cannot open in the Workspace is listed without subject and text,
 * and so is a message of such a mailbox another section repeats.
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
 * The person's conversations, tied to them by account, contact, address or
 * their own number, each with its number, the box's name and its mails in
 * and out (drafts left out) under mails.
 *
 * @param int[]      $user_ids
 * @param int[]      $contact_ids
 * @param string[]   $emails
 * @param string[]   $phones       the person's own mobile numbers
 * @param int        $limit        rows a section holds
 * @param int        $operator_id  who makes the export; 0 opens no mailbox
 * @param array|null $meant        who is meant when the address is shared
 * @param array|null $number_meant the same for a shared number
 * @param array      $old          rows of pg_privacy_old_records()
 * @return array  support_requests, conversations: rows, truncated each
 */
function pg_privacy_export_conversations(array $user_ids, array $contact_ids, array $emails, array $phones, $limit, $operator_id, $meant = null, $number_meant = null, array $old = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_status.php');

    $none = array('rows' => array(), 'truncated' => false);
    $out = array('support_requests' => $none, 'conversations' => $none);
    $boxes = array('support_requests' => array(), 'conversations' => array());

    foreach ((array) db_items("SELECT id, name, settings FROM ws_mail_boxes") as $box) {
        $boxes[ws_mail_box_is_support($box) ? 'support_requests' : 'conversations'][(int) $box['id']] = (string) $box['name'];
    }

    $has_phone = pg_schema_has('ws_mail_conversations', 'customer_phone');
    $where = _pg_privacy_export_any(array(
        pg_privacy_address_where('ws_mail_conversations', 'customer_email', $emails, $meant),
        $has_phone ? pg_privacy_address_where('ws_mail_conversations', 'customer_phone', $phones, $number_meant) : '',
        _pg_privacy_export_in('user_id', $user_ids),
        pg_privacy_contact_rows_where('ws_mail_conversations', $contact_ids, $old),
    ));

    if ($where === '') {
        return $out;
    }

    foreach ($boxes as $section => $names) {
        if (!$names) {
            continue;
        }

        $read = _pg_privacy_export_select("SELECT id, box_id, channel_id, subject, status, customer_email, " . ($has_phone ? 'customer_phone, ' : '') . "customer_name, contact_id, user_id,
            first_in_at, first_reply_at, last_in_at, last_out_at, closed_at FROM ws_mail_conversations
            WHERE " . _pg_privacy_export_in('box_id', array_keys($names)) . " AND " . $where . " ORDER BY id", array(1));

        $open = pg_privacy_export_open_channels(_pg_privacy_export_column($read['rows'], 'channel_id'), $operator_id);
        $mails = _pg_privacy_export_conversation_mails(_pg_privacy_export_column(array_filter($read['rows'], function ($row) use ($open) {
            return isset($open[(int) $row['channel_id']]);
        }), 'id'), $limit);

        foreach ($read['rows'] as $index => $row) {
            $readable = isset($open[(int) $row['channel_id']]);
            unset($row['channel_id']);
            $box = $names[(int) $row['box_id']] ?? '';
            $read['rows'][$index] = $readable
                ? pg_privacy_export_request_row($row, $box, $mails[(int) $row['id']] ?? array())
                : pg_privacy_export_closed_row($row, $box);
        }

        $out[$section] = $read;
    }

    return $out;
}

/**
 * Of some channels, those a person may read in the Workspace: a
 * conversation opens to whoever reads its channel. Every section that holds
 * a mailbox's messages asks here.
 *
 * @param int[] $channel_ids
 * @param int   $operator_id
 * @return array<int,bool>  channel id => true
 */
function pg_privacy_export_open_channels(array $channel_ids, $operator_id)
{
    if (!$channel_ids || ((int) $operator_id <= 0)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    $operator = pg_user_ws_load() ? pg_load_user_row((int) $operator_id) : null;

    if (!is_array($operator)) {
        return array();
    }

    $rights = ws_rights($operator);
    $open = array();

    foreach ($channel_ids as $id) {
        if (ws_can_read_channel($rights, ws_channel($id))) {
            $open[$id] = true;
        }
    }

    return $open;
}

/**
 * The rows of the sections beside the conversations that repeat a mailbox's
 * messages (WhatsApp messages received, answers sent by SMS, mails sent from
 * the Workspace), without name, subject and text where the person making the
 * export cannot open the mailbox.
 *
 * A message is its conversation's; one no conversation holds is open when
 * every mailbox of its kind is, and one of a kind without a mailbox is given.
 *
 * @param array $sections    whatsapp_received (with wamid), sms, mail
 * @param int   $operator_id
 * @return array the sections, wamid taken out
 */
function pg_privacy_export_mailbox_sections(array $sections, $operator_id)
{
    $phone = pg_schema_has('ws_mail_conversations', 'customer_phone');
    $boxes = pg_schema_has('ws_mail_boxes', 'transport') ? (array) db_items("SELECT id, transport, channel_id FROM ws_mail_boxes") : array();
    $conversation = "SELECT %s AS found, c.channel_id FROM ws_mail_items i INNER JOIN ws_mail_conversations c ON c.id = i.conversation_id WHERE i.box_id IN (%s) AND %s";

    foreach (array(
        'whatsapp_received' => 'i.rfc_message_hash',
        'sms'               => 'i.id',
        'mail'              => 'i.outbox_id',
    ) as $section => $column) {
        $keys = array();

        foreach ($sections[$section]['rows'] ?? array() as $index => $row) {
            $key = pg_privacy_export_mailbox_key($section, $row);
            unset($sections[$section]['rows'][$index]['wamid']);

            if ($key !== null) {
                $keys[$index] = $key;
            }
        }

        $mine = array_filter($boxes, function ($box) use ($section) {
            return (in_array($box['transport'], array('whatsapp', 'sms'), true) ? $box['transport'] : 'mail') === strtok($section, '_');
        });

        if (!$keys || !$mine || (($section !== 'mail') && !$phone)) {
            continue;
        }

        $box_channels = array_values(array_filter(_pg_privacy_export_ids(array_column($mine, 'channel_id'))));
        $channel_of = array();

        foreach (array_chunk(array_unique($keys), 1000) as $chunk) {
            $values = "'" . implode("','", $chunk) . "'";

            foreach ((array) db_items(sprintf($conversation, $column, implode(',', _pg_privacy_export_ids(array_column($mine, 'id'))), $column . " IN (" . $values . ")")) as $found) {
                $channel_of[(string) $found['found']] = (int) $found['channel_id'];
            }
        }

        $open = pg_privacy_export_open_channels(array_unique(array_merge($box_channels, array_values($channel_of))), $operator_id);

        foreach ($keys as $index => $key) {
            $needs = isset($channel_of[$key]) ? array($channel_of[$key]) : $box_channels;

            if (array_diff($needs, array_keys($open))) {
                $sections[$section]['rows'][$index] = pg_privacy_export_closed_message($sections[$section]['rows'][$index]);
            }
        }
    }

    return $sections;
}

/**
 * What finds a row's message in its mailbox: the message's hash, the item an
 * answer's reference names or the queue row's id; null for a row no mailbox
 * holds. Pure.
 *
 * @param string $section whatsapp_received, sms or mail
 * @param array  $row
 * @return string|null
 */
function pg_privacy_export_mailbox_key($section, array $row)
{
    if ($section === 'whatsapp_received') {
        return hash('sha256', 'whatsapp:' . (string) ($row['wamid'] ?? ''));
    }

    if ($section === 'sms') {
        return ((string) ($row['kind'] ?? '') === 'reply') ? (preg_match('/^wsr:([0-9]{1,10}):/', (string) ($row['reference'] ?? ''), $match) ? $match[1] : '0') : null;
    }

    return ((string) ($row['mail_type'] ?? '') === 'workspace') ? (string) (int) ($row['id'] ?? 0) : null;
}

/**
 * A message of a mailbox the person making the export cannot open: its
 * number, the person's number or address and the times, marked without_text.
 * No column that is not named here is given. Pure.
 *
 * @param array $row
 * @return array
 */
function pg_privacy_export_closed_message(array $row)
{
    return array_intersect_key($row, array_flip(array('id', 'received_at', 'from_number', 'created_at', 'sent_at', 'status', 'kind', 'mail_type', 'recipient')))
        + array('without_text' => true);
}

/**
 * The mails of some conversations, in and out, each with its files.
 *
 * @param int[] $ids   conversation ids
 * @param int   $limit rows a section holds; the mails at 20 times it
 * @return array<int,array[]>  conversation id => its mails
 */
function _pg_privacy_export_conversation_mails(array $ids, $limit)
{
    if (!$ids || !pg_schema_has('ws_mail_items', 'conversation_id')) {
        return array();
    }

    $mails = array();
    $drafts = pg_schema_has('ws_mail_items', 'send_state') ? " AND send_state <> 'draft'" : '';

    $items = (array) db_items("SELECT id, conversation_id, direction, from_email, from_name, to_list, cc_list, subject, body_text, sent_at, created_at
        FROM ws_mail_items WHERE " . _pg_privacy_export_in('conversation_id', $ids) . $drafts . " ORDER BY conversation_id, id LIMIT " . ((int) $limit * 20));
    $files = array();

    // A mail's attachments are messages of the conversation's card, one a
    // file, written as sent by the mail.
    foreach (array_chunk(_pg_privacy_export_column($items, 'id'), 1000) as $chunk) {
        $files = array_merge($files, (array) db_items("SELECT sender_id, file_id, file_name FROM ws_messages
            WHERE sender_kind = 'mail' AND file_id > 0 AND deleted_at = 0 AND " . _pg_privacy_export_in('sender_id', $chunk) . " ORDER BY id"));
    }

    foreach (pg_privacy_export_mail_files($items, $files) as $mail) {
        $mails[(int) $mail['conversation_id']][] = pg_privacy_export_clean($mail);
    }

    return $mails;
}

/**
 * The mails of a conversation with the files sent in each, under the name
 * the sender gave them. Pure.
 *
 * @param array[] $mails ws_mail_items rows
 * @param array[] $files sender_id (the mail), file_id, file_name
 * @return array[] the mails, each with files
 */
function pg_privacy_export_mail_files(array $mails, array $files)
{
    $of_mail = array();

    foreach ($files as $file) {
        $of_mail[(int) $file['sender_id']][] = array('file_id' => (int) $file['file_id'], 'file_name' => (string) $file['file_name']);
    }

    foreach ($mails as $index => $mail) {
        $mails[$index]['files'] = $of_mail[(int) $mail['id']] ?? array();
    }

    return $mails;
}

/**
 * A conversation as the pack gives it: its number as the customer sees it
 * in a subject ([#T<id>]), the box's name, the conversation's columns and
 * its mails. Pure.
 *
 * @param array  $row   ws_mail_conversations row
 * @param string $box   the box's name
 * @param array  $mails ws_mail_items rows of the conversation
 * @return array
 */
function pg_privacy_export_request_row(array $row, $box, array $mails)
{
    return array('number' => '#T' . (int) ($row['id'] ?? 0), 'box' => (string) $box) + $row + array('mails' => array_values($mails));
}

/**
 * A conversation of a mailbox the person making the export cannot open: its
 * number, the box's name, the person's address and the times, marked
 * without_text. No column that is not named here is given. Pure.
 *
 * @param array  $row ws_mail_conversations row
 * @param string $box the box's name
 * @return array
 */
function pg_privacy_export_closed_row(array $row, $box)
{
    return array('number' => '#T' . (int) ($row['id'] ?? 0), 'box' => (string) $box)
        + array_intersect_key($row, array_flip(array('id', 'box_id', 'customer_email', 'customer_phone', 'first_in_at', 'first_reply_at', 'last_in_at', 'last_out_at', 'closed_at')))
        + array('without_text' => true);
}

/**
 * The sentence of a pack that lists a conversation or a message without its
 * text; '' when it lists none.
 *
 * @param array $sections the document's sections
 * @return string
 */
function pg_privacy_export_conversations_line(array $sections)
{
    foreach (array('support_requests', 'conversations', 'whatsapp_received', 'sms', 'mail') as $key) {
        foreach ($sections[$key]['rows'] ?? array() as $row) {
            if (!empty($row['without_text'])) {
                return lang('Some conversations and messages are in a mailbox that the person who prepared this file cannot open in the Workspace. They are listed with their dates and the number or address, without name, subject, text and files.');
            }
        }
    }

    return '';
}
