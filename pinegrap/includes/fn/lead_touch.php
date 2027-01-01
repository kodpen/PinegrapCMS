<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * First and last touch: when a contact becomes a lead (its first form or
 * booking) or a customer (its first order or paid sales invoice), the
 * journey keeps one row with the first and the last of its visits tied
 * before that act. The Lead sources report counts those rows by the
 * touch's channel, campaign or landing page over a period.
 *
 * The touches, the verdict, the groups and the shares are pure; the
 * pg_lead_became*() writers and pg_lead_sources_read() query.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_journey_view.php');

/** contact_journey.kind of a contact that became a lead. */
const PG_LEAD_JOURNEY_LEAD = 3;

/** contact_journey.kind of a contact that became a customer. */
const PG_LEAD_JOURNEY_CUSTOMER = 4;

/**
 * The journey kind an act makes: a form or a booking a lead, an order or a
 * paid invoice a customer; 0 for any other act. Pure.
 *
 * @param string $act
 * @return int
 */
function pg_lead_touch_act_kind($act)
{
    $kinds = array('form' => PG_LEAD_JOURNEY_LEAD, 'booking' => PG_LEAD_JOURNEY_LEAD, 'order' => PG_LEAD_JOURNEY_CUSTOMER, 'invoice' => PG_LEAD_JOURNEY_CUSTOMER);

    return $kinds[(string) $act] ?? 0;
}

/**
 * The first and the last visit started at or before the act; at the same
 * second the higher id is the later. Pure.
 *
 * @param array[] $visits id, started_at
 * @param int     $at     the act's time
 * @return array|null first, last (visit ids); null without such a visit
 */
function pg_lead_touch_pick(array $visits, $at)
{
    $first = null;
    $last = null;

    foreach ($visits as $visit) {
        $started = (int) ($visit['started_at'] ?? 0);

        if (($started <= 0) || ($started > (int) $at)) {
            continue;
        }

        $visit = array('id' => (int) ($visit['id'] ?? 0), 'started_at' => $started);

        if (($first === null) || ($started < $first['started_at']) || (($started === $first['started_at']) && ($visit['id'] < $first['id']))) {
            $first = $visit;
        }

        if (($last === null) || ($started > $last['started_at']) || (($started === $last['started_at']) && ($visit['id'] > $last['id']))) {
            $last = $visit;
        }
    }

    return ($first === null) ? null : array('first' => $first['id'], 'last' => $last['id']);
}

/**
 * Whether an act makes the contact a lead or a customer now, in this order:
 * `not_an_act`, `no_contact`, `panel_user` (staff are never counted),
 * `already` (a contact becomes each once), `not_first` (an earlier form,
 * booking, order or paid invoice made it one before), `no_visit` (no visit
 * tied before the act), else `mark`. Pure.
 *
 * @param array $facts kind, contact_id, staff, marked, earlier, touches (pg_lead_touch_pick())
 * @return string
 */
function pg_lead_touch_verdict(array $facts)
{
    if ((int) ($facts['kind'] ?? 0) <= 0) {
        return 'not_an_act';
    }

    if ((int) ($facts['contact_id'] ?? 0) <= 0) {
        return 'no_contact';
    }

    if (!empty($facts['staff'])) {
        return 'panel_user';
    }

    if (!empty($facts['marked'])) {
        return 'already';
    }

    if (!empty($facts['earlier'])) {
        return 'not_first';
    }

    return empty($facts['touches']) ? 'no_visit' : 'mark';
}

/**
 * The booking statuses that count as a booking made: not a hold, which is
 * none yet, and not a cancelled one, as a cancelled order counts for
 * nothing either (an abandoned deposit checkout ends as a cancelled hold
 * that carries the customer). Pure.
 *
 * @return string[]
 */
function pg_lead_touch_booking_statuses()
{
    return array('requested', 'confirmed', 'no_show', 'done');
}

/**
 * The booking sources that are the person's own act on the site: a booking
 * made through the booking widget or a booking link. Panel and API bookings
 * make no lead. Pure.
 *
 * @return string[]
 */
function pg_lead_touch_booking_sources()
{
    return array('site', 'link');
}

/**
 * Whether the contact had an act of the same kind before this one: a lead
 * act a complete form or a booking the person made (pg_lead_touch_booking_statuses()
 * and pg_lead_touch_booking_sources()),
 * a customer act a complete order or a paid sales invoice.
 *
 * @param int    $kind PG_LEAD_JOURNEY_LEAD or PG_LEAD_JOURNEY_CUSTOMER
 * @param int    $contact_id
 * @param string $act
 * @param int    $ref_id the act's own record, left out
 * @return bool
 */
