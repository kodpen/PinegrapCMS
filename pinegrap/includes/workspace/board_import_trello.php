<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the reader of a Trello board's JSON export, brought in as a
 * new channel's board. Pure: it turns the text of the file into the board
 * the preview shows and the import writes (lists as columns, labels, cards
 * as tasks with their checklists, attachments and comments), and says what
 * it leaves out. Nothing here reads the database or calls Trello.
 *
 * The export's fields, as Trello's board menu (Print, export and share >
 * Export as JSON) writes them: name, desc, closed, lists[] (id, name,
 * closed, pos), labels[] (id, name, color), members[] (id, fullName,
 * username), cards[] (id, name, desc, closed, idList, idLabels, idMembers,
 * due, start, pos, idChecklists, attachments[], cover, idMembersVoted,
 * stickers), checklists[] (id, idCard, name, pos, checkItems[] with name,
 * state, pos), actions[] (type commentCard: date, data.text, data.card.id,
 * memberCreator.fullName), customFields[] (id, name, type: checkbox, date,
 * list, number or text, pos, display.cardFront, options[] with id,
 * value.text, color, pos), and on a card customFieldItems[] (idCustomField,
 * idValue for a list's option, else value.checked, .date, .number or .text,
 * each written as text).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// ws_task_field_rules() and ws_wtable_cell_check(): the custom fields.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_fields.php');

/** The largest board file an import takes, in bytes. */
if (!defined('WS_BOARD_IMPORT_BYTES_MAX')) {
    define('WS_BOARD_IMPORT_BYTES_MAX', 20 * 1048576);
}

/** The most cards one board file may hold, archived ones counted. */
if (!defined('WS_BOARD_IMPORT_CARDS_MAX')) {
    define('WS_BOARD_IMPORT_CARDS_MAX', 2000);
}

/** The most open lists a board may bring: a channel's column limit. */
if (!defined('WS_BOARD_IMPORT_LISTS_MAX')) {
    define('WS_BOARD_IMPORT_LISTS_MAX', defined('WS_CHANNEL_STAGES_MAX') ? WS_CHANNEL_STAGES_MAX : 12);
}

/** The most labels a board brings: a channel's own label limit. */
if (!defined('WS_BOARD_IMPORT_LABELS_MAX')) {
    define('WS_BOARD_IMPORT_LABELS_MAX', defined('WS_LABELS_CHANNEL_MAX') ? WS_LABELS_CHANNEL_MAX : 30);
}

/**
 * The tone of the look nearest to a Trello label colour. Trello's shades
 * (green_dark, sky_light) take their colour's tone; no colour is gray. Pure.
 *
 * @param mixed $color
 * @return string one of the eight label tones
 */
function ws_board_import_trello_tone($color)
{
    $color = is_string($color) ? strtolower(trim($color)) : '';
    $color = (string) preg_replace('/_(dark|light)$/', '', $color);

    $tones = array(
        'green'  => 'green',
        'lime'   => 'green',
        'yellow' => 'amber',
        'orange' => 'orange',
        'red'    => 'rose',
        'pink'   => 'rose',
        'purple' => 'violet',
        'blue'   => 'blue',
        'sky'    => 'teal',
        'black'  => 'gray',
    );

    return $tones[$color] ?? 'gray';
}

/**
 * The status a list's column starts with in the preview: a list named like
 * finished work is "done", the first list and one named like work still
 * waiting to start is "todo", every other "doing". The person corrects it
 * before anything is written. Pure.
 *
 * @param int    $index the list's place among the open lists, from 0
 * @param string $name
 * @return string todo, doing or done
 */
function ws_board_import_status_guess($index, $name)
{
    // The name and the words are folded alike: mb_strtolower() alone turns
    // BİTTİ into "bi" + U+0307 + "tti" + U+0307 and YAPILDI into "yapildi",
    // so a list named in Turkish capitals met no word.
    $words = ' ' . ws_board_import_fold_name($name) . ' ';

    foreach (array('done', 'complete', 'completed', 'finished', 'closed', 'shipped', 'released', 'bitti', 'bitenler', 'biten', 'tamam', 'tamamlandı', 'tamamlanan', 'tamamlananlar', 'yapıldı', 'yapılanlar') as $word) {
        if (strpos($words, ' ' . ws_board_import_fold_name($word) . ' ') !== false) {
            return 'done';
        }
    }

    if ((int) $index === 0) {
        return 'todo';
    }

    foreach (array('to do', 'todo', 'backlog', 'ideas', 'new', 'yapılacak', 'yapılacaklar', 'fikirler', 'yeni') as $word) {
        if (strpos($words, ' ' . ws_board_import_fold_name($word) . ' ') !== false) {
            return 'todo';
        }
    }

    return 'doing';
}

