<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The marketplace figures the Marketplaces screen (marketplace_settings.php)
 * and the dashboard's Marketplaces card both read: the sync queue counted by
 * status, the time of the last sync run, the accounts with their state, and
 * the orders placed today per account. The functions above the "readers"
 * line are pure.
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
 * The query counting the sync queue by status: one account's rows, or every
 * account's for 0. Pure.
 *
 * @param int $account_id
 * @return string
 */
function pg_marketplace_queue_counts_query($account_id)
{
    $account_id = (int) $account_id;

    return 'SELECT status, COUNT(*) AS n FROM marketplace_sync_queue'
        . (($account_id > 0) ? " WHERE account_id = '" . $account_id . "'" : '')
        . ' GROUP BY status';
}

/**
 * The queue's counts from the grouped rows: every status present, 0 for one
 * with no row. A leased row is still "waiting". Pure.
 *
 * @param array[] $rows status, n
 * @return array waiting, sent, done, failed
 */
function pg_marketplace_queue_counts_from_rows($rows)
{
    $counts = array('waiting' => 0, 'sent' => 0, 'done' => 0, 'failed' => 0);

    foreach (is_array($rows) ? $rows : array() as $row) {
        $counts[(string) $row['status']] = (int) $row['n'];
    }

    return $counts;
}

/**
 * How long ago a moment was, as the Marketplaces screen words it: "Never",
 * "Just now", minutes, hours, then days.
 *
 * @param int      $timestamp
 * @param int|null $now
 * @return string
 */
function pg_marketplace_ago($timestamp, $now = null)
{
    $timestamp = (int) $timestamp;

    if ($timestamp <= 0) {
        return lang('Never');
    }

    $seconds = (($now === null) ? time() : (int) $now) - $timestamp;

    if ($seconds < 60) {
        return lang('Just now');
    }

    if ($seconds < 3600) {
        $count = (int) ($seconds / 60);

        return lang(array('string' => '{var:1} minute{suffix:1} ago', 'vars' => $count, 'suffix' => ($count == 1 ? '' : 's')));
    }

    if ($seconds < 86400) {
        $count = (int) ($seconds / 3600);

        return lang(array('string' => '{var:1} hour{suffix:1} ago', 'vars' => $count, 'suffix' => ($count == 1 ? '' : 's')));
    }

    $count = (int) ($seconds / 86400);

    return lang(array('string' => '{var:1} day{suffix:1} ago', 'vars' => $count, 'suffix' => ($count == 1 ? '' : 's')));
}

/**
 * An account's state as the dashboard names it: "error" while its last
 * call left an error (the screen prints that error in red) or the status
 * says so, "paused" for a paused one, else "working". Pure.
 *
 * @param array $account status, last_error
 * @return string error, paused or working
 */
function pg_marketplace_account_state($account)
{
    if ((trim((string) ($account['last_error'] ?? '')) !== '') || (($account['status'] ?? '') === 'error')) {
        return 'error';
    }

    return (($account['status'] ?? '') === 'active') ? 'working' : 'paused';
}

/**
 * Whether the Connect window's last step offers "Switch this marketplace
 * on": the account is still paused, its marketplace can bring orders in and
 * its Bring orders in switch is on. Pure.
 *
 * @param array $account status, pull_orders
 * @param bool $can_pull_orders mp_can($provider, 'pull_orders')
 * @return bool
 */
function pg_marketplace_offers_switch_on($account, $can_pull_orders)
{
    return $can_pull_orders
        && !empty($account['pull_orders'])
        && (($account['status'] ?? '') === 'paused');
}

/**
 * Whether an account's credentials point at its marketplace's test
 * environment: Trendyol's "stage", eBay's "sandbox"; a marketplace without
 * an environment field is live. Pure.
 *
 * @param array|null $credentials the account's decoded credentials
 * @return bool
 */
function pg_marketplace_test_environment($credentials)
{
    $environment = (is_array($credentials) && isset($credentials['environment']) && is_string($credentials['environment']))
        ? $credentials['environment'] : '';

    return ($environment !== '') && ($environment !== 'production');
}

/**
 * The account the Marketplaces screen shows: the one asked for when it is
 * among the accounts, else the first, else 0. A link to an account removed
 * since (a bookmark, another tab) would otherwise draw the screen with no
 * account chosen and no word why. Pure.
 *
 * @param int $requested the account in the address or the refused form
 * @param array $account_ids the accounts' ids, in the screen's order
 * @return int
 */
