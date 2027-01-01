<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The VAT id behind a subscription sold under the reverse charge: before a
 * charge the daily job asks VIES again whether the id still holds. The answer
 * is kept as an event of the subscription (kind vat_check); the first order
 * is never changed. An id no longer confirmed makes the renewals carry the
 * tax of the buyer's address, from the date the price notice names
 * (includes/fn/subscription_renewal.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most questions one run puts to VIES, and the seconds it may take.
define('PG_SUBSCRIPTION_VAT_QUESTIONS', 300);
define('PG_SUBSCRIPTION_VAT_SECONDS', 90);

/* ---------------------------------------------------------------------------
   The answer kept
   --------------------------------------------------------------------------- */

/**
 * How many days before a charge its VAT id is asked about: the price
 * notice's days and three more, for a run that was missed or a day VIES did
 * not answer. An answer inside the notice's days moves the charge after.
 *
 * @return int
 */
function pg_subscription_vat_window_days()
{
    return pg_subscription_price_notice_days() + 3;
}

/**
 * The detail of a vat_check event. Pure.
 *
 * @param array $state status (valid, ended), id, checked_at, confirmed_at,
 *                     request_id
 * @return string
 */
function pg_subscription_vat_detail(array $state)
{
    return trim(implode(' ', array(
        ($state['status'] === 'ended') ? 'ended' : 'valid',
        (string) $state['id'],
        (int) $state['checked_at'],
        (int) $state['confirmed_at'],
        preg_replace('/\s+/', '', (string) $state['request_id']),
    )));
}

/**
 * A vat_check event's detail read back. Pure.
 *
 * @param mixed $detail
 * @return array|null status, id, checked_at (when VIES gave this answer),
 *                    confirmed_at and request_id (of the last time it
 *                    confirmed the id); null for another text
 */
function pg_subscription_vat_parts($detail)
{
    if (preg_match('/^(valid|ended) (\S{4,20}) ([0-9]{1,10}) ([0-9]{1,10})(?: (\S{1,32}))?$/', (string) $detail, $match) !== 1) {
        return null;
    }

    return array(
        'status'       => $match[1],
        'id'           => $match[2],
        'checked_at'   => (int) $match[3],
        'confirmed_at' => (int) $match[4],
        'request_id'   => (string) ($match[5] ?? ''),
    );
}

/**
 * What is known about the VAT id of a subscription: the last answer kept,
 * else the check its first order was sold on. Pure.
 *
 * @param array $order  the first order (tax_exempt, vat_id, vat_checked_at,
 *                      vat_request_id)
 * @param mixed $detail the latest vat_check event's detail, null for none
 * @return array|null pg_subscription_vat_parts(); null for an order that is
 *                    no reverse charge
 */
function pg_subscription_vat_state(array $order, $detail)
{
    $id = trim((string) ($order['vat_id'] ?? ''));

    if (pg_vat_order_tax_mode($order['tax_exempt'] ?? '', $id) !== 'reverse_charge') {
        return null;
    }

    return pg_subscription_vat_parts($detail) ?? array(
        'status'       => 'valid',
        'id'           => $id,
        'checked_at'   => (int) ($order['vat_checked_at'] ?? 0),
        'confirmed_at' => (int) ($order['vat_checked_at'] ?? 0),
        'request_id'   => (string) ($order['vat_request_id'] ?? ''),
    );
}

/**
 * The latest vat_check detail of a subscription.
 *
 * @param int $id
 * @return string '' for none
 */
function pg_subscription_vat_last($id)
{
    return (string) db_value("SELECT detail FROM subscription_events
        WHERE (subscription_id = '" . e((int) $id) . "') AND (kind = 'vat_check')
        ORDER BY id DESC LIMIT 1");
}

/* ---------------------------------------------------------------------------
   Tax or no tax
   --------------------------------------------------------------------------- */

/**
 * Why a subscription is charged no tax today. The one place that says it.
 * Pure.
 *
 * @param array      $order the first order (tax_exempt, vat_id)
 * @param array|null $state pg_subscription_vat_state(), or
 *                          pg_subscription_exemption_state() for the box
 * @return string reverse_charge (its VAT id holds), exempt (the tax-exempt
 *                box), '' for one that is taxed
 */
function pg_subscription_tax_free_reason(array $order, $state)
{
    $mode = pg_vat_order_tax_mode($order['tax_exempt'] ?? '', (string) ($order['vat_id'] ?? ''));

    return (($mode === 'taxed') || (is_array($state) && ($state['status'] === 'ended'))) ? '' : $mode;
}

/**
 * The first order with the tax columns of a reason
 * (pg_subscription_tax_free_reason()): the VAT id with its last confirmation
 * for the reverse charge, none of them for a taxed one. An order sold under
 * another id than its first one names that id as its tax number too: one
 * paper never shows two companies' numbers. Pure.
 *
 * @param array      $order
 * @param array|null $state
 * @param string     $reason
 * @return array the order
 */
function pg_subscription_tax_order(array $order, $state, $reason)
{
    if (($reason === 'exempt') || !is_array($state)) {
        return $order;
    }

    $free = $reason === 'reverse_charge';

    if ($free && array_key_exists('tax_number', $order) && ($state['id'] !== trim((string) ($order['vat_id'] ?? '')))
        && (pg_vat_id_clean($order['tax_number'], (string) ($order['billing_country'] ?? ''))['id'] !== $state['id'])) {
        $order['tax_number'] = $state['id'];
        $order['tax_office'] = '';
    }

    return array_merge($order, array(
        'tax_exempt'     => $free ? '1' : '0',
        'vat_id'         => $free ? $state['id'] : '',
        'vat_checked_at' => $free ? $state['confirmed_at'] : 0,
        'vat_request_id' => $free ? $state['request_id'] : '',
    ));
}

/**
 * The first order with the tax columns its renewal order takes. The amount
 * charged decides: one told before the id or the exemption ended, or before it held again,
 * keeps the tax it was made with until the notice's date. Pure.
 *
 * @param array      $order        the first order
 * @param array|null $state        pg_subscription_vat_state() or
 *                                 pg_subscription_exemption_state()
 * @param float|null $today_rate   today's rate of the line, null when it
 *                                 cannot be told (the product or the first
 *                                 recipient is gone)
 * @param float      $charged_rate the rate the amount is split at
 * @return array the order
 */
function pg_subscription_renewal_tax_order(array $order, $state, $today_rate, $charged_rate)
{
    $reason = pg_subscription_tax_free_reason($order, $state);

    if (!is_array($state)) {
        return $order;
    }

    $charged = pg_decimal_units($charged_rate, 3);
    $free = pg_subscription_tax_free_reason($order, null);

    if ($today_rate === null) {
        $reason = $free;
    } elseif ($charged !== pg_decimal_units($today_rate, 3)) {
        if ($charged <= 0) {
            $reason = $free;
        } elseif (pg_decimal_units($today_rate, 3) <= 0) {
            $reason = '';
        }
    }

    return pg_subscription_tax_order($order, $state, $reason);
}

/* ---------------------------------------------------------------------------
   The notice's reason
   --------------------------------------------------------------------------- */

/**
 * A price_notice event's detail (pg_subscription_notice_detail()): its date,
 * why the amount moved when the VAT id or the tax exemption is the cause, and for a subscription
 * in another currency than the store's that currency and its net price. Pure.
 *
 * @param mixed $detail 'Y-m-d', behind it 'vat_ended', 'vat_confirmed',
 *                      'exemption_ended' or 'exemption_valid', behind that 'JPY 200000';
 *                      a change's has words after a semicolon
 * @return array date ('' for another text), reason ('' for the price or the
 *               tax rate), currency ('' for a notice of the product's price),
 *               net (the unit price without tax, minor units; 0 for none)
 */
function pg_subscription_notice_parts($detail)
{
    // A change's event says behind it who made it and what was changed.
    $detail = explode('; ', (string) $detail, 2)[0];

    if (preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2})(?: (vat_ended|vat_confirmed|exemption_ended|exemption_valid))?(?: ([A-Z]{3}) ([0-9]{1,12}))?$/', (string) $detail, $match) !== 1) {
        return array('date' => '', 'reason' => '', 'currency' => '', 'net' => 0);
    }

    return array('date' => $match[1], 'reason' => (string) ($match[2] ?? ''), 'currency' => (string) ($match[3] ?? ''), 'net' => (int) ($match[4] ?? 0));
}

