<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether a proposed change has a way back, for the words of its
 * card (ws_changes_map(), changes.php), of a chain's step
 * (change_chain_card.php) and of "Apply all" (assistant_talk_cards.php).
 *
 * The tier (agent_tiers.php) answers another question: who may apply a
 * change. A price is a person's to decide and is written back in a moment,
 * so a card never reads "This cannot be undone" off the tier.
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
 * The bin that keeps a deleted record of a kind.
 *
 * @param string $type
 * @return string site (the Recycle Bin), task (Deleted tasks) or '' for a
 *                kind, or a site, whose deletion is for good
 */
function ws_change_bin_of($type)
{
    if (ws_change_binned($type)) {
        return 'site';
    }

    switch ((string) $type) {
        case 'page_new':
        case 'form_new':
            return ws_change_recycle_ready() ? 'site' : '';

        case 'short_link':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_kinds.php');
            ws_ai_content_short_link_load();

            return pg_short_link_recycle_ready() ? 'site' : '';

        case 'task':
            return ws_task_bin_ready() ? 'task' : '';
    }

    return '';
}

/**
 * What a card says of a deletion a bin keeps. Pure but for lang().
 *
 * @param string $bin ws_change_bin_of()
 * @return string '' for none
 */
function ws_change_bin_said($bin)
{
    $words = array(
        'site' => lang('This moves the record to the Recycle Bin, where it can be restored.'),
        'task' => lang('This moves the task to Deleted tasks, where it can be restored.'),
    );

    return $words[(string) $bin] ?? '';
}

/**
 * The chip of a deletion's card: where the record goes. Pure but for lang().
 *
 * @param string $bin ws_change_bin_of()
 * @return string
 */
function ws_change_bin_label($bin)
{
    $words = array(
        'site' => lang('To the Recycle Bin'),
        'task' => lang('To Deleted tasks'),
    );

    return $words[(string) $bin] ?? lang('To be deleted');
}

/**
 * The actions that issue a document or tell somebody outside the site. A
 * new action of that sort is added here. Pure.
 *
 * @return string[]
 */
function ws_change_no_way_back_actions()
{
    return array_merge(array('ship', 'reply', 'contact', 'call', 'issue', 'email', 'remind'), ws_order_document_actions());
}

/**
 * The fields whose value sends, issues or refunds something, or drops what
 * nobody can tell again: kind => field => the values that do, true for each
 * value but an empty one. A new field of that sort is added here. Pure.
 *
 * @return array
 */
function ws_change_no_way_back_fields()
{
    return array(
        // Refunds the payment and e-mails the customer.
        'order'             => array('status' => array('cancelled')),
        // A cancelled one is made ready again on its screen.
        'campaign'          => array('status' => array('ready')),
        // Everybody who reserved is told that the day is off.
        'calendar_day'      => array('day' => true),
        'cart_quote'        => array('status' => array('cancelled')),
        'erp_make'          => array('status' => array('cancelled')),
        'booking'           => array('status' => true, 'start_at' => true),
        'flow_state'        => array('run' => true),
        'mail_reply'        => array('send' => true),
        // Its products no longer say which option they came in.
        'product_attribute' => array('remove_options' => true),
    );
}

/**
 * Is there nothing that brings back what a change does? A new record is
 * deleted and an old value is written again, so neither is for good; a kind
 * or an action nobody knows, and a row that cannot be read, are.
 *
 * @param array         $row    ws_ai_changes: record_type, action, fields
 * @param array         $types  ws_change_types()
 * @param callable|null $bin_of ws_change_bin_of() by default
 * @return bool
 */
