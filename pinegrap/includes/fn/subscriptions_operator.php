<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The operator's Subscriptions screen (view_subscriptions.php): the list of
 * store-run subscriptions with its filters, one row's facts, history and
 * renewal orders, and what staff may do with a row:
 *
 *   pause    an active row
 *   resume   a paused row
 *   skip     the next delivery of an active row (subscription_skip.php)
 *   cancel   an active, past_due or paused row, at the end of the period
 *            already paid
 *
 * the same moves, from the same statuses, as the customer's own in My
 * Account (includes/fn/subscriptions_account.php): both go through
 * pg_subscription_store_move(), so the status rules, the event, the mail and
 * the stored card are handled once. The event's detail names the operator.
 * Nothing here cancels at once, ends a row, refunds or changes a price or a
 * period: refunds stay on the renewal order's own screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once __DIR__ . '/order_line_title.php';

// The most products the list's address names (renews=1,2,3).
define('PG_SUBSCRIPTION_RENEWS_MAX', 100);

/* ---------------------------------------------------------------------------
   Pure rules
   --------------------------------------------------------------------------- */

/**
 * The moves staff may make on a row, in the order they are shown: the
 * customer's moves without the card update, which only the customer can
 * make on the payment service's page.
 *
 * @param array $row the subscriptions row
 * @return string[]
 */
function pg_subscription_operator_actions($row)
{
    return array_values(array_diff(pg_subscription_customer_actions($row), array('update_card')));
}

/**
 * The history line that names the operator who made a move.
 *
 * @param array $user validate_user()'s answer
 * @return string at most 255 characters (subscription_events.detail)
 */
function pg_subscription_operator_detail($user)
{
    $name = trim((string) ($user['username'] ?? ''));

    if ($name === '') {
        $name = trim((string) ($user['email_address'] ?? ''));
    }

    $suffix = ' (#' . (int) ($user['id'] ?? 0) . ')';

    return 'operator: ' . mb_substr($name, 0, 255 - 10 - mb_strlen($suffix)) . $suffix;
}

/**
 * Why a move is refused on a row, for the screen's notice.
 *
 * @param array|null $row
 * @param string     $action
 * @return string '' when the move is allowed
 */
function pg_subscription_operator_refusal($row, $action)
{
    if (!is_array($row)) {
        return lang('The subscription was not found.');
    }

    $action = (string) $action;

    if (in_array($action, pg_subscription_operator_actions($row), true)) {
        return '';
    }

    $status = (string) ($row['status'] ?? '');

    if ($action === 'skip') {
        return pg_subscription_skip_refusal_text(pg_subscription_skip_refusal($row));
    }

    if ($action === 'unskip') {
        return lang('There is no skipped delivery whose day is still ahead, so nothing can be taken back.');
    }

    if (!in_array($action, array('pause', 'resume', 'cancel'), true)) {
        return lang('Only pause, resume and cancel at the end of the period are possible here.');
    }

    if (in_array($status, array('cancelled', 'ended'), true)) {
        return lang('A cancelled or ended subscription cannot be changed.');
    }

    if (($action === 'pause') && ($status === 'past_due')) {
        return lang('A subscription with a payment due cannot be paused: it would stop the payment retries.');
    }

    if (($action === 'pause') && ($status === 'active')) {
        return lang('A subscription whose renewal payment is still being settled cannot be paused.');
    }

    if ($action === 'pause') {
        return lang('The subscription is already paused.');
    }

    return lang('Only a paused subscription can be resumed.');
}

/**
 * The filtered Subscriptions list a row was opened from, for the addresses
 * its page posts and returns to: '&send_to=…', '' when it was not opened from
 * a list.
 */
function pg_subscription_send_to_query()
{
    $send_to = pg_send_to_url('');

    return ($send_to !== '') ? '&send_to=' . urlencode($send_to) : '';
}

/**
 * The list's filters from the request, every unknown value dropped.
 *
 * @param array $input $_GET
 * @return array status, next_from, next_to (Y-m-d or ''), q, renews (product
 *               ids: only the subscriptions that go on renewing one of them)
 */
