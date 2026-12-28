<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's own board columns (code name "stage").
 *
 * A column is a named place on one channel's board, tied to one of the five
 * task statuses (ws_task_statuses()). Several columns may share "To do",
 * "In progress", "Waiting" or "Done"; "Cancelled" keeps one, renamed and
 * recoloured at most. A channel that made no column has no rows: its board
 * draws the five statuses, and the first change writes the five rows before
 * the change itself.
 *
 * The status stays the task's truth: a task put in a column takes the
 * column's status through ws_task_set_status(), the one door of a status
 * change. A status set anywhere else puts the task in the first column of
 * that status (ws_tasks.stage_id 0 reads so). A move inside one status
 * changes no status and sends only workspace.task.column_changed.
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
 * The most columns a channel's board holds (the board's width on a laptop).
 */
define('WS_CHANNEL_STAGES_MAX', 12);

/**
 * The longest name of a column, in characters.
 */
define('WS_CHANNEL_STAGE_NAME_MAX', 60);

/**
 * The highest work limit a column takes; 0 is none.
 */
define('WS_CHANNEL_STAGE_LIMIT_MAX', 999);

/**
 * Are the table and the task's column there (upgrade 11.0.303)?
 *
 * @return bool
 */
function ws_channel_stages_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_channel_stages') && pg_schema_has('ws_tasks', 'stage_id');
    }

    return $ready;
}

/**
 * The eight tones a column takes. Pure.
 *
 * @return string[]
 */
function ws_channel_stage_tones()
{
    return array('gray', 'blue', 'teal', 'green', 'amber', 'orange', 'rose', 'violet');
}

/**
 * The tone a status's column starts with, as the task drawer's status pill
 * draws it. Pure.
 *
 * @param string $status
 * @return string
 */
function ws_channel_stage_status_tone($status)
{
    $tones = array('todo' => 'gray', 'doing' => 'blue', 'waiting' => 'amber', 'done' => 'teal', 'cancelled' => 'rose');

    return $tones[(string) $status] ?? 'gray';
}

/**
 * The statuses that keep a single column: renamed and recoloured at most,
 * never a second one. Pure.
 *
 * @return string[]
 */
function ws_channel_stage_single_statuses()
{
    return array('cancelled');
}

/**
 * Does a column of this status take a work limit? A finished or cancelled
 * column takes none. Pure.
 *
 * @param string $status
 * @return bool
 */
function ws_channel_stage_takes_limit($status)
{
    return in_array((string) $status, array('todo', 'doing', 'waiting'), true);
}

/**
 * The five columns a channel's board draws before it made any: one a
 * status, named and toned as the status. Their id is 0. Pure.
 *
 * @param array $statuses status => label (ws_task_statuses())
 * @return array[]
 */
function ws_channel_stages_defaults($statuses)
{
    $rows = array();
    $position = 0;

    foreach ((array) $statuses as $status => $label) {
        $rows[] = array(
            'id'         => 0,
            'name'       => (string) $label,
            'status'     => (string) $status,
            'position'   => $position++,
            'tone'       => ws_channel_stage_status_tone($status),
            'work_limit' => 0,
        );
    }

    return $rows;
}

/**
 * Columns in the board's order: by position, then by id. Pure.
 *
 * @param array[] $stages
 * @return array[]
 */
function ws_channel_stages_sorted($stages)
{
    $stages = array_values((array) $stages);

    usort($stages, function ($a, $b) {
        $by = (int) $a['position'] - (int) $b['position'];

        return ($by !== 0) ? $by : ((int) $a['id'] - (int) $b['id']);
    });

    return $stages;
}

/**
 * The first column of a status, or null when none stands for it. Pure.
 *
 * @param array[] $stages in the board's order
 * @param string  $status
 * @return array|null
 */
function ws_channel_stage_first($stages, $status)
{
    foreach ((array) $stages as $stage) {
        if ((string) $stage['status'] === (string) $status) {
            return $stage;
        }
    }

    return null;
}

/**
 * The column a task stands in: its own when that column is still there and
 * stands for the task's status, else the first column of its status. Null
 * for a channel with no columns. Pure.
 *
 * @param array[] $stages   in the board's order
 * @param string  $status   the task's status
 * @param int     $stage_id ws_tasks.stage_id
 * @return array|null
 */
function ws_channel_stage_of_task($stages, $status, $stage_id)
{
    $stage_id = (int) $stage_id;

    if ($stage_id > 0) {
        foreach ((array) $stages as $stage) {
            if (((int) $stage['id'] === $stage_id) && ((string) $stage['status'] === (string) $status)) {
                return $stage;
            }
        }
    }

    return ws_channel_stage_first($stages, $status);
}

/**
 * Finds a column by its id, or by a status key for the first column of that
 * status (what a board that made no column yet names). Pure.
 *
 * @param array[]    $stages in the board's order
 * @param int|string $ref
 * @return array|null
 */
