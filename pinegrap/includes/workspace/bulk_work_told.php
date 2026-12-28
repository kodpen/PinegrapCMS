<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an assistant is told of a card of many rows (bulk.php,
 * bulk_work.php, bulk_orders.php): how many records and how many rows, the
 * records of each step by the number or name a person sees, and the rows that
 * are not proposed with their reasons. Read from the rows the card keeps,
 * never from what was asked for. Loaded where such a card is told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

if (!defined('WS_BULK_WORK_NAMES')) {
    // The records one list names, in number and in characters; the others are
    // counted.
    define('WS_BULK_WORK_NAMES', 20);
    define('WS_BULK_WORK_NAMES_LENGTH', 400);
    // The reasons told one by one.
    define('WS_BULK_WORK_REASONS', 20);
}

/**
 * Names after one another, each once, with the count of those left out. The
 * first is always named. Pure.
 *
 * @param string[] $names
 * @param int      $total how many there are, when more than are given
 * @param bool     $whole every name given
 * @return string "#1731, #1736 and 4 more"
 */
function ws_bulk_told_names($names, $total = 0, $whole = false)
{
    $names = array_values(array_unique(array_filter(array_map('strval', (array) $names), 'strlen')));
    $total = max((int) $total, count($names));
    $told = array();
    $length = 0;

    foreach ($names as $name) {
        $length += mb_strlen($name) + 2;

        if (!$whole && $told && ((count($told) >= WS_BULK_WORK_NAMES) || ($length > WS_BULK_WORK_NAMES_LENGTH))) {
            break;
        }

        $told[] = $name;
    }

    $more = $total - count($told);

    return implode(', ', $told) . (($more > 0) ? ($told ? ' and ' . $more . ' more' : (string) $more) : '');
}

/**
 * A count of records in the words the model writes from. Pure.
 *
 * @param string $type
 * @param int    $count
 * @return string "3 orders"
 */
function ws_bulk_work_told_count($type, $count)
{
    $words = array('order' => 'order', 'task' => 'task', 'plan_item' => 'plan item', 'erp_account' => 'account');

    return (int) $count . ' ' . ($words[(string) $type] ?? 'record') . (((int) $count === 1) ? '' : 's');
}

/**
 * What a row's record is called: an order by its number alone, a task that
 * is not proposed by its number, a plan item out of reach by its kind, any
 * other as the card names it.
 *
 * @param string $type
 * @param array  $shown  a row of the card's sample
 * @param bool   $others others read the answer: contact values are masked
 * @return string
 */
function ws_bulk_work_told_name($type, $shown, $others = false)
{
    $label = trim((string) ($shown['label'] ?? ''));
    $refused = ((int) ($shown['row'] ?? 0) === 0);

    if (($type === 'order') || (($type === 'task') && $refused && preg_match('/^' . preg_quote(lang('T'), '/') . '-\d+(\s|$)/u', $label))) {
        return (string) strtok($label, ' ');
    }

    if (($type === 'plan_item') && $refused && ((string) ($shown['to'] ?? '') === lang('You cannot change this item.'))) {
        return 'a plan item';
    }

    if ($others) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_card.php');
        $label = ws_contact_values_masked($label);
    }

    return $label;
}

/**
 * The rows of a card put together by what became of them, their step and
 * their reason.
 *
 * @param array $spec   the card's rows
 * @param array $state  sample, rows (what each came to)
 * @param bool  $others
 * @param bool  $brief  by what became of them alone
 * @return array[] mark ('' waiting), refused, step, why, rows, names
 */
function ws_bulk_work_told_groups($spec, $state, $others = false, $brief = false)
{
    $type = (string) $spec['type'];
    $steps = array();
    $groups = array();

    if (ws_bulk_orders_is($spec)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');
        $steps = ws_bulk_orders_labels();
    }

    foreach (ws_bulk_work_present($spec, $state)['rows'] as $shown) {
        $refused = ((string) $shown['state'] === 'refused');
        $action = $refused ? '' : (string) ($spec['rows'][(int) ($shown['row'] ?? 0)]['action'] ?? '');
        $step = $brief ? '' : (string) ($steps[$action] ?? $action);
        $why = $brief ? '' : (string) ($refused ? $shown['to'] : $shown['why']);

        // What a written row left is not a reason.
        $why = ((string) $shown['state'] === 'done') ? '' : $why;

        if ($others && ($why !== '')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_card.php');
            $why = ws_contact_values_masked($why);
        }

        $why = (mb_strlen($why) > 300) ? rtrim(mb_substr($why, 0, 299)) . '…' : $why;
        $key = json_encode(array($shown['state'], $step, $why));
        $groups[$key] = $groups[$key] ?? array('mark' => (string) $shown['mark'], 'refused' => $refused, 'step' => $step, 'why' => $why, 'rows' => 0, 'names' => array());
        $groups[$key]['rows']++;
        $groups[$key]['names'][] = ws_bulk_work_told_name($type, $shown, $others);
    }

    return array_values($groups);
}

/**
 * How many records the rows of a card stand for: an order has a row for each
 * step, a new record one of its own. Pure.
 *
 * @param array $spec
 * @return int
 */
function ws_bulk_work_told_records($spec)
{
    $records = array();

    foreach ((array) ($spec['rows'] ?? array()) as $key => $row) {
        $records[((int) ($row['id'] ?? 0) > 0) ? 'id' . (int) $row['id'] : 'row' . $key] = true;
    }

    return count($records);
}

