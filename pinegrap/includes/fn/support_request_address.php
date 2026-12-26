<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The support requests of an account whose e-mail address changed: when the
 * new address is proven, its requests follow it. The conversation keeps one
 * line that names the old address. Loaded where an address is written or
 * proven and where a request is answered or shown.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');

/**
 * Are there conversations tied to accounts, and messages to keep the line in?
 *
 * @return bool
 */
function pg_support_request_address_ready()
{
    return pg_schema_has('ws_mail_conversations', 'user_id') && pg_schema_has('ws_messages', 'file_name');
}

/**
 * What a line holds beside its words, in ws_messages.file_name of a line
 * without a file: the conversation's number, "proven" when the old address
 * had been proven, and the old address. The number finds the line when the
 * conversation gets a new card. Pure.
 *
 * @param int    $conversation_id
 * @param string $address
 * @param bool   $proven
 * @return string
 */
function pg_support_request_address_mark($conversation_id, $address, $proven = false)
{
    return 'T' . (int) $conversation_id . ' ' . ($proven ? 'proven ' : '') . trim((string) $address);
}

/**
 * What a line says of an address that had been proven, read from its mark. Pure.
 *
 * @param string $mark pg_support_request_address_mark()
 * @return array|null conversation_id, address; null for any other line
 */
function pg_support_request_address_mark_proven($mark)
{
    return preg_match('/^T(\d+) proven (\S.*)$/', (string) $mark, $found) ? array('conversation_id' => (int) $found[1], 'address' => trim($found[2])) : null;
}

/**
 * The account's address changed: each of its conversations kept under the
 * old one gets its line, a closed one too. Called right after the write.
 *
 * @param int    $user_id
 * @param string $old_address
 * @param bool   $was_proven  the old address had been proven
 * @return int how many lines were written
 */
