<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the search field over a person's conversations with their
 * assistants. It reads the names they gave and the lines of their own talks
 * by the search box's rule (search_words.php), all talks in one reading over
 * the index of ws_messages (channel_id, id), however many conversations hold
 * the words.
 *
 * A line is found only where its person still reads it: one that was
 * deleted, for everybody or for themselves, that the talk does not draw, or
 * that stands in no kept conversation any more is never a hit.
 *
 * Loaded by assistant_conversations_view.php when words are asked for.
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

/** The newest lines that hold the words, over all talks, that are looked at. */
define('WS_CONVERSATION_HITS', 20000);

/** Of one conversation, the newest found lines read to show one of them. */
define('WS_CONVERSATION_HITS_OF_ONE', 5);

/**
 * The lines of these talks that hold the words, newest first.
 *
 * @param array   $viewer
 * @param array[] $talks ws_conversation_talks()
 * @param string  $query
 * @param int[]   $days  the first second and the one after the last, for the
 *                       lines written between them; words may be left out then
 * @return array[] id, channel_id
 */
function ws_conversation_hit_lines($viewer, $talks, $query, $days = array())
{
    $words = ws_search_words_sql($query, ws_search_message_fields(true));
    $days = $days ? "created_at >= '" . (int) $days[0] . "' AND created_at < '" . (int) $days[1] . "'" : '';

    if (!$talks || (($words === '') && ($days === ''))) {
        return array();
    }

    // By the talks' index: left to itself the database walks every message of
    // the site from the newest, to spare the sort.
    // The lines a talk leaves out (ws_talk_view_lines()): the system's, a
    // decision's under its card, a design's under its answer.
    return (array) db_items("SELECT id, channel_id FROM ws_messages FORCE INDEX (idx_channel)
        WHERE channel_id IN (" . implode(',', array_map('intval', array_keys($talks))) . ")
            AND deleted_at = 0 AND sender_kind <> 'system' AND NOT (kind = 'decision' AND parent_id > 0)
            AND NOT (sender_kind = 'app' AND parent_id > 0 AND file_name <> '')"
        . (ws_message_hides_ready() ? " AND id NOT IN (SELECT message_id FROM ws_message_hides WHERE user_id = '" . (int) $viewer['id'] . "')" : '') . "
            AND " . implode(' AND ', array_filter(array($words, $days), 'strlen')) . "
        ORDER BY id DESC
        LIMIT " . WS_CONVERSATION_HITS);
}

/**
 * Every conversation of these talks as its parts, by its key: each kept one
 * nothing continues, and that of now of each talk. Pure.
 *
 * @param array[] $talks ws_conversation_talks()
 * @param array[] $rows  every kept row of them, by its id
 * @return array[] key => parts (ws_conversation_part()), oldest first
 */
function ws_conversation_chains($talks, $rows)
{
    $chains = array();
    $continued = array();

    foreach ($rows as $row) {
        if ((int) $row['continues_id'] < (int) $row['id']) {
            $continued[(int) $row['continues_id']] = true;
        }
    }

    foreach ($talks as $id => $talk) {
        $continued[(int) $talk['era_continues']] = true;
        $chains['now-' . $id] = array();

        foreach (ws_conversation_walk($rows, (int) $talk['era_continues']) as $row) {
            $chains['now-' . $id][] = ws_conversation_part($talks, $row);
        }

        $chains['now-' . $id][] = ws_conversation_part($talks, null, $id);
    }

    foreach ($rows as $id => $row) {
        foreach (isset($continued[$id]) ? array() : ws_conversation_walk($rows, $id) as $part) {
            $chains[$id][] = ws_conversation_part($talks, $part);
        }
    }

    return $chains;
}

/**
 * Which conversations hold the found lines: both are walked once, newest
 * first, a talk at a time. A line outside every part is of none. Pure.
 *
 * @param array[] $chains ws_conversation_chains()
 * @param array[] $lines  ws_conversation_hit_lines()
 * @return array[] key => its newest found lines' ids, newest first
 */
function ws_conversation_hits_by_key($chains, $lines)
{
    $parts = array();
    $found = array();
    $at = array();

    foreach ($chains as $key => $chain) {
        foreach ($chain as $part) {
            $parts[$part['talk']][] = array($part['first'], $part['last'], (string) $key);
        }
    }

    foreach ($parts as $talk => $of) {
        rsort($parts[$talk]);
        $at[$talk] = 0;
    }

    foreach ($lines as $line) {
        $talk = (int) $line['channel_id'];
        $id = (int) $line['id'];

        // Of a talk none of these conversations stands in.
        if (!isset($parts[$talk])) {
            continue;
        }

        while (isset($parts[$talk][$at[$talk]]) && ($parts[$talk][$at[$talk]][0] > $id)) {
            $at[$talk]++;
        }

        // One part may stand in two conversations that go on from it.
        for ($next = $at[$talk]; isset($parts[$talk][$next]) && ($parts[$talk][$next][0] === $parts[$talk][$at[$talk]][0]); $next++) {
            list(, $last, $key) = $parts[$talk][$next];

            if (($last >= $id) && (count($found[$key] ?? array()) < WS_CONVERSATION_HITS_OF_ONE)) {
                $found[$key][] = $id;
            }
        }
    }

    foreach ($found as $key => $ids) {
        rsort($found[$key]);
    }

    return $found;
}

/**
 * A text cut to the part that holds the words, in pieces: those the search
 * found are marked. Pure.
 *
 * @param string $text  plain words
 * @param string $query
 * @return array[] text, mark
 */
function ws_conversation_marked($text, $query)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');

    $text = ws_search_composed(ws_palette_snippet($text, $query, 140));
    $folded = ws_search_fold($text);
    $on = array();

    foreach (ws_search_marks($query) as $mark) {
        $mark = ws_search_fold(ws_search_composed($mark));
        $length = mb_strlen($mark, 'UTF-8');

        for ($at = $length ? mb_strpos($folded, $mark, 0, 'UTF-8') : false; $at !== false; $at = mb_strpos($folded, $mark, $at + $length, 'UTF-8')) {
            $on += array_fill($at, $length, true);
        }
    }

    $pieces = array();

    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $at => $letter) {
        $last = count($pieces) - 1;

        if (($last >= 0) && ($pieces[$last]['mark'] === isset($on[$at]))) {
            $pieces[$last]['text'] .= $letter;
        } else {
            $pieces[] = array('text' => $letter, 'mark' => isset($on[$at]));
        }
    }

    return $pieces;
}

