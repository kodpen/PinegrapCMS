<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Subscriptions run by the store (2026.11.0, 11.0.128). A paid order line
 * whose payment driver declares recurring mode 'store'
 * (pg_payment_recurring_mode(), includes/payments/driver.php) becomes a
 * subscriptions row: the line's amount and period, the card the first
 * payment stored as the service's token (card_ref, sealed with the site's
 * key, never kept plain) and the time of the next charge. The cron charges
 * it through the driver's charge_renewal(); a failed charge moves the row to
 * past_due and is tried again 1, 3 and 7 days later.
 *
 * Statuses and the moves between them:
 *
 *   active     charged on next_charge_at
 *   past_due   a renewal failed; retry_count says how far the ladder is
 *   paused     the customer or staff stopped the charges for a while
 *   cancelled  no further charges; ends when the paid period is over
 *   ended      over; nothing moves it again
 *
 * Every move goes through pg_subscription_set_status(), which writes only
 * when the row still has the status it was read with, and leaves an event.
 * subscription_events keeps what happened to a subscription. Store-side
 * events have a NULL remote_event_id; a service's webhook id is kept there,
 * so its unique key refuses the same delivery twice and nothing else.
 *
 * Times are unix seconds in the site's time zone, amounts minor units of the
 * store's currency.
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
 * Are the tables there?
 *
 * @return bool
 */
function pg_subscriptions_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('subscriptions', 'card_ref') && pg_schema_has('subscription_events', 'remote_event_id');
    }

    return $ready;
}

/* ---------------------------------------------------------------------------
   Pure rules
   --------------------------------------------------------------------------- */

/**
 * The statuses a subscription is stored with.
 *
 * @return string[]
 */
function pg_subscription_statuses()
{
    return array('active', 'past_due', 'paused', 'cancelled', 'ended');
}

/**
 * The periods a subscription renews by: a number of months, or of days for
 * the week-based ones. 'twice_monthly' is 15 days, as the legacy gateways
 * charged it.
 *
 * @return array period => array(unit, count)
 */
function pg_subscription_periods()
{
    return array(
        'weekly'           => array('day', 7),
        'every_two_weeks'  => array('day', 14),
        'twice_monthly'    => array('day', 15),
        'every_four_weeks' => array('day', 28),
        'monthly'          => array('month', 1),
        'quarterly'        => array('month', 3),
        'twice_yearly'     => array('month', 6),
        'yearly'           => array('month', 12),
    );
}

/**
 * A period from the name a product's recurring_payment_period keeps.
 *
 * @param string $name
 * @return string a pg_subscription_periods() key, '' when there is none
 */
function pg_subscription_period_from_legacy($name)
{
    $map = array(
        'Weekly'            => 'weekly',
        'Every Two Weeks'   => 'every_two_weeks',
        'Twice every Month' => 'twice_monthly',
        'Every Four Weeks'  => 'every_four_weeks',
        'Monthly'           => 'monthly',
        'Quarterly'         => 'quarterly',
        'Twice every Year'  => 'twice_yearly',
        'Yearly'            => 'yearly',
    );

    return isset($map[(string) $name]) ? $map[(string) $name] : '';
}

/**
 * When the next charge falls, one period after $from, at the same time of
 * day. Month-based periods keep the anchor day (the day of the first charge)
 * and take the month's last day when it is shorter: January 31 renews on
 * February 28 (29 in a leap year), then on March 31 again.
 *
 * @param int    $from   unix time of the charge the period starts at
 * @param string $period pg_subscription_periods() key
 * @param int    $anchor_day the day of month of the first charge; 0 takes $from's
 * @param int    $steps  how many periods after $from: a series counted from
 *                       its first charge keeps that charge's time of day, as
 *                       a date the clocks skipped is not carried on
 * @return int unix time, 0 for an unknown period, no start or no step
 */
function pg_subscription_next_charge_at($from, $period, $anchor_day = 0, $steps = 1)
{
    $from = (int) $from;
    $steps = (int) $steps;
    $periods = pg_subscription_periods();

    if (($from <= 0) || ($steps < 1) || !isset($periods[(string) $period])) {
        return 0;
    }

    list($unit, $count) = $periods[(string) $period];
    $count *= $steps;

    $hour = (int) date('G', $from);
    $minute = (int) date('i', $from);
    $second = (int) date('s', $from);
    $day = (int) date('j', $from);
    $month = (int) date('n', $from);
    $year = (int) date('Y', $from);

    // Built from the calendar date, not by adding seconds, so a daylight
    // saving change in between keeps the time of day.
    if ($unit === 'day') {
        return (int) mktime($hour, $minute, $second, $month, $day + $count, $year);
    }

    $anchor_day = (int) $anchor_day;

    if (($anchor_day < 1) || ($anchor_day > 31)) {
        $anchor_day = $day;
    }

    $month += $count;
    $year += (int) floor(($month - 1) / 12);
    $month = (($month - 1) % 12) + 1;

    $last_day = (int) date('t', mktime(0, 0, 0, $month, 1, $year));

    return (int) mktime($hour, $minute, $second, $month, min($anchor_day, $last_day), $year);
}