function pg_subscription_operator_filter($input)
{
    $filter = array('status' => '', 'next_from' => '', 'next_to' => '', 'q' => '', 'renews' => array());
    $status = is_scalar($input['status'] ?? null) ? (string) $input['status'] : '';

    if (in_array($status, pg_subscription_statuses(), true)) {
        $filter['status'] = $status;
    }

    // The payment service, only when one is chosen.
    if (is_scalar($input['driver'] ?? null) && pg_payment_key_valid((string) $input['driver'])) {
        $filter['driver'] = (string) $input['driver'];
    }

    foreach (array('next_from', 'next_to') as $key) {
        $value = is_scalar($input[$key] ?? null) ? trim((string) $input[$key]) : '';

        if ((preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) === 1) && checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            $filter[$key] = $value;
        }
    }

    if (is_scalar($input['q'] ?? null)) {
        $filter['q'] = mb_substr(trim((string) $input['q']), 0, 100);
    }

    if (is_scalar($input['renews'] ?? null)) {
        $ids = array_filter(array_map('intval', explode(',', (string) $input['renews'])), function ($id) {
            return $id > 0;
        });
        $filter['renews'] = array_slice(array_values(array_unique($ids)), 0, PG_SUBSCRIPTION_RENEWS_MAX);
    }

    return $filter;
}

/**
 * The WHERE clause of the list for a filter (pg_subscription_operator_filter()).
 * The next-charge range is whole days in the site's time zone; the search
 * reads the customer's name and e-mail on the first order and their account.
 *
 * @param array $filter
 * @return string
 */
function pg_subscription_operator_where($filter)
{
    $where = array();

    if ((string) ($filter['status'] ?? '') !== '') {
        $where[] = "(s.status = '" . e((string) $filter['status']) . "')";
    }

    // The subscriptions the renewal charges on their own: a paused one waits
    // until it is resumed.
    if (!empty($filter['renews']) || !empty($filter['renewing'])) {
        $where[] = "(s.status IN ('active', 'past_due'))";
    }

    if (!empty($filter['renews'])) {
        $where[] = '(s.product_id IN (' . implode(',', array_map('intval', $filter['renews'])) . '))';
    }

    // Only a running row has a next charge: a cancelled or ended row keeps
    // its stored date, but nothing is charged on it. A running row held for
    // a renewal's outcome (next_charge_at 0) has none either: the list shows
    // a dash for it, so it is in no range.
    if (((string) ($filter['next_from'] ?? '') !== '') || ((string) ($filter['next_to'] ?? '') !== '')) {
        $where[] = "(s.status IN ('active', 'past_due', 'paused'))";
        $where[] = '(s.next_charge_at > 0)';
        // A paused row whose day has passed shows a dash as well.
        $where[] = "((s.status <> 'paused') OR (s.next_charge_at >= '" . mktime(0, 0, 0) . "'))";
    }

    if ((string) ($filter['next_from'] ?? '') !== '') {
        list($year, $month, $day) = array_map('intval', explode('-', (string) $filter['next_from']));
        $where[] = "(s.next_charge_at >= '" . mktime(0, 0, 0, $month, $day, $year) . "')";
    }

    if ((string) ($filter['next_to'] ?? '') !== '') {
        list($year, $month, $day) = array_map('intval', explode('-', (string) $filter['next_to']));
        $where[] = "(s.next_charge_at < '" . mktime(0, 0, 0, $month, $day + 1, $year) . "')";
    }

    if ((string) ($filter['q'] ?? '') !== '') {
        // pg_list_like_pattern(): the escaped term between two wildcards.
        $like = "'" . e(pg_list_like_pattern((string) $filter['q'])) . "'";
        $columns = array('o.billing_first_name', 'o.billing_last_name', "CONCAT(o.billing_first_name, ' ', o.billing_last_name)",
            'o.billing_email_address', 'u.user_username', 'u.user_email');
        $alternatives = array();

        foreach ($columns as $column) {
            $alternatives[] = $column . ' LIKE ' . $like;
        }

        $where[] = '(' . implode(' OR ', $alternatives) . ')';
    }

    if ((string) ($filter['driver'] ?? '') !== '') {
        $where[] = "(s.driver = '" . e((string) $filter['driver']) . "')";
    }

    return $where ? implode(' AND ', $where) : '1 = 1';
}

