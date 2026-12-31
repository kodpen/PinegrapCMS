<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a customer's WhatsApp message as a conversation in a channel,
 * as an e-mail is. The WhatsApp account is a ws_mail_boxes row of its own
 * (transport whatsapp) whose channel the Communication › WhatsApp card
 * names; a received message (includes/fn/whatsapp_webhook.php) joins the
 * newest conversation of its number in that box that is not closed, or
 * opens a new one. The conversation, its card, status, holder, notices and
 * a known customer's line are the mail tables' and screens' own: only what
 * is mail alone (subject, addresses, answering and forwarding by e-mail)
 * stays out.
 *
 * Answering by WhatsApp is not here: a phone conversation is offered no
 * "Reply by e-mail" and no "Forward as e-mail".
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
 * Whether the 2026.11.0 upgrade has made the mail tables ready for phone
 * conversations (11.0.199: the transports and customer_phone).
 *
 * @return bool
 */
function ws_mail_phone_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_mail_ready() && pg_schema_has('ws_mail_conversations', 'customer_phone');
    }

    return $ready;
}

/**
 * The transports whose conversations are by phone number.
 *
 * @return string[]
 */
function ws_mail_phone_transports()
{
    return array('whatsapp', 'sms');
}

/**
 * Whether a mail item belongs to a phone conversation (ws_mail_items_map()
 * gives each item its box's transport). Pure.
 *
 * @param array|null $item
 * @return bool
 */
function ws_mail_item_is_phone($item)
{
    return is_array($item) && in_array((string) ($item['transport'] ?? ''), ws_mail_phone_transports(), true);
}

/**
 * Whether a box is a phone account's (kept by its card in Site Settings ›
 * Communication), not a mailbox the Workspace's mailbox settings edit. Pure.
 *
 * @param array|null $box ws_mail_boxes row
 * @return bool
 */
function ws_mail_box_is_phone($box)
{
    return is_array($box) && in_array((string) ($box['transport'] ?? ''), ws_mail_phone_transports(), true);
}

/**
 * The box of a transport: the one row the account's card keeps.
 *
 * @param string $transport whatsapp | sms
 * @return array|null
 */
function ws_mail_phone_box($transport)
{
    if (!ws_mail_phone_ready() || !in_array($transport, ws_mail_phone_transports(), true)) {
        return null;
    }

    $box = db_item("SELECT * FROM ws_mail_boxes WHERE transport = '" . e($transport) . "' ORDER BY id LIMIT 1");

    return is_array($box) ? $box : null;
}

/**
 * The WhatsApp box's columns from the account and the chosen channel. Pure.
 *
 * @param array $app        pg_whatsapp_app()
 * @param int   $channel_id 0 for none: the box is kept, switched off
 * @return array name, address, settings (JSON), channel_id, enabled
 */
function ws_mail_phone_box_values($app, $channel_id)
{
    $number = trim((string) ($app['display_phone_number'] ?? ''));

    return array(
        'name'       => mb_substr(($number !== '') ? 'WhatsApp ' . $number : 'WhatsApp', 0, 100),
        'address'    => mb_substr($number, 0, 255),
        'settings'   => json_encode(array('app' => 'whatsapp', 'phone_number_id' => (string) ($app['phone_number_id'] ?? ''))),
        'channel_id' => max(0, (int) $channel_id),
        'enabled'    => ((int) $channel_id > 0) ? 1 : 0,
    );
}

/**
 * The SMS box's columns from the provider, its receiving number and the
 * chosen channel. Pure.
 *
 * @param string $provider   pg_sms_providers() key
 * @param string $number     the number customers write to, as shown
 * @param int    $channel_id 0 for none: the box is kept, switched off
 * @return array name, address, settings (JSON), channel_id, enabled
 */
function ws_mail_phone_sms_box_values($provider, $number, $channel_id)
{
    $number = trim((string) $number);

    return array(
        'name'       => mb_substr(($number !== '') ? 'SMS ' . $number : 'SMS', 0, 100),
        'address'    => mb_substr($number, 0, 255),
        'settings'   => json_encode(array('app' => 'sms', 'provider' => (string) $provider)),
        'channel_id' => max(0, (int) $channel_id),
        'enabled'    => ((int) $channel_id > 0) ? 1 : 0,
    );
}

/**
 * The channels the WhatsApp card offers: the open and private channels the
 * person may read, as a mailbox's form offers them.
 *
 * @param array $viewer ws_viewer()
 * @return array id => ws_channels row
 */
function ws_mail_phone_channels($viewer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');

    return ws_mail_box_channels($viewer);
}

/**
 * What a post of the card's Channel field asks: the channel kept, a channel
 * the person may choose, or none. A channel already kept stays choosable by
 * someone who does not see it, so saving the card leaves it as it is. Pure.
 *
 * @param mixed $posted   the field's value
 * @param array $channels ws_mail_phone_channels()
 * @param int   $kept     the box's channel now, 0 for none
 * @return array ok, channel_id
 */
function ws_mail_phone_channel_decide($posted, $channels, $kept)
{
    $id = (is_scalar($posted) && ctype_digit((string) $posted)) ? (int) $posted : -1;

    if (($id === 0) || ($id === (int) $kept) || isset($channels[$id])) {
        return array('ok' => true, 'channel_id' => max(0, $id));
    }

    return array('ok' => false, 'channel_id' => (int) $kept);
}

/**
 * Is the box's kept channel drawn on the card as archived: an archived
 * open or private channel the person reads. A channel hidden from the
 * person keeps "A channel you do not see". Pure.
 *
 * @param array|null $channel ws_channel() of the kept channel
 * @param bool       $reads   ws_can_read_channel() for the person
 * @return bool
 */
function ws_mail_phone_archived_shown($channel, $reads)
{
    return is_array($channel) && $reads && ((int) ($channel['archived_at'] ?? 0) > 0)
        && in_array((string) ($channel['kind'] ?? ''), array('public', 'private'), true);
}

/**
 * The card's Channel field: where customers' WhatsApp messages open their
 * conversations. A kept channel that was archived is named and the field
 * marked, since ws_mail_phone_ingest() refuses every message while it stays.
 *
 * @param array      $channels ws_mail_phone_channels()
 * @param int        $kept     the box's channel now, 0 for none
 * @param string     $transport whatsapp or sms
 * @param array|null $archived the kept channel's row when
 *                             ws_mail_phone_archived_shown(), null otherwise
 * @return string HTML
 */
