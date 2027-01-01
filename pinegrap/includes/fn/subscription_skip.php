<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Leaving out the next delivery of a store-run subscription: the next charge
 * moves to the next date of the subscription's series and the event 'skipped'
 * is written. No order is made and nothing is charged for the period left
 * out. While the day left out is still ahead the skip can be taken back: the
 * charge returns to that day and the event 'skip_taken_back' is written. My
 * Account, the Subscriptions screen, the API and the assistant's changes reach
 * both through pg_subscription_store_move() (subscriptions_account.php).
 *
 * The rules read facts beside the row, pg_subscription_skip_facts_sql(): its
 * first order's line, its latest charge or skip, and whether a charge was
 * sent whose outcome is not known. A row read without them is offered
 * neither.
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
 * The columns the skip's rules read beside a subscriptions row, over the
 * aliases s (subscriptions) and oi (the first order's line, LEFT JOINed):
 * whether something is delivered, the day a line that started later began,
 * the kind and the detail of the latest event among the charges, the skips
 * and the skips taken back, whether a renewal_sent event is open
 * (subscription_renewal_ask.php), and whether a change or a price notice, each
 * with its mail, was written after the latest skip.
 *
 * @return string
 */
function pg_subscription_skip_facts_sql()
{
    return "COALESCE(oi.ship_to_id, 0) AS skip_ship_to_id, COALESCE(oi.recurring_start_date, '') AS recurring_start_date,
            " . pg_subscription_skip_last_sql() . ",
            EXISTS (SELECT 1 FROM subscription_events AS sent_event
                WHERE (sent_event.subscription_id = s.id) AND (sent_event.kind = 'renewal_sent')) AS skip_charge_sent,
            EXISTS (SELECT 1 FROM subscription_events AS told_event
                WHERE (told_event.subscription_id = s.id) AND (told_event.kind IN ('changed', 'price_notice'))
                    AND (told_event.id > (SELECT MAX(left_event.id) FROM subscription_events AS left_event
                        WHERE (left_event.subscription_id = s.id) AND (left_event.kind = 'skipped')))) AS skip_told";
}

/**
 * The two of them that say whether a skip stands
 * (pg_subscription_skip_left_out()), over the alias s alone.
 *
 * @return string
 */
function pg_subscription_skip_last_sql()
{
    $last = "FROM subscription_events AS skip_event
                WHERE (skip_event.subscription_id = s.id) AND (skip_event.kind IN ('renewed', 'skipped', 'skip_taken_back'))
                ORDER BY skip_event.id DESC LIMIT 1), '')";

    return "COALESCE((SELECT skip_event.kind " . $last . " AS skip_last_kind,
            COALESCE((SELECT skip_event.detail " . $last . " AS skip_last_detail";
}

/**
 * The query of one subscription with the facts of the skip's rules.
 *
 * @param int $id
 * @return string
 */
function pg_subscription_with_skip_facts_sql($id)
{
    return "SELECT s.*, " . pg_subscription_skip_facts_sql() . "
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        WHERE s.id = '" . (int) $id . "'";
}

/**
 * The condition of the subscriptions whose skip stands and whose day left out
 * has come, over the alias s (subscriptions).
 *
 * @param int $now
 * @return string
 */
function pg_subscription_skip_day_come_sql($now)
{
    return "EXISTS (SELECT 1 FROM subscription_events AS left_event
        WHERE (left_event.subscription_id = s.id) AND (left_event.kind = 'skipped')
            AND (SUBSTR(left_event.detail, 1, 10) <= '" . date('Y-m-d', (int) $now) . "')
            AND NOT EXISTS (SELECT 1 FROM subscription_events AS later_event
                WHERE (later_event.subscription_id = s.id) AND (later_event.id > left_event.id)
                    AND (later_event.kind IN ('renewed', 'skipped', 'skip_taken_back'))))";
}

