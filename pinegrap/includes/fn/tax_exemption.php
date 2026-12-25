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
 * Whether this contact is exempt from the tax of this country and state on
 * this day. The answer is what the box or the switch says; without one
 * nobody is exempt. Nothing kept on the contact is read, so the contact, the
 * place and the day do not change the answer: every caller hands them over
 * all the same, as an exemption holds for a place and a time. Never while the
 * shop does not offer it.
 *
 * @param int       $contact_id the buyer's contact, 0 for none
 * @param string    $country    ISO code of the place the tax is taken in
 * @param string    $state      its state code, '' for none
 * @param string    $day        Y-m-d
 * @param bool|null $switched   the box or the switch, null where nobody was asked
 * @param bool|null $offered    null asks pg_tax_exempt_offered()
 * @return bool
 */
function pg_contact_tax_exempt($contact_id, $country, $state, $day, $switched = null, $offered = null)
{
    if (!(($offered === null) ? pg_tax_exempt_offered() : $offered)) {
        return false;
    }

    return ($switched === null) ? false : (bool) $switched;
}
