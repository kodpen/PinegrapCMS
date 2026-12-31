<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payments - Stripe on the PaymentIntents API (the Payment Gateway value
 * "Stripe PaymentIntents"; the value "Stripe" stays the classic Charges code
 * in submit_order.php).
 *
 * The card is typed into Stripe's Payment Element on the checkout page, never
 * into the site's own inputs: prepare() gives the page the publishable key,
 * the amount and the currency, Stripe.js turns what the visitor entered (a
 * card, Apple Pay, Google Pay, optionally Link) into a ConfirmationToken, and
 * the checkout posts only the token's id. authorize() then creates the
 * PaymentIntent for the order's own total and confirms it with the token in
 * one call. A card that asks for 3-D Secure answers with Stripe's page to
 * send the visitor to; Stripe sends them back to the checkout's return
 * address and complete() reads the PaymentIntent again before the order is
 * placed.
 *
 * Beside the card, the methods of pg_payment_stripe_methods() (iDEAL,
 * Klarna, ...) are offered once the store switched them on and only in a
 * currency they take. Most are paid on the bank's or the service's own page,
 * the same redirect a 3-D Secure card takes. SEPA Direct Debit stays on the
 * checkout: the visitor gives the IBAN and accepts the mandate in the
 * Payment Element, and the debit settles days later, so the order is placed
 * awaiting its payment (the intent is processing) and notify() reads the
 * result. BLIK is not in the Payment Element (Stripe does not offer it when
 * the intent is made after the details): the checkout draws its own field for
 * the six-digit code, authorize() confirms the intent with it, and the page
 * Stripe's answer gives waits while the visitor approves the payment in the
 * bank's app, then goes to the same return address.
 *
 * The API is called over HTTPS with the secret key (no SDK), with the API
 * version pinned, so a Stripe account whose default version is older or newer
 * reads and answers the same fields. Every operation is a thin wrapper around
 * a *_with() function that takes the settings and the HTTP caller, so the
 * whole flow can run against a stand-in for Stripe.
 *
 * Subscriptions run store-side ('recurring' => 'store'): the first payment of
 * an order with a recurring line makes a Customer and confirms the intent
 * with setup_future_usage off_session, so Stripe keeps the card, and answers
 * card_ref ("<customer id>|<payment method id>"). An order that charges nothing
 * today keeps the card without a payment: save_card() confirms a SetupIntent
 * with the token of a Payment Element drawn in setup mode (prepare() with an
 * amount of 0), and complete() and notify() answer it saved.
 * charge_renewal() charges the card
 * off-session, update_card() opens Checkout in setup mode where the customer
 * adds a new card (the newest card of the Customer is the one charged), and
 * subscription_cancel() detaches the Customer's cards.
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

function pg_payment_stripe_capabilities()
{
    // Stripe charges a kept card off-session for any account: no switch.
    return array('wallets', 'partial_refund', 'threeds', 'hosted_fields', 'order_currency', 'recurring' => 'store');
}

/**
 * The fields in the order the Stripe Dashboard gives them: the webhook
 * destination is made first (its signing secret exists only after that),
 * then the two keys on the API keys page. Each help names the value as
 * Stripe labels it and the page it is on.
 *
 * @return array
 */
function pg_payment_stripe_fields()
{
    return array_merge(array(
        array(
            'name'       => 'webhook_secret',
            'type'       => 'secret',
            'label'      => lang('Webhook Signing Secret'),
            'help'       => lang('In Stripe: Signing secret, on the webhook destination\'s page.') . ' ' . lang('Starts with whsec_. Without it Stripe\'s messages are refused.'),
            'max_length' => 255,
            'pattern'    => '/^whsec_[A-Za-z0-9]+$/',
        ),
        array(
            'name'       => 'publishable_key',
            'label'      => lang('Publishable Key'),
            'help'       => lang('In Stripe: API keys › Publishable key.') . ' ' . lang('Starts with pk_test_ or pk_live_. Test keys take test cards only.'),
            'required'   => true,
            'max_length' => 255,
            // The checkout prints this key on the page: a secret key typed
            // here would be shown to every visitor.
            'pattern'    => '/^pk_(test|live)_[A-Za-z0-9]+$/',
        ),
        array(
            'name'       => 'secret_key',
            'type'       => 'secret',
            'label'      => lang('Secret Key'),
            'help'       => lang('In Stripe: API keys › Secret key.') . ' ' . lang('Starts with sk_ (or rk_ for a restricted key that can write PaymentIntents and Refunds), from the same mode as the publishable key.'),
            'required'   => true,
            'max_length' => 255,
            'pattern'    => '/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/',
        ),
        array(
            'name'  => 'link',
            'type'  => 'switch',
            'label' => lang('Offer Link'),
            'help'  => lang('On: Stripe\'s one-click checkout (Link) is shown beside the card; turn it on in Stripe too: Settings › Payments › Payment methods. Off: Link is not shown.'),
        ),
    ), pg_payment_stripe_method_fields(pg_payment_stripe_store_currencies()));
}

/**
 * The events notify() acts on, in the order the Dashboard lists them to be
 * ticked. The webhook help and its link read the same list, and notify()
 * ignores every event not in it.
 *
 * @return array
 */
function pg_payment_stripe_webhook_events()
{
    return array('payment_intent.succeeded', 'payment_intent.amount_capturable_updated', 'payment_intent.payment_failed', 'setup_intent.succeeded', 'charge.refunded', 'charge.dispute.created', 'refund.failed');
}

/**
 * The Dashboard mode the keys belong to, from their prefix: the publishable
 * key first, else the secret (or restricted) key. Pure.
 *
 * @param string $publishable_key
 * @param string $secret_key
 * @return string 'test', 'live', or '' when neither names a mode
 */
function pg_payment_stripe_key_mode($publishable_key, $secret_key)
{
    foreach (array((string) $publishable_key, (string) $secret_key) as $key) {
        if (preg_match('/^(pk|sk|rk)_(test|live)_/', trim($key), $match) === 1) {
            return $match[2];
        }
    }

    return '';
}

/**
 * A Stripe Dashboard address in a mode: test pages sit under /test. Pure.
 *
 * @param string $mode 'test' or 'live'
 * @param string $path from the Dashboard's root, e.g. '/apikeys'
 * @return string
 */
function pg_payment_stripe_dashboard_url($mode, $path)
{
    return 'https://dashboard.stripe.com' . (($mode === 'test') ? '/test' : '') . $path;
}

/**
 * What the connection page shows to find the keys and make the webhook, for
 * the mode of the saved keys; with none saved yet, the test pages (a store
 * starts on test keys). Pure.
 *
 * @param array $settings pg_payment_settings(): values, secrets
 * @return array note, portals (label, url), webhook (steps, events, link)
 */
function pg_payment_stripe_guide($settings)
{
    $publishable = isset($settings['values']['publishable_key']) ? (string) $settings['values']['publishable_key'] : '';
    $secret = isset($settings['secrets']['secret_key']) ? (string) $settings['secrets']['secret_key'] : '';
    $saved = pg_payment_stripe_key_mode($publishable, $secret);
    $mode = ($saved === '') ? 'test' : $saved;
    $events = pg_payment_stripe_webhook_events();

    if ($saved === 'live') {
        $note = lang('Live mode pages, for the saved live keys.');
    } elseif ($saved === 'test') {
        $note = lang('Test mode pages, for the saved test keys.');
    } else {
        $note = lang('Test mode pages; for live keys, the same pages without /test in the address.');
    }

    return array(
        'note'    => $note,
        'portals' => array(
            array('label' => 'API keys', 'url' => pg_payment_stripe_dashboard_url($mode, '/apikeys')),
            array('label' => 'Webhooks', 'url' => pg_payment_stripe_dashboard_url($mode, '/workbench/webhooks')),
        ),
        'webhook' => array(
            'steps'  => lang('In Stripe: Developers › Workbench › Webhooks › Add destination. Tick these events and press Continue, choose Webhook endpoint and press Continue, paste this address as the Endpoint URL and press Create destination.'),
            'events' => $events,
            'existing' => lang('Already have a destination for this address? Open it in Webhooks, choose Edit destination, tick the missing events under All events and press Save destination.'),
            'link'   => array(
                'label' => lang('Open the form with the events ticked'),
                'url'   => pg_payment_stripe_dashboard_url($mode, '/workbench/webhooks/create') . '?events=' . implode(',', $events),
            ),
        ),
    );
}

function pg_payment_stripe_prepare($order, $amount)
{
    return pg_payment_stripe_prepare_with($order, $amount, pg_payment_stripe_settings());
}

