<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// Nothing is sold while the shop is switched off.
pg_shop_off_refuse();

// Sent from a kept page before the form had its token: nothing is added, a
// small page asks for the button once more.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_press_again.php');
pg_cart_press_again();

validate_token_field();
require_cookies();
initialize_order();

include_once('liveform.class.php');
$liveform = new liveform('catalog_detail');
$liveform->add_fields_to_session();

// Every field of the add to cart form holds one value (the product's options only pick the
// product_id the form posts). One posted as an array (quantity[]=) counts as not given:
// no product, an invalid quantity or the default recipient, as for an empty field.
pg_liveform_single_values($liveform, array('product_id', 'quantity', 'donation_amount', 'ship_to', 'add_name', 'page_id', 'current_url', 'next_url', 'next_page_id', 'drawn_address'));

// A browser without scripts posts the chosen options alone: the page's script fills product_id
// from them.
if ((string) $liveform->get_field_value('product_id') === '') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
    $chosen_product_id = pg_catalog_posted_options_product_id($_POST, (string) $liveform->get_field_value('current_url'));

    if ($chosen_product_id > 0) {
        $liveform->assign_field_value('product_id', $chosen_product_id);
    }

// A designed product page, which posts no page_id as the classic page does: its product_id is the
// variant drawn first until a script changes it, so the options seen chosen decide.
} elseif ((string) $liveform->get_field_value('page_id') === '') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
    list($chosen_product_id, $chosen_error) = pg_catalog_designed_options_product($_POST, (int) $liveform->get_field_value('product_id'), (string) $liveform->get_field_value('current_url'));

    if ($chosen_error !== '') {
        $liveform->mark_error('product_id', ($chosen_error === 'none')
            ? lang('No products match this selection.')
            : lang('Sorry, we could not determine which item you wanted to add. Please make sure you complete the selections.'));
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
        exit();
    }

    if ($chosen_product_id !== (int) $liveform->get_field_value('product_id')) {
        $liveform->assign_field_value('product_id', $chosen_product_id);
    }
}

// get information about product
$query =
    "SELECT
        name,
        address_name,
        enabled,
        short_description,
        selection_type,
        price,
        default_quantity,
        inventory,
        " . pg_stock_web_sql('products') . " AS inventory_quantity,
        backorder,
        shippable
    FROM products
    WHERE id = ?";
$result = db_q($query, array((string) $liveform->get_field_value('product_id'))) or output_error('Query failed');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

// If a product could not be found, or only pages closed to the visitor list
// it, then output error.
if ((mysqli_num_rows($result) == 0) || pg_catalog_product_closed($liveform->get_field_value('product_id'))) {
    $liveform->mark_error('product_id', lang('Sorry, we could not determine which item you wanted to add. Please make sure you complete the selections.'));
    go($liveform->get_field_value('current_url'));
}

$row = mysqli_fetch_assoc($result);

// Nothing is sold while the shop's prices are carried over to another base currency.
if (pg_base_move_sale_refuse($liveform, 'product_id')) {
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
    exit();
}

$name = $row['name'];
$address_name = $row['address_name'];
$enabled = $row['enabled'];
$short_description = $row['short_description'];
$selection_type = $row['selection_type'];
$price = $row['price'];
$default_quantity = $row['default_quantity'];
$inventory = $row['inventory'];
$inventory_quantity = $row['inventory_quantity'];
$backorder = $row['backorder'];
$shippable = $row['shippable'];

// if the product is not available because it is disabled or because of inventory issues,
// then add error and forward user back to previous page
if (
    ($enabled == 0)
    ||
    (
        ($inventory == 1)
        && ((int) $inventory_quantity <= 0)
        && ($backorder == 0)
    )
) {
    // The store name, as the page shows it, in one plain sentence: nothing
    // went wrong, so the box has no "An error occurred:" above it.
    $liveform->mark_error('product_id', lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => array(h(pg_tr_data_text(pg_product_store_name($short_description, $name)))))), false);
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
    exit();
}

// If multi-recipient shipping is enabled and this product is shippable, we
// need a recipient. Three cases:
//
//   (a) ship_to is a real recipient name ("myself", "Alice", …) → proceed.
//   (b) ship_to is empty (no picker on the page / picker not submitted) AND
//       add_name is empty → silently default to "myself". The original code
//       errored here, but it punished visitors using designer layouts that
//       don't render the picker (or who hit Add-to-Cart from a card on the
//       listing page where no per-card picker exists). Defaulting matches
//       the historical single-recipient behaviour and is what the existing
//       hidden field on __add_to_cart_button cards already does.
//   (c) ship_to is the "+ Add new" sentinel AND add_name is blank → real
//       error: the visitor PICKED "add new" but didn't type a name. We
//       compare against BOTH the English literal AND the localized value
//       because the rendered <option value> uses lang('- add name below -')
//       which is the translated string in non-English locales.
$_ship_to_val   = (string)$liveform->get_field_value('ship_to');
$_add_name_val  = (string)$liveform->get_field_value('add_name');
$_add_sentinels = array('- add name below -', lang('- add name below -'));

