<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The header's cart figures, drawn after the cart under them. The cart and
 * the express order bring the lines' prices up to date while they are drawn;
 * a header drawn before them read the prices from before a change. The
 * classic cart region (<cart></cart>) leaves a placeholder that is filled
 * once the System Regions are drawn, and the Cart Link widgets wait for the
 * page's other widgets.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * Puts a placeholder where the cart region tags stand. Its key is random, so
 * no text of a visitor or an editor can stand for one. Pure but for the key.
 *
 * @param string $content
 * @return array array(content, placeholder), the placeholder '' when the content has no tag
 */
function pg_cart_region_hold($content)
{
    $content = (string) $content;

    if (stripos($content, '<cart></cart>') === false) {
        return array($content, '');
    }

    $placeholder = '<!--pg-cart-region:' . bin2hex(random_bytes(8)) . '-->';

    return array(str_ireplace('<cart></cart>', $placeholder, $content), $placeholder);
}

/**
 * The classic cart region: the number of items and their subtotal, linked to
 * the cart or express order page visited last; an empty block with its class
 * for a visitor without a cart, who costs no query.
 *
 * @return string
 */
function pg_cart_region_html()
{
    $order_id = $_SESSION['ecommerce']['order_id'] ?? null;
    $number_of_items = 0;

    if (isset($order_id)) {
        // The lines saved for later are not in the cart.
        $result = db_q("SELECT SUM(quantity) FROM order_items WHERE order_id = ?" . pg_order_item_active_sql(), array((string) $order_id)) or output_error('Query failed.');
        $row = mysqli_fetch_row($result);
        $number_of_items = $row[0];
    }

    if ($number_of_items <= 0) {
        return '<div class="software_cart_region empty"></div>';
    }

    // The shopping cart page visited last, else the express order page.
    $cart_page_id = $_SESSION['ecommerce']['shopping_cart_page_id'] ?? ($_SESSION['ecommerce']['express_order_page_id'] ?? 0);
    $output_link_start = '';
    $output_link_end = '';

    if ($cart_page_id != 0) {
        // Read again: the page may be gone since.
        $cart_page_name = get_page_name($cart_page_id);

        if ($cart_page_name != '') {
            $output_link_start = '<a class="cart-url" href="' . OUTPUT_PATH . h(encode_url_path($cart_page_name)) . '">';
            $output_link_end = ' <span style="font-size: 120%" class="arrows">&raquo;</span></a>';
        }
    }

    $item_label = lang(array('string' => 'Item{suffix:1}', 'suffix' => ($number_of_items > 1) ? 's' : ''));

    // A cart in a market keeps its amounts in the market's currency: the
    // subtotal is printed as it is, never converted a second time.
    $display = pg_order_display_begin((int) $order_id);

    $html =
        '<div class="software_cart_region full">
            ' . $output_link_start . '
                <span class="cart-number-of-items">' . pg_format_number($number_of_items, 0) . '</span>
                <span class="items"> ' . $item_label . '&nbsp;</span>
                <span class="cart-subtotal-prices">' . prepare_price_for_output(get_order_subtotal(), FALSE, $discounted_price = '', 'html') . '</span>
            ' . $output_link_end . '
        </div>';

    pg_order_display_end($display);

    return $html;
}

/**
 * Takes the markers of the given widgets out of a page's content, so the
 * widget pass goes by them. A marker's placement settings stay where they
 * are, in front of the held marker. Pure but for the key.
 *
 * @param string $html
 * @param int[]  $ids the widgets to hold
 * @return array array(html, held), held being placeholder => marker for strtr()
 */
function pg_cart_link_hold($html, array $ids)
{
    $html = (string) $html;
    $held = array();
    $key = bin2hex(random_bytes(8));

    foreach (array_unique(array_map('intval', $ids)) as $id) {
        $marker = '<!--pg-system-widget:' . $id . '-->';

        if (strpos($html, $marker) !== false) {
            $held['<!--pg-cart-link:' . $key . '.' . $id . '-->'] = $marker;
        }
    }

    return array($held ? strtr($html, array_flip($held)) : $html, $held);
}

