<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payments - PayTR's iFrame API (the payment method "PayTR").
 *
 * A redirect driver: authorize() asks PayTR for an iframe token for the store
 * order's total and answers a page that frames PayTR's payment page. The
 * visitor pays inside the frame; PayTR then tells the store server to server
 * (payment_callback.php?driver=paytr), and that message is the only
 * confirmation: notify() checks its hash and the callback completes the
 * incomplete order (pg_order_complete_from_payment()). The pages PayTR sends
 * the visitor to afterwards confirm nothing, so the driver has no complete()
 * and no return mode.
 *
 * Every payment gets its own merchant_oid ("PG<order id>T<time>K<mark>"),
 * kept on the incomplete order as its transaction id, so PayTR's message
 * finds the order. The mark is the store's own (pg_payment_paytr_oid_mark()):
 * by it an earlier attempt of the order is known when it was the one paid.
 *
 * Every operation that calls PayTR is a thin wrapper around a *_with()
 * function that takes the settings and the HTTP caller, so the flow can run
 * against a stand-in for PayTR.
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

function pg_payment_paytr_capabilities()
{
    return array('partial_refund', 'order_currency');
}

/**
 * The currencies PayTR takes payments in (pg_payment_paytr_currency()).
 *
 * @return array upper-case ISO codes
 */
function pg_payment_paytr_currencies()
{
    return array('TRY', 'EUR', 'USD', 'GBP', 'RUB');
}

function pg_payment_paytr_fields()
{
    return array(
        array(
            'name'       => 'merchant_id',
            'label'      => lang('Merchant ID'),
            'help'       => lang('From the Information page of the PayTR Merchant Panel.'),
            'required'   => true,
            'max_length' => 32,
        ),
        array(
            'name'       => 'merchant_key',
            'type'       => 'secret',
            'label'      => lang('Merchant Key'),
            'required'   => true,
            'max_length' => 64,
        ),
        array(
            'name'       => 'merchant_salt',
            'type'       => 'secret',
            'label'      => lang('Merchant Salt'),
            'help'       => lang('Add the webhook address above as the Notification URL in the PayTR Merchant Panel; PayTR confirms every payment only there.'),
            'required'   => true,
            'max_length' => 64,
        ),
        array(
            'name'    => 'mode',
            'type'    => 'select',
            'label'   => lang('Mode'),
            'options' => array('live' => lang('Live'), 'test' => lang('Test')),
            'default' => 'live',
        ),
        array(
            'name'    => 'max_installment',
            'type'    => 'select',
            'label'   => lang('Most Installments'),
            'help'    => lang('Above a single payment, PayTR offers the card\'s installments up to this number. The order records what PayTR took: an installment difference the customer pays becomes the order\'s installment charge and raises its total.'),
            'options' => pg_payment_paytr_installment_options(),
            'default' => '1',
        ),
    );
}

/**
 * The choices of the most-instalments setting: a single payment, or up to
 * 2 to 12 instalments (PayTR's range).
 *
 * @return array value => label
 */
function pg_payment_paytr_installment_options()
{
    $options = array('1' => lang('Single payment'));

    for ($count = 2; $count <= 12; $count++) {
        $options[(string) $count] = (string) $count;
    }

    return $options;
}

function pg_payment_paytr_authorize($order, $amount, $payment)
{
    return pg_payment_paytr_authorize_with($order, $amount, $payment, pg_payment_paytr_settings() + pg_payment_paytr_return_urls($payment), 'pg_payment_paytr_request');
}

function pg_payment_paytr_earlier($order, $amount, $context)
{
    return pg_payment_paytr_earlier_with($order, $amount, pg_payment_paytr_settings() + array('time' => time()), 'pg_payment_paytr_request');
}

function pg_payment_paytr_look($order, $amount)
{
    return pg_payment_paytr_look_with($order, $amount, pg_payment_paytr_settings() + array('time' => time()), 'pg_payment_paytr_request');
}

function pg_payment_paytr_refund($order, $amount, $lines)
{
    return pg_payment_paytr_refund_with($order, $amount, pg_payment_paytr_settings() + array('time' => time()), 'pg_payment_paytr_request');
}

function pg_payment_paytr_refund_result($order, $sent)
{
    return pg_payment_paytr_refund_result_with($order, $sent, pg_payment_paytr_settings(), 'pg_payment_paytr_request');
}

function pg_payment_paytr_notify($headers, $body)
{
    return pg_payment_paytr_notify_with($body, pg_payment_paytr_settings());
}

/* ---------------------------------------------------------------------------
   Settings, amounts and the API
   --------------------------------------------------------------------------- */

/**
 * The store's PayTR settings.
 *
 * @return array merchant_id, merchant_key, merchant_salt, test_mode ('1' or
 *               '0'), currency (uppercase ISO code), lang ('tr' or 'en'),
 *               max_installment (pg_payment_paytr_max_installment()),
 *               site_key (pg_payment_paytr_oid_mark())
 */
function pg_payment_paytr_settings()
{
    $locale = strtolower(trim((string) lang(array('info' => ''))));

    return array(
        'merchant_id'     => trim(pg_payment_setting('paytr', 'merchant_id')),
        'merchant_key'    => trim(pg_payment_setting('paytr', 'merchant_key')),
        'merchant_salt'   => trim(pg_payment_setting('paytr', 'merchant_salt')),
        'test_mode'       => (pg_payment_setting('paytr', 'mode') === 'test') ? '1' : '0',
        'currency'        => strtoupper(defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''),
        'lang'            => ($locale === 'tr') ? 'tr' : 'en',
        'max_installment' => pg_payment_paytr_max_installment(pg_payment_setting('paytr', 'max_installment')),
        // The site's own secret, for the mark in the numbers it makes.
        'site_key'        => defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '',
    );
}

/**
 * The most instalments PayTR may offer: 2 to 12, or 0 for a single payment
 * (no value, 0, 1 or anything outside PayTR's range).
 *
 * @param mixed $value the stored setting
 * @return int
 */