if (
    (ECOMMERCE_SHIPPING == true)
    && (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient')
    && ($shippable == 1)
) {
    if ($_ship_to_val === '' && $_add_name_val === '') {
        // Case (b) - silently default to the buyer so the order can proceed.
        // The name has to be the localized one: that is what the picker offers
        // and what the cart stores, and a second spelling of it would open a
        // recipient of its own.
        $liveform->assign_field_value('ship_to', lang('myself'));
    } elseif (in_array($_ship_to_val, $_add_sentinels, true) && $_add_name_val === '') {
        // Case (c) — visitor explicitly picked "Add new" but left name blank.
        $liveform->mark_error('ship_to', lang('Please select or enter a recipient.'));
        $liveform->mark_error('add_name');
        go($liveform->get_field_value('current_url'));
    }
}

// A quantity read with the site's separators (pg_cart_posted_quantity()):
// "1.250" on a site that writes 4.999,00 is 1250, and "2,5" stays as typed,
// so the checks below refuse it.
$posted_quantity = pg_cart_posted_quantity($liveform->get_field_value('quantity'));
if ($posted_quantity !== null) {
    $liveform->assign_field_value('quantity', (string) $posted_quantity);

// Something typed that is no quantity ("2,5", a tenth digit) is refused for a
// donation too, whose quantity would else fall back to the default one.
} elseif (trim((string) $liveform->get_field_value('quantity')) !== '') {
    $liveform->mark_error('quantity', lang('Please enter a valid quantity.'));
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
    exit();
}

// if product is a donation
if ($selection_type == 'donation') {
    $quantity = 1;
    
    // A posted whole number of at least one is the quantity; a missing,
    // invalid or zero quantity falls back to the default quantity.
    $actual_quantity = pg_order_form_posted_quantity($liveform->get_field_value('quantity'));

    if ($actual_quantity < 1) {
        $actual_quantity = pg_product_default_quantity($default_quantity);
    }

    // A fixed-price donation is the product's price in the cart's market
    // (its fixed market price, else converted by the market's rule):
    // add_order_item() keeps a donation's amount as it is and the price
    // refresh skips donation lines. The cart follows the visitor's market
    // first, so the first line of a new cart is priced in it too.
    pg_market_cart_sync();
    $product_id = (int) $liveform->get_field_value('product_id');
    $donation_amount = pg_market_cart_price($price, $product_id) * $actual_quantity;

    // A donation whose amount the visitor types has no price: the amount is
    // the one in the product page's box. One that cannot be taken goes back
    // to that box with its reason and what was typed.
    $donation_refusal = '';
    if ($donation_amount <= 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php');
        list($donation_amount, $donation_refusal) = pg_product_donation_read($liveform->get_field_value('donation_amount'), $product_id);
    }

    if ($donation_refusal !== '') {
        $liveform->mark_error('donation_amount', h($donation_refusal));

        if (isset($_POST['donation_amount'])) {
            // The page of a variant set names the part of its address that
            // says which of them it was drawn for.
            $_to = (string) $liveform->get_field_value('current_url');
            $_drawn = (string) $liveform->get_field_value('drawn_address');

            if ($_drawn !== '') {
                $_to = pg_stock_notify_return_to($_to, $_drawn, (string) $address_name);
            }

            header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($_to));
            exit();
        }

        // A post without the box: a list offers no button for such a product
        // (pg_catalog_product_open_amount()), so it comes from an old cached
        // page or by hand. The visitor is sent to the product page, where
        // the amount is entered, else back where they came from.
        $_detail_page = function_exists('pg_sw_catalog_detail_page_name') ? (string) pg_sw_catalog_detail_page_name(0) : '';
        $_address = trim((string) $address_name);

        if ($_detail_page !== '' && $_address !== '') {
            $_to = PATH . encode_url_path($_detail_page) . '/' . encode_url_path($_address);
        } else {
            $_to = pg_safe_redirect_path($liveform->get_field_value('current_url'));
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . $_to);
        exit();
    }
    
// else product is not a donation, so just prepare quantity
} else {
    // If the quantity is not a whole number of at least one, then output error.
    // Zero passes the digit check but would create a cart line with quantity 0.
    if (
        (preg_match('/^\d+$/', $liveform->get_field_value('quantity')) == 0)
        || ((int) $liveform->get_field_value('quantity') < 1)
    ) {
        $liveform->mark_error('quantity', lang('Please enter a valid quantity.'));
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
        exit();
    }

    $quantity = $liveform->get_field_value('quantity');
    $donation_amount = 0;

    // The least and the most a designed product page is set to.
    pg_widget_load('account');
    pg_widget_load('catalog');
    $widget_cfg = pg_sw_widget_cfg($_POST['pg_widget_id'] ?? 0, 'catalog_item_view');
    $quantity_refusal = $widget_cfg ? pg_civ_quantity_refusal($quantity, $widget_cfg) : '';
    if ($quantity_refusal !== '') {
        $liveform->mark_error('quantity', $quantity_refusal);
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
        exit();
    }
}

