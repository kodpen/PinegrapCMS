<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payments - iyzico, two drivers in one file:
 *
 *   iyzico           (card)      the Payment Gateway value "Iyzipay": a card
 *                                payment, direct or with 3-D Secure, in up to
 *                                ECOMMERCE_IYZIPAY_INSTALLMENT instalments, in
 *                                the protected currency when the store has one
 *   pay_with_iyzico  (redirect)  the payment method "Pay With Iyzico": the
 *                                visitor pays on iyzico's own page and comes back
 *
 * Both keep their settings in the config columns the Ecommerce card has always
 * drawn (ECOMMERCE_IYZIPAY_*, ECOMMERCE_PAY_WITH_IYZICO), so they declare no
 * fields. Every request is built with the same values and in the same units as
 * the gateway code in submit_order.php, view_order.php and
 * process_order_cancellation() has always sent.
 *
 * A 3-D Secure payment starts with a row in iyzipay_3ds_state (the totals it
 * was started with); the bank's answer comes back to submit_order.php (mode
 * iyzipay_threedsecure_return), which hands it to the card driver's
 * complete(): the row is claimed, the payment confirmed and checked against it.
 *
 * Store-run subscriptions: while the Ecommerce card's "Stored-card renewals
 * allowed by iyzico" switch is on (the driver's one field, kept in
 * connect_apps), the card driver declares 'recurring' => 'store'. The first
 * payment of an order with a recurring line registers the card and answers
 * it as card_ref ("<card user key>|<card token>"); charge_renewal() charges
 * it without 3-D Secure, update_card() opens iyzico's card page and
 * subscription_cancel() deletes it at iyzico. save_card() stores the card of
 * an order that charges nothing today; its form is the checkout's own card
 * fields, so there is no prepare().
 *
 * Each operation is a thin wrapper around a *_with() function that takes the
 * settings (and, for the 3-D Secure row, the functions that write, read and
 * claim it) as arguments, so the whole flow can run against a stand-in for
 * iyzico's HTTP client.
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

/* ---------------------------------------------------------------------------
   iyzico (card)
   --------------------------------------------------------------------------- */

function pg_payment_iyzico_capabilities()
{
    return pg_payment_iyzico_capabilities_with(pg_payment_iyzico_stored_card_renewals());
}

function pg_payment_iyzico_fields()
{
    return array(
        array(
            'name'    => 'stored_card_renewals',
            'type'    => 'switch',
            'label'   => lang('Stored-card renewals allowed by iyzico'),
            'help'    => lang('Subscriptions renew by charging the card stored at the first payment, without 3D Secure. iyzico allows this only after it has approved it for your merchant account: ask iyzico first, then switch this on. While it is off, iyzico takes no subscriptions.'),
            'default' => '',
        ),
    );
}

function pg_payment_iyzico_charge_renewal($subscription)
{
    return pg_payment_iyzico_charge_renewal_with($subscription, pg_payment_iyzico_settings(true));
}

function pg_payment_iyzico_renewal_result($subscription, $sent)
{
    return pg_payment_iyzico_renewal_result_with($subscription, $sent, pg_payment_iyzico_settings(true));
}

function pg_payment_iyzico_renewal_payment($subscription, $number)
{
    return pg_payment_iyzico_renewal_payment_with($subscription, $number, pg_payment_iyzico_settings(true));
}

function pg_payment_iyzico_update_card($subscription)
{
    return pg_payment_iyzico_update_card_with($subscription, pg_payment_iyzico_settings());
}

function pg_payment_iyzico_new_card($subscription)
{
    return pg_payment_iyzico_new_card_with($subscription, pg_payment_iyzico_settings());
}

function pg_payment_iyzico_new_card_result($subscription, $page)
{
    return pg_payment_iyzico_new_card_result_with($subscription, $page, pg_payment_iyzico_settings());
}

function pg_payment_iyzico_subscription_cancel($subscription)
{
    return pg_payment_iyzico_subscription_cancel_with($subscription, pg_payment_iyzico_settings());
}

function pg_payment_iyzico_save_card($order, $payment)
{
    // iyzico charges a stored card only for a merchant it approved: without
    // that a saved card would never renew anything.
    if (!pg_payment_iyzico_stored_card_renewals()) {
        return pg_payment_failure(lang('This payment method cannot do that.'));
    }

    return pg_payment_iyzico_save_card_with($order, $payment, pg_payment_iyzico_settings(), 'pg_payment_iyzico_known_user_key');
}

function pg_payment_iyzico_authorize($order, $amount, $payment)
{
    return pg_payment_iyzico_authorize_with($order, $amount, $payment, pg_payment_iyzico_settings(true), 'pg_payment_iyzico_threeds_keep', pg_payment_iyzico_wait());
}

function pg_payment_iyzico_earlier($order, $amount, $context)
{
    return pg_payment_iyzico_earlier_with($order, $amount, $context, pg_payment_iyzico_settings(true), 'pg_payment_iyzico_started_row', pg_payment_iyzico_wait());
}

function pg_payment_iyzico_look($order, $amount)
{
    return pg_payment_iyzico_look_with($order, $amount, pg_payment_iyzico_settings(true), 'pg_payment_iyzico_started_row');
}

function pg_payment_iyzico_complete($order, $amount, $return, $state)
{
    return pg_payment_iyzico_complete_with($order, $amount, $return, $state, pg_payment_iyzico_settings(true), 'pg_payment_iyzico_threeds_find', 'pg_payment_iyzico_threeds_claim', 'pg_payment_iyzico_threeds_release', pg_payment_iyzico_wait());
}

function pg_payment_iyzico_refund($order, $amount, $lines)
{
    return pg_payment_iyzico_card_refund_with($order, $amount, pg_payment_iyzico_settings());
}

function pg_payment_iyzico_refund_result($order, $sent)
{
    return pg_payment_iyzico_refund_result_with($order, $sent, pg_payment_iyzico_settings());
}

function pg_payment_iyzico_cancel($order, $transaction_id)
{
    return pg_payment_iyzico_cancel_with($order, $transaction_id, pg_payment_iyzico_settings());
}

/* ---------------------------------------------------------------------------
   Pay With Iyzico (redirect)
   --------------------------------------------------------------------------- */

function pg_payment_pay_with_iyzico_capabilities()
{
    return array('installments', 'partial_refund', 'order_currency');
}

function pg_payment_pay_with_iyzico_currencies()
{
    return pg_payment_iyzico_currencies();
}

function pg_payment_pay_with_iyzico_authorize($order, $amount, $payment)
{
    return pg_payment_pay_with_iyzico_authorize_with($order, $amount, $payment, pg_payment_iyzico_settings(), 'pg_payment_iyzico_threeds_keep', pg_payment_iyzico_wait());
}

function pg_payment_pay_with_iyzico_earlier($order, $amount, $context)
{
    return pg_payment_iyzico_earlier_with($order, $amount, $context, pg_payment_iyzico_settings(true), 'pg_payment_iyzico_started_row', pg_payment_iyzico_wait());
}

function pg_payment_pay_with_iyzico_look($order, $amount)
{
    return pg_payment_iyzico_look_with($order, $amount, pg_payment_iyzico_settings(true), 'pg_payment_iyzico_started_row');
}

function pg_payment_pay_with_iyzico_complete($order, $amount, $return, $state)
{
    // A payment started before the update to this release: its state is under
    // the session keys that release wrote, used once.
    if (!is_array($state) || ($state === array())) {
        $state = pg_payment_pay_with_iyzico_earlier_state(isset($_SESSION['ecommerce']) ? $_SESSION['ecommerce'] : null);

        if ($state !== array()) {
            unset(
                $_SESSION['ecommerce']['pay_with_iyzico_token'],
                $_SESSION['ecommerce']['pay_with_iyzico_conversation_id'],
                $_SESSION['ecommerce']['pay_with_iyzico_order_id'],
                $_SESSION['ecommerce']['pay_with_iyzico_base_total_cents']
            );
        }
    }

    return pg_payment_pay_with_iyzico_complete_with($order, $amount, $return, $state, pg_payment_iyzico_settings(), pg_payment_iyzico_wait());
}

/**
 * The state of a payment on iyzico's page as releases before 2026.11.0 kept
 * it: four keys of $_SESSION['ecommerce'] instead of payment_state. The site
 * can be updated while the visitor pays there, and iyzico has the money when
 * they come back, so the return has to find what it was started with. Pure.
 *
 * @param mixed $ecommerce $_SESSION['ecommerce']
 * @return array as pg_payment_pay_with_iyzico_authorize_with() keeps it,
 *               array() when there is none
 */
function pg_payment_pay_with_iyzico_earlier_state($ecommerce)
{
    if (!is_array($ecommerce) || empty($ecommerce['pay_with_iyzico_token']) || !is_string($ecommerce['pay_with_iyzico_token'])) {
        return array();
    }

    return array(
        'token'            => $ecommerce['pay_with_iyzico_token'],
        'conversation_id'  => isset($ecommerce['pay_with_iyzico_conversation_id']) ? $ecommerce['pay_with_iyzico_conversation_id'] : '',
        'order_id'         => isset($ecommerce['pay_with_iyzico_order_id']) ? (int) $ecommerce['pay_with_iyzico_order_id'] : 0,
        'base_total_cents' => isset($ecommerce['pay_with_iyzico_base_total_cents']) ? (int) $ecommerce['pay_with_iyzico_base_total_cents'] : 0,
    );
}

function pg_payment_pay_with_iyzico_refund($order, $amount, $lines)
{
    return pg_payment_iyzico_refund_with($order, $amount, pg_payment_iyzico_settings());
}

function pg_payment_pay_with_iyzico_refund_result($order, $sent)
{
    return pg_payment_iyzico_refund_result_with($order, $sent, pg_payment_iyzico_settings());
}

function pg_payment_pay_with_iyzico_cancel($order, $transaction_id)
{
    return pg_payment_iyzico_cancel_with($order, $transaction_id, pg_payment_iyzico_settings());
}

/* ---------------------------------------------------------------------------
   Settings and the SDK
   --------------------------------------------------------------------------- */

/**
 * The currencies iyzico takes payments in (the SDK's Currency model).
 *
 * @return array upper-case ISO codes
 */
function pg_payment_iyzico_currencies()
{
    return array('TRY', 'EUR', 'USD', 'GBP', 'IRR', 'NOK', 'RUB', 'CHF');
}

/**
 * The settings with the currency an order is charged in. An order kept in
 * another currency than the base one (a market's order, charged_currency)
 * is charged in it as stored: nothing is converted, so the protected
 * currency is not used for it. Every other order keeps the settings as they
 * are, the protected currency included. An order from before a move of the
 * base also names its own currency, though its card may have been charged in
 * the protected one: a refund asks iyzico
 * (pg_payment_iyzico_card_refund_with()). Pure; giving it its own answer again changes nothing.
 *
 * @param array $settings pg_payment_iyzico_settings()
 * @param array $order    the orders row (charged_currency)
 * @return array
 */
function pg_payment_iyzico_order_settings($settings, $order)
{
    $base = isset($settings['currency']) ? (string) $settings['currency'] : '';
    $currency = pg_order_amount_currency(is_array($order) ? $order : array(), $base);

    if (($base === '') || ($currency === pg_order_currency_code($base))) {
        return $settings;
    }

    $settings['currency'] = $currency;
    $settings['protected_currency'] = '';
    $settings['protected_rate'] = 0.0;

    return $settings;
}

/**
 * The store's iyzico settings, from the config columns.
 *
 * @param bool $with_rate also read the protected currency's exchange rate (a
 *                        query), which only a payment needs
 * @return array api_key, secret_key, base_url, locale, threeds (bool),
 *               installments (the highest number accepted, as configured),
 *               currency, protected_currency ('' when none), protected_rate
 */
function pg_payment_iyzico_settings($with_rate = false)
{
    $constant = function ($name, $default) {
        return defined($name) ? constant($name) : $default;
    };

    $settings = array(
        'api_key'            => (string) $constant('ECOMMERCE_IYZIPAY_API_KEY', ''),
        'secret_key'         => (string) $constant('ECOMMERCE_IYZIPAY_SECRET_KEY', ''),
        'base_url'           => ($constant('ECOMMERCE_PAYMENT_GATEWAY_MODE', '') === 'test') ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com',
        'locale'             => strtoupper((string) lang(array('info' => ''))),
        'threeds'            => (bool) $constant('ECOMMERCE_IYZIPAY_THREEDS', false),
        'installments'       => $constant('ECOMMERCE_IYZIPAY_INSTALLMENT', 1),
        'currency'           => (string) $constant('BASE_CURRENCY_CODE', ''),
        'protected_currency' => '',
        'protected_rate'     => 0.0,
    );

    // The protected currency is used only when every switch says so, exactly
    // as the checkout totals (get_express_order.php) decide it.
    if (
        defined('ECOMMERCE_MULTICURRENCY')
        && defined('ENABLE_IYZIPAY_PROTECTED_CURRENCY')
        && defined('IYZIPAY_PROTECTED_CURRENCY_CODE')
        && (ECOMMERCE_MULTICURRENCY === true)
        && (ENABLE_IYZIPAY_PROTECTED_CURRENCY === true)
        && (IYZIPAY_PROTECTED_CURRENCY_CODE !== '')
        && (IYZIPAY_PROTECTED_CURRENCY_CODE !== $settings['currency'])
    ) {
        $settings['protected_currency'] = (string) IYZIPAY_PROTECTED_CURRENCY_CODE;

        if ($with_rate) {
            $rate = db("SELECT exchange_rate FROM currencies WHERE code = '" . e($settings['protected_currency']) . "'");
            $settings['protected_rate'] = is_numeric($rate) ? (float) $rate : 0.0;
        }
    }

    return $settings;
}

function pg_payment_iyzico_sdk()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/iyzipay-php/IyzipayBootstrap.php');

    if (!class_exists('Iyzipay\Options', false)) {
        IyzipayBootstrap::init();
    }
}

/**
 * @param array $settings pg_payment_iyzico_settings()
 * @return \Iyzipay\Options
 */
function pg_payment_iyzico_options($settings)
{
    pg_payment_iyzico_sdk();

    $options = new \Iyzipay\Options();
    $options->setApiKey($settings['api_key']);
    $options->setSecretKey($settings['secret_key']);
    $options->setBaseUrl($settings['base_url']);

    return $options;
}

/**
 * The conversation id iyzico echoes back: nine random digits.
 *
 * @return int
 */
function pg_payment_iyzico_conversation_id()
{
    return rand(100000000, 999999999);
}

/**
 * The address of whoever is making the request, for a refund or a cancel:
 * the visitor behind a trusted proxy or Cloudflare, not the edge
 * (pg_auth_request_address()); the loopback address outside a request.
 *
 * @return string
 */
function pg_payment_iyzico_request_ip()
{
    $ip = pg_auth_request_address();

    return ($ip !== '') ? $ip : '127.0.0.1';
}

/**
 * One value of the orders row, '' when the row does not have it.
 *
 * @param array  $order
 * @param string $name
 * @return mixed
 */
function pg_payment_iyzico_order_value($order, $name)
{
    return (is_array($order) && array_key_exists($name, $order)) ? $order[$name] : '';
}

/**
 * The Turkish identity number iyzico requires: the first custom billing field
 * when it is a number, else iyzico's placeholder.
 *
 * @param array $order
 * @return string
 */
function pg_payment_iyzico_identity_number($order)
{
    $custom_field_1 = pg_payment_iyzico_order_value($order, 'custom_field_1');

    if ($custom_field_1 && is_numeric($custom_field_1)) {
        return substr($custom_field_1, 0, 11);
    }

    return '11111111111';
}

/**
 * The buyer and the billing address, from the orders row.
 *
 * @param array  $order
 * @param array  $payment pg_payment_iyzico_authorize_with()
 * @return array buyer, billing (\Iyzipay\Model\Buyer, \Iyzipay\Model\Address)
 */
function pg_payment_iyzico_buyer($order, $payment)
{
    $value = function ($name) use ($order) {
        return pg_payment_iyzico_order_value($order, $name);
    };

    $customer_id = isset($payment['customer_id']) ? $payment['customer_id'] : '';

    // iyzico's city is a Turkish address's province; an address of a country
    // without states has only its city, and iyzico refuses an empty one.
    $city = (trim($value('billing_state')) !== '') ? $value('billing_state') : $value('billing_city');

    $buyer = new \Iyzipay\Model\Buyer();
    $buyer->setId($customer_id ? $customer_id : 'Guest');
    $buyer->setName($value('billing_first_name'));
    $buyer->setSurname($value('billing_last_name'));
    $buyer->setGsmNumber($value('billing_phone_number'));
    $buyer->setEmail($value('billing_email_address'));
    $buyer->setIdentityNumber(pg_payment_iyzico_identity_number($order));
    $buyer->setRegistrationAddress(trim($value('billing_address_1') . ' ' . $value('billing_address_2') . ' ' . $value('billing_city')));
    $buyer->setIp(h(isset($payment['ip']) ? (string) $payment['ip'] : ''));
    $buyer->setCity($city);
    $buyer->setCountry($value('billing_country'));
    $buyer->setZipCode($value('billing_zip_code'));

    $billing = new \Iyzipay\Model\Address();
    $billing->setContactName(trim($value('billing_first_name') . ' ' . $value('billing_last_name')));
    $billing->setCity($city);
    $billing->setCountry($value('billing_country'));
    $billing->setAddress(trim($value('billing_address_1') . ' ' . $value('billing_address_2') . ' ' . $value('billing_city')));
    $billing->setZipCode($value('billing_zip_code'));

    return array('buyer' => $buyer, 'billing' => $billing);
}

/**
 * The request's price: the goods charged today. iyzico refuses a price of
 * 0.00, so where the goods cost nothing and the delivery does, the price is
 * what is to be paid. Pure.
 *
 * @param int $subtotal the goods charged today, minor units
 * @param int $total    the order total without an instalment charge
 * @return int
 */
function pg_payment_iyzico_price($subtotal, $total)
{
    return ((int) $subtotal > 0) ? (int) $subtotal : max(0, (int) $total);
}

/**
 * The basket iyzico is shown: one item per order line charged today, the
 * items adding up to the request's price.
 *
 * iyzico refuses a basket whose items do not add up to the price, and an
 * item of no price or below zero. A subscription that starts later is not
 * charged today and stays out, as it stays out of the subtotal. The price is
 * shared over the lines above zero by their base totals, largest remainder
 * first (pg_tax_spread()): a line below zero lowers the others, and in the
 * protected currency the subtotal converted as a whole is shared instead of
 * each unit being converted and rounded on its own. A line whose share comes
 * to nothing is left out. With no line above zero the amount is the delivery
 * (pg_payment_iyzico_price()), one item of its own.
 *
 * @param array  $lines  order lines as submit_order.php reads them
 * @param int    $amount the request's price in minor units, in the currency
 *                       the payment is made in
 * @param string $today  Y-m-d, today's date when ''
 * @return array \Iyzipay\Model\BasketItem
 */
function pg_payment_iyzico_basket($lines, $amount, $today = '')
{
    $items = array();

    foreach (pg_payment_basket_shares($lines, $amount, $today) as $share) {
        list($line, $quantity, $line_cents) = $share;

        // iyzico refuses an item without an id, a name or a category. A short
        // description may be empty and a deleted product's line has neither
        // it nor the product's id: the line's SKU, then its order item, stand in.
        $first = function ($names) use ($line) {
            foreach ($names as $name) {
                $value = (isset($line[$name]) && is_scalar($line[$name])) ? trim((string) $line[$name]) : '';

                if ($value !== '') {
                    return $value;
                }
            }

            return '';
        };

        $description = $first(array('short_description', 'product_name', 'order_item_id'));

        $item = new \Iyzipay\Model\BasketItem();
        // The product's id when the line has one.
        $item->setId($first(array('id', 'product_name', 'order_item_id')));
        $item->setName(($quantity > 1 ? $quantity . ' Qty/Adet - ' : '') . $description);
        $item->setPrice(sprintf('%01.2lf', $line_cents / 100));
        $item->setItemType(!empty($line['shippable']) ? \Iyzipay\Model\BasketItemType::PHYSICAL : \Iyzipay\Model\BasketItemType::VIRTUAL);
        $item->setCategory1($description);

        $items[] = $item;
    }

    if (empty($items) && ((int) $amount > 0)) {
        $item = new \Iyzipay\Model\BasketItem();
        $item->setId('shipping');
        $item->setName(lang('Shipping'));
        $item->setPrice(sprintf('%01.2lf', $amount / 100));
        $item->setItemType(\Iyzipay\Model\BasketItemType::VIRTUAL);
        $item->setCategory1(lang('Shipping'));

        $items[] = $item;
    }

    return $items;
}

/**
 * The sentence for the visitor when the cause is the shop's: iyzico did not
 * accept its keys (1000, 1001) or was not reached (curl_<n>). iyzico's and
 * cURL's own words are for the log. Pure.
 *
 * @param mixed $error_code
 * @return string '' for any other code
 */
function pg_payment_iyzico_shop_error($error_code)
{
    if (!pg_payment_iyzico_not_asked($error_code)) {
        return '';
    }

    return (strpos((string) $error_code, 'curl_') === 0)
        ? lang('The payment service could not be reached.')
        : lang('This payment method is not available.');
}

/**
 * The sentence for the visitor when iyzico would not start a payment, with
 * iyzico's own reason when it gave one the visitor can act on.
 *
 * @param mixed  $error_message what the SDK read as errorMessage
 * @param string $raw           iyzico's answer as it came
 * @param mixed  $error_code    iyzico's errorCode
 * @return string
 */
function pg_payment_iyzico_start_error($error_message, $raw, $error_code)
{
    $shop = pg_payment_iyzico_shop_error($error_code);

    if ($shop !== '') {
        return $shop;
    }

    $sentence = lang('Payment could not be initiated. Please try again.');

    if ($error_message !== '') {
        $sentence .= ' (' . $error_message . ')';
    } elseif ($raw !== '') {
        // The SDK read no message, but the answer may still carry one.
        $parsed = @json_decode($raw, true);

        if (is_array($parsed) && !empty($parsed['errorMessage'])) {
            $sentence .= ' (' . $parsed['errorMessage'] . ')';
        }
    }

    return $sentence;
}