/**
 * The retry ladder: how many days after a failed renewal it is tried again.
 *
 * @param int $retry_count failed attempts so far, the one just failed included
 * @return int days; 0 when the ladder is over (or nothing failed)
 */
function pg_subscription_retry_delay_days($retry_count)
{
    $ladder = array(1 => 1, 2 => 3, 3 => 7);

    return isset($ladder[(int) $retry_count]) ? $ladder[(int) $retry_count] : 0;
}

/**
 * When a failed renewal is tried again.
 *
 * @param int $failed_at   unix time of the failed attempt
 * @param int $retry_count failed attempts so far
 * @return int unix time, 0 when the ladder is over
 */
function pg_subscription_retry_at($failed_at, $retry_count)
{
    $days = pg_subscription_retry_delay_days($retry_count);

    if (($days === 0) || ((int) $failed_at <= 0)) {
        return 0;
    }

    $failed_at = (int) $failed_at;

    return (int) mktime((int) date('G', $failed_at), (int) date('i', $failed_at), (int) date('s', $failed_at),
        (int) date('n', $failed_at), (int) date('j', $failed_at) + $days, (int) date('Y', $failed_at));
}

/**
 * Whether a subscription may move from one status to another.
 *
 * @param string $from
 * @param string $to
 * @return bool
 */
function pg_subscription_transition_allowed($from, $to)
{
    $moves = array(
        'active'    => array('past_due', 'paused', 'cancelled', 'ended'),
        'past_due'  => array('active', 'paused', 'cancelled', 'ended'),
        'paused'    => array('active', 'cancelled', 'ended'),
        'cancelled' => array('ended'),
        'ended'     => array(),
    );

    return isset($moves[(string) $from]) && in_array((string) $to, $moves[(string) $from], true);
}

/**
 * The columns a move writes. Back to active the retry ladder starts over;
 * cancelled and ended keep the time they happened, once. A paused row
 * resumed after its charge date is not charged at once: the date moves to
 * the next one of its series (pg_subscription_renewal_next_at()), so the
 * days between are free and the billing day stays.
 *
 * @param array  $row the subscriptions row as read (status, cancelled_at,
 *                    ended_at; for a resume also next_charge_at,
 *                    created_at, period and the first order line's
 *                    recurring_start_date)
 * @param string $to
 * @param int    $now
 * @return array|null column => value, null when the move is refused
 */
function pg_subscription_transition_fields($row, $to, $now)
{
    $from = isset($row['status']) ? (string) $row['status'] : '';

    if (!pg_subscription_transition_allowed($from, $to)) {
        return null;
    }

    $fields = array('status' => (string) $to, 'updated_at' => (int) $now);

    if ($to === 'active') {
        $fields['retry_count'] = 0;

        $due = isset($row['next_charge_at']) ? (int) $row['next_charge_at'] : 0;

        if (($from === 'paused') && ($due > 0) && ($due <= (int) $now)) {
            // The series the renewal job charges on: a line that started
            // later counts from its start date (pg_subscription_renewal_plan()).
            $created_at = (int) ($row['created_at'] ?? 0);
            $first_at = pg_subscription_later_start_at($row['recurring_start_date'] ?? '', $created_at);
            $next = pg_subscription_renewal_next_at(($first_at > 0) ? $first_at : $created_at, (string) ($row['period'] ?? ''), (int) $now);

            if ($next > (int) $now) {
                $fields['next_charge_at'] = $next;
            }
        }
    } elseif (($to === 'cancelled') && empty($row['cancelled_at'])) {
        $fields['cancelled_at'] = (int) $now;
    } elseif (($to === 'ended') && empty($row['ended_at'])) {
        $fields['ended_at'] = (int) $now;
    }

    return $fields;
}

/**
 * Whether a stored card_ref has a sealed shape encrypt_string_with_iv()
 * gives ("pgenc2:<base64>", or the older "<ciphertext>:<iv>", both base64,
 * a 16-byte IV) and fits the column. A plain service token never has it.
 *
 * @param mixed $value
 * @return bool
 */
function pg_subscription_card_ref_is_sealed($value)
{
    return is_string($value)
        && (strlen($value) <= 255)
        && ((preg_match('#^pgenc2:[A-Za-z0-9+/]+={0,2}$#', $value) === 1)
            || (preg_match('#^[A-Za-z0-9+/]+={0,2}:[A-Za-z0-9+/]{22}==$#', $value) === 1));
}

/**
 * The amount a paid order line's subscription is charged each period, and its
 * first charge after the order. Pure.
 *
 * @param array  $item   price, quantity, tax_total, recurring_start_date,
 *                       include_tax (orders.prices_include_tax)
 * @param string $period pg_subscription_periods() key
 * @param int    $now    the time of the order
 * @return array amount (minor units), next_charge_at (unix time)
 */
