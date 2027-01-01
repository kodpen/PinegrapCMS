<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a chain of changes shows: the whole data of its card
 * (ws_change_chain_card()), its steps among the changes of an answer until
 * they are drawn as one card (ws_change_chain_entries()), and the one line
 * that says what became of it (ws_change_chain_result_text()).
 *
 * Every value comes from the change's own card (ws_changes_map()), which
 * keeps from a reader what their rights keep from them.
 *
 * Loaded with require_once where a chain is shown or applied.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_cards.php');

/**
 * The record a step made or found once it was applied; null for none.
 *
 * @param array $row ws_ai_changes
 * @return array|null type (a kind of record, or invoice), id
 */
function ws_change_chain_made($row)
{
    if ((string) $row['status'] !== 'applied') {
        return null;
    }

    $made = ws_change_chain_meta($row)['made'] ?? null;

    if (is_array($made) && ((int) ($made['id'] ?? 0) > 0)) {
        return array('type' => (string) $made['type'], 'id' => (int) $made['id']);
    }

    // The write ended and the request died before it was kept. A step that
    // makes a record of another kind (a quote its invoice) holds its own
    // record's number, which names some other record of that kind.
    if ((string) (ws_change_types()[(string) $row['record_type']]['makes'][(string) $row['action']] ?? '') !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_apply.php');

        return ws_change_chain_already($row);
    }

    return ((int) $row['record_id'] > 0) ? array('type' => (string) $row['record_type'], 'id' => (int) $row['record_id']) : null;
}

/**
 * Whether a chain was about a contact whose number is somebody else's: given
 * again since the proposal, or older on a step's record that alone brought
 * the contact in.
 *
 * @param array[] $rows  the chain's, in order
 * @param string  $about "kind:id"
 * @param array   $types ws_change_types()
 * @return bool
 */
function ws_change_chain_about_moved($rows, $about, $types)
{
    list($kind, $id) = explode(':', $about) + array('', 0);

    if (($kind !== 'contact') || (pg_contact_since((int) $id) === 0)) {
        return false;
    }

    if (!ws_change_contacts_meant($rows[0], (int) $id)) {
        return true;
    }

    foreach ($rows as $row) {
        if (((string) $row['record_type'] === 'contact') && ((int) $row['record_id'] === (int) $id)) {
            return false;
        }
    }

    foreach ($rows as $row) {
        $type = $types[(string) $row['record_type']] ?? array();

        if (isset($type['hangs']['contact']) && ((int) $row['record_id'] > 0)
            && (pg_contact_since_of((string) $type['table'], (int) $row['record_id'], (int) $id) !== (int) $id)) {
            return true;
        }
    }

    return false;
}

/**
 * The steps of a chain among the changes of an answer: each a plain line
 * that says the chain is applied as one, with none of a change's own
 * buttons. Undo stays where the kind has one and no later step stands on it.
 *
 * @param array[] $rows ws_ai_changes
 * @param array   $out  entries of ws_changes_map(), by message or request
 * @return array $out
 */
function ws_change_chain_entries($rows, $out)
{
    $kept = array();

    foreach ($rows as $row) {
        if ((int) ($row['chain_id'] ?? 0) > 0) {
            $kept[(int) $row['id']] = $row;
        }
    }

    foreach ($out as $key => $entries) {
        foreach ($entries as $index => $entry) {
            $row = $kept[(int) $entry['id']] ?? null;

            if ($row === null) {
                continue;
            }

            $steps = ws_change_chain_steps($kept, (int) $row['chain_id'], (int) $row['requested_by']);
            $state = ws_change_chain_state($steps);
            $position = (int) $row['chain_position'];

            $entry['chain'] = array('id' => (int) $row['chain_id'], 'position' => $position, 'total' => $state['total'], 'state' => $state['state'])
                + (!empty($entry['can_apply']) ? array('may' => true) : array());
            $entry['blocked'] = in_array($entry['status'], array('pending', 'applying'), true)
                ? lang(array('string' => 'Step {var:1} of {var:2}. The steps are applied together, in order, by {var:3}.', 'vars' => array($position, $state['total'], $entry['asker']))) : '';
            $entry['can_apply'] = false;
            $entry['can_dismiss'] = false;
            $entry['no_right'] = false;
            $entry['alone'] = true;
            $entry['choices_html'] = '';
            $entry['can_undo'] = !empty($entry['can_undo']) && (ws_change_chain_later_rest($row, $steps) === 0);
            $out[$key][$index] = $entry;
        }
    }

    return $out;
}

