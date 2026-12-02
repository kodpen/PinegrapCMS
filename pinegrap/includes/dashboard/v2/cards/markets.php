<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Marketplaces card: what waits in the sync queue and what failed there,
 * every connected account (those in error first) with whether it works and
 * its orders today, and when the sync job last ran. The reads are the
 * Marketplaces screen's own (includes/fn/marketplace_status.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_status.php');

/**
 * How many accounts the card lists.
 */
if (!defined('PG_DASHBOARD_V2_MARKETS_ROWS')) {
    define('PG_DASHBOARD_V2_MARKETS_ROWS', 5);
}

/**
 * The card's data: the queue's waiting and failed counts as tiles, a row
 * an account (at most PG_DASHBOARD_V2_MARKETS_ROWS) with its state as a
 * toned tag, its orders today, or, for one in error, when it last worked
 * with the error as the row's title; the foot's last run. Pure.
 *
 * @param array[] $accounts pg_marketplace_account_rows()
 * @param array   $queue    pg_marketplace_queue_counts()
 * @param array   $today    account_id => orders today
 * @param int     $last_run
 * @param string  $url      the Marketplaces screen
 * @param int     $now
 * @return array tiles, rows, note
 */
function pg_dashboard_v2_markets_view($accounts, $queue, $today, $last_run, $url, $now)
{
    $waiting = (int) ($queue['waiting'] ?? 0);
    $failed = (int) ($queue['failed'] ?? 0);
    $tags = array(
        'working' => array(lang('Working'), 'good'),
        'paused'  => array(lang('Paused'), ''),
        'error'   => array(lang('Error'), 'bad'),
    );
    $rows = array();

    foreach (array_slice((array) $accounts, 0, PG_DASHBOARD_V2_MARKETS_ROWS) as $account) {
        $id = (int) $account['id'];
        $state = pg_marketplace_account_state($account);
        $orders = (int) ($today[$id] ?? 0);

        if ($state === 'error') {
            $meta = ((int) $account['last_success'] > 0)
                ? lang(array('string' => 'worked {var:1}', 'vars' => array(pg_marketplace_ago((int) $account['last_success'], $now))))
                : lang('not tried yet');
        } else {
            $meta = lang(array('string' => '{var:1} order{suffix:1} today', 'vars' => pg_format_number($orders, 0), 'suffix' => ($orders == 1) ? '' : 's'));
        }

        $rows[] = array(
            'text'  => (string) $account['name'],
            'meta'  => $meta,
            'title' => ($state === 'error') ? mb_substr(trim((string) $account['last_error']), 0, 200) : '',
            'note'  => $tags[$state][0],
            'tone'  => $tags[$state][1],
            'url'   => $url . '?account=' . $id,
        );
    }

    return array(
        'tiles' => array(
            array('label' => lang('Waiting to send'), 'text' => pg_format_number($waiting, 0), 'tone' => ($waiting > 0) ? 'warn' : '', 'tone_value' => 1),
            array('label' => lang('Failed'), 'text' => pg_format_number($failed, 0), 'tone' => ($failed > 0) ? 'bad' : '', 'tone_value' => 1),
        ),
        'rows'  => $rows,
        'note'  => ((int) $last_run > 0) ? lang(array('string' => 'Last run {var:1}', 'vars' => array(pg_marketplace_ago((int) $last_run, $now)))) : '',
    );
}

function pg_dashboard_v2_card_markets($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('markets', $user)) {
        return array('status' => 'denied');
    }

    $now = time();
    $url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/marketplace_settings.php';
    $view = pg_dashboard_v2_markets_view(
        pg_marketplace_account_rows(PG_DASHBOARD_V2_MARKETS_ROWS),
        pg_marketplace_queue_counts(0),
        pg_marketplace_orders_since((int) strtotime(date('Y-m-d', $now))),
        pg_marketplace_last_run(),
        $url,
        $now
    );

    return array('status' => 'success', 'data' => array(
        'tiles' => $view['tiles'],
        'rows'  => $view['rows'],
        'note'  => $view['note'],
        'url'   => $url,
        'link'  => lang('Marketplaces'),
    ));
}
