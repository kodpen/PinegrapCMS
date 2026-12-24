<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the plan and the asker's own settings Pinegrap AI proposes as
 * change kinds of ws_change_types(): an item of the planning board changed
 * or deleted (kind plan_item, whose create is in ai_ws_kinds.php), and the
 * asker's own status and quiet hours (own_status, own_quiet_hours). Each is
 * applied by the person who asked, through the functions the Site API's
 * routes call. A status and quiet hours are the person's own: they carry no
 * id, are proposed only in the asker's own talk with an assistant, and are
 * written only from a card of that talk, for its person alone.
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
 * The kinds that set the asker's own settings, never another person's. Pure.
 *
 * @return string[]
 */
function ws_ai_pk_own_kinds()
{
    return array('own_status', 'own_quiet_hours');
}

/**
 * The permissions of the application the own kinds are proposed under:
 * those of POST /workspace/status and /workspace/quiet-hours. Pure.
 *
 * @return array kind => scopes (string[]), fields (field => string[])
 */
function ws_ai_pk_scopes()
{
    $workspace = array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array());

    return array(
        'own_status'      => $workspace,
        'own_quiet_hours' => $workspace,
    );
}

/**
 * The kinds this file adds to ws_change_types() (through ws_ai_wk_kinds()),
 * where their columns are there. Both are a create with no id, so no
 * proposal can name another person or show what somebody else has set.
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_pk_kinds()
{
    $scopes = ws_ai_pk_scopes();
    $where = 'Only in the person\'s own talk with you, and only for themselves; anywhere else propose nothing and say it is asked in their own talk with the assistant, or set ';
    $kinds = array();

    if (function_exists('ws_person_status_ready') && ws_person_status_ready()) {
        $kinds['own_status'] = array(
            'label'    => lang('Your status'),
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['own_status']['scopes'][0],
            'table'    => 'ws_profiles',
            'key'      => 'user_id',
            'actions'  => array('create'),
            'required' => array('kind'),
            'names'    => array(),
            'fields'   => array(
                'kind'  => array('enum', array_merge(array_keys(pg_person_status_kinds()), array('clear')), lang('Status'), ''),
                'note'  => array('text', PG_PERSON_STATUS_NOTE_MAX, lang('Note'), ''),
                'end'   => array('enum', array_values(array_diff(pg_person_status_ends(), array('at'))), lang('Clear after'), ''),
                'until' => array('datetime', 0, lang('Until'), ''),
            ),
            'guide'    => 'The status the team sees beside the person\'s name; kind clear takes it away. end is counted from when it is applied (today: the coming midnight, morning: the end of their quiet hours); until is a chosen time in their own time zone and stands instead of end; with neither, the kind\'s own end. '
                . $where . 'with /mystatus or Status in their account menu',
        );
    }

    if (function_exists('ws_quiet_hours_ready') && ws_quiet_hours_ready()) {
        $kinds['own_quiet_hours'] = array(
            'label'    => lang('Quiet hours'),
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['own_quiet_hours']['scopes'][0],
            'table'    => 'ws_profiles',
            'key'      => 'user_id',
            'actions'  => array('create'),
            'required' => array('hours'),
            'names'    => array(),
            'fields'   => array(
                'hours'    => array('text', 13, lang('Quiet hours'), ''),
                'off_days' => array('bool', 0, lang('Also quiet on the days I do not work'), ''),
            ),
            'guide'    => 'When no Workspace notification wakes the person\'s devices: hours as HH:MM-HH:MM in their own time zone (22:00-07:00 runs over midnight), or off to have none; off_days stays as it is when left out. '
                . $where . 'under Quiet hours in a channel\'s info',
        );
    }

    return $kinds;
}

/* ---------------------------------------------------------------------------
   Where the own kinds may be proposed and applied
   --------------------------------------------------------------------------- */

/**
 * Whether a channel is this person's own talk with an assistant. Pure.
 *
 * @param array|null $channel
 * @param int        $user_id
 * @return bool
 */
function ws_ai_pk_own_talk($channel, $user_id)
{
    return ((int) $user_id > 0) && ws_channel_is_assistant_talk($channel) && ((int) ($channel['created_by'] ?? 0) === (int) $user_id);
}

/**
 * Why the asker's own settings may not be proposed for this request: '' in
 * their own talk (not a note's, a task's or a flow job's request) and for
 * every other kind.
 *
 * @param array  $row  ws_ai_requests row
 * @param string $type
 * @return string
 */
