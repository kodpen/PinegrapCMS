<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an assistant proposes on a channel's board as change
 * kinds of ws_change_types(): its columns, its task fields and a Trello
 * board brought in as a new channel. Each is applied by the person who
 * asked, with the right the Board tab, the Task fields window and the New
 * channel window ask, through the functions they call, checked when it is
 * proposed and again when it is applied. What goes with a deletion, and how
 * much an import makes, is on the card before the press.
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
 * The permissions of the application the kinds are proposed under: those of
 * the routes that write the same (/workspace/channels/{id}/columns,
 * …/task-fields, /workspace/board-imports). Pure.
 *
 * @return array kind => scopes (string[]), fields (field => string[])
 */
function ws_ai_bk_scopes()
{
    return array_fill_keys(array('board_column', 'board_statuses', 'board_field', 'board_import'),
        array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array()));
}

/**
 * The kinds this file adds to ws_change_types() (through ws_ai_wk_kinds()),
 * each only where its tables are there. A field no proposal gives (heir,
 * tasks, brief) is written by the server: what a deletion takes with it and
 * what an import makes, compared again at the press.
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_bk_kinds()
{
    $id = array(1, 2147483647);
    $channel = array('int', $id, lang('Channel'), '');
    $kinds = array();

    if (ws_channel_stages_ready()) {
        $kinds['board_column'] = array(
            'label'             => lang('Board column'),
            'right'             => '',
            'tag'               => '',
            'scope'             => 'workspace:read',
            'table'             => 'ws_channel_stages',
            'actions'           => array('create', 'update', 'delete'),
            'required'          => array('name'),
            'names'             => array('name'),
            'create_reversible' => true,
            'fields'            => array(
                'name'       => array('text', WS_CHANNEL_STAGE_NAME_MAX, lang('Name'), 'name'),
                'tone'       => array('enum', ws_channel_stage_tones(), lang('Color'), 'tone'),
                'work_limit' => array('int', array(0, WS_CHANNEL_STAGE_LIMIT_MAX), lang('Work limit'), 'work_limit'),
                'move'       => array('enum', array('left', 'right'), lang('Place'), ''),
                'heir'       => array('text', WS_CHANNEL_STAGE_NAME_MAX, lang('Its tasks go to'), '__heir'),
            ),
            'create'            => array(
                'channel_id' => $channel,
                'status'     => array('enum', array_keys(ws_task_statuses()), lang('Status'), ''),
            ),
            'guide'             => 'A column of a channel\'s Board tab: id is one read_module board_parts gave, with id above 0. A new one takes channel_id, name and status (todo, doing, waiting, done; cancelled keeps one column) and stands after the last column of its status. move left or right is one place among the columns of its status. work_limit 0 is none. delete hands its tasks to the column beside it; the last column of a status stays. heir is never given',
        );

        // A board that made no column of its own has five without an id.
        $fields = array();

        foreach (ws_task_statuses() as $status => $label) {
            $fields[$status] = array('text', WS_CHANNEL_STAGE_NAME_MAX, $label, '__' . $status);
            $fields[$status . '_tone'] = array('enum', ws_channel_stage_tones(), $label . ' · ' . lang('Color'), '__' . $status . '_tone');

            if (ws_channel_stage_takes_limit($status)) {
                $fields[$status . '_limit'] = array('int', array(0, WS_CHANNEL_STAGE_LIMIT_MAX), $label . ' · ' . lang('Work limit'), '__' . $status . '_limit');
            }
        }

        $kinds['board_statuses'] = array(
            'label'   => lang('Board columns'),
            'right'   => '',
            'tag'     => 'channel',
            'scope'   => 'workspace:read',
            'table'   => 'ws_channels',
            'actions' => array('update'),
            'names'   => array('name'),
            'fields'  => $fields,
            'guide'   => 'The first column of each status on a channel\'s Board tab, for a board whose columns have id 0 in read_module board_parts: id is the channel\'s. todo, doing, waiting, done and cancelled are the columns\' new names, _tone their colours, _limit their work limits. A column with an id of its own is board_column',
        );
    }

    if (ws_task_fields_ready()) {
        $limits = ws_wtable_limits();
        $kinds['board_field'] = array(
            'label'             => lang('Task field'),
            'right'             => '',
            'tag'               => '',
            'scope'             => 'workspace:read',
            'table'             => 'ws_channel_task_fields',
            'actions'           => array('create', 'update', 'delete'),
            'required'          => array('name'),
            'names'             => array('name'),
            'create_reversible' => true,
            // A choice that goes takes the values of the tasks that hold it.
            'tier3'             => array('choices'),
            'fields'            => array(
                'name'     => array('text', $limits['name'], lang('Name'), 'name'),
                'on_card'  => array('bool', 0, lang('On the card'), '__on_card'),
                'choices'  => array('lines', array($limits['statuses'], $limits['status_label']), lang('Choices'), '__choices'),
                'move'     => array('enum', array('up', 'down'), lang('Place'), ''),
                'tasks'    => array('int', array(0, 2147483647), lang('Tasks that hold a value'), '__tasks'),
            ),
            'create'            => array(
                'channel_id' => $channel,
                'type'       => array('enum', array_keys(ws_task_field_types()), lang('Type'), ''),
                // Chosen once, as the window asks them: other decimals would
                // read the amounts the tasks hold as others.
                'decimals'   => array('int', array(0, 6), lang('Decimals'), ''),
                'currency'   => array('text', 3, lang('Currency'), ''),
                'time'       => array('bool', 0, lang('With the time'), ''),
            ),
            'guide'             => 'A field of its own a channel keeps on each of its tasks: id is one read_module board_parts gave. A new one takes channel_id, name and type, chosen once. choices is the whole list of a status field, in order: with as many as before a changed one is a rename, one left out goes with the values of its tasks. A new one also takes decimals (number, money), currency (money: TRY, EUR) and time (date), all kept for good. move is one place. delete takes the values of every task with it. tasks is never given',
        );
    }

    if (ws_channel_stages_ready() && function_exists('ws_labels_ready') && ws_labels_ready()) {
        $kinds['board_import'] = array(
            'label'   => lang('Board import'),
            'right'   => '',
            'tag'     => 'channel',
            'scope'   => 'workspace:read',
            'table'   => 'ws_channels',
            'actions' => array('create'),
            'names'   => array('name'),
            'fields'  => array(
                'message_id' => array('int', $id, lang('File'), ''),
                'file_id'    => array('int', $id, lang('File'), ''),
                'name'       => array('text', 80, lang('Name'), 'name'),
                'topic'      => array('text', 255, lang('Topic'), ''),
                'kind'       => array('enum', array('public', 'private'), lang('Who can see it'), ''),
                'people'     => array('ids', 'person', lang('People'), ''),
                'lists'      => array('answers', array(WS_BOARD_IMPORT_LISTS_MAX, 200), lang('Lists'), ''),
                'members'    => array('answers', array(200, 200), lang('Members'), ''),
                'archived'   => array('bool', 0, lang('Bring archived cards as cancelled'), ''),
                'brief'      => array('text', 1000, lang('It brings'), ''),
            ),
            'guide'   => 'A Trello board\'s JSON export brought in as a new channel with its columns, labels, custom fields (as task fields) and cards. Read it with read_module board_file first. message_id is the message that carries the .json file, or file_id a file of the file manager. name and topic are the board\'s when left out, kind public or private, people more members of the channel. lists is a JSON object of list name => todo, doing, waiting or done, members of board member => team member\'s id (0 for nobody), both as board_file names them; what is left out stays as board_file shows it. brief is never given',
        );
    }

    return $kinds;
}

/* ---------------------------------------------------------------------------
   The record, its state and its words
   --------------------------------------------------------------------------- */

