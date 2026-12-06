<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cloudflare: the site's API token and zone, typed on its page of
 * Connections (connections.php?service=cloudflare) and kept in the
 * connect_apps row of provider "cloudflare": the token sealed in its secret,
 * the zone in its options.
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
 * The connect_apps provider key the connection is kept under.
 *
 * @return string
 */
function pg_cloudflare_provider()
{
    return 'cloudflare';
}
