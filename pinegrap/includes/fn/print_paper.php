<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The paper a printed page or a PDF is laid out on: US Letter in the
 * countries that use it, A4 everywhere else.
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
 * The paper of a country: US Letter in the United States, Canada, Mexico,
 * the Philippines and much of Latin America. Both answers are page sizes a
 * CSS "@page" rule and the PDF writer know. Pure when a country is given.
 *
 * @param string|null $country ISO country code; null for the store's own
 * @return string  A4 | letter
 */
function pg_paper_size($country = null)
{
    $letter = array('US', 'CA', 'MX', 'PH', 'CL', 'CO', 'VE', 'CR', 'GT', 'DO', 'PR', 'PA', 'SV', 'NI', 'HN');
    $country = ($country === null) ? pg_address_default_country() : $country;

    return in_array(strtoupper(trim((string) $country)), $letter, true) ? 'letter' : 'A4';
}
