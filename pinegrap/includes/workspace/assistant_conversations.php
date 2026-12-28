<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a person's conversations with their assistants, read over all
 * their talks (assistant_talk.php). A conversation put away by "New
 * conversation" is a ws_channel_eras row of its talk; the one of now is no
 * row yet: it is what stands after its talk's floor. A conversation that was
 * continued has several parts, each a row that names the one before it
 * (continues_id), in whichever talk of the same person that part was held.
 *
 * On screen and between the functions here a conversation is named by its
 * key: "12" is the kept one with that row id (the newest part of a continued
 * one), "now-7" the conversation of now of talk 7.
 *
 * Every function that reads takes the person and starts from
 * ws_conversation_talks(), the only door: it gives the talks this person may
 * read, and nothing outside them is ever read, whatever key is handed in.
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

/** Conversations a page of the list holds. */
define('WS_CONVERSATIONS_PAGE', 30);

/** A conversation's name is cut to this many characters. */
define('WS_CONVERSATION_NAME', 80);

/** The last line of a part still being written: the largest id a line can have. */
define('WS_CONVERSATION_OPEN', 4294967295);

/**
 * Has the database the columns that link the parts of a conversation and
 * pin one? Without them every kept conversation stands alone, none pinned.
 *
 * @return bool
 */
function ws_conversations_linked()
{
    return waf_table_has_column('ws_channel_eras', 'continues_id')
        && waf_table_has_column('ws_channel_eras', 'pinned_at')
        && waf_table_has_column('ws_channels', 'era_continues');
}

/**
 * The talks whose conversations this person may read now: their own, each
 * through the gate of the talk itself (ws_talk_can_read()), so nobody else
 * has one, an administrator, an application's key and an OAuth connection
 * included.
 *
 * While an assistant works on a request nothing is read through the person's
 * name alone: the request is handed in, and it opens the talks only while it
 * is open and was asked by this person in their own talk
 * (ws_talk_read_refused()), never one asked in a channel.
 *
 * @param array      $viewer  ws_viewer(), or ws_ai_viewer() with $request
 * @param array|null $request the ws_ai_requests row being answered, as the
 *                            database holds it
 * @return array[] talk id => id, kind, assistant, created_by, era_floor, era_continues
 */