function pg_payment_paytr_max_installment($value)
{
    $count = (is_scalar($value) && (preg_match('/^[0-9]{1,2}$/', trim((string) $value)) === 1)) ? (int) trim((string) $value) : 0;

    return (($count >= 2) && ($count <= 12)) ? $count : 0;
}

/**
 * Where PayTR sends the visitor after the frame: the checkout page's next
 * page after a payment (the site's receipt page when that one is not set,
 * deleted or in the Recycle Bin, the checkout page when there is none), the
 * checkout page itself after a refusal, so the visitor can choose again, in the language the page was drawn in. Neither
 * address confirms anything.
 *
 * A payment with a return address of its own (a booking's deposit, a form's
 * fee) comes back there either way.
 *
 * @param array $payment the checkout's values (return_url; basket_id: the checkout page,
 *                       checkout_type: express_order or order_preview). A page
 *                       that is no checkout any more gives way to the site's
 *                       checkout, and its settings name no next page.
 * @return array ok_url, fail_url ('' when the page is not known)
 */
function pg_payment_paytr_return_urls($payment)
{
    if (is_array($payment) && (string) ($payment['return_url'] ?? '') !== '') {
        return array('ok_url' => (string) $payment['return_url'], 'fail_url' => (string) $payment['return_url']);
    }

    $page_id = (is_array($payment) && isset($payment['basket_id'])) ? (int) $payment['basket_id'] : 0;
    $type_value = (is_array($payment) && isset($payment['checkout_type'])) ? (string) $payment['checkout_type'] : '';
    $served = ($type_value === '') || pg_checkout_page_serves($type_value, $page_id);
    $page_id = ($type_value === '') ? $page_id : (int) pg_checkout_back_page_id($type_value, $page_id);
    $page_name = ($page_id > 0) ? (string) get_page_name($page_id) : '';

    if ($page_name === '') {
        return array('ok_url' => '', 'fail_url' => '');
    }

    // The pages in the language the order was placed in (pg_lang made it
    // LANGUAGE_PATH): their names are the same under its directory.
    $base = URL_SCHEME . HOSTNAME . (defined('LANGUAGE_PATH') ? LANGUAGE_PATH : PATH);
    $row = ($served && function_exists('pg_order_checkout_page_row')) ? pg_order_checkout_page_row($page_id) : null;
    $next_id = pg_checkout_next_page_id('order', $page_id, is_array($row) ? $row['next_page_id'] : 0);
    $next_name = ($next_id > 0) ? (string) get_page_name($next_id) : '';

    return array(
        'ok_url'   => $base . (($next_name !== '') ? $next_name : $page_name),
        'fail_url' => $base . $page_name,
    );
}

/**
 * The settings with the currency an order is charged in: the order's
 * charged currency (a market's order), the store's base currency for every
 * other order. Its amounts are already in that currency, so nothing is
 * converted. A refund names no currency: PayTR gives it back in the
 * payment's own. Pure.
 *
 * @param array $settings pg_payment_paytr_settings()
 * @param array $order    the orders row (charged_currency)
 * @return array the settings, currency uppercase
 */
function pg_payment_paytr_order_settings($settings, $order)
{
    $base = isset($settings['currency']) ? (string) $settings['currency'] : '';

    if ($base === '') {
        return $settings;
    }

    $settings['currency'] = pg_order_amount_currency(is_array($order) ? $order : array(), $base);

    return $settings;
}

/**
 * The currency PayTR's API names for an ISO code ('' for one PayTR does not
 * take): the lira is TL there.
 *
 * @param string $iso
 * @return string
 */
function pg_payment_paytr_currency($iso)
{
    $iso = strtoupper((string) $iso);

    if (!in_array($iso, pg_payment_paytr_currencies(), true)) {
        return '';
    }

    return ($iso === 'TRY') ? 'TL' : $iso;
}

/**
 * The ISO code of a currency PayTR names in its message ('' for none).
 *
 * @param string $paytr
 * @return string
 */
function pg_payment_paytr_currency_iso($paytr)
{
    $paytr = strtoupper(trim((string) $paytr));

    if (($paytr === 'TL') || ($paytr === 'TRY')) {
        return 'TRY';
    }

    return in_array($paytr, pg_payment_paytr_currencies(), true) ? $paytr : '';
}

/**
 * The amount PayTR is sent: whole kuruş (hundredths) as digits.
 *
 * @param int|float $hundredths
 * @return string '' for an amount that is not above zero
 */
function pg_payment_paytr_amount($hundredths)
{
    $amount = (int) round((float) $hundredths);

    return ($amount > 0) ? (string) $amount : '';
}

/**
 * The payment's own id at PayTR: letters and digits only, at most 64 (50 in
 * orders.transaction_id). It ends in the store's mark, by which PayTR's
 * message is known to be about a payment this store started.
 *
 * @param int    $order_id
 * @param int    $time
 * @param string $site_key '' leaves the mark out
 * @return string
 */
function pg_payment_paytr_merchant_oid($order_id, $time, $site_key = '')
{
    $mark = pg_payment_paytr_oid_mark($order_id, $time, $site_key);

    return 'PG' . (int) $order_id . 'T' . (int) $time . (($mark !== '') ? 'K' . $mark : '');
}

/**
 * The store's mark of a payment number: 16 hexadecimal digits of an HMAC of
 * the order and the time, keyed with the site's secret.
 *
 * @param int    $order_id
 * @param int    $time
 * @param string $site_key
 * @return string '' without a secret
 */
function pg_payment_paytr_oid_mark($order_id, $time, $site_key)
{
    return ((string) $site_key === '') ? '' : substr(hash_hmac('sha256', 'paytr-attempt|' . (int) $order_id . '|' . (int) $time, (string) $site_key), 0, 16);
}

