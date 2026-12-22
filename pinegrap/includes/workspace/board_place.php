<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a card's place in its column on a channel's Board, the order
 * a hand drop gives it (ws_tasks.board_position, the same for every reader).
 *
 * 0 is "never placed by hand": such cards stand first in a column, in the
 * board's own order (ws_channel_board_compare()), the placed ones after
 * them by their place. The first drop in a column places all its cards in
 * the order shown, spaced WS_BOARD_PLACE_GAP apart, so a later drop between
 * two takes a free number; with none left the column is numbered again.
 *
 * Only "By status" takes a drop between cards; the other groupings keep the
 * board's own order. A card made, duplicated or moved by a flow or the API
 * starts at 0 (ws_task_set_status(), ws_task_set_stage()). The screen side
 * is assets/js/workspace_board_channel.js.
 *
 * My Tasks' Board keeps under "Mine" a place of its own for each person, by
 * the same rules: ws_task_assignees.position, the reader's row alone
 * (ws_board_mine()). A person taken off the task loses the row and the
 * place with it; a task that changes its status goes back to 0 for all.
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
 * The room left between two placed cards when a column is numbered.
 */
define('WS_BOARD_PLACE_GAP', 1024);

/**
 * The highest place an INT UNSIGNED column holds.
 */
define('WS_BOARD_PLACE_MAX', 4294967295);

/**
 * Whether the upgrade that keeps a card's place has run (2026.11.0 step
 * 11.0.339).
 *
 * @return bool
 */
function ws_board_place_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_tasks', 'board_position');
    }

    return $ready;
}

/**
 * Whether a person's own place of a task is kept (the same upgrade step).
 *
 * @return bool
 */
function ws_board_mine_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_task_assignees', 'position');
    }

    return $ready;
}

/**
 * A column's cards in hand order: those never placed (0) first, in the
 * order given, then the placed ones by their place (equal places in the
 * order given). Pure.
 *
 * @param array[] $cards each with board_position, already in the board's own order
 * @return array[]
 */
function ws_board_place_order($cards)
{
    $loose = array();
    $placed = array();

    foreach (array_values((array) $cards) as $index => $card) {
        $place = (int) ($card['board_position'] ?? 0);

        if ($place > 0) {
            $placed[] = array($place, $index, $card);
        } else {
            $loose[] = $card;
        }
    }

    usort($placed, function ($a, $b) {
        return ($a[0] !== $b[0]) ? ($a[0] <=> $b[0]) : ($a[1] <=> $b[1]);
    });

    foreach ($placed as $entry) {
        $loose[] = $entry[2];
    }

    return $loose;
}

/**
 * The places to write when a card is dropped in a column. Pure.
 *
 * The card goes right under $after; with no $after on the column, right
 * above $before; with neither of them there, to the column's end. A column that holds a
 * card never placed is numbered whole in the order shown; so is one with
 * no free number left between the two neighbours.
 *
 * @param array[] $column  the column's cards in hand order, each id and
 *                         board_position; the dropped card may be among them
 * @param int     $task_id the dropped card
 * @param int     $after   the card it lands under, 0 for none
 * @param int     $before  the card it lands above, 0 for none
 * @return array task id => place, the dropped card's always among them
 */