/**
 * The position of the first later step that needs this one and may still
 * count on it, or 0. Pure.
 *
 * @param array   $step  ws_ai_changes
 * @param array[] $steps the chain's
 * @return int
 */
function ws_change_chain_later_rest($step, $steps)
{
    foreach ($steps as $later) {
        if (((int) $later['chain_position'] > (int) $step['chain_position'])
            && !in_array((string) $later['status'], array('dismissed', 'undone'), true)
            && in_array((int) $step['chain_position'], array_map('intval', (array) (ws_change_chain_meta($later)['after'] ?? array())), true)) {
            return (int) $later['chain_position'];
        }
    }

    return 0;
}

/**
 * The marks of a step's line: what it does that a person has to know before
 * the press. A kind may declare its own under "marks", action => keys.
 *
 * @param array $row   ws_ai_changes
 * @param array $types ws_change_types()
 * @return array[] key, text
 */
function ws_change_chain_marks($row, $types)
{
    $type = (string) $row['record_type'];
    $action = (string) $row['action'];
    $values = array_column((array) json_decode((string) $row['fields'], true), 'to', 'name');
    $words = array(
        'lasting'  => lang('Cannot be undone'),
        'mail'     => lang('E-mails the customer'),
        'carrier'  => lang('Calls the carrier'),
        'provider' => lang('Sent to the provider'),
    );
    $keys = (array) ($types[$type]['marks'][$action] ?? array());

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');

    if (ws_change_no_way_back($row, $types)) {
        $keys[] = 'lasting';
    }

    if (($type === 'order') && ((int) $row['record_id'] > 0)) {
        $order = (array) db_item("SELECT * FROM orders WHERE id = '" . (int) $row['record_id'] . "'");

        if ($action === 'ship') {
            ws_order_ship_load();
            $mails = ws_order_ship_mail_warning_of(pg_order_shipped_mail_status(), pg_order_cancellation_mails_customer($order), pg_order_ship_mail_address($order)) !== '';
        } elseif (in_array($action, ws_order_money_actions(), true)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');
            $mails = ws_order_money_mails($action, (array) db_item("SELECT * FROM orders WHERE id = '" . (int) $row['record_id'] . "'"), $values);
        } else {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_state_warning.php');
            $mails = (($values['status'] ?? '') === 'cancelled') ? ws_order_cancel_mails($order)
                : (((string) ($order['status'] ?? '') === 'cancelled') && isset($values['status']) && ws_order_restore_mails($order));
        }

        if ($mails) {
            $keys[] = 'mail';
        }
    } elseif (($type === 'erp_invoice') && ($action === 'issue')) {
        // The site may e-mail the invoice by itself.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');

        if (ws_erp_invoice_mails_itself($row) !== '') {
            $keys[] = 'mail';
        }
    } elseif (($type === 'erp_account') && ($action === 'remind')) {
        $keys[] = 'mail';
    } elseif (($type === 'return') && (!empty($values['notify']) || in_array($values['status'] ?? '', array('approved', 'without_goods', 'rejected', 'refunded'), true))) {
        $keys[] = 'mail';
    } elseif (($type === 'booking') && (($action === 'create') || (($action === 'update') && ((int) $row['record_id'] > 0)))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_booking_chain.php');

        if (ws_booking_chain_mails($action, (int) $row['record_id'], $values)) {
            $keys[] = 'mail';
        }
    } elseif (($type === 'comment') && ($action === 'update') && ((int) $row['record_id'] > 0)) {
        // The answer to a product question.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_screen_warning.php');

        if (ws_change_comment_mails(array('id' => (int) ($row['requested_by'] ?? 0)), (int) $row['record_id'], $values)) {
            $keys[] = 'mail';
        }
    } elseif (($type === 'form') && ($action === 'update') && ((int) $row['record_id'] > 0)) {
        // Completing a submission may write to its visitor.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');
        $record = ws_change_form_row_finishes($row) ? ws_change_record('form', (int) $row['record_id']) : null;

        if (is_array($record) && ws_change_form_completes($record, $values)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
            $sends = pg_submitted_form_completing_sends($record['page_id'], $record['id'], $record['contact_id'], ws_change_form_given($record, $values));

            if ($sends['visitor'] || ($sends['flow'] === 'sure') || $sends['fee_page']) {
                $keys[] = 'mail';
            }
        }
    }

    $marks = array();

    foreach ($words as $key => $text) {
        if (in_array($key, $keys, true)) {
            $marks[] = array('key' => $key, 'text' => $text);
        }
    }

    return $marks;
}

