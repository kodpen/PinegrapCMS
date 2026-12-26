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
            return lang(array('string' => 'It belongs to {var:1}, but no new record proposed before it has that name.', 'vars' => 'new:' . $name));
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

/**
 * The fields of a change to be proposed as the check of a new record reads
 * them: a record named before it exists counts as one, so "one task" holds
 * for a note on a new task. Pure.
 *
 * @param array $fields
 * @return array
 */
function ws_change_new_counted($fields)
{
    foreach ((array) $fields as $index => $item) {
        if (!empty($item['new'])) {
            $fields[$index]['to'] = array_merge(array_values((array) $item['to']), array_values((array) $item['new']));
        }
    }

    return $fields;
}

/**
 * The proposals some references name, as they stand now.
 *
 * @param string[] $refs "change:12", "draft:5"
 * @return array reference => request_id, kind, status, record_id, requested_by,
 *               name (as proposed, '' for one without), step (its place
 *               in a chain, 0 outside one)
 */
function ws_change_new_rows($refs)
{
    $ids = array('change' => array(), 'draft' => array());
    $out = array();

    foreach ((array) $refs as $ref) {
        if (preg_match('/^(change|draft):([1-9][0-9]*)$/', (string) $ref, $match)) {
            $ids[$match[1]][(int) $match[2]] = (int) $match[2];
        }
    }

    if ($ids['change']) {
        $types = ws_change_types();
        $step = pg_schema_has('ws_ai_changes', 'chain_id') ? ', chain_position' : '';

        foreach ((array) db_items("SELECT id, request_id, record_type, action, status, record_id, requested_by, fields" . $step . " FROM ws_ai_changes WHERE id IN (" . implode(',', $ids['change']) . ") AND action = 'create'") as $row) {
            $names = array();

            foreach ((array) json_decode((string) $row['fields'], true) as $item) {
                $field = isset($types[$row['record_type']]) ? ws_change_field($types[$row['record_type']], (string) ($item['name'] ?? '')) : null;

                if ($field && in_array($field[3], $types[$row['record_type']]['names'] ?? array(), true)) {
                    $names[$field[3]] = $item['to'] ?? '';
                }
            }

            $out['change:' . (int) $row['id']] = array(
                'request_id'   => (int) $row['request_id'],
                'kind'         => (string) $row['record_type'],
                'status'       => (string) $row['status'],
                'record_id'    => (int) $row['record_id'],
                'requested_by' => (int) $row['requested_by'],
                // Where it will lie, which its reader is asked for.
                'fields'       => (string) $row['fields'],
                'name'         => ws_change_record_name((string) $row['record_type'], $names),
                // The step of a chain that makes it, 0 for a change of its own.
                'step'         => (int) ($row['chain_position'] ?? 0),
            );
        }
    }

    if ($ids['draft']) {
        foreach ((array) db_items("SELECT id, request_id, title, status, task_id FROM ws_ai_drafts WHERE id IN (" . implode(',', $ids['draft']) . ")") as $row) {
            $out['draft:' . (int) $row['id']] = array(
                'request_id'   => (int) $row['request_id'],
                'kind'         => 'task',
                'status'       => (string) $row['status'],
                'record_id'    => (int) $row['task_id'],
                'requested_by' => 0,
                'name'         => (string) $row['title'],
            );
        }
    }

    return $out;
}

/**
 * A stored change's fields with the new records they name laid in as far as
 * they are made.
 *
 * @param array $fields
 * @param int   $request_id the change's request
 * @param array $rows       ws_change_new_rows()
 * @return array ws_change_new_laid()
 */
function ws_change_new_lay($fields, $request_id, $rows)
{
    $found = array();

    foreach (ws_change_new_refs($fields) as $ref) {
        $row = $rows[$ref] ?? null;
        // Another request's record is not even named.
        $own = $row && ((int) $row['request_id'] === (int) $request_id);
        $found[$ref] = ws_change_new_state($own ? $row : null, $request_id) + array('name' => $own ? (string) $row['name'] : '');
    }

    return ws_change_new_laid($fields, $found);
}

