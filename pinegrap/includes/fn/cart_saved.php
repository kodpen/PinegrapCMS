<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A cart that is still there after the visit ends. The browser keeps the
 * cart's reference in a cookie for 30 days, and a signed-in customer finds
 * the account's newest open cart on every device. Either is opened by
 * pg_cart_link_open(), as the cart's own link (?r=) opens it.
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

/** The cookie that keeps the cart's reference. */
define('PG_CART_SAVED_COOKIE', 'pg_cart');

/** How long the browser keeps it after the cart was last used: 30 days. */
define('PG_CART_SAVED_LIFETIME', 2592000);

/**
 * The mark that goes with a cart's reference: whose the cart was when the
 * cookie was written. A cart another account has taken over through its link
 * no longer carries the mark the first browser keeps. Pure.
 *
 * @param array $order reference_code, user_id
 * @return string 16 hex characters
 */
function pg_cart_saved_mark(array $order)
{
    return substr(hash('sha256', implode('|', array(
        (string) ($order['reference_code'] ?? ''),
        (int) ($order['user_id'] ?? 0),
    ))), 0, 16);
}

/**
 * The cookie's value for a cart, '' for an order without a usable reference.
 * Pure.
 *
 * @param array $order reference_code, user_id
 * @return string
 */
function pg_cart_saved_value(array $order)
{
    $code = (string) ($order['reference_code'] ?? '');

    return preg_match('/^[A-Za-z0-9]{1,50}$/D', $code) ? ($code . '.' . pg_cart_saved_mark($order)) : '';
}

/**
 * What a cookie's value names, null when it has not the shape of one. Pure.
 *
 * @param mixed $value
 * @return array|null code, mark
 */
function pg_cart_saved_parse($value)
{
    if (!is_string($value) || !preg_match('/^([A-Za-z0-9]{1,50})\.([0-9a-f]{16})$/D', $value, $parts)) {
        return null;
    }

    return array('code' => $parts[1], 'mark' => $parts[2]);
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
 * Whether the cart a cookie names is still this browser's: an open cart with
 * a product in it that nobody else has taken over since. Pure.
 *
 * @param array|null $order the columns of pg_cart_saved_row()
 * @param string     $mark  the cookie's mark
 * @return bool
 */
function pg_cart_saved_opens($order, $mark)
{
    return pg_cart_saved_is_cart($order)
        && ((int) ($order['line_count'] ?? 0) > 0)
        && hash_equals(pg_cart_saved_mark($order), (string) $mark);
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
 * The account's newest open cart with a product in it, but the given one. A
 * cart another account has taken over or ordered is no longer the account's.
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
        "(user_id = ?) AND (id != ?) AND (status = 'incomplete') AND (IFNULL(order_number, 0) = 0) AND (order_date > 0)"
            . (pg_schema_has('orders', 'type') ? " AND (type IN ('', 'online'))" : "")
            . " AND EXISTS (SELECT 1 FROM order_items WHERE (order_items.order_id = orders.id)" . pg_order_item_active_sql() . ")
        ORDER BY last_modified_timestamp DESC, id DESC",
        array((int) $user_id, (int) $but_order_id));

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
 * browser keeps, else the signed-in account's newest. The cart takes today's
 * prices and stock where it is drawn, as every cart does.
 *
 * @return bool whether a cart was opened
 */
function pg_cart_saved_open()
{
    if (!pg_cart_saved_may_open()) {
        return false;
    }

    $kept = pg_cart_saved_parse($_COOKIE[PG_CART_SAVED_COOKIE] ?? null);
    $order = null;

    if ($kept !== null) {
        $order = pg_cart_saved_row("reference_code = ?", array($kept['code']));

        if (!pg_cart_saved_opens($order, $kept['mark'])) {
            $order = null;
            pg_cart_saved_forget();
        }
    }

    if (($order === null) && USER_LOGGED_IN) {
        $order = pg_cart_saved_of_account((int) USER_ID);
    }

    if ($order === null) {
        return false;
    }

    pg_cart_link_open((int) $order['id']);

    // Units held for a payment the visitor left are free again, as when the
    // cart page is opened in the same visit.
    pg_stock_hold_release((int) $order['id']);

    // The next cart page says so once (pg_cart_saved_on_page()).
    $_SESSION['ecommerce']['cart_saved_opened'] = (int) $order['id'];

    pg_cart_saved_remember();

    return true;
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

    if ($done || !pg_cart_saved_on()) {
        return;
    }

    $done = true;
    pg_page_cache_personal('cart');

    if (!pg_cart_saved_open()) {
        pg_cart_saved_remember();
    }

    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if ($form && ($order_id > 0) && ((int) ($_SESSION['ecommerce']['cart_saved_opened'] ?? 0) === $order_id)) {
        $form->add_notice(h(lang('Your saved cart has been restored.')));
    }

    unset($_SESSION['ecommerce']['cart_saved_opened']);

    $other = ($form && ($order_id > 0) && USER_LOGGED_IN) ? pg_cart_saved_of_account((int) USER_ID, $order_id) : null;

    if ($other !== null) {
        $form->add_notice(pg_cart_saved_offer(pg_cart_saved_page_path(), (string) $other['reference_code']));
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
 * Keeps the cart a script fills, one it has just started included.
 *
 * @return void
 */
function pg_cart_saved_after_write()
{
    if (pg_cart_saved_script_fills($_SERVER['SCRIPT_NAME'] ?? '')) {
        pg_cart_saved_remember(true);
    }
}