/**
 * The rows beside one row of a list: the ids on each side. Pure.
 *
 * @param array[] $rows
 * @param int     $id
 * @return int[] before, after; 0 for none
 */
function ws_ai_bk_beside($rows, $id)
{
    $ids = array_map('intval', array_column(array_values((array) $rows), 'id'));
    $at = array_search((int) $id, $ids, true);

    return ($at === false) ? array(0, 0) : array($ids[$at - 1] ?? 0, $ids[$at + 1] ?? 0);
}

/**
 * What ws_change_record() adds to a record of these kinds: a column's place
 * and the column that takes its tasks, a field's options as the kind's
 * fields hold them, a board's first column of each status.
 *
 * @param string $type
 * @param array  $row  as read from the kind's table
 * @return array
 */
function ws_ai_bk_record_of($type, $row)
{
    if ($type === 'board_column') {
        $stages = ws_channel_stages((int) $row['channel_id']);
        $same = array_filter($stages, function ($stage) use ($row) {
            return (string) $stage['status'] === (string) $row['status'];
        });
        $row['__beside'] = ws_ai_bk_beside($same, $row['id']);
        $row['__heir'] = (string) (ws_channel_stage_heir($stages, $row['id'])['name'] ?? '');
    }

    if ($type === 'board_field') {
        $field = ws_task_field((int) $row['channel_id'], (int) $row['id']);
        $options = $field ? ws_task_field_column($field)['options'] : array();
        $row['__beside'] = ws_ai_bk_beside(ws_task_fields((int) $row['channel_id']), $row['id']);
        $row['__on_card'] = ($field && ws_task_field_on_card($field)) ? 1 : 0;
        $row['__choices'] = array_map('strval', array_column((array) ($options['choices'] ?? array()), 'label'));
        $row['__tasks'] = $field ? ws_task_field_value_count($field) : 0;
    }

    if ($type === 'board_statuses') {
        $stages = ws_channel_stages_view($row);

        foreach (array_keys(ws_task_statuses()) as $status) {
            $stage = ws_channel_stage_first($stages, $status);
            $row['__' . $status] = (string) ($stage['name'] ?? '');
            $row['__' . $status . '_tone'] = (string) ($stage['tone'] ?? '');
            $row['__' . $status . '_limit'] = (int) ($stage['work_limit'] ?? 0);
        }
    }

    return $row;
}

/**
 * What a change to a column or a field was proposed against, kept with each
 * of its fields: its name and the ones beside it. One renamed or moved since
 * is no longer the one the card named (ws_change_item_moved()). Pure.
 *
 * @param string $type
 * @param array  $record ws_change_record()
 * @return string|null null for a kind that keeps none
 */
function ws_ai_bk_state($type, $record)
{
    return in_array((string) $type, array('board_column', 'board_field'), true)
        ? implode('|', array_map('intval', (array) ($record['__beside'] ?? array()))) . '|' . (string) ($record['name'] ?? '')
        : null;
}

/**
 * A value of these kinds as the card, the decision and the API print it, in
 * the words of the Board tab and the import window; null for a value printed
 * as any other.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_ai_bk_show($type, $name, $value)
{
    if (!isset(ws_ai_bk_scopes()[(string) $type])) {
        return null;
    }

    if (($name === 'tone') || (substr((string) $name, -5) === '_tone')) {
        return ((string) $value === '') ? lang('(empty)') : ws_label_tone_label((string) $value);
    }

    switch ($type . '.' . $name) {
        case 'board_column.status':
            return (string) (ws_task_statuses()[(string) $value] ?? $value);

        case 'board_column.move':
            return ((string) $value === 'left') ? lang('Move left') : lang('Move right');

        case 'board_field.move':
            return ((string) $value === 'up') ? lang('Move up') : lang('Move down');

        case 'board_field.type':
            return (string) (ws_task_field_types()[(string) $value] ?? $value);

        case 'board_import.kind':
            return ((string) $value === 'private') ? lang('Private') : lang('Everyone in the team');

        case 'board_import.message_id':
            return (string) (ws_message((int) $value)['file_name'] ?? ('#' . (int) $value));

        case 'board_import.lists':
            $statuses = ws_task_statuses();

            return ws_ai_bk_pairs((array) $value, function ($status) use ($statuses) {
                return (string) ($statuses[(string) $status] ?? $status);
            });

        case 'board_import.members':
            $people = ws_people(array_filter(array_map('intval', (array) $value)));

            return ws_ai_bk_pairs((array) $value, function ($id) use ($people) {
                return (string) ($people[(int) $id]['name'] ?? lang('Nobody'));
            });

        case 'board_import.brief':
            return ws_ai_bk_brief_text((array) json_decode((string) $value, true));
    }

    return null;
}

/**
 * Pairs in one line: "Backlog: To do · Review: Waiting". Pure.
 *
 * @param array    $pairs name => value
 * @param callable $word  a value's words
 * @return string
 */
