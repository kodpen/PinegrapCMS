<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a chain of changes as one card: the card a talk, the panel's
 * column, the Studio and the dashboard show in place of its steps
 * (ws_change_chain_talk_card()), and the same data on the chain's first
 * entry for a channel and a task (ws_change_chain_entries_cards()).
 * assets/js/pg_assistant_chain.js draws it everywhere.
 *
 * What the reader may see of each step is decided in ws_change_chain_card().
 *
 * Loaded with require_once where an answer proposes a chain.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php');

/**
 * The words of the card's buttons and lines. Pure but for lang(); {n} is
 * filled in by the script, as the count follows the ticks.
 *
 * @return array
 */
function ws_change_chain_words()
{
    return array(
        'apply'     => lang(array('string' => 'Apply {var:1} steps', 'vars' => '{n}')),
        'apply_one' => lang('Apply 1 step'),
        'dismiss'   => lang('Dismiss'),
        'again'     => lang('Try again from here'),
        'leave'     => lang('Leave the rest'),
        'waiting'   => lang('Waiting'),
        'running'   => lang('Being applied…'),
        'done'      => lang('Done'),
        'failed'    => lang('Failed'),
        'left'      => lang('Not done'),
        'undone'    => lang('Undone'),
        'already'   => lang('Already there'),
        'undo'      => lang('Undo'),
        'open'      => lang('Show the card'),
        'needed'    => lang('A later step waits on this one.'),
        'include'   => lang(array('string' => 'Include step {var:1}', 'vars' => '{n}')),
        'money_ask' => lang('Apply the steps that give money back?'),
        'cancel'    => lang('Cancel'),
        'retry'     => lang('Something went wrong. Please try again.'),
    );
}

/**
 * What a step does, in the words of its screen: "Issue the Invoice",
 * "Cancel the order". Pure but for lang().
 *
 * @param array $row   ws_ai_changes
 * @param array $entry ws_changes_map() entry
 * @return string
 */
function ws_change_chain_step_title($row, $entry)
{
    if (!empty($entry['hidden'])) {
        return (string) $entry['type_label'];
    }

    $type = (string) $row['record_type'];
    $action = (string) $row['action'];
    $values = array_column((array) json_decode((string) $row['fields'], true), 'to', 'name');

    if (($type === 'order') && ($action === 'update') && (($values['status'] ?? '') === 'cancelled')) {
        return lang('Cancel the order');
    }

    if (ws_order_document_is($type, $action)) {
        return (string) $entry['action_label'];
    }

    return (((string) $entry['action_label'] !== '') ? $entry['action_label'] : lang('Change')) . ' · ' . $entry['type_label'];
}

/**
 * The one line of a chain nobody has to decide any more: "Applied · 3 steps
 * · 15:24", "2 of 3 applied · 15:24". Pure but for lang().
 *
 * @param array $chain ws_change_chain_card()
 * @return string
 */
function ws_change_chain_line($chain)
{
    if ($chain['applied'] > 0) {
        $parts = ($chain['applied'] === $chain['total'])
            ? array(lang('Applied'), lang(array('string' => '{var:1} steps', 'vars' => $chain['total'])))
            : array(lang(array('string' => '{var:1} of {var:2} applied', 'vars' => array($chain['applied'], $chain['total']))));
    } else {
        $parts = array(in_array('undone', array_column($chain['steps'], 'state'), true) ? lang('Undone') : lang('Dismissed'));
    }

    // Money a step left for staff to give back is no plain "Applied".
    foreach ($chain['steps'] as $step) {
        if (!empty($step['found']['owed'])) {
            $parts[] = (string) $step['found']['line'];
        }
    }

    return implode(' · ', array_filter(array_merge($parts, array((string) $chain['decided'])), 'strlen'));
}

/**
 * Why the reader has no button that applies the steps still open; '' for
 * who has one. Pure but for lang().
 *
 * @param array $chain ws_change_chain_card()
 * @return string
 */