/**
 * The words staff read for a period name (pg_subscription_periods()).
 *
 * @param string $period
 * @return string
 */
function pg_subscription_operator_period_label($period)
{
    switch ((string) $period) {
        case 'weekly':
            return lang('Weekly');
        case 'every_two_weeks':
            return lang('Every Two Weeks');
        case 'twice_monthly':
            return lang('Twice every Month');
        case 'every_four_weeks':
            return lang('Every Four Weeks');
        case 'monthly':
            return lang('Monthly');
        case 'quarterly':
            return lang('Quarterly');
        case 'twice_yearly':
            return lang('Twice every Year');
        case 'yearly':
            return lang('Yearly');
    }

    return (string) $period;
}

/* ---------------------------------------------------------------------------
   Actions
   --------------------------------------------------------------------------- */

/**
 * Makes an operator's move on a subscription.
 *
 * @param array      $user   validate_user()'s answer: named in the event
 * @param int        $id     the subscription
 * @param string     $action pause, resume, skip or cancel
 * @param array|null $io     stand-ins for tests; null for the database
 * @return array result: done, not_found or refused; reason: the words for a
 *               refusal
 */
function pg_subscription_operator_action($user, $id, $action, $io = null, $shown = null)
{
    if ($io === null) {
        if (!pg_subscriptions_ready()) {
            return array('result' => 'not_found', 'reason' => lang('The subscription was not found.'));
        }

        $io = pg_subscription_customer_io();
    }

    $row = $io['read']((int) $id);
    $row = $row ?: null;
    $reason = pg_subscription_operator_refusal($row, $action);

    if ($reason !== '') {
        return array('result' => ($row === null) ? 'not_found' : 'refused', 'reason' => $reason);
    }

    if (!pg_subscription_skip_shown_fits($row, $action, $shown)
        || !pg_subscription_store_move($row, (string) $action, pg_subscription_operator_detail($user), $io)) {
        return array('result' => 'refused', 'reason' => lang('The subscription changed meanwhile. Look at it again and retry.'));
    }

    return array('result' => 'done', 'reason' => '');
}

/* ---------------------------------------------------------------------------
   Reading
   --------------------------------------------------------------------------- */

/**
 * The name a subscription's product is shown by, the one the orders list and
 * the receipt show: the title the first order's line keeps, else the
 * product's short description, else the name kept on the
 * first order's line (the product's code, which outlives a deleted product),
 * else the product's own code; '' when nothing is left. Every place that shows
 * a subscription's product reads it here. An SQL expression over the aliases
 * p (products) and oi (order_items), both LEFT JOINed. With $own the
 * alias s (subscriptions) stands beside them, and a subscription changed to
 * another product is named by that one.
 *
 * @param bool $own false for an order's line that is no subscription yet
 * @return string
 */
function pg_subscription_product_name_sql($own = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    $name = "COALESCE(NULLIF(" . pg_order_line_title_sql('oi', 'p') . ", ''), NULLIF(oi.product_name, ''), p.name, '')";

    return ($own && pg_subscription_line_ready())
        ? "CASE WHEN " . pg_subscription_line_other_product_sql() . " THEN COALESCE(NULLIF(p.short_description, ''), p.name, '') ELSE " . $name . " END"
        : $name;
}

/**
 * The code of a subscription's product: the one the first order's line keeps,
 * or of the product it was changed to. SQL over the aliases s, oi and p.
 *
 * @return string
 */
function pg_subscription_product_code_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    $code = "COALESCE(NULLIF(oi.product_name, ''), p.name, '')";

    return pg_subscription_line_ready()
        ? "CASE WHEN " . pg_subscription_line_other_product_sql() . " THEN COALESCE(p.name, '') ELSE " . $code . " END"
        : $code;
}