/**
 * The Cart Link widgets whose markers the content carries.
 *
 * @param string $html
 * @return int[]
 */
function pg_cart_link_ids($html)
{
    if (!preg_match_all('/<!--pg-system-widget:(\d+)-->/', (string) $html, $matches)) {
        return array();
    }

    $ids = array();
    $rows = db_items("SELECT id, system_region_config FROM shared_components
        WHERE id IN (" . implode(',', array_unique(array_map('intval', $matches[1]))) . ")
        AND system_region_config LIKE '%cart\\_link%'");

    foreach ((array) $rows as $row) {
        $config = json_decode((string) $row['system_region_config'], true);

        if (is_array($config) && (($config['regionType'] ?? '') === 'cart_link')) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * Whether one of the content's System Regions draws the classic shopping
 * cart or express order. An unnamed region is the page's own; a named page
 * asks its right to view (pg_region_page_shown()).
 *
 * @param string $html
 * @param string $page_type the drawn page's type
 * @return bool
 */
function pg_cart_region_page_drawn($html, $page_type)
{
    $cart_types = array('shopping cart', 'express order');

    if (!preg_match_all('/<system>(.*?)<\/system>/i', (string) $html, $matches)) {
        return false;
    }

    $names = array();

    foreach (array_unique($matches[1]) as $name) {
        $name = strip_tags($name);

        if ($name !== '') {
            $names[] = "'" . e($name) . "'";
        } elseif (in_array((string) $page_type, $cart_types, true)) {
            return true;
        }
    }

    if (!$names) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

    foreach ((array) db_items("SELECT page_id, page_folder FROM page WHERE page_name IN (" . implode(',', $names) . ") AND page_type IN ('" . implode("','", $cart_types) . "')") as $row) {
        if (pg_region_page_shown($row['page_id'], $row['page_folder'])) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the request's address carries the link of a saved cart (?r=).
 *
 * @return bool
 */
function pg_cart_link_in_address()
{
    return strpos('&' . parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY), '&r=') !== false;
}

/**
 * Whether the header's cart has to wait on this render: a visit with a cart,
 * or with the link of a saved one (?r=), which the cart opens while it is
 * drawn, or one that may get back the cart it left (pg_cart_saved_may_open()).
 * $_GET['r'] is not read for it: a record page's own address fills that too.
 * An e-mail, a Preview, the SEO pass and the search index read the order as
 * it stands and price nothing.
 *
 * @param bool $email
 * @return bool
 */
function pg_cart_link_waits($email)
{
    return !$email
        && defined('ECOMMERCE') && (ECOMMERCE == true)
        && (!empty($_SESSION['ecommerce']['order_id']) || pg_cart_link_in_address() || pg_cart_saved_may_open())
        && pg_preview_as_may_write()
        && !(defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true));
}

/**
 * Draws the widgets of a page, those their layouts place included, the Cart
 * Link widgets last. A classic cart in a System Region is drawn long after
 * the widgets, so with one the cart is priced here first, as that region
 * does itself.
 *
 * @param string $html
 * @param string $mode
 * @param bool   $email
 * @param string $page_type the drawn page's type
 * @return string
 */
function pg_cart_link_expand_last($html, $mode, $email, $page_type)
{
    $held = array();

    if (pg_cart_link_waits($email) && ($ids = pg_cart_link_ids($html))) {
        list($html, $held) = pg_cart_link_hold($html, $ids);
    }

    $html = pg_expand_nested_components(_expand_system_widgets($html, $mode, $email), $mode, $email);

    if (!$held) {
        return $html;
    }

    if (pg_cart_region_page_drawn($html, $page_type)) {
        // The cart of a followed link comes first; the cart page opens it.
        if (!pg_cart_link_in_address()) {
            pg_cart_saved_open();
        }

        if (!empty($_SESSION['ecommerce']['order_id'])) {
            update_order_item_prices();
            apply_offers_to_cart();
        }
    }

    return pg_expand_nested_components(_expand_system_widgets(strtr($html, $held), $mode, $email), $mode, $email);
}
