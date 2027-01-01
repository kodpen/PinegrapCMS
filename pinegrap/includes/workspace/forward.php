<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - messages chosen together: an answer to several of them, and a
 * forward of them to another channel or into a note.
 *
 * An answer names its first message as its parent, as a single answer does;
 * the others it answers are kept in ws_message_quotes, in their order.
 *
 * A forward is a message of its own in the channel it goes to, with a copy
 * of each message it carries in ws_message_forwards: its words as they were,
 * who wrote them, when, and where. The copy is what is shown, so a message
 * changed or deleted later, or a channel the reader cannot open, does not
 * change what was forwarded; the way back to the original is offered only to
 * somebody who can read it. A file goes as its name: its folder belongs to
 * the channel it was written in.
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
 * The most messages chosen together.
 */
define('WS_FORWARD_MAX', 20);

/**
 * The most copies one forward carries, those of a forward sent on included:
 * 20 chosen, one of them a full forward with words of its own.
 */
define('WS_FORWARD_COPIES_MAX', 40);

/**
 * Has the database the answers to several and the forwards (2026.4.5,
 * 5.87)?
 *
 * @return bool
 */
function ws_forwards_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('ws_message_quotes', 'quoted_id')
            && waf_table_has_column('ws_message_forwards', 'source_message_id');
    }

    return $ready;
}

/**
 * Chosen message ids with every file of the groups they belong to, in the
 * order chosen (ws_file_group_expand_ids()); one more than WS_FORWARD_MAX at
 * most, so a choice too large is still refused.
 *
 * @param int[] $ids
 * @return int[]
 */
function ws_forward_pick_groups($ids)
{
    if (empty($ids) || !ws_file_group_ready() || (count($ids) > WS_FORWARD_MAX)) {
        return $ids;
    }

    $heads = array();
    $groups = array();

    foreach ((array) db_items("SELECT id, file_group FROM ws_messages WHERE id IN (" . implode(',', array_map('intval', $ids)) . ") AND file_group > 0") as $row) {
        $heads[(int) $row['id']] = (int) $row['file_group'];
    }

    foreach (array_unique(array_values($heads)) as $head) {
        $groups[$head] = ws_file_group_ids($head);
    }

    return ws_file_group_expand_ids($ids, $groups, $heads, WS_FORWARD_MAX + 1);
}

/**
 * The messages chosen, as they may be answered or forwarded: of one channel
 * the person reads, not deleted, written by a person or an application,
 * oldest first.
 *
 * @param array $viewer
 * @param int[] $message_ids
 * @return array ok, error, rows, channel
 */
function ws_forward_pick($viewer, $message_ids)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'rows' => array(), 'channel' => null);
    };

    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));

    if (empty($ids)) {
        return $fail(lang('Choose the messages first.'));
    }

    // A group of files goes whole, whichever of its files was chosen.
    $ids = ws_forward_pick_groups($ids);

    if (count($ids) > WS_FORWARD_MAX) {
        return $fail(lang(array('string' => 'At most {var:1} messages can be chosen together.', 'vars' => WS_FORWARD_MAX)));
    }

    $rows = (array) db_items("SELECT * FROM ws_messages WHERE id IN (" . implode(',', $ids) . ") ORDER BY id");

    if (count($rows) !== count($ids)) {
        return $fail(lang('That message could not be found.'));
    }

    $channel_id = (int) $rows[0]['channel_id'];

    foreach ($rows as $row) {
        if (((int) $row['channel_id'] !== $channel_id) || ((int) $row['deleted_at'] > 0)
            || !in_array($row['sender_kind'], array('user', 'app', 'guest'), true)
            || !in_array($row['kind'], array('message', 'note', 'decision'), true)) {
            return $fail(lang('Only messages of one channel, written by people, can be chosen together.'));
        }
    }

    $channel = ws_channel($channel_id);

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return $fail(lang('That message could not be found.'));
    }

    return array('ok' => true, 'error' => '', 'rows' => $rows, 'channel' => $channel);
}

