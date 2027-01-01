<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an order's receipt adds to its lines, on the receipt page, in its
 * plain text and in the receipt e-mail: for a line that sells a membership
 * the member number and where the membership is opened, and for a
 * subscription nothing charges again, that it will not renew by itself, or
 * whose card was saved without a payment, when it is first charged; for a
 * booking's deposit the service, day and hour it holds, and for a bundle the
 * products it held when it was sold. The second is told to the store too: a bell row, an activity log line and the
 * order screen's notice.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_saved.php');

/**
 * Whether nothing runs renewals on the gateway an order's card was typed for:
 * a driver without a recurring mode (iyzico with stored-card renewals off)
 * or Stripe (classic), which makes no recurring profile. The other legacy
 * gateways make one; with no gateway the store charges the card by hand. Pure.
 *
 * @param string $payment_method orders.payment_method
 * @param string $gateway        the Payment Gateway setting
 * @param string $driver         pg_payment_order_driver(), '' for a legacy gateway
 * @param string $recurring_mode pg_payment_recurring_mode() of that driver
 * @return bool
 */
function pg_order_receipt_gateway_renews_nothing($payment_method, $gateway, $driver, $recurring_mode)
{
    if (((string) $payment_method !== 'Credit/Debit Card') || ((string) $gateway === '')) {
        return false;
    }

    return ((string) $driver !== '') ? ((string) $recurring_mode === '') : ((string) $gateway === 'Stripe');
}

/**
 * Whether nothing charges the next payments of an order that was charged,
 * asked of the service that took its payment (pg_payment_provider_known()),
 * never of the gateway the store has now. False when that service is not
 * known: an older gateway, which makes a profile of its own, an order from
 * before the column, a bank transfer. Pure over the registered drivers.
 *
 * Asked for lines that have no subscription and no profile. While the order is
 * being placed its subscription is not made yet, so the service's recurring
 * mode answers; afterwards the missing subscription does, whatever the
 * service's switch says by then.
 *
 * @param array  $order          payment_method, transaction_id, payment_driver
 * @param string $recurring_mode pg_payment_recurring_mode() of that service now
 * @param bool   $placing        the order is being completed by this request
 * @return bool
 */
function pg_order_receipt_charge_renews_nothing(array $order, $recurring_mode, $placing)
{
    // Stripe (classic): a charge of its own, no driver and no profile.
    if ((pg_payment_provider_key($order['payment_driver'] ?? '') === '')
        && ((string) ($order['payment_method'] ?? '') === 'Credit/Debit Card')
        && (strpos(trim((string) ($order['transaction_id'] ?? '')), 'ch_') === 0)) {
        return true;
    }

    if (pg_payment_provider_known($order) === '') {
        return false;
    }

    return $placing ? ((string) $recurring_mode === '') : ((string) $recurring_mode !== 'psp');
}

/**
 * The lines of an order that still have a payment to come and nothing to
 * charge it: no recurring profile, no subscription, and more payments than the
 * order itself took. Pure.
 *
 * @param array $lines      pg_order_receipt_note_lines(), subscription_id with
 *                          them when known
 * @param int   $order_date
 * @param bool  $charged    the order took a payment: only lines sold with a
 *                          schedule count, as a product may have become a
 *                          subscription after the order
 * @return array
 */
function pg_order_receipt_lines_to_renew(array $lines, $order_date, $charged)
{
    return array_values(array_filter($lines, function ($line) use ($order_date, $charged) {
        return !($charged && ((string) ($line['recurring_payment_period'] ?? '') === ''))
            && ((string) ($line['recurring_profile_id'] ?? '') === '')
            && ((int) ($line['subscription_id'] ?? 0) <= 0)
            && (pg_subscription_renewal_payments_left(array('created_at' => (int) $order_date), $line, 0) !== 0);
    }));
}

/**
 * Whether the subscription an order sold will not renew: the store charges
 * the renewals itself and the order charged nothing and kept no card, or
 * nothing charges them on the service of the order. Decided
 * by pg_subscription_checkout_card_step(), which answers 'save_card' for a
 * card that could be kept and 'no_renewal' for none. Pure.
 *
 * @param array  $lines          rows: recurring, price, quantity (the units
 *                               still held; absent counts as held)
 * @param string $recurring_mode pg_payment_recurring_mode() of the order's driver
 * @param bool   $card_saved     a card was kept for the order
 * @param bool   $charged_today  the order took a payment
 * @param bool   $renews_nothing pg_order_receipt_gateway_renews_nothing(), or
 *                               pg_order_receipt_charge_renews_nothing() for
 *                               an order that was charged
 * @return bool
 */
