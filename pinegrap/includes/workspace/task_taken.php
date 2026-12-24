<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task somebody else took over. The person taken off it finds
 * in the bell who has it now: one line, no device banner and no e-mail. The
 * tasks and the people who took them sit beside the inbox line
 * (ws_scheduled_notices), not in its task_id: a private task is out of the
 * reach of somebody taken off it, and ws_inbox_row_visible() would hide the
 * line. A bulk change holds its lines back and tells each person once.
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
 * Who hears that they were taken off a task: everybody taken off but the one
 * who did it. Pure.
 *
 * @param int[] $removed
 * @param int   $actor_id
 * @return int[]
 */
function ws_task_taken_told($removed, $actor_id)
{
    return array_values(array_diff(array_unique(array_map('intval', (array) $removed)), array((int) $actor_id, 0)));
}

/**
 * One more task laid into what is held for each person. Pure.
 *
 * @param array $held    user id => tasks (ids), by (ids of who took them)
 * @param int[] $told    ws_task_taken_told()
 * @param int   $task_id
 * @param int[] $by      the people who took it over; empty when nobody did
 * @return array the same shape
 */
function ws_task_taken_add($held, $told, $task_id, $by)
{
    foreach ((array) $told as $user_id) {
        $of = $held[$user_id] ?? array('tasks' => array(), 'by' => array());

        $held[$user_id] = array(
            'tasks' => array_values(array_unique(array_merge($of['tasks'], array((int) $task_id)))),
            'by'    => array_values(array_unique(array_merge($of['by'], array_map('intval', (array) $by)))),
        );
    }

    return $held;
}

/**
 * Holds the lines back while a bulk change writes its records, and hands
 * over what was held.
 *
 * @param bool       $on
 * @param array|null $add internal: one task to hold (told, task_id, by)
 * @return array|bool the held lines when switched off, else whether they are held
 */
function ws_task_taken_hold($on = null, $add = null)
{
    static $held = null;

    if ($on === true) {
        $held = array();
    } elseif ($on === false) {
        $was = (array) $held;
        $held = null;

        return $was;
    } elseif (($add !== null) && ($held !== null)) {
        $held = ws_task_taken_add($held, $add['told'], $add['task_id'], $add['by']);
    }

    return $held !== null;
}

/**
 * The held lines of one record laid into those of the records before it.
 * Pure.
 *
 * @param array $held
 * @param array $more
 * @return array
 */
function ws_task_taken_merge($held, $more)
{
    foreach ((array) $more as $user_id => $of) {
        foreach ($of['tasks'] as $task_id) {
            $held = ws_task_taken_add((array) $held, array($user_id), $task_id, $of['by']);
        }
    }

    return (array) $held;
}

/**
 * The people on a task changed (ws_task_set_assignees()): whoever somebody
 * else took off it is told, and a line still unread is taken back from
 * whoever is on it again.
 *
 * @param int   $actor_id who made the change
 * @param int   $task_id
 * @param int[] $removed
 * @param int[] $added
 */
function ws_task_taken_note($actor_id, $task_id, $removed, $added)
{
    foreach ((array) $added as $user_id) {
        ws_task_taken_back((int) $user_id, (int) $task_id);
    }

    $told = ws_task_taken_told($removed, $actor_id);

    if (empty($told)) {
        return;
    }

    if (ws_task_taken_hold(null, array('told' => $told, 'task_id' => (int) $task_id, 'by' => (array) $added))) {
        return;
    }

    ws_task_taken_tell(ws_task_taken_add(array(), $told, (int) $task_id, (array) $added), (int) $actor_id);
}

/**
 * Writes the lines, one a person.
 *
 * @param array $held     ws_task_taken_add()
 * @param int   $actor_id who made the change
 */
function ws_task_taken_tell($held, $actor_id)
{
    if (!ws_scheduled_chains_ready()) {
        return;
    }

    foreach ((array) $held as $user_id => $of) {
        $inbox_id = ws_notify((int) $user_id, 'task_taken', array(
            'actor_id' => !empty($of['by']) ? (int) $of['by'][0] : (int) $actor_id,
            'quiet'    => true,
            'separate' => true,
        ));

        if ($inbox_id > 0) {
            ws_task_taken_keep($inbox_id, $of);
        }
    }
}

/**
 * Keeps the tasks and the people beside the line. The column holds 1,000
 * characters: of more tasks than fit the first ones and their number stay.
 *
 * @param int   $inbox_id
 * @param array $of tasks, by
 */