/**
 * The copies a forward of these messages carries, in their order, each as a
 * ws_message_forwards row: the message itself when it has words or a file,
 * then the copies it carries when it is a forward too, as they are kept
 * there. Without them a forward sent on arrived with nothing in it. Pure.
 *
 * @param array[] $rows    ws_messages rows (ws_forward_pick())
 * @param array[] $carried message id => its ws_message_forwards rows
 * @return array[] source_message_id, source_channel_id, source_sender_kind,
 *                 source_sender_id, source_created_at, body, file_name
 */
function ws_forward_copies($rows, $carried)
{
    $keys = array_flip(array('source_message_id', 'source_channel_id', 'source_sender_kind', 'source_sender_id', 'source_created_at', 'body', 'file_name'));
    $out = array();

    foreach ((array) $rows as $row) {
        $inner = (array) ($carried[(int) $row['id']] ?? array());

        if (empty($inner) || (trim((string) $row['body']) !== '') || ((string) $row['file_name'] !== '')) {
            $out[] = array(
                'source_message_id'  => (int) $row['id'],
                'source_channel_id'  => (int) $row['channel_id'],
                'source_sender_kind' => (string) $row['sender_kind'],
                'source_sender_id'   => (int) $row['sender_id'],
                'source_created_at'  => (int) $row['created_at'],
                'body'               => (string) $row['body'],
                'file_name'          => (string) $row['file_name'],
            );
        }

        foreach ($inner as $copy) {
            $out[] = array_intersect_key($copy, $keys);
        }
    }

    return $out;
}

/**
 * The copies each of these messages carries, as they are kept.
 *
 * @param array[] $rows ws_messages rows
 * @return array[] message id => ws_message_forwards rows, in their order
 */
function ws_forward_carried($rows)
{
    $ids = array_map(function ($row) { return (int) $row['id']; }, (array) $rows);
    $out = array();

    if (empty($ids)) {
        return $out;
    }

    foreach ((array) db_items("SELECT * FROM ws_message_forwards WHERE message_id IN (" . implode(',', $ids) . ") ORDER BY message_id, position") as $row) {
        $out[(int) $row['message_id']][] = $row;
    }

    return $out;
}

/**
 * Keeps the other messages an answer answers.
 *
 * @param int   $message_id
 * @param int[] $quoted_ids in their order
 */