function ws_channel_stage_find($stages, $ref)
{
    if (is_int($ref) || ctype_digit((string) $ref)) {
        foreach ((array) $stages as $stage) {
            if (((int) $stage['id'] === (int) $ref) && ((int) $ref > 0)) {
                return $stage;
            }
        }

        return null;
    }

    return ws_channel_stage_first($stages, (string) $ref);
}

/**
 * Where a new column of a status goes: after the last column of that
 * status, or at the end when none stands for it. Pure.
 *
 * @param array[] $stages in the board's order
 * @param string  $status
 * @return int the index in $stages it is put at
 */
function ws_channel_stage_insert_at($stages, $status)
{
    $at = count((array) $stages);

    foreach (array_values((array) $stages) as $index => $stage) {
        if ((string) $stage['status'] === (string) $status) {
            $at = $index + 1;
        }
    }

    return $at;
}

/**
 * The column that takes the tasks of a deleted one: the nearest column of
 * the same status on its left, else the nearest on its right. Null when it
 * is the last column of its status, which cannot be deleted. Pure.
 *
 * @param array[] $stages   in the board's order
 * @param int     $stage_id
 * @return array|null
 */
function ws_channel_stage_heir($stages, $stage_id)
{
    $stages = array_values((array) $stages);
    $at = null;

    foreach ($stages as $index => $stage) {
        if ((int) $stage['id'] === (int) $stage_id) {
            $at = $index;
        }
    }

    if ($at === null) {
        return null;
    }

    $status = (string) $stages[$at]['status'];

    for ($index = $at - 1; $index >= 0; $index--) {
        if ((string) $stages[$index]['status'] === $status) {
            return $stages[$index];
        }
    }

    for ($index = $at + 1; $index < count($stages); $index++) {
        if ((string) $stages[$index]['status'] === $status) {
            return $stages[$index];
        }
    }

    return null;
}

/**
 * A column's name as kept: spaces folded, cut at the longest name. Pure.
 *
 * @param string $name
 * @return string
 */
function ws_channel_stage_clean_name($name)
{
    $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));

    return function_exists('mb_substr') ? mb_substr($name, 0, WS_CHANNEL_STAGE_NAME_MAX, 'UTF-8') : substr($name, 0, WS_CHANNEL_STAGE_NAME_MAX);
}

/**
 * Whether a new column may be added, and its clean values. Pure: the
 * channel's columns (or its five defaults) are handed in.
 *
 * @param array[] $stages   in the board's order
 * @param array   $data     name, status, tone (optional), work_limit (optional)
 * @param array   $statuses status => label (ws_task_statuses())
 * @return array ok, error, field, clean (name, status, tone, work_limit), at
 */
function ws_channel_stage_add_rules($stages, $data, $statuses)
{
    $fail = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'clean' => array(), 'at' => 0);
    };

    if (count((array) $stages) >= WS_CHANNEL_STAGES_MAX) {
        return $fail(lang(array('string' => 'A board holds at most {var:1} columns.', 'vars' => WS_CHANNEL_STAGES_MAX)), '');
    }

    $name = ws_channel_stage_clean_name($data['name'] ?? '');

    if ($name === '') {
        return $fail(lang('Give the column a name.'), 'name');
    }

    $status = (string) ($data['status'] ?? '');

    if (!isset($statuses[$status])) {
        return $fail(lang('That is not a task status.'), 'status');
    }

    if (in_array($status, ws_channel_stage_single_statuses(), true)) {
        return $fail(lang(array('string' => '"{var:1}" keeps a single column.', 'vars' => $statuses[$status])), 'status');
    }

    $tone = (string) ($data['tone'] ?? '');

    if ($tone === '') {
        $tone = ws_channel_stage_status_tone($status);
    } elseif (!in_array($tone, ws_channel_stage_tones(), true)) {
        return $fail(lang('That is not a colour of the board.'), 'tone');
    }

    $limit = ws_channel_stage_limit_rule($data['work_limit'] ?? 0, $status);

    if (!$limit['ok']) {
        return $fail($limit['error'], 'work_limit');
    }

    return array(
        'ok'    => true,
        'error' => '',
        'field' => '',
        'clean' => array('name' => $name, 'status' => $status, 'tone' => $tone, 'work_limit' => $limit['value']),
        'at'    => ws_channel_stage_insert_at($stages, $status),
    );
}

/**
 * A work limit as kept: a whole number from 0 (none) to the highest; a
 * finished or cancelled column takes none. Pure.
 *
 * @param mixed  $value
 * @param string $status the column's status
 * @return array ok, error, value
 */
