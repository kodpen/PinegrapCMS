<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - one job, one card: two proposals of one conversation that make
 * the same new record, or write the same fields of the same record.
 *
 * A change and a row of a bulk change are read into the same parts
 * (ws_change_twin_parts()), so a card of its own and a row of many are laid
 * against each other. Of two that wait, the newer takes the older one's place
 * as it is stored (ws_change_twins_stored()); once one is applied, the others
 * close with a line that says so (ws_change_twins_done()). Of a bulk card only
 * the row that is held elsewhere leaves it. A proposal the request asked for
 * once more (`again`) is no twin, nor is one of an application, whose every
 * item is a record of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The waiting proposals of a conversation that are laid against a new one. */
define('WS_CHANGE_TWINS_MAX', 200);

/* ---------------------------------------------------------------------------
   What a card does, part by part
   --------------------------------------------------------------------------- */

/**
 * The kinds whose new record is known by its own code, which no second record
 * may have: kind => the field. Two products of one name are two by their code.
 *
 * @return string[]
 */
function ws_change_twin_codes()
{
    return array('product' => 'name', 'product_new' => 'name', 'product_group' => 'name', 'variant_set' => 'name');
}

/**
 * A value as it is compared: spaces as one, a list of ids in one order. Pure.
 *
 * @param mixed $value
 * @return mixed
 */
function ws_change_twin_value($value)
{
    if (is_string($value)) {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }

    if (is_array($value)) {
        $value = array_map('ws_change_twin_value', $value);

        if (($value === array_values($value)) && ($value === array_filter($value, 'is_string'))) {
            $value = array_values(array_unique($value));
            sort($value);
        }
    }

    return $value;
}

/**
 * A name as it is compared. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_change_twin_fold($value)
{
    return is_scalar($value) ? mb_strtolower((string) ws_change_twin_value((string) $value)) : (string) json_encode($value);
}

/**
 * One part of a card. Pure.
 *
 * @param string $type
 * @param string $do     create, update, delete...
 * @param int    $id     the record, 0 for a new one
 * @param array  $values field => new value, null for one worked out as it is
 *                       written
 * @param array  $row    channel_id, requested_by of the proposal
 * @param string $op     a bulk change's way that is not a plain value
 * @return array
 */
function ws_change_twin_part($type, $do, $id, $values, $row, $op = '')
{
    // Nobody named: the person's own, as the task is opened.
    if (($type === 'task') && ($do === 'create') && !array_key_exists('assignees', $values) && empty($values['department_id'])) {
        $values['assignees'] = array((int) ($row['requested_by'] ?? 0));
    }

    $nobody = ($type === 'task') && isset($values['assignees']) && ($values['assignees'] === array());

    foreach ($values as $name => $value) {
        $values[$name] = ($value === null) ? null : ws_change_twin_value($value);
    }

    if ($do === 'create') {
        // The channel the card stands in is where the record goes anyway.
        if (($values['channel_id'] ?? null) === array((string) (int) ($row['channel_id'] ?? 0))) {
            unset($values['channel_id']);
        }

        if (($type === 'task') && (($values['priority'] ?? '') === 'normal')) {
            unset($values['priority']);
        }

        $values = array_filter($values, function ($value) {
            return !in_array($value, array(null, '', array(), false), true);
        }) + ($nobody ? array('assignees' => array()) : array());
    }

    ksort($values);

    return array('type' => (string) $type, 'do' => (string) $do, 'id' => (int) $id, 'values' => $values, 'op' => (string) $op);
}

/**
 * What a proposal does, part by part: a change of its own is one part under
 * the key '', a bulk change one for each row, by the row's key or the record's
 * id. A rule that names no record (every product, a word of the name) has no
 * parts while it waits: which records it reaches is read as it is applied.
 * Pure but for the catalogue.
 *
 * @param array $row  ws_ai_changes row, or a proposed task (ws_change_twin_draft())
 * @param bool  $done the parts that were written, of an applied card
 * @return array key => ws_change_twin_part(), with made (the record's id) of
 *               one that was written
 */
