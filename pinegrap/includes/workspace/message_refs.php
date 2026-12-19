<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a message pointed at from another text: the tag <#message:N>.
 *
 * The tag is a reference, not an answer: it opens no discussion, wakes no
 * agent and tells nobody. Each reader sees it as their own rights allow: a
 * reader of the message's channel gets its sender, time, channel, kind and a
 * short text; anybody else only its number and "You cannot see this
 * message."; a message deleted, or deleted by the reader for themselves,
 * says it was deleted. The popup the screen opens on the tag reads the
 * message's own payload (ws_message_payloads()) behind the same right.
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
 * The line every agent's instructions carry: a question or an answer about a
 * picture, a file or an earlier message names it with its tag, so the person
 * reading sees which one it means (the tag opens it) instead of guessing at
 * "the picture above".
 *
 * @return string
 */
function ws_message_ref_agent_rule()
{
    return 'When you ask or answer about a picture, a file or an earlier message, point at it with its tag <#message:ID> (the message\'s id), never only with words such as "the picture above": the reader opens the message from the tag. It is a reference, not a reply: nobody is told by it.';
}

/**
 * The most characters of a referenced message's words its tag carries.
 */
const WS_MESSAGE_REF_TEXT = 140;

/**
 * The tag's words: the message's number. Pure.
 *
 * @param int $id
 * @return string
 */
function ws_message_ref_label($id)
{
    return lang(array('string' => 'Message #{var:1}', 'vars' => (int) $id));
}

/**
 * Words cut to a length on one line, with an ellipsis when cut. The length
 * counts letters as a reader sees them (grapheme clusters): a flag, a face
 * with its skin tone or a family joined by zero-width joiners is one letter
 * and is never cut in half. Pure.
 *
 * @param string $text
 * @param int    $length
 * @return string
 */
function ws_message_ref_cut($text, $length = WS_MESSAGE_REF_TEXT)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

    // A cluster is never longer than its code points, so a text that fits
    // by code points fits by letters too. Clusters ending in a zero-width
    // joiner are joined to the next: older PCRE builds (PHP 7.1) end a
    // cluster after the joiner and would split a family emoji.
    if ((mb_strlen($text) > $length) && preg_match_all('/(?:\X(?<=\x{200D}))*\X/u', $text, $letters) && (count($letters[0]) > $length)) {
        $text = rtrim(implode('', array_slice($letters[0], 0, $length - 1))) . '…';
    }

    return $text;
}

/**
 * Where a message was written, as its tag names it: a channel with its sign,
 * a discussion by the channel it is about, a direct message (whose row has
 * no name) and a mailbox as the inbox names them (ws_inbox_place()). Pure.
 *
 * @param array      $channel ws_channels row (kind, name)
 * @param array|null $parent  a discussion's channel (ws_thread_parent_channel())
 * @return string
 */
function ws_message_ref_place($channel, $parent = null)
{
    if (((string) ($channel['kind'] ?? '') === 'thread') && is_array($parent)) {
        $channel = $parent;
    }

    switch ((string) ($channel['kind'] ?? '')) {
        case 'direct':
            return lang('Direct message');
        case 'assistant':
            return lang('Assistant');
        case 'mailbox':
            return (string) ($channel['name'] ?? '');
    }

    return '#' . (string) ($channel['name'] ?? '');
}

/**
 * A text kept for other readers (a discussion's title, a task made of a
 * message) with each message tag replaced by its number: ws_plain_text()
 * would give the referenced words as its writer may read them, and the
 * readers of what is kept may not read that channel. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_message_refs_as_numbers($text)
{
    return (string) preg_replace_callback('/<#message:([0-9]{1,10})>/', function ($match) {
        return ws_message_ref_label((int) $match[1]);
    }, (string) $text);
}

/**
 * What a message tag looks like to one reader, built from what was read for
 * them. Pure: the reader's right is decided before (ws_message_refs_resolve()).
 *
 * @param int    $id
 * @param string $state shown (the reader reads its channel), hidden (they do
 *                      not), gone (deleted, or never there)
 * @param array  $info  for shown: channel_id, channel (its name), place
 *                      (ws_message_ref_place(), '#' and the name when
 *                      left out), sender, timestamp, kind, file_kind, poll,
 *                      text
 * @param string $base  the software directory's address, with its slash
 * @return array a ws_refs_resolve() entry; shown also carries message (what
 *               the popup heads with) and every state plain (the words of
 *               ws_plain_text())
 */
