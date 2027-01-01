<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The payment step of a designed form on the site. A form with a fee
 * (includes/fn/form_payments.php) gets a last step: the amount, the payment
 * choice (the hosted card driver, the redirect drivers switched on and, when
 * the form and the store allow it, offline payment) and the card driver's
 * browser part (pg_payment_box()). On submit custom_form.php saves the
 * record unpaid, writes its fee order and charges it here; the completion of
 * the order (pg_order_complete()) marks the record paid. A 3-D Secure or
 * hosted page brings the visitor back to custom_form.php?mode=<return mode>;
 * the service's own message completes the order through
 * includes/payments/callback.php as for any order.
 *
 * A payment that is refused keeps the record unpaid and its order in the
 * session; the form's page then shows only the payment, and a retry charges
 * the same order.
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
 * The payment choices of a form. Pure.
 *
 * @param bool  $hosted_card    a card driver takes the card in its own fields
 * @param array $driver_methods the redirect methods the checkout offers
 * @param bool  $offline_on     the store takes offline payments
 * @param mixed $form_offline   the form allows offline payment
 * @return array methods: the card, the redirect drivers, offline payment
 */
function pg_form_payment_methods_decide($hosted_card, $driver_methods, $offline_on, $form_offline)
{
    $methods = $hosted_card ? array('Credit/Debit Card') : array();

    foreach ((array) $driver_methods as $method) {
        if (is_string($method) && ($method !== '') && !in_array($method, array('Credit/Debit Card', 'Offline Payment'), true)
            && !in_array($method, $methods, true)) {
            $methods[] = $method;
        }
    }

    if ($offline_on && !empty($form_offline)) {
        $methods[] = 'Offline Payment';
    }

    return $methods;
}

/**
 * The methods a checkout may offer and a form's payment step does not, each
 * with its reason. Every other method the checkout offers is a choice of the
 * step too.
 *
 * @return array method => reason (for a developer, not shown)
 */
function pg_form_payment_left_out()
{
    return array(
        'Credit/Debit Card'       => 'offered only through a driver that takes the card in its own fields: the step has no card inputs',
        'PayPal Express Checkout' => 'its return is finished by the checkout pages themselves, not by a payment driver',
    );
}

/**
 * The payment choices of a form on this site, method => label. The step's
 * order is its own: the currency of the cart the visitor may have open says
 * nothing about it.
 *
 * @param mixed $form_offline the form (or its order) allows offline payment
 * @param array $order        the step's orders row; empty before it is
 *                            written, which is in the base currency
 * @return array
 */
function pg_form_payment_methods($form_offline, $order = array())
{
    $card_on = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && (ECOMMERCE_CREDIT_DEBIT_CARD == true);
    $offline_on = defined('ECOMMERCE_OFFLINE_PAYMENT') && (ECOMMERCE_OFFLINE_PAYMENT == true);
    $redirects = array_diff(pg_payment_checkout_methods(array('order' => $order)), array_keys(pg_form_payment_left_out()));
    $labels = array();

    foreach (pg_form_payment_methods_decide($card_on && (pg_payment_hosted_card_driver() !== ''),
        $redirects, $offline_on, $form_offline) as $method) {
        $labels[$method] = pg_payment_method_label($method);
    }

    return $labels;
}

/**
 * The payment step's markup. Pure.
 *
 * $view: amount (HTML of the amount line), methods (method => label),
 * chosen (the posted method), box (the card driver's box, printed only when
 * the card is a choice), buyer (the fields a method still needs,
 * pg_form_payment_buyer_html()), error (the driver's reason, text), offline_note
 * (the line under the offline choice, text; the form's when not given).
 *
 * One choice is posted as a hidden value; several are radios. The card box
 * follows the choice itself (assets/js/payment_hosted.js).
 *
 * @param array $view
 * @return string
 */
function pg_form_payment_step_html($view)
{
    $methods = (isset($view['methods']) && is_array($view['methods'])) ? $view['methods'] : array();
    $chosen = isset($view['chosen']) ? (string) $view['chosen'] : '';
    $html = '<div class="pg-cf-payment mb-3" data-pg-cf-payment>'
          . '<p class="mb-2"><span class="text-body-secondary">' . h(lang('Amount')) . ':</span> <strong>' . (string) ($view['amount'] ?? '') . '</strong></p>';

    if (isset($view['error']) && (string) $view['error'] !== '') {
        $html .= '<div class="alert alert-danger" role="alert">' . h((string) $view['error']) . '</div>';
    }

    if ($methods === array()) {
        return $html . '<div class="alert alert-warning" role="alert">' . h(lang('Payment is not available right now. Please try again later.')) . '</div></div>';
    }

    if (count($methods) === 1) {
        $html .= '<input type="hidden" name="payment_method" value="' . h((string) key($methods)) . '">'
               . '<p class="mb-2">' . h(lang('Payment Method')) . ': ' . h((string) reset($methods)) . '</p>';
    } else {
        $html .= '<fieldset class="mb-3"><legend class="form-label fs-6">' . h(lang('Payment Method')) . '</legend>';
        $n = 0;

        foreach ($methods as $method => $label) {
            $id = 'pg-cf-payment-method-' . (++$n);
            $html .= '<div class="form-check">'
                   . '<input class="form-check-input" type="radio" name="payment_method" id="' . $id . '" value="' . h((string) $method) . '" required'
                   . ((((string) $method === $chosen) || (($chosen === '') && ($n === 1))) ? ' checked' : '') . '>'
                   . '<label class="form-check-label" for="' . $id . '">' . h((string) $label) . '</label></div>';
        }

        $html .= '</fieldset>';
    }

    // Before the card's box, whose own script has to be the last one.
    $html .= (string) ($view['buyer'] ?? '');

    if (isset($methods['Credit/Debit Card'])) {
        $html .= (string) ($view['box'] ?? '');
    }

    if (isset($methods['Offline Payment'])) {
        $html .= '<p class="small text-body-secondary" data-pg-cf-offline>'
               . h(isset($view['offline_note']) ? (string) $view['offline_note'] : lang('With offline payment your submission is saved and you pay as the site tells you.')) . '</p>';
    }

    return $html . '</div>';
}

