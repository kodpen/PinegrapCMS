<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payments - PayPal Checkout on the Orders v2 API (the payment method
 * "PayPal Checkout"; the method "PayPal Express Checkout" stays the classic
 * NVP code in submit_order.php).
 *
 * A redirect driver: authorize() creates a PayPal order for the store
 * order's total and sends the visitor to PayPal to approve it. PayPal sends
 * them back to the checkout's return address, where complete() reads the
 * PayPal order again and captures it; nothing is taken before the visitor is
 * back and the store order still totals what was approved. The capture's id
 * is the order's transaction id, which refund() and cancel() give money back
 * by. The money moves only in complete(), in the visitor's own request;
 * notify() hears what PayPal decides later about a capture it left pending
 * (PAYMENT.CAPTURE.COMPLETED / DENIED, payment_callback.php).
 *
 * The API is called over HTTPS with an OAuth access token from the REST
 * app's client ID and secret (no SDK). Every operation is a thin wrapper
 * around a *_with() function that takes the settings and the HTTP caller, so
 * the whole flow can run against a stand-in for PayPal.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_refund_result.php');

function pg_payment_paypal_capabilities()
{
    return array('partial_refund', 'order_currency');
}

function pg_payment_paypal_fields()
{
    return array(
        array(
            'name'       => 'client_id',
            'label'      => lang('Client ID'),
            'help'       => lang('From the REST API app under Apps & Credentials in the PayPal Developer Dashboard, in the mode chosen on the Payment Methods card.'),
            'required'   => true,
            'max_length' => 255,
        ),
        array(
            'name'       => 'client_secret',
            'type'       => 'secret',
            'label'      => lang('Secret'),
            'help'       => lang('The secret of the same REST API app.'),
            'required'   => true,
            'max_length' => 255,
        ),
        array(
            'name'    => 'mode',
            'type'    => 'select',
            'label'   => lang('Mode'),
            'options' => array('live' => lang('Live'), 'sandbox' => lang('Sandbox (test)')),
            'default' => 'live',
        ),
        array(
            'name'       => 'webhook_id',
            'label'      => lang('Webhook ID'),
            'help'       => lang('Add the webhook address above to the same REST API app with the events Payment capture completed, Payment capture denied and Payment refund failed, and copy its webhook ID here; without it PayPal\'s messages are refused.'),
            'max_length' => 64,
        ),
    );
}

function pg_payment_paypal_authorize($order, $amount, $payment)
{
    return pg_payment_paypal_authorize_with($order, $amount, $payment, pg_payment_paypal_settings(), 'pg_payment_paypal_request');
}

function pg_payment_paypal_earlier($order, $amount, $context)
{
    $settings = pg_payment_paypal_order_settings(pg_payment_paypal_settings(), $order);

    if (($settings['client_id'] === '') || ($settings['client_secret'] === '')) {
        return pg_payment_paypal_earlier_unasked($order, pg_payment_no_keys_message(), 'pg_payment_earlier_log_has');
    }

    $token = pg_payment_paypal_token($settings, 'pg_payment_paypal_request');

    if (($token['token'] === '') && ($token['status'] === 401)) {
        return pg_payment_paypal_earlier_unasked($order, $token['message'], 'pg_payment_earlier_log_has');
    }

    if ($token['token'] === '') {
        return array('unclear' => true) + pg_payment_paypal_refused($order, lang('The payment service could not be reached.'), $token['message'], $token['code']);
    }

    $earlier = pg_payment_paypal_earlier_with($order, $amount, $settings, 'pg_payment_paypal_request', $token['token']);

    // Given back whole: whatever comes next may go on.
    if (($earlier !== null) && !empty($earlier['raw']['given_back'])) {
        return array('success' => true, 'status' => 'none', 'log' => $earlier['log']);
    }

    return ($earlier !== null) ? $earlier : array('success' => true, 'status' => 'none');
}

function pg_payment_paypal_look($order, $amount)
{
    $settings = pg_payment_paypal_order_settings(pg_payment_paypal_settings(), $order) + array('time' => time());

    if (($settings['client_id'] === '') || ($settings['client_secret'] === '')) {
        return pg_payment_paypal_earlier_unasked($order, pg_payment_no_keys_message(), 'pg_payment_earlier_log_has');
    }

    $token = pg_payment_paypal_token($settings, 'pg_payment_paypal_request');

    if ($token['token'] === '') {
        return ($token['status'] === 401)
            ? pg_payment_paypal_earlier_unasked($order, $token['message'], 'pg_payment_earlier_log_has')
            : pg_payment_earlier_unknown('PayPal', (int) pg_payment_paypal_order_value($order, 'id'), pg_payment_paypal_order_value($order, 'transaction_id'), $token['message']);
    }

    return pg_payment_paypal_look_with($order, $amount, $settings, 'pg_payment_paypal_request', $token['token']);
}

/**
 * The earlier payment of an order while the store holds no keys for PayPal, or
 * PayPal refuses them. The order keeps the PayPal order from the moment the
 * visitor was sent to approve it, approved or not; money is taken only by the
 * store's own capture. A capture nobody answered left its line in the Site
 * Log, and then the money may be there; without one nothing was taken, and
 * the order goes on.
 *
 * @param array    $order   the orders row
 * @param string   $message why PayPal cannot be asked
 * @param callable $logged  pg_payment_earlier_log_has() or a stand-in
 * @return array
 */
function pg_payment_paypal_earlier_unasked($order, $message, $logged)
{
    $order_id = (int) pg_payment_paypal_order_value($order, 'id');
    $payment = pg_payment_paypal_order_value($order, 'transaction_id');

    if (call_user_func($logged, pg_payment_unanswered_line('PayPal', $order_id, '%'), (int) pg_payment_paypal_order_value($order, 'order_date'))) {
        return pg_payment_earlier_unknown('PayPal', $order_id, $payment, $message);
    }

    return array(
        'success' => true,
        'status'  => 'none',
        'log'     => array(pg_log_lang(array(
            'string' => 'PayPal could not be asked about payment {var:1} of order #{var:2} ({var:3}). The store never asked PayPal to take it, so the order goes on without it.',
            'vars'   => array($payment, $order_id, (string) $message)))),
    );
}

function pg_payment_paypal_complete($order, $amount, $return, $state)
{
    return pg_payment_paypal_complete_with($order, $amount, $return, $state, pg_payment_paypal_settings(), 'pg_payment_paypal_request');
}

function pg_payment_paypal_refund($order, $amount, $lines)
{
    return pg_payment_paypal_refund_with($order, $amount, pg_payment_paypal_settings(), 'pg_payment_paypal_request');
}

function pg_payment_paypal_refund_result($order, $sent)
{
    return pg_payment_paypal_refund_result_with($order, $sent, pg_payment_paypal_settings(), 'pg_payment_paypal_request');
}

function pg_payment_paypal_cancel($order, $transaction_id)
{
    return pg_payment_paypal_cancel_with($order, $transaction_id, pg_payment_paypal_settings(), 'pg_payment_paypal_request');
}

function pg_payment_paypal_notify($headers, $body)
{
    return pg_payment_paypal_notify_with($headers, $body, pg_payment_paypal_settings(), 'pg_payment_paypal_request');
}

/* ---------------------------------------------------------------------------
   Settings, amounts and the API
   --------------------------------------------------------------------------- */

/**
 * The store's PayPal settings.
 *
 * @return array client_id, client_secret, mode ('live' or 'sandbox'),
 *               webhook_id, currency (uppercase ISO code), locale ('' for PayPal's own)
 */
