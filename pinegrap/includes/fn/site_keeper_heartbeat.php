<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site keeper's heartbeat: a site whose job.php stopped cannot tell
 * anybody, so the licence service hears from a site with a keeper every two
 * hours that it is up, with a count of the keeper's runs and nothing of the
 * site's content. A person may ask the service to mail the keeper's "Report
 * to" addresses once when the site falls silent. Only then do those
 * addresses leave the site, and an empty list tells the service to forget
 * them once that is over. The request is the licence check's own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

define('PG_KEEPER_BEAT_ROW', 'ws_site_keeper_heartbeat');

/** Seconds between two beats, and until one that was not taken is tried again. */
define('PG_KEEPER_BEAT', 7200);
define('PG_KEEPER_BEAT_AGAIN', 1800);

/**
 * What the service keeps: this many addresses, each plain ASCII. It refuses a
 * body over 4 KB, so the list ends before it is this many bytes of JSON.
 */
define('PG_KEEPER_BEAT_ADDRESSES', 20);
define('PG_KEEPER_BEAT_BYTES', 3000);

// What the site keeps of it: whether a person asked for the mail, whether the
// service holds addresses now, and when the last beat went. Pure.
function pg_keeper_beat_state($text)
{
    $kept = json_decode((string) $text, true);

    return array('on' => !empty($kept['on']), 'told' => !empty($kept['told']), 'last' => (int) ($kept['last'] ?? 0));
}

// The report addresses as the service keeps them, in their order: those that
// are sent, a domain with other letters in its xn-- form, and those left out,
// for their letters or because the list is full. $idn: whether intl may be
// used, null asks PHP. Pure.
function pg_keeper_beat_addresses($addresses, $idn = null)
{
    $out = array('sent' => array(), 'letters' => array(), 'more' => array());

    foreach ($addresses as $address) {
        $sent = pg_email_one_spelling($address, $idn);

        if (preg_match('/^[\x21-\x7E]+$/D', $sent) !== 1) {
            $out['letters'][] = $address;
        } elseif (!in_array($sent, $out['sent'], true)) {
            // Once one is too many the rest is too: a shorter one further
            // down is not told before it.
            if ($out['more'] || (count($out['sent']) >= PG_KEEPER_BEAT_ADDRESSES)
                || (strlen((string) json_encode(array_merge($out['sent'], array($sent)))) > PG_KEEPER_BEAT_BYTES)) {
                $out['more'][] = $address;
            } else {
                $out['sent'][] = $sent;
            }
        }
    }

    return $out;
}

// The field `keeper` of the licence check: whether a keeper is at work, its
// runs since the last beat and, where a person asked for the mail, whom to
// tell. While the service holds addresses it should not have any more, an
// empty list. Null for a site that has nothing to say. Pure.
function pg_keeper_beat_part($state, $works, $runs, $addresses)
{
    if (!$works && !$state['told']) {
        return null;
    }

    $addresses = pg_keeper_beat_addresses($addresses)['sent'];
    $part = array('active' => (bool) $works, 'runs' => $works ? max(0, (int) $runs) : 0);

    if ($works && $state['on'] && $addresses) {
        $part['notify'] = $addresses;
    } elseif ($state['told']) {
        $part['notify'] = array();
    }

    return $part;
}

// That field now. A site that never had a keeper pays one small read at a
// licence check.
function pg_keeper_beat_now($now)
{
    $works = pg_site_keeper_works();
    $state = pg_keeper_beat_state(pg_config_text(PG_KEEPER_BEAT_ROW));
    $addresses = array();
    $runs = 0;

    if ($works) {
        $runs = (int) db_value("SELECT COUNT(*) FROM ws_flow_runs r INNER JOIN ws_flows f ON f.id = r.flow_id AND f.owner_id = '" . PG_SITE_KEEPER_ID . "'
            WHERE r.started_at > '" . max($state['last'], (int) $now - 86400) . "'");

        if ($state['on']) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
            $addresses = ws_keeper_report_to(ws_site_keeper());
        }
    }

    return pg_keeper_beat_part($state, $works, $runs, $addresses);
}

