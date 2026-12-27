<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Mailchimp's page of Connections (connections.php?service=mailchimp): the
 * sync switch, the API key (never drawn back), the list, the store, how far
 * back and how much a run syncs, and automation. They are config row
 * columns, read by mailchimp.php. A save checks the key, the list and the
 * store at Mailchimp first and writes nothing while one is refused; a store
 * Mailchimp does not have yet is created with the site's name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_key.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_opt_out.php');

/**
 * The settings as stored. The store id falls back to the site's host name,
 * the name the store is created with.
 *
 * @return array enabled, key_stored, list, store, days, limit, automation
 */
function pg_mailchimp_settings_before()
{
    $row = db_item("SELECT mailchimp, mailchimp_key, mailchimp_list_id, mailchimp_store_id, mailchimp_sync_days, mailchimp_sync_limit, mailchimp_automation FROM config");
    $row = is_array($row) ? $row : array();

    $store = isset($row['mailchimp_store_id']) ? (string) $row['mailchimp_store_id'] : '';

    return array(
        'enabled'    => !empty($row['mailchimp']),
        'key_stored' => isset($row['mailchimp_key']) && ((string) $row['mailchimp_key'] !== ''),
        'list'       => isset($row['mailchimp_list_id']) ? (string) $row['mailchimp_list_id'] : '',
        'store'      => ($store !== '') ? $store : (defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : ''),
        'days'       => isset($row['mailchimp_sync_days']) ? (int) $row['mailchimp_sync_days'] : 0,
        'limit'      => isset($row['mailchimp_sync_limit']) ? (int) $row['mailchimp_sync_limit'] : 0,
        'automation' => !empty($row['mailchimp_automation']),
    );
}

/**
 * What a save would write, and the fields refused before Mailchimp is
 * asked. Pure but for lang().
 *
 * @param array  $post       the request's fields
 * @param string $stored_key config.mailchimp_key
 * @return array enabled, key, list, store, days, limit, automation, marks (field => sentence)
 */
function pg_mailchimp_settings_decide(array $post, $stored_key)
{
    $text = function ($name) use ($post) {
        return (isset($post[$name]) && is_string($post[$name])) ? trim($post[$name]) : '';
    };

    // Pasted values often carry a zero-width space, a byte-order mark or a
    // no-break space; a Mailchimp key never holds a space at all.
    $id = function ($name, $all_spaces) use ($post) {
        return pg_mailchimp_settings_clean_id(isset($post[$name]) ? $post[$name] : '', $all_spaces);
    };

    $decision = array(
        'enabled'    => !empty($post['mailchimp']),
        // The key is never drawn back: an empty box keeps the stored key,
        // the tick removes it.
        'key'        => pg_mailchimp_key_for_save($id('mailchimp_key', true), (string) $stored_key, !empty($post['mailchimp_key_clear'])),
        'list'       => $id('mailchimp_list_id', false),
        'store'      => $id('mailchimp_store_id', false),
        'days'       => 0,
        'limit'      => 0,
        'automation' => !empty($post['mailchimp_automation']),
        'marks'      => array(),
    );

    // A blank box is no bound; anything else must read as a whole number.
    // Letters or a sign were read as 0, which syncs all history or every
    // order in one run.
    foreach (array(
        'days'  => array('mailchimp_sync_days', lang('Historical Sync'), 65535),
        'limit' => array('mailchimp_sync_limit', lang('Limit Sync'), 4294967295),
    ) as $setting => $box) {
        if ($text($box[0]) === '') {
            continue;
        }

        $number = pg_whole_number_in_range($text($box[0]), 0, $box[2]);

        if ($number === null) {
            $decision['marks'][$box[0]] = lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => array($box[1], 0, $box[2])));
        } else {
            $decision[$setting] = $number;
        }
    }

    if (!$decision['enabled']) {
        return $decision;
    }

    if ($decision['key'] === '') {
        $decision['marks']['mailchimp_key'] = lang(array('string' => '{var:1} is required.', 'vars' => lang('API Key')));

    // The data center at the end of the key is the host the key is sent
    // to; a key without a plain one is refused before any request.
    } elseif (pg_mailchimp_dc($decision['key']) === '') {
        $decision['marks']['mailchimp_key'] = lang('The API key must end with its data center, like -us6.');
    }

    // The list and the store are one segment of the request path: a slash,
    // "?", "#" or "%" would ask Mailchimp another resource ("../ping" as the
    // List ID asked /ping, which answers, so the list was accepted).
    foreach (array('list' => array('mailchimp_list_id', lang('List ID')), 'store' => array('mailchimp_store_id', lang('Store ID'))) as $setting => $box) {
        if ($decision[$setting] === '') {
            $decision['marks'][$box[0]] = lang(array('string' => '{var:1} is required.', 'vars' => $box[1]));
        } elseif (!pg_mailchimp_settings_id_ok($decision[$setting])) {
            $decision['marks'][$box[0]] = lang(array('string' => '{var:1} may hold only letters, digits, dots, dashes, underscores and colons.', 'vars' => $box[1]));
        }
    }

    return $decision;
}