function ws_board_place_writes($column, $task_id, $after, $before)
{
    $task_id = (int) $task_id;
    $rest = array();

    foreach ((array) $column as $card) {
        if ((int) $card['id'] !== $task_id) {
            $rest[] = array('id' => (int) $card['id'], 'board_position' => (int) ($card['board_position'] ?? 0));
        }
    }

    $ids = array_map(function ($card) { return $card['id']; }, $rest);
    $at = count($rest);

    if (((int) $after > 0) && (($found = array_search((int) $after, $ids, true)) !== false)) {
        $at = $found + 1;
    } elseif (((int) $before > 0) && (($found = array_search((int) $before, $ids, true)) !== false)) {
        $at = $found;
    }

    $loose = false;

    foreach ($rest as $card) {
        if ($card['board_position'] <= 0) {
            $loose = true;
            break;
        }
    }

    if (!$loose) {
        $low = ($at > 0) ? $rest[$at - 1]['board_position'] : 0;
        $high = ($at < count($rest)) ? $rest[$at]['board_position'] : ($low + 2 * WS_BOARD_PLACE_GAP);

        if ((($high - $low) >= 2) && ($high <= WS_BOARD_PLACE_MAX)) {
            return array($task_id => $low + intdiv($high - $low, 2));
        }
    }

    // Numbered whole, the card at its place.
    array_splice($rest, $at, 0, array(array('id' => $task_id, 'board_position' => -1)));
    $writes = array();

    foreach ($rest as $index => $card) {
        $place = ($index + 1) * WS_BOARD_PLACE_GAP;

        if (($card['id'] === $task_id) || ($card['board_position'] !== $place)) {
            $writes[$card['id']] = $place;
        }
    }

    return $writes;
}

/**
 * The places a drop writes, the column read again once the card's status is
 * written: none when the card stands there no more, moved on by somebody
 * else meanwhile. Pure.
 *
 * @param array[] $column  as ws_board_place_writes()
 * @param int     $task_id
 * @param int     $after
 * @param int     $before
 * @return array task id => place
 */
function ws_board_place_drop_writes($column, $task_id, $after, $before)
{
    $ids = array_map(function ($card) { return (int) $card['id']; }, (array) $column);

    if (!in_array((int) $task_id, $ids, true)) {
        return array();
    }

    return ws_board_place_writes($column, $task_id, $after, $before);
}

/**
 * The name of the lock a board's places are written under. GET_LOCK names
 * belong to the whole database server, so the database is part of the name;
 * hashed, so it stays within the 64 characters a name may have. Pure.
 *
 * @param string $board    c<channel id>, or u<user id> for "Mine"
 * @param string $database the database's name and host
 * @return string
 */
function ws_board_place_lock_name($board, $database)
{
    return 'pg_ws_place_' . md5((string) $database . ':' . (string) $board);
}

/**
 * Waits for the turn to write a board's places. The panel's writes run with
 * the session closed, so two drops at once (two people, or one person twice)
 * could each read a column the other is numbering. A wait of five seconds
 * in vain writes all the same.
 *
 * @param string $board c<channel id>, or u<user id> for "Mine"
 * @return string the lock to give to ws_board_place_unlock(), '' for none
 */
function ws_board_place_lock($board)
{
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");
    $lock = ws_board_place_lock_name($board, $database);

    return ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") === 1) ? $lock : '';
}

/**
 * @param string $lock ws_board_place_lock()
 */
