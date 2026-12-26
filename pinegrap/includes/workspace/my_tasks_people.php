<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - My Tasks by person: who its "Team member" filter offers beside
 * the team, and how many of a person's open tasks the reader sees there. The
 * filter itself is the 'people' of ws_tasks_list(), as on a channel's Board.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_tasks_over_limit.php');

/**
 * What My Tasks asks for with "Everyone", the open tasks and one person: the
 * filters its address workspace_tasks.php?person=…&agents=1 sets.
 *
 * @param int $user_id 0 for anybody
 * @return array ws_tasks_list()'s filters
 */
function ws_my_tasks_person_filters($user_id)
{
    return array('scope' => 'all', 'status' => 'open', 'agent_channels' => 'include', 'people' => array((int) $user_id));
}

/**
 * How many of a person's open tasks the reader finds on My Tasks.
 *
 * @param array $viewer
 * @param int   $user_id
 * @return int
 */
function ws_my_tasks_person_count($viewer, $user_id)
{
    return (int) db_value('SELECT COUNT(*) FROM ws_tasks t WHERE ' . ws_my_tasks_where($viewer, ws_my_tasks_person_filters($user_id)) . ' AND ' . ws_task_live_sql('t'));
}

/**
 * The people who left the team (switched off, or taken out of it) while an
 * open task the reader may see still names them. A deleted account is on no
 * task any more.
 *
 * @param array $viewer
 * @return array[] id, name; by name
 */
function ws_my_tasks_people_left($viewer)
{
    $team = array_map('intval', ws_team_ids());
    $where = ws_my_tasks_where($viewer, ws_my_tasks_person_filters(0));
    $ids = array_map('intval', (array) db_values('SELECT DISTINCT a.user_id FROM ws_task_assignees a INNER JOIN ws_tasks t ON t.id = a.task_id
        WHERE ' . $where . ' AND ' . ws_task_live_sql('t') . (empty($team) ? '' : ' AND a.user_id NOT IN (' . implode(',', $team) . ')')));
    $out = array();

    foreach (empty($ids) ? array() : ws_people_left($ids) as $person) {
        $out[] = array('id' => (int) $person['id'], 'name' => (string) $person['name']);
    }

    usort($out, function ($a, $b) {
        return pg_geo_label_compare($a['name'], $b['name']);
    });

    return $out;
}