function pg_order_receipt_will_not_renew(array $lines, $recurring_mode, $card_saved, $charged_today, $renews_nothing = false)
{
    $held = array_filter($lines, function ($line) {
        return (int) ($line['quantity'] ?? 1) > 0;
    });

    return (($recurring_mode === 'store') || ($renews_nothing && !$card_saved))
        && (pg_subscription_checkout_card_step($held, $recurring_mode, $card_saved, $charged_today) === 'no_renewal');
}

/**
 * What the receipt says under each line that sells a membership. Nothing for
 * an order that is not completed, a line returned in full, a membership that
 * waits or a buyer without a member number. Pure.
 *
 * @param array $lines  rows: order_item_id, membership_renewal, quantity (the
 *                      units still held)
 * @param array $member completed (bool), waits (bool), number (string),
 *                      number_shown (bool), account (bool: the account the
 *                      order went to holds the membership), url (the page a
 *                      membership is opened on, '' for none), ended (its last
 *                      day when that is over, Y-m-d, '' or absent while it runs)
 * @return array order item id => array(number, where: 'account', 'page',
 *               'ended' or '', url; with 'ended' the last day in ended)
 */
function pg_order_receipt_member_lines(array $lines, array $member)
{
    if (empty($member['completed']) || !empty($member['waits']) || ((string) $member['number'] === '')) {
        return array();
    }

    $note = array('number' => !empty($member['number_shown']) ? (string) $member['number'] : '', 'where' => '', 'url' => '');

    if (!empty($member['account'])) {
        $note['where'] = 'account';
    } elseif (($note['number'] !== '') && ((string) $member['url'] !== '')) {
        $note['where'] = 'page';
        $note['url'] = (string) $member['url'];
    }

    if (($note['number'] === '') && ($note['where'] === '')) {
        return array();
    }

    if ((string) ($member['ended'] ?? '') !== '') {
        $note = array('number' => $note['number'], 'where' => 'ended', 'url' => '', 'ended' => (string) $member['ended']);
    }

    $notes = array();

    foreach ($lines as $line) {
        if (pg_order_access_membership_units(array($line)) > 0) {
            $notes[(int) $line['order_item_id']] = $note;
        }
    }

    return $notes;
}

/**
 * Whether the receipt being drawn writes the member number out. For an order
 * tied to an account: to the account's own session, to the page of the order
 * that opened the account, and in an e-mail that goes to the account's own
 * address. For a guest order: in its e-mail, and on its page the number the
 * order itself gave. Pure.
 *
 * @param array $reader audience (pg_order_receipt_audience()), user_id (the
 *                      order's account, 0 for none), viewer_id (the signed-in
 *                      user, 0 for none), opened_id (the account this order
 *                      opened, 0 for none), sent_to (the order's billing
 *                      e-mail), account_email, number, reference_code
 * @return bool
 */
function pg_order_receipt_member_number_shown(array $reader)
{
    $mailed = ($reader['audience'] !== 'screen');
    $user_id = (int) $reader['user_id'];

    if ($user_id <= 0) {
        return $mailed
            || (((string) $reader['number'] !== '') && ((string) $reader['number'] === (string) $reader['reference_code']));
    }

    if ($mailed) {
        $sent_to = mb_strtolower(trim((string) $reader['sent_to']));

        return ($sent_to !== '') && ($sent_to === mb_strtolower(trim((string) $reader['account_email'])));
    }

    return ($user_id === (int) $reader['viewer_id']) || ($user_id === (int) $reader['opened_id']);
}

/**
 * The membership a contact holds once an order's lines are carried out, as
 * pg_order_complete_line_membership() writes it: the receipt e-mail is drawn
 * before that. Pure.
 *
 * @param array|null $contact        member_id, expiration_date
 * @param array      $lines          rows: membership_renewal, quantity
 * @param string     $reference_code the order's
 * @param string     $today          Y-m-d
 * @return array|null
 */