/**
 * A key, list or store id as pasted, without the invisible characters a copy
 * brings along: zero-width spaces and joiners, the word joiner and the
 * byte-order mark everywhere, spaces (no-break ones too) at both ends, or
 * everywhere with $all_spaces. A value that is not UTF-8 reads as empty.
 * Pure.
 *
 * @param mixed $value
 * @param bool  $all_spaces
 * @return string
 */
function pg_mailchimp_settings_clean_id($value, $all_spaces)
{
    if (!is_string($value)) {
        return '';
    }

    $value = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $value);

    if (!is_string($value)) {
        return '';
    }

    $value = $all_spaces
        ? preg_replace('/[\s\x{00A0}]+/u', '', $value)
        : preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $value);

    return is_string($value) ? $value : '';
}

/**
 * Whether a list or store id is one plain path segment: letters, digits,
 * dots, dashes, underscores and colons (a host name with its port, the
 * store id a new site is offered). Pure.
 *
 * @param string $id
 * @return bool
 */
function pg_mailchimp_settings_id_ok($id)
{
    return is_string($id) && (preg_match('/^[A-Za-z0-9._:-]{1,100}$/D', $id) === 1);
}

/**
 * The decision of a save, the key, the list and the store asked about at
 * Mailchimp when the sync is on. A refusal is marked on its field.
 *
 * @param array  $post
 * @param object $liveform
 * @return array the decision of pg_mailchimp_settings_decide()
 */
function pg_mailchimp_settings_check(array $post, $liveform)
{
    $decision = pg_mailchimp_settings_decide($post, (string) db_value("SELECT mailchimp_key FROM config"));

    foreach ($decision['marks'] as $field => $sentence) {
        $liveform->mark_error($field, $sentence);
    }

    if (!$decision['enabled'] || $liveform->check_form_errors()) {
        return $decision;
    }

    require_once(PG_FUNCTIONS_DIR . '/mailchimp.php');

    $marks = pg_mailchimp_settings_ask($decision, 'mailchimp_request', array(
        'name'     => HOSTNAME_SETTING,
        'email'    => EMAIL_ADDRESS,
        'currency' => BASE_CURRENCY_CODE,
    ));

    foreach ($marks as $field => $sentence) {
        $liveform->mark_error($field, $sentence);
    }

    return $decision;
}

/**
 * The key, the list and the store of a decision asked about at Mailchimp, a
 * missing store created and the store's is_syncing set; stops at the first
 * refusal. The answers are mailchimp_request()'s.
 *
 * @param array    $decision of pg_mailchimp_settings_decide(), sync on
 * @param callable $request  mailchimp_request() or a stand-in
 * @param array    $site     name, email, currency of a store created here
 * @return array field => sentence (HTML), empty when all was accepted
 */
