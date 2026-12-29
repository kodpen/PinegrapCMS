<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A customer's SMS to the site's number: received from the provider, a stop
 * word written to the consent log as an SMS marketing refusal, then the
 * message brought into the channel the SMS settings name, as a
 * conversation by number in the mail tables (includes/workspace/
 * mail_phone.php). Twilio posts each message to sms_webhook.php, signed with
 * the account's auth token; Netgsm and İleti Merkezi are asked by the
 * general job (pg_sms_inbox_job()). Nothing is kept from a number when no channel takes SMS: an
 * incoming SMS is stored only as a conversation's item.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Posts to sms_webhook.php one address may make in a minute. */
define('PG_SMS_WEBHOOK_PER_MINUTE', 120);

/** The largest post sms_webhook.php reads. */
define('PG_SMS_WEBHOOK_MAX_BODY', 65536);

/** Seconds between two asks of a polled provider's inbox. */
define('PG_SMS_INBOX_EVERY', 120);

/** How far back each ask reaches, so a missed run loses nothing: two days. */
define('PG_SMS_INBOX_REACH', 172800);

/**
 * How each provider brings a customer's SMS: webhook (it posts to
 * sms_webhook.php) or poll (the general job asks its inbox).
 *
 * @return array provider => webhook|poll
 */
function pg_sms_incoming_ways()
{
    return array('twilio' => 'webhook', 'netgsm' => 'poll', 'iletimerkezi' => 'poll');
}

/**
 * Whether SMS from customers can be received through this provider.
 *
 * @param string $provider
 * @return bool
 */
function pg_sms_incoming_supported($provider)
{
    return (pg_sms_incoming_ways()[(string) $provider] ?? '') !== '';
}

/**
 * The words that, written as the whole message, stop marketing messages to
 * the number: any case, letters' marks, spaces and punctuation ignored.
 * English, Turkish, French, Spanish and German words, each counted on every
 * site whatever its language: a customer answers in their own.
 *
 * @return string[]
 */