/**
 * Whether the notices given, the latest first, made the end of the VAT id or
 * of the tax exemption known: the newest that names it decides. Pure.
 *
 * @param array $notices rows with detail
 * @return bool
 */
function pg_subscription_vat_told_ended(array $notices)
{
    foreach ($notices as $notice) {
        $reason = pg_subscription_notice_parts($notice['detail'] ?? '')['reason'];

        if ($reason !== '') {
            return in_array($reason, array('vat_ended', 'exemption_ended'), true);
        }
    }

    return false;
}

/**
 * Whether the amount a subscription is charged was made with the tax of an
 * ended VAT id or tax exemption: by the notice whose date has come with that amount, and what
 * was told before it. Pure.
 *
 * @param int|string $amount  the amount charged
 * @param array      $notices pg_subscription_price_notices(), latest first
 * @param string     $today   Y-m-d
 * @return bool
 */
function pg_subscription_vat_charged_ended($amount, array $notices, $today)
{
    foreach (array_values($notices) as $index => $notice) {
        $date = pg_subscription_notice_parts($notice['detail'] ?? '')['date'];

        if (($date !== '') && ($date <= (string) $today) && ((int) ($notice['amount'] ?? 0) === (int) $amount)) {
            return pg_subscription_vat_told_ended(array_slice($notices, $index));
        }
    }

    return false;
}

