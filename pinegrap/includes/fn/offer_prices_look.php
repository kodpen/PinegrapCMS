<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the open offers charge a visitor, looked at on every tick of the
 * general job (job.php). An offer has no hour of its own: a sale of one hour
 * is switched on and off by hand, by the API or by a scheduled action, and an
 * offer also stops when its uses run out. None of these write a product, so
 * whoever keeps a copy of the prices heard of them late: the price history
 * once an hour (a sale between two passes left no row, and the next sale's
 * "lowest price of the last 30 days" was too high), Google Merchant Center and
 * the product feeds once a day, a stored page at the end of its lifetime.
 * A tick that finds other prices than the one before it tells all four.
 *
 * Loaded on demand (job.php, the tests).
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
 * Seconds between two builds of the product feeds asked for by this look: a
 * build reads the whole catalogue, and a supplier's price list may move the
 * prices of a running offer minute by minute.
 */
define('PG_OFFER_PRICES_FEED_GAP', 600);

/**
 * The file kept between ticks. A file rather than a column: losing it costs
 * one more telling, nothing more.
 *
 * @return string
 */
function pg_offer_prices_look_marker()
{
    return PG_FUNCTIONS_DIR . '/data/temp/offer_prices_look.json';
}

/**
 * The marker as it is used: the prices of the last look, whether the price
 * history still has to be told, and since when the feeds do (0: they need
 * not). Anything unreadable is a look that saw no offer. Pure.
 *
 * @param mixed $raw the decoded marker
 * @return array('prices' => product id => string, 'history' => bool, 'feed' => int)
 */
function pg_offer_prices_look_state($raw)
{
    $raw = is_array($raw) ? $raw : array();

    return array(
        'prices'  => (isset($raw['prices']) && is_array($raw['prices'])) ? $raw['prices'] : array(),
        'history' => !empty($raw['history']),
        'feed'    => isset($raw['feed']) ? max(0, (int) $raw['feed']) : 0,
    );
}

/**
 * The offers' prices in the shape the marker keeps: product id => price and
 * the offer's last day, which a feed publishes beside it. Pure.
 *
 * @param array $discounted get_discounted_product_prices(false)
 * @param array $ends       product id => Y-m-d
 * @return array
 */
function pg_offer_prices_look_map($discounted, $ends)
{
    $map = array();

    foreach ((array) $discounted as $id => $price) {
        $map[(int) $id] = (int) round((float) $price) . '|' . (isset($ends[$id]) ? (string) $ends[$id] : '');
    }

    ksort($map);

    return $map;
}

/**
 * The products whose offer price came, went or moved between two looks. Pure.
 *
 * @param array $before
 * @param array $now
 * @return array product ids
 */
function pg_offer_prices_look_changed($before, $now)
{
    $ids = array();

    foreach ($before + $now as $id => $unused) {
        if (!isset($before[$id]) || !isset($now[$id]) || ((string) $before[$id] !== (string) $now[$id])) {
            $ids[] = (int) $id;
        }
    }

    return $ids;
}

/**
 * What to do about the feeds on this tick: 'done' (they were built since the
 * prices changed), 'wait' (a build is running, or the last one is too young)
 * or 'due'. Pure.
 *
 * @param int $since        when the prices changed
 * @param int $last_run     the feed job's last run
 * @param int $locked_until until when a running build holds the job
 * @param int $now
 * @return string
 */
function pg_offer_prices_look_feed_step($since, $last_run, $locked_until, $now)
{
    if ($locked_until > $now) {
        return 'wait';
    }

    if ($last_run > $since) {
        return 'done';
    }

    return (($now - $last_run) < PG_OFFER_PRICES_FEED_GAP) ? 'wait' : 'due';
}

/**
 * Makes the price history's next pass (pg_price_history_offer_pass_run())
 * due and starts it from the first product: a pass under way has read the
 * prices from before for the products behind it.
 *
 * @return bool false while a pass is running elsewhere
 */
function pg_offer_prices_look_tell_history()
{
    $lock = "LEFT(CONCAT('pg_price_history_offers.', DATABASE()), 64)";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 0)") !== 1) {
        return false;
    }

    // 'offers' keeps the pass from being idle once no offer is left: the end
    // of the sale is a row too.
    @file_put_contents(pg_price_history_offer_marker(), json_encode(array('after_id' => 0, 'done_at' => 0, 'offers' => true, 'seen' => false)), LOCK_EX);

    db("SELECT RELEASE_LOCK(" . $lock . ")");

    return true;
}

/**
 * Makes the daily feed job due once the gap allows it.
 *
 * @param int $since when the prices changed
 * @param int $now
 * @return bool false while the feeds still have to be told
 */
function pg_offer_prices_look_tell_feed($since, $now)
{
    if (!pg_schema_has('cron_runs') || !pg_cron_job_is_enabled('product_feed_job')) {
        return true;
    }

    $run = db_item("SELECT last_run_at, locked_until FROM cron_runs WHERE job_name = 'product_feed_job'");

    // A job that never ran is due already.
    if (!$run) {
        return true;
    }

    $step = pg_offer_prices_look_feed_step($since, (int) $run['last_run_at'], (int) $run['locked_until'], $now);

    if ($step === 'due') {
        $jobs = pg_cron_jobs();

        db_q("UPDATE cron_runs SET last_run_at = LEAST(last_run_at, ?) WHERE job_name = 'product_feed_job'",
            array(max(0, $now - (int) ($jobs['product_feed_job']['interval'] ?? 86400))));
    }

    return ($step === 'done');
}

/**
 * The general job's look. Like the price history's pass it needs a run with
 * no signed-in user and no shopping session, and waits while the shop moves
 * to another base currency.
 *
 * @param int $now
 * @return int products whose offer price changed since the last look
 */
function pg_offer_prices_look_run($now)
{
    if ((defined('USER_ID') && USER_ID) || !empty($_SESSION['ecommerce']) || pg_base_move_waits()) {
        return 0;
    }

    $marker = pg_offer_prices_look_marker();
    $raw = (string) @file_get_contents($marker);
    $state = pg_offer_prices_look_state(@json_decode($raw, true));

    $ends = array();
    $prices = pg_offer_prices_look_map(get_discounted_product_prices(false, $ends), $ends);
    $changed = pg_offer_prices_look_changed($state['prices'], $prices);

    if ($changed) {
        $state = array('prices' => $prices, 'history' => true, 'feed' => (int) $now);

        pg_page_cache_bump();
        pg_merchant_requeue_products($changed);
    }

    if ($state['history'] && (!pg_price_history_ready() || pg_offer_prices_look_tell_history())) {
        $state['history'] = false;
    }

    if ($state['feed'] && pg_offer_prices_look_tell_feed($state['feed'], (int) $now)) {
        $state['feed'] = 0;
    }

    $json = json_encode($state);

    if ($json !== $raw) {
        @file_put_contents($marker, $json, LOCK_EX);
    }

    return count($changed);
}