function ws_conversation_talks($viewer, $request = null)
{
    $me = is_array($viewer) ? (int) ($viewer['id'] ?? 0) : 0;

    if (($me <= 0) || !ws_talk_ready() || !ws_eras_ready()) {
        return array();
    }

    if ($request === null) {
        if (!empty($viewer['of_request']) || ws_request_carried()) {
            return array();
        }
    } else {
        $asked_in = ws_channel((int) ($request['channel_id'] ?? 0));

        if (((int) ($request['requested_by'] ?? 0) !== $me) || (ws_talk_read_refused($request, $asked_in) !== '') || !ws_talk_asker_reads($viewer, $asked_in)) {
            return array();
        }
    }

    $talks = array();

    foreach ((array) db_items("SELECT c.id, c.kind, c.assistant, c.created_by, c.era_floor, " . (ws_conversations_linked() ? 'c.era_continues' : '0 AS era_continues') . "
        FROM ws_channel_members m
        INNER JOIN ws_channels c ON c.id = m.channel_id AND c.kind = 'assistant' AND c.created_by = '" . $me . "'
        WHERE m.user_id = '" . $me . "'
        ORDER BY c.id") as $talk) {
        $assistant = (string) $talk['assistant'];

        // With a request the gate above has asked who reads; the assistant's
        // application calls then, which ws_talk_can_read() refuses.
        $reads = ($request === null)
            ? ws_talk_can_read($viewer, $talk)
            : ((ws_talk_model_id($assistant) > 0) || ws_talk_assistant_on($assistant));

        if ($reads && ws_talk_assistant_known($assistant)) {
            $talks[(int) $talk['id']] = $talk;
        }
    }

    return $talks;
}

/**
 * What a conversation's key names. Pure.
 *
 * @param mixed $key "12" or "now-7"
 * @return array era, talk: one of them above 0, both 0 for anything else
 */
function ws_conversation_key($key)
{
    $found = is_scalar($key) && preg_match('/^(now-)?([1-9][0-9]{0,9})$/D', (string) $key, $match);

    return array(
        'era'  => ($found && ($match[1] === '')) ? (int) $match[2] : 0,
        'talk' => ($found && ($match[1] !== '')) ? (int) $match[2] : 0,
    );
}

/**
 * The parts of a conversation, oldest first, from its newest kept one. A
 * part is written after the one it continues, so a link counts only to a
 * lower id: a row that names itself or a later one ends the walk there, and
 * so does a part that was not read (gone, or not this person's). Pure.
 *
 * @param array[] $rows era id => id, continues_id
 * @param int     $id   the newest kept part
 * @return array[] the rows walked
 */
function ws_conversation_walk($rows, $id)
{
    $parts = array();
    $id = (int) $id;

    while (($id > 0) && isset($rows[$id])) {
        $parts[] = $rows[$id];
        $next = (int) $rows[$id]['continues_id'];
        $id = ($next < $id) ? $next : 0;
    }

    return array_reverse($parts);
}

/**
 * The columns of a kept conversation the readers use.
 *
 * @return string SQL, for ws_channel_eras as e
 */
function ws_conversation_columns_sql()
{
    return 'e.id, e.channel_id, e.title, e.first_message_id, e.last_message_id, e.message_count, e.started_at, e.ended_at, '
        . (ws_conversations_linked() ? 'e.continues_id, e.pinned_at' : '0 AS continues_id, 0 AS pinned_at');
}

/**
 * The kept rows needed to walk from these ones: every part that continues
 * another, then those named that were not among them. Two queries, however
 * long a conversation is.
 *
 * @param array[] $talks ws_conversation_talks()
 * @param int[]   $ids   the newest kept parts
 * @return array[] era id => row
 */
function ws_conversation_kept($talks, $ids)
{
    if (!$talks) {
        return array();
    }

    $rows = array();
    $from = "SELECT " . ws_conversation_columns_sql() . " FROM ws_channel_eras e WHERE e.channel_id IN (" . implode(',', array_map('intval', array_keys($talks))) . ")";
    $wanted = array_map('intval', (array) $ids);

    if (ws_conversations_linked()) {
        foreach ((array) db_items($from . ' AND e.continues_id > 0') as $row) {
            $rows[(int) $row['id']] = $row;
            $wanted[] = (int) $row['continues_id'];
        }
    }

    $wanted = array_diff(array_unique(array_filter($wanted)), array_keys($rows));

    foreach ($wanted ? (array) db_items($from . ' AND e.id IN (' . implode(',', $wanted) . ')') : array() as $row) {
        $rows[(int) $row['id']] = $row;
    }

    return $rows;
}

/**
 * A kept row, or the conversation of now of a talk, as a part. Pure.
 *
 * @param array[] $talks ws_conversation_talks()
 * @param array   $row   a kept row; null for the conversation of now
 * @param int     $talk  the talk of now, without $row
 * @return array era (0: now), talk, assistant, first, last, title, lines, from, to, pinned_at
 */
function ws_conversation_part($talks, $row, $talk = 0)
{
    $now = !is_array($row);
    $talk = $now ? (int) $talk : (int) $row['channel_id'];

    return array(
        'era'       => $now ? 0 : (int) $row['id'],
        'talk'      => $talk,
        'assistant' => (string) $talks[$talk]['assistant'],
        'first'     => $now ? (int) $talks[$talk]['era_floor'] + 1 : (int) $row['first_message_id'],
        'last'      => $now ? WS_CONVERSATION_OPEN : (int) $row['last_message_id'],
        'title'     => $now ? '' : (string) $row['title'],
        'lines'     => $now ? 0 : (int) $row['message_count'],
        'from'      => $now ? 0 : (int) $row['started_at'],
        'to'        => $now ? 0 : (int) $row['ended_at'],
        'pinned_at' => $now ? 0 : (int) $row['pinned_at'],
    );
}

/**
 * The parts of the conversation a key names, oldest first.
 *
 * @param array[] $talks ws_conversation_talks()
 * @param string  $key   ws_conversation_key()
 * @return array[] ws_conversation_part(); empty for one not in these talks
 */
function ws_conversation_chain($talks, $key)
{
    $asked = ws_conversation_key($key);
    $talk = $asked['talk'];

    if (!$talks || ($talk && !isset($talks[$talk]))) {
        return array();
    }

    $newest = $talk ? (int) $talks[$talk]['era_continues'] : $asked['era'];
    $parts = array();

    foreach ($newest ? ws_conversation_walk(ws_conversation_kept($talks, array($newest)), $newest) : array() as $row) {
        $parts[] = ws_conversation_part($talks, $row);
    }

    if ($talk) {
        $parts[] = ws_conversation_part($talks, null, $talk);
    }

    return $parts;
}

/**
 * A conversation's parts as spans of lines, oldest first: the lines of a
 * part are its talk's with an id from first to last, both included. The
 * conversation of now ends in an open part, whose last is
 * WS_CONVERSATION_OPEN; it is there with no line written yet.
 *
 * @param array      $viewer  as ws_conversation_talks()
 * @param string     $key     ws_conversation_key()
 * @param array|null $request as ws_conversation_talks()
 * @return array[] ws_conversation_part(); empty for a conversation that is
 *                 gone or not this person's
 */
function ws_conversation_parts($viewer, $key, $request = null)
{
    return ws_conversation_chain(ws_conversation_talks($viewer, $request), $key);
}

/**
 * The condition that a row of ws_messages is a line of these parts.
 *
 * @param array[] $parts ws_conversation_parts(), not empty
 * @return string in brackets
 */
function ws_conversation_spans_sql($parts)
{
    return '(' . implode(' OR ', array_map(function ($part) {
        return "(channel_id = '" . (int) $part['talk'] . "' AND id >= '" . (int) $part['first'] . "' AND id <= '" . (int) $part['last'] . "')";
    }, $parts)) . ')';
}

/**
 * The names that the person's first line gives parts, in one query: its
 * first words on one line, a tag as the name it stands for, or the name of
 * a file sent without words.
 *
 * @param array   $viewer
 * @param array[] $parts  key => talk, first, last (of the viewer's own talks)
 * @param bool    $tagged false: a line that holds a tag gives no name
 * @return string[] key => name; no entry where the person wrote nothing
 */
function ws_conversation_first_words($viewer, $parts, $tagged = true)
{
    $keys = array_keys((array) $parts);
    $arms = array();

    foreach ($keys as $at => $key) {
        $part = $parts[$key];
        $arms[] = "SELECT * FROM (SELECT " . $at . " AS part, body, file_name FROM ws_messages
            WHERE channel_id = '" . (int) $part['talk'] . "' AND id >= '" . (int) $part['first'] . "' AND id <= '" . (int) $part['last'] . "'
                AND deleted_at = 0 AND sender_kind = 'user' AND sender_id = '" . (int) $viewer['id'] . "' AND (body <> '' OR file_name <> '')
            ORDER BY id LIMIT 1) part_" . $at;
    }

    $rows = $arms ? (array) db_items(implode(' UNION ALL ', $arms)) : array();
    $tokens = array();
    $names = array();

    foreach ($rows as $index => $row) {
        $found = ws_tokens((string) $row['body']);

        if ($found && !$tagged) {
            unset($rows[$index]);
            continue;
        }

        $tokens = array_merge($tokens, $found);
    }

    $refs = $tokens ? ws_refs_resolve($viewer, $tokens) : array();

    foreach ($rows as $row) {
        $words = ws_plain_line($viewer, (string) $row['body'], $refs);
        $name = ws_talk_cut(($words !== '') ? $words : (string) $row['file_name'], WS_CONVERSATION_NAME, true);

        if ($name !== '') {
            $names[$keys[(int) $row['part']]] = $name;
        }
    }

    return $names;
}