/* ---------------------------------------------------------------------------
   A refused card payment
   --------------------------------------------------------------------------- */

/**
 * iyzico's bank error codes that name a reason on the card's side, which the
 * cardholder settles with the bank or by paying with another card: not
 * honoured, an invalid transaction, no funds or limit, an expired, blocked or
 * restricted card, a card closed to this payment or to online shopping, a
 * wrong CVC, card number, PIN or expiry, a debit card that needs 3-D Secure
 * or takes no instalments.
 *
 * @return string[]
 */
function pg_payment_iyzico_card_side_codes()
{
    return array(
        '10005', '10012', '10051', '10054', '10057', '10084', '10093', '10201', '10206', '10207',
        '10209', '10212', '10215', '10217', '10218', '10224', '10225', '10226', '10227', '10229',
    );
}

/**
 * How a payment iyzico refused is told to the visitor.
 *
 *   card   a bank error code with a reason on the card's side
 *          (pg_payment_iyzico_card_side_codes()): told in the bank's words
 *   other  any other bank error code (five digits from 10000): an answer
 *          iyzico does not know, the terminal, a system error. The bank named
 *          nothing the cardholder can settle, so the visitor is not sent to
 *          their bank
 *   plain  the rest, told without a reason: a card reported lost or stolen
 *          and a fraud suspicion, whose words are not for the visitor, and a
 *          code that is not a bank's (a refused request, no answer)
 *
 * @param mixed $error_code iyzico's errorCode
 * @return string card, other or plain
 */
function pg_payment_iyzico_refusal_kind($error_code)
{
    $error_code = is_scalar($error_code) ? trim((string) $error_code) : '';

    if ((preg_match('/^1\d{4}$/', $error_code) !== 1) || in_array($error_code, array('10034', '10041', '10043'), true)) {
        return 'plain';
    }

    return in_array($error_code, pg_payment_iyzico_card_side_codes(), true) ? 'card' : 'other';
}

/**
 * The sentence for the visitor when iyzico refused a card payment.
 *
 * @param mixed  $error_code    iyzico's errorCode
 * @param mixed  $error_message iyzico's errorMessage, which it words in the
 *                              language the payment was sent in
 * @param string $plain         the sentence of a refusal told without a reason
 * @return string
 */
function pg_payment_iyzico_refusal_sentence($error_code, $error_message, $plain)
{
    $kind = pg_payment_iyzico_refusal_kind($error_code);

    if ($kind === 'other') {
        return lang('The payment could not be taken with this card right now. Please try another card or contact us.');
    }

    if ($kind !== 'card') {
        return (string) $plain;
    }

    $error_message = is_scalar($error_message) ? trim((string) $error_message) : '';

    if ($error_message === '') {
        return lang('Your bank did not approve the payment. Please check your card with your bank or try another card.');
    }

    return lang(array(
        'string' => 'Your bank did not approve the payment ({var:1}). Please check your card with your bank or try another card.',
        'vars'   => array($error_message),
    ));
}

/**
 * The log lines of a card payment iyzico refused: what iyzico answered, for
 * which order, and what the payment is found by at iyzico. When the code
 * names no reason on the card's side a second line says where the bank's own
 * answer is read: iyzico's answer to the request does not carry it.
 *
 * @param \Iyzipay\IyzipayResource $refused         iyzico's answer
 * @param int                      $order_id
 * @param mixed                    $payment_id      iyzico's id of the payment, '' when it gave none
 * @param mixed                    $conversation_id
 * @param mixed                    $md_status       the mdStatus the bank posted on the 3-D Secure
 *                                                  return; null for a payment without 3-D Secure
 * @return array
 */
function pg_payment_iyzico_refusal_log($refused, $order_id, $payment_id, $conversation_id, $md_status = null)
{
    // The payment id and the mdStatus of a return are what was posted.
    $shown = function ($value) {
        $value = is_scalar($value) ? mb_substr(trim((string) $value), 0, 200) : '';

        return ($value !== '') ? $value : '-';
    };

    $error_code = $refused->getErrorCode();

    $vars = array(
        (int) $order_id,
        $shown($error_code),
        $shown($refused->getErrorGroup()),
        $shown($refused->getErrorMessage()),
        $shown($payment_id),
        $shown($conversation_id),
    );

    if ($md_status !== null) {
        $vars[] = $shown($md_status);

        $log = array(pg_log_lang(array(
            'string' => 'iyzico 3D Secure payment for order #{var:1} was not accepted: code {var:2}, group {var:3}, message {var:4} (payment {var:5}, conversation {var:6}, mdStatus {var:7}).',
            'vars'   => $vars,
        )));
    } else {
        $log = array(pg_log_lang(array(
            'string' => 'iyzico payment for order #{var:1} was not accepted: code {var:2}, group {var:3}, message {var:4} (payment {var:5}, conversation {var:6}).',
            'vars'   => $vars,
        )));
    }

    if (pg_payment_iyzico_refusal_kind($error_code) === 'other') {
        $log[] = pg_log_lang(array('string' => 'iyzico gave no card-side reason for this refusal. The bank\'s own answer is shown on the payment\'s detail in the iyzico panel; iyzico support can say what it means.'));
    }

    return $log;
}

/**
 * What the mdStatus of the bank's 3-D Secure answer means, in the words of
 * iyzico's list, for the log.
 *
 * @param mixed $md_status as the bank posted it
 * @return string
 */
function pg_payment_iyzico_md_status_meaning($md_status)
{
    $md_status = is_scalar($md_status) ? trim((string) $md_status) : '';

    switch ($md_status) {
        case '':
            return pg_log_lang(array('string' => 'the answer carried no mdStatus'));

        case '1':
            return pg_log_lang(array('string' => 'the bank verified the cardholder'));

        // One bank posts -1 where the others post 0.
        case '0':
        case '-1':
            return pg_log_lang(array('string' => 'the 3D Secure signature or verification is not valid'));

        case '2':
            return pg_log_lang(array('string' => 'the cardholder or the card\'s bank is not registered for 3D Secure'));

        case '3':
            return pg_log_lang(array('string' => 'the card\'s bank is not registered for 3D Secure'));

        case '4':
            return pg_log_lang(array('string' => 'the cardholder chose to register for 3D Secure later'));

        case '5':
            return pg_log_lang(array('string' => 'the 3D Secure verification could not be made'));

        case '6':
            return pg_log_lang(array('string' => 'a 3D Secure error at the bank'));

        case '7':
            return pg_log_lang(array('string' => 'a system error during 3D Secure'));

        case '8':
            return pg_log_lang(array('string' => 'the card number is not known to 3D Secure'));
    }

    return pg_log_lang(array('string' => 'a value iyzico does not list'));
}

/* ---------------------------------------------------------------------------
   Card payment
   --------------------------------------------------------------------------- */

/**
 * A card payment: direct, or the start of a 3-D Secure one.
 *
 * $payment (built by submit_order.php):
 *   card_number, expiration_month, expiration_year, card_verification_number
 *   installment      the number the visitor picked, 0 for none
 *   threeds          the visitor asked for 3-D Secure (it is also on when the
 *                    store requires it)
 *   recurring        the order starts a recurring plan (iyzico keeps the card)
 *   subtotal, discount   hundredths, for the 3-D Secure row
 *   lines            order lines; ship_to: the order's single delivery
 *                    address, null when there is none
 *   settle_rates     the checkout keeps every rate's total reachable
 *                    (pg_order_charges_settle_rates()); charged_lines and
 *                    charges (shipping, surcharge) are then what it charged,
 *                    for the instalment charge (pg_order_installment_charge())
 *   customer_id, ip, basket_id, return_url
 *
 * @param array    $order    orders row
 * @param int      $amount   hundredths: the order total before any instalment charge
 * @param array    $payment
 * @param array    $settings pg_payment_iyzico_settings(true)
 * @param callable $keep     writes the 3-D Secure row (pg_payment_iyzico_threeds_keep())
 * @param array|null $wait   pg_payment_iyzico_wait(): the order takes the
 *                           payment's mark, and a direct payment its row,
 *                           before iyzico is asked, so that a later try can
 *                           ask what became of it; null keeps neither
 * @return array an answer: paid, or redirect with the bank's page and, as
 *               state, the instalment number the visitor picked, which the
 *               return checks against the limit again
 */
function pg_payment_iyzico_authorize_with($order, $amount, $payment, $settings, $keep, $wait = null)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_iyzico_order_settings($settings, $order);
    pg_payment_iyzico_sdk();

    $payment = is_array($payment) ? $payment : array();
    $options = pg_payment_iyzico_options($settings);
    $log = array();

    $total = (int) $amount;
    $subtotal = isset($payment['subtotal']) ? (int) $payment['subtotal'] : 0;
    $discount = isset($payment['discount']) ? (int) $payment['discount'] : 0;
    $card_number = isset($payment['card_number']) ? (string) $payment['card_number'] : '';
    $threeds = !empty($payment['threeds']) || $settings['threeds'];
    $conversation_id = pg_payment_iyzico_conversation_id();

    // Without a rate every amount would convert to 0.00 and iyzico would be
    // asked for a free payment, which it refuses in words that do not name
    // the cause. The renewals refuse it the same way.
    if (($settings['protected_currency'] !== '') && !((float) $settings['protected_rate'] > 0)) {
        $log[] = pg_log_lang(array(
            'string' => 'iyzico payment for order #{var:1} was not started: the protected currency {var:2} has no exchange rate. Check it in Shipping › All Currencies.',
            'vars'   => array((int) pg_payment_iyzico_order_value($order, 'id'), (string) $settings['protected_currency']),
        ));

        return pg_payment_failure_logged(lang('Payment could not be initiated. Please try again.'), $log);
    }

    // Instalments: the visitor's choice up to the store's limit, at the price
    // iyzico quotes for this card's BIN; the difference is the instalment charge.
    $installment = 1;
    $installment_charge = 0;
    $selected = isset($payment['installment']) ? (int) $payment['installment'] : 0;

    if ($selected >= 1) {
        if ($selected > $settings['installments']) {
            return pg_payment_failure(lang('Payment Installment cannot be bigger than accepted Installment!'));
        }

        $installment = $selected;

        $installment_request = new \Iyzipay\Request\RetrieveInstallmentInfoRequest();
        $installment_request->setLocale($settings['locale']);
        $installment_request->setConversationId($conversation_id);
        $installment_request->setBinNumber(substr($card_number, 0, 6));
        $installment_request->setPrice(sprintf('%01.2lf', $total / 100));

        $installment_info = \Iyzipay\Model\InstallmentInfo::retrieve($installment_request, $options);
        $data = json_decode((string) $installment_info->getRawResult(), true);
        $quoted = false;

        if (isset($data['installmentDetails'][0]['installmentPrices']) && is_array($data['installmentDetails'][0]['installmentPrices'])) {
            foreach ($data['installmentDetails'][0]['installmentPrices'] as $price) {
                if (is_array($price) && isset($price['installmentNumber'], $price['totalPrice']) && ((int) $price['installmentNumber'] === $installment)) {
                    $quoted = true;
                    $installment_cents = (int) round((float) $price['totalPrice'] * 100);

                    if ($installment_cents > $total) {
                        $installment_charge = $installment_cents - $total;

                        // A charge that would leave a rate's total one the
                        // VAT, taken on the whole, never reaches goes the
                        // fewest kurus lower, as the checkout takes the
                        // shipping: the order's invoice is then the payment.
                        if (!empty($payment['settle_rates'])) {
                            $installment_charge = pg_order_installment_charge(
                                isset($payment['charged_lines']) ? $payment['charged_lines'] : array(),
                                $discount,
                                isset($payment['charges']) ? $payment['charges'] : array(),
                                $installment_charge,
                                pg_currency_minor_step($settings['currency']),
                                isset($payment['prices_include_tax']) ? $payment['prices_include_tax'] : 0);
                        }

                        $total = $total + $installment_charge;
                    }

                    break;
                }
            }
        }

        // A count with no quoted price (not offered for this card, a posted
        // count off the list, a failed quote) would be taken in instalments
        // with no charge, the store paying the instalment cost.
        if (($installment >= 2) && !$quoted) {
            return pg_payment_failure(lang('The selected number of installments is not offered for this card. Please choose another number of installments.'));
        }
    }

    // iyzico requires a delivery address even for a basket with nothing to
    // ship; the billing address stands in when the order has no single one.
    $ship_name = '';
    $ship_address = '';
    $ship_state = '';
    $ship_zip = '';
    $ship_country = '';

    if (isset($payment['ship_to']) && is_array($payment['ship_to'])) {
        $ship_to = $payment['ship_to'];
        $ship_name = $ship_to['first_name'] . ' ' . $ship_to['last_name'];
        $ship_address = $ship_to['address_1'] . ' ' . $ship_to['address_2'] . ' ' . $ship_to['city'];
        $ship_state = $ship_to['state'];
        $ship_zip = $ship_to['zip_code'];
        $ship_country = $ship_to['country'];
    }

    if (($ship_name === '') || ($ship_address === '')) {
        $ship_name = trim(pg_payment_iyzico_order_value($order, 'billing_first_name') . ' ' . pg_payment_iyzico_order_value($order, 'billing_last_name'));
        $ship_address = trim(pg_payment_iyzico_order_value($order, 'billing_address_1') . ' ' . pg_payment_iyzico_order_value($order, 'billing_address_2') . ' ' . pg_payment_iyzico_order_value($order, 'billing_city'));
        $ship_state = pg_payment_iyzico_order_value($order, 'billing_state');
        $ship_zip = pg_payment_iyzico_order_value($order, 'billing_zip_code');
        $ship_country = pg_payment_iyzico_order_value($order, 'billing_country');
    }

    // In the protected currency the amounts are converted at today's rate.
    $currency = $settings['currency'];
    $rate = 0.0;
    $price = pg_payment_iyzico_price($subtotal, $total - $installment_charge);
    $charged_subtotal = $price;
    $charged_total = $total;

    if ($settings['protected_currency'] !== '') {
        $currency = $settings['protected_currency'];
        $rate = (float) $settings['protected_rate'];

        if ($price > 0) {
            $charged_subtotal = (int) round(($price / 100.0) * $rate * 100);
        }

        if ($total > 0) {
            $charged_total = (int) round(($total / 100.0) * $rate * 100);
        }
    }

    $request = new \Iyzipay\Request\CreatePaymentRequest();
    $request->setConversationId($conversation_id);
    $request->setLocale($settings['locale']);
    $request->setPrice(sprintf('%01.2lf', $charged_subtotal / 100));
    $request->setPaidPrice(sprintf('%01.2lf', $charged_total / 100));
    $request->setCurrency($currency);
    $request->setInstallment($installment);
    $request->setBasketId(isset($payment['basket_id']) ? (string) $payment['basket_id'] : '');
    $request->setPaymentChannel(\Iyzipay\Model\PaymentChannel::WEB);
    $request->setPaymentGroup(\Iyzipay\Model\PaymentGroup::PRODUCT);

    $mark = '';

    if ($wait !== null) {
        $mark = pg_payment_iyzico_mark($threeds ? 'bank' : 'card', $conversation_id, isset($payment['basket_id']) ? (string) $payment['basket_id'] : '');

        if (($mark !== '') && !call_user_func($wait['start'], $order, $mark)) {
            return pg_payment_failure(pg_payment_wait_busy_sentence());
        }
    }

    // Nothing was taken: the order lets the payment go.
    $let_go = function () use ($order, $mark, $conversation_id, $wait) {
        if ($mark !== '') {
            call_user_func($wait['close'], $conversation_id, (int) pg_payment_iyzico_order_value($order, 'id'));
            call_user_func($wait['end'], (int) pg_payment_iyzico_order_value($order, 'id'), $mark);
        }
    };

    if ($threeds || ($mark !== '')) {
        // The bank's answer is checked against this row: the totals the payment
        // was started with, before the instalment charge.
        call_user_func($keep, array(
            'conversation_id'          => $conversation_id,
            'order_id'                 => (int) pg_payment_iyzico_order_value($order, 'id'),
            'subtotal_cents'           => $subtotal,
            'discount_cents'           => $discount,
            'installment_charge_cents' => (int) $installment_charge,
            'base_total_cents'         => (int) ($total - $installment_charge),
        ));
    }

    if ($threeds) {
        $request->setCallbackUrl(isset($payment['return_url']) ? (string) $payment['return_url'] : '');
    }

    $card = new \Iyzipay\Model\PaymentCard();
    $card->setCardHolderName(trim(pg_payment_iyzico_order_value($order, 'billing_first_name') . ' ' . pg_payment_iyzico_order_value($order, 'billing_last_name')));
    $card->setCardNumber($card_number);
    $card->setExpireMonth(isset($payment['expiration_month']) ? $payment['expiration_month'] : '');
    $card->setExpireYear(isset($payment['expiration_year']) ? $payment['expiration_year'] : '');
    $card->setCvc(isset($payment['card_verification_number']) ? $payment['card_verification_number'] : '');
    $card->setRegisterCard(!empty($payment['recurring']) ? 1 : 0);
    $request->setPaymentCard($card);

    $buyer = pg_payment_iyzico_buyer($order, $payment);
    $request->setBuyer($buyer['buyer']);

    $shipping = new \Iyzipay\Model\Address();
    $shipping->setContactName($ship_name);
    $shipping->setCity($ship_state);
    $shipping->setCountry($ship_country);
    $shipping->setAddress($ship_address);
    $shipping->setZipCode($ship_zip);
    $request->setShippingAddress($shipping);

    $request->setBillingAddress($buyer['billing']);
    $request->setBasketItems(pg_payment_iyzico_basket(isset($payment['lines']) ? $payment['lines'] : array(), $charged_subtotal));

    $billing_name = array(
        pg_payment_iyzico_order_value($order, 'billing_first_name'),
        pg_payment_iyzico_order_value($order, 'billing_last_name'),
        pg_payment_iyzico_order_value($order, 'billing_email_address'),
    );

    if ($threeds) {
        $initialize = \Iyzipay\Model\ThreedsInitialize::create($request, $options);

        $status = $initialize->getStatus();
        $error_code = $initialize->getErrorCode();
        $error_message = $initialize->getErrorMessage();

        if ($status !== 'success') {
            $raw = (string) $initialize->getRawResult();
            $log[] = pg_log_lang(array('string' => 'iyzico 3D Secure could not be started: status {var:1}, code {var:2}, message {var:3}. Answer: {var:4}', 'vars' => array((string) $status, (string) $error_code, (string) $error_message, substr($raw, 0, 1500))));
            $let_go();

            return pg_payment_failure_logged(pg_payment_iyzico_start_error($error_message, $raw, $error_code), $log);
        }

        $log[] = pg_log_lang(array(
            'string' => 'The 3D Security process has been started by {var:1} {var:2} ({var:3}).',
            'vars'   => $billing_name,
        ));

        return array(
            'success'        => true,
            'status'         => 'redirect',
            'transaction_id' => $mark,
            'html'           => (string) $initialize->getHtmlContent(),
            'amount'         => $total,
            'installments'   => $installment,
            'state'          => array('installment' => $selected),
            'log'            => $log,
        );
    }

    // The conversation id is nine random digits, so a payment read back by it
    // must also be for this basket and this price.
    $basket_id = isset($payment['basket_id']) ? (string) $payment['basket_id'] : '';

    $asked = pg_payment_iyzico_sure_payment(function () use ($request, $options) {
        return \Iyzipay\Model\Payment::create($request, $options);
    }, $conversation_id, function ($found) use ($basket_id, $charged_total) {
        return ((string) $found->getPaymentId() !== '')
            && ((string) $found->getBasketId() === $basket_id)
            && ((int) round((float) $found->getPaidPrice() * 100) === $charged_total);
    }, $settings, $options);

    if ($asked['payment'] === null) {
        return pg_payment_iyzico_unanswered($order, '', $conversation_id, $asked['message'], $log);
    }

    $paid = $asked['payment'];
    $status = $paid->getStatus();
    $error_code = $paid->getErrorCode();
    $error_message = $paid->getErrorMessage();
    $payment_id = $paid->getPaymentId();
    $fraud_status = $paid->getFraudStatus();

    if (($status !== 'success') || $asked['refused']) {
        $let_go();
        $log = array_merge($log, pg_payment_iyzico_refusal_log($paid, (int) pg_payment_iyzico_order_value($order, 'id'), $payment_id, $conversation_id));

        return pg_payment_failure_logged(pg_payment_iyzico_refusal_sentence($error_code, $error_message, lang('Payment failed. Please try again.')), $log);
    }

    if ($fraud_status === -1) {
        $let_go();
        $log[] = pg_log_lang(array('string' => 'iyzico rejected payment {var:1} as fraud.', 'vars' => array((string) $payment_id)));

        return pg_payment_failure_logged(lang('Payment was found to be risky and rejected.'), $log);
    }

    if ($fraud_status === 0) {
        $log[] = pg_log_lang(array('string' => 'iyzico holds payment {var:1} for a fraud review.', 'vars' => array((string) $payment_id)));
    }

    return array(
        'success'        => true,
        'status'         => 'paid',
        'transaction_id' => (string) $payment_id,
        'amount'         => $total,
        'installments'   => $installment,
        'card_brand'     => (string) $paid->getCardAssociation(),
        'card_last4'     => (string) $paid->getLastFourDigits(),
        'card_ref'       => pg_payment_iyzico_card_ref($paid->getCardUserKey(), $paid->getCardToken()),
        'log'            => $log,
    ) + pg_payment_iyzico_fee($paid, $currency, $settings['currency'], $total, $charged_total);
}

/**
 * Whether an answer of the SDK leaves open what iyzico did: no status, or the
 * body Iyzipay\Curl::exec() makes of a request that may have gone out (a
 * timeout, a dropped connection). Pure.
 *
 * @param mixed $status
 * @param mixed $error_code
 * @return bool
 */
