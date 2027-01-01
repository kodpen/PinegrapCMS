<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - turning an order into an invoice.
 *
 * The hard part is not copying the lines. It is that an order keeps four
 * figures on its header that are not lines at all:
 *
 *   shipping           a line on the invoice, for the amount charged; taxed
 *                      at the rate of the goods, the tax inside that amount,
 *                      unless the store leaves it untaxed (erp_order_charge_lines)
 *   surcharge          the same
 *   installment_charges the card's installment charge (taksit farkı), already
 *                      in orders.total: the same, a line of its own
 *   discount           NOT a line - spread across the lines it discounted
 *   gift_card_discount not a reduction of the sale at all: it is a payment,
 *                      so it leaves the invoice alone and settles it instead
 *
 * The discount is the awkward one. submit_order.php takes it off the tax at
 * header level while order_items keeps its undiscounted tax, so copying lines
 * across as they stand bills the customer for more than they paid. It is spread
 * over the lines in proportion to their totals, donations aside, and the parts
 * add up to the figure on the order exactly (erp_allocate).
 *
 * Tax is carried over from the order rather than recomputed, except on a
 * discounted order, where the base itself moved and the tax is taken again per
 * rate on what is left (erp_rate_vat(), as the checkout takes it). The sum is
 * then tied back to the tax on the order's own header, because that header is
 * the document the customer actually paid against. A charge's tax is taken
 * with the goods of its rate, on their sum (erp_order_charge_lines()).
 *
 * The rate printed on a line is the legal rate the line was charged at, not
 * the ratio of two rounded kurus figures: 361 / 2008 reads as 17.978%, and an
 * e-document with that on it is wrong even though the amounts are right. The
 * checkout keeps it on the line (order_items.tax_rate); for a line placed
 * before that it is recovered (erp_line_tax_rate).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_line_event.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/books_start.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/charges_untaxed.php');

/**
 * The order statuses that are a finished sale and can be invoiced.
 *
 * 'exported' is a complete order that has since been exported (to an
 * accounting file, to Paraşüt); it is still the same sale, and the rest of
 * the software counts both as one (reports, offers, the customer's account).
 *
 * @return string[]
 */
function erp_order_billable_statuses()
{
    return array('complete', 'exported');
}

/**
 * The same list as a SQL condition.
 *
 * @param string $column
 * @return string
 */
function erp_order_billable_sql($column = 'orders.status')
{
    return $column . " IN ('" . implode("', '", erp_order_billable_statuses()) . "')";
}

/**
 * Has this order already been invoiced?
 *
 * One sales invoice per order, checked here rather than with a unique key: the
 * same order can carry several credit notes, so the constraint cannot sit on
 * (order_id) and MySQL has no partial index to put it on (order_id) where the
 * type is 'invoice'.
 *
 * @param int $order_id
 * @return int  Invoice id, or 0
 */
function erp_invoice_for_order($order_id)
{
    return erp_invoice_of_order($order_id);
}

/**
 * The order's lines the checkout charged when the order was placed.
 *
 * A recurring line that starts after the order day is not charged with the
 * order - its first payment is taken on its start date - and on the
 * ClearCommerce gateway no recurring line is, since the gateway bills them
 * itself: the rule submit_order.php totals the order by
 * (pg_order_line_charged_today()). orders.total, tax and discount cover the
 * charged lines alone, so the invoice, and a card refund before there is one,
 * carry those lines alone. With the others in, the invoice came to more than
 * the order and was refused, and the discount and the shipping tax were shared
 * with lines nobody had paid for.
 *
 * The day is the order's, not today's: a line that started between the order
 * and the invoice was still no part of what the order charged. The line's own
 * recurring_payment_period says whether it was recurring when ordered (the
 * product may have changed since); its start date was written at checkout,
 * and a line without one starts the product's start days after the order day,
 * as it would have at checkout.
 *
 * @param array     $order          orders row (order_date)
 * @param array     $items          order_items rows joined with the product, product_start
 *                                  being products.start
 * @param bool|null $clearcommerce  The gateway charges recurring lines itself; null reads
 *                                  the store's gateway
 * @return array  The charged rows, in their order, indexed from 0 again
 */
function erp_order_charged_items($order, $items, $clearcommerce = null)
{
    if ($clearcommerce === null) {
        $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD
            && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
    }

    $order_day = date('Y-m-d', (int) ($order['order_date'] ?? time()));
    $charged = array();

    foreach ((array) $items as $item) {
        $recurring = (trim((string) ($item['recurring_payment_period'] ?? '')) !== '');

        if (pg_order_line_charged_today($recurring, (string) ($item['recurring_start_date'] ?? ''),
            (int) ($item['product_start'] ?? 0), $order_day, (bool) $clearcommerce)) {
            $charged[] = $item;
        }
    }

    return $charged;
}

/**
 * Build the invoice lines for an order, header figures included.
 *
 * Returned as plain arrays rather than written, so the caller can show them
 * before anything is saved and so this can be tested without a transaction.
 *
 * The order's invoice asks for $settle_charges: a charge - the shipping, the
 * surcharge, the instalment charge - that leaves the total of a rate one the
 * VAT, taken on the whole, never reaches goes on the invoice the fewest kurus
 * lower that reach it (erp_order_charge_lines()). The checkout keeps what it
 * charges reachable (pg_order_charges_reachable(), the iyzico card's
 * instalment charge); this settles an order placed before that rule and an
 * instalment charge a payment service set itself (Pay with iyzico). The
 * invoice then comes to that much less than the customer paid
 * (totals['charges_left']); the kurus stays with the payment, on the
 * customer's account. A refund of the order's lines leaves it off and gives
 * back what was paid.
 *
 * Where the order's prices hold their tax (orders.prices_include_tax) each
 * line is worked out as it was charged and then written without its tax: the
 * line total, the discount and the tax still come to what the customer paid.
 * The unit price is the line's divided by its quantity, to the hundredth, so
 * the two multiplied can be a little off the line total; the line total holds
 * (erp_line_at_its_price() for a reader that multiplies them). Such a line
 * carries tax_inside, for what a returned part of it gives back
 * (erp_return_build()).
 *
 * @param array     $order           Order row; line_discounts (its entry of pg_order_line_discounts(),
 *                                   array() for none) spares a reader of many orders a query each
 * @param array     $items           order_items rows (saved_for_later already excluded), with
 *                                   product_selection_type (products.selection_type); a document's
 *                                   from erp_order_items_with_events()
 * @param bool|null $charges_taxed   The shipping and the surcharges hold tax; null asks the
 *                                   store (erp_shipping_taxed())
 * @param bool      $settle_charges  Lower a charge that leaves a rate out of reach
 * @return array  ['lines' => array, 'totals' => array]
 */
