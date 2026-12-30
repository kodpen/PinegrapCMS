<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which of the addresses under "Report to" may get the Site
 * keeper's mails now. One that belongs to an account of the site, or did when
 * it was entered, gets them only while that account is open and may see the
 * keeper's screen; one that was nobody's is outside the site and gets them.
 * Whose an address was is kept in the keeper's report, beside the addresses.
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
 * What an address is now. Pure.
 *
 * @param int[]    $accounts the accounts that have it now
 * @param int[]    $people   those who may see the keeper's screen
 * @param int|null $whose    the account it had when it was entered, 0 for
 *                           nobody's, null where that is not known
 * @return string member | outside, which get the mails; closed (its account
 *                may not) | gone (its account is no longer there)
 */
function ws_keeper_reader_state($accounts, $people, $whose)
{
    if ($accounts) {
        return array_intersect(array_map('intval', $accounts), array_map('intval', $people)) ? 'member' : 'closed';
    }

    return ($whose === 0) ? 'outside' : 'gone';
}

/**
 * The accounts that have an address, closed ones too.
 *
 * @param string $address
 * @return int[]
 */
function ws_keeper_reader_accounts($address)
{
    return array_map('intval', (array) db_values("SELECT user_id FROM user WHERE " . pg_email_address_sql('user_email', $address) . " ORDER BY user_id"));
}

/**
 * Each of the addresses with its state, asked at every sending.
 *
 * @param string[] $to
 * @param mixed    $whose the report's, address => account
 * @return array address => ws_keeper_reader_state()
 */
function ws_keeper_readers($to, $whose)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    $people = $to ? ws_site_keeper_administrators() : array();
    $out = array();

    foreach ($to as $address) {
        $was = is_array($whose) ? ($whose[$address] ?? null) : null;
        $out[$address] = ws_keeper_reader_state(ws_keeper_reader_accounts($address), $people, is_int($was) ? $was : null);
    }

    return $out;
}

/**
 * Those of the addresses that may get a mail now.
 *
 * @param string[] $to
 * @param mixed    $whose
 * @return string[]
 */
function ws_keeper_readers_open($to, $whose)
{
    return array_map('strval', array_keys(array_intersect(ws_keeper_readers($to, $whose), array('member', 'outside'))));
}

/**
 * Whose the addresses are, as they are written: one that stood there keeps
 * what is known of it, a new one is looked up.
 *
 * @param string[] $to
 * @param array    $kept the report as it stands
 * @return array address => account, 0 for nobody's
 */
function ws_keeper_readers_whose($to, $kept)
{
    $stood = is_array($kept['to'] ?? null) ? $kept['to'] : array();
    $whose = is_array($kept['whose'] ?? null) ? $kept['whose'] : array();
    $out = array();

    foreach ($to as $address) {
        if (is_int($whose[$address] ?? null)) {
            $out[$address] = $whose[$address];
            continue;
        }

        $account = ws_keeper_reader_accounts($address)[0] ?? 0;

        // One that stood there with nothing known of it waits for a yes.
        if (($account > 0) || !in_array($address, $stood, true)) {
            $out[$address] = $account;
        }
    }

    return $out;
}

/**
 * An administrator's yes to an address whose account is gone: from now on it
 * is one outside the site.
 *
 * @param array|null $viewer
 * @param mixed      $address
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_reader_yes($viewer, $address, $now)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $keeper = ws_site_keeper();
    $was = !empty($keeper['living']) ? (string) db_value("SELECT report FROM ws_site_keepers WHERE id = '" . (int) $keeper['id'] . "'") : '';
    $report = json_decode($was, true);
    $to = is_array($report['to'] ?? null) ? $report['to'] : array();

    if (!is_string($address) || !in_array($address, $to, true) || (ws_keeper_readers(array($address), $report['whose'] ?? null)[$address] !== 'gone')) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    $report['whose'] = array($address => 0) + (is_array($report['whose'] ?? null) ? $report['whose'] : array());
    db_q("UPDATE ws_site_keepers SET report = ?, updated_by = ?, updated_at = ? WHERE id = ? AND living = 1 AND COALESCE(report, '') = ?",
        array((string) json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $viewer['id'], (int) $now, $keeper['id'], $was));

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    log_activity(lang('an address outside the site was allowed for the Site keeper\'s mails'));

    return array('ok' => true, 'error' => '');
}

/**
 * The addresses as the "Report" card shows them: who is outside the site, and
 * who gets nothing and why. Pure but for lang().
 *
 * @param array $readers ws_keeper_readers()
 * @return string HTML
 */
function ws_keeper_readers_html($readers)
{
    $said = array(
        'outside' => lang('Outside the site'),
        'closed'  => lang('Gets no mail: its account is closed or may not open the Site keeper.'),
        'gone'    => lang('Gets no mail: the account it belonged to is no longer there.'),
    );
    $html = '';

    foreach ($readers as $address => $state) {
        $html .= '<div class="mb-2 text-break">' . h($address) . (isset($said[$state]) ? ' <span class="pg-text-2">· ' . h($said[$state]) . '</span>' : '')
            . (($state === 'gone') ? '<div class="mt-1"><button type="button" class="pg-button pg-button-quiet" data-ws-keeper-do="ws_site_keeper_report" data-key="' . h($address) . '" data-title="' . h(lang('Send the mails to this address?'))
                . '" data-message="' . h(lang(array('string' => '{var:1} is no account of this site any more. It gets the duties\' names and figures by e-mail from now on.', 'vars' => $address))) . '" data-confirm="' . h(lang('Send')) . '" data-variant="primary">'
                . h(lang('Send there all the same')) . '</button></div>' : '') . '</div>';
    }

    return ($html !== '') ? $html : h(lang('None'));
}
