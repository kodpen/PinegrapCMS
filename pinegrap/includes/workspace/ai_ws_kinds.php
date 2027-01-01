<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Workspace writes Pinegrap AI proposes as change kinds of
 * ws_change_types(), beside tasks and notes: a row of a data table added or
 * changed, a flow switched on or off or run, a plan item put on the board,
 * an entry written into a channel's memory, an answer to an e-mail
 * conversation drafted or sent, and its status and holder (ai_mail_kinds.php). Each is applied by the person who asked, in
 * their own name and with the module's own checks (the screens' and the
 * Site API's), so nothing here reaches further than they do. Claude and the
 * applications propose the same kinds through workspace.changes.propose.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_file_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_task_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_board_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_mail_kinds.php');

/**
 * The permissions of the application each kind is proposed under: the
 * scopes the Site API's own routes ask for the same write (POST
 * /workspace/tables/{id}/rows, /workspace/flows/{id}/pause,
 * /workspace/plan-items, /workspace/channels/{id}/memory,
 * /workspace/mail/drafts). A field listed under fields asks its own on top:
 * a mail sent asks workspace:mail_send, as POST
 * /workspace/mail/conversations/{id}/reply does. Pure.
 *
 * @return array kind => scopes (string[]), fields (field => string[])
 */
function ws_ai_wk_scopes()
{
    return array(
        'table_row'  => array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array()),
        'flow_state' => array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array()),
        'plan_item'  => array('scopes' => array('tasks:read', 'tasks:write'), 'fields' => array()),
        'memory'     => array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array()),
        'memory_record' => array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array()),
        'mail_reply' => array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array('send' => array('workspace:mail_send'))),
    ) + ws_ai_mk_scopes()
        + ws_ai_tk_scopes()
        + ws_ai_bk_scopes()
        + ws_ai_tw_scopes()
        + (function_exists('ws_ai_nk_scopes') ? ws_ai_nk_scopes() : array())
        + (function_exists('ws_ai_pk_scopes') ? ws_ai_pk_scopes() : array());
}

/**
 * Why Pinegrap AI may not propose this field of a change of this kind: its
 * application lacks a permission it is written with. The words name the
 * permission and where it is granted, with the hint Claude gets on an
 * insufficient_scope answer, so the model asks the person for it rather
 * than trying another way. A send asked off (value false) asks nothing
 * more. Pure but for the hint.
 *
 * @param string   $type   a kind of ws_change_types()
 * @param string   $field  the field proposed, '' for none
 * @param mixed    $value  its value
 * @param string[] $scopes the application's permissions
 * @return string the refusal, '' when it may
 */