function pg_payment_iyzico_answer_lost($status, $error_code)
{
    if (preg_match('/^curl_(\d{0,4})$/', (string) $error_code, $match) === 1) {
        return !in_array((int) $match[1], pg_payment_iyzico_curl_unsent_codes(), true);
    }

    return (string) $status === '';
}

/**
 * Whether an error says that iyzico never looked at the payment asked about:
 * the request did not reach it, or it did not accept the store's keys (1000
 * the signature, 1001 the API key). Pure.
 *
 * @param mixed $error_code
 * @return bool
 */
function pg_payment_iyzico_not_asked($error_code)
{
    return (strpos((string) $error_code, 'curl_') === 0) || in_array((string) $error_code, array('1000', '1001'), true);
}

/**
 * Takes a card payment and makes sure of its result: when iyzico's answer is
 * lost, or is not iyzico's JSON, the payment is read back from iyzico
 * (payment detail) by its conversation id. Nothing is charged a second time.
 *
 * The payment id of a 3-D Secure return is not sent with that question: it
 * comes from the visitor's browser, and iyzico would answer with any payment
 * of the store it names. $matches compares it with the payment found.
 *
 * @param callable         $take            makes the payment, answers the SDK's payment
 * @param mixed            $conversation_id
 * @param callable         $matches         whether the payment read back is this one
 * @param array            $settings
 * @param \Iyzipay\Options $options
 * @return array payment (the SDK's payment; null when nobody can say what
 *               became of it), refused (bool: read back, and iyzico did not
 *               take it), message (why the answer was lost)
 */
function pg_payment_iyzico_sure_payment($take, $conversation_id, $matches, $settings, $options)
{
    // The SDK's mapper takes only a decoded JSON object and fails with a
    // TypeError on any other body, after the request went out.
    try {
        $payment = call_user_func($take);

        if (!pg_payment_iyzico_answer_lost($payment->getStatus(), $payment->getErrorCode())) {
            return array('payment' => $payment, 'refused' => false, 'message' => '');
        }

        $message = (string) $payment->getErrorMessage();
    } catch (\TypeError $exception) {
        $message = pg_log_lang(array('string' => 'unreadable answer'));
    }

    $read = pg_payment_iyzico_read_back($conversation_id, $settings, $options);
    $known = in_array($read['result'], array('SUCCESS', 'FAILURE'), true) && call_user_func($matches, $read['payment']);

    return array('payment' => $known ? $read['payment'] : null, 'refused' => $known && ($read['result'] === 'FAILURE'), 'message' => $message);
}

/**
 * What iyzico says of the payment started under a conversation id. Reading
 * takes no money.
 *
 * @param mixed            $conversation_id
 * @param array            $settings
 * @param \Iyzipay\Options $options
 * @return array payment (the SDK's; null when iyzico did not answer), result
 *               (paymentStatus in capitals: SUCCESS, FAILURE, INIT_THREEDS or
 *               CALLBACK_THREEDS while it is open; '' when the answer names
 *               no payment), message (why there is none)
 */
function pg_payment_iyzico_read_back($conversation_id, $settings, $options)
{
    $request = new \Iyzipay\Request\RetrievePaymentRequest();
    $request->setLocale($settings['locale']);
    $request->setConversationId($conversation_id);
    $request->setPaymentConversationId((string) $conversation_id);

    try {
        $payment = \Iyzipay\Model\Payment::retrieve($request, $options);
    } catch (\TypeError $exception) {
        return array('payment' => null, 'result' => '', 'message' => pg_log_lang(array('string' => 'unreadable answer')));
    }

    // The status is the request's; the payment's own result is paymentStatus.
    if ($payment->getStatus() !== 'success') {
        return array('payment' => null, 'result' => '', 'message' => (string) $payment->getErrorMessage());
    }

    return array('payment' => $payment, 'result' => strtoupper(trim((string) $payment->getPaymentStatus())), 'message' => '');
}

/**
 * The answer for a payment nobody knows the result of: the visitor is asked
 * not to pay again, and the log tells the staff what to look for at iyzico.
 *
 * @param array  $order
 * @param string $payment_id      '' when it is not known
 * @param mixed  $conversation_id
 * @param string $message         why the answer was lost
 * @param array  $log             the lines so far
 * @return array
 */
function pg_payment_iyzico_unanswered($order, $payment_id, $conversation_id, $message, $log)
{
    $payment_id = mb_substr((string) $payment_id, 0, 40);

    $log[] = pg_log_lang(array(
        'string' => 'No answer came from iyzico about the payment of order #{var:1} (payment {var:2}, conversation {var:3}): the money may have been taken. Look for the payment in the iyzico panel before the customer pays again. {var:4}',
        'vars'   => array(
            (int) pg_payment_iyzico_order_value($order, 'id'),
            ($payment_id !== '') ? $payment_id : '-',
            (string) $conversation_id,
            (string) $message,
        ),
    ));

    return array(
        'success' => false,
        'unclear' => true,
        'error'   => lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.'),
        'log'     => $log,
        'raw'     => array('message' => (string) $message),
    );
}

/**
 * What iyzico kept of a payment, from its answer (direct, 3-D Secure, Pay
 * With Iyzico): the commission at the merchant's rate
 * (iyziCommissionRateAmount) plus the fixed fee per transaction
 * (iyziCommissionFee), in the currency the payment was taken in. The
 * instalment charge the buyer paid (merchantCommissionRateAmount) is the
 * store's revenue, not a fee.
 *
 * @param \Iyzipay\Model\PaymentResource $paid
 * @param string $currency       the currency the request was sent in
 * @param string $order_currency the store's currency
 * @param int    $order_amount   hundredths of the store's currency the payment was for
 * @param int    $paid_amount    hundredths iyzico took, in $currency
 * @return array pg_payment_fee(); empty when iyzico named no fee
 */
function pg_payment_iyzico_fee($paid, $currency, $order_currency, $order_amount, $paid_amount)
{
    $parts = array($paid->getIyziCommissionRateAmount(), $paid->getIyziCommissionFee());

    if (($parts[0] === null) && ($parts[1] === null)) {
        return array();
    }

    $fee = 0;

    foreach ($parts as $part) {
        if ($part === null) {
            continue;
        }

        $hundredths = pg_payment_hundredths(is_scalar($part) ? $part : null);

        if (($hundredths === null) || ($hundredths < 0)) {
            return array();
        }

        $fee += $hundredths;
    }

    $answered = trim((string) $paid->getCurrency());

    return pg_payment_fee($fee, ($answered !== '') ? $answered : $currency, $order_currency, (int) $order_amount, (int) $paid_amount);
}

/**
 * Writes the row the 3-D Secure return (pg_payment_iyzico_complete_with()) reads.
 *
 * @param array $row pg_payment_iyzico_authorize_with()
 * @return void
 */
function pg_payment_iyzico_threeds_keep($row)
{
    $query = "
        INSERT INTO iyzipay_3ds_state
            (conversation_id, order_id, subtotal_cents, discount_cents, installment_charge_cents, base_total_cents)
        VALUES (
            ?,
            ?,
            ?,
            ?,
            ?,
            ?
        )
    ";

    db_q($query, array(
        (string) $row['conversation_id'],
        (string) (int) $row['order_id'],
        (string) (int) $row['subtotal_cents'],
        (string) (int) $row['discount_cents'],
        (string) (int) $row['installment_charge_cents'],
        (string) (int) $row['base_total_cents'])) or output_error(lang('3DS state insert failed.'));
}

/**
 * The 3-D Secure row of the conversation id the bank posts back.
 *
 * @param string $conversation_id
 * @return array|null the iyzipay_3ds_state row, null when there is none
 */
function pg_payment_iyzico_threeds_find($conversation_id)
{
    $query = "
        SELECT *
        FROM iyzipay_3ds_state
        WHERE conversation_id = ?
        LIMIT 1
    ";

    $result = db_q($query, array((string) $conversation_id)) or output_error(lang('3DS state select failed.'));
    $row = mysqli_fetch_assoc($result);

    return is_array($row) ? $row : null;
}

/**
 * Marks a 3-D Secure row used by the payment the bank posted back. The
 * payment id is the used marker, so a replayed return finds the row taken.
 *
 * @param array  $row        pg_payment_iyzico_threeds_find()
 * @param string $payment_id
 * @return bool true when this call took the row
 */
function pg_payment_iyzico_threeds_claim($row, $payment_id)
{
    $query = "
        UPDATE iyzipay_3ds_state
        SET payment_id = ?
        WHERE
            (id = ?)
            AND ((payment_id IS NULL) OR (payment_id = ''))
        LIMIT 1
    ";

    db_q($query, array((string) $payment_id, (string) (int) $row['id'])) or output_error('3DS state update failed.');

    return mysqli_affected_rows(db::$con) === 1;
}

/**
 * Gives a claimed 3-D Secure row back when nobody could say what became of
 * its payment: the same return sent again may finish the order. Only the
 * claim of this payment is taken off.
 *
 * @param array  $row        pg_payment_iyzico_threeds_find()
 * @param string $payment_id
 * @return void
 */
function pg_payment_iyzico_threeds_release($row, $payment_id)
{
    db_q("UPDATE iyzipay_3ds_state SET payment_id = '' WHERE (id = ?) AND (payment_id = ?) LIMIT 1", array((string) (int) $row['id'], (string) $payment_id)) or output_error('3DS state update failed.');
}

/**
 * The visitor is back from the bank's 3-D Secure page: the payment the bank
 * confirmed is taken from iyzico only for the order and the total it was
 * started with (the iyzipay_3ds_state row), and the order records the row's
 * total and instalment charge, which are what the card was charged. The row
 * is claimed before iyzico is asked, so a replayed return cannot take the
 * payment twice; a payment iyzico took for another total is cancelled. A
 * return whose status says the bank did not verify the cardholder ends
 * there, iyzico unasked and the row unclaimed. When iyzico cannot be asked,
 * or does not answer, the row is given back and the state remembers the
 * payment: the same return sent again asks what became of it first, and takes
 * it only when iyzico says it was not taken yet.
 *
 * @param array    $order    orders row of the order in the visitor's session
 * @param int      $amount   hundredths: the order total now, before any
 *                           instalment charge
 * @param array    $return   what the bank posted back (conversationId,
 *                           paymentId, conversationData, status, mdStatus)
 * @param array    $state    pg_payment_iyzico_authorize_with(): the instalment
 *                           number the visitor picked
 * @param array    $settings pg_payment_iyzico_settings(true)
 * @param callable $find     reads the row (pg_payment_iyzico_threeds_find())
 * @param callable $claim    marks it used (pg_payment_iyzico_threeds_claim())
 * @param callable|null $release gives it back (pg_payment_iyzico_threeds_release())
 * @param array|null $wait   pg_payment_iyzico_wait(): lets the order's mark go
 *                           once the payment is known to be over
 * @return array an answer: paid; state kept only while the return was not
 *               taken as this payment's answer (the limit, no matching row,
 *               a row already used, iyzico not answering)
 */
function pg_payment_iyzico_complete_with($order, $amount, $return, $state, $settings, $find, $claim, $release = null, $wait = null)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_iyzico_order_settings($settings, $order);
    pg_payment_iyzico_sdk();

    $return = is_array($return) ? $return : array();
    $state = is_array($state) ? $state : array();
    $log = array();

    // The store's limit may have been lowered while the visitor was at the
    // bank; the instalment price is not asked again, the row has it.
    $selected = isset($state['installment']) ? (int) $state['installment'] : 0;

    if (($selected >= 1) && ($selected > $settings['installments'])) {
        $answer = pg_payment_failure(lang('Payment Installment cannot be bigger than accepted Installment!'));
        $answer['state'] = $state;

        return $answer;
    }

    $posted = function ($name) use ($return) {
        return (isset($return[$name]) && is_scalar($return[$name])) ? (string) $return[$name] : '';
    };

    $conversation_id = $posted('conversationId');
    $posted_payment_id = $posted('paymentId');
    $posted_status = $posted('status');
    $md_status = $posted('mdStatus');
    $order_id = (int) pg_payment_iyzico_order_value($order, 'id');
    $row = ($conversation_id !== '') ? call_user_func($find, $conversation_id) : null;

    // The row must belong to the order in the visitor's session, otherwise a
    // conversation id taken from another order could complete this one.
    $matched = is_array($row) && ($order_id > 0) && ((int) $row['order_id'] === $order_id);

    // iyzico posts the result of the bank's verification with the payment and
    // takes a payment only after a successful one. A status other than
    // success is a cardholder the bank did not verify: iyzico is not asked,
    // and the log keeps what the bank answered. An answer with no status is
    // left to iyzico, as every answer was before the status was read.
    if ($matched && ($posted_status !== '') && (strtolower($posted_status) !== 'success')) {
        // Posted values, so the log takes no more of them than an answer has.
        $log[] = pg_log_lang(array(
            'string' => 'iyzico 3D Secure verification was not passed for order #{var:1}: status {var:2}, mdStatus {var:3} ({var:4}), payment {var:5}, conversation {var:6}.',
            'vars'   => array(
                $order_id,
                mb_substr($posted_status, 0, 20),
                ($md_status !== '') ? mb_substr($md_status, 0, 5) : '-',
                pg_payment_iyzico_md_status_meaning($md_status),
                ($posted_payment_id !== '') ? mb_substr($posted_payment_id, 0, 40) : '-',
                $conversation_id,
            ),
        ));

        return pg_payment_failure_logged(lang('3D Secure verification failed. Please try again.'), $log);
    }

    if (!$matched || ($posted_payment_id === '')) {
        $log[] = pg_log_lang(array('string' => 'iyzico 3D Secure answer matches no payment started for order #{var:1} (conversation {var:2}).', 'vars' => array($order_id, $conversation_id)));

        $answer = pg_payment_failure_logged(lang('Session could not be verified. Please try again.'), $log);
        $answer['state'] = $state;

        return $answer;
    }

    // Nothing is asked without keys, so the row stays free.
    if (($settings['api_key'] === '') || ($settings['secret_key'] === '')) {
        $answer = pg_payment_iyzico_unanswered($order, $posted_payment_id, $conversation_id, pg_payment_no_keys_message(), $log);
        $answer['state'] = $state;

        return $answer;
    }

    if (!call_user_func($claim, $row, $posted_payment_id)) {
        $log[] = pg_log_lang(array('string' => 'iyzico 3D Secure answer was already used (conversation {var:1}).', 'vars' => array($conversation_id)));

        $answer = pg_payment_failure_logged(lang('Session could not be verified. Please try again.'), $log);
        $answer['state'] = $state;

        return $answer;
    }

    $options = pg_payment_iyzico_options($settings);

    $request = new \Iyzipay\Request\CreateThreedsPaymentRequest();
    $request->setLocale($settings['locale']);
    $request->setConversationId($conversation_id);
    $request->setPaymentId($posted_payment_id);
    $request->setConversationData($posted('conversationData'));

    // What iyzico must have taken: the total the payment was started with
    // plus the instalment charge. In the protected currency iyzico's amount
    // was converted at the rate of the start, so today's rate may be 1% off it.
    $base_total = (int) $row['base_total_cents'];
    $current_total = (int) $amount;
    $expected_paid = $base_total + (int) $row['installment_charge_cents'];
    $expected_cents = $expected_paid;
    $tolerance = 0;

    if ($settings['protected_rate'] > 0) {
        $expected_cents = (int) round(($expected_paid / 100.0) * $settings['protected_rate'] * 100);
        $tolerance = (int) ceil($expected_cents * 0.01);
    }

    $matches = function ($found) use ($posted_payment_id, $expected_cents, $tolerance) {
        return ((string) $found->getPaymentId() === $posted_payment_id)
            && (abs((int) round((float) $found->getPaidPrice() * 100) - $expected_cents) <= $tolerance);
    };

    // An earlier return of this payment got no answer: it may have been taken
    // then, so it is read before it is asked for.
    $asked = null;

    if (isset($state['unanswered']) && ((string) $state['unanswered'] === $posted_payment_id)) {
        $read = pg_payment_iyzico_read_back($conversation_id, $settings, $options);
        $open = in_array($read['result'], array('INIT_THREEDS', 'CALLBACK_THREEDS'), true) && ((string) $read['payment']->getPaymentId() === $posted_payment_id);

        if (!$open) {
            $known = in_array($read['result'], array('SUCCESS', 'FAILURE'), true) && $matches($read['payment']);
            $asked = array('payment' => $known ? $read['payment'] : null, 'refused' => $known && ($read['result'] === 'FAILURE'), 'message' => $read['message']);
        }
    }

    if ($asked === null) {
        $asked = pg_payment_iyzico_sure_payment(function () use ($request, $options) {
            return \Iyzipay\Model\ThreedsPayment::create($request, $options);
        }, $conversation_id, $matches, $settings, $options);
    }

    if (($asked['payment'] !== null) && !$asked['refused'] && pg_payment_iyzico_not_asked($asked['payment']->getErrorCode())) {
        $asked = array('payment' => null, 'refused' => false, 'message' => (string) $asked['payment']->getErrorMessage());
    }

    // Nothing was taken, and the bank's payment was asked for this once: the
    // next try has nothing to ask about. One whose earlier request got no
    // answer keeps its mark.
    $let_go = function () use ($order, $order_id, $conversation_id, $row, $wait) {
        $order_mark = pg_payment_iyzico_order_value($order, 'transaction_id');
        $parts = pg_payment_iyzico_mark_parts($order_mark);

        if (($wait !== null) && ($row['payment_id'] === null) && ($parts !== null) && ($parts['key'] === $conversation_id)) {
            call_user_func($wait['close'], $conversation_id, $order_id);
            call_user_func($wait['end'], $order_id, $order_mark);
        }
    };

    if ($asked['payment'] === null) {
        if ($release !== null) {
            call_user_func($release, $row, $posted_payment_id);
        }

        $answer = pg_payment_iyzico_unanswered($order, $posted_payment_id, $conversation_id, $asked['message'], $log);
        $answer['state'] = array('unanswered' => $posted_payment_id) + $state;

        return $answer;
    }

    $paid = $asked['payment'];
    $status = $paid->getStatus();
    $error_code = $paid->getErrorCode();
    $error_message = $paid->getErrorMessage();
    $payment_id = (string) $paid->getPaymentId();
    $fraud_status = $paid->getFraudStatus();
    $paid_cents = (int) round((float) $paid->getPaidPrice() * 100);

    if ($error_code === '5002') {
        $log[] = pg_log_lang(array('string' => 'iyzico 3D Secure verification failed (error 5002) for payment {var:1}.', 'vars' => array((string) $payment_id)));
        $let_go();

        return pg_payment_failure_logged(lang('3D Secure verification failed. Please try again.'), $log);
    }

    if (($status !== 'success') || $asked['refused']) {
        $let_go();
        $log = array_merge($log, pg_payment_iyzico_refusal_log($paid, $order_id, $posted_payment_id, $conversation_id, $md_status));

        return pg_payment_failure_logged(pg_payment_iyzico_refusal_sentence($error_code, $error_message, lang('Payment could not be verified. Please try again.')), $log);
    }

    if ($fraud_status === -1) {
        $log[] = pg_log_lang(array('string' => 'iyzico rejected payment {var:1} as fraud.', 'vars' => array((string) $payment_id)));

        return pg_payment_failure_logged(lang('Payment was found to be risky and rejected.'), $log);
    }

    if ($fraud_status === 0) {
        $log[] = pg_log_lang(array('string' => 'iyzico holds payment {var:1} for a fraud review.', 'vars' => array((string) $payment_id)));
    }

    // The order must still total what the payment was started with (the cart
    // may have changed in another tab), and iyzico must have taken exactly
    // that plus the instalment charge.
    if (($base_total <= 0) || ($current_total !== $base_total) || (abs($paid_cents - $expected_cents) > $tolerance)) {
        $log[] = pg_log_lang(array('string' => 'iyzico payment {var:1} does not match order #{var:2}: the order totals {var:3}, the payment was started for {var:4}, iyzico took {var:5} (expected {var:6}).', 'vars' => array($payment_id, $order_id, pg_payment_decimal($current_total), pg_payment_decimal($base_total), pg_payment_decimal($paid_cents), pg_payment_decimal($expected_cents))));
        $void = pg_payment_iyzico_void($options, $payment_id, $conversation_id, 'Order total changed during 3D Secure verification');

        if ($void['cancelled']) {
            $let_go();
        }

        return pg_payment_failure_logged(pg_payment_iyzico_void_sentence($void['cancelled']), array_merge($log, $void['log']));
    }

    $log[] = pg_log_lang(array(
        'string' => 'The 3D Security process has been completed by {var:1} {var:2} ({var:3}).',
        'vars'   => array(
            pg_payment_iyzico_order_value($order, 'billing_first_name'),
            pg_payment_iyzico_order_value($order, 'billing_last_name'),
            pg_payment_iyzico_order_value($order, 'billing_email_address'),
        ),
    ));

    return array(
        'success'        => true,
        'status'         => 'paid',
        'transaction_id' => ($payment_id !== '') ? $payment_id : $posted_payment_id,
        // The row's total and instalment charge; the caller takes what is
        // above the order total as the charge (pg_payment_checkout_totals()).
        'amount'         => $expected_paid,
        'installments'   => (int) $paid->getInstallment(),
        'card_brand'     => (string) $paid->getCardAssociation(),
        'card_last4'     => (string) $paid->getLastFourDigits(),
        'card_ref'       => pg_payment_iyzico_card_ref($paid->getCardUserKey(), $paid->getCardToken()),
        'log'            => $log,
    ) + pg_payment_iyzico_fee($paid, ($settings['protected_currency'] !== '') ? $settings['protected_currency'] : $settings['currency'], $settings['currency'], $expected_paid, $paid_cents);
}

/* ---------------------------------------------------------------------------
   Pay With Iyzico
   --------------------------------------------------------------------------- */