/**
 * A name folded for matching people: lower case, Turkish letters as their
 * Latin twins, every run of other characters one space. Pure.
 *
 * @param string $name
 * @return string
 */
function ws_board_import_fold_name($name)
{
    $name = strtr((string) $name, array(
        'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g',
        'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c',
    ));
    $name = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);

    return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name));
}

/**
 * The team member the preview offers for a board member: the one whose name
 * is the member's full name, else whose username is the member's username.
 * Only a single match is offered; none or two give nobody. Pure.
 *
 * @param array   $member name, username (a reader's member)
 * @param array[] $people id, name, username (the people the importer may
 *                        give tasks to)
 * @return int the person's id, 0 for nobody
 */
function ws_board_import_member_guess($member, $people)
{
    foreach (array('name', 'username') as $key) {
        $wanted = ws_board_import_fold_name($member[$key] ?? '');

        if ($wanted === '') {
            continue;
        }

        $found = array();

        foreach ((array) $people as $person) {
            if (ws_board_import_fold_name($person[$key] ?? '') === $wanted) {
                $found[] = (int) $person['id'];
            }
        }

        if (count($found) === 1) {
            return $found[0];
        }
    }

    return 0;
}

/**
 * A text of the file made safe as a task's words: no control characters but
 * line breaks and tabs, line ends as \n, and text shaped like the
 * workspace's tags (<@user:12>) untagged, so a file mentions nobody. Pure.
 *
 * @param mixed $text
 * @return string
 */
function ws_board_import_text($text)
{
    if (!is_scalar($text)) {
        return '';
    }

    $text = str_replace(array("\r\n", "\r"), "\n", (string) $text);
    $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);

    if (function_exists('ws_note_import_untag')) {
        $text = ws_note_import_untag($text);
    }

    return trim($text);
}

/**
 * A one-line name of the file: line breaks and runs of spaces as one space,
 * cut at $max characters. Pure.
 *
 * @param mixed $text
 * @param int   $max
 * @return string
 */
function ws_board_import_line($text, $max)
{
    $text = trim((string) preg_replace('/\s+/u', ' ', ws_board_import_text($text)));

    return function_exists('mb_substr') ? mb_substr($text, 0, (int) $max, 'UTF-8') : substr($text, 0, (int) $max);
}

/**
 * A Trello time (ISO 8601, UTC) as a day of the site's clock. Pure.
 *
 * @param mixed  $value
 * @param string $zone  the site's time zone; '' reads PHP's default
 * @return string|null Y-m-d, null for none or a time not understood
 */
function ws_board_import_day($value, $zone = '')
{
    return ws_board_import_clock($value, $zone, 'Y-m-d');
}

/**
 * A Trello time (ISO 8601, UTC) on the site's clock. Pure.
 *
 * @param mixed  $value
 * @param string $zone   the site's time zone; '' reads PHP's default
 * @param string $format as DateTime::format() takes it
 * @return string|null null for none or a time not understood
 */
function ws_board_import_clock($value, $zone, $format)
{
    $time = ws_board_import_time($value);

    if ($time === 0) {
        return null;
    }

    try {
        $date = new DateTime('@' . $time);
        $date->setTimezone(new DateTimeZone(($zone !== '') ? $zone : date_default_timezone_get()));
    } catch (Exception $exception) {
        return null;
    }

    return $date->format($format);
}

/**
 * A Trello time (ISO 8601) as a Unix time. Pure.
 *
 * @param mixed $value
 * @return int 0 for none or a time not understood
 */
function ws_board_import_time($value)
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value)) {
        return 0;
    }

    $time = strtotime($value);

    return ($time === false) ? 0 : (int) $time;
}

/**
 * Entries of a list in Trello's order: by pos, then by their place in the
 * file. Entries that are not objects are dropped. Pure.
 *
 * @param mixed $items
 * @return array[]
 */