function ws_ai_pk_place_refusal($row, $type)
{
    if (!in_array((string) $type, ws_ai_pk_own_kinds(), true)) {
        return '';
    }

    $elsewhere = ((int) ($row['note_id'] ?? 0) > 0) || ((int) ($row['task_id'] ?? 0) > 0) || ((int) ($row['assist_job_id'] ?? 0) > 0);
    $channel = (!$elsewhere && ((int) ($row['channel_id'] ?? 0) > 0)) ? ws_channel((int) $row['channel_id']) : null;

    if (ws_ai_pk_own_talk($channel, (int) ($row['requested_by'] ?? 0))) {
        return '';
    }

    return 'A person\'s own status and quiet hours are changed only in their own talk with the assistant. Propose nothing here: tell the person to ask there, or to set it themselves ('
        . (((string) $type === 'own_status') ? '/mystatus, or Status in their account menu' : 'Quiet hours in a channel\'s info') . ').';
}

/**
 * Whether the change being applied is a card of this person's own talk
 * (ws_assist_up_in_hand() holds it while ws_change_apply() writes). A flow,
 * a bulk change and a record drawer have none in hand and are refused.
 *
 * @param array $viewer
 * @return bool
 */
function ws_ai_pk_applied_in_talk($viewer)
{
    $change = function_exists('ws_assist_up_in_hand') ? ws_assist_up_in_hand() : array();
    $me = (int) ($viewer['id'] ?? 0);

    if (((int) ($change['channel_id'] ?? 0) <= 0) || ((int) ($change['requested_by'] ?? 0) !== $me)) {
        return false;
    }

    return ws_ai_pk_own_talk(ws_channel((int) $change['channel_id']), $me);
}

/* ---------------------------------------------------------------------------
   The values as the writers take them
   --------------------------------------------------------------------------- */

/**
 * What ws_change_record() adds to a plan item: its days and times as the
 * change's fields hold them (no time on a whole-day item), and its people.
 *
 * @param array $row a ws_events row
 * @return array
 */
function ws_ai_pk_record_of($row)
{
    $all_day = ((int) $row['all_day'] === 1);
    $row['__start_date'] = date('Y-m-d', (int) $row['starts_at']);
    $row['__end_date'] = date('Y-m-d', (int) $row['ends_at']);
    $row['__start_time'] = $all_day ? '' : date('H:i', (int) $row['starts_at']);
    $row['__end_time'] = $all_day ? '' : date('H:i', (int) $row['ends_at']);
    $row['__people'] = array_map('intval', (array) db_values("SELECT user_id FROM ws_event_people WHERE event_id = '" . (int) $row['id'] . "' ORDER BY user_id"));

    return $row;
}

/**
 * The fields of a plan item change that say who it is for: people, a
 * department or the company, a visit's customer and the video call, the last
 * two once their columns are there. An address longer than the column is
 * refused by ws_event_save_check(), so it is not cut short here.
 *
 * @return array name => field of ws_change_types()
 */
function ws_ai_pk_who_fields()
{
    $fields = array(
        'scope'         => array('enum', array('people', 'department', 'company'), lang('Who'), 'scope'),
        'people'        => array('ids', 'person', lang('People'), '__people'),
        'department_id' => array('int', array(0, 2147483647), lang('Department'), 'department_id'),
    );

    if (ws_event_contacts_ready()) {
        $fields['contact_id'] = array('int', array(0, 2147483647), lang('Customer'), 'contact_id');
    }

    if (ws_meetings_ready()) {
        $fields['meeting_url'] = array('text', 2000, lang('Meeting link'), 'meeting_url');
    }

    return $fields;
}

/**
 * The values ws_event_save() keeps when they are not sent, so only a change
 * that names them sends them. Pure.
 *
 * @param array $values
 * @return array contact_id, meeting_url, each only when named
 */
function ws_ai_pk_plan_kept_apart($values)
{
    $sent = array();

    if (array_key_exists('contact_id', (array) $values)) {
        $sent['contact_id'] = (int) $values['contact_id'];
    }

    if (array_key_exists('meeting_url', (array) $values)) {
        $sent['meeting_url'] = (string) $values['meeting_url'];
    }

    return $sent;
}

