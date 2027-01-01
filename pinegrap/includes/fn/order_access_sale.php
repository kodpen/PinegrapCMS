<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The way from a page only its buyers may open to the product that opens it
 * and back: what the refusal and the sign-in page say, what a quantity of
 * such a product gives, and the page an order's buyer came for.
 *
 * Loaded where it is needed (require_once), not by functions.php. A file's
 * refusal (includes/file_access_ended.php) loads it without functions.php,
 * so pg_order_access_sales() uses nothing beyond the modules named there but
 * for the price, which it leaves out then.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_web.php');

/**
 * The products on sale that open a private folder: switched on, in stock
 * where their stock is counted, with a product page the visitor can open. The
 * three cheapest, so that a month does not hide the year. A folder opens with
 * the access to one above it.
 *
 * @param int $folder_id
 * @return array rows: name, price (plain text, '' where a file is refused
 *               without the shop's modules), url
 */
function pg_order_access_sales($folder_id)
{
    $folders = pg_order_access_folder_and_above($folder_id);

    if (($folders === array()) || !defined('ECOMMERCE') || !ECOMMERCE) {
        return array();
    }

    // The public's stock: who is refused is no manager, and a visitor's own
    // places are read from a function of the shop's modules.
    $products = db_items(
        "SELECT id, name, short_description, address_name, price, selection_type
        FROM products
        WHERE
            (enabled = '1')
            AND (grant_private_access = '1')
            AND (private_folder IN (" . implode(', ', $folders) . "))
            AND (address_name <> '')
            AND ((inventory <> '1') OR (" . pg_stock_web_sql('products', 'public') . " > 0) OR (backorder = '1'))
        ORDER BY price ASC, id ASC
        LIMIT 3");

    $page = (is_array($products) && ($products !== array())) ? (string) pg_sw_catalog_detail_page_name() : '';

    if ($page === '') {
        return array();
    }

    $priced = function_exists('pg_product_price_output') && function_exists('get_discounted_product_prices');
    $discounted = $priced ? get_discounted_product_prices() : array();
    $sales = array();

    foreach ($products as $product) {
        $name = trim((string) $product['short_description']);
        $offer = $discounted[$product['id']] ?? null;

        $sales[] = array(
            'name' => (string) pg_tr_data_text(($name !== '') ? $name : (string) $product['name']),
            'price' => ($priced && ($product['selection_type'] !== 'donation'))
                ? pg_product_price_output($product['id'], $product['price'], $offer !== null, ($offer !== null) ? $offer : '', 'plain_text')
                : '',
            'url' => PATH . encode_url_path($page) . '/' . encode_url_path((string) $product['address_name']),
        );
    }

    return $sales;
}

/**
 * The links to those products, marked as ones a designed error page keeps
 * (pg_sw_error_message_html()). Pure but for lang().
 *
 * @param array $sales pg_order_access_sales()
 * @return string HTML, '' for none
 */
function pg_order_access_sales_html(array $sales)
{
    if ($sales === array()) {
        return '';
    }

    $links = array();

    foreach ($sales as $sale) {
        // The price carries the currency's symbol as stored (&#8378;): it is
        // decoded, so that the escaping below does not show its code.
        $price = html_entity_decode((string) $sale['price'], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $links[] = '<a class="pg-error-link" href="' . h($sale['url']) . '">'
            . h($sale['name'] . (($price !== '') ? ' · ' . $price : '')) . '</a>';
    }

    return lang(array('string' => 'Get access: {var:1}', 'vars' => array(implode(', ', $links))));
}

/**
 * What an account ordered that opens a private folder and is not open yet: a
 * pre-order before its day, or an order whose payment has not arrived. Its
 * buyer is not sent to buy it again. Page and file ask it alike; a file's
 * refusal loads the modules it needs (pg_file_access_sale_message()).
 *
 * @param int $folder_id
 * @param int $user_id
 * @return array rows: name, opens (plain text), one for each product
 */
function pg_order_access_ordered($folder_id, $user_id)
{
    $folders = pg_order_access_folder_and_above($folder_id);

    if (((int) $user_id <= 0) || ($folders === array()) || !defined('ECOMMERCE') || !ECOMMERCE) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

    $rows = array_merge(pg_order_paid_access_bought_rows($user_id), pg_preorder_bought_rows($user_id, pg_preorder_today()));

    return array_values(array_filter($rows, function ($row) use ($folders) {
        return in_array((int) $row['folder'], array_map('intval', $folders), true);
    }));
}

/**
 * The membership days an account ordered that wait for their payment.
 *
 * @param int $user_id
 * @return array rows of pg_order_access_ordered()
 */
function pg_order_access_membership_ordered($user_id)
{
    if (((int) $user_id <= 0) || !defined('ECOMMERCE') || !ECOMMERCE) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

    return array_values(array_filter(pg_order_paid_access_bought_rows($user_id), function ($row) {
        return !empty($row['membership']);
    }));
}

/**
 * That sentence for the page or file the account came for. Pure but
 * for lang().
 *
 * @param array $ordered pg_order_access_ordered()
 * @return string HTML, '' for none
 */
function pg_order_access_ordered_html(array $ordered)
{
    if ($ordered === array()) {
        return '';
    }

    $names = array_map(function ($row) {
        return h((string) pg_tr_data_text((string) $row['name'])) . ': ' . h((string) $row['opens']);
    }, $ordered);

    return h(lang('You have ordered this already, and it is not open yet.')) . ' ' . implode(', ', $names) . '.';
}

/**
 * What a signed-in visitor without access reads on a private page. Pure but
 * for lang().
 *
 * @param array $sales   pg_order_access_sales()
 * @param array $ordered pg_order_access_ordered()
 * @return string HTML
 */
function pg_order_access_refused_html(array $sales, array $ordered = array())
{
    if ($ordered !== array()) {
        return pg_order_access_ordered_html($ordered);
    }

    return ($sales !== array())
        ? h(lang('You need access to open this page.')) . ' ' . pg_order_access_sales_html($sales)
        : lang('You do not have access to view this page.');
}

/**
 * What the sign-in page says to a visitor a private page sent there. Pure
 * but for lang().
 *
 * @param array $sales pg_order_access_sales()
 * @return string HTML
 */
function pg_order_access_sign_in_html(array $sales)
{
    return ($sales !== array())
        ? h(lang('You need access to open this page. Sign in if you already have it.')) . ' ' . pg_order_access_sales_html($sales)
        : h(lang('Sign in to open this page.'));
}

/**
 * What the account page says to somebody who signed in from a private page
 * they have no access to. Pure but for lang().
 *
 * @param array $sales   pg_order_access_sales()
 * @param array $ordered pg_order_access_ordered()
 * @return string HTML
 */
function pg_order_access_came_for_html(array $sales, array $ordered = array())
{
    if ($ordered !== array()) {
        return pg_order_access_ordered_html($ordered);
    }

    return h(lang('The page you came for needs access.')) . ' ' . pg_order_access_sales_html($sales);
}

/**
 * Leaves that sentence for the sign-in page, once however often the page was
 * opened.
 *
 * @param int $folder_id the private page's folder
 * @return void
 */
function pg_order_access_sign_in_notice($folder_id)
{
    $form = new liveform('login');
    $notice = pg_order_access_sign_in_html(pg_order_access_sales($folder_id));

    if (!in_array($notice, (array) $form->get_notices(), true)) {
        $form->add_notice($notice);
    }
}

/**
 * The message about an access that ended, with the products on sale when it
 * names no way to buy again (the access was given by hand, or its product is
 * gone).
 *
 * @param string $message   pg_order_access_ended_message()
 * @param int    $folder_id
 * @return string HTML
 */
function pg_order_access_ended_way($message, $folder_id)
{
    if (strpos((string) $message, 'pg-error-link') !== false) {
        return (string) $message;
    }

    return rtrim($message . ' ' . pg_order_access_sales_html(pg_order_access_sales($folder_id)));
}

/**
 * What a signed-in visitor reads on a private page or file their access to
 * which has ended: the last day, then what they have ordered already and when
 * it opens, else the way to buy it again. Or that a delivery of their
 * subscription is skipped.
 *
 * @param int $folder_id
 * @param int $user_id
 * @return string HTML
 */
function pg_order_access_ended_told($folder_id, $user_id)
{
    // Closed by a skipped delivery of a subscription, which opens it again:
    // nothing to buy.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access_skip.php');
    $skipped = pg_subscription_folder_access_skip_told(pg_order_access_folder_and_above($folder_id), $user_id, pg_order_access_ended_until($folder_id, $user_id));

    if ($skipped !== '') {
        return $skipped;
    }

    $ordered = pg_order_access_ordered($folder_id, $user_id);

    return ($ordered !== array())
        ? pg_order_access_ended_html(pg_order_access_ended_until($folder_id, $user_id), '', '') . ' ' . pg_order_access_ordered_html($ordered)
        : pg_order_access_ended_way(pg_order_access_ended_message($folder_id, $user_id), $folder_id);
}

/**
 * Whether one piece of a product is all there is to buy: access without an
 * end, which one account holds once, and nothing else a second piece would
 * bring (goods sent, a gift card, membership days). A product whose own
 * minimum asks for more keeps it. Pure.
 *
 * @param array $product grant_private_access, private_folder, private_days,
 *                       shippable, gift_card, membership_renewal,
 *                       minimum_quantity
 * @return bool
 */
function pg_order_access_one_is_enough(array $product)
{
    return !empty($product['grant_private_access'])
        && ((int) ($product['private_folder'] ?? 0) > 0)
        && ((int) ($product['private_days'] ?? 0) <= 0)
        && empty($product['shippable'])
        && empty($product['gift_card'])
        && ((int) ($product['membership_renewal'] ?? 0) <= 0)
        && ((int) ($product['minimum_quantity'] ?? 0) <= 1);
}

/**
 * The condition of the same products, for a query on products. Pure.
 *
 * @return string
 */
function pg_order_access_one_is_enough_sql()
{
    return "((products.grant_private_access = '1') AND (products.private_folder > 0) AND (products.private_days = 0)"
        . " AND (products.shippable = '0') AND (products.gift_card = '0')"
        . " AND ((products.membership_renewal IS NULL) OR (products.membership_renewal = 0)) AND (products.minimum_quantity <= 1))";
}

/**
 * What the buyer reads when the quantity of such a product went back to one.
 * Pure but for lang().
 *
 * @param string $name plain text
 * @return string HTML
 */
function pg_order_access_one_is_enough_html($name)
{
    return h(lang(array('string' => '{var:1} opens for one account and has no end date, so one is enough. We have set its quantity to 1.', 'vars' => array($name))));
}

/**
 * What a cart's quantities of timed access give: a line of more than one
 * piece adds its days up for one account. The store API's cart answers these
 * rows; the pages print pg_order_access_quantity_html(). Pure.
 *
 * @param array $lines rows: short_description, name, quantity,
 *                     grant_private_access, private_folder, private_days,
 *                     membership_renewal
 * @return array rows: name, quantity, days (of one piece), kind ('access' or
 *               'membership')
 */
function pg_order_access_quantity_rows(array $lines)
{
    $rows = array();

    foreach ($lines as $line) {
        $quantity = (int) $line['quantity'];
        $name = trim((string) ($line['short_description'] ?? ''));

        if ($quantity < 2) {
            continue;
        }

        $access = (pg_order_access_folders(array($line)) !== array()) ? (int) ($line['private_days'] ?? 0) : 0;

        foreach (array('access' => $access, 'membership' => (int) ($line['membership_renewal'] ?? 0)) as $kind => $days) {
            if ($days > 0) {
                $rows[] = array(
                    'name' => ($name !== '') ? $name : (string) ($line['name'] ?? ''),
                    'quantity' => $quantity,
                    'days' => $days,
                    'kind' => $kind,
                );
            }
        }
    }

    return $rows;
}

/**
 * One of those rows as a sentence, plain text. Pure but for lang() and the
 * site's number format.
 *
 * @param array $row pg_order_access_quantity_rows() item
 * @return string
 */
function pg_order_access_quantity_text(array $row)
{
    $vars = array(pg_tr_data_text($row['name']), pg_format_number($row['quantity'], 0), pg_format_number($row['days'], 0));

    return ($row['kind'] === 'membership')
        ? lang(array('string' => '{var:1}: {var:2} × {var:3} days of membership for one account', 'vars' => $vars))
        : lang(array('string' => '{var:1}: {var:2} × {var:3} days for one account', 'vars' => $vars));
}

/**
 * Those rows as an alert of the cart and the checkout. Printed directly, as
 * pg_order_access_checkout_line() is. Pure but for lang() and the site's
 * number format.
 *
 * @param array $rows pg_order_access_quantity_rows()
 * @return string HTML, '' for none
 */
function pg_order_access_quantity_html(array $rows)
{
    if ($rows === array()) {
        return '';
    }

    $lines = array();

    foreach ($rows as $row) {
        $lines[] = '<div>' . h(pg_order_access_quantity_text($row)) . '</div>';
    }

    return '<div class="alert alert-info pg-order-access-quantity" role="status">' /* @pg-site-output */
        . implode('', $lines) . '</div>';
}

/**
 * The cart's lines of more than one piece that give timed access or
 * membership days, as pg_order_access_quantity_rows() takes them.
 *
 * @param int $order_id the cart's order
 * @return array rows, each with the line's id
 */
function pg_order_access_quantity_lines($order_id)
{
    if ((int) $order_id <= 0) {
        return array();
    }

    $lines = db_items(
        "SELECT
            order_items.id,
            order_items.quantity,
            products.name,
            " . pg_order_line_title_sql() . " AS short_description,
            products.grant_private_access,
            products.private_folder,
            products.private_days,
            products.membership_renewal
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (order_items.quantity > 1)
            AND ((products.private_days > 0) OR (products.membership_renewal > 0))" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    return is_array($lines) ? $lines : array();
}

/**
 * The alert for a cart.
 *
 * @param int $order_id the cart's order
 * @return string HTML, '' for none
 */
function pg_order_access_quantity_line($order_id)
{
    return pg_order_access_quantity_html(pg_order_access_quantity_rows(pg_order_access_quantity_lines($order_id)));
}

/**
 * The page the buyer of an order was refused at before the order opened it,
 * '' for none: only for the visit that placed the order, only when the order
 * sold what the page asked for, and only while the visitor may open it.
 *
 * @param int $order_id
 * @return string address
 */
function pg_order_access_way_back($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');

    $order_id = (int) $order_id;
    $refused = pg_sign_in_refused_notes();

    if (($order_id <= 0) || ($refused === array()) || ((int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0) !== $order_id)) {
        return '';
    }

    $lines = pg_order_access_cart_lines($order_id);

    if ($lines === array()) {
        return '';
    }

    $sold = pg_order_access_folders($lines);
    $membership = pg_order_access_membership_units($lines) > 0;

    foreach (array_reverse($refused, true) as $url => $note) {
        $folder_id = (int) ($note['folder'] ?? 0);

        if ($folder_id <= 0) {
            continue;
        }

        $opened = (array_intersect(pg_order_access_folder_and_above($folder_id), $sold) !== array())
            || ($membership && (get_access_control_type($folder_id) === 'membership'));

        if ($opened && check_view_access($folder_id)) {
            return pg_local_return_address((string) $url);
        }
    }

    return '';
}

/**
 * The link to that page. Pure but for lang().
 *
 * @param string $url
 * @return string HTML, '' for no page
 */
function pg_order_access_way_back_html($url)
{
    return ((string) $url === '')
        ? ''
        : '<a class="pg-order-access-return" href="' . h($url) . '">' . h(lang('Open the page you came for')) . '</a>';
}
