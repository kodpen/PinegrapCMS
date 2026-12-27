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
    return array_merge(array('ship', 'reply', 'contact', 'call', 'issue', 'email'), ws_order_document_actions());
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
        'campaign'          => array('status' => array('ready', 'cancelled')),
        'cart_quote'        => array('status' => array('cancelled')),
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

    if (in_array($action, ws_change_no_way_back_actions(), true)) {
        return true;
    }

    if (!in_array($action, array('create', 'update', 'add', 'remove', 'accept', 'reject', 'reopen'), true)) {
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
