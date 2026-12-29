<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the plan and the asker's own settings Pinegrap AI proposes as
 * change kinds of ws_change_types(): an item of the planning board changed
 * or deleted (kind plan_item, whose create is in ai_ws_kinds.php), the
 * asker's own status and quiet hours (own_status, own_quiet_hours), and a
 * plan of their My calendar with its roadmap (own_plan). Each is applied by
 * the person who asked, through the functions the Site API's routes call.
 * The own kinds are proposed only in the asker's own talk with an
 * assistant and written only from a card of that talk, for its person
 * alone; a plan only in the talk with Pinegrap AI, while "Read my plans" is
 * on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_list.php');

/**
 * The permissions of the application the own kinds are proposed under:
 * those of POST /workspace/status and /workspace/quiet-hours; a plan's
 * route answers no application, so its kind asks for the same. Pure.
 *
 * @return array kind => scopes (string[]), fields (field => string[])
 */
function ws_ai_pk_scopes()
{
    $workspace = array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array());

    return array(
        'own_status'      => $workspace,
        'own_quiet_hours' => $workspace,
        'own_plan'        => $workspace,
    );
}

/**
 * The kinds this file adds to ws_change_types() (through ws_ai_wk_kinds()),
 * where their columns are there. A status and quiet hours are a create with
 * no id, so no proposal can name another person or show what somebody else
 * has set; a plan's id is one read_my_plans gave, and is asked for its owner
 * again (ws_change_allowed()).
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
            'area'     => 'own', 'hint' => 'busy, out',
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
            'area'     => 'own', 'hint' => 'no notifications',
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

    if (function_exists('ws_personal_plans_ready') && ws_personal_plans_ready()) {
        $kinds['own_plan'] = array(
            'label'    => lang('Your plan'),
            'area'     => 'own', 'hint' => 'repeating, with steps',
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['own_plan']['scopes'][0],
            'table'    => ws_personal_plan_table(),
            'key'      => 'id',
            'actions'  => array('create', 'update'),
            'required' => array('title'),
            'names'    => array('title'),
            'fields'   => ws_ai_pk_own_plan_fields(),
            'guide'    => 'A plan on the person\'s own My calendar, never a team item (plan_item). Only in their own talk with Pinegrap AI, while "Read my plans" is on there; anywhere else propose nothing and say so. '
                . 'A create needs title and start_date, and start_time (with no end_time it lasts an hour) or all_day; times are HH:MM. An update names only what changes, the rest stays; its id comes from read_my_plans. '
                . 'A repeating plan changes as the whole series: repeat, repeat_every, and repeat_until or repeat_count for its end; one time alone is changed on My calendar. '
                . 'steps is the whole roadmap as a JSON list of {id, title, day, done}, day YYYY-MM-DD or empty: keep the id read_my_plans gave of each step that stays, give a new one none; a step left out is removed. A repeating plan takes no steps. '
                . 'A step is made a task by the person, with "Make a task" on the plan. A plan is deleted by the person on My calendar',
        );
    }

    return $kinds;
}

/**
 * The fields of a person's own plan: its days, times and repeat as
 * ws_ai_pk_own_plan_record() reads them, its roadmap as one list.
 *
 * @return array name => field of ws_change_types()
 */
