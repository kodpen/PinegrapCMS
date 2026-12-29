<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The delivery address of a subscription as the shop sees and changes it: the
 * addresses of a page of subscriptions (the Subscriptions screen's list, the
 * Site API, the assistants), and the address, its warnings and the form of
 * one subscription on the Subscriptions screen. Where a renewal goes and what
 * may be chosen is decided in includes/fn/subscription_address.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   A page of subscriptions
   --------------------------------------------------------------------------- */

/**
 * The address each of some subscriptions goes to (pg_subscription_address_of()),
 * by id; the first order's with its district. One that nothing more is sent
 * for has none: a product that is not sent, one collected at a pickup
 * location, a cancelled or ended subscription. Pure.
 *
 * @param array $stored     rows of id, user_id, status, address_book_id,
 *                          ship_to_id
 * @param array $entries    address_book rows by id
 * @param array $recipients ship_tos rows by id
 * @param array $pickups    pg_stock_pickup_method_locations() of their methods
 * @return array
 */
function pg_subscription_rows_addresses_of(array $stored, array $entries, array $recipients, array $pickups)
{
    $found = array();

    foreach ($stored as $row) {
        $first = $recipients[(int) $row['ship_to_id']] ?? null;

        if (((int) $row['ship_to_id'] <= 0) || !in_array((string) $row['status'], array('active', 'past_due', 'paused'), true)
            || isset($pickups[(int) ($first['shipping_method_id'] ?? 0)])) {
            continue;
        }

        $to = pg_subscription_address_of($row, $entries[(int) $row['address_book_id']] ?? null, $first, true);

        // An address book entry has no district; an order's recipient may.
        if ($to['source'] === 'first_order') {
            $to['address']['district'] = (string) ($first['district'] ?? '');
        }

        $found[(int) $row['id']] = $to;
    }

    return $found;
}

/**
 * Subscription rows with the address each goes to as delivery, null for none;
 * three queries a page.
 *
 * @param array $rows rows with id
 * @return array the rows, keys kept
 */