/**
 * The new records a change names, laid into its fields as it is applied, or
 * why it cannot be applied now. The proposal itself is not touched: while a
 * record waits, so does the change that names it.
 *
 * @param array $change ws_ai_changes row
 * @return array ok, error, fields (JSON, as they are applied)
 */
function ws_change_new_resolve($change)
{
    $json = (string) ($change['fields'] ?? '');
    $fields = (strpos($json, '"new":[') !== false) ? json_decode($json, true) : null;
    $refs = ws_change_new_refs($fields);

    if (empty($refs)) {
        return array('ok' => true, 'error' => '', 'fields' => $json);
    }

    $laid = ws_change_new_lay($fields, (int) $change['request_id'], ws_change_new_rows($refs));

    foreach (array('gone', 'waits') as $state) {
        foreach ($laid[$state] as $ref => $name) {
            return array('ok' => false, 'error' => ws_change_new_sentence($state, $ref, $name), 'fields' => $json);
        }
    }

    return array('ok' => true, 'error' => '', 'fields' => json_encode($laid['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * A new record's name in a sentence or a card's row of another. Pure.
 *
 * @param string $name
 * @return string
 */
function ws_change_new_short($name)
{
    return (mb_strlen($name) > 80) ? rtrim(mb_substr($name, 0, 79)) . '…' : $name;
}

/**
 * Why a change that names a new record cannot be applied. Pure but for
 * lang().
 *
 * @param string $state waits | gone
 * @param string $ref   "change:12", "draft:5"
 * @param string $name  the new record's name, '' for one without
 * @return string
 */
function ws_change_new_sentence($state, $ref, $name)
{
    $name = ($name !== '') ? ws_change_new_short($name) : lang('New record');

    if ($state === 'gone') {
        return lang(array('string' => '“{var:1}”, which this belongs to, was not made, so this cannot be applied.', 'vars' => $name));
    }

    return (strpos((string) $ref, 'draft:') === 0)
        ? lang(array('string' => 'This belongs to the proposed task “{var:1}”. Open that task first, then apply this.', 'vars' => $name))
        : lang(array('string' => 'This belongs to the new record “{var:1}”. Apply that card first, then this one.', 'vars' => $name));
}

/**
 * Changes read for their cards, the new records they name laid in as far as
 * they are made, so a card shows such a record as any other.
 *
 * @param array[] $rows ws_ai_changes rows
 * @return array rows, named (ws_change_new_rows() of what is not made)
 */
function ws_change_new_cards($rows)
{
    $refs = array();
    $fields = array();

    foreach ((array) $rows as $index => $row) {
        if (strpos((string) ($row['fields'] ?? ''), '"new":[') === false) {
            continue;
        }

        $fields[$index] = json_decode((string) $row['fields'], true);
        $refs = array_merge($refs, ws_change_new_refs($fields[$index]));
    }

    if (empty($refs)) {
        return array('rows' => $rows, 'named' => array());
    }

    $named = ws_change_new_rows($refs);

    foreach ($fields as $index => $list) {
        $laid = ws_change_new_lay($list, (int) $rows[$index]['request_id'], $named);
        $rows[$index]['fields'] = json_encode($laid['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return array('rows' => $rows, 'named' => $named);
}

/**
 * The row of a card for the new records a field names that are not made: each
 * by its proposed name, or by its kind for a reader who may not see records
 * of that kind. One that a step of a chain makes is named by that step.
 *
 * @param array $viewer
 * @param array $field a field of ws_change_types()
 * @param array $item  name, from, to, new
 * @param array $named ws_change_new_rows()
 * @return array label, from, to, html
 */
function ws_change_new_card_row($viewer, $field, $item, $named)
{
    $types = ws_change_types();
    $shown = array();
    $steps = array();

    foreach ((array) $item['new'] as $ref) {
        $row = $named[(string) $ref] ?? null;
        $kind = $types[(string) ($row['kind'] ?? '')] ?? null;

        if ($kind && ((int) ($row['step'] ?? 0) > 0)) {
            $steps[] = ws_change_new_of_step($kind['label'], (int) $row['step']);
            continue;
        }

        // A proposed task's own card shows its title to every reader.
        $sees = $row && $kind && ((strpos((string) $ref, 'draft:') === 0) || ws_change_sees($viewer, (string) $row['kind'], $kind['right'], $row));
        $name = $sees ? ws_change_new_short((string) $row['name']) : '';
        $shown[] = ($name !== '') ? $name : ($kind ? $kind['label'] : lang('New record'));
    }

    return array(
        'name'  => (string) $item['name'],
        'label' => $field[2],
        'from'  => '',
        'to'    => implode(', ', array_merge($steps, $shown ? array(lang(array('string' => 'New: {var:1}', 'vars' => implode(', ', $shown)))) : array())),
        'html'  => '',
    );
}

/**
 * The record a step of a chain makes, as a later step names it: "Task of
 * step 1".
 *
 * @param string $kind the label of its kind
 * @param int    $step
 * @return string
 */
function ws_change_new_of_step($kind, $step)
{
    return lang(array('string' => '{var:1} of step {var:2}', 'vars' => array($kind, (int) $step)));
}

/**
 * Whether a change under the same answer names a proposal, decided or not: a
 * decision on that proposal then changes the other's card too.
 *
 * @param string $ref        "change:12", "draft:5"
 * @param int    $message_id the answer
 * @return bool
 */
function ws_change_new_named($ref, $message_id)
{
    return ((int) $message_id > 0) && ws_changes_ready()
        && ((int) db_value("SELECT id FROM ws_ai_changes WHERE message_id = '" . (int) $message_id . "' AND fields LIKE '%" . e(escape_like('"' . $ref . '"')) . "%' LIMIT 1") > 0);
}

/**
 * After the proposal of a new record was decided: the waiting changes of its
 * request that name it. When the record can no longer be made (set aside,
 * failed, undone) they are closed with the reason, since nothing could apply
 * them any more; once it is made, a refusal told while they waited for it
 * leaves their cards.
 *
 * @param string $ref        "change:12", "draft:5"
 * @param int    $message_id the answer both stand under, 0 on a task
 * @return int how many were closed
 */
function ws_change_new_decided($ref, $message_id)
{
    $base = ws_change_new_rows(array($ref))[$ref] ?? null;

    if (!$base || ($base['request_id'] <= 0)) {
        return 0;
    }

    $state = ws_change_new_state($base, $base['request_id'])['state'];
    $closed = 0;
    $told = array();

    if ($state === 'waits') {
        return 0;
    }

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE message_id = '" . (int) $message_id . "' AND request_id = '" . (int) $base['request_id'] . "'
        AND status = 'pending' AND fields LIKE '%" . e(escape_like('"' . $ref . '"')) . "%' ORDER BY id") as $change) {
        if (!in_array($ref, ws_change_new_refs(json_decode((string) $change['fields'], true)), true)) {
            continue;
        }

        // A step of a chain stays with it: the chain says what it waits for.
        if ((int) ($change['chain_id'] ?? 0) > 0) {
            continue;
        }

        if ($state === 'made') {
            $told[] = (int) $change['id'];
            continue;
        }

        db_q("UPDATE ws_ai_changes SET status = 'failed', error = ?, decided_at = ? WHERE id = ? AND status = 'pending'",
            array(mb_substr(ws_change_new_sentence('gone', $ref, (string) $base['name']), 0, 250), time(), (int) $change['id']));

        if (mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        $closed++;
        ws_change_told_job($change);

        // A new record that named it is not made either.
        if ((string) $change['action'] === 'create') {
            $closed += ws_change_new_decided('change:' . (int) $change['id'], $message_id);
        }
    }

    if (($closed > 0) && ((int) $message_id > 0)) {
        ws_message_touch($message_id);
    }

    if ($told && function_exists('ws_talk_work_file') && !empty(ws_talk_work_file($base['request_id'])['refused'])) {
        ws_talk_work_file_change($base['request_id'], function ($file) use ($told) {
            $file['refused'] = array_diff_key((array) ($file['refused'] ?? array()), array_flip($told));

            return $file;
        });
    }

    return $closed;
}

/**
 * After a proposed task was stored: its row under its name for the changes
 * that name it, and the card it corrects set aside.
 *
 * @param array $made     name => "draft:<id>"
 * @param array $request  the ws_ai_requests row
 * @param array $draft    the task as proposed: new, replaces, again
 * @param int   $draft_id ws_ai_drafts id, 0 when it was not written
 * @return array $made
 */
function ws_change_new_draft_made($made, $request, $draft, $draft_id)
{
    if ((string) ($draft['new'] ?? '') !== '') {
        $made[(string) $draft['new']] = 'draft:' . (int) $draft_id;
    }

    if (isset($draft['replaces']) && ((int) $draft_id > 0)) {
        ws_change_new_replace($request, $draft['replaces']);
    }

    if (!empty($draft['again']) && ((int) $draft_id > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
        ws_change_twin_draft_again((int) $request['id'], (int) $draft_id);
    }

    return $made;
}

/**
 * The card a later answer replaces, by the handle its talk told it: "c12" a
 * change, "t5" a proposed task. Pure.
 *
 * @param mixed $handle
 * @return array|null kind (change | draft), id
 */
function ws_change_new_replaces($handle)
{
    if (!is_scalar($handle) || !preg_match('/^([ct])([1-9][0-9]{0,9})$/', strtolower(trim((string) $handle)), $match)) {
        return null;
    }

    return array('kind' => ($match[1] === 'c') ? 'change' : 'draft', 'id' => (int) $match[2]);
}

/**
 * Sets aside the waiting card a new proposal corrects, once that proposal is
 * stored, so the person is not left with both. Only a card of an earlier
 * answer to the same person in their own talk: in a channel others read and
 * decide the cards.
 *
 * @param array $request the ws_ai_requests row whose answer corrects it
 * @param mixed $handle
 * @return bool
 */
function ws_change_new_replace($request, $handle)
{
    $card = ws_change_new_replaces($handle);
    $channel = ($card && ((int) ($request['channel_id'] ?? 0) > 0)) ? ws_channel((int) $request['channel_id']) : null;

    if (!is_array($channel) || !function_exists('ws_channel_is_assistant_talk') || !ws_channel_is_assistant_talk($channel)) {
        return false;
    }

    $table = ($card['kind'] === 'change') ? 'ws_ai_changes' : 'ws_ai_drafts';
    $row = db_item("SELECT c.* FROM " . $table . " c JOIN ws_ai_requests r ON r.id = c.request_id
        WHERE c.id = '" . $card['id'] . "' AND c.status = 'pending' AND c.channel_id = '" . (int) $channel['id'] . "'
            AND r.requested_by = '" . (int) $request['requested_by'] . "' AND r.id <> '" . (int) $request['id'] . "'");

    if (!is_array($row) || ((int) ($row['chain_id'] ?? 0) > 0)) {
        return false;
    }

    db_q("UPDATE " . $table . " SET status = 'dismissed', decided_at = ?" . (($card['kind'] === 'change') ? ", error = ?" : '') . " WHERE id = ? AND status = 'pending'",
        ($card['kind'] === 'change') ? array(time(), lang('Replaced'), $card['id']) : array(time(), $card['id']));

    if (mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    ws_message_touch((int) $row['message_id']);
    ws_change_new_decided($card['kind'] . ':' . $card['id'], (int) $row['message_id']);

    return true;
}