/**
 * A plan item's scope, department and customer as the card, the decision and
 * the API print them; null for a value printed as any other. The customer is
 * named for each reader by ws_change_point_show(), so here only that there is
 * one.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_ai_pk_show($type, $name, $value)
{
    switch ($type . '.' . $name) {
        case 'plan_item.scope':
            $scopes = array('people' => lang('Chosen people'), 'department' => lang('A department'), 'company' => lang('The whole company'));

            return $scopes[(string) $value] ?? lang('(empty)');

        case 'plan_item.department_id':
            $department = ((int) $value > 0) ? ws_department((int) $value) : null;

            return $department ? (string) $department['name'] : (((int) $value > 0) ? '#' . (int) $value : lang('(empty)'));

        case 'plan_item.contact_id':
            return ((int) $value > 0) ? lang('A customer') : lang('(empty)');
    }

    return null;
}

/**
 * A plan item with a change laid over it, as ws_event_save() takes it. What
 * the change does not name stays as it is. A start moved
 * without an end keeps the item's length; a time given to a whole-day item
 * gives it times. Pure.
 *
 * @param array $record ws_ai_pk_record_of()
 * @param array $values kind, title, note, start_date, end_date, all_day, start_time, end_time,
 *                      and those of ws_ai_pk_who_fields()
 * @return array the data, or error (a field that is no time, or whole_day)
 */
function ws_ai_pk_plan_data($record, $values)
{
    $times = array();

    foreach (array('start_time', 'end_time') as $field) {
        $time = trim((string) ($values[$field] ?? ''));

        if ($time === '') {
            continue;
        }

        if (!preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
            return array('error' => $field);
        }

        $times[$field] = str_pad($time, 5, '0', STR_PAD_LEFT);
    }

    $kind = (string) (($values['kind'] ?? '') !== '' ? $values['kind'] : $record['kind']);
    $was_all_day = ((int) $record['all_day'] === 1);
    $all_day = array_key_exists('all_day', $values) ? !empty($values['all_day']) : ($was_all_day && empty($times));
    $all_day = $all_day || in_array($kind, array('leave', 'holiday'), true);

    if ($all_day && !empty($times)) {
        return array('error' => 'whole_day');
    }

    $start = array_key_exists('start_date', $values) ? (string) $values['start_date'] : (string) $record['__start_date'];
    $start_time = $all_day ? '' : ($times['start_time'] ?? (string) $record['__start_time']);
    $end_time = $all_day ? '' : ($times['end_time'] ?? (string) $record['__end_time']);

    // Counted on UTC's clock, where no day is shorter than another.
    $days = (int) round((strtotime($record['__end_date'] . ' UTC') - strtotime($record['__start_date'] . ' UTC')) / 86400);

    if (array_key_exists('end_date', $values)) {
        $end = ((string) $values['end_date'] !== '') ? (string) $values['end_date'] : $start;
    } else {
        // As many days as before; the day a night gave goes with the night.
        $end = ($start !== '') ? ws_plan_kept_end_day(array(
            'start'      => $record['__start_date'],
            'end'        => $record['__end_date'],
            'start_time' => (string) $record['__start_time'],
            'end_time'   => (string) $record['__end_time'],
        ), $start, $start_time, $end_time) : '';

        // The start's time moved alone: the length in hours is kept, an
        // hour for an item that had no times.
        if (isset($times['start_time']) && !isset($times['end_time']) && ($start !== '')) {
            $length = $was_all_day
                ? $days * 86400 + 3600
                : strtotime($record['__end_date'] . ' ' . $record['__end_time'] . ' UTC') - strtotime($record['__start_date'] . ' ' . $record['__start_time'] . ' UTC');
            $ends = strtotime($start . ' ' . $start_time . ' UTC') + $length;
            $end = gmdate('Y-m-d', $ends);
            $end_time = gmdate('H:i', $ends);
        }
    }

    return ws_ai_pk_plan_kept_apart($values) + array(
        'id'            => (int) $record['id'],
        'kind'          => $kind,
        'scope'         => (string) ($values['scope'] ?? $record['scope']),
        'department_id' => (int) ($values['department_id'] ?? $record['department_id']),
        'people'        => (array) ($values['people'] ?? $record['__people']),
        'title'         => (string) (array_key_exists('title', $values) ? $values['title'] : $record['title']),
        'note'          => (string) (array_key_exists('note', $values) ? $values['note'] : $record['note']),
        'start'         => $start,
        'end'           => $end,
        'all_day'       => $all_day ? 1 : 0,
        'start_time'    => $start_time,
        'end_time'      => $end_time,
    );
}