// More pieces than the product has forms for, before the stock is looked at.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
$form_refusal = ($donation_amount == 0) ? pg_product_form_add_refusal($liveform->get_field_value('product_id'), $quantity) : '';

if ($form_refusal !== '') {
    $liveform->mark_error('quantity', h($form_refusal));
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
    exit();
}

// Stock cap — when the product tracks inventory and backorder is off,
// reject any quantity that exceeds the available stock. Without this
// check the visitor could request 100 of a product with 2 in stock and
// the order would still be created. Donation-mode products skip this
// check (no inventory concept).
if (
    $donation_amount == 0
    && ($inventory == 1)
    && ($backorder == 0)
    && ($quantity > $inventory_quantity)
) {
    $liveform->mark_error('quantity', lang(array(
        'string' => 'Not enough stock. Available: {var:1}',
        'vars'   => array((int)$inventory_quantity),
    )));
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
    exit();
}

// A pre-order takes no more than its limit.
$preorder_refusal = ($donation_amount == 0) ? pg_preorder_add_refusal($liveform->get_field_value('product_id'), $quantity) : '';
if ($preorder_refusal !== '') {
    $liveform->mark_error('quantity', $preorder_refusal);
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
    exit();
}

// add order item to order
add_order_item($liveform->get_field_value('product_id'), $quantity, $donation_amount, $liveform->get_field_value('ship_to'), $liveform->get_field_value('add_name'));

// A line over its quantity limit was refused by add_order_item().
$quantity_refusal = pg_line_quantity_refusal_take();

if ($quantity_refusal !== '') {
    $liveform->mark_error('quantity', pg_line_quantity_refusal_html($quantity_refusal));
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('current_url')));
    exit();
}

// An item has been added to the order, so offers for this order
// need to be refreshed, so that the subtotal in a cart region is accurate.
update_order_item_prices();
apply_offers_to_cart();

// next_url override — catalog_listing's per-card "Sepete Ekle" form uses
// this to keep the visitor on the current catalog page (with `?cart_added=1`
// appended so a JS toast can fire). Honored only when it's a same-host path
// (no protocol / domain) to avoid open-redirect risk via a forged POST.
$next_url_raw = trim((string)$liveform->get_field_value('next_url'));
if ($next_url_raw !== '') {
    // A leading "?" keeps the visitor on the home page with a query string.
    // The authority ends at that "?", so the host cannot be redirected; the
    // remaining forms all have to survive pg_safe_redirect_path(), which
    // rejects "//host", "/\host" and the "@host" / ".host" userinfo tricks.
    $next_url = (mb_substr($next_url_raw, 0, 1) === '?')
        ? (preg_match('/[\x00-\x1F\x7F]/', $next_url_raw) === 1 ? '' : $next_url_raw)
        : pg_safe_redirect_path($next_url_raw, '');

    if ($next_url !== '') {
        header('Location: ' . URL_SCHEME . HOSTNAME . $next_url);
        $liveform->remove_form();
        exit();
    }
}

// get next page id — system-layout product pages (Visual Pinegrap Editor's
// catalog_item_view widget) submit a `next_page_id` hidden field driven by
// the widget's "Sonraki Sayfa" config. When present, prefer it over the
// legacy catalog_detail_pages table lookup so the widget's per-page
// destination wins without needing a catalog_detail_pages row.
$next_page_id = (int)$liveform->get_field_value('next_page_id');
if ($next_page_id <= 0) {
    $query = "SELECT next_page_id FROM catalog_detail_pages WHERE page_id = ?";
    $result = db_q($query, array((string) $liveform->get_field_value('page_id'))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $next_page_id = is_array($row) ? $row['next_page_id'] : 0;
}

// send user to next page
header('Location: ' . URL_SCHEME . HOSTNAME . pg_cart_next_page_path($next_page_id));

$liveform->remove_form();
?>