<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A payment started before an install in a subfolder got a session cookie of
 * its own (includes/fn/session_install.php) is completed after it. The
 * visitor comes back from the payment service with the session cookie of
 * before; the keys of that payment are read from it into this install's
 * session, and the checkout, the form or the booking goes on as always.
 *
 * Only on a payment driver's return, only while the install's own cookie is
 * missing, and only for PG_SESSION_PAYMENT_SECONDS after the update. The
 * session of before is opened to be read: it is not written, not removed, and
 * its cookie is neither cleared nor sent again.
 *
 * What is carried, and nothing else:
 *   order_preview.php, express_order.php
 *     $_SESSION['ecommerce']['order_id']
 *     $_SESSION['ecommerce']['payment_state'][<the driver that returns>]
 *     $_SESSION['ecommerce']['order_discount'], a whole number of 0 or more:
 *     a return does not work the offers out again. The driver compares the
 *     total it leads to with the total the payment was started with
 *     for Pay With Iyzico, as releases before 2026.11.0 kept it:
 *     $_SESSION['ecommerce']['pay_with_iyzico_token'], '..._conversation_id',
 *     '..._order_id', '..._base_total_cents'
 *     $_SESSION['software']['liveforms'][<the script's form>][0]:
 *     legal_preinfo, legal_contract, legal_kvkk, each only when ticked, as
 *     '1' (submit_order() keeps them with the order)
 *   custom_form.php
 *     $_SESSION['software']['form_payment'][<page>]: record_id, order_id,
 *     reference_code, send_to, driver, state, priced
 *   booking_slots.php
 *     $_SESSION['software']['booking_pay']: booking_id, order_id, page,
 *     driver, state, priced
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
 * The config_text row that holds the time the update gave the install a
 * session of its own. No row, no carrying.
 */
const PG_SESSION_PAYMENT_SINCE = 'session_install_since';

/**
 * How long after that time a payment is still carried.
 */
const PG_SESSION_PAYMENT_SECONDS = 86400;

/**
 * Whether a payment may still be carried. Pure.
 *
 * @param mixed $since the PG_SESSION_PAYMENT_SINCE row, '' for none
 * @param int   $now
 * @return bool
 */
function pg_session_payment_open($since, $now)
{
    $since = (int) $since;

    return ($since > 0) && ($now >= $since) && (($now - $since) < PG_SESSION_PAYMENT_SECONDS);
}

/**
 * The id of the session of before, when the request carries that session's
 * cookie and not the install's own. Pure.
 *
 * @param array  $cookies  $_COOKIE
 * @param string $own_name the install's cookie name
 * @param string $old_name the name the server is set up with
 * @return string '' for none
 */
function pg_session_payment_old_id(array $cookies, $own_name, $old_name)
{
    if (($own_name === $old_name) || isset($cookies[$own_name]) || !isset($cookies[$old_name]) || !is_string($cookies[$old_name])) {
        return '';
    }

    return (preg_match('/^[A-Za-z0-9,-]{16,256}$/D', $cookies[$old_name]) === 1) ? $cookies[$old_name] : '';
}

/**
 * The payment a session holds for the script the service returns to. Pure.
 *
 * @param array  $session the session of before
 * @param string $script  the script's file name
 * @param string $driver  the driver that returns
 * @param int    $page_id the form's page
 * @return array|null order_id, state (the driver's), record (the form record
 *                    or booking, 0 at a checkout), carry (the keys to take
 *                    over, as they stand in $_SESSION); null for none
 */
function pg_session_payment_find(array $session, $script, $driver, $page_id)
{
    if (($script === 'order_preview.php') || ($script === 'express_order.php')) {
        $shop = (isset($session['ecommerce']) && is_array($session['ecommerce'])) ? $session['ecommerce'] : array();
        $order_id = (isset($shop['order_id']) && is_scalar($shop['order_id'])) ? (int) $shop['order_id'] : 0;
        $carry = array('order_id' => $order_id);
        $state = $shop['payment_state'][$driver] ?? null;

        if (is_array($state) && $state) {
            $carry['payment_state'] = array($driver => $state);
        } elseif (($driver === 'pay_with_iyzico') && !empty($shop['pay_with_iyzico_token'])) {
            foreach (array('token', 'conversation_id', 'order_id', 'base_total_cents') as $name) {
                $value = $shop['pay_with_iyzico_' . $name] ?? '';
                $state[$name] = is_scalar($value) ? $value : '';
                $carry['pay_with_iyzico_' . $name] = $state[$name];
            }
        }

        $discount = $shop['order_discount'] ?? null;

        if ((is_int($discount) || is_string($discount)) && preg_match('/^[0-9]{1,18}\z/', (string) $discount)) {
            $carry['order_discount'] = (int) $discount;
        }

        return (($order_id > 0) && is_array($state) && $state)
            ? array('order_id' => $order_id, 'state' => $state, 'record' => 0, 'carry' => array('ecommerce' => $carry))
            : null;
    }

    if ($script === 'custom_form.php') {
        $pending = $session['software']['form_payment'][(int) $page_id] ?? null;
        $names = array('record_id', 'order_id', 'reference_code', 'send_to', 'driver', 'state', 'priced');
        $record = 'record_id';
    } elseif ($script === 'booking_slots.php') {
        $pending = $session['software']['booking_pay'] ?? null;
        $names = array('booking_id', 'order_id', 'page', 'driver', 'state', 'priced');
        $record = 'booking_id';
    } else {
        return null;
    }

    if (!is_array($pending)
        || !isset($pending['driver'], $pending['state'])
        || ($pending['driver'] !== $driver)
        || !is_array($pending['state'])
        || ((int) ($pending['order_id'] ?? 0) <= 0)
        || ((int) ($pending[$record] ?? 0) <= 0)) {
        return null;
    }

    $kept = array_intersect_key($pending, array_flip($names));

    return array(
        'order_id' => (int) $pending['order_id'],
        'state'    => $pending['state'],
        'record'   => (int) $pending[$record],
        'carry'    => array('software' => ($script === 'custom_form.php')
            ? array('form_payment' => array((int) $page_id => $kept))
            : array('booking_pay' => $kept)),
    );
}

/**
 * Whether the payment a session names is the one this database knows: the
 * order is still incomplete and agrees with what the payment was started
 * with. A service whose payment id the order keeps is compared by that id and
 * the total. For the others a 3-D Secure payment of iyzico has its own row, and
 * Pay With Iyzico compares the total in its complete(). Pure.
 *
 * @param array      $payment pg_session_payment_find()
 * @param array|null $order   id, status, total, transaction_id
 * @param array      $facts   order_driver (the driver of the order's payment
 *                            method, '' while it names none), record_order
 *                            (the order of the form record or booking),
 *                            threeds_order (the order of the 3-D Secure row)
 * @param string     $driver  the driver that returns
 * @return bool
 */
function pg_session_payment_agrees(array $payment, $order, array $facts, $driver)
{
    $state = $payment['state'];

    if (!is_array($order) || ((int) $order['id'] !== $payment['order_id']) || ($order['status'] !== 'incomplete')) {
        return false;
    }

    if (isset($state['order_id']) && ((int) $state['order_id'] !== $payment['order_id'])) {
        return false;
    }

    if ($payment['record'] > 0) {
        if (((int) $facts['record_order'] !== $payment['order_id']) || ($facts['order_driver'] !== $driver)) {
            return false;
        }
    }

    foreach (array('payment_intent', 'setup_intent', 'paypal_order') as $name) {
        if (isset($state[$name]) && is_string($state[$name]) && ($state[$name] !== '')) {
            // orders.transaction_id holds 50 characters.
            return ((string) $order['transaction_id'] === substr($state[$name], 0, 50))
                && ($facts['order_driver'] === $driver)
                && (!isset($state['amount']) || ((int) $state['amount'] === (int) $order['total']));
        }
    }

    if ($driver === 'iyzico') {
        return (int) $facts['threeds_order'] === $payment['order_id'];
    }

    return ($driver === 'pay_with_iyzico')
        && isset($state['order_id'])
        && !empty($state['token'])
        && ((int) ($state['base_total_cents'] ?? 0) > 0)
        && (($payment['record'] === 0) || ((int) $state['base_total_cents'] === (int) $order['total']));
}

/**
 * The legal documents ticked on the checkout form the payment was started
 * from: a fixed value for each ticked box, and nothing else of the form.
 *
 * @param array  $session the session of before
 * @param string $form    express_order or order_preview
 * @return array the keys to take over, as they stand in $_SESSION
 */
function pg_session_payment_ticks(array $session, $form)
{
    $ticks = array();

    foreach (array('legal_preinfo', 'legal_contract', 'legal_kvkk') as $field) {
        if (pg_legal_document_ticked($session['software']['liveforms'][$form][0][$field]['value'] ?? '')) {
            $ticks[$field] = array('value' => '1');
        }
    }

    return $ticks ? array('software' => array('liveforms' => array($form => array($ticks)))) : array();
}

/**
 * What the session of before holds, read without a trace: it is not written
 * and no cookie is sent for it. The install's own session is open again when
 * this returns.
 *
 * @param string $old_name
 * @param string $old_id
 * @return array
 */
function pg_session_payment_read($old_name, $old_id)
{
    $name = session_name();
    $id = session_id();
    $cookies = ini_get('session.use_cookies');

    session_write_close();

    pg_ini_set('session.use_cookies', '0');
    session_name($old_name);
    session_id($old_id);
    $_SESSION = array();
    $old = @session_start(array('read_and_close' => true) + pg_ini_session_options()) ? $_SESSION : array();

    pg_ini_set('session.use_cookies', (string) $cookies);
    session_name($name);
    session_id($id);
    $_SESSION = array();
    pg_session_install_open();

    return is_array($old) ? $old : array();
}

/**
 * Takes over the payment a driver's return belongs to, when the visitor left
 * for the service before the install had a session of its own. Every condition
 * is in this file's header; when one is missing nothing happens and the
 * return goes on as it would have.
 *
 * @return bool whether a payment was taken over
 */
function pg_session_payment_carry()
{
    $script = basename(isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '');
    $mode = (isset($_GET['mode']) && is_string($_GET['mode'])) ? $_GET['mode'] : '';

    if (!in_array($script, array('order_preview.php', 'express_order.php', 'custom_form.php', 'booking_slots.php'), true)
        || ($mode === '')
        || (session_status() !== PHP_SESSION_ACTIVE)
        || headers_sent()) {
        return false;
    }

    $old_name = pg_session_install_server_name();
    $old_id = pg_session_payment_old_id($_COOKIE, session_name(), $old_name);

    if (($old_id === '')
        || (($driver = array_search($mode, pg_payment_return_modes(), true)) === false)
        || !pg_session_payment_open(pg_config_text(PG_SESSION_PAYMENT_SINCE), time())) {
        return false;
    }

    $old = pg_session_payment_read($old_name, $old_id);

    if (pg_session_install_foreign($old, pg_session_install_mark())) {
        return false;
    }

    $page_id = (isset($_GET['page_id']) && is_scalar($_GET['page_id'])) ? (int) $_GET['page_id'] : 0;
    $payment = pg_session_payment_find($old, $script, (string) $driver, $page_id);

    if ($payment === null) {
        return false;
    }

    $order = db_item("SELECT id, status, total, transaction_id, payment_method FROM orders WHERE id = '" . $payment['order_id'] . "'");
    $conversation = (isset($_POST['conversationId']) && is_string($_POST['conversationId'])) ? $_POST['conversationId'] : '';
    $facts = array(
        'order_driver'  => is_array($order) ? pg_payment_order_driver((string) $order['payment_method']) : '',
        'record_order'  => 0,
        'threeds_order' => 0,
    );

    if ($payment['record'] > 0) {
        $table = ($script === 'custom_form.php') ? 'forms' : 'bookings';
        $facts['record_order'] = (int) db_value("SELECT order_id FROM $table WHERE id = '" . $payment['record'] . "'");
    }

    if (($driver === 'iyzico') && ($conversation !== '')) {
        $facts['threeds_order'] = (int) db_value("SELECT order_id FROM iyzipay_3ds_state WHERE conversation_id = '" . e($conversation) . "' LIMIT 1");
    }

    if (!pg_session_payment_agrees($payment, is_array($order) ? $order : null, $facts, (string) $driver)) {
        return false;
    }

    $_SESSION = array_replace_recursive($_SESSION, $payment['carry'],
        ($payment['record'] === 0) ? pg_session_payment_ticks($old, basename($script, '.php')) : array());

    return true;
}