function ws_ai_wk_scope_refusal($type, $field, $value, $scopes)
{
    $kinds = ws_ai_wk_scopes();

    if (!isset($kinds[(string) $type])) {
        return '';
    }

    $needed = $kinds[(string) $type]['scopes'];
    $off = in_array($value, array(false, 0, '0', 'false', 'no', ''), true);

    if (isset($kinds[(string) $type]['fields'][(string) $field]) && !$off) {
        $needed = array_merge($needed, $kinds[(string) $type]['fields'][(string) $field]);
    }

    $lacking = array_values(array_diff(array_unique($needed), (array) $scopes));

    if (empty($lacking)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');
    $hint = pg_agent_guide_hint('insufficient_scope');

    return 'Pinegrap AI\'s application lacks the permission ' . implode(' and ', $lacking) . ' for a ' . $type . ' change. '
        . 'Tell the person who asked that an administrator grants it on the Pinegrap AI row of Site Settings > Assistants and agents, and propose nothing of this kind.'
        . (is_array($hint) ? ' ' . $hint['hint'] : '');
}

/**
 * The kinds this file adds to ws_change_types(), each only where its module
 * is there. A flow run and a mail sent are tier 3 (tier3): neither can be
 * taken back, so no leave applies one at once and no card offers to undo it
 * (ws_change_tier(), ws_talk_leave_may()).
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_wk_kinds()
{
    $scopes = ws_ai_wk_scopes();
    $kinds = array();

    if (function_exists('ws_wtables_ready') && ws_wtables_ready()) {
        $kinds['table_row'] = array(
            'label'    => lang('Table row'),
            'area'     => 'channels',
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['table_row']['scopes'][0],
            'table'    => 'ws_wtable_rows',
            'actions'  => array('create', 'update'),
            'required' => array('table_id'),
            'names'    => array('__label'),
            'fields'   => array(
                // Column name => value, as read_record names them; only the
                // columns given change.
                'cells' => array('answers', array(50, 4000), lang('Cells'), '__cells'),
            ),
            'create'   => array(
                'table_id' => array('int', array(1, 2147483647), lang('Table'), ''),
            ),
            // A new row goes to the table's bin like any row.
            'create_reversible' => true,
            'guide'    => 'cells is a JSON object of column name => value, the names as read_record gives them (money in minor units, a number with a point for its decimals, a date as YYYY-MM-DD, a status by its label or key, a person by user id, a record as its tag, a list one item a line, an empty text to clear a cell). A new row takes table_id (a table_id read_record or search_records gave); a change only the columns named',
        );
    }

    if (function_exists('ws_flows_ready') && ws_flows_ready()) {
        $kinds['flow_state'] = array(
            'label'   => lang('Flow'),
            'area'    => 'channels', 'hint' => 'pause, run',
            'right'   => '',
            'tag'     => '',
            'scope'   => $scopes['flow_state']['scopes'][0],
            'table'   => 'ws_flows',
            'actions' => array('update'),
            'names'   => array('name'),
            'fields'  => array(
                'live' => array('bool', 0, lang('Switched on'), '__live'),
                'run'  => array('bool', 0, lang('Run now'), ''),
            ),
            'tier3'   => array('run'),
            'guide'   => 'id is a flow read_flow gave. live false pauses a live flow, live true resumes a paused one (its owner only). run true starts a run of a live flow started by hand, as the person who applies it; it cannot be taken back',
        );
    }

    if (function_exists('ws_event_save') && function_exists('ws_event_kinds')) {
        $kinds['plan_item'] = array(
            'label'    => lang('Plan item'),
            'area'     => 'calendar', 'hint' => 'meeting, visit, leave',
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['plan_item']['scopes'][0],
            'table'    => 'ws_events',
            // Changed and deleted in ai_plan_kinds.php.
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('start_date'),
            'names'    => array('title'),
            'fields'   => array(
                'kind'       => array('enum', array_keys(ws_event_kinds()), lang('Kind'), 'kind'),
                'title'      => array('text', 255, lang('Title'), 'title'),
                'note'       => array('long', 500, lang('Note'), 'note'),
                'start_date' => array('date', 0, lang('Start date'), '__start_date'),
                'end_date'   => array('date', 0, lang('End date'), '__end_date'),
                'all_day'    => array('bool', 0, lang('All day'), 'all_day'),
                'start_time' => array('text', 5, lang('Start time'), '__start_time'),
                'end_time'   => array('text', 5, lang('End time'), '__end_time'),
            ) + ws_ai_pk_who_fields(),
            'guide'    => 'A meeting, a customer visit, leave, a holiday or another item on the planning board and the calendar, a new one for the person who applies it unless it names somebody else. scope is people (people: user ids from the list of people), department (department_id, read_module departments gives them) or company; people count only with scope people and department_id only with scope department. contact_id is the customer of a visit, no other kind has one; meeting_url is the video call\'s web address. start_time and end_time are HH:MM when not all_day, an hour when no end is given; leave and holidays are whole days. update and delete take the id read_module plan_items gave, never a search: what is not named stays as it is, people is the whole list of people on it, contact_id 0 or an empty meeting_url takes the customer or the call away, and a start moved without an end keeps its length. Only its maker, whoever manages the workspace settings or its department\'s lead changes one; a leave also the person it names alone and the lead of everybody it names, its days, title and note only. delete is asked every time',
        );
    }

    if (function_exists('ws_memory_ready') && ws_memory_ready()) {
        $kinds['memory'] = array(
            'label'    => lang('Channel memory'),
            'area'     => 'channels', 'hint' => 'what a channel keeps',
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['memory']['scopes'][0],
            'table'    => 'ws_channel_memory',
            'actions'  => array('create'),
            'required' => array('channel_id'),
            'names'    => array('title'),
            'fields'   => array(
                'channel_id' => array('int', array(1, 2147483647), lang('Channel'), 'channel_id'),
                'title'      => array('text', defined('WS_MEMORY_TITLE_MAX') ? WS_MEMORY_TITLE_MAX : 150, lang('Title'), 'title'),
                'text'       => array('long', defined('WS_MEMORY_TEXT_MAX') ? WS_MEMORY_TEXT_MAX : 4000, lang('Text'), 'text'),
                'tags'       => array('text', 360, lang('Tags'), 'tags'),
            ),
            // Whoever presses has seen the text: no tier and no leave writes it.
            'ask_always' => true,
            'guide'    => 'An entry the members and agents of a channel keep knowing: one topic, a title that says it. channel_id is the channel\'s id as <#channel:ID> names it, the request\'s own channel unless the person names another; tags separated by commas',
        );
    }

    // The three memories as an assistant writes them (assistant_memory_write.php).
    if (function_exists('ws_memory_record_kind') && ws_memory_person_ready()) {
        $kinds['memory_record'] = ws_memory_record_kind($scopes['memory_record']['scopes'][0]);
    }

    if (function_exists('ws_mail_reply_send') && function_exists('ws_mail_drafts_ready') && ws_mail_drafts_ready()) {
        $kinds['mail_reply'] = array(
            'label'    => lang('E-mail answer'),
            'area'     => 'contacts', 'hint' => 'draft or send',
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['mail_reply']['scopes'][0],
            'table'    => 'ws_mail_conversations',
            'actions'  => array('create'),
            'required' => array('conversation_id'),
            'names'    => array(),
            'fields'   => array(
                'conversation_id' => array('int', array(1, 2147483647), lang('Conversation'), ''),
                'text'            => array('long', defined('WS_MAIL_REPLY_MAX') ? WS_MAIL_REPLY_MAX : 50000, lang('Text'), ''),
                'send'            => array('bool', 0, lang('Send now'), ''),
            ),
            'tier3'    => array('send'),
            'guide'    => 'An answer to a conversation read_mail_conversation gave (conversation_id), kept as a draft for the person to send. It goes to the customer alone, nobody in copy; send true sends it in their name when they apply it, which is asked every time and cannot be taken back',
        );
    }

    // An e-mail conversation's status and holder (ai_mail_kinds.php).
    $kinds += ws_ai_mk_kinds();

    // A file posted in a channel, a message's file edited (ai_file_kinds.php).
    $kinds += ws_ai_wf_kinds();

    // The rest of a task (ai_task_kinds.php).
    $kinds += ws_ai_tk_kinds();

    // A board's columns, task fields and imports (ai_board_kinds.php).
    $kinds += ws_ai_bk_kinds();

    // A message marked, its checklist's item made a task, an approval asked
    // about a task (talk_work.php).
    $kinds += ws_ai_tw_kinds();

    // The maintenance page turned on (change_maintenance.php).
    $kinds += ws_mp_kinds();

    // Notes and note groups (ai_note_kinds.php).
    if (function_exists('ws_ai_nk_kinds')) {
        $kinds += ws_ai_nk_kinds();
    }

    // The asker's own status and quiet hours (ai_plan_kinds.php).
    if (function_exists('ws_ai_pk_kinds')) {
        $kinds += ws_ai_pk_kinds();
    }

    return $kinds;
}

/**
 * The name each column of a table goes by in a change and in what an
 * assistant reads: its own, or "column ID" where it has none, shares it with
 * another column or bears a bare number, which names no field. Pure.
 *
 * @param array $columns column id => column (name, type)
 * @return array column id => name
 */
function ws_ai_wk_cell_names($columns)
{
    $own = array();
    $names = array();

    foreach ((array) $columns as $column_id => $column) {
        $own[(string) $column_id] = trim((string) ($column['name'] ?? ''));
    }

    $times = array_count_values(array_map('mb_strtolower', $own));

    foreach ($own as $column_id => $name) {
        $plain = ($name !== '') && !is_numeric($name) && (mb_strlen($name) <= 100) && ($times[mb_strtolower($name)] === 1) && !preg_match('/^column \d+$/i', $name);
        $names[(string) $column_id] = $plain ? $name : ('column ' . (int) $column_id);
    }

    return $names;
}

/**
 * One stored cell as the line of text a change holds: a list one item a
 * line, a status by its choice's label, a record as kind:id, '' for an empty
 * cell. ws_ai_wk_cell_sent() reads each of them back. Pure.
 *
 * @param array $column type, options
 * @param mixed $value  as the store keeps it
 * @return string
 */
function ws_ai_wk_cell_text($column, $value)
{
    $type = (string) ($column['type'] ?? '');

    if (is_array($value) && ($type === 'link') && isset($value['kind'], $value['id'])) {
        return (string) $value['kind'] . ':' . (int) $value['id'];
    }

    if (is_array($value)) {
        return implode("\n", array_map(function ($item) {
            return is_scalar($item) ? (string) $item : json_encode($item);
        }, $value));
    }

    if (($type === 'status') && is_scalar($value)) {
        foreach ((array) ($column['options']['choices'] ?? array()) as $choice) {
            if (is_array($choice) && ((string) ($choice['key'] ?? '') === (string) $value) && ((string) ($choice['label'] ?? '') !== '')) {
                return (string) $choice['label'];
            }
        }
    }

    // As the answers of a change are kept (ws_change_value()).
    return trim(str_replace("\r\n", "\n", (string) $value));
}

/**
 * A cell as an assistant sends it, in the store's own shape: a status's
 * label as its key, a record's tag or kind:id as the two, a row and an
 * amount as read_record shows them, a figure with a decimal comma. What
 * reads as none of them is left as it is, for the store to refuse. Pure but
 * for the site's decimal mark.
 *
 * @param array $column type, options
 * @param mixed $value
 * @return mixed
 */
function ws_ai_wk_cell_sent($column, $value)
{
    $type = (string) ($column['type'] ?? '');

    if (($type === 'money') && is_array($value) && isset($value['minor_units'])) {
        return $value['minor_units'];
    }

    if (!is_string($value)) {
        return $value;
    }

    $text = trim($value);

    if ($type === 'status') {
        foreach ((array) ($column['options']['choices'] ?? array()) as $choice) {
            $label = is_array($choice) ? trim((string) ($choice['label'] ?? '')) : '';

            if (($label !== '') && (mb_strtolower($label) === mb_strtolower($text))) {
                return (string) ($choice['key'] ?? $value);
            }
        }
    } elseif (($type === 'link') && preg_match('/^(?:<#([a-z_]{1,32}):([0-9]{1,10})>|([a-z_]{1,32}):([0-9]{1,10}))$/', $text, $parts)) {
        return array('kind' => ($parts[1] !== '') ? $parts[1] : $parts[3], 'id' => (int) (($parts[1] !== '') ? $parts[2] : $parts[4]));
    } elseif (($type === 'row') && preg_match('/^row id ([0-9]{1,10})$/i', $text, $parts)) {
        return $parts[1];
    } elseif (($type === 'number') && (strpos($text, ',') !== false)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

        return ws_wtable_import_number($text) ?? $value;
    }

    return $value;
}

/**
 * A row's stored cells by the names of ws_ai_wk_cell_names(), each as one
 * line of text: the shape the cells field of a table_row change compares
 * against. An empty cell is there too, so that one may be filled; a column
 * that is worked out is not. Pure.
 *
 * @param array $columns column id => column (name, type)
 * @param array $cells   column id => stored value
 * @return array name => text
 */
function ws_ai_wk_cells_named($columns, $cells)
{
    $out = array();

    foreach (ws_ai_wk_cell_names($columns) as $column_id => $name) {
        if (ws_wtable_type_stores((string) ($columns[$column_id]['type'] ?? ''))) {
            $out[$name] = ws_ai_wk_cell_text($columns[$column_id], $cells[(string) $column_id] ?? null);
        }
    }

    return $out;
}

/**
 * Cells named by column name turned into the store's column ids, the name
 * matched without regard to case ("column ID" names a column by its id, and
 * alone names one of two that share a name), each value in the store's shape
 * (ws_ai_wk_cell_sent()). Pure but for the site's decimal mark.
 *
 * @param array $columns column id => column (name, type, options)
 * @param array $named   name => value
 * @return array cells (column id => value), unknown (the names no column has)
 */
function ws_ai_wk_cells_by_id($columns, $named)
{
    $ids = array();
    $shared = array();

    foreach ((array) $columns as $column_id => $column) {
        $name = mb_strtolower(trim((string) ($column['name'] ?? '')));
        $shared[$name] = isset($ids[$name]);
        $ids[$name] = (string) $column_id;
    }

    $ids = array_diff_key($ids, array_filter($shared), array('' => ''));

    foreach (array_keys((array) $columns) as $column_id) {
        $ids['column ' . (int) $column_id] = (string) $column_id;
    }

    $cells = array();
    $unknown = array();

    foreach ((array) $named as $name => $value) {
        $id = $ids[mb_strtolower(trim((string) $name))] ?? null;

        if ($id === null) {
            $unknown[] = (string) $name;

            continue;
        }

        $cells[$id] = ws_ai_wk_cell_sent($columns[$id] ?? array(), $value);
    }

    return array('cells' => $cells, 'unknown' => $unknown);
}

/**
 * The cells of a table_row change as it keeps them: under the table's own
 * column names and as the row will read back, so that what the card shows,
 * what is compared and what is written are one. A value the store refuses
 * stays as it was sent, and is refused by the row's own check. Pure but for
 * the site's decimal mark.
 *
 * @param array $columns column id => column
 * @param array $cells   column id => value (ws_ai_wk_cells_by_id())
 * @return array name => text
 */
function ws_ai_wk_cells_kept($columns, $cells)
{
    $names = ws_ai_wk_cell_names($columns);
    $out = array();

    foreach ((array) $cells as $column_id => $value) {
        $column = $columns[$column_id];
        $checked = ws_wtable_cell_check($column, $value);

        if ($checked['ok']) {
            $out[$names[$column_id]] = ws_ai_wk_cell_text($column, $checked['value']);
        } else {
            $out[$names[$column_id]] = is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
        }
    }

    return $out;
}

/**
 * The cells an assistant sent for a table row, made ready for the change
 * (ws_ai_wk_cells_kept()). A name the table has no column for is refused
 * with the ones it has, told only to who may change the table.
 *
 * @param array      $asker
 * @param array|null $record null for a new row
 * @param array      $fields the change's fields as they were sent
 * @return array error, fields
 */
function ws_ai_wk_cells_taken($asker, $record, $fields)
{
    $cells = $fields['cells'] ?? null;
    $cells = is_string($cells) ? json_decode($cells, true) : $cells;
    $table_id = is_array($record) ? (int) ($record['table_id'] ?? 0) : (int) (is_scalar($fields['table_id'] ?? 0) ? ($fields['table_id'] ?? 0) : 0);

    if (!is_array($cells) || empty($cells) || ($table_id <= 0)) {
        return array('error' => '', 'fields' => $fields);
    }

    $table = ws_wtable($table_id);

    if (!$table || !ws_wtable_may(ws_wtable_access($asker, $table), 'write')) {
        return array('error' => lang('There is no such table, or you may not change it.'), 'fields' => $fields);
    }

    $columns = ws_wtable_columns($table_id);
    $sent = ws_ai_wk_cells_by_id($columns, $cells);

    if (!empty($sent['unknown'])) {
        return array('error' => lang(array('string' => 'The table has no column {var:1}. Its columns are: {var:2}.', 'vars' => array(implode(', ', $sent['unknown']), implode(', ', array_keys(ws_ai_wk_cells_named($columns, array())))))), 'fields' => $fields);
    }

    $computed = array_filter(array_keys($sent['cells']), function ($column_id) use ($columns) {
        return !ws_wtable_type_stores((string) ($columns[$column_id]['type'] ?? ''));
    });

    if (!empty($computed)) {
        return array('error' => ws_ai_wk_table_refusal(array('errors' => array_fill_keys($computed, 'computed')), $columns), 'fields' => $fields);
    }

    $kept = ws_ai_wk_cells_kept($columns, $sent['cells']);

    // A new row has nothing to empty.
    if (!is_array($record)) {
        $kept = array_filter($kept, 'strlen') ?: $kept;
    }

    return array('error' => '', 'fields' => array('cells' => $kept) + $fields);
}

/**
 * A cell of a change in people's words: a person's name, an amount in its
 * column's currency, Yes or No, a record by its name.
 *
 * @param array      $column type, options
 * @param string     $text   ws_ai_wk_cell_text()
 * @param array|null $viewer whose card it is; null for a posted sentence,
 *                           where a record stays its tag
 * @return string
 */
function ws_ai_wk_cell_words($column, $text, $viewer = null)
{
    $type = (string) ($column['type'] ?? '');
    $checked = ws_wtable_cell_check($column, ws_ai_wk_cell_sent($column, (string) $text));
    $value = $checked['value'];

    if ($type === 'checkbox') {
        return $value ? lang('Yes') : lang('No');
    }

    if (!$checked['ok'] || ($value === null)) {
        return (string) $text;
    }

    if ($type === 'link') {
        $tag = '<#' . $value['kind'] . ':' . $value['id'] . '>';

        return is_array($viewer) ? ws_plain_text($viewer, $tag) : $tag;
    }

    if ($type === 'row') {
        $texts = is_array($viewer) ? ws_wtable_link_texts($viewer, array('c' => $column), array(array('cells' => array('c' => $value)))) : array();

        return (string) ($texts[$value] ?? ('#' . $value));
    }

    $shown = ws_wtable_screen_cell_text($column, $value, ($type === 'person') ? ws_people(array($value)) : array());

    // A sentence is posted: what a message would read as a tag goes.
    return is_array($viewer) ? $shown : ws_change_name_text($shown);
}

/**
 * The cells a table_row change sets, one row each under its column's name.
 *
 * @param string     $action
 * @param array      $item     from, to: name => text
 * @param int        $table_id 0 to take it from the row
 * @param int        $row_id
 * @param array|null $viewer   ws_ai_wk_cell_words()
 * @param int        $limit    characters of a value, 0 for all
 * @return array[] name, label, from, to, html
 */
function ws_ai_wk_cell_rows($action, $item, $table_id, $row_id, $viewer, $limit)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');

    if ($table_id <= 0) {
        $table_id = (int) db_value("SELECT table_id FROM ws_wtable_rows WHERE id = '" . (int) $row_id . "'");
    }

    $columns = ws_wtable_columns((int) $table_id);
    $ids = array_flip(ws_ai_wk_cell_names($columns));
    $from = (array) ($item['from'] ?? array());
    $rows = array();

    foreach ((array) ($item['to'] ?? array()) as $name => $text) {
        $old = (string) ($from[$name] ?? '');

        // An older card holds the row's other cells too.
        if (($action === 'update') && ($old === (string) $text)) {
            continue;
        }

        $column = $columns[$ids[$name] ?? ''] ?? array();
        $row = array('name' => 'cells', 'label' => (string) $name, 'html' => '')
            + ws_change_text_show(ws_change_text_stored(ws_ai_wk_cell_words($column, $old, $viewer), ws_ai_wk_cell_words($column, $text, $viewer)), $limit);
        $row['from'] = ($action === 'update') ? $row['from'] : '';
        $rows[] = $row;
    }

    return $rows;
}