/**
 * The reason a new price notice names. Pure.
 *
 * @param array|null $today   pg_subscription_price_today()
 * @param int|string $charged the amount the row holds
 * @param array      $notices pg_subscription_price_notices(), latest first
 * @param string     $date    today, Y-m-d
 * @return string vat_ended, vat_confirmed (after an end that was told), the
 *                same two of a tax exemption (exemption_ended, exemption_valid), ''
 */
function pg_subscription_notice_reason($today, $charged, array $notices, $date)
{
    $state = $today['vat'] ?? ($today['exemption'] ?? null);

    if (!is_array($state)
        || (pg_decimal_units($today['free_rate'], 3) === pg_decimal_units($today['taxed_rate'], 3))) {
        return '';
    }

    $ended = $state['status'] === 'ended';

    if (($ended === pg_subscription_vat_told_ended($notices)) && ($ended === pg_subscription_vat_charged_ended($charged, $notices, $date))) {
        return '';
    }

    if (!empty($state['exemption'])) {
        return $ended ? 'exemption_ended' : 'exemption_valid';
    }

    return $ended ? 'vat_ended' : 'vat_confirmed';
}

/**
 * The sentence that tells the customer why the amount moves, and what they
 * can do.
 *
 * @param string $reason pg_subscription_notice_parts()
 * @param string $vat_id
 * @return string plain text, '' for no reason to name
 */
function pg_subscription_notice_reason_text($reason, $vat_id)
{
    if ($reason === 'vat_ended') {
        return lang(array(
            'string' => 'The EU VAT service (VIES) no longer confirms the VAT id {var:1}, so VAT is charged from that date on. To go on without VAT, enter a valid VAT id as the tax number in your account\'s profile, or send it to us, before that date.',
            'vars'   => array((string) $vat_id),
        ));
    }

    if ($reason === 'vat_confirmed') {
        return lang(array(
            'string' => 'The EU VAT service (VIES) confirms the VAT id {var:1}, so no VAT is charged.',
            'vars'   => array((string) $vat_id),
        ));
    }

    if ($reason === 'exemption_ended') {
        return lang('Tax is charged from that date on, because your account has no tax exemption certificate that is valid on it. To go on without tax, send us your valid certificate before that date.');
    }

    if ($reason === 'exemption_valid') {
        return lang('Your tax exemption is valid, so no tax is charged.');
    }

    return '';
}

/**
 * The reason as the API and the webhooks name it. Pure.
 *
 * @param string $reason
 * @return string|null
 */
function pg_subscription_notice_reason_code($reason)
{
    $codes = array('vat_ended' => 'vat_id_not_confirmed', 'vat_confirmed' => 'vat_id_confirmed',
        'exemption_ended' => 'tax_exemption_ended', 'exemption_valid' => 'tax_exemption_valid');

    return $codes[(string) $reason] ?? null;
}