function pg_subscription_first_charge($item, $period, $now)
{
    // What the line was charged: the unit price times the quantity, plus the
    // line's own tax (order_items.tax_total is the line's, not per unit)
    // where the price does not hold it.
    $quantity = max(1, (int) ($item['quantity'] ?? 1));
    $later_start_at = pg_subscription_later_start_at($item['recurring_start_date'] ?? '', $now);

    return array(
        'amount'         => (int) round((float) ($item['price'] ?? 0)) * $quantity + pg_order_tax_added($item['include_tax'] ?? 0, round((float) ($item['tax_total'] ?? 0))),
        'next_charge_at' => ($later_start_at > 0) ? $later_start_at : pg_subscription_next_charge_at($now, $period),
    );
}

/**
 * The time of a placed order's own payment, which its subscriptions run from:
 * the order's date (pg_order_charged_at()). The rows can be made later, by the
 * visitor's return after the payment service's message. Pure.
 *
 * @param array $order the orders row: status, order_date
 * @param int   $now   taken for an order that is not placed: its date is the
 *                     cart's
 * @return int unix time
 */
function pg_subscription_order_at($order, $now)
{
    $placed = in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true) ? (int) ($order['order_date'] ?? 0) : 0;

    return (($placed > 0) && ($placed <= (int) $now)) ? $placed : (int) $now;
}

/**
 * The subscriptions row for a paid order line, not yet written.
 *
 * @param array  $order    the orders row
 * @param array  $item     the order_items row
 * @param string $driver   the payment driver's key
 * @param string $period   pg_subscription_periods() key
 * @param string $currency the order's currency code
 * @param string $card_ref the card's token, already sealed
 *                         (pg_subscription_card_ref_seal())
 * @param string $card_last4
 * @param int    $now      the time of the paid charge; a line whose
 *                         recurring_start_date is later is first charged on
 *                         that day (pg_subscription_later_start_at())
 * @return array|null null when anything is missing or the token is not sealed
 */
function pg_subscription_row_from_order_line($order, $item, $driver, $period, $currency, $card_ref, $card_last4, $now)
{
    $order_id = isset($order['id']) ? (int) $order['id'] : 0;
    $item_id = isset($item['id']) ? (int) $item['id'] : 0;
    $currency = strtoupper(trim((string) $currency));
    $now = (int) $now;

    if (($order_id <= 0) || ($item_id <= 0) || ($now <= 0)
        || !pg_payment_key_valid($driver)
        || !isset(pg_subscription_periods()[(string) $period])
        || (preg_match('/^[A-Z]{3}$/', $currency) !== 1)
        || !pg_subscription_card_ref_is_sealed($card_ref)) {
        return null;
    }

    $charge = pg_subscription_first_charge($item, $period, $now);

    if ($charge['amount'] <= 0) {
        return null;
    }

    $card_last4 = trim((string) $card_last4);

    return array(
        'user_id'        => (int) ($order['user_id'] ?? 0),
        'product_id'     => (int) ($item['product_id'] ?? 0),
        'order_id'       => $order_id,
        'order_item_id'  => $item_id,
        'driver'         => (string) $driver,
        'remote_id'      => '',
        'status'         => 'active',
        'period'         => (string) $period,
        'amount'         => $charge['amount'],
        'currency'       => $currency,
        'next_charge_at' => $charge['next_charge_at'],
        'retry_count'    => 0,
        'card_last4'     => (preg_match('/^[0-9]{4}$/', $card_last4) === 1) ? $card_last4 : '',
        'card_ref'       => $card_ref,
        'created_at'     => $now,
        'updated_at'     => $now,
        'cancelled_at'   => 0,
        'ended_at'       => 0,
    );
}

/**
 * The longest confirmation link (a confirm_needed event) that is kept, in
 * characters.
 *
 * @return int
 */
function pg_subscription_confirm_link_limit()
{
    return 2048;
}

/**
 * How long a confirmation link subscription_events.detail holds as the table
 * stands: never above pg_subscription_confirm_link_limit(), and less on a site
 * whose column is shorter.
 *
 * @param int $width the column's length in characters, 0 when it was not read
 * @return int
 */
function pg_subscription_confirm_link_room($width)
{
    return ((int) $width > 0) ? min((int) $width, pg_subscription_confirm_link_limit()) : 255;
}

/**
 * A subscription_events row, not yet written. A store-side event has no
 * remote id and keeps NULL, which the unique key never compares, so only a
 * service's webhook id is de-duplicated.
 *
 * @param int    $subscription_id
 * @param string $kind            a short lowercase name ('created', 'renewed', 'failed', ...)
 * @param int    $order_id        the renewal order, 0 for none
 * @param int    $amount          minor units
 * @param string $remote_event_id the service's event id, '' for a store-side event
 * @param string $detail          a line for the history; the link of a
 *                                confirm_needed event, kept whole or not at
 *                                all: a cut one would lead nowhere
 * @param int    $now
 * @param int    $link_room       pg_subscription_confirm_link_room()
 * @return array|null null for no subscription or a kind that is not a name
 */
