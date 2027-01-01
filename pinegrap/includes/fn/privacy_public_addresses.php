<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The addresses that open a paper of an erased person without a sign-in:
 * the public address of an invoice, the guest links of a quote, the link of
 * a cart quote, the link of an approval they were asked for, and the signed
 * links to an order's tickets and to the proofs of its lines. An erasure
 * takes all of them out of use; the papers stay for the staff, who may make
 * a new address later.
 *
 * The first four keep a hash of their token, which is cleared or replaced.
 * The last two are worked out from the order each time: the order of an
 * erased person (pg_privacy_order_erased()) signs differently, so nothing
 * is written for them.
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
 * The addresses in use, by what they open. Read before the erasure writes.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @return array  invoices (invoice ids), quotes (erp_quote_links id =>
 *                quote id), cart_quotes, approvals (ids), tickets (order
 *                ids), proofs (order line ids)
 */
function pg_privacy_public_addresses(array $scope)
{
    $open = array('invoices' => array(), 'quotes' => array(), 'cart_quotes' => array(), 'approvals' => array(), 'tickets' => array(), 'proofs' => array());
    $account = _pg_privacy_export_in('account_id', $scope['account_ids']);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $contact = pg_privacy_scope_contact_rows('cart_quotes', $scope);
    $order = _pg_privacy_export_in('order_id', $scope['order_ids']);

    if (($account !== '') && pg_schema_has('erp_invoices', 'public_token_hash')) {
        $open['invoices'] = _pg_privacy_export_ids(db_values("SELECT id FROM erp_invoices WHERE public_token_hash <> '' AND " . $account));
    }

    if (($account !== '') && pg_schema_has('erp_quote_links', 'revoked_at')) {
        foreach (db_items("SELECT id, quote_id FROM erp_quote_links WHERE revoked_at = 0 AND quote_id IN (SELECT id FROM erp_quotes WHERE " . $account . ")") as $row) {
            $open['quotes'][(int) $row['id']] = (int) $row['quote_id'];
        }
    }

    if (($contact !== '') && pg_schema_has('cart_quotes', 'token_hash')) {
        $open['cart_quotes'] = _pg_privacy_export_ids(db_values("SELECT id FROM cart_quotes WHERE " . $contact));
    }

    if (pg_schema_has('ws_approval_guests', 'token_hash')) {
        $where = pg_privacy_erase_where(array('email' => 'emails'), $scope, 'ws_approval_guests');
        $open['approvals'] = ($where !== '') ? _pg_privacy_export_ids(db_values("SELECT id FROM ws_approval_guests WHERE expires_at > '" . time() . "' AND (" . $where . ")")) : array();
    }

    if (($order !== '') && pg_schema_has('event_tickets', 'order_id')) {
        $open['tickets'] = _pg_privacy_export_ids(db_values("SELECT DISTINCT order_id FROM event_tickets WHERE " . $order));
    }

    if (($order !== '') && pg_schema_has('order_item_proofs', 'order_id')) {
        $open['proofs'] = _pg_privacy_export_ids(db_values("SELECT DISTINCT order_item_id FROM order_item_proofs WHERE " . $order));
    }

    return $open;
}

/**
 * Takes the addresses out of use, for the entry public_addresses of
 * pg_privacy_erase_tables(). An invoice's goes as the button "Take the
 * address back" takes it.
 *
 * @param array $open   pg_privacy_public_addresses()
 * @param bool  $apply  false counts them
 * @return int how many
 */