function erp_order_lines($order, $items, $charges_taxed = null, $settle_charges = false)
{
    $lines = array();
    $sharing = array();
    $include = !empty($order['prices_include_tax']);

    foreach ($items as $index => $item) {
        $quantity = max(1, (int) $item['quantity']);
        $unit_price = (int) $item['price'];
        $line_total = $unit_price * $quantity;
        $tax_total = (int) $item['tax_total'];

        // The rate the line was charged at. The amount itself is carried over,
        // never recomputed; the rate is what a discounted line's tax is taken
        // again at, and what the document prints. The checkout keeps it on the
        // line (order_items.tax_rate, 11.0.59); a line written before that, or
        // by a path that does not set it, has it worked back out.
        $stored_rate = $item['tax_rate'] ?? null;
        $rate = (($stored_rate !== null) && ($stored_rate !== ''))
            ? (float) $stored_rate
            : erp_line_tax_rate(pg_line_amount_without_tax($include, $line_total, $tax_total), $tax_total, $item['product_tax_rate'] ?? null);

        $lines[] = array(
            'product_id' => (int) $item['product_id'],
            'description' => erp_order_line_description($item),
            'quantity' => $quantity,
            'unit_code' => 'C62',
            'unit_price' => $unit_price,
            'discount_amount' => 0,
            'tax_rate' => $rate,
            'tax_total' => $tax_total,
            'line_total' => $line_total,
            // The order line it came from: a bundle's components are copied
            // from it onto the invoice (erp_stock_snapshot_components()).
            'order_item_id' => (int) ($item['id'] ?? 0),
        );

        $sharing[$index] = array(
            'amount' => $line_total,
            'donation' => (($item['product_selection_type'] ?? '') === 'donation'),
            'order_item_id' => (int) ($item['id'] ?? 0),
        );
    }

    // The order discount, spread over the lines that earned it: a donation
    // takes none, but in an order placed before the site began to spare it. A
    // marketplace order's lines take their own.
    $discount = (int) ($order['discount'] ?? 0);
    $money_step = pg_currency_minor_step(pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''));
    $sharing = ($discount > 0) ? pg_order_discount_order_lines($sharing, (int) ($order['id'] ?? 0), $order['line_discounts'] ?? null) : $sharing;
    $weights = ($discount > 0) ? pg_order_discount_weights($sharing) : array();

    if ($include && ($discount > 0) && !empty($weights)) {
        // The tax inside what the discount leaves, as the checkout took it.
        $charged = array();

        foreach ($lines as $index => $line) {
            $charged[$index] = array('rate' => $line['tax_rate'], 'tax' => $line['tax_total']) + $sharing[$index];
        }

        $taxes = pg_order_line_charged_taxes($charged, $discount, (int) ($order['tax'] ?? 0), $money_step, $include);

        foreach (pg_order_discount_shares($discount, $charged, $money_step) as $index => $share) {
            $lines[$index]['discount_amount'] = (int) $share;
            $lines[$index]['tax_total'] = (int) $taxes[$index];
        }
    } elseif (($discount > 0) && !empty($weights)) {
        $shares = erp_allocate($discount, $weights);

        foreach ($shares as $index => $share) {
            $lines[$index]['discount_amount'] = (int) $share;
        }

        // A discount lowers the base the tax is charged on, so the tax is
        // taken again on what is left of the lines rather than reduced by a
        // share of itself: once per rate on the sum of the discounted lines,
        // spread back over them (erp_rate_vat()), the way the checkout takes
        // an order's tax and an e-document provider works it out.
        $taxed = array();

        foreach ($lines as $index => $line) {
            $taxed[$index] = array(
                'net' => $line['line_total'] - $line['discount_amount'],
                'tax_rate' => $line['tax_rate'],
            );
        }

        foreach (erp_rate_vat($taxed)['lines'] as $index => $figures) {
            $lines[$index]['tax_total'] = $figures['vat'];
        }

        // An order in a currency without decimals was charged its tax in
        // whole units (pg_order_charged_tax()), further from the figures
        // above than the tie-back below absorbs. Taken the same way when it
        // then meets the order's tax: an order placed while such a shop still
        // charged hundredths does not, and keeps the figures above. An
        // exchange order takes on a part of the tax already paid, a whole
        // unit away now and then; the lines holding tax take it.
        if ($money_step > 1) {
            $whole = pg_tax_by_rate(array_map(function ($line) {
                return array('amount' => $line['net'], 'rate' => $line['tax_rate']);
            }, $taxed), $money_step);

            $charged_tax = (int) ($order['tax'] ?? 0);
            $holding = array_filter($whole);
            $apart = $charged_tax - array_sum($whole);

            if (($apart !== 0) && $holding && (($charged_tax % $money_step) === 0) && (abs($apart) <= ((count($holding) + 1) * $money_step))
                && (abs($charged_tax - array_sum(array_column($lines, 'tax_total'))) > (count($holding) + 1))) {
                foreach (pg_tax_spread($apart, $holding, $money_step) as $index => $share) {
                    $whole[$index] += $share;
                }
            }

            if (array_sum($whole) === $charged_tax) {
                foreach ($whole as $index => $vat) {
                    $lines[$index]['tax_total'] = $vat;
                }

                // The discount in whole units too, so that a line given back
                // alone comes to a whole amount.
                if (($discount % $money_step) === 0) {
                    foreach (erp_allocate(intdiv($discount, $money_step), $weights) as $index => $share) {
                        $lines[$index]['discount_amount'] = $share * $money_step;
                    }
                }
            }
        }
    }

    // Tie the tax back to the order.
    //
    // The checkout takes an order's tax the way it is taken above: per rate
    // on the lines, and after a discount per rate again on what the discount
    // leaves of them, shared alike (update_order_item_taxes(),
    // pg_order_charged_tax()); the lines then meet the header. An order
    // placed before that had its tax taken line by line and its discount taken
    // off the header's tax (round(tax * discount / subtotal)), which can end a
    // kurus or two away from the figure here. The customer paid the header
    // figure, so that is the one the invoice carries: the difference goes back
    // to the lines holding tax, largest first.
    //
    // Only rounding is absorbed here - at most a kurus per taxed line, a whole
    // yen in yen. A wider gap means the order's own figures disagree with each
    // other, which is for the caller to refuse rather than for this to paper
    // over.
    $taxed = array();
    $line_tax = 0;

    foreach ($lines as $index => $line) {
        $line_tax += $line['tax_total'];
        if ($line['tax_total'] > 0) {
            $taxed[$index] = $line['tax_total'];
        }
    }

    $residual = (int) ($order['tax'] ?? 0) - $line_tax;

    // In a currency without decimals that is a whole unit, while the lines and
    // the header are whole.
    $unit = pg_money_step_kept($money_step, array_merge(array($residual), $taxed));

    if (($residual !== 0) && !empty($taxed) && (abs($residual) <= ((count($taxed) + 1) * $unit))) {
        arsort($taxed);
        $indexes = array_keys($taxed);
        $step = ($residual > 0) ? $unit : -$unit;
        $limit = count($indexes) * 2;

        for ($i = 0; ($residual !== 0) && ($i < $limit); $i++) {
            $lines[$indexes[$i % count($indexes)]]['tax_total'] += $step;
            $residual -= $step;
        }
    }

    // The amounts are what was paid until here; the document's are without tax.
    if ($include) {
        foreach ($lines as $index => $line) {
            $lines[$index] = erp_order_line_without_tax($line, (int) $items[$index]['tax_total']);
        }
    }

    // Shipping and the surcharge are sold, so they are lines, after the goods
    // and after the tie-back above: the order's tax is the goods' tax alone,
    // and the tax these lines carry lies inside the amount charged for them.
    // The installment charge the card payment added is in orders.total as
    // well; without its line the invoice fell short of every installment
    // order and was refused. The document has no column of its own for it,
    // so surcharge_total counts it with the surcharge.
    $charged = array(
        'shipping' => array(lang('Shipping'), (int) ($order['shipping'] ?? 0)),
        'surcharge' => array(lang('Surcharge'), (int) ($order['surcharge'] ?? 0)),
        'installment' => array(lang('Installment Charge'), (int) ($order['installment_charges'] ?? 0)),
    );

    // The shipping of a recipient who pays no tax beside goods that are taxed
    // was charged without it and stands on a line of its own at 0; a gift
    // card or a download beside goods that are sent has no share of it. Goods
    // the discount took whole weigh what they came to before it.
    $by_item = array();
    foreach ($lines as $index => $line) {
        $by_item[$line['order_item_id'] ?: -$index - 1] = array('index' => $index, 'rate' => $line['tax_rate'], 'amount' => $line['line_total'] - $line['discount_amount']);
    }
    if (($charged['shipping'][1] > 0) && (array_sum(array_map('intval', array_column($items, 'ship_to_id'))) > 0) && (($charges_taxed === null) ? erp_shipping_taxed() : $charges_taxed)) {
        foreach (pg_order_shipping_apart((int) ($order['id'] ?? 0), $by_item) as $line) {
            $lines[$line['index']] += array_intersect_key($line, array('apart' => 0, 'unsent' => 0, 'whole' => 0));
        }
    }

    $charges = erp_order_charge_lines($lines, $charged, $charges_taxed, $settle_charges ? array_keys($charged) : array(), $money_step);

    // What of the charges the invoice leaves to the payment.
    $charges_left = 0;
    foreach ($charged as $name => $charge) {
        $charges_left += max(0, (int) $charge[1]);

        foreach ($charges[$name] as $line) {
            $charges_left -= (int) $line['line_total'] + (int) $line['tax_total'];
        }
    }

    foreach ($lines as $index => $line) {
        unset($lines[$index]['apart'], $lines[$index]['unsent'], $lines[$index]['whole']);
    }

    $shipping_lines = $charges['shipping'];
    $surcharge_lines = array_merge($charges['surcharge'], $charges['installment']);

    $shipping = 0;
    foreach ($shipping_lines as $line) {
        $shipping += $line['line_total'];
    }

    $surcharge = 0;
    foreach ($surcharge_lines as $line) {
        $surcharge += $line['line_total'];
    }

    $lines = array_merge($lines, $shipping_lines, $surcharge_lines);

    $subtotal = 0;
    $discount_total = 0;
    $tax_total = 0;

    foreach ($lines as $line) {
        $subtotal += $line['line_total'];
        $discount_total += $line['discount_amount'];
        $tax_total += $line['tax_total'];
    }

    // The shape of the header figures, which erp_invoices stores as they are:
    //
    //   subtotal        the sum of every line's line_total, shipping and
    //                   surcharge lines included - they are sold, so they are
    //                   lines like any other
    //   discount_total  the sum of the lines' discount_amount
    //   tax_total       the sum of the lines' tax_total
    //   grand_total     subtotal - discount_total + tax_total
    //
    // shipping_total and surcharge_total say how much of the subtotal those
    // two lines account for; they are informational and are NOT added again.
    // A reader that sums subtotal + shipping_total + tax_total counts the
    // shipping twice. gift_card_total is not part of the sale at all - it is
    // how part of the grand total was paid: what the cards really gave
    // ($order['gift_card_redeemed'], pg_order_gift_card_redeemed_sql()), never
    // orders.gift_card_discount, which keeps what was asked of a card that
    // failed at checkout; without the figure nothing is settled. charges_left is the part of the
    // charges the invoice leaves to the payment (above): the order's total
    // and gift card come to the grand total plus it.
    $totals = array(
        'subtotal' => $subtotal,
        'discount_total' => $discount_total,
        'shipping_total' => $shipping,
        'surcharge_total' => $surcharge,
        'gift_card_total' => max(0, (int) round((float) ($order['gift_card_redeemed'] ?? 0))),
        'tax_total' => $tax_total,
        'grand_total' => $subtotal - $discount_total + $tax_total,
        'charges_left' => max(0, $charges_left),
    );

    return array('lines' => $lines, 'totals' => $totals);
}

/**
 * A line of an order whose prices hold their tax as its invoice carries it:
 * the amount paid is the line total less the discount plus the tax, before
 * and after. The discount given comes off a price that held tax, so what it
 * took of the tax is no part of the document's discount. Pure.
 *
 * @param array $line  a line of erp_order_lines(), its amounts with their tax,
 *                     tax_total the tax after the discount
 * @param int   $tax   the line's tax before the discount
 * @return array
 */
function erp_order_line_without_tax($line, $tax)
{
    $given = (int) $line['discount_amount'];
    $net = pg_line_amount_without_tax(true, (int) $line['line_total'] - $given, (int) $line['tax_total']);

    // A rate's tax shared over its lines again can move a cent to a line the
    // discount passes by: that line still has no discount.
    $discount = pg_line_amount_without_tax(true, $given, (int) $tax - (int) $line['tax_total']);
    $discount = ($given >= 0) ? max(0, min($given, $discount)) : min(0, max($given, $discount));

    $line['discount_amount'] = $discount;
    $line['line_total'] = $net + $discount;
    $line['unit_price'] = (int) erp_multiply_units($line['line_total'], 1, max(1, (int) $line['quantity']));
    $line['tax_inside'] = 1;

    return $line;
}

/**
 * A line whose quantity times its unit price is not its line total, for a
 * reader that multiplies the two and is told no line total. Any other line,
 * one below zero included, is given back as it is. Pure.
 *
 * - A price finer than a hundredth goes as one piece at the line's total, its
 *   quantity and price kept in one_piece for the text (erp_line_sent_text()):
 *   the reader takes hundredths, and 8,430 at 0.09 less 42.15 would show a
 *   discount nobody gave. The line's own discount stays as it is.
 * - Else the unit price goes a hundredth or so up and the difference as a
 *   discount, so that the reader comes to the line's own amount and keeps its
 *   quantity.
 *
 * @param array $line  quantity, unit_price, unit_price_fine, unit_code,
 *                     line_total, discount_amount
 * @return array
 */
function erp_line_at_its_price($line)
{
    $total = (int) ($line['line_total'] ?? 0);
    $units = (int) erp_decimal_units($line['quantity'] ?? 0, 4);

    if (!isset($line['line_total']) || ($total < 0) || ($units <= 0)
        || ((int) erp_line_total((int) $line['unit_price'], $line['quantity']) === $total)) {
        return $line;
    }

    if (erp_price_fine_of($line, 'unit_price') !== array()) {
        $line['one_piece'] = array('quantity' => $line['quantity'], 'unit_code' => (string) ($line['unit_code'] ?? ''), 'price' => erp_price_exact($line, 'unit_price'));
        $line['quantity'] = 1;
        $line['unit_code'] = 'C62';
        $line['unit_price'] = $total;
        unset($line['unit_price_fine']);

        return $line;
    }

    $price = intdiv($total * 10000 + $units - 1, $units);
    $line['unit_price'] = $price;
    $line['line_total'] = (int) erp_line_total($price, $line['quantity']);
    $line['discount_amount'] = (int) ($line['discount_amount'] ?? 0) + $line['line_total'] - $total;

    // The discount is no longer the typed rate's alone.
    if (isset($line['discount_rate']) && ($line['line_total'] !== $total)) {
        $line['discount_rate'] = 0;
    }

    return $line;
}

/**
 * The figures of a line sent as one piece, as they stand behind its name:
 * "(8,430 × 0.085)", the unit beside the quantity unless it is the piece.
 *
 * @param array $line  quantity, unit_code, price (an exact price)
 * @return string  Plain text
 */
function erp_line_pieces_text($line)
{
    $unit = trim((string) ($line['unit_code'] ?? ''));

    return '(' . erp_quantity_text($line['quantity']) . ((($unit !== '') && ($unit !== 'C62')) ? ' ' . erp_waybill_unit_label($unit) : '')
        . ' × ' . erp_price_text($line['price'], '') . ')';
}

/**
 * A line's description as a service is sent it: with the figures behind it
 * when the line goes as one piece (erp_line_at_its_price()). The name is cut
 * to make room, never the figures.
 *
 * @param array $line
 * @param int   $limit  characters
 * @return string  Plain text
 */
function erp_line_sent_text($line, $limit = 255)
{
    if (!isset($line['one_piece'])) {
        return (string) $line['description'];
    }

    $figures = ' ' . erp_line_pieces_text($line['one_piece']);

    return trim(mb_substr((string) $line['description'], 0, $limit - mb_strlen($figures)) . $figures);
}

/**
 * The invoice lines for the charges the order keeps on its header: the
 * shipping, the surcharge, the installment charge.
 *
 * The checkout adds no tax to them, so the amount the customer paid is the
 * whole charge. When the store taxes these charges (erp_shipping_taxed()) the
 * tax is inside that amount and follows the goods: at their rate, and on an
 * order of goods at several rates each charge is shared between the rates in
 * proportion to what the goods of each rate come to after the discount
 * (pg_order_charge_shares(), the rule the checkout settles its charges by),
 * one line per rate. With no goods left after the discount it is shared by
 * what they came to before it ('whole', pg_order_charge_whole_groups()); an
 * order placed before that rule has the charge as one line at 0, as an
 * untaxed charge is. Either way a charge's lines add up to the amount
 * charged, so the invoice total still meets the order's.
 *
 * The tax is taken with the goods of the rate, on the sum of every line at
 * the rate, the way an e-document provider that works the tax out from the
 * rates takes it. Split out of a charge on its own (erp_split_gross()) it can
 * come a kurus apart from that: 1.03 at 20% with 0.21 of tax and shipping
 * 1.00 split alone as 0.83 + 0.17 put 0.38 of tax on 1.86, where the tax on
 * 1.86 is 0.37. So for each rate the charges' net is the amount that, with
 * the goods' net, comes to the rate's total once the tax is taken on the
 * whole (erp_rate_amount()), less the goods' net: the shipping above is
 * 0.84 + 0.16, 0.37 on 1.87, the total 2.24 as before. The difference to the
 * split goes onto the rate's largest charge line.
 *
 * A rate whose total no amount reaches keeps the split: 57.93 at 20%, from an
 * order placed before the checkout settled its charges
 * (pg_order_charges_reachable()) or an installment charge the payment added.
 * So does one that would move a charge further than its lines' roundings
 * explain (a kurus a line, and one). A charge named in $lower is taken
 * instead the fewest kurus lower (at most ten) that leave every rate it is
 * shared by reachable, as the checkout lowers the shipping: its lines then
 * come to that much less than was charged.
 *
 * The shipping of a recipient who paid no tax beside goods that were taxed
 * ('apart' on its goods lines, pg_order_shipping_apart()) holds none: it is a
 * line at 0, and the rest of the shipping is shared without those goods. The
 * lines sent to nobody beside goods that are sent ('unsent') have no share of
 * the shipping either (pg_order_charge_shipping_groups()).
 *
 * @param array     $item_lines  The order's goods lines, discount applied, their tax final
 * @param array     $charges     name => [label, int kurus charged], in the order they are placed
 * @param bool|null $taxed       The charges hold tax; null asks the store (erp_shipping_taxed())
 * @param string[]  $lower       The charges that may go lower to keep the rates reachable
 * @param int       $step        The order currency's smallest unit in hundredths: an order in whole
 *                               units has its charges split in whole units, and none goes lower, as
 *                               the checkout leaves them as they are (pg_order_charges_reachable())
 * @return array  name => lines in erp_order_lines() shape
 */
