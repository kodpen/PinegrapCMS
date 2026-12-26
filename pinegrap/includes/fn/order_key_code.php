<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one-use key code of an order that is cancelled or restored: a
 * cancellation frees the code, a restore uses it again. The order names its
 * code in orders.key_code; an order placed before that column names none and
 * frees none. Loaded by its callers.
 *
 * A code an order spent carries that order's order_date as its timestamp
 * (pg_order_complete_key_code()), while whoever edits a key code writes the
 * time of the edit. That tells a spent code from one switched off by hand,
 * which stays off.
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
 * Whether orders have the key_code column (2026.11.0).
 *
 * @return bool
 */
function pg_order_key_code_ready()
{
    return pg_schema_has('orders', 'key_code');
}

/**
 * Frees or takes the one-use key code of an order that got something from it.
 * Runs under the order's cancel lock. Each write lands only on the state it
 * was decided on, so a checkout using the code at the same moment is not
 * written over.
 *
 * 'free': the code can be used again, unless its last day has passed, it was
 * switched off or saved by somebody since the order, or another placed order
 * has it. 'take': the code is used up again; one that is off already stays
 * as it is.
 *
 * @param int        $order_id
 * @param string     $move    free or take
 * @param int|string $user_id who cancels or restores, 0 for nobody
 * @return string the code that was freed or taken, '' when nothing changed
 */
function pg_order_key_code_move($order_id, $move, $user_id)
{
    $order_id = (int) $order_id;
    $held = pg_order_key_code_held($order_id);

    if ($held === null) {
        return '';
    }

    $set = "UPDATE key_codes SET enabled = '%d', user = '" . (int) $user_id . "', timestamp = %s WHERE id = '" . (int) $held['id'] . "' AND single_use = '1' AND ";

    if ($move === 'take') {
        db(sprintf($set, 0, "'" . (int) $held['order_date'] . "'") . "enabled = '1'");
    } elseif (pg_order_key_code_spent($held) && (pg_order_key_code_holder($order_id, $held) === null)) {
        db(sprintf($set, 1, 'UNIX_TIMESTAMP()') . "enabled = '0' AND timestamp = '" . (int) $held['timestamp'] . "' AND (expiration_date = '0000-00-00' OR expiration_date >= CURRENT_DATE())");
    } else {
        return '';
    }

    return (mysqli_affected_rows(db::$con) > 0) ? (string) $held['code'] : '';
}

/**
 * The one-use key code an order names, when the order got something from it.
 *
 * @param int $order_id
 * @return array|null id, code, offer_code, timestamp, and the order's
 *                    order_date; null for none, a deleted code or one for
 *                    many uses
 */
function pg_order_key_code_held($order_id)
{
    if (!pg_order_key_code_ready()) {
        return null;
    }

    $order = db_item("SELECT key_code, order_date FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!$order || ((string) $order['key_code'] === '')) {
        return null;
    }

    $result = db_q(
        "SELECT id, code, offer_code, timestamp FROM key_codes WHERE code = ? AND single_use = '1' LIMIT 1",
        array((string) $order['key_code'])) or output_error('Query failed.');

    $held = mysqli_fetch_assoc($result);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_offer_code.php');

    return ($held && pg_order_key_code_gave($order_id, $held)) ? $held + array('order_date' => $order['order_date']) : null;
}

/**
 * Whether a key code was last written by the order that spent it, and not by
 * a person since.
 *
 * @param array $held pg_order_key_code_held()
 * @return bool
 */
function pg_order_key_code_spent(array $held)
{
    $result = db_q(
        "SELECT id FROM orders WHERE order_date = ? AND key_code = ? LIMIT 1",
        array((int) $held['timestamp'], (string) $held['code'])) or output_error('Query failed.');

    return (bool) mysqli_fetch_assoc($result);
}

/**
 * The latest other placed order that got something from the same key code.
 *
 * @param int   $order_id
 * @param array $held pg_order_key_code_held()
 * @return array|null id, order_number
 */
function pg_order_key_code_holder($order_id, array $held)
{
    $result = db_q(
        "SELECT id, order_number
        FROM orders
        WHERE key_code = ? AND status IN ('complete', 'exported') AND id <> ?
        ORDER BY id DESC",
        array((string) $held['code'], (int) $order_id)) or output_error('Query failed.');

    while ($order = mysqli_fetch_assoc($result)) {
        if (pg_order_key_code_gave($order['id'], $held)) {
            return $order;
        }
    }

    return null;
}

/**
 * What staff read after a restore whose one-use key code another order used
 * meanwhile.
 *
 * @param int $order_id the restored order
 * @return string plain text, '' when the order has its code itself or no
 *                other order has it
 */
function pg_order_key_code_elsewhere_text($order_id)
{
    $held = pg_order_key_code_held($order_id);
    $own = ($held !== null) && ((int) $held['timestamp'] === (int) $held['order_date']);
    $holder = (($held !== null) && !$own) ? pg_order_key_code_holder($order_id, $held) : null;

    if ($holder === null) {
        return '';
    }

    return lang(array(
        'string' => 'The one-use key code {var:1} was used by order #{var:2} meanwhile, so it stays with that order.',
        'vars'   => array((string) $held['code'], (string) $holder['order_number'])));
}