function ws_change_twin_parts($row, $done = false)
{
    $type = (string) ($row['record_type'] ?? '');
    $action = (string) ($row['action'] ?? 'update');
    $fields = json_decode((string) ($row['fields'] ?? ''), true);

    if (!is_array($fields) || (!isset(ws_change_types()[$type]))) {
        return array();
    }

    $of = function ($list) {
        $values = array();

        foreach ((array) $list as $item) {
            // A record named before it is made counts as one of the field's.
            $values[(string) ($item['name'] ?? '')] = empty($item['new']) ? ($item['to'] ?? null)
                : array_merge(array_values((array) ($item['to'] ?? array())), array_map('strval', array_values((array) $item['new'])));
        }

        return $values;
    };

    if ($action !== 'bulk') {
        $part = ws_change_twin_part($type, $action, (int) ($row['record_id'] ?? 0), $of($fields), $row);

        return array('' => $part + array('made' => $done ? (int) ($row['record_id'] ?? 0) : 0));
    }

    $state = (array) json_decode((string) ($row['snapshot'] ?? ''), true);
    $do = (string) ($fields['action'] ?? 'update');
    $made = (array) ($state['made'] ?? array());
    $out = array();

    // Tasks and plan items: each row its own fields (bulk_work.php).
    if (ws_bulk_work_is($fields)) {
        foreach ((array) ($fields['rows'] ?? array()) as $key => $one) {
            $went = (string) ($state['rows'][$key][0] ?? '');

            if ($went === ($done ? 'done' : '')) {
                $out[$key] = ws_change_twin_part($type, (string) ($one['action'] ?? $do), (int) ($one['id'] ?? 0), $of($one['fields'] ?? array()), $row)
                    + array('made' => $done ? (int) ($state['undo'][$key]['id'] ?? 0) : 0);
            }
        }

        return $out;
    }

    if ($do === 'create') {
        foreach ((array) ($fields['rows'] ?? array()) as $key => $values) {
            if (!$done || isset($made[$key])) {
                $out[$key] = ws_change_twin_part($type, $do, 0, ws_bulk_create_fields((array) $values), $row) + array('made' => (int) ($made[$key] ?? 0));
            }
        }

        return $out;
    }

    $operation = (string) ($fields['operation'] ?? '');
    $values = (array) ($fields['values'] ?? array());
    $ids = $done ? array_keys($made) : ($values ? array_keys($values) : (((string) ($fields['scope'] ?? '') === 'ids') ? (array) ($fields['ids'] ?? array()) : array()));

    foreach (array_map('intval', $ids) as $id) {
        $new = array();

        foreach (($do === 'delete') ? array() : array_filter((array) (!empty($fields['fields']) ? $fields['fields'] : array($fields['field'] ?? ''))) as $name) {
            $new[$name] = in_array($operation, array('values', 'pictures', 'picture_texts'), true) ? ($values[$id] ?? null) : (($operation === 'set') ? ($fields['value'] ?? null) : null);
        }

        // Pictures put after the ones there are: each card adds its own.
        $adds = ($operation === 'pictures') && ((string) ($fields['value'] ?? '') !== 'replace');
        $out[$id] = ws_change_twin_part($type, $do, $id, $new, $row, $adds ? 'adds' : '') + array('made' => $done ? $id : 0);
    }

    return $out;
}

/**
 * A proposed task (ws_ai_drafts) in the shape of the change that would make
 * it. Pure.
 *
 * @param array $draft
 * @return array
 */
function ws_change_twin_draft($draft)
{
    $fields = array(
        array('name' => 'title', 'to' => (string) $draft['title']),
        array('name' => 'description', 'to' => (string) $draft['description']),
        array('name' => 'priority', 'to' => (string) $draft['priority']),
    );
    $people = array_values(array_filter(array_map('intval', explode(',', (string) $draft['assignees']))));
    $due = (string) ($draft['due_date'] ?? '');

    if ($people) {
        $fields[] = array('name' => 'assignees', 'to' => $people);
    }

    if (($due !== '') && ($due !== '0000-00-00')) {
        $fields[] = array('name' => 'due_date', 'to' => $due);
    }

    return array('draft' => true, 'record_type' => 'task', 'action' => 'create', 'record_id' => (int) $draft['task_id'],
        'fields' => (string) json_encode($fields, JSON_UNESCAPED_UNICODE), 'snapshot' => null) + $draft;
}

/* ---------------------------------------------------------------------------
   Laid against each other
   --------------------------------------------------------------------------- */

/**
 * Whether two parts make the same new record: by its code where it has one,
 * else by its name, the records, people and days it names, and no other
 * short value the two give differently. A long text is no sign: it is worded
 * anew each time. A kind without a name is the same when all of it is. Pure.
 *
 * @param array $a    ws_change_twin_part()
 * @param array $b
 * @param array $kind the kind of ws_change_types()
 * @return bool
 */
function ws_change_twin_same_new($a, $b, $kind)
{
    $code = ws_change_twin_codes()[$a['type']] ?? '';

    if ($code !== '') {
        return isset($a['values'][$code], $b['values'][$code]) && (ws_change_twin_fold($a['values'][$code]) === ws_change_twin_fold($b['values'][$code]));
    }

    $names = array(array(), array());

    foreach (array($a, $b) as $at => $part) {
        foreach ($part['values'] as $name => $value) {
            $field = ws_change_field($kind, (string) $name);

            if ($field && in_array($field[3], (array) ($kind['names'] ?? array()), true)) {
                $names[$at][$name] = ws_change_twin_fold($value);
            }
        }
    }

    if (!$names[0] || !$names[1]) {
        return $a['values'] === $b['values'];
    }

    if ($names[0] !== $names[1]) {
        return false;
    }

    foreach (array_diff_key($a['values'] + $b['values'], $names[0]) as $name => $value) {
        $shape = (string) (ws_change_field($kind, (string) $name)[0] ?? '');
        $both = isset($a['values'][$name], $b['values'][$name]);

        if (($shape === 'long') || (!$both && !in_array($shape, array('ids', 'date', 'datetime'), true))) {
            continue;
        }

        if (!$both || ($a['values'][$name] !== $b['values'][$name])) {
            return false;
        }
    }

    return true;
}

/**
 * Whether a waiting part does nothing another part does not do: the same new
 * record, or the same fields of the same record. Pure but for the catalogue.
 *
 * @param array $older  the part that would close
 * @param array $newer
 * @param bool  $equal  the values too, as they are once $newer is written;
 *                      false for a newer proposal, which may correct them
 * @return bool
 */