function pg_subscription_event_row($subscription_id, $kind, $order_id, $amount, $remote_event_id, $detail, $now, $link_room = 255)
{
    $subscription_id = (int) $subscription_id;

    if (($subscription_id <= 0) || (preg_match('/^[a-z][a-z_]{0,23}$/', (string) $kind) !== 1)) {
        return null;
    }

    $remote_event_id = trim((string) $remote_event_id);
    $detail = trim((string) $detail);

    if ((string) $kind === 'confirm_needed') {
        $detail = (strlen($detail) <= (int) $link_room) ? $detail : '';
    } else {
        $detail = mb_substr($detail, 0, 255);
    }

    return array(
        'subscription_id' => $subscription_id,
        'kind'            => (string) $kind,
        'order_id'        => max(0, (int) $order_id),
        'amount'          => max(0, (int) $amount),
        'remote_event_id' => ($remote_event_id === '') ? null : substr($remote_event_id, 0, 100),
        'detail'          => $detail,
        'created_at'      => (int) $now,
    );
}

/**
 * The first second of a recurring line's start date when it is after the
 * day of $now: such a line is not in today's payment and is first charged
 * by the renewal job on that day. Pure.
 *
 * @param string $start_date order_items.recurring_start_date (Y-m-d)
 * @param int    $now
 * @return int unix time, 0 for no date, today or a day before
 */
function pg_subscription_later_start_at($start_date, $now)
{
    $start_date = (string) $start_date;

    if ((preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $start_date, $parts) !== 1)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        || ($start_date <= date('Y-m-d', (int) $now))) {
        return 0;
    }

    // Not mktime(): where the clock goes back at midnight the day has two, and
    // which of them it answers differs between PHP builds.
    return (int) strtotime($start_date . ' 00:00:00');
}

/**
 * The order lines a paid checkout makes subscriptions of: recurring lines
 * with a price, each with its period. A line that starts later was not in
 * today's payment: its row is first charged on its start date with the card
 * today's payment stored. None unless the payment's driver runs
 * subscriptions itself (recurring mode 'store') and its payment stored a
 * card: the legacy gateways keep their own recurring profiles.
 *
 * @param array  $lines          order lines as pg_order_lines_sql() reads them
 * @param string $recurring_mode pg_payment_recurring_mode() of the payment's driver
 * @param string $card_ref       the card_ref the payment answered, plain
 * @return array list of array('item' => order_items fields, 'period' => key)
 */
function pg_subscription_checkout_lines($lines, $recurring_mode, $card_ref)
{
    if (($recurring_mode !== 'store') || (trim((string) $card_ref) === '') || !is_array($lines)) {
        return array();
    }

    $planned = array();

    foreach ($lines as $line) {
        $period = pg_subscription_period_from_legacy($line['recurring_payment_period'] ?? '');
        $item_id = (int) ($line['order_item_id'] ?? 0);

        if (empty($line['recurring']) || ((int) ($line['price'] ?? 0) <= 0) || ($period === '') || ($item_id <= 0)) {
            continue;
        }

        $planned[$item_id] = array(
            'item' => array(
                'id'         => $item_id,
                'product_id' => (int) ($line['product_id'] ?? 0),
                'price'      => $line['price'],
                'quantity'   => $line['quantity'] ?? 1,
                'tax_total'  => $line['tax_total'] ?? 0,
                'recurring_start_date' => (string) ($line['recurring_start_date'] ?? ''),
            ) + (empty($line['include_tax']) ? array() : array('include_tax' => 1)),
            'period' => $period,
        );
    }

    return array_values($planned);
}

/**
 * An order's lines with the order's rule on each: whether their prices hold
 * the tax. Pure.
 *
 * @param array $lines
 * @param mixed $include orders.prices_include_tax
 * @return array
 */
function pg_subscription_lines_by_rule($lines, $include)
{
    return array_map(function ($line) use ($include) {
        return array('include_tax' => empty($include) ? 0 : 1) + $line;
    }, is_array($lines) ? $lines : array());
}

/**
 * The order lines a subscription is charged for: recurring, with a price.
 * Pure.
 *
 * @param array $lines order lines as pg_order_lines_sql() reads them
 * @return array
 */
function pg_subscription_checkout_priced_lines($lines)
{
    return array_values(array_filter(is_array($lines) ? $lines : array(), function ($line) {
        return !empty($line['recurring']) && ((int) ($line['price'] ?? 0) > 0);
    }));
}

/**
 * What a checkout asks of the chosen payment driver, so that the order's
 * subscriptions have a card to renew from:
 *
 *   pay         something is charged today; that payment keeps the card, or
 *               the service that takes it runs the renewals
 *   save_card   nothing is charged today; the driver's save_card() keeps it
 *   no_renewal  the subscriptions will not renew: nothing is charged today
 *               and the driver cannot keep a card without a payment, or the
 *               service that charges today runs no renewals (no mode)
 *   ''          nothing is charged, today or later: nothing is asked
 *
 * Not asked for a legacy gateway: it has no driver and keeps its own
 * recurring profiles. Pure.
 *
 * @param array  $lines          order lines as pg_order_lines_sql() reads them
 * @param string $recurring_mode pg_payment_recurring_mode() of the chosen driver
 * @param bool   $can_save_card  pg_payment_can($driver, 'save_card')
 * @param bool   $charged_today  the order takes a payment today
 * @return string
 */
