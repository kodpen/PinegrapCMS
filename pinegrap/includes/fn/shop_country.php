<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop's country: the organization's (Site Settings > General), which an
 * empty Merchant Country of the structured data takes, and the lines that
 * say so where a country is set. The ERP keeps its own, the Countries list's
 * default (pg_erp_store_country()).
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
 * The two-letter code of a country typed as a code or a name. A name in the
 * panel's language is known on a page drawn in another language too.
 *
 * @param mixed $country
 * @return string '' for none, and for a country the software does not know
 */
function pg_shop_country_code($country)
{
    static $codes = array();

    $country = is_scalar($country) ? trim((string) $country) : '';

    if ($country === '') {
        return '';
    }

    if (isset($codes[$country])) {
        return $codes[$country];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
    $countries = pg_sales_map_iso_countries();
    $code = pg_sales_map_canonical_country($country, $country);

    if (!isset($countries[$code])) {
        $code = '';
        $typed = pg_sales_map_normalize($country);

        // lang() speaks the page's language, the box was typed in the panel's.
        if ($typed !== '') {
            $panel = pg_software_language_spoken();

            foreach ($countries as $key => $name) {
                if (pg_sales_map_normalize(lang(array('string' => $name, 'language' => $panel))) === $typed) {
                    $code = $key;
                    break;
                }
            }
        }
    }

    $codes[$country] = $code;

    return $code;
}

/**
 * The country told to search engines in the shipping and return markup: the
 * typed Merchant Country, else the organization's. Nothing is stored for an
 * empty box, so a later change of the organization's is followed.
 *
 * @param string|null $merchant     the typed one, MERCHANT_COUNTRY when null
 * @param string|null $organization ORGANIZATION_COUNTRY when null
 * @return string two letters, '' when neither names a known country
 */
function pg_merchant_country($merchant = null, $organization = null)
{
    if ($merchant === null) {
        $merchant = defined('MERCHANT_COUNTRY') ? MERCHANT_COUNTRY : '';
    }

    $merchant = strtoupper(trim((string) $merchant));

    if ($merchant !== '') {
        return $merchant;
    }

    if ($organization === null) {
        $organization = defined('ORGANIZATION_COUNTRY') ? ORGANIZATION_COUNTRY : '';
    }

    return pg_shop_country_code($organization);
}

/**
 * The line under the Merchant Country box: which country an empty box takes.
 *
 * @param string $organization the saved Organization Country
 * @return string HTML
 */
function pg_merchant_country_help($organization)
{
    $code = pg_shop_country_code($organization);
    $field = '<a href="#settings/general/organization_country">' . h(lang('Organization Country')) . '</a>';

    return ($code !== '')
        ? lang(array('string' => 'Left blank, it is the {var:1} of General: {var:2}.', 'vars' => array($field, h($code))))
        : lang(array('string' => 'Left blank, nothing is told until the {var:1} in General names a country.', 'vars' => array($field)));
}

/**
 * The line under Organization Country when the Countries list's default, the
 * ERP's country, is another one: both values and a link to the list. '' when
 * they are the same country or either is empty.
 *
 * @param string $organization the saved Organization Country
 * @param string $store        pg_erp_store_country()
 * @param string $store_name   that country's name in the Countries list
 * @return string HTML
 */
function pg_shop_country_differs_html($organization, $store, $store_name = '')
{
    $organization = trim((string) $organization);
    $store = trim((string) $store);

    if (($organization === '') || ($store === '')) {
        return '';
    }

    $code = pg_shop_country_code($organization);
    $store_code = pg_shop_country_code($store);
    $store_code = ($store_code !== '') ? $store_code : pg_shop_country_code($store_name);

    if (($code !== '') && ($code === $store_code)) {
        return '';
    }

    $store_name = (trim((string) $store_name) !== '') ? lang(trim((string) $store_name)) : $store;

    return lang(array(
        'string' => 'The shop\'s country is {var:1}, while the ERP and the checkout use {var:2}, the default of the {var:3}.',
        'vars'   => array(
            h($organization),
            h($store_name),
            '<a href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_countries.php') . '">' . h(lang('Countries list')) . '</a>',
        ),
    ));
}
