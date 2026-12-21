<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the store's writes an assistant proposes beside the kinds of
 * changes.php: a return request moved (approved, rejected, sent back,
 * received, closed, refunded), a gift card issued or deleted, a
 * commission's status set, and a cart quote made or cancelled. Each is a
 * kind of ws_change_types(), so Pinegrap AI proposes it with propose_change
 * and an application (Claude) with workspace.changes.propose; the person
 * who asked applies it with their own rights. Each moves money, reaches
 * the customer or the webhooks, or has no undo, so a leave for a job never
 * applies one: each is asked (ws_talk_leave_kinds()). Pinegrap AI proposes
 * one only while its application holds the kind's write permission
 * (ws_ai_store_scope_refusal()), and finds the ids it names with
 * search_records (ws_ai_store_read_kinds()).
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
        'gift_card'  => array('read' => 'gift_cards:write', 'write' => 'gift_cards:write'),
        // PATCH /commissions/{id}; POST /cart-quotes and its cancel.
        'commission' => array('read' => 'commissions:read', 'write' => 'commissions:write'),
        'cart_quote' => array('read' => 'orders:read', 'write' => 'orders:write'),
    );
}

/**
 * The statuses a commission is set to, as its screen offers them. Pure.
 *
 * @return string[]
 */
function ws_ai_store_commission_statuses()
{
    return array('pending', 'payable', 'ineligible', 'paid');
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
            'guide'      => 'A new one is issued with a code of its own, which nobody is told here: the person who asked finds it under Gift Cards. delete removes one not yet spent from and not a store credit. Find the id of one to delete with search_records (type gift_card)',
        );
    }

    if (function_exists('pg_schema_has') && pg_schema_has('commissions', 'affiliate_code')) {
        $kinds['commission'] = array(
            'label'      => lang('Commission'),
            'right'      => 'ecommerce',
            'tag'        => '',
            'scope'      => $scopes['commission']['read'],
            'table'      => 'commissions',
            'actions'    => array('update'),
            'names'      => array('reference_code'),
            'fields'     => array(
                'status' => array('enum', ws_ai_store_commission_statuses(), lang('Status'), 'status'),
            ),
            // paid records that the affiliate was paid, and the move is
            // announced to the webhooks (commission.status_changed).
            'tier3'      => array('status'),
            'ask_always' => true,
            'guide'      => 'The move the commissions screen makes: status pending, payable, ineligible or paid; paying the affiliate happens outside the site, so paid only once it has. A referral\'s reward follows its order and is never set. Find the id with search_records (type commission)',
        );
    }

    if (function_exists('pg_cart_quotes_ready') && pg_cart_quotes_ready()) {
        $kinds['cart_quote'] = array(
            'label'    => lang('Cart quote'),
            'right'    => 'ecommerce',
            'tag'      => '',
            'scope'    => $scopes['cart_quote']['read'],
            'table'    => 'cart_quotes',
            'actions'  => array('create', 'update'),
            'required' => array('lines'),
            'names'    => array(),
            'fields'   => array(
                // A cancel is the only update, as the cart quote list makes it.
                'status' => array('enum', array('cancelled'), lang('Status'), 'status'),
            ),
            'create'   => array(
                'lines'       => array('lines', array(PG_CART_QUOTE_MAX_LINES, 40), lang('Products'), ''),
                'contact_id'  => array('int', array(0, 2147483647), lang('Contact'), ''),
                'valid_until' => array('date', 0, lang('Valid until'), ''),
            ),
            // A cancelled quote's link opens nothing again; a new one has no
            // undo (no delete), so neither is applied at once.
            'tier3'      => array('status'),
            'ask_always' => true,
            'guide'    => 'A link that fills a cart. A new one names lines (each "product_id x quantity", e.g. "12 x 3"), optional contact_id (whom it is for) and valid_until (its last day). Its link is shown once to nobody here: the person who asked gives it out with New link on the Cart Quotes screen. update only cancels an open one (status cancelled). Find the id with search_records (type cart_quote)',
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

    if ($type === 'commission') {
        return ws_ai_store_commission_refusal($record, (array) $values);
    }

    if ($type !== 'cart_quote') {
        return '';
    }

    $refusal = ws_ai_store_cart_quote_refusal((string) $action, $record, (array) $values, time());

    if (($refusal !== '') || ($action !== 'create')) {
        return $refusal;
    }

    // The contact within the person's reach and each product on sale, as
    // the Add Cart Quote screen and POST /cart-quotes check them.
    $checked = pg_cart_quote_create_check((int) ($values['contact_id'] ?? 0), ws_ai_store_cart_quote_lines($values['lines'] ?? array()),
        ws_ai_store_cart_quote_until((string) ($values['valid_until'] ?? '')), null, $viewer);

    return $checked['ok'] ? '' : (string) $checked['error'];
}

/**
 * Whether a commission may be set to the status: one there, not a
 * referral's reward (its order sets it), to a status its screen offers.
 * Pure but for the referral's code reading.
 *
 * @param array|null $record a commissions row
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_store_commission_refusal($record, $values)
{
    if (!is_array($record)) {
        return lang('That record could not be found.');
    }

    if (!in_array((string) ($values['status'] ?? ''), ws_ai_store_commission_statuses(), true)) {
        return lang('Please select a status.');
    }

    if (function_exists('pg_referral_commission_kind') && (pg_referral_commission_kind((string) ($record['affiliate_code'] ?? '')) === 'referral')) {
        return lang('This is a referral\'s reward: its order sets the status, so it cannot be changed here.');
    }

    return '';
}

/**
 * A cart quote's lines as the model gives them ("12 x 3", "12:3", "12" for
 * one) in the shape pg_cart_quote_lines_clean() reads; a line that is no
 * product and quantity is kept as one it refuses. Pure.
 *
 * @param mixed $lines list of strings, as ws_change_value() made them
 * @return array list of product_id, quantity
 */
function ws_ai_store_cart_quote_lines($lines)
{
    $out = array();

    foreach ((array) $lines as $line) {
        if (preg_match('/^\s*#?(\d+)\s*(?:[x×*:]\s*(\d+))?\s*$/iu', (string) $line, $match)) {
            $out[] = array('product_id' => $match[1], 'quantity' => isset($match[2]) ? $match[2] : '1');
        } else {
            $out[] = array('product_id' => '', 'quantity' => '');
        }
    }

    return $out;
}

/**
 * A cart quote's last day as the quote keeps it (its end, unix seconds), 0
 * for no end.
 *
 * @param string $day YYYY-MM-DD or ''
 * @return int
 */
function ws_ai_store_cart_quote_until($day)
{
    return ($day === '') ? 0 : (int) pg_cart_quote_until($day);
}

/**
 * Whether a cart quote may be made or cancelled: a new one has products
 * and a last day not past, and takes no status; a cancel is the only
 * update and only of a quote still open. The contact and the products are
 * checked by pg_cart_quote_create_check(). Pure.
 *
 * @param string     $action create | update
 * @param array|null $record a cart_quotes row
 * @param array      $values
 * @param int        $now
 * @return string why not, or ''
 */
function ws_ai_store_cart_quote_refusal($action, $record, $values, $now)
{
    if ($action === 'create') {
        if (isset($values['status'])) {
            return lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array('status', 'create')));
        }

        $clean = pg_cart_quote_lines_clean(ws_ai_store_cart_quote_lines($values['lines'] ?? array()));

        if ($clean['problem'] === 'empty') {
            return lang('Add at least one product.');
        }

        if ($clean['problem'] === 'many') {
            return lang(array('string' => 'A cart quote holds at most {var:1} products.', 'vars' => PG_CART_QUOTE_MAX_LINES));
        }

        if ($clean['problem'] !== '') {
            return lang(array('string' => 'Each product needs a whole quantity from 1 to {var:1}.', 'vars' => PG_CART_QUOTE_MAX_QUANTITY));
        }

        $day = (string) ($values['valid_until'] ?? '');

        return (($day !== '') && ($day < date('Y-m-d', (int) $now))) ? lang('The last day of the link cannot be in the past.') : '';
    }

    if ($action !== 'update') {
        return lang('Invalid request.');
    }

    foreach (array_keys($values) as $name) {
        if ($name !== 'status') {
            return lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array($name, 'update')));
        }
    }

    if ((string) ($values['status'] ?? '') !== 'cancelled') {
        return lang('Please select a status.');
    }

    $refusal = pg_cart_quote_open_refusal(is_array($record) ? $record : null, (int) $now, 'cancel');

    return ($refusal === null) ? '' : (string) $refusal['error'];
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

