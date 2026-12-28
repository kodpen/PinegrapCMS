<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a person's conversations with their assistants as the list
 * "Conversations" draws them (assets/js/pg_assistant_conversations.js): the
 * rows with their headings and words, a past conversation opened to read,
 * its name and its pin. The api.php actions assistant_conversations,
 * assistant_conversation, assistant_conversation_rename and
 * assistant_conversation_pin answer with them (includes/panel/assistant.php);
 * the search is assistant_conversations_search.php, "Save as note"
 * assistant_conversations_note.php.
 *
 * Whose a conversation is and which lines it holds is asked of
 * assistant_conversations.php alone; nothing here takes a talk or a line id
 * from the browser. What is read is given as it may be seen now: a record or
 * a file its person lost the right to comes without its name.
 *
 * Loaded by its callers, never with the module.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations.php');

/** Rows of a proposal's card shown in a past conversation. */
define('WS_CONVERSATION_CARD_ROWS', 6);

/** What the search field takes, in characters. */
define('WS_CONVERSATION_QUERY', 200);

/** Lines shown after the one a search opens a conversation at. */
define('WS_CONVERSATION_AFTER_HIT', 15);

/**
 * The heading a conversation stands under: "Today", "Yesterday", "Last 7
 * days", then its month, with the year when that is not the year of now.
 * Pure but for lang().
 *
 * @param int $at  its last line's time
 * @param int $now
 * @return string
 */