function ws_mail_phone_channel_html($channels, $kept, $transport = 'whatsapp', $archived = null)
{
    $name = ($transport === 'sms') ? 'sms_channel' : 'whatsapp_channel';
    $help = ($transport === 'sms')
        ? lang('A customer\'s SMS opens a conversation in this channel, or joins the open one of their number, as an e-mail does in a mailbox\'s channel.')
        : lang('A customer\'s WhatsApp message opens a conversation in this channel, or joins the open one of their number, as an e-mail does in a mailbox\'s channel.');

    $options = '<option value="0">' . h(lang('No channel: a notice and the contact\'s history only')) . '</option>';

    $archived = (is_array($archived) && ((int) $kept > 0) && ((int) ($archived['id'] ?? 0) === (int) $kept)
        && !isset($channels[(int) $kept])) ? $archived : null;

    if ($archived) {
        $options .= '<option value="' . (int) $kept . '" selected># ' . h((string) $archived['name']) . ' (' . h(lang('archived')) . ')</option>';
    } elseif (((int) $kept > 0) && !isset($channels[(int) $kept])) {
        $options .= '<option value="' . (int) $kept . '" selected>' . h(lang('A channel you do not see')) . '</option>';
    }

    foreach ($channels as $channel) {
        $options .= '<option value="' . (int) $channel['id'] . '"' . (((int) $channel['id'] === (int) $kept) ? ' selected' : '') . '># '
            . h((string) $channel['name']) . '</option>';
    }

    return '
                                                        <div class="pg-f-md">
                                                            <label for="' . $name . '" class="form-label">' . lang('Channel') . '</label>
                                                            <select name="' . $name . '" id="' . $name . '" class="form-control' . ($archived ? ' is-invalid' : '') . '"'
                                                                . ' aria-describedby="' . ($archived ? $name . '-error ' : '') . $name . '-help">' . $options . '</select>'
                                                            . ($archived ? '
                                                            <div class="invalid-feedback" id="' . $name . '-error">' . h(lang('This channel is archived: messages are not brought into the Workspace until another channel is chosen.')) . '</div>' : '') . '
                                                            <div class="form-text" id="' . $name . '-help">' . $help . '</div>
                                                        </div>';
}

/**
 * Writes the WhatsApp box: added the first time a channel is chosen, its
 * name, number and channel kept in step with the card after that; no
 * channel switches it off and keeps its conversations.
 *
 * @param array $app        pg_whatsapp_app()
 * @param int   $channel_id
 * @param int   $user_id
 * @return bool
 */
function ws_mail_phone_box_save($app, $channel_id, $user_id)
{
    return ws_mail_phone_box_write('whatsapp', ws_mail_phone_box_values($app, $channel_id), $user_id);
}

/**
 * Writes the box of a transport from its columns: added the first time a
 * channel is chosen, kept in step after that.
 *
 * @param string $transport whatsapp or sms
 * @param array  $values    ws_mail_phone_box_values() or _sms_box_values()
 * @param int    $user_id
 * @return bool
 */
function ws_mail_phone_box_write($transport, $values, $user_id)
{
    if (!ws_mail_phone_ready() || !in_array($transport, ws_mail_phone_transports(), true)) {
        return false;
    }

    $box = ws_mail_phone_box($transport);
    $now = time();

    if (!$box) {
        if ($values['channel_id'] <= 0) {
            return true;
        }

        return (bool) db_q("INSERT INTO ws_mail_boxes (name, address, transport, settings, channel_id, enabled, created_by, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)", array(
                $values['name'], $values['address'], $transport, $values['settings'], $values['channel_id'], $values['enabled'], (int) $user_id, $now, $now,
            ));
    }

    return (bool) db_q("UPDATE ws_mail_boxes SET name = ?, address = ?, settings = ?, channel_id = ?, enabled = ?, updated_at = ? WHERE id = ?", array(
        $values['name'], $values['address'], $values['settings'], $values['channel_id'], $values['enabled'], $now, (int) $box['id'],
    ));
}

/**
 * What stands for a message without text in its card: its kind. Pure.
 *
 * @param string $kind the WhatsApp message type
 * @return string
 */
function ws_mail_phone_kind_text($kind)
{
    $kinds = array(
        'image'    => lang('A picture'),
        'video'    => lang('A video'),
        'audio'    => lang('A voice message'),
        'document' => lang('A document'),
        'sticker'  => lang('A sticker'),
        'location' => lang('A location'),
        'contacts' => lang('A contact card'),
        'reaction' => lang('A reaction'),
    );

    return isset($kinds[$kind]) ? '[' . $kinds[$kind] . ']' : '[' . lang('A message WhatsApp did not pass on') . ']';
}

/**
 * When a received phone message was sent: the provider's time, else now; a
 * time ahead of the clock counts as now. WhatsApp's 24 hours and the SMS
 * answer's 7 days run from it. Pure.
 *
 * @param int $at  the provider's time, 0 when it gave none
 * @param int $now
 * @return int
 */
function ws_mail_phone_received_at($at, $now)
{
    return (((int) $at > 0) && ((int) $at <= (int) $now)) ? (int) $at : (int) $now;
}

/**
 * Where a received phone message goes, and an e-mail (ws_mail_ingest(), the
 * conversation it answers): the open conversation of its number
 * in that conversation's own channel, while the channel is there and not
 * archived; else a new conversation in the box's channel. A conversation
 * left in an archived channel (the card pointed the box elsewhere, then the
 * old channel was archived) would otherwise turn away every message of its
 * number. Pure.
 *
 * @param array|null $conversation         the newest conversation not closed
 * @param array|null $conversation_channel its channel
 * @param array|null $box_channel          the box's channel now
 * @return array conversation (null: open a new one), channel (null: refused)
 */
function ws_mail_phone_ingest_place($conversation, $conversation_channel, $box_channel)
{
    $live = function ($channel) {
        return (is_array($channel) && ((int) ($channel['archived_at'] ?? 0) === 0)) ? $channel : null;
    };

    if (is_array($conversation) && $live($conversation_channel)) {
        return array('conversation' => $conversation, 'channel' => $conversation_channel);
    }

    return array('conversation' => null, 'channel' => $live($box_channel));
}

/**
 * Whether the contact of a phone conversation no longer has its number: whoever
 * writes from it now is somebody else, and so is whoever reads an answer. A
 * conversation without a contact names nobody who could have lost it.
 *
 * @param array|null $conversation ws_mail_conversations row
 * @return bool
 */
function ws_mail_phone_number_left($conversation)
{
    if (!is_array($conversation) || ((int) $conversation['contact_id'] <= 0)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_phone_held.php');

    return !pg_contact_phone_held((int) $conversation['contact_id'], (int) $conversation['created_at'], (string) $conversation['customer_phone']);
}

/**
 * The contact of a conversation opened because the earlier one's contact no
 * longer has the number: the only one that has it as its mobile number, 0 for
 * none or several, as nothing says which of them wrote.
 *
 * @param string $digits E.164 digits
 * @return int
 */
function ws_mail_phone_new_contact($digits)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_inbox.php');
    $contacts = pg_sms_number_contacts((string) $digits);

    return (count($contacts) === 1) ? (int) $contacts[0] : 0;
}

/**
 * Two messages of one number that arrive at the same moment are taken one
 * after the other, so the second joins the conversation the first opened.
 * GET_LOCK names belong to the whole database server, hence the database. A
 * message that waited ten seconds goes on without the lock.
 *
 * @param int    $box_id
 * @param string $digits E.164 digits
 * @param bool   $take   false gives it back
 */
function ws_mail_phone_turn($box_id, $digits, $take = true)
{
    $name = "CONCAT('pg_ws_phone_', MD5(CONCAT(DATABASE(), ':', '" . (int) $box_id . ':' . e((string) $digits) . "')))";

    db_value($take ? "SELECT GET_LOCK(" . $name . ", 10)" : "SELECT RELEASE_LOCK(" . $name . ")");
}

/**
 * Brings a received WhatsApp message into the box's channel: it joins the
 * newest conversation of the number that is not closed, or opens one, also
 * when that conversation's contact no longer has the number
 * (ws_mail_phone_number_left()). The
 * whatsapp_inbox row stays as it is (the contact's history); this adds the
 * conversation, whose people are told by it (mail_notice.php).
 *
 * status answers what happened: stored, duplicate (the wamid is in the box
 * already), held (WS_MAIL_SENDER_HOURLY from one number this hour), refused
 * (reason: no_box, no_number, no_channel, not_saved).
 *
 * @param array $box     ws_mail_phone_box(): whatsapp or sms
 * @param array $message wamid, from (E.164 digits), name, text, kind,
 *                       contact_id, at; stop: the provider took it as an
 *                       unsubscribe
 * @param int   $now
 * @return array status, reason, item_id, conversation_id, message_id
 */
function ws_mail_phone_ingest($box, $message, $now)
{
    $result = array('status' => 'refused', 'reason' => '', 'item_id' => 0, 'conversation_id' => 0, 'message_id' => 0);

    if (!is_array($box) || empty($box['enabled']) || ((int) $box['channel_id'] <= 0)) {
        return array_merge($result, array('reason' => 'no_box'));
    }

    $box_id = (int) $box['id'];
    $digits = (string) $message['from'];

    // A user known only by a WhatsApp username has no number to thread by.
    if (!preg_match('/^[1-9]\d{6,14}$/D', $digits)) {
        return array_merge($result, array('reason' => 'no_number'));
    }

    $number = '+' . $digits;
    // The provider's message id, prefixed by the transport so a WhatsApp and
    // an SMS id never meet.
    $transport = ((string) ($box['transport'] ?? '') === 'sms') ? 'sms' : 'whatsapp';
    $hash = hash('sha256', $transport . ':' . (string) $message['wamid']);

    if ((int) db_value("SELECT id FROM ws_mail_items WHERE box_id = '" . $box_id . "' AND rfc_message_hash = '" . e($hash) . "'") > 0) {
        return array_merge($result, array('status' => 'duplicate'));
    }

    if ((int) db_value("SELECT COUNT(*) FROM ws_mail_items
        WHERE box_id = '" . $box_id . "' AND from_email = '" . e($number) . "' AND created_at > '" . ((int) $now - 3600) . "'") >= WS_MAIL_SENDER_HOURLY) {
        return array_merge($result, array('status' => 'held'));
    }

    ws_mail_phone_turn($box_id, $digits);

    $conversation = db_item("SELECT * FROM ws_mail_conversations
        WHERE box_id = '" . $box_id . "' AND customer_phone = '" . e($digits) . "' AND status <> 'closed'
        ORDER BY id DESC LIMIT 1");
    $conversation = is_array($conversation) ? $conversation : null;
    $left = ws_mail_phone_number_left($conversation);
    $conversation = $left ? null : $conversation;
    $place = ws_mail_phone_ingest_place($conversation, $conversation ? ws_channel((int) $conversation['channel_id']) : null,
        ws_channel((int) $box['channel_id']));
    $conversation = $place['conversation'];
    $channel = $place['channel'];

    if (!$channel) {
        ws_mail_phone_turn($box_id, $digits, false);

        return array_merge($result, array('reason' => 'no_channel'));
    }

    $text = trim((string) $message['text']);
    $name = mb_substr(trim((string) $message['name']), 0, 255);
    $at = ws_mail_phone_received_at((int) $message['at'], (int) $now);

    $written = db_q("INSERT INTO ws_mail_items (box_id, direction, rfc_message_id, rfc_message_hash, from_email, from_name, subject, body_text, auth, sent_at, created_at)
        VALUES (?, 'in', ?, ?, ?, ?, '', ?, 'pass', ?, ?)", array(
            $box_id, mb_substr((string) $message['wamid'], 0, 255), $hash, $number, $name, $text, $at, (int) $now,
        ));
    $item_id = $written ? (int) mysqli_insert_id(db::$con) : 0;

    // The unique key turns away a second delivery of the same message read
    // at the same moment (a webhook Meta sends again before the first one
    // ended): it is the duplicate, so its stop word is not written twice.
    if ($item_id <= 0) {
        ws_mail_phone_turn($box_id, $digits, false);
        $existing = (int) db_value("SELECT id FROM ws_mail_items WHERE box_id = '" . $box_id . "' AND rfc_message_hash = '" . e($hash) . "'");

        return ($existing > 0)
            ? array_merge($result, array('status' => 'duplicate', 'item_id' => $existing))
            : array_merge($result, array('reason' => 'not_saved'));
    }

    $body = ws_mail_message_body(($text !== '') ? $text : ws_mail_phone_kind_text((string) $message['kind']));
    $opened = !$conversation;

    if ($conversation) {
        ws_mail_phone_turn($box_id, $digits, false);
        $conversation_id = (int) $conversation['id'];
        $card = ws_message((int) $conversation['message_id']);
        $parent_id = ($card && ((int) $card['channel_id'] === (int) $channel['id']) && ((int) $card['deleted_at'] === 0)) ? (int) $card['id'] : 0;
        $message_id = ws_mail_message_write($channel['id'], $parent_id, $item_id, $body, 0, '', $now);

        // The answer window counts from the customer's message, not from
        // when it was read: a webhook Meta retries or an SMS inbox polled
        // later brings it in late, and one arriving out of order never
        // moves the window back.
        db("UPDATE ws_mail_conversations SET last_in_at = GREATEST(last_in_at, '" . $at . "'), status = 'open', closed_at = 0, updated_at = '" . (int) $now . "'
            WHERE id = '" . $conversation_id . "'");

        if ($parent_id > 0) {
            ws_message_touch($parent_id);
        } else {
            db("UPDATE ws_mail_conversations SET message_id = '" . (int) $message_id . "' WHERE id = '" . $conversation_id . "'");
        }
    } else {
        $contact_id = $left ? ws_mail_phone_new_contact($digits) : max(0, (int) $message['contact_id']);

        db_q("INSERT INTO ws_mail_conversations (box_id, channel_id, subject, customer_email, customer_name, customer_phone, contact_id, user_id,
                status, first_in_at, last_in_at, created_at, updated_at)
            VALUES (?, ?, '', '', ?, ?, ?, 0, 'open', ?, ?, ?, ?)", array(
                $box_id, (int) $channel['id'], $name, $digits, $contact_id, $at, $at, (int) $now, (int) $now,
            ));

        $conversation_id = (int) mysqli_insert_id(db::$con);
        $message_id = ws_mail_message_write($channel['id'], 0, $item_id, $body, 0, '', $now);

        db("UPDATE ws_mail_conversations SET message_id = '" . (int) $message_id . "' WHERE id = '" . $conversation_id . "'");
        ws_mail_phone_turn($box_id, $digits, false);

        // The door it came in by (mail_priority.php).
        if (function_exists('ws_mail_source_set')) {
            ws_mail_source_set($conversation_id, $transport);
        }

        // A known customer's channels hear of it, as of a new e-mail.
        if ($contact_id > 0) {
            ws_mail_customer_lines(array('channel_id' => (int) $channel['id'], 'subject' => mb_substr($body, 0, 200), 'contact_id' => $contact_id, 'user_id' => 0),
                ($name !== '') ? $name : $number, $transport);
        }
    }

    db("UPDATE ws_mail_items SET conversation_id = '" . $conversation_id . "', message_id = '" . (int) $message_id . "' WHERE id = '" . $item_id . "'");

    // A conversation set aside with Remind me later comes back at once, as
    // for a new e-mail (mail_remind.php).
    if (!$opened && function_exists('ws_mail_remind_new_mail')) {
        ws_mail_remind_new_mail($conversation_id, $now);
    }

    // Held by somebody who is gone, it goes back to nobody (gone_work.php).
    if (!$opened) {
        $conversation = ws_gone_mail_take_back($conversation, $box, $channel, $now);
    }

    // Whoever holds the conversation hears the customer wrote, or the people
    // of the box while nobody does (mail_notice.php).
    ws_mail_notice_tell($conversation_id, $channel, (int) $message_id, $opened, ws_mail_notice_phone_facts($message));

    ws_mail_phone_received_event($box, $conversation_id, (int) $channel['id'], (int) $message_id, $opened, ($name !== '') ? $name : $number, $number);

    return array_merge($result, array(
        'status'          => 'stored',
        'item_id'         => $item_id,
        'conversation_id' => $conversation_id,
        'message_id'      => (int) $message_id,
    ));
}

/**
 * The received event of a phone message, as an e-mail's (ws_mail_ingest()):
 * the scheduled actions and flows hear the conversation, its transport and
 * number; webhook subscribers hear ids and the transport only. The message's
 * text stays out: it is untrusted, and the card carries it.
 *
 * @param array  $box             the phone box
 * @param int    $conversation_id
 * @param int    $channel_id
 * @param int    $message_id
 * @param bool   $opened          it opened the conversation
 * @param string $customer        the sender's name, or the number
 * @param string $number          E.164 with its plus
 */
function ws_mail_phone_received_event($box, $conversation_id, $channel_id, $message_id, $opened, $customer, $number)
{
    $transport = ws_mail_transport_kind($box['transport'] ?? '');

    if (function_exists('ws_event')) {
        ws_event('workspace.mail.received', array(
            'id'              => (int) $conversation_id,
            'conversation_id' => (int) $conversation_id,
            'channel_id'      => (int) $channel_id,
            'message_id'      => (int) $message_id,
            'box_id'          => (int) $box['id'],
            'new'             => (bool) $opened,
            'customer'        => (string) $customer,
            'customer_email'  => '',
            'customer_phone'  => (string) $number,
            'subject'         => '',
            'transport'       => $transport,
            'verified'        => true,
        ));
    }

    if (function_exists('pg_announce')) {
        pg_announce('workspace.mail.received', array(
            'conversation_id' => (int) $conversation_id,
            'channel_id'      => (int) $channel_id,
            'message_id'      => (int) $message_id,
            'box_id'          => (int) $box['id'],
            'new'             => (bool) $opened,
            'transport'       => $transport,
            'verified'        => true,
        ));
    }
}

/**
 * The person the WhatsApp card is drawn for or saved by, as the Workspace
 * reads them; null when the Workspace cannot be used.
 *
 * @param int $user_id
 * @return array|null ws_viewer()
 */
function ws_mail_phone_card_viewer($user_id)
{
    if (!ws_enabled() || !ws_mail_phone_ready() || !function_exists('pg_load_user_row')) {
        return null;
    }

    $row = pg_load_user_row((int) $user_id);

    return is_array($row) ? ws_viewer($row) : null;
}

/**
 * The card's Channel step for the signed-in person; '' while the Workspace
 * is off or not upgraded.
 *
 * @param int $user_id
 * @return string HTML
 */
function ws_mail_phone_card_field($user_id, $transport = 'whatsapp')
{
    $transport = ($transport === 'sms') ? 'sms' : 'whatsapp';
    $viewer = ws_mail_phone_card_viewer($user_id);

    if (!$viewer) {
        return '';
    }

    $box = ws_mail_phone_box($transport);
    $kept = $box ? (int) $box['channel_id'] : 0;
    $channel = ($kept > 0) ? ws_channel($kept) : null;
    $archived = ws_mail_phone_archived_shown($channel, $channel && ws_can_read_channel($viewer, $channel)) ? $channel : null;

    return ws_mail_phone_channel_html(ws_mail_phone_channels($viewer), $kept, $transport, $archived);
}

/**
 * Reads the card's Channel field from a post: a channel the person may not
 * choose is marked on the field and nothing is saved.
 *
 * @param array  $post
 * @param int    $user_id
 * @param object $liveform
 * @return array|null channel_id; null when the field was not drawn or refused
 */
function ws_mail_phone_card_check($post, $user_id, $liveform, $transport = 'whatsapp')
{
    $transport = ($transport === 'sms') ? 'sms' : 'whatsapp';
    $field = $transport . '_channel';
    $viewer = ws_mail_phone_card_viewer($user_id);

    if (!$viewer || !array_key_exists($field, (array) $post)) {
        return null;
    }

    $box = ws_mail_phone_box($transport);
    $decided = ws_mail_phone_channel_decide($post[$field], ws_mail_phone_channels($viewer), $box ? (int) $box['channel_id'] : 0);

    if (!$decided['ok']) {
        $liveform->mark_error($field, lang('Choose a channel you can see.'));

        return null;
    }

    return array('channel_id' => $decided['channel_id']);
}

/* ---------------------------------------------------------------------------
   Reply by WhatsApp (inside the customer's 24 hours, a template after them)
   and by SMS (text within 7 days of the number's last SMS), one drawer
   --------------------------------------------------------------------------- */

/**
 * Loads the WhatsApp account, the SMS layer and their answer queues
 * (includes/fn/).
 */
function ws_mail_phone_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_messages.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_reply.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_reply.php');
}

