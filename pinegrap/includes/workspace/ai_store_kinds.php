<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the store's writes an assistant proposes beside the kinds of
 * changes.php: a return request moved (approved, rejected, sent back,
 * received, closed, refunded) and a gift card issued or deleted. Each is a
 * kind of ws_change_types(), so Pinegrap AI proposes it with propose_change
 * and an application (Claude) with workspace.changes.propose; the person
 * who asked applies it with their own rights. Both move money or reach the
 * customer, so a leave for a job never applies them: each is asked
 * (ws_talk_leave_kinds()). Pinegrap AI proposes one only while its
 * application holds the kind's write permission (ws_ai_store_scope_refusal()).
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
 * The target statuses a return change takes: a staff move of the return's
 * screen, or refunded (its refund form). Pure.
 *
 * @return string[]
 */
function ws_ai_store_return_statuses()
{
    return array('approved', 'rejected', 'shipped', 'received', 'closed', 'refunded');
}

/**
 * The permissions of the application each kind is read and written under:
 * the scopes the Site API's own routes ask (GET and POST /returns/{id},
 * POST and DELETE /gift-cards/{id}). Pure.
 *
 * @return array kind => read, write
 */
function ws_ai_store_scopes()
{
    return array(
        'return'    => array('read' => 'orders:read', 'write' => 'orders:write'),
        // A gift card's code is money anyone may spend, so assistants' keys
        // are made without gift_cards:read (api_assistant_scopes_left_out());
        // the write is asked alone.
        'gift_card' => array('read' => 'gift_cards:write', 'write' => 'gift_cards:write'),
    );
}

/**
 * The kinds this file adds to ws_change_types(), only where the shop runs
 * and its tables were made. Every field is tier 3 (tier3): a return's move
 * mails the customer and a gift card is money, so neither is applied at
 * once under a leave nor undone from its card; ask_always keeps a channel
 * agent of any tier from having one applied at once
 * (ws_agent_applies_at_once()).
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_store_kinds()
{
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        return array();
    }

    $scopes = ws_ai_store_scopes();
    $kinds = array();

    if (function_exists('pg_returns_ready') && pg_returns_ready()) {
        $kinds['return'] = array(
            'label'      => lang('Return request'),
            'right'      => 'ecommerce',
            'tag'        => '',
            'scope'      => $scopes['return']['read'],
            'table'      => 'order_returns',
            'actions'    => array('update'),
            'names'      => array(),
            'fields'     => array(
                'status'          => array('enum', ws_ai_store_return_statuses(), lang('Status'), 'status'),
                'note'            => array('long', 2000, lang('Note to the customer'), 'decision_note'),
                'carrier'         => array('text', 32, lang('Carrier'), 'carrier'),
                'tracking_number' => array('text', 100, lang('Tracking number'), 'tracking_number'),
                'amount'          => array('money', 0, lang('Refund amount'), ''),
                'method'          => array('enum', array('driver', 'manual'), lang('Refund method'), ''),
                'reference'       => array('text', 255, lang('Reference'), ''),
            ),
            'tier3'      => array('status', 'note', 'carrier', 'tracking_number', 'amount', 'method', 'reference'),
            'ask_always' => true,
            'guide'      => 'One move a change, as the return\'s screen makes it: status approved (note, carrier), rejected (note, the customer is told why), shipped (tracking_number, carrier), received, closed, or refunded (only a received return: amount in minor units, method driver (the payment service) or manual (recorded, with reference)). The customer is mailed on approved, rejected and refunded',
        );
    }

    if (function_exists('pg_schema_has') && pg_schema_has('gift_cards', 'expiration_date')) {
        $kinds['gift_card'] = array(
            'label'      => lang('Gift card'),
            'right'      => 'ecommerce',
            'tag'        => '',
            'scope'      => $scopes['gift_card']['read'],
            'table'      => 'gift_cards',
            'actions'    => array('create', 'delete'),
            'required'   => array('amount'),
            // Never named by its code: the code is money anyone may spend.
            'names'      => array(),
            'fields'     => array(
                'amount'          => array('money', 4294967295, lang('Amount'), 'amount'),
                'expiration_date' => array('date', 0, lang('Expiration Date'), 'expiration_date'),
                'notes'           => array('long', 2000, lang('Notes'), 'notes'),
            ),
            'tier3'      => array('amount', 'expiration_date', 'notes'),
            'ask_always' => true,
            'guide'      => 'A new one is issued with a code of its own, which nobody is told here: the person who asked finds it under Gift Cards. delete removes one not yet spent from and not a store credit',
        );
    }

    return $kinds;
}

/**
 * Why Pinegrap AI may not propose a change of this kind: its application
 * lacks the permission the kind is read or written with. The words name the
 * permission and where it is granted, with the hint Claude gets for an
 * insufficient_scope answer, so the model asks the person for it rather
 * than trying another way. Pure.
 *
 * @param string   $type   a kind of ws_change_types()
 * @param string[] $scopes the application's permissions
 * @return string the refusal, '' when it may
 */