function ws_ai_pk_own_plan_fields()
{
    $fields = array(
        'title'      => array('text', 255, lang('Title'), 'title'),
        'start_date' => array('date', 0, lang('Start date'), '__start_date'),
        'end_date'   => array('date', 0, lang('End date'), '__end_date'),
        'all_day'    => array('bool', 0, lang('All day'), 'all_day'),
        'start_time' => array('text', 5, lang('Start time'), '__start_time'),
        'end_time'   => array('text', 5, lang('End time'), '__end_time'),
        'note'       => array('long', WS_PERSONAL_PLAN_NOTE_MAX, lang('Note'), 'note'),
    );

    if (ws_personal_plan_repeat_ready()) {
        $fields += array(
            'repeat'       => array('enum', array_merge(array('none'), ws_personal_plan_repeat_frequencies()), lang('Repeat'), '__repeat'),
            'repeat_every' => array('int', array(1, WS_PERSONAL_PLAN_REPEAT_INTERVAL_MAX), lang('Repeat every'), '__repeat_every'),
            'repeat_until' => array('date', 0, lang('Repeat until'), '__repeat_until'),
            'repeat_count' => array('int', array(0, WS_PERSONAL_PLAN_REPEAT_COUNT_MAX), lang('Number of times'), '__repeat_count'),
        );
    }

    return $fields + array('steps' => array('objects', array(WS_PERSONAL_PLAN_STEP_MAX, 20000), lang('Steps'), '__steps'));
}

/* ---------------------------------------------------------------------------
   Where the own kinds may be proposed and applied
   --------------------------------------------------------------------------- */

/**
 * Why an own kind may not be proposed or applied in this channel: '' in the
 * person's own talk with an assistant, for a plan only with Pinegrap AI, as
 * no other assistant is given what a plan says; and '' for every other kind.
 * Pure.
 *
 * @param string     $type
 * @param array|null $channel
 * @param int        $user_id
 * @return string
 */
function ws_ai_pk_talk_refusal($type, $channel, $user_id)
{
    if (!in_array((string) $type, ws_ai_pk_own_kinds(), true)) {
        return '';
    }

    $own = ws_ai_pk_own_talk($channel, $user_id);

    if ((string) $type === 'own_plan') {
        return ($own && ((string) ($channel['assistant'] ?? '') === 'ai')) ? '' : lang('A person\'s own plans are changed only in their own talk with Pinegrap AI.');
    }

    return $own ? '' : lang('A person\'s own status and quiet hours are changed only in their own talk with the assistant.');
}

/**
 * Why an own kind may not be proposed for this request: '' in
 * their own talk (not a note's, a task's or a flow job's request), for a
 * plan while "Read my plans" is on for the request, and for every other kind.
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

    $refusal = ws_ai_pk_talk_refusal($type, $channel, (int) ($row['requested_by'] ?? 0));

    if ((string) $type === 'own_plan') {
        if (($refusal !== '') && function_exists('ws_model_running') && ws_model_running()) {
            return ws_ai_own_plans_rule();
        }

        if ($refusal !== '') {
            return 'A person\'s own plans are changed only in their own talk with Pinegrap AI. Propose nothing here: tell the person to ask there, or to change the plan on My calendar.';
        }

        return ws_ai_own_plans_offered($row, ws_ai_viewer((int) ($row['requested_by'] ?? 0))) ? ''
            : 'A plan is proposed only while "Read my plans" is on. Propose nothing: tell the person to turn it on in this talk\'s head menu and ask again, or to change the plan on My calendar.';
    }

    if ($refusal === '') {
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
 * @param array  $viewer
 * @param string $type   the own kind written
 * @return bool
 */