/**
 * Whether a field of a change is the table a new row goes into. Pure.
 *
 * @param string $type
 * @param string $name
 * @return bool
 */
function ws_ai_wk_is_table($type, $name)
{
    return ($type === 'table_row') && ($name === 'table_id');
}

/**
 * The table a new row goes into as its card says it: by its name to who may
 * open it, by its number to anybody else.
 *
 * @param array $viewer
 * @param int   $table_id
 * @return string
 */
function ws_ai_wk_table_words($viewer, $table_id)
{
    $table = ws_wtable((int) $table_id);

    return ($table && ws_wtable_may(ws_wtable_access($viewer, $table), 'read')) ? (string) $table['name'] : ('#' . (int) $table_id);
}

/**
 * Why a flow cannot take this change as it is now: switched on only from
 * paused, off only from live, run only while live. Pure.
 *
 * @param string $status ws_flows.status (draft, live, paused, binned)
 * @param array  $values live, run
 * @return string '' when it can
 */
function ws_ai_wk_flow_refusal($status, $values)
{
    $status = (string) $status;

    if (array_key_exists('live', $values) && array_key_exists('run', $values) && !empty($values['run'])) {
        return lang('Switch a flow on or off, or run it, in one change at a time.');
    }

    if (array_key_exists('live', $values)) {
        if (!empty($values['live']) && ($status !== 'paused')) {
            return ($status === 'live') ? lang('The flow is already switched on.') : lang('Only a paused flow can be resumed.');
        }

        if (empty($values['live']) && ($status !== 'live')) {
            return lang('Only a live flow can be paused.');
        }
    }

    if (!empty($values['run']) && ($status !== 'live')) {
        return lang('Only a live flow can be run.');
    }

    if (array_key_exists('run', $values) && empty($values['run']) && !array_key_exists('live', $values)) {
        return lang('Nothing would change.');
    }

    return '';
}

