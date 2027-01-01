<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a deleted agent wrote stays under its old name: what
 * ws_agents_deleted keeps of a registry agent (agents.php) at its delete,
 * and which lines of its application were written while it was an agent.
 *
 * An application goes on after its agent is deleted and may be made an agent
 * again. Each agent of it has an era, from its making to its delete; a line
 * in an era is the agent's, one between two eras is the application's own.
 * Times are whole seconds: a line of the second of a delete or of a later
 * making counts as the application's, so a guest never reads one by mistake.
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
 * The deleted agents by their application, read once per request. Empty
 * where the files landed before the upgrade ran.
 *
 * @return array[] app_id => ws_agents_deleted rows, the last deleted last
 */
function ws_agents_deleted()
{
    static $rows = null;

    if ($rows === null) {
        $rows = array();

        if (pg_schema_has('ws_agents_deleted')) {
            foreach ((array) db_items("SELECT app_id, kind, handle, name, created_at, deleted_at FROM ws_agents_deleted ORDER BY deleted_at, id") as $row) {
                $rows[(int) $row['app_id']][] = $row;
            }
        }
    }

    return $rows;
}

/**
 * Keeps what the lines of an agent being deleted are drawn with. An agent
 * without an application wrote nothing.
 *
 * @param array $agent ws_agent_shape()
 * @param int   $now
 */