/* ---------------------------------------------------------------------------
   The questions
   --------------------------------------------------------------------------- */

/**
 * The running subscriptions sold under the reverse charge whose next charge
 * is inside the window, the nearest first, with the latest answer, the tax
 * number the order keeps (order_tax_number) and what
 * pg_subscription_vat_card_number() reads: who the order names, and the
 * number and the name on the account's contact (account_) and on the order's
 * (contact_). A donation keeps the giver's amount and is left out.
 * Placeholder: the window's last second.
 *
 * @return string
 */
function pg_subscription_vat_rows_sql()
{
    return "SELECT s.id, s.next_charge_at, o.tax_exempt, o.vat_id, o.vat_checked_at, o.vat_request_id, o.billing_country,
            " . (pg_schema_has('orders', 'tax_number') ? 'o.tax_number' : "''") . " AS order_tax_number,
            o.billing_first_name, o.billing_last_name, o.billing_company,
            uc.tax_number AS account_tax_number, uc.first_name AS account_first_name, uc.last_name AS account_last_name,
            oc.tax_number AS contact_tax_number, oc.first_name AS contact_first_name, oc.last_name AS contact_last_name,
            (SELECT e.detail FROM subscription_events AS e
                WHERE (e.subscription_id = s.id) AND (e.kind = 'vat_check')
                ORDER BY e.id DESC LIMIT 1) AS vat_detail
        FROM subscriptions AS s
        INNER JOIN orders AS o ON o.id = s.order_id
        INNER JOIN products AS p ON p.id = s.product_id
        LEFT JOIN user AS u ON (u.user_id = s.user_id) AND (s.user_id > 0)
        LEFT JOIN contacts AS uc ON (uc.id = u.user_contact) AND (u.user_contact > 0)
        LEFT JOIN contacts AS oc ON (oc.id = o.contact_id) AND (o.contact_id > 0)" . pg_contact_since_sql('orders', null, 'o') . "
        WHERE s.status IN ('active', 'past_due') AND (s.next_charge_at > 0) AND (s.next_charge_at <= ?)
            AND (o.tax_exempt = 1) AND (o.vat_id NOT IN ('', '" . PG_VAT_ID_ERASED . "')) AND (p.selection_type <> 'donation')
        ORDER BY s.next_charge_at ASC, s.id ASC";
}

/**
 * The tax number on the customer's card that a subscription may be asked
 * about: the account's contact, else the order's. A card whose person the
 * order does not name, with no company written on it, gives none
 * (pg_order_tax_names_other()): the order does not go by that number either.
 * Pure.
 *
 * @param array $row of pg_subscription_vat_rows_sql()
 * @return string '' for none
 */
function pg_subscription_vat_card_number(array $row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

    foreach (array('account_', 'contact_') as $card) {
        $number = trim((string) ($row[$card . 'tax_number'] ?? ''));

        if (($number !== '') && !pg_order_tax_names_other($row, array('first_name' => $row[$card . 'first_name'] ?? '', 'last_name' => $row[$card . 'last_name'] ?? ''))) {
            return $number;
        }
    }

    return '';
}

/**
 * Whether a subscription's id is asked about now: one VIES no longer
 * confirms on every run of the window, so a corrected id stops the change;
 * a confirmed one once for each charge. Pure.
 *
 * @param array $state          pg_subscription_vat_state()
 * @param int   $next_charge_at inside the window
 * @return bool
 */
function pg_subscription_vat_asked_now(array $state, $next_charge_at)
{
    return ($state['status'] === 'ended')
        || ($state['checked_at'] < pg_calendar_days_later(-pg_subscription_vat_window_days(), (int) $next_charge_at));
}

/**
 * The ids to ask about, in this order: the one the subscription runs on, the
 * order's own tax number and the customer's present one, each when it is
 * another id of the same member state. The order's stands before the card's:
 * a buyer with two companies is asked about as the one that bought. The
 * card's (pg_subscription_vat_card_number()) is still asked, as a customer
 * gives a new id there. Once the first has ended, it comes last. Pure.
 *
 * @param array $state           pg_subscription_vat_state()
 * @param array $tax_numbers     the order's own, the card's
 * @param string $billing_country ISO code of the first order
 * @return string[] cleaned ids
 */