function erp_order_charge_lines($item_lines, $charges, $taxed = null, $lower = array(), $step = 1)
{
    if ((int) $step > 1) {
        $goods = erp_money_in_units((array) $item_lines, array('line_total', 'discount_amount', 'tax_total', 'apart'), (int) $step);
        $whole = erp_money_in_units($charges, array(1), (int) $step);

        if (($goods !== null) && ($whole !== null)) {
            return array_map(function ($lines) use ($step) {
                return erp_money_from_units($lines, array('unit_price', 'tax_total', 'line_total'), (int) $step);
            }, erp_order_charge_lines($goods, $whole, $taxed));
        }
    }

    $out = array();
    $any = false;

    foreach ($charges as $name => $charge) {
        $out[$name] = array();
        $any = $any || ((int) $charge[1] > 0);
    }

    if (!$any) {
        return $out;
    }

    if ($taxed === null) {
        $taxed = erp_shipping_taxed();
    }

    // Each rate's goods: what they come to after the discount and their
    // total with the tax. The rates a charge is shared by are those whose
    // goods come to something, in the order they first do so on the lines.
    $goods_net = array();
    $goods_total = array();
    $shared = array();
    $unsent = array();

    foreach ((array) $item_lines as $line) {
        $key = number_format(max(0, (float) $line['tax_rate']), 3, '.', '');
        $base = (int) $line['line_total'] - (int) $line['discount_amount'];
        $goods_net[$key] = ($goods_net[$key] ?? 0) + $base;
        $goods_total[$key] = ($goods_total[$key] ?? 0) + $base + (int) $line['tax_total'];

        if ($base > 0) {
            if (!isset($shared[$key])) {
                $shared[$key] = array('rate' => (float) $key, 'net' => 0, 'total' => 0);
            }

            $shared[$key]['net'] += $base;

            if (!empty($line['unsent'])) {
                $unsent[$key] = ($unsent[$key] ?? 0) + $base;
            }
        }
    }

    $apart = array_filter((array) $item_lines, function ($line) {
        return isset($line['apart']);
    });
    $apart_net = 0;

    foreach ($apart as $line) {
        $apart_net += max(0, (int) $line['line_total'] - (int) $line['discount_amount']);
    }

    if (!$shared) {
        list($shared, $apart_net, $unsent) = pg_order_charge_whole_groups(array_map(function ($line) {
            return array('rate' => $line['tax_rate']) + $line;
        }, (array) $item_lines));
    }

    foreach (array_keys($shared) as $key) {
        $shared[$key]['total'] = $goods_total[$key];
    }

    // The lines of each charge, and which of them stand at each rate.
    $members = array();

    foreach ($charges as $name => $charge) {
        $label = (string) $charge[0];
        $gross = (int) $charge[1];

        if ($gross <= 0) {
            continue;
        }

        $every = $shared;
        $aside = 0;

        if (($name === 'shipping') && $taxed && ($apart || $unsent)) {
            $aside = min($gross, (int) array_sum(array_column($apart, 'apart')));
            $gross -= $aside;
            $shared = pg_order_charge_shipping_groups($shared, $apart_net, $unsent);
        }

        $shares = ($taxed && !empty($shared)) ? pg_order_charge_shares($gross, $shared) : array('0.000' => $gross);

        if ($taxed && !empty($shared) && in_array($name, (array) $lower, true)) {
            for ($less = 0; ($less <= 10) && ($less < $gross); $less++) {
                $tried = pg_order_charge_shares($gross - $less, $shared);
                $reached = true;

                foreach ($tried as $key => $share) {
                    if (((int) $share > 0) && ($shared[$key]['rate'] > 0)
                        && (erp_rate_amount($shared[$key]['total'] + (int) $share, $shared[$key]['rate']) === null)) {
                        $reached = false;
                        break;
                    }
                }

                if ($reached) {
                    $shares = $tried;
                    break;
                }
            }
        }

        $shared = $every;
        $shares['0.000'] = ($shares['0.000'] ?? 0) + $aside;
        $several = (count(array_filter($shares)) > 1);

        foreach ($shares as $key => $share) {
            $share = (int) $share;

            if ($share <= 0) {
                continue;
            }

            if (isset($shared[$key])) {
                $shared[$key]['total'] += $share;
            }

            $rate = (float) $key;
            $split = erp_split_gross($share, $rate);
            $members[$key][] = array($name, count($out[$name]));

            $out[$name][] = array(
                'product_id' => 0,
                'description' => $several ? ($label . ' (' . erp_percent_text($rate) . ')') : $label,
                'quantity' => 1,
                'unit_code' => 'C62',
                'unit_price' => $split['net'],
                'discount_amount' => 0,
                'tax_rate' => $rate,
                'tax_total' => $split['tax'],
                'line_total' => $split['net'],
            );
        }
    }

    // The tax taken on the whole of each rate.
    foreach ($members as $key => $list) {
        $rate = (float) $key;

        if (($rate <= 0) || !isset($shared[$key])) {
            continue;
        }

        $amount = erp_rate_amount($shared[$key]['total'], $rate);

        if ($amount === null) {
            continue;
        }

        $charge_net = 0;
        $largest = null;
        $largest_gross = -1;

        foreach ($list as $member) {
            $line = $out[$member[0]][$member[1]];
            $gross = (int) $line['line_total'] + (int) $line['tax_total'];
            $charge_net += (int) $line['line_total'];

            if ($gross > $largest_gross) {
                $largest = $member;
                $largest_gross = $gross;
            }
        }

        $move = $amount - $goods_net[$key] - $charge_net;

        if (($move === 0) || (abs($move) > count($list) + 1)) {
            continue;
        }

        $net = (int) $out[$largest[0]][$largest[1]]['line_total'] + $move;
        $tax = (int) $out[$largest[0]][$largest[1]]['tax_total'] - $move;

        if (($net < 0) || ($tax < 0)) {
            continue;
        }

        $out[$largest[0]][$largest[1]]['line_total'] = $net;
        $out[$largest[0]][$largest[1]]['unit_price'] = $net;
        $out[$largest[0]][$largest[1]]['tax_total'] = $tax;
    }

    return $out;
}

/**
 * The rate a line was taxed at, from the figures the order kept.
 *
 * order_items stores the line total and the tax on it, both whole kurus, and
 * not the rate. Dividing one by the other gives back the rate plus the
 * rounding that went into the tax: 361 / 2008 is 17.978%, not the 18% the
 * customer was charged. That figure is wrong on a document, and taking a
 * returned share of the line at it lands a kurus short.
 *
 * The rate is therefore the simplest one that reproduces the stored tax
 * exactly, through the same rounding the order used (erp_apply_rate). The
 * product's own rate is tried first, because when it still explains the tax it
 * is the rate that was charged. Otherwise the ratio is tried at zero, one, two
 * and then three decimals, so 18 wins over 18.001 and 8.25 over 8.253. A tax
 * that no rate with three decimals explains is left as the plain ratio, which
 * is as much as the two figures can say.
 *
 * @param int               $line_total    Kurus, undiscounted
 * @param int               $tax_total     Kurus of tax on that total
 * @param string|float|null $product_rate  products.tax_rate, NULL when the zone decided
 * @return float  Percentage
 */
function erp_line_tax_rate($line_total, $tax_total, $product_rate = null)
{
    $line_total = (int) $line_total;
    $tax_total = (int) $tax_total;

    if (($line_total <= 0) || ($tax_total <= 0)) {
        return 0;
    }

    if (($product_rate !== null) && ($product_rate !== '')) {
        $candidate = (float) $product_rate;
        if (erp_apply_rate($line_total, $candidate) === $tax_total) {
            return $candidate;
        }
    }

    $ratio = ($tax_total * 100) / $line_total;

    for ($decimals = 0; $decimals <= 3; $decimals++) {
        $candidate = round($ratio, $decimals);
        if (erp_apply_rate($line_total, $candidate) === $tax_total) {
            return $candidate;
        }
    }

    return round($ratio, 3);
}

/**
 * Map an order's payment method to the e-archive payment method vocabulary.
 *
 * The codes are the OdemeSekli values of the GIB e-Arsiv technical guide's
 * internet sales section. PayPal, Iyzico and the redirect drivers' services are
 * payment intermediaries: they collect the money and settle it later, so they
 * are not reported as a card.
 *
 * @param string $order_payment_method  orders.payment_method
 * @return string  Code, or '' when the method is unknown
 */
function erp_payment_method_code($order_payment_method)
{
    switch ((string) $order_payment_method) {
        case 'Credit/Debit Card':
            return 'KREDIKARTI/BANKAKARTI';
        case 'PayPal Express Checkout':
        case 'Pay With Iyzico':
            return 'ODEMEARACISI';
        case 'Offline Payment':
            return 'EFT/HAVALE';
    }

    // A redirect driver's method (PayTR, PayPal Checkout and the like) is a
    // payment service that collects and settles later, as PayPal and Iyzico.
    if (function_exists('pg_payment_driver_for_method') && (pg_payment_driver_for_method((string) $order_payment_method) !== '')) {
        return 'ODEMEARACISI';
    }

    return '';
}

/**
 * The e-archive payment method of an order. An order the customer put on
 * their account (orders.erp_on_account, 10.60) is stored as an offline
 * payment, but no transfer is made for it: it is a sale on account, which
 * the vocabulary knows only as DIGER. A marketplace order is paid through
 * the marketplace, an intermediary (ODEMEARACISI). An offline payment
 * collected at the door is KAPIDAODEME, not a transfer.
 *
 * @param array     $order   The orders row
 * @param bool|null $cod_on  pg_cod_event_on(), read when null
 * @return string  Code, or '' when the method is unknown
 */
function erp_order_payment_method_code($order, $cod_on = null)
{
    if (!empty($order['erp_on_account'])) {
        return 'DIGER';
    }

    // A marketplace took the buyer's money and settles with the store later:
    // a payment intermediary. Its import leaves payment_method empty (none
    // of the store's gateways charged it).
    if ((string) ($order['type'] ?? '') === 'marketplace') {
        return 'ODEMEARACISI';
    }

    if (pg_order_row_is_cod($order, $cod_on)) {
        return 'KAPIDAODEME';
    }

    return erp_payment_method_code($order['payment_method'] ?? '');
}

/**
 * Display labels for the e-archive payment method codes.
 *
 * @return array  code => label
 */
function erp_payment_method_labels()
{
    return array(
        'KREDIKARTI/BANKAKARTI' => lang('Credit / debit card'),
        'EFT/HAVALE' => lang('Bank transfer'),
        'KAPIDAODEME' => lang('Cash on delivery'),
        'ODEMEARACISI' => lang('Payment intermediary'),
        'DIGER' => lang('Other'),
    );
}

/**
 * An order's complete recipients with the shipping method each one goes by
 * and the day its goods left, for erp_order_shipment_pick(). A marketplace's
 * recipient counts from the start: its import marks it complete only once the
 * parcel arrived.
 *
 * @param int $order_id
 * @param int $ship_to_id  Only this recipient; 0 for all of them
 * @return array rows with id, ship_date, shipping_method_id, name,
 *               carrier_title, carrier_vkn, left_on (Y-m-d; '' when nothing
 *               says that its goods left)
 */