/**
 * The name "New conversation" keeps the talk's conversation of now under. A
 * first line that names a record or a person by a tag is kept without a
 * name: each read then says that name as its reader may see it that day.
 *
 * @param array $viewer  ws_viewer()
 * @param array $channel the talk
 * @return string '' when its person wrote nothing in it, or a tag
 */
function ws_conversation_name_now($viewer, $channel)
{
    $names = ws_conversation_first_words($viewer, array(array(
        'talk'  => (int) $channel['id'],
        'first' => ws_channel_floor((int) $channel['id']) + 1,
        'last'  => WS_CONVERSATION_OPEN,
    )), false);

    return $names[0] ?? '';
}

/**
 * The screens conversations were mostly asked on, in one query and one for
 * each kind a studio or canvas place names: the words of the place most
 * lines name, the later one of two alike. The records of one screen count
 * together.
 *
 * @param array   $viewer
 * @param array[] $chains key => parts (ws_conversation_part())
 * @return string[] key => words; no entry where no line has a place
 */
function ws_conversation_places($viewer, $chains)
{
    $keys = array_keys($chains);
    $arms = array();

    foreach ($keys as $at => $key) {
        foreach ($chains[$key] as $part) {
            $arms[] = "SELECT " . $at . " AS chain, asked_place, COUNT(*) AS lines_there, MAX(id) AS newest FROM ws_messages
                WHERE channel_id = '" . (int) $part['talk'] . "' AND id >= '" . (int) $part['first'] . "' AND id <= '" . (int) $part['last'] . "'
                    AND deleted_at = 0 AND asked_place <> ''
                GROUP BY asked_place";
        }
    }

    $counts = array();

    foreach ($arms ? (array) db_items(implode(' UNION ALL ', $arms)) : array() as $row) {
        $tag = explode(' ', (string) $row['asked_place'])[0];
        $seen = $counts[(int) $row['chain']][$tag] ?? array(0, 0);
        $counts[(int) $row['chain']][$tag] = array($seen[0] + (int) $row['lines_there'], max($seen[1], (int) $row['newest']));
    }

    $most = array();
    $tokens = array();

    foreach ($counts as $at => $tags) {
        arsort($tags);
        $place = ws_talk_place_parse((string) key($tags));

        if ($place) {
            $most[$keys[$at]] = $place;

            if ($place['kind'] !== '') {
                $tokens[] = array('sigil' => '#', 'type' => $place['kind'], 'id' => (int) $place['id']);
            }
        }
    }

    $kinds = $tokens ? ws_ref_types($viewer) : array();
    $refs = $tokens ? ws_refs_resolve($viewer, $tokens) : array();
    $words = array();

    foreach ($most as $key => $place) {
        $kind_name = (string) ($kinds[$place['kind']]['label'] ?? '');
        $ref = $refs[$place['kind'] . ':' . $place['id']] ?? array();
        $label = (($kind_name !== '') && !empty($ref['known']) && empty($ref['gone'])) ? trim((string) $ref['label']) : '';
        $screen = (string) (ws_talk_place_screens()[$place['screen']] ?? '');
        $words[$key] = ws_talk_place_words($place, ($screen !== '') ? lang($screen) : '', $kind_name, $label);
    }

    return $words;
}

