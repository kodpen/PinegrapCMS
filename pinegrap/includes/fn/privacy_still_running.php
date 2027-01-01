<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What of an order, a person or a submitted form still runs, for the
 * retention rules (includes/fn/privacy_retention.php): a rule looks at how
 * old a record is, and much lives longer than its shortest period. Each
 * function answers the skip reasons of pg_privacy_rule_skip_reasons() with
 * how many things hold the record; the next pass asks again, so a record is
 * taken once what held it has ended. A new kind of thing with an end of its
 * own is added here.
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
 * What orders are still needed for with their buyer and address: an event
 * still to come, goods or access that were not handed over, a return period
 * that is open.
 *
 * @param int[] $order_ids
 * @param int   $now
 * @return array  event, to_send, return_period (counts)
 */
function pg_privacy_running_orders(array $order_ids, $now)
{
    $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));
    $running = array('event' => 0, 'to_send' => 0, 'return_period' => 0);

    foreach (array_chunk($order_ids, 500) as $ids) {
        $running['event'] += pg_privacy_running_events($ids, $now);
        $running['to_send'] += pg_privacy_running_goods($ids, $now) + pg_privacy_running_proofs($ids, $now);
        $running['return_period'] += pg_privacy_running_return_periods($ids, $now);
    }

    return $running;
}

/**
 * What holds orders by their own state: an open return or a withdrawal
 * nobody answered, a refund that waits or failed, no invoice yet, a gift
 * card sold with them that can still be spent, a booking ahead, a
 * subscription that began with them, and what still runs. Another order of
 * the same person holds none of them.
 *
 * @param int[] $order_ids
 * @param int   $now
 * @return array  reason => count
 */
function pg_privacy_order_facts(array $order_ids, $now)
{
    $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));

    if (!$order_ids) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_first_orders.php');

    $in = "IN (" . implode(', ', $order_ids) . ")";
    $facts = array('open_return' => 0);

    if (pg_schema_has('order_returns', 'status') && function_exists('pg_return_open_statuses')) {
        $facts['open_return'] = (int) db_value("SELECT COUNT(*) FROM order_returns WHERE (order_id " . $in . ") AND " . _pg_privacy_export_in('status', pg_return_open_statuses()));
    }

    if (pg_schema_has('order_withdrawals', 'status')) {
        $facts['open_return'] += (int) db_value("SELECT COUNT(*) FROM order_withdrawals WHERE (order_id " . $in . ") AND (status = 'received')");
    }

    if (pg_schema_has('orders', 'refund_status')) {
        $facts['refund'] = (int) db_value("SELECT COUNT(*) FROM orders WHERE (id " . $in . ") AND " . _pg_privacy_export_in('refund_status', pg_privacy_rule_refund_open_statuses()));
    }

    if (pg_schema_has('gift_cards', 'balance')) {
        $facts['balance'] = (int) db_value("SELECT COUNT(*) FROM gift_cards WHERE (order_id " . $in . ") AND " . pg_privacy_rule_balance_where($now));
    }

    if (pg_schema_has('bookings', 'order_id') && function_exists('pg_booking_erase_cancel_where')) {
        $facts['booking'] = (int) db_value("SELECT COUNT(*) FROM bookings WHERE (order_id " . $in . ") AND " . pg_booking_erase_cancel_where($now));
    }

    // Without its buyer an order that waits for its invoice gets none any more.
    $facts['invoice'] = count(pg_contact_orders_to_invoice(db_values("SELECT DISTINCT contact_id FROM orders WHERE (id " . $in . ") AND (contact_id > 0)"), "(orders.id " . $in . ")"));
    $facts['subscription'] = pg_subscription_first_orders_running($order_ids);

    return $facts + pg_privacy_running_orders($order_ids, $now);
}

/**
 * Which of these orders are held, and by what. Many are asked at once and
 * only a part that holds something is asked again by halves, as few old
 * orders are held: the count beforehand of a shop with many orders asks
 * what the nightly run asks of each.
 *
 * @param int[] $order_ids
 * @param int   $now
 * @return array  order id => reason
 */