function pg_subscription_checkout_card_step($lines, $recurring_mode, $can_save_card, $charged_today)
{
    $priced = pg_subscription_checkout_priced_lines($lines) !== array();

    if ($charged_today) {
        return ($priced && ((string) $recurring_mode === '')) ? 'no_renewal' : 'pay';
    }

    if (!$priced) {
        return '';
    }

    return (($recurring_mode === 'store') && $can_save_card) ? 'save_card' : 'no_renewal';
}

/**
 * Whether a checkout is refused on a driver that runs subscriptions itself:
 * it charges nothing today, every priced recurring line starts later and the
 * card cannot be saved without a payment, so the order would leave
 * subscriptions with no card to charge. The legacy gateways keep their own
 * profiles and are never refused here. Pure.
 *
 * @param array  $lines          order lines as pg_order_lines_sql() reads them
 * @param string $recurring_mode pg_payment_recurring_mode() of the chosen driver
 * @param bool   $charged_today  the order takes a payment today
 * @param string $today          Y-m-d
 * @param bool   $can_save_card  the checkout saves the card with the driver's
 *                               save_card(); false for one that never calls it
 * @return bool
 */
function pg_subscription_checkout_starts_later_only($lines, $recurring_mode, $charged_today, $today, $can_save_card = false)
{
    if (($recurring_mode !== 'store') || (pg_subscription_checkout_card_step($lines, $recurring_mode, $can_save_card, $charged_today) !== 'no_renewal')) {
        return false;
    }

    foreach (pg_subscription_checkout_priced_lines($lines) as $line) {
        if ((string) ($line['recurring_start_date'] ?? '') <= (string) $today) {
            return false;
        }
    }

    return true;
}

/* ---------------------------------------------------------------------------
   The card's token
   --------------------------------------------------------------------------- */

/**
 * A service's card token sealed with the site's key for subscriptions.card_ref.
 *
 * @param string $token
 * @return string '' without a key or a token, or when the sealed form would
 *                not fit the column: never the plain token
 */
function pg_subscription_card_ref_seal($token)
{
    $token = trim((string) $token);

    if (($token === '') || !pg_connect_can_seal()) {
        return '';
    }

    $sealed = encrypt_string_with_iv($token);
    $sealed = $sealed[0] . ':' . $sealed[1];

    return pg_subscription_card_ref_is_sealed($sealed) ? $sealed : '';
}

/**
 * The plain token from subscriptions.card_ref.
 *
 * @param string $stored
 * @return string '' when it cannot be opened
 */
function pg_subscription_card_ref_open($stored)
{
    if (!pg_subscription_card_ref_is_sealed($stored) || !pg_connect_can_seal()) {
        return '';
    }

    $parts = explode(':', (string) $stored, 2);

    return (string) decode_ssl_keys($parts[0], $parts[1]);
}

/**
 * How many running subscriptions are charged through a payment driver: it
 * stays theirs when the store takes its cards with another gateway.
 *
 * @param string $driver driver key
 * @return int
 */
function pg_subscription_driver_running($driver)
{
    if (((string) $driver === '') || !pg_subscriptions_ready()) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM subscriptions WHERE (driver = '" . e((string) $driver) . "') AND status IN ('active', 'past_due', 'paused')");
}

/**
 * The name staff read for the payment service a subscription is charged
 * through. An add-on's service that is not installed any more has no name
 * here but its key.
 *
 * @param string $driver driver key
 * @return string '' for no driver
 */
function pg_subscription_driver_name($driver)
{
    $label = pg_payment_driver_label((string) $driver);

    if (($label !== '') || ((string) $driver === '')) {
        return $label;
    }

    return lang(array('string' => '{var:1} (not installed)', 'vars' => array((string) $driver)));
}

/**
 * The lines under the Payment Gateway select about the running subscriptions
 * other services still charge, one a service. The line of the chosen
 * gateway's own service is drawn hidden: show_or_hide_ecommerce_payment_gateway()
 * (backend.src.js) shows it as soon as another gateway is chosen.
 *
 * @param string        $gateway the stored gateway
 * @param callable|null $running stand-in for pg_subscription_driver_running()
 * @return string HTML
 */
function pg_subscription_left_drivers_html($gateway, $running = null)
{
    $running = ($running === null) ? 'pg_subscription_driver_running' : $running;
    $html = '';

    foreach (pg_payment_drivers() as $key => $definition) {
        $count = (int) call_user_func($running, $key);

        if ($count <= 0) {
            continue;
        }

        $line = ($count === 1)
            ? lang(array('string' => '1 running subscription is still charged through {var:1}. Keep its keys until it has ended or moved.', 'vars' => array($definition['label'])))
            : lang(array('string' => '{var:1} running subscriptions are still charged through {var:2}. Keep its keys until they have ended or moved.', 'vars' => array(pg_format_number($count, 0), $definition['label'])));

        // A payment method of its own is never the chosen card gateway.
        $attributes = ($definition['kind'] === 'card')
            ? ' data-pg-gateway-left="' . h($definition['gateway']) . '"' . (($definition['gateway'] === (string) $gateway) ? ' style="display: none"' : '')
            : '';

        $html .= '
                        <div class="form-text"' . $attributes . '>' . h($line) . '</div>';
    }

    return $html;
}

