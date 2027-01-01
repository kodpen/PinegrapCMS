<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: who of a sent mail's recipients did not get it. The mail stays
 * "sent"; one line under it names those the mail server refused, with the
 * server's reason cut short (the Site Log keeps the whole of it), and its
 * writer is told once.
 *
 * Kept in ws_mail_items.send_error, which holds the queue's reason on a mail
 * that failed and nothing else on one that was sent, as
 * {"missed":[["t0","550 No such user"],["b1",""]]}: t, c or b for To, Cc or
 * Bcc and the place in that list. The addresses stay in their own columns,
 * where a personal data request finds them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The queue's handler name of who missed a mail (pg_mail_outcome_handlers()). */
define('WS_MAIL_MISSED_HANDLER', 'workspace_mail_missed');

/** The most characters of the server's reason kept for one recipient. */
define('WS_MAIL_MISSED_REASON', 200);

/** What ws_mail_items.send_error holds, in characters. */
define('WS_MAIL_MISSED_MAX', 500);

/**
 * A mail's recipients by their place: t0, t1 … To, c0 … Cc, b0 … Bcc. Pure.
 *
 * @param array $item ws_mail_items row
 * @return string[] place => address
 */
function ws_mail_missed_places($item)
{
    $places = array();

    foreach (array('t' => 'to_list', 'c' => 'cc_list', 'b' => 'bcc_list') as $list => $column) {
        foreach (ws_mail_send_addresses((string) ($item[$column] ?? '')) as $index => $address) {
            $places[$list . $index] = $address;
        }
    }

    return $places;
}

/**
 * Who missed a sent mail as its record keeps it. Pure.
 *
 * @param array $item ws_mail_items row
 * @return string[]|null place => reason; null when nobody ever did
 */
function ws_mail_missed_kept($item)
{
    if (((string) ($item['send_state'] ?? '')) !== 'sent') {
        return null;
    }

    $kept = json_decode((string) ($item['send_error'] ?? ''), true);

    if (!is_array($kept) || !is_array($kept['missed'] ?? null)) {
        return null;
    }

    $missed = array();

    foreach ($kept['missed'] as $entry) {
        if (is_array($entry) && is_string($entry[0] ?? null)) {
            $missed[$entry[0]] = is_string($entry[1] ?? null) ? $entry[1] : '';
        }
    }

    return $missed;
}

/**
 * The text ws_mail_missed_kept() reads, inside WS_MAIL_MISSED_MAX: each
 * reason is on one line, without the addresses in it, and as long as the room
 * allows; one that is not UTF-8 is left out. Pure.
 *
 * @param string[] $missed place => reason
 * @return string
 */