function ws_ai_pk_applied_in_talk($viewer, $type = 'own_status')
{
    $change = function_exists('ws_assist_up_in_hand') ? ws_assist_up_in_hand() : array();
    $me = (int) ($viewer['id'] ?? 0);

    if (((int) ($change['channel_id'] ?? 0) <= 0) || ((int) ($change['requested_by'] ?? 0) !== $me)) {
        return false;
    }

    return ws_ai_pk_talk_refusal($type, ws_channel((int) $change['channel_id']), $me) === '';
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
 * What ws_change_record() adds to a person's own plan: its days, times and
 * repeat as the change's fields hold them, and its roadmap as the owner
 * reads it. The rows are asked for only after ws_change_allowed().
 *
 * @param array $row a plan's row
 * @return array
 */
function ws_ai_pk_own_plan_record($row)
{
    $plan = ws_personal_plan_present($row);
    $viewer = ws_ai_viewer((int) $row['user_id']);
    $state = $viewer ? (array) (ws_personal_plan_roadmap($viewer, (int) $row['id'])['steps'] ?? array()) : array();

    return ws_ai_pk_own_plan_laid($row, $plan, ws_personal_plan_steps_kept($state, $state));
}

/**
 * A plan's row with the columns its change's fields read. Pure.
 *
 * @param array   $row
 * @param array   $plan  ws_personal_plan_present()
 * @param array[] $steps ws_personal_plan_steps_kept()
 * @return array
 */
function ws_ai_pk_own_plan_laid($row, $plan, $steps)
{
    return array_merge($row, array(
        '__start_date'   => (string) $plan['start'],
        '__end_date'     => (string) $plan['end'],
        '__start_time'   => (string) $plan['start_time'],
        '__end_time'     => (string) $plan['end_time'],
        '__repeat'       => (($plan['repeat'] ?? '') === '') ? 'none' : (string) $plan['repeat'],
        '__repeat_every' => (int) ($plan['repeat_every'] ?? 1),
        // The last day is there for a count too, whose end it follows.
        '__repeat_until' => (($plan['repeat_end'] ?? '') === 'until') ? (string) $plan['repeat_until'] : '',
        '__repeat_count' => (int) ($plan['repeat_count'] ?? 0),
        '__steps'        => array_values($steps),
    ));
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
        case 'form.contact_id':
            return ((int) $value > 0) ? lang('A customer') : lang('(empty)');

        case 'own_plan.repeat':
            $repeats = array('daily' => lang('Every day'), 'weekly' => lang('Every week'), 'monthly' => lang('Every month'), 'yearly' => lang('Every year'));

            return $repeats[(string) $value] ?? lang('Does not repeat');

        case 'own_plan.repeat_count':
            return ((int) $value > 0) ? (string) (int) $value : lang('(empty)');

        case 'own_plan.steps':
            $text = implode('; ', array_map('ws_ai_pk_step_text', array_filter((array) $value, 'is_array')));

            return ($text === '') ? lang('(empty)') : $text;
    }

    return null;
}

/**
 * A step in one line: its title, its day and whether it is done.
 *
 * @param array $step
 * @return string
 */
function ws_ai_pk_step_text($step)
{
    return implode(' · ', array_filter(array(
        (string) ($step['title'] ?? ''),
        ws_customer_date_text((string) ($step['day'] ?? '')),
        !empty($step['done']) ? lang('Done') : '',
    ), 'strlen'));
}

/**
 * Whether a change's field is a plan's roadmap, drawn a row a step. Pure.
 *
 * @param string $type
 * @param string $field
 * @return bool
 */
function ws_ai_pk_is_roadmap($type, $field)
{
    return ((string) $type === 'own_plan') && ((string) $field === 'steps');
}

/**
 * A roadmap's rows on the card (ws_changes_map()), one a step: what stands,
 * a changed step's old line and new one, a step added, and one removed.
 *
 * @param array[] $from   the steps before, none for a new plan
 * @param array[] $to     the steps after
 * @param string  $action create | update
 * @return array[] label, from, to, html, and stands on a step left as it is
 */
function ws_ai_pk_step_rows($from, $to, $action)
{
    $from = array_values(array_filter((array) $from, 'is_array'));
    $to = array_values(array_filter((array) $to, 'is_array'));
    $old = array_column($from, null, 'id');
    $rows = array();

    foreach ($to as $number => $step) {
        $was = $old[(int) ($step['id'] ?? 0)] ?? null;
        $text = ws_ai_pk_step_text($step);
        $before = $was ? ws_ai_pk_step_text($was) : '';

        $row = array(
            'label' => (((string) $action === 'update') && !$was) ? lang('New step') : lang(array('string' => 'Step {var:1}', 'vars' => $number + 1)),
            'from'  => ($before === $text) ? '' : $before,
            'to'    => $text,
            'html'  => '',
        );

        // A step that stays as it is: "Compare" shows it on both sides.
        $rows[] = ($before === $text) ? $row + array('stands' => true) : $row;
    }

    $kept = array_column($to, 'id');

    foreach ($from as $step) {
        if (!in_array($step['id'] ?? 0, $kept, true)) {
            $rows[] = array('label' => lang('Removed step'), 'from' => ws_ai_pk_step_text($step), 'to' => '', 'html' => '');
        }
    }

    return $rows;
}