/**
 * The row a driver's store-mode operation takes: card_ref opened. Kept in
 * memory for the one call, never written back.
 *
 * @param array $row the subscriptions row
 * @return array
 */
function pg_subscription_driver_row($row)
{
    $row = is_array($row) ? $row : array();
    $row['card_ref'] = pg_subscription_card_ref_open($row['card_ref'] ?? '');

    return $row;
}

/**
 * The query of a subscription's neighbours: the customer's other running
 * subscriptions with a stored card on the same driver. A guest has no account,
 * so only the lines of the same order. Pure.
 *
 * @param array $row the subscriptions row
 * @return string
 */
function pg_subscription_cards_elsewhere_sql($row)
{
    $user_id = (int) ($row['user_id'] ?? 0);

    return "SELECT id, order_id, card_ref FROM subscriptions
        WHERE ((order_id = '" . e((int) ($row['order_id'] ?? 0)) . "')" . (($user_id > 0) ? " OR (user_id = '" . e($user_id) . "')" : '') . ")
            AND (driver = '" . e((string) ($row['driver'] ?? '')) . "') AND (card_ref <> '')
            AND (id <> '" . e((int) ($row['id'] ?? 0)) . "') AND status IN ('active', 'past_due', 'paused')";
}

/**
 * The customer's other running subscriptions with the cards they are charged
 * to, opened. Kept in memory for the one call.
 *
 * @param array $row the subscriptions row
 * @return array of id, order_id and card_ref, '' for a card that cannot be opened
 */
function pg_subscription_cards_elsewhere($row)
{
    $others = array();

    foreach ((array) db_items(pg_subscription_cards_elsewhere_sql($row)) as $other) {
        $others[] = array(
            'id'       => (int) $other['id'],
            'order_id' => (int) $other['order_id'],
            'card_ref' => pg_subscription_card_ref_open($other['card_ref']),
        );
    }

    return $others;
}

/**
 * Whether letting go of a subscription's card at the service would take it
 * from another running one. iyzico deletes that one card; any other driver
 * may let go of every card of its customer (Stripe does), so there the same
 * order or the same customer is enough. A card that cannot be read may be
 * this one. Pure.
 *
 * @param string $driver
 * @param int    $order_id
 * @param string $card_ref "<customer>|<card>", opened
 * @param array  $others   pg_subscription_cards_elsewhere()
 * @return bool
 */
function pg_subscription_card_is_shared($driver, $order_id, $card_ref, $others)
{
    foreach ($others as $other) {
        if (($other['card_ref'] === '') || ($other['card_ref'] === (string) $card_ref)) {
            return true;
        }

        if (((string) $driver !== 'iyzico')
            && (((int) $other['order_id'] === (int) $order_id) || (explode('|', $other['card_ref'])[0] === explode('|', (string) $card_ref)[0]))) {
            return true;
        }
    }

    return false;
}

/* ---------------------------------------------------------------------------
   Writes
   --------------------------------------------------------------------------- */

/**
 * Writes an event. A confirmation link the column does not hold is left out,
 * and the Site Log says how long it was: never the link, whoever has it can
 * open the payment.
 *
 * @return int the event's id; 0 when it was not written, a webhook id that
 *             is already there included
 */
function pg_subscription_event_write($subscription_id, $kind, $order_id = 0, $amount = 0, $remote_event_id = '', $detail = '')
{
    $length = ((string) $kind === 'confirm_needed') ? strlen(trim((string) $detail)) : 0;
    $link_room = 255;

    // INSERT IGNORE would cut a longer one without a word: the column is asked.
    if ($length > $link_room) {
        $link_room = pg_subscription_confirm_link_room((int) db_value("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'subscription_events' AND COLUMN_NAME = 'detail' LIMIT 1"));
    }

    $row = pg_subscription_event_row($subscription_id, $kind, $order_id, $amount, $remote_event_id, $detail, time(), $link_room);

    if (($row === null) || !pg_subscriptions_ready()) {
        return 0;
    }

    if ($length > $link_room) {
        log_activity(pg_log_lang(array(
            'string' => 'The link where the customer confirms the payment of subscription {var:1} is {var:2} characters long and at most {var:3} can be kept: it is in the failed payment e-mail only, not in My Account.',
            'vars'   => array((int) $subscription_id, $length, $link_room),
        )), 'UNKNOWN');
    }

    // INSERT IGNORE: the unique key refuses a webhook delivered twice, and
    // that is an answer, not an error.
    $result = db_q("INSERT IGNORE INTO subscription_events
            (subscription_id, kind, order_id, amount, remote_event_id, detail, created_at)
        VALUES (?, ?, ?, ?, " . (($row['remote_event_id'] === null) ? 'NULL' : '?') . ", ?, ?)",
        array_values(array_filter($row, function ($value) {
            return $value !== null;
        })));

    if (!$result || (mysqli_affected_rows(db::$con) < 1)) {
        return 0;
    }

    $id = (int) mysqli_insert_id(db::$con);

    // Every other event is written with its row. This one alone changes what
    // the API answers of the subscription (new_amount), so the row reads as
    // changed for GET /subscriptions?updated_since=.
    if ($row['kind'] === 'price_notice') {
        db_q("UPDATE subscriptions SET updated_at = ? WHERE id = ?", array((string) $row['created_at'], (string) $row['subscription_id']));
    }

    return $id;
}

