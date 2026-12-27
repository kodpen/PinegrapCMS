<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The organization's address (Site Settings > General > Organization) as the
 * seller's address on contracts, slips, documents and mails: whether somebody
 * typed it. The country alone is no address, an installation chooses it; and
 * a site set up before new sites started without one may still hold the
 * sample address its region file carried. Beside it the organization's phone
 * number: its one reader, and when it is a link that dials.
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
 * The sample addresses new sites once started with. Pure.
 *
 * @return array[] address_1, city, state, zip_code
 */
function pg_organization_address_samples()
{
    return array(
        array('address_1' => '1234 bir mahalle ve sokak', 'city' => 'Konak', 'state' => 'İzmir', 'zip_code' => '99999'),
        array('address_1' => '1234 Any Street', 'city' => 'Anytown', 'state' => 'Any State', 'zip_code' => '99999'),
    );
}

/**
 * Whether an address has a street, a town, a state or a postal code, so a
 * reader has something to draw. The country alone is nothing. Pure.
 *
 * @param array $address address_1, address_2, city, state, zip_code
 * @return bool
 */
function pg_organization_address_given($address)
{
    foreach (array('address_1', 'address_2', 'city', 'state', 'zip_code') as $part) {
        if (isset($address[$part]) && (trim((string) $address[$part]) !== '')) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the address was typed by somebody: 'empty' with nothing but a
 * country, 'sample' when its street is a sample's or every filled part is the
 * same sample's, 'typed' otherwise. Pure.
 *
 * @param array $address address_1, address_2, city, state, zip_code
 * @return string empty, sample or typed
 */
function pg_organization_address_state($address)
{
    if (!pg_organization_address_given($address)) {
        return 'empty';
    }

    $parts = array();

    foreach (array('address_1', 'address_2', 'city', 'state', 'zip_code') as $part) {
        $value = isset($address[$part]) ? trim(preg_replace('/\s+/u', ' ', (string) $address[$part])) : '';

        if ($value !== '') {
            $parts[$part] = $value;
        }
    }

    foreach (pg_organization_address_samples() as $sample) {
        if (isset($parts['address_1']) && ($parts['address_1'] === $sample['address_1'])) {
            return 'sample';
        }

        // What is left of a sample whose street alone was cleared.
        if (!array_diff_assoc($parts, $sample)) {
            return 'sample';
        }
    }

    return 'typed';
}

/**
 * The site's own address, from the settings init.php read.
 *
 * @return array|null address_1, address_2, city, state, zip_code; null where
 *                    the settings were not read
 */
function pg_organization_address()
{
    if (!defined('ORGANIZATION_ADDRESS_1')) {
        return null;
    }

    return array(
        'address_1' => (string) ORGANIZATION_ADDRESS_1,
        'address_2' => (string) ORGANIZATION_ADDRESS_2,
        'city'      => (string) ORGANIZATION_CITY,
        'state'     => (string) ORGANIZATION_STATE,
        'zip_code'  => (string) ORGANIZATION_ZIP_CODE,
    );
}

/**
 * The site's own address as lines, in the order of its country; none when
 * nobody gave one, never the country alone.
 *
 * @param array  $address address_1, address_2, city, state, zip_code; country
 *                        when it is another than today's (pg_company_at())
 * @param string $country the country's name as it is printed
 * @param string $writing pg_address_own_writing()
 * @return string[] plain text
 */
function pg_organization_address_lines($address, $country, $writing = 'document')
{
    if (!pg_organization_address_given($address)) {
        return array();
    }

    return pg_address_lines(array(
        'name' => '', 'company' => '', 'country_label' => $country,
        'country' => $address['country'] ?? (defined('ORGANIZATION_COUNTRY') ? ORGANIZATION_COUNTRY : $country),
    ) + $address, $writing);
}

/**
 * The address as a print view draws it, one line under another: '' when
 * nobody gave one.
 *
 * @param array  $address address_1, address_2, city, state, zip_code
 * @param string $country the country's name
 * @return string HTML
 */
function pg_organization_address_html($address, $country)
{
    return implode('<br />', array_map('pg_rtl_isolate', array_map('h', pg_organization_address_lines($address, $country, 'receipt'))));
}

/**
 * The organization's address as a mail's footer writes it in a country with
 * an order of its own; null where the footer keeps its own text.
 *
 * @param array $organization address_1, address_2, city, state, zip_code,
 *                            country as they were typed
 * @return string[]|null plain text
 */
function pg_organization_address_footer_lines($organization)
{
    if (!pg_organization_address_given($organization) || !pg_address_order_differs($organization)) {
        return null;
    }

    return pg_address_lines(array('name' => '', 'company' => '') + $organization);
}

/**
 * What the owner reads about an address nobody typed, '' for a typed one.
 *
 * @param string|null $state pg_organization_address_state()
 * @return string
 */
function pg_organization_address_line($state)
{
    if ($state === 'empty') {
        return lang('The organization\'s address is not filled in');
    }

    return ($state === 'sample') ? lang('The organization\'s address is still the sample one') : '';
}

/**
 * What an invoice about to be issued would lack of its seller. A store that
 * charges no tax may have no tax number, so only an invoice with tax misses
 * it. Pure.
 *
 * @param array|null $address pg_organization_address(), null when not known
 * @param string     $number  the seller's tax number
 * @param int        $tax     the tax on the order, in minor units
 * @return string[] address, number
 */
function pg_invoice_seller_gaps($address, $number, $tax)
{
    $gaps = array();

    if (is_array($address) && (pg_organization_address_state($address) !== 'typed')) {
        $gaps[] = 'address';
    }

    if (((int) $tax !== 0) && (trim((string) $number) === '')) {
        $gaps[] = 'number';
    }

    return $gaps;
}

/**
 * The sentence that says pg_invoice_seller_gaps() before the invoice is
 * issued; '' without a gap.
 *
 * @param string[] $gaps
 * @return string
 */
function pg_invoice_seller_gaps_text(array $gaps)
{
    if (count($gaps) > 1) {
        return lang('The shop\'s own address and tax number are not filled in (Site Settings › General › Organization): the invoice would show neither, and an issued invoice cannot take them later.');
    }

    if ($gaps === array('address')) {
        return lang('The shop\'s own address is not filled in (Site Settings › General › Organization): the invoice would not show it, and an issued invoice cannot take it later.');
    }

    return ($gaps === array('number')) ? lang('The shop\'s own tax number is not filled in (Site Settings › General › Organization): the invoice would not show it, and an issued invoice cannot take it later.') : '';
}

/**
 * The organization's phone number as it is stored: as it was typed, the
 * blanks drawn together, at most 100 characters. Pure.
 *
 * @param mixed $value
 * @return string
 */
function pg_organization_phone_clean($value)
{
    $text = is_scalar($value) ? (string) $value : '';

    return trim(mb_substr(trim((string) preg_replace('/[\s\p{Z}\x00-\x1F\x7F]+/u', ' ', $text)), 0, 100, 'UTF-8'));
}

/**
 * The organization's phone number (Site Settings > General > Organization),
 * kept in config_text; the only reader of it.
 *
 * @param bool $stored  true reads the table again: what a save of this
 *                      request wrote, not what the request began with
 * @return string plain text, '' when none is given
 */
function pg_organization_phone($stored = false)
{
    if (!$stored) {
        return trim(pg_config_text('organization_phone'));
    }

    return pg_schema_has('config_text') ? trim((string) db_value("SELECT value FROM config_text WHERE name = 'organization_phone'")) : '';
}

/**
 * The tel: address of the organization's phone number, '' where the number to
 * dial is not certain: the text then stands without a link. Dialled is what
 * comes before an extension ("ext. 5"), a comma, semicolon or slash and a
 * note in brackets after the number. No link: letters in place of digits
 * (1-800-FLOWERS), two numbers with only a blank or a dash between them, a
 * plus or 00 and then a zero, more digits than a number has. The 00 before a
 * country code is written as the plus. Pure.
 *
 * @param mixed $phone
 * @return string
 */
function pg_organization_phone_call($phone)
{
    $text = trim(pg_phone_number_pasted(is_scalar($phone) ? (string) $phone : ''));

    if (preg_match('/^((?:[^0-9(]*(?:\([0-9\s]*\))?[0-9]){7,}[^0-9(]*)\(/', $text, $before)) {
        $text = trim($before[1]);
    }

    if (!preg_match('/^([^\p{L},;\/]*)(\p{L}?)(.*)$/us', $text, $parts)) {
        return '';
    }

    $number = $parts[1];
    $digits = strlen((string) preg_replace('/[^0-9]/', '', $number));

    // Letters after the number are an extension's: a word apart from it, with
    // digits of its own. "x5" may touch it.
    if (($parts[2] !== '') && (($digits < 7) || !preg_match('/[0-9]/', $parts[3])
        || (preg_match('/[0-9\-]$/', $number) && !preg_match('/^x\.?\s*[0-9]+$/iD', $parts[2] . $parts[3])))) {
        return '';
    }

    $foreign = preg_match('/^[\s(]*(?:\+|00)/', $number);

    if (!preg_match('/^[\s(]*\+?[0-9\s().\-]+$/D', $number) || ($digits > ($foreign ? 15 : 13))
        || preg_match('/^[\s(]*(?:\+|00)[\s.\-]*0/', $number)
        || preg_match('/^[\s(]*(?:\+|00)[\s.\-]*(?!39|37[89]|22[59]|24[12])[1-9][0-9]{0,2}[\s.\-)]+0/', $number)
        || preg_match('/^(?:[^0-9]*[0-9]){7,}[^0-9]*\s-+\s(?:[^0-9]*[0-9]){7}/', $number)) {
        return '';
    }

    return (string) preg_replace('/^tel:00(?=(?:[2-9]|1[2-9])[0-9]{6})/', 'tel:+', pg_phone_call_address($number));
}

/**
 * The number for a printed line: its blanks do not break, so it moves to the
 * next line whole. A text longer than a number or two may break. Pure.
 *
 * @param string $phone pg_organization_phone()
 * @return string plain text
 */
function pg_organization_phone_unbroken($phone)
{
    return (mb_strlen((string) $phone, 'UTF-8') <= 40) ? str_replace(' ', "\xC2\xA0", (string) $phone) : (string) $phone;
}

/**
 * The organization's phone number for a page a visitor or staff reads: a link
 * that dials where the number is certain, left to right in any language.
 *
 * @param string $phone pg_organization_phone()
 * @param bool   $link  false for the text alone
 * @return string HTML, '' without a number
 */
function pg_organization_phone_html($phone, $link = true)
{
    if ((string) $phone === '') {
        return '';
    }

    $text = '<bdi dir="ltr">' . h($phone) . '</bdi>';
    $call = $link ? pg_organization_phone_call($phone) : '';

    return ($call !== '') ? '<a href="' . h($call) . '">' . $text . '</a>' : $text;
}