function ws_ai_bk_pairs($pairs, $word)
{
    $out = array();

    foreach ($pairs as $name => $value) {
        $out[] = $name . ': ' . call_user_func($word, $value);
    }

    return empty($out) ? lang('(empty)') : implode(' · ', $out);
}

/**
 * What an import makes and leaves out, in words.
 *
 * @param array $brief ws_ai_bk_import_plan()'s brief
 * @return string
 */
function ws_ai_bk_brief_text($brief)
{
    $lines = array(lang(array('string' => '{var:1} tasks in {var:2} columns, {var:3} labels, {var:4} comments.',
        'vars' => array((int) ($brief['tasks'] ?? 0), (int) ($brief['columns'] ?? 0), (int) ($brief['labels'] ?? 0), (int) ($brief['comments'] ?? 0)))));

    if ((int) ($brief['fields'] ?? 0) > 0) {
        $lines[] = lang(array('string' => 'Custom fields brought in as task fields: {var:1}.', 'vars' => (int) $brief['fields']));
    }

    if ((int) ($brief['archived'] ?? 0) > 0) {
        $lines[] = lang(array('string' => 'Archived cards left out: {var:1}.', 'vars' => (int) $brief['archived']));
    }

    return implode(' ', array_merge($lines, ws_board_import_warning_lines((array) ($brief['left_out'] ?? array()))));
}

/**
 * The channel a change of these kinds is about, read from the change itself
 * for a new column or field and from its snapshot for one that is gone.
 *
 * @param array $row ws_ai_changes
 * @return array|null
 */
function ws_ai_bk_channel_of($row)
{
    if (in_array((string) $row['record_type'], array('board_statuses', 'board_import'), true)) {
        return ((int) $row['record_id'] > 0) ? ws_channel((int) $row['record_id']) : null;
    }

    $given = array_column((array) json_decode((string) ($row['fields'] ?? ''), true), 'to', 'name');
    $kept = (array) json_decode((string) ($row['snapshot'] ?? ''), true);
    $id = (int) ($given['channel_id'] ?? ($kept['channel_id'] ?? 0));

    if ($id <= 0) {
        $id = (int) (ws_change_record((string) $row['record_type'], (int) $row['record_id'])['channel_id'] ?? 0);
    }

    return ($id > 0) ? ws_channel($id) : null;
}

/**
 * Whether a reader of the card sees what it holds: a board's to whoever
 * reads its channel, an import's to whoever may read its file, or, where it
 * makes a private channel, to whoever reads that one, and each to the person
 * who asked. True for every other kind.
 *
 * @param array  $viewer
 * @param string $type
 * @param array  $row  ws_ai_changes
 * @return bool
 */
function ws_ai_bk_sees($viewer, $type, $row)
{
    if (!isset(ws_ai_bk_scopes()[(string) $type]) || ((int) $row['requested_by'] === (int) $viewer['id'])) {
        return true;
    }

    if ((string) $type === 'board_import') {
        $values = array_column((array) json_decode((string) $row['fields'], true), 'to', 'name');

        if ((string) ($values['kind'] ?? '') !== 'private') {
            return ws_ai_bk_import_file($viewer, $values)['ok'];
        }
    }

    $channel = ws_ai_bk_channel_of($row);

    return $channel && !empty($viewer['member']) && ws_can_read_channel($viewer, $channel);
}

/**
 * Whether a decision may name a column or a field and list its values: the
 * people who read it read the board too. Else only that a change was made is
 * told (ws_change_decision_left_out()).
 *
 * @param array      $viewer  the person who applies the change
 * @param string     $type
 * @param array|null $record  the record, a new one's values
 * @param array|null $channel where the decision is posted
 * @return bool
 */
function ws_ai_bk_named($viewer, $type, $record, $channel)
{
    $id = (int) ($record[((string) $type === 'board_statuses') ? 'id' : 'channel_id'] ?? 0);

    if (($id > 0) && ($id === (int) ($channel['id'] ?? 0))) {
        return true;
    }

    return ws_ai_pk_own_talk($channel, (int) $viewer['id']) || (($id > 0) && ((string) (ws_channel($id)['kind'] ?? '') === 'public'));
}

/**
 * The fields a decision of these kinds leaves out: an import's file, names
 * and people always, since the channel it makes may be private; a board's
 * all where its readers are not the board's (ws_ai_bk_named()). Pure but for
 * lang().
 *
 * @param string $type
 * @param bool   $named
 * @return string[]
 */
function ws_ai_bk_left_out($type, $named)
{
    if ((string) $type === 'board_import') {
        return array('message_id', 'name', 'topic', 'people', 'lists', 'members');
    }

    if ($named || !isset(ws_ai_bk_scopes()[(string) $type])) {
        return array();
    }

    $kind = ws_ai_bk_kinds()[(string) $type] ?? array();

    // The channel is a tag, which each reader reads by their own rights.
    return array_diff(array_keys(($kind['fields'] ?? array()) + ($kind['create'] ?? array())), array('channel_id'));
}

/**
 * What the card of these kinds adds to its fields: the channel whose board
 * it is, what goes with a deletion or a dropped choice as the board stands
 * now, and the words of its warning.
 *
 * @param array $row ws_ai_changes
 * @return array rows (as ws_changes_map() draws a field), warning ('' for the usual)
 */