function ws_board_place_unlock($lock)
{
    if ($lock !== '') {
        db("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * Writes the places, five hundred cards a statement, so that a long column
 * numbered whole is not one write a card.
 *
 * @param string $table  ws_tasks or ws_task_assignees
 * @param string $column board_position or position
 * @param string $key    the column that names the task: id or task_id
 * @param array  $writes task id => place
 * @param string $where  the rows it stays within, SQL
 */
function ws_board_place_save($table, $column, $key, $writes, $where)
{
    foreach (array_chunk((array) $writes, 500, true) as $chunk) {
        $case = '';

        foreach ($chunk as $id => $place) {
            $case .= ' WHEN ' . (int) $id . ' THEN ' . (int) $place;
        }

        db("UPDATE " . $table . " SET " . $column . " = CASE " . $key . $case . " ELSE " . $column . " END
            WHERE " . $key . " IN (" . implode(',', array_map('intval', array_keys($chunk))) . ") AND " . $where);
    }
}

/**
 * The tasks of a column of a channel's Board, in the order "By status"
 * draws them: every live task of the channel in the column's status, and
 * where the channel made its own columns, the ones standing in it.
 *
 * @param array      $channel
 * @param array|null $stage   the column (ws_channel_stage_find()), null on a
 *                            board that made none
 * @param string     $status
 * @return array[] id, board_position
 */
function ws_board_place_column($channel, $stage, $status)
{
    $rows = (array) db_items("SELECT id, priority, due_date, board_position, status"
        . (ws_channel_stages_ready() ? ', stage_id' : '') . "
        FROM ws_tasks
        WHERE channel_id = '" . (int) $channel['id'] . "' AND status = '" . e((string) $status) . "' AND " . ws_task_live_sql());
    $stages = ($stage !== null) ? ws_channel_board_stage_order(ws_channel_stages($channel['id']), ws_task_statuses()) : array();
    $cards = array();

    foreach ($rows as $row) {
        if ($stage !== null) {
            $in = ws_channel_stage_of_task($stages, (string) $row['status'], (int) ($row['stage_id'] ?? 0));

            if (($in === null) || ((int) $in['id'] !== (int) $stage['id'])) {
                continue;
            }
        }

        $cards[] = $row;
    }

    return ws_board_place_rows($cards);
}

/**
 * Task rows as a column's cards, in the order the board draws them. Pure.
 *
 * @param array[] $rows id, priority, due_date, board_position
 * @return array[] the same four, in hand order
 */
function ws_board_place_rows($rows)
{
    $cards = array();

    foreach ((array) $rows as $row) {
        $due = (string) ($row['due_date'] ?? '');
        $cards[] = array(
            'id'             => (int) $row['id'],
            'priority'       => (string) $row['priority'],
            'due_date'       => (($due === '') || ($due === '0000-00-00')) ? '' : $due,
            'board_position' => (int) $row['board_position'],
        );
    }

    usort($cards, 'ws_channel_board_compare');

    return ws_board_place_order($cards);
}

/**
 * Whether the reader may drop the task at a place of a column: what moving
 * it to the column asks (ws_task_set_stage_check(), ws_task_set_status_check()).
 *
 * @param array      $viewer
 * @param array      $task
 * @param int|string $ref the column's id, or a status key
 * @return array ok, error, channel, stage (null on a board that made no column), status
 */
function ws_board_place_check($viewer, $task, $ref)
{
    $refused = function ($error) {
        return array('ok' => false, 'error' => $error, 'channel' => null, 'stage' => null, 'status' => '');
    };

    if (!ws_board_place_ready()) {
        return $refused(lang('Invalid request.'));
    }

    $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;

    if (!ws_channel_board_available($channel)) {
        return $refused(lang('This task\'s channel has no board.'));
    }

    $ref = (string) $ref;
    $stage = null;

    if (ws_channel_stages_ready() && !empty(ws_channel_stages($channel['id']))) {
        $check = ws_task_set_stage_check($viewer, $task, $ref);

        if (!$check['ok']) {
            return $refused($check['error']);
        }

        $stage = $check['stage'];
        $status = (string) $stage['status'];
    } else {
        $status = $ref;
        $check = ws_task_set_status_check($viewer, $task, $status);

        if (!$check['ok']) {
            return $refused($check['error']);
        }
    }

    return array('ok' => true, 'error' => '', 'channel' => $channel, 'stage' => $stage, 'status' => $status);
}

/**
 * Drops a task at a place of a column on its channel's Board: the column
 * first, through the door a move to it takes (ws_task_set_stage(),
 * ws_task_set_status()), then the place. A refused column writes nothing.
 *
 * @param array      $viewer
 * @param array      $task
 * @param int|string $ref    the column's id, or a status key
 * @param int        $after  the card it lands under, 0 for none
 * @param int        $before the card it lands above, 0 for none
 * @return array ok, error
 */
function ws_board_place($viewer, $task, $ref, $after, $before)
{
    $check = ws_board_place_check($viewer, $task, $ref);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error']);
    }

    $moved = ($check['stage'] !== null)
        ? ws_task_set_stage($viewer, $task, (string) $check['stage']['id'])
        : ws_task_set_status($viewer, $task, $check['status']);

    if (!$moved['ok']) {
        return $moved;
    }

    $channel_id = (int) $check['channel']['id'];
    $lock = ws_board_place_lock('c' . $channel_id);
    $writes = ws_board_place_drop_writes(ws_board_place_column($check['channel'], $check['stage'], $check['status']), (int) $task['id'], (int) $after, (int) $before);

    ws_board_place_save('ws_tasks', 'board_position', 'id', $writes, "channel_id = '" . $channel_id . "'");

    // The dropped card's time moves, so the board's stamp
    // (ws_channel_board_stamp()) tells the other readers.
    if (!empty($writes)) {
        db_q("UPDATE ws_tasks SET updated_at = ? WHERE id = ?", array(time(), (int) $task['id']));
    }

    ws_board_place_unlock($lock);

    return array('ok' => true, 'error' => '');
}

/**
 * A person's own places of the tasks they are on, for My Tasks' "Mine".
 *
 * @param int   $user_id
 * @param int[] $task_ids
 * @return array task id => place, 0 never placed; a task the person is not
 *               on is left out
 */
function ws_board_mine_places($user_id, $task_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $task_ids))));
    $out = array();

    if (empty($ids) || !ws_board_mine_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT task_id, position FROM ws_task_assignees
        WHERE user_id = '" . (int) $user_id . "' AND task_id IN (" . implode(',', $ids) . ")") as $row) {
        $out[(int) $row['task_id']] = (int) $row['position'];
    }

    return $out;
}