/**
 * Why ws_ai_pk_plan_data() made no data, in the person's words.
 *
 * @param string $error a field, or whole_day
 * @return string
 */
function ws_ai_pk_plan_refusal($error)
{
    return ((string) $error === 'whole_day')
        ? lang('A whole-day item takes no start or end time.')
        : lang(array('string' => '{var:1} is a time as HH:MM.', 'vars' => (string) $error));
}

/**
 * A status change's values as ws_person_status_save() takes them: clear is
 * no kind, a chosen time stands instead of an end. Pure.
 *
 * @param array $values kind, note, end, until
 * @return array
 */
function ws_ai_pk_status_request($values)
{
    $kind = (string) ($values['kind'] ?? '');

    if ($kind === 'clear') {
        return array('kind' => '');
    }

    $request = array('kind' => $kind, 'note' => (string) ($values['note'] ?? ''));

    if ((string) ($values['until'] ?? '') !== '') {
        return $request + array('end' => 'at', 'until' => (string) $values['until']);
    }

    return $request + array('end' => (string) ($values['end'] ?? ''));
}

/**
 * A quiet hours change's values as ws_quiet_hours_save() takes them; null
 * when hours is neither a range of two different times nor "off". Pure.
 *
 * @param array      $values  hours, off_days
 * @param array|null $current ws_quiet_hours_get(): off_days is kept from it
 * @return array|null start, end, off_days
 */
function ws_ai_pk_quiet_request($values, $current = null)
{
    $hours = strtolower(trim((string) ($values['hours'] ?? '')));

    if ($hours === 'off') {
        return array('start' => '', 'end' => '', 'off_days' => 0);
    }

    $time = '((?:[01]?[0-9]|2[0-3]):[0-5][0-9])';

    if (!preg_match('/^' . $time . '\s*[-–]\s*' . $time . '$/u', $hours, $match)) {
        return null;
    }

    $start = str_pad($match[1], 5, '0', STR_PAD_LEFT);
    $end = str_pad($match[2], 5, '0', STR_PAD_LEFT);

    if ($start === $end) {
        return null;
    }

    $off_days = array_key_exists('off_days', (array) $values) ? !empty($values['off_days']) : !empty($current['off_days']);

    return array('start' => $start, 'end' => $end, 'off_days' => $off_days ? 1 : 0);
}

/* ---------------------------------------------------------------------------
   The checks and the writers (ws_change_write())
   --------------------------------------------------------------------------- */

/**
 * Why the person may not apply a change of these kinds: the check the Site
 * API's route makes, with their rights. Asked when a plan item's change is
 * proposed, and by each writer before it writes.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @return string why not, or ''
 */
function ws_ai_pk_check($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;

    switch ((string) $type) {
        case 'plan_item':
            if (empty($viewer['member']) || !is_array($record) || !ws_can_edit_event($viewer, $record)) {
                return lang('You cannot change this item.');
            }

            if ($action === 'delete') {
                return '';
            }

            $data = ws_ai_pk_plan_data($record, $values);

            if (isset($data['error'])) {
                return ws_ai_pk_plan_refusal($data['error']);
            }

            $checked = ws_event_save_check($viewer, $data);

            return $checked['ok'] ? '' : (string) $checked['error'];

        case 'own_status':
            $checked = ws_person_status_save_check($viewer, ws_ai_pk_status_request($values));

            return $checked['ok'] ? '' : (string) $checked['error'];

        case 'own_quiet_hours':
            $request = ws_ai_pk_quiet_request($values, ws_quiet_hours_get((int) ($viewer['id'] ?? 0)));

            if ($request === null) {
                return lang('Write the quiet hours as 22:00-07:00, or off.');
            }

            $checked = pg_quiet_hours_save_check($viewer, $request);

            return $checked['ok'] ? '' : (string) $checked['error'];
    }

    return '';
}

/**
 * Marks the plan items a read gave as known to propose_change
 * (ws_ai_seen_record()), what a task's parts gave (ws_ai_tk_seen()) and a
 * board's (ws_ai_bk_seen()).
 *
 * @param array $state  the conversation, by reference
 * @param array $answer ws_ai_module_reads_read()
 * @return array the answer, unchanged
 */
function ws_ai_pk_seen(&$state, $answer)
{
    if (function_exists('ws_ai_tk_seen')) {
        ws_ai_tk_seen($state, $answer);
    }

    if (function_exists('ws_ai_bk_seen')) {
        ws_ai_bk_seen($state, $answer);
    }

    if ((string) ($answer['kind'] ?? '') === 'plan_items') {
        $read = (array) ($answer['read'] ?? array());

        foreach (isset($read['data']) ? (array) $read['data'] : array($read) as $item) {
            ws_ai_seen_record($state, 'plan_item', (int) ($item['id'] ?? 0));
        }
    }

    return $answer;
}