// Keeps what the service took: an answer of the licence check to a body with
// the field. Without one the next beat comes sooner and says it again.
function pg_keeper_beat_done($part, $taken, $now)
{
    if (!is_array($part)) {
        return;
    }

    $text = pg_config_text(PG_KEEPER_BEAT_ROW);
    $state = pg_keeper_beat_state($text);
    $state['last'] = $taken ? (int) $now : (int) $now - PG_KEEPER_BEAT + PG_KEEPER_BEAT_AGAIN;

    // Addresses that were sent may be held though no answer came back.
    if (isset($part['notify']) && ($taken || $part['notify'])) {
        $state['told'] = (bool) $part['notify'];
    }

    pg_config_text_claim(PG_KEEPER_BEAT_ROW, $text, (string) json_encode($state));
}

// One beat when it is due (ws_site_keeper_look()).
function pg_keeper_beat($now)
{
    $state = pg_keeper_beat_state(pg_config_text(PG_KEEPER_BEAT_ROW));
    $key = defined('SUBSCRIPTION_KEY') ? pg_license_key_normalize(SUBSCRIPTION_KEY) : '';

    if ((($state['last'] <= (int) $now) && ($state['last'] > (int) $now - PG_KEEPER_BEAT)) || !pg_license_key_valid($key)) {
        return false;
    }

    $part = pg_keeper_beat_now($now);

    if ($part === null) {
        return false;
    }

    $answer = pg_vendor_api_request('POST', pg_vendor_api_url('/licenses/verify'), pg_license_v1_options($key, pg_vendor_api_version(), pg_update_channel(), $part));
    pg_keeper_beat_done($part, (int) $answer['status'] === 200, $now);

    return (int) $answer['status'] === 200;
}

// The sentences beside the switch: what leaves the site, to whom, for what,
// and which addresses are left out.
function pg_keeper_beat_text($addresses)
{
    $told = pg_keeper_beat_addresses($addresses);
    $text = lang(array(
        'string' => 'When this site has not been heard of for 6 hours, the licence service of Kodpen sends one mail to addresses under "Report to". For that these addresses leave this site and are kept there: {var:1}.',
        'vars'   => $told['sent'] ? implode(', ', $told['sent']) : lang('none yet'),
    ));

    if ($told['letters']) {
        $text .= ' ' . lang(array('string' => 'Left out, as the service takes only addresses in plain Latin letters: {var:1}.', 'vars' => implode(', ', $told['letters'])));
    }

    if ($told['more']) {
        $text .= ' ' . lang(array('string' => 'Left out, as the list is longer than the service takes: {var:1}.', 'vars' => implode(', ', $told['more'])));
    }

    return $text . ' ' . lang('A mail once sent stays in the service\'s mail log for 30 days, with its address.')
        . ' ' . lang('Off, only the number of the keeper\'s runs is sent. Turning it off, removing the Site keeper or emptying "Report to" tells the service to forget the addresses.');
}

// Turns the mail on or off; only an administrator. The licence is asked again
// on the next panel page, so the service hears of it at once; the answer
// before stays in the session for the case that none comes
// (pg_license_state_kept()).
function pg_keeper_beat_save($viewer, $on)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $text = pg_config_text(PG_KEEPER_BEAT_ROW);
    $next = (string) json_encode(array('on' => (bool) $on) + pg_keeper_beat_state($text));

    if (($next !== $text) && !pg_config_text_claim(PG_KEEPER_BEAT_ROW, $text, $next)) {
        return array('ok' => false, 'error' => lang('The Site keeper could not be saved. Try again.'));
    }

    // No session is open under cron, where PHP 7.1 warns at the name alone.
    if (isset($_SESSION['software']['settings']['license'])) {
        $_SESSION['software']['settings']['license']['last_check'] = 0;
    }

    return array('ok' => true, 'error' => '');
}