function ws_agent_deleted_keep($agent, $now)
{
    if (((int) $agent['app_id'] <= 0) || !pg_schema_has('ws_agents_deleted')) {
        return;
    }

    db("INSERT INTO ws_agents_deleted (app_id, kind, handle, name, created_at, deleted_at)
        SELECT app_id, kind, handle, name, created_at, '" . (int) $now . "' FROM ws_agents WHERE id = '" . (int) $agent['id'] . "'");
}

/**
 * The name a deleted agent's lines stand under. Pure.
 *
 * @param array $row name, handle
 * @return string
 */
function ws_agent_deleted_name($row)
{
    $name = trim((string) $row['name']);

    return ($name !== '') ? $name : '@' . $row['handle'];
}

/**
 * The tags of the deleted agents of some applications: of several, the last
 * one's. The name beside the handle says that it was deleted.
 *
 * @param int[] $app_ids
 * @return array app_id => handle, name, face
 */
function ws_agent_deleted_tags($app_ids)
{
    $tags = array();

    foreach (array_intersect_key(ws_agents_deleted(), array_flip($app_ids)) as $app_id => $rows) {
        $tags[$app_id] = ws_agent_deleted_tag(end($rows));
    }

    return $tags;
}

/**
 * A deleted agent's tag.
 *
 * @param array $row ws_agents_deleted row
 * @return array handle, name, face
 */
function ws_agent_deleted_tag($row)
{
    return array('handle' => (string) $row['handle'], 'name' => ws_agent_deleted_name($row) . ' · ' . lang('Deleted'), 'face' => ws_agent_face(array()));
}

/**
 * The tags of a message as they read when it was written: one that named an
 * agent deleted since keeps its @handle, whoever its application is today.
 *
 * @param array $refs ws_refs_resolve() or ws_guest_refs()
 * @param int   $at   the message's created_at
 * @return array
 */
function ws_agent_deleted_refs($refs, $at)
{
    foreach (array_keys(ws_agents_deleted()) as $app_id) {
        $line = isset($refs['app:' . $app_id]) ? ws_agent_deleted_line($app_id, $at) : null;

        if (is_array($line)) {
            $tag = ws_agent_deleted_tag($line);
            $refs['app:' . $app_id] = array('label' => '@' . $tag['handle'], 'meta' => $tag['name'], 'face' => $tag['face']) + $refs['app:' . $app_id];
        }
    }

    return $refs;
}

/**
 * The eras of one application's agents, the first made first. The first has
 * no beginning: the lines before it are read with the agent, as ever. Of two
 * agents at once the one made first names the line. Pure.
 *
 * @param array[] $live    ws_agents rows of the application: created_at
 * @param array[] $deleted ws_agents_deleted rows of it
 * @return array[] from (0: no beginning), until (0: not deleted), row
 */
function ws_agent_eras($live, $deleted)
{
    $eras = array();

    foreach (array_merge(array_values((array) $deleted), array_values((array) $live)) as $index => $row) {
        $eras[] = array('from' => (int) $row['created_at'], 'until' => (int) ($row['deleted_at'] ?? 0), 'row' => $row, 'index' => $index);
    }

    usort($eras, function ($a, $b) {
        return ($a['from'] - $b['from']) ?: ($a['index'] - $b['index']);
    });

    foreach ($eras as $index => $era) {
        unset($eras[$index]['index']);
        $eras[$index]['from'] = ($index === 0) ? 0 : $era['from'];
    }

    return $eras;
}

/**
 * The era a line was written in. Pure.
 *
 * @param array[] $eras ws_agent_eras()
 * @param int     $at   the line's created_at
 * @return array|null null for a line the application wrote while it was no agent
 */
function ws_agent_era_at($eras, $at)
{
    foreach ($eras as $era) {
        if (ws_agent_times_hold(array(array($era['from'], $era['until'])), $at)) {
            return $era;
        }
    }

    return null;
}

/**
 * The stretches of time an application was an agent in, eras that overlap
 * joined. Pure.
 *
 * @param array[] $eras ws_agent_eras()
 * @return array[] array(from, until), 0 for no bound
 */
function ws_agent_times($eras)
{
    $times = array();

    foreach ($eras as $era) {
        $last = count($times) - 1;

        if (($last >= 0) && (($times[$last][1] === 0) || ($era['from'] < $times[$last][1]))) {
            $times[$last][1] = (($times[$last][1] === 0) || ($era['until'] === 0)) ? 0 : max($times[$last][1], $era['until']);
        } else {
            $times[] = array($era['from'], $era['until']);
        }
    }

    return $times;
}

/**
 * Whether a line was written within these times. A line whose time is not
 * known is within them only where they have no bound at all. Pure.
 *
 * @param array[] $times ws_agent_times()
 * @param int     $at    the line's created_at, 0 when not read
 * @return bool
 */
function ws_agent_times_hold($times, $at)
{
    foreach ($times as $time) {
        list($from, $until) = $time;

        if ((($from === 0) && ($until === 0)) || (($at > 0) && ($at > $from) && (($until === 0) || ($at < $until)))) {
            return true;
        }
    }

    return false;
}

/**
 * ws_agent_times_hold() as a WHERE part. Pure.
 *
 * @param array[] $times  ws_agent_times(), at least one
 * @param string  $column the line's created_at
 * @return string
 */
function ws_agent_times_sql($times, $column)
{
    return '(' . implode(' OR ', array_map(function ($time) use ($column) {
        return '(' . $column . " > '" . (int) $time[0] . "'" . (($time[1] > 0) ? ' AND ' . $column . " < '" . (int) $time[1] . "'" : '') . ')';
    }, $times)) . ')';
}

/**
 * Whose a line of an application is, where an agent of it was deleted: the
 * deleted agent's row, 'app' for a line written while it was no agent, null
 * for everything that reads as the application does today.
 *
 * @param int $app_id
 * @param int $at     the line's created_at
 * @return array|string|null
 */
function ws_agent_deleted_line($app_id, $at)
{
    static $eras = array();

    $app_id = (int) $app_id;
    $deleted = ws_agents_deleted()[$app_id] ?? array();

    if (!$deleted || ((int) $at <= 0)) {
        return null;
    }

    if (!isset($eras[$app_id])) {
        $eras[$app_id] = ws_agent_eras(db_items("SELECT id, created_at FROM ws_agents WHERE app_id = '" . $app_id . "' AND kind IN ('app', 'model') ORDER BY id"), $deleted);
    }

    $era = ws_agent_era_at($eras[$app_id], (int) $at);

    if ($era === null) {
        return 'app';
    }

    return ($era['until'] > 0) ? $era['row'] : null;
}

/**
 * A deleted agent as the sender of its lines (ws_app_sender()'s shape).
 *
 * @param int   $app_id
 * @param array $row    ws_agents_deleted row
 * @return array with deleted_agent, the word that says so
 */
function ws_agent_deleted_sender($app_id, $row)
{
    return array(
        'id'            => 0,
        'app_id'        => (int) $app_id,
        'name'          => ws_agent_deleted_name($row),
        'username'      => '',
        'role'          => 3,
        'title'         => lang('AI agent'),
        'presence'      => 'offline',
        'app'           => true,
        'agent'         => true,
        'deleted_agent' => lang('Deleted'),
    ) + ws_agent_face(array());
}