/**
 * The conversation a phone card offers to answer by its transport: on the
 * conversation's card, for a reader who may write in its channel. Pure.
 *
 * @param array      $row       ws_messages row
 * @param array|null $item      ws_mail_items_map() entry
 * @param bool       $can_post
 * @param string     $transport whatsapp | sms
 * @return int conversation id, 0 for none
 */
function ws_mail_phone_reply_offer($row, $item, $can_post, $transport = 'whatsapp')
{
    $conversation = is_array($item) ? $item['conversation'] : null;

    if (!$can_post || ((string) ($item['transport'] ?? '') !== (string) $transport) || !is_array($conversation)
        || ((int) $conversation['message_id'] !== (int) $row['id'])) {
        return 0;
    }

    return (int) $conversation['id'];
}

/**
 * Whether SMS cards offer Reply by SMS on this site: SMS set up with a
 * provider that receives customers' messages. A provider without incoming
 * SMS offers nothing. Asked once per request.
 *
 * @return bool
 */
function ws_mail_phone_sms_offered()
{
    static $offered = null;

    if ($offered === null) {
        ws_mail_phone_load();
        $offered = pg_sms_reply_ready();
    }

    return $offered;
}

/**
 * Seconds left to answer a phone conversation with text: WhatsApp's 24
 * hours, or the 7 days an SMS answer may follow the number's last SMS. Pure
 * apart from the modules it loads.
 *
 * @param array|null $conversation ws_mail_conversations row
 * @param int        $now
 * @param string     $transport    whatsapp | sms
 * @return int
 */
