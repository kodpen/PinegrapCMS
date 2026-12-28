<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The line a subscription is renewed by: its product, quantity and product
 * form answers. A subscription is sold on a line of its first order, and that
 * line holds until the subscription gets a line of its own: quantity and
 * line_answers of the subscriptions row, with its product_id. Both are NULL
 * until then. Every reader of the first order's line asks here, so what is
 * charged, sent and shown is one line. The first order itself is never
 * written: it says what was bought that day.
 *
 * The recipient and the payment schedule stay the first order's: an own line
 * changes neither.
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
 * Whether the upgrade has added the columns of a subscription's own line.
 *
 * @return bool
 */
function pg_subscription_line_ready()
{
    return pg_schema_has('subscriptions', 'quantity') && pg_schema_has('subscriptions', 'line_answers');
}

/**
 * The product and quantity a subscription's price is asked for without being
 * written, id => product_id and quantity, while a change's quote is worked
 * out (pg_subscription_change_quote()).
 *
 * @return array by reference
 */
function &pg_subscription_line_tried()
{
    static $tried = array();

    return $tried;
}

/**
 * The events that say what a subscription is charged from a date on: a price
 * change told, and a change of its product or quantity, whose amount the
 * customer agreed to. A change's event settles every notice before it
 * (pg_subscription_price_open_notices()); one that changed the answers alone
 * has no amount and is none of them.
 *
 * @param string $event the alias of subscription_events with its dot, or ''
 * @return string
 */
function pg_subscription_price_told_sql($event = '')
{
    return "((" . $event . "kind = 'price_notice') OR ((" . $event . "kind = 'changed') AND (" . $event . "amount > 0)))";
}

/**
 * The columns a query beside oi.* figures needs for pg_subscription_line_of(),
 * with a comma at the end; '' before the upgrade.
 *
 * @param string $subscription the alias of subscriptions
 * @param string $line         the alias of order_items
 * @return string
 */
function pg_subscription_line_columns_sql($subscription = 's', $line = 'oi')
{
    return pg_subscription_line_ready()
        ? $subscription . '.quantity AS own_quantity, ' . $subscription . '.product_id AS own_product_id, ' . $line . '.product_id AS first_product_id, '
        : '';
}

/**
 * Whether a subscription's product is another than the first order's line's,
 * as SQL; '0' before the upgrade. Only an own line can say so: without one
 * the first order's line is read whatever the row holds.
 *
 * @param string $subscription the alias of subscriptions
 * @param string $line         the alias of order_items
 * @return string
 */
function pg_subscription_line_other_product_sql($subscription = 's', $line = 'oi')
{
    return pg_subscription_line_ready()
        ? '((' . $subscription . '.quantity IS NOT NULL) AND (' . $subscription . '.product_id <> ' . $line . '.product_id))'
        : '0';
}

/**
 * The first order's line as the subscription is renewed by it now. Without an
 * own quantity it comes back untouched. With another one than its own, its
 * tax is the cart's at the rate it was sold at, and where that was not stored
 * its share by the quantity; where the product is another one, the line is
 * made of today's price and tax rate, as the first order says nothing of that
 * product. Pure.
 *
 * @param array      $line     price, quantity, tax_total, tax_rate when
 *                             stored, include_tax
 * @param int|null   $quantity the subscription's own; null for none
 * @param array|null $today    for another product than the line's:
 *                             pg_subscription_price_today(); null where it is
 *                             the line's own product
 * @param int        $step     the smallest unit of the money, in hundredths;
 *                             $today's where that is given
 * @return array the line
 */
function pg_subscription_line_of($line, $quantity, $today = null, $step = 1)
{
    if ($quantity === null) {
        return $line;
    }

    $first = max(1, (int) ($line['quantity'] ?? 1));
    $line['quantity'] = max(1, (int) $quantity);

    if ($today === null) {
        if ($line['quantity'] === $first) {
            return $line;
        }

        $step = max(1, (int) $step);
        // Its tax is no share of its order's any more: a price that moves is
        // taxed anew (pg_subscription_price_amount()).
        $line['taxed_anew'] = true;
        $line['tax_total'] = (isset($line['tax_rate']) && ($line['tax_rate'] !== ''))
            ? (int) pg_order_line_taxes(array(array('amount' => (int) round((float) $line['price']) * $line['quantity'], 'rate' => (float) $line['tax_rate'])), $step, $line['include_tax'] ?? 0)[0]
            : (int) round((float) ($line['tax_total'] ?? 0) * $line['quantity'] / $first / $step) * $step;

        return $line;
    }

    $rate = (float) ($today['rate'] ?? 0);
    $step = max(1, (int) ($today['step'] ?? 1));
    $line['price'] = pg_subscription_unit_price($today['price'] ?? 0, $today);
    $line['tax_total'] = (int) pg_order_line_taxes(array(array('amount' => $line['price'] * $line['quantity'], 'rate' => $rate)), $step,
        $line['include_tax'] ?? ($today['include_tax'] ?? 0))[0];
    $line['tax_rate'] = $rate;

    return $line;
}