function ws_channel_stage_limit_rule($value, $status)
{
    $value = trim((string) $value);

    if ($value === '') {
        $value = '0';
    }

    if (!ctype_digit($value) || ((int) $value > WS_CHANNEL_STAGE_LIMIT_MAX)) {
        return array('ok' => false, 'error' => lang(array('string' => 'A work limit is a whole number up to {var:1}.', 'vars' => WS_CHANNEL_STAGE_LIMIT_MAX)), 'value' => 0);
    }

    if (((int) $value > 0) && !ws_channel_stage_takes_limit($status)) {
        return array('ok' => false, 'error' => lang('A finished or cancelled column takes no work limit.'), 'value' => 0);
    }

    return array('ok' => true, 'error' => '', 'value' => (int) $value);
}

/**
 * Whether a column may be renamed, recoloured or given a work limit, and
 * the clean values of what changes. Its status never changes. Pure.
 *
 * @param array $stage the column
 * @param array $data  name, tone, work_limit: each optional
 * @return array ok, error, field, clean
 */
function ws_channel_stage_change_rules($stage, $data)
{
    $fail = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'clean' => array());
    };

    $clean = array();

    if (array_key_exists('name', (array) $data)) {
        $clean['name'] = ws_channel_stage_clean_name($data['name']);

        if ($clean['name'] === '') {
            return $fail(lang('Give the column a name.'), 'name');
        }
    }

    if (array_key_exists('tone', (array) $data)) {
        $clean['tone'] = (string) $data['tone'];

        if (!in_array($clean['tone'], ws_channel_stage_tones(), true)) {
            return $fail(lang('That is not a colour of the board.'), 'tone');
        }
    }

    if (array_key_exists('work_limit', (array) $data)) {
        $limit = ws_channel_stage_limit_rule($data['work_limit'], $stage['status']);

        if (!$limit['ok']) {
            return $fail($limit['error'], 'work_limit');
        }

        $clean['work_limit'] = $limit['value'];
    }

    if (empty($clean)) {
        return $fail(lang('Nothing to change.'), '');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'clean' => $clean);
}

/**
 * The board's columns after one moves a place left (-1) or right (1) among
 * the columns of its status, as the list of their ids. Pure.
 *
 * @param array[] $stages    in the board's order
 * @param int     $stage_id
 * @param int     $direction -1 or 1
 * @return array ok, error, order (int[])
 */
function ws_channel_stage_move_rules($stages, $stage_id, $direction)
{
    $ids = array_map(function ($stage) {
        return (int) $stage['id'];
    }, array_values((array) $stages));

    $at = array_search((int) $stage_id, $ids, true);
    $direction = ((int) $direction < 0) ? -1 : 1;

    if ($at === false) {
        return array('ok' => false, 'error' => lang('That column is not on this board.'), 'order' => $ids);
    }

    $to = $at + $direction;
    $stages = array_values((array) $stages);

    // A column moves among the columns of its own status only: the board
    // draws the statuses in their fixed order.
    if (($to < 0) || ($to >= count($ids)) || ((string) $stages[$to]['status'] !== (string) $stages[$at]['status'])) {
        return array('ok' => false, 'error' => lang('The column cannot move further.'), 'order' => $ids);
    }

    $ids[$at] = $ids[$to];
    $ids[$to] = (int) $stage_id;

    return array('ok' => true, 'error' => '', 'order' => $ids);
}

/**
 * Whether a column may be deleted, and the column that takes its tasks. The
 * last column of a status stays. Pure.
 *
 * @param array[] $stages   in the board's order
 * @param int     $stage_id
 * @return array ok, error, heir (the column, or null)
 */
function ws_channel_stage_delete_rules($stages, $stage_id)
{
    if (ws_channel_stage_find($stages, (int) $stage_id) === null) {
        return array('ok' => false, 'error' => lang('That column is not on this board.'), 'heir' => null);
    }

    $heir = ws_channel_stage_heir($stages, $stage_id);

    if ($heir === null) {
        return array('ok' => false, 'error' => lang('The last column of a status cannot be deleted.'), 'heir' => null);
    }

    return array('ok' => true, 'error' => '', 'heir' => $heir);
}

/**
 * A channel's own columns in the board's order; empty when it made none or
 * before the upgrade. Kept for the request.
 *
 * @param int $channel_id
 * @return array[] id, name, status, position, tone, work_limit
 */
function ws_channel_stages($channel_id)
{
    $cache = &ws_channel_stages_cache();
    $channel_id = (int) $channel_id;

    if ($channel_id <= 0 || !ws_channel_stages_ready()) {
        return array();
    }

    if (!isset($cache[$channel_id])) {
        ws_channel_stages_read(array($channel_id));
    }

    return $cache[$channel_id];
}

/**
 * Reads the own columns of several channels in one query and keeps them for
 * the request; the ones kept already are not read again.
 *
 * @param int[] $channel_ids
 */
