<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The postal address of a person's ERP account beside the one of the contact
 * it is linked to. An account keeps an address of its own, so the documents of
 * a contact who moved house go on being printed with the old one. Nothing is
 * changed by itself: Edit Account says that the two differ and puts the
 * contact's address into the form, and the accounts list finds such accounts.
 * Both ask pg_erp_postal_offered() here about the same rows, so they answer
 * the same. An account that is a firm is never asked about: its registered
 * office is its own.
 *
 * The e-mail address has includes/fn/erp_account_address.php.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_postal_block.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/country_states.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/typed_date.php');

/**
 * A part of an address as it is compared: without letter case, spaces and
 * punctuation. Two numbers keep a gap between them, so 10/5 is not 105. The
 * digits of another script count as 0-9; an accent is another letter, but
 * for the Greek one, which capitals leave out. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_erp_postal_fold($text)
{
    static $letters = array(
        'ß' => 'ss', 'ς' => 'σ', 'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ΐ' => 'ϊ', 'ΰ' => 'ϋ',
        // The stroke that only stretches an Arabic word.
        'ـ' => '',
    );

    $text = is_scalar($text) ? (string) $text : '';

    // Plain letters, most of what a long list compares, need no tables.
    if (!preg_match('/[^\x00-\x7F]/', $text)) {
        return (string) preg_replace(array('/[^a-z0-9]+/', '/(?<![0-9]) | (?![0-9])/'), array(' ', ''), strtolower($text));
    }

    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }

    if (class_exists('Normalizer', false)) {
        $composed = Normalizer::normalize($text, Normalizer::FORM_KC);
        $text = is_string($composed) ? $composed : $text;
    }

    $text = strtr(pg_list_search_fold(pg_typed_date_fold($text)), $letters);
    // Marks stay: in many scripts they are the vowels.
    $text = (string) preg_replace(array('/\p{Cf}+/u', '/[^\p{L}\p{M}\p{N}]+/u'), array('', ' '), $text);

    return (string) preg_replace('/(?<!\p{N}) | (?!\p{N})/u', '', $text);
}

/**
 * The states of each country for pg_erp_postal_offered(): what a code or a
 * name stands for. Pure.
 *
 * @param array $rows  country, code, name
 * @return array  country code => folded code or name => the state's key
 */
function pg_erp_postal_state_index(array $rows)
{
    $index = array();

    // Every code first: a name never takes over another state's code.
    foreach (array(false, true) as $names) {
        foreach ($rows as $row) {
            $country = pg_address_country_code($row['country']);
            $spellings = $names ? array_merge(array($row['name']), pg_state_name_parts($row['name'])) : array($row['code']);

            foreach ($spellings as $spelling) {
                $folded = pg_erp_postal_fold($spelling);

                if (($folded !== '') && !isset($index[$country][$folded])) {
                    $index[$country][$folded] = '=' . $row['code'];
                }
            }
        }
    }

    return $index;
}

/**
 * The contact's address as an account keeps it: the two lines joined, and
 * the city and the state read by the country, as when the account was opened
 * (erp_account_data_from_contact()). Pure.
 *
 * @param array  $contact  business_address_1, business_address_2,
 *                         business_city, business_state, business_zip_code,
 *                         business_country, and with company the home_*
 *                         ones (pg_contact_postal_block())
 * @param string $home     the store's country, for a contact without one
 * @return array  address, district, city, state, postcode, country_code
 */
function pg_erp_postal_of_contact(array $contact, $home)
{
    $contact = pg_contact_postal_block($contact);
    $country = pg_address_country_code($contact['business_country'] ?? '');
    $country = ($country !== '') ? $country : (string) $home;
    $city = trim((string) ($contact['business_city'] ?? ''));
    $state = trim((string) ($contact['business_state'] ?? ''));
    // A country known by neither code nor name has no reading of its own.
    $place = preg_match('/^[A-Z]{2}$/D', $country) ? erp_address_from_checkout($city, $state, $country) : array('city' => $city, 'district' => '', 'state' => $state);

    return array(
        'address' => trim(trim((string) ($contact['business_address_1'] ?? '')) . ' ' . trim((string) ($contact['business_address_2'] ?? ''))),
        'district' => $place['district'],
        'city' => $place['city'],
        'state' => $place['state'],
        'postcode' => trim((string) ($contact['business_zip_code'] ?? '')),
        'country_code' => $country,
    );
}

