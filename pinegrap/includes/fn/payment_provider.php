<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which payment provider took an order's payment. orders.payment_driver keeps
 * the driver's key from the moment the payment is taken, so a refund, a void
 * and the provider's name follow the order when the store changes its gateway
 * later. It is empty for the gateways that are no drivers and for an order
 * from before the column. Every read and write asks pg_payment_provider_ready()
 * first: without the column a card order is credited to the gateway the store
 * has now, as before.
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
 * Whether orders.payment_driver exists.
 *
 * @return bool
 */
function pg_payment_provider_ready()
{
    return pg_schema_has('orders', 'payment_driver');
}

/**
 * The column for a SELECT list, ready to follow another one.
 *
 * @param string $table the table's name or alias with its dot, '' for none
 * @return string ", orders.payment_driver", or ", '' AS payment_driver"
 */
function pg_payment_provider_select($table = 'orders.')
{
    return pg_payment_provider_ready() ? ', ' . $table . 'payment_driver' : ", '' AS payment_driver";
}

/**
 * The column value an order is written with.
 *
 * @param mixed $key the driver that takes the payment, '' when none does
 * @return array payment_driver => key; array() without the column
 */
function pg_payment_provider_values($key)
{
    return pg_payment_provider_ready() ? array('payment_driver' => pg_payment_provider_key($key)) : array();
}

/**
 * A driver's key as the column holds it. Pure.
 *
 * @param mixed $key
 * @return string '' for anything that is no driver key
 */
function pg_payment_provider_key($key)
{
    return pg_payment_key_valid($key) ? $key : '';
}

/**
 * Who took an order's payment, and what says so. Pure over the registered
 * drivers.
 *
 *   recorded    orders.payment_driver
 *   method      a payment method of one driver (PayPal Checkout, PayTR)
 *   payment_id  a card payment whose id only Stripe gives (pi_, ch_)
 *   gateway     a card order that says nothing: the Payment Gateway value of
 *               now, which may not be the one that took it
 *
 * @param array  $order   payment_method, transaction_id, payment_driver (the
 *                        last two may be missing)
 * @param string $gateway the Payment Gateway value of now
 * @return array key ('' when no driver took it), source ('' then too)
 */
function pg_payment_provider_decide(array $order, $gateway)
{
    $method = (string) ($order['payment_method'] ?? '');
    $recorded = pg_payment_provider_key($order['payment_driver'] ?? '');

    if ($recorded !== '') {
        return array('key' => $recorded, 'source' => 'recorded');
    }

    if ($method !== 'Credit/Debit Card') {
        $key = pg_payment_driver_for_method($method);

        return array('key' => $key, 'source' => ($key !== '') ? 'method' : '');
    }

    if (preg_match('/^(pi|ch)_/', trim((string) ($order['transaction_id'] ?? ''))) === 1) {
        return array('key' => 'stripe', 'source' => 'payment_id');
    }

    $key = pg_payment_driver_for_gateway((string) $gateway);

    return array('key' => $key, 'source' => ($key !== '') ? 'gateway' : '');
}

/**
 * pg_payment_provider_decide() with the store's own gateway.
 *
 * @param array       $order
 * @param string|null $gateway null for ECOMMERCE_PAYMENT_GATEWAY
 * @return array key, source
 */
function pg_payment_provider(array $order, $gateway = null)
{
    if ($gateway === null) {
        $gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? ECOMMERCE_PAYMENT_GATEWAY : '';
    }

    return pg_payment_provider_decide($order, (string) $gateway);
}

/**
 * The key of the provider that is known to have taken an order's payment.
 * The gateway of now is only a guess, so it names nobody.
 *
 * @param array $order as for pg_payment_provider_decide()
 * @return string '' when it is not known
 */
function pg_payment_provider_known(array $order)
{
    $provider = pg_payment_provider_decide($order, '');

    return $provider['key'];
}

/**
 * The name of the provider that is known to have taken an order's payment.
 *
 * @param array $order as for pg_payment_provider_decide()
 * @return string '' when it is not known
 */
function pg_payment_provider_name(array $order)
{
    return pg_payment_provider_label(pg_payment_provider_known($order));
}

/**
 * A driver's name; the key itself for a driver that is no longer installed.
 *
 * @param string $key
 * @return string
 */
function pg_payment_provider_label($key)
{
    $label = pg_payment_driver_label($key);

    return ($label !== '') ? $label : (string) $key;
}

/**
 * Whether the store still holds a driver's keys. A driver that asks for none
 * keeps its own.
 *
 * @param string $key
 * @return bool false for a driver that is not installed
 */