function ws_message_quotes_store($message_id, $quoted_ids)
{
    if (!ws_forwards_ready()) {
        return;
    }

    $position = 0;

    foreach (array_values(array_unique(array_filter(array_map('intval', (array) $quoted_ids)))) as $quoted_id) {
        if ($quoted_id === (int) $message_id) {
            continue;
        }

        db("INSERT IGNORE INTO ws_message_quotes (message_id, quoted_id, position)
            VALUES ('" . (int) $message_id . "', '" . $quoted_id . "', '" . (++$position) . "')");
    }
}

/**
 * A message deleted for everyone takes what it carried with it: the copies
 * of a forward, which hold other people's words in full, and the list of the
 * messages an answer answered. ws_message_delete() empties its text only.
 *
 * @param int $message_id
 */
function ws_forward_message_deleted($message_id)
{
    if (!ws_forwards_ready()) {
        return;
    }

    db("DELETE FROM ws_message_forwards WHERE message_id = '" . (int) $message_id . "'");
    db("DELETE FROM ws_message_quotes WHERE message_id = '" . (int) $message_id . "'");
}

/**
 * The other messages each of these answers, for the screen: who wrote them
 * and their first words, a file's name for a file alone, and for a forward
 * without words what it carries, as quoteText() in workspace.js says it.
 *
 * @param array $viewer
 * @param int[] $message_ids
 * @return array message id => [id, sender, text, deleted]
 */
function ws_message_quotes_map($viewer, $message_ids)
{
    $message_ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));

    if (empty($message_ids) || !ws_forwards_ready()) {
        return array();
    }

    $links = (array) db_items("SELECT q.message_id, q.quoted_id, m.body, m.sender_kind, m.sender_id, m.created_at, m.deleted_at, m.file_name
        FROM ws_message_quotes q
        LEFT JOIN ws_messages m ON m.id = q.quoted_id
        WHERE q.message_id IN (" . implode(',', $message_ids) . ")
        ORDER BY q.message_id, q.position");

    if (empty($links)) {
        return array();
    }

    $people = ws_people(array_map(function ($row) { return ($row['sender_kind'] === 'user') ? (int) $row['sender_id'] : 0; }, $links));
    $answers = ws_forward_answers(array_column($links, 'quoted_id'));
    $out = array();
    $wordless = array();

    foreach ($links as $row) {
        $deleted = ($row['body'] === null) || ((int) $row['deleted_at'] > 0);
        $words = ws_forward_words($answers, $row['quoted_id'], $row['sender_kind'], $row['sender_id'], $row['body'], $people, $row['created_at']);
        $sender = $words['sender'];
        $text = $deleted ? '' : ws_forward_quote_text(ws_plain_line($viewer, $words['text']), $row['file_name']);

        if (!$deleted && ($text === '')) {
            $wordless[] = (int) $row['quoted_id'];
        }

        $out[(int) $row['message_id']][] = array(
            'id'      => (int) $row['quoted_id'],
            'sender'  => $sender ? (string) $sender['name'] : '',
            'text'    => $text,
            'deleted' => $deleted,
        );
    }

    if (empty($wordless)) {
        return $out;
    }

    // The cards as this reader is shown them: the quote says no more.
    $cards = ws_message_forwards_map($viewer, $wordless);

    foreach ($out as $message_id => $quotes) {
        foreach ($quotes as $index => $quote) {
            if (!$quote['deleted'] && ($quote['text'] === '')) {
                $out[$message_id][$index]['text'] = ws_forward_quote_cards($cards[$quote['id']] ?? array());
            }
        }
    }

    return $out;
}

/**
 * What a quote says of a message: its words cut to a line, or for a file
 * alone its name, "Voice message" for a recording, as quoteText() in
 * workspace.js. Pure but for lang().
 *
 * @param string $line      the words on one line
 * @param string $file_name '' for none
 * @return string
 */
function ws_forward_quote_text($line, $file_name)
{
    $line = trim((string) $line);
    $file_name = (string) $file_name;

    if ($line !== '') {
        return (mb_strlen($line) > 90) ? rtrim(mb_substr($line, 0, 89)) . '…' : $line;
    }

    return (preg_match('/^voice-/i', $file_name) && (ws_file_kind($file_name) === 'audio')) ? lang('Voice message') : $file_name;
}

/**
 * The words of a forwarded copy on one line, with no more in them than its
 * card draws: a tag reads as the label it has there (a message pointed at is
 * its number, without its words), and a guest's words are read from the
 * guest's own drawing, which names a record by its kind alone.
 *
 * @param string $kind user | app | guest
 * @param string $text
 * @param array  $refs ws_refs_resolve() for the reader
 * @return string
 */
function ws_forward_quote_line($kind, $text, $refs)
{
    if (($kind === 'guest') && function_exists('ws_guest_render')) {
        $words = preg_replace('#<(?:br|/?(?:div|p|li|ul|ol|blockquote|pre|table|tr|td|th|h[1-6]))\b[^>]*>#i', ' ', ws_guest_render((string) $text));
        $words = html_entity_decode(strip_tags((string) $words), ENT_QUOTES, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $words));
    }

    $labels = array_map(function ($ref) {
        unset($ref['plain']);

        return $ref;
    }, (array) $refs);

    return ws_plain_line(array(), (string) $text, $labels);
}

