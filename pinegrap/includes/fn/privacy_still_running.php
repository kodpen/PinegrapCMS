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

    $open = count(pg_privacy_coming_orders(array('order_ids' => $order_ids), $now));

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
 * What holds a submitted form: an application nobody has decided on, an
 * article or another record the team wrote that the site shows, and an
 * answer or a change since the period began. A submission that stays on a
 * public page with other people's answers loses its sender in time whatever
 * is still said under it, so its answers hold nothing.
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
        'shown'  => (pg_privacy_form_on_site($row['page_id']) && pg_privacy_record_of_team($form_id)) ? 1 : 0,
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
 * Whether a page of the site shows a form's records to its visitors, in a
 * list or one by one: a page that is not private, a draft or in the recycle
 * bin, and that does not show each visitor only their own. Read once a
 * request for each form.
 *
 * @param int $form_page_id
 * @return bool
 */
function pg_privacy_form_on_site($form_page_id)
{
    static $on = array();

    $form_page_id = (int) $form_page_id;

    if (isset($on[$form_page_id])) {
        return $on[$form_page_id];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');

    $lists = array_merge(
        (array) pg_sw_widget_pages('form_list_view', function ($cfg) use ($form_page_id) {
            return (pg_sw_form_widget_form_page_id($cfg) === $form_page_id) && empty($cfg['viewer_filter']);
        }),
        (array) db_items("SELECT page_id FROM form_list_view_pages WHERE (custom_form_page_id = '" . $form_page_id . "') AND (collection = 'a') AND (viewer_filter = 0)"));

    foreach ($lists as $page) {
        $folder = (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page['page_id'] . "'");

        if (pg_comment_thread_public_decision(pg_page_is_draft($folder) ? 'private' : get_access_control_type($folder), pg_folder_binned($folder), 'public', null)) {
            return $on[$form_page_id] = true;
        }
    }

    foreach (pg_privacy_record_pages($form_page_id) as $page) {
        $thread = pg_comment_thread_page($page['page_id']);

        if (($thread !== null) && $thread['public'] && ($thread['form_page_id'] === $form_page_id)) {
            return $on[$form_page_id] = true;
        }
    }

    return $on[$form_page_id] = false;
}
