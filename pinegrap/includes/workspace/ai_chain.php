<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a chain of changes as Pinegrap AI and the assistant of a
 * flow's job propose one: propose_change with action chain, the steps in
 * order. Each step meets what a change proposed on its own meets (the
 * application's permissions, records that were read), then the chain is
 * checked as it will be stored (change_chain_steps.php).
 *
 * Loaded with require_once when propose_change is given a chain.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');

/**
 * The steps of a call in the shape ws_changes_input() reads, as models write
 * them: a JSON string or a list, "product.name" for a field, a product's
 * quantity as the stock kind it is. Pure.
 *
 * @param mixed $chain
 * @return array[]
 */
function ws_ai_chain_steps($chain)
{
    $chain = is_string($chain) ? json_decode($chain, true) : $chain;
    $steps = array();

    foreach (is_array($chain) ? array_values($chain) : array() as $step) {
        $step = is_array($step) ? $step : array();
        $word = function ($name, $else = '') use ($step) {
            return (is_scalar($step[$name] ?? null) && (trim((string) $step[$name]) !== '')) ? strtolower(trim((string) $step[$name])) : $else;
        };
        $sent = is_string($step['fields'] ?? null) ? json_decode($step['fields'], true) : ($step['fields'] ?? null);
        $fields = array();

        foreach (is_array($sent) ? $sent : array() as $name => $value) {
            $name = strtolower(trim((string) $name));
            $fields[(strpos($name, '.') !== false) ? substr($name, strrpos($name, '.') + 1) : $name] = $value;
        }

        $out = array('type' => $word('type'), 'action' => $word('action', 'update'));

        if (($out['type'] === 'product') && ($out['action'] === 'update') && (array_keys($fields) === array('quantity'))) {
            $out['type'] = 'stock';
        }

        if ($out['action'] !== 'create') {
            $out['id'] = ctype_digit($word('id')) ? (int) $step['id'] : $word('id');
        }

        $out['fields'] = $fields;

        foreach (array('reason' => 400, 'new' => 40) as $name => $most) {
            if (is_scalar($step[$name] ?? null) && (trim((string) $step[$name]) !== '')) {
                $out[$name] = trim(mb_substr((string) $step[$name], 0, $most));
            }
        }

        $steps[] = $out;
    }

    return $steps;
}

/**
 * Keeps a chain for the answer being put together. An answer holds one:
 * another call puts its steps in place of the ones before.
 *
 * @param array $row
 * @param array $state by reference: proposals, seen
 * @param array $args  chain, reason
 * @return array what the model is told
 */
function ws_ai_propose_chain($row, &$state, $args)
{
    $steps = ws_ai_chain_steps($args['chain'] ?? null);
    $fixed = 'Leave out a step that cannot be done, call propose_change again with the whole chain, and say in your answer which step you left out and why.';

    if (empty($steps)) {
        return array('error' => 'chain is a JSON list of ' . WS_CHAIN_STEPS_MIN . ' to ' . WS_CHAIN_STEPS_MAX . ' objects of {type, action, id, fields, reason}, in the order they are applied.');
    }

    // A field by the name it was told by, as in a change of its own.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');
    $given = array();

    foreach ($steps as $step) {
        $given += (array) ($step['fields'] ?? array());
    }

    $rules = ws_ai_change_kinds_gate($row, $state, array_column($steps, 'type'), $given);

    if ($rules !== null) {
        return $rules;
    }

    $misread = ws_change_fields_misread(array(array('chain' => $steps)));

    if ($misread !== '') {
        return array('error' => $misread);
    }

    $types = ws_change_types();

    foreach ($steps as $index => $step) {
        $step['fields'] = $steps[$index]['fields'] = ws_change_fields_keyed($step['type'], $step['fields']);

        if (!isset($types[$step['type']])) {
            return array('error' => 'chain[' . $index . ']: type is one of: ' . implode(', ', array_keys($types)) . '.');
        }

        // A record a step before it makes has no id to have been read.
        $made = ($step['action'] !== 'create') && (ws_change_chain_ref($step['id']) > 0);

        foreach ($step['fields'] ?: array('' => '') as $field => $value) {
            $refused = ws_ai_propose_refusal($row, $state, $step['type'], $made ? 'create' : $step['action'], (int) ($step['id'] ?? 0), $field, $value);

            if ($refused !== '') {
                return array('error' => 'chain[' . $index . ']: ' . $refused);
            }
        }

        $unsaid = ws_change_measures_unsaid($types[$step['type']], $step['fields']);

        if ($unsaid !== '') {
            return array('error' => 'chain[' . $index . ']: ' . $unsaid);
        }

        if ($step['type'] === 'mail_state') {
            $steps[$index]['fields'] = ws_ai_mk_fields($step['fields'], (int) $row['requested_by']);
        }
    }

    $others = (array) ($state['proposals']['changes'] ?? array());
    unset($others['chain']);
    $most = (int) ($state['changes_max'] ?? WS_CHANGES_PER_ANSWER);

    if (ws_ai_changes_count($others) + count($steps) > $most) {
        $state['changes_over'] = $most;

        return array('error' => 'An answer takes at most ' . $most . ' changes, each step of a chain counted.');
    }

    $change = array(
        'type'   => (string) $steps[0]['type'],
        'action' => 'chain',
        'id'     => 0,
        'chain'  => $steps,
        'fields' => array(),
        'reason' => '',
    );
    $checked = ws_changes_input(array(ws_ai_change_out($change)), (int) $row['requested_by'], (int) $row['channel_id'], (int) ($row['task_id'] ?? 0));

    if (!$checked['ok']) {
        return array('error' => $checked['error'] . ' ' . $fixed);
    }

    $state['proposals']['changes']['chain'] = $change;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');

    return array(
        'ok' => true,
        // What the card of each step writes, for the words of the answer.
        'card' => ws_change_cards_fields_told($checked['rows']),
        'words' => ws_change_card_told_note(),
        'note' => 'Proposed, not done: the ' . count($steps) . ' steps are shown under your answer, and the person who asked applies them one after another. Then call answer, saying that you propose them.',
    ) + ws_off_sale_told($checked['rows'], ws_ai_viewer((int) $row['requested_by']));
}

/**
 * Why a job may not propose a chain, '' when it may: every step stands
 * within the job's permission and is no text the job writes with
 * write_translation, a turn of a list proposes for its record in hand alone,
 * and a trial, which keeps one change at a time, takes none.
 *
 * @param array $job   ws_assist_jobs
 * @param array $state
 * @param array $args
 * @return string
 */
function ws_assist_chain_refusal($job, $state, $args)
{
    if (!empty($job['trial'])) {
        return 'A trial keeps single changes only: propose each change on its own.';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_translation.php');

    $steps = ws_ai_chain_steps($args['chain'] ?? null);
    $named = array();

    foreach ($steps as $step) {
        $named[] = $step['type'] . ':' . (int) ($step['id'] ?? 0);
    }

    if (isset($state['record']) && !in_array($state['record'], $named, true)) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => 'propose_change', 'record_type' => (string) ($steps[0]['type'] ?? ''), 'action' => 'other', 'record_id' => 0));

        return 'This turn is about the record <#' . $state['record'] . '> only: a chain of this turn changes that record in one of its steps.';
    }

    foreach ($steps as $index => $step) {
        $id = (int) ($step['id'] ?? 0);
        $why = ws_assist_tr_propose_refusal($step['type'], !empty($state['tr_writing']));

        if ($why !== '') {
            return 'chain[' . $index . ']: ' . $why;
        }

        if (($id > 0) && isset($state['record']) && ($state['record'] !== $step['type'] . ':' . $id)) {
            $why = 'this turn is about the record <#' . $state['record'] . '> only.';
        } elseif (!in_array(ws_assist_gate($job, $step['type'], $step['action'], $id, array_map('strval', array_keys($step['fields'])), null, ws_change_chain_ref($step['id'] ?? null) > 0), array('propose', 'apply'), true)) {
            $why = 'outside the job\'s permission: this change cannot be proposed in this job.';
        }

        if ($why !== '') {
            ws_assist_log((int) $job['id'], 'refused', array('tool' => 'propose_change', 'record_type' => $step['type'], 'action' => $step['action'], 'record_id' => $id));

            return 'chain[' . $index . ']: ' . $why . ' Leave that step out.';
        }
    }

    return '';
}