/**
 * A commission's status set by the person who applies the change, through
 * the save its screen and PATCH /commissions/{id} share
 * (pg_commission_status_save()): the mark an order's cancellation left is
 * cleared and the move announced as commission.status_changed.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_commission($viewer, $action, $record, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');

    $id = is_array($record) ? (int) $record['id'] : 0;
    $status = (string) ($values['status'] ?? '');
    $error = '';

    if (($id <= 0) || ($action !== 'update')) {
        return array('ok' => false, 'error' => lang('That record could not be found.'), 'id' => $id);
    }

    if (pg_commission_status_save($id, $status, (int) $viewer['id'], $error) === false) {
        $words = array(
            'changed'  => lang('This record changed meanwhile; reload it and try again.'),
            'referral' => lang('This is a referral\'s reward: its order sets the status, so it cannot be changed here.'),
            'status'   => lang('Please select a status.'),
        );

        return array('ok' => false, 'error' => $words[$error] ?? lang('That record could not be found.'), 'id' => $id);
    }

    ws_change_log(lang(array('string' => 'Commission ({var:1}) was set to {var:2} in the Workspace.', 'vars' => array((string) $record['reference_code'], $status))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A cart quote made or cancelled by the person who applies the change, as
 * the Add Cart Quote screen and the cart quote list do (pg_cart_quote_create(),
 * pg_cart_quote_cancel()), each announced to the webhooks. A new quote's
 * link is kept only as its hash, so the person gives it out with New link.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_cart_quote($viewer, $action, $record, $values)
{
    if ($action === 'create') {
        $done = pg_cart_quote_create((int) ($values['contact_id'] ?? 0), ws_ai_store_cart_quote_lines($values['lines'] ?? array()),
            ws_ai_store_cart_quote_until((string) ($values['valid_until'] ?? '')), (int) $viewer['id'], $viewer);

        if (empty($done['ok'])) {
            return array('ok' => false, 'error' => (string) $done['error'], 'id' => 0);
        }

        ws_change_log(lang(array('string' => 'Cart quote {var:1} was created in the Workspace.', 'vars' => '#' . (int) $done['id'])));

        return array('ok' => true, 'error' => '', 'id' => (int) $done['id']);
    }

    $id = is_array($record) ? (int) $record['id'] : 0;

    // Ordered, cancelled or past its last day since the change was read.
    if (($action !== 'update') || ($id <= 0) || !pg_cart_quote_cancel($id)) {
        return array('ok' => false, 'error' => lang('Only an open cart quote can be cancelled.'), 'id' => $id);
    }

    ws_change_log(lang(array('string' => 'Cart quote {var:1} was cancelled in the Workspace.', 'vars' => '#' . $id)));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/* ---------------------------------------------------------------------------
   Reading: search_records and read_record (record_ai_site.php)
   --------------------------------------------------------------------------- */

