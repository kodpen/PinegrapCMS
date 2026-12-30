<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What submit_order() asks of an order before its payment, for a door that has
 * no page of its own too. An error or a notice on the form sends the order
 * back; nothing here redirects or reads the request. The functions they call
 * read the order from the visitor's session, so $order_id is that order.
 *
 * Asked in this order, as what one changes the next finds: the lines, the
 * total (by the caller) and what the cards give, the minimum, the page's own
 * code, the offers and the customer's maximum, the stock.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The hidden field in which a checkout page tells what its gift cards and
 * store credit give, as its totals show it. Kept in the session too, for a
 * page whose form does not post it (a custom layout's own form), and on the
 * form, so a page drawn again does not post what it showed before.
 *
 * @param int   $order_id
 * @param float $cents  in the order's currency
 * @param liveform|null $liveform
 * @return string
 */
function pg_checkout_cards_shown_field($order_id, $cents, $liveform = null)
{
    $cents = (int) round($cents);
    $_SESSION['ecommerce']['gift_card_discount_shown'] = array('order_id' => (int) $order_id, 'cents' => $cents);

    $amount = number_format($cents / 100, 2, '.', '');

    if ($liveform) {
        $liveform->assign_field_value('gift_card_discount_shown', $amount);
    }

    return '<input type="hidden" name="gift_card_discount_shown" value="' . $amount . '">';
}

/**
 * What the gift cards and store credit gave on the page the shopper saw.
 * Pure.
 *
 * @param mixed      $posted    the page's field
 * @param array|null $kept      what the server drew last: order_id, cents
 * @param int        $order_id
 * @return int|null  null when neither tells
 */
function pg_checkout_cards_shown_read($posted, $kept, $order_id)
{
    if (is_string($posted) && preg_match('/^\d{1,12}(\.\d+)?$/D', $posted)) {
        return (int) round((float) $posted * 100);
    }

    return (is_array($kept) && ((int) ($kept['order_id'] ?? 0) === (int) $order_id)) ? (int) ($kept['cents'] ?? 0) : null;
}

/**
 * Whether the cards would give more than the page showed. Pure.
 *
 * @param float    $cents
 * @param int|null $shown  pg_checkout_cards_shown_read()
 * @return bool
 */
function pg_checkout_cards_over_shown($cents, $shown)
{
    return ($shown !== null) && ((int) round($cents) > $shown);
}

/**
 * Sends the order back when its gift cards and store credit have to give more
 * than the page showed: the total due stays the same while they cover it, so
 * it does not tell. What the page posted only decides whether to ask again.
 *
 * @param int      $order_id
 * @param float    $cents           what they give now
 * @param mixed    $posted          the page's gift_card_discount_shown
 * @param liveform $liveform
 * @param string   $reference_code  for the log
 * @return void
 */
function pg_checkout_cards_check($order_id, $cents, $posted, $liveform, $reference_code)
{
    $shown = pg_checkout_cards_shown_read($posted, $_SESSION['ecommerce']['gift_card_discount_shown'] ?? null, $order_id);

    if (!pg_checkout_cards_over_shown($cents, $shown)) {
        return;
    }

    // The page the shopper goes back to shows the new figure; one that draws
    // its own totals tells it nowhere, so it is taken as shown from here on.
    pg_checkout_cards_shown_field($order_id, $cents);

    $liveform->mark_error('total', lang('Sorry, the order was not accepted, because the total has changed. Can you please review the new total and submit the order again? This might happen if a cost has changed since you last reviewed the order.'));
    log_activity(pg_log_lang(array(
        'string' => 'Order (id: {var:1}, reference code: {var:2}) was not accepted because its gift cards and store credit had to give more ({var:3}) than the page showed the customer ({var:4}), for example when the tax came in with the address. The customer was asked to review the new total and submit the order again.',
        'vars' => array($order_id, $reference_code, pg_order_log_money($cents), pg_order_log_money($shown))
    )));
}

/**
 * Checks the lines of an order: takes off or lowers what can not be bought any
 * more, puts a required product in, and tells it on the form.
 *
 * @param int      $order_id
 * @param array    $products  the order's lines with their products, as submit_order() reads them
 * @param liveform $liveform
 * @param bool     $returned  back from a payment: only what changes no line is asked
 * @return void
 */
function pg_order_lines_check($order_id, array $products, $liveform, $returned = false)
{
    // Lines of products that have been deleted or disabled are taken off here, as the submit
    // does not run update_order_item_prices(), which takes them off elsewhere.
    // Not on a payment's return: the payment may already be taken, and an order whose line went
    // here was completed neither by the return nor by the payment service's own message, whose
    // lines have to sum to what was paid. The order is completed as it was submitted.
    foreach ($returned ? array() : $products as $product) {
        // If the product for this order item has been deleted or is disabled
        // then remove order item and add error.
        if (
            ($product['id'] == '')
            || ($product['enabled'] == 0)
        ) {
            remove_order_item($product['order_item_id']);

            // prepare product description for notice
            $product_description = '';

            // if there is a name, then add it to the description
            if ($product['product_name'] != '') {
                $product_description .= $product['product_name'];
            }

            // if there is a short description, then add it to the description
            if ($product['short_description'] != '') {
                // if the description is not blank, then add separator
                if ($product_description != '') {
                    $product_description .= ' - ';
                }

                $product_description .= pg_tr_data_text($product['short_description']);
            }

            // if the description is blank, then set default description
            if ($product_description == '') {
                $product_description = lang('an item');
            }

            $liveform->add_notice(lang(array('string'=>'We are sorry, {var:1} has been removed from your order because it is not currently available.','vars'=>array(h($product_description)))));
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    // A page left open while the shop moved to another base currency: the cart is priced again
    // and the customer sees the new amounts before a payment is asked. The server decides, from
    // the base the cart was last priced in, never from the total the page posts.
    if (!$returned && pg_base_move_cart_confirm((int) $order_id)) {
        $liveform->add_notice(lang('The shop\'s currency has changed, so the amounts of your order were updated. Please review the new total and submit the order again.'));
    }

    // The same for a page left open while the shop turned "Prices include tax": the total moved, a
    // lower one too, which the caller's check of the total lets pass.
    foreach ($returned ? array() : pg_cart_tax_rule_notices((int) $order_id) as $tax_rule_notice) {
        $liveform->add_notice($tax_rule_notice);
    }

    // Check min and max quantity requirements for products.
    if (!$returned) {
        check_quantity($liveform);
    }

    // A gift card line over its unit limit (a cart filled before the limit)
    // would be charged for cards it never issues: the order waits until the
    // quantity is lowered.
    if (pg_order_gift_card_lines_over_limit($order_id) > 0) {
        $liveform->mark_error('', pg_gift_card_line_quantity_error());
    }

    // Check that every line is still in stock and that the dates of its events still have places.
    // Not on a payment's return: a line taken off or lowered here would leave the order paid and
    // never placed. What the stock or a date no longer covers is told to the team when the order
    // is completed (pg_stock_oversold_warn()).
    if (!$returned) {
        check_inventory($liveform);
        check_reservations($liveform);
    }

    if (!$returned) {
        // A cart filled before the limit of one product form a piece: the order waits until the
        // buyer lowers the quantity, so what was typed for each piece stays. Asked last, as a
        // smaller maximum or stock has lowered the line above.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
        foreach (pg_product_form_lines_over_limit($order_id) as $over_line_id => $over_line_error) {
            $liveform->mark_error('quantity[' . $over_line_id . ']', h($over_line_error));
        }

        // A line, or a part of its set, without a required answer of its product form: one put into
        // the cart since the cart's Checkout asked, a cart that came back, a field made required or a
        // part put into the set since. The answers of a part taken out of the set go first.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
        pg_bundle_part_answers_gone_drop($order_id);
        foreach (pg_product_form_missing_told($order_id) as $form_field_name => $form_field_error) {
            if (!$liveform->check_field_error($form_field_name)) {
                $liveform->mark_error($form_field_name, $form_field_error);
            }
        }
    }

    // loop through all order items in order to determine if all required products are in order;
    // a line the checks above took off requires nothing
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');
    $lines_in_order = array_map('intval', (array) db_values("SELECT id FROM order_items WHERE order_id = '" . (int) $order_id . "'" . pg_order_item_active_sql()));
    foreach ($returned ? array() : $products as $product) {
        if (!in_array((int) $product['order_item_id'], $lines_in_order, true)) {
            continue;
        }
        // if product has a required product, then make sure required product is in cart
        if ($product['required_product']) {
            // if required product is not in cart, add product to cart and add notice, so user knows that required product was added to cart
            if (!isset(pg_required_products_held($order_id)[(int) $product['required_product']])) {
                // get information about required product
                $query = "SELECT name, short_description FROM products WHERE id = ?";
                $result = db_q($query, array((string) $product['required_product'])) or output_error('Query failed.');
                $required_product = (array) mysqli_fetch_assoc($result);

                // add required product to cart; one that cannot be bought now
                // holds the order, which was sent back for ever with the
                // notice that it had been added
                if (!pg_required_product_add($product['required_product'], $product['order_item_id'])) {
                    $liveform->mark_error('required_product', pg_required_product_error(($product['short_description'] != '') ? $product['short_description'] : $product['product_name']));
                    continue;
                }

                $liveform->add_notice(pg_required_product_notice($product, $required_product));
            }
        }
    }

    /* begin: check that there are no free order items alone in a ship to */

    // products.short_description is the name the shopper sees; order_items.product_name
    // carries the item code, which means nothing to them in a warning.
    foreach (pg_cart_free_lines_alone($order_id) as $free_line) {
        // a recipient that collects the goods has no carriage to pay
        if (pg_stock_pickup_free_lines_alone($free_line['ship_to_id'])) {
            continue;
        }
        $liveform->mark_error('free_order_item_error', lang(array('string' => '{var:1} is a free item that you have requested to ship with no non-free items. Free items must be shipped with at least one non-free item. You may update your order so that the item is shipped with at least one non-free item or you may remove the item.', 'vars' => array(h(pg_tr_data_text($free_line['short_description'] != '' ? $free_line['short_description'] : $free_line['product_name']))))));
        break;
    }

    /* end: check that there are no free order items alone in a ship to */
}

/**
 * Checks the order against the minimum of the customer's contact groups.
 *
 * @param int      $order_id
 * @param liveform $liveform
 * @param bool     $returned  back from a payment: worked out and not refused
 * @return array  pg_minimum_order_check()
 */
function pg_order_minimum_check($order_id, $liveform, $returned = false)
{
    // A signed-in customer's contact groups may set a minimum order value
    // (includes/fn/minimum_order.php): the goods in the cart's minor units.
    // A payment's return is not refused here: the cart was checked when it
    // was sent to the payment and the payment may already be taken.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');
    $minimum_order = pg_minimum_order_check(pg_minimum_order_customer(), (int) round((float) get_order_subtotal()), 1.0);

    if (!$minimum_order['ok'] && !$returned) {
        $liveform->mark_error('minimum_order', $minimum_order['message']);
        log_activity(pg_log_lang(array(
            'string' => 'Order (id: {var:1}) was not accepted because it is below the minimum order value of the customer\'s contact group ({var:2}).',
            'vars' => array($order_id, pg_order_log_money($minimum_order['minimum'])),
        )));
    }

    return $minimum_order;
}

/**
 * Why an order of these amounts is refused: more than pg_order_amount_max().
 * The session is not strict, so a larger amount would be kept as its column's
 * top figure in the order, its payment, its refund or its invoice, or be
 * rounded by whoever reads it, without a word.
 *
 * @param array    $amounts minor units of the base currency
 * @param int|null $most    the largest amount taken, null for the shop's own
 * @return string  '' when an order holds them
 */
function pg_order_total_refusal(array $amounts, $most = null)
{
    // Every column holds this much: the database is not asked.
    if (!$amounts || !pg_product_price_too_large(max($amounts))) {
        return '';
    }

    $most = ($most === null) ? pg_order_amount_max() : (int) $most;

    if ((float) max($amounts) <= $most) {
        return '';
    }

    return lang(array(
        'string' => 'The total is more than one order can hold (at most {var:1}). Lower a quantity or split it into more than one order.',
        'vars' => array(pg_money_text($most / 100, defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : ''))));
}

/**
 * Checks what other orders may have used up: the offers' limits and a product's
 * maximum per customer.
 *
 * @param int      $order_id
 * @param liveform $liveform
 * @return array  pg_order_offer_use_check(), pg_customer_quantity_check_order()
 */
function pg_order_uses_check($order_id, $liveform)
{
    // The offers the order uses are asked again before the payment: the cart
    // worked their discount out earlier, and an offer may have ended or
    // reached its usage limit since. The limited ones stay locked until the
    // request ends, so a second checkout using the last use waits for this
    // one and then finds the limit reached. A payment's return is not asked
    // again: the payment may already be taken.
    $offer_use = pg_order_offer_use_check((int) $order_id);

    if ($offer_use == 'changed') {
        $liveform->add_notice(lang('An offer on your order has ended or reached its usage limit, so it was removed and the total has changed. Please review the new total and submit the order again.'));
    } elseif ($offer_use == 'busy') {
        $liveform->add_notice(lang('Another order is using the same offer right now. Please submit the order again in a moment.'));
    }

    // A product whose maximum counts the customer's earlier orders: the
    // billing address is known here, so a guest's are counted too. An
    // order of the same customer placed at this moment is waited for.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');
    $customer_quantity = pg_customer_quantity_check_order((int) $order_id);

    foreach ($customer_quantity['over'] as $index => $over) {
        $liveform->mark_error('customer_quantity_' . $index, h($over['sentence'] . ' ' . lang('Please lower the quantity or take the product out of your order.')));
    }

    if ($customer_quantity['state'] == 'busy') {
        $liveform->mark_error('customer_quantity', lang('Another order of the same customer is being completed right now. Please submit the order again in a moment.'));
    }

    return array($offer_use, $customer_quantity);
}

/**
 * Holds the units the order needs. When they are not free, the lines are cut
 * to what is there and priced again, and the form carries a notice.
 *
 * @param int      $order_id
 * @param liveform $liveform
 * @return array  pg_stock_hold_place(): placed, product_id
 */
function pg_order_stock_hold_check($order_id, $liveform)
{
    $stock_hold = pg_stock_hold_place($order_id);

    if ($stock_hold['placed']) {
        return $stock_hold;
    }

    check_inventory($liveform);
    update_order_item_prices();
    apply_offers_to_cart();

    if ($liveform->check_form_notices() == FALSE) {
        $liveform->add_notice(lang('We\'re sorry, the availability of an item in your order could not be confirmed. Please review your order and submit it again.'));
    }

    log_activity(pg_log_lang(array(
        'string' => 'Order (id: {var:1}) was sent back before payment because the stock of product {var:2} could not be held for it.',
        'vars' => array($order_id, (int) $stock_hold['product_id']),
    )));

    return $stock_hold;
}