function ws_change_twin_same($older, $newer, $equal)
{
    if (($older['type'] !== $newer['type']) || ($older['do'] !== $newer['do'])) {
        return false;
    }

    $kind = ws_change_types()[$older['type']] ?? array();

    if ($older['do'] === 'create') {
        return ws_change_twin_same_new($older, $newer, $kind);
    }

    if (($older['id'] <= 0) || ($older['id'] !== $newer['id'])) {
        return false;
    }

    // A newer proposal of an order's step for the same address corrects the
    // rest of it: the parcels, the day.
    if (($older['type'] === 'order') && ($older['do'] !== 'update') && !$equal) {
        return ($older['values']['address_id'] ?? null) === ($newer['values']['address_id'] ?? null);
    }

    // A newer payment reminder to an account takes the older one's place: its
    // count of invoices is only what was overdue that day.
    if ($older['do'] !== 'update') {
        return (($older['do'] === 'remind') && !$equal) || ($older['values'] === $newer['values']);
    }

    if (!$older['values'] || ($older['op'] !== $newer['op'])) {
        return false;
    }

    foreach ($older['values'] as $name => $value) {
        if (!array_key_exists($name, $newer['values'])) {
            return false;
        }

        // A field that adds (a comment, a step) holds no state to correct.
        $adds = ($older['op'] === 'adds') || ((string) (ws_change_field($kind, (string) $name)[3] ?? '') === '');

        if (($equal || $adds) && (($value === null) || ($value !== $newer['values'][$name]))) {
            return false;
        }
    }

    return true;
}

/**
 * The parts of a waiting card that other parts do as well. Pure but for the
 * catalogue.
 *
 * @param array $parts  ws_change_twin_parts() of the waiting card
 * @param array $others a list of parts
 * @param bool  $equal  as ws_change_twin_same()
 * @return array key => the made id of the part that does it
 */
function ws_change_twin_hits($parts, $others, $equal)
{
    $out = array();

    foreach ($parts as $key => $part) {
        foreach ($others as $other) {
            if (ws_change_twin_same($part, $other, $equal)) {
                $out[$key] = (int) ($other['made'] ?? 0);
                break;
            }
        }
    }

    return $out;
}

/**
 * The keys of an answer's bulk changes of which every row stands on another
 * card of the answer. Pure but for the catalogue.
 *
 * @param array $rows key => proposal (ws_change_twin_parts())
 * @return array keys
 */