function ws_mail_phone_window($conversation, $now, $transport = 'whatsapp')
{
    ws_mail_phone_load();

    if (!is_array($conversation)) {
        return 0;
    }

    $last = (int) ($conversation['last_in_at'] ?? 0);

    return ($transport === 'sms') ? pg_sms_reply_window_left($last, $now) : pg_whatsapp_window_left($last, $now);
}

/**
 * The sentence for a refused WhatsApp answer.
 *
 * @param string $error
 * @param string $detail the reason of file_refused and template
 * @return string
 */
function ws_mail_phone_reply_error_text($error, $detail = '')
{
    ws_mail_phone_load();

    // A file Files refuses and a template that cannot be filled say why.
    if (((string) $detail !== '') && in_array($error, array('file_refused', 'template'), true)) {
        return (string) $detail;
    }

    $texts = array(
        'no_access' => lang('You cannot answer in this conversation\'s channel.'),
        'not_phone' => lang('This conversation is not a WhatsApp conversation.'),
        'off'       => lang('WhatsApp is not set up.'),
        'window'    => lang('The 24 hours after the customer\'s last message have passed: WhatsApp takes only an approved template now.'),
        'empty'     => lang('Write the answer.'),
        'too_long'  => lang(array('string' => 'A WhatsApp message holds at most {var:1} characters.', 'vars' => array(4096))),
        'number'    => lang('This conversation has no WhatsApp number to answer.'),
        'demo'      => lang('No WhatsApp message is sent from a demonstration site.'),
        'not_ready' => lang('The database has not been upgraded yet.'),
        'not_failed' => lang('This message is not waiting to be sent again.'),
        'one_file'   => lang('A WhatsApp message carries one file.'),
        'file_type'  => lang('WhatsApp takes a JPG or PNG picture, an MP4 or 3GP video, or a PDF, Word, Excel, PowerPoint or text document.'),
        'file_size'  => lang('WhatsApp takes a picture up to 5 MB, a video or a document up to 16 MB.'),
        'caption_long' => lang(array('string' => 'The words beside a file hold at most {var:1} characters.', 'vars' => array(1024))),
        'file_not_kept' => lang('The file could not be kept.'),
        'consent'    => lang('This number has no marketing consent for WhatsApp messages.'),
        'no_template' => lang('Choose an approved template.'),
        'resend_offer' => lang('An answer carrying a single-use offer code is not sent again: send the template anew.'),
        'not_sms'    => lang('This conversation is not an SMS conversation.'),
        'sms_off'    => lang('SMS is not set up.'),
        'sms_receive' => lang('The SMS provider set up does not receive customers\' messages, so it cannot answer them.'),
        'sms_window' => lang('The 7 days after the customer\'s last SMS have passed: no SMS answer can be sent now.'),
        'sms_too_long' => lang(array('string' => 'An SMS answer holds at most {var:1} characters.', 'vars' => array(PG_SMS_ANSWER_MAX))),
        'sms_number' => lang('This conversation has no number to answer by SMS.'),
    );

    return $texts[$error] ?? lang('The answer could not be sent.');
}