/**
 * What a forward without words of its own is quoted with: the first card
 * that says something. Pure.
 *
 * @param array[] $cards ws_message_forwards_map() cards of one message
 * @return string
 */
function ws_forward_quote_cards($cards)
{
    foreach ((array) $cards as $card) {
        if ((string) ($card['quote'] ?? '') !== '') {
            return (string) $card['quote'];
        }
    }

    return '';
}

/**
 * The options a forward's message is checked and written with: how many it
 * carries, the application that writes it, and the OAuth client a person's
 * message came through (via_client_id). Pure.
 *
 * @param int   $count   the messages it carries
 * @param array $options app_id, via_client_id
 * @return array for ws_message_send_check() and ws_message_send()
 */
function ws_forward_send_options($count, $options)
{
    return array(
        'forwards'      => (int) $count,
        'app_id'        => (int) ($options['app_id'] ?? 0),
        'via_client_id' => (int) ($options['via_client_id'] ?? 0),
    );
}

/**
 * What a forward of too many copies is refused with.
 *
 * @return string
 */
function ws_forward_copies_refusal()
{
    return lang(array('string' => 'A forward carries at most {var:1} messages, with the ones inside forwarded messages counted.', 'vars' => WS_FORWARD_COPIES_MAX));
}

/**
 * Everything a forward to a channel is checked against before anything is
 * written, shared by the panel and the external API (its dry run included):
 * the messages, the channel they go to and the words above them.
 *
 * @param array  $viewer
 * @param int[]  $message_ids
 * @param array  $target  the channel it goes to
 * @param string $comment
 * @param array  $options app_id: the application it is written as, 0 for the person
 * @return array ok, error, field (message_ids | channel | text), rows, copies (ws_forward_copies()), channel (the one they come from)
 */
function ws_forward_to_channel_check($viewer, $message_ids, $target, $comment = '', $options = array())
{
    $fail = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'rows' => array(), 'copies' => array(), 'channel' => null);
    };

    if (!ws_forwards_ready()) {
        return $fail(lang('The workspace is not installed yet: the database has to be updated first.'), '');
    }

    $picked = ws_forward_pick($viewer, $message_ids);

    if (!$picked['ok']) {
        return $fail($picked['error'], 'message_ids');
    }

    $copies = ws_forward_copies($picked['rows'], ws_forward_carried($picked['rows']));

    if (count($copies) > WS_FORWARD_COPIES_MAX) {
        return $fail(ws_forward_copies_refusal(), 'message_ids');
    }

    if (!is_array($target) || !ws_can_post_channel($viewer, $target) || ((int) $target['archived_at'] > 0)) {
        return $fail(lang('Choose a channel you can write in.'), 'channel');
    }

    // A talk with an assistant takes the person's own lines only.
    if ((string) $target['kind'] === 'assistant') {
        return $fail(lang('A talk with an assistant takes messages only.'), 'channel');
    }

    // What the team says to each other is not carried into a room a guest
    // reads.
    if ((string) $target['kind'] === 'guest') {
        return $fail(lang('Messages cannot be forwarded into a room with a guest.'), 'channel');
    }

    $checked = ws_message_send_check($viewer, $target, (string) $comment, ws_forward_send_options(count($copies), $options));

    if (!$checked['ok']) {
        return $fail($checked['error'], 'text');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'rows' => $picked['rows'], 'copies' => $copies, 'channel' => $picked['channel']);
}

/**
 * Forwards messages to another channel: a message there with a copy of each,
 * and the person's own words above them if they wrote any.
 *
 * @param array  $viewer
 * @param int[]  $message_ids
 * @param array  $target  the channel it goes to
 * @param string $comment
 * @param array  $options app_id: the application it is written as, 0 for the person
 * @return array ok, error, message_id
 */