/**
 * The fields of a plan's change as they are kept: the roadmap laid over the
 * one the plan has, so the card shows every step whole and the change is
 * compared with what was read. Steps that are refused stay as they were
 * sent, and ws_change_check() says why.
 *
 * @param array $fields field => value
 * @param int   $plan_id 0 for a new plan
 * @param int   $asker_id
 * @return array
 */
function ws_ai_pk_own_plan_sent($fields, $plan_id, $asker_id)
{
    if (!array_key_exists('steps', (array) $fields)) {
        return (array) $fields;
    }

    $sent = is_string($fields['steps']) ? ((trim($fields['steps']) === '') ? array() : json_decode($fields['steps'], true)) : $fields['steps'];

    // No list: the change's own reading refuses it.
    if (!is_array($sent)) {
        return $fields;
    }

    $viewer = ((int) $plan_id > 0) ? ws_ai_viewer((int) $asker_id) : null;
    $laid = ws_personal_plan_steps_laid($sent, $viewer ? (array) (ws_personal_plan_roadmap($viewer, (int) $plan_id)['steps'] ?? array()) : array());

    if (!isset($laid['error'])) {
        $fields['steps'] = $laid['steps'];
    }

    return $fields;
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
 * A person's own plan with a change laid over it, as
 * ws_personal_plan_write() takes it: the days and times by
 * ws_ai_pk_plan_data(), the repeat by ws_ai_pk_own_plan_repeat(); the
 * reminder and who may see the plan stay as they are, a new plan has none
 * and is for its owner alone. Pure.
 *
 * @param array|null $record  ws_ai_pk_own_plan_record(), null for a new plan
 * @param array      $values  field => value (ws_ai_pk_own_plan_fields())
 * @param array      $current ws_personal_plan_for_reader() for the owner
 * @return array the data, or error (the person's words)
 */
function ws_ai_pk_own_plan_data($record, $values, $current = array())
{
    $values = (array) $values;

    if ($record === null) {
        $day = (string) ($values['start_date'] ?? '');
        $record = array('id' => 0, 'title' => '', 'note' => '', 'all_day' => 1, '__start_date' => $day, '__end_date' => $day, '__start_time' => '', '__end_time' => '');
        // With neither a time nor all_day the save asks for the time.
        $values += array('all_day' => false);
    }

    $data = ws_ai_pk_plan_data($record + array('kind' => 'plan', 'scope' => '', 'department_id' => 0, '__people' => array()), $values);

    if (isset($data['error'])) {
        return array('error' => ws_ai_pk_plan_refusal($data['error']));
    }

    // The save would take an empty end for an hour after the start and drop
    // the last day.
    if (empty($data['all_day']) && ($data['end_time'] === '') && ($data['start_time'] !== '') && ($data['end'] !== $data['start'])) {
        return array('error' => ws_ai_pk_plan_refusal('end_time'));
    }

    $repeat = ws_ai_pk_own_plan_repeat($record, $values);

    if (isset($repeat['error'])) {
        return $repeat;
    }

    return array_intersect_key($data, array_flip(array('title', 'note', 'start', 'end', 'start_time', 'end_time'))) + $repeat + array(
        'all_day'    => $data['all_day'] ? '1' : '',
        'remind'     => (string) ($current['remind'] ?? ''),
        'visibility' => (string) ($current['visibility'] ?? 'me'),
        'people'     => array_values(array_map('intval', (array) ($current['people'] ?? array()))),
    );
}

/**
 * The repeat a change names, as ws_personal_plan_repeat_clean() takes it;
 * nothing where the change names none, so the plan keeps its rule. A last
 * day and a number of times each take the other's place. Pure.
 *
 * @param array $record
 * @param array $values
 * @return array repeat, repeat_every, repeat_end, repeat_until, repeat_count; or none; or error
 */
function ws_ai_pk_own_plan_repeat($record, $values)
{
    $named = array_intersect_key((array) $values, array_flip(array('repeat', 'repeat_every', 'repeat_until', 'repeat_count')));

    if (empty($named)) {
        return array();
    }

    $repeat = (string) ($named['repeat'] ?? ($record['__repeat'] ?? 'none'));
    $until = (string) ($named['repeat_until'] ?? '');
    $count = (int) ($named['repeat_count'] ?? 0);

    if (($repeat === '') || ($repeat === 'none')) {
        // An end or a step alone does not say how often.
        if (!isset($named['repeat']) && (($until !== '') || ($count > 0) || ((int) ($named['repeat_every'] ?? 1) > 1))) {
            return array('error' => lang('Choose how the plan repeats.'));
        }

        return array('repeat' => '');
    }

    if (($until !== '') && ($count > 0)) {
        return array('error' => lang('Give the last day of the repeat or the number of times, not both.'));
    }

    if (!array_key_exists('repeat_until', $named) && ($count === 0)) {
        $until = (string) ($record['__repeat_until'] ?? '');
    }

    if (!array_key_exists('repeat_count', $named) && ($until === '')) {
        $count = (int) ($record['__repeat_count'] ?? 0);
    }

    return array(
        'repeat'       => $repeat,
        'repeat_every' => (string) (int) ($named['repeat_every'] ?? ($record['__repeat_every'] ?? 1)),
        'repeat_end'   => ($until !== '') ? 'until' : (($count > 0) ? 'count' : 'never'),
        'repeat_until' => $until,
        'repeat_count' => ($count > 0) ? (string) $count : '',
    );
}

/**
 * ws_ai_pk_own_plan_data() for a plan as it stands, with the reminder and
 * the readers it has.
 *
 * @param array      $viewer
 * @param array|null $record
 * @param array      $values
 * @return array
 */
function ws_ai_pk_own_plan_now($viewer, $record, $values)
{
    $current = is_array($record) ? ws_personal_plan_for_reader((int) $viewer['id'], $record) : array();

    return ws_ai_pk_own_plan_data(is_array($record) ? $record : null, $values, $current);
}

/**
 * What an assistant sent for a new plan item or for the person's own status,
 * as its card shows it: exactly what the save will write.
 *
 * @param array  $asker
 * @param string $type
 * @param string $action
 * @param array  $fields field => value, not yet cleaned
 * @return array error, fields
 */
function ws_ai_pk_sent($asker, $type, $action, $fields)
{
    if ((string) $action !== 'create') {
        return array('error' => '', 'fields' => $fields);
    }

    if ((string) $type === 'plan_item') {
        return ws_ai_pk_plan_sent($fields);
    }

    $zone = is_string($fields['until'] ?? null)
        ? ws_person_status_zone_name((string) db_value("SELECT timezone FROM user WHERE user_id = '" . (int) ($asker['id'] ?? 0) . "'"))
        : '';

    return array('error' => '', 'fields' => ws_ai_pk_status_sent($fields, $zone));
}

/**
 * A new plan item's fields: a time on a whole-day item, which the save would
 * drop, is refused as on a change of one; an item with no start time shows
 * the hour ws_event_save_check() gives it. Pure.
 *
 * @param array $fields
 * @return array error, fields
 */
function ws_ai_pk_plan_sent($fields)
{
    $named = function ($field) use ($fields) {
        return is_scalar($fields[$field] ?? null) && (trim((string) $fields[$field]) !== '');
    };
    $all_day = filter_var($fields['all_day'] ?? false, FILTER_VALIDATE_BOOLEAN) || in_array($fields['kind'] ?? '', array('leave', 'holiday'), true);

    if ($all_day) {
        return array('error' => ($named('start_time') || $named('end_time')) ? ws_ai_pk_plan_refusal('whole_day') : '', 'fields' => $fields);
    }

    // The empty item keeps its own refusal.
    if (!empty($fields) && !$named('start_time')) {
        $fields['start_time'] = '09:00';
    }

    return array('error' => '', 'fields' => $fields);
}

/**
 * A new status's fields: a moment with an offset, as the reading tools tell
 * one, on the person's own clock, which is how the save reads it; a chosen
 * time leaves no other end, and a cleared status nothing beside it. Pure.
 *
 * @param array  $fields
 * @param string $zone the person's
 * @return array
 */
function ws_ai_pk_status_sent($fields, $zone)
{
    if (($fields['kind'] ?? '') === 'clear') {
        return array('kind' => 'clear');
    }

    $until = trim(is_string($fields['until'] ?? null) ? $fields['until'] : '');

    if ($until === '') {
        return $fields;
    }

    unset($fields['end']);

    if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/i', $until)) {
        try {
            $fields['until'] = (new DateTime($until))->setTimezone(pg_timezone_object($zone))->format('Y-m-d H:i:s');
        } catch (Exception $exception) {
            // Left as it is: the check of the field refuses it.
            return $fields;
        }
    }

    return $fields;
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

        case 'own_plan':
            if (!ws_change_allowed($viewer, 'own_plan', is_array($record) ? (int) $record['id'] : 0)) {
                return lang('This plan cannot be found.');
            }

            if ($action === 'delete') {
                return '';
            }

            $data = ws_ai_pk_own_plan_now($viewer, $record, $values);

            return isset($data['error']) ? (string) $data['error']
                : ws_personal_plan_write_check($viewer, $data, is_array($record) ? $record : null, $values['steps'] ?? null);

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
 * Marks the plan items and the makes a read gave as known to propose_change
 * (ws_ai_seen_record()), what a task's parts gave (ws_ai_tk_seen()) and a
 * board's (ws_ai_bk_seen()). Rows of a kind with a tag are marked by it
 * (ws_ai_rt_seen()).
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

    ws_ai_tw_seen($state, (array) $answer);

    $type = array('plan_items' => 'plan_item', 'makes' => 'erp_make')[(string) ($answer['kind'] ?? '')] ?? '';

    if ($type !== '') {
        // A list's rows, or the one record read by its id.
        $read = (array) ($answer['read'] ?? array());
        $rows = isset($read['data']) ? (array) $read['data'] : array($read);

        foreach (isset($rows['id']) ? array($rows) : $rows as $row) {
            ws_ai_seen_record($state, $type, is_array($row) ? (int) ($row['id'] ?? 0) : 0);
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
 * @param int        $id     the item or the plan
 * @param string     $type   plan_item | own_plan
 * @return void
 */
function ws_ai_pk_plan_keep($before, $id, $type = 'plan_item')
{
    $change = function_exists('ws_assist_up_in_hand') ? ws_assist_up_in_hand() : array();
    $items = json_decode((string) ($change['fields'] ?? ''), true);

    if (((string) ($change['record_type'] ?? '') !== (string) $type) || !is_array($items)) {
        return;
    }

    $after = ws_change_record($type, (int) $id);

    if (!is_array($after)) {
        return;
    }

    $kept = ws_ai_pk_plan_kept(ws_change_types()[$type]['fields'], $items, $before, $after);

    if ($kept !== $items) {
        db("UPDATE ws_ai_changes SET fields = '" . e(json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "' WHERE id = '" . (int) $change['id'] . "'");
    }
}

/**
 * The bookings a leave or a holiday just written falls on, for the person who
 * applies it (ws_change_apply()): never part of notice, which the channel's
 * decision repeats to people who may not see bookings.
 *
 * @param array $viewer
 * @param int   $event_id
 * @return array|null ws_leave_bookings_saved()
 */
function ws_ai_pk_plan_bookings($viewer, $event_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/leave_bookings.php');

    // Applied through the API, the key has to hold bookings:read as well.
    $scopes = (function_exists('api_current_app') && api_current_app()) ? api_current_scopes() : null;

    return ws_leave_bookings_saved($event_id, $viewer, $scopes);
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

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id'], 'bookings' => ($action !== 'delete') ? ws_ai_pk_plan_bookings($viewer, (int) $record['id']) : null);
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

/**
 * A plan of the person who applies it, added or changed with its roadmap,
 * from a card of their own talk with Pinegrap AI.
 *
 * @return array ok, error, id (the plan)
 */
function ws_change_write_own_plan($viewer, $action, $record, $values)
{
    if (!ws_ai_pk_applied_in_talk($viewer, 'own_plan') || !in_array($action, array('create', 'update'), true)) {
        return array('ok' => false, 'error' => lang('A person\'s own plans are changed only in their own talk with Pinegrap AI.'), 'id' => 0);
    }

    $done = ws_ai_pk_own_plan_put($viewer, ($action === 'update') ? $record : null, (array) $values);

    if ($done['ok']) {
        ws_ai_pk_plan_keep(($action === 'update') ? $record : null, $done['id'], 'own_plan');
    }

    return $done;
}

/**
 * Lays a change's values over a plan and saves both parts of it.
 *
 * @param array      $viewer
 * @param array|null $record null for a new plan
 * @param array      $values
 * @return array ok, error, id
 */
function ws_ai_pk_own_plan_put($viewer, $record, $values)
{
    $refusal = ws_ai_pk_check($viewer, 'own_plan', is_array($record) ? 'update' : 'create', $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $done = ws_personal_plan_write($viewer, ws_ai_pk_own_plan_now($viewer, $record, $values), is_array($record) ? (int) $record['id'] : 0, $values['steps'] ?? null);

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => 0)
        : array('ok' => true, 'error' => '', 'id' => (int) $done['plan']['id']);
}

/**
 * Undo of a plan's change (ws_agent_change_undo()), by the plan's owner: a
 * new plan goes, a changed one has its values and its steps back. A removed
 * step comes back as a new one, tied to its task again where the person may
 * still see that task.
 *
 * @param array      $viewer
 * @param string     $action delete (of a new plan) | update
 * @param array|null $record the plan now
 * @param array      $values field => the value put back
 * @return array ok, error, id
 */
function ws_ai_pk_own_plan_back($viewer, $action, $record, $values)
{
    if (!is_array($record)) {
        return array('ok' => false, 'error' => lang('This plan cannot be found.'), 'id' => 0);
    }

    if ($action === 'delete') {
        $done = ws_personal_plan_delete($viewer, (int) $record['id']);

        return array('ok' => !empty($done['ok']), 'error' => (string) ($done['error'] ?? ''), 'id' => (int) $record['id']);
    }

    $done = ws_ai_pk_own_plan_put($viewer, $record, (array) $values);

    if (!$done['ok'] || !isset($values['steps'])) {
        return $done;
    }

    $now = (array) (ws_personal_plan_roadmap($viewer, $done['id'])['steps'] ?? array());

    // Saved in the order they stand in the list.
    foreach (array_values((array) $values['steps']) as $at => $step) {
        if (((int) ($step['task_id'] ?? 0) > 0) && isset($now[$at]) && ((int) $now[$at]['task_id'] === 0) && ($now[$at]['title'] === $step['title'])) {
            ws_personal_plan_step_task($viewer, $done['id'], (int) $now[$at]['id'], (int) $step['task_id']);
        }
    }

    return $done;
}