/**
 * Whether this person may answer this WhatsApp conversation now: they may
 * write in its channel, it is the WhatsApp box's, WhatsApp is set up and,
 * for text or a file, the customer's 24 hours are open (a template goes
 * after them too).
 *
 * An SMS conversation (transport sms) needs SMS set up with a provider
 * that receives, and the 7 days after the number's last SMS open.
 *
 * @param array  $viewer
 * @param int    $conversation_id
 * @param int    $now
 * @param bool   $window    whether the answer needs the window open
 * @param string $transport whatsapp | sms
 * @return array ok, error, conversation, box, channel, seconds (left of the window)
 */
function ws_mail_phone_reply_target($viewer, $conversation_id, $now, $window = true, $transport = 'whatsapp')
{
    $out = array('ok' => false, 'error' => '', 'conversation' => null, 'box' => null, 'channel' => null, 'seconds' => 0);

    if (!ws_mail_phone_ready()) {
        return array_merge($out, array('error' => 'not_ready'));
    }

    $conversation = db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $conversation_id . "'");
    $channel = is_array($conversation) ? ws_channel((int) $conversation['channel_id']) : null;

    if (!$channel || empty($viewer['member']) || !ws_mail_can_answer($viewer, $channel)) {
        return array_merge($out, array('error' => 'no_access'));
    }

    $box = ws_mail_box((int) $conversation['box_id']);
    $sms = ($transport === 'sms');

    if (!$box || ((string) $box['transport'] !== ($sms ? 'sms' : 'whatsapp'))) {
        return array_merge($out, array('error' => $sms ? 'not_sms' : 'not_phone'));
    }

    ws_mail_phone_load();

    if ($sms) {
        if (!pg_sms_ready()) {
            return array_merge($out, array('error' => 'sms_off'));
        }

        // A provider the site cannot receive through offers no answer.
        if (!pg_sms_incoming_supported(pg_sms_provider())) {
            return array_merge($out, array('error' => 'sms_receive'));
        }

        $seconds = pg_sms_reply_window_left((int) $conversation['last_in_at'], $now);

        if ($window && ($seconds <= 0)) {
            return array_merge($out, array('error' => 'sms_window'));
        }

        return array('ok' => true, 'error' => '', 'conversation' => $conversation, 'box' => $box, 'channel' => $channel, 'seconds' => $seconds);
    }

    if (!pg_whatsapp_ready()) {
        return array_merge($out, array('error' => 'off'));
    }

    $seconds = pg_whatsapp_window_left((int) $conversation['last_in_at'], $now);

    if ($window && ($seconds <= 0)) {
        return array_merge($out, array('error' => 'window'));
    }

    return array('ok' => true, 'error' => '', 'conversation' => $conversation, 'box' => $box, 'channel' => $channel, 'seconds' => $seconds);
}

/**
 * The file of a drawer's answer, checked as Files and Meta take it before
 * anything is written. Pure apart from the upload check.
 *
 * @param array[] $files ws_mail_compose_files()'s (name, bytes)
 * @return array ok, error, detail, file (name, extension, bytes, type, mime;
 *               null for none)
 */