// The most rows one search gives.
define('WS_AI_STORE_READ_MAX', 20);

/**
 * The kinds search_records reads of this file, so the ids it gives are
 * taken by propose_change. A gift card is read under the scope it is
 * written with: assistants' keys hold no gift_cards:read, and its code is
 * never given. Pure.
 *
 * @return array kind => label, scope
 */
function ws_ai_store_read_kinds()
{
    $scopes = ws_ai_store_scopes();

    return array(
        'gift_card'  => array('label' => 'Gift cards', 'scope' => $scopes['gift_card']['read']),
        'commission' => array('label' => 'Commissions', 'scope' => $scopes['commission']['read']),
        'cart_quote' => array('label' => 'Cart quotes', 'scope' => $scopes['cart_quote']['read']),
    );
}

/**
 * Whether a kind of this file is read on this site: the kind is offered
 * (the shop runs, its tables are there).
 *
 * @param string $kind
 * @return bool
 */
function ws_ai_store_read_ready($kind)
{
    return isset(ws_ai_store_kinds()[(string) $kind]);
}

/**
 * Whether the person may read a kind of this file in the panel: the
 * store's right, which opens Gift Cards, Commissions and Cart Quotes.
 * Pure.
 *
 * @param array  $viewer
 * @param string $kind
 * @return bool
 */
