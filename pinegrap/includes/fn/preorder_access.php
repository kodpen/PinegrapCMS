<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The access an order line sold on pre-order gives: the folder of the file
 * the product hands out, and its start page. It waits until the product is
 * out, and its days are counted from the day it opened, which the line keeps
 * in order_items.access_from.
 *
 * A line waits while it was sold on pre-order (order_items.preorder_date)
 * and has no access_from. The general job opens what has come out once an
 * hour, and saving a product opens that product's lines at once; both call
 * pg_preorder_files_open(), which claims each line in the database, so two
 * runs never open or tell twice. Every other line has no access_from: it was
 * open from the day of its order.
 *
 * Before the upgrade adds the column nothing waits, as before it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once __DIR__ . '/order_line_title.php';
require_once __DIR__ . '/order_access_paid.php';

/**
 * order_items.access_from of a line that waits for its order's payment. No
 * reader may take it for a day: pg_order_paid_access_waits_sql() asks for it.
 */
define('PG_ACCESS_WAITS_PAYMENT', '9999-12-31');

/**
 * The same for a line whose gift cards the store sent before the payment:
 * its access alone still waits, and the payment makes no card, also when one
 * was deleted since.
 */
define('PG_ACCESS_WAITS_PAYMENT_CARDS_SENT', '9999-12-30');

/**
 * The same for a line whose order an app connected by sign-in had paid: its
 * gift cards are not made by that call, and wait for a person of the store
 * (pg_order_paid_access_open()).
 */
define('PG_ACCESS_WAITS_PERSON', '9999-12-29');

/** Orders one batch opens at most. */
define('PG_PREORDER_OPEN_ORDERS', 200);

/** Seconds one pass opens files for: mail goes out at once on a site without the job. */
define('PG_PREORDER_OPEN_SECONDS', 10);

/**
 * Whether a line can keep the day its access opened.
 *
 * @return bool
 */
function pg_preorder_access_ready()
{
    return pg_product_preorder_ready() && pg_order_item_preorder_ready() && pg_schema_has('order_items', 'access_from');
}

/**
 * Whether the access of a line being placed waits.
 *
 * @param  string $stored pg_preorder_line_store()'s answer: the pre-order day
 *                        the line was sold with, '' for a line sold from stock
 * @return bool
 */
function pg_preorder_line_access_waits($stored)
{
    return ((string) $stored !== '') && pg_preorder_access_ready();
}

/**
 * The condition that a line waits for its order's payment, for a query on
 * order_items once the column is there. The one place that knows every day
 * of the mark.
 *
 * @param bool|null $cards_sent true or false for only the lines whose gift
 *                              cards the store sent, or did not, before the
 *                              payment; null for every line that waits
 * @return string
 */
function pg_order_paid_access_waits_sql($cards_sent = null)
{
    $days = array_merge(
        ($cards_sent === true) ? array() : array(PG_ACCESS_WAITS_PAYMENT, PG_ACCESS_WAITS_PERSON),
        ($cards_sent === false) ? array() : array(PG_ACCESS_WAITS_PAYMENT_CARDS_SENT));

    return "(IFNULL(order_items.access_from, '') IN ('" . implode("', '", $days) . "'))";
}

/**
 * The condition that leaves out the lines waiting for a payment, for the
 * WHERE of a query on order_items; empty before the upgrade.
 *
 * @return string
 */
function pg_order_paid_access_open_sql()
{
    return pg_order_paid_access_ready() ? " AND NOT " . pg_order_paid_access_waits_sql() : '';
}

/**
 * The condition that leaves out the lines whose access waits, for a pre-order
 * day or for the payment, for the WHERE of a query on order_items; empty
 * before the upgrade.
 *
 * @return string
 */
function pg_preorder_access_open_sql()
{
    return pg_preorder_access_ready()
        ? " AND ((order_items.preorder_date IS NULL) OR (order_items.access_from IS NOT NULL))" . pg_order_paid_access_open_sql()
        : pg_order_paid_access_open_sql();
}

/**
 * The day an order line's days of access are counted from. Pure.
 *
 * @param  array $line access_from (may be missing or NULL), order_date (Unix time)
 * @return string Y-m-d
 */
