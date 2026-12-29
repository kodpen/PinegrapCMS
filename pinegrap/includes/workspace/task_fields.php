<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's own task fields. A channel defines up to
 * WS_TASK_FIELDS_MAX fields for its tasks (ws_channel_task_fields), each of
 * one of the simple types of the workflow tables (text, number, money, date,
 * person, status, checkbox); a task keeps its values in ws_tasks.fields, one
 * JSON object by field id, as a workflow table row keeps its cells. The
 * options and the value checks are the workflow tables' own
 * (ws_wtable_column_options_check(), ws_wtable_cell_check()), called here.
 *
 * A field's type is chosen once. "On the card" is the key card of its
 * options: a new field starts with it, and every field that has it shows,
 * with no limit (ws_task_field_lines()). Fields are made and changed by who may
 * change the channel's settings; values are written on the task's own write
 * path (ws_task_update()) by whoever may change the task. A deleted field's
 * values, and a moved task's values of its old channel, are left out on read
 * and dropped at the task's next write of its fields; nothing sweeps them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// ws_label_names_same(): a name compared with case not counted.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');

/** The most fields one channel defines for its tasks. */
if (!defined('WS_TASK_FIELDS_MAX')) {
    define('WS_TASK_FIELDS_MAX', 50);
}

/**
 * Has the database the field table and the task's column (2026.11.0,
 * 11.0.317)?
 *
 * @return bool
 */
function ws_task_fields_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_channel_task_fields', 'options') && pg_schema_has('ws_tasks', 'fields');
    }

    return $ready;
}

/**
 * The types a task field takes, each with the workflow tables' label.
 * Formula, lookup, rollup, list and the links stay with the tables.
 *
 * @return array type => label
 */
function ws_task_field_types()
{
    $all = ws_wtable_column_types();
    $out = array();

    foreach (array('text', 'number', 'money', 'date', 'person', 'status', 'checkbox') as $type) {
        $out[$type] = $all[$type];
    }

    return $out;
}

/**
 * A field as the workflow tables' validators read a column: its type and
 * its options without the card key. Pure.
 *
 * @param array $field type, options (array)
 * @return array type, options
 */
function ws_task_field_column($field)
{
    $options = (isset($field['options']) && is_array($field['options'])) ? $field['options'] : array();
    unset($options['card'], $options['key']);

    return array('type' => (string) ($field['type'] ?? ''), 'options' => $options);
}

/**
 * Whether a field is shown on the task's card. Pure.
 *
 * @param array $field
 * @return bool
 */
function ws_task_field_on_card($field)
{
    return !empty($field['options']['card']);
}

/**
 * Checks a field to add or change against the channel's other fields,
 * without the database. A new field needs a name and a type and starts "On
 * the card" unless on_card says otherwise; a field's type never changes; a
 * field past WS_TASK_FIELDS_MAX is refused.
 * Options sent for a field that has some are laid over them, then checked
 * as a workflow table column of the type (ws_wtable_column_options_check()).
 *
 * @param array[]    $fields the channel's fields (options decoded)
 * @param array      $data   name, type, options, on_card
 * @param array|null $field  the field changed, null for a new one
 * @return array ok, error, param, sets (name, type, options)
 */
function ws_task_field_rules($fields, $data, $field = null)
{
    $fail = function ($error, $param) {
        return array('ok' => false, 'error' => $error, 'param' => $param, 'sets' => array());
    };
    $data = (array) $data;
    $others = array();

    foreach ((array) $fields as $row) {
        if (($field === null) || ((int) $row['id'] !== (int) $field['id'])) {
            $others[] = $row;
        }
    }

    if (($field === null) && (count($others) >= WS_TASK_FIELDS_MAX)) {
        return $fail('limit_reached', '');
    }

    $sets = array();

    if (($field === null) || array_key_exists('name', $data)) {
        $name = ws_wtable_name_check($data['name'] ?? '');

        if (!$name['ok']) {
            return $fail($name['error'], 'name');
        }

        // Case not counted by the general rule or the Turkish one (İade is iade).
        foreach ($others as $row) {
            if (ws_label_names_same((string) $row['name'], $name['value'])) {
                return $fail('name_taken', 'name');
            }
        }

        $sets['name'] = $name['value'];
    }

    $type = ($field !== null) ? (string) $field['type'] : (is_string($data['type'] ?? null) ? $data['type'] : '');

    if (($field !== null) && array_key_exists('type', $data) && ((string) $data['type'] !== $type)) {
        return $fail('type_fixed', 'type');
    }

    if (!isset(ws_task_field_types()[$type])) {
        return $fail('type_unknown', 'type');
    }

    $kept = ($field !== null) ? ws_task_field_column($field)['options'] : array();
    $card = ($field === null) || ws_task_field_on_card($field);

    if (($field === null) || array_key_exists('options', $data)) {
        $sent = is_array($data['options'] ?? null) ? $data['options'] : array();
        unset($sent['card'], $sent['key']);
        $options = ws_wtable_column_options_check($type, array_merge($kept, $sent));

        if (!$options['ok']) {
            return $fail($options['error'], 'options');
        }

        $kept = $options['value'];
    }

    if (array_key_exists('on_card', $data)) {
        $card = !empty($data['on_card']) && ($data['on_card'] !== 'false');
    }

    if ($card) {
        $kept['card'] = true;
    }

    $sets['type'] = $type;
    $sets['options'] = $kept;

    return array('ok' => true, 'error' => '', 'param' => '', 'sets' => $sets);
}

/**
 * The fields' ids in their order after one moves a place up or down; null
 * when it is not among them or stands at that edge. Pure.
 *
 * @param array[] $fields in their order
 * @param int     $field_id
 * @param string  $direction up or down
 * @return int[]|null
 */
function ws_task_field_move_order($fields, $field_id, $direction)
{
    $ids = array_map('intval', array_column(array_values((array) $fields), 'id'));
    $at = array_search((int) $field_id, $ids, true);
    $to = ($at === false) ? false : (($direction === 'up') ? $at - 1 : (($direction === 'down') ? $at + 1 : false));

    if (($to === false) || ($to < 0) || ($to >= count($ids))) {
        return null;
    }

    $ids[$at] = $ids[$to];
    $ids[$to] = (int) $field_id;

    return $ids;
}

/**
 * A task's values that belong to the fields given: the stored JSON read and
 * every key that is not one of them (a deleted field, a field of the
 * channel the task left) left out. Pure.
 *
 * @param array[]      $fields the fields of the task's channel
 * @param string|array $stored ws_tasks.fields
 * @return array field id (string) => value
 */
function ws_task_field_values_kept($fields, $stored)
{
    $values = is_array($stored) ? $stored : json_decode((string) $stored, true);
    $out = array();

    if (!is_array($values)) {
        return $out;
    }

    foreach ((array) $fields as $field) {
        $key = (string) (int) $field['id'];

        if (array_key_exists($key, $values) && ($values[$key] !== null)) {
            $out[$key] = $values[$key];
        }
    }

    return $out;
}

/**
 * The values asked for a task, checked: each key a field of the task's
 * channel, each value through ws_wtable_cell_check() as a column of the
 * field's type, a person newly given a member of the team
 * (ws_wtable_person_cells_refusal()). An empty value, and an unticked
 * checkbox, clears the field. Answers the task's whole set afterwards, the
 * values of deleted fields dropped. Pure but for the team read when no
 * ids are given.
 *
 * @param array[]    $fields   the fields of the task's channel
 * @param array      $current  ws_task_field_values_kept()
 * @param mixed      $asked    field id => value
 * @param int[]|null $team_ids
 * @return array ok, error, field_id, values
 */
