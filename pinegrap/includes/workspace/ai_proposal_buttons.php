<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the buttons that stand on the cards of an answer's proposals,
 * for the sentence that tells the reader which one to press
 * (ws_ai_proposed_words(), ai.php). Loaded where that sentence is written.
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
 * The word on the button that applies a proposed change: "Allow" for one
 * that is asked every time (ws_change_asks_words()), "Apply" for the rest.
 *
 * @param array $change a proposal: type, action, id, fields or bulk
 * @param array $types  ws_change_types()
 * @return string
 */
function ws_ai_proposal_button($change, $types)
{
    $bulk = ((string) ($change['action'] ?? '') === 'bulk');
    $fields = $bulk ? (array) ($change['bulk'] ?? array()) : array();

    if (!$bulk) {
        foreach ((array) ($change['fields'] ?? array()) as $name => $value) {
            $fields[] = array('name' => (string) $name, 'to' => $value);
        }
    }

    $row = array(
        'record_type' => (string) ($change['type'] ?? ''),
        'action'      => (string) ($change['action'] ?? ''),
        'record_id'   => (int) ($change['id'] ?? 0),
        'fields'      => json_encode($fields, JSON_PARTIAL_OUTPUT_ON_ERROR),
    );

    return ws_change_row_asks_always($row, $types) ? ws_change_asks_words()['apply'] : lang('Apply');
}

/**
 * The buttons of an answer's cards, each word once, in the order the cards
 * stand. A step of a chain has none: its steps are applied together.
 *
 * @param array      $state proposals
 * @param array|null $types ws_change_types()
 * @return string[]
 */
function ws_ai_proposal_buttons($state, $types = null)
{
    $proposals = (array) ($state['proposals'] ?? array());
    $buttons = array();

    if (!empty($proposals['tasks'])) {
        $buttons[] = lang('Open the task');
    }

    if (!empty($proposals['pages'])) {
        $buttons[] = lang('Apply');
    }

    foreach ((array) ($proposals['changes'] ?? array()) as $change) {
        if (!isset($change['chain'])) {
            $types = ($types === null) ? ws_change_types() : $types;
            $buttons[] = ws_ai_proposal_button($change, $types);
        }
    }

    foreach ((array) ($proposals['memory'] ?? array()) as $change) {
        if (!empty($change['card'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory_write.php');
            $buttons[] = ws_memory_record_yes($change['action']);
        }
    }

    if (!empty($proposals['mcp_calls'])) {
        $buttons[] = lang('Apply');
    }

    if (!empty($proposals['scheduled']) || !empty($proposals['flows'])) {
        $buttons[] = lang('Open as a flow');
    }

    return array_values(array_unique($buttons));
}

/**
 * The words that say nothing is changed yet and what to press.
 *
 * @param array      $state
 * @param bool       $after they stand after an answer, which told of the proposal
 * @param array|null $types ws_change_types()
 * @return string
 */
function ws_ai_proposal_said($state, $after = false, $types = null)
{
    $buttons = ws_ai_proposal_buttons($state, $types);

    if ($buttons === array()) {
        return $after ? lang('Nothing is changed until the steps are applied.')
            : lang('I propose the steps below. Nothing is changed until they are applied.');
    }

    if (count($buttons) === 1) {
        return lang(array(
            'string' => $after ? 'Nothing is changed until you press “{var:1}” under the proposal.' : 'I propose it below. Nothing is changed until you press “{var:1}” under it.',
            'vars'   => $buttons[0],
        ));
    }

    return lang(array(
        'string' => $after ? 'Nothing is changed until you press the button on each card ({var:1}).' : 'My proposals are below. Nothing is changed until you press the button on each card ({var:1}).',
        'vars'   => '“' . implode('”, “', $buttons) . '”',
    ));
}
