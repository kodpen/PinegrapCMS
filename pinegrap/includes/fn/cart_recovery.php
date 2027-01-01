<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Recovered carts: the touches a left cart gets (a message sent or an offer
 * shown) in cart_recovery_touch, and which completed order a touch brought
 * back. Every write of that table goes through this file:
 * pg_cart_recovery_touch() when a touch goes out, pg_cart_recovery_restored()
 * when ?r=<reference code> restores the cart, pg_cart_recovery_completed()
 * from pg_order_complete(). pg_cart_recovery_outcome() is the rule, pure.
 *
 * A WhatsApp message that carries a single-use key is a touch of the
 * recipient's left cart (pg_cart_recovery_whatsapp_key_sent()); the key's
 * use on that cart marks it clicked and restored
 * (pg_cart_recovery_key_used()).
 *
 * A pop-up taken up on a page by a visitor whose session holds a cart is a
 * touch of that cart (pg_cart_recovery_popup_taken(), from page_view.php's
 * pop-up event branch).
 *
 * A site whose update has not added the table writes nothing here and
 * completes orders as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Seconds a cart waits before it counts as left (the abandoned-order mail's 6 hours). */
const PG_CART_RECOVERY_LEFT_AFTER = 21600;

/** Seconds a touch may come before the completion and still take it (7 days). */
const PG_CART_RECOVERY_WINDOW = 604800;

/** Seconds after its last change a cart is still a left cart a message may touch (30 days). */
const PG_CART_RECOVERY_LEFT_HORIZON = 2592000;

/**
 * The condition the abandoned-order mail asks of a cart's lines, pure: at
 * least one line of an enabled product that is not saved for later. The
 * general job makes the mail only for such a cart and the e-mail campaign
 * job cancels a due mail of a cart that has none left; a cart whose lines
 * were all saved for later holds nothing the mail's link would bring back.
 *
 * Neither does a cart whose products sold out meanwhile: check_inventory()
 * takes such a line out as the cart opens, so a line counts only while its
 * product tracks no stock, takes back orders or has the units one line needs.
 *
 * An unfinished counter sale (orders.type = 'local') is the till's cart,
 * whose contact is the operator's own: it holds no line the mail would bring
 * back, so the operator gets no mail for a sale left open at the till.
 *
 * Nor is a cart whose payment had no answer invited to pay again
 * (includes/fn/payment_unanswered.php).
 *
 * @param string    $active_sql pg_order_item_active_sql() of order_items ('' before the column exists)
 * @param bool|null $has_type   whether orders.type exists; null asks the schema
 * @return string SQL over the outer query's `orders`
 */
function pg_abandoned_order_lines_sql($active_sql, $has_type = null)
{
    if ($has_type === null) {
        $has_type = function_exists('pg_schema_has') && pg_schema_has('orders', 'type');
    }

    return "(" . pg_payment_unanswered_none_sql() . "
            AND EXISTS (
                SELECT 1
                FROM order_items
                LEFT JOIN products ON order_items.product_id = products.id
                WHERE
                    (order_items.order_id = orders.id)
                    AND " . pg_abandoned_order_product_sql() . ($has_type ? "
                    AND (orders.type <> 'local')" : '') . (string) $active_sql . "
                LIMIT 1))";
}

/**
 * The condition of a cart line's product, see pg_abandoned_order_lines_sql(). Pure.
 *
 * @return string SQL over `products`
 */
function pg_abandoned_order_product_sql()
{
    return "(products.enabled = '1')
                    AND ((products.inventory <> '1')
                        OR (products.backorder = '1')
                        OR (" . pg_stock_web_sql('products', 'public') . " >= GREATEST(1, products.minimum_quantity)))";
}

/**
 * Whether all a left cart still holds is places the cart takes out as it
 * opens (check_reservations()): on a date that was called off or has ended,
 * of an event no longer published or reserved, a kind no longer sold, a sale
 * that has closed, a date that is full. The mail's link would open an empty
 * cart. Asked beside pg_abandoned_order_lines_sql(), since the dates of a
 * repeating event are not known to SQL.
 *
 * @param int $order_id
 * @return bool false for a cart that holds anything else, or nothing
 */