/**
 * The parts of a merchant_oid.
 *
 * @param string $oid a valid one (pg_payment_paytr_oid_valid())
 * @return array order_id, time (int), mark ('' for a number without one)
 */
function pg_payment_paytr_oid_parts($oid)
{
    preg_match('/^PG([0-9]+)T([0-9]+)(?:K([0-9a-f]+))?$/D', (string) $oid, $part);

    return array('order_id' => (int) ($part[1] ?? 0), 'time' => (int) ($part[2] ?? 0), 'mark' => (string) ($part[3] ?? ''));
}

/**
 * Whether a merchant_oid is one this driver makes.
 *
 * @param mixed $oid
 * @return bool
 */
function pg_payment_paytr_oid_valid($oid)
{
    return is_string($oid) && (preg_match('/^PG[1-9][0-9]{0,18}T[0-9]{1,12}(K[0-9a-f]{16})?$/D', $oid) === 1);
}

/**
 * The basket PayTR shows: [name, unit price as decimal text, quantity] per
 * order line with a price, base64 of the JSON. Where the prices hold their
 * tax the basket adds up to the amount charged: the discount, the shipping
 * and a gift card's part are shared over the lines, each then one piece.
 * Where no line has a price, what is charged is the delivery, the basket's
 * only row.
 *
 * @param array    $lines   order lines as submit_order.php reads them
 * @param int|null $amount  what is charged, hundredths, for prices that hold
 *                          their tax; null for a tax added to them
 * @param string   $today   Y-m-d, today's date when ''
 * @param int      $charged what is charged, hundredths, in either case
 * @return string
 */
function pg_payment_paytr_basket($lines, $amount = null, $today = '', $charged = 0)
{
    $items = array();

    if ($amount !== null) {
        $shares = pg_payment_basket_shares($lines, $amount, $today);
        $lines = array();

        foreach ($shares as $share) {
            list($line, $quantity, $cents) = $share;
            $whole = $cents === (int) $line['price'] * $quantity;
            $lines[] = array('price' => $whole ? $line['price'] : $cents, 'quantity' => $whole ? $quantity : 1, 'pieces' => $whole ? 1 : $quantity) + $line;
        }
    }

    foreach ((is_array($lines) ? $lines : array()) as $line) {
        $price = (isset($line['price']) && is_numeric($line['price'])) ? (int) round((float) $line['price']) : 0;
        $quantity = isset($line['quantity']) ? max(1, (int) $line['quantity']) : 1;

        if ($price <= 0) {
            continue;
        }

        $name = isset($line['short_description']) ? trim((string) $line['short_description']) : '';

        if ($name === '') {
            $name = isset($line['product_name']) ? trim((string) $line['product_name']) : '';
        }

        $name = (($name !== '') ? $name : '-');
        $items[] = array((($line['pieces'] ?? 1) > 1) ? $line['pieces'] . ' x ' . $name : $name, pg_payment_decimal($price), $quantity);
    }

    $charged = ($amount !== null) ? (int) $amount : (int) $charged;

    if (empty($items) && ($charged > 0)) {
        $items[] = array(lang('Shipping'), pg_payment_decimal($charged), 1);
    }

    return base64_encode((string) json_encode($items));
}

/**
 * The paytr_token of a get-token request: HMAC-SHA256, keyed with the
 * merchant key, of the fields in PayTR's order and the salt, base64.
 *
 * @param array  $fields merchant_id, user_ip, merchant_oid, email,
 *                       payment_amount, user_basket, no_installment,
 *                       max_installment, currency, test_mode
 * @param string $key
 * @param string $salt
 * @return string
 */
function pg_payment_paytr_token_hash($fields, $key, $salt)
{
    $text = '';

    foreach (array('merchant_id', 'user_ip', 'merchant_oid', 'email', 'payment_amount', 'user_basket', 'no_installment', 'max_installment', 'currency', 'test_mode') as $name) {
        $text .= isset($fields[$name]) ? (string) $fields[$name] : '';
    }

    return base64_encode(hash_hmac('sha256', $text . $salt, $key, true));
}

/**
 * The hash a callback carries: HMAC-SHA256, keyed with the merchant key, of
 * merchant_oid, salt, status and total_amount, base64.
 *
 * @param array  $post the callback's fields
 * @param string $key
 * @param string $salt
 * @return string
 */
function pg_payment_paytr_callback_hash($post, $key, $salt)
{
    $text = '';

    foreach (array('merchant_oid', '', 'status', 'total_amount') as $name) {
        $text .= ($name === '') ? $salt : (isset($post[$name]) ? (string) $post[$name] : '');
    }

    return base64_encode(hash_hmac('sha256', $text, $key, true));
}

/**
 * The paytr_token of a refund request: HMAC-SHA256, keyed with the merchant
 * key, of merchant_id, merchant_oid, return_amount and the salt, base64.
 *
 * @param array  $fields merchant_id, merchant_oid, return_amount
 * @param string $key
 * @param string $salt
 * @return string
 */
function pg_payment_paytr_refund_hash($fields, $key, $salt)
{
    $text = '';

    foreach (array('merchant_id', 'merchant_oid', 'return_amount') as $name) {
        $text .= isset($fields[$name]) ? (string) $fields[$name] : '';
    }

    return base64_encode(hash_hmac('sha256', $text . $salt, $key, true));
}

/**
 * The cURL error numbers raised before a request leaves the server (the
 * same list as the iyzico refund's): the protocol or URL is refused, the
 * proxy or host name does not resolve, no connection is made, or the TLS
 * session is never set up. A timeout, an empty reply and a send or receive
 * error are not in it: the request may have gone out.
 *
 * @return int[]
 */
function pg_payment_paytr_curl_unsent_codes()
{
    return array(1, 2, 3, 5, 6, 7, 35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 83, 90, 91);
}

/**
 * The billing address as PayTR takes it, in one text. Pure.
 *
 * @param array $order the orders row
 * @return string
 */
