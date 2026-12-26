<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The number a bank account is paid to: an IBAN, or the account number of a
 * country that has none, with the bank's local code and the SWIFT code
 * beside it. What an entry is, what is refused, and what each country calls
 * its local code. Read by the till's form, the buyer's payment box, the API
 * and the search for an old account in the site's texts; each loads this file
 * itself, since few requests name an account.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The width of erp_cash_accounts.iban and .routing_code. */
define('PG_BANK_NUMBER_MAX', 34);

/**
 * What a country's banks use: whether their accounts have an IBAN, and what
 * the bank's own code is called there. A country that is not known has an
 * IBAN, since the number is then checked for typing mistakes. Pure but for
 * the language.
 *
 * @param string $country two letters, '' when not known
 * @return array 'iban' bool, 'code' the local code's name
 */
function pg_bank_country_rules($country)
{
    $country = strtoupper(trim((string) $country));

    // The countries of the IBAN registry, and the territories that use the
    // IBAN of one of them.
    $with_iban = ' AD AE AL AT AX AZ BA BE BG BH BI BL BR BY CH CR CY CZ DE DJ DK DO EE EG ES FI FK FO FR GB GE GF GG GI GL GP GR GT'
        . ' HN HR HU IE IL IM IQ IS IT JE JO KW KZ LB LC LI LT LU LV LY MC MD ME MF MK MN MQ MR MT MU NC NI NL NO OM PF PK PL PM PS PT'
        . ' QA RE RO RS RU SA SC SD SE SI SK SM SO ST SV TF TL TN TR UA VA VG WF XK YE YT ';

    $codes = array(
        array(' US AS GU MP PR VI ', lang('Routing number')),
        array(' CA ', lang('Transit and institution number')),
        array(' AU ', lang('BSB')),
        array(' IN ', lang('IFSC')),
        array(' GB GG IE IM JE ', lang('Sort code')),
    );

    $rules = array('iban' => ($country === '') || (strpos($with_iban, ' ' . $country . ' ') !== false), 'code' => lang('Bank code'));

    foreach ($codes as list($countries, $code)) {
        if (($country !== '') && (strpos($countries, ' ' . $country . ' ') !== false)) {
            $rules['code'] = $code;
        }
    }

    return $rules;
}

/**
 * An entry without what an IBAN is written with: the word before it, spaces
 * and marks between the groups. Upper case.
 *
 * @param string $number
 * @return string letters and digits
 */
function pg_bank_iban_letters($number)
{
    return (string) preg_replace('/^IBAN(?=[A-Z]{2}[0-9]{2})/', '', strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', (string) $number)));
}

/**
 * Whether an entry is written as an IBAN: two letters, two digits, and at
 * least eleven letters and digits more, in capitals or not, in groups or not.
 * It says nothing of the check digits. The one place that tells an IBAN from
 * an account number. Pure.
 *
 * @param string $number
 * @return bool
 */
function pg_bank_iban_shaped($number)
{
    return preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,}$/', pg_bank_iban_letters($number)) === 1;
}

/**
 * What a stored number is: 'iban', 'account', or '' when there is none to pay
 * to (empty, or words without a digit). Pure.
 *
 * @param string $number
 * @return string
 */
function pg_bank_number_kind($number)
{
    if (pg_bank_iban_shaped($number)) {
        return 'iban';
    }

    return (preg_match('/[0-9]/', (string) $number) === 1) ? 'account' : '';
}

/**
 * The name a stored number is printed under.
 *
 * @param string $number
 * @return string
 */
function pg_bank_number_label($number)
{
    return (pg_bank_number_kind($number) === 'account') ? lang('Account number') : lang('IBAN');
}

/**
 * A number as it is stored: an IBAN in capitals and in one piece, an account
 * number as it was written. Pure.
 *
 * @param string $number
 * @return string
 */
function pg_bank_number_stored($number)
{
    return pg_bank_iban_shaped($number) ? pg_bank_iban_letters($number) : trim((string) $number);
}

/**
 * Whether an IBAN has the shape and the check digits of ISO 13616: the four
 * leading characters go to the end, each letter becomes two digits (A = 10 …
 * Z = 35), and the number left must give 1 when divided by 97. It is reduced
 * in chunks, so no big number library is needed. Pure.
 *
 * @param string $iban upper case, no spaces
 * @return bool
 */
function pg_bank_iban_valid($iban)
{
    if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/D', (string) $iban)) {
        return false;
    }

    $digits = '';

    foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
        $digits .= ctype_digit($char) ? $char : (string) (ord($char) - 55);
    }

    $remainder = 0;

    foreach (str_split($digits, 7) as $chunk) {
        $remainder = (int) ($remainder . $chunk) % 97;
    }

    return $remainder === 1;
}

/**
 * Why a typed number is refused, or ''. Empty is allowed. An entry written as
 * an IBAN must be a valid one whatever was chosen, so a mistyped IBAN is
 * never kept as an account number.
 *
 * @param string $number as typed
 * @param string $chosen 'account' for an account number, else an IBAN
 * @return string
 */
function pg_bank_number_refusal($number, $chosen)
{
    if (trim((string) $number) === '') {
        return '';
    }

    if (pg_bank_iban_shaped($number)) {
        return pg_bank_iban_valid(pg_bank_iban_letters($number)) ? '' : lang('This IBAN is not valid. Check it for a typing mistake.');
    }

    if ((string) $chosen !== 'account') {
        return lang('This is not an IBAN. For an account without one, choose "Account number".');
    }

    if (pg_bank_number_kind($number) === '') {
        return lang('Enter the account number with its digits.');
    }

    return pg_bank_text_refusal($number, lang('Account number'));
}

/**
 * Why a code or a number kept as written is refused, or '': too long for its
 * column, or not one line of text.
 *
 * @param string $text
 * @param string $label
 * @return string
 */
function pg_bank_text_refusal($text, $label)
{
    $text = trim((string) $text);

    // A text that is not UTF-8 fails the pattern too.
    if (preg_match('/^[^\p{C}\p{Zl}\p{Zp}]*$/Du', $text) !== 1) {
        return lang(array('string' => '{var:1} holds characters that cannot be kept.', 'vars' => array($label)));
    }

    return (mb_strlen($text, 'UTF-8') > PG_BANK_NUMBER_MAX)
        ? lang(array('string' => '{var:1} holds at most {var:2} characters.', 'vars' => array($label, PG_BANK_NUMBER_MAX)))
        : '';
}

/**
 * A SWIFT code (BIC) as it is stored: in capitals, without spaces. Pure.
 *
 * @param string $code
 * @return string
 */
function pg_bank_swift_stored($code)
{
    $clean = preg_replace('/\s+/u', '', (string) $code);

    // Not valid UTF-8: kept as typed, so the check refuses it.
    return strtoupper(($clean === null) ? (string) $code : $clean);
}

/**
 * Why a SWIFT code is refused, or ''. Empty is allowed. The shape of ISO
 * 9362: four for the bank, two letters for the country, two for the place,
 * and three for the branch or none.
 *
 * @param string $code as typed
 * @return string
 */
function pg_bank_swift_refusal($code)
{
    $code = pg_bank_swift_stored($code);

    return (($code === '') || (preg_match('/^[A-Z0-9]{4}[A-Z]{2}[A-Z0-9]{2}(?:[A-Z0-9]{3})?$/D', $code) === 1))
        ? ''
        : lang('This SWIFT code is not valid. It has 8 or 11 letters and digits.');
}