function pg_lead_touch_earlier($kind, $contact_id, $act, $ref_id)
{
    $contact_id = (int) $contact_id;
    $not = function ($own) use ($act, $ref_id) {
        return ($act === $own) ? " AND id <> '" . (int) $ref_id . "'" : '';
    };

    if ($kind === PG_LEAD_JOURNEY_LEAD) {
        // A form staff typed in for the person is not the person's act.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');

        if ((int) db_value("SELECT COUNT(*) FROM forms WHERE contact_id = '" . $contact_id . "' AND complete = 1 AND NOT " . pg_submission_typed_sql() . $not('form') . pg_contact_since_sql('forms', $contact_id)) > 0) {
            return true;
        }

        $user_ids = array_map('intval', (array) db_values("SELECT user_id FROM user WHERE user_contact = '" . $contact_id . "'"));

        // Only a booking the person made (on the site or through a booking
        // link) is a lead act: one staff made in the panel or through the API
        // makes no lead, so it must not keep the person's later act from
        // making one either.
        return $user_ids && function_exists('pg_booking_ready') && pg_booking_ready()
            && ((int) db_value("SELECT COUNT(*) FROM bookings WHERE user_id IN (" . implode(',', $user_ids) . ")
                AND status IN ('" . implode("', '", pg_lead_touch_booking_statuses()) . "')
                AND source IN ('" . implode("', '", pg_lead_touch_booking_sources()) . "')" . $not('booking')) > 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    if ((int) db_value("SELECT COUNT(*) FROM orders WHERE contact_id = '" . $contact_id . "' AND status IN ('complete', 'exported')" . pg_order_own_sale_sql() . $not('order') . pg_contact_since_sql('orders', $contact_id)) > 0) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

    $account_ids = pg_schema_has('erp_accounts', 'contact_id') ? pg_contact_account_all($contact_id) : array();

    return $account_ids
        && ((int) db_value("SELECT COUNT(*) FROM erp_invoices WHERE account_id IN (" . implode(',', $account_ids) . ")
            AND direction = 'sales' AND doc_type = 'invoice' AND status = 'paid'" . $not('invoice')) > 0);
}

/**
 * The name of the lock a contact's lead or customer mark is checked and
 * written under. GET_LOCK names are server-wide, so the database name keeps
 * two sites on one server apart; at most 64 characters. Pure.
 *
 * @param int    $contact_id
 * @param int    $kind
 * @param string $database
 * @return string
 */
function pg_lead_became_lock_name($contact_id, $kind, $database)
{
    return 'pg_lead_became_' . substr(md5((string) $database), 0, 8) . '_' . (int) $kind . '_' . (int) $contact_id;
}

/**
 * A contact's act at its own save path: when it is the contact's first lead
 * or customer act and visits were tied to the contact before it, one
 * journey row keeps its first and last touch (pg_lead_touch_verdict()).
 *
 * @param string   $act        form, booking, order or invoice
 * @param int      $contact_id
 * @param int      $ref_id     the act's record
 * @param int|null $at         the act's time when it is not now (an imported
 *                             marketplace order is dated by the marketplace):
 *                             the row's time, and only visits up to it touch
 * @param bool     $first      the caller found this act to be the contact's
 *                             first of its kind (pg_lead_repair_first()), so
 *                             the later acts are not read as earlier ones
 * @return string the verdict, 'not_ready' before the journey's tables, 'busy'
 *                when another request held the contact's lock too long
 */
function pg_lead_became($act, $contact_id, $ref_id, $at = null, $first = false)
{
    if (!function_exists('pg_lead_ready') || !pg_lead_ready()) {
        return 'not_ready';
    }

    $now = ((int) $at > 0) ? min((int) $at, time()) : time();
    $contact_id = (int) $contact_id;
    $kind = pg_lead_touch_act_kind($act);
    $facts = array('kind' => $kind, 'contact_id' => $contact_id, 'staff' => false, 'marked' => false, 'earlier' => false, 'touches' => null);

    // Two acts of one contact at the same moment (a form sent twice, an order
    // and a paid invoice) would both find no row and write two: the check
    // and the write run under the contact's lock for the kind.
    $lock = '';

    if (($kind > 0) && ($contact_id > 0)) {
        $lock = pg_lead_became_lock_name($contact_id, $kind, defined('DB_DATABASE') ? (string) DB_DATABASE : '');

        if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
            return 'busy';
        }
    }

    // Each fact is read only while the verdict still needs it.
    if (($kind > 0) && ($contact_id > 0)) {
        $facts['staff'] = pg_lead_journey_contact_is_staff($contact_id);
        $facts['marked'] = !$facts['staff']
            && ((int) db_value("SELECT COUNT(*) FROM contact_journey WHERE contact_id = '" . $contact_id . "' AND kind = '" . $kind . "'" . pg_contact_since_sql('contact_journey', $contact_id)) > 0);
        $facts['earlier'] = !$first && !$facts['staff'] && !$facts['marked'] && pg_lead_touch_earlier($kind, $contact_id, (string) $act, (int) $ref_id);
    }

    if (pg_lead_touch_verdict(array('touches' => array(1)) + $facts) === 'mark') {
        $where = "WHERE contact_id = '" . $contact_id . "' AND started_at > 0 AND started_at <= '" . $now . "'" . pg_contact_since_sql('lead_visits', $contact_id);
        $facts['touches'] = pg_lead_touch_pick(array_merge(
            (array) db_items("SELECT id, started_at FROM lead_visits " . $where . " ORDER BY started_at ASC, id ASC LIMIT 1"),
            (array) db_items("SELECT id, started_at FROM lead_visits " . $where . " ORDER BY started_at DESC, id DESC LIMIT 1")
        ), $now);
    }

    $verdict = pg_lead_touch_verdict($facts);

    if ($verdict === 'mark') {
        db_q(
            "INSERT INTO contact_journey (contact_id, kind, at, visit_id, ref_id, detail, first_visit_id, last_visit_id) VALUES (?, ?, ?, 0, ?, ?, ?, ?)",
            array((string) $contact_id, (string) $kind, (string) $now, (string) max(0, (int) $ref_id), (string) $act, (string) $facts['touches']['first'], (string) $facts['touches']['last'])
        );
    }

    if ($lock !== '') {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }

    return $verdict;
}

/**
 * One record as the repair of the contacts passed over reads it: the act it
 * is, the kind it makes and its moment, or null when it makes neither a lead
 * nor a customer. A lead act is a complete form or a booking the person made
 * in a counting status (pg_lead_touch_booking_statuses(),
 * pg_lead_touch_booking_sources()), at the time it was made, a deposit
 * booking at the time its deposit was paid; a customer act is a complete or
 * exported order at its date, or a paid sales invoice at its last
 * settlement (its last change when none is known). Pure.
 *
 * @param array $row act (form, booking, order, invoice), id and the act's own
 *                   fields: complete, at (form); status, source, created_at,
 *                   paid_at (booking); status, at (order); direction,
 *                   doc_type, status, settled_at, updated_at (invoice)
 * @return array|null act, id, kind, at
 */
function pg_lead_repair_act(array $row)
{
    $act = (string) ($row['act'] ?? '');
    $at = 0;

    if ($act === 'form') {
        $at = empty($row['complete']) ? 0 : (int) ($row['at'] ?? 0);
    } elseif ($act === 'booking') {
        $counts = in_array((string) ($row['status'] ?? ''), pg_lead_touch_booking_statuses(), true)
            && in_array((string) ($row['source'] ?? ''), pg_lead_touch_booking_sources(), true);
        $at = !$counts ? 0 : (((int) ($row['paid_at'] ?? 0) > 0) ? (int) $row['paid_at'] : (int) ($row['created_at'] ?? 0));
    } elseif ($act === 'order') {
        $at = in_array((string) ($row['status'] ?? ''), array('complete', 'exported'), true) ? (int) ($row['at'] ?? 0) : 0;
    } elseif ($act === 'invoice') {
        $counts = ((string) ($row['direction'] ?? '') === 'sales') && ((string) ($row['doc_type'] ?? '') === 'invoice') && ((string) ($row['status'] ?? '') === 'paid');
        $at = !$counts ? 0 : (((int) ($row['settled_at'] ?? 0) > 0) ? (int) $row['settled_at'] : (int) ($row['updated_at'] ?? 0));
    }

    return ($at > 0) ? array('act' => $act, 'id' => (int) ($row['id'] ?? 0), 'kind' => pg_lead_touch_act_kind($act), 'at' => $at) : null;
}

/**
 * A contact's first act of a kind among its records (pg_lead_repair_act()):
 * the earliest; at the same second a form before a booking and an order
 * before an invoice, then the lower id. Pure.
 *
 * @param int     $kind PG_LEAD_JOURNEY_LEAD or PG_LEAD_JOURNEY_CUSTOMER
 * @param array[] $rows the contact's records, raw or already read
 * @return array|null act, id, kind, at
 */
function pg_lead_repair_first($kind, array $rows)
{
    $order = array('form' => 0, 'booking' => 1, 'order' => 0, 'invoice' => 1);
    $first = null;

    foreach ($rows as $row) {
        $act = pg_lead_repair_act($row);

        if (($act === null) || ($act['kind'] !== (int) $kind)) {
            continue;
        }

        $place = array($act['at'], $order[$act['act']], $act['id']);

        if (($first === null) || ($place < array($first['at'], $order[$first['act']], $first['id']))) {
            $first = $act;
        }
    }

    return $first;
}

/**
 * The next contacts with a tied visit, in contact id order, and which of
 * their two rows they still lack: one read of lead_visits (idx_contact_started)
 * and one of contact_journey (idx_contact_at).
 *
 * @param int $after the last contact id of the batch before
 * @param int $limit
 * @return array last (the batch's last contact id, 0 at the end), wanted (contact id => kind => true)
 */
function pg_lead_repair_wanted($after, $limit)
{
    $ids = array_map('intval', (array) db_values("SELECT DISTINCT contact_id FROM lead_visits
        WHERE contact_id > '" . (int) $after . "' ORDER BY contact_id ASC LIMIT " . max(1, (int) $limit)));
    $wanted = array();

    foreach ($ids as $id) {
        $wanted[$id] = array(PG_LEAD_JOURNEY_LEAD => true, PG_LEAD_JOURNEY_CUSTOMER => true);
    }

    if ($ids) {
        foreach ((array) db_items("SELECT contact_id, kind FROM contact_journey WHERE contact_id IN (" . implode(',', $ids) . ")
            AND kind IN ('" . PG_LEAD_JOURNEY_LEAD . "', '" . PG_LEAD_JOURNEY_CUSTOMER . "')") as $row) {
            unset($wanted[(int) $row['contact_id']][(int) $row['kind']]);
        }
    }

    return array('last' => $ids ? max($ids) : 0, 'wanted' => array_filter($wanted));
}

/**
 * The complete forms or the complete and exported orders with a contact in
 * one window of ids, read by the primary key: neither table has an index on
 * its contact, so the repair walks each once in windows instead of asking
 * per contact.
 *
 * @param string $act  form or order
 * @param int    $from the window's first id less one
 * @param int    $to   the window's last id
 * @return array[] contact_id and the record's fields for pg_lead_repair_act()
 */
function pg_lead_repair_slice($act, $from, $to)
{
    $range = "id > '" . (int) $from . "' AND id <= '" . (int) $to . "' AND contact_id > 0";

    if ($act === 'form') {
        $sql = "SELECT id, contact_id, complete, submitted_timestamp AS at, 'form' AS act FROM forms WHERE " . $range . " AND complete = 1";
    } else {
        $sql = "SELECT id, contact_id, status, order_date AS at, 'order' AS act FROM orders WHERE " . $range . " AND status IN ('complete', 'exported')";
    }

    return (array) db_items($sql);
}

/**
 * The contacts' bookings and sales invoices, each contact's records for
 * pg_lead_repair_act(): accounts by user.user_contact, bookings by
 * bookings.idx_user, ledger accounts by erp_accounts.idx_contact, invoices by
 * erp_invoices.idx_account and their last settlement by
 * erp_settlements.idx_invoice.
 *
 * @param int[] $contact_ids
 * @return array contact id => records
 */
function pg_lead_repair_rows(array $contact_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $contact_ids = array_values(array_filter(array_map('intval', $contact_ids)));
    $out = array();

    if (!$contact_ids) {
        return $out;
    }

    $in = implode(',', $contact_ids);

    if (function_exists('pg_booking_ready') && pg_booking_ready()) {
        $users = array();

        foreach ((array) db_items("SELECT user_id, user_contact FROM user WHERE user_contact IN (" . $in . ")") as $user) {
            $users[(int) $user['user_id']] = (int) $user['user_contact'];
        }

        if ($users) {
            $paid = pg_schema_has('bookings', 'paid_at') ? 'paid_at' : '0 AS paid_at';

            foreach ((array) db_items("SELECT id, user_id, status, source, created_at, " . $paid . " FROM bookings
                WHERE user_id IN (" . implode(',', array_keys($users)) . ")") as $booking) {
                $out[$users[(int) $booking['user_id']]][] = array('act' => 'booking') + $booking;
            }
        }
    }

    if (pg_schema_has('erp_accounts', 'contact_id')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

        $accounts = array();

        foreach (pg_contact_accounts_all($contact_ids) as $number => $ids) {
            $accounts += array_fill_keys($ids, $number);
        }

        $invoices = $accounts ? (array) db_items("SELECT id, account_id, direction, doc_type, status, updated_at FROM erp_invoices
            WHERE account_id IN (" . implode(',', array_keys($accounts)) . ") AND direction = 'sales' AND doc_type = 'invoice' AND status = 'paid'") : array();
        $settled = array();

        if ($invoices && pg_schema_has('erp_settlements', 'created_at')) {
            foreach ((array) db_items("SELECT s.invoice_id, MAX(s.created_at) AS settled_at FROM "
                . pg_erp_settlements_sql("e.invoice_id IN (" . implode(',', array_map('intval', array_column($invoices, 'id'))) . ")") . " s GROUP BY s.invoice_id") as $row) {
                $settled[(int) $row['invoice_id']] = (int) $row['settled_at'];
            }
        }

        foreach ($invoices as $invoice) {
            $out[$accounts[(int) $invoice['account_id']]][] = array('act' => 'invoice', 'settled_at' => $settled[(int) $invoice['id']] ?? 0) + $invoice;
        }
    }

    return $out;
}

/**
 * The repair of one contact passed over: for each row it still lacks, its
 * first act of that kind is judged as of that act's moment and the row
 * written with it (pg_lead_became()): not a panel user, a tied visit started
 * at or before it, the first and last visit up to it. A contact that already
 * has the row gets 'already', so a second run writes nothing.
 *
 * @param int     $contact_id
 * @param array   $kinds   kind => true, the rows it lacks
 * @param array[] $records its records (pg_lead_repair_act())
 * @return array kind => verdict, 'no_act' when it has no act of the kind
 */
function pg_lead_repair_contact($contact_id, array $kinds, array $records)
{
    $verdicts = array();

    foreach (array_keys($kinds) as $kind) {
        $first = pg_lead_repair_first((int) $kind, $records);
        $verdicts[(int) $kind] = ($first === null) ? 'no_act' : pg_lead_became($first['act'], (int) $contact_id, $first['id'], $first['at'], true);
    }

    return $verdicts;
}

/**
 * A booking made on the site by a signed-in person: the contact of the
 * account becomes a lead (pg_lead_became()).
 *
 * @param int $user_id
 * @param int $booking_id
 * @return string
 */
function pg_lead_became_booking($user_id, $booking_id)
{
    if (((int) $user_id <= 0) || !function_exists('pg_lead_ready') || !pg_lead_ready()) {
        return 'no_contact';
    }

    return pg_lead_became('booking', (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . (int) $user_id . "'"), (int) $booking_id);
}

/**
 * The visitor's return to an order another request completed (the payment
 * service's message): the browser here is tied to the order's contact, and
 * the contact becomes a customer when the message found no visit tied to it
 * yet ('already' when it wrote the row).
 *
 * @param int $order_id
 * @return string pg_lead_became()'s verdict, 'no_contact' without one
 */
function pg_lead_order_return($order_id)
{
    $contact_id = (int) db_value("SELECT contact_id FROM orders WHERE id = '" . (int) $order_id . "'");

    if ($contact_id <= 0) {
        return 'no_contact';
    }

    if (function_exists('pg_lead_tie')) {
        pg_lead_tie('order', $contact_id, (int) $order_id);
    }

    return pg_lead_became('order', $contact_id, (int) $order_id);
}

/**
 * A sales invoice paid in full: the contact of its account becomes a
 * customer (pg_lead_became()).
 *
 * @param int $invoice_id
 * @return string
 */
function pg_lead_became_invoice($invoice_id)
{
    if (!function_exists('pg_lead_ready') || !pg_lead_ready() || !pg_schema_has('erp_accounts', 'contact_id')) {
        return 'not_ready';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

    $contact_id = pg_contact_of_account((int) db_value("SELECT account_id FROM erp_invoices
        WHERE id = '" . (int) $invoice_id . "' AND direction = 'sales' AND doc_type = 'invoice'"));

    return pg_lead_became('invoice', $contact_id, (int) $invoice_id);
}

/**
 * A choice of the report's address, the first allowed one when it is not
 * one of them. Pure.
 *
 * @param mixed    $value
 * @param string[] $allowed
 * @return string
 */
function pg_lead_sources_choice($value, array $allowed)
{
    return (is_string($value) && in_array($value, $allowed, true)) ? $value : (string) $allowed[0];
}

/**
 * The share of leads that became customers, a whole percent; null with no
 * lead. Pure.
 *
 * @param int $converted
 * @param int $leads
 * @return int|null
 */
function pg_lead_sources_share($converted, $leads)
{
    return ((int) $leads > 0) ? (int) round(100 * (int) $converted / (int) $leads) : null;
}

/**
 * The report's rows grouped by the touch's channel, campaign or landing
 * page ('' when the visit had none): leads, those of them that became
 * customers, customers and their first orders' revenue. A touch whose visit
 * is gone (trimmed by the keep period) is a group of its own with key '' and
 * gone true, so it never mixes with the visits that had no campaign. Most
 * leads first, then most customers, then by name. Pure.
 *
 * @param array[] $rows kind, channel, campaign, landing_page, converted, revenue, gone
 * @param string  $by   channel, campaign or landing_page
 * @return array[] key, gone, leads, converted, customers, revenue, share
 */
function pg_lead_sources_group(array $rows, $by)
{
    $groups = array();

    foreach ($rows as $row) {
        $gone = !empty($row['gone']);
        $key = $gone ? '' : (string) ($row[$by] ?? '');
        // Without regard to case, as Visitors counts a value
        // (pg_visitor_merge_rows()); the first spelling is the one shown.
        $slot = ($gone ? 'gone:' : 'key:') . mb_strtolower($key, 'UTF-8');

        if (!isset($groups[$slot])) {
            $groups[$slot] = array('key' => $key, 'gone' => $gone, 'leads' => 0, 'converted' => 0, 'customers' => 0, 'revenue' => 0, 'share' => null);
        }

        if ((int) $row['kind'] === PG_LEAD_JOURNEY_LEAD) {
            $groups[$slot]['leads']++;
            $groups[$slot]['converted'] += empty($row['converted']) ? 0 : 1;
        } elseif ((int) $row['kind'] === PG_LEAD_JOURNEY_CUSTOMER) {
            $groups[$slot]['customers']++;
            $groups[$slot]['revenue'] += (int) ($row['revenue'] ?? 0);
        }
    }

    foreach ($groups as $key => $group) {
        $groups[$key]['share'] = pg_lead_sources_share($group['converted'], $group['leads']);
    }

    $groups = array_values($groups);

    usort($groups, function ($a, $b) {
        if ($a['leads'] !== $b['leads']) {
            return $b['leads'] - $a['leads'];
        }

        if ($a['customers'] !== $b['customers']) {
            return $b['customers'] - $a['customers'];
        }

        if ($a['key'] !== $b['key']) {
            return strcmp($a['key'], $b['key']);
        }

        return (int) $a['gone'] - (int) $b['gone'];
    });

    return $groups;
}

/**
 * The groups added up. Pure.
 *
 * @param array[] $groups pg_lead_sources_group()
 * @return array leads, converted, customers, revenue, share
 */
function pg_lead_sources_totals(array $groups)
{
    $totals = array('leads' => 0, 'converted' => 0, 'customers' => 0, 'revenue' => 0);

    foreach ($groups as $group) {
        foreach ($totals as $name => $value) {
            $totals[$name] = $value + (int) $group[$name];
        }
    }

    return $totals + array('share' => pg_lead_sources_share($totals['converted'], $totals['leads']));
}

/**
 * A customer row as the report reads it, judged at read (the row is never
 * changed): null when it makes no customer, else when the contact became one
 * and the revenue it brings in minor units. Pure.
 * - A paid-invoice row, or an order row whose order is gone (deleted,
 *   purged) or was not read, is read as written with no revenue.
 * - An order the Customers report counts (pg_customer_value_order_counts())
 *   is the customer, worth its total less any refund
 *   (pg_customer_value_order_base(): in the base currency).
 * - An order it does not count (cancelled, refunded in full) is no
 *   customer: the contact's next counting order after it takes the row over,
 *   with that order's time and amount; with none, no customer.
 *
 * @param array      $row    at, detail, ref_id
 * @param array|null $order  the row's own order: id, status, cancelled_at, total, refunded_amount, order_date
 * @param array[]    $others the contact's other orders, the same columns, in any order
 * @return array|null at, revenue
 */
function pg_lead_customer_read(array $row, $order, array $others)
{
    if (((string) ($row['detail'] ?? '') !== 'order') || !is_array($order)) {
        return array('at' => (int) $row['at'], 'revenue' => 0);
    }

    if (pg_customer_value_order_counts($order)) {
        return array('at' => (int) $row['at'], 'revenue' => pg_customer_value_order_base($order));
    }

    $own = array((int) $order['order_date'], (int) $order['id']);
    $next = null;

    foreach ($others as $other) {
        $place = array((int) $other['order_date'], (int) $other['id']);

        if (($place <= $own) || !pg_customer_value_order_counts($other)) {
            continue;
        }

        if (($next === null) || ($place < array((int) $next['order_date'], (int) $next['id']))) {
            $next = $other;
        }
    }

    return ($next === null) ? null : array('at' => (int) $next['order_date'], 'revenue' => pg_customer_value_order_base($next));
}

/**
 * The orders the customer rows name, and for a row whose own order does not
 * count, the contact's complete or exported orders a later one may take it
 * over from: own (by order id), others (by contact id).
 *
 * @param array[] $rows contact_id, detail, ref_id
 * @return array own, others
 */
function pg_lead_customer_orders(array $rows)
{
    $out = array('own' => array(), 'others' => array());
    $ids = array();

    foreach ($rows as $row) {
        if ((string) $row['detail'] === 'order') {
            $ids[(int) $row['ref_id']] = (int) $row['contact_id'];
        }
    }

    if (!$ids) {
        return $out;
    }

    $columns = 'id, contact_id, status, total, order_date, '
        . (pg_schema_has('orders', 'cancelled_at') ? 'cancelled_at' : '0 AS cancelled_at') . ', '
        . pg_customer_value_order_back_sql('orders', pg_schema_has('orders', 'refunded_amount')) . ' AS refunded_amount, '
        . (pg_schema_has('orders', 'return_paid') ? 'follows_kind, return_paid' : "'' AS follows_kind, 0 AS return_paid") . ', '
        . (pg_order_charged_ready() ? 'charged_currency, charged_rate' : "'' AS charged_currency, 0 AS charged_rate");
    $contacts = array();

    foreach (array_chunk(array_keys($ids), 500) as $chunk) {
        foreach ((array) db_items("SELECT " . $columns . " FROM orders WHERE id IN (" . implode(',', $chunk) . ")") as $order) {
            $out['own'][(int) $order['id']] = $order;

            if (!pg_customer_value_order_counts($order)) {
                $contacts[$ids[(int) $order['id']]] = true;
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    foreach (array_chunk(array_keys($contacts), 500) as $chunk) {
        foreach ((array) db_items("SELECT " . $columns . " FROM orders WHERE contact_id IN (" . implode(',', $chunk) . ") AND status IN ('complete', 'exported')" . pg_order_own_sale_sql()) as $order) {
            $out['others'][(int) $order['contact_id']][] = $order;
        }
    }

    return $out;
}

/**
 * pg_customer_value_order_counts() of the orders table in SQL, on the amount
 * pg_lead_customer_orders() reads: an order credited in full on its return
 * invoices counts as little as one refunded in full.
 *
 * @param bool|null $has_returned as pg_customer_value_order_back_sql() takes it
 * @return string
 */
function pg_lead_order_counts_sql($has_returned = null)
{
    $back = pg_customer_value_order_back_sql('orders', pg_schema_has('orders', 'refunded_amount'), $has_returned);

    return "orders.status IN ('complete', 'exported')"
        . (pg_schema_has('orders', 'cancelled_at') ? " AND COALESCE(orders.cancelled_at, 0) = 0" : '')
        . ' AND (' . $back . ' <= 0 OR ' . $back . ' < orders.total)';
}

/**
 * The lead and customer rows of a period with the touch's visit, each
 * contact's earliest row of a kind only (a merge moves both contacts' rows
 * to the one kept, and a contact becomes a lead or a customer once): its
 * channel, campaign and landing page; whether a lead's contact became a
 * customer at or after the lead (one who bought first is no conversion); a
 * customer's revenue. With commerce on, each customer row is judged by its
 * order (pg_lead_customer_read()): a row taken over by a later order counts
 * in that order's period, so a row before the period is read when a counting
 * order of the contact falls in it. Two people who had one contact number are
 * two contacts here (includes/fn/contact_number_since.php).
 *
 * @param int    $from
 * @param int    $to    the first second after the period
 * @param string $touch first or last
 * @return array[] kind, channel, campaign, landing_page, converted, revenue, gone (the visit was trimmed)
 */
function pg_lead_sources_read($from, $to, $touch)
{
    if (!function_exists('pg_lead_ready') || !pg_lead_ready()) {
        return array();
    }

    $from = (int) $from;
    $to = (int) $to;
    $commerce = defined('ECOMMERCE') && (ECOMMERCE === true);
    $visit = ($touch === 'last') ? 'j.last_visit_id' : 'j.first_visit_id';
    $customer = "'" . PG_LEAD_JOURNEY_CUSTOMER . "'";
    $earlier = '';
    $given = pg_contact_since_all();
    $whose = function ($contact_id, $at) use ($given) {
        return (isset($given[(int) $contact_id]) && ((int) $at <= $given[(int) $contact_id])) ? -(int) $contact_id : (int) $contact_id;
    };
    // An earlier holder's row is no first row of today's.
    $another = $given ? " AND NOT ((" . pg_contact_since_older('e.contact_id', 'e.at', $given) . ") AND NOT (" . pg_contact_since_older('j.contact_id', 'j.at', $given) . "))" : '';

    if ($commerce) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
        $counted = pg_lead_order_counts_sql();
        $earlier = " OR (j.kind = " . $customer . " AND j.detail = 'order' AND j.at < '" . $from . "'
                AND EXISTS (SELECT 1 FROM orders WHERE orders.id = j.ref_id AND NOT (" . $counted . "))
                AND EXISTS (SELECT 1 FROM orders WHERE orders.contact_id = j.contact_id AND orders.id <> j.ref_id AND " . $counted . pg_order_own_sale_sql() . "
                    AND orders.order_date >= '" . $from . "' AND orders.order_date < '" . $to . "'))";
    }

    $found = (array) db_items("SELECT j.contact_id, j.kind, j.at, j.detail, j.ref_id, v.channel, v.campaign, v.landing_page, v.id AS visit_id
        FROM contact_journey j
        LEFT JOIN lead_visits v ON v.id = " . $visit . "
        WHERE j.kind IN ('" . PG_LEAD_JOURNEY_LEAD . "', " . $customer . ") AND ((j.at >= '" . $from . "' AND j.at < '" . $to . "')" . $earlier . ")
            AND NOT EXISTS (SELECT 1 FROM contact_journey e WHERE e.contact_id = j.contact_id AND e.kind = j.kind AND (e.at < j.at OR (e.at = j.at AND e.id < j.id))" . $another . ")");

    // Every customer row of the leads' contacts, to tell whether each lead
    // became a customer at or after it.
    $leads = array();

    foreach ($found as $row) {
        if ((int) $row['kind'] === PG_LEAD_JOURNEY_LEAD) {
            $leads[(int) $row['contact_id']] = true;
        }
    }

    $customers = array();

    foreach (array_chunk(array_keys($leads), 500) as $chunk) {
        foreach ((array) db_items("SELECT contact_id, at, detail, ref_id FROM contact_journey WHERE kind = " . $customer . " AND contact_id IN (" . implode(',', $chunk) . ")") as $row) {
            $customers[] = $row;
        }
    }

    $orders = $commerce ? pg_lead_customer_orders(array_merge($found, $customers)) : array('own' => array(), 'others' => array());
    $judge = function ($row) use ($orders, $whose) {
        $others = array_filter($orders['others'][(int) $row['contact_id']] ?? array(), function ($order) use ($row, $whose) {
            return $whose($row['contact_id'], $order['order_date']) === $whose($row['contact_id'], $row['at']);
        });

        return pg_lead_customer_read($row, $orders['own'][(int) $row['ref_id']] ?? null, $others);
    };
    $became = array();

    foreach ($customers as $row) {
        $read = $judge($row);

        if ($read !== null) {
            $became[$whose($row['contact_id'], $row['at'])][] = $read['at'];
        }
    }

    $rows = array();

    foreach ($found as $row) {
        $kind = (int) $row['kind'];
        $converted = false;
        $revenue = 0;

        if ($kind === PG_LEAD_JOURNEY_CUSTOMER) {
            $read = $judge($row);

            if (($read === null) || ($read['at'] < $from) || ($read['at'] >= $to)) {
                continue;
            }

            $revenue = $read['revenue'];
        } else {
            foreach ($became[$whose($row['contact_id'], $row['at'])] ?? array() as $at) {
                $converted = $converted || ($at >= (int) $row['at']);
            }
        }

        $rows[] = array(
            'kind'         => $kind,
            'channel'      => (string) $row['channel'],
            'campaign'     => (string) $row['campaign'],
            'landing_page' => (string) $row['landing_page'],
            'converted'    => $converted,
            'revenue'      => $revenue,
            'gone'         => $row['visit_id'] === null,
        );
    }

    return $rows;
}

/**
 * A group's name as the report shows it: a channel by the visitor reports'
 * names, an empty key in words; a touch whose visit is gone is "Not known".
 *
 * @param string $by   channel, campaign or landing_page
 * @param string $key
 * @param bool   $gone the group's gone (pg_lead_sources_group())
 * @return string
 */
function pg_lead_sources_label($by, $key, $gone = false)
{
    if ($gone) {
        return lang('Not known');
    }

    if ($key === '') {
        return ($by === 'campaign') ? lang('No campaign') : lang('Not known');
    }

    return ($by === 'channel') ? pg_lead_journey_channel_label($key) : $key;
}