function pg_payment_provider_keys_stored($key)
{
    $definition = pg_payment_driver($key);

    if (($definition === null) || !pg_payment_load($key)) {
        return false;
    }

    // Both iyzico drivers read the store's config.
    if ($definition['settings'] === 'config') {
        return pg_payment_builtin_keys_stored('Pay With Iyzico');
    }

    $fields = pg_payment_fields($key);

    return (pg_payment_fields_part($fields, 'keys') === array())
        || pg_payment_driver_keys_stored($fields, pg_payment_settings($key));
}

/**
 * The page of Connections that holds a driver's keys: both iyzico drivers
 * share one.
 *
 * @param string $key
 * @return string page key
 */
function pg_payment_provider_page($key)
{
    return ($key === 'pay_with_iyzico') ? 'iyzico' : (string) $key;
}

/**
 * The driver an order's money is given back or voided through: the one that
 * took the payment, while its keys are stored. An order that says nothing
 * asks the gateway of now, as it always did.
 *
 * @param array|string $order     the orders row; a payment method alone asks
 *                                the driver that takes it now
 * @param string       $operation refund or cancel
 * @param string|null  $gateway   as in pg_payment_provider()
 * @return string driver key, '' when it cannot be done from here
 */
function pg_payment_provider_driver($order, $operation, $gateway = null)
{
    if (!is_array($order)) {
        $key = pg_payment_order_driver((string) $order, $gateway);

        return (($key !== '') && pg_payment_can($key, $operation)) ? $key : '';
    }

    $provider = pg_payment_provider($order, $gateway);

    if (($provider['key'] === '') || !pg_payment_can($provider['key'], $operation)) {
        return '';
    }

    return (($provider['source'] === 'gateway') || pg_payment_provider_keys_stored($provider['key'])) ? $provider['key'] : '';
}

/**
 * The provider that took an order's payment while the store holds no keys for
 * it any more: the money can only be given back on that provider's own screen.
 *
 * @param array $order
 * @return string its name, '' when the order's provider can be asked or is
 *                not known
 */
function pg_payment_provider_without_keys(array $order)
{
    $key = pg_payment_provider_known($order);

    return (($key !== '') && !pg_payment_provider_keys_stored($key)) ? pg_payment_provider_label($key) : '';
}

/**
 * What the order screen offers for a payment: a refund through the provider
 * that took it, or, without its keys, the window that says where the money is
 * given back.
 *
 * @param array $order the orders row
 * @return array driver (key for pg_payment_call(), '' when it cannot be asked),
 *               service (the provider's name, '' when no refund is offered)
 */
function pg_payment_provider_refund_offer(array $order)
{
    $driver = pg_payment_refund_driver($order);

    return array('driver' => $driver, 'service' => ($driver !== '') ? pg_payment_provider_label($driver) : pg_payment_provider_without_keys($order));
}

/**
 * Whether the order screen can hold a refund of an order's payment at all: a
 * provider took it. One paid by bank transfer, on account or at the counter
 * has none there.
 *
 * @param array $order the orders row
 * @return bool
 */
function pg_payment_refund_on_order_screen(array $order)
{
    return (trim((string) ($order['transaction_id'] ?? '')) !== '') && (pg_payment_provider_refund_offer($order)['service'] !== '');
}

/**
 * Why an order's payment is not given back from here: the sentence for a
 * refund that was asked for all the same.
 *
 * @param array $order the orders row
 * @return string
 */
function pg_payment_provider_refund_refusal(array $order)
{
    $service = pg_payment_provider_without_keys($order);

    return ($service !== '')
        ? lang(array('string' => '{var:1} took this payment, and its keys are no longer stored on this site. The money cannot be sent back from here.', 'vars' => array($service)))
        : lang('This payment method cannot do that.');
}

/**
 * The order screen's refund window for a payment whose provider's keys are
 * gone: who took it, where it is given back and where that is recorded.
 *
 * @param array  $order     the orders row
 * @param string $keys_url  the provider's page of Connections, '' for whoever
 *                          may not open it
 * @return string HTML
 */
function pg_payment_provider_elsewhere_dialog(array $order, $keys_url = '')
{
    $service = h(pg_payment_provider_without_keys($order));
    $panel = pg_payment_provider_panel($order);

    return
        '<dialog class="dialog" id="payment-refund-modal" aria-labelledby="payment-refund-modal-label" data-pg-question>
            <div class="dialog-header">
                <h5 class="dialog-title" id="payment-refund-modal-label">' . h(lang('Payment Refund')) . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <p>' . lang(array('string' => '{var:1} took this payment, and its keys are no longer stored on this site. The money cannot be sent back from here.', 'vars' => array($service))) . '</p>
                <p>' . lang(array('string' => 'Refund it on the provider\'s own screen ({var:1}). For goods that came back, then record it on the order\'s return request with "Record a refund made another way".', 'vars' => array($service))) . '</p>
                ' . (($keys_url !== '') ? '<p class="fg-secondary small mb-0">' . h(lang('Store its keys again to refund the payment from this window.')) . ' <a href="' . h($keys_url) . '">' . h(lang('Connections')) . '</a></p>' : '') . '
            </div>
            <div class="dialog-footer">
                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Close')) . '</button>
                ' . (is_array($panel) ? '<a class="pg-button pg-button-fill" href="' . h($panel['url']) . '" target="_blank" rel="noopener noreferrer">' . h(lang(array('string' => '{var:1} panel', 'vars' => $panel['label']))) . '</a>' : '') . '
            </div>
        </dialog>';
}