function erp_order_shipment_recipients($order_id, $ship_to_id = 0)
{
    $order_id = (int) $order_id;
    $recipients = (array) db_items("SELECT ship_tos.id, ship_tos.ship_date, ship_tos.shipping_method_id,
            shipping_methods.name, shipping_methods.carrier_title, shipping_methods.carrier_vkn,
            orders.type AS order_type
        FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
        WHERE ship_tos.order_id = '" . $order_id . "' AND (ship_tos.complete = 1 OR orders.type = 'marketplace')
            " . (((int) $ship_to_id > 0) ? "AND ship_tos.id = '" . (int) $ship_to_id . "'" : '') . "
        ORDER BY ship_tos.id ASC");

    if ($recipients === array()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $parcels = (array) db_items("SELECT ship_to_id, number"
        . (pg_shipment_rows_ready() ? ', source, status, status_at, shipped_at, delivered_at' : '') . "
        FROM shipping_tracking_numbers
        WHERE order_id = '" . $order_id . "' AND TRIM(number) <> ''
        ORDER BY id ASC");
    $addresses = pg_order_list_addresses((array) db_items(pg_order_list_ship_lines_sql(array($order_id))), $parcels);
    $addresses = $addresses[$order_id] ?? array();
    $today = date('Y-m-d');

    foreach ($recipients as $index => $recipient) {
        $id = (int) $recipient['id'];
        $recipients[$index]['left_on'] = erp_order_shipment_day(
            (string) $recipient['ship_date'],
            (string) $recipient['order_type'],
            pg_order_view_address_shipping($addresses[$id] ?? array()),
            array_filter($parcels, function ($parcel) use ($id) {
                return (int) $parcel['ship_to_id'] === $id;
            }),
            $today
        );
    }

    return $recipients;
}

/**
 * The day the goods of one address left the shop. Pure.
 *
 * Checkout writes its estimate into ship_tos.ship_date and staff type the
 * real day into the same column, so that date is read only beside a record
 * that something was sent: a parcel that left, or a shipped quantity
 * (pg_order_view_address_shipping(), the order screen's Shipped pill). A
 * parcel that left names its own day, which a corrected ship date moves
 * (pg_shipment_correction_shipped()); the first of several is the sale's.
 *
 * Two kinds of order have no estimate in the column: a marketplace's import
 * writes it when the marketplace says the parcel is on its way, and a counter
 * sale is handed over as it is paid.
 *
 * @param string $ship_date  ship_tos.ship_date
 * @param string $order_type orders.type
 * @param string $shipping   pg_order_view_address_shipping() of the address
 * @param array  $parcels    its rows of shipping_tracking_numbers: number,
 *                           source, status, shipped_at, delivered_at
 * @param string $today      Y-m-d
 * @return string Y-m-d, '' when nothing says that the goods left
 */
function erp_order_shipment_day($ship_date, $order_type, $shipping, array $parcels, $today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $day = '';

    foreach ($parcels as $parcel) {
        $shipped_at = (int) ($parcel['shipped_at'] ?? 0);

        if (($shipped_at <= 0) || !pg_shipment_left_shop($parcel)) {
            continue;
        }

        $left = date('Y-m-d', $shipped_at);

        if (($left <= $today) && (($day === '') || ($left < $day))) {
            $day = $left;
        }
    }

    if ($day !== '') {
        return $day;
    }

    $sent = ($shipping !== 'none') || in_array($order_type, array('marketplace', 'local'), true);

    return ($sent && ($ship_date !== '') && ($ship_date !== '0000-00-00') && ($ship_date <= $today)) ? $ship_date : '';
}

/**
 * Which recipient's day and which one's carrier stand for the whole order
 * (erp_order_shipment()). Pure.
 *
 * @param array $recipients erp_order_shipment_recipients()
 * @return array shipped => the row that left first, or null; carrier => the
 *               row whose shipping method names the carrier, or null
 */
function erp_order_shipment_pick(array $recipients)
{
    $shipped = null;
    $with_method = null;

    foreach ($recipients as $recipient) {
        $left_on = (string) ($recipient['left_on'] ?? '');
        if ($left_on !== '' && ($shipped === null || $left_on < $shipped['left_on'])) {
            $shipped = $recipient;
        }
        if ($with_method === null && (int) ($recipient['shipping_method_id'] ?? 0) > 0) {
            $with_method = $recipient;
        }
    }

    return array(
        'shipped' => $shipped,
        'carrier' => ($shipped !== null && (int) ($shipped['shipping_method_id'] ?? 0) > 0) ? $shipped : $with_method,
    );
}

/**
 * When an order left and who carried it.
 *
 * An order can have several recipients, each with its own parcels and
 * shipping method. The day the first of them left is the date the sale was
 * shipped, and the carrier is the one of that recipient. When nothing has
 * left yet the date stays zero, however long checkout's estimate has passed
 * (erp_order_shipment_day()), but the carrier is still reported from the
 * first recipient with a shipping method: it is chosen at checkout, well
 * before the goods leave. The carrier's registered title falls back to the
 * name of the shipping method when it was not filled in.
 *
 * @param int $order_id
 * @param int $ship_to_id  Only this recipient's; 0 for the whole order
 * @return array ['shipment_date' => 'Y-m-d' or '0000-00-00',
 *               'estimate' => the earliest ship date the recipients hold that
 *               has come, sent or not, or '0000-00-00': what an invoice was
 *               given before the goods were asked about,
 *               'carrier_title' => string, 'carrier_vkn' => string]
 */
function erp_order_shipment_read($order_id, $ship_to_id = 0)
{
    $shipment = array('shipment_date' => '0000-00-00', 'estimate' => '0000-00-00', 'carrier_title' => '', 'carrier_vkn' => '');

    $recipients = erp_order_shipment_recipients($order_id, $ship_to_id);
    $pick = erp_order_shipment_pick($recipients);
    $shipped = $pick['shipped'];
    $carrier = $pick['carrier'];
    $dates = array_filter(array_column($recipients, 'ship_date'), function ($date) {
        return ((string) $date > '0000-00-00') && ((string) $date <= date('Y-m-d'));
    });

    if ($shipped !== null) {
        $shipment['shipment_date'] = (string) $shipped['left_on'];
    }
    if ($dates) {
        $shipment['estimate'] = (string) min($dates);
    }
    if ($carrier !== null) {
        $title = trim((string) ($carrier['carrier_title'] ?? ''));
        $shipment['carrier_title'] = ($title !== '') ? $title : trim((string) ($carrier['name'] ?? ''));
        $shipment['carrier_vkn'] = trim((string) ($carrier['carrier_vkn'] ?? ''));
    }

    return $shipment;
}

/**
 * erp_order_shipment_read() as an invoice takes it: the fields of
 * erp_invoices alone.
 *
 * @param int $order_id
 * @param int $ship_to_id  Only this recipient's; 0 for the whole order
 * @return array ['shipment_date' => 'Y-m-d' or '0000-00-00', 'carrier_title' => string, 'carrier_vkn' => string]
 */
function erp_order_shipment($order_id, $ship_to_id = 0)
{
    $shipment = erp_order_shipment_read($order_id, $ship_to_id);
    unset($shipment['estimate']);

    return $shipment;
}

/**
 * The date the customer paid for an order.
 *
 * orders.paid_at is the record of it. Orders placed before that column was
 * written have only the transaction reference: a gateway that returned one
 * confirmed the payment at the moment the order was placed, so the order date
 * is the payment date. Without either there is no confirmed payment to date,
 * nor with a payment its service left pending (pg_order_payment_may_pend()).
 *
 * @param array $order  The orders row
 * @return string  'Y-m-d', or '0000-00-00'
 */
function erp_order_payment_date($order)
{
    if ((int) ($order['paid_at'] ?? 0) > 0) {
        return date('Y-m-d', (int) $order['paid_at']);
    }
    // A Stripe payment still processing or a pending PayPal capture has its
    // transaction id at checkout but no money yet; such orders came after
    // paid_at, so an empty one means unpaid. Settlement fills the date in
    // when the payment is recorded (erp_invoice_payment_date_next()).
    if (function_exists('pg_order_payment_may_pend')
        && pg_order_payment_may_pend((string) ($order['payment_method'] ?? ''), (string) ($order['transaction_id'] ?? ''))) {
        return '0000-00-00';
    }
    if (trim((string) ($order['transaction_id'] ?? '')) !== '' && (int) ($order['order_date'] ?? 0) > 0) {
        return date('Y-m-d', (int) $order['order_date']);
    }

    return '0000-00-00';
}

/**
 * Whether an order is an internet sale, and the address it was made at.
 *
 * A sale over the counter is not an internet sale, whatever else the order
 * carries. Everything that came in over the wire (web checkout,
 * marketplace, or the default type of an older row) is one, and only an
 * internet sale states the address it was made at: the ERP setting, or
 * failing that the site's configured host name. The request's Host header is
 * never used: the address is stored on the invoice, and the client chooses
 * that header.
 *
 * @param array $order  The orders row (type)
 * @return array ['is_internet_sale' => 0|1, 'web_address' => string]
 */
function erp_order_internet_sale($order)
{
    return _erp_order_internet_sale(
        (string) ($order['type'] ?? ''),
        defined('ERP_WEB_ADDRESS') ? (string) ERP_WEB_ADDRESS : '',
        (defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? URL_SCHEME . HOSTNAME_SETTING : ''
    );
}

/**
 * erp_order_internet_sale() with the setting and the site's address passed
 * in.
 *
 * @param string $type     orders.type
 * @param string $setting  ERP_WEB_ADDRESS
 * @param string $site     The site's configured address (URL_SCHEME . HOSTNAME_SETTING)
 * @return array ['is_internet_sale' => 0|1, 'web_address' => string]
 */
function _erp_order_internet_sale($type, $setting, $site)
{
    if ((string) $type === 'local') {
        return array('is_internet_sale' => 0, 'web_address' => '');
    }

    $web_address = trim((string) $setting);

    return array('is_internet_sale' => 1, 'web_address' => ($web_address !== '') ? $web_address : trim((string) $site));
}

/**
 * The VUK 509 fields of an order's sale, as an e-Arşiv invoice states them:
 * whether it is an internet sale and its address, how and when it was paid,
 * when the goods left and who carried them. The order's ERP invoice stores
 * them (erp_invoice_from_order_locked()); the order screen's own Paraşüt
 * button sends them with its e-Arşiv (parasut_create_invoice()).
 *
 * @param array $order  The orders row
 * @return array is_internet_sale, web_address, payment_method, payment_date,
 *               shipment_date, carrier_title, carrier_vkn
 */
function erp_order_sale_fields($order)
{
    return erp_order_internet_sale($order) + array(
        'payment_method' => erp_order_payment_method_code($order),
        'payment_date' => erp_order_payment_date($order),
    ) + erp_order_shipment((int) ($order['id'] ?? 0));
}

/**
 * The currency and rate an order's invoice is written in. An order is kept in
 * the currency it was charged in (orders.charged_currency, '' for the home
 * one), with the home units one charged unit was worth on its day beside it
 * (charged_rate); the invoice takes both and never today's rate. An order in
 * the home currency, and one stored before the columns, is home at rate 1.
 * The rate is cut to the six places the ERP's rate columns keep, with
 * round(), so the header, the ledger and every later settlement convert by
 * the same figure. A charged currency whose rate is not known gives the
 * error 'no_rate'. Pure.
 *
 * @param array  $order  orders row: charged_currency, charged_rate, order_date
 * @param string $base   erp_base_currency()
 * @return array  currency, rate (float), rate_date (Y-m-d, '' for the issue
 *                date), source ('base' | 'order'), error ('' | 'no_rate')
 */
function erp_order_invoice_currency($order, $base)
{
    $base = strtoupper(trim((string) $base));
    $code = strtoupper(trim((string) ($order['charged_currency'] ?? '')));

    if ((preg_match('/^[A-Z]{3}$/', $code) !== 1) || ($code === $base)) {
        return array('currency' => $base, 'rate' => 1.0, 'rate_date' => '', 'source' => 'base', 'error' => '');
    }

    // Eight decimals, as orders.charged_rate and the ERP rate columns keep
    // (ERP_RATE_DECIMALS); a literal, since this runs without money.php too.
    $rate = round((float) ($order['charged_rate'] ?? 0), 8);
    $placed = (int) ($order['order_date'] ?? 0);

    return array(
        'currency' => $code,
        'rate' => ($rate > 0) ? $rate : 0.0,
        'rate_date' => date('Y-m-d', ($placed > 0) ? $placed : time()),
        'source' => 'order',
        'error' => ($rate > 0) ? '' : 'no_rate',
    );
}

/**
 * An amount of an order for the screen, in the currency the order was
 * charged in: its amounts are kept in that currency, which its invoice is
 * written in too (erp_order_invoice_currency()). A home order, and one read
 * before the columns, in the home currency.
 *
 * @param int   $amount  Minor units of the order's currency
 * @param array $order   orders row: charged_currency (optional)
 * @return string
 */
function erp_order_amount_out($amount, $order)
{
    return erp_money_out_currency((int) $amount, erp_order_invoice_currency((array) $order, erp_base_currency())['currency']);
}

/**
 * The refusal of an order whose invoice would not come to what the order
 * charged, in the currency the order was charged in, as its invoice is
 * written (erp_order_invoice_currency()). The writer and the Site API's
 * pre-check say the same sentence.
 *
 * @param int   $grand_total  The invoice's grand total (minor units)
 * @param int   $expected     What the order charged (minor units)
 * @param array $order        orders row: charged_currency (optional)
 * @return string
 */
function erp_order_invoice_total_mismatch($grand_total, $expected, $order)
{
    return erp_notice_text(erp_order_invoice_total_mismatch_key($grand_total, $expected, $order));
}

/**
 * erp_order_invoice_total_mismatch() as the bell keeps it (erp_notice_key()).
 *
 * @param int   $grand_total
 * @param int   $expected
 * @param array $order
 * @return string
 */
function erp_order_invoice_total_mismatch_key($grand_total, $expected, $order)
{
    return erp_notice_key('total_mismatch', array(erp_order_amount_out((int) $grand_total, $order), erp_order_amount_out((int) $expected, $order)));
}

/**
 * The name of an order's invoicing lock, as SQL.
 *
 * GET_LOCK names belong to the whole MySQL server, so the database is part of
 * the name and two sites on one server never wait for each other's orders.
 * Hashed, because a long database name would otherwise push the order id past
 * the 64 characters a name may have.
 *
 * @param int $order_id
 * @return string  An SQL expression
 */
function erp_order_invoice_lock_sql($order_id)
{
    return "CONCAT('pg_erp_invoice.', MD5(CONCAT(DATABASE(), '.', '" . (int) $order_id . "')))";
}

/**
 * Take or give back an order's invoicing lock.
 *
 * Through erp_query(), which reports a failure instead of ending the request:
 * a server that refuses named locks must not stop an invoice from being
 * written, it only loses the protection the lock adds.
 *
 * @param int  $order_id
 * @param bool $take  true takes it, false releases it
 * @param int  $wait  Seconds to wait for it
 * @return int  1 held, 0 another request holds it, -1 no lock on this server
 */
function erp_order_invoice_lock($order_id, $take = true, $wait = 10)
{
    $result = erp_query($take
        ? "SELECT GET_LOCK(" . erp_order_invoice_lock_sql($order_id) . ", " . max(0, (int) $wait) . ")"
        : "SELECT RELEASE_LOCK(" . erp_order_invoice_lock_sql($order_id) . ")");

    if (!($result instanceof mysqli_result)) {
        return -1;
    }

    $row = mysqli_fetch_row($result);

    if (!is_array($row) || ($row[0] === null)) {
        return -1;
    }

    return ((int) $row[0] === 1) ? 1 : 0;
}

/**
 * Raise the invoice for an order.
 *
 * Two requests invoicing the same order at once - a second click, the order
 * screen's button beside the invoice the order gets on its own
 * (erp_auto_invoice_for_order()) - would each find no invoice and each write
 * one. The look and the write run under the order's lock, so the second one
 * waits and then finds the first one's invoice.
 *
 * An order marked "Invoiced outside Pinegrap" is refused unless the caller
 * says it knows ('invoiced_outside'): only the order screen asks the operator
 * first. Every way to an invoice comes through here, so none writes a second
 * invoice for such a sale unasked. With an invoice here the mark is no longer
 * true and is taken off.
 *
 * @param int   $order_id
 * @param array $options  created_by, series, issue_date, invoiced_outside (bool)
 * @return array ['success' => bool, 'invoice_id' => int, 'full_number' => string, 'error' => string,
 *                'error_key' => string (on a refusal: erp_invoice_from_order_locked())]
 */
function erp_invoice_from_order($order_id, $options = array())
{
    $order_id = (int) $order_id;

    $locked = erp_order_invoice_lock($order_id);

    if ($locked === 0) {
        $key = erp_notice_key('order_busy');

        return array('success' => false, 'invoice_id' => 0, 'full_number' => '', 'error' => erp_notice_text($key), 'error_key' => $key);
    }

    // Given back whatever happens inside: a lock left behind would hold every
    // later attempt on this order for as long as the connection lives.
    try {
        $outside = erp_order_is_outside($order_id);

        // An order that has its invoice says that, marked or not.
        if ($outside && empty($options['invoiced_outside']) && (erp_invoice_for_order($order_id) <= 0)) {
            $key = erp_notice_key('order_invoiced_outside');
            $result = array('success' => false, 'invoice_id' => 0, 'full_number' => '', 'error' => erp_notice_text($key), 'error_key' => $key);
        } else {
            $result = erp_invoice_from_order_locked($order_id, $options);

            if ($outside && !empty($result['success'])) {
                erp_orders_mark_outside(array($order_id), false);
            }
        }
    } finally {
        if ($locked === 1) {
            erp_order_invoice_lock($order_id, false);
        }
    }

    return $result;
}

/**
 * The lines of an order its invoice states: what the order charged. A
 * recurring line that had not started yet is billed when its first payment
 * is taken.
 *
 * @param array $order  orders row
 * @return array  items (order_items rows with the product's fields), error_key ('' when there are any)
 */
function erp_order_invoice_items($order)
{
    $items = (array) db_items("SELECT order_items.*, " . pg_order_line_title_sql() . " AS short_description,
            products.tax_rate AS product_tax_rate, products.start AS product_start, products.selection_type AS product_selection_type
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE order_items.order_id = '" . (int) $order['id'] . "' AND order_items.saved_for_later = 0
        ORDER BY order_items.id ASC");

    if (empty($items)) {
        return array('items' => array(), 'error_key' => erp_notice_key('order_empty'));
    }

    $items = erp_order_charged_items($order, $items);

    if (empty($items)) {
        return array('items' => array(), 'error_key' => erp_notice_key('nothing_charged'));
    }

    return array('items' => $items, 'error_key' => '');
}

/**
 * An order as its invoice states it, worked out and not written.
 *
 * @param array $order  orders row
 * @param array $items  erp_order_invoice_items()
 * @return array  items (with their events), lines and totals (erp_order_lines()), expected (the total
 *                the lines have to come to, or the invoice is not written)
 */
function erp_order_invoice_build($order, $items)
{
    $items = erp_order_items_with_events($order, $items);
    $built = erp_order_lines($order, $items, null, true);

    // A product paid on the customer's behalf makes its line one, unless the
    // order charged tax on it: the amounts stay what the order charged.
    if (erp_on_behalf_ready()) {
        $built['lines'] = erp_on_behalf_order_lines($built['lines'], erp_on_behalf_products(array_column($items, 'product_id')));
    }

    // What the customer was actually charged. A gift card is a means of
    // payment, so it is added back: the invoice states the whole sale, and the
    // gift card settles its share of it once the document exists. A charge
    // that left a rate's total out of reach is invoiced the kurus lower that
    // reaches it (erp_order_lines()); that kurus stays with the payment.
    $built['expected'] = (int) $order['total'] + (int) ($order['gift_card_discount'] ?? 0) - (int) $built['totals']['charges_left'];

    return array('items' => $items) + $built;
}

/**
 * Write the invoice of one order or of several: the header, the lines with
 * their taxes and components, and one movement on the customer's account.
 * Runs inside the caller's transaction, which it leaves open; a refusal is
 * the caller's to roll back.
 *
 * @param array $head   series, numbered (erp_next_number()), account_id, order_id (0 for several
 *                      orders), issue_date, money (currency, rate, source), rate_date, totals
 *                      (erp_order_lines()), no_tax_charged, issued (erp_invoice_issue_state()), sale
 *                      (erp_order_sale_fields()), notes, created_by
 * @param array $parts  The orders in the order of the paper, each: order_id, lines (erp_order_lines())
 * @return array  invoice_id, 0 when it was not written, and then error_key: a key of
 *                erp_notice_key(), or a text
 */
function erp_order_invoice_write($head, $parts)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/india_papers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

    // The database's words, read before the rollback clears them.
    $failed = function ($reason = null) {
        return array('invoice_id' => 0, 'error_key' => ($reason !== null) ? (string) $reason : (string) erp_db_error());
    };

    $ok = erp_query("INSERT INTO erp_invoices SET
            direction = 'sales',
            doc_type = 'invoice',
            invoice_type = 'SATIS',
            series = '" . escape($head['series']) . "',
            number = '" . (int) $head['numbered']['number'] . "',
            issue_year = '" . (int) $head['numbered']['year'] . "',
            full_number = '" . escape($head['numbered']['full']) . "',
            account_id = '" . $head['account_id'] . "',
            order_id = '" . (int) $head['order_id'] . "',
            issue_date = '" . escape($head['issue_date']) . "',
            due_date = '" . escape(erp_account_due_date($head['account_id'], $head['issue_date'])) . "',
            currency = '" . escape($head['money']['currency']) . "',
            exchange_rate = '" . escape(erp_rate_text($head['money']['rate'])) . "',
            exchange_rate_date = '" . escape($head['rate_date']) . "',
            exchange_rate_source = '" . escape($head['money']['source']) . "',
            subtotal = '" . (int) $head['totals']['subtotal'] . "',
            discount_total = '" . (int) $head['totals']['discount_total'] . "',
            shipping_total = '" . (int) $head['totals']['shipping_total'] . "',
            surcharge_total = '" . (int) $head['totals']['surcharge_total'] . "',
            gift_card_total = '" . (int) $head['totals']['gift_card_total'] . "',
            tax_total = '" . (int) $head['totals']['tax_total'] . "'," . erp_no_tax_charged_sql($head['no_tax_charged']) . "
            grand_total = '" . (int) $head['totals']['grand_total'] . "',
            grand_total_base = '" . erp_home_value((int) $head['totals']['grand_total'], $head['money']['rate']) . "',
            status = '" . escape($head['issued']['status']) . "',
            is_internet_sale = '" . (int) $head['sale']['is_internet_sale'] . "',
            payment_method = '" . escape($head['sale']['payment_method']) . "',
            payment_date = '" . escape($head['issued']['payment_date']) . "',
            shipment_date = '" . escape($head['sale']['shipment_date']) . "',
            carrier_title = '" . escape($head['sale']['carrier_title']) . "',
            carrier_vkn = '" . escape($head['sale']['carrier_vkn']) . "',
            web_address = '" . escape($head['sale']['web_address']) . "',
            notes = '" . escape($head['notes']) . "',
            created_by = '" . (int) $head['created_by'] . "',
            created_at = '" . time() . "',
            updated_at = '" . time() . "'");

    if ($ok === false) {
        return $failed();
    }

    $invoice_id = (int) mysqli_insert_id(db::$con);

    // The customer as the card reads at the moment of issue; the document
    // prints this copy, however the card is edited afterwards.
    if (!erp_invoice_snapshot_account($invoice_id, $head['account_id'])) {
        return $failed();
    }

    $line_taxes = array();
    $line_no = 0;

    foreach ($parts as $part) {
        // The names the order was charged its tax under, kept on the document.
        $taxes = erp_order_invoice_taxes(pg_order_tax_parts($part['order_id']), $part['lines'], pg_currency_minor_step($head['money']['currency']));

        foreach ($part['lines'] as $index => $line) {
            $line_no++;
            $ok = erp_query("INSERT INTO erp_invoice_items SET
                    invoice_id = '" . $invoice_id . "',
                    line_no = '" . $line_no . "'," . erp_invoice_line_order_set_sql($part['order_id']) . "
                    product_id = '" . (int) $line['product_id'] . "',
                    description = '" . escape($line['description']) . "',
                    quantity = '" . (int) $line['quantity'] . "',
                    unit_code = '" . escape($line['unit_code']) . "',
                    unit_price = '" . (int) $line['unit_price'] . "',
                    discount_amount = '" . (int) $line['discount_amount'] . "',
                    tax_rate = '" . escape((string) $line['tax_rate']) . "',
                    tax_total = '" . (int) $line['tax_total'] . "',
                    " . erp_india_line_hs_code_sql($line) . "vat_exemption_code = '" . escape(erp_vat_line_exemption_code($line)) . "'," . erp_on_behalf_sql($line) . "
                    line_total = '" . (int) $line['line_total'] . "'");
            $line_id = (int) mysqli_insert_id(db::$con);
            $line_taxes[$line_id] = $taxes[$index] ?? array();

            // A bundle line keeps the components the order sold it with; the
            // stock moves below follow them.
            if (($ok !== false) && ((int) ($line['order_item_id'] ?? 0) > 0)
                && (erp_stock_snapshot_components($invoice_id, $line_id, (int) $line['product_id'], (int) $line['order_item_id']) === false)) {
                $ok = false;
            }

            if ($ok === false) {
                return $failed();
            }
        }
    }

    if (!erp_document_tax_parts_save($invoice_id, $line_taxes)) {
        return $failed();
    }

    $posted = erp_account_post(array(
        'account_id' => $head['account_id'],
        'doc_date' => $head['issue_date'],
        'kind' => 'invoice',
        'direction' => 'debit',
        'amount' => (int) $head['totals']['grand_total'],
        'currency' => $head['money']['currency'],
        'exchange_rate' => $head['money']['rate'],
        'exchange_rate_date' => $head['rate_date'],
        'exchange_rate_source' => $head['money']['source'],
        'doc_type' => 'invoice',
        'doc_id' => $invoice_id,
        'description' => $head['numbered']['full'],
        'created_by' => (int) $head['created_by'],
    ));

    if ($posted === false) {
        $error = erp_db_error();
        $key = erp_notice_key_of($error, array(erp_notice_key('entry_busy')));

        return $failed(($key !== '') ? $key : $error);
    }

    return array('invoice_id' => $invoice_id, 'error_key' => '');
}

/**
 * erp_invoice_from_order(), once the order's lock is held.
 *
 * Everything lands in one transaction: the number, the header, the lines and
 * the movement on the customer's account. A number taken and then abandoned is
 * a hole in the series, and a header without its ledger entry is a document
 * nobody owes anything against.
 *
 * @param int   $order_id
 * @param array $options  created_by, series, issue_date
 * @return array ['success' => bool, 'invoice_id' => int, 'full_number' => string, 'error' => string,
 *                'written_back' => array (on success: erp_order_invoice_take_waybill()),
 *                'error_key' => string (on a refusal: 'error' as the bell keeps it,
 *                erp_notice_key(), or the same text where it has no key)]
 */
function erp_invoice_from_order_locked($order_id, $options = array())
{
    $order_id = (int) $order_id;

    // $reason: a key (erp_notice_key()), or a text that has none.
    $fail = function ($reason) {
        return array('success' => false, 'invoice_id' => 0, 'full_number' => '', 'error' => erp_notice_text($reason), 'error_key' => (string) $reason);
    };

    $existing = erp_invoice_for_order($order_id);
    if ($existing > 0) {
        return $fail(erp_notice_key('order_invoiced'));
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1");
    if (!is_array($order)) {
        return $fail(erp_notice_key('order_missing'));
    }

    // The invoice states the whole sale (gift_card_discount added back
    // below), and the gift card settles only what the cards gave.
    $order['gift_card_redeemed'] = (int) db_value("SELECT " . pg_order_gift_card_redeemed_sql("'" . $order_id . "'"));

    // Only a finished sale is invoiced. Checked here, not only by the screens
    // that offer the step: a delivery note written before the order was
    // cancelled, or a form opened before it, still reaches this writer.
    if (!in_array((string) $order['status'], erp_order_billable_statuses(), true)) {
        return $fail(((string) $order['status'] === 'cancelled')
            ? erp_notice_key('order_cancelled')
            : erp_notice_key('order_incomplete'));
    }

    $sold = erp_order_invoice_items($order);

    if ($sold['error_key'] !== '') {
        return $fail($sold['error_key']);
    }

    $account_id = (int) ($order['erp_account_id'] ?? 0);
    $long_address = '';
    if ($account_id <= 0) {
        $account_id = erp_account_for_contact((int) $order['contact_id'], (int) ($options['created_by'] ?? 0), $order, $long_address);
    }
    if ($long_address !== '') {
        return $fail(erp_notice_key('account_address_long', array(erp_account_address_max())));
    }
    if ($account_id <= 0) {
        // Two different situations, and telling them apart is the difference
        // between "link this order to somebody" and "that person's record is
        // gone" - the second cannot be put right from the order screen.
        return $fail(erp_order_no_account_key($order));
    }

    $built = erp_order_invoice_build($order, $sold['items']);
    $items = $built['items'];

    // The order's amounts are in the currency it was charged in, so the
    // invoice is written in that currency at the order's own rate.
    $money = erp_order_invoice_currency($order, erp_base_currency());

    if ($built['totals']['grand_total'] !== $built['expected']) {
        return $fail(erp_order_invoice_total_mismatch_key($built['totals']['grand_total'], $built['expected'], $order));
    }

    if ($money['error'] === 'no_rate') {
        return $fail(erp_notice_key('no_rate', array($money['currency'])));
    }

    if (!erp_base_amount_fits($built['totals']['grand_total'], $money['rate'])) {
        return $fail(erp_notice_key('total_too_large'));
    }

    $series = trim((string) ($options['series'] ?? (defined('ERP_DEFAULT_SERIES') ? ERP_DEFAULT_SERIES : 'PGF')));
    // The invoice is dated the day it is issued, not the day of the order. An
    // order invoiced weeks later would otherwise carry a date older than
    // documents already issued, and GİB takes e-documents of one type only in
    // date order ("Girilen tarihten sonra aynı tipte fatura kesilmiş"); a
    // back-dated invoice also falls outside the seven days VUK allows after
    // delivery. A caller that needs another date still passes issue_date.
    $issue_date = (string) ($options['issue_date'] ?? date('Y-m-d'));
    if (($issue_date === '1970-01-01') || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $issue_date)) {
        $issue_date = date('Y-m-d');
    }
    $rate_date = ($money['rate_date'] !== '') ? $money['rate_date'] : $issue_date;

    if (erp_lock_refusal($issue_date) !== '') {
        return $fail(erp_notice_key('books_locked', array(erp_lock_date(), $issue_date)));
    }

    if (!erp_tx_begin()) {
        $error = erp_tx_error();
        $key = erp_notice_key_of($error, array(erp_notice_key('no_transaction')));

        return $fail(($key !== '') ? $key : $error);
    }

    $numbered = erp_next_number($series, 'sales_invoice', $issue_date);

    if (!$numbered['success']) {
        erp_tx_rollback();
        $key = erp_notice_key_of($numbered['error'], array(erp_notice_key('no_series'), erp_notice_key('series_unopened', array('sales_invoice'))));

        return $fail(($key !== '') ? $key : $numbered['error']);
    }

    $totals = $built['totals'];
    $sale = erp_order_sale_fields($order);
    $issued = erp_invoice_issue_state((int) $totals['grand_total'], $issue_date, $sale['payment_date']);

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

    // The order's own lines too: one that keeps why it was sold without tax
    // was sold by a shop that charges it.
    $no_tax_charged = erp_no_tax_charged_at_issue(pg_tax_switched_on(), erp_turkish_features(), array_merge(array_map(function ($line) {
        return array('vat_exemption_code' => erp_vat_line_exemption_code($line)) + $line;
    }, $built['lines']), $items), erp_order_invoice_notes($order));

    $head = array(
        'series' => $series,
        'numbered' => $numbered,
        'account_id' => $account_id,
        'order_id' => $order_id,
        'issue_date' => $issue_date,
        'money' => $money,
        'rate_date' => $rate_date,
        'totals' => $totals,
        'no_tax_charged' => $no_tax_charged,
        'issued' => $issued,
        'sale' => $sale,
        'notes' => erp_order_invoice_notes($order),
        'created_by' => (int) ($options['created_by'] ?? 0),
    );

    $written = erp_order_invoice_write($head, array(array('order_id' => $order_id, 'lines' => $built['lines'])));

    if ($written['invoice_id'] <= 0) {
        erp_tx_rollback();
        return $fail($written['error_key']);
    }

    $invoice_id = $written['invoice_id'];

    // The gift card part of the total was paid when the order was placed, so
    // the invoice does not wait for it: the account is credited and the credit
    // is allocated to the invoice, both inside this transaction. A sale paid
    // entirely by gift card is therefore issued and paid in the same breath.
    $gift_card = min((int) $totals['gift_card_total'], (int) $totals['grand_total']);

    if (($gift_card > 0) && !erp_settle_gift_card(array(
        'invoice_id' => $invoice_id,
        'account_id' => $account_id,
        'amount' => $gift_card,
        'currency' => $money['currency'],
        'exchange_rate' => $money['rate'],
        'exchange_rate_date' => $rate_date,
        'exchange_rate_source' => $money['source'],
        'doc_date' => $issue_date,
        'description' => $numbered['full'] . ' - ' . pg_log_lang(array('string' => 'Gift Card')),
        'created_by' => (int) ($options['created_by'] ?? 0),
    ))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // A return refunded as store credit before the invoice was written: the
    // gift card part it gave back is no credit of the customer's any more.
    $given_back = (pg_schema_has('order_refunds', 'notes') && pg_schema_has('order_returns', 'refund_method')) ? (int) db_value("SELECT COALESCE(SUM(f.amount_cents), 0)
        FROM order_returns r
        INNER JOIN order_refunds f ON f.order_id = r.order_id AND f.notes = CONCAT('Return request #', r.id)
        WHERE r.order_id = '" . $order_id . "' AND r.refund_method = 'credit' AND f.refund_type = 'return_gift_card'") : 0;

    if ((($given_back > 0) && !erp_store_credit_given(array(
            'invoice_id' => $invoice_id,
            'gift_card' => $given_back,
            'payment' => 0,
            'created_by' => (int) ($options['created_by'] ?? 0),
        )))
        || !erp_store_credit_catch_up($order_id, $invoice_id, (int) ($options['created_by'] ?? 0))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    if (!erp_account_refresh_balance($account_id)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // What the goods cost, for the margins; the order already moved the stock.
    if (!erp_stock_post_invoice($invoice_id, (int) ($options['created_by'] ?? 0))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    if (erp_query("UPDATE orders SET erp_invoice_id = '" . $invoice_id . "', erp_account_id = '" . $account_id . "'
        WHERE id = '" . $order_id . "'") === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    erp_event_invoice($invoice_id, 'erp.invoice.created');

    // Still under the order's lock: a note written before the invoice.
    $written_back = erp_order_invoice_take_waybill($order_id, $invoice_id);

    // The receipt the payment wrote before there was an invoice.
    erp_auto_receipt_tie($order_id, $invoice_id, (int) ($options['created_by'] ?? 0));

    // The money of an invoice returned in full before the order was restored.
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_restored.php');
    erp_order_let_go_money_move($order_id, $invoice_id, (int) ($options['created_by'] ?? 0));

    return array('success' => true, 'invoice_id' => $invoice_id, 'full_number' => $numbered['full'], 'error' => '', 'written_back' => $written_back);
}

/**
 * Whether the order's delivery note is tied to a newly written invoice: one
 * tied to none, or to an invoice since cancelled, is not invoiced.
 *
 * @param int         $invoice_id  The note's invoice_id
 * @param string|null $status      That invoice's status, null when missing
 * @return bool
 */
function erp_order_flow_waybill_takes_invoice($invoice_id, $status)
{
    return ((int) $invoice_id <= 0) || ($status === null) || ($status === false) || ((string) $status === 'cancelled');
}

/**
 * Tie the order's delivery notes to the invoice just written for the order,
 * and put what they know (ship date, carrier) onto the invoice where it is
 * still empty (erp_waybill_write_back()).
 *
 * An order has one invoice and a note for each address, so every open note
 * takes it. A note written before the invoice names none, an invoice since
 * cancelled (erp_order_flow_waybill_takes_invoice()), or one the restored
 * order let go of (erp_order_invoices_let_go()). Done by the invoice
 * writer, so every way an order is invoiced - the order screen's card,
 * Invoice an Order, the API, the till - ties them, not the card alone. A note
 * tied to a live invoice is left as it is.
 *
 * @param int  $order_id
 * @param int  $invoice_id  The order's new invoice
 * @param bool $write_back  Whether the invoice takes what the notes know; one of several orders does not
 * @return array  What went onto the invoice (erp_waybill_write_back()); empty when nothing
 */
function erp_order_invoice_take_waybill($order_id, $invoice_id, $write_back = true)
{
    if (!function_exists('erp_waybill_write_back')) {
        return array();
    }

    if (!function_exists('erp_order_invoices_let_go')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_restored.php');
    }

    $let_go = array_map('intval', array_column(erp_order_invoices_let_go($order_id), 'id'));
    $written_back = array();

    foreach ((array) db_items("SELECT id, invoice_id FROM erp_waybills
        WHERE order_id = '" . (int) $order_id . "' AND status <> 'cancelled'
        ORDER BY id ASC") as $waybill) {
        $old_invoice_id = (int) $waybill['invoice_id'];
        $old_status = ($old_invoice_id > 0) ? db_value("SELECT status FROM erp_invoices WHERE id = '" . $old_invoice_id . "' LIMIT 1") : null;

        if (!in_array($old_invoice_id, $let_go, true) && !erp_order_flow_waybill_takes_invoice($old_invoice_id, $old_status)) {
            continue;
        }

        if (erp_query("UPDATE erp_waybills SET invoice_id = '" . (int) $invoice_id . "', updated_at = '" . time() . "'
            WHERE id = '" . (int) $waybill['id'] . "' AND invoice_id = '" . $old_invoice_id . "'") === false) {
            continue;
        }

        // What the first note wrote stands; the next fills what is left.
        $written_back += $write_back ? (array) erp_waybill_write_back((int) $waybill['id']) : array();
    }

    return $written_back;
}

/* ------------------------------------------------- invoicing on its own */

/**
 * Whether an order is invoiced on its own at this moment, and if not, why.
 *
 * The store chooses the moment on the ERP settings card
 * (config.erp_auto_invoice_on): never, once the order is paid, or once it is
 * shipped. Pure, so the rules can be tested without a database; the caller
 * reads the order and the state of its last sales invoice.
 *
 * Paid means nothing more is owed at checkout: a gateway confirmed the
 * payment or a bank transfer was marked as received (both write paid_at) and
 * no part the gift cards left unpaid waits (orders.gift_card_short),
 * the customer put the order on their account (a sale on credit is invoiced
 * like a paid one: the invoice is what the account then owes), or a gift
 * card or a discount left nothing to pay. Shipped asks for no payment: the
 * invoice is due once the goods leave, whether or not the money is in.
 *
 * A counter sale is invoiced at the till as it is made, so it never waits
 * for this; a marketplace order stays a click on its screen until the
 * marketplace connectors hand the invoice back to the marketplace. An order
 * whose invoice was cancelled is left to the operator: whatever made them
 * cancel it, a second invoice is theirs to issue. An order kept out of the
 * list of orders to invoice (erp_order_kept_out()) - marked as invoiced
 * outside Pinegrap, or placed before the day the books start - is left alone
 * without a word: nobody waits for its invoice.
 *
 * The store can narrow it further (erp_auto_invoice_filters()): to orders
 * from an amount up - the whole sale the invoice states, a gift card
 * included, at the order's own rate in the home currency - and to buyers with a tax number. Any number counts (a VKN, a
 * TCKN, a VAT id abroad) except the final consumer's 11111111111, which an
 * e-Archive invoice carries for a buyer who gave none
 * (erp_edoc_final_consumer_tckn()).
 *
 * A contact card whose tax number is not the one on the account the invoice
 * would be written to holds the invoice (erp_order_tax_number_difference()):
 * the checkout writes a number typed later to the card, while the account,
 * and so the invoice and its e-document, keeps the one it was opened with.
 * Which of the two is right is the operator's to say, on the order screen.
 * So is an order that names another person than its customer's card
 * (erp_order_other_person()): the invoice would go to somebody the order does
 * not name. These two are the last word, so an order the store would not
 * invoice anyway, or not yet, says that first.
 *
 * @param string $setting           ERP_AUTO_INVOICE_ON
 * @param string $trigger           What just happened: 'order_paid' | 'order_shipped'
 * @param array  $order             orders row: status, type, paid_at, erp_on_account, total,
 *                                  gift_card_discount, erp_invoice_id, gift_card_short,
 *                                  erp_invoiced_outside (absent: none), order_date
 * @param string $invoice_status    Status of the order's last sales invoice, '' when it has none
 * @param array  $filters           tax_number_only (bool), min_total (minor units, 0 for none),
 *                                  marketplace (bool: marketplace orders too), books_start
 *                                  (erp_books_start_time(), 0 for none)
 * @param string $buyer_tax_number  The number the invoice would carry
 *                                  (erp_auto_invoice_buyer_tax_number()); read only when
 *                                  tax_number_only is on
 * @param bool   $tax_number_differs  The order goes by a tax number the account does not hold
 *                                    (erp_order_tax_number_difference())
 * @param bool   $other_person        The order names another person than the customer whose
 *                                    account it goes to (erp_order_other_person())
 * @return string  '' to invoice it now; otherwise the reason it is left alone:
 *                 off | trigger | status | counter_sale | marketplace |
 *                 invoiced | invoiced_outside | sent_again | before_books |
 *                 cancelled_before | below_minimum | no_tax_number | unpaid |
 *                 tax_number_differs | other_person
 */
function erp_auto_invoice_decision($setting, $trigger, $order, $invoice_status, $filters = array(), $buyer_tax_number = '', $tax_number_differs = false, $other_person = false)
{
    $setting = (string) $setting;

    if (!in_array($setting, array('order_paid', 'order_shipped'), true)) {
        return 'off';
    }

    if ((string) $trigger !== $setting) {
        return 'trigger';
    }

    if (!in_array((string) ($order['status'] ?? ''), erp_order_billable_statuses(), true)) {
        return 'status';
    }

    $type = (string) ($order['type'] ?? '');

    if ($type === 'local') {
        return 'counter_sale';
    }

    // Left to its screen unless the store invoices marketplace orders too
    // (11.0.62); then it is weighed like a web order.
    if (($type === 'marketplace') && empty($filters['marketplace'])) {
        return 'marketplace';
    }

    $invoice_status = (string) $invoice_status;

    if ((($invoice_status !== '') && ($invoice_status !== 'cancelled')) || ((int) ($order['erp_invoice_id'] ?? 0) > 0)) {
        return 'invoiced';
    }

    $kept_out = erp_order_kept_out($order, (int) ($filters['books_start'] ?? 0));

    if ($kept_out !== '') {
        return $kept_out;
    }

    if ($invoice_status === 'cancelled') {
        return 'cancelled_before';
    }

    // What the store never invoices on its own comes before the payment,
    // which only says "not yet".
    $min_total = (int) ($filters['min_total'] ?? 0);
    $sale = (int) ($order['total'] ?? 0) + (int) ($order['gift_card_discount'] ?? 0);

    // The minimum is kept in the home currency, while an order's amounts are
    // in the currency it was charged in: weighed at the order's own rate.
    if (function_exists('pg_order_base_amount')) {
        $sale = pg_order_base_amount($sale, $order);
    }

    if (($min_total > 0) && ($sale < $min_total)) {
        return 'below_minimum';
    }

    // An account without a number under a card that names one is the
    // difference below, not a buyer without a number; an order that names
    // another person waits whatever the number.
    if (!empty($filters['tax_number_only']) && !$tax_number_differs && !$other_person) {
        $number = preg_replace('/\s+/u', '', (string) $buyer_tax_number);

        if (($number === '') || ($number === '11111111111')) {
            return 'no_tax_number';
        }
    }

    if (($setting === 'order_paid')
        && ((int) ($order['paid_at'] ?? 0) <= 0)
        && ((int) ($order['erp_on_account'] ?? 0) !== 1)
        && ((int) ($order['total'] ?? 0) > 0)) {
        return 'unpaid';
    }

    // A part the gift cards left unpaid at completion: paid once the store
    // records it (pg_order_gift_card_short_paid()).
    if (($setting === 'order_paid') && ((int) ($order['gift_card_short'] ?? 0) > 0)) {
        return 'unpaid';
    }

    if ($tax_number_differs) {
        return 'tax_number_differs';
    }

    return $other_person ? 'other_person' : '';
}

/**
 * The store's two filters on the invoice it issues on its own (ERP settings
 * card, 2026.11.0, 11.0.58), whether it takes marketplace orders too
 * (11.0.62), and the moment the books start. Off and 0 before the steps have
 * run.
 *
 * @return array  tax_number_only (bool), min_total (minor units of the base currency),
 *                marketplace (bool), books_start (Unix time, 0 for none)
 */
function erp_auto_invoice_filters()
{
    return array(
        'tax_number_only' => defined('ERP_AUTO_INVOICE_TAX_NUMBER_ONLY') && ((int) ERP_AUTO_INVOICE_TAX_NUMBER_ONLY === 1),
        'min_total' => defined('ERP_AUTO_INVOICE_MIN_TOTAL') ? max(0, (int) ERP_AUTO_INVOICE_MIN_TOTAL) : 0,
        'marketplace' => defined('ERP_AUTO_INVOICE_MARKETPLACE') && ((int) ERP_AUTO_INVOICE_MARKETPLACE === 1),
        'books_start' => erp_books_start_time(erp_books_start_date()),
    );
}

/**
 * The tax number an order's invoice would carry.
 *
 * The invoice goes to the account the order names, or to the contact's
 * account (erp_invoice_from_order()), which a first invoice opens
 * from the contact with the order's number. So the account answers when there
 * is one, the sale (erp_sale_tax_number()) when there is not yet.
 *
 * @param array $order  orders row: erp_account_id, contact_id
 * @return string  '' when neither has one
 */
function erp_auto_invoice_buyer_tax_number($order)
{
    $account_id = erp_order_invoice_account_id($order);
    $contact_id = (int) ($order['contact_id'] ?? 0);

    if ($account_id > 0) {
        return trim((string) db_value("SELECT tax_number FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1"));
    }

    return erp_sale_tax_number($contact_id, $order);
}

/**
 * The account an order's invoice would be written to, as
 * erp_invoice_from_order_locked() picks it, without opening one: the account
 * the order names, else the contact's account. 0 when there is none yet, and
 * a first invoice then opens it from the contact card.
 *
 * @param array $order  orders row: erp_account_id, contact_id, order_date
 * @return int
 */
function erp_order_invoice_account_id($order)
{
    $account_id = (int) ($order['erp_account_id'] ?? 0);
    $contact_id = (int) ($order['contact_id'] ?? 0);

    if (($account_id <= 0) && ($contact_id > 0)) {
        $account_id = pg_contact_account_of_order($order)['id'];
    }

    return max(0, $account_id);
}

/**
 * Whether the tax number of an order is not the one on an account, as tax
 * numbers are matched (erp_edoc_account_norm(): letters and digits only,
 * upper case, the final consumer's 11111111111 as none). Only an order that
 * names a number can differ: one without says nothing, while an account
 * without a number under an order with one differs.
 *
 * @param string $contact_number  erp_sale_tax_number()
 * @param string $account_number  erp_accounts.tax_number
 * @return bool
 */
function erp_tax_numbers_differ($contact_number, $account_number)
{
    $contact = erp_edoc_account_norm('tax_number', $contact_number);

    return ($contact !== '') && ($contact !== erp_edoc_account_norm('tax_number', $account_number));
}

/**
 * An order that goes by a tax number other than the account its invoice
 * would be written to (erp_order_invoice_account_id()). The buyer may type
 * another number at a later checkout, and an existing account is used as it is (erp_account_for_contact()), so the
 * invoice and its e-document would carry the account's. Nothing differs
 * before the account exists: the first invoice opens it with the order's.
 *
 * @param array $order  orders row: erp_account_id, contact_id
 * @return array  empty when they agree; otherwise contact_id, contact_tax_number
 *                (the number the order goes by), on_order (it is the order's
 *                own, not the contact card's), account_id, account_tax_number, account_title, and own (the
 *                account is the contact's own, not one the order was billed to)
 */
function erp_order_tax_number_difference($order)
{
    $contact_id = (int) ($order['contact_id'] ?? 0);
    $account_id = erp_order_invoice_account_id($order);

    if (($contact_id <= 0) || ($account_id <= 0)) {
        return array();
    }

    $contact_number = erp_sale_tax_number($contact_id, $order);
    $account = db_item("SELECT id, title, tax_number, contact_id FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");

    if (!is_array($account) || !erp_tax_numbers_differ($contact_number, (string) $account['tax_number'])) {
        return array();
    }

    return array(
        'contact_id' => $contact_id,
        'contact_tax_number' => $contact_number,
        'on_order' => (pg_order_tax_own($order)['tax_number'] !== ''),
        'account_id' => $account_id,
        'account_tax_number' => trim((string) $account['tax_number']),
        'account_title' => trim((string) $account['title']),
        'own' => ((int) $account['contact_id'] === $contact_id),
    );
}

/**
 * What the order screen says of a tax number difference
 * (erp_order_tax_number_difference()): both numbers as stored and the
 * account's name. For the order screen only: the log and the bell, which are
 * kept and pushed to phones, take erp_auto_invoice_tax_number_reason().
 * Values go in raw; the screen escapes the text.
 *
 * An account the order is billed to, not the contact's own, may rightly
 * carry another number, and the text says so. Where the store invoices its
 * orders on its own, the text adds that it does not issue it on its own while
 * they differ; a later trigger runs the decision again.
 *
 * @param array $difference  contact_tax_number, on_order, account_tax_number, account_title, own
 * @param bool  $automatic   The store issues invoices on its own (ERP_AUTO_INVOICE_ON)
 * @return string
 */
function erp_order_tax_number_difference_text($difference, $automatic = false)
{
    $contact_number = trim((string) ($difference['contact_tax_number'] ?? ''));
    $account_number = trim((string) ($difference['account_tax_number'] ?? ''));
    $title = trim((string) ($difference['account_title'] ?? ''));
    $on_order = !empty($difference['on_order']);

    if (erp_edoc_account_norm('tax_number', $account_number) === '') {
        $vars = array($contact_number, $title);
        $text = $on_order
            ? lang(array('string' => 'The order was placed with the tax number {var:1}, but the account the invoice is written to, {var:2}, holds none. Issued now, the invoice goes out without one.', 'vars' => $vars))
            : lang(array('string' => 'The contact card gives the tax number {var:1}, but the account the invoice is written to, {var:2}, holds none. Issued now, the invoice goes out without one.', 'vars' => $vars));
    } else {
        $vars = array($contact_number, $title, $account_number);
        $text = $on_order
            ? lang(array('string' => 'The order was placed with the tax number {var:1}, but the account the invoice is written to, {var:2}, holds {var:3}. Issued now, the invoice carries {var:3}.', 'vars' => $vars))
            : lang(array('string' => 'The contact card gives the tax number {var:1}, but the account the invoice is written to, {var:2}, holds {var:3}. Issued now, the invoice carries {var:3}.', 'vars' => $vars));
    }

    if (array_key_exists('own', (array) $difference) && empty($difference['own'])) {
        $text .= ' ' . lang('The order is billed to this account, not to the contact\'s own, so a different number may be right.');
    }

    if ($automatic) {
        $text .= ' ' . lang('The store does not issue it on its own while the two differ: check them, then issue it here.');
    }

    return $text;
}

/**
 * Why an order with a tax number difference was not invoiced on its own, for
 * the site log and the panel bell. It names neither number: the log is never
 * deleted and the bell is pushed to phones, and a TCKN is a person's identity
 * number. The order screen shows both (erp_order_tax_number_difference_text()).
 *
 * @return string
 */
function erp_auto_invoice_tax_number_reason()
{
    return erp_notice_text(erp_notice_key('tax_number_differs'));
}

/**
 * Issue an order's invoice on its own, when this is the moment the store
 * chose (erp_auto_invoice_decision()).
 *
 * The invoice is the order screen's own step (erp_order_flow_run()), with
 * its gates: an order the screen would not offer it for - a buyer whose
 * account card lacks what the e-document provider needs, nobody to bill -
 * waits there with its reason, and the panel bell says which order and why
 * (erp_alert_auto_invoice_refused()). An order that goes by a tax number
 * the account does not hold is held the same way, its answer skipped
 * 'tax_number_differs' with the reason set (erp_order_tax_number_difference()),
 * and so is one that names another person than its customer's card, skipped
 * 'other_person' (erp_order_other_person()).
 * The e-document is not sent from here: making it official stays the order
 * screen's next step.
 *
 * Run where nothing else is half written: pg_erp_auto_invoice() keeps it out
 * of an open ERP transaction, because a refused invoice rolls back the whole
 * transaction and would take the caller's own work with it.
 *
 * @param int    $order_id
 * @param string $trigger  'order_paid' | 'order_shipped'
 * @return array ['done' => bool, 'skipped' => reason code or '',
 *                'invoice_id' => int, 'number' => string, 'error' => string,
 *                'error_key' => string ('error' as the bell keeps it)]
 */
function erp_auto_invoice_for_order($order_id, $trigger)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_other_person.php');

    $order_id = (int) $order_id;
    $trigger = (string) $trigger;
    $answer = array('done' => false, 'skipped' => '', 'invoice_id' => 0, 'number' => '', 'error' => '', 'error_key' => '');

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        $answer['skipped'] = 'missing';
        return $answer;
    }

    $last = erp_order_flow_invoice_row($order);
    $filters = erp_auto_invoice_filters();

    $answer['skipped'] = erp_auto_invoice_decision(
        defined('ERP_AUTO_INVOICE_ON') ? ERP_AUTO_INVOICE_ON : 'off',
        $trigger,
        $order,
        is_array($last) ? (string) $last['status'] : '',
        $filters,
        $filters['tax_number_only'] ? erp_auto_invoice_buyer_tax_number($order) : '',
        !empty(erp_order_tax_number_difference($order)),
        !empty(erp_order_other_person($order))
    );

    // Held for the operator: said in the log and on the bell, which name
    // neither number and no person; the order screen shows them.
    if ($answer['skipped'] === 'tax_number_differs') {
        $answer['error'] = erp_auto_invoice_tax_number_reason();
        $answer['error_key'] = erp_notice_key('tax_number_differs');

        return erp_auto_invoice_refuse($answer, $order);
    }

    if ($answer['skipped'] === 'other_person') {
        $answer['error_key'] = erp_notice_key('other_person');
        $answer['error'] = erp_notice_text($answer['error_key']);

        return erp_auto_invoice_refuse($answer, $order);
    }

    if ($answer['skipped'] !== '') {
        return $answer;
    }

    // What the screen would offer an operator, and nothing else. A step it
    // holds back carries the sentence the screen shows beside it.
    $state = erp_order_flow_state($order_id);
    $step = (is_array($state) && isset($state['steps']['invoice'])) ? $state['steps']['invoice'] : array();

    if (($step['action'] ?? '') !== 'invoice') {
        $answer['error'] = trim((string) ($step['reason'] ?? ''));
        $answer['error_key'] = (string) ($step['reason_key'] ?? '');

        if ($answer['error'] === '') {
            $answer['error_key'] = erp_notice_key('not_offered');
            $answer['error'] = erp_notice_text($answer['error_key']);
        }

        return erp_auto_invoice_refuse($answer, $order);
    }

    $result = erp_order_flow_run($order_id, 'invoice', 0);

    if (empty($result['success'])) {
        $answer['error'] = (string) ($result['error'] ?? '');
        $answer['error_key'] = (string) ($result['error_key'] ?? '');

        return erp_auto_invoice_refuse($answer, $order);
    }

    $invoice = db_item("SELECT id, full_number FROM erp_invoices WHERE id = '" . erp_invoice_for_order($order_id) . "' LIMIT 1");

    $answer['done'] = true;
    $answer['invoice_id'] = is_array($invoice) ? (int) $invoice['id'] : 0;
    $answer['number'] = is_array($invoice) ? (string) $invoice['full_number'] : '';

    $vars = array((string) $order['order_number'], $answer['number']);

    log_activity(($trigger === 'order_shipped')
        ? pg_log_lang(array('string' => 'Order (#{var:1}) was invoiced automatically once it was shipped: {var:2}.', 'vars' => $vars))
        : pg_log_lang(array('string' => 'Order (#{var:1}) was invoiced automatically once it was paid: {var:2}.', 'vars' => $vars)));

    return $answer;
}

/**
 * The answer of an automatic invoice that did not go through, said as a
 * refusal (erp_auto_invoice_refused()) unless the order has its invoice by
 * now. Two requests that invoice one order at once (two shipments recorded
 * together, the order screen's button beside the payment) both pass the
 * decision; the one that waited on the order's lock then finds the step
 * gone or the invoice already written. That is the order invoiced, not
 * refused, and it is answered as skipped 'invoiced' without a word.
 *
 * @param array $answer erp_auto_invoice_for_order()'s answer, error and error_key set
 * @param array $order  the orders row
 * @return array the answer
 */
function erp_auto_invoice_refuse($answer, $order)
{
    if (erp_invoice_for_order((int) ($order['id'] ?? 0)) > 0) {
        $answer['skipped'] = 'invoiced';
        $answer['error'] = '';
        $answer['error_key'] = '';

        return $answer;
    }

    $key = (string) ($answer['error_key'] ?? '');
    erp_auto_invoice_refused($order, ($key !== '') ? $key : $answer['error']);

    return $answer;
}

/**
 * Say that an order that was due its invoice did not get one: in the site
 * log, and once per order and reason on the panel bell of whoever may use
 * the ERP (erp_alert_auto_invoice_refused()). The log takes the reason in the
 * software language, also when a shopper's checkout tried; the bell keeps
 * its key and words it for each reader.
 *
 * @param array  $order   orders row
 * @param string $reason  What the order screen says, or why issuing failed:
 *                        its key (erp_notice_key()), or a text that has none
 * @return void
 */
function erp_auto_invoice_refused($order, $reason)
{
    $reason = trim((string) $reason);

    log_activity(pg_log_lang(array(
        'string' => 'Order (#{var:1}) could not be invoiced automatically: {var:2}',
        'vars' => array((string) ($order['order_number'] ?? ''), pg_staff_lang(function () use ($reason) {
            return erp_notice_text($reason);
        })),
    )));

    if (function_exists('erp_alert_auto_invoice_refused')) {
        erp_alert_auto_invoice_refused((int) ($order['id'] ?? 0), (string) ($order['order_number'] ?? ''), $reason);
    }
}

/**
 * The note an order's invoice is issued with, why it carries no tax: the
 * reverse charge of a VAT id VIES confirmed at checkout, with the id, the
 * time of the check and the consultation number (pg_vat_order_note()), or
 * "Tax-Exempt", as the receipt says it, for an order sold with the checkout's
 * box ticked, or the countries outside the shop's tax area it was delivered
 * to (pg_vat_outside_note()); '' for any other order. The note is written in
 * the language the invoice is printed in, the order's. A Turkish store's
 * document names its reason by the lines' exemption code, and the note goes
 * to GİB as the reason of two of them, so there the store writes it.
 *
 * @param array     $order   a row of orders; vat_lines and outside_countries
 *                           are read when it does not hold them
 * @param bool|null $turkish the store writes Turkish documents; null asks erp_turkish_features()
 * @return string
 */
function erp_order_invoice_notes($order, $turkish = null)
{
    if (!is_array($order) || !function_exists('pg_vat_order_note')) {
        return '';
    }

    // Shown while at least one line is without VAT by the reverse charge.
    if (!isset($order['vat_lines']) && ((int) ($order['id'] ?? 0) > 0)
        && (trim((string) ($order['vat_id'] ?? '')) !== '') && function_exists('pg_vat_order_lines')) {
        $order['vat_lines'] = pg_vat_order_lines((int) $order['id']);
    }

    $exempt = pg_vat_order_tax_mode($order['tax_exempt'] ?? '', (string) ($order['vat_id'] ?? '')) === 'exempt';
    $outside = $exempt ? array() : ($order['outside_countries'] ?? pg_vat_order_outside_countries((int) ($order['id'] ?? 0)));

    if (($exempt || $outside) && (($turkish === null) ? erp_turkish_features() : $turkish)) {
        $exempt = false;
        $outside = array();
    }

    if (!$exempt && !$outside && (trim((string) ($order['vat_id'] ?? '')) === '')) {
        return '';
    }

    return (string) pg_order_mail_lang($order, function () use ($order, $exempt, $outside) {
        if ($exempt) {
            return pg_order_exempt_in_part((int) ($order['id'] ?? 0)) ? pg_order_exempt_in_part_note() : lang('Tax-Exempt');
        }

        $note = pg_vat_order_note($order);

        return ($note !== '') ? $note : pg_vat_outside_note($outside);
    });
}

/**
 * The note a return of an order's invoice is issued with: the invoice's own
 * reason for no tax, while a line without tax comes back. Read from the order,
 * not from the invoice, whose note is the store's own once it is issued.
 *
 * @param int   $order_id
 * @param array $lines    the return's lines (tax_rate)
 * @return string
 */
function erp_order_return_notes($order_id, $lines)
{
    $untaxed = array_filter((array) $lines, function ($line) {
        return (float) ($line['tax_rate'] ?? 0) == 0;
    });

    if (((int) $order_id <= 0) || !$untaxed) {
        return '';
    }

    return erp_order_invoice_notes(db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'"));
}