function ws_task_field_values_rules($fields, $current, $asked, $team_ids = null)
{
    $fail = function ($error, $field_id) {
        return array('ok' => false, 'error' => $error, 'field_id' => (int) $field_id, 'values' => array());
    };

    if (!is_array($asked)) {
        return $fail('fields_invalid', 0);
    }

    $by_id = array();

    foreach ((array) $fields as $field) {
        $by_id[(string) (int) $field['id']] = $field;
    }

    $values = ws_task_field_values_kept($fields, $current);
    $columns = array();
    $given = array();

    foreach ($asked as $key => $value) {
        $key = (string) $key;

        if (!isset($by_id[$key])) {
            return $fail('field_unknown', (int) $key);
        }

        $column = ws_task_field_column($by_id[$key]);
        $cell = ws_wtable_cell_check($column, $value);

        if (!$cell['ok']) {
            return $fail($cell['error'], (int) $key);
        }

        $columns[$key] = $column;
        $given[$key] = $cell['value'];
    }

    $refused = empty($given) ? null : ws_wtable_person_cells_refusal($columns, $given, $values, $team_ids);

    if ($refused !== null) {
        return $fail('not_person', (int) key($refused['errors']));
    }

    foreach ($given as $key => $value) {
        if (($value === null) || ($value === false)) {
            unset($values[$key]);
        } else {
            $values[$key] = $value;
        }
    }

    return array('ok' => true, 'error' => '', 'field_id' => 0, 'values' => $values);
}

/**
 * A value as one line of text, as the channel export writes it: a figure
 * the way the site writes figures, money with its currency, a status by
 * its label, a person by name, a ticked checkbox as a tick.
 *
 * @param array $field
 * @param mixed $value
 * @param array $people user id => name
 * @return string '' for an empty value
 */
function ws_task_field_value_text($field, $value, $people = array())
{
    $options = ws_task_field_column($field)['options'];

    switch ((string) $field['type']) {
        case 'number':
            return is_numeric($value) ? ws_wtable_screen_figure_text(ws_wtable_screen_number_text($value)) : '';
        case 'money':
            $text = ws_wtable_screen_figure_text(ws_wtable_screen_money_text((int) $value, (int) ($options['decimals'] ?? 2)));
            $currency = (string) ($options['currency'] ?? '');

            return ($currency !== '') ? $text . ' ' . $currency : $text;
        case 'person':
            return (string) ($people[(int) $value] ?? ('#' . (int) $value));
        case 'status':
            foreach ((array) ($options['choices'] ?? array()) as $choice) {
                if ((string) $choice['key'] === (string) $value) {
                    return (string) $choice['label'];
                }
            }

            return '';
        case 'checkbox':
            return ($value === true) ? '✓' : '';
        case 'date':
            // As the site writes a date, as a workflow table's cell reads.
            return is_string($value) ? ws_wtable_screen_date_text($value, defined('DATE_FORMAT') ? (string) DATE_FORMAT : '', defined('TIME_FORMAT') ? (string) TIME_FORMAT : '') : '';
    }

    return is_scalar($value) ? (string) $value : '';
}

/**
 * The fields the Board's "Filter" offers, in the channel's order: those
 * whose values are few enough to choose from. Pure.
 *
 * @param array[] $fields the channel's fields (options decoded)
 * @return array[] id, name, type, choices (a status's: key, label, color)
 */
function ws_task_fields_filterable($fields)
{
    $out = array();

    foreach ((array) $fields as $field) {
        $type = (string) $field['type'];

        if (!in_array($type, array('status', 'checkbox', 'person'), true)) {
            continue;
        }

        $choices = array();

        foreach (($type === 'status') ? (array) ($field['options']['choices'] ?? array()) : array() as $choice) {
            $choices[] = array('key' => (string) $choice['key'], 'label' => (string) $choice['label'], 'color' => (string) ($choice['color'] ?? ''));
        }

        $out[] = array('id' => (int) $field['id'], 'name' => (string) $field['name'], 'type' => $type, 'choices' => $choices);
    }

    return $out;
}

/**
 * A field and a value asked of a list of tasks, as the filter
 * ws_tasks_field_sql() reads: a status by the key of one of its choices, a
 * checkbox by 1 or 0 (true or false), a person by their user id or -1 for
 * nobody. Pure.
 *
 * @param array[] $fields   the channel's fields
 * @param int     $field_id
 * @param mixed   $value
 * @return array error ('', field_unknown, field_type or field_value), type,
 *               keys (a status's choices), filter (null when refused:
 *               channel_id, id, type, value)
 */
function ws_task_field_filter_check($fields, $field_id, $value)
{
    $value = is_scalar($value) ? strtolower(trim(is_bool($value) ? ($value ? '1' : '0') : (string) $value)) : '';
    $field = null;

    foreach ((array) $fields as $row) {
        if ((int) $row['id'] === (int) $field_id) {
            $field = $row;
        }
    }

    if ($field === null) {
        return array('error' => 'field_unknown', 'type' => '', 'keys' => array(), 'filter' => null);
    }

    $type = (string) $field['type'];
    $offered = ws_task_fields_filterable(array($field));

    if (empty($offered)) {
        return array('error' => 'field_type', 'type' => $type, 'keys' => array(), 'filter' => null);
    }

    $keys = array_column($offered[0]['choices'], 'key');
    $ticks = array('1' => true, 'true' => true, '0' => false, 'false' => false);
    $kept = null;

    if ($type === 'status') {
        $kept = in_array($value, $keys, true) ? $value : null;
    } elseif ($type === 'checkbox') {
        $kept = $ticks[$value] ?? null;
    } elseif (($value === '-1') || (preg_match('/^[0-9]{1,10}$/', $value) && ((int) $value > 0))) {
        $kept = (int) $value;
    }

    if ($kept === null) {
        return array('error' => 'field_value', 'type' => $type, 'keys' => $keys, 'filter' => null);
    }

    return array('error' => '', 'type' => $type, 'keys' => $keys, 'filter' => array(
        'channel_id' => (int) $field['channel_id'],
        'id'         => (int) $field['id'],
        'type'       => $type,
        'value'      => $kept,
    ));
}

/**
 * The tasks a field filter keeps, as SQL on t. ws_tasks.fields is the
 * compact JSON ws_task_fields_write() writes: a key is a field's id, so
 * "<id>": stands once, outside every text (a quote inside a text is
 * escaped), and the value ends at the next comma or brace, as neither a
 * choice's key, true nor a user id holds one. The text is cut apart
 * instead of read with a JSON function, which the oldest servers the
 * installer accepts lack. Without the key the whole text stays, which
 * starts with a brace and is no value.
 *
 * "Not ticked" and "Nobody" keep the tasks that hold no value too, and
 * "Nobody" those of a person whose account is gone, "Former member" on the
 * card (ws_people()). Pure.
 *
 * @param array $filter ws_task_field_filter_check()'s filter
 * @return string
 */
function ws_tasks_field_sql($filter)
{
    $held = "SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(t.fields, '\"" . (int) $filter['id'] . "\":', -1), ',', 1), '}', 1)";
    $sql = "(t.channel_id = '" . (int) $filter['channel_id'] . "' AND ";

    if ($filter['type'] === 'status') {
        return $sql . $held . " = '\"" . e((string) $filter['value']) . "\"')";
    }

    if ($filter['type'] === 'checkbox') {
        return $sql . (!empty($filter['value']) ? $held . " = 'true')" : '(t.fields IS NULL OR ' . $held . " <> 'true'))");
    }

    if ((int) $filter['value'] > 0) {
        return $sql . $held . " = '" . (int) $filter['value'] . "')";
    }

    return $sql . '(t.fields IS NULL OR NOT EXISTS (SELECT 1 FROM user u WHERE u.user_id = CAST(' . $held . ' AS UNSIGNED))))';
}

