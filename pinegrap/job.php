<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// This is the general job that handles misc. things that need to run often.
// It should be run by a cron job.  Currently it does the following:
//
// - Publishing scheduled comments
// - Putting visual-designer pages on the site, and taking them off it, at
//     their scheduled times
// - Publishing release bundles at their scheduled times
// - Making kept pages old when a record's planned moment has passed
// - Creating order abandoned auto campaigns
// - Unpublishing old calendar events so they don't appear on the calendar
//     or in search results.

// A web run (a manager opening the address to run the job by hand) renders
// the passes it dispatches (the SEO structure and accessibility passes) as a
// visitor who is not signed in, as the crontab does: without this,
// initialize_user() signed the request in as that manager, and every page was
// drawn with their session (their cart, their signed-in view). Set before
// init.php, which loads the user.
if (!defined('PG_FUNCTIONS_DIR')) {
    define('PG_FUNCTIONS_DIR', dirname(__FILE__));
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ini_set.php');

if (!pg_command_line()) {
    define('PG_ANONYMOUS_RENDER', true);
}

// Sites that share a hosting account start their cron jobs on the same
// second; a command-line run waits a few seconds fixed for this install
// first (includes/cron_start_wait.php). --now starts at once.
if (!defined('PG_CRON_ENTRY')) {
    define('PG_CRON_ENTRY', true);
}
require_once(dirname(__FILE__) . '/includes/cron_start_wait.php');
pg_cron_start_wait(dirname(__FILE__));

require('init.php');

// Start and time limit of this process (JOB_TIME_LIMIT, else
// max_execution_time): a dispatched pass caps each tick by what is left of it
// (pg_cron_time_left()), so it keeps its place before a runner stops it.
pg_cron_clock(microtime(true));

// A background run (crontab, or the general job's dispatcher) has no user.
// Every other request is a web request and must come from a signed-in
// manager, the same gate the scheduled jobs settings sit behind; without it
// anybody could start the job from a browser. The role is read from the
// session's account, since the anonymous run above loads no user.
if (!pg_cron_is_background_run()) {
    if (!pg_user_row_runs_manager_tools(pg_session_manager_row($_SESSION['sessionuserid'] ?? 0))) {
        log_activity(lang('access denied because user attempted to access area for higher role'), (string) ($_SESSION['sessionusername'] ?? ''));
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // Saved and closed before any work: the dispatched renderers read the
    // session directly, a render that ends the process must not write an
    // emptied session back, and the manager's other panel requests do not
    // wait on the session lock for the whole tick.
    session_write_close();
    $_SESSION = array();
}

// Read by the render path (a custom form's send_to) of the pages the passes
// below mail; a run from cron has no request, so init.php defined none.
if (!defined('REQUEST_URL')) {
    define('REQUEST_URL', defined('PATH') ? PATH : '/');
}

// The parts of the job (includes/fn/job_parts.php). Each one is named with
// pg_job_part() and runs inside a try whose catch hands what it threw to
// pg_job_part_failed(): the error goes to the site log and the next part
// runs. A failed query is thrown too while the parts run; only a lost database
// connection ends the run. What PHP cannot survive (the time limit, the memory
// limit) ends the process, and the shutdown handler keeps the name of the part it ended in
// for System Status. The parts stay at global scope, as the files they load
// expect, and their lines keep the indentation they had before the guard.
//
// Read by the review ratings part, also when the comments part fails.
$comments = array();

pg_job_part('comments');
try {
// Get all scheduled comments that need to be published.
$comments = db_items(
    "SELECT
        id,
        page_id,
        item_id,
        item_type,
        publish_date_and_time
    FROM comments
    WHERE
        (publish_date_and_time != '0000-00-00 00:00:00')
        AND (publish_date_and_time <= NOW())
        AND (published = 0)
    ORDER BY publish_date_and_time");

$comments_published = 0;

// Loop through the comments in order to publish them.
foreach ($comments as $comment) {
    // Publish the comment and clear the scheduled info. The claim changes the
    // row only while it is still unpublished at the time read above: a run
    // that overlaps this one and read the same comment changes nothing and
    // sends no e-mail, so nobody is mailed about one comment twice.
    db(pg_comment_schedule_claim_sql($comment['id'], $comment['publish_date_and_time']));

    if (mysqli_affected_rows(db::$con) !== 1) {
        continue;
    }

    $comments_published++;

    // Rebuild the record's counters before the e-mails, whose subjects read
    // them; a comment that is not about a form record runs no query.
    pg_comment_refresh_record_info($comment['page_id'], $comment['item_type'], $comment['item_id']);

    // The administrators heard of the comment, and of its schedule, when it
    // was written; one that told nobody (an imported comment) tells them now.
    $told = pg_comment_admin_told($comment['id']);

    if (!$told) {
        send_comment_email_to_administrators($comment['id']);
        $told = pg_comment_admin_list($comment['id']);
    }

    pg_comment_announce($comment['id'], array('told' => $told));

    // A question with a published answer, or the answer to a published
    // question, mails the asker, as the comment screen does when it
    // publishes a held one (includes/fn/product_questions.php).
    pg_product_question_published($comment['id']);
}

// If at least one comment was published, then log activity, and the pages
// the page cache keeps are drawn anew with it (includes/fn/page_cache.php).
if ($comments_published) {

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    log_activity(lang(array('string' => 'general job published {var:1} scheduled comment(s)', 'vars' => array(pg_format_number($comments_published, 0)))), 'UNKNOWN');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('comment_announcements');
try {
// Published comments whose announcement to the topic's author and followers
// was cut off with the request that published them
// (includes/fn/comment_announce.php).
pg_comment_announce_missed();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('review_ratings');
try {
// The rating of the products whose reviews were just published, and once a
// day the rating of every product from its reviews (includes/fn/reviews.php):
// that pass catches what no write path reported, such as a page deleted with
// its comments. A tick between passes reads one small file.
$reviewed_products = array();

foreach ($comments as $comment) {
    if ($comment['item_type'] == 'product') {
        $reviewed_products[] = (int) $comment['item_id'];
    }
}

pg_review_refresh_products($reviewed_products);

$rerated_products = pg_review_refresh_daily();

if ($rerated_products > 0) {

    log_activity(lang(array('string' => 'general job corrected the rating of {var:1} product(s) from their reviews', 'vars' => array(pg_format_number($rerated_products, 0)))), 'UNKNOWN');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('wishlist_trim');
try {
pg_wishlist_trim_daily();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('stock_notify_trim');
try {
pg_stock_notify_trim_daily();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('stock_notify_send');
try {
// Back-in-stock notices still waiting on a product that is in stock again
// (past one announcement's limit, or put back when their mail failed): sent
// to the mail queue, PG_STOCK_NOTIFY_SEND_QUEUED rows a run at most
// (includes/fn/stock_notify.php).
pg_stock_notify_send_waiting();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('stock_closed_announce');
try {
// The products of a stock location closed to sale, or opened, that the
// request had no time to announce (includes/fn/stock_locations_closed.php).
if (ECOMMERCE && pg_stock_closed_ready()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations_closed.php');
    pg_stock_closed_announce_waiting(pg_cron_time_left(20));
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('bundle_stock');
try {
// With stock locations: the bundles are counted again when the places the
// shop sells from are others than last time (includes/fn/bundles.php).
if (ECOMMERCE) {
    pg_bundle_refresh_due();
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('stock_web_places');
try {
// The channels and the stored pages, when those places are others than last
// time (includes/fn/stock_web.php).
if (ECOMMERCE) {
    pg_stock_web_places_due();
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('stock_hold_sweep');
try {
// Stock holds that ran out a day ago (includes/fn/stock_holds.php): they
// already count for nothing, the sweep keeps the table small.
pg_stock_hold_sweep_daily();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('waiting_keep_clear');
try {
// Walk-in queue numbers past their place's keep period (includes/fn/
// walk_in_queue_store.php): name, phone, e-mail and the link go, the figures
// stay. Once a day, a few seconds a tick until done.
$waiting_cleared = pg_waiting_keep_clear_daily();

if ($waiting_cleared > 0) {

    log_activity(lang(array('string' => 'general job cleared the personal data of {var:1} queue number(s) past their keep period', 'vars' => array(pg_format_number($waiting_cleared, 0)))), 'UNKNOWN');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('preorder_end');
try {
// Pre-orders whose date has come or whose stock is in end (includes/fn/
// preorder.php): the flag is cleared, the back order stays. Once an hour.
$preorders_ended = pg_preorder_end_hourly();

if ($preorders_ended > 0) {

    log_activity(lang(array('string' => 'general job ended the pre-order of {var:1} product(s)', 'vars' => array(pg_format_number($preorders_ended, 0)))), 'UNKNOWN');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('audiences');
try {
// Contact groups filled by rules (includes/fn/audiences.php): each dynamic
// group recomputed at most once an hour, the one waiting longest first, at
// most PG_AUDIENCE_TICK_SECONDS of this tick; a big group goes on from its
// cursor next tick. A site with no dynamic group pays one small read.
$audiences = pg_audience_job_run();

if (($audiences['added'] + $audiences['removed']) > 0) {

    log_activity(lang(array('string' => 'general job recomputed {var:1} contact group(s) filled by rules: {var:2} added, {var:3} removed', 'vars' => array(pg_format_number($audiences['groups'], 0), pg_format_number($audiences['added'], 0), pg_format_number($audiences['removed'], 0)))), 'UNKNOWN');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('base_move');
try {
// The shop's move to another base currency (includes/fn/base_move.php), a
// batch at a time within PG_BASE_MOVE_SECONDS of this tick until every part
// is through; one small read when no move is open. The ERP's records are
// moved too, so it does not ask for the shop.
if (function_exists('pg_base_move_run')) {

    pg_base_move_run(pg_cron_time_left(PG_BASE_MOVE_SECONDS));

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('order_currency_fill');
try {
// The charged currency and rate of the marketplace orders written before the
// columns (includes/fn/order_currency.php), a batch at a time within
// PG_ORDER_CURRENCY_FILL_SECONDS of this tick until they are through; then
// one small read of the marker.
if (ECOMMERCE && function_exists('pg_order_currency_fill_run')) {

    pg_order_currency_fill_run(pg_cron_time_left(PG_ORDER_CURRENCY_FILL_SECONDS));

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('eu_vat_rate_notice');
try {
// An update that changed a rate of the EU's VAT list (includes/fn/
// tax_eu_rates.php) is told to the administrators once; a run with the list
// as it was last seen is one settings read.
if (ECOMMERCE && function_exists('pg_eu_vat_rate_notice_run')) {

    pg_eu_vat_rate_notice_run();

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('automatic_mail_wait');
try {
// Automatic e-mails that wait for a campaign job switched off or not running:
// one bell line for the managers (includes/fn/automatic_mail_wait.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/automatic_mail_wait.php');

pg_automatic_mail_bell_run(time());

} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('customer_rhythm');
try {
// Customer rhythm (includes/fn/customer_rhythm_pass.php): each customer's
// row and the product summary worked out again from the orders once a day,
// at most PG_CUSTOMER_RHYTHM_TICK_SECONDS of this tick, going on from its
// place next tick. It announces nothing.
if (ECOMMERCE && function_exists('pg_customer_rhythm_job_run')) {

    pg_customer_rhythm_job_run(pg_cron_time_left(PG_CUSTOMER_RHYTHM_TICK_SECONDS));

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('lead_trim');
try {
// The visitor journey's keep period (includes/fn/lead_journey_view.php):
// visits, journey rows and browsers older than it go, a batch a table each
// tick; with nothing to trim it is three indexed deletes that find no row.
if (function_exists('pg_lead_trim_run')) {

    pg_lead_trim_run(time());

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('lead_score');
try {
// The visitor journey's scores (includes/fn/lead_score.php): contacts touched
// since the last pass scored again every PG_LEAD_SCORE_EVERY seconds, a batch
// within PG_LEAD_SCORE_TICK_SECONDS, never in the visitor's request.
if (function_exists('pg_lead_score_run')) {

    pg_lead_score_run(time(), pg_cron_time_left(PG_LEAD_SCORE_TICK_SECONDS));

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('customer_value');
try {
// Customer value summary (includes/fn/customer_values.php): rebuilt whole from
// the orders once a day, at most PG_CUSTOMER_VALUE_TICK_SECONDS of this tick,
// going on from its place next tick; one write when the walk is done.
if (ECOMMERCE && function_exists('pg_customer_value_job_run')) {

    pg_customer_value_job_run(pg_cron_time_left(PG_CUSTOMER_VALUE_TICK_SECONDS));

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('delivery_tower');
try {
// Delivery tower (includes/fn/delivery_tower_passes.php): the measured
// delivery times rebuilt once a night, and the problem pass once an hour
// that opens and closes the parcels' delivery problems; both inside
// PG_DELIVERY_TOWER_TICK_SECONDS of this tick, going on from their place
// next tick. A tick with nothing due reads two small config_text rows.
if (ECOMMERCE) {

    $delivery_tower = pg_delivery_tower_job_run(pg_cron_time_left(PG_DELIVERY_TOWER_TICK_SECONDS));

    if (!empty($delivery_tower['pass']['opened'])) {

        log_activity(lang(array('string' => 'general job found {var:1} new delivery problem(s)', 'vars' => array(pg_format_number($delivery_tower['pass']['opened'], 0)))), 'UNKNOWN');

    }

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('shipment_label_sweep');
try {
// Shipping label documents whose time is up (includes/fn/shipment_labels.php):
// 30 days after delivery or cancellation, 90 days after creation at the
// latest. Once a day; the rows stay with their orders.
$shipment_labels_removed = pg_shipment_label_sweep_daily();

if ($shipment_labels_removed > 0) {

    log_activity(lang(array('string' => 'general job removed {var:1} kept shipping label document(s)', 'vars' => array(pg_format_number($shipment_labels_removed, 0)))), 'UNKNOWN');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('shipment_label_auto');
try {
// Labels of paid orders, made by the carrier label services whose automatic
// label is switched on (includes/fn/shipment_label_auto.php); never in the
// checkout request. A failure is logged by the run itself.
if (ECOMMERCE) {

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_label_auto.php');

    $shipment_labels_auto = pg_shipment_label_auto_run();

    if ($shipment_labels_auto['created'] > 0) {

        log_activity(lang(array('string' => 'general job created {var:1} shipping label(s) for paid orders', 'vars' => array(pg_format_number($shipment_labels_auto['created'], 0)))), 'UNKNOWN');

    }

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('card_data_sweep');
try {
// Card data of processed orders (includes/fn/ecommerce.php): an order that
// left complete through any path loses its card number, and no security code
// stays stored. Once an hour; a tick between passes reads one small file.
$card_data_cleared = pg_order_card_data_sweep();

if ($card_data_cleared > 0) {

    log_activity(lang(array('string' => 'Card data was removed from {var:1} order(s).', 'vars' => array(pg_format_number($card_data_cleared, 0)))), 'UNKNOWN');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('reseal_daily');
try {
// Values still in an older sealed form (includes/fn/reseal.php) are sealed
// again in the authenticated form with the key unchanged: once a day, a few
// hundred at most, until a whole pass finds none that opens.
pg_reseal_daily();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('referral_pending');
try {
// Referral rewards whose try at completion found the referrer's rewards busy
// (includes/fn/referral.php): tried again, ten a tick; one small read while
// none waits.
if (ECOMMERCE) {
    pg_referral_pending_run(10);
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('order_abandoned');
try {
// If commerce is enabled and there is at least one enabled campaign profile
// that creates auto campaigns for abandoned orders, or a live flow that waits
// for one, then check if any orders have been abandoned.
//
// One run of the pass at a time: the general job is not locked against
// itself, and two ticks side by side (a tick running past the next minute, a
// second cron entry, a manager's run) read the same orders, none of which had
// a campaign yet, and each made one, so the customer got the mail twice. The
// lock is a row of its own in cron_runs (pg_cron_claim()); a tick that finds
// it held leaves the orders to the run that holds it. It expires on its own
// should a process be killed outright.
define('PG_ORDER_ABANDONED_LOCK', 'job_order_abandoned');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_left_flow.php');

$abandoned_flow = (ECOMMERCE and pg_cart_left_flow_waits());

$abandoned_profile = (
    ECOMMERCE
    and db_value(
        "SELECT id
        FROM email_campaign_profiles
        WHERE (enabled = '1') AND (action = 'order_abandoned')
        LIMIT 1"));

if (
    ($abandoned_profile or $abandoned_flow)
    and pg_cron_claim(PG_ORDER_ABANDONED_LOCK, 600)
) {

    // Given back at once below; the shutdown handler covers a run that ends
    // inside the pass. A second release changes nothing.
    register_shutdown_function('pg_cron_release', PG_ORDER_ABANDONED_LOCK);

    $six_hours_ago_timestamp = time() - 21600;

    $week_ago_timestamp = time() - 604800;

    // Get all incomplete orders that have a contact that are at least 6 hours old,
    // but not more than a week old, and where auto campaigns have not already
    // been added for it, and where the order has at least one enabled order item
    // that is not saved for later.
    // The week old check makes sure that we don't create a ton of campaigns for very old
    // orders the moment after an abandoned order profile is created.

    $orders = db_items(
        "SELECT
            orders.id,
            orders.contact_id,
            contacts.email_address AS contact_email_address,
            orders.order_date
        FROM orders
        LEFT JOIN contacts ON orders.contact_id = contacts.id
        WHERE
            (orders.status = 'incomplete')
            AND (orders.contact_id != '0')
            AND (orders.order_date <= '$six_hours_ago_timestamp')
            AND (orders.order_date >= '$week_ago_timestamp')
            AND (contacts.id IS NOT NULL)
            AND (contacts.email_address != '')
            AND NOT EXISTS (
                SELECT 1
                FROM email_campaigns
                WHERE email_campaigns.order_id = orders.id
                LIMIT 1)
            AND " . pg_abandoned_order_lines_sql(pg_order_item_active_sql()));

    // The carts of the week the flows were told of: read once for the pass.
    $abandoned_told = ($abandoned_flow and $orders)
        ? pg_cart_left_flow_told(pg_cart_left_flow_rows($week_ago_timestamp))
        : array();

    // A cart left by whoever had the contact's number before is not theirs.
    foreach (pg_contact_since_rows('orders', (array) $orders) as $order) {
        if ((int) $order['contact_id'] === 0) {
            continue;
        }

        // A flow is told of one cart a customer a week, each once.
        $abandoned_tell = ($abandoned_flow and !pg_cart_left_flow_held($abandoned_told, $order));

        if (!$abandoned_profile and !$abandoned_tell) {
            continue;
        }

        // If an order abandoned auto campaign has already been created in the last
        // week for this same customer (for a different order), then don't create
        // a campaign for this order, because we don't want to annoy the customer.
        // We check for both a matching contact id and email address, because
        // the customer might have created multiple orders without being logged in,
        // which would result in multiple contacts being created.
        if (
            db_value(
                "SELECT email_campaigns.id
                FROM email_campaigns
                LEFT JOIN email_recipients ON email_campaigns.id = email_recipients.email_campaign_id
                WHERE
                    (email_campaigns.action = 'order_abandoned')
                    AND (email_campaigns.created_timestamp >= '$week_ago_timestamp')
                    AND (email_campaigns.status != 'cancelled')
                    AND
                    (
                        (email_recipients.contact_id = '" . $order['contact_id'] . "')
                        OR (" . pg_email_address_sql('email_recipients.email_address', $order['contact_email_address']) . ")
                    )
                LIMIT 1")
        ) {
            continue;
        }

        // If this customer has completed a different order after this order,
        // was created, then don't create a campaign for this order,
        // because the other order that was completed was likely related/a duplicate
        // of this order, and we don't want to annoy the customer.
        if (pg_cart_left_ordered_since($order)) {
            continue;
        }

        // Only places the cart would take out as it opens: a trip called off,
        // over or sold out. Asked again next time, as a date can come back.
        if (pg_abandoned_order_places_lapsed((int) $order['id'])) {
            continue;
        }

        create_auto_email_campaigns(array(
            'action' => 'order_abandoned',
            'order_id' => $order['id'],
            'contact_id' => $order['contact_id']));

        if ($abandoned_tell) {
            pg_cart_left_flow_announce((int) $order['id'], time());
            $abandoned_told = pg_cart_left_flow_told(array($order), $abandoned_told);
        }

    }

    pg_cron_release(PG_ORDER_ABANDONED_LOCK);

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}


pg_job_part('offline_payment_cancel');
try {
// Bank transfer orders nobody paid for. An offline order is complete the
// moment it is placed, so without this the ones that never get paid sit in
// the list until somebody deletes them by hand. The setting gives the number
// of days to wait; 0 turns the sweep off, and so does a schema that has not
// been upgraded to carry paid_at.
//
// Two kinds of order are left alone: those that already carry an ERP invoice,
// because cancelling them would leave a document with no order behind it and
// the accountant decides those, and those that have shipped, because a
// dispatched parcel means the operator saw the money somewhere this software
// did not. The query leaves them out because the admin flag passed to
// process_order_cancellation() bypasses its own shipment guard.
//
// Idempotent: a cancelled order leaves the WHERE clause, and
// process_order_cancellation() refuses an order that is already cancelled, so
// two runs that overlap do no harm. The batch is capped so one tick of the
// job never spends its whole budget here; the rest is picked up next time.
//
// After the job stood still for more than a day the sweep waits another day,
// so the team can enter the transfers that came in meanwhile
// (includes/fn/transfer_cancel_wait.php).
//
// An order placed before the store's first recorded payment is never touched:
// its paid_at 0 means not known. The limit is looked for whatever the setting
// says, so it is the same whenever the sweep is turned on.

require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_cancel_wait.php');

$cancel_limit = (ECOMMERCE and pg_schema_has('orders', 'paid_at')) ? pg_transfer_cancel_limit_find(time()) : 0;

if (
    ECOMMERCE
    and defined('ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS')
    and (ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS > 0)
    and ($cancel_limit > 0)
    and pg_transfer_cancel_may_run(time())
) {

    $cancel_days = (int) ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS;

    $cancel_before_timestamp = time() - ($cancel_days * 86400);

    // An order put on the customer's account (ERP, 10.60) is an offline
    // payment too, but no transfer is coming: it is paid by the account's
    // due date, once it is invoiced. It is never cancelled here. A shipped
    // order is left out by the query, so it never takes a place in the batch,
    // and so is a cash-on-delivery order: it expects no transfer. A restored
    // order counts its days from the restore, and a booking's deposit is paid
    // on arrival. An order invoiced outside Pinegrap has an invoice, as one
    // invoiced here does.
    $cancel_facts = array('restores' => pg_audit_ready(), 'bookings' => pg_booking_deposit_ready(), 'tickets' => pg_event_tickets_ready(), 'checkins' => pg_event_ticket_checkins_ready(), 'outside' => pg_schema_has('orders', 'erp_invoiced_outside'), 'limit' => $cancel_limit);
    $unpaid_orders = db_items(pg_offline_payment_cancel_sql($cancel_before_timestamp, pg_schema_has('orders', 'erp_on_account'), 50, pg_cod_event_on(), $cancel_facts));

    // Built again for the buyer's e-mail, in the order's language.
    $cancel_reason = function () use ($cancel_days) {
        return lang(array('string' => 'Cancelled automatically: bank transfer not received within {var:1} days.', 'vars' => array($cancel_days)));
    };

    foreach ((array) $unpaid_orders as $unpaid_order) {

        // The orders before it took their time (each cancellation mails the
        // customer): one paid, shipped or invoiced meanwhile is left alone.
        if (!pg_transfer_cancel_may_touch($unpaid_order['order_date'], $cancel_limit)
            || !db_item(pg_offline_payment_cancel_sql($cancel_before_timestamp, pg_schema_has('orders', 'erp_on_account'), 1, pg_cod_event_on(), array('order_id' => (int) $unpaid_order['id']) + $cancel_facts))) {
            continue;
        }

        // Admin context so the cancellation is logged as the shop's decision,
        // no user because nobody clicked, and no refund attempt because no
        // money was ever taken.
        $response = process_order_cancellation($unpaid_order['id'], $cancel_reason, true, 0, false);

        // The next run finds it again.
        if (($response['status'] ?? '') === 'busy') {
            log_activity(lang(array('string' => 'Order #{var:1} was not cancelled: {var:2}', 'vars' => array($unpaid_order['order_number'], $response['message']))), 'UNKNOWN');
        }

        if (($response['status'] ?? '') != 'success') {
            continue;
        }

        log_activity(lang(array('string' => 'general job cancelled unpaid bank transfer order #{var:1} after {var:2} day(s)', 'vars' => array($unpaid_order['order_number'], $cancel_days))), 'UNKNOWN');

    }

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('unpublish_events');
try {
// Check to see if there are any old calendar events that need to be unpublished,
// so that they do not appear on the calendar anymore or in the search.

unpublish_events();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

function unpublish_events() {

    // If calendars is disabled in the site settings, then abort.
    if (!CALENDARS) {
        return;
    }

    // Get the last time that this check was run so we can determine if we do it now.
    // We only unpublish events once per day even though the general job
    // might run more often, like once every 5 minutes, so that the cron job
    // do not cause unnecessary load on the server.

    $unpublish_event_timestamp = db_value("SELECT unpublish_event_timestamp FROM config");

    $current_timestamp = time();

    // If we have already performed this check in the last day, then abort.
    if ($unpublish_event_timestamp > ($current_timestamp - 86400)) {
        return;
    }

    // Get all events that are currently published and that might need to be unpublished.
    $events = db_items(
        "SELECT id
        FROM calendar_events
        WHERE
            (published = '1')
            AND (unpublish_days != '0')");

    foreach ($events as $event) {

        $event = get_calendar_event($event['id'], 0);

        // If the event is a recurring event, then get info for the last recurrence.
        // because we need to figure out if the last recurrence is old enough.
        if ($event['recurrence']) {
            $event = get_calendar_event($event['id'], $event['total_recurrence_number']);
        }

        // Calculate when the event should be allowed to be unpublished.
        // Counted in calendar days: a clock change in between keeps the hour.
        $unpublish_timestamp = strtotime($event['end_date_and_time'] . ' +' . (int) $event['unpublish_days'] . ' days');

        // If the event is old enough, then unpublish it.
        if ($current_timestamp >= $unpublish_timestamp) {

            db(
                "UPDATE calendar_events
                SET
                    published = '0',
                    last_modified_user_id = '" . USER_ID . "',
                    last_modified_timestamp = UNIX_TIMESTAMP()
                WHERE id = '" . $event['id'] . "'");

            log_activity(lang(array('string' => '{var:1} ({var:2}) was unpublished by general job because event was old', 'vars' => array(lang('calendar event'), $event['name']))));

            // Calendar and event pages kept by the page cache drop it too.
            if (function_exists('pg_page_cache_mark_dirty')) {
                pg_page_cache_mark_dirty();
            }

        }

    }

    // Remember that we just checked if events needed to be unpublished,
    // so that we don't check again for 24 hours.
    db("UPDATE config SET unpublish_event_timestamp = UNIX_TIMESTAMP()");
}

pg_job_part('mailchimp');
try {
// If MailChimp and commerce is enabled, then sync product groups, products, and orders with
// MailChimp.
if (MAILCHIMP and ECOMMERCE) {
    require_once(dirname(__FILE__) . '/mailchimp.php');
    mailchimp_sync();
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('api_maintenance');
try {
// API housekeeping: age out the request log, the rate buckets and the stored
// idempotent answers. Throttled to once a day inside the function, so running
// it on every tick costs one small SELECT.
require_once(dirname(__FILE__) . '/includes/api/maintenance.php');
api_maintenance_purge();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('visitor_cleanup');
try {
// Visitor records past the retention period of the SEO settings
// (includes/fn/visitor_retention.php): each day added up into the daily
// summary, then its rows removed a chunk at a time, then the IP address
// taken out of the visits older than its own, shorter period
// (includes/fn/visitor_ip.php). Once an hour when the table is down to its
// period, every tick while rows are still waiting; a look that finds nothing
// to do is one config read and one file read.
//
// The budget keeps a table of millions from holding up the rest of this tick:
// the backlog of a large site goes over the next ticks, a few hundred
// thousand rows each.
if (pg_visitor_cleanup_due()) {

    $visitor_cleanup = pg_visitor_cleanup_run(15);

    if ($visitor_cleanup['deleted'] > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} visitor record(s) older than {var:2} days',
            'vars'   => array(pg_format_number($visitor_cleanup['deleted'], 0), $visitor_cleanup['days']),
        )), 'UNKNOWN');
    }

    if ($visitor_cleanup['ip_cleared'] > 0) {
        log_activity(lang(array(
            'string' => 'general job took the IP address out of {var:1} visitor record(s) older than {var:2} days',
            'vars'   => array(pg_format_number($visitor_cleanup['ip_cleared'], 0), $visitor_cleanup['ip_days']),
        )), 'UNKNOWN');
    }

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('image_derivative_sweep');
try {
// Image derivatives (includes/image_engine.php) of files that were deleted
// or have changed since, and a cache the purge set aside
// (pg_image_derivative_sweep_run()): once a day, ten seconds a tick until
// the pass is through. A tick with nothing due reads one small file.
if (pg_image_derivative_sweep_due(pg_image_derivative_directory())) {

    $image_sweep = pg_image_derivative_sweep_run(pg_image_derivative_directory(), 10);

    if ($image_sweep['files'] > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} image derivative file(s) of deleted or changed files ({var:2})',
            'vars'   => array(pg_format_number($image_sweep['files'], 0), convert_bytes_to_string($image_sweep['bytes'], 1)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('image_vary_test');
try {
// WebP at a picture's own address behind a CDN or proxy
// (includes/fn/image_vary_check.php): the token-free self-test through the
// site's own address, once after the switch or the confirmation changes,
// then daily while the switch is on, confirmed or not. It sets the
// confirmation only when both copies come back out of the edge's cache,
// takes it back when they do not, and sends the original when the edge keeps
// even private answers. A tick with nothing due reads one small file.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_vary_check.php');
pg_image_vary_test_daily();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('file_move');
try {
// Uploaded files to the object store (includes/fn/file_storage.php): while
// the switch is on, the newest local files first, twenty files or twenty
// seconds a tick, each checked by its size in the store before its bytes
// leave the disk. A file that fails three passes stays local and is named in
// the Site Log. "Bring back" on the Storage card turns the walk round: the
// stored files are fetched home the same way. Off or paused, this is one
// settings read.
$file_move = pg_file_move_run(20, 20);

if ($file_move['moved'] > 0) {
    $file_move_vars = array(pg_format_number($file_move['moved'], 0), convert_bytes_to_string($file_move['bytes'], 1));

    log_activity(($file_move['direction'] === 'back')
        ? lang(array('string' => 'general job brought {var:1} file(s) back from the object store ({var:2})', 'vars' => $file_move_vars))
        : lang(array('string' => 'general job moved {var:1} file(s) to the object store ({var:2})', 'vars' => $file_move_vars)), 'UNKNOWN');
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('file_storage_reconcile');
try {
// A stored file whose name has bytes on the disk again was replaced: its
// row goes back to local and the pass above sends the new bytes later
// (pg_file_storage_reconcile_run(), 500 rows a tick). Once a day the objects
// no row names any more go: every delete door removes only the row
// (pg_file_storage_orphan_sweep()).
pg_file_storage_reconcile_run(500);

$file_orphans = pg_file_storage_orphan_sweep();

if ($file_orphans > 0) {
    log_activity(lang(array(
        'string' => 'general job deleted {var:1} object(s) of deleted or replaced files from the object store',
        'vars'   => array(pg_format_number($file_orphans, 0)),
    )), 'UNKNOWN');
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('file_cache_sweep');
try {
// Copies of stored files fetched for readers that need a path
// (pg_file_local_copy()): once an hour, those unused for a week and then the
// least recently used above 1 GB go.
pg_file_cache_sweep();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('workspace_old_previews');
try {
// Workspace previews used to be drawn into data/temp/workspace_previews;
// they come from the image derivative cache now (ws_file_preview()). What an
// earlier version left there goes, a few hundred files a tick.
$ws_old_previews = PG_FUNCTIONS_DIR . '/data/temp/workspace_previews';

if (is_dir($ws_old_previews)) {

    foreach (array_slice((array) @glob($ws_old_previews . '/*'), 0, 500) as $ws_old_preview) {
        if (is_file($ws_old_preview)) {
            @unlink($ws_old_preview);
        }
    }

    @rmdir($ws_old_previews);
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('image_thumbs');
try {
// The 320 px WebP copies panel lists draw their thumbnails from
// (pg_image_panel_thumb_url()), newest files first, five seconds a tick,
// while the server writes WebP and it is offered; once through, a new pass
// after a day.
$image_thumbs_directory = pg_image_derivative_directory();

if (($image_thumbs_directory !== '') && pg_image_warmup_due(pg_image_warmup_state($image_thumbs_directory, 'thumbs'), time())) {

    $image_thumbs_formats = pg_image_delivery_formats();

    if (!empty($image_thumbs_formats['webp'])) {

        $image_thumbs = pg_image_warmup_run($image_thumbs_directory, 5, null, null, null, 'thumbs');

        if ($image_thumbs['made'] > 0) {
            log_activity(lang(array(
                'string' => 'general job made {var:1} panel thumbnails ahead of the File Manager',
                'vars'   => array(pg_format_number($image_thumbs['made'], 0)),
            )), 'UNKNOWN');
        }
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('image_warmup');
try {
// WebP copies of JPEG and PNG files served at their own address, made ahead
// of the first visitor (pg_image_warmup_run()): largest first, ten seconds a
// tick, while the setting is on and the server writes WebP; once through, a
// new pass after a day. A tick with nothing due reads one small file.
if (pg_image_warmup_wanted(pg_image_derivative_formats_bits())) {

    $image_warmup_directory = pg_image_derivative_directory();

    if (($image_warmup_directory !== '') && pg_image_warmup_due(pg_image_warmup_state($image_warmup_directory), time())) {

        $image_delivery_formats = pg_image_delivery_formats();

        if (!empty($image_delivery_formats['webp'])) {

            $image_warmup = pg_image_warmup_run($image_warmup_directory, 10);

            if ($image_warmup['made'] > 0) {
                log_activity(lang(array(
                    'string' => 'general job made {var:1} WebP image copies ahead of visitors',
                    'vars'   => array(pg_format_number($image_warmup['made'], 0)),
                )), 'UNKNOWN');
            }
        }
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('page_cache_sweep');
try {
// The page cache (includes/fn/page_cache.php): the folders of old
// generations and of a purge, and copies past twice their lifetime; at most
// every ten minutes, ten seconds a tick. With nothing to do it reads one small
// file.
if (function_exists('pg_page_cache_sweep_run')) {

    $page_cache_sweep = pg_page_cache_sweep_run(10);

    if ($page_cache_sweep['files'] > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} page cache file(s)',
            'vars'   => array(pg_format_number($page_cache_sweep['files'], 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('page_schedule');
try {
// Scheduled pages (includes/fn/page_schedule.php): a draft whose publish time
// has come goes on the site, a page whose time to come off has come goes back
// to the drafts, and the time is cleared. Every tick, so a page goes live
// within one tick of its time; with nothing due it is two indexed reads.
if (function_exists('pg_page_schedule_run')) {

    $page_schedule = pg_page_schedule_run();

    foreach ($page_schedule['published'] as $page_schedule_name) {
        log_activity(lang(array('string' => 'page ({var:1}) was published at its scheduled time', 'vars' => array($page_schedule_name))), 'UNKNOWN');
    }

    foreach ($page_schedule['unpublished'] as $page_schedule_name) {
        log_activity(lang(array('string' => 'page ({var:1}) was taken off the site at its scheduled time', 'vars' => array($page_schedule_name))), 'UNKNOWN');
    }

    foreach ($page_schedule['held'] as $page_schedule_name) {
        log_activity(lang(array('string' => 'page ({var:1}) waits for approval on a prototype link, so it stayed a draft at its scheduled time', 'vars' => array($page_schedule_name))), 'UNKNOWN');
    }

    // A sentence that names the page: what holds it, or that its folder is
    // gone and where it went.
    foreach ($page_schedule['kept'] as $page_schedule_reason) {
        log_activity($page_schedule_reason, 'UNKNOWN');
    }

    foreach ($page_schedule['home'] as $page_schedule_name) {
        log_activity(lang(array('string' => 'page ({var:1}) is the home page, so it stayed on the site at its scheduled time', 'vars' => array($page_schedule_name))), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('record_live');
try {
// Records a list or a record page holds to a date field compared with now
// (includes/fn/record_live_time.php): one whose moment has passed since the
// last tick went on the site or came off it without a save, so the pages the
// page cache keeps and the kept sitemap.xml are made old, and the Fediverse
// outbox below compares what is published in this same tick.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_live_time.php');

if (pg_record_live_run() && (pg_config_text('ap_settings') !== '')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

    pg_ap_heard('form.live');
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('page_bundles');
try {
// Release bundles (includes/fn/page_bundles.php): a scheduled bundle whose
// time has come is published once, in the name of the person who set the
// time; one that cannot go out whole goes back to open and its people get a
// bell line. A publish that died part-way (a fatal error, a timeout) is
// finished first, as the failure it was, when the bundle's lock is free.
// With nothing due or stuck it is two small reads.
if (function_exists('pg_page_bundle_job_run')) {

    $page_bundles_due = pg_page_bundle_job_run();

    foreach ($page_bundles_due['published'] as $page_bundle_name) {
        log_activity(lang(array('string' => 'release bundle ({var:1}) was published at its scheduled time', 'vars' => array($page_bundle_name))), 'UNKNOWN');
    }

    foreach ($page_bundles_due['held'] as $page_bundle_name) {
        log_activity(lang(array('string' => 'release bundle ({var:1}) was not published at its scheduled time', 'vars' => array($page_bundle_name))), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('imports');
try {
// Content imports (includes/fn/importers.php, loaded only here and on
// import.php): a running import is worked for a short budget every tick, so
// it carries on with the screen closed, and what imports finished more than
// 30 days ago made can no longer be undone. With no import it is one read of
// a small table.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

$import_tick = pg_import_job_tick(pg_cron_time_left(20));

if ($import_tick['swept'] > 0) {
    log_activity(lang(array(
        'string' => 'general job ended the undo of {var:1} imported item(s) older than 30 days',
        'vars'   => array(pg_format_number($import_tick['swept'], 0)),
    )), 'UNKNOWN');
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('supplier_feeds');
try {
// Supplier feeds (includes/fn/supplier_feed_sync.php, loaded only here): the
// feeds whose pull is running or due are worked for a short budget every
// tick, a feed's place in its file kept between ticks, under one lock per
// feed. With no feed it is a few reads of small tables.
if (ECOMMERCE && pg_schema_has('supplier_feeds')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_sync.php');
    pg_supplier_feed_job_tick(pg_cron_time_left(20));
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('legacy_to_designer');
try {
// The bulk move to the visual designer (includes/fn/legacy_to_designer_run.php):
// a move started on its screen is worked for a short budget every tick, so it
// carries on with the screen closed. With none it is one missing file, and the
// converters are not loaded (the path is pg_ltd_state_path()'s).
if (is_file(PG_FUNCTIONS_DIR . '/data/temp/legacy_to_designer.json')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
    pg_ltd_job_tick(pg_cron_time_left(20));
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('legacy_to_bootstrap');
try {
// Pages moving to a Legacy design's trial design or back
// (includes/fn/legacy_bootstrap_move.php), worked the same way; with none it
// is one missing file.
if (is_file(PG_FUNCTIONS_DIR . '/data/temp/legacy_to_bootstrap.json')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_bootstrap_move.php');
    pg_lbs_move_job_tick(pg_cron_time_left(20));
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('page_revisions');
try {
// Page revisions (includes/fn/page_revisions.php): once a day the rows of
// deleted pages go, and every page holding more revisions than the count rule
// keeps is trimmed by the age rule. A tick with nothing due reads one small
// file.
if (function_exists('pg_page_revisions_sweep_due') && pg_page_revisions_sweep_due()) {

    $revision_sweep = pg_page_revisions_sweep();

    if (($revision_sweep['orphans'] + $revision_sweep['trimmed']) > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} page revision(s): {var:2} of deleted pages, {var:3} past the retention period',
            'vars'   => array(
                pg_format_number($revision_sweep['orphans'] + $revision_sweep['trimmed'], 0),
                pg_format_number($revision_sweep['orphans'], 0),
                pg_format_number($revision_sweep['trimmed'], 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('record_revisions');
try {
// Collection item revisions (includes/fn/record_revisions.php): once a day
// the rows of deleted items and forms go, and every item holding more
// revisions than the count rule keeps is trimmed by the age rule. A tick
// with nothing due reads one small file.
if (function_exists('pg_record_revisions_sweep_due') && pg_record_revisions_sweep_due()) {

    $record_revision_sweep = pg_record_revisions_sweep();

    if (($record_revision_sweep['orphans'] + $record_revision_sweep['trimmed']) > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} item revision(s): {var:2} of deleted items, {var:3} past the retention period',
            'vars'   => array(
                pg_format_number($record_revision_sweep['orphans'] + $record_revision_sweep['trimmed'], 0),
                pg_format_number($record_revision_sweep['orphans'], 0),
                pg_format_number($record_revision_sweep['trimmed'], 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('ca_bundle_probe');
try {
// The CA store (includes/fn/update.php): once a day the server's own
// certificate store is probed with one short request, so that outbound
// connections move to the bundled data/cacert.pem when that store fails and
// back when it heals. With the CURL_CA_BUNDLE override set nothing runs.
if (function_exists('pg_ca_bundle_probe_daily')) {
    pg_ca_bundle_probe_daily();
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('problem_report');
try {
// The problem report (includes/fn/problem_report_send.php): once a day, while
// Site Settings › Updates and maintenance › Problem report is not Off, the
// report goes to Kodpen; a failed send is tried on the next day's pass, a
// wait Kodpen asks for is kept. Never in hosted or demo mode. A tick with
// nothing due reads one small file.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report_send.php');

pg_problem_report_daily();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('drawing_3d');
try {
// The 3D drawings (includes/fn/drawing_3d.php): once a day the site asks the
// Kodpen API whether its licence includes them, and kept drawings past two
// days are deleted. Never on a demo site or without a licence key. A tick
// with nothing due reads one small file.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d.php');

pg_drawing_3d_daily();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('not_found_log');
try {
// The 404 log (includes/fn/not_found_log.php): once a day the addresses not
// asked for in 90 days go, then the row cap. A tick with nothing due reads
// one small file.
if (function_exists('pg_not_found_log_sweep_due') && pg_not_found_log_sweep_due()) {

    $not_found_removed = pg_not_found_log_sweep();

    if ($not_found_removed > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} address(es) from the 404 log',
            'vars'   => array(pg_format_number($not_found_removed, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('auto_dialog_counts');
try {
// The pop-up counts (includes/fn/auto_dialog_counts.php): once a day the
// days older than the retention period go.
if (function_exists('pg_auto_dialog_count_sweep_due') && pg_auto_dialog_count_sweep_due()) {

    $auto_dialog_count_removed = pg_auto_dialog_count_sweep();

    if ($auto_dialog_count_removed > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} row(s) from the pop-up counts',
            'vars'   => array(pg_format_number($auto_dialog_count_removed, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('share_cards');
try {
// Share cards (includes/fn/share_card.php): once a day the cards and the
// titles kept for them that nobody asked for or printed in 30 days go. A
// tick with nothing due reads one file's time.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/share_card.php');

if (pg_share_card_sweep_due(pg_share_card_directory(), time())) {

    $share_card_removed = pg_share_card_sweep_daily();

    if ($share_card_removed > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} share card file(s) not asked for in 30 days',
            'vars'   => array(pg_format_number($share_card_removed, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('site_search_sweep');
try {
// The site search rollup (includes/fn/site_search_stats.php): once a day the
// days older than the retention period go.
if (function_exists('pg_site_search_sweep_due') && pg_site_search_sweep_due()) {

    $site_search_removed = pg_site_search_sweep();

    if ($site_search_removed > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} row(s) from the site search statistics',
            'vars'   => array(pg_format_number($site_search_removed, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('page_vitals_sweep');
try {
// The page speed rollup (includes/fn/page_vitals.php): once a day the days
// older than the retention period go.
if (function_exists('pg_vitals_sweep_due') && pg_vitals_sweep_due()) {

    $page_vitals_removed = pg_vitals_sweep();

    if ($page_vitals_removed > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} row(s) from the page speed statistics',
            'vars'   => array(pg_format_number($page_vitals_removed, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('page_clicks_sweep');
try {
// The clicks and scroll rollup (includes/fn/page_clicks.php): once a day
// the days older than the retention period go.
if (function_exists('pg_page_clicks_sweep_due') && pg_page_clicks_sweep_due()) {

    $page_clicks_removed = pg_page_clicks_sweep();

    if ($page_clicks_removed > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} row(s) from the click statistics',
            'vars'   => array(pg_format_number($page_clicks_removed, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('content_review_sweep');
try {
// Content review (includes/fn/content_review.php): once a day the rows of
// pages and records that are gone go, and an item whose person may no
// longer edit it becomes nobody's.
if (function_exists('pg_content_review_sweep_due') && pg_content_review_sweep_due()) {

    $content_review_swept = pg_content_review_sweep();

    if (($content_review_swept['removed'] + $content_review_swept['released']) > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} content review row(s) of items that are gone and cleared {var:2} person(s)',
            'vars'   => array(pg_format_number($content_review_swept['removed'], 0), pg_format_number($content_review_swept['released'], 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('content_review_announce');
try {
// Content review: content.review_due once per item whose review date has
// passed, claimed row by row so two runs never announce an item twice.
if (function_exists('pg_content_review_announce_due')) {
    pg_content_review_announce_due();
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('ai_fetch_sweep');
try {
// The AI fetch rollup (includes/fn/ai_visibility.php): once a day the days
// older than the retention period go.
if (function_exists('pg_ai_fetch_sweep_due') && pg_ai_fetch_sweep_due()) {

    $ai_fetch_removed = pg_ai_fetch_sweep();

    if ($ai_fetch_removed > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} row(s) from the AI fetch statistics',
            'vars'   => array(pg_format_number($ai_fetch_removed, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('file_versions_sweep');
try {
// Image versions (includes/fn/image_editor.php): once a day the versions of
// files deleted where no direct call took them along. A tick with nothing
// due reads one small file.
pg_picture_load();

if (pg_file_versions_sweep_due()) {

    $file_versions_removed = pg_file_versions_sweep();

    if ($file_versions_removed > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} image version(s) of deleted files',
            'vars'   => array(pg_format_number($file_versions_removed, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('privacy_retention');
try {
// The audit trail past the years of the Security screen and the consent
// log's history past three years (includes/fn/privacy_retention.php): once a
// day, five seconds a tick until the pass is through. A tick with nothing
// due reads one small file.
if (pg_privacy_retention_due()) {

    $privacy_retention = pg_privacy_retention_run(5);

    if (($privacy_retention['audit'] + $privacy_retention['consent']) > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} audit trail line(s) and {var:2} consent log line(s) past their retention period',
            'vars'   => array(pg_format_number($privacy_retention['audit'], 0), pg_format_number($privacy_retention['consent'], 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('privacy_rules');
try {
// The retention rules of Contacts › Privacy centre
// (includes/fn/privacy_retention.php): each rule switched on and approved
// after its dry run goes through its rows at night, at the interval the shop
// picked, five seconds a tick; a finished pass writes its own audit line.
if (pg_privacy_rules_due()) {

    $privacy_rules = pg_privacy_rules_run(5);
    $privacy_rules_changed = 0;

    foreach ($privacy_rules as $privacy_rule_counts) {
        // A rule that counts by kind writes its own line when its pass is through.
        $privacy_rules_changed += empty($privacy_rule_counts['kinds']) ? (int) $privacy_rule_counts['changed'] : 0;
    }

    if ($privacy_rules_changed > 0) {
        log_activity(lang(array(
            'string' => 'general job applied the retention rules to {var:1} record(s)',
            'vars'   => array(pg_format_number($privacy_rules_changed, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('privacy_requests');
try {
// The Privacy centre's request box (includes/fn/privacy_requests.php):
// requests never proven are swept after 7 days, open ones are reminded of
// at 7 and 2 days left, each once, and an answer's export file is deleted
// once its download link has ended. Nothing on a site without the table.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');

if (pg_privacy_requests_ready()) {

    $privacy_requests_swept = pg_privacy_requests_sweep();
    pg_privacy_requests_remind();

    // The export file of an information answer goes when its link ends.
    pg_privacy_link_sweep();

    if ($privacy_requests_swept > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} privacy request(s) whose address was never proven',
            'vars'   => array(pg_format_number($privacy_requests_swept, 0)),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('record_import');
try {
// The previews and restore files of records corrected from a file
// (includes/fn/record_import.php): a preview nobody confirmed goes after a
// day, a restore file after a week.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import.php');
pg_record_import_sweep();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('list_imports');
try {
// What the imports of a list keep of one that was cut off
// (includes/fn/list_import_run.php): it goes a week after its last row.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run.php');
pg_list_run_sweep();
// Files that wait between two steps of an import, and the marks of erased
// addresses beside them (includes/fn/import_erased_marks.php): a day.
pg_import_waiting_sweep();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('subscription_runs');
try {
// The runs of a skip or a change for every subscription of a product
// (includes/fn/subscription_bulk.php): 30 days after their last line.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_bulk.php');
pg_subscription_bulk_sweep();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('booking_retention');
try {
// Cancelled appointment bookings past 400 days since their last change
// (includes/fn/booking_retention.php): once a day, five seconds a tick until
// the pass is through. Nothing to do on a site without the booking tables; a
// tick with nothing due reads one small file.
if (pg_booking_retention_due()) {

    $booking_retention = pg_booking_retention_run(5);

    if ($booking_retention['removed'] > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} cancelled booking(s) older than {var:2} days',
            'vars'   => array(pg_format_number($booking_retention['removed'], 0), pg_booking_retention_limits()['days']),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('offer_prices_look');
try {
// An offer switched on or off since the last tick, or one whose uses ran
// out (includes/fn/offer_prices_look.php): the price history, Google Merchant
// Center, the product feeds and the stored pages are told now, not at their
// own hourly or daily turn. Before the history's pass, which then runs in
// this same tick.
if (ECOMMERCE) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/offer_prices_look.php');

    pg_offer_prices_look_run(time());
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('price_history_offers');
try {
// The price visitors are shown under the offers, into the product price
// history (pg_price_history_offer_pass_run()): once an hour, ten seconds a
// tick until the pass is through. A tick with nothing due reads one small
// file; a shop with no offer running reads its offers once an hour.
if (pg_price_history_offer_pass_due()) {
    pg_price_history_offer_pass_run(PG_PRICE_HISTORY_OFFER_BUDGET);
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('marketplace_pricing_requeue');
try {
// A marketplace account whose price rules changed, or whose prices were sent
// with another tax than the shop charges now, gets its listings queued
// again, a batch a statement, five seconds a tick until it is through
// (includes/fn/marketplace_pricing_settings.php). A tick with nothing owed
// reads two small files, the accounts and the store country's tax rate.
if (ECOMMERCE) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');

    mp_pricing_requeue_tax_check();

    if (mp_pricing_requeue_due()) {
        mp_pricing_requeue_run(MP_PRICING_REQUEUE_BUDGET);
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('price_history_trim');
try {
// Product price history rows older than thirteen months
// (pg_price_history_trim_run()): once a day, five seconds a tick until the
// pass is through. Each product and channel keeps the newest row before that
// point and the newest row a writer wrote. A tick with nothing due reads one
// small file.
if (pg_price_history_trim_due()) {

    $price_history_trim = pg_price_history_trim_run(PG_PRICE_HISTORY_TRIM_BUDGET);

    if ($price_history_trim['removed'] > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} product price history row(s) older than {var:2} days',
            'vars'   => array(pg_format_number($price_history_trim['removed'], 0), PG_PRICE_HISTORY_KEEP_DAYS),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('product_form_uploads');
try {
// The uploaded files of carts that never became an order, 30 days after the
// cart's last touch (pg_pfu_sweep_run()); an order's files are never swept.
// Once a day, five seconds a tick until the pass is through. A tick with
// nothing due reads one small file.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

if (pg_pfu_sweep_due()) {

    $pfu_sweep = pg_pfu_sweep_run(PG_PFU_SWEEP_BUDGET);

    if ($pfu_sweep['files'] > 0) {
        log_activity(lang(array(
            'string' => 'general job removed {var:1} uploaded file(s) of {var:2} cart(s) left unordered for {var:3} days',
            'vars'   => array(pg_format_number($pfu_sweep['files'], 0), pg_format_number($pfu_sweep['carts'], 0), PG_PFU_SWEEP_DAYS),
        )), 'UNKNOWN');
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('visitor_move');
try {
// A visitors table still on MyISAM is moved to InnoDB once the cleanup has
// brought it down to its period: an InnoDB copy built next to it a chunk at a
// time, put in its place with one RENAME (pg_visitor_move_run()). Not in a
// tick whose cleanup still has rows waiting, which keeps the tick short. A
// tick with nothing under way reads one file; the look itself, a handful of
// small reads, comes once an hour (once a day when the table is not on
// MyISAM).
if (pg_visitor_move_due() && (!isset($visitor_cleanup) || ($visitor_cleanup['state'] !== 'more'))) {

    $visitor_move = pg_visitor_move_run(15);

    if ($visitor_move['text'] !== '') {
        log_activity($visitor_move['text'], 'UNKNOWN');
    }

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('visitor_partitions');
try {
// A visitors table split into months gets the coming months ahead of time
// (pg_visitor_partition_open_run()), so the visits of a new month never land
// in the partition for later visits. Once a day; a look is one read of the
// table's partitions, and opening a month a moment.
if (pg_visitor_partition_due()) {

    $visitor_months = pg_visitor_partition_open_run();

    if ($visitor_months['text'] !== '') {
        log_activity($visitor_months['text'], 'UNKNOWN');
    }

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('finish');
try {
// Scheduled-task health: record that this job finished. See pg_cron_ran().
pg_cron_ran('job');
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('webhooks');
try {
// Webhook deliveries, when the operator has switched them on.
//
// Run here rather than through the dispatcher below: that hands out one job per
// tick, so an event would wait its turn behind every other due job in its lane,
// and a notification that arrives late is most of the way to one that did not
// arrive.
// The cost when nothing is queued is one indexed read, which is why it can
// afford a turn on every tick.
//
// The time budget is deliberately small. This is the general job; a receiver
// that has stopped answering must not be allowed to spend the whole tick here.
if (pg_cron_job_is_enabled('api_webhook_job')) {

    require_once(dirname(__FILE__) . '/includes/api/outbound/webhooks.php');

    api_webhook_dispatch(15);

    pg_cron_ran('api_webhook_job');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('refund_attempts');
try {
// Refunds whose answer from the payment service was lost: the service is asked
// what became of them, a few every quarter of an hour. Before the parts below,
// which read the refunds that are booked. One indexed count when none waits.
if (pg_schema_has('order_refund_attempts')) {

    require_once(dirname(__FILE__) . '/includes/fn/order_refund_attempts.php');

    pg_refund_attempts_run(time());

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('storefront_payments');
try {
// Orders of the storefront API whose shopper went to iyzico's own page and has
// not come back: iyzico sends no message for such a payment, so it is asked.
// Such an order has no checkout page. One query when none waits.
if (pg_schema_has('iyzipay_3ds_state') && pg_schema_has('orders', 'checkout_page_id') && pg_schema_has('config_text')) {

    $storefront_payments = db_items("SELECT iyzipay_3ds_state.id, iyzipay_3ds_state.order_id, iyzipay_3ds_state.conversation_id, orders.transaction_id,
            TIMESTAMPDIFF(SECOND, iyzipay_3ds_state.created_at, NOW()) AS age
        FROM iyzipay_3ds_state
        JOIN orders ON orders.id = iyzipay_3ds_state.order_id
        WHERE ((iyzipay_3ds_state.payment_id IS NULL) OR (iyzipay_3ds_state.payment_id = ''))
            AND (orders.status = 'incomplete')
            AND (orders.checkout_page_id = 0)
            AND (orders.transaction_id LIKE 'iyzico-page-%')
        ORDER BY iyzipay_3ds_state.id DESC LIMIT 1000");

    if (is_array($storefront_payments) && $storefront_payments) {

        require_once(dirname(__FILE__) . '/includes/fn/storefront_payment_unattended.php');

        // The completion reads a visit's values where there is one.
        $_SESSION = isset($_SESSION) ? $_SESSION : array();

        pg_storefront_payments_run($storefront_payments);

    }

    unset($storefront_payments);

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('ad_conversions');
try {
// The ad services' events (includes/fn/ad_conversions.php): the 30-day sweep
// once a day, then the due rows. Its own small budget, apart from the
// webhook queue, so a slow ad service never holds back an order webhook.
// GA4's refund rows are written first, from order_refunds, so every place
// that records a refund is covered (includes/fn/ad_conversions_ga4.php).
pg_ad_conversion_ga4_queue_refunds();
pg_ad_conversion_dispatch(10);
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('accounting_sync');
try {
// The accounting service the site books into (includes/fn/accounting_sync.php):
// refund rows from order_refunds first, then the orders whose money changed
// since they were sent, then the due rows at the service's pace. Its own budget, so a slow service holds back nothing else.
require_once(dirname(__FILE__) . '/includes/fn/accounting_sync.php');
pg_accounting_sync_queue_refunds();
pg_accounting_sync_queue_orders();
pg_accounting_sync_dispatch(10);
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('device_push');
try {
// Device notifications, when the operator has switched them on. Same shape and
// same reasoning as the webhook pass above: the queue is empty on a site where
// nobody subscribed a device, which costs one indexed read.
if (pg_cron_job_is_enabled('push_job')) {

    require_once(dirname(__FILE__) . '/includes/push.php');

    pg_push_queue_run(10);

    pg_cron_ran('push_job');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('site_push');
try {
// Visitor notifications (includes/fn/site_push.php): with their own switch,
// not the device notifications job's, since a site may offer one and not the
// other. push_job.php runs the same pass; its lock lets one run at a time.
// While maintenance mode holds they wait in their queue (pg_cron_waits()).
if (pg_site_push_ready() && pg_site_push_switch_on() && !pg_cron_waits('site_push')) {

    pg_site_push_queue_run(10);

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('booking_reminders');
try {
// Booking reminders (pg_booking_reminders_run() in
// includes/fn/booking_messages.php): the confirmed bookings whose reminder
// moment fell since the last pass get their mail and text. Before the mail
// and SMS passes, so a reminder made now goes out in this run. Nothing to do
// on a site without the booking tables; otherwise one indexed read.
if (function_exists('pg_booking_reminders_run')) {

    pg_booking_reminders_run(time());

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('prototype_reminders');
try {
// Prototype review reminders (pg_proto_answer_by_reminders_run() in
// includes/fn/prototype_review_mails.php): once a day between 09:00 and 20:00
// site time, the approver of a link whose "Answer by" date is tomorrow is
// reminded of the pages still undecided. One setting read on other runs.
if (function_exists('pg_proto_answer_by_reminders_run')) {

    pg_proto_answer_by_reminders_run(time());

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('volunteers');
try {
// Volunteer programmes (pg_volunteer_job_run() in
// includes/fn/volunteer_messages.php): between 09:00 and 20:00 site time the
// call to volunteers who fit a short shift within its call days and the
// day-before reminder, then the notices 30 and 7 days before a document's
// end; at any hour the waitlist pass of coming shifts with a free place.
// Before the mail and SMS passes, so a message made now goes out in this
// run. Nothing on a site without the volunteer tables.
if (pg_volunteer_ready()) {

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_messages.php');
    pg_volunteer_job_run(date('Y-m-d H:i:s'));

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('application_reminders');
try {
// Application review reminders (pg_application_reminders_run() in
// includes/fn/application_my_reviews.php): three days and one day before a
// round's end, each reviewer with entries left gets one e-mail. Before the
// mail pass, so a reminder made now goes out in this run. Nothing on a site
// without the programme tables.
if (pg_application_program_ready()) {

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_my_reviews.php');
    pg_application_reminders_run(time());

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('feedback_surveys');
try {
// Satisfaction surveys (pg_feedback_job_run() in includes/fn/feedback_sends.php):
// the periodic NPS rounds, then, between 09:00 and 20:00 site time, the
// surveys due after their delay and the one reminder. Before the mail pass,
// so a survey made now goes out in this run. Nothing to do without the
// survey tables.
if (function_exists('pg_feedback_job_run')) {

    pg_feedback_job_run(time());

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('store_credit_mails');
try {
// Store credit (pg_credit_mails_run() in includes/fn/store_credit_mails.php):
// the credit_expiring notices whose moment fell since the last pass, then the
// customer cards whose end has come are closed. Before the mail pass, so a
// notice made now goes out in this run.
if (function_exists('pg_credit_mails_run')) {

    pg_credit_mails_run(time());

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('access_ending_mails');
try {
// Bought folder access that ends soon (includes/fn/access_ending_mails.php):
// the customers whose moment fell since the last pass. Before the mail pass,
// so a notice made now goes out in this run.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');
pg_access_ending_mails_run(time());
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('order_proof_reminders');
try {
// Proofs of order lines their buyer has not answered
// (includes/fn/order_proofs_reminder.php), a few a run. Before the mail pass,
// so a reminder made now goes out in this run.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_reminder.php');
pg_order_proof_reminders_run(time());
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('event_tickets_waiting');
try {
// Event tickets of orders paid while their key could not be read
// (pg_event_tickets_waiting_run()). Before the mail pass, so their mail goes
// out in this run.
if (function_exists('pg_event_tickets_waiting_run')) {

    pg_event_tickets_waiting_run();

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('withdrawal_receipts');
try {
// Receipts of online withdrawals that did not leave
// (includes/fn/withdrawal_receipt.php). Before the mail pass, which sends
// what is put into the queue here.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_receipt.php');
pg_withdrawal_receipts_run(time());
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('withdrawal_reminders');
try {
// The statements of withdrawal nobody answered ring the bell at 3 and at 10
// days (includes/fn/withdrawal_staff.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_staff.php');
pg_withdrawals_remind(time());
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('mail_queue');
try {
// Queued e-mail (includes/fn/mail_queue.php): password resets, order receipts,
// form and comment notifications that email() handed over instead of sending
// inside the visitor's request.
//
// Unconditional, unlike the two passes above: email() queues a message only
// while this job keeps finishing, so this pass is the only thing that sends
// those rows and must not depend on a setting. With nothing due it is one
// indexed read. The budget is kept small for the same reason as the webhook
// pass: an SMTP server that does not answer costs its full timeout per
// message, and what is left over waits for the next tick.
if (pg_mail_queue_ready()) {

    pg_mail_queue_run(25, 20);

    pg_cron_ran('mail_job');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('activitypub_outbox');
try {
// The Fediverse outbox (includes/fn/activitypub_outbox.php): what the site
// publishes is compared with what its followers were sent, the difference
// queued as Create, Update or Delete, and the deliveries that are due are
// signed and posted, retried on the mail queue's ladder. Only on a site that
// switched the feature on; a small budget, as the mail pass, because a
// follower's server that does not answer costs its full timeout.
if (pg_config_text('ap_settings') !== '') {

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

    pg_ap_outbox_run(25);

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('sms_queue');
try {
// Queued text messages (pg_sms_queue_run() in includes/fn/sms.php). A request
// only queues a message, since the provider's answer is not worth a visitor's
// wait, so apart from the queue screen's Run now this pass is what sends
// them, and it depends on no setting. An empty queue, which is every site
// without SMS, costs one read. Less time than the mail pass, and at most
// sixty marketing messages: each is a paid call that waits on the provider.
if (pg_sms_queue_ready()) {

    // A due SMS campaign is queued first, so one that starts now goes out
    // in this run (includes/fn/sms_campaigns.php). While maintenance mode
    // holds, marketing waits (pg_cron_waits()): a due campaign stays ready
    // and queued marketing messages stay queued, the service lane still
    // sends. A queued message past its expiry is still not sent afterwards.
    $sms_marketing = !pg_cron_waits('sms_marketing');

    if ($sms_marketing) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');
        pg_sms_campaigns_run_due();
    }

    pg_sms_queue_run(15, $sms_marketing);

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('sms_inbox');
try {
// Customers' SMS read from a provider that is asked rather than posting
// them (Netgsm, İleti Merkezi), every two minutes while its box takes SMS
// into a channel (pg_sms_inbox_job() in includes/fn/sms_inbox.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_inbox.php');
pg_sms_inbox_job();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('whatsapp_queue');
try {
// Queued WhatsApp messages (pg_whatsapp_queue_run() in includes/fn/whatsapp.php),
// on the SMS pass's terms: a request only queues, this pass sends. The module
// is loaded only when the table exists; an empty queue costs one read.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

if (pg_whatsapp_queue_ready()) {
    pg_whatsapp_queue_run(10, 15);
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('whatsapp_templates');
try {
// The account's templates read from Meta again every six hours, and at once
// after its card was saved (pg_whatsapp_templates_job()).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
pg_whatsapp_templates_job();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('whatsapp_inbox_sweep');
try {
// Customers' WhatsApp messages are kept two years (includes/fn/whatsapp_webhook.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_webhook.php');
pg_whatsapp_inbox_sweep(time());
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('whatsapp_media');
try {
// A customer's WhatsApp pictures and documents into their conversation's
// card (includes/fn/whatsapp_media.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_media.php');
pg_whatsapp_media_run(5, 20);
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('workspace_reminders');
try {
// Workspace task reminders, and the notice that a task went overdue
// (includes/workspace/reminders.php). Each look is one read; the workspace is
// loaded only when one of them is due, so the general job stays as light as
// it was on every other tick.
if (is_file(dirname(__FILE__) . '/includes/workspace/reminders.php')) {

    require_once(dirname(__FILE__) . '/includes/workspace/reminders.php');

    // A person's own plans remind through the same run (personal_plans.php).
    if (is_file(dirname(__FILE__) . '/includes/workspace/personal_plans.php')) {
        require_once(dirname(__FILE__) . '/includes/workspace/personal_plans.php');
    }

    // So does an e-mail conversation set aside with Remind me later (mail_remind.php).
    if (is_file(dirname(__FILE__) . '/includes/workspace/mail_remind.php')) {
        require_once(dirname(__FILE__) . '/includes/workspace/mail_remind.php');
    }

    $workspace_overdue_due = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && ws_task_overdue_due();

    if (ws_task_reminders_waiting() || $workspace_overdue_due) {
        require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
        ws_task_reminders_run();

        if ($workspace_overdue_due) {
            ws_task_overdue_run();
        }
    }

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('workspace_scheduled');
try {
// Workspace scheduled actions whose time has come, and the starts one action
// gave another (includes/workspace/scheduled.php), and the boxes of the
// flows' runs that are due, with a job's longer time budget
// (includes/workspace/flow_runs.php).
//
// Run on every tick rather than left to the workspace's own scheduled job:
// that one waits for its turn in the dispatcher's rotation below, so an action
// set for a given minute could run the better part of an hour late. With the
// general job scheduled every minute, an action now runs within a minute of
// its time even when nobody has the workspace open.
//
// While the Workspace is on its part "job" is loaded (includes/workspace/parts.php):
// the looks, a few small reads. The whole module, some 50 MB without OPcache,
// is loaded only on a tick with work. Each action is claimed before it runs, so two ticks that
// overlap cannot carry out the same one twice; a backlog is worked off a few
// actions per tick (WS_SCHEDULED_BATCH).
//
// Automation flows run at every site, the Workspace on or off
// (includes/fn/automation_flows.php). With it off the part is loaded only
// while a live flow or an open run gives the pass something to look at, and
// the pass is the flows' alone (ws_scheduled_run()).
if (
    ((defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) || pg_flows_in_use())
    && is_file(dirname(__FILE__) . '/includes/workspace/bootstrap.php')
) {

    // The looks alone; the module comes in where one of them says yes.
    require_once(dirname(__FILE__) . '/includes/workspace/parts.php');
    ws_part('job');

    if ((ws_enabled() || pg_flows_enabled()) && function_exists('ws_scheduled_due') && ws_scheduled_due()) {
        require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
        ws_scheduled_run(WS_SCHEDULED_BATCH, WS_FLOW_BUDGET_JOB);
    }

    // The followers of e-mail campaign profiles switched to flows
    // (includes/fn/campaign_profile_switch.php): each stays on while a
    // campaign above it still waits to go out, and is turned off once none
    // is left. Every ten minutes at most, whatever minutes the schedule line
    // names: the campaigns go out over hours.
    if (pg_flows_enabled()) {
        require_once(dirname(__FILE__) . '/includes/fn/campaign_profile_switch.php');
        pg_profile_flow_followers_look(time());
    }

    // The agents' scheduled wakes (includes/workspace/agent_wake.php) on
    // every tick, for the same reason: "every 30m" or "at 21:00" must not
    // wait for the dispatcher's rotation. One small read when none is due.
    if (ws_enabled() && ws_agent_wakes_due()) {
        require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
        ws_agent_wakes_run();
    }

    // The messages that wait at an agent's hourly brake
    // (includes/workspace/agent_wait.php): given to it once the hour has
    // room, on every tick. One small read when none waits.
    if (ws_enabled() && ws_agent_waiting_due()) {
        require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
        ws_agent_waiting_run();
    }

    // The tags of the notes and workflow table rows saved before ws_refs
    // took them (includes/workspace/refs.php), a few seconds a tick until
    // they are through; then one small read of the marker.
    if (ws_enabled() && ws_ref_sources_backfill_due()) {
        require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
        ws_ref_sources_backfill_run();
    }

    // The first web address of new messages (includes/workspace/link_preview.php),
    // a few a tick under the hourly cap; one small read when none waits.
    if (ws_enabled() && ws_link_preview_due()) {
        require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
        ws_link_preview_run();
    }

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('site_keeper');
try {
// The Site keeper's single wakes on every tick, and every ten minutes its
// summary and the mail of its trial week's last day
// (includes/workspace/site_keeper_look.php). One small read on a site with
// no keeper at work.
require_once(dirname(__FILE__) . '/includes/fn/site_keeper_number.php');

if (pg_site_keeper_works()) {
    require_once(dirname(__FILE__) . '/includes/workspace/site_keeper_look.php');
    ws_site_keeper_single_look(time());
    ws_site_keeper_look(time());
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('campaign_profile_switch');
try {
// E-mail campaign profiles turned into flows (includes/fn/campaign_profile_switch.php):
// the update marks the conversion due in config_text, and each tick switches
// the chains it can within its budget, the Workspace on or off. With nothing
// due, or the conversion done, it is one read by the table's key.
require_once(dirname(__FILE__) . '/includes/fn/campaign_profile_switch.php');

pg_profile_flow_switch_tick(pg_cron_time_left(20));
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('site_keeper_published');
try {
// What a run of the Site keeper published and nobody looked at, as the run
// was cancelled or cut off (includes/workspace/site_keeper_look_after.php):
// also while the Site keeper is paused. One small read where there is none.
require_once(dirname(__FILE__) . '/includes/workspace/access.php');
if (ws_enabled() && pg_schema_has('ws_site_keepers') && db_value("SELECT id FROM ws_site_keepers WHERE living = 1 LIMIT 1")) {
    require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
    require_once(dirname(__FILE__) . '/includes/workspace/site_keeper_look_after.php');
    ws_keeper_look_sweep(time());
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('assistant_requests');
try {
// The requests of the site's own assistants nobody's screen carries on, a job
// of a flow or of the Site keeper above all (includes/workspace/assist_carry.php):
// before the job this tick hands out, below, and here only asked for the end
// of the tick where that did not come to it. Left to the Workspace's own
// scheduled job they stood until its turn came, and on a site whose list does
// not name that job for good. Then what else only that job did and a job cut
// off half-way waits for.
if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && pg_schema_has('ws_ai_requests')) {
    require_once(dirname(__FILE__) . '/includes/workspace/assist_carry.php');
    ws_requests_carry_later();
    ws_carry_upkeep(time());
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('workspace_mail_fetch');
try {
// Workspace mailboxes read over IMAP (includes/workspace/mail_fetch.php), on
// every tick for the same reason as the scheduled actions above: the
// dispatcher's rotation would leave a customer's mail waiting its turn. One
// small read on a site with no mailbox that has a server; the reader and
// its IMAP client are loaded only when one exists. The budget keeps the
// general job short: a box needs fifteen seconds at most, and the boxes left
// over are read on the next tick, longest waiting first. Mail is read with the
// Workspace off too (ws_mail_on()): the module is loaded only for the box.
if (
    ws_mail_on()
    && is_file(dirname(__FILE__) . '/includes/workspace/bootstrap.php')
    && db_value("SELECT id FROM ws_mail_boxes WHERE enabled = 1 AND transport = 'imap' AND settings LIKE '%\"host\":\"_%' LIMIT 1")
) {

    require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
    require_once(dirname(__FILE__) . '/includes/workspace/mail_fetch.php');

    if (ws_ready()) {
        ws_mail_fetch_run(20);
    }

    pg_cron_ran('workspace_mail_job');

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('workspace_mail_send');
try {
// A Workspace mail still waiting on a queue row that is gone reads Not sent
// (includes/workspace/mail_send.php): one small read on the created index.
// With the Workspace off this is asked only where a mailbox is on, and the
// module is loaded only for a mail to carry on.
if ((defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && ws_mail_on()) || ws_mail_in_use()) {
    require_once(dirname(__FILE__) . '/includes/workspace/parts.php');
    ws_part('job');

    if (ws_ready() && ws_mail_send_orphans_due(time())) {
        require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
        ws_mail_send_orphans_run(time());
    }

    // Mail written to be sent later whose time has come, read by its own
    // index (includes/workspace/mail_later.php).
    if (ws_ready() && ws_mail_later_due(time())) {
        require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');
        ws_mail_later_run(time());
    }
}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('google_reviews');
try {
// Google reviews (includes/fn/google_reviews.php): the kept answers past
// their fresh hour are read again; nothing happens without a key and a
// Place ID.
if (function_exists('pg_grev_job_run')) {

    pg_grev_job_run();

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('geo_db');
try {
// The visitor location database (includes/fn/geo.php): this month's list,
// fetched while a setting or a page's audience condition reads the visitor's
// location. The look is a file read (the page trees only once a fetch would
// be due); the fetch happens about once a month, and a failed one is tried
// again twelve hours later, not on every tick.
if (function_exists('pg_geo_db_due') && pg_geo_db_due()) {

    pg_geo_db_refresh();

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('waf_ban_shield');
try {
// The firewall's pre-database ban mirror (waf_ban_shield_refresh() in
// waf.php). A web request refreshes it only when it is not banned, and the
// firewall does not run on the command line, so on a quiet site a lifted ban
// stayed in the file for hours; the job rewrites it on every tick.
if (function_exists('waf_ban_shield_refresh')) {

    waf_ban_shield_refresh(true);

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('waf_upkeep');
try {
// The firewall log's period and row cap, and what is kept beside it
// (waf_upkeep() in waf.php, which init.php has loaded). The firewall's own
// requests do it only while it is switched on; the period holds either way.
// A tick with nothing over its period is five indexed queries.
if (function_exists('waf_upkeep')) {

    waf_upkeep(5);

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('ops_alerts');
try {
// Operations alerts (includes/fn/ops_alerts.php): a backup gone stale, a
// scheduled task that stopped, software files that no longer match the
// release - to the bell, the subscribed devices and the alert recipients, at
// most once a day per problem. The checks run at most every ten minutes and
// skip a tick that overlaps a slow pass; with alerts off, or between passes,
// this is one constant read and one small file read. The alert mail is
// queued, so the next tick's mail pass sends it.
pg_ops_alerts_run();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('visitor_shrink');
try {
// The file of an InnoDB visitors table keeps the room of the rows the cleanup
// removed. Once a large share of it is free, the table is rebuilt online in
// the quietest hour of the day, which writes a file holding only the rows that
// are left (pg_visitor_shrink_run()). Here, after the passes that deliver mail
// and webhooks, because the rebuild is one statement that can take minutes on
// a large table. A tick reads one file; the look itself comes once an hour and
// is one small read outside the quietest hour.
if (pg_visitor_shrink_due()) {

    $visitor_shrink = pg_visitor_shrink_run(false);

    if ($visitor_shrink['text'] !== '') {
        log_activity($visitor_shrink['text'], 'UNKNOWN');
    }

}
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('password_wrap');
try {
// Migrate a batch of any remaining legacy-MD5 passwords to wrapped hashes. Config
// gated, so it is one tiny query once the table is done. See pg_password_wrap_run().
pg_password_wrap_run();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

pg_job_part('db_answer_time');
try {
// How long the database server takes to answer a read by key
// (pg_db_answer_hourly_run(), includes/fn/db_maintenance.php): twenty reads
// once an hour, the median kept in a cache file System Status and Database
// Engine read. Between runs, one small file read.
pg_db_answer_hourly_run();
} catch (Throwable $pg_job_thrown) {
    pg_job_part_failed($pg_job_thrown);
}

// Every part has run: a stop point an earlier tick left is past. The
// dispatched job below is no part of the general job; its own end is its own.
pg_job_parts_done();

// Optional dispatcher: at most one other scheduled job per tick, and only as
// the very last thing this script does. Several of those scripts call exit()
// from inside their own control flow, which ends this process too - harmless
// here, because there is nothing left to run and the completion above is
// already recorded. That is also why a tick never includes a second job.
// Nothing happens at all until an operator selects jobs on the settings
// screen.
//
// The lock is the chosen job's own, and jobs share two lanes: while a heavy
// job such as the backup holds its lane, the next ticks still hand out the
// light jobs, and the same job is never started twice. See
// pg_cron_dispatch_next().
//
// The include is at global scope on purpose. Done from inside a function, the
// job's top-level code would run in that function's local scope, and every
// variable it set would be invisible to the functions it calls.
//
// Work of the site's own assistants that waits goes first
// (ws_requests_carry_first()), and may leave no time for a job in this tick.
$dispatch_order = array('waits' => false, 'dispatch' => true);

if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && pg_schema_has('ws_ai_requests')) {
    try {
        require_once(dirname(__FILE__) . '/includes/workspace/assist_carry.php');
        $dispatch_order = ws_requests_carry_first();
    } catch (Throwable $pg_job_thrown) {
        // No part of the general job: a tick the server cuts off in a call
        // would stand on System Status as a stopped general job.
        log_activity(get_class($pg_job_thrown) . ': ' . $pg_job_thrown->getMessage() . ' (' . basename($pg_job_thrown->getFile()) . ':' . $pg_job_thrown->getLine() . ')', 'UNKNOWN');
    }
}

$dispatch_script = $dispatch_order['dispatch'] ? pg_cron_dispatch_next($dispatch_order['waits']) : '';

if ($dispatch_script !== '') {

    // Registered before the include so the job's lock is released even when
    // the job exits from the middle of its own flow: shutdown handlers still
    // run. Only a process killed outright skips it, and the lock then expires
    // on its own.
    register_shutdown_function('pg_cron_dispatch_finished');

    // Each of these scripts is written to be a whole request, and some print an
    // error page and stop when their own settings are missing. From here that
    // would land in the general job's output - cron mail every five minutes on
    // a misconfigured site, or markup on the page when someone opens job.php in
    // a browser to trigger it by hand. The handler discards it and files it in
    // the site log instead.
    ob_start('pg_cron_dispatch_output');

    // The dispatched script checks this constant through
    // pg_cron_is_background_run(), so it does not demand a signed-in user
    // when the general job is the one running it.
    define('PG_CRON_DISPATCH', true);

    include($dispatch_script);
}
