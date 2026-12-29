<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - notices for the people who run the store, on the panel bell and on
 * the devices they subscribed (the panel as an app on the home screen).
 *
 *   - Money in: each collection of at least the amount the store chose, as
 *     soon as it is recorded - at the counter, on the receipt screen, through
 *     the API or from an online payment.
 *   - Low stock: the planned products whose order-by day has come, and the
 *     other products that have dropped to or below their minimum, since the
 *     last notice, from the ERP's scheduled job.
 *   - Quotes about to run out: the open quotes whose date comes within the
 *     days the store chose, from the same job (8.58), and those that ran
 *     out while the job stood still, as ended.
 *   - An order that was due its automatic invoice and did not get one, with
 *     the reason (erp_auto_invoice_for_order()).
 *   - A product sold at a loss on a channel over the last 30 days, once per
 *     product and channel until it turns profitable, from the order profit
 *     job once a day (erp_alert_profit_loss()).
 *
 * The first two are off until switched on in the ERP settings (4.91); the
 * quote notice is on until switched off; the invoice notice comes with the
 * automatic invoice itself, the loss notice with the order profit. Nothing here
 * delivers anything itself: the bell row goes through create_notification()
 * and the device banner through the push queue that row feeds, the channels
 * the overdue reminders use (includes/erp/notify.php). The person whose own
 * action caused a notice is not told about it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');

/**
 * The store's choices, or the defaults (all off) before 4.91. The quote
 * notice is off until its columns are there (8.58).
 *
 * @return array  collections (bool), collection_min (kurus), low_stock (bool),
 *                quote_expiry (bool), quote_expiry_days (int, 1-30)
 */
function erp_alert_settings()
{
    static $settings = null;

    if ($settings === null) {
        $settings = array('collections' => false, 'collection_min' => 0, 'low_stock' => false, 'quote_expiry' => false, 'quote_expiry_days' => 3);

        if (function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_notify_collections')) {
            $row = db_item("SELECT erp_notify_collections, erp_notify_collection_min, erp_notify_low_stock FROM config LIMIT 1");

            if (is_array($row)) {
                $settings['collections'] = ((int) $row['erp_notify_collections'] === 1);
                $settings['collection_min'] = max(0, (int) $row['erp_notify_collection_min']);
                $settings['low_stock'] = ((int) $row['erp_notify_low_stock'] === 1);
            }
        }

        if (function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_notify_quote_expiry')) {
            $row = db_item("SELECT erp_notify_quote_expiry, erp_notify_quote_expiry_days FROM config LIMIT 1");

            if (is_array($row)) {
                $settings['quote_expiry'] = ((int) $row['erp_notify_quote_expiry'] === 1);
                $settings['quote_expiry_days'] = min(30, max(1, (int) $row['erp_notify_quote_expiry_days']));
            }
        }
    }

    return $settings;
}

/**
 * Who caused a notice: the person signed in on the panel. A call through the
 * external API or the MCP server loads no panel user, so there it is the
 * application's owner - the person signed in on a device or through OAuth,
 * the owner of an application key - the name the Workspace's bell rows carry
 * (ws_bell_user()). A scheduled job has neither.
 *
 * @param int|string $user_id   USER_ID
 * @param string     $username  USER_USERNAME
 * @param array|null $app       api_current_app()
 * @return array  id (0 for nobody), username ('' for nobody)
 */
function erp_alert_actor($user_id, $username, $app)
{
    if (((int) $user_id > 0) && ((string) $username !== '')) {
        return array('id' => (int) $user_id, 'username' => (string) $username);
    }

    $owner = (is_array($app) && isset($app['owner']) && is_array($app['owner'])) ? $app['owner'] : array();

    return array('id' => (int) ($owner['id'] ?? 0), 'username' => (string) ($owner['username'] ?? ''));
}

/**
 * erp_alert_actor() for this request.
 *
 * @return array  id, username
 */
function erp_alert_current_actor()
{
    return erp_alert_actor(
        defined('USER_ID') ? USER_ID : 0,
        defined('USER_USERNAME') ? USER_USERNAME : '',
        function_exists('api_current_app') ? api_current_app() : null
    );
}

/**
 * Write the bell row and queue its device banners.
 *
 * @param array $properties  create_notification()'s
 * @param bool  $skip_actor  true when the person who caused it
 *                           (erp_alert_current_actor()) is not to be told
 * @return int  The notification's id, 0 when none was written
 */