/**
 * A plan item change's values as ws_event_save() takes them: about the
 * person who applies it when nobody is named, the end day the start day when
 * left out, the times only when not all day. Pure.
 *
 * @param array $values kind, title, note, start_date, end_date, all_day, start_time, end_time,
 *                      and those of ws_ai_pk_who_fields()
 * @return array the data, or error (a field whose value cannot be one)
 */
function ws_ai_wk_plan_data($values)
{
    foreach (array('start_time', 'end_time') as $field) {
        $time = trim((string) ($values[$field] ?? ''));

        if (($time !== '') && !preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
            return array('error' => $field);
        }
    }

    $start = (string) ($values['start_date'] ?? '');

    return ws_ai_pk_plan_kept_apart($values) + array(
        'id'            => 0,
        'kind'          => (string) (($values['kind'] ?? '') !== '' ? $values['kind'] : 'meeting'),
        'scope'         => (string) (($values['scope'] ?? '') !== '' ? $values['scope'] : 'people'),
        'department_id' => (int) ($values['department_id'] ?? 0),
        'people'        => (array) ($values['people'] ?? array()),
        'title'         => (string) ($values['title'] ?? ''),
        'note'          => (string) ($values['note'] ?? ''),
        'start'         => $start,
        'end'           => ((string) ($values['end_date'] ?? '') !== '') ? (string) $values['end_date'] : $start,
        'all_day'       => !empty($values['all_day']) ? 1 : 0,
        'start_time'    => empty($values['all_day']) ? trim((string) ($values['start_time'] ?? '')) : '',
        'end_time'      => empty($values['all_day']) ? trim((string) ($values['end_time'] ?? '')) : '',
    );
}

