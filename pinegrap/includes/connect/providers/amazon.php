<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Amazon as a provider of connected accounts (includes/fn/connect.php): the
 * seller account the Amazon connector works for
 * (includes/api/outbound/connectors/amazon.php).
 *
 * The application is a private one of the seller's own company in Seller
 * Central: its LWA client identifier is the client ID, its client secret
 * the client secret. The seller authorizes it there and pastes the refresh
 * token on Connections › Amazon; there is no consent page and no return
 * address. One connection serves a region's marketplaces.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/amazon.php');

return pg_amazon_provider();