/**
 * The money a refund step gives back, for the confirm that names it: how much
 * and where it goes; null for a step that gives none. A cancelled order's is
 * ws_order_money_ahead()'s.
 *
 * @param array $row ws_ai_changes
 * @return array|null amount, where
 */
function ws_change_chain_money($row)
{
    $values = array_column((array) json_decode((string) $row['fields'], true), 'to', 'name');

    if (((string) $row['record_type'] === 'return') && (($values['status'] ?? '') === 'refunded')) {
        return array(
            'amount' => ws_change_show('return', 'amount', $values['amount'] ?? 0, 60, (int) $row['record_id']),
            'where'  => ws_change_enum_label('return', (string) ($values['method'] ?? '')),
        );
    }

    if (((string) $row['record_type'] === 'order') && in_array((string) $row['action'], array('credit', 'refund'), true)) {
        $amount = (int) ($values['amount'] ?? 0);

        // What a till paid back already is no part of the store credit.
        if ((string) $row['action'] === 'credit') {
            $order = (array) db_item("SELECT * FROM orders WHERE id = '" . (int) $row['record_id'] . "'");
            $amount = max(0, $amount - (int) pg_credit_refund_cancel_owed($order, pg_order_cancel_refund_owed($order))['sent']);
        }

        return array(
            'amount' => ws_change_show('order', 'amount', $amount, 60, (int) $row['record_id']),
            'where'  => ((string) $row['action'] === 'credit') ? lang('As store credit on the customer\'s account') : lang('Back the way it was paid, through the payment service.'),
        );
    }

    return null;
}

/**
 * What the confirm says of a step's money, a line each.
 *
 * @param array   $row  ws_ai_changes, the step
 * @param array[] $rows the chain's
 * @return array[] amount, where, with, instead (ws_order_money_ahead_lines())
 */
function ws_change_chain_money_lines($row, $rows)
{
    if (((string) $row['record_type'] === 'order') && ((string) $row['action'] === 'update')
        && ((array_column((array) json_decode((string) $row['fields'], true), 'to', 'name')['status'] ?? '') === 'cancelled')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money_ahead.php');

        return ws_order_money_ahead_lines($row, $rows);
    }

    $gives = ws_change_chain_money($row);

    return $gives ? array($gives + array('with' => 0, 'instead' => 0)) : array();
}

/**
 * The whole data of a chain's card, for one reader:
 *
 * - id, state (waiting, running, stopped, done), total, applied, next (the
 *   position it stands at, 0 when it is done), asker (a name), proposer
 * - head: html and text of the record it is about, meta (its buyer, total
 *   and the like, where the reader may read them)
 * - steps: position, change_id, type, type_label, action, action_label, title,
 *   record_html, record_label, fields (label, from, to, html), reason,
 *   warning, hidden, marks (key, text), after (positions), after_text,
 *   state (waiting, running, done, failed, left, undone), error, already,
 *   made_html, choices (key, form, label, off, on, value), chosen, can_undo, found
 *   (ws_after_look_found(), null where there is nothing to look at), file
 *   (ws_change_chain_paper_shown(), null for none)
 * - money: position, amount, where, with and instead of each step that gives
 *   money back (ws_change_chain_money_lines()), for the person who asked
 * - files: ws_change_chain_files_offer()
 * - can_apply, can_try, can_leave: which presses ws_change_chain_act() takes
 *   from this reader now
 * - decision_id: the line that says what became of it, decided: when
 *
 * @param array $viewer
 * @param int   $chain_id
 * @param array|null $entries the ws_changes_map() entries of its answer for
 *                            this viewer, when they were read already
 * @return array|null null for no such chain, or one this reader may not see
 */
