<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - work given out, or changed, as one bulk card (bulk.php): many
 * new tasks or plan items with a row each, or one change of the tasks a
 * filter names; and one job for many orders or accounts, whose own parts are
 * in bulk_orders.php and bulk_reminders.php.
 *
 * Every row is checked, twice, and written by the functions a card of its own
 * goes through; nothing here decides who may do what. What each row came to is
 * kept with the proposal, for the card and for an Undo.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The seconds after which a run stops between two rows of a card each of whose
// rows is an action of its own: a carrier or a mail server may be slow.
define('WS_BULK_PRESSED_SECONDS', 15);

/**
 * The kinds of record that are work given out. Pure.
 *
 * @return string[]
 */
function ws_bulk_work_types()
{
    return array('task', 'plan_item');
}

/**
 * Whether a bulk change, kept or as it was sent, is one of this file. Pure.
 *
 * @return bool
 */
function ws_bulk_work_is($spec)
{
    return is_array($spec) && (in_array((string) ($spec['type'] ?? ''), ws_bulk_work_types(), true) || ws_bulk_pressed_is($spec));
}

/**
 * Whether it is one job for many orders (bulk_orders.php), whose rows each
 * have an action of their own. Pure.
 *
 * @return bool
 */
function ws_bulk_orders_is($spec)
{
    return is_array($spec) && ((string) ($spec['type'] ?? '') === 'order');
}

/**
 * Whether it is a payment reminder to many ERP accounts (bulk_reminders.php),
 * not a change of their fields. Pure.
 *
 * @return bool
 */
function ws_bulk_reminders_is($spec)
{
    return is_array($spec) && ((string) ($spec['type'] ?? '') === 'erp_account') && ((string) ($spec['operation'] ?? '') === 'run');
}

/**
 * Whether its rows each have an action of their own, which only a person's
 * press runs and no Undo takes back. Pure.
 *
 * @return bool
 */
function ws_bulk_pressed_is($spec)
{
    return ws_bulk_orders_is($spec) || ws_bulk_reminders_is($spec);
}

/**
 * ws_bulk_work_is() for a ws_ai_changes row. Pure.
 *
 * @return bool
 */
function ws_bulk_work_row_is($row)
{
    $type = (string) ($row['record_type'] ?? '');

    // An account's fields are changed in bulk too: its rule tells which.
    return ((string) ($row['action'] ?? '') === 'bulk')
        && ws_bulk_work_is(($type === 'erp_account') ? json_decode((string) ($row['fields'] ?? ''), true) : array('type' => $type));
}

/* ---------------------------------------------------------------------------
   What is proposed
   --------------------------------------------------------------------------- */

/**
 * Checks the card for the person who will apply it (ws_bulk_input()): what was
 * sent wrong refuses the whole, what they may not do is a row marked refused.
 *
 * @return array ok, error, spec, matched, sample
 */
