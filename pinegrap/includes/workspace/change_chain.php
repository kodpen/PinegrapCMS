<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the proposed changes that belong to one chain: rows of
 * ws_ai_changes with the same chain_id, applied one after the other in the
 * order of chain_position. Read here only: a chain's steps in order, the
 * step that runs next and what state the chain as a whole is in.
 *
 * A row with chain_id 0 belongs to no chain and is no concern of this file.
 * It is loaded with require_once where a chain is read, never by
 * bootstrap.php.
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
 * The steps of one chain of one person, in the order they are applied. Rows
 * of another chain, of another person or of no chain are left out. Two steps
 * at one position go by their id. Pure.
 *
 * @param array[] $rows ws_ai_changes
 * @param int     $chain_id
 * @param int     $person_id requested_by
 * @return array[] ws_ai_changes
 */
function ws_change_chain_steps($rows, $chain_id, $person_id)
{
    if (((int) $chain_id <= 0) || ((int) $person_id <= 0)) {
        return array();
    }

    $steps = array_values(array_filter((array) $rows, function ($row) use ($chain_id, $person_id) {
        return ((int) ($row['chain_id'] ?? 0) === (int) $chain_id) && ((int) ($row['requested_by'] ?? 0) === (int) $person_id);
    }));

    usort($steps, function ($a, $b) {
        return array((int) $a['chain_position'], (int) $a['id']) <=> array((int) $b['chain_position'], (int) $b['id']);
    });

    return $steps;
}

/**
 * What state a chain as a whole is in, from the states of its steps:
 *
 * - waiting: nothing runs and the step it stands at may be started; "applied"
 *   says whether some ran already
 * - running: the step it stands at is being applied
 * - stopped: the step it stands at failed, or its record changed since it was
 *   proposed (stale); no later step runs past it
 * - done: every step was applied, put back or left aside
 *
 * The first step not finished decides. One that was put back (undone) ran
 * and one left aside (dismissed) never will, so neither holds the later ones
 * up. A state not known here stops the chain. Pure.
 *
 * @param array[] $steps ws_change_chain_steps()
 * @return array state ('' without steps), step (the row it stands at, or
 *               null), applied (how many steps are applied), total
 */
function ws_change_chain_state($steps)
{
    $states = array('pending' => 'waiting', 'applying' => 'running');
    $state = empty($steps) ? '' : 'done';
    $at = null;
    $applied = 0;

    foreach ((array) $steps as $step) {
        $status = (string) $step['status'];

        if ($status === 'applied') {
            $applied++;
        } elseif (($at === null) && !in_array($status, array('undone', 'dismissed'), true)) {
            $at = $step;
            $state = $states[$status] ?? 'stopped';
        }
    }

    return array('state' => $state, 'step' => $at, 'applied' => $applied, 'total' => count((array) $steps));
}

/**
 * The step of a chain that runs next, or null: while a step runs, after one
 * that stopped the chain, and when every step is finished. Pure.
 *
 * @param array[] $steps ws_change_chain_steps()
 * @return array|null ws_ai_changes
 */
function ws_change_chain_next($steps)
{
    $chain = ws_change_chain_state($steps);

    return ($chain['state'] === 'waiting') ? $chain['step'] : null;
}

/**
 * A person's chain as it is kept, its steps in order; empty for no chain and
 * for somebody else's.
 *
 * @param int $chain_id
 * @param int $person_id requested_by
 * @return array[] ws_ai_changes
 */
function ws_change_chain_read($chain_id, $person_id)
{
    if (((int) $chain_id <= 0) || ((int) $person_id <= 0) || !pg_schema_has('ws_ai_changes', 'chain_id')) {
        return array();
    }

    return ws_change_chain_steps((array) db_items("SELECT * FROM ws_ai_changes
        WHERE chain_id = '" . (int) $chain_id . "' AND requested_by = '" . (int) $person_id . "'"), $chain_id, $person_id);
}
