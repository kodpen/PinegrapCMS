<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the title of a flow's request to approve a change
 * (ws_step_change_ask()), as an application reads it. The title is a stored
 * text, "Approve the change: “name” (kind)", and the change behind it may be
 * gone, so the reading goes by the kind the title itself ends with. An
 * application that holds the scope of that kind reads the title as it is;
 * any other, and one whose kind cannot be told for sure, reads one neutral
 * title in its place. The words under the title follow it.
 *
 * ws_app_text_as_read() reads one text, ws_app_answer_as_read() every text
 * of an answer. Loaded by change_scopes.php and, for an answer of the API
 * and a webhook's body, by api_send() and api_webhook_enqueue().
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
 * A text as an application with these scopes reads it.
 *
 * @param string        $text
 * @param string[]|null $scopes ws_change_reader_scopes(); null reads all
 * @return string
 */
function ws_app_text_as_read($text, $scopes)
{
    $text = (string) $text;

    if (($scopes === null) || (($place = ws_app_title_place($text)) === null)) {
        return $text;
    }

    ws_app_titles_load();

    if (ws_change_kinds_all_read($scopes)) {
        return $text;
    }

    $out = '';
    $from = 0;

    while ($place !== null) {
        $before = substr($text, $from, $place[0] - $from);
        $rest = substr($text, $place[1]);
        $bold = (substr($before, -2) === '**') ? strpos($rest, '**') : false;
        $line = strcspn($rest, "\r\n");

        // The title is closed by its bold marks, or runs to the line's end.
        // So does the last quote of its line, where a row of a list gives it
        // in brackets and quotes: the rows after it are not its words.
        $closed = ($bold !== false) && ($bold <= $line);
        $quote = (!$closed && (substr($before, -2) === '("')) ? strrpos(substr($rest, 0, $line), '")') : false;
        $end = $closed ? $bold : (($quote !== false) ? $quote : $line);
        $title = substr($rest, 0, $end);
        $after = $closed ? '**' : (($quote !== false) ? '")' : '');
        $closed = $closed || ($quote !== false);
        $under = substr($rest, $end + strlen($after));
        $told = ws_app_title_told($title, $closed, $scopes);

        // Words that run on after the title on its own line are read with it
        // or not at all.
        if (!$closed && $told['title'] && !preg_match('/^ ?[^“”\n]+ #\d+$/Du', $title) && !ws_app_title_words_read($told['types'], $title, $scopes)) {
            $told = array('title' => false, 'types' => array());
        }

        $out .= $before . ($told['title'] ? substr($text, $place[0], $place[1] - $place[0]) . $title : lang('A flow asks to approve a change')) . $after;

        // Under a request's title stands the change itself.
        $words = !$closed || (($under !== '') && (strcspn($under, "\r\n") === 0));

        if ($words && ($under !== '' || !$told['title']) && !ws_app_title_words_read($told['types'], $under, $scopes)) {
            return $out . ((!$told['title'] && !$closed && (substr($before, -strlen('“')) === '“')) ? '”' : '');
        }

        $from = strlen($text) - strlen($under);
        $place = ws_app_title_place($text, $from);
    }

    return $out . substr($text, $from);
}

/**
 * What a title says after its beginning: whether the application may read
 * it, and the kinds of change it can be, none where that cannot be told or
 * a scope is missing.
 *
 * @param string   $title  what follows the beginning
 * @param bool     $closed whether the title ends where this text does
 * @param string[] $scopes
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
        if (!in_array(ws_change_own_scope(ws_change_types()[$type]), $scopes, true)) {
            return false;
        }
    }

    return !empty($types);
}

/**
 * Whether the words under a title may be read: the record's kind is, and so
 * is every kind of record that a field they name points at.
 *
 * @param string[] $types  ws_app_title_told()
 * @param string   $words
 * @param string[] $scopes
 * @return bool
 */
function ws_app_title_words_read($types, $words, $scopes)
{
    foreach ($types as $type) {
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
 * An answer as an application with these scopes reads it: every text of it,
 * and the words an approval request gives beside its title.
 *
 * @param mixed                  $value
 * @param string[]|null|callable $scopes a callable is asked only for an
 *                                       answer that holds such a title
 * @return mixed
 */
function ws_app_answer_as_read($value, $scopes)
{
    if (is_string($value)) {
        if (ws_app_title_place($value) === null) {
            return $value;
        }

        ws_app_titles_load();

        return ws_app_text_as_read($value, ($scopes instanceof Closure) ? $scopes() : $scopes);
    }

    if ($value instanceof stdClass) {
        return (object) ws_app_answer_as_read((array) $value, $scopes);
    }

    if (!is_array($value)) {
        return $value;
    }

    if (isset($value['title'], $value['text']) && is_string($value['title']) && is_string($value['text']) && ($value['text'] !== '')
        && (ws_app_title_place($value['title']) !== null)) {
        $whole = '**' . $value['title'] . "**\n\n" . $value['text'];
        $value['text'] = (ws_app_answer_as_read($whole, $scopes) === $whole) ? $value['text'] : '';
    }

    foreach ($value as $key => $item) {
        if (is_string($item) || is_array($item) || is_object($item)) {
            $value[$key] = ws_app_answer_as_read($item, $scopes);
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