function pg_subscription_vat_candidates(array $state, array $tax_numbers, $billing_country)
{
    $others = array();

    foreach ($tax_numbers as $tax_number) {
        $own = pg_vat_id_clean($tax_number, $billing_country);

        if (($own['error'] === '') && ($own['id'] !== $state['id']) && ($own['country'] === pg_vat_vies_prefix($billing_country))) {
            $others[] = $own['id'];
        }
    }

    $others = array_values(array_unique($others));

    return ($state['status'] === 'ended') ? array_merge($others, array($state['id'])) : array_merge(array($state['id']), $others);
}

/**
 * What the answers mean for a subscription: the first id that is confirmed
 * for its buyer holds; without one, an unanswered question leaves everything
 * as it is; else the id has ended. $ask is called only while no id is
 * confirmed. Pure but for $ask.
 *
 * @param array    $state           pg_subscription_vat_state()
 * @param string[] $candidates      pg_subscription_vat_candidates()
 * @param string   $billing_country ISO code
 * @param string   $site_country    ISO code of the seller
 * @param callable $ask             id => an answer of pg_vat_check(), null
 *                                  when it was not asked
 * @return array|null the new state; null when VIES did not answer
 */
function pg_subscription_vat_answered(array $state, array $candidates, $billing_country, $site_country, $ask)
{
    $checked_at = 0;
    $unknown = false;

    foreach ($candidates as $id) {
        $check = call_user_func($ask, $id);
        $decision = is_array($check) ? pg_vat_exempt_decision($check, $billing_country, $site_country) : array('exempt' => false, 'reason' => 'unavailable');

        if (!empty($decision['exempt'])) {
            return array(
                'status'       => 'valid',
                'id'           => substr((string) $check['id'], 0, 20),
                'checked_at'   => (int) $check['checked_at'],
                'confirmed_at' => (int) $check['checked_at'],
                'request_id'   => substr((string) ($check['request_id'] ?? ''), 0, 32),
            );
        }

        if ($decision['reason'] === 'invalid') {
            $checked_at = max($checked_at, (int) $check['checked_at']);
        } else {
            $unknown = true;
        }
    }

    if ($unknown || ($checked_at === 0)) {
        return null;
    }

    return array_merge($state, array('status' => 'ended', 'checked_at' => $checked_at));
}

/**
 * Asks VIES for one run: each id once, whatever the number of its
 * subscriptions, within a number of questions and a time. A member state
 * that fails twice is not asked again in the run, so it does not hold up the
 * others; after three failures of VIES itself in a row nothing is.
 *
 * @param callable $check     (id, billing country) => an answer of pg_vat_check()
 * @param int      $questions the most questions
 * @param float    $until     the clock at which no question starts any more
 * @param callable $clock     the seconds now
 * @return callable (id, billing country) => the answer, null when not asked
 */
function pg_subscription_vat_asker($check, $questions, $until, $clock)
{
    $answers = array();
    $states = array();
    $down = 0;

    return function ($id, $country) use ($check, $until, $clock, &$questions, &$answers, &$states, &$down) {
        if (array_key_exists($id, $answers)) {
            return $answers[$id];
        }

        $state = substr($id, 0, 2);

        if (($questions <= 0) || ($down >= 3) || (($states[$state] ?? 0) >= 2) || (call_user_func($clock) >= $until)) {
            return null;
        }

        $answer = call_user_func($check, $id, $country);
        $answers[$id] = $answer;

        // An answer the checkout already had costs no question.
        if (empty($answer['cached'])) {
            $questions--;
        }

        if (($answer['status'] ?? '') !== 'unavailable') {
            $down = 0;

            return $answer;
        }

        $error = (string) ($answer['error'] ?? '');

        if ((strpos($error, 'MS_') === 0) || ($error === 'TIMEOUT')) {
            $states[$state] = ($states[$state] ?? 0) + 1;
            $down = 0;
        } elseif ($error !== 'INVALID_INPUT') {
            $down++;
        }

        return $answer;
    };
}

/**
 * The seconds the questions of one run may take: a third of what the job has
 * left, so the charges and the notices after them keep their time.
 *
 * @return int
 */
