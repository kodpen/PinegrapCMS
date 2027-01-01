<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The tax exemption behind a subscription sold with the tax-exempt box. Each
 * renewal asks whether the customer is exempt where it is taxed, on its own
 * day (includes/fn/tax_exemption.php). An exemption that ends is told by the
 * price notice 14 days ahead and taxed from the date the notice names
 * (includes/fn/subscription_renewal.php); one that holds again on that date
 * takes the notice back. A reverse charge is no exemption of this kind
 * (includes/fn/subscription_vat.php).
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
 * Whether a subscription sold tax-exempt is still exempt in this country and
 * state on this day. A customer without any certificate keeps the box of the
 * first order while the shop does not ask for one; else a certificate must
 * hold there and then. The Allow tax-exempt switch is for new sales and does
 * not end the exemption of a running subscription.
 *
 * @param int    $contact_id
 * @param string $country ISO code of the place the renewal is taxed in
 * @param string $state
 * @param string $day     Y-m-d in the site's time zone
 * @return bool
 */
function pg_subscription_exemption_holds($contact_id, $country, $state, $day)
{
    if (!pg_tax_exempt_needs_certificate() && !pg_contact_tax_exemptions($contact_id)) {
        return true;
    }

    return pg_contact_tax_exempt($contact_id, $country, $state, $day, null, true);
}

/**
 * The day the customer was told the tax begins, while it is not charged yet.
 * One that has passed without a charge counts as today. Pure but for the
 * default base.
 *
 * @param array  $row     the subscriptions row (amount, currency)
 * @param array  $notices pg_subscription_price_notices(), latest first
 * @param string $today   Y-m-d
 * @return string Y-m-d, '' for none
 */
function pg_subscription_exemption_told_on($row, array $notices, $today)
{
    $open = pg_subscription_price_open_notices((int) ($row['amount'] ?? 0), pg_subscription_own_notices($row, $notices), $today);
    $last = end($open);

    return (is_array($last) && (($last['reason'] ?? '') === 'exemption_ended')) ? max($last['detail'], (string) $today) : '';
}

/**
 * Whether the exemption stands, for a charge of $day or, without one, for
 * the price notice. The notice looks at the first charge it can still be
 * given for, and no further ahead than the notice's days and three more for
 * runs that were missed, so nobody is told of an end that is months away.
 * What was told stands or falls with its own date. Pure but for $holds and
 * the default base.
 *
 * @param callable    $holds   Y-m-d => bool
 * @param array       $row     the subscriptions row, with recurring_start_date
 * @param array       $notices pg_subscription_price_notices(), latest first
 * @param int         $now
 * @param string|null $day     Y-m-d of a charge, null for the notice
 * @return array exemption (true), status (valid, ended) and later: the
 *               exemption still holds on the day told and ends before the
 *               first charge a new notice reaches, so the same amount is told
 *               again with the later date
 */
function pg_subscription_exemption_state($holds, $row, array $notices, $now, $day = null)
{
    $state = array('exemption' => true, 'status' => 'valid', 'later' => false);

    if ($day !== null) {
        $state['status'] = call_user_func($holds, (string) $day) ? 'valid' : 'ended';

        return $state;
    }

    $today = date('Y-m-d', (int) $now);
    $told_on = pg_subscription_exemption_told_on($row, $notices, $today);

    if (($told_on !== '') && !call_user_func($holds, $told_on)) {
        $state['status'] = 'ended';

        return $state;
    }

    $at = pg_subscription_price_effective_at($row, $row, $now);
    $charge_day = ($at > 0) ? date('Y-m-d', $at) : $today;
    $ask_day = min($charge_day, date('Y-m-d', pg_calendar_days_later(pg_subscription_vat_window_days(), (int) $now)));

    // The tax is charged already: it stops only for an exemption that holds
    // on the first day the lower amount can be charged.
    if (pg_subscription_vat_charged_ended($row['amount'] ?? 0, pg_subscription_own_notices($row, $notices), $today)) {
        $ask_day = $charge_day;
    }

    if (!call_user_func($holds, $ask_day)) {
        $state['status'] = 'ended';
        $state['later'] = $told_on !== '';
    }

    return $state;
}

/**
 * pg_subscription_exemption_state() of a subscription, read from the
 * database.
 *
 * @param array       $sale the row pg_subscription_price_today() reads
 * @param array       $row  the subscriptions row
 * @param string|null $day  Y-m-d of a charge, null for the notice
 * @return array
 */
function pg_subscription_exemption_today($sale, $row, $day = null)
{
    $contact_id = pg_subscription_contact_id((int) $row['id']);
    $shipped = (int) $sale['ship_to_id'] > 0;
    $country = (string) ($shipped ? $sale['country'] : $sale['billing_country']);
    $state = (string) ($shipped ? $sale['state'] : $sale['billing_state']);

    return pg_subscription_exemption_state(function ($day) use ($contact_id, $country, $state) {
        return pg_subscription_exemption_holds($contact_id, $country, $state, $day);
    }, array('recurring_start_date' => $sale['recurring_start_date'] ?? '') + $row, ($day === null) ? pg_subscription_price_notices((int) $row['id']) : array(), time(), $day);
}

/**
 * The due subscriptions whose latest price notice says that the exemption
 * ended. Placeholder: the last second of the day.
 *
 * @return string
 */
function pg_subscription_exemption_due_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    return "SELECT s.id
        FROM subscriptions AS s
        WHERE s.status IN ('active', 'past_due') AND (s.next_charge_at > 0) AND (s.next_charge_at <= ?)
            AND ((SELECT e.detail FROM subscription_events AS e
                WHERE (e.subscription_id = s.id) AND " . pg_subscription_price_told_sql('e.') . "
                ORDER BY e.id DESC LIMIT 1) LIKE '% exemption\\_ended%')
        ORDER BY s.id ASC";
}

/**
 * Before the charges of the day: a certificate added or renewed since the
 * last run takes back the tax told for a charge of today.
 *
 * @param int   $now
 * @param array $io  pg_subscription_renewal_io(); exemption_due stands in for
 *                   the database in tests
 * @return int how many notices were written
 */
function pg_subscription_exemptions_run($now, array $io)
{
    $ids = array();

    if (isset($io['exemption_due'])) {
        $ids = (array) call_user_func($io['exemption_due'], $now);
    } else {
        $result = db_q(pg_subscription_exemption_due_sql(), array(pg_subscription_renewal_day_end($now)));

        while ($result && ($found = mysqli_fetch_assoc($result))) {
            $ids[] = (int) $found['id'];
        }
    }

    $noticed = 0;

    foreach ($ids as $id) {
        $found = call_user_func($io['notice_read'], (int) $id);

        if (is_array($found) && (pg_subscription_price_notice_run_row($found, $now, $io) === 'noticed')) {
            $noticed++;
        }
    }

    return $noticed;
}