function ws_ai_store_scope_refusal($type, $scopes)
{
    // The content's kinds are asked the same way (ai_content_kinds.php).
    $kinds = ws_ai_store_scopes() + (function_exists('ws_ai_content_scopes') ? ws_ai_content_scopes() : array());

    if (!isset($kinds[(string) $type])) {
        return '';
    }

    $lacking = array_values(array_diff(array_unique(array_values($kinds[(string) $type])), (array) $scopes));

    if (empty($lacking)) {
        return '';
    }

    $hint = function_exists('pg_agent_guide_hint') ? pg_agent_guide_hint('insufficient_scope') : null;

    return 'Pinegrap AI\'s application lacks the permission ' . implode(' and ', $lacking) . ' for a ' . $type . ' change. '
        . 'Tell the person who asked that an administrator grants it on the Pinegrap AI row of Site Settings > Assistants and agents, and propose nothing of this kind.'
        . (is_array($hint) ? ' ' . $hint['hint'] : '');
}

/**
 * Whether a return may take this move: the staff moves its status offers,
 * a refund only once the goods were received, a rejection with its note,
 * the refund's fields only with a refund and a refund with its amount and
 * method. The writers check again under the order's return lock. Pure but
 * for the status labels.
 *
 * @param string $status the return's status now
 * @param array  $values field => value, as ws_change_value() gave them
 * @param string[] $moves the statuses staff may move it to (pg_return_staff_actions())
 * @return string why not, or ''
 */
function ws_ai_store_return_refusal($status, $values, $moves)
{
    $to = (string) ($values['status'] ?? '');

    if ($to === '') {
        return lang('Choose the status the return moves to.');
    }

    $allowed = ($to === 'refunded') ? ((string) $status === 'received') : in_array($to, (array) $moves, true);

    if (!$allowed) {
        return lang(array('string' => 'A return that is "{var:1}" cannot become "{var:2}".', 'vars' => array(pg_return_status_label((string) $status), pg_return_status_label($to))));
    }

    $fields = array(
        'approved' => array('note', 'carrier'),
        'rejected' => array('note'),
        'shipped'  => array('tracking_number', 'carrier'),
        'received' => array(),
        'closed'   => array(),
        'refunded' => array('amount', 'method', 'reference'),
    );

    foreach (array_keys($values) as $name) {
        if (($name !== 'status') && !in_array($name, $fields[$to], true)) {
            return lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array($name, $to)));
        }
    }

    if (($to === 'rejected') && (trim((string) ($values['note'] ?? '')) === '')) {
        return lang('Tell the customer why the return is rejected.');
    }

    if ($to === 'refunded') {
        if (!in_array((string) ($values['method'] ?? ''), array('driver', 'manual'), true)) {
            return lang('Choose how the money goes back: driver or manual.');
        }

        if (!isset($values['amount']) || ((int) $values['amount'] < 0) || (((string) $values['method'] === 'driver') && ((int) $values['amount'] === 0))) {
            return lang('The refund amount must be greater than 0.');
        }
    }

    return '';
}