function ws_ai_store_read_right($viewer, $kind)
{
    return isset(ws_ai_store_read_kinds()[(string) $kind]) && !empty($viewer['ecommerce']);
}

/**
 * A row as the model reads it: a gift card's code cut to its last four
 * characters, a cart quote without its link's hash. Pure.
 *
 * @param string $kind
 * @param array  $row
 * @return array
 */
function ws_ai_store_read_line($kind, $row)
{
    if ($kind === 'gift_card') {
        return array(
            'type'            => 'gift_card',
            'id'              => (int) $row['id'],
            'code'            => '…' . substr(preg_replace('/[^0-9A-Za-z]/', '', (string) ($row['code'] ?? '')), -4),
            'amount'          => (int) $row['amount'],
            'balance'         => (int) $row['balance'],
            'expiration_date' => ((string) ($row['expiration_date'] ?? '') === '0000-00-00') ? '' : (string) ($row['expiration_date'] ?? ''),
            'store_credit'    => ((int) ($row['user_id'] ?? 0) > 0),
            'order_id'        => (int) ($row['order_id'] ?? 0),
            'notes'           => mb_substr((string) ($row['notes'] ?? ''), 0, 200),
        );
    }

    if ($kind === 'commission') {
        return array(
            'type'           => 'commission',
            'id'             => (int) $row['id'],
            'reference_code' => (string) $row['reference_code'],
            'affiliate_code' => (string) $row['affiliate_code'],
            'amount'         => (int) $row['amount'],
            'status'         => (string) $row['status'],
            'order_id'       => (int) $row['order_id'],
            'order_number'   => (string) ($row['order_number'] ?? ''),
            'referral'       => function_exists('pg_referral_commission_kind') && (pg_referral_commission_kind((string) $row['affiliate_code']) === 'referral'),
        );
    }

    return array(
        'type'        => 'cart_quote',
        'id'          => (int) $row['id'],
        'contact_id'  => (int) $row['contact_id'],
        'state'       => pg_cart_quote_state($row, time()),
        'valid_until' => ((int) $row['valid_until'] > 0) ? date('Y-m-d', (int) $row['valid_until']) : '',
        'order_id'    => (int) $row['order_id'],
        'lines'       => $row['__lines'] ?? array(),
    );
}

/**
 * Rows of a kind by a number (the id; an order's for a commission), a
 * status word or a word of the notes or the affiliate code, newest first,
 * each marked read.
 *
 * @param array  $state by reference
 * @param string $kind
 * @param string $try
 * @param int    $id    one row by id
 * @return array[]
 */