function ws_change_twins_whole($rows)
{
    $single = array();
    $out = array();

    foreach ($rows as $row) {
        if (((string) $row['action'] !== 'bulk') && empty($row['again'])) {
            $single = array_merge($single, array_values(ws_change_twin_parts($row)));
        }
    }

    foreach ($single ? $rows : array() as $key => $row) {
        $parts = ((string) $row['action'] === 'bulk') ? ws_change_twin_parts($row) : array();

        if ($parts && (count(ws_change_twin_hits($parts, $single, false)) === count($parts))) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * A checked proposal (ws_changes_input()) in the shape of its stored row. Pure.
 *
 * @param array $row
 * @param array $request requested_by, channel_id
 * @return array
 */
function ws_change_twin_row($row, $request)
{
    return array(
        'record_type'  => (string) $row['type'],
        'action'       => (string) $row['action'],
        'record_id'    => (int) $row['record_id'],
        'fields'       => (string) json_encode($row['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'snapshot'     => (string) json_encode((array) ($row['snapshot'] ?? array()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
        'requested_by' => (int) ($request['requested_by'] ?? 0),
        'channel_id'   => (int) ($request['channel_id'] ?? 0),
        'again'        => !empty($row['again']),
    );
}

/* ---------------------------------------------------------------------------
   The cards of a conversation
   --------------------------------------------------------------------------- */

/**
 * The proposals that wait in the conversation a proposal stands in: the
 * channel or talk since its last New conversation, or the task. A job's, a
 * chain's and a card the person made themselves are decided on their own
 * terms and are left out.
 *
 * @param array    $place channel_id, task_id
 * @param string[] $types record kinds
 * @return array[] rows, newest first: ws_ai_changes, or a proposed task with
 *                 draft; each with agent, app (an application's), again
 */
function ws_change_twins_open($place, $types)
{
    $channel_id = (int) ($place['channel_id'] ?? 0);
    $task_id = ($channel_id > 0) ? 0 : (int) ($place['task_id'] ?? 0);
    $types = array_values(array_unique(array_filter(array_map('strval', (array) $types))));

    if ((($channel_id <= 0) && ($task_id <= 0)) || !$types || !ws_changes_ready()) {
        return array();
    }

    $since = ($channel_id > 0) ? (int) ws_channel_floor($channel_id) : 0;
    $where = ($channel_id > 0) ? "c.channel_id = '" . $channel_id . "' AND c.message_id > '" . $since . "'" : "c.channel_id = 0 AND c.task_id = '" . $task_id . "'";
    $where .= pg_schema_has('ws_ai_changes', 'assist_job_id') ? ' AND c.assist_job_id = 0' : '';
    $where .= pg_schema_has('ws_ai_changes', 'chain_id') ? ' AND c.chain_id = 0' : '';

    $rows = (array) db_items("SELECT c.*, r.agent FROM ws_ai_changes c JOIN ws_ai_requests r ON r.id = c.request_id
        WHERE " . $where . " AND c.status = 'pending' AND c.record_type IN ('" . implode("', '", array_map('e', $types)) . "')
        ORDER BY c.id DESC LIMIT " . WS_CHANGE_TWINS_MAX);

    if (($channel_id > 0) && in_array('task', $types, true)) {
        foreach ((array) db_items("SELECT d.*, r.agent, r.requested_by FROM ws_ai_drafts d JOIN ws_ai_requests r ON r.id = d.request_id
            WHERE d.channel_id = '" . $channel_id . "' AND d.message_id > '" . $since . "' AND d.status = 'pending'
            ORDER BY d.id DESC LIMIT " . WS_CHANGE_TWINS_MAX) as $draft) {
            $rows[] = ws_change_twin_draft($draft);
        }
    }

    return array_map('ws_change_twin_marked', $rows);
}

/**
 * A stored proposal with who made it and whether it was asked for once more.
 *
 * @param array $row with agent
 * @return array
 */
function ws_change_twin_marked($row)
{
    $row['app'] = (bool) preg_match('/^(app|oauth):/', (string) ($row['agent'] ?? ''));
    $row['again'] = empty($row['draft'])
        ? !empty(((array) json_decode((string) ($row['snapshot'] ?? ''), true))['again'])
        : in_array((int) $row['id'], array_map('intval', (array) (ws_talk_work_file((int) $row['request_id'])['again'] ?? array())), true);

    return $row;
}

/**
 * Keeps that a proposed task was asked for once more: its table has no place
 * for it, so it stands in its request's work file.
 *
 * @param int $request_id
 * @param int $draft_id
 */
function ws_change_twin_draft_again($request_id, $draft_id)
{
    ws_talk_work_file_change((int) $request_id, function ($file) use ($draft_id) {
        $file['again'] = array_values(array_unique(array_merge((array) ($file['again'] ?? array()), array((int) $draft_id))));

        return $file;
    });
}

/**
 * How a proposal is named in the fields of another (change_new.php). Pure.
 *
 * @param array $row
 * @return string "change:12", "draft:5"
 */
function ws_change_twin_ref($row)
{
    return (empty($row['draft']) ? 'change:' : 'draft:') . (int) $row['id'];
}

/**
 * The waiting changes that name a proposal's new record.
 *
 * @param array $row
 * @return array[] id, fields
 */
function ws_change_twin_named_by($row)
{
    if ((string) $row['action'] !== 'create') {
        return array();
    }

    return (array) db_items("SELECT id, message_id, fields FROM ws_ai_changes WHERE request_id = '" . (int) $row['request_id'] . "' AND status = 'pending'
        AND fields LIKE '%" . e(escape_like('"' . ws_change_twin_ref($row) . '"')) . "%'");
}

/**
 * The messages whose cards a twin's end changed in this run, for the screen
 * that is told of them with its own decision.
 *
 * @param int|null $message_id one more; null reads them, and forgets them
 * @return int[]
 */
function ws_change_twins_touched($message_id = null)
{
    static $touched = array();

    if ($message_id !== null) {
        $touched[(int) $message_id] = (int) $message_id;

        return array_values($touched);
    }

    $out = array_values(array_filter($touched));
    $touched = array();

    return $out;
}

/**
 * Closes a waiting card, or takes the rows out of it another card holds.
 *
 * @param array $row   the waiting proposal
 * @param array $parts ws_change_twin_parts() of it
 * @param array $hits  ws_change_twin_hits(), not empty
 * @param bool  $done  the other card was applied; false when it waits
 * @return bool whether the card changed
 */
function ws_change_twin_close($row, $parts, $hits, $done)
{
    $whole = (count($hits) === count($parts));

    if (!empty($row['draft'])) {
        // The task the other card opened, by which its line says so.
        db_q("UPDATE ws_ai_drafts SET status = 'dismissed', task_id = ?, decided_at = ? WHERE id = ? AND status = 'pending'",
            array($done ? (int) reset($hits) : 0, time(), (int) $row['id']));
    } elseif ($whole && ws_bulk_work_row_is($row) && !empty(((array) json_decode((string) $row['snapshot'], true))['rows'])) {
        // Some of its rows were applied: the card says what was done.
        $viewer = ws_change_viewer_for_id((int) $row['requested_by']);

        if (!$viewer || !ws_bulk_work_close($viewer, $row)) {
            return false;
        }

        ws_change_twins_touched((int) $row['message_id']);

        return true;
    } elseif ($whole) {
        db_q("UPDATE ws_ai_changes SET status = 'dismissed', error = ?, decided_at = ? WHERE id = ? AND status = 'pending'",
            array($done ? lang('Done by another card') : lang('Replaced'), time(), (int) $row['id']));
    } else {
        $left = ws_change_twin_without($row, array_keys($hits), $done);

        if ($left === null) {
            return false;
        }

        // As it was read: a row applied or taken out in between stands.
        db_q("UPDATE ws_ai_changes SET fields = ?, snapshot = ? WHERE id = ? AND status = 'pending' AND fields = ? AND snapshot = ?",
            array($left['fields'], $left['snapshot'], (int) $row['id'], (string) $row['fields'], (string) $row['snapshot']));
    }

    if (mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    if ($done && $whole) {
        ws_change_twin_relay($row, (int) reset($hits));
    }

    if ((int) ($row['message_id'] ?? 0) > 0) {
        ws_message_touch((int) $row['message_id']);
        ws_change_twins_touched((int) $row['message_id']);
    }

    return true;
}

/**
 * A bulk card without the rows another card holds, with how many left it.
 * Null for a card whose rows are not known one by one.
 *
 * @param array $row  ws_ai_changes row
 * @param array $keys of ws_change_twin_parts(), not all of them
 * @param bool  $done
 * @return array|null fields, snapshot (JSON)
 */
function ws_change_twin_without($row, $keys, $done)
{
    $spec = (array) json_decode((string) $row['fields'], true);
    $state = (array) json_decode((string) $row['snapshot'], true);

    if (((string) ($row['action'] ?? '') !== 'bulk') || ((string) ($spec['type'] ?? '') === 'mail_state')) {
        return null;
    }

    foreach (ws_bulk_work_is($spec) || ws_bulk_pictures_is($spec) ? $keys : array() as $key) {
        $left = ws_bulk_work_is($spec) ? ws_bulk_work_without($spec, $state, (int) $key) : ws_bulk_pictures_without($spec, $state, (int) $key);

        if ($left === null) {
            return null;
        }

        $spec = $left['spec'];
        $state = $left['state'];
    }

    if (ws_bulk_work_is($spec) || ws_bulk_pictures_is($spec)) {
        // Its rows are out already.
    } elseif ((string) ($spec['action'] ?? '') === 'create') {
        $spec['rows'] = array_values(array_diff_key((array) $spec['rows'], array_flip($keys)));
        $state['sample'] = ws_bulk_sample(array(), $spec, array());
        $state['matched'] = count($spec['rows']);
    } else {
        $spec['ids'] = array_values(array_diff(array_map('intval', (array) ($spec['ids'] ?? array())), array_map('intval', $keys)));
        $spec['values'] = array_diff_key((array) ($spec['values'] ?? array()), array_flip($keys));
        $state['sample'] = array_values(array_filter((array) ($state['sample'] ?? array()), function ($shown) use ($keys) {
            return !in_array((int) ($shown['id'] ?? 0), array_map('intval', $keys), true);
        }));
        $state['matched'] = max(0, (int) ($state['matched'] ?? 0) - count($keys));

        // Those of the rest that write over a filled field.
        if (isset($spec['over'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');
            $spec['over'] = count(ws_bulk_over_ids((array) ws_change_viewer_for_id((int) ($row['requested_by'] ?? 0)), $spec, ws_bulk_match($spec)['ids']));
        }
    }

    $what = $done ? 'done' : 'held';
    $state['twins'] = array($what => (int) ($state['twins'][$what] ?? 0) + count($keys)) + (array) ($state['twins'] ?? array());

    return array(
        'fields'   => (string) json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'snapshot' => (string) json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
}

/**
 * What a bulk card says of the rows that left it. Counts alone, since the
 * line is read by whoever sees the card. Pure but for lang().
 *
 * @param array $state the card's snapshot
 * @return string '' when none did
 */
function ws_change_twins_line($state)
{
    $done = (int) ($state['twins']['done'] ?? 0);
    $held = (int) ($state['twins']['held'] ?? 0);
    $lines = array();

    if ($done > 0) {
        $lines[] = ($done === 1) ? lang('One row was done by another card, so it is no longer here.')
            : lang(array('string' => '{var:1} rows were done by another card, so they are no longer here.', 'vars' => $done));
    }

    if ($held > 0) {
        $lines[] = ($held === 1) ? lang('One row stands on another card, so it is no longer here.')
            : lang(array('string' => '{var:1} rows stand on another card, so they are no longer here.', 'vars' => $held));
    }

    return implode(' ', $lines);
}

/**
 * The record another card made, laid into the waiting changes that named a
 * closed proposal's: they go on with it instead of closing.
 *
 * @param array $row       the closed proposal
 * @param int   $record_id
 */
function ws_change_twin_relay($row, $record_id)
{
    foreach (((int) $record_id > 0) ? ws_change_twin_named_by($row) : array() as $change) {
        $ref = ws_change_twin_ref($row);
        $laid = ws_change_new_laid((array) json_decode((string) $change['fields'], true), array($ref => array('state' => 'made', 'id' => (int) $record_id, 'name' => ''))
            + array_fill_keys(ws_change_new_refs((array) json_decode((string) $change['fields'], true)), array('state' => 'waits', 'id' => 0, 'name' => '')));

        db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ? AND status = 'pending'",
            array((string) json_encode($laid['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $change['id']));

        if ((int) $change['message_id'] > 0) {
            ws_message_touch((int) $change['message_id']);
            ws_change_twins_touched((int) $change['message_id']);
        }
    }
}

/* ---------------------------------------------------------------------------
   When a proposal is stored, and when one is applied
   --------------------------------------------------------------------------- */

/**
 * After an answer's proposals are stored: a row of its bulk change that also
 * stands on a card of its own in the answer leaves the bulk card, and what
 * the same person was proposed before and still waits gives its place to the
 * new one. A waiting card whose new record other waiting changes name stays:
 * they would close with it.
 *
 * @param array $request the ws_ai_requests row
 */
function ws_change_twins_stored($request)
{
    $request_id = (int) ($request['id'] ?? 0);
    $place = array('channel_id' => (int) ($request['channel_id'] ?? 0), 'task_id' => (int) ($request['task_id'] ?? 0));

    if (($request_id <= 0) || ((int) ($request['assist_job_id'] ?? 0) > 0) || !ws_changes_ready()) {
        return;
    }

    $types = (array) db_values("SELECT DISTINCT record_type FROM ws_ai_changes WHERE request_id = '" . $request_id . "' AND status = 'pending'");
    $types[] = ((int) db_value("SELECT id FROM ws_ai_drafts WHERE request_id = '" . $request_id . "' LIMIT 1") > 0) ? 'task' : '';
    $new = array();
    $single = array();
    $bulk = array();
    $older = array();

    foreach (ws_change_twins_open($place, array_intersect($types, array_keys(ws_change_types()))) as $row) {
        if ($row['app']) {
            continue;
        }

        if ((int) $row['request_id'] !== $request_id) {
            if (((int) $row['request_id'] < $request_id) && ((int) $row['requested_by'] === (int) $request['requested_by'])) {
                $older[] = $row;
            }

            continue;
        }

        $parts = $row['again'] ? array() : ws_change_twin_parts($row);
        $new = array_merge($new, array_values($parts));

        if ((string) $row['action'] === 'bulk') {
            $bulk[] = $row;
        } else {
            $single = array_merge($single, array_values($parts));
        }
    }

    foreach ($single ? $bulk : array() as $row) {
        ws_change_twin_lay($row, $single, false);
    }

    foreach ($new ? $older : array() as $row) {
        if (!ws_change_twin_named_by($row)) {
            ws_change_twin_lay($row, $new, false);
        }
    }
}

/**
 * Lays a waiting card against parts and closes what they do as well.
 *
 * @param array $row
 * @param array $others a list of parts
 * @param bool  $done   they were written
 * @return bool whether the card changed
 */
function ws_change_twin_lay($row, $others, $done)
{
    $parts = ws_change_twin_parts($row);
    $hits = ws_change_twin_hits($parts, $others, $done);

    return $hits ? ws_change_twin_close($row, $parts, $hits, $done) : false;
}

/**
 * After a proposal was applied: the waiting ones of the conversation that
 * would do the same close with a line that says so, whoever they were
 * proposed to. New records of one answer, each on a card of its own, are as
 * many as the request asked for.
 *
 * @param array $row       the applied proposal as it was before it was written,
 *                         a bulk change as it is after
 * @param int   $record_id the record it was written on, or made
 */
function ws_change_twins_done($row, $record_id = 0)
{
    if (((int) ($row['request_id'] ?? 0) <= 0) || !ws_changes_ready()) {
        return;
    }

    $agent = (string) db_value("SELECT agent FROM ws_ai_requests WHERE id = '" . (int) $row['request_id'] . "'");
    $row = ws_change_twin_marked(array('agent' => $agent) + $row);
    $row['record_id'] = ((int) $record_id > 0) ? (int) $record_id : (int) ($row['record_id'] ?? 0);
    $bulk = ((string) $row['action'] === 'bulk');
    $made = array();

    foreach (ws_change_twin_parts($row, true) as $part) {
        if (($part['do'] !== 'create') || (!$row['app'] && !$row['again'])) {
            $made[] = $part;
        }
    }

    foreach ($made ? ws_change_twins_open($row, array((string) $row['record_type'])) : array() as $other) {
        $own = (ws_change_twin_ref($other) === ws_change_twin_ref($row));
        $new = ((string) $other['action'] === 'create');

        if ($own || ($new && ($other['app'] || $other['again'] || (!$bulk && ((int) $other['request_id'] === (int) $row['request_id']))))) {
            continue;
        }

        if ($other['app'] && ((string) $other['action'] === 'bulk') && ($made[0]['do'] === 'create')) {
            continue;
        }

        ws_change_twin_lay($other, $made, true);
    }
}

/* ---------------------------------------------------------------------------
   What the model is told
   --------------------------------------------------------------------------- */

/**
 * The waiting cards of earlier answers a request's proposals are laid
 * against, as ws_change_twins_stored() will find them: none for a job, whose
 * proposals take no card's place.
 *
 * @param array    $request the ws_ai_requests row
 * @param string[] $types   record kinds
 * @return array handle (c12, t5) => row, oldest first
 */
function ws_change_twins_before($request, $types)
{
    if ((int) ($request['assist_job_id'] ?? 0) > 0) {
        return array();
    }

    $out = array();

    foreach (ws_change_twins_open(ws_change_twins_place($request), $types) as $row) {
        if (!$row['app'] && ((int) $row['request_id'] < (int) $request['id']) && ((int) $row['requested_by'] === (int) $request['requested_by'])) {
            $out[(empty($row['draft']) ? 'c' : 't') . (int) $row['id']] = $row;
        }
    }

    return array_reverse($out, true);
}

/**
 * A request with the channel its cards will stand in: a note's stand in the
 * asker's talk, every other request's where it was asked.
 *
 * @param array $request
 * @return array
 */
function ws_change_twins_place($request)
{
    return (((int) ($request['note_id'] ?? 0) > 0) ? array('channel_id' => ws_ai_request_channel_id($request)) : array()) + (array) $request;
}

/**
 * What the proposals of an answer take from the waiting cards of earlier
 * ones, over the whole answer. Pure.
 *
 * @param array  $state  twins: proposal key => handle => keys of the card's
 *                       parts (ws_change_twins_told()); proposals
 * @param string $except the key of a proposal left out of the count
 * @return array handle => keys
 */
function ws_change_twins_held($state, $except = '')
{
    $kept = (array) ($state['proposals']['changes'] ?? array());
    $out = array();

    foreach ((array) ($state['proposals']['tasks'] ?? array()) as $task) {
        $kept['draft:' . (string) ($task['new'] ?? '')] = $task;
    }

    foreach (array_intersect_key((array) ($state['twins'] ?? array()), $kept) as $key => $cards) {
        foreach (((string) $key === (string) $except) ? array() : (array) $cards as $handle => $keys) {
            $out[$handle] = array_values(array_unique(array_merge($out[$handle] ?? array(), (array) $keys)));
        }
    }

    return $out;
}

/**
 * The cards a proposal of the answer corrects by their handle (`replaces`,
 * change_new.php), which close whole; only a person's talk has handles.
 *
 * @param array $request
 * @param array $state proposals
 * @return array handle => true
 */
function ws_change_twins_corrected($request, $state)
{
    $out = array();

    foreach (array_merge((array) ($state['proposals']['tasks'] ?? array()), array_values((array) ($state['proposals']['changes'] ?? array()))) as $one) {
        if (is_scalar($one['replaces'] ?? null)) {
            $out[strtolower(trim((string) $one['replaces']))] = true;
        }
    }

    $channel = $out ? ws_channel((int) (ws_change_twins_place($request)['channel_id'] ?? 0)) : null;

    return ($channel && ws_channel_is_assistant_talk($channel)) ? $out : array();
}

/**
 * Handles in one line. Pure.
 *
 * @param string[] $cards
 * @return string
 */
function ws_change_twins_listed($cards)
{
    return implode(', ', array_slice($cards, 0, 10)) . ((count($cards) > 10) ? ' and ' . (count($cards) - 10) . ' more' : '');
}

/**
 * What an assistant is told of a proposal it just made: that its card stands,
 * and what happens to the waiting cards of earlier answers it does the work
 * of. They change as the answer is stored (ws_change_twins_stored()), so the
 * words are bound to that: until then nothing of them is gone. A bulk card's
 * rows are counted over every proposal of the answer. A second proposal
 * under the same key leaves nothing of the first: no card of it is stored.
 *
 * @param array   $request the ws_ai_requests row
 * @param array[] $rows    ws_changes_input() rows, or a proposed task's own
 *                         fields as a new task
 * @param array   $state   the conversation, by reference: proposals, twins
 * @param string  $key     the proposal's key in the state; draft:<name> for a
 *                         proposed task
 * @return string English, as every tool answer is
 */
function ws_change_twins_told($request, $rows, &$state = array(), $key = '')
{
    $out = ' One card stands for it now: do not propose the same again, neither with this tool nor with another.';

    // A task without a name shares its key with the next one.
    if ($rows && isset($state['proposals']['changes'][$key])) {
        $out .= isset($state['twins_stood'][$key]) ? ' What you proposed for it earlier in this answer is gone: the person never sees it, only the card as it is now, so do not speak of it in your answer.' : '';
        $state['twins_stood'][$key] = 1;
    }

    $new = array();
    $types = array();

    foreach ($rows as $row) {
        $row = ws_change_twin_row($row, ws_change_twins_place($request));
        $types[] = $row['record_type'];
        $new = array_merge($new, $row['again'] ? array() : array_values(ws_change_twin_parts($row)));
    }

    unset($state['twins'][$key]);
    $held = ws_change_twins_held($state);
    $corrected = $new ? ws_change_twins_corrected($request, $state) : array();
    $took = array();
    $closes = array();
    $loses = array();

    foreach ($new ? ws_change_twins_before($request, $types) : array() as $handle => $other) {
        $parts = ws_change_twin_parts($other);
        $hits = ws_change_twin_hits($parts, $new, false);

        if (!$hits || (!isset($corrected[$handle]) && ws_change_twin_named_by($other))) {
            continue;
        }

        $took[$handle] = array_keys($hits);
        // Without the rows decided since an earlier proposal of the answer.
        $gone = array_intersect_key($parts, $hits + array_flip($held[$handle] ?? array()));

        if (isset($corrected[$handle]) || (count($gone) === count($parts))) {
            $closes[] = $handle;
        } elseif (ws_change_twin_without($other, array_keys($gone), false) !== null) {
            $left = count($parts) - count($gone);
            $loses[] = $handle . ' loses ' . count($gone) . ' of its rows to this answer and still waits with the other ' . $left;
        }
    }

    if ($took) {
        $state['twins'][$key] = $took;
    }

    if (!$closes && !$loses) {
        return $out;
    }

    return $out . ' It repeats what waits from an earlier answer. The moment your answer is sent with this card under it, this happens by itself: '
        . implode('; ', array_merge($closes ? array(ws_change_twins_listed($closes) . ((count($closes) > 1) ? ' close' : ' closes') . ' as a whole, marked "Replaced"') : array(), array_slice($loses, 0, 10)))
        . '. The person has nothing to do for it. So speak of the new card'
        . ($closes ? ', and never write that ' . ws_change_twins_listed($closes) . ' still ' . ((count($closes) > 1) ? 'wait' : 'waits') . ', must not be applied or must be removed' : '') . '.'
        . (in_array('create', array_column($new, 'do'), true) ? ' Only when the request asks for one more equal record, send again true.' : '');
}

/**
 * What an assistant is told of a chain that repeats a waiting card: a chain
 * takes no card's place (ws_change_twins_open()), so both wait.
 *
 * @param array $request
 * @param array $state proposals (the chain among them), twins
 * @return string '' when nothing is repeated
 */
function ws_change_twins_chain_told($request, $state)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    $new = array();

    // The steps as they are kept (ws_ai_chain_steps()): a step on a record
    // another step makes has no id yet and repeats nothing.
    foreach ((array) ($state['proposals']['changes']['chain']['chain'] ?? array()) as $step) {
        $fields = array();

        foreach ((array) $step['fields'] as $name => $value) {
            $fields[] = array('name' => ws_change_field_key($step['type'], (string) $name), 'to' => $value);
        }

        $new = array_merge($new, array_values(ws_change_twin_parts(ws_change_twin_row(
            array('type' => $step['type'], 'action' => $step['action'], 'record_id' => (int) ($step['id'] ?? 0), 'fields' => $fields), ws_change_twins_place($request)))));
    }

    $cards = array();

    foreach (array_diff_key(ws_change_twins_before($request, array_column($new, 'type')), ws_change_twins_held($state)) as $handle => $other) {
        if (ws_change_twin_hits(ws_change_twin_parts($other), $new, false)) {
            $cards[] = $handle;
        }
    }

    return $cards ? ' A step repeats what waits on ' . ws_change_twins_listed($cards) . ' of an earlier answer. Steps in order take no card\'s place, so that still waits beside them: say so.' : '';
}

/**
 * What an assistant is told of a proposal that is no longer kept: the waiting
 * cards it would have taken the place of stay as they are, unless another
 * proposal of the answer does the same to them. Pure.
 *
 * @param array  $state proposals, twins
 * @param string $key   the proposal's key
 * @return string '' when it touched none
 */
function ws_change_twins_left_told($state, $key)
{
    $cards = array_keys(array_diff_key((array) ($state['twins'][$key] ?? array()), ws_change_twins_held($state, $key)));

    return $cards ? ' It takes no card\'s place then: ' . ws_change_twins_listed($cards) . ' of an earlier answer still ' . ((count($cards) > 1) ? 'wait as they are' : 'waits as it is') . '.' : '';
}

/**
 * What an assistant is told beside a refusal: the waiting cards of earlier
 * answers for the records the call names stay as they are. Read from the call
 * as it was sent, since a refused one has no checked rows.
 *
 * @param array $request
 * @param array $state proposals, twins
 * @param array $args  of propose_change, propose_bulk_change or propose_task
 * @return string '' when none waits
 */
function ws_change_twins_refused_told($request, $state, $args)
{
    $read = function ($value) {
        $value = is_string($value) ? (json_decode($value, true) ?? preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY)) : $value;

        return is_array($value) ? $value : array($value);
    };
    $word = function ($name, $else) use ($args) {
        return (is_scalar($args[$name] ?? null) && (trim((string) $args[$name]) !== '')) ? strtolower(trim((string) $args[$name])) : $else;
    };
    $type = $word('type', 'task');
    $do = $word('action', isset($args['type']) ? 'update' : 'create');
    $ids = array_merge(array($args['id'] ?? 0), $read($args['ids'] ?? array()), array_keys($read($args['values'] ?? array())));
    $names = array($args['title'] ?? '', $args['value'] ?? '');

    foreach (array_merge($read($args['rows'] ?? array()), array($read($args['fields'] ?? array()))) as $row) {
        $row = is_array($row) ? $row : array();
        $ids[] = $row['id'] ?? 0;
        $names = array_merge($names, array_values($row));
    }

    $ids = array_filter(array_map('intval', array_filter($ids, 'is_scalar')));
    $names = array_filter(array_map('ws_change_twin_fold', array_filter($names, 'is_scalar')), 'strlen');
    $cards = array();

    // A product's stock is a kind of its own (ws_ai_propose_change()).
    foreach (array_diff_key(ws_change_twins_before($request, array($type, ($type === 'product') ? 'stock' : '')), ws_change_twins_held($state)) as $handle => $other) {
        $kind = ws_change_types()[(string) $other['record_type']] ?? array();

        foreach (ws_change_twin_parts($other) as $part) {
            $called = array();

            foreach ($part['values'] as $name => $value) {
                if (($name === (ws_change_twin_codes()[$part['type']] ?? '')) || in_array(ws_change_field($kind, (string) $name)[3] ?? '', (array) ($kind['names'] ?? array()), true)) {
                    $called[] = ws_change_twin_fold($value);
                }
            }

            if (($part['do'] === $do) && (($do === 'create') ? array_intersect($called, $names) : in_array($part['id'], $ids, true))) {
                $cards[] = $handle;
                break;
            }
        }
    }

    return $cards ? ' Nothing of this call is kept, so it takes no card\'s place: ' . ws_change_twins_listed($cards) . ' of an earlier answer still ' . ((count($cards) > 1) ? 'wait as they are' : 'waits as it is') . '.' : '';
}

/**
 * The one record a bulk change is for, when a change of its own says the same:
 * a value that is given, a deletion, a new record. A sum worked out (percent,
 * add), a text written for the record (generate) and a drawn placeholder
 * picture have no single way. Pure but for the catalogue.
 *
 * @param array $checked ws_bulk_input(): spec, matched, sample
 * @return array|null type, action, id (0 for a new one)
 */
function ws_change_twins_one($checked)
{
    $spec = (array) ($checked['spec'] ?? array());
    $sample = (array) ($checked['sample'] ?? array());
    $refused = array_filter($sample, function ($row) {
        return (string) ($row['state'] ?? '') === 'refused';
    });
    $type = (string) ($spec['type'] ?? '');
    $action = (string) ($spec['action'] ?? 'update');

    // A job for many orders: the action is its row's.
    $action = (string) (array_values((array) ($spec['rows'] ?? array()))[0]['action'] ?? $action);

    if (((int) ($checked['matched'] ?? 0) !== 1) || $refused || !in_array($action, (array) (ws_change_types()[$type]['actions'] ?? array()), true)
        || in_array((string) ($spec['operation'] ?? ''), array('percent', 'add', 'generate'), true)) {
        return null;
    }

    $row = (array) (array_values((array) ($spec['rows'] ?? array()))[0] ?? array());

    if (($action === 'create') && !empty($row['placeholder'])) {
        return null;
    }

    $ids = array_merge(array((int) ($row['id'] ?? 0), (int) ($sample[0]['id'] ?? 0)), array_map('intval', array_keys((array) ($spec['values'] ?? array()))), array_map('intval', (array) ($spec['ids'] ?? array())));

    return array('type' => $type, 'action' => $action, 'id' => ($action === 'create') ? 0 : (int) (array_values(array_filter($ids))[0] ?? 0));
}