/**
 * The cancel window's line about the payment with the provider's name in it
 * (pg_order_cancel_effects() words it without one): where the money the
 * cancellation does not return is given back. Pure.
 *
 * @param array  $effects  pg_order_cancel_effects()
 * @param array  $plan     pg_order_cancel_payment_plan()
 * @param string $service  the provider's name as HTML, '' when not known
 * @param string $refunded the plan's refunded amount, printed
 * @param string $left     the plan's remaining amount, printed
 * @return array
 */
function pg_payment_provider_cancel_effects(array $effects, array $plan, $service, $refunded, $left)
{
    if (((string) $service === '') || (($plan['action'] ?? '') !== 'manual') || !empty($plan['card_uncharged'])) {
        return $effects;
    }

    foreach ($effects as $index => $effect) {
        if ($effect['key'] === 'payment') {
            $effects[$index]['text'] = ((int) ($plan['refunded'] ?? 0) > 0)
                ? array('string' => '{var:1} of the payment was refunded already. The remaining {var:2} will NOT be refunded automatically. Refund it on the provider\'s own screen ({var:3}).', 'vars' => array((string) $refunded, (string) $left, (string) $service))
                : array('string' => 'The payment will NOT be refunded automatically. Refund it on the provider\'s own screen ({var:1}).', 'vars' => array((string) $service));
        }
    }

    return $effects;
}

/**
 * How the site log names what an order was paid with: the method as the panel
 * names it, in the panel's language, and the provider when it is known.
 *
 * @param array $order
 * @return string
 */
function pg_payment_provider_log_method(array $order)
{
    $method = (string) ($order['payment_method'] ?? '');
    $name = ($method === 'Credit/Debit Card') ? pg_payment_provider_name($order) : '';
    $label = pg_staff_lang(function () use ($method) {
        return pg_payment_method_label($method);
    });

    return ($name !== '') ? $label . ' (' . $name . ')' : $label;
}

/**
 * The provider's own panel for an order, opened from the order screen: at the
 * payment when the provider is known and shows payments under an address, at
 * its start page for an order that no driver took.
 *
 * @param array       $order
 * @param string|null $gateway as in pg_payment_provider()
 * @param string|null $mode    the store's test or live switch, null for its own
 * @return array|null label, url; null when there is none to open
 */
function pg_payment_provider_panel(array $order, $gateway = null, $mode = null)
{
    if ($gateway === null) {
        $gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? ECOMMERCE_PAYMENT_GATEWAY : '';
    }

    if ($mode === null) {
        $mode = defined('ECOMMERCE_PAYMENT_GATEWAY_MODE') ? ECOMMERCE_PAYMENT_GATEWAY_MODE : '';
    }

    $provider = pg_payment_provider($order, $gateway);
    $transaction_id = trim((string) ($order['transaction_id'] ?? ''));

    if ($provider['key'] === 'stripe') {
        if (preg_match('/^(pi|ch)_[A-Za-z0-9]+$/', $transaction_id) !== 1) {
            return null;
        }

        $test = pg_payment_load('stripe') && (pg_payment_stripe_key_mode(pg_payment_setting('stripe', 'publishable_key'), pg_payment_setting('stripe', 'secret_key')) === 'test');

        require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
        return array('label' => 'Stripe', 'url' => pg_payment_stripe_dashboard_url($test ? 'test' : 'live', '/payments/' . $transaction_id));
    }

    // An order no driver took says nothing of iyzico: its panel's start page,
    // never a payment, while iyzico is the store's gateway.
    if (!in_array($provider['key'], array('iyzico', 'pay_with_iyzico'), true) && (($provider['key'] !== '') || ((string) $gateway !== 'Iyzipay'))) {
        return null;
    }

    // The mark of a payment the order was sent away with is no payment id
    // (pg_payment_iyzico_mark()).
    if (strpos($transaction_id, 'iyzico-') === 0) {
        $transaction_id = '';
    }

    return array(
        'label' => 'iyzico',
        'url'   => 'https://' . (((string) $mode === 'test') ? 'sandbox-merchant' : 'merchant') . '.iyzipay.com/'
            . ((($provider['key'] !== '') && ($transaction_id !== '')) ? 'transactions/' . rawurlencode($transaction_id) : 'dashboard'),
    );
}