/**
 * The count in the "Task fields" window's head, "4 of 50". Pure but for
 * lang().
 *
 * @param int $count the channel's fields
 * @return string
 */
function ws_task_fields_count_text($count)
{
    return sprintf(lang('%1$d of %2$d'), max(0, (int) $count), WS_TASK_FIELDS_MAX);
}

/**
 * The fields a task's card shows, in the channel's order: every one marked
 * "On the card". Pure.
 *
 * @param array[] $fields the channel's fields (options decoded)
 * @return array[]
 */
function ws_task_fields_for_card($fields)
{
    $out = array();

    foreach ((array) $fields as $field) {
        if (is_array($field) && ws_task_field_on_card($field)) {
            $out[] = $field;
        }
    }

    usort($out, function ($a, $b) {
        return array((int) ($a['position'] ?? 0), (int) ($a['id'] ?? 0)) <=> array((int) ($b['position'] ?? 0), (int) ($b['id'] ?? 0));
    });

    return $out;
}

/**
 * The parts a task's card shows of its fields, "Budget 12.000 TRY", "Stage
 * Review", one a field: a status with its tone, a person with the face; an
 * empty value is left out and a ticked checkbox is its name with a tick.
 * Pure.
 *
 * @param array[] $fields the channel's fields
 * @param array   $values field id => value (ws_task_field_values())
 * @param array   $people user id => person (ws_people())
 * @return array[] name, text, tone (a status choice's colour), status, tick,
 *                 type, user_id (0 but for a person), person (their face,
 *                 its letters and tone without a photo, and gone, whether
 *                 they left; null but for a person)
 */
function ws_task_field_card_parts($fields, $values, $people = array())
{
    $parts = array();
    $names = array_map(function ($person) { return (string) ($person['name'] ?? ''); }, (array) $people);

    foreach (ws_task_fields_for_card($fields) as $field) {
        $key = (string) (int) $field['id'];

        if (!array_key_exists($key, (array) $values)) {
            continue;
        }

        $value = $values[$key];

        if ((string) $field['type'] === 'checkbox') {
            if ($value === true) {
                $parts[] = array('name' => (string) $field['name'], 'text' => '', 'tone' => '', 'status' => false, 'tick' => true, 'type' => 'checkbox', 'user_id' => 0, 'person' => null);
            }

            continue;
        }

        $text = ws_task_field_value_text($field, $value, $names);

        if ($text === '') {
            continue;
        }

        $tone = '';

        if ((string) $field['type'] === 'status') {
            foreach ((array) (ws_task_field_column($field)['options']['choices'] ?? array()) as $choice) {
                if ((string) ($choice['key'] ?? '') === (string) $value) {
                    $tone = (string) ($choice['color'] ?? '');
                }
            }
        }

        $user_id = ((string) $field['type'] === 'person') ? (int) $value : 0;
        $person = ($user_id > 0) ? ($people[$user_id] ?? null) : null;

        $parts[] = array(
            'name'    => (string) $field['name'],
            'text'    => $text,
            'tone'    => $tone,
            'status'  => ((string) $field['type'] === 'status'),
            'tick'    => false,
            'type'    => (string) $field['type'],
            'user_id' => $user_id,
            'person'  => is_array($person) ? array(
                'id'          => $user_id,
                'name'        => $names[$user_id],
                'avatar'      => (string) ($person['avatar'] ?? ''),
                'avatar_kind' => (string) ($person['avatar_kind'] ?? ''),
                'initials'    => (string) ($person['initials'] ?? ''),
                'tone'        => (int) ($person['tone'] ?? 0),
                'gone'        => !empty($person['gone']),
            ) : null,
        );
    }

    return $parts;
}

/**
 * The badges of a task's fields on the task card message: the server's
 * drawing of cardLine() (assets/js/workspace_task_fields.js), one shape with
 * it. A badge is one image to a screen reader, named "name: value", and no
 * button; name and value are each written in their own direction. Pure.
 *
 * @param array[] $parts ws_task_field_card_parts()
 * @return string HTML, '' without a part
 */
function ws_task_field_badges_html($parts)
{
    $html = '';

    foreach ((array) $parts as $part) {
        $text = (string) $part['text'];
        $title = lang(array('string' => '{var:1}: {var:2}', 'vars' => array((string) $part['name'], !empty($part['tick']) ? lang('Ticked') : $text)));
        $name = '<span class="ws-tf-badge-name" dir="auto">' . h($part['name']) . '</span>';

        $html .= '<span class="ws-tf-badge" title="' . h($title) . '" role="img" aria-label="' . h($title) . '">';

        if (!empty($part['tick'])) {
            $html .= '<i class="bi bi-check2 ws-tf-badge-tick" aria-hidden="true"></i>' . $name . '</span>';

            continue;
        }

        $html .= $name;

        if (!empty($part['status'])) {
            $tone = (string) $part['tone'];
            $html .= '<span class="ws-tf-dot"' . (preg_match('/^#[0-9a-f]{6}$/iD', $tone) ? ' style="--ws-tf-tone: ' . $tone . '"' : '') . '></span>';
        } elseif (!empty($part['person'])) {
            $html .= pg_avatar_markup(array('name' => '') + $part['person']);
        }

        if ((string) $part['type'] === 'person') {
            // The first name; "Former member" is not a name to cut.
            if (!empty($part['person']) && empty($part['person']['gone'])) {
                $words = preg_split('/\s+/u', $text, 2, PREG_SPLIT_NO_EMPTY);
                $text = empty($words) ? $text : $words[0];
            }
        } elseif (((string) $part['type'] === 'text') && (mb_strlen($text, 'UTF-8') > 32)) {
            $text = mb_substr($text, 0, 32, 'UTF-8') . '…';
        }

        $html .= '<span class="ws-tf-badge-value' . ((mb_strlen($text, 'UTF-8') < 5) ? ' is-short' : '') . '" dir="auto">' . h($text) . '</span></span>';
    }

    return ($html === '') ? '' : '<div class="ws-tf-badges">' . $html . '</div>';
}

/**
 * A refusal code as a sentence.
 *
 * @param string $error
 * @param string $name  the field's name, for a refused value
 * @return string
 */
function ws_task_field_error_text($error, $name = '')
{
    switch ((string) $error) {
        case 'not_ready':
            return lang('Task fields arrive with the next update.');
        case 'not_allowed':
            return lang('You cannot change this channel\'s settings.');
        case 'not_found':
        case 'field_unknown':
            return lang('This channel has no such task field.');
        case 'limit_reached':
            return lang(array('string' => 'A channel has at most {var:1} task fields.', 'vars' => WS_TASK_FIELDS_MAX));
        case 'field_type':
            return lang('Tasks are filtered by a status, checkbox or person field only.');
        case 'type_fixed':
            return lang('A field\'s type cannot change once it is made.');
        case 'type_unknown':
            return lang('Choose the field\'s type: text, number, money, date, person, status or checkbox.');
        case 'name_taken':
            return lang('Another field of this channel has that name.');
        case 'at_edge':
            return lang('The field cannot move further that way.');
        case 'fields_invalid':
            return lang('Send the task fields as an object of values by field id.');
        case 'not_person':
            return lang(array('string' => 'The field "{var:1}" takes a member of the team.', 'vars' => $name));
        case 'decimals_over':
            return lang(array('string' => 'The number in the field "{var:1}" has more decimals than the field keeps: round it, or raise the field\'s Decimals.', 'vars' => $name));
        case 'too_long':
        case 'not_text':
        case 'not_number':
        case 'out_of_range':
        case 'not_minor_units':
        case 'not_date':
        case 'not_status':
        case 'not_checkbox':
            return lang(array('string' => 'The field "{var:1}" does not take this value.', 'vars' => $name));
    }

    return ws_wtable_screen_error_text($error);
}