function ws_board_import_by_pos($items)
{
    $rows = array();
    $place = 0;

    foreach ((is_array($items) ? $items : array()) as $item) {
        if (is_array($item)) {
            $rows[] = array('pos' => is_numeric($item['pos'] ?? null) ? (float) $item['pos'] : 0.0, 'place' => $place++, 'item' => $item);
        }
    }

    usort($rows, function ($a, $b) {
        if ($a['pos'] === $b['pos']) {
            return $a['place'] - $b['place'];
        }

        return ($a['pos'] < $b['pos']) ? -1 : 1;
    });

    return array_column($rows, 'item');
}

/**
 * A name nothing else has: the name itself, or with " (2)", " (3)" … after
 * it, cut so that both fit. Pure.
 *
 * @param string   $name
 * @param int      $max    characters
 * @param callable $in_use function ($name): bool
 * @return string
 */
function ws_board_import_free_name($name, $max, $in_use)
{
    $free = $name;

    for ($number = 2; $in_use($free); $number++) {
        $tail = ' (' . $number . ')';
        $free = rtrim(mb_substr($name, 0, (int) $max - strlen($tail), 'UTF-8')) . $tail;
    }

    return $free;
}

/**
 * The rows that fit under a limit, in their own order: those a card uses
 * come before those none does. Pure.
 *
 * @param array[] $rows each with id
 * @param array   $used id => anything, for those a card uses
 * @param int     $max
 * @return array[]
 */
function ws_board_import_within($rows, $used, $max)
{
    $room = (int) $max - count(array_filter($rows, function ($row) use ($used) { return isset($used[(string) $row['id']]); }));
    $kept = array();

    foreach ((count($rows) > $max) ? $rows : array() as $row) {
        // Every used row is asked for; an unused one takes a place left over.
        if (isset($used[(string) $row['id']]) || ($room-- > 0)) {
            $kept[] = $row;
        }
    }

    return (count($rows) > $max) ? array_slice($kept, 0, $max) : $rows;
}

/**
 * What a card's item of a custom field says: a list's item names an option
 * (idValue), any other holds {"text": …}, {"number": …}, {"date": …} or
 * {"checked": …}. Pure.
 *
 * @param array $item
 * @return bool false for an item emptied in Trello
 */