function pg_support_request_address_lines($user_id, $old_address, $was_proven)
{
    $user_id = (int) $user_id;
    $old_address = trim((string) $old_address);

    if (($user_id <= 0) || (strpos($old_address, '@') === false) || !pg_support_request_address_ready()) {
        return 0;
    }

    $rows = (array) db_items("SELECT id, channel_id, message_id, customer_email FROM ws_mail_conversations
        WHERE user_id = '" . $user_id . "' AND " . pg_email_address_sql('customer_email', $old_address) . " ORDER BY id");
    $now = time();
    $last = array();
    $written = 0;

    foreach ($rows as $row) {
        $body = pg_staff_lang(function () use ($row) {
            return pg_support_request_address_words((int) $row['id'], (string) $row['customer_email']);
        });

        if (!db("INSERT INTO ws_messages (channel_id, parent_id, sender_kind, sender_id, kind, body, file_name, created_at)
            VALUES ('" . (int) $row['channel_id'] . "', '" . (int) $row['message_id'] . "', 'system', '" . $user_id . "', 'system',
                '" . e($body) . "', '" . e(pg_support_request_address_mark((int) $row['id'], (string) $row['customer_email'], (bool) $was_proven)) . "', '" . $now . "')")) {
            continue;
        }

        $last[(int) $row['channel_id']] = (int) db_value('SELECT LAST_INSERT_ID()');
        $written++;
    }

    foreach ($last as $channel_id => $message_id) {
        db("UPDATE ws_channels SET last_message_id = '" . $message_id . "', last_message_at = '" . $now . "' WHERE id = '" . $channel_id . "'");
    }

    return $written;
}

/**
 * The line's words, in the language spoken. The address stands as code, so
 * its characters are never read as formatting. Pure.
 *
 * @param int    $conversation_id
 * @param string $address
 * @return string
 */
function pg_support_request_address_words($conversation_id, $address)
{
    return lang(array(
        'string' => 'The account of request {var:1} has another e-mail address now. It was {var:2} before.',
        'vars'   => array('#T' . (int) $conversation_id, '`' . str_replace('`', '', trim((string) $address)) . '`'),
    ));
}

/**
 * A conversation's lines, oldest first: only those of the account it is tied
 * to now, so a conversation that passed to another account names nothing of
 * the one before.
 *
 * @param array $conversation id, channel_id, user_id
 * @return array[] address, proven (it had been when it was left), created_at
 */
function pg_support_request_address_history($conversation)
{
    $id = (int) ($conversation['id'] ?? 0);
    $user_id = (int) ($conversation['user_id'] ?? 0);

    if (($id <= 0) || ($user_id <= 0) || !pg_support_request_address_ready()) {
        return array();
    }

    $mark = pg_support_request_address_mark($id, '');
    $out = array();

    foreach ((array) db_items("SELECT file_name, created_at FROM ws_messages
        WHERE channel_id = '" . (int) ($conversation['channel_id'] ?? 0) . "' AND kind = 'system' AND sender_kind = 'system' AND sender_id = '" . $user_id . "'
            AND file_id = 0 AND deleted_at = 0 AND file_name LIKE '" . e($mark) . "%'
        ORDER BY id") as $row) {
        $address = trim(substr((string) $row['file_name'], strlen($mark)));
        $proven = (strpos($address, 'proven ') === 0);
        $address = $proven ? trim(substr($address, strlen('proven '))) : $address;

        if ($address !== '') {
            $out[] = array('address' => $address, 'proven' => $proven, 'created_at' => (int) $row['created_at']);
        }
    }

    return $out;
}

/**
 * The earlier addresses an account had proven, by the conversation that was
 * kept under each when the account left it: one read for all of an account's
 * conversations. The caller asks whether one is still tied to the account.
 *
 * @param int $user_id
 * @return array conversation id => string[] addresses
 */
function pg_support_request_account_earlier($user_id)
{
    $user_id = (int) $user_id;
    $out = array();

    if (($user_id <= 0) || !pg_support_request_address_ready()) {
        return $out;
    }

    foreach ((array) db_values("SELECT file_name FROM ws_messages
        WHERE channel_id IN (SELECT channel_id FROM ws_mail_conversations WHERE user_id = '" . $user_id . "')
            AND kind = 'system' AND sender_kind = 'system' AND sender_id = '" . $user_id . "'
            AND file_id = 0 AND deleted_at = 0 AND file_name LIKE 'T% proven %'
        ORDER BY id") as $mark) {
        $line = pg_support_request_address_mark_proven($mark);

        if ($line) {
            $out[$line['conversation_id']][] = $line['address'];
        }
    }

    return $out;
}

/**
 * The addresses a conversation's customer had: the one it is kept under and
 * those its lines name as proven, each once in small letters.
 *
 * @param array $conversation id, channel_id, user_id, customer_email
 * @return string[]
 */
function pg_support_request_addresses($conversation)
{
    $out = array();
    $lines = array_filter(pg_support_request_address_history($conversation), function ($line) {
        return $line['proven'];
    });

    foreach (array_merge(array((string) ($conversation['customer_email'] ?? '')), array_column($lines, 'address')) as $address) {
        $address = mb_strtolower(trim((string) $address));

        if (($address !== '') && !in_array($address, $out, true)) {
            $out[] = $address;
        }
    }

    return $out;
}

/**
 * The account's address when it is another than the one its conversation is
 * kept under, and the conversation's own line names that one: a conversation
 * begun from another mailbox has no such line.
 *
 * @param array $conversation ws_mail_conversations row
 * @return array|null address, proven, follows (it is proven and the one kept
 *                    had been too); null when nothing changed
 */
function pg_support_request_address_other($conversation)
{
    $user_id = (int) ($conversation['user_id'] ?? 0);
    $kept = trim((string) ($conversation['customer_email'] ?? ''));

    if (($user_id <= 0) || ($kept === '') || !pg_support_request_address_ready()) {
        return null;
    }

    $address = trim((string) db_value("SELECT user_email FROM user WHERE user_id = '" . $user_id . "'"));

    if (!filter_var($address, FILTER_VALIDATE_EMAIL) || pg_email_address_matches($address, $kept)) {
        return null;
    }

    $kept_proven = null;

    foreach (pg_support_request_address_history($conversation) as $line) {
        if (pg_email_address_matches($line['address'], $kept)) {
            $kept_proven = $kept_proven || $line['proven'];
        }
    }

    if ($kept_proven === null) {
        return null;
    }

    $proven = pg_email_account_proven($user_id);

    return array('address' => $address, 'proven' => $proven, 'follows' => $proven && $kept_proven);
}

/**
 * The address a conversation is answered at: the account's new one once it
 * is proven and the one kept had been proven too, also while a closed conversation still keeps the old one.
 *
 * @param array $conversation ws_mail_conversations row
 * @return string
 */
function pg_support_request_address_now($conversation)
{
    $other = pg_support_request_address_other($conversation);

    return ($other && $other['follows']) ? $other['address'] : (string) ($conversation['customer_email'] ?? '');
}

/**
 * One conversation follows its account. A closed one waits until it opens
 * again: every write that opens one calls this after it.
 *
 * @param int $conversation_id
 * @return bool whether it took the new address
 */
function pg_support_request_address_follow($conversation_id)
{
    $row = db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $conversation_id . "'");

    if (!is_array($row) || !$row || ((string) $row['status'] === 'closed')) {
        return false;
    }

    $address = pg_support_request_address_now($row);

    if ($address === (string) $row['customer_email']) {
        return false;
    }

    db("UPDATE ws_mail_conversations SET customer_email = '" . e($address) . "'
        WHERE id = '" . (int) $row['id'] . "' AND user_id = '" . (int) $row['user_id'] . "' AND status <> 'closed'");

    // The card is drawn again where it is open.
    if (pg_schema_has('ws_messages', 'touched_at')) {
        db("UPDATE ws_messages SET touched_at = '" . time() . "' WHERE id = '" . (int) $row['message_id'] . "'");
    }

    return true;
}

/**
 * When an account's new address is proven, its support requests follow it
 * from an address that had been proven too.
 * Asks for the proof itself, so it may be called at any time.
 *
 * @param int $user_id
 * @return int how many took the address
 */
function pg_support_requests_follow_account($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !pg_support_request_address_ready() || !pg_email_account_proven($user_id)) {
        return 0;
    }

    $moved = 0;

    foreach ((array) db_values("SELECT id FROM ws_mail_conversations
        WHERE user_id = '" . $user_id . "' AND customer_email <> '' AND status <> 'closed' ORDER BY id") as $id) {
        $moved += pg_support_request_address_follow((int) $id) ? 1 : 0;
    }

    return $moved;
}

/**
 * The one line staff read at the reply box while the account has another
 * address and the answer still goes where the conversation says.
 *
 * @param array $conversation ws_mail_conversations row
 * @return string '' for none
 */
function pg_support_request_address_notice($conversation)
{
    $other = pg_support_request_address_other($conversation);

    if (!$other || $other['follows']) {
        return '';
    }

    return $other['proven']
        ? lang('The account has another e-mail address now. Answers to this request still go to the address above.')
        : lang('The account has another e-mail address now. Until that address is confirmed, answers go to the address above.');
}
