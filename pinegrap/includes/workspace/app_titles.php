<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the title of a flow's request to approve a change
 * (ws_step_change_ask()), as its reader is given it. The title is a stored
 * text, "Approve the change: “name” (kind)", and the change behind it may be
 * gone, so the reading goes by the kind the title itself ends with. An
 * application needs the scope of that kind, and it and a person may see the
 * record now (title_readers.php); any other reader, and one of whom that
 * cannot be told for sure, reads one neutral title in its place. The words
 * under the title follow it. A title by kind and number names nothing: a
 * person reads it as it stands.
 *
 * ws_app_text_as_read() reads one text, ws_app_texts_as_read() the texts of a
 * list and ws_app_answer_as_read() every text of an answer, each with one
 * look at the records whatever the number of texts. Loaded by the places
 * that read a text; for an answer of the API and a webhook's body, by
 * api_send() and api_webhook_enqueue().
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
 * How such a title begins, in every language the product ships and in the
 * site's own. The shipped ones stand here, so a text written before the site
 * changed its language is known without its language file.
 *
 * @return string[]
 */
function ws_app_title_beginnings()
{
    static $beginnings = null;

    if ($beginnings === null) {
        $own = explode('{var:1}', lang('Approve the change: {var:1}'))[0];
        $beginnings = array_values(array_unique(array_filter(array(
            rtrim($own),
            'Approve the change:',
            'Änderung freigeben:',
            'Aprobar el cambio:',
            "Approuver le changement\u{00A0}:",
            'Değişikliği onaylayın:',
        ))));
    }

    return $beginnings;
}

/**
 * Where the first such title of a text begins, from an offset on.
 *
 * @param string $text
 * @param int    $from bytes
 * @return array|null the place of its beginning and of what follows it
 */
function ws_app_title_place($text, $from = 0)
{
    $place = null;

    foreach (ws_app_title_beginnings() as $beginning) {
        $at = strpos($text, $beginning, $from);

        if (($at !== false) && (($place === null) || ($at < $place[0]))) {
            $place = array($at, $at + strlen($beginning));
        }
    }

    return $place;
}

/**
 * A text as this reader is given it.
 *
 * @param string           $text
 * @param string[]|null    $scopes ws_change_reader_scopes(); null reads all
 * @param array|null|false $viewer the person, or the one an application
 *                                 reads for; null names no record, false
 *                                 leaves the person to a later reading of
 *                                 the same text (api_send())
 * @return string
 */
function ws_app_text_as_read($text, $scopes, $viewer)
{
    return ws_app_texts_as_read(array($text), $scopes, $viewer)[0];
}

/**
 * The texts of a list as this reader is given them, by their keys. The
 * records their titles name are looked up once for all of them.
 *
 * @param string[]         $texts
 * @param string[]|null    $scopes
 * @param array|null|false $viewer ws_app_text_as_read()
 * @param array[]          $places by the same keys: the message a text stands
 *                                 in and its channel, where they are known
 * @return string[]
 */
function ws_app_texts_as_read($texts, $scopes, $viewer, $places = array())
{
    $texts = array_map('strval', (array) $texts);
    $named = array_filter($texts, function ($text) {
        return ws_app_title_place($text) !== null;
    });

    if (!$named) {
        return $texts;
    }

    // A list of inbox lines reads the texts of all its lines first
    // (ws_inbox_titles_ahead()): each line then finds its own here, kept for
    // this reader alone and until the list is drawn. frame.php, which
    // holds ws_viewer(), loads the store (access.php) with it.
    $keys = array();
    $store = null;

    if (is_array($viewer)) {
        $store = &ws_rows_ahead_store();
    }

    if (isset($store['channels_before'])) {
        foreach ($named as $key => $text) {
            $keys[$key] = serialize(array((int) ($viewer['id'] ?? 0), (int) ($viewer['guest_id'] ?? 0), $scopes, $places[$key] ?? array(0, 0), $text));

            if (isset($store['title_text'][$keys[$key]])) {
                $texts[$key] = $store['title_text'][$keys[$key]];
                unset($named[$key]);
            }
        }

        if (!$named) {
            return $texts;
        }
    }

    $reader = ws_app_title_reader($scopes, $viewer);

    foreach ($named as $key => $text) {
        $reader['place'] = $places[$key] ?? array(0, 0);
        ws_app_title_text($text, $reader);
    }

    ws_app_title_reader_ready($reader);

    foreach ($named as $key => $text) {
        $reader['place'] = $places[$key] ?? array(0, 0);
        $texts[$key] = ws_app_title_text($text, $reader);

        if (isset($keys[$key])) {
            $store['title_text'][$keys[$key]] = $texts[$key];
        }
    }

    return $texts;
}