function pg_marketplace_selected_id($requested, $account_ids)
{
    $requested = (int) $requested;

    $ids = array_map('intval', array_values((array) $account_ids));

    if (($requested > 0) && in_array($requested, $ids, true)) {
        return $requested;
    }

    return $ids ? $ids[0] : 0;
}

/**
 * The Matched products card's links to Marketplace Products, in the order
 * the card draws them: the shop's products always, then the catalogue, the
 * listings and repricing where the marketplace and the site have them. The
 * card draws them as buttons from 576 px and as its "More actions" menu
 * under it. Pure but for lang().
 *
 * @param int $account_id
 * @param bool $can_read_products mp_can($provider, 'read_products')
 * @param bool $can_listings the connector draws the Listings view
 * @param bool $can_repricing mp_pricing_ready()
 * @return array[] each with href (not escaped), icon and label
 */
function pg_marketplace_map_links($account_id, $can_read_products, $can_listings, $can_repricing)
{
    $base = 'marketplace_products.php?account=' . (int) $account_id;

    $links = array(array('href' => $base . '&mode=shop', 'icon' => 'bi-shop', 'label' => lang('Products in this shop')));

    if ($can_read_products) {
        $links[] = array('href' => $base, 'icon' => 'bi-boxes', 'label' => lang('Match in bulk with pictures'));
    }

    if ($can_listings) {
        $links[] = array('href' => $base . '&mode=listings', 'icon' => 'bi-tags', 'label' => lang('Listings'));
    }

    if ($can_repricing) {
        $links[] = array('href' => $base . '&mode=repricing', 'icon' => 'bi-graph-down-arrow', 'label' => lang('Repricing'));
    }

    return $links;
}

/* ---------------------------------------------------------------------------
   Readers
   --------------------------------------------------------------------------- */

/**
 * Whether the marketplace tables and the columns these reads use are there.
 *
 * @return bool
 */
function pg_marketplace_status_ready()
{
    return pg_schema_has('marketplace_accounts', 'last_error')
        && pg_schema_has('marketplace_sync_queue', 'status')
        && pg_schema_has('marketplace_order_map', 'order_id');
}

/**
 * The sync queue counted by status, one account's or every account's (0).
 *
 * @param int $account_id
 * @return array waiting, sent, done, failed
 */
function pg_marketplace_queue_counts($account_id = 0)
{
    return pg_marketplace_queue_counts_from_rows((array) db_items(pg_marketplace_queue_counts_query($account_id)));
}

/**
 * When the marketplace sync job last ran (0: never).
 *
 * @return int
 */
function pg_marketplace_last_run()
{
    return (int) db_value('SELECT marketplace_sync_last_run FROM config');
}

/**
 * How many marketplace accounts there are.
 *
 * @return int
 */
function pg_marketplace_account_count()
{
    return (int) db_value('SELECT COUNT(*) FROM marketplace_accounts');
}

/**
 * The accounts without their credentials, those in error first, then by
 * name as the screen lists them; at most $limit.
 *
 * @param int $limit
 * @return array[] id, provider, name, status, last_success, last_failure, last_error
 */
function pg_marketplace_account_rows($limit)
{
    $rows = array();
    $result = db_q(
        "SELECT id, provider, name, status, last_success, last_failure, last_error FROM marketplace_accounts
        ORDER BY ((last_error <> '') OR (status = 'error')) DESC, name ASC, id ASC LIMIT " . max(1, (int) $limit));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = $row;
    }

    return $rows;
}

/**
 * The orders placed since $since that came from each marketplace account:
 * orders.order_date against the packages of marketplace_order_map, one
 * order counted once however many packages it was split into.
 *
 * @param int $since
 * @return array account_id => orders
 */
function pg_marketplace_orders_since($since)
{
    $counts = array();
    $result = db_q(
        'SELECT marketplace_order_map.account_id, COUNT(DISTINCT orders.id) AS n
        FROM orders
        INNER JOIN marketplace_order_map ON marketplace_order_map.order_id = orders.id
        WHERE orders.order_date >= ?
        GROUP BY marketplace_order_map.account_id',
        array((string) (int) $since));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $counts[(int) $row['account_id']] = (int) $row['n'];
    }

    return $counts;
}
