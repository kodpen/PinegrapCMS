<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Changing what a store-run subscription renews: its product, quantity and
 * product form answers, from the next charge on. The row gets a line of its
 * own (subscription_line.php) and the amount of the quote the customer agreed
 * to, and the event 'changed' is written; it settles every price notice told
 * before it. The billing day, the period and the number of payments stay.
 *
 * The quote reads the changed line the way a renewal reads it
 * (pg_subscription_renewal_first_order()) and prices it the way a price
 * notice does (pg_subscription_price_amount()): today's price for this
 * customer, today's tax, no offer and no shipping. The same function is asked
 * again inside the renewal's lock and its amount is written to the row, which
 * is what the next renewal charges. A price that moves later is told ahead
 * like any other.
 *
 * A change of the answers alone leaves the amount and the notices told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

/* ---------------------------------------------------------------------------
   The row and its rules
   --------------------------------------------------------------------------- */

/**
 * The columns the change's rules read beside a subscriptions row, over the
 * aliases s (subscriptions) and oi (the first order's line, LEFT JOINed): the
 * line renewed now, its schedule, how many payments were taken, whether a
 * charge was sent whose outcome is not known, and whether its amount is the
 * giver's own. Only where pg_subscription_line_ready().
 *
 * @return string
 */
function pg_subscription_change_facts_sql()
{
    return "CASE WHEN s.quantity IS NULL THEN COALESCE(oi.product_id, 0) ELSE s.product_id END AS change_product_id,
            COALESCE(s.quantity, oi.quantity, 0) AS change_quantity,
            COALESCE(oi.ship_to_id, 0) AS change_ship_to_id,
            COALESCE(oi.recurring_start_date, '') AS recurring_start_date,
            COALESCE(oi.recurring_number_of_payments, 0) AS recurring_number_of_payments,
            (SELECT COUNT(*) FROM subscription_events AS paid_event
                WHERE (paid_event.subscription_id = s.id) AND (paid_event.kind = 'renewed')) AS renewed_count,
            EXISTS (SELECT 1 FROM subscription_events AS open_event
                WHERE (open_event.subscription_id = s.id) AND (open_event.kind = 'renewal_sent')) AS change_charge_sent,
            EXISTS (SELECT 1 FROM products AS given
                WHERE (given.id = s.product_id) AND (given.selection_type = 'donation')) AS change_donation";
}

/**
 * Why a subscription cannot be changed at all now. Pure.
 *
 * @param array    $row the subscriptions row with pg_subscription_change_facts_sql()
 * @param int|null $now null is the current time
 * @return string '' when it can; closed (cancelled, ended or no payment
 *                left), due (a payment is due or being settled), today (the
 *                charge day has come), donation, gone (the first order's line
 *                is gone)
 */
function pg_subscription_change_refusal($row, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $status = (string) ($row['status'] ?? '');
    $next = (int) ($row['next_charge_at'] ?? 0);

    if (!in_array($status, array('active', 'past_due', 'paused'), true)) {
        return 'closed';
    }

    if (($status === 'past_due') || ($next <= 0) || ((int) ($row['retry_count'] ?? 0) > 0) || ((int) ($row['change_charge_sent'] ?? 0) > 0)) {
        return 'due';
    }

    // The job may be charging it now. Nothing charges a paused row.
    if (($status === 'active') && ($next <= pg_subscription_renewal_day_end($now))) {
        return 'today';
    }

    if ((int) ($row['change_donation'] ?? 0) > 0) {
        return 'donation';
    }

    if (((int) ($row['change_product_id'] ?? 0) <= 0) || ((int) ($row['change_quantity'] ?? 0) <= 0)) {
        return 'gone';
    }

    return (pg_subscription_renewal_payments_left($row, $row, (int) ($row['renewed_count'] ?? 0)) === 0) ? 'closed' : '';
}

/**
 * Why a product and quantity cannot be put on a subscription. Pure.
 *
 * @param array       $row      the row with its facts, itself not refused
 * @param array|null  $product  the chosen one of pg_subscription_change_products();
 *                              null for one that is not offered
 * @param int         $quantity
 * @param string|null $base     the store's currency; null is the site's
 * @return string '' when they can; product (not offered), currency (another
 *                product than now, on a subscription in another currency than
 *                the store's), quantity (none, or outside the product's
 *                limits), stock (not that many are left)
 */