function ws_channel_stages_read($channel_ids)
{
    $cache = &ws_channel_stages_cache();
    $wanted = array_diff(array_map('intval', (array) $channel_ids), array_keys($cache));

    if (empty($wanted) || !ws_channel_stages_ready()) {
        return;
    }

    $cache += array_fill_keys($wanted, array());

    foreach ((array) db_items("SELECT id, channel_id, name, status, position, tone, work_limit FROM ws_channel_stages
        WHERE channel_id IN (" . implode(',', $wanted) . ") ORDER BY position, id") as $row) {
        $cache[(int) $row['channel_id']][] = array(
            'id'         => (int) $row['id'],
            'name'       => (string) $row['name'],
            'status'     => (string) $row['status'],
            'position'   => (int) $row['position'],
            'tone'       => (string) $row['tone'],
            'work_limit' => (int) $row['work_limit'],
        );
    }
}

/**
 * The request's kept columns, channel id => rows.
 *
 * @return array
 */
function &ws_channel_stages_cache()
{
    static $cache = array();

    return $cache;
}

/**
 * Forgets a channel's kept columns after a write.
 *
 * @param int $channel_id
 */
function ws_channel_stages_forget($channel_id)
{
    $cache = &ws_channel_stages_cache();

    unset($cache[(int) $channel_id]);
}

/**
 * The columns a channel's board draws: its own, or the five statuses when
 * it made none (id 0). Empty for a channel without a board.
 *
 * @param array $channel
 * @return array[]
 */
function ws_channel_stages_view($channel)
{
    if (!ws_channel_board_available($channel)) {
        return array();
    }

    $own = ws_channel_stages($channel['id']);

    return !empty($own) ? $own : ws_channel_stages_defaults(ws_task_statuses());
}

/**
 * The column a task stands in, or null when its channel made no column or
 * has no board.
 *
 * @param array $task
 * @return array|null
 */
function ws_task_stage($task)
{
    $stages = ws_channel_stages((int) ($task['channel_id'] ?? 0));

    if (empty($stages)) {
        return null;
    }

    return ws_channel_stage_of_task($stages, (string) $task['status'], (int) ($task['stage_id'] ?? 0));
}

/**
 * Who may manage a channel's columns, and the channel's own rows, written
 * with its five defaults first when it made none.
 *
 * @param array $viewer
 * @param array $channel
 * @return array ok, error
 */
function ws_channel_stages_manage_check($viewer, $channel)
{
    if (!ws_channel_stages_ready()) {
        return array('ok' => false, 'error' => lang('The board columns arrive with the next update.'));
    }

    if (!ws_channel_board_available($channel)) {
        return array('ok' => false, 'error' => lang('This channel has no board.'));
    }

    if (!ws_can_manage_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('You cannot change this channel\'s settings.'));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * The name of the lock a channel's five columns are written under. GET_LOCK
 * names belong to the whole database server, so the database is part of
 * the name; hashed, so it stays within the 64 characters a name may have.
 * Pure.
 *
 * @param int    $channel_id
 * @param string $database the database's name and host
 * @return string
 */
function ws_channel_stages_lock_name($channel_id, $database)
{
    return 'pg_ws_stages_' . md5((string) $database . ':' . (int) $channel_id);
}

/**
 * Writes the five columns of a channel that made none, so the first change
 * has rows to change. Does nothing when the channel has its own.
 *
 * The column writes run with the session closed, so two of them at once
 * (two colours pressed quickly, two managers) could each find no rows and
 * each write the five: ten columns, two "Cancelled". The rows are read
 * again and written under one named lock a channel.
 *
 * @param array $viewer
 * @param array $channel
 * @return array[] the channel's columns
 */
function ws_channel_stages_ensure($viewer, $channel)
{
    $stages = ws_channel_stages($channel['id']);

    if (!empty($stages)) {
        return $stages;
    }

    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");
    $lock = ws_channel_stages_lock_name($channel['id'], $database);
    $locked = ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") === 1);

    // Another write may have made them while this one waited.
    ws_channel_stages_forget($channel['id']);

    if (empty(ws_channel_stages($channel['id']))) {
        $now = time();

        foreach (ws_channel_stages_defaults(ws_task_statuses()) as $row) {
            db_q("INSERT INTO ws_channel_stages (channel_id, name, status, position, tone, work_limit, created_by, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)", array((int) $channel['id'], $row['name'], $row['status'], $row['position'], $row['tone'], (int) $viewer['id'], $now, $now));
        }
    }

    if ($locked) {
        db("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }

    ws_channel_stages_forget($channel['id']);

    return ws_channel_stages($channel['id']);
}

/**
 * Whether a column may be added to a channel's board.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $data name, status, tone, work_limit
 * @return array ok, error, field, clean, at
 */
function ws_channel_stage_add_check($viewer, $channel, $data)
{
    $check = ws_channel_stages_manage_check($viewer, $channel);

    if (!$check['ok']) {
        return $check + array('field' => '', 'clean' => array(), 'at' => 0);
    }

    return ws_channel_stage_add_rules(ws_channel_stages_view($channel), $data, ws_task_statuses());
}

/**
 * Adds a column after the last column of its status.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $data name, status, tone, work_limit
 * @return array ok, error, field, stage
 */
function ws_channel_stage_add($viewer, $channel, $data)
{
    $check = ws_channel_stage_add_check($viewer, $channel, $data);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'field' => $check['field'], 'stage' => null);
    }

    $stages = ws_channel_stages_ensure($viewer, $channel);
    $clean = $check['clean'];
    $at = ws_channel_stage_insert_at($stages, $clean['status']);
    $now = time();

    db_q("INSERT INTO ws_channel_stages (channel_id, name, status, position, tone, work_limit, created_by, created_at, updated_at)
        VALUES (?, ?, ?, 0, ?, ?, ?, ?, ?)", array((int) $channel['id'], $clean['name'], $clean['status'], $clean['tone'], $clean['work_limit'], (int) $viewer['id'], $now, $now));

    $new_id = (int) db_value("SELECT LAST_INSERT_ID()");
    $order = array_map(function ($stage) {
        return (int) $stage['id'];
    }, $stages);

    array_splice($order, $at, 0, array($new_id));
    ws_channel_stages_write_order($channel, $order);
    ws_board_changed_announce($channel['id'], 'column', 'created', $new_id, $viewer['id']);

    return array('ok' => true, 'error' => '', 'field' => '', 'stage' => ws_channel_stage_find(ws_channel_stages($channel['id']), $new_id));
}

/**
 * Writes the columns' positions in the given order.
 *
 * @param array $channel
 * @param int[] $order the column ids, left to right
 */
function ws_channel_stages_write_order($channel, $order)
{
    $now = time();

    foreach (array_values((array) $order) as $position => $id) {
        db_q("UPDATE ws_channel_stages SET position = ?, updated_at = ? WHERE id = ? AND channel_id = ? AND position <> ?",
            array($position, $now, (int) $id, (int) $channel['id'], $position));
    }

    ws_channel_stages_forget($channel['id']);
}

/**
 * Whether a column may be renamed, recoloured or given a work limit.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param int|string $ref  the column's id, or a status key for its first column
 * @param array      $data name, tone, work_limit
 * @return array ok, error, field, clean, stage
 */
function ws_channel_stage_change_check($viewer, $channel, $ref, $data)
{
    $check = ws_channel_stages_manage_check($viewer, $channel);

    if (!$check['ok']) {
        return $check + array('field' => '', 'clean' => array(), 'stage' => null);
    }

    $stage = ws_channel_stage_find(ws_channel_stages_view($channel), $ref);

    if ($stage === null) {
        return array('ok' => false, 'error' => lang('That column is not on this board.'), 'field' => '', 'clean' => array(), 'stage' => null);
    }

    return ws_channel_stage_change_rules($stage, $data) + array('stage' => $stage);
}

/**
 * Renames, recolours or sets the work limit of a column.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param int|string $ref
 * @param array      $data
 * @return array ok, error, field, stage
 */
function ws_channel_stage_change($viewer, $channel, $ref, $data)
{
    $check = ws_channel_stage_change_check($viewer, $channel, $ref, $data);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'field' => $check['field'], 'stage' => null);
    }

    $stage = ws_channel_stage_find(ws_channel_stages_ensure($viewer, $channel), ((int) $check['stage']['id'] > 0) ? (int) $check['stage']['id'] : $check['stage']['status']);
    $sets = array();
    $values = array();

    foreach ($check['clean'] as $field => $value) {
        $sets[] = $field . ' = ?';
        $values[] = $value;
    }

    $values[] = time();
    $values[] = (int) $stage['id'];
    $values[] = (int) $channel['id'];

    db_q("UPDATE ws_channel_stages SET " . implode(', ', $sets) . ", updated_at = ? WHERE id = ? AND channel_id = ?", $values);
    ws_channel_stages_forget($channel['id']);
    ws_board_changed_announce($channel['id'], 'column', 'updated', $stage['id'], $viewer['id']);

    return array('ok' => true, 'error' => '', 'field' => '', 'stage' => ws_channel_stage_find(ws_channel_stages($channel['id']), (int) $stage['id']));
}

/**
 * Whether a column may move a place left (-1) or right (1).
 *
 * @param array      $viewer
 * @param array      $channel
 * @param int|string $ref
 * @param int        $direction
 * @return array ok, error, order
 */
function ws_channel_stage_move_check($viewer, $channel, $ref, $direction)
{
    $check = ws_channel_stages_manage_check($viewer, $channel);

    if (!$check['ok']) {
        return $check + array('order' => array());
    }

    $stages = ws_channel_stages_view($channel);
    $stage = ws_channel_stage_find($stages, $ref);

    if ($stage === null) {
        return array('ok' => false, 'error' => lang('That column is not on this board.'), 'order' => array());
    }

    // The five defaults all have id 0: their places stand for them.
    $keyed = array();

    foreach ($stages as $index => $row) {
        $keyed[] = array('id' => ((int) $row['id'] > 0) ? (int) $row['id'] : -($index + 1)) + $row;
    }

    $own = ((int) $stage['id'] > 0) ? (int) $stage['id'] : -(array_search($stage, $stages, true) + 1);

    return ws_channel_stage_move_rules($keyed, $own, $direction);
}

/**
 * Moves a column a place left (-1) or right (1).
 *
 * @param array      $viewer
 * @param array      $channel
 * @param int|string $ref
 * @param int        $direction
 * @return array ok, error
 */
function ws_channel_stage_move($viewer, $channel, $ref, $direction)
{
    $check = ws_channel_stage_move_check($viewer, $channel, $ref, $direction);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error']);
    }

    $stages = ws_channel_stages_ensure($viewer, $channel);
    $order = array();

    // A default column (a negative place) is the row written at that place.
    foreach ($check['order'] as $id) {
        $order[] = ($id > 0) ? $id : (int) $stages[-$id - 1]['id'];
    }

    // The column named before the move: a status key names the first
    // column of that status, which the move may change.
    $moved = ws_channel_stage_find($stages, $ref);

    ws_channel_stages_write_order($channel, $order);
    ws_board_changed_announce($channel['id'], 'column', 'moved', $moved ? (int) $moved['id'] : 0, $viewer['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * Whether a column may be deleted, and the column its tasks go to.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param int|string $ref
 * @return array ok, error, stage, heir
 */
function ws_channel_stage_delete_check($viewer, $channel, $ref)
{
    $check = ws_channel_stages_manage_check($viewer, $channel);

    if (!$check['ok']) {
        return $check + array('stage' => null, 'heir' => null);
    }

    // A board that made no column has one column a status: none may go.
    $stages = ws_channel_stages($channel['id']);
    $stage = ws_channel_stage_find($stages, $ref);

    if ($stage === null) {
        $default = ws_channel_stage_find(ws_channel_stages_view($channel), $ref);

        return array('ok' => false, 'error' => ($default !== null) ? lang('The last column of a status cannot be deleted.') : lang('That column is not on this board.'), 'stage' => null, 'heir' => null);
    }

    return ws_channel_stage_delete_rules($stages, (int) $stage['id']) + array('stage' => $stage);
}

/**
 * Deletes a column; its tasks go to the column ws_channel_stage_heir()
 * names, with no status change and no task event, since their status
 * stays. They are touched, so changed_since and the board's stamp see the
 * move, and the board announces workspace.board.changed.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param int|string $ref
 * @return array ok, error, heir
 */
function ws_channel_stage_delete($viewer, $channel, $ref)
{
    $check = ws_channel_stage_delete_check($viewer, $channel, $ref);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'heir' => null);
    }

    // Their places counted from the deleted column's top: they stand first
    // in the other one, as cards never placed by hand (board_place.php).
    db_q("UPDATE ws_tasks SET stage_id = ?" . (ws_board_place_ready() ? ', board_position = 0' : '') . ", updated_at = ? WHERE channel_id = ? AND stage_id = ?", array((int) $check['heir']['id'], time(), (int) $channel['id'], (int) $check['stage']['id']));
    db_q("DELETE FROM ws_channel_stages WHERE id = ? AND channel_id = ?", array((int) $check['stage']['id'], (int) $channel['id']));
    ws_channel_stages_forget($channel['id']);

    $order = array();

    foreach (ws_channel_stages($channel['id']) as $stage) {
        $order[] = (int) $stage['id'];
    }

    ws_channel_stages_write_order($channel, $order);
    ws_board_changed_announce($channel['id'], 'column', 'deleted', $check['stage']['id'], $viewer['id']);

    return array('ok' => true, 'error' => '', 'heir' => $check['heir']);
}

/**
 * Whether a person may put a task in a column: the column is on the task's
 * channel's board, and the status it stands for passes
 * ws_task_set_status_check().
 *
 * @param array      $viewer
 * @param array      $task
 * @param int|string $ref the column's id, or a status key for its first column
 * @return array ok, error, stage
 */
function ws_task_set_stage_check($viewer, $task, $ref)
{
    $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;

    if (!ws_channel_stages_ready() || !ws_channel_board_available($channel)) {
        return array('ok' => false, 'error' => lang('This task\'s channel has no board.'), 'stage' => null);
    }

    $stage = ws_channel_stage_find(ws_channel_stages_view($channel), $ref);

    if ($stage === null) {
        return array('ok' => false, 'error' => lang('That column is not on this board.'), 'stage' => null);
    }

    return ws_task_set_status_check($viewer, $task, $stage['status']) + array('stage' => $stage);
}

/**
 * Puts a task in a column. A column of another status moves the task to
 * that status through ws_task_set_status(), refusals, bell lines and status
 * events included; a move inside one status sends only
 * workspace.task.column_changed.
 *
 * @param array      $viewer
 * @param array      $task
 * @param int|string $ref
 * @return array ok, error
 */
function ws_task_set_stage($viewer, $task, $ref)
{
    $check = ws_task_set_stage_check($viewer, $task, $ref);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error']);
    }

    $stage = $check['stage'];

    if ((string) $stage['status'] !== (string) $task['status']) {
        return ws_task_set_status($viewer, $task, $stage['status'], (int) $stage['id']);
    }

    if ((int) $stage['id'] === (int) ($task['stage_id'] ?? 0)) {
        return array('ok' => true, 'error' => '');
    }

    // In another column it stands first, as a card never placed by hand
    // (board_place.php).
    db_q("UPDATE ws_tasks SET stage_id = ?" . (ws_board_place_ready() ? ', board_position = 0' : '') . ", updated_at = ? WHERE id = ?", array((int) $stage['id'], time(), (int) $task['id']));

    ws_task_stage_announce($viewer, $task, ws_task($task['id']));

    return array('ok' => true, 'error' => '');
}