function pg_payment_paytr_address($order)
{
    $parts = array();

    foreach (array('billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_country') as $name) {
        $parts[] = (is_array($order) && isset($order[$name]) && is_scalar($order[$name])) ? trim((string) $order[$name]) : '';
    }

    return implode(' ', array_filter($parts, 'strlen'));
}

/**
 * The fields of a get-token request.
 *
 * @param array  $order    the orders row
 * @param int    $amount   hundredths
 * @param array  $payment  the checkout's values (ip, lines)
 * @param array  $settings pg_payment_paytr_settings() + return URLs
 * @param string $oid      pg_payment_paytr_merchant_oid()
 * @return array
 */
function pg_payment_paytr_token_fields($order, $amount, $payment, $settings, $oid)
{
    $value = function ($name) use ($order) {
        return (is_array($order) && isset($order[$name]) && is_scalar($order[$name])) ? trim((string) $order[$name]) : '';
    };
    $installments = pg_payment_paytr_max_installment($settings['max_installment'] ?? 0);

    $fields = array(
        'merchant_id'       => $settings['merchant_id'],
        'user_ip'           => (is_array($payment) && isset($payment['ip'])) ? (string) $payment['ip'] : '',
        'merchant_oid'      => $oid,
        'email'             => $value('billing_email_address'),
        'payment_amount'    => pg_payment_paytr_amount($amount),
        'user_basket'       => pg_payment_paytr_basket(is_array($payment) && isset($payment['lines']) ? $payment['lines'] : array(),
            (is_array($payment) && !empty($payment['prices_include_tax'])) ? (int) $amount : null, '', (int) $amount),
        // A single payment unless the store allows instalments; the token
        // hash covers both fields.
        'no_installment'    => ($installments > 0) ? '0' : '1',
        'max_installment'   => (string) $installments,
        'currency'          => pg_payment_paytr_currency($settings['currency']),
        'test_mode'         => $settings['test_mode'],
        'debug_on'          => '0',
        // PayTR's limits count letters: cut in bytes, a Turkish letter at
        // the limit was split and the text was no longer UTF-8.
        'user_name'         => mb_substr(trim($value('billing_first_name') . ' ' . $value('billing_last_name')), 0, 60, 'UTF-8'),
        'user_address'      => pg_payment_paytr_address($order),
        'user_phone'        => mb_substr($value('billing_phone_number'), 0, 20, 'UTF-8'),
        'merchant_ok_url'   => $settings['ok_url'],
        'merchant_fail_url' => $settings['fail_url'],
        'timeout_limit'     => '30',
        'lang'              => $settings['lang'],
    );

    $fields['paytr_token'] = pg_payment_paytr_token_hash($fields, $settings['merchant_key'], $settings['merchant_salt']);

    return $fields;
}

/**
 * One request to PayTR's API: the get-token API, the refund API or the
 * status inquiry.
 *
 * @param array  $fields
 * @param string $endpoint 'get-token', 'refund' or 'status'
 * @return array status (the HTTP status, 0 when PayTR was not reached), body
 *               (the decoded answer, null when it was not JSON), error,
 *               errno (cURL's error number, 0 when none)
 */
function pg_payment_paytr_request($fields, $endpoint = 'get-token')
{
    $urls = array(
        'get-token' => 'https://www.paytr.com/odeme/api/get-token',
        'refund'    => 'https://www.paytr.com/odeme/iade',
        'status'    => 'https://www.paytr.com/odeme/durum-sorgu',
    );
    $url = $urls[$endpoint];

    // pg_curl_run() adds the proxy, the user agent and the TLS settings;
    // PayTR's host is fixed, so no address check.
    $call = pg_curl_run('POST', $url, array(
        'headers'         => array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'),
        'body'            => http_build_query($fields, '', '&'),
        'timeout'         => 30,
        'connect_timeout' => 10,
    ));

    if (($call['status'] === 0) && ($call['error'] !== '')) {
        $hint = ($call['errno'] !== 0) ? (string) pg_curl_tls_hint($call['errno']) : '';

        return array('status' => 0, 'body' => null, 'error' => trim($call['error'] . ' ' . $hint), 'errno' => (int) $call['errno']);
    }

    $decoded = json_decode((string) $call['body'], true);

    return array('status' => (int) $call['status'], 'body' => is_array($decoded) ? $decoded : null, 'error' => '', 'errno' => 0);
}

/**
 * The page the visitor pays on: PayTR's payment page in a frame, which
 * PayTR's resizer script fits to its content.
 *
 * @param string $token PayTR's iframe token
 * @return string
 */
function pg_payment_paytr_page($token)
{
    $src = 'https://www.paytr.com/odeme/guvenli/' . rawurlencode($token);

    return '<!DOCTYPE html>'
        . '<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h(lang('Payment')) . '</title>'
        . '<style>body{margin:0;padding:16px;background:#fff}iframe{display:block;width:100%;max-width:960px;min-height:600px;margin:0 auto;border:0}</style>'
        . '<script src="https://www.paytr.com/js/iframeResizer.min.js"></script>'
        . '</head><body>'
        . '<iframe src="' . h($src) . '" id="paytriframe" title="' . h(lang('Payment')) . '" scrolling="no"></iframe>'
        . '<script>if (window.iFrameResize) { iFrameResize({}, "#paytriframe"); }</script>'
        . '</body></html>';
}

/* ---------------------------------------------------------------------------
   Operations
   --------------------------------------------------------------------------- */

/**
 * Asks PayTR for an iframe token and answers the page that frames its
 * payment page. The merchant_oid becomes the order's transaction id.
 *
 * @param array    $order
 * @param int      $amount   hundredths
 * @param array    $payment  the checkout's values
 * @param array    $settings pg_payment_paytr_settings() + ok_url, fail_url;
 *                           time (optional, for the merchant_oid)
 * @param callable $http     pg_payment_paytr_request() or a stand-in
 * @return array
 */