function pg_payment_paypal_settings()
{
    $locale = strtolower(trim((string) lang(array('info' => ''))));

    return array(
        'client_id'     => trim(pg_payment_setting('paypal', 'client_id')),
        'client_secret' => trim(pg_payment_setting('paypal', 'client_secret')),
        'mode'          => (pg_payment_setting('paypal', 'mode') === 'sandbox') ? 'sandbox' : 'live',
        'webhook_id'    => trim(pg_payment_setting('paypal', 'webhook_id')),
        'currency'      => strtoupper(defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''),
        'locale'        => (preg_match('/^[a-z]{2}$/', $locale) === 1) ? $locale : '',
    );
}

/**
 * The settings with the currency an order is charged in: the order's
 * charged currency (a market's order), the store's base currency for every
 * other order. Its amounts are already in that currency, so nothing is
 * converted. Pure; giving it its own answer again changes nothing.
 *
 * @param array $settings pg_payment_paypal_settings()
 * @param array $order    the orders row (charged_currency)
 * @return array the settings, currency uppercase
 */
function pg_payment_paypal_order_settings($settings, $order)
{
    $base = isset($settings['currency']) ? (string) $settings['currency'] : '';

    if ($base === '') {
        return $settings;
    }

    $settings['currency'] = pg_order_amount_currency(is_array($order) ? $order : array(), $base);

    return $settings;
}

/**
 * The API's address for a mode.
 *
 * @param string $mode
 * @return string
 */
function pg_payment_paypal_host($mode)
{
    return ($mode === 'sandbox') ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
}

/**
 * The currencies PayPal takes payments in (its currency codes reference).
 * The Turkish lira is not among them.
 *
 * @return array
 */