function ws_mail_phone_reply_file($files)
{
    $files = array_values(array_filter((array) $files, 'is_array'));

    if (!$files) {
        return array('ok' => true, 'error' => '', 'detail' => '', 'file' => null);
    }

    if (count($files) > 1) {
        return array('ok' => false, 'error' => 'one_file', 'detail' => '', 'file' => null);
    }

    $bytes = (isset($files[0]['bytes']) && is_string($files[0]['bytes'])) ? $files[0]['bytes'] : false;
    $inspected = ws_upload_inspect((string) ($files[0]['name'] ?? ''), $bytes);

    if (!$inspected['ok']) {
        return array('ok' => false, 'error' => 'file_refused', 'detail' => (string) ($files[0]['name'] ?? '') . ': ' . $inspected['error'], 'file' => null);
    }

    $media = pg_whatsapp_reply_media($inspected['name'], strlen((string) $bytes));

    if ($media['error'] !== '') {
        return array('ok' => false, 'error' => $media['error'], 'detail' => '', 'file' => null);
    }

    return array('ok' => true, 'error' => '', 'detail' => '', 'file' => array('name' => $inspected['name'], 'extension' => $inspected['extension'],
        'bytes' => (string) $bytes, 'type' => $media['type'], 'mime' => $media['mime']));
}

/**
 * The text of an SMS answer as it is sent, or why it is refused: not empty,
 * at most PG_SMS_ANSWER_MAX characters. Pure apart from the module it loads.
 *
 * @param string $text
 * @return array text; error alone when it is refused
 */
function ws_mail_phone_sms_text($text)
{
    ws_mail_phone_load();

    $text = pg_sms_text($text);

    if ($text === '') {
        return array('error' => 'empty');
    }

    if (mb_strlen($text, 'UTF-8') > PG_SMS_ANSWER_MAX) {
        return array('error' => 'sms_too_long');
    }

    return array('text' => $text);
}

/**
 * Queues an answer and writes it under the conversation's card, as an
 * e-mail answer is written: Waiting to be sent until the queue has sent it.
 * The conversation then waits for the customer. Inside the 24 hours the
 * answer is text, or one file with its words as the caption; a template
 * (request template 'name|language', values slot key => value) goes at any
 * time, its filled text kept on the card. An SMS answer is text only,
 * within the 7 days, queued in sms_outbox as the kind reply.
 *
 * @param array   $viewer
 * @param int     $conversation_id
 * @param array   $request   text, file_id (a file of Files), template, values
 *                           (an array or its JSON)
 * @param array[] $files     ws_mail_compose_files()'s, when no file_id
 * @param string  $transport whatsapp | sms
 * @return array ok, error, detail, message_id, state (queued | failed)
 */
function ws_mail_phone_reply_send($viewer, $conversation_id, $request, $files = array(), $transport = 'whatsapp')
{
    $now = time();
    $refuse = function ($error, $detail = '') {
        return array('ok' => false, 'error' => $error, 'detail' => $detail, 'message_id' => 0, 'state' => '');
    };

    $request = is_array($request) ? $request : array('text' => (string) $request);
    $text = is_scalar($request['text'] ?? null) ? (string) $request['text'] : '';
    $sms = ($transport === 'sms');
    // An SMS answer takes no template and no file.
    $key = (!$sms && is_scalar($request['template'] ?? null)) ? trim((string) $request['template']) : '';
    $target = ws_mail_phone_reply_target($viewer, $conversation_id, $now, $key === '', $sms ? 'sms' : 'whatsapp');

    if (!$target['ok']) {
        return $refuse($target['error']);
    }

    $conversation = $target['conversation'];
    $number = (string) $conversation['customer_phone'];
    $send = array();
    $file = null;

    if ($sms) {
        if (pg_sms_number('+' . $number) === '') {
            return $refuse('sms_number');
        }

        $checked = ws_mail_phone_sms_text($text);

        if (isset($checked['error'])) {
            return $refuse($checked['error']);
        }

        $text = $checked['text'];
        $send['sms'] = true;
    } elseif ($key !== '') {
        list($name, $language) = array_pad(explode('|', $key, 2), 2, '');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
        $template = pg_whatsapp_template_find($name, $language);

        if (!$template) {
            return $refuse('no_template');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_messages.php');

        $values = $request['values'] ?? array();
        $values = is_string($values) ? json_decode($values, true) : $values;
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_reply.php');
        $filled = pg_whatsapp_reply_template_fill($template, is_array($values) ? $values : array());

        if (!$filled['ok']) {
            return $refuse('template', $filled['error']);
        }

        // A marketing template or an offer code goes only with marketing
        // consent: asked here so nothing is written when it cannot go.
        $offer = pg_whatsapp_offer_read($template['offer'] ?? '');

        if (((strtoupper((string) $template['category']) === 'MARKETING') || ($offer['mode'] !== '')) && (pg_sms_marketing_permission($number) !== '')) {
            return $refuse('consent');
        }

        $text = $filled['text'];
        $send['template'] = array('id' => (int) $template['id'], 'name' => $template['name'], 'language' => $template['language'],
            'category' => $template['category'], 'components' => $filled['components']);
    } else {
        // A file from Files (the drawer's picker field), read as the
        // writing box's "From the file manager" reads one.
        $file_id = (int) ($request['file_id'] ?? 0);

        if ($file_id > 0) {
            $library = ws_library_file($viewer, $file_id);
            $path = $library['ok'] ? pg_file_local_copy($file_id) : '';
            $bytes = ($path !== '') ? @file_get_contents($path) : false;

            if (!$library['ok'] || !is_string($bytes)) {
                return $refuse('file_refused', $library['ok'] ? lang('Sorry, we could not find the file.') : (string) $library['error']);
            }

            $files = array(array('name' => (string) $library['file']['name'], 'bytes' => $bytes));
        }

        $picked = ws_mail_phone_reply_file($files);

        if (!$picked['ok']) {
            return $refuse($picked['error'], $picked['detail']);
        }

        $file = $picked['file'];
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_reply.php');

        // The row is checked with a stand-in id: the file is kept only once it may go.
        $checked = pg_whatsapp_reply_row($number, $text, array('window_ends' => $now + $target['seconds'],
            'file' => $file ? array('id' => 1, 'name' => $file['name'], 'type' => $file['type']) : null), $now);

        if (isset($checked['error'])) {
            return $refuse($checked['error']);
        }

        $body = json_decode($checked['payload'], true);
        $text = (string) ($file ? $body['caption'] : $body['text']);
    }

    $box = $target['box'];
    $channel = $target['channel'];
    $stored = array('ok' => true, 'file_id' => 0, 'name' => '');

    if ($file) {
        $stored = ws_store_file_bytes($channel, $file['name'], $file['extension'], $file['bytes'], (int) $viewer['id']);

        if (!$stored['ok']) {
            return $refuse('file_not_kept');
        }

        $send['file'] = array('id' => (int) $stored['file_id'], 'name' => $file['name'], 'type' => $file['type']);
    }

    $writer = ws_person_name((int) $viewer['id']);
    $hash = hash('sha256', ($sms ? 'sms-out:' : 'whatsapp-out:') . bin2hex(random_bytes(16)));

    $written = db_q("INSERT INTO ws_mail_items (box_id, conversation_id, direction, rfc_message_hash, from_email, from_name, to_list, subject, body_text,
            auth, user_id, send_state, created_at)
        VALUES (?, ?, 'out', ?, ?, ?, ?, '', ?, 'pass', ?, 'queued', ?)", array(
            (int) $box['id'], (int) $conversation['id'], $hash, (string) $box['address'], $writer, '+' . $number, $text, (int) $viewer['id'], $now,
        ));
    $item_id = $written ? (int) mysqli_insert_id(db::$con) : 0;

    if ($item_id <= 0) {
        if ($stored['file_id'] > 0) {
            ws_upload_discard($stored['file_id']);
        }

        return $refuse('not_sent');
    }

    // One message for one WhatsApp message: its words and its file together.
    $card = ws_message((int) $conversation['message_id']);
    $parent_id = ($card && ((int) $card['channel_id'] === (int) $channel['id']) && ((int) $card['deleted_at'] === 0)) ? (int) $card['id'] : 0;
    $message_id = ws_mail_message_write($channel['id'], $parent_id, $item_id, ws_mail_message_body($text), (int) $stored['file_id'], (string) $stored['name'], $now);

    if ($parent_id > 0) {
        ws_message_touch($parent_id);
    }

    db("UPDATE ws_mail_items SET message_id = '" . (int) $message_id . "' WHERE id = '" . $item_id . "'");
    // Answered: the conversation waits for the customer, whose next message opens it again.
    db("UPDATE ws_mail_conversations SET last_out_at = '" . (int) $now . "', status = 'waiting', closed_at = 0,
            first_reply_at = IF(first_reply_at = 0, '" . (int) $now . "', first_reply_at), updated_at = '" . (int) $now . "'
        WHERE id = '" . (int) $conversation['id'] . "'");
    ws_mail_notice_answered($conversation);

    $state = ws_mail_phone_dispatch(array('id' => $item_id, 'send_state' => 'queued', 'outbox_id' => 0, 'body_text' => $text), $conversation, 0, $now, $send);

    return array('ok' => true, 'error' => '', 'detail' => '', 'message_id' => (int) $message_id, 'state' => $state);
}