function pg_privacy_orders_held(array $order_ids, $now)
{
    $order_ids = array_values($order_ids);
    $reason = pg_privacy_rule_skip_reason(pg_privacy_order_facts($order_ids, $now));

    if ($reason === '') {
        return array();
    }

    if (count($order_ids) === 1) {
        return array((int) $order_ids[0] => $reason);
    }

    $held = array();

    foreach (array_chunk($order_ids, (int) ceil(count($order_ids) / 2)) as $half) {
        $held += pg_privacy_orders_held($half, $now);
    }

    return $held;
}

/**
 * The lines of orders that reserved an event not over yet, with a ticket or
 * without one: the list of visitors, the tickets page and a changed date
 * read the order's buyer. Not a line whose tickets are void, nor one given
 * back whole.
 *
 * @param int[] $order_ids
 * @param int   $now
 * @return int
 */
function pg_privacy_running_events(array $order_ids, $now)
{
    if (!$order_ids || !pg_schema_has('order_items', 'calendar_event_id')) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    $tickets = pg_schema_has('event_tickets', 'state')
        ? " AND (NOT EXISTS (SELECT 1 FROM event_tickets AS t WHERE t.order_item_id = order_items.id) OR EXISTS (SELECT 1 FROM event_tickets AS t WHERE (t.order_item_id = order_items.id) AND (t.state <> 'void')))"
        : '';
    $count = 0;

    foreach ((array) db_items("SELECT order_items.calendar_event_id, order_items.recurrence_number, COUNT(*) AS places
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE (order_items.order_id IN (" . implode(', ', $order_ids) . ")) AND (order_items.calendar_event_id > 0)
            AND (orders.status IN ('complete', 'exported'))" . pg_order_item_active_sql() . "
            AND NOT " . pg_order_proof_line_given_back_sql('order_items') . $tickets . "
        GROUP BY order_items.calendar_event_id, order_items.recurrence_number") as $row) {
        $count += pg_privacy_event_ahead($row, $now) ? (int) $row['places'] : 0;
    }

    return $count;
}

/**
 * Whether the event a row names is still to come or running: a series until
 * its last date. One that was deleted is over.
 *
 * @param array $row  calendar_event_id, recurrence_number
 * @param int   $now
 * @return bool
 */
function pg_privacy_event_ahead(array $row, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');

    $event_id = (int) $row['calendar_event_id'];
    $dates = pg_check_in_ticket_for_dates($row, pg_event_ticket_row_is_series($row) ? pg_event_ticket_series($event_id) : null);
    $last = get_calendar_event($event_id, end($dates));

    return is_array($last) && $last && !pg_event_ticket_event_over($last, $now);
}

/**
 * The orders with goods still to be sent or handed over, or with access that
 * opens on a day to come. What was sold on pre-order counts while its
 * product is not out, and PG_PICK_WAITING_DAYS after it, however old the
 * order is: pg_units_to_send() knows nothing of such a line once the order is
 * older than PG_PREORDER_ORDER_DAYS.
 *
 * @param int[] $order_ids
 * @param int   $now
 * @return int
 */
function pg_privacy_running_goods(array $order_ids, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');

    $market = pg_privacy_marketplace_orders($order_ids);
    $open = count(pg_privacy_coming_orders(array('order_ids' => array_values(array_diff($order_ids, array_keys($market)))), $now))
        + count(pg_privacy_marketplace_rest($market, $now));

    if ($open || !$order_ids || !pg_order_item_preorder_ready()) {
        return $open;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    $since = date('Y-m-d', (int) $now - PG_PICK_WAITING_DAYS * 86400);
    $closed = pg_preorder_access_ready() ? '(order_items.access_from IS NULL)' : '(1 = 0)';
    $lines = (array) db_items("SELECT order_items.id, order_items.order_id, order_items.ship_to_id,
            (" . pg_preorder_line_waits_sql(date('Y-m-d', (int) $now)) . " AND " . $closed . ") AS access_waits
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id IN (" . implode(', ', $order_ids) . ")) AND (orders.status IN ('complete', 'exported')) AND (orders.type <> 'local')
            AND ((order_items.preorder_date >= '" . e($since) . "') OR " . pg_preorder_line_moved_sql($since) . ")" . pg_order_item_active_sql() . "
            AND NOT " . pg_order_proof_line_given_back_sql('order_items'));
    $units = $lines ? pg_orders_units_to_send(array_column($lines, 'order_id'), $now) : array();

    return count(pg_privacy_running_preorders($lines, $units));
}

/**
 * The lines of each marketplace order among these as the import keeps them.
 *
 * @param int[] $order_ids
 * @return array  order id => lines (marketplace_order_map.lines_json)
 */
function pg_privacy_marketplace_orders(array $order_ids)
{
    $orders = array();

    if ($order_ids && pg_schema_has('marketplace_order_map', 'lines_json')) {
        foreach ((array) db_items("SELECT order_id, lines_json FROM marketplace_order_map WHERE order_id IN (" . implode(', ', array_map('intval', $order_ids)) . ")") as $row) {
            $orders[(int) $row['order_id']] = array_merge($orders[(int) $row['order_id']] ?? array(), array_filter((array) json_decode((string) $row['lines_json'], true), 'is_array'));
        }
    }

    return $orders;
}

/**
 * The marketplace orders with goods still to be sent. Read as the shop's
 * other orders are (pg_units_to_send()), with two differences: what the
 * marketplace cancelled once a part had left stands on the import's lines
 * alone and counts as sent, and so does an order nobody counted the units of
 * whose address has a ship date, which the import writes only once the
 * marketplace says that it was shipped.
 *
 * @param array $orders  pg_privacy_marketplace_orders()
 * @param int   $now
 * @return int[] order ids
 */
function pg_privacy_marketplace_rest(array $orders, $now)
{
    if (!$orders) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $cancelled = array();
    $loose = array();

    foreach ($orders as $order_id => $lines) {
        foreach ($lines as $line) {
            $units = (int) ($line['warned'] ?? 0);
            $item = (int) ($line['order_item_id'] ?? 0);

            if ($item > 0) {
                $cancelled[$order_id][$item] = ($cancelled[$order_id][$item] ?? 0) + $units;
                $units = 0;
            }

            $loose[$order_id] = ($loose[$order_id] ?? 0) + $units + (int) ($line['unmatched'] ?? 0);
        }
    }

    $units = pg_orders_units_to_send(array_keys($orders), $now, $cancelled);
    $left = array();

    foreach ((array) db_items("SELECT order_items.id, order_items.order_id
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        WHERE (order_items.order_id IN (" . implode(', ', array_keys($orders)) . ")) AND (orders.status IN ('complete', 'exported')) AND (order_items.ship_to_id > 0)
            AND ((order_items.show_shipped_quantity <> 0) OR (order_items.shipped_quantity > 0) OR (ship_tos.ship_date IS NULL) OR (ship_tos.ship_date = '0000-00-00'))") as $line) {
        $order_id = (int) $line['order_id'];
        $left[$order_id] = ($left[$order_id] ?? 0) + (int) ($units[$order_id][(int) $line['id']]['to_send'] ?? 0);
    }

    return array_keys(array_filter($left, function ($count, $order_id) use ($loose) {
        return $count > ($loose[$order_id] ?? 0);
    }, ARRAY_FILTER_USE_BOTH));
}

/**
 * The orders whose pre-order lines still wait: a line to be sent until its
 * units are known to have left, any other until its access opens. Pure.
 *
 * @param array[] $lines  id, order_id, ship_to_id, access_waits
 * @param array   $units  pg_orders_units_to_send()
 * @return int[] order ids
 */
function pg_privacy_running_preorders(array $lines, array $units)
{
    $orders = array();

    foreach ($lines as $line) {
        $one = $units[(int) $line['order_id']][(int) $line['id']] ?? array();
        $waits = ((int) $line['ship_to_id'] > 0)
            ? ((int) ($one['to_send'] ?? 0) > 0) || (empty($one['known']) && ((int) ($one['ordered'] ?? 0) > (int) ($one['refunded'] ?? 0)))
            : !empty($line['access_waits']);

        if ($waits) {
            $orders[(int) $line['order_id']] = (int) $line['order_id'];
        }
    }

    return array_values($orders);
}

/**
 * The orders with a proof somebody sent, answered or asked about in the last
 * PG_PICK_WAITING_DAYS: what is printed on the goods is being agreed, and
 * the order may be older than the days its goods are known to wait.
 *
 * @param int[] $order_ids
 * @param int   $now
 * @return int
 */
function pg_privacy_running_proofs(array $order_ids, $now)
{
    if (!$order_ids || !pg_schema_has('order_item_proofs', 'order_id')) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(DISTINCT order_item_proofs.order_id)
        FROM order_item_proofs
        INNER JOIN orders ON orders.id = order_item_proofs.order_id
        WHERE (order_item_proofs.order_id IN (" . implode(', ', $order_ids) . ")) AND (orders.status IN ('complete', 'exported'))
            AND (order_item_proofs.updated_at >= " . ((int) $now - PG_PICK_WAITING_DAYS * 86400) . ")");
}

/**
 * The orders whose buyer may still send goods back. Only an order young
 * enough for the shop's period, or the longer one it was sold under, is
 * looked at more closely.
 *
 * @param int[] $order_ids
 * @param int   $now
 * @return int
 */
function pg_privacy_running_return_periods(array $order_ids, $now)
{
    if (!$order_ids || !pg_returns_ready()) {
        return 0;
    }

    $kept = pg_return_period_keep_ready() ? 'GREATEST(' . (int) pg_return_period()['days'] . ', IFNULL(orders.return_period_days, 0))' : (string) (int) pg_return_period()['days'];
    $open = array();

    // The days run from the delivery, which an order may wait for.
    foreach ((array) db_items("SELECT ship_tos.id, ship_tos.order_id
        FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        WHERE (ship_tos.order_id IN (" . implode(', ', $order_ids) . ")) AND (orders.status IN ('complete', 'exported'))
            AND (orders.order_date + (" . $kept . " + " . PG_PICK_WAITING_DAYS . ") * 86400 >= " . (int) $now . ")") as $row) {
        if (isset($open[(int) $row['order_id']])) {
            continue;
        }

        $state = pg_return_delivery_state($row['order_id'], $row['id'], date('Y-m-d', (int) $now));

        if (!empty($state['window']['open'])) {
            $open[(int) $row['order_id']] = true;
        }
    }

    return count($open);
}

/**
 * The rights and the money a person would lose with their contact and
 * account: a membership or a folder access that has not ended, reward points
 * they can still turn into something, a commission not paid to them or still
 * to be earned. A disabled account can use neither access nor points.
 *
 * @param array $found  pg_privacy_export_find()
 * @param array $scope  user_ids
 * @param int   $now
 * @return array  access, points, commission (counts)
 */
function pg_privacy_running_rights(array $found, array $scope, $now)
{
    $today = date('Y-m-d', (int) $now);
    $running = array('access' => 0, 'points' => 0, 'commission' => 0);
    $codes = array();

    foreach ($found['contacts'] as $row) {
        $running['access'] += (pg_membership_refusal($row['member_id'] ?? '', $row['expiration_date'] ?? '', $today) === '') ? 1 : 0;
        $codes[] = trim((string) ($row['affiliate_code'] ?? ''));
    }

    $users = array_filter(array_map('intval', (array) $scope['user_ids']));

    if ($users) {
        $in = implode(', ', $users);
        $enabled = pg_schema_has('user', 'user_disabled_at') ? " AND (user.user_disabled_at = 0)" : '';
        $running['access'] += (int) db_value("SELECT COUNT(*) FROM aclfolder INNER JOIN user ON user.user_id = aclfolder.aclfolder_user
            WHERE (aclfolder.aclfolder_user IN (" . $in . ")) AND (aclfolder.aclfolder_rights > 0)
                AND ((aclfolder.expiration_date = '0000-00-00') OR (aclfolder.expiration_date >= '" . e($today) . "'))" . $enabled);

        if (ECOMMERCE_REWARD_PROGRAM == true) {
            $running['points'] = (int) db_value("SELECT COUNT(*) FROM user WHERE (user.user_id IN (" . $in . ")) AND (user.user_reward_points > 0)" . $enabled);
        }
    }

    $running['commission'] = pg_privacy_running_commissions(array_unique(array_filter($codes, 'strlen')));

    return $running;
}

/**
 * The people a marketing consent in force keeps: the site still writes to
 * them. Asked as the mailing asks (pg_email_campaign_opt_in_condition(),
 * İYS, an address mail is stopped for; pg_sms_marketing_refusal()), of a
 * contact on a mailing list, or of one whose own recorded answer is a yes.
 * contacts.opt_in alone is no consent: it is 1 on many contacts nobody
 * asked. Nor is a name in a contact group.
 *
 * @param array $scope  contact_ids
 * @return array  consent (count)
 */
function pg_privacy_running_consent(array $scope)
{
    $ids = array_filter(array_map('intval', $scope['contact_ids']));

    if (!$ids) {
        return array('consent' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_recipients.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');

    $count = 0;
    $lists = array_map('intval', (array) db_values("SELECT DISTINCT contacts.id " . pg_email_campaign_recipient_from(true) . "
        INNER JOIN contact_groups ON contact_groups.id = contacts_contact_groups_xref.contact_group_id
        WHERE (contacts.id IN (" . implode(', ', $ids) . ")) AND (contact_groups.email_subscription = 1) AND " . pg_email_campaign_opt_in_condition(true)));

    foreach ((array) db_items("SELECT id, email_address, mobile_phone, home_country, business_country, " . (pg_schema_has('contacts', 'iys_sms_status') ? "iys_sms_status" : "''") . " AS iys_sms,
            (CASE WHEN " . pg_email_campaign_opt_in_condition(false) . " THEN 1 ELSE 0 END) AS opted_in
        FROM contacts WHERE id IN (" . implode(', ', $ids) . ")") as $row) {
        $email = trim((string) $row['email_address']);
        // A confirmation nobody gave yet neither gives nor ends a consent.
        $answers = pg_consent_log_current(array_filter(pg_consent_log_rows(array('contact_id' => $row['id'], 'email' => $email)), function ($line) {
            return $line['status'] !== 'pending';
        }));
        $own = (($answers['email:marketing']['status'] ?? '') === 'granted');

        // The own yes keeps the person in a contact group or in none.
        $mailed = !empty($row['opted_in']) && ($email !== '') && ($own || in_array((int) $row['id'], $lists, true))
            && !pg_iys_email_refused($email) && !pg_mail_address_blocked($email);
        $country = pg_sms_contact_countries($row);
        $number = (($answers['sms:marketing']['status'] ?? '') === 'granted') ? pg_sms_number((string) $row['mobile_phone'], $country) : '';
        $texted = ((string) $number !== '') && (pg_sms_marketing_refusal(array('granted'),
            pg_sms_marketing_contacts_pick(array(array('id' => $row['id'], 'phone' => $row['mobile_phone'], 'iys' => $row['iys_sms'], 'country' => $country)), $number)) === '');
        $count += ($mailed || $texted) ? 1 : 0;
    }

    return array('consent' => $count);
}

/**
 * How many contacts of the passive contacts rule a consent keeps, asked of
 * all it looks at (pg_privacy_running_consent()) and not of the first few,
 * for as long as a screen may wait.
 *
 * @param string $where    the rule's candidates
 * @param int    $seconds
 * @return array  consent, or consent_least when the time was over first
 */
function pg_privacy_consent_kept($where, $seconds)
{
    $deadline = microtime(true) + $seconds;
    // Only who is on a list or answered yes once can have a consent.
    $may = "(EXISTS (SELECT 1 FROM contacts_contact_groups_xref AS x WHERE x.contact_id = contacts.id)"
        . (pg_consent_log_ready() ? " OR EXISTS (SELECT 1 FROM consent_log AS y WHERE (y.contact_id = contacts.id) AND (y.status = 'granted'))" : '') . ")";
    $count = 0;
    $after = 0;

    do {
        $ids = (array) db_values("SELECT contacts.id FROM contacts WHERE " . $where . " AND " . $may . " AND (contacts.id > " . $after . ") ORDER BY contacts.id LIMIT 200");
        $count += pg_privacy_running_consent(array('contact_ids' => $ids))['consent'];
        $after = $ids ? (int) end($ids) : $after;
        $more = (count($ids) === 200);
    } while ($more && (microtime(true) < $deadline));

    return array($more ? 'consent_least' : 'consent' => $count);
}

/**
 * The lines of the consent log that only end a consent: the link in an
 * e-mail, İYS, a spam complaint, a stop word by SMS. Somebody who leaves the
 * newsletter did nothing the site would keep them for. A no given while
 * they signed up, ordered or were signed in stands beside what they did.
 * Pure.
 *
 * @param string $prefix  the table's alias and a dot, '' for none
 * @return string
 */
function pg_privacy_consent_end_sql($prefix = '')
{
    return "((" . $prefix . "status = 'refused') AND (" . $prefix . "source IN ('unsubscribe', 'iys', 'complaint', 'message')))";
}

/**
 * Whether a contact's last change is the save of the e-mail preferences page
 * that ended their consent: it stamps the contact and writes its line in one
 * request. Pure.
 *
 * @return string  a condition on contacts
 */
function pg_privacy_consent_left_sql()
{
    return "EXISTS (SELECT 1 FROM consent_log l WHERE (l.contact_id = contacts.id) AND (l.created_at >= contacts.timestamp) AND (l.created_at <= contacts.timestamp + 60) AND " . pg_privacy_consent_end_sql('l.') . ")";
}

/**
 * The commissions of affiliate codes that are not paid yet, and the
 * recurring profiles that go on making them: one of a fixed number until it
 * has made them all.
 *
 * @param string[] $codes
 * @return int
 */
function pg_privacy_running_commissions(array $codes)
{
    if (!$codes || !pg_schema_has('commissions', 'affiliate_code')) {
        return 0;
    }

    $in = "('" . implode("', '", array_map(function ($code) {
        return e($code);
    }, $codes)) . "')";
    $count = (int) db_value("SELECT COUNT(*) FROM commissions WHERE (affiliate_code IN " . $in . ") AND (status IN ('pending', 'payable')) AND (amount > 0)");

    if (pg_schema_has('recurring_commission_profiles', 'affiliate_code')) {
        $count += (int) db_value("SELECT COUNT(*) FROM recurring_commission_profiles AS p
            WHERE (p.affiliate_code IN " . $in . ") AND (p.enabled = '1')
                AND ((p.number_of_commissions = 0) OR (p.number_of_commissions > (SELECT COUNT(*) FROM commissions AS c WHERE c.recurring_commission_profile_id = p.id)))");
    }

    return $count;
}

/**
 * What waits for the person's own step: a cart quote whose last day is still
 * to come, an approval they were asked for, a place on the waiting list of an
 * event still to come, an application they are to judge, for a year where the
 * programme takes no applications any more. Each has an end; a
 * cart quote without one and a wait for a product count as what was done on
 * the day they were made (pg_privacy_rule_activity_checks()).
 *
 * @param array $scope  contact_ids, user_ids, emails
 * @param int   $now
 * @return array  waiting (count)
 */
function pg_privacy_running_waits(array $scope, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $count = 0;
    $now = (int) $now;
    $quotes = pg_privacy_scope_contact_rows('cart_quotes', $scope);

    if (($quotes !== '') && pg_schema_has('cart_quotes', 'valid_until')) {
        $count += (int) db_value("SELECT COUNT(*) FROM cart_quotes WHERE (status = 'open') AND (valid_until >= " . $now . ") AND (" . $quotes . ")");
    }

    $email = _pg_privacy_export_in('g.email', $scope['emails']);

    if (($email !== '') && pg_schema_has('ws_approval_guests', 'expires_at')) {
        $count += (int) db_value("SELECT COUNT(*) FROM ws_approval_guests AS g INNER JOIN ws_approvals AS a ON a.id = g.approval_id
            WHERE (g.decision = 'pending') AND (g.expires_at > " . $now . ") AND (a.outcome = 'open') AND " . $email);
    }

    $waits = _pg_privacy_export_any(array(_pg_privacy_export_in('email_address', $scope['emails']), _pg_privacy_export_in('user_id', $scope['user_ids'])));

    if (($waits !== '') && pg_schema_has('stock_notify', 'calendar_event_id')) {
        foreach ((array) db_items("SELECT DISTINCT calendar_event_id, recurrence_number FROM stock_notify WHERE (calendar_event_id > 0) AND (sent_at = 0) AND (" . $waits . ")") as $row) {
            $count += pg_privacy_event_ahead($row, $now) ? 1 : 0;
        }
    }

    $judges = _pg_privacy_export_any(array(_pg_privacy_export_in('r.email', $scope['emails']), _pg_privacy_export_in('r.user_id', $scope['user_ids'])));

    if (($judges !== '') && pg_schema_has('application_reviewers', 'revoked_at')) {
        $count += (int) db_value("SELECT COUNT(*) FROM application_reviewers AS r
            INNER JOIN application_programs AS p ON p.id = r.program_id
            INNER JOIN application_reviews AS v ON v.reviewer_id = r.id
            WHERE (r.revoked_at = 0) AND ((p.status = 1) OR ((p.status = 2) AND (v.assigned_at >= " . ($now - 365 * 86400) . "))) AND (v.status IN (0, 1)) AND (" . $judges . ")");
    }

    return array('waiting' => $count);
}

/**
 * What holds a submitted form: an application nobody has decided on, a
 * record the site lists, whoever wrote it, and an answer or a change since
 * the period began. A submission that stays on a
 * public page with other people's answers loses its sender in time whatever
 * is still said under it, so its answers hold nothing once it is off the
 * list.
 *
 * @param int  $form_id
 * @param int  $cutoff  the start of the form's period
 * @param int  $now
 * @param bool $stays   pg_privacy_kept_threads() keeps its thread
 * @return array  judged, shown, active (counts)
 */
function pg_privacy_running_form($form_id, $cutoff, $now, $stays)
{
    $form_id = (int) $form_id;
    $cutoff = (int) $cutoff;
    $row = db_item("SELECT page_id, last_modified_timestamp FROM forms WHERE id = '" . $form_id . "'");

    if (!is_array($row) || !$row) {
        return array('judged' => 0, 'shown' => 0, 'active' => 0);
    }

    $answered = $stays ? 0 : (int) db_value("SELECT COUNT(*) FROM comments WHERE (item_id = '" . $form_id . "') AND (item_type = 'submitted_form') AND (created_timestamp >= " . $cutoff . ")");

    return array(
        'judged' => pg_privacy_running_application($form_id, $cutoff, $now),
        'shown'  => pg_privacy_record_shown($form_id, $row['page_id']) ? 1 : 0,
        'active' => $answered + ((!$stays && ((int) $row['last_modified_timestamp'] >= $cutoff)) ? 1 : 0),
    );
}

/**
 * Whether a submission is an application without a decision that is still
 * worked on: its programme takes applications, or it was scored, given to
 * somebody or moved on since the period began. One nobody ever decided on
 * and nobody looks at any more holds nothing.
 *
 * @param int $form_id
 * @param int $cutoff
 * @param int $now
 * @return int
 */
function pg_privacy_running_application($form_id, $cutoff, $now)
{
    if (!pg_schema_has('application_entries', 'decision')) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM application_entries AS a
        INNER JOIN application_programs AS p ON p.id = a.program_id
        WHERE (a.form_id = '" . (int) $form_id . "') AND (a.decision = 0)
            AND (((p.status = 1) AND ((p.closes_at = 0) OR (p.closes_at >= " . (int) $now . ")))
                OR (p.closes_at >= " . (int) $cutoff . ") OR (a.updated_at >= " . (int) $cutoff . ")
                OR EXISTS (SELECT 1 FROM application_reviews AS v WHERE (v.entry_id = a.id) AND ((v.assigned_at >= " . (int) $cutoff . ") OR (v.submitted_at >= " . (int) $cutoff . "))))");
}

/**
 * Whether the team wrote a record: who sent it and who last changed it are
 * both of the team (pg_record_rich_text_profile()).
 *
 * @param int $form_id
 * @return bool
 */
function pg_privacy_record_of_team($form_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');

    return pg_record_rich_text_profile($form_id) === 'staff';
}

/**
 * Whether the site uses a record: it lists the record now, or the team wrote
 * it for a page that shows the form's records. What the team takes off the
 * list for a while is a draft of theirs, not an old submission.
 *
 * @param int $form_id
 * @param int $form_page_id
 * @return bool
 */
function pg_privacy_record_shown($form_id, $form_page_id)
{
    return pg_privacy_form_on_site($form_page_id)
        && (pg_privacy_form_on_site($form_page_id, $form_id) || pg_privacy_record_of_team($form_id));
}

/**
 * How many of a person's submissions the site uses (pg_privacy_record_shown()).
 *
 * @param int[] $form_ids
 * @return array  shown (count)
 */
function pg_privacy_running_records(array $form_ids)
{
    $count = 0;

    foreach (array_chunk(array_filter(array_map('intval', $form_ids)), 500) as $ids) {
        foreach ((array) db_items("SELECT id, page_id FROM forms WHERE id IN (" . implode(', ', $ids) . ")") as $row) {
            $count += pg_privacy_record_shown($row['id'], $row['page_id']) ? 1 : 0;
        }
    }

    return array('shown' => $count);
}

/**
 * Whether a page of the site shows a form's records to its visitors, in a
 * list or one by one: a page that is not private, a draft or in the recycle
 * bin, and that does not show each visitor only their own. With a record,
 * whether such a page shows that one now, by the page's own filters: an
 * advert past its last day is off the list. A filter that cannot be read
 * takes nothing off it.
 *
 * @param int $form_page_id
 * @param int $form_id  the record, 0 for any of the form
 * @return bool
 */
function pg_privacy_form_on_site($form_page_id, $form_id = 0)
{
    $pages = pg_privacy_form_pages((int) $form_page_id);

    if ((int) $form_id <= 0) {
        return $pages['lists'] || $pages['views'];
    }

    foreach ($pages['lists'] as $filters) {
        if (pg_sw_record_filter_state((int) $form_page_id, $filters, (int) $form_id, 0, true) !== 'rows') {
            return true;
        }
    }

    foreach ($pages['views'] as $page_id) {
        $state = pg_comment_record_view_state($page_id, (int) $form_id);

        if (($state !== 'rows') && ($state !== 'none')) {
            return true;
        }
    }

    return false;
}

/**
 * The pages pg_privacy_form_on_site() asks, read once a request for each form.
 *
 * @param int $form_page_id
 * @return array  lists (the filters of each list), views (page ids)
 */
function pg_privacy_form_pages($form_page_id)
{
    static $known = array();

    if (isset($known[$form_page_id])) {
        return $known[$form_page_id];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');

    $pages = array('lists' => array(), 'views' => array());
    $public = function ($page_id) {
        $folder = (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'");

        return pg_comment_thread_public_decision(pg_page_is_draft($folder) ? 'private' : get_access_control_type($folder), pg_folder_binned($folder), 'public', null);
    };

    // The pages of each set of settings: two lists of one form have their own.
    foreach (pg_sw_form_list_types() as $type) {
        $found = array();

        pg_sw_widget_pages($type, function ($cfg) use ($form_page_id, &$found) {
            if ((pg_sw_form_widget_form_page_id($cfg) === $form_page_id) && empty($cfg['viewer_filter'])) {
                $found[] = $cfg;
            }

            return false;
        });

        foreach ($found as $one) {
            $of_one = pg_sw_widget_pages($type, function ($cfg) use ($one) {
                return $cfg === $one;
            });

            if (array_filter(array_column((array) $of_one, 'page_id'), $public)) {
                $pages['lists'][] = pg_sw_record_view_filters($one);
            }
        }
    }

    foreach ((array) db_items("SELECT page_id FROM form_list_view_pages WHERE (custom_form_page_id = '" . $form_page_id . "') AND (collection = 'a') AND (viewer_filter = 0)") as $page) {
        if ($public($page['page_id'])) {
            $pages['lists'][] = (array) db_items("SELECT (CASE WHEN f.standard_field <> '' THEN f.standard_field ELSE form_fields.name END) AS field, f.operator, f.value, f.dynamic_value, f.dynamic_value_attribute
                FROM form_list_view_filters AS f
                LEFT JOIN form_fields ON form_fields.id = f.form_field_id
                WHERE f.page_id = '" . (int) $page['page_id'] . "'");
        }
    }

    // A list whose filter compares with the viewer shows each their own. What
    // a filter takes from the address narrows the list for that address only.
    $pages['lists'] = array_map(function ($filters) {
        return array_values(array_filter($filters, function ($filter) {
            return ((string) ($filter['value'] ?? '') !== '') || !in_array((string) ($filter['dynamic_value'] ?? ''), array('url parameter', 'shown record', 'shown record rows'), true);
        }));
    }, array_filter($pages['lists'], function ($filters) {
        return !pg_sw_filters_compare_viewer($filters);
    }));

    foreach (pg_privacy_record_pages($form_page_id) as $page) {
        $thread = pg_comment_thread_page($page['page_id']);

        if (($thread !== null) && $thread['public'] && ($thread['form_page_id'] === $form_page_id)) {
            $pages['views'][] = (int) $page['page_id'];
        }
    }

    return $known[$form_page_id] = $pages;
}