/**
 * Of each conversation the newest found line that holds the words as its
 * person reads it. The letters of a tag, or of words its person is given
 * otherwise, are no hit.
 *
 * @param array   $viewer
 * @param array[] $found key => line ids (ws_conversation_hits_by_key())
 * @param string  $query
 * @return array[] key => id, pieces (ws_conversation_marked())
 */
function ws_conversation_hits_shown($viewer, $found, $query)
{
    $ids = $found ? array_merge(...array_values($found)) : array();

    if (!$ids) {
        return array();
    }

    $rows = array_column((array) db_items("SELECT * FROM ws_messages WHERE deleted_at = 0 AND id IN (" . implode(',', array_map('intval', $ids)) . ")"), null, 'id');
    $read = array_column(ws_rows_as_read($viewer, array_values($rows)), 'body', 'id');
    $heard = function_exists('ws_voice_transcripts') ? ws_voice_transcripts($rows) : array();
    $tokens = array();
    $out = array();

    foreach ($read as $body) {
        $tokens = array_merge($tokens, ws_tokens((string) $body));
    }

    $refs = $tokens ? ws_refs_resolve($viewer, $tokens) : array();

    foreach ($found as $key => $of) {
        foreach ($of as $id) {
            if (!isset($rows[$id]) || isset($out[$key])) {
                continue;
            }

            $row = $rows[$id];
            $body = (string) $read[$id];
            $texts = array_filter(array(ws_plain_line($viewer, $body, $refs), (string) $row['file_name'], (string) ($heard[(int) $row['file_id']] ?? '')), 'strlen');
            $holds = array_values(array_filter($texts, function ($text) use ($query) { return ws_search_holds($text, $query); }));

            // The database may read letters as one that ws_search_holds()
            // tells apart: a line without a tag is taken at its word.
            if ($holds || ($texts && ($body === (string) $row['body']) && !preg_match('/<[@#]/', $body))) {
                $out[$key] = array('id' => (int) $id, 'pieces' => ws_conversation_marked($holds ? $holds[0] : reset($texts), $query));
            }
        }
    }

    return $out;
}