function pg_payment_paypal_currencies()
{
    return array('AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'TWD', 'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD');
}

/**
 * Store hundredths as the decimal text PayPal takes: two decimals, none for
 * the currencies PayPal counts in whole units (HUF, JPY, TWD).
 *
 * @param int|float $hundredths
 * @param string    $currency
 * @return string '' when the amount cannot be written in the currency (a
 *                fraction of a whole-unit currency)
 */
function pg_payment_paypal_value($hundredths, $currency)
{
    $hundredths = (int) round((float) $hundredths);

    if (in_array((string) $currency, array('HUF', 'JPY', 'TWD'), true)) {
        return (($hundredths % 100) === 0) ? (string) intdiv($hundredths, 100) : '';
    }

    return pg_payment_decimal($hundredths);
}

/**
 * One request to PayPal.
 *
 * @param string $method  GET or POST
 * @param string $url
 * @param array  $headers header lines
 * @param string $body    '' for none
 * @return array status (the HTTP status, 0 when PayPal was not reached),
 *               body (the decoded answer, null when it was not JSON),
 *               error (why PayPal was not reached)
 */
function pg_payment_paypal_request($method, $url, $headers, $body)
{
    // pg_curl_run() adds the proxy, the user agent and the TLS settings;
    // PayPal's hosts are fixed, so no address check.
    $call = pg_curl_run($method, $url, array(
        'headers'         => $headers,
        'body'            => (($method === 'POST') && ($body !== '')) ? $body : null,
        'timeout'         => 60,
        'connect_timeout' => 10,
    ));

    if (($call['status'] === 0) && ($call['error'] !== '')) {
        $hint = ($call['errno'] !== 0) ? (string) pg_curl_tls_hint($call['errno']) : '';

        return array('status' => 0, 'body' => null, 'error' => trim($call['error'] . ' ' . $hint));
    }

    $decoded = json_decode((string) $call['body'], true);

    return array('status' => (int) $call['status'], 'body' => is_array($decoded) ? $decoded : null, 'error' => '');
}

/**
 * Reads what the HTTP caller answered into one shape.
 *
 * @param mixed $response
 * @return array ok (bool: a 2xx answer with a body), status, body (array),
 *               message (PayPal's or the transport's words), code (the
 *               first detail's issue or the error's name; 'unreached' when
 *               PayPal did not answer)
 */
function pg_payment_paypal_read($response)
{
    $response = is_array($response) ? $response : array();
    $status = isset($response['status']) ? (int) $response['status'] : 0;
    $body = (isset($response['body']) && is_array($response['body'])) ? $response['body'] : array();
    $ok = ($status >= 200) && ($status < 300) && ($body !== array());

    $message = '';
    $code = ($status === 0) ? 'unreached' : '';

    if ($status === 0) {
        $message = isset($response['error']) ? trim((string) $response['error']) : '';
    } elseif (!$ok) {
        $detail = (isset($body['details'][0]) && is_array($body['details'][0])) ? $body['details'][0] : array();

        foreach (array($detail, $body) as $source) {
            foreach (array('issue', 'name', 'error') as $code_key) {
                if (($code === '') && isset($source[$code_key]) && is_scalar($source[$code_key])) {
                    $code = trim((string) $source[$code_key]);
                }
            }

            foreach (array('description', 'message', 'error_description') as $message_key) {
                if (($message === '') && isset($source[$message_key]) && is_scalar($source[$message_key])) {
                    $message = trim((string) $source[$message_key]);
                }
            }
        }

        if ($message === '') {
            $message = 'HTTP ' . $status;
        }
    }

    return array('ok' => $ok, 'status' => $status, 'body' => $body, 'message' => $message, 'code' => $code);
}

/**
 * An access token for the REST app.
 *
 * @param array    $settings pg_payment_paypal_settings()
 * @param callable $http
 * @return array token ('' when none), and the read answer's message and code
 */
function pg_payment_paypal_token($settings, $http)
{
    $read = pg_payment_paypal_read(call_user_func(
        $http,
        'POST',
        pg_payment_paypal_host($settings['mode']) . '/v1/oauth2/token',
        array(
            'Authorization: Basic ' . base64_encode($settings['client_id'] . ':' . $settings['client_secret']),
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
        ),
        'grant_type=client_credentials'));

    $token = ($read['ok'] && isset($read['body']['access_token']) && is_string($read['body']['access_token'])) ? $read['body']['access_token'] : '';

    return array('token' => $token, 'message' => $read['message'], 'code' => ($token === '' && $read['code'] === '') ? 'no_token' : $read['code'], 'status' => (int) $read['status']);
}

/**
 * One call to PayPal's REST API with a token.
 *
 * @param callable $http
 * @param array    $settings
 * @param string   $token
 * @param string   $method
 * @param string   $path       /v2/...
 * @param array|null $body     null for none; an empty array is sent as {}
 * @param string   $request_id PayPal-Request-Id ('' for none): PayPal answers
 *                             a repeat of the same id with the first result
 * @return array pg_payment_paypal_read()
 */
function pg_payment_paypal_call($http, $settings, $token, $method, $path, $body = null, $request_id = '')
{
    $headers = array(
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
        'Prefer: return=representation',
    );

    if ($request_id !== '') {
        $headers[] = 'PayPal-Request-Id: ' . $request_id;
    }

    $json = ($body === null) ? '' : (($body === array()) ? '{}' : (string) json_encode($body));

    return pg_payment_paypal_read(call_user_func($http, ($method === 'POST') ? 'POST' : 'GET', pg_payment_paypal_host($settings['mode']) . $path, $headers, $json));
}

/**
 * One value of the orders row, '' when the row does not have it.
 *
 * @param array  $order
 * @param string $name
 * @return string
 */
function pg_payment_paypal_order_value($order, $name)
{
    return (is_array($order) && isset($order[$name]) && is_scalar($order[$name])) ? (string) $order[$name] : '';
}

/**
 * A refused payment's answer, with the line the activity log keeps.
 *
 * @param array  $order
 * @param string $error   the visitor's sentence
 * @param string $message PayPal's words, for the log
 * @param string $code
 * @param array  $state   what to keep waiting with (empty ends the wait)
 * @return array
 */
function pg_payment_paypal_refused($order, $error, $message, $code, $state = array())
{
    $detail = ($message !== '') ? $message : $error;

    return array(
        'success' => false,
        'error'   => $error,
        'state'   => $state,
        'log'     => array(pg_log_lang(array('string' => 'PayPal Checkout payment for order #{var:1} was not accepted: {var:2}{var:3}.', 'vars' => array((int) pg_payment_paypal_order_value($order, 'id'), $detail, (($code !== '') ? ' (' . $code . ')' : ''))))),
        'raw'     => array('message' => $message, 'code' => $code),
    );
}

/**
 * A refusal PayPal took no money with: the order was not approved, or its
 * capture was refused. raw.untaken says it to a caller who may let go of the
 * payment. Pure.
 *
 * @param array $answer pg_payment_paypal_refused()
 * @return array
 */
function pg_payment_paypal_untaken($answer)
{
    $answer['raw']['untaken'] = true;

    return $answer;
}

/**
 * The sentence the visitor reads for a refusal.
 *
 * @param string $code
 * @return string
 */
function pg_payment_paypal_visitor_error($code)
{
    switch ((string) $code) {
        case 'unreached':
            return lang('The payment service could not be reached.');

        case 'INSTRUMENT_DECLINED':
        case 'PAYER_CANNOT_PAY':
        case 'TRANSACTION_REFUSED':
        case 'PAYEE_BLOCKED_TRANSACTION':
        case 'DECLINED':
            return lang('PayPal declined the payment. Please choose another way to pay.');
    }

    return lang('The payment was not accepted.');
}

/**
 * The first purchase unit of a PayPal order.
 *
 * @param array $paypal_order
 * @return array
 */
function pg_payment_paypal_unit($paypal_order)
{
    return (isset($paypal_order['purchase_units'][0]) && is_array($paypal_order['purchase_units'][0])) ? $paypal_order['purchase_units'][0] : array();
}

/**
 * The first capture of a PayPal order.
 *
 * @param array $paypal_order
 * @return array
 */
function pg_payment_paypal_capture_of($paypal_order)
{
    $unit = pg_payment_paypal_unit($paypal_order);

    return (isset($unit['payments']['captures'][0]) && is_array($unit['payments']['captures'][0])) ? $unit['payments']['captures'][0] : array();
}

/**
 * Whether an amount object of PayPal's is the given hundredths in the store's
 * currency.
 *
 * @param mixed  $money      array with currency_code and value
 * @param int    $hundredths
 * @param string $currency
 * @return bool
 */
function pg_payment_paypal_money_is($money, $hundredths, $currency)
{
    return is_array($money)
        && isset($money['currency_code'], $money['value'])
        && (strtoupper((string) $money['currency_code']) === $currency)
        && (pg_payment_hundredths(is_scalar($money['value']) ? (string) $money['value'] : null) === (int) $hundredths);
}

/**
 * Whether a string can be a PayPal order, capture or refund id.
 *
 * @param mixed $id
 * @return bool
 */
function pg_payment_paypal_id_valid($id)
{
    return is_string($id) && (preg_match('/^[A-Z0-9]{1,36}$/', $id) === 1);
}

/* ---------------------------------------------------------------------------
   Operations
   --------------------------------------------------------------------------- */

/**
 * Creates the PayPal order for the store order's total and sends the visitor
 * to PayPal to approve it. Nothing is taken yet.
 *
 * @param array    $order    orders row
 * @param int      $amount   hundredths: the order total
 * @param array    $payment  return_url (where PayPal sends the visitor back,
 *                           approved or not)
 * @param array    $settings pg_payment_paypal_settings()
 * @param callable $http
 * @return array an answer: redirect to PayPal, with the state complete()
 *               checks the return against
 */
function pg_payment_paypal_authorize_with($order, $amount, $payment, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_paypal_order_settings($settings, $order);
    $return_url = (is_array($payment) && isset($payment['return_url']) && is_string($payment['return_url'])) ? $payment['return_url'] : '';

    if (($settings['client_id'] === '') || ($settings['client_secret'] === '') || (preg_match('#^https?://[^\s/]+#i', $return_url) !== 1)) {
        return pg_payment_failure(lang('This payment method is not available.'));
    }

    if (!in_array($settings['currency'], pg_payment_paypal_currencies(), true)) {
        return pg_payment_paypal_refused($order, lang('PayPal does not take payments in this currency.'), 'the order currency ' . ($settings['currency'] !== '' ? $settings['currency'] : '(none)') . ' is not one PayPal takes', '');
    }

    $order_id = pg_payment_paypal_order_value($order, 'id');
    $value = pg_payment_paypal_value($amount, $settings['currency']);

    if (($order_id === '') || ((int) $amount <= 0) || ($value === '')) {
        return pg_payment_failure(lang('The payment was not accepted.'));
    }

    $token = pg_payment_paypal_token($settings, $http);

    if ($token['token'] === '') {
        return pg_payment_paypal_refused($order, ($token['code'] === 'unreached') ? lang('The payment service could not be reached.') : lang('This payment method is not available.'), $token['message'], $token['code']);
    }

    // The order may have been paid already, by a capture whose answer never
    // came back: it is asked about before another payment is started.
    $earlier = pg_payment_paypal_earlier_with($order, $amount, $settings, $http, $token['token']);

    if ($earlier !== null) {
        return $earlier;
    }

    $unit = array(
        'custom_id' => $order_id,
        'amount'    => array('currency_code' => $settings['currency'], 'value' => $value),
    );

    $reference_code = pg_payment_paypal_order_value($order, 'reference_code');

    if ($reference_code !== '') {
        $unit['description'] = substr('Order ' . $reference_code, 0, 127);
    }

    // The visitor comes back to the same address whether they approved or
    // cancelled: complete() reads which from PayPal.
    $context = array(
        'return_url'          => $return_url,
        'cancel_url'          => $return_url,
        'user_action'         => 'PAY_NOW',
        'shipping_preference' => 'NO_SHIPPING',
    );

    if ($settings['locale'] !== '') {
        $context['locale'] = $settings['locale'];
    }

    $source = array('experience_context' => $context);
    $email = pg_payment_paypal_order_value($order, 'billing_email_address');

    if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
        $source['email_address'] = $email;
    }

    $call = pg_payment_paypal_call($http, $settings, $token['token'], 'POST', '/v2/checkout/orders', array(
        'intent'         => 'CAPTURE',
        'purchase_units' => array($unit),
        'payment_source' => array('paypal' => $source),
    ), 'pg-create-' . $order_id . '-' . bin2hex(random_bytes(8)));

    if (!$call['ok']) {
        return pg_payment_paypal_refused($order, pg_payment_paypal_visitor_error($call['code']), $call['message'], $call['code']);
    }

    $paypal_id = isset($call['body']['id']) ? $call['body']['id'] : '';
    $approve = '';

    foreach ((isset($call['body']['links']) && is_array($call['body']['links'])) ? $call['body']['links'] : array() as $link) {
        if (($approve === '') && is_array($link) && isset($link['rel'], $link['href']) && in_array($link['rel'], array('payer-action', 'approve'), true) && is_string($link['href'])) {
            $approve = $link['href'];
        }
    }

    if (!pg_payment_paypal_id_valid($paypal_id) || (preg_match('#^https://[^\s/]+#i', $approve) !== 1)) {
        return pg_payment_paypal_refused($order, lang('The payment service gave an answer that cannot be read. Check the payment on the service\'s own screen before trying again.'), 'PayPal order ' . (is_string($paypal_id) && ($paypal_id !== '') ? $paypal_id : '(none)') . ' came without an approval address', '');
    }

    return array(
        'success'        => true,
        'status'         => 'redirect',
        'transaction_id' => $paypal_id,
        'redirect_url'   => $approve,
        'amount'         => (int) $amount,
        'state'          => array('paypal_order' => $paypal_id, 'order_id' => $order_id, 'amount' => (int) $amount),
        'log'            => array(pg_log_lang(array('string' => 'PayPal Checkout payment for order #{var:1} was started (PayPal order {var:2}).', 'vars' => array((int) $order_id, $paypal_id)))),
    );
}