function ws_ai_bk_card($row)
{
    $out = array('rows' => array(), 'warning' => '');
    $type = (string) $row['record_type'];
    $action = (string) ($row['action'] ?? 'update');
    $add = function ($name, $label, $to) use (&$out) {
        $out['rows'][] = array('name' => $name, 'label' => $label, 'from' => '', 'to' => (string) $to, 'html' => '');
    };

    if (!in_array($type, array('board_column', 'board_field'), true) || ($action === 'create')) {
        return $out;
    }

    $channel = ws_ai_bk_channel_of($row);

    if ($channel) {
        $add('channel', lang('Channel'), '#' . $channel['name']);
    }

    $pending = ((string) $row['status'] === 'pending');

    if ($action === 'delete') {
        $out['warning'] = ($type === 'board_column')
            ? lang('This deletes the column. Its tasks stay and keep their status.')
            : lang('This deletes the field for good, with the value every task holds in it.');

        if ($pending && $channel && ($type === 'board_column')) {
            $add('column_tasks', lang('Tasks in it'), ws_channel_board_stage_totals($channel, ws_channel_stages((int) $channel['id']))[(int) $row['record_id']] ?? 0);
        }

        return $out;
    }

    $values = array_column((array) json_decode((string) $row['fields'], true), 'to', 'name');

    if ($pending && $channel && ($type === 'board_field') && isset($values['choices'])) {
        $field = ws_task_field((int) $channel['id'], (int) $row['record_id']);
        $gone = $field ? ws_ai_bk_choices_gone($field, (array) $values['choices']) : array();

        if ($gone) {
            $add('choices_gone', lang('Choices that go'), implode(', ', $gone));
            $add('choices_tasks', lang('Tasks that lose their value'), ws_ai_bk_choice_tasks($field, array_keys($gone)));
        }
    }

    return $out;
}

/**
 * The choices of a status field a new list drops, as the Task fields window
 * would write it (a renamed choice keeps its key). Pure.
 *
 * @param array    $field
 * @param string[] $labels the new list
 * @return string[] key => label
 */
function ws_ai_bk_choices_gone($field, $labels)
{
    $old = (array) (ws_task_field_column($field)['options']['choices'] ?? array());
    $new = ws_wtable_screen_status_choices(implode("\n", (array) $labels), $old);

    return array_diff_key(array_column($old, 'label', 'key'), array_column($new, 'label', 'key'));
}

/**
 * How many tasks of the channel hold one of these choices of a field.
 *
 * @param array    $field
 * @param string[] $keys
 * @return int
 */
function ws_ai_bk_choice_tasks($field, $keys)
{
    $count = 0;
    $id = (string) (int) $field['id'];

    foreach ((array) db_values("SELECT fields FROM ws_tasks WHERE channel_id = '" . (int) $field['channel_id'] . "' AND fields IS NOT NULL AND fields LIKE '%\"" . $id . "\"%'") as $stored) {
        $count += array_intersect(ws_task_field_held_keys(array((string) $stored), $id), array_map('strval', (array) $keys)) ? 1 : 0;
    }

    return $count;
}

/* ---------------------------------------------------------------------------
   The checks
   --------------------------------------------------------------------------- */

/**
 * Why the person may not apply a change of these kinds, in the words of the
 * Board tab, the Task fields window and the import: asked when it is
 * proposed and by each writer before it writes.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @return string why not, or ''
 */
function ws_ai_bk_check($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;

    if ($type === 'board_import') {
        $plan = ws_ai_bk_import_plan($viewer, $values);

        if (!$plan['ok']) {
            return (string) $plan['error'];
        }

        return ((string) ($values['brief'] ?? '') === $plan['brief']) ? '' : lang('The board file or the team changed after this was proposed, so it was not applied. Ask again.');
    }

    $channel_id = (int) (($action === 'create') ? ($values['channel_id'] ?? 0) : ($record[($type === 'board_statuses') ? 'id' : 'channel_id'] ?? 0));
    $channel = empty($viewer['member']) ? null : ws_channel($channel_id);

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return lang('That channel could not be found.');
    }

    if ($action !== 'delete') {
        // Only the server writes these, on a deletion's card.
        foreach (array('heir', 'tasks') as $name) {
            if (array_key_exists($name, $values)) {
                return lang(array('string' => '{var:1} is shown by a deletion only and cannot be set.', 'vars' => $name));
            }
        }

        if (isset($values['move']) && (count($values) > 1)) {
            return lang('A move is a change of its own: send move alone.');
        }
    }

    if ($type === 'board_statuses') {
        foreach (ws_ai_bk_statuses_data($values) as $status => $data) {
            $checked = ws_channel_stage_change_check($viewer, $channel, $status, $data);

            if (!$checked['ok']) {
                return (string) $checked['error'];
            }
        }

        return '';
    }

    if ($type === 'board_column') {
        if ($action === 'create') {
            $checked = ws_channel_stage_add_check($viewer, $channel, $values);
        } elseif ($action === 'delete') {
            $checked = ws_channel_stage_delete_check($viewer, $channel, (int) $record['id']);
        } elseif (isset($values['move'])) {
            $checked = ws_channel_stage_move_check($viewer, $channel, (int) $record['id'], ($values['move'] === 'left') ? -1 : 1);
        } else {
            $checked = ws_channel_stage_change_check($viewer, $channel, (int) $record['id'], $values);
        }

        return $checked['ok'] ? '' : (string) $checked['error'];
    }

    $call = ws_ai_bk_field_call($channel, $action, $record, $values);

    if ($call['error'] !== '') {
        return $call['error'];
    }

    $checked = ws_task_field_write_check($viewer, $channel, $call['do'], $call['field'], $call['data']);

    return $checked['ok'] ? '' : ws_task_field_error_text($checked['error']);
}

/**
 * The values of a board_statuses change by status, as
 * ws_channel_stage_change() takes them. Pure.
 *
 * @param array $values todo, todo_tone, todo_limit …
 * @return array status => name, tone, work_limit (each only when given)
 */
function ws_ai_bk_statuses_data($values)
{
    $out = array();

    foreach ((array) $values as $name => $value) {
        $parts = explode('_', (string) $name, 2);
        $keys = array('' => 'name', 'tone' => 'tone', 'limit' => 'work_limit');
        $out[$parts[0]][$keys[$parts[1] ?? '']] = $value;
    }

    return $out;
}

/**
 * A change of a task field as ws_task_field_write() takes it: the Task
 * fields window's own form, filled with what the change gives.
 *
 * @param array      $channel
 * @param string     $action
 * @param array|null $record ws_ai_bk_record_of()
 * @param array      $values
 * @return array error, do (add, change, move, delete), field, data
 */