/**
 * Starts a payment on iyzico's own page.
 *
 * @param array $order    orders row
 * @param int   $amount   hundredths: the order total
 * @param array $payment  as pg_payment_iyzico_authorize_with() takes it (the
 *                        card fields unused)
 * @param array $settings pg_payment_iyzico_settings()
 * @param callable|null $keep writes the row a later try reads the figures from
 *                        (pg_payment_iyzico_threeds_keep()), under the token
 * @param array|null $wait pg_payment_iyzico_wait(): the order takes the mark
 * @return array an answer: redirect to iyzico's page, with the state the
 *               return is checked against
 */
function pg_payment_pay_with_iyzico_authorize_with($order, $amount, $payment, $settings, $keep = null, $wait = null)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_iyzico_order_settings($settings, $order);
    pg_payment_iyzico_sdk();

    $payment = is_array($payment) ? $payment : array();
    $options = pg_payment_iyzico_options($settings);
    $log = array();

    $total = (int) $amount;
    $subtotal = isset($payment['subtotal']) ? (int) $payment['subtotal'] : 0;
    $price = pg_payment_iyzico_price($subtotal, $total);
    $conversation_id = pg_payment_iyzico_conversation_id();

    $request = new \Iyzipay\Request\CreatePayWithIyzicoInitializeRequest();
    $request->setLocale($settings['locale']);
    $request->setConversationId($conversation_id);
    $request->setPrice(sprintf('%01.2lf', $price / 100));
    $request->setPaidPrice(sprintf('%01.2lf', $total / 100));
    $request->setCurrency($settings['currency']);
    $request->setBasketId(isset($payment['basket_id']) ? (string) $payment['basket_id'] : '');
    $request->setPaymentGroup(\Iyzipay\Model\PaymentGroup::PRODUCT);

    $buyer = pg_payment_iyzico_buyer($order, $payment);
    $request->setBuyer($buyer['buyer']);
    $request->setBillingAddress($buyer['billing']);

    // The delivery address is the billing address.
    $shipping = new \Iyzipay\Model\Address();
    $shipping->setContactName(trim(pg_payment_iyzico_order_value($order, 'billing_first_name') . ' ' . pg_payment_iyzico_order_value($order, 'billing_last_name')));
    $shipping->setCity(pg_payment_iyzico_order_value($order, 'billing_state'));
    $shipping->setCountry(pg_payment_iyzico_order_value($order, 'billing_country'));
    $shipping->setAddress(trim(pg_payment_iyzico_order_value($order, 'billing_address_1') . ' ' . pg_payment_iyzico_order_value($order, 'billing_address_2') . ' ' . pg_payment_iyzico_order_value($order, 'billing_city')));
    $shipping->setZipCode(pg_payment_iyzico_order_value($order, 'billing_zip_code'));
    $request->setShippingAddress($shipping);

    $request->setBasketItems(pg_payment_iyzico_basket(isset($payment['lines']) ? $payment['lines'] : array(), $price));
    $request->setCallbackUrl(isset($payment['return_url']) ? (string) $payment['return_url'] : '');

    $result = \Iyzipay\Model\PayWithIyzicoInitialize::create($request, $options);

    $status = $result->getStatus();
    $error_code = $result->getErrorCode();
    $error_message = $result->getErrorMessage();

    if ($status !== 'success') {
        $raw = (string) $result->getRawResult();
        $log[] = pg_log_lang(array('string' => 'Pay with iyzico could not be started: code {var:1}, message {var:2}. Answer: {var:3}', 'vars' => array((string) $error_code, (string) $error_message, substr($raw, 0, 1500))));

        return pg_payment_failure_logged(pg_payment_iyzico_start_error($error_message, $raw, $error_code), $log);
    }

    // Before the visitor learns the page's address: a payment there can be
    // asked about by its token.
    $token = (string) $result->getToken();
    $mark = ($wait !== null) ? pg_payment_iyzico_mark('page', $token) : '';

    if ($mark !== '') {
        if (!call_user_func($wait['start'], $order, $mark)) {
            return pg_payment_failure(pg_payment_wait_busy_sentence());
        }

        call_user_func($keep, array(
            'conversation_id'          => $token,
            'order_id'                 => (int) pg_payment_iyzico_order_value($order, 'id'),
            'subtotal_cents'           => $subtotal,
            'discount_cents'           => isset($payment['discount']) ? (int) $payment['discount'] : 0,
            'installment_charge_cents' => 0,
            'base_total_cents'         => $total,
        ));
    }

    $log[] = pg_log_lang(array(
        'string' => 'Pay with iyzico has been started by {var:1} {var:2} ({var:3}).',
        'vars'   => array(
            pg_payment_iyzico_order_value($order, 'billing_first_name'),
            pg_payment_iyzico_order_value($order, 'billing_last_name'),
            pg_payment_iyzico_order_value($order, 'billing_email_address'),
        ),
    ));

    return array(
        'success'        => true,
        'status'         => 'redirect',
        'transaction_id' => $mark,
        'redirect_url'   => (string) $result->getPayWithIyzicoPageUrl(),
        'amount'         => $total,
        // base_total_cents: the full order total, what was sent as the paid
        // price; the return must find the order at that total still.
        'state'          => array(
            'token'            => $token,
            'page_url'         => (string) $result->getPayWithIyzicoPageUrl(),
            'conversation_id'  => $conversation_id,
            'order_id'         => (int) pg_payment_iyzico_order_value($order, 'id'),
            'base_total_cents' => $total,
        ),
        'log'            => $log,
    );
}

/**
 * Reads a payment made on iyzico's page, once more when the first answer is
 * lost: reading takes no money.
 *
 * @param callable $retrieve answers the SDK's payment
 * @return array payment (null when iyzico did not answer), message (why)
 */
function pg_payment_pay_with_iyzico_read($retrieve)
{
    $message = '';

    for ($attempt = 1; $attempt <= 2; $attempt++) {
        // A body that is not iyzico's JSON fails in the SDK's mapper.
        try {
            $payment = call_user_func($retrieve);

            // A read that never left the server says as little of the payment
            // as one whose answer was lost.
            if (((string) $payment->getStatus() !== '') && (strpos((string) $payment->getErrorCode(), 'curl_') !== 0)) {
                return array('payment' => $payment, 'message' => '');
            }

            $message = (string) $payment->getErrorMessage();
        } catch (\TypeError $exception) {
            $message = pg_log_lang(array('string' => 'unreadable answer'));
        }
    }

    return array('payment' => null, 'message' => $message);
}

/**
 * The visitor is back from iyzico's page: the payment is read from iyzico
 * and taken only for the order and the total it was started with. A payment
 * iyzico took for another total is cancelled.
 *
 * @param array $order    orders row of the order in the visitor's session
 * @param int   $amount   hundredths: the order total now
 * @param array $return   what iyzico posted back (token)
 * @param array $state    pg_payment_pay_with_iyzico_authorize_with()
 * @param array $settings pg_payment_iyzico_settings()
 * @param array|null $wait pg_payment_iyzico_wait(): lets the order's mark go
 *                        once the payment is known to be over
 * @return array an answer: paid; state kept only while iyzico was not asked,
 *               did not answer or has the page still open
 */
function pg_payment_pay_with_iyzico_complete_with($order, $amount, $return, $state, $settings, $wait = null)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_iyzico_order_settings($settings, $order);
    pg_payment_iyzico_sdk();

    $state = is_array($state) ? $state : array();
    $log = array();

    $token = (isset($return['token']) && is_scalar($return['token'])) ? (string) $return['token'] : '';
    $stored_token = isset($state['token']) ? (string) $state['token'] : '';
    $conversation_id = isset($state['conversation_id']) ? $state['conversation_id'] : '';
    $stored_order_id = isset($state['order_id']) ? (int) $state['order_id'] : 0;
    $order_id = (int) pg_payment_iyzico_order_value($order, 'id');

    // The token iyzico posts back must be the one this payment was started
    // with, for the order in this session; nothing is asked of iyzico before.
    if (($token === '') || ($token !== $stored_token) || ($order_id <= 0) || ($stored_order_id !== $order_id)) {
        $log[] = pg_log_lang(array('string' => 'Pay with iyzico answer does not match this order (order #{var:1}, payment started for order #{var:2}).', 'vars' => array($order_id, $stored_order_id)));

        $answer = pg_payment_failure_logged(lang('Session could not be verified. Please try again.'), $log);
        $answer['state'] = $state;

        return $answer;
    }

    if (($settings['api_key'] === '') || ($settings['secret_key'] === '')) {
        $answer = pg_payment_iyzico_unanswered($order, '', $conversation_id, pg_payment_no_keys_message(), $log);
        $answer['state'] = $state;

        return $answer;
    }

    $base_total = isset($state['base_total_cents']) ? (int) $state['base_total_cents'] : 0;
    $current_total = (int) $amount;
    $options = pg_payment_iyzico_options($settings);

    $request = new \Iyzipay\Request\RetrievePayWithIyzicoRequest();
    $request->setLocale($settings['locale']);
    $request->setConversationId($conversation_id);
    $request->setToken($token);

    $read = pg_payment_pay_with_iyzico_read(function () use ($request, $options) {
        return \Iyzipay\Model\PayWithIyzico::retrieve($request, $options);
    });

    if (($read['payment'] !== null) && pg_payment_iyzico_not_asked($read['payment']->getErrorCode())) {
        $read = array('payment' => null, 'message' => (string) $read['payment']->getErrorMessage());
    }

    // The visitor may have paid on iyzico's page: the wait goes on, so the
    // same return sent again can still finish the order.
    if ($read['payment'] === null) {
        $answer = pg_payment_iyzico_unanswered($order, '', $conversation_id, $read['message'], $log);
        $answer['state'] = $state;

        return $answer;
    }

    $retrieved = $read['payment'];

    $let_go = function () use ($order, $order_id, $token, $wait) {
        $mark = pg_payment_iyzico_mark('page', $token);

        if (($wait !== null) && ($mark !== '') && (pg_payment_iyzico_order_value($order, 'transaction_id') === $mark)) {
            call_user_func($wait['close'], $token, $order_id);
            call_user_func($wait['end'], $order_id, $mark);
        }
    };
    $status = $retrieved->getStatus();
    $error_code = $retrieved->getErrorCode();
    $error_message = $retrieved->getErrorMessage();

    if ($status !== 'success') {
        $log[] = pg_log_lang(array('string' => 'Pay with iyzico payment was not accepted: code {var:1}, message {var:2}', 'vars' => array((string) $error_code, (string) $error_message)));
        $answer = pg_payment_failure_logged(lang('Payment could not be verified. Please try again.'), $log);

        if ($wait !== null) {
            $answer['state'] = $state;
        }

        return $answer;
    }

    // iyzico's paid price is the price sent plus the instalment charge.
    $installment = (int) $retrieved->getInstallment();
    $paid_cents = (int) round((float) $retrieved->getPaidPrice() * 100);
    $payment_id = (string) $retrieved->getPaymentId();
    $payment_status = $retrieved->getPaymentStatus();
    $fraud_status = $retrieved->getFraudStatus();

    // The status above is the request's; the payment's own result is
    // paymentStatus. A card refused on iyzico's page (FAILURE) or a 3-D
    // Secure the buyer never finished (INIT_THREEDS) still answers with a
    // payment id and the price, but no money was taken. An answer without
    // the field is read as before.
    if (($payment_status !== null) && (strtoupper(trim((string) $payment_status)) !== 'SUCCESS')) {
        $log[] = pg_log_lang(array('string' => 'Pay with iyzico payment {var:1} for order #{var:2} was not completed: payment status {var:3}, code {var:4}, message {var:5}.', 'vars' => array(
            ($payment_id !== '') ? $payment_id : '-',
            $order_id,
            mb_substr((string) $payment_status, 0, 40),
            (string) $error_code,
            (string) $error_message,
        )));

        $answer = pg_payment_failure_logged(lang('Payment could not be verified. Please try again.'), $log);

        // Refused, it is over. Not finished, the page can still be paid, and
        // the next try opens it again.
        if (strtoupper(trim((string) $payment_status)) === 'FAILURE') {
            $let_go();
        } elseif ($wait !== null) {
            $answer['state'] = $state;
        }

        return $answer;
    }

    if ($fraud_status === -1) {
        $let_go();
        $log[] = pg_log_lang(array('string' => 'iyzico rejected payment {var:1} as fraud.', 'vars' => array($payment_id)));

        return pg_payment_failure_logged(lang('Payment was found to be risky and rejected.'), $log);
    }

    if ($fraud_status === 0) {
        $log[] = pg_log_lang(array('string' => 'iyzico holds payment {var:1} for a fraud review.', 'vars' => array($payment_id)));
    }

    // The order must still total what the payment was started for, and iyzico
    // must have taken at least that (more only as an instalment charge).
    if (
        ($payment_id === '')
        || ($base_total <= 0)
        || ($current_total !== $base_total)
        || ($paid_cents < $base_total)
        || (($installment <= 1) && ($paid_cents !== $base_total))
    ) {
        $log[] = pg_log_lang(array('string' => 'Pay with iyzico payment {var:1} does not match order #{var:2}: the order totals {var:3}, the payment was started for {var:4}, iyzico took {var:5} in {var:6} installments.', 'vars' => array($payment_id, $order_id, pg_payment_decimal($current_total), pg_payment_decimal($base_total), pg_payment_decimal($paid_cents), $installment)));
        $void = pg_payment_iyzico_void($options, $payment_id, $conversation_id, 'Order total changed during Pay with Iyzico checkout');

        if ($void['cancelled']) {
            $let_go();
        }

        return pg_payment_failure_logged(pg_payment_iyzico_void_sentence($void['cancelled']), array_merge($log, $void['log']));
    }

    $log[] = pg_log_lang(array(
        'string' => 'Pay with iyzico has been completed by {var:1} {var:2} ({var:3}).',
        'vars'   => array(
            pg_payment_iyzico_order_value($order, 'billing_first_name'),
            pg_payment_iyzico_order_value($order, 'billing_last_name'),
            pg_payment_iyzico_order_value($order, 'billing_email_address'),
        ),
    ));

    return array(
        'success'        => true,
        'status'         => 'paid',
        'transaction_id' => $payment_id,
        'amount'         => (($installment > 1) && ($paid_cents > $base_total)) ? $paid_cents : $base_total,
        'installments'   => ($installment > 1) ? $installment : 1,
        'log'            => $log,
    ) + pg_payment_iyzico_fee($retrieved, $settings['currency'], $settings['currency'], $paid_cents, $paid_cents);
}

/* ---------------------------------------------------------------------------
   An order's earlier payment (both drivers)

   iyzico does not tell the store of a payment on its own, so an order that is
   sent away with one keeps a mark of it as its transaction id until the
   payment is known: the conversation id and basket of a card payment, the
   token of a payment on iyzico's page. The iyzipay_3ds_state row under the
   same conversation id, or the token, keeps the figures it was started with.
   Its payment_id says how far a 3-D Secure payment came: NULL, iyzico was never
   asked to take it; '', it was asked and nobody knows the answer; 'closed',
   it can no longer be taken; else the payment being taken.
   --------------------------------------------------------------------------- */

/**
 * How long a payment page of iyzico can be paid: its token is valid for 30
 * minutes (iyzico's documentation), and a buyer who left it for the bank in
 * the last one still has to come back.
 *
 * @return int seconds
 */
function pg_payment_iyzico_open_seconds()
{
    return 35 * 60;
}

/**
 * The mark an order keeps of a payment it was sent away with. Pure.
 *
 * @param string $kind      card (no bank page), bank (3-D Secure), page (Pay
 *                          With Iyzico)
 * @param mixed  $key       the conversation id; the token of a page
 * @param mixed  $basket_id the basket the payment was started for
 * @return string '' when orders.transaction_id (50 characters) cannot hold it
 */
function pg_payment_iyzico_mark($kind, $key, $basket_id = '')
{
    $mark = 'iyzico-' . $kind . '-' . $key . (($kind === 'page') ? '' : '-' . $basket_id);

    return (pg_payment_iyzico_mark_parts($mark) !== null) ? $mark : '';
}

/**
 * Reads pg_payment_iyzico_mark(). Pure.
 *
 * @param mixed $mark orders.transaction_id
 * @return array|null kind, key, basket_id; null for any other id
 */
function pg_payment_iyzico_mark_parts($mark)
{
    $mark = is_scalar($mark) ? (string) $mark : '';

    if (strlen($mark) > 50) {
        return null;
    }

    if (preg_match('/^iyzico-(card|bank)-([0-9]+)-([\x21-\x7E]*)$/D', $mark, $match) === 1) {
        return array('kind' => $match[1], 'key' => $match[2], 'basket_id' => $match[3]);
    }

    if (preg_match('/^iyzico-page-([\x21-\x7E]+)$/D', $mark, $match) === 1) {
        return array('kind' => 'page', 'key' => $match[1], 'basket_id' => '');
    }

    return null;
}

/**
 * The database side of an earlier payment, for the drivers' wrappers.
 *
 * @return array start(order, mark): the order takes the mark, false when
 *               another request gave it a payment since it was read;
 *               end(order id, mark): the order lets it go;
 *               close(conversation id or token, order id, unasked): its row can no
 *               longer be taken, $unasked closes only one iyzico was never
 *               asked to take; answers whether the row was changed
 */
function pg_payment_iyzico_wait()
{
    return array(
        'start' => function ($order, $mark) {
            return pg_payment_wait_change((int) pg_payment_iyzico_order_value($order, 'id'), pg_payment_iyzico_order_value($order, 'transaction_id'), $mark);
        },
        'end'   => function ($order_id, $mark) {
            return pg_payment_wait_change($order_id, $mark, '');
        },
        'close' => function ($key, $order_id, $unasked = false) {
            db_q("UPDATE iyzipay_3ds_state SET payment_id = 'closed' WHERE (conversation_id = ?) AND (order_id = ?) AND " . ($unasked ? '(payment_id IS NULL)' : "(COALESCE(payment_id, '') <> 'closed')"),
                array((string) $key, (string) (int) $order_id)) or output_error('Query failed.');

            return mysqli_affected_rows(db::$con) > 0;
        },
    );
}

/**
 * The row an order's payment was started with.
 *
 * @param string $key      conversation id or token
 * @param int    $order_id
 * @return array|null the iyzipay_3ds_state row with age (seconds since it was
 *                    written), null when there is none
 */
function pg_payment_iyzico_started_row($key, $order_id)
{
    $result = db_q('SELECT *, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age FROM iyzipay_3ds_state WHERE (conversation_id = ?) AND (order_id = ?) ORDER BY id DESC LIMIT 1',
        array((string) $key, (string) (int) $order_id)) or output_error(lang('3DS state select failed.'));
    $row = mysqli_fetch_assoc($result);

    return is_array($row) ? $row : null;
}

/**
 * What became of the payment an order still incomplete was sent away with.
 *
 * One taken for the order's total pays the order. One taken for another total
 * is given back in full. One that was refused, never finished or given back
 * is let go. One still open at iyzico cannot be withdrawn there: a payment
 * page is opened again for the same total, else the buyer is told until when
 * it is open. A 3-D Secure payment is only taken when the store asks for it
 * after the bank, so one that was never asked for is withdrawn by closing its
 * row. While iyzico does not say, nothing new may be charged.
 *
 * The question names only what the store kept: the conversation id or the
 * token. An answer counts for this order when the basket, the currency and
 * the amount are those the payment was started with; any other payment is
 * neither taken nor given back.
 *
 * @param array    $order    orders row (id, status, transaction_id)
 * @param int      $amount   hundredths the order totals now
 * @param array    $context  driver (the one about to be asked), state (what
 *                           the visit keeps of the earlier payment)
 * @param array    $settings pg_payment_iyzico_settings(true)
 * @param callable $row      reads the row (pg_payment_iyzico_started_row())
 * @param array    $wait     pg_payment_iyzico_wait()
 * @return array an answer: paid, redirect (the page is opened again), none
 *               (nothing of it is left: a new payment may start) or a failure
 */
function pg_payment_iyzico_earlier_with($order, $amount, $context, $settings, $row, $wait)
{
    $mark = pg_payment_iyzico_mark_parts(pg_payment_iyzico_order_value($order, 'transaction_id'));
    $order_id = (int) pg_payment_iyzico_order_value($order, 'id');

    if (($mark === null) || ($order_id <= 0) || (pg_payment_iyzico_order_value($order, 'status') !== 'incomplete')) {
        return array('success' => true, 'status' => 'none');
    }

    $settings = pg_payment_iyzico_order_settings($settings, $order);
    $context = is_array($context) ? $context : array();
    $state = (isset($context['state']) && is_array($context['state'])) ? $context['state'] : array();
    $row = call_user_func($row, $mark['key'], $order_id);

    // Nobody knows: the wait goes on, and the staff are told.
    $unclear = function ($message, $payment_id = '') use ($order, $mark, $state) {
        $answer = pg_payment_iyzico_unanswered($order, $payment_id, $mark['key'], $message, array());
        $answer['state'] = $state;

        return $answer;
    };

    // Nothing of it is left: its row can no longer be taken.
    $over = function ($log = array()) use ($mark, $order_id, $wait) {
        call_user_func($wait['close'], $mark['key'], $order_id);

        return array('success' => true, 'status' => 'none', 'log' => $log);
    };

    if (($settings['api_key'] === '') || ($settings['secret_key'] === '')) {
        return $unclear(pg_payment_no_keys_message());
    }

    $options = pg_payment_iyzico_options($settings);
    $asked = ($mark['kind'] === 'page')
        ? pg_payment_iyzico_ask_page($mark['key'], $settings, $options)
        : pg_payment_iyzico_ask_card($mark['key'], $settings, $options);

    if (!$asked['answered']) {
        return $unclear($asked['message']);
    }

    $payment = $asked['payment'];
    $age = ($row !== null) ? (int) $row['age'] : PHP_INT_MAX;
    $open_until = ($row !== null) ? time() - $age + pg_payment_iyzico_open_seconds() : 0;
    $open = $age < pg_payment_iyzico_open_seconds();

    if ($asked['result'] === 'SUCCESS') {
        if ($payment->getFraudStatus() === -1) {
            return $over();
        }

        return pg_payment_iyzico_earlier_taken($order, (int) $amount, $mark, $row, $payment, $settings, $options, $unclear, $over);
    }

    if ($asked['result'] === 'FAILURE') {
        return $over();
    }

    // From here on iyzico has not taken it: it is at the bank, not paid yet
    // or not known there.
    if ($mark['kind'] === 'page') {
        if (!$open) {
            return $over();
        }

        // A page takes one payment, so the same page is opened again rather
        // than a second one beside it.
        if ((($context['driver'] ?? '') === 'pay_with_iyzico') && ($asked['result'] === '')
            && isset($state['token'], $state['page_url']) && ((string) $state['token'] === $mark['key'])
            && ((int) $row['base_total_cents'] === (int) $amount) && ($age < 25 * 60)) {
            return array(
                'success'        => true,
                'status'         => 'redirect',
                'transaction_id' => pg_payment_iyzico_order_value($order, 'transaction_id'),
                'redirect_url'   => (string) $state['page_url'],
                'amount'         => (int) $amount,
                'state'          => $state,
            );
        }

        $answer = pg_payment_failure(lang(array(
            'string' => 'A payment for this order is still open on iyzico\'s page until {var:1}, so nothing new was charged. Finish it there, or try again after that time.',
            'vars'   => array(pg_short_time_text($open_until, 'time')))));
        $answer['state'] = $state;

        return $answer;
    }

    if ($mark['kind'] === 'bank') {
        // iyzico takes it only on the store's own request after the bank.
        // That was never sent: closed here, it never can be.
        if (($row !== null) && ($row['payment_id'] === null) && call_user_func($wait['close'], $mark['key'], $order_id, true)) {
            return $over();
        }

        if (($row !== null) && ($row['payment_id'] === 'closed')) {
            return $over();
        }

        // It was sent, and iyzico may still be at it for a while.
        return (!$open && ($asked['open'] || $asked['unknown'])) ? $over() : $unclear($asked['message']);
    }

    // A direct payment iyzico has no record of never arrived there, once the
    // request that carried it can no longer be under way.
    return (!$open && $asked['unknown']) ? $over() : $unclear($asked['message']);
}