function pg_abandoned_order_places_lapsed($order_id)
{
    // The cart checks no place while calendars are off.
    if (!defined('CALENDARS') || (CALENDARS != true)) {
        return false;
    }

    $lines = (array) db_items(
        "SELECT order_items.id, order_items.product_id, order_items.quantity, order_items.calendar_event_id, order_items.recurrence_number
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND " . pg_abandoned_order_product_sql() . pg_order_item_active_sql() . "
        ORDER BY order_items.id");

    if (!$lines || in_array(0, array_map('intval', array_column($lines, 'calendar_event_id')), true)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    $standing = array();

    foreach ($lines as $line) {
        $places = pg_abandoned_order_line_places($line, time());

        if ($places !== null) {
            $standing[(int) $line['id']] = array((int) $line['calendar_event_id'] . ':' . (int) $line['recurrence_number'], $places, (int) $line['quantity']);
        }
    }

    // A piece that takes no place goes with the last one that does.
    return count(pg_event_kind_lines_alone($standing)) === count($standing);
}

/**
 * The places one piece of a cart line takes, null for a line the cart takes
 * out as it opens. The conditions are those of check_reservations().
 *
 * @param array $line order_items: product_id, calendar_event_id, recurrence_number
 * @param int   $now
 * @return int|null
 */
function pg_abandoned_order_line_places(array $line, $now)
{
    $event_id = (int) $line['calendar_event_id'];
    $event = get_calendar_event($event_id, (int) $line['recurrence_number']);

    if (!$event || ($event['published'] == 0) || ($event['reservations'] == 0)) {
        return null;
    }

    $removed = array_column((array) db_items("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = '" . $event_id . "'"), 'recurrence_number');

    if (pg_calendar_reserved_date_gone($event, $line['recurrence_number'], $removed)) {
        return null;
    }

    // Dates that share their places are reserved while one of them is left.
    $shared = ($event['total_recurrence_number'] > 0) && ($event['separate_reservations'] == 0);

    if ((strtotime($event['end_date_and_time']) < $now) && (!$shared || !check_for_recurring_instance_in_the_future($event_id))) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    $kind = pg_event_ticket_kind(pg_event_ticket_kinds($event_id, $line['product_id']), $line['product_id']);

    if (!$kind || pg_event_sale_closed_for_line($event, $removed, $now)) {
        return null;
    }

    if (($event['limit_reservations'] == 1) && ((int) $event['number_of_remaining_spots'] < $kind['places'])) {
        return null;
    }

    $left = pg_event_kind_left($kind, $event_id, pg_stock_notify_event_date($event, $line['recurrence_number']));

    return ($left === 0) ? null : (int) $kind['places'];
}

/**
 * Cancels the abandoned-order mails due now whose cart holds only places it
 * would take out (pg_abandoned_order_places_lapsed()).
 *
 * @return void
 */
function pg_abandoned_order_mails_close_lapsed()
{
    foreach ((array) db_items(
        "SELECT id, order_id
        FROM email_campaigns
        WHERE
            (action = 'order_abandoned')
            AND (status = 'ready')
            AND (start_time <= NOW())
            AND (order_id > 0)") as $campaign) {
        if (pg_abandoned_order_places_lapsed((int) $campaign['order_id'])) {
            db(
                "UPDATE email_campaigns
                SET
                    status = 'cancelled',
                    last_modified_user_id = 0,
                    last_modified_timestamp = UNIX_TIMESTAMP()
                WHERE
                    (id = '" . (int) $campaign['id'] . "')
                    AND (status = 'ready')");
        }
    }
}

/**
 * A cart staff start or change while they act as the customer ("Log in as
 * this user", or a ghost session) brings the customer no abandoned-order
 * e-mail: they never filled it. A reminder that waits for this order is
 * cancelled; an order without a campaign gets a cancelled one, which the
 * general job reads as "this order had its reminder" and which, being
 * cancelled, holds back no other cart of the contact. It is of no profile
 * (email_campaign_profile_id 0), so no profile counts it as made, and has no
 * text, so it cannot be released into an empty e-mail.
 *
 * Nothing is asked of the database in an ordinary customer's session, nor
 * while the counter rings up a sale with the same cart functions.
 *
 * @param int $order_id
 * @return void
 */
function pg_cart_staff_unreminded($order_id)
{
    static $done = array();

    $order_id = (int) $order_id;

    if (($order_id <= 0) || isset($done[$order_id]) || function_exists('local_sale_with_cart')
        || !pg_consent_staff_session($_SESSION['software'] ?? null)) {
        return;
    }

    $done[$order_id] = true;

    db_q(
        "UPDATE email_campaigns
        SET status = 'cancelled', last_modified_user_id = 0, last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE (order_id = ?) AND (action = 'order_abandoned') AND (status IN ('ready', 'paused'))",
        array($order_id));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_left_flow.php');

    // The subject and the sender are a profile's, one switched off included:
    // it may be switched on within the week the job looks back. A shop with
    // no such profile gets a row without them while a flow waits for left
    // carts, and none when nothing reminds.
    $written = db_q(
        "INSERT INTO email_campaigns
            (type, action, order_id, from_name, from_email_address, reply_email_address, subject, format, body,
            start_time, status, purpose, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        SELECT 'automatic', 'order_abandoned', orders.id, COALESCE(profiles.from_name, ''), COALESCE(profiles.from_email_address, ''), COALESCE(profiles.reply_email_address, ''), COALESCE(profiles.subject, ''), 'plain_text', '',
            NOW(), 'cancelled', COALESCE(profiles.purpose, 'commercial'), COALESCE(profiles.created_user_id, 0), UNIX_TIMESTAMP(), 0, UNIX_TIMESTAMP()
        FROM orders
        LEFT JOIN email_campaign_profiles AS profiles ON profiles.action = 'order_abandoned'
        WHERE
            (orders.id = ?)
            AND (orders.status = 'incomplete')" . (pg_schema_has('orders', 'type') ? "
            AND (orders.type <> 'local')" : '') . "
            AND (" . (pg_cart_left_flow_waits() ? '1 = 1' : 'profiles.id IS NOT NULL') . ")
            AND NOT EXISTS (SELECT 1 FROM email_campaigns AS made WHERE made.order_id = orders.id)
        ORDER BY profiles.enabled DESC, profiles.id
        LIMIT 1",
        array($order_id));

    if (!$written || (mysqli_affected_rows(db::$con) < 1)) {
        return;
    }

    // Whose it was, for Communication › Sends and the campaign's screen.
    db_q(
        "INSERT INTO email_recipients (email_campaign_id, type, email_address, contact_id)
        SELECT ?, 'automatic', contacts.email_address, contacts.id
        FROM orders
        INNER JOIN contacts ON contacts.id = orders.contact_id
        WHERE (orders.id = ?) AND (contacts.email_address <> '')" . pg_contact_since_sql('orders', null),
        array((int) mysqli_insert_id(db::$con), $order_id));
}

/**
 * Whether the table exists. Asked once a request.
 *
 * @return bool
 */
function pg_cart_recovery_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('cart_recovery_touch');
    }

    return $ready;
}

/**
 * A channel name the table accepts, '' for any other.
 *
 * @param string $channel
 * @return string email, whatsapp, sms or page
 */
function pg_cart_recovery_channel($channel)
{
    $channel = strtolower(trim((string) $channel));

    return in_array($channel, array('email', 'whatsapp', 'sms', 'page'), true) ? $channel : '';
}

/**
 * A source type the table accepts, '' for any other.
 *
 * @param string $source_type
 * @return string campaign, template, popup or flow
 */
function pg_cart_recovery_source_type($source_type)
{
    $source_type = strtolower(trim((string) $source_type));

    return in_array($source_type, array('campaign', 'template', 'popup', 'flow'), true) ? $source_type : '';
}

/**
 * The arguments pg_cart_recovery_touch() writes, pure: the names checked,
 * the ids made integers. null when a touch cannot be written (no order, an
 * unknown channel or source).
 *
 * @param int    $order_id
 * @param string $channel
 * @param string $source_type
 * @param int    $source_id
 * @return array|null order_id, channel, source_type, source_id
 */
function pg_cart_recovery_touch_args($order_id, $channel, $source_type, $source_id)
{
    $args = array(
        'order_id'    => (int) $order_id,
        'channel'     => pg_cart_recovery_channel($channel),
        'source_type' => pg_cart_recovery_source_type($source_type),
        'source_id'   => max(0, (int) $source_id),
    );

    if (($args['order_id'] < 1) || ($args['channel'] === '') || ($args['source_type'] === '')) {
        return null;
    }

    return $args;
}

/**
 * Whether an order is a left cart a message may touch now, pure: still
 * incomplete, last changed at least 6 hours ago (the abandoned-order mail's
 * rule) and at most 30 days ago.
 *
 * @param string $status        orders.status
 * @param int    $last_modified orders.last_modified_timestamp
 * @param int    $now
 * @return bool
 */
function pg_cart_recovery_is_left($status, $last_modified, $now)
{
    $last_modified = (int) $last_modified;
    $idle = (int) $now - $last_modified;

    return ((string) $status === 'incomplete') && ($last_modified > 0)
        && ($idle >= PG_CART_RECOVERY_LEFT_AFTER) && ($idle <= PG_CART_RECOVERY_LEFT_HORIZON);
}

/**
 * The rule, pure. A cart is left when it was started at least 6 hours before
 * the completion. The last touch of a left cart sent before the completion
 * takes it when it was sent at most 7 days before; a cart that was not left
 * is recovered by no touch; an older last touch takes nothing.
 * A left cart with no touch sent before the completion is counted apart
 * (untouched), never as recovered.
 *
 * @param int   $order_date   unix time the cart was started, read before the completion rewrites it
 * @param int   $completed_at unix time of the completion
 * @param array $touches      touch id => sent_at (unix time; 0 = not sent)
 * @return array{left: bool, touch_id: int, untouched: bool}
 */
function pg_cart_recovery_outcome($order_date, $completed_at, array $touches)
{
    $order_date = (int) $order_date;
    $completed_at = (int) $completed_at;

    $left = ($order_date > 0) && (($completed_at - $order_date) >= PG_CART_RECOVERY_LEFT_AFTER);

    $last_id = 0;
    $last_sent = 0;

    foreach ($touches as $id => $sent_at) {
        $id = (int) $id;
        $sent_at = (int) $sent_at;

        if (($sent_at < 1) || ($sent_at > $completed_at)) {
            continue;
        }

        // The later send wins; on the same second, the later row.
        if (($sent_at > $last_sent) || (($sent_at === $last_sent) && ($id > $last_id))) {
            $last_id = $id;
            $last_sent = $sent_at;
        }
    }

    // Only a left cart can be recovered: a pop-up may touch a cart minutes
    // after it was started, and that cart was never left.
    $touch_id = ($left && ($last_id > 0) && (($completed_at - $last_sent) <= PG_CART_RECOVERY_WINDOW)) ? $last_id : 0;

    return array(
        'left'      => $left,
        'touch_id'  => $touch_id,
        'untouched' => $left && ($last_id === 0),
    );
}

/**
 * Whether the completion deletes the order's sent touches instead of
 * completing them, pure: the cart was never left (completed under 6 hours
 * after it was started), so a touch of it, a pop-up taken on a fresh cart,
 * was no touch of a left cart. An unknown start time deletes nothing.
 *
 * @param array $outcome    pg_cart_recovery_outcome()
 * @param int   $order_date the cart's start time
 * @return bool
 */
function pg_cart_recovery_drop_touches(array $outcome, $order_date)
{
    return ((int) $order_date > 0) && empty($outcome['left']);
}

/**
 * The first column of the first row a placeholder query returns; '' when it
 * failed or found nothing.
 *
 * @param string $sql
 * @param array  $params
 * @return string
 */
function pg_cart_recovery_first($sql, array $params)
{
    $result = db_q($sql, $params);

    if (!$result) {
        return '';
    }

    $row = mysqli_fetch_row($result);

    return is_array($row) ? (string) $row[0] : '';
}

/**
 * Records one touch of a left cart. The one writer of a touch: a WhatsApp
 * message carrying a single-use key (channel whatsapp, source template,
 * pg_cart_recovery_whatsapp_key_sent()) and an offer a visitor took up on a
 * page (channel page, source popup, the pop-up's id) call it too. A second
 * call for the same order, channel and source writes nothing, so a job that
 * runs twice counts one touch.
 *
 * An automation flow's message (source flow, ws_flows.id) is written each
 * time: a run may remind of one cart more than once and each reminder is a
 * touch. Its callers (cart_recovery_flow.php) keep it to one a message: they
 * call after the queue claimed the message and it went out.
 *
 * @param int      $order_id    the incomplete order
 * @param string   $channel     email, whatsapp, sms or page
 * @param string   $source_type campaign, template, popup or flow
 * @param int      $source_id   that row's id
 * @param int|null $sent_at     unix time; now when null
 * @return int the touch's id, 0 when nothing was written
 */
function pg_cart_recovery_touch($order_id, $channel, $source_type, $source_id, $sent_at = null)
{
    $args = pg_cart_recovery_touch_args($order_id, $channel, $source_type, $source_id);
    $sent_at = ($sent_at === null) ? time() : (int) $sent_at;

    if (($args === null) || !pg_cart_recovery_ready()) {
        return 0;
    }

    $params = array((string) $args['order_id'], $args['channel'], $args['source_type'], (string) $args['source_id']);

    $existing = ($args['source_type'] === 'flow') ? 0 : (int) pg_cart_recovery_first(
        "SELECT id FROM cart_recovery_touch
        WHERE (order_id = ?) AND (channel = ?) AND (source_type = ?) AND (source_id = ?)
        LIMIT 1", $params);

    if ($existing > 0) {
        return 0;
    }

    if (!db_q(
        "INSERT INTO cart_recovery_touch (order_id, channel, source_type, source_id, sent_at)
        VALUES (?, ?, ?, ?, ?)", array_merge($params, array((string) $sent_at)))
    ) {
        return 0;
    }

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Whether a pop-up event is a touch of the visitor's cart, pure: the event
 * is "taken" and the session's unfinished order has at least one line. Any
 * pop-up counts, not only one shown to visitors with a cart. The 6-hour
 * left-cart test does not apply here: it is the rule of a sent message; the
 * completion rule decides whether the cart came back.
 *
 * @param string $event      shown, closed or taken
 * @param int    $order_id   the session's order, 0 for none
 * @param int    $line_count its lines not saved for later
 * @return bool
 */
function pg_cart_recovery_popup_touches($event, $order_id, $line_count)
{
    return ($event === 'taken') && ((int) $order_id > 0) && ((int) $line_count > 0);
}

/**
 * A pop-up's event from page_view.php, after the count's gates (rate limit,
 * staff, crawler, consent, signature): when it is a take-up and the session
 * holds a cart, the cart gets a touch of channel page, source popup. The
 * writer writes the same order and pop-up once.
 *
 * @param int    $auto_dialog_id
 * @param string $event
 * @return int the touch's id, 0 when nothing was written
 */
function pg_cart_recovery_popup_taken($auto_dialog_id, $event)
{
    if ($event !== 'taken') {
        return 0;
    }

    $order_id = (isset($_SESSION['ecommerce']['order_id']) && is_scalar($_SESSION['ecommerce']['order_id']))
        ? (int) $_SESSION['ecommerce']['order_id'] : 0;

    // The cart audience's test (one active line), so both read a cart alike.
    $line_count = (($order_id > 0) && function_exists('pg_auto_dialog_session_has_cart')
        && pg_auto_dialog_session_has_cart()) ? 1 : 0;

    if (!pg_cart_recovery_popup_touches($event, $order_id, $line_count)) {
        return 0;
    }

    return pg_cart_recovery_touch($order_id, 'page', 'popup', (int) $auto_dialog_id);
}

/**
 * The channels whose messages carry the saved-cart link (?r=), pure. A
 * pop-up (channel page) is taken in the session that already holds the
 * cart, so a restore by link is never its doing.
 *
 * @return string[]
 */
function pg_cart_recovery_link_channels()
{
    return array('email', 'whatsapp', 'sms');
}

/**
 * ?r=<reference code> restored the cart: the order's last message touch
 * (pg_cart_recovery_link_channels()) sent before now is marked clicked and
 * restored (each time kept from its first visit). A pop-up taken after the
 * mail does not take the mail's return.
 *
 * @param int      $order_id
 * @param int|null $now unix time; now when null
 * @return void
 */
function pg_cart_recovery_restored($order_id, $now = null)
{
    $order_id = (int) $order_id;
    $now = ($now === null) ? time() : (int) $now;

    if (($order_id < 1) || !pg_cart_recovery_ready()) {
        return;
    }

    $touch_id = (int) pg_cart_recovery_first(
        "SELECT id FROM cart_recovery_touch
        WHERE
            (order_id = ?)
            AND (channel IN ('" . implode("', '", pg_cart_recovery_link_channels()) . "'))
            AND (sent_at > 0) AND (sent_at <= ?)
        ORDER BY sent_at DESC, id DESC
        LIMIT 1", array((string) $order_id, (string) $now));

    if ($touch_id < 1) {
        return;
    }

    db_q(
        "UPDATE cart_recovery_touch
        SET
            clicked_at = IF(clicked_at = 0, ?, clicked_at),
            restored_at = IF(restored_at = 0, ?, restored_at)
        WHERE id = ?", array((string) $now, (string) $now, (string) $touch_id));
}

/**
 * The left cart a message is about: the order given, when it is one, else
 * the contact's last changed left cart, never a counter sale's (the till's
 * cart carries the operator's contact). 0 for none.
 *
 * @param int $order_id   the order the sender named, 0 for none
 * @param int $contact_id the recipient's contact, 0 for none
 * @param int $now
 * @return int
 */
function pg_cart_recovery_left_cart($order_id, $contact_id, $now)
{
    $order_id = (int) $order_id;
    $contact_id = (int) $contact_id;

    if ($order_id > 0) {
        $result = db_q("SELECT id, status, last_modified_timestamp FROM orders WHERE id = ?", array((string) $order_id));
    } elseif ($contact_id > 0) {
        $result = db_q(
            "SELECT orders.id, orders.status, orders.last_modified_timestamp
            FROM orders
            WHERE
                (orders.contact_id = ?)
                AND (orders.status = 'incomplete')" . pg_contact_since_sql('orders', $contact_id) . "
                AND " . pg_cart_started_sql() . (pg_schema_has('orders', 'type') ? "
                AND (orders.type <> 'local')" : '') . "
                AND EXISTS (
                    SELECT 1 FROM order_items
                    WHERE (order_items.order_id = orders.id)" . pg_order_item_active_sql() . "
                )
            ORDER BY orders.last_modified_timestamp DESC, orders.id DESC
            LIMIT 1", array((string) $contact_id));
    } else {
        return 0;
    }

    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($row) || !pg_cart_recovery_is_left($row['status'], $row['last_modified_timestamp'], $now)) {
        return 0;
    }

    return (int) $row['id'];
}

/**
 * A WhatsApp message carrying a single-use key was sent: a touch of the
 * left cart it is about (channel whatsapp, source the template), the cart
 * looked up at the send time. Called by pg_whatsapp_queue_run() when the
 * outbox row becomes sent; a failed, expired or waiting message is no touch.
 *
 * @param int      $order_id    the order the sender named, 0 for none
 * @param int      $contact_id  the recipient's contact, 0 for none
 * @param int      $template_id whatsapp_templates.id
 * @param int|null $now         the send time; now when null
 * @return int the touch's id, 0 when nothing was written
 */
function pg_cart_recovery_whatsapp_key_sent($order_id, $contact_id, $template_id, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    if ((((int) $order_id < 1) && ((int) $contact_id < 1)) || !pg_cart_recovery_ready()) {
        return 0;
    }

    $cart = pg_cart_recovery_left_cart($order_id, $contact_id, $now);

    return ($cart > 0) ? pg_cart_recovery_touch($cart, 'whatsapp', 'template', $template_id, $now) : 0;
}

/**
 * A single-use key was used on an order: when the key came in a WhatsApp
 * message (whatsapp_outbox.key_code_id) and that message's template touched
 * this order, the touch is marked clicked and restored as ?r= marks one
 * (each time kept from its first visit).
 *
 * @param int        $order_id
 * @param array|null $key_code pg_order_key_code()
 * @param int|null   $now      unix time; now when null
 * @return void
 */
function pg_cart_recovery_key_used($order_id, $key_code, $now = null)
{
    $order_id = (int) $order_id;
    $key_id = is_array($key_code) ? (int) ($key_code['id'] ?? 0) : 0;
    $now = ($now === null) ? time() : (int) $now;

    if (($order_id < 1) || ($key_id < 1) || !pg_cart_recovery_ready() || !pg_schema_has('whatsapp_outbox')) {
        return;
    }

    $template_id = (int) pg_cart_recovery_first(
        "SELECT template_id FROM whatsapp_outbox WHERE key_code_id = ? ORDER BY id DESC LIMIT 1", array((string) $key_id));

    if ($template_id < 1) {
        return;
    }

    db_q(
        "UPDATE cart_recovery_touch
        SET
            clicked_at = IF(clicked_at = 0, ?, clicked_at),
            restored_at = IF(restored_at = 0, ?, restored_at)
        WHERE
            (order_id = ?) AND (channel = 'whatsapp') AND (source_type = 'template') AND (source_id = ?)
            AND (sent_at > 0) AND (sent_at <= ?)",
        array((string) $now, (string) $now, (string) $order_id, (string) $template_id, (string) $now));
}

/**
 * The cart's start time, read by pg_order_complete() before its first write
 * rewrites order_date. 0 when the table is not there (nothing to record).
 *
 * @param int $order_id
 * @return int
 */
function pg_cart_recovery_order_date($order_id)
{
    if (((int) $order_id < 1) || !pg_cart_recovery_ready()) {
        return 0;
    }

    return (int) pg_cart_recovery_first("SELECT order_date FROM orders WHERE id = ?", array((string) (int) $order_id));
}

/**
 * The order was completed: every touch of it gets completed_at; the touch
 * the rule picks gets recovered = 1 and the total. A cart that was never
 * left loses its touches (pg_cart_recovery_drop_touches()). A left cart with no touch
 * gets one row with channel '' and the total, counted apart. The total is
 * written on one row of an order at most, so a sum over a period counts an
 * order once.
 *
 * @param int      $order_id
 * @param int      $order_date   the cart's start time, from pg_cart_recovery_order_date()
 * @param int      $total        the order's total, integer minor units
 * @param int|null $completed_at unix time; now when null
 * @return void
 */
function pg_cart_recovery_completed($order_id, $order_date, $total, $completed_at = null)
{
    $order_id = (int) $order_id;
    $completed_at = ($completed_at === null) ? time() : (int) $completed_at;
    $total = (int) round((float) $total);

    if (($order_id < 1) || !pg_cart_recovery_ready()) {
        return;
    }

    $result = db_q(
        "SELECT id, sent_at FROM cart_recovery_touch
        WHERE (order_id = ?) AND (channel <> '')", array((string) $order_id));

    if (!$result) {
        return;
    }

    $touches = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $touches[(int) $row['id']] = (int) $row['sent_at'];
    }

    $outcome = pg_cart_recovery_outcome($order_date, $completed_at, $touches);

    // A cart never left keeps no touch: it was in no figure while open (a
    // cart under 6 hours old is not read), so no past period changes.
    if ($touches && pg_cart_recovery_drop_touches($outcome, $order_date)) {
        db_q(
            "DELETE FROM cart_recovery_touch
            WHERE (order_id = ?) AND (channel <> '')", array((string) $order_id));

        return;
    }

    if ($touches) {
        db_q(
            "UPDATE cart_recovery_touch
            SET completed_at = ?
            WHERE (order_id = ?) AND (channel <> '')", array((string) $completed_at, (string) $order_id));
    }

    if ($outcome['touch_id'] > 0) {
        db_q(
            "UPDATE cart_recovery_touch
            SET recovered = 1, completed_total = ?
            WHERE id = ?", array((string) $total, (string) $outcome['touch_id']));

        return;
    }

    if ($outcome['untouched']) {
        db_q(
            "INSERT INTO cart_recovery_touch (order_id, channel, completed_at, completed_total)
            VALUES (?, '', ?, ?)", array((string) $order_id, (string) $completed_at, (string) $total));
    }
}