/**
 * The contact's address when a person's account does not have it: the one
 * answer the screen and the list share. Null when there is nothing to offer:
 * a firm, the same address in another writing, and a contact without a
 * street, whose city alone would take the account's street away. The
 * district is not compared. Pure.
 *
 * @param array  $row     an erp_accounts row (is_person, address, district,
 *                        city, state, postcode, country_code) with its
 *                        contact's columns (pg_erp_postal_of_contact())
 * @param string $home    the store's country, for a side without one
 * @param array  $states  pg_erp_postal_state_index()
 * @return array|null  the contact's address; 'none' whether the account has
 *                     no address; 'kept' the writings of the city and the
 *                     postcode beside which the account's own district stays
 *                     where the contact names none
 */
function pg_erp_postal_offered(array $row, $home = '', array $states = array())
{
    if ((int) ($row['is_person'] ?? 0) !== 1) {
        return null;
    }

    $theirs = pg_erp_postal_of_contact($row, $home);

    if ($theirs['address'] === '') {
        return null;
    }

    $own = array();

    foreach (array('address', 'district', 'city', 'state', 'postcode') as $part) {
        $own[$part] = trim((string) ($row[$part] ?? ''));
    }

    $none = ($own['address'] . $own['district'] . $own['city'] . $own['state'] . $own['postcode'] === '');
    $country = pg_address_country_code($row['country_code'] ?? '');
    $own['country_code'] = ($country !== '') ? $country : (string) $home;

    // A province kept in the state box of an older card is the city, as on a
    // save (erp_account_form_save_fields()).
    $province = ($theirs['country_code'] === 'TR');

    if ($own['country_code'] === 'TR') {
        $own['city'] = ($own['city'] !== '') ? $own['city'] : $own['state'];
        $own['state'] = '';
    }

    $known = $states[$theirs['country_code']] ?? array();
    $same = function ($part) use ($own, $theirs, $known, $province) {
        if ($own[$part] === $theirs[$part]) {
            return true;
        }

        $a = pg_erp_postal_fold($own[$part]);
        $b = pg_erp_postal_fold($theirs[$part]);

        if ($part === 'postcode') {
            return str_replace(' ', '', $a) === str_replace(' ', '', $b);
        }

        if ($part === ($province ? 'city' : 'state')) {
            return ($known[$a] ?? $a) === ($known[$b] ?? $b);
        }

        return $a === $b;
    };

    $same_country = ($own['country_code'] === $theirs['country_code']);
    $same_city = $same_country && $same('city');
    $same_postcode = $same('postcode');

    if ($same_city && $same_postcode && $same('state') && $same('address')) {
        return null;
    }

    $kept = array('city' => array($theirs['city']), 'postcode' => array($theirs['postcode']));

    if ($same_city && $same_postcode) {
        $kept = array('city' => array($theirs['city'], $own['city']), 'postcode' => array($theirs['postcode'], $own['postcode']));
    }

    return $theirs + array('none' => $none, 'kept' => $same_country ? $kept : array('city' => array(), 'postcode' => array()));
}

/**
 * The linked accounts of people whose contact has a street, with both
 * addresses, in the order of their ids.
 *
 * @param int $after       the last id read
 * @param int $limit
 * @param int $account_id  one account alone, 0 for all
 * @return array
 */