/**
 * What iyzico says of an order's payment, with nothing closed or given back
 * (pg_payment_<key>_look() in driver.php). A payment that is over can still
 * have its row or its page open here: earlier() withdraws it.
 *
 * @param array    $order    orders row (id, status, transaction_id)
 * @param int      $amount   hundredths the order totals now
 * @param array    $settings pg_payment_iyzico_settings(true)
 * @param callable $row      reads the row (pg_payment_iyzico_started_row())
 * @return array an answer: paid, waiting, none, or a failure
 */
function pg_payment_iyzico_look_with($order, $amount, $settings, $row)
{
    $mark = pg_payment_iyzico_mark_parts(pg_payment_iyzico_order_value($order, 'transaction_id'));
    $order_id = (int) pg_payment_iyzico_order_value($order, 'id');

    if (($mark === null) || ($order_id <= 0) || (pg_payment_iyzico_order_value($order, 'status') !== 'incomplete')) {
        return array('success' => true, 'status' => 'none');
    }

    $settings = pg_payment_iyzico_order_settings($settings, $order);
    $row = call_user_func($row, $mark['key'], $order_id);
    $waiting = array('success' => true, 'status' => 'waiting');

    $unclear = function ($message, $payment_id = '') use ($order, $mark) {
        return pg_payment_iyzico_unanswered($order, $payment_id, $mark['key'], $message, array());
    };

    $over = function () {
        return array('success' => true, 'status' => 'none', 'raw' => array('withdraw' => true));
    };

    if (($settings['api_key'] === '') || ($settings['secret_key'] === '')) {
        return $unclear(pg_payment_no_keys_message());
    }

    $options = pg_payment_iyzico_options($settings);
    $asked = ($mark['kind'] === 'page')
        ? pg_payment_iyzico_ask_page($mark['key'], $settings, $options)
        : pg_payment_iyzico_ask_card($mark['key'], $settings, $options);

    if (!$asked['answered']) {
        return $unclear($asked['message']);
    }

    if ($asked['result'] === 'SUCCESS') {
        return ($asked['payment']->getFraudStatus() === -1)
            ? $over()
            : pg_payment_iyzico_earlier_taken($order, (int) $amount, $mark, $row, $asked['payment'], $settings, $options, $unclear, $over, true);
    }

    if ($asked['result'] === 'FAILURE') {
        return $over();
    }

    $open = ($row !== null) && ((int) $row['age'] < pg_payment_iyzico_open_seconds());

    if ($open) {
        return (($mark['kind'] === 'bank') && ($row['payment_id'] === 'closed')) ? $over() : $waiting;
    }

    if ($mark['kind'] === 'page') {
        return $over();
    }

    // iyzico takes a payment at the bank only on the store's own request.
    if (($mark['kind'] === 'bank') && ($row !== null) && (($row['payment_id'] === null) || ($row['payment_id'] === 'closed'))) {
        return $over();
    }

    return ($asked['unknown'] || (($mark['kind'] === 'bank') && $asked['open'])) ? $over() : $unclear($asked['message']);
}

/**
 * Whether an error code of iyzico says nothing of the payment asked about:
 * the request did not reach it (curl_<n>), the store's account was refused
 * (1000 to 1099) or iyzico failed itself (1, 2, 100001). Pure.
 *
 * @param mixed $status
 * @param mixed $error_code
 * @return bool
 */
function pg_payment_iyzico_says_nothing($status, $error_code)
{
    return ((string) $status === '')
        || (((string) $status !== 'success') && (pg_payment_iyzico_not_asked($error_code) || (preg_match('/^(1|2|10[0-9]{2}|100001)$/D', (string) $error_code) === 1)));
}

/**
 * What iyzico says of a card payment, by the store's conversation id: its
 * payment detail, and where that knows no such payment its report, which is
 * documented to search by it. Reading takes no money.
 *
 * @param string           $conversation_id
 * @param array            $settings
 * @param \Iyzipay\Options $options
 * @return array answered (bool), payment (the SDK's, or null), result
 *               (paymentStatus in capitals, '' when there is none), open
 *               (bool: at the bank), unknown (bool: iyzico has no record of
 *               it), message
 */
function pg_payment_iyzico_ask_card($conversation_id, $settings, $options)
{
    $answer = function ($changes) {
        return $changes + array('answered' => true, 'payment' => null, 'result' => '', 'open' => false, 'unknown' => false, 'message' => '');
    };

    $found = function ($payment) use ($answer) {
        $result = strtoupper(trim((string) $payment->getPaymentStatus()));

        return $answer(array('payment' => $payment, 'result' => $result, 'open' => in_array($result, array('INIT_THREEDS', 'CALLBACK_THREEDS'), true), 'message' => $result));
    };

    $detail = pg_payment_iyzico_detail('', $conversation_id, $settings, $options);

    if (($detail['payment'] !== null) || !$detail['answered']) {
        return $detail['answered'] ? $found($detail['payment']) : $answer(array('answered' => false, 'message' => $detail['message']));
    }

    $report = pg_payment_iyzico_report('', $conversation_id, $options);

    if (!$report['answered']) {
        return $answer(array('answered' => false, 'message' => $report['message']));
    }

    if ($report['payment'] !== null) {
        $detail = pg_payment_iyzico_detail((string) ($report['payment']->paymentId ?? ''), '', $settings, $options);

        return ($detail['payment'] !== null) ? $found($detail['payment']) : $answer(array('answered' => false, 'message' => $detail['message']));
    }

    // 5086 and 5087: no such payment of this store.
    return $answer(array(
        'unknown' => in_array($detail['code'], array('5086', '5087'), true) && ($report['listed'] || in_array($report['code'], array('5086', '5087'), true)),
        'message' => $detail['message'],
    ));
}

/**
 * What iyzico says of a payment on its own page, by the token the page was
 * opened with.
 *
 * @param string           $token
 * @param array            $settings
 * @param \Iyzipay\Options $options
 * @return array as pg_payment_iyzico_ask_card(); result is '' when the page
 *               was not paid
 */
function pg_payment_iyzico_ask_page($token, $settings, $options)
{
    $request = new \Iyzipay\Request\RetrievePayWithIyzicoRequest();
    $request->setLocale($settings['locale']);
    $request->setConversationId((string) pg_payment_iyzico_conversation_id());
    $request->setToken($token);

    $read = pg_payment_pay_with_iyzico_read(function () use ($request, $options) {
        return \Iyzipay\Model\PayWithIyzico::retrieve($request, $options);
    });

    $payment = $read['payment'];
    $answer = array('answered' => false, 'payment' => null, 'result' => '', 'open' => false, 'unknown' => false, 'message' => $read['message']);

    if (($payment === null) || pg_payment_iyzico_says_nothing($payment->getStatus(), $payment->getErrorCode())) {
        return array('message' => ($payment === null) ? $read['message'] : (string) $payment->getErrorMessage()) + $answer;
    }

    $result = ($payment->getStatus() === 'success') ? strtoupper(trim((string) $payment->getPaymentStatus())) : '';

    return array('answered' => true, 'payment' => $payment, 'result' => $result, 'message' => (string) $payment->getErrorMessage()) + $answer;
}

/**
 * iyzico's payment detail, by its payment id or the store's conversation id.
 *
 * @param string           $payment_id      '' to ask by the conversation id
 * @param string           $conversation_id
 * @param array            $settings
 * @param \Iyzipay\Options $options
 * @return array answered (bool), payment (the SDK's, null when iyzico names
 *               none), code, message
 */
function pg_payment_iyzico_detail($payment_id, $conversation_id, $settings, $options)
{
    $request = new \Iyzipay\Request\RetrievePaymentRequest();
    $request->setLocale($settings['locale']);
    $request->setConversationId((string) pg_payment_iyzico_conversation_id());

    if ($payment_id !== '') {
        $request->setPaymentId($payment_id);
    } else {
        $request->setPaymentConversationId($conversation_id);
    }

    try {
        $payment = \Iyzipay\Model\Payment::retrieve($request, $options);
    } catch (\TypeError $exception) {
        return array('answered' => false, 'payment' => null, 'code' => '', 'message' => pg_log_lang(array('string' => 'unreadable answer')));
    }

    return array(
        'answered' => !pg_payment_iyzico_says_nothing($payment->getStatus(), $payment->getErrorCode()),
        'payment'  => ($payment->getStatus() === 'success') ? $payment : null,
        'code'     => (string) $payment->getErrorCode(),
        'message'  => (string) $payment->getErrorMessage(),
    );
}

/**
 * A payment in iyzico's report, which also says what was given back of it.
 *
 * @param string           $payment_id      '' to ask by the conversation id
 * @param string           $conversation_id
 * @param \Iyzipay\Options $options
 * @return array answered (bool), listed (bool: the report was given), payment
 *               (object of the report: paymentId, paymentStatus,
 *               paymentRefundStatus, cancels; null when it lists none), code,
 *               message
 */
function pg_payment_iyzico_report($payment_id, $conversation_id, $options)
{
    // One of the two alone: the SDK puts each into the address with a "?".
    $request = new \Iyzipay\Request\ReportingPaymentDetailRequest();

    if ($payment_id !== '') {
        $request->setPaymentId($payment_id);
    } else {
        $request->setPaymentConversationId($conversation_id);
    }

    try {
        $report = \Iyzipay\Model\ReportingPaymentDetail::create($request, $options);
    } catch (\TypeError $exception) {
        return array('answered' => false, 'listed' => false, 'payment' => null, 'code' => '', 'message' => pg_log_lang(array('string' => 'unreadable answer')));
    }

    $listed = ($report->getStatus() === 'success');
    $payment = null;

    foreach (($listed && is_array($report->getPayments())) ? $report->getPayments() : array() as $line) {
        $own = is_object($line) && (($payment_id !== '')
            ? ((string) ($line->paymentId ?? '') === $payment_id)
            : (((string) ($line->paymentConversationId ?? '') === $conversation_id) && ((string) ($line->paymentId ?? '') !== '')));

        // 1 is a payment that was taken.
        if ($own && (($payment === null) || ((int) ($line->paymentStatus ?? 0) === 1))) {
            $payment = $line;
        }
    }

    return array(
        'answered' => !pg_payment_iyzico_says_nothing($report->getStatus(), $report->getErrorCode()),
        'listed'   => $listed,
        'payment'  => $payment,
        'code'     => (string) $report->getErrorCode(),
        'message'  => (string) $report->getErrorMessage(),
    );
}

/**
 * Settles an earlier payment iyzico took: it pays the order, or is given back.
 *
 * @param array            $order
 * @param int              $amount   hundredths the order totals now
 * @param array            $mark     pg_payment_iyzico_mark_parts()
 * @param array|null       $row      pg_payment_iyzico_started_row()
 * @param object           $payment  the SDK's payment
 * @param array            $settings the order's own
 * @param \Iyzipay\Options $options
 * @param callable         $unclear  the answer while nobody knows
 * @param callable         $over     the answer once nothing of it is left
 * @param bool             $look     only read: one that would be given back
 *                                   answers waiting
 * @return array an answer: paid, none or a failure
 */
function pg_payment_iyzico_earlier_taken($order, $amount, $mark, $row, $payment, $settings, $options, $unclear, $over, $look = false)
{
    $order_id = (int) pg_payment_iyzico_order_value($order, 'id');
    $payment_id = (string) $payment->getPaymentId();
    $paid = (int) round((float) $payment->getPaidPrice() * 100);
    $installment = (int) $payment->getInstallment();
    $currency = pg_order_currency_code($payment->getCurrency());

    // Without the row the payment can only be known by the total of now.
    $base = ($row !== null) ? (int) $row['base_total_cents'] : $amount;
    $started = $base + (($row !== null) ? (int) $row['installment_charge_cents'] : 0);

    if ($mark['kind'] === 'page') {
        $token = (string) $payment->getToken();
        $own = (($token === '') || ($token === $mark['key']))
            && ($currency === $settings['currency'])
            && (($paid === $base) || (($installment > 1) && ($paid > $base)));
        $started = $paid;
    } else {
        $expected = $started;
        $tolerance = 0;
        $charged_in = $settings['currency'];

        if (($settings['protected_currency'] !== '') && ($currency === $settings['protected_currency']) && ((float) $settings['protected_rate'] > 0)) {
            // Converted at the rate of that moment, so today's may be 1% off.
            $charged_in = $settings['protected_currency'];
            $expected = (int) round(($started / 100.0) * $settings['protected_rate'] * 100);
            $tolerance = (int) ceil($expected * 0.01);
        }

        $own = ((string) $payment->getBasketId() === $mark['basket_id'])
            && ($currency === $charged_in)
            && (abs($paid - $expected) <= $tolerance);
    }

    if (!$own || ($payment_id === '') || ($base <= 0)) {
        return $unclear(pg_log_lang(array(
            'string' => 'iyzico names payment {var:1} of {var:2} {var:3}, which is not what the order was sent away with.',
            'vars'   => array(($payment_id !== '') ? $payment_id : '-', pg_payment_decimal($paid), $currency))), $payment_id);
    }

    // A payment that was given back stays SUCCESS in its detail; the report
    // knows what the store did in iyzico's panel.
    $report = pg_payment_iyzico_report($payment_id, '', $options);

    if (!$report['answered']) {
        return $unclear($report['message'], $payment_id);
    }

    $given_back = ($report['payment'] !== null)
        && (!empty($report['payment']->cancels) || in_array((string) ($report['payment']->paymentRefundStatus ?? ''), array('PARTIALLY_REFUNDED', 'TOTALLY_REFUNDED'), true));

    if ($given_back) {
        return $over(array(pg_log_lang(array('string' => 'The earlier payment {var:1} of order #{var:2} was already given back at iyzico, so the order is paid anew.', 'vars' => array($payment_id, $order_id)))));
    }

    if ($base !== $amount) {
        return $look ? array('success' => true, 'status' => 'waiting') : pg_payment_iyzico_earlier_give_back($order, $amount, $mark, $payment_id, $paid, $settings, $options, $unclear, $over);
    }

    $log = array(pg_log_lang(array('string' => 'Order #{var:1} was already paid by payment {var:2}, whose result had not reached the store: it was not charged again.', 'vars' => array($order_id, $payment_id))));

    if ($payment->getFraudStatus() === 0) {
        $log[] = pg_log_lang(array('string' => 'iyzico holds payment {var:1} for a fraud review.', 'vars' => array($payment_id)));
    }

    $card = ($mark['kind'] === 'page') ? array() : array(
        'card_brand' => (string) $payment->getCardAssociation(),
        'card_last4' => (string) $payment->getLastFourDigits(),
        'card_ref'   => pg_payment_iyzico_card_ref($payment->getCardUserKey(), $payment->getCardToken()),
    );

    return array(
        'success'        => true,
        'status'         => 'paid',
        'transaction_id' => $payment_id,
        'amount'         => $started,
        'installments'   => ($installment > 1) ? $installment : 1,
        'log'            => $log,
    ) + $card + pg_payment_iyzico_fee($payment, $currency, $settings['currency'], $started, $paid);
}

/**
 * Gives back an earlier payment taken for another total than the order has
 * now: cancelled while iyzico still can (the same day), else refunded whole.
 *
 * @param array            $order
 * @param int              $amount     hundredths the order totals now
 * @param array            $mark
 * @param string           $payment_id
 * @param int              $paid       hundredths iyzico took, in the payment's
 *                                     own currency, which a refund is read in
 * @param array            $settings
 * @param \Iyzipay\Options $options
 * @param callable         $unclear
 * @param callable         $over
 * @return array an answer: none once it was given back, else a failure told
 *               to the staff
 */
function pg_payment_iyzico_earlier_give_back($order, $amount, $mark, $payment_id, $paid, $settings, $options, $unclear, $over)
{
    $order_id = (int) pg_payment_iyzico_order_value($order, 'id');
    $log = array(pg_log_lang(array(
        'string' => 'The earlier payment {var:1} of order #{var:2} was taken for another total than the order has now ({var:3}): it is given back before a new one is taken.',
        'vars'   => array($payment_id, $order_id, pg_payment_decimal($amount)))));
    $void = pg_payment_iyzico_void($options, $payment_id, pg_payment_iyzico_conversation_id(), 'The order total changed before the payment was known');

    if ($void['cancelled']) {
        return $over(array_merge($log, $void['log']));
    }

    // A cancel nobody answered may have been made: a refund beside it could
    // give the money back twice.
    $refund = $void['refused']
        ? pg_payment_iyzico_refund_with(array('transaction_id' => $payment_id), $paid, $settings)
        : array('success' => false, 'raw' => array());

    if ($refund['success']) {
        $log[] = pg_log_lang(array('string' => 'The earlier payment {var:1} of order #{var:2} was refunded in full.', 'vars' => array($payment_id, $order_id)));

        return $over($log);
    }

    $answer = $unclear('', $payment_id);
    $answer['error'] = lang('An earlier payment for this order was taken for another total and could not be given back automatically, so nothing new was charged. Please contact the store before you pay again.');
    $answer['log'] = array_merge($log, $void['log'], array(pg_log_lang(array(
        'string' => 'The earlier payment {var:1} of order #{var:2} could not be given back. MANUAL REFUND REQUIRED: refund it in the iyzico panel; the customer can pay the order after that. {var:3}',
        'vars'   => array($payment_id, $order_id, (string) ($refund['raw']['message'] ?? ''))))));

    return $answer;
}

/* ---------------------------------------------------------------------------
   Refund and cancel (both drivers)
   --------------------------------------------------------------------------- */

/**
 * Cancels a payment iyzico took for a total the order no longer has.
 *
 * @param \Iyzipay\Options $options
 * @param string           $payment_id
 * @param mixed            $conversation_id
 * @param string           $reason a short English reason for iyzico, a language
 *                                  shard key the log line translates
 * @return array cancelled (bool: iyzico said so), refused (bool: iyzico said
 *               no, or was never reached; false when nobody knows), log (lines for the activity
 *               log; a cancel that failed says MANUAL REFUND REQUIRED)
 */
function pg_payment_iyzico_void($options, $payment_id, $conversation_id, $reason)
{
    $payment_id = (string) $payment_id;
    $reason = (string) $reason;

    // The reason goes to iyzico in English and to the log in the software
    // language; each caller's reason is a key of the language shards.
    $logged_reason = pg_log_lang(array('string' => $reason));

    if ($payment_id === '') {
        return array('cancelled' => false, 'refused' => true, 'log' => array(pg_log_lang(array('string' => 'iyzico payment could not be cancelled because the payment id is empty ({var:1}).', 'vars' => array($logged_reason)))));
    }

    try {
        $request = new \Iyzipay\Request\CreateCancelRequest();
        $request->setLocale(\Iyzipay\Model\Locale::TR);
        $request->setConversationId((string) $conversation_id);
        $request->setPaymentId($payment_id);
        $request->setIp(pg_payment_iyzico_request_ip());
        $request->setDescription(mb_substr($reason, 0, 240));

        $cancel = \Iyzipay\Model\Cancel::create($request, $options);

        if ($cancel->getStatus() == 'success') {
            return array('cancelled' => true, 'refused' => false, 'log' => array(pg_log_lang(array('string' => 'iyzico payment {var:1} was cancelled: {var:2}.', 'vars' => array($payment_id, $logged_reason)))));
        }

        $error_message = (string) $cancel->getErrorMessage();

        return array('cancelled' => false, 'refused' => !pg_payment_iyzico_answer_lost($cancel->getStatus(), $cancel->getErrorCode()), 'log' => array(pg_log_lang(array(
            'string' => 'iyzico payment {var:1} could not be cancelled ({var:2}). MANUAL REFUND REQUIRED. Gateway message: {var:3}',
            'vars'   => array($payment_id, $logged_reason, ($error_message !== '') ? $error_message : pg_log_lang(array('string' => '(no message)'))),
        ))));
    } catch (\Throwable $exception) {
        return array('cancelled' => false, 'refused' => false, 'log' => array(pg_log_lang(array('string' => 'iyzico payment {var:1} could not be cancelled ({var:2}). MANUAL REFUND REQUIRED. {var:3}', 'vars' => array($payment_id, $logged_reason, $exception->getMessage())))));
    }
}