function pg_sms_stop_words()
{
    return array('STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'IPTAL', 'RET', 'DUR', 'ARRET', 'BAJA', 'STOPP');
}

/**
 * Whether a message is a stop word alone. Pure. Punctuation around it
 * ("Stop,", quotes, brackets), invisible format characters (a byte-order
 * mark, a zero-width space a pasted text carries) and combining marks (the
 * dot a phone leaves on "i" when it lowercases "İ") are dropped first:
 * each made a stop read as a question, and no refusal was written. Letters
 * lose their marks, so "ARRÊT" is ARRET and "İptal" is IPTAL.
 *
 * @param string $text
 * @return bool
 */
function pg_sms_is_stop_word($text)
{
    $text = trim((string) preg_replace('/[\s\p{P}\p{Cf}\p{Mn}]+/u', ' ', (string) $text));
    $text = strtoupper(str_replace(' ', '', pg_transliterate_to_ascii($text)));

    return in_array($text, pg_sms_stop_words(), true);
}

/**
 * The address the provider posts customers' SMS to, to be pasted into its
 * settings.
 *
 * @param string $provider
 * @return string
 */
function pg_sms_webhook_url($provider)
{
    // init.php defines the site's address; without it (a unit test run) the
    // address is relative.
    $base = defined('URL_SCHEME') ? URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY : '';

    return $base . '/sms_webhook.php?provider=' . rawurlencode((string) $provider);
}

/**
 * Twilio's signature of a post: HMAC-SHA1 with the auth token over the
 * address it was sent to followed by each field's name and value, the names
 * sorted, in Base64 (X-Twilio-Signature). Pure.
 *
 * @param string $url    the address as configured at Twilio
 * @param array  $fields the posted fields
 * @param string $token  the account's auth token
 * @return string
 */
function pg_sms_twilio_signature($url, $fields, $token)
{
    $fields = is_array($fields) ? $fields : array();
    ksort($fields, SORT_STRING);
    $data = (string) $url;

    foreach ($fields as $name => $value) {
        $data .= (string) $name . (is_scalar($value) ? (string) $value : '');
    }

    return base64_encode(hash_hmac('sha1', $data, (string) $token, true));
}

/**
 * Whether a post carries Twilio's signature for this account. Pure. A field
 * that is a list is never Twilio's, and the signature could not vouch for
 * what is in it, so such a post is not signed.
 *
 * @param string $url
 * @param array  $fields
 * @param string $header X-Twilio-Signature
 * @param string $token
 * @return bool
 */
function pg_sms_twilio_signed($url, $fields, $header, $token)
{
    foreach ((array) $fields as $value) {
        if (!is_scalar($value)) {
            return false;
        }
    }

    return ((string) $token !== '') && ((string) $header !== '') && hash_equals(pg_sms_twilio_signature($url, $fields, $token), (string) $header);
}

/**
 * The message of a Twilio post, in the shape ws_mail_phone_ingest() reads,
 * or null when it is not one. Pure but for pg_sms_number().
 *
 * @param array $fields MessageSid, From, Body, NumMedia, OptOutType
 * @return array|null wamid (the provider's id), from (E.164 digits), text,
 *                    kind (text or image), name, at (0: now), stop
 */
function pg_sms_twilio_message($fields)
{
    $read = function ($name, $length) use ($fields) {
        return (is_array($fields) && isset($fields[$name]) && is_scalar($fields[$name])) ? mb_substr(trim((string) $fields[$name]), 0, $length, 'UTF-8') : '';
    };

    $id = $read('MessageSid', 64);
    $from = pg_sms_number($read('From', 32));

    if (!preg_match('/^[A-Za-z0-9]{10,64}$/D', $id) || ($from === '')) {
        return null;
    }

    return array(
        'wamid' => $id,
        'from'  => $from,
        'text'  => $read('Body', 1600),
        'kind'  => ((int) $read('NumMedia', 3) > 0) ? 'image' : 'text',
        'name'  => '',
        'at'    => 0,
        // Twilio's Advanced Opt-Out took it as an opt-out, by whatever
        // keyword the account set for it.
        'stop'  => (strtoupper($read('OptOutType', 16)) === 'STOP'),
    );
}

/**
 * The contacts a mobile number belongs to, by the number as people typed it.
 *
 * @param string $number E.164 digits
 * @return int[]
 */
function pg_sms_number_contacts($number)
{
    $variants = pg_sms_number_variants((string) $number);

    if (!$variants) {
        return array();
    }

    $rows = (array) db_items("SELECT id, mobile_phone, home_country, business_country FROM contacts
        WHERE (mobile_phone <> '') AND (" . pg_sms_number_sql('mobile_phone') . " IN ('" . implode("', '", array_map('e', $variants)) . "'))
        ORDER BY id");
    $ids = array();

    foreach ($rows as $row) {
        if (pg_sms_number((string) $row['mobile_phone'], pg_sms_contact_countries($row)) === (string) $number) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * Whether a stop word changes a contact's SMS marketing answer: not when the
 * last answer is a refusal already, nor when it was given after the message
 * was sent. A polled inbox hands the same message out on every ask for two
 * days, and one the channel did not keep (held, no channel) is no duplicate
 * there: without this every ask wrote one more refusal, and a yes given on
 * the site since was undone. Pure.
 *
 * @param array|null $last the contact's newest sms:marketing row
 *                         (pg_consent_log_current()), null for none
 * @param int        $at   when the message was sent, 0 for now
 * @return bool
 */
function pg_sms_stop_due($last, $at)
{
    if (!is_array($last)) {
        return true;
    }

    if (pg_consent_log_change($last, false) === '') {
        return false;
    }

    return ((int) $at <= 0) || ((int) $last['created_at'] < (int) $at);
}

/**
 * Writes the SMS marketing refusal of a stop word for each contact of the
 * number whose answer it changes (pg_sms_stop_due()); the İYS push sends it
 * on as any refusal. The contacts are those a marketing message to the
 * number is about (pg_sms_marketing_contacts()), the checkout ones whose
 * latest order has it as the billing phone included: found by the mobile
 * number alone, a stop from a checkout phone wrote nothing and the campaigns
 * went on. A number no contact has records nothing: the consent log needs a
 * person.
 *
 * @param string $number E.164 digits
 * @param int    $now
 * @param int    $at     when the message was sent, 0 for now
 * @return int rows written
 */
function pg_sms_stop_refusal($number, $now, $at = 0)
{
    if (!function_exists('pg_consent_log_record')) {
        return 0;
    }

    $written = 0;
    $at = min((int) $at, (int) $now);

    foreach (array_keys(pg_sms_marketing_contacts((string) $number)) as $contact_id) {
        $rows = db_items(
            "SELECT id, created_at, channel, purpose, status
            FROM consent_log
            WHERE
                (contact_id = '" . (int) $contact_id . "')
                AND (channel = 'sms')
                AND (purpose = 'marketing')");
        $current = pg_consent_log_current(is_array($rows) ? $rows : array());

        if (!pg_sms_stop_due(isset($current['sms:marketing']) ? $current['sms:marketing'] : null, $at)) {
            continue;
        }

        $written += (pg_consent_log_record(array(
            'channel'    => 'sms',
            'purpose'    => 'marketing',
            'status'     => 'refused',
            'source'     => 'message',
            'contact_id' => $contact_id,
            'created_at' => (int) $now,
            'ip'         => '',
            'user_agent' => '',
        )) > 0) ? 1 : 0;
    }

    return $written;
}

/**
 * Takes one customer's SMS: the message joins or opens the conversation of
 * its number in the SMS box's channel (with the Workspace on), then a stop
 * word is written to the consent log, unless the conversation already had
 * this message. A demonstration site receives nothing.
 *
 * @param array $message pg_sms_twilio_message()
 * @param int   $now
 * @return array stopped (refusal rows written), status (ws_mail_phone_ingest()
 *               status, or off)
 */
function pg_sms_incoming_receive($message, $now)
{
    $out = array('stopped' => 0, 'status' => 'off');

    if (!is_array($message) || (function_exists('pg_demo') && pg_demo())) {
        return $out;
    }

    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

        if (ws_enabled() && ws_mail_phone_ready()) {
            $contacts = pg_sms_number_contacts($message['from']);
            $ingested = ws_mail_phone_ingest(ws_mail_phone_box('sms'), $message + array('contact_id' => $contacts ? $contacts[0] : 0), $now);
            $out['status'] = (string) $ingested['status'];
        }
    }

    // A message the provider sends again is the same stop: one refusal. A
    // provider that took the message as an unsubscribe itself says so (stop).
    if (($out['status'] !== 'duplicate') && (!empty($message['stop']) || pg_sms_is_stop_word($message['text']))) {
        $out['stopped'] = pg_sms_stop_refusal($message['from'], $now, isset($message['at']) ? (int) $message['at'] : 0);
    }

    return $out;
}

/**
 * Whether this request is an SMS the provider posted and signed with the
 * account's auth token. The firewall asks it before its signature scan
 * (waf_form_is_signed()), pg_sms_webhook_receive() before it takes the
 * message. A post over the size limit is not looked at.
 *
 * @param array|null $app pg_sms_app() of the provider, null to read it
 * @return bool
 */
function pg_sms_webhook_signed($app = null)
{
    $provider = (isset($_GET['provider']) && is_string($_GET['provider'])) ? $_GET['provider'] : '';
    $signature = isset($_SERVER['HTTP_X_TWILIO_SIGNATURE']) ? (string) $_SERVER['HTTP_X_TWILIO_SIGNATURE'] : '';
    $length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;

    if (($provider !== 'twilio') || ($signature === '') || ($length > PG_SMS_WEBHOOK_MAX_BODY)) {
        return false;
    }

    $app = is_array($app) ? $app : pg_sms_app($provider);

    return $app['enabled'] && pg_sms_twilio_signed(pg_sms_webhook_url($provider), $_POST, $signature, $app['password']);
}

/**
 * Answers a call to sms_webhook.php and ends the request: an SMS Twilio
 * posts, signed with the account's auth token, answered with an empty TwiML
 * response so Twilio sends no reply of its own. A wrong signature counts as
 * an offence, as a wrong WhatsApp signature does.
 */
function pg_sms_webhook_receive()
{
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : '';
    $provider = (isset($_GET['provider']) && is_string($_GET['provider'])) ? $_GET['provider'] : '';

    if ($method !== 'POST') {
        pg_whatsapp_webhook_answer(405, 'method_not_allowed', 'text/plain');
    }

    if (pg_sms_webhook_throttled()) {
        pg_whatsapp_webhook_answer(429, 'rate_limited', 'text/plain');
    }

    if (($provider !== 'twilio') || !pg_sms_incoming_supported($provider)) {
        pg_whatsapp_webhook_answer(404, 'unknown_provider', 'text/plain');
    }

    $app = pg_sms_app($provider);

    if (!$app['enabled'] || ($app['password'] === '')) {
        pg_whatsapp_webhook_answer(403, 'off', 'text/plain');
    }

    $length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;

    if ($length > PG_SMS_WEBHOOK_MAX_BODY) {
        pg_whatsapp_webhook_answer(413, 'too_large', 'text/plain');
    }

    if (!pg_sms_webhook_signed($app)) {
        pg_whatsapp_webhook_offence();
        pg_whatsapp_webhook_answer(401, 'wrong_signature', 'text/plain');
    }

    pg_sms_incoming_receive(pg_sms_twilio_message($_POST), time());

    pg_whatsapp_webhook_answer(200, '<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 'text/xml');
}

/**
 * Whether this address has posted more than PG_SMS_WEBHOOK_PER_MINUTE times
 * in the last minute.
 *
 * @return bool
 */
function pg_sms_webhook_throttled()
{
    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject') || !function_exists('waf_ip_is_counted')) {
        return false;
    }

    $ip = (string) waf_client_ip();

    return ($ip !== '') && waf_ip_is_counted($ip) && waf_rate_exceeded(waf_ip_subject($ip), 'sms_webhook', PG_SMS_WEBHOOK_PER_MINUTE, 60);
}

/**
 * The address a provider that posts customers' SMS is given, drawn on its
 * page of Connections; '' for a provider that is asked instead or
 * with the Workspace off.
 *
 * @param string $provider
 * @return string HTML
 */
function pg_sms_webhook_field($provider)
{
    if (((pg_sms_incoming_ways()[(string) $provider] ?? '') !== 'webhook') || !defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED) {
        return '';
    }

    return '
				<div>
					<label class="pg-field-label" for="sms_webhook_url_' . h($provider) . '">' . h(lang('Address for customers\' messages')) . '</label>
					<input type="text" id="sms_webhook_url_' . h($provider) . '" class="pg-input" value="' . h(pg_sms_webhook_url($provider)) . '" readonly>
					<div class="pg-field-help">' . h(lang('In Twilio, paste it as the number\'s "A message comes in" webhook (HTTP POST).')) . '</div>
				</div>';
}

