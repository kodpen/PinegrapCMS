<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - one search box for the whole workspace, opened with Ctrl+K (or
 * the magnifier of the rail) on every workspace screen. What is typed is
 * looked for in the channels, the messages, the decisions, the tasks, the
 * notes, the files posted in channels and the records a tag may point at,
 * and the answer comes back in groups of a few lines each.
 *
 * Each group asks the function its own screen asks - ws_tasks_list(),
 * ws_notes_list(), ws_ref_search(), ws_channels_for() - so whatever decides
 * who may see what there decides it here too. The messages, the decisions and
 * the files are read the way ws_message_search() reads messages
 * (ws_message_readable_rows()), newest first, each one kept only when
 * its channel is open to the reader (ws_can_read_channel()), and without the
 * ones the reader deleted for themselves.
 *
 * A first character changes what is looked for: # a record (with the kind's
 * prefix, "#sip 1042", only that kind), @ a person of the team, / one of the
 * writing box's commands. Words such as "new product" ("yeni ürün") also
 * offer to make one, in the record drawer's new mode (quick_edit.php). The
 * screen side is assets/js/workspace_palette.js.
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
 * Lines per group unless the screen asks for fewer.
 */
define('WS_PALETTE_LIMIT', 8);

/**
 * The most lines one group gives when it is asked for alone ("Show more").
 */
define('WS_PALETTE_MOST', 500);

/**
 * The groups of an answer, in the order they are shown.
 *
 * @return array key => title, icon
 */
function ws_palette_groups()
{
    return array(
        'channels'  => array('title' => lang('Channels'), 'icon' => 'bi-hash'),
        'messages'  => array('title' => lang('Messages'), 'icon' => 'bi-chat-left-text'),
        'decisions' => array('title' => lang('Decisions'), 'icon' => 'bi-patch-check'),
        'tasks'     => array('title' => lang('Tasks'), 'icon' => 'bi-check2-square'),
        'notes'     => array('title' => lang('Notes'), 'icon' => 'bi-journal-text'),
        'files'     => array('title' => lang('Files'), 'icon' => 'bi-paperclip'),
        'records'   => array('title' => lang('Panel records'), 'icon' => 'bi-tags'),
    );
}

/**
 * What is being looked for, read off the first character: # records, @
 * people, / commands, anything else every group.
 *
 * @param string $q
 * @return array mode (all | records | people | commands), query (without the character)
 */
function ws_palette_mode($q)
{
    $q = trim(preg_replace('/\s+/u', ' ', (string) $q));
    $first = mb_substr($q, 0, 1);
    $modes = array('#' => 'records', '@' => 'people', '/' => 'commands');

    if (isset($modes[$first])) {
        return array('mode' => $modes[$first], 'query' => trim(mb_substr($q, 1)));
    }

    return array('mode' => 'all', 'query' => $q);
}

/**
 * What a text column is searched in: the column itself and, for more than
 * one word, the column as a line of the answer reads it. A line end, a
 * doubled blank or a bold mark between two words is not seen there, so words
 * that stand next to each other on the screen are found together. Pure.
 *
 * @param string $column a column name the caller wrote, never input
 * @param string $query
 * @return string[] SQL expressions
 */
function ws_palette_text_columns($column, $query)
{
    if (!preg_match('/\S\s+\S/u', (string) $query)) {
        return array($column);
    }

    $line = "REPLACE(REPLACE(REPLACE(" . $column . ", '**', ''), CHAR(13), ' '), CHAR(10), ' ')";

    // Twice: a blank line with its two line ends is up to four blanks.
    return array($column, "REPLACE(REPLACE(" . $line . ", '  ', ' '), '  ', ' ')");
}

/**
 * The condition that finds the words in a message's text, the Turkish i
 * folded (ws_text_like_sql()), over line ends and bold marks too.
 *
 * @param string      $column  a column name the caller wrote, never input
 * @param string      $query
 * @param string|null $charset as for ws_text_like_sql()
 * @return string parenthesised SQL condition
 */
function ws_palette_text_sql($column, $query, $charset = null)
{
    return '(' . implode(' OR ', array_map(function ($expression) use ($query, $charset) {
        return ws_text_like_sql($expression, $query, $charset);
    }, ws_palette_text_columns($column, $query))) . ')';
}

/**
 * The part of a long text around the place the words are found, so a line
 * shows why it matched; two parts where they stand far apart.
 *
 * @param string $text   plain text
 * @param string $query
 * @param int    $length characters at most, the ellipses included
 * @return string
 */