function ws_task_taken_keep($inbox_id, $of)
{
    db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
        VALUES ('" . (int) $inbox_id . "', 0, '" . e(ws_task_taken_text($of)) . "', '" . time() . "')");

    // The bell kept a sentence of its own when the line was written, before
    // the tasks were beside it (ws_bell_add()).
    $row = ws_bell_ready() ? db_item("SELECT * FROM ws_inbox WHERE id = '" . (int) $inbox_id . "'") : null;

    if (is_array($row)) {
        $described = ws_task_taken_describe(ws_rights_for_id((int) $row['user_id']) + array('ecommerce' => false, 'contacts' => false, 'erp' => false), $row);

        db("UPDATE notifications SET title = '" . e(mb_substr($described['title'], 0, 250)) . "'
            WHERE action = 'workspace' AND reference_id = '" . (int) $inbox_id . "'");
    }
}

/**
 * What is kept beside a line: count, the tasks (the first 50) and the people
 * (the first 10). Pure.
 *
 * @param array $of tasks, by, count when more were taken than are listed
 * @return string JSON
 */
function ws_task_taken_text($of)
{
    return (string) json_encode(array(
        'count' => max((int) ($of['count'] ?? 0), count($of['tasks'])),
        'tasks' => array_slice($of['tasks'], 0, 50),
        'by'    => array_slice($of['by'], 0, 10),
    ));
}

/**
 * Reads what ws_task_taken_text() wrote. Pure.
 *
 * @param string|null $text
 * @return array count, tasks, by
 */
function ws_task_taken_read($text)
{
    $of = json_decode((string) $text, true);
    $of = is_array($of) ? $of : array();

    return array(
        'count' => (int) ($of['count'] ?? 0),
        'tasks' => array_map('intval', (array) ($of['tasks'] ?? array())),
        'by'    => array_map('intval', (array) ($of['by'] ?? array())),
    );
}

/**
 * Somebody is on the task again: it leaves their unread lines, and a line
 * about it alone goes.
 *
 * @param int $user_id
 * @param int $task_id
 */
function ws_task_taken_back($user_id, $task_id)
{
    if (!ws_scheduled_chains_ready()) {
        return;
    }

    foreach ((array) db_items("SELECT i.id, n.text FROM ws_inbox i
        INNER JOIN ws_scheduled_notices n ON n.inbox_id = i.id
        WHERE i.user_id = '" . (int) $user_id . "' AND i.kind = 'task_taken' AND i.read_at = 0") as $row) {
        $left = ws_task_taken_without(ws_task_taken_read($row['text']), $task_id);

        if ($left === null) {
            continue;
        }

        if ($left['count'] > 0) {
            ws_task_taken_keep((int) $row['id'], $left);
        } else {
            ws_inbox_delete("id = '" . (int) $row['id'] . "'");
        }
    }
}

/**
 * A line's tasks without this one; null when it was not among them. Pure.
 *
 * @param array $of ws_task_taken_read()
 * @param int   $task_id
 * @return array|null
 */
function ws_task_taken_without($of, $task_id)
{
    if (!in_array((int) $task_id, $of['tasks'], true)) {
        return null;
    }

    return array(
        'count' => $of['count'] - 1,
        'tasks' => array_values(array_diff($of['tasks'], array((int) $task_id))),
        'by'    => $of['by'],
    );
}

/**
 * What a line says (ws_inbox_describe()): who took the task over, its number,
 * and its title for a reader who may still see it; of several tasks their
 * number.
 *
 * @param array $viewer
 * @param array $row
 * @return array title, body, url, icon
 */
function ws_task_taken_describe($viewer, $row)
{
    $notice = ws_scheduled_notice((int) ($row['id'] ?? 0));
    $of = ws_task_taken_read($notice ? $notice['text'] : '');
    $actor = ws_person_name($row['actor_id']);
    $by = !empty($of['by']) ? implode(', ', array_map('ws_person_name', $of['by'])) : '';
    $url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_tasks.php';

    if ($of['count'] > 1) {
        return array(
            'title' => ($by !== '')
                ? lang(array('string' => '{var:1} took over {var:2} of your tasks', 'vars' => array($by, $of['count'])))
                : lang(array('string' => '{var:1} took you off {var:2} tasks', 'vars' => array($actor, $of['count']))),
            'body'  => implode(', ', array_map('ws_task_number', array_slice($of['tasks'], 0, 5))) . (($of['count'] > 5) ? ' …' : ''),
            'url'   => $url,
            'icon'  => 'bi-person-check',
        );
    }

    $task_id = (int) ($of['tasks'][0] ?? 0);
    $task = ($task_id > 0) ? ws_task($task_id) : null;
    $open = $task && ws_can_see_task($viewer, $task);

    return array(
        'title' => ($by !== '')
            ? lang(array('string' => '{var:1} took over a task of yours', 'vars' => $by))
            : lang(array('string' => '{var:1} took you off a task', 'vars' => $actor)),
        'body'  => ($task_id > 0) ? ws_task_number($task_id) . ($open ? ' · ' . $task['title'] : '') : '',
        'url'   => $url . ($open ? '?task=' . $task_id : ''),
        'icon'  => 'bi-person-check',
    );
}