function pg_order_receipt_member_after($contact, array $lines, $reference_code, $today)
{
    if (!is_array($contact)) {
        return null;
    }

    foreach ($lines as $line) {
        if (pg_order_access_membership_units(array($line)) > 0) {
            $contact['expiration_date'] = pg_order_membership_renewal_until($contact['member_id'], $contact['expiration_date'], $line['membership_renewal'], $line['quantity'], $today);
            $contact['member_id'] = ((string) $contact['member_id'] !== '') ? $contact['member_id'] : (string) $reference_code;
        }
    }

    return $contact;
}

/**
 * Whether the text being drawn of an order comes before its lines gave their
 * membership days: the receipt e-mails do. The page reads what was given, and
 * so does the e-mail pg_account_opening_order_mail() draws once the lines are
 * carried out, which says so with $given.
 *
 * @param bool|null $given true once the lines gave, false to end it, null to ask
 * @return bool
 */
function pg_order_receipt_before_lines($given = null)
{
    static $lines_gave = false;

    if ($given !== null) {
        $lines_gave = (bool) $given;
    }

    return !$lines_gave && (pg_order_receipt_audience() !== 'screen');
}

/**
 * Remembers that this request kept a card for an order without a payment,
 * or asks it: the subscription rows are written after the receipt e-mail.
 *
 * @param int    $order_id
 * @param bool   $saved      true to set it
 * @param string $card_last4 the card's last four digits, '' when not known
 * @return string|null the digits kept with it, null for no such card
 */
function pg_order_receipt_card_saved($order_id, $saved = false, $card_last4 = '')
{
    static $orders = array();

    if ($saved) {
        $orders[(int) $order_id] = (preg_match('/^[0-9]{4}$/', (string) $card_last4) === 1) ? (string) $card_last4 : '';
    }

    return $orders[(int) $order_id] ?? null;
}

/**
 * What the receipt says of a card the order saved without a payment: that
 * nothing was charged, the card, and what its first renewals will charge.
 *
 * @param int $order_id
 * @return string plain text, '' for an order that saved none
 */
function pg_order_receipt_card_saved_text($order_id)
{
    $now_saved = pg_order_receipt_card_saved($order_id);
    $saved = ($now_saved !== null) ? array('last4' => $now_saved, 'rows' => array()) : pg_subscription_card_saved_of_order($order_id);

    if ($saved === null) {
        return '';
    }

    list($money, $date) = pg_subscription_card_saved_formats($order_id);

    return pg_subscription_card_saved_receipt_words(
        pg_subscription_card_saved_renewals($order_id, pg_subscription_card_saved_lines($order_id), $saved['rows'], time()),
        $saved['last4'], $money, $date);
}

/**
 * An order's lines with the units still held, for the notes.
 *
 * @param int $order_id
 * @return array rows: order_item_id, quantity, price, the schedule's columns,
 *               recurring_profile_id, recurring, membership_renewal
 */
function pg_order_receipt_note_lines($order_id)
{
    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.quantity,
            order_items.price,
            order_items.recurring_payment_period,
            order_items.recurring_number_of_payments,
            order_items.recurring_start_date,
            order_items.recurring_profile_id,
            products.recurring,
            products.membership_renewal
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND ((products.recurring = '1') OR (products.membership_renewal > 0))" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    return (is_array($lines) && ($lines !== array()))
        ? pg_order_folder_access_held($lines, pg_credit_points_order_refunded($order_id)['returned'])
        : array();
}

/**
 * Whether a placed order holds a subscription that will not renew. A line a
 * legacy gateway made a profile for renews there, and an order that has a
 * subscription row has its card.
 *
 * @param int        $order_id
 * @param array|null $lines   pg_order_receipt_note_lines() when already read
 * @param bool       $placing the order is being completed by this request, so
 *                            its subscriptions are not made yet
 * @return bool
 */