/**
 * Why the next delivery of a subscription cannot be skipped. Pure.
 *
 * @param array    $row the subscriptions row with pg_subscription_skip_facts_sql()
 * @param int|null $now null is the current time
 * @return string '' when it can; closed (cancelled or ended), paused, due (a
 *                payment is due or being settled), today (the charge day has
 *                come), not_sent (nothing is delivered), first (the first
 *                payment is still to come), skipped (left out once since the
 *                last charge)
 */
function pg_subscription_skip_refusal($row, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $status = (string) ($row['status'] ?? '');
    $next = (int) ($row['next_charge_at'] ?? 0);

    if ($status === 'paused') {
        return 'paused';
    }

    if (($status !== 'active') && ($status !== 'past_due')) {
        return 'closed';
    }

    if (($status === 'past_due') || ($next <= 0) || ((int) ($row['retry_count'] ?? 0) > 0) || ((int) ($row['skip_charge_sent'] ?? 0) > 0)) {
        return 'due';
    }

    // The job may be charging it now, or already waits to.
    if ($next <= pg_subscription_renewal_day_end($now)) {
        return 'today';
    }

    if ((int) ($row['skip_ship_to_id'] ?? 0) <= 0) {
        return 'not_sent';
    }

    $last = (string) ($row['skip_last_kind'] ?? '');

    if ($last === 'skipped') {
        return 'skipped';
    }

    // The first box of a line that started later is sent before it is paid.
    if (($last === '') && (pg_subscription_later_start_at($row['recurring_start_date'] ?? '', (int) ($row['created_at'] ?? 0)) > 0)) {
        return 'first';
    }

    return (pg_subscription_skip_date($row) > $next) ? '' : 'closed';
}

/**
 * The date the next charge moves to: the one after it in the subscription's
 * own series, so the billing day stays. Pure.
 *
 * @param array $row the subscriptions row with recurring_start_date
 * @return int unix time
 */
function pg_subscription_skip_date($row)
{
    // From the day's end: a date moved by a late retry lies on the same day
    // as the series' own, at another hour.
    return pg_subscription_price_series_after($row, $row, pg_subscription_renewal_day_end((int) ($row['next_charge_at'] ?? 0)));
}

/**
 * The day a skipped row left out, while the skip stands: nothing was charged
 * and nothing taken back since. Pure.
 *
 * @param array $row
 * @return string Y-m-d, '' when none is left out
 */
function pg_subscription_skip_left_out($row)
{
    $parts = pg_subscription_skip_detail_parts((string) ($row['skip_last_kind'] ?? ''), (string) ($row['skip_last_detail'] ?? ''));

    return (is_array($parts) && ((string) $row['skip_last_kind'] === 'skipped')) ? $parts['date'] : '';
}

/**
 * Whether a skip can be taken back: the row runs with no charge under way
 * and the day left out is still ahead. Pure.
 *
 * @param array    $row the subscriptions row with pg_subscription_skip_facts_sql()
 * @param int|null $now null is the current time
 * @return bool
 */
function pg_subscription_skip_can_take_back($row, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $back = pg_subscription_skip_back_date($row);

    return ((string) ($row['status'] ?? '') === 'active')
        && ((int) ($row['retry_count'] ?? 0) === 0)
        && ((int) ($row['skip_charge_sent'] ?? 0) === 0)
        && ($back > pg_subscription_renewal_day_end($now))
        && ((int) ($row['next_charge_at'] ?? 0) > $back);
}

/**
 * The date the next charge returns to when a skip is taken back: the series'
 * own on the day left out, else that day's start. Pure.
 *
 * @param array $row
 * @return int unix time, 0 when no day is left out
 */
function pg_subscription_skip_back_date($row)
{
    $day = pg_subscription_skip_left_out($row);

    if ($day === '') {
        return 0;
    }

    $start = (int) strtotime($day . ' 00:00:00');
    $series = pg_subscription_price_series_after($row, $row, $start - 1);

    return (date('Y-m-d', $series) === $day) ? $series : $start;
}

/**
 * When the period a subscription is paid for ends: its next charge, or the
 * charge a standing skip left out, as no money was taken for the period after
 * that one. A cancelled subscription runs until then. Pure.
 *
 * @param array $row the subscriptions row with created_at, period and
 *                   pg_subscription_skip_facts_sql()
 * @return int unix time, 0 for a row held for a renewal's outcome
 */
