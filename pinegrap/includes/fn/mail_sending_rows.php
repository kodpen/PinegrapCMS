<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings › E-mail › E-mail sending as folded rows
 * (includes/settings/mail_sending.php, includes/settings/fold.php): the
 * rows' order, names and icons, each row's line of state and pill, the
 * sentence that says how a kind of mail leaves today, the ways sheets of
 * system e-mail and of campaigns and what their choice posts, and the last
 * test's result.
 * Pure but for lang() and the two readers at the end.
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
 * The rows' keys in reading order.
 *
 * @return string[]
 */
function pg_mail_sending_fold_order()
{
    return array('leaves', 'domain', 'campaign', 'test');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_mail_sending_fold_order()
 * @return array name, icon, tone
 */
function pg_mail_sending_fold_face($key)
{
    switch ($key) {
        case 'leaves':
            return array('name' => lang('How e-mail leaves'), 'icon' => 'bi-send', 'tone' => 'pg-tone-blue');
        case 'domain':
            return array('name' => lang('Sending domain'), 'icon' => 'bi-patch-check', 'tone' => 'pg-tone-teal');
        case 'campaign':
            return array('name' => lang('Campaign mail'), 'icon' => 'bi-megaphone', 'tone' => 'pg-tone-violet');
        default:
            return array('name' => lang('Send a test'), 'icon' => 'bi-envelope-check', 'tone' => '');
    }
}

/**
 * How one kind of mail leaves today, in the order email() decides it: the
 * connected account chosen for the kind, the sending service switched on,
 * the kind's own mail server, PHP mail(). Campaigns set to leave the same
 * way as system e-mail take system e-mail's way.
 *
 * @param array $facts account (null, or label, provider, provider_label,
 *                     status), service (the label of the service that
 *                     sends, ''), host (the kind's server, ''), mail
 *                     (PHP mail() is there), same (system e-mail's
 *                     pg_mail_way_now() when campaigns follow it)
 * @return array way (google, microsoft, service, server, mail, none), short
 *               (the account, service or server; '' for none), sentence,
 *               ok (it leaves), ask (an account to connect again)
 */
function pg_mail_way_now($facts)
{
    if (isset($facts['same']) && is_array($facts['same'])) {
        $same = $facts['same'];

        if ($same['ok']) {
            $same['sentence'] = lang(array('string' => 'Leaves the same way as system e-mail, through {var:1}.', 'vars' => array($same['short'])));
        }

        return $same;
    }

    $account = $facts['account'] ?? null;

    if (is_array($account)) {
        $vars = array((string) $account['provider_label'], (string) $account['label']);

        if ((string) ($account['status'] ?? 'active') !== 'active') {
            return array('way' => (string) $account['provider'], 'short' => (string) $account['label'], 'ok' => false, 'ask' => true,
                'sentence' => lang(array('string' => 'The {var:1} account {var:2} must be connected again.', 'vars' => $vars)));
        }

        return array('way' => (string) $account['provider'], 'short' => (string) $account['label'], 'ok' => true, 'ask' => false,
            'sentence' => lang(array('string' => 'Leaves through the {var:1} account {var:2}.', 'vars' => $vars)));
    }

    if ((string) ($facts['service'] ?? '') !== '') {
        return array('way' => 'service', 'short' => (string) $facts['service'], 'ok' => true, 'ask' => false,
            'sentence' => lang(array('string' => 'Leaves through {var:1}.', 'vars' => array((string) $facts['service']))));
    }

    if ((string) ($facts['host'] ?? '') !== '') {
        return array('way' => 'server', 'short' => (string) $facts['host'], 'ok' => true, 'ask' => false,
            'sentence' => lang(array('string' => 'Leaves through the mail server {var:1}.', 'vars' => array((string) $facts['host']))));
    }

    if (!empty($facts['mail'])) {
        return array('way' => 'mail', 'short' => 'PHP mail()', 'ok' => true, 'ask' => false,
            'sentence' => lang('Leaves through PHP mail() on this server.'));
    }

    return array('way' => 'none', 'short' => '', 'ok' => false, 'ask' => false,
        'sentence' => lang('Cannot leave: no way to send is set up.'));
}

/**
 * The How e-mail leaves row's line and pill.
 *
 * @param array $system   pg_mail_way_now() of system e-mail
 * @param array $campaign pg_mail_way_now() of campaigns
 * @param bool  $ready    pg_mail_settings_ready()
 * @param string $missing pg_mail_settings_missing(): "password" names the
 *                        password a stored server lacks
 * @return array line, pill, attention
 */
function pg_mail_sending_fold_leaves($system, $campaign, $ready, $missing = '')
{
    if ($system['short'] === '') {
        $line = lang('No way to send is set up');
    } elseif (($system['way'] === $campaign['way']) && ($system['short'] === $campaign['short'])) {
        $line = lang(array('string' => 'System e-mail through {var:1} · campaigns the same way', 'vars' => array($system['short'])));
    } else {
        $line = lang(array('string' => 'System e-mail through {var:1} · campaigns through {var:2}', 'vars' => array($system['short'], ($campaign['short'] !== '') ? $campaign['short'] : lang('nothing'))));
    }

    if ($system['ask'] || $campaign['ask']) {
        return array('line' => $line, 'pill' => array(lang('Sign-in needed'), 'pg-tone-amber'), 'attention' => true);
    }

    if (!$ready && ($missing === 'password')) {
        return array('line' => $line, 'pill' => array(lang('Password missing'), 'pg-tone-amber'), 'attention' => true);
    }

    if (!$ready || !$system['ok']) {
        return array('line' => $line, 'pill' => array(lang('Not set up'), 'pg-tone-gray'), 'attention' => true);
    }

    return array('line' => $line, 'pill' => array(lang('Ready'), 'pg-tone-teal'), 'attention' => false);
}

/**
 * The Sending domain row's line and pill, from the DNS lookup.
 *
 * @param array $health pg_mail_domain_health(): domain, and spf, dkim, dmarc
 *                      each with its state (ok, warning, error, unknown)
 * @return array line, pill, attention
 */
function pg_mail_sending_fold_domain($health)
{
    $domain = (string) ($health['domain'] ?? '');
    $look = array();
    $known = 0;

    foreach (array('spf' => 'SPF', 'dkim' => 'DKIM', 'dmarc' => 'DMARC') as $record => $name) {
        $state = (string) ($health[$record]['state'] ?? 'unknown');

        $known += ($state !== 'unknown') ? 1 : 0;

        if (in_array($state, array('warning', 'error'), true)) {
            $look[] = $name;
        }
    }

    if ($look) {
        return array('line' => lang(array('string' => '{var:1} · {var:2} to check', 'vars' => array($domain, implode(', ', $look)))),
            'pill' => array(lang(array('string' => '{var:1} to check', 'vars' => count($look))), 'pg-tone-amber'), 'attention' => false);
    }

    if ($known === 0) {
        return array('line' => $domain, 'pill' => array(lang('Could not check'), 'pg-tone-gray'), 'attention' => false);
    }

    return array('line' => lang(array('string' => '{var:1} · SPF, DKIM and DMARC good', 'vars' => array($domain))),
        'pill' => array(lang('Good'), 'pg-tone-teal'), 'attention' => false);
}

/**
 * The Campaign mail row's line: the job, and how many it sends a run.
 *
 * @param bool       $on  the campaign job is switched on
 * @param int|string $max EMAIL_CAMPAIGN_JOB_NUMBER_OF_EMAILS
 * @param int        $waiting automatic e-mails that wait for the job
 * @return array line, pill, attention
 */
function pg_mail_sending_fold_campaign($on, $max, $waiting = 0)
{
    if (!$on && ((int) $waiting > 0)) {
        return array('line' => lang(array('string' => 'Scheduled sending off · {var:1} waiting', 'vars' => array(pg_format_number((int) $waiting, 0)))),
            'pill' => array(lang('Off'), 'pg-tone-amber'), 'attention' => true);
    }

    if (!$on) {
        return array('line' => lang('Scheduled sending off'), 'pill' => array(lang('Off'), 'pg-tone-gray'), 'attention' => false);
    }

    $line = ((int) $max > 0)
        ? lang(array('string' => 'Scheduled sending on · at most {var:1} a run', 'vars' => array((int) $max)))
        : lang('Scheduled sending on');

    return array('line' => $line, 'pill' => array(lang('On'), 'pg-tone-teal'), 'attention' => false);
}

/**
 * The last test e-mail as config_text keeps it.
 *
 * @param int    $time
 * @param bool   $ok     the server or service took it
 * @param string $reason why not
 * @return string JSON
 */
function pg_mail_test_result_encode($time, $ok, $reason)
{
    return (string) json_encode(array('time' => (int) $time, 'ok' => (bool) $ok, 'reason' => $ok ? '' : mb_substr((string) $reason, 0, 300, 'UTF-8')));
}

/**
 * The last test e-mail read back; null for none or a value that is not one.
 *
 * @param string $stored
 * @return array|null time, ok, reason
 */
function pg_mail_test_result_decode($stored)
{
    $value = json_decode((string) $stored, true);

    if (!is_array($value) || empty($value['time'])) {
        return null;
    }

    return array('time' => (int) $value['time'], 'ok' => !empty($value['ok']), 'reason' => (string) ($value['reason'] ?? ''));
}

/**
 * Where the test e-mail goes, as the Send a test card says it: the Support
 * E-mail Address, or, with none, the field to fill first. A blank address
 * takes no test. Pure.
 *
 * @param string $address EMAIL_ADDRESS
 * @return array ready (an address to send to), line (plain text), html (the
 *               line with General linked to the field)
 */
function pg_mail_test_recipient($address)
{
    $address = trim((string) $address);

    if ($address === '') {
        $string = 'No test can be sent yet: the test goes to the Support E-mail Address, which is set under {var:1}.';

        return array(
            'ready' => false,
            'line'  => lang(array('string' => $string, 'vars' => array(lang('General')))),
            'html'  => lang(array('string' => $string, 'vars' => array('<a href="#settings/general/pgset-organization">' . h(lang('General')) . '</a>'))),
        );
    }

    $line = lang(array('string' => 'The test goes to {var:1}.', 'vars' => array($address)));

    return array('ready' => true, 'line' => $line, 'html' => h($line));
}

/**
 * The Send a test row's line and pill, and the opened row's result line.
 *
 * @param array|null $last pg_mail_test_result_decode()
 * @param int        $now
 * @return array line, pill, attention, result (the opened row's sentence)
 */
function pg_mail_sending_fold_test($last, $now)
{
    if (!$last) {
        return array('line' => lang('No test sent yet'), 'pill' => null, 'attention' => false, 'result' => '');
    }

    $when = (date('Y-m-d', $last['time']) === date('Y-m-d', (int) $now)) ? pg_short_time_text($last['time'], 'time') : pg_short_time_text($last['time']);

    if ($last['ok']) {
        return array('line' => lang(array('string' => 'Last test {var:1} · accepted', 'vars' => array($when))), 'pill' => array(lang('Sent'), 'pg-tone-teal'), 'attention' => false,
            'result' => lang(array('string' => 'Last test {var:1}: accepted for delivery.', 'vars' => array($when))));
    }

    return array('line' => lang(array('string' => 'Last test {var:1} · not sent', 'vars' => array($when))), 'pill' => array(lang('Failed'), 'pg-tone-rose'), 'attention' => false,
        'result' => ($last['reason'] !== '') ? $last['reason'] : lang(array('string' => 'Last test {var:1}: not sent.', 'vars' => array($when))));
}

/**
 * The way the ways sheet of system e-mail starts on: the provider of the
 * account chosen for it, else a sending service when one is switched on,
 * else the mail server.
 *
 * @param array|null $account the account chosen for system e-mail
 * @param string     $service the service switched on, ''
 * @return string google, microsoft, service or server
 */
function pg_mail_way_chosen($account, $service)
{
    if (is_array($account) && in_array($account['provider'], array('google', 'microsoft'), true)) {
        return (string) $account['provider'];
    }

    return ($service !== '') ? 'service' : 'server';
}

/**
 * What a save of the ways sheet posts, from the way chosen: an account way
 * sends system e-mail from the account of its provider and leaves the
 * service as it is; a sending service sends without an account; the mail
 * server sends without an account or a service, as a service switched on
 * would take system e-mail before the server.
 *
 * @param array  $post     the request's fields, system_mail_way among them
 * @param string $enabled  the service switched on now, '' for none
 * @param array  $accounts account id => provider, the accounts for sending
 * @return array post (the fields to save), mark (null, or field, sentence)
 */
function pg_mail_way_post($post, $enabled, $accounts)
{
    $way = (string) ($post['system_mail_way'] ?? '');

    if (in_array($way, array('google', 'microsoft'), true)) {
        $id = (int) ($post['system_mail_connection'] ?? 0);

        if (!isset($accounts[$id]) || ($accounts[$id] !== $way)) {
            $sentence = ($way === 'google') ? lang('Choose a Google account, or connect one.') : lang('Choose a Microsoft account, or connect one.');

            return array('post' => $post, 'mark' => array('system_mail_way', $sentence));
        }

        $post['mail_transport'] = ($enabled !== '') ? $enabled : 'smtp';

        return array('post' => $post, 'mark' => null);
    }

    $post['system_mail_connection'] = '';

    if ($way !== 'service') {
        $post['mail_transport'] = 'smtp';
    }

    return array('post' => $post, 'mark' => null);
}

/**
 * The sending service an account way keeps switched on: the one switched on,
 * but only while it is the one that sends (complete, its key readable).
 * Campaigns without an account may use a service that sends; one that cannot
 * send takes no mail, and keeping it would ask the save for its missing
 * fields, which sit in the hidden "A sending service" pane. Pure.
 *
 * @param string $enabled pg_mail_way_enabled_service()
 * @param string $sends   pg_mail_transport(): the service that sends, or smtp
 * @return string the service to keep, '' for none
 */
function pg_mail_way_kept_service($enabled, $sends)
{
    return (((string) $enabled !== '') && ((string) $enabled === (string) $sends)) ? (string) $enabled : '';
}

/**
 * The way the ways sheet of campaigns starts on: the same way as system
 * e-mail when chosen, else the provider of the campaigns' account, else the
 * mail server when chosen, else a sending service when one is switched on
 * (it takes campaigns before their server), else the mail server.
 *
 * @param string     $stored  pg_mail_campaign_way()
 * @param array|null $account the account chosen for campaigns
 * @param string     $service the service switched on, ''
 * @return string system, google, microsoft, service or server
 */
function pg_mail_campaign_way_chosen($stored, $account, $service)
{
    if ($stored === 'system') {
        return 'system';
    }

    if (is_array($account) && in_array($account['provider'], array('google', 'microsoft'), true)) {
        return (string) $account['provider'];
    }

    if ($stored === 'server') {
        return 'server';
    }

    return ($service !== '') ? 'service' : 'server';
}

/**
 * What a save of the campaigns' ways sheet posts and stores. It runs after
 * pg_mail_way_post(), whose mail_transport says which service system e-mail
 * leaves a site with. An account way needs an account of its provider; a
 * sending service needs one switched on, as campaigns use system e-mail's;
 * every other way clears the campaigns' account. A site that never chose
 * (nothing stored) and saves the way the sheet started on stores nothing,
 * so its campaigns keep the order they always had.
 *
 * @param array  $post     the request's fields, campaign_mail_way and
 *                         campaign_mail_way_was among them
 * @param string $stored   pg_mail_campaign_way()
 * @param array  $accounts account id => provider, the accounts for sending
 * @return array post (the fields to save), mark (null, or field, sentence),
 *               store (the way to keep in config_text, null to leave it)
 */
function pg_mail_campaign_way_post($post, $stored, $accounts)
{
    $way = (string) ($post['campaign_mail_way'] ?? '');

    if (!in_array($way, array('system', 'google', 'microsoft', 'service', 'server'), true)) {
        return array('post' => $post, 'mark' => null, 'store' => null);
    }

    if (in_array($way, array('google', 'microsoft'), true)) {
        $id = (int) ($post['campaign_mail_connection'] ?? 0);

        if (!isset($accounts[$id]) || ($accounts[$id] !== $way)) {
            $sentence = ($way === 'google') ? lang('Choose a Google account, or connect one.') : lang('Choose a Microsoft account, or connect one.');

            return array('post' => $post, 'mark' => array('campaign_mail_way', $sentence), 'store' => null);
        }
    } else {
        $post['campaign_mail_connection'] = '';
    }

    if ($way === 'service') {
        $service = (string) ($post['mail_transport'] ?? '');

        if (($service === '') || ($service === 'smtp')) {
            return array('post' => $post, 'mark' => array('campaign_mail_way', lang('Choose a sending service for system e-mail first: campaigns use the same service.')), 'store' => null);
        }
    }

    $unchanged = ($stored === '') && ($way === (string) ($post['campaign_mail_way_was'] ?? ''));

    return array('post' => $post, 'mark' => null, 'store' => $unchanged ? null : $way);
}

/**
 * The sending service switched on, complete or not; '' for none.
 *
 * @return string a pg_mail_transports() key or ''
 */
function pg_mail_way_enabled_service()
{
    foreach (array_keys(pg_mail_transports()) as $key) {
        if (pg_mail_transport_settings($key)['enabled']) {
            return $key;
        }
    }

    return '';
}

/**
 * How a kind of mail leaves today, read from the saved settings.
 *
 * @param string $kind system or campaign
 * @return array pg_mail_way_now()
 */
function pg_mail_way_read($kind)
{
    $route = pg_mail_kind_route($kind, ($kind === 'campaign') ? pg_mail_campaign_way() : '');

    if ($route['kind'] !== $kind) {
        return pg_mail_way_now(array('same' => pg_mail_way_read($route['kind'])));
    }

    $account = pg_mail_connection($kind);
    $provider = is_array($account) ? pg_connect_provider($account['provider']) : null;
    $transport = $route['service'] ? pg_mail_transport() : 'smtp';
    $transports = pg_mail_transports();
    $host = ($kind === 'campaign') ? 'CAMPAIGN_SMTP_HOSTNAME' : 'SYSTEM_SMTP_HOSTNAME';

    return pg_mail_way_now(array(
        'account' => is_array($account) ? array(
            'label'          => (string) $account['label'],
            'provider'       => (string) $account['provider'],
            'provider_label' => is_array($provider) ? (string) $provider['label'] : (string) $account['provider'],
            'status'         => (string) $account['status'],
        ) : null,
        'service' => isset($transports[$transport]) ? $transports[$transport]['label'] : '',
        'host'    => defined($host) ? (string) constant($host) : '',
        'mail'    => function_exists('mail'),
    ));
}

/**
 * The ways of a kind of mail as choice cards (Design examples' Choice
 * cards), the chosen one checked; campaigns have "The same way as system
 * e-mail" first. Each radio is joined to the settings form.
 *
 * @param string $chosen pg_mail_way_chosen() or pg_mail_campaign_way_chosen()
 * @param string $form   the settings form's id
 * @param string $kind   system or campaign
 * @return string HTML
 */
function pg_mail_way_cards($chosen, $form, $kind = 'system')
{
    $ways = ($kind === 'campaign')
        ? array('system' => array('blue', 'bi-envelope-check', lang('The same way as system e-mail'), lang('Campaigns follow the way chosen for system e-mail.')))
        : array();
    $ways += array(
        'google'    => array('blue', 'bi-google', lang('A Google account'), lang('Leaves from your Gmail or Google Workspace address.')),
        'microsoft' => array('teal', 'bi-microsoft', lang('A Microsoft account'), lang('Leaves from your Microsoft 365 or Outlook address.')),
        'service'   => array('violet', 'bi-lightning-charge', lang('A sending service'), lang('With the key of a service such as Brevo, Mailgun or Amazon SES.')),
        'server'    => array('gray', 'bi-hdd-rack', lang('Your own mail server'), lang('With the server name, a user and a password.')),
    );

    if ($kind === 'campaign') {
        $ways['service'][3] = lang('Through the sending service system e-mail uses.');
    }
    $name = ($kind === 'campaign') ? 'campaign_mail_way' : 'system_mail_way';
    $html = '';

    foreach ($ways as $key => $way) {
        $id = $name . '_' . $key;

        $html .= '<div class="form-field form-field-card">'
            . '<input class="radio" type="radio" name="' . $name . '" value="' . $key . '" id="' . $id . '" form="' . h($form) . '" aria-describedby="' . $id . '_help" data-mail-way' . (($key === $chosen) ? ' checked' : '') . '>'
            . '<label class="pg-start-head" for="' . $id . '"><span class="pg-icon-tile pg-tone-' . $way[0] . '" aria-hidden="true"><i class="bi ' . $way[1] . '"></i></span>'
            . '<strong>' . h($way[2]) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>'
            . '<div class="form-text" id="' . $id . '_help">' . h($way[3]) . '</div>'
            . '</div>';
    }

    $legend = ($kind === 'campaign') ? lang('How should campaigns leave?') : lang('How should system e-mail leave?');

    return '<fieldset><legend class="visually-hidden">' . h($legend) . '</legend><div class="pg-start pg-start-choice">' . $html . '</div></fieldset>';
}

/**
 * The account select of one provider's way: its accounts for sending, the
 * stored one chosen. Only the chosen way's select is enabled, so the form
 * posts one account for the sheet's kind of mail.
 *
 * @param string $provider google or microsoft
 * @param array  $accounts pg_mail_sending_accounts(), one connected for a
 *                         mailbox only marked as such
 * @param int    $current  the stored account
 * @param bool   $enabled  this way is the chosen one
 * @param string $form     the settings form's id
 * @param string $name     system_mail_connection or campaign_mail_connection
 * @return string HTML, '' when the provider has no account
 */
function pg_mail_way_account_select($provider, $accounts, $current, $enabled, $form, $name = 'system_mail_connection')
{
    $options = '';

    foreach ($accounts as $account) {
        if ($account['provider'] !== $provider) {
            continue;
        }

        $options .= '<option value="' . (int) $account['id'] . '"' . (((int) $current === (int) $account['id']) ? ' selected' : '') . '>'
            . h($account['label'] . ((pg_mail_account_mark($account) !== '') ? ' · ' . pg_mail_account_mark($account) : '')
                . (($account['status'] !== 'active') ? ' - ' . lang('Connect again') : '')) . '</option>';
    }

    if ($options === '') {
        return '';
    }

    $id = ($provider === 'google') ? 'setting_' . $name : 'setting_' . $name . '_' . $provider;

    return '<label for="' . $id . '" class="pg-field-label">' . h(lang('Account')) . '</label>'
        . '<select name="' . h($name) . '" id="' . $id . '" class="pg-input" form="' . h($form) . '" data-mail-way-account="' . h($provider) . '"' . ($enabled ? '' : ' disabled') . '>' . $options . '</select>';
}
