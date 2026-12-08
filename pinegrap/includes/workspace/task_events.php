<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the events that tell an application a task or a board moved
 * on without one of the narrower events: workspace.task.updated names what
 * changed on a task (its words, dates, priority, channel, the tasks it waits
 * for, its cover, the ticks of its checklist), workspace.board.changed says a
 * column, a label or a task field of a channel's board was made, changed,
 * moved or removed. A bulk import announces none of them (ws_events_hush()).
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
 * The names workspace.task.updated may list in changed, in the order they
 * are listed.
 *
 * @return string[]
 */
function ws_task_updated_names()
{
    return array('title', 'description', 'start_date', 'due_date', 'priority', 'channel_id', 'blocked_by', 'cover', 'ticks');
}

/**
 * What a task update changed among the names workspace.task.updated lists:
 * the cleaned values laid against the task as it was. A date is compared as
 * written (null for none). Pure.
 *
 * @param array $before the ws_tasks row before the write
 * @param array $clean  the cleaned values written (ws_task_validate())
 * @return string[]
 */
function ws_task_changed_names($before, $clean)
{
    $changed = array();

    foreach (array('title', 'description', 'start_date', 'due_date', 'priority', 'channel_id') as $name) {
        if (!array_key_exists($name, (array) $clean)) {
            continue;
        }

        $old = $before[$name] ?? null;
        $new = $clean[$name];

        if (in_array($name, array('start_date', 'due_date'), true)) {
            $old = (($old === null) || ((string) $old === '') || ((string) $old === '0000-00-00')) ? '' : substr((string) $old, 0, 10);
            $new = (($new === null) || ((string) $new === '')) ? '' : substr((string) $new, 0, 10);
        }

        if ((string) $old !== (string) $new) {
            $changed[] = $name;
        }
    }

    return $changed;
}

/**
 * Announces workspace.task.updated for the names that changed, read from
 * the task as it stands now. Nothing when nothing changed.
 *
 * @param int      $task_id
 * @param string[] $changed names from ws_task_updated_names()
 */
function ws_task_updated_announce($task_id, $changed)
{
    $changed = array_values(array_intersect(ws_task_updated_names(), array_map('strval', (array) $changed)));

    if (empty($changed) || !function_exists('pg_announce')) {
        return;
    }

    $task = ws_task((int) $task_id);

    if (!is_array($task)) {
        return;
    }

    pg_announce('workspace.task.updated', ws_task_event_payload($task, ws_task_assignee_ids((int) $task['id'])) + array('changed' => $changed));
}

/**
 * The parts of a board workspace.board.changed speaks of, and what may
 * happen to each: a label is never moved or deleted, only archived.
 *
 * @return array part => actions
 */
function ws_board_changed_parts()
{
    return array(
        'column' => array('created', 'updated', 'moved', 'deleted'),
        'label'  => array('created', 'updated', 'archived', 'restored'),
        'field'  => array('created', 'updated', 'moved', 'deleted'),
    );
}

/**
 * Announces workspace.board.changed: a column, a label or a task field of a
 * channel's board (channel 0: a label of the whole team) was made, changed,
 * moved or removed. Read the board again (GET /workspace/channels/{id}/board).
 *
 * @param int    $channel_id
 * @param string $part   column, label or field
 * @param string $action created, updated, moved, deleted; a label: created, updated, archived, restored
 * @param int    $id     the column, label or field
 * @param int    $by     who did it
 */
function ws_board_changed_announce($channel_id, $part, $action, $id, $by)
{
    $parts = ws_board_changed_parts();

    if (!isset($parts[$part]) || !in_array($action, $parts[$part], true) || !function_exists('pg_announce')) {
        return;
    }

    pg_announce('workspace.board.changed', array(
        'channel_id' => (int) $channel_id,
        'part'       => (string) $part,
        'action'     => (string) $action,
        'id'         => (int) $id,
        'by'         => (int) $by,
    ));
}

/**
 * Whether Workspace announcements are held back now: a bulk import (a Trello
 * board read into a channel) writes its tasks with ws_events_hush() on, so
 * no webhook, flow or channel line hears each card.
 *
 * @param bool|null $set true or false to hold or release, null to read
 * @return bool
 */
function ws_events_hush($set = null)
{
    static $hushed = false;

    if ($set !== null) {
        $hushed = (bool) $set;
    }

    return $hushed;
}

/**
 * Whether pg_announce() keeps an event to itself: a Workspace event while
 * ws_events_hush() holds them back.
 *
 * @param string $event
 * @return bool
 */
function ws_events_hushed($event)
{
    return ws_events_hush() && (strpos((string) $event, 'workspace.') === 0);
}