function pg_subscription_paid_until($row)
{
    $next = (int) ($row['next_charge_at'] ?? 0);
    $left_out = pg_subscription_skip_back_date($row);

    return ($left_out > 0) ? min($next, $left_out) : $next;
}

/**
 * The day a skip's or a take back's form is about: the charge day to leave
 * out, or the day left out. The form sends it, so a press on a page the row
 * has moved on from is refused.
 *
 * @param array  $row
 * @param string $action skip or unskip
 * @return string Y-m-d, '' for another action or no such day
 */
function pg_subscription_skip_shown_day($row, $action)
{
    if ((string) $action === 'unskip') {
        return pg_subscription_skip_left_out($row);
    }

    return (((string) $action === 'skip') && ((int) ($row['next_charge_at'] ?? 0) > 0)) ? date('Y-m-d', (int) $row['next_charge_at']) : '';
}

/**
 * Whether the day a form sent is still the row's. Pure.
 *
 * @param array  $row
 * @param string $action any action; only skip and unskip send a day
 * @param mixed  $shown  the posted value
 * @return bool
 */
function pg_subscription_skip_shown_fits($row, $action, $shown)
{
    if (!in_array((string) $action, array('skip', 'unskip'), true)) {
        return true;
    }

    $day = pg_subscription_skip_shown_day($row, $action);

    return ($day !== '') && is_string($shown) && ($shown === $day);
}

/**
 * The words for a refusal.
 *
 * @param string $code pg_subscription_skip_refusal()
 * @return string plain text, '' for none
 */
function pg_subscription_skip_refusal_text($code)
{
    switch ((string) $code) {
        case 'closed':
            return lang('A cancelled or ended subscription cannot be changed.');
        case 'paused':
            return lang('A paused subscription has no delivery to skip.');
        case 'due':
            return lang('The next delivery cannot be skipped while a payment is due or still being settled.');
        case 'today':
            return lang('The next delivery cannot be skipped any more: its charge day has come.');
        case 'not_sent':
            return lang('Nothing is delivered for this subscription, so there is no delivery to skip.');
        case 'first':
            return lang('The first payment of this subscription is still to come, so its delivery cannot be skipped.');
        case 'skipped':
            return lang('One delivery is already skipped. The next one can be skipped after the next charge; for a longer break the subscription can be paused.');
    }

    return '';
}

/**
 * What is charged on the day the next charge moves to: an amount the customer
 * was told stays with its day, so another day may take another amount.
 *
 * @param array $row the subscriptions row; told, its notices, are read when
 *                   it has none (pg_subscription_rows_price_pending())
 * @param int   $at  unix time
 * @return string plain text
 */
function pg_subscription_skip_amount_text($row, $at)
{
    $told = pg_subscription_own_notices($row, (array) ($row['told'] ?? pg_subscription_price_notices($row['id'] ?? 0)));
    $amount = pg_subscription_price_on($row['amount'] ?? 0, pg_subscription_price_open_notices($row['amount'] ?? 0, $told, date('Y-m-d')), date('Y-m-d', (int) $at));

    return lang(array(
        'string' => 'The amount on that day: {var:1}.',
        'vars'   => array(trim(pg_money_figure($amount / 100, (string) ($row['currency'] ?? '')) . ' ' . (string) ($row['currency'] ?? ''))),
    ));
}

/**
 * What taking a skip back does, asked before it is made.
 *
 * @param array    $row
 * @param callable $date unix time => date text
 * @return string plain text
 */
function pg_subscription_skip_back_question($row, $date)
{
    return lang(array(
        'string' => 'The delivery is made after all and charged on {var:1}.',
        'vars'   => array((string) call_user_func($date, pg_subscription_skip_back_date($row))),
    )) . ' ' . pg_subscription_skip_amount_text($row, pg_subscription_skip_back_date($row));
}

/**
 * The same asked of the shop: the day My Account named until now too, and
 * whether the customer hears of it.
 *
 * @param array    $row
 * @param callable $date unix time => date text
 * @return string plain text
 */