function pg_order_receipt_no_renewal($order_id, $lines = null, $placing = false)
{
    $order_id = (int) $order_id;
    $order = db_item("SELECT status, total, payment_method, transaction_id, order_date" . pg_payment_provider_select() . " FROM orders WHERE id = '$order_id'");

    if (!is_array($order) || !in_array((string) $order['status'], array('complete', 'exported'), true)) {
        return false;
    }

    $charged = (int) $order['total'] > 0;
    $lines = pg_order_receipt_lines_to_renew(is_array($lines) ? $lines : pg_order_receipt_note_lines($order_id), (int) $order['order_date'], $charged);

    if (!pg_subscription_checkout_priced_lines($lines)) {
        return false;
    }

    if ($charged) {
        return pg_order_receipt_charged_no_renewal($order_id, $order, $lines, $placing);
    }

    $driver = pg_payment_order_driver((string) $order['payment_method']);

    $card_saved = (pg_order_receipt_card_saved($order_id) !== null)
        || (pg_subscriptions_ready() && ((int) db_value("SELECT COUNT(*) FROM subscriptions WHERE order_id = '$order_id'") > 0))
        || ((int) db_value("SELECT COUNT(*) FROM order_items WHERE (order_id = '$order_id') AND (recurring_profile_id <> '')") > 0);

    $recurring_mode = ($driver !== '') ? pg_payment_recurring_mode($driver) : '';
    $gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? (string) ECOMMERCE_PAYMENT_GATEWAY : '';

    return pg_order_receipt_will_not_renew($lines, $recurring_mode, $card_saved, false,
        pg_order_receipt_gateway_renews_nothing($order['payment_method'], $gateway, $driver, $recurring_mode));
}

/**
 * pg_order_receipt_no_renewal() for an order that was charged.
 *
 * @param int   $order_id
 * @param array $order   payment_method, transaction_id, payment_driver,
 *                       order_date
 * @param array $lines   pg_order_receipt_lines_to_renew()
 * @param bool  $placing as there
 * @return bool
 */
function pg_order_receipt_charged_no_renewal($order_id, array $order, array $lines, $placing)
{
    $order_id = (int) $order_id;
    $service = pg_payment_provider_known($order);

    if (!pg_order_receipt_charge_renews_nothing($order, ($service !== '') ? pg_payment_recurring_mode($service) : '', $placing)) {
        return false;
    }

    if (pg_subscriptions_ready()) {
        // A renewal's own order repeats the line of the subscription it was
        // charged for.
        if ((int) db_value("SELECT COUNT(*) FROM subscription_events WHERE (order_id = '$order_id') AND (kind = 'renewed')") > 0) {
            return false;
        }

        $rows = array_column((array) db_items("SELECT id, order_item_id FROM subscriptions WHERE order_id = '$order_id'"), 'id', 'order_item_id');

        foreach ($lines as $index => $line) {
            $lines[$index]['subscription_id'] = (int) ($rows[(int) $line['order_item_id']] ?? 0);
        }

        $lines = pg_order_receipt_lines_to_renew($lines, (int) $order['order_date'], true);
    }

    return pg_order_receipt_will_not_renew($lines, '', false, true, true);
}

/**
 * Who pays if the buyer sends the goods back, for the order's e-mail: the
 * buyer keeps it there. Told of an order that sends goods, gift cards aside.
 *
 * @param int $order_id
 * @return string plain text, '' for none
 */