/**
 * The e-mail address a subscription's customer is written to: the account's
 * current one, where the receipts of its renewals go
 * (pg_subscription_account_email()), else the first order's. Every place that
 * names a subscription's customer reads it here. An SQL expression over the
 * aliases u (user) and o (orders), both LEFT JOINed. Pure.
 *
 * @return string
 */
function pg_subscription_customer_email_sql()
{
    return "COALESCE(CASE WHEN u.user_email LIKE '%@%' THEN u.user_email END, o.billing_email_address, '')";
}

/**
 * A subscription's customer in one line: the name on the first order in the
 * order of its country, else the account's username, else the e-mail address,
 * else the account's number. Pure but for lang().
 *
 * @param array $row a pg_subscription_operator_select_sql() row
 * @return string plain text
 */
function pg_subscription_operator_customer_text($row)
{
    foreach (array(
        pg_person_name($row['billing_first_name'] ?? '', $row['billing_last_name'] ?? '', $row['billing_country'] ?? ''),
        trim((string) ($row['customer_username'] ?? '')),
        pg_privacy_shown_address($row['customer_email'] ?? '', 'words'),
    ) as $name) {
        if ((string) $name !== '') {
            return (string) $name;
        }
    }

    return '#' . (int) ($row['user_id'] ?? 0);
}

/**
 * The columns the list and the row page read: the subscription, its product's
 * name and code, the customer on the first order and their account.
 *
 * @return string
 */
function pg_subscription_operator_select_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    return "SELECT s.id, s.user_id, s.product_id, s.order_id, s.driver, s.status, s.period, s.amount, s.currency,
            s.next_charge_at, s.retry_count, s.card_last4, s.created_at, s.updated_at, s.cancelled_at, s.ended_at,
            " . pg_subscription_skip_facts_sql() . ",
            " . pg_subscription_product_name_sql() . " AS product_name,
            " . pg_subscription_product_code_sql() . " AS product_code,
            COALESCE(" . (pg_subscription_line_ready() ? 's.quantity, ' : '') . "oi.quantity, 0) AS line_quantity,
            o.billing_first_name, o.billing_last_name, o.billing_country,
            COALESCE(o.order_number, '') AS order_number,
            COALESCE(o.id, 0) AS order_row,
            TRIM(CONCAT(COALESCE(o.billing_first_name, ''), ' ', COALESCE(o.billing_last_name, ''))) AS customer_name,
            " . pg_subscription_customer_email_sql() . " AS customer_email,
            COALESCE(u.user_username, '') AS customer_username,
            (s.user_id > 0 AND u.user_id IS NULL) AS account_deleted
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
        LEFT JOIN products AS p ON p.id = s.product_id
        LEFT JOIN orders AS o ON o.id = s.order_id
        LEFT JOIN user AS u ON u.user_id = s.user_id";
}

/**
 * The list order: running rows (active, past due, paused) with a next charge
 * first, by that charge, then every other row; the newest first within each.
 * A cancelled or ended row keeps its stored next_charge_at, which is never
 * charged, so it is not ordered by it.
 *
 * @return string
 */
function pg_subscription_operator_order_sql()
{
    $running = "s.status IN ('active', 'past_due', 'paused') AND s.next_charge_at > 0";

    return '(' . $running . ') DESC, CASE WHEN ' . $running . ' THEN s.next_charge_at ELSE 0 END ASC, s.id DESC';
}

/**
 * The next charge the row page shows (0 = none): a running row's next charge,
 * or the end of the paid period of a cancelled row
 * (pg_subscription_paid_until()); a row cancelled while past
 * due is never charged again and ends on the next renewal run. A paused row
 * whose time has passed, even today, has none until it is resumed: a resume
 * then moves it a period on (pg_subscription_transition_fields()). One
 * cancelled after its day has no paid period left.
 *
 * @param array    $row
 * @param int|null $now null is the current time
 * @return int
 */
