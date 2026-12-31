<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A cart that is still there after the visit ends. The browser names the
 * cart in a cookie for 30 days, and a signed-in customer finds the account's
 * newest open cart on every device. A guest's cart is opened by
 * pg_cart_link_open(), as the cart's own link (?r=) opens it, an account's
 * by pg_cart_saved_open_own() once that account is signed in; until then it
 * waits (cart_held.php).
 *
 * One function opens a cart, pg_cart_saved_open(): on the cart and express
 * order pages, and before the first write of a visit without a cart. Every
 * other reader of $_SESSION['ecommerce']['order_id'] goes by the session
 * alone, so no other page view opens, reads or writes a cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_held.php');

/** The cookie that names the cart. */
define('PG_CART_SAVED_COOKIE', 'pg_cart');

/** How long the browser keeps it after the cart was last used: 30 days. */
define('PG_CART_SAVED_LIFETIME', 2592000);

/**
 * The mark that goes with a cart's id, sealed with the site's key: of its
 * reference and of whose the cart was when the cookie was written. A cart
 * another account has taken over through its link no longer carries the mark
 * the first browser keeps. The reference itself, which the cart's link
 * needs, stays out of the cookie.
 *
 * @param array $order id, reference_code, user_id
 * @return string 32 hex characters
 */
function pg_cart_saved_mark(array $order)
{
    return substr(hash_hmac('sha256', implode('|', array(
        'pg-cart-saved',
        (int) ($order['id'] ?? 0),
        (string) ($order['reference_code'] ?? ''),
        (int) ($order['user_id'] ?? 0),
    )), defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : ''), 0, 32);
}

/**
 * The mark of a cookie written before the cart was named by its id. Pure.
 *
 * @param array $order reference_code, user_id
 * @return string 16 hex characters
 */
function pg_cart_saved_mark_by_code(array $order)
{
    return substr(hash('sha256', (string) ($order['reference_code'] ?? '') . '|' . (int) ($order['user_id'] ?? 0)), 0, 16);
}

/**
 * The cookie's value for a cart, '' for an order without a usable reference.
 * Pure.
 *
 * @param array $order id, reference_code, user_id
 * @return string
 */
function pg_cart_saved_value(array $order)
{
    $id = (int) ($order['id'] ?? 0);

    return (($id > 0) && preg_match('/^[A-Za-z0-9]{1,50}$/D', (string) ($order['reference_code'] ?? ''))) ? ($id . '.' . pg_cart_saved_mark($order)) : '';
}

/**
 * What a cookie's value names, null when it has not the shape of one: a cart
 * by its id, or by its reference in a cookie written before that, which
 * pg_cart_saved_kept() exchanges. Pure.
 *
 * @param mixed $value
 * @return array|null id, code, mark
 */
function pg_cart_saved_parse($value)
{
    if (is_string($value) && preg_match('/^([1-9][0-9]{0,9})\.([0-9a-f]{32})$/D', $value, $parts)) {
        return array('id' => (int) $parts[1], 'code' => '', 'mark' => $parts[2]);
    }

    if (is_string($value) && preg_match('/^([A-Za-z0-9]{1,50})\.([0-9a-f]{16})$/D', $value, $parts)) {
        return array('id' => 0, 'code' => $parts[1], 'mark' => $parts[2]);
    }

    return null;
}

/**
 * Whether an order is a cart that may come back by itself: not ordered yet,
 * and started in the shop. A counter sale and a marketplace order have a
 * type of their own; the order of a form's fee, a booking's deposit or a
 * subscription's renewal has no start time. Pure.
 *
 * @param array|null $order status, order_number, type, order_date
 * @return bool
 */
function pg_cart_saved_is_cart($order)
{
    return is_array($order)
        && ((string) ($order['status'] ?? '') === 'incomplete')
        && empty($order['order_number'])
        && in_array((string) ($order['type'] ?? 'online'), array('', 'online'), true)
        && ((int) ($order['order_date'] ?? 0) > 0);
}

/**
 * The start time an open order has when it is a cart, as SQL: the order of a
 * form's fee, a booking's deposit or a subscription's renewal has none
 * (pg_cart_saved_is_cart()), and nobody left it behind in the shop. Pure.
 *
 * @return string
 */
function pg_cart_started_sql()
{
    return '(orders.order_date > 0)';
}

/**
 * Whether the cart a cookie names is still this browser's: an open cart with
 * a product in it that nobody else has taken over since. Pure.
 *
 * @param array|null $order the columns of pg_cart_saved_row()
 * @param string     $mark  the cookie's mark
 * @param bool       $by_code whether the cookie names the cart by its reference
 * @return bool
 */