function ws_bulk_work_input($asker, $bulk, $for_proposal = false)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'spec' => null, 'matched' => 0, 'sample' => array());
    };
    $type = (string) $bulk['type'];
    $action = (string) ($bulk['action'] ?? 'update');

    if (ws_bulk_orders_is($bulk)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');

        return ws_bulk_orders_input($asker, $bulk, $for_proposal);
    }

    if (ws_bulk_reminders_is($bulk)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');

        return ws_bulk_reminders_input($asker, $bulk, $for_proposal);
    }

    if (!in_array($action, array('create', 'update'), true)) {
        return $fail(lang('Tasks and plan items are made or changed in bulk; delete one with a change of its own.'));
    }

    $asked = ($action === 'create') ? ws_bulk_work_new($asker, $type, $bulk['rows'] ?? null) : ws_bulk_work_changes($asker, $type, $bulk);

    if ($asked['error'] !== '') {
        return $fail($asked['error']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');
    $rows = array();
    $sample = array();
    $refused = array();

    foreach ($asked['rows'] as $index => $one) {
        $id = (int) ($one['id'] ?? 0);
        // Asked first: a record out of reach is named by its number alone.
        $why = ($id > 0) ? ws_bulk_work_reach($asker, $type, $id) : '';
        $label = ($why === '') ? ws_bulk_work_label($type, $id, $one['fields']) : ws_bulk_work_unreached($type, $id);

        if ($why === '') {
            $checked = ws_changes_input(array(array('type' => $type, 'action' => $action, 'id' => $id, 'fields' => $one['fields'])), (int) $asker['id'], 0, 0, $for_proposal);
            $why = preg_replace('/^changes\[0\]: /', '', (string) $checked['error']);

            // A task that already is as asked is no row of the change.
            if (($action === 'update') && ($why === lang('Nothing in it differs from what the record holds now.'))) {
                continue;
            }

            if (!$checked['ok'] && empty($checked['held'])) {
                return $fail((($action === 'create') ? 'rows[' . (int) $index . ']: ' : '#' . $id . ': ') . $why);
            }
        }

        if ($why !== '') {
            $refused[] = array('label' => $label, 'from' => '', 'to' => $why, 'row' => 0, 'state' => 'refused', 'about' => $id);
            continue;
        }

        $key = count($rows) + 1;
        $rows[$key] = array('id' => $id, 'fields' => $checked['rows'][0]['fields']);
        $over = ($action === 'update') && ws_bulk_over_list(ws_change_types()[$type], $rows[$key]['fields']);
        $sample[] = array('label' => $label, 'row' => $key) + ws_bulk_work_shown($asker, $type, $action, $rows[$key]['fields']) + ($over ? array('over' => true) : array());
    }

    if (empty($rows)) {
        return $fail(empty($refused)
            ? lang('Nothing in it differs from what the record holds now.')
            : lang(array('string' => 'None of these rows may be proposed. The first: {var:1}', 'vars' => $refused[0]['label'] . ': ' . $refused[0]['to'])));
    }

    return array('ok' => true, 'error' => '', 'matched' => count($rows), 'sample' => array_merge(ws_bulk_over_rows_first($sample), $refused), 'spec' => array(
        'type'      => $type,
        'action'    => $action,
        'scope'     => 'work',
        'operation' => 'work',
        'field'     => '',
        'fields'    => array(),
        'rows'      => $rows,
        'from'      => (int) ($asked['from'] ?? 0),
        'to'        => array_values((array) ($asked['to'] ?? array())),
    ));
}

/**
 * New rows as they were sent. A task that names nobody is the person's own, but
 * for a department's or one given an empty list. Pure but for lang().
 *
 * @return array error, rows (fields)
 */
function ws_bulk_work_new($asker, $type, $rows)
{
    $fail = function ($error) {
        return array('error' => $error, 'rows' => array());
    };

    if (!is_array($rows) || empty($rows) || (array_values($rows) !== $rows)) {
        return $fail(lang('rows is a list of objects of field => value, one for each new record.'));
    }

    if (count($rows) > WS_BULK_CREATE_MAX) {
        return $fail(lang(array('string' => 'One card takes at most {var:1} rows. Propose them in parts.', 'vars' => WS_BULK_CREATE_MAX)));
    }

    $out = array();
    $seen = array();

    foreach ($rows as $index => $row) {
        if (!is_array($row) || empty($row)) {
            return $fail('rows[' . (int) $index . ']: ' . lang('each row is an object of field => value.'));
        }

        if (($type === 'task') && !array_key_exists('assignees', $row) && empty($row['department_id'])) {
            $row['assignees'] = array((int) $asker['id']);
        }

        ksort($row);
        $key = (string) json_encode($row);

        if (isset($seen[$key])) {
            return $fail('rows[' . (int) $index . ']: ' . lang(array('string' => 'This row is the same as rows[{var:1}].', 'vars' => $seen[$key])));
        }

        $seen[$key] = (int) $index;
        $out[] = array('id' => 0, 'fields' => $row);
    }

    return array('error' => '', 'rows' => $out);
}

/**
 * The records a change of many names, and the fields each is given.
 *
 * @return array error, rows (id, fields), from, to (a hand-over's people)
 */
function ws_bulk_work_changes($asker, $type, $bulk)
{
    $fail = function ($error) {
        return array('error' => $error, 'rows' => array());
    };
    $list = function ($value) {
        return is_array($value) ? $value : (array) json_decode((string) (is_scalar($value) ? $value : ''), true);
    };
    $operation = (string) ($bulk['operation'] ?? 'set');
    $field = trim((string) (is_scalar($bulk['field'] ?? '') ? ($bulk['field'] ?? '') : ''));
    $out = array('error' => '', 'rows' => array());

    if (!in_array($operation, array('set', 'values', 'hand_over'), true)) {
        return $fail(lang(array('string' => 'operation is one of {var:1}.', 'vars' => 'set, values, hand_over')));
    }

    // Each its own value: the records are the ones it names.
    if ($operation === 'values') {
        $values = $list($bulk['values'] ?? null);

        if (empty($values)) {
            return $fail(lang('values is an object of record id => new value, or of record id => {field: value}.'));
        }

        foreach ($values as $id => $value) {
            if (($field === '') && !is_array($value)) {
                return $fail(lang('values is an object of record id => new value, or of record id => {field: value}.'));
            }

            $out['rows'][] = array('id' => (int) $id, 'fields' => ($field !== '') ? array($field => $value) : $value);
        }

        return (count($out['rows']) > WS_BULK_CREATE_MAX) ? $fail(ws_bulk_work_over(count($out['rows']))) : $out;
    }

    $filter = $list($bulk['filter'] ?? null);

    if ((string) ($bulk['scope'] ?? '') === 'search') {
        $filter['search'] = $bulk['search'] ?? '';
    }

    $ids = is_array($bulk['ids'] ?? null) ? $bulk['ids'] : preg_split('/[\s,;]+/', (string) ($bulk['ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!empty($ids) && !empty($filter)) {
        return $fail(lang('Name the records by ids or by filter, not by both.'));
    }

    if (empty($ids)) {
        if (($type !== 'task') || empty($filter)) {
            return $fail(($type === 'task') ? lang('Name the tasks with filter, or with ids.') : lang('Name the plan items with ids.'));
        }

        $found = ws_bulk_work_find($asker, $filter);

        if ($found['error'] !== '') {
            return $fail($found['error']);
        }

        $ids = $found['ids'];
    }

    if (count($ids) > WS_BULK_CREATE_MAX) {
        return $fail(ws_bulk_work_over(count($ids)));
    }

    if ($operation === 'hand_over') {
        $to = is_array($bulk['value'] ?? null) ? $bulk['value'] : preg_split('/[\s,;]+/', (string) ($bulk['value'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $out['to'] = array_values(array_unique(array_filter(array_map('intval', $to))));
        $out['from'] = (int) (!empty($bulk['from']) ? $bulk['from'] : ($filter['person'] ?? 0));

        if (($type !== 'task') || empty($out['to']) || ($out['from'] <= 0)) {
            return $fail(lang('hand_over gives tasks from one person to another: from is who has them (the filter\'s person when left out), value who takes them.'));
        }

        foreach ($ids as $id) {
            // One out of reach is a refused row.
            if (ws_bulk_work_reach($asker, $type, $id) !== '') {
                $out['rows'][] = array('id' => $id, 'fields' => array());
                continue;
            }

            $has = array_map('intval', (array) ws_task_assignee_ids($id));

            // Whoever else is on the task stays on it.
            if (in_array($out['from'], $has, true)) {
                $out['rows'][] = array('id' => $id, 'fields' => array('assignees' => array_values(array_unique(array_merge(array_diff($has, array($out['from'])), $out['to'])))));
            }
        }

        return empty($out['rows']) ? $fail(lang('No task named here is given to that person.')) : $out;
    }

    $fields = $list($bulk['fields'] ?? null);

    if ($field !== '') {
        // Left out it is a slip; sent empty, it empties the field.
        if (!array_key_exists('value', $bulk)) {
            return $fail(lang('value is the new value; an empty text empties the field.'));
        }

        $fields[$field] = $bulk['value'];
    }

    if (empty($fields)) {
        return $fail(lang('fields names at least one field and its new value.'));
    }

    foreach ($ids as $id) {
        $out['rows'][] = array('id' => $id, 'fields' => $fields);
    }

    return $out;
}

/**
 * Why a card cannot take this many rows.
 *
 * @return string
 */
function ws_bulk_work_over($count)
{
    return lang(array('string' => 'This reaches {var:1} records; one card takes at most {var:2}. Narrow it, by a due date or a channel, and propose it in parts.', 'vars' => array((int) $count, WS_BULK_CREATE_MAX)));
}

/**
 * The tasks a filter names, of those the person sees. An unknown key refuses
 * the whole: left unread, it would widen what is changed.
 *
 * @return array error, ids
 */
function ws_bulk_work_find($asker, $filter)
{
    $fail = function ($error) {
        return array('error' => $error, 'ids' => array());
    };
    $known = array('person', 'channel_id', 'department_id', 'status', 'from', 'to', 'label', 'column', 'priority', 'search');
    $unknown = array_diff(array_map('strval', array_keys($filter)), $known);

    if (!empty($unknown)) {
        return $fail(lang(array('string' => 'filter takes no {var:1}. It takes: {var:2}.', 'vars' => array(implode(', ', $unknown), implode(', ', $known)))));
    }

    foreach ($filter as $name => $value) {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if ($value === '') {
            return $fail(lang(array('string' => 'filter names no value for {var:1}.', 'vars' => $name)));
        }

        $filter[$name] = $value;
    }

    $asks = array('scope' => 'all', 'limit' => 250, 'status' => $filter['status'] ?? 'open');

    if (!in_array($asks['status'], array_merge(array('open', 'closed', 'all'), array_keys(ws_task_statuses())), true)) {
        return $fail(lang('That status is not known.'));
    }

    if (isset($filter['person'])) {
        $asks['people'] = array(($filter['person'] === 'none') ? -1 : (int) $filter['person']);

        if (($asks['people'][0] === 0) || (($asks['people'][0] < 0) && ($filter['person'] !== 'none'))) {
            return $fail(lang('person is a user id, or none.'));
        }
    }

    $channel = null;

    if (isset($filter['channel_id'])) {
        $channel = ws_channel((int) $filter['channel_id']);

        if (!$channel || !ws_can_read_channel($asker, $channel)) {
            return $fail(lang('That channel could not be found.'));
        }

        $asks['scope'] = 'channel';
        $asks['channel_id'] = ws_task_whole_channel((int) $channel['id']);
    }

    foreach (array('from', 'to') as $name) {
        if (isset($filter[$name])) {
            $asks[$name] = ws_date_or_null($filter[$name]);

            if (!is_string($asks[$name])) {
                return $fail(lang('Write the date as YYYY-MM-DD.'));
            }
        }
    }

    if (isset($filter['priority'])) {
        if (!isset(ws_task_priorities()[$filter['priority']])) {
            return $fail(lang(array('string' => '{var:1} must be one of: {var:2}', 'vars' => array('priority', implode(', ', array_keys(ws_task_priorities()))))));
        }

        $asks['priority'] = $filter['priority'];
    }

    if (isset($filter['search'])) {
        if (mb_strlen($filter['search']) < 2) {
            return $fail(lang('scope search takes a word of at least two letters.'));
        }

        $asks['search'] = $filter['search'];
    }

    if (isset($filter['label'])) {
        $offered = ws_labels_ready() ? ws_labels_offered($asker, (int) ($asks['channel_id'] ?? 0)) : array();
        $asks['label'] = ws_task_whole_named($offered, $filter['label']);

        if (!in_array($asks['label'], array_map('intval', array_column($offered, 'id')), true)) {
            return $fail(lang(array('string' => 'There is no label “{var:1}” for this task. The labels are: {var:2}.', 'vars' => ws_task_whole_names($filter['label'], $offered))));
        }
    }

    if (isset($filter['column'])) {
        $stages = $channel ? ws_channel_stages_view(ws_channel($asks['channel_id'])) : array();
        $asks['stage'] = null;

        foreach (array_reverse($stages) as $stage) {
            if (((int) $stage['id'] > 0) && (((string) (int) $stage['id'] === $filter['column']) || ws_label_names_same((string) $stage['name'], $filter['column']))) {
                $asks['stage'] = $stage;
                $asks['stages'] = $stages;
            }
        }

        if ($asks['stage'] === null) {
            return $fail(lang(array('string' => 'There is no column “{var:1}” on this task\'s board. Its columns are: {var:2}.', 'vars' => ws_task_whole_names($filter['column'], $stages))));
        }
    }

    // Asked in the query: the pages below stop once a card is full, so a
    // department picked out afterwards would miss its later tasks.
    if (isset($filter['department_id'])) {
        $asks['seen_sql'] = array("t.department_id = '" . (int) $filter['department_id'] . "'");
    }

    $ids = array();

    // Page by page: the list reads a stretch of rows and gives those the
    // person sees, so a short page is not the end.
    do {
        $more = null;

        foreach (ws_tasks_list($asker, $asks, $more) as $brief) {
            $ids[] = (int) $brief['id'];
        }

        $asks['after'] = $more;
    } while (($more !== null) && (count($ids) <= WS_BULK_CREATE_MAX));

    return empty($ids) ? $fail(lang('No record matches. Say so in the answer instead of proposing it.')) : array('error' => '', 'ids' => $ids);
}

/**
 * Why a person may not change this record, or ''. One they do not see and one
 * that is not there are refused in the same words.
 *
 * @return string
 */
function ws_bulk_work_reach($viewer, $type, $id)
{
    if (in_array($type, array('order', 'erp_account'), true)) {
        return ws_change_allowed($viewer, $type, $id) ? '' : lang('You may not change a record of this kind.');
    }

    if ($type === 'task') {
        $task = ws_task($id);

        return (!$task || !ws_can_see_task($viewer, $task)) ? lang('That task could not be found.')
            : (ws_change_allowed($viewer, 'task', $id) ? '' : lang('You may not change this task.'));
    }

    $item = ws_change_record($type, $id);

    return (is_array($item) && ws_change_allowed($viewer, $type, $id) && ws_can_edit_event($viewer, $item)) ? '' : lang('You cannot change this item.');
}

/* ---------------------------------------------------------------------------
   The card's words
   --------------------------------------------------------------------------- */

/**
 * What a row is called: its title, before it the number of a task that is there.
 *
 * @return string
 */
function ws_bulk_work_label($type, $id, $fields)
{
    $title = is_scalar($fields['title'] ?? null) ? trim((string) $fields['title']) : '';
    $task = (($type === 'task') && ($id > 0)) ? ws_task($id) : null;

    if ($id > 0) {
        $record = ($type === 'task') ? $task : ws_change_record($type, $id);
        $title = is_array($record) ? trim((string) $record['title']) : '';
    }

    // A plan item may stand without a title.
    if (($title === '') && ($type === 'plan_item')) {
        $title = ws_change_enum_label('plan_item', ($id > 0) ? (string) ($record['kind'] ?? 'other') : (string) (is_scalar($fields['kind'] ?? null) ? $fields['kind'] : 'meeting'));
    }

    $title = (mb_strlen($title) > 120) ? rtrim(mb_substr($title, 0, 119)) . '…' : $title;

    return ($task || (($type === 'task') && ($id > 0))) ? trim(ws_task_number($id) . ' ' . $title) : $title;
}

/**
 * What a row is called whose record the person does not reach: a task by its
 * number, a plan item by its kind of record; nothing of the record is read.
 *
 * @return string
 */
function ws_bulk_work_unreached($type, $id)
{
    return (($type === 'task') && ((int) $id > 0)) ? ws_task_number($id) : (string) (ws_change_types()[$type]['label'] ?? '');
}

/**
 * The refused rows of a card as its asker reads them now: a record out of
 * reach by its number, one kept without its record by the number it was
 * given. A new record's row is the asker's own words.
 *
 * @param array $viewer the person who asked
 * @param array $spec
 * @param array $rows   ws_bulk_work_present(): rows
 * @return array rows
 */
function ws_bulk_work_refused_for($viewer, $spec, $rows)
{
    $type = (string) $spec['type'];
    $out = array();

    foreach ($rows as $shown) {
        if ((string) ($shown['state'] ?? '') !== 'refused') {
            continue;
        }

        $id = (int) ($shown['about'] ?? 0);

        if (((string) ($spec['action'] ?? '') !== 'create') && ($id <= 0)) {
            $id = (($type === 'task') && preg_match('/^\p{L}+-(\d+)(?=\s|$)/u', (string) $shown['label'], $found)) ? (int) $found[1] : 0;
            $shown['label'] = ws_bulk_work_unreached($type, $id);
        } elseif ($id > 0) {
            $why = ws_bulk_work_reach($viewer, $type, $id);

            if ($why !== '') {
                $shown['label'] = ws_bulk_work_unreached($type, $id);
                $shown['to'] = $shown['why'] = $why;
            }
        }

        $out[] = $shown;
    }

    return $out;
}

/**
 * A row before and after: a new record by who, when and what else it is given,
 * a change by its old and new values, each cut at a length.
 *
 * @return array from, to
 */
function ws_bulk_work_shown($viewer, $type, $action, $list, $limit = 160)
{
    $kind = ws_change_types()[$type];
    $show = function ($name, $value, $item = null) use ($type, $limit) {
        if (in_array($value, array(null, '', array()), true)) {
            return ($name === 'assignees') ? lang('Nobody') : lang('(empty)');
        }

        // The records and tasks by their number alone: who reads the card
        // may not see them.
        if ($name === 'refs') {
            return ws_plain_text(array('id' => 0), ws_message_refs_as_numbers(ws_task_whole_show('task', 'refs', $value, max(2000, $limit))), array(), false, true);
        }

        if ($name === 'blocked_by') {
            return implode(', ', array_map('ws_task_number', (array) $value));
        }

        return $item ? ws_change_item_show($type, $item, $limit) : ws_change_show($type, $name, $value, $limit);
    };

    if ($action !== 'create') {
        $parts = array();

        foreach ($list as $item) {
            $from = (ws_change_field($kind, $item['name'])[3] !== '') ? $show($item['name'], $item['from']) : '';
            $to = $show($item['name'], $item['to'], $item);

            if (count($list) === 1) {
                return array('from' => $from, 'to' => $to);
            }

            $parts[] = ws_change_field($kind, $item['name'])[2] . ': ' . (($from !== '') ? $from . ' → ' : '') . $to;
        }

        return array('from' => '', 'to' => implode(' · ', $parts));
    }

    $values = array_column($list, 'to', 'name');
    $who = $show('assignees', $values['assignees'] ?? array());

    if ($type === 'plan_item') {
        $scope = (string) ($values['scope'] ?? 'people');
        $who = ($scope === 'people') ? ws_change_people_names(!empty($values['people']) ? $values['people'] : array((int) $viewer['id']))
            : (($scope === 'department') ? $show('department_id', $values['department_id'] ?? 0) : $show('scope', $scope));
    }

    $parts = array($who, ws_bulk_work_when($type, $values));

    // One with no title is called by its kind already.
    if (($type === 'plan_item') && ((string) ($values['title'] ?? '') !== '')) {
        $parts[] = ws_change_enum_label('plan_item', (string) (($values['kind'] ?? '') !== '' ? $values['kind'] : 'meeting'));
    }

    foreach ($values as $name => $value) {
        if (!in_array($name, array('title', 'assignees', 'due_date', 'due_time', 'kind', 'scope', 'people', 'department_id', 'start_time', 'end_time', 'all_day', 'channel_id', (($type === 'plan_item') ? 'start_date' : ''), (($type === 'plan_item') ? 'end_date' : '')), true)
            || (($name === 'department_id') && ($type === 'task'))) {
            $parts[] = ws_change_field($kind, $name)[2] . ': ' . $show($name, $value);
        }
    }

    return array('from' => '', 'to' => implode(' · ', array_filter($parts, 'strlen')));
}

/**
 * When a task is due or a plan item takes place, on the site's clock and in its
 * date order.
 *
 * @return string '' for no day
 */
function ws_bulk_work_when($type, $values)
{
    $text = function ($day, $time) {
        $at = (string) $day !== '' ? (int) strtotime($day . ' ' . (((string) $time !== '') ? $time : '12:00')) : 0;

        return ($at > 0) ? pg_short_time_text($at, ((string) $time !== '') ? 'date_and_time' : 'date') : '';
    };

    if ($type === 'task') {
        return $text($values['due_date'] ?? '', $values['due_time'] ?? '');
    }

    $timed = empty($values['all_day']);
    $day = (string) ($values['start_date'] ?? '');
    $last = (string) (($values['end_date'] ?? '') !== '' ? $values['end_date'] : $day);
    $start = $timed ? (string) ($values['start_time'] ?? '') : '';
    $end = ($timed && ($start !== '')) ? (string) ($values['end_time'] ?? '') : '';
    $first = $text($day, $start);

    if ($last !== $day) {
        return $first . ' – ' . $text($last, $end);
    }

    return $first . (($end !== '') ? ' – ' . pg_short_time_text((int) strtotime($day . ' ' . $end), 'time') : '');
}

/**
 * A count in words, one and many each with their own sentence.
 *
 * @return string
 */
function ws_bulk_work_count($what, $count)
{
    $count = (int) $count;
    $one = ($count === 1);
    $texts = array(
        'task:create' => $one ? lang('Open 1 task') : lang(array('string' => 'Open {var:1} tasks', 'vars' => $count)),
        'task:update' => $one ? lang('Change 1 task') : lang(array('string' => 'Change {var:1} tasks', 'vars' => $count)),
        'plan_item:create' => $one ? lang('Add 1 item to the plan') : lang(array('string' => 'Add {var:1} items to the plan', 'vars' => $count)),
        'plan_item:update' => $one ? lang('Change 1 plan item') : lang(array('string' => 'Change {var:1} plan items', 'vars' => $count)),
        'task:create:ask' => lang(array('string' => 'This opens {var:1} task{suffix:1} at once. Go on?', 'vars' => $count, 'suffix' => ((int) $count === 1) ? '' : 's')),
        'task:update:ask' => lang(array('string' => 'This changes {var:1} task{suffix:1} at once. Go on?', 'vars' => $count, 'suffix' => ((int) $count === 1) ? '' : 's')),
        'plan_item:create:ask' => lang(array('string' => 'This adds {var:1} item{suffix:1} to the plan at once. Go on?', 'vars' => $count, 'suffix' => ((int) $count === 1) ? '' : 's')),
        'plan_item:update:ask' => lang(array('string' => 'This changes {var:1} plan item{suffix:1} at once. Go on?', 'vars' => $count, 'suffix' => ((int) $count === 1) ? '' : 's')),
        'task:create:done' => $one ? lang('1 task was opened.') : lang(array('string' => '{var:1} tasks were opened.', 'vars' => $count)),
        'task:update:done' => $one ? lang('1 task was changed.') : lang(array('string' => '{var:1} tasks were changed.', 'vars' => $count)),
        'plan_item:create:done' => $one ? lang('1 item was added to the plan.') : lang(array('string' => '{var:1} items were added to the plan.', 'vars' => $count)),
        'plan_item:update:done' => $one ? lang('1 plan item was changed.') : lang(array('string' => '{var:1} plan items were changed.', 'vars' => $count)),
        'left' => $one ? lang('1 was left out.') : lang(array('string' => '{var:1} were left out.', 'vars' => $count)),
        'failed' => $one ? lang('1 could not be written.') : lang(array('string' => '{var:1} could not be written.', 'vars' => $count)),
        'task:create:undone' => $one ? lang('1 task was taken away.') : lang(array('string' => '{var:1} tasks were taken away.', 'vars' => $count)),
        'task:update:undone' => $one ? lang('1 task is back as it was.') : lang(array('string' => '{var:1} tasks are back as they were.', 'vars' => $count)),
        'plan_item:create:undone' => $one ? lang('1 item was taken off the plan.') : lang(array('string' => '{var:1} items were taken off the plan.', 'vars' => $count)),
        'plan_item:update:undone' => $one ? lang('1 plan item is back as it was.') : lang(array('string' => '{var:1} plan items are back as they were.', 'vars' => $count)),
        'kept' => $one ? lang('1 record was changed since or cannot be put back, and stays as it is.') : lang(array('string' => '{var:1} records were changed since or cannot be put back, and stay as they are.', 'vars' => $count)),
    );

    if (strpos((string) $what, 'order:') === 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');

        return ws_bulk_orders_count($what, $count);
    }

    if (strpos((string) $what, 'erp_account:') === 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');

        return ws_bulk_reminders_count($what, $count);
    }

    return $texts[(string) $what] ?? '';
}

/**
 * The card's heading and the decision's. Every member reads the decision, so
 * words a person wrote are not repeated, and without $values, where some of
 * them could not open the records, only the fields are named.
 *
 * @param array $spec
 * @param int   $count
 * @param bool  $values ws_change_decision_named() of the records
 * @return string
 */
function ws_bulk_work_summary($spec, $count, $values = true)
{
    $type = (string) $spec['type'];

    if (ws_bulk_orders_is($spec)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');

        return ws_bulk_orders_summary($spec, $values);
    }

    if (ws_bulk_reminders_is($spec)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');

        return ws_bulk_reminders_summary($spec, $values);
    }

    $text = ws_bulk_work_count($type . ':' . $spec['action'], $count);

    if ($spec['action'] === 'create') {
        return $text;
    }

    $kind = ws_change_types()[$type] ?? array('fields' => array());

    if ((int) ($spec['from'] ?? 0) > 0) {
        if (!$values) {
            return $text . ' · ' . $kind['fields']['assignees'][2];
        }

        return $text . ' · ' . $kind['fields']['assignees'][2] . ': ' . ws_person_name((int) $spec['from']) . ' → ' . ws_change_people_names((array) $spec['to']);
    }

    $given = array();

    foreach ((array) ($spec['rows'] ?? array()) as $row) {
        foreach ((array) $row['fields'] as $item) {
            $given[(string) $item['name']][json_encode($item['to'])] = $item['to'];
        }
    }

    foreach ($given as $name => $held) {
        $field = ws_change_field($kind, $name);
        $said = $values && (count($held) === 1) && $field && (in_array($field[0], array('enum', 'date', 'bool'), true) || in_array($name, array('assignees', 'people', 'due_time', 'start_time', 'end_time', 'column'), true));
        $value = reset($held);
        $text .= ' · ' . ($field ? $field[2] : $name) . ($said ? ': ' . ((($name === 'assignees') && empty($value)) ? lang('Nobody') : ws_change_show($type, $name, $value, 80)) : '');
    }

    return $text;
}

/**
 * How many rows were written, left out and not written. Pure.
 *
 * @return array done, skipped, failed
 */
function ws_bulk_work_tally($state)
{
    $out = array('done' => 0, 'skipped' => 0, 'failed' => 0);

    foreach ((array) ($state['rows'] ?? array()) as $row) {
        $out[in_array($row[0], array('done', 'back', 'kept'), true) ? 'done' : (($row[0] === 'left') ? 'skipped' : 'failed')]++;
    }

    return $out;
}

/**
 * How applying the card went, or its Undo, in words.
 *
 * @return string
 */
function ws_bulk_work_said($spec, $state)
{
    $kind = $spec['type'] . ':' . $spec['action'];

    if (is_array($state['undone'] ?? null)) {
        $counts = array($kind . ':undone' => (int) $state['undone']['done'], 'kept' => (int) $state['undone']['left']);
    } else {
        $tally = ws_bulk_work_tally($state);
        $counts = array($kind . ':done' => $tally['done'], 'left' => $tally['skipped'], 'failed' => $tally['failed']);
    }

    $out = array();

    foreach ($counts as $what => $count) {
        if ($count > 0) {
            $out[] = ws_bulk_work_count($what, $count);
        }
    }

    return implode(' ', $out);
}

/**
 * The keys of the rows not decided yet. Pure.
 *
 * @return int[] their keys
 */
function ws_bulk_work_open($spec, $state)
{
    return array_values(array_map('intval', array_diff(array_keys((array) ($spec['rows'] ?? array())), array_keys((array) ($state['rows'] ?? array())))));
}

/**
 * The card's part of ws_bulk_present(): every row with what it came to.
 *
 * @return array as ws_bulk_present(), and said, confirm, open
 */
function ws_bulk_work_present($spec, $state)
{
    $total = count((array) ($spec['rows'] ?? array()));
    $open = count(ws_bulk_work_open($spec, $state));
    $rows = array();
    $marks = array('refused' => lang('Not proposed'), 'done' => lang('Applied'), 'left' => lang('Left out'), 'failed' => lang('Not applied'),
        'lost' => lang('Not known'), 'back' => lang('Undone'), 'kept' => lang('Not undone'));

    foreach ((array) ($state['sample'] ?? array()) as $row) {
        $went = $state['rows'][(int) ($row['row'] ?? 0)] ?? (!empty($row['state']) ? array($row['state'], $row['to']) : array('', ''));
        $rows[] = array('state' => (string) $went[0], 'why' => (string) $went[1], 'mark' => (string) ($marks[$went[0]] ?? '')) + $row;
    }

    // A step on an order is not undone from here, so its last row asks too.
    $confirm = ($open > (ws_bulk_orders_is($spec) ? 0 : 1)) ? ws_bulk_work_count($spec['type'] . ':' . $spec['action'] . ':ask', $open) : '';

    if (ws_bulk_reminders_is($spec)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');
        $confirm = ws_bulk_reminders_confirm($state, $open);
    }

    return array(
        'summary'  => isset($spec['type']) ? ws_bulk_work_summary($spec, $total) : '',
        'total'    => $total,
        'sample'   => $rows,
        'rows'     => $rows,
        'progress' => isset($state['ids']) ? ws_bulk_work_tally($state) + array('total' => $total, 'errors' => array()) : null,
        'undone'   => is_array($state['undone'] ?? null) ? ws_bulk_work_said($spec, $state) : '',
        'said'     => (($open === 0) || is_array($state['undone'] ?? null)) ? ws_bulk_work_said($spec, $state) : '',
        'confirm'  => $confirm,
        'open'     => $open,
    );
}

/**
 * The rows one reader sees: those they could read on a card of its own, and
 * the asker the refused ones too.
 *
 * @return array rows
 */
function ws_bulk_work_rows_for($viewer, $row, $spec, $bulk, $asker)
{
    if (ws_bulk_orders_is($spec)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');

        return ws_bulk_orders_rows_for($viewer, $row, $spec, $bulk['rows'], $asker);
    }

    if (ws_bulk_reminders_is($spec)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');

        return ws_bulk_reminders_rows_for($viewer, $row, $spec, $bulk['rows'], $asker);
    }

    // The channel a new task stands in, where it is not the card's own.
    foreach ($bulk['rows'] as $at => $shown) {
        $given = array_column((array) ($spec['rows'][(int) $shown['row']]['fields'] ?? array()), 'to', 'name')['channel_id'][0] ?? 0;
        $channel = (((int) $given > 0) && ((int) $given !== (int) $row['channel_id'])) ? ws_channel((int) $given) : null;

        if ($channel) {
            $bulk['rows'][$at]['to'] .= ' · ' . lang('Channel') . ': #' . $channel['name'];
        }
    }

    $right = (string) (ws_change_types()[(string) $spec['type']]['right'] ?? '');

    $seen = array_values(array_filter($bulk['rows'], function ($shown) use ($viewer, $row, $spec, $right) {
        $one = $spec['rows'][(int) $shown['row']] ?? null;

        return is_array($one) && ws_change_sees($viewer, (string) $spec['type'], $right, ws_bulk_work_single($row, $spec, $one));
    }));

    // What was not proposed is said to the asker, never without the change.
    return ($asker && $seen) ? array_merge($seen, ws_bulk_work_refused_for($viewer, $spec, $bulk['rows'])) : $seen;
}

/**
 * What the card says of its waiting rows before the press, '' for work given
 * out, which can be undone.
 *
 * @return string
 */
function ws_bulk_work_warning($spec, $state)
{
    if (ws_bulk_reminders_is($spec)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');

        return ws_erp_reminder_warning();
    }

    if (!ws_bulk_orders_is($spec)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');

    return ws_bulk_orders_warning($spec, $state);
}

/**
 * What the card draws beside a bulk change's. A job's card has its own
 * deciders, so it is decided whole. Pure.
 *
 * @return array
 */
function ws_bulk_work_entry($bulk, $can, $job)
{
    return array(
        'work'     => true,
        'each'     => $can && !$job && ($bulk['open'] > 1),
        'take_out' => $can && !$job && ($bulk['open'] > 1),
        'said'     => $bulk['said'],
        'confirm'  => $bulk['confirm'],
    );
}

/* ---------------------------------------------------------------------------
   Applying, whole or row by row
   --------------------------------------------------------------------------- */

/**
 * The row a person applies alone, for ws_bulk_work_start(); read once.
 *
 * @return int
 */
function ws_bulk_work_only($key = null)
{
    static $only = 0;

    $was = $only;
    $only = (int) $key;

    return $was;
}

/**
 * A row as the change it would be on a card of its own.
 *
 * @return array
 */
function ws_bulk_work_single($change, $spec, $row)
{
    return array_merge($change, array('action' => (string) ($row['action'] ?? $spec['action']), 'record_id' => (int) $row['id'],
        'fields' => (string) json_encode($row['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
}

/**
 * Starts applying the waiting rows, or the one of ws_bulk_work_only().
 *
 * @return array ok, error
 */
function ws_bulk_work_start($viewer, $change, $spec)
{
    // Read now that it is claimed: a row applied just before is in it.
    $state = json_decode((string) db_value("SELECT snapshot FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'"), true);
    $state = is_array($state) ? $state : array();
    $open = ws_bulk_work_open($spec, $state);
    $only = ws_bulk_work_only();

    $state['ids'] = ($only > 0) ? array_values(array_intersect($open, array($only))) : $open;
    $state['pos'] = 0;
    $state['total'] = count($spec['rows']);
    $state['started_by'] = (int) $viewer['id'];
    $state += array('rows' => array(), 'errors' => array(), 'lines' => array(), 'undo' => array());

    ws_bulk_save_state((int) $change['id'], ws_bulk_work_tally($state) + $state);
    ws_bulk_step((int) $change['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * Applies one row of a waiting card, by the checks and the claim of the whole.
 *
 * @return array ok, error
 */
function ws_bulk_work_apply_row($viewer, $change_id, $key)
{
    $change = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");
    $spec = is_array($change) ? json_decode((string) $change['fields'], true) : null;

    if (!ws_bulk_work_is($spec) || !ws_bulk_work_row_is($change) || ((int) ($change['assist_job_id'] ?? 0) > 0)) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    if (!in_array((int) $key, ws_bulk_work_open($spec, (array) json_decode((string) $change['snapshot'], true)), true)) {
        return array('ok' => false, 'error' => lang('This row is no longer waiting.'));
    }

    ws_bulk_work_only((int) $key);
    $done = ws_change_apply($viewer, (int) $change_id);
    ws_bulk_work_only();

    return array('ok' => $done['ok'], 'error' => (string) $done['error']);
}

/**
 * Writes one row (ws_bulk_step(), under its lock), checked again as it is now.
 */
function ws_bulk_work_write($viewer, $change, $spec, &$state, $key)
{
    $row = $spec['rows'][$key] ?? null;
    $type = (string) $spec['type'];
    $action = (string) ($row['action'] ?? $spec['action']);
    $orders = ws_bulk_orders_is($spec);
    $pressed = ws_bulk_pressed_is($spec);

    if (!is_array($row) || isset($state['rows'][$key])) {
        return;
    }

    $say = function ($what, $why = '') use (&$state, $key, $orders, $row) {
        $state['rows'][$key] = array($what, (string) $why);
        $state = ws_bulk_work_tally($state) + $state;
        $why = ($orders && ((string) $why !== '')) ? '#' . $row['number'] . ': ' . $why : $why;

        if (($what === 'failed') && !in_array((string) $why, $state['errors'], true)) {
            $state['errors'][] = (string) $why;
        }
    };

    $why = (($action === 'update') || $pressed) ? ws_bulk_work_reach($viewer, $type, (int) $row['id'])
        : (ws_change_allowed($viewer, $type, 0) ? '' : lang('You may not change a record of this kind.'));

    if ($orders && ($why === '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');
        $why = ws_bulk_orders_refused($action, $row['fields']);
    }

    $laid = ($why === '') ? ws_change_apply_record_check($viewer, ws_bulk_work_single($change, $spec, $row)) : array('ok' => false, 'error' => $why, 'stale' => false);

    if (!$laid['ok']) {
        $say($laid['stale'] ? 'left' : 'failed', $laid['error']);

        return;
    }

    // Kept before the write: a request that dies in it leaves the row said
    // to be uncertain, and never writes it twice.
    $say('lost', lang('The work stopped at this row. Look whether it was written before asking for it again.'));
    ws_bulk_save_state((int) $change['id'], $state);

    $before = ($action === 'update') ? ws_bulk_work_state($type, (int) $row['id']) : array();

    // Whoever is taken off their tasks is told once, at the end.
    ws_task_taken_hold(true);
    // Such a card runs by a person's press alone (ws_change_apply()).
    $done = ws_change_write($viewer, $type, $action, $laid['record'], $laid['values'], !$pressed);
    $state['taken'] = ws_task_taken_merge($state['taken'] ?? array(), ws_task_taken_hold(false));

    if (empty($done['ok'])) {
        $say('failed', (string) ($done['error'] ?? ''));

        return;
    }

    $id = ($action === 'create') ? (int) $done['id'] : (int) $row['id'];

    // It has no Undo; what it made is said on its row.
    if ($pressed) {
        $say('done', implode(' ', (array) ($done['told'] ?? array())));
        // With the kinds it names, for who may read it (ws_change_said_row()).
        if (!empty($done['kinds'])) {
            $state['rows'][$key][] = array_replace(...array_values($done['kinds']));
        }
        $state['lines'] = array_slice(array_values(array_unique(array_merge($state['lines'], array('<#' . $type . ':' . $id . '>')))), 0, 30);

        return;
    }

    // The bookings a leave falls on, for the card (change_said.php).
    $state = ws_change_said_many($state, (int) $viewer['id'], $done);
    $undo = $done['undo'] ?? ws_bulk_work_changed($before, ws_bulk_work_state($type, $id));
    $state['undo'][$key] = array('id' => $id) + $undo;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_gone.php');

    // Every reader of the card reads it: the kind of a tag left out, no name.
    $say('done', empty($laid['tags_gone']) ? '' : ws_change_tags_out(ws_change_tags_words($laid['tags_gone'])));

    if (($type === 'task') && (count($state['lines']) < 30)) {
        $state['lines'][] = '<#task:' . $id . '>';
    }
}

/**
 * Puts a card back to waiting while rows of it are not decided.
 *
 * @return bool whether rows still wait
 */
function ws_bulk_work_waits($viewer, $change, $spec, $state)
{
    if (empty(ws_bulk_work_open($spec, $state))) {
        return false;
    }

    $taken = $state['taken'] ?? array();
    unset($state['taken']);
    ws_bulk_save_state((int) $change['id'], $state);
    db("UPDATE ws_ai_changes SET status = 'pending', decided_by = 0, decided_at = 0 WHERE id = '" . (int) $change['id'] . "' AND status = 'applying'");
    ws_task_taken_tell($taken, (int) $viewer['id']);

    return true;
}

/**
 * Closes a card set aside after some of its rows were applied: the others are
 * left out. False when none was.
 *
 * @return bool|null false when no row of it was applied, null when the card
 *                   was decided, or a row of it applied, since it was read
 */
function ws_bulk_work_close($viewer, $change)
{
    if (!ws_bulk_work_row_is($change)) {
        return false;
    }

    $spec = (array) json_decode((string) $change['fields'], true);
    $state = (array) json_decode((string) $change['snapshot'], true);

    if (empty($state['rows'])) {
        return false;
    }

    foreach (ws_bulk_work_open($spec, $state) as $key) {
        $state['rows'][$key] = array('left', '');
    }

    $state['ids'] = array();
    $state['pos'] = 0;
    $state['started_by'] = (int) $viewer['id'];
    $kept = (string) json_encode(ws_bulk_work_tally($state) + $state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // Taken as it was read: a row applied in between is not overwritten.
    db_q("UPDATE ws_ai_changes SET status = 'applying', snapshot = ?, decided_by = ?, decided_at = ? WHERE id = ? AND status = 'pending' AND snapshot = ?",
        array($kept, (int) $viewer['id'], time(), (int) $change['id'], (string) $change['snapshot']));

    if (mysqli_affected_rows(db::$con) !== 1) {
        return null;
    }

    ws_bulk_step((int) $change['id']);

    return true;
}

/**
 * How a card ends whose run cannot go on (the account that applied it is
 * gone): one of work with rows written is applied, its other rows left out,
 * so that it says what was written and offers its Undo; any other failed.
 *
 * @param int        $change_id
 * @param array|null $spec
 * @param array|null $state
 * @return string applied | failed
 */
function ws_bulk_work_stopped($change_id, $spec, $state)
{
    if (!is_array($spec) || !is_array($state) || !ws_bulk_work_is($spec) || ws_bulk_pressed_is($spec) || (ws_bulk_work_tally($state)['done'] === 0)) {
        return 'failed';
    }

    foreach (ws_bulk_work_open($spec, $state) as $key) {
        $state['rows'][$key] = array('left', '');
    }

    $state['pos'] = count((array) $state['ids']);
    ws_bulk_save_state((int) $change_id, ws_bulk_work_tally($state) + $state);

    return 'applied';
}

/**
 * The rule and state without one waiting row, null when it is the last. Pure.
 *
 * @return array|null spec, state
 */
function ws_bulk_work_without($spec, $state, $key)
{
    $open = ws_bulk_work_open($spec, $state);

    if (!in_array((int) $key, $open, true) || (count($open) < 2)) {
        return null;
    }

    unset($spec['rows'][(int) $key]);
    $state['sample'] = array_values(array_filter((array) ($state['sample'] ?? array()), function ($row) use ($key) {
        return (int) ($row['row'] ?? 0) !== (int) $key;
    }));
    $state['matched'] = count($spec['rows']);

    return array('spec' => $spec, 'state' => $state);
}

/**
 * Whether a leave may apply this card: each row could be by it on its own.
 *
 * @return bool
 */
function ws_bulk_work_leave_may($row, $types = null)
{
    $spec = json_decode((string) ($row['fields'] ?? ''), true);

    if (!ws_bulk_work_is($spec) || ws_bulk_pressed_is($spec) || empty($spec['rows'])) {
        return false;
    }

    $names = array();

    foreach ($spec['rows'] as $one) {
        $names = array_merge($names, array_column((array) $one['fields'], 'name'));
    }

    return ws_talk_leave_may((string) $spec['type'], (string) $spec['action'], array_values(array_unique($names)), $types);
}

/* ---------------------------------------------------------------------------
   Undo
   --------------------------------------------------------------------------- */

/**
 * Everything of a record the card may write, as it is now.
 *
 * @return array
 */
function ws_bulk_work_state($type, $id)
{
    if ($type === 'task') {
        return ws_task_whole_state($id);
    }

    $record = ws_change_record($type, $id);
    $out = array();

    foreach (is_array($record) ? ws_change_types()[$type]['fields'] : array() as $name => $field) {
        $out[$name] = ws_change_current_value($field, $record);
    }

    return $out;
}

/**
 * What a write altered, before and after; a new record has no before. Pure.
 *
 * @return array before (none for a new record), after
 */
function ws_bulk_work_changed($before, $after)
{
    if (empty($before)) {
        return array('after' => $after);
    }

    $names = array_flip(array_filter(array_keys($after), function ($name) use ($before, $after) {
        return !array_key_exists($name, $before) || ($before[$name] !== $after[$name]);
    }));

    return array('before' => array_intersect_key($before, $names), 'after' => array_intersect_key($after, $names));
}

/**
 * The rows an applied card wrote and no Undo put back yet, by key: id, before,
 * after. Pure.
 *
 * @return array[]
 */
function ws_bulk_work_undo_of($change)
{
    $state = ws_bulk_work_row_is($change) ? json_decode((string) ($change['snapshot'] ?? ''), true) : null;

    return is_array($state) ? array_filter((array) ($state['undo'] ?? array()), function ($one, $key) use ($state) {
        return is_array($one) && ((int) ($one['id'] ?? 0) > 0) && !empty($one['after']) && (($state['rows'][$key][0] ?? '') !== 'back');
    }, ARRAY_FILTER_USE_BOTH) : array();
}

/**
 * Whether the person may change a record the card wrote.
 *
 * @return bool
 */
function ws_bulk_work_undo_allowed($viewer, $change)
{
    foreach (ws_bulk_work_undo_of($change) as $one) {
        if (ws_bulk_work_reach($viewer, (string) $change['record_type'], (int) $one['id']) === '') {
            return true;
        }
    }

    return false;
}

/**
 * Puts back one row, unless a part the card wrote was changed since. A task
 * it made goes by the rule of one made alone (change_made_undo.php): it stays
 * when somebody else worked on it.
 *
 * @param array  $viewer
 * @param string $type
 * @param array  $one    id, before (none for a new record), after
 * @param array  $change ws_ai_changes
 * @return array ok, error
 */
function ws_bulk_work_back($viewer, $type, $one, $change)
{
    $id = (int) $one['id'];
    $why = ws_bulk_work_reach($viewer, $type, $id);
    $now = ($why === '') ? json_decode((string) json_encode(ws_bulk_work_state($type, $id)), true) : array();

    if (($why !== '') || (array_intersect_key($now, $one['after']) !== $one['after'])) {
        return array('ok' => false, 'error' => ($why !== '') ? $why : lang('The record changed after this change, so it cannot be undone.'), 'reach' => ($why !== ''));
    }

    if (($type === 'task') && isset($one['before'])) {
        return ws_task_whole_back($viewer, $id, $one['before']);
    }

    $action = isset($one['before']) ? 'update' : 'delete';
    $values = (array) ($one['before'] ?? array());

    // An item that named nobody goes back by its scope; the people field
    // takes no empty list.
    if (empty($values['people'])) {
        unset($values['people']);
    }

    $record = ws_change_record($type, $id);

    if (($type === 'task') && is_array($record)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_made_undo.php');
        $why = ws_made_undo_worked(array('record_type' => $type, 'record_id' => $id) + $change, $record, array());

        if ($why !== '') {
            return array('ok' => false, 'error' => $why);
        }
    }

    $why = ws_change_check($viewer, $type, $action, $record, $values);

    return ($why === '') ? ws_change_write($viewer, $type, $action, $record, $values, true) : array('ok' => false, 'error' => $why);
}

/**
 * Undoes the rows the card wrote, the last first; one that cannot be put back
 * is counted. Each row is kept as it is put back: a request cut off in the
 * middle leaves the others to ws_bulk_work_undo_release(). A row that stands
 * and that this person may not change stays applied: open says that the card
 * keeps its Undo for whoever may.
 *
 * @return array ok, error, said, open
 */
function ws_bulk_work_undo($viewer, $change)
{
    $spec = (array) json_decode((string) $change['fields'], true);
    $state = (array) json_decode((string) $change['snapshot'], true);
    $was = $state;
    $error = '';
    $taken = array();
    $others = array();

    if (function_exists('set_time_limit')) {
        pg_time_limit(120);
    }

    $state['undoing'] = 1;
    ws_bulk_save_state((int) $change['id'], $state);

    foreach (array_reverse(ws_bulk_work_undo_of($change), true) as $key => $one) {
        ws_task_taken_hold(true);
        $back = ws_bulk_work_back($viewer, (string) $spec['type'], $one, $change);
        $taken = ws_task_taken_merge($taken, ws_task_taken_hold(false));
        $state['rows'][$key] = array(!empty($back['ok']) ? 'back' : 'kept', !empty($back['ok']) ? '' : (string) $back['error']);
        $error = !empty($back['ok']) ? $error : (string) $back['error'];

        if (!empty($back['reach']) && is_array(ws_change_record((string) $spec['type'], (int) $one['id']))) {
            $others[$key] = $was['rows'][$key] ?? array('done', '');
        }

        ws_bulk_save_state((int) $change['id'], $state);
    }

    ws_task_taken_tell($taken, (int) $viewer['id']);
    $state = ws_bulk_work_undone($state);

    // Nothing went back: the card stands as it was applied.
    if ($state['undone']['done'] === 0) {
        ws_bulk_save_state((int) $change['id'], $was);

        return array('ok' => false, 'error' => ($error !== '') ? $error : lang('This change can no longer be undone.'), 'said' => '');
    }

    $said = ws_bulk_work_said($spec, $state);

    if (!empty($others)) {
        $state['rows'] = $others + $state['rows'];
        unset($state['undone']);
    }

    ws_bulk_save_state((int) $change['id'], $state);

    return array('ok' => true, 'error' => '', 'said' => $said, 'open' => !empty($others));
}

/**
 * The state of a card whose Undo went through its rows, with what it came to;
 * the rows an Undo cut off before it had put back are counted too. Pure.
 *
 * @return array
 */
function ws_bulk_work_undone($state)
{
    $counts = array_count_values(array_column((array) ($state['rows'] ?? array()), 0));
    $state['undone'] = array('done' => (int) ($counts['back'] ?? 0), 'left' => (int) ($counts['kept'] ?? 0));
    unset($state['undoing']);

    return $state;
}

/**
 * Gives back the Undo of the cards whose Undo was cut off (the request died,
 * or ran out of time): the rows put back stay so, the others can be undone
 * again. Where every row was put back, the card is only closed.
 *
 * @param int $now
 */
function ws_bulk_work_undo_release($now)
{
    foreach ((array) db_values("SELECT id FROM ws_ai_changes WHERE action = 'bulk' AND status = 'undone' AND record_type IN ('" . implode("','", ws_bulk_work_types()) . "')
            AND undone_at < '" . ((int) $now - WS_CHANGE_APPLYING_TIMEOUT) . "' AND snapshot LIKE '%\"undoing\":1%' ORDER BY id LIMIT 5") as $id) {
        $change = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $id . "'");
        $state = json_decode((string) $change['snapshot'], true);

        // The words may stand in a row's text; the mark is the key.
        if (!is_array($state) || empty($state['undoing'])) {
            continue;
        }

        if (ws_bulk_work_undo_of($change) === array()) {
            ws_bulk_save_state((int) $id, ws_bulk_work_undone($state));
        } else {
            unset($state['undoing']);
            ws_bulk_save_state((int) $id, $state);
            db("UPDATE ws_ai_changes SET status = 'applied', undone_by = 0, undone_at = 0 WHERE id = '" . (int) $id . "' AND status = 'undone'");
        }

        ws_message_touch((int) $change['message_id']);
    }
}

/* ---------------------------------------------------------------------------
   What an assistant is told
   --------------------------------------------------------------------------- */

/**
 * What Pinegrap AI is told of a card of work.
 *
 * @return string
 */
function ws_bulk_work_guide()
{
    return 'Work is one card: a week\'s plan, a team\'s work or any three or more tasks or plan items go into one propose_bulk_change with type task or plan_item, action create and rows, a JSON list of at most ' . WS_BULK_CREATE_MAX . ' objects of the fields a new one takes, each with its own title, people and day (task: title, assignees as user ids, due_date, due_time, checklist, priority, labels, column...; plan_item: title, start_date, start_time, end_time...), never one call or one answer for each. A task that names nobody is the asker\'s own; assignees [] leaves it to nobody. '
        . 'To change many tasks, action update with filter, a JSON object of person (a user id, or none), channel_id, department_id, status (open when left out; closed, all or a status), from and to (due dates), label, column (with channel_id), priority, search; or with scope ids and ids. Then operation set with field and value, or with fields, a JSON object of field => value; values, a JSON object of id => value or id => {field: value}, for a day or a person of its own each; or hand_over, where value takes the tasks of from (the filter\'s person when left out) and whoever else is on them stays: "everything of Maya\'s goes to Lucas" is filter {"person": Maya\'s id}, operation hand_over, value Lucas\'s id. Plan items take only ids or values. '
        . 'A row the person may not give comes back in left_out and is named on the card with its reason: say it in the answer. ' . ws_ai_tw_guide();
}

/**
 * The card as Pinegrap AI sent it: a task proposed in a channel stands in it, as
 * propose_task files one.
 *
 * @return array
 */
function ws_bulk_work_sent($row, $bulk)
{
    $channel = ws_channel(ws_ai_request_channel_id($row));

    if (($bulk['type'] === 'task') && is_array($bulk['rows'] ?? null) && $channel && !ws_channel_is_assistant_talk($channel)) {
        foreach ($bulk['rows'] as $index => $one) {
            if (is_array($one)) {
                $bulk['rows'][$index] = $one + array('channel_id' => (int) $channel['id']);
            }
        }
    }

    return $bulk;
}

/**
 * Why Pinegrap AI may not propose the card: a permission its application lacks,
 * or an id it did not read.
 *
 * @return string
 */
function ws_bulk_work_refusal($bulk, $seen, $scopes)
{
    $type = (string) $bulk['type'];

    if (ws_bulk_orders_is($bulk)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');

        return ws_bulk_orders_refusal($bulk, $seen, $scopes);
    }

    if (ws_bulk_reminders_is($bulk)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');

        return ws_bulk_reminders_refusal($bulk, $seen, $scopes);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    $refused = ($type === 'task') ? ws_ai_ws_writes_scope_refusal($type, $scopes) : ws_ai_wk_scope_refusal($type, '', '', $scopes);
    $values = is_string($bulk['values'] ?? null) ? json_decode($bulk['values'], true) : ($bulk['values'] ?? array());
    $ids = is_array($bulk['ids'] ?? null) ? $bulk['ids'] : preg_split('/[\s,;]+/', (string) ($bulk['ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);

    foreach (($refused === '') ? array_merge($ids, array_keys((array) $values)) : array() as $id) {
        if (!in_array($type . ':' . (int) $id, $seen, true)) {
            return 'Do not guess ids. ' . (($type === 'task') ? 'Name the tasks with filter, or find them with search_records first' : 'Call read_module plan_items first') . ', then call propose_bulk_change again.';
        }
    }

    return $refused;
}
