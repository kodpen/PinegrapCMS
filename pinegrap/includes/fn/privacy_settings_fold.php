<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Visitors and privacy as folded rows
 * (includes/settings/fold.php): the rows' order, names and icons, and each
 * part's one line of state with its pill. The pg_privacy_fold_<part>()
 * lines are pure but for lang(); includes/settings/privacy.php reads the
 * facts they take.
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
function pg_privacy_fold_order()
{
    return array('analytics', 'retention', 'cookies', 'interest-score', 'location-database', 'legal', 'kvkk', 'a11y-statement', 'privacy-centre');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_privacy_fold_order()
 * @return array name, icon, tone
 */
function pg_privacy_fold_face($key)
{
    switch ($key) {
        case 'analytics':
            return array('name' => lang('Visitor tracking'), 'icon' => 'bi-graph-up', 'tone' => 'pg-tone-blue');
        case 'retention':
            return array('name' => lang('How long we keep data'), 'icon' => 'bi-hourglass-split', 'tone' => 'pg-tone-violet');
        case 'cookies':
            return array('name' => lang('Cookie consent'), 'icon' => 'bi-cookie', 'tone' => 'pg-tone-amber');
        case 'interest-score':
            return array('name' => lang('Interest score'), 'icon' => 'bi-fire', 'tone' => 'pg-tone-rose');
        case 'location-database':
            return array('name' => lang('Location database'), 'icon' => 'bi-geo-alt', 'tone' => 'pg-tone-teal');
        case 'legal':
            return array('name' => lang('Legal documents'), 'icon' => 'bi-file-earmark-text', 'tone' => 'pg-tone-shop');
        case 'kvkk':
            return array('name' => lang('KVKK notice'), 'icon' => 'bi-shield-lock', 'tone' => 'pg-tone-violet');
        case 'a11y-statement':
            return array('name' => lang('Accessibility statement'), 'icon' => 'bi-universal-access', 'tone' => 'pg-tone-teal');
        default:
            return array('name' => lang('Privacy centre'), 'icon' => 'bi-person-lock', 'tone' => '');
    }
}

/**
 * The On or Off pill of a part one switch turns on.
 *
 * @param bool $on
 * @return array words, tone class
 */
function pg_privacy_fold_switch_pill($on)
{
    return $on ? array(lang('On'), 'pg-tone-teal') : array(lang('Off'), 'pg-tone-gray');
}

/**
 * The help under "Ask visitors for cookie consent". While Google Analytics
 * measures refusing visitors without cookies (pg_ga_cookieless_active()),
 * the help says only its cookies wait for consent, that the IP address and
 * browser details still reach Google, and leads to Google Analytics' page of
 * Connections. HTML; pure but for lang().
 *
 * @param bool   $ga_cookieless refusing visitors are measured without cookies
 * @param string $ga_url        Google Analytics' page of Connections
 * @return string
 */
function pg_privacy_cookie_consent_help($ga_cookieless, $ga_url)
{
    if (!$ga_cookieless) {
        return lang('A small notice in the bottom-left corner lists the cookies the site uses. Necessary cookies are always on; Google Analytics, the visitor statistics cookies and the referral cookie start only after the visitor allows them. Turned off, every cookie is set as before.');
    }

    return h(lang('A small notice in the bottom-left corner lists the cookies the site uses. Necessary cookies are always on; the Google Analytics cookies, the visitor statistics cookies and the referral cookie are set only after the visitor allows them. Turned off, every cookie is set as before.'))
        . ' ' . h(lang('Google Analytics also measures visitors who refuse, without cookies: their IP address and browser details reach Google.'))
        . ' <a href="' . h($ga_url) . '">' . h(lang('Manage in Connections')) . '</a>';
}

/**
 * The line that says why the "Ask visitors for cookie consent" switch is
 * missing: the cookie-notice lists of content blockers hide an element with
 * its id. Shown while the browser draws no switch; its box is looked at when
 * the card is drawn and each time the row opens or the box changes. HTML;
 * pure but for lang().
 *
 * @return string
 */
function pg_privacy_cookie_switch_hidden_note()
{
    return '<div class="alert theme-warning mt-3 mb-0 py-3 small" id="cookie_switch_hidden" role="status" hidden>'
        . h(lang('Your browser hides this switch: an ad blocker, for example, takes it for a cookie notice. Allow this site in it, then reload the page.'))
        . '</div>
<script>(function () {
    var box = document.getElementById("cookie_consent");
    var note = document.getElementById("cookie_switch_hidden");

    if (!box || !note) {
        return;
    }

    function look() {
        note.hidden = (window.getComputedStyle(box).display !== "none");
    }

    look();

    if (window.ResizeObserver) {
        var watch = new window.ResizeObserver(look);

        watch.observe(box);
        watch.observe(box.parentNode);
    }
})();</script>';
}

/**
 * The help under "Hold video players until consent": what the switch does,
 * and while it is off beside the notice, that players do not wait. HTML;
 * pure but for lang().
 *
 * @param bool $consent the cookie notice is on
 * @param bool $on      the switch
 * @return string
 */
function pg_privacy_cookie_players_help($consent, $on)
{
    $help = h(lang('Until the visitor allows its category, a YouTube or Vimeo player shows a box with "Play the video" in its place. Works while the cookie notice is on.'));

    return ($consent && !$on)
        ? $help . ' ' . h(lang('It is off now: players load, and set their cookies, before the visitor answers.'))
        : $help;
}

/**
 * Visitor tracking's line: whether visits are recorded, and Google
 * Analytics when it is connected.
 *
 * @param bool $on           the Record visits switch
 * @param array|null $ga    Google Analytics' two-part state
 *                          (pg_ga_two_part_state()), null when not read
 * @param bool $ga_cookieless refusing visitors are measured without cookies
 * @return array line, pill, attention
 */
function pg_privacy_fold_tracking($on, $ga = null, $ga_cookieless = false)
{
    $line = $on ? lang('Visits are recorded') : lang('Visits are not recorded');

    // Named only while the tag or the figures' account is set up.
    if (is_array($ga) && isset($ga['state'], $ga['text']) && ($ga['state'] !== 'not_connected')) {
        $line .= ' · Google Analytics: ' . $ga['text'];

        // Refusing visitors are measured without cookies (pg_ga_cookieless_active()).
        if ($ga_cookieless) {
            $line .= ' · ' . lang('without cookies on refusal');
        }
    }

    return array('line' => $line, 'pill' => pg_privacy_fold_switch_pill($on), 'attention' => false);
}

/**
 * How long we keep data's line: the visitor records' period and when their
 * IP addresses go; without those fields, what the row shows. An IP period
 * at or past a records period never applies: the record, and its address,
 * is removed first.
 *
 * @param int|null $records_days the visitor records' days (0: no limit), null
 *                               before the column exists
 * @param int|null $ip_days      the days after which IP addresses go (0:
 *                               with the record), null before the column
 * @return array line, pill, attention
 */
function pg_privacy_fold_retention($records_days, $ip_days)
{
    if ($records_days === null) {
        $line = lang('Every period the site applies, and where each is set');
    } else {
        $records_days = (int) $records_days;
        $line = ($records_days > 0)
            ? lang(array('string' => 'Visitor records kept {var:1} day{suffix:1}', 'vars' => $records_days, 'suffix' => array(($records_days === 1) ? '' : 's')))
            : lang('Visitor records kept until deleted');

        if ($ip_days !== null) {
            $ip_days = (int) $ip_days;
            $ip_early = ($ip_days > 0) && (($records_days === 0) || ($ip_days < $records_days));
            $line .= ' · ' . ($ip_early
                ? lang(array('string' => 'IP addresses removed after {var:1} day{suffix:1}', 'vars' => $ip_days, 'suffix' => array(($ip_days === 1) ? '' : 's')))
                : lang('IP addresses kept with the record'));
        }
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * Cookie consent's line.
 *
 * @param bool $on
 * @return array line, pill, attention
 */
function pg_privacy_fold_cookies($on)
{
    return array(
        'line'      => $on ? lang('Visitors choose which cookies are set') : lang('Every cookie is set without asking'),
        'pill'      => pg_privacy_fold_switch_pill($on),
        'attention' => false,
    );
}

/**
 * Interest score's line: from which score a contact is hot while the
 * journey is recorded, which needs visitor tracking and the cookie notice
 * (a browser is followed only after its marketing yes).
 *
 * @param bool $tracking  visitor tracking on
 * @param bool $consent   the cookie notice on
 * @param int  $threshold the hot threshold
 * @return array line, pill, attention
 */
function pg_privacy_fold_interest($tracking, $consent, $threshold)
{
    $on = $tracking && $consent;

    return array(
        'line'      => $on ? lang(array('string' => 'Hot from a score of {var:1}', 'vars' => array((int) $threshold))) : lang('Needs visitor tracking and the cookie notice'),
        'pill'      => pg_privacy_fold_switch_pill($on),
        'attention' => false,
    );
}

/**
 * The location database's line: which month's list the site holds and when
 * it was downloaded; without one, whether a setting needs it. Nothing asks
 * for attention: the general job fetches a needed database by itself, and
 * behind Cloudflare the country comes without it.
 *
 * @param string $version the list's month, '' without a database
 * @param string $date    the day it was downloaded, as the site writes dates
 * @param bool   $needed  a setting reads the visitor's location (pg_geo_db_needed())
 * @return array line, pill, attention
 */
function pg_privacy_fold_location_database($version, $date, $needed)
{
    if ((string) $version !== '') {
        return array(
            'line'      => lang(array('string' => 'List of {var:1} · downloaded on {var:2}', 'vars' => array((string) $version, (string) $date))),
            'pill'      => array(lang('Ready'), 'pg-tone-teal'),
            'attention' => false,
        );
    }

    return array(
        'line'      => $needed ? lang('Not downloaded, and a setting needs it') : lang('Not downloaded; no setting needs it yet'),
        'pill'      => array(lang('Not ready'), $needed ? 'pg-tone-amber' : 'pg-tone-gray'),
        'attention' => false,
    );
}

/**
 * Legal documents' line. While they are on, a seller's address nobody typed
 * is what the line says, as the set-up card's Legal texts row does.
 *
 * @param bool        $on
 * @param string|null $address pg_organization_address_state(); the site's own
 *                             when null
 * @return array line, pill, attention
 */
function pg_privacy_fold_legal($on, $address = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    if ($address === null) {
        $own = pg_organization_address();
        $address = ($own === null) ? 'typed' : pg_organization_address_state($own);
    }

    if ($on && ($address !== 'typed')) {
        return array(
            'line'      => pg_organization_address_line($address),
            'pill'      => array(lang('On'), 'pg-tone-amber'),
            'attention' => true,
        );
    }

    return array(
        'line'      => $on ? lang('Customers accept both documents at checkout') : lang('The checkout asks for no document'),
        'pill'      => pg_privacy_fold_switch_pill($on),
        'attention' => false,
    );
}

/**
 * The KVKK notice's line: the page and the consent box; its own switch
 * decides whether they are shown (pg_legal_kvkk_settings()).
 *
 * @param bool   $on          the Show the KVKK notice switch
 * @param bool   $page_chosen a notice page is chosen
 * @param string $consent     the explicit consent sentence
 * @return array line, pill, attention
 */
function pg_privacy_fold_kvkk($on, $page_chosen, $consent)
{
    $has_consent = (trim((string) $consent) !== '');
    $line = ($page_chosen ? lang('Notice page chosen') : lang('No notice page'))
        . ' · ' . ($has_consent ? lang('a consent box') : lang('no consent box'));

    if (!$on) {
        $pill = pg_privacy_fold_switch_pill(false);
    } elseif ($page_chosen || $has_consent) {
        $pill = array(lang('In use'), 'pg-tone-teal');
    } else {
        $pill = array(lang('Not used'), 'pg-tone-gray');
    }

    return array('line' => $line, 'pill' => $pill, 'attention' => false);
}

/**
 * The accessibility statement's line: its date; without one, whether its
 * texts are filled, as the statement then carries the day it is shown.
 *
 * @param string $date   the statement's date as the site writes dates, '' for none
 * @param bool   $filled one of the statement's texts is filled
 * @return array line, pill, attention
 */
function pg_privacy_fold_a11y($date, $filled = false)
{
    $date = (string) $date;

    if ($date !== '') {
        $line = lang(array('string' => 'Dated {var:1}', 'vars' => $date));
    } else {
        $line = $filled ? lang('Filled · dated the day it is shown') : lang('Not filled');
    }

    return array(
        'line'      => $line,
        'pill'      => null,
        'attention' => false,
    );
}

/**
 * The Privacy centre's line: the parts the centre holds, named short; the
 * opened row says each in a sentence.
 *
 * @return array line, pill, attention
 */
function pg_privacy_fold_centre()
{
    return array(
        'line'      => lang('Personal data inventory, retention rules and requests'),
        'pill'      => null,
        'attention' => false,
    );
}