/**
 * Announces workspace.task.column_changed when the column a task stands in
 * is another than before: to the webhooks and to the flows waiting on it.
 *
 * @param array      $viewer
 * @param array      $before the task before the change
 * @param array|null $after  the task after it
 */
function ws_task_stage_announce($viewer, $before, $after)
{
    if (!is_array($after)) {
        return;
    }

    $old = ws_task_stage($before);
    $new = ws_task_stage($after);

    if (($new === null) || (($old !== null) && ((int) $old['id'] === (int) $new['id']))) {
        return;
    }

    $assignees = ws_task_assignee_ids($after['id']);
    $previous = array(
        'previous_stage_id'   => ($old !== null) ? (int) $old['id'] : 0,
        'previous_stage_name' => ($old !== null) ? (string) $old['name'] : null,
    );

    pg_announce('workspace.task.column_changed', ws_task_event_payload($after, $assignees) + $previous);

    if (function_exists('ws_event')) {
        ws_event('workspace.task.column_changed', ws_task_event_payload($after, $assignees) + $previous + array('actor_id' => (int) $viewer['id']));
    }
}

/**
 * The column fields every task event and the task's brief carry: the id of
 * the column it stands in (0 when its channel made none) and its name.
 *
 * @param array $task
 * @return array stage_id, stage_name
 */
