<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a proposed change alters, as its card, the decision and
 * the API's answer tell it: a long value is cut around the first difference
 * of its two sides, a link's changed address and a changed picture's address
 * stand beside the words, and markup is shown as text where nothing else
 * changed. "Compare" gets the whole values with the differences marked
 * (ws_change_compare()), read when it is pressed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The characters of a value "Compare" shows.
define('WS_CHANGE_WHOLE_MAX', 60000);

// The words of both sides laid against each other at once: longer texts are
// compared by their lines first.
define('WS_CHANGE_DIFF_CELLS', 1000000);

// The inside of a tag: a quoted value may hold ">".
define('WS_CHANGE_TAG_INSIDE', '(?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+');

/**
 * The attribute of a tag, '' when it has none. Pure.
 *
 * @param string $tag  the tag's text
 * @param string $name href | src
 * @return string as it is written, entities kept
 */
function ws_change_tag_address($tag, $name)
{
    return preg_match('~[\s"\'/]' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', (string) $tag, $found) ? trim((string) end($found)) : '';
}

/**
 * The addresses a text's links go to, or its pictures, videos and frames
 * come from, in order. Pure.
 *
 * @param string $html
 * @param string $name href | src
 * @return string[]
 */
function ws_change_text_addresses($html, $name)
{
    preg_match_all(($name === 'href') ? '~<\s*a\b' . WS_CHANGE_TAG_INSIDE . '>~i' : '~<\s*[a-z]' . WS_CHANGE_TAG_INSIDE . '>~i', (string) $html, $tags);

    return array_values(array_filter(array_map(function ($tag) use ($name) {
        return ws_change_tag_address($tag, $name);
    }, (array) ($tags[0] ?? array())), 'strlen'));
}

/**
 * The places in two lists of addresses that are not the same: by their order
 * where as many stand on both sides, else those the other side has not; all
 * of them where only the order or the number differs. Pure.
 *
 * @param string[] $old
 * @param string[] $new
 * @return array[] the places in $old, the places in $new
 */
function ws_change_addresses_apart($old, $new)
{
    if ($old === $new) {
        return array(array(), array());
    }

    if (count($old) === count($new)) {
        $places = array_keys(array_diff_assoc($old, $new));

        return array($places, $places);
    }

    $places = array(array_keys(array_diff($old, $new)), array_keys(array_diff($new, $old)));

    return ($places[0] || $places[1]) ? $places : array(array_keys($old), array_keys($new));
}

/**
 * A text with some of its addresses written out: a link's after its words in
 * round brackets, a picture's in its place in square ones. Pure.
 *
 * @param string $html
 * @param int[]  $links    the places of ws_change_text_addresses(…, 'href')
 * @param int[]  $pictures the places of ws_change_text_addresses(…, 'src')
 * @return string
 */
function ws_change_text_told($html, $links, $pictures)
{
    $place = 0;
    $address = function ($tag, $name, $places) use (&$place) {
        $address = ws_change_tag_address($tag, $name);

        if (($address === '') || !in_array($place++, $places, true)) {
            return '';
        }

        // Read as text: markup in an address is not taken for a tag.
        return str_replace(array('<', '>'), array('&lt;', '&gt;'), (mb_strlen($address) > 300) ? mb_substr($address, 0, 299) . '…' : $address);
    };
    $out = !$links ? (string) $html : preg_replace_callback('~(<\s*a\b' . WS_CHANGE_TAG_INSIDE . '>)(.*?)(<\s*/\s*a\s*>|(?=<\s*a\b)|$)~is', function ($found) use ($address, $links) {
        $told = $address($found[1], 'href', $links);

        return $found[0] . (($told !== '') ? ' (' . $told . ')' : '');
    }, (string) $html);
    $place = 0;
    $out = (!$pictures || ($out === null)) ? $out : preg_replace_callback('~<\s*[a-z]' . WS_CHANGE_TAG_INSIDE . '>~i', function ($found) use ($address, $pictures) {
        $told = $address($found[0], 'src', $pictures);

        return $found[0] . (($told !== '') ? ' [' . $told . '] ' : '');
    }, $out);

    // The attributes go here, where a quoted "<" or ">" is known for one.
    $out = ($out === null) ? null : preg_replace('~<\s*(/?)\s*([a-z][a-z0-9:-]*)(?=[\s/"\'>])' . WS_CHANGE_TAG_INSIDE . '>~i', '<$1$2>', $out);

    return ($out === null) ? (string) $html : $out;
}

/**
 * The tags of a text that say more than where a line ends, without the
 * addresses ws_change_text_told() writes. Pure.
 *
 * @param string $html
 * @return string
 */
function ws_change_text_tags($html)
{
    preg_match_all('~<\s*/?\s*[a-z]' . WS_CHANGE_TAG_INSIDE . '>~i', (string) $html, $tags);
    $out = '';

    foreach ((array) ($tags[0] ?? array()) as $tag) {
        if (!preg_match('~^<\s*/?\s*(p|br|ul|ol|li)\s*/?\s*>$~i', $tag)) {
            $out .= preg_replace('~([\s"\'/]' . (preg_match('~^<\s*a\b~i', $tag) ? 'href' : 'src') . '\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '$1', $tag);
        }
    }

    return $out;
}

/**
 * Two texts as a person compares them, whole: their words, a paragraph a
 * line, with the address of every link and picture only one side has. Where
 * nothing of that differs and the texts still do, their markup. Text for a
 * person, never markup to draw. Pure.
 *
 * @param string $from
 * @param string $to
 * @return array from, to, source: from and to as they are written when their
 *               other tags differ as well, or null
 */
function ws_change_text_pair($from, $to)
{
    $from = (string) $from;
    $to = (string) $to;

    if ($from === $to) {
        $read = ws_assist_diff_lines(ws_change_text_told($from, array(), array()));

        return array('from' => $read, 'to' => $read, 'source' => null);
    }

    $links = ws_change_addresses_apart(ws_change_text_addresses($from, 'href'), ws_change_text_addresses($to, 'href'));
    $pictures = ws_change_addresses_apart(ws_change_text_addresses($from, 'src'), ws_change_text_addresses($to, 'src'));
    $read = array(
        ws_assist_diff_lines(ws_change_text_told($from, $links[0], $pictures[0])),
        ws_assist_diff_lines(ws_change_text_told($to, $links[1], $pictures[1])),
    );

    if ($read[0] === $read[1]) {
        return array('from' => trim($from), 'to' => trim($to), 'source' => null);
    }

    $source = (trim($from) !== '') && (trim($to) !== '') && (ws_change_text_tags($from) !== ws_change_text_tags($to));

    return array('from' => $read[0], 'to' => $read[1], 'source' => $source ? array($from, $to) : null);
}

/**
 * Two plain texts as they are stored, as ws_change_text_pair() gives two
 * that may hold markup. Pure.
 *
 * @param string $from
 * @param string $to
 * @return array from, to, source (null)
 */
function ws_change_text_stored($from, $to)
{
    return array('from' => trim(str_replace("\r\n", "\n", (string) $from)), 'to' => trim(str_replace("\r\n", "\n", (string) $to)), 'source' => null);
}

/**
 * Two values cut to a length around the first place they differ, so that
 * what changed is on both. A value that fits stays whole. Pure.
 *
 * @param string $from
 * @param string $to
 * @param int    $limit characters of each
 * @return array from, to, cut (whether any of it was left out)
 */
function ws_change_pair_cut($from, $to, $limit)
{
    $long = max(mb_strlen($from), mb_strlen($to));

    if ($long <= $limit) {
        return array('from' => $from, 'to' => $to, 'cut' => false);
    }

    // The bytes both begin with, back to where a character begins.
    $same = strspn($from ^ $to, "\0");

    while (($same > 0) && ((ord(substr($to, $same, 1) ?: ' ') & 0xC0) === 0x80 || (ord(substr($from, $same, 1) ?: ' ') & 0xC0) === 0x80)) {
        $same--;
    }

    $shared = substr($to, 0, $same);
    // A third of the length leads up to the difference, from a word's start.
    $start = max(0, min(mb_strlen($shared) - intdiv($limit, 3), $long - $limit + 1));

    if ($start > 0) {
        $space = mb_strpos($shared, ' ', $start);
        $start = (($space !== false) && ($space - $start < 20)) ? $space + 1 : $start;
    }

    $side = function ($text) use ($start, $limit) {
        $lead = ($start > 0) ? '…' : '';
        $rest = mb_substr($text, $start);
        $room = $limit - mb_strlen($lead);

        return $lead . ((mb_strlen($rest) > $room) ? rtrim(mb_substr($rest, 0, $room - 1)) . '…' : $rest);
    };

    return array('from' => $side($from), 'to' => $side($to), 'cut' => true);
}

/**
 * The texts a list of them changes, one under the other: a page's words, a
 * record's texts in another language. Pure.
 *
 * @param mixed $value  the side, key => text
 * @param mixed $new    the changed side: whose keys count
 * @param mixed $old    the other side
 * @return string
 */
function ws_change_texts_joined($value, $new, $old)
{
    $value = (array) $value;
    $old = (array) $old;
    $out = array();

    foreach ((array) $new as $key => $text) {
        if (is_scalar($text) && ((string) $text !== (string) ($old[$key] ?? ''))) {
            $out[] = is_scalar($value[$key] ?? null) ? (string) $value[$key] : '';
        }
    }

    return implode("\n\n", $out);
}

/**
 * Both sides of a field of a change, whole (ws_change_text_pair() for a text,
 * what the card says for any other value).
 *
 * @param string $type
 * @param array  $field     ws_change_field()
 * @param array  $item      name, from, to
 * @param int    $record_id the record changed (ws_change_show())
 * @param bool   $with_from the change has a value from before
 * @param bool   $with_to   ... and a new one
 * @return array from, to, source
 */
function ws_change_pair_whole($type, $field, $item, $record_id = 0, $with_from = true, $with_to = true)
{
    $name = (string) ($item['name'] ?? '');
    $from = $with_from ? ($item['from'] ?? '') : '';
    $to = $with_to ? ($item['to'] ?? '') : '';

    if (in_array($field[0], array('words', 'texts'), true)) {
        $new = $with_to ? $to : $from;
        $old = $with_to ? $from : array();

        return ws_change_text_pair(ws_change_texts_joined($from, $new, $old), ws_change_texts_joined($to, $new, $old));
    }

    $shown = array(
        $with_from ? ws_change_show($type, $name, $from, WS_CHANGE_WHOLE_MAX, $record_id) : '',
        $with_to ? ws_change_item_show($type, $item, WS_CHANGE_WHOLE_MAX, $record_id) : '',
    );
    $sides = array($from, $to);
    $plain = in_array($field[0], array('text', 'long', 'email'), true) && !ws_change_is_item($type, $name);
    // A plain text holds no markup: both sides stand as they are stored.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
    $whole = $plain && (ws_plain_field_sort($type, $name) === 'plain');

    // A name is whole and "<M>" in it is no markup; a value the kind has its
    // own words for (a language, an hour) keeps them.
    foreach ($sides as $index => $value) {
        $plain = $plain && !is_array($value) && (ws_change_name_value(ws_change_types()[$type] ?? array(), $field, $value) === null)
            && in_array($shown[$index], array('', lang('(empty)'), $whole ? ws_plain_field_line($value) : ws_change_plain_text($value)), true);
    }

    if ($plain && $whole) {
        return ws_change_text_stored($from, $to);
    }

    return $plain ? ws_change_text_pair($from, $to) : array('from' => $shown[0], 'to' => $shown[1], 'source' => null);
}

/**
 * Both sides of a field of a change at a length: on one line, cut around the
 * first difference. Without a length both stand whole, a paragraph a line,
 * with their markup where that changed too (source).
 *
 * @param string $type
 * @param array  $field     ws_change_field()
 * @param array  $item      name, from, to
 * @param int    $limit     characters of each side, 0: whole
 * @param int    $record_id the record changed (ws_change_show())
 * @param bool   $with_from the change has a value from before
 * @param bool   $with_to   ... and a new one
 * @return array from, to ('' for a side it has not), cut: "Compare" has
 *               more; source beside them when whole
 */
function ws_change_pair_show($type, $field, $item, $limit = 300, $record_id = 0, $with_from = true, $with_to = true)
{
    $name = (string) ($item['name'] ?? '');

    if ($limit <= 0) {
        return ws_change_pair_whole($type, $field, $item, $record_id, $with_from, $with_to) + array('cut' => false);
    }

    // How many texts, which "Compare" lists.
    if ($field[0] === 'texts') {
        return array(
            'from' => $with_from ? ws_change_show($type, $name, $item['from'] ?? '', $limit, $record_id) : '',
            'to'   => $with_to ? ws_change_show($type, $name, $item['to'] ?? '', $limit, $record_id) : '',
            'cut'  => true,
        );
    }

    $shown = ws_change_text_show(ws_change_pair_whole($type, $field, $item, $record_id, $with_from, $with_to), $limit, ($field[0] === 'words') ? ' · ' : ' ');

    return array('from' => $with_from ? $shown['from'] : '', 'to' => $with_to ? $shown['to'] : '') + $shown;
}

/**
 * Whole sides as a card's line, a side with nothing said to be empty; as
 * they are without a length. Pure but for lang().
 *
 * @param array  $whole ws_change_text_pair()
 * @param int    $limit characters of each side, 0: whole
 * @param string $join  what stands between two paragraphs
 * @return array from, to, cut
 */
function ws_change_text_show($whole, $limit, $join = ' ')
{
    if ($limit <= 0) {
        return $whole + array('cut' => false);
    }

    $shown = ws_change_pair_line($whole, $limit, $join);

    foreach (array('from', 'to') as $side) {
        $shown[$side] = ($shown[$side] === '') ? lang('(empty)') : $shown[$side];
    }

    return $shown;
}

/**
 * Both sides of a changed field for a sentence: "from" and "to" alone.
 *
 * @param string $type
 * @param array  $field     ws_change_field()
 * @param array  $item      name, from, to
 * @param int    $limit
 * @param int    $record_id
 * @return string[]
 */
function ws_change_pair_said($type, $field, $item, $limit, $record_id = 0)
{
    $shown = ws_change_pair_show($type, $field, $item, $limit, $record_id);

    // A sentence is posted: what a message would read as a tag goes.
    return array(ws_change_name_text($shown['from']), ws_change_name_text($shown['to']));
}

/**
 * Whole sides as a card's line. Pure.
 *
 * @param array  $whole ws_change_text_pair()
 * @param int    $limit
 * @param string $join  what stands between two paragraphs
 * @return array from, to, cut
 */
function ws_change_pair_line($whole, $limit, $join = ' ')
{
    $line = function ($text) use ($join) {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\n\n", $join, $text)));
    };
    $shown = ws_change_pair_cut($line($whole['from']), $line($whole['to']), $limit);
    $shown['cut'] = $shown['cut'] || ($whole['source'] !== null);

    return $shown;
}

/**
 * The words that differ between two whole values (ws_assist_diff_words()),
 * long ones by their lines first and by the words of the changed lines then,
 * so that two far places are not marked as one. Pure.
 *
 * @param string $from
 * @param string $to
 * @return array from, to: segments of kind (same, del, ins) and text
 */
function ws_change_pair_words($from, $to)
{
    if (count(ws_assist_diff_tokens($from)) * count(ws_assist_diff_tokens($to)) <= WS_CHANGE_DIFF_CELLS) {
        return array_intersect_key(ws_assist_diff_words($from, $to), array('from' => 1, 'to' => 1));
    }

    $lines = array(preg_split('/(?<=\n)/', $from), preg_split('/(?<=\n)/', $to));

    if (count($lines[0]) * count($lines[1]) > WS_CHANGE_DIFF_CELLS) {
        return array_intersect_key(ws_assist_diff_words($from, $to), array('from' => 1, 'to' => 1));
    }

    $out = array('from' => array(), 'to' => array());
    $run = array('del' => '', 'ins' => '');
    $steps = ws_assist_diff_ops($lines[0], $lines[1]);
    $steps[] = array('same', '');

    foreach ($steps as $step) {
        if ($step[0] !== 'same') {
            $run[$step[0]] .= $step[1];
            continue;
        }

        $words = ws_assist_diff_words($run['del'], $run['ins']);
        $run = array('del' => '', 'ins' => '');

        foreach (array('from', 'to') as $side) {
            foreach (array_merge($words[$side], ($step[1] !== '') ? array(array('kind' => 'same', 'text' => $step[1])) : array()) as $segment) {
                $out[$side] = ws_assist_diff_push($out[$side], $segment['kind'], $segment['text']);
            }
        }
    }

    return $out;
}

/**
 * The rows of "Compare" from a card's whole rows (ws_changes_map() with a
 * change named): each side in segments, and a row more with the markup where
 * other tags changed beside the words. Pure but for lang().
 *
 * @param array[] $fields label, from, to, source, stands
 * @param string  $action a new record has no side from before to mark
 * @return array[] label, from (segments), to (segments)
 */
function ws_change_compare_rows($fields, $action)
{
    $rows = array();
    $plain = function ($text) {
        return ($text === '') ? array() : array(array('kind' => 'same', 'text' => $text));
    };
    $read = function ($text) {
        return ((string) $text === lang('(empty)')) ? '' : (string) $text;
    };

    foreach ((array) $fields as $field) {
        $label = (string) ($field['label'] ?? '');
        $to = $read($field['to'] ?? '');
        $from = !empty($field['stands']) ? $to : $read($field['from'] ?? '');
        $rows[] = array('label' => $label) + (($action === 'update')
            ? ws_change_pair_words($from, $to)
            : array('from' => $plain($from), 'to' => $plain($to)));

        if (is_array($field['source'] ?? null)) {
            $rows[] = array('label' => $label . ' (HTML)') + ws_change_pair_words($field['source'][0], $field['source'][1]);
        }
    }

    return $rows;
}

/**
 * "Compare" on a proposed change's card: its values whole with what differs
 * marked, for a reader of the talk or the task it was proposed in, within
 * the rights its card is drawn by. Of a change of many records a part of its
 * list (ws_bulk_compare()).
 *
 * @param array       $viewer
 * @param int         $change_id
 * @param string|null $asked     the records of a later part of a list
 * @return array ok, error, create (no side from before), rows
 */
function ws_change_compare($viewer, $change_id, $asked = null)
{
    $gone = array('ok' => false, 'error' => lang('That proposal could not be found.'), 'create' => false, 'rows' => array());
    $change = ws_changes_ready() ? db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'") : null;

    if (!is_array($change) || ((string) $change['action'] === 'draft') || !isset(ws_change_types()[(string) $change['record_type']])) {
        return $gone;
    }

    $task_id = ((int) $change['channel_id'] === 0) ? (int) ($change['task_id'] ?? 0) : 0;

    if (($task_id > 0) ? !ws_can_see_task($viewer, ws_task($task_id)) : !ws_can_read_channel($viewer, ws_channel($change['channel_id']))) {
        return $gone;
    }

    // A deleted answer took its cards with it.
    if (((int) $change['message_id'] > 0) && ((int) (ws_message((int) $change['message_id'])['deleted_at'] ?? 1) > 0)) {
        return $gone;
    }

    $by = ((int) $change['message_id'] > 0) ? 'message_id' : 'request_id';
    $entry = ws_changes_map($viewer, array((int) $change[$by]), $by, (int) $change['id'])[(int) $change[$by]][0] ?? null;

    if (is_array($entry) && !empty($entry['bulk']['list'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');

        return ws_bulk_compare($viewer, $change, $entry, $asked);
    }

    if (!is_array($entry) || !empty($entry['hidden']) || empty($entry['fields'])) {
        return $gone;
    }

    return array('ok' => true, 'error' => '', 'create' => ((string) $change['action'] === 'create'), 'rows' => ws_change_compare_rows($entry['fields'], (string) $change['action']));
}