/**
 * The SMS settings' Channel field, drawn once below the providers' blocks:
 * where customers' SMS open their conversations, whichever provider brings
 * them; '' with the Workspace off.
 *
 * @param int $user_id
 * @return string HTML
 */
function pg_sms_channel_field($user_id)
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $field = ws_mail_phone_card_field((int) $user_id, 'sms');

    return ($field === '') ? '' : $field . '
                                                        <div class="col-12 form-text">' . lang('Twilio posts customers\' messages to the address shown with its account; for Netgsm and İleti Merkezi the scheduled general job reads the messages sent to the account\'s receiving number (an 0850 number or a keyword on a short number, bought from the provider) every two minutes.') . '</div>';
}

/**
 * Reads the Channel field before anything of the pane is written.
 *
 * @param array  $post
 * @param int    $user_id
 * @param object $liveform
 * @return array|null channel_id, or null when there is nothing to save
 */
function pg_sms_channel_check($post, $user_id, $liveform)
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !array_key_exists('sms_channel', (array) $post)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    return ws_mail_phone_card_check($post, (int) $user_id, $liveform, 'sms');
}

/**
 * Writes the SMS box after the provider's settings were saved, so its name
 * and number are the provider's own.
 *
 * @param array|null $decision pg_sms_channel_check()
 * @param int        $user_id
 */