function pg_subscription_change_line_refusal($row, $product, $quantity, $base = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

    if (!is_array($product)) {
        return 'product';
    }

    $other = (int) $product['id'] !== (int) $row['change_product_id'];
    $quantity = (int) $quantity;

    if ($other && !pg_subscription_price_comparable($row, $base)) {
        return 'currency';
    }

    // The line renewed now stays allowed, whatever the product's limits say
    // since: its answers can be changed alone.
    if (!$other && ($quantity === (int) $row['change_quantity'])) {
        return '';
    }

    if (($quantity < 1) || ($quantity > pg_subscription_change_most())
        || (pg_cart_line_quantity_limit($quantity, $product['minimum_quantity'] ?? 0, $product['maximum_quantity'] ?? 0, 0)['kind'] !== '')
        || !pg_product_form_line_quantity_allowed($product['form'] ?? 0, $product['form_quantity_type'] ?? '', $quantity)) {
        return 'quantity';
    }

    return (($other || ($quantity > (int) $row['change_quantity'])) && (pg_cart_add_stock_refusal($product, $quantity) !== '')) ? 'stock' : '';
}

/**
 * The most pieces a subscription is changed to.
 *
 * @return int
 */
function pg_subscription_change_most()
{
    return 999;
}

/**
 * The words for a refusal.
 *
 * @param string     $code    pg_subscription_change_refusal(),
 *                            pg_subscription_change_line_refusal(), amount,
 *                            busy, not_found or same
 * @param array|null $product the chosen product, for its limits
 * @return string plain text, '' for none
 */
function pg_subscription_change_refusal_text($code, $product = null)
{
    switch ((string) $code) {
        case 'not_found':
            return lang('The subscription could not be found.');
        case 'closed':
            return lang('A cancelled or ended subscription cannot be changed.');
        case 'due':
            return lang('The subscription cannot be changed while a payment is due or still being settled.');
        case 'today':
            return lang('The subscription cannot be changed today: its charge day has come. It can be changed again after the charge.');
        case 'donation':
            return lang('The amount of a donation cannot be changed here. Cancel it and give again with another amount.');
        case 'gone':
            return lang('This subscription cannot be changed online. Please contact us.');
        case 'product':
            return lang('That product cannot be chosen for this subscription.');
        case 'currency':
            return lang('Only the quantity of this subscription can be changed, as it is charged in another currency.');
        case 'quantity':
            return pg_subscription_change_quantity_text($product);
        case 'stock':
            return lang('Not that many are in stock. Please choose a lower quantity or another product.');
        case 'amount':
            return lang('The amount or the next charge has changed meanwhile. Please look at it again before you save.');
        case 'same':
            return lang('Nothing was changed.');
        case 'busy':
            return lang('The subscription changed meanwhile. Look at it again and retry.');
    }

    return '';
}

/**
 * Which quantities a product takes, in words. Pure.
 *
 * @param array|null $product
 * @return string plain text
 */
function pg_subscription_change_quantity_text($product)
{
    list($least, $most) = pg_subscription_change_quantity_range($product);

    return ($least === $most)
        ? lang(array('string' => 'The quantity of this product is always {var:1}.', 'vars' => array($least)))
        : lang(array('string' => 'Please choose a quantity from {var:1} to {var:2}.', 'vars' => array($least, $most)));
}

/**
 * The least and the most pieces of a product a subscription takes. Pure.
 *
 * @param array|null $product
 * @return int[] least, most
 */
function pg_subscription_change_quantity_range($product)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

    $least = max(1, (int) ($product['minimum_quantity'] ?? 0));
    $most = pg_subscription_change_most();
    $limits = array((int) ($product['maximum_quantity'] ?? 0));

    if (((int) ($product['form'] ?? 0) === 1) && ((string) ($product['form_quantity_type'] ?? '') === 'One Form per Quantity')) {
        $limits[] = pg_product_form_pieces('One Form per Quantity', PHP_INT_MAX, 0);
    }

    foreach ($limits as $limit) {
        $most = ($limit > 0) ? min($most, $limit) : $most;
    }

    return array($least, max($least, $most));
}

/* ---------------------------------------------------------------------------
   What is offered
   --------------------------------------------------------------------------- */

/**
 * The columns of a product the change reads.
 *
 * @return string
 */
function pg_subscription_change_product_columns()
{
    return "p.id, p.name, p.short_description, p.selection_type, p.form, p.form_name, p.form_quantity_type, p.minimum_quantity, p.maximum_quantity,
            p.inventory, " . pg_stock_web_sql('p') . " AS inventory_quantity, p.backorder";
}

/**
 * Whether a product's form asks for a file, which a subscription's own
 * answers cannot keep, as SQL over the alias p.
 *
 * @return string
 */
function pg_subscription_change_needs_file_sql()
{
    return "((p.form = 1) AND EXISTS (SELECT 1 FROM form_fields AS file_field
                WHERE (file_field.product_id = p.id) AND (file_field.form_type = 'product') AND (file_field.type = 'file upload')))";
}