/**
 * Runs the writes of one move on a subscription as one: a request that ends
 * between the row and its history leaves neither. Whatever sends something
 * out stays outside of it.
 *
 * @param array    $io    together: function (callable $write); without it the
 *                        writes are run as they are
 * @param callable $write
 * @return mixed what $write answers
 */
function pg_subscription_together(array $io, $write)
{
    return isset($io['together']) ? call_user_func($io['together'], $write) : $write();
}

/**
 * The 'together' of the database: one transaction. On a table still on MyISAM
 * the writes stand one by one, as without it. Never called inside another
 * transaction: beginning one commits what is open.
 *
 * @param callable $write
 * @return mixed what $write answers
 */
function pg_subscription_transaction($write)
{
    $begun = (bool) db_q("START TRANSACTION");
    $written = false;

    try {
        $answer = $write();
        $written = true;
    } finally {
        if ($begun) {
            db_q($written ? "COMMIT" : "ROLLBACK");
        }
    }

    return $answer;
}

/**
 * Makes a subscription from a paid order line. Only for a driver in store
 * mode: any other driver keeps its own recurring path.
 *
 * @param array  $order    id, user_id, status, order_date
 * @param array  $item
 * @param string $driver
 * @param string $period
 * @param string $currency
 * @param string $card_token the plain token the driver answered as card_ref
 * @param string $card_last4
 * @return int the subscription's id, 0 when none was made
 */
function pg_subscription_create_from_order_line($order, $item, $driver, $period, $currency, $card_token, $card_last4)
{
    if (!pg_subscriptions_ready() || (pg_payment_recurring_mode($driver) !== 'store')) {
        return 0;
    }

    // One subscription per order line: a checkout that runs again for the
    // same order (a retried return) finds the row it made.
    $existing = (int) db_value("SELECT id FROM subscriptions WHERE (order_id = '" . e((int) ($order['id'] ?? 0)) . "') AND (order_item_id = '" . e((int) ($item['id'] ?? 0)) . "') LIMIT 1");

    if ($existing > 0) {
        return $existing;
    }

    $row = pg_subscription_row_from_order_line($order, $item, $driver, $period, $currency,
        pg_subscription_card_ref_seal($card_token), $card_last4, pg_subscription_order_at($order, time()));

    if ($row === null) {
        return 0;
    }

    $row['updated_at'] = time();

    $columns = array_keys($row);

    $result = db_q("INSERT INTO subscriptions (" . implode(', ', $columns) . ")
        VALUES (" . implode(', ', array_fill(0, count($columns), '?')) . ")",
        array_values($row));

    if (!$result) {
        return 0;
    }

    $id = (int) mysqli_insert_id(db::$con);

    pg_subscription_event_write($id, 'created', $row['order_id'], $row['amount']);

    return $id;
}

/**
 * Moves a subscription to another status, only from the status it still has
 * and only by an allowed move, and records the move as an event.
 *
 * @param int    $id
 * @param string $to
 * @param string $detail a line for the history
 * @param string $from   the status the caller checked the move against;
 *                       '' to move from whatever status the row has
 * @return bool true when the row moved
 */
function pg_subscription_set_status($id, $to, $detail = '', $from = '')
{
    if (!pg_subscriptions_ready()) {
        return false;
    }

    // The first order's line: a resume keeps the series of a line that
    // started later (pg_subscription_transition_fields()).
    $row = db_item("SELECT s.id, s.status, s.cancelled_at, s.ended_at, s.next_charge_at, s.created_at, s.period,
            COALESCE(oi.recurring_start_date, '') AS recurring_start_date
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        WHERE s.id = '" . e((int) $id) . "'");

    // A move checked against one status is not made from another: a pause
    // checked on an active row must not stop the retries of a row the
    // renewal job moved to past_due meanwhile.
    if (!$row || (((string) $from !== '') && ((string) $row['status'] !== (string) $from))) {
        return false;
    }

    $fields = pg_subscription_transition_fields($row, (string) $to, time());

    if ($fields === null) {
        return false;
    }

    $sets = array();

    foreach (array_keys($fields) as $column) {
        $sets[] = $column . ' = ?';
    }

    // The status read is part of the condition: a move made meanwhile by the
    // cron or another request wins, and this one writes nothing.
    $params = array_values($fields);
    $params[] = (int) $row['id'];
    $params[] = (string) $row['status'];

    $result = db_q("UPDATE subscriptions SET " . implode(', ', $sets) . " WHERE (id = ?) AND (status = ?)", $params);

    if (!$result || (mysqli_affected_rows(db::$con) < 1)) {
        return false;
    }

    $event_id = pg_subscription_event_write((int) $row['id'], 'status_' . $to, 0, 0, '', $detail);

    if ((string) $to === 'ended') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');

        pg_subscription_folder_access_end((int) $row['id']);
    }

    // A cancelled or ended subscription is mailed through its campaign
    // profiles (includes/fn/subscription_renewal.php).
    pg_subscription_mail_send((int) $row['id'], $event_id, 'status_' . $to, (string) $row['status'], (string) $to);

    return true;
}

