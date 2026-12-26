<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The addresses the site sends from, and the domains among them that the
// Sending domain card's own records do not cover. The card checks one domain
// (pg_mail_sending_domain()), while a form, a campaign profile or the site's
// own address may be at another one, whose mail is then refused or filed as
// junk with nothing on the screen saying so.
//
// Loaded by the E-mail sending tab, after mail_domain_health.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How many domains beside the sending domain are looked up on one view: each
// one is several DNS queries, made while the screen waits.
const PG_MAIL_SENDER_DOMAINS_MAX = 5;

/**
 * Every address the site is set to send from.
 *
 * @return array of address, kind (system, campaign), place (where it is
 *               set), site (true for the Support E-mail Address)
 */
function pg_mail_sender_addresses()
{
    $senders = array(
        array('address' => defined('EMAIL_ADDRESS') ? (string) EMAIL_ADDRESS : '', 'kind' => 'system', 'place' => lang('Support E-mail Address'), 'site' => true),
    );

    if (defined('ECOMMERCE') && (ECOMMERCE === true) && defined('ECOMMERCE_EMAIL_ADDRESS')) {
        $senders[] = array('address' => (string) ECOMMERCE_EMAIL_ADDRESS, 'kind' => 'system', 'place' => lang('Commerce e-mail address'), 'site' => false);
    }

    $forms = db_items(
        "SELECT page.page_name AS name, custom_form_pages.submitter_email_from_email_address AS address
        FROM custom_form_pages
        INNER JOIN page ON page.page_id = custom_form_pages.page_id
        WHERE
            (page.page_type = 'custom form')
            AND (custom_form_pages.submitter_email = 1)
            AND (custom_form_pages.submitter_email_from_email_address != '')
        ORDER BY page.page_name");

    foreach ($forms as $form) {
        $senders[] = array('address' => (string) $form['address'], 'kind' => 'system', 'place' => lang(array('string' => 'Form: {var:1}', 'vars' => array($form['name']))), 'site' => false);
    }

    $profiles = db_items(
        "SELECT name, from_email_address AS address
        FROM email_campaign_profiles
        WHERE (enabled = 1) AND (from_email_address != '')
        ORDER BY name");

    foreach ($profiles as $profile) {
        $senders[] = array('address' => (string) $profile['address'], 'kind' => 'campaign', 'place' => lang(array('string' => 'Campaign profile: {var:1}', 'vars' => array($profile['name']))), 'site' => false);
    }

    // The campaigns still to be sent; an automatic one may be many rows of
    // the same subject. The address by its bytes: two may differ by an accent.
    $campaigns = db_items(
        "SELECT DISTINCT subject, CAST(from_email_address AS BINARY) AS address
        FROM email_campaigns
        WHERE (status IN ('ready', 'paused')) AND (from_email_address != '')
        ORDER BY subject
        LIMIT 500");

    foreach ($campaigns as $campaign) {
        $senders[] = array('address' => (string) $campaign['address'], 'kind' => 'campaign', 'place' => lang(array('string' => 'Campaign: {var:1}', 'vars' => array($campaign['subject']))), 'site' => false);
    }

    return $senders;
}

/**
 * The senders at a domain other than the sending domain, grouped by
 * domain. One domain above the other counts as the same: SPF and DKIM pass
 * DMARC that way. Pure.
 *
 * @param array  $senders pg_mail_sender_addresses()
 * @param string $domain  pg_mail_sending_domain()
 * @param array  $own     kind => false when that kind leaves through a
 *                        connected account, which sends as itself
 * @return array domain => domain, kinds, places, site
 */
function pg_mail_sender_domains($senders, $domain, $own)
{
    $domain = strtolower(trim((string) $domain));
    $outside = array();

    if ($domain === '') {
        return $outside;
    }

    foreach ($senders as $sender) {
        $address = strtolower(trim((string) $sender['address']));

        if (empty($own[$sender['kind']]) || !filter_var($address, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $at = substr((string) strrchr($address, '@'), 1);

        if (($at === $domain) || (substr($at, -strlen('.' . $domain)) === '.' . $domain) || (substr($domain, -strlen('.' . $at)) === '.' . $at)) {
            continue;
        }

        if (!isset($outside[$at])) {
            $outside[$at] = array('domain' => $at, 'kinds' => array(), 'places' => array(), 'site' => false);
        }

        foreach (array('kinds' => $sender['kind'], 'places' => $sender['place']) as $list => $name) {
            if (!in_array($name, $outside[$at][$list], true)) {
                $outside[$at][$list][] = $name;
            }
        }

        $outside[$at]['site'] = $outside[$at]['site'] || !empty($sender['site']);
    }

    return $outside;
}

/**
 * The SPF line of a domain two kinds of mail may leave from through different
 * servers: a domain has one SPF record, so the record offered names both. Pure.
 *
 * @param string[]|null $records  the domain's TXT records
 * @param array[]       $expected pg_mail_spf_expected() of each kind's way
 * @param string        $domain
 * @return array pg_mail_dns_line()
 */
function pg_mail_sender_domain_spf($records, $expected, $domain)
{
    $line = null;

    foreach ($expected as $one) {
        if ($line === null) {
            $line = pg_mail_spf_check($records, $one, $domain);
            continue;
        }

        // The record offered so far is what the next server is looked for in.
        $next = pg_mail_spf_check(($line['copy'] !== '') ? array($line['copy']) : $records, $one, $domain);

        if ($line['state'] === 'ok') {
            $line = $next;
        } elseif ($next['copy'] !== '') {
            $line['copy'] = $next['copy'];
        }
    }

    return $line;
}

/**
 * Judges one such domain by its own SPF and DMARC records. The site signs
 * with one domain's key: for the site's own address that is worth a line
 * even when the records are good, as every system e-mail leaves with it.
 *
 * @param array    $group    one of pg_mail_sender_domains()
 * @param array[]  $expected pg_mail_spf_expected() of each of its kinds' way
 * @param string   $signed   the domain the site signs with, '' when it does
 *                           not sign
 * @param callable $lookup   pg_mail_dns_txt()
 * @param callable $answers  pg_mail_dns_answers()
 * @return array the group with state (ok, warning, error, unknown), text
 *               and copy (the SPF record to publish, '')
 */
function pg_mail_sender_domain_judge($group, $expected, $signed, $lookup = 'pg_mail_dns_txt', $answers = 'pg_mail_dns_answers')
{
    $domain = $group['domain'];

    if (!call_user_func($answers, $domain)) {
        return array('state' => 'unknown', 'text' => pg_mail_dns_line_text('spf', pg_mail_dns_line('unknown', 'lookup')), 'copy' => '') + $group;
    }

    $lines = array(
        'spf'   => pg_mail_sender_domain_spf(call_user_func($lookup, $domain), $expected, $domain),
        'dmarc' => pg_mail_dmarc_find($domain, '', $lookup),
    );
    $rank = array('ok' => 0, 'unknown' => 1, 'warning' => 2, 'error' => 3);
    $state = 'ok';
    $texts = array();

    foreach ($lines as $record => $line) {
        // A policy of none stops no mail.
        $judged = ($line['reason'] === 'none_policy') ? 'ok' : $line['state'];
        $state = ($rank[$judged] > $rank[$state]) ? $judged : $state;
        $texts[] = strtoupper($record) . ': ' . pg_mail_dns_line_text($record, $line);
    }

    if (($signed !== '') && !empty($group['site'])) {
        $state = ($rank['warning'] > $rank[$state]) ? 'warning' : $state;
        $texts[] = lang(array('string' => 'DKIM: signed for {var:1}, not for this domain. Change the domain in the DKIM row.', 'vars' => array($signed)));
    }

    return array('state' => $state, 'text' => implode(' ', $texts), 'copy' => $lines['spf']['copy']) + $group;
}

/**
 * The other sender domains of the site, looked up now, for
 * pg_mail_domain_health_card() and the row's line.
 *
 * @param array $health pg_mail_domain_health()
 * @param array $ways   system, campaign => pg_mail_way_read()
 * @return array others (pg_mail_sender_domain_judge() each), others_left (how
 *               many more there are, not looked up)
 */
function pg_mail_sender_domains_health($health, $ways)
{
    $expected = array();
    $own = array();

    foreach (array('system', 'campaign') as $kind) {
        // Campaigns that leave the same way as system e-mail use its server.
        $way = $ways[$kind]['way'];
        $own[$kind] = in_array($way, array('service', 'server', 'mail'), true);
        $expected[$kind] = ($way === 'service') ? pg_mail_spf_expected($health['transport'], '') : pg_mail_spf_expected('smtp', ($way === 'server') ? $ways[$kind]['short'] : '');
    }

    $groups = pg_mail_sender_domains(pg_mail_sender_addresses(), $health['domain'], $own);
    $signs = file_exists(FILE_DIRECTORY_PATH . '/dkim.key') && ($ways['system']['way'] !== 'service');
    $others = array();

    foreach (array_slice($groups, 0, PG_MAIL_SENDER_DOMAINS_MAX) as $group) {
        $others[] = pg_mail_sender_domain_judge($group, array_values(array_intersect_key($expected, array_flip($group['kinds']))), $signs ? $health['domain'] : '');
    }

    return array('others' => $others, 'others_left' => max(0, count($groups) - count($others)));
}

/**
 * The card's rows of the other sender domains.
 *
 * @param array $others pg_mail_sender_domains_health()'s others
 * @param int   $left   its others_left
 * @return string HTML
 */
function pg_mail_sender_domain_rows($others, $left)
{
    $rows = '';

    foreach ($others as $i => $other) {
        $id = 'mail_domain_other_' . (int) $i;
        $places = array_slice($other['places'], 0, 3);
        $more = count($other['places']) - count($places);

        if ($more > 0) {
            $places[] = lang(array('string' => '{var:1} more', 'vars' => array($more)));
        }

        $rows .= '
            <div class="pg-list-row"><span class="pg-icon-tile pg-tone-team" aria-hidden="true"><span class="bi bi-at"></span></span>
                <div class="pg-list-row-main">
                    <div class="pg-list-row-head pg-list-row-head-wrap"><span class="pg-list-row-title text-break">' . h(lang(array('string' => 'Also sends from {var:1}', 'vars' => array($other['domain'])))) . '</span>' . pg_mail_health_badge($other['state']) . '</div>
                    <div class="pg-text-meta text-break">' . h(implode(' · ', $places)) . '</div>
                    <div class="pg-text-2 mt-1">' . h($other['text']) . '</div>'
            . (($other['copy'] !== '') ? pg_mail_domain_copy_field($id, $other['copy']) : '') . '
                </div>
            </div>';
    }

    if ($left > 0) {
        $rows .= '
            <div class="pg-text-meta">' . h(lang(array('string' => '{var:1} more sender domain(s) are not checked here.', 'vars' => array((int) $left)))) . '</div>';
    }

    return $rows;
}

/**
 * The Sending domain row's line and pill, with the other sender domains whose
 * records are not good named beside the checked domain's. Pure.
 *
 * @param array $fold   pg_mail_sending_fold_domain()
 * @param array $health pg_mail_domain_health() with others
 * @return array $fold, its line and pill changed when one is to be checked
 */
function pg_mail_sender_domains_fold($fold, $health)
{
    $look = array();

    foreach (array('spf' => 'SPF', 'dkim' => 'DKIM', 'dmarc' => 'DMARC') as $record => $name) {
        if (in_array($health[$record]['state'] ?? 'unknown', array('warning', 'error'), true)) {
            $look[] = $name;
        }
    }

    $records = count($look);

    foreach ($health['others'] as $other) {
        if (in_array($other['state'], array('warning', 'error'), true) && !in_array($other['domain'], $look, true)) {
            $look[] = $other['domain'];
        }
    }

    if (count($look) === $records) {
        return $fold;
    }

    return array(
        'line' => lang(array('string' => '{var:1} · {var:2} to check', 'vars' => array($health['domain'], implode(', ', $look)))),
        'pill' => array(lang(array('string' => '{var:1} to check', 'vars' => count($look))), 'pg-tone-amber'),
    ) + $fold;
}