/**
 * The payment step's markup, hidden in the browser while the form asks no fee
 * (pg_form_fee_unasked()): under the rules of the amount's field, those of the
 * groups and steps around it first, and while the answer is a choice worth 0.
 * pg_cf_validation_script() reads the rules, and switches off what the hidden
 * part holds, so no payment method is asked. Pure.
 *
 * @param string $html     pg_form_payment_step_html()
 * @param array  $settings pg_form_payment_settings()
 * @param array  $map      pg_cf_field_map()
 * @param array  $choices  the options of the amount's field
 * @return string
 */
function pg_form_payment_ruled_html($html, $settings, $map, $choices)
{
    $row = $map[mb_strtolower((string) ($settings['amount_field'] ?? ''), 'UTF-8')] ?? null;

    if ((($settings['amount_source'] ?? '') !== 'field') || !is_array($row)) {
        return $html;
    }

    $rules = pg_cf_rules_clean($row['rules'] ?? '', (string) $row['type']);
    $over = $rules['shown_with'] ?? array();

    if (isset($rules['shown_when'])) {
        $over[] = $rules['shown_when'];
    }

    $free = array_values(array_unique(array_filter(array_map('strval', (array) $choices), 'pg_form_fee_zero')));

    if ($free && in_array((string) $row['type'], array('pick list', 'radio button'), true)) {
        $over[] = array('join' => 'all', 'conds' => array(array('field' => (string) $row['name'], 'op' => 'is_not', 'answers' => $free)));
    }

    $seen = empty($row['office_use_only']);

    foreach (array_reverse($over) as $rule) {
        $attributes = '';

        foreach (pg_cf_rule_attrs(pg_cf_rule_conds($rule), $map, 'data-pg-group', null, $seen) as $name => $value) {
            $attributes .= ' ' . $name . '="' . h($value) . '"';
        }

        if ($attributes !== '') {
            $html = '<div' . $attributes . '>' . $html . '</div>';
        }
    }

    return $html;
}

// pg_form_payment_ruled_html() of a form's page.
function pg_form_payment_ruled($html, $page_id, $map)
{
    $settings = pg_form_payment_settings($page_id);
    $row = $map[mb_strtolower((string) ($settings['amount_field'] ?? ''), 'UTF-8')] ?? null;

    if (($settings === null) || !is_array($row)) {
        return $html;
    }

    return pg_form_payment_ruled_html($html, $settings, $map,
        (array) db_values("SELECT value FROM form_field_options WHERE form_field_id = '" . (int) $row['id'] . "'"));
}

/**
 * Puts the payment step into a form's tree: before the submit button (and a
 * CAPTCHA right before it), or at the end of the form when there is none.
 * In a stepped form (pg_cf_apply_steps()) whose stepped container holds the
 * submit, a step break goes first, so the payment is the last step with the
 * submit. Pure.
 *
 * @param array  $tree  the form's tree (by reference)
 * @param string $html  pg_form_payment_step_html()
 * @param string $title the payment step's title
 * @return bool
 */
function pg_cf_insert_payment_step(&$tree, $html, $title)
{
    if (!is_array($tree)) {
        return false;
    }

    $node = array('type' => 'content', 'children' => array(), 'props' => array('contentType' => 'custom_html', 'html' => (string) $html));
    $path = _pg_cf_submit_path($tree);

    if ($path === null) {
        $tree['children'] = isset($tree['children']) && is_array($tree['children']) ? $tree['children'] : array();
        $tree['children'][] = $node;

        return true;
    }

    // The first container on the path that holds step breaks takes the
    // break; otherwise the submit's own container takes the step.
    $holder = &$tree;
    $depth = count($path) - 1;

    for ($i = 0; $i < count($path); $i++) {
        if (pg_cf_step_groups($holder['children']) !== null) {
            $depth = $i;
            break;
        }

        if ($i < count($path) - 1) {
            $holder = &$holder['children'][$path[$i]];
        }
    }

    $stepped = (pg_cf_step_groups($holder['children']) !== null);
    $at = $path[$depth];

    while (!$stepped && ($at > 0) && (($holder['children'][$at - 1]['props']['_bindings']['section'] ?? '') === 'captcha')) {
        $at--;
    }

    $insert = $stepped
        ? array(array('type' => 'semantic', 'children' => array(), 'props' => array(
            'tag' => 'div', 'cssClass' => 'h5', 'text' => (string) $title, '_bindings' => array('section' => 'form_step'))), $node)
        : array($node);
    array_splice($holder['children'], $at, 0, $insert);

    return true;
}

// The child indexes from $node down to its first submit button, or null.
function _pg_cf_submit_path($node)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
        return null;
    }

    foreach (array_values($node['children']) as $i => $child) {
        if (_pg_cf_is_submit($child)) {
            return array($i);
        }

        $below = _pg_cf_submit_path($child);

        if ($below !== null) {
            return array_merge(array($i), $below);
        }
    }

    return null;
}

