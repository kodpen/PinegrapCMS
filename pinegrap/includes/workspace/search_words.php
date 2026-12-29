<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how the searches read what is typed. The search box, the #
 * list's messages, Pinegrap AI's message search, My Notes, the decisions
 * screen, My Tasks and the external API all ask here, so they find the same:
 *
 * - every word has to be there, in any order; words in quotes are one phrase
 * - a team member's name also finds the messages that mention them, whose
 *   stored text holds the person's tag and not the name
 * - a number is one number however its thousands are set apart: "12500",
 *   "12.500" and "12,500"
 * - letters are compared as the database's collation compares them, with
 *   the dotted and the dotless i as one (ws_text_like_sql())
 *
 * A place that is searched is told as fields: array('sql' => a column name),
 * with 'text' => true for a text of several lines that may hold bold marks,
 * 'tags' => 'message' or 'inline' where it may hold people's tags, and
 * 'when' => the condition under which it is read at all.
 * ws_search_words_sql() is the condition; ws_search_phrase_first() puts the
 * rows that hold the whole phrase before the others.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');

/**
 * The scripts written without blanks between words: a name is looked for
 * anywhere in them, and one letter of them is a word.
 */
define('WS_SEARCH_UNSPACED', PG_UNSPACED_LETTERS);

/**
 * What is typed, as the words and quoted phrases that all have to be found.
 * Brackets and the punctuation that ends a word are left out, so a sentence
 * pasted from a message finds it. A quote still open runs to the end. Pure.
 *
 * @param string $query
 * @return array[] text, phrase (bool)
 */
function ws_search_terms($query)
{
    $query = trim((string) preg_replace('/\s+/u', ' ', (string) $query));
    $terms = array();
    $quoted = '"([^"]+)"|[“„”]([^“„”]+)[“”]|«([^«»]+)»|»([^«»]+)«|「([^」]+)」|『([^』]+)』';

    preg_match_all('/(?<!\S)(?:' . $quoted . ')(?=[\s,;:.!?…]|$)|(?<!\S)["“„«「『](\S.*)$|\S+/u', $query, $found, PREG_SET_ORDER);

    foreach ($found as $match) {
        $phrase = isset($match[1]) ? trim((string) end($match)) : '';
        $text = ($phrase !== '') ? $phrase : (string) preg_replace('/^[\p{Ps}\p{Pi}"\'¿¡]+|[\p{Pe}\p{Pf}"\',;:.!?…、。،؛؟]+$/u', '', $match[0]);

        if (($text !== '') && !isset($terms[ws_search_fold($text)])) {
            $terms[ws_search_fold($text)] = array('text' => $text, 'phrase' => (strpos($text, ' ') !== false));
        }
    }

    // A dash between two words is no word. Signs alone are looked for as
    // they are.
    $said = array_filter($terms, function ($term) { return !preg_match('/^\p{P}+$/u', $term['text']); });

    if (empty($said) && ($query !== '')) {
        return array(array('text' => $query, 'phrase' => false));
    }

    return array_values($said);
}

/**
 * The whole of what is typed as one phrase, for the rows that stand first;
 * '' when it is one word or one phrase already. Pure.
 *
 * @param string $query
 * @return string
 */
function ws_search_whole($query)
{
    if (count(ws_search_terms($query)) < 2) {
        return '';
    }

    return trim((string) preg_replace('/\s+/u', ' ', str_replace(array('"', '“', '”', '„', '«', '»', '「', '」', '『', '』'), ' ', (string) $query)));
}

/**
 * A text folded letter for letter, so a place in it is the same place in the
 * text: ws_fold(), then the accents of Latin and Greek letters off, as the
 * collation reads them. The text is expected composed (ws_search_composed()).
 *
 * @param string $text
 * @return string
 */
function ws_search_fold($text)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    return (string) preg_replace_callback('/[\x{00C0}-\x{024F}\x{0370}-\x{03FF}\x{1E00}-\x{1FFF}]+/u', function ($match) {
        $letters = '';

        foreach (preg_split('//u', $match[0], -1, PREG_SPLIT_NO_EMPTY) as $letter) {
            $bare = pg_list_search_bare($letter);
            $letters .= (mb_strlen($bare, 'UTF-8') === 1) ? $bare : $letter;
        }

        return $letters;
    }, ws_fold($text));
}

