<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Fediverse as folded rows (includes/settings/fold.php): the
 * rows' order, names and icons, each part's one line of state with its pill,
 * and the pill of a delivery's state. Pure but for lang();
 * includes/settings/fediverse.php reads the facts they take.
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
 * The rows' keys in reading order. A key is its card's id without pgset-.
 *
 * @return string[]
 */
function pg_fediverse_fold_order()
{
    return array('fediverse', 'fediverse-publish', 'fediverse-followers', 'fediverse-deliveries');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_fediverse_fold_order()
 * @return array name, icon, tone
 */
function pg_fediverse_fold_face($key)
{
    switch ($key) {
        case 'fediverse':
            return array('name' => lang('Fediverse account'), 'icon' => 'bi-mastodon', 'tone' => 'pg-tone-violet');
        case 'fediverse-publish':
            return array('name' => lang('What is published'), 'icon' => 'bi-megaphone', 'tone' => 'pg-tone-blue');
        case 'fediverse-followers':
            return array('name' => lang('Followers and blocks'), 'icon' => 'bi-people', 'tone' => 'pg-tone-teal');
        default:
            return array('name' => lang('Deliveries'), 'icon' => 'bi-send', 'tone' => 'pg-tone-system');
    }
}

/**
 * The plural ending of a count: '' for one, s otherwise.
 *
 * @param int $count
 * @return array the suffix list lang() takes
 */
function pg_fediverse_fold_suffix($count)
{
    return array(((int) $count === 1) ? '' : 's');
}

/**
 * The Fediverse account row: the site's address with the pill On, or Off.
 * A switch on with no valid handle gives no address, so it reads as off.
 *
 * @param bool   $on     the switch is on and the handle is valid
 * @param string $handle the saved handle
 * @param string $host   the site's host
 * @return array line, pill, attention
 */
function pg_fediverse_fold_account($on, $handle, $host)
{
    if (!$on) {
        return array('line' => lang('Off: the site has no Fediverse address'), 'pill' => null, 'attention' => false);
    }

    return array('line' => '@' . $handle . '@' . $host, 'pill' => array(lang('On'), 'pg-tone-teal'), 'attention' => false);
}

/**
 * The What is published row: how many forms and folders are chosen. Nothing
 * chosen asks for attention while the account is on.
 *
 * @param bool $on      the account is on
 * @param int  $forms   forms chosen
 * @param int  $folders folders chosen
 * @return array line, pill, attention
 */
function pg_fediverse_fold_publish($on, $forms, $folders)
{
    $parts = array();

    if ((int) $forms > 0) {
        $parts[] = lang(array('string' => 'Records of {var:1} form{suffix:1}', 'vars' => (int) $forms, 'suffix' => pg_fediverse_fold_suffix($forms)));
    }

    if ((int) $folders > 0) {
        // Lower case after the forms, as the second half of one sentence.
        $parts[] = $parts
            ? lang(array('string' => 'pages of {var:1} folder{suffix:1}', 'vars' => (int) $folders, 'suffix' => pg_fediverse_fold_suffix($folders)))
            : lang(array('string' => 'Pages of {var:1} folder{suffix:1}', 'vars' => (int) $folders, 'suffix' => pg_fediverse_fold_suffix($folders)));
    }

    if (!$parts) {
        return array('line' => lang('Nothing is published yet'), 'pill' => null, 'attention' => (bool) $on);
    }

    return array('line' => implode(' · ', $parts), 'pill' => null, 'attention' => false);
}

/**
 * The Followers and blocks row: how many follow and how many are blocked.
 *
 * @param int $followers
 * @param int $blocked   blocked accounts and servers
 * @return array line, pill, attention
 */
function pg_fediverse_fold_followers($followers, $blocked)
{
    $line = ((int) $followers > 0) ? lang(array('string' => '{var:1} follower{suffix:1}', 'vars' => (int) $followers, 'suffix' => pg_fediverse_fold_suffix($followers))) : lang('No followers yet');

    if ((int) $blocked > 0) {
        $line .= ' · ' . lang(array('string' => '{var:1} blocked', 'vars' => (int) $blocked));
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * The Deliveries row: what waits and what could not be delivered. A failed
 * delivery carries a rose pill and asks for attention. The delivery job
 * sends nothing while the account is off (pg_ap_outbox_run()), so a waiting
 * delivery says it waits for the switch. Sent and failed rows are removed
 * after PG_AP_DELIVERY_KEEP_DAYS, so an empty log names that window rather
 * than claiming nothing was ever sent.
 *
 * @param int  $waiting queued deliveries
 * @param int  $failed  failed deliveries
 * @param int  $sent    sent deliveries still in the log
 * @param bool $on      the account is on
 * @return array line, pill, attention
 */
function pg_fediverse_fold_deliveries($waiting, $failed, $sent, $on = true)
{
    $waiting = max(0, (int) $waiting);
    $failed = max(0, (int) $failed);

    if (($waiting + $failed + max(0, (int) $sent)) === 0) {
        return array('line' => pg_fediverse_fold_deliveries_empty(), 'pill' => null, 'attention' => false);
    }

    if (($waiting + $failed) === 0) {
        return array('line' => lang('Everything was delivered'), 'pill' => null, 'attention' => false);
    }

    $parts = array();

    if ($waiting > 0) {
        $parts[] = $on
            ? lang(array('string' => '{var:1} waiting', 'vars' => $waiting))
            : lang(array('string' => '{var:1} waiting, not sent while the account is off', 'vars' => $waiting));
    }

    if ($failed > 0) {
        $parts[] = lang(array('string' => '{var:1} could not be delivered', 'vars' => $failed));
    }

    return array(
        'line'      => implode(' · ', $parts),
        'pill'      => ($failed > 0) ? array(lang(array('string' => '{var:1} failed', 'vars' => $failed)), 'pg-tone-rose') : null,
        'attention' => ($failed > 0),
    );
}

/**
 * The words of an empty delivery log: nothing sent within the days the log
 * keeps its rows.
 *
 * @return string
 */
function pg_fediverse_fold_deliveries_empty()
{
    $days = defined('PG_AP_DELIVERY_KEEP_DAYS') ? (int) PG_AP_DELIVERY_KEEP_DAYS : 30;

    return lang(array('string' => 'Nothing was sent in the last {var:1} days', 'vars' => $days));
}

/**
 * The pill of a delivery's state: Waiting grey, Sent teal, Failed rose; an
 * unknown state shows as stored, grey.
 *
 * @param string $state queued, sent or failed
 * @return array words, tone class
 */
function pg_fediverse_fold_state_pill($state)
{
    switch ((string) $state) {
        case 'queued':
            return array(lang('Waiting'), 'pg-tone-gray');
        case 'sent':
            return array(lang('Sent'), 'pg-tone-teal');
        case 'failed':
            return array(lang('Failed'), 'pg-tone-rose');
        default:
            return array((string) $state, 'pg-tone-gray');
    }
}

/**
 * The rows a capped list shows in its opened row: at most $limit, the rows
 * that ask for something first (a failed delivery), then the rest in the
 * list's order. Every row when the list is no longer than $limit.
 *
 * @param array $asks  row key => whether the row asks for something, in the list's order
 * @param int   $limit
 * @return array the keys to show, in order
 */
function pg_fediverse_fold_list_cut($asks, $limit = 5)
{
    $asks = (array) $asks;

    if (count($asks) <= $limit) {
        return array_keys($asks);
    }

    $first = array();
    $rest = array();

    foreach ($asks as $key => $ask) {
        if ($ask) {
            $first[] = $key;
        } else {
            $rest[] = $key;
        }
    }

    return array_slice(array_merge($first, $rest), 0, max(0, (int) $limit));
}

/**
 * "Show all N" under a cut list, opening the part's drawer
 * pgset-<key>-all; '' when nothing was cut.
 *
 * @param string $key   fediverse-followers or fediverse-deliveries
 * @param int    $count every row of the list
 * @param int    $limit
 * @return string HTML
 */
function pg_fediverse_fold_show_all_html($key, $count, $limit = 5)
{
    if ((int) $count <= $limit) {
        return '';
    }

    $id = 'pgset-' . $key . '-all';

    return '<button type="button" class="pg-button pg-button-quiet pg-button-sm mt-3" data-bs-toggle="drawer" data-bs-target="#' . h($id) . '" aria-controls="' . h($id) . '">' . h(lang(array('string' => 'Show all {var:1}', 'vars' => array((int) $count)))) . '</button>';
}

/**
 * A follower as a list row: the name, then the address and since when.
 *
 * @param array  $follower pg_ap_followers_list() row
 * @param string $since    the follow's time as words, '' when unknown
 * @return string HTML
 */
function pg_fediverse_fold_follower_row($follower, $since)
{
    $name = ((string) $follower['name'] !== '') ? (string) $follower['name'] : (string) $follower['host'];
    $text = '<a href="' . h($follower['actor_id']) . '" target="_blank" rel="noopener noreferrer" class="text-break">' . h($follower['actor_id']) . '</a>';

    if ($since !== '') {
        $text .= ' · ' . h(lang(array('string' => 'Since {var:1}', 'vars' => array($since))));
    }

    return '
                            <div class="pg-list-row">
                                <span class="pg-icon-tile pg-tone-teal" aria-hidden="true"><span class="bi bi-person"></span></span>
                                <div class="pg-list-row-main">
                                    <div class="pg-list-row-head"><span class="pg-list-row-title">' . h($name) . '</span></div>
                                    <div class="pg-list-row-text">' . $text . '</div>
                                </div>
                            </div>';
}

/**
 * A blocked account or server as a list row with its pill and "Lift".
 *
 * @param array  $block pg_ap_block_list() row
 * @param string $form  the settings form's id, for a copy drawn outside it
 * @return string HTML
 */
function pg_fediverse_fold_block_row($block, $form)
{
    $server = ((string) $block['kind'] === 'domain');

    return '
                            <div class="pg-list-row">
                                <div class="pg-list-row-main">
                                    <div class="pg-list-row-head"><span class="pg-list-row-title text-break">' . h($block['value']) . '</span></div>
                                </div>
                                <div class="d-flex align-items-center gap-3 align-self-center">
                                    <span class="pg-pill pg-tone-gray">' . h($server ? lang('Server') : lang('Account')) . '</span>
                                    <button type="submit" form="' . h($form) . '" name="ap_block_remove" value="' . (int) $block['id'] . '" class="pg-button pg-button-quiet pg-button-sm"><span class="pg-btn-label">' . h(lang('Lift the block')) . '</span></button>
                                </div>
                            </div>';
}

/**
 * A delivery as a list row: the activity and the server, then the attempts
 * and when it was queued; its state's pill and "Try again" on a failed one.
 *
 * @param array  $delivery pg_ap_delivery_view()
 * @param string $queued   when it was queued, as words, '' when unknown
 * @param string $form     the settings form's id, for a copy drawn outside it
 * @return string HTML
 */
function pg_fediverse_fold_delivery_row($delivery, $queued, $form)
{
    $pill = pg_fediverse_fold_state_pill($delivery['state']);
    $title = pg_trim_letters((string) $delivery['type'] . ' · ' . (string) $delivery['host'], ' ·');
    $text = h(lang(array('string' => '{var:1} attempt{suffix:1}', 'vars' => array((int) $delivery['attempts']), 'suffix' => pg_fediverse_fold_suffix($delivery['attempts']))));

    if ($queued !== '') {
        $text .= ' · ' . h($queued);
    }

    return '
                            <div class="pg-list-row">
                                <span class="pg-icon-tile pg-tone-system" aria-hidden="true"><span class="bi bi-send"></span></span>
                                <div class="pg-list-row-main">
                                    <div class="pg-list-row-head"><span class="pg-list-row-title text-break">' . h($title) . '</span></div>
                                    <div class="pg-list-row-text">' . $text . '</div>
                                </div>
                                <div class="d-flex align-items-center gap-3 align-self-center">
                                    <span class="pg-pill ' . $pill[1] . '">' . h($pill[0]) . '</span>' . (!empty($delivery['retry']) ? '
                                    <button type="submit" form="' . h($form) . '" name="ap_retry" value="' . (int) $delivery['id'] . '" class="pg-button pg-button-quiet pg-button-sm"><span class="pg-btn-label">' . h(lang('Try again')) . '</span></button>' : '') . '
                                </div>
                            </div>';
}
