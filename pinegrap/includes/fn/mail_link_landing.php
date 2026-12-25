<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The way on from a page an e-mail's link opens. Those pages stand alone,
 * without the site's menu, so when the thing the mail was about is over, or
 * the link is, the visitor needs a link back into the site.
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
 * The link back into the site (Bootstrap 6 markup).
 *
 * @param string $url   '' for the home page
 * @param string $label plain text, '' for "Visit the site"
 * @return string HTML
 */
function pg_mail_link_way_on_html($url = '', $label = '')
{
    $url = ((string) $url !== '') ? (string) $url : (defined('PATH') ? PATH : '/');
    $label = ((string) $label !== '') ? (string) $label : lang('Visit the site');

    return '<p class="mt-5 mb-0"><a href="' . h($url) . '"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>' . h($label) . '</a></p>';
}

/**
 * The same link into the shop, or the site when it has no shop page.
 *
 * @return string HTML
 */
function pg_mail_link_shop_html()
{
    $shop = pg_wishlist_widget_shop_url(0);

    return pg_mail_link_way_on_html($shop, ($shop !== '') ? lang('Continue Shopping') : '');
}
