<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a change that waits for the person's choice. Where a value is
 * one of several, a kind asks for the field `chosen` beside it, and Pinegrap
 * AI gives it only after the person's answer: the value refused only for want
 * of the choice is kept beside the proposals, on no card, until `chosen`
 * completes it.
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
 * The change a call goes on from. The choice alone completes the value kept
 * for it. Another value drops what was kept, and the choice made about the
 * value before it: a choice is about the one value the person was asked for.
 * Pure.
 *
 * @param array  $state  the conversation, by reference: change_asked
 * @param string $key    type:action:id
 * @param array  $change what is proposed for the record so far
 * @param array  $values the fields of this call, name => value
 * @return array the change
 */
function ws_change_asked_start(&$state, $key, $change, $values)
{
    if (array_keys($values) === array('chosen')) {
        return $state['change_asked'][$key] ?? $change;
    }

    unset($state['change_asked'][$key]);
    $as_list = function ($held) {
        return array_map('strval', array_filter((array) $held, 'is_scalar'));
    };

    foreach (array_diff_key($values, array('chosen' => 1)) as $field => $value) {
        if (isset($change['fields'][$field]) && ($as_list($change['fields'][$field]) !== $as_list($value))) {
            unset($change['fields']['chosen']);
        }
    }

    return $change;
}

/**
 * Keeps a change that was refused for want of the person's choice, and lets
 * go of one that is proposed. Pure.
 *
 * @param array  $state   the conversation, by reference: change_asked
 * @param string $key
 * @param array  $change
 * @param array  $checked ws_changes_input(): ok; asks, the field it wants
 * @return string what the assistant is told beside the refusal, '' for none
 */
function ws_change_asked_keep(&$state, $key, $change, $checked)
{
    if (!empty($checked['ok'])) {
        unset($state['change_asked'][$key]);
    }

    if (empty($checked['asks'])) {
        return '';
    }

    unset($change['fields']['chosen']);
    $state['change_asked'][$key] = $change;

    return ' What you gave is kept, not proposed. Once the person has named this one, call propose_change for the same record with field chosen, value true, and nothing else. Never before they did: the choice is theirs.';
}

/**
 * Beside the word to propose again what was refused: a value that waits for
 * the person's choice is asked for, not proposed. Pure.
 *
 * @return string
 */
function ws_change_asked_told()
{
    return ' What waits for the person\'s choice cannot be mended by you: where they have not named the one, answer with that question and do not propose it.';
}