/**
 * What ws_change_record() adds to a record of these kinds: a table row's
 * cells by column name and its label, whether a flow is switched on, a plan
 * item's days, times and people, a person's own plan's with its roadmap, an
 * e-mail conversation's holder and name.
 *
 * @param string $type
 * @param array  $row  as read from the kind's table
 * @return array
 */
function ws_ai_wk_record_of($type, $row)
{
    if ($type === 'table_row') {
        $table = ws_wtable((int) $row['table_id']);
        $columns = ws_wtable_columns((int) $row['table_id']);
        $row['__cells'] = ws_ai_wk_cells_named($columns, ws_wtable_cells_decode($row['cells'] ?? null));
        $row['__label'] = ($table ? (string) $table['name'] : lang('Table')) . ' #' . ws_wtable_row_label($row);
    }

    if ($type === 'flow_state') {
        $row['__live'] = ((string) $row['status'] === 'live') ? 1 : 0;
    }

    if ($type === 'plan_item') {
        $row = ws_ai_pk_record_of($row);
    }

    if ($type === 'own_plan') {
        $row = ws_ai_pk_own_plan_record($row);
    }

    if ($type === 'mail_state') {
        $row = ws_ai_mk_record_of($row);
    }

    return ws_ai_tw_record_of($type, ws_ai_bk_record_of($type, ws_ai_tk_record_of($type, $row)));
}