/**
 * What the visitor reads after a payment for another total was cancelled, or
 * could not be: the money is then still taken until the store refunds it.
 *
 * @param bool $cancelled pg_payment_iyzico_void()
 * @return string
 */
function pg_payment_iyzico_void_sentence($cancelled)
{
    return $cancelled
        ? lang('The order total changed while the payment was being verified. The payment was cancelled. Please review your order and try again.')
        : lang('The order total changed while the payment was being verified, and the payment could not be undone automatically. The store will refund it. Please review your order before paying again.');
}

/**
 * Gives back part or all of a payment (iyzico's amount-based refund).
 *
 * @param array $order    orders row (transaction_id)
 * @param int   $amount   hundredths to give back
 * @param array $settings pg_payment_iyzico_settings()
 * @return array an answer: refunded, with iyzico's id of the refund
 *               (pg_payment_iyzico_refund_answer())
 */
function pg_payment_iyzico_refund_with($order, $amount, $settings)
{
    pg_payment_iyzico_sdk();

    // The refund's own name: iyzico takes no idempotency key, but it lists the
    // refund under this one (pg_payment_iyzico_refund_result_with()).
    $key = pg_payment_refund_key($order);
    $request = new \Iyzipay\Request\AmountBaseRefundRequest();
    $request->setLocale(\Iyzipay\Model\Locale::TR);
    $request->setConversationId(($key !== '') ? $key : (string) pg_payment_iyzico_conversation_id());
    $request->setPaymentId(pg_payment_iyzico_order_value($order, 'transaction_id'));
    $request->setPrice(pg_payment_decimal($amount));
    $request->setIp(pg_payment_iyzico_request_ip());

    try {
        $result = \Iyzipay\Model\AmountBaseRefund::create($request, pg_payment_iyzico_options($settings));
    } catch (\TypeError $exception) {
        // The SDK's mapper takes only a decoded JSON object: a body that is
        // not iyzico's JSON (a gateway's 502 page, nothing at all) fails
        // there, after the request went out. raw.exception marks raw.message
        // as PHP's text, kept for the log and not shown as iyzico's words.
        $answer = pg_payment_iyzico_refund_answer($amount, false, '', '', $exception->getMessage(), '');
        $answer['raw']['exception'] = get_class($exception);

        return $answer;
    }

    $status = (string) $result->getStatus();

    return pg_payment_iyzico_refund_answer(
        $amount,
        true,
        $status,
        (string) $result->getErrorCode(),
        (string) $result->getErrorMessage(),
        ($status === 'success') ? (string) $result->getPaymentId() : ''
    );
}

/**
 * Whether a payment id is another service's: iyzico's are digits only. An
 * empty one names no payment at all and is not another's. Pure.
 *
 * @param mixed $payment_id orders.transaction_id
 * @return bool
 */
function pg_payment_iyzico_foreign_payment($payment_id)
{
    $payment_id = trim((string) $payment_id);

    return ($payment_id !== '') && (preg_match('/^[0-9]+$/', $payment_id) !== 1);
}

/**
 * The card driver's refund, sent only when iyzico says the payment was taken
 * in the currency the order's amounts are in. iyzico's amount-based refund
 * names no currency: it reads its price in the payment's own, so 20.00 TRY
 * of a card charged in USD (the protected currency) would give back 20.00
 * USD. The order does not keep the currency its card was charged in, and
 * neither the protected currency's switch nor the base currency has to be
 * what it was on that day, so iyzico is asked before every refund.
 *
 * A payment taken in another currency, and one whose currency iyzico does
 * not tell, is refused with nothing sent: the operator refunds in the iyzico
 * panel and records it on the order's return request as a refund made
 * another way (view_return.php), since the order screen has nothing to
 * record it with. The question moves no money, so the refusal is never
 * unclear.
 *
 * Pay With Iyzico does not come here: its payments are always taken in the
 * currency of the order's amounts.
 *
 * @param array $order    orders row (transaction_id, charged_currency; id,
 *                        status and order_date for an order a move of the
 *                        base currency has not reached)
 * @param int   $amount   hundredths to give back, in the order's currency
 * @param array $settings pg_payment_iyzico_settings()
 * @return array an answer (pg_payment_iyzico_refund_with()), or a refusal
 */
function pg_payment_iyzico_card_refund_with($order, $amount, $settings)
{
    $payment_id = trim((string) pg_payment_iyzico_order_value($order, 'transaction_id'));

    if (pg_payment_iyzico_foreign_payment($payment_id)) {
        return pg_payment_not_own_failure('iyzico', $payment_id);
    }

    // The order's own currency: its amounts are kept in it (order_currency.php).
    $currency = pg_order_amount_currency(is_array($order) ? $order : array(), isset($settings['currency']) ? $settings['currency'] : '');
    $taken = pg_payment_iyzico_payment_currency(pg_payment_iyzico_order_value($order, 'transaction_id'), $settings);

    if (($taken['currency'] === '') || ($currency === '')) {
        // An exception's text is PHP's, for the log alone.
        $words = isset($taken['raw']['exception']) ? '' : (string) ($taken['raw']['message'] ?? '');

        return pg_payment_failure(lang(array(
            'string' => 'iyzico did not say which currency this payment was taken in ({var:1}), so no refund was sent. Try again later. If it stays so, refund it in the iyzico panel, then record it on the order\'s return request with "Record a refund made another way"; the order screen has no place to record it.',
            'vars'   => array(($words !== '') ? $words : lang('no answer')))), $taken['raw']);
    }

    if ($taken['currency'] !== $currency) {
        return pg_payment_failure(lang(array(
            'string' => 'Card payments are taken in the protected currency ({var:1}), so this refund cannot be sent from here. Refund it in the iyzico panel, then record it on the order\'s return request with "Record a refund made another way"; the order screen has no place to record it.',
            'vars'   => array($taken['currency']))));
    }

    return pg_payment_iyzico_refund_with($order, $amount, $settings);
}

/**
 * The currency iyzico took a payment in, from its payment detail. Asked by
 * iyzico's payment id as the order keeps it; reading takes no money.
 *
 * @param mixed $payment_id orders.transaction_id
 * @param array $settings   pg_payment_iyzico_settings()
 * @return array currency (upper-case code, '' when iyzico does not tell it
 *               or answers about another payment), raw (message, code or
 *               exception of an answer without one, for pg_payment_failure())
 */
function pg_payment_iyzico_payment_currency($payment_id, $settings)
{
    $payment_id = trim((string) $payment_id);

    if ($payment_id === '') {
        return array('currency' => '', 'raw' => array());
    }

    // Whatever fails here fails before the refund is sent. Left to
    // pg_payment_call(), an exception would read as a refund that may have
    // gone out; the SDK's mapper adds a TypeError on a body that is not JSON.
    try {
        pg_payment_iyzico_sdk();

        $request = new \Iyzipay\Request\RetrievePaymentRequest();
        $request->setLocale(\Iyzipay\Model\Locale::TR);
        $request->setConversationId((string) pg_payment_iyzico_conversation_id());
        $request->setPaymentId($payment_id);

        $payment = \Iyzipay\Model\Payment::retrieve($request, pg_payment_iyzico_options($settings));
    } catch (\Throwable $exception) {
        return array('currency' => '', 'raw' => array('message' => $exception->getMessage(), 'exception' => get_class($exception)));
    }

    $answered_id = trim((string) $payment->getPaymentId());
    $currency = ((string) $payment->getStatus() === 'success') && (($answered_id === '') || ($answered_id === $payment_id))
        ? pg_order_currency_code($payment->getCurrency())
        : '';

    return array(
        'currency' => $currency,
        'raw'      => ($currency === '') ? array('message' => (string) $payment->getErrorMessage(), 'code' => (string) $payment->getErrorCode()) : array(),
    );
}

/**
 * The cURL error numbers raised before a request leaves the server: the
 * protocol or URL is refused, the proxy or host name does not resolve, no
 * connection is made, or the TLS session is never set up (handshake, engine,
 * client certificate, cipher, the peer's certificate, the CA bundle, a pinned
 * key, the certificate status). A timeout (28), an empty reply (52) and a
 * send or receive error (55, 56) are not in it: the request may have gone out.
 *
 * @return int[]
 */
function pg_payment_iyzico_curl_unsent_codes()
{
    return array(1, 2, 3, 5, 6, 7, 35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 83, 90, 91);
}

/**
 * Reads iyzico's answer to a refund. A refusal is iyzico saying no: a status
 * other than success with iyzico's own error code, or the body the SDK's cURL
 * client (Iyzipay\Curl::exec()) makes of a failure before the request left
 * (errorCode curl_<n> with n in pg_payment_iyzico_curl_unsent_codes()). The
 * rest is unclear - the money may have gone back - and must not reopen the
 * refund for a second try: any other curl_<n> body (a timeout, an empty
 * reply, a dropped connection), a body with no status, a body that is not
 * iyzico's JSON ($readable false).
 *
 * @param int    $amount        hundredths asked back
 * @param bool   $readable      the body was iyzico's JSON
 * @param string $status        iyzico's status, '' when the body had none
 * @param string $error_code    iyzico's errorCode
 * @param string $error_message iyzico's errorMessage, or what failed to read the body
 * @param string $refund_id     iyzico's id of the refund (on success)
 * @return array an answer for pg_payment_answer()
 */
function pg_payment_iyzico_refund_answer($amount, $readable, $status, $error_code, $error_message, $refund_id)
{
    $status = (string) $status;
    $error_code = (string) $error_code;
    $error_message = (string) $error_message;
    $raw = array('message' => $error_message, 'code' => $error_code);

    if (!$readable) {
        return array(
            'success' => false,
            'unclear' => true,
            'error'   => lang('The payment service gave an answer that cannot be read. Check the payment on the service\'s own screen before trying again.'),
            'raw'     => $raw,
        );
    }

    if ($status === 'success') {
        return array(
            'success'          => true,
            'status'           => 'refunded',
            'amount'           => (int) $amount,
            'refund_reference' => (string) $refund_id,
        );
    }

    $curl_errno = preg_match('/^curl_(\d{1,4})$/', $error_code, $match) ? (int) $match[1] : 0;

    if (in_array($curl_errno, pg_payment_iyzico_curl_unsent_codes(), true)) {
        // cURL stopped before the request reached iyzico (no address, no
        // connection, no TLS session): nothing was sent, so the refund can
        // be tried again once the server is fixed.
        return array('success' => false, 'error' => $error_message, 'raw' => $raw);
    }

    if (($status === '') || (strpos($error_code, 'curl_') === 0)) {
        return array(
            'success' => false,
            'unclear' => true,
            'error'   => lang(array(
                'string' => 'No clear answer came from the payment service ({var:1}). Check the payment on the service\'s own screen before trying again.',
                'vars'   => array(($error_message !== '') ? $error_message : lang('no answer')))),
            'raw'     => $raw,
        );
    }

    return array('success' => false, 'error' => $error_message, 'raw' => $raw);
}

/**
 * What became of a refund whose answer was lost, from iyzico's report of the
 * payment: its refunds, line by line, and what was given back on the day of
 * the payment (cancels), each under the conversation id it was sent with.
 *
 * @param array $order    orders row (transaction_id)
 * @param array $sent     key, amount, at
 * @param array $settings pg_payment_iyzico_settings()
 * @return array an answer (pg_payment_refund_found())
 */
function pg_payment_iyzico_refund_result_with($order, $sent, $settings)
{
    $payment_id = trim((string) pg_payment_iyzico_order_value($order, 'transaction_id'));

    if (($payment_id === '') || pg_payment_iyzico_foreign_payment($payment_id)) {
        return pg_payment_refund_unknown('not an iyzico payment: ' . $payment_id);
    }

    // The SDK's mapper throws a TypeError on a body that is not JSON.
    try {
        pg_payment_iyzico_sdk();

        // The payment id alone: the SDK joins a second value to the address
        // with another question mark.
        $request = new \Iyzipay\Request\ReportingPaymentDetailRequest();
        $request->setPaymentId($payment_id);

        $report = \Iyzipay\Model\ReportingPaymentDetail::create($request, pg_payment_iyzico_options($settings));
        $payments = json_decode((string) json_encode($report->getPayments()), true);
    } catch (\Throwable $exception) {
        return pg_payment_refund_unknown($exception->getMessage());
    }

    $payment = null;

    foreach (is_array($payments) ? $payments : array() as $row) {
        if (is_array($row) && ((string) ($row['paymentId'] ?? '') === $payment_id)) {
            $payment = $row;
        }
    }

    if (((string) $report->getStatus() !== 'success') || ($payment === null)) {
        return pg_payment_refund_unknown((string) $report->getErrorMessage());
    }

    $refunds = array();
    $add = function ($rows, $key, $id) use (&$refunds) {
        foreach (is_array($rows) ? $rows : array() as $row) {
            $refunds[] = array(
                'key'       => is_scalar($row[$key] ?? null) ? (string) $row[$key] : '',
                'amount'    => pg_payment_hundredths($row['refundPrice'] ?? null),
                // 1 is a refund that was made; no other value is documented.
                'state'     => ((string) ($row['refundStatus'] ?? '') === '1') ? 'refunded' : '',
                'reference' => is_scalar($row[$id] ?? null) ? (string) $row[$id] : '',
                'at'        => null,
            );
        }
    };
    $add($payment['cancels'] ?? null, 'cancelConversationId', 'refundId');

    foreach (is_array($payment['itemTransactions'] ?? null) ? $payment['itemTransactions'] : array() as $line) {
        $add($line['refunds'] ?? null, 'refundConversationId', 'refundTxId');
    }

    return pg_payment_refund_found($sent, $refunds);
}

/**
 * Voids a payment that has not settled (iyzico's cancel), with the order's
 * cancellation reason as the description.
 *
 * @param array  $order          orders row (id, cancellation_reason)
 * @param string $transaction_id
 * @param array  $settings       pg_payment_iyzico_settings()
 * @return array an answer: cancelled, with iyzico's id as the reference
 */
function pg_payment_iyzico_cancel_with($order, $transaction_id, $settings)
{
    if (pg_payment_iyzico_foreign_payment($transaction_id)) {
        return pg_payment_not_own_failure('iyzico', trim((string) $transaction_id));
    }

    pg_payment_iyzico_sdk();

    $reason = trim((string) pg_payment_iyzico_order_value($order, 'cancellation_reason'));

    $request = new \Iyzipay\Request\CreateCancelRequest();
    $request->setLocale(\Iyzipay\Model\Locale::TR);
    // The void's own name, by which iyzico's report lists it.
    $key = pg_payment_refund_key($order);
    $request->setConversationId(($key !== '') ? $key : (string) pg_payment_iyzico_order_value($order, 'id') . '-' . time());
    $request->setPaymentId((string) $transaction_id);
    $request->setIp(pg_payment_iyzico_request_ip());

    if ($reason !== '') {
        $request->setDescription(mb_substr($reason, 0, 240));
    }

    // A body that is not iyzico's JSON fails in the SDK's mapper, after the
    // request went out.
    try {
        $cancel = \Iyzipay\Model\Cancel::create($request, pg_payment_iyzico_options($settings));
    } catch (\TypeError $exception) {
        return pg_payment_unclear(lang('The payment service gave an answer that cannot be read. Check the payment on the service\'s own screen before trying again.'), array('message' => $exception->getMessage(), 'exception' => get_class($exception)));
    }

    if ($cancel->getStatus() != 'success') {
        $message = (string) $cancel->getErrorMessage();
        $read = pg_payment_iyzico_refund_answer(0, true, (string) $cancel->getStatus(), (string) $cancel->getErrorCode(), $message, '');

        return !empty($read['unclear']) ? pg_payment_unclear($message, array('message' => $message)) : pg_payment_failure($message, array('message' => $message));
    }

    $reference = (string) $cancel->getPaymentId();

    return array(
        'success'          => true,
        'status'           => 'cancelled',
        'refund_reference' => ($reference !== '') ? $reference : (string) $transaction_id,
    );
}

/* ---------------------------------------------------------------------------
   Stored-card renewals (store-run subscriptions)
   --------------------------------------------------------------------------- */

/**
 * The card driver's capabilities. Renewals are charged from the stored card
 * without 3-D Secure, which iyzico allows only for a merchant it has
 * approved for it, so the driver runs subscriptions only while the store
 * says it has that approval.
 *
 * @param bool $renewals the stored-card renewals setting is on
 * @return array
 */
function pg_payment_iyzico_capabilities_with($renewals)
{
    $capabilities = array('installments', 'partial_refund', 'threeds', 'order_currency');

    if ($renewals) {
        $capabilities['recurring'] = 'store';
    }

    return $capabilities;
}

/**
 * Whether the store says iyzico allows its stored-card renewals.
 *
 * @return bool
 */
function pg_payment_iyzico_stored_card_renewals()
{
    return pg_payment_setting('iyzico', 'stored_card_renewals') === '1';
}

/**
 * The stored card as one card_ref: iyzico names a stored card by the card
 * user key (the customer's card wallet) and the card token, and needs both
 * to charge or delete it.
 *
 * @param mixed $card_user_key
 * @param mixed $card_token
 * @return string "<card user key>|<card token>", '' when either is missing
 *                or the pair would not fit pg_payment_answer()'s card_ref
 */
function pg_payment_iyzico_card_ref($card_user_key, $card_token)
{
    $card_user_key = is_scalar($card_user_key) ? trim((string) $card_user_key) : '';
    $card_token = is_scalar($card_token) ? trim((string) $card_token) : '';
    $pattern = '/^[\x21-\x7B\x7D\x7E]+$/';

    if ((preg_match($pattern, $card_user_key) !== 1) || (preg_match($pattern, $card_token) !== 1)) {
        return '';
    }

    $card_ref = $card_user_key . '|' . $card_token;

    return (strlen($card_ref) <= 150) ? $card_ref : '';
}

/**
 * The card user key and card token of a card_ref.
 *
 * @param mixed $card_ref
 * @return array|null array(card user key, card token), null when it is not one
 */
function pg_payment_iyzico_card_ref_parts($card_ref)
{
    $parts = explode('|', is_scalar($card_ref) ? (string) $card_ref : '', 2);

    if ((count($parts) !== 2) || (pg_payment_iyzico_card_ref($parts[0], $parts[1]) !== (string) $card_ref)) {
        return null;
    }

    return $parts;
}

/**
 * Whether iyzico refused the site's keys rather than the request signed with
 * them: its error codes 1000 to 1009 are the authentication group (an invalid
 * signature, API details not found, which is also what keys of the sandbox
 * get at the live address and the other way round, no such merchant, a
 * missing key). A bank's codes have five digits. Pure.
 *
 * @param mixed $error_code iyzico's errorCode
 * @return array raw.keys for the answer: 'refused'; empty when not
 */
function pg_payment_iyzico_keys_raw($error_code)
{
    return (preg_match('/^100\d$/D', is_scalar($error_code) ? (string) $error_code : '') === 1) ? array('keys' => 'refused') : array();
}

/**
 * Whether iyzico says that the merchant account of the site's keys does not
 * have the card wallet a card is kept in: 3005, cardUserKey not found. The
 * wallet is another merchant account's or was deleted, and only a card
 * entered again helps. 3006, a card missing from a wallet iyzico knows, is a
 * card taken away. Pure.
 *
 * @param mixed $error_code iyzico's errorCode
 * @return array raw.account for the answer: 'other'; empty when not
 */
function pg_payment_iyzico_account_raw($error_code)
{
    return ((is_scalar($error_code) ? (string) $error_code : '') === '3005') ? array('account' => 'other') : array();
}

/**
 * Reads iyzico's answer to a request that moves no money back: success, a
 * refusal in iyzico's words, or unclear when the body is not iyzico's or
 * cURL lost the request after it may have gone out
 * (pg_payment_iyzico_curl_unsent_codes() are the failures before it left).
 *
 * @param string $status        iyzico's status, '' when the body had none
 * @param string $error_code
 * @param string $error_message
 * @return array|null null on success, else an answer for pg_payment_answer()
 */
function pg_payment_iyzico_refusal($status, $error_code, $error_message)
{
    $status = (string) $status;
    $error_code = (string) $error_code;
    $error_message = (string) $error_message;

    if ($status === 'success') {
        return null;
    }

    $raw = array('message' => $error_message, 'code' => $error_code) + pg_payment_iyzico_keys_raw($error_code) + pg_payment_iyzico_account_raw($error_code);
    $curl_errno = preg_match('/^curl_(\d{1,4})$/', $error_code, $match) ? (int) $match[1] : 0;

    if (($curl_errno === 0) && ($status !== '')) {
        return array(
            'success' => false,
            'error'   => ($error_message !== '') ? $error_message : lang('The payment was not accepted.'),
            'raw'     => $raw,
        );
    }

    if (in_array($curl_errno, pg_payment_iyzico_curl_unsent_codes(), true)) {
        return array('success' => false, 'error' => lang('The payment service could not be reached.'), 'raw' => $raw);
    }

    return array(
        'success' => false,
        'unclear' => true,
        'error'   => lang(array(
            'string' => 'No clear answer came from the payment service ({var:1}). Check the payment on the service\'s own screen before trying again.',
            'vars'   => array(($error_message !== '') ? $error_message : lang('no answer')))),
        'raw'     => $raw,
    );
}

/**
 * The card user key iyzico knows a customer by, from the card of their latest
 * iyzico subscription. Only for a signed-in customer's own account: an e-mail
 * address alone never leads to somebody's card wallet.
 *
 * @param int $user_id
 * @return string '' when the store has none
 */