// Is $node a submit button (a button or input of type submit, or a button
// component set to submit)?
function _pg_cf_is_submit($node)
{
    $props = (is_array($node) && isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

    if (($props['btnType'] ?? '') === 'submit') {
        return true;
    }

    if (!in_array($props['tag'] ?? '', array('button', 'input'), true)) {
        return false;
    }

    foreach ((array) ($props['_attrs'] ?? array()) as $attr) {
        if (is_array($attr) && (($attr['name'] ?? '') === 'type') && (($attr['value'] ?? '') === 'submit')) {
            return true;
        }
    }

    return false;
}

/**
 * The UPDATE for db_q() that writes on a fee order still incomplete the
 * payment method, the payment's id and its figures, which its completion
 * (pg_order_complete_from_payment()) reads back. Pure.
 *
 * @param int    $order_id
 * @param string $method
 * @param string $transaction_id '' for offline payment
 * @param int    $total          minor units
 * @param array  $provider       pg_payment_provider_values() of the driver
 * @return array|null sql, params
 */
function pg_form_payment_settle_query($order_id, $method, $transaction_id, $total, array $provider = array())
{
    if ((int) $order_id <= 0) {
        return null;
    }

    return array(
        'sql'    => 'UPDATE orders SET payment_method = ?, transaction_id = ?, subtotal = ?, total = ?' . (isset($provider['payment_driver']) ? ', payment_driver = ?' : '') . " WHERE id = ? AND status = 'incomplete'",
        'params' => array_merge(
            array((string) $method, (string) $transaction_id, (string) (int) $total, (string) (int) $total),
            isset($provider['payment_driver']) ? array((string) $provider['payment_driver']) : array(),
            array((string) (int) $order_id)),
    );
}

/**
 * Whether a submission is the same drawn form this session already saved and
 * charged (a second click on Send, a click while the card is being checked,
 * the page reloaded on its answer): the drawn time it posts
 * (pg_cf_issued_field()) is the one kept for the form's last fee
 * submission. Pure.
 *
 * @param array|null $sent   $_SESSION['software']['form_payment_sent'][page]
 * @param mixed      $issued the posted pg_form_issued
 * @return bool
 */
function pg_form_payment_resent($sent, $issued)
{
    if (!is_array($sent) || !is_string($issued) || ($issued === '')) {
        return false;
    }

    return isset($sent['issued']) && is_string($sent['issued']) && hash_equals($sent['issued'], $issued);
}

/**
 * What a driver's answer to authorize() or complete() does to a fee order.
 * Pure.
 *
 * @param array $answer pg_payment_answer()
 * @return array outcome: complete (status), redirect (html, redirect_url)
 *               or failed (error)
 */
function pg_form_payment_answer_outcome($answer)
{
    $status = (string) ($answer['status'] ?? '');

    if (!empty($answer['success']) && in_array($status, array('paid', 'authorized', 'pending'), true)) {
        return array('outcome' => 'complete', 'status' => $status);
    }

    if (!empty($answer['success']) && ($status === 'redirect')) {
        return array('outcome' => 'redirect', 'html' => (string) ($answer['html'] ?? ''), 'redirect_url' => (string) ($answer['redirect_url'] ?? ''));
    }

    $error = trim((string) ($answer['error'] ?? ''));

    return array('outcome' => 'failed', 'error' => ($error !== '') ? $error : lang('The payment was not accepted. Please try again.'));
}

/**
 * The billing contact of a fee order from the record's contact. Pure.
 *
 * @param array|null $contact the contacts row, or null
 * @param string     $email   the submitter's address
 * @param int        $user_id
 * @return array see pg_form_payment_order_columns()
 */
function pg_form_payment_contact($contact, $email, $user_id)
{
    $contact = is_array($contact) ? $contact : array();
    $get = function ($key) use ($contact) {
        return isset($contact[$key]) && is_scalar($contact[$key]) ? (string) $contact[$key] : '';
    };

    // The business address, or the home address when the form filled that
    // one instead: a payment service such as iyzico refuses a payment
    // without the buyer's address. Taken whole, never parts of both.
    $block = ((trim($get('business_address_1')) === '') && (trim($get('business_city')) === '')
        && ((trim($get('home_address_1')) !== '') || (trim($get('home_city')) !== ''))) ? 'home' : 'business';

    return array(
        'contact_id'    => (int) ($contact['id'] ?? 0),
        'user_id'       => (int) $user_id,
        'first_name'    => $get('first_name'),
        'last_name'     => $get('last_name'),
        'company'       => $get('company'),
        'email_address' => ($get('email_address') !== '') ? $get('email_address') : (string) $email,
        'phone_number'  => ($get('business_phone') !== '') ? $get('business_phone') : (($get('mobile_phone') !== '') ? $get('mobile_phone') : $get('home_phone')),
        'address_1'     => $get($block . '_address_1'),
        'address_2'     => $get($block . '_address_2'),
        'city'          => $get($block . '_city'),
        'state'         => $get($block . '_state'),
        'zip_code'      => $get($block . '_zip_code'),
        'country'       => $get($block . '_country'),
    );
}

/* ---------------------------------------------------------------------------
   The form's setting and the session's open payment
   --------------------------------------------------------------------------- */

/**
 * A form's payment setting with its fee product's price, or null for a form
 * without a fee (or an installation before the fee's columns).
 *
 * @param int $page_id
 * @return array|null pg_form_fee() settings
 */
function pg_form_payment_settings($page_id)
{
    if (((int) $page_id <= 0) || !pg_form_payment_ready()) {
        return null;
    }

    $settings = pg_form_fee_settings_decode(db_value("SELECT payment FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "' LIMIT 1"));

    if ($settings['product_id'] <= 0) {
        return null;
    }

    $settings['product_price'] = (int) db_value("SELECT price FROM products WHERE id = '" . (int) $settings['product_id'] . "' LIMIT 1");

    // A product priced 0 asks for no payment (pg_form_fee()).
    return (($settings['amount_source'] === 'product') && ($settings['product_price'] <= 0)) ? null : $settings;
}

// An amount in the site's currency, for the payment step.
function _pg_form_payment_money($minor)
{
    return pg_format_money((int) $minor / 100, defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '');
}

// The amount line of a form: the product's price, or the visitor's figure
// with its bounds.
function _pg_form_payment_amount_html($settings)
{
    if ($settings['amount_source'] === 'product') {
        return _pg_form_payment_money($settings['product_price']);
    }

    $text = h(lang('The amount you enter in the form'));

    if ($settings['amount_min'] > 0) {
        $text .= ' · ' . h(lang('at least')) . ' ' . _pg_form_payment_money($settings['amount_min']);
    }

    if ($settings['amount_max'] > 0) {
        $text .= ' · ' . h(lang('at most')) . ' ' . _pg_form_payment_money($settings['amount_max']);
    }

    return $text;
}

// The card driver's box for an amount, '' when the card is no choice.
function _pg_form_payment_box($methods, $order, $amount)
{
    $key = isset($methods['Credit/Debit Card']) ? pg_payment_hosted_card_driver() : '';

    if ($key === '') {
        return '';
    }

    $order = is_array($order) ? $order : array();
    $order['recurring'] = false;

    return pg_payment_box($key, pg_payment_call($key, 'prepare', array($order, max(100, (int) $amount))));
}

/**
 * The payment this session left open on a form: record_id, order_id,
 * reference_code, send_to, driver, state, error. Null when there is none.
 *
 * @param int $page_id
 * @return array|null
 */
function pg_form_payment_pending($page_id)
{
    $pending = $_SESSION['software']['form_payment'][(int) $page_id] ?? null;

    return (is_array($pending) && ((int) ($pending['order_id'] ?? 0) > 0)) ? $pending : null;
}

function pg_form_payment_pending_set($page_id, array $pending)
{
    $_SESSION['software']['form_payment'][(int) $page_id] = $pending;
}

function pg_form_payment_pending_forget($page_id)
{
    unset($_SESSION['software']['form_payment'][(int) $page_id]);
}

/**
 * The payment of a fee or a deposit the visitor came back from, when the
 * service said that it came to nothing: refused, with no wait left and no
 * doubt whether the money was taken. Pure.
 *
 * @param array $order  the orders row
 * @param array $answer pg_payment_answer() of complete()
 * @return string its id, '' while it may have been paid
 */
function pg_form_payment_refused_id($order, array $answer)
{
    return (empty($answer['success']) && empty($answer['unclear']) && empty($answer['state'])) ? (string) ($order['transaction_id'] ?? '') : '';
}

/**
 * Whether the payment an open order was sent away with may have been paid, as
 * far as the visitor's session knows. Pure.
 *
 * @param array $order   the orders row
 * @param array $pending the session's open payment (refused: an id)
 * @return bool
 */
function pg_form_payment_may_be_paid($order, array $pending)
{
    $payment = (string) ($order['transaction_id'] ?? '');

    return ($payment !== '') && ($payment !== (string) ($pending['refused'] ?? ''));
}

/**
 * Whether the record an open payment is for was deleted since: no payment is
 * started for it any more.
 *
 * @param array $pending pg_form_payment_pending()
 * @return bool
 */
function pg_form_payment_record_gone(array $pending)
{
    return (int) db_value("SELECT COUNT(*) FROM forms WHERE (id = '" . (int) ($pending['record_id'] ?? 0) . "') AND (order_id = '" . (int) $pending['order_id'] . "')") === 0;
}

/**
 * What the visitor reads who pays for a record that was deleted.
 *
 * @return string
 */
function pg_form_payment_gone_text()
{
    return lang('This submission was deleted, so there is nothing to pay any more.');
}

/**
 * A visitor back from a payment service for a record that was deleted. The
 * payment is not finished here: the service is asked what became of it. One
 * that was taken is told to the staff as a payment for a cancelled order is
 * (pg_payment_notify_line()), and the order stays as it is.
 *
 * @param array $order   the orders row
 * @param array $pending pg_form_payment_pending()
 * @param array $io      stand-ins for tests: earlier(order, pending),
 *                       log(line), alert(line, order)
 * @return string what the visitor reads
 */
function pg_form_payment_gone_return($order, $pending, $io = array())
{
    $io += array(
        'earlier' => function ($order, $pending) {
            $driver = (string) ($pending['driver'] ?? '');

            return pg_payment_earlier($order, (int) $order['total'], '', ($driver !== '') ? array($driver => $pending['state'] ?? array()) : array());
        },
        'log'     => 'log_activity',
        'alert'   => function ($line, $order) {
            return pg_payment_unclear_alert($line, $order, false);
        },
    );

    $earlier = call_user_func($io['earlier'], $order, $pending);
    $answer = $earlier['answer'];

    foreach (($answer === null) ? $earlier['log'] : $answer['log'] as $line) {
        call_user_func($io['log'], $line);
    }

    if ($answer === null) {
        return pg_form_payment_gone_text();
    }

    if ($answer['success'] && in_array($answer['status'], array('paid', 'authorized', 'pending'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
        $line = pg_payment_notify_line($earlier['driver'], pg_payment_notify_source($earlier['driver'], $answer), (int) $order['id'], 'record_gone');
        call_user_func($io['log'], $line);
        call_user_func($io['alert'], $line, $order);

        return lang('Your payment was taken, but the submission it was for was deleted. Please contact us to get your money back.');
    }

    call_user_func($io['alert'], pg_payment_unclear_line($earlier['driver'], (int) $order['id'], $answer), $order);

    return ((string) $answer['error'] !== '') ? (string) $answer['error'] : pg_form_payment_gone_text();
}

/* ---------------------------------------------------------------------------
   The site: the step in the form, and the payment alone
   --------------------------------------------------------------------------- */

/**
 * What the custom_form renderer draws for a form with a fee: '' (no fee),
 * the payment step to put into the form, or, while this session has the
 * form's payment open, the payment alone (replace) or the confirmation
 * message once the order was paid elsewhere (the service's message).
 *
 * @param int         $page_id
 * @param object|null $liveform the form's liveform
 * @return array kind ('' | step | replace), html
 */
function pg_form_payment_render($page_id, $liveform)
{
    $settings = pg_form_payment_settings($page_id);
    $pending = pg_form_payment_pending($page_id);

    if ($pending !== null) {
        $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $pending['order_id'] . "'");

        if (is_array($order) && ($order['status'] === 'incomplete')) {
            if (pg_form_payment_record_gone($pending)) {
                return array('kind' => 'replace', 'html' => pg_form_payment_gone_html($page_id, $pending));
            }

            return array('kind' => 'replace', 'html' => pg_form_payment_retry_html($page_id, $pending, $order));
        }

        pg_form_payment_pending_forget($page_id);

        if (is_array($order)) {
            pg_form_payment_paid_note($page_id, $pending);
            $message = db_value("SELECT confirmation_message FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "' LIMIT 1");

            return array('kind' => 'replace', 'html' => '<div class="confirmation_message alert alert-success">' . pg_cf_confirmation_message_or_default((string) $message) . '</div>');
        }
    }

    if ($settings === null) {
        return array('kind' => '', 'html' => '');
    }

    pg_base_move_form_drawn($page_id);

    $methods = pg_form_payment_methods($settings['offline']);
    $amount = ($settings['amount_source'] === 'product') ? $settings['product_price'] : $settings['amount_min'];

    return array('kind' => 'step', 'html' => pg_form_payment_step_html(array(
        'amount'  => _pg_form_payment_amount_html($settings),
        'methods' => $methods,
        'chosen'  => $liveform ? (string) $liveform->get_field_value('payment_method') : '',
        'box'     => _pg_form_payment_box($methods, array(), $amount),
        'error'   => '',
    )));
}

/**
 * What stands in the form's place while the open payment is for a record that
 * was deleted: the sentence and the way to a new submission.
 *
 * @param int   $page_id
 * @param array $pending pg_form_payment_pending()
 * @return string
 */
function pg_form_payment_gone_html($page_id, array $pending)
{
    $text = ((string) ($pending['error'] ?? '') !== '') ? (string) $pending['error'] : pg_form_payment_gone_text();

    return '<div class="pg-cf-payment-retry"><div class="alert alert-warning" role="alert">' . h($text) . '</div>'
         . pg_form_payment_discard_html($page_id) . '</div>';
}

/**
 * The way from an open payment to a new submission.
 *
 * @param int $page_id
 * @return string
 */
function pg_form_payment_discard_html($page_id)
{
    return '<form action="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/custom_form.php') . '" method="post">'
         . get_token_field() . '<input type="hidden" name="page_id" value="' . (int) $page_id . '">'
         . '<input type="hidden" name="pg_form_pay_discard" value="1">'
         . '<button type="submit" class="btn btn-link px-0">' . h(lang('Start a new submission')) . '</button>'
         . '</form>';
}

/**
 * The payment alone, for a record saved unpaid: the order's amount, the
 * choices, the driver's reason the last attempt was refused (said once),
 * a Pay button and a way to start a new submission instead.
 *
 * @param int   $page_id
 * @param array $pending pg_form_payment_pending()
 * @param array $order   the orders row
 * @return string
 */
function pg_form_payment_retry_html($page_id, array $pending, array $order)
{
    $action = h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/custom_form.php');
    $settled = pg_form_payment_settle($page_id, $pending, $order, false);
    $pending = $settled['pending'];
    $order = $settled['order'];
    $methods = pg_form_payment_methods($order['offline_payment_allowed'] ?? 0, $order);
    $error = ((string) ($pending['error'] ?? '') !== '') ? (string) $pending['error'] : $settled['error'];

    if ((string) ($pending['error'] ?? '') !== '') {
        $pending['error'] = '';
        pg_form_payment_pending_set($page_id, $pending);
    }

    $hidden = get_token_field() . '<input type="hidden" name="page_id" value="' . (int) $page_id . '">';
    $discard = pg_form_payment_discard_html($page_id) . '</div>';

    // The form asks for no such payment any more: nothing is left to pay.
    if ($settled['gone']) {
        return '<div class="pg-cf-payment-retry"><div class="alert alert-warning" role="alert">' . h($settled['error']) . '</div>' . $discard;
    }

    $html = '<div class="pg-cf-payment-retry">'
          . '<p>' . h(lang('Your submission is saved. Complete the payment to send it.')) . '</p>';

    // A payment the service is still confirming (the visitor came back from
    // its page before its message arrived) is not offered blindly again; one
    // it refused is.
    if (pg_form_payment_may_be_paid($order, $pending)) {
        $html .= '<div class="alert alert-info" role="status">' . h(lang('If you have just paid, the payment may take a moment to be confirmed. Reload this page before paying again.')) . '</div>';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_buyer.php');
    $form_id = 'pg-cf-pay-' . (int) $page_id;
    $buyer = pg_form_payment_buyer_html($methods, $order, $form_id);

    $html .= '<form id="' . $form_id . '" action="' . $action . '" method="post" class="mb-2">' . $hidden
           . '<input type="hidden" name="pg_form_pay" value="1">'
           . pg_form_payment_step_html(array(
               'amount'  => _pg_form_payment_money($order['total']),
               'methods' => $methods,
               'chosen'  => $buyer['chosen'],
               'buyer'   => $buyer['html'],
               'box'     => _pg_form_payment_box($methods, $order, (int) $order['total']),
               'error'   => $error,
           ))
           . (($methods !== array()) ? '<button type="submit" class="btn btn-primary">' . h(lang('Pay')) . '</button>' : '')
           . '</form>'
           . $discard;

    return $html;
}

/* ---------------------------------------------------------------------------
   custom_form.php: the check, the charge and the answers
   --------------------------------------------------------------------------- */

/**
 * Why an amount is refused, in words.
 *
 * @param string $error pg_form_fee()'s
 * @param mixed  $typed its 'typed'
 * @return string
 */
function pg_form_payment_amount_message($error, $typed = null)
{
    if ($error === 'fraction') {
        return pg_money_fraction_sentence(lang('Amount'), pg_shop_currency_code(), $typed);
    }

    $messages = array(
        'below_min' => lang('The amount is below the minimum.'),
        'above_max' => lang('The amount is above the maximum.'),
    );

    return $messages[$error] ?? lang('Please enter an amount.');
}

/**
 * The fee a submission owes, checked before anything is stored: a refused
 * amount marks its field, a choice the form does not offer marks the
 * payment. Null for a form without a fee.
 *
 * @param object $liveform
 * @param int    $page_id
 * @param array  $fields  the form's fields (id, name)
 * @param array  $hidden  the fields a Shown-when rule hid, by id
 * @return array|null fee (pg_form_fee()), method
 */
function pg_form_payment_check($liveform, $page_id, $fields, $hidden)
{
    $settings = pg_form_payment_settings($page_id);

    if ($settings === null) {
        return null;
    }

    // The same form sent again stores no second record and charges nothing:
    // the visitor goes where the first submission went. PHP's session lock
    // runs a double click's two requests one after the other.
    $sent = $_SESSION['software']['form_payment_sent'][(int) $page_id] ?? null;

    if (pg_form_payment_resent($sent, $_POST['pg_form_issued'] ?? '')) {
        $liveform->remove_form();

        if (pg_form_payment_pending($page_id) !== null) {
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path((string) $sent['send_to'], PATH . get_page_name($page_id)));
        } else {
            header('Location: ' . pg_form_payment_confirmation_url($page_id, (string) $sent['send_to'], (string) $sent['reference_code']));
        }

        exit();
    }

    $values = array();
    $ids = array();
    $answers = array();

    foreach ((array) $fields as $field) {
        if (!isset($hidden[$field['id']])) {
            $answers[$field['id']] = $liveform->get_field_value($field['id']);
            $values[$field['name']] = $answers[$field['id']];
            $ids[$field['name']] = $field['id'];
        }
    }

    $fee = pg_form_fee_unasked($settings, $fields, $answers, $hidden) ? null : pg_form_fee($settings, $values);

    if ($fee === null) {
        return null;
    }

    if (!$fee['ok']) {
        $liveform->mark_error($ids[$settings['amount_field']] ?? 'payment_method', h(pg_form_payment_amount_message($fee['error'], $fee['typed'] ?? null)));
    }

    $method = (string) $liveform->get_field_value('payment_method');

    if (!isset(pg_form_payment_methods($settings['offline'])[$method])) {
        $liveform->mark_error('payment_method', lang('Please choose a payment method.'));
    }

    // While the shop's prices are carried over to another base currency no
    // payment is asked; a form drawn before is shown with today's amount.
    $refusal = $fee['ok'] ? pg_base_move_form_refusal($page_id, $_POST['pg_form_issued'] ?? '') : '';

    if ($refusal !== '') {
        $liveform->mark_error('payment_method', $refusal);
    }

    return array('fee' => $fee, 'method' => $method);
}

/**
 * Writes the fee order of a stored record (one that has an order keeps it)
 * and opens its payment in this session.
 *
 * @param int    $page_id
 * @param int    $record_id
 * @param string $reference_code
 * @param array  $fee        an accepted pg_form_fee() answer
 * @param int    $contact_id
 * @param string $email      the submitter's address
 * @param int    $user_id
 * @param string $send_to    the page the payment is asked on
 * @return void
 */
function pg_form_payment_open($page_id, $record_id, $reference_code, $fee, $contact_id, $email, $user_id, $send_to)
{
    $contact = ((int) $contact_id > 0) ? db_item("SELECT * FROM contacts WHERE id = '" . (int) $contact_id . "'") : null;
    $order_id = pg_form_payment_order_write($record_id, $fee, pg_form_payment_contact($contact, $email, $user_id));

    if ($order_id <= 0) {
        log_activity(pg_log_lang(array('string' => 'The fee order of submitted form {var:1} could not be written.', 'vars' => array($reference_code))));
        output_error(lang('The payment could not be started. Please try again later.'));
    }

    pg_form_payment_pending_set($page_id, array('record_id' => (int) $record_id, 'order_id' => $order_id, 'reference_code' => (string) $reference_code,
        'send_to' => (string) $send_to, 'driver' => '', 'state' => array(), 'error' => '', 'priced' => pg_base_move_order_note($order_id)));
}

/**
 * Writes the fee order of a record just saved and charges it. Returns only
 * when the order is completed; a payment page or a refusal ends the request.
 *
 * @param int    $page_id
 * @param int    $record_id
 * @param string $reference_code
 * @param array  $check      pg_form_payment_check()
 * @param int    $contact_id
 * @param string $email      the submitter's address
 * @param int    $user_id
 * @param string $send_to    the form's address
 */
function pg_form_payment_start($page_id, $record_id, $reference_code, $check, $contact_id, $email, $user_id, $send_to)
{
    pg_form_payment_open($page_id, $record_id, $reference_code, $check['fee'], $contact_id, $email, $user_id, $send_to);
    $_SESSION['software']['form_payment_sent'][(int) $page_id] = array(
        'issued'         => (isset($_POST['pg_form_issued']) && is_string($_POST['pg_form_issued'])) ? $_POST['pg_form_issued'] : '',
        'reference_code' => (string) $reference_code,
        'send_to'        => (string) $send_to,
    );

    pg_form_payment_respond($page_id, pg_form_payment_charge($page_id, $check['method'], isset($_POST['payment_token']) && is_string($_POST['payment_token']) ? $_POST['payment_token'] : ''), false);
}

/**
 * Settles the session's open fee with the shop's base currency before it is
 * shown or charged (pg_base_move_payment_settle()); a changed note is kept in
 * the session.
 *
 * @param int   $page_id
 * @param array $pending pg_form_payment_pending()
 * @param array $order   the orders row
 * @param bool  $pay     Pay was pressed
 * @return array pending, order, error, gone
 */
function pg_form_payment_settle($page_id, array $pending, array $order, $pay)
{
    $settled = pg_base_move_payment_settle($pending, $order, function () use ($page_id, $order) {
        return pg_base_move_fee_today(pg_form_payment_settings($page_id), (int) $order['total'], defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
    }, $pay);

    if ($settled['pending'] !== $pending) {
        pg_form_payment_pending_set($page_id, $settled['pending']);
    }

    return $settled;
}

/**
 * Charges the session's open fee order with the chosen method: offline
 * payment completes it unpaid; a driver's authorize() completes it, sends
 * the visitor to a payment page or is refused. Keeps the driver's state in
 * the session for the return.
 *
 * @param int    $page_id
 * @param string $method
 * @param string $token  the card service's token
 * @return array pg_form_payment_answer_outcome()
 */
function pg_form_payment_charge($page_id, $method, $token)
{
    $pending = pg_form_payment_pending($page_id);

    // Held to the end of the request: a delete of the record waits for this
    // payment, or this payment finds the record gone.
    if (($pending !== null) && !pg_payment_order_lock($pending['order_id'])) {
        return array('outcome' => 'failed', 'error' => pg_payment_wait_busy_sentence());
    }

    $order = ($pending !== null) ? db_item("SELECT * FROM orders WHERE id = '" . (int) $pending['order_id'] . "'") : null;

    if (!is_array($order)) {
        return array('outcome' => 'failed', 'error' => lang('The payment could not be found.'));
    }

    if (($order['status'] === 'incomplete') && pg_form_payment_record_gone($pending)) {
        return array('outcome' => 'failed', 'error' => pg_form_payment_gone_text());
    }

    if ($order['status'] !== 'incomplete') {
        return array('outcome' => 'complete', 'status' => 'paid');
    }

    if (!isset(pg_form_payment_methods($order['offline_payment_allowed'], $order)[(string) $method])) {
        return array('outcome' => 'failed', 'error' => lang('Please choose a payment method.'));
    }

    $settled = pg_form_payment_settle($page_id, $pending, $order, true);

    if ($settled['error'] !== '') {
        return array('outcome' => 'failed', 'error' => $settled['error']);
    }

    $total = (int) $order['total'];
    $key = ($method === 'Offline Payment') ? '' : pg_payment_order_driver((string) $method, (string) ECOMMERCE_PAYMENT_GATEWAY);
    $earlier = pg_form_payment_earlier($order, $key, $pending);

    if ($earlier !== null) {
        return $earlier;
    }

    if ($method === 'Offline Payment') {
        return pg_form_payment_finish($order, $method, '', 'paid', array(), '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_buyer.php');
    $asked = pg_form_payment_buyer_ask($method, $order);

    if ($asked !== null) {
        return $asked;
    }

    $back_mode = pg_form_payment_back_mode($key);
    $result = db_q(pg_order_lines_sql(), array((string) $order['id'])) or output_error('Query failed.');
    $lines = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $lines[] = $row;
    }

    // A service that posts the visitor back (Pay With iyzico, a 3-D Secure
    // page) sends a cross-site POST, which a Lax session cookie does not
    // follow: the return would find no open payment, and the new session's
    // cookie would replace the visitor's. As the checkout does.
    if (pg_payment_return_mode($key) !== '') {
        pg_session_cookie_allow_cross_site();
    }

    $answer = pg_payment_call($key, 'authorize', array($order, $total, array(
        'token'         => (string) $token,
        'recurring'     => false,
        'subtotal'      => $total,
        'discount'      => 0,
        'charged_lines' => $lines,
        'charges'       => array('shipping' => 0, 'surcharge' => 0),
        'lines'         => $lines,
        'ship_to'       => array(),
        'customer_id'   => (int) $order['user_id'],
        'ip'            => pg_auth_request_address(),
        'basket_id'     => (string) (int) $page_id,
        'return_url'    => URL_SCHEME . HOSTNAME . pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/custom_form.php?mode=' . $back_mode . '&page_id=' . (int) $page_id),
    ) + pg_form_payment_keeps($order, $method, $key)));

    $pending['driver'] = $key;
    $pending['state'] = $answer['state'];
    pg_form_payment_pending_set($page_id, $pending);

    return pg_form_payment_answered($order, $method, $answer, $key, false);
}

/**
 * How a fee's or a deposit's order keeps a payment before its money is taken:
 * with the method and the figures the service's own message completes it by.
 *
 * @param array  $order
 * @param string $method
 * @param string $key    the driver
 * @return array pg_payment_order_keeps()
 */
function pg_form_payment_keeps($order, $method, $key)
{
    return pg_payment_order_keeps($order, function ($id) use ($order, $method, $key) {
        $query = pg_form_payment_settle_query($order['id'], $method, $id, (int) $order['total'], pg_payment_provider_values($key));
        db_q($query['sql'], $query['params']) or output_error('Query failed.');
    });
}

/**
 * The mode of the address a fee's or a deposit's payment leads the visitor
 * back to: the driver's return mode, or payment_back for a service whose own
 * message completes the order (PayTR), where the return only shows what
 * became of the payment. Pure but for the drivers.
 *
 * @param string $key the driver, '' for an offline payment
 * @return string
 */
function pg_form_payment_back_mode($key)
{
    $mode = pg_payment_return_mode($key);

    return (($mode === '') && ((string) $key !== '')) ? 'payment_back' : $mode;
}

/**
 * Asks about the payment a fee or a deposit was started with before it is
 * paid another way (pg_payment_earlier()).
 *
 * @param array  $order   the orders row
 * @param string $key     the driver about to be asked, '' for an offline payment
 * @param array  $pending the open payment the session keeps
 * @return array|null pg_form_payment_answer_outcome(); null to go on
 */
function pg_form_payment_earlier($order, $key, $pending)
{
    $driver = (string) ($pending['driver'] ?? '');
    $earlier = pg_payment_earlier($order, (int) $order['total'], (string) $key, ($driver !== '') ? array($driver => $pending['state'] ?? array()) : array());

    if ($earlier['answer'] !== null) {
        return pg_form_payment_answered($order, $earlier['method'], $earlier['answer'], $earlier['driver'], false);
    }

    foreach ($earlier['log'] as $line) {
        log_activity($line);
    }

    return null;
}

/**
 * Where the return address of a payment that is finished leads: the paid
 * form's confirmation, for the service that took the payment. Pure.
 *
 * @param array|null $paid $_SESSION['software']['form_payment_paid'][page]
 * @param mixed      $mode the return mode of the request
 * @return string '' when no payment of this visit was finished by that service
 */
function pg_form_payment_paid_url($paid, $mode)
{
    if (!is_array($paid) || !is_string($mode) || ($mode === '') || ((string) ($paid['mode'] ?? '') !== $mode)) {
        return '';
    }

    return (string) ($paid['url'] ?? '');
}

/**
 * The visitor is back from a driver's 3-D Secure or hosted page
 * (custom_form.php?mode=<return mode>&page_id=): the driver finishes the
 * payment, and the visitor goes to the form's confirmation, or back to the
 * payment with the driver's reason.
 *
 * @param int $page_id
 */
function pg_form_payment_return($page_id)
{
    $pending = pg_form_payment_pending($page_id);
    $key = ($pending !== null) ? (string) $pending['driver'] : '';

    // Paid already: a service can send the visitor back twice.
    if ($pending === null) {
        $paid_url = pg_form_payment_paid_url($_SESSION['software']['form_payment_paid'][(int) $page_id] ?? null, $_GET['mode'] ?? '');

        if ($paid_url !== '') {
            header('Location: ' . $paid_url);
            exit();
        }
    }

    if ($pending !== null) {
        pg_payment_order_lock($pending['order_id']);
    }

    $order = ($pending !== null) ? db_item("SELECT * FROM orders WHERE id = '" . (int) $pending['order_id'] . "'") : null;

    if (!is_array($order) || ($key === '') || (($_GET['mode'] ?? '') !== pg_form_payment_back_mode($key))) {
        output_error(lang('The payment could not be found.'));
    }

    if ($order['status'] !== 'incomplete') {
        pg_form_payment_respond($page_id, array('outcome' => 'complete', 'status' => 'paid'), true);
    }

    if (pg_form_payment_record_gone($pending)) {
        pg_form_payment_respond($page_id, array('outcome' => 'failed', 'error' => pg_form_payment_gone_return($order, $pending)), true);
    }

    // Its message has not arrived yet, or the payment was given up: the
    // payment is shown again and says both.
    if (!pg_payment_can($key, 'complete')) {
        pg_form_payment_respond($page_id, array('outcome' => 'failed', 'error' => ''), true);
    }

    $answer = pg_payment_call($key, 'complete', array($order, (int) $order['total'], $_POST, $pending['state']));
    $pending['state'] = $answer['state'];
    $pending['refused'] = pg_form_payment_refused_id($order, $answer);
    pg_form_payment_pending_set($page_id, $pending);

    pg_form_payment_respond($page_id, pg_form_payment_answered($order, (string) $order['payment_method'], $answer, $key, true), true);
}

/**
 * A retry from the payment alone, or "Start a new submission".
 *
 * @param int $page_id
 */
function pg_form_payment_retry($page_id)
{
    $pending = pg_form_payment_pending($page_id);

    if (($pending === null) || isset($_POST['pg_form_pay_discard'])) {
        $send_to = ($pending !== null) ? $pending['send_to'] : '';

        // Without an address of its own the visitor goes back to the form's
        // page, when it is one they may open.
        if ((string) $send_to === '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');
            $page = pg_page_for_visitor($page_id, 'custom form', true);

            if ($page === null) {
                pg_page_not_found();
            }

            $send_to = PATH . encode_url_path($page['page_name']);
        }

        pg_form_payment_pending_forget($page_id);

        // The form sent before is left unpaid: drawn again, or sent again
        // from the browser's history, it is a new submission.
        unset($_SESSION['software']['form_payment_sent'][(int) $page_id]);
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to));
        exit();
    }

    pg_form_payment_respond($page_id, pg_form_payment_charge($page_id,
        (isset($_POST['payment_method']) && is_string($_POST['payment_method'])) ? $_POST['payment_method'] : '',
        (isset($_POST['payment_token']) && is_string($_POST['payment_token'])) ? $_POST['payment_token'] : ''), true);
}

// A driver's answer: its log lines written, the order settled and completed
// or kept for the service's page. $key is the driver that was asked, $return
// whether the visitor came back from its page. A payment nobody knows the
// result of is told to the staff, as the checkout does.
function pg_form_payment_answered($order, $method, $answer, $key, $return)
{
    $unclear_line = pg_payment_unclear_line($key, (int) $order['id'], $answer);

    if (($unclear_line !== '') && !$answer['log']) {
        $answer['log'][] = $unclear_line;
    }

    foreach ($answer['log'] as $line) {
        log_activity($line);
    }

    pg_payment_unclear_alert($unclear_line, $order, $return);

    $outcome = pg_form_payment_answer_outcome($answer);

    if ($outcome['outcome'] === 'complete') {
        $paid = is_int($answer['amount']) ? array('amount' => $answer['amount'], 'installments' => $answer['installments']) : array();

        return pg_form_payment_finish($order, $method, (string) $answer['transaction_id'], $outcome['status'], $paid, $key);
    }

    // The service's own message completes the order when the visitor never
    // comes back: it finds the order by the payment id kept here.
    if ($outcome['outcome'] === 'redirect') {
        pg_form_payment_keeps($order, $method, $key)['opened']((string) $answer['transaction_id']);
    }

    return $outcome;
}

// Settles and completes the fee order (pg_order_complete_from_payment()):
// the record is marked paid when the order is, an offline order stays
// unpaid. A completion refused after the service took the money is logged
// for the operator; the visitor is not asked to pay again. $key is the driver
// that took the payment, '' for none.
function pg_form_payment_finish($order, $method, $transaction_id, $status, $paid, $key)
{
    $query = pg_form_payment_settle_query($order['id'], $method, $transaction_id, (int) $order['total'], pg_payment_provider_values($key));
    db_q($query['sql'], $query['params']) or output_error('Query failed.');

    $result = pg_order_complete_from_payment((int) $order['id'], $status, $paid, $key);

    if ($result['status'] === 'refused') {
        log_activity(pg_log_lang(array('string' => 'The fee order {var:1} of a submitted form was paid but not completed: {var:2}', 'vars' => array((int) $order['id'], $result['reason']))), 'SYSTEM');
    }

    return array('outcome' => 'complete', 'status' => $status);
}

/**
 * Ends the request for an outcome: a payment page is shown, a refusal goes
 * back to the form's page (the payment alone, with the reason), a completed
 * payment forgets the open payment and, with $confirm, goes to the form's
 * confirmation; without it the caller continues to it.
 *
 * @param int   $page_id
 * @param array $outcome
 * @param bool  $confirm
 */
function pg_form_payment_respond($page_id, $outcome, $confirm)
{
    $pending = pg_form_payment_pending($page_id);
    $send_to = ($pending !== null) ? $pending['send_to'] : '';

    if ($outcome['outcome'] === 'complete') {
        pg_form_payment_pending_forget($page_id);

        if (!$confirm) {
            return;
        }

        header('Location: ' . pg_form_payment_paid_note($page_id, $pending));
        exit();
    }

    if ($outcome['outcome'] === 'redirect') {
        if ($outcome['html'] !== '') {
            echo $outcome['html'];
        } else {
            header('Location: ' . $outcome['redirect_url']);
        }

        exit();
    }

    if ($pending !== null) {
        $pending['error'] = $outcome['error'];
        pg_form_payment_pending_set($page_id, $pending);
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to, PATH . get_page_name($page_id)));
    exit();
}

/**
 * Keeps where the return address of a payment that is finished leads
 * (pg_form_payment_paid_url()).
 *
 * @param int        $page_id
 * @param array|null $pending the open payment that was finished
 * @return string the form's confirmation
 */
function pg_form_payment_paid_note($page_id, $pending)
{
    $pending = (array) $pending;
    $url = pg_form_payment_confirmation_url($page_id, $pending['send_to'] ?? '', $pending['reference_code'] ?? '');
    $_SESSION['software']['form_payment_paid'][(int) $page_id] = array('mode' => pg_form_payment_back_mode((string) ($pending['driver'] ?? '')), 'url' => $url);

    return $url;
}

/**
 * Where a paid form sends the visitor, as custom_form.php does after a
 * submission: the form's page with its confirmation message, or the next
 * page, given the record's reference code when it shows the answers.
 *
 * @param int    $page_id
 * @param string $send_to
 * @param string $reference_code
 * @return string
 */
function pg_form_payment_confirmation_url($page_id, $send_to, $reference_code)
{
    $row = db_item("SELECT confirmation_type, confirmation_page_id FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "' LIMIT 1");
    $row = is_array($row) ? $row : array('confirmation_type' => 'message', 'confirmation_page_id' => 0);

    if (pg_cf_confirmation_shows_message($row['confirmation_type'], $row['confirmation_page_id'])
        || pg_form_account_page_shut((int) $row['confirmation_page_id'], (int) $page_id)) {
        return build_url(array(
            'url' => pg_safe_redirect_path($send_to, PATH . get_page_name($page_id)),
            'scheme' => URL_SCHEME,
            'hostname' => HOSTNAME,
            'parameters' => array((int) $page_id . '_confirmation' => 'true')));
    }

    $next = (int) $row['confirmation_page_id'];
    $type = (string) db_value("SELECT page_type FROM page WHERE page_id = '$next'");
    $answers = in_array($type, array('custom form confirmation', 'form item view'), true) || pg_sw_page_widget($next, 'form_item_view');

    return URL_SCHEME . HOSTNAME . PATH . get_page_name($next) . ($answers ? '?r=' . urlencode((string) $reference_code) : '');
}
