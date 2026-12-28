<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Cart Link system widget (kind 'cart_link'): the
 * link to the visitor's cart in a header, a footer or on a product page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// ============================================================================
// cart_link — the way to the cart, placed wherever the design wants it
// ============================================================================
// A header (beside the login region), a footer, a product page: one link to
// the visitor's cart, carrying how many products are in it. The count and
// the subtotal are read on every request, so after an add the next page
// already says so.
//
// Tokens: ^^__cart_url^^ (the cart page; the link drops when the site has
// none), ^^__cart_count^^ (the quantity in the cart), ^^__cart_count_label^^
// ("3 products"), ^^__cart_subtotal^^ (price × quantity, in the visitor's
// currency). Flags: cart_has_items, cart_is_empty.
// Config: cart_page_id — 0 picks the cart the visitor last saw, else the
// site's cart page (pg_sw_cart_url()).

function _render_system_widget_cart_link($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    static $placement = 0;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    if (!defined('ECOMMERCE') || ECOMMERCE !== true) return '';
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';

    // A page drawn for the search index or the SEO score belongs to no
    // visitor's cart.
    $background = (function_exists('pg_seo_rendering') && pg_seo_rendering())
               || (defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true);
    $order_id = (!$background && isset($_SESSION['ecommerce']['order_id'])) ? (int)$_SESSION['ecommerce']['order_id'] : 0;

    // A cart in a market keeps its lines in the market's currency: its
    // subtotal and its mini cart print as they are, as the cart widget's do
    // (pg_market_cart_drawn()), never converted a second time. The cart
    // follows the visitor's market first, as those widgets have it do: this
    // link may be the first thing drawn after the country was changed.
    if ($order_id > 0) {
        pg_market_cart_sync();
    }
    // An account's cart shown before the sign-in (cart_held.php).
    $held_id = ($background || ($order_id > 0)) ? 0 : pg_cart_held_in_header();
    $order_id = ($held_id > 0) ? $held_id : $order_id;
    $display = pg_order_display_begin($order_id);

    $count     = 0;
    $sub_cents = 0;
    if ($order_id > 0) {
        $row = db_item("SELECT SUM(quantity) AS qty, SUM(price * quantity) AS subtotal
                        FROM order_items WHERE order_id = '" . $order_id . "'" . pg_order_item_active_sql());
        if (is_array($row)) {
            $count     = (int)$row['qty'];
            $sub_cents = (int)round((float)$row['subtotal']);
        }
    }

    // The symbol may be an HTML entity (prepare_price_for_output()); it is
    // written as it is, never escaped a second time.
    $symbol = (!empty($cfg['currency']) && is_string($cfg['currency']))
        ? $cfg['currency'] : (defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '');

    $links = array(
        '__cart_url' => pg_sw_cart_url(isset($cfg['cart_page_id']) ? $cfg['cart_page_id'] : 0),
    );
    $values = array(
        '__cart_count'       => (string)$count,
        '__cart_count_label' => h(lang(array('string' => '{var:1} product{suffix:1}', 'vars' => array($count), 'suffix' => array($count === 1 ? '' : 's')))),
        '__cart_subtotal'    => pg_visitor_money($sub_cents / 100, $symbol),
    );

    _eo_apply_visibility_bindings($tree, array(
        'cart_has_items' => ($count > 0),
        'cart_is_empty'  => ($count <= 0),
    ));
    _pg_member_drop_empty_links($tree, $links);
    pg_cf_link_labels($tree);
    // Stamped with a form name nothing posts to, as the login region is. An
    // unnamed Messages block prints (and uses up) every alert waiting for the
    // page, and the cart link sits in the account bar above the content: the
    // sign-in page's "wrong password", or a contact form's errors, would show
    // up there and never reach the form they belong to.
    _pg_inject_messages_node($tree, 'cart_link');

    $split    = _split_widget_tree($tree);
    $rendered = str_replace('<!--pg-loop-slot-->', '', trim(_render_tree_node($split['static_tree'], 0, 0)));
    // A mini cart: the lines of a cart list (widgets_lists_cart.php), read
    // only when the tree drew one.
    if (pg_sw_list_wanted('cart')) {
        pg_widget_load('cart_lists');
        $lines = pg_sw_list_cart_read($order_id, function ($cents) use ($symbol) {
            return pg_visitor_money((int)$cents / 100, $symbol);
        });
        pg_sw_list_publish('cart', pg_sw_list_cart_rows(($held_id > 0) ? pg_cart_held_list_items($lines) : $lines));
    }
    pg_order_display_end($display);
    // A header and an offcanvas menu may both carry it.
    $rendered = pg_sw_uniquify_row_ids($rendered, (int)$widget_id, ++$placement);

    $tokens = $values;
    foreach ($links as $k => $v) $tokens[$k] = h($v);
    // The key the cart list reads: the whole cart.
    $tokens['__ship_to_key'] = '0';
    return _pg_member_apply_tokens($rendered, $tokens);
}