function ws_task_stage_fields($task)
{
    $stage = ws_task_stage($task);

    return array(
        'stage_id'   => ($stage !== null) ? (int) $stage['id'] : 0,
        'stage_name' => ($stage !== null) ? (string) $stage['name'] : null,
    );
}

/**
 * The name a task's column adds where a task shows outside its own column
 * (My Tasks, the List view, a card grouped by person or date): the column's
 * name, or '' when the channel made no column or the column is named as its
 * status, so the status alone says it. The status's English name counts too:
 * a column written by ws_channel_stages_ensure() in one language and read in
 * another still reads as its status. Pure.
 *
 * @param array|null $stage        the task's column (ws_task_stage())
 * @param string     $status_label the task's status as it reads
 * @return string
 */
function ws_channel_stage_chip($stage, $status_label)
{
    if (!is_array($stage) || ((int) ($stage['id'] ?? 0) <= 0)) {
        return '';
    }

    $name = trim((string) ($stage['name'] ?? ''));
    $lower = function ($text) {
        return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    };

    $english = array('todo' => 'To do', 'doing' => 'In progress', 'waiting' => 'Waiting', 'done' => 'Done', 'cancelled' => 'Cancelled');
    $same = array($lower(trim((string) $status_label)), $lower($english[(string) ($stage['status'] ?? '')] ?? ''));

    if (($name === '') || in_array($lower($name), $same, true)) {
        return '';
    }

    return $name;
}