/**
 * What a reading goes by. Texts are read twice with it: the first time
 * collects the titles whose records are looked up, the second one decides.
 *
 * @param string[]|null    $scopes
 * @param array|null|false $viewer
 * @return array scopes, viewer, place, asked, open (null while collecting)
 */
function ws_app_title_reader($scopes, $viewer)
{
    ws_app_titles_load();

    return array('scopes' => ws_change_kinds_all_read($scopes) ? null : $scopes, 'viewer' => $viewer, 'place' => array(0, 0), 'asked' => array(), 'open' => null);
}

// Decides which of the collected titles may be read.
function ws_app_title_reader_ready(&$reader)
{
    if ($reader['viewer'] === false) {
        $reader['open'] = array_fill_keys(array_keys($reader['asked']), true);

        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/title_readers.php');
    $reader['open'] = ws_titles_open($reader['viewer'], $reader['asked']);
}

/**
 * One text read with a reader (ws_app_title_reader()).
 *
 * @param string $text
 * @param array  $reader
 * @return string
 */
function ws_app_title_text($text, &$reader)
{
    $place = ws_app_title_place($text);
    $scopes = $reader['scopes'];
    $out = '';
    $from = 0;

    while ($place !== null) {
        $before = substr($text, $from, $place[0] - $from);
        $rest = substr($text, $place[1]);
        $mark = (substr($before, -2) === '**') ? '**' : ((substr($before, -8) === '<strong>') ? '</strong>' : '');
        $bold = ($mark !== '') ? strpos($rest, $mark) : false;
        $line = strcspn($rest, "\r\n");

        // The title is closed by its bold marks, or runs to the line's end.
        // So does the last quote of its line, where a row of a list gives it
        // in brackets and quotes: the rows after it are not its words.
        $closed = ($bold !== false) && ($bold <= $line);
        $quote = (!$closed && (substr($before, -2) === '("')) ? strrpos(substr($rest, 0, $line), '")') : false;
        $end = $closed ? $bold : (($quote !== false) ? $quote : $line);
        $title = substr($rest, 0, $end);
        $after = $closed ? $mark : (($quote !== false) ? '")' : '');
        $closed = $closed || ($quote !== false);
        $under = substr($rest, $end + strlen($after));

        // Without a quoted name nothing is kept from a person.
        if (($scopes === null) && (strpos(ltrim($title), '“') !== 0)) {
            $from = strlen($text) - strlen($under);
            $out .= $before . substr($text, $place[0], $from - $place[0]);
            $place = ws_app_title_place($text, $from);
            continue;
        }

        $told = ws_app_title_told($title, $closed, $scopes);

        // The name is told to whoever may see the record.
        if ($told['title'] && (strpos(ltrim($title), '“') === 0)) {
            $key = implode(' ', $reader['place']) . ($closed ? ' 1 ' : ' 0 ') . trim($title);

            if ($reader['open'] === null) {
                $reader['asked'][$key] = array('title' => trim($title), 'closed' => $closed, 'place' => $reader['place']);
            } elseif (empty($reader['open'][$key])) {
                $told = array('title' => false, 'types' => array());
            }
        }

        // Words that run on after the title on its own line are read with it
        // or not at all.
        if (!$closed && $told['title'] && !preg_match('/^ ?[^“”\n]+ #\d+$/Du', $title) && !ws_app_title_words_read($told['types'], $title, $scopes)) {
            $told = array('title' => false, 'types' => array());
        }

        $out .= $before . ($told['title'] ? substr($text, $place[0], $place[1] - $place[0]) . $title : lang('A flow asks to approve a change')) . $after;

        // Under a request's title stands the change itself.
        $words = !$closed || preg_match('/^(?:[\r\n]|<br|<\/p>)/', $under);

        if ($words && ($under !== '' || !$told['title']) && !ws_app_title_words_read($told['types'], $under, $scopes)) {
            return $out . ((!$told['title'] && !$closed && (substr($before, -strlen('“')) === '“')) ? '”' : '');
        }

        $from = strlen($text) - strlen($under);
        $place = ws_app_title_place($text, $from);
    }

    return $out . substr($text, $from);
}

/**
 * What a title says after its beginning: whether these scopes read it, and
 * the kinds of change it can be, none where that cannot be told or a scope
 * is missing.
 *
 * @param string        $title  what follows the beginning
 * @param bool          $closed whether the title ends where this text does
 * @param string[]|null $scopes null reads all
 * @return array title (bool), types (string[])
 */
function ws_app_title_told($title, $closed, $scopes)
{
    $title = trim($title);

    if (strpos($title, '“') !== 0) {
        $types = ws_app_title_types($title, ' #\d+', $closed);

        return array('title' => !empty($types), 'types' => ws_app_title_types_read($types, $scopes) ? $types : array());
    }

    $ends = array_slice(explode('” (', $title), 1);
    $types = array();

    // A closed title ends with its kind. One that nothing closes may run on
    // into the words under it, and a name may hold what looks like an end:
    // every kind it shows has to be read, the first one known.
    foreach ($closed ? array_slice($ends, -1) : $ends as $index => $end) {
        $found = ws_app_title_types($end, '( #\d+)?\)', $closed);

        if (!$found && ($index === 0)) {
            return array('title' => false, 'types' => array());
        }

        $types = array_merge($types, $found);
    }

    $types = ws_app_title_types_read($types, $scopes) ? $types : array();

    return array('title' => !empty($types), 'types' => $types);
}

/**
 * The kinds of change whose word stands at the beginning of a text; several
 * where they share it.
 *
 * @param string $text
 * @param string $after  the pattern of what follows the word
 * @param bool   $closed whether nothing may follow that
 * @return string[]
 */
function ws_app_title_types($text, $after, $closed)
{
    $types = array();

    foreach (ws_change_types() as $type => $kind) {
        $label = (string) $kind['label'];

        if (($label !== '') && preg_match('/^' . preg_quote($label, '/') . $after . ($closed ? '$/Du' : '/u'), $text)) {
            $types[] = (string) $type;
        }
    }

    return $types;
}

// Whether the application holds the scope of every one of these kinds.
function ws_app_title_types_read($types, $scopes)
{
    foreach ($types as $type) {
        if (($scopes !== null) && !in_array(ws_change_own_scope(ws_change_types()[$type]), $scopes, true)) {
            return false;
        }
    }

    return !empty($types);
}

/**
 * Whether the words under a title may be read: the record's kind is, and so
 * is every kind of record that a field they name points at.
 *
 * @param string[]      $types  ws_app_title_told()
 * @param string        $words
 * @param string[]|null $scopes null reads all
 * @return bool
 */
function ws_app_title_words_read($types, $words, $scopes)
{
    foreach (($scopes === null) ? array() : $types as $type) {
        foreach (ws_change_types()[$type]['fields'] as $name => $field) {
            $kind = ws_change_names_kind($type, $name, $field);

            if (($kind !== '') && !ws_change_kind_read($kind, $scopes) && (strpos($words, (string) $field[2]) !== false)) {
                return false;
            }
        }
    }

    return !empty($types);
}

/**
 * An answer as its reader is given it: every text of it, and the words an
 * approval request gives beside its title.
 *
 * @param mixed                 $value
 * @param string[]|null|Closure $scopes a closure is asked only for an answer
 *                                      that holds such a title
 * @param array|null|Closure    $viewer ws_app_text_as_read(), or the same
 * @return mixed
 */
function ws_app_answer_as_read($value, $scopes, $viewer)
{
    if (!ws_app_answer_named($value)) {
        return $value;
    }

    ws_app_titles_load();

    $reader = ws_app_title_reader(($scopes instanceof Closure) ? $scopes() : $scopes, ($viewer instanceof Closure) ? $viewer() : $viewer);
    ws_app_answer_read($value, $reader);
    ws_app_title_reader_ready($reader);

    return ws_app_answer_read($value, $reader);
}

// Whether a text of the answer holds such a title.
function ws_app_answer_named($value)
{
    if (is_string($value)) {
        return ws_app_title_place($value) !== null;
    }

    foreach ((is_array($value) || ($value instanceof stdClass)) ? (array) $value : array() as $item) {
        if ((is_string($item) || is_array($item) || is_object($item)) && ws_app_answer_named($item)) {
            return true;
        }
    }

    return false;
}

// The texts of an answer read with a reader (ws_app_title_reader()).
function ws_app_answer_read($value, &$reader)
{
    if (is_string($value)) {
        return (ws_app_title_place($value) === null) ? $value : ws_app_title_text($value, $reader);
    }

    if ($value instanceof stdClass) {
        return (object) ws_app_answer_read((array) $value, $reader);
    }

    if (!is_array($value)) {
        return $value;
    }

    if (isset($value['title'], $value['text']) && is_string($value['title']) && is_string($value['text']) && ($value['text'] !== '')
        && (ws_app_title_place($value['title']) !== null)) {
        $whole = '**' . $value['title'] . "**\n\n" . $value['text'];
        $value['text'] = (ws_app_title_text($whole, $reader) === $whole) ? $value['text'] : '';
    }

    foreach ($value as $key => $item) {
        if (is_string($item) || is_array($item) || is_object($item)) {
            $value[$key] = ws_app_answer_read($item, $reader);
        }
    }

    return $value;
}

// The kinds of change and their scopes, for a door that has not loaded the
// Workspace.
function ws_app_titles_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
}