function ws_change_chain_card($viewer, $chain_id, $entries = null)
{
    $first = pg_schema_has('ws_ai_changes', 'chain_id') ? db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $chain_id . "' AND chain_id = id") : null;

    if (!$viewer || !is_array($first)) {
        return null;
    }

    $task_id = ((int) $first['channel_id'] === 0) ? (int) ($first['task_id'] ?? 0) : 0;

    if (($task_id > 0) ? !ws_can_see_task($viewer, ws_task($task_id)) : !ws_can_read_channel($viewer, ws_channel($first['channel_id']))) {
        return null;
    }

    $rows = ws_change_chain_read((int) $chain_id, (int) $first['requested_by']);
    $by = ((int) $first['message_id'] > 0) ? 'message_id' : 'request_id';
    $entries = array_column((array) ($entries ?? (ws_changes_map($viewer, array((int) $first[$by]), $by)[(int) $first[$by]] ?? array())), null, 'id');
    $types = ws_change_types();
    $state = ws_change_chain_state($rows);
    $asker = ((int) $first['requested_by'] === (int) $viewer['id']);
    $said = array('pending' => 'waiting', 'applying' => 'running', 'applied' => 'done', 'dismissed' => 'left', 'undone' => 'undone');
    $steps = array();
    $money = array();
    $may = false;

    // The steps whose record is gone, with those that wait on them: left out
    // of the press, which starts at the first of the others.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_gone.php');
    $gone = array_filter(array_column($entries, 'record_gone', 'id'));
    $stuck = ws_change_gone_steps($rows, $gone);
    $stands = ($state['state'] === 'stopped') ? $state['step'] : null;

    foreach (($state['state'] === 'waiting') ? $rows : array() as $row) {
        if (($stands === null) && ($row['status'] === 'pending') && !isset($stuck[(int) $row['chain_position']])) {
            $stands = $row;
        }
    }

    // The records the steps made or found, and the one they are about.
    $about = (string) (ws_change_chain_meta($first)['about'] ?? '');
    $tokens = array();
    $made = array();

    foreach ($rows as $row) {
        $record = ws_change_chain_made($row);

        if ($record) {
            $tag = isset($types[$record['type']]) ? (string) $types[$record['type']]['tag'] : $record['type'];
            $made[(int) $row['chain_position']] = ($tag !== '') ? '<#' . $tag . ':' . $record['id'] . '>' : '';
        }
    }

    if (ws_change_chain_ref($about) > 0) {
        $about = $made[ws_change_chain_ref($about)] ?? '';
    } else {
        $about = (($about !== '') && !ws_change_chain_about_moved($rows, $about, $types)) ? '<#' . $about . '>' : '';
    }

    foreach (array_merge(array($about), $made) as $token) {
        $tokens = array_merge($tokens, ws_tokens($token));
    }

    $refs = ws_refs_resolve($viewer, $tokens);
    $head = ws_tokens($about) ? array('html' => ws_render_inline($about, $refs), 'text' => ws_plain_text($viewer, $about, $refs)) : array('html' => '', 'text' => '');
    $key = trim($about, '<#>');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_files.php');
    $papers = ws_change_chain_papers($rows, $refs, $types);
    $head['meta'] = !empty($refs[$key]['known']) ? (string) $refs[$key]['meta'] : '';

    foreach ($rows as $row) {
        $entry = $entries[(int) $row['id']] ?? null;

        if ($entry === null) {
            continue;
        }

        $position = (int) $row['chain_position'];
        $meta = ws_change_chain_meta($row);
        $token = $made[$position] ?? '';
        $choices = array();

        // What the person sets at the press, with its facts: how many are
        // told, how much goes to whom.
        if ($asker && in_array($row['status'], array('pending', 'failed', 'stale'), true) && !$entry['hidden']) {
            $declared = ws_change_choices_load($types[$entry['type']] ?? array());

            foreach ($declared ? ws_change_choices_of_change($declared, $row) : array() as $name => $choice) {
                $choices[] = array('key' => (string) $name, 'form' => (string) $choice['form'], 'label' => (string) $choice['label'], 'off' => (string) $choice['off'], 'on' => (string) $choice['on'], 'value' => (string) ($choice['value'] ?? ''));
            }
        }

        if ($asker && in_array($row['status'], array('pending', 'failed', 'stale'), true) && !$entry['hidden']) {
            foreach (ws_change_chain_money_lines($row, $rows) as $line) {
                $money[] = array('position' => $position) + $line;
            }
        }

        if (($stands['id'] ?? 0) === $row['id']) {
            // One made on a record that is not there yet is checked again as
            // it runs, whichever it is.
            $may = !empty($entry['chain']['may']) || in_array($state['state'], array('stopped'), true);
        }

        $after = array_map('intval', (array) ($meta['after'] ?? array()));

        $steps[] = array(
            'position'     => $position,
            // It cannot run any more (change_gone.php).
            'gone'         => isset($stuck[$position]),
            'change_id'    => (int) $row['id'],
            'type'         => $entry['type'],
            'type_label'   => $entry['type_label'],
            'action'       => $entry['action'],
            'action_label' => $entry['action_label'],
            'title'        => ws_change_chain_step_title($row, $entry),
            'record_html'  => ($entry['record_html'] === '') && !empty($meta['on']) && !$entry['hidden']
                ? h(ws_change_new_of_step($entry['type_label'], (int) $meta['on'])) : $entry['record_html'],
            'record_label' => $entry['record_label'],
            'fields'       => $entry['fields'],
            // Said of the record as it was: a figure in it may not hold now.
            'reason'       => empty($meta['moved']) ? $entry['reason'] : '',
            'warning'      => isset($gone[(int) $row['id']]) ? lang('The record is gone.') : $entry['warning'],
            'hidden'       => !empty($entry['hidden']),
            // To who may not see the record, only that it is for good.
            'marks'        => array_values(array_filter(ws_change_chain_marks($row, $types), function ($mark) use ($entry) {
                return empty($entry['hidden']) || ($mark['key'] === 'lasting');
            })),
            'after'        => $after,
            'after_text'   => $after ? lang(array('string' => 'after step {var:1}', 'vars' => implode(', ', $after))) : '',
            'state'        => $said[(string) $row['status']] ?? 'failed',
            'error'        => $entry['error'],
            'already'      => !empty($meta['already']),
            'made_html'    => ($token !== '') && !$entry['hidden'] ? ws_render_inline($token, $refs) : '',
            'choices'      => isset($stuck[$position]) ? array() : $choices,
            'chosen'       => $entry['chosen'] ?? array(),
            // What applying it said, or undoing it, as this reader reads it.
            'beside'       => $entry['beside'] ?? array(),
            'can_undo'     => !empty($entry['can_undo']),
            'found'        => $entry['found'] ?? null,
            'file'         => $entry['hidden'] ? null : ws_change_chain_paper_shown($papers[$position] ?? null),
        );
    }

    $open = $asker && in_array($state['state'], array('waiting', 'stopped'), true);
    $can_post = $open && (($task_id > 0) || ws_can_post_channel($viewer, ws_channel($first['channel_id'])));
    $last = $entries[(int) $first['id']] ?? array();

    return array(
        'id'          => (int) $chain_id,
        'state'       => $state['state'],
        'total'       => $state['total'],
        'applied'     => $state['applied'],
        'next'        => (int) ($state['step']['chain_position'] ?? 0),
        'asker'       => (string) ($last['asker'] ?? ''),
        'proposer'    => (string) ($last['proposer'] ?? ''),
        'head'        => $head,
        'steps'       => $steps,
        'money'       => $money,
        'files'       => ($can_post && ($task_id === 0)) ? ws_change_chain_files_offer($viewer, $rows, ws_channel($first['channel_id'])) : null,
        'can_apply'   => $can_post && $may && ($state['state'] === 'waiting'),
        'can_try'     => $can_post && ($state['state'] === 'stopped') && !isset($stuck[(int) $state['step']['chain_position']]),
        'can_leave'   => $open,
        'decision_id' => (int) $first['decision_message_id'],
        'decided'     => ($state['state'] === 'done') ? ws_time_label(max(array_map('intval', array_column($rows, 'decided_at')))) : '',
    );
}