function pg_privacy_public_addresses_close(array $open, $apply)
{
    if ($apply && (!empty($open['invoices']) || !empty($open['quotes']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        foreach ($open['invoices'] as $id) {
            erp_invoice_public_link_revoke($id);
        }

        foreach ($open['quotes'] as $id => $quote_id) {
            erp_quote_link_drop($quote_id, $id);
        }
    }

    // These two always hold a hash, each its own: one that no address opens.
    foreach ($apply ? array('cart_quotes' => 'cart_quotes', 'approvals' => 'ws_approval_guests') : array() as $kind => $table) {
        foreach ($open[$kind] ?? array() as $id) {
            db("UPDATE " . $table . " SET token_hash = '" . hash('sha256', random_bytes(32)) . "', token_hint = '' WHERE id = '" . (int) $id . "'");
        }
    }

    return array_sum(array_map('count', $open));
}

/**
 * What the person still has before them, for whoever runs the erasure to
 * read before it: the tickets of events not over yet, a cart quote still
 * open, an approval still waiting for them, a proof not yet answered, a
 * subscription still running, the visits the team still pays them and an
 * invoice that repeats for them. Coming bookings have a card of their own
 * (pg_privacy_erase_bookings_card()). Read before the erasure writes.
 *
 * @param array $open   pg_privacy_public_addresses()
 * @param array $scope  see pg_privacy_erase_scope()
 * @param int   $now
 * @return array[]  kind, text, count, url ('' for no screen)
 */
function pg_privacy_coming(array $open, array $scope, $now)
{
    $coming = pg_privacy_coming_orders($scope, $now);

    if ($open['tickets']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');

        foreach (db_items("SELECT calendar_event_id, recurrence_number, product_id, MIN(order_item_id) AS order_item_id, COUNT(*) AS tickets FROM event_tickets
            WHERE state = 'valid' AND " . _pg_privacy_export_in('order_id', $open['tickets']) . "
            GROUP BY calendar_event_id, recurrence_number, product_id ORDER BY calendar_event_id, recurrence_number, product_id") as $row) {
            $event_id = (int) $row['calendar_event_id'];

            // A series ticket is over with its last date.
            if ($event_id > 0) {
                $dates = pg_check_in_ticket_for_dates($row, pg_event_ticket_row_is_series($row) ? pg_event_ticket_series($event_id) : null);
                $last = get_calendar_event($event_id, end($dates));

                if (!is_array($last) || pg_event_ticket_event_over($last, $now)) {
                    continue;
                }
            }

            $coming[] = array('kind' => 'tickets', 'text' => pg_check_in_ticket_for($row), 'count' => (int) $row['tickets'],
                'url' => ($event_id > 0) ? 'edit_calendar_event.php?id=' . $event_id : 'edit_product.php?id=' . (int) $row['product_id']);
        }
    }

    foreach ($open['cart_quotes'] ? db_items("SELECT id, valid_until FROM cart_quotes WHERE status = 'open' AND (valid_until = 0 OR valid_until >= '" . (int) $now . "') AND " . _pg_privacy_export_in('id', $open['cart_quotes']) . " ORDER BY id") : array() as $row) {
        $coming[] = array('kind' => 'cart_quotes', 'text' => '#' . (int) $row['id'], 'count' => 1, 'url' => 'view_cart_quotes.php?id=' . (int) $row['id']);
    }

    foreach ($open['approvals'] ? db_items("SELECT a.title FROM ws_approval_guests g INNER JOIN ws_approvals a ON a.id = g.approval_id
        WHERE g.decision = 'pending' AND a.outcome = 'open' AND " . _pg_privacy_export_in('g.id', $open['approvals']) . " ORDER BY g.id") : array() as $row) {
        $coming[] = array('kind' => 'approvals', 'text' => (string) $row['title'], 'count' => 1, 'url' => '');
    }

    $coming = array_merge($coming, pg_privacy_coming_proofs($open['proofs']));

    $where = pg_schema_has('subscriptions', 'user_id') ? pg_privacy_erase_where(pg_privacy_erase_tables()['subscriptions']['find'], $scope, 'subscriptions') : '';

    foreach (($where !== '') ? db_items("SELECT id, product_id FROM subscriptions WHERE status <> 'ended' AND (" . $where . ") ORDER BY id") : array() as $row) {
        $product = db_item("SELECT name, short_description FROM products WHERE id = '" . (int) $row['product_id'] . "'");
        $name = is_array($product) ? trim((string) (((string) $product['short_description'] !== '') ? $product['short_description'] : $product['name'])) : '';
        $coming[] = array('kind' => 'subscriptions', 'text' => ($name !== '') ? $name : '#' . (int) $row['id'], 'count' => 1, 'url' => 'view_subscriptions.php?id=' . (int) $row['id']);
    }

    $where = pg_schema_has('ws_events', 'contact_id') ? pg_privacy_erase_where(pg_privacy_erase_tables()['ws_events']['find'], $scope, 'ws_events') : '';

    if ($where !== '') {
        $coming = array_merge($coming, pg_privacy_coming_visits((array) db_items("SELECT COUNT(*) AS count, MIN(starts_at) AS first_at, MAX(starts_at) AS last_at,
            SUBSTRING_INDEX(GROUP_CONCAT(id ORDER BY starts_at, id), ',', 1) AS first_id
            FROM ws_events WHERE kind = 'visit' AND ends_at > '" . (int) $now . "' AND (" . $where . ")")));
    }

    $where = pg_schema_has('erp_invoice_recurrences') ? pg_privacy_erase_where(pg_privacy_erase_tables()['erp_invoice_recurrences']['find'], $scope, 'erp_invoice_recurrences') : '';

    foreach (($where !== '') ? db_items("SELECT r.source_invoice_id, i.full_number FROM (SELECT id, source_invoice_id FROM erp_invoice_recurrences WHERE status = 'active' AND (" . $where . ")) r
        LEFT JOIN erp_invoices i ON i.id = r.source_invoice_id ORDER BY r.id") : array() as $row) {
        $coming[] = array('kind' => 'invoice_repeats', 'text' => ((string) $row['full_number'] !== '') ? (string) $row['full_number'] : '#' . (int) $row['source_invoice_id'],
            'count' => 1, 'url' => 'edit_erp_invoice.php?id=' . (int) $row['source_invoice_id']);
    }

    return $coming;
}

/**
 * The proofs that still wait for the person's answer, a row an order: sent,
 * and their page still takes an answer. The rules are those of the page
 * (pg_order_proof_order_open(), pg_order_proof_line_closed()).
 *
 * @param int[] $line_ids  order lines with a proof
 * @return array[]  as pg_privacy_coming()
 */
function pg_privacy_coming_proofs(array $line_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    if (!$line_ids || !pg_order_proofs_ready()) {
        return array();
    }

    $coming = array();

    foreach (db_items("SELECT p.order_id, o.order_number, COUNT(*) AS proofs FROM order_item_proofs p
        INNER JOIN orders o ON o.id = p.order_id
        INNER JOIN order_items i ON i.id = p.order_item_id
        WHERE p.status = 'sent' AND o.status NOT IN ('incomplete', 'cancelled', 'canceled')" . pg_order_item_active_sql('i') . "
            AND " . _pg_privacy_export_in('p.order_item_id', $line_ids) . "
            AND NOT " . pg_order_proof_line_given_back_sql('i') . "
            AND NOT " . pg_order_proof_booking_over_sql('i') . "
        GROUP BY p.order_id, o.order_number ORDER BY p.order_id") as $row) {
        $coming[] = array('kind' => 'proofs', 'text' => '#' . (int) $row['order_number'], 'count' => (int) $row['proofs'], 'url' => 'view_order.php?id=' . (int) $row['order_id']);
    }

    return $coming;
}

/**
 * The visits still ahead as one row, for a customer visited twice a day: from
 * the first day to the last, opening on the first. Pure.
 *
 * @param array $rows  one row: count, first_at, last_at, first_id
 * @return array[]  as pg_privacy_coming(); none for no visit
 */
function pg_privacy_coming_visits(array $rows)
{
    $row = $rows ? reset($rows) : array();

    if ((int) ($row['count'] ?? 0) === 0) {
        return array();
    }

    $first = pg_short_time_text((int) $row['first_at'], 'date');
    $last = pg_short_time_text((int) $row['last_at'], 'date');

    return array(array('kind' => 'visits', 'text' => ($first === $last) ? $first : $first . ' – ' . $last, 'count' => (int) $row['count'],
        'url' => 'workspace_calendar.php?month=' . date('Y-m', (int) $row['first_at']) . '&event=' . (int) ($row['first_id'] ?? 0)));
}

/**
 * The names of the kinds, each with what the erasure does to it.
 *
 * @return array
 */
function pg_privacy_coming_labels()
{
    return array(
        'tickets'       => lang('Tickets: they still admit, their link closes'),
        'cart_quotes'   => lang('Cart quote: its link closes'),
        'approvals'     => lang('Approval waiting for them: its link closes'),
        'proofs'        => lang('Proof waiting for their answer: its link closes'),
        'subscriptions' => lang('Subscription: it ends'),
        'bookings_now'  => lang('Booking under way: it stays without the name and the phone number, so settle first what the person still has to bring back'),
        'bookings_refund' => lang('Booking whose deposit waits for a refund: refund it first, afterwards nobody can tell whose money it is'),
        'counter_goods' => lang('Goods sold at the counter and not handed over yet: afterwards nobody can tell whose they are, so hand them over or refund them first'),
        'visits'        => lang('Customer visits: they stay on the calendar, without the customer'),
        'invoice_repeats' => lang('Repeating invoice: it stops'),
    );
}

/**
 * What stays the person's, and what the staff may do.
 *
 * @return string
 */
function pg_privacy_coming_words()
{
    return lang('The person keeps the right to enter with the ticket code they already hold. The erasure sends them nothing: decide yourself whether to write to them. The staff can make a new link on the order or the cart quote; the old ones stay closed.');
}

/**
 * The card of the erasure screen.
 *
 * @param array[] $coming  pg_privacy_coming()
 * @param bool    $done
 * @return string '' for none
 */
function pg_privacy_coming_card(array $coming, $done)
{
    $rows = '';

    foreach ($coming as $row) {
        $text = h($row['text']);
        $rows .= '
                            <tr>
                                <td class="text-break">' . (($row['url'] !== '') ? '<a href="' . h($row['url']) . '" class="pg-link-body-emphasis">' . $text . '</a>' : $text) . '<div class="pg-text-meta">' . h(pg_privacy_coming_label($row['kind'])) . '</div></td>
                                <td class="text-end">' . pg_format_number((int) $row['count'], 0) . '</td>
                            </tr>';
    }

    return ($rows === '') ? '' : '
            <div class="card overflow-hidden mb-12">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h($done ? lang('Was still to come for the person') : lang('Still to come for the person')) . '</span>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover mb-0 pg-card-table pg-card-table-fit">
                        <thead>
                            <tr>
                                <th>' . h(lang('Name')) . '</th>
                                <th class="text-end">' . h(lang('Quantity')) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $rows . '
                        </tbody>
                    </table>
                </div>
                <div class="card-body pg-text-meta">' . h(pg_privacy_coming_words()) . '</div>
            </div>';
}

/**
 * What a row of pg_privacy_coming() is, and what the erasure does to it. An
 * order that waits keeps neither a name nor an address to be sent to.
 *
 * @param string $kind
 * @return string
 */
function pg_privacy_coming_label($kind)
{
    return ($kind === 'orders') ? lang('Order not sent yet: its name and delivery address go, so send it or refund it first')
        : (string) (pg_privacy_coming_labels()[$kind] ?? '');
}

/**
 * The person's own orders with goods that still have to be sent, a product
 * sold on pre-order among them, and their counter sales with goods that wait
 * to be handed over.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @param int   $now
 * @return array[]  as pg_privacy_coming(): the order and its units
 */
function pg_privacy_coming_orders(array $scope, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');

    $coming = array();

    foreach (array_chunk($scope['order_ids'], 500) as $ids) {
        $orders = array();
        $lines = array();
        $counter = array();

        foreach ((array) db_items("SELECT id, order_number FROM orders WHERE status NOT IN ('incomplete', 'cancelled', 'canceled') AND " . _pg_privacy_export_in('id', $ids) . " ORDER BY id") as $row) {
            $orders[(int) $row['id']] = (int) $row['order_number'];
        }

        foreach ($orders ? (array) db_items("SELECT id, order_id FROM order_items WHERE ship_to_id > 0 AND " . _pg_privacy_export_in('order_id', array_keys($orders))) : array() as $row) {
            $lines[(int) $row['order_id']][] = (int) $row['id'];
        }

        foreach ($orders ? (array) db_items("SELECT order_items.id, order_items.order_id FROM order_items INNER JOIN orders ON orders.id = order_items.order_id
            WHERE " . pg_counter_line_waits_sql() . " AND " . _pg_privacy_export_in('order_items.order_id', array_keys($orders))) : array() as $row) {
            $counter[(int) $row['order_id']][] = (int) $row['id'];
        }

        $orders = array_intersect_key($orders, $lines + $counter);
        $units = $orders ? pg_orders_units_to_send(array_keys($orders), $now) : array();
        $coming = array_merge($coming, pg_privacy_coming_orders_of(array_intersect_key($orders, $lines), $lines, $units),
            pg_privacy_coming_orders_of(array_intersect_key($orders, $counter), $counter, $units, 'counter_goods'));
    }

    return $coming;
}

/**
 * The rows of pg_privacy_coming_orders(). Pure.
 *
 * @param array $orders  order id => order number
 * @param array $lines   order id => ids of its lines that are counted
 * @param array $units   pg_orders_units_to_send() of these orders
 * @param string $kind   orders | counter_goods
 * @return array[]
 */
function pg_privacy_coming_orders_of(array $orders, array $lines, array $units, $kind = 'orders')
{
    $coming = array();

    foreach ($orders as $order_id => $number) {
        $left = array_sum(array_column(array_intersect_key($units[$order_id] ?? array(), array_flip($lines[$order_id] ?? array())), 'to_send'));

        if ($left > 0) {
            $coming[] = array('kind' => $kind, 'text' => '#' . $number, 'count' => $left, 'url' => 'view_order.php?id=' . $order_id);
        }
    }

    return $coming;
}

/**
 * The new links of an erased person's order, for the staff to copy on View
 * Order: its tickets and the proofs of its lines. They carry none of the
 * erased values, and the links sent before stay closed.
 *
 * @param int   $order_id
 * @param array $order  billing_email_address, billing_first_name
 * @return array  label => address; none for an order nobody was erased from
 */
function pg_privacy_order_new_links($order_id, array $order)
{
    $links = array();

    if (!pg_privacy_order_erased($order)) {
        return $links;
    }

    if (pg_event_tickets_ready() && (int) db_value("SELECT COUNT(*) FROM event_tickets WHERE order_id = '" . (int) $order_id . "' AND state = 'valid'")) {
        $links[lang('New tickets link')] = pg_event_tickets_url($order_id);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_buyer.php');

    foreach (pg_order_proofs_ready() ? db_values("SELECT DISTINCT order_item_id FROM order_item_proofs WHERE order_id = '" . (int) $order_id . "'") : array() as $line_id) {
        $line = pg_order_proof_line($line_id);
        $url = ($line && pg_order_proof_order_open($line['order_status'])) ? pg_order_proof_page_url($line, true) : '';

        if ($url !== '') {
            $links[lang(array('string' => 'New proof link, line {var:1}', 'vars' => (int) $line_id))] = URL_SCHEME . HOSTNAME_SETTING . $url;
        }
    }

    return array_filter($links, 'strlen');
}
