<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the store's writes an assistant proposes beside the kinds of
 * changes.php: a return request moved (approved, rejected, sent back,
 * received, closed, refunded), a gift card issued or deleted, a
 * commission's status set, a cart quote made or cancelled, a subscription
 * moved (change_subscription.php), a product
 * attribute made, changed or deleted, the store's settings
 * (ai_store_setting_kinds.php), and the checks and write of a new offer (a
 * kind of changes.php). Each is a kind of ws_change_types(), so
 * Pinegrap AI proposes it with propose_change and an application (Claude)
 * with workspace.changes.propose; the person who asked applies it with
 * their own rights. Each but an attribute's name and label moves money,
 * reaches the customer, the webhooks or the products, or has no undo, so a
 * leave for a job never applies one (ws_talk_leave_kinds()). Pinegrap AI proposes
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
 * screen, refunded (its refund form), not_sent, which leaves the return
 * closed (pg_return_not_sent()), or without_goods, approved with nothing to
 * send back (pg_return_waive_goods()). Pure.
 *
 * @return string[]
 */
function ws_ai_store_return_statuses()
{
    return array('approved', 'rejected', 'shipped', 'received', 'closed', 'given_back', 'refunded', 'not_sent', 'without_goods');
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
        // POST /customers/{id}/subscriptions/{subscription_id}/skip and the rest.
        'subscription' => array('read' => 'customers:read', 'write' => 'customers:write'),
        // The product_attributes routes.
        'product_attribute' => array('read' => 'products:read', 'write' => 'products:write'),
        // The store.* routes (ai_store_setting_kinds.php).
    ) + array_fill_keys(array_merge(array_keys(ws_ai_setting_read_kinds()), array('exchange_rates')), ws_ai_setting_scopes());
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
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');
        $kinds['return'] = array(
            'label'      => lang('Return request'),
            'area'       => 'orders',
            'right'      => 'ecommerce',
            'tag'        => '',
            'scope'      => $scopes['return']['read'],
            'table'      => 'order_returns',
            'hangs'      => array('order' => 'order_id'),
            'follows'    => true,
            'actions'    => array('create', 'update', 'label', 'return_inv'),
            'names'      => array(),
            'create'     => ws_return_open_fields(),
            'required'   => array('reason'),
            'marks'      => array('label' => array('mail', 'carrier')),
            'choices'    => array('late' => array('form' => 'tick', 'actions' => array('create'), 'file' => 'change_return_open.php',
                'label' => lang('Open the return although the customer could not ask for it'), 'shows' => 'ws_return_open_late', 'said' => 'ws_return_open_late_said')),
            'fields'     => array(
                'status'          => array('enum', ws_ai_store_return_statuses(), lang('Status'), 'status'),
                'note'            => array('long', 2000, lang('Note to the customer'), 'decision_note'),
                'carrier'         => array('text', 32, lang('Carrier'), 'carrier'),
                'tracking_number' => array('text', 100, lang('Tracking number'), 'tracking_number'),
                'amount'          => array('money', 0, lang('Refund amount'), ''),
                'method'          => array('enum', array('driver', 'credit', 'manual'), lang('Refund method'), ''),
                'credit'          => array('money', 0, lang('Store credit given'), ''),
                'reference'       => array('text', 255, lang('Reference'), ''),
                'goods'           => array('lines', array(100, 320), lang('Goods in Stock'), '__goods', 'each'),
            ),
            'tier3'      => array('status', 'note', 'carrier', 'tracking_number', 'amount', 'method', 'credit', 'reference', 'goods', 'order_id', 'lines', 'reason', 'customer_note', 'notify', 'never_left'),
            'ask_always' => true,
            'guide'      => 'create opens a return for a completed order: order_id, lines ("order_item_id x quantity" each, of one delivery; the order\'s read lists what can come back), reason, customer_note (the customer\'s words, needed for reason other) notify (true only when the person wants the customer mailed) and never_left (true when the person says that none of these units ever left the shop and that they will not be sent, as the rest of a line sent in part, up to never_left_up_to of it; units that came back are a return of their own, and its next move is without_goods, never approved). label makes the return label of an approved return, no fields; the service may charge for it, and the customer is mailed its code. Opening, approving and labelling one return are one chain: the later steps carry id "step:1". A refund is proposed once the return is there. Moves: one a change, as the return\'s screen makes it; its moves may be steps of one chain, in order, with one refund an order: status approved (note, carrier), without_goods (note; a request, or an approved return with nothing sent yet, whose goods the shop does not want back: they arrived dead or broken, say; it is approved, the customer is told that nothing has to be sent back, and it can be refunded at once; it counts for every line), rejected (note, the customer is told why), shipped (tracking_number, carrier), received (goods, only when the person said where they go: one entry a line of the return, "order_item_id fit=units fit for sale into=location id open to sale unfit_into=location id closed to sale reason=why the others are not fit"; into is left out on a site without stock locations, unfit_into for units thrown away; a set names complete sets, or each product as "order_item_id/product_id fit=units kept=units the buyer kept", kept left out when it is none, fit left out for a product whose stock is not tracked; left out, no stock moves; also on a closed return with shipped_at and no received_at whose parcel arrived after all), not_sent (such a closed return whose customer sent nothing: it stays closed and its goods can be returned again), closed (goods that were received stay with the shop), given_back (goods received, or closed since, that went back to the customer with no refund, a repaired piece: it can be returned again), or refunded (only a received return, an approved one whose without_goods is true, or one refunded before for less than its goods are worth, which can give the rest, up to refund_suggested: amount in minor units, method driver (the payment service), credit (store credit on the customer\'s account; its amount, credit, is filled in) or manual (recorded, with reference); ask the person which). return_inv, no fields, issues the return invoice of a refunded return, for its lines alone, with the ERP\'s right; it may follow the refund in one chain and has no way back. The customer is mailed on approved, without_goods, rejected and refunded',
        );
    }

    if (function_exists('pg_schema_has') && pg_schema_has('gift_cards', 'expiration_date')) {
        $kinds['gift_card'] = array(
            'label'      => lang('Gift card'),
            'area'       => 'products',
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
            'area'       => 'orders', 'hint' => 'an affiliate\'s',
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
            'area'     => 'orders', 'hint' => 'a filled cart\'s link',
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
                'lines'       => array('lines', array(PG_CART_QUOTE_MAX_LINES, 40), lang('Products'), '', 'each'),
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

    if (function_exists('pg_subscriptions_ready') && pg_subscriptions_ready()) {
        $kinds['subscription'] = ws_subscription_kind($scopes['subscription']);
    }

    if (function_exists('pg_schema_has') && pg_schema_has('product_attributes', 'label')) {
        $kinds['product_attribute'] = array(
            'label'    => lang('Product attribute'),
            'area'     => 'products', 'hint' => 'size, colour',
            'right'    => 'ecommerce',
            'tag'      => '',
            'scope'    => $scopes['product_attribute']['read'],
            'table'    => 'product_attributes',
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('name'),
            'names'    => array('name'),
            // What the shop shows, typed as plain text.
            'plain'    => array('label'),
            'fields'   => array(
                'name'           => array('text', 100, lang('Name'), 'name'),
                'label'          => array('text', 255, lang('Label'), 'label'),
                // As the route takes options and remove_option_ids: only the
                // options named change, the others stay. The record holds
                // none to be changed (ws_ai_store_record_of()): a field with
                // no column is a remark, and an update of remarks alone is
                // refused as one that changes nothing.
                'options'        => array('lines', array(100, 270), lang('Options added or renamed'), '__options_sent'),
                'remove_options' => array('lines', array(100, 270), lang('Options removed'), '__options_removed'),
            ) + (pg_product_attribute_several_ready() ? array(
                'several'        => array('bool', 0, lang('A product can have several of these'), 'several'),
            ) : array()) + (pg_product_attribute_kinds_ready() ? array(
                'role'            => array('enum', pg_product_attribute_roles(), lang('What for'), 'role'),
                'kind'            => array('enum', pg_product_attribute_kinds(), lang('Kind'), 'kind'),
                'unit'            => array('text', 16, lang('Unit'), 'unit'),
                'meaning'         => array('enum', pg_product_attribute_meanings(), lang('Meaning'), 'meaning'),
                'view_list'       => array('enum', pg_product_attribute_view_lists(), lang('View in product lists'), 'view_list'),
                'view_product'    => array('bool', 0, lang('View on the product page'), 'view_product'),
                'option_colors'   => array('lines', array(100, 290), lang('Colors of options'), '__option_colors'),
                'option_pictures' => array('lines', array(100, 530), lang('Pictures of options'), '__option_pictures'),
            ) : array()) + (pg_product_attribute_meaning_value_ready() ? array(
                'option_meanings' => array('lines', array(100, 290), lang('Google values of options'), '__option_meanings'),
            ) : array()),
            // An option removed or renamed leaves or changes every product
            // that comes in it; a delete takes the attribute off all of them.
            'tier3'    => array('options', 'remove_options'),
            'guide'    => 'What variants are told apart by (Size) and the options they come in (S, M, L). name is its unique code, label what the shop shows. A new one names name and options (one label a line). An update adds an option by its label, renames one as "id: new label", and removes one in remove_options (its label, or "id: label"); options not named stay. Removing an option takes it off every product that came in it; delete takes the attribute off every product and group. several is true for a quality a product can have several of (the models a part fits), which no shopper chooses by and no variant is told apart by. role says what it is for: choice (shoppers pick by it), quality or view (a way to look at the product, lit or unlit). kind is how options are drawn (number takes numbers alone and a unit, yesno one option), meaning what they are to search engines. option_colors has a line an option, "Red: D32F2F" or "Red: D32F2F / FFFFFF", option_pictures "Oak: oak.jpg" with a file of the file manager, option_meanings, for the meaning gender or age_group alone, "Kadın: female": male, female or unisex; newborn, infant, toddler, kids or adult; not_sent for none; search_records names the options tied to none yet in options_not_chosen, with the value their label suggests; nothing after the colon takes it off. Find the id with search_records (type product_attribute)',
        );
    }

    // The store's settings (ai_store_setting_kinds.php).
    return $kinds + ws_ai_setting_kinds();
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

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');
    $hint = pg_agent_guide_hint('insufficient_scope');

    return 'Pinegrap AI\'s application lacks the permission ' . implode(' and ', $lacking) . ' for a ' . $type . ' change. '
        . 'Tell the person who asked that an administrator grants it on the Pinegrap AI row of Site Settings > Assistants and agents, and propose nothing of this kind.'
        . (is_array($hint) ? ' ' . $hint['hint'] : '');
}

/**
 * Whether a return may take this move: the staff moves its status offers,
 * a refund only once the goods were received or are not wanted, a rejection with its note,
 * the refund's fields only with a refund and a refund with its amount and
 * method. The writers check again under the order's return lock. Pure but
 * for the status labels.
 *
 * @param string $status the return's status now
 * @param array  $values field => value, as ws_change_value() gave them
 * @param string[] $moves the statuses staff may move it to
 *                         (pg_return_staff_actions()), not_sent,
 *                         without_goods and refunded
 * @return string why not, or ''
 */
function ws_ai_store_return_refusal($status, $values, $moves)
{
    $to = (string) ($values['status'] ?? '');

    if ($to === '') {
        return lang('Choose the status the return moves to.');
    }

    $allowed = in_array($to, (array) $moves, true);

    if (!$allowed && (($to === 'not_sent') || (($to === 'received') && ((string) $status === 'closed')))) {
        return pg_return_take_up_text();
    }

    if (!$allowed && ($to === 'without_goods')) {
        return pg_return_waive_text();
    }

    if (!$allowed && ($to === 'refunded') && ((string) $status === 'approved')) {
        return pg_return_not_refundable_text();
    }

    if (!$allowed) {
        return lang(array('string' => 'A return that is "{var:1}" cannot become "{var:2}".', 'vars' => array(pg_return_status_label((string) $status), pg_return_status_label($to))));
    }

    $fields = array(
        'approved' => array('note', 'carrier'),
        'without_goods' => array('note'),
        'rejected' => array('note'),
        'shipped'  => array('tracking_number', 'carrier'),
        'received' => array('goods'),
        'closed'   => array(),
        'given_back' => array(),
        'not_sent' => array(),
        'refunded' => array('amount', 'method', 'credit', 'reference'),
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
        $method = (string) ($values['method'] ?? '');

        if (!in_array($method, array('driver', 'credit', 'manual'), true)) {
            return lang('Choose how the money goes back: driver, credit or manual.');
        }

        if (isset($values['credit']) && ($method !== 'credit')) {
            return lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array('credit', $method)));
        }

        if (!isset($values['amount']) || ((int) $values['amount'] < 0) || (($method !== 'manual') && ((int) $values['amount'] === 0))) {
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
 * The moves a return takes now, by the words its status field takes.
 *
 * @param array $record an order_returns row
 * @return string[]
 */
function ws_ai_store_return_moves($record)
{
    return array_merge(pg_return_staff_actions((string) ($record['status'] ?? ''), $record), pg_return_can_take_up($record) ? array('not_sent') : array(),
        pg_return_can_waive_goods($record) ? array('without_goods') : array(), pg_return_can_refund($record) ? array('refunded') : array());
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
    if (($type === 'return') && in_array($action, array('create', 'label'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');

        return ($action === 'create') ? ws_return_open_read((array) $values, (int) $viewer['id'])['why'] : ws_return_label_refusal($record, (array) $values);
    }

    if ($type === 'return') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_money.php');

        if (!is_array($record)) {
            return lang('The return could not be found.');
        }

        if ($action === 'return_inv') {
            return ws_return_invoice_read($viewer, $record)['why'];
        }

        // A refund the order's currency cannot hold, or above what the return
        // can still give, is refused here already.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

        if ((($values['status'] ?? '') === 'refunded') && pg_return_can_refund($record) && isset($values['amount'])) {
            $return = pg_return_load((int) $record['id']);
            $plan = $return ? pg_return_refund_plan($return) : null;
            $refusal = is_array($plan) ? pg_return_refund_fraction_refusal($plan, (int) round((float) $values['amount'])) : '';
            $refusal = (($refusal === '') && is_array($plan)) ? pg_return_rest_refusal($plan, (int) round((float) $values['amount']), (string) ($values['method'] ?? '')) : $refusal;

            if ($refusal !== '') {
                return $refusal;
            }
        }

        if ((($values['status'] ?? '') === 'refunded') && ((int) ($record['refunded_at'] ?? 0) > 0) && !pg_return_can_refund($record)) {
            return pg_return_not_refundable_text($record);
        }

        $status = (string) ($record['status'] ?? '');

        $refusal = ws_ai_store_return_refusal($status, (array) $values, ws_ai_store_return_moves($record));

        if (($refusal === '') && ws_return_credit_is($action, (array) $values)) {
            return ws_return_credit_read($record, (array) $values)['why'];
        }

        if (($refusal !== '') || empty($values['goods'])) {
            return $refusal;
        }

        $said = ws_ai_store_return_goods($values['goods']);

        if ($said === null) {
            return lang('Each entry of goods is "order_item_id fit=units into=location", as the guide of this kind writes it.');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
        $return = pg_return_load((int) $record['id']);

        return $return ? pg_return_stock_prepare($return, $said)['error'] : lang('The return could not be found.');
    }

    if ($type === 'gift_card') {
        return ws_ai_store_gift_card_refusal((string) $action, $record, (array) $values);
    }

    if ($type === 'commission') {
        return ws_ai_store_commission_refusal($record, (array) $values);
    }

    if ($type === 'subscription') {
        return ws_subscription_refusal(ws_subscription_row(is_array($record) ? (int) $record['id'] : 0), (array) $values);
    }

    if ($type === 'product_attribute') {
        return ws_ai_store_attribute_check((string) $action, $record, (array) $values, $viewer);
    }

    if (ws_ai_setting_is($type)) {
        return ws_ai_setting_check($viewer, $type, (string) $action, $record, (array) $values);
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
 * A cart quote's lines as they are written, a product named twice once with
 * its quantities added up; lines the quote refuses as they were given. Pure.
 *
 * @param mixed $lines list of strings, as ws_change_value() made them
 * @return array list of product_id, quantity
 */
function ws_ai_store_cart_quote_sums($lines)
{
    $given = ws_ai_store_cart_quote_lines($lines);
    $clean = pg_cart_quote_lines_clean($given);

    return ($clean['problem'] === '') ? $clean['lines'] : $given;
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
 * What a return's move is made with, as its screen and POST /returns/{id}
 * make it: an approval without a carrier takes the one the screen suggests,
 * and one that names a carrier takes that carrier's latest return code, or
 * the customer's mail would name a carrier and no code to send with. The
 * carrier is read by its key or its name (pg_return_carrier_with_code()); an
 * empty one on a parcel sent back keeps the approval's. Pure.
 *
 * @param string $to
 * @param array  $values
 * @param array  $suggested pg_return_suggested_approval()
 * @param array  $codes     carrier => code (pg_return_approval_codes())
 * @return array note, carrier, carrier_code, tracking_number: those the move takes
 */
function ws_ai_store_return_options($to, $values, $suggested, $codes)
{
    $options = array();

    foreach (array('note', 'carrier', 'tracking_number') as $name) {
        if (isset($values[$name])) {
            $options[$name] = (string) $values[$name];
        }
    }

    if (($to !== 'approved') && isset($options['carrier']) && (trim($options['carrier']) === '')) {
        unset($options['carrier']);
    }

    if ($to === 'approved') {
        if (isset($options['carrier'])) {
            $options = array_merge($options, pg_return_carrier_with_code($options['carrier'], $codes));
        } else {
            $options['carrier'] = (string) ($suggested['carrier'] ?? '');
            $options['carrier_code'] = (string) ($suggested['carrier_code'] ?? '');
        }
    } elseif (isset($options['carrier'])) {
        $options['carrier'] = pg_return_carrier($options['carrier']);
    }

    return $options;
}

/**
 * The goods of a return as the model gives them, one entry a line ("12 fit=2
 * into=1 unfit_into=3 reason=cracked") or a product of a set ("12/40 fit=1 kept=1"),
 * as pg_return_stock_check() takes them. Pure.
 *
 * @param mixed $lines list of strings, as ws_change_value() made them
 * @return array|null null when an entry cannot be read
 */
function ws_ai_store_return_goods($lines)
{
    $said = array();

    foreach ((array) $lines as $line) {
        if (!preg_match('~^(\d{1,10})(?:/(\d{1,10}))?(?: fit=(\d{1,10}))?(?: kept=(\d{1,10}))?(?: into=(\d{1,10}))?(?: unfit_into=(\d{1,10}))?(?: reason=(.+))?$~u', trim((string) $line), $match)) {
            return null;
        }

        // An entry after a comma in the reason is one of its own, not a word of it.
        if (preg_match('~,\s*\d{1,10}(?:/\d{1,10})? (?:fit|kept)=~', $match[7] ?? '')) {
            return null;
        }

        $id = (int) $match[1];
        $part = (int) ($match[2] ?? 0);
        $fit = $match[3] ?? '';
        $kept = $match[4] ?? '';

        // Only a product of a set is kept, or named without its fit units.
        if (($part > 0) ? (($fit === '') && ($kept === '')) : (($fit === '') || ($kept !== ''))) {
            return null;
        }

        $entry = $said[$id] ?? array('fit_quantity' => null, 'parts' => array(), 'location' => 0, 'unfit_location' => 0, 'reason' => '');

        if (($part > 0) ? (isset($entry['parts'][$part]) || isset($entry['kept'][$part])) : isset($said[$id])) {
            return null;
        }

        if ($kept !== '') {
            $entry['kept'][$part] = (int) $kept;
        }

        if ($fit !== '') {
            if ($part > 0) {
                $entry['parts'][$part] = (int) $fit;
            } else {
                $entry['fit_quantity'] = (int) $fit;
            }
        }

        $entry['location'] = (int) ($match[5] ?? 0) ?: $entry['location'];
        $entry['unfit_location'] = (int) ($match[6] ?? 0) ?: $entry['unfit_location'];
        $entry['reason'] = (($match[7] ?? '') !== '') ? (string) $match[7] : $entry['reason'];
        $said[$id] = $entry;
    }

    return $said;
}

/**
 * The goods of a return's change as its card shows them: each product by its
 * name, how many go where. As written where they cannot be read.
 *
 * @param mixed $lines
 * @param int   $return_id
 * @return string|null
 */
function ws_ai_store_return_goods_text($lines, $return_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
    $said = ws_ai_store_return_goods($lines);
    $return = ($said && ($return_id > 0)) ? pg_return_load((int) $return_id) : null;
    $plan = $return ? pg_return_stock_prepare($return, $said) : array('ok' => false);

    if (!$plan['ok']) {
        return null;
    }

    $texts = pg_return_stock_texts($plan['changes'], false);

    foreach ($plan['targets'] as $id => $target) {
        $kept = $target['kept'] ?? array();

        foreach ($plan['lines'][$id]['parts'] as $product_id => $part) {
            if (!empty($kept[$product_id])) {
                $texts[] = $part['name'] . ': ' . lang(array('string' => '{var:1} kept by the buyer', 'vars' => array($kept[$product_id])));
            }

            $unfit = isset($target['parts'][$product_id]) ? $part['units'] - $target['parts'][$product_id] - ($kept[$product_id] ?? 0) : 0;

            if (($target['unfit_location'] === 0) && ($unfit > 0)) {
                $texts[] = $part['name'] . ': ' . lang(array('string' => '{var:1} not fit for sale, in no stock', 'vars' => array($unfit)))
                    . (($target['reason'] !== '') ? ' (' . $target['reason'] . ')' : '');
            }
        }
    }

    return implode(' ', $texts);
}

/**
 * What the writer answers for a refund pg_return_refund() made, refused or
 * left unclear. Pure.
 *
 * @param array $done pg_return_refund()'s answer
 * @param int   $id
 * @return array ok, error, id
 */
function ws_ai_store_refund_answer($done, $id)
{
    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) ($done['error'] ?? ''), 'id' => (int) $id)
        : array('ok' => true, 'error' => '', 'id' => (int) $id);
}

/**
 * What the return's order had refunded when the refund on this card was
 * proposed (ws_change_item_kept()), null for a card kept without it. Pure.
 *
 * @param array $change the ws_ai_changes row being written, array() for none
 * @param int   $id     the return
 * @return int|null minor units
 */
function ws_ai_store_refunded_was($change, $id)
{
    if (((string) ($change['record_type'] ?? '') !== 'return') || ((int) ($change['record_id'] ?? 0) !== (int) $id)) {
        return null;
    }

    foreach ((array) json_decode((string) ($change['fields'] ?? ''), true) as $item) {
        if (is_array($item) && (($item['name'] ?? '') === 'amount') && isset($item['from_refunded'])) {
            return (int) $item['from_refunded'];
        }
    }

    return null;
}

/**
 * A return moved by the person who applies the change, as its screen moves
 * it: pg_return_staff_move() (the audit line, the log and the customer's
 * mail), pg_return_not_sent(), pg_return_waive_goods() or pg_return_refund() (the payment service or a recorded refund,
 * its mail). The status the change was read at is sent as status_was, so a
 * return moved in between is not moved again; the order's refunded amount at
 * the proposal goes as refunded_was, so money given back in between from the
 * order's screen is not given a second time.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_return($viewer, $action, $record, $values)
{
    if (in_array($action, array('create', 'label'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');

        return ($action === 'create') ? ws_return_open_write($viewer, (array) $values) : ws_return_label_write($viewer, $record);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_money.php');

    if (($action === 'return_inv') && is_array($record)) {
        return ws_return_invoice_write($viewer, $record);
    }

    $id = is_array($record) ? (int) $record['id'] : 0;
    $to = (string) ($values['status'] ?? '');
    // '' logs the signed-in person, as the return's screen does.
    $options = array('log_user' => '');

    if (($id <= 0) || ($action !== 'update')) {
        return array('ok' => false, 'error' => lang('The return could not be found.'), 'id' => $id);
    }

    if ($to === 'refunded') {
        // The store credit its card showed, compared before any money moves.
        $why = ws_return_credit_is($action, $values) ? (isset($values['credit']) ? ws_return_credit_read($record, $values)['why'] : lang('Invalid request.')) : '';

        if ($why !== '') {
            return array('ok' => false, 'error' => $why, 'id' => $id);
        }

        $options += array(
            'amount'    => (int) round((float) ($values['amount'] ?? 0)),
            'method'    => (string) ($values['method'] ?? ''),
            'reference' => ((string) ($values['method'] ?? '') === 'manual') ? (string) ($values['reference'] ?? '') : '',
            'refunded_was' => ws_ai_store_refunded_was(ws_assist_up_in_hand(), $id),
        );
        $done = pg_return_refund($id, $options, (int) $viewer['id']);

        // A card has no place for the second question: the return's screen
        // asks it.
        if (($done['code'] ?? '') === 'money_elsewhere') {
            $done['error'] .= ' ' . lang('Nothing has been refunded. Refund it on the return\'s own screen, which asks you to confirm.');
        }

        // An answer the payment service left unclear keeps the return
        // refunded, but nobody knows whether the money went back: its words
        // (look on the service's own screen, do not send it again) are shown
        // as on the return's screen, never "applied".
        return ws_ai_store_refund_answer($done, $id) + ws_return_credit_told($done) + ws_ai_store_return_unmailed(($options['amount'] > 0) ? $to : '', $done, trim(($done['short'] ?? '') . ' ' . ($done['gone'] ?? '')));
    }

    $options['status_was'] = (string) ($record['status'] ?? '');

    if ($to === 'not_sent') {
        $done = pg_return_not_sent($id, $options);

        return array('ok' => $done['ok'], 'error' => $done['error'], 'id' => $id);
    }

    if ($to === 'without_goods') {
        $done = pg_return_waive_goods($id, $options + (isset($values['note']) ? array('note' => (string) $values['note']) : array()), (int) $viewer['id']);

        return array('ok' => $done['ok'], 'error' => $done['error'], 'id' => $id) + ws_ai_store_return_unmailed($to, $done);
    }

    $options += ws_ai_store_return_options($to, $values,
        ($to === 'approved') ? pg_return_suggested_approval($record) : array(),
        ($to === 'approved') ? pg_return_approval_codes(pg_return_previous_approvals($id)) : array());

    if (($to === 'received') && !empty($values['goods'])) {
        $options['stock'] = ws_ai_store_return_goods($values['goods']);

        if ($options['stock'] === null) {
            return array('ok' => false, 'error' => lang('Invalid request.'), 'id' => $id);
        }
    }

    $done = pg_return_staff_move($id, $to, $options, (int) $viewer['id']);

    return empty($done['ok'])
        ? array('ok' => false, 'error' => (string) $done['error'], 'id' => $id)
        : array('ok' => true, 'error' => '', 'id' => $id) + ws_ai_store_return_unmailed($to, $done);
}

/**
 * What the person who applied a return's move is told when the e-mail it
 * sends did not go, as the return's screen says it.
 *
 * @param string $to   the move, '' for one that writes to nobody
 * @param array  $done the answer of the return's function: ok, mailed,
 *                     mail_error
 * @param string $short the sentence of a refund that gave back less than was
 *                      asked for, told before it
 * @return array told (lines) and their kinds, or empty
 */
function ws_ai_store_return_unmailed($to, $done, $short = '')
{
    $told = (!empty($done['ok']) && ($short !== '')) ? array($short) : array();

    if (!empty($done['ok']) && (($done['mailed'] ?? null) === false) && in_array($to, array('approved', 'rejected', 'without_goods', 'refunded'), true)) {
        $told[] = pg_return_mail_failure_text(lang('The customer could not be told by e-mail.'), (string) ($done['mail_error'] ?? ''));
    }

    return $told ? ws_change_said_told(array(array(array('order' => 0), $told))) : array();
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
   A product attribute and a new offer
   --------------------------------------------------------------------------- */

/**
 * A row of this file's kinds with what its fields read beside its columns:
 * an attribute's two lists of option changes, empty until one is asked, and
 * what a return's order has refunded by now.
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_ai_store_record_of($type, $row)
{
    if ($type === 'product_attribute') {
        return array_merge($row, array('__options_sent' => array(), '__options_removed' => array(), '__option_colors' => array(), '__option_pictures' => array(), '__option_meanings' => array()));
    }

    // The stored card's reference is no matter of a change.
    if ($type === 'subscription') {
        unset($row['card_ref']);
    }

    if ($type === 'return') {
        $row['__goods'] = array();
    }

    if (($type === 'return') && pg_schema_has('orders', 'refunded_amount')) {
        $order = db_item("SELECT refunded_amount FROM orders WHERE id = '" . (int) ($row['order_id'] ?? 0) . "'");

        if (is_array($order) && !empty($order)) {
            $row['__order_refunded'] = max(0, (int) $order['refunded_amount']);
        }
    }

    return $row;
}

/**
 * A value of this file's kinds as a card and the decision show it, where the
 * stored form does not read: no option changed as a dash, a refund in the
 * currency of its return's order. Null for the rest (ws_change_show()).
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @param int    $record_id the record the value is of, 0 where it is not known
 * @return string|null
 */
function ws_ai_store_show($type, $name, $value, $record_id = 0)
{
    if (($type === 'product_attribute') && in_array($name, array('options', 'remove_options', 'option_colors', 'option_pictures', 'option_meanings'), true) && ($value === array())) {
        return '—';
    }

    if (($type === 'return') && ($name === 'goods')) {
        return ($value === array()) ? '—' : ws_ai_store_return_goods_text($value, (int) $record_id);
    }

    if (($type === 'return') && ($name === 'lines')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');

        return ws_return_open_lines_text($value);
    }

    // No status of a return: the closed one stays closed.
    if (($type === 'return') && ($name === 'status') && ($value === 'not_sent')) {
        return lang('Nothing was sent');
    }

    // Nor is this one: the return is approved.
    if (($type === 'return') && ($name === 'status') && ($value === 'without_goods')) {
        return lang('Approved without the goods');
    }

    if (($type === 'return') && ($name === 'amount')) {
        return ws_ai_store_refund_text(ws_ai_store_return_order((int) $record_id), (int) $value);
    }

    if (($type === 'cart_quote') && ($name === 'lines')) {
        $lines = ws_ai_store_cart_quote_sums($value);

        return ws_ai_store_cart_quote_text($lines, pg_cart_quote_products($lines));
    }

    return null;
}

/**
 * A new cart quote's lines as its card shows them: each product by its name
 * with its number and quantity, so the person sees what the link will sell.
 * Pure but for lang().
 *
 * @param array $lines    list of product_id, quantity
 * @param array $products id => products row (pg_cart_quote_products())
 * @return string
 */
function ws_ai_store_cart_quote_text($lines, $products)
{
    $out = array();

    foreach ((array) $lines as $line) {
        $id = (int) $line['product_id'];
        $row = $products[$id] ?? null;
        $name = '';

        foreach (array('short_description', 'name') as $column) {
            $name = ($name !== '') ? $name : pg_product_title_text($row[$column] ?? '');
        }

        $out[] = (($name !== '') ? $name : lang('Deleted product')) . ' (#' . $id . ') × ' . (int) $line['quantity'];
    }

    return empty($out) ? lang('(empty)') : implode(', ', $out);
}

/**
 * The kind a card is headed by for a change to a record of this file's
 * kinds, so the card names the record too (ws_ai_store_record_label()): none
 * of them has a tag, and "Tax rate 18 to 20" alone does not say of which
 * zone. '' for a new record and for any other kind.
 *
 * @param string $type
 * @param string $action
 * @return string
 */
function ws_ai_store_card_type($type, $action)
{
    if (($action === 'create') || !isset(ws_ai_store_scopes()[(string) $type])) {
        return '';
    }

    return (string) (ws_change_types()[$type]['label'] ?? '');
}

/**
 * The name of a record of this file's kinds as a card gives it: its name, a
 * return by its number and order, a subscription by its product, a gift card and a cart quote by their
 * number (a gift card's code is money). '' for any other kind.
 *
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_ai_store_record_label($type, $id)
{
    if (!isset(ws_ai_store_scopes()[(string) $type]) || ((int) $id <= 0)) {
        return '';
    }

    if ($type === 'return') {
        return ws_ai_store_return_label((int) $id, (array) ws_ai_store_return_order((int) $id));
    }

    if ($type === 'subscription') {
        return ws_subscription_label((int) $id);
    }

    $kind = ws_change_types()[$type] ?? array();
    $row = empty($kind['names']) ? array() : db_item("SELECT " . implode(', ', $kind['names']) . " FROM " . $kind['table'] . " WHERE id = '" . (int) $id . "'");

    return ws_ai_store_name_of($kind, (int) $id, (array) $row);
}

/**
 * A record by the first of its kind's name columns that is filled, whole
 * (ws_change_name_text()), else by its number. Unescaped. Pure.
 *
 * @param array $kind one of ws_ai_store_kinds()
 * @param int   $id
 * @param array $row
 * @return string
 */
function ws_ai_store_name_of($kind, $id, $row)
{
    // No row: the record is gone, and its number is no name.
    if (empty($row) && !empty($kind['names'])) {
        return lang('Deleted record');
    }

    foreach ((array) ($kind['names'] ?? array()) as $column) {
        $name = ws_change_name_text($row[$column] ?? '');

        if ($name !== '') {
            return mb_substr($name, 0, 120);
        }
    }

    return '#' . (int) $id;
}

/**
 * A return as its card names it. Pure but for lang().
 *
 * @param int   $id
 * @param array $row order_number, order_id
 * @return string
 */
function ws_ai_store_return_label($id, $row)
{
    $number = trim((string) ($row['order_number'] ?? ''));

    return lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array((int) $id, ($number !== '') ? $number : (string) (int) ($row['order_id'] ?? 0))));
}

/**
 * The order a return is of: its number and the currency it was charged in.
 * Read once a request for each return, as one card asks more than once.
 *
 * @param int $id
 * @return array|null order_number, order_id, charged_currency
 */
function ws_ai_store_return_order($id)
{
    static $orders = array();

    $id = (int) $id;

    if ($id <= 0) {
        return null;
    }

    if (!array_key_exists($id, $orders)) {
        $row = db_item("SELECT orders.order_number, order_returns.order_id" . (pg_order_charged_ready() ? ", orders.charged_currency" : "") . "
            FROM order_returns LEFT JOIN orders ON orders.id = order_returns.order_id
            WHERE order_returns.id = '" . $id . "'");
        $orders[$id] = is_array($row) ? $row : null;
    }

    return $orders[$id];
}

/**
 * A refund's amount in the currency of the return's order, the money it goes
 * back in (pg_return_money_text()). Bare where the order is not known, so it
 * never stands under a currency that may be the wrong one.
 *
 * @param array|null $order   charged_currency
 * @param int        $minor
 * @param array|null $symbols code => symbol; null reads the store's currencies
 * @return string
 */
function ws_ai_store_refund_text($order, $minor, $symbols = null)
{
    return is_array($order) ? ws_order_money_out($order, (int) $minor, $symbols) : pg_format_number(((int) $minor) / 100, 2);
}

/**
 * An attribute's option lines as the route's options take them: "label" is
 * a new option, "id: label" renames one the attribute has (only where ids
 * are taken). Pure.
 *
 * @param mixed $lines    list of strings, as ws_change_value() made them
 * @param bool  $with_ids
 * @return array list of {id?, label}
 */
function ws_ai_store_attribute_options($lines, $with_ids)
{
    $out = array();

    foreach ((array) $lines as $line) {
        if ($with_ids && preg_match('/^\s*#?(\d+)\s*[:=]\s*(.+)$/u', (string) $line, $match)) {
            $out[] = array('id' => (int) $match[1], 'label' => trim($match[2]));
        } else {
            $out[] = array('label' => trim((string) $line));
        }
    }

    return $out;
}

/**
 * The ids of the options remove_options names, each by its label or as
 * search_records gives it ("13: M"). A label is looked for first: a size 38
 * is the option called 38, never the one whose id is 38. An id alone is
 * refused, since the card would show a number for what goes, and so is an
 * id whose option has another label by now. Pure.
 *
 * @param mixed $lines
 * @param array $current the attribute's options (id, label)
 * @return array|string the ids, or why one is not an option of it
 */
function ws_ai_store_attribute_removals($lines, $current)
{
    $ids = array();

    foreach ((array) $lines as $line) {
        $line = trim((string) $line);
        $id = 0;

        foreach ((array) $current as $option) {
            if (pg_product_attribute_form_label_taken($line, array((string) $option['label']))) {
                $id = (int) $option['id'];
                break;
            }
        }

        if (($id <= 0) && preg_match('/^#?(\d+)(?:\s*[:=]\s*(.*))?$/u', $line, $match)) {
            foreach ((array) $current as $option) {
                if ((int) $option['id'] !== (int) $match[1]) {
                    continue;
                }

                if (!isset($match[2])) {
                    return lang(array('string' => 'Name the option to remove with its label: {var:1}.', 'vars' => (int) $option['id'] . ': ' . (string) $option['label']));
                }

                if (pg_product_attribute_form_label_taken($match[2], array((string) $option['label']))) {
                    $id = (int) $option['id'];
                }

                break;
            }
        }

        if ($id <= 0) {
            return lang(array('string' => 'The attribute has no option {var:1}.', 'vars' => $line));
        }

        $ids[] = $id;
    }

    return $ids;
}

/**
 * The colors, pictures and values of option_colors, option_pictures and
 * option_meanings put to the options they name, each by its label or as "id: label", among those the
 * change adds or renames, else among the attribute's own. Pure.
 *
 * @param array $sent    the checked options of the change
 * @param array $current the attribute's options (id, label)
 * @param array $values  the change's
 * @return array|string $sent with them, or why a line cannot be read
 */
function ws_ai_store_attribute_looks($sent, $current, $values)
{
    foreach (array('option_colors', 'option_pictures', 'option_meanings') as $field) {
        foreach ((array) ($values[$field] ?? array()) as $line) {
            if (!preg_match('/^(.+?)\s*:\s*([^:]*)$/u', (string) $line, $match)) {
                return ($field === 'option_meanings')
                    ? lang(array('string' => 'Write the option, a colon and its value: {var:1}.', 'vars' => array((string) $line)))
                    : lang(array('string' => 'Write the option, a colon and its color or picture: {var:1}.', 'vars' => array((string) $line)));
            }

            $label = preg_match('/^#?(\d+)\s*:\s*(.+)$/u', $match[1], $named) ? $named[2] : $match[1];
            $at = null;

            foreach ($sent as $index => $option) {
                if (pg_product_attribute_form_label_taken($label, array((string) $option['label']))) {
                    $at = $index;
                }
            }

            foreach (($at === null) ? (array) $current : array() as $option) {
                if (pg_product_attribute_form_label_taken($label, array((string) $option['label'])) && (!$named || ((int) $named[1] === (int) $option['id']))) {
                    $at = count($sent);
                    $sent[] = array('id' => (int) $option['id'], 'label' => trim((string) $option['label']));
                    break;
                }
            }

            if ($at === null) {
                return lang(array('string' => 'The attribute has no option {var:1}.', 'vars' => $match[1]));
            }

            if ($field === 'option_pictures') {
                $sent[$at]['image_name'] = $match[2];
                continue;
            }

            // Held against the attribute's meaning with the settings.
            if ($field === 'option_meanings') {
                $sent[$at]['meaning_value'] = strtolower(trim($match[2]));
                continue;
            }

            $colors = array_map('pg_product_attribute_color', explode('/', $match[2]));

            if ((count($colors) > 2) || in_array(null, $colors, true)) {
                return pg_product_attribute_options_problem_text(array('kind' => 'color', 'index' => $at, 'label' => $sent[$at]['label']), true);
            }

            $sent[$at]['color'] = $colors[0];
            $sent[$at]['color2'] = $colors[1] ?? '';
        }
    }

    return $sent;
}

/**
 * Why a picture named for an option cannot be used, '' when all can: each is
 * a picture of the file manager this person may pick.
 *
 * @param array $options
 * @param array $viewer
 * @return string
 */
function ws_ai_store_attribute_pictures_refusal($options, $viewer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    $names = array_filter(array_map('strval', array_column($options, 'image_name')), 'strlen');
    $found = $names ? (array) db_values("SELECT name FROM files WHERE name IN ('" . implode("', '", array_map('e', $names)) . "')
        AND " . pg_picker_where_for(pg_picker_kinds()['image'], $viewer)) : array();

    foreach ($names as $name) {
        if (!in_array($name, $found, true)) {
            return lang(array('string' => '{var:1} is not a picture of the file manager you may use.', 'vars' => $name));
        }
    }

    return '';
}

/**
 * What an attribute change comes to, as the route works it out: the
 * columns set and the plan of its options, or why it cannot be made.
 *
 * @param string     $action create | update
 * @param array|null $record a product_attributes row
 * @param array      $values
 * @param array      $current its options now (an update)
 * @param array|null $viewer  who may pick the pictures, null to look for none
 * @return array set, settings (its kind, use and the rest where asked),
 *               options (a create), plan (an update), error
 */
function ws_ai_store_attribute_plan($action, $record, $values, $current, $viewer = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');

    $out = array('set' => array(), 'settings' => array(), 'options' => array(), 'plan' => null, 'error' => '');
    $id = is_array($record) ? (int) $record['id'] : 0;

    if (isset($values['name'])) {
        $name = trim((string) $values['name']);
        $taken = ($name === '') ? 0 : pg_product_attribute_name_taken($name, $id);

        if ($name === '') {
            return array('error' => lang(array('string' => '{var:1} is required.', 'vars' => 'name'))) + $out;
        }

        if ($taken > 0) {
            return array('error' => pg_product_attribute_name_taken_text($name, $taken)) + $out;
        }

        $out['set']['name'] = $name;
    }

    if (isset($values['label'])) {
        $out['set']['label'] = (string) $values['label'];
    }

    $out['settings'] = array_intersect_key($values, pg_product_attribute_settings_of(array()));

    $read = pg_product_attribute_options_from(ws_ai_store_attribute_options($values['options'] ?? array(), $action === 'update'), $action === 'update');

    if ($read['problem'] !== null) {
        return array('error' => pg_product_attribute_options_problem_text($read['problem'], $action === 'update')) + $out;
    }

    $read['options'] = ws_ai_store_attribute_looks($read['options'], $current, $values);
    $refusal = is_string($read['options']) ? $read['options'] : (($viewer === null) ? '' : ws_ai_store_attribute_pictures_refusal($read['options'], $viewer));

    if ($refusal !== '') {
        return array('error' => $refusal) + $out;
    }

    // The attribute's fields and options held against each other and against
    // the products that have it.
    $settings_error = function ($options) use ($id, $record, $out) {
        $before = pg_product_attribute_settings_of((array) $record);

        return pg_product_attribute_settings_plan($id, $before, $out['settings'], $options)['problem']['text'] ?? '';
    };

    if ($action === 'create') {
        if (isset($values['remove_options'])) {
            return array('error' => lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array('remove_options', 'create')))) + $out;
        }

        $out['options'] = $read['options'];

        return array('error' => empty($read['options']) ? lang('Please add an option.') : $settings_error(array_map(function ($option) {
            return $option + array('touched' => true);
        }, $read['options']))) + $out;
    }

    $remove = ws_ai_store_attribute_removals($values['remove_options'] ?? array(), $current);

    if (is_string($remove)) {
        return array('error' => $remove) + $out;
    }

    $plan = pg_product_attribute_option_plan($current, $read['options'], $remove);

    if ($plan['problem'] !== null) {
        return array('error' => pg_product_attribute_plan_problem_text($plan['problem'], $id, $current)) + $out;
    }

    $out['plan'] = $plan;

    return array('error' => $settings_error(pg_product_attribute_plan_options($current, $plan))) + $out;
}

/**
 * ws_change_check() for a product attribute.
 *
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @param array      $viewer
 * @return string why not, or ''
 */
function ws_ai_store_attribute_check($action, $record, $values, $viewer)
{
    if ($action === 'delete') {
        return is_array($record) ? '' : lang('That record could not be found.');
    }

    if (($action === 'update') && !is_array($record)) {
        return lang('That record could not be found.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');

    $current = ($action === 'update') ? pg_product_attribute_options_of((int) $record['id']) : array();

    return ws_ai_store_attribute_plan($action, $record, $values, $current, $viewer)['error'];
}

/**
 * A product attribute made, changed or deleted by the person who applies
 * the change, through the writes the product_attributes routes call
 * (product_attribute_write.php), checked again against its options now.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_product_attribute($viewer, $action, $record, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');

    $id = is_array($record) ? (int) $record['id'] : 0;

    if ($action === 'delete') {
        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('That record could not be found.'), 'id' => 0);
        }

        pg_product_attribute_delete($id);
        ws_change_log(lang(array('string' => 'Product attribute ({var:1}) was deleted in the Workspace.', 'vars' => (string) $record['name'])));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $current = ($id > 0) ? pg_product_attribute_options_of($id) : array();
    $made = ws_ai_store_attribute_plan((string) $action, $record, (array) $values, $current, $viewer);

    if ($made['error'] !== '') {
        return array('ok' => false, 'error' => $made['error'], 'id' => $id);
    }

    if ($action === 'create') {
        $id = pg_product_attribute_create((string) $made['set']['name'], (string) ($made['set']['label'] ?? ''), $made['options'], (int) $viewer['id'], $made['settings']);

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The record could not be saved.'), 'id' => 0);
        }

        ws_change_log(lang(array('string' => 'Product attribute ({var:1}) was created in the Workspace.', 'vars' => (string) $made['set']['name'])));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    if (($action !== 'update') || ($id <= 0)) {
        return array('ok' => false, 'error' => lang('That record could not be found.'), 'id' => $id);
    }

    // Refused here (another change was saved meanwhile), nothing is written.
    $problem = pg_product_attribute_update($id, $made['set'], $made['plan'], (int) $viewer['id'], $made['settings']);

    if ($problem !== null) {
        return array('ok' => false, 'error' => $problem['text'], 'id' => $id);
    }

    ws_change_log(lang(array('string' => 'Product attribute ({var:1}) was changed in the Workspace.', 'vars' => (string) ($made['set']['name'] ?? $record['name']))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * Loads POST /offers' readers and checks (offers_create.php) and the offer
 * editor they hand over to, outside an API request.
 */
function ws_ai_store_offer_library()
{
    if (!function_exists('api_offer_create_check')) {
        if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
            define('PG_API_PANEL', true);
        }

        require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/offers.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/offers_create.php');
    }
}

/**
 * A new offer's fields as POST /offers' body names them: status is enabled,
 * the rest by the same name. Pure.
 *
 * @param array $values
 * @return array
 */
function ws_ai_store_offer_params($values)
{
    $params = array('code' => (string) ($values['code'] ?? ''));

    if (isset($values['status'])) {
        $params['enabled'] = ((string) $values['status'] === 'enabled');
    }

    foreach (array('description', 'require_code', 'start_date', 'end_date', 'conditions', 'actions') as $name) {
        if (array_key_exists($name, $values)) {
            $params[$name] = $values[$name];
        }
    }

    return $params;
}

/**
 * A new offer read and checked as POST /offers reads and checks it
 * (api_offer_payload(), api_offer_create_check()).
 *
 * @param array $values
 * @return array clean (the editor's offer) or null, error
 */
function ws_ai_store_offer_checked($values)
{
    ws_ai_store_offer_library();

    list($payload, $error) = api_offer_payload(ws_ai_store_offer_params($values), _pg_offer_new_state(), date('Y-m-d'));

    if ($error !== '') {
        return array('clean' => null, 'error' => $error);
    }

    list($clean, $refusal) = api_offer_create_check($payload);

    return array('clean' => $clean, 'error' => ($refusal === null) ? '' : (string) $refusal['message']);
}

/**
 * ws_change_check() for a new offer.
 *
 * @param array $values
 * @return string why not, or ''
 */
function ws_ai_store_offer_check($values)
{
    return ws_ai_store_offer_checked($values)['error'];
}

/**
 * A new offer written by the person who applies the change, through the
 * editor's save as POST /offers writes it (_pg_offer_save(): its log line,
 * audit and offer.created announcement).
 *
 * @param array $viewer
 * @param array $values
 * @return array ok, error, id
 */
function ws_ai_store_offer_create($viewer, $values)
{
    $checked = ws_ai_store_offer_checked($values);

    if ($checked['clean'] === null) {
        return array('ok' => false, 'error' => $checked['error'], 'id' => 0);
    }

    $code = (string) $checked['clean']['offer']['code'];
    $who = (string) ($_SESSION['sessionusername'] ?? '');

    // Applied through the API: the person signed in on the device.
    if (($who === '') && function_exists('api_current_app')) {
        $who = (string) (api_current_app()['owner']['username'] ?? '');
    }

    $id = (int) _pg_offer_save($checked['clean'], $viewer, $who, ws_change_sentence('Offer ({var:1}) was created in the Workspace, on Claude\'s proposal.',
        'Offer ({var:1}) was created in the Workspace by the scheduled action “{var:2}”.', $code, 'Offer ({var:1}) was created in the Workspace by {var:2}.'));

    return ($id > 0) ? array('ok' => true, 'error' => '', 'id' => $id) : array('ok' => false, 'error' => lang('The offer could not be saved.'), 'id' => 0);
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
        'product_attribute' => array('label' => 'Product attributes', 'scope' => $scopes['product_attribute']['read']),
    ) + ws_ai_setting_read_kinds();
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
 * store's right, which opens Gift Cards, Commissions, Cart Quotes and
 * Product Attributes and the store's settings.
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

    if ($kind === 'product_attribute') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meaning_values.php');

        $options = (array) ($row['__options'] ?? array());
        // The colors, pictures and values as their fields take them.
        $lines = function ($text) use ($options) {
            return array_values(array_filter(array_map(function ($option) use ($text) {
                return ($text($option) === '') ? '' : (int) $option['id'] . ': ' . (string) $option['label'] . ': ' . $text($option);
            }, $options), 'strlen'));
        };

        return array(
            'type'    => 'product_attribute',
            'id'      => (int) $row['id'],
            'name'    => (string) $row['name'],
            'label'   => (string) $row['label'],
        ) + pg_product_attribute_setting((int) $row['id']) + array(
            'options' => array_map(function ($option) {
                return (int) $option['id'] . ': ' . (string) $option['label'];
            }, $options),
            'option_colors' => $lines(function ($option) {
                return implode(' / ', array_filter(array((string) ($option['color'] ?? ''), (string) ($option['color2'] ?? '')), 'strlen'));
            }),
            'option_pictures' => $lines(function ($option) {
                return (string) ($option['image_name'] ?? '');
            }),
            'option_meanings' => $lines(function ($option) {
                return (string) ($option['meaning_value'] ?? '');
            }),
            // Those tied to no value yet, as option_meanings takes them: what
            // the label suggests stands after it, nothing where it is no word.
            'options_not_chosen' => array_map(function ($open) {
                return $open['id'] . ': ' . $open['label'] . ': ' . $open['suggestion'];
            }, pg_product_attribute_meaning_value_ready() ? pg_product_attribute_meaning_open(pg_product_attribute_setting((int) $row['id'])['meaning'], $options) : array()),
        );
    }

    if ($kind === 'commission') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_past.php');

        return array(
            'type'           => 'commission',
            'id'             => (int) $row['id'],
            'reference_code' => (string) $row['reference_code'],
            'affiliate_code' => (string) $row['affiliate_code'],
            'amount'         => pg_base_move_past_commission_base($row, pg_base_move_past()),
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

    if (isset(ws_ai_setting_read_kinds()[$kind])) {
        $found = ws_ai_setting_rows($kind, $try, (int) $id);

        foreach ($found as $line) {
            ws_ai_seen_record($state, $kind, (int) $line['id']);
        }

        return $found;
    }

    if ($kind === 'gift_card') {
        $where = ($id > 0) ? "id = '" . (int) $id . "'" : ($digits ? "(id = '" . (int) $try . "' OR order_id = '" . (int) $try . "')"
            : (($try !== '') ? "notes LIKE '%" . $like . "%'" : '1 = 1'));
        $rows = (array) db_items("SELECT *" . ws_ai_changed_sql('gift_cards') . " FROM gift_cards WHERE " . $where . " ORDER BY id DESC LIMIT " . (int) WS_AI_STORE_READ_MAX);
    } elseif ($kind === 'product_attribute') {
        $where = ($id > 0) ? "id = '" . (int) $id . "'" : ($digits ? "id = '" . (int) $try . "'"
            : (($try !== '') ? "(name LIKE '%" . $like . "%' OR label LIKE '%" . $like . "%')" : '1 = 1'));
        $rows = (array) db_items("SELECT id, name, label" . ws_ai_changed_sql('product_attributes') . " FROM product_attributes WHERE " . $where . " ORDER BY id DESC LIMIT " . (int) WS_AI_STORE_READ_MAX);

        foreach ($rows as $index => $row) {
            $rows[$index]['__options'] = (array) db_items("SELECT * FROM product_attribute_options
                WHERE product_attribute_id = '" . (int) $row['id'] . "' ORDER BY sort_order ASC, id ASC LIMIT 100");
        }
    } elseif ($kind === 'commission') {
        $status = in_array(strtolower($try), ws_ai_store_commission_statuses(), true) ? strtolower($try) : '';
        $where = ($id > 0) ? "c.id = '" . (int) $id . "'" : ($digits ? "(c.id = '" . (int) $try . "' OR c.order_id = '" . (int) $try . "' OR o.order_number = '" . e($try) . "')"
            : (($status !== '') ? "c.status = '" . e($status) . "'"
            : (($try !== '') ? "(c.affiliate_code LIKE '%" . $like . "%' OR c.reference_code LIKE '%" . $like . "%')" : '1 = 1')));
        $rows = (array) db_items("SELECT c.id, c.reference_code, c.affiliate_code, c.amount, c.status, c.created_timestamp, c.last_modified_timestamp, c.order_id, o.order_number" . ws_ai_changed_sql('commissions', 'c') . "
            FROM commissions c LEFT JOIN orders o ON o.id = c.order_id WHERE " . $where . " ORDER BY c.id DESC LIMIT " . (int) WS_AI_STORE_READ_MAX);
    } else {
        $status = in_array(strtolower($try), array('open', 'ordered', 'cancelled'), true) ? strtolower($try) : '';
        $where = ($id > 0) ? "id = '" . (int) $id . "'" : ($digits ? "(id = '" . (int) $try . "' OR contact_id = '" . (int) $try . "' OR order_id = '" . (int) $try . "')"
            : (($status !== '') ? "status = '" . e($status) . "'" : '1 = 1'));
        $rows = (array) db_items("SELECT id, contact_id, status, valid_until, order_id" . ws_ai_changed_sql('cart_quotes') . " FROM cart_quotes WHERE " . $where . " ORDER BY id DESC LIMIT " . (int) WS_AI_STORE_READ_MAX);

        foreach ($rows as $index => $row) {
            $rows[$index]['__lines'] = pg_cart_quote_lines((int) $row['id']);
        }
    }

    $out = array();

    foreach ($rows as $row) {
        $line = ws_ai_store_read_line($kind, $row);
        $out[] = ($id > 0) ? ws_ai_changed_line($line + ws_ai_changed_of($row)) : $line;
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

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_search_counts.php');

    return array('results' => $found) + ws_search_count_told(count($found), count($found) < WS_AI_STORE_READ_MAX) + array('matched' => $matched,
        'note' => empty($found) ? 'Nothing matched. Try a number, a status, or an empty query for the newest.'
            : 'At most ' . WS_AI_STORE_READ_MAX . ', the newest first. Change one with propose_change (type ' . $kind . ').');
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

// When a record read was last changed, and by whom: read by the kinds of
// this file and of those below.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_changed.php');

// The store's settings: shipping, taxes, countries, currencies and the rest.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_store_setting_kinds.php');

// The content's writes proposed the same way: a menu item, a short link, a
// folder (kinds of ws_change_types()).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_kinds.php');