function ws_message_ref($id, $state, $info = array(), $base = '')
{
    $id = (int) $id;
    $label = ws_message_ref_label($id);
    $ref = array(
        'type'   => 'message',
        'id'     => $id,
        'label'  => $label,
        'url'    => '',
        'meta'   => '',
        'status' => '',
        'known'  => false,
        'icon'   => 'bi-chat-quote',
    );

    if ($state === 'gone') {
        $ref['meta'] = lang('This message was deleted.');
        $ref['icon'] = 'bi-x-circle';
        $ref['gone'] = true;
        $ref['plain'] = $label . ' (' . $ref['meta'] . ')';

        return $ref;
    }

    if ($state !== 'shown') {
        $ref['meta'] = lang('You cannot see this message.');
        $ref['plain'] = $label . ' (' . $ref['meta'] . ')';

        return $ref;
    }

    $channel = isset($info['place']) ? (string) $info['place'] : '#' . (string) ($info['channel'] ?? '');
    $sender = (string) ($info['sender'] ?? '');
    $timestamp = (int) ($info['timestamp'] ?? 0);
    $time = ($timestamp > 0) ? ws_time_label($timestamp) : '';
    $text = ws_message_ref_cut((string) ($info['text'] ?? ''));

    $ref['known'] = true;
    $ref['url'] = $base . 'workspace.php?channel=' . (int) ($info['channel_id'] ?? 0) . '&message=' . $id;
    $ref['meta'] = implode(' · ', array_filter(array($sender, $channel, $time), 'strlen'));
    $ref['message'] = array(
        'id'         => $id,
        'channel_id' => (int) ($info['channel_id'] ?? 0),
        'channel'    => (string) ($info['channel'] ?? ''),
        // Where it was written, as the meta line and the plain words say it.
        'place'      => $channel,
        'sender'     => $sender,
        'time'       => $time,
        'timestamp'  => $timestamp,
        'kind'       => (string) ($info['kind'] ?? 'message'),
        // image, video, audio, pdf or file for a message carrying one, '' for none.
        'file_kind'  => (string) ($info['file_kind'] ?? ''),
        'poll'       => !empty($info['poll']),
        'text'       => $text,
    );

    $who = ($sender !== '') ? lang(array('string' => '{var:1} in {var:2}', 'vars' => array($sender, $channel))) : $channel;
    $ref['plain'] = $label . ' (' . $who . (($text !== '') ? ': “' . $text . '”' : '') . ')';

    return $ref;
}

/**
 * The message tags of a set, for this reader: one query for the messages,
 * one for the people who wrote them, one for the ones the reader deleted for
 * themselves and one for polls, however many tags there are.
 *
 * The words of a referenced message have their own tags resolved for the
 * same reader; a message tag inside them is read as its number alone, so two
 * messages pointing at each other end there.
 *
 * @param array $viewer
 * @param int[] $ids
 * @return array "message:id" => ws_message_ref()
 */