function ws_forward_to_channel($viewer, $message_ids, $target, $comment = '', $options = array())
{
    $picked = ws_forward_to_channel_check($viewer, $message_ids, $target, $comment, $options);

    if (!$picked['ok']) {
        return array('ok' => false, 'error' => $picked['error'], 'message_id' => 0);
    }

    $sent = ws_message_send($viewer, $target, (string) $comment, ws_forward_send_options(count($picked['copies']), $options));

    if (!$sent['ok']) {
        return array('ok' => false, 'error' => $sent['error'], 'message_id' => 0);
    }

    $position = 0;

    foreach ($picked['copies'] as $copy) {
        db("INSERT INTO ws_message_forwards (message_id, position, source_message_id, source_channel_id, source_sender_kind, source_sender_id,
                source_created_at, body, file_name)
            VALUES ('" . (int) $sent['message_id'] . "', '" . (++$position) . "', '" . (int) $copy['source_message_id'] . "', '" . (int) $copy['source_channel_id'] . "',
                '" . e($copy['source_sender_kind']) . "', '" . (int) $copy['source_sender_id'] . "', '" . (int) $copy['source_created_at'] . "',
                '" . e((string) $copy['body']) . "', '" . e((string) $copy['file_name']) . "')");
    }

    // A message that carries the forwards: its cards come with it, so the
    // screens are told it changed.
    ws_message_touch($sent['message_id']);

    // A tag in the comment asks as in a message. The copies' words asked
    // where they were written; here their tags the comment lacks wake in an
    // agent channel when its manager forwarded them.
    $by_app = ws_message_by_app($options['app_id'] ?? 0, $options['via_client_id'] ?? 0);
    ws_message_ask_noted($viewer, $target, $sent['message_id'], (string) $comment, $by_app);
    ws_message_ask_item($viewer, $target, (int) $sent['message_id'], (string) $comment, (string) $comment . "\n" . implode("\n", array_map(function ($row) {
        return (string) $row['body'];
    }, $picked['rows'])), $by_app);

    return array('ok' => true, 'error' => '', 'message_id' => (int) $sent['message_id']);
}

/**
 * A copy's words as the one who forwards them reads them: as they are given
 * the message they come from.
 *
 * @param array $viewer
 * @param array $copy ws_forward_copies()
 * @return string
 */