function pg_subscription_rows_addresses(array $rows)
{
    $ids = array_filter(array_map('intval', array_column($rows, 'id')));
    $found = array();

    if ($ids && pg_subscriptions_ready()) {
        $stored = (array) db_items("SELECT s.id, s.user_id, s.status, COALESCE(oi.ship_to_id, 0) AS ship_to_id, "
            . (pg_schema_has('subscriptions', 'address_book_id') ? 's.address_book_id' : 'NULL AS address_book_id') . "
            FROM subscriptions AS s
            LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
            WHERE s.id IN (" . implode(', ', $ids) . ")");
        $by_id = function ($table, $ids) {
            $ids = array_unique(array_filter(array_map('intval', $ids)));

            return $ids ? array_column((array) db_items("SELECT * FROM " . $table . " WHERE id IN (" . implode(', ', $ids) . ")"), null, 'id') : array();
        };
        $recipients = $by_id('ship_tos', array_column($stored, 'ship_to_id'));
        $found = pg_subscription_rows_addresses_of($stored, $by_id('address_book', array_column($stored, 'address_book_id')), $recipients,
            pg_stock_pickup_method_locations(array_column($recipients, 'shipping_method_id')));
    }

    foreach ($rows as $key => $row) {
        $rows[$key]['delivery'] = $found[(int) ($row['id'] ?? 0)] ?? null;
    }

    return $rows;
}

/* ---------------------------------------------------------------------------
   One subscription
   --------------------------------------------------------------------------- */

/**
 * Where a subscription goes and what else could be chosen.
 *
 * @param array $row the subscription: id, user_id, product_id
 * @return array|null to (pg_subscription_address_of()), options
 *                    (pg_subscription_address_options()), unsent: no shipping
 *                    method carries the product to the chosen address any
 *                    more; null when nothing more is sent for it
 */
function pg_subscription_address_shop_state($row)
{
    $id = (int) $row['id'];
    $to = pg_subscription_rows_addresses(array($row))[0]['delivery'];

    if (($to === null) || !pg_schema_has('subscriptions', 'address_book_id')) {
        return null;
    }

    $first = pg_subscription_address_first_recipient($id);

    return array(
        'to'      => $to,
        'options' => pg_subscription_address_options($row, $to, $first, null),
        'unsent'  => ($to['source'] === 'chosen')
            && (pg_subscription_address_method((int) $row['product_id'], $to['address'], is_array($first) ? $first : array())['shipping_method_id'] === 0)
            && !pg_subscription_address_method_ids((int) $row['product_id'], $to['address']),
    );
}

/**
 * The entries of its customer's address book a subscription can be sent to,
 * for a reader that chooses by them.
 *
 * @param array $row the subscription: id, user_id
 * @return array[] address_book rows; none when nothing more is sent for it
 */
function pg_subscription_address_choosable($row)
{
    if (((int) $row['user_id'] <= 0) || (pg_subscription_rows_addresses(array($row))[0]['delivery'] === null)) {
        return array();
    }

    return array_values(array_filter((array) db_items("SELECT * FROM address_book WHERE user = '" . (int) $row['user_id'] . "' ORDER BY ship_to_name, id"), function ($entry) use ($row) {
        return pg_subscription_address_check((int) $row['id'], (int) $entry['id'], null) === '';
    }));
}

/**
 * What choosing an address does to the amount, in the staff's words. Pure but
 * for the site's number and date form.
 *
 * @param array|null $change   pg_subscription_address_preview()
 * @param int        $charged  the amount charged now, minor units
 * @param string     $currency
 * @return string '' when nothing changes
 */
function pg_subscription_address_shop_amount_text($change, $charged, $currency)
{
    if (is_array($change) && empty($change['stays']) && ((string) $change['date'] === '')) {
        return lang(array(
            'string' => 'New amount: {var:1}. The customer is told its date at least {var:2} days before it is charged.',
            'vars'   => array(trim(pg_money_figure((int) $change['amount'] / 100, (string) $currency) . ' ' . (string) $currency), pg_subscription_price_notice_days()),
        ));
    }

    return pg_subscription_address_amount_text($change, $charged, $currency);
}

/**
 * The Delivery address fact of a subscription's page: the address, where it
 * comes from, and what the staff should know of it. Pure but for the
 * country's name.
 *
 * @param array $state pg_subscription_address_shop_state()
 * @return string HTML
 */
function pg_subscription_address_shop_fact($state)
{
    $to = $state['to'];
    $line = pg_subscription_address_line($to['address']);
    $icon = '<i class="bi bi-exclamation-triangle" aria-hidden="true"></i> ';
    $notes = array();

    if ($line === '') {
        $notes[] = $icon . h(lang('No delivery address is known for this subscription.'));
    } elseif (!empty($to['fell_back'])) {
        $notes[] = $icon . h(lang('The address chosen before is no longer in the customer\'s address book, so the subscription goes to the address of its first order again.'));
    } else {
        $notes[] = h(($to['source'] === 'chosen') ? lang('Chosen from the customer\'s address book') : lang('Address of the first order'));
    }

    if (!empty($state['unsent'])) {
        $notes[] = $icon . h(lang('No shipping method carries this product to this address any more. A renewal is still charged, and its order has no shipping method.'));
    }

    return h($line) . '<div class="small fg-secondary">' . implode('</div><div class="small fg-secondary">', $notes) . '</div>';
}

/**
 * The dialog that chooses another address: the customer's addresses as choice
 * cards, each with what it does to the amount; one that cannot be chosen says
 * why. Pure but for the country's name.
 *
 * @param array  $row   id, amount, currency
 * @param array  $state pg_subscription_address_shop_state()
 * @param string $token the form token's field
 * @return string HTML
 */
function pg_subscription_address_shop_dialog($row, $state, $token)
{
    $id = (int) $row['id'];
    $cards = '';
    $entries = 0;
    $offered = false;

    foreach ($state['options'] as $option) {
        $field = 'subscription_address_' . (int) $option['entry_id'];
        $refused = ((string) $option['code'] !== '');
        $entries += ((int) $option['entry_id'] > 0) ? 1 : 0;
        $offered = $offered || (!$refused && !$option['current']);
        $amount = pg_subscription_address_shop_amount_text($option['change'], (int) $row['amount'], (string) $row['currency']);
        $cards .= '
                            <div class="form-field form-field-card">
                                <input class="radio" type="radio" name="entry_id" value="' . (int) $option['entry_id'] . '" id="' . $field . '" aria-describedby="' . $field . '_help" required'
            . ($option['current'] ? ' checked' : ($refused ? ' disabled' : '')) . '>
                                <label class="pg-start-head" for="' . $field . '"><strong class="text-break">' . h($option['title']) . '</strong>'
            . ($option['current'] ? '<span class="pg-pill pg-tone-teal ms-0">' . h(lang('Current address')) . '</span>' : '')
            . '<span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>
                                <div class="form-text text-break" id="' . $field . '_help">' . h($option['line'])
            . (((int) $option['entry_id'] > 0) ? '<span class="d-block pg-start-note">' . h(lang(array('string' => 'Address number: {var:1}', 'vars' => array((int) $option['entry_id'])))) . '</span>' : '')
            . ($refused ? '<span class="d-block pg-start-note">' . h(pg_subscription_address_refusal_text($option['code'])) . '</span>' : '')
            . (($amount !== '') ? '<strong class="d-block">' . h($amount) . '</strong>' : '') . '</div>
                            </div>';
    }

    return '
            <dialog class="dialog dialog-lg" id="subscription_address_dialog" aria-labelledby="subscription_address_title">
                <form action="view_subscriptions.php?id=' . $id . h(pg_subscription_send_to_query()) . '" method="post" class="d-contents disable_shortcut">
                    ' . $token . '
                    <input type="hidden" name="id" value="' . $id . '">
                    <input type="hidden" name="action" value="address">
                    <div class="dialog-header">
                        <h5 class="dialog-title" id="subscription_address_title">' . h(lang('Delivery address')) . '</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                    </div>
                    <div class="dialog-body">
                        <p class="fg-secondary">' . h(($entries > 0)
        ? lang('The next renewals go to the address chosen here, as it stands in the customer\'s address book on that day.')
        : lang('No address is saved in the address book of this customer.')) . '</p>
                        <fieldset><legend class="visually-hidden">' . h(lang('Delivery address')) . '</legend><div class="pg-start pg-start-choice">' . $cards . '
                        </div></fieldset>
                    </div>
                    <div class="dialog-footer">
                        <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>' . ($offered ? '
                        <button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check-lg" aria-hidden="true"></i>' . h(lang('Save address')) . '</button>' : '') . '
                    </div>
                </form>
            </dialog>';
}