/**
 * The documents a visitor accepted before a payment whose return has got no
 * answer yet: the ticked ones, or, once the checkout page was drawn again
 * without them, those kept for the same order. Pure.
 *
 * @param mixed    $kept     $_SESSION['ecommerce']['payment_documents']
 * @param int      $order_id
 * @param string[] $ticked   the types ticked now
 * @return array order_id, types
 */
function pg_payment_documents_kept($kept, $order_id, array $ticked)
{
    if (($ticked === array()) && is_array($kept) && isset($kept['order_id'], $kept['types']) && is_array($kept['types']) && ((int) $kept['order_id'] === (int) $order_id)) {
        $ticked = $kept['types'];
    }

    return array('order_id' => (int) $order_id, 'types' => $ticked);
}

/**
 * The totals the session's PayPal Express payments were started for, by
 * token; the last five, as pg_payment_express_kept() keeps the tokens. Pure.
 *
 * @param mixed     $kept  $_SESSION['ecommerce']['paypal_express_totals']
 * @param mixed     $token the TOKEN of PayPal's answer
 * @param int|float $total minor units
 * @return array token => total
 */
function pg_payment_express_totals($kept, $token, $total)
{
    $kept = is_array($kept) ? $kept : array();

    if (!is_string($token) || ($token === '')) {
        return $kept;
    }

    unset($kept[$token]);
    $kept[$token] = (int) round((float) $total);

    return array_slice($kept, -5, null, true);
}

/**
 * Why a PayPal Express return does not pay the cart: the cart may not be paid
 * with PayPal Express now (pg_payment_checkout_methods(), which decides it for
 * the checkout page too), or totals something else than the payment was
 * started for. PayPal has been asked for nothing yet, so nothing is charged.
 *
 * @param bool       $recurring the cart has a line that is charged again
 * @param int|float  $total     minor units
 * @param mixed      $token     the request's token parameter
 * @param mixed      $ecommerce $_SESSION['ecommerce']
 * @param array|null $methods   the methods the cart is offered, null to ask
 * @return string the visitor's sentence, '' when it is paid
 */
function pg_payment_express_refusal($recurring, $total, $token, $ecommerce, $methods = null)
{
    if ($methods === null) {
        $methods = pg_payment_checkout_methods(array('recurring' => (bool) $recurring, 'returned' => true));
    }

    if (!in_array('PayPal Express Checkout', $methods, true)) {
        return lang('This cart cannot be paid with PayPal. Nothing was charged. Please choose another payment method.');
    }

    $totals = (is_array($ecommerce) && isset($ecommerce['paypal_express_totals']) && is_array($ecommerce['paypal_express_totals'])) ? $ecommerce['paypal_express_totals'] : array();

    return (is_string($token) && isset($totals[$token]) && ((int) $totals[$token] !== (int) round((float) $total)))
        ? lang('The order total changed while you were at PayPal. Nothing was charged. Please review your order and try again.')
        : '';
}

/**
 * The provider of an orders row as SQL, the same answer
 * pg_payment_provider_known() gives: reports group and filter by it.
 *
 * @param string $table the table's name or alias
 * @return string an expression, '' for an order whose provider is not known
 */
function pg_payment_provider_sql($table = 'orders')
{
    $recorded = pg_payment_provider_ready() ? $table . '.payment_driver' : "''";
    $sql = "CASE WHEN " . $recorded . " <> '' THEN " . $recorded;

    foreach (pg_payment_drivers() as $key => $definition) {
        if ($definition['kind'] === 'redirect') {
            $sql .= " WHEN " . $table . ".payment_method = '" . e($definition['method']) . "' THEN '" . e($key) . "'";
        }
    }

    return $sql . " WHEN (" . $table . ".payment_method = 'Credit/Debit Card') AND (LEFT(TRIM(" . $table . ".transaction_id), 3) IN ('pi_', 'ch_')) THEN 'stripe' ELSE '' END";
}

/**
 * Whether a report's columns can keep the provider as a level or a filter
 * (pg_report_column_keeps()).
 *
 * @param string   $table
 * @param string[] $columns
 * @return bool
 */
function pg_payment_provider_listed($table, array $columns)
{
    if (!pg_payment_provider_ready()) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_report.php');

    foreach ($columns as $column) {
        if (!pg_report_column_keeps(pg_schema_column_type($table, $column), 'payment_driver')) {
            return false;
        }
    }

    return true;
}

/**
 * The providers a report can be filtered by.
 *
 * @return array list of name, value
 */
function pg_payment_provider_options()
{
    $options = array();

    foreach (array_keys(pg_payment_drivers()) as $key) {
        $options[] = array('name' => pg_payment_provider_label($key), 'value' => $key);
    }

    return $options;
}