function pg_erp_postal_rows($after, $limit, $account_id = 0)
{
    return (array) db_items("SELECT a.id, a.is_person, a.address, a.district, a.city, "
            . (waf_table_has_column('erp_accounts', 'state') ? 'a.state' : "'' AS state") . ", a.postcode, a.country_code,
            c.business_address_1, c.business_address_2, c.business_city, c.business_state, c.business_zip_code, c.business_country,
            c.company, c.home_address_1, c.home_address_2, c.home_city, c.home_state, c.home_zip_code, c.home_country
        FROM erp_accounts a
        INNER JOIN contacts c ON (c.id = a.contact_id) AND (c.erp_account_id = a.id)
        WHERE a.id > " . (int) $after . (((int) $account_id > 0) ? " AND a.id = " . (int) $account_id : '') . "
            AND a.contact_id > 0 AND a.is_person = 1
            AND (TRIM(COALESCE(c.business_address_1, '')) <> '' OR TRIM(COALESCE(c.business_address_2, '')) <> ''
                OR TRIM(COALESCE(c.home_address_1, '')) <> '' OR TRIM(COALESCE(c.home_address_2, '')) <> '')
        ORDER BY a.id LIMIT " . (int) $limit);
}

/**
 * The store's states for pg_erp_postal_offered(), read once a request.
 *
 * @return array
 */
function pg_erp_postal_states()
{
    static $states = null;

    if ($states === null) {
        $states = pg_erp_postal_state_index((array) db_items("SELECT c.code AS country, s.code, s.name FROM states s INNER JOIN countries c ON c.id = s.country_id ORDER BY s.id"));
    }

    return $states;
}

/**
 * What is offered to one account.
 *
 * @param int $account_id
 * @return array|null  pg_erp_postal_offered()
 */
function pg_erp_account_postal($account_id)
{
    $rows = ((int) $account_id > 0) ? pg_erp_postal_rows(0, 1, $account_id) : array();

    return $rows ? pg_erp_postal_offered($rows[0], erp_default_country_code(), pg_erp_postal_states()) : null;
}

/**
 * Every account something is offered to. The comparison cannot be said in
 * SQL (the letters of other scripts, a state by its code or its name), so the
 * people's accounts are walked, 2,000 at a time, and only ids are kept.
 *
 * @return int[]
 */
function pg_erp_account_postal_ids()
{
    $ids = array();
    $last = 0;
    $batch = 2000;

    do {
        $rows = pg_erp_postal_rows($last, $batch);

        foreach ($rows as $row) {
            $last = (int) $row['id'];

            if (pg_erp_postal_offered($row, erp_default_country_code(), pg_erp_postal_states()) !== null) {
                $ids[] = $last;
            }
        }
    } while (count($rows) === $batch);

    return $ids;
}

/**
 * The contact's address on one line, in the order of its country.
 *
 * @param array $address  pg_erp_postal_offered()
 * @return string  plain text
 */
function pg_erp_postal_line(array $address)
{
    return implode(', ', array_filter(erp_address_lines($address, $address['country_code'], pg_geo_country_label_site($address['country_code'])), 'strlen'));
}

/**
 * The notice above the account's form. Its button writes the address into
 * the form's boxes in the browser, so what else was typed there stays and
 * nothing is saved before Save.
 *
 * @param array|null $address  pg_erp_account_postal()
 * @param bool       $may_use  whether the viewer may save the form
 * @param string     $form     the form's id
 * @return string  HTML, '' when there is nothing to say
 */
function pg_erp_account_postal_html($address, $may_use, $form)
{
    if (!is_array($address)) {
        return '';
    }

    $text = lang(array(
        'string' => $address['none'] ? 'The account has no postal address. The contact\'s is {var:1}.' : 'The contact\'s postal address is now {var:1}.',
        'vars' => pg_erp_postal_line($address),
    ));
    // The form refuses a country the store does not list.
    $may_use = $may_use && ((int) db_value("SELECT COUNT(*) FROM countries WHERE code = '" . e($address['country_code']) . "'") > 0);
    $fields = array_intersect_key($address, array_flip(array('address', 'district', 'city', 'state', 'postcode', 'country_code')));

    return '<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 mb-0" data-erp-contact-postal>'
        . '<div class="d-flex align-items-start gap-3 min-w-0"><i class="bi bi-house-exclamation" aria-hidden="true"></i><span class="min-w-0 text-break" role="status">' . h($text) . '</span></div>'
        . ($may_use ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit" data-erp-postal-fill="' . h(encode_json($fields)) . '" data-erp-postal-kept="' . h(encode_json($address['kept'])) . '">' . h(lang('Fill in this address')) . '</button>' : '')
        . '</div>' . ($may_use ? '
    <script>
    (function () {
        var button = document.querySelector("[data-erp-postal-fill]");
        button.addEventListener("click", function () {
            var form = document.getElementById(' . encode_json($form) . ');
            var address = JSON.parse(button.getAttribute("data-erp-postal-fill"));
            var kept = JSON.parse(button.getAttribute("data-erp-postal-kept"));
            // The district in the box belongs to the city and the postcode
            // beside it; it goes when either becomes another.
            var same = ["city", "postcode"].every(function (name) { return kept[name].indexOf(form.elements[name].value.trim()) !== -1; });
            // The country first: the form shows its fields by it.
            ["country_code", "address", "city", "state", "postcode", "district"].forEach(function (name) {
                var box = form.elements[name];
                if (name === "district" && address.district === "" && same) {
                    return;
                }
                box.value = address[name];
                box.dispatchEvent(new Event("input", {bubbles: true}));
                box.dispatchEvent(new Event("change", {bubbles: true}));
            });
            button.parentNode.querySelector("[role=status]").textContent = ' . str_replace('</', '<\/', encode_json(lang('The contact\'s postal address is in the form. It is kept when you press Save.'))) . ';
            button.remove();
            form.elements.address.focus();
        });
    })();
    </script>' : '');
}
