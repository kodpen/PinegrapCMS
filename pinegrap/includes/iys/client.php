<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The İYS (İleti Yönetim Sistemi) client: the brand list, adding one consent
 * and reading the changes recipients made through İYS, and the daily job
 * that pushes the e-mail and SMS marketing answers of consent_log to İYS
 * (EPOSTA and MESAJ) and pulls the changes back.
 *
 * The account is the connect_apps row "iys", as the SMS providers keep
 * theirs: the API user is client_id, its password sealed with the site key;
 * options hold the İYS code, the brand code, the environment ("test" for the
 * sandbox), "live" (false or missing is a dry run), the e-mail switch and the
 * job's two cursors (push_id, pull_after). The account is read only here.
 *
 * A dry run calls nothing: it logs what a live run would push. It is the
 * default until an account has been tried against İYS.
 *
 * Request builders and response readers are plain functions of their
 * arguments, so the tests check them without an İYS account.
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
 * The İYS account, or null when none is set up.
 *
 * @return array|null user, password, iys_code, brand_code, env, live, email,
 *                    enabled, push_id, pull_after
 */
function pg_iys_app()
{
    $app = function_exists('pg_connect_app') ? pg_connect_app('iys') : null;

    if (!is_array($app)) {
        return null;
    }

    $options = $app['options'];
    $text = function ($key) use ($options) {
        return (isset($options[$key]) && is_scalar($options[$key])) ? trim((string) $options[$key]) : '';
    };

    return array(
        'user'       => (string) $app['client_id'],
        'password'   => (string) $app['client_secret'],
        'iys_code'   => $text('iys_code'),
        'brand_code' => $text('brand_code'),
        'env'        => ($text('env') === 'test') ? 'test' : 'live',
        'live'       => !empty($options['live']),
        'email'      => !empty($options['email']),
        'enabled'    => (bool) $app['enabled'],
        'push_id'    => isset($options['push_id']) ? max(0, (int) $options['push_id']) : 0,
        'pull_after' => $text('pull_after'),
    );
}

/**
 * Whether the account has what a call needs.
 *
 * @param array|null $app pg_iys_app()
 * @return bool
 */
function pg_iys_app_complete($app)
{
    return is_array($app) && $app['enabled'] && ($app['user'] !== '') && ($app['password'] !== '')
        && (preg_match('/^[0-9]{1,16}$/', $app['iys_code']) === 1)
        && (preg_match('/^[0-9]{1,16}$/', $app['brand_code']) === 1);
}

/**
 * Whether commercial e-mail checks İYS: the account is on with its e-mail
 * switch, and the contacts carry the status column. Read once per request.
 *
 * @return bool
 */
function pg_iys_email_on()
{
    static $on = null;

    if ($on === null) {
        $app = pg_iys_app();
        $on = is_array($app) && $app['enabled'] && $app['email']
            && function_exists('pg_schema_has') && pg_schema_has('contacts', 'iys_email_status');
    }

    return $on;
}

/**
 * Whether İYS holds a refusal for an address on the e-mail channel, as the
 * last push or pull recorded it. False while İYS is off for e-mail.
 *
 * @param string $email
 * @return bool
 */
