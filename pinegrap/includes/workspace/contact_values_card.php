<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a stored card as an assistant is told it where others read
 * its answer: a contact field (contact_values.php) by the kind of change,
 * "email: changed", never by its value. Loaded where such a text is made.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');

/**
 * What a card does to a value: filled, changed or emptied. Pure.
 *
 * @param mixed $from
 * @param mixed $to
 * @return string
 */
function ws_contact_values_change($from, $to)
{
    $empty = function ($value) {
        return ($value === null) || ($value === '') || ($value === array());
    };

    return $empty($to) ? 'emptied' : ($empty($from) ? 'filled' : 'changed');
}

/**
 * A text with an ellipsis where a contact value stands in it. Pure.
 *
 * @param mixed $text
 * @param bool  $mail_only
 * @return string
 */
function ws_contact_values_masked($text, $mail_only = false)
{
    return ws_contact_values_replace(is_scalar($text) ? (string) $text : '', function () {
        return '…';
    }, $mail_only);
}

/**
 * The fields a stored card holds, its contact values told by the kind of
 * change; every other field as it is.
 *
 * @param string $type
 * @param array  $fields    ws_ai_changes.fields: {name, from, to} rows, field => value, or a bulk rule
 * @param int    $record_id
 * @return array
 */
function ws_contact_values_card($type, $fields, $record_id = 0)
{
    $made = function ($value) {
        return '(' . ws_contact_values_change('', $value) . ')';
    };

    // One rule for many records.
    if (isset($fields['operation'])) {
        $values = (array) ($fields['values'] ?? array());

        if (ws_contact_value_told($type, (string) ($fields['field'] ?? ''), array_merge(array($fields['value'] ?? ''), array_values($values)))) {
            $fields = array_replace($fields, isset($fields['value']) ? array('value' => $made($fields['value'])) : array(),
                isset($fields['values']) ? array('values' => array_map($made, $values)) : array());
        }

        return isset($fields['search']) ? array_replace($fields, array('search' => ws_contact_values_masked($fields['search']))) : $fields;
    }

    $values = array();

    foreach ($fields as $key => $row) {
        $values[(string) ($row['name'] ?? $key)] = (is_array($row) && isset($row['name'])) ? ($row['to'] ?? '') : $row;
    }

    foreach ($fields as $key => $row) {
        $is_row = is_array($row) && isset($row['name']);
        $name = (string) ($is_row ? $row['name'] : $key);
        $from = $is_row ? ($row['from'] ?? '') : '';
        $to = $values[$name];

        if (($type === 'form') && ($name === 'answers')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
            $changes = array();

            foreach (ws_contact_answers(ws_change_form_id_of(array('record_id' => $record_id), $values), array((array) $from, (array) $to)) as $answer) {
                $changes[$answer] = ws_contact_values_change($from[$answer] ?? '', $to[$answer] ?? '');
            }

            $from = array_diff_key((array) $from, $changes);
            $to = array_diff_key((array) $to, $changes);
            $fields[$key] = $is_row ? array_replace($row, array('from' => $from, 'to' => $to), $changes ? array('change' => $changes) : array())
                : ($to + array_map(function ($change) {
                    return '(' . $change . ')';
                }, $changes));
        } elseif (ws_contact_value_told($type, $name, array($from, $to))) {
            $fields[$key] = $is_row ? array('name' => $name, 'change' => ws_contact_values_change($from, $to)) : $made($to);
        }

        // Where the mail of a submission's reply goes.
        if ($is_row) {
            unset($fields[$key]['seen']);
        }
    }

    return $fields;
}

/**
 * A stored card's fields for a text an assistant is given: with their
 * amounts written, and without the contact values where others read on.
 *
 * @param array $change ws_ai_changes: record_type, record_id, fields
 * @param bool  $others
 * @return array
 */
function ws_contact_values_change_fields($change, $others)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
    $type = (string) $change['record_type'];
    $fields = json_decode((string) $change['fields'], true);
    $fields = is_array($fields) ? $fields : array();

    return ws_ai_money_card($type, $others ? ws_contact_values_card($type, $fields, (int) $change['record_id']) : $fields, null, (int) $change['record_id']);
}