function ws_board_import_trello_item_filled($item)
{
    if (is_scalar($item['idValue'] ?? null) && ((string) $item['idValue'] !== '')) {
        return true;
    }

    foreach (is_array($item['value'] ?? null) ? $item['value'] : array() as $value) {
        if (($value !== null) && ($value !== '')) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a number field keeps a figure whole: at most $decimals places and
 * the 15 digits a stored number holds. Pure.
 *
 * @param mixed $number a figure as Trello writes it ("-12.50", "1e3") or a number
 * @param int   $decimals
 * @return bool
 */
function ws_board_import_number_whole($number, $decimals)
{
    if (!is_string($number)) {
        return round((float) $number, (int) $decimals) === (float) $number;
    }

    if (!preg_match('/^-?([0-9]*)\.?([0-9]*)(?:[eE]([-+]?[0-9]{1,4}))?$/', trim($number), $parts)) {
        return false;
    }

    $places = strlen(rtrim($parts[2], '0')) - (int) ($parts[3] ?? 0);

    return ($places <= (int) $decimals) && (strlen(trim($parts[1] . $parts[2], '0')) <= 15);
}

/**
 * The value a task keeps of a card's custom field item, checked as the
 * task's own field takes it (ws_wtable_cell_check()). Pure.
 *
 * @param array  $field   the task field: type, options
 * @param array  $choices a list's option id => the status choice's key
 * @param array  $item    customFieldItems[] entry, filled
 * @param string $zone    the site's time zone
 * @return array value (null: none to keep), left (it could not be kept),
 *               cut (kept shorter than it was)
 */
function ws_board_import_trello_field_value($field, $choices, $item, $zone)
{
    $type = (string) $field['type'];
    $column = ws_task_field_column($field);
    $left = array('value' => null, 'left' => true, 'cut' => false);
    $cut = false;

    if ($type === 'status') {
        $value = is_scalar($item['idValue'] ?? null) ? ($choices[(string) $item['idValue']] ?? null) : null;
    } else {
        $value = is_array($item['value'] ?? null) ? ($item['value'][($type === 'checkbox') ? 'checked' : $type] ?? null) : null;
    }

    if ($value === null) {
        return $left;
    }

    if ($type === 'date') {
        $value = ws_board_import_clock($value, $zone, !empty($column['options']['time']) ? 'Y-m-d H:i' : 'Y-m-d');

        if ($value === null) {
            return $left;
        }
    } elseif ($type === 'text') {
        $value = ws_board_import_text($value);
        $max = (int) ws_wtable_limits()['text'];

        if (mb_strlen($value, 'UTF-8') > $max) {
            $value = rtrim(mb_substr($value, 0, $max - 1, 'UTF-8')) . '…';
            $cut = true;
        }
    } elseif ($type === 'number') {
        $cut = !is_scalar($value) || !ws_board_import_number_whole($value, (int) $column['options']['decimals']);
    }

    $cell = ws_wtable_cell_check($column, $value);

    if (!$cell['ok']) {
        return $left;
    }

    return array('value' => ($cell['value'] === false) ? null : $cell['value'], 'left' => false, 'cut' => $cut);
}

/**
 * A list field's options as a status's choices, in their order: one a name;
 * an option without a name is "—". Past the limit of a status the options
 * no card uses go first. Pure.
 *
 * @param mixed $options customFields[].options
 * @param array $used    option id => true, those a card holds
 * @return array choices (key, label, color), keys (option id => key),
 *               over (how many were left out)
 */
function ws_board_import_trello_choices($options, $used)
{
    $limits = ws_wtable_limits();
    $by_name = array();
    $rows = array();

    foreach (ws_board_import_by_pos($options) as $option) {
        $id = is_scalar($option['id'] ?? null) ? (string) $option['id'] : '';

        if ($id === '') {
            continue;
        }

        $name = ws_board_import_line($option['value']['text'] ?? '', 1000);
        $name = ($name !== '') ? $name : '—';

        // Two options of one name are one choice, as the "Choices" of the
        // window "Task fields" are.
        if (isset($by_name[$name])) {
            $rows[$by_name[$name]]['ids'][] = $id;
            $used += isset($used[$id]) ? array($rows[$by_name[$name]]['id'] => true) : array();
            continue;
        }

        $by_name[$name] = count($rows);
        $rows[] = array('id' => $id, 'ids' => array($id), 'name' => $name, 'color' => $option['color'] ?? null);
    }

    $choices = array();
    $labels = array();
    $keys = array();

    foreach (ws_board_import_within($rows, $used, $limits['statuses']) as $index => $row) {
        $label = ws_board_import_free_name(mb_substr($row['name'], 0, $limits['status_label'], 'UTF-8'), $limits['status_label'], function ($name) use (&$labels) {
            return isset($labels[$name]);
        });
        $labels[$label] = true;
        $plain = !is_string($row['color']) || in_array(strtolower(trim($row['color'])), array('', 'none'), true);
        $choices[] = array('key' => 's' . ($index + 1), 'label' => $label, 'color' => $plain ? '' : ws_label_tone_colour(ws_board_import_trello_tone($row['color'])));

        foreach ($row['ids'] as $id) {
            $keys[$id] = 's' . ($index + 1);
        }
    }

    return array('choices' => $choices, 'keys' => $keys, 'over' => count($rows) - count($choices));
}

/**
 * A board's custom fields as a channel's task fields, and the cards' values
 * as those fields keep them. Each field is checked as one made on the
 * screen (ws_task_field_rules()): checkbox, date, number and text keep
 * their type, a list is a status with its choices. A field without a name
 * takes its type's; a second field of one name gets a number after it, as
 * a card may hold a value of both. Past the channel's limit the fields no
 * card uses go first. Pure but for lang().
 *
 * @param mixed   $custom the export's customFields
 * @param array[] $items  card's place => its customFieldItems
 * @param string  $zone   the site's time zone
 * @return array fields (key, name, type, options, on_card), values (card's
 *               place => field key => value), warnings (code => how many)
 */
function ws_board_import_trello_fields($custom, $items, $zone)
{
    $types = array('checkbox' => 'checkbox', 'date' => 'date', 'number' => 'number', 'text' => 'text', 'list' => 'status');
    $warnings = array('fields_over' => 0, 'fields_unusable' => 0, 'field_choices_over' => 0, 'field_values_left' => 0, 'field_values_cut' => 0);
    $held = array();
    $values = array();

    // The filled items by field, one a card.
    foreach ($items as $place => $card_items) {
        foreach (is_array($card_items) ? $card_items : array() as $item) {
            if (!is_array($item) || !ws_board_import_trello_item_filled($item)) {
                continue;
            }

            $id = is_scalar($item['idCustomField'] ?? null) ? (string) $item['idCustomField'] : '';

            if (($id === '') || isset($held[$id][$place])) {
                $warnings['field_values_left']++;
                continue;
            }

            $held[$id][$place] = $item;
        }
    }

    $rows = array();

    foreach (ws_board_import_by_pos($custom) as $row) {
        $id = is_scalar($row['id'] ?? null) ? (string) $row['id'] : '';
        $type = is_string($row['type'] ?? null) ? $row['type'] : '';

        if (($id === '') || isset($rows[$id]) || !isset($types[$type])) {
            $warnings['fields_unusable']++;
            continue;
        }

        $used = array();

        foreach (($type === 'list') ? ($held[$id] ?? array()) : array() as $item) {
            $used += is_scalar($item['idValue'] ?? null) ? array((string) $item['idValue'] => true) : array();
        }

        $list = ($type === 'list') ? ws_board_import_trello_choices($row['options'] ?? null, $used) : null;

        // A list without a choice holds nothing, and a status needs one.
        if (($list !== null) && empty($list['choices'])) {
            $warnings['fields_unusable']++;
            continue;
        }

        $rows[$id] = array('id' => $id, 'row' => $row, 'type' => $types[$type], 'list' => $list);
    }

    $within = ws_board_import_within(array_values($rows), $held, WS_TASK_FIELDS_MAX);
    $warnings['fields_over'] = count($rows) - count($within);
    $fields = array();
    $kept = array();

    foreach ($within as $one) {
        $id = $one['id'];
        $own = $held[$id] ?? array();
        $options = array();

        if ($one['type'] === 'status') {
            $options['choices'] = $one['list']['choices'];
            $warnings['field_choices_over'] += $one['list']['over'];
        } elseif ($one['type'] === 'number') {
            // Trello's numbers have no set places: the most a field keeps.
            $options['decimals'] = 6;
        } elseif ($one['type'] === 'date') {
            // With the time when a card's value has one.
            $options['time'] = false;

            foreach ($own as $item) {
                $clock = ws_board_import_clock($item['value']['date'] ?? null, $zone, 'H:i');

                if (($clock !== null) && ($clock !== '00:00')) {
                    $options['time'] = true;
                    break;
                }
            }
        }

        $max = (int) ws_wtable_limits()['name'];
        $name = ws_board_import_line($one['row']['name'] ?? '', $max);
        $taken = array_column($fields, 'name');
        $data = array(
            'name'    => ws_board_import_free_name(($name !== '') ? $name : (string) ws_task_field_types()[$one['type']], $max, function ($name) use ($taken) {
                return ws_label_name_in_use($name, $taken);
            }),
            'type'    => $one['type'],
            'options' => $options,
        );

        // A file that does not say it leaves the switch as a new field's.
        if (isset($one['row']['display']['cardFront'])) {
            $data['on_card'] = $one['row']['display']['cardFront'];
        }

        $rules = ws_task_field_rules($kept, $data);

        if (!$rules['ok']) {
            $warnings['fields_unusable']++;
            continue;
        }

        $field = array('id' => count($kept) + 1) + $rules['sets'];
        $kept[] = $field;
        $fields[] = array(
            'key'     => $id,
            'name'    => $field['name'],
            'type'    => $field['type'],
            'options' => ws_task_field_column($field)['options'],
            'on_card' => ws_task_field_on_card($field),
        );

        foreach ($own as $place => $item) {
            $value = ws_board_import_trello_field_value($field, $one['list']['keys'] ?? array(), $item, $zone);
            $warnings['field_values_left'] += $value['left'] ? 1 : 0;
            $warnings['field_values_cut'] += $value['cut'] ? 1 : 0;

            if ($value['value'] !== null) {
                $values[$place][$id] = $value['value'];
            }
        }

        unset($held[$id]);
    }

    // The values of a field the file does not hold, or one left out.
    foreach ($held as $own) {
        $warnings['field_values_left'] += count($own);
    }

    return array('fields' => $fields, 'values' => $values, 'warnings' => $warnings);
}

/**
 * Reads a Trello board export.
 *
 * The answer's board: name, topic (the board's description, one line),
 * lists (key, name, status as guessed), labels (key, name, tone), members
 * (key, name, username), fields (key, name, type, options, on_card: the
 * custom fields as task fields), cards (title, description, list, labels,
 * members, start_date, due_date, archived, comments: author, time, text,
 * fields: field key => value), counts and warnings (code => how many, for what is left out).
 *
 * @param string $text       the file's bytes
 * @param array  $tone_names tone => the name a label without one gets;
 *                           missing tones read as the tone itself
 * @param string $zone       the site's time zone for due and start days
 * @return array ok, error (not_json, not_trello, no_lists, too_many_lists,
 *               too_many_cards), count (with the two limits), board
 */
function ws_board_import_trello_read($text, $tone_names = array(), $zone = '')
{
    $fail = function ($error, $count = 0) {
        return array('ok' => false, 'error' => $error, 'count' => (int) $count, 'board' => null);
    };

    $text = (string) $text;

    // A BOM written by an editor the file went through.
    if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) {
        $text = substr($text, 3);
    }

    $data = json_decode($text, true, 64);

    if (!is_array($data)) {
        return $fail('not_json');
    }

    // A board export holds its lists and cards; any other JSON is refused
    // before it is read further.
    if (!isset($data['lists'], $data['cards']) || !is_array($data['lists']) || !is_array($data['cards']) || !is_scalar($data['name'] ?? null)) {
        return $fail('not_trello');
    }

    $warnings = array();
    $warn = function ($code, $count = 1) use (&$warnings) {
        if ($count > 0) {
            $warnings[$code] = ($warnings[$code] ?? 0) + (int) $count;
        }
    };

    // Lists: the open ones, in the board's order.
    $lists = array();
    $open_lists = array();

    foreach (ws_board_import_by_pos($data['lists']) as $list) {
        $key = is_scalar($list['id'] ?? null) ? (string) $list['id'] : '';

        if ($key === '') {
            continue;
        }

        if (!empty($list['closed'])) {
            $warn('archived_lists');
            continue;
        }

        $name = ws_board_import_line($list['name'] ?? '', 60);
        $open_lists[$key] = true;
        $lists[] = array(
            'key'    => $key,
            'name'   => ($name !== '') ? $name : '—',
            'status' => ws_board_import_status_guess(count($lists), $name),
        );
    }

    if (empty($lists)) {
        return $fail('no_lists');
    }

    if (count($lists) > WS_BOARD_IMPORT_LISTS_MAX) {
        return $fail('too_many_lists', count($lists));
    }

    if (count($data['cards']) > WS_BOARD_IMPORT_CARDS_MAX) {
        return $fail('too_many_cards', count($data['cards']));
    }

    // Labels: one a name, case not counted as the channel's labels count it
    // (ws_label_names_same(): İADE is iade, IŞIK is ışık), so no label of
    // the file is refused there as a name already taken; a label without a
    // name is called by its tone, so two such of one colour become one label.
    $labels = array();
    $label_alias = array();

    foreach ((is_array($data['labels'] ?? null) ? $data['labels'] : array()) as $label) {
        if (!is_array($label) || !is_scalar($label['id'] ?? null)) {
            continue;
        }

        $tone = ws_board_import_trello_tone($label['color'] ?? null);
        $name = ws_board_import_line($label['name'] ?? '', defined('WS_LABEL_NAME_MAX') ? WS_LABEL_NAME_MAX : 40);

        if ($name === '') {
            $name = (string) ($tone_names[$tone] ?? ucfirst($tone));
        }

        $same = '';

        foreach ($labels as $kept) {
            if (function_exists('ws_label_names_same') ? ws_label_names_same($kept['name'], $name) : (mb_strtolower($kept['name'], 'UTF-8') === mb_strtolower($name, 'UTF-8'))) {
                $same = $kept['key'];
                break;
            }
        }

        if ($same !== '') {
            $label_alias[(string) $label['id']] = $same;
            continue;
        }

        if (count($labels) >= WS_BOARD_IMPORT_LABELS_MAX) {
            $warn('labels_over');
            continue;
        }

        $key = (string) $label['id'];
        $label_alias[$key] = $key;
        $labels[] = array('key' => $key, 'name' => $name, 'tone' => $tone);
    }

    // Members.
    $members = array();
    $member_names = array();

    foreach ((is_array($data['members'] ?? null) ? $data['members'] : array()) as $member) {
        if (!is_array($member) || !is_scalar($member['id'] ?? null)) {
            continue;
        }

        $key = (string) $member['id'];
        $username = ws_board_import_line($member['username'] ?? '', 100);
        $name = ws_board_import_line($member['fullName'] ?? '', 100);
        $member_names[$key] = ($name !== '') ? $name : $username;
        $members[] = array('key' => $key, 'name' => $member_names[$key], 'username' => $username);
    }

    // Checklists by card, each in its order.
    $checklists = array();
    $checklist_count = 0;

    foreach (ws_board_import_by_pos($data['checklists'] ?? array()) as $checklist) {
        $card_key = is_scalar($checklist['idCard'] ?? null) ? (string) $checklist['idCard'] : '';

        if ($card_key === '') {
            continue;
        }

        $items = array();

        foreach (ws_board_import_by_pos($checklist['checkItems'] ?? array()) as $item) {
            $words = ws_board_import_line($item['name'] ?? '', 500);

            if ($words !== '') {
                $items[] = '- [' . ((($item['state'] ?? '') === 'complete') ? 'x' : ' ') . '] ' . $words;
            }
        }

        $checklists[$card_key][] = array('name' => ws_board_import_line($checklist['name'] ?? '', 200), 'items' => $items);
        $checklist_count++;
    }

    // Comments by card, oldest first (the export lists actions newest first).
    $comments = array();

    foreach ((is_array($data['actions'] ?? null) ? $data['actions'] : array()) as $action) {
        if (!is_array($action) || (($action['type'] ?? '') !== 'commentCard')) {
            continue;
        }

        $card_key = is_scalar($action['data']['card']['id'] ?? null) ? (string) $action['data']['card']['id'] : '';
        $words = ws_board_import_text($action['data']['text'] ?? '');

        if (($card_key === '') || ($words === '')) {
            continue;
        }

        $author = ws_board_import_line($action['memberCreator']['fullName'] ?? '', 100);

        if (($author === '') && is_scalar($action['idMemberCreator'] ?? null)) {
            $author = (string) ($member_names[(string) $action['idMemberCreator']] ?? '');
        }

        $comments[$card_key][] = array(
            'author' => $author,
            'time'   => ws_board_import_time($action['date'] ?? null),
            'text'   => function_exists('ws_note_import_convert') ? ws_note_import_convert($words) : $words,
        );
    }

    foreach ($comments as $card_key => $list) {
        usort($list, function ($a, $b) {
            return $a['time'] - $b['time'];
        });
        $comments[$card_key] = $list;
    }

    // Cards, list by list in the board's order.
    $cards = array();
    $archived = 0;
    $attachment_count = 0;
    $comment_count = 0;
    $field_items = array();

    foreach (ws_board_import_by_pos($data['cards']) as $card) {
        $key = is_scalar($card['id'] ?? null) ? (string) $card['id'] : '';
        $list_key = is_scalar($card['idList'] ?? null) ? (string) $card['idList'] : '';

        if ($key === '') {
            continue;
        }

        if (!isset($open_lists[$list_key])) {
            $warn('cards_in_archived_lists');
            continue;
        }

        $title = ws_board_import_line($card['name'] ?? '', 255);

        if ($title === '') {
            $warn('cards_without_title');
            continue;
        }

        $parts = array();
        $description = ws_board_import_text($card['desc'] ?? '');

        if ($description !== '') {
            $parts[] = function_exists('ws_note_import_convert') ? ws_note_import_convert($description) : $description;
        }

        foreach ($checklists[$key] ?? array() as $checklist) {
            if (empty($checklist['items'])) {
                continue;
            }

            $parts[] = (($checklist['name'] !== '') ? '**' . $checklist['name'] . "**\n" : '') . implode("\n", $checklist['items']);
        }

        $files = array();

        foreach ((is_array($card['attachments'] ?? null) ? $card['attachments'] : array()) as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }

            $url = is_string($attachment['url'] ?? null) ? trim($attachment['url']) : '';
            $name = ws_board_import_line($attachment['name'] ?? '', 200);

            if ($name === '') {
                $name = ($url !== '') ? ws_board_import_line(basename((string) parse_url($url, PHP_URL_PATH)), 200) : '';
            }

            if (($name === '') && ($url === '')) {
                continue;
            }

            // Only a web address is linked: the task's text draws http links only.
            $name = str_replace(array('[', ']'), array('(', ')'), $name);
            $files[] = preg_match('#^https?://\S+$#i', $url) ? '- File: [' . $name . '](' . str_replace(array('(', ')', ' '), array('%28', '%29', '%20'), $url) . ')' : '- File: ' . $name;
            $attachment_count++;
        }

        if (!empty($files)) {
            $parts[] = implode("\n", $files);
        }

        if (!empty($card['cover']['idAttachment']) || !empty($card['cover']['color']) || !empty($card['cover']['idUploadedBackground'])) {
            $warn('covers');
        }

        if (!empty($card['stickers']) && is_array($card['stickers'])) {
            $warn('stickers');
        }

        if (!empty($card['idMembersVoted']) && is_array($card['idMembersVoted'])) {
            $warn('votes');
        }

        $card_labels = array();

        foreach ((is_array($card['idLabels'] ?? null) ? $card['idLabels'] : array()) as $label_key) {
            if (is_scalar($label_key) && isset($label_alias[(string) $label_key]) && !in_array($label_alias[(string) $label_key], $card_labels, true)) {
                $card_labels[] = $label_alias[(string) $label_key];
            }
        }

        $max_labels = defined('WS_TASK_LABELS_MAX') ? WS_TASK_LABELS_MAX : 10;

        if (count($card_labels) > $max_labels) {
            $warn('card_labels_over');
            $card_labels = array_slice($card_labels, 0, $max_labels);
        }

        $card_members = array();

        foreach ((is_array($card['idMembers'] ?? null) ? $card['idMembers'] : array()) as $member_key) {
            if (is_scalar($member_key) && isset($member_names[(string) $member_key]) && !in_array((string) $member_key, $card_members, true)) {
                $card_members[] = (string) $member_key;
            }
        }

        $start = ws_board_import_day($card['start'] ?? null, $zone);
        $due = ws_board_import_day($card['due'] ?? null, $zone);

        // A task cannot start after it is due: the start goes.
        if (($start !== null) && ($due !== null) && ($start > $due)) {
            $start = null;
        }

        $closed = !empty($card['closed']);

        if ($closed) {
            $archived++;
        }

        $comment_count += count($comments[$key] ?? array());
        $field_items[count($cards)] = $card['customFieldItems'] ?? null;

        $cards[] = array(
            'title'       => $title,
            'description' => function_exists('mb_substr') ? mb_substr(implode("\n\n", $parts), 0, 8000, 'UTF-8') : substr(implode("\n\n", $parts), 0, 8000),
            'list'        => $list_key,
            'labels'      => $card_labels,
            'members'     => $card_members,
            'start_date'  => $start,
            'due_date'    => $due,
            'archived'    => $closed,
            'comments'    => $comments[$key] ?? array(),
            'fields'      => array(),
        );
    }

    $custom = ws_board_import_trello_fields($data['customFields'] ?? null, $field_items, $zone);

    foreach ($custom['values'] as $place => $values) {
        $cards[$place]['fields'] = $values;
    }

    foreach ($custom['warnings'] as $code => $count) {
        $warn($code, $count);
    }

    return array(
        'ok'    => true,
        'error' => '',
        'count' => 0,
        'board' => array(
            'source'   => 'trello',
            'name'     => ws_board_import_line($data['name'], 80),
            'topic'    => ws_board_import_line($data['desc'] ?? '', 255),
            'lists'    => $lists,
            'labels'   => $labels,
            'members'  => $members,
            'fields'   => $custom['fields'],
            'cards'    => $cards,
            'counts'   => array(
                'lists'       => count($lists),
                'cards'       => count($cards),
                'archived'    => $archived,
                'labels'      => count($labels),
                'members'     => count($members),
                'fields'      => count($custom['fields']),
                'checklists'  => $checklist_count,
                'comments'    => $comment_count,
                'attachments' => $attachment_count,
            ),
            'warnings' => $warnings,
        ),
    );
}