function pg_payment_paytr_authorize_with($order, $amount, $payment, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_paytr_order_settings($settings, $order);

    if (($settings['merchant_id'] === '') || ($settings['merchant_key'] === '') || ($settings['merchant_salt'] === '')
        || ($settings['ok_url'] === '') || ($settings['fail_url'] === '')) {
        return pg_payment_failure(lang('This payment method is not available.'));
    }

    if (pg_payment_paytr_currency($settings['currency']) === '') {
        return pg_payment_failure(lang('PayTR does not take payments in this currency.'), array('message' => 'the order currency ' . (($settings['currency'] !== '') ? $settings['currency'] : '(none)') . ' is not one PayTR takes'));
    }

    $order_id = (is_array($order) && isset($order['id'])) ? (int) $order['id'] : 0;

    if (($order_id <= 0) || (pg_payment_paytr_amount($amount) === '')) {
        return pg_payment_failure(lang('The payment was not accepted.'));
    }

    // user_address holds 400 characters: a longer one is not cut, the
    // customer is told while the order can still be changed.
    if (mb_strlen(pg_payment_paytr_address($order), 'UTF-8') > 400) {
        return pg_payment_failure(lang(array('string' => 'The billing address is too long for this payment method: with the city, state and country it can be at most {var:1} characters long. Please shorten Address 1 or Address 2.', 'vars' => array(400))));
    }

    $oid = pg_payment_paytr_merchant_oid($order_id, isset($settings['time']) ? (int) $settings['time'] : time(), $settings['site_key'] ?? '');
    $response = call_user_func($http, pg_payment_paytr_token_fields($order, $amount, $payment, $settings, $oid));
    $status = (is_array($response) && isset($response['status'])) ? (int) $response['status'] : 0;
    $body = (is_array($response) && isset($response['body']) && is_array($response['body'])) ? $response['body'] : array();

    if ($status === 0) {
        $message = (is_array($response) && isset($response['error'])) ? (string) $response['error'] : '';

        return pg_payment_failure_logged(lang('The payment service could not be reached.'), array(pg_log_lang(array('string' => 'PayTR could not be reached for order #{var:1}: {var:2}', 'vars' => array($order_id, $message)))));
    }

    $token = (isset($body['token']) && is_string($body['token'])) ? trim($body['token']) : '';

    if ((($body['status'] ?? '') !== 'success') || (preg_match('/^[A-Za-z0-9]{1,128}$/', $token) !== 1)) {
        $reason = (isset($body['reason']) && is_scalar($body['reason'])) ? trim((string) $body['reason']) : 'HTTP ' . $status;

        return pg_payment_failure_logged(lang('This payment method is not available.'), array(pg_log_lang(array('string' => 'PayTR refused the payment page for order #{var:1}: {var:2}', 'vars' => array($order_id, $reason)))));
    }

    return array(
        'success'        => true,
        'status'         => 'redirect',
        'transaction_id' => $oid,
        'amount'         => (int) round((float) $amount),
        'html'           => pg_payment_paytr_page($token),
        'log'            => array(pg_log_lang(array('string' => 'PayTR payment {var:1} started for order #{var:2}{var:3}.', 'vars' => array($oid, $order_id, ($settings['test_mode'] === '1') ? ' ' . pg_log_lang(array('string' => '(test mode)')) : '')))),
        'raw'            => array('merchant_oid' => $oid),
    );
}

/**
 * The paytr_token of a status inquiry: HMAC-SHA256, keyed with the merchant
 * key, of merchant_id, merchant_oid and the salt, base64.
 *
 * @param array  $fields merchant_id, merchant_oid
 * @param string $key
 * @param string $salt
 * @return string
 */
function pg_payment_paytr_status_hash($fields, $key, $salt)
{
    return base64_encode(hash_hmac('sha256', (string) $fields['merchant_id'] . (string) $fields['merchant_oid'] . $salt, $key, true));
}

/**
 * What became of the PayTR payment an order still incomplete was sent away
 * with (PayTR's status inquiry). One taken for the order's total pays the
 * order; one taken for another total is refunded whole. PayTR knows only
 * payments that were taken: one it does not know was not paid so far, and
 * its page cannot be withdrawn, so a payment made there later is told by
 * PayTR's own message (pg_payment_notify_second_payment()).
 *
 * @param array    $order    the orders row
 * @param int      $amount   hundredths the order totals now
 * @param array    $settings pg_payment_paytr_settings(); time
 * @param callable $http     pg_payment_paytr_request() or a stand-in
 * @param bool     $look     only read: a payment PayTR does not know yet, and
 *                           one that would be given back, answers waiting
 * @return array an answer: paid, none, or a failure while nobody knows
 */