function pg_subscription_vat_seconds()
{
    return max(1, intdiv(pg_cron_time_left(PG_SUBSCRIPTION_VAT_SECONDS * 3), 3));
}

/**
 * The database and VIES behind pg_subscription_vat_run().
 *
 * @return array
 */
function pg_subscription_vat_io()
{
    return array(
        'rows' => function ($until) {
            $result = db_q(pg_subscription_vat_rows_sql(), array((int) $until));
            $rows = array();

            while ($result && ($row = mysqli_fetch_assoc($result))) {
                $rows[] = $row;
            }

            return $rows;
        },
        'check' => function ($id, $country) {
            return pg_vat_check($id, array('country' => $country));
        },
        'site_country' => 'pg_erp_store_country',
        'clock' => function () {
            return microtime(true);
        },
    );
}

/**
 * Asks again whether the VAT ids behind the subscriptions charged soon still
 * hold, and keeps what is new. Before the charges of the day: an answer of
 * the charge day still counts, and an id that holds again takes back the tax
 * told for that day. What was not answered is asked by the next run.
 *
 * @param int   $now
 * @param array $io      pg_subscription_renewal_io()
 * @param array $vat_io  pg_subscription_vat_io()
 * @param int   $seconds
 * @return array valid, ended (answers kept), unanswered
 */
function pg_subscription_vat_run($now, array $io, array $vat_io, $seconds)
{
    $counts = array('valid' => 0, 'ended' => 0, 'unanswered' => 0);
    $site_country = (string) call_user_func($vat_io['site_country']);
    $first = array();
    $again = array();

    foreach (call_user_func($vat_io['rows'], pg_calendar_days_later(pg_subscription_vat_window_days(), (int) $now)) as $row) {
        $state = pg_subscription_vat_state($row, $row['vat_detail']);

        // A buyer in the seller's own country, or a side outside the EU, is
        // no question for VIES: the line's own rule decides the tax.
        if (($state === null) || !pg_vat_checkout_applies($state['id'], $row['billing_country'], $site_country)
            || !pg_subscription_vat_asked_now($state, (int) $row['next_charge_at'])) {
            continue;
        }

        $row['state'] = $state;

        // Those refused before wait behind the ones not asked yet.
        if ($state['status'] === 'ended') {
            $again[] = $row;
        } else {
            $first[] = $row;
        }
    }

    $ask = pg_subscription_vat_asker($vat_io['check'], PG_SUBSCRIPTION_VAT_QUESTIONS, call_user_func($vat_io['clock']) + (int) $seconds, $vat_io['clock']);

    foreach (array_merge($first, $again) as $row) {
        $state = $row['state'];
        $country = (string) $row['billing_country'];
        $new = pg_subscription_vat_answered($state, pg_subscription_vat_candidates($state, array($row['order_tax_number'] ?? '', pg_subscription_vat_card_number($row)), $country), $country, $site_country,
            function ($id) use ($ask, $country) {
                return call_user_func($ask, $id, $country);
            });

        if ($new === null) {
            $counts['unanswered']++;
            continue;
        }

        // The same refusal again, or the same answer read from the cache.
        if ((($new['status'] === 'ended') && ($state['status'] === 'ended')) || ($new === $state)) {
            continue;
        }

        call_user_func($io['event'], (int) $row['id'], 'vat_check', 0, 0, pg_subscription_vat_detail($new));
        $counts[$new['status']]++;

        // The tax told for a charge of today is taken back before the charge.
        if (($state['status'] === 'ended') && isset($io['notice_read'])) {
            $found = call_user_func($io['notice_read'], (int) $row['id']);

            if (is_array($found)) {
                pg_subscription_price_notice_run_row($found, $now, $io);
            }
        }
    }

    return $counts;
}

/**
 * pg_subscription_vat_run() as the daily job calls it, with its line in the
 * Site Log.
 *
 * @param int   $now
 * @param array $io pg_subscription_renewal_io()
 * @return void
 */