function ws_message_refs_resolve($viewer, $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    $out = array();

    if (empty($ids)) {
        return $out;
    }

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $rows = array();

    foreach ((array) db_items("SELECT id, channel_id, sender_kind, sender_id, kind, body, file_id, file_name, deleted_at, created_at
        FROM ws_messages WHERE id IN (" . implode(',', $ids) . ")") as $row) {
        $rows[(int) $row['id']] = $row;
    }

    // Whether the reader reads each channel, and the name it is known by: a
    // discussion is named after the channel it is about.
    $channels = array();
    $shown = array();

    foreach ($rows as $id => $row) {
        $channel_id = (int) $row['channel_id'];

        if (!array_key_exists($channel_id, $channels)) {
            $channel = ws_channel($channel_id);
            $channels[$channel_id] = ($channel && ws_can_read_channel($viewer, $channel)) ? $channel : null;
        }

        if ($channels[$channel_id] && ((int) $row['deleted_at'] === 0)) {
            $shown[$id] = $row;
        }
    }

    $hidden = ws_message_hidden_ids((int) $viewer['id'], array_keys($shown));

    foreach (array_keys($hidden) as $id) {
        unset($shown[$id]);
    }

    // Its writer as the pinned bar names it: a person, an application, a
    // guest or the sender of an e-mail.
    list($people, $mail) = ws_message_rows_senders(array_values($shown));

    $polls = array();

    if (!empty($shown) && function_exists('ws_interact_ready') && ws_interact_ready()) {
        foreach ((array) db_values("SELECT message_id FROM ws_polls WHERE message_id IN (" . implode(',', array_keys($shown)) . ")") as $message_id) {
            $polls[(int) $message_id] = true;
        }
    }

    // The tags inside the referenced words, other message tags aside.
    $nested = array();
    $nested_messages = array();

    foreach ($shown as $row) {
        foreach (ws_tokens($row['body']) as $token) {
            if ($token['type'] === 'message') {
                $nested_messages[(int) $token['id']] = true;
            } else {
                $nested[] = $token;
            }
        }
    }

    $refs = empty($nested) ? array() : ws_refs_resolve($viewer, $nested);

    foreach (array_keys($nested_messages) as $id) {
        $refs['message:' . $id] = array('type' => 'message', 'id' => $id, 'label' => ws_message_ref_label($id), 'url' => '', 'meta' => '', 'status' => '', 'known' => false, 'icon' => 'bi-chat-quote');
    }

    foreach ($ids as $id) {
        $row = $rows[$id] ?? null;

        if (!$row || ((int) $row['deleted_at'] > 0) || isset($hidden[$id])) {
            // A message of a channel the reader cannot open stays unknown,
            // deleted or not: they learn nothing of it.
            $state = ($row && !$channels[(int) $row['channel_id']]) ? 'hidden' : 'gone';
            $out['message:' . $id] = ws_message_ref($id, $state);
            continue;
        }

        if (!isset($shown[$id])) {
            $out['message:' . $id] = ws_message_ref($id, 'hidden');
            continue;
        }

        $channel = $channels[(int) $row['channel_id']];
        $parent = ws_channel_is_thread($channel) ? ws_thread_parent_channel($channel) : null;
        $sender = ws_message_row_sender($row, $people, $mail);
        $text = ws_plain_line($viewer, (string) $row['body'], $refs);
        $file_kind = ((int) $row['file_id'] > 0) ? ws_file_kind($row['file_name']) : '';

        $out['message:' . $id] = ws_message_ref($id, 'shown', array(
            'channel_id' => (int) $row['channel_id'],
            'channel'    => (string) ($parent ? $parent['name'] : $channel['name']),
            'place'      => ws_message_ref_place($channel, $parent),
            'sender'     => $sender ? (string) $sender['name'] : '',
            'timestamp'  => (int) $row['created_at'],
            'kind'       => (string) $row['kind'],
            'file_kind'  => $file_kind,
            'poll'       => isset($polls[$id]),
            'text'       => ($text !== '') ? $text : (string) $row['file_name'],
        ), $base);
    }

    return $out;
}

/**
 * The referenced message as the channel draws it, for the tag's popup: the
 * same right as the tag (ws_message_refs_resolve()), then the message's own
 * payload (ws_message_payloads()), which the reader's deletion for
 * themselves also leaves out.
 *
 * @param array $viewer
 * @param int   $id
 * @return array ref (ws_message_ref()), message (the payload, null unless
 *               the reader may see it)
 */
function ws_message_ref_popup($viewer, $id)
{
    $id = (int) $id;
    $ref = ws_message_refs_resolve($viewer, array($id))['message:' . $id] ?? ws_message_ref($id, 'gone');

    if (empty($ref['known'])) {
        return array('ref' => $ref, 'message' => null);
    }

    $row = ws_message($id);
    $payload = $row ? ws_message_payloads($viewer, array($row)) : array();

    if (empty($payload) || !empty($payload[0]['deleted'])) {
        return array('ref' => ws_message_ref($id, 'gone'), 'message' => null);
    }

    return array('ref' => $ref, 'message' => $payload[0]);
}

/**
 * How the # list's Message kind looks for what is typed: nothing, the
 * latest; digits (with or without #, ws_ref_search_number()), by number;
 * anything else, by words. Pure.
 *
 * @param string $query
 * @return array by ('latest', 'number' or 'words'), number, words
 */
function ws_message_ref_search_ask($query)
{
    $query = trim((string) $query);
    $number = ws_ref_search_number($query);

    if ($query === '') {
        return array('by' => 'latest', 'number' => '', 'words' => '');
    }

    if ($number !== '') {
        return array('by' => 'number', 'number' => $number, 'words' => '');
    }

    return array('by' => 'words', 'number' => '', 'words' => $query);
}

/**
 * The condition of a message whose number starts with the digits; '' for
 * anything but digits. Pure.
 *
 * @param string $number
 * @return string
 */
function ws_message_ref_search_prefix_sql($number)
{
    $number = (string) $number;

    return preg_match('/^[0-9]{1,20}$/', $number) ? "CAST(id AS CHAR) LIKE '" . $number . "%'" : '';
}

/**
 * The rows of the Message kind: the messages the tag shows this reader
 * (ws_message_refs_resolve()), in the order they were found, each once, as
 * the tag's own `message`. A hidden, deleted or system one is left out. Pure.
 *
 * @param array $refs "message:id" => ws_message_ref()
 * @param int[] $ids  in the order found
 * @param int   $limit
 * @return array[]
 */
function ws_message_ref_search_rows($refs, $ids, $limit)
{
    $out = array();
    $seen = array();

    foreach ((array) $ids as $id) {
        $id = (int) $id;
        $ref = $refs['message:' . $id] ?? null;

        // A system line ("… joined the channel") is no message to point at:
        // Copy as reference is not offered on it either.
        if (isset($seen[$id]) || !$ref || empty($ref['known']) || empty($ref['message'])
            || ((string) ($ref['message']['kind'] ?? '') === 'system')) {
            continue;
        }

        $seen[$id] = true;
        $out[] = $ref['message'];

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * The # list's Message kind in a channel's or discussion's box: by number,
 * the message with that number, then the channel's messages whose number
 * starts with it; by words, the channel's search (ws_message_search()); with
 * nothing typed, the channel's ten latest. Only what the reader may read:
 * the box's channel first, then every row behind the tag's own right.
 *
 * @param array  $viewer
 * @param string $query
 * @param int    $channel_id
 * @return array[] rows shaped as the `message` of ws_message_refs_resolve()
 */
function ws_message_ref_search($viewer, $query, $channel_id)
{
    $channel_id = (int) $channel_id;
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return array();
    }

    $ask = ws_message_ref_search_ask($query);
    $ids = array();
    $limit = 8;

    if ($ask['by'] === 'latest') {
        $limit = 10;
        $ids = (array) db_values("SELECT id FROM ws_messages
            WHERE channel_id = " . $channel_id . " AND deleted_at = 0 AND kind <> 'system'
            ORDER BY id DESC LIMIT 10");
    } elseif ($ask['by'] === 'number') {
        $ids[] = (int) $ask['number'];

        foreach ((array) db_values("SELECT id FROM ws_messages
            WHERE channel_id = " . $channel_id . " AND deleted_at = 0 AND kind <> 'system' AND " . ws_message_ref_search_prefix_sql($ask['number']) . "
            ORDER BY id DESC LIMIT 20") as $id) {
            $ids[] = (int) $id;
        }
    } else {
        foreach (ws_message_search($viewer, $ask['words'], $channel_id) as $message) {
            $ids[] = (int) $message['id'];

            if (count($ids) >= $limit) {
                break;
            }
        }
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    return empty($ids) ? array() : ws_message_ref_search_rows(ws_message_refs_resolve($viewer, $ids), $ids, $limit);
}

/**
 * The texts of the message tag in workspace.js and workspace_editor.js: its
 * card, Copy as reference, the chip a pasted reference becomes and the #
 * list's Message kind.
 *
 * @return array key => text
 */
function ws_message_ref_js_strings()
{
    return array(
        'mr_title' => lang('Referenced message'),
        'mr_go'    => lang('Go to the message'),
        'mr_copy'  => lang('Copy as reference'),
        // The chip's words, as ws_message_ref_label() writes them.
        'mr_label' => ws_js_template('Message #{var:1}', 1),
        // The # list's Message kind (ws_message_ref_search()).
        'mr_kind'  => lang('Message'),
        'mr_poll'  => ws_js_template('Poll: {var:1}', 1),
        'mr_key_go' => lang('to go to the message'),
        // A recent pick's time said again (hashMessageWhen()), as
        // ws_time_label() says the day before.
        'mr_yesterday' => lang('Yesterday'),
    );
}