function pg_payment_paytr_earlier_with($order, $amount, $settings, $http, $look = false)
{
    $none = array('success' => true, 'status' => 'none');
    $oid = (is_array($order) && isset($order['transaction_id']) && is_scalar($order['transaction_id'])) ? (string) $order['transaction_id'] : '';
    $order_id = (is_array($order) && isset($order['id'])) ? (int) $order['id'] : 0;

    if (((string) ($order['status'] ?? '') !== 'incomplete') || !pg_payment_paytr_oid_valid($oid) || (strpos($oid, 'PG' . $order_id . 'T') !== 0)) {
        return $none;
    }

    $settings = pg_payment_paytr_order_settings($settings, $order);

    if (($settings['merchant_id'] === '') || ($settings['merchant_key'] === '') || ($settings['merchant_salt'] === '')) {
        return pg_payment_earlier_unknown('PayTR', $order_id, $oid, pg_payment_no_keys_message());
    }

    $fields = array('merchant_id' => $settings['merchant_id'], 'merchant_oid' => $oid);
    $fields['paytr_token'] = pg_payment_paytr_status_hash($fields, $settings['merchant_key'], $settings['merchant_salt']);
    $response = call_user_func($http, $fields, 'status');
    $body = (is_array($response) && isset($response['body']) && is_array($response['body'])) ? $response['body'] : array();
    $value = function ($name) use ($body) {
        return (isset($body[$name]) && is_scalar($body[$name])) ? trim((string) $body[$name]) : '';
    };

    $waiting = array('success' => true, 'status' => 'waiting');

    if (($value('status') !== 'success') && ($value('err_no') === '004')) {
        $started = pg_payment_paytr_oid_parts($oid)['time'];

        return ($look && ((int) $settings['time'] - $started < pg_payment_look_seconds())) ? $waiting : $none;
    }

    $paid = is_numeric($value('payment_total')) ? pg_payment_hundredths($value('payment_total')) : null;

    if (($value('status') !== 'success') || ($paid === null) || ($paid <= 0)) {
        $message = ($value('err_msg') !== '') ? $value('err_msg') : (string) ($response['error'] ?? '');

        // PayTR answered and refused the question itself: every order would
        // meet the same, until the store has the inquiry opened.
        if (($value('status') !== '') && ($value('status') !== 'success')) {
            $answer = pg_payment_earlier_unknown('PayTR', $order_id, $oid, trim($message . ' ' . $value('err_no')));
            $answer['raw']['alert'] = pg_log_lang(array(
                'string' => 'PayTR refuses the status inquiry of this account ({var:1}), so a payment that was started cannot be asked about and its customer cannot pay again. Ask PayTR to open the status inquiry for your account. First met at order #{var:2}, payment {var:3}.',
                'vars'   => array(trim($message . ' ' . $value('err_no')), $order_id, $oid)));

            return $answer;
        }

        return pg_payment_earlier_unknown('PayTR', $order_id, $oid, ($message !== '') ? $message : 'HTTP ' . (int) ($response['status'] ?? 0));
    }

    // Refunded on PayTR's own screen: nothing of it is left. In part, it
    // neither pays the order nor may be given back whole.
    $returned = 0;

    foreach (((isset($body['returns']) && is_array($body['returns'])) ? $body['returns'] : array()) as $return) {
        $part = (is_array($return) && isset($return['return_amount']) && is_numeric($return['return_amount'])) ? pg_payment_hundredths((string) $return['return_amount']) : null;
        $returned += ($part !== null) ? $part : 0;
    }

    if ($returned >= $paid) {
        return $none + array('log' => array(pg_log_lang(array('string' => 'The earlier payment {var:1} of order #{var:2} was already given back at {var:3}.', 'vars' => array($oid, $order_id, 'PayTR')))));
    }

    if (!empty($body['returns'])) {
        return $look ? $waiting : pg_payment_earlier_kept($order_id, array(pg_log_lang(array('string' => 'The earlier payment {var:1} of order #{var:2} was given back only in part at {var:3}. MANUAL REFUND REQUIRED.', 'vars' => array($oid, $order_id, 'PayTR')))), '');
    }

    $installments = max(1, (int) $value('taksit'));
    $currency = pg_payment_paytr_currency_iso($value('currency'));

    if (($currency === $settings['currency']) && (pg_payment_paid_totals($paid, $installments, $amount) !== null)) {
        return array(
            'success'        => true,
            'status'         => 'paid',
            'transaction_id' => $oid,
            'amount'         => $paid,
            'installments'   => $installments,
            'log'            => array(pg_log_lang(array('string' => 'Order #{var:1} was already paid by payment {var:2}, whose result had not reached the store: it was not charged again.', 'vars' => array($order_id, $oid)))),
        );
    }

    if ($look) {
        return $waiting;
    }

    $refund = pg_payment_paytr_refund_with($order, $paid, $settings, $http);

    if (empty($refund['success'])) {
        return pg_payment_earlier_kept($order_id, array(pg_log_lang(array('string' => 'The earlier payment {var:1} of order #{var:2} was taken for another total than the order has now and could not be given back at {var:3}. MANUAL REFUND REQUIRED. {var:4}', 'vars' => array($oid, $order_id, 'PayTR', (string) ($refund['error'] ?? ''))))), (string) ($refund['raw']['message'] ?? ''));
    }

    return $none + array('log' => array_merge(
        array(pg_log_lang(array('string' => 'The earlier payment {var:1} of order #{var:2} was taken for another total than the order has now: it was refunded in full.', 'vars' => array($oid, $order_id)))),
        $refund['log']));
}

/**
 * What PayTR says of an order's payment, with nothing given back
 * (pg_payment_<key>_look() in driver.php).
 *
 * @param array    $order
 * @param int      $amount
 * @param array    $settings pg_payment_paytr_settings(); time
 * @param callable $http
 * @return array an answer: paid, waiting, none, or a failure
 */
function pg_payment_paytr_look_with($order, $amount, $settings, $http)
{
    return pg_payment_paytr_earlier_with($order, $amount, $settings, $http, true);
}

/**
 * Reads PayTR's callback: the hash must be PayTR's, then a successful
 * payment is "paid" for the order that keeps its merchant_oid. A failed
 * payment changes nothing: the visitor may still pay in the frame. Every
 * message whose hash is PayTR's is answered "OK", or PayTR sends it again.
 *
 * @param string $body     the form-encoded body
 * @param array  $settings pg_payment_paytr_settings()
 * @return array
 */