function pg_subscription_operator_next_charge($row, $now = null)
{
    $status = (string) ($row['status'] ?? '');
    $next = ($status === 'cancelled') ? pg_subscription_paid_until($row) : (int) ($row['next_charge_at'] ?? 0);
    $now = ($now === null) ? time() : (int) $now;

    if ((($status === 'paused') && ($next <= $now))
        || (($status === 'cancelled') && (date('Y-m-d', $next) < date('Y-m-d', $now)))) {
        return 0;
    }

    if (in_array($status, array('active', 'past_due', 'paused'), true)
        || (($status === 'cancelled') && ((int) ($row['retry_count'] ?? 0) === 0))) {
        return $next;
    }

    return 0;
}

/**
 * The list: the rows the filter matches, the next charge first (rows with
 * none last), then the newest.
 *
 * @param array $filter pg_subscription_operator_filter()
 * @param int   $limit
 * @return array
 */
function pg_subscription_operator_rows($filter, $limit)
{
    if (!pg_subscriptions_ready()) {
        return array();
    }

    return (array) db_items(pg_subscription_operator_select_sql() . "
        WHERE " . pg_subscription_operator_where($filter) . "
        ORDER BY " . pg_subscription_operator_order_sql() . "
        LIMIT " . max(1, (int) $limit));
}

/**
 * How many subscriptions go on renewing each of some products: the rows the
 * list shows for its renews filter.
 *
 * @param int[] $product_ids
 * @return array product id => how many, without the products that have none
 */
function pg_subscription_operator_renewing_counts($product_ids)
{
    $ids = array_filter(array_map('intval', (array) $product_ids));
    $counts = array();

    if (!$ids || !pg_subscriptions_ready()) {
        return $counts;
    }

    foreach ((array) db_items('SELECT s.product_id, COUNT(*) AS number FROM subscriptions AS s
        WHERE ' . pg_subscription_operator_where(array('renews' => $ids)) . '
        GROUP BY s.product_id') as $row) {
        $counts[(int) $row['product_id']] = (int) $row['number'];
    }

    return $counts;
}

/**
 * How many running subscriptions belong to an account that was deleted:
 * nobody can cancel them in My Account any more, and they go on being
 * charged.
 *
 * @return int
 */
function pg_subscription_operator_deleted_accounts()
{
    if (!pg_subscriptions_ready()) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM subscriptions AS s
        LEFT JOIN user AS u ON u.user_id = s.user_id
        WHERE (s.user_id > 0) AND (u.user_id IS NULL) AND (s.status IN ('active', 'past_due', 'paused'))");
}

/**
 * The product as the list and the row page show it: its name, its code
 * under it when that is another text, and how many when more than one. The list's search box matches what a
 * row prints, so a subscription is found by either.
 *
 * @param array $row a pg_subscription_operator_select_sql() row
 * @return string HTML
 */
function pg_subscription_operator_product_html($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    $name = (string) ($row['product_name'] ?? '');
    $code = (string) ($row['product_code'] ?? '');

    return h($name) . ((($code !== '') && ($code !== $name)) ? '<div class="small fg-secondary">' . h($code) . '</div>' : '')
        . (((int) ($row['line_quantity'] ?? 0) > 1) ? '<div class="small fg-secondary">' . h(pg_subscription_quantity_text($row['line_quantity'])) . '</div>' : '');
}

/**
 * The choices of the list's Payment service filter: the services any
 * subscription is charged through, by name, and the one filtered by.
 *
 * @param string     $chosen the filter's driver
 * @param array|null $keys   driver keys (the tests); null reads the database
 * @return array driver key => shown name, '' first for all of them
 */
function pg_subscription_operator_driver_options($chosen, $keys = null)
{
    if ($keys === null) {
        $keys = pg_subscriptions_ready() ? array_column((array) db_items("SELECT DISTINCT driver FROM subscriptions WHERE driver <> ''"), 'driver') : array();
    }

    $names = array();

    foreach (array_merge($keys, array((string) $chosen)) as $key) {
        if ((string) $key !== '') {
            $names[(string) $key] = pg_subscription_driver_name($key);
        }
    }

    natcasesort($names);

    return array('' => lang('All payment services')) + $names;
}

/**
 * An order's cell on the row page: its order number (the internal id with a
 * '#' only when it has none), linked to View Order while the order row
 * exists, plain text once it is gone.
 *
 * @param int    $order_id
 * @param string $order_number
 * @param bool   $exists
 * @return string HTML
 */
function pg_subscription_operator_order_cell($order_id, $order_number, $exists)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return '';
    }

    $label = h(((string) $order_number !== '') ? (string) $order_number : '#' . $order_id);

    return $exists ? '<a href="view_order.php?id=' . $order_id . '">' . $label . '</a>' : $label;
}