function pg_subscription_skip_back_shop_question($row, $date)
{
    $told = lang('The customer is not e-mailed.');

    if (pg_subscription_skip_customer_heard($row)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change.php');

        $told = pg_subscription_change_mails() ? lang('The customer is e-mailed.')
            : lang('No e-mail tells the customer, as no campaign profile with the action Subscription Changed is on: please tell them yourself.');
    }

    return pg_subscription_skip_back_question($row, $date) . ' ' . lang(array(
        'string' => 'My Account named {var:1} as the next charge until now.',
        'vars'   => array((string) call_user_func($date, (int) $row['next_charge_at'])),
    )) . ' ' . $told;
}

/**
 * What the mail says when the shop has taken back a skip whose day the
 * customer knew: both days, and what is charged on the earlier one.
 *
 * @param array  $row  the subscriptions row after it, with told
 * @param string $told Y-m-d, the next charge the customer was told
 * @return string plain text
 */
function pg_subscription_skip_moved_text($row, $told)
{
    return lang(array(
        'string' => 'The skipped delivery is made after all: the next charge is on {var:1}, not on {var:2}.',
        'vars'   => array((string) prepare_form_data_for_output(date('Y-m-d', (int) $row['next_charge_at']), 'date'), (string) prepare_form_data_for_output($told, 'date')),
    )) . ' ' . pg_subscription_skip_amount_text($row, (int) $row['next_charge_at']);
}

/**
 * Whether the skip that stands is the customer's own. One that does not say
 * who made it counts as theirs, so nobody is left untold. Pure.
 *
 * @param array $row the row with pg_subscription_skip_facts_sql()
 * @return bool
 */
function pg_subscription_skip_is_customers($row)
{
    $parts = pg_subscription_skip_detail_parts((string) ($row['skip_last_kind'] ?? ''), (string) ($row['skip_last_detail'] ?? ''));

    return ((string) ($row['skip_last_kind'] ?? '') === 'skipped') && !preg_match('/^(operator|api):/', (string) ($parts['who'] ?? ''));
}

/**
 * Whether the customer knows the day the skip that stands moved the charge
 * to: they skipped it themselves, or a mail sent since the shop did named it.
 * Pure.
 *
 * @param array $row the row with pg_subscription_skip_facts_sql()
 * @return bool
 */
function pg_subscription_skip_customer_heard($row)
{
    return pg_subscription_skip_is_customers($row)
        || (((string) ($row['skip_last_kind'] ?? '') === 'skipped') && ((int) ($row['skip_told'] ?? 0) > 0));
}

/**
 * What a skip does, asked before it is made: which charge is left out, when
 * the next one is, what it takes, and what the customer holds that ends before
 * it (pg_subscription_skip_ends_text()).
 *
 * @param array    $row
 * @param callable $date unix time => date text
 * @return string plain text
 */
function pg_subscription_skip_question($row, $date)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');

    return rtrim(lang(array(
        'string' => 'Nothing is charged or sent on {var:1}. The next charge is on {var:2}.',
        'vars'   => array((string) call_user_func($date, (int) $row['next_charge_at']), (string) call_user_func($date, pg_subscription_skip_date($row))),
    )) . ' ' . pg_subscription_skip_amount_text($row, pg_subscription_skip_date($row)) . ' ' . pg_subscription_skip_ends_text($row, $date));
}

/**
 * The event's detail: the date left out, then who skipped it or took the
 * skip back. Pure.
 *
 * @param string $day Y-m-d
 * @param string $who
 * @return string
 */
function pg_subscription_skip_detail($day, $who)
{
    return mb_substr($day . ' ' . $who, 0, 255);
}

/**
 * The parts of the detail of a skip or of a skip taken back. Pure.
 *
 * @param string $kind   subscription_events.kind
 * @param string $detail
 * @return array|null date (Y-m-d) and who; null for another event
 */