function pg_subscription_vat_daily($now, array $io)
{
    if (!pg_vat_order_ready() || !pg_tax_switched_on()) {
        return;
    }

    $counts = pg_subscription_vat_run($now, $io, pg_subscription_vat_io(), pg_subscription_vat_seconds());

    if (array_sum($counts) > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'VAT ids of subscriptions: {var:1} confirmed by VIES, {var:2} no longer confirmed, {var:3} without an answer, asked again at the next run.',
            'vars'   => array($counts['valid'], $counts['ended'], $counts['unanswered']),
        )), 'UNKNOWN');
    }
}

/* ---------------------------------------------------------------------------
   The operator's screen
   --------------------------------------------------------------------------- */

/**
 * What the Subscriptions screen says about a subscription without tax, or
 * one whose VAT id or tax exemption ended. Pure but for the words and the date.
 *
 * @param array      $order      the first order (tax_exempt, vat_id)
 * @param array|null $state      pg_subscription_vat_state()
 * @param bool       $taxed      pg_subscription_vat_charged_ended()
 * @param array|null $pending    pg_subscription_price_pending()
 * @param callable   $date       timestamp => date text
 * @return string plain text, '' for an ordinary subscription
 */
function pg_subscription_tax_fact(array $order, $state, $taxed, $pending, $date)
{
    $reason = pg_subscription_tax_free_reason($order, $state);

    if ($reason === 'exempt') {
        $told = is_array($pending) ? ($pending['reason'] ?? '') : '';

        if ($taxed) {
            return lang('No valid tax exemption certificate: tax is charged.')
                . (($told === 'exemption_valid') ? ' ' . lang('No tax is charged from the date of the new amount on.') : '');
        }

        return lang('Tax-Exempt') . (($told === 'exemption_ended') ? '. ' . lang('Tax is charged from the date of the new amount on.') : '');
    }

    if (!is_array($state)) {
        return '';
    }

    $text = ($state['status'] === 'ended')
        ? lang(array('string' => 'VIES no longer confirms the VAT id {var:1} (asked on {var:2}).', 'vars' => array($state['id'], call_user_func($date, $state['checked_at']))))
        : (($state['confirmed_at'] > 0)
            ? lang(array('string' => 'Reverse charge: VAT id {var:1} confirmed by VIES on {var:2}.', 'vars' => array($state['id'], call_user_func($date, $state['confirmed_at']))))
            : lang(array('string' => 'Reverse charge: VAT id {var:1} confirmed by VIES.', 'vars' => array($state['id']))));

    if ($taxed && ($state['status'] === 'ended')) {
        return $text . ' ' . lang('VAT is charged.');
    }

    if (is_array($pending) && (($pending['reason'] ?? '') === (($state['status'] === 'ended') ? 'vat_ended' : 'vat_confirmed'))) {
        return $text . ' ' . (($state['status'] === 'ended')
            ? lang('VAT is charged from the date of the new amount on.')
            : lang('VAT is charged until the date of the new amount.'));
    }

    return ($state['status'] === 'ended')
        ? $text . ' ' . lang('The customer is told 14 days before VAT is charged.')
        : $text;
}

/**
 * pg_subscription_tax_fact() of a subscription, read from the database.
 *
 * @param array      $row     the subscriptions row (id, order_id, order_item_id, amount)
 * @param array|null $pending pg_subscription_price_pending()
 * @return string plain text
 */
function pg_subscription_tax_fact_of($row, $pending)
{
    $order = pg_vat_order_ready()
        ? db_item("SELECT tax_exempt, vat_id, vat_checked_at, vat_request_id FROM orders WHERE id = '" . e((int) $row['order_id']) . "'")
        : null;

    if (!$order) {
        return '';
    }

    // A line taxed beside exempt ones was never exempt.
    $order = pg_tax_exempt_line_order($order, db_value("SELECT tax_total FROM order_items WHERE id = '" . (int) ($row['order_item_id'] ?? 0) . "'"));

    return pg_subscription_tax_fact(
        $order,
        pg_subscription_vat_state($order, pg_subscription_vat_last((int) $row['id'])),
        pg_subscription_vat_charged_ended($row['amount'], pg_subscription_price_notices((int) $row['id']), date('Y-m-d')),
        $pending,
        function ($time) {
            return (string) get_absolute_time(array('timestamp' => (int) $time, 'type' => 'date', 'format' => 'plain_text'));
        }
    );
}