/**
 * Puts an item's answer in its transport's queue (whatsapp_outbox, or
 * sms_outbox as the kind reply) and names the row on it; a refusal marks it
 * Not sent at once with the reason.
 *
 * @param array $item         ws_mail_items row (id, send_state, outbox_id, body_text)
 * @param array $conversation ws_mail_conversations row
 * @param int   $previous     the queue row of the attempt before, 0 for the first
 * @param int   $now
 * @param array $send         file (id, name, type) or template
 *                            (pg_whatsapp_enqueue()'s); text when neither;
 *                            sms true for an SMS answer
 * @return string queued | failed
 */
function ws_mail_phone_dispatch($item, $conversation, $previous, $now, $send = array())
{
    ws_mail_phone_load();

    $text = isset($item['body_text']) ? (string) $item['body_text']
        : (string) db_value("SELECT body_text FROM ws_mail_items WHERE id = '" . (int) $item['id'] . "'");
    $ref = pg_whatsapp_reply_ref((int) $item['id'], (int) $previous);

    if (!empty($send['sms'])) {
        $queued = pg_sms_enqueue_reply((string) $conversation['customer_phone'], $text, array(
            'reference'   => $ref,
            'window_ends' => (int) $now + pg_sms_reply_window_left((int) $conversation['last_in_at'], $now),
        ));

        if (!$queued['ok']) {
            pg_sms_reply_outcome(0, $ref, 'failed', (string) $queued['error']);

            return 'failed';
        }

        db("UPDATE ws_mail_items SET outbox_id = '" . (int) $queued['row'] . "'
            WHERE id = '" . (int) $item['id'] . "' AND send_state = 'queued' AND outbox_id = '" . (int) $previous . "'");

        return 'queued';
    }

    if (isset($send['template'])) {
        // A template goes as the queue's other templates do; its consent is
        // asked again by the queue.
        $queued = pg_whatsapp_enqueue(pg_sms_dial((string) $conversation['customer_phone']), $send['template'], array(
            'kind'       => 'reply',
            'reference'  => $ref,
            'contact_id' => (int) $conversation['contact_id'],
        ));
        $reason = (string) $queued['error'];
    } else {
        $queued = pg_whatsapp_enqueue_reply((string) $conversation['customer_phone'], $text, array(
            'reference'   => $ref,
            'contact_id'  => (int) $conversation['contact_id'],
            'window_ends' => (int) $now + pg_whatsapp_window_left((int) $conversation['last_in_at'], $now),
            'file'        => $send['file'] ?? null,
        ));
        $reason = ws_mail_phone_reply_error_text($queued['error']);
    }

    if (!$queued['ok']) {
        pg_whatsapp_reply_outcome(0, $ref, 'failed', $reason);

        return 'failed';
    }

    db("UPDATE ws_mail_items SET outbox_id = '" . (int) $queued['row'] . "'
        WHERE id = '" . (int) $item['id'] . "' AND send_state = 'queued' AND outbox_id = '" . (int) $previous . "'");

    return 'queued';
}

/**
 * What an answer sent again carries: the template of its last queue row
 * (sent at any time), else the file of its message, else its text; the
 * last two only inside the 24 hours.
 *
 * @param array $item ws_mail_items row
 * @return array send (ws_mail_phone_dispatch()), window (whether it needs
 *               the 24 hours), error
 */
function ws_mail_phone_resend_send($item)
{
    $row = ((int) $item['outbox_id'] > 0)
        ? db_item("SELECT template_id, template_name, template_language, category, payload, key_code_id FROM whatsapp_outbox WHERE id = '" . (int) $item['outbox_id'] . "'")
        : null;

    if (is_array($row) && ((string) $row['template_name'] !== '')) {
        // A single-use key made for that row was switched off when it failed.
        if ((int) $row['key_code_id'] > 0) {
            return array('send' => array(), 'window' => false, 'error' => 'resend_offer');
        }

        $components = json_decode((string) $row['payload'], true);

        return array('send' => array('template' => array('id' => (int) $row['template_id'], 'name' => (string) $row['template_name'],
            'language' => (string) $row['template_language'], 'category' => (string) $row['category'],
            'components' => is_array($components) ? $components : array())), 'window' => false, 'error' => '');
    }

    $file = ((int) $item['message_id'] > 0)
        ? db_item("SELECT m.file_id, m.file_name, f.size FROM ws_messages m INNER JOIN files f ON f.id = m.file_id
            WHERE m.id = '" . (int) $item['message_id'] . "' AND m.file_id > 0")
        : null;

    if (is_array($file)) {
        $media = pg_whatsapp_reply_media((string) $file['file_name'], (int) $file['size']);

        return array('send' => array('file' => array('id' => (int) $file['file_id'], 'name' => (string) $file['file_name'], 'type' => $media['type'])),
            'window' => true, 'error' => '');
    }

    return array('send' => array(), 'window' => true, 'error' => '');
}

/**
 * Send again for a WhatsApp answer that could not leave: text and a file
 * only while the customer's 24 hours are still open, a template at any
 * time; an SMS answer only within its 7 days; only one press counts.
 *
 * @param array $viewer
 * @param array $item ws_mail_items row, failed
 * @return array ok, error, detail, state
 */
function ws_mail_phone_resend($viewer, $item)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => 'phone', 'detail' => ws_mail_phone_reply_error_text($error), 'state' => '');
    };

    $now = time();
    ws_mail_phone_load();
    $box = ws_mail_box((int) $item['box_id']);
    $sms = $box && ((string) $box['transport'] === 'sms');
    // An SMS answer's row is in sms_outbox: it goes again as text.
    $again = $sms ? array('send' => array('sms' => true), 'window' => true, 'error' => '') : ws_mail_phone_resend_send($item);

    if ($again['error'] !== '') {
        return $refuse($again['error']);
    }

    $target = ws_mail_phone_reply_target($viewer, (int) $item['conversation_id'], $now, $again['window'], $sms ? 'sms' : 'whatsapp');

    if (!$target['ok']) {
        return $refuse($target['error']);
    }

    db("UPDATE ws_mail_items SET send_state = 'queued', send_error = ''
        WHERE id = '" . (int) $item['id'] . "' AND send_state = 'failed' AND outbox_id = '" . (int) $item['outbox_id'] . "'");

    if (mysqli_affected_rows(db::$con) <= 0) {
        return $refuse('not_failed');
    }

    if ((int) $item['message_id'] > 0) {
        ws_message_touch((int) $item['message_id']);
    }

    $item['send_state'] = 'queued';

    return array('ok' => true, 'error' => '', 'detail' => '',
        'state' => ws_mail_phone_dispatch($item, $target['conversation'], (int) $item['outbox_id'], $now, $again['send']));
}

/**
 * What the drawer shows before it is opened: whom the answer goes to and
 * the time left; after the 24 hours the approved templates; or why it
 * cannot be written.
 *
 * An SMS conversation's drawer has no templates and no file field.
 *
 * @param array  $viewer
 * @param int    $conversation_id
 * @param string $transport whatsapp | sms
 * @return array ok, error, to, name, seconds, window (the sentence),
 *               number_left (a sentence when the conversation's contact no
 *               longer has the number, '' otherwise; the answer still goes),
 *               templates (pg_whatsapp_reply_templates(), after the 24 hours),
 *               file_field (the picker field's markup, inside them), max
 *               (the longest text)
 */
function ws_mail_phone_reply_form($viewer, $conversation_id, $transport = 'whatsapp')
{
    $sms = ($transport === 'sms');
    $target = ws_mail_phone_reply_target($viewer, $conversation_id, time(), $sms, $sms ? 'sms' : 'whatsapp');

    if (!function_exists('pg_picker_field')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
    }

    if (!$target['ok']) {
        return array('ok' => false, 'error' => $target['error']);
    }

    if (!$sms) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_reply.php');
    }

    if ($sms) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_reply.php');
    }

    return array(
        'ok'      => true,
        'error'   => '',
        'to'      => '+' . (string) $target['conversation']['customer_phone'],
        'name'    => (string) $target['conversation']['customer_name'],
        'seconds' => (int) $target['seconds'],
        'window'  => $sms ? pg_sms_reply_window_text($target['seconds']) : pg_whatsapp_window_text($target['seconds']),
        'number_left' => ws_mail_phone_number_left($target['conversation'])
            ? lang('The contact of this conversation no longer has this number. Somebody else may read your answer.') : '',
        'templates' => ($sms || ($target['seconds'] > 0)) ? array() : pg_whatsapp_reply_templates(),
        // The panel's file field: a file of Files the writer may open.
        'file_field' => (!$sms && ($target['seconds'] > 0) && function_exists('pg_picker_field'))
            ? pg_picker_field('channel_file', 'file_id', '', array('id' => 'ws-wa-file')) : '',
        'max'     => $sms ? PG_SMS_ANSWER_MAX : PG_WHATSAPP_TEXT_MAX,
    );
}