function pg_subscription_skip_detail_parts($kind, $detail)
{
    if (!in_array((string) $kind, array('skipped', 'skip_taken_back'), true) || (preg_match('/^(\d{4}-\d{2}-\d{2}) (.*)$/su', (string) $detail, $match) !== 1)) {
        return null;
    }

    return array('date' => $match[1], 'who' => $match[2]);
}

/**
 * Leaves out the next delivery. Called inside the renewal's row lock: the row
 * is read again there, so a charge, a skip or another move made since the
 * caller read it wins and this one writes nothing.
 *
 * @param array    $row    the row the skip was asked for
 * @param string   $detail who skips it, for the history
 * @param array    $io     read; skip_move (writes the new date while the row still
 *                         holds the one read); event; announce; together
 * @param int|null $now    null is the current time
 * @return bool false when nothing was written
 */
function pg_subscription_skip($row, $detail, array $io, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $fresh = $io['read']((int) $row['id']);

    if (!is_array($fresh) || ((int) $fresh['next_charge_at'] !== (int) $row['next_charge_at'])
        || (pg_subscription_skip_refusal($fresh, $now) !== '')) {
        return false;
    }

    return pg_subscription_skip_write($fresh, pg_subscription_skip_date($fresh), 'skipped', pg_subscription_skip_shown_day($fresh, 'skip'), $detail, $io, $now);
}

/**
 * Takes a skip back, inside the renewal's row lock and on the row read again
 * there, as pg_subscription_skip().
 *
 * @param array    $row
 * @param string   $detail who takes it back, for the history
 * @param array    $io     read, skip_move, event and announce
 * @param int|null $now    null is the current time
 * @return bool false when nothing was written
 */
function pg_subscription_skip_take_back($row, $detail, array $io, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $fresh = $io['read']((int) $row['id']);

    if (!is_array($fresh) || ((int) $fresh['next_charge_at'] !== (int) $row['next_charge_at'])
        || (pg_subscription_skip_left_out($fresh) !== pg_subscription_skip_left_out($row))
        || !pg_subscription_skip_can_take_back($fresh, $now)) {
        return false;
    }

    return pg_subscription_skip_write($fresh, pg_subscription_skip_back_date($fresh), 'skip_taken_back', pg_subscription_skip_left_out($fresh), $detail, $io, $now);
}

/**
 * Writes the new date of a skip or of a skip taken back and its event as one,
 * then announces it to the webhooks and the flows. The mail about a skip the
 * customer knew of and the shop takes back is pg_subscription_store_move()'s.
 *
 * @param array  $row    the row read inside the lock
 * @param int    $to     the new next_charge_at
 * @param string $kind   skipped or skip_taken_back
 * @param string $day    Y-m-d, the day left out
 * @param string $detail who made the move
 * @param array  $io     skip_move, event, announce and, for the database, together
 * @param int    $now
 * @return bool false when nothing was written
 */
function pg_subscription_skip_write($row, $to, $kind, $day, $detail, array $io, $now)
{
    $id = (int) $row['id'];

    $event_id = pg_subscription_together($io, function () use ($io, $row, $id, $to, $kind, $day, $detail, $now) {
        return $io['skip_move']($id, (int) $row['next_charge_at'], $to, $now)
            ? (int) $io['event']($id, $kind, pg_subscription_skip_detail($day, (string) $detail))
            : false;
    });

    if ($event_id === false) {
        return false;
    }

    if ($event_id > 0) {
        call_user_func($io['announce'], $id, $kind, 'active', 'active', 0, array('skipped_date' => $day));
    }

    return true;
}

/**
 * Writes the new date of a skip or of a skip taken back.
 *
 * @param int $id
 * @param int $from the next_charge_at the row was read with
 * @param int $to
 * @param int $now
 * @return bool false when the row moved meanwhile
 */
function pg_subscription_skip_move($id, $from, $to, $now)
{
    $result = db_q("UPDATE subscriptions SET next_charge_at = ?, updated_at = ?
        WHERE (id = ?) AND (status = 'active') AND (next_charge_at = ?)", array((int) $to, (int) $now, (int) $id, (int) $from));

    return $result && (mysqli_affected_rows(db::$con) > 0);
}