/**
 * Conversations as the list draws them, one row each.
 *
 * @param array   $viewer
 * @param array[] $chains key => parts, oldest first
 * @return array[] key, now, talk, assistant and assistant_name (of its
 *                 newest part), title ('' when its person wrote no word),
 *                 place ('' for none), lines, from, at (its last line's
 *                 time), pinned_at, parts
 */
function ws_conversation_rows($viewer, $chains)
{
    $unnamed = array();
    $last = array();

    foreach ($chains as $key => $parts) {
        foreach ($parts as $at => $part) {
            if ($part['title'] === '') {
                $unnamed[$key . ':' . $at] = $part;
            }
        }

        $last[] = $part['era'] ? $part['last'] : (int) ($part['newest'] ?? 0);
    }

    $last = array_filter($last);
    $times = $last ? array_column((array) db_items("SELECT id, created_at FROM ws_messages WHERE id IN (" . implode(',', $last) . ")"), 'created_at', 'id') : array();

    $words = ws_conversation_first_words($viewer, $unnamed);
    $places = ws_conversation_places($viewer, $chains);
    $rows = array();

    foreach ($chains as $key => $parts) {
        $newest = $parts[count($parts) - 1];
        $said = array();

        foreach ($parts as $at => $part) {
            $said[$at] = $words[$key . ':' . $at] ?? '';
        }

        $title = ws_conversation_title($parts, $said);

        $rows[] = array(
            'key'            => (string) $key,
            'now'            => $newest['era'] === 0,
            'talk'           => $newest['talk'],
            'assistant'      => $newest['assistant'],
            'assistant_name' => ws_talk_assistant_name($newest['assistant']),
            'title'          => $title,
            'place'          => $places[$key] ?? '',
            'lines'          => array_sum(array_column($parts, 'lines')),
            'from'           => $parts[0]['from'],
            'at'             => (int) ($times[$newest['era'] ? $newest['last'] : (int) ($newest['newest'] ?? 0)] ?? $newest['to']),
            'pinned_at'      => $newest['pinned_at'],
            'parts'          => $parts,
        );
    }

    return $rows;
}