/**
 * What became of the PayPal order an order still incomplete keeps from an
 * earlier attempt (written when the visitor was sent to PayPal). One captured
 * for the order's total pays the order, so the visitor is not sent to pay
 * again; one captured for another total is refunded in full
 * (pg_payment_paypal_capture_answer()). When PayPal does not say, no other
 * payment is started. An order never captured took nothing.
 *
 * @param array    $order    orders row (status, transaction_id, total)
 * @param int      $amount   hundredths the order totals now
 * @param array    $settings
 * @param callable $http
 * @param string   $token
 * @return array|null what authorize() answers; null to start a new payment
 */
function pg_payment_paypal_earlier_with($order, $amount, $settings, $http, $token)
{
    $paypal_id = pg_payment_paypal_order_value($order, 'transaction_id');
    $order_id = pg_payment_paypal_order_value($order, 'id');

    if ((pg_payment_paypal_order_value($order, 'status') !== 'incomplete') || !pg_payment_paypal_id_valid($paypal_id)) {
        return null;
    }

    $read = pg_payment_paypal_call($http, $settings, $token, 'GET', '/v2/checkout/orders/' . $paypal_id);

    if (!$read['ok']) {
        // Only "no such order" says something of the payment.
        return ($read['status'] !== 404)
            ? array('unclear' => true) + pg_payment_paypal_refused($order, lang('The payment service could not be reached.'), $read['message'], $read['code'], array(
                'paypal_order' => $paypal_id,
                'order_id'     => $order_id,
                'amount'       => (int) pg_payment_paypal_order_value($order, 'total'),
            ))
            : null;
    }

    $unit = pg_payment_paypal_unit($read['body']);
    $capture = pg_payment_paypal_capture_of($read['body']);
    $status = (isset($read['body']['status']) && is_string($read['body']['status'])) ? $read['body']['status'] : '';

    // An answer without its status, or a completed order without its number or
    // capture, does not say whether the money was taken.
    if (($status === '') || (($status === 'COMPLETED') && !isset($unit['custom_id'], $capture['status']))) {
        return pg_payment_earlier_unknown('PayPal', (int) $order_id, $paypal_id, 'PayPal order ' . ($status !== '' ? $status : '(no status)'));
    }

    if (($status !== 'COMPLETED')
        || ((string) $unit['custom_id'] !== $order_id)
        || !in_array($capture['status'], array('COMPLETED', 'PENDING'), true)) {
        return null;
    }

    $answer = pg_payment_paypal_capture_answer($order, $amount, (int) $amount, $read['body'], $settings, $http, $token);

    // Taken for another total and still there: nothing new is started.
    if (isset($answer['raw']['given_back']) && !$answer['raw']['given_back']) {
        return pg_payment_earlier_kept($order_id, $answer['log'], '');
    }

    return $answer;
}

/**
 * What PayPal says of an order's PayPal order, with nothing captured or given
 * back (pg_payment_<key>_look() in driver.php). A capture under review waits
 * until PayPal decides; an order nobody captured ends with
 * pg_payment_look_seconds(), as only the visit that started it captures it.
 *
 * @param array    $order
 * @param int      $amount   hundredths the order totals now
 * @param array    $settings the order's own; time
 * @param callable $http
 * @param string   $token
 * @return array an answer: paid, waiting, none, or a failure
 */
function pg_payment_paypal_look_with($order, $amount, $settings, $http, $token)
{
    $none = array('success' => true, 'status' => 'none');
    $waiting = array('success' => true, 'status' => 'waiting');
    $paypal_id = pg_payment_paypal_order_value($order, 'transaction_id');
    $order_id = pg_payment_paypal_order_value($order, 'id');

    if ((pg_payment_paypal_order_value($order, 'status') !== 'incomplete') || !pg_payment_paypal_id_valid($paypal_id)) {
        return $none;
    }

    $read = pg_payment_paypal_call($http, $settings, $token, 'GET', '/v2/checkout/orders/' . $paypal_id);

    if (!$read['ok']) {
        return ($read['status'] === 404) ? $none : pg_payment_earlier_unknown('PayPal', (int) $order_id, $paypal_id, $read['message']);
    }

    $status = (isset($read['body']['status']) && is_string($read['body']['status'])) ? $read['body']['status'] : '';
    $unit = pg_payment_paypal_unit($read['body']);

    if ($status === '') {
        return pg_payment_earlier_unknown('PayPal', (int) $order_id, $paypal_id, '');
    }

    if (!isset($unit['custom_id']) || ((string) $unit['custom_id'] !== $order_id) || ($status === 'VOIDED')) {
        return $none;
    }

    if ($status !== 'COMPLETED') {
        $created = isset($read['body']['create_time']) && is_string($read['body']['create_time']) ? strtotime($read['body']['create_time']) : false;

        // Without its time, the order's own payment is taken as just begun.
        return (($created !== false) && ((int) $settings['time'] - $created >= pg_payment_look_seconds())) ? $none : $waiting;
    }

    $capture = pg_payment_paypal_capture_of($read['body']);
    $captured = (isset($capture['status']) && is_string($capture['status'])) ? $capture['status'] : '';

    if (in_array($captured, array('DECLINED', 'FAILED', 'REFUNDED'), true)) {
        return $none;
    }

    // Under review, given back in part or taken for another total.
    if (($captured !== 'COMPLETED') || !pg_payment_paypal_money_is($capture['amount'] ?? null, $amount, $settings['currency'])) {
        return $waiting;
    }

    return pg_payment_paypal_capture_answer($order, $amount, (int) $amount, $read['body'], $settings, $http, $token);
}

/**
 * The visitor is back from PayPal. The PayPal order this checkout started is
 * read again; an approved one is captured only while the store order still
 * totals what the visitor approved. What PayPal appended to the return
 * address is not read: only what PayPal answers about the order decides.
 *
 * @param array    $order
 * @param int      $amount   hundredths the order totals now
 * @param array    $return   the request (not read)
 * @param array    $state    paypal_order, order_id, amount (hundredths)
 * @param array    $settings
 * @param callable $http
 * @return array an answer: paid or pending with the capture's id
 */