/**
 * A text with its accents and letters in one sign each where there is one.
 *
 * @param string $text
 * @return string
 */
function ws_search_composed($text)
{
    $composed = class_exists('Normalizer', false) ? Normalizer::normalize((string) $text, Normalizer::FORM_C) : false;

    return is_string($composed) ? $composed : (string) $text;
}

/**
 * A number of four digits and more, or one with a fraction, in the ways it
 * may be written. Pure.
 *
 * @param string $word one word, with a currency sign or a unit on it or not
 * @return array|null like (a LIKE pattern every form fits, so a text is read
 *                    once), forms; null when the word is no such number
 */
function ws_search_number($word)
{
    // The signs that set thousands apart, and the fraction signs used with each.
    $signs = array('' => array('.', ','), '.' => array(','), ',' => array('.'), ' ' => array(',', '.'), "\xC2\xA0" => array(',', '.'),
        "\xE2\x80\xAF" => array(',', '.'), "'" => array('.', ','), '’' => array('.', ','), '٬' => array('٫'));

    if (!preg_match('/^([^\p{L}\p{N}]{0,3})(\p{Nd}+(?:[.,\'’٬٫]\p{Nd}+)*)((?:\p{L}{1,3}|[^\p{L}\p{N}]{1,2})?)$/u', (string) $word, $match)) {
        return null;
    }

    $parts = preg_split('/([.,\'’٬٫])/u', $match[2], -1, PREG_SPLIT_DELIM_CAPTURE);
    $groups = array_values(array_filter($parts, function ($index) { return $index % 2 === 0; }, ARRAY_FILTER_USE_KEY));
    $between = array_values(array_filter($parts, function ($index) { return $index % 2 === 1; }, ARRAY_FILTER_USE_KEY));
    $fraction = '';
    $grouped = function ($groups) {
        return (count($groups) < 2) || (bool) preg_match('/^\p{Nd}{1,3}(?: \p{Nd}{3})+$|^\p{Nd}{1,2}(?: \p{Nd}{2})* \p{Nd}{3}$/u', implode(' ', $groups));
    };

    // The last sign begins a fraction when it is another one than those
    // before it, or when what follows it is no group of thousands.
    if (!empty($between) && ((count(array_unique($between)) > 1) || !$grouped($groups))) {
        $last = array_pop($between);
        $fraction = array_pop($groups);

        if (!in_array($last, array('.', ',', '٫'), true) || in_array($last, $between, true)) {
            return null;
        }
    }

    $whole = implode('', $groups);
    $length = mb_strlen($whole, 'UTF-8');

    if ((count(array_unique($between)) > 1) || !$grouped($groups) || (($length > 1) && preg_match('/^[0٠۰]/u', $whole)) || ($length > 15) || (($length < 4) && ($fraction === ''))) {
        return null;
    }

    // Thousands by three; from six digits on also by two before the last
    // three (1,25,000).
    $by_three = array();
    $by_two = array();

    for ($at = $length - 3; $at > 0; $at -= 3) {
        $by_three[] = $at;
    }

    for ($at = $length - 3; $at > 0; $at -= 2) {
        $by_two[] = $at;
    }

    $cut = function ($places, $sign) use ($whole, $length) {
        $out = '';

        for ($index = 0; $index < $length; $index++) {
            $out .= (in_array($index, $places, true) ? $sign : '') . mb_substr($whole, $index, 1, 'UTF-8');
        }

        return $out;
    };
    $forms = array();

    foreach ($signs as $sign => $points) {
        foreach (($length > 5) ? array($by_three, $by_two) : array($by_three) as $places) {
            foreach (($fraction === '') ? array('') : $points as $point) {
                $forms[$match[1] . $cut($places, (string) $sign) . (($fraction === '') ? '' : $point . $fraction) . $match[3]] = true;
            }
        }
    }

    // Any text between the groups: one pattern that reads every form.
    $pieces = array();

    foreach (explode(' ', $cut(array_merge($by_three, ($length > 5) ? $by_two : array()), ' ')) as $piece) {
        $pieces[] = escape_like($piece);
    }

    return array(
        'like'  => '%' . escape_like($match[1]) . implode('%', $pieces) . (($fraction === '') ? '' : '%' . $fraction) . escape_like($match[3]) . '%',
        'forms' => array_map('strval', array_keys($forms)),
    );
}

