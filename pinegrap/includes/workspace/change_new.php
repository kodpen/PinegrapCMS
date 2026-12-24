<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the new records of one answer, each under a name of its own.
 *
 * An answer may propose several new records of a kind and changes that name
 * them before they exist: a task and a note on it, a group and the products
 * that go into it. Each new record carries a name within its answer (`new`,
 * such as "a"), and a later change of the same answer names it as "new:a" in
 * a field that takes the ids of records of that kind. ws_changes_input()
 * reads both, for Pinegrap AI, for Claude and for an application's proposal
 * alike.
 *
 * The name lives as long as the list it stands in: once the changes are
 * stored (ws_changes_store()) a field keeps the row of the proposal it means
 * (`new` beside the field's `to`: "change:<ws_ai_changes id>", or
 * "draft:<ws_ai_drafts id>" for a proposed task), of the same request. So a
 * name written in another conversation, or by another person, means nothing.
 * The record's own id is laid in when the change is applied
 * (ws_change_new_resolve()): while the new record waits the change is refused
 * and keeps waiting, and once that record can no longer be made the change is
 * closed with it (ws_change_new_decided()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Characters of a new record's name within its answer. */
define('WS_CHANGE_NEW_NAME_MAX', 40);

/**
 * A new record's name as it is kept: letters and digits of any script, "-"
 * and "_", lower case, without the "new:" a reference carries. Pure.
 *
 * @param mixed $name
 * @return string '' when it is no name
 */
function ws_change_new_name($name)
{
    if (!is_string($name) && !is_int($name)) {
        return '';
    }

    $name = mb_strtolower(trim((string) $name));

    if (strpos($name, 'new:') === 0) {
        $name = trim(substr($name, 4));
    }

    return (preg_match('/^[\p{L}\p{M}\p{N}_-]+$/u', $name) && (mb_strlen($name) <= WS_CHANGE_NEW_NAME_MAX)) ? $name : '';
}

/**
 * The name a value refers to: "new:a" is "a". Pure.
 *
 * @param mixed $value
 * @return string '' when the value is no reference
 */
function ws_change_new_ref($value)
{
    return (is_string($value) && (stripos(trim($value), 'new:') === 0)) ? ws_change_new_name($value) : '';
}

/**
 * The values of a field parted into the records that are there and the new
 * records it names. Only a field that takes ids names one. Pure.
 *
 * @param array $field a field of ws_change_types()
 * @param mixed $value as sent: one value, a list, or text such as "5, new:a"
 * @return array|null null when no new record is named; else names
 *                    (string[]), rest (the values left, a list)
 */
function ws_change_new_split($field, $value)
{
    if ((string) ($field[0] ?? '') !== 'ids') {
        return null;
    }

    if (is_string($value) && (stripos($value, 'new:') !== false)) {
        $value = preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
    }

    $names = array();
    $rest = array();

    foreach (is_array($value) ? $value : array($value) as $one) {
        $name = ws_change_new_ref($one);

        if ($name === '') {
            $rest[] = $one;
        } elseif (!in_array($name, $names, true)) {
            $names[] = $name;
        }
    }

    return empty($names) ? null : array('names' => $names, 'rest' => $rest);
}

/**
 * Whether the names a field gives stand on new records before it, of the
 * kind the field takes. Pure but for lang().
 *
 * @param array    $field a field of ws_change_types()
 * @param string[] $names
 * @param array    $known name => kind of the new records before this change
 * @return string '' or why not
 */
function ws_change_new_refusal($field, $names, $known)
{
    foreach ((array) $names as $name) {
        if (!isset($known[$name])) {
            return lang(array('string' => 'No new record before this change is named {var:1}: propose the new record first, then name it.', 'vars' => 'new:' . $name));
        }

        if ((string) $known[$name] !== (string) ($field[1] ?? '')) {
            return lang(array('string' => '{var:1} is a new record of another kind than this field takes.', 'vars' => 'new:' . $name));
        }
    }

    return '';
}

/**
 * The proposals a stored change names in its fields. Pure.
 *
 * @param array $fields the change's fields: name, from, to, new
 * @return string[] "change:12", "draft:5"
 */
function ws_change_new_refs($fields)
{
    $out = array();

    foreach (is_array($fields) ? $fields : array() as $item) {
        foreach ((array) ($item['new'] ?? array()) as $ref) {
            $out[(string) $ref] = (string) $ref;
        }
    }

    return array_values($out);
}

/**
 * The names in a list of fields replaced by the proposals they stand for, as
 * they are stored. A name with no proposal keeps a reference to none, which
 * is never made. Pure.
 *
 * @param array $fields
 * @param array $made name => "change:12" or "draft:5"
 * @return array
 */
function ws_change_new_bound($fields, $made)
{
    foreach ((array) $fields as $index => $item) {
        if (empty($item['new'])) {
            continue;
        }

        $fields[$index]['new'] = array_map(function ($name) use ($made) {
            return (string) ($made[(string) $name] ?? 'change:0');
        }, array_values((array) $item['new']));
    }

    return $fields;
}

/**
 * How a new record a change names stands: made (its id), waiting, or gone
 * for good. Pure.
 *
 * @param array|null $row        the proposal: status, record_id (a task a
 *                               proposed one was opened as), request_id
 * @param int        $request_id the request of the change that names it
 * @return array state (made | waits | gone), id
 */
function ws_change_new_state($row, $request_id)
{
    if (!is_array($row) || ((int) $request_id <= 0) || ((int) ($row['request_id'] ?? 0) !== (int) $request_id)) {
        return array('state' => 'gone', 'id' => 0);
    }

    $status = (string) ($row['status'] ?? '');
    $id = (int) ($row['record_id'] ?? 0);

    if (in_array($status, array('applied', 'accepted'), true) && ($id > 0)) {
        return array('state' => 'made', 'id' => $id);
    }

    // A proposed task accepted with none opened yet is being opened.
    return array('state' => in_array($status, array('pending', 'applying', 'accepted'), true) ? 'waits' : 'gone', 'id' => 0);
}

/**
 * A change's fields with the records that are made laid into them; what is
 * not made yet stays named. Pure.
 *
 * @param array $fields
 * @param array $found reference => state, id, name (ws_change_new_found())
 * @return array fields; waits, gone (the names of the records, '' for one
 *               without a name)
 */
function ws_change_new_laid($fields, $found)
{
    $out = array('fields' => (array) $fields, 'waits' => array(), 'gone' => array());

    foreach ($out['fields'] as $index => $item) {
        if (empty($item['new'])) {
            continue;
        }

        $left = array();
        $to = array_values((array) ($item['to'] ?? array()));

        foreach ((array) $item['new'] as $ref) {
            $one = $found[(string) $ref] ?? array('state' => 'gone', 'id' => 0, 'name' => '');

            if ($one['state'] === 'made') {
                $to[] = (int) $one['id'];
                continue;
            }

            $left[] = (string) $ref;
            $out[$one['state']][(string) $ref] = (string) $one['name'];
        }

        $out['fields'][$index]['to'] = array_values(array_unique(array_map('intval', $to)));

        if ($left) {
            $out['fields'][$index]['new'] = $left;
        } else {
            unset($out['fields'][$index]['new']);
        }
    }

    return $out;
}