/**
 * A channel's fields in their order, their options decoded; read once a
 * request.
 *
 * @param int  $channel_id
 * @param bool $forget read again
 * @return array[]
 */
function ws_task_fields($channel_id, $forget = false)
{
    $cache = &ws_task_fields_cache();
    $channel_id = (int) $channel_id;

    if ($forget) {
        unset($cache[$channel_id]);
    }

    if (($channel_id <= 0) || !ws_task_fields_ready()) {
        return array();
    }

    if (!isset($cache[$channel_id])) {
        ws_task_fields_read(array($channel_id));
    }

    return $cache[$channel_id];
}

/**
 * The request's kept fields, channel id => rows.
 *
 * @return array by reference
 */
function &ws_task_fields_cache()
{
    static $cache = array();

    return $cache;
}

/**
 * Reads the fields of several channels in one query and keeps them for the
 * request; the ones kept already are not read again.
 *
 * @param int[] $channel_ids
 */
function ws_task_fields_read($channel_ids)
{
    $cache = &ws_task_fields_cache();
    $wanted = array_diff(array_map('intval', (array) $channel_ids), array_keys($cache));

    if (empty($wanted) || !ws_task_fields_ready()) {
        return;
    }

    $cache += array_fill_keys($wanted, array());

    foreach ((array) db_items("SELECT * FROM ws_channel_task_fields WHERE channel_id IN (" . implode(',', $wanted) . ") ORDER BY position, id") as $row) {
        $options = json_decode((string) $row['options'], true);
        $row['options'] = is_array($options) ? $options : array();
        $cache[(int) $row['channel_id']][] = $row;
    }
}

/**
 * One field of a channel, or null.
 *
 * @param int $channel_id
 * @param int $field_id
 * @return array|null
 */
function ws_task_field($channel_id, $field_id)
{
    foreach (ws_task_fields($channel_id) as $field) {
        if ((int) $field['id'] === (int) $field_id) {
            return $field;
        }
    }

    return null;
}

/**
 * A field as the API and the screens read it.
 *
 * @param array $field
 * @return array
 */
function ws_task_field_present($field)
{
    $types = ws_task_field_types();

    return array(
        'id'         => (int) $field['id'],
        'channel_id' => (int) $field['channel_id'],
        'name'       => (string) $field['name'],
        'type'       => (string) $field['type'],
        'type_label' => (string) ($types[(string) $field['type']] ?? ''),
        'options'    => (object) ws_task_field_column($field)['options'],
        'on_card'    => ws_task_field_on_card($field),
        'position'   => (int) $field['position'],
    );
}

/**
 * A task's values that count now: those of its channel's fields.
 *
 * @param array $task ws_tasks row
 * @return array field id => value
 */
function ws_task_field_values($task)
{
    if (((string) ($task['fields'] ?? '') === '') || ((int) ($task['channel_id'] ?? 0) <= 0)) {
        return array();
    }

    return ws_task_field_values_kept(ws_task_fields((int) $task['channel_id']), (string) $task['fields']);
}

/**
 * Checks a change to a channel's fields, without writing: the person
 * may change the channel's settings and the change keeps the rules.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param string     $action add, change, move or delete
 * @param array|null $field  the field changed
 * @param array      $data   ws_task_field_rules() data; direction for a move
 * @return array ok, status, error, param, sets, order (a move's ids)
 */
function ws_task_field_write_check($viewer, $channel, $action, $field = null, $data = array())
{
    $fail = function ($status, $error, $param = '') {
        return array('ok' => false, 'status' => $status, 'error' => $error, 'param' => $param, 'sets' => array(), 'order' => array());
    };

    if (!ws_task_fields_ready()) {
        return $fail(503, 'not_ready');
    }

    if (!is_array($channel) || !ws_can_manage_channel($viewer, $channel)) {
        return $fail(403, 'not_allowed');
    }

    $fields = ws_task_fields($channel['id']);

    if ($action === 'move') {
        $order = ws_task_field_move_order($fields, (int) $field['id'], (string) ($data['direction'] ?? ''));

        return ($order === null) ? $fail(422, 'at_edge', 'direction') : array('ok' => true, 'status' => 200, 'error' => '', 'param' => '', 'sets' => array(), 'order' => $order);
    }

    if ($action === 'delete') {
        return array('ok' => true, 'status' => 200, 'error' => '', 'param' => '', 'sets' => array(), 'order' => array());
    }

    $rules = ws_task_field_rules($fields, $data, ($action === 'change') ? $field : null);

    if (!$rules['ok']) {
        return $fail(in_array($rules['error'], array('limit_reached', 'name_taken'), true) ? 409 : 422, $rules['error'], $rules['param']);
    }

    return array('ok' => true, 'status' => 200, 'error' => '', 'param' => '', 'sets' => $rules['sets'], 'order' => array());
}

/**
 * Adds, changes, moves or deletes a field of a channel, after
 * ws_task_field_write_check(). A deleted field's values stay in the tasks
 * until their next write of fields; reads leave them out.
 *
 * @return array ws_task_field_write_check()'s shape, with id
 */
function ws_task_field_write($viewer, $channel, $action, $field = null, $data = array())
{
    $check = ws_task_field_write_check($viewer, $channel, $action, $field, $data);

    if (!$check['ok']) {
        return $check + array('id' => 0);
    }

    $channel_id = (int) $channel['id'];
    $id = is_array($field) ? (int) $field['id'] : 0;
    $sets = $check['sets'];

    if ($action === 'add') {
        $position = (int) db_value("SELECT MAX(position) FROM ws_channel_task_fields WHERE channel_id = '" . $channel_id . "'") + 1;

        db_q("INSERT INTO ws_channel_task_fields (channel_id, name, type, options, position, created_at) VALUES (?, ?, ?, ?, ?, ?)",
            array($channel_id, $sets['name'], $sets['type'], json_encode((object) $sets['options'], JSON_UNESCAPED_UNICODE), $position, time()));
        $id = (int) mysqli_insert_id(db::$con);
    } elseif ($action === 'change') {
        db_q("UPDATE ws_channel_task_fields SET name = ?, options = ? WHERE id = ? AND channel_id = ?",
            array($sets['name'] ?? (string) $field['name'], json_encode((object) $sets['options'], JSON_UNESCAPED_UNICODE), $id, $channel_id));
    } elseif ($action === 'move') {
        foreach ($check['order'] as $position => $field_id) {
            db_q("UPDATE ws_channel_task_fields SET position = ? WHERE id = ? AND channel_id = ?", array($position + 1, (int) $field_id, $channel_id));
        }
    } elseif ($action === 'delete') {
        db_q("DELETE FROM ws_channel_task_fields WHERE id = ? AND channel_id = ?", array($id, $channel_id));
    }

    ws_task_fields($channel_id, true);

    // Off the card before and after: no card shows a difference.
    if (is_array($field)) {
        $now = ws_task_field($channel_id, $id);

        if (ws_task_field_on_card($field) || (is_array($now) && ws_task_field_on_card($now))) {
            ws_task_field_cards_touch($field);
        }
    }

    $done = array('add' => 'created', 'change' => 'updated', 'move' => 'moved', 'delete' => 'deleted');

    if (isset($done[$action])) {
        ws_board_changed_announce($channel_id, 'field', $done[$action], $id, $viewer['id']);
    }

    return $check + array('id' => $id);
}