function ws_mail_missed_text(array $missed)
{
    foreach ($missed as $place => $reason) {
        $reason = (string) preg_replace('/<?[^\s<>@:;,]+@[^\s<>@:;,]+>?:?/u', '', (string) $reason);
        $missed[$place] = trim((string) preg_replace('/\s+/u', ' ', $reason));
    }

    $room = WS_MAIL_MISSED_REASON;

    do {
        $entries = array();

        foreach ($missed as $place => $reason) {
            $entries[] = array((string) $place, (mb_strlen($reason) > $room) ? (($room > 1) ? rtrim(mb_substr($reason, 0, $room - 1)) . '…' : '') : $reason);
        }

        $text = (string) json_encode(array('missed' => $entries), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $room = ($room > 20) ? $room - 10 : $room - 1;
    } while ((mb_strlen($text) > WS_MAIL_MISSED_MAX) && ($room >= 0));

    return $text;
}

/**
 * What a mail's record becomes when the queue says who missed it: one who has
 * it by now leaves the line, one who does not joins it. Pure.
 *
 * @param array    $item   ws_mail_items row
 * @param string[] $missed address => reason
 * @param string[] $got    addresses
 * @return array|null text for send_error, notify (the first time only); null
 *                    when nothing changes
 */
function ws_mail_missed_change($item, array $missed, array $got)
{
    if (((string) ($item['direction'] ?? '') !== 'out') || ((string) ($item['send_state'] ?? '') !== 'sent')) {
        return null;
    }

    $one = function ($address) {
        return strtolower(pg_email_one_spelling(trim((string) $address)));
    };
    $before = ws_mail_missed_kept($item);
    $now = (array) $before;
    $places = array_reverse(ws_mail_missed_places($item), true);
    $place_of = array_flip($places);

    foreach ($got as $address) {
        unset($now[$place_of[$one($address)] ?? '']);
    }

    foreach ($missed as $address => $reason) {
        if (isset($place_of[$one($address)])) {
            $now[$place_of[$one($address)]] = (string) $reason;
        }
    }

    if (($now === (array) $before) || (($before === null) && !$now)) {
        return null;
    }

    // In the order the mail names them.
    $now = array_replace(array_intersect_key(array_reverse($places, true), $now), $now);

    return array('text' => ws_mail_missed_text($now), 'notify' => ($before === null));
}

/**
 * The queue's handler (pg_mail_outcome_handlers()) of who did not get a mail
 * that was sent: writes them on the mail and tells its writer, once for the
 * mail however many attempts follow. Loads the Workspace itself, as
 * ws_mail_send_outcome() does.
 *
 * @param int      $outbox_id
 * @param string   $ref    ws_mail_send_ref()
 * @param string[] $missed address => reason
 * @param string[] $got    the addresses that have it
 */
function ws_mail_send_missed($outbox_id, $ref, array $missed, array $got)
{
    if (!function_exists('ws_mail_box')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }

    $id = ws_mail_send_ref_parse($ref)['item'];

    if (($id <= 0) || !ws_mail_send_ready()) {
        return;
    }

    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . (int) $id . "'");
    $change = is_array($item) ? ws_mail_missed_change($item, $missed, $got) : null;

    if (!$change) {
        return;
    }

    // Written only over what it was read as: two attempts at once tell the
    // writer once.
    db("UPDATE ws_mail_items SET send_error = '" . e($change['text']) . "'
        WHERE id = '" . (int) $item['id'] . "' AND send_state = 'sent' AND send_error = '" . e((string) $item['send_error']) . "'");

    if ((mysqli_affected_rows(db::$con) <= 0) || ((int) $item['message_id'] <= 0)) {
        return;
    }

    ws_message_touch((int) $item['message_id']);

    if ($change['notify'] && ((int) $item['user_id'] > 0)) {
        ws_notify_reader((int) $item['user_id'], 'mail_unsent', array(
            'channel_id' => (int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . (int) $item['message_id'] . "'"),
            'message_id' => (int) $item['message_id'],
            'actor_id'   => 0,
        ));
    }
}

/**
 * Whether the reader wrote the mail. An address in Bcc is named to its writer
 * alone. Pure.
 *
 * @param array    $item      ws_mail_items row
 * @param int|null $reader_id null for the item's own reader_id, which the
 *                            message, the E-mails screen and the API set;
 *                            without it nobody is the writer
 * @return bool
 */
function ws_mail_missed_is_writer($item, $reader_id = null)
{
    $reader_id = (int) (($reader_id === null) ? ($item['reader_id'] ?? 0) : $reader_id);

    return ($reader_id > 0) && ($reader_id === (int) ($item['user_id'] ?? 0));
}

/**
 * Who did not get a sent mail, as this reader may see it. Pure.
 *
 * @param array    $item      ws_mail_items row
 * @param int|null $reader_id ws_mail_missed_is_writer()
 * @return array[] address, reason
 */
function ws_mail_missed_seen($item, $reader_id = null)
{
    $missed = ws_mail_missed_kept($item);

    if (!$missed) {
        return array();
    }

    $places = ws_mail_missed_places($item);
    $writer = ws_mail_missed_is_writer($item, $reader_id);
    $seen = array();

    foreach ($missed as $place => $reason) {
        if (isset($places[$place]) && ($writer || ($place[0] !== 'b'))) {
            $seen[] = array('address' => $places[$place], 'reason' => $reason);
        }
    }

    return $seen;
}

/**
 * What this reader is told of who did not get a sent mail: "Not delivered to
 * a@x.test (550 No such user), b@x.test."; '' when everybody they may see has
 * it. Not escaped.
 *
 * @param array    $item      ws_mail_items row
 * @param int|null $reader_id ws_mail_missed_is_writer()
 * @return string
 */
function ws_mail_missed_line_text($item, $reader_id = null)
{
    $names = array_map(function ($one) {
        return $one['address'] . (($one['reason'] !== '') ? ' (' . $one['reason'] . ')' : '');
    }, ws_mail_missed_seen($item, $reader_id));

    return $names ? lang(array('string' => 'Not delivered to {var:1}.', 'vars' => implode(', ', $names))) : '';
}

/**
 * ws_mail_missed_line_text() as the line under the mail.
 *
 * @param array $item ws_mail_items row, with reader_id
 * @return string HTML
 */
function ws_mail_missed_line_html($item)
{
    $text = ws_mail_missed_line_text($item);

    return ($text !== '') ? '<div class="ws-card-warn"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span class="text-break">'
        . h($text) . '</span></div>' : '';
}

/**
 * The reason a mail was not sent, without an address in Bcc the server named
 * in it, but for the writer. Pure.
 *
 * @param array $item ws_mail_items row, with reader_id
 * @return string
 */
function ws_mail_missed_reason_shown($item)
{
    $reason = trim((string) ($item['send_error'] ?? ''));

    if (($reason === '') || (trim((string) ($item['bcc_list'] ?? '')) === '') || ws_mail_missed_is_writer($item)) {
        return $reason;
    }

    // Every address in both its spellings: true for one in To or Cc.
    $open = array();

    foreach (ws_mail_missed_places($item) as $place => $address) {
        foreach (array($address, pg_email_one_spelling($address)) as $spelling) {
            $key = strtolower($spelling);
            $open[$key] = !empty($open[$key]) || ($place[0] !== 'b');
        }
    }

    if (!$open) {
        return $reason;
    }

    // One pass, the longest first: an address may end like another one.
    $addresses = array_map('strval', array_keys($open));
    usort($addresses, function ($a, $b) {
        return strlen($b) - strlen($a);
    });
    $whole = (mb_strlen((string) $item['send_error'], 'UTF-8') < WS_MAIL_MISSED_MAX);
    $reason = preg_replace_callback('/' . implode('|', array_map(function ($address) {
        return preg_quote($address, '/');
    }, $addresses)) . '/i', function ($match) use ($open) {
        return $open[strtolower($match[0])] ? $match[0] : '…';
    }, $reason);

    if ($whole) {
        return $reason;
    }

    // A reason cut to the column may end inside an address.
    foreach ($addresses as $address) {
        for ($length = strlen($address) - 1; !$open[$address] && ($length > 0); $length--) {
            if (preg_match('/(?<![a-z0-9._%+-])' . preg_quote(substr($address, 0, $length), '/') . '$/iD', $reason)) {
                return substr($reason, 0, -$length) . '…';
            }
        }
    }

    return $reason;
}