/**
 * The texts of the "Reply by WhatsApp" drawer (assets/js/workspace_mail.js).
 *
 * @return array key => text
 */
function ws_mail_phone_js_strings()
{
    return array(
        'wa_reply'        => lang('Reply by WhatsApp'),
        'wa_reply_to'     => ws_js_template('To {var:1}', 1),
        'wa_reply_text'   => lang('Answer'),
        'wa_reply_hint'   => lang('Plain text, at most 4096 characters. It goes from the site\'s WhatsApp number; the conversation then waits for the customer.'),
        'wa_reply_file'   => lang('File'),
        'wa_reply_file_hint' => lang('One file: a JPG or PNG picture up to 5 MB, an MP4 or 3GP video or a document (PDF, Word, Excel, PowerPoint, text) up to 16 MB. The answer then goes beside it, at most 1024 characters.'),
        'wa_reply_preview' => lang('As the customer reads it'),
        'wa_reply_offer'  => lang('offer code'),
        'wa_reply_template' => lang('Template'),
        'wa_reply_template_pick' => lang('Choose an approved template'),
        'wa_reply_template_hint' => lang('After the 24 hours WhatsApp takes only a template Meta approved. Fill each value; the customer reads the text below with them.'),
        'wa_reply_marketing' => lang('A marketing template goes only to a customer who agreed to marketing messages.'),
        'wa_reply_no_templates' => lang('No approved template can be chosen yet. Templates are read from Meta every six hours and after WhatsApp is saved in Connections; one with an image, video or document header or a copy-code button cannot be used here.'),
        'wa_reply_send'   => lang('Send by WhatsApp'),
        'wa_reply_closed' => lang('The 24 hours after the customer\'s last message have passed: WhatsApp takes only an approved template now.'),
        'wa_reply_sent'   => lang('The answer is waiting to be sent by WhatsApp.'),
        'wa_reply_failed' => lang('The answer could not be sent; it is marked Not sent.'),
        'sms_reply'        => lang('Reply by SMS'),
        'sms_reply_hint'   => lang('Plain text, no files. It goes from the site\'s SMS number as an answer, with no promotion; the conversation then waits for the customer.'),
        'sms_reply_send'   => lang('Send by SMS'),
        'sms_reply_closed' => lang('The 7 days after the customer\'s last SMS have passed: no SMS answer can be sent now.'),
        'sms_reply_sent'   => lang('The answer is waiting to be sent by SMS.'),
        'sms_reply_count'  => ws_js_template('{var:1} / {var:2} characters, {var:3} SMS', 3),
        'sms_reply_gsm'    => lang('Standard characters'),
        'sms_reply_ucs2'   => lang('Unicode: a letter outside the standard SMS alphabet makes every part shorter'),
    );
}