function ws_forward_body_as_read($viewer, $copy)
{
    $body = (string) $copy['body'];

    if (!isset($viewer['record_scopes'])) {
        return ws_titles_as_read($viewer, array(array('body' => $body)), 'body')[0]['body'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');

    $source = ws_message((int) $copy['source_message_id']);
    $read = is_array($source) ? (string) ws_rows_as_read($viewer, array($source))[0]['body'] : '';

    return (is_array($source) && ($read !== (string) $source['body'])) ? $read : ws_app_text_as_read($body, $viewer['record_scopes'], $viewer);
}

/**
 * Everything a forward into a note is checked against before anything is
 * written, shared by the panel and the external API (its dry run included):
 * the messages, then the note as ws_note_save_check() sees it - one the
 * person may change and has open, or room for a new one - with the text it
 * would hold.
 *
 * @param array  $viewer
 * @param int[]  $message_ids
 * @param int    $note_id 0 for a new note
 * @param string $comment
 * @return array ok, error, field (message_ids | note_id | ''), rows, copies, channel
 *               (the one they come from), data (for ws_note_save()), conflict
 */
function ws_forward_to_note_check($viewer, $message_ids, $note_id = 0, $comment = '')
{
    $fail = function ($error, $field, $conflict = false) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'rows' => array(), 'copies' => array(), 'channel' => null, 'data' => array(), 'conflict' => $conflict);
    };

    if (!function_exists('ws_note_save') || !ws_notes_ready()) {
        return $fail(lang('The workspace is not installed yet: the database has to be updated first.'), '');
    }

    $picked = ws_forward_pick($viewer, $message_ids);

    if (!$picked['ok']) {
        return $fail($picked['error'], 'message_ids');
    }

    $copies = ws_forward_copies($picked['rows'], ws_forwards_ready() ? ws_forward_carried($picked['rows']) : array());

    if (count($copies) > WS_FORWARD_COPIES_MAX) {
        return $fail(ws_forward_copies_refusal(), 'message_ids');
    }

    $people = ws_people(array_map(function ($copy) { return ($copy['source_sender_kind'] === 'user') ? (int) $copy['source_sender_id'] : 0; }, $copies));
    $answers = ws_forward_answers(array_column($copies, 'source_message_id'));
    $places = array((int) $picked['channel']['id'] => ' · ' . ws_forward_place($picked['channel']));
    $parts = array();

    if (trim((string) $comment) !== '') {
        $parts[] = trim((string) $comment);
    }

    foreach ($copies as $copy) {
        $place = (int) $copy['source_channel_id'];

        // A copy a forward brought from a channel the person cannot open
        // goes without its name.
        if (!isset($places[$place])) {
            $channel = ws_channel($place);
            $places[$place] = ($channel && ws_can_read_channel($viewer, $channel)) ? ' · ' . ws_forward_place($channel) : '';
        }

        // The note keeps what the one who forwards may read, an application by
        // its scopes.
        $words = ws_forward_words($answers, $copy['source_message_id'], $copy['source_sender_kind'], $copy['source_sender_id'], ws_forward_body_as_read($viewer, $copy), $people, $copy['source_created_at']);
        $sender = $words['sender'];
        $head = '**' . ($sender ? $sender['name'] : lang('Someone')) . '** · ' . pg_short_time_text($copy['source_created_at']) . $places[$place];
        $text = trim($words['text']);

        if ((string) $copy['file_name'] !== '') {
            $text .= (($text !== '') ? "\n" : '') . '📎 ' . $copy['file_name'];
        }

        $parts[] = $head . "\n" . $text;
    }

    $block = implode("\n\n", $parts);
    $note_id = (int) $note_id;

    if ($note_id > 0) {
        $note = ws_note_for($viewer, $note_id, 'edit');

        if (!$note) {
            return $fail(lang('That note could not be found.'), 'note_id');
        }

        $body = rtrim((string) $note['body']);
        $data = array('note_id' => $note_id, 'body' => (($body !== '') ? $body . "\n\n---\n\n" : '') . $block);
    } else {
        $data = array(
            'title' => ws_forward_note_title($picked['channel']),
            'body'  => $block,
        );
    }

    $checked = ws_note_save_check($viewer, $data);

    if (!$checked['ok']) {
        return $fail($checked['error'], 'note_id', !empty($checked['conflict']));
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'rows' => $picked['rows'], 'copies' => $copies, 'channel' => $picked['channel'], 'data' => $data, 'conflict' => false);
}

/**
 * Forwards messages into a note: a new one, or one the person may change,
 * at its end. Each message goes with who wrote it, when and where.
 *
 * @param array  $viewer
 * @param int[]  $message_ids
 * @param int    $note_id 0 for a new note
 * @param string $comment
 * @param array  $options app_id, via_client_id (the API's writer)
 * @return array ok, error, note_id, conflict
 */
function ws_forward_to_note($viewer, $message_ids, $note_id = 0, $comment = '', $options = array())
{
    $checked = ws_forward_to_note_check($viewer, $message_ids, $note_id, $comment);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error'], 'note_id' => 0, 'conflict' => $checked['conflict']);
    }

    $saved = ws_note_save($viewer, $checked['data'] + array(
        'app_id'        => (int) ($options['app_id'] ?? 0),
        'via_client_id' => (int) ($options['via_client_id'] ?? 0),
    ));

    return $saved['ok']
        ? array('ok' => true, 'error' => '', 'note_id' => (int) $saved['note_id'], 'conflict' => false)
        : array('ok' => false, 'error' => $saved['error'], 'note_id' => 0, 'conflict' => $saved['conflict']);
}