function ws_palette_snippet($text, $query, $length = 120)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
    $length = max(20, (int) $length);

    if (mb_strlen($text) <= $length) {
        return $text;
    }

    $text = ws_search_composed($text);
    $whole = ws_search_whole($query);
    $at = ($whole !== '') ? mb_strpos(ws_search_fold($text), ws_search_fold(ws_search_composed($whole)), 0, 'UTF-8') : false;

    if ($at !== false) {
        return ws_palette_cut($text, $at, $length);
    }

    // The words stand apart: the part that shows most of them, and where
    // some are far from it a second part with those.
    $places = array_filter(ws_search_places($text, $query));
    $near = ws_palette_nearest($places, (int) ($length / 2));

    if (count($near['words']) === count($places)) {
        return ws_palette_cut($text, $near['at'], $length);
    }

    $near = ws_palette_nearest($places, (int) ($length / 4));
    $rest = ws_palette_nearest(array_diff_key($places, array_flip($near['words'])), (int) ($length / 4));
    $first = min($near['at'], $rest['at']);
    $second = max($near['at'], $rest['at']);

    if (($second - $first) < (int) ($length / 2)) {
        return ws_palette_cut($text, $first, $length);
    }

    $half = (int) ($length / 2);

    return str_replace('……', ' … ', ws_palette_cut($text, $first, $half) . ws_palette_cut($text, $second, $length - $half));
}

/**
 * The place from which the most words can be read within so many characters,
 * the earliest of them. Pure.
 *
 * @param array $places for each word where it stands (ws_search_places())
 * @param int   $width
 * @return array at (0 when there is no word), words (keys of $places)
 */
function ws_palette_nearest($places, $width)
{
    $best = array('at' => 0, 'words' => array());
    $starts = $places ? array_unique(array_merge(...array_values($places))) : array();

    sort($starts);

    foreach ($starts as $start) {
        $words = array();

        foreach ($places as $word => $stands) {
            foreach ($stands as $at) {
                if (($at >= $start) && ($at < ($start + $width))) {
                    $words[] = $word;
                    break;
                }
            }
        }

        if (count($words) > count($best['words'])) {
            $best = array('at' => $start, 'words' => $words);
        }
    }

    return $best;
}

/**
 * A part of a text around a place in it, cut at a word where it can be, an
 * ellipsis where something is left out. Pure.
 *
 * @param string $text
 * @param int    $at
 * @param int    $length characters at most, the ellipses included
 * @return string
 */
function ws_palette_cut($text, $at, $length)
{
    // Found near the start, or not at all: the start of the text.
    if ($at < (int) ($length / 3)) {
        return rtrim(mb_substr($text, 0, $length - 1)) . '…';
    }

    $start = $at - (int) ($length / 3);
    $space = mb_strpos($text, ' ', $start);

    if (($space !== false) && ($space < $at)) {
        $start = $space + 1;
    }

    $piece = mb_substr($text, $start, $length - 2);

    return '…' . rtrim($piece) . ((($start + mb_strlen($piece)) < mb_strlen($text)) ? '…' : '');
}

/**
 * Messages that match, newest first, of the channels this person can read:
 * read the way ws_message_search() reads them (the channel of every row is
 * asked about, and only a readable one's rows are kept), without the ones the
 * person deleted for themselves.
 *
 * @param array  $viewer
 * @param string $where      the extra condition, built from escaped values
 * @param int    $channel_id 0 for every channel; a channel takes in its
 *                           discussions (ws_channel_search_ids())
 * @param int    $limit
 * @return array[] rows of ws_messages, each with _channel (the channel row)
 */