/**
 * The places a drop on "Mine" writes. A card dropped in a column that shows
 * no other card, while the bar's filter hides some of it (the finished
 * tasks), keeps no place: it stands first there, as one moved by its menu.
 * Pure.
 *
 * @param array[] $column  ws_board_place_rows() of the person's tasks there
 * @param int     $task_id
 * @param int     $after
 * @param int     $before
 * @return array task id => place
 */
function ws_board_mine_writes($column, $task_id, $after, $before)
{
    if (((int) $after <= 0) && ((int) $before <= 0)) {
        foreach ((array) $column as $card) {
            if ((int) $card['id'] !== (int) $task_id) {
                return array();
            }
        }
    }

    return ws_board_place_drop_writes($column, $task_id, $after, $before);
}

/**
 * Drops a task at a place of a status column of My Tasks' "Mine": the
 * status first, through the door a move to it takes, then the place on the
 * reader's own rows alone. A refusal writes nothing.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $status the column
 * @param int    $after  the card it lands under, 0 for none
 * @param int    $before the card it lands above, 0 for none
 * @return array ok, error
 */
function ws_board_mine($viewer, $task, $status, $after, $before)
{
    $me = (int) $viewer['id'];

    if (!ws_board_mine_ready()) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    if (!in_array($me, ws_task_assignee_ids($task['id']), true)) {
        return array('ok' => false, 'error' => lang('You are no longer on this task.'));
    }

    $moved = ws_task_set_status($viewer, $task, (string) $status);

    if (!$moved['ok']) {
        return $moved;
    }

    $lock = ws_board_place_lock('u' . $me);
    $column = ws_board_place_rows(db_items("SELECT t.id, t.priority, t.due_date, a.position AS board_position
        FROM ws_tasks t INNER JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . $me . "'
        WHERE t.status = '" . e((string) $status) . "' AND " . ws_task_live_sql('t')));

    ws_board_place_save('ws_task_assignees', 'position', 'task_id', ws_board_mine_writes($column, (int) $task['id'], (int) $after, (int) $before), "user_id = '" . $me . "'");
    ws_board_place_unlock($lock);

    return array('ok' => true, 'error' => '');
}