function pg_payment_paytr_notify_with($body, $settings)
{
    if (($settings['merchant_key'] === '') || ($settings['merchant_salt'] === '')) {
        return pg_payment_failure(lang('No merchant key or salt is stored for PayTR.'), array('signature' => 'no_secret'));
    }

    $post = array();
    parse_str((string) $body, $post);

    foreach (array('merchant_oid', 'status', 'total_amount', 'hash') as $name) {
        if (!isset($post[$name]) || !is_string($post[$name]) || ($post[$name] === '')) {
            return pg_payment_failure(lang('The message cannot be read.'), array('signature' => 'unchecked'));
        }
    }

    if (!hash_equals(pg_payment_paytr_callback_hash($post, $settings['merchant_key'], $settings['merchant_salt']), $post['hash'])) {
        return pg_payment_failure(lang('The message is not signed by PayTR.'), array('signature' => 'invalid'));
    }

    $oid = $post['merchant_oid'];
    $currency = pg_payment_paytr_currency_iso(isset($post['currency']) && is_string($post['currency']) ? $post['currency'] : 'TL');
    $test = (isset($post['test_mode']) && ((string) $post['test_mode'] === '1')) ? ' ' . pg_log_lang(array('string' => '(test mode)')) : '';
    $raw = array('signature' => 'valid', 'status' => $post['status'], 'currency' => $currency);

    if (($post['status'] !== 'success') || !pg_payment_paytr_oid_valid($oid) || (preg_match('/^[0-9]{1,15}$/', $post['total_amount']) !== 1)) {
        return array('success' => false, 'error' => lang('This message is not used.'), 'reply' => 'OK', 'raw' => array('ignored' => true) + $raw);
    }

    // total_amount is what the card was charged: the order's total, plus
    // the installment difference when the PayTR Merchant Panel bills it to
    // the customer.
    $installments = pg_payment_paytr_installment_count($post);
    // Every attempt has its own merchant_oid and the order keeps only the
    // last one: the visitor who opened the frame twice may pay in the first.
    // The order the oid was made for lets the callback find it then.
    // Its mark says that this store started it; a number without one is told
    // by the moment it carries (pg_payment_notify_attempt_started()).
    $part = pg_payment_paytr_oid_parts($oid);
    $raw['attempt_order_id'] = $part['order_id'];
    $raw['attempt_at'] = $part['time'];
    $raw['attempt_marked'] = ($part['mark'] !== '')
        && hash_equals(pg_payment_paytr_oid_mark($part['order_id'], $part['time'], $settings['site_key'] ?? ''), $part['mark']);

    return array(
        'success'         => true,
        'status'          => 'paid',
        'transaction_id'  => $oid,
        'order_reference' => $oid,
        'amount'          => (int) $post['total_amount'],
        'installments'    => $installments,
        'reply'           => 'OK',
        'log'             => array(($installments > 1)
            ? pg_log_lang(array('string' => 'PayTR reports that payment {var:1} of {var:2} {var:3} in {var:4} installments was taken{var:5}', 'vars' => array($oid, pg_payment_decimal((int) $post['total_amount']), $currency, $installments, $test)))
            : pg_log_lang(array('string' => 'PayTR reports that payment {var:1} of {var:2} {var:3} was taken{var:4}', 'vars' => array($oid, pg_payment_decimal((int) $post['total_amount']), $currency, $test)))),
        'raw'             => $raw,
    );
}

/**
 * The number of installments a PayTR notification reports
 * (installment_count): 1 to 99, 0 when it carries none or another value.
 *
 * @param array $post the notification's fields
 * @return int
 */
function pg_payment_paytr_installment_count($post)
{
    $count = (isset($post['installment_count']) && is_string($post['installment_count'])) ? $post['installment_count'] : '';

    return (preg_match('/^[1-9][0-9]?$/', $count) === 1) ? (int) $count : 0;
}

/**
 * Gives back all or part of a PayTR payment through PayTR's refund API. The
 * payment is the order's merchant_oid (its transaction id); the amount goes
 * as decimal text with a dot ("11.97"), as PayTR's API takes it. PayTR has no
 * id of its own for a refund, so every refund carries a reference_no of ours
 * (pg_payment_paytr_refund_reference()), which becomes the refund's reference.
 *
 * A refusal is PayTR saying no (status error or failed, with err_msg) or a
 * request that never left the server: the refund may be asked again. No
 * answer in time, or an answer that is not PayTR's JSON, is unclear: the
 * money may have gone back.
 *
 * @param array    $order    the orders row
 * @param int      $amount   hundredths to give back
 * @param array    $settings pg_payment_paytr_settings(); time (for the reference)
 * @param callable $http     pg_payment_paytr_request() or a stand-in, called
 *                           with the fields and 'refund'
 * @return array
 */