function ws_palette_message_rows($viewer, $where, $channel_id, $limit)
{
    // A few more than shown: some may be hidden from this person.
    $visible = ws_message_readable_rows($viewer, $where . ws_channel_search_sql(ws_channel_search_ids($channel_id)), $limit * 2);

    $hidden = ws_message_hidden_ids($viewer['id'], array_map(function ($row) { return (int) $row['id']; }, $visible));
    $out = array();

    foreach ($visible as $row) {
        if (!isset($hidden[(int) $row['id']])) {
            $out[] = $row;
        }

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * Who wrote a message, as a name.
 *
 * @param array $row
 * @param array $people ws_message_rows_senders() people
 * @param array $mail   ws_message_rows_senders() mail
 * @return string
 */
function ws_palette_sender_name($row, $people, $mail = array())
{
    return (string) (ws_message_row_sender($row, $people, $mail)['name'] ?? '');
}

/**
 * Where a found message was written, as its line says it: a channel by its
 * name after a #; a direct message, whose channel row has no name, by the
 * other person (ws_record_ref_where()), else "Direct message". Pure.
 *
 * @param array  $channel    the channel row (kind, name)
 * @param string $other_name a direct message's other person, '' for none
 * @return string
 */
function ws_palette_where($channel, $other_name)
{
    $where = ws_record_ref_where($channel, $other_name);

    return in_array((string) ($channel['kind'] ?? ''), array('direct', 'assistant'), true) ? $where['name'] : '#' . $where['name'];
}

/**
 * Message rows as lines of the answer.
 *
 * @param array   $viewer
 * @param array[] $rows   with _channel
 * @param string  $type   message | decision | file
 * @param string  $query
 * @return array[]
 */
function ws_palette_message_items($viewer, $rows, $type, $query)
{
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $files = array();

    foreach ($rows as $row) {
        if ((int) $row['file_id'] > 0) {
            $files[] = (int) $row['file_id'];
        }
    }

    list($people, $mail) = ws_message_rows_senders($rows);
    $stored = array();

    if (!empty($files)) {
        foreach ((array) db_items("SELECT id, name FROM files WHERE id IN (" . implode(',', array_unique($files)) . ")") as $file) {
            $stored[(int) $file['id']] = (string) $file['name'];
        }
    }

    // A voice message found by its transcript shows the transcript.
    $heard = function_exists('ws_voice_transcripts') ? ws_voice_transcripts($rows) : array();
    $wheres = array();
    $out = array();

    foreach ($rows as $row) {
        $channel = $row['_channel'];
        $link = $base . 'workspace.php?channel=' . (int) $channel['id'] . '&message=' . (int) $row['id'];
        $text = ws_plain_text($viewer, (string) $row['body']);
        $title = ws_palette_snippet($text, $query, 140);
        $file_url = '';
        $voice = isset($heard[(int) $row['file_id']]) ? ws_voice_found_in_transcript($text, $heard[(int) $row['file_id']], $query) : '';

        if (($voice !== '') && ($type !== 'file')) {
            $title = lang('Voice message') . ': ' . ws_palette_snippet($voice, $query, 120);
        }

        if ($type === 'file') {
            $title = (string) $row['file_name'];
            $file_url = isset($stored[(int) $row['file_id']]) ? PATH . encode_url_path($stored[(int) $row['file_id']]) : '';
        } elseif (($title === '') && ((string) $row['file_name'] !== '')) {
            $title = (string) $row['file_name'];
        }

        // Read once per channel: a direct message names the other person.
        if (!array_key_exists((int) $channel['id'], $wheres)) {
            $other = ((string) ($channel['kind'] ?? '') === 'direct') ? ws_direct_other_id($channel, (int) $viewer['id']) : 0;
            $wheres[(int) $channel['id']] = ws_palette_where($channel, ($other > 0) ? ws_person_name($other) : '');
        }

        $sub = array($wheres[(int) $channel['id']]);
        $sender = ws_palette_sender_name($row, $people, $mail);

        if ($sender !== '') {
            $sub[] = $sender;
        }

        // A file found by the line written with it says so.
        if (($type === 'file') && ($voice !== '')) {
            $sub[] = ws_palette_snippet($voice, $query, 60);
        } elseif (($type === 'file') && ($text !== '')) {
            $sub[] = ws_palette_snippet($text, $query, 60);
        }

        $out[] = array(
            'type'       => $type,
            'id'         => (int) $row['id'],
            'title'      => $title,
            'sub'        => implode(' · ', $sub),
            'date'       => ws_time_label($row['created_at']),
            'icon'       => ($type === 'decision') ? 'bi-patch-check' : (($type === 'file') ? 'bi-file-earmark' : (($voice !== '') ? 'bi-mic' : 'bi-chat-left-text')),
            'url'        => ($type === 'file') ? $file_url : $link,
            'message_url' => $link,
            'channel_id' => (int) $channel['id'],
            'message_id' => (int) $row['id'],
        );
    }

    return $out;
}

/**
 * The channels whose name and subject hold the words: the open ones, then
 * the archived ones, each of those saying so.
 *
 * @param array  $viewer
 * @param string $query
 * @param int    $limit
 * @return array[]
 */
function ws_palette_channels($viewer, $query, $limit)
{
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $out = array();

    $channels = array_merge(ws_channels_for($viewer), array_map(function ($channel) {
        return array('_archived' => true) + $channel;
    }, ws_channels_for($viewer, true)));

    foreach ($channels as $channel) {
        if (!ws_search_holds($channel['name'] . "\n" . $channel['topic'], $query)) {
            continue;
        }

        $out[] = array(
            'type'       => 'channel',
            'id'         => (int) $channel['id'],
            'title'      => (string) $channel['name'],
            'sub'        => implode(' · ', array_filter(array(
                !empty($channel['_archived']) ? lang('Archived channel') : '',
                ws_palette_snippet((string) $channel['topic'], $query, 90),
            ), 'strlen')),
            'date'       => ($channel['last_message_at'] > 0) ? ws_time_label($channel['last_message_at']) : '',
            'icon'       => (string) $channel['icon'],
            'badge'      => (string) $channel['icon_badge'],
            'url'        => $base . 'workspace.php?channel=' . (int) $channel['id'],
            'channel_id' => (int) $channel['id'],
            'joined'     => (bool) $channel['joined'],
        );

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * The task a search asks for by its number, as the screens write it: "T-41",
 * in the language of the screen or in English, since a number copied into an
 * e-mail keeps the letter it was written with. Pure but for the language.
 *
 * @param string $query
 * @return int 0 when the words are no task number
 */
function ws_task_number_asked($query)
{
    $letters = array_unique(array('T', 'G', 'A', lang('T')));

    return preg_match('/^(?:' . implode('|', array_map('preg_quote', $letters)) . ')-([1-9][0-9]{0,8})$/iu', trim((string) $query), $match) ? (int) $match[1] : 0;
}

/**
 * The tasks whose title holds the words, and the task whose number was typed
 * before them, of those the person may see
 * (ws_tasks_list() asks ws_can_see_task() of each).
 *
 * @param array  $viewer
 * @param string $query
 * @param int    $channel_id 0 for every channel
 * @param int    $limit
 * @return array[]
 */
function ws_palette_tasks($viewer, $query, $channel_id, $limit)
{
    $number = ws_task_number_asked($query);
    $tasks = array();
    $after = null;

    if ($number > 0) {
        $tasks = array_column(ws_tasks_list($viewer, array(
            'scope'      => ((int) $channel_id > 0) ? 'channel' : 'all',
            'channel_id' => (int) $channel_id,
            'status'     => 'all',
            'ids'        => array($number),
        )), null, 'id');
    }

    // The titles that hold the whole phrase first, then every title that
    // holds the words. The list drops the tasks the person may not see after
    // reading them: it is read on from where it ended until there are lines
    // enough.
    $whole = ws_search_whole($query);

    foreach (($whole !== '') ? array('"' . $whole . '"', $query) : array($query) as $words) {
        do {
            // One found before is written once, at its first place.
            $tasks += array_column(ws_tasks_list($viewer, array(
                'scope'      => ((int) $channel_id > 0) ? 'channel' : 'all',
                'channel_id' => (int) $channel_id,
                'status'     => 'all',
                'search'     => $words,
                'limit'      => max($limit, 40),
                'after'      => $after,
            ), $after), null, 'id');
        } while (!empty($after) && (count($tasks) < $limit));

        $after = null;
    }

    $channels = array();
    $out = array();

    foreach (array_slice($tasks, 0, $limit) as $task) {
        $sub = array($task['number'], $task['status_label']);
        $id = (int) $task['channel_id'];

        // Somebody on a task may see it without reading its channel: the
        // channel's name is said only to those who may read it.
        if ($id > 0) {
            if (!array_key_exists($id, $channels)) {
                $channel = ws_channel($id);
                $channels[$id] = ($channel && ws_can_read_channel($viewer, $channel)) ? (string) $channel['name'] : '';
            }

            if ($channels[$id] !== '') {
                $sub[] = '#' . $channels[$id];
            }
        }

        $names = array();

        foreach (array_slice($task['assignees'], 0, 3) as $person) {
            $names[] = $person['name'];
        }

        if (!empty($names)) {
            $sub[] = implode(', ', $names);
        }

        $out[] = array(
            'type'    => 'task',
            'id'      => (int) $task['id'],
            'title'   => (string) $task['title'],
            'sub'     => implode(' · ', $sub),
            'date'    => ($task['due_date'] !== null) ? (string) $task['due_label'] : '',
            'overdue' => (bool) $task['overdue'],
            'done'    => !$task['open'],
            'icon'    => 'bi-check2-square',
            'url'     => (string) $task['url'],
        );
    }

    return $out;
}

/**
 * The person's notes and the ones shared with them that hold the words
 * (ws_notes_list()): the ones with the whole phrase, then the others, the
 * latest change first.
 *
 * @param array  $viewer
 * @param string $query
 * @param int    $limit
 * @return array[]
 */
function ws_palette_notes($viewer, $query, $limit)
{
    if (!function_exists('ws_notes_ready') || !ws_notes_ready()) {
        return array();
    }

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $lists = ws_notes_list($viewer, $query);
    $notes = array_merge($lists['mine'], $lists['shared']);

    $first = ws_notes_phrase_ids($notes, $query);

    usort($notes, function ($a, $b) use ($first) {
        return (isset($first[(int) $b['id']]) <=> isset($first[(int) $a['id']])) ?: (($b['updated_at'] <=> $a['updated_at']) ?: ($b['id'] <=> $a['id']));
    });

    $out = array();

    foreach (array_slice($notes, 0, $limit) as $note) {
        $sub = array();

        if (($note['access'] !== 'owner') && $note['owner']) {
            $sub[] = $note['owner']['name'];
        }

        if ($note['excerpt'] !== '') {
            $sub[] = ws_palette_snippet($note['excerpt'], $query, 90);
        }

        $out[] = array(
            'type'  => 'note',
            'id'    => (int) $note['id'],
            'title' => (string) $note['name'],
            'sub'   => implode(' · ', $sub),
            'date'  => (string) $note['updated'],
            'icon'  => 'bi-journal-text',
            'url'   => $base . 'workspace_notes.php?note=' . (int) $note['id'],
        );
    }

    return $out;
}

/**
 * The kind of record "#sip 1042" asks for: a kind's prefix and something
 * after it. Only the kinds the person may tag count.
 *
 * @param array  $types ws_ref_types()
 * @param string $query what follows the #
 * @return array type ('' for every kind), query
 */
function ws_palette_record_type($types, $query)
{
    $words = explode(' ', trim((string) $query), 2);

    if ((count($words) === 2) && (trim($words[1]) !== '')) {
        $prefix = ws_lower($words[0]);

        foreach ($types as $key => $info) {
            if (!empty($info['record']) && in_array($prefix, (array) $info['prefixes'], true)) {
                return array('type' => $key, 'query' => trim($words[1]));
            }
        }
    }

    return array('type' => '', 'query' => trim((string) $query));
}

/**
 * The records a tag may point at (orders, products, contacts, invoices...)
 * that match, with the address of their own screen. The workspace's own
 * kinds - tasks, channels, plan items - have groups of their own.
 *
 * @param array      $viewer
 * @param string     $query
 * @param int        $limit
 * @param string     $type   one kind, '' for every kind
 * @param array|null $only   the kinds that may be looked in, null for all
 * @return array[]
 */
function ws_palette_records($viewer, $query, $limit, $type = '', $only = null)
{
    $types = ws_ref_types($viewer);
    $kinds = array();

    foreach ($types as $key => $info) {
        if (!empty($info['record']) && (($only === null) || in_array($key, $only, true))) {
            $kinds[] = $key;
        }
    }

    if (empty($kinds) || (($type !== '') && !in_array($type, $kinds, true))) {
        return array();
    }

    $found = ($type !== '')
        ? ws_ref_search($viewer, $type, $query, $limit)
        : ws_ref_search($viewer, 'all', $query, $limit, $kinds);

    $tokens = array();

    foreach ($found as $item) {
        $tokens[] = array('sigil' => '#', 'type' => $item['type'], 'id' => (int) $item['id']);
    }

    $resolved = ws_refs_resolve($viewer, $tokens);
    $out = array();

    foreach (array_slice($found, 0, $limit) as $item) {
        $ref = $resolved[$item['type'] . ':' . (int) $item['id']] ?? null;

        $out[] = array(
            'type'        => 'record',
            'record_type' => (string) $item['type'],
            'id'          => (int) $item['id'],
            'title'       => (string) $item['label'],
            'sub'         => (($type !== '') && isset($types[$type])) ? trim($types[$type]['label'] . ' · ' . $item['meta'], ' ·') : (string) $item['meta'],
            'date'        => '',
            'icon'        => (string) $item['icon'],
            'url'         => $ref ? (string) $ref['url'] : '',
        );
    }

    return $out;
}

/**
 * People in the order an @ search lists them: those in the channel open on
 * the screen first, then by name in the Turkish alphabet's order (ç right
 * after c, ı before i, ş after s): a byte order put "Çağla" and "Şule" after
 * "Zeynep". Equal names keep the order they came in. Pure.
 *
 * @param array[] $people  each with id and name
 * @param array   $members user id => anything, the open channel's people
 * @return array[]
 */
function ws_palette_people_order($people, $members)
{
    $people = array_values((array) $people);
    $keys = array();
    // "{" sorts after every lower-case letter, so "c{" stands between c and d.
    $letters = array('ç' => 'c{', 'ğ' => 'g{', 'ı' => 'h{', 'ö' => 'o{', 'ş' => 's{', 'ü' => 'u{', 'â' => 'a', 'î' => 'i', 'û' => 'u');

    foreach ($people as $index => $person) {
        $keys[$index] = array(isset($members[(int) $person['id']]) ? 0 : 1, strtr(ws_lower((string) $person['name']), $letters), $index);
    }

    uksort($people, function ($a, $b) use ($keys) {
        return ($keys[$a][0] <=> $keys[$b][0]) ?: (strcmp($keys[$a][1], $keys[$b][1]) ?: ($keys[$a][2] <=> $keys[$b][2]));
    });

    return array_values($people);
}

/**
 * The people of the team whose name matches; those in the channel open on
 * the screen first.
 *
 * @param array  $viewer
 * @param string $query
 * @param int    $channel_id
 * @param int    $limit
 * @return array[]
 */
function ws_palette_people($viewer, $query, $channel_id, $limit)
{
    $members = array();

    if ((int) $channel_id > 0) {
        $channel = ws_channel($channel_id);

        if ($channel && ws_can_read_channel($viewer, $channel)) {
            $members = array_flip(array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . (int) $channel_id . "'")));
        }
    }

    $people = array();

    foreach (ws_team_members() as $person) {
        if (($query === '') || ws_text_contains($person['name'], $query) || ws_text_contains($person['username'], $query)) {
            $people[] = $person;
        }
    }

    $out = array();

    foreach (array_slice(ws_palette_people_order($people, $members), 0, $limit) as $person) {
        $sub = array();

        if ($person['title'] !== '') {
            $sub[] = $person['title'];
        }

        if (isset($members[$person['id']])) {
            $sub[] = lang('In this channel');
        }

        $out[] = array(
            'type'    => 'person',
            'id'      => (int) $person['id'],
            'title'   => (string) $person['name'],
            'sub'     => implode(' · ', $sub),
            'date'    => '',
            'icon'    => 'bi-person',
            'avatar'  => (string) $person['avatar'],
            'avatar_kind' => (string) $person['avatar_kind'],
            'initials' => (string) ($person['initials'] ?? ''),
            'tone'    => (int) ($person['tone'] ?? 0),
            'me'      => ((int) $person['id'] === (int) $viewer['id']),
            'url'     => ws_person_edit_url($viewer, $person),
        );
    }

    return $out;
}

/**
 * The writing box's commands whose names start with what is typed, one line
 * per command, with the name to write: the registry's (ws_commands()), so
 * /claude and /ai are listed once they are set up. With nothing typed each
 * command shows the name of the screen's language.
 *
 * A name is matched as typed first ("/gö" shows /görev), then with the
 * Turkish letters and the i's folded (ws_command_fold()), as the writing
 * box's own list does: Turkish lower case alone turned "/INVITE" into
 * "ınvite" and "/IZIN" into "ızın", which no name starts with, though the
 * writing box runs both.
 *
 * @param string     $query
 * @param array|null $viewer leaves out the commands this person may not use
 * @return array[]
 */
function ws_palette_commands($query, $viewer = null)
{
    $typed = ws_lower((string) $query);
    $folded = ws_command_fold((string) $query);
    $out = array();
    $labels = ws_command_group_labels();

    foreach (ws_commands($viewer) as $entry) {
        $match = '';

        if ($typed === '') {
            $match = (string) $entry['name'];
        } else {
            foreach ($entry['names'] as $name) {
                if (strpos(ws_lower(ltrim($name, '/')), $typed) === 0) {
                    $match = $name;
                    break;
                }
            }

            foreach (($match === '') ? $entry['names'] : array() as $name) {
                if (strpos(ws_command_fold(ltrim($name, '/')), $folded) === 0) {
                    $match = $name;
                    break;
                }
            }
        }

        if ($match !== '') {
            $out[] = array(
                'type'   => 'command',
                'id'     => 0,
                'title'  => $match,
                'sub'    => (string) $entry['description'],
                'date'   => '',
                'icon'   => 'bi-slash-square',
                'insert' => $match . ' ',
                // The list draws its group headers from these and leaves
                // out what does not run in the open channel.
                'group'       => $entry['group'],
                'group_label' => $labels[$entry['group']] ?? '',
                'where'       => $entry['where'],
            );
        }
    }

    return $out;
}

/**
 * Does what is typed ask for a create line? Every word typed (from two
 * letters on) starts a word of the line's words, in Turkish lower case with
 * the Turkish letters folded (ws_command_fold()), so "yeni ürün", "urun" and
 * "new prod" all find "New product".
 *
 * @param string $query as typed
 * @param string $words the line's words, in every language it answers to
 * @return bool
 */
function ws_palette_create_matches($query, $words)
{
    $typed = array_values(array_filter(preg_split('/\s+/u', ws_command_fold(trim((string) $query))), 'strlen'));
    $known = array_values(array_filter(preg_split('/\s+/u', ws_command_fold((string) $words)), 'strlen'));

    if (empty($typed) || (mb_strlen(implode(' ', $typed)) < 2)) {
        return false;
    }

    foreach ($typed as $word) {
        $found = false;

        foreach ($known as $candidate) {
            if (strpos($candidate, $word) === 0) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            return false;
        }
    }

    return true;
}

/**
 * The records the person may make from the search box (a new product, a new
 * product group: ws_quick_create_types()), when what is typed asks for them.
 * Choosing one opens the record drawer's new mode.
 *
 * @param array  $viewer
 * @param string $query
 * @return array[]
 */
function ws_palette_creates($viewer, $query)
{
    if (!function_exists('ws_quick_create_types') || !function_exists('ws_changes_ready') || !ws_changes_ready()) {
        return array();
    }

    // Each line answers to its words in English and Turkish, whichever the
    // screen shows.
    $lines = array(
        'product'       => array('icon' => 'bi-box-seam', 'words' => 'new product create yeni ürün oluştur', 'sub' => lang('Opens an empty product in the record drawer.')),
        'product_group' => array('icon' => 'bi-collection', 'words' => 'new product group create yeni ürün grubu oluştur', 'sub' => lang('Opens an empty product group in the record drawer.')),
    );
    $out = array();

    foreach (ws_quick_create_types() as $type) {
        $title = ws_quick_create_title($type);

        if (!isset($lines[$type]) || !ws_change_allowed($viewer, $type, 0) || !ws_palette_create_matches($query, $title . ' ' . $lines[$type]['words'])) {
            continue;
        }

        $out[] = array(
            'type'  => 'create',
            'id'    => 0,
            'kind'  => $type,
            'title' => $title,
            'sub'   => $lines[$type]['sub'],
            'date'  => '',
            'icon'  => $lines[$type]['icon'],
        );
    }

    return $out;
}

/**
 * A group of the answer, cut to the lines asked for. Pure.
 *
 * @param string  $key
 * @param array   $head  title, icon
 * @param array[] $items one more than $limit when others follow
 * @param int     $limit
 * @return array key, title, icon, items, more (others follow)
 */
function ws_palette_group($key, $head, $items, $limit)
{
    return array('key' => $key) + $head + array(
        'items' => array_slice($items, 0, $limit),
        'more'  => (count($items) > $limit),
    );
}

/**
 * One search, every group the person may see.
 *
 * @param array  $viewer
 * @param string $q       as typed, with its first character
 * @param array  $options channel_id (only in that channel), types (the groups to ask), limit,
 *                        record_kinds (the kinds of record that may be looked in;
 *                        every kind the person may tag when left out)
 * @return array mode, query, marks (what is marked in the lines: ws_search_marks()),
 *               groups (key, title, icon, items, more)
 */
function ws_palette_search($viewer, $q, $options = array())
{
    $read = ws_palette_mode(mb_substr((string) $q, 0, 200));
    $query = $read['query'];
    $types = array_values(array_intersect(array_keys(ws_palette_groups()), array_map('strval', (array) ($options['types'] ?? array()))));
    // One group alone may be read far down; every group at once may not.
    $limit = max(1, min(((count($types) === 1) || ($read['mode'] !== 'all')) ? WS_PALETTE_MOST : 20, (int) ($options['limit'] ?? WS_PALETTE_LIMIT)));
    $channel_id = (int) ($options['channel_id'] ?? 0);
    $record_kinds = isset($options['record_kinds']) ? array_map('strval', (array) $options['record_kinds']) : null;
    $known = ws_palette_groups();
    $out = array('mode' => $read['mode'], 'query' => $query, 'marks' => ($read['mode'] === 'all') ? ws_search_marks($query) : array(), 'groups' => array());

    // Only in one channel: one the person may read, or nothing at all
    // rather than everywhere.
    if (($channel_id > 0) && !ws_can_read_channel($viewer, ws_channel($channel_id))) {
        return $out;
    }

    if ($read['mode'] === 'people') {
        $out['groups'][] = ws_palette_group('people', array('title' => lang('People'), 'icon' => 'bi-people'), ws_palette_people($viewer, $query, (int) ($options['here'] ?? $channel_id), $limit + 1), $limit);

        return $out;
    }

    if ($read['mode'] === 'commands') {
        $out['groups'][] = array('key' => 'commands', 'title' => lang('Slash commands'), 'icon' => 'bi-slash-square', 'items' => ws_palette_commands($query, $viewer));

        return $out;
    }

    if ($read['mode'] === 'records') {
        $asked = ws_palette_record_type(ws_ref_types($viewer), $query);

        if (mb_strlen($asked['query']) >= (($asked['type'] !== '') ? 1 : 2)) {
            $out['groups'][] = ws_palette_group('records', $known['records'], ws_palette_records($viewer, $asked['query'], $limit + 1, $asked['type'], $record_kinds), $limit);
        }

        return $out;
    }

    if (mb_strlen($query) < 2) {
        return $out;
    }

    if (empty($types)) {
        $types = array_keys($known);
    }

    // In one channel only what is written there is asked about.
    if ($channel_id > 0) {
        $types = array_values(array_intersect($types, array('messages', 'decisions', 'tasks', 'files')));
    }

    // The rows that hold the whole phrase, then the ones that hold its words.
    $messages = function ($where, $fields, $limit) use ($viewer, $query, $channel_id) {
        return ws_search_phrase_first($query, $fields, $limit, function ($found, $limit) use ($viewer, $where, $channel_id) {
            return ws_palette_message_rows($viewer, $where . ' AND ' . $found, $channel_id, $limit);
        });
    };

    // One line more than shown is read, to know whether others follow.
    $read_limit = $limit + 1;

    foreach ($types as $key) {
        $items = array();

        switch ($key) {
            case 'channels':
                $items = ws_palette_channels($viewer, $query, $read_limit);
                break;

            case 'messages':
                // The decisions have their own group.
                $items = ws_palette_message_items($viewer, $messages("kind <> 'decision'", ws_search_message_fields(), $read_limit), 'message', $query);
                break;

            case 'decisions':
                $items = ws_palette_message_items($viewer, $messages("kind = 'decision'", ws_search_message_fields(), $read_limit), 'decision', $query);
                break;

            case 'tasks':
                $items = ws_palette_tasks($viewer, $query, $channel_id, $read_limit);
                break;

            case 'notes':
                $items = ws_palette_notes($viewer, $query, $read_limit);
                break;

            case 'files':
                $items = ws_palette_message_items($viewer, $messages('file_id > 0', ws_search_message_fields(true), $read_limit), 'file', $query);
                break;

            case 'records':
                $items = ws_palette_records($viewer, $query, $read_limit, '', $record_kinds);
                break;
        }

        if (!empty($items)) {
            $out['groups'][] = ws_palette_group($key, $known[$key], $items, $limit);
        }
    }

    // A new product or product group, after every result: the search box
    // makes its first row active, so Enter keeps opening the first thing
    // found and a create is chosen by arrow or click (first only when
    // nothing else is found). Only in the search of everything everywhere
    // (the API asks for its kinds by name and never gets it).
    if (empty($options['types']) && ($channel_id === 0)) {
        $creates = ws_palette_creates($viewer, $query);

        if (!empty($creates)) {
            $out['groups'][] = array('key' => 'create', 'title' => lang('Create'), 'icon' => 'bi-plus-lg', 'items' => $creates);
        }
    }

    return $out;
}

/**
 * The words the search box needs (assets/js/workspace_palette.js).
 *
 * @return array key => text
 */
function ws_palette_js_strings()
{
    $strings = array(
        'pal_open'        => lang('Search the workspace'),
        'pal_shortcut'    => lang('Search the workspace (Ctrl+K)'),
        'pal_placeholder' => lang('Search channels, messages, tasks, notes… # a record, @ a person, / a command'),
        'pal_everywhere'  => lang('Everywhere'),
        'pal_here'        => ws_js_template('Only in #{var:1}', 1),
        'pal_all_kinds'   => lang('All'),
        'pal_recent'      => lang('Recent searches'),
        'pal_clear_recent' => lang('Forget the recent searches'),
        'pal_short'       => lang('Type at least two letters.'),
        'pal_hint'        => lang('↑ ↓ to move, Enter to open, Shift+Enter for a person\'s account, Esc to close'),
        'pal_no_composer' => lang('Commands are written in a channel\'s writing box: open a channel first.'),
        'pal_profile'     => lang('Open the account'),
        'pal_more'        => lang('Show more'),
        'pal_more_end'    => ws_js_template('The first {var:1} are listed. Add a word to find the rest.', 1),
        'pal_message_gone' => lang('The message this link points at is no longer here. The conversation opens at its place.'),
        'pal_count'       => ws_js_template('{var:1} found', 1),
    );

    foreach (ws_palette_groups() as $key => $group) {
        $strings['pal_kind_' . $key] = $group['title'];
    }

    // The panel's screens and settings: the screen side reads and matches
    // them itself (window.pgPanelScreens), so no search here knows them.
    $strings['pal_kind_screens'] = lang('Screens and settings');

    return $strings;
}