function pg_mailchimp_settings_ask(array $decision, $request, array $site)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_settings.php');

    $key = $decision['key'];

    // Mailchimp's own refusal names the field; a timeout, 429, 5xx or an
    // answer that is not JSON says nothing about it and is not called a
    // wrong key, list or store.
    $refusal = function ($refused, $answer) use ($key) {
        $sentence = pg_mailchimp_settings_refused($answer)
            ? $refused
            : lang('Mailchimp could not be reached. Nothing was saved; try again in a few minutes.');

        return $sentence . ' ' . h(pg_mail_settings_mailchimp_reason(isset($answer['message']) ? $answer['message'] : '', $key));
    };

    $list = rawurlencode($decision['list']);
    $store_id = rawurlencode($decision['store']);

    // Is the key a key at all.
    $answer = call_user_func($request, array('path' => '/ping', 'key' => $key));

    if ($answer['status'] == 'error') {
        return array('mailchimp_key' => $refusal(lang('Sorry, the API key is not valid') . '.', $answer));
    }

    $answer = call_user_func($request, array('path' => '/lists/' . $list . '?fields=id', 'key' => $key));

    if ($answer['status'] == 'error') {
        return array('mailchimp_list_id' => $refusal(lang('Sorry, the List ID is not valid') . '.', $answer));
    }

    // A store that is not there yet is not an error: it is created here.
    $answer = call_user_func($request, array(
        'path'  => '/ecommerce/stores/' . $store_id . '?fields=id,is_syncing,list_id',
        'key'   => $key,
        'quiet' => true));

    // A timeout has no answer of MailChimp to read a 404 from.
    $missing = pg_mailchimp_answer_missing($answer);

    if (($answer['status'] == 'error') && !$missing) {
        return array('mailchimp_store_id' => $refusal(lang('Sorry, the Store ID is not valid') . '.', $answer));
    }

    if ($missing) {
        $store = array(
            'id'            => $decision['store'],
            'list_id'       => $decision['list'],
            'name'          => $site['name'],
            'platform'      => 'Pinegrap',
            'domain'        => $site['name'],
            'is_syncing'    => !$decision['automation'],
            'email_address' => $site['email'],
            'currency_code' => $site['currency'],
        );

        $answer = call_user_func($request, array('method' => 'post', 'path' => '/ecommerce/stores', 'data' => $store, 'key' => $key));

        if ($answer['status'] == 'error') {
            return array('mailchimp_store_id' => $refusal(lang('Sorry, the store could not be created') . '.', $answer));
        }

        return array();
    }

    // A store's list never changes at Mailchimp: with another list typed, the
    // orders would still go to the store's list while the opt-outs went to
    // the list typed.
    if (pg_mailchimp_store_list_refused($answer['mailchimp_response'], $decision['list'])) {
        return array('mailchimp_store_id' => lang('The store is linked to another list. Type a new Store ID to create a store for this list.'));
    }

    // is_syncing is the opposite of automation: while the store is syncing
    // its history, Mailchimp holds the automations back.
    $store = $answer['mailchimp_response'];

    if (isset($store['is_syncing']) && ($store['is_syncing'] == $decision['automation'])) {
        $answer = call_user_func($request, array('method' => 'patch', 'path' => '/ecommerce/stores/' . $store_id, 'data' => array('is_syncing' => !$decision['automation']), 'key' => $key));

        if ($answer['status'] == 'error') {
            return array('mailchimp_automation' => $refusal(lang('Sorry, automation could not be updated') . '.', $answer));
        }
    }

    return array();
}

/**
 * Whether an error answer of mailchimp_request() is Mailchimp refusing what
 * was asked (a 4xx problem body other than 429), not Mailchimp unreachable:
 * a cURL error has no response, a body that is not JSON reads as null.
 * Pure.
 *
 * @param mixed $answer
 * @return bool
 */
function pg_mailchimp_settings_refused($answer)
{
    if (!is_array($answer) || !isset($answer['mailchimp_response']['status']) || !is_numeric($answer['mailchimp_response']['status'])) {
        return false;
    }

    $status = (int) $answer['mailchimp_response']['status'];

    return ($status >= 400) && ($status <= 499) && ($status !== 429);
}

/**
 * Whether a store Mailchimp has belongs to another list than the one typed.
 * Pure.
 *
 * @param mixed  $store the store as Mailchimp answered it
 * @param string $list  the List ID typed
 * @return bool
 */
function pg_mailchimp_store_list_refused($store, $list)
{
    return is_array($store)
        && isset($store['list_id'])
        && ((string) $store['list_id'] !== '')
        && ((string) $store['list_id'] !== (string) $list);
}

/**
 * Writes a decision to the config row.
 *
 * @param array $decision of pg_mailchimp_settings_decide()
 * @param int   $user_id
 */