/**
 * Whether a later kept part of this person's goes on from a kept one: the
 * list shows that later one, under its own key.
 *
 * @param array $viewer
 * @param int   $era_id
 * @return bool
 */
function ws_conversation_later($viewer, $era_id)
{
    return ws_conversations_linked()
        && ((int) db_value("SELECT COUNT(*) FROM ws_channel_eras later INNER JOIN ws_channels c ON c.id = later.channel_id AND c.kind = 'assistant' AND c.created_by = '" . (int) $viewer['id'] . "' WHERE later.continues_id = '" . (int) $era_id . "'") > 0);
}

/**
 * The refusal of a kept part that was gone on with since, in another window.
 *
 * @return string
 */
function ws_conversation_continued_text()
{
    return lang('This conversation was continued already. Open Conversations again to find where it stands.');
}

/**
 * The name of a conversation: the one its newest named part was given, else
 * the words it began with, so that it keeps them while it is gone on with.
 * Pure.
 *
 * @param array[]  $parts oldest first
 * @param string[] $words the first words of each part, by its place in $parts
 * @return string
 */
function ws_conversation_title($parts, $words)
{
    $names = array_filter(array_column($parts, 'title'), 'strlen');

    if ($names) {
        return (string) end($names);
    }

    ksort($words);

    return (string) (array_values(array_filter($words, 'strlen'))[0] ?? '');
}

/**
 * What was written since each talk's last "New conversation", in one query.
 *
 * @param array[] $talks ws_conversation_talks()
 * @return array[] talk id => written, newest (a line's id), started_at
 */
function ws_conversations_written($talks)
{
    $arms = array();

    foreach ($talks as $id => $talk) {
        $arms[] = "SELECT " . (int) $id . " AS talk, MAX(id) AS newest, MIN(created_at) AS started_at, " . ws_era_written_sql() . " AS written
            FROM ws_messages WHERE channel_id = '" . (int) $id . "' AND id > '" . (int) $talk['era_floor'] . "'";
    }

    return array_column($arms ? (array) db_items(implode(' UNION ALL ', $arms)) : array(), null, 'talk');
}

/**
 * The parts of a conversation of now with what was written in the open one.
 * Pure.
 *
 * @param array[] $parts   oldest first, the open one last
 * @param array   $written the talk's row of ws_conversations_written()
 * @return array[] empty when nothing was written and nothing is continued
 */
function ws_conversation_now_counted($parts, $written)
{
    if ((count($parts) === 1) && ((int) ($written['written'] ?? 0) === 0)) {
        return array();
    }

    $parts[count($parts) - 1]['lines'] = (int) ($written['written'] ?? 0);
    $parts[count($parts) - 1]['from'] = (int) ($written['started_at'] ?? 0);
    $parts[count($parts) - 1]['newest'] = (int) ($written['newest'] ?? 0);

    return $parts;
}

/**
 * The conversations of now, each as its parts, the one written in last
 * first: of every talk with a line since its last "New conversation", or
 * that continues a kept one.
 *
 * @param array[] $talks ws_conversation_talks()
 * @param array[] $kept  ws_conversation_kept() of what they continue
 * @return array[] key => parts
 */
function ws_conversations_now($talks, $kept)
{
    $written = ws_conversations_written($talks);
    $newest = array();
    $chains = array();

    foreach ($talks as $id => $talk) {
        $parts = array();

        foreach (ws_conversation_walk($kept, (int) $talk['era_continues']) as $row) {
            $parts[] = ws_conversation_part($talks, $row);
        }

        $parts[] = ws_conversation_part($talks, null, $id);
        $parts = ws_conversation_now_counted($parts, $written[$id] ?? array());

        if ($parts) {
            $chains['now-' . $id] = $parts;
            $newest['now-' . $id] = (int) ($written[$id]['newest'] ?? 0);
        }
    }

    arsort($newest);

    return array_replace($newest, $chains);
}