/**
 * What a task's brief adds about its column to the event fields: the
 * column's tone and the name it shows outside its column
 * (ws_channel_stage_chip()); '' for both when the channel made none.
 *
 * @param array $task
 * @return array stage_id, stage_name, stage_tone, stage_chip
 */
function ws_task_stage_brief_fields($task)
{
    $stage = ws_task_stage($task);

    return ws_task_stage_fields($task) + array(
        'stage_tone' => ($stage !== null) ? (string) $stage['tone'] : '',
        'stage_chip' => ws_channel_stage_chip($stage, ws_task_status_label((string) $task['status'])),
    );
}

/**
 * The task drawer's status menu over a channel's own columns: one group a
 * status in the statuses' order, each with its columns in the board's
 * order. Empty when the channel made no column, so the drawer offers the
 * five statuses as before. Pure.
 *
 * @param array[] $stages   the channel's own columns (ws_channel_stages())
 * @param array   $statuses status => label (ws_task_statuses())
 * @return array[] status, label, tone, stages (id, name, tone)
 */
function ws_channel_stage_menu($stages, $statuses)
{
    $own = array_values(array_filter((array) $stages, function ($stage) {
        return (int) ($stage['id'] ?? 0) > 0;
    }));

    if (empty($own)) {
        return array();
    }

    $own = ws_channel_stages_sorted($own);
    $groups = array();

    foreach ((array) $statuses as $status => $label) {
        $rows = array();

        foreach ($own as $stage) {
            if ((string) $stage['status'] === (string) $status) {
                $rows[] = array('id' => (int) $stage['id'], 'name' => (string) $stage['name'], 'tone' => (string) $stage['tone']);
            }
        }

        if (!empty($rows)) {
            $groups[] = array('status' => (string) $status, 'label' => (string) $label, 'tone' => ws_channel_stage_status_tone($status), 'stages' => $rows);
        }
    }

    return $groups;
}