function pg_payment_paypal_complete_with($order, $amount, $return, $state, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_paypal_order_settings($settings, $order);
    $state = is_array($state) ? $state : array();
    $paypal_id = isset($state['paypal_order']) ? $state['paypal_order'] : '';
    $order_id = pg_payment_paypal_order_value($order, 'id');
    $started = isset($state['amount']) ? (int) $state['amount'] : -1;

    // Nothing is asked of PayPal for a return this checkout did not start;
    // the wait goes on, so the real return can still finish it.
    if (!pg_payment_paypal_id_valid($paypal_id) || ($order_id === '') || !isset($state['order_id']) || ((string) $state['order_id'] !== $order_id)) {
        return array('success' => false, 'error' => lang('The payment could not be verified. Please try again.'), 'state' => $state);
    }

    // PayPal cannot be asked: no keys, no token, no answer. The payment may
    // have been captured by an earlier return, so the wait goes on.
    $unanswered = function ($call) use ($order_id, $state) {
        return pg_payment_return_unanswered('PayPal', $order_id, ($call['message'] !== '') ? $call['message'] : 'HTTP ' . (int) ($call['status'] ?? 0), $state, $call['code']);
    };

    if (($settings['client_id'] === '') || ($settings['client_secret'] === '')) {
        return $unanswered(array('message' => pg_payment_no_keys_message(), 'code' => ''));
    }

    $token = pg_payment_paypal_token($settings, $http);

    if ($token['token'] === '') {
        return $unanswered($token);
    }

    $read = pg_payment_paypal_call($http, $settings, $token['token'], 'GET', '/v2/checkout/orders/' . $paypal_id);

    // Only "no such order" says something of the payment.
    if (!$read['ok'] && ($read['status'] !== 404)) {
        return $unanswered($read);
    }

    if (!$read['ok']) {
        return pg_payment_paypal_refused($order, lang('The payment could not be verified. Please try again.'), $read['message'], $read['code'], $state);
    }

    $paypal_order = $read['body'];
    $unit = pg_payment_paypal_unit($paypal_order);

    $belongs = (isset($paypal_order['id']) && ($paypal_order['id'] === $paypal_id))
        && (isset($unit['custom_id']) && ((string) $unit['custom_id'] === $order_id))
        && pg_payment_paypal_money_is(isset($unit['amount']) ? $unit['amount'] : null, $started, $settings['currency']);

    if (!$belongs) {
        return pg_payment_paypal_refused($order, lang('The payment service gave an answer that cannot be read. Check the payment on the service\'s own screen before trying again.'), 'PayPal order ' . $paypal_id . ' does not match the order', '');
    }

    $status = (isset($paypal_order['status']) && is_string($paypal_order['status'])) ? $paypal_order['status'] : '';

    switch ($status) {
        case 'APPROVED':
            // The order changed while the visitor was at PayPal: the approved
            // payment is left uncaptured, so nothing is taken.
            if ($started !== (int) $amount) {
                return array(
                    'success' => false,
                    'error'   => lang('The order total changed while you were at PayPal. Nothing was charged. Please review your order and try again.'),
                    'log'     => array(pg_log_lang(array('string' => 'PayPal order {var:1} for order #{var:2} was approved for {var:3}, the order now totals {var:4}; it was not captured.', 'vars' => array($paypal_id, (int) $order_id, pg_payment_decimal($started), pg_payment_decimal($amount))))),
                );
            }

            // A repeat of the same capture (a reload of the return) is
            // answered by PayPal with the first result.
            $capture = pg_payment_paypal_call($http, $settings, $token['token'], 'POST', '/v2/checkout/orders/' . $paypal_id . '/capture', array(), 'pg-capture-' . $paypal_id);

            if (!$capture['ok'] && ($capture['code'] === 'ORDER_ALREADY_CAPTURED')) {
                // Another return captured it at the same moment (before PayPal
                // kept that answer under the request id): what was taken is
                // read from the order; a read that does not show it keeps the
                // wait.
                $again = pg_payment_paypal_call($http, $settings, $token['token'], 'GET', '/v2/checkout/orders/' . $paypal_id);

                if ($again['ok'] && isset($again['body']['id'], $again['body']['status']) && ($again['body']['id'] === $paypal_id) && ($again['body']['status'] === 'COMPLETED')) {
                    return pg_payment_paypal_capture_answer($order, $amount, $started, $again['body'], $settings, $http, $token['token'], $state);
                }

                return $unanswered($capture);
            }

            if (!$capture['ok']) {
                // Not reached, a server error or an answer that cannot be
                // read: the capture may have been made, so the wait goes on
                // and the next return reads the order again (and repeats the
                // capture under the same request id). Only PayPal's own
                // refusal ends it.
                if (pg_payment_paypal_capture_unclear($capture)) {
                    return $unanswered($capture);
                }

                return pg_payment_paypal_untaken(pg_payment_paypal_refused($order, pg_payment_paypal_visitor_error($capture['code']), $capture['message'], $capture['code']));
            }

            return pg_payment_paypal_capture_answer($order, $amount, $started, $capture['body'], $settings, $http, $token['token'], $state);

        // Captured already (the first return's answer was lost): what was
        // taken is read from the order.
        case 'COMPLETED':
            return pg_payment_paypal_capture_answer($order, $amount, $started, $paypal_order, $settings, $http, $token['token'], $state);

        case 'CREATED':
        case 'PAYER_ACTION_REQUIRED':
        case 'VOIDED':
            return pg_payment_paypal_untaken(pg_payment_paypal_refused($order, lang('The payment was cancelled.'), 'PayPal order ' . $paypal_id . ' is ' . $status, ''));
    }

    return pg_payment_paypal_refused($order, lang('The payment was not accepted.'), 'PayPal order ' . $paypal_id . ' is ' . ($status !== '' ? $status : '(no status)'), '');
}

/**
 * Reads the capture of a PayPal order into an answer. A capture for another
 * amount than the order totals now is refunded in full.
 *
 * @param array    $order
 * @param int      $amount       hundredths the order totals now
 * @param int      $started      hundredths the PayPal order was made for
 * @param array    $paypal_order the order as the capture or a read answered
 * @param array    $settings
 * @param callable $http
 * @param string   $token
 * @param array    $state        kept when the answer does not say what was
 *                               taken
 * @return array
 */