/**
 * The products a subscription can be changed to, by id: the one it renews
 * now first, then those on sale in one of its product groups that renew by
 * the same period and number of payments, by name. Left out: a product that
 * is not delivered to the subscription's address, or that needs more than a
 * renewal's line (a file, a gift card, a set, event tickets, another product
 * bought with it), and any that is sold out. On a subscription in another
 * currency than the store's only its own.
 *
 * @param array $row  the subscriptions row with pg_subscription_change_facts_sql()
 * @param int   $only one product asked for, 0 for all
 * @return array id => pg_subscription_change_product_columns()
 */
function pg_subscription_change_products($row, $only = 0)
{
    $now = (int) $row['change_product_id'];
    $products = array();
    $own = db_item("SELECT " . pg_subscription_change_product_columns() . " FROM products AS p WHERE (p.id = '" . $now . "') AND NOT " . pg_subscription_change_needs_file_sql());

    if ($own) {
        $products[$now] = $own;
    }

    $others = ((int) $only === $now) ? array() : pg_subscription_change_products_on_sale($row, $only);

    if (!$others) {
        return $products;
    }

    $first = ((int) $row['change_ship_to_id'] > 0) ? pg_subscription_address_first_recipient((int) $row['id']) : null;
    $address = is_array($first) ? pg_subscription_address((int) $row['id'])['address'] : null;

    $delivered = is_array($address) ? pg_subscription_change_delivered(array_column($others, 'id'), $address, (int) ($first['shipping_method_id'] ?? 0)) : array();

    foreach ($others as $product) {
        if ((pg_cart_add_stock_refusal($product, 1) === '')
            && (((int) $row['change_ship_to_id'] <= 0) || isset($delivered[(int) $product['id']]))) {
            $products[(int) $product['id']] = $product;
        }
    }

    return $products;
}

/**
 * The other products of a subscription's product groups that renew as it
 * does, before its address and the stock are looked at.
 *
 * @param array $row  the subscriptions row with pg_subscription_change_facts_sql()
 * @param int   $only one product asked for, 0 for all
 * @return array[] pg_subscription_change_product_columns(), by name
 */