/**
 * The board columns of some channels as the flow canvas offers them, grouped
 * by channel in the board's order: id, name, status. A channel that made
 * no column of its own is left out. Pure.
 *
 * @param array[] $rows id, channel_id, name, status, position
 * @return array channel id => [[id, name, status], ...]
 */
function ws_channel_stages_by_channel($rows)
{
    $by = array();

    foreach ((array) $rows as $row) {
        $by[(int) $row['channel_id']][] = $row;
    }

    $out = array();

    foreach ($by as $channel_id => $stages) {
        foreach (ws_channel_stages_sorted($stages) as $stage) {
            $out[$channel_id][] = array((int) $stage['id'], (string) $stage['name'], (string) $stage['status']);
        }
    }

    return $out;
}

/**
 * The board columns of the channels a flow's boxes may name (the column
 * filter of "A task comes to a column", the column field of the task
 * boxes), channel id => [[id, name, status], ...]; an object for JSON.
 *
 * @param int[] $channel_ids
 * @return object
 */
function ws_events_channel_stages($channel_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $channel_ids))));

    if (empty($ids) || !ws_channel_stages_ready()) {
        return (object) array();
    }

    return (object) ws_channel_stages_by_channel(db_items("SELECT id, channel_id, name, status, position FROM ws_channel_stages
        WHERE channel_id IN (" . implode(',', $ids) . ") ORDER BY channel_id, position, id"));
}

/**
 * The column a flow's task box opens its task in: the column it names when
 * that column is still on the channel's board and of an open status; null
 * otherwise, and the task opens in the first "To do" column as any new
 * task does. Pure.
 *
 * @param array[] $stages   the channel's own columns
 * @param int     $stage_id the box's column, 0 for the first
 * @return array|null
 */
function ws_channel_stage_for_new_task($stages, $stage_id)
{
    $stage = ((int) $stage_id > 0) ? ws_channel_stage_find($stages, (int) $stage_id) : null;

    return (($stage !== null) && ws_task_is_open((string) $stage['status'])) ? $stage : null;
}

/**
 * The fields a flow's task box adds to the new task for its column: the
 * column's status, and its id to write once the task is made
 * (ws_task_stage_place()). Empty when the box names none or the column is
 * gone.
 *
 * @param int $channel_id the task's channel
 * @param int $stage_id   the box's column
 * @return array status, stage_id; or empty
 */
function ws_task_stage_new_fields($channel_id, $stage_id)
{
    if (((int) $channel_id <= 0) || ((int) $stage_id <= 0)) {
        return array();
    }

    $stage = ws_channel_stage_for_new_task(ws_channel_stages((int) $channel_id), (int) $stage_id);

    return ($stage !== null) ? array('status' => (string) $stage['status'], 'stage_id' => (int) $stage['id']) : array();
}

/**
 * Writes the column of a task just made in it with its status: no event,
 * as a template's task is placed (the task is new, it moved from nowhere).
 *
 * @param int   $task_id
 * @param array $fields ws_task_stage_new_fields()
 */
function ws_task_stage_place($task_id, $fields)
{
    if (((int) $task_id > 0) && ((int) ($fields['stage_id'] ?? 0) > 0)) {
        db_q("UPDATE ws_tasks SET stage_id = ? WHERE id = ? AND status = ?", array((int) $fields['stage_id'], (int) $task_id, (string) $fields['status']));
    }
}