function pg_payment_paypal_capture_answer($order, $amount, $started, $paypal_order, $settings, $http, $token, $state = array())
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_paypal_order_settings($settings, $order);
    $order_id = (int) pg_payment_paypal_order_value($order, 'id');
    $capture = pg_payment_paypal_capture_of($paypal_order);
    $capture_id = isset($capture['id']) ? $capture['id'] : '';
    $status = (isset($capture['status']) && is_string($capture['status'])) ? $capture['status'] : '';

    if (!pg_payment_paypal_id_valid($capture_id)) {
        return pg_payment_paypal_refused($order, lang('The payment service gave an answer that cannot be read. Check the payment on the service\'s own screen before trying again.'), 'PayPal order ' . (isset($paypal_order['id']) && is_string($paypal_order['id']) ? $paypal_order['id'] : '(none)') . ' has no capture', '', $state);
    }

    if (in_array($status, array('DECLINED', 'FAILED'), true)) {
        return pg_payment_paypal_refused($order, pg_payment_paypal_visitor_error('DECLINED'), 'capture ' . $capture_id . ' is ' . $status, $status);
    }

    if (!in_array($status, array('COMPLETED', 'PENDING'), true)) {
        return pg_payment_paypal_refused($order, lang('The payment was not accepted.'), 'capture ' . $capture_id . ' is ' . ($status !== '' ? $status : '(no status)'), '');
    }

    // Money was taken for another total than the order has now: it is given
    // back, and the visitor is told only what really happened.
    if (($started !== (int) $amount) || !pg_payment_paypal_money_is(isset($capture['amount']) ? $capture['amount'] : null, $amount, $settings['currency'])) {
        $void = pg_payment_paypal_refund_call($http, $settings, $token, $capture_id, null, 'pg-void-' . $capture_id);
        $given = $void['ok'] && isset($void['body']['status']) && in_array($void['body']['status'], array('COMPLETED', 'PENDING'), true);

        return array(
            'success' => false,
            'error'   => $given
                ? lang('The order total changed while the payment was being verified. The payment was cancelled. Please review your order and try again.')
                : lang('The order total changed while the payment was being verified, and the payment could not be undone automatically. The store will refund it. Please review your order before paying again.'),
            'log'     => array(
                pg_log_lang(array('string' => 'PayPal capture {var:1} for order #{var:2} does not match the order total {var:3}.', 'vars' => array($capture_id, $order_id, pg_payment_decimal($amount)))),
                $given
                    ? pg_log_lang(array('string' => 'PayPal capture {var:1} was refunded in full.', 'vars' => array($capture_id)))
                    : pg_log_lang(array('string' => 'PayPal capture {var:1} could not be refunded. MANUAL REFUND REQUIRED. Gateway message: {var:2}', 'vars' => array($capture_id, ($void['message'] !== '') ? $void['message'] : pg_log_lang(array('string' => '(no message)'))))),
            ),
            'raw'     => array('given_back' => $given),
        );
    }

    $reason = (isset($capture['status_details']['reason']) && is_scalar($capture['status_details']['reason'])) ? (string) $capture['status_details']['reason'] : pg_log_lang(array('string' => 'not given'));

    return array(
        'success'        => true,
        // A pending capture (an eCheck, a review on PayPal's side) settles
        // later; the order is placed unpaid (paid_at 0, pg_order_checkout_paid_at())
        // and waits for the operator to record the payment.
        'status'         => ($status === 'PENDING') ? 'pending' : 'paid',
        'transaction_id' => $capture_id,
        'amount'         => (int) $amount,
        'log'            => ($status === 'PENDING')
            ? array(pg_log_lang(array('string' => 'PayPal Checkout payment for order #{var:1} is PENDING on PayPal (capture {var:2}, reason {var:3}). Check it on PayPal before shipping: PayPal may still deny it. The order waits as awaiting payment until Payment Received records it.', 'vars' => array($order_id, $capture_id, $reason))))
            : array(pg_log_lang(array('string' => 'PayPal Checkout payment for order #{var:1} was taken (capture {var:2}).', 'vars' => array($order_id, $capture_id)))),
    ) + (($status === 'COMPLETED') ? pg_payment_paypal_fee($capture, $amount, $settings) : array());
}

/**
 * The fee PayPal kept of a completed capture (seller_receivable_breakdown's
 * paypal_fee). It is in the capture's currency, the store's own (complete()
 * checks the amount); a fee in another currency than the breakdown's gross
 * is given with no rate, so the caller converts it at the day's rate.
 *
 * @param array $capture  the capture
 * @param int   $amount   hundredths of the store's currency the capture was for
 * @param array $settings
 * @return array pg_payment_fee(); empty when PayPal gave none
 */
function pg_payment_paypal_fee($capture, $amount, $settings)
{
    $breakdown = (isset($capture['seller_receivable_breakdown']) && is_array($capture['seller_receivable_breakdown'])) ? $capture['seller_receivable_breakdown'] : array();
    $fee = (isset($breakdown['paypal_fee']) && is_array($breakdown['paypal_fee'])) ? $breakdown['paypal_fee'] : array();
    $currency = (isset($fee['currency_code']) && is_string($fee['currency_code'])) ? strtoupper($fee['currency_code']) : '';
    $hundredths = (isset($fee['value']) && is_string($fee['value'])) ? pg_payment_hundredths($fee['value']) : null;

    if (($hundredths === null) || (preg_match('/^[A-Z]{3}$/', $currency) !== 1)) {
        return array();
    }

    $gross = (isset($breakdown['gross_amount']) && is_array($breakdown['gross_amount'])) ? $breakdown['gross_amount'] : array();
    $gross_currency = (isset($gross['currency_code']) && is_string($gross['currency_code'])) ? strtoupper($gross['currency_code']) : '';
    $paid = (($gross_currency === $currency) && isset($gross['value']) && is_string($gross['value'])) ? pg_payment_hundredths($gross['value']) : null;

    return pg_payment_fee($hundredths, $currency, $settings['currency'], (int) $amount, ($paid !== null) ? $paid : 0);
}

/**
 * Whether a capture call that did not succeed may still have taken the
 * money: PayPal not reached, a server error, or an answer without PayPal's
 * error code (not JSON, an empty body).
 *
 * @param array $call pg_payment_paypal_read()
 * @return bool
 */
function pg_payment_paypal_capture_unclear($call)
{
    return ($call['code'] === 'unreached') || ($call['code'] === '') || ($call['status'] >= 500);
}

/**
 * Asks PayPal to refund a capture.
 *
 * @param callable    $http
 * @param array       $settings
 * @param string      $token
 * @param string      $capture_id
 * @param string|null $value      the amount as PayPal's text; null refunds
 *                                what is left of the capture
 * @param string      $request_id
 * @param string      $key        the refund's own name, kept by PayPal as its
 *                                custom_id; '' for none
 * @return array pg_payment_paypal_read()
 */
function pg_payment_paypal_refund_call($http, $settings, $token, $capture_id, $value, $request_id, $key = '')
{
    $body = (($value === null) ? array() : array('amount' => array('currency_code' => $settings['currency'], 'value' => $value)))
        + (($key !== '') ? array('custom_id' => $key) : array());

    return pg_payment_paypal_call($http, $settings, $token, 'POST', '/v2/payments/captures/' . $capture_id . '/refund', $body, $request_id);
}

/**
 * Gives back part or all of a payment, by its capture id.
 *
 * @param array    $order    orders row (id, transaction_id, refunded_amount)
 * @param int      $amount   hundredths to give back
 * @param array    $settings
 * @param callable $http
 * @return array an answer: refunded (or pending), with PayPal's refund id
 */