function pg_order_receipt_return_shipping($order_id)
{
    $text = (pg_order_receipt_audience() !== 'screen') ? pg_return_shipping_terms() : '';

    if ($text === '') {
        return '';
    }

    $goods = db_value(
        "SELECT COUNT(*)
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (order_items.ship_to_id > 0)
            AND (COALESCE(products.gift_card, 0) = 0)" . pg_order_item_active_sql());

    return ((int) $goods > 0) ? $text : '';
}

/**
 * What an order's receipt adds to its lines. No member line where the receipt
 * reads the same for every address (pg_account_opening_same_receipt()).
 *
 * @param int $order_id
 * @return array members (pg_order_receipt_member_lines()), no_renewal (bool),
 *               card_saved (pg_order_receipt_card_saved_text()),
 *               return_shipping (pg_order_receipt_return_shipping()),
 *               withdrawal_url (pg_withdrawal_receipt_url()),
 *               booking (pg_booking_deposit_of_order(), null for none),
 *               contents (pg_bundle_order_contents())
 */
function pg_order_receipt_notes($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');

    $order_id = (int) $order_id;
    $lines = pg_order_receipt_note_lines($order_id);
    $notes = array('members' => array(), 'no_renewal' => false, 'card_saved' => '', 'return_shipping' => pg_order_receipt_return_shipping($order_id), 'withdrawal_url' => pg_withdrawal_receipt_url($order_id), 'booking' => pg_booking_deposit_of_order($order_id), 'contents' => pg_bundle_order_contents($order_id));

    if ($lines === array()) {
        return $notes;
    }

    // The e-mails are drawn while the order is being placed.
    $notes['no_renewal'] = pg_order_receipt_no_renewal($order_id, $lines, pg_order_receipt_audience() !== 'screen');
    $notes['card_saved'] = pg_subscription_checkout_priced_lines($lines) ? pg_order_receipt_card_saved_text($order_id) : '';

    // Membership days that wait for the payment have not been given yet.
    $waiting = array_column(pg_order_paid_access_waiting_lines($order_id), 'order_item_id');
    $lines = array_values(array_filter($lines, function ($line) use ($waiting) {
        return !in_array($line['order_item_id'], $waiting);
    }));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');

    // An e-mail of its own says what the membership is and where it opens.
    if ((pg_order_access_membership_units($lines) === 0) || pg_account_opening_same_receipt($order_id)) {
        return $notes;
    }

    $order = db_item("SELECT id, status, user_id, contact_id, reference_code, billing_email_address FROM orders WHERE id = '$order_id'");
    $order['user_id'] = pg_order_rights_user_id($order);
    $account_contact_id = pg_order_rights_contact_id($order['user_id'], 0);
    $contact_id = ($account_contact_id > 0) ? $account_contact_id : pg_contact_since_of('orders', $order_id, (int) $order['contact_id']);
    $contact = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '$contact_id'");
    $audience = pg_order_receipt_audience();

    if (pg_order_receipt_before_lines()) {
        $contact = pg_order_receipt_member_after($contact, $lines, $order['reference_code'], date('Y-m-d'));
    }

    $number = is_array($contact) ? (string) $contact['member_id'] : '';
    $viewer = (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID')) ? (int) USER_ID : 0;
    $opened = pg_order_new_account_entry();

    $notes['members'] = pg_order_receipt_member_lines($lines, array(
        'completed'    => in_array((string) $order['status'], array('complete', 'exported'), true),
        'waits'        => pg_order_access_waiting($order_id)['membership'],
        'number'       => $number,
        'number_shown' => pg_order_receipt_member_number_shown(array(
            'audience'       => $audience,
            'user_id'        => $order['user_id'],
            'viewer_id'      => $viewer,
            'opened_id'      => $opened['user_id'] ?? 0,
            'sent_to'        => $order['billing_email_address'],
            'account_email'  => ((int) $order['user_id'] > 0) ? (string) db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $order['user_id'] . "'") : '',
            'number'         => $number,
            'reference_code' => $order['reference_code'],
        )),
        'account'      => ($account_contact_id > 0),
        'ended'        => (is_array($contact) && pg_membership_ended($contact['expiration_date'], date('Y-m-d'))) ? pg_date_input_iso($contact['expiration_date']) : '',
        'url'          => URL_SCHEME . HOSTNAME_SETTING . pg_order_receipt_member_path(),
    ));

    return $notes;
}

/**
 * Where the receipt sends a member to type the number, in the language the
 * receipt is written in: the page there, or the built-in screen told it.
 *
 * @return string path
 */
function pg_order_receipt_member_path()
{
    $path = pg_membership_entrance_url();

    if (!pg_tr_active()) {
        return $path;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');

    return pg_tr_redirect_script_url(pg_confirm_address_path($path), pg_tr_language());
}

/**
 * The line under a membership's line, in plain text.
 *
 * @param array $notes         pg_order_receipt_notes()
 * @param int   $order_item_id
 * @return string '' for none, else the line with its line feed
 */
function pg_order_receipt_member_text(array $notes, $order_item_id)
{
    $note = $notes['members'][(int) $order_item_id] ?? null;

    if (!is_array($note)) {
        return '';
    }

    $parts = array();

    if ($note['number'] !== '') {
        $parts[] = MEMBER_ID_LABEL . ': ' . $note['number'];
    }

    if ($note['where'] === 'account') {
        $parts[] = lang('Your membership is open in your account.');
    } elseif ($note['where'] === 'page') {
        $parts[] = lang('Open your membership') . ': ' . $note['url'];
    } elseif ($note['where'] === 'ended') {
        $parts[] = pg_order_receipt_member_ended_text($note['ended']);
    }

    return '  ' . implode(' - ', $parts) . "\n";
}

/**
 * The same line for the receipt page and the HTML e-mail.
 *
 * @param array $notes         pg_order_receipt_notes()
 * @param int   $order_item_id
 * @return string HTML, '' for none
 */
function pg_order_receipt_member_html(array $notes, $order_item_id)
{
    $note = $notes['members'][(int) $order_item_id] ?? null;

    return is_array($note) ? '<div class="pg-order-receipt-member">' . pg_order_receipt_member_words($note) . '</div>' : '';
}

/**
 * The words of the booking a deposit's line holds, plain text.
 *
 * @param array $notes         pg_order_receipt_notes()
 * @param int   $order_item_id
 * @return string '' for any other line
 */
function pg_order_receipt_booking_words(array $notes, $order_item_id)
{
    $booking = $notes['booking'] ?? null;

    return (is_array($booking) && ((int) $booking['order_item_id'] === (int) $order_item_id)) ? pg_booking_deposit_receipt_words($booking) : '';
}

/**
 * Everything the notes write under a line, in plain text: the bundle's
 * contents, the membership and the booking.
 *
 * @param array $notes         pg_order_receipt_notes()
 * @param int   $order_item_id
 * @return string '' for none, else lines with their line feeds
 */
function pg_order_receipt_line_text(array $notes, $order_item_id)
{
    $booking = pg_order_receipt_booking_words($notes, $order_item_id);

    $contents = pg_bundle_contents_line($notes['contents'] ?? array(), $order_item_id);

    return (($contents !== '') ? '  ' . $contents . "\n" : '') . pg_order_receipt_member_text($notes, $order_item_id) . (($booking !== '') ? '  ' . $booking . "\n" : '');
}

/**
 * The same for the receipt page and the HTML e-mail.
 *
 * @param array $notes         pg_order_receipt_notes()
 * @param int   $order_item_id
 * @return string HTML, '' for none
 */
function pg_order_receipt_line_html(array $notes, $order_item_id)
{
    $booking = pg_order_receipt_booking_words($notes, $order_item_id);

    $contents = pg_bundle_contents_line($notes['contents'] ?? array(), $order_item_id);

    return (($contents !== '') ? '<div class="pg-order-receipt-contents">' . h($contents) . '</div>' : '') . pg_order_receipt_member_html($notes, $order_item_id) . (($booking !== '') ? '<div class="pg-order-receipt-booking">' . h($booking) . '</div>' : '');
}

/**
 * The line's words, HTML. Pure.
 *
 * @param array $note number, where, url (pg_order_receipt_member_lines())
 * @return string
 */
function pg_order_receipt_member_words(array $note)
{
    $parts = array();

    if ($note['number'] !== '') {
        $parts[] = h(MEMBER_ID_LABEL) . ': <strong>' . h($note['number']) . '</strong>';
    }

    if ($note['where'] === 'account') {
        $parts[] = h(lang('Your membership is open in your account.'));
    } elseif ($note['where'] === 'page') {
        $parts[] = '<a href="' . h($note['url']) . '">' . h(lang('Open your membership')) . '</a>';
    } elseif ($note['where'] === 'ended') {
        $parts[] = h(pg_order_receipt_member_ended_text($note['ended']));
    }

    return implode(' · ', $parts);
}

/**
 * The sentence of a membership that is over. Plain text; pure but for lang()
 * and the site's date format.
 *
 * @param string $ended its last day, Y-m-d
 * @return string
 */
function pg_order_receipt_member_ended_text($ended)
{
    return lang(array('string' => 'Your membership ended on {var:1}.', 'vars' => array(prepare_form_data_for_output((string) $ended, 'date', false))));
}

/**
 * What a custom layout prints above the order: the subscription's sentence,
 * who pays for sending goods back, the link to withdraw,
 * and the member, booking and contents lines when the page's own layout file
 * does not print them under the item ($item['member_line']). Pure.
 *
 * @param array       $notes    pg_order_receipt_notes()
 * @param string|null $own_code the page's own layout file; null when the
 *                              generated layout, which prints it, draws the page
 * @return array HTML by key
 */
function pg_order_receipt_layout_messages(array $notes, $own_code)
{
    $messages = array();
    $text = pg_order_receipt_renewal_text($notes);

    if ($text !== '') {
        $messages['no_renewal'] = '<p>' . h($text) . '</p>';
    }

    if ((string) ($notes['return_shipping'] ?? '') !== '') {
        $messages['return_shipping'] = '<p>' . h($notes['return_shipping']) . '</p>';
    }

    if ((string) ($notes['withdrawal_url'] ?? '') !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
        $messages['withdrawal'] = '<p>' . pg_withdrawal_mail_line($notes['withdrawal_url'], 'html') . '</p>';
    }

    // Every line of an order carries the same number and place.
    if (($notes['members'] !== array()) && ($own_code !== null) && (strpos((string) $own_code, 'member_line') === false)) {
        $messages['member_line'] = '<p>' . pg_order_receipt_member_words($notes['members'][key($notes['members'])]) . '</p>';
    }

    if (is_array($notes['booking'] ?? null) && ($own_code !== null) && (strpos((string) $own_code, 'member_line') === false)) {
        $messages['booking_line'] = '<p>' . h(pg_booking_deposit_receipt_words($notes['booking'])) . '</p>';
    }

    if (!empty($notes['contents']) && ($own_code !== null) && (strpos((string) $own_code, 'member_line') === false)) {
        $messages['contents_line'] = '<p>' . implode('<br>', pg_bundle_contents_named($notes['contents'])) . '</p>';
    }

    return $messages;
}

/**
 * pg_order_receipt_layout_messages() for a page: reads the layout file that
 * render_layout() is about to include.
 *
 * @param array $notes   pg_order_receipt_notes()
 * @param int   $page_id
 * @return array
 */
function pg_order_receipt_page_messages(array $notes, $page_id)
{
    if (($notes['members'] === array()) && !is_array($notes['booking'] ?? null) && empty($notes['contents'])) {
        return pg_order_receipt_layout_messages($notes, null);
    }

    return pg_order_receipt_layout_messages($notes, pg_order_receipt_page_layout($page_id));
}

/**
 * The layout file of its own that render_layout() is about to include for a
 * page.
 *
 * @param int $page_id
 * @return string|null null when the generated layout draws the page
 */
function pg_order_receipt_page_layout($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $modified = (int) db_value("SELECT layout_modified FROM page WHERE page_id = '" . (int) $page_id . "'");
    $file = pg_layout_own_file(LAYOUT_DIRECTORY_PATH, $page_id, $modified, pg_hosted());

    return ($file === '') ? null : (string) file_get_contents($file);
}

/**
 * The customer's sentence about a subscription that will not renew.
 *
 * @param array $notes pg_order_receipt_notes()
 * @return string plain text, '' for none
 */
function pg_order_receipt_no_renewal_text(array $notes)
{
    return !empty($notes['no_renewal']) ? lang('The subscription in this order will not renew by itself.') : '';
}

/**
 * What the receipt says about the renewals of an order that sold a subscription:
 * that there are none, or the card that was saved for them and when it is
 * charged.
 *
 * @param array $notes pg_order_receipt_notes()
 * @return string plain text, '' for none
 */
function pg_order_receipt_renewal_text(array $notes)
{
    $text = pg_order_receipt_no_renewal_text($notes);

    return ($text !== '') ? $text : (string) ($notes['card_saved'] ?? '');
}

/**
 * Tells the store once that an order's subscription will not renew: a bell
 * row and an activity log line. Called by the request that completed the
 * order.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @return bool whether there was something to tell
 */
function pg_order_receipt_no_renewal_notify($order_id, $order_number)
{
    if (!pg_order_receipt_no_renewal($order_id, null, true)) {
        return false;
    }

    // Two literal sentences: the language tools read the source.
    log_activity(((int) db_value("SELECT total FROM orders WHERE id = '" . (int) $order_id . "'") > 0)
        ? pg_log_lang(array(
            'string' => 'Order #{var:1} was paid, but nothing charges the next payments of its subscription, so the subscription will not renew.',
            'vars'   => array((string) $order_number)))
        : pg_log_lang(array(
            'string' => 'Order #{var:1} has no card for its subscription, so the subscription will not renew.',
            'vars'   => array((string) $order_number))));

    create_notification(array(
        'action'   => 'subscription_no_card',
        'type'     => 'warning',
        'title'    => (string) $order_number,
        'order_id' => (int) $order_id,
        'user'     => 'system',
    ));

    return true;
}

/**
 * The order screen's notice of the same.
 *
 * @param int $order_id
 * @return string HTML, '' for none
 */
function pg_order_receipt_no_renewal_notice($order_id)
{
    if (!pg_order_receipt_no_renewal($order_id)) {
        return '';
    }

    return pg_order_access_waiting_alert(
        'bi-credit-card-2-front',
        lang('The subscription will not renew'),
        '',
        ((int) db_value("SELECT total FROM orders WHERE id = '" . (int) $order_id . "'") > 0)
            ? lang('This order was paid, but nothing charges the next payments of the subscription. Please collect them from the customer yourself.')
            : lang('Nothing was charged when this order was placed, so no card was saved for the subscription.'));
}