function pg_preorder_access_day(array $line)
{
    $from = pg_preorder_date_parse((string) ($line['access_from'] ?? ''));

    return (($from !== false) && ($from !== '')) ? $from : date('Y-m-d', (int) $line['order_date']);
}

/**
 * The moment an order line's access began, as an SQL expression over
 * order_items and orders: the order's own, or the day a pre-order or a
 * payment opened it. NULL while it waits for the payment: that mark is past
 * what UNIX_TIMESTAMP() knows, where some servers answer 0, the order's day.
 *
 * @return string
 */
function pg_preorder_access_at_sql()
{
    return pg_preorder_access_ready()
        ? "CASE
            WHEN order_items.access_from IS NULL THEN orders.order_date
            WHEN " . pg_order_paid_access_waits_sql() . " THEN NULL
            ELSE GREATEST(orders.order_date, UNIX_TIMESTAMP(order_items.access_from)) END"
        : 'orders.order_date';
}

/**
 * What pg_preorder_access_from() reads of an order line joined with its
 * product, for a SELECT, with a comma in front.
 *
 * @return string
 */
function pg_preorder_access_select_sql()
{
    return ", (IFNULL(products.grant_private_access, 0) = 1) AND (IFNULL(products.private_folder, 0) > 0) AS gives_access"
        . (pg_preorder_access_ready()
            ? ", order_items.access_from, ((order_items.preorder_date IS NOT NULL) AND (order_items.access_from IS NULL)) OR " . pg_order_paid_access_waits_sql() . " AS access_waits"
            : ", NULL AS access_from, 0 AS access_waits");
}

/**
 * The first day of the access an order line gives, or null: the line gives
 * none, waits for its pre-order day or its payment, or its order is not
 * completed. Pure but for the site's time zone.
 *
 * @param  array $line  pg_preorder_access_select_sql()'s fields
 * @param  array $order status, order_date
 * @return string|null Y-m-d
 */
function pg_preorder_access_from(array $line, array $order)
{
    if (empty($line['gives_access']) || !empty($line['access_waits'])
        || !in_array((string) $order['status'], array('complete', 'exported'), true)) {
        return null;
    }

    return pg_preorder_access_day(array('access_from' => $line['access_from'], 'order_date' => $order['order_date']));
}

/**
 * The query of the orders with a line whose product is out while its access
 * still waits. It starts at the products that give access, few in any shop,
 * and reads the order lines by their product_id index.
 *
 * @param  string $today      Y-m-d in the site's time zone
 * @param  int    $product_id one product, 0 for all
 * @param  int    $after      the last order id read before, 0 for none
 * @param  string $active     pg_order_item_active_sql()
 * @return string
 */
function pg_preorder_open_orders_sql($today, $product_id, $after, $active)
{
    return "SELECT DISTINCT order_items.order_id
        FROM products
        STRAIGHT_JOIN order_items ON order_items.product_id = products.id
        STRAIGHT_JOIN orders FORCE INDEX (PRIMARY) ON orders.id = order_items.order_id
        WHERE (products.grant_private_access = '1')"
        . (($product_id > 0) ? " AND (products.id = '" . (int) $product_id . "')" : '') . "
            AND ((products.private_folder > 0) OR (products.send_to_page > 0))
            AND NOT ((products.preorder = 1)
                AND (IFNULL(products.preorder_date, '1970-01-01') > '" . e($today) . "')
                AND NOT ((products.inventory = 1) AND (" . pg_stock_web_sql('products', 'public') . " > 0)))
            AND (order_items.preorder_date IS NOT NULL)
            AND (order_items.access_from IS NULL)
            AND (order_items.order_id > '" . (int) $after . "')
            AND (orders.status IN ('complete', 'exported'))" . $active . "
        ORDER BY order_items.order_id ASC
        LIMIT " . PG_PREORDER_OPEN_ORDERS;
}

/**
 * Opens the access of lines sold on pre-order whose product is out, and
 * tells each buyer once per order. One batch of orders, stopped when its
 * time is up: the general job goes on from there, the product screen leaves
 * the rest to the job.
 *
 * @param  int $product_id one product, 0 for all
 * @param  int $after      the last order id of the batch before
 * @return int the last order id read, 0 when nothing is left
 */