/**
 * What became of a chain, as its line under the answer: how many of the
 * steps were applied, then a line each with its record. A record is named
 * by its tag, which shows a reader without the right to it the word of its
 * kind; why a step failed is said only where every reader may know it.
 *
 * @param array   $viewer  the person who applied it
 * @param array[] $steps   ws_ai_changes
 * @param array   $channel
 * @return string
 */
function ws_change_chain_result_text($viewer, $steps, $channel)
{
    $types = ws_change_types();
    $state = ws_change_chain_state($steps);
    $lines = array(($state['applied'] === $state['total'])
        ? lang(array('string' => '{var:1} steps were applied on Claude\'s proposal.', 'vars' => $state['total']))
        : lang(array('string' => '{var:1} of {var:2} steps were applied on Claude\'s proposal.', 'vars' => array($state['applied'], $state['total']))));

    foreach ($steps as $step) {
        $type = (string) $step['record_type'];
        $label = (string) ($types[$type]['label'] ?? $type);
        $record = ws_change_chain_made($step) ?: (((int) $step['record_id'] > 0) ? array('type' => $type, 'id' => (int) $step['record_id']) : null);
        $tag = $record ? (isset($types[$record['type']]) ? (string) $types[$record['type']]['tag'] : $record['type']) : '';
        $gone = in_array((string) $step['action'] . ' ' . (string) $step['status'], array('delete applied', 'create undone'), true);
        $name = (($tag !== '') && !$gone) ? '<#' . $tag . ':' . $record['id'] . '>' : $label;

        if ($step['status'] === 'undone') {
            $end = lang('undone');
        } elseif ($step['status'] === 'applied') {
            $end = !empty(ws_change_chain_meta($step)['already']) ? lang('it was already there') : ws_change_chain_does($step);
        } elseif (trim((string) $step['error']) === '') {
            $end = lang('not applied');
        } else {
            $values = array_column((array) json_decode((string) $step['fields'], true), 'to', 'name');
            $told = ws_change_decision_named($viewer, $type, ((int) $step['record_id'] > 0) ? ws_change_record($type, (int) $step['record_id']) : $values, $channel,
                array('action' => (string) $step['action'], 'id' => (int) $step['record_id'], 'values' => $values));
            $end = $told ? lang(array('string' => 'not applied: {var:1}', 'vars' => trim((string) $step['error']))) : lang('not applied');
        }

        $lines[] = (int) $step['chain_position'] . '. ' . $name . ' – ' . $end;

        if (($type === 'order') && ($step['status'] === 'applied')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money_left.php');
            $left = ws_order_money_of_change($step);

            if ($left && $left['lines'] && ws_change_decision_named($viewer, $type, ws_change_record($type, (int) $step['record_id']), $channel,
                array('action' => (string) $step['action'], 'id' => (int) $step['record_id'], 'values' => array('status' => 'cancelled')))) {
                $lines[] = implode(' ', $left['lines']);
            }
        }
    }

    return implode("\n", $lines);
}

