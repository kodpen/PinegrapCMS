<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site's Amazon seller account (includes/api/outbound/connectors/amazon.php):
 * its offers and listings, their stock and prices, and the orders the
 * seller ships itself. The Selling Partner API grants by the application's
 * roles, not by scopes, so the purpose asks for none.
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
    'label'       => 'Amazon',
    'description' => lang('Lists the shop\'s products on Amazon and brings in the Amazon orders the shop ships itself.'),
    'owner'       => 'site',
    'scopes'      => array(
        'amazon' => array(),
    ),
);