/**
 * An order status code in the panel language; an unknown code as stored.
 *
 * @param string $status
 * @return string
 */
function pg_subscription_operator_order_status_label($status)
{
    $labels = array(
        'incomplete' => lang('Incomplete'),
        'complete'   => lang('Complete'),
        'exported'   => lang('Exported'),
        'cancelled'  => lang('Cancelled'),
    );

    return $labels[(string) $status] ?? (string) $status;
}

/**
 * The words staff read for an event in a subscription's history: the
 * customer's words, except where those address the customer.
 *
 * @param string $kind   subscription_events.kind
 * @param string $detail subscription_events.detail: a card saved again at the
 *                       same service is no move
 * @return string empty for an unknown kind
 */
function pg_subscription_operator_event_label($kind, $detail = '')
{
    if ((string) $kind === 'card_moved') {
        $parts = pg_subscription_card_move_parts($detail);

        if (($parts !== null) && ($parts[0] === $parts[1])) {
            return lang('New card saved');
        }
    }

    if ((string) $kind === 'confirm_needed') {
        return lang('Payment awaits the customer\'s confirmation');
    }

    $labels = array(
        'card_moved'      => lang('Moved to another payment service'),
        'renewal_sent'    => lang('Payment asked for, no result yet'),
        'card_unknown'    => lang('Card has to be saved again'),
        'renewal_unsent'  => lang('Payment not sent: the renewal waits'),
        'renewal_unclear' => lang('No answer from the payment service'),
        'renewal_shop_off' => lang('Not charged: Commerce was switched off'),
        'folder_closed'   => lang('Folder access of the earlier product ended'),
        'staff_check'         => lang('Payment service asked by the staff'),
        'staff_check_unclear' => lang('Payment service asked by the staff: no clear answer'),
        'staff_paid'          => lang('Recorded by the staff: the money arrived'),
        'staff_unpaid'        => lang('Recorded by the staff: no money was taken'),
    );

    if (isset($labels[(string) $kind])) {
        return $labels[(string) $kind];
    }

    return pg_subscription_customer_event_label($kind);
}

/**
 * An event's stored detail as the history shows it: the operator's
 * "operator: <name> (#<id>)" as "Staff: <name>", an application's
 * "api: <name> (#<id>)" as "Application: <name>", the customer's "customer"
 * as "Customer", a price notice's Y-m-d date in the panel's date format with
 * its reason, a VAT id check in words, and a skip's date before who made it;
 * any other text as stored. The stored value stays what it is.
 *
 * @param string        $kind   subscription_events.kind
 * @param string        $detail subscription_events.detail
 * @param callable|null $date   timestamp => date text (the tests); the
 *                              panel's own format by default
 * @return string plain text
 */