/**
 * What else a change of these kinds must satisfy for the person who would
 * apply it, asked when it is proposed and again when it is applied: the
 * module's own write check, made with their rights.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @return string why not, or ''
 */
function ws_ai_wk_check($viewer, $type, $action, $record, $values)
{
    switch ($type) {
        // A file posted in a channel, a message's file edited (ai_file_kinds.php).
        case 'channel_file':
        case 'message_file':
            return ws_ai_wf_check($viewer, $type, $action, $record, $values);

        case 'mail_state':
            return ws_ai_mk_check($viewer, $record, $values);

        case 'table_row':
            $table = ws_wtable(($action === 'create') ? (int) ($values['table_id'] ?? 0) : (int) ($record['table_id'] ?? 0));

            if (!$table || !ws_wtable_may(ws_wtable_access($viewer, $table), 'write')) {
                return lang('There is no such table, or you may not change it.');
            }

            $cells = ws_ai_wk_cells_by_id(ws_wtable_columns((int) $table['id']), (array) ($values['cells'] ?? array()));

            if (!empty($cells['unknown'])) {
                return lang(array('string' => 'The table has no column {var:1}.', 'vars' => implode(', ', $cells['unknown'])));
            }

            $checked = ($action === 'create')
                ? ws_wtable_row_create_check($viewer, $table, array('cells' => $cells['cells']))
                : ws_wtable_row_update_check($viewer, $table, ws_wtable_row((int) $table['id'], (int) $record['id']), array('cells' => $cells['cells'], 'revision' => (int) ($record['revision'] ?? 0)));

            return $checked['ok'] ? '' : ws_ai_wk_table_refusal($checked, ws_wtable_columns((int) $table['id']));

        case 'flow_state':
            $flow = ws_flow_for($viewer, (int) ($record['id'] ?? 0), 'view');

            if (!$flow) {
                return lang('There is no such flow, or you may not read it.');
            }

            $refusal = ws_ai_wk_flow_refusal((string) $flow['status'], $values);

            if ($refusal !== '') {
                return $refusal;
            }

            if (!empty($values['run'])) {
                $checked = ws_flow_run_start_check($viewer, $flow, array());
            } else {
                $checked = !empty($values['live']) ? ws_flow_resume_check($viewer, $flow) : ws_flow_pause_check($viewer, $flow);
            }

            return $checked['ok'] ? '' : (string) $checked['error'];

        case 'plan_item':
            if ($action !== 'create') {
                return ws_ai_pk_check($viewer, $type, $action, $record, $values);
            }

            $data = ws_ai_wk_plan_data($values);

            if (isset($data['error'])) {
                return lang(array('string' => '{var:1} is a time as HH:MM.', 'vars' => $data['error']));
            }

            $checked = ws_event_save_check($viewer, $data);

            return $checked['ok'] ? '' : (string) $checked['error'];

        case 'memory':
            $channel = ws_channel((int) ($values['channel_id'] ?? 0));

            if (!$channel) {
                return lang('Name the channel whose memory it goes into.');
            }

            $checked = ws_memory_check($viewer, $channel, array('title' => $values['title'] ?? '', 'text' => $values['text'] ?? '', 'tags' => $values['tags'] ?? ''));

            return $checked['ok'] ? '' : (string) $checked['error'];

        case 'memory_record':
            return ws_memory_record_check($viewer, $action, $record, $values);

        case 'mail_reply':
            // A tag would be mailed as it is written.
            if (preg_match('/<[@#][a-z][a-z_]{1,40}:[0-9]{1,10}>/', (string) ($values['text'] ?? ''))) {
                return lang('The customer reads this text: write it without tags of people or records.');
            }

            if (!empty($values['send'])) {
                $checked = ws_mail_reply_check($viewer, (int) ($values['conversation_id'] ?? 0), (string) ($values['text'] ?? ''));

                return $checked['ok'] ? '' : ws_ai_wk_answer_refusal((string) $checked['error']);
            }

            $checked = ws_mail_draft_create_check($viewer, array('conversation_id' => (int) ($values['conversation_id'] ?? 0), 'text' => (string) ($values['text'] ?? '')));

            return $checked['ok'] ? '' : ws_mail_draft_error_text((string) $checked['error']);
    }

    return '';
}