/**
 * The copies a forward carries, for the screen. The words are drawn for the
 * reader, so a tag they may not see stays hidden; the way back to the
 * original is there only when they can read it.
 *
 * @param array $viewer
 * @param int[] $message_ids
 * @return array message id => cards (source_id, channel, can_open, sender, time, html, file_name, quote)
 */
function ws_message_forwards_map($viewer, $message_ids)
{
    $message_ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));

    if (empty($message_ids) || !ws_forwards_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT * FROM ws_message_forwards WHERE message_id IN (" . implode(',', $message_ids) . ") ORDER BY message_id, position");

    if (empty($rows)) {
        return array();
    }

    $tokens = array();
    $senders = array();

    foreach ($rows as $row) {
        foreach (ws_tokens($row['body']) as $token) {
            $tokens[] = $token;
        }

        if ($row['source_sender_kind'] === 'user') {
            $senders[] = (int) $row['source_sender_id'];
        }
    }

    $refs = ws_refs_resolve($viewer, $tokens);
    $people = ws_people($senders);
    $answers = ws_forward_answers(array_column($rows, 'source_message_id'));
    $readable = array();
    $out = array();

    foreach ($rows as $row) {
        $channel_id = (int) $row['source_channel_id'];

        if (!isset($readable[$channel_id])) {
            $channel = ws_channel($channel_id);
            $readable[$channel_id] = ($channel && ws_can_read_channel($viewer, $channel)) ? $channel : false;
        }

        $channel = $readable[$channel_id];
        $words = ws_forward_words($answers, $row['source_message_id'], $row['source_sender_kind'], $row['source_sender_id'], $row['body'], $people, $row['source_created_at']);
        $open = $channel && ((int) db_value("SELECT deleted_at FROM ws_messages WHERE id = '" . (int) $row['source_message_id'] . "'") === 0);

        $out[(int) $row['message_id']][] = array(
            'source_id' => (int) $row['source_message_id'],
            'channel'   => $channel ? array('id' => (int) $channel['id'], 'name' => (string) $channel['name'], 'kind' => (string) $channel['kind']) : null,
            'can_open'  => $open,
            'sender'    => $words['sender'],
            'time'      => ws_time_label($row['source_created_at']),
            // A guest's words with the few marks a guest may use, as the
            // panel draws them where they were written (messages.php).
            'html'      => (($row['source_sender_kind'] === 'guest') && function_exists('ws_guest_render'))
                ? ws_guest_render((string) $row['body']) : ws_render_body($words['text'], $refs),
            'file_name' => (string) $row['file_name'],
            // What a reply to the forward quotes of this card.
            'quote'     => ws_forward_quote_text(ws_forward_quote_line($row['source_sender_kind'], $words['text'], $refs), $row['file_name']),
        );
    }

    return $out;
}

/**
 * Who wrote a message that was forwarded or quoted: a person, an application
 * or the guest of a room.
 *
 * @param string $kind   user | app | guest
 * @param int    $id
 * @param array  $people ws_people() of the people among them
 * @param int    $at     when it was written
 * @return array|null
 */
function ws_forward_sender($kind, $id, $people, $at = 0)
{
    if ($kind === 'app') {
        return ws_app_sender((int) $id, (int) $at);
    }

    if (($kind === 'guest') && function_exists('ws_guest_sender')) {
        return ws_guest_sender((int) $id);
    }

    return ($kind === 'user') ? ($people[(int) $id] ?? null) : null;
}

/**
 * How a note names where a message it takes was written: a channel's #name;
 * a direct message and a talk with an assistant have no name of their own
 * and are named by their kind. Pure but for lang().
 *
 * @param array $channel ws_channels row
 * @return string
 */
function ws_forward_place($channel)
{
    switch ((string) ($channel['kind'] ?? '')) {
        case 'direct':
            return lang('Direct message');

        case 'assistant':
            return lang('Talk with an assistant');
    }

    return '#' . $channel['name'];
}

