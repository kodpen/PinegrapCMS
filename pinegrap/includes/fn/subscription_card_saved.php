<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order that charges nothing today but sells a subscription saves the
 * card without a payment: whether the checkout's card method does so
 * (pg_subscription_checkout_card_step() decides), what the first renewal of
 * each line will charge and when, and the sentences the checkout, the
 * receipt and the order screen say about it.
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
 * The first renewal of a subscription that has had none: its date and the
 * amount it will charge. That is the row's own amount, unless a price change
 * reaches it first: a told one (price_notice), or the one the next daily run
 * will tell because the line was sold below the product's price. Pure but
 * for the default base currency.
 *
 * @param array       $row     status, amount, currency, period, next_charge_at,
 *                             created_at, renewed_count
 * @param array       $item    the order line: price, quantity, tax_total,
 *                             tax_rate, recurring_start_date,
 *                             recurring_number_of_payments, product_price,
 *                             selection_type, today (pg_subscription_price_today())
 * @param array       $notices pg_subscription_price_notices(), newest first
 * @param int         $now
 * @param string|null $base    BASE_CURRENCY_CODE when omitted
 * @return array|null at (unix time), amount (minor units); null when no
 *                    first renewal is ahead
 */
function pg_subscription_first_renewal($row, $item, array $notices, $now, $base = null)
{
    $at = (int) ($row['next_charge_at'] ?? 0);
    $amount = (int) ($row['amount'] ?? 0);

    if (!in_array((string) ($row['status'] ?? ''), array('active', 'past_due'), true)
        || ($at <= (int) $now)
        || ($amount <= 0)
        || ((int) ($row['renewed_count'] ?? 0) > 0)
        || (pg_subscription_renewal_payments_left($row, $item, 0) === 0)) {
        return null;
    }

    if (((string) ($item['selection_type'] ?? '') !== 'donation') && pg_subscription_price_comparable($row, $base)) {
        // The job runs once a day, so its next run is at most a day away.
        $plan = pg_subscription_price_notice_plan($row, $item, $item['today']['price'] ?? $item['product_price'] ?? 0,
            isset($notices[0]['amount']) ? $notices[0]['amount'] : null, (int) $now + 86400, $base, $notices);

        if ($plan !== null) {
            array_unshift($notices, $plan);
        }

        $amount = pg_subscription_price_on($amount, pg_subscription_price_open_notices($amount, $notices, date('Y-m-d', (int) $now)), date('Y-m-d', $at));
    }

    return array('at' => $at, 'amount' => $amount);
}

/**
 * The subscriptions an order's lines are about to become, before their rows
 * are written. Pure.
 *
 * @param array  $lines    pg_subscription_card_saved_lines()
 * @param string $currency the currency the lines are kept in
 * @param int    $now
 * @return array order item id => the fields pg_subscription_first_renewal() reads
 */
function pg_subscription_card_saved_rows($lines, $currency, $now)
{
    $rows = array();

    foreach (pg_subscription_checkout_lines($lines, 'store', '-') as $planned) {
        $charge = pg_subscription_first_charge($planned['item'], $planned['period'], $now);

        if ($charge['amount'] > 0) {
            $rows[$planned['item']['id']] = $charge + array(
                'status'        => 'active',
                'currency'      => (string) $currency,
                'period'        => $planned['period'],
                'created_at'    => (int) $now,
                'renewed_count' => 0,
            );
        }
    }

    return $rows;
}

/**
 * An order's recurring lines, as pg_subscription_checkout_lines() and the
 * renewal's price rules read them.
 *
 * @param int $order_id
 * @return array
 */