function pg_cart_saved_opens($order, $mark, $by_code = false)
{
    return pg_cart_saved_is_cart($order)
        && ((int) ($order['line_count'] ?? 0) > 0)
        && hash_equals($by_code ? pg_cart_saved_mark_by_code($order) : pg_cart_saved_mark($order), (string) $mark);
}

/**
 * Whether carts are kept for this session: not on a kiosk, which the next
 * customer uses, nor for staff who act as a customer. Pure.
 *
 * @param mixed $software $_SESSION['software']
 * @return bool
 */
function pg_cart_saved_session_keeps($software)
{
    $software = is_array($software) ? $software : array();

    return empty($software['ghost'])
        && empty($software['logged_in_as_different_user'])
        && empty($software['kiosk']['enabled']);
}

/**
 * Whether the script fills a cart. The checkout's own scripts are not among
 * them: one sent again after the order was placed would find an older cart
 * and take the payment for that. Pure.
 *
 * @param string $script $_SERVER['SCRIPT_NAME']
 * @return bool
 */
function pg_cart_saved_script_fills($script)
{
    return in_array(basename((string) $script), array(
        'api.php', 'cart_action.php', 'catalog_detail.php', 'order_form.php',
        'shopping_cart.php', 'reserve_calendar_event.php', 'cart_quote.php', 'reorder.php',
    ), true);
}

/**
 * Whether this request may open or keep a cart. The counter's sale screens
 * build their order with the same functions (includes/local_sale.php) and
 * keep the site cart out of it.
 *
 * @return bool
 */
function pg_cart_saved_on()
{
    return defined('ECOMMERCE') && (ECOMMERCE == true)
        && (PHP_SAPI !== 'cli')
        && !function_exists('local_sale_with_cart')
        && !(defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true))
        && pg_preview_as_may_write()
        && pg_cart_saved_session_keeps($_SESSION['software'] ?? null);
}

/**
 * Whether a cart page drawn now may open a cart: the visit has none, and the
 * browser names one or the visitor is signed in. No query.
 *
 * @return bool
 */
function pg_cart_saved_may_open()
{
    return pg_cart_saved_on()
        && empty($_SESSION['ecommerce']['order_id'])
        && ((pg_cart_saved_parse($_COOKIE[PG_CART_SAVED_COOKIE] ?? null) !== null)
            || (defined('USER_LOGGED_IN') && USER_LOGGED_IN));
}

/**
 * An order with what decides whether it comes back.
 *
 * @param string $where  the condition, with placeholders
 * @param array  $params
 * @return array|null
 */
function pg_cart_saved_row($where, array $params)
{
    $result = db_q(
        "SELECT id, reference_code, user_id, status, order_number, order_date,"
            . (pg_schema_has('orders', 'type') ? " type," : "") . "
            (SELECT COUNT(*) FROM order_items WHERE order_items.order_id = orders.id) AS line_count
        FROM orders
        WHERE " . $where . "
        LIMIT 1",
        $params);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return is_array($row) ? $row : null;
}

/**
 * The cart the browser's cookie names, null when it names none that is still
 * this browser's. A cookie that names it by its reference is exchanged.
 *
 * @return array|null the columns of pg_cart_saved_row()
 */
function pg_cart_saved_kept()
{
    $kept = pg_cart_saved_parse($_COOKIE[PG_CART_SAVED_COOKIE] ?? null);

    if ($kept === null) {
        return null;
    }

    $by_code = ($kept['code'] !== '');
    $order = $by_code ? pg_cart_saved_row("reference_code = ?", array($kept['code'])) : pg_cart_saved_row("id = ?", array($kept['id']));

    if (!pg_cart_saved_opens($order, $kept['mark'], $by_code)) {
        return null;
    }

    if ($by_code) {
        pg_cart_saved_cookie_send(pg_cart_saved_value($order));
    }

    return $order;
}

/**
 * The account's newest open cart with a product in it, but the given one,
 * for 30 days since it was last changed. A cart another account has taken
 * over or ordered is no longer the account's.
 *
 * @param int $user_id
 * @param int $but_order_id the cart of this visit, 0 for none
 * @return array|null
 */
function pg_cart_saved_of_account($user_id, $but_order_id = 0)
{
    if ((int) $user_id <= 0) {
        return null;
    }

    $order = pg_cart_saved_row(
        "(user_id = ?) AND (id != ?) AND (status = 'incomplete') AND (IFNULL(order_number, 0) = 0) AND (order_date > 0) AND (last_modified_timestamp >= ?)"
            . (pg_schema_has('orders', 'type') ? " AND (type IN ('', 'online'))" : "")
            . " AND EXISTS (SELECT 1 FROM order_items WHERE (order_items.order_id = orders.id)" . pg_order_item_active_sql() . ")
        ORDER BY last_modified_timestamp DESC, id DESC",
        array((int) $user_id, (int) $but_order_id, time() - PG_CART_SAVED_LIFETIME));

    return pg_cart_saved_is_cart($order) ? $order : null;
}

