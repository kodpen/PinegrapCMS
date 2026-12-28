<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > General as folded rows (includes/settings/fold.php): the
 * rows' order, names and icons, and each part's one line of state. The
 * pg_general_fold_<part>() lines are pure but for lang();
 * includes/settings/general.php reads the facts they take.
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
function pg_general_fold_order()
{
    return array('organization', 'server', 'software', 'datetime');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_general_fold_order()
 * @return array name, icon, tone
 */
function pg_general_fold_face($key)
{
    switch ($key) {
        case 'organization':
            return array('name' => lang('Organization'), 'icon' => 'bi-building', 'tone' => 'pg-tone-blue');
        case 'server':
            return array('name' => lang('Site address'), 'icon' => 'bi-globe2', 'tone' => 'pg-tone-teal');
        case 'software':
            return array('name' => lang('Software'), 'icon' => 'bi-box-seam', 'tone' => 'pg-tone-violet');
        default:
            return array('name' => lang('Date and time'), 'icon' => 'bi-clock', 'tone' => 'pg-tone-amber');
    }
}

/**
 * Organization's line: the name and the city, or Not filled.
 *
 * @param string $name
 * @param string $city
 * @return array line, pill, attention
 */
function pg_general_fold_organization($name, $city)
{
    $parts = array_values(array_filter(array(trim((string) $name), trim((string) $city)), 'strlen'));

    return array(
        'line'      => empty($parts) ? lang('Not filled') : implode(', ', $parts),
        'pill'      => null,
        'attention' => false,
    );
}

/**
 * Site address's line: the Hostname, and a question while outside work
 * waits for an answer after a move (pg_outside_other_site()) or the warning
 * on a copy stands (pg_site_copy_from()).
 *
 * @param string $hostname
 * @param bool   $outside_waits one of the two
 * @param bool   $new_server    a restore on another server has something to say
 * @return array line, pill, attention
 */
function pg_general_fold_site($hostname, $outside_waits = false, $new_server = false)
{
    $hostname = trim((string) $hostname);

    return array(
        'line'      => ($hostname !== '') ? $hostname : lang('No hostname set'),
        'pill'      => ($outside_waits || $new_server) ? array($outside_waits ? lang('New address') : lang('New server'), 'pg-tone-warning') : null,
        'attention' => $outside_waits || $new_server,
    );
}

/**
 * Site address's value rows: what the other host names and HTTPS do today.
 * Each is set in its own pane (SEO, Firewall and HTTPS); General only shows
 * it and leads there. The redirect needs a Hostname to send visitors to:
 * without one pg_main_host_redirect_url() redirects nothing, so the row says
 * so rather than "Redirected".
 *
 * @param bool   $redirect "Redirect other host names to the site address" is on
 * @param bool   $secure   Secure Mode is on
 * @param string $hostname the saved Hostname (HOSTNAME_SETTING)
 * @return array[] name, line, icon, tone, href
 */
function pg_general_site_values($redirect, $secure, $hostname = '')
{
    // The same answer page requests get: a request on another name would
    // be sent to this Hostname.
    $redirects = $redirect
        && (pg_main_host_redirect_url(true, 'GET', 'pg-other-host.invalid', (string) $hostname, '/', 'https://') !== '');

    if ($redirects) {
        $redirect_line = lang('Redirected to the site address.');
    } elseif ($redirect) {
        $redirect_line = lang('Switched on, but no usable Hostname is saved: nothing is redirected.');
    } else {
        $redirect_line = lang('Not redirected: each name opens the pages as it is.');
    }

    return array(
        array(
            'name' => lang('Other host names'),
            'line' => $redirect_line,
            'icon' => 'bi-signpost-split',
            'tone' => ($redirect && !$redirects) ? 'amber' : 'blue',
            'href' => '#settings/seo/pgset-seo',
        ),
        array(
            'name' => lang('HTTPS'),
            'line' => $secure ? lang('Secure Mode is on: pages open over HTTPS.') : lang('Secure Mode is off: pages open over HTTP.'),
            'icon' => $secure ? 'bi-lock' : 'bi-unlock',
            'tone' => $secure ? 'teal' : 'amber',
            'href' => '#settings/firewall/pgset-headers',
        ),
    );
}

/**
 * Software's line: whether a licence key is set, what the licence check makes
 * of the Hostname, and verbose database errors while they are on, as visitors
 * then see them. A Hostname the check refuses fails every check: the row asks
 * for attention, as the card inside warns.
 *
 * @param bool   $key_set      a subscription key is saved
 * @param bool   $verbose      Verbose database errors is on
 * @param string $site_warning pg_license_site_warning() of the Hostname:
 *                             '', 'local' or 'none'
 * @return array line, pill, attention
 */
function pg_general_fold_software($key_set, $verbose, $site_warning = '')
{
    $line = $key_set ? lang('Licence set') : lang('No licence key');
    $pill = null;
    $attention = false;

    if ($key_set && ($site_warning === 'none')) {
        $line .= ' · ' . lang('the Hostname fails the licence check');
        $pill = array(lang('Check fails'), 'pg-tone-amber');
        $attention = true;
    } elseif ($key_set && ($site_warning === 'local')) {
        $line .= ' · ' . lang('the Hostname is known only on this network');
        $pill = array(lang('Local hostname'), 'pg-tone-amber');
    }

    if ($verbose) {
        $line .= ' · ' . lang('verbose database errors on');
    }

    return array('line' => $line, 'pill' => $pill, 'attention' => $attention);
}

/**
 * Date and time's line: the time zone and today's date in the chosen format.
 *
 * @param string $zone        the site's time zone, as PHP names it
 * @param string $date_format month_day or day_month
 * @param int    $timestamp   now
 * @return array line, pill, attention
 */
function pg_general_fold_datetime($zone, $date_format, $timestamp)
{
    $date = date(($date_format === 'month_day') ? 'n/j/Y' : 'j/n/Y', (int) $timestamp);
    $zone = trim((string) $zone);

    return array(
        'line'      => (($zone !== '') ? $zone . ', ' : '') . $date,
        'pill'      => null,
        'attention' => false,
    );
}
