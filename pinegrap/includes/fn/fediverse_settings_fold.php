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
 * delivery carries a rose pill and asks for attention.
 *
 * @param int $waiting queued deliveries
 * @param int $failed  failed deliveries
 * @param int $sent    sent deliveries still in the log
 * @return array line, pill, attention
 */
function pg_fediverse_fold_deliveries($waiting, $failed, $sent)
{
    $waiting = max(0, (int) $waiting);
    $failed = max(0, (int) $failed);

    if (($waiting + $failed + max(0, (int) $sent)) === 0) {
        return array('line' => lang('Nothing has been sent yet'), 'pill' => null, 'attention' => false);
    }

    if (($waiting + $failed) === 0) {
        return array('line' => lang('Everything was delivered'), 'pill' => null, 'attention' => false);
    }

    $parts = array();

    if ($waiting > 0) {
        $parts[] = lang(array('string' => '{var:1} waiting', 'vars' => $waiting));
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