/**
 * Sends the cookie: the site's path, HttpOnly, Lax, Secure on https.
 *
 * @param string $value   '' removes it
 * @return void
 */
function pg_cart_saved_cookie_send($value)
{
    static $sent = null;

    if (headers_sent() || ($sent === $value)) {
        return;
    }

    $sent = $value;
    $expires = ($value === '') ? (time() - 86400) : (time() + PG_CART_SAVED_LIFETIME);
    $secure = function_exists('pg_request_is_https') && pg_request_is_https();

    if (PHP_VERSION_ID >= 70300) {
        setcookie(PG_CART_SAVED_COOKIE, $value, array('expires' => $expires, 'path' => PATH, 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax'));
    } else {
        setcookie(PG_CART_SAVED_COOKIE, $value, $expires, PATH . '; samesite=Lax', '', $secure, true);
    }

    if ($value === '') {
        unset($_COOKIE[PG_CART_SAVED_COOKIE]);
    } else {
        $_COOKIE[PG_CART_SAVED_COOKIE] = $value;
    }
}

/**
 * Removes the cookie from a browser that has one: the visitor signed out,
 * the cart was emptied or ordered, or somebody else has taken it over.
 *
 * @return void
 */
function pg_cart_saved_forget()
{
    if (isset($_COOKIE[PG_CART_SAVED_COOKIE])) {
        pg_cart_saved_cookie_send('');
    }
}

/**
 * Keeps the visit's cart in the browser for another 30 days, or removes the
 * cookie when that cart is empty and $empty_too is false.
 *
 * @param bool $empty_too true while a product is being added
 * @return void
 */
function pg_cart_saved_remember($empty_too = false)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if (($order_id <= 0) || !pg_cart_saved_on()) {
        return;
    }

    $order = pg_cart_saved_row("id = ?", array($order_id));

    if (!pg_cart_saved_is_cart($order)) {
        return;
    }

    if (!$empty_too && ((int) $order['line_count'] === 0)) {
        pg_cart_saved_forget();

        return;
    }

    pg_cart_saved_cookie_send(pg_cart_saved_value($order));
}

/**
 * Opens the cart the visitor left, when this visit has none: the one the
 * browser keeps, else the signed-in account's newest. An account's cart is
 * opened for that account alone: for a guest it waits (pg_cart_held()), and
 * another account goes on with its own. The cart takes today's prices and
 * stock where it is drawn, as every cart does.
 *
 * @return bool whether a cart was opened
 */
function pg_cart_saved_open()
{
    if (!pg_cart_saved_may_open()) {
        return false;
    }

    $user_id = USER_LOGGED_IN ? (int) USER_ID : 0;
    $order = pg_cart_saved_kept();

    if ($order === null) {
        pg_cart_saved_forget();
    } elseif (pg_cart_held_waits($order, $user_id)) {
        if ($user_id === 0) {
            $_SESSION['ecommerce']['cart_held'] = (int) $order['id'];
        }

        $order = null;
    }

    if ($order === null) {
        $order = pg_cart_saved_of_account($user_id);
    }

    if ($order === null) {
        return false;
    }

    $opened = (($user_id > 0) && ((int) $order['user_id'] === $user_id))
        ? pg_cart_saved_open_own((int) $order['id'])
        : pg_cart_link_open((int) $order['id']);

    // Under a payment: its units stay held, and the browser keeps the cart.
    if (!$opened) {
        return false;
    }

    // Units held for a payment the visitor left are free again, as when the
    // cart page is opened in the same visit.
    pg_stock_hold_release_left((int) $order['id']);

    // The next cart page says so once (pg_cart_saved_on_page()).
    $_SESSION['ecommerce']['cart_saved_opened'] = (int) $order['id'];

    pg_cart_saved_remember();

    return true;
}

/**
 * Makes the signed-in account's own cart the visit's, whole: its recipients,
 * billing details and gift cards are the account's and stay. A line may have
 * been changed or removed while the cart waited for the sign-in, so the
 * recipients left without one go, and the prices, the shipping and the
 * offers are worked out here, before any page shows a total.
 *
 * @param int $order_id
 * @return bool false for a cart that is under a payment (pg_cart_link_open())
 */
function pg_cart_saved_open_own($order_id)
{
    $order_id = (int) $order_id;
    $door = pg_order_under_payment_door($order_id);

    if (($door === 'open') || ($door === 'taken')) {
        return false;
    }

    unset($_SESSION['ecommerce']['cart_held']);
    $_SESSION['ecommerce']['order_id'] = $order_id;

    if ($door === 'own') {
        return true;
    }

    pg_cart_link_record_visit($order_id);

    foreach ((array) db_values(
        "SELECT id FROM ship_tos WHERE (order_id = '" . $order_id . "')
        AND NOT EXISTS (SELECT 1 FROM order_items WHERE order_items.ship_to_id = ship_tos.id)") as $ship_to_id) {
        pg_ship_to_after_line_left((int) $ship_to_id);
    }

    pg_market_cart_sync();
    $_SESSION['ecommerce']['signed_in_order_id'] = $order_id;
    pg_cart_follow_sign_in();
    pg_payment_order_unlock($order_id);

    return true;
}

/**
 * Marks a cart as changed now: the account finds it for 30 days from here.
 *
 * @param int $order_id
 * @return void
 */
function pg_cart_saved_touch($order_id)
{
    if ((int) $order_id > 0) {
        db_q("UPDATE orders SET last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ? AND status = 'incomplete'", array((int) $order_id));
    }
}

/**
 * What a cart or express order page does before it reads the cart: opens the
 * saved one for a visit without a cart, or keeps this visit's for another 30
 * days, and offers the account's other open cart in one line. The answer is
 * the visitor's own, so no shared cache may keep it.
 *
 * @param liveform|null $form the page's messages
 * @return void
 */
function pg_cart_saved_on_page($form)
{
    static $done = false;

    if (!$done && !pg_cart_saved_on()) {
        pg_order_under_payment_tell($form);
    }

    if ($done || !pg_cart_saved_on()) {
        return;
    }

    $done = true;
    pg_page_cache_personal('cart');

    if (!pg_cart_saved_open()) {
        pg_cart_saved_remember();
    }

    pg_order_under_payment_tell($form);

    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if ($form && ($order_id > 0) && ((int) ($_SESSION['ecommerce']['cart_saved_opened'] ?? 0) === $order_id)) {
        $form->add_notice(h(lang('Your saved cart has been restored.')));
    }

    unset($_SESSION['ecommerce']['cart_saved_opened']);

    $other = ($form && ($order_id > 0) && USER_LOGGED_IN) ? pg_cart_saved_of_account((int) USER_ID, $order_id) : null;

    if ($other !== null) {
        $form->add_notice(pg_cart_saved_offer(pg_cart_saved_page_path(), (string) $other['reference_code']));
    }

    $held = ($form && ($order_id > 0)) ? pg_cart_held_line($order_id) : '';

    if ($held !== '') {
        $form->add_notice($held);
    }
}

/**
 * The line that offers the account's other open cart, as HTML: its link is
 * the cart's own (?r=). Pure.
 *
 * @param string $path the cart page's address without a query
 * @param string $code
 * @return string
 */
function pg_cart_saved_offer($path, $code)
{
    return h(lang('You have a saved cart.')) . ' <a href="' . h($path . '?r=' . rawurlencode($code)) . '">' . h(lang('Open the saved cart')) . '</a>';
}

/**
 * The address of the page being drawn, without its query, as the saved-cart
 * link of the cart page builds it.
 *
 * @return string
 */
function pg_cart_saved_page_path()
{
    pg_widget_load('express_order');
    return _eo_saved_cart_path(
        (isset($_GET['page']) && is_string($_GET['page'])) ? $_GET['page'] : '',
        (string) ($_SERVER['REQUEST_URI'] ?? ''),
        PATH,
        _pg_sw_page_base()
    );
}

/**
 * Before a script that fills a cart writes to it: the cart the visitor left
 * is opened first when this visit has none, so the product joins it. The
 * writer calls pg_cart_saved_after_write() next.
 *
 * @return void
 */
function pg_cart_saved_before_write()
{
    if (pg_cart_saved_script_fills($_SERVER['SCRIPT_NAME'] ?? '')) {
        pg_cart_saved_open();
    }
}

/**
 * Keeps the cart a script fills, one it has just started included, and notes
 * when it was changed; a removed line changes it too.
 *
 * @return void
 */
function pg_cart_saved_after_write()
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $fills = pg_cart_saved_script_fills($script);

    if ($fills) {
        pg_cart_saved_remember(true);
    }

    if ($fills || (basename((string) $script) === 'remove_item_from_cart.php')) {
        pg_cart_saved_touch((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    }
}