function pg_payment_paypal_refund_with($order, $amount, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_paypal_order_settings($settings, $order);
    $capture_id = pg_payment_paypal_order_value($order, 'transaction_id');

    if (!pg_payment_paypal_id_valid($capture_id)) {
        return pg_payment_failure(lang('This payment cannot be refunded here. Refund it on PayPal\'s own screen.'));
    }

    $value = pg_payment_paypal_value($amount, $settings['currency']);

    if ((int) $amount <= 0) {
        return pg_payment_failure(lang('The refund amount must be greater than 0.'));
    }

    // A fraction of a whole-unit currency (the yen): only the whole rest goes
    // back, without an amount, as PayPal counts what is left of the capture.
    if ($value === '') {
        if (!pg_payment_refund_is_rest($order, $amount)) {
            return pg_payment_refund_whole_units_failure($settings['currency']);
        }

        $value = null;
    }

    $token = pg_payment_paypal_token($settings, $http);

    if ($token['token'] === '') {
        return pg_payment_failure(($token['message'] !== '') ? $token['message'] : lang('The payment service could not be reached.'), array('message' => $token['message']));
    }

    // The same refund asked twice carries the same id, and PayPal makes it
    // once.
    $key = pg_payment_refund_key($order);
    $call = pg_payment_paypal_refund_call($http, $settings, $token['token'], $capture_id, $value,
        'pg-refund-' . (($key !== '') ? $key : sha1(pg_payment_paypal_order_value($order, 'id') . '|' . $capture_id . '|' . (int) $amount . '|' . pg_payment_paypal_order_value($order, 'refunded_amount'))), $key);

    if ($call['code'] === 'unreached') {
        return pg_payment_unclear(lang('The payment service could not be reached.'), array('message' => $call['message']));
    }

    $refund_status = ($call['ok'] && isset($call['body']['status']) && is_string($call['body']['status'])) ? $call['body']['status'] : '';
    $reference = ($call['ok'] && isset($call['body']['id']) && is_string($call['body']['id'])) ? $call['body']['id'] : '';

    if (pg_payment_paypal_refund_unclear($call, $refund_status)) {
        return pg_payment_unclear(lang('The payment service gave an answer that cannot be read. Check the payment on the service\'s own screen before trying again.'), array('message' => ($call['message'] !== '') ? $call['message'] : 'refund answer without a status'));
    }

    if (!in_array($refund_status, array('COMPLETED', 'PENDING'), true) || ($reference === '')) {
        $message = ($call['message'] !== '') ? $call['message'] : 'refund ' . ($refund_status !== '' ? $refund_status : 'not made');

        return pg_payment_failure(($call['message'] !== '') ? $call['message'] : lang('The payment was not accepted.'), array('message' => $message));
    }

    $given = pg_payment_hundredths(isset($call['body']['amount']['value']) && is_scalar($call['body']['amount']['value']) ? (string) $call['body']['amount']['value'] : null);

    return array(
        'success'          => true,
        'status'           => ($refund_status === 'PENDING') ? 'pending' : 'refunded',
        'amount'           => ($given !== null) ? $given : (int) $amount,
        'refund_reference' => $reference,
    );
}

/**
 * Whether a refund PayPal did not confirm may have been made all the same: no
 * answer, a server error, an answer without PayPal's error code (not JSON) or
 * a 2xx that names no refund status. Pure.
 *
 * @param array  $call          pg_payment_paypal_refund_call()
 * @param string $refund_status '' when the answer named none
 * @return bool
 */
function pg_payment_paypal_refund_unclear($call, $refund_status)
{
    return ($call['code'] === 'unreached')
        || (!$call['ok'] && (($call['status'] >= 500) || ($call['code'] === '')))
        || ($call['ok'] && ($refund_status === ''));
}

/**
 * What became of a refund whose answer was lost. PayPal lists a capture's
 * refunds only on the PayPal order it belongs to, which the capture names;
 * the refund is found there by its custom_id.
 *
 * @param array    $order    orders row (transaction_id)
 * @param array    $sent     key, amount, at
 * @param array    $settings
 * @param callable $http
 * @return array an answer (pg_payment_refund_found())
 */
function pg_payment_paypal_refund_result_with($order, $sent, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_paypal_order_settings($settings, $order);
    $capture_id = pg_payment_paypal_order_value($order, 'transaction_id');

    if (!pg_payment_paypal_id_valid($capture_id)) {
        return pg_payment_refund_unknown('not a PayPal capture id: ' . $capture_id);
    }

    $token = pg_payment_paypal_token($settings, $http);

    if ($token['token'] === '') {
        return pg_payment_refund_unknown($token['message']);
    }

    $capture = pg_payment_paypal_call($http, $settings, $token['token'], 'GET', '/v2/payments/captures/' . $capture_id);
    $paypal_id = $capture['ok'] ? ($capture['body']['supplementary_data']['related_ids']['order_id'] ?? '') : '';

    if (!pg_payment_paypal_id_valid($paypal_id)) {
        return pg_payment_refund_unknown($capture['ok'] ? 'capture ' . $capture_id . ' names no PayPal order' : $capture['message']);
    }

    $read = pg_payment_paypal_call($http, $settings, $token['token'], 'GET', '/v2/checkout/orders/' . $paypal_id);
    $payments = $read['ok'] ? (pg_payment_paypal_unit($read['body'])['payments'] ?? null) : null;

    if (!is_array($payments) || !is_array($payments['refunds'] ?? array())) {
        return pg_payment_refund_unknown($read['ok'] ? 'PayPal order ' . $paypal_id . ' lists no payments' : $read['message']);
    }

    $states = array('COMPLETED' => 'refunded', 'PENDING' => 'pending', 'FAILED' => 'failed', 'CANCELLED' => 'failed');
    $refunds = array();

    foreach ($payments['refunds'] ?? array() as $refund) {
        $refund = is_array($refund) ? $refund : array();
        $status = is_string($refund['status'] ?? null) ? $refund['status'] : '';
        $made = is_string($refund['create_time'] ?? null) ? strtotime($refund['create_time']) : false;
        $refunds[] = array(
            'key'       => is_string($refund['custom_id'] ?? null) ? $refund['custom_id'] : '',
            'amount'    => pg_payment_hundredths($refund['amount']['value'] ?? null),
            'state'     => $states[$status] ?? '',
            'reference' => is_string($refund['id'] ?? null) ? $refund['id'] : '',
            'at'        => ($made !== false) ? $made : null,
        );
    }

    // A currency PayPal counts in whole units has no text for a fraction.
    return pg_payment_refund_found(array('step' => (pg_payment_paypal_value(150, $settings['currency']) === '') ? 100 : 1) + $sent, $refunds);
}

/**
 * Voids a cancelled order's payment: a capture is refunded for what is left
 * of it.
 *
 * @param array    $order
 * @param string   $transaction_id the capture id
 * @param array    $settings
 * @param callable $http
 * @return array an answer: cancelled, with the refund's id
 */
function pg_payment_paypal_cancel_with($order, $transaction_id, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_paypal_order_settings($settings, $order);
    $capture_id = (string) $transaction_id;

    if (!pg_payment_paypal_id_valid($capture_id)) {
        return pg_payment_failure(lang('This payment cannot be refunded here. Refund it on PayPal\'s own screen.'), array('message' => 'not a PayPal capture id: ' . $capture_id));
    }

    $token = pg_payment_paypal_token($settings, $http);

    if ($token['token'] === '') {
        return pg_payment_failure(($token['message'] !== '') ? $token['message'] : lang('The payment service could not be reached.'), array('message' => $token['message']));
    }

    $key = pg_payment_refund_key($order);
    $call = pg_payment_paypal_refund_call($http, $settings, $token['token'], $capture_id, null, ($key !== '') ? 'pg-refund-' . $key : 'pg-cancel-' . $capture_id, $key);
    $refund_status = ($call['ok'] && isset($call['body']['status']) && is_string($call['body']['status'])) ? $call['body']['status'] : '';

    if (in_array($refund_status, array('COMPLETED', 'PENDING'), true) && isset($call['body']['id']) && is_string($call['body']['id'])) {
        return array('success' => true, 'status' => 'cancelled', 'refund_reference' => $call['body']['id']);
    }

    $message = ($call['message'] !== '') ? $call['message'] : 'refund ' . ($refund_status !== '' ? $refund_status : 'not made');

    return pg_payment_paypal_refund_unclear($call, $refund_status)
        ? pg_payment_unclear($message, array('message' => $message))
        : pg_payment_failure($message, array('message' => $message));
}

/* ---------------------------------------------------------------------------
   Webhook
   --------------------------------------------------------------------------- */