function pg_sms_channel_save($decision, $user_id)
{
    if (!is_array($decision) || !function_exists('ws_mail_phone_box_write')) {
        return;
    }

    $provider = pg_sms_provider();

    if (!pg_sms_incoming_supported($provider)) {
        return;
    }

    $app = pg_sms_app($provider);

    ws_mail_phone_box_write('sms', ws_mail_phone_sms_box_values($provider, $app['sender'], (int) $decision['channel_id']), (int) $user_id);
}

/**
 * The time window an ask of a polled inbox covers, and whether it is due:
 * every PG_SMS_INBOX_EVERY seconds, reaching PG_SMS_INBOX_REACH back so a
 * missed run loses nothing (what was already kept is a duplicate). Pure.
 *
 * @param int $checked when the inbox was last asked, 0 never
 * @param int $now
 * @return array due, from, to
 */
function pg_sms_inbox_window($checked, $now)
{
    return array(
        'due'  => ((int) $checked <= 0) || ((int) $now - (int) $checked >= PG_SMS_INBOX_EVERY),
        'from' => (int) $now - PG_SMS_INBOX_REACH,
        'to'   => (int) $now,
    );
}

/**
 * Asks a polled provider's inbox (one call; İleti Merkezi's pages up to
 * five).
 *
 * @param string $provider netgsm or iletimerkezi
 * @param array  $app      pg_sms_app()
 * @param array  $window   pg_sms_inbox_window()
 * @return array ok, messages, error
 */