/**
 * Why an answer to an e-mail does not leave. It stands on the change's card,
 * which every reader of its channel sees, so it names no address.
 *
 * @param string $error ws_mail_reply_check(), ws_mail_reply_send()
 * @return string
 */
function ws_ai_wk_answer_refusal($error)
{
    return ((string) $error === 'blocked')
        ? lang('Mail to this conversation\'s customer bounced or was refused, so it is not sent there.')
        : ws_mail_reply_error_text((string) $error);
}

/**
 * A data table's refusal in the table screen's words; cells refused one by
 * one name their column, and what it takes where the screen's words are for
 * a hand at its boxes.
 *
 * @param array $result  a ws_wtable_*_check() refusal
 * @param array $columns column id => column
 * @return string
 */
function ws_ai_wk_table_refusal($result, $columns = array())
{
    if (!function_exists('ws_wtable_screen_refusal_text')) {
        return lang(array('string' => 'Refused: {var:1}.', 'vars' => (string) ($result['error'] ?? '')));
    }

    $names = ws_ai_wk_cell_names($columns);
    $lines = array();

    foreach ((array) ($result['errors'] ?? array()) as $column_id => $code) {
        if (!isset($names[$column_id])) {
            continue;
        }

        $words = ws_wtable_screen_error_text((string) $code);

        if ($code === 'not_minor_units') {
            $words = lang('An amount is a whole number of minor units, such as 1250 for 12.50.');
        } elseif ($code === 'not_date') {
            $words = lang('A date is YYYY-MM-DD.');
        } elseif ($code === 'not_status') {
            $words .= ' ' . lang(array('string' => 'Choices: {var:1}.', 'vars' => implode(', ', array_column((array) ($columns[$column_id]['options']['choices'] ?? array()), 'label'))));
        }

        $lines[] = $names[$column_id] . ': ' . $words;
    }

    return $lines ? implode(' ', $lines) : ws_wtable_screen_refusal_text($result);
}

/* ---------------------------------------------------------------------------
   The writers (ws_change_write())
   --------------------------------------------------------------------------- */

/**
 * A row added to a table or changed, as the person who applies it, on the
 * row's revision as it is now: a row changed since the proposal meets the
 * check again with its new cells shown on the card.
 *
 * @return array ok, error, id (the row)
 */