/**
 * An applied change's items as Undo needs them: what each named field holds
 * after the write, and every other field the write moved with it (the people
 * of an item now for the company, the customer of a visit now a meeting).
 * Pure.
 *
 * @param array      $fields the kind's fields
 * @param array      $items  the change's {name, from, to}
 * @param array|null $before the record before the write, null for a new item
 * @param array      $after  the record after it
 * @return array the items
 */
function ws_ai_pk_plan_kept($fields, $items, $before, $after)
{
    $named = array();

    foreach ($items as $at => $item) {
        $name = (string) ($item['name'] ?? '');

        if (isset($fields[$name])) {
            $named[$name] = true;
            $items[$at]['to'] = ws_change_current_value($fields[$name], $after);
        }
    }

    foreach (($before === null) ? array() : $fields as $name => $field) {
        $from = ws_change_current_value($field, $before);
        $to = ws_change_current_value($field, $after);

        if (!isset($named[$name]) && ($from !== $to)) {
            $items[] = array('name' => $name, 'from' => $from, 'to' => $to);
        }
    }

    return $items;
}

/**
 * Writes ws_ai_pk_plan_kept() into the proposal being applied
 * (ws_assist_up_in_hand()). A flow, a bulk change and an Undo have none in
 * hand.
 *
 * @param array|null $before the record before the write, null for a new item
 * @param int        $id     ws_events
 * @return void
 */
function ws_ai_pk_plan_keep($before, $id)
{
    $change = function_exists('ws_assist_up_in_hand') ? ws_assist_up_in_hand() : array();
    $items = json_decode((string) ($change['fields'] ?? ''), true);

    if (((string) ($change['record_type'] ?? '') !== 'plan_item') || !is_array($items)) {
        return;
    }

    $after = ws_change_record('plan_item', (int) $id);

    if (!is_array($after)) {
        return;
    }

    $kept = ws_ai_pk_plan_kept(ws_change_types()['plan_item']['fields'], $items, $before, $after);

    if ($kept !== $items) {
        db("UPDATE ws_ai_changes SET fields = '" . e(json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "' WHERE id = '" . (int) $change['id'] . "'");
    }
}

/**
 * A plan item changed or deleted, as the person who applies it.
 *
 * @return array ok, error, id (the item)
 */
function ws_ai_pk_plan_write($viewer, $action, $record, $values)
{
    $refusal = ws_ai_pk_check($viewer, 'plan_item', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $done = ($action === 'delete')
        ? ws_event_delete($viewer, (int) $record['id'])
        : ws_event_save($viewer, ws_ai_pk_plan_data($record, (array) $values));

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => (string) $done['error'], 'id' => 0);
    }

    if ($action !== 'delete') {
        ws_ai_pk_plan_keep($record, (int) $record['id']);
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

/**
 * The status of the person who applies it, from a card of their own talk.
 *
 * @return array ok, error, id (the person)
 */
function ws_change_write_own_status($viewer, $action, $record, $values)
{
    $refusal = ws_ai_pk_applied_in_talk($viewer)
        ? ws_ai_pk_check($viewer, 'own_status', $action, $record, $values)
        : lang('Your status and quiet hours are changed only from your own talk with the assistant.');

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $done = ws_person_status_save($viewer, ws_ai_pk_status_request((array) $values));

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => 0)
        : array('ok' => true, 'error' => '', 'id' => (int) $viewer['id']);
}

/**
 * The quiet hours of the person who applies it, from a card of their own
 * talk.
 *
 * @return array ok, error, id (the person)
 */
function ws_change_write_own_quiet_hours($viewer, $action, $record, $values)
{
    $refusal = ws_ai_pk_applied_in_talk($viewer)
        ? ws_ai_pk_check($viewer, 'own_quiet_hours', $action, $record, $values)
        : lang('Your status and quiet hours are changed only from your own talk with the assistant.');

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $done = ws_quiet_hours_save($viewer, ws_ai_pk_quiet_request((array) $values, ws_quiet_hours_get((int) $viewer['id'])));

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => 0)
        : array('ok' => true, 'error' => '', 'id' => (int) $viewer['id']);
}