function pg_subscription_card_saved_lines($order_id)
{
    $lines = db_items(
        "SELECT
            oi.id AS order_item_id,
            oi.product_id,
            oi.price,
            oi.quantity,
            oi.tax_total," . (pg_schema_has('order_items', 'tax_rate') ? "
            oi.tax_rate," : "") . "
            oi.recurring_start_date,
            oi.recurring_payment_period,
            oi.recurring_number_of_payments,
            p.recurring,
            p.recurring_schedule_editable_by_customer,
            p.payment_period,
            p.number_of_payments,
            p.start AS start_days,
            p.selection_type,
            p.taxable,
            p.tax_rate AS product_tax_rate" . pg_shop_tax_class_sql('p.') . ",
            p.price AS product_price,
            " . pg_subscription_product_name_sql(false) . " AS product
        FROM order_items AS oi
        INNER JOIN products AS p ON p.id = oi.product_id
        WHERE (oi.order_id = '" . (int) $order_id . "') AND (p.recurring = '1')" . pg_order_item_active_sql('oi') . "
        ORDER BY oi.id ASC");

    return is_array($lines) ? $lines : array();
}

/**
 * A cart's lines with the payment schedule the order will be placed with. A
 * one-page checkout writes a product's own schedule only when it is posted
 * (express_order.php), counted from that day, unless the customer may change
 * it; a line no page wrote one for yet takes the product's too. Pure.
 *
 * @param array  $lines   pg_subscription_card_saved_lines()
 * @param bool   $express the page is a one-page checkout
 * @param string $today   Y-m-d
 * @return array
 */
function pg_subscription_card_saved_scheduled($lines, $express, $today)
{
    foreach ($lines as $key => $line) {
        $written = (string) $line['recurring_payment_period'] !== '';

        if ($written && (!$express || !empty($line['recurring_schedule_editable_by_customer']))) {
            continue;
        }

        $lines[$key]['recurring_payment_period'] = ((string) $line['payment_period'] !== '') ? (string) $line['payment_period'] : 'Monthly';
        $lines[$key]['recurring_number_of_payments'] = (int) $line['number_of_payments'];
        $lines[$key]['recurring_start_date'] = date('Y-m-d', strtotime($today . ' +' . max(0, (int) $line['start_days']) . ' days'));
    }

    return $lines;
}

/**
 * What the first renewal of each of an order's subscriptions will charge.
 *
 * @param int   $order_id
 * @param array $lines pg_subscription_card_saved_lines()
 * @param array $rows  the order's subscriptions rows by order item id; empty
 *                     while they are not written yet
 * @param int   $now
 * @return array list of item (order item id), product, at, amount
 */
function pg_subscription_card_saved_renewals($order_id, $lines, $rows, $now)
{
    $order = db_item("SELECT id, status, order_date" . (pg_order_charged_ready() ? ', charged_currency' : '') . (pg_schema_has('orders', 'prices_include_tax') ? ', prices_include_tax' : '') . " FROM orders WHERE id = '" . (int) $order_id . "'");
    $written = ($rows !== array());
    $lines = pg_subscription_lines_by_rule($lines, is_array($order) ? ($order['prices_include_tax'] ?? 0) : 0);

    if (!$written) {
        $rows = pg_subscription_card_saved_rows($lines, pg_subscription_order_currency(is_array($order) ? $order : array()), pg_subscription_order_at(is_array($order) ? $order : array(), $now));
    }

    // A checkout is the signed-in customer's own, and so is the price.
    if (!$written && pg_subscription_price_comparable(array('currency' => pg_subscription_order_currency(is_array($order) ? $order : array())))) {
        foreach ($lines as $key => $line) {
            $lines[$key]['product_price'] = pg_subscription_customer_price($order_id, defined('USER_CONTACT_ID') ? (int) USER_CONTACT_ID : 0, $line['product_id'], $line['product_price']);
        }
    }

    $renewals = array();

    foreach ($lines as $line) {
        $row = $rows[(int) $line['order_item_id']] ?? null;

        if (!is_array($row)) {
            continue;
        }

        $line['today'] = $written ? pg_subscription_price_today($row) : array_filter(array(
            'include_tax' => $line['include_tax'],
            'own_rate'    => $line['include_tax'] ? pg_subscription_own_rate(array('tax_rate' => $line['product_tax_rate']) + $line) : 0,
        )) + array(
            'price' => (string) $line['product_price'],
            'rate'  => (float) ($line['tax_rate'] ?? 0),
            'step'  => max(pg_order_money_step((int) $order_id), pg_currency_minor_step((string) $row['currency'])),
        );

        $first = pg_subscription_first_renewal($row, $line, $written ? pg_subscription_price_notices((int) $row['id']) : array(), $now);

        if ($first !== null) {
            $renewals[] = array('item' => (int) $line['order_item_id'], 'product' => (string) $line['product']) + $first;
        }
    }

    return $renewals;
}

/**
 * The renewals in words: "120,00 on 24.01.2027", and with more than one line
 * each with its product. Pure but for lang().
 *
 * @param array    $renewals pg_subscription_card_saved_renewals()
 * @param callable $money    amount => text
 * @param callable $date     unix time => text
 * @return string plain text
 */
function pg_subscription_card_saved_schedule(array $renewals, $money, $date)
{
    $parts = array();

    foreach ($renewals as $renewal) {
        $parts[] = lang(array('string' => '{var:1}: {var:2} on {var:3}', 'vars' => array(
            (string) $renewal['product'], call_user_func($money, $renewal['amount']), call_user_func($date, $renewal['at']))));
    }

    return implode('; ', $parts);
}

/**
 * The checkout's sentence above the card. Pure but for lang().
 *
 * @param array    $renewals pg_subscription_card_saved_renewals()
 * @param bool     $chosen   the page lets the customer change the schedule,
 *                           so no date can be promised yet
 * @param callable $money
 * @param callable $date
 * @return string plain text
 */
function pg_subscription_card_saved_checkout_words(array $renewals, $chosen, $money, $date)
{
    if ($chosen) {
        return lang('Nothing is charged today. Your card is saved and charged on the payment schedule you choose on this page.');
    }

    if ($renewals === array()) {
        return lang('Nothing is charged today. Your card is saved for the subscription.');
    }

    if (count($renewals) === 1) {
        return lang(array('string' => 'Nothing is charged today. Your card is saved and charged {var:1} on {var:2}.', 'vars' => array(
            call_user_func($money, $renewals[0]['amount']), call_user_func($date, $renewals[0]['at']))));
    }

    return lang(array('string' => 'Nothing is charged today. Your card is saved and charged as follows: {var:1}.', 'vars' => array(
        pg_subscription_card_saved_schedule($renewals, $money, $date))));
}

/**
 * The receipt's sentences. Pure but for lang().
 *
 * @param array    $renewals   the first renewals still ahead
 * @param string   $card_last4 '' when the payment service did not give them
 * @param callable $money
 * @param callable $date
 * @return string plain text
 */
function pg_subscription_card_saved_receipt_words(array $renewals, $card_last4, $money, $date)
{
    $text = ((string) $card_last4 !== '')
        ? lang(array('string' => 'Nothing was charged when the order was placed. Your card ending in {var:1} was saved.', 'vars' => array((string) $card_last4)))
        : lang('Nothing was charged when the order was placed. Your card was saved.');

    if (count($renewals) === 1) {
        return $text . ' ' . lang(array('string' => 'It will be charged {var:1} on {var:2}.', 'vars' => array(
            call_user_func($money, $renewals[0]['amount']), call_user_func($date, $renewals[0]['at']))));
    }

    return ($renewals === array())
        ? $text
        : $text . ' ' . lang(array('string' => 'It will be charged as follows: {var:1}.', 'vars' => array(pg_subscription_card_saved_schedule($renewals, $money, $date))));
}

/**
 * How those sentences write an amount of an order (in the order's own
 * currency, which the renewals are charged in) and a date.
 *
 * @param int $order_id
 * @return callable[] money, date
 */
function pg_subscription_card_saved_formats($order_id)
{
    $order = pg_order_charged_ready() ? db_item("SELECT charged_currency FROM orders WHERE id = '" . (int) $order_id . "'") : array();
    $order = is_array($order) ? $order : array();
    $format = pg_sw_default_date_format('date');

    return array(
        function ($amount) use ($order) {
            return pg_order_money($order, (int) $amount);
        },
        function ($at) use ($format) {
            return _pg_sw_short_date((int) $at, $format);
        },
    );
}

/**
 * Whether a checkout with nothing to pay today saves the card typed into it:
 * the card gateway's driver can, and the order has a line to renew.
 *
 * @param int        $order_id
 * @param array|null $lines pg_subscription_card_saved_lines() when already read
 * @return bool
 */
function pg_subscription_checkout_saves_card($order_id, $lines = null)
{
    $driver = pg_payment_order_driver('Credit/Debit Card');

    if (($driver === '') || ((int) $order_id <= 0) || !pg_subscriptions_ready()) {
        return false;
    }

    return pg_subscription_checkout_card_step(is_array($lines) ? $lines : pg_subscription_card_saved_lines($order_id),
        pg_payment_recurring_mode($driver), pg_payment_can($driver, 'save_card'), false) === 'save_card';
}

/**
 * The sentence a checkout page shows with the card while its total is 0.
 *
 * @param int    $order_id
 * @param string $page     'preview' (the order preview), 'express' (the
 *                         one-page checkout, which has the schedule fields of
 *                         a product whose schedule the customer may change) or
 *                         'widget' (the designed one, which has none)
 * @return string plain text, '' when the card would not be saved
 */
function pg_subscription_checkout_card_text($order_id, $page)
{
    $lines = pg_subscription_card_saved_scheduled(pg_subscription_card_saved_lines($order_id), $page !== 'preview', date('Y-m-d'));

    if (!pg_subscription_checkout_saves_card($order_id, $lines)) {
        return '';
    }

    $chosen = ($page === 'express') && (array_filter(array_column($lines, 'recurring_schedule_editable_by_customer')) !== array());
    list($money, $date) = pg_subscription_card_saved_formats($order_id);

    return pg_subscription_card_saved_checkout_words(
        $chosen ? array() : pg_subscription_card_saved_renewals($order_id, $lines, array(), time()), $chosen, $money, $date);
}

/**
 * The card a placed order saved without a payment: its subscriptions rows
 * hold it, and an order that totals 0 can have them no other way.
 *
 * @param int $order_id
 * @return array|null last4 ('' when not known), rows (by order item id); null
 *                    for none
 */
function pg_subscription_card_saved_of_order($order_id)
{
    if (!pg_subscriptions_ready() || ((int) $order_id <= 0)) {
        return null;
    }

    $rows = array();
    // The order keeps the digits of the card it was placed with; the rows
    // follow a card the customer changed to later.
    $last4 = (preg_match('/^\*+([0-9]{4})$/', (string) db_value("SELECT card_number FROM orders WHERE id = '" . (int) $order_id . "'"), $digits) === 1) ? $digits[1] : '';

    foreach ((array) db_items("SELECT s.id, s.order_item_id, s.status, s.period, s.amount, s.currency, s.next_charge_at, s.created_at, s.card_last4,
            (SELECT COUNT(*) FROM subscription_events AS e WHERE (e.subscription_id = s.id) AND (e.kind = 'renewed')) AS renewed_count
        FROM subscriptions AS s
        INNER JOIN orders AS o ON o.id = s.order_id
        WHERE (s.order_id = '" . (int) $order_id . "') AND (o.total <= 0) AND o.status IN ('complete', 'exported')
        ORDER BY s.id ASC") as $row) {
        $rows[(int) $row['order_item_id']] = $row;
        $last4 = ($last4 !== '') ? $last4 : (string) $row['card_last4'];
    }

    return ($rows === array()) ? null : array('last4' => $last4, 'rows' => $rows);
}

/**
 * The grey line of the order screen's Payment card for an order that saved
 * its card without a payment: that, then the card. The digits are named here
 * when the order itself keeps none (the payment service's message completed
 * it). Pure but for lang().
 *
 * @param array|null $saved     pg_subscription_card_saved_of_order()
 * @param string     $card_line the line as the order draws it, HTML
 * @return string HTML; $card_line when no card was saved
 */
function pg_subscription_card_saved_line_html($saved, $card_line)
{
    if ($saved === null) {
        return $card_line;
    }

    $card = trim((string) $card_line);

    if (($saved['last4'] !== '') && (strpos($card, $saved['last4']) === false)) {
        $card = h(lang(array('string' => 'Card ending {var:1}', 'vars' => array($saved['last4'])))) . (($card !== '') ? ' · ' . $card : '');
    }

    return h(lang('Card saved, nothing charged')) . (($card !== '') ? ' · ' . $card : '');
}

/**
 * The checkout's sentence for a page whose own layout file does not print it
 * ($card_saved_text): among the page's messages, naming the card when other
 * payment methods are offered beside it. Pure but for lang().
 *
 * @param string      $text     pg_subscription_checkout_card_text()
 * @param string|null $own_code the page's own layout file; null when the
 *                              generated layout, which prints it, draws the page
 * @param bool        $several  more than one payment method is offered
 * @return string HTML, '' for nothing to add
 */
function pg_subscription_card_saved_layout_message($text, $own_code, $several)
{
    if (((string) $text === '') || ($own_code === null) || (strpos((string) $own_code, 'card_saved_text') !== false)) {
        return '';
    }

    return '<p class="card_saved_message">' . ($several ? h(lang('Credit/Debit Card')) . ': ' : '') . h($text) . '</p>';
}

/**
 * pg_subscription_card_saved_layout_message() for a page: reads the layout
 * file render_layout() is about to include.
 *
 * @param string $text
 * @param int    $page_id
 * @param bool   $several
 * @return string
 */
function pg_subscription_card_saved_page_message($text, $page_id, $several)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $file = pg_layout_own_file(LAYOUT_DIRECTORY_PATH, $page_id, (int) db_value("SELECT layout_modified FROM page WHERE page_id = '" . (int) $page_id . "'"), pg_hosted());

    return pg_subscription_card_saved_layout_message($text, ($file === '') ? null : (string) file_get_contents($file), $several);
}