/**
 * What an applied step did, in two or three words and with no value.
 *
 * @param array $step ws_ai_changes
 * @return string
 */
function ws_change_chain_does($step)
{
    $words = array(
        'create'  => lang('added'),
        'delete'  => ws_change_binned((string) $step['record_type']) ? lang('moved to the Recycle Bin') : lang('deleted'),
        'ship'    => lang('marked as shipped'),
        'reply'   => lang('answered by e-mail'),
        'email'   => lang('the link was sent again'),
        'contact' => lang('tied to a contact'),
        'invoice' => lang('made into an invoice draft'),
        'label'   => lang('the return label was created'),
        'return_inv' => lang('issued'),
    );

    if (ws_order_document_is($step['record_type'], $step['action'])) {
        $words = ws_order_document_done_words();
    } elseif ((string) $step['record_type'] === 'erp_quote') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_quote_moves.php');
        $words += array_combine(array_keys(ws_quote_words()), array_column(ws_quote_words(), 1));
    } elseif ((string) $step['record_type'] === 'erp_invoice') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
        $words = array_column(array_map('array_values', ws_erp_invoice_words()), 1);
        $words = array_combine(array_keys(ws_erp_invoice_words()), $words);
    } elseif ((string) $step['action'] === 'remind') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');
        $words['remind'] = ws_erp_reminder_words()['remind'][1];
    }

    // Several moves of one return would all read "changed".
    if (((string) $step['record_type'] === 'return') && ((string) $step['action'] === 'update')) {
        return ws_change_chain_moved_to($step);
    }

    return $words[ws_order_document_word($step['action'], json_decode((string) ($step['fields'] ?? ''), true))] ?? lang('changed');
}