function pg_subscription_operator_event_detail($kind, $detail, $date = null)
{
    $detail = (string) $detail;

    if ($detail === 'customer') {
        return lang('Customer');
    }

    if ($date === null) {
        $date = function ($timestamp) {
            return (string) get_absolute_time(array('timestamp' => $timestamp, 'type' => 'date', 'format' => 'plain_text'));
        };
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_account.php');

    $change = pg_subscription_change_detail_parts($kind, $detail);

    if ($change !== null) {
        return pg_subscription_operator_event_detail('', $change['who'], $date) . '. '
            . (($change['lines'] !== '') ? pg_subscription_change_lines_text($change['lines']) : lang('The form answers were changed.'));
    }

    $skip = pg_subscription_skip_detail_parts($kind, $detail);

    if ($skip !== null) {
        return call_user_func($date, (int) strtotime($skip['date'])) . '. ' . pg_subscription_operator_event_detail('', $skip['who'], $date);
    }

    if (preg_match('/^operator: (.*) \(#\d+\)(?:; (\S+))?$/su', $detail, $match) === 1) {
        return lang(array('string' => 'Staff: {var:1}', 'vars' => array($match[1])))
            . (isset($match[2]) ? '. ' . lang(array('string' => 'Payment: {var:1}', 'vars' => array($match[2]))) : '');
    }

    // A long name may be cut before its number in a change.
    if (preg_match('/^api: (.*?)(?: \(#\d+\))?$/su', $detail, $match) === 1) {
        return lang(array('string' => 'Application: {var:1}', 'vars' => array($match[1])));
    }

    $move = pg_subscription_card_move_detail($kind, $detail);

    if ($move !== null) {
        return $move;
    }

    $notice = ((string) $kind === 'price_notice') ? pg_subscription_notice_parts($detail) : array('date' => '', 'reason' => '');

    if ((preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $notice['date'], $match) === 1)
        && checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
        $reasons = array('vat_ended' => lang('the VAT id is no longer confirmed'), 'vat_confirmed' => lang('the VAT id is confirmed again'),
            'exemption_ended' => lang('no tax exemption certificate is valid on that day'), 'exemption_valid' => lang('the tax exemption is valid'));

        return (string) call_user_func($date, mktime(0, 0, 0, (int) $match[2], (int) $match[3], (int) $match[1]))
            . (($notice['reason'] !== '') ? ' (' . $reasons[$notice['reason']] . ')' : '');
    }

    $vat = ((string) $kind === 'vat_check') ? pg_subscription_vat_parts($detail) : null;

    if ($vat !== null) {
        return ($vat['status'] === 'ended')
            ? lang(array('string' => 'VIES no longer confirms the VAT id {var:1} (asked on {var:2}).', 'vars' => array(pg_vat_id_shown($vat['id']), call_user_func($date, $vat['checked_at']))))
            : lang(array('string' => 'VIES confirmed the VAT id {var:1} on {var:2}.', 'vars' => array(pg_vat_id_shown($vat['id']), call_user_func($date, $vat['confirmed_at']))))
                . (($vat['request_id'] !== '') ? ' ' . lang(array('string' => 'VIES consultation number: {var:1}.', 'vars' => array($vat['request_id']))) : '');
    }

    return $detail;
}

/**
 * One row for the row page, with its history (newest first) and its renewal
 * orders (the events that name an order other than the first).
 *
 * @param int $id
 * @return array|null row, events, orders
 */
function pg_subscription_operator_record($id)
{
    if (((int) $id <= 0) || !pg_subscriptions_ready()) {
        return null;
    }

    $row = db_item(pg_subscription_operator_select_sql() . " WHERE s.id = '" . e((int) $id) . "'");

    if (!$row) {
        return null;
    }

    // The order's number names it as View Order and the Orders list do;
    // order_row is 0 when the order row is gone.
    $events = (array) db_items("SELECT se.id, se.kind, se.order_id, se.amount, se.detail, se.created_at,
            COALESCE(o.order_number, '') AS order_number, COALESCE(o.id, 0) AS order_row
        FROM subscription_events AS se
        LEFT JOIN orders AS o ON o.id = se.order_id
        WHERE se.subscription_id = '" . e((int) $id) . "'
        ORDER BY se.id DESC
        LIMIT 200");

    $orders = (array) db_items("SELECT id, order_number, order_date, status, total FROM orders
        WHERE id IN (SELECT order_id FROM subscription_events
                WHERE (subscription_id = '" . e((int) $id) . "') AND (order_id > 0))
            AND (id <> '" . e((int) $row['order_id']) . "')
        ORDER BY id DESC
        LIMIT 200");

    return array('row' => $row, 'events' => $events, 'orders' => $orders);
}