function pg_payment_iyzico_known_user_key($user_id)
{
    if (((int) $user_id <= 0) || !pg_subscriptions_ready()) {
        return '';
    }

    $stored = db_values("SELECT card_ref FROM subscriptions WHERE (user_id = '" . (int) $user_id . "') AND (driver = 'iyzico') AND (card_ref != '') ORDER BY id DESC LIMIT 5");

    foreach (is_array($stored) ? $stored : array() as $sealed) {
        $card = pg_payment_iyzico_card_ref_parts(pg_subscription_card_ref_open($sealed));

        if ($card !== null) {
            return $card[0];
        }
    }

    return '';
}

/**
 * A text of iyzico's without the typed card number, also when it is written
 * in groups: what it says goes to the visitor and into the log. Pure.
 *
 * @param mixed  $text
 * @param string $card_number as the visitor typed it
 * @return string
 */
function pg_payment_iyzico_without_card($text, $card_number)
{
    $text = is_scalar($text) ? trim((string) $text) : '';
    $digits = preg_replace('/[^0-9]/', '', (string) $card_number);

    if ($digits === '') {
        return $text;
    }

    return (string) preg_replace('/' . implode('[^0-9]*', str_split($digits)) . '/', '****', $text);
}

/**
 * Stores the typed card at iyzico without a payment, for the renewals of an
 * order that charges nothing today. A customer iyzico knows gets the card in
 * their own wallet; when iyzico no longer knows them (error 3005: removed, or
 * the key of the other mode) they start anew with their e-mail address.
 *
 * Nothing is charged, so no failure is unclear: at worst iyzico keeps a card
 * the store has no token of.
 *
 * @param array    $order    orders row (billing_*, user_id)
 * @param array    $payment  card_number, expiration_month, expiration_year
 * @param array    $settings pg_payment_iyzico_settings()
 * @param callable $known    the customer's card user key by user id
 *                           (pg_payment_iyzico_known_user_key())
 * @return array an answer: saved with card_ref, or a failure with iyzico's reason
 */
function pg_payment_iyzico_save_card_with($order, $payment, $settings, $known)
{
    pg_payment_iyzico_sdk();

    $payment = is_array($payment) ? $payment : array();
    $card_number = isset($payment['card_number']) ? (string) $payment['card_number'] : '';
    $user_key = (string) call_user_func($known, (int) pg_payment_iyzico_order_value($order, 'user_id'));

    $card = new \Iyzipay\Model\CardInformation();
    $card->setCardHolderName(trim(pg_payment_iyzico_order_value($order, 'billing_first_name') . ' ' . pg_payment_iyzico_order_value($order, 'billing_last_name')));
    $card->setCardNumber($card_number);
    $card->setExpireMonth(isset($payment['expiration_month']) ? $payment['expiration_month'] : '');
    $card->setExpireYear(isset($payment['expiration_year']) ? $payment['expiration_year'] : '');

    // iyzico takes either the key of a customer it knows or the e-mail
    // address of a new one.
    $store = function ($user_key) use ($order, $card, $settings) {
        $request = new \Iyzipay\Request\CreateCardRequest();
        $request->setLocale($settings['locale']);
        $request->setConversationId((string) pg_payment_iyzico_conversation_id());

        if ($user_key !== '') {
            $request->setCardUserKey($user_key);
        } else {
            $request->setEmail((string) pg_payment_iyzico_order_value($order, 'billing_email_address'));
        }

        $request->setCard($card);

        // The SDK's mapper fails with a TypeError on a body that is not a
        // JSON object.
        try {
            return \Iyzipay\Model\Card::create($request, pg_payment_iyzico_options($settings));
        } catch (\TypeError $exception) {
            return new \Iyzipay\Model\Card();
        }
    };

    $stored = $store($user_key);

    if (($user_key !== '') && ($stored->getStatus() !== 'success') && ((string) $stored->getErrorCode() === '3005')) {
        $user_key = '';
        $stored = $store('');
    }

    $status = (string) $stored->getStatus();
    $answered_key = (string) $stored->getCardUserKey();
    $card_ref = ($status === 'success') ? pg_payment_iyzico_card_ref(($answered_key !== '') ? $answered_key : $user_key, $stored->getCardToken()) : '';

    if ($card_ref !== '') {
        return array(
            'success'    => true,
            'status'     => 'saved',
            'card_ref'   => $card_ref,
            'card_brand' => pg_payment_iyzico_without_card($stored->getCardAssociation(), $card_number),
            'card_last4' => (string) $stored->getLastFourDigits(),
        );
    }

    $code = pg_payment_iyzico_without_card($stored->getErrorCode(), $card_number);
    $message = pg_payment_iyzico_without_card($stored->getErrorMessage(), $card_number);

    // iyzico's own words only for iyzico's own refusal: what cURL says about
    // a lost request tells the visitor nothing.
    $refused = ($status !== '') && ($status !== 'success') && ($message !== '') && (strpos($code, 'curl_') !== 0);
    $error = $refused
        ? lang(array('string' => 'Your card could not be saved ({var:1}). Please try again or use another card.', 'vars' => array($message)))
        : lang('Your card could not be saved. Please try again or use another card.');

    return array(
        'success' => false,
        // Refused keys: no other card would help.
        'error'   => in_array($code, array('1000', '1001'), true) ? pg_payment_iyzico_shop_error($code) : $error,
        'raw'     => array('message' => $message, 'code' => $code),
        'log'     => array(pg_log_lang(array(
            'string' => 'iyzico did not save the card of order #{var:1}: code {var:2}, message {var:3}',
            'vars'   => array((int) pg_payment_iyzico_order_value($order, 'id'), ($code !== '') ? $code : '-', ($message !== '') ? $message : '-'),
        ))),
    );
}

/**
 * The wallet's card a customer changed to on iyzico's card page: the one card
 * beside the stored one that no other subscription of theirs is charged to.
 * None, more than one, or another subscription whose card cannot be read (it
 * may be any of them): the stored card while it is in the wallet, as no card
 * is guessed. Pure.
 *
 * @param array    $card      cardUserKey, cardToken of the stored card
 * @param string[] $tokens    the wallet's card tokens
 * @param string[] $elsewhere card_refs of the customer's other subscriptions,
 *                            '' for one that cannot be read
 * @return string a card token, '' when the stored card is gone and no one
 *                card is left to follow
 */
function pg_payment_iyzico_changed_token($card, $tokens, $elsewhere)
{
    $stored = in_array($card[1], $tokens, true) ? $card[1] : '';
    $known = array($card[1]);

    foreach ($elsewhere as $card_ref) {
        $other = pg_payment_iyzico_card_ref_parts($card_ref);

        if ($other === null) {
            return $stored;
        }

        if ($other[0] === $card[0]) {
            $known[] = $other[1];
        }
    }

    $new = array_values(array_diff($tokens, $known));

    return (count($new) === 1) ? $new[0] : $stored;
}

/**
 * What an error code of iyzico says of a renewal's charge. Only a refusal of
 * the card is the customer's: the bank's codes (10000 to 10999), iyzico's own
 * about the card (12 to 15, 3006: no longer stored) and its security check
 * (6001). A wallet the account does not have (3005) and the codes of its
 * request check mean that no card was asked; a code that is none of these,
 * its own system error among them, does not tell. Pure.
 *
 * @param mixed $error_code iyzico's errorCode
 * @return string refused, unsent or unclear
 */
function pg_payment_iyzico_renewal_charge($error_code)
{
    $code = is_scalar($error_code) ? (string) $error_code : '';

    if (preg_match('/^(10[0-9]{3}|1[2-5]|3006|6001)$/D', $code) === 1) {
        return 'refused';
    }

    if (pg_payment_iyzico_keys_raw($code) !== array()) {
        return 'unsent';
    }

    return (preg_match('/^([3-9]|1[016-9]|2[0-9]|1401|30[0-9]{2}|5[0-9]{3})$/D', $code) === 1) ? 'unsent' : 'unclear';
}

/**
 * Charges one period of a subscription to the stored card, without 3-D
 * Secure. The card is looked up in the customer's iyzico card wallet first:
 * after the customer replaced it on iyzico's card page
 * (pg_payment_iyzico_update_card_with()) the stored token is gone, and the
 * one card left in the wallet, those of cards_elsewhere (the card_refs of
 * their other subscriptions) aside, is charged instead and answered as the
 * new card_ref, for the caller to keep; raw.stored_card is then 'gone'. A
 * customer who added the new card and left the old one there has both: with
 * card_page_opened that one other card is charged, and the card it replaced
 * is deleted once the new one paid, unless another subscription is charged
 * to it.
 *
 * $subscription is the subscriptions row with card_ref opened
 * (pg_subscription_driver_row()) and, under order, the orders row of the
 * first order: iyzico asks for the buyer and the billing address on every
 * payment. renewal_reference is the charge's conversation id, by which iyzico
 * is asked about it when the answer is lost: iyzico takes no idempotency key.
 *
 * @param array $subscription
 * @param array $settings pg_payment_iyzico_settings(true)
 * @return array an answer: paid, a refusal in iyzico's words, or unclear
 */
function pg_payment_iyzico_charge_renewal_with($subscription, $settings)
{
    return pg_payment_renewal_guard(function (&$sent) use ($subscription, $settings) {
        return pg_payment_iyzico_charge_renewal_steps($subscription, $settings, $sent);
    });
}

/**
 * The amount and currency a renewal is charged in: the protected currency at
 * today's rate for a store that takes its payments in it, as the checkout
 * charged the first; else the subscription's own. Pure.
 *
 * @param int    $amount   hundredths
 * @param string $currency upper case
 * @param array  $settings pg_payment_iyzico_settings(true)
 * @return array|null amount, currency; null when the rate is missing
 */
function pg_payment_iyzico_renewal_money($amount, $currency, $settings)
{
    if (($settings['protected_currency'] === '') || ($currency !== $settings['currency'])) {
        return array($amount, $currency);
    }

    return ($settings['protected_rate'] > 0)
        ? array((int) round(($amount / 100.0) * $settings['protected_rate'] * 100), $settings['protected_currency'])
        : null;
}

/**
 * pg_payment_iyzico_charge_renewal_with(), step by step.
 *
 * @param array $subscription
 * @param array $settings
 * @param bool  $sent         set once the charge itself is asked for
 * @return array an answer
 */
function pg_payment_iyzico_charge_renewal_steps($subscription, $settings, &$sent)
{
    $subscription = is_array($subscription) ? $subscription : array();
    $order = (isset($subscription['order']) && is_array($subscription['order'])) ? $subscription['order'] : array();
    $card = pg_payment_iyzico_card_ref_parts($subscription['card_ref'] ?? '');
    $amount = (int) ($subscription['amount'] ?? 0);
    $currency = strtoupper((string) ($subscription['currency'] ?? ''));
    $id = (int) ($subscription['id'] ?? 0);

    if ($card === null) {
        return pg_payment_renewal_unsent(lang('The subscription has no stored card.'));
    }

    if (($amount <= 0) || ($currency === '') || ((int) pg_payment_iyzico_order_value($order, 'id') <= 0)) {
        return pg_payment_renewal_unsent(lang('The subscription cannot be charged: its amount or its first order is missing.'));
    }

    $money = pg_payment_iyzico_renewal_money($amount, $currency, $settings);

    if ($money === null) {
        return pg_payment_renewal_unsent(lang('The exchange rate of the protected currency is missing.'));
    }

    list($amount, $currency) = $money;

    pg_payment_iyzico_sdk();

    $options = pg_payment_iyzico_options($settings);
    $reference = (string) ($subscription['renewal_reference'] ?? '');
    $conversation_id = ($reference !== '') ? $reference : (string) pg_payment_iyzico_conversation_id();

    $list = pg_payment_iyzico_wallet($card[0], $conversation_id, $settings, $options);

    if ($list->getStatus() !== 'success') {
        // Nothing was charged: a failed lookup is never unclear. Only iyzico
        // saying that it no longer has the card is the customer's failure.
        $message = (string) $list->getErrorMessage();
        $code = (string) $list->getErrorCode();
        $silent = pg_payment_iyzico_says_nothing($list->getStatus(), $code) && (pg_payment_iyzico_keys_raw($code) === array());

        return array('success' => false, 'charge' => (pg_payment_iyzico_renewal_charge($code) === 'refused') ? 'refused' : 'unsent',
            'error' => $silent ? lang('The payment service could not be reached.') : (($message !== '') ? $message : lang('The stored card could not be read at the payment service.')),
            'raw'   => array('message' => $message, 'code' => $code) + ($silent ? array('unreached' => true) : array()) + pg_payment_iyzico_keys_raw($code) + pg_payment_iyzico_account_raw($code));
    }

    $tokens = array();
    $last4 = array();

    foreach ((array) $list->getCardDetails() as $detail) {
        if (is_object($detail) && ((string) $detail->getCardToken() !== '')) {
            $tokens[] = (string) $detail->getCardToken();
            $last4[(string) $detail->getCardToken()] = (string) $detail->getLastFourDigits();
        }
    }

    $token = $card[1];
    $elsewhere = (array) ($subscription['cards_elsewhere'] ?? array());
    $gone = !in_array($token, $tokens, true);

    if ($gone || !empty($subscription['card_page_opened'])) {
        $token = pg_payment_iyzico_changed_token($card, $tokens, $elsewhere);
    }

    if ($token === '') {
        return array('success' => false, 'charge' => 'refused', 'error' => lang('The stored card is no longer at the payment service. The customer needs to enter a card again.'));
    }

    $payment = array(
        'customer_id' => ((int) ($subscription['user_id'] ?? 0) > 0) ? (string) (int) $subscription['user_id'] : '',
        'ip'          => pg_payment_iyzico_request_ip(),
    );

    $request = new \Iyzipay\Request\CreatePaymentRequest();
    $request->setConversationId($conversation_id);
    $request->setLocale($settings['locale']);
    $request->setPrice(pg_payment_decimal($amount));
    $request->setPaidPrice(pg_payment_decimal($amount));
    $request->setCurrency($currency);
    $request->setInstallment(1);
    $request->setBasketId('subscription-' . $id);
    $request->setPaymentChannel(\Iyzipay\Model\PaymentChannel::WEB);
    $request->setPaymentGroup(\Iyzipay\Model\PaymentGroup::SUBSCRIPTION);

    $stored = new \Iyzipay\Model\PaymentCard();
    $stored->setCardUserKey($card[0]);
    $stored->setCardToken($token);
    $request->setPaymentCard($stored);

    $buyer = pg_payment_iyzico_buyer($order, $payment);
    $request->setBuyer($buyer['buyer']);
    $request->setShippingAddress($buyer['billing']);
    $request->setBillingAddress($buyer['billing']);

    $item = new \Iyzipay\Model\BasketItem();
    $item->setId((string) (int) ($subscription['product_id'] ?? 0));
    $item->setName('Subscription ' . $id);
    $item->setCategory1('Subscription');
    $item->setItemType(\Iyzipay\Model\BasketItemType::VIRTUAL);
    $item->setPrice(pg_payment_decimal($amount));
    $request->setBasketItems(array($item));

    $sent = true;
    $paid = \Iyzipay\Model\Payment::create($request, $options);
    $payment_id = (string) $paid->getPaymentId();
    $refusal = pg_payment_iyzico_refusal((string) $paid->getStatus(), (string) $paid->getErrorCode(), (string) $paid->getErrorMessage());

    if ($refusal !== null) {
        $code = (string) $paid->getErrorCode();

        if (empty($refusal['unclear'])) {
            // An answer without a code of cURL's is iyzico's own.
            $refusal['charge'] = (strpos($code, 'curl_') === 0) ? 'unsent' : pg_payment_iyzico_renewal_charge($code);
            $refusal['raw']['unreached'] = (strpos($code, 'curl_') === 0);
        }

        if (($refusal['charge'] ?? '') === 'unclear') {
            $refusal['unclear'] = true;
            unset($refusal['charge']);
        }

        $refusal['log'] = array(pg_log_lang(array('string' => 'iyzico renewal of subscription #{var:1} was not accepted: code {var:2}, message {var:3}', 'vars' => array($id, (string) $paid->getErrorCode(), (string) $paid->getErrorMessage()))));

        return $refusal;
    }

    // Half an answer: a payment without its number could be neither found nor
    // given back. iyzico is asked by the conversation id.
    if ($payment_id === '') {
        return pg_payment_iyzico_renewal_unclear(pg_log_lang(array('string' => 'unreadable answer')));
    }

    if ($paid->getFraudStatus() === -1) {
        return array('charge' => 'refused') + pg_payment_failure_logged(lang('Payment was found to be risky and rejected.'), array(pg_log_lang(array('string' => 'iyzico rejected the renewal of subscription #{var:1} as fraud (payment {var:2}).', 'vars' => array($id, $payment_id)))));
    }

    $answer = array(
        'success'        => true,
        'status'         => 'paid',
        'transaction_id' => $payment_id,
        // The row's amount: what the store records, whatever currency iyzico
        // was asked in.
        'amount'         => (int) ($subscription['amount'] ?? 0),
        'installments'   => 1,
        'card_brand'     => (string) $paid->getCardAssociation(),
        'card_last4'     => (string) $paid->getLastFourDigits(),
        'log'            => ($paid->getFraudStatus() === 0) ? array(pg_log_lang(array('string' => 'iyzico holds the renewal of subscription #{var:1} for a fraud review (payment {var:2}).', 'vars' => array($id, $payment_id)))) : array(),
    );

    if ($token !== $card[1]) {
        $answer['card_ref'] = pg_payment_iyzico_card_ref($card[0], $token);

        if ($answer['card_last4'] === '') {
            $answer['card_last4'] = $last4[$token];
        }

        // Left in the wallet, the replaced card would make the next change a
        // choice between two others.
        if ($gone) {
            $answer['raw'] = array('stored_card' => 'gone');
        } elseif (!in_array(pg_payment_iyzico_card_ref($card[0], $card[1]), $elsewhere, true)) {
            $deleted = pg_payment_iyzico_subscription_cancel_with(array('card_ref' => pg_payment_iyzico_card_ref($card[0], $card[1])), $settings);

            if (empty($deleted['success'])) {
                $answer['log'][] = pg_log_lang(array('string' => 'iyzico kept the replaced card of subscription #{var:1}: {var:2}.', 'vars' => array($id, (string) ($deleted['error'] ?? ''))));
            }
        }
    }

    return $answer;
}

/**
 * The cards iyzico keeps under a customer's cardUserKey, as iyzico answers.
 *
 * @param string           $user_key
 * @param string           $conversation_id
 * @param array            $settings
 * @param \Iyzipay\Options $options
 * @return \Iyzipay\Model\CardList without a status when iyzico did not answer
 */
function pg_payment_iyzico_wallet($user_key, $conversation_id, $settings, $options)
{
    $request = new \Iyzipay\Request\RetrieveCardListRequest();
    $request->setLocale($settings['locale']);
    $request->setConversationId($conversation_id);
    $request->setCardUserKey($user_key);

    // The SDK's mapper fails with a TypeError on a body that is not a JSON
    // object: an answer iyzico did not give.
    try {
        return \Iyzipay\Model\CardList::retrieve($request, $options);
    } catch (\TypeError $exception) {
        return new \Iyzipay\Model\CardList();
    }
}

/**
 * What became of a renewal charge whose answer was lost: iyzico is asked by
 * the conversation id it was sent under. One sent before the store named its
 * charges cannot be asked about.
 *
 * @param array $subscription as for pg_payment_iyzico_charge_renewal_with()
 * @param array $sent         reference, at, amount
 * @param array $settings     pg_payment_iyzico_settings(true)
 * @return array an answer: paid, none (iyzico has no such payment), a
 *               refusal, or unclear
 */
function pg_payment_iyzico_renewal_result_with($subscription, $sent, $settings)
{
    $id = (int) ($subscription['id'] ?? 0);
    $reference = (string) ($sent['reference'] ?? '');
    $amount = (int) ($sent['amount'] ?? 0);
    $amount = ($amount > 0) ? $amount : (int) ($subscription['amount'] ?? 0);
    $money = pg_payment_iyzico_renewal_money($amount, strtoupper((string) ($subscription['currency'] ?? '')), $settings);

    if (($reference === '') || ($id <= 0) || ($money === null)) {
        return pg_payment_iyzico_renewal_unclear('');
    }

    $options = pg_payment_iyzico_options($settings);
    $asked = pg_payment_iyzico_ask_card($reference, $settings, $options);

    if (!$asked['answered']) {
        return pg_payment_iyzico_renewal_unclear($asked['message'], array('unreached' => true));
    }

    if ($asked['unknown']) {
        // A merchant account that does not have the customer's wallet has
        // none of its payments either: the charge may stand in the account it
        // was sent to.
        $card = pg_payment_iyzico_card_ref_parts($subscription['card_ref'] ?? '');

        if ($card === null) {
            return pg_payment_iyzico_renewal_unclear('');
        }

        $list = pg_payment_iyzico_wallet($card[0], $reference, $settings, $options);

        if ($list->getStatus() === 'success') {
            return array('success' => true, 'status' => 'none');
        }

        $code = (string) $list->getErrorCode();

        return pg_payment_iyzico_renewal_unclear((string) $list->getErrorMessage(),
            array('code' => $code) + (pg_payment_iyzico_says_nothing($list->getStatus(), $code) ? array('unreached' => true) : array()) + pg_payment_iyzico_account_raw($code));
    }

    $payment = $asked['payment'];

    if (!in_array($asked['result'], array('SUCCESS', 'FAILURE'), true)) {
        return pg_payment_iyzico_renewal_unclear($asked['message']);
    }

    return pg_payment_iyzico_renewal_payment_answer($payment, $asked['result'], $subscription, $amount, $money, $options);
}

/**
 * A renewal's charge iyzico said nothing certain about.
 *
 * @param string $message
 * @param array  $raw
 * @return array an answer
 */
function pg_payment_iyzico_renewal_unclear($message, $raw = array())
{
    return array(
        'success' => false,
        'unclear' => true,
        'error'   => lang(array(
            'string' => 'No clear answer came from the payment service ({var:1}). Check the payment on the service\'s own screen before trying again.',
            'vars'   => array(((string) $message !== '') ? (string) $message : lang('no answer')))),
        'raw'     => $raw + array('message' => (string) $message),
    );
}