/**
 * What is said of the numbers a card's records are named by, where a number
 * is not the id a tag holds: an order's. A task's number is its id, the
 * others are named by their titles. Pure.
 *
 * @param string $type
 * @return string '' when there is nothing to say
 */
function ws_bulk_work_told_numbers($type)
{
    return ((string) $type === 'order') ? 'Order numbers, not ids: write #1731 as it stands, never inside a tag.' : '';
}

/**
 * What the model is told of a card it proposed.
 *
 * @param array $checked ws_bulk_input(): spec, sample
 * @param bool  $others  others read the answer (ws_change_told_to_others())
 * @return array ok, card, records, rows, steps, left_out, note; numbers for
 *               orders (ws_bulk_work_told_numbers())
 */
function ws_bulk_work_told($checked, $others = false)
{
    $spec = $checked['spec'];
    $rows = count($spec['rows']);
    $records = ws_bulk_work_told_count($spec['type'], ws_bulk_work_told_records($spec));
    $steps = array();
    $left = array();
    $rest = array();

    foreach (ws_bulk_work_told_groups($spec, array('sample' => $checked['sample']), $others) as $group) {
        if (!$group['refused']) {
            $steps[] = (($group['step'] !== '') ? array('step' => $group['step']) : array())
                + array('rows' => $group['rows'], 'records' => ws_bulk_told_names($group['names']));
        } elseif (count($left) < WS_BULK_WORK_REASONS) {
            $left[] = array('records' => ws_bulk_told_names($group['names']), 'why' => $group['why']);
        } else {
            $rest = array_merge($rest, $group['names']);
        }
    }

    if ($rest) {
        $left[] = array('records' => ws_bulk_told_names($rest), 'why' => 'Other reasons, each shown on the card.');
    }

    $numbers = ws_bulk_work_told_numbers($spec['type']);

    return array(
        'ok'      => true,
        'card'    => ws_bulk_work_summary($spec, $rows, !$others),
        'records' => $records,
        'rows'    => $rows,
        'steps'   => $steps,
        'note'    => 'Proposed, not done: one card for ' . $records . ' in ' . $rows . ' row' . (($rows === 1) ? '' : 's') . ', which the person who asked applies together or row by row. Propose none of them again one at a time.'
            . ' Then call answer, saying what you propose, for how many records and which: only those under steps are on the card. Name no other you read or searched, and never give the number of rows as the number of records.'
            . ($left ? ' The rows of left_out are not proposed: say each with its reason. A record named there may stand on the card with another step.' : ''),
    ) + (($numbers !== '') ? array('numbers' => $numbers) : array()) + ($left ? array('left_out' => $left) : array());
}

/**
 * A stored card of rows as a later turn and a read of the card tell it: its
 * heading, then a line for each step and for each thing that became of rows.
 *
 * @param array $spec  the card's fields
 * @param array $state the card's snapshot
 * @param bool  $whole every record named, a line for each reason
 * @return string[] at most six unless whole
 */
function ws_bulk_work_told_lines($spec, $state, $whole = false)
{
    $rows = count((array) $spec['rows']);
    $groups = ws_bulk_work_told_groups($spec, $state);

    if (!$whole && (count($groups) > 5)) {
        $groups = ws_bulk_work_told_groups($spec, $state, false, true);
    }

    $numbers = ws_bulk_work_told_numbers($spec['type']);
    $lines = array('card: ' . ws_bulk_work_summary($spec, $rows) . ' (' . ws_bulk_work_told_count($spec['type'], ws_bulk_work_told_records($spec)) . ' in ' . $rows . ' row' . (($rows === 1) ? '' : 's') . ')' . (($numbers !== '') ? '. ' . $numbers : ''));

    foreach ($groups as $group) {
        $lines[] = implode(' - ', array_filter(array($group['mark'], $group['step'], $group['why']), 'strlen'))
            . ' (' . $group['rows'] . ' row' . (($group['rows'] === 1) ? '' : 's') . '): ' . ws_bulk_told_names($group['names'], 0, $whole);
    }

    return array_map('trim', $whole ? $lines : array_slice($lines, 0, 6));
}

/**
 * What a stored bulk card holds, before its stored fields: the lines of a
 * card of rows, or how many records a rule reaches and the first by name.
 *
 * @param array $change a ws_ai_changes row; fields emptied where the reader
 *                      may not see its values
 * @param bool  $whole
 * @return array lines, work (the lines stand for the stored fields as well)
 */
function ws_bulk_card_told_lines($change, $whole = false)
{
    $spec = json_decode((string) ($change['fields'] ?? ''), true);
    $state = json_decode((string) ($change['snapshot'] ?? ''), true);

    if (((string) ($change['action'] ?? '') !== 'bulk') || !is_array($spec) || !is_array($state)) {
        return array('lines' => array(), 'work' => false);
    }

    if (ws_bulk_work_is($spec) && is_array($spec['rows'] ?? null)) {
        return array('lines' => ws_bulk_work_told_lines($spec, $state, $whole), 'work' => true);
    }

    $names = array_column(array_filter((array) ($state['sample'] ?? array()), 'is_array'), 'label');
    $count = (int) ($state['total'] ?? ($state['matched'] ?? 0));

    return array('lines' => ($names && ($count > 0)) ? array('reaches ' . ws_bulk_work_told_count('', $count) . ': ' . ws_bulk_told_names($names, $count)) : array(), 'work' => false);
}