/**
 * The currency a subscription of the order is charged in: the currency the
 * order's lines are kept in, so a market's order renews in its own currency
 * (its line amounts are in that currency), every other order in the base
 * one. Pure.
 *
 * @param array       $order the orders row (charged_currency when the site has it)
 * @param string|null $base  BASE_CURRENCY_CODE when omitted
 * @return string
 */
function pg_subscription_order_currency($order, $base = null)
{
    if ($base === null) {
        $base = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';
    }

    return pg_order_amount_currency(is_array($order) ? $order : array(), $base);
}

/**
 * Makes the subscriptions of a completed checkout: one per
 * recurring line pg_subscription_checkout_lines() picks, with the card the
 * payment stored. Run again for the same order it makes nothing new.
 *
 * @param int    $order_id
 * @param string $driver the payment's driver key
 * @param array  $answer the payment's answer (pg_payment_answer())
 * @param array  $lines  order lines as pg_order_lines_sql() reads them
 * @return array order_item_id => subscription id, 0 for a line that got none
 */
function pg_subscription_checkout_create($order_id, $driver, $answer, $lines)
{
    if (!pg_subscriptions_ready() || ((int) $order_id <= 0) || !pg_payment_key_valid($driver)) {
        return array();
    }

    $card_ref = (string) ($answer['card_ref'] ?? '');
    $lines = pg_subscription_lines_by_rule($lines, pg_order_include_tax($order_id));
    $planned = pg_subscription_checkout_lines($lines, pg_payment_recurring_mode($driver), $card_ref);

    if (!$planned) {
        return array();
    }

    $order = db_item("SELECT id, user_id, status, order_date" . (pg_order_charged_ready() ? ', charged_currency' : '') . " FROM orders WHERE id = '" . e((int) $order_id) . "'");

    if (!$order) {
        return array();
    }

    // The visitor's return and the payment service's message can both reach
    // here for one order: one at a time, so the second finds the rows the
    // first made instead of making a second subscription for a line (the
    // table has no unique key on the line).
    if ((int) db_value("SELECT GET_LOCK(CONCAT('pg_subscription_checkout_', MD5(CONCAT(DATABASE(), ':', " . (int) $order_id . "))), 10)") !== 1) {
        return array();
    }

    $made = array();

    try {
        foreach ($planned as $line) {
            $made[$line['item']['id']] = pg_subscription_create_from_order_line($order, $line['item'], $driver, $line['period'],
                pg_subscription_order_currency($order), $card_ref, (string) ($answer['card_last4'] ?? ''));
        }
    } finally {
        db_value("SELECT RELEASE_LOCK(CONCAT('pg_subscription_checkout_', MD5(CONCAT(DATABASE(), ':', " . (int) $order_id . "))))");
    }

    return $made;
}

/**
 * Makes the subscriptions of a completed order from whichever completion has
 * the stored card: the visitor's return (submit_order.php), also when the
 * payment service's message completed the order first, and that message
 * (includes/payments/callback.php) when the visitor never came back. A line
 * that got none is logged.
 *
 * @param int        $order_id
 * @param string     $driver the payment's driver key
 * @param array      $answer the payment's answer (pg_payment_answer())
 * @param array|null $lines  order lines as pg_order_lines_sql() reads them;
 *                           null reads them
 * @return int how many lines have a subscription
 */
function pg_subscription_checkout_record($order_id, $driver, $answer, $lines = null)
{
    if (((int) $order_id <= 0) || (trim((string) ($answer['card_ref'] ?? '')) === '') || !pg_subscriptions_ready()) {
        return 0;
    }

    if ($lines === null) {
        $lines = array();
        $result = db_q(pg_order_lines_sql(), array((string) (int) $order_id));

        while ($result && ($line = mysqli_fetch_assoc($result))) {
            $lines[] = $line;
        }
    }

    $count = 0;

    foreach (pg_subscription_checkout_create((int) $order_id, $driver, $answer, $lines) as $item_id => $subscription_id) {
        if ((int) $subscription_id > 0) {
            $count++;
        } else {
            log_activity(pg_log_lang(array('string' => 'A subscription could not be created for an order line.')) . ' (' . (int) $order_id . ', ' . (int) $item_id . ')');
        }
    }

    return $count;
}