/**
 * The title of a new note made of forwarded messages. Pure but for lang().
 *
 * @param array $channel the ws_channels row they come from
 * @return string
 */
function ws_forward_note_title($channel)
{
    switch ((string) ($channel['kind'] ?? '')) {
        case 'direct':
            return lang('From a direct message');

        case 'assistant':
            return lang('From a talk with an assistant');
    }

    return lang(array('string' => 'From #{var:1}', 'vars' => $channel['name']));
}

/**
 * Who wrote a message that was forwarded or quoted, with its words as the
 * channel shows them. An MCP agent's answer is kept in the name of the
 * person who asked, under a line naming the tool: it reads as the agent's,
 * without that line, as in its channel (mcp_agent.php).
 *
 * @param array[] $answers ws_forward_answers()
 * @param int     $id      the source message
 * @param string  $kind    user | app | guest
 * @param int     $sender_id
 * @param string  $body
 * @param array   $people  ws_people() of the people among them
 * @return array sender (array or null), text
 */
function ws_forward_words($answers, $id, $kind, $sender_id, $body, $people, $at = 0)
{
    if (($kind === 'user') && isset($answers[(int) $id])) {
        return ws_mcp_agent_answer_view($answers[(int) $id], (string) $body);
    }

    return array('sender' => ws_forward_sender($kind, $sender_id, $people, $at), 'text' => (string) $body);
}

/**
 * Which of these messages are MCP agents' answers, for ws_forward_words().
 *
 * @param int[] $message_ids
 * @return array[] message id => the request it answers
 */
function ws_forward_answers($message_ids)
{
    return function_exists('ws_mcp_agent_answers_map') ? ws_mcp_agent_answers_map($message_ids) : array();
}

/**
 * The words the screen needs for choosing messages together.
 *
 * @return array
 */
function ws_forward_js_strings()
{
    return array(
        'sel_start'        => lang('Choose messages'),
        'sel_count'        => ws_js_template('{var:1} chosen', 1),
        'sel_reply'        => lang('Reply'),
        'sel_forward'      => lang('Forward'),
        'sel_to_note'      => lang('Into a note'),
        'sel_copy'         => lang('Copy'),
        'sel_copy_file'    => ws_js_template('File: {var:1}', 1),
        'sel_cancel'       => lang('Done choosing'),
        'sel_max'          => ws_js_template('At most {var:1} messages can be chosen together.', 1),
        'sel_help'         => lang('Tap the messages to choose them.'),
        'reply_many'       => ws_js_template('Replying to {var:1} messages', 1),
        'fwd_title'        => lang('Forward the messages'),
        'fwd_to'           => lang('To the channel'),
        'fwd_comment'      => lang('A few words above them (optional)'),
        'fwd_private'      => lang('These messages are from a private channel. Whoever reads the channel you forward them to reads them too.'),
        'fwd_private_talk' => lang('Others cannot read these messages where they were written. Whoever reads the channel you forward them to reads them too.'),
        'fwd_sent'         => lang('The messages are forwarded.'),
        'fwd_note_title'   => lang('Into a note'),
        'fwd_note_new'     => lang('A new note'),
        'fwd_note_pick'    => lang('The note'),
        'fwd_note_done'    => lang('The messages are in the note.'),
        'fwd_open_note'    => lang('Open the note'),
        'fwd_from'         => ws_js_template('Forwarded from #{var:1}', 1),
        'fwd_from_direct'  => lang('Forwarded from a direct message'),
        'fwd_from_talk'    => lang('Forwarded from a talk with an assistant'),
        'fwd_from_hidden'  => lang('Forwarded from a channel you cannot open'),
        'fwd_open'         => lang('Open the original'),
        'fwd_file'         => lang('The file stays in the channel it was sent in.'),
    );
}