function pg_payment_stripe_authorize($order, $amount, $payment)
{
    $payment = (is_array($payment) ? $payment : array()) + pg_payment_order_keeps($order);

    return pg_payment_stripe_authorize_with($order, $amount, $payment, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_earlier($order, $amount, $context)
{
    $settings = pg_payment_stripe_order_settings(pg_payment_stripe_settings(), $order);

    // An order keeps its PaymentIntent from before the card is confirmed.
    if ($settings['secret_key'] === '') {
        return pg_payment_earlier_unknown('Stripe', (int) pg_payment_stripe_order_value($order, 'id'), pg_payment_stripe_order_value($order, 'transaction_id'), pg_payment_no_keys_message());
    }

    $earlier = pg_payment_stripe_earlier_with($order, $amount, $settings, 'pg_payment_stripe_request');

    // Another service takes the new payment, or none does.
    if ($earlier['open'] !== null) {
        $earlier = pg_payment_stripe_open_ended($order, $earlier, $settings, 'pg_payment_stripe_request');
    }

    return ($earlier['answer'] !== null) ? $earlier['answer'] : array('success' => true, 'status' => 'none', 'log' => $earlier['log']);
}

function pg_payment_stripe_look($order, $amount)
{
    $settings = pg_payment_stripe_order_settings(pg_payment_stripe_settings(), $order) + array('time' => time());

    if ($settings['secret_key'] === '') {
        return pg_payment_earlier_unknown('Stripe', (int) pg_payment_stripe_order_value($order, 'id'), pg_payment_stripe_order_value($order, 'transaction_id'), pg_payment_no_keys_message());
    }

    return pg_payment_stripe_look_with($order, $amount, $settings, 'pg_payment_stripe_request');
}

function pg_payment_stripe_save_card($order, $payment)
{
    return pg_payment_stripe_save_card_with($order, $payment, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_complete($order, $amount, $return, $state)
{
    return pg_payment_stripe_complete_with($order, $amount, $return, $state, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_refund($order, $amount, $lines)
{
    return pg_payment_stripe_refund_with($order, $amount, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_refund_result($order, $sent)
{
    return pg_payment_stripe_refund_result_with($order, $sent, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_cancel($order, $transaction_id)
{
    return pg_payment_stripe_cancel_with($order, $transaction_id, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_notify($headers, $body)
{
    return pg_payment_stripe_notify_with($headers, $body, pg_payment_stripe_settings(), time(), 'pg_payment_stripe_message_request');
}

function pg_payment_stripe_paid_details($order, $amount, $transaction_id)
{
    return pg_payment_stripe_paid_details_with($order, $amount, $transaction_id, pg_payment_stripe_settings(), 'pg_payment_stripe_message_request');
}

/**
 * pg_payment_stripe_request() for a read made while Stripe waits for the
 * answer to its message: given up soon.
 *
 * @param string $secret_key
 * @param string $method
 * @param string $path
 * @param array  $params
 * @param string $idempotency_key
 * @return array
 */
function pg_payment_stripe_message_request($secret_key, $method, $path, $params, $idempotency_key)
{
    return pg_payment_stripe_request($secret_key, $method, $path, $params, $idempotency_key, 8);
}

function pg_payment_stripe_charge_renewal($subscription)
{
    return pg_payment_stripe_charge_renewal_with($subscription, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_renewal_result($subscription, $sent)
{
    return pg_payment_stripe_renewal_result_with($subscription, $sent, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_renewal_payment($subscription, $number)
{
    return pg_payment_stripe_renewal_payment_with($subscription, $number, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_update_card($subscription)
{
    return pg_payment_stripe_update_card_with($subscription, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_new_card($subscription)
{
    return pg_payment_stripe_new_card_with($subscription, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_new_card_result($subscription, $page)
{
    return pg_payment_stripe_new_card_result_with($subscription, $page, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

function pg_payment_stripe_subscription_cancel($subscription)
{
    return pg_payment_stripe_subscription_cancel_with($subscription, pg_payment_stripe_settings(), 'pg_payment_stripe_request');
}

/* ---------------------------------------------------------------------------
   Settings, amounts and the API
   --------------------------------------------------------------------------- */

/**
 * The Stripe API version every request is made with.
 *
 * @return string
 */
function pg_payment_stripe_api_version()
{
    return '2024-06-20';
}

/**
 * The store's Stripe settings.
 *
 * @return array publishable_key, secret_key, webhook_secret, link (bool),
 *               methods (type => bool: the switches of pg_payment_stripe_methods()),
 *               currency (lowercase ISO code), capture ('automatic' or 'manual'), locale
 */
function pg_payment_stripe_settings()
{
    $locale = strtolower(trim((string) lang(array('info' => ''))));
    $methods = array();

    foreach (array_keys(pg_payment_stripe_methods()) as $type) {
        $methods[$type] = (pg_payment_setting('stripe', 'method_' . $type) === '1');
    }

    return array(
        'publishable_key' => trim(pg_payment_setting('stripe', 'publishable_key')),
        'secret_key'      => trim(pg_payment_setting('stripe', 'secret_key')),
        'webhook_secret'  => trim(pg_payment_setting('stripe', 'webhook_secret')),
        'link'            => (pg_payment_setting('stripe', 'link') === '1'),
        'methods'         => $methods,
        'currency'        => strtolower(defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''),
        // The store's Transaction Type: Authorize holds the money, and the
        // operator takes it on Stripe's own screen, as with the classic code.
        'capture'         => (defined('ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE') && (ECOMMERCE_PAYMENT_GATEWAY_TRANSACTION_TYPE == 'Authorize')) ? 'manual' : 'automatic',
        'locale'          => (preg_match('/^[a-z]{2}(-[a-z]{2})?$/', $locale) === 1) ? $locale : 'auto',
    );
}

/**
 * The settings with the currency an order is charged in: the order's
 * charged currency (a market's order), the store's base currency for every
 * other order. Its amounts are already in that currency, so nothing is
 * converted. Pure; giving it its own answer again changes nothing.
 *
 * @param array $settings pg_payment_stripe_settings()
 * @param array $order    the orders row (charged_currency)
 * @return array the settings, currency lowercased
 */
function pg_payment_stripe_order_settings($settings, $order)
{
    $base = isset($settings['currency']) ? (string) $settings['currency'] : '';

    if ($base === '') {
        return $settings;
    }

    $settings['currency'] = strtolower(pg_order_amount_currency(is_array($order) ? $order : array(), $base));

    return $settings;
}

/* ---------------------------------------------------------------------------
   Payment methods beside the card
   --------------------------------------------------------------------------- */

/**
 * The payment methods the store can offer beside the card, by Stripe's
 * payment method type. Each is offered only where the site's base currency
 * is one of its own (the charge is never converted) and only once the store
 * switched it on.
 *
 * @return array type => label (the method's own name), currencies (uppercase
 *               ISO codes it takes), immediate (Stripe knows the result when
 *               the visitor is back; when not, the intent is processing and
 *               the order waits for payment_intent.succeeded), hold (the
 *               payment can be held and taken later: capture_method manual),
 *               step ('redirect': the visitor pays on the bank's or the
 *               service's page and comes back to the checkout's return
 *               address; 'element': the visitor gives the details and accepts
 *               the mandate in the Payment Element and is not sent away;
 *               'page': not in the Payment Element, the checkout draws its
 *               own field and a waiting page follows, see
 *               pg_payment_stripe_blik_offered())
 */
function pg_payment_stripe_methods()
{
    return array(
        'ideal'             => array('label' => 'iDEAL', 'currencies' => array('EUR'), 'immediate' => true, 'hold' => false, 'step' => 'redirect'),
        'bancontact'        => array('label' => 'Bancontact', 'currencies' => array('EUR'), 'immediate' => true, 'hold' => false, 'step' => 'redirect'),
        'eps'               => array('label' => 'EPS', 'currencies' => array('EUR'), 'immediate' => true, 'hold' => false, 'step' => 'redirect'),
        'p24'               => array('label' => 'Przelewy24', 'currencies' => array('EUR', 'PLN'), 'immediate' => true, 'hold' => false, 'step' => 'redirect'),
        'klarna'            => array('label' => 'Klarna', 'currencies' => array('AUD', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'NOK', 'NZD', 'PLN', 'RON', 'SEK', 'USD'), 'immediate' => true, 'hold' => true, 'step' => 'redirect'),
        'afterpay_clearpay' => array('label' => 'Afterpay / Clearpay', 'currencies' => array('AUD', 'CAD', 'EUR', 'GBP', 'NZD', 'USD'), 'immediate' => true, 'hold' => true, 'step' => 'redirect'),
        'sepa_debit'        => array('label' => 'SEPA Direct Debit', 'currencies' => array('EUR'), 'immediate' => false, 'hold' => false, 'step' => 'element'),
        'blik'              => array('label' => 'BLIK', 'currencies' => array('PLN'), 'immediate' => true, 'hold' => false, 'step' => 'page'),
    );
}

/**
 * The payment method types a payment is offered with: the card (and Link
 * when it is offered), then each listed method the store switched on that
 * takes the currency. The Payment Element (prepare()) and the PaymentIntent
 * (authorize()) are both built from it, so they agree, as Stripe requires.
 *
 * A held payment (Transaction type Authorize) keeps only the methods that can
 * be held. A payment that keeps the card for renewals (an order with a
 * recurring line, the renewal itself, the card update) is offered cards
 * only. Pure.
 *
 * @param string $currency  ISO code, any case
 * @param array  $settings  pg_payment_stripe_settings(): link, capture,
 *                          methods (type => bool; none when missing)
 * @param bool   $recurring the payment keeps the card for renewals
 * @return array list of Stripe types
 */
function pg_payment_stripe_method_types($currency, $settings, $recurring = false)
{
    $types = !empty($settings['link']) ? array('card', 'link') : array('card');

    if ($recurring) {
        return $types;
    }

    $switched = (isset($settings['methods']) && is_array($settings['methods'])) ? $settings['methods'] : array();
    $currency = strtoupper(trim((string) $currency));
    $held = (isset($settings['capture']) && ($settings['capture'] === 'manual'));

    foreach (pg_payment_stripe_methods() as $type => $method) {
        // A method the checkout draws itself is never in the Payment Element.
        if (($method['step'] !== 'page') && !empty($switched[$type]) && in_array($currency, $method['currencies'], true) && (!$held || $method['hold'])) {
            $types[] = $type;
        }
    }

    return $types;
}

/**
 * Whether BLIK is offered beside the Payment Element: switched on, the
 * currency is zloty, the payment is taken at once (BLIK cannot be held) and
 * nothing is kept for renewals (BLIK is for one payment). Pure.
 *
 * @param string $currency  ISO code, any case
 * @param array  $settings  pg_payment_stripe_settings()
 * @param bool   $recurring the payment keeps the card for renewals
 * @return bool
 */
function pg_payment_stripe_blik_offered($currency, $settings, $recurring = false)
{
    $methods = pg_payment_stripe_methods();
    $switched = (isset($settings['methods']) && is_array($settings['methods'])) ? $settings['methods'] : array();

    return !$recurring
        && !empty($switched['blik'])
        && in_array(strtoupper(trim((string) $currency)), $methods['blik']['currencies'], true)
        && !(isset($settings['capture']) && ($settings['capture'] === 'manual'));
}

/**
 * The BLIK code as typed: six digits, spaces and dashes between them
 * allowed. Pure.
 *
 * @param mixed $value
 * @return string the six digits, '' when it is not a code
 */
function pg_payment_stripe_blik_code($value)
{
    if (!is_string($value)) {
        return '';
    }

    $digits = preg_replace('/[\s-]+/', '', $value);

    return (preg_match('/^[0-9]{6}$/', (string) $digits) === 1) ? $digits : '';
}

/**
 * The page the visitor waits on while they approve a BLIK payment in their
 * bank's app. Stripe.js reads the intent with its client secret until it is
 * decided (assets/js/payment_hosted.js), then the page goes to the
 * checkout's return address, where complete() reads the intent again; the
 * Continue link does the same without the script. The client secret is only
 * in this page, never in an address or a log. Pure.
 *
 * @param array $step publishable_key, client_secret, locale, return_url,
 *                    script (Stripe.js), bundle (the site's script tags)
 * @return string a whole HTML document
 */
function pg_payment_stripe_blik_step_html($step)
{
    $config = array(
        'driver'          => 'stripe',
        'publishable_key' => (string) $step['publishable_key'],
        'client_secret'   => (string) $step['client_secret'],
        'locale'          => (string) $step['locale'],
        'return_url'      => (string) $step['return_url'],
        // Stripe gives the visitor 60 seconds to approve.
        'seconds'         => 60,
    );
    $json = json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $title = lang('Approve the payment in your bank\'s app');

    return '<!DOCTYPE html>' . "\n"
         . '<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
         . '<title>' . h($title) . '</title>'
         . '<style>body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f5f6f8;color:#212529}'
         . '.pg-payment-step{max-width:28rem;margin:10vh auto 0;padding:2rem 1.5rem;background:#fff;border:1px solid #dee2e6;border-radius:.5rem;text-align:center}'
         . '.pg-payment-step h1{font-size:1.25rem;margin:0 0 .75rem}.pg-payment-step p{margin:0 0 1rem;line-height:1.5}'
         . '.pg-payment-step-count{font-size:2rem;font-weight:600;font-variant-numeric:tabular-nums}.pg-payment-step a{color:#0d6efd}</style>'
         . '</head><body>'
         . '<main class="pg-payment-step" data-pg-payment-step="' . h($json) . '">'
         .   '<h1>' . h($title) . '</h1>'
         .   '<p>' . h(lang('We sent the BLIK payment to your bank. Open your bank\'s app and approve it within a minute. Keep this page open.')) . '</p>'
         .   '<p class="pg-payment-step-count" aria-live="polite">60</p>'
         .   '<p class="small"><a href="' . h($config['return_url']) . '">' . h(lang('Continue')) . '</a></p>'
         . '</main>'
         . '<script src="' . h((string) $step['script']) . '"></script>'
         . (string) $step['bundle']
         . '</body></html>';
}

/**
 * The type of the payment method an intent was paid or tried with: the
 * expanded payment_method's, else the one last_payment_error names (a failed
 * intent no longer has a payment method). Pure.
 *
 * @param array $intent
 * @return string a Stripe type, '' when not known
 */
function pg_payment_stripe_intent_method_type($intent)
{
    foreach (array(isset($intent['payment_method']) ? $intent['payment_method'] : null, isset($intent['last_payment_error']['payment_method']) ? $intent['last_payment_error']['payment_method'] : null) as $method) {
        if (is_array($method) && isset($method['type']) && is_string($method['type']) && ($method['type'] !== '')) {
            return $method['type'];
        }
    }

    return '';
}

/**
 * The visitor's sentence for a payment with one of the listed methods beside
 * the card (pg_payment_stripe_methods()) that was refused or not finished at
 * the bank's or the service's page; '' for a card, Link or a type the driver
 * does not list, which keep the card sentences. Pure.
 *
 * @param string $type a Stripe payment method type
 * @return string
 */
function pg_payment_stripe_method_refused($type)
{
    $methods = pg_payment_stripe_methods();

    if (!is_string($type) || !isset($methods[$type])) {
        return '';
    }

    return lang(array('string' => 'The payment with {var:1} was not completed. Please try again or choose another payment method.', 'vars' => array($methods[$type]['label'])));
}

/**
 * The visitor's sentence for a BLIK payment Stripe refused. Pure.
 *
 * @param string $decline_code last_payment_error.decline_code
 * @param string $code         last_payment_error.code
 * @return string
 */
function pg_payment_stripe_blik_error($decline_code, $code)
{
    switch ((string) $decline_code) {
        case 'code_invalid':
        case 'code_expired':
            return lang('The BLIK code is wrong or has expired. Please get a new code in your bank\'s app and try again.');

        case 'insufficient_funds':
        case 'payment_limit_exceeded':
            return lang('Your bank did not allow this BLIK payment. Please check your account or choose another payment method.');
    }

    if ((string) $code === 'payment_method_provider_timeout') {
        return lang('The BLIK payment was not approved in time. Please get a new code and try again.');
    }

    return lang('The BLIK payment was not approved. Please get a new code and try again, or choose another payment method.');
}

/**
 * The currencies the store charges in: the base currency first, then each
 * switched-on market's currency (an order of a market is charged in it).
 *
 * @return array upper-case ISO codes, each once
 */
function pg_payment_stripe_store_currencies()
{
    $codes = array(pg_order_currency_code(defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''));

    foreach (pg_market_list() as $market) {
        if (!empty($market['enabled'])) {
            $codes[] = pg_order_currency_code($market['currency_code']);
        }
    }

    return array_values(array_unique(array_filter($codes, 'strlen')));
}

/**
 * The switches of the methods beside the card, one a method under the group
 * "Payment methods", each naming its currencies. A method that takes none of
 * the store's currencies (the base one and the markets', chosen on other
 * screens) is drawn off with the reason. Pure.
 *
 * @param string|array $currency the store's currencies (pg_payment_stripe_store_currencies()),
 *                               base first, any case; '' or none when not known
 * @return array pg_payment_fields_normalize() input
 */
function pg_payment_stripe_method_fields($currency)
{
    $store = array();

    foreach ((array) $currency as $code) {
        $code = strtoupper(trim((string) $code));

        if ($code !== '') {
            $store[] = $code;
        }
    }

    $currency = ($store !== array()) ? $store[0] : '';
    $fields = array();

    foreach (pg_payment_stripe_methods() as $type => $method) {
        $currencies = implode(', ', $method['currencies']);
        $help = lang(array('string' => 'Currencies: {var:1}. Turn {var:2} on in the Stripe Dashboard first.', 'vars' => array($currencies, $method['label'])));

        if (!$method['hold']) {
            $help .= ' ' . lang('Not offered while Transaction type is Authorize.');
        }

        if (!$method['immediate']) {
            $help .= ' ' . lang('The payment arrives days later: the order waits for it and is marked paid when Stripe reports it.');
        }

        $field = array(
            'name'  => 'method_' . $type,
            'type'  => 'switch',
            'label' => $method['label'],
            'help'  => $help,
            'group' => ($fields === array()) ? lang('Payment methods') : '',
        );

        if (($store !== array()) && (array_intersect($store, $method['currencies']) === array())) {
            $field['unavailable'] = (count($store) === 1)
                ? lang(array('string' => 'Currencies: {var:1}. Off: the store\'s base currency is {var:2}.', 'vars' => array($currencies, $currency)))
                : lang(array('string' => 'Currencies: {var:1}. Off: the store charges in {var:2}.', 'vars' => array($currencies, implode(', ', $store))));
        }

        $fields[] = $field;
    }

    return $fields;
}

/**
 * How many decimals Stripe counts a currency in: none for the zero-decimal
 * currencies, three for the three-decimal ones, two for every other. ISK and
 * UGX became zero-decimal, but Stripe still takes them as two decimals that
 * are always 00 (5 UGX is 500): two here, whole units in
 * pg_payment_stripe_whole_units().
 *
 * @param string $currency
 * @return int
 */
function pg_payment_stripe_decimals($currency)
{
    $currency = strtolower((string) $currency);

    if (in_array($currency, array('bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'vnd', 'vuv', 'xaf', 'xof', 'xpf'), true)) {
        return 0;
    }

    if (in_array($currency, array('bhd', 'jod', 'kwd', 'omr', 'tnd'), true)) {
        return 3;
    }

    return 2;
}

/**
 * Whether Stripe charges a currency in whole units only: the zero-decimal
 * currencies, and ISK and UGX, whose two-decimal amounts must end in 00.
 * A fraction of such a unit cannot be charged or refunded. Pure.
 *
 * @param string $currency
 * @return bool
 */
function pg_payment_stripe_whole_units($currency)
{
    return (pg_payment_stripe_decimals($currency) === 0) || in_array(strtolower((string) $currency), array('isk', 'ugx'), true);
}

/**
 * Store hundredths as the amount Stripe takes. A three-decimal amount ends in
 * 0, and an ISK or UGX amount in 00, which Stripe requires of those
 * currencies.
 *
 * @param int|float $hundredths
 * @param string    $currency
 * @return int
 */
function pg_payment_stripe_amount($hundredths, $currency)
{
    $hundredths = (int) round((float) $hundredths);

    switch (pg_payment_stripe_decimals($currency)) {
        case 0:
            return (int) round($hundredths / 100);

        case 3:
            return $hundredths * 10;
    }

    return pg_payment_stripe_whole_units($currency) ? (int) round($hundredths / 100) * 100 : $hundredths;
}

/**
 * An amount from Stripe as store hundredths.
 *
 * @param mixed  $amount
 * @param string $currency
 * @return int|null null when it is not a whole number
 */
function pg_payment_stripe_hundredths($amount, $currency)
{
    if (!is_int($amount) && !(is_string($amount) && (preg_match('/^-?[0-9]+$/', $amount) === 1))) {
        return null;
    }

    $amount = (int) $amount;

    switch (pg_payment_stripe_decimals($currency)) {
        case 0:
            return $amount * 100;

        case 3:
            return (int) round($amount / 10);
    }

    return $amount;
}

/**
 * Parameters in Stripe's form encoding: nested arrays as key[sub]=value,
 * true and false as the words.
 *
 * @param array $params
 * @return string
 */
function pg_payment_stripe_encode($params)
{
    $words = function ($value) use (&$words) {
        if (is_array($value)) {
            return array_map($words, $value);
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    };

    return http_build_query(array_map($words, is_array($params) ? $params : array()), '', '&');
}

/**
 * The pg_curl_run() call for one request to Stripe's API.
 *
 * @param string $secret_key
 * @param string $method          GET or POST
 * @param string $path            /v1/...
 * @param array  $params
 * @param string $idempotency_key '' for none
 * @return array method, url, options (pg_curl_run()'s)
 */
function pg_payment_stripe_request_options($secret_key, $method, $path, $params, $idempotency_key)
{
    $method = ($method === 'POST') ? 'POST' : 'GET';
    $query = pg_payment_stripe_encode($params);
    $url = 'https://api.stripe.com' . $path . ((($method === 'GET') && ($query !== '')) ? '?' . $query : '');

    $headers = array(
        'Stripe-Version: ' . pg_payment_stripe_api_version(),
        'Content-Type: application/x-www-form-urlencoded',
    );

    if ($idempotency_key !== '') {
        $headers[] = 'Idempotency-Key: ' . $idempotency_key;
    }

    // A POST always carries its body, '' included, so it goes out as a POST
    // with Content-Length: 0 rather than a bare custom request.
    return array('method' => $method, 'url' => $url, 'options' => array(
        'userpwd'         => $secret_key . ':',
        'headers'         => $headers,
        'body'            => ($method === 'POST') ? $query : null,
        'timeout'         => 60,
        'connect_timeout' => 15,
    ));
}

/**
 * One call to Stripe's API.
 *
 * @param string $secret_key
 * @param string $method          GET or POST
 * @param string $path            /v1/...
 * @param array  $params
 * @param string $idempotency_key '' for none
 * @param int    $timeout         seconds; 0 for the usual wait
 * @return array status (the HTTP status, 0 when Stripe was not reached),
 *               body (the decoded answer, null when it was not JSON),
 *               error (why Stripe was not reached), unsent (true when it was
 *               not reached and nothing had left the server)
 */
function pg_payment_stripe_request($secret_key, $method, $path, $params, $idempotency_key, $timeout = 0)
{
    // pg_curl_run() adds the proxy, the user agent and the TLS settings;
    // Stripe's host is fixed, so no address check.
    $request = pg_payment_stripe_request_options($secret_key, $method, $path, $params, $idempotency_key);

    if ($timeout > 0) {
        $request['options']['timeout'] = $timeout;
        $request['options']['connect_timeout'] = min($timeout, $request['options']['connect_timeout']);
    }

    $call = pg_curl_run($request['method'], $request['url'], $request['options']);

    if (($call['status'] === 0) && ($call['error'] !== '')) {
        $hint = ($call['errno'] !== 0) ? (string) pg_curl_tls_hint($call['errno']) : '';

        return array('status' => 0, 'body' => null, 'error' => trim($call['error'] . ' ' . $hint), 'unsent' => ($call['request_size'] === 0));
    }

    $decoded = json_decode((string) $call['body'], true);

    return array('status' => (int) $call['status'], 'body' => is_array($decoded) ? $decoded : null, 'error' => '');
}

/**
 * Calls Stripe through the given HTTP caller and reads the answer into one
 * shape.
 *
 * @param callable $http     pg_payment_stripe_request() or a stand-in
 * @param array    $settings pg_payment_stripe_settings()
 * @param string   $method
 * @param string   $path
 * @param array    $params
 * @param string   $idempotency_key
 * @return array ok (bool: a 2xx answer with a body), status, body (array),
 *               message (Stripe's or the transport's words), code
 *               (error.decline_code or error.code; 'unreached' when Stripe
 *               did not answer), type (error.type, '' without one), unsent
 *               (bool: the request never left)
 */
function pg_payment_stripe_call($http, $settings, $method, $path, $params = array(), $idempotency_key = '')
{
    $response = call_user_func($http, $settings['secret_key'], $method, $path, $params, $idempotency_key);
    $response = is_array($response) ? $response : array();

    $status = isset($response['status']) ? (int) $response['status'] : 0;
    $body = (isset($response['body']) && is_array($response['body'])) ? $response['body'] : array();
    $error = (isset($body['error']) && is_array($body['error'])) ? $body['error'] : array();

    $message = '';
    if (isset($error['message']) && is_scalar($error['message'])) {
        $message = trim((string) $error['message']);
    } elseif ($status === 0) {
        $message = isset($response['error']) ? trim((string) $response['error']) : '';
    }

    // Stripe not reached at all has a code of its own, so the visitor reads
    // the site's sentence and the log keeps the transport's words.
    $code = ($status === 0) ? 'unreached' : '';
    foreach (array('decline_code', 'code') as $code_key) {
        if (($code === '') && isset($error[$code_key]) && is_scalar($error[$code_key])) {
            $code = trim((string) $error[$code_key]);
        }
    }

    return array(
        'ok'      => ($status >= 200) && ($status < 300) && ($body !== array()) && ($error === array()),
        'status'  => $status,
        'body'    => $body,
        'message' => $message,
        'code'    => $code,
        'type'    => pg_payment_stripe_error_type($error),
        'unsent'  => ($status === 0) && !empty($response['unsent']),
    );
}

/**
 * The type of an error of Stripe: card_error, invalid_request_error,
 * api_error, idempotency_error. Pure.
 *
 * @param array $error error, last_payment_error or last_setup_error
 * @return string '' without one
 */
function pg_payment_stripe_error_type($error)
{
    return (isset($error['type']) && is_string($error['type'])) ? trim($error['type']) : '';
}

/**
 * Creates and confirms a PaymentIntent. A charge whose answer was lost (a
 * timeout, a dropped connection, a server error) is sent once more under the
 * same idempotency key: Stripe answers it with the first one's result, and
 * charges only when the first one never arrived.
 *
 * @param callable $http
 * @param array    $settings
 * @param array    $params
 * @param string   $idempotency_key
 * @return array pg_payment_stripe_call()
 */
function pg_payment_stripe_charge_call($http, $settings, $params, $idempotency_key)
{
    $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/payment_intents', $params, $idempotency_key);

    return pg_payment_stripe_charge_unclear($call)
        ? pg_payment_stripe_call($http, $settings, 'POST', '/v1/payment_intents', $params, $idempotency_key)
        : $call;
}

/**
 * Whether a PaymentIntent waits for a card: nothing was taken with it.
 * A confirmation still under way at Stripe reads the same. Pure.
 *
 * @param array $intent
 * @return bool
 */
function pg_payment_stripe_intent_open($intent)
{
    return in_array($intent['status'] ?? '', array('requires_payment_method', 'requires_confirmation'), true);
}

/**
 * Ends a PaymentIntent that took nothing. One that was taken meanwhile is not
 * given back here: Stripe refuses, and it is asked about again.
 *
 * @param string   $intent_id
 * @param array    $settings
 * @param callable $http
 * @return string '' once it is cancelled, else why it is not
 */
function pg_payment_stripe_end_open($intent_id, $settings, $http)
{
    $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/payment_intents/' . $intent_id . '/cancel', array('cancellation_reason' => 'abandoned'));

    if ($call['ok'] && (($call['body']['status'] ?? '') === 'canceled')) {
        return '';
    }

    return ($call['message'] !== '') ? $call['message'] : 'HTTP ' . $call['status'];
}

/**
 * Ends the open PaymentIntent pg_payment_stripe_earlier_with() found.
 *
 * @param array    $order
 * @param array    $earlier
 * @param array    $settings
 * @param callable $http
 * @return array as pg_payment_stripe_earlier_with(), with nothing open: an
 *               unclear answer while Stripe does not end it
 */
function pg_payment_stripe_open_ended($order, $earlier, $settings, $http)
{
    $intent_id = (string) $earlier['open']['id'];
    $refusal = pg_payment_stripe_end_open($intent_id, $settings, $http);
    $earlier['open'] = null;

    if ($refusal !== '') {
        $earlier['answer'] = pg_payment_earlier_unknown('Stripe', (int) pg_payment_stripe_order_value($order, 'id'), $intent_id, $refusal);
    }

    return $earlier;
}

/**
 * Whether an open PaymentIntent is what a new one would be. One made for a
 * Customer is not: the new card has a Customer of its own. Pure.
 *
 * @param array $intent
 * @param array $params what the new one would be created with
 * @return bool
 */
function pg_payment_stripe_open_fits($intent, $params)
{
    $types = is_array($intent['payment_method_types'] ?? null) ? $intent['payment_method_types'] : array();
    $wanted = $params['payment_method_types'];
    sort($types);
    sort($wanted);

    return ((int) ($intent['amount'] ?? 0) === $params['amount'])
        && (strtolower((string) ($intent['currency'] ?? '')) === $params['currency'])
        && ((string) ($intent['capture_method'] ?? '') === ($params['capture_method'] ?? 'automatic'))
        && empty($intent['customer']) && empty($intent['setup_future_usage'])
        && !isset($params['customer']) && ($types === $wanted);
}

/**
 * Pays an order in two calls: the PaymentIntent is created, the order keeps
 * its id ($payment['opened']), and only then is it confirmed. Whatever
 * happens to the second answer, the next try finds the payment by that id.
 *
 * @param array      $order
 * @param int        $amount    hundredths
 * @param array      $payment   opened, dropped: pg_payment_order_keeps()
 * @param array      $params    what the intent is created with
 * @param array      $confirm   what it is confirmed with
 * @param array      $keys      create, confirm: the calls' idempotency keys,
 *                              the second one completed with the intent's id
 * @param array|null $open      the order's open intent, taken again when it fits
 * @param callable   $words     what the visitor reads of a refused call: (call)
 * @param array      $settings
 * @param callable   $http
 * @param array      $page_step pg_payment_stripe_intent_answer()
 * @return array an answer
 */
function pg_payment_stripe_pay_with($order, $amount, $payment, $params, $confirm, $keys, $open, $words, $settings, $http, $page_step = array())
{
    $refused = function ($call) use ($order, $words) {
        return pg_payment_stripe_refused($order, $words($call), $call['message'], $call['code'], array(), $call['type']);
    };
    $intent_id = '';

    if ($open !== null) {
        if (pg_payment_stripe_open_fits($open, $params)) {
            $intent_id = (string) $open['id'];
        } else {
            $ended = pg_payment_stripe_open_ended($order, array('open' => $open, 'answer' => null), $settings, $http);

            if ($ended['answer'] !== null) {
                return $ended['answer'];
            }
        }
    }

    $made = ($intent_id === '');

    if ($made) {
        $call = pg_payment_stripe_charge_call($http, $settings, $params, $keys['create']);

        // An idempotency_error says that this token was sent before with other
        // values, not how that payment went.
        if ($call['type'] === 'idempotency_error') {
            return pg_payment_stripe_charge_unanswered($order, $call);
        }

        if (!$call['ok']) {
            return $refused($call);
        }

        $intent_id = (isset($call['body']['id']) && is_string($call['body']['id']) && (preg_match('/^pi_[A-Za-z0-9]{1,250}$/D', $call['body']['id']) === 1)) ? $call['body']['id'] : '';

        // Nothing is confirmed that is not what was asked for.
        if (($intent_id === '') || ((int) ($call['body']['amount'] ?? 0) !== $params['amount'])
            || (strtolower((string) ($call['body']['currency'] ?? '')) !== $params['currency'])) {
            if ($intent_id !== '') {
                pg_payment_stripe_end_open($intent_id, $settings, $http);
            }

            return pg_payment_stripe_refused($order, lang('The payment was not accepted.'), 'PaymentIntent ' . ($intent_id !== '' ? $intent_id : '(none)') . ' does not match the order', '');
        }
    }

    // An order that does not keep the payment is not charged with it.
    if (isset($payment['opened']) && ($payment['opened']($intent_id) === false)) {
        pg_payment_stripe_end_open($intent_id, $settings, $http);

        return pg_payment_failure(pg_payment_wait_busy_sentence());
    }

    $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/payment_intents/' . $intent_id . '/confirm', $confirm, $keys['confirm'] . sha1($intent_id . '|' . $keys['create']));

    // The answer was lost, or the payment is past being confirmed (an earlier
    // confirmation arrived after all): it is asked about, never sent again.
    if (pg_payment_stripe_charge_unclear($call) || ($call['type'] === 'idempotency_error') || in_array($call['code'], array('payment_intent_unexpected_state', 'lock_timeout'), true)) {
        $read = pg_payment_stripe_read_intent($intent_id, $settings, $http);

        // Open: the confirmation may still be on its way, unless this new
        // intent already says that its card was refused.
        if (!$read['ok'] || (pg_payment_stripe_intent_open($read['body']) && (!$made || empty($read['body']['last_payment_error'])))) {
            return pg_payment_stripe_charge_unanswered($order, $call);
        }

        $call = $read;
    }

    $answer = $call['ok'] ? pg_payment_stripe_intent_answer($order, $amount, $call['body'], $settings, $http, true, $page_step) : $refused($call);

    // A definite refusal leaves the order as it was before the payment. A
    // request that never left keeps the intent for the next try.
    if (empty($answer['success']) && empty($answer['unclear']) && !$call['unsent'] && isset($payment['dropped'])
        && (!empty($answer['raw']['ended']) || (pg_payment_stripe_end_open($intent_id, $settings, $http) === ''))) {
        $payment['dropped']($intent_id);
    }

    return $answer;
}

/**
 * Whether a charge (or a refund) that did not succeed may still have moved the money: no
 * answer to a request that left the server, a server error, a 2xx that
 * cannot be read, or the same charge still running at Stripe. Pure.
 *
 * @param array $call pg_payment_stripe_call()
 * @return bool
 */
function pg_payment_stripe_charge_unclear($call)
{
    if ($call['ok']) {
        return false;
    }

    return (($call['status'] === 0) && !$call['unsent'])
        || ($call['status'] >= 500)
        || (($call['status'] >= 200) && ($call['status'] < 300))
        || ($call['code'] === 'idempotency_key_in_use');
}

/**
 * The answer for a charge nobody knows the result of: the visitor is asked
 * not to pay again, and the log sends the staff to Stripe's own screen.
 *
 * @param array $order
 * @param array $call pg_payment_stripe_call()
 * @return array
 */
function pg_payment_stripe_charge_unanswered($order, $call)
{
    return array(
        'success' => false,
        'unclear' => true,
        'error'   => lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.'),
        'log'     => array(pg_log_lang(array('string' => '{var:1} did not answer the payment of order #{var:2} ({var:3}): the money may have been taken. Look for the payment on {var:1}\'s own screen before the customer pays again.', 'vars' => array('Stripe', (int) pg_payment_stripe_order_value($order, 'id'), ($call['message'] !== '') ? $call['message'] : 'HTTP ' . $call['status'])))),
        'raw'     => array('message' => $call['message'], 'code' => $call['code']),
    );
}

/**
 * The sentence the visitor reads for a refused payment: one of the site's own
 * for the common reasons, Stripe's words for any other card error, which are
 * written for the card's owner. The words of every other type are about the
 * request or the shop's account, so the visitor reads the general sentence.
 * Pure.
 *
 * @param string $code    a decline code or error code
 * @param string $message Stripe's message
 * @param string $type    the error's type, '' without one
 * @return string
 */
function pg_payment_stripe_visitor_error($code, $message, $type)
{
    $known = pg_payment_stripe_known_error($code);

    if ($known !== '') {
        return $known;
    }

    return (($type === 'card_error') && ($message !== '')) ? $message : lang('The payment was not accepted.');
}

/**
 * The site's own sentence for a common reason. Pure.
 *
 * @param string $code a decline code or error code
 * @return string '' for any other code
 */
function pg_payment_stripe_known_error($code)
{
    switch ((string) $code) {
        case 'unreached':
            return lang('The payment service could not be reached.');

        case 'insufficient_funds':
            return lang('Your card has insufficient funds.');

        case 'expired_card':
            return lang('Your card has expired.');

        case 'incorrect_cvc':
        case 'invalid_cvc':
            return lang('Your card\'s security code is incorrect.');

        case 'incorrect_number':
        case 'invalid_number':
            return lang('Your card number is incorrect.');

        case 'processing_error':
            return lang('An error occurred while processing your card. Please try again.');

        case 'authentication_required':
        case 'payment_intent_authentication_failure':
        case 'setup_intent_authentication_failure':
            return lang('Your card could not be verified. Please try again or use another card.');

        case 'card_declined':
        case 'generic_decline':
        case 'do_not_honor':
            return lang('Your card was declined.');
    }

    return '';
}

/**
 * What stands in the brackets of a log line: the error's code, else its type.
 * Pure.
 *
 * @param string $code
 * @param string $type
 * @return string '' when there is neither
 */
function pg_payment_stripe_log_code($code, $type)
{
    $code = ($code !== '') ? $code : $type;

    return ($code !== '') ? ' (' . $code . ')' : '';
}

/**
 * The sentence the visitor reads for a call Stripe refused. A refusal of the
 * shop's key, which no card or second try helps, is told without Stripe's
 * words: those are the shop's, in the log and in raw. Pure.
 *
 * @param array $call  pg_payment_stripe_call() or pg_payment_stripe_customer_with()
 * @param bool  $setup a card was to be kept, not a payment made
 * @return string '' only for $setup, as pg_payment_stripe_setup_error()
 */
function pg_payment_stripe_call_error($call, $setup = false)
{
    if (pg_payment_stripe_key_fault($call)) {
        return lang('This payment method is not available.');
    }

    return $setup
        ? pg_payment_stripe_setup_error($call['code'], $call['message'], $call['type'])
        : pg_payment_stripe_visitor_error($call['code'], $call['message'], $call['type']);
}

/**
 * The sentence the visitor reads for an exception of the bundled Stripe
 * library (Stripe (classic)), by the same rule as a call of this driver. Pure.
 *
 * @param Exception $exception
 * @return string
 */
function pg_payment_stripe_classic_error($exception)
{
    if ($exception instanceof Stripe_ApiConnectionError) {
        return pg_payment_stripe_known_error('unreached');
    }

    $status = ($exception instanceof Stripe_Error) ? (int) $exception->getHttpStatus() : 0;

    // Without an answer the words are the library's own (no key, for one).
    if ($status === 0) {
        return lang('The payment was not accepted.');
    }

    $answer = array('status' => $status, 'body' => $exception->getJsonBody());

    return pg_payment_stripe_call_error(pg_payment_stripe_call(function () use ($answer) {
        return $answer;
    }, array('secret_key' => ''), '', ''));
}

/**
 * Whether Stripe refused a call over the shop's key: pg_payment_stripe_keys_raw(),
 * or a live key asked about an object of test mode, which a renewal does not
 * count as the key's fault but which names the key all the same. Pure.
 *
 * @param array $call
 * @return bool
 */
function pg_payment_stripe_key_fault($call)
{
    return (pg_payment_stripe_keys_raw($call) !== array())
        || (($call['code'] === 'resource_missing') && (stripos($call['message'], 'exists in test mode, but a live mode key') !== false));
}

/**
 * A refused payment's answer, with the line the activity log keeps.
 *
 * @param array  $order
 * @param string $error   the visitor's sentence
 * @param string $message Stripe's words, for the log
 * @param string $code
 * @param array  $state   what to keep waiting with (empty ends the wait)
 * @param string $type    the error's type, for the log when it has no code
 * @return array
 */
function pg_payment_stripe_refused($order, $error, $message, $code, $state = array(), $type = '')
{
    $order_id = (int) pg_payment_stripe_order_value($order, 'id');
    $detail = ($message !== '') ? $message : $error;

    return array(
        'success' => false,
        'error'   => $error,
        'state'   => $state,
        'log'     => array(pg_log_lang(array('string' => 'Stripe payment for order #{var:1} was not accepted: {var:2}{var:3}.', 'vars' => array($order_id, $detail, pg_payment_stripe_log_code($code, $type))))),
        'raw'     => array('message' => $message, 'code' => $code),
    );
}

/**
 * One value of the orders row, '' when the row does not have it.
 *
 * @param array  $order
 * @param string $name
 * @return string
 */
function pg_payment_stripe_order_value($order, $name)
{
    return (is_array($order) && isset($order[$name]) && is_scalar($order[$name])) ? (string) $order[$name] : '';
}

/**
 * A card brand as the order screens have always named it.
 *
 * @param string $brand Stripe's card.brand
 * @return string
 */
function pg_payment_stripe_card_brand($brand)
{
    $names = array(
        'visa'       => 'Visa',
        'mastercard' => 'MasterCard',
        'amex'       => 'American Express',
        'diners'     => 'Diners Club',
        'discover'   => 'Discover Card',
        'jcb'        => 'JCB',
        'unionpay'   => 'UnionPay',
        'cartes_bancaires' => 'Cartes Bancaires',
    );

    $brand = strtolower(trim((string) $brand));

    return isset($names[$brand]) ? $names[$brand] : (($brand !== '' && $brand !== 'unknown') ? ucfirst($brand) : '');
}

/**
 * The name of the method that paid when it is not a card: the label of
 * pg_payment_stripe_methods() (iDEAL, Klarna, SEPA Direct Debit, BLIK, ...),
 * "Link" for Stripe's Link; '' for a card, a type the driver does not list or
 * a payment_method that was not expanded. The names are the services' own,
 * kept untranslated. Pure.
 *
 * @param array|string $payment_method the intent's payment_method
 * @return string
 */
function pg_payment_stripe_paid_method_name($payment_method)
{
    $type = (is_array($payment_method) && isset($payment_method['type']) && is_string($payment_method['type'])) ? $payment_method['type'] : '';

    if ($type === 'link') {
        return 'Link';
    }

    $methods = pg_payment_stripe_methods();

    return isset($methods[$type]) ? $methods[$type]['label'] : '';
}

/**
 * The names pg_payment_stripe_paid_method_name() can answer: what an order
 * keeps in card_type when a method other than a card paid. Pure.
 *
 * @return array
 */
function pg_payment_stripe_paid_method_names()
{
    $names = array('Link');

    foreach (pg_payment_stripe_methods() as $method) {
        $names[] = $method['label'];
    }

    return $names;
}

/**
 * The name of the method that paid, as far as a webhook's PaymentIntent
 * shows it without a call: its expanded payment_method, else the one type
 * of an intent that lists a single type (BLIK's always does). '' for a card
 * or when the event does not tell (several types, the method left as an
 * id). Pure.
 *
 * @param array $intent the event's PaymentIntent
 * @return string
 */
function pg_payment_stripe_event_method_name($intent)
{
    $method = isset($intent['payment_method']) ? $intent['payment_method'] : '';
    $name = pg_payment_stripe_paid_method_name($method);

    if (($name !== '') || is_array($method)) {
        return $name;
    }

    $types = (isset($intent['payment_method_types']) && is_array($intent['payment_method_types'])) ? array_values($intent['payment_method_types']) : array();

    return ((count($types) === 1) && is_string($types[0])) ? pg_payment_stripe_paid_method_name(array('type' => $types[0])) : '';
}

/**
 * The card details an order keeps, from a PaymentIntent whose payment_method
 * was expanded. When a method other than a card paid, card_brand is that
 * method's name (the order keeps it where it keeps a card's brand) and the
 * card fields are empty.
 *
 * @param array $intent
 * @return array card_brand, card_last4, card_exp_month, card_exp_year
 */
function pg_payment_stripe_card_details($intent)
{
    $method = pg_payment_stripe_paid_method_name(isset($intent['payment_method']) ? $intent['payment_method'] : '');

    if ($method !== '') {
        return array('card_brand' => $method, 'card_last4' => '', 'card_exp_month' => '', 'card_exp_year' => '');
    }

    $card = (isset($intent['payment_method']['card']) && is_array($intent['payment_method']['card'])) ? $intent['payment_method']['card'] : array();

    return array(
        'card_brand'     => pg_payment_stripe_card_brand(isset($card['brand']) ? $card['brand'] : ''),
        'card_last4'     => isset($card['last4']) ? (string) $card['last4'] : '',
        'card_exp_month' => isset($card['exp_month']) ? (string) $card['exp_month'] : '',
        'card_exp_year'  => isset($card['exp_year']) ? (string) $card['exp_year'] : '',
    );
}

/* ---------------------------------------------------------------------------
   Operations
   --------------------------------------------------------------------------- */

/**
 * What the checkout page needs to draw the Payment Element.
 *
 * @param array $order
 * @param int   $amount   hundredths the card would be charged; 0 for the form
 *                        that only saves a card (save_card())
 * @param array $settings pg_payment_stripe_settings()
 * @return array an answer: client = script (Stripe.js, loaded from Stripe as
 *               Stripe requires), publishable_key, amount (Stripe's units),
 *               currency, payment_method_types (pg_payment_stripe_method_types()),
 *               capture_method, locale; setup_future_usage for an order with
 *               a recurring line. For an amount of 0: mode 'setup' and no
 *               amount, capture method or setup_future_usage
 */
function pg_payment_stripe_prepare_with($order, $amount, $settings)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);
    if (($settings['publishable_key'] === '') || ($settings['secret_key'] === '') || ($settings['currency'] === '')) {
        return pg_payment_failure(lang('This payment method is not available.'));
    }

    // Nothing is charged: the Payment Element in setup mode, which takes no
    // amount and only the methods a renewal can charge (save_card()).
    if (is_numeric($amount) && ((int) round((float) $amount) === 0)) {
        return array('success' => true, 'client' => array(
            'script'               => 'https://js.stripe.com/v3/',
            'publishable_key'      => $settings['publishable_key'],
            'mode'                 => 'setup',
            'currency'             => $settings['currency'],
            'payment_method_types' => pg_payment_stripe_method_types($settings['currency'], $settings, true),
            'locale'               => $settings['locale'],
            'blik'                 => false,
        ));
    }

    $units = pg_payment_stripe_amount($amount, $settings['currency']);

    if ($units <= 0) {
        return pg_payment_failure(lang('No payment is required for this order.'));
    }

    $client = array(
        'script'               => 'https://js.stripe.com/v3/',
        'publishable_key'      => $settings['publishable_key'],
        'amount'               => $units,
        'currency'             => $settings['currency'],
        // The intent is created with the same types (authorize()).
        'payment_method_types' => pg_payment_stripe_method_types($settings['currency'], $settings, is_array($order) && !empty($order['recurring'])),
        // The Payment Element must be built with the capture method the
        // intent is created with (authorize()), or Stripe refuses the
        // confirmation.
        'capture_method'       => $settings['capture'],
        'locale'               => $settings['locale'],
    );

    // An order with a recurring line keeps the card for its renewals; the
    // Payment Element must say so too, or Stripe refuses the confirmation
    // token for an intent with setup_future_usage.
    if (is_array($order) && !empty($order['recurring'])) {
        $client['setup_future_usage'] = 'off_session';
    }

    // BLIK beside the Payment Element, only where the page can show the
    // waiting step that follows it (the checkout says so with page_step).
    $client['blik'] = is_array($order) && !empty($order['page_step'])
        && pg_payment_stripe_blik_offered($settings['currency'], $settings, !empty($order['recurring']));

    return array('success' => true, 'client' => $client);
}

/**
 * Charges (or holds) the order's total with the ConfirmationToken the
 * Payment Element made (pg_payment_stripe_pay_with()).
 *
 * @param array    $order    orders row
 * @param int      $amount   hundredths: the order total
 * @param array    $payment  token (the ConfirmationToken's id), return_url,
 *                           recurring (the order has a recurring line: a
 *                           Customer is made and the card kept for it),
 *                           customer_id (the store's user id, 0 for a guest),
 *                           opened, dropped (pg_payment_order_keeps())
 * @param array    $settings pg_payment_stripe_settings()
 * @param callable $http
 * @return array an answer: paid, authorized, pending, or redirect to the
 *               card's 3-D Secure page with state for complete(); card_ref
 *               when the card was kept
 */
function pg_payment_stripe_authorize_with($order, $amount, $payment, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);
    if (($settings['secret_key'] === '') || ($settings['currency'] === '')) {
        return pg_payment_failure(lang('This payment method is not available.'));
    }

    // A payment this order was sent away with may have been taken though the
    // visitor's return could not read it: it is asked about before another
    // one is made.
    $earlier = pg_payment_stripe_earlier_with($order, $amount, $settings, $http);

    if ($earlier['answer'] !== null) {
        return $earlier['answer'];
    }

    $answer = pg_payment_stripe_charge_with($order, $amount, $payment, $settings, $http, $earlier['open']);
    $answer['log'] = array_merge($earlier['log'], (isset($answer['log']) && is_array($answer['log'])) ? $answer['log'] : array());

    return $answer;
}

/**
 * What became of the PaymentIntent an order still incomplete keeps from an
 * earlier attempt (written before its card is confirmed).
 *
 * One taken, held or processing for the order's total pays the order: the
 * visitor is not charged again. One for another total is given back, and one
 * still waiting at the bank is cancelled, so that it cannot be paid later
 * beside the new payment. One still waiting for a card is given to the
 * caller, which takes it again or ends it. One that was refunded or
 * cancelled, or that is not this order's, is left alone. When Stripe does not
 * say, nothing new is charged.
 *
 * @param array    $order    orders row (status, transaction_id, total)
 * @param int      $amount   hundredths the order totals now
 * @param array    $settings
 * @param callable $http
 * @return array answer (what authorize() answers, null to go on with a new
 *               payment), open (the intent that waits for a card, or null),
 *               log (lines for the activity log)
 */
function pg_payment_stripe_earlier_with($order, $amount, $settings, $http)
{
    $go_on = array('answer' => null, 'open' => null, 'log' => array());
    $intent_id = pg_payment_stripe_order_value($order, 'transaction_id');
    $order_id = pg_payment_stripe_order_value($order, 'id');

    if ((pg_payment_stripe_order_value($order, 'status') !== 'incomplete') || (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $intent_id) !== 1)) {
        return $go_on;
    }

    $call = pg_payment_stripe_call($http, $settings, 'GET', '/v1/payment_intents/' . $intent_id, array('expand' => array('payment_method', 'latest_charge.balance_transaction')));

    if (!$call['ok']) {
        // The payment is not on this account (the keys were changed). Any
        // other refusal, of the keys for one, says nothing of the payment.
        if ($call['status'] === 404) {
            return $go_on;
        }

        return array('answer' => array('unclear' => true) + pg_payment_stripe_refused($order, lang('The payment service could not be reached.'), $call['message'], $call['code'], array(
            'payment_intent' => $intent_id,
            'order_id'       => $order_id,
            'amount'         => (int) pg_payment_stripe_order_value($order, 'total'),
        ), $call['type']), 'log' => array()) + $go_on;
    }

    $intent = $call['body'];
    $status = (isset($intent['status']) && is_string($intent['status'])) ? $intent['status'] : '';

    if (!isset($intent['metadata']['order_id']) || ((string) $intent['metadata']['order_id'] !== $order_id)) {
        return $go_on;
    }

    // A refunded payment stays "succeeded" on Stripe; its charge says so.
    $charge = (isset($intent['latest_charge']) && is_array($intent['latest_charge'])) ? $intent['latest_charge'] : array();

    if (($status === 'succeeded') && (!isset($charge['amount_refunded']) || ((int) $charge['amount_refunded'] > 0) || !empty($charge['refunded']))) {
        return $go_on;
    }

    if (in_array($status, array('succeeded', 'requires_capture', 'processing'), true)
        && isset($intent['amount'], $intent['currency'])
        && ((int) $intent['amount'] === pg_payment_stripe_amount($amount, $settings['currency']))
        && (strtolower((string) $intent['currency']) === $settings['currency'])) {
        $answer = pg_payment_stripe_intent_answer($order, $amount, $intent, $settings, $http, false);
        $answer['log'] = array(pg_log_lang(array('string' => 'Order #{var:1} was already paid by payment {var:2}, whose result had not reached the store: it was not charged again.', 'vars' => array((int) $order_id, $intent_id))));

        return array('answer' => $answer) + $go_on;
    }

    if (in_array($status, array('succeeded', 'requires_capture', 'processing', 'requires_action'), true)) {
        $void = pg_payment_stripe_void_with($intent_id, $settings, $http);

        // The money may still be there: nothing new is started beside it.
        if (!$void['cancelled']) {
            return array('answer' => pg_payment_earlier_kept($order_id, $void['log'], $void['message'])) + $go_on;
        }

        return array('log' => $void['log']) + $go_on;
    }

    if (pg_payment_stripe_intent_open($intent)) {
        return array('open' => array('id' => $intent_id) + $intent) + $go_on;
    }

    if ($status === 'canceled') {
        return $go_on;
    }

    // A state this driver does not know says nothing of the money.
    return array('answer' => pg_payment_earlier_unknown('Stripe', (int) $order_id, $intent_id, 'PaymentIntent ' . ($status !== '' ? $status : '(no status)'))) + $go_on;
}

/**
 * What Stripe says of an order's PaymentIntent, with nothing cancelled or
 * given back (pg_payment_<key>_look() in driver.php). A debit under way, a
 * voucher or a transfer the buyer still has to pay waits however long it
 * takes: Stripe itself ends one that ran out. A step on the bank's page or in
 * its app that nobody finished ends with pg_payment_look_seconds().
 *
 * @param array    $order
 * @param int      $amount   hundredths the order totals now
 * @param array    $settings the order's own; time
 * @param callable $http
 * @return array an answer: paid, authorized, waiting, none, or a failure
 */
function pg_payment_stripe_look_with($order, $amount, $settings, $http)
{
    $none = array('success' => true, 'status' => 'none');
    $waiting = array('success' => true, 'status' => 'waiting');
    $intent_id = pg_payment_stripe_order_value($order, 'transaction_id');
    $order_id = pg_payment_stripe_order_value($order, 'id');

    if ((pg_payment_stripe_order_value($order, 'status') !== 'incomplete') || (preg_match('/^pi_[A-Za-z0-9]{1,250}$/D', $intent_id) !== 1)) {
        return $none;
    }

    $call = pg_payment_stripe_call($http, $settings, 'GET', '/v1/payment_intents/' . $intent_id, array('expand' => array('payment_method', 'latest_charge.balance_transaction')));

    if (!$call['ok']) {
        return ($call['status'] === 404) ? $none : pg_payment_earlier_unknown('Stripe', (int) $order_id, $intent_id, $call['message']);
    }

    $intent = $call['body'];
    $status = (isset($intent['status']) && is_string($intent['status'])) ? $intent['status'] : '';

    if ($status === '') {
        return pg_payment_earlier_unknown('Stripe', (int) $order_id, $intent_id, '');
    }

    if (!isset($intent['metadata']['order_id']) || ((string) $intent['metadata']['order_id'] !== $order_id)) {
        return $none;
    }

    if ($status === 'processing') {
        return $waiting;
    }

    if ($status === 'requires_action') {
        $type = (isset($intent['next_action']['type']) && is_string($intent['next_action']['type'])) ? $intent['next_action']['type'] : '';
        $by_clock = in_array($type, array('', 'redirect_to_url', 'use_stripe_sdk', 'blik_authorize', 'wechat_pay_display_qr_code', 'cashapp_handle_redirect_or_display_qr_code', 'swish_handle_redirect_or_display_qr_code', 'alipay_handle_redirect'), true);
        $since = isset($intent['created']) ? (int) $intent['created'] : (int) $settings['time'];

        return ($by_clock && ((int) $settings['time'] - $since >= pg_payment_look_seconds())) ? $none + array('raw' => array('withdraw' => true)) : $waiting;
    }

    // Took nothing. One whose confirmation Stripe has not answered may still
    // be on its way: whoever finds the order free ends it there first.
    if (pg_payment_stripe_intent_open($intent)) {
        return empty($intent['last_payment_error']) ? $none + array('raw' => array('withdraw' => true)) : $none;
    }

    if ($status === 'canceled') {
        return $none;
    }

    if (!in_array($status, array('succeeded', 'requires_capture'), true)) {
        return pg_payment_earlier_unknown('Stripe', (int) $order_id, $intent_id, 'PaymentIntent ' . $status);
    }

    $charge = (isset($intent['latest_charge']) && is_array($intent['latest_charge'])) ? $intent['latest_charge'] : array();

    if (($status === 'succeeded') && !empty($charge['refunded'])) {
        return $none;
    }

    if ((($status === 'succeeded') && ((int) ($charge['amount_refunded'] ?? 0) > 0))
        || !isset($intent['amount'], $intent['currency'])
        || ((int) $intent['amount'] !== pg_payment_stripe_amount($amount, $settings['currency']))
        || (strtolower((string) $intent['currency']) !== $settings['currency'])) {
        return $waiting;
    }

    $answer = pg_payment_stripe_intent_answer($order, $amount, $intent, $settings, $http, false);

    if (!empty($answer['success'])) {
        $answer['log'] = array(pg_log_lang(array('string' => 'Order #{var:1} was already paid by payment {var:2}, whose result had not reached the store: it was not charged again.', 'vars' => array((int) $order_id, $intent_id))));
    }

    return $answer;
}

/**
 * Makes the new payment of pg_payment_stripe_authorize_with().
 *
 * @param array    $order
 * @param int      $amount
 * @param array    $payment
 * @param array    $settings the order's own (pg_payment_stripe_order_settings())
 * @param callable $http
 * @param array|null $open   the order's intent that still waits for a card
 * @return array an answer
 */
function pg_payment_stripe_charge_with($order, $amount, $payment, $settings, $http, $open = null)
{
    // A BLIK code the checkout drew its own field for takes the place of the
    // Payment Element's token.
    if (is_array($payment) && isset($payment['blik_code']) && is_string($payment['blik_code']) && (trim($payment['blik_code']) !== '')) {
        return pg_payment_stripe_blik_authorize_with($order, $amount, $payment, $settings, $http, $open);
    }

    $token = (is_array($payment) && isset($payment['token']) && is_string($payment['token'])) ? trim($payment['token']) : '';

    if (preg_match('/^ctoken_[A-Za-z0-9_]{1,250}$/', $token) !== 1) {
        return pg_payment_failure(lang('Please enter your card details.'));
    }

    $order_id = pg_payment_stripe_order_value($order, 'id');
    $units = pg_payment_stripe_amount($amount, $settings['currency']);

    if (($order_id === '') || ($units <= 0)) {
        return pg_payment_failure(lang('The payment was not accepted.'));
    }

    $params = array(
        'amount'               => $units,
        'currency'             => $settings['currency'],
        'payment_method_types' => pg_payment_stripe_method_types($settings['currency'], $settings, !empty($payment['recurring'])),
        'capture_method'       => $settings['capture'],
        'metadata'             => array(
            'order_id'       => $order_id,
            'reference_code' => pg_payment_stripe_order_value($order, 'reference_code'),
        ),
    );
    $confirm = array(
        'confirmation_token' => $token,
        // The checkout follows an address (redirect_to_url), never a step
        // Stripe.js would have to show in the page.
        'use_stripe_sdk'     => false,
        // The charge's balance transaction carries the fee Stripe kept.
        'expand'             => array('payment_method', 'latest_charge.balance_transaction'),
    );

    // The billing e-mail as the description, as the classic Stripe code sends.
    $description = pg_payment_stripe_order_value($order, 'billing_email_address');

    if ($description !== '') {
        $params['description'] = $description;
    }

    $return_url = (isset($payment['return_url']) && is_string($payment['return_url'])) ? $payment['return_url'] : '';

    if ($return_url !== '') {
        $confirm['return_url'] = $return_url;
    }

    if (!empty($payment['recurring'])) {
        $customer = pg_payment_stripe_customer_with($order, $payment, $token, $settings, $http);

        if (!$customer['ok']) {
            return pg_payment_stripe_refused($order, pg_payment_stripe_call_error($customer), $customer['message'], $customer['code'], array(), $customer['type']);
        }

        $params['customer'] = $customer['id'];
        $params['setup_future_usage'] = 'off_session';
    }

    // A second post of the same token (a double click, a retried request) is
    // the same request to Stripe, which answers it with the first result
    // instead of charging again.
    return pg_payment_stripe_pay_with($order, $amount, $payment, $params, $confirm,
        array('create' => 'pg-pi-' . sha1($order_id . '|' . $token . '|' . $units), 'confirm' => 'pg-pi-confirm-'),
        $open, 'pg_payment_stripe_call_error', $settings, $http);
}

/**
 * Pays the order's total with BLIK: the intent is created, then confirmed with
 * the code the visitor typed. Stripe answers it waiting for the visitor's
 * approval in the bank's app (requires_action, blik_authorize), and the
 * answer is the page they wait on. The code is sent to Stripe only: it is
 * never kept or logged.
 *
 * @param array    $order
 * @param int      $amount   hundredths: the order total
 * @param array    $payment  blik_code, return_url, recurring, opened, dropped
 * @param array    $settings
 * @param callable $http
 * @param array|null $open   the order's intent that still waits for a payment
 * @return array an answer: redirect with html (the waiting page) and state
 *               for complete(); paid when Stripe has the result at once
 */
function pg_payment_stripe_blik_authorize_with($order, $amount, $payment, $settings, $http, $open = null)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);
    $return_url = (isset($payment['return_url']) && is_string($payment['return_url'])) ? $payment['return_url'] : '';

    if (!pg_payment_stripe_blik_offered($settings['currency'], $settings, !empty($payment['recurring'])) || ($return_url === '') || ($settings['publishable_key'] === '')) {
        return pg_payment_failure(lang('This payment method is not available.'));
    }

    $code = pg_payment_stripe_blik_code($payment['blik_code']);

    if ($code === '') {
        return pg_payment_failure(lang('Please enter the six-digit BLIK code from your bank\'s app.'));
    }

    $order_id = pg_payment_stripe_order_value($order, 'id');
    $units = pg_payment_stripe_amount($amount, $settings['currency']);

    if (($order_id === '') || ($units <= 0)) {
        return pg_payment_failure(lang('The payment was not accepted.'));
    }

    $method_data = array('type' => 'blik');
    $email = pg_payment_stripe_order_value($order, 'billing_email_address');

    if ($email !== '') {
        $method_data['billing_details'] = array('email' => $email);
    }

    $params = array(
        'amount'                 => $units,
        'currency'               => $settings['currency'],
        'payment_method_types'   => array('blik'),
        'metadata'               => array(
            'order_id'       => $order_id,
            'reference_code' => pg_payment_stripe_order_value($order, 'reference_code'),
        ),
    );
    $confirm = array(
        'payment_method_data'    => $method_data,
        'payment_method_options' => array('blik' => array('code' => $code)),
        'expand'                 => array('payment_method', 'latest_charge.balance_transaction'),
    );

    if ($email !== '') {
        $params['description'] = $email;
    }

    // A refusal of the payment itself (402) is BLIK's: the code is a decline
    // code or an error code, and BLIK's sentences take either. Anything else
    // (Stripe not reached, a request it would not take) keeps the general
    // sentence.
    $words = function ($call) {
        return (($call['status'] === 402) || in_array($call['code'], array('code_invalid', 'code_expired'), true))
            ? pg_payment_stripe_blik_error($call['code'], $call['code'])
            : pg_payment_stripe_call_error($call);
    };

    // A code is used once: the same code posted twice is the same request,
    // which Stripe answers with the first result.
    return pg_payment_stripe_pay_with($order, $amount, $payment, $params, $confirm,
        array('create' => 'pg-pi-blik-' . sha1($order_id . '|' . $code . '|' . $units), 'confirm' => 'pg-pi-blik-confirm-'),
        $open, $words, $settings, $http, array(
            'publishable_key' => $settings['publishable_key'],
            'locale'          => $settings['locale'],
            'return_url'      => $return_url,
            'script'          => 'https://js.stripe.com/v3/',
            'bundle'          => function_exists('pg_js_bundle_tags') ? pg_js_bundle_tags('assets/js/payment_hosted.min.js', false) : '',
        ));
}

/**
 * The visitor is back from the card's 3-D Secure page. The PaymentIntent is
 * read again from Stripe: the address Stripe sent the visitor back to says
 * which one it was, but only what Stripe answers about the intent this
 * checkout started decides.
 *
 * @param array    $order
 * @param int      $amount   hundredths the order totals now
 * @param array    $return   the request (not read)
 * @param array    $state    payment_intent, order_id, amount (hundredths);
 *                           setup_intent, order_id for a card saved alone
 * @param array    $settings
 * @param callable $http
 * @return array an answer
 */
function pg_payment_stripe_complete_with($order, $amount, $return, $state, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);
    $state = is_array($state) ? $state : array();

    // Sent away by save_card(): a card to keep, no payment.
    if (isset($state['setup_intent'])) {
        return pg_payment_stripe_setup_complete_with($order, $state, $settings, $http);
    }

    $intent_id = (isset($state['payment_intent']) && is_string($state['payment_intent'])) ? $state['payment_intent'] : '';
    $order_id = pg_payment_stripe_order_value($order, 'id');

    // Nothing is asked of Stripe for a return this checkout did not start;
    // the wait goes on, so the real return can still finish it.
    if ((preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $intent_id) !== 1) || ($order_id === '') || (!isset($state['order_id']) || ((string) $state['order_id'] !== $order_id))) {
        return array('success' => false, 'error' => lang('The payment could not be verified. Please try again.'), 'state' => $state);
    }

    if ($settings['secret_key'] === '') {
        return pg_payment_return_unanswered('Stripe', $order_id, pg_payment_no_keys_message(), $state);
    }

    $call = pg_payment_stripe_read_intent($intent_id, $settings, $http);

    // Only "no such payment" says something of it. No answer, a server error,
    // a refused key or too many requests leave open whether it was paid.
    if (!$call['ok'] && ($call['status'] !== 404)) {
        return pg_payment_return_unanswered('Stripe', $order_id, ($call['message'] !== '') ? $call['message'] : 'HTTP ' . $call['status'], $state, $call['code']);
    }

    if (!$call['ok']) {
        return pg_payment_stripe_refused($order, lang('The payment could not be verified. Please try again.'), $call['message'], $call['code'], $state, $call['type']);
    }

    $intent = $call['body'];
    $started = isset($state['amount']) ? (int) $state['amount'] : -1;

    // The order changed while the visitor was at their bank: what was
    // authorised is not what the order now costs, so it is given back.
    if ($started !== (int) $amount) {
        $answer = pg_payment_stripe_intent_answer($order, $started, $intent, $settings, $http, false);

        if (!$answer['success']) {
            return $answer;
        }

        $void = pg_payment_stripe_void_with($intent_id, $settings, $http);

        // When the payment could not be undone, the visitor is not told it
        // was: the money is still taken or held until the store refunds it.
        return array(
            'success' => false,
            'error'   => $void['cancelled']
                ? lang('The order total changed while the payment was being verified. The payment was cancelled. Please review your order and try again.')
                : lang('The order total changed while the payment was being verified, and the payment could not be undone automatically. The store will refund it. Please review your order before paying again.'),
            'log'     => array_merge(
                array(pg_log_lang(array('string' => 'Stripe payment {var:1} for order #{var:2} was for {var:3}, the order now totals {var:4}.', 'vars' => array($intent_id, (int) $order_id, pg_payment_decimal($started), pg_payment_decimal($amount))))),
                $void['log']),
        );
    }

    return pg_payment_stripe_intent_answer($order, $amount, $intent, $settings, $http, false);
}

/**
 * Asks Stripe for a PaymentIntent with what an order keeps of it: the payment
 * method and the charge's balance transaction, which names the fee.
 *
 * @param string   $intent_id
 * @param array    $settings
 * @param callable $http
 * @return array pg_payment_stripe_call()
 */
function pg_payment_stripe_read_intent($intent_id, $settings, $http)
{
    return pg_payment_stripe_call($http, $settings, 'GET', '/v1/payment_intents/' . $intent_id, array('expand' => array('payment_method', 'latest_charge.balance_transaction')));
}

/**
 * What an order completed by Stripe's message keeps of its payment. The
 * message names the payment method and the charge by their ids alone, so the
 * payment is read once. A read that fails gives a line for the log; the order
 * is completed without the card.
 *
 * @param array    $order
 * @param int      $amount         hundredths the verified message names
 * @param string   $transaction_id the PaymentIntent's id
 * @param array    $settings
 * @param callable $http
 * @return array an answer: the card_* and fee keys only
 */
function pg_payment_stripe_paid_details_with($order, $amount, $transaction_id, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);
    $transaction_id = (string) $transaction_id;

    if (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $transaction_id) !== 1) {
        return pg_payment_failure(lang('The payment could not be verified. Please try again.'));
    }

    $reason = pg_payment_no_keys_message();

    if ($settings['secret_key'] !== '') {
        $call = pg_payment_stripe_read_intent($transaction_id, $settings, $http);

        if ($call['ok'] && isset($call['body']['id']) && ($call['body']['id'] === $transaction_id)) {
            return array_merge(
                pg_payment_stripe_card_details($call['body']),
                array('success' => true, 'status' => 'paid'),
                pg_payment_stripe_fee($call['body'], $amount, $settings));
        }

        $reason = ($call['message'] !== '') ? $call['message'] : 'HTTP ' . $call['status'];
    }

    return pg_payment_failure_logged(lang('The payment could not be verified. Please try again.'), array(pg_log_lang(array(
        'string' => 'The card of payment {var:1} could not be read from Stripe ({var:2}). The order is completed without it.',
        'vars'   => array($transaction_id, $reason)))));
}

/**
 * Reads a PaymentIntent Stripe answered with into an answer, after checking
 * that it is this order's intent for this amount.
 *
 * @param array    $order
 * @param int      $amount     hundredths the intent must be for
 * @param array    $intent     the PaymentIntent
 * @param array    $settings
 * @param callable $http
 * @param bool     $can_redirect authorize(): a 3-D Secure page may follow;
 *                               complete(): the visitor has been there
 * @param array    $page_step    a BLIK payment's waiting page:
 *                               pg_payment_stripe_blik_step_html() without
 *                               the client secret; empty for any other
 * @return array
 */
function pg_payment_stripe_intent_answer($order, $amount, $intent, $settings, $http, $can_redirect, $page_step = array())
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);
    $order_id = pg_payment_stripe_order_value($order, 'id');
    $intent_id = (isset($intent['id']) && is_string($intent['id'])) ? $intent['id'] : '';
    $status = (isset($intent['status']) && is_string($intent['status'])) ? $intent['status'] : '';
    $units = pg_payment_stripe_amount($amount, $settings['currency']);

    // Another payment, amount, currency or status than was asked for says
    // nothing of the money.
    $unreadable = function ($detail) use ($order) {
        return pg_payment_stripe_charge_unanswered($order, array('message' => $detail, 'status' => 200, 'code' => ''));
    };

    $belongs = (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $intent_id) === 1)
        && (isset($intent['object']) && ($intent['object'] === 'payment_intent'))
        && (isset($intent['metadata']['order_id']) && ((string) $intent['metadata']['order_id'] === $order_id))
        && (isset($intent['amount']) && ((int) $intent['amount'] === $units))
        && (isset($intent['currency']) && (strtolower((string) $intent['currency']) === $settings['currency']));

    // Another payment, amount or currency than was asked for, with money taken,
    // held or on its way, says nothing of the visitor's own: no refusal, or
    // they would pay a second time.
    if (!$belongs && in_array($status, array('succeeded', 'requires_capture', 'processing'), true)) {
        return pg_payment_stripe_charge_unanswered($order, array('message' => 'PaymentIntent ' . ($intent_id !== '' ? $intent_id : '(none)') . ' does not match the order', 'status' => 200, 'code' => ''));
    }

    if (!$belongs) {
        return $unreadable('PaymentIntent ' . ($intent_id !== '' ? $intent_id : '(none)') . ' does not match the order');
    }

    $card = pg_payment_stripe_card_details($intent);
    $paid = array_merge($card, array(
        'success'        => true,
        'transaction_id' => $intent_id,
        'amount'         => (int) $amount,
        'card_ref'       => pg_payment_stripe_intent_card_ref($intent),
    ));

    switch ($status) {
        case 'succeeded':
            return array_merge($paid, array('status' => 'paid'), pg_payment_stripe_fee($intent, $amount, $settings));

        case 'requires_capture':
            return array_merge($paid, array('status' => 'authorized'));

        // Settles later; the order is placed and the payment is the service's
        // to report.
        case 'processing':
            return array_merge($paid, array('status' => 'pending'));

        case 'requires_action':
            $next = (isset($intent['next_action']) && is_array($intent['next_action'])) ? $intent['next_action'] : array();
            $url = (isset($next['type'], $next['redirect_to_url']['url']) && ($next['type'] === 'redirect_to_url') && is_string($next['redirect_to_url']['url']))
                ? $next['redirect_to_url']['url']
                : '';

            $secret = (isset($intent['client_secret']) && is_string($intent['client_secret'])) ? $intent['client_secret'] : '';

            // BLIK: the visitor approves in the bank's app while the page
            // waits; the state is the one a 3-D Secure return reads.
            if ($can_redirect && ($page_step !== array()) && isset($next['type']) && ($next['type'] === 'blik_authorize')
                && (preg_match('/^' . preg_quote($intent_id, '/') . '_secret_[A-Za-z0-9]{1,250}$/', $secret) === 1)) {
                return array(
                    'success'        => true,
                    'status'         => 'redirect',
                    'transaction_id' => $intent_id,
                    'html'           => pg_payment_stripe_blik_step_html(array_merge($page_step, array('client_secret' => $secret))),
                    'state'          => array('payment_intent' => $intent_id, 'order_id' => $order_id, 'amount' => (int) $amount),
                );
            }

            if ($can_redirect && (preg_match('#^https://[^\s/]+#i', $url) === 1)) {
                return array(
                    'success'        => true,
                    'status'         => 'redirect',
                    'transaction_id' => $intent_id,
                    'redirect_url'   => $url,
                    'state'          => array('payment_intent' => $intent_id, 'order_id' => $order_id, 'amount' => (int) $amount),
                );
            }

            // A step this checkout cannot show (or a 3-D Secure or bank page
            // the visitor came back from without finishing): the intent is
            // let go.
            $void = pg_payment_stripe_void_with($intent_id, $settings, $http);

            if (!$void['cancelled']) {
                return $unreadable('PaymentIntent ' . $intent_id . ': ' . $void['message']);
            }

            $blik_waiting = isset($next['type']) && ($next['type'] === 'blik_authorize');
            $method_refused = pg_payment_stripe_method_refused(pg_payment_stripe_intent_method_type($intent));

            return array_replace_recursive(pg_payment_stripe_refused(
                $order,
                ($blik_waiting && !$can_redirect)
                    ? lang('The BLIK payment was not approved in time. Please get a new code and try again.')
                    : ($can_redirect ? lang('This payment needs a step this checkout cannot show. Please choose another payment method.') : (($method_refused !== '') ? $method_refused : lang('Your card could not be verified. Please try again or use another card.'))),
                'PaymentIntent ' . $intent_id . ' still requires action' . (isset($next['type']) && is_string($next['type']) ? ' (' . $next['type'] . ')' : ''),
                ''), array('raw' => array('ended' => true)));

        case 'requires_payment_method':
            $error = (isset($intent['last_payment_error']) && is_array($intent['last_payment_error'])) ? $intent['last_payment_error'] : array();
            $message = (isset($error['message']) && is_scalar($error['message'])) ? (string) $error['message'] : '';
            $code = '';
            foreach (array('decline_code', 'code') as $code_key) {
                if (($code === '') && isset($error[$code_key]) && is_scalar($error[$code_key])) {
                    $code = (string) $error[$code_key];
                }
            }

            $error_type = pg_payment_stripe_error_type($error);
            $type = pg_payment_stripe_intent_method_type($intent);
            $error_code = (isset($error['code']) && is_scalar($error['code'])) ? (string) $error['code'] : '';

            if ($type === 'blik') {
                $visitor = pg_payment_stripe_blik_error((isset($error['decline_code']) && is_scalar($error['decline_code'])) ? (string) $error['decline_code'] : '', $error_code);
            } else {
                // A bank or pay-later method the visitor did not finish (or
                // the service refused) is not a card: the card sentences
                // would send them looking for a card problem.
                $visitor = pg_payment_stripe_method_refused($type);
                $visitor = ($visitor !== '') ? $visitor : pg_payment_stripe_visitor_error($code, $message, $error_type);
            }

            return pg_payment_stripe_refused($order, $visitor, $message, $code, array(), $error_type);

        case 'canceled':
            return pg_payment_stripe_refused($order, lang('The payment was cancelled.'), 'PaymentIntent ' . $intent_id . ' was canceled', '');
    }

    return $unreadable('PaymentIntent ' . $intent_id . ' is ' . ($status !== '' ? $status : '(no status)'));
}

/**
 * The fee Stripe kept of a taken payment, from the balance transaction of the
 * intent's charge (latest_charge.balance_transaction, expanded). It is in the
 * account's settlement currency, which may not be the store's: then the rate
 * is the one the payment itself was converted at.
 *
 * @param array $intent   the PaymentIntent
 * @param int   $amount   hundredths of the store's currency the intent was for
 * @param array $settings
 * @return array pg_payment_fee(); empty when Stripe gave none (not expanded,
 *               not settled yet)
 */
function pg_payment_stripe_fee($intent, $amount, $settings)
{
    $balance = (isset($intent['latest_charge']['balance_transaction']) && is_array($intent['latest_charge']['balance_transaction']))
        ? $intent['latest_charge']['balance_transaction']
        : array();
    $currency = (isset($balance['currency']) && is_string($balance['currency'])) ? strtolower($balance['currency']) : '';

    if ((preg_match('/^[a-z]{3}$/', $currency) !== 1) || !isset($balance['fee'], $balance['amount'])) {
        return array();
    }

    $fee = pg_payment_stripe_hundredths($balance['fee'], $currency);
    $paid = pg_payment_stripe_hundredths($balance['amount'], $currency);

    if (($fee === null) || ($paid === null)) {
        return array();
    }

    return pg_payment_fee($fee, $currency, $settings['currency'], (int) $amount, $paid);
}

/**
 * Lets go of a PaymentIntent the order will not be placed with: an intent
 * that has not taken money is cancelled, one that has is refunded in full.
 *
 * @param string   $intent_id
 * @param array    $settings
 * @param callable $http
 * @param string   $key       the refund's own name (pg_payment_refund_key()),
 *                            '' for none
 * @return array cancelled (bool), reference (the intent's or the refund's
 *               id), log (one line), message (Stripe's words on a refusal),
 *               unclear (bool: the refund may have been made all the same),
 *               missing (bool: the connected account has no such payment)
 */
function pg_payment_stripe_void_with($intent_id, $settings, $http, $key = '')
{
    $read = pg_payment_stripe_call($http, $settings, 'GET', '/v1/payment_intents/' . $intent_id);
    $status = ($read['ok'] && isset($read['body']['status']) && is_string($read['body']['status'])) ? $read['body']['status'] : '';

    if ($status === 'canceled') {
        return array('cancelled' => true, 'reference' => $intent_id, 'message' => '', 'log' => array(pg_log_lang(array('string' => 'Stripe payment {var:1} was already cancelled.', 'vars' => array($intent_id)))));
    }

    if ($status === 'succeeded') {
        $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/refunds', array('payment_intent' => $intent_id, 'reason' => 'requested_by_customer') + pg_payment_stripe_refund_metadata($key), ($key !== '') ? 'pg-refund-' . $key : '');
        $reference = ($call['ok'] && isset($call['body']['id']) && is_string($call['body']['id'])) ? $call['body']['id'] : '';
        $refund_status = ($call['ok'] && isset($call['body']['status']) && is_string($call['body']['status'])) ? $call['body']['status'] : '';

        if (in_array($refund_status, array('succeeded', 'pending'), true)) {
            return array('cancelled' => true, 'reference' => $reference, 'message' => '', 'log' => array(pg_log_lang(array('string' => 'Stripe payment {var:1} was refunded in full (refund {var:2}).', 'vars' => array($intent_id, $reference)))));
        }

        $message = ($call['message'] !== '') ? $call['message'] : 'refund ' . ($refund_status !== '' ? $refund_status : 'not made');

        return array('cancelled' => false, 'reference' => '', 'message' => $message, 'unclear' => pg_payment_stripe_charge_unclear($call), 'log' => array(pg_log_lang(array('string' => 'Stripe payment {var:1} could not be refunded. MANUAL REFUND REQUIRED. Gateway message: {var:2}', 'vars' => array($intent_id, $message)))));
    }

    $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/payment_intents/' . $intent_id . '/cancel', array('cancellation_reason' => 'requested_by_customer'));

    if ($call['ok'] && isset($call['body']['status']) && ($call['body']['status'] === 'canceled')) {
        return array('cancelled' => true, 'reference' => $intent_id, 'message' => '', 'log' => array(pg_log_lang(array('string' => 'Stripe payment {var:1} was cancelled.', 'vars' => array($intent_id)))));
    }

    $message = ($call['message'] !== '') ? $call['message'] : (($read['message'] !== '') ? $read['message'] : '(no message)');

    return array('cancelled' => false, 'reference' => '', 'message' => $message, 'missing' => ($call['code'] === 'resource_missing'), 'log' => array(pg_log_lang(array('string' => 'Stripe payment {var:1} could not be cancelled. MANUAL REFUND REQUIRED. Gateway message: {var:2}', 'vars' => array($intent_id, $message)))));
}

/**
 * The refusal of a refund or a void whose payment the connected account
 * does not hold: the keys were changed to another Stripe account's (or to
 * the other mode) after the payment, so only the account that took it can
 * give it back. raw.message keeps Stripe's own words for the site log.
 *
 * @param string $transaction_id
 * @param string $message Stripe's words
 * @return array
 */
function pg_payment_stripe_other_account_failure($transaction_id, $message)
{
    return pg_payment_failure(
        lang(array(
            'string' => 'The connected Stripe account does not have payment {var:1}: it was taken with another account\'s keys. Nothing was refunded. Refund it on the screen of the Stripe account that took it, then record it on the order\'s return request with "Record a refund made another way".',
            'vars'   => array((string) $transaction_id),
        )),
        array('message' => (string) $message));
}

/**
 * Gives back part or all of a payment. A payment the classic Stripe code took
 * (a charge, ch_…) is refunded by its charge.
 *
 * @param array    $order    orders row (transaction_id)
 * @param int      $amount   hundredths to give back
 * @param array    $settings
 * @param callable $http
 * @return array an answer: refunded (or pending), with Stripe's refund id
 */
function pg_payment_stripe_refund_with($order, $amount, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);
    $transaction_id = pg_payment_stripe_order_value($order, 'transaction_id');
    $units = pg_payment_stripe_amount($amount, $settings['currency']);

    if (preg_match('/^(pi|ch)_[A-Za-z0-9]{1,250}$/', $transaction_id, $kind) !== 1) {
        return pg_payment_not_own_failure('Stripe', $transaction_id);
    }

    // A fraction of a whole-unit currency's unit: only the whole rest goes
    // back, without an amount, as Stripe counts what is left of the charge.
    $rest = false;

    if (pg_payment_stripe_whole_units($settings['currency']) && (((int) round((float) $amount) % 100) !== 0)) {
        if (!pg_payment_refund_is_rest($order, $amount)) {
            return pg_payment_refund_whole_units_failure($settings['currency']);
        }

        $rest = true;
    }

    if (($units <= 0) && !$rest) {
        return pg_payment_failure(lang('The refund amount must be greater than 0.'));
    }

    $params = array(
        (($kind[1] === 'ch') ? 'charge' : 'payment_intent') => $transaction_id,
        'amount'   => $units,
        'metadata' => array('order_id' => pg_payment_stripe_order_value($order, 'id')),
    );

    if ($rest) {
        unset($params['amount']);
    }

    $key = pg_payment_refund_key($order);

    if ($key !== '') {
        $params['metadata']['refund_key'] = $key;
    }

    // The same refund asked twice carries the same key, and Stripe makes it
    // once. For a refund without a name of its own: once recorded,
    // refunded_amount moves and a further refund of the same amount is a new
    // one.
    $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/refunds', $params, 'pg-refund-' . (($key !== '') ? $key : sha1(pg_payment_stripe_order_value($order, 'id') . '|' . $transaction_id . '|' . (int) $amount . '|' . pg_payment_stripe_order_value($order, 'refunded_amount'))));

    // The request never left the server: nothing was refunded, and it can be
    // asked again.
    if ($call['unsent']) {
        return pg_payment_failure(lang('The payment service could not be reached.'), array('message' => $call['message']));
    }

    // No answer at all: the request may have reached Stripe and the money
    // may have gone back.
    if ($call['code'] === 'unreached') {
        return pg_payment_unclear(lang('The payment service could not be reached.'), array('message' => $call['message']));
    }

    $refund_status = ($call['ok'] && isset($call['body']['status']) && is_string($call['body']['status'])) ? $call['body']['status'] : '';
    $reference = ($call['ok'] && isset($call['body']['id']) && is_string($call['body']['id'])) ? $call['body']['id'] : '';

    // A server error, the same refund still running, an answer that is not
    // Stripe's own (a proxy's page), or a 2xx that is neither a refund with
    // its id nor a failed one (requires_action: made, and waiting for the
    // customer's bank details): the refund may have been made, so the caller
    // books it unconfirmed instead of offering it again.
    $made = in_array($refund_status, array('succeeded', 'pending'), true) && ($reference !== '');
    $refused = $call['ok']
        ? in_array($refund_status, array('failed', 'canceled'), true)
        : (isset($call['body']['error']) && is_array($call['body']['error']) && !pg_payment_stripe_charge_unclear($call));

    if (!$made && !$refused) {
        return pg_payment_unclear(lang('The payment service gave an answer that cannot be read. Check the payment on the service\'s own screen before trying again.'), array('message' => ($call['message'] !== '') ? $call['message'] : 'refund ' . (($refund_status !== '') ? $refund_status : 'answer without a status') . ' (HTTP ' . $call['status'] . ')'));
    }

    if (!$made && ($call['code'] === 'resource_missing')) {
        return pg_payment_stripe_other_account_failure($transaction_id, $call['message']);
    }

    if (!$made) {
        $message = ($call['message'] !== '') ? $call['message'] : 'refund ' . ($refund_status !== '' ? $refund_status : 'not made');

        return pg_payment_failure(($call['message'] !== '') ? $call['message'] : lang('The payment was not accepted.'), array('message' => $message));
    }

    $given = pg_payment_stripe_hundredths(isset($call['body']['amount']) ? $call['body']['amount'] : null, $settings['currency']);

    return array(
        'success'          => true,
        'status'           => ($refund_status === 'pending') ? 'pending' : 'refunded',
        'amount'           => ($given !== null) ? $given : (int) $amount,
        'refund_reference' => $reference,
    );
}

/**
 * The refund's own name as Stripe's metadata, which the list of a payment's
 * refunds and the messages about one give back. Pure.
 *
 * @param string $key pg_payment_refund_key()
 * @return array a parameter of the request; empty without a name
 */
function pg_payment_stripe_refund_metadata($key)
{
    return ($key !== '') ? array('metadata' => array('refund_key' => $key)) : array();
}

/**
 * What became of a refund whose answer was lost, from Stripe's list of the
 * payment's refunds. It is found by the refund_key of its metadata.
 *
 * @param array    $order    orders row (transaction_id)
 * @param array    $sent     key, amount, at
 * @param array    $settings
 * @param callable $http
 * @return array an answer (pg_payment_refund_found())
 */
function pg_payment_stripe_refund_result_with($order, $sent, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);
    $transaction_id = pg_payment_stripe_order_value($order, 'transaction_id');

    if (preg_match('/^(pi|ch)_[A-Za-z0-9]{1,250}$/', $transaction_id, $kind) !== 1) {
        return pg_payment_refund_unknown('not a Stripe payment: ' . $transaction_id);
    }

    $call = pg_payment_stripe_call($http, $settings, 'GET', '/v1/refunds', array((($kind[1] === 'ch') ? 'charge' : 'payment_intent') => $transaction_id, 'limit' => 100));

    if (!$call['ok'] || !isset($call['body']['data']) || !is_array($call['body']['data'])) {
        return pg_payment_refund_unknown(($call['message'] !== '') ? $call['message'] : 'HTTP ' . $call['status']);
    }

    $states = array('succeeded' => 'refunded', 'pending' => 'pending', 'failed' => 'failed', 'canceled' => 'failed');
    $refunds = array();

    foreach ($call['body']['data'] as $refund) {
        $refund = is_array($refund) ? $refund : array();
        $status = is_string($refund['status'] ?? null) ? $refund['status'] : '';
        $refunds[] = array(
            'key'       => is_string($refund['metadata']['refund_key'] ?? null) ? $refund['metadata']['refund_key'] : '',
            'amount'    => pg_payment_stripe_hundredths($refund['amount'] ?? null, $settings['currency']),
            'state'     => $states[$status] ?? '',
            'reference' => is_string($refund['id'] ?? null) ? $refund['id'] : '',
            'at'        => is_int($refund['created'] ?? null) ? $refund['created'] : null,
        );
    }

    return pg_payment_refund_found(
        array('step' => pg_payment_stripe_whole_units($settings['currency']) ? 100 : 1) + $sent, $refunds, empty($call['body']['has_more']));
}

/**
 * Voids a cancelled order's payment: cancelled while it has not taken money,
 * refunded in full once it has.
 *
 * @param array    $order
 * @param string   $transaction_id
 * @param array    $settings
 * @param callable $http
 * @return array an answer: cancelled, with the intent's or the refund's id
 */
function pg_payment_stripe_cancel_with($order, $transaction_id, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);
    $transaction_id = (string) $transaction_id;

    if (preg_match('/^ch_[A-Za-z0-9]{1,250}$/', $transaction_id) === 1) {
        $key = pg_payment_refund_key($order);
        $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/refunds', array('charge' => $transaction_id, 'reason' => 'requested_by_customer') + pg_payment_stripe_refund_metadata($key), ($key !== '') ? 'pg-refund-' . $key : '');
        $refund_status = ($call['ok'] && isset($call['body']['status']) && is_string($call['body']['status'])) ? $call['body']['status'] : '';

        if (in_array($refund_status, array('succeeded', 'pending'), true)) {
            return array('success' => true, 'status' => 'cancelled', 'refund_reference' => (string) $call['body']['id']);
        }

        if (pg_payment_stripe_charge_unclear($call)) {
            return pg_payment_unclear(($call['message'] !== '') ? $call['message'] : lang('The payment service could not be reached.'), array('message' => $call['message']));
        }

        if ($call['code'] === 'resource_missing') {
            return pg_payment_stripe_other_account_failure($transaction_id, $call['message']);
        }

        return pg_payment_failure(($call['message'] !== '') ? $call['message'] : lang('The payment was not accepted.'), array('message' => $call['message']));
    }

    if (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $transaction_id) !== 1) {
        return pg_payment_not_own_failure('Stripe', $transaction_id);
    }

    $void = pg_payment_stripe_void_with($transaction_id, $settings, $http, pg_payment_refund_key($order));

    if (!$void['cancelled'] && !empty($void['unclear'])) {
        return pg_payment_unclear($void['message'], array('message' => $void['message']));
    }

    if (!$void['cancelled'] && !empty($void['missing'])) {
        return pg_payment_stripe_other_account_failure($transaction_id, $void['message']);
    }

    if (!$void['cancelled']) {
        return pg_payment_failure($void['message'], array('message' => $void['message']));
    }

    return array('success' => true, 'status' => 'cancelled', 'refund_reference' => $void['reference']);
}

/* ---------------------------------------------------------------------------
   Store-run subscriptions
   --------------------------------------------------------------------------- */

/**
 * A kept card as one card_ref: Stripe charges it by the Customer and the
 * payment method together.
 *
 * @param string $customer       cus_...
 * @param string $payment_method pm_... (card_... for a card of the Charges era)
 * @return string '' when either is not Stripe's id, or the pair would not fit
 *                pg_payment_answer()'s card_ref
 */
function pg_payment_stripe_card_ref($customer, $payment_method)
{
    if ((preg_match('/^cus_[A-Za-z0-9]{1,100}$/', (string) $customer) !== 1)
        || (preg_match('/^(pm|card)_[A-Za-z0-9]{1,100}$/', (string) $payment_method) !== 1)) {
        return '';
    }

    $card_ref = $customer . '|' . $payment_method;

    return (strlen($card_ref) <= 150) ? $card_ref : '';
}

/**
 * The Customer and the payment method of a card_ref.
 *
 * @param mixed $card_ref
 * @return array|null array(customer, payment method), null when it is not one
 */
function pg_payment_stripe_card_ref_parts($card_ref)
{
    $parts = explode('|', is_scalar($card_ref) ? (string) $card_ref : '', 2);

    if ((count($parts) !== 2) || (pg_payment_stripe_card_ref($parts[0], $parts[1]) !== (string) $card_ref)) {
        return null;
    }

    return $parts;
}

/**
 * The card_ref of a PaymentIntent that keeps its card (setup_future_usage
 * off_session), '' for one that does not.
 *
 * @param array $intent payment_method expanded or not
 * @return string
 */
function pg_payment_stripe_intent_card_ref($intent)
{
    if (!isset($intent['setup_future_usage']) || ($intent['setup_future_usage'] !== 'off_session')) {
        return '';
    }

    $id = function ($value) {
        if (is_array($value)) {
            $value = isset($value['id']) ? $value['id'] : '';
        }

        return is_string($value) ? $value : '';
    };

    return pg_payment_stripe_card_ref($id(isset($intent['customer']) ? $intent['customer'] : ''), $id(isset($intent['payment_method']) ? $intent['payment_method'] : ''));
}

/**
 * The card_ref of a SetupIntent that kept its card for off-session charges,
 * '' for one that did not. Pure.
 *
 * @param array $intent payment_method expanded or not
 * @return string
 */
function pg_payment_stripe_setup_card_ref($intent)
{
    if (!is_array($intent) || !isset($intent['status']) || ($intent['status'] !== 'succeeded')) {
        return '';
    }

    return pg_payment_stripe_intent_card_ref(array(
        'setup_future_usage' => isset($intent['usage']) ? $intent['usage'] : '',
        'customer'           => isset($intent['customer']) ? $intent['customer'] : '',
        'payment_method'     => isset($intent['payment_method']) ? $intent['payment_method'] : '',
    ));
}

/**
 * Keeps the card of an order that charges nothing today, for its renewals: a
 * Customer is made and a SetupIntent confirmed with the ConfirmationToken of
 * the Payment Element in setup mode. Nothing is charged or held.
 *
 * @param array    $order    orders row
 * @param array    $payment  as for authorize(): token, return_url, customer_id
 * @param array    $settings pg_payment_stripe_settings()
 * @param callable $http
 * @return array an answer: saved with card_ref, or redirect to the bank's
 *               page with state for complete(); the SetupIntent's id is the
 *               redirect's transaction_id, so that Stripe's own message
 *               finds the order when the visitor never comes back
 */
function pg_payment_stripe_save_card_with($order, $payment, $settings, $http)
{
    // The order's own currency: its amounts are kept in it (order_currency.php).
    $settings = pg_payment_stripe_order_settings($settings, $order);

    if (($settings['secret_key'] === '') || ($settings['currency'] === '')) {
        return pg_payment_failure(lang('This payment method is not available.'));
    }

    $payment = is_array($payment) ? $payment : array();
    $token = (isset($payment['token']) && is_string($payment['token'])) ? trim($payment['token']) : '';

    if (preg_match('/^ctoken_[A-Za-z0-9_]{1,250}$/', $token) !== 1) {
        return pg_payment_failure(lang('Please enter your card details.'));
    }

    $order_id = pg_payment_stripe_order_value($order, 'id');

    if ($order_id === '') {
        return pg_payment_stripe_setup_refused($order, '', '', '');
    }

    // The order may have cost something at an earlier attempt: a payment the
    // visitor was sent away with is given back or cancelled first, as before
    // any new payment.
    $earlier = pg_payment_stripe_earlier_with($order, 0, $settings, $http);

    if ($earlier['answer'] !== null) {
        return $earlier['answer'];
    }

    $answer = pg_payment_stripe_setup_confirm_with($order, $payment, $token, $settings, $http);
    $answer['log'] = array_merge($earlier['log'], isset($answer['log']) ? $answer['log'] : array());

    return $answer;
}

/**
 * Makes and confirms the SetupIntent of pg_payment_stripe_save_card_with().
 *
 * @param array    $order
 * @param array    $payment
 * @param string   $token    the ConfirmationToken's id
 * @param array    $settings the order's own (pg_payment_stripe_order_settings())
 * @param callable $http
 * @return array an answer
 */
function pg_payment_stripe_setup_confirm_with($order, $payment, $token, $settings, $http)
{
    $order_id = pg_payment_stripe_order_value($order, 'id');
    $customer = pg_payment_stripe_customer_with($order, $payment, $token, $settings, $http);

    if (!$customer['ok']) {
        return pg_payment_stripe_setup_refused($order, pg_payment_stripe_call_error($customer, true), $customer['message'], $customer['code'], array(), $customer['type']);
    }

    $params = array(
        'confirm'              => true,
        'confirmation_token'   => $token,
        'customer'             => $customer['id'],
        'usage'                => 'off_session',
        'payment_method_types' => pg_payment_stripe_method_types($settings['currency'], $settings, true),
        // The checkout follows an address (redirect_to_url), never a step
        // Stripe.js would have to show in the page.
        'use_stripe_sdk'       => false,
        'metadata'             => array(
            'order_id'       => $order_id,
            'reference_code' => pg_payment_stripe_order_value($order, 'reference_code'),
            // A SetupIntent has no currency: the order's, for the message
            // that may complete it.
            'currency'       => $settings['currency'],
        ),
        'expand'               => array('payment_method'),
    );

    if (isset($payment['return_url']) && is_string($payment['return_url']) && ($payment['return_url'] !== '')) {
        $params['return_url'] = $payment['return_url'];
    }

    // The same token posted again is the same request, and a lost answer is
    // asked for once more: no second SetupIntent either way.
    $key = 'pg-si-' . sha1($order_id . '|' . $token);
    $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/setup_intents', $params, $key);

    if (pg_payment_stripe_charge_unclear($call)) {
        $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/setup_intents', $params, $key);
    }

    if (!$call['ok']) {
        return pg_payment_stripe_setup_refused($order, pg_payment_stripe_call_error($call, true), $call['message'], $call['code'], array(), $call['type']);
    }

    return pg_payment_stripe_setup_answer($order, $call['body'], $settings, $http, true);
}

/**
 * The visitor is back from the bank's page save_card() sent them to: the
 * SetupIntent this checkout started is read again from Stripe.
 *
 * @param array    $order
 * @param array    $state    setup_intent, order_id
 * @param array    $settings
 * @param callable $http
 * @return array an answer
 */
function pg_payment_stripe_setup_complete_with($order, $state, $settings, $http)
{
    $intent_id = is_string($state['setup_intent']) ? $state['setup_intent'] : '';
    $order_id = pg_payment_stripe_order_value($order, 'id');

    // Nothing is asked of Stripe for a return this order did not start; the
    // wait goes on, so the real return can still finish it.
    if ((preg_match('/^seti_[A-Za-z0-9]{1,250}$/', $intent_id) !== 1) || ($order_id === '') || !isset($state['order_id']) || ((string) $state['order_id'] !== $order_id)) {
        return array('success' => false, 'error' => lang('Your card could not be saved. Please try again or use another card.'), 'state' => $state);
    }

    $call = pg_payment_stripe_call($http, $settings, 'GET', '/v1/setup_intents/' . $intent_id, array('expand' => array('payment_method')));

    if (!$call['ok']) {
        return pg_payment_stripe_setup_refused($order, '', $call['message'], $call['code'], $state, $call['type']);
    }

    // Another SetupIntent than the one asked for says nothing of this order.
    if (!isset($call['body']['id']) || ($call['body']['id'] !== $intent_id)) {
        return pg_payment_stripe_setup_refused($order, '', 'SetupIntent ' . $intent_id . ' cannot be read', '');
    }

    return pg_payment_stripe_setup_answer($order, $call['body'], $settings, $http, false);
}

/**
 * Reads a SetupIntent Stripe answered with into an answer, after checking
 * that it is this order's.
 *
 * A saved answer names no transaction: nothing was paid, so the order keeps
 * no payment id. The SetupIntent's id is in raw.setup_intent.
 *
 * @param array    $order
 * @param array    $intent       the SetupIntent
 * @param array    $settings
 * @param callable $http
 * @param bool     $can_redirect save_card(): the bank's page may follow;
 *                               complete(): the visitor has been there
 * @return array
 */
function pg_payment_stripe_setup_answer($order, $intent, $settings, $http, $can_redirect)
{
    $order_id = pg_payment_stripe_order_value($order, 'id');
    $intent_id = (isset($intent['id']) && is_string($intent['id'])) ? $intent['id'] : '';
    $status = (isset($intent['status']) && is_string($intent['status'])) ? $intent['status'] : '';

    $belongs = (preg_match('/^seti_[A-Za-z0-9]{1,250}$/', $intent_id) === 1)
        && isset($intent['object']) && ($intent['object'] === 'setup_intent')
        && isset($intent['metadata']['order_id']) && ((string) $intent['metadata']['order_id'] === $order_id);

    if (!$belongs) {
        return pg_payment_stripe_setup_refused($order, '', 'SetupIntent ' . ($intent_id !== '' ? $intent_id : '(none)') . ' does not match the order', '');
    }

    if ($status === 'succeeded') {
        $card_ref = pg_payment_stripe_setup_card_ref($intent);

        if ($card_ref === '') {
            return pg_payment_stripe_setup_refused($order, '', 'SetupIntent ' . $intent_id . ' kept no card for off-session charges', '');
        }

        return array_merge(pg_payment_stripe_card_details($intent), array(
            'success'  => true,
            'status'   => 'saved',
            'card_ref' => $card_ref,
            'raw'      => array('setup_intent' => $intent_id),
        ));
    }

    if ($status === 'requires_action') {
        $next = (isset($intent['next_action']) && is_array($intent['next_action'])) ? $intent['next_action'] : array();
        $url = (isset($next['type'], $next['redirect_to_url']['url']) && ($next['type'] === 'redirect_to_url') && is_string($next['redirect_to_url']['url']))
            ? $next['redirect_to_url']['url']
            : '';

        if ($can_redirect && (preg_match('#^https://[^\s/]+#i', $url) === 1)) {
            return array(
                'success'        => true,
                'status'         => 'redirect',
                'transaction_id' => $intent_id,
                'redirect_url'   => $url,
                'state'          => array('setup_intent' => $intent_id, 'order_id' => $order_id),
            );
        }

        // Not finished at the bank, or a step this checkout cannot show: let
        // go, so that it cannot succeed behind the visitor's next attempt.
        pg_payment_stripe_call($http, $settings, 'POST', '/v1/setup_intents/' . $intent_id . '/cancel', array('cancellation_reason' => 'abandoned'));

        return pg_payment_stripe_setup_refused(
            $order,
            $can_redirect
                ? lang('This payment needs a step this checkout cannot show. Please choose another payment method.')
                : lang('Your card could not be verified. Please try again or use another card.'),
            'SetupIntent ' . $intent_id . ' still requires action' . ((isset($next['type']) && is_string($next['type'])) ? ' (' . $next['type'] . ')' : ''),
            '');
    }

    if ($status === 'requires_payment_method') {
        $error = (isset($intent['last_setup_error']) && is_array($intent['last_setup_error'])) ? $intent['last_setup_error'] : array();
        $message = (isset($error['message']) && is_scalar($error['message'])) ? (string) $error['message'] : '';
        $code = '';

        foreach (array('decline_code', 'code') as $code_key) {
            if (($code === '') && isset($error[$code_key]) && is_scalar($error[$code_key])) {
                $code = (string) $error[$code_key];
            }
        }

        $type = pg_payment_stripe_error_type($error);

        return pg_payment_stripe_setup_refused($order, pg_payment_stripe_setup_error($code, $message, $type), $message, $code, array(), $type);
    }

    return pg_payment_stripe_setup_refused($order, '', 'SetupIntent ' . $intent_id . ' is ' . ($status !== '' ? $status : '(no status)'), '');
}

/**
 * pg_payment_stripe_visitor_error() for a card that was not kept: '' (the
 * general sentence of pg_payment_stripe_setup_refused()) when Stripe gave no
 * words, as there was no payment to speak of. Pure.
 *
 * @param string $code
 * @param string $message
 * @param string $type
 * @return string
 */
function pg_payment_stripe_setup_error($code, $message, $type)
{
    return (($code === '') && ($message === '')) ? '' : pg_payment_stripe_visitor_error($code, $message, $type);
}

/**
 * The answer for a card that was not kept, with the line the activity log
 * keeps. Nothing was charged, so it is never unclear.
 *
 * @param array  $order
 * @param string $error   the visitor's sentence, '' for the general one
 * @param string $message Stripe's words, for the log
 * @param string $code
 * @param array  $state   what to keep waiting with (empty ends the wait)
 * @param string $type    the error's type, for the log when it has no code
 * @return array
 */
function pg_payment_stripe_setup_refused($order, $error, $message, $code, $state = array(), $type = '')
{
    $error = ($error !== '') ? $error : lang('Your card could not be saved. Please try again or use another card.');
    $detail = (($message !== '') ? $message : $error) . pg_payment_stripe_log_code($code, $type);

    return array(
        'success' => false,
        'error'   => $error,
        'state'   => $state,
        'log'     => array(pg_log_lang(array('string' => 'Stripe did not save the card of order #{var:1}: {var:2}. Nothing was charged.', 'vars' => array((int) pg_payment_stripe_order_value($order, 'id'), rtrim($detail, '.'))))),
        'raw'     => array('message' => $message, 'code' => $code),
    );
}

/**
 * Makes the Customer the first payment of a recurring order keeps its card
 * for. The same token asked again is the same request to Stripe, so a retried
 * post makes no second Customer.
 *
 * @param array    $order
 * @param array    $payment  customer_id
 * @param string   $token    the ConfirmationToken's id
 * @param array    $settings
 * @param callable $http
 * @return array ok, id (cus_...), message, code, type, status and body as
 *               pg_payment_stripe_call() gives them
 */
function pg_payment_stripe_customer_with($order, $payment, $token, $settings, $http)
{
    $order_id = pg_payment_stripe_order_value($order, 'id');
    $params = array('metadata' => array('order_id' => $order_id));

    $user_id = (int) (isset($payment['customer_id']) ? $payment['customer_id'] : 0);

    if ($user_id > 0) {
        $params['metadata']['user_id'] = (string) $user_id;
    }

    $email = pg_payment_stripe_order_value($order, 'billing_email_address');

    if ($email !== '') {
        $params['email'] = $email;
    }

    $name = trim(pg_payment_stripe_order_value($order, 'billing_first_name') . ' ' . pg_payment_stripe_order_value($order, 'billing_last_name'));

    if ($name !== '') {
        $params['name'] = $name;
    }

    $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/customers', $params, 'pg-cus-' . sha1($order_id . '|' . $token));
    $id = (isset($call['body']['id']) && is_string($call['body']['id'])) ? $call['body']['id'] : '';

    if ($call['ok'] && (preg_match('/^cus_[A-Za-z0-9]{1,100}$/', $id) !== 1)) {
        return array('ok' => false, 'id' => '', 'message' => 'Customer ' . ($id !== '' ? $id : '(none)') . ' cannot be read', 'code' => '', 'type' => '', 'status' => $call['status'], 'body' => $call['body']);
    }

    return array('ok' => $call['ok'], 'id' => $id, 'message' => $call['message'], 'code' => $call['code'], 'type' => $call['type'], 'status' => $call['status'], 'body' => $call['body']);
}

/**
 * The payment methods kept for a Customer, newest first, as Stripe lists them.
 *
 * @param string   $customer
 * @param array    $settings
 * @param callable $http
 * @param array    $call     set to Stripe's answer, for why there is no list
 * @return array|null ids; null when Stripe did not give the list
 */
function pg_payment_stripe_customer_cards_with($customer, $settings, $http, &$call = null)
{
    $call = pg_payment_stripe_call($http, $settings, 'GET', '/v1/customers/' . $customer . '/payment_methods', array('limit' => 100));

    if (!$call['ok'] || !isset($call['body']['data']) || !is_array($call['body']['data'])) {
        return null;
    }

    $ids = array();

    foreach ($call['body']['data'] as $method) {
        $id = (isset($method['id']) && is_string($method['id'])) ? $method['id'] : '';

        if (pg_payment_stripe_card_ref($customer, $id) !== '') {
            $ids[] = $id;
        }
    }

    return $ids;
}

/**
 * Where the customer comes back to from Stripe's pages: the address the
 * caller gives, else the site's home page.
 *
 * @param array $subscription
 * @return string
 */
function pg_payment_stripe_subscription_return_url($subscription)
{
    $return_url = (isset($subscription['return_url']) && is_string($subscription['return_url'])) ? $subscription['return_url'] : '';

    if (($return_url === '') && defined('URL_SCHEME') && defined('HOSTNAME_SETTING') && defined('PATH')) {
        $return_url = URL_SCHEME . HOSTNAME_SETTING . PATH;
    }

    return $return_url;
}

/**
 * A renewal Stripe did not clearly answer: it may have been charged.
 *
 * @param int    $id      the subscription's id
 * @param string $message Stripe's or the transport's words
 * @param string $code
 * @return array
 */
function pg_payment_stripe_renewal_unclear($id, $message, $code)
{
    $answer = pg_payment_unclear(lang(array(
        'string' => 'No clear answer came from the payment service ({var:1}). Check the payment on the service\'s own screen before trying again.',
        'vars'   => array(($message !== '') ? $message : lang('no answer')))),
        array('message' => $message, 'code' => $code));
    $answer['log'] = array(pg_log_lang(array('string' => 'Stripe renewal of subscription #{var:1} got no clear answer: {var:2}{var:3}.', 'vars' => array((int) $id, (($message !== '') ? $message : pg_log_lang(array('string' => '(no message)'))), (($code !== '') ? ' (' . $code . ')' : '')))));

    return $answer;
}

/**
 * What a refusal of Stripe says of a renewal's charge. Only a refusal of the
 * card is the customer's: Stripe's card errors (402), and a payment method it
 * does not have or cannot charge. A Customer the account does not have, and
 * any other error, about the request or the moment (a parameter, too many
 * requests), mean that no card was asked. Pure.
 *
 * @param array $call pg_payment_stripe_call(), a 4xx
 * @return string refused or unsent
 */
function pg_payment_stripe_renewal_charge($call)
{
    // The customer's card was not asked: this account does not know them.
    if (pg_payment_stripe_account_raw($call) !== array()) {
        return 'unsent';
    }

    $error = (isset($call['body']['error']) && is_array($call['body']['error'])) ? $call['body']['error'] : array();
    $param = (isset($error['param']) && is_string($error['param'])) ? $error['param'] : '';

    return (($call['status'] === 402) || (($error['type'] ?? '') === 'card_error') || ($call['code'] === 'resource_missing')
            || (strpos($call['code'], 'payment_method_') === 0) || in_array($param, array('payment_method', 'customer'), true))
        ? 'refused'
        : 'unsent';
}

/**
 * A renewal Stripe refused. Its error is read by the staff, in the
 * subscription's history, so it keeps Stripe's words whatever the type.
 *
 * @param int    $id
 * @param string $message
 * @param string $code
 * @param string $type    the error's type, for the log when it has no code
 * @return array
 */
function pg_payment_stripe_renewal_refused($id, $message, $code, $type = '')
{
    $error = pg_payment_stripe_known_error($code);

    if ($error === '') {
        $error = ($message !== '') ? $message : lang('The payment was not accepted.');
    }

    return array(
        'success' => false,
        'charge'  => 'refused',
        'error'   => $error,
        'log'     => array(pg_log_lang(array('string' => 'Stripe renewal of subscription #{var:1} was not accepted: {var:2}{var:3}.', 'vars' => array((int) $id, (($message !== '') ? $message : pg_log_lang(array('string' => '(no message)'))), pg_payment_stripe_log_code($code, $type))))),
        'raw'     => array('message' => $message, 'code' => $code),
    );
}

/**
 * Whether Stripe refused the site's key rather than the request made with it:
 * 401 (no such key: wrong, rolled or expired) and 403 (a restricted key
 * without the permission), or a Customer Stripe says exists in live mode
 * while the site holds a test key. Any other refusal, a missing Customer
 * without those words included, is not certain to be about the key. Pure.
 *
 * @param array $call pg_payment_stripe_call()
 * @return array raw.keys for the answer: 'refused' or 'mode'; empty when not
 */
function pg_payment_stripe_keys_raw($call)
{
    // In Stripe's own words only: a proxy on the way answers 403 too.
    if (in_array($call['status'], array(401, 403), true) && isset($call['body']['error']['message'])) {
        return array('keys' => 'refused');
    }

    if (($call['code'] === 'resource_missing') && (stripos($call['message'], 'exists in live mode, but a test mode key') !== false)) {
        return array('keys' => 'mode');
    }

    return array();
}

/**
 * Whether Stripe says that the account of the site's key does not have the
 * Customer the card is kept for: another Stripe account's, one of the other
 * mode, or one deleted there. Its cards cannot be charged with this key, and
 * only a card entered again helps. A Customer that exists in live mode while
 * the key is a test key is the key's fault (pg_payment_stripe_keys_raw()); a
 * payment method alone that is missing is a card taken away. Pure.
 *
 * @param array $call pg_payment_stripe_call()
 * @return array raw.account for the answer: 'other'; empty when not
 */
function pg_payment_stripe_account_raw($call)
{
    if (!empty($call['ok']) || (($call['code'] ?? '') !== 'resource_missing') || (pg_payment_stripe_keys_raw($call) !== array())) {
        return array();
    }

    return ((($call['body']['error']['param'] ?? '') === 'customer') || (stripos((string) $call['message'], 'No such customer') === 0))
        ? array('account' => 'other')
        : array();
}

/**
 * Charges one period of a subscription to the kept card, off-session: the
 * customer is not there. The Customer's newest card is charged, so a card
 * added on Stripe's page (pg_payment_stripe_update_card_with()) takes over;
 * it is answered as the new card_ref for the caller to keep, and the card it
 * replaced is detached once the new one paid.
 *
 * A card whose bank asks the holder to confirm (authentication_required) is
 * confirmed again with a return address: the answer is a redirect to Stripe's
 * confirmation page, for the customer to open.
 *
 * The idempotency key is the charge's reference alone (the subscription, its
 * charge date and its retry count): the same attempt asked again is answered
 * with its first result, or refused when the card or the amount changed
 * meanwhile, never charged twice; the next step of the retry ladder is a new
 * charge.
 *
 * @param array    $subscription pg_subscription_driver_row(), card_ref opened,
 *                               with renewal_reference and the first order
 * @param array    $settings     pg_payment_stripe_settings()
 * @param callable $http
 * @return array an answer: paid, pending, redirect, a refusal, or unclear
 */
function pg_payment_stripe_charge_renewal_with($subscription, $settings, $http)
{
    return pg_payment_renewal_guard(function (&$sent) use ($subscription, $settings, $http) {
        return pg_payment_stripe_charge_renewal_steps($subscription, $settings, $http, $sent);
    });
}

/**
 * The name of a renewal's charge: the caller's, else one made of what names
 * the attempt. Pure.
 *
 * @param array $subscription
 * @return string
 */
function pg_payment_stripe_renewal_reference($subscription)
{
    $reference = isset($subscription['renewal_reference']) ? (string) $subscription['renewal_reference'] : '';

    return ($reference !== '') ? $reference : (int) ($subscription['id'] ?? 0) . '-' . (int) ($subscription['next_charge_at'] ?? 0) . '-' . (int) ($subscription['retry_count'] ?? 0);
}

/**
 * pg_payment_stripe_charge_renewal_with(), step by step.
 *
 * @param array    $subscription
 * @param array    $settings
 * @param callable $http
 * @param bool     $sent         set once the charge itself is asked for
 * @return array an answer
 */
function pg_payment_stripe_charge_renewal_steps($subscription, $settings, $http, &$sent)
{
    $subscription = is_array($subscription) ? $subscription : array();
    $card = pg_payment_stripe_card_ref_parts(isset($subscription['card_ref']) ? $subscription['card_ref'] : '');
    $id = (int) (isset($subscription['id']) ? $subscription['id'] : 0);
    $amount = (int) (isset($subscription['amount']) ? $subscription['amount'] : 0);
    $currency = strtolower(trim((string) (isset($subscription['currency']) ? $subscription['currency'] : '')));
    $currency = ($currency !== '') ? $currency : $settings['currency'];

    if ($card === null) {
        return pg_payment_renewal_unsent(lang('The subscription has no stored card.'));
    }

    $units = pg_payment_stripe_amount($amount, $currency);

    if (($settings['secret_key'] === '') || ($currency === '') || ($id <= 0) || ($units <= 0)) {
        return pg_payment_renewal_unsent(lang('This payment method is not available.'));
    }

    // The wallet not read leaves the stored card to be charged.
    $payment_method = $card[1];
    $listed = null;
    $cards = pg_payment_stripe_customer_cards_with($card[0], $settings, $http, $listed);

    if (pg_payment_stripe_account_raw($listed) !== array()) {
        $refused = pg_payment_stripe_renewal_refused($id, $listed['message'], $listed['code'], $listed['type']);
        $refused['charge'] = 'unsent';
        $refused['raw'] += pg_payment_stripe_account_raw($listed);

        return $refused;
    }

    // Stripe itself says there is no card: the customer took it away.
    if ($cards === array()) {
        return array('charge' => 'refused') + pg_payment_failure_logged(lang('The subscription has no stored card.'), array(pg_log_lang(array('string' => 'Stripe renewal of subscription #{var:1} was not made: the customer has no card left on Stripe.', 'vars' => array($id)))));
    }

    if ($cards !== null) {
        $payment_method = $cards[0];
    }

    $reference = pg_payment_stripe_renewal_reference($subscription);
    // No order_id: the webhook would take the renewal for the first order.
    // A renewal message is taken only for the subscription it belongs to: the
    // charge names itself and the first order.
    $metadata = array('subscription_id' => (string) $id, 'renewal' => $reference);

    if (isset($subscription['order']['reference_code']) && ((string) $subscription['order']['reference_code'] !== '')) {
        $metadata['reference_code'] = (string) $subscription['order']['reference_code'];
    }

    $params = array(
        'amount'               => $units,
        'currency'             => $currency,
        'customer'             => $card[0],
        'payment_method'       => $payment_method,
        'off_session'          => true,
        'confirm'              => true,
        'payment_method_types' => pg_payment_stripe_method_types($currency, $settings, true),
        // Nobody is there to take a held renewal on Stripe's screen.
        'capture_method'       => 'automatic',
        'metadata'             => $metadata,
        'description'          => 'Subscription #' . $id,
        'expand'               => array('payment_method'),
    );

    // An answer that is lost is asked for once more under the same key.
    $sent = true;
    $call = pg_payment_stripe_charge_call($http, $settings, $params, 'pg-renew-' . sha1($reference));

    if ($call['unsent']) {
        $sent = false;

        return pg_payment_renewal_unsent(lang('The payment service could not be reached.'), array('message' => $call['message'], 'code' => $call['code'], 'unreached' => true));
    }

    // The key was used with another card or amount: this attempt was sent
    // before, and its answer never came.
    $repeated = (isset($call['body']['error']['type']) && ($call['body']['error']['type'] === 'idempotency_error'));

    if (!$call['ok']) {
        if ($repeated || pg_payment_stripe_charge_unclear($call)) {
            return pg_payment_stripe_renewal_unclear($id, $call['message'], $call['code']);
        }

        if ($call['code'] === 'authentication_required') {
            return pg_payment_stripe_renewal_confirmation($id, $call, $payment_method, $subscription, $settings, $http);
        }

        $refused = pg_payment_stripe_renewal_refused($id, $call['message'], $call['code'], $call['type']);
        $refused['charge'] = pg_payment_stripe_renewal_charge($call);
        $refused['raw'] += pg_payment_stripe_keys_raw($call) + pg_payment_stripe_account_raw($call);

        return $refused;
    }

    $answer = pg_payment_stripe_renewal_intent_answer($call['body'], $id, $units, $currency, $amount);

    if (!empty($answer['success']) && ($payment_method !== $card[1])) {
        $answer['card_ref'] = pg_payment_stripe_card_ref($card[0], $payment_method);

        // The card it replaced is let go once the new one paid.
        $detach = pg_payment_stripe_call($http, $settings, 'POST', '/v1/payment_methods/' . $card[1] . '/detach');

        if (!$detach['ok']) {
            $answer['log'][] = pg_log_lang(array('string' => 'Stripe kept the replaced card of subscription #{var:1}: {var:2}.', 'vars' => array($id, ($detach['message'] !== '') ? $detach['message'] : pg_log_lang(array('string' => '(no message)')))));
        }
    }

    return $answer;
}

/**
 * What a renewal's PaymentIntent says of its charge. Pure but for the words.
 *
 * @param array  $intent
 * @param int    $id       the subscription's id
 * @param int    $units    the amount asked for, in Stripe's units
 * @param string $currency lowercase
 * @param int    $amount   the same in hundredths
 * @return array an answer: paid, pending, a refusal, or unclear when the
 *               intent is not this renewal's
 */
function pg_payment_stripe_renewal_intent_answer($intent, $id, $units, $currency, $amount)
{
    $intent_id = (isset($intent['id']) && is_string($intent['id'])) ? $intent['id'] : '';
    $belongs = (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $intent_id) === 1)
        && (isset($intent['object']) && ($intent['object'] === 'payment_intent'))
        && (isset($intent['metadata']['subscription_id']) && ((string) $intent['metadata']['subscription_id'] === (string) $id))
        && (isset($intent['amount']) && ((int) $intent['amount'] === $units))
        && (isset($intent['currency']) && (strtolower((string) $intent['currency']) === $currency));

    if (!$belongs) {
        return pg_payment_stripe_renewal_unclear($id, 'PaymentIntent ' . ($intent_id !== '' ? $intent_id : '(none)') . ' does not match the subscription', '');
    }

    $status = (isset($intent['status']) && is_string($intent['status'])) ? $intent['status'] : '';

    if (!in_array($status, array('succeeded', 'processing'), true)) {
        $error = (isset($intent['last_payment_error']) && is_array($intent['last_payment_error'])) ? $intent['last_payment_error'] : array();
        $code = isset($error['decline_code']) && is_scalar($error['decline_code']) ? (string) $error['decline_code'] : (isset($error['code']) && is_scalar($error['code']) ? (string) $error['code'] : '');
        $message = (isset($error['message']) && is_scalar($error['message'])) ? (string) $error['message'] : 'PaymentIntent ' . $intent_id . ' is ' . ($status !== '' ? $status : '(no status)');

        // Only an intent back at asking for a card was refused; one that waits
        // for anything else has no outcome yet.
        return ($status === 'requires_payment_method')
            ? pg_payment_stripe_renewal_refused($id, $message, $code, pg_payment_stripe_error_type($error))
            : pg_payment_stripe_renewal_unclear($id, $message, $code);
    }

    return array_merge(pg_payment_stripe_card_details($intent), array(
        'success'        => true,
        'status'         => ($status === 'succeeded') ? 'paid' : 'pending',
        'transaction_id' => $intent_id,
        'amount'         => $amount,
        'log'            => array(($status === 'succeeded')
            ? pg_log_lang(array('string' => 'Stripe renewal of subscription #{var:1} was paid ({var:2}).', 'vars' => array($id, $intent_id)))
            : pg_log_lang(array('string' => 'Stripe renewal of subscription #{var:1} is processing ({var:2}).', 'vars' => array($id, $intent_id)))),
    ));
}

/**
 * What became of a renewal charge whose answer was lost: the Customer's
 * PaymentIntents since it was sent, read by the charge's reference in their
 * metadata. One sent before references were is known by the subscription's
 * number and the time.
 *
 * @param array    $subscription as for pg_payment_stripe_charge_renewal_with()
 * @param array    $sent         reference, at, amount
 * @param array    $settings
 * @param callable $http
 * @return array an answer: paid, pending, redirect (the card holder must
 *               confirm), none (Stripe has no such charge, or it was
 *               cancelled there), a refusal, or unclear
 */
function pg_payment_stripe_renewal_result_with($subscription, $sent, $settings, $http)
{
    $subscription = is_array($subscription) ? $subscription : array();
    $card = pg_payment_stripe_card_ref_parts($subscription['card_ref'] ?? '');
    $id = (int) ($subscription['id'] ?? 0);
    $amount = (int) ($sent['amount'] ?? 0);
    $amount = ($amount > 0) ? $amount : (int) ($subscription['amount'] ?? 0);
    $currency = strtolower(trim((string) ($subscription['currency'] ?? '')));
    $currency = ($currency !== '') ? $currency : $settings['currency'];
    $reference = (string) ($sent['reference'] ?? '');

    if (($card === null) || ($settings['secret_key'] === '') || ($id <= 0)) {
        return pg_payment_stripe_renewal_unclear($id, '', '');
    }

    $call = pg_payment_stripe_call($http, $settings, 'GET', '/v1/payment_intents', array(
        'customer' => $card[0],
        // The two clocks may differ by some minutes.
        'created'  => array('gte' => max(0, (int) ($sent['at'] ?? 0) - 3600)),
        'limit'    => 100,
        'expand'   => array('data.payment_method', 'data.latest_charge'),
    ));

    if (!$call['ok'] || !isset($call['body']['data']) || !is_array($call['body']['data'])) {
        $answer = pg_payment_stripe_renewal_unclear($id, $call['message'], $call['code']);
        $answer['raw']['unreached'] = (($call['status'] === 0) || ($call['status'] >= 500));
        $answer['raw'] += pg_payment_stripe_account_raw($call);

        return $answer;
    }

    $found = array();

    foreach ($call['body']['data'] as $intent) {
        $metadata = (is_array($intent) && isset($intent['metadata']) && is_array($intent['metadata'])) ? $intent['metadata'] : array();
        $own = isset($metadata['subscription_id']) && ((string) $metadata['subscription_id'] === (string) $id)
            && (($reference !== '') ? (($metadata['renewal'] ?? '') === $reference) : !isset($metadata['renewal']));

        // Stripe lists the newest first; one that took the money counts before
        // any other.
        if ($own) {
            $found[(($intent['status'] ?? '') === 'succeeded') ? 0 : ((($intent['status'] ?? '') === 'processing') ? 1 : 2)][] = $intent;
        }
    }

    if ($found === array()) {
        if (!empty($call['body']['has_more'])) {
            return pg_payment_stripe_renewal_unclear($id, 'Stripe lists more payments than were read', '');
        }

        // An account that does not have the Customer has none of their
        // payments either: the charge may stand in the account it was sent to.
        $listed = null;

        if (pg_payment_stripe_customer_cards_with($card[0], $settings, $http, $listed) !== null) {
            return array('success' => true, 'status' => 'none');
        }

        $answer = pg_payment_stripe_renewal_unclear($id, $listed['message'], $listed['code']);
        $answer['raw']['unreached'] = (($listed['status'] === 0) || ($listed['status'] >= 500));
        $answer['raw'] += pg_payment_stripe_account_raw($listed);

        return $answer;
    }

    ksort($found);
    $intent = reset($found)[0];
    $status = (string) ($intent['status'] ?? '');

    if ($status === 'canceled') {
        return array('success' => true, 'status' => 'none');
    }

    $answer = pg_payment_stripe_renewal_intent_answer($intent, $id, pg_payment_stripe_amount($amount, $currency), $currency, $amount);

    // Given back on Stripe's screen: neither paid nor the customer's failure.
    if (!empty($answer['success']) && !empty($intent['latest_charge']['amount_refunded'])) {
        return pg_payment_stripe_renewal_unclear($id, 'PaymentIntent ' . $answer['transaction_id'] . ' was refunded', '');
    }

    $error = (isset($intent['last_payment_error']) && is_array($intent['last_payment_error'])) ? $intent['last_payment_error'] : array();

    if ((($error['code'] ?? '') === 'authentication_required') || ($status === 'requires_action')) {
        // The bank asked for the card holder: the confirmation starts here as
        // it would have at the charge.
        $url = $intent['next_action']['redirect_to_url']['url'] ?? '';

        if (($status === 'requires_action') && is_string($url) && ($url !== '')) {
            return array(
                'success'        => true,
                'status'         => 'redirect',
                'transaction_id' => (string) $intent['id'],
                'redirect_url'   => $url,
                'raw'            => array('code' => 'authentication_required'),
            );
        }

        $payment_method = $error['payment_method']['id'] ?? ($intent['payment_method']['id'] ?? $card[1]);

        return pg_payment_stripe_renewal_confirmation($id, array('message' => (string) ($error['message'] ?? ''), 'body' => array('error' => array('payment_intent' => $intent))),
            (string) $payment_method, $subscription, $settings, $http);
    }

    if (!empty($answer['success']) && isset($intent['payment_method']['id']) && ($intent['payment_method']['id'] !== $card[1])) {
        $answer['card_ref'] = pg_payment_stripe_card_ref($card[0], $intent['payment_method']['id']);
    }

    return $answer;
}

/**
 * What does not fit when a PaymentIntent is named as a subscription's renewal.
 * One the staff made on Stripe's screen names no subscription; one that names
 * another subscription or an order is not this renewal's. Pure.
 *
 * @param array  $intent   payment_method and latest_charge expanded
 * @param int    $id       the subscription's id
 * @param string $customer the Customer the subscription is charged to
 * @param int    $amount   hundredths
 * @param string $currency lowercase
 * @return array pg_payment_renewal_misfit()'s arguments; empty when it fits
 */
function pg_payment_stripe_renewal_misfit($intent, $id, $customer, $amount, $currency)
{
    $metadata = (isset($intent['metadata']) && is_array($intent['metadata'])) ? $intent['metadata'] : array();
    $of = $intent['customer']['id'] ?? ($intent['customer'] ?? '');
    $paid_in = strtolower(is_scalar($intent['currency'] ?? null) ? (string) $intent['currency'] : '');
    $charge = (isset($intent['latest_charge']) && is_array($intent['latest_charge'])) ? $intent['latest_charge'] : array();

    if (!is_string($of) || ($of !== $customer) || isset($metadata['order_id'])
        || (isset($metadata['subscription_id']) && ((string) $metadata['subscription_id'] !== (string) $id))) {
        return array('customer');
    }

    $money = array(
        array((int) pg_payment_stripe_hundredths($intent['amount'] ?? 0, $paid_in), strtoupper($paid_in)),
        array((int) $amount, strtoupper($currency)),
    );

    if ($paid_in !== $currency) {
        return array('currency', $money[0], $money[1]);
    }

    if ((int) ($intent['amount'] ?? -1) !== pg_payment_stripe_amount($amount, $currency)) {
        return array('amount', $money[0], $money[1]);
    }

    if (($intent['status'] ?? '') !== 'succeeded') {
        return array('status');
    }

    return !empty($charge['amount_refunded']) ? array('refunded') : array();
}

/**
 * The PaymentIntent with a number the staff read on Stripe's screen, when it
 * paid a renewal of this subscription.
 *
 * @param array    $subscription pg_subscription_driver_row()
 * @param string   $number       pi_...
 * @param array    $settings
 * @param callable $http
 * @return array an answer: paid, a misfit (pg_payment_renewal_misfit()), or
 *               unclear when Stripe did not answer
 */
function pg_payment_stripe_renewal_payment_with($subscription, $number, $settings, $http)
{
    $subscription = is_array($subscription) ? $subscription : array();
    $card = pg_payment_stripe_card_ref_parts($subscription['card_ref'] ?? '');
    $id = (int) ($subscription['id'] ?? 0);
    $amount = (int) ($subscription['amount'] ?? 0);
    $currency = strtolower(trim((string) ($subscription['currency'] ?? '')));
    $currency = ($currency !== '') ? $currency : $settings['currency'];

    if (($card === null) || ($settings['secret_key'] === '') || ($id <= 0)) {
        return pg_payment_stripe_renewal_unclear($id, '', '');
    }

    if (preg_match('/^pi_[A-Za-z0-9]{1,80}$/D', (string) $number) !== 1) {
        return pg_payment_renewal_misfit('unknown');
    }

    $call = pg_payment_stripe_call($http, $settings, 'GET', '/v1/payment_intents/' . $number, array('expand' => array('payment_method', 'latest_charge')));

    if (!$call['ok']) {
        return ($call['status'] === 404) ? pg_payment_renewal_misfit('unknown') : pg_payment_stripe_renewal_unclear($id, $call['message'], $call['code']);
    }

    $intent = $call['body'];
    $misfit = pg_payment_stripe_renewal_misfit($intent, $id, $card[0], $amount, $currency);

    if ($misfit !== array()) {
        return pg_payment_renewal_misfit(...$misfit);
    }

    $intent['metadata'] = array('subscription_id' => (string) $id);

    return pg_payment_stripe_renewal_intent_answer($intent, $id, pg_payment_stripe_amount($amount, $currency), $currency, $amount);
}

/**
 * A renewal the card holder must confirm: the intent Stripe refused off-session
 * is confirmed again with a return address, which gives the confirmation page.
 *
 * @param int      $id
 * @param array    $call           pg_payment_stripe_call() of the refused charge
 * @param string   $payment_method
 * @param array    $subscription
 * @param array    $settings
 * @param callable $http
 * @return array an answer: redirect, paid or pending when the bank asked for
 *               nothing the second time, a refusal, or unclear
 */
function pg_payment_stripe_renewal_confirmation($id, $call, $payment_method, $subscription, $settings, $http)
{
    $intent_id = (isset($call['body']['error']['payment_intent']['id']) && is_string($call['body']['error']['payment_intent']['id'])) ? $call['body']['error']['payment_intent']['id'] : '';
    $return_url = pg_payment_stripe_subscription_return_url($subscription);

    if ((preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $intent_id) !== 1) || ($return_url === '')) {
        return pg_payment_stripe_renewal_refused($id, $call['message'], 'authentication_required');
    }

    $confirm = pg_payment_stripe_call($http, $settings, 'POST', '/v1/payment_intents/' . $intent_id . '/confirm',
        // The customer is given an address (redirect_to_url) to open, never a
        // step only Stripe.js can show.
        array('payment_method' => $payment_method, 'return_url' => $return_url, 'use_stripe_sdk' => false), 'pg-renew-confirm-' . sha1($intent_id . '|' . $payment_method));
    $next = (isset($confirm['body']['next_action']) && is_array($confirm['body']['next_action'])) ? $confirm['body']['next_action'] : array();
    $url = (isset($next['type'], $next['redirect_to_url']['url']) && ($next['type'] === 'redirect_to_url') && is_string($next['redirect_to_url']['url'])) ? $next['redirect_to_url']['url'] : '';

    // The confirmation is a charge too: its answer may be lost, or say that
    // the bank let it through this time.
    if (pg_payment_stripe_charge_unclear($confirm)) {
        return pg_payment_stripe_renewal_unclear($id, $confirm['message'], $confirm['code']);
    }

    if ($confirm['ok'] && in_array($confirm['body']['status'] ?? '', array('succeeded', 'processing'), true)) {
        $amount = (int) ($subscription['amount'] ?? 0);
        $currency = strtolower(trim((string) ($subscription['currency'] ?? '')));
        $currency = ($currency !== '') ? $currency : $settings['currency'];

        return pg_payment_stripe_renewal_intent_answer($confirm['body'], $id, pg_payment_stripe_amount($amount, $currency), $currency, $amount);
    }

    if (!$confirm['ok'] || !isset($confirm['body']['status']) || ($confirm['body']['status'] !== 'requires_action') || (preg_match('#^https://[^\s/]+#i', $url) !== 1)) {
        return pg_payment_stripe_renewal_refused($id, ($confirm['message'] !== '') ? $confirm['message'] : $call['message'], 'authentication_required');
    }

    return array(
        'success'        => true,
        'status'         => 'redirect',
        'transaction_id' => $intent_id,
        'redirect_url'   => $url,
        'log'            => array(pg_log_lang(array('string' => 'Stripe renewal of subscription #{var:1} waits for the card holder to confirm it ({var:2}).', 'vars' => array($id, $intent_id)))),
        'raw'            => array('code' => 'authentication_required'),
    );
}

/**
 * Stripe's page where the customer adds a new card: Checkout in setup mode
 * for the subscription's Customer. The card added there is the Customer's
 * newest, which the next renewal charges.
 *
 * @param array    $subscription pg_subscription_driver_row(); return_url
 *                               where Stripe sends the customer back
 * @param array    $settings
 * @param callable $http
 * @return array an answer: redirect to Stripe's page
 */
function pg_payment_stripe_update_card_with($subscription, $settings, $http)
{
    $subscription = is_array($subscription) ? $subscription : array();
    $card = pg_payment_stripe_card_ref_parts(isset($subscription['card_ref']) ? $subscription['card_ref'] : '');

    if ($card === null) {
        return pg_payment_failure(lang('The subscription has no stored card.'));
    }

    $id = (string) (int) (isset($subscription['id']) ? $subscription['id'] : 0);
    $return_url = pg_payment_stripe_subscription_return_url($subscription);

    // No idempotency key: each opening is a page of its own, as one that was
    // used cannot be opened again.
    $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/checkout/sessions', array(
        'mode'                 => 'setup',
        'customer'             => $card[0],
        'payment_method_types' => pg_payment_stripe_method_types($settings['currency'], $settings, true),
        'success_url'          => $return_url,
        'cancel_url'           => $return_url,
        'locale'               => pg_payment_stripe_checkout_locale($settings['locale']),
        'metadata'             => array('subscription_id' => $id),
        'setup_intent_data'    => array('metadata' => array('subscription_id' => $id)),
    ));

    $url = (isset($call['body']['url']) && is_string($call['body']['url'])) ? $call['body']['url'] : '';

    // Asking for a page changes nothing at Stripe: never unclear.
    if (!$call['ok'] || (preg_match('#^https://[^\s/]+#i', $url) !== 1)) {
        return pg_payment_failure(($call['message'] !== '') ? $call['message'] : lang('The payment service could not be reached.'), array('message' => $call['message'], 'code' => $call['code']) + pg_payment_stripe_keys_raw($call) + pg_payment_stripe_account_raw($call));
    }

    return array('success' => true, 'status' => 'redirect', 'redirect_url' => $url);
}

/**
 * Stripe's page where the customer enters a card for a subscription another
 * service charged until now: a Customer is made, and Checkout in setup mode
 * keeps the card for it. The SetupIntent of that mode is for off-session use,
 * so the bank confirms the card now and Stripe shows the customer that later
 * payments are taken without them.
 *
 * @param array    $subscription pg_subscription_driver_row(), order, return_url
 * @param array    $settings
 * @param callable $http
 * @return array an answer: redirect to Stripe's page, state.page its session
 */
function pg_payment_stripe_new_card_with($subscription, $settings, $http)
{
    $subscription = is_array($subscription) ? $subscription : array();
    $id = (int) ($subscription['id'] ?? 0);

    if (($settings['secret_key'] === '') || ($id <= 0)) {
        return pg_payment_failure(lang('This payment method is not available.'));
    }

    $order = (isset($subscription['order']) && is_array($subscription['order'])) ? $subscription['order'] : array();
    $failed = function ($call) {
        // Asking for a page charges nothing: never unclear.
        return pg_payment_failure(($call['message'] !== '') ? $call['message'] : lang('The payment service could not be reached.'), array('message' => $call['message'], 'code' => $call['code']) + pg_payment_stripe_keys_raw($call));
    };
    $customer = array('metadata' => array('subscription_id' => (string) $id));
    $user_id = (int) ($subscription['user_id'] ?? 0);

    if ($user_id > 0) {
        $customer['metadata']['user_id'] = (string) $user_id;
    }

    $email = pg_payment_stripe_order_value($order, 'billing_email_address');
    $name = trim(pg_payment_stripe_order_value($order, 'billing_first_name') . ' ' . pg_payment_stripe_order_value($order, 'billing_last_name'));

    if ($email !== '') {
        $customer['email'] = $email;
    }

    if ($name !== '') {
        $customer['name'] = $name;
    }

    // No idempotency key: each opening is a page of its own, as one that was
    // used cannot be opened again.
    $made = pg_payment_stripe_call($http, $settings, 'POST', '/v1/customers', $customer);
    $customer_id = (isset($made['body']['id']) && is_string($made['body']['id'])) ? $made['body']['id'] : '';

    if (!$made['ok'] || (preg_match('/^cus_[A-Za-z0-9]{1,100}$/', $customer_id) !== 1)) {
        return $failed($made);
    }

    $return_url = pg_payment_stripe_subscription_return_url($subscription);
    $metadata = array('subscription_id' => (string) $id, 'new_card' => '1');
    $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/checkout/sessions', array(
        'mode'                 => 'setup',
        'customer'             => $customer_id,
        'payment_method_types' => pg_payment_stripe_method_types((string) ($subscription['currency'] ?? ''), $settings, true),
        'success_url'          => $return_url,
        'cancel_url'           => $return_url,
        'locale'               => pg_payment_stripe_checkout_locale($settings['locale']),
        'metadata'             => $metadata,
        'setup_intent_data'    => array('metadata' => $metadata),
    ));
    $url = (isset($call['body']['url']) && is_string($call['body']['url'])) ? $call['body']['url'] : '';
    $page = (isset($call['body']['id']) && is_string($call['body']['id'])) ? $call['body']['id'] : '';

    if (!$call['ok'] || (preg_match('#^https://[^\s/]+#i', $url) !== 1) || (preg_match('/^cs_[A-Za-z0-9_]{1,97}$/', $page) !== 1)) {
        return $failed($call);
    }

    return array('success' => true, 'status' => 'redirect', 'redirect_url' => $url, 'state' => array('page' => $page));
}

/**
 * What became of the page pg_payment_stripe_new_card_with() opened, read from
 * Stripe: the session must be this subscription's and its SetupIntent must
 * have kept a card for off-session charges.
 *
 * @param array    $subscription
 * @param string   $page     the session's id
 * @param array    $settings
 * @param callable $http
 * @return array an answer: saved with card_ref, none, or a failure when
 *               Stripe did not say
 */
function pg_payment_stripe_new_card_result_with($subscription, $page, $settings, $http)
{
    if (preg_match('/^cs_[A-Za-z0-9_]{1,97}$/', (string) $page) !== 1) {
        return array('success' => true, 'status' => 'none');
    }

    $call = pg_payment_stripe_call($http, $settings, 'GET', '/v1/checkout/sessions/' . $page, array('expand' => array('setup_intent.payment_method')));

    if (!$call['ok']) {
        // A session these keys do not know keeps no card for them.
        return ($call['code'] === 'resource_missing')
            ? array('success' => true, 'status' => 'none')
            : pg_payment_failure(($call['message'] !== '') ? $call['message'] : lang('The payment service could not be reached.'), array('message' => $call['message'], 'code' => $call['code']));
    }

    $session = $call['body'];
    $intent = (isset($session['setup_intent']) && is_array($session['setup_intent'])) ? $session['setup_intent'] : array();
    $card_ref = pg_payment_stripe_setup_card_ref($intent);

    if (($card_ref === '') || ((string) ($session['metadata']['subscription_id'] ?? '') !== (string) (int) ($subscription['id'] ?? 0))) {
        return array('success' => true, 'status' => 'none');
    }

    $last4 = $intent['payment_method']['card']['last4'] ?? '';

    return array('success' => true, 'status' => 'saved', 'card_ref' => $card_ref, 'card_last4' => is_string($last4) ? $last4 : '');
}

/**
 * The site's language as a locale Stripe Checkout takes. Checkout refuses the
 * whole session for a value outside its list, and the list writes a region
 * in capitals (pt-BR): a region it does not have falls back to the language,
 * a language it does not have to the visitor's browser ('auto'). Pure.
 *
 * @param string $locale pg_payment_stripe_settings()['locale'], any case
 * @return string
 */
function pg_payment_stripe_checkout_locale($locale)
{
    $supported = array('bg', 'cs', 'da', 'de', 'el', 'en', 'en-GB', 'es', 'es-419', 'et', 'fi', 'fil', 'fr', 'fr-CA', 'hr', 'hu', 'id', 'it', 'ja', 'ko', 'lt', 'lv', 'ms', 'mt', 'nb', 'nl', 'pl', 'pt', 'pt-BR', 'ro', 'ru', 'sk', 'sl', 'sv', 'th', 'tr', 'vi', 'zh', 'zh-HK', 'zh-TW');
    $by_lower = array_combine(array_map('strtolower', $supported), $supported);
    $locale = strtolower(trim((string) $locale));

    if (isset($by_lower[$locale])) {
        return $by_lower[$locale];
    }

    $language = strstr($locale, '-', true);

    return (($language !== false) && isset($by_lower[$language])) ? $by_lower[$language] : 'auto';
}

/**
 * Lets go of the subscription's cards at Stripe: every card of its Customer
 * is detached (the one a card update added too); the subscription itself ends
 * store-side.
 *
 * @param array    $subscription pg_subscription_driver_row()
 * @param array    $settings
 * @param callable $http
 * @return array an answer: cancelled
 */
function pg_payment_stripe_subscription_cancel_with($subscription, $settings, $http)
{
    $subscription = is_array($subscription) ? $subscription : array();
    $card = pg_payment_stripe_card_ref_parts(isset($subscription['card_ref']) ? $subscription['card_ref'] : '');

    if ($card === null) {
        return pg_payment_failure(lang('The subscription has no stored card.'));
    }

    $cards = pg_payment_stripe_customer_cards_with($card[0], $settings, $http);

    foreach (($cards === null) ? array($card[1]) : $cards as $payment_method) {
        $call = pg_payment_stripe_call($http, $settings, 'POST', '/v1/payment_methods/' . $payment_method . '/detach');

        if (!$call['ok']) {
            return pg_payment_failure(($call['message'] !== '') ? $call['message'] : lang('The payment service could not be reached.'), array('message' => $call['message'], 'code' => $call['code']));
        }
    }

    return array('success' => true, 'status' => 'cancelled');
}

/* ---------------------------------------------------------------------------
   Webhook: the messages Stripe sends on its own
   --------------------------------------------------------------------------- */

/**
 * How old a signed message may be, in seconds: Stripe's own libraries use
 * five minutes, so a message caught and posted again later is refused.
 *
 * @return int
 */
function pg_payment_stripe_signature_tolerance()
{
    return 300;
}

/**
 * Checks a Stripe-Signature header: t=<unix time>,v1=<hex>[,v1=...][,v0=...].
 * v1 is HMAC-SHA256 of "<t>.<body>" with the endpoint's signing secret;
 * while a secret is rolled Stripe signs with both and sends one v1 each, so
 * any of them may match. v0 (the test-mode scheme of old) is never read.
 *
 * @param string $header
 * @param string $body     the raw request body, byte for byte
 * @param string $secret   whsec_...
 * @param int    $now      unix time
 * @return string '' when it is signed in time, else missing, invalid or stale
 */
function pg_payment_stripe_signature_check($header, $body, $secret, $now)
{
    $header = trim((string) $header);

    if ($header === '') {
        return 'missing';
    }

    $time = null;
    $signatures = array();

    foreach (explode(',', $header) as $part) {
        $pair = explode('=', trim($part), 2);

        if (count($pair) !== 2) {
            continue;
        }

        if (($pair[0] === 't') && (preg_match('/^[0-9]{1,12}$/', $pair[1]) === 1)) {
            $time = (int) $pair[1];
        } elseif (($pair[0] === 'v1') && (preg_match('/^[0-9a-f]{64}$/', $pair[1]) === 1)) {
            $signatures[] = $pair[1];
        }
    }

    if (($time === null) || !$signatures || ((string) $secret === '')) {
        return 'invalid';
    }

    $expected = hash_hmac('sha256', $time . '.' . (string) $body, (string) $secret);
    $matched = false;

    foreach ($signatures as $signature) {
        if (hash_equals($expected, $signature)) {
            $matched = true;
        }
    }

    if (!$matched) {
        return 'invalid';
    }

    // Checked after the signature, so a wrong secret is never reported as a
    // clock problem.
    if (abs((int) $now - $time) > pg_payment_stripe_signature_tolerance()) {
        return 'stale';
    }

    return '';
}

/**
 * An amount of a Stripe object as text for a log line: "47.14 TRY".
 *
 * @param mixed  $amount   Stripe's units
 * @param string $currency
 * @return string
 */
function pg_payment_stripe_log_amount($amount, $currency)
{
    $hundredths = pg_payment_stripe_hundredths($amount, $currency);

    return ($hundredths === null) ? '' : pg_payment_decimal($hundredths) . ' ' . strtoupper((string) $currency);
}

/**
 * What a renewal's message carries of the charge it is about: the name it was
 * sent under and the first order's reference, '' for one sent without. Pure.
 *
 * @param array $object the event's PaymentIntent
 * @return array renewal, reference_code
 */
function pg_payment_stripe_event_renewal($object)
{
    $text = function ($name) use ($object) {
        return (isset($object['metadata'][$name]) && is_scalar($object['metadata'][$name])) ? trim((string) $object['metadata'][$name]) : '';
    };

    return array('renewal' => $text('renewal'), 'reference_code' => $text('reference_code'));
}

/**
 * What an order keeps of the card a setup_intent.succeeded message reports.
 * The message names the payment method by its id alone, so it is read once;
 * a read that fails leaves the card saved and gives a line for the log.
 *
 * @param array         $intent   the event's SetupIntent, which kept its card
 * @param array         $settings pg_payment_stripe_settings()
 * @param callable|null $http     null: nothing is read
 * @return array details (pg_payment_stripe_card_details(), empty when not
 *               known), log (lines)
 */
function pg_payment_stripe_saved_card_details($intent, $settings, $http)
{
    $method = $intent['payment_method'];

    if (is_array($method)) {
        return array('details' => pg_payment_stripe_card_details($intent), 'log' => array());
    }

    if ($http === null) {
        return array('details' => array(), 'log' => array());
    }

    $reason = pg_payment_no_keys_message();

    if ((string) ($settings['secret_key'] ?? '') !== '') {
        $call = pg_payment_stripe_call($http, $settings, 'GET', '/v1/payment_methods/' . $method);

        if ($call['ok'] && isset($call['body']['id']) && ($call['body']['id'] === $method)) {
            return array('details' => pg_payment_stripe_card_details(array('payment_method' => $call['body'])), 'log' => array());
        }

        $reason = ($call['message'] !== '') ? $call['message'] : 'HTTP ' . $call['status'];
    }

    return array('details' => array(), 'log' => array(pg_log_lang(array(
        'string' => 'The card was saved, but its last four digits could not be read from Stripe ({var:1}: {var:2}).',
        'vars'   => array($method, $reason)))));
}

/**
 * A message Stripe sent to payment_callback.php?driver=stripe. Only a
 * message signed with the endpoint's secret is read. These events are
 * answered; the callback decides what the store does with each
 * (pg_payment_notify_outcome()):
 *
 *   payment_intent.succeeded  paid: the payment of an order (metadata
 *                             order_id) went through, perhaps after the
 *                             visitor left the 3-D Secure page, or days
 *                             after the order was placed while it was
 *                             processing (a bank debit); or a
 *                             subscription's renewal (metadata
 *                             subscription_id, order_reference
 *                             'subscription-<id>', raw.subscription_id)
 *   payment_intent.amount_capturable_updated
 *                             authorized: the payment of an order was
 *                             approved and is held on the card, perhaps
 *                             after the visitor left the 3-D Secure page; a
 *                             capture of a part of it is not used
 *   payment_intent.payment_failed
 *                             cancelled: the payment of an order failed and
 *                             nothing was taken (a declined attempt at the
 *                             checkout, or a processing debit that bounced);
 *                             or a subscription's renewal failed (metadata
 *                             subscription_id, not authentication_required):
 *                             a failure with raw.renewal_failed, acknowledged
 *                             as not used once the renewal writer took it
 *   setup_intent.succeeded    saved: the card of an order that charges nothing
 *                             today was kept for its renewals (metadata
 *                             order_id), perhaps after the visitor left the
 *                             bank's page; transaction_id is the
 *                             SetupIntent's. The card a customer replaces on
 *                             the update page names no order: ignored
 *   charge.refunded           refunded: money was given back, by the store's
 *                             own refund or on Stripe's screen (amount:
 *                             everything refunded so far, cumulative)
 *   charge.dispute.created    pending: the card holder disputes the payment
 *   refund.failed             failed: a refund Stripe had accepted came back;
 *                             raw.refund names it (key, reference, message)
 *
 * The log line names the event without its end; the callback finishes it
 * with the order it found and what it did (pg_payment_notify_outcome()).
 *
 * Every other event, and a payment that names no order of this store, is a
 * failure with raw.ignored set: the callback acknowledges it, so Stripe does
 * not send it again.
 *
 * @param array  $headers  lowercase name => value (pg_payment_request_headers())
 * @param string $body     the raw body
 * @param array  $settings pg_payment_stripe_settings()
 * @param int    $now      unix time
 * @param callable|null $http reads the digits of a saved card, which the
 *                         message lacks; null leaves them out
 * @return array an answer; order_reference is the order id from the
 *               metadata, or the PaymentIntent's id the order keeps as its
 *               transaction id
 */
function pg_payment_stripe_notify_with($headers, $body, $settings, $now, $http = null)
{
    $header = (is_array($headers) && isset($headers['stripe-signature']) && is_string($headers['stripe-signature'])) ? $headers['stripe-signature'] : '';
    $secret = isset($settings['webhook_secret']) ? (string) $settings['webhook_secret'] : '';

    if ($secret === '') {
        return pg_payment_failure(lang('No webhook signing secret is stored for Stripe.'), array('signature' => 'no_secret'));
    }

    $check = pg_payment_stripe_signature_check($header, $body, $secret, $now);

    if ($check !== '') {
        return pg_payment_failure(lang('The message is not signed by Stripe.'), array('signature' => $check));
    }

    $event = json_decode((string) $body, true);
    $type = (is_array($event) && isset($event['type']) && is_string($event['type'])) ? $event['type'] : '';
    $object = (is_array($event) && isset($event['data']['object']) && is_array($event['data']['object'])) ? $event['data']['object'] : null;

    if (($type === '') || ($object === null)) {
        return pg_payment_failure(lang('The message cannot be read.'), array('signature' => 'valid'));
    }

    $ignored = array('success' => false, 'error' => lang('This message is not used.'), 'raw' => array('signature' => 'valid', 'ignored' => true, 'event' => $type));
    $text = function ($name) use ($object) {
        return (isset($object[$name]) && is_string($object[$name])) ? $object[$name] : '';
    };
    $currency = $text('currency');
    $raw = array('signature' => 'valid', 'event' => $type, 'id' => $text('id'), 'currency' => strtoupper($currency));

    // The events the webhook help asks for; any other is acknowledged unused.
    if (!in_array($type, pg_payment_stripe_webhook_events(), true)) {
        return $ignored;
    }

    switch ($type) {
        case 'payment_intent.succeeded':
            $order_id = (isset($object['metadata']['order_id']) && is_scalar($object['metadata']['order_id'])) ? trim((string) $object['metadata']['order_id']) : '';
            $subscription_id = (isset($object['metadata']['subscription_id']) && is_scalar($object['metadata']['subscription_id'])) ? trim((string) $object['metadata']['subscription_id']) : '';
            $amount = isset($object['amount_received']) ? $object['amount_received'] : null;

            // A renewal's payment names its subscription, never an order:
            // the callback hands it to the renewal writer, which takes it only
            // when the cron left the row waiting (a confirmation link).
            if (($order_id === '') && (preg_match('/^[1-9][0-9]{0,9}$/', $subscription_id) === 1) && (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $text('id')) === 1)) {
                return array(
                    'success'         => true,
                    'status'          => 'paid',
                    'transaction_id'  => $text('id'),
                    'order_reference' => 'subscription-' . $subscription_id,
                    'amount'          => pg_payment_stripe_hundredths($amount, $currency),
                    'log'             => array(pg_log_lang(array('string' => 'Stripe reports that payment {var:1} of {var:2} for subscription {var:3} succeeded', 'vars' => array($text('id'), pg_payment_stripe_log_amount($amount, $currency), $subscription_id)))),
                    'raw'             => $raw + array('subscription_id' => $subscription_id) + pg_payment_stripe_event_renewal($object),
                );
            }

            if ((preg_match('/^[1-9][0-9]{0,18}$/', $order_id) !== 1) || (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $text('id')) !== 1)) {
                return $ignored;
            }

            return array(
                'success'         => true,
                'status'          => 'paid',
                'transaction_id'  => $text('id'),
                'order_reference' => $order_id,
                'amount'          => pg_payment_stripe_hundredths($amount, $currency),
                // The card a subscription line kept: the order completed
                // from this message gets its subscriptions.
                'card_ref'        => pg_payment_stripe_intent_card_ref($object),
                // A local method (BLIK, ...) the order keeps in card_type
                // when the visitor never came back to the store.
                'card_brand'      => pg_payment_stripe_event_method_name($object),
                'log'             => array(pg_log_lang(array('string' => 'Stripe reports that payment {var:1} of {var:2} succeeded', 'vars' => array($text('id'), pg_payment_stripe_log_amount($amount, $currency))))),
                // Tells this store's order from one of the same number in
                // another shop on the account (pg_payment_notify_second_payment()).
                'raw'             => $raw + array('reference_code' => (isset($object['metadata']['reference_code']) && is_string($object['metadata']['reference_code'])) ? trim($object['metadata']['reference_code']) : ''),
            );

        case 'payment_intent.amount_capturable_updated':
            $order_id = (isset($object['metadata']['order_id']) && is_scalar($object['metadata']['order_id'])) ? trim((string) $object['metadata']['order_id']) : '';
            $amount = isset($object['amount_capturable']) ? $object['amount_capturable'] : null;

            // The same event follows a capture of a part of the amount, which
            // is about an order placed long before: only money held in full
            // says that the visitor's payment went through.
            if ((preg_match('/^[1-9][0-9]{0,18}$/', $order_id) !== 1) || (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $text('id')) !== 1)
                || ($text('status') !== 'requires_capture') || ((int) ($object['amount_received'] ?? 0) !== 0)) {
                return $ignored;
            }

            return array(
                'success'         => true,
                'status'          => 'authorized',
                'transaction_id'  => $text('id'),
                'order_reference' => $order_id,
                'amount'          => pg_payment_stripe_hundredths($amount, $currency),
                'card_ref'        => pg_payment_stripe_intent_card_ref($object),
                'card_brand'      => pg_payment_stripe_event_method_name($object),
                'log'             => array(pg_log_lang(array('string' => 'Stripe reports that payment {var:1} of {var:2} was authorized and is held on the card', 'vars' => array($text('id'), pg_payment_stripe_log_amount($amount, $currency))))),
                'raw'             => $raw + array('reference_code' => (isset($object['metadata']['reference_code']) && is_string($object['metadata']['reference_code'])) ? trim($object['metadata']['reference_code']) : ''),
            );

        case 'payment_intent.payment_failed':
            $order_id = (isset($object['metadata']['order_id']) && is_scalar($object['metadata']['order_id'])) ? trim((string) $object['metadata']['order_id']) : '';
            $subscription_id = (isset($object['metadata']['subscription_id']) && is_scalar($object['metadata']['subscription_id'])) ? trim((string) $object['metadata']['subscription_id']) : '';
            $error = (isset($object['last_payment_error']) && is_array($object['last_payment_error'])) ? $object['last_payment_error'] : array();
            $code = (isset($error['code']) && is_string($error['code'])) ? $error['code'] : '';
            $message = (isset($error['message']) && is_string($error['message'])) ? trim($error['message']) : '';

            // An order's payment failed: nothing was taken. The callback
            // leaves an order still at the checkout alone (the visitor may
            // pay again) and raises an alert for one placed while its
            // payment was processing, the way PayPal's DENIED is told.
            if (($order_id !== '') && (preg_match('/^[1-9][0-9]{0,18}$/', $order_id) === 1) && (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $text('id')) === 1)) {
                $amount = isset($object['amount']) ? $object['amount'] : null;

                return array(
                    'success'         => true,
                    'status'          => 'cancelled',
                    'transaction_id'  => $text('id'),
                    'order_reference' => $order_id,
                    'amount'          => pg_payment_stripe_hundredths($amount, $currency),
                    'log'             => array(pg_log_lang(array('string' => 'Stripe reports that payment {var:1} of {var:2} failed ({var:3}): nothing was taken. Do not ship it', 'vars' => array($text('id'), pg_payment_stripe_log_amount($amount, $currency), ($code !== '') ? $code : pg_log_lang(array('string' => 'none given')))))),
                    'raw'             => $raw + array('code' => $code),
                );
            }

            // Otherwise only a renewal's failure is read.
            // authentication_required is the off-session refusal that started
            // the confirmation the row now waits for, never its outcome.
            if (($order_id !== '') || (preg_match('/^[1-9][0-9]{0,9}$/', $subscription_id) !== 1)
                || (preg_match('/^pi_[A-Za-z0-9]{1,250}$/', $text('id')) !== 1) || ($code === 'authentication_required')) {
                return $ignored;
            }

            // A failure answer acknowledged as not used: the callback hands it
            // to the renewal writer first, which takes it only for a held row.
            return array(
                'success'        => false,
                'error'          => ($message !== '') ? $message : lang('The payment was not accepted.'),
                'transaction_id' => $text('id'),
                'log'            => array(pg_log_lang(array('string' => 'Stripe reports that payment {var:1} for subscription {var:2} failed ({var:3})', 'vars' => array($text('id'), $subscription_id, ($code !== '') ? $code : pg_log_lang(array('string' => 'none given')))))),
                'raw'            => $raw + array('ignored' => true, 'subscription_id' => $subscription_id, 'renewal_failed' => true, 'code' => $code) + pg_payment_stripe_event_renewal($object),
            );

        case 'setup_intent.succeeded':
            $subscription_id = (isset($object['metadata']['subscription_id']) && is_scalar($object['metadata']['subscription_id'])) ? trim((string) $object['metadata']['subscription_id']) : '';

            // A card entered to bring a subscription over from another
            // service (pg_payment_stripe_new_card_with()): the store reads
            // the page itself before it moves anything.
            if (!empty($object['metadata']['new_card']) && (preg_match('/^[1-9][0-9]{0,9}$/', $subscription_id) === 1) && (pg_payment_stripe_setup_card_ref($object) !== '')) {
                return array(
                    'success'         => true,
                    'status'          => 'saved',
                    'transaction_id'  => $text('id'),
                    'order_reference' => 'subscription-' . $subscription_id,
                    'card_ref'        => pg_payment_stripe_setup_card_ref($object),
                    'raw'             => $raw + array('new_card' => (int) $subscription_id),
                );
            }

            $metadata = array('order_id' => '', 'reference_code' => '', 'currency' => '');

            foreach ($metadata as $name => $value) {
                $metadata[$name] = (isset($object['metadata'][$name]) && is_scalar($object['metadata'][$name])) ? trim((string) $object['metadata'][$name]) : '';
            }

            $card_ref = pg_payment_stripe_setup_card_ref($object);

            if ((preg_match('/^[1-9][0-9]{0,18}$/', $metadata['order_id']) !== 1) || (preg_match('/^seti_[A-Za-z0-9]{1,250}$/', $text('id')) !== 1) || ($card_ref === '')) {
                return $ignored;
            }

            $card = pg_payment_stripe_saved_card_details($object, $settings, $http);

            return $card['details'] + array(
                'success'         => true,
                'status'          => 'saved',
                'transaction_id'  => $text('id'),
                'order_reference' => $metadata['order_id'],
                'card_ref'        => $card_ref,
                'log'             => array_merge(array(pg_log_lang(array('string' => 'Stripe reports that a card was saved without a payment ({var:1})', 'vars' => array($text('id'))))), $card['log']),
                'raw'             => array('currency' => strtoupper($metadata['currency']), 'reference_code' => $metadata['reference_code']) + $raw,
            );

        case 'refund.failed':
            if (preg_match('/^(pi|ch)_[A-Za-z0-9]{1,250}$/', ($text('payment_intent') !== '') ? $text('payment_intent') : $text('charge'), $refunded) !== 1) {
                return $ignored;
            }

            return array(
                'success'          => true,
                'status'           => 'failed',
                'transaction_id'   => $refunded[0],
                'order_reference'  => $refunded[0],
                'amount'           => pg_payment_stripe_hundredths($object['amount'] ?? null, $currency),
                'refund_reference' => $text('id'),
                'log'              => array(pg_log_lang(array('string' => 'Stripe reports that refund {var:1} of payment {var:2} failed', 'vars' => array($text('id'), $refunded[0])))),
                'raw'              => $raw + array('refund' => array(
                    'key'       => is_string($object['metadata']['refund_key'] ?? null) ? $object['metadata']['refund_key'] : '',
                    'reference' => $text('id'),
                    'message'   => $text('failure_reason'),
                )),
            );

        case 'charge.refunded':
        case 'charge.dispute.created':
            $intent = $text('payment_intent');

            // A payment the classic Stripe code took is a charge with no
            // PaymentIntent: its order keeps the charge's id, by which the
            // driver refunds it too.
            if ($intent === '') {
                $intent = ($type === 'charge.refunded') ? $text('id') : $text('charge');
            }

            if (preg_match('/^(pi|ch)_[A-Za-z0-9]{1,250}$/', $intent) !== 1) {
                return $ignored;
            }

            $order_id = (isset($object['metadata']['order_id']) && is_scalar($object['metadata']['order_id'])) ? trim((string) $object['metadata']['order_id']) : '';

            if ($type === 'charge.refunded') {
                $amount = isset($object['amount_refunded']) ? $object['amount_refunded'] : null;
                $line = pg_log_lang(array('string' => 'Stripe reports that {var:1} of payment {var:2} was refunded on Stripe', 'vars' => array(pg_payment_stripe_log_amount($amount, $currency), $intent)));
                $status = 'refunded';
            } else {
                $amount = isset($object['amount']) ? $object['amount'] : null;
                $line = pg_log_lang(array('string' => 'Stripe reports a dispute of {var:1} on payment {var:2} (reason: {var:3})', 'vars' => array(pg_payment_stripe_log_amount($amount, $currency), $intent, ($text('reason') !== '') ? $text('reason') : pg_log_lang(array('string' => 'none given')))));
                $status = 'pending';
                $raw['dispute'] = $text('id');
            }

            return array(
                'success'         => true,
                'status'          => $status,
                'transaction_id'  => $intent,
                'order_reference' => (preg_match('/^[1-9][0-9]{0,18}$/', $order_id) === 1) ? $order_id : $intent,
                'amount'          => pg_payment_stripe_hundredths($amount, $currency),
                'log'             => array($line),
                'raw'             => $raw,
            );
    }

    return $ignored;
}