function ws_ai_bk_field_call($channel, $action, $record, $values)
{
    $call = array('error' => '', 'do' => 'add', 'field' => null, 'data' => array());

    if ($action !== 'create') {
        $call['field'] = ws_task_field((int) $channel['id'], (int) $record['id']);
        $call['do'] = ($action === 'delete') ? 'delete' : (isset($values['move']) ? 'move' : 'change');

        if (!$call['field']) {
            return array('error' => ws_task_field_error_text('not_found')) + $call;
        }
    }

    if ($call['do'] === 'move') {
        $call['data'] = array('direction' => (string) $values['move']);
    }

    if (($call['do'] === 'delete') || ($call['do'] === 'move')) {
        return $call;
    }

    $type = $call['field'] ? (string) $call['field']['type'] : (string) ($values['type'] ?? '');
    $takes = array('number' => array('decimals'), 'money' => array('decimals', 'currency'), 'date' => array('time'), 'status' => array('choices'));

    foreach (array('decimals', 'currency', 'time', 'choices') as $name) {
        if (array_key_exists($name, $values) && !in_array($name, $takes[$type] ?? array(), true)) {
            return array('error' => lang(array('string' => 'A field of the type {var:1} takes no {var:2}.', 'vars' => array($type, $name)))) + $call;
        }
    }

    $form = array('type' => $type);

    // A choice list alone is laid over a field that is there.
    if (!$call['field'] || isset($values['choices'])) {
        $form['options'] = '1';

        foreach ($takes[$type] ?? array() as $name) {
            $value = $values[$name] ?? '';
            $form[$name] = ($name === 'time') ? ($value ? '1' : '0') : (is_array($value) ? implode("\n", $value) : (string) $value);
        }
    }

    if (array_key_exists('name', $values)) {
        $form['name'] = (string) $values['name'];
    }

    if (array_key_exists('on_card', $values)) {
        $form['on_card'] = $values['on_card'] ? '1' : '0';
    }

    $call['data'] = ws_task_field_request_data($form, $call['field'], $call['field'] ? ws_task_field_held_values($call['field']) : array());

    return $call;
}

/* ---------------------------------------------------------------------------
   A Trello board brought in
   --------------------------------------------------------------------------- */

/**
 * The export a board_import names, for a person who may open it: a file a
 * message of a channel they read carries, or one of the file manager they
 * may pick. The size is measured before it is read, by the import window's
 * own limit.
 *
 * @param array $viewer
 * @param array $values message_id or file_id
 * @return array ok, error, path, name
 */
function ws_ai_bk_import_file($viewer, $values)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'path' => '', 'name' => '');
    };
    $message_id = (int) ($values['message_id'] ?? 0);
    $file_id = (int) ($values['file_id'] ?? 0);

    if (empty($viewer['member'])) {
        return $fail(lang('Access denied.'));
    }

    if (($message_id > 0) === ($file_id > 0)) {
        return $fail(lang('Name one board file: the message that carries it (message_id) or a file of the file manager (file_id).'));
    }

    if ($message_id > 0) {
        $message = ws_message($message_id);
        $channel = $message ? ws_channel((int) $message['channel_id']) : null;

        if (!$message || ((int) $message['deleted_at'] > 0) || ((int) $message['file_id'] <= 0) || !$channel || !ws_can_read_channel($viewer, $channel)) {
            return $fail(lang('Sorry, we could not find the file.'));
        }

        $file_id = (int) $message['file_id'];
        $name = (string) $message['file_name'];
    } else {
        $found = ws_library_file($viewer, $file_id);

        if (!$found['ok']) {
            return $fail((string) $found['error']);
        }

        $name = (string) $found['file']['name'];
    }

    if (strtolower((string) pathinfo($name, PATHINFO_EXTENSION)) !== 'json') {
        return $fail(ws_board_import_error_text('not_one_file'));
    }

    $path = ws_ai_file_path($file_id);
    $size = ($path !== '') ? @filesize($path) : false;

    if ($size === false) {
        return $fail(lang('The file could not be read.'));
    }

    if ($size > ws_board_import_bytes_max()) {
        return $fail(ws_board_import_error_text('too_large'));
    }

    return array('ok' => true, 'error' => '', 'path' => $path, 'name' => $name);
}

/**
 * A board file read by the import's own reader, once a request.
 *
 * @param string $path
 * @return array ok, error (words), board, hash
 */
function ws_ai_bk_import_board($path)
{
    static $last = array('hash' => null);

    $text = (string) @file_get_contents($path);
    $hash = sha1($text);

    if ($last['hash'] !== $hash) {
        $read = ws_board_import_trello_read($text, ws_board_import_tone_names());
        $last = array('ok' => (bool) $read['ok'], 'error' => $read['ok'] ? '' : ws_board_import_error_text($read['error'], $read['count']), 'board' => $read['board'], 'hash' => $hash);
    }

    return $last;
}

/**
 * The board's lists or members by a name each: two of one name are told
 * apart by a number. Pure.
 *
 * @param array[] $rows key, name
 * @return string[] name => key
 */
function ws_ai_bk_import_names($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        $base = trim((string) $row['name']);
        $base = ($base === '') ? (string) $row['key'] : $base;
        $name = $base;

        for ($number = 2; isset($out[$name]); $number++) {
            $name = $base . ' (' . $number . ')';
        }

        $out[$name] = (string) $row['key'];
    }

    return $out;
}

/**
 * The person's choices of the import window's "Check", given by name, as
 * ws_board_import_choices() takes them: what is not named keeps the
 * preview's guess. Pure.
 *
 * @param array   $board   the reader's board
 * @param array   $values  lists, members, archived
 * @param array[] $people  ws_board_import_people()
 * @return array ok, error, request (lists, members, archived), lists, members (by name, whole)
 */