function pg_subscription_change_products_on_sale($row, $only = 0)
{
    $now = (int) $row['change_product_id'];

    if (!pg_subscription_price_comparable($row)) {
        return array();
    }

    // The product's own name of the period, which the row keeps as a key.
    $periods = array_values(array_filter(array('Weekly', 'Every Two Weeks', 'Twice every Month', 'Every Four Weeks', 'Monthly', 'Quarterly', 'Twice every Year', 'Yearly'), function ($name) use ($row) {
        return pg_subscription_period_from_legacy($name) === (string) $row['period'];
    }));

    if (!$periods) {
        return array();
    }

    return (array) db_items("SELECT " . pg_subscription_change_product_columns() . "
        FROM products AS p
        WHERE (p.id <> '" . $now . "')" . (((int) $only > 0) ? " AND (p.id = '" . (int) $only . "')" : '') . "
            AND (p.enabled = 1)" . pg_catalog_bin_live_sql('p') . "
            AND (p.recurring = 1) AND (p.payment_period = '" . e($periods[0]) . "')
            AND (COALESCE(p.number_of_payments, 0) = '" . (int) $row['recurring_number_of_payments'] . "')
            AND (p.shippable = '" . (((int) $row['change_ship_to_id'] > 0) ? 1 : 0) . "')
            AND (p.selection_type <> 'donation') AND (p.gift_card = 0) AND (COALESCE(p.required_product, 0) = 0)"
            . (pg_schema_has('products', 'bundle') ? ' AND (p.bundle = 0)' : '')
            . (pg_schema_has('products', 'gives_tickets') ? ' AND (p.gives_tickets = 0)' : '') . "
            AND NOT " . pg_subscription_change_needs_file_sql() . "
            AND EXISTS (SELECT 1 FROM products_groups_xref AS mine
                INNER JOIN products_groups_xref AS theirs ON theirs.product_group = mine.product_group
                INNER JOIN product_groups AS g ON (g.id = mine.product_group) AND (g.enabled = 1)
                WHERE (mine.product = '" . $now . "') AND (theirs.product = p.id))
        ORDER BY COALESCE(NULLIF(p.short_description, ''), p.name), p.id LIMIT 200");
}

/**
 * Which products are delivered to a subscription's address: by the first
 * order's method, a pickup too, else by one the shop offers now. The zones
 * are read once for all of them, the methods once for each set of zones.
 *
 * @param array $product_ids
 * @param array $address
 * @param int   $method_id   the first order's shipping method, 0 for none
 * @return array product id => true
 */
function pg_subscription_change_delivered(array $product_ids, $address, $method_id)
{
    $of_address = array_map('intval', get_valid_zones_for_destination((string) $address['country'], (string) $address['state']));

    if (!$product_ids || !$of_address) {
        return array();
    }

    $zones = array();

    foreach ((array) db_items("SELECT DISTINCT product_id, zone_id FROM products_zones_xref
        WHERE (product_id IN (" . implode(', ', array_map('intval', $product_ids)) . ")) AND (zone_id IN (" . implode(', ', $of_address) . "))
        ORDER BY product_id, zone_id") as $found) {
        $zones[(int) $found['product_id']][] = (int) $found['zone_id'];
    }

    $delivered = array();
    $known = array();

    foreach ($zones as $product_id => $shared) {
        $key = implode(',', $shared);
        $known[$key] = $known[$key] ?? ((($method_id > 0) && pg_subscription_address_zone_method_ids($shared, $address, $method_id))
            || (bool) pg_subscription_address_zone_method_ids($shared, $address));

        if ($known[$key]) {
            $delivered[$product_id] = true;
        }
    }

    return $delivered;
}

/* ---------------------------------------------------------------------------
   The quote
   --------------------------------------------------------------------------- */

/**
 * What a subscription is charged with another product or quantity, without
 * writing anything. The line is the one a renewal would read from the changed
 * row on the day of the next charge, so the quote's split into price and tax
 * is the renewal order's.
 *
 * @param array $row        the subscriptions row
 * @param int   $product_id
 * @param int   $quantity
 * @return array|null amount (minor units, tax included), quantity, price (one
 *                    piece), subtotal, tax, include_tax (whether the price
 *                    holds the tax) and today (pg_subscription_price_today());
 *                    null when no renewal could charge it
 */
function pg_subscription_change_quote($row, $product_id, $quantity)
{
    $id = (int) ($row['id'] ?? 0);
    $changed = array('product_id' => (int) $product_id, 'quantity' => (int) $quantity) + $row;
    $tried = &pg_subscription_line_tried();
    $tried[$id] = array('product_id' => (int) $product_id, 'quantity' => (int) $quantity);

    try {
        $first = pg_subscription_renewal_first_order($changed, pg_subscription_rate_day($row));
    } finally {
        unset($tried[$id]);
    }

    return is_array($first) ? pg_subscription_change_quote_of($changed, $first['item']) : null;
}

/**
 * The quote of a changed line. Pure.
 *
 * @param array $changed the subscriptions row as it would be, with quantity
 * @param array $item    pg_subscription_renewal_first_order()'s item of it
 * @return array|null pg_subscription_change_quote()
 */
function pg_subscription_change_quote_of($changed, $item)
{
    if (!is_array($item['today'] ?? null)) {
        return null;
    }

    $amount = pg_subscription_price_amount($item, $item['today']['price'] ?? 0);

    // Each period's charge is an order of this amount.
    if (($amount <= 0) || ($amount > pg_order_amount_max())) {
        return null;
    }

    $figures = pg_subscription_renewal_figures(array('amount' => $amount) + $changed, $item);

    if (($figures === null) || ((int) $figures['total'] !== $amount) || ((int) $figures['quantity'] !== (int) $changed['quantity'])) {
        return null;
    }

    return array(
        'amount'      => $amount,
        'quantity'    => (int) $figures['quantity'],
        'price'       => (int) $figures['price'],
        'subtotal'    => (int) $figures['subtotal'],
        'tax'         => (int) $figures['tax'],
        'include_tax' => !empty($item['include_tax']),
        'today'       => $item['today'],
    );
}

/**
 * Whether a product and quantity are what the subscription renews now. Pure.
 *
 * @param array $row        the row with its facts
 * @param int   $product_id
 * @param int   $quantity
 * @return bool
 */
function pg_subscription_change_is_same($row, $product_id, $quantity)
{
    return ((int) $row['change_product_id'] === (int) $product_id) && ((int) $row['change_quantity'] === (int) $quantity);
}

/**
 * Whether the day of the next charge has passed while the subscription is
 * paused, so no day can be named for it before it is resumed. Pure.
 *
 * @param array    $row
 * @param int|null $now null is the current time
 * @return bool
 */
function pg_subscription_change_after_resume($row, $now = null)
{
    return ((string) ($row['status'] ?? '') === 'paused') && ((int) $row['next_charge_at'] <= pg_subscription_renewal_day_end(($now === null) ? time() : (int) $now));
}

/* ---------------------------------------------------------------------------
   Writing it
   --------------------------------------------------------------------------- */

/**
 * The database behind pg_subscription_change_set().
 *
 * @return array
 */
function pg_subscription_change_io()
{
    return array(
        'read' => function ($id) {
            $row = db_item("SELECT s.*, " . pg_subscription_change_facts_sql() . "
                FROM subscriptions AS s
                LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
                WHERE s.id = '" . (int) $id . "'");

            return is_array($row) ? array('told' => pg_subscription_own_notices($row, pg_subscription_price_notices($id))) + $row : $row;
        },
        'product' => function ($row, $product_id) {
            return pg_subscription_change_products($row, $product_id)[(int) $product_id] ?? null;
        },
        'quote' => 'pg_subscription_change_quote',
        'write' => 'pg_subscription_change_write',
        'event' => function ($id, $amount, $detail) {
            return pg_subscription_event_write($id, 'changed', 0, $amount, '', $detail);
        },
        'notice' => function ($id, $amount, $detail) {
            return pg_subscription_event_write($id, 'price_notice', 0, $amount, '', $detail);
        },
        'mail' => 'pg_subscription_mail_send',
        'mails' => 'pg_subscription_change_mails',
    ) + array_intersect_key(pg_subscription_customer_io(), array('lock' => 1, 'unlock' => 1, 'together' => 1));
}

/**
 * Changes a subscription from its next charge on. Everything is checked and
 * priced again under the renewal's lock, and only what was shown is written:
 * another change, a price told or a renewal meanwhile refuses it.
 *
 * @param int        $id
 * @param int|null   $user_id the signed-in customer; null where the caller
 *                            checks the right to the subscription
 * @param array      $asked   product_id, quantity and answers
 *                            (pg_subscription_line_answers()), null to leave
 *                            the answers as they are
 * @param array      $shown   amount (minor units), day (Y-m-d of the next
 *                            charge) and state
 *                            (pg_subscription_change_state()) the change was
 *                            agreed to with
 * @param string     $who     for the history: customer, or who of the shop,
 *                            whose dearer goods are told first
 * @param array|null $io      stand-ins for tests; null for the database
 * @param int|null   $now     null is the current time
 * @return array result: done, or a code of
 *               pg_subscription_change_refusal_text(); amount: what is
 *               charged from the next charge on; product: the chosen one
 */
function pg_subscription_change_set($id, $user_id, array $asked, array $shown, $who, $io = null, $now = null)
{
    $id = (int) $id;
    $now = ($now === null) ? time() : (int) $now;
    $product = null;
    $refused = function ($code) use (&$product) {
        return array('result' => $code, 'amount' => 0, 'product' => $product);
    };

    if ($io === null) {
        if (!pg_subscriptions_ready() || !pg_subscription_line_ready()) {
            return $refused('not_found');
        }

        $io = pg_subscription_change_io();
    }

    if (!call_user_func($io['lock'], $id, 10)) {
        return $refused('busy');
    }

    try {
        // Read inside the lock: a renewal, a skip or another change made
        // since the page was drawn has moved the day or the amount.
        $row = call_user_func($io['read'], $id);

        if (!is_array($row) || (($user_id !== null) && (((int) $user_id <= 0) || ((int) $row['user_id'] !== (int) $user_id)))) {
            return $refused('not_found');
        }

        $code = pg_subscription_change_refusal($row, $now);

        if ($code !== '') {
            return $refused($code);
        }

        $product_id = (int) $asked['product_id'];
        $quantity = (int) $asked['quantity'];
        $product = call_user_func($io['product'], $row, $product_id);
        $code = pg_subscription_change_line_refusal($row, $product, $quantity);

        if ($code !== '') {
            return $refused($code);
        }

        $answers = $asked['answers'] ?? null;
        $same = pg_subscription_change_is_same($row, $product_id, $quantity);
        $quote = $same ? array('amount' => (int) $row['amount']) : call_user_func($io['quote'], $row, $product_id, $quantity);

        if (!is_array($quote)) {
            return $refused('gone');
        }

        $effect = pg_subscription_change_effect($row, (int) $quote['amount'], $who !== 'customer', $now, $same);

        if (((int) $quote['amount'] !== (int) ($shown['amount'] ?? 0)) || (date('Y-m-d', (int) $row['next_charge_at']) !== (string) ($shown['day'] ?? ''))
            || !hash_equals(pg_subscription_change_state($row, $effect), (string) ($shown['state'] ?? ''))) {
            return $refused('amount');
        }

        if ($same && (($answers === null) || ($answers === pg_subscription_line_answers($row['line_answers'] ?? null)))) {
            return $refused('same');
        }

        if ($answers === null) {
            // The first line's answers belong to the first line's product.
            $answers = ((int) $row['change_product_id'] === $product_id) ? pg_subscription_line_answers($row['line_answers'] ?? null) : array();
        }

        $fields = array('line_answers' => ($answers === null) ? null : json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if ($fields['line_answers'] === false) {
            return $refused('gone');
        }

        if (!$same) {
            $fields += array('product_id' => $product_id, 'quantity' => $quantity, 'amount' => $effect['charged']);
        }

        $written = pg_subscription_together($io, function () use ($io, $id, $row, $fields, $now, $same, $effect, $quote, $who, $quantity, $product_id) {
            if (!call_user_func($io['write'], $row, $fields, $now)) {
                return null;
            }

            $event_id = (int) call_user_func($io['event'], $id, $same ? 0 : $effect['charged'], pg_subscription_change_detail(date('Y-m-d', $now), $quote['today'] ?? null, $who,
                $same ? '' : (int) $row['change_quantity'] . ' × #' . (int) $row['change_product_id'] . ' → ' . $quantity . ' × #' . $product_id, $same ? '' : $effect['holds']));

            $notice_id = 0;

            // The change's own event has settled every notice before it: what the
            // customer was told and keeps is written again behind it, then the
            // new amount, told as every price rise is. Each stands on its day
            // whatever the price does after it.
            foreach ($same ? array() : $effect['steps'] as $step) {
                call_user_func($io['notice'], $id, $step['amount'], pg_subscription_notice_detail($step['date'], $step['reason'] ?? '', $quote['today'] ?? null) . '; stands');
            }

            if (!$same && ($effect['from'] > 0)) {
                $notice_id = (int) call_user_func($io['notice'], $id, $effect['amount'], pg_subscription_notice_detail(date('Y-m-d', $effect['from']), $effect['reason'], $quote['today'] ?? null) . '; stands');
            }

            return array($event_id, $notice_id);
        });

        if ($written === null) {
            return $refused('busy');
        }

        list($event_id, $notice_id) = $written;
    } finally {
        call_user_func($io['unlock'], $id);
    }

    // With the lock let go: a mail never holds up a renewal.
    // One mail tells both; the price mail stands in where the shop sends none
    // about a change, as a rise is never left untold.
    $by_price = ($notice_id > 0) && !call_user_func($io['mails']);
    call_user_func($io['mail'], $id, $by_price ? $notice_id : $event_id, $by_price ? 'price_notice' : 'changed', (string) $row['status'], (string) $row['status']);

    // No mail tells of the change then, but a flow may wait for it.
    if ($by_price) {
        call_user_func($io['mail'], $id, $event_id, 'changed', (string) $row['status'], (string) $row['status']);
    }

    return array('result' => 'done', 'amount' => (int) $quote['amount'], 'product' => $product, 'effect' => $effect);
}

/**
 * The price changes a customer was told and that no charge has taken yet, as
 * far as a payment is left for them. Pure.
 *
 * @param array $row the row with its facts and told, the notices it can be
 *                   charged by (pg_subscription_price_notices())
 * @param int   $now
 * @return array list by date (pg_subscription_price_changes())
 */
function pg_subscription_change_told($row, $now)
{
    return array_values(array_filter(
        pg_subscription_price_changes($row['amount'] ?? 0, (array) ($row['told'] ?? array()), date('Y-m-d', (int) $now)),
        function ($change) use ($row) {
            return pg_subscription_price_reached($row, $row, (int) strtotime($change['date']));
        }
    ));
}

/**
 * What a change of the goods does to the amount. The customer agrees to the
 * new amount by saving, so it is charged from the next charge on. The shop
 * cannot agree for the customer: goods that cost more go out at once, the new
 * amount is told and waits as every price rise does; an equal or a lower one
 * counts at once. An amount the customer was told before stands on its own
 * day, a rise and a decrease alike, unless the new amount is lower; the new
 * one begins a charge after it. The answers alone move no amount: what was
 * told is said as it is.
 *
 * @param array    $row     the row with its facts and told, before the change
 * @param int      $amount  the new amount, pg_subscription_change_quote()
 * @param bool     $by_shop
 * @param int|null $now     null is the current time
 * @param bool     $same    the answers alone change
 * @return array amount (the new one), charged (what the row holds from now
 *               on), until (what the charges take before the first later
 *               amount), from (when a waiting amount begins, 0 for none
 *               waiting), reason (why, when it was told before), steps (the
 *               told amounts that stand before it: amount, date and
 *               reason), ends (true when the last payment comes before a
 *               rise could begin, so the amount stays) and holds (Y-m-d of
 *               the next charge when it is said to take charged, so no later
 *               rise begins on it; '' otherwise)
 */
function pg_subscription_change_effect($row, $amount, $by_shop, $now = null, $same = false)
{
    $now = ($now === null) ? time() : (int) $now;
    $amount = (int) $amount;
    $charged = (int) ($row['amount'] ?? 0);
    $effect = array('amount' => $amount, 'charged' => $amount, 'until' => $amount, 'from' => 0, 'reason' => '', 'steps' => array(), 'ends' => false, 'holds' => '');
    $today = date('Y-m-d', $now);
    $next = max(date('Y-m-d', (int) $row['next_charge_at']), $today);

    if (!$by_shop && !$same) {
        $effect['holds'] = ($next > $today) ? $next : '';

        return $effect;
    }

    $due = null;
    $steps = array();

    foreach (pg_subscription_change_told($row, $now) as $change) {
        $change['amount'] = $same ? $change['amount'] : min($change['amount'], $amount);

        // The charge it was told for was skipped: the next one takes it, and
        // it is told for that day, or a later rise would begin on it.
        if (!$same && ($next > $today) && ($change['date'] < $next)) {
            $change['date'] = $next;
        }

        if ($change['date'] <= $next) {
            $due = $change;
        } else {
            $steps[] = $change;
        }
    }

    $charged = $same ? $charged : min($charged, $amount);
    $held = max($due['date'] ?? '', pg_subscription_price_decrease_until($row['amount'] ?? 0, (array) ($row['told'] ?? array()), $amount, $today));

    // Told last to stay as it is: no change of the amount, and still said for
    // that day.
    $open = pg_subscription_price_open_notices($row['amount'] ?? 0, (array) ($row['told'] ?? array()), $today);
    $said = $open ? end($open) : null;

    if ($said && ($said['amount'] < $amount)) {
        $held = max($held, $said['detail'], $next);
    }

    // Less than now is what the row holds at once; more waits for its day,
    // as the next charge may be moved before it.
    if ($due && !$same && ($due['amount'] <= $charged)) {
        $charged = $due['amount'];
        $due = null;
    }

    $before = $charged;
    $kept = array();

    foreach (array_merge($due ? array($due) : array(), $steps) as $step) {
        if ($step['amount'] !== $before) {
            $kept[] = $step;
            $before = $step['amount'];
            $held = max($held, $step['date']);
        }
    }

    $effect['charged'] = $charged;
    $last = $kept ? end($kept) : null;

    if ($last && ($same || ($last['amount'] === $amount))) {
        // Told before, so it needs no other notice.
        array_pop($kept);
        $effect = array('amount' => $last['amount'], 'from' => (int) strtotime($last['date']), 'reason' => $last['reason'] ?? '') + $effect;
    } elseif (!$same && ($before < $amount)) {
        $from = pg_subscription_price_effective_at($row, $row, $now);

        if (($from > 0) && ($held >= date('Y-m-d', $from))) {
            $from = pg_subscription_price_series_after($row, $row, strtotime($held . ' 23:59:59'));
        }

        $effect['ends'] = ($from <= 0) || !pg_subscription_price_reached($row, $row, $from);
        $effect['from'] = $effect['ends'] ? 0 : $from;
    }

    $effect['until'] = $charged;

    // One that begins with the next charge is what that one takes.
    if ($kept && ($kept[0]['date'] <= $next)) {
        $effect['until'] = $kept[0]['amount'];
    } elseif (!$same && ($next > $today) && (($effect['from'] <= 0) || (date('Y-m-d', $effect['from']) > $next))) {
        $effect['holds'] = $next;
    }

    $effect['steps'] = $kept;

    return $effect;
}

/**
 * A mark of everything a change was looked at with: the goods, their answers,
 * the amount, what the customer was told, the day of the next charge, and
 * what the change was said to do. Pure.
 *
 * @param array      $row    the row with its facts and told
 * @param array|null $effect pg_subscription_change_effect(); null for the
 *                           subscription alone
 * @return string
 */
function pg_subscription_change_state($row, $effect = null)
{
    if ($effect !== null) {
        $effect['from'] = ($effect['from'] > 0) ? date('Y-m-d', $effect['from']) : '';
        ksort($effect);
    }

    return substr(hash('sha256', serialize(array(
        (int) $row['change_product_id'], (int) $row['change_quantity'], (string) ($row['line_answers'] ?? ''), (int) $row['amount'],
        array_map(function ($notice) {
            return array((int) $notice['amount'], (string) $notice['detail']);
        }, (array) ($row['told'] ?? array())),
        date('Y-m-d', (int) $row['next_charge_at']), $effect,
    ))), 0, 24);
}

/**
 * Whether the shop sends a mail about a change: a campaign profile, or a live
 * flow that mails the customer.
 *
 * @return bool
 */
function pg_subscription_change_mails()
{
    return pg_subscription_told_by_mail('subscription_updated', 'subscription.updated');
}

/**
 * The price fields of the mail about a change: the amount that waits, when
 * the shop changed to goods that cost more. Its sentence goes to the end of
 * a text that does not name it, so no customer misses a rise.
 *
 * @param array  $row   the subscriptions row after the change, with its
 *                      facts, told and vat_id
 * @param string $moved Y-m-d, the day told before when the shop took a
 *                      skip back
 * @return array fields of a campaign profile
 */
function pg_subscription_change_mail_fields($row, $moved = '')
{
    $told = pg_subscription_change_told($row, time());
    $last = $told ? end($told) : null;
    $fields = pg_subscription_price_mail_fields($row, $last ? array('amount' => $last['amount'], 'detail' => $last['date']) : null);

    // Each day a told amount begins on: one kept from before stands before
    // the new one.
    foreach ($told as $change) {
        $fields[2]['data'] = trim($fields[2]['data'] . ' ' . lang(array(
            'string' => 'New amount from {var:1}: {var:2}',
            'vars'   => array(prepare_form_data_for_output($change['date'], 'date'), trim(pg_money_figure($change['amount'] / 100, (string) $row['currency']) . ' ' . (string) $row['currency'])),
        )) . '. ' . pg_subscription_notice_reason_text($change['reason'] ?? '', $row['vat_id'] ?? ''));
    }

    if ((string) $moved !== '') {
        $fields[2]['data'] = trim(pg_subscription_skip_moved_text($row, $moved) . ' ' . $fields[2]['data']);
    }

    return $fields;
}

/**
 * What the next charge of a subscription takes: its amount, or the one told
 * for a day not after it. Pure but for the clock.
 *
 * @param array $row the subscriptions row as it stands, with its facts and
 *                   told
 * @return int minor units
 */
function pg_subscription_change_due($row)
{
    $amount = (int) $row['amount'];

    foreach (pg_subscription_change_told($row, time()) as $change) {
        $amount = ($change['date'] <= date('Y-m-d', (int) $row['next_charge_at'])) ? $change['amount'] : $amount;
    }

    return $amount;
}

/**
 * Writes a change while the row still holds what it was read with.
 *
 * @param array $row    the row as read
 * @param array $fields column => value
 * @param int   $now
 * @return bool false when the row moved meanwhile
 */
function pg_subscription_change_write($row, array $fields, $now)
{
    $sets = array();
    $params = array();

    foreach (array('updated_at' => (int) $now) + $fields as $column => $value) {
        // db_q() binds no null.
        $sets[] = $column . ' = ' . (($value === null) ? 'NULL' : '?');

        if ($value !== null) {
            $params[] = $value;
        }
    }

    foreach (array('id', 'status', 'next_charge_at', 'amount', 'product_id') as $column) {
        $params[] = $row[$column];
    }

    return (bool) db_q("UPDATE subscriptions SET " . implode(', ', $sets) . "
        WHERE (id = ?) AND (status = ?) AND (next_charge_at = ?) AND (amount = ?) AND (product_id = ?)
            AND (quantity <=> " . (isset($row['quantity']) ? (int) $row['quantity'] : 'NULL') . ")", $params)
        && (mysqli_affected_rows(db::$con) > 0);
}

/**
 * The detail of a 'changed' event: a price notice's (the day, why the tax is
 * taken or not, and in another currency than the store's the net price), so
 * the price functions read the change as the last thing agreed to; then who
 * made it and the lines before and after. Pure.
 *
 * @param string     $day   Y-m-d
 * @param array|null $today pg_subscription_price_today(), null for a change of
 *                          the answers alone
 * @param string     $who
 * @param string     $lines '' for a change of the answers alone
 * @param string     $holds the day its amount is held for, Y-m-d, '' for none
 *                          (pg_subscription_change_effect())
 * @return string
 */
function pg_subscription_change_detail($day, $today, $who, $lines, $holds = '')
{
    $state = $today['vat'] ?? ($today['exemption'] ?? null);
    $reason = '';

    if (is_array($state) && ((string) $state['status'] === 'ended')
        && (pg_decimal_units($today['free_rate'], 3) !== pg_decimal_units($today['taxed_rate'], 3))) {
        $reason = empty($state['exemption']) ? 'vat_ended' : 'exemption_ended';
    }

    $holds = ($holds !== '') ? '; holds ' . $holds : '';

    return mb_substr(pg_subscription_notice_detail($day, $reason, $today) . '; ' . mb_substr(str_replace('; ', ', ', (string) $who), 0, 150) . (($lines !== '') ? '; ' . $lines : ''), 0, 255 - strlen($holds)) . $holds;
}

/**
 * Who made a change and what it was, from its event's detail. Pure.
 *
 * @param string $kind   subscription_events.kind
 * @param string $detail
 * @return array|null who and lines ('' for the answers alone); null for
 *                    another event
 */
function pg_subscription_change_detail_parts($kind, $detail)
{
    // The day it holds is for the price functions.
    $parts = explode('; ', (string) preg_replace('/; holds [0-9-]{10}$/', '', (string) $detail), 3);

    return (((string) $kind === 'changed') && isset($parts[1])) ? array('who' => $parts[1], 'lines' => $parts[2] ?? '') : null;
}