function ws_conversation_heading($at, $now)
{
    $day = date('Y-m-d', (int) $at);

    if ($day >= date('Y-m-d', (int) $now)) {
        return lang('Today');
    }

    if ($day === date('Y-m-d', strtotime('-1 day', (int) $now))) {
        return lang('Yesterday');
    }

    if ($day > date('Y-m-d', strtotime('-7 days', (int) $now))) {
        return lang('Last 7 days');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');
    $month = ws_recurrence_month_names()[(int) date('n', (int) $at)];

    return (date('Y', (int) $at) === date('Y', (int) $now)) ? $month : $month . ' ' . date('Y', (int) $at);
}

/**
 * A row's day in digits: the time today, else the day, with its year when
 * that is not the year of now. Pure but for the site's clock and date order.
 *
 * @param int $at
 * @param int $now
 * @return string
 */
function ws_conversation_day($at, $now)
{
    if (date('Y-m-d', (int) $at) === date('Y-m-d', (int) $now)) {
        return pg_short_time_text((int) $at, 'time');
    }

    return pg_short_time_text((int) $at, (date('Y', (int) $at) === date('Y', (int) $now)) ? 'day' : 'date');
}

/**
 * A conversation's row as the screen draws it. Pure but for lang() and the
 * site's clock.
 *
 * @param array   $row     ws_conversation_rows() row
 * @param array[] $avatars assistant => its picture's address
 * @param int     $now
 * @return array key, now, title, named (a name was written by hand or kept),
 *               pinned, assistant (its name), by (its key), avatar, meta, heading ('' for
 *               one of now), hit (id, pieces) where a search found a line,
 *               begins for one of now: what its actions send back, as the
 *               key alone names whichever stands there then
 *               (ws_conversation_moved())
 */
function ws_conversation_shown($row, $avatars, $now)
{
    $lines = (int) $row['lines'];

    return array(
        'key'       => (string) $row['key'],
        'now'       => (bool) $row['now'],
        'title'     => ((string) $row['title'] !== '') ? (string) $row['title'] : lang('Conversation'),
        'named'     => (string) $row['title'] !== '',
        'pinned'    => (int) $row['pinned_at'] > 0,
        'assistant' => (string) $row['assistant_name'],
        'by'        => (string) $row['assistant'],
        'avatar'    => (string) ($avatars[(string) $row['assistant']] ?? ws_agent_avatar_url(array())),
        'meta'      => implode(' · ', array_filter(array(
            (string) $row['place'],
            ($lines === 1) ? lang('1 line') : lang(array('string' => '{var:1} lines', 'vars' => (string) $lines)),
            ws_conversation_day((int) $row['at'], $now),
        ), 'strlen')),
        // What a search found stands by its day, pinned or not.
        'heading'   => $row['now'] ? '' : (((int) $row['pinned_at'] > 0) && !array_key_exists('hit', $row) ? lang('Pinned') : ws_conversation_heading((int) $row['at'], $now)),
    ) + (!empty($row['hit']) ? array('hit' => $row['hit']) : array())
        + ($row['now'] && !empty($row['parts']) ? array('begins' => (int) $row['parts'][count($row['parts']) - 1]['first']) : array());
}

/**
 * assistant_conversations: a page of the list, or of those that hold the
 * words of query, the conversations of now first with the first page, that
 * of the talk the screen shows before the others.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request before (the page before's next), assistant (whose
 *                       talk the screen shows), query (the search field)
 * @return array a respond() answer: rows (ws_conversation_shown(), with own
 *               for the talk shown), next, words and with (the first page:
 *               ws_talk_continue_with())
 */
function ws_conversations_answer($viewer, $request)
{
    $before = is_string($request['before'] ?? null) ? $request['before'] : '';
    $shown = is_string($request['assistant'] ?? null) ? $request['assistant'] : '';
    $query = is_string($request['query'] ?? null) ? trim(mb_substr($request['query'], 0, WS_CONVERSATION_QUERY)) : '';

    if ($query !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations_search.php');
        $list = ws_conversations_found($viewer, $query, $before);
    } else {
        $list = ws_conversations($viewer, $before);
    }

    $avatars = array_map(function ($one) { return (string) ($one['avatar'] ?? ''); }, ws_assistants());
    $now = time();
    $own = array();
    $others = array();

    foreach ($list['now'] as $row) {
        if ((string) $row['assistant'] === $shown) {
            $own[] = array('own' => true) + ws_conversation_shown($row, $avatars, $now);
        } else {
            $others[] = ws_conversation_shown($row, $avatars, $now);
        }
    }

    foreach ($list['rows'] as $row) {
        $others[] = ws_conversation_shown($row, $avatars, $now);
    }

    return array('status' => 'success', 'data' => array('rows' => array_merge($own, $others), 'next' => $list['next'])
        + (($before === '') ? ws_conversations_told() : array()));
}

/**
 * The refusal of a conversation that is gone or not this person's: the same
 * words for both.
 *
 * @return array a respond() answer
 */
function ws_conversation_missing()
{
    return array('status' => 'error', 'message' => lang('This conversation is not there any more.'));
}

/**
 * The refusal for a conversation of now that is another one than the screen
 * showed: New conversation, or going on with a past one, was pressed in
 * another window since, and "now-7" names that one.
 *
 * @param array[] $parts   ws_conversation_parts()
 * @param array   $request begins (the row's, ws_conversation_shown()); without it nothing is asked
 * @return array|null a respond() answer; null when it is the one shown
 */
function ws_conversation_moved($parts, $request)
{
    $newest = $parts ? $parts[count($parts) - 1] : null;
    $begins = (int) ($request['begins'] ?? 0);

    if (!$newest || ($newest['era'] !== 0) || ($begins <= 0) || ($newest['first'] === $begins)) {
        return null;
    }

    return array('status' => 'error', 'message' => lang('A new conversation was started here since. Open Conversations again to find this one.'));
}

/**
 * The files a person may see by name among those an answer made: the ones in
 * the folder of a talk of their own, and the ones they may open where they
 * stand now.
 *
 * @param array $viewer
 * @param int[] $ids
 * @return array file id => true
 */
function ws_conversation_files_seen($viewer, $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids) {
        return array();
    }

    $refs = ws_refs_resolve($viewer, array_map(function ($id) { return array('sigil' => '#', 'type' => 'file', 'id' => $id); }, $ids));
    $seen = array_fill_keys(array_map('intval', (array) db_values("SELECT f.id FROM files f
        INNER JOIN ws_channels c ON c.folder_id = f.folder AND c.kind = 'assistant' AND c.created_by = '" . (int) $viewer['id'] . "'
        WHERE f.folder > 0 AND f.id IN (" . implode(',', $ids) . ")")), true);

    foreach ($ids as $id) {
        if (!empty($refs['file:' . $id]['known'])) {
            $seen[$id] = true;
        }
    }

    return $seen;
}

/**
 * The files an answer made, of one line. Pure.
 *
 * @param array $line ws_talk_view_lines() line
 * @return int[]
 */
function ws_conversation_line_files($line)
{
    $ids = array();

    foreach (array('pictures', 'designs', 'videos', 'pages') as $kind) {
        $ids = array_merge($ids, array_column((array) ($line[$kind] ?? array()), 'file_id'));
    }

    return $ids;
}

/**
 * A proposal's card with nothing to press: its title, its state and its
 * first rows as plain words. Pure but for lang().
 *
 * @param array $card ws_talk_change_card() and the cards beside it (ws_talk_extras())
 * @return array title, state, rows
 */
function ws_conversation_card($card)
{
    $plain = function ($html) {
        return trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8'));
    };
    $name = ((string) ($card['name'] ?? '') !== '') ? (string) $card['name'] : $plain($card['record_html'] ?? '');
    $rows = array();

    foreach (array_slice((array) ($card['rows'] ?? array()), 0, WS_CONVERSATION_CARD_ROWS) as $row) {
        $to = ((string) ($row['to'] ?? '') !== '') ? (string) $row['to'] : (((string) ($row['html'] ?? '') !== '') ? $plain($row['html']) : (string) ($row['from'] ?? ''));
        $rows[] = ws_talk_cut(implode(': ', array_filter(array((string) ($row['label'] ?? ''), $to), 'strlen')), 200, true);
    }

    return array(
        'title' => implode(': ', array_filter(array(implode(' · ', array_filter(array((string) ($card['action'] ?? ''), (string) ($card['kind'] ?? '')), 'strlen')), $name), 'strlen')),
        'state' => ((string) ($card['status'] ?? '') === 'pending') ? lang('Not applied') : (string) ($card['line'] ?? '') . (!empty($card['found']['owed']) ? ' · ' . $card['found']['line'] : ''),
        'rows'  => array_values(array_filter($rows, 'strlen')),
    );
}

/**
 * A line of a past conversation: what ws_talk_view_lines() drew of it, less
 * everything that acts. Pure but for lang().
 *
 * @param array $line ws_talk_view_lines() line
 * @param array $seen ws_conversation_files_seen()
 * @return array id, mine, quiet, html, time, day, day_label, place, file,
 *               edited, cards (ws_conversation_card()), files (name, url,
 *               meta, picture: whether the address is one), documents
 *               (title, html)
 */
function ws_conversation_line($line, $seen)
{
    $files = array();

    foreach (array('pictures', 'designs', 'videos', 'pages') as $kind) {
        foreach ((array) ($line[$kind] ?? array()) as $one) {
            $open = isset($seen[(int) ($one['file_id'] ?? 0)]);
            $files[] = array(
                'name'    => $open ? (string) ($one['name'] ?? '') : lang('File'),
                'url'     => $open ? (string) ($one['url'] ?? '') : '',
                'meta'    => $open ? (string) ($one['meta'] ?? ($one['size'] ?? '')) : '',
                'picture' => $open && in_array($kind, array('pictures', 'designs'), true),
            );
        }
    }

    // A voice message is a line of the person's own talk: what it says beside
    // its name (voice_talk.php).
    foreach ((array) ($line['voices'] ?? array()) as $one) {
        $files[] = array('name' => (string) $one['name'], 'url' => (string) $one['url'], 'meta' => ws_talk_cut((string) $one['text'], 400, true), 'picture' => false);
    }

    return array_intersect_key($line, array_flip(array('id', 'mine', 'quiet', 'html', 'time', 'day', 'day_label', 'place', 'file', 'file_gone', 'edited'))) + array(
        'cards'     => array_map('ws_conversation_card', array_values((array) ($line['cards'] ?? array()))),
        'files'     => $files,
        'documents' => array_map(function ($one) {
            return array('title' => (string) $one['title'], 'html' => (string) $one['html']);
        }, array_values((array) ($line['documents'] ?? array()))),
    );
}

/**
 * A page of a conversation's lines over its parts: the newest, or those
 * before a line. The ids of its parts rise with them, as each part was
 * written after the one it continues.
 *
 * @param array   $viewer
 * @param array[] $parts     ws_conversation_parts()
 * @param int     $before_id 0 for the newest
 * @return array lines (ws_conversation_line(), oldest first), earlier
 */
function ws_conversation_page($viewer, $parts, $before_id = 0)
{
    if (!$parts) {
        return array('lines' => array(), 'earlier' => false);
    }

    $spans = ws_conversation_spans_sql($parts);

    $page = ws_talk_read_back(function ($before) use ($spans) {
        return array_reverse((array) db_items("SELECT * FROM ws_messages WHERE " . $spans
            . (($before > 0) ? " AND id < '" . (int) $before . "'" : '') . " ORDER BY id DESC LIMIT " . (WS_TALK_LINES + 1)));
    }, function ($rows) use ($viewer) {
        $by = array();

        // A talk at a time: a reply's box is read in its own talk.
        foreach ($rows as $row) {
            $by[(int) $row['channel_id']][] = $row;
        }

        $lines = array();

        foreach ($by as $of_talk) {
            $lines = array_merge($lines, ws_talk_view_lines($viewer, $of_talk));
        }

        usort($lines, function ($a, $b) { return $a['id'] - $b['id']; });

        return $lines;
    }, $before_id);

    $ids = array();

    foreach ($page['lines'] as $line) {
        $ids = array_merge($ids, ws_conversation_line_files($line));
    }

    $seen = ws_conversation_files_seen($viewer, $ids);
    $page['lines'] = array_map(function ($line) use ($seen) { return ws_conversation_line($line, $seen); }, $page['lines']);

    return $page;
}

/**
 * assistant_conversation: one conversation opened to read: at its newest
 * line, at a found one (at_id) with a few after it, or a page further from
 * there either way.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request key, before_id (Show earlier), at_id, after_id (Show later),
 *                       words (the screen has none yet), begins (ws_conversation_moved())
 * @return array a respond() answer: conversation (ws_conversation_shown()),
 *               lines, earlier, later (the after_id of the page after, 0
 *               where the newest line is among these)
 */
function ws_conversation_answer($viewer, $request)
{
    $key = is_string($request['key'] ?? null) ? $request['key'] : '';
    $row = ws_conversation($viewer, $key);

    if (!$row) {
        return ws_conversation_missing();
    }

    $moved = ws_conversation_moved($row['parts'], $request);

    if ($moved) {
        return $moved;
    }

    $at = max(0, (int) ($request['at_id'] ?? 0));
    $after = max(0, (int) ($request['after_id'] ?? 0));
    $before = max(0, (int) ($request['before_id'] ?? 0));
    $later = 0;

    // The first line past the page, which is then read back from there.
    if ($at || $after) {
        $before = (int) db_value("SELECT id FROM ws_messages WHERE " . ws_conversation_spans_sql($row['parts']) . " AND id > '" . ($at ?: $after) . "'
            ORDER BY id LIMIT 1 OFFSET " . ($at ? WS_CONVERSATION_AFTER_HIT : WS_TALK_LINES));
        $later = max(0, $before - 1);
    }

    $page = ws_conversation_page($viewer, $row['parts'], $before);

    if ($after) {
        $page['lines'] = array_values(array_filter($page['lines'], function ($line) use ($after) { return (int) $line['id'] > $after; }));
    }

    $avatars = array_map(function ($one) { return (string) ($one['avatar'] ?? ''); }, ws_assistants());

    return array('status' => 'success', 'data' => array('conversation' => ws_conversation_shown($row, $avatars, time())) + $page + array('later' => $later)
        + (!empty($request['words']) ? ws_conversations_told() : array()));
}

/**
 * A name as it is kept: on one line, without control characters, at most
 * WS_CONVERSATION_NAME characters. Pure.
 *
 * @param mixed $title
 * @return string
 */
function ws_conversation_name_clean($title)
{
    $title = is_string($title) ? (string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\s]+/u', ' ', $title) : '';

    return trim(mb_substr(trim($title), 0, WS_CONVERSATION_NAME));
}

/**
 * assistant_conversation_rename: gives a kept conversation a name, or takes
 * it back: it is then called by its person's first words again. That of now
 * has none to give yet.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request key, title
 * @return array a respond() answer: conversation (ws_conversation_shown())
 */
function ws_conversation_rename($viewer, $request)
{
    $title = ws_conversation_name_clean($request['title'] ?? '');

    // A name taken back goes from every part: one that an earlier part still
    // carried would be shown and found again.
    return ws_conversation_write($viewer, $request, "title = '" . e($title) . "'", $title === '');
}

/**
 * assistant_conversation_pin: keeps a conversation at the top of the list,
 * or lets it go back to its day. Pressed twice it stays as it was asked.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request key, pinned
 * @return array a respond() answer: conversation (ws_conversation_shown())
 */
function ws_conversation_pin($viewer, $request)
{
    if (!ws_conversations_linked()) {
        return array('status' => 'error', 'message' => lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    return ws_conversation_write($viewer, $request, 'pinned_at = ' . (!empty($request['pinned']) ? time() : 0));
}

/**
 * Writes on the newest kept part of a conversation, which carries its name
 * and its pin. That of now is no kept row yet, so it has neither.
 *
 * @param array  $viewer
 * @param array  $request key
 * @param string $set     SQL, built from escaped values
 * @param bool   $all     on every kept part of it
 * @return array a respond() answer: conversation (ws_conversation_shown())
 */
function ws_conversation_write($viewer, $request, $set, $all = false)
{
    $key = is_string($request['key'] ?? null) ? $request['key'] : '';
    $parts = ws_conversation_parts($viewer, $key);
    $newest = $parts ? $parts[count($parts) - 1] : null;

    if (!$newest || ($newest['era'] <= 0)) {
        return ws_conversation_missing();
    }

    // Written on a part the list no longer shows, it would be said to be
    // done and be seen nowhere. The part a conversation of now goes on from
    // is still written: that one takes its name and its pin over.
    if (ws_conversation_later($viewer, $newest['era'])) {
        return array('status' => 'error', 'message' => ws_conversation_continued_text());
    }

    foreach ($all ? $parts : array($newest) as $part) {
        db("UPDATE ws_channel_eras SET " . $set . " WHERE id = '" . (int) $part['era'] . "' AND channel_id = '" . (int) $part['talk'] . "'");
    }

    $avatars = array_map(function ($one) { return (string) ($one['avatar'] ?? ''); }, ws_assistants());

    return array('status' => 'success', 'data' => array('conversation' => ws_conversation_shown(ws_conversation($viewer, $key), $avatars, time())));
}

/**
 * What a screen is told once: the words, and the assistants a conversation
 * may go on with.
 *
 * @return array words, with
 */
function ws_conversations_told()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_continue.php');

    return array('words' => ws_conversations_words(), 'with' => ws_conversations_linked() ? ws_talk_continue_with() : array());
}

/**
 * The words of the list and of a conversation read, for the script; '' for
 * an entry the site's database is not ready for.
 *
 * @return array
 */
function ws_conversations_words()
{
    return array(
        'title'     => lang('Conversations'),
        'back'      => lang('Back'),
        'now'       => lang('Now'),
        'empty'     => lang('No earlier conversations yet. New conversation starts a clean one and keeps the one before here.'),
        'earlier'   => lang('Show earlier'),
        'later'     => lang('Show later'),
        'search'    => lang('Search conversations'),
        'nothing'   => lang('No conversation holds these words.'),
        'found_one' => lang('1 conversation found'),
        'found'     => lang('{n} conversations found'),
        'more'      => lang('More actions'),
        'go_on'     => lang('Continue'),
        'delete'    => lang('Delete'),
        'delete_all' => lang('Delete all conversations'),
        'go_on_this' => lang('Continue this conversation'),
        'cancel'    => lang('Cancel'),
        'rename'    => lang('Rename'),
        'pin'       => ws_conversations_linked() ? lang('Pin') : '',
        'unpin'     => lang('Unpin'),
        'pinned'    => lang('Pinned'),
        'note'      => ws_notes_ready() ? lang('Save as note') : '',
        'note_open' => lang('Open the note'),
        'name'      => lang('Name of the conversation'),
        'back_now'  => lang('Back to now'),
        'edited'    => lang('edited'),
        'failed'    => lang('That could not be loaded. Please try again.'),
        'again'     => lang('Try again'),
        'unsaved'   => lang('The name could not be saved. Please try again.'),
    );
}