function ws_ai_bk_import_request($board, $values, $people)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };
    $rows = ws_board_import_preview_rows($board, $people, ws_task_statuses());
    $may = array_map('intval', array_column($people, 'id'));
    $statuses = array_column($rows['statuses'], 'value');
    $request = array('lists' => array_column($rows['lists'], 'status', 'key'), 'members' => array(), 'archived' => !empty($values['archived']));

    foreach ($rows['members'] as $member) {
        $request['members'][(string) $member['key']] = (int) $member['person'];
    }

    $names = array('lists' => ws_ai_bk_import_names($rows['lists']), 'members' => ws_ai_bk_import_names($rows['members']));

    foreach ((array) ($values['lists'] ?? array()) as $name => $status) {
        if (!isset($names['lists'][(string) $name])) {
            return $fail(lang(array('string' => 'The board has no list {var:1}.', 'vars' => (string) $name)));
        }

        if (!in_array((string) $status, $statuses, true)) {
            return $fail(lang(array('string' => 'A list takes one of these statuses: {var:1}', 'vars' => implode(', ', $statuses))));
        }

        $request['lists'][$names['lists'][(string) $name]] = (string) $status;
    }

    foreach ((array) ($values['members'] ?? array()) as $name => $user_id) {
        if (!isset($names['members'][(string) $name])) {
            return $fail(lang(array('string' => 'The board has no member {var:1}.', 'vars' => (string) $name)));
        }

        if (!ctype_digit((string) $user_id) || (((int) $user_id > 0) && !in_array((int) $user_id, $may, true))) {
            return $fail(lang('You may only give tasks to yourself or to the people in the departments you lead.'));
        }

        $request['members'][$names['members'][(string) $name]] = (int) $user_id;
    }

    $out = array('ok' => true, 'error' => '', 'request' => $request, 'lists' => array(), 'members' => array());

    foreach (array('lists', 'members') as $part) {
        foreach ($names[$part] as $name => $key) {
            $out[$part][$name] = (string) $request[$part][$key];
        }
    }

    return $out;
}

/**
 * What a board_import comes to for this person: the file read, the choices
 * laid over the preview's, the columns counted and the channel's name free,
 * as the import window and POST /workspace/board-imports check them. Nothing
 * is kept.
 *
 * @param array $viewer
 * @param array $values
 * @return array ok, error, board, file, request (for ws_board_import_begin()),
 *               lists, members (by name), name, kind, brief (JSON)
 */
function ws_ai_bk_import_plan($viewer, $values)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => (string) $error);
    };

    if (!ws_channel_stages_ready() || !ws_labels_ready()) {
        return $fail(lang('The database has to be updated first.'));
    }

    $file = ws_ai_bk_import_file($viewer, $values);
    $read = $file['ok'] ? ws_ai_bk_import_board($file['path']) : $file;

    if (!$read['ok']) {
        return $fail($read['error']);
    }

    $board = $read['board'];
    $people = ws_board_import_people($viewer);
    $asked = ws_ai_bk_import_request($board, $values, $people);

    if (!$asked['ok']) {
        return $fail($asked['error']);
    }

    $statuses = ws_task_statuses();
    $choices = ws_board_import_choices($board, $asked['request'], array_column($people, 'id'), $statuses);
    $layout = ws_board_import_columns($board['lists'], $choices['lists'], $statuses);

    if (!$layout['ok']) {
        return $fail(lang(array('string' => 'These lists make a board of {var:1} columns; a channel takes at most {var:2}, one for each status without a list included. Give more lists the same status, or archive some in Trello and export again.', 'vars' => array($layout['count'], WS_CHANNEL_STAGES_MAX))));
    }

    $name = ws_channel_clean_name((trim((string) ($values['name'] ?? '')) !== '') ? $values['name'] : $board['name']);

    if ($name === '') {
        return $fail(lang('A channel needs a name.'));
    }

    if (ws_channel_name_taken($name)) {
        return $fail(lang('There is already a channel with this name.'));
    }

    $kind = ((string) ($values['kind'] ?? '') === 'private') ? 'private' : 'public';
    $order = ws_board_import_card_order($board, $choices['archived']);
    $cards = array_values((array) $board['cards']);
    $comments = 0;

    foreach ($order as $index) {
        $comments += count((array) $cards[$index]['comments']);
    }

    return array(
        'ok'      => true,
        'error'   => '',
        'board'   => $board,
        'file'    => $file['name'],
        'request' => array_merge($asked['request'], array('channel' => array(
            'name'    => $name,
            'kind'    => $kind,
            'topic'   => (string) ($values['topic'] ?? ''),
            'members' => array_map('intval', (array) ($values['people'] ?? array())),
        ))),
        'lists'   => $asked['lists'],
        'members' => $asked['members'],
        'name'    => $name,
        'kind'    => $kind,
        'brief'   => (string) json_encode(array(
            'tasks'    => count($order),
            'columns'  => (int) $layout['count'],
            'labels'   => count((array) $board['labels']),
            'fields'   => count((array) $board['fields']),
            'comments' => $comments,
            'archived' => $choices['archived'] ? 0 : (int) $board['counts']['archived'],
            'left_out' => array_filter(array_map('intval', (array) $board['warnings'])),
            'file'     => substr($read['hash'], 0, 16),
        )),
    );
}

/**
 * A proposed import with everything the press will use written out: the
 * channel's name and who sees it, a status for every list, a person for
 * every member and what comes in. The card shows them and the press compares
 * them. A plan that cannot be made leaves the list as it came; the check
 * then says why.
 *
 * @param array   $viewer the person who asked
 * @param array[] $list   name, from, to
 * @return array[]
 */
function ws_ai_bk_import_fill($viewer, $list)
{
    $values = array_column((array) $list, 'to', 'name');
    unset($values['brief']);
    $plan = ws_ai_bk_import_plan($viewer, $values);

    if ($plan['ok']) {
        $values = array_merge($values, array_filter(array('name' => $plan['name'], 'kind' => $plan['kind'], 'lists' => $plan['lists'], 'members' => $plan['members'], 'brief' => $plan['brief'])));
    }

    $out = array();

    foreach (array('message_id', 'file_id', 'name', 'topic', 'kind', 'people', 'lists', 'members', 'archived', 'brief') as $name) {
        if (isset($values[$name])) {
            $out[] = array('name' => $name, 'from' => null, 'to' => $values[$name]);
        }
    }

    return $out;
}

/**
 * The lock an import is written under (ws_api_board_import_lock()): its file
 * is the Site API's. False where it may not be loaded.
 *
 * @return bool
 */