function ws_change_no_way_back($row, $types, $bin_of = null)
{
    $type = (string) ($row['record_type'] ?? '');
    $action = (string) ($row['action'] ?? '');
    $fields = json_decode((string) ($row['fields'] ?? ''), true);

    if (!isset($types[$type]) || !is_array($fields)) {
        return true;
    }

    if ($action === 'bulk') {
        // A row each with an action of its own (bulk_orders.php).
        if (array_intersect(array_filter(array_column((array) ($fields['rows'] ?? array()), 'action'), 'is_string'), ws_change_no_way_back_actions())) {
            return true;
        }

        // One rule for many records: what it sets, by name.
        $action = ((string) ($fields['action'] ?? '') !== '') ? (string) $fields['action'] : 'update';
        $values = (array) ($fields['values'] ?? array());

        if ((string) ($fields['field'] ?? '') !== '') {
            $values[(string) $fields['field']] = $fields['value'] ?? '';
        }
    } else {
        $values = array_column($fields, 'to', 'name');
    }

    if ($action === 'delete') {
        return call_user_func($bin_of ?? 'ws_change_bin_of', $type) === '';
    }

    // A part of an order's payment is a receipt, taken back on its own screen
    // as an invoice's payment is. The one that ends the wait tells the buyer.
    if (($type === 'order') && ($action === 'paid') && ((string) ($values['part'] ?? '') === 'receipt')) {
        return false;
    }

    if (in_array($action, ws_change_no_way_back_actions(), true)) {
        return true;
    }

    if (!in_array($action, array('create', 'update', 'add', 'remove', 'accept', 'reject', 'reopen', 'payment'), true)) {
        return true;
    }

    // A return's every move is told to the customer.
    if ($type === 'return') {
        return true;
    }

    foreach (ws_change_no_way_back_fields()[$type] ?? array() as $name => $does) {
        if (!empty($values[$name]) && (($does === true) || in_array($values[$name], $does, true))) {
            return true;
        }
    }

    return false;
}

/**
 * What a card says of the fields it empties with no Undo. Pure but for lang().
 *
 * @param int $count filled fields it empties
 * @return string '' for none
 */
function ws_change_empties_said($count)
{
    return ($count > 0)
        ? lang(array('string' => 'This empties {var:1} filled field{suffix:1}, and that cannot be undone.', 'vars' => array((int) $count), 'suffix' => ((int) $count === 1) ? '' : 's'))
        : '';
}

/**
 * How many filled fields one record's change empties; of a form's answers
 * and a record's translations each text counts. An empty choice is a choice.
 * Pure.
 *
 * @param array $kind   ws_change_types() row
 * @param array $fields the change's fields: name, from, to
 * @return int
 */
function ws_change_empties($kind, $fields)
{
    $count = 0;

    foreach ((array) $fields as $item) {
        $field = ws_change_field($kind, (string) ($item['name'] ?? ''));

        if (!$field || ($field[0] === 'enum') || ((string) $field[3] === '')) {
            continue;
        }

        $from = in_array($field[0], array('answers', 'texts'), true) ? (array) ($item['from'] ?? array()) : array($item['from'] ?? '');
        $to = in_array($field[0], array('answers', 'texts'), true) ? (array) ($item['to'] ?? array()) : array($item['to'] ?? '');

        foreach ($from as $key => $was) {
            if (!in_array($was, array('', '0000-00-00', array()), true) && ws_change_value_empty($to[$key] ?? $was)) {
                $count++;
            }
        }
    }

    return $count;
}

/**
 * The sentence of a waiting change of one record that empties fields, or ''
 * where a person's Apply can be undone on its card.
 *
 * @param array $row    ws_ai_changes
 * @param array $types  ws_change_types()
 * @param array $fields the change's fields: name, from, to
 * @return string
 */
function ws_change_empties_line($row, $types, $fields)
{
    $type = (string) ($row['record_type'] ?? '');
    $count = ((string) ($row['action'] ?? '') === 'update') ? ws_change_empties($types[$type] ?? array(), $fields) : 0;

    if (($count === 0) || ((in_array($type, ws_agent_undo_always(), true) || ws_agent_undo_asked($row, $types)) && (ws_agent_undo_reverse($row, $types) !== null))) {
        return '';
    }

    return ws_change_empties_said($count);
}
