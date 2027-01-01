<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who hears that a customer wrote, by e-mail, WhatsApp or SMS.
 * One place decides it for all three ways: who is told, the bell row and the
 * wake of the device. The holder of the conversation hears it alone; while
 * nobody holds it, the people of its box do, with one line a conversation
 * (inbox kind mail_unheld) that a later message renews and that is read for
 * everybody once somebody takes or answers the conversation or it is closed.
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
 * Whether a stored message tells nobody while no one holds its conversation:
 * a rule of the box has dealt with it (closed it, or gave it to a person who
 * is told by that), it is a list's mail or an automatic one
 * (ws_mail_auto_reply_allowed()), a stop word alone, or a reaction, a
 * correction or a line of WhatsApp's own (pg_whatsapp_inbox_wakes()). What
 * is not stored never gets here: a bounce, a loop, a held mail, a blocked
 * sender's, a message delivered twice. Pure.
 *
 * The event workspace.mail.received stays silent for fewer: only for what is
 * not stored. It wakes nobody, and a flow may well start on a newsletter, a
 * mail a rule closed or a stop word; stopping it there would end flows that
 * run today.
 *
 * @param array $facts ruled (assign | close | ''), automatic, stop, no_text (bool)
 * @return bool
 */
function ws_mail_notice_silent($facts)
{
    return ((string) ($facts['ruled'] ?? '') !== '') || !empty($facts['automatic']) || !empty($facts['stop']) || !empty($facts['no_text']);
}

/**
 * The facts of a phone message for ws_mail_notice_silent().
 *
 * @param array $message ws_mail_phone_ingest()'s: text, kind, stop
 * @return array stop, no_text
 */
function ws_mail_notice_phone_facts($message)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_inbox.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_webhook.php');

    $kind = (string) ($message['kind'] ?? '');

    return array(
        // The provider took it as an unsubscribe, or the words say so: typed,
        // or on a button or list item the customer tapped.
        'stop'    => !empty($message['stop'])
            || (in_array($kind, array('text', 'button', 'interactive'), true) && pg_sms_is_stop_word((string) ($message['text'] ?? ''))),
        'no_text' => !pg_whatsapp_inbox_wakes($kind),
    );
}

/**
 * The people of a box, for a conversation nobody holds: the members of its
 * channel, or of the mailbox's own room, who may answer there and chose to
 * hear of every message. "Only when I am mentioned" and "Never" are not told,
 * and a member of the team who only could join the channel is no member.
 *
 * @param array $channel
 * @return int[]
 */
function ws_mail_notice_people($channel)
{
    $ids = array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $channel['id'] . "' AND notify = 'all' ORDER BY user_id"));

    return array_values(array_filter(array_intersect($ids, array_map('intval', ws_team_ids())), function ($user_id) use ($channel) {
        return ws_mail_later_may_answer(ws_rights_for_id($user_id), $channel);
    }));
}

/**
 * Tells whoever is to hear that a customer wrote. Asked of the conversation
 * as it stands now, after a rule gave or closed it and after one held by a
 * person who is gone went back to nobody (ws_gone_mail_take_back()).
 *
 * The holder hears of every message on an ongoing conversation, also while
 * they are on leave or in their quiet hours: nobody else is woken then. A
 * holder who can no longer open its channel hears nothing by it, so it
 * counts as held by nobody.
 *
 * The devices of the box's people are queued and not woken here: the general
 * job sends one push a person for all that waits, so a mailbox read with
 * hundreds of mails does not send one for each.
 *
 * @param int   $conversation_id
 * @param array $channel
 * @param int   $message_id the new message
 * @param bool  $opened     this message opened the conversation
 * @param array $facts      ws_mail_notice_silent()
 * @return int[] the people told
 */
function ws_mail_notice_tell($conversation_id, $channel, $message_id, $opened, $facts)
{
    $conversation = db_item("SELECT id, message_id, assignee_id, status FROM ws_mail_conversations WHERE id = '" . (int) $conversation_id . "'");

    if (!is_array($conversation) || !is_array($channel)) {
        return array();
    }

    $holder = (int) $conversation['assignee_id'];

    if (($holder > 0) && ws_can_read_channel(ws_rights_for_id($holder), $channel)) {
        // One a rule just gave them is told as given (mail_rules.php). An
        // automatic answer, a list's mail or one from an address nobody reads
        // is not the customer writing: it stands in the conversation unread.
        if ($opened || !empty($facts['automatic'])) {
            return array();
        }

        ws_notify($holder, 'mail_customer', array('channel_id' => (int) $channel['id'], 'message_id' => (int) $message_id, 'actor_id' => 0));

        return array($holder);
    }

    if (((string) $conversation['status'] === 'closed') || ws_mail_notice_silent($facts)) {
        return array();
    }

    $people = ws_mail_notice_people($channel);

    foreach ($people as $user_id) {
        ws_notify($user_id, 'mail_unheld', array(
            'channel_id' => (int) $channel['id'],
            'message_id' => (int) $conversation['message_id'],
            'actor_id'   => 0,
            'batch'      => true,
        ));
    }

    return $people;
}