function ws_ai_bk_import_lock_ready()
{
    if (!function_exists('ws_api_board_import_lock') && (defined('PG_API_ENTRY') || defined('PG_API_PANEL') || defined('PG_INIT_LOADED'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_board_imports.php');
    }

    return function_exists('ws_api_board_import_lock');
}

/**
 * The first batch of an import: the channel, its columns and labels and the
 * cards of one request's time. The stage stays with its progress and
 * change.txt, by which ws_ai_bk_import_continue() finds it, until every card
 * is written.
 *
 * @param array $viewer
 * @param array $plan ws_ai_bk_import_plan()
 * @return array ok, error, id (the channel)
 */
function ws_ai_bk_import_start($viewer, $plan)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => (string) $error, 'id' => 0);
    };

    if (!ws_ai_bk_import_lock_ready()) {
        return $fail(lang('Invalid request.'));
    }

    if (function_exists('set_time_limit')) {
        @set_time_limit(120);
    }

    ws_board_import_sweep();
    $token = bin2hex(random_bytes(16));
    $staged = ws_board_import_stage_board($viewer, $plan['board'], $plan['file'], $token);

    if (!$staged['ok']) {
        return $fail($staged['error']);
    }

    $stage = ws_board_import_load($viewer, $token);
    @file_put_contents($stage['dir'] . '/change.txt', (string) (int) $viewer['id']);
    $lock = ws_api_board_import_lock($stage['dir']);
    $begun = ws_board_import_begin($viewer, $stage, $plan['request']);

    if (!$begun['ok']) {
        ws_api_board_import_unlock($lock);
        ws_board_import_remove($stage['dir']);

        return $fail($begun['error']);
    }

    ws_ai_bk_import_step($viewer, $stage, $begun['progress']);
    ws_api_board_import_unlock($lock);

    return array('ok' => true, 'error' => '', 'id' => (int) $begun['progress']['channel_id']);
}

/**
 * One batch of an import, and its summary line after the last card.
 *
 * @param array $viewer
 * @param array $stage
 * @param array $progress
 */
function ws_ai_bk_import_step($viewer, $stage, $progress)
{
    $batch = ws_board_import_batch($viewer, $stage, $progress);

    if ($batch['done']) {
        ws_board_import_finish($viewer, $stage, $batch['progress']);
    }
}

/**
 * Goes on with the imports a press began: one batch each, as the person who
 * pressed, by the screens' tick and the Workspace job. A card is never
 * written twice: the place moves on before it is written. An import whose
 * channel is gone, or whose person left the team, ends there, the latter
 * with a line in the channel.
 *
 * @param int $limit batches a run
 */
function ws_ai_bk_import_continue($limit = 1)
{
    $directory = ws_note_import_temp_dir();
    $waiting = ($directory === '') ? array() : (array) glob($directory . '/ws_board_import_*/change.txt');

    foreach ($waiting as $mark) {
        $dir = dirname($mark);

        if (($limit <= 0) || !is_file($dir . '/write.json') || !ws_ai_bk_import_lock_ready()) {
            continue;
        }

        $lock = ws_api_board_import_lock($dir);

        if ($lock['state'] !== 'held') {
            continue;
        }

        $user_id = (int) @file_get_contents($mark);
        $viewer = ws_change_viewer_for_id($user_id);
        $stage = ws_board_import_load(array('id' => $user_id), substr(basename($dir), strlen('ws_board_import_')));
        $progress = $stage ? ws_board_import_progress($stage) : null;

        if (!$progress || !ws_channel((int) $progress['channel_id'])) {
            ws_board_import_remove($dir);
        } elseif (!$viewer || empty($viewer['member'])) {
            ws_message_system((int) $progress['channel_id'], lang(array('string' => 'The board import stopped after {var:1} of {var:2} cards: the person who started it is no longer in the team.',
                'vars' => array((int) $progress['next'], count((array) $progress['order'])))));
            ws_board_import_remove($dir);
        } else {
            ws_ai_bk_import_step($viewer, $stage, $progress);
            $limit--;
        }

        ws_api_board_import_unlock($lock);

        // The lock file outlives the stage where an open file cannot be
        // deleted.
        if (!is_file($dir . '/stage.json')) {
            ws_board_import_remove($dir);
        }
    }
}

/* ---------------------------------------------------------------------------
   The writers (ws_change_write())
   --------------------------------------------------------------------------- */

/**
 * Writes a change of these kinds as the person who applies it: checked
 * again, then through the function the screen calls.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_ai_bk_write($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;
    $refusal = ws_ai_bk_check($viewer, $type, $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    // The import writes its own line in the log (ws_board_import_begin()).
    if ($type === 'board_import') {
        return ws_ai_bk_import_start($viewer, ws_ai_bk_import_plan($viewer, $values));
    }

    $id = ($action === 'create') ? 0 : (int) $record['id'];
    $channel = ws_channel((int) (($action === 'create') ? $values['channel_id'] : (($type === 'board_statuses') ? $id : $record['channel_id'])));

    if ($type === 'board_field') {
        $call = ws_ai_bk_field_call($channel, $action, $record, $values);
        $done = ws_task_field_write($viewer, $channel, $call['do'], $call['field'], $call['data']);
        $done['error'] = $done['ok'] ? '' : ws_task_field_error_text($done['error']);
        $id = (int) $done['id'];
    } elseif ($type === 'board_statuses') {
        foreach (ws_ai_bk_statuses_data($values) as $status => $data) {
            $done = ws_channel_stage_change($viewer, $channel, $status, $data);

            if (!$done['ok']) {
                break;
            }
        }
    } elseif ($action === 'create') {
        $done = ws_channel_stage_add($viewer, $channel, $values);
        $id = (int) ($done['stage']['id'] ?? 0);
    } elseif ($action === 'delete') {
        $done = ws_channel_stage_delete($viewer, $channel, $id);
    } elseif (isset($values['move'])) {
        $done = ws_channel_stage_move($viewer, $channel, $id, ($values['move'] === 'left') ? -1 : 1);
    } else {
        $done = ws_channel_stage_change($viewer, $channel, $id, $values);
    }

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => (string) ($done['error'] ?? lang('Nothing to change.')), 'id' => 0);
    }

    ws_change_log(lang(array('string' => 'The board of the channel ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => (string) $channel['name'])));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A column of a board added, changed, moved or deleted (ws_ai_bk_write()).
 *
 * @return array ok, error, id
 */
