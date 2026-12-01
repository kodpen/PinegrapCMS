<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * TikTok Shop as a provider of connected accounts (includes/fn/connect.php):
 * the seller whose shops the TikTok Shop connector works for
 * (includes/api/outbound/connectors/tiktok_shop.php).
 *
 * The application is the site's own custom app in TikTok Shop's Partner
 * Center: its app key is the client ID, its app secret the client secret,
 * its service ID an option. The authorize page and the token address are
 * TikTok's own (pg_tiktok_shop_authorize_url(), pg_tiktok_shop_token_request());
 * connect.php is entered as the app's redirect URL.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tiktok_shop.php');

return pg_tiktok_shop_provider();