function ws_change_chain_why($chain)
{
    if (!in_array($chain['state'], array('waiting', 'stopped'), true) || $chain['can_apply'] || $chain['can_try']) {
        return '';
    }

    if ($chain['can_leave'] && in_array(true, array_column($chain['steps'], 'gone'), true)) {
        return lang('The record is gone.');
    }

    return $chain['can_leave'] ? lang('You may not change a record of this kind, so this cannot be applied.')
        : lang(array('string' => 'Only {var:1} can apply these steps.', 'vars' => $chain['asker']));
}

/**
 * A chain as a card of a talk. Its id is no number, so nothing that decides
 * or gathers single changes takes it. Pure but for lang().
 *
 * @param array $chain ws_change_chain_card()
 * @return array
 */
function ws_change_chain_talk_card($chain)
{
    $states = array('waiting' => 'pending', 'running' => 'applying', 'stopped' => 'failed');
    $decided = ($chain['applied'] > 0) ? 'applied' : (in_array('undone', array_column($chain['steps'], 'state'), true) ? 'undone' : 'dismissed');
    $rows = array();

    foreach ($chain['steps'] as $step) {
        $rows[] = array('label' => '', 'from' => '', 'to' => $step['position'] . '. ' . $step['title'], 'html' => '');
    }

    return array(
        'id'          => 'chain:' . $chain['id'],
        'ask'         => 'chain',
        'icon'        => 'bi-list-ol',
        'action'      => lang(array('string' => '{var:1} steps', 'vars' => $chain['total'])),
        'kind'        => '',
        'name'        => (string) $chain['head']['text'],
        'record_html' => (string) $chain['head']['html'],
        'does'        => lang(array('string' => '{var:1} steps, applied in order', 'vars' => $chain['total'])),
        'rows'        => $rows,
        // Why there is no button.
        'why'         => ws_change_chain_why($chain),
        'status'      => $states[$chain['state']] ?? $decided,
        'line'        => ($chain['state'] === 'done') ? ws_change_chain_line($chain) : '',
        'alone'       => true,
        'can_apply'   => false,
        'can_dismiss' => false,
        'can_undo'    => false,
        'chain'       => $chain,
        'words'       => ws_change_chain_words(),
    );
}

/**
 * What the answer to a press carries: the chain as it stands and the card
 * around it (its state and, once decided, its line), which the screen
 * already has the words of.
 *
 * @param array|null $chain ws_change_chain_card()
 * @return array chain, card
 */
function ws_change_chain_said($chain)
{
    return array(
        'chain' => $chain,
        'card'  => $chain ? array_diff_key(ws_change_chain_talk_card($chain), array('chain' => 1, 'words' => 1)) : null,
    );
}

/**
 * The cards of an answer's changes, each chain as one card where its first
 * step stood.
 *
 * @param array    $viewer
 * @param array[]  $changes ws_changes_map() entries of one answer
 * @param callable $card    draws an entry of no chain
 * @return array[]
 */
function ws_change_chain_cards($viewer, $changes, $card)
{
    $cards = array();

    foreach (ws_change_chain_entries_cards($viewer, $changes) as $change) {
        if (empty($change['chain'])) {
            $cards[] = $card($change);
        } elseif (isset($change['chain']['card'])) {
            $cards[] = $change['chain']['card'];
        }
    }

    return $cards;
}

/**
 * The entries with each chain's card on its first one (chain.card).
 *
 * @param array   $viewer
 * @param array[] $changes ws_changes_map() entries of one answer
 * @return array[]
 */
function ws_change_chain_entries_cards($viewer, $changes)
{
    $seen = array();

    foreach ($changes as $index => $change) {
        $id = (int) ($change['chain']['id'] ?? 0);

        if (($id <= 0) || isset($seen[$id])) {
            continue;
        }

        // A talk's lines come with the cards their messages were given.
        $seen[$id] = true;
        $chain = isset($change['chain']['card']) ? null : ws_change_chain_card($viewer, $id, $changes);

        if ($chain) {
            $changes[$index]['chain']['card'] = ws_change_chain_talk_card($chain);
        }
    }

    return $changes;
}