function ws_change_write_table_row($viewer, $action, $record, $values)
{
    $table = ws_wtable(($action === 'create') ? (int) ($values['table_id'] ?? 0) : (int) ($record['table_id'] ?? 0));

    if (!$table) {
        return array('ok' => false, 'error' => lang('That table could not be found.'), 'id' => 0);
    }

    $cells = ws_ai_wk_cells_by_id(ws_wtable_columns((int) $table['id']), (array) ($values['cells'] ?? array()));

    if ($action === 'create') {
        $done = ws_wtable_row_create($viewer, $table, array('cells' => $cells['cells']));
        $id = (int) ($done['row_id'] ?? 0);
    } else {
        $row = ws_wtable_row((int) $table['id'], (int) $record['id']);
        $done = $row ? ws_wtable_row_update($viewer, $table, $row, array('cells' => $cells['cells'], 'revision' => (int) $row['revision'])) : ws_wtable_refusal('not_found', '', 404);
        $id = (int) ($record['id'] ?? 0);
    }

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => ws_ai_wk_table_refusal($done, ws_wtable_columns((int) $table['id'])), 'id' => 0);
    }

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A flow paused, resumed or run, as the person who applies it: a run's
 * starter and a resume's owner are theirs, as on the flow's own screen.
 *
 * @return array ok, error, id (the flow)
 */
function ws_change_write_flow_state($viewer, $action, $record, $values)
{
    $flow = ws_flow_for($viewer, (int) ($record['id'] ?? 0), 'view');

    if (!$flow) {
        return array('ok' => false, 'error' => lang('That flow could not be found.'), 'id' => 0);
    }

    if (!empty($values['run'])) {
        $done = ws_flow_run_start($viewer, $flow, array());
    } else {
        $done = !empty($values['live']) ? ws_flow_resume($viewer, $flow) : ws_flow_pause($viewer, $flow);
    }

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => (string) ($done['error'] ?? lang('That could not be saved.')), 'id' => 0);
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $flow['id']);
}

/**
 * A plan item made, about the person who applies it when nobody is named;
 * one changed or deleted is written in ai_plan_kinds.php.
 *
 * @return array ok, error, id (the item)
 */
function ws_change_write_plan_item($viewer, $action, $record, $values)
{
    if ($action !== 'create') {
        return ws_ai_pk_plan_write($viewer, $action, $record, $values);
    }

    $data = ws_ai_wk_plan_data($values);

    if (isset($data['error'])) {
        return array('ok' => false, 'error' => lang(array('string' => '{var:1} is a time as HH:MM.', 'vars' => $data['error'])), 'id' => 0);
    }

    $done = ws_event_save($viewer, $data);

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => (string) $done['error'], 'id' => 0);
    }

    ws_ai_pk_plan_keep(null, (int) $done['event_id']);

    return array('ok' => true, 'error' => '', 'id' => (int) $done['event_id'], 'bookings' => ws_ai_pk_plan_bookings($viewer, (int) $done['event_id']));
}

/**
 * An entry of a channel's memory, written by the person who applies it.
 *
 * @return array ok, error, id (the entry)
 */
function ws_change_write_memory($viewer, $action, $record, $values)
{
    $channel = ws_channel((int) ($values['channel_id'] ?? 0));
    $checked = $channel ? ws_memory_check($viewer, $channel, array('title' => $values['title'] ?? '', 'text' => $values['text'] ?? '', 'tags' => $values['tags'] ?? '')) : null;

    if (!$checked || !$checked['ok']) {
        return array('ok' => false, 'error' => $checked ? (string) $checked['error'] : lang('Name the channel whose memory it goes into.'), 'id' => 0);
    }

    $id = ws_memory_save((int) $channel['id'], $checked['values'], 'user', (int) $viewer['id']);

    return array('ok' => ($id > 0), 'error' => ($id > 0) ? '' : lang('That could not be saved.'), 'id' => (int) $id);
}

/**
 * An answer to an e-mail conversation: kept as a draft for the person who
 * applies it, or with send sent now in their name (ws_mail_reply_send(), as
 * the Site API's reply route sends). The draft names Pinegrap AI as the
 * application it came through, on the Drafts view.
 *
 * @return array ok, error, id (the conversation)
 */
function ws_change_write_mail_reply($viewer, $action, $record, $values)
{
    $conversation_id = (int) ($values['conversation_id'] ?? 0);
    $text = (string) ($values['text'] ?? '');

    if (!empty($values['send'])) {
        $sent = ws_mail_reply_send($viewer, $conversation_id, $text);

        return empty($sent['ok'])
            ? array('ok' => false, 'error' => ws_ai_wk_answer_refusal((string) $sent['error']), 'id' => 0)
            : array('ok' => true, 'error' => '', 'id' => $conversation_id);
    }

    $checked = ws_mail_draft_create_check($viewer, array('conversation_id' => $conversation_id, 'text' => $text));

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => ws_mail_draft_error_text((string) $checked['error']), 'id' => 0);
    }

    $id = ws_mail_draft_insert($viewer, $checked, time());

    if ($id <= 0) {
        return array('ok' => false, 'error' => lang('The draft could not be kept.'), 'id' => 0);
    }

    if (function_exists('ws_mail_draft_keep_app') && function_exists('ws_ai_config')) {
        ws_mail_draft_keep_app($id, (int) ws_ai_config()['app_id']);
    }

    return array('ok' => true, 'error' => '', 'id' => $conversation_id);
}