/**
 * The request PayPal's verify-webhook-signature call takes. The event goes in
 * as the body PayPal sent, byte for byte: decoding and encoding it again
 * would change it (escaped slashes, number forms) and the check would fail.
 *
 * @param array  $headers    lowercase dashed request headers
 * @param string $body       the event as received
 * @param string $webhook_id
 * @return string '' when a header PayPal signs with is missing
 */
function pg_payment_paypal_verify_body($headers, $body, $webhook_id)
{
    $fields = array(
        'auth_algo'         => 'paypal-auth-algo',
        'cert_url'          => 'paypal-cert-url',
        'transmission_id'   => 'paypal-transmission-id',
        'transmission_sig'  => 'paypal-transmission-sig',
        'transmission_time' => 'paypal-transmission-time',
    );

    $json = '{';

    foreach ($fields as $field => $header) {
        $value = (is_array($headers) && isset($headers[$header]) && is_string($headers[$header])) ? trim($headers[$header]) : '';

        if ($value === '') {
            return '';
        }

        $json .= json_encode($field) . ':' . json_encode($value) . ',';
    }

    return $json . '"webhook_id":' . json_encode((string) $webhook_id) . ',"webhook_event":' . $body . '}';
}

/**
 * Reads a message PayPal sends on its own: checks it with PayPal's
 * verify-webhook-signature call, then says what it is about.
 *
 *   PAYMENT.CAPTURE.COMPLETED  paid: a capture PayPal had left pending settled
 *   PAYMENT.CAPTURE.DENIED     cancelled: PayPal refused it; nothing was taken
 *   PAYMENT.REFUND.FAILED      failed: a refund PayPal had accepted came back;
 *                              raw.refund names it (key, reference, message)
 *
 * Every other event is ignored. The order is named by the capture's
 * custom_id (the store order's id, set when the PayPal order was created),
 * else by the capture id the order keeps as its transaction id.
 *
 * @param array    $headers  lowercase dashed request headers
 * @param string   $body
 * @param array    $settings pg_payment_paypal_settings()
 * @param callable $http
 * @return array an answer
 */
function pg_payment_paypal_notify_with($headers, $body, $settings, $http)
{
    if (!isset($settings['webhook_id']) || ($settings['webhook_id'] === '')) {
        return pg_payment_failure(lang('No webhook ID is stored for PayPal.'), array('signature' => 'no_secret'));
    }

    $event = json_decode((string) $body, true);
    $type = (is_array($event) && isset($event['event_type']) && is_string($event['event_type'])) ? $event['event_type'] : '';
    $capture = (is_array($event) && isset($event['resource']) && is_array($event['resource'])) ? $event['resource'] : null;

    if (($type === '') || ($capture === null)) {
        return pg_payment_failure(lang('The message cannot be read.'), array('signature' => 'unchecked'));
    }

    $verify_body = pg_payment_paypal_verify_body($headers, (string) $body, $settings['webhook_id']);

    if ($verify_body === '') {
        return pg_payment_failure(lang('The message is not signed by PayPal.'), array('signature' => 'no_headers'));
    }

    $token = pg_payment_paypal_token($settings, $http);

    if ($token['token'] === '') {
        // PayPal not reached, or the app's keys refused: PayPal sends the
        // message again later.
        return pg_payment_unclear('PayPal could not check the message: ' . $token['message'], array('signature' => 'unchecked', 'code' => $token['code']));
    }

    $check = pg_payment_paypal_read(call_user_func(
        $http,
        'POST',
        pg_payment_paypal_host($settings['mode']) . '/v1/notifications/verify-webhook-signature',
        array('Authorization: Bearer ' . $token['token'], 'Content-Type: application/json', 'Accept: application/json'),
        $verify_body));

    if (!$check['ok']) {
        return ($check['status'] === 0) || ($check['status'] >= 500)
            ? pg_payment_unclear('PayPal could not check the message: ' . $check['message'], array('signature' => 'unchecked', 'code' => $check['code']))
            : pg_payment_failure(lang('The message is not signed by PayPal.'), array('signature' => 'refused', 'code' => $check['code']));
    }

    if (!isset($check['body']['verification_status']) || ($check['body']['verification_status'] !== 'SUCCESS')) {
        return pg_payment_failure(lang('The message is not signed by PayPal.'), array('signature' => 'invalid'));
    }

    $raw = array('signature' => 'valid', 'event' => $type, 'id' => (isset($capture['id']) && is_string($capture['id'])) ? $capture['id'] : '');
    $ignored = array('success' => false, 'error' => lang('This message is not used.'), 'raw' => array('ignored' => true) + $raw);

    // The resource is the refund here, not the capture.
    if (($type === 'PAYMENT.REFUND.FAILED') && pg_payment_paypal_id_valid($raw['id'])) {
        return array(
            'success'          => true,
            'status'           => 'failed',
            'amount'           => pg_payment_hundredths($capture['amount']['value'] ?? null),
            'refund_reference' => $raw['id'],
            'log'              => array(pg_log_lang(array('string' => 'PayPal reports that refund {var:1} failed', 'vars' => array($raw['id'])))),
            'raw'              => $raw + array('refund' => array(
                'key'       => is_string($capture['custom_id'] ?? null) ? $capture['custom_id'] : '',
                'reference' => $raw['id'],
                'message'   => is_string($capture['status_details']['reason'] ?? null) ? $capture['status_details']['reason'] : '',
            )),
        );
    }

    if (!in_array($type, array('PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED'), true) || !pg_payment_paypal_id_valid($raw['id'])) {
        return $ignored;
    }

    $custom_id = (isset($capture['custom_id']) && is_scalar($capture['custom_id'])) ? trim((string) $capture['custom_id']) : '';
    $money = (isset($capture['amount']) && is_array($capture['amount'])) ? $capture['amount'] : array();
    $currency = (isset($money['currency_code']) && is_string($money['currency_code'])) ? strtoupper($money['currency_code']) : '';
    $value = (isset($money['value']) && is_scalar($money['value'])) ? (string) $money['value'] : '';
    // The PayPal order the capture belongs to: the id an order the visitor
    // left incomplete keeps from the redirect (pg_payment_notify_own_payment()).
    $related = $capture['supplementary_data']['related_ids']['order_id'] ?? '';
    $raw['order_id'] = pg_payment_paypal_id_valid($related) ? $related : '';

    if ($type === 'PAYMENT.CAPTURE.COMPLETED') {
        $line = pg_log_lang(array('string' => 'PayPal reports that capture {var:1} of {var:2} {var:3} completed', 'vars' => array($raw['id'], $value, $currency)));
    } else {
        $line = pg_log_lang(array('string' => 'PayPal reports that capture {var:1} of {var:2} {var:3} was DENIED: nothing was taken. Do not ship it', 'vars' => array($raw['id'], $value, $currency)));
    }

    return array(
        'success'         => true,
        'status'          => ($type === 'PAYMENT.CAPTURE.COMPLETED') ? 'paid' : 'cancelled',
        'transaction_id'  => $raw['id'],
        'order_reference' => (preg_match('/^[1-9][0-9]{0,18}$/', $custom_id) === 1) ? $custom_id : $raw['id'],
        // In the capture's own currency: the callback compares it with the
        // currency the order is kept in (raw.currency).
        'amount'          => ((preg_match('/^[A-Z]{3}$/', $currency) === 1) && ($value !== '')) ? pg_payment_hundredths($value) : null,
        'log'             => array($line),
        'raw'             => $raw + array('currency' => $currency),
    );
}