function pg_sms_inbox_fetch($provider, $app, $window)
{
    pg_sms_driver($provider);

    if ($provider === 'netgsm') {
        require_once(PG_FUNCTIONS_DIR . '/includes/sms/netgsm.php');
        $response = pg_sms_http('GET', pg_sms_netgsm_inbox_request($app, $window['from'], $window['to']));

        return pg_sms_netgsm_inbox_parse($response['status'], $response['body'], $response['error']);
    }

    $messages = array();

    for ($page = 1; $page <= 5; $page++) {
        require_once(PG_FUNCTIONS_DIR . '/includes/sms/iletimerkezi.php');
        $response = pg_sms_http('POST', pg_sms_iletimerkezi_inbox_request($app, $window['from'], $window['to'], $page));
        $read = pg_sms_iletimerkezi_inbox_parse($response['status'], $response['body'], $response['error'], $page);

        if (!$read['ok']) {
            return array('ok' => false, 'messages' => $messages, 'error' => $read['error']);
        }

        $messages = array_merge($messages, $read['messages']);

        if (!$read['more']) {
            break;
        }
    }

    return array('ok' => true, 'messages' => $messages, 'error' => '');
}

/**
 * The general job's pass: while the site's SMS provider is one that is
 * asked and its box takes SMS into a channel, its inbox is read every two
 * minutes and each message taken as a posted one is (pg_sms_incoming_receive()).
 * The last ask is noted in its own connect_apps row (sms_inbox), not in the
 * provider's account, which the settings write whole. A failed ask writes
 * an activity-log line, once an hour at most.
 */
function pg_sms_inbox_job()
{
    $provider = pg_sms_provider();

    if (((pg_sms_incoming_ways()[$provider] ?? '') !== 'poll') || !defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED
        || (function_exists('pg_demo') && pg_demo()) || !function_exists('pg_connect_schema_ready') || !pg_connect_schema_ready()) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $box = ws_enabled() && ws_mail_phone_ready() ? ws_mail_phone_box('sms') : null;
    $settings = is_array($box) ? json_decode((string) $box['settings'], true) : null;

    if (!is_array($box) || empty($box['enabled']) || !is_array($settings) || (($settings['provider'] ?? '') !== $provider)) {
        return;
    }

    $note = pg_connect_app('sms_inbox');
    $options = (is_array($note) && is_array($note['options'] ?? null)) ? $note['options'] : array();
    $now = time();
    $window = pg_sms_inbox_window((int) ($options['checked'] ?? 0), $now);

    if (!$window['due']) {
        return;
    }

    $read = pg_sms_inbox_fetch($provider, pg_sms_app($provider), $window);
    $logged = (int) ($options['logged'] ?? 0);

    if (!$read['ok'] && ($now - $logged >= 3600) && function_exists('log_activity')) {
        log_activity(lang(array('string' => 'Customers\' SMS could not be read from {var:1}: {var:2}', 'vars' => array(pg_sms_providers()[$provider]['label'] ?? $provider, $read['error']))));
        $logged = $now;
    }

    foreach ($read['messages'] as $message) {
        pg_sms_incoming_receive($message, $now);
    }

    $json = e(json_encode(array('checked' => $now, 'ok' => (bool) $read['ok'], 'logged' => $logged)));

    db("INSERT INTO connect_apps
        SET provider = 'sms_inbox', options = '" . $json . "', enabled = 1, updated_timestamp = UNIX_TIMESTAMP()
        ON DUPLICATE KEY UPDATE options = VALUES(options), updated_timestamp = VALUES(updated_timestamp)");
}
