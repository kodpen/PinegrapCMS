<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site chat card: how many visitors wait for an answer, and the open
 * site chats with their last line and how long the visitor has waited
 * since it. The chats are the person's own chat list
 * (pg_chat_conversation_list() in chat.php: the chats addressed to them,
 * every site chat for an administrator), so the card shows nobody a chat
 * the Chat screen does not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/chat.php');

/**
 * How many open chats the card lists.
 */
if (!defined('PG_DASHBOARD_V2_CHATS_ROWS')) {
    define('PG_DASHBOARD_V2_CHATS_ROWS', 5);
}

/**
 * From how many seconds of waiting the wait takes the warning tone.
 */
if (!defined('PG_DASHBOARD_V2_CHATS_WARN')) {
    define('PG_DASHBOARD_V2_CHATS_WARN', 120);
}

/**
 * Whether a chat's last line is the visitor's: written by the visitor's
 * bubble, or by the signed-in member who started the chat. A staff answer
 * or a system line (a closed chat's note) is not. Pure.
 *
 * @param array $last sender_kind, sender_user_id, initiator_user_id
 * @return bool
 */
function pg_dashboard_v2_chat_waiting($last)
{
    $kind = (string) ($last['sender_kind'] ?? '');

    if ($kind === 'visitor') {
        return true;
    }

    $initiator = (int) ($last['initiator_user_id'] ?? 0);

    return ($kind === 'user') && ($initiator > 0) && ((int) ($last['sender_user_id'] ?? 0) === $initiator);
}

/**
 * How long a visitor has waited, short: "Just now", "4 min", "2 h", "3 d".
 * Pure.
 *
 * @param int $seconds
 * @return string
 */
function pg_dashboard_v2_chat_wait($seconds)
{
    $seconds = max(0, (int) $seconds);

    if ($seconds < 60) {
        return lang('Just now');
    }

    if ($seconds < 3600) {
        return lang(array('string' => '{var:1} min', 'vars' => (string) floor($seconds / 60)));
    }

    if ($seconds < 86400) {
        return lang(array('string' => '{var:1} h', 'vars' => (string) floor($seconds / 3600)));
    }

    return lang(array('string' => '{var:1} d', 'vars' => (string) floor($seconds / 86400)));
}

/**
 * The last line of each chat a person wrote (the thread's own offline note
 * is no answer): who wrote it and when, with who started the
 * chat and the name they gave (the list hands out a title, "Visitor #12"
 * for a guest). One read of at most the chat list's fifty ids.
 *
 * @param int[] $ids chat_conversations ids
 * @return array id => sender_kind, sender_user_id, initiator_user_id,
 *               party_name, created_at
 */
function pg_dashboard_v2_chat_lasts($ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    $lasts = array();

    if (!$ids) {
        return $lasts;
    }

    $rows = db_items(
        "SELECT c.id, c.initiator_user_id, c.party_name, m.sender_kind, m.sender_user_id, m.created_at
        FROM chat_conversations c
        LEFT JOIN chat_messages m ON m.id = (
            SELECT MAX(l.id) FROM chat_messages l
            WHERE (l.conversation_id = c.id) AND (l.sender_kind <> 'system'))
        WHERE c.id IN (" . implode(', ', $ids) . ")");

    foreach ((array) $rows as $row) {
        $lasts[(int) $row['id']] = $row;
    }

    return $lasts;
}

/**
 * The card's data: the open site chats of the person's list (a chat they
 * started themselves left out), those whose last line is the visitor's
 * counted as waiting; a row a chat, the waiting ones first, the longest
 * wait first, then the others by their last line, at most
 * PG_DASHBOARD_V2_CHATS_ROWS. Pure.
 *
 * @param array[] $conversations pg_chat_conversation_list()
 * @param array   $lasts         pg_dashboard_v2_chat_lasts()
 * @param int     $me            the viewer's user id
 * @param int     $now
 * @param string  $base          the panel's address, ending in /
 * @return array waiting, open, rows
 */
function pg_dashboard_v2_chats_view($conversations, $lasts, $me, $now, $base)
{
    $waiting = array();
    $answered = array();

    foreach ((array) $conversations as $chat) {
        $id = (int) $chat['id'];

        if (($chat['channel'] !== 'site') || ($chat['status'] !== 'open')) {
            continue;
        }

        $last = isset($lasts[$id]) ? $lasts[$id] : array();

        // A member's own chat with the site, seen from their side.
        if (((int) $me > 0) && ((int) ($last['initiator_user_id'] ?? 0) === (int) $me)) {
            continue;
        }

        $since = (int) ($last['created_at'] ?? 0) ?: (int) $chat['last_message_at'];
        $path = (string) parse_url((string) $chat['page_url'], PHP_URL_PATH);
        $name = trim((string) ($last['party_name'] ?? ''));
        $name = ($name !== '') ? $name : lang('Visitor');
        $row = array(
            'text' => ($path !== '') ? lang(array('string' => '{var:1} on {var:2}', 'vars' => array($name, $path))) : $name,
            'meta' => mb_substr(trim((string) $chat['preview']), 0, 120),
            'url'  => $base . 'conversations.php?chat=' . $id,
            'at'   => $since,
        );

        if (pg_dashboard_v2_chat_waiting($last)) {
            $wait = max(0, (int) $now - $since);
            $row['note'] = pg_dashboard_v2_chat_wait($wait);
            $row['tone'] = ($wait >= PG_DASHBOARD_V2_CHATS_WARN) ? 'warn' : '';
            $waiting[] = $row;
        } else {
            $row['note'] = lang('Answered');
            $row['tone'] = 'good';
            $answered[] = $row;
        }
    }

    usort($waiting, function ($a, $b) {
        return $a['at'] <=> $b['at'];
    });
    usort($answered, function ($a, $b) {
        return $b['at'] <=> $a['at'];
    });

    $rows = array();

    foreach (array_slice(array_merge($waiting, $answered), 0, PG_DASHBOARD_V2_CHATS_ROWS) as $row) {
        unset($row['at']);
        $rows[] = $row;
    }

    return array(
        'waiting' => count($waiting),
        'open'    => count($waiting) + count($answered),
        'rows'    => $rows,
    );
}

function pg_dashboard_v2_card_chats($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('chats', $user)) {
        return array('status' => 'denied');
    }

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $list = pg_chat_conversation_list();
    $view = pg_dashboard_v2_chats_view($list, pg_dashboard_v2_chat_lasts(array_column($list, 'id')), (int) $user['id'], time(), $base);
    $waiting = $view['waiting'];
    $open = $view['open'];

    return array('status' => 'success', 'data' => array(
        'figure' => pg_format_number($waiting, 0),
        'sub'    => lang(array('string' => 'visitor{suffix:1} wait{suffix:2} for an answer', 'suffix' => array(($waiting == 1) ? '' : 's', ($waiting == 1) ? 's' : ''))),
        'rows'   => $view['rows'],
        'none'   => lang('No open chats.'),
        'note'   => ($open > 0) ? lang(array('string' => '{var:1} open chat{suffix:1}', 'vars' => pg_format_number($open, 0), 'suffix' => ($open == 1) ? '' : 's')) : '',
        'url'    => $base . 'conversations.php',
        'link'   => lang('Chat'),
    ));
}