function erp_alert_create($properties, $skip_actor = true)
{
    if (!function_exists('create_notification')) {
        return 0;
    }

    $notification_id = (int) create_notification($properties);

    if ($notification_id <= 0) {
        return 0;
    }

    // Read already for whoever caused it: their bell does not show it and
    // the push sender, which asks again at send time, skips their devices.
    $actor = $skip_actor ? erp_alert_current_actor()['id'] : 0;

    if ($actor > 0) {
        include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

        if (pg_notification_reads_available()) {
            db("INSERT IGNORE INTO notification_reads (notification_id, user_id, timestamp)
                VALUES ('" . $notification_id . "', '" . $actor . "', UNIX_TIMESTAMP())");
        }
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

    if (function_exists('pg_push_enqueue_notification')) {
        pg_push_enqueue_notification(array(
            'id' => $notification_id,
            'action' => (string) $properties['action'],
        ));
    }

    return $notification_id;
}

/**
 * The announce door's hook (erp_event()): a collection that deserves a notice.
 *
 * @param string $event
 * @param array  $payload
 * @return int  The notification's id, 0 when none was written
 */
function erp_alert_event($event, $payload)
{
    if (((string) $event !== 'erp.receipt.created') || ((string) ($payload['direction'] ?? '') !== 'collection')) {
        return 0;
    }

    $settings = erp_alert_settings();
    $amount_base = (int) ($payload['amount_base'] ?? 0);

    if (!$settings['collections'] || ($amount_base <= 0) || ($amount_base < $settings['collection_min'])) {
        return 0;
    }

    $title = (string) db_value("SELECT title FROM erp_accounts WHERE id = '" . (int) ($payload['account_id'] ?? 0) . "' LIMIT 1");
    $actor = erp_alert_current_actor()['username'];

    // The row carries what the bell says the way an order row does: title is
    // the account (a key for a sale with none, erp_notice_key()), form_id the
    // receipt and order_total the amount as it was received
    // (includes/notifications.php builds the sentence).
    return erp_alert_create(array(
        'action' => 'erp_money',
        'type' => 'success',
        'title' => ($title !== '') ? mb_substr($title, 0, 200) : erp_notice_key('walk_in'),
        'form_id' => (int) ($payload['id'] ?? 0),
        'order_total' => erp_money_out_currency((int) ($payload['amount'] ?? 0), (string) ($payload['currency'] ?? '')),
        'user' => ($actor !== '') ? $actor : 'system',
    ));
}

/**
 * The low stock notices: the planned products whose order-by day has come,
 * and the other products newly at or below their minimum.
 *
 * A planned product (a stock plan row with enough history,
 * includes/erp/stock_plan.php) is announced once when its plan turns to
 * "order now" or "runs out before goods can come", with the days left and
 * the order-by day; it is announced again after its plan has left those
 * states (erp_stock_plan.notice_at). Its minimum no longer raises a notice.
 * A product without a plan, or without enough history, keeps the minimum
 * notice: announced once when it drops; a product back above its minimum is
 * announced again the next time it drops. Run from the ERP's scheduled job,
 * so a sale anywhere - the shop, the counter, a marketplace, the API - is
 * caught within one run; the plan itself is rebuilt every night.
 *
 * @return array ['ran' => bool, 'count' => int (both notices),
 *               'notification_id' => int (the minimum notice),
 *               'planned' => int, 'plan_notification_id' => int]
 */
function erp_alert_low_stock()
{
    $result = array('ran' => false, 'count' => 0, 'notification_id' => 0, 'planned' => 0, 'plan_notification_id' => 0);

    if (!erp_alert_settings()['low_stock']) {
        return $result;
    }

    $plan = erp_alert_stock_plan_ready();

    if ($plan) {
        $result['ran'] = true;
        $announced = erp_alert_low_stock_plan();
        $result['planned'] = $announced['count'];
        $result['plan_notification_id'] = $announced['notification_id'];
        $result['count'] += $announced['count'];
    }

    if (!function_exists('erp_stock_minimums_ready') || !erp_stock_minimums_ready()
        || !waf_table_has_column('erp_stock_minimums', 'notified_at')) {
        return $result;
    }

    $result['ran'] = true;

    // Back above the minimum (or no longer tracked, or off sale): ready to
    // be announced the next time it drops.
    db("UPDATE erp_stock_minimums m
        INNER JOIN products p ON p.id = m.product_id
        SET m.notified_at = 0
        WHERE m.notified_at > 0 AND (p.inventory <> '1' OR NOT (" . erp_stock_low_sql() . "))");

    // A part without a minimum of its own has a row only to hold its stamp.
    db("DELETE FROM erp_stock_minimums WHERE min_quantity = 0 AND notified_at = 0");

    $rows = (array) db_items("SELECT p.id AS product_id, p.name AS product_sku, p.short_description AS product_name, p.inventory_quantity, " . erp_stock_need_sql() . " AS min_quantity
        " . erp_stock_low_from_sql() . "
        WHERE " . implode(' AND ', erp_alert_low_stock_minimum_where($plan)) . pg_catalog_bin_live_sql('p') . "
        ORDER BY (" . erp_stock_need_sql() . " - p.inventory_quantity) DESC, p.id ASC
        LIMIT 500");

    if (empty($rows)) {
        return $result;
    }

    $ids = array();
    foreach ($rows as $row) {
        $ids[] = (int) $row['product_id'];
    }

    // title is the number of products; product_id the first of them, the one
    // named when it is the only one.
    $result['count'] += count($rows);
    $result['notification_id'] = erp_alert_create(array(
        'action' => 'erp_low_stock',
        'type' => 'warning',
        'title' => (string) count($rows),
        'product_id' => (int) $rows[0]['product_id'],
        'user' => 'system',
    ), false);

    db("INSERT INTO erp_stock_minimums (product_id, min_quantity, notified_at) VALUES (" . implode(', 0, UNIX_TIMESTAMP()), (', $ids) . ", 0, UNIX_TIMESTAMP())
        ON DUPLICATE KEY UPDATE notified_at = VALUES(notified_at)");

    return $result;
}

/**
 * Whether the stock plan is there to announce from (2026.11.0, 11.0.251).
 *
 * @return bool
 */
function erp_alert_stock_plan_ready()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');

    return erp_stock_plan_cache_ready();
}

/**
 * The conditions of the minimum notice. With the stock plan in place a
 * product whose plan has enough history is left to the plan's notice, but for
 * a part switched off that a set still needs: the plan tells of products on
 * sale alone. Pure.
 *
 * @param bool      $plan The stock plan table is in place.
 * @param bool|null $sets null asks pg_product_stock_set_minimums_used()
 * @return array
 */
function erp_alert_low_stock_minimum_where($plan, $sets = null)
{
    $sets = ($sets === null) ? pg_product_stock_set_minimums_used() : $sets;
    $where = array(
        $sets ? "COALESCE(m.notified_at, 0) = 0" : "m.notified_at = 0",
        "p.inventory = '1'",
        erp_stock_low_sql($sets),
    );

    if ($plan) {
        $where[] = "NOT EXISTS (SELECT 1 FROM erp_stock_plan sp WHERE sp.product_id = p.id AND sp.state <> 'no_history'" . ($sets ? " AND p.enabled = '1'" : '') . ")";
    }

    return $where;
}

/**
 * The plan states the bell announces. Pure.
 *
 * @return array
 */
function erp_alert_plan_states()
{
    return array('runs_out', 'order_now');
}

/**
 * The bell row of the planned products to order, most urgent first. The
 * notice carries the first one's days left and order-by day in order_total
 * as "days|Y-m-d" (the day empty when the lead time is unknown), which tells
 * it from the minimum notice (includes/notifications.php). Pure.
 *
 * @param array $rows product_id, days_left, order_by_day
 * @return array create_notification()'s properties, empty for no rows
 */
function erp_alert_plan_notice(array $rows)
{
    if (empty($rows)) {
        return array();
    }

    $first = $rows[0];
    $day = (string) ($first['order_by_day'] ?? '');

    return array(
        'action' => 'erp_low_stock',
        'type' => 'warning',
        'title' => (string) count($rows),
        'product_id' => (int) $first['product_id'],
        'order_total' => max(0, (int) $first['days_left']) . '|' . (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ? $day : ''),
        'user' => 'system',
    );
}

/**
 * Announce the planned products whose plan turned to order now or runs out
 * since their last notice, in one notice.
 *
 * @return array ['count' => int, 'notification_id' => int]
 */
function erp_alert_low_stock_plan()
{
    $result = array('count' => 0, 'notification_id' => 0);
    $states = "'" . implode("', '", erp_alert_plan_states()) . "'";

    // Out of those states (or no longer tracked, or off sale): ready to be
    // announced the next time its plan turns.
    db("UPDATE erp_stock_plan sp
        INNER JOIN products p ON p.id = sp.product_id
        SET sp.notice_at = 0
        WHERE sp.notice_at > 0 AND (sp.state NOT IN (" . $states . ") OR p.inventory <> '1' OR p.enabled <> '1')");

    $rows = (array) db_items("SELECT sp.product_id, sp.days_left, sp.order_by_day
        FROM erp_stock_plan sp
        INNER JOIN products p ON p.id = sp.product_id" . pg_catalog_bin_live_sql('p') . "
        WHERE sp.notice_at = 0 AND sp.state IN (" . $states . ") AND p.inventory = '1' AND p.enabled = '1'" . (pg_bundles_ready() ? " AND p.bundle = '0'" : '') . "
        ORDER BY sp.days_left ASC, sp.product_id ASC
        LIMIT 500");

    if (empty($rows)) {
        return $result;
    }

    $ids = array();
    foreach ($rows as $row) {
        $ids[] = (int) $row['product_id'];
    }

    $result['count'] = count($rows);
    $result['notification_id'] = erp_alert_create(erp_alert_plan_notice($rows), false);

    db("UPDATE erp_stock_plan SET notice_at = UNIX_TIMESTAMP() WHERE product_id IN (" . implode(', ', $ids) . ")");

    return $result;
}

/**
 * How many days back the quotes that ran out while the job stood still are
 * announced: a site switched off for months does not ring about every old
 * quote.
 */
const ERP_ALERT_QUOTE_ENDED_DAYS = 21;

/** What the quote notice carries for its days ahead when its quotes have ended. */
const ERP_ALERT_QUOTE_ENDED = 'ended';

/**
 * The last days of quotes no run could announce: those after the day the job
 * last finished and before today, at most ERP_ALERT_QUOTE_ENDED_DAYS back. A
 * run on a day looks at the quotes valid until that day, so a job that ran
 * yesterday or today missed none. Pure but for the site's zone.
 *
 * @param int $last_run when the job last finished, 0 for never
 * @param int $now
 * @return array [first day, last day], Y-m-d; empty when none was missed
 */
function erp_alert_quote_ended_window($last_run, $now)
{
    if ((int) $last_run <= 0) {
        return array();
    }

    $today = date('Y-m-d', (int) $now);
    $first = max(
        date('Y-m-d', strtotime(date('Y-m-d', (int) $last_run) . ' +1 day')),
        date('Y-m-d', strtotime($today . ' -' . ERP_ALERT_QUOTE_ENDED_DAYS . ' days'))
    );
    $last = date('Y-m-d', strtotime($today . ' -1 day'));

    return (strcmp($first, $last) <= 0) ? array($first, $last) : array();
}

/**
 * The bell row of the quotes one run announces. title is the number of
 * quotes, form_id the first of them (named when it is the only one) and
 * order_total the days the notice looked ahead, or ERP_ALERT_QUOTE_ENDED for
 * quotes whose last day has passed. Pure.
 *
 * @param int[]  $ids
 * @param string $when
 * @return array create_notification()'s properties, empty for no quotes
 */
function erp_alert_quote_notice(array $ids, $when)
{
    if (empty($ids)) {
        return array();
    }

    return array(
        'action' => 'erp_quote_expiry',
        'type' => 'warning',
        'title' => (string) count($ids),
        'form_id' => (int) $ids[0],
        'order_total' => (string) $when,
        'user' => 'system',
    );
}

/**
 * The open quotes that run out within the days the store chose, today
 * included, in one notice; and those that ran out while the job stood still
 * (erp_alert_quote_ended_window()), in a notice of their own that says so.
 *
 * A quote is announced once (erp_quotes.expiry_notified_at); opening it
 * again, or changing the date of an open one, clears the stamp
 * (includes/erp/quotes.php), so it is announced again when its new date
 * comes near. Run from the ERP's hourly job.
 *
 * @return array ['ran' => bool, 'count' => int (both notices),
 *               'notification_id' => int (of those about to run out),
 *               'ended' => int, 'ended_notification_id' => int,
 *               'followups' => int (opened, erp_quote_expiry_followup_on())]
 */
function erp_alert_quote_expiry()
{
    $result = array('ran' => false, 'count' => 0, 'notification_id' => 0, 'ended' => 0, 'ended_notification_id' => 0, 'followups' => 0);
    $settings = erp_alert_settings();

    // Before the notices: a quote announced again gets a follow-up of its
    // new date, not the old one handed back.
    erp_quote_followups_settle();

    if (!$settings['quote_expiry'] || !function_exists('erp_quotes_ready') || !erp_quotes_ready()
        || !waf_table_has_column('erp_quotes', 'expiry_notified_at')) {
        return $result;
    }

    $result['ran'] = true;


    // When the job last finished: its completion marker, as its plain row is
    // also stamped for a run that did not reach its end. This run writes its
    // own only once it is over.
    $runs = pg_cron_last_runs();
    $ended = erp_alert_quote_ended_window((int) ($runs['erp_stock_alert_job_done'] ?? 0), time());

    // All of them at once: the next run no longer looks back.
    if (!empty($ended)) {
        $announced = erp_alert_quote_announce($ended[0], $ended[1], ERP_ALERT_QUOTE_ENDED, 0);
        $result['ended'] = $announced['count'];
        $result['ended_notification_id'] = $announced['notification_id'];
        $result['count'] += $announced['count'];
        $result['followups'] += $announced['followups'];
    }

    $days = (int) $settings['quote_expiry_days'];
    list($today, $last) = erp_quote_expiry_window(date('Y-m-d'), $days);

    $announced = erp_alert_quote_announce($today, $last, (string) $days, 200);
    $result['notification_id'] = $announced['notification_id'];
    $result['count'] += $announced['count'];
    $result['followups'] += $announced['followups'];

    return $result;
}

/**
 * Announce the open quotes valid until a day of a stretch that were not
 * announced yet: one bell row, the stamp and, when switched on, their
 * follow-ups.
 *
 * @param string $first Y-m-d
 * @param string $last  Y-m-d
 * @param string $when  erp_alert_quote_notice()'s
 * @param int    $limit The most quotes of one run, 0 for all
 * @return array ['count' => int, 'notification_id' => int, 'followups' => int]
 */
function erp_alert_quote_announce($first, $last, $when, $limit)
{
    $result = array('count' => 0, 'notification_id' => 0, 'followups' => 0);

    $rows = (array) db_items("SELECT id, full_number, account_id, valid_until, created_by FROM erp_quotes
        WHERE status = 'open' AND valid_until BETWEEN '" . escape($first) . "' AND '" . escape($last) . "' AND expiry_notified_at = 0
        ORDER BY valid_until ASC, id ASC" . (((int) $limit > 0) ? "
        LIMIT " . (int) $limit : ''));

    if (empty($rows)) {
        return $result;
    }

    $ids = array();
    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];
    }

    $result['count'] = count($ids);
    $result['notification_id'] = erp_alert_create(erp_alert_quote_notice($ids, $when), false);

    db("UPDATE erp_quotes SET expiry_notified_at = UNIX_TIMESTAMP() WHERE id IN (" . implode(', ', $ids) . ")");

    if (erp_quote_expiry_followup_on()) {
        $result['followups'] = erp_quote_expiry_followups($rows, $when === ERP_ALERT_QUOTE_ENDED);
    }

    return $result;
}

/**
 * The Workspace follow-up of a quote whose last day passed unannounced: the
 * one of a quote about to run out (erp_quote_followup_input()), but saying it
 * has run out and due today, as a task already past its day is reminded of
 * nothing. Pure.
 *
 * @param array  $quote      id, full_number, valid_until, created_by
 * @param int    $channel_id the customer's channel, 0 for none
 * @param string $day_time   H:MM, the day's reminder time
 * @param string $today      Y-m-d
 * @return array|null null when there is nobody to open it as or no date
 */
function erp_alert_quote_ended_followup_input($quote, $channel_id, $day_time, $today)
{
    $input = erp_quote_followup_input($quote, $channel_id, $day_time);

    if ($input === null) {
        return null;
    }

    $number = trim((string) ($quote['full_number'] ?? ''));

    $input['title'] = lang(array('string' => 'Sales quote {var:1} has run out', 'vars' => array(($number !== '') ? $number : '#' . (int) $quote['id'])));
    $input['due_date'] = (string) $today;

    return $input;
}

/**
 * Whether what a quote's expiry follow-up says no longer holds: the quote
 * was decided or invoiced, or its date was moved or it was opened again
 * since the bell announced it (both clear expiry_notified_at). Pure.
 *
 * @param array $quote status, expiry_notified_at
 * @return bool
 */
function erp_quote_followup_over($quote)
{
    return ((string) $quote['status'] !== 'open') || ((int) $quote['expiry_notified_at'] === 0);
}

/**
 * Whether a task is the follow-up the job opened for a quote, under the
 * title it was given. One a person wrote about the quote, or renamed, is
 * theirs to close. Pure but for lang().
 *
 * @param array $task  title, created_by
 * @param array $quote id, full_number, valid_until, created_by
 * @return bool
 */
function erp_quote_followup_own($task, $quote)
{
    if ((int) $task['created_by'] !== (int) $quote['created_by']) {
        return false;
    }

    foreach (array(
        erp_quote_followup_input($quote, 0, '09:00'),
        erp_alert_quote_ended_followup_input($quote, 0, '09:00', date('Y-m-d')),
    ) as $input) {
        if (is_array($input) && ((string) $task['title'] === (string) $input['title'])) {
            return true;
        }
    }

    return false;
}

/**
 * Mark done the open expiry follow-ups of quotes they no longer fit
 * (erp_quote_followup_over()), as the person they were opened as. Left open,
 * one reminded of the old last day of a quote that had been extended,
 * accepted or invoiced, and stood in for the follow-up of the new date.
 *
 * @return int the follow-ups closed
 */
function erp_quote_followups_settle()
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !function_exists('pg_load_user_row')
        || !function_exists('erp_quotes_ready') || !erp_quotes_ready() || !waf_table_has_column('erp_quotes', 'expiry_notified_at')) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $closed = 0;

    // Only the tasks of the quote's own maker, whom a follow-up is opened
    // as; read a batch at a time, as those they wrote or renamed stay.
    $after = 0;

    do {
        $rows = (array) db_items("SELECT t.id AS task_id, t.title, t.creator_id AS task_created_by,
                q.id, q.full_number, q.valid_until, q.created_by, q.status, q.expiry_notified_at
            FROM ws_refs r
            INNER JOIN ws_tasks t ON t.id = r.source_id AND t.status IN ('todo', 'doing', 'waiting')
            INNER JOIN erp_quotes q ON q.id = r.ref_id
            WHERE r.source_type = 'task' AND r.ref_type = 'erp_quote' AND " . ws_task_live_sql('t') . "
                AND (q.status <> 'open' OR q.expiry_notified_at = 0)
                AND t.creator_id = q.created_by AND t.id > '" . $after . "'
            ORDER BY t.id LIMIT 200");

        foreach ($rows as $row) {
            $after = (int) $row['task_id'];

            if (!erp_quote_followup_over($row) || !erp_quote_followup_own(array('title' => $row['title'], 'created_by' => $row['task_created_by']), $row)) {
                continue;
            }

            $user = pg_load_user_row((int) $row['created_by']);
            $viewer = (is_array($user) && ((int) ($user['id'] ?? 0) > 0)) ? ws_viewer($user) : null;
            $task = ws_task((int) $row['task_id']);

            if (!is_array($viewer) || empty($viewer['member']) || !is_array($task)) {
                continue;
            }

            $done = ws_task_set_status($viewer, $task, 'done');

            if (!empty($done['ok'])) {
                $closed++;
            }
        }
    } while (count($rows) === 200);

    return $closed;
}

/**
 * A Workspace follow-up for each sales quote the bell has just announced
 * (erp_quote_expiry_followup_on()): opened as the person who made it, on the
 * most recently active channel about its account (or the account's contact)
 * they may post in, else theirs alone. A quote whose date is moved forward is announced
 * again; an open follow-up of it is then handed back, not opened twice.
 * Nobody to open it as - the maker gone or no longer a Workspace member -
 * and the bell row is all that is left.
 *
 * @param array[] $quotes id, full_number, account_id, valid_until, created_by
 * @param bool    $ended  their last day has passed
 * @return int how many were opened
 */
function erp_quote_expiry_followups($quotes, $ended = false)
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !function_exists('pg_load_user_row')) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $opened = 0;
    $viewers = array();

    foreach ($quotes as $quote) {
        $user_id = (int) $quote['created_by'];

        if (!array_key_exists($user_id, $viewers)) {
            $row = ($user_id > 0) ? pg_load_user_row($user_id) : null;
            $viewer = (is_array($row) && ((int) ($row['id'] ?? 0) > 0)) ? ws_viewer($row) : null;
            $viewers[$user_id] = (is_array($viewer) && !empty($viewer['member'])) ? $viewer : null;
        }

        $viewer = $viewers[$user_id];

        if ($viewer === null) {
            continue;
        }

        $channel_id = 0;

        foreach (ws_customer_channels('erp_account', (int) $quote['account_id']) as $channel) {
            if (ws_can_post_channel($viewer, $channel)) {
                $channel_id = (int) $channel['id'];
                break;
            }
        }

        $input = $ended
            ? erp_alert_quote_ended_followup_input($quote, $channel_id, WS_TASK_REMIND_DAY_TIME, date('Y-m-d'))
            : erp_quote_followup_input($quote, $channel_id, WS_TASK_REMIND_DAY_TIME);

        if ($input === null) {
            continue;
        }

        $made = ws_followup_task_open($viewer, $input, true, false, true);

        if ($made['ok'] && !$made['existing']) {
            $opened++;
        }
    }

    return $opened;
}

/**
 * An order that was due its automatic invoice and did not get one
 * (erp_auto_invoice_for_order()): which order, and the reason the order
 * screen gives. Once per order and reason, so an order shipped in three
 * parcels is not announced three times for the same missing field.
 *
 * Whoever may use the ERP is told, the person whose action it followed as
 * well: they are the one who can put it right, and the screen they are on
 * may not be the order's.
 *
 * @param int    $order_id
 * @param string $order_number
 * @param string $reason  Its key (erp_notice_key()), which each reader reads in
 *                        their own language, or a text that has none
 * @return int  The notification's id, 0 when none was written
 */
function erp_alert_auto_invoice_refused($order_id, $order_number, $reason)
{
    $order_id = (int) $order_id;
    $title = erp_notice_fit($reason, 250);

    if (($order_id <= 0) || ($title === '')) {
        return 0;
    }

    // The look and the write run under a lock of the order's own, so two
    // refusals written at once leave one row. GET_LOCK names belong to the
    // whole server, hence the database in the name. A server that refuses
    // named locks (NULL) still gets its row; one where another request holds
    // the lock past the wait leaves the row to that request.
    $lock = "CONCAT('pg_erp_auto_invoice_alert.', MD5(CONCAT(DATABASE(), '.', '" . $order_id . "')))";
    $locked = db_value("SELECT GET_LOCK(" . $lock . ", 5)");

    if (($locked !== null) && ((int) $locked !== 1)) {
        return 0;
    }

    // title is the reason, order_id the order and order_total its number
    // (includes/notifications.php builds the sentence). The key is compared,
    // so tries in two languages leave one row; the sentence too, for a row
    // stored before the keys.
    $seen = db_value("SELECT id FROM notifications
        WHERE action = 'erp_auto_invoice' AND order_id = '" . $order_id . "' AND title IN ('" . escape($title) . "', '" . escape(mb_substr(erp_notice_text($title), 0, 250)) . "')
        LIMIT 1");

    $id = 0;

    if ($seen === null) {
        $actor = erp_alert_current_actor()['username'];

        $id = erp_alert_create(array(
            'action' => 'erp_auto_invoice',
            'type' => 'warning',
            'title' => $title,
            'order_id' => $order_id,
            'order_total' => mb_substr((string) $order_number, 0, 100),
            'user' => ($actor !== '') ? $actor : 'system',
        ), false);
    }

    if ($locked !== null) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }

    return $id;
}

/** The config_text row that keeps the loss notice's day and the products and channels it told about. */
const ERP_ALERT_PROFIT_LOSS = 'erp_profit_loss_alert';

/** The most product and channel pairs the loss notice remembers (config_text holds 64 KB). */
const ERP_ALERT_PROFIT_LOSS_KEEP = 2000;

/**
 * The loss notice's kept state. Pure.
 *
 * @param string $text  The config_text value
 * @return array ['day' => Y-m-d of the last run or '', 'keys' => erp_profitability_key() list]
 */
function erp_alert_profit_loss_state($text)
{
    $data = json_decode((string) $text, true);
    $state = array('day' => '', 'keys' => array());

    if (!is_array($data)) {
        return $state;
    }

    $day = (string) ($data['day'] ?? '');
    $state['day'] = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1) ? $day : '';

    foreach ((array) ($data['keys'] ?? array()) as $key) {
        if (is_string($key) && ($key !== '')) {
            $state['keys'][] = $key;
        }
    }

    return $state;
}

/**
 * The loss notice's state as it is kept. Pure.
 *
 * @param string   $day   Y-m-d
 * @param string[] $keys
 * @return string
 */
function erp_alert_profit_loss_state_text($day, $keys)
{
    return (string) json_encode(array('day' => (string) $day, 'keys' => array_values(array_slice((array) $keys, 0, ERP_ALERT_PROFIT_LOSS_KEEP))));
}

/**
 * Which products to announce as sold at a loss, and what to remember. Pure.
 *
 * A product and channel whose net profit over the period is below zero is
 * announced once and remembered; it is forgotten when its net profit is zero
 * or more, so a later loss is announced again. One with no sales in the
 * period stays remembered: it has not turned profitable. Lines without a
 * product are left out.
 *
 * At most ERP_ALERT_PROFIT_LOSS_KEEP are remembered, those at a loss now
 * before those with no sales, and one that is not remembered is not
 * announced: it would be announced again every day.
 *
 * @param array    $groups    erp_profitability_group() rows: product_id, channel, net
 * @param string[] $notified  The keys remembered so far
 * @return array ['announce' => groups, the biggest loss first, 'notified' => sorted keys]
 */
function erp_alert_profit_loss_plan($groups, $notified)
{
    $keep = array_fill_keys((array) $notified, true);
    $losing = array();
    $announce = array();

    foreach ((array) $groups as $group) {
        if ((int) $group['product_id'] <= 0) {
            continue;
        }

        $key = erp_profitability_key($group['product_id'], $group['channel']);

        if ((int) $group['net'] >= 0) {
            unset($keep[$key]);
        } else {
            if (!isset($keep[$key])) {
                $announce[$key] = $group;
            }

            unset($keep[$key]);
            $losing[$key] = true;
        }
    }

    ksort($losing, SORT_STRING);
    $keep = array_slice($losing + $keep, 0, ERP_ALERT_PROFIT_LOSS_KEEP, true);
    $announce = array_values(array_intersect_key($announce, $keep));

    usort($announce, function ($a, $b) {
        if ((int) $a['net'] !== (int) $b['net']) {
            return ((int) $a['net'] < (int) $b['net']) ? -1 : 1;
        }

        return strcmp(erp_profitability_key($a['product_id'], $a['channel']), erp_profitability_key($b['product_id'], $b['channel']));
    });

    $keys = array_map('strval', array_keys($keep));
    sort($keys, SORT_STRING);

    return array('announce' => $announce, 'notified' => $keys);
}

/**
 * A sales channel as the loss notice keeps it: a marketplace account's name,
 * which is the same in every language, else a key (erp_notice_key()) for the
 * web store or an account that is no longer there. Pure.
 *
 * @param string $channel   web | marketplace:<id>
 * @param array  $accounts  erp_profitability_accounts()
 * @return string
 */
function erp_alert_channel($channel, $accounts)
{
    if (preg_match('/^marketplace:(\d+)$/', (string) $channel, $match) !== 1) {
        return erp_notice_key('web_store');
    }

    $name = trim((string) (((array) $accounts)[(int) $match[1]] ?? ''));

    return ($name !== '') ? mb_substr($name, 0, 100) : erp_notice_key('marketplace_account', array((int) $match[1]));
}

/**
 * The loss notice: the products sold at a loss on a channel over the last 30
 * days that were not announced yet, in one bell row. Runs once a day, from
 * the order profit job after its pass has caught up; with the Accounting
 * module off, or before the order profit tables, it reads and writes nothing.
 *
 * @param string|null $today  Y-m-d; today when null
 * @return array ['ran' => bool, 'count' => int, 'notification_id' => int]
 */
function erp_alert_profit_loss($today = null)
{
    $result = array('ran' => false, 'count' => 0, 'notification_id' => 0);
    $today = ($today === null) ? date('Y-m-d') : (string) $today;

    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return $result;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php');

    if (!erp_order_profit_ready()) {
        return $result;
    }

    $state = erp_alert_profit_loss_state(pg_config_text(ERP_ALERT_PROFIT_LOSS));

    if ($state['day'] === $today) {
        return $result;
    }

    $result['ran'] = true;
    $report = erp_profitability_report(date('Y-m-d', strtotime($today . ' -29 days')), $today);
    $plan = erp_alert_profit_loss_plan($report['groups'], $state['keys']);

    if (!pg_config_text_save(ERP_ALERT_PROFIT_LOSS, erp_alert_profit_loss_state_text($today, $plan['notified']))) {
        return $result;
    }

    if (empty($plan['announce'])) {
        return $result;
    }

    // title is the number of products and channels, product_id the first
    // (the biggest loss), named when it is the only one, and order_total its
    // channel (includes/notifications.php builds the sentence).
    $first = $plan['announce'][0];
    $result['count'] = count($plan['announce']);
    $result['notification_id'] = erp_alert_create(array(
        'action' => 'erp_profit_loss',
        'type' => 'warning',
        'title' => (string) count($plan['announce']),
        'product_id' => (int) $first['product_id'],
        'order_total' => erp_alert_channel($first['channel'], erp_profitability_accounts()),
        'user' => 'system',
    ), false);

    return $result;
}

/**
 * The notice of a repeating invoice that needs somebody: its last invoice was
 * written, one could not be written, one was left out in a locked period, or
 * it stopped with the invoice it repeats.
 *
 * @param int    $recurrence_id
 * @param string $kind  ended | failed | skipped | stopped
 * @param string $date  Y-m-d, the date the run was at
 * @return int  The notification's id, 0 when none was written
 */
function erp_alert_invoice_repeat($recurrence_id, $kind, $date)
{
    return erp_alert_repeat('erp_invoice_repeat', $recurrence_id, $kind, $date);
}

/**
 * The same notice of a repeating expense. It has no "stopped": the cancel of
 * the expense it repeats stops it and says so on the screen.
 *
 * @param int    $recurrence_id
 * @param string $kind  ended | failed | skipped
 * @param string $date  Y-m-d, the date the run was at
 * @return int  The notification's id, 0 when none was written
 */
function erp_alert_expense_repeat($recurrence_id, $kind, $date)
{
    return erp_alert_repeat('erp_expense_repeat', $recurrence_id, $kind, $date);
}

/**
 * The bell row of a repeat. No switch of its own: it comes with the repeat. A
 * date that waits is tried again by every run and told once.
 *
 * @param string $action  erp_invoice_repeat | erp_expense_repeat
 * @param int    $recurrence_id
 * @param string $kind
 * @param string $date  Y-m-d
 * @return int  The notification's id, 0 when none was written
 */
function erp_alert_repeat($action, $recurrence_id, $kind, $date)
{
    if (((string) $kind === 'failed') && ((int) db_value("SELECT COUNT(*) FROM notifications
        WHERE action = '" . escape($action) . "' AND title = 'failed' AND form_id = '" . (int) $recurrence_id . "' AND order_total = '" . escape((string) $date) . "'") > 0)) {
        return 0;
    }

    // title is the kind, form_id the repeat and order_total the date; what
    // is repeated is read when the bell is drawn (includes/notifications.php).
    return erp_alert_create(array(
        'action' => (string) $action,
        'type' => ((string) $kind === 'ended') ? 'info' : 'warning',
        'title' => (string) $kind,
        'form_id' => (int) $recurrence_id,
        'order_total' => (string) $date,
        'user' => 'system',
    ), false);
}

/**
 * What one run's unsent invoice e-mails make of the bell: a notice of their
 * own, or a higher count on the one before it. Pure.
 *
 * @param int[]      $invoice_ids  One or more, each once
 * @param array|null $last         The newest notice: title, form_id, timestamp
 * @param bool       $opened       Whether somebody has read it
 * @param int        $now
 * @return array  joins, title, form_id, timestamp
 */
function erp_alert_invoice_mail_notice($invoice_ids, $last, $opened, $now)
{
    $count = count($invoice_ids);
    $fold = pg_mail_refused_fold($last, $opened, $now);

    if ($fold === null) {
        return array('joins' => false, 'title' => (string) $count, 'form_id' => ($count === 1) ? (int) reset($invoice_ids) : '', 'timestamp' => (int) $now);
    }

    // The fold counts one more; the rest of this run comes on top.
    return array('joins' => true, 'title' => (string) ((int) $fold['title'] + $count - 1), 'form_id' => '', 'timestamp' => (int) $fold['timestamp']);
}

/**
 * The notice of automatic invoice e-mails that did not leave: a mail_failed
 * row whose order_total is 'erp_invoice', form_id the invoice when it is one
 * and title how many there are. Those of one run ring once; a later run joins
 * the notice before it as the mail queue's do (pg_mail_refused_fold()), so a
 * mail server that is down does not ring for every invoice.
 *
 * @param int[] $invoice_ids
 * @return int  The notification's id, 0 when none was written
 */
function erp_alert_invoice_mail_failed($invoice_ids)
{
    $invoice_ids = array_values(array_unique(array_filter(array_map('intval', (array) $invoice_ids))));

    if (empty($invoice_ids)) {
        return 0;
    }

    // Two requests that fail at once write one notice, not one each.
    $lock = "CONCAT('erp_invoice_mail_failed_', MD5(DATABASE()))";
    $locked = ((int) db_value("SELECT GET_LOCK(" . $lock . ", 3)") === 1);

    $last = db_item("SELECT id, title, form_id, timestamp, readed
        FROM notifications
        WHERE action = 'mail_failed' AND order_total = 'erp_invoice'
        ORDER BY id DESC
        LIMIT 1");
    $opened = false;

    if (is_array($last) && !empty($last)) {
        $opened = pg_schema_has('notification_reads')
            ? ((int) db_value("SELECT COUNT(*) FROM notification_reads WHERE notification_id = '" . (int) $last['id'] . "'") > 0)
            : ((int) $last['readed'] > 0);
    } else {
        $last = null;
    }

    $notice = erp_alert_invoice_mail_notice($invoice_ids, $last, $opened, time());

    if ($notice['joins']) {
        db("UPDATE notifications SET
                title = '" . escape($notice['title']) . "',
                form_id = '',
                timestamp = '" . (int) $notice['timestamp'] . "'
            WHERE id = '" . (int) $last['id'] . "'");
        $notification_id = (int) $last['id'];
    } else {
        $notification_id = erp_alert_create(array(
            'action' => 'mail_failed',
            'type' => 'error',
            'title' => $notice['title'],
            'form_id' => $notice['form_id'],
            'order_total' => 'erp_invoice',
            'user' => 'system',
        ), false);
    }

    if ($locked) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }

    return $notification_id;
}

/**
 * The notice of a sales quote its customer signed through the guest link,
 * with nobody of the store there to see it. A quote signed or accepted on the
 * panel tells nobody: whoever pressed it knows.
 *
 * @param int $quote_id
 * @return int  The notification's id, 0 when none was written
 */
function erp_alert_quote_signed($quote_id)
{
    return erp_alert_quote_answered($quote_id, 'erp_quote_signed', 'success');
}

/**
 * The notice of what a customer did with a sales quote through its guest
 * link: signed it, declined it or asked for a change.
 *
 * @param int    $quote_id
 * @param string $action  erp_quote_signed | erp_quote_declined | erp_quote_change
 * @param string $type
 * @return int  The notification's id, 0 when none was written
 */
function erp_alert_quote_answered($quote_id, $action, $type)
{
    $quote = db_item("SELECT q.full_number, q.grand_total, q.currency, a.title
        FROM erp_quotes q
        LEFT JOIN erp_accounts a ON a.id = q.account_id
        WHERE q.id = '" . (int) $quote_id . "' LIMIT 1");

    if (!is_array($quote)) {
        return 0;
    }

    return erp_alert_create(array(
        'action' => $action,
        'type' => $type,
        'title' => mb_substr(((string) $quote['title'] !== '') ? (string) $quote['title'] : (string) $quote['full_number'], 0, 200),
        'form_id' => (int) $quote_id,
        'order_total' => erp_money_out_currency((int) $quote['grand_total'], (string) $quote['currency']),
        'user' => 'system',
    ), false);
}