function pg_payment_paytr_refund_with($order, $amount, $settings, $http)
{
    if (($settings['merchant_id'] === '') || ($settings['merchant_key'] === '') || ($settings['merchant_salt'] === '')) {
        return pg_payment_failure(lang('No merchant key or salt is stored for PayTR.'));
    }

    $oid = (is_array($order) && isset($order['transaction_id']) && is_scalar($order['transaction_id'])) ? trim((string) $order['transaction_id']) : '';

    if (!pg_payment_paytr_oid_valid($oid)) {
        return pg_payment_failure(lang('This payment cannot be refunded here. Refund it on PayTR\'s own screen.'));
    }

    if (pg_payment_paytr_amount($amount) === '') {
        return pg_payment_failure(lang('The refund amount must be greater than 0.'));
    }

    $hundredths = (int) round((float) $amount);
    $order_id = isset($order['id']) ? (int) $order['id'] : 0;
    $currency = (string) pg_payment_paytr_order_settings($settings, $order)['currency'];
    $key = pg_payment_refund_key($order);
    $reference = pg_payment_paytr_refund_reference($order_id, ($key !== '') ? $key : (string) (isset($settings['time']) ? (int) $settings['time'] : time()));

    $fields = array(
        'merchant_id'   => $settings['merchant_id'],
        'merchant_oid'  => $oid,
        'return_amount' => pg_payment_decimal($hundredths),
        'reference_no'  => $reference,
    );
    $fields['paytr_token'] = pg_payment_paytr_refund_hash($fields, $settings['merchant_key'], $settings['merchant_salt']);

    $response = call_user_func($http, $fields, 'refund');
    $status = (is_array($response) && isset($response['status'])) ? (int) $response['status'] : 0;
    $body = (is_array($response) && isset($response['body']) && is_array($response['body'])) ? $response['body'] : null;

    if ($status === 0) {
        $message = (is_array($response) && isset($response['error'])) ? trim((string) $response['error']) : '';
        $errno = (is_array($response) && isset($response['errno'])) ? (int) $response['errno'] : 0;
        $raw = array('message' => $message, 'errno' => $errno);

        if (($errno !== 0) && in_array($errno, pg_payment_paytr_curl_unsent_codes(), true)) {
            return pg_payment_failure(($message !== '') ? $message : lang('The payment service could not be reached.'), $raw);
        }

        return pg_payment_paytr_refund_unclear($message, $raw);
    }

    $result = (is_array($body) && isset($body['status']) && is_string($body['status'])) ? $body['status'] : '';

    if ($result === 'success') {
        $given = (isset($body['return_amount']) && is_scalar($body['return_amount']) && is_numeric($body['return_amount'])) ? pg_payment_hundredths($body['return_amount']) : null;
        $test = (isset($body['is_test']) && ((string) $body['is_test'] === '1')) ? ' ' . pg_log_lang(array('string' => '(test mode)')) : '';

        return array(
            'success'          => true,
            'status'           => 'refunded',
            'transaction_id'   => $oid,
            'amount'           => ($given !== null) ? (int) $given : $hundredths,
            'refund_reference' => $reference,
            'log'              => array(pg_log_lang(array('string' => 'PayTR refunded {var:1} of payment {var:2} for order #{var:3}{var:4}.', 'vars' => array(trim($fields['return_amount'] . ' ' . $currency), $oid, $order_id, $test)))),
            'raw'              => array('merchant_oid' => $oid, 'reference_no' => $reference),
        );
    }

    if (($result === 'error') || ($result === 'failed')) {
        $code = (isset($body['err_no']) && is_scalar($body['err_no'])) ? trim((string) $body['err_no']) : '';
        $message = (isset($body['err_msg']) && is_scalar($body['err_msg'])) ? trim((string) $body['err_msg']) : '';
        $error = ($message !== '') ? $message : lang('The payment was not accepted.');

        // PayTR answers "failed" without a message when it has no payment
        // with this merchant_oid. The panel shows the translated text; the
        // raw message stays English for the log.
        if (($message === '') && ($result === 'failed')) {
            $message = 'no payment ' . $oid . ' at PayTR';
            $error = lang(array('string' => 'PayTR has no payment {var:1}.', 'vars' => array($oid)));
        }

        return pg_payment_failure($error, array('message' => $message, 'code' => $code));
    }

    return pg_payment_paytr_refund_unclear(is_array($body) ? 'HTTP ' . $status : 'HTTP ' . $status . ', not JSON', array('message' => 'HTTP ' . $status));
}

/**
 * The reference_no of a refund, at most 64 letters and digits: the order's id
 * and the refund's own name, or the time for one without. Pure.
 *
 * @param int    $order_id
 * @param string $name
 * @return string
 */
function pg_payment_paytr_refund_reference($order_id, $name)
{
    return 'PG' . (int) $order_id . 'R' . $name;
}

/**
 * What became of a refund whose answer was lost, from PayTR's status inquiry,
 * which lists the refunds made of a payment with the reference_no each was
 * sent with.
 *
 * @param array    $order    the orders row (id, transaction_id)
 * @param array    $sent     key, amount, at
 * @param array    $settings pg_payment_paytr_settings()
 * @param callable $http     as for pg_payment_paytr_refund_with()
 * @return array an answer (pg_payment_refund_found())
 */
function pg_payment_paytr_refund_result_with($order, $sent, $settings, $http)
{
    $oid = (is_array($order) && isset($order['transaction_id']) && is_scalar($order['transaction_id'])) ? trim((string) $order['transaction_id']) : '';

    if (($settings['merchant_id'] === '') || ($settings['merchant_key'] === '') || ($settings['merchant_salt'] === '') || !pg_payment_paytr_oid_valid($oid)) {
        return pg_payment_refund_unknown('no keys, or not a PayTR payment: ' . $oid);
    }

    $fields = array('merchant_id' => $settings['merchant_id'], 'merchant_oid' => $oid);
    $fields['paytr_token'] = pg_payment_paytr_status_hash($fields, $settings['merchant_key'], $settings['merchant_salt']);
    $response = call_user_func($http, $fields, 'status');
    $body = (is_array($response) && isset($response['body']) && is_array($response['body'])) ? $response['body'] : array();

    if ((($body['status'] ?? '') !== 'success') || !is_array($body['returns'] ?? array())) {
        $message = is_scalar($body['err_msg'] ?? null) ? (string) $body['err_msg'] : (string) ($response['error'] ?? '');

        return pg_payment_refund_unknown(($message !== '') ? $message : 'HTTP ' . (int) ($response['status'] ?? 0));
    }

    $key = (string) ($sent['key'] ?? '');
    $reference = pg_payment_paytr_refund_reference((int) ($order['id'] ?? 0), $key);
    $refunds = array();

    foreach ($body['returns'] ?? array() as $refund) {
        $refund = is_array($refund) ? $refund : array();
        $named = is_scalar($refund['reference_no'] ?? null) ? trim((string) $refund['reference_no']) : '';
        $refunds[] = array(
            'key'       => (($key !== '') && ($named === $reference)) ? $key : $named,
            'amount'    => pg_payment_hundredths($refund['return_amount'] ?? null),
            // PayTR lists the refunds it made, with no state of their own.
            'state'     => 'refunded',
            'reference' => $named,
            'at'        => null,
        );
    }

    return pg_payment_refund_found($sent, $refunds);
}

/**
 * An unclear refund answer: the money may have gone back.
 *
 * @param string $message what came back, '' for nothing
 * @param array  $raw
 * @return array
 */
function pg_payment_paytr_refund_unclear($message, $raw)
{
    return pg_payment_unclear(lang(array(
        'string' => 'No clear answer came from the payment service ({var:1}). Check the payment on the service\'s own screen before trying again.',
        'vars'   => array(($message !== '') ? $message : lang('no answer')))), $raw);
}