/**
 * pg_subscription_line_of() for a row of a query that read
 * pg_subscription_line_columns_sql(); done once, a second call changes
 * nothing. Where today's price is not known (the product is gone) the first
 * order's price stands in for another product's too. Pure.
 *
 * @param array      $row
 * @param array|null $today pg_subscription_price_today()
 * @return array
 */
function pg_subscription_line_of_row($row, $today)
{
    if (!isset($row['own_quantity'])) {
        return $row;
    }

    $other = (int) ($row['own_product_id'] ?? 0) !== (int) ($row['first_product_id'] ?? 0);

    $quantity = (int) $row['own_quantity'];
    unset($row['own_quantity']);

    return pg_subscription_line_of($row, $quantity, $other ? $today : null, (int) ($today['step'] ?? 1));
}

/**
 * How many of its product a subscription renews, for a screen.
 *
 * @param int|string $quantity
 * @return string plain text, '' for a single one
 */
function pg_subscription_quantity_text($quantity)
{
    return ((int) $quantity > 1) ? lang(array('string' => 'Quantity: {var:1}', 'vars' => array((int) $quantity))) : '';
}

/**
 * The item of pg_subscription_renewal_first_order() as the subscription's own
 * line, with the product's code and the own answers.
 *
 * @param array $row  the subscriptions row
 * @param array $item the first order's line, with today
 * @return array
 */
function pg_subscription_line_own_item($row, $item)
{
    $answers = pg_subscription_line_answers($row['line_answers'] ?? null);

    if ($answers !== null) {
        $item['answers'] = $answers;
    }

    if (!isset($row['quantity'])) {
        return $item;
    }

    $other = (int) $row['product_id'] !== (int) $item['product_id'];
    $item = pg_subscription_line_of($item, (int) $row['quantity'], $other ? ($item['today'] ?? null) : null, (int) ($item['today']['step'] ?? 1));

    if ($other) {
        $item['product_id'] = (int) $row['product_id'];
        $item['product_name'] = (string) db_value("SELECT name FROM products WHERE id = '" . (int) $row['product_id'] . "'");
    }

    return $item;
}

/**
 * A subscription's own product form answers. Pure.
 *
 * @param string|null $stored subscriptions.line_answers
 * @return array[]|null null where the first order's answers hold; else a list
 *                      of field_id, name, type, data, unit (form_data's
 *                      quantity_number: 0 for the whole line, else which
 *                      piece of it)
 */
function pg_subscription_line_answers($stored)
{
    if ($stored === null) {
        return null;
    }

    $rows = json_decode((string) $stored, true);
    $answers = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        if (!is_array($row) || ((int) ($row['field_id'] ?? 0) <= 0)) {
            continue;
        }

        $answers[] = array(
            'field_id' => (int) $row['field_id'],
            'name'     => (string) ($row['name'] ?? ''),
            'type'     => (string) ($row['type'] ?? ''),
            'data'     => (string) ($row['data'] ?? ''),
            'unit'     => min(127, max(0, (int) ($row['unit'] ?? 0))),
        );
    }

    return $answers;
}

/**
 * Writes a subscription's own answers to the line of a renewal order. A field
 * deleted since keeps its answer under the name it was asked by.
 *
 * @param array[] $answers  pg_subscription_line_answers()
 * @param int     $order_id the renewal order
 * @param int     $line_id  its line
 * @return bool false when one could not be written
 */
function pg_subscription_line_answers_write(array $answers, $order_id, $line_id)
{
    foreach ($answers as $answer) {
        if (!db_q("INSERT INTO form_data (order_id, order_item_id, form_field_id, data, quantity_number, name, type) VALUES (?, ?, ?, ?, ?, ?, ?)", array(
            (int) $order_id, (int) $line_id, $answer['field_id'], $answer['data'], $answer['unit'], mb_substr($answer['name'], 0, 100),
            in_array($answer['type'], array('date', 'date and time', 'html', 'time'), true) ? $answer['type'] : 'standard'))) {
            return false;
        }
    }

    return true;
}
