<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site's TikTok Shop shops (includes/api/outbound/connectors/tiktok_shop.php):
 * their products and their stock and prices, their orders, and the
 * warehouse a product's stock is kept at.
 *
 * TikTok grants the scopes the application chose in Partner Center; none is
 * asked for on the authorize page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

return array(
    'label'       => 'TikTok Shop',
    'description' => lang('Lists the shop\'s products on TikTok Shop and brings its TikTok Shop orders in.'),
    'owner'       => 'site',
    'scopes'      => array(
        'tiktok_shop' => array(),
    ),
);