/**
 * Takes the address form of the Subscriptions screen. The caller has checked
 * the staff's right to the screen.
 *
 * @param int    $id       the subscription
 * @param mixed  $entry_id the posted choice; null or '' for none
 * @param string $detail   pg_subscription_operator_detail()
 * @return array done; text: plain text for the notice
 */
function pg_subscription_address_shop_change($id, $entry_id, $detail)
{
    if (!is_scalar($entry_id) || (preg_match('/^[0-9]{1,10}$/', (string) $entry_id) !== 1)) {
        return array('done' => false, 'text' => lang('Please choose a delivery address.'));
    }

    $answer = pg_subscription_address_set($id, (int) $entry_id, null, $detail);

    if ($answer['result'] === 'unchanged') {
        return array('done' => true, 'text' => lang('The subscription already goes to this address.'));
    }

    if ($answer['result'] !== 'done') {
        return array('done' => false, 'text' => $answer['reason']);
    }

    $text = lang('The delivery address of the subscription was changed.');
    $row = db_item("SELECT amount, currency FROM subscriptions WHERE id = '" . (int) $id . "'");

    if ($row) {
        $text .= ' ' . pg_subscription_address_shop_amount_text(pg_subscription_address_set_change($id, $row['amount'], $answer), (int) $row['amount'], (string) $row['currency']);
    }

    return array('done' => true, 'text' => trim($text));
}