/**
 * Somebody took the conversation or it was closed: its line is read for
 * everybody it went to, and a banner still queued is not sent. Given on or
 * closed, it is no longer in the hands of whoever held it either: "given to
 * you" and "the customer wrote again" are read for everybody but the holder
 * it has now.
 *
 * @param array $conversation ws_mail_conversations row
 * @param array $fields       what changed: assignee_id, status
 * @return int[] whose line was read
 */
function ws_mail_notice_settle($conversation, $fields)
{
    $closed = (string) ($fields['status'] ?? '') === 'closed';

    if ($closed || array_key_exists('assignee_id', $fields)) {
        ws_mail_notice_let_go((int) $conversation['id'], (int) $conversation['message_id'], $closed ? 0 : (int) $fields['assignee_id']);
    }

    if (((int) ($fields['assignee_id'] ?? 0) <= 0) && ((string) ($fields['status'] ?? '') !== 'closed')) {
        return array();
    }

    return ws_inbox_settled(array('mail_unheld'), 'message_id', (int) $conversation['message_id'], ws_team_ids());
}

/**
 * Reads the holder's lines of a conversation for everybody but one person.
 *
 * @param int $conversation_id
 * @param int $card_id         the conversation's message
 * @param int $holder          who keeps theirs, 0 for nobody
 */
function ws_mail_notice_let_go($conversation_id, $card_id, $holder)
{
    $people = array_diff(array_map('intval', ws_team_ids()), array((int) $holder));
    ws_inbox_settled(array('mail_assigned'), 'message_id', $card_id, $people);

    if (empty($people)) {
        return;
    }

    // Each of these names the customer's own message.
    foreach ((array) db_values("SELECT DISTINCT i.message_id FROM ws_inbox i
        INNER JOIN ws_mail_items m ON m.message_id = i.message_id AND m.conversation_id = '" . (int) $conversation_id . "'
        WHERE i.user_id IN (" . implode(',', $people) . ") AND i.read_at = 0 AND i.kind = 'mail_customer'") as $message_id) {
        ws_inbox_settled(array('mail_customer'), 'message_id', (int) $message_id, $people);
    }
}

/**
 * A person answered the customer without taking the conversation: its line
 * is read for everybody, as when it is taken. Called where an answer is
 * written (mail_reply.php, mail_send.php, mail_phone.php) or found in the
 * mailbox's Sent folder; an automatic answer goes another way and is none.
 *
 * @param array $conversation ws_mail_conversations row
 * @return int[] whose line was read
 */
function ws_mail_notice_answered($conversation)
{
    return ws_inbox_settled(array('mail_unheld'), 'message_id', (int) $conversation['message_id'], ws_team_ids());
}

/**
 * The person opened the conversation on the Incoming e-mail screen or in an
 * app, or marked all e-mails read: its lines are read, as opening its channel
 * reads them. Nobody else's line changes. mail_customer, the holder's, is one
 * a message and about the new mail; the others are about the card: nobody
 * holds it, it was given to the person, a reminder came due.
 *
 * @param int       $user_id
 * @param int|int[] $conversation_id 0 for every conversation, or a list of
 *                                   some; an empty list is none
 */
function ws_mail_notice_read($user_id, $conversation_id)
{
    $conversation_ids = array_filter(array_map('intval', (array) $conversation_id));

    if (is_array($conversation_id) && !$conversation_ids) {
        return;
    }

    $card_kinds = "'mail_unheld', 'mail_assigned', 'mail_remind', 'mail_no_answer'";
    $where = "user_id = '" . (int) $user_id . "' AND read_at = 0 AND kind IN ('mail_customer', " . $card_kinds . ")";

    // The person's unread lines are few, and most often there is none.
    if ((int) db_value("SELECT COUNT(*) FROM ws_inbox WHERE " . $where) === 0) {
        return;
    }

    if ($conversation_ids) {
        $list = implode(',', $conversation_ids);
        $cards = array_map('intval', (array) db_values("SELECT message_id FROM ws_mail_conversations WHERE id IN (" . $list . ")"));
        $where .= " AND ((kind = 'mail_customer' AND message_id IN (SELECT message_id FROM ws_mail_items WHERE conversation_id IN (" . $list . ")))
            OR (kind IN (" . $card_kinds . ") AND message_id IN (" . implode(',', $cards ?: array(0)) . ")))";
    }

    db("UPDATE ws_inbox SET read_at = '" . time() . "' WHERE " . $where);

    if (mysqli_affected_rows(db::$con) > 0) {
        ws_bell_sync_read((int) $user_id);
    }
}

/**
 * What the customer wrote last, for a line about a WhatsApp or SMS
 * conversation, which has no subject.
 *
 * @param int $conversation_id
 * @return string
 */
function ws_mail_notice_phone_body($conversation_id)
{
    $message_id = ws_row_ahead('mail_phone_last', $conversation_id);
    $message_id = (int) (($message_id !== false) ? $message_id : db_value("SELECT message_id FROM ws_mail_items
        WHERE conversation_id = '" . (int) $conversation_id . "' AND direction = 'in' ORDER BY id DESC LIMIT 1"));
    $message = ($message_id > 0) ? ws_message($message_id) : null;

    return (is_array($message) && ((int) $message['deleted_at'] === 0)) ? ws_inbox_guest_body((string) $message['body'], 1) : '';
}