/**
 * A page of the person's conversations over all their talks: the pinned ones
 * first, then the others, each newest first by its last line; a
 * continued one is one row, its newest part. The conversations of now are
 * told apart, with the first page only.
 *
 * The next page is asked by a key, the group and the last line's id of the
 * last one shown: a line belongs to one conversation and line ids grow over
 * all talks, so one put away or deleted between two pages moves none of the
 * others.
 *
 * @param array  $viewer ws_viewer()
 * @param string $before the page before's "next"; '' for the first
 * @return array now, rows (ws_conversation_rows()), next ('' at the end)
 */
function ws_conversations($viewer, $before = '')
{
    $talks = ws_conversation_talks($viewer);
    $first = ((string) $before === '');

    if (!$talks || (!$first && !preg_match('/^(pinned|kept)-([1-9][0-9]{0,9})$/D', (string) $before, $from))) {
        return array('now' => array(), 'rows' => array(), 'next' => '');
    }

    $in = implode(',', array_map('intval', array_keys($talks)));
    $linked = ws_conversations_linked();
    $continued = array_filter(array_map('intval', array_column($talks, 'era_continues')));
    $where = "e.channel_id IN (" . $in . ")";

    if ($linked) {
        // Only the newest part of a continued conversation is a row.
        $where .= " AND NOT EXISTS (SELECT 1 FROM ws_channel_eras later
            WHERE later.continues_id = e.id AND later.id > e.id AND later.channel_id IN (" . $in . "))"
            . ($continued ? ' AND e.id NOT IN (' . implode(',', $continued) . ')' : '');
    }

    if (!$first) {
        $older = 'e.last_message_id < ' . (int) $from[2];
        $where .= !$linked ? ' AND ' . $older
            : (($from[1] === 'pinned') ? ' AND (e.pinned_at = 0 OR ' . $older . ')' : ' AND e.pinned_at = 0 AND ' . $older);
    }

    $page = (array) db_items("SELECT " . ws_conversation_columns_sql() . " FROM ws_channel_eras e
        WHERE " . $where . "
        ORDER BY " . ($linked ? '(e.pinned_at > 0) DESC, ' : '') . "e.last_message_id DESC
        LIMIT " . (WS_CONVERSATIONS_PAGE + 1));
    $more = count($page) > WS_CONVERSATIONS_PAGE;
    $page = array_slice($page, 0, WS_CONVERSATIONS_PAGE);
    $kept = array_column($page, null, 'id');

    if (array_filter(array_column($page, 'continues_id')) || ($first && $continued)) {
        $kept += ws_conversation_kept($talks, $first ? $continued : array());
    }

    $now = $first ? ws_conversations_now($talks, $kept) : array();
    $chains = $now;

    foreach ($page as $row) {
        foreach (ws_conversation_walk($kept, (int) $row['id']) as $part) {
            $chains[(int) $row['id']][] = ws_conversation_part($talks, $part);
        }
    }

    $rows = ws_conversation_rows($viewer, $chains);
    $last = $page ? $page[count($page) - 1] : null;

    return array(
        'now'  => array_slice($rows, 0, count($now)),
        'rows' => array_slice($rows, count($now)),
        'next' => $more ? (((int) $last['pinned_at'] > 0) ? 'pinned-' : 'kept-') . (int) $last['last_message_id'] : '',
    );
}

/**
 * One conversation as the list draws it, by its key: what stands above a
 * past one that is read, and what an action on one starts from.
 *
 * @param array      $viewer  as ws_conversation_talks()
 * @param string     $key     ws_conversation_key()
 * @param array|null $request as ws_conversation_talks()
 * @return array|null a row of ws_conversation_rows(); null for one that is
 *                    gone or not this person's
 */
function ws_conversation($viewer, $key, $request = null)
{
    $talks = ws_conversation_talks($viewer, $request);
    $parts = ws_conversation_chain($talks, $key);
    $talk = ws_conversation_key($key)['talk'];

    if ($parts && $talk) {
        $parts = ws_conversation_now_counted($parts, ws_conversations_written(array($talk => $talks[$talk]))[$talk] ?? array());
    }

    return $parts ? ws_conversation_rows($viewer, array((string) $key => $parts))[0] : null;
}