function pg_preorder_files_open($product_id = 0, $after = 0)
{
    if (!pg_preorder_access_ready()) {
        return 0;
    }

    $started = time();

    $today = pg_preorder_today();

    pg_preorder_access_none_close($product_id, $today);

    // Most shops sell no file: the order lines are not read at all then.
    if (((int) $product_id === 0) && !db_value(
        "SELECT 1 FROM products
        WHERE (grant_private_access = '1') AND ((private_folder > 0) OR (send_to_page > 0))
        LIMIT 1")) {
        return 0;
    }

    $ids = db_values(pg_preorder_open_orders_sql($today, (int) $product_id, (int) $after, pg_order_item_active_sql()));
    $ids = is_array($ids) ? $ids : array();

    foreach ($ids as $order_id) {
        pg_preorder_order_open((int) $order_id, $today);

        if ((time() - $started) >= PG_PREORDER_OPEN_SECONDS) {
            return (int) $order_id;
        }
    }

    return (count($ids) >= PG_PREORDER_OPEN_ORDERS) ? (int) end($ids) : 0;
}

/**
 * A product that gives no access; a column that is not set counts as no.
 *
 * @return string
 */
function pg_preorder_access_none_sql()
{
    return '((IFNULL(products.grant_private_access, 0) <> 1) OR ((IFNULL(products.private_folder, 0) = 0) AND (IFNULL(products.send_to_page, 0) = 0)))';
}

/**
 * Lines sold on pre-order of a product that is out and gives no access are
 * done: a folder the shop adds to the product later is for the buyers from
 * then on. Without a product, those that came out in the last week, and the
 * sets that hold one of them: a set has no day of its own.
 *
 * @param  int    $product_id
 * @param  string $today
 * @return void
 */
function pg_preorder_access_none_close($product_id, $today)
{
    if ((int) $product_id > 0) {
        $products = array("(products.id = '" . (int) $product_id . "')");
    } else {
        $since = e(date('Y-m-d', strtotime('-7 day', strtotime($today))));
        $products = array("(products.preorder_date >= '" . $since . "')");
        $sets = pg_bundles_ready() ? db_values(
            "SELECT DISTINCT product_bundle_items.bundle_id
            FROM product_bundle_items
            INNER JOIN products AS part ON part.id = product_bundle_items.product_id
            WHERE part.preorder_date >= '" . $since . "'") : array();

        if (is_array($sets) && ($sets !== array())) {
            $products[] = '(products.id IN (' . implode(', ', array_map('intval', $sets)) . '))';
        }
    }

    foreach ($products as $which) {
        db("UPDATE products
            STRAIGHT_JOIN order_items ON order_items.product_id = products.id
            SET order_items.access_from = '" . e($today) . "'
            WHERE " . $which . "
                AND " . pg_preorder_access_none_sql() . "
                AND (order_items.access_from IS NULL)
                AND NOT " . pg_preorder_line_waits_sql($today) . "
                AND (order_items.preorder_date IS NOT NULL)");
    }
}

/**
 * Opens what is out of one order, in one transaction, then sends its mail;
 * for an order without an account the staff are told, as at its completion.
 * Inside an open transaction nothing is done: opening needs its own, and the
 * general job opens the lines within the hour.
 *
 * @param  int    $order_id
 * @param  string $today
 * @return int the lines opened
 */
function pg_preorder_order_open($order_id, $today)
{
    $busy = function_exists('erp_tx_depth') && (erp_tx_depth() > 0);
    $order = $busy ? null : db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || empty($order['id'])) {
        return 0;
    }

    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.quantity,
            " . pg_order_line_title_sql() . " AS name,
            products.grant_private_access,
            products.private_folder,
            products.private_days,
            products.send_to_page,
            ((order_items.recurring_profile_id <> '')
                AND (order_items.recurring_profile_enabled = '0')
                AND (products.recurring_profile_disabled_perform_actions = '1')
                AND (products.recurring_profile_disabled_revoke_private_access = '1')) AS profile_ended
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (products.grant_private_access = '1')
            AND (order_items.preorder_date IS NOT NULL)
            AND (order_items.access_from IS NULL)
            AND NOT " . pg_preorder_line_waits_sql($today) . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    // What a return gave back before the day is not opened, nor what ended
    // with its subscription.
    $lines = pg_order_folder_access_held(is_array($lines) ? $lines : array(), pg_credit_points_order_refunded($order_id)['returned']);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');

    $ends = pg_subscription_folder_access_line_ends($lines, $order_id);
    $user_id = pg_order_rights_user_id($order);
    $opened = array();
    $claimed = 0;
    $given = array();

    mysqli_begin_transaction(db::$con);

    try {
        foreach ($lines as $line) {
            // The claim: of two runs only one changes the row, and an order
            // cancelled meanwhile opens nothing.
            db_q(
                "UPDATE order_items
                INNER JOIN orders ON orders.id = order_items.order_id
                SET order_items.access_from = ?
                WHERE (order_items.id = ?) AND (order_items.access_from IS NULL) AND (orders.status IN ('complete', 'exported'))",
                array($today, (string) $line['order_item_id']));

            if (mysqli_affected_rows(db::$con) !== 1) {
                continue;
            }

            $claimed++;

            if (((int) $line['quantity'] <= 0) || !empty($line['profile_ended']) || (($ends[(int) $line['order_item_id']] ?? $today) < $today)) {
                continue;
            }

            pg_order_complete_line_folder_access($line, $user_id);

            // Its subscription skips a delivery: open to the day left out.
            if (isset($ends[(int) $line['order_item_id']])) {
                pg_order_folder_access_profile_ended($user_id, (int) $line['private_folder'], $order_id);
            }

            $given[] = (int) $line['order_item_id'];

            if ((int) $line['private_folder'] > 0) {
                $opened[] = $line;
            }
        }

        // A counter sale's lines go to the account its buyer has today.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_given.php');
        pg_order_rights_given_record($order, $user_id, $given);

        mysqli_commit(db::$con);
    } catch (Throwable $error) {
        mysqli_rollback(db::$con);

        throw $error;
    }

    if ($opened !== array()) {
        if ($user_id > 0) {
            pg_preorder_open_mail($order, $opened, $user_id);
        } else {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
            pg_order_access_notify($order_id, pg_order_log_number($order));
        }
    }

    return $claimed;
}

/**
 * Opens what is out by now of an order, or of an account's orders, when the
 * buyer looks at it: the day begins at midnight, the job comes within the
 * hour, and a site may have no job.
 *
 * @param  string $where condition on orders
 * @param  string $today
 * @return void
 */
function pg_preorder_visit_open($where, $today)
{
    if (!pg_preorder_access_ready()) {
        return;
    }

    $ids = db_values(
        "SELECT DISTINCT orders.id
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE " . $where . "
            AND (orders.status IN ('complete', 'exported'))
            AND (products.grant_private_access = '1')
            AND (order_items.preorder_date IS NOT NULL)
            AND (order_items.access_from IS NULL)
            AND NOT " . pg_preorder_line_waits_sql($today) . pg_order_item_active_sql());

    foreach (is_array($ids) ? $ids : array() as $order_id) {
        pg_preorder_order_open((int) $order_id, $today);
    }
}

/**
 * The mail "your pre-order is out" of one order, in the order's language:
 * each file with its link and its last day, at the address the customer has
 * now (pg_order_mail_address()). Whatever goes wrong here leaves the access
 * open.
 *
 * @param  array $order   orders row
 * @param  array $lines   the lines opened: name, private_folder, send_to_page
 * @param  int   $user_id the account that holds the access
 * @return bool sent or queued
 */
function pg_preorder_open_mail(array $order, array $lines, $user_id)
{
    try {
        // The day may be months after the order: the customer's address of today.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
        $to = pg_order_mail_address((int) $order['id']);

        if ((strpos($to, '@') === false) || !defined('EMAIL_ADDRESS') || (EMAIL_ADDRESS === '')) {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

        $customer = trim(trim((string) ($order['billing_first_name'] ?? '')) . ' ' . trim((string) ($order['billing_last_name'] ?? '')));
        $from_name = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== ''))
            ? ORGANIZATION_NAME
            : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : 'Pinegrap');

        // Only the account an order was placed with opens its order page.
        $page = ((string) ($order['type'] ?? '') !== 'local') ? (string) get_page_type_url('view order') : '';

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');

        $mail = pg_order_mail_lang($order, function () use ($order, $lines, $user_id, $customer, $from_name, $page) {
            $order_url = ($page === '') ? '' : URL_SCHEME . HOSTNAME_SETTING . pg_confirm_address_path($page) . '?id=' . (int) $order['id'];
            $files = array();

            foreach ($lines as $line) {
                $until = db_value(
                    "SELECT expiration_date
                    FROM aclfolder
                    WHERE (aclfolder_user = '" . (int) $user_id . "') AND (aclfolder_folder = '" . (int) $line['private_folder'] . "')");
                $row = pg_order_access_bought_rows(array(array('name' => (string) pg_tr_data_text((string) $line['name']), 'expiration_date' => $until)), pg_preorder_today());
                $page_name = pg_live_page_name($line['send_to_page']);

                // Two lines of one product are one file.
                $files[(int) $line['private_folder'] . '|' . $line['name']] = array(
                    'name'  => $row[0]['name'],
                    'until' => pg_order_access_bought_until($row[0]),
                    'url'   => ($page_name !== '') ? URL_SCHEME . HOSTNAME_SETTING . pg_confirm_address_path(PATH . encode_url_path($page_name)) : $order_url,
                );
            }

            $order_number = pg_order_log_number($order);

            return array(
                'subject' => lang(array('string' => 'Your pre-order is out: order #{var:1}', 'vars' => array($order_number))),
                'body'    => pg_preorder_open_mail_body(array(
                    'customer'     => $customer,
                    'order_number' => $order_number,
                    'files'        => array_values($files),
                    'from_name'    => $from_name,
                )),
            );
        });

        pg_order_mail_to_contact_log($order, $to, $mail['subject']);

        return (bool) email(array(
            'to'                 => $to,
            'to_name'            => $customer,
            'from_name'          => $from_name,
            'from_email_address' => EMAIL_ADDRESS,
            'subject'            => $mail['subject'],
            'format'             => 'html',
            'body'               => $mail['body'],
            'type'               => 'system',
            'source'             => 'order:' . (int) $order['id'],
            'queue'              => true,
        ));
    } catch (Throwable $error) {
        if (function_exists('pg_error_write') && function_exists('pg_error_entry')) {
            pg_error_write(pg_error_entry(
                'error',
                get_class($error),
                'Pre-order mail for order ' . (int) $order['id'] . ': ' . $error->getMessage(),
                $error->getFile(),
                $error->getLine(),
                pg_error_trace_short($error->getTrace())));
        }

        return false;
    }
}

/**
 * The mail's HTML. Pure but for lang().
 *
 * @param  array $data customer, order_number, files (rows: name, until, url),
 *                     from_name
 * @return string HTML
 */
function pg_preorder_open_mail_body(array $data)
{
    $customer = (string) ($data['customer'] ?? '');
    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };
    $files = '';

    foreach ((array) $data['files'] as $file) {
        $name = h((string) $file['name']);
        $files .= $paragraph((((string) $file['url'] !== '')
            ? '<a href="' . h($file['url']) . '" style="color:#0b57d0;">' . $name . '</a>'
            : '<strong>' . $name . '</strong>') . '<br>' . h((string) $file['until']));
    }

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h(lang('Your pre-order is out')) . '</h2>'
        . $paragraph(h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',')
        . $paragraph(h(lang(array(
            'string' => 'What you ordered in advance with order #{var:1} is open now. Sign in to your account to use it.',
            'vars'   => array((string) ($data['order_number'] ?? ''))))))
        . $files
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h((string) ($data['from_name'] ?? '')) . '</p>'
        . '</div></body></html>';
}

/**
 * When a waiting access opens, in words: the day the product's running
 * pre-order names, which follows a day that was moved; for a set, the day of
 * the products inside it. A set that cannot be bought any more names no day
 * (pg_preorder_parts_date_sql()): the line sold before asks its own. Plain text.
 *
 * @param  array  $product inventory, inventory_quantity and the columns of
 *                         pg_preorder_select_sql(), and the line's id as
 *                         order_item_id
 * @param  string $today
 * @return string
 */
function pg_preorder_opens_text($product, $today)
{
    $date = pg_preorder_active_date($product, $today);

    if (($date === '') && !empty($product['preorder_set']) && !empty($product['order_item_id'])) {
        $date = pg_preorder_line_waits_for((int) $product['order_item_id'], $today);
    }

    return ($date !== '')
        ? (string) lang(array('string' => 'Opens on {var:1}', 'vars' => array(pg_preorder_date_text($date))))
        : (string) lang('Opens when it is released');
}

/**
 * What stands in place of a product's own receipt message ("Download now")
 * while its access waits. The receipt e-mail is drawn before the order's
 * lines are completed, so there the product's running pre-order decides. A
 * cancelled order says that it was cancelled, nothing else.
 *
 * @param  int $order_id
 * @return array product id => HTML
 */
function pg_preorder_receipt_messages($order_id)
{
    if (!pg_preorder_access_ready()) {
        return array();
    }

    $today = pg_preorder_today();
    $placing = pg_order_receipt_audience() !== 'screen';

    if (!$placing) {
        pg_preorder_visit_open("(orders.id = '" . (int) $order_id . "')", $today);
    }

    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.quantity,
            order_items.product_id,
            order_items.preorder_date AS sold_date,
            order_items.access_from,
            " . pg_order_line_title_sql() . " AS name,
            products.inventory,
            " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity" . pg_preorder_select_sql('products', true) . "
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (orders.status <> 'cancelled')
            AND (products.grant_private_access = '1')
            AND ((products.private_folder > 0) OR (products.send_to_page > 0))" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    $lines = is_array($lines) ? $lines : array();
    $returned = ($lines !== array()) ? pg_credit_points_order_refunded($order_id)['returned'] : array();
    $texts = array();

    foreach (pg_order_folder_access_held($lines, $returned) as $line) {
        $sold = ($line['sold_date'] !== null) ? ($line['access_from'] === null) : ($placing && (pg_preorder_active_date($line, $today) !== ''));

        // Returned before its day: neither the sentence nor the product's own.
        if ($sold && ((int) $line['quantity'] <= 0)) {
            $texts += array((int) $line['product_id'] => '');
        } elseif ($sold) {
            $texts[(int) $line['product_id']] = '<p>' . h((string) pg_tr_data_text((string) $line['name'])) . ': ' . h(pg_preorder_opens_text($line, $today)) . '</p>';
        }
    }

    return $texts;
}

/**
 * The account page's rows of what an account bought on pre-order and cannot
 * open yet, in the shape of pg_order_access_bought_rows() with the sentence
 * in 'opens' and the folder it opens.
 *
 * @param  int    $user_id
 * @param  string $today
 * @return array rows: name, until, ended, opens, folder
 */
function pg_preorder_bought_rows($user_id, $today)
{
    if (!pg_preorder_access_ready()) {
        return array();
    }

    $rows = db_items(
        "SELECT
            orders.id AS order_id,
            order_items.id AS order_item_id,
            order_items.quantity,
            products.id,
            products.private_folder,
            " . pg_order_line_title_sql() . " AS name,
            products.inventory,
            " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity" . pg_preorder_select_sql('products', true) . "
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            " . pg_order_rights_orders_sql($user_id) . "
            AND (orders.status IN ('complete', 'exported'))
            AND (products.grant_private_access = '1')
            AND (products.private_folder > 0)
            AND (order_items.preorder_date IS NOT NULL)
            AND (order_items.access_from IS NULL)" . pg_order_item_active_sql() . "
        ORDER BY name ASC, products.id ASC");

    $list = array();
    $returned = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        $order_id = (int) $row['order_id'];

        if (!isset($returned[$order_id])) {
            $returned[$order_id] = pg_credit_points_order_refunded($order_id)['returned'];
        }

        // One row for a product, and none for what was returned before its day.
        if (isset($list[(int) $row['id']]) || (pg_order_folder_access_held(array($row), $returned[$order_id])[0]['quantity'] <= 0)) {
            continue;
        }

        $list[(int) $row['id']] = array('name' => (string) $row['name'], 'until' => '', 'ended' => false, 'opens' => pg_preorder_opens_text($row, $today), 'folder' => (int) $row['private_folder']);
    }

    return array_values($list);
}