function pg_iys_email_refused($email)
{
    return pg_iys_email_on() && (bool) db_value(
        "SELECT id
        FROM contacts
        WHERE
            (" . pg_email_address_sql('email_address', (string) $email) . ")
            AND (iys_email_status = 'refused')
        LIMIT 1");
}

/**
 * Where the API is.
 *
 * @param array $app pg_iys_app()
 * @return string
 */
function pg_iys_host($app)
{
    return ($app['env'] === 'test') ? 'https://api.sandbox.iys.org.tr' : 'https://api.iys.org.tr';
}

/**
 * The request for an access token.
 *
 * @param array $app pg_iys_app()
 * @return array url, headers, body
 */
function pg_iys_token_request($app)
{
    return array(
        'url'     => pg_iys_host($app) . '/oauth2/token',
        'headers' => array('Content-Type: application/json', 'Accept: application/json'),
        'body'    => (string) json_encode(array(
            'username'   => (string) $app['user'],
            'password'   => (string) $app['password'],
            'grant_type' => 'password',
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
}

/**
 * The headers of a call made with a token.
 *
 * @param string $token
 * @param bool   $has_body
 * @return string[]
 */
function pg_iys_headers($token, $has_body)
{
    $headers = array('Authorization: Bearer ' . $token, 'Accept: application/json');

    if ($has_body) {
        $headers[] = 'Content-Type: application/json';
    }

    return $headers;
}

/**
 * The path of the brand's consents.
 *
 * @param array $app pg_iys_app()
 * @return string
 */
function pg_iys_consents_url($app)
{
    return pg_iys_host($app) . '/sps/' . rawurlencode($app['iys_code']) . '/brands/' . rawurlencode($app['brand_code']) . '/consents';
}

/**
 * The request that lists the brands of the İYS code.
 *
 * @param array  $app   pg_iys_app()
 * @param string $token
 * @return array url, headers
 */
function pg_iys_brands_request($app, $token)
{
    return array(
        'url'     => pg_iys_host($app) . '/sps/' . rawurlencode($app['iys_code']) . '/brands',
        'headers' => pg_iys_headers($token, false),
    );
}

/**
 * The request that adds one consent.
 *
 * @param array  $app     pg_iys_app()
 * @param string $token
 * @param array  $consent pg_iys_consent_body()
 * @return array url, headers, body
 */
function pg_iys_consent_request($app, $token, $consent)
{
    return array(
        'url'     => pg_iys_consents_url($app),
        'headers' => pg_iys_headers($token, true),
        'body'    => (string) json_encode($consent, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
}

/**
 * The request for the changes recipients made after a cursor.
 *
 * @param array  $app   pg_iys_app()
 * @param string $token
 * @param string $after the cursor of the last page read, '' for the start
 * @param int    $limit at most 999
 * @return array url, headers
 */
function pg_iys_changes_request($app, $token, $after, $limit)
{
    $query = array('limit' => max(1, min(999, (int) $limit)));

    if ((string) $after !== '') {
        $query['after'] = (string) $after;
    }

    return array(
        'url'     => pg_iys_consents_url($app) . '/changes?' . http_build_query($query),
        'headers' => pg_iys_headers($token, false),
    );
}

/**
 * İYS keeps dates as Turkish local time.
 *
 * @param int $timestamp
 * @return string Y-m-d H:i:s
 */
function pg_iys_date($timestamp)
{
    $date = new DateTime('@' . (int) $timestamp);
    $date->setTimezone(new DateTimeZone('Europe/Istanbul'));

    return $date->format('Y-m-d H:i:s');
}

/**
 * The timestamp of an İYS date, 0 when it cannot be read.
 *
 * @param mixed $date
 * @return int
 */
function pg_iys_timestamp($date)
{
    if (!is_string($date)) {
        return 0;
    }

    $read = DateTime::createFromFormat('Y-m-d H:i:s', substr($date, 0, 19), new DateTimeZone('Europe/Istanbul'));

    return $read ? max(0, $read->getTimestamp()) : 0;
}

/**
 * The consent İYS is sent for one consent_log row: an e-mail answer given on
 * the web, by a person (BIREYSEL). A refusal is RET, a grant ONAY.
 *
 * @param string $email
 * @param string $status     consent_log status: granted or refused
 * @param int    $created_at when the answer was given
 * @return array|null null when the row is not one İYS takes
 */
function pg_iys_consent_body($email, $status, $created_at)
{
    $email = trim((string) $email);

    if (($email === '') || (filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
        return null;
    }

    if (!in_array($status, array('granted', 'refused'), true) || ((int) $created_at <= 0)) {
        return null;
    }

    return array(
        'consentDate'   => pg_iys_date($created_at),
        'source'        => 'HS_WEB',
        'recipient'     => $email,
        'recipientType' => 'BIREYSEL',
        'status'        => ($status === 'granted') ? 'ONAY' : 'RET',
        'type'          => 'EPOSTA',
    );
}

/**
 * The form İYS takes a number in: a Turkish mobile number as +905xxxxxxxxx,
 * '' for any other (a landline, a number abroad, none).
 *
 * @param mixed $number as stored or posted
 * @return string
 */
function pg_iys_sms_recipient($number)
{
    $digits = is_scalar($number) ? pg_sms_number((string) $number) : '';

    return (strpos($digits, '905') === 0) ? '+' . $digits : '';
}

/**
 * The consent İYS is sent for one SMS consent_log row: the MESAJ channel for
 * a Turkish mobile number, otherwise as pg_iys_consent_body().
 *
 * @param string $number     the number the answer is for (pg_iys_push_number())
 * @param string $status     consent_log status: granted or refused
 * @param int    $created_at when the answer was given
 * @return array|null null when the row is not one İYS takes
 */
function pg_iys_sms_consent_body($number, $status, $created_at)
{
    $recipient = pg_iys_sms_recipient($number);

    if (($recipient === '') || !in_array($status, array('granted', 'refused'), true) || ((int) $created_at <= 0)) {
        return null;
    }

    return array(
        'consentDate'   => pg_iys_date($created_at),
        'source'        => 'HS_WEB',
        'recipient'     => $recipient,
        'recipientType' => 'BIREYSEL',
        'status'        => ($status === 'granted') ? 'ONAY' : 'RET',
        'type'          => 'MESAJ',
    );
}

/**
 * The number an SMS answer is for. A checkout asks about the billing phone of
 * the order, so its answer goes with that number while it is a mobile one;
 * every other screen asks about the contact's mobile number.
 *
 * @param array $row pg_iys_push_rows() row: source, phone, order_phone
 * @return string '' when there is none
 */
function pg_iys_push_number($row)
{
    $phone = isset($row['phone']) ? (string) $row['phone'] : '';
    $order_phone = isset($row['order_phone']) ? (string) $row['order_phone'] : '';

    if (isset($row['source']) && ($row['source'] === 'checkout') && (pg_iys_sms_recipient($order_phone) !== '')) {
        return $order_phone;
    }

    return $phone;
}

/**
 * The numbers an SMS answer is pushed for. A yes goes with the number it was
 * asked about (pg_iys_push_number()). A refusal goes with every number a
 * marketing message to the contact is sent to: the mobile number and, for a
 * contact who answered at a checkout, the billing phone of the latest order
 * (pg_sms_marketing_contacts()). The refusal stops both here, so İYS has to
 * hold it for both: pushed for one number alone, the yes a checkout pushed
 * for the billing phone stayed in İYS after the person said no. Pure.
 *
 * @param array $row pg_iys_push_rows() row: source, status, phone, order_phone
 * @return string[] numbers as stored, one per İYS recipient; empty when none
 */
function pg_iys_push_numbers($row)
{
    if (!isset($row['status']) || ($row['status'] !== 'refused')) {
        $number = pg_iys_push_number($row);

        return ($number !== '') ? array($number) : array();
    }

    $numbers = array();

    foreach (array('phone', 'order_phone') as $key) {
        $number = isset($row[$key]) ? (string) $row[$key] : '';
        $recipient = pg_iys_sms_recipient($number);

        if (($recipient !== '') && !isset($numbers[$recipient])) {
            $numbers[$recipient] = $number;
        }
    }

    return array_values($numbers);
}

/**
 * The forms a stored mobile number can take once spaces, dashes, brackets,
 * dots and slashes are dropped, all read back by pg_sms_number() as the
 * same number. One query with them finds the contacts of a number although
 * contacts.mobile_phone is kept as people typed it.
 *
 * @param string $digits pg_sms_number() of a Turkish mobile: 905xxxxxxxxx
 * @return string[] empty for any other number
 */
function pg_iys_number_variants($digits)
{
    return preg_match('/^905\d{9}$/', (string) $digits) ? pg_sms_number_variants($digits) : array();
}

/**
 * Contacts found for pulled numbers, grouped by the number pg_sms_number()
 * reads from the phone each was found by, each contact once per number (one
 * found by both its mobile number and its latest order's billing phone).
 * Pure.
 *
 * @param array[] $rows id, email_address, phone
 * @return array number => rows
 */
function pg_iys_sms_contacts_by_number($rows)
{
    $contacts = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row) || !isset($row['id'], $row['phone'])) {
            continue;
        }

        // İYS names Turkish numbers only, so a stored number is asked whether it
        // can be the Turkish one, whichever country its contact is in: a
        // refusal then stops it however the number was read before.
        $number = pg_sms_number_read((string) $row['phone'], 'TR', 'TR');

        if (($number !== '') && !isset($contacts[$number][(int) $row['id']])) {
            $contacts[$number][(int) $row['id']] = $row;
        }
    }

    foreach ($contacts as $number => $list) {
        $contacts[$number] = array_values($list);
    }

    return $contacts;
}

/**
 * Whether a refusal pulled from İYS is written to the consent log for a
 * contact: only while their last SMS answer here is a yes, so sending stops.
 * A contact never asked, or one who said no already, gets no new row.
 *
 * @param array $current pg_consent_log_current() of the contact
 * @return bool
 */
function pg_iys_sms_refusal_needed($current)
{
    return isset($current['sms:marketing']['status']) && ($current['sms:marketing']['status'] === 'granted');
}

/**
 * Whether a change pulled from İYS is older than the contact's own latest
 * answer on the channel here. Such a change is passed over: the newer answer
 * was pushed to İYS before the pull, so İYS holds it, and an older refusal
 * read after it would opt out a person whose last word was a yes.
 *
 * @param array  $current pg_consent_log_current() of the contact
 * @param string $key     email:marketing or sms:marketing
 * @param int    $at      the change's date, 0 when İYS gave none
 * @return bool
 */
function pg_iys_change_outdated($current, $key, $at)
{
    return ((int) $at > 0) && isset($current[$key]['created_at']) && ((int) $current[$key]['created_at'] > (int) $at);
}

/**
 * The first error İYS gave in a body, as "code: message", cut short.
 *
 * @param mixed $data the decoded body
 * @return string
 */
function pg_iys_error_text($data)
{
    $text = '';

    if (is_array($data) && isset($data['errors'][0]) && is_array($data['errors'][0])) {
        $error = $data['errors'][0];
        $code = (isset($error['code']) && is_scalar($error['code'])) ? (string) $error['code'] : '';
        $message = (isset($error['message']) && is_scalar($error['message'])) ? (string) $error['message'] : '';
        $text = trim($code . (($code !== '' && $message !== '') ? ': ' : '') . $message);
    } elseif (is_array($data) && isset($data['message']) && is_scalar($data['message'])) {
        $text = (string) $data['message'];
    }

    $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)));

    return function_exists('mb_substr') ? mb_substr($text, 0, 200, 'UTF-8') : substr($text, 0, 200);
}

/**
 * Reads an answer.
 *
 * outcome: ok; rejected (İYS read the request and refused this one, the
 * next may pass); stop (credentials, an unknown İYS code or brand, a limit,
 * an outage, no answer: nothing
 * after it would pass either, so the job ends the run and tries the same
 * rows again next time).
 *
 * @param array $response pg_sms_http()
 * @return array outcome, data, error
 */
function pg_iys_answer($response)
{
    $status = (int) $response['status'];
    $data = ((string) $response['body'] !== '') ? json_decode((string) $response['body'], true) : null;

    if ($status === 0) {
        return array('outcome' => 'stop', 'data' => null, 'error' => (string) $response['error']);
    }

    if (($status >= 200) && ($status < 300)) {
        return array('outcome' => 'ok', 'data' => $data, 'error' => '');
    }

    $error = pg_iys_error_text($data);

    if ($error === '') {
        $error = 'HTTP ' . $status;
    }

    // 404: the İYS code or brand of the path does not exist, which no later
    // row would pass either.
    if (in_array($status, array(401, 403, 404, 408, 429), true) || ($status >= 500) || ($status < 400)) {
        return array('outcome' => 'stop', 'data' => $data, 'error' => $error);
    }

    return array('outcome' => 'rejected', 'data' => $data, 'error' => $error);
}

/**
 * The access token in a token answer, '' when there is none.
 *
 * @param array $answer pg_iys_answer()
 * @return string
 */
function pg_iys_token_parse($answer)
{
    $data = $answer['data'];

    return (($answer['outcome'] === 'ok') && is_array($data) && isset($data['access_token']) && is_string($data['access_token']))
        ? $data['access_token'] : '';
}

/**
 * The brands in a brand list answer.
 *
 * @param array $answer pg_iys_answer()
 * @return array brand code => name
 */
function pg_iys_brands_parse($answer)
{
    $brands = array();

    if (($answer['outcome'] !== 'ok') || !is_array($answer['data'])) {
        return $brands;
    }

    $list = isset($answer['data']['list']) ? $answer['data']['list'] : $answer['data'];

    foreach ((array) $list as $brand) {
        if (is_array($brand) && isset($brand['brandCode']) && is_scalar($brand['brandCode'])) {
            $brands[(string) $brand['brandCode']] = (isset($brand['name']) && is_scalar($brand['name'])) ? (string) $brand['name'] : '';
        }
    }

    return $brands;
}

/**
 * The e-mail changes of a changes answer and the cursor after them. Other
 * channels are left out: no SMS or call consent is kept here yet. read counts
 * every item of the page, the left-out ones too: a page of SMS changes alone
 * is no end of the list.
 *
 * @param array $answer pg_iys_answer()
 * @return array changes (email, status approved|refused, at), after, read
 */
function pg_iys_changes_parse($answer)
{
    $data = $answer['data'];
    $result = array('changes' => array(), 'after' => '', 'read' => 0);

    if (($answer['outcome'] !== 'ok') || !is_array($data)) {
        return $result;
    }

    if (isset($data['after']) && is_scalar($data['after'])) {
        $result['after'] = (string) $data['after'];
    }

    foreach ((isset($data['list']) && is_array($data['list'])) ? $data['list'] : array() as $item) {
        $result['read']++;

        if (!is_array($item) || !isset($item['type'], $item['status'], $item['recipient']) || ($item['type'] !== 'EPOSTA')) {
            continue;
        }

        $email = is_string($item['recipient']) ? trim($item['recipient']) : '';

        if (($email === '') || !in_array($item['status'], array('ONAY', 'RET'), true)) {
            continue;
        }

        $result['changes'][] = array(
            'email'  => $email,
            'status' => ($item['status'] === 'ONAY') ? 'approved' : 'refused',
            'at'     => pg_iys_timestamp(isset($item['consentDate']) ? $item['consentDate'] : null),
        );
    }

    return $result;
}

/**
 * The SMS changes of a changes answer: MESAJ items for a Turkish mobile
 * number with a known status. The cursor and the count of the page are
 * pg_iys_changes_parse()'s.
 *
 * @param array $answer pg_iys_answer()
 * @return array[] number (905xxxxxxxxx), status approved|refused, at
 */
function pg_iys_sms_changes_parse($answer)
{
    $changes = array();
    $data = $answer['data'];

    if (($answer['outcome'] !== 'ok') || !is_array($data) || !isset($data['list']) || !is_array($data['list'])) {
        return $changes;
    }

    foreach ($data['list'] as $item) {
        if (!is_array($item) || !isset($item['type'], $item['status'], $item['recipient']) || ($item['type'] !== 'MESAJ')) {
            continue;
        }

        $recipient = pg_iys_sms_recipient($item['recipient']);

        if (($recipient === '') || !in_array($item['status'], array('ONAY', 'RET'), true)) {
            continue;
        }

        $changes[] = array(
            'number' => substr($recipient, 1),
            'status' => ($item['status'] === 'ONAY') ? 'approved' : 'refused',
            'at'     => pg_iys_timestamp(isset($item['consentDate']) ? $item['consentDate'] : null),
        );
    }

    return $changes;
}

/**
 * One call. GET without a body, POST with one.
 *
 * @param array $request url, headers, optional body
 * @return array pg_iys_answer()
 */
function pg_iys_call($request)
{
    $method = isset($request['body']) ? 'POST' : 'GET';

    return pg_iys_answer(pg_sms_http($method, $request));
}

/**
 * An access token for the account, asked once per run.
 *
 * @param array $app pg_iys_app()
 * @return array token ('' on failure), error
 */
function pg_iys_token($app)
{
    static $tokens = array();

    $key = $app['env'] . '|' . $app['user'];

    if (!isset($tokens[$key])) {
        $answer = pg_iys_call(pg_iys_token_request($app));
        $token = pg_iys_token_parse($answer);
        $tokens[$key] = array('token' => $token, 'error' => ($token === '') ? (($answer['error'] !== '') ? $answer['error'] : 'no access token') : '');
    }

    return $tokens[$key];
}

/**
 * The brands of the account's İYS code, for the settings to offer.
 *
 * @param array $app pg_iys_app()
 * @return array ok, brands (code => name), error
 */
function pg_iys_brands($app)
{
    $token = pg_iys_token($app);

    if ($token['token'] === '') {
        return array('ok' => false, 'brands' => array(), 'error' => $token['error']);
    }

    $answer = pg_iys_call(pg_iys_brands_request($app, $token['token']));

    return array('ok' => ($answer['outcome'] === 'ok'), 'brands' => pg_iys_brands_parse($answer), 'error' => $answer['error']);
}

/**
 * Stores the job's cursors in the account's options, leaving the rest.
 *
 * @param array $state push_id and/or pull_after
 * @return void
 */
function pg_iys_state_save($state)
{
    $options = json_decode((string) db_value("SELECT options FROM connect_apps WHERE provider = 'iys'"), true);

    if (!is_array($options)) {
        return;
    }

    db("UPDATE connect_apps SET options = '" . e(json_encode(array_merge($options, $state))) . "' WHERE provider = 'iys'");
}

/**
 * The rows of a person's consent log an e-mail change of İYS is weighed
 * against: without what staff or an application set, or an account answered
 * before it proved its address, which İYS is not told, an erasure's refusal
 * and the line of the upgrade. Pure.
 *
 * @param array[] $rows consent_log rows
 * @return array[]
 */
function pg_iys_own_answers(array $rows)
{
    return array_values(array_filter($rows, function ($row) {
        return !in_array($row['source'] ?? '', array('panel', 'api', 'erasure', 'upgrade', 'account_unproven'), true);
    }));
}

/**
 * The e-mail marketing answers not pushed yet, and the SMS ones while the
 * contacts carry iys_sms_status, oldest first. The person's own answers: a
 * push says the recipient gave it on the site (HS_WEB), so an e-mail answer
 * staff or an application set is not sent, nor an erasure's refusal, whose
 * address is not known any more, nor the line of the upgrade, nor what an
 * account answered before it proved its address. A contact opted in by a
 * default has no row.
 * Rows pulled from İYS are not sent back. An SMS row carries the contact's mobile number and, for
 * a checkout answer, or a refusal of a contact who answered at a checkout,
 * the billing phone of the contact's latest order (pg_iys_push_numbers()).
 *
 * @param int  $after_id
 * @param int  $limit
 * @param bool $sms include the SMS rows
 * @return array rows: id, created_at, channel, source, status, contact_id,
 *               email, phone, order_phone
 */
function pg_iys_push_rows($after_id, $limit, $sms = false)
{
    $rows = db_items(
        "SELECT
            consent_log.id,
            consent_log.created_at,
            consent_log.channel,
            consent_log.source,
            consent_log.status,
            consent_log.contact_id,
            COALESCE(NULLIF(contacts.email_address, ''), user.user_email, '') AS email,
            COALESCE(contacts.mobile_phone, '') AS phone,
            contacts.home_country,
            contacts.business_country,
            IF(
                (consent_log.channel = 'sms') AND (consent_log.contact_id > 0)
                AND (
                    (consent_log.source = 'checkout')
                    OR (
                        (consent_log.status = 'refused')
                        AND EXISTS (
                            SELECT 1 FROM consent_log AS asked
                            WHERE
                                (asked.contact_id = consent_log.contact_id)
                                AND (asked.channel = 'sms')
                                AND (asked.source = 'checkout')))),
                (SELECT orders.billing_phone_number FROM orders WHERE (orders.contact_id = consent_log.contact_id) AND " . pg_sms_checkout_order_sql('orders') . "),
                NULL) AS order_phone,
            (SELECT orders.billing_country FROM orders WHERE (consent_log.channel = 'sms') AND (consent_log.contact_id > 0) AND (orders.contact_id = consent_log.contact_id) AND " . pg_sms_checkout_order_sql('orders') . ") AS order_country
        FROM consent_log
        LEFT JOIN contacts ON (consent_log.contact_id > 0) AND (contacts.id = consent_log.contact_id)
        LEFT JOIN user ON (consent_log.user_id > 0) AND (user.user_id = consent_log.user_id)
        WHERE
            (consent_log.id > '" . (int) $after_id . "')
            AND " . ($sms ? "(consent_log.channel IN ('email', 'sms'))" : "(consent_log.channel = 'email')") . "
            AND (consent_log.purpose = 'marketing')
            AND (consent_log.status IN ('granted', 'refused'))
            AND (consent_log.source NOT IN ('iys', 'erasure', 'upgrade'))
            AND ((consent_log.channel <> 'email') OR (consent_log.source NOT IN ('panel', 'api', 'account_unproven')))
        ORDER BY consent_log.id
        LIMIT " . (int) $limit);

    return is_array($rows) ? array_map('pg_iys_push_row_read', pg_iys_push_rows_held($rows)) : $rows;
}

/**
 * The rows of the push without the address and the numbers of a contact that
 * is not the one who answered: the row is passed over and the cursor goes on.
 * An order made under the number before is not the contact's either.
 *
 * @param array[] $rows
 * @return array[]
 */
function pg_iys_push_rows_held(array $rows)
{
    $given = pg_contact_since_list(array_column($rows, 'contact_id'));

    foreach ($given ? $rows : array() as $index => $row) {
        $contact_id = (int) $row['contact_id'];

        if (!isset($given[$contact_id])) {
            continue;
        }

        if (!pg_contact_since_holds($contact_id, $row['created_at'])) {
            $rows[$index] = array('email' => '', 'phone' => '', 'order_phone' => '') + $row;
        } elseif (!pg_contact_since_holds($contact_id, db_value("SELECT order_date FROM orders WHERE (contact_id = '" . $contact_id . "') AND " . pg_sms_checkout_order_sql('orders')))) {
            $rows[$index]['order_phone'] = '';
        }
    }

    return $rows;
}

/**
 * A row of the push with its numbers read, each by its own country (the
 * contact's, the order's billing country), so that a number which is another
 * country's is not pushed as the Turkish one with the same digits.
 *
 * @param array $row phone, home_country, business_country, order_phone, order_country
 * @return array the row, phone and order_phone with their country code or ''
 */
function pg_iys_push_row_read($row)
{
    $row['phone'] = pg_sms_dial(pg_sms_number((string) ($row['phone'] ?? ''), pg_sms_contact_countries($row)));
    $row['order_phone'] = pg_sms_dial(pg_sms_number((string) ($row['order_phone'] ?? ''), (string) ($row['order_country'] ?? '')));
    unset($row['home_country'], $row['business_country'], $row['order_country']);

    return $row;
}

/**
 * Pushes the answers given since the last run. A row İYS refuses is logged
 * and passed over; a stop keeps the cursor before it for the next run. The
 * cursor is saved after each answered row, so a run that is cut goes on from
 * the row it was at.
 *
 * @param array $app   pg_iys_app()
 * @param int   $limit rows per run
 * @param bool  $sms   push the SMS answers too (contacts.iys_sms_status exists)
 * @return array pushed, rejected, skipped, last_id, error, dry_run
 */
function pg_iys_push($app, $limit = 500, $sms = false)
{
    $result = array('pushed' => 0, 'rejected' => 0, 'skipped' => 0, 'last_id' => $app['push_id'], 'error' => '', 'dry_run' => !$app['live']);
    $rows = pg_iys_push_rows($app['push_id'], $limit, $sms);

    if (!$rows) {
        return $result;
    }

    // A dry run leaves the cursor where it is, so the rows are pushed once
    // the account goes live.
    if (!$app['live']) {
        $result['pushed'] = count($rows);
        $result['last_id'] = (int) $rows[count($rows) - 1]['id'];

        return $result;
    }

    $token = pg_iys_token($app);

    if ($token['token'] === '') {
        $result['error'] = $token['error'];

        return $result;
    }

    foreach ($rows as $row) {
        $is_sms = ($row['channel'] === 'sms');
        $consents = array();

        if ($is_sms) {
            foreach (pg_iys_push_numbers($row) as $number) {
                $consents[] = pg_iys_sms_consent_body($number, $row['status'], $row['created_at']);
            }
        } else {
            $consents[] = pg_iys_consent_body($row['email'], $row['status'], $row['created_at']);
        }

        $consents = array_values(array_filter($consents));

        if (!$consents) {
            $result['skipped']++;
        }

        // A refusal may go to İYS for two numbers; a stop on the second one
        // keeps the cursor before the row, so both go again next time.
        foreach ($consents as $consent) {
            $answer = pg_iys_call(pg_iys_consent_request($app, $token['token'], $consent));

            // A database restarted while İYS answered would end the run before
            // the cursor is saved, and the row would be pushed again.
            if (function_exists('pg_db_guard_wait_back')) {
                pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20);
            }

            if ($answer['outcome'] === 'stop') {
                $result['error'] = $answer['error'];
                break 2;
            }

            if (($answer['outcome'] === 'ok') && $is_sms) {
                $result['pushed']++;

                // The contact whose answer it was; another contact with the
                // same number gets the status from İYS's changes.
                if ((int) $row['contact_id'] > 0) {
                    $audit_before = pg_audit_fetch_many('contacts', array((int) $row['contact_id']));
                    db("UPDATE contacts SET iys_sms_status = '" . (($consent['status'] === 'ONAY') ? 'approved' : 'refused') . "'
                        WHERE id = '" . (int) $row['contact_id'] . "'");
                    pg_audit_record_many('update', 'contacts', $audit_before);
                }
            } elseif ($answer['outcome'] === 'ok') {
                $result['pushed']++;
                $audit_before = pg_audit_fetch_by('contacts', 'email_address', $consent['recipient']);
                db("UPDATE contacts SET iys_email_status = '" . (($consent['status'] === 'ONAY') ? 'approved' : 'refused') . "'
                    WHERE " . pg_email_address_sql('email_address', $consent['recipient']));
                pg_audit_record_many('update', 'contacts', $audit_before);
            } else {
                $result['rejected']++;

                // Staff recorded this one from a submission and were told that
                // İYS may turn it down: its answer is said for each.
                if (pg_consent_log_submission($row['source']) > 0) {
                    log_activity(pg_log_lang(array(
                        'string' => 'İYS turned down the consent of form submission {var:1}: {var:2}',
                        'vars'   => array((string) pg_consent_log_submission($row['source']), (string) $answer['error']))));
                }

                if ($result['error'] === '') {
                    $result['error'] = $answer['error'];
                }
            }
        }

        $result['last_id'] = (int) $row['id'];

        if ($consents) {
            pg_iys_state_save(array('push_id' => $result['last_id']));
            $app['push_id'] = $result['last_id'];
        }
    }

    if ($result['last_id'] !== $app['push_id']) {
        pg_iys_state_save(array('push_id' => $result['last_id']));
    }

    return $result;
}

/**
 * Applies the changes recipients made through İYS. A refusal stops
 * commercial e-mail at once: the contacts with the address are opted out
 * and the refusal is written to the consent log (source iys, never pushed
 * back). An approval only records the status: whether the person wants the
 * mails is their own answer here, which a late page of changes must not undo.
 *
 * The SMS changes are applied the same way to the contacts with the number
 * (pg_iys_apply_sms_changes()) while the contacts carry iys_sms_status.
 *
 * @param array $app   pg_iys_app()
 * @param int   $pages pages of 999 changes per run
 * @param bool  $sms   apply the SMS changes too
 * @return array approved, refused, error, sms_approved, sms_refused
 */
function pg_iys_pull($app, $pages = 10, $sms = false)
{
    $result = array('approved' => 0, 'refused' => 0, 'error' => '', 'sms_approved' => 0, 'sms_refused' => 0);
    $token = pg_iys_token($app);

    if ($token['token'] === '') {
        $result['error'] = $token['error'];

        return $result;
    }

    $after = $app['pull_after'];

    for ($page = 0; $page < $pages; $page++) {
        $answer = pg_iys_call(pg_iys_changes_request($app, $token['token'], $after, 999));

        if ($answer['outcome'] !== 'ok') {
            $result['error'] = $answer['error'];
            break;
        }

        $read = pg_iys_changes_parse($answer);

        foreach ($read['changes'] as $change) {
            pg_iys_apply_change($change);
            $result[$change['status']]++;
        }

        if ($sms) {
            foreach (pg_iys_apply_sms_changes(pg_iys_sms_changes_parse($answer)) as $status => $count) {
                $result['sms_' . $status] += $count;
            }
        }

        if (($read['after'] === '') || ($read['after'] === $after)) {
            break;
        }

        $after = $read['after'];
        pg_iys_state_save(array('pull_after' => $after));

        // An empty page ends the list. A page of other channels' changes
        // alone does not: an e-mail refusal behind it is applied this run.
        if ($read['read'] === 0) {
            break;
        }
    }

    return $result;
}

/**
 * Whether a refusal given at İYS at $at came after a yes that still waits for
 * the proof of its address (pg_email_answers_kept()). Pure.
 *
 * @param array[] $rows consent_log rows of the person
 * @param int     $at   0 when İYS named no time
 * @return bool
 */
function pg_iys_ends_waiting(array $rows, $at)
{
    $last = pg_consent_log_current($rows)['email:marketing'] ?? array();

    return (($last['source'] ?? '') === 'account_unproven') && ($last['status'] !== 'refused')
        && (((int) $at <= 0) || ((int) $at >= (int) $last['created_at']));
}

/**
 * Writes one pulled change to the contacts with its address, leaving out a
 * contact whose own answer here is newer than the change
 * (pg_iys_change_outdated()).
 *
 * @param array $change pg_iys_changes_parse() change
 * @return void
 */
function pg_iys_apply_change($change)
{
    $ids = array();
    $logged = false;

    foreach ((array) db_items("SELECT id, opt_in FROM contacts WHERE " . pg_email_address_sql('email_address', $change['email']) . " ORDER BY id") as $contact) {
        $rows = pg_consent_log_rows(array('contact_id' => (int) $contact['id'], 'email' => $change['email']));
        $current = pg_consent_log_current(pg_iys_own_answers($rows));

        if (pg_iys_change_outdated($current, 'email:marketing', $change['at'])) {
            continue;
        }

        $ids[] = (int) $contact['id'];

        // One refusal row, for the first contact the refusal opts out, or
        // against an answer that waits for the proof of the address.
        if (($change['status'] === 'refused') && (((string) $contact['opt_in'] === '1') || pg_iys_ends_waiting($rows, $change['at'])) && !$logged && function_exists('pg_consent_log_record')) {
            $logged = true;
            pg_consent_log_record(array(
                'channel'    => 'email',
                'purpose'    => 'marketing',
                'status'     => 'refused',
                'source'     => 'iys',
                'email'      => $change['email'],
                'contact_id' => (int) $contact['id'],
                'created_at' => ($change['at'] > 0) ? $change['at'] : time(),
                'ip'         => '',
                'user_agent' => '',
            ));
        }
    }

    if (!$ids) {
        return;
    }

    $where = "id IN ('" . implode("', '", $ids) . "')";
    $audit_before = pg_audit_fetch_many('contacts', $ids);

    if ($change['status'] === 'refused') {
        db("UPDATE contacts SET opt_in = '0' WHERE " . $where . " AND (opt_in = '1')");
    }

    db("UPDATE contacts SET iys_email_status = '" . e($change['status']) . "' WHERE " . $where);

    // One line per contact with the address, the opt-out and the status together.
    pg_audit_record_many('update', 'contacts', $audit_before);
}

/**
 * Writes the SMS changes of one page to the contacts with each number: those
 * whose mobile number it is and those whose checkout answer was about it
 * (the billing phone of their latest order), the same contacts
 * pg_sms_marketing_permission() reads before sending to the number. The
 * page's numbers are looked up by the forms they may be stored in
 * (pg_iys_number_variants()), and each contact found is confirmed with
 * pg_sms_number(). A refusal stops marketing SMS at once: a contact whose
 * last answer here is a yes gets a refusal row (source iys, never pushed
 * back). An approval only records the status, as for e-mail.
 *
 * @param array[] $changes pg_iys_sms_changes_parse()
 * @return array approved, refused: changes applied
 */
function pg_iys_apply_sms_changes($changes)
{
    $applied = array('approved' => 0, 'refused' => 0);
    $variants = array();

    foreach ($changes as $change) {
        $variants = array_merge($variants, pg_iys_number_variants($change['number']));
    }

    if (!$variants) {
        return $applied;
    }

    $in = "('" . implode("', '", array_map('e', array_unique($variants))) . "')";

    $found = (array) db_items(
        "SELECT id, email_address, mobile_phone AS phone
        FROM contacts
        WHERE
            (mobile_phone <> '')
            AND (" . pg_sms_number_sql('mobile_phone') . " IN " . $in . ")");

    // The contacts whose checkout answer was about the number: the billing
    // phone of their latest placed order, as pg_iys_push_number() pushes it and
    // pg_sms_marketing_permission() reads it before sending to the number.
    $ordered = (array) db_items(
        "SELECT contacts.id, contacts.email_address, orders.contact_id, orders.order_date, orders.billing_phone_number AS phone
        FROM orders
        JOIN contacts ON contacts.id = orders.contact_id
        WHERE
            (orders.contact_id > 0)
            AND (" . pg_sms_number_sql('orders.billing_phone_number') . " IN " . $in . ")
            AND " . pg_sms_checkout_order_sql('orders') . "
            AND EXISTS (
                SELECT 1 FROM consent_log
                WHERE
                    (consent_log.contact_id = orders.contact_id)
                    AND (consent_log.channel = 'sms')
                    AND (consent_log.source = 'checkout'))");
    $found = array_merge($found, array_filter(pg_contact_since_rows('orders', $ordered), function ($row) {
        return (int) $row['contact_id'] > 0;
    }));

    $contacts = pg_iys_sms_contacts_by_number($found);

    // A number changed twice on one page ends in its last state.
    foreach ($changes as $change) {
        $applied[$change['status']]++;

        if (empty($contacts[$change['number']])) {
            continue;
        }

        $ids = array();

        foreach ($contacts[$change['number']] as $contact) {
            $current = pg_consent_log_current(pg_consent_log_rows(array('contact_id' => (int) $contact['id'])));

            // An answer here newer than the change is what İYS holds now.
            if (pg_iys_change_outdated($current, 'sms:marketing', $change['at'])) {
                continue;
            }

            $ids[] = (int) $contact['id'];

            if (($change['status'] === 'refused') && function_exists('pg_consent_log_record') && pg_iys_sms_refusal_needed($current)) {
                pg_consent_log_record(array(
                    'channel'    => 'sms',
                    'purpose'    => 'marketing',
                    'status'     => 'refused',
                    'source'     => 'iys',
                    'email'      => (string) $contact['email_address'],
                    'contact_id' => (int) $contact['id'],
                    'created_at' => ($change['at'] > 0) ? $change['at'] : time(),
                    'ip'         => '',
                    'user_agent' => '',
                ));
            }
        }

        if (!$ids) {
            continue;
        }

        $where = "id IN ('" . implode("', '", $ids) . "')";
        $audit_before = pg_audit_fetch_many('contacts', $ids);
        db("UPDATE contacts SET iys_sms_status = '" . e($change['status']) . "' WHERE " . $where);
        pg_audit_record_many('update', 'contacts', $audit_before);
    }

    return $applied;
}

/**
 * The daily run: push, then pull, so a refusal given here before the pull
 * is in İYS before İYS is read. A dry run calls nothing and logs what it
 * would push.
 *
 * @return array ran, reason, push, pull
 */
function pg_iys_run()
{
    $app = pg_iys_app();

    if (!pg_iys_app_complete($app) || !$app['email']) {
        return array('ran' => false, 'reason' => 'off', 'push' => null, 'pull' => null);
    }

    if (!pg_consent_log_ready() || !pg_schema_has('contacts', 'iys_email_status')) {
        return array('ran' => false, 'reason' => 'schema', 'push' => null, 'pull' => null);
    }

    // The SMS answers ride the same run once the contacts carry their status
    // column; until then only the e-mail rows are read.
    $sms = pg_schema_has('contacts', 'iys_sms_status');

    // The contact changes are the sync's own, also when a manager starts the
    // run from the panel.
    $was = pg_audit_as_job(true);
    $push = pg_iys_push($app, 500, $sms);

    if (!$app['live']) {
        pg_audit_as_job($was);

        if ($push['pushed'] > 0) {
            log_activity(lang(array('string' => 'İYS dry run: {var:1} consent answer(s) would be pushed (consent log rows {var:2}-{var:3}).', 'vars' => array($push['pushed'], $app['push_id'] + 1, $push['last_id']))), 'UNKNOWN');
        }

        return array('ran' => true, 'reason' => 'dry_run', 'push' => $push, 'pull' => null);
    }

    $pull = pg_iys_pull($app, 10, $sms);
    pg_audit_as_job($was);

    if ($push['rejected'] || ($push['error'] !== '') || ($pull['error'] !== '')) {
        log_activity(lang(array(
            'string' => 'İYS: {var:1} consent(s) pushed, {var:2} refused by İYS, {var:3} refusal(s) pulled. {var:4}',
            'vars' => array($push['pushed'], $push['rejected'], $pull['refused'] + $pull['sms_refused'], trim($push['error'] . ' ' . $pull['error'])))), 'UNKNOWN');
    }

    return array('ran' => true, 'reason' => 'live', 'push' => $push, 'pull' => $pull);
}