/**
 * Whether a gift card may be issued or deleted: a new one holds an amount
 * above 0; one deleted is no store credit (a customer's, only voided on
 * their screen) and nothing was spent from it (its orders keep the spend).
 * Pure.
 *
 * @param string     $action
 * @param array|null $record a gift_cards row
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_store_gift_card_refusal($action, $record, $values)
{
    if ($action === 'create') {
        return ((int) ($values['amount'] ?? 0) > 0) ? '' : lang('The amount must be greater than 0.');
    }

    if ($action !== 'delete') {
        return '';
    }

    if (!is_array($record)) {
        return lang('That gift card could not be found.');
    }

    if ((int) ($record['user_id'] ?? 0) > 0) {
        return lang('A store credit card is not deleted. Void it on the customer\'s screen.');
    }

    if ((int) ($record['balance'] ?? 0) !== (int) ($record['amount'] ?? 0)) {
        return lang('A gift card that was spent from is not deleted.');
    }

    return '';
}

/**
 * ws_change_check() for this file's kinds: asked when the change is
 * proposed and again when it is applied.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_store_check($viewer, $type, $action, $record, $values)
{
    if ($type === 'return') {
        if (!is_array($record)) {
            return lang('The return could not be found.');
        }

        $status = (string) ($record['status'] ?? '');

        return ws_ai_store_return_refusal($status, (array) $values, pg_return_staff_actions($status));
    }

    if ($type === 'gift_card') {
        return ws_ai_store_gift_card_refusal((string) $action, $record, (array) $values);
    }

    return '';
}

/**
 * A return moved by the person who applies the change, as its screen moves
 * it: pg_return_staff_move() (the audit line, the log and the customer's
 * mail) or pg_return_refund() (the payment service or a recorded refund,
 * its mail). The status the change was read at is sent as status_was, so a
 * return moved in between is not moved again.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_return($viewer, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $to = (string) ($values['status'] ?? '');
    // '' logs the signed-in person, as the return's screen does.
    $options = array('log_user' => '');

    if (($id <= 0) || ($action !== 'update')) {
        return array('ok' => false, 'error' => lang('The return could not be found.'), 'id' => $id);
    }

    if ($to === 'refunded') {
        $options += array(
            'amount'    => (int) round((float) ($values['amount'] ?? 0)),
            'method'    => (string) ($values['method'] ?? ''),
            'reference' => ((string) ($values['method'] ?? '') === 'manual') ? (string) ($values['reference'] ?? '') : '',
        );
        $done = pg_return_refund($id, $options, (int) $viewer['id']);

        // An answer the payment service left unclear keeps the return
        // refunded, as on its screen; staff check the service's own screen.
        if (empty($done['ok']) && ((string) ($done['code'] ?? '') !== 'unclear')) {
            return array('ok' => false, 'error' => (string) $done['error'], 'id' => $id);
        }

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $options['status_was'] = (string) ($record['status'] ?? '');

    foreach (array('note', 'carrier', 'tracking_number') as $name) {
        if (isset($values[$name])) {
            $options[$name] = (string) $values[$name];
        }
    }

    // An approval sent without a carrier takes the one its screen suggests.
    if (($to === 'approved') && !isset($options['carrier'])) {
        $suggested = pg_return_suggested_approval($record);
        $options['carrier'] = (string) ($suggested['carrier'] ?? '');
        $options['carrier_code'] = (string) ($suggested['carrier_code'] ?? '');
    }

    $done = pg_return_staff_move($id, $to, $options, (int) $viewer['id']);

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => $id)
        : array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A gift card issued with a new code, or deleted, as the gift cards screen
 * and the Site API do: a deleted card's e-mail not sent yet is cancelled.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_gift_card($viewer, $action, $record, $values)
{
    $user_id = (int) $viewer['id'];

    if ($action === 'delete') {
        $id = is_array($record) ? (int) $record['id'] : 0;

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('That gift card could not be found.'), 'id' => 0);
        }

        if (pg_schema_has('gift_cards', 'email_campaign_id')) {
            db(pg_gift_card_campaign_cancel_sql($id));
        }

        db("DELETE FROM gift_cards WHERE id = '" . $id . "' AND user_id = 0 AND balance = amount LIMIT 1");

        if (mysqli_affected_rows(db::$con) !== 1) {
            return array('ok' => false, 'error' => lang('A gift card that was spent from is not deleted.'), 'id' => $id);
        }

        ws_change_log(lang(array('string' => 'Gift card ({var:1}) was deleted in the Workspace.', 'vars' => pg_gift_card_log_code((string) $record['code']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    if ($action !== 'create') {
        return array('ok' => false, 'error' => lang('Invalid request.'), 'id' => 0);
    }

    $amount = (int) ($values['amount'] ?? 0);
    $expires = ws_change_date_column((string) ($values['expiration_date'] ?? ''));
    $code = generate_gift_card_code();

    db("INSERT INTO gift_cards (code, amount, balance, notes, message, expiration_date,
            created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES ('" . e($code) . "', '" . $amount . "', '" . $amount . "', '" . e((string) ($values['notes'] ?? '')) . "', '',
            '" . e($expires) . "', '" . $user_id . "', UNIX_TIMESTAMP(), '" . $user_id . "', UNIX_TIMESTAMP())");
    $id = (int) mysqli_insert_id(db::$con);

    if ($id <= 0) {
        return array('ok' => false, 'error' => lang('The gift card could not be saved.'), 'id' => 0);
    }

    ws_change_log(lang(array('string' => 'Gift card ({var:1}) was created in the Workspace.', 'vars' => pg_gift_card_log_code($code))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

// The content's writes proposed the same way: a menu item, a short link, a
// folder (kinds of ws_change_types()).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_kinds.php');