function pg_mailchimp_settings_save(array $decision, $user_id)
{
    $old_list = (string) db_value("SELECT mailchimp_list_id FROM config");

    db("UPDATE config
        SET
            mailchimp = '" . ($decision['enabled'] ? 1 : 0) . "',
            mailchimp_key = '" . escape($decision['key']) . "',
            mailchimp_list_id = '" . escape($decision['list']) . "',
            mailchimp_store_id = '" . escape($decision['store']) . "',
            mailchimp_sync_days = '" . (int) $decision['days'] . "',
            mailchimp_sync_limit = '" . (int) $decision['limit'] . "',
            mailchimp_automation = '" . ($decision['automation'] ? 1 : 0) . "',
            last_modified_user_id = '" . (int) $user_id . "',
            last_modified_timestamp = UNIX_TIMESTAMP()");

    // The record of opt-outs already sent belongs to the old audience.
    if (pg_mailchimp_opt_out_record_stale($old_list, $decision['list'])) {
        pg_mailchimp_opt_out_forget();
    }
}

/**
 * Disconnect: the sync is switched off and the key removed; the list and
 * the store, which are no secrets, stay for a later connection.
 *
 * @param int $user_id
 */
function pg_mailchimp_settings_forget($user_id)
{
    db("UPDATE config
        SET
            mailchimp = '0',
            mailchimp_key = '',
            last_modified_user_id = '" . (int) $user_id . "',
            last_modified_timestamp = UNIX_TIMESTAMP()");
}

/**
 * The fields of "Connection details", in the look of Connections' pages.
 *
 * @param array $app of pg_mailchimp_settings_before()
 * @return string HTML
 */
function pg_mailchimp_settings_fields(array $app)
{
    return '
                <div class="d-flex align-items-start gap-3">
                    <input type="checkbox" class="pg-switch" role="switch" name="mailchimp" value="1" id="mailchimp"' . ($app['enabled'] ? ' checked' : '') . '>
                    <div>
                        <label class="fw-semibold" for="mailchimp">' . h(lang('MailChimp Sync')) . '</label>
                        <div class="pg-field-help mt-0">' . h(lang('Auto-export customers, orders, & products to MailChimp regularly. Requires cron job (job.php).')) . '</div>
                        <div class="pg-field-help">' . h(lang('An address whose e-mail consent is removed on the site is set to unsubscribed in MailChimp.')) . '</div>
                    </div>
                </div>
                <div>
                    <label class="pg-field-label" for="mailchimp_key">' . h(lang('API Key')) . '</label>
                    <input type="password" class="pg-input font-monospace" id="mailchimp_key" name="mailchimp_key" value="" maxlength="100" autocomplete="new-password" spellcheck="false"' . ($app['key_stored'] ? ' placeholder="' . h(lang('Leave blank to keep the stored key')) . '"' : '') . '>
                    <div class="pg-field-help">' . h($app['key_stored'] ? lang('A secret is saved (never shown here). Type a new value only to replace it.') : lang('The API key must end with its data center, like -us6.')) . '</div>' . ($app['key_stored'] ? '
                    <div class="d-flex align-items-center gap-3 mt-2">
                        <input value="1" class="pg-checkbox" type="checkbox" id="mailchimp_key_clear" name="mailchimp_key_clear">
                        <label for="mailchimp_key_clear">' . h(lang('Remove the stored key')) . '</label>
                    </div>' : '') . '
                </div>
                <div class="row g-5">
                    <div class="col-12 md:col-6">
                        <label class="pg-field-label" for="mailchimp_list_id">' . h(lang('List ID')) . '</label>
                        <input type="text" class="pg-input" id="mailchimp_list_id" name="mailchimp_list_id" value="' . h($app['list']) . '" maxlength="100" spellcheck="false">
                    </div>
                    <div class="col-12 md:col-6">
                        <label class="pg-field-label" for="mailchimp_store_id">' . h(lang('Store ID')) . '</label>
                        <input type="text" class="pg-input" id="mailchimp_store_id" name="mailchimp_store_id" value="' . h($app['store']) . '" maxlength="100" spellcheck="false">
                    </div>
                    <div class="col-12 md:col-6">
                        <label class="pg-field-label" for="mailchimp_sync_days">' . h(lang('Historical Sync')) . '</label>
                        <input type="text" class="pg-input text-end" id="mailchimp_sync_days" name="mailchimp_sync_days" value="' . h($app['days'] ? (string) $app['days'] : '') . '" maxlength="6" inputmode="numeric" aria-describedby="mailchimp_sync_days_help">
                        <div class="pg-field-help" id="mailchimp_sync_days_help">' . h(lang('Set how far in the past to sync orders. Leave blank to sync all historical orders.')) . '</div>
                    </div>
                    <div class="col-12 md:col-6">
                        <label class="pg-field-label" for="mailchimp_sync_limit">' . h(lang('Limit Sync')) . '</label>
                        <input type="text" class="pg-input text-end" id="mailchimp_sync_limit" name="mailchimp_sync_limit" value="' . h($app['limit'] ? (string) $app['limit'] : '') . '" maxlength="10" inputmode="numeric" aria-describedby="mailchimp_sync_limit_help">
                        <div class="pg-field-help" id="mailchimp_sync_limit_help">' . h(lang('max number of orders to sync each time cron job runs')) . '</div>
                    </div>
                </div>
                <div class="d-flex align-items-start gap-3">
                    <input type="checkbox" class="pg-switch" role="switch" name="mailchimp_automation" value="1" id="mailchimp_automation" data-pg-feedback-in="mailchimp_automation_text"' . ($app['automation'] ? ' checked' : '') . '>
                    <div id="mailchimp_automation_text">
                        <label class="fw-semibold" for="mailchimp_automation">' . h(lang('Automation')) . '</label>
                        <div class="pg-field-help mt-0">' . h(lang('only enable after all historical orders have been synced, to start sending MailChimp automation campaigns')) . '</div>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <button type="submit" name="submit_save" value="1" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>
                </div>';
}
