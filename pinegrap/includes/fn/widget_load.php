<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the one door to the widget files functions.php
// does not load. Whoever names a function of theirs calls pg_widget_load()
// with the family's name before that line, and never asks function_exists():
// a function not found would leave its check out without a word. The name is
// written out, so that tests/functions_manifest_load_test.php can read which
// files a door loads. A small question many files ask stands in
// widget_helpers.php instead.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Loads the files of one family of widgets.
 *
 * @param string $family a key of the list below
 */
function pg_widget_load($family)
{
    // Asked for each widget of a page: a family is walked once.
    static $loaded = array();

    if (isset($loaded[$family])) {
        return;
    }

    $loaded[$family] = true;
    $families = array(
        'accessibility' => array('/includes/fn/widgets_accessibility.php'),
        'account' => array('/includes/fn/widgets_account.php'),
        'ad_region' => array('/includes/fn/widgets_ad_region.php'),
        'affiliate_sign_up' => array('/includes/fn/widgets_affiliate_sign_up.php'),
        'billing_information' => array('/includes/fn/widgets_billing_information.php'),
        'booking' => array('/includes/fn/widgets_booking.php'),
        'calendar' => array('/includes/fn/widgets_calendar.php'),
        'cart' => array('/includes/fn/widgets_cart.php'),
        'cart_link' => array('/includes/fn/widgets_cart_link.php'),
        'cart_lists' => array('/includes/fn/widgets_lists_cart.php'),
        'catalog' => array('/includes/fn/widgets_catalog.php'),
        'checkout_lists' => array('/includes/fn/widgets_lists_checkout.php'),
        'comments' => array(
            '/includes/fn/widgets_comments.php',
            '/includes/fn/widgets_comments_recent.php',
        ),
        'data_view' => array('/includes/fn/widgets_data_view.php'),
        'error' => array('/includes/fn/widgets_error.php'),
        'express_order' => array('/includes/fn/widgets_express_order.php'),
        'folder_view' => array('/includes/fn/widgets_folder_view.php'),
        'gallery' => array('/includes/fn/widgets_gallery.php'),
        'google_reviews' => array('/includes/fn/widgets_google_reviews.php'),
        'language' => array('/includes/fn/widgets_language.php'),
        'list_sources' => array('/includes/fn/widgets_lists_sources.php'),
        'menu' => array('/includes/fn/widgets_menu.php'),
        'order_form' => array('/includes/fn/widgets_order_form.php'),
        'order_lists' => array('/includes/fn/widgets_lists_order.php'),
        'order_preview' => array('/includes/fn/widgets_order_preview.php'),
        'part_forms' => array('/includes/fn/widgets_parts_forms.php'),
        'photo_gallery' => array('/includes/fn/widgets_photo_gallery.php'),
        'shipping_address' => array('/includes/fn/widgets_shipping_address.php'),
        'shipping_method' => array('/includes/fn/widgets_shipping_method.php'),
        'starters' => array('/includes/fn/widgets_starters.php'),
        'tag_cloud' => array('/includes/fn/widgets_tag_cloud.php'),
        'wishlist' => array('/includes/fn/widgets_wishlist.php'),
        // What the design templates name while their pages are put together
        // (_pg_tpl_include()): the sample prices, the starters and the
        // default layouts.
        'template' => array(
            '/includes/fn/design_template_prices.php',
            '/includes/fn/widgets_comments.php',
            '/includes/fn/widgets_order_preview.php',
            '/includes/fn/widgets_starters.php',
        ),
    );

    foreach ($families[$family] as $file) {
        require_once(PG_FUNCTIONS_DIR . $file);
    }
}