/**
 * How many task card messages a change of a field stamps: the newest ones,
 * under the 50 changed messages a look (ws_sync) brings, so another change
 * of the same moment still fits.
 */
define('WS_TASK_FIELD_CARDS_TOUCHED', 40);

/**
 * After a field "On the card" changed: the card messages of the tasks that
 * hold a value of it are stamped, in the channel and its discussions, so
 * whoever has the conversation open gets them with their next look, as
 * ws_wtable_card_touch() does for a table's card. The tasks are left as they
 * are: none of them changed.
 *
 * @param array $field
 */
function ws_task_field_cards_touch($field)
{
    if (!ws_task_fields_ready() || !ws_interact_ready()) {
        return;
    }

    $channel_id = (int) $field['channel_id'];
    $places = array($channel_id);

    if (ws_threads_ready()) {
        $places = array_merge($places, array_map('intval', (array) db_values("SELECT channel_id FROM ws_threads WHERE parent_channel_id = '" . $channel_id . "'")));
    }

    $ids = array_map('intval', (array) db_values("SELECT m.id FROM ws_messages m
        INNER JOIN ws_tasks t ON t.id = m.task_id
        WHERE m.channel_id IN (" . implode(',', $places) . ") AND m.kind = 'task' AND t.channel_id = '" . $channel_id . "'
            AND t.fields LIKE '%\"" . (int) $field['id'] . "\"%' AND " . ws_task_live_sql('t') . "
        ORDER BY m.id DESC
        LIMIT " . WS_TASK_FIELD_CARDS_TOUCHED));

    if (!empty($ids)) {
        db("UPDATE ws_messages SET touched_at = '" . time() . "' WHERE id IN (" . implode(',', $ids) . ")");
    }
}

/**
 * How many tasks of the channel hold a value of a field.
 *
 * @param array $field
 * @return int
 */
function ws_task_field_value_count($field)
{
    if (!ws_task_fields_ready()) {
        return 0;
    }

    $count = 0;
    $key = (string) (int) $field['id'];

    foreach ((array) db_values("SELECT fields FROM ws_tasks WHERE channel_id = '" . (int) $field['channel_id'] . "' AND fields IS NOT NULL AND fields LIKE '%\"" . $key . "\"%'") as $stored) {
        $count += array_key_exists($key, ws_task_field_values_kept(array($field), (string) $stored)) ? 1 : 0;
    }

    return $count;
}

/**
 * The values the stored sets hold for a field, each once: the keys a status
 * field's tasks still hold, so a choice added later never takes one of them
 * (ws_wtable_screen_status_choices()). Pure.
 *
 * @param string[] $stored   ws_tasks.fields of the channel's tasks
 * @param int      $field_id
 * @return string[]
 */
function ws_task_field_held_keys($stored, $field_id)
{
    $key = (string) (int) $field_id;
    $held = array();

    foreach ((array) $stored as $json) {
        $values = json_decode((string) $json, true);
        $value = is_array($values) ? ($values[$key] ?? null) : null;

        if (is_string($value) && ($value !== '')) {
            $held[$value] = true;
        }
    }

    return array_map('strval', array_keys($held));
}

/**
 * The keys the tasks of a status field's channel hold for it, those of a
 * choice dropped since included.
 *
 * @param array $field
 * @return string[]
 */
function ws_task_field_held_values($field)
{
    if (!ws_task_fields_ready() || ((string) ($field['type'] ?? '') !== 'status')) {
        return array();
    }

    $key = (string) (int) $field['id'];

    return ws_task_field_held_keys((array) db_values("SELECT fields FROM ws_tasks WHERE channel_id = '" . (int) $field['channel_id'] . "' AND fields IS NOT NULL AND fields LIKE '%\"" . $key . "\"%'"), $key);
}

/**
 * Checks the values asked for a task against its channel's fields: called
 * by ws_task_update_check() when its data carries fields.
 *
 * @param array $task  the task as it stands after the change (its channel)
 * @param mixed $asked field id => value
 * @return array ok, error (a sentence), values
 */
function ws_task_fields_check($task, $asked)
{
    if (!ws_task_fields_ready()) {
        return array('ok' => false, 'error' => ws_task_field_error_text('not_ready'), 'values' => array());
    }

    $fields = ws_task_fields((int) $task['channel_id']);
    $rules = ws_task_field_values_rules($fields, (string) ($task['fields'] ?? ''), $asked);

    if (!$rules['ok']) {
        $field = ws_task_field((int) $task['channel_id'], $rules['field_id']);

        return array('ok' => false, 'error' => ws_task_field_error_text($rules['error'], is_array($field) ? (string) $field['name'] : ''), 'values' => array());
    }

    return array('ok' => true, 'error' => '', 'values' => $rules['values']);
}

/**
 * The values typed in New task's part "Fields", each as its control holds
 * it (field id => the workflow tables' column form text), checked as the
 * new task will store them: the first refused one answers with its field.
 * Pure but for the team read when no ids are given.
 *
 * @param array[]    $fields   the fields of the new task's channel
 * @param mixed      $sent     field id => form text
 * @param int[]|null $team_ids
 * @return array ok, error, field_id, values
 */
function ws_task_field_new_values($fields, $sent, $team_ids = null)
{
    if (!is_array($sent)) {
        return ws_task_field_values_rules($fields, '', $sent, $team_ids);
    }

    $by_id = array();

    foreach ((array) $fields as $field) {
        $by_id[(string) (int) $field['id']] = $field;
    }

    $asked = array();

    foreach ($sent as $key => $form) {
        $key = (string) $key;
        $asked[$key] = isset($by_id[$key])
            ? ws_wtable_screen_cell_from_form(ws_task_field_column($by_id[$key]), is_scalar($form) ? (string) $form : '')
            : $form;
    }

    return ws_task_field_values_rules($fields, '', $asked, $team_ids);
}

/**
 * New task's values checked against its channel's fields (sent as JSON,
 * field id => form text): ws_task_save checks them before the task is
 * made, the window when a value is typed. A refusal names its field as
 * the screen's key ('tf-<id>').
 *
 * @param int    $channel_id
 * @param string $json
 * @return array ok, error (a sentence), key, values
 */
function ws_task_field_new_check($channel_id, $json)
{
    $fields = ws_task_fields((int) $channel_id);
    $sent = json_decode((string) $json, true);
    $rules = ws_task_field_new_values($fields, is_array($sent) ? $sent : array());

    if (!$rules['ok']) {
        $field = ws_task_field((int) $channel_id, $rules['field_id']);

        return array('ok' => false, 'error' => ws_task_field_error_text($rules['error'], is_array($field) ? (string) $field['name'] : ''), 'key' => 'tf-' . (int) $rules['field_id'], 'values' => array());
    }

    return array('ok' => true, 'error' => '', 'key' => '', 'values' => $rules['values']);
}

/**
 * A task's values as they stand now with the ones a write names laid over
 * them; a named field missing from $values is cleared. A field the task's
 * channel no longer has takes nothing. Pure.
 *
 * @param array $fields the channel's fields
 * @param array $now    field id => value, as the task holds them now
 * @param array $values field id => value, as ws_task_fields_check() gave them
 * @param array $named  the field ids the write names
 * @return array field id => value
 */
function ws_task_field_values_over($fields, $now, $values, $named)
{
    foreach ((array) $named as $key) {
        $key = (string) $key;
        unset($now[$key]);

        if (array_key_exists($key, $values)) {
            $now[$key] = $values[$key];
        }
    }

    return ws_task_field_values_kept($fields, $now);
}

/**
 * The fields whose value differs between two sets, compared as they are
 * stored: a whole number is checked as 5.0 and read back from the JSON as 5,
 * and the same figure written again is no change. Pure.
 *
 * @param array $old  field id => value
 * @param array $next field id => value
 * @return int[]
 */
function ws_task_field_values_changed($old, $next)
{
    $changed = array();

    foreach (array_unique(array_merge(array_keys($old), array_keys($next))) as $key) {
        if (json_encode($old[$key] ?? null) !== json_encode($next[$key] ?? null)) {
            $changed[] = (int) $key;
        }
    }

    return $changed;
}

/**
 * Writes a task's values as ws_task_fields_check() gave them, and announces
 * workspace.task.fields_changed when a value changed.
 *
 * The values are one JSON text on the task, and the check read them a moment
 * ago: with $named only those fields are written, over what the task holds
 * now, and the row takes them only while its text is still the one read.
 * Another person's value for another field of the same moment stays.
 *
 * @param array      $before the task before the write
 * @param array      $values field id => value
 * @param array|null $named  the field ids the write names; null for the whole set
 * @return string[] the field ids whose value changed
 */
function ws_task_fields_write($before, $values, $named = null)
{
    $task_id = (int) $before['id'];

    for ($tries = 20; $tries > 0; $tries--) {
        $fields = ws_task_fields((int) $before['channel_id']);
        $held = (string) ($before['fields'] ?? '');
        $old = ws_task_field_values_kept($fields, $held);
        $next = ($named === null) ? $values : ws_task_field_values_over($fields, $old, $values, $named);
        $stored = empty($next) ? null : json_encode((object) $next, JSON_UNESCAPED_UNICODE);

        if ($stored === (($held === '') ? null : $held)) {
            break;
        }

        // Compared as bytes: the column's collation takes "a" for "A".
        $written = db_q("UPDATE ws_tasks SET fields = ?, updated_at = ? WHERE id = ?" . (($tries > 1) ? " AND CAST(COALESCE(fields, '') AS BINARY) = CAST(? AS BINARY)" : ''),
            array_merge(array($stored, time(), $task_id), ($tries > 1) ? array($held) : array()));

        if (!$written || (mysqli_affected_rows(db::$con) > 0)) {
            break;
        }

        $before = ws_task($task_id);

        if (!is_array($before)) {
            return array();
        }
    }

    $changed = ws_task_field_values_changed($old, $next);
    $now = empty($changed) ? null : ws_task($task_id);

    if (is_array($now) && function_exists('pg_announce')) {
        pg_announce('workspace.task.fields_changed', ws_task_event_payload($now, ws_task_assignee_ids($task_id)) + array(
            'fields'  => (object) $next,
            'changed' => $changed,
        ));
    }

    return $changed;
}

/**
 * A channel's fields as a channel template keeps them: name, type, options
 * and on_card, in their order.
 *
 * @param array[] $fields
 * @return array[]
 */
function ws_task_fields_template_rows($fields)
{
    $out = array();

    foreach ((array) $fields as $field) {
        $out[] = array('name' => (string) $field['name'], 'type' => (string) $field['type'], 'options' => ws_task_field_column($field)['options'], 'on_card' => ws_task_field_on_card($field));
    }

    return $out;
}

/**
 * The fields of a template's body, checked as fields are when made one by
 * one (ws_task_field_rules()); a field that breaks a rule is left out. Pure.
 *
 * @param mixed $rows
 * @return array[] name, type, options, on_card
 */
function ws_task_fields_template_clean($rows)
{
    $kept = array();

    foreach (is_array($rows) ? array_values($rows) : array() as $index => $row) {
        // A row that does not say on_card is a new field like any other.
        $rules = is_array($row) ? ws_task_field_rules($kept, array('name' => $row['name'] ?? '', 'type' => $row['type'] ?? '', 'options' => $row['options'] ?? array())
            + (array_key_exists('on_card', $row) ? array('on_card' => !empty($row['on_card'])) : array())) : array('ok' => false);

        if ($rules['ok']) {
            $kept[] = array('id' => $index + 1, 'name' => $rules['sets']['name'], 'type' => $rules['sets']['type'], 'options' => $rules['sets']['options']);
        }
    }

    return ws_task_fields_template_rows($kept);
}

/**
 * Writes a template's fields to a channel that defines none yet, when the
 * person may change its settings (or made the channel a moment ago). A
 * channel with fields of its own keeps them.
 *
 * @param array   $viewer
 * @param array   $channel
 * @param array[] $rows        ws_task_fields_template_clean()
 * @param bool    $new_channel
 * @return int how many were written
 */
function ws_task_fields_apply_template($viewer, $channel, $rows, $new_channel)
{
    if (empty($rows) || !ws_task_fields_ready() || !empty(ws_task_fields($channel['id'])) || (!$new_channel && !ws_can_manage_channel($viewer, $channel))) {
        return 0;
    }

    $now = time();

    foreach (array_values($rows) as $position => $row) {
        $options = (array) $row['options'] + (!empty($row['on_card']) ? array('card' => true) : array());

        db_q("INSERT INTO ws_channel_task_fields (channel_id, name, type, options, position, created_at) VALUES (?, ?, ?, ?, ?, ?)",
            array((int) $channel['id'], (string) $row['name'], (string) $row['type'], json_encode((object) $options, JSON_UNESCAPED_UNICODE), $position + 1, $now));
    }

    ws_task_fields($channel['id'], true);

    return count($rows);
}

// ── The screens: the task drawer's rows, the "Task fields" window, the
// card's line (assets/js/workspace_task_fields.js) ──

/**
 * The panel actions this file answers (includes/panel/workspace.php).
 *
 * @return string[]
 */
function ws_task_field_panel_actions()
{
    return array('ws_task_fields', 'ws_task_field_save', 'ws_task_field_move', 'ws_task_field_delete', 'ws_task_field_value', 'ws_task_field_new');
}

/**
 * A field as the window lists it: its present() shape, its status choices
 * as the column form's lines and its options as that form's fields. Pure
 * but for lang().
 *
 * @param array $field
 * @return array
 */
function ws_task_field_window_row($field)
{
    $row = ws_task_field_present($field);
    $options = ws_task_field_column($field)['options'];
    $lines = array();

    foreach ((array) ($options['choices'] ?? array()) as $choice) {
        $lines[] = (string) ($choice['label'] ?? '');
    }

    $row['choices_text'] = implode("\n", $lines);
    $row['options'] = (object) $options;

    return $row;
}

/**
 * The window "Task fields": the channel's fields in their order, the head's
 * count and whether another field fits. Pure but for lang().
 *
 * @param array[] $fields the channel's fields
 * @return array fields, count, count_text, can_add
 */
function ws_task_field_window($fields)
{
    $rows = array();

    foreach ((array) $fields as $field) {
        $rows[] = ws_task_field_window_row($field);
    }

    return array(
        'fields'     => $rows,
        'count'      => count($rows),
        'count_text' => ws_task_fields_count_text(count($rows)),
        'can_add'    => count($rows) < WS_TASK_FIELDS_MAX,
    );
}

/**
 * The task drawer's value rows, one a field in the channel's order: the
 * value as text ('' for none), as its field holds it (the workflow tables'
 * ws_wtable_screen_cell_to_form()) and a status's tone. Pure but for the
 * figures' words.
 *
 * @param array[] $fields the fields of the task's channel
 * @param array   $values ws_task_field_values()
 * @param array   $people user id => name
 * @return array[]
 */
function ws_task_field_rows($fields, $values, $people = array())
{
    $rows = array();

    foreach ((array) $fields as $field) {
        $key = (string) (int) $field['id'];
        $value = array_key_exists($key, (array) $values) ? $values[$key] : null;
        $column = ws_task_field_column($field);
        $text = ($value === null) ? '' : ws_task_field_value_text($field, $value, $people);
        $tone = '';

        if (((string) $field['type'] === 'status') && ($value !== null)) {
            foreach ((array) ($column['options']['choices'] ?? array()) as $choice) {
                if ((string) ($choice['key'] ?? '') === (string) $value) {
                    $tone = (string) ($choice['color'] ?? '');
                }
            }
        }

        $rows[] = array(
            'id'      => (int) $field['id'],
            'name'    => (string) $field['name'],
            'type'    => (string) $field['type'],
            'text'    => $text,
            'form'    => ($value === null) ? '' : ws_wtable_screen_cell_to_form($column, $value),
            'tone'    => $tone,
            'options' => (object) $column['options'],
        );
    }

    return $rows;
}

/**
 * The people a set of values names. Pure.
 *
 * @param array[] $fields
 * @param array[] $value_sets lists of ws_task_field_values()
 * @return int[] user id => user id
 */
function ws_task_field_people_ids($fields, $value_sets)
{
    $ids = array();

    foreach ((array) $fields as $field) {
        if ((string) $field['type'] !== 'person') {
            continue;
        }

        foreach ((array) $value_sets as $values) {
            $id = (int) ($values[(string) (int) $field['id']] ?? 0);

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
    }

    return $ids;
}

/**
 * The names of the people a set of values names, for their text.
 *
 * @param array[] $fields
 * @param array[] $value_sets lists of ws_task_field_values()
 * @return array user id => name
 */
function ws_task_field_people($fields, $value_sets)
{
    $ids = ws_task_field_people_ids($fields, $value_sets);
    $names = array();

    foreach (empty($ids) ? array() : (array) ws_people(array_values($ids)) as $id => $person) {
        $names[(int) $id] = (string) ($person['name'] ?? '');
    }

    return $names;
}

/**
 * The drawer's part of ws_task_detail(): its rows, and whether the reader
 * may open the window (the quiet "Fields" link).
 *
 * @param array $viewer
 * @param array $task ws_tasks row
 * @return array rows, manage
 */
function ws_task_field_drawer($viewer, $task)
{
    $channel_id = (int) ($task['channel_id'] ?? 0);
    $channel = (($channel_id > 0) && ws_task_fields_ready()) ? ws_channel($channel_id) : null;

    if (!is_array($channel)) {
        return array('rows' => array(), 'manage' => false);
    }

    $fields = ws_task_fields($channel_id);
    $values = ws_task_field_values($task);

    return array(
        'rows'   => ws_task_field_rows($fields, $values, ws_task_field_people($fields, array($values))),
        'manage' => ws_can_manage_channel($viewer, $channel),
    );
}

/**
 * The card parts of tasks of any channels, each from the fields its own
 * channel marks "On the card". A channel's fields and all the people named
 * are read once, however many tasks. Pure but for the two readers.
 *
 * @param array[]  $tasks     each with id, channel_id and fields: the stored
 *                            JSON (a ws_tasks row) or the values (a brief)
 * @param callable $fields_of function ($channel_id): array[] its fields
 * @param callable $people_of function ($user_ids): array user id => person
 * @return array task id => ws_task_field_card_parts(); a task with none is
 *               left out
 */
function ws_task_field_lines($tasks, $fields_of = 'ws_task_fields', $people_of = 'ws_people')
{
    $fields = array();
    $held = array();
    $ids = array();

    foreach ((array) $tasks as $task) {
        $channel_id = (int) ($task['channel_id'] ?? 0);
        $stored = $task['fields'] ?? '';

        if (($channel_id <= 0) || ($stored === '')) {
            continue;
        }

        if (!isset($fields[$channel_id])) {
            $fields[$channel_id] = ws_task_fields_for_card($fields_of($channel_id));
        }

        $values = empty($fields[$channel_id]) ? array() : ws_task_field_values_kept($fields[$channel_id], is_string($stored) ? $stored : (array) $stored);

        if (empty($values)) {
            continue;
        }

        $held[(int) $task['id']] = array($channel_id, $values);
        $ids += ws_task_field_people_ids($fields[$channel_id], array($values));
    }

    $people = empty($ids) ? array() : (array) $people_of(array_values($ids));
    $lines = array();

    foreach ($held as $task_id => $one) {
        $parts = ws_task_field_card_parts($fields[$one[0]], $one[1], $people);

        if (!empty($parts)) {
            $lines[$task_id] = $parts;
        }
    }

    return $lines;
}

/**
 * Task rows with their card parts handed in (_ws_field_line), read for all
 * of them at once, as ws_task_brief() takes them.
 *
 * @param array[] $rows ws_tasks rows
 * @return array[]
 */
function ws_tasks_with_field_lines($rows)
{
    $lines = ws_task_field_lines($rows);

    foreach ((array) $rows as $index => $row) {
        $rows[$index]['_ws_field_line'] = $lines[(int) $row['id']] ?? array();
    }

    return $rows;
}

/**
 * The window's request as ws_task_field_rules() data: the name, the type
 * of a new field, "On the card", and the options from the workflow tables'
 * column form (ws_wtable_screen_options_from_form()) when sent.
 *
 * @param array      $request name, type, on_card, options (1), decimals,
 *                            currency, time, choices
 * @param array|null $field   the field changed
 * @param string[]   $held    a status field's keys its tasks hold
 *                            (ws_task_field_held_values())
 * @return array
 */
function ws_task_field_request_data($request, $field = null, $held = array())
{
    $data = array();

    if (array_key_exists('name', $request)) {
        $data['name'] = (string) $request['name'];
    }

    if ($field === null) {
        $data['type'] = (string) ($request['type'] ?? '');
    }

    if (array_key_exists('on_card', $request)) {
        $data['on_card'] = ((string) $request['on_card'] === '1');
    }

    if (!empty($request['options'])) {
        $type = ($field === null) ? $data['type'] : (string) $field['type'];
        $data['options'] = ws_wtable_screen_options_from_form($type, $request, ($field === null) ? null : array('options' => ws_task_field_column($field)['options']), $held);
        unset($data['options']['key']);
    }

    return $data;
}

/**
 * Answers the window's and the drawer's actions.
 *
 * @param string $action
 * @param array  $request
 * @return array
 */
function ws_task_field_panel_action($action, $request)
{
    ws_action_current($action);

    if (!ws_enabled()) {
        return ws_action_error(lang('The workspace is not switched on.'));
    }

    $viewer = ws_viewer(validate_user());

    if (!$viewer['member']) {
        return ws_action_error(lang('Access denied.'));
    }

    session_write_close();
    $request = is_array($request) ? $request : array();

    if (!ws_task_fields_ready()) {
        return ws_action_error(ws_task_field_error_text('not_ready'));
    }

    // A value written on the task's own write path (ws_task_update()): one
    // field from its drawer row, as the field holds it, or a duplicate's
    // values as stored (JSON). Of those, each value the copy may hold goes
    // along on its own: a person who left the team since does not cost the
    // copy its other values.
    if ($action === 'ws_task_field_value') {
        $task = ws_task((int) ($request['task_id'] ?? 0));

        if (!$task || !ws_can_see_task($viewer, $task)) {
            return ws_action_error(lang('That task could not be found.'));
        }

        if (isset($request['values'])) {
            $sent = json_decode((string) $request['values'], true);
            $asked = array();

            foreach (is_array($sent) ? $sent : array() as $field_id => $value) {
                if (ws_task_fields_check($task, array((string) $field_id => $value))['ok']) {
                    $asked[(string) $field_id] = $value;
                }
            }

            if (empty($asked)) {
                return ws_action_ok(array('task_id' => (int) $task['id']));
            }
        } else {
            $field = ws_task_field((int) $task['channel_id'], (int) ($request['field_id'] ?? 0));

            if (!$field) {
                return ws_action_error(ws_task_field_error_text('field_unknown'));
            }

            $asked = array((string) (int) $field['id'] => ws_wtable_screen_cell_from_form(ws_task_field_column($field), $request['value'] ?? ''));
        }

        $result = ws_task_update($viewer, $task, array('fields' => $asked));

        return $result['ok'] ? ws_action_ok(array('task_id' => (int) $task['id'])) : ws_action_error($result['error'], 'fields');
    }

    $channel = ws_action_channel($viewer, $request);

    if (!is_array($channel)) {
        return ws_action_error($channel);
    }

    // New task's part "Fields": the channel's fields with the values held
    // for the task not made yet. A duplicate's stored values each go along
    // on their own, as ws_task_field_value writes them; a value typed in
    // the window is checked with the rest, a refusal answered under its
    // control (field 'tf-<id>').
    if ($action === 'ws_task_field_new') {
        $fields = ws_task_fields((int) $channel['id']);
        $values = array();

        if (isset($request['stored'])) {
            $sent = json_decode((string) $request['stored'], true);

            foreach (is_array($sent) ? $sent : array() as $field_id => $value) {
                $one = ws_task_field_values_rules($fields, '', array((string) $field_id => $value));

                if ($one['ok']) {
                    $values += $one['values'];
                }
            }
        } else {
            $check = ws_task_field_new_check((int) $channel['id'], (string) ($request['values'] ?? '{}'));

            if (!$check['ok']) {
                return ws_action_error($check['error'], $check['key']);
            }

            $values = $check['values'];
        }

        return ws_action_ok(array('field_drawer' => array(
            'rows'   => ws_task_field_rows($fields, $values, ws_task_field_people($fields, array($values))),
            'manage' => false,
        )));
    }

    $answer = function () use ($viewer, $channel) {
        return ws_action_ok(ws_task_field_window(ws_task_fields((int) $channel['id'], true)) + array('manage' => ws_can_manage_channel($viewer, $channel)));
    };

    if ($action === 'ws_task_fields') {
        return $answer();
    }

    $field = null;

    if ((int) ($request['field_id'] ?? 0) > 0) {
        $field = ws_task_field((int) $channel['id'], (int) $request['field_id']);

        if (!$field) {
            return ws_action_error(ws_task_field_error_text('not_found'));
        }
    }

    if ($action === 'ws_task_field_delete') {
        if (!$field) {
            return ws_action_error(ws_task_field_error_text('not_found'));
        }

        // The question names how many tasks hold a value; nothing is
        // deleted until it is answered.
        if (!empty($request['ask'])) {
            $check = ws_task_field_write_check($viewer, $channel, 'delete', $field);

            return $check['ok'] ? ws_action_ok(array('tasks' => ws_task_field_value_count($field))) : ws_action_error(ws_task_field_error_text($check['error']));
        }

        $result = ws_task_field_write($viewer, $channel, 'delete', $field);
    } elseif ($action === 'ws_task_field_move') {
        if (!$field) {
            return ws_action_error(ws_task_field_error_text('not_found'));
        }

        $result = ws_task_field_write($viewer, $channel, 'move', $field, array('direction' => (string) ($request['direction'] ?? '')));
    } else {
        // A status field's keys its tasks still hold are never given to a
        // new choice, or those tasks would read as it.
        $result = ws_task_field_write($viewer, $channel, $field ? 'change' : 'add', $field, $field ? ws_task_field_request_data($request, $field, ws_task_field_held_values($field)) : ws_task_field_request_data($request));
    }

    if (!$result['ok']) {
        return ws_action_error(ws_task_field_error_text($result['error']), (string) $result['param']);
    }

    return $answer();
}

/**
 * The words of the task page's part "Fields", the window and the card's badges
 * (assets/js/workspace_task_fields.js).
 *
 * @return array key => text
 */
function ws_task_field_js_strings()
{
    $types = array();

    foreach (ws_task_field_types() as $type => $label) {
        $types[] = array($type, $label);
    }

    return array(
        'tf_title'         => lang('Task fields'),
        'tf_on_card'       => lang('On the card'),
        'tf_menu'          => ws_js_template('More actions for {var:1}', 1),
        'tf_rename'        => lang('Rename'),
        'tf_choices'       => lang('Choices'),
        'tf_move_up'       => lang('Move up'),
        'tf_move_down'     => lang('Move down'),
        'tf_delete'        => lang('Delete the field'),
        'tf_delete_ask'    => ws_js_template('Delete “{var:1}”?', 1),
        'tf_delete_none'   => lang('No task holds a value.'),
        'tf_delete_some'   => ws_js_template('{var:1} tasks hold a value; the values go with it.', 1),
        'tf_delete_one'    => lang('1 task holds a value; the value goes with it.'),
        'tf_add'           => lang('Add a field'),
        'tf_add_ok'        => lang('Add'),
        'tf_type_once'     => lang('The type is chosen once.'),
        'tf_name'          => lang('Name'),
        'tf_type'          => lang('Type'),
        'tf_types'         => $types,
        'tf_decimals'      => lang('Decimals'),
        'tf_currency'      => lang('Currency'),
        'tf_currency_help' => lang('Three letters, such as TRY or EUR; empty for none.'),
        'tf_time'          => lang('With the time'),
        'tf_choices_help'  => lang('One choice a line.'),
        'tf_save'          => lang('Save'),
        'tf_empty'         => lang('No fields yet. A field is a value of your own on every task of this channel, such as a budget, a stage or a customer.'),
        'tf_part'          => lang('Fields'),
        'tf_edit'          => lang('Edit fields'),
        'tf_new'           => lang('New field'),
        'tf_new_line'      => lang('A value of your own on every task of this channel, such as a budget, a stage or a customer.'),
        'tf_nobody'        => lang('Nobody'),
        'tf_no_date'       => lang('No date'),
        'tf_full'          => ws_js_template('A channel has at most {var:1} task fields.', 1),
        'tf_max'           => WS_TASK_FIELDS_MAX,
        'tf_none_choice'   => lang('None'),
        'tf_clear'         => lang('Clear'),
        'tf_new_name'      => lang('New name'),
        'tf_named'         => ws_js_template('{var:1}: {var:2}', 2),
        'tf_ticked'        => lang('Ticked'),
        'tf_unticked'      => lang('Not ticked'),
        'tf_filter'        => lang('Field'),
        'tf_filter_every'  => lang('Every field'),
    );
}