/**
 * Everybody a message may mention by name: the staff and the basic users who
 * hold the Workspace, those whose account is disabled since too, as their
 * name still stands in what was written.
 *
 * @return array user id => name, folded (ws_search_fold())
 */
function ws_search_people()
{
    static $people = null;

    if ($people === null) {
        $people = array();

        foreach ((array) db_items("SELECT u.user_id AS id, u.user_username AS username, c.first_name, c.last_name, c.business_country
            FROM user u LEFT JOIN contacts c ON c.id = u.user_contact
            WHERE u.user_role < 3 OR u.manage_workspace = 1 ORDER BY u.user_id LIMIT 2000") as $row) {
            $people[(int) $row['id']] = ws_search_fold(ws_search_composed(ws_display_name($row)));
        }
    }

    return $people;
}

/**
 * The people a word or a phrase names: it begins one of the words of their
 * name; in a script without blanks it may stand anywhere in it. Pure.
 *
 * @param string $text
 * @param array  $people ws_search_people()
 * @return int[]
 */
function ws_search_named($text, $people)
{
    $text = ltrim(ws_search_fold(ws_search_composed($text)), '@');
    $unspaced = (bool) preg_match('/[' . WS_SEARCH_UNSPACED . ']/u', $text);

    if ((!$unspaced && (mb_strlen($text, 'UTF-8') < 2)) || !preg_match('/\p{L}/u', $text)) {
        return array();
    }

    $pattern = '/' . ($unspaced ? '' : '(?<![\p{L}\p{N}])') . preg_quote($text, '/') . '/u';
    $ids = array();

    foreach ($people as $id => $name) {
        if (preg_match($pattern, $name)) {
            $ids[] = (int) $id;
        }
    }

    return $ids;
}

/**
 * A phrase as the stored text may hold it: as typed, with its numbers
 * written otherwise, and with a name in it as the person's tag. A name at
 * the phrase's start may be its last words only, one at its end its first,
 * since the phrase is a part of what stands on the screen. Pure.
 *
 * @param string $phrase
 * @param array  $people ws_search_people()
 * @return string[]
 */
function ws_search_phrase_forms($phrase, $people)
{
    $words = explode(' ', $phrase);
    $forms = array($phrase => true);

    foreach ($words as $index => $word) {
        $number = ws_search_number($word);

        if ($number !== null) {
            foreach ($number['forms'] as $form) {
                $forms[implode(' ', array_replace($words, array($index => $form)))] = true;
            }

            break;
        }
    }

    $folded = explode(' ', ws_search_fold(ws_search_composed($phrase)));
    $last = count($words) - 1;

    foreach ($people as $id => $name) {
        $name = ' ' . $name . ' ';

        for ($from = 0; $from <= $last; $from++) {
            for ($to = $from; $to <= $last; $to++) {
                $run = ltrim(implode(' ', array_slice($folded, $from, $to - $from + 1)), '@');
                $tail = preg_match('/[,;:.!?]+$/', $run, $match) ? $match[0] : '';
                $run = substr($run, 0, strlen($run) - strlen($tail));

                if (($run === '') || (strpos($name, $run) === false)) {
                    break;
                }

                // The end of the phrase may stand inside a word of the name.
                $needle = (($from > 0) ? '^ ' : ' ') . preg_quote($run, '/') . ((($to < $last) || ($tail !== '')) ? ' $' : '');

                if (preg_match('/' . $needle . '/u', $name)) {
                    $forms[trim(implode(' ', array_slice($words, 0, $from)) . ' <@user:' . (int) $id . '>' . $tail . ' ' . implode(' ', array_slice($words, $to + 1)))] = true;
                }
            }
        }
    }

    return array_slice(array_map('strval', array_keys($forms)), 0, 40);
}

/**
 * The condition that finds one word in the fields: as written, as a number
 * written otherwise, or as the name of somebody tagged there.
 *
 * @param string      $word
 * @param array[]     $fields
 * @param array       $people
 * @param string|null $charset as for ws_text_like_sql()
 * @return string
 */
function ws_search_word_sql($word, $fields, $people, $charset = null)
{
    $number = ws_search_number($word);
    $named = null;
    $any = array();

    foreach ($fields as $field) {
        $column = $field['sql'];
        $when = isset($field['when']) ? $field['when'] . ' AND ' : '';

        if ($number !== null) {
            $forms = array();

            foreach ($number['forms'] as $form) {
                $forms[] = $column . " LIKE '%" . e(escape_like($form)) . "%'";
            }

            // The forms are asked for only where the one pattern fits.
            $any[] = '(' . $when . $column . " LIKE '" . e($number['like']) . "' AND (" . implode(' OR ', $forms) . '))';
        } else {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            $any[] = ($when === '') ? ws_text_like_sql($column, $word, $charset) : '(' . $when . ws_text_like_sql($column, $word, $charset) . ')';
        }

        if (!empty($field['tags'])) {
            $named = ($named === null) ? ws_search_named($word, $people) : $named;
            $any = array_merge($any, ws_search_tags_sql($named, $field));
        }
    }

    return '(' . implode(' OR ', $any) . ')';
}

/**
 * The condition that finds the tags of these people in a field; none for
 * nobody. A message's tags are kept in ws_refs, so its text is read only
 * where one is known to stand; the inner query is a table of its own so that
 * MySQL reads it once and not for every message.
 *
 * @param int[] $ids
 * @param array $field
 * @return string[]
 */
function ws_search_tags_sql($ids, $field)
{
    if (empty($ids)) {
        return array();
    }

    $tags = array();

    foreach ($ids as $id) {
        $tags[] = $field['sql'] . " LIKE '%<@user:" . (int) $id . ">%'";
    }

    $tags = '(' . implode(' OR ', $tags) . ')';

    if ($field['tags'] !== 'message') {
        return array($tags);
    }

    return array("(id IN (SELECT tagged.source_id FROM (SELECT DISTINCT source_id FROM ws_refs WHERE source_type = 'message' AND ref_type = 'user' AND ref_id IN ("
        . implode(',', array_map('intval', $ids)) . ")) tagged) AND " . $tags . ')');
}

/**
 * The condition that finds a phrase in one of the fields, over line ends and
 * bold marks (ws_palette_text_columns()). Asked only of rows that hold its
 * words: it is the dear part of a search.
 *
 * @param string      $phrase
 * @param array[]     $fields
 * @param array       $people
 * @param string|null $charset
 * @return string
 */
function ws_search_phrase_sql($phrase, $fields, $people, $charset = null)
{
    $any = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    foreach ($fields as $field) {
        $one = array();
        $columns = !empty($field['text']) ? ws_palette_text_columns($field['sql'], $phrase) : array($field['sql']);

        foreach (ws_search_phrase_forms($phrase, !empty($field['tags']) ? $people : array()) as $form) {
            foreach ($columns as $column) {
                $one[] = ws_text_like_sql($column, $form, $charset);
            }
        }

        $any[] = (isset($field['when']) ? '(' . $field['when'] . ' AND ' : '(') . '(' . implode(' OR ', $one) . '))';
    }

    return '(' . implode(' OR ', $any) . ')';
}

/**
 * The condition of a search: every word and every quoted phrase is in one of
 * the fields. The words that are cheap to look for come first, so most rows
 * are left after one reading of their text.
 *
 * @param string      $query
 * @param array[]     $fields  see the head of this file
 * @param string|null $charset as for ws_text_like_sql()
 * @param array|null  $people  ws_search_people() when null
 * @return string a condition in brackets, '' when nothing is typed
 */
function ws_search_words_sql($query, $fields, $charset = null, $people = null)
{
    $terms = ws_search_terms($query);

    if (empty($terms)) {
        return '';
    }

    $people = ws_search_people_for($fields, $people);
    $words = array();
    $phrases = array();

    foreach ($terms as $term) {
        if ($term['phrase']) {
            $phrases[] = ws_search_phrase_sql($term['text'], $fields, $people, $charset);
        }

        foreach ($term['phrase'] ? ws_search_terms($term['text']) : array($term) as $word) {
            $words[$word['text']] = (preg_match('/[iIıİ]/u', $word['text']) ? 1000 : 0) - mb_strlen($word['text'], 'UTF-8');
        }
    }

    asort($words);
    $all = array();

    foreach (array_keys($words) as $word) {
        $all[] = ws_search_word_sql((string) $word, $fields, $people, $charset);
    }

    return '(' . implode(' AND ', array_merge($all, $phrases)) . ')';
}

/**
 * The people whose tags the fields may hold: none are read when no field
 * holds any.
 *
 * @param array[]    $fields
 * @param array|null $people
 * @return array
 */
function ws_search_people_for($fields, $people)
{
    if ($people !== null) {
        return $people;
    }

    return array_filter(array_column($fields, 'tags')) ? ws_search_people() : array();
}

/**
 * The fields of a message: its text, its recording's transcript, and the
 * name of its file where files are looked for.
 *
 * @param bool $file_name
 * @return array[]
 */
function ws_search_message_fields($file_name = false)
{
    $fields = array(array('sql' => 'body', 'text' => true, 'tags' => 'message'));

    if ($file_name) {
        array_unshift($fields, array('sql' => 'file_name'));
    }

    // A voice message is found by its transcript too.
    if (ws_voice_schema_ready()) {
        $fields[] = array('sql' => WS_VOICE_TRANSCRIPT_SQL, 'text' => true, 'when' => 'file_id > 0');
    }

    return $fields;
}

/**
 * Rows in the order of a search: the ones that hold the whole phrase, then
 * the others, each in the order $read gives. The second reading is made only
 * when the first leaves places.
 *
 * @param string   $query
 * @param array[]  $fields
 * @param int      $limit
 * @param callable $read (string $condition, int $limit) => rows
 * @return array[]
 */
function ws_search_phrase_first($query, $fields, $limit, $read)
{
    $words = ws_search_words_sql($query, $fields);
    $whole = ws_search_whole($query);

    if ($whole === '') {
        return ($words === '') ? array() : (array) $read($words, $limit);
    }

    $phrase = ws_search_phrase_sql($whole, $fields, ws_search_people_for($fields, null));
    $rows = (array) $read('(' . $words . ' AND ' . $phrase . ')', $limit);

    // IS NOT TRUE, not NOT: a column that is NULL makes the phrase unknown.

    if (count($rows) < $limit) {
        $rows = array_merge($rows, (array) $read('(' . $words . ' AND ' . $phrase . ' IS NOT TRUE)', $limit - count($rows)));
    }

    return $rows;
}

/**
 * Where the words stand in a text the reader sees. Pure.
 *
 * @param string $text  ws_search_composed()
 * @param string $query
 * @return array[] for each word or phrase the places of its first twenty,
 *                 in characters
 */
function ws_search_places($text, $query)
{
    $folded = ws_search_fold($text);
    $out = array();

    foreach (ws_search_terms($query) as $term) {
        $number = $term['phrase'] ? null : ws_search_number($term['text']);
        $places = array();

        foreach (($number !== null) ? $number['forms'] : pg_list_search_spellings($term['text']) as $form) {
            $needle = ws_search_fold(ws_search_composed($form));
            $at = mb_strpos($folded, $needle, 0, 'UTF-8');

            while (($at !== false) && (count($places) < 20)) {
                $places[] = $at;
                $at = mb_strpos($folded, $needle, $at + mb_strlen($needle, 'UTF-8'), 'UTF-8');
            }
        }

        sort($places);
        $out[] = $places;
    }

    return $out;
}

/**
 * Whether a text holds every word and phrase typed: ws_search_words_sql() for
 * a text already read. Pure.
 *
 * @param string $text
 * @param string $query
 * @return bool
 */
function ws_search_holds($text, $query)
{
    $places = ws_search_places(ws_search_composed($text), $query);

    return !empty($places) && !in_array(array(), $places, true);
}

/**
 * What a screen marks in the lines it was given: the whole phrase, then each
 * word in the ways it may be written. One letter alone is not marked beside
 * longer words, it would stand everywhere. Pure.
 *
 * @param string $query
 * @return string[]
 */
function ws_search_marks($query)
{
    $terms = ws_search_terms($query);
    $marks = array_filter(array(ws_search_whole($query)), 'strlen');

    foreach ($terms as $term) {
        $number = $term['phrase'] ? null : ws_search_number($term['text']);

        if ((count($terms) > 1) && (mb_strlen($term['text'], 'UTF-8') < 2) && !preg_match('/[' . WS_SEARCH_UNSPACED . ']/u', $term['text'])) {
            continue;
        }

        $marks = array_merge($marks, pg_list_search_spellings($term['text']), ($number !== null) ? $number['forms'] : array());
    }

    return array_values(array_unique($marks));
}
