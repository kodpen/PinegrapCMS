<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether a contact buys without tax: one question, asked for the place the
 * tax is taken in and the day of the sale.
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
 * Whether the shop offers sales without tax to exempt buyers: the Commerce
 * settings Tax and Allow tax-exempt, the pair that draws the checkout's box.
 *
 * @return bool
 */
function pg_tax_exempt_offered()
{
    return pg_tax_exempt_box(
        1,
        defined('ECOMMERCE_TAX') && ECOMMERCE_TAX,
        defined('ECOMMERCE_TAX_EXEMPT') && ECOMMERCE_TAX_EXEMPT
    ) === 1;
}

/**
 * Whether a certificate holds in this country and state on this day. One
 * without a country holds everywhere, one with a country and no state in the
 * whole country. The last day itself still counts; no last day (NULL) is no
 * end. Pure.
 *
 * @param array  $row     country, state and valid_until of contact_tax_exemptions
 * @param string $country ISO code of the place the tax is taken in
 * @param string $state   its state code, '' where it has none or none is known
 * @param string $day     Y-m-d in the site's time zone; anything else holds nothing
 * @return bool
 */
function pg_tax_exemption_holds(array $row, $country, $state, $day)
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $day) !== 1) {
        return false;
    }

    // Both are Y-m-d, so the text compares as the day does.
    if (($row['valid_until'] !== null) && ((string) $row['valid_until'] < (string) $day)) {
        return false;
    }

    $its_country = trim((string) $row['country']);
    $its_state = trim((string) $row['state']);

    if ($its_country === '') {
        return true;
    }

    if (strcasecmp($its_country, trim((string) $country)) !== 0) {
        return false;
    }

    return ($its_state === '') || (strcasecmp($its_state, trim((string) $state)) === 0);
}

/**
 * Whether this contact is exempt from the tax of this country and state on
 * this day. What the box or the switch says goes first; where nobody was
 * asked, a certificate on the contact that holds there and then answers
 * (contact_tax_exemptions). The table is read here alone; without it, or
 * without a row, nobody is exempt by themselves. Never while the shop does
 * not offer it.
 *
 * @param int       $contact_id the buyer's contact, 0 for none
 * @param string    $country    ISO code of the place the tax is taken in
 * @param string    $state      its state code, '' for none
 * @param string    $day        Y-m-d in the site's time zone
 * @param bool|null $switched   the box or the switch, null where nobody was asked
 * @param bool|null $offered    null asks pg_tax_exempt_offered()
 * @return bool
 */
function pg_contact_tax_exempt($contact_id, $country, $state, $day, $switched = null, $offered = null)
{
    if (!(($offered === null) ? pg_tax_exempt_offered() : $offered)) {
        return false;
    }

    if ($switched !== null) {
        return (bool) $switched;
    }

    if (((int) $contact_id <= 0) || !pg_schema_has('contact_tax_exemptions', 'valid_until')) {
        return false;
    }

    $rows = db_items("SELECT country, state, valid_until FROM contact_tax_exemptions WHERE contact_id = '" . (int) $contact_id . "'");

    foreach (is_array($rows) ? $rows : array() as $row) {
        if (pg_tax_exemption_holds($row, $country, $state, $day)) {
            return true;
        }
    }

    return false;
}