function ws_change_write_board_column($viewer, $action, $record, $values)
{
    return ws_ai_bk_write($viewer, 'board_column', $action, $record, $values);
}

/**
 * The columns of a board that made none of its own (ws_ai_bk_write()).
 *
 * @return array ok, error, id (the channel)
 */
function ws_change_write_board_statuses($viewer, $action, $record, $values)
{
    return ws_ai_bk_write($viewer, 'board_statuses', $action, $record, $values);
}

/**
 * A task field added, changed, moved or deleted (ws_ai_bk_write()).
 *
 * @return array ok, error, id
 */
function ws_change_write_board_field($viewer, $action, $record, $values)
{
    return ws_ai_bk_write($viewer, 'board_field', $action, $record, $values);
}

/**
 * A Trello board brought in as a new channel (ws_ai_bk_write()).
 *
 * @return array ok, error, id (the channel)
 */
function ws_change_write_board_import($viewer, $action, $record, $values)
{
    return ws_ai_bk_write($viewer, 'board_import', $action, $record, $values);
}

/* ---------------------------------------------------------------------------
   What the model reads to propose them
   --------------------------------------------------------------------------- */

/**
 * read_module's kinds board_parts (a channel's columns and task fields with
 * their ids) and board_file (what a Trello export would bring).
 *
 * @param array  $row   ws_ai_requests row
 * @param array  $asker
 * @param string $key   board_parts | board_file
 * @param array  $args  id, of_id
 * @return array
 */
function ws_ai_bk_read($row, $asker, $key, $args)
{
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;
    $of = is_scalar($args['of_id'] ?? null) ? (int) $args['of_id'] : 0;

    if ($key === 'board_file') {
        return ws_ai_bk_read_file($asker, $id, $of);
    }

    $here = ($id > 0) ? $id : $of;
    $channel = ($here > 0) ? ws_channel($here) : ws_report_ai_request_channel($row);

    if (!$channel || !ws_can_read_channel($asker, $channel) || !ws_report_ai_channel_passes($channel) || !ws_channel_board_available($channel)) {
        return array('error' => 'Name a channel with a board the person who asked may read, with id.');
    }

    $stages = ws_channel_stages_ready() ? ws_channel_stages_view($channel) : array();
    $totals = ws_channel_stages((int) $channel['id']) ? ws_channel_board_stage_totals($channel, $stages) : array();
    $columns = array();
    $fields = array();

    foreach ($stages as $stage) {
        $columns[] = array('id' => (int) $stage['id'], 'name' => (string) $stage['name'], 'status' => (string) $stage['status'], 'tone' => (string) $stage['tone'], 'work_limit' => (int) $stage['work_limit'])
            + (((int) $stage['id'] > 0) ? array('tasks' => (int) ($totals[(int) $stage['id']] ?? 0)) : array());
    }

    foreach (ws_task_fields_ready() ? ws_task_fields((int) $channel['id']) : array() as $field) {
        $options = ws_task_field_column($field)['options'];

        if (isset($options['choices'])) {
            $options['choices'] = array_column($options['choices'], 'label');
        }

        $fields[] = array('id' => (int) $field['id'], 'name' => (string) $field['name'], 'type' => (string) $field['type'], 'on_card' => ws_task_field_on_card($field), 'tasks' => ws_task_field_value_count($field)) + $options;
    }

    return ws_ai_reads_rows_fit(array(
        'channel'    => '<#channel:' . (int) $channel['id'] . '>',
        'may_change' => ws_can_manage_channel($asker, $channel),
        'fields'     => $fields,
        'data'       => $columns,
    ));
}

/**
 * board_file: the import window's preview of an export, with the lists and
 * the members by the names a board_import change gives them by.
 *
 * @param array $asker
 * @param int   $message_id
 * @param int   $file_id
 * @return array
 */
function ws_ai_bk_read_file($asker, $message_id, $file_id)
{
    $message = ($message_id > 0) ? ws_message($message_id) : null;

    if (($message_id > 0) && (!$message || !ws_ai_file_channel_reached($asker, ws_channel((int) $message['channel_id'])))) {
        return array('error' => 'No file you may read is carried by message ' . $message_id . '.');
    }

    $file = ws_ai_bk_import_file($asker, ($message_id > 0) ? array('message_id' => $message_id) : array('file_id' => $file_id));
    $read = $file['ok'] ? ws_ai_bk_import_board($file['path']) : $file;

    if (!$read['ok']) {
        return array('error' => (string) $read['error']);
    }

    $preview = ws_board_import_preview($asker, array('board' => $read['board'], 'file' => $file['name']), '');
    $lists = array();
    $members = array();

    foreach (array_keys(ws_ai_bk_import_names($preview['lists'])) as $index => $name) {
        $lists[] = array('name' => (string) $name, 'status' => $preview['lists'][$index]['status'], 'cards' => $preview['lists'][$index]['cards']);
    }

    foreach (array_keys(ws_ai_bk_import_names($preview['members'])) as $index => $name) {
        $members[] = array('name' => (string) $name, 'person' => (int) $preview['members'][$index]['person'], 'cards' => $preview['members'][$index]['cards']);
    }

    return ws_ai_reads_rows_fit(array(
        'board'    => $preview['name'],
        'topic'    => $preview['topic'],
        'summary'  => $preview['summary'],
        'archived' => $preview['archived'],
        'left_out' => $preview['warnings'],
        'lists'    => $lists,
        'members'  => $members,
        'data'     => $preview['people'],
    ));
}

/**
 * Marks what board_parts gave as known to propose_change
 * (ws_ai_seen_record()): the columns with an id, the fields, the channel.
 *
 * @param array $state  the conversation, by reference
 * @param array $answer ws_ai_module_reads_read()
 */
function ws_ai_bk_seen(&$state, $answer)
{
    if ((string) ($answer['kind'] ?? '') !== 'board_parts') {
        return;
    }

    $read = (array) ($answer['read'] ?? array());

    foreach (array('data' => 'board_column', 'fields' => 'board_field') as $list => $type) {
        foreach ((array) ($read[$list] ?? array()) as $row) {
            ws_ai_seen_record($state, $type, (int) ($row['id'] ?? 0));
        }
    }

    ws_ai_seen_add($state, (string) ($read['channel'] ?? ''));
}