/**
 * A page of the person's conversations that hold the words in their name or
 * in a line, as ws_conversations() gives them: those of now with the first
 * page, then the others, newest first by their last line, pinned or not.
 *
 * @param array  $viewer ws_viewer()
 * @param string $query
 * @param string $before the page before's "next"; '' for the first
 * @return array now, rows (ws_conversation_rows(), each with hit: a found
 *               line's id and pieces, null when the name alone holds the
 *               words), next ('' at the end)
 */
function ws_conversations_found($viewer, $query, $before = '')
{
    $talks = ws_conversation_talks($viewer);
    $first = ((string) $before === '');
    $none = array('now' => array(), 'rows' => array(), 'next' => '');

    if (!$talks || (pg_search_text_length($query) < 2) || (!$first && !preg_match('/^found-([1-9][0-9]{0,9})$/D', (string) $before, $from))) {
        return $none;
    }

    $where = " FROM ws_channel_eras e WHERE e.channel_id IN (" . implode(',', array_map('intval', array_keys($talks))) . ")";
    $named = array_fill_keys(array_map('intval', (array) db_values("SELECT e.id" . $where . " AND e.title <> '' AND "
        . ws_search_words_sql($query, array(array('sql' => 'e.title'))))), true);
    $chains = ws_conversation_chains($talks, array_column((array) db_items("SELECT " . ws_conversation_columns_sql() . $where), null, 'id'));
    $found = ws_conversation_hits_by_key($chains, ws_conversation_hit_lines($viewer, $talks, $query));
    $now = array();
    $kept = array();
    $names_hold = array();

    foreach ($chains as $key => $parts) {
        // Its name is the one its newest named part was given.
        $names = array_filter(array_column($parts, 'title', 'era'), 'strlen');
        $newest = $parts[count($parts) - 1];

        if ($names && isset($named[max(array_keys($names))])) {
            $names_hold[$key] = true;
        } elseif (!isset($found[$key])) {
            continue;
        }

        if ($newest['era'] === 0) {
            $now[$key] = isset($found[$key]) ? $found[$key][0] : 0;
        } elseif ($first || ($newest['last'] < (int) $from[1])) {
            $kept[$key] = $newest['last'];
        }
    }

    arsort($now);
    arsort($kept);
    $more = count($kept) > WS_CONVERSATIONS_PAGE;
    $kept = array_slice($kept, 0, WS_CONVERSATIONS_PAGE, true);
    $next = $more ? 'found-' . end($kept) : '';
    $now = $first ? array_keys($now) : array();
    $shown = ws_conversation_hits_shown($viewer, array_intersect_key($found, array_flip(array_merge($now, array_keys($kept)))), $query);
    $written = $now ? ws_conversations_written($talks) : array();
    $page = array();

    foreach (array_merge($now, array_keys($kept)) as $key) {
        $talk = ws_conversation_key($key)['talk'];
        $parts = $talk ? ws_conversation_now_counted($chains[$key], $written[$talk] ?? array()) : $chains[$key];

        // Found by a line its person is not given so, and not by its name.
        if ($parts && (isset($shown[$key]) || isset($names_hold[$key]))) {
            $page[$key] = $parts;
        }
    }

    $rows = array_map(function ($row) use ($shown) {
        return $row + array('hit' => $shown[$row['key']] ?? null);
    }, $page ? ws_conversation_rows($viewer, $page) : array());

    return array(
        'now'  => array_values(array_filter($rows, function ($row) { return $row['now']; })),
        'rows' => array_values(array_filter($rows, function ($row) { return !$row['now']; })),
        'next' => $next,
    );
}