function ws_ai_store_rows(&$state, $kind, $try, $id = 0)
{
    $try = trim((string) $try);
    $like = e(escape_like($try));
    $digits = ctype_digit($try);

    if ($kind === 'gift_card') {
        $where = ($id > 0) ? "id = '" . (int) $id . "'" : ($digits ? "(id = '" . (int) $try . "' OR order_id = '" . (int) $try . "')"
            : (($try !== '') ? "notes LIKE '%" . $like . "%'" : '1 = 1'));
        $rows = (array) db_items("SELECT * FROM gift_cards WHERE " . $where . " ORDER BY id DESC LIMIT " . (int) WS_AI_STORE_READ_MAX);
    } elseif ($kind === 'commission') {
        $status = in_array(strtolower($try), ws_ai_store_commission_statuses(), true) ? strtolower($try) : '';
        $where = ($id > 0) ? "c.id = '" . (int) $id . "'" : ($digits ? "(c.id = '" . (int) $try . "' OR c.order_id = '" . (int) $try . "' OR o.order_number = '" . e($try) . "')"
            : (($status !== '') ? "c.status = '" . e($status) . "'"
            : (($try !== '') ? "(c.affiliate_code LIKE '%" . $like . "%' OR c.reference_code LIKE '%" . $like . "%')" : '1 = 1')));
        $rows = (array) db_items("SELECT c.id, c.reference_code, c.affiliate_code, c.amount, c.status, c.order_id, o.order_number
            FROM commissions c LEFT JOIN orders o ON o.id = c.order_id WHERE " . $where . " ORDER BY c.id DESC LIMIT " . (int) WS_AI_STORE_READ_MAX);
    } else {
        $status = in_array(strtolower($try), array('open', 'ordered', 'cancelled'), true) ? strtolower($try) : '';
        $where = ($id > 0) ? "id = '" . (int) $id . "'" : ($digits ? "(id = '" . (int) $try . "' OR contact_id = '" . (int) $try . "' OR order_id = '" . (int) $try . "')"
            : (($status !== '') ? "status = '" . e($status) . "'" : '1 = 1'));
        $rows = (array) db_items("SELECT id, contact_id, status, valid_until, order_id FROM cart_quotes WHERE " . $where . " ORDER BY id DESC LIMIT " . (int) WS_AI_STORE_READ_MAX);

        foreach ($rows as $index => $row) {
            $rows[$index]['__lines'] = pg_cart_quote_lines((int) $row['id']);
        }
    }

    $out = array();

    foreach ($rows as $row) {
        $out[] = ws_ai_store_read_line($kind, $row);
        ws_ai_seen_record($state, $kind, (int) $row['id']);
    }

    return $out;
}

/**
 * search_records for a kind of this file: the first of the tries that
 * finds any; an empty query gives the newest.
 *
 * @param array    $state by reference
 * @param string   $kind
 * @param string[] $tries
 * @return array
 */
function ws_ai_store_search(&$state, $kind, $tries)
{
    $tries = empty($tries) ? array('') : array_values(array_map('strval', (array) $tries));
    $found = array();
    $matched = $tries[0];

    foreach ($tries as $try) {
        $found = ws_ai_store_rows($state, $kind, $try);

        if (!empty($found)) {
            $matched = $try;
            break;
        }
    }

    return array('results' => $found, 'count' => count($found), 'matched' => $matched,
        'note' => empty($found) ? 'Nothing matched. Try a number, a status, or an empty query for the newest.'
            : 'At most ' . WS_AI_STORE_READ_MAX . ', the newest first. Money is in minor units. Change one with propose_change (type ' . $kind . ').');
}

/**
 * read_record for a kind of this file.
 *
 * @param array  $state by reference
 * @param string $kind
 * @param int    $id
 * @return array
 */
function ws_ai_store_read(&$state, $kind, $id)
{
    $found = ((int) $id > 0) ? ws_ai_store_rows($state, $kind, '', (int) $id) : array();

    return empty($found) ? array('error' => 'There is no such record.') : $found[0];
}

// The content's writes proposed the same way: a menu item, a short link, a
// folder (kinds of ws_change_types()).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_kinds.php');