/**
 * The payment with a number the staff read on iyzico's screen, when it paid a
 * renewal of this subscription.
 *
 * @param array  $subscription pg_subscription_driver_row()
 * @param string $number       iyzico's payment id
 * @param array  $settings     pg_payment_iyzico_settings(true)
 * @return array an answer: paid, or a failure with raw.misfit; without it
 *               iyzico did not answer
 */
function pg_payment_iyzico_renewal_payment_with($subscription, $number, $settings)
{
    $amount = (int) ($subscription['amount'] ?? 0);
    $money = pg_payment_iyzico_renewal_money($amount, strtoupper((string) ($subscription['currency'] ?? '')), $settings);

    if (((int) ($subscription['id'] ?? 0) <= 0) || ($money === null)) {
        return pg_payment_iyzico_renewal_unclear('');
    }

    if (preg_match('/^[0-9]{1,20}$/D', (string) $number) !== 1) {
        return pg_payment_renewal_misfit('unknown');
    }

    $options = pg_payment_iyzico_options($settings);
    $detail = pg_payment_iyzico_detail((string) $number, '', $settings, $options);

    if (!$detail['answered']) {
        return pg_payment_iyzico_renewal_unclear($detail['message'], array('unreached' => true));
    }

    if (($detail['payment'] === null) || ((string) $detail['payment']->getPaymentId() !== (string) $number)) {
        return pg_payment_renewal_misfit('unknown');
    }

    $result = strtoupper(trim((string) $detail['payment']->getPaymentStatus()));

    return in_array($result, array('SUCCESS', 'FAILURE'), true)
        ? pg_payment_iyzico_renewal_payment_answer($detail['payment'], $result, $subscription, $amount, $money, $options)
        : pg_payment_renewal_misfit('status');
}

/**
 * What a payment iyzico named says about a renewal: its basket is the
 * subscription's, its amount and currency are the renewal's, and it was not
 * given back.
 *
 * @param object           $payment      the SDK's
 * @param string           $result       SUCCESS or FAILURE
 * @param array            $subscription
 * @param int              $amount       hundredths of the subscription's currency
 * @param array            $money        pg_payment_iyzico_renewal_money()
 * @param \Iyzipay\Options $options
 * @return array an answer: paid, a refusal, or unclear; raw.misfit says what
 *               does not fit
 */
function pg_payment_iyzico_renewal_payment_answer($payment, $result, $subscription, $amount, $money, $options)
{
    $id = (int) ($subscription['id'] ?? 0);
    $payment_id = (string) $payment->getPaymentId();

    if ((string) $payment->getBasketId() !== 'subscription-' . $id) {
        return pg_payment_iyzico_renewal_unclear(pg_log_lang(array('string' => 'payment {var:1} is not this renewal\'s', 'vars' => array(($payment_id !== '') ? $payment_id : '-'))), array('misfit' => 'customer'));
    }

    if (($result === 'FAILURE') || ($payment->getFraudStatus() === -1)) {
        $message = (string) $payment->getErrorMessage();

        return array('success' => false, 'charge' => 'refused', 'error' => ($message !== '') ? $message : lang('The payment was not accepted.'),
            'raw' => array('message' => $message, 'code' => (string) $payment->getErrorCode(), 'misfit' => 'status'));
    }

    // In the protected currency the rate of the charge's day may differ a
    // little from today's.
    $paid = (int) round((float) $payment->getPaidPrice() * 100);
    $tolerance = ($money[1] === strtoupper((string) ($subscription['currency'] ?? ''))) ? 0 : (int) ceil($money[0] * 0.05);

    $paid_in = pg_order_currency_code($payment->getCurrency());

    if (($payment_id === '') || ($paid_in !== $money[1]) || (abs($paid - $money[0]) > $tolerance)) {
        return pg_payment_iyzico_renewal_unclear(pg_log_lang(array('string' => 'payment {var:1} is not this renewal\'s', 'vars' => array(($payment_id !== '') ? $payment_id : '-'))), array(
            'misfit'   => ($payment_id === '') ? 'unknown' : (($paid_in !== $money[1]) ? 'currency' : 'amount'),
            'found'    => array($paid, $paid_in),
            'expected' => $money,
        ));
    }

    // Its detail stays SUCCESS after it was given back; the report says so.
    $report = pg_payment_iyzico_report($payment_id, '', $options);

    if (!$report['answered']) {
        return pg_payment_iyzico_renewal_unclear($report['message'], array('unreached' => true));
    }

    if (($report['payment'] !== null) && (!empty($report['payment']->cancels)
        || in_array((string) ($report['payment']->paymentRefundStatus ?? ''), array('PARTIALLY_REFUNDED', 'TOTALLY_REFUNDED'), true))) {
        return pg_payment_iyzico_renewal_unclear(pg_log_lang(array('string' => 'payment {var:1} was given back', 'vars' => array($payment_id))), array('misfit' => 'refunded'));
    }

    return array(
        'success'        => true,
        'status'         => 'paid',
        'transaction_id' => $payment_id,
        'amount'         => $amount,
        'installments'   => 1,
        'card_brand'     => (string) $payment->getCardAssociation(),
        'card_last4'     => (string) $payment->getLastFourDigits(),
        'card_ref'       => pg_payment_iyzico_card_ref($payment->getCardUserKey(), $payment->getCardToken()),
        'log'            => array(pg_log_lang(array('string' => 'iyzico says that the renewal of subscription #{var:1} was paid ({var:2}).', 'vars' => array($id, $payment_id)))),
    );
}

/**
 * iyzico's card page, where the customer adds a new card to the wallet the
 * subscription charges and removes the old one. iyzico sends the customer
 * back to $subscription['return_url'] (the site's home without one).
 *
 * The bundled SDK has no class for this page, so the request is signed and
 * posted here the way the SDK posts its own (IYZWSv2 over the path and body).
 *
 * @param array $subscription pg_subscription_driver_row(), order as for
 *                            pg_payment_iyzico_charge_renewal_with()
 * @param array $settings     pg_payment_iyzico_settings()
 * @return array an answer: redirect to iyzico's page
 */
function pg_payment_iyzico_update_card_with($subscription, $settings)
{
    $subscription = is_array($subscription) ? $subscription : array();
    $card = pg_payment_iyzico_card_ref_parts($subscription['card_ref'] ?? '');

    if ($card === null) {
        return pg_payment_failure(lang('The subscription has no stored card.'));
    }

    return pg_payment_iyzico_card_page($subscription, $card[0], $settings);
}

/**
 * Asks iyzico for its card management page.
 *
 * @param array  $subscription pg_subscription_driver_row(), order, return_url
 * @param string $user_key     the customer's cardUserKey; '' for one iyzico
 *                             does not know, who gets a wallet by the page
 * @param array  $settings     pg_payment_iyzico_settings()
 * @return array an answer: redirect to iyzico's page, state.page its token
 */
function pg_payment_iyzico_card_page($subscription, $user_key, $settings)
{
    $return_url = (string) ($subscription['return_url'] ?? '');

    if (($return_url === '') && defined('URL_SCHEME') && defined('HOSTNAME_SETTING') && defined('PATH')) {
        $return_url = URL_SCHEME . HOSTNAME_SETTING . PATH;
    }

    pg_payment_iyzico_sdk();

    $path = '/v1/card-management/pages';
    $fields = array(
        'locale'            => $settings['locale'],
        'conversationId'    => (string) pg_payment_iyzico_conversation_id(),
        'externalId'        => 'subscription-' . (int) ($subscription['id'] ?? 0),
        'email'             => (string) pg_payment_iyzico_order_value($subscription['order'] ?? array(), 'billing_email_address'),
        'cardUserKey'       => $user_key,
        'callbackUrl'       => $return_url,
        'addNewCardEnabled' => true,
        'validateNewCard'   => true,
        'debitCardAllowed'  => true,
    );

    if ($user_key === '') {
        unset($fields['cardUserKey']);
    }

    $request = new class($fields) extends \Iyzipay\Request {
        private $fields;

        public function __construct($fields)
        {
            $this->fields = $fields;
        }

        public function getJsonObject()
        {
            return $this->fields;
        }
    };

    $random = uniqid();
    $headers = array(
        'Accept: application/json',
        'Content-type: application/json',
        'Authorization: IYZWSv2 ' . \Iyzipay\IyziAuthV2Generator::generateAuthContent($path, $settings['api_key'], $settings['secret_key'], $random, $request),
        'x-iyzi-rnd: ' . $random,
        'x-iyzi-client-version: iyzipay-php-2.0.59',
    );

    $raw = (string) \Iyzipay\ApiResource::httpClient()->post($settings['base_url'] . $path, $headers, $request->toJsonString());
    $body = json_decode($raw, true);
    $body = is_array($body) ? $body : array();
    $data = (isset($body['data']) && is_array($body['data'])) ? $body['data'] : $body;

    $refusal = pg_payment_iyzico_refusal((string) ($body['status'] ?? ''), (string) ($body['errorCode'] ?? ''), (string) ($body['errorMessage'] ?? ''));

    if ($refusal !== null) {
        // Asking for a page changes nothing at iyzico: never unclear.
        unset($refusal['unclear']);

        return $refusal;
    }

    return array(
        'success'      => true,
        'status'       => 'redirect',
        'redirect_url' => (string) ($data['cardPageUrl'] ?? ''),
        'state'        => array('page' => (isset($data['token']) && is_scalar($data['token'])) ? (string) $data['token'] : ''),
    );
}

/**
 * iyzico's card management page for a subscription another service charged
 * until now. No cardUserKey is sent: the customer gets a wallet of their own
 * for it, in which the card entered there stands alone. validateNewCard has
 * the bank confirm the card while the customer is there.
 *
 * @param array $subscription pg_subscription_driver_row(), order, return_url
 * @param array $settings     pg_payment_iyzico_settings()
 * @return array an answer: redirect to iyzico's page, state.page its token
 */
function pg_payment_iyzico_new_card_with($subscription, $settings)
{
    $answer = pg_payment_iyzico_card_page(is_array($subscription) ? $subscription : array(), '', $settings);

    // Without the page's token nobody could ask what was entered there.
    if (!empty($answer['success']) && (preg_match('/^[A-Za-z0-9_-]{1,100}$/', $answer['state']['page']) !== 1)) {
        return pg_payment_failure(lang('The payment service gave no answer.'));
    }

    return $answer;
}

/**
 * What was entered on the page pg_payment_iyzico_new_card_with() opened: the
 * cards of the wallet the page stands for, read by its token.
 *
 * iyzico's documentation signs a request by its path and the body sent, and
 * a GET sends none; iyzico's own Java library signs the request's fields as
 * well. A request refused for its signature is asked once more the second way.
 *
 * @param array  $subscription pg_subscription_driver_row(); cards_elsewhere:
 *                             the card_refs of the customer's other
 *                             subscriptions here, '' for one that cannot be read
 * @param string $page         the page's token
 * @param array  $settings     pg_payment_iyzico_settings()
 * @return array an answer: saved with card_ref, none, or a failure when
 *               iyzico did not say
 */
function pg_payment_iyzico_new_card_result_with($subscription, $page, $settings)
{
    $subscription = is_array($subscription) ? $subscription : array();

    if (preg_match('/^[A-Za-z0-9_-]{1,100}$/', (string) $page) !== 1) {
        return array('success' => true, 'status' => 'none');
    }

    pg_payment_iyzico_sdk();

    $path = '/v1/card-management/pages/' . $page . '/cards';
    $fields = array('locale' => $settings['locale'], 'conversationId' => (string) pg_payment_iyzico_conversation_id());
    $body = array();

    foreach (array('', (string) json_encode(array('pageToken' => (string) $page) + $fields)) as $signed) {
        $random = uniqid();
        $raw = (string) \Iyzipay\ApiResource::httpClient()->getV2($settings['base_url'] . $path . '?' . http_build_query($fields, '', '&'), array(
            'Accept: application/json',
            'Content-type: application/json',
            'Authorization: IYZWSv2 ' . \Iyzipay\IyziAuthV2Generator::generateAuthContent($path . $signed, $settings['api_key'], $settings['secret_key'], $random),
            'x-iyzi-rnd: ' . $random,
            'x-iyzi-client-version: iyzipay-php-2.0.59',
        ));
        $body = json_decode($raw, true);
        $body = is_array($body) ? $body : array();

        if ((($body['status'] ?? '') === 'success') || (pg_payment_iyzico_keys_raw($body['errorCode'] ?? '') === array())) {
            break;
        }
    }

    $refusal = pg_payment_iyzico_refusal((string) ($body['status'] ?? ''), (string) ($body['errorCode'] ?? ''), (string) ($body['errorMessage'] ?? ''));

    if ($refusal !== null) {
        // Only asked: never unclear.
        unset($refusal['unclear']);

        return $refusal;
    }

    $data = (isset($body['data']) && is_array($body['data'])) ? $body['data'] : $body;
    $user_key = (string) ($data['cardUserKey'] ?? '');
    $elsewhere = (array) ($subscription['cards_elsewhere'] ?? array());
    $known = in_array('', $elsewhere, true);
    $cards = array();

    foreach ($elsewhere as $other) {
        $known = $known || ((string) strstr((string) $other, '|', true) === $user_key);
    }

    foreach ((array) ($data['cardDetails'] ?? array()) as $detail) {
        $card_ref = pg_payment_iyzico_card_ref($user_key, is_array($detail) ? ($detail['cardToken'] ?? '') : '');

        if (($card_ref !== '') && !in_array($card_ref, $elsewhere, true)) {
            $cards[] = array('card_ref' => $card_ref, 'card_last4' => (string) ($detail['lastFourDigits'] ?? ''));
        }
    }

    $external_id = (string) ($data['externalId'] ?? '');

    // In a wallet made by this page every card was entered for this
    // subscription. In one another subscription is charged from, a card that is
    // one of several is not guessed.
    if (!$cards || ($known && (count($cards) > 1))
        || (($external_id !== '') && ($external_id !== 'subscription-' . (int) ($subscription['id'] ?? 0)))) {
        return array('success' => true, 'status' => 'none');
    }

    return array('success' => true, 'status' => 'saved') + end($cards);
}

/**
 * Deletes the subscription's stored card at iyzico; the subscription itself
 * ends store-side.
 *
 * @param array $subscription pg_subscription_driver_row()
 * @param array $settings     pg_payment_iyzico_settings()
 * @return array an answer: cancelled
 */
function pg_payment_iyzico_subscription_cancel_with($subscription, $settings)
{
    $subscription = is_array($subscription) ? $subscription : array();
    $card = pg_payment_iyzico_card_ref_parts($subscription['card_ref'] ?? '');

    if ($card === null) {
        return pg_payment_failure(lang('The subscription has no stored card.'));
    }

    pg_payment_iyzico_sdk();

    $request = new \Iyzipay\Request\DeleteCardRequest();
    $request->setLocale($settings['locale']);
    $request->setConversationId((string) pg_payment_iyzico_conversation_id());
    $request->setCardUserKey($card[0]);
    $request->setCardToken($card[1]);

    $deleted = \Iyzipay\Model\Card::delete($request, pg_payment_iyzico_options($settings));
    $refusal = pg_payment_iyzico_refusal((string) $deleted->getStatus(), (string) $deleted->getErrorCode(), (string) $deleted->getErrorMessage());

    if ($refusal !== null) {
        return $refusal;
    }

    return array('success' => true, 'status' => 'cancelled');
}

/* ---------------------------------------------------------------------------
   Installment table of the Order Preview and Express Order
   --------------------------------------------------------------------------- */

/**
 * The card families the installment table lists, each with a test card
 * number whose bin iyzico answers for that family.
 *
 * @return array family => card number
 */
function pg_payment_iyzico_installment_cards()
{
    return array(
        'Maximum'    => '4543590000000006',
        'Advantage'  => '5504720000000003',
        'Cardfinans' => '9792030000000000',
        'Paraf'      => '5528790000000008',
        'World'      => '5451030000000000',
        'Bonus'      => '374427000000003',
        'Axess'      => '4355084355084358',
    );
}

/**
 * One card family's installment prices from iyzico's reply, null when the
 * reply failed or holds no installment details.
 *
 * @param string $raw the reply's JSON
 * @return array|null family (string), prices (number => array(price, total))
 */
function pg_payment_iyzico_installment_detail($raw)
{
    $reply = json_decode((string) $raw, true);
    if (!is_array($reply) || ($reply['status'] ?? '') !== 'success') return null;
    $detail = $reply['installmentDetails'][0] ?? null;
    if (!is_array($detail) || !isset($detail['installmentPrices']) || !is_array($detail['installmentPrices'])) return null;

    // A row without its number takes the place it has always had in the
    // reply: 1, 2, 3, 6, 9 and 12 installments.
    $positions = array(1, 2, 3, 6, 9, 12);
    $prices = array();
    foreach (array_values($detail['installmentPrices']) as $i => $row) {
        if (!is_array($row)) continue;
        $number = isset($row['installmentNumber']) ? (int) $row['installmentNumber'] : ($positions[$i] ?? 0);
        if ($number < 1) continue;
        $prices[$number] = array($row['installmentPrice'] ?? null, $row['totalPrice'] ?? null);
    }

    return array('family' => (string) ($detail['cardFamilyName'] ?? ''), 'prices' => $prices);
}

/**
 * The installment table the Order Preview and Express Order show under the
 * card fields: a row per card family with the monthly and total amount of
 * each installment count up to the configured limit. iyzico is asked only
 * when the limit is 2 or more and both keys are set; a family whose reply
 * failed is left out. A family's answer is kept in $cache for ten minutes
 * by amount, so a page drawn again does not ask again.
 *
 * @param float|int $amount the total to pay, in major units
 * @param array     $settings pg_payment_iyzico_settings()
 * @param mixed     $cache a session slot (an array, or null for a new one)
 * @return array html (the table, '' when there are no rows), rows (int)
 */
function pg_payment_iyzico_installment_table($amount, $settings, &$cache)
{
    $none = array('html' => '', 'rows' => 0);
    $limit = (int) ($settings['installments'] ?? 1);
    if ($limit < 2 || (string) ($settings['api_key'] ?? '') === '' || (string) ($settings['secret_key'] ?? '') === '' || !($amount > 0)) {
        return $none;
    }

    $now = time();
    if (!is_array($cache)) $cache = array();
    foreach ($cache as $key => $entry) {
        if (!is_array($entry) || ($entry['at'] ?? 0) < $now - 600) unset($cache[$key]);
    }

    $steps = pg_payment_iyzico_installment_steps($limit);
    // The amount is the cart's: a market's cart is drawn in its own currency
    // (pg_order_display()), any other in the base one.
    $display = function_exists('pg_order_display') ? pg_order_display() : null;
    $symbol = is_array($display) ? (string) $display['symbol'] : (defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : null);
    $suffix = is_array($display) ? h((string) $display['suffix']) : '';

    $options = null;
    $table = array();
    foreach (pg_payment_iyzico_installment_cards() as $card_number) {
        $bin = substr($card_number, 0, 6);
        $key = md5($settings['base_url'] . '|' . $settings['api_key'] . '|' . $settings['locale'] . '|' . $amount . '|' . $bin);
        if (isset($cache[$key])) {
            $detail = $cache[$key]['detail'];
        } else {
            if ($options === null) $options = pg_payment_iyzico_options($settings);
            $request = new \Iyzipay\Request\RetrieveInstallmentInfoRequest();
            $request->setLocale($settings['locale']);
            $request->setConversationId(pg_payment_iyzico_conversation_id());
            $request->setBinNumber($bin);
            $request->setPrice($amount);
            $detail = pg_payment_iyzico_installment_detail(\Iyzipay\Model\InstallmentInfo::retrieve($request, $options)->getRawResult());
            if ($detail !== null) $cache[$key] = array('at' => $now, 'detail' => $detail);
        }
        if ($detail === null || empty($detail['prices'][1][0])) continue;

        $cells = array();
        foreach ($steps as $n) {
            $price = $detail['prices'][$n] ?? array(null, null);
            $cells[$n] = $price[0] ? array(pg_format_money($price[0], $symbol, $suffix), pg_format_money($price[1], $symbol, $suffix)) : null;
        }
        $table[] = array('family' => (string)$detail['family'], 'cells' => $cells);
    }
    if (!$table) return $none;

    return array('html' => pg_payment_iyzico_installment_table_html($steps, $table), 'rows' => count($table));
}

// The plan counts the installment table has columns for, up to $limit.
function pg_payment_iyzico_installment_steps($limit)
{
    return array_values(array_filter(array(2, 3, 6, 9, 12), function ($n) use ($limit) { return $n <= (int) $limit; }));
}

// The installment table's markup, pure (the designer canvas draws its twin,
// _sdInstallmentTableHtml()): a column per plan count of $steps, a row per
// card family of $rows, each array('family', 'cells' => plan count =>
// array(per month, total) as formatted money, or null when the family has
// no such plan).
function pg_payment_iyzico_installment_table_html($steps, $rows)
{
    $head = '<tr><th>' . h(lang('Card Type')) . '</th>';
    foreach ($steps as $n) $head .= '<th>' . h(lang(array('string' => '{var:1} installments', 'vars' => $n))) . '</th>';
    $head .= '</tr>';

    $body = '';
    foreach ($rows as $row) {
        $body .= '<tr><td  scope="row">' . h($row['family']) . '</td>';
        foreach ($steps as $n) {
            $cell = $row['cells'][$n] ?? null;
            $body .= !$cell ? '<td></td>'
                : '<td><span class="installment_per_month">' . $cell[0] . ' / ' . h(lang('month'))
                    . '</span><br/><span class="installment_month_total">' . h(lang('Total')) . ': ' . $cell[1] . '</span></td>';
        }
        $body .= '</tr>';
    }

    return '<style>td[scope=row] {font-weight: 700;}span.installment_per_month {font-size: initial;}</style><div class="table-responsive"><table id="software_installment_table"  class="table responsive-table  table-striped" style="width:100%;" >'
        . '<thead class="thead-dark">' . $head . '</thead><tbody>' . $body . '</tbody></table></div>';
}
